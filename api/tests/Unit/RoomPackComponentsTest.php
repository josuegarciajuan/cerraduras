<?php
declare(strict_types=1);

/**
 * F182 — RoomPackComponents.
 *
 * Unit test for the pure resolver that feeds the «Componentes» column of
 * `/panel → Habitaciones`. No DB, no MQTT, no network.
 *
 * Run: php tests/Unit/RoomPackComponentsTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Rooms\RoomPackComponents;

$passed = 0;
$failed = 0;
function checkComponents(bool $cond, string $message): void
{
    global $passed, $failed;
    $cond ? $passed++ : $failed++;
    echo ($cond ? 'PASS ' : 'FAIL ') . $message . "\n";
}

$now = 1764000000;

/** @return array<string,mixed> */
function compDevice(string $kind, array $overrides = []): array
{
    $base = [
        'id' => 1,
        'pack_id' => 10,
        'kind' => $kind,
        'label' => $kind,
        'transport' => 'ZIGBEE2MQTT',
        'last_seen_at' => null,
        'online_state' => null,
        'online_probed_at' => null,
        'meta' => [],
        'integration_status' => null,
        'firmware_variant' => null,
        'firmware_version' => null,
    ];
    return array_replace($base, $overrides);
}

function iso(int $ts): string
{
    return gmdate('Y-m-d H:i:s', $ts);
}

function operational(): array
{
    return ['status' => 'operational', 'mapping_configured' => true, 'last_signal_at' => null, 'last_signal_age_seconds' => 0, 'reason' => null];
}

function zigbee(): array
{
    return compDevice('PROXIMITY', ['transport' => 'ZIGBEE2MQTT']);
}

function espDevice(array $overrides = []): array
{
    return compDevice('RPI', array_replace([
        'id' => 2,
        'transport' => null,
        'last_seen_at' => iso(1764000000 - 20),
        'meta' => ['installation_pack' => 'HOTEL1', 'ota_capable' => true],
        'firmware_variant' => 'CERRADURA',
        'firmware_version' => '2.9-ota-r2',
    ], $overrides));
}

function satellite(string $kind, array $overrides = []): array
{
    return compDevice($kind, array_replace([
        'id' => 3,
        'transport' => null,
        'last_seen_at' => iso(1764000000 - 20),
        'meta' => ['model' => 'R35D-B'],
    ], $overrides));
}

function run(array $devices, array $options = []): array
{
    global $now;
    $resolver = new RoomPackComponents();
    return $resolver->forDevices($devices, array_replace([
        'now' => $now,
        'pack_code' => 'HOTEL1',
        'presence_stale' => 5,
    ], $options));
}

$resolver = new RoomPackComponents();

/* ── 1. Pack completo y operativo ────────────────────────────────────── */
$full = [
    espDevice(),
    satellite('SCANNER', ['id' => 4]),
    satellite('LOCK', ['id' => 5]),
    compDevice('PROXIMITY', ['id' => 6, 'last_seen_at' => iso($now - 3600), 'integration_status' => operational()]),
    compDevice('SWITCH', ['id' => 7, 'last_seen_at' => iso($now - 60), 'meta' => ['switch_state' => 'ON'], 'integration_status' => operational()]),
    compDevice('PRESENCE', ['id' => 8, 'last_seen_at' => iso($now - 2), 'integration_status' => operational()]),
];
$case = run($full);
checkComponents(count($case['components']) === 6, 'pack completo expone seis componentes');
checkComponents($case['components']['esp']['state'] === 'ok', 'ESP con latido reciente es ok');
checkComponents($case['components']['qr']['state'] === 'ok', 'lector QR con señal es ok');
checkComponents($case['components']['lock']['state'] === 'ok', 'cerradura con señal es ok');
checkComponents($case['components']['door_sensor']['state'] === 'ok', 'puerta Zigbee operativa es ok');
checkComponents($case['components']['light_sensor']['state'] === 'ok', 'luz operativa es ok');
checkComponents($case['components']['light_sensor']['value'] === 'ON', 'luz expone el estado reportado');
checkComponents($case['components']['presence_radar']['state'] === 'ok', 'radar fresco es ok');
checkComponents($case['summary'] === ['ok' => 6, 'warning' => 0, 'error' => 0, 'missing' => 0], 'resumen 6/0/0/0');
checkComponents(
    str_contains((string) $case['components']['esp']['detail'], '2.9-ota-r2'),
    'ESP muestra variante y versión en el detalle'
);

