<?php
declare(strict_types=1);

/**
 * F149 / RF-572, RF-574, RF-575 — planificador del seed.
 *
 * Comprueba, sin base de datos, que el plan contiene exactamente lo esperado:
 * 60 habitaciones, 75 asignaciones (60 salas + 15 cámaras) y 105 vínculos con
 * su calidad de visión. También valida el prefijo (tests) y la selección de
 * plantas.
 *
 * Run: php tests/Unit/MapSeedPlannerTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelMap\MapSeedPlanner;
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

$root = dirname(__DIR__, 2);
$template = MapTemplate::fromFile($root . '/config/map/viavalentia.v1.json');

echo "MapSeedPlannerTest (F149 / RF-572/574/575)\n";
echo str_repeat('=', 60) . "\n\n";

$plan = MapSeedPlanner::plan($template);

// ── Volumen ───────────────────────────────────────────────────────────
check(count($plan['rooms']) === 60, '60 habitaciones');
check(count($plan['room_assignments']) === 60, '60 asignaciones de sala');
check(count($plan['camera_assignments']) === 15, '15 asignaciones de cámara');
check(count($plan['camera_links']) === 105, '105 vínculos cámara→habitación');

// ── Códigos y plantas ─────────────────────────────────────────────────
$codes = array_map(static fn(array $r): string => $r['code'], $plan['rooms']);
check(count(array_unique($codes)) === 60, 'códigos únicos');
check(in_array('201', $codes, true) && in_array('220', $codes, true), 'planta 2: 201..220');
check(in_array('301', $codes, true) && in_array('320', $codes, true), 'planta 3: 301..320');
check(in_array('401', $codes, true) && in_array('420', $codes, true), 'planta 4: 401..420');

$byFloor = [];
foreach ($plan['rooms'] as $r) {
    $byFloor[$r['floor']] = ($byFloor[$r['floor']] ?? 0) + 1;
}
ksort($byFloor);
check($byFloor === [2 => 20, 3 => 20, 4 => 20], '20 habitaciones por planta', json_encode($byFloor));

$floorOf = static function (string $code): int {
    return (int) substr($code, 0, 1);
};
$badFloor = array_filter($plan['rooms'], static fn(array $r): bool => $floorOf($r['code']) !== $r['floor']);
check($badFloor === [], 'cada código lleva su planta (2xx→2, 3xx→3, 4xx→4)');

// ── Asignaciones ──────────────────────────────────────────────────────
$slots = [];
foreach ($plan['room_assignments'] as $a) {
    $slots[$a['floor'] . '/' . $a['slot']] = true;
}
check(count($slots) === 60, 'una posición de sala por planta (20 × 3)');
$camSlots = [];
foreach ($plan['camera_assignments'] as $a) {
    $camSlots[$a['floor'] . '/' . $a['slot']] = true;
}
check(count($camSlots) === 15, 'una posición de cámara por planta (5 × 3)');

// Correspondencia de canales según el croquis del operador.
$channelOf = static function (int $floor, string $slot) use ($plan): string {
    foreach ($plan['camera_assignments'] as $a) {
        if ($a['floor'] === $floor && $a['slot'] === $slot) {
            return $a['camera_code'];
        }
    }
    return '';
};
check($channelOf(2, 'C3') === 'hotel-realm-ch3', 'P2 · C3 = ch3 (ascensor)');
check($channelOf(3, 'C3') === 'hotel-realm-ch9', 'P3 · C3 = ch9 (ascensor)');
check($channelOf(4, 'C3') === 'hotel-realm-ch14', 'P4 · C3 = ch14 (ascensor)');
// F149.3: C1↔C2 y C4↔C5 llevan el canal real del croquis.
check($channelOf(2, 'C1') === 'hotel-realm-ch2', 'P2 · C1 = ch2');
check($channelOf(3, 'C2') === 'hotel-realm-ch7', 'P3 · C2 = ch7');
check($channelOf(4, 'C4') === 'hotel-realm-ch15', 'P4 · C4 = ch15');

// ── Coberturas ────────────────────────────────────────────────────────
$cov = ['direct' => 0, 'pillar' => 0, 'corridor' => 0];
foreach ($plan['camera_links'] as $l) {
    $cov[$l['coverage']] = ($cov[$l['coverage']] ?? 0) + 1;
}
ksort($cov);
check($cov === ['corridor' => 12, 'direct' => 81, 'pillar' => 12], 'coberturas 81 directas / 12 pilar / 12 pasillo', json_encode($cov));

$roomsWithCamera = [];
foreach ($plan['camera_links'] as $l) {
    $roomsWithCamera[$l['room_code']] = true;
}
check(count($roomsWithCamera) === 60, 'todas las habitaciones tienen al menos una cámara');

// Ningún vínculo duplicado.
$pairs = [];
$dup = false;
foreach ($plan['camera_links'] as $l) {
    $k = $l['camera_code'] . '|' . $l['room_code'];
    if (isset($pairs[$k])) {
        $dup = true;
    }
    $pairs[$k] = true;
}
check(!$dup, 'sin vínculos duplicados');

// Cobertura concreta: 205 vista por C1 y C2; 210 solo por C4 (pasillo) y C3? (según plantilla)
$covers = [];
foreach ($plan['camera_links'] as $l) {
    $covers[$l['room_code']][] = $l['camera_code'] . ':' . $l['coverage'];
}
check(in_array('hotel-realm-ch1:direct', $covers['205'] ?? [], true), '205 visto directo por C1 (ch1)');
check(in_array('hotel-realm-ch2:direct', $covers['205'] ?? [], true), '205 visto directo por C2 (ch2)');
check(in_array('hotel-realm-ch4:corridor', $covers['210'] ?? [], true), '210 cubierto de pasillo por C5 (ch4)');

// ── Prefijo y plantas ─────────────────────────────────────────────────
$prefixed = MapSeedPlanner::plan($template, [], 'T149-');
check($prefixed['rooms'][0]['code'] === 'T149-220', 'prefijo aplicado al código', $prefixed['rooms'][0]['code']);
check(count($prefixed['camera_links']) === 105, 'el prefijo no cambia los vínculos');

$only2 = MapSeedPlanner::plan($template, [2]);
check(count($only2['rooms']) === 20 && count($only2['camera_assignments']) === 5, 'solo planta 2 → 20 salas y 5 cámaras');
check(count($only2['camera_links']) === 35, 'solo planta 2 → 35 vínculos');

// ── Determinismo e idempotencia del plan ──────────────────────────────
$a = json_encode(MapSeedPlanner::plan($template));
$b = json_encode(MapSeedPlanner::plan($template));
check($a === $b, 'el plan es determinista');

// ── Planta desconocida ────────────────────────────────────────────────
$threw = false;
try {
    MapSeedPlanner::plan($template, [9]);
} catch (\InvalidArgumentException $e) {
    $threw = true;
}
check($threw, 'planta fuera de la plantilla → excepción');

// ── Resumen ───────────────────────────────────────────────────────────
$sum = MapSeedPlanner::summary($plan);
check((int) $sum['rooms'] === 60 && (int) $sum['camera_links'] === 105, 'summary coherente');
check(str_contains((string) $sum['coverage'], 'direct'), 'summary incluye coberturas');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
