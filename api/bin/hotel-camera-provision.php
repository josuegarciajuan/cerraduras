#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * hotel-camera-provision.php — F141.
 *
 * Da de alta las cámaras iniciales del hotel en formato realmonitor y las
 * asigna a una habitación STANDARD.
 *
 * Las credenciales NO viven en el repositorio: se leen de
 * HOTEL_CAMERA_PROVISION_USER / HOTEL_CAMERA_PROVISION_PASSWORD o se piden por
 * entrada estándar (la clave no se muestra). La URL resultante se cifra.
 *
 *   HOTEL_CAMERA_PROVISION_USER=... HOTEL_CAMERA_PROVISION_PASSWORD=... \
 *       php bin/hotel-camera-provision.php
 *   php bin/hotel-camera-provision.php --host=1.2.3.4 --port=556 \
 *       --channels=13,15 --room=PROTO2 --subtype=0
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelCameras\CameraConnectionCipher;
use App\Domain\HotelCameras\CameraConnectionUrl;
use App\Domain\HotelCameras\HotelCameraAssignmentService;
use App\Domain\HotelCameras\HotelCameraProbe;
use App\Domain\HotelCameras\HotelCameraRepository;
use App\Domain\HotelCameras\HotelCameraStreamRegistry;
use App\Domain\Warehouse\Go2rtcClient;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = [
    'host' => '80.28.208.122',
    'port' => '556',
    'channels' => '13,15',
    'subtype' => '0',
    'room' => 'PROTO2',
    'label-prefix' => 'Hotel canal',
    'probe' => '1',
];
foreach ($argv as $arg) {
    if (preg_match('/^--([a-z-]+)=(.*)$/', $arg, $m) && array_key_exists($m[1], $opts)) {
        $opts[$m[1]] = $m[2];
    }
}

$user = (string) (getenv('HOTEL_CAMERA_PROVISION_USER') ?: '');
$pass = (string) (getenv('HOTEL_CAMERA_PROVISION_PASSWORD') ?: '');
if ($user === '') {
    fwrite(STDOUT, 'Usuario de la cámara: ');
    $user = trim((string) fgets(STDIN));
}
if ($pass === '') {
    fwrite(STDOUT, 'Clave de la cámara (no se muestra): ');
    @shell_exec('stty -echo 2>/dev/null');
    $pass = rtrim((string) fgets(STDIN), "\r\n");
    @shell_exec('stty echo 2>/dev/null');
    fwrite(STDOUT, "\n");
}
if ($user === '' || $pass === '') {
    fwrite(STDERR, "ERROR: usuario y clave son obligatorios.\n");
    exit(1);
}

$channels = array_values(array_filter(array_map('intval', explode(',', $opts['channels']))));
if ($channels === []) {
    fwrite(STDERR, "ERROR: --channels vacío.\n");
    exit(1);
}

try {
    CameraConnectionCipher::ensureKeyFile(
        (string) (Config::get('HOTEL_CAMERA_CIPHER_FILE') ?? CameraConnectionCipher::DEFAULT_KEY_FILE)
    );
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}

$pdo = PdoFactory::make();
$repo = new HotelCameraRepository($pdo);
$assign = new HotelCameraAssignmentService($pdo, $repo);
$cipher = new CameraConnectionCipher();
$probe = new HotelCameraProbe();
$registry = new HotelCameraStreamRegistry(
    new Go2rtcClient((string) (Config::get('GO2RTC_BASE_URL', '') ?? ''))
);

$roomStmt = $pdo->prepare('SELECT id FROM rooms WHERE code = :c LIMIT 1');
$roomStmt->execute([':c' => $opts['room']]);
$roomId = (int) ($roomStmt->fetchColumn() ?: 0);
if ($roomId <= 0) {
    fwrite(STDERR, "ERROR: no existe la habitación {$opts['room']}.\n");
    exit(1);
}
$roomType = $repo->roomTypeCode($roomId);
if ($roomType !== 'STANDARD') {
    fwrite(STDERR, "ERROR: {$opts['room']} no es STANDARD (tipo={$roomType}).\n");
    exit(1);
}

$exit = 0;
foreach ($channels as $channel) {
    $code = 'hotel-realm-ch' . $channel;
    $label = trim($opts['label-prefix']) . ' ' . $channel;
    $url = CameraConnectionUrl::realmonitor(
        (string) $opts['host'],
        (int) $opts['port'],
        $user,
        $pass,
        $channel,
        (int) $opts['subtype']
    );
    $meta = CameraConnectionUrl::parse($url);
    $sealed = $cipher->seal($url);

    $existing = $repo->findCameraByCode($code);
    if ($existing === null) {
        $id = $repo->createCamera([
            'code' => $code,
            'label' => $label,
            'source_kind' => $meta['kind'],
            'connection_ciphertext' => $sealed['ciphertext'],
            'connection_nonce' => $sealed['nonce'],
            'connection_fingerprint' => $sealed['fingerprint'],
            'endpoint_masked' => CameraConnectionUrl::masked($url),
            'enabled' => true,
            'audio_expected' => true,
        ]);
        echo "creada #{$id} {$code} → " . CameraConnectionUrl::masked($url) . "\n";
    } else {
        $id = (int) $existing['id'];
        $repo->updateCamera($id, [
            'label' => $label,
            'source_kind' => $meta['kind'],
            'connection_ciphertext' => $sealed['ciphertext'],
            'connection_nonce' => $sealed['nonce'],
            'connection_fingerprint' => $sealed['fingerprint'],
            'endpoint_masked' => CameraConnectionUrl::masked($url),
            'enabled' => 1,
            'audio_expected' => 1,
            'archived_at' => null,
        ]);
        echo "actualizada #{$id} {$code} → " . CameraConnectionUrl::masked($url) . "\n";
    }

    try {
        $assign->assign($id, $roomId);
        echo "  asignada a {$opts['room']} (#{$roomId})\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "  ERROR asignando: " . $e->getMessage() . "\n");
        $exit = 1;
    }

    if ($registry->enabled()) {
        $registry->sync($id, $url, true);
    }

    if ($opts['probe'] === '1') {
        $result = $probe->probe($url, $meta['kind']);
        $repo->setProbe($id, $result['state'], $result['error']);
        echo "  sonda: {$result['state']}"
            . ($result['error'] !== null ? " ({$result['error']})" : '')
            . ($result['audio'] === null ? '' : ' audio=' . ($result['audio'] ? 'sí' : 'no'))
            . "\n";
    }
}

exit($exit);