/* ── 2. ESP caído arrastra QR y cerradura ────────────────────────────── */
$offline = [
    espDevice(['last_seen_at' => iso($now - 86400)]),
    satellite('SCANNER', ['id' => 4, 'last_seen_at' => iso($now - 86400)]),
    satellite('LOCK', ['id' => 5, 'last_seen_at' => iso($now - 86400)]),
];
$case = run($offline);
checkComponents($case['components']['esp']['state'] === 'error', 'ESP sin latido es error');
checkComponents($case['components']['esp']['reason'] === 'offline', 'ESP caído informa offline');
checkComponents($case['components']['qr']['state'] === 'error', 'QR hereda el caído del ESP');
checkComponents($case['components']['lock']['state'] === 'error', 'cerradura hereda el caído del ESP');
checkComponents($case['components']['door_sensor']['state'] === 'missing', 'sin puerta instalada queda missing');
checkComponents($case['summary']['error'] === 3, 'resumen cuenta tres componentes caídos');

/* ── 3. ESP vivo pero satélite sin señal → warning, no error ─────────── */
$mixed = [
    espDevice(),
    satellite('SCANNER', ['id' => 4, 'last_seen_at' => iso($now - 7200)]),
    satellite('LOCK', ['id' => 5]),
];
$case = run($mixed);
checkComponents($case['components']['qr']['state'] === 'warning', 'QR sin señal con ESP vivo es warning');
checkComponents($case['components']['qr']['reason'] === 'inherited_from_esp', 'QR justifica la herencia del ESP');
checkComponents($case['components']['lock']['state'] === 'ok', 'cerradura viva sigue ok');

/* ── 4. Luz ON pero sin confirmación ────────────────────────────────── */
$light = run([
    compDevice('SWITCH', [
        'id' => 7,
        'last_seen_at' => iso($now - 3600),
        'meta' => ['switch_state' => 'ON', 'switch_unreachable' => true, 'last_error' => 'no_state_confirmation'],
        'integration_status' => operational(),
    ]),
]);
checkComponents($light['components']['light_sensor']['state'] === 'warning', 'luz sin confirmación es warning');
checkComponents($light['components']['light_sensor']['reason'] === 'no_state_confirmation', 'luz informa no_state_confirmation');
checkComponents($light['components']['light_sensor']['value'] === 'ON', 'luz conserva el valor reportado');

/* ── 5. Luz sin mapeo Zigbee ────────────────────────────────────────── */
$unmapped = run([
    compDevice('SWITCH', [
        'id' => 7,
        'last_seen_at' => iso($now - 3600),
        'meta' => ['switch_state' => 'OFF'],
        'integration_status' => ['status' => 'pending_mapping', 'mapping_configured' => false, 'last_signal_at' => null, 'last_signal_age_seconds' => null, 'reason' => 'missing_mapping'],
    ]),
]);
checkComponents($unmapped['components']['light_sensor']['state'] === 'warning', 'luz sin mapeo es warning');
checkComponents($unmapped['components']['light_sensor']['reason'] === 'missing_mapping', 'luz sin mapeo informa el motivo');

/* ── 6. Radar stale y dos radares ───────────────────────────────────── */
$stale = run([
    compDevice('PRESENCE', [
        'id' => 8,
        'last_seen_at' => iso($now - 900),
        'integration_status' => ['status' => 'degraded', 'mapping_configured' => true, 'last_signal_at' => iso($now - 900), 'last_signal_age_seconds' => 900, 'reason' => 'stale'],
    ]),
]);
checkComponents($stale['components']['presence_radar']['state'] === 'warning', 'radar stale es warning');
checkComponents($stale['components']['presence_radar']['reason'] === 'stale', 'radar stale informa stale');

