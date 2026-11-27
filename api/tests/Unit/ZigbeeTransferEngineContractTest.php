<?php
declare(strict_types=1);

/**
 * F150 — contrato del motor de cambio de antena.
 *
 * Estático: rutas registradas, migración aditiva y piezas obligatorias del
 * servicio y del puente (confirmación del operador, antena offline, retirada
 * forzada del origen, verificación y auditoría).
 *
 * Run: php tests/Unit/ZigbeeTransferEngineContractTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

$root = dirname(__DIR__, 2);
$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ok  {$label}\n";
        return;
    }
    $fail++;
    echo "  FAIL {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

$routes = (string) file_get_contents($root . '/public/index.php');
$service = (string) file_get_contents($root . '/src/Domain/Zigbee/ZigbeePackTransferService.php');
$client = (string) file_get_contents($root . '/src/Infrastructure/Zigbee/ZigbeeBridgeClient.php');
$controller = (string) file_get_contents($root . '/src/Http/Controllers/ZigbeePackTransferController.php');
$antennaController = (string) file_get_contents($root . '/src/Http/Controllers/ZigbeeAntennaController.php');
$planner = (string) file_get_contents($root . '/src/Domain/Zigbee/ZigbeePackTransferEnginePlanner.php');

// ── Rutas ──────────────────────────────────────────────────────────────────
check('ruta preview', str_contains($routes, "/api/v1/device-packs/{id}/antenna-preview"));
check('ruta transfer', str_contains($routes, "/api/v1/device-packs/{id}/antenna-transfer"));
check('ruta transferencia activa', str_contains($routes, "/api/v1/device-packs/{id}/antenna-transfer/active"));
check('ruta estado', str_contains($routes, "/api/v1/zigbee/transfers/{id}"));
check('ruta reintento', str_contains($routes, "/api/v1/zigbee/transfers/{id}/retry"));
check('ruta cierre', str_contains($routes, "/api/v1/zigbee/transfers/{id}/finish"));
check('ruta cancelación', str_contains($routes, "/api/v1/zigbee/transfers/{id}/cancel"));
check('ruta conectividad de antenas', str_contains($routes, "/api/v1/zigbee/antennas/connectivity"));
check(
    'conectividad se registra antes de {id}',
    strpos($routes, "/api/v1/zigbee/antennas/connectivity") < strpos($routes, "/api/v1/zigbee/antennas/{id}")
);

// ── Estado leído sin mutar ─────────────────────────────────────────────────
check('el estado ya no barre', !str_contains($service, 'if ($transfer->status === \'IN_PROGRESS\') {'));
check('motor con tick', str_contains($service, 'public function tick(): array'));
check('una pasada forzada', str_contains($service, 'public function advanceById('));
check('lock por transferencia', str_contains($service, 'LOCK_EX | LOCK_NB'));

// ── Confirmación del operador ──────────────────────────────────────────────
check('exige confirmación', str_contains($service, 'pairing_not_confirmed'));
check('guarda la confirmación', str_contains($service, "'pairing_confirmed_at'"));
check('el controlador lee pairing_confirmed', str_contains($controller, 'pairing_confirmed'));

// ── Antena conectada ──────────────────────────────────────────────────────
check('rechaza antena offline al arrancar', str_contains($service, "'antenna_offline'"));
check('la vista previa bloquea antena offline', str_contains($service, "'antenna_offline', 'message'"));
check('la antena publica su conectividad', str_contains($antennaController, 'connectivityStatus'));

// ── Ventana verificada ────────────────────────────────────────────────────
check('cierre comprobado con bridge/info', str_contains($service, 'private function closeWindowConfirmed('));
check('usa setPermitJoin', str_contains($client, 'public function setPermitJoin('));
check('evento de ventana cerrada', str_contains($service, "'window_closed'"));

// ── Detección y adopción ──────────────────────────────────────────────────
check('lee eventos de bridge', str_contains($service, 'private function bridgeEventsSince('));
check('detecta dispositivos ajenos', str_contains($service, "'foreign_device_joined'"));
check('evento device_joined', str_contains($service, "'device_joined'"));
check('renombrado auditado', str_contains($service, "'device_renamed'"));
check('adopción auditada', str_contains($service, "'device_adopted'"));
check('retira staging al adoptar', str_contains($service, "unset(\$meta['staging'])"));
// F147.1: el radar conserva su modelo en el mapa de la antena destino. Sin
// `radar_model` el mapper no traduce `sensitivity` y el reporte se descarta
// como `settings_missing`.
check('la adopción propaga el modelo del radar', str_contains($service, 'self::planRadarModel($plan)'));
check('el plan lee el modelo del perfil del dispositivo', str_contains($service, "\$meta['radar_profile']"));
check(
    'el mapa destino escribe radar_model en la adopción',
    (bool) preg_match('/mapEntry\(\s*\(string\) \$plan\[.ieee.\],\s*\(string\) \$plan\[.kind.\],/', $service)
);


// ── F153.2: reparar en la misma antena ────────────────────────────────────
$repository = (string) file_get_contents($root . '/src/Domain/Zigbee/ZigbeePackTransferRepository.php');
check('el panel puede retomar degradadas', str_contains($repository, 'public function findResumableByPack('));
check('ruta de retomar', str_contains($routes, '/antenna-transfer/resumable'));
check('reparar no exige confirmar cambio reciente', str_contains($service, '&& !$repairTarget'));
check('nada que reparar es un error explícito', str_contains($service, "'nothing_to_repair'"));
check('"ya estaba" sale del plan de la antena', str_contains($service, "(\$plan['status'] ?? '') === ZigbeePackTransferPlanner::SKIP"));
check('el reintento recupera los perdidos', str_contains($service, "|| \$verify === 'LOST'"));
check('el origen se deduce de los dispositivos', str_contains($service, 'arsort($counts)'));
check('nada que reparar mira la antena, no la BD', str_contains($service, '$allInTarget'));

// ── Verificación real ─────────────────────────────────────────────────────
check('verifica tráfico en la antena nueva', str_contains($service, 'private function deviceLiveSince('));
check('ya no basta con aparecer en el bridge', !str_contains($service, 'private function deviceSeenSince('));
check('lee las salidas de red de la antena', str_contains($service, 'private function bridgeLeavesSince('));
check('registra el dispositivo perdido', str_contains($service, "'device_lost'"));
check('reverificación diferida', str_contains($service, 'public function recheck('));
check('la limpieza del origen tiene tope', str_contains($service, 'MAX_CLEANUP_ATTEMPTS'));
check('el veredicto de la limpieza es puro', str_contains($planner, 'public static function decideCleanup('));
check('no se audita cada reintento igual', str_contains($service, "'changed' => \$verdict['state'] !== \$previous"));
check('estado verificado', str_contains($service, "'device_verified'"));
check('verificación con datos reales', str_contains($service, "'VERIFIED_LIVE'"));
check('aviso sin verificar', str_contains($service, "'device_unverified'"));
check('usa last_seen_at', str_contains($service, 'SELECT last_seen_at FROM devices'));

// ── Limpieza del origen ───────────────────────────────────────────────────
check('limpieza del origen', str_contains($service, 'private function cleanupSource('));
check('estado de limpieza', str_contains($service, "'source_cleanup_state'"));
check('retirada forzada en el puente', str_contains($client, "\$payload['force'] = true"));
check('reintenta limpiezas pendientes', str_contains($service, 'private function flushPendingCleanups('));
check('difiere si el origen está caído', str_contains($service, "'DEFERRED'"));

// ── Resumen final ─────────────────────────────────────────────────────────
check('resumen final', str_contains($service, 'private function resultSummary('));
check('guarda result_json', str_contains($service, "'result_json'"));
check('evento final', str_contains($service, "'transfer_completed'"));
check('evento parcial', str_contains($service, "'transfer_partial'"));

// ── Migración ─────────────────────────────────────────────────────────────
$migration = $root . '/migrations/0166_zigbee_transfer_engine.sql';
check('migración F150 presente', is_file($migration));
$sql = is_file($migration) ? (string) file_get_contents($migration) : '';
foreach (['phase', 'pairing_confirmed_at', 'window_opened_at', 'window_closed_confirmed_at', 'close_requested', 'result_json'] as $column) {
    check('columna de transferencia ' . $column, str_contains($sql, '`' . $column . '`'));
}
foreach (['verify_state', 'source_cleanup_state', 'verified_at', 'joined_at', 'interviewed_at', 'renamed_at', 'mapped_at'] as $column) {
    check('columna de dispositivo ' . $column, str_contains($sql, '`' . $column . '`'));
}
check('tabla de eventos', str_contains($sql, 'zigbee_pack_transfer_events'));
check('events JSONL del ingress', is_file($root . '/bin/zigbee-ingress/bridge-watch.js'));

// ── F150.1 latido de la ingesta ───────────────────────────────────────────
$ingressJs = (string) file_get_contents($root . '/bin/zigbee-ingress/index.js');
$ingressModule = (string) file_get_contents($root . '/bin/zigbee-ingress/ingress.js');
$policy = (string) file_get_contents($root . '/src/Domain/Zigbee/ZigbeeAntennaConnectivity.php');
check('latido configurable por entorno', str_contains($ingressJs, 'ZIGBEE_INGRESS_HEARTBEAT_SECONDS'));
check('el latido usa setInterval', str_contains($ingressJs, 'setInterval('));
check('el latido se cancela al parar', str_contains($ingressJs, 'clearInterval(heartbeatTimer)'));
check('el snapshot publica heartbeat_at', str_contains($ingressModule, 'heartbeat_at: nowIso(now)'));
check('el snapshot publica uptime_s', str_contains($ingressModule, 'uptime_s:'));
check('flush fuerza el volcado', str_contains($ingressModule, 'flush: emit'));
check('los cambios de conexión vuelcan estado', str_contains($ingressJs, 'ingress.flush()'));
check('umbral de latido configurable', str_contains($policy, 'ZIGBEE_ANTENNA_HEARTBEAT_STALE_SECONDS'));
check('compatibilidad sin latido', str_contains($policy, '$legacyStaleSeconds'));
check('el tráfico no decide la salud', str_contains($policy, 'traffic_age_seconds'));

// F153.6: un origen desconectado espera a que vuelva; no se abandona ni
// bloquea el cierre de la transferencia.
$svc = (string) file_get_contents($root . '/src/Domain/Zigbee/ZigbeePackTransferService.php');
check('origen caído: espera AWAITING_SOURCE sin tope', str_contains($svc, 'ZigbeePackTransferEnginePlanner::CLEANUP_AWAITING_SOURCE')
    && !str_contains($svc, 'antena de origen sin conexión; retirada en Zigbee2MQTT pendiente'));
check('el origen caído no cuenta como intento', str_contains($svc, "'attempted' => false"));
check('el origen caído no bloquea el cierre', str_contains($svc, "'DONE', 'SKIPPED', ZigbeePackTransferEnginePlanner::CLEANUP_AWAITING_SOURCE"));

$repo = (string) file_get_contents($root . '/src/Domain/Zigbee/ZigbeePackTransferRepository.php');
check('DEFERRED recibe un pase extra tras el tope (origen caído)', str_contains($repo, "source_cleanup_state = 'DEFERRED' AND t.source_cleanup_attempts < 7"));
check('AWAITING_SOURCE se reintenta sin tope', str_contains($repo, "t.source_cleanup_state = 'AWAITING_SOURCE'"));

$enginePlanner = (string) file_get_contents($root . '/src/Domain/Zigbee/ZigbeePackTransferEnginePlanner.php');
check('constante AWAITING_SOURCE', str_contains($enginePlanner, "CLEANUP_AWAITING_SOURCE = 'AWAITING_SOURCE'"));
check('el planner deriva la limpieza de las filas', str_contains($enginePlanner, '$cleanupBlocking'));

$migration = (string) file_get_contents($root . '/migrations/0172_zigbee_cleanup_awaiting_source.sql');
check('migración 0172 añade el estado', str_contains($migration, "'AWAITING_SOURCE'"));

// F153.5: un PARTIAL con la ventana ya cerrada no se reprocesa en bucle
// (cada pasada reenviaba permit_join=0 y anulaba ventanas abiertas a mano).
$repo2 = (string) file_get_contents($root . '/src/Domain/Zigbee/ZigbeePackTransferRepository.php');
check('PARTIAL con ventana cerrada no es activo', str_contains($repo2, "status = 'PARTIAL' AND window_closed = 0")
    && !str_contains($repo2, "close_requested = 0 OR window_closed = 0"));

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
