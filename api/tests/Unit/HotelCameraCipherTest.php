<?php
declare(strict_types=1);

/**
 * F141: CameraConnectionCipher (cifrado de la URL de conexión).
 *
 *   php tests/Unit/HotelCameraCipherTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelCameras\CameraConnectionCipher;

$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg, string $detail = ''): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

$dir = sys_get_temp_dir() . '/hotel-cam-test-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
$keyFile = $dir . '/hotel-camera.key';

$created = CameraConnectionCipher::ensureKeyFile($keyFile);
$created ? pass('crea el fichero de clave') : fail('crea el fichero de clave');
$size = filesize($keyFile);
if ($size === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
    pass('clave de 32 bytes');
} else {
    fail('clave de 32 bytes', 'size=' . var_export($size, true));
}
$again = CameraConnectionCipher::ensureKeyFile($keyFile);
$again === false ? pass('idempotente (no sobrescribe)') : fail('idempotente');

$cipher = new CameraConnectionCipher($keyFile);
$cipher->available() ? pass('available() true con fichero') : fail('available() true con fichero');

$url = 'rtsp://admin:secret%23x@80.28.208.122:556/cam/realmonitor?channel=13&subtype=0';
$a = $cipher->seal($url);
$b = $cipher->seal($url);
($a['ciphertext'] !== $b['ciphertext']) ? pass('nonce distinto → ciphertext distinto') : fail('nonce distinto');
($a['nonce'] !== $b['nonce']) ? pass('nonce aleatorio por sello') : fail('nonce aleatorio');
(strlen($a['nonce']) === SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) ? pass('longitud de nonce correcta') : fail('longitud de nonce');

($cipher->open($a['ciphertext'], $a['nonce']) === $url) ? pass('descifra la URL original') : fail('descifra la URL original');
($a['fingerprint'] === $b['fingerprint']) ? pass('fingerprint estable para la misma URL') : fail('fingerprint estable');
(strlen($a['fingerprint']) === 64) ? pass('fingerprint sha256 (64 hex)') : fail('fingerprint sha256');
(!str_contains($a['ciphertext'], 'admin')) ? pass('el ciphertext no contiene credenciales') : fail('ciphertext limpio');

$tampered = $a['ciphertext'];
$tampered[0] = chr(ord($tampered[0]) ^ 0xFF);
$threw = false;
try {
    $cipher->open($tampered, $a['nonce']);
} catch (Throwable $e) {
    $threw = true;
}
$threw ? pass('rechaza ciphertext manipulado') : fail('rechaza ciphertext manipulado');

$other = new CameraConnectionCipher($dir . '/missing.key');
(!$other->available()) ? pass('available() false sin fichero') : fail('available() false sin fichero');
$threw = false;
try {
    $other->seal('rtsp://x');
} catch (Throwable $e) {
    $threw = true;
}
$threw ? pass('falla cerrado sin clave') : fail('falla cerrado sin clave');

@unlink($keyFile);
@rmdir($dir);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
