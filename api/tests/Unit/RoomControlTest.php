<?php
declare(strict_types=1);

/**
 * F126 — static contract checks for the remote room control API/UI.
 *
 * Run: php tests/Unit/RoomControlTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

$passed = 0;
$failed = 0;
function checkRoomControl(bool $cond, string $message): void
{
    global $passed, $failed;
    $cond ? $passed++ : $failed++;
    echo ($cond ? 'PASS ' : 'FAIL ') . $message . "\n";
}

$root = dirname(__DIR__, 3);
$routes = (string) file_get_contents($root . '/api/public/index.php');
$status = (string) file_get_contents($root . '/api/src/Domain/Rooms/RoomControlStatusService.php');
$reset = (string) file_get_contents($root . '/api/src/Domain/Rooms/RoomResetService.php');
$unlock = (string) file_get_contents($root . '/api/src/Domain/Rooms/RoomRemoteUnlockService.php');
$controller = (string) file_get_contents($root . '/api/src/Http/Controllers/RoomControlController.php');
// F197: la proyección de la luz vive en una clase única; el servicio delega.
$truth = (string) file_get_contents($root . '/api/src/Domain/Devices/SwitchStateTruth.php');
$lightHaystack = $status . $truth;
$panel = (string) file_get_contents($root . '/api/public/panel/assets/panel-v2.js');
$dashboard = (string) file_get_contents($root . '/api/public/dashboard.html');

checkRoomControl(str_contains($routes, "'/api/v1/rooms/controls'")
    && str_contains($routes, "'/api/v1/rooms/{id}/status'")
    && str_contains($routes, "'/api/v1/rooms/{id}/light'"), 'rutas canónicas de estado/luz');
checkRoomControl(str_contains($routes, "'/api/v1/rooms/{id}/light/on'")
    && str_contains($routes, "'/api/v1/rooms/{id}/light/off'")
    && str_contains($routes, "'/api/v1/rooms/{id}/unlock'")
    && str_contains($routes, "'/api/v1/rooms/{id}/reset'"), 'rutas canónicas de acciones');
checkRoomControl(str_contains($routes, "'/dashboard-api/rooms/controls'")
    && str_contains($routes, "'/dashboard-api/rooms/{id}/status'")
    && str_contains($routes, "'/dashboard-api/rooms/{id}/light'")
    && str_contains($routes, "'/dashboard-api/rooms/{id}/unlock'")
    && str_contains($routes, "'/dashboard-api/rooms/{id}/reset'"), 'fachada LAN del dashboard');
checkRoomControl(str_contains($routes, 'rooms.unlock') && str_contains($routes, "'locks:open'"), 'unlock exige scope e idempotencia');
checkRoomControl(str_contains($routes, "'rooms:state'"), 'reset protegido por rooms:state');

checkRoomControl(str_contains($status, "'guest_inside'")
    && str_contains($status, "'remaining_minutes'")
    && str_contains($lightHaystack, "'switch_state'")
    && str_contains($status, "'cooldown_active'")
    && str_contains($status, "'warehouse'"), 'estado de sala completo');
checkRoomControl(str_contains($status, 'function controls')
    && str_contains($status, "'room_id'")
    && str_contains($status, 'workers_inside')
    && str_contains($controller, "'items' => \$this->status->controls()"), 'resumen masivo de controles');
// Regresión 500 con sala ocupada/QR: el import debe apuntar a la clase real.
checkRoomControl(str_contains($status, 'use App\\Domain\\Qr\\QrWindows;'), 'QrWindows importado desde App\\Domain\\Qr');
checkRoomControl(!str_contains($status, 'use App\\Support\\Qr\\QrWindows;'), 'sin import roto App\\Support\\Qr\\QrWindows');
checkRoomControl(class_exists(\App\Domain\Qr\QrWindows::class), 'App\\Domain\\Qr\\QrWindows cargable por autoload');
checkRoomControl(str_contains($reset, 'qr_revoked') && str_contains($reset, 'stays_closed')
    && str_contains($reset, 'debts_deleted') && str_contains($reset, 'light_off'), 'reset devuelve contadores');
checkRoomControl(str_contains($reset, "status = 'FREE'") && str_contains($reset, 'cycleResetter->reset'), 'reset limpia estado y ciclo');
checkRoomControl(str_contains($unlock, 'WarehouseDoorOpenService')
    && str_contains($unlock, 'LockService')
    && str_contains($unlock, "'remote'")
    && str_contains($unlock, "'lock'"), 'apertura unificada lock/remota');
checkRoomControl(str_contains($unlock, "ALMACEN_BEBIDAS','TIMBRADO"), 'apertura remota incluye almacén y timbrado');

checkRoomControl(str_contains($controller, 'confirm_required')
    && str_contains($controller, 'override_cooldown')
    && str_contains($controller, 'lightOn')
    && str_contains($controller, 'dashboardUnlock'), 'controlador con validaciones y fachada');

checkRoomControl(str_contains($panel, '/api/v1/rooms/controls')
    && str_contains($panel, 'toggleRoomLight')
    && str_contains($panel, 'openRoomLock')
    && str_contains($panel, 'resetRoomCycle')
    && str_contains($panel, 'renderRoomRemoteCard'), 'panel con listado y acciones');
checkRoomControl(str_contains($panel, 'setRoomCamera')
    && str_contains($panel, 'renderRoomWarehouse')
    && str_contains($panel, 'updateRoomFirmware')
    && str_contains($panel, 'cancelRoomFirmware'), 'panel con almacén y OTA');

checkRoomControl(str_contains($dashboard, '/api/v1/rooms/')
    && str_contains($dashboard, 'setRoomLight')
    && str_contains($dashboard, 'openRoomLockRemote')
    && str_contains($dashboard, 'room-status-modal'), 'dashboard con barra de control y estado');

checkRoomControl(!preg_match('/tuya/i', $status . $reset . $unlock . $controller), 'sin referencias a Tuya');
checkRoomControl(!str_contains($status, 'curl_') && !str_contains($status, 'file_get_contents("http'), 'estado solo local');

/* ── F148 — indicador de luz del listado de habitaciones ─────────────── */
$panelCss = (string) file_get_contents($root . '/api/public/panel/assets/panel-v2.css');
checkRoomControl(str_contains($routes, "'/api/v1/rooms/light-states'")
    && str_contains($routes, "['rooms:read']"), 'ruta F148 light-states con rooms:read');
