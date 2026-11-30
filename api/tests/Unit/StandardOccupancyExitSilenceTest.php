<?php
declare(strict_types=1);

/**
 * F190 — la verificación de salida espera a que madure la ausencia por silencio.
 *
 * Escenario real (PROTO2, 2026-11-28): puerta cerrada, radar con última lectura
 * ABSENT que enmudece; la verificación se cancelaba a los ~4 min por `stale`
 * antes de que la ausencia por silencio (300 s) fuese evaluable y la ocupación
 * quedaba abierta para siempre.
 *
 * Run: php tests/Unit/StandardOccupancyExitSilenceTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\IotSession;
use App\Domain\Presence\StandardOccupancyPolicy as P;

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

function exitResolve(array $overrides = []): array
{
    return array_merge([
        'state' => P::STATE_EXIT_VERIFY,
        'presence' => IotSession::PRESENCE_ABSENT,
        'door_state' => IotSession::DOOR_CLOSED,
        'radar_health' => P::HEALTH_STALE,
        'radar_silent_absent' => false,
        'radar_silence_absence_ms' => 300_000,
        'now_ms' => 1_000_000,
        'entry_deadline_ms' => null,
        'vacancy_deadline_ms' => 1_000_000,
        'uncertain_since_ms' => null,
        'entry_confirmed' => true,
        'entry_evidence' => true,
        'cycle_kind' => 'exit',
        'active_stay' => false,
        'access_context' => false,
        'recent_open' => false,
        'recent_close' => false,
        'last_close_ms' => 800_000,      // hace 200 s
        'last_open_ms' => 790_000,
        'last_activity_ms' => null,
        'close_grace_ms' => 3000,
        'exit_watch_ms' => 180_000,
        'exit_grace_ms' => 3000,
        'exit_unconfirmed_ms' => 180_000,
        'entry_window_ms' => 20000,
        'quiet_short_ms' => 30000,
        'quiet_long_ms' => 180000,
        'quiet_degraded_ms' => 1200000,
        'exit_phase' => 'quiet',
        'exit_close_ms' => 800_000,
        'door_trusted' => true,
        'night' => true,
        'policy' => 'v1',
    ], $overrides);
}

echo "StandardOccupancyPolicy F190 — salida y silencio del radar\n";

// 1. Radar stale a mitad de la ventana: se espera, no se rinde.
$d = P::resolve(exitResolve());
check('v1: radar stale antes de 300 s mantiene EXIT_VERIFY', $d['state'] === P::STATE_EXIT_VERIFY, (string) $d['state']);
check('v1: motivo de espera', ($d['reason'] ?? '') === P::REASON_EXIT_SILENCE_WAIT, (string) ($d['reason'] ?? ''));
check(
    'v1: plazo = cierre + ventana de silencio',
    (int) ($d['vacancy_deadline_ms'] ?? 0) === 1_100_000,
    (string) ($d['vacancy_deadline_ms'] ?? 'null')
);
check('v1: luz encendida mientras se espera', ($d['light'] ?? '') === P::LIGHT_ON, (string) ($d['light'] ?? ''));

// 2. Silencio maduro con última lectura ABSENT: vacío.
$d = P::resolve(exitResolve([
    'now_ms' => 1_150_000,
    'vacancy_deadline_ms' => 1_100_000,
    'radar_silent_absent' => true,
]));
check('v1: ausencia por silencio madura confirma vacío', $d['state'] === P::STATE_VACANT_CONFIRMED, (string) $d['state']);
check('v1: salida confirmada', ($d['confirmed_exit'] ?? false) === true);
check('v1: luz OFF', ($d['light'] ?? '') === P::LIGHT_OFF, (string) ($d['light'] ?? ''));

// 3. Silencio sin última lectura ABSENT (radar mudo con presencia previa): protección.
$d = P::resolve(exitResolve([
    'now_ms' => 1_150_000,
    'vacancy_deadline_ms' => 1_100_000,
    'radar_silent_absent' => false,
]));
check('v1: silencio sin ABSENT acaba en incertidumbre', $d['state'] === P::STATE_OCCUPANCY_UNCERTAIN, (string) $d['state']);
check('v1: luz protegida', ($d['light'] ?? '') === P::LIGHT_ON, (string) ($d['light'] ?? ''));

// 4. Actividad después del cierre: no se vacía.
$d = P::resolve(exitResolve([
    'last_activity_ms' => 900_000,
]));
check('v1: actividad posterior al cierre protege', $d['state'] === P::STATE_OCCUPANCY_UNCERTAIN, (string) $d['state']);

// 5. Puerta abierta: no se vacía.
$d = P::resolve(exitResolve([
    'door_state' => IotSession::DOOR_OPEN,
]));
check('v1: puerta abierta protege', $d['state'] === P::STATE_OCCUPANCY_UNCERTAIN, (string) $d['state']);

// 6. v2 aplica la misma espera.
$d = P::resolve(exitResolve([
    'policy' => 'v2',
    'exit_phase' => 'quiet',
]));
check('v2: radar stale antes de 300 s mantiene EXIT_VERIFY', $d['state'] === P::STATE_EXIT_VERIFY, (string) $d['state']);
check('v2: motivo de espera', ($d['reason'] ?? '') === P::REASON_EXIT_SILENCE_WAIT, (string) ($d['reason'] ?? ''));

$d = P::resolve(exitResolve([
    'policy' => 'v2',
    'now_ms' => 1_150_000,
    'vacancy_deadline_ms' => 1_100_000,
    'radar_silent_absent' => true,
]));
check('v2: ausencia por silencio madura confirma vacío', $d['state'] === P::STATE_VACANT_CONFIRMED, (string) $d['state']);

// 7. La ventana de silencio desactivada conserva el comportamiento antiguo.
$d = P::resolve(exitResolve([
    'radar_silence_absence_ms' => 0,
]));
check(
    'ventana de silencio 0 mantiene comportamiento previo (incertidumbre)',
    $d['state'] === P::STATE_OCCUPANCY_UNCERTAIN,
    (string) $d['state']
);

echo "\nResultado: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
