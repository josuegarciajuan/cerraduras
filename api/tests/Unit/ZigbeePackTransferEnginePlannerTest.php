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
check('adoptado con datos reales → verificado en vivo', $d['action'] === 'verify_live' && $d['verify_state'] === 'VERIFIED_LIVE');
check('fase VERIFIED', $d['phase'] === P::D_VERIFIED);

// ── F153: listado en la antena ≠ datos reales ≠ perdido ───────────────────
$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'PENDING']), null, ['listed' => true]);
check('listado sin datos → LISTED', $d['action'] === 'listed' && $d['verify_state'] === 'LISTED');

$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'LISTED']), null, ['listed' => true]);
check('ya listado → nada', $d['action'] === 'none');

$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'PENDING', 'kind' => 'PROXIMITY']), null, ['listed' => true, 'physical_required' => true]);
check('sensor que duerme → espera prueba física', $d['action'] === 'await_physical' && $d['verify_state'] === 'AWAITING_PHYSICAL');

$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'AWAITING_PHYSICAL', 'kind' => 'PROXIMITY']), null, ['listed' => true, 'physical_required' => true]);
check('esperando prueba física → nada', $d['action'] === 'none');

$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'VERIFIED_LIVE']), null, ['left' => true]);
check('salió de la red → LOST', $d['action'] === 'lost' && $d['verify_state'] === 'LOST');

$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'LOST']), null, ['left' => true, 'live' => true]);
check('perdido no revive solo', $d['action'] === 'none');

$d = P::decideDevice($row('ADOPTED', ['verify_state' => 'UNVERIFIED']), null, ['live' => true]);
check('sin datos y llega un dato real → verificado en vivo', $d['action'] === 'verify_live');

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
check('todos adoptados, sin datos → pendiente de verificar', $r['status'] === 'PENDING_VERIFICATION' && $r['phase'] === P::PHASE_VERIFYING);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'AWAITING_PHYSICAL'])], ['verify_grace_expired' => true]);
check('sin prueba física pasada la gracia → PARTIAL', $r['status'] === 'PARTIAL');

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'PENDING'])], ['cleanup_pending' => true]);
check('limpieza pendiente manda sobre verificación', $r['phase'] === P::PHASE_SOURCE_CLEANUP);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'VERIFIED']), $row('SKIPPED', ['verify_state' => 'VERIFIED'])], []);
check('todos vinculados → COMPLETED', $r['status'] === 'COMPLETED' && $r['phase'] === P::PHASE_DONE);
check('no hay pendientes', $r['pending'] === 0 && $r['failed'] === 0);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'VERIFIED'])], ['window_close_pending' => true]);
check('cerrando ventana → IN_PROGRESS', $r['status'] === 'IN_PROGRESS' && $r['phase'] === P::PHASE_WINDOW_CLOSING);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'VERIFIED']), $row('NOT_SEEN')], []);
check('uno no apareció → PARTIAL', $r['status'] === 'PARTIAL' && $r['failed'] === 1);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'UNVERIFIED'])], ['verify_grace_expired' => true]);
check('sin datos reales no se cierra como completado', $r['status'] === 'PARTIAL');

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'UNVERIFIED'])], []);
check('sin datos reales y con gracia → pendiente de verificar', $r['status'] === 'PENDING_VERIFICATION');

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'LOST'])], []);
check('un dispositivo perdido degrada la transferencia', $r['status'] === 'PARTIAL' && $r['lost'] === 1);

$r = P::decideTransfer([$row('ADOPTED', ['verify_state' => 'VERIFIED_LIVE'])], []);
check('verificado en vivo → COMPLETED', $r['status'] === 'COMPLETED');

$r = P::decideTransfer([$row('SKIPPED', ['verify_state' => 'VERIFIED'])], []);
check('solo ya estaba → COMPLETED', $r['status'] === 'COMPLETED' && $r['skipped'] === 1);

check('fase inicial sin adoptados', P::initialPhase([$row('PENDING')]) === P::PHASE_WAITING);

// ── F153: estado tras la reverificación diferida ─────────────────────────
$post = P::decidePostCheck([$row('ADOPTED', ['verify_state' => 'VERIFIED_LIVE'])], false);
check('reverificación: todo con datos reales → COMPLETED', $post['status'] === 'COMPLETED');

$post = P::decidePostCheck([$row('ADOPTED', ['verify_state' => 'VERIFIED_LIVE']), $row('ADOPTED', ['verify_state' => 'LOST'])], false);
check('reverificación: uno perdido → DEGRADED', $post['status'] === 'DEGRADED' && $post['lost'] === 1);

$post = P::decidePostCheck([$row('ADOPTED', ['verify_state' => 'AWAITING_PHYSICAL'])], false);
check('reverificación: falta prueba física → PENDING_VERIFICATION', $post['status'] === 'PENDING_VERIFICATION');

$post = P::decidePostCheck([$row('ADOPTED', ['verify_state' => 'AWAITING_PHYSICAL'])], true);
check('reverificación: gracia agotada → PARTIAL', $post['status'] === 'PARTIAL' && $post['unverified'] === 1);

// ── F153.1: limpieza del origen ──────────────────────────────────────────
$c = P::decideCleanup(false, false, 0);
check('origen sin el dispositivo → DONE aunque no confirme el remove', $c['state'] === 'DONE');
check('se explica que no hubo confirmación', str_contains($c['message'], 'no confirmó'));

$c = P::decideCleanup(false, true, 0);
check('origen sin el dispositivo y remove confirmado → DONE', $c['state'] === 'DONE' && $c['error'] === null);

$c = P::decideCleanup(true, true, 0);
check('origen todavía lo lista → UNCONFIRMED', $c['state'] === 'UNCONFIRMED');

$c = P::decideCleanup(null, true, 1);
check('no se pudo releer el origen → UNCONFIRMED', $c['state'] === 'UNCONFIRMED');

$c = P::decideCleanup(true, false, 5, 5);
check('tras el tope de intentos → FAILED', $c['state'] === 'FAILED');
check('el tope queda escrito en el motivo', str_contains((string) $c['error'], '5 intentos'));

$c = P::decideCleanup(null, false, 4, 5);
check('por debajo del tope se sigue reintentando', $c['state'] === 'UNCONFIRMED');

check('fase inicial con adoptado', P::initialPhase([$row('ADOPTED')]) === P::PHASE_ADOPTING);

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
