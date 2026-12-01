<?php
declare(strict_types=1);

/**
 * F192 — semántica de Range de los clips (RF-776).
 *
 * Local y remoto comparten esta función: si cambia, cambia para los dos.
 *
 *   php tests/Unit/HotelClipRangeTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelCameras\HotelClipRange;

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

echo "F192 · HotelClipRange\n";

$size = 1000;

check(HotelClipRange::parse(null, $size)['type'] === 'none', 'sin cabecera → 200');
check(HotelClipRange::parse('', $size)['type'] === 'none', 'cabecera vacía → 200');
check(HotelClipRange::parse('bytes=0-99', $size) === ['type' => 'range', 'start' => 0, 'end' => 99, 'length' => 100], 'rango normal');
check(HotelClipRange::parse('bytes=900-', $size) === ['type' => 'range', 'start' => 900, 'end' => 999, 'length' => 100], 'rango abierto');
check(HotelClipRange::parse('bytes=-100', $size) === ['type' => 'range', 'start' => 900, 'end' => 999, 'length' => 100], 'sufijo');
check(HotelClipRange::parse('bytes=0-5000', $size)['end'] === 999, 'fin fuera de rango se recorta');
check(HotelClipRange::parse('bytes=1000-', $size)['type'] === 'invalid', 'inicio fuera de rango → 416');
check(HotelClipRange::parse('bytes=500-400', $size)['type'] === 'invalid', 'inicio > fin → 416');
check(HotelClipRange::parse('bytes=0-1,5-6', $size)['type'] === 'none', 'multi-rango se ignora');
check(HotelClipRange::parse('pages=1-2', $size)['type'] === 'none', 'unidad no válida se ignora');
check(HotelClipRange::parse('bytes=0-0', $size) === ['type' => 'range', 'start' => 0, 'end' => 0, 'length' => 1], 'un solo byte');
check(HotelClipRange::parse('bytes=0-', 0)['type'] === 'none', 'tamaño 0');

echo "\n{$passed} ok, {$failed} fallos\n";
exit($failed === 0 ? 0 : 1);
