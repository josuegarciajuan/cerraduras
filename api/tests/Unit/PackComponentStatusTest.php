<?php
declare(strict_types=1);

/**
 * F184 — estado por dispositivo del listado de packs.
 *
 * Cubre `RoomPackComponents::statusByDevice()`: una fila por dispositivo, con
 * estado, motivo, liveness, dato clave y resumen para la cabecera del pack.
 * Sin BD, sin MQTT y sin red.
 *
 * Run: php tests/Unit/PackComponentStatusTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Rooms\RoomPackComponents;

$passed = 0;
$failed = 0;
function checkPack(bool $cond, string $message): void
{
    global $passed, $failed;
    $cond ? $passed++ : $failed++;
    echo ($cond ? 'PASS ' : 'FAIL ') . $message . "\n";
}

$now = 1764000000;

function isoAt(int $ts): string
{
    return gmdate('Y-m-d H:i:s', $ts);
}

/** @param array<string,mixed> $overrides */
function dev(string $kind, array $overrides = []): array
{
    $base = [
        'id' => 10,
        'pack_id' => 1,
        'kind' => $kind,
        'label' => $kind,
        'transport' => 'ZIGBEE2MQTT',
        'last_seen_at' => isoAt(1763999990),
        'online_state' => null,
        'online_probed_at' => null,
        'meta' => [],
        'integration_status' => null,
        'firmware_variant' => null,
        'firmware_version' => null,
    ];
    return array_replace($base, $overrides);
}

/** @return array<string,mixed> */
function operationalNow(): array
{
    return [
        'status' => 'operational',
        'mapping_configured' => true,
        'last_signal_at' => null,
        'last_signal_age_seconds' => 0,
        'reason' => null,
    ];
}

/** @return array<string,mixed> */
function staleIntegration(): array
{
    return [
        'status' => 'degraded',
        'mapping_configured' => true,
        'last_signal_at' => null,
        'last_signal_age_seconds' => 4000,
        'reason' => 'stale',
    ];
}

$components = new RoomPackComponents();

/** @param list<array<string,mixed>> $devices */
function statuses(array $devices, array $options = []): array
{
    global $components, $now;
    $res = $components->statusByDevice($devices, array_replace(['now' => $now], $options));
    $out = [];
    foreach ($res['devices'] as $row) {
        $out[(int) $row['id']] = $row;
    }
    return [$out, $res];
}

// ── ESP online ────────────────────────────────────────────────────────────
[$byId, $res] = statuses([
    dev('RPI', [
        'id' => 1,
        'transport' => 'LOCAL',
        'last_seen_at' => isoAt($now - 10),
        'firmware_variant' => 'CERRADURA',
        'firmware_version' => '2.9-ota-r2',
    ]),
]);
checkPack($byId[1]['state'] === 'ok', 'ESP con heartbeat reciente está ok');
checkPack($byId[1]['liveness'] === 'online', 'ESP con heartbeat reciente está online');
checkPack(str_contains($byId[1]['headline'], 'CERRADURA'), 'el dato clave del ESP es la variante');

// ── ESP offline ───────────────────────────────────────────────────────────
[$byId] = statuses([
    dev('RPI', [
        'id' => 2,
        'transport' => 'LOCAL',
        'last_seen_at' => isoAt($now - 4000),
    ]),
]);
checkPack($byId[2]['state'] === 'error', 'ESP sin heartbeat reciente está en error (rojo)');

// ── QR y cerradura heredan del ESP ────────────────────────────────────────
[$byId] = statuses([
    dev('RPI', ['id' => 1, 'transport' => 'LOCAL', 'last_seen_at' => isoAt($now - 5)]),
    dev('SCANNER', ['id' => 3, 'transport' => 'LOCAL', 'last_seen_at' => null]),
    dev('LOCK', ['id' => 4, 'transport' => 'LOCAL', 'last_seen_at' => null]),
]);
checkPack($byId[3]['state'] === 'warning', 'QR sin señal propia queda en aviso, no en error');
checkPack($byId[3]['inherited'] === true, 'QR se marca heredado del ESP');
checkPack($byId[4]['reason'] === 'inherited_from_esp', 'cerradura hereda el motivo del ESP');

// ── Puerta edge-triggered: silencio ≠ caída ───────────────────────────────
[$byId] = statuses([
    dev('PROXIMITY', [
        'id' => 5,
        'last_seen_at' => isoAt($now - 3 * 86400),
        'integration_status' => staleIntegration(),
        'meta' => ['door_state' => 'CLOSED'],
    ]),
]);
checkPack($byId[5]['state'] === 'ok', 'puerta sin eventos durante días NO está caída');
checkPack($byId[5]['liveness'] === 'idle', 'puerta en silencio se muestra «en espera»');
checkPack($byId[5]['edge_triggered'] === true, 'puerta se marca edge-triggered');
checkPack($byId[5]['headline'] === 'Cerrada', 'el dato clave de la puerta es su estado');

// Puerta «operational» con señal muy antigua: sin cambios, no actividad.
[$byId] = statuses([
    dev('PROXIMITY', [
        'id' => 51,
        'last_seen_at' => isoAt($now - 205112),
        'integration_status' => operationalNow(),
        'meta' => ['door_state' => 'CLOSED'],
    ]),
]);
checkPack($byId[51]['state'] === 'ok', 'puerta operativa con señal antigua sigue sana');
checkPack($byId[51]['liveness'] === 'idle', 'una señal más vieja que el TTL de push es «en espera»');
checkPack($byId[51]['reason'] === 'idle_no_changes', 'la espera explica que no hay cambios');

