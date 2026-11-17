<?php
declare(strict_types=1);

/**
 * F139.1 — la política no puede emitir warnings ni notices.
 *
 * Un `Undefined variable $night` degradaba la calma de salida y la regresión
 * no lo detectaba. Aquí cualquier diagnóstico PHP se convierte en excepción.
 *
 * Run: php tests/Unit/PolicyNoWarningsTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\IotSession;
use App\Domain\Presence\PresenceEvent;
use App\Domain\Presence\StandardOccupancyPolicy as P;

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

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

$now = 1_000_000_000;
$states = [
    P::STATE_VACANT_CONFIRMED,
    P::STATE_ACCESS_PENDING,
    P::STATE_DOOR_OPEN,
    P::STATE_ENTRY_VERIFY,
    P::STATE_OCCUPIED,
    P::STATE_EXIT_VERIFY,
    P::STATE_OCCUPANCY_UNCERTAIN,
];
$presences = [IotSession::PRESENCE_PRESENT, IotSession::PRESENCE_ABSENT, IotSession::PRESENCE_UNKNOWN];
$doors = [IotSession::DOOR_OPEN, IotSession::DOOR_CLOSED, IotSession::DOOR_UNKNOWN];
$healths = [P::HEALTH_OK, P::HEALTH_STALE, P::HEALTH_GAP, P::HEALTH_UNAVAILABLE];
$phases = ['', 'pending', 'residual', 'quiet', 'unconfirmed'];

$errors = 0;
$calls = 0;
foreach (['v1', 'v2'] as $policy) {
    foreach ($states as $state) {
        foreach ($presences as $presence) {
            foreach ($doors as $door) {
                $base = [
                    'state' => $state,
                    'presence' => $presence,
                    'door_state' => $door,
                    'radar_health' => $healths[$calls % count($healths)],
                    'policy' => $policy,
                    'now_ms' => $now,
                    'entry_window_ms' => 30_000,
                    'exit_watch_ms' => 90_000,
                    'close_grace_ms' => 3000,
                    'revert_window_ms' => 300_000,
                    'ghost_sustain_ms' => 20_000,
                    'uncertain_resolve_ms' => 600_000,
                    'exit_cycle_max_ms' => 30_000,
                    'last_close_ms' => $now - 60_000,
                    'last_open_ms' => $now - 120_000,
                    'last_activity_ms' => $now - 30_000,
                    'vacancy_deadline_ms' => $now - 1,
                    'entry_deadline_ms' => $now - 1,
                    'door_open_suspect_ms' => 10_800_000,
                    'occurred_ms' => $now,
                ];
                foreach ($phases as $phase) {
                    $calls++;
                    $in = $base + ['exit_phase' => $phase, 'exit_close_ms' => $now - 200_000];
                    try {
                        P::resolve($in);
                        P::decide(array_merge($in, ['sensor' => '', 'value' => '']));
                        P::decide(array_merge($in, [
                            'sensor' => PresenceEvent::SENSOR_PRESENCE,
                            'value' => PresenceEvent::VALUE_PRESENT,
                        ]));
                        P::decide(array_merge($in, [
                            'sensor' => PresenceEvent::SENSOR_PRESENCE,
                            'value' => PresenceEvent::VALUE_ABSENT,
                        ]));
                        P::decide(array_merge($in, [
                            'sensor' => PresenceEvent::SENSOR_PROXIMITY,
                            'value' => PresenceEvent::VALUE_OPEN,
                        ]));
                        P::decide(array_merge($in, [
                            'sensor' => PresenceEvent::SENSOR_PROXIMITY,
                            'value' => PresenceEvent::VALUE_CLOSED,
                        ]));
                    } catch (Throwable $e) {
                        $errors++;
                        if ($errors <= 5) {
                            echo "  FAIL  {$policy}/{$state}/{$presence}/{$door}/{$phase}: "
                                . get_class($e) . ' — ' . $e->getMessage() . "\n";
                        }
                    }
                }
            }
        }
    }
}

check("combinaciones sin warnings ({$calls} × 6 llamadas)", $errors === 0, "{$errors} errores");

restore_error_handler();
echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
