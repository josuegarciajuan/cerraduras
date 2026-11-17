#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * hotel-camera-key-init.php — F141.
 *
 * Crea el fichero de clave de cifrado del módulo de cámaras del hotel si no
 * existe. Idempotente. Nunca imprime la clave.
 *
 *   php bin/hotel-camera-key-init.php
 *   php bin/hotel-camera-key-init.php --path=/etc/cerraduras/hotel-camera.key
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelCameras\CameraConnectionCipher;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$path = (string) (Config::get('HOTEL_CAMERA_CIPHER_FILE') ?? CameraConnectionCipher::DEFAULT_KEY_FILE);
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--path=')) {
        $path = substr($arg, strlen('--path='));
    }
}

try {
    $created = CameraConnectionCipher::ensureKeyFile($path);
    echo ($created ? 'creada' : 'ya existía') . ": {$path}\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
