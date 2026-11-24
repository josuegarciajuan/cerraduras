<?php
declare(strict_types=1);

/**
 * F149.3 / RF-612…RF-616 — orientación real del plano «Vía Valentia».
 *
 * El croquis real está espejado en Z respecto a la geometría base: la 201 va
 * donde se dibujó la 220 y los pares de cámaras C1/C2 y C4/C5 llevan el canal
 * contrario. Este test fija esa correspondencia para que no vuelva a invertirse.
 *
 * Run: php tests/Unit/MapOrientationTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelMap\MapTemplate;

$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}\n";
}

function check(bool $cond, string $msg): void
{
    $cond ? pass($msg) : fail($msg);
}

$template = MapTemplate::fromFile(__DIR__ . '/../../config/map/viavalentia.v1.json');
$errors = $template->validate();
check($errors === [], 'la plantilla sigue siendo válida');

// ── Habitaciones: el sufijo se invierte respecto a la posición geométrica ──
$suffixByKey = [];
foreach ($template->roomSlots() as $slot) {
    $suffixByKey[(string) $slot['key']] = (string) $slot['suffix'];
}
$total = count($suffixByKey);
check($total === 20, 'hay 20 posiciones de habitación');

$mirrorOk = true;
foreach ($suffixByKey as $key => $suffix) {
    $n = (int) substr((string) $key, 1);
    $expected = str_pad((string) ($total + 1 - $n), 2, '0', STR_PAD_LEFT);
    if ($suffix !== $expected) {
        $mirrorOk = false;
        echo "      {$key}: sufijo {$suffix}, se esperaba {$expected}\n";
    }
}
check($mirrorOk, 'H01 lleva la 20 y H20 lleva la 01 (espejo Z)');
check($suffixByKey['H01'] === '20', 'H01 = habitación 20');
check($suffixByKey['H20'] === '01', 'H20 = habitación 01');

$suffixSet = array_values($suffixByKey);
sort($suffixSet);
$expectedSet = [];
for ($i = 1; $i <= 20; $i++) {
    $expectedSet[] = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
}
check($suffixSet === $expectedSet, 'los sufijos 01..20 siguen completos y sin repetir');

// ── Cámaras: C1↔C2 y C4↔C5 por planta, C3 no cambia ─────────────────────
$channels = $template->cameraChannels();
$expectedChannels = [
    '2' => ['C1' => 'hotel-realm-ch2', 'C2' => 'hotel-realm-ch1', 'C3' => 'hotel-realm-ch3', 'C4' => 'hotel-realm-ch5', 'C5' => 'hotel-realm-ch4'],
    '3' => ['C1' => 'hotel-realm-ch6', 'C2' => 'hotel-realm-ch7', 'C3' => 'hotel-realm-ch9', 'C4' => 'hotel-realm-ch8', 'C5' => 'hotel-realm-ch10'],
    '4' => ['C1' => 'hotel-realm-ch12', 'C2' => 'hotel-realm-ch11', 'C3' => 'hotel-realm-ch14', 'C4' => 'hotel-realm-ch15', 'C5' => 'hotel-realm-ch13'],
];

check(array_keys($channels) === array_keys($expectedChannels), 'hay canales para las 3 plantas');
foreach ($expectedChannels as $floor => $expected) {
    $actual = $channels[$floor] ?? [];
    check($actual === $expected, "planta {$floor}: C1↔C2 y C4↔C5 con el canal correcto");
}

// Cada planta usa los 5 canales sin repetir.
foreach ($expectedChannels as $floor => $expected) {
    $unique = array_values(array_unique(array_values($expected)));
    check(count($unique) === 5, "planta {$floor}: 5 canales distintos");
}

// ── Cobertura: las 20 habitaciones siguen cubiertas ─────────────────────
$covered = [];
foreach ($template->cameraSlots() as $cam) {
    foreach (($cam['covers'] ?? []) as $cover) {
        $covered[(string) $cover['slot']] = true;
    }
}
check(count($covered) === 20, 'las 20 posiciones siguen teniendo cámara');

echo "\n============================================================\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
