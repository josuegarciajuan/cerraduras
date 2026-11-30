<?php
declare(strict_types=1);

/**
 * F139 — política de ocupación v2 (evidencia por ciclo de puerta).
 *
 * Run: php tests/Unit/StandardOccupancyV2Test.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\IotSession;
use App\Domain\Presence\PresenceEvent;
use App\Domain\Presence\StandardOccupancyPolicy as P;
use App\Domain\Presence\StandardOccupancyConfig as C;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
        return;
    }
    $fail++;
    echo "  FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

const NOW = 1_700_000_000_000;
const OPEN_MS = NOW - 60_000;
const CLOSE_MS = NOW - 30_000;

function base(array $overrides = []): array
{
    return array_merge([
        'state' => P::STATE_VACANT_CONFIRMED,
        'presence' => IotSession::PRESENCE_ABSENT,
        'sensor' => '',
        'value' => '',
        'door_state' => IotSession::DOOR_CLOSED,
        'cycle_kind' => null,
        'now_ms' => NOW,
        'entry_window_ms' => 30_000,
        'exit_watch_ms' => 90_000,
        'close_grace_ms' => 3_000,
        'revert_window_ms' => 300_000,
        'ghost_sustain_ms' => 20_000,
        'uncertain_resolve_ms' => 600_000,
        'exit_cycle_max_ms' => 30_000,
        'active_stay' => false,
        'access_context' => false,
        'recent_open' => false,
        'recent_close' => false,
        'entry_confirmed' => false,
        'is_repeat' => false,
        'radar_health' => P::HEALTH_OK,
        'policy' => 'v2',
        'night' => false,
        'last_close_ms' => CLOSE_MS,
        'last_open_ms' => OPEN_MS,
        'last_activity_ms' => null,
        'vacated_ms' => null,
        'ghost_since_ms' => null,
    ], $overrides);
}

function decide(array $o): array
{
    return P::decide(base($o));
}

function resolve(array $o): array
{
    return P::resolve(base($o));
}

// --- Salida: nunca vaciar por silencio ---------------------------------------
$r = decide([
    'state' => P::STATE_DOOR_OPEN,
    'door_state' => IotSession::DOOR_OPEN,
    'sensor' => PresenceEvent::SENSOR_PROXIMITY,
    'value' => PresenceEvent::VALUE_CLOSED,
    'cycle_kind' => 'exit',
    'door_state_after' => IotSession::DOOR_CLOSED,
]);
check('cierre tras salida sin presencia → EXIT_VERIFY, no vacío', $r['state'] === P::STATE_EXIT_VERIFY);
check('la ventana de vigilancia queda abierta', ($r['vacancy_deadline_ms'] ?? 0) > NOW);
check('la luz no se apaga al cerrar', $r['light'] !== P::LIGHT_OFF);

// Fase pendiente → calma (nadie visible tras el margen del que sale)
$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'pending', 'exit_close_ms' => CLOSE_MS]);
check('pendiente vencida sin presencia → fase calma', $r['state'] === P::STATE_EXIT_VERIFY && $r['exit_phase'] === 'quiet');
check('la calma tiene su propio plazo', ($r['vacancy_deadline_ms'] ?? 0) === NOW + 30_000);
check('fin del margen no apaga la luz', $r['light'] === P::LIGHT_ON);

// Fase pendiente → residuo (el radar sigue viendo a alguien)
$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'pending', 'exit_close_ms' => CLOSE_MS, 'presence' => IotSession::PRESENCE_PRESENT]);
check('pendiente con presencia → fase residuo', $r['state'] === P::STATE_EXIT_VERIFY && $r['exit_phase'] === 'residual');
check('residuo se reevalúa', ($r['vacancy_deadline_ms'] ?? 0) === NOW + 15_000);

// Residuo antes de M: se sigue esperando
$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'residual', 'exit_close_ms' => NOW - 60_000, 'presence' => IotSession::PRESENCE_PRESENT]);
check('residuo antes de M mantiene la espera', $r['state'] === P::STATE_EXIT_VERIFY && $r['exit_phase'] === 'residual');

// Residuo al llegar a M: NO vacía, informa
$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'residual', 'exit_close_ms' => NOW - 200_000, 'presence' => IotSession::PRESENCE_PRESENT]);
check('M no fuerza el vacío: pasa a ocupado sin confirmar', $r['state'] === P::STATE_OCCUPIED);
check('M deja constancia del motivo', $r['reason'] === P::REASON_EXIT_UNCONFIRMED);
check('M mantiene la luz', $r['light'] === P::LIGHT_CANCEL_OFF);

// Calma vencida: solo ahora se declara vacío
$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'quiet', 'exit_close_ms' => CLOSE_MS]);
check('calma vencida sin actividad → VACANT_CONFIRMED', $r['state'] === P::STATE_VACANT_CONFIRMED);
check('salida confirmada', ($r['confirmed_exit'] ?? false) === true);
check('luz OFF al confirmar', $r['light'] === P::LIGHT_OFF);
check('se guarda el instante de vacío (reversible)', $r['vacated_ms'] === NOW);
check('la fase de salida se limpia', ($r['exit_phase'] ?? null) === null);

$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'quiet', 'last_activity_ms' => CLOSE_MS + 20_000]);
check('actividad tras el cierre → OCCUPIED (alguien quedó)', $r['state'] === P::STATE_OCCUPIED);
check('OCCUPIED cancela el OFF', $r['light'] !== P::LIGHT_OFF);

$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'quiet', 'last_activity_ms' => CLOSE_MS + 1_000]);
check('actividad dentro del margen del que sale no cuenta', $r['state'] === P::STATE_VACANT_CONFIRMED);

// F190: radar stale en la calma espera a que madure la ausencia por silencio.
$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'quiet', 'radar_health' => P::HEALTH_STALE]);
check('radar sin datos en la calma espera la ausencia por silencio', $r['state'] === P::STATE_EXIT_VERIFY);
check('luz protegida mientras se espera', $r['light'] === P::LIGHT_ON);

$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'quiet', 'door_state' => IotSession::DOOR_OPEN]);
check('puerta abierta al vencer → UNCERTAIN', $r['state'] === P::STATE_OCCUPANCY_UNCERTAIN);

// Puerta no fiable: la calma es mucho más larga
$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'pending', 'exit_close_ms' => CLOSE_MS, 'door_trusted' => false]);
check('puerta no fiable → calma degradada', ($r['vacancy_deadline_ms'] ?? 0) >= NOW + 1_000_000);

// Acceso pendiente: una credencial no es una entrada
$r = decide(['state' => P::STATE_VACANT_CONFIRMED, 'sensor' => PresenceEvent::SENSOR_PRESENCE, 'value' => PresenceEvent::VALUE_PRESENT, 'access_pending' => true, 'vacated_ms' => NOW - 3_600_000]);
check('presencia con acceso pendiente → ACCESS_PENDING', $r['state'] === P::STATE_ACCESS_PENDING);
check('acceso pendiente no se trata como fantasma', $r['reason'] === P::REASON_ACCESS_PENDING);

$r = resolve(['state' => P::STATE_ACCESS_PENDING, 'access_pending' => true]);
check('acceso pendiente vigente se mantiene', $r['state'] === P::STATE_ACCESS_PENDING);
$r = resolve(['state' => P::STATE_ACCESS_PENDING, 'access_pending' => false]);
check('acceso pendiente caducado sin abrir → vacío', $r['state'] === P::STATE_VACANT_CONFIRMED);

// --- Entrada ----------------------------------------------------------------
$r = decide([
    'state' => P::STATE_DOOR_OPEN,
    'door_state' => IotSession::DOOR_OPEN,
    'sensor' => PresenceEvent::SENSOR_PROXIMITY,
    'value' => PresenceEvent::VALUE_CLOSED,
    'cycle_kind' => 'entry',
    'presence' => IotSession::PRESENCE_ABSENT,
]);
check('cierre sin presencia tras apertura → ENTRY_VERIFY', $r['state'] === P::STATE_ENTRY_VERIFY);
check('plazo de entrada a 30 s', ($r['entry_deadline_ms'] ?? 0) === NOW + 30_000);

$r = decide([
    'state' => P::STATE_DOOR_OPEN,
    'door_state' => IotSession::DOOR_OPEN,
    'sensor' => PresenceEvent::SENSOR_PROXIMITY,
    'value' => PresenceEvent::VALUE_CLOSED,
    'cycle_kind' => 'entry',
    'presence' => IotSession::PRESENCE_ABSENT,
    'last_activity_ms' => OPEN_MS + 10_000,
]);
check('entrada rápida con aviso durante la apertura → OCCUPIED', $r['state'] === P::STATE_OCCUPIED);
check('entrada consolidada', ($r['confirmed_entry'] ?? false) === true);

$r = resolve(['state' => P::STATE_ENTRY_VERIFY, 'entry_deadline_ms' => NOW - 1]);
check('plazo de entrada sin actividad → VACANT_CONFIRMED', $r['state'] === P::STATE_VACANT_CONFIRMED);
check('no entró nadie: luz OFF', $r['light'] === P::LIGHT_OFF);

$r = resolve([
    'state' => P::STATE_ENTRY_VERIFY,
    'entry_deadline_ms' => NOW - 1,
    'last_activity_ms' => CLOSE_MS + 15_000,
]);
check('plazo de entrada con actividad tardía → OCCUPIED', $r['state'] === P::STATE_OCCUPIED);

$r = resolve([
    'state' => P::STATE_ENTRY_VERIFY,
    'entry_deadline_ms' => NOW - 1,
    'radar_health' => P::HEALTH_STALE,
]);
check('plazo de entrada sin radar → UNCERTAIN', $r['state'] === P::STATE_OCCUPANCY_UNCERTAIN);

// --- Fantasmas en sala vacía -------------------------------------------------
$r = decide([
    'state' => P::STATE_VACANT_CONFIRMED,
    'sensor' => PresenceEvent::SENSOR_PRESENCE,
    'value' => PresenceEvent::VALUE_PRESENT,
    'vacated_ms' => NOW - 3_600_000,
    'ghost_since_ms' => null,
]);
check('fantasma sin puerta ni ventana → se ignora', $r['state'] === P::STATE_VACANT_CONFIRMED);
check('fantasma no enciende', $r['light'] === P::LIGHT_OFF);
check('fantasma registra su inicio', $r['ghost_since_ms'] === NOW);

$r = decide([
    'state' => P::STATE_VACANT_CONFIRMED,
    'sensor' => PresenceEvent::SENSOR_PRESENCE,
    'value' => PresenceEvent::VALUE_PRESENT,
    'vacated_ms' => NOW - 3_600_000,
    'ghost_since_ms' => NOW - 25_000,
]);
check('fantasma sostenido → UNCERTAIN (protege)', $r['state'] === P::STATE_OCCUPANCY_UNCERTAIN);
check('fantasma sostenido enciende', $r['light'] === P::LIGHT_ON);

$r = decide([
    'state' => P::STATE_VACANT_CONFIRMED,
    'sensor' => PresenceEvent::SENSOR_PRESENCE,
    'value' => PresenceEvent::VALUE_PRESENT,
    'vacated_ms' => NOW - 60_000,
]);
check('presencia dentro de la ventana de reversión → OCCUPIED', $r['state'] === P::STATE_OCCUPIED);
check('reversión enciende', $r['light'] === P::LIGHT_CANCEL_OFF);

// --- Ausencia sin ciclo ------------------------------------------------------
$r = decide([
    'state' => P::STATE_OCCUPIED,
    'sensor' => PresenceEvent::SENSOR_PRESENCE,
    'value' => PresenceEvent::VALUE_ABSENT,
    'presence' => IotSession::PRESENCE_PRESENT,
    'cycle_kind' => null,
    'recent_close' => false,
]);
check('ausencia sin ciclo → UNCERTAIN, no vacía', $r['state'] === P::STATE_OCCUPANCY_UNCERTAIN);
check('luz protegida', $r['light'] === P::LIGHT_ON);

$r = resolve([
    'state' => P::STATE_OCCUPANCY_UNCERTAIN,
    'uncertain_since_ms' => NOW - 700_000,
    'last_activity_ms' => NOW - 700_000,
]);
check('incertidumbre con ciclo de puerta posterior → VACANT', $r['state'] === P::STATE_VACANT_CONFIRMED);
check('resolución apaga la luz', $r['light'] === P::LIGHT_OFF);
check('resolución usa motivo de ciclo de puerta', $r['reason'] === P::REASON_UNCERTAIN_RESOLVED_DOOR);

$r = resolve([
    'state' => P::STATE_OCCUPANCY_UNCERTAIN,
    'uncertain_since_ms' => NOW - 700_000,
    'last_activity_ms' => NOW - 700_000,
    'last_open_ms' => null,
]);
check('silencio sin ciclo de puerta → sigue incierta', $r['state'] === P::STATE_OCCUPANCY_UNCERTAIN);

$r = resolve([
    'state' => P::STATE_OCCUPANCY_UNCERTAIN,
    'uncertain_since_ms' => NOW - 700_000,
    'last_activity_ms' => NOW - 700_000,
    'presence' => IotSession::PRESENCE_PRESENT,
]);
check('con presencia vigente la incertidumbre no vacía', $r['state'] !== P::STATE_VACANT_CONFIRMED);

$r = resolve([
    'state' => P::STATE_OCCUPANCY_UNCERTAIN,
    'uncertain_since_ms' => NOW - 700_000,
    'last_activity_ms' => NOW - 700_000,
    'radar_health' => P::HEALTH_STALE,
]);
check('radar stale no resuelve incertidumbre', $r['state'] === P::STATE_OCCUPANCY_UNCERTAIN);

// --- Puerta y ocupación ------------------------------------------------------
$r = decide([
    'state' => P::STATE_OCCUPIED,
    'sensor' => PresenceEvent::SENSOR_PROXIMITY,
    'value' => PresenceEvent::VALUE_OPEN,
]);
check('apertura → DOOR_OPEN (umbral)', $r['state'] === P::STATE_DOOR_OPEN);
check('apertura enciende', $r['light'] === P::LIGHT_CANCEL_OFF);
check('apertura desde OCCUPIED abre ciclo de salida', $r['cycle_kind'] === 'exit');

$r = resolve(['state' => P::STATE_OCCUPIED]);
check('OCCUPIED con radar sano mantiene', $r['state'] === P::STATE_OCCUPIED);
$r = resolve(['state' => P::STATE_OCCUPIED, 'radar_health' => P::HEALTH_STALE]);
check('OCCUPIED sin radar → UNCERTAIN', $r['state'] === P::STATE_OCCUPANCY_UNCERTAIN);

// --- Ventanas de configuración ----------------------------------------------
check('ventana de noche más larga', C::exitWatchSeconds(true) > C::exitWatchSeconds(false));
check('noche 2:00', C::isNight(2) === true && C::isNight(12) === false);

// --- Sin flags, la v2 no se activa -------------------------------------------
$r = P::decide(base(['policy' => 'v1', 'state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1]));
check('v1 conserva su comportamiento', isset($r['state']));


// --- Autocuración de estados huérfanos --------------------------------------
$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => null, 'exit_phase' => null, 'exit_close_ms' => null]);
check('EXIT_VERIFY sin plazo se reprograma', $r['state'] === P::STATE_EXIT_VERIFY && $r['exit_phase'] === 'pending');
check('EXIT_VERIFY sin plazo fija un vencimiento', ($r['vacancy_deadline_ms'] ?? 0) > NOW);

$r = resolve(['state' => P::STATE_DOOR_OPEN, 'door_state' => IotSession::DOOR_CLOSED]);
check('DOOR_OPEN con puerta cerrada se resuelve', $r['state'] === P::STATE_ENTRY_VERIFY);
$r = resolve(['state' => P::STATE_DOOR_OPEN, 'door_state' => IotSession::DOOR_CLOSED, 'presence' => IotSession::PRESENCE_PRESENT]);
check('DOOR_OPEN con puerta cerrada y presencia → OCCUPIED', $r['state'] === P::STATE_OCCUPIED);


// Puerta «abierta» demasiado tiempo: sensor sospechoso, no se vacía.
$r = resolve(['state' => P::STATE_DOOR_OPEN, 'door_state' => IotSession::DOOR_OPEN, 'last_open_ms' => NOW - 4 * 3600 * 1000]);
check('puerta abierta horas → incertidumbre protegida', $r['state'] === P::STATE_OCCUPANCY_UNCERTAIN);
check('motivo de puerta no fiable', $r['reason'] === P::REASON_DEGRADED_DOOR);


// --- F139.1: cierre corriente, M+ABSENT y puerta abierta --------------------
// El CLOSED usa su propio instante aunque exista un cierre anterior.
$r = decide([
    'state' => P::STATE_DOOR_OPEN,
    'sensor' => PresenceEvent::SENSOR_PROXIMITY,
    'value' => PresenceEvent::VALUE_CLOSED,
    'presence' => IotSession::PRESENCE_ABSENT,
    'door_state' => IotSession::DOOR_OPEN,
    'cycle_kind' => 'exit',
    'now_ms' => NOW,
    'occurred_ms' => NOW - 500,
    'last_close_ms' => NOW - 600_000,
    'exit_grace_ms' => 3000,
]);
check('CLOSED usa su propio instante', ($r['exit_close_ms'] ?? 0) === NOW - 500, (string) ($r['exit_close_ms'] ?? 'null'));
check('G se calcula desde el cierre corriente', ($r['vacancy_deadline_ms'] ?? 0) === NOW - 500 + 3000);

// M alcanzado: ocupado sin confirmar, sin vaciar.
$r = resolve(['state' => P::STATE_EXIT_VERIFY, 'vacancy_deadline_ms' => NOW - 1, 'exit_phase' => 'residual', 'exit_close_ms' => NOW - 200_000, 'presence' => IotSession::PRESENCE_PRESENT]);
check('M deja exit_phase unconfirmed', $r['exit_phase'] === 'unconfirmed');
check('M mantiene la luz', $r['light'] === P::LIGHT_CANCEL_OFF);

// ABSENT posterior en OCCUPIED/unconfirmed reanuda la calma.
$r = decide([
    'state' => P::STATE_OCCUPIED,
    'sensor' => PresenceEvent::SENSOR_PRESENCE,
    'value' => PresenceEvent::VALUE_ABSENT,
    'presence' => IotSession::PRESENCE_PRESENT,
    'door_state' => IotSession::DOOR_CLOSED,
    'cycle_kind' => 'exit',
    'now_ms' => NOW,
    'last_close_ms' => NOW - 240_000,
    'exit_phase' => 'unconfirmed',
    'exit_close_ms' => NOW - 240_000,
]);
check('M + ABSENT → EXIT_VERIFY', $r['state'] === P::STATE_EXIT_VERIFY);
check('M + ABSENT entra en calma', $r['exit_phase'] === 'quiet');
check('M + ABSENT programa el vacío', ($r['vacancy_deadline_ms'] ?? 0) > NOW);
check('M + ABSENT mantiene la luz hasta el plazo', $r['light'] === P::LIGHT_ON);

// OPEN programa revisión de puerta abierta.
$r = decide([
    'state' => P::STATE_OCCUPIED,
    'sensor' => PresenceEvent::SENSOR_PROXIMITY,
    'value' => PresenceEvent::VALUE_OPEN,
    'presence' => IotSession::PRESENCE_ABSENT,
    'door_state' => IotSession::DOOR_CLOSED,
    'now_ms' => NOW,
    'occurred_ms' => NOW,
    'door_open_suspect_ms' => 7_200_000,
]);
check('OPEN programa revisión de puerta', ($r['vacancy_deadline_ms'] ?? 0) === NOW + 7_200_000);
check('OPEN limpia el plazo de entrada', $r['entry_deadline_ms'] === null);

// Vencida la revisión, la puerta abierta pasa a incertidumbre sin evento.
$r = resolve(['state' => P::STATE_DOOR_OPEN, 'door_state' => IotSession::DOOR_OPEN, 'vacancy_deadline_ms' => NOW - 1, 'last_open_ms' => NOW - 7_300_000, 'radar_health' => 'ok']);
check('puerta abierta vencida → incertidumbre', $r['state'] === P::STATE_OCCUPANCY_UNCERTAIN);
check('puerta abierta vencida protege la luz', $r['light'] === P::LIGHT_ON);
check('motivo de puerta no fiable', $r['reason'] === P::REASON_DEGRADED_DOOR);


// Puerta abierta sin plazo: se programa la revisión una sola vez.
$r = resolve(['state' => P::STATE_DOOR_OPEN, 'door_state' => IotSession::DOOR_OPEN, 'vacancy_deadline_ms' => null, 'last_open_ms' => NOW - 60_000, 'door_open_suspect_ms' => 10_800_000]);
check('puerta abierta sin plazo fija revisión', ($r['vacancy_deadline_ms'] ?? 0) === NOW - 60_000 + 10_800_000);
check('la revisión mantiene la luz', $r['light'] === P::LIGHT_ON);

// F180: un OPEN repetido no invierte el ciclo en v2.
$d = decide([
    'state' => P::STATE_DOOR_OPEN,
    'door_state' => IotSession::DOOR_OPEN,
    'presence' => IotSession::PRESENCE_PRESENT,
    'sensor' => PresenceEvent::SENSOR_PROXIMITY,
    'value' => PresenceEvent::VALUE_OPEN,
    'cycle_kind' => P::CYCLE_ENTRY,
    'door_repeat' => true,
]);
check('F180 v2 OPEN repetido conserva el ciclo', ($d['cycle_kind'] ?? '') === P::CYCLE_ENTRY);
check('F180 v2 OPEN repetido no reinicia plazos', ($d['reason'] ?? '') === P::REASON_DOOR_REPEAT);

$d = decide([
    'state' => P::STATE_VACANT_CONFIRMED,
    'sensor' => PresenceEvent::SENSOR_PROXIMITY,
    'value' => PresenceEvent::VALUE_OPEN,
]);
check('F180 v2 apertura desde vacío → entrada', ($d['cycle_kind'] ?? '') === P::CYCLE_ENTRY);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
