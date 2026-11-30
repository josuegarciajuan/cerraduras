<?php
declare(strict_types=1);

/**
 * F149.9 — liberar todas las habitaciones de sus huecos del plano.
 *
 * Comprueba el CLI `bin/map-clear-room-slots.php` contra un layout temporal
 * (`t149clear`): dry-run no escribe, `--apply` libera solo las posiciones de
 * habitación (la cámara se conserva) y `--rollback` restaura las asignaciones.
 *
 * Requiere base de datos. Si no hay BD, se marca SKIP.
 *
 * Run: php tests/Unit/MapClearRoomSlotsTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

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

echo "MapClearRoomSlotsTest (F149.9)\n";
echo str_repeat('=', 60) . "\n\n";

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    echo "  ⚠️  Sin base de datos: SKIP\n";
    exit(0);
}

$layoutCode = 't149clear';
$script = dirname(__DIR__, 2) . '/bin/map-clear-room-slots.php';
$runDir = dirname(__DIR__, 2) . '/run';

/**
 * @return array{code:int,out:string}
 */
function runScript(string $script, string $args): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . $args . ' 2>&1';
    $lines = [];
    $code = 0;
    exec($cmd, $lines, $code);
    return ['code' => $code, 'out' => implode("\n", $lines)];
}

function cleanup(PDO $pdo, string $code): void
{
    $pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$code}')");
    $pdo->exec("DELETE FROM map_assignment_history WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$code}')");
    $pdo->exec("DELETE FROM map_layouts WHERE code='{$code}'");
}

cleanup($pdo, $layoutCode);
$pdo->exec("INSERT INTO map_layouts (code, name, template_file, template_version, template_sha256, revision)
            VALUES ('{$layoutCode}', 'Test F149.9', 'viavalentia.v1.json', 1, '" . str_repeat('b', 64) . "', 0)");
$layoutId = (int) $pdo->lastInsertId();

$room = (int) $pdo->query("SELECT id FROM rooms WHERE code='101' LIMIT 1")->fetchColumn();
$camera = (int) $pdo->query('SELECT id FROM hotel_cameras WHERE archived_at IS NULL ORDER BY id LIMIT 1')->fetchColumn();
check($room > 0, 'sala de prueba disponible');

$pdo->prepare(
    'INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
     VALUES (:l, 2, :s, :k, :r, :c, 1)'
)->execute([':l' => $layoutId, ':s' => 'H01', ':k' => 'ROOM', ':r' => $room, ':c' => null]);
$pdo->prepare(
    'INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
     VALUES (:l, 2, :s, :k, :r, :c, 1)'
)->execute([':l' => $layoutId, ':s' => 'C1', ':k' => 'CAMERA', ':r' => null, ':c' => $camera > 0 ? $camera : null]);

$count = static function (PDO $pdo, int $layoutId, string $kind): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM map_slot_assignments WHERE layout_id = :l AND kind = :k');
    $stmt->execute([':l' => $layoutId, ':k' => $kind]);
    return (int) $stmt->fetchColumn();
};

$beforeRooms = $count($pdo, $layoutId, 'ROOM');
$beforeCameras = $count($pdo, $layoutId, 'CAMERA');
check($beforeRooms === 1 && $beforeCameras === 1, 'estado inicial: 1 habitación y 1 cámara colocadas');

// ── Dry-run ───────────────────────────────────────────────────────────
$r = runScript($script, '--layout=' . $layoutCode);
check($r['code'] === 0, 'dry-run termina con código 0');
check(str_contains($r['out'], 'dry-run'), 'dry-run avisa de que no escribe');
check($count($pdo, $layoutId, 'ROOM') === 1, 'dry-run no libera la habitación');

// ── Apply ─────────────────────────────────────────────────────────────
$r = runScript($script, '--layout=' . $layoutCode . ' --apply');
check($r['code'] === 0, '--apply termina con código 0');
check($count($pdo, $layoutId, 'ROOM') === 0, 'libera todas las posiciones de habitación');
check($count($pdo, $layoutId, 'CAMERA') === $beforeCameras, 'conserva las posiciones de cámara');
check(str_contains($r['out'], 'lote de respaldo'), 'deja un lote de respaldo');

$revision = (int) $pdo->query("SELECT revision FROM map_layouts WHERE code='{$layoutCode}'")->fetchColumn();
check($revision === 1, 'sube la revisión del layout');
$roomRow = (int) $pdo->query("SELECT COUNT(*) FROM rooms WHERE id={$room}")->fetchColumn();
check($roomRow === 1, 'la sala sigue existiendo en BD');

// ── Rollback ──────────────────────────────────────────────────────────
$files = glob($runDir . '/map-clear-room-slots-*.json') ?: [];
usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
$batch = $files[0] ?? '';
check($batch !== '' && is_file($batch), 'encuentra el lote de respaldo');
check($batch !== '' && str_contains((string) file_get_contents($batch), $layoutCode), 'el lote pertenece al layout de prueba');

if ($batch !== '') {
    $r = runScript($script, '--layout=' . $layoutCode . ' --rollback=' . escapeshellarg($batch));
    check($r['code'] === 0, '--rollback termina con código 0');
    check($count($pdo, $layoutId, 'ROOM') === 1, 'restaura la habitación en su hueco');
    check($count($pdo, $layoutId, 'CAMERA') === $beforeCameras, 'el rollback no toca las cámaras');
    @unlink($batch);
}

cleanup($pdo, $layoutCode);

echo "\n";
echo str_repeat('=', 60) . "\n";
echo "  passed: {$passed}  failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
