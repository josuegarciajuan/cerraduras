<?php
declare(strict_types=1);

/**
 * F143 — contrato estático de ocupaciones físicas.
 *
 *   php tests/Unit/RoomOccupationContractTest.php
 */

$passed = 0;
$failed = 0;

function p(string $m): void { global $passed; $passed++; echo "  ✅ {$m}\n"; }
function f(string $m, string $d = ''): void { global $failed; $failed++; echo "  ❌ {$m}" . ($d !== '' ? " — {$d}" : '') . "\n"; }
function c(bool $ok, string $m, string $d = ''): void { $ok ? p($m) : f($m, $d); }
function src(string $rel): string { $path = __DIR__ . '/../../' . $rel; return is_file($path) ? (string) file_get_contents($path) : ''; }

echo "Ocupaciones físicas — contrato (F143)\n";
echo str_repeat('=', 60) . "\n\n";

$migration = src('migrations/0159_room_occupations.sql');
c($migration !== '', 'migración 0159 presente');
$indexMigration = src('migrations/0160_room_occupation_expiry_index.sql');
c(str_contains($indexMigration, 'idx_ro_status_deadline'), 'índice de vencimiento de entradas');
foreach (['room_occupations', 'room_occupation_participants', 'room_occupation_events'] as $table) {
    c(str_contains($migration, 'CREATE TABLE IF NOT EXISTS `' . $table . '`'), "tabla {$table}");
}
c(str_contains($migration, 'uniq_ro_active_room'), 'restricción de una ocupación activa por sala');
c(str_contains($migration, 'active_marker'), 'marcador de ocupación activa');
c(str_contains($migration, "ENUM('ENTRY','EXIT','MOVEMENT')"), 'evento de cámara MOVEMENT');
c(str_contains($migration, 'occupation_id') && str_contains($migration, 'occupation_event_id'), 'correlación cámara ↔ ocupación');
c(str_contains($migration, 'source_key') && str_contains($migration, 'UNIQUE KEY `uniq_roe_source_key`'), 'idempotencia por source_key');
c(!preg_match('/DROP\s+TABLE/i', $migration), 'migración sin DROP TABLE');

$service = src('src/Domain/RoomOccupations/RoomOccupationService.php');
// F149.11.1: el plano y el panel leen `event_type`; si el SELECT lo renombra,
// la cronología se queda sin descripción.
c(str_contains($service, 'participant_id, event_type'), 'la cronología publica event_type');
foreach ([
    'recordCredentialAccepted', 'recordDoorMovement', 'recordOccupancyConfirmed',
    'recordVacancyVerifyStarted', 'recordVacancyVerifyCancelled', 'recordVacancyConfirmed',
    'closeManually', 'expirePending', 'listForRoom', 'detail', 'summaryForRooms',
] as $method) {
    c(str_contains($service, 'function ' . $method), "servicio: {$method}");
}
c(str_contains($service, 'FOR UPDATE'), 'bloqueo de fila en escrituras');
c(str_contains($service, 'credentialSafe') && str_contains($service, 'doorMovementSafe'), 'envoltorios best-effort');
c(str_contains($service, 'DIRECTION_UNKNOWN'), 'sentido de entrada/salida no demostrable');
// F199: el estado físico de la puerta sí es demostrable y va en el tipo.
c(str_contains($service, 'function recordDoorState') && str_contains($service, 'function doorStateSafe'), 'estado físico de la puerta');
// F199.1: la cronología publica el estado físico también en filas históricas.
c(str_contains($service, 'LEFT JOIN presence_events'), 'la cronología vincula el evento de presencia');
c(str_contains($service, "'door_state' => self::doorStateOf") || str_contains($service, 'door_state'), 'la cronología publica door_state');
c(str_contains($service, 'function doorStateOf'), 'estado físico derivado del evento de presencia');
$planner = src('src/Domain/RoomOccupations/OccupationDoorStatePlanner.php');
c(str_contains($planner, 'class OccupationDoorStatePlanner'), 'planificador del relleno histórico');
$backfill = src('bin/occupation-door-state-backfill.php');
c(str_contains($backfill, '--rollback') && str_contains($backfill, 'OccupationDoorStatePlanner'), 'CLI de relleno con rollback');
$eventTypes = src('src/Domain/RoomOccupations/OccupationEventType.php');
c(str_contains($eventTypes, 'DOOR_OPENED') && str_contains($eventTypes, 'DOOR_CLOSED'), 'apertura y cierre como tipos propios');
c(str_contains($service, 'entry_timeout'), 'vencimiento de entrada');
c(str_contains($service, 'legacyEvents'), 'histórico sin agrupar');
c(str_contains($service, 'ROOM_OCCUPATIONS_ENABLED'), 'interruptor operativo de escrituras');
c(!str_contains($service, 'Tuya') && !str_contains($service, 'tuya'), 'sin Tuya en el dominio');

