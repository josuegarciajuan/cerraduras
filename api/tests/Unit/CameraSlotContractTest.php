<?php
declare(strict_types=1);

/**
 * F152 / RF-622, RF-625, RF-628, RF-629 — contrato de cámaras por hueco.
 *
 * Pruebas estáticas sobre el código y los contratos: no requieren base de datos.
 *
 * Run: php tests/Unit/CameraSlotContractTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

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

echo "CameraSlotContractTest (F152 / RF-622, RF-625, RF-628)\n";
echo str_repeat('=', 60) . "\n\n";

$root = dirname(__DIR__, 2);
$read = static fn(string $rel): string => (string) @file_get_contents($root . '/' . $rel);
$srcFiles = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $srcFiles[$file->getPathname()] = (string) file_get_contents($file->getPathname());
    }
}

// ── Migración ─────────────────────────────────────────────────────────
$migration = $read('migrations/0167_hotel_camera_slots.sql');
check($migration !== '', 'existe la migración 0167_hotel_camera_slots.sql');
check(str_contains($migration, 'CREATE TABLE IF NOT EXISTS `hotel_camera_slots`'), 'crea hotel_camera_slots');
check(str_contains($migration, 'uniq_camera_slot'), 'impide duplicar cámara/hueco');
check(str_contains($migration, 'fk_camera_slot_layout'), 'el hueco referencia el layout');
check(str_contains($migration, 'fk_camera_slot_camera'), 'la cámara referencia el catálogo');
check(str_contains($migration, "'manual'"), 'conserva la cobertura manual');
check(!str_contains($migration, 'DROP '), 'la migración es aditiva (sin DROP)');

// ── El código no lee hotel_camera_rooms ───────────────────────────────
$offenders = [];
$sqlPatterns = ['FROM hotel_camera_rooms', 'JOIN hotel_camera_rooms', 'INTO hotel_camera_rooms', 'UPDATE hotel_camera_rooms', 'DELETE FROM hotel_camera_rooms'];
foreach ($srcFiles as $path => $content) {
    foreach ($sqlPatterns as $pattern) {
        if (str_contains($content, $pattern)) {
            $offenders[] = basename($path);
            break;
        }
    }
}
check($offenders === [], 'src/ no consulta hotel_camera_rooms' . ($offenders !== [] ? ' (' . implode(', ', $offenders) . ')' : ''));

$recorder = $read('src/Domain/HotelCameras/HotelCameraRecordingService.php');
check(str_contains($recorder, 'resolver->camerasForRoom'), 'la grabación resuelve por hueco');
check(!str_contains($recorder, 'repo->camerasForRoom'), 'la grabación no consulta la tabla heredada');
check(substr_count($recorder, 'resolver->camerasForRoom') === 3, 'entrada, movimiento y salida usan el resolver');

$viewBuilder = $read('src/Domain/HotelMap/MapRoomViewBuilder.php');
check(str_contains($viewBuilder, 'FROM hotel_camera_slots s'), 'el plano lee las cámaras del hueco');
check(str_contains($viewBuilder, "a.kind = 'ROOM'"), 'el plano une hueco y sala asignada');

// ── Resolver ──────────────────────────────────────────────────────────
$resolver = $read('src/Domain/HotelCameras/CameraTargetResolver.php');
check(str_contains($resolver, 'HOTEL_CAMERA_MAP_LAYOUT'), 'el layout de cámaras es configurable');
check(str_contains($resolver, 'public function slotForRoom'), 'el resolver resuelve el hueco de la sala');
check(str_contains($resolver, 'public function camerasForRoom'), 'el resolver devuelve las cámaras del hueco');
check(str_contains($resolver, 'FROM hotel_camera_slots'), 'el resolver lee hotel_camera_slots');
check(!str_contains($resolver, 'FROM hotel_camera_rooms'), 'el resolver no lee la tabla heredada');

// ── Rutas ─────────────────────────────────────────────────────────────
$index = $read('public/index.php');
check(str_contains($index, "/api/v1/hotel-cameras/{id}/slots"), 'expone los huecos de una cámara');
check(str_contains($index, 'slotCameras'), 'expone el inventario de huecos y vínculos');
check(str_contains($index, "/api/v1/map/layouts/{code}/slots/{floor}/{slot}/cameras"), 'expone las cámaras de un hueco');
check(str_contains($index, 'slotCameraAssign'), 'permite asignar una cámara a un hueco');
check(str_contains($index, 'slotCameraUnassign'), 'permite quitar una cámara de un hueco');
check(str_contains($index, "'assignToRoom'"), 'la ruta PUT por habitación queda deprecada');
check(str_contains($index, "'unassignFromRoom'"), 'la ruta DELETE por habitación queda deprecada');

$controller = $read('src/Http/Controllers/HotelCameraController.php');
check(str_contains($controller, 'GoneException'), 'el controlador responde 410 en las rutas por habitación');
check(str_contains($controller, 'assignment_moved_to_slot'), 'el 410 usa el código de error documentado');
check(str_contains($controller, "'slot' =>"), 'la lectura por habitación devuelve el hueco');
check(str_contains($controller, "'slots' => \$slots"), 'el formato de cámara incluye sus huecos');
check(!str_contains($controller, 'FROM hotel_camera_rooms'), 'el controlador no consulta la tabla heredada');

$mapController = $read('src/Http/Controllers/HotelMapController.php');
check(str_contains($mapController, 'public function slotCameras'), 'el controlador del plano expone slot-cameras');
check(str_contains($mapController, 'public function slotCameraList'), 'el controlador lista por hueco');
check(str_contains($mapController, 'public function slotCameraAssign'), 'el controlador asigna por hueco');
check(str_contains($mapController, 'public function slotCameraUnassign'), 'el controlador desasigna por hueco');

$errors = (string) @file_get_contents($root . '/src/Support/Errors/GoneException.php');
check(str_contains($errors, 'final class GoneException'), 'existe GoneException (410)');
check(str_contains($errors, 'parent::__construct(410'), 'GoneException responde 410');

// ── Sincronización desde plantilla ────────────────────────────────────
$assignmentService = $read('src/Domain/HotelMap/MapAssignmentService.php');
check(str_contains($assignmentService, 'CameraSlotPlanner::expectedFromTemplate'), 'la sincronización sale de la plantilla');
check(str_contains($assignmentService, 'CameraSlotPlanner::diff'), 'la sincronización compara esperado y existente');
check(str_contains($assignmentService, 'bool $prune'), 'la sincronización permite prune explícito');
check(str_contains($assignmentService, 'coverage <> :manual'), 'prune nunca borra vínculos manuales');
check(!str_contains($assignmentService, 'INTO hotel_camera_rooms'), 'la sincronización ya no escribe la tabla heredada');

// ── Scripts ───────────────────────────────────────────────────────────
$migrateScript = $read('bin/camera-slots-migrate.php');
check(str_contains($migrateScript, 'camera-slots-migrate'), 'existe el script de migración de datos');
check(str_contains($migrateScript, '--rollback'), 'la migración de datos admite rollback');
check(str_contains($migrateScript, 'migrationPlan'), 'la migración de datos usa el planificador');

foreach (['bin/viavalentia-seed.php', 'bin/viavalentia-orientation-fix.php', 'bin/hotel-camera-provision.php'] as $script) {
    $content = $read($script);
    check(!str_contains($content, 'INTO hotel_camera_rooms'), basename($script) . ' ya no escribe la tabla heredada');
}
$seed = $read('bin/viavalentia-seed.php');
check(str_contains($seed, 'INSERT INTO hotel_camera_slots'), 'el seed crea vínculos cámara→hueco');
$orient = $read('bin/viavalentia-orientation-fix.php');
check(str_contains($orient, 'FROM hotel_camera_slots'), 'la corrección de orientación recalcula huecos');
$provision = $read('bin/hotel-camera-provision.php');
check(str_contains($provision, '--slot-code'), 'el provisionado permite elegir el hueco');
check(str_contains($provision, 'assignSlot'), 'el provisionado asigna a un hueco');

// ── Panel ─────────────────────────────────────────────────────────────
$panel = $read('public/panel/assets/panel-v2.js');
check(str_contains($panel, 'Huecos'), 'el panel muestra la columna de huecos');
check(str_contains($panel, '/slot-cameras'), 'el panel carga los vínculos por hueco');
check(str_contains($panel, 'assignCameraSlot'), 'el panel asigna cámaras a huecos');
check(str_contains($panel, 'unassignCameraSlot'), 'el panel quita cámaras de un hueco');
check(!str_contains($panel, "/rooms/' + roomId + '/hotel-cameras/' + cameraId"), 'el panel ya no asigna por habitación');
check(str_contains($panel, 'Cámaras del hueco'), 'el detalle de sala habla del hueco');

// ── Especificación ────────────────────────────────────────────────────
$specs = $root . '/../.specs/specs/';
check(str_contains((string) @file_get_contents($specs . 'requirements.md'), '# Fase 152'), 'requirements documenta F152');
check(str_contains((string) @file_get_contents($specs . 'design.md'), '# Fase 152'), 'design documenta F152');
check(str_contains((string) @file_get_contents($specs . 'contracts.md'), 'hotel_camera_slots'), 'contracts documenta la tabla');
check(str_contains((string) @file_get_contents($specs . 'tasks.md'), '# Fase 152'), 'tasks documenta F152');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