// Cámara del pack: dato clave legible.
[$byId] = statuses([
    dev('CAMERA', ['id' => 52, 'transport' => 'LOCAL', 'subtype' => 'INTERIOR', 'meta' => []]),
    dev('CAMERA', ['id' => 53, 'transport' => 'LOCAL', 'meta' => ['position' => 'EXTERIOR']]),
]);
checkPack($byId[52]['headline'] === 'Cámara interior', 'la cámara usa su subtipo como dato clave');
checkPack($byId[53]['headline'] === 'Cámara exterior', 'la cámara usa su posición como dato clave');

// Puerta configurada que nunca ha emitido sigue en aviso.
[$byId] = statuses([
    dev('PROXIMITY', [
        'id' => 6,
        'last_seen_at' => null,
        'integration_status' => [
            'status' => 'waiting_signal',
            'mapping_configured' => true,
            'last_signal_at' => null,
            'last_signal_age_seconds' => null,
            'reason' => 'no_signal',
        ],
    ]),
]);
checkPack($byId[6]['state'] === 'warning', 'puerta que nunca emitió sigue en aviso');
checkPack($byId[6]['reason'] === 'no_signal', 'el motivo conserva no_signal');

// ── Luz ───────────────────────────────────────────────────────────────────
[$byId] = statuses([
    dev('SWITCH', [
        'id' => 7,
        'last_seen_at' => isoAt($now - 60),
        'meta' => ['switch_state' => 'ON'],
    ]),
]);
checkPack($byId[7]['state'] === 'ok', 'luz con estado ON está ok');
checkPack($byId[7]['headline'] === 'Encendida', 'el dato clave de la luz es el estado');

[$byId] = statuses([
    dev('SWITCH', [
        'id' => 8,
        'last_seen_at' => isoAt($now - 60),
        'meta' => ['switch_state' => 'OFF', 'switch_unreachable' => true, 'last_error' => 'timeout'],
    ]),
]);
checkPack($byId[8]['state'] === 'warning', 'luz inalcanzable queda en aviso');
checkPack($byId[8]['reason'] === 'no_state_confirmation', 'luz inalcanzable explica el motivo');

// ── Radar con salud viva ──────────────────────────────────────────────────
[$byId] = statuses([
    dev('PRESENCE', [
        'id' => 9,
        'last_seen_at' => isoAt($now - 86400),
        'radar_status' => [
            'state' => 'ok',
            'reason' => null,
            'presence' => 'absent',
            'connectivity' => 'online',
            'telemetry_health' => 'ok',
            'last_received_at' => isoAt($now - 2),
            'age_seconds' => 2,
            'source' => 'radar_frame',
        ],
    ]),
]);
checkPack($byId[9]['state'] === 'ok', 'radar en reposo con telemetría viva está verde');
checkPack($byId[9]['headline'] === 'Sin presencia', 'el dato clave del radar es la presencia');
checkPack($byId[9]['age_seconds'] === 2, 'la edad del radar sale de su telemetría, no de last_seen_at');

// ── Radar en modo banco ───────────────────────────────────────────────────
[$byId, $res] = statuses([
    dev('RPI', ['id' => 1, 'transport' => 'LOCAL', 'last_seen_at' => isoAt($now - 5)]),
    dev('PRESENCE', [
        'id' => 11,
        'meta' => ['staging' => true],
        'last_seen_at' => isoAt($now - 5),
    ]),
]);
checkPack($byId[11]['bench'] === true, 'un radar con meta.staging se marca en banco');
checkPack($res['summary']['total'] === 1, 'el dispositivo en banco no cuenta en el total');
checkPack($res['summary']['bench'] === 1, 'el resumen cuenta los dispositivos en banco');

// ── Resumen y peor estado ─────────────────────────────────────────────────
[$byId, $res] = statuses([
    dev('RPI', ['id' => 1, 'transport' => 'LOCAL', 'last_seen_at' => isoAt($now - 5)]),
    dev('PROXIMITY', ['id' => 2, 'integration_status' => operationalNow()]),
    dev('RPI', ['id' => 3, 'transport' => 'LOCAL', 'last_seen_at' => isoAt($now - 4000)]),
], ['pack_code' => 'PACK_TEST']);
checkPack($res['summary']['total'] === 3, 'el total cuenta todos los dispositivos del pack');
checkPack($res['worst_state'] === 'error', 'el peor estado del pack es rojo si algo está caído');
checkPack($res['summary']['ok'] >= 2, 'los componentes sanos cuentan como ok');

// ── Pack vacío ────────────────────────────────────────────────────────────
[$byId, $res] = statuses([]);
checkPack($byId === [], 'un pack vacío no produce filas');
checkPack($res['summary']['total'] === 0, 'un pack vacío tiene total 0');
checkPack($res['worst_state'] === 'ok', 'un pack vacío no declara un estado peor');

// ── Dispositivo retirado (Tuya) ───────────────────────────────────────────
[$byId] = statuses([
    dev('PRESENCE', ['id' => 12, 'transport' => 'TUYA', 'meta' => ['retired_at' => '2026-01-01 00:00:00']]),
]);
checkPack($byId[12]['state'] === 'missing', 'un dispositivo retirado no se pinta como operativo');
checkPack($byId[12]['reason'] === 'retired', 'el dispositivo retirado explica su estado');

echo "\n" . ($failed === 0 ? 'OK' : 'FAILED') . " — {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
