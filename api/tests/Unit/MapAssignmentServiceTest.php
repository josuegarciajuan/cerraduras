<?php
declare(strict_types=1);

/**
 * F149 / RF-574, RF-581, RF-587 — edición de asignaciones del plano.
 *
 * Requiere base de datos (usa un layout temporal `t149u` que purga al final).
 * Si no hay BD, se marca SKIP.
 *
 * Run: php tests/Unit/MapAssignmentServiceTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelMap\MapAssignmentService;
use App\Domain\HotelMap\MapTemplate;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;
use App\Support\Errors\ConflictException;
use App\Support\Errors\NotFoundException;
use App\Support\Errors\UnprocessableException;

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

function codeOf(callable $fn): ?string
{
    try {
        $fn();
        return null;
    } catch (ConflictException | UnprocessableException | NotFoundException $e) {
        return $e->errorCode();
    } catch (Throwable $e) {
        return 'unexpected:' . get_class($e);
    }
}

echo "MapAssignmentServiceTest (F149 / RF-574/581/587)\n";
echo str_repeat('=', 60) . "\n\n";

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    echo "  ⚠️  Sin base de datos: SKIP\n";
    exit(0);
}

$template = MapTemplate::fromFile(dirname(__DIR__, 2) . '/config/map/viavalentia.v1.json');
$service = new MapAssignmentService($pdo, $template);
$code = 't149u';

// Limpieza previa.
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$code}')");
$pdo->exec("DELETE FROM map_assignment_history WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$code}')");
$pdo->exec("DELETE FROM map_layouts WHERE code='{$code}'");
$pdo->exec("INSERT INTO map_layouts (code, name, template_file, template_version, template_sha256, revision)
            VALUES ('{$code}', 'Test F149', 'viavalentia.v1.json', 1, '" . str_repeat('a', 64) . "', 0)");
$layoutId = (int) $pdo->lastInsertId();

$roomA = (int) $pdo->query("SELECT id FROM rooms WHERE code='101' LIMIT 1")->fetchColumn();
$roomB = (int) $pdo->query("SELECT id FROM rooms WHERE code='102' LIMIT 1")->fetchColumn();
$camera = (int) $pdo->query('SELECT id FROM hotel_cameras WHERE archived_at IS NULL ORDER BY id LIMIT 1')->fetchColumn();
check($roomA > 0 && $roomB > 0 && $camera > 0, 'salas y cámara de prueba disponibles');

// ── Inventario ────────────────────────────────────────────────────────
$inv = $service->inventory($code);
$codesInv = array_column($inv['rooms'], 'code');
check(in_array('101', $codesInv, true) && in_array('102', $codesInv, true), 'inventory lista las salas sin colocar');

// ── Asignación válida ─────────────────────────────────────────────────
$res = $service->apply($code, 0, [
    ['floor' => 2, 'slot_key' => 'H01', 'kind' => 'ROOM', 'room_id' => $roomA],
    ['floor' => 2, 'slot_key' => 'C1', 'kind' => 'CAMERA', 'camera_id' => $camera],
], 'test', 'unit');
check($res['revision'] === 1, 'la revisión sube a 1');
check($res['applied'] === 2, 'aplica 2 cambios');
check($res['orphaned'] === [], 'sin huérfanas');

$inv2 = $service->inventory($code);
check(!in_array('101', array_column($inv2['rooms'], 'code'), true), 'la sala asignada sale del inventario');
check($camera > 0 && !in_array($camera, array_column($inv2['cameras'], 'camera_id'), true), 'la cámara asignada sale del inventario');

// ── Concurrencia optimista ────────────────────────────────────────────
$code409 = codeOf(fn() => $service->apply($code, 0, [
    ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'ROOM', 'room_id' => $roomB],
]));
check($code409 === 'revision_conflict', 'revisión antigua → revision_conflict', (string) $code409);

// ── Tipo de posición ──────────────────────────────────────────────────
$codeKind = codeOf(fn() => $service->apply($code, 1, [
    ['floor' => 2, 'slot_key' => 'C2', 'kind' => 'ROOM', 'room_id' => $roomB],
]));
check($codeKind === 'slot_kind_mismatch', 'sala en posición de cámara → slot_kind_mismatch', (string) $codeKind);

$codeKind2 = codeOf(fn() => $service->apply($code, 1, [
    ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'CAMERA', 'camera_id' => $camera],
]));
check($codeKind2 === 'slot_kind_mismatch', 'cámara en posición de sala → slot_kind_mismatch', (string) $codeKind2);

// ── Duplicados ────────────────────────────────────────────────────────
$codeDup = codeOf(fn() => $service->apply($code, 1, [
    ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'ROOM', 'room_id' => $roomA],
]));
check($codeDup === 'duplicate_assignment', 'la misma sala en otra posición → duplicate_assignment', (string) $codeDup);

$codeDupSlot = codeOf(fn() => $service->apply($code, 1, [
    ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'ROOM', 'room_id' => $roomB],
    ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'ROOM', 'room_id' => $roomB],
]));
check($codeDupSlot === 'duplicate_slot', 'la misma posición dos veces → duplicate_slot', (string) $codeDupSlot);

$codeUnknownSlot = codeOf(fn() => $service->apply($code, 1, [
    ['floor' => 2, 'slot_key' => 'H99', 'kind' => 'ROOM', 'room_id' => $roomB],
]));
check($codeUnknownSlot === 'unknown_slot', 'posición inexistente → unknown_slot', (string) $codeUnknownSlot);

$codeUnknownRoom = codeOf(fn() => $service->apply($code, 1, [
    ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'ROOM', 'room_id' => 999999],
]));
check($codeUnknownRoom === 'unknown_room', 'sala inexistente → unknown_room', (string) $codeUnknownRoom);

$codeUnknownCam = codeOf(fn() => $service->apply($code, 1, [
    ['floor' => 2, 'slot_key' => 'C2', 'kind' => 'CAMERA', 'camera_id' => 999999],
]));
check($codeUnknownCam === 'unknown_camera', 'cámara inexistente → unknown_camera', (string) $codeUnknownCam);

$codeEmpty = codeOf(fn() => $service->apply($code, 1, []));
check($codeEmpty === 'empty_changes', 'sin cambios → empty_changes', (string) $codeEmpty);

// ── Sustitución y liberación ──────────────────────────────────────────
$res2 = $service->apply($code, 1, [
    ['floor' => 2, 'slot_key' => 'H01', 'kind' => 'ROOM', 'room_id' => $roomB],
], 'test', 'unit');
check($res2['revision'] === 2, 'sustituir sube la revisión');

$res3 = $service->apply($code, 2, [
    ['floor' => 2, 'slot_key' => 'H01', 'kind' => 'ROOM', 'room_id' => null],
], 'test', 'unit');
check($res3['revision'] === 3, 'liberar el hueco sube la revisión');
$left = (int) $pdo->query("SELECT COUNT(*) FROM map_slot_assignments WHERE layout_id={$layoutId} AND slot_key='H01'")->fetchColumn();
check($left === 0, 'el hueco liberado desaparece');
$inv3 = $service->inventory($code);
check(in_array('102', array_column($inv3['rooms'], 'code'), true), 'la sala liberada vuelve al inventario');

// ── Historial ─────────────────────────────────────────────────────────
$history = (int) $pdo->query("SELECT COUNT(*) FROM map_assignment_history WHERE layout_id={$layoutId}")->fetchColumn();
check($history === 3, 'el historial guarda las 3 revisiones', (string) $history);
$actor = (string) $pdo->query("SELECT actor FROM map_assignment_history WHERE layout_id={$layoutId} ORDER BY id DESC LIMIT 1")->fetchColumn();
check($actor === 'test', 'el historial guarda el actor', $actor);
$origin = (string) $pdo->query("SELECT origin FROM map_assignment_history WHERE layout_id={$layoutId} ORDER BY id DESC LIMIT 1")->fetchColumn();
check($origin === 'unit', 'el historial guarda el origen', $origin);

// ── Huérfanas ─────────────────────────────────────────────────────────
$pdo->prepare("INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
               VALUES (:l, 9, 'H99', 'ROOM', :r, NULL, 1)")->execute([':l' => $layoutId, ':r' => $roomB]);
$res4 = $service->apply($code, 3, [
    ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'ROOM', 'room_id' => $roomA],
], 'test', 'unit');
check(count($res4['orphaned']) === 1, 'detecta la asignación huérfana', json_encode($res4['orphaned']));

// ── Layout inexistente ────────────────────────────────────────────────
$missingOk = false;
try {
    $service->apply('no-existe', 0, [
        ['floor' => 2, 'slot_key' => 'H01', 'kind' => 'ROOM', 'room_id' => $roomA],
    ]);
} catch (NotFoundException $e) {
    $details = $e->errorDetails() ?? [];
    $missingOk = ($details['layout'] ?? '') === 'no-existe';
} catch (Throwable $e) {
    $missingOk = false;
}
check($missingOk, 'layout inexistente → not_found/layout_not_found');

// ── Limpieza ──────────────────────────────────────────────────────────
$pdo->exec("DELETE FROM map_assignment_history WHERE layout_id={$layoutId}");
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id={$layoutId}");
$pdo->exec("DELETE FROM map_layouts WHERE id={$layoutId}");
$left = (int) $pdo->query("SELECT COUNT(*) FROM map_layouts WHERE code='{$code}'")->fetchColumn();
check($left === 0, 'limpieza del layout temporal');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
