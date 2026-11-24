<?php
declare(strict_types=1);

/**
 * F152 / RF-622, RF-623 — resolución habitación → hueco → cámaras.
 *
 * Requiere base de datos: usa un layout temporal `t152r` y purga al terminar.
 *
 * Run: php tests/Unit/CameraTargetResolverTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelCameras\CameraTargetResolver;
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

echo "CameraTargetResolverTest (F152 / RF-622, RF-623)\n";
echo str_repeat('=', 60) . "\n\n";

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    echo "  ⚠️  Sin base de datos: SKIP\n";
    exit(0);
}

$template = MapTemplate::fromFile(dirname(__DIR__, 2) . '/config/map/viavalentia.v1.json');
$code = 't152r';
$pdo->exec("DELETE FROM hotel_camera_slots WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$code}')");
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$code}')");
$pdo->exec("DELETE FROM map_layouts WHERE code='{$code}'");
$pdo->exec("INSERT INTO map_layouts (code, name, template_file, template_version, template_sha256, revision)
            VALUES ('{$code}', 'Test resolver', 'viavalentia.v1.json', 1, '" . str_repeat('r', 64) . "', 0)");
$layoutId = (int) $pdo->lastInsertId();
$resolver = new CameraTargetResolver($pdo, $template, $code);

// ── Identidad del hueco ───────────────────────────────────────────────
check($resolver->slotCode(2, 'H20') === 201, 'planta 2 / H20 es el hueco 201');
check($resolver->slotCode(2, 'H01') === 220, 'planta 2 / H01 es el hueco 220');
check($resolver->slotCode(3, 'H18') === 303, 'planta 3 / H18 es el hueco 303');
check($resolver->slotCode(0, 'H20') === null, 'la planta 0 no produce hueco');
check($resolver->slotCode(2, 'H99') === null, 'un slot fuera de plantilla no produce hueco');
check($resolver->slotExists('H20') && !$resolver->slotExists('H99'), 'slotExists distingue la plantilla');
check($resolver->layoutCode() === $code, 'el layout se fija en el constructor');
check(CameraTargetResolver::normalizeLayoutCode('') === CameraTargetResolver::DEFAULT_LAYOUT, 'sin valor usa viavalentia');

// ── Habitación sin hueco → sin cámaras ────────────────────────────────
$room205 = (int) $pdo->query("SELECT id FROM rooms WHERE code='205' LIMIT 1")->fetchColumn();
$room201 = (int) $pdo->query("SELECT id FROM rooms WHERE code='201' LIMIT 1")->fetchColumn();
check($room205 > 0 && $room201 > 0, 'salas 205 y 201 disponibles');
check($resolver->slotForRoom($room205) === null, 'una sala sin hueco no tiene slot');
check($resolver->camerasForRoom($room205) === [], 'una sala sin hueco no tiene cámaras');

$cam4 = (int) $pdo->query('SELECT id FROM hotel_cameras WHERE code = "hotel-realm-ch1" LIMIT 1')->fetchColumn();
$cam6 = (int) $pdo->query('SELECT id FROM hotel_cameras WHERE code = "hotel-realm-ch3" LIMIT 1')->fetchColumn();
$cam7 = (int) $pdo->query('SELECT id FROM hotel_cameras WHERE code = "hotel-realm-ch5" LIMIT 1')->fetchColumn();
$camOff = (int) $pdo->query('SELECT id FROM hotel_cameras WHERE code = "hotel-realm-ch9" LIMIT 1')->fetchColumn();
check($cam4 > 0 && $cam6 > 0 && $cam7 > 0 && $camOff > 0, 'cámaras de prueba disponibles');

// H20 (hueco 201) con dos cámaras; H05 con una deshabilitada.
$pdo->prepare("INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
               VALUES (:l, 2, 'H20', 'ROOM', :r, NULL, 1)")->execute([':l' => $layoutId, ':r' => $room201]);
$pdo->prepare("INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
               VALUES (:l, 2, 'H05', 'ROOM', :r, NULL, 1)")->execute([':l' => $layoutId, ':r' => $room205]);
$pdo->exec("UPDATE hotel_cameras SET enabled=0 WHERE id={$camOff}");
$ins = $pdo->prepare('INSERT INTO hotel_camera_slots (layout_id, floor, slot_key, camera_id, coverage) VALUES (:l, 2, :s, :c, :v)');
$ins->execute([':l' => $layoutId, ':s' => 'H20', ':c' => $cam4, ':v' => 'direct']);
$ins->execute([':l' => $layoutId, ':s' => 'H20', ':c' => $cam6, ':v' => 'corridor']);
$ins->execute([':l' => $layoutId, ':s' => 'H05', ':c' => $cam7, ':v' => 'pillar']);
$ins->execute([':l' => $layoutId, ':s' => 'H05', ':c' => $camOff, ':v' => 'direct']);

$slot = $resolver->slotForRoom($room201);
check($slot !== null && $slot['slot_code'] === 201 && $slot['slot_key'] === 'H20', 'la 201 resuelve al hueco 201');
check($slot['layout_id'] === $layoutId, 'el slot trae el layout');

$cams = $resolver->camerasForRoom($room201);
$ids = array_map(static fn(array $c): int => (int) $c['id'], $cams);
sort($ids);
check($ids === [$cam4, $cam6], 'la 201 devuelve las dos cámaras del hueco');
check(($cams[0]['coverage'] ?? '') !== '', 'el resolver devuelve la cobertura del vínculo');

$enabled = $resolver->camerasForRoom($room205, true);
check(count($enabled) === 1 && (int) $enabled[0]['id'] === $cam7, 'onlyEnabled excluye la cámara deshabilitada');

$slots = $resolver->slotsForCamera($cam4);
check(count($slots) === 1 && $slots[0]['label'] === '201', 'la cámara informa su hueco con etiqueta 201');
check($slots[0]['room_code'] === '201', 'el hueco informa la sala que lo ocupa');
check($slots[0]['coverage'] === 'direct', 'el hueco informa la cobertura');

// La habitación se mueve a otro hueco: las cámaras se quedan en el hueco.
$pdo->prepare("UPDATE map_slot_assignments SET slot_key='H04' WHERE layout_id = :l AND slot_key='H20'")
    ->execute([':l' => $layoutId]);
check($resolver->camerasForRoom($room201) === [], 'al mover la sala, el hueco anterior deja de darle cámaras');
check(($resolver->slotForRoom($room201)['slot_code'] ?? 0) === 217, 'la sala queda en el hueco 217');
$pdo->prepare("UPDATE map_slot_assignments SET slot_key='H20' WHERE layout_id = :l AND slot_key='H04'")
    ->execute([':l' => $layoutId]);
check(count($resolver->camerasForRoom($room201)) === 2, 'al volver al hueco 201 recupera las cámaras del hueco');

// ── Limpieza ──────────────────────────────────────────────────────────
$pdo->exec("DELETE FROM hotel_camera_slots WHERE layout_id={$layoutId}");
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id={$layoutId}");
$pdo->exec("DELETE FROM map_layouts WHERE id={$layoutId}");
$pdo->exec("UPDATE hotel_cameras SET enabled=1 WHERE id={$camOff}");
check((int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_slots WHERE layout_id={$layoutId}")->fetchColumn() === 0, 'limpieza del layout temporal');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
