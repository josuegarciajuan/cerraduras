<?php
declare(strict_types=1);

/**
 * F150 — decisiones del motor de cambio de antena.
 *
 * Pura: recibe filas, planes y opciones; devuelve el siguiente paso. Cubre el
 * camino completo (espera → unido → entrevista → renombrar → adoptar →
 * verificar → limpiar) y los finales (COMPLETED/PARTIAL).
 *
 * Run: php tests/Unit/ZigbeePackTransferEnginePlannerTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeePackTransferEnginePlanner as P;
use App\Domain\Zigbee\ZigbeePackTransferPlanner as Planner;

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

$row = static fn (string $status, array $extra = []): array => $extra + [
    'status' => $status,
    'phase' => 'PENDING',
    'verify_state' => 'PENDING',
    'adopted_at' => null,
];

$plan = static fn (string $status, array $extra = []): array => $extra + [
    'status' => $status,
    'desired_friendly' => 'hotel1-zb-puerta',
    'current_friendly' => '0x983268fffe99107b',
    'ieee' => '0x983268fffe99107b',
    'kind' => 'PROXIMITY',
];

// ── Dispositivo ────────────────────────────────────────────────────────────
$d = P::decideDevice($row('PENDING'), null, []);
check('sin aparecer → espera', $d['action'] === 'wait');

$d = P::decideDevice($row('PENDING'), null, ['window_expired' => true]);
check('ventana caducada sin aparecer → no apareció', $d['action'] === 'not_seen' && $d['status'] === 'NOT_SEEN');
check('código device_not_seen', $d['error_code'] === 'device_not_seen');

$d = P::decideDevice($row('PENDING'), null, ['force_close' => true]);
check('cierre forzado sin aparecer → no apareció', $d['action'] === 'not_seen');

$d = P::decideDevice($row('PENDING'), null, ['in_bridge' => true]);
check('aparece en bridge sin plan → detectado', $d['action'] === 'detected' && $d['status'] === 'DETECTED');
check('fase JOINED', $d['phase'] === P::D_JOINED);

$d = P::decideDevice($row('PENDING'), $plan(Planner::WAIT), ['in_bridge' => true, 'interview_complete' => false]);
check('entrevista pendiente', $d['action'] === 'interview_incomplete');
check('fase INTERVIEW', $d['phase'] === P::D_INTERVIEW);
check('fuente interview_incomplete', $d['error_code'] === 'interview_incomplete');

$d = P::decideDevice($row('PENDING'), $plan(Planner::WAIT), ['in_bridge' => true, 'interview_complete' => true]);
check('entrevista completa y nombre distinto → renombrar', $d['action'] === 'rename');
check('fase READY', $d['phase'] === P::D_READY);

$d = P::decideDevice($row('PENDING'), $plan(Planner::ADOPT, ['current_friendly' => 'hotel1-zb-puerta']), []);
check('nombre igual → adoptar directo', $d['action'] === 'adopt');

$d = P::decideDevice($row('PENDING'), $plan(Planner::ERROR, [
    'error_code' => 'identity_mismatch',
    'error_message' => 'la identidad no coincide',
]), []);
check('error de plan → fallo', $d['action'] === 'fail' && $d['status'] === 'FAILED');
check('propaga el motivo', $d['error_code'] === 'identity_mismatch');

$d = P::decideDevice($row('PENDING'), $plan(Planner::SKIP), []);
check('ya estaba → skip', $d['action'] === 'already' && $d['status'] === 'SKIPPED');

$d = P::decideDevice($row('PENDING'), $plan(Planner::WAIT), ['in_bridge' => false, 'window_expired' => false]);
check('plan WAIT sin bridge → espera', $d['action'] === 'wait');

$d = P::decideDevice($row('DETECTED'), $plan(Planner::WAIT), ['in_bridge' => false, 'window_expired' => true]);
check('detectado que se perdió y ventana caducada → no apareció', $d['action'] === 'not_seen');

$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'PENDING', 'adopted_at' => '2026-11-24 10:00:00.000']), null, ['device_seen' => true]);
check('adoptado con tráfico → verificado', $d['action'] === 'verify' && $d['verify_state'] === 'VERIFIED');
check('fase VERIFIED', $d['phase'] === P::D_VERIFIED);

$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'PENDING']), null, ['verify_expired' => true]);
check('sin tráfico tras la espera → sin verificar', $d['action'] === 'unverified' && $d['verify_state'] === 'UNVERIFIED');

$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'PENDING']), null, []);
check('adoptado esperando verificación → nada', $d['action'] === 'none');

$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'VERIFIED']), null, ['device_seen' => true]);
check('ya verificado → nada', $d['action'] === 'none');

$d = P::decideDevice($row('FAILED'), $plan(Planner::ADOPT), []);
check('fallo terminal → nada', $d['action'] === 'none');

$d = P::decideDevice($row('NOT_SEEN'), null, ['in_bridge' => true]);
check('no apareció terminal → nada', $d['action'] === 'none');

$d = P::decideDevice($row('PENDING'), null, ['window_expired' => true, 'bridge_ok' => false]);
check('antena ilegible → no se declara "no apareció"', $d['action'] === 'wait');

$d = P::decideDevice($row('DETECTED'), $plan(Planner::WAIT), ['in_bridge' => false, 'window_expired' => true, 'bridge_ok' => false]);
check('antena ilegible con detectado → espera', $d['action'] === 'wait');

// ── Transferencia ──────────────────────────────────────────────────────────
$r = P::decideTransfer([$row('PENDING'), $row('PENDING')], []);
check('dos pendientes → IN_PROGRESS', $r['status'] === 'IN_PROGRESS' && $r['phase'] === P::PHASE_WAITING);
check('pendientes contados', $r['pending'] === 2);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'VERIFIED']), $row('PENDING')], []);
check('uno vinculado → fase ADOPTING', $r['status'] === 'IN_PROGRESS' && $r['phase'] === P::PHASE_ADOPTING);

$r = P::decideTransfer([$row('PENDING')], ['window_expired' => true]);
check('ventana caducada con pendiente → PARTIAL', $r['status'] === 'PARTIAL');
check('fallo contado', $r['failed'] === 1 && $r['pending'] === 0);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'PENDING'])], []);
check('todos adoptados, verificando → IN_PROGRESS', $r['status'] === 'IN_PROGRESS' && $r['phase'] === P::PHASE_VERIFYING);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'PENDING'])], ['cleanup_pending' => true]);
check('limpieza pendiente manda sobre verificación', $r['phase'] === P::PHASE_SOURCE_CLEANUP);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'VERIFIED']), $row('SKIPPED', ['verify_state' => 'VERIFIED'])], []);
check('todos vinculados → COMPLETED', $r['status'] === 'COMPLETED' && $r['phase'] === P::PHASE_DONE);
check('no hay pendientes', $r['pending'] === 0 && $r['failed'] === 0);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'VERIFIED'])], ['window_close_pending' => true]);
check('cerrando ventana → IN_PROGRESS', $r['status'] === 'IN_PROGRESS' && $r['phase'] === P::PHASE_WINDOW_CLOSING);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'VERIFIED']), $row('NOT_SEEN')], []);
check('uno no apareció → PARTIAL', $r['status'] === 'PARTIAL' && $r['failed'] === 1);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'UNVERIFIED'])], []);
check('unverified no bloquea el cierre', $r['status'] === 'COMPLETED');

$r = P::decideTransfer([$row('SKIPPED', ['verify_state' => 'VERIFIED'])], []);
check('solo ya estaba → COMPLETED', $r['status'] === 'COMPLETED' && $r['skipped'] === 1);

check('fase inicial sin adoptados', P::initialPhase([$row('PENDING')]) === P::PHASE_WAITING);
check('fase inicial con adoptado', P::initialPhase([$row('ADOPTED')]) === P::PHASE_ADOPTING);

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