$dual = run([
    compDevice('PRESENCE', ['id' => 8, 'last_seen_at' => iso($now - 2), 'integration_status' => operational()]),
    compDevice('PRESENCE', [
        'id' => 9,
        'last_seen_at' => iso($now - 900),
        'integration_status' => ['status' => 'degraded', 'mapping_configured' => true, 'last_signal_at' => iso($now - 900), 'last_signal_age_seconds' => 900, 'reason' => 'stale'],
    ]),
]);
checkComponents($dual['components']['presence_radar']['state'] === 'warning', 'dos radares: gana el peor estado');
checkComponents($dual['components']['presence_radar']['count'] === 2, 'dos radares se informan como dos');
checkComponents(count($dual['components']['presence_radar']['radars']) === 2, 'el detalle conserva ambos radares');

/* ── 7. Pack declarado distinto del asignado ────────────────────────── */
$mismatch = run([espDevice(['meta' => ['installation_pack' => 'HOTEL2']])], ['pack_code' => 'HOTEL1']);
checkComponents($mismatch['components']['esp']['state'] === 'warning', 'pack grabado distinto es warning');
checkComponents($mismatch['components']['esp']['reason'] === 'installation_pack_mismatch', 'pack distinto informa el motivo');
checkComponents(
    str_contains((string) $mismatch['components']['esp']['detail'], 'HOTEL2'),
    'el detalle muestra el pack grabado'
);

/* ── 8. Sala sin pack / sin dispositivos ────────────────────────────── */
$empty = run([], ['pack_code' => null]);
foreach (['esp', 'qr', 'lock', 'door_sensor', 'light_sensor', 'presence_radar'] as $key) {
    checkComponents($empty['components'][$key]['state'] === 'missing', "sin pack: {$key} es missing");
    checkComponents($empty['components'][$key]['installed'] === false, "sin pack: {$key} no instalado");
}
checkComponents($empty['summary'] === ['ok' => 0, 'warning' => 0, 'error' => 0, 'missing' => 6], 'sin pack: resumen 0/0/0/6');

/* ── 9. Retirado Tuya se muestra como missing, nunca online ─────────── */
$retired = run([
    compDevice('PROXIMITY', [
        'id' => 6,
        'transport' => 'TUYA',
        'last_seen_at' => iso($now - 60),
        'meta' => ['retired_at' => '2026-11-01T00:00:00Z'],
        'integration_status' => operational(),
    ]),
]);
checkComponents($retired['components']['door_sensor']['state'] === 'missing', 'dispositivo retirado nunca aparece online');
checkComponents($retired['components']['door_sensor']['reason'] === 'retired', 'dispositivo retirado informa retired');

/* ── 9b. F183 — el color del radar usa su salud viva ────────────────── */
function radarStatus(array $overrides = []): array
{
    return array_replace([
        'state' => 'ok',
        'reason' => null,
        'connectivity' => 'unknown',
        'telemetry_health' => 'ok',
        'presence' => 'absent',
        'source' => 'radar_frame',
        'last_received_at' => '2026-11-30T09:12:36Z',
        'age_seconds' => 2,
        'pipeline_state' => 'ok',
    ], $overrides);
}

/** Radar con `last_seen_at` viejo: antes se degradaba, ahora manda la salud viva. */
$quietRoom = run([
    compDevice('PRESENCE', [
        'id' => 8,
        'last_seen_at' => iso($now - 86400),
        'integration_status' => ['status' => 'degraded', 'mapping_configured' => true, 'last_signal_at' => iso($now - 86400), 'last_signal_age_seconds' => 86400, 'reason' => 'stale'],
        'radar_status' => radarStatus(),
    ]),
]);
checkComponents($quietRoom['components']['presence_radar']['state'] === 'ok', 'habitación vacía con recepción viva es ok');
checkComponents($quietRoom['components']['presence_radar']['presence'] === 'absent', 'habitación vacía informa sin presencia');
checkComponents($quietRoom['components']['presence_radar']['reason'] === null, 'radar ok no arrastra motivo stale');
checkComponents($quietRoom['components']['presence_radar']['age_seconds'] === 2, 'la antigüedad es la de recepción, no la de last_seen_at');

