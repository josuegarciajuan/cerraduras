<?php
declare(strict_types=1);

/**
 * F192 — ruta remota de un clip (RF-771, RF-781).
 *
 * Comprueba la convención única <cam>/<YYYY-MM-DD>/<id>.mp4 que comparten la
 * subida, la lectura y el borrado, y que la cámara se normaliza igual que en
 * el gate del nodo (nunca permite salirse del directorio).
 *
 *   php tests/Unit/HotelClipPathTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelCameras\HotelClipPath;

$passed = 0;
$failed = 0;
function check(bool $ok, string $msg, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  ✅ {$msg}\n";
    } else {
        $failed++;
        echo "  ❌ {$msg}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

echo "F192 · HotelClipPath\n";

check(
    HotelClipPath::relative(['id' => 42, 'camera_code' => 'hotel-realm-ch13', 'requested_at' => '2026-12-01 10:11:12.345']) ===
    'hotel-realm-ch13/2026-12-01/42.mp4',
    'ruta canónica'
);

check(
    HotelClipPath::cameraCode(['camera_code' => 'Hotel Realm CH13']) === 'hotel-realm-ch13',
    'código normalizado a minúsculas y guiones'
);

check(
    HotelClipPath::cameraCode(['camera_code' => '']) === 'camara-0',
    'código vacío usa el id de cámara'
);

check(
    HotelClipPath::cameraCode(['camera_code' => '../../etc', 'camera_id' => 7]) === 'etc',
    'no se cuela traversal: los puntos se colapsan'
);

check(
    HotelClipPath::cameraCode(['camera_code' => str_repeat('a', 80), 'camera_id' => 9]) === 'camara-9',
    'código demasiado largo cae al id'
);

check(
    HotelClipPath::day(['requested_at' => '2026-07-04T23:59:59+00:00']) === '2026-07-04',
    'día desde ISO'
);

$today = gmdate('Y-m-d');
check(
    HotelClipPath::day(['requested_at' => null]) === $today,
    'sin fecha usa hoy (UTC)'
);

check(
    HotelClipPath::clipId(['id' => '123']) === 123,
    'id casteado a entero'
);

check(
    preg_match('#^[a-z0-9][a-z0-9_-]*/[0-9]{4}-[0-9]{2}-[0-9]{2}/[0-9]+\.mp4$#',
        HotelClipPath::relative(['id' => 1, 'camera_code' => 'a', 'requested_at' => '2026-01-01'])) === 1,
    'la ruta cumple el contrato del gate'
);

echo "\n{$passed} ok, {$failed} fallos\n";
exit($failed === 0 ? 0 : 1);