$status = src('src/Domain/RoomOccupations/OccupationStatus.php');
foreach (['ENTRY_PENDING', 'OCCUPIED', 'VACANCY_VERIFY', 'UNCERTAIN', 'COMPLETED', 'ENTRY_NOT_CONFIRMED', 'MANUALLY_CLOSED'] as $s) {
    c(str_contains($status, "const {$s}"), "estado {$s}");
}

$resolver = src('src/Domain/RoomOccupations/OccupationParticipantResolver.php');
foreach (['STAY', 'WORKER', 'ACCESS_KEY', 'ROLE_KEY', 'MASTER_KEY', 'SENSOR_ONLY'] as $t) {
    c(str_contains($resolver, "TYPE_{$t}"), "participante {$t}");
}
c(str_contains($resolver, 'Nunca se atribuye') || str_contains($resolver, 'nunca se atribuye'), 'regla de no atribuir llaves de rol');

$routes = src('public/index.php');
c(str_contains($routes, "/api/v1/rooms/{id}/occupations"), 'ruta de listado por sala');
c(str_contains($routes, "/api/v1/room-occupations/{id}"), 'ruta de detalle');
c(str_contains($routes, 'RoomOccupationController'), 'controlador registrado');

$panelSrc = src('public/panel/assets/panel-v2.js');
c(str_contains($panelSrc, 'door_state'), 'el panel usa el estado del evento de puerta');

$controller = src('src/Http/Controllers/RoomOccupationController.php');
c(str_contains($controller, 'function index') && str_contains($controller, 'function show'), 'controlador list/show');
c(str_contains($controller, 'occupation_not_found'), '404 de ocupación');

// Integraciones de credenciales.
foreach ([
    'src/Domain/Qr/QrValidateService.php' => 'RESERVATION_QR',
    'src/Domain/AccessKeys/AccessKeyService.php' => 'KEY_QR',
    'src/Domain/Workers/WorkerQrService.php' => 'MASTER_QR',
] as $file => $credential) {
    $src = src($file);
    c(str_contains($src, 'credentialSafe'), "{$file} abre ocupación");
    c(str_contains($src, $credential), "{$file} declara la credencial {$credential}");
    c(str_contains($src, '$occupation[\'occupation_id\']'), "{$file} correlaciona el vídeo con la ocupación");
}

$iot = src('src/Domain/Presence/IotSessionService.php');
c(str_contains($iot, 'doorMovementSafe'), 'puerta genera movimiento de apertura');
c(str_contains($iot, 'shouldRecordDoorClose') && str_contains($iot, 'doorStateSafe'), 'puerta registra el cierre (F198)');
c(str_contains($iot, 'occupancyConfirmedSafe'), 'presencia confirma la ocupación');
c(str_contains($iot, 'occupationVacancyStart'), 'EXIT_VERIFY inicia verificación de vacío');
c(str_contains($iot, 'occupationVacancyConfirmed'), 'VACANT_CONFIRMED cierra la ocupación');
c(str_contains($iot, 'occupationVacancyCancelled'), 'reentrada cancela la verificación');
c(str_contains($iot, 'PROVIDER_SIMULATED') && str_contains($iot, '$simulated'), 'eventos SIMULATED no contaminan ocupaciones');

$reset = src('src/Domain/Rooms/RoomResetService.php');
c(str_contains($reset, 'closeManually') && str_contains($reset, 'occupation_closed'), 'reset cierra la ocupación manualmente');

$exitScan = src('bin/exit-scan.php');
c(str_contains($exitScan, 'expirePending'), 'exit-scan cierra entradas vencidas');

$cameras = src('src/Domain/HotelCameras/HotelCameraRecordingService.php');
c(str_contains($cameras, 'function recordMovement'), 'grabador admite MOVEMENT');
c(str_contains($cameras, 'occupation_id') && str_contains($cameras, 'occupation_event_id'), 'grabador persiste la correlación');
c(str_contains($cameras, 'function movementSafe'), 'movimiento de puerta best-effort');

$analytics = src('src/Http/Controllers/AnalyticsController.php');
c(str_contains($analytics, 'occupations_open') && str_contains($analytics, 'occupations_today'), 'listado de habitaciones con contadores');
c(str_contains($analytics, "'occupations' => \$occupations"), 'detalle de sala incluye ocupaciones');