$occupied = run([
    compDevice('PRESENCE', [
        'id' => 8,
        'last_seen_at' => iso($now - 86400),
        'radar_status' => radarStatus(['presence' => 'present']),
    ]),
]);
checkComponents($occupied['components']['presence_radar']['state'] === 'ok', 'presencia detectada no cambia la salud');
checkComponents($occupied['components']['presence_radar']['presence'] === 'present', 'presencia detectada se informa aparte');

$oldTelemetry = run([
    compDevice('PRESENCE', [
        'id' => 8,
        'radar_status' => radarStatus([
            'state' => 'warning',
            'reason' => 'telemetry_stale',
            'telemetry_health' => 'stale',
            'presence' => 'unknown',
            'age_seconds' => 7200,
        ]),
    ]),
]);
checkComponents($oldTelemetry['components']['presence_radar']['state'] === 'warning', 'telemetría antigua es ámbar, no rojo');
checkComponents($oldTelemetry['components']['presence_radar']['reason'] === 'telemetry_stale', 'telemetría antigua informa el motivo');
checkComponents($oldTelemetry['components']['presence_radar']['presence'] === 'unknown', 'telemetría antigua deja la presencia sin datos');

$offline = run([
    compDevice('PRESENCE', [
        'id' => 8,
        'radar_status' => radarStatus([
            'state' => 'error',
            'reason' => 'availability_offline',
            'connectivity' => 'offline',
            'telemetry_health' => 'unavailable',
            'presence' => 'unknown',
        ]),
    ]),
]);
checkComponents($offline['components']['presence_radar']['state'] === 'error', 'availability offline sí es rojo');
checkComponents($offline['components']['presence_radar']['connectivity'] === 'offline', 'rojo informa la conectividad');

$dualOk = run([
    compDevice('PRESENCE', ['id' => 8, 'radar_status' => radarStatus()]),
    compDevice('PRESENCE', ['id' => 9, 'radar_status' => radarStatus()]),
]);
checkComponents($dualOk['components']['presence_radar']['state'] === 'ok', 'dos radares operativos son verdes');
checkComponents($dualOk['components']['presence_radar']['presence'] === 'absent', 'dos radares ausentes fusionan sin presencia');

$dualMixed = run([
    compDevice('PRESENCE', ['id' => 8, 'radar_status' => radarStatus(['presence' => 'present'])]),
    compDevice('PRESENCE', ['id' => 9, 'radar_status' => radarStatus(['presence' => 'absent'])]),
]);
checkComponents($dualMixed['components']['presence_radar']['presence'] === 'present', 'un radar presente ocupa la sala');

$dualDegraded = run([
    compDevice('PRESENCE', ['id' => 8, 'radar_status' => radarStatus()]),
    compDevice('PRESENCE', ['id' => 9, 'radar_status' => radarStatus([
        'state' => 'warning',
        'reason' => 'telemetry_stale',
        'telemetry_health' => 'stale',
        'presence' => 'unknown',
    ])]),
]);
checkComponents($dualDegraded['components']['presence_radar']['state'] === 'warning', 'dos radares: gana el peor estado');
checkComponents($dualDegraded['components']['presence_radar']['presence'] === 'unknown', 'con un radar sin datos la presencia es desconocida');
checkComponents($dualDegraded['components']['presence_radar']['telemetry_health'] === 'stale', 'la peor telemetría se publica');

/* ── 10. No hay llamadas de red ni polling ──────────────────────────── */
$source = (string) file_get_contents(__DIR__ . '/../../src/Domain/Rooms/RoomPackComponents.php');
checkComponents(!preg_match('/curl_|fsockopen|shell_exec|exec\s*\(|MQTT|mqtt/i', $source), 'el resolutor no hace E/S de red ni MQTT');
$service = (string) file_get_contents(__DIR__ . '/../../src/Domain/Rooms/RoomControlStatusService.php');
checkComponents(str_contains($service, 'RoomPackComponents'), 'el servicio de salas usa el resolutor F182');
checkComponents(str_contains($service, 'devicesByPack'), 'los dispositivos se cargan por lote (sin N+1)');

echo "\n";
echo ($failed === 0 ? 'OK' : 'FAIL') . " — {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
