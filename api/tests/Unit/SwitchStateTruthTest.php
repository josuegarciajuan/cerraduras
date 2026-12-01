<?php
declare(strict_types=1);

/**
 * F197 — estado verídico de la luz (SwitchStateTruth).
 *
 * Run: php tests/Unit/SwitchStateTruthTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Devices\SwitchStateTruth;

$passed = 0;
$failed = 0;
function checkTruth(bool $cond, string $message): void
{
    global $passed, $failed;
    $cond ? $passed++ : $failed++;
    echo ($cond ? 'PASS ' : 'FAIL ') . $message . "\n";
}

function truthAssert(string $label, array $meta, string $status, ?string $state, string $reason): void
{
    $t = SwitchStateTruth::project($meta);
    $ok = ($t['verification_status'] === $status)
        && ($t['state'] === $state)
        && ($t['reason'] === $reason);
    checkTruth($ok, $label . ' → ' . $status . ' / state=' . var_export($state, true)
        . ' (got ' . $t['verification_status'] . ' / ' . var_export($t['state'], true)
        . ' / ' . $t['reason'] . ')');
}

// ── Casos base ────────────────────────────────────────────────────────────
truthAssert('sin reporte ni orden', [], 'NO_DATA', null, 'no_report');

truthAssert('reporte ON sin orden', [
    'switch_state' => 'ON',
    'switch_state_at' => '2026-11-30T10:55:21.391Z',
], 'REPORTED', 'ON', 'reported_only');

truthAssert('reporte OFF sin orden', [
    'switch_state' => 'off',
    'switch_state_at' => '2026-11-30T10:55:21.391Z',
], 'REPORTED', 'OFF', 'reported_only');

// ── Confirmación por orden temporal ───────────────────────────────────────
truthAssert('orden OFF confirmada por reporte posterior', [
    'switch_state' => 'OFF',
    'switch_state_at' => '2026-12-01T06:34:05Z',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
], 'CONFIRMED', 'OFF', 'command_confirmed');

truthAssert('orden ON confirmada por reporte con milisegundos', [
    'switch_state' => 'ON',
    'switch_state_at' => '2026-12-01T06:34:03.271Z',
    'last_command' => 'ON',
    'commanded_at' => '2026-12-01T06:34:03.120Z',
], 'CONFIRMED', 'ON', 'command_confirmed');

truthAssert('orden posterior al reporte sin fallo declarado', [
    'switch_state' => 'ON',
    'switch_state_at' => '2026-11-30T10:55:21.391Z',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
], 'PENDING', null, 'awaiting_confirmation');

truthAssert('reporte contrario posterior a la orden', [
    'switch_state' => 'ON',
    'switch_state_at' => '2026-12-01T06:34:09Z',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
], 'CONFLICT', 'ON', 'order_not_applied');

// ── Inalcanzable y errores ────────────────────────────────────────────────
truthAssert('HOTEL7: reporte ON antiguo y orden OFF sin confirmar', [
    'switch_state' => 'ON',
    'switch_state_at' => '2026-11-30T10:55:21.391Z',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
    'switch_unreachable' => true,
    'switch_unreachable_at' => '2026-12-01T06:34:03Z',
    'last_error' => 'no_state_confirmation',
    'last_error_at' => '2026-12-01T06:34:03Z',
], 'UNREACHABLE', null, 'no_state_confirmation');

truthAssert('error posterior a la orden sin flag de inalcanzable', [
    'switch_state' => 'ON',
    'switch_state_at' => '2026-11-30T10:55:21.391Z',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
    'last_error' => 'no_state_confirmation',
    'last_error_at' => '2026-12-01T06:35:00Z',
], 'UNREACHABLE', null, 'no_state_confirmation');

truthAssert('error anterior a la orden no invalida la espera', [
    'switch_state' => 'ON',
    'switch_state_at' => '2026-11-30T10:55:21.391Z',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
    'last_error' => 'old_error',
    'last_error_at' => '2026-11-30T09:00:00Z',
], 'PENDING', null, 'awaiting_confirmation');

truthAssert('reporte sin fecha y orden presente', [
    'switch_state' => 'ON',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
], 'INVALID_TIMELINE', null, 'invalid_timeline');

truthAssert('fechas imposibles', [
    'switch_state' => 'ON',
    'switch_state_at' => 'not-a-date',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
], 'INVALID_TIMELINE', null, 'invalid_timeline');

// ── Coherencia de banderas ────────────────────────────────────────────────
$hotel7 = SwitchStateTruth::project([
    'switch_state' => 'ON',
    'switch_state_at' => '2026-11-30T10:55:21.391Z',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
    'switch_unreachable' => true,
    'last_error' => 'no_state_confirmation',
    'last_error_at' => '2026-12-01T06:34:03Z',
]);
checkTruth($hotel7['state_confirmed'] === false, 'HOTEL7: state_confirmed=false');
checkTruth($hotel7['command_confirmed'] === false, 'HOTEL7: command_confirmed=false');
checkTruth($hotel7['pending_confirmation'] === false, 'HOTEL7: no queda «pendiente», está inalcanzable');
checkTruth($hotel7['unreachable'] === true, 'HOTEL7: unreachable=true');
checkTruth($hotel7['reported_state'] === 'ON' && $hotel7['last_command'] === 'OFF',
    'HOTEL7: conserva reporte ON y orden OFF como hechos separados');
checkTruth($hotel7['state'] === null, 'HOTEL7: el estado actual no afirma ON ni OFF');

$confirmed = SwitchStateTruth::project([
    'switch_state' => 'OFF',
    'switch_state_at' => '2026-12-01T06:34:05Z',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
]);
checkTruth($confirmed['state_confirmed'] === true && $confirmed['command_confirmed'] === true,
    'confirmado: state_confirmed y command_confirmed');
checkTruth($confirmed['pending_confirmation'] === false, 'confirmado: no pending');
checkTruth($confirmed['confirmed'] === true, 'confirmado: alias confirmed');

$conflict = SwitchStateTruth::project([
    'switch_state' => 'ON',
    'switch_state_at' => '2026-12-01T06:34:09Z',
    'last_command' => 'OFF',
    'commanded_at' => '2026-12-01T06:34:03Z',
]);
checkTruth($conflict['state'] === 'ON' && $conflict['state_confirmed'] === true,
    'conflicto: se muestra el hecho físico con state_confirmed');
checkTruth($conflict['command_confirmed'] === false, 'conflicto: la orden no está confirmada');

// ── Parsing de fechas ─────────────────────────────────────────────────────
$ms = SwitchStateTruth::parseMs('2026-12-01T06:34:03.271Z');
$seconds = SwitchStateTruth::parseMs('2026-12-01T06:34:03Z');
checkTruth($ms !== null && $seconds !== null && $ms - $seconds === 271,
    'parseMs conserva milisegundos');
checkTruth(SwitchStateTruth::parseMs('') === null, 'parseMs vacío → null');
checkTruth(SwitchStateTruth::parseMs('2026-13-45T99:99:99Z') === null,
    'parseMs fecha inválida → null');

// ── Indicador de la UI ────────────────────────────────────────────────────
$panel = (string) file_get_contents(dirname(__DIR__, 2) . '/public/panel/assets/panel-v2.js');
checkTruth(str_contains($panel, 'lightIsVerified') && str_contains($panel, 'sendRoomLight'),
    'panel: helper de verificación y envío explícito');
checkTruth(str_contains($panel, "this.openRoomDrawer(id)"),
    'panel: con estado desconocido no alterna, abre el detalle');
checkTruth(str_contains($panel, "'Sin confirmar'"),
    'panel: el cajón rotula «Sin confirmar» en vez de inventar ON/OFF');
checkTruth(!preg_match('/light\.state === \'ON\' \? \'off\' : \'on\'/', $panel),
    'panel: no queda alternancia implícita por estado crudo');

$dashboard = (string) file_get_contents(dirname(__DIR__, 2) . '/public/dashboard.html');
checkTruth(str_contains($dashboard, 'roomLightLabel'), 'dashboard: etiqueta verídica de la luz');

$service = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Domain/Rooms/RoomControlStatusService.php');
checkTruth(str_contains($service, 'SwitchStateTruth::project'),
    'servicio de estado usa la proyección única');
checkTruth(!str_contains($service, 'private function normalizeSwitchState'),
    'servicio sin cálculo duplicado antiguo');

$map = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Domain/HotelMap/MapRoomViewBuilder.php');
checkTruth(str_contains($map, 'SwitchStateTruth::project'), 'plano usa la proyección única');

$switch = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Domain/Devices/SwitchService.php');
checkTruth(str_contains($switch, '$commandedAt = Clock::nowIsoUtcMillis();'),
    'SwitchService captura la hora de la orden antes de publicar');

$ingest = (string) file_get_contents(
    dirname(__DIR__, 2) . '/src/Infrastructure/Gateways/Sensor/ZigbeeSwitchStateService.php'
);
checkTruth(str_contains($ingest, 'SwitchStateTruth::parseMs'), 'ingesta compara horas para refrescar');

echo "\nTotal: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