$ui = src('public/panel/assets/panel-v2.js');
c(str_contains($ui, 'openRoomOccupations'), 'método de apertura de ocupaciones');
c(str_contains($ui, '👥 Ocupaciones'), 'botón en la fila de habitación');
c(str_contains($ui, 'toggleOccupation'), 'expansión inline');
c(str_contains($ui, '<video controls preload="none"'), 'reproductor inline');
c(str_contains($ui, 'renderOccupationDetail'), 'detalle con cronología');
c(str_contains($ui, 'legacy_events'), 'histórico sin agrupar en UI');
c(str_contains($ui, "setHash('ro', { room: roomId, occ: 1 })"), 'deep link de ocupaciones');
c(!str_contains($ui, 'setInterval(function () { that.loadRoomOccupations'), 'sin polling de ocupaciones');
c(str_contains($ui, 'occModal'), 'emergente dedicada a pantalla completa');
c(str_contains($ui, 'closeRoomOccupations'), 'cierre explícito de la emergente');
c(str_contains($ui, "document.body.classList.add('occ-open')"), 'bloqueo del scroll de fondo');
c(!str_contains($ui, "this.drawer.content = html;\n      this.drawer.title = 'Ocupaciones"), 'las ocupaciones no usan la capa lateral');
c(str_contains($ui, 'data-label="Estado"') && str_contains($ui, 'data-label="Acciones"'), 'tabla adaptable por etiquetas');

$html = src('public/panel/index.html');
c(str_contains($html, 'class="occ-overlay"'), 'overlay fullscreen en el panel');
c(str_contains($html, 'class="occ-modal"'), 'contenedor fullscreen');
c(str_contains($html, 'x-show="occModal.show"'), 'visibilidad por estado propio');
c(str_contains($html, 'closeRoomOccupations()'), 'botón y Escape cierran la emergente');
c(!str_contains($html, 'x-html="drawer.content"') || str_contains($html, 'drawer-body'), 'se conserva el drawer general para el resto de vistas');

// F200: la cronología agrupa los eventos consecutivos idénticos y sin vídeo.
// La lógica es única (`occupation-events.js`) y la usan el panel y el plano.
$groupEvents = src('public/assets/occupation-events.js');
c(str_contains($groupEvents, 'function group('), 'módulo compartido de agrupación');
c(str_contains($groupEvents, 'key === currentKey'), 'solo se agrupan eventos consecutivos');
c(str_contains($groupEvents, 'function hasVideo('), 'los eventos con vídeo no se agrupan');
c(str_contains($ui, 'groupOccupationEvents'), 'el panel usa el agrupador compartido');
c(str_contains($ui, 'VVOccupationEvents'), 'el panel resuelve el módulo compartido');
c(str_contains($ui, 'occ-event--group'), 'el panel marca la fila agrupada');
$vvInteraction = src('public/assets/viavalentia/js/ui/interaction.js');
c(str_contains($vvInteraction, 'VVOccupationEvents') && str_contains($vvInteraction, 'OE.group'), 'el plano usa el agrupador compartido');
c(str_contains($vvInteraction, 'vv-ev--group'), 'el plano marca la fila agrupada');
c(str_contains($html, 'assets/occupation-events.js'), 'el panel carga el agrupador');
$vvHtml = src('public/viavalentia/index.html');
c(str_contains($vvHtml, 'assets/occupation-events.js'), 'el plano carga el agrupador');

$css = src('public/panel/assets/panel-v2.css');
c(str_contains($css, '.occ-timeline') && str_contains($css, '.occ-clip'), 'estilos de cronología y clips');
c(str_contains($css, '@media (max-width: 720px)'), 'clips responsive');
c(str_contains($css, '.occ-overlay') && str_contains($css, '.occ-modal'), 'estilos de la emergente fullscreen');
c(str_contains($css, 'body.occ-open{overflow:hidden}'), 'scroll de fondo bloqueado');
c(str_contains($css, '.occ-table td[data-label]::before'), 'tabla en tarjetas en móvil');

// El contrato no debe reintroducir servicios prohibidos.
foreach (['RoomOccupationService.php', 'OccupationStatus.php', 'RoomOccupationController.php'] as $file) {
    $path = str_contains($file, 'Controller')
        ? 'src/Http/Controllers/' . $file
        : 'src/Domain/RoomOccupations/' . $file;
    $src = src($path);
    c(!preg_match('/pulsar|presence-poller|tuya/i', $src), "{$file} sin Tuya ni pollers");
}

echo "\n" . str_repeat('=', 60) . "\n";
echo "Resultado: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
