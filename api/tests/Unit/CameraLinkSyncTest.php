<?php
declare(strict_types=1);

/**
 * F149 / RF-575 — sincronización de vínculos cámara → habitación.
 *
 * Requiere base de datos. Trabaja sobre un layout temporal `t149c` con una
 * cámara y dos salas, y purga todo al terminar. Nunca borra vínculos.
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

echo "CameraLinkSyncTest (F149 / RF-575)\n";
echo str_repeat('=', 60) . "\n\n";

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    echo "  ⚠️  Sin base de datos: SKIP\n";
    exit(0);
}

$template = MapTemplate::fromFile(dirname(__DIR__, 2) . '/config/map/viavalentia.v1.json');
$service = new MapAssignmentService($pdo, $template);

// ── Layout real: todo sembrado, nada que crear ────────────────────────
$real = $service->syncCameraLinks('viavalentia', false);
check($real['to_create'] === [], 'el layout real no necesita vínculos nuevos');
check($real['created'] === 0, 'dry-run no crea nada');
check($real['applied'] === false, 'dry-run no aplica');

$byFloor = $service->syncCameraLinks('viavalentia', false, 3);
check($byFloor['to_create'] === [], 'filtro por planta 3: nada que crear');

// ── Layout temporal con huecos a propósito ────────────────────────────
$code = 't149c';
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$code}')");
$pdo->exec("DELETE FROM map_layouts WHERE code='{$code}'");
$pdo->exec("INSERT INTO map_layouts (code, name, template_file, template_version, template_sha256, revision)
            VALUES ('{$code}', 'Test vínculos', 'viavalentia.v1.json', 1, '" . str_repeat('c', 64) . "', 0)");
$layoutId = (int) $pdo->lastInsertId();

$camera = (int) $pdo->query('SELECT id FROM hotel_cameras WHERE code = "hotel-realm-ch1" LIMIT 1')->fetchColumn();
$room205 = (int) $pdo->query("SELECT id FROM rooms WHERE code='205' LIMIT 1")->fetchColumn();
$room201 = (int) $pdo->query("SELECT id FROM rooms WHERE code='201' LIMIT 1")->fetchColumn();
check($camera > 0 && $room205 > 0 && $room201 > 0, 'cámara ch1 y salas 205/201 disponibles');

$ins = $pdo->prepare("INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
                      VALUES (:l, 2, :s, :k, :r, :c, 1)");
$ins->execute([':l' => $layoutId, ':s' => 'C1', ':k' => 'CAMERA', ':r' => null, ':c' => $camera]);
$ins->execute([':l' => $layoutId, ':s' => 'H05', ':k' => 'ROOM', ':r' => $room205, ':c' => null]);
$ins->execute([':l' => $layoutId, ':s' => 'H01', ':k' => 'ROOM', ':r' => $room201, ':c' => null]);

// Se eliminan los vínculos previos de ch1 con 205/201 para simular los que faltan.
$pdo->exec("DELETE FROM hotel_camera_rooms WHERE camera_id={$camera} AND room_id IN ({$room205},{$room201})");

$dry = $service->syncCameraLinks($code, false, 2);
$pairs = array_map(static fn(array $l): string => $l['camera_id'] . '|' . $l['room_id'], $dry['to_create']);
check(in_array($camera . '|' . $room205, $pairs, true), 'detecta el vínculo que falta (205)');
check(in_array($camera . '|' . $room201, $pairs, true), 'detecta el vínculo que falta (201)');
check($dry['created'] === 0, 'el dry-run sigue sin crear');
$dryExtra = array_map(static fn(array $l): string => $l['camera_id'] . '|' . $l['room_id'], $dry['extra']);
check(!in_array($camera . '|' . $room205, $dryExtra, true), 'el vínculo esperado no se informa como extra');

$apply = $service->syncCameraLinks($code, true, 2);
check($apply['created'] >= 2, 'aplica y crea los vínculos que faltan', (string) $apply['created']);
$now = (int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_rooms WHERE camera_id={$camera} AND room_id IN ({$room205},{$room201})")->fetchColumn();
check($now === 2, 'los vínculos existen en la BD');

$again = $service->syncCameraLinks($code, true, 2);
check($again['to_create'] === [] && $again['created'] === 0, 'la segunda sincronización no crea nada');

// ── Un vínculo manual previo nunca se borra ───────────────────────────
$pdo->prepare("INSERT INTO hotel_camera_rooms (camera_id, room_id, coverage) VALUES (:c, :r, 'manual')
               ON DUPLICATE KEY UPDATE coverage='manual'")->execute([':c' => $camera, ':r' => $room205]);
$manual = (int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_rooms WHERE camera_id={$camera} AND room_id={$room205} AND coverage='manual'")->fetchColumn();
check($manual === 1, 'el vínculo manual de prueba existe');

$afterManual = $service->syncCameraLinks($code, true, 2);
check($afterManual['created'] === 0, 'un manual no se toca ni se duplica');
$stillManual = (int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_rooms WHERE camera_id={$camera} AND room_id={$room205} AND coverage='manual'")->fetchColumn();
check($stillManual === 1, 'el manual sigue ahí');

// ── `extra` informa pero no borra ─────────────────────────────────────
$pdo->prepare("INSERT INTO hotel_camera_rooms (camera_id, room_id, coverage) VALUES (:c, :r, 'direct')
               ON DUPLICATE KEY UPDATE coverage='direct'")->execute([':c' => $camera, ':r' => $room201]);
// El layout ya no incluye H01 -> ese vínculo sale como extra.
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id={$layoutId} AND slot_key='H01'");
$extra = $service->syncCameraLinks($code, true, 2);
$extraPairs = array_map(static fn(array $l): string => $l['camera_id'] . '|' . $l['room_id'], $extra['extra']);
check(in_array($camera . '|' . $room201, $extraPairs, true), 'informa del vínculo que sobra');
$stillThere = (int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_rooms WHERE camera_id={$camera} AND room_id={$room201}")->fetchColumn();
check($stillThere === 1, 'el vínculo extra no se borra');

// ── Limpieza ──────────────────────────────────────────────────────────
$pdo->exec("DELETE FROM hotel_camera_rooms WHERE camera_id={$camera} AND room_id={$room201}");
$pdo->exec("DELETE FROM hotel_camera_rooms WHERE camera_id={$camera} AND room_id={$room205}");
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id={$layoutId}");
$pdo->exec("DELETE FROM map_layouts WHERE id={$layoutId}");
// Se restauran los vínculos originales de la cámara real.
$pdo->prepare("INSERT IGNORE INTO hotel_camera_rooms (camera_id, room_id, coverage) VALUES (:c, :r, 'direct')")
    ->execute([':c' => $camera, ':r' => $room205]);
$pdo->prepare("INSERT IGNORE INTO hotel_camera_rooms (camera_id, room_id, coverage) VALUES (:c, :r, 'direct')")
    ->execute([':c' => $camera, ':r' => $room201]);
$restored = (int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_rooms WHERE camera_id={$camera} AND room_id IN ({$room205},{$room201})")->fetchColumn();
check($restored === 2, 'se restauran los vínculos reales de ch1');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