checkRoomControl(str_contains($controller, 'function lightStates')
    && str_contains($controller, 'lightStates()'), 'controlador expone lightStates');
checkRoomControl(str_contains($status, 'function lightStates')
    && str_contains($lightHaystack, "'pending_confirmation'")
    && str_contains($lightHaystack, "'unreachable'")
    && str_contains($status, 'function lightViewFromMeta')
    && str_contains($status, 'SwitchStateTruth::project'), 'servicio F148/F197 con vista única de la luz');
checkRoomControl(str_contains($panel, '/api/v1/rooms/light-states')
    && str_contains($panel, 'pollLightStates')
    && str_contains($panel, 'patchLightCell')
    && str_contains($panel, 'data-light-chip')
    && str_contains($panel, 'lightChipClass'), 'panel F148 con poller y parche de celda');
checkRoomControl(str_contains($panelCss, '.light-chip.lc-on')
    && str_contains($panelCss, '.light-chip.lc-off')
    && str_contains($panelCss, '.light-chip.is-pending')
    && str_contains($panelCss, '.light-chip.is-unreachable'), 'CSS F148 para estados de luz');
checkRoomControl(!preg_match('/tuya/i', $panel), 'panel F148 sin Tuya');

/* ── F182 — componentes del pack en el listado de habitaciones ───────── */
$components = (string) file_get_contents($root . '/api/src/Domain/Rooms/RoomPackComponents.php');
checkRoomControl(str_contains($status, 'RoomPackComponents')
    && str_contains($status, "'components'   => \$components['components']")
    && str_contains($status, "'components_summary'"), 'controls expone components y summary');
checkRoomControl(str_contains($status, 'function devicesByPack') && str_contains($status, 'WHERE pack_id IN'),
    'dispositivos del pack en una sola consulta (sin N+1)');
foreach (["'esp'", "'qr'", "'lock'", "'door_sensor'", "'light_sensor'", "'presence_radar'"] as $key) {
    checkRoomControl(str_contains($components, $key), "resolutor F182 declara el componente {$key}");
}
checkRoomControl(str_contains($components, 'DeviceLivenessService')
    && str_contains($components, 'RadarFreshness::ageSeconds'), 'resolutor reutiliza liveness y frescura del radar');
checkRoomControl(str_contains($components, 'inherited_from_esp'), 'QR/cerradura heredan el estado del ESP');
checkRoomControl(str_contains($components, 'installation_pack_mismatch'), 'detecta pack grabado distinto');
checkRoomControl(!preg_match('/curl_|fsockopen|shell_exec|MQTT/i', $components), 'resolutor F182 sin E/S de red ni MQTT');
checkRoomControl(str_contains($panel, "'Componentes'")
    && str_contains($panel, 'renderRoomComponents')
    && str_contains($panel, 'comp-strip')
    && str_contains($panel, 'COMPONENT_SPEC'), 'panel F182 con columna y tira de componentes');
checkRoomControl(str_contains($panel, "'presence_radar'") && str_contains($panel, "'door_sensor'"),
    'panel F182 conoce los seis componentes');
checkRoomControl(str_contains($panelCss, '.comp-chip.cs-ok')
    && str_contains($panelCss, '.comp-chip.cs-warn')
    && str_contains($panelCss, '.comp-chip.cs-err')
    && str_contains($panelCss, '.comp-chip.cs-miss'), 'CSS F182 para estados de componentes');
checkRoomControl(!preg_match('/setInterval[^;]*components/i', $panel), 'F182 no añade un poller propio');

echo "\nTotal: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
