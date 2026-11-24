<?php
declare(strict_types=1);

/**
 * F152 / RF-622, RF-623, RF-624 — planificador puro de vínculos cámara→hueco.
 *
 * Sin base de datos: trabaja sobre estructuras calculadas.
 *
 * Run: php tests/Unit/CameraSlotPlannerTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelCameras\CameraSlotPlanner;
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

echo "CameraSlotPlannerTest (F152 / RF-624, RF-626)\n";
echo str_repeat('=', 60) . "\n\n";

$template = MapTemplate::fromFile(dirname(__DIR__, 2) . '/config/map/viavalentia.v1.json');
$suffixes = [];
$roomSlotKeys = [];
foreach ($template->roomSlots() as $slot) {
    $suffixes[(string) $slot['key']] = (int) $slot['suffix'];
    $roomSlotKeys[] = (string) $slot['key'];
}

// ── Hueco equivalente al código de habitación ─────────────────────────
$t201 = CameraSlotPlanner::targetFromCode('201', $suffixes);
check($t201 === ['floor' => 2, 'slot_key' => 'H20'], 'la 201 es planta 2 / H20 (hueco 201)');
$t220 = CameraSlotPlanner::targetFromCode('220', $suffixes);
check($t220 === ['floor' => 2, 'slot_key' => 'H01'], 'la 220 es planta 2 / H01');
$t303 = CameraSlotPlanner::targetFromCode('303', $suffixes);
check($t303 === ['floor' => 3, 'slot_key' => 'H18'], 'la 303 es planta 3 / H18');
$t420 = CameraSlotPlanner::targetFromCode('420', $suffixes);
check($t420 === ['floor' => 4, 'slot_key' => 'H01'], 'la 420 es planta 4 / H01');
check(CameraSlotPlanner::targetFromCode('HOTEL1', $suffixes) === null, 'un código no numérico no resuelve por código');
check(CameraSlotPlanner::targetFromCode('299', $suffixes) === null, 'un sufijo inexistente no resuelve');

// ── Migración: código, posición actual y descartes ────────────────────
$links = [
    ['camera_id' => 4, 'room_id' => 1211, 'room_code' => '201', 'coverage' => 'direct'],
    ['camera_id' => 6, 'room_id' => 1211, 'room_code' => '201', 'coverage' => 'corridor'],
    ['camera_id' => 9, 'room_id' => 1233, 'room_code' => '303', 'coverage' => 'direct'],
    ['camera_id' => 7, 'room_id' => 489, 'room_code' => 'HOTEL1', 'coverage' => 'manual'],
    ['camera_id' => 1, 'room_id' => 12, 'room_code' => 'PROTO2', 'coverage' => 'manual'],
];
$slotByRoom = [1211 => ['floor' => 2, 'slot_key' => 'H20']];
$plan = CameraSlotPlanner::migrationPlan($links, $slotByRoom, $suffixes);

$byCam = [];
foreach ($plan['migrate'] as $row) {
    $byCam[$row['camera_id']] = $row;
}
check(count($plan['migrate']) === 3, 'migra 3 vínculos con hueco');
check(count($plan['discarded']) === 2, 'descarta los 2 vínculos sin hueco');
check(($byCam[4]['floor'] ?? 0) === 2 && ($byCam[4]['slot_key'] ?? '') === 'H20', 'la cámara de la 201 va al hueco 201');
check(($byCam[4]['coverage'] ?? '') === 'direct', 'la cobertura direct se conserva');
check(($byCam[6]['slot_key'] ?? '') === 'H20' && ($byCam[6]['coverage'] ?? '') === 'corridor', 'la segunda cámara del 201 conserva corridor');
check(($byCam[9]['floor'] ?? 0) === 3 && ($byCam[9]['slot_key'] ?? '') === 'H18', 'las cámaras de la 303 van al hueco 303');
check(($byCam[7]['floor'] ?? 0) === 0, 'HOTEL1 no está en el plano y su vínculo se descarta');
check($plan['migrate'][0]['source'] === 'room_code', 'el origen del vínculo numérico es el código');

$proto = array_values(array_filter($plan['discarded'], static fn(array $r): bool => $r['room_code'] === 'PROTO2'));
check(count($proto) === 1 && $proto[0]['reason'] === 'room_not_in_plan', 'PROTO2 se descarta por no estar en el plano');

// Posición actual cuando el código no sirve (sala especial en un hueco).
$plan2 = CameraSlotPlanner::migrationPlan(
    [['camera_id' => 7, 'room_id' => 489, 'room_code' => 'HOTEL1', 'coverage' => 'manual']],
    [489 => ['floor' => 3, 'slot_key' => 'H18']],
    $suffixes
);
check($plan2['migrate'][0]['floor'] === 3 && $plan2['migrate'][0]['slot_key'] === 'H18', 'una sala sin código numérico usa su hueco actual');
check($plan2['migrate'][0]['source'] === 'current_slot', 'el origen es la posición actual');
check($plan2['discarded'] === [], 'no se descarta nada cuando hay hueco');

// ── Deduplicación y preferencia de cobertura ──────────────────────────
$dup = CameraSlotPlanner::migrationPlan(
    [
        ['camera_id' => 4, 'room_id' => 1, 'room_code' => '201', 'coverage' => 'corridor'],
        ['camera_id' => 4, 'room_id' => 2, 'room_code' => '201', 'coverage' => 'manual'],
    ],
    [],
    $suffixes
);
check(count($dup['migrate']) === 1, 'el mismo par cámara/hueco no se duplica');
check($dup['migrate'][0]['coverage'] === 'manual', 'la cobertura manual gana a corridor');
check(count($dup['conflicts']) === 1, 'el conflicto queda informado');

// ── Plantilla: expected + diff ────────────────────────────────────────
$covers = [];
foreach ($template->cameraSlots() as $cam) {
    $covers[(string) $cam['key']] = array_map(
        static fn(array $c): array => ['slot' => (string) $c['slot'], 'coverage' => (string) $c['coverage']],
        $cam['covers'] ?? []
    );
}
$expected = CameraSlotPlanner::expectedFromTemplate(
    [['floor' => 2, 'camera_slot_key' => 'C1', 'camera_id' => 4]],
    $covers,
    $roomSlotKeys
);
check(count($expected) === 7, 'C1 declara 7 huecos');
check($expected[0]['coverage'] === 'direct', 'el primer hueco de C1 es direct');
check(
    count(array_filter($expected, static fn(array $r): bool => $r['coverage'] === 'pillar')) === 1,
    'C1 tiene un hueco pillar'
);

$diff = CameraSlotPlanner::diff($expected, []);
check(count($diff['to_create']) === 7 && $diff['to_delete'] === [], 'sin vínculos, todos se crean');
$existing = [
    $expected[0] + [],
    ['floor' => 2, 'slot_key' => 'H09', 'camera_id' => 4, 'coverage' => 'manual'],
    ['floor' => 2, 'slot_key' => 'H10', 'camera_id' => 4, 'coverage' => 'corridor'],
];
$diff2 = CameraSlotPlanner::diff($expected, $existing);
check(count($diff2['to_create']) === 6, 'los esperados que faltan se crean');
check(count($diff2['extra']) === 2, 'los no declarados salen como extra');
check(count($diff2['to_delete']) === 1, 'solo el extra no manual es candidato a borrado');
check($diff2['to_delete'][0]['slot_key'] === 'H10', 'el candidato es el corridor, no el manual');

check(CameraSlotPlanner::normalizeCoverage('PILLAR') === 'pillar', 'la cobertura se normaliza');
check(CameraSlotPlanner::normalizeCoverage('raro') === 'manual', 'una cobertura desconocida cae en manual');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
