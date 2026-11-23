<?php
declare(strict_types=1);

/**
 * F150 — política de conectividad de antenas.
 *
 * Pura: sin MQTT, sin BD, sin systemctl. Comprueba que solo se considera
 * conectada una antena con la ingesta viva, el broker conectado, `bridge/state`
 * en online y el coordinador esperado.
 *
 * Run: php tests/Unit/ZigbeeAntennaConnectivityTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeeAntennaConnectivity;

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

$now = 1764000000; // 2026-11-24T14:40:00Z (fijo)
$iso = static fn (int $offset): string => gmdate('Y-m-d\TH:i:s\Z', $now + $offset);

// 45 s de latido (3 latidos de 15 s) y 180 s para ingestas sin latido.
$policy = new ZigbeeAntennaConnectivity(45, 180);

$ingressOk = ['connected' => true, 'updated_at' => $iso(0), 'last_received_at' => $iso(-2)];
$bridgeOk = [
    'state' => 'online',
    'state_at' => $iso(-5),
    'permit_join' => true,
    'permit_join_end' => $iso(200),
    'coordinator_ieee' => '0xf044d3fffe487a3c',
    'channel' => 20,
    'z2m_version' => '2.4.0',
    'updated_at' => $iso(-5),
];

$base = [
    'enabled' => true,
    'ingress_unit_active' => true,
    'ingress' => $ingressOk,
    'bridge' => $bridgeOk,
    'expected_coordinator' => '0xf044d3fffe487a3c',
];

$ok = $policy->evaluate($base, $now);
check('antena conectada', $ok['online'] === true && $ok['state'] === 'online');
check('motivo ok', $ok['reason'] === 'ok');
check('ventana de emparejamiento visible', $ok['permit_join'] === true);
check('coordinador coincide', $ok['coordinator_matches'] === true);
check('edad del latido', $ok['age_seconds'] === 0, (string) $ok['age_seconds']);
check('edad del tráfico informativo', $ok['traffic_age_seconds'] === 2, (string) $ok['traffic_age_seconds']);
check('canal y versión', (int) $ok['channel'] === 20 && $ok['z2m_version'] === '2.4.0');

$disabled = $policy->evaluate(['enabled' => false] + $base, $now);
check('deshabilitada', $disabled['online'] === false && $disabled['state'] === 'disabled');

$unit = $policy->evaluate(['ingress_unit_active' => false] + $base, $now);
check('ingesta parada', $unit['state'] === 'ingress_stopped' && $unit['online'] === false);
check('motivo ingesta parada', $unit['reason'] === 'ingress_stopped');

$noStatus = $policy->evaluate(['ingress' => null] + $base, $now);
check('sin estado de ingesta', $noStatus['state'] === 'ingress_stale');
check('motivo ingress_missing', $noStatus['reason'] === 'ingress_missing');

// F150.1 — el latido manda; el tráfico solo informa.
$quiet = $policy->evaluate([
    'ingress' => [
        'connected' => true,
        'updated_at' => $iso(-10),
        'heartbeat_at' => $iso(-10),
        'last_received_at' => $iso(-3600),
    ],
    'bridge' => ['state_at' => $iso(-3600), 'updated_at' => $iso(-3600)] + $bridgeOk,
] + $base, $now);
check('antena vacía sin tráfico sigue ONLINE', $quiet['online'] === true && $quiet['state'] === 'online');
check('latido fresco', $quiet['heartbeat_age_seconds'] === 10, (string) $quiet['heartbeat_age_seconds']);
check('tráfico viejo solo informativo', $quiet['traffic_age_seconds'] === 3600, (string) $quiet['traffic_age_seconds']);

$hung = $policy->evaluate(['ingress' => [
    'connected' => true,
    'updated_at' => $iso(-120),
    'heartbeat_at' => $iso(-120),
    'last_received_at' => $iso(-120),
]] + $base, $now);
check('latido caducado → ingesta atrasada', $hung['state'] === 'ingress_stale' && $hung['reason'] === 'ingress_stale');

$legacyFresh = $policy->evaluate(['ingress' => ['connected' => true, 'updated_at' => $iso(-100)]] + $base, $now);
check('sin latido (ingesta antigua) usa el umbral de 180 s', $legacyFresh['online'] === true);
check('heartbeat_at null en modo compatible', $legacyFresh['heartbeat_at'] === null);

$stale = $policy->evaluate(['ingress' => ['connected' => true, 'updated_at' => $iso(-600)]] + $base, $now);
check('sin latido y muy atrasado → ingesta atrasada', $stale['state'] === 'ingress_stale' && $stale['reason'] === 'ingress_stale');

$noBroker = $policy->evaluate(['ingress' => ['connected' => false, 'updated_at' => $iso(0), 'heartbeat_at' => $iso(0)]] + $base, $now);
check('sin broker', $noBroker['state'] === 'disconnected');
check('motivo broker_unreachable', $noBroker['reason'] === 'broker_unreachable');

$noBridge = $policy->evaluate(['bridge' => null, 'ingress' => ['connected' => true, 'updated_at' => $iso(0), 'bridge' => null]] + $base, $now);
check('sin estado de Z2M', $noBridge['state'] === 'unknown' && $noBridge['reason'] === 'bridge_unknown');

$offline = $policy->evaluate(['bridge' => ['state' => 'offline'] + $bridgeOk] + $base, $now);
check('Z2M apagado', $offline['state'] === 'z2m_offline');
check('z2m_online falso', $offline['z2m_online'] === false);

$mismatch = $policy->evaluate(['expected_coordinator' => '0xf044d3fffe47dae4'] + $base, $now);
check('coordinador distinto', $mismatch['state'] === 'coordinator_mismatch');
check('coordinador no coincide', $mismatch['coordinator_matches'] === false);

$noCoordinator = $policy->evaluate(['expected_coordinator' => null] + $base, $now);
check('sin coordinador esperado sigue online', $noCoordinator['online'] === true);

$prefixed = $policy->evaluate([
    'expected_coordinator' => '0xF044D3FFFE487A3C',
] + $base, $now);
check('comparación de coordinador sin distinguir mayúsculas', $prefixed['online'] === true);

$permitClosed = $policy->evaluate([
    'bridge' => ['permit_join' => false] + $bridgeOk,
] + $base, $now);
check('ventana cerrada', $permitClosed['permit_join'] === false && $permitClosed['online'] === true);

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
