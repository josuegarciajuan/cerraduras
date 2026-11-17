#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * hotel-camera-sync.php — F141.
 *
 * Registra (o elimina) los aliases loopback de go2rtc para las cámaras del
 * hotel. No imprime URLs ni credenciales.
 *
 *   php bin/hotel-camera-sync.php
 *   php bin/hotel-camera-sync.php --camera=3
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelCameras\CameraConnectionCipher;
use App\Domain\HotelCameras\HotelCameraRepository;
use App\Domain\HotelCameras\HotelCameraStreamRegistry;
use App\Domain\Warehouse\Go2rtcClient;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$pdo = PdoFactory::make();
$repo = new HotelCameraRepository($pdo);
$cipher = new CameraConnectionCipher();
$registry = new HotelCameraStreamRegistry(
    new Go2rtcClient((string) (Config::get('GO2RTC_BASE_URL', '') ?? ''))
);

if (!$registry->enabled()) {
    fwrite(STDERR, "GO2RTC_BASE_URL no configurado; no se sincroniza nada.\n");
    exit(1);
}
if (!$cipher->available()) {
    fwrite(STDERR, "Falta el fichero de cifrado de cámaras (" . $cipher->keyPath() . ").\n");
    exit(1);
}

$only = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--camera=')) {
        $only = (int) substr($arg, strlen('--camera='));
    }
}

$ok = 0;
$failed = 0;
foreach ($repo->listCameras(true) as $camera) {
    $id = (int) $camera['id'];
    if ($only !== null && $only !== $id) {
        continue;
    }
    $enabled = (int) $camera['enabled'] === 1 && $camera['archived_at'] === null;
    $plain = '';
    if ($enabled) {
        try {
            $plain = $cipher->open(
                (string) $camera['connection_ciphertext'],
                (string) $camera['connection_nonce']
            );
        } catch (Throwable $e) {
            fwrite(STDERR, "cámara #{$id}: no se pudo descifrar la conexión.\n");
            $failed++;
            continue;
        }
    }
    $done = $registry->sync($id, $plain, $enabled);
    echo "cámara #{$id} ({$camera['code']}): " . ($done ? ($enabled ? 'registrada' : 'eliminada') : 'sin cambios') . "\n";
    $done ? $ok++ : $failed++;
}

echo "sincronizadas={$ok} fallidas={$failed}\n";
exit($failed > 0 ? 1 : 0);
