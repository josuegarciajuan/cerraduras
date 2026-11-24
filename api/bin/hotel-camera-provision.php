#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * hotel-camera-provision.php — F141.
 *
 * Da de alta las cámaras iniciales del hotel en formato realmonitor y las
 * vincula a un **hueco** del plano (F152). `--room` sigue aceptándose como
 * azúcar: se resuelve el hueco que ocupa esa habitación.
 *
 * Las credenciales NO viven en el repositorio: se leen de
 * HOTEL_CAMERA_PROVISION_USER / HOTEL_CAMERA_PROVISION_PASSWORD o se piden por
 * entrada estándar (la clave no se muestra). La URL resultante se cifra.
 *
 *   HOTEL_CAMERA_PROVISION_USER=... HOTEL_CAMERA_PROVISION_PASSWORD=... \
 *       php bin/hotel-camera-provision.php
 *   php bin/hotel-camera-provision.php --host=1.2.3.4 --port=556 \
 *       --channels=13,15 --slot=2/H20 --subtype=0
 *   php bin/hotel-camera-provision.php --channels=6 --room=303   # hueco de la 303
 *   php bin/hotel-camera-provision.php --channels=6 --slot-code=303
 *
 * Clonar los canales de una cámara ya dada de alta (mismas credenciales, solo
 * cambia `channel=N`) sin asignarlos a ninguna habitación:
 *
 *   php bin/hotel-camera-provision.php --from-code=hotel-realm-ch13 \
 *       --channels=1,2,3,4,5,6,7,8,9,10,11,12,14 --no-assign
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelCameras\CameraConnectionCipher;
use App\Domain\HotelCameras\CameraConnectionUrl;
use App\Domain\HotelCameras\CameraTargetResolver;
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
    // Canal existente del que se copian credenciales/host/puerto. Permite dar de
    // alta más canales del mismo NVR sin volver a introducir la clave.
    'from-code' => '',
    // 0 = no vincular a ningún hueco (solo inventario).
    'assign' => '1',
    // Hueco destino: `--slot=<planta>/<slot_key>` (p. ej. 2/H20) o `--slot-code=201`.
    'slot' => '',
    'slot-code' => '',
    'coverage' => 'manual',
];
foreach ($argv as $arg) {
    if ($arg === '--no-assign') {
        $opts['assign'] = '0';
        continue;
    }
    if (preg_match('/^--([a-z-]+)=(.*)$/', $arg, $m) && array_key_exists($m[1], $opts)) {
        $opts[$m[1]] = $m[2];
    }
}
$assignEnabled = (string) $opts['assign'] !== '0';

$channels = array_values(array_filter(array_map('intval', explode(',', (string) $opts['channels']))));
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

// Plantilla de conexión: credenciales introducidas o copiadas de otra cámara.
$templateUrl = null;
if ((string) $opts['from-code'] !== '') {
    $source = $repo->findCameraByCode((string) $opts['from-code']);
    if ($source === null) {
        fwrite(STDERR, "ERROR: no existe la cámara origen {$opts['from-code']}.\n");
        exit(1);
    }
    try {
        $templateUrl = $cipher->open(
            (string) $source['connection_ciphertext'],
            (string) $source['connection_nonce']
        );
    } catch (Throwable $e) {
        fwrite(STDERR, 'ERROR: no se pudo descifrar la URL origen: ' . $e->getMessage() . "\n");
        exit(1);
    }
    echo "plantilla desde {$opts['from-code']} · " . CameraConnectionUrl::masked($templateUrl) . "\n";
}

$user = '';
$pass = '';
if ($templateUrl === null) {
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
}

// ── Destino: hueco del plano ─────────────────────────────────────────
$resolver = new CameraTargetResolver($pdo);
$slotFloor = 0;
$slotKey = '';
if ($assignEnabled) {
    if ((string) $opts['slot'] !== '') {
        if (preg_match('#^(\d+)/(.+)$#', (string) $opts['slot'], $m) !== 1) {
            fwrite(STDERR, "ERROR: --slot debe ser <planta>/<slot_key> (p. ej. 2/H20).\n");
            exit(1);
        }
        $slotFloor = (int) $m[1];
        $slotKey = strtoupper(trim($m[2]));
    } elseif ((string) $opts['slot-code'] !== '') {
        $slotCode = (int) $opts['slot-code'];
        $slotFloor = intdiv($slotCode, 100);
        $suffix = $slotCode % 100;
        foreach ($resolver->slotSuffixes() as $key => $value) {
            if ((int) $value === $suffix) {
                $slotKey = (string) $key;
                break;
            }
        }
        if ($slotKey === '') {
            fwrite(STDERR, "ERROR: el hueco {$slotCode} no existe en la plantilla.\n");
            exit(1);
        }
    } else {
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
        $slot = $resolver->slotForRoom($roomId);
        if ($slot === null) {
            fwrite(STDERR, "ERROR: {$opts['room']} no está en ningún hueco del plano; usa --slot o --slot-code.\n");
            exit(1);
        }
        $slotFloor = (int) $slot['floor'];
        $slotKey = (string) $slot['slot_key'];
    }
    if ($slotFloor <= 0 || $slotKey === '' || !$resolver->slotExists($slotKey)) {
        fwrite(STDERR, "ERROR: hueco no válido ({$slotFloor}/{$slotKey}).\n");
        exit(1);
    }
}

$exit = 0;
foreach ($channels as $channel) {
    $code = 'hotel-realm-ch' . $channel;
    $label = trim($opts['label-prefix']) . ' ' . $channel;
    $url = $templateUrl !== null
        ? CameraConnectionUrl::withChannel($templateUrl, $channel)
        : CameraConnectionUrl::realmonitor(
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

    if ($assignEnabled) {
        try {
            $result = $assign->assignSlot(
                $resolver->layoutCode(),
                $slotFloor,
                $slotKey,
                $id,
                (string) $opts['coverage']
            );
            $label = $result['slot_code'] !== null ? (string) $result['slot_code'] : $slotFloor . '/' . $slotKey;
            echo "  vinculada al hueco {$label} ({$slotFloor}/{$slotKey}, {$result['coverage']})\n";
        } catch (Throwable $e) {
            fwrite(STDERR, "  ERROR asignando: " . $e->getMessage() . "\n");
            $exit = 1;
        }
    } else {
        echo "  sin asignar (--no-assign)\n";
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
