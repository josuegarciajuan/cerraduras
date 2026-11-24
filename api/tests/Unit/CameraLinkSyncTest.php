<?php
declare(strict_types=1);

/**
 * F152 / RF-626 — sincronización de vínculos cámara → hueco.
 *
 * Requiere base de datos. Trabaja sobre un layout temporal `t152c` con una
 * cámara y dos huecos, y purga todo al terminar. Nunca borra `manual`.
 *
 * Run: php tests/Unit/CameraLinkSyncTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelMap\MapAssignmentService;
use App\Domain\HotelMap\MapTemplate;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../../.env');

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

echo "CameraLinkSyncTest (F152 / RF-626)\n";
echo str_repeat('=', 60) . "\n\n";

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    echo "  ⚠️  Sin base de datos: SKIP\n";
    exit(0);
}

$template = MapTemplate::fromFile(dirname(__DIR__, 2) . '/config/map/viavalentia.v1.json');
$service = new MapAssignmentService($pdo, $template);

// ── Layout temporal con huecos a propósito ────────────────────────────
$code = 't152c';
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$code}')");
$pdo->exec("DELETE FROM map_layouts WHERE code='{$code}'");
$pdo->exec("INSERT INTO map_layouts (code, name, template_file, template_version, template_sha256, revision)
            VALUES ('{$code}', 'Test cámaras por hueco', 'viavalentia.v1.json', 1, '" . str_repeat('c', 64) . "', 0)");
$layoutId = (int) $pdo->lastInsertId();
$pdo->exec("DELETE FROM hotel_camera_slots WHERE layout_id = {$layoutId}");

$camera = (int) $pdo->query('SELECT id FROM hotel_cameras WHERE code = "hotel-realm-ch1" LIMIT 1')->fetchColumn();
$room205 = (int) $pdo->query("SELECT id FROM rooms WHERE code='205' LIMIT 1")->fetchColumn();
$room201 = (int) $pdo->query("SELECT id FROM rooms WHERE code='201' LIMIT 1")->fetchColumn();
check($camera > 0 && $room205 > 0 && $room201 > 0, 'cámara ch1 y salas 205/201 disponibles');

$ins = $pdo->prepare("INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
                      VALUES (:l, 2, :s, :k, :r, :c, 1)");
$ins->execute([':l' => $layoutId, ':s' => 'C1', ':k' => 'CAMERA', ':r' => null, ':c' => $camera]);
$ins->execute([':l' => $layoutId, ':s' => 'H05', ':k' => 'ROOM', ':r' => $room205, ':c' => null]);
$ins->execute([':l' => $layoutId, ':s' => 'H01', ':k' => 'ROOM', ':r' => $room201, ':c' => null]);

$slotCount = static function (int $layoutId, string $slot, string $coverage = '') use ($pdo, $camera): int {
    $sql = "SELECT COUNT(*) FROM hotel_camera_slots WHERE layout_id={$layoutId} AND slot_key='{$slot}' AND camera_id={$camera}";
    if ($coverage !== '') {
        $sql .= " AND coverage='{$coverage}'";
    }
    return (int) $pdo->query($sql)->fetchColumn();
};

$dry = $service->syncCameraLinks($code, false, 2);
$pairs = array_map(static fn(array $l): string => $l['slot_key'] . '|' . $l['camera_id'], $dry['to_create']);
check(in_array('H05|' . $camera, $pairs, true), 'detecta el hueco H05 sin cámara');
check(in_array('H01|' . $camera, $pairs, true), 'detecta el hueco H01 sin cámara');
check($dry['created'] === 0, 'el dry-run no crea');
check($slotCount($layoutId, 'H05') === 0, 'el dry-run no escribe en la BD');

$apply = $service->syncCameraLinks($code, true, 2);
check($apply['created'] >= 2, 'aplica y crea los vínculos que faltan');
check($slotCount($layoutId, 'H05') === 1, 'el hueco H05 tiene la cámara');
check($slotCount($layoutId, 'H01') === 1, 'el hueco H01 tiene la cámara');

$again = $service->syncCameraLinks($code, true, 2);
check($again['to_create'] === [] && $again['created'] === 0, 'la segunda sincronización no crea nada');

// ── Un vínculo manual previo nunca se sobrescribe ni se borra ─────────
$pdo->prepare("UPDATE hotel_camera_slots SET coverage='manual'
                WHERE layout_id=:l AND slot_key='H05' AND camera_id=:c")
    ->execute([':l' => $layoutId, ':c' => $camera]);
check($slotCount($layoutId, 'H05', 'manual') === 1, 'el vínculo manual de prueba existe');

$afterManual = $service->syncCameraLinks($code, true, 2);
check($afterManual['created'] === 0, 'un manual no se duplica');
check($slotCount($layoutId, 'H05', 'manual') === 1, 'el manual conserva su cobertura');

// ── `extra` informa; `prune` borra solo lo no manual ──────────────────
// La cámara pasa de la posición C1 (cubre H01) a C2 (no lo cubre): H01 sobra.
$pdo->exec("UPDATE map_slot_assignments SET slot_key='C2' WHERE layout_id={$layoutId} AND slot_key='C1'");
$extra = $service->syncCameraLinks($code, false, 2);
$extraPairs = array_map(static fn(array $l): string => $l['slot_key'] . '|' . $l['camera_id'], $extra['extra']);
check(in_array('H01|' . $camera, $extraPairs, true), 'informa del vínculo que sobra');

$noPrune = $service->syncCameraLinks($code, true, 2);
check($slotCount($layoutId, 'H01') === 1, 'sin prune el vínculo extra no se borra');

$prune = $service->syncCameraLinks($code, true, 2, true);
check($prune['deleted'] >= 1, 'con prune elimina el vínculo no manual');
check($slotCount($layoutId, 'H01') === 0, 'el hueco H01 queda sin cámara');
check($slotCount($layoutId, 'H05', 'manual') === 1, 'el manual sobrevive al prune');

// ── Limpieza ──────────────────────────────────────────────────────────
$pdo->exec("DELETE FROM hotel_camera_slots WHERE layout_id={$layoutId}");
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id={$layoutId}");
$pdo->exec("DELETE FROM map_layouts WHERE id={$layoutId}");
check((int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_slots WHERE layout_id={$layoutId}")->fetchColumn() === 0, 'limpieza del layout temporal');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
