<?php
declare(strict_types=1);

/**
 * F179 — salud del radar en eventos de puerta, ausencia por silencio y
 * recuperación de OCCUPANCY_UNCERTAIN nacida del mismo ciclo de puerta.
 *
 * Run: php tests/Unit/StandardOccupancyRadarHealthTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\IotSession;
use App\Domain\Presence\PresenceEvent;
use App\Domain\Presence\StandardOccupancyEngine;
use App\Domain\Presence\StandardOccupancyPolicy as P;
use App\Domain\Rooms\RoomType;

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

$nowMs = 1_800_000_000_000;

function baseResolve(array $overrides = []): array
{
    global $nowMs;
    return array_merge([
        'state' => P::STATE_OCCUPANCY_UNCERTAIN,
        'presence' => IotSession::PRESENCE_ABSENT,
        'door_state' => IotSession::DOOR_CLOSED,
        'radar_health' => P::HEALTH_OK,
        'now_ms' => $nowMs,
        'entry_deadline_ms' => null,
        'vacancy_deadline_ms' => null,
        'uncertain_since_ms' => null,
        'entry_confirmed' => false,
        'cycle_kind' => 'entry',
        'active_stay' => false,
        'access_context' => false,
        'recent_open' => false,
        'recent_close' => false,
        'last_close_ms' => null,
        'last_open_ms' => null,
        'last_activity_ms' => null,
        'close_grace_ms' => 3000,
        'exit_watch_ms' => 90000,
        'entry_window_ms' => 20000,
        'entry_confirmed' => false,
        'radar_silent_absent' => false,
    ], $overrides);
}

function sessionForDoor(): IotSession
{
    $s = new IotSession(
        1, 489, null,
        IotSession::DOOR_OPEN,
        IotSession::PRESENCE_ABSENT,
        '2026-11-25 14:43:37.700',
        '2026-11-25 13:00:00.000',
        '2026-11-25 13:04:02.932',
        null,
        '2026-11-25 14:43:37.700',
        '2026-11-25 14:43:37.700',
        // La última fila de presencia es de hace más de una hora (transición).
        '2026-11-25 13:04:02.932',
        IotSession::DOOR_OPEN,
        IotSession::PRESENCE_ABSENT
    );
    $s->occupancyState = P::STATE_DOOR_OPEN;
    $s->occupancyData = ['cycle_kind' => 'entry'];
    return $s;
}

function doorClosedEvent(): array
{
    return [
        'room_id' => 489,
        'sensor' => PresenceEvent::SENSOR_PROXIMITY,
        'value' => PresenceEvent::VALUE_CLOSED,
        'provider' => PresenceEvent::PROVIDER_ZIGBEE2MQTT,
        'occurred_at' => '2026-11-25T14:43:45.821Z',
        'source_event_id' => 'door-closed-f179',
        'meta' => [],
    ];
}

$rt = new RoomType(1, 'STANDARD', 'Standard', 30, 15, 20, 30, 20);
$now = new DateTimeImmutable('2026-11-25T14:43:46Z', new DateTimeZone('UTC'));

echo "F179 — salud del radar y ausencia (StandardOccupancyEngine/Policy)\n";

// 1. El cierre de puerta usa la salud VIVA del radar, no la última fila de BD.
$s = sessionForDoor();
$event = doorClosedEvent();
$event['radar'] = [
    'health' => 'ok',
    'level' => 'none',
    'last_frame_age_seconds' => 2,
    'last_presence_value' => 'ABSENT',
];
$r = StandardOccupancyEngine::apply($s, $event, null, $rt, $now);
check('cierre de puerta con radar vivo → health ok', ($r['radar_health'] ?? '') === 'ok', (string) ($r['radar_health'] ?? 'null'));
check('cierre de puerta con radar ABSENT → ENTRY_VERIFY', $s->occupancyState === P::STATE_ENTRY_VERIFY);
check('cierre no marca ausencia por silencio', ($s->occupancyData['radar_silence_absence'] ?? null) === false);

// 2. Radar en silencio prolongado con última lectura ABSENT → evidencia de ausencia.
$s = sessionForDoor();
$event = doorClosedEvent();
$event['radar'] = [
    'health' => 'stale',
    'level' => 'unknown',
    'last_frame_age_seconds' => 420,
    'last_presence_value' => 'ABSENT',
];
$r = StandardOccupancyEngine::apply($s, $event, null, $rt, $now);
check('silencio con última ABSENT → silence flag', ($s->occupancyData['radar_silence_absence'] ?? null) === true);
check('silencio conserva health stale', ($r['radar_health'] ?? '') === 'stale');

// 3. Silencio con última lectura PRESENT → NO se considera ausencia.
$s = sessionForDoor();
$event = doorClosedEvent();
$event['radar'] = [
    'health' => 'stale',
    'level' => 'unknown',
    'last_frame_age_seconds' => 420,
    'last_presence_value' => 'PRESENT',
];
StandardOccupancyEngine::apply($s, $event, null, $rt, $now);
check('silencio con última PRESENT → sin flag', ($s->occupancyData['radar_silence_absence'] ?? null) === false);

// 4. Entrada no confirmada: incertidumbre nacida del mismo cierre se resuelve.
$closeMs = $nowMs - 60000;
$d = P::resolve(baseResolve([
    'uncertain_since_ms' => $closeMs + 1500,
    'last_open_ms' => $closeMs - 8000,
    'last_close_ms' => $closeMs,
    'last_activity_ms' => $closeMs - 3600000,
]));
check('UNCERTAIN sin entrada + ciclo propio → VACANT', $d['state'] === P::STATE_VACANT_CONFIRMED, (string) $d['state']);
check('motivo entry_cycle_cleared', ($d['reason'] ?? '') === P::REASON_ENTRY_CYCLE_CLEARED, (string) ($d['reason'] ?? 'null'));
check('resolución apaga la luz', ($d['light'] ?? '') === P::LIGHT_OFF);
check('resolución confirma salida', ($d['confirmed_exit'] ?? false) === true);

// 5. Con radar stale y sin evidencia de silencio se protege.
$d = P::resolve(baseResolve([
    'radar_health' => P::HEALTH_STALE,
    'uncertain_since_ms' => $closeMs + 1500,
    'last_open_ms' => $closeMs - 8000,
    'last_close_ms' => $closeMs,
    'last_activity_ms' => $closeMs - 3600000,
]));
check('UNCERTAIN con radar stale → sigue incierta', $d['state'] === P::STATE_OCCUPANCY_UNCERTAIN, (string) $d['state']);

// 6. Silencio prolongado con última lectura ABSENT sí resuelve.
$d = P::resolve(baseResolve([
    'radar_health' => P::HEALTH_STALE,
    'radar_silent_absent' => true,
    'uncertain_since_ms' => $closeMs + 1500,
    'last_open_ms' => $closeMs - 8000,
    'last_close_ms' => $closeMs,
    'last_activity_ms' => $closeMs - 3600000,
]));
check('UNCERTAIN con silencio ABSENT → VACANT', $d['state'] === P::STATE_VACANT_CONFIRMED, (string) $d['state']);

// 7. Si la incertidumbre NO nació de ese cierre (mucho después) no se usa.
$d = P::resolve(baseResolve([
    'uncertain_since_ms' => $closeMs + 600000,
    'last_open_ms' => $closeMs - 8000,
    'last_close_ms' => $closeMs,
    'last_activity_ms' => $closeMs - 3600000,
]));
check('UNCERTAIN ajena al cierre → sigue incierta', $d['state'] === P::STATE_OCCUPANCY_UNCERTAIN, (string) $d['state']);

// 8. ENTRY_VERIFY vencida con silencio ABSENT → VACANT (no UNCERTAIN).
$d = P::resolve(baseResolve([
    'state' => P::STATE_ENTRY_VERIFY,
    'radar_health' => P::HEALTH_STALE,
    'radar_silent_absent' => true,
    'entry_deadline_ms' => $nowMs - 1000,
    'recent_open' => true,
    'last_open_ms' => $closeMs - 8000,
    'last_close_ms' => $closeMs,
]));
check('ENTRY_VERIFY con silencio ABSENT → VACANT', $d['state'] === P::STATE_VACANT_CONFIRMED, (string) $d['state']);
check('ENTRY_VERIFY motivo de silencio', ($d['reason'] ?? '') === P::REASON_RADAR_SILENCE_ABSENT, (string) ($d['reason'] ?? 'null'));

// 9. ENTRY_VERIFY vencida sin datos fiables → sigue protegiendo.
$d = P::resolve(baseResolve([
    'state' => P::STATE_ENTRY_VERIFY,
    'radar_health' => P::HEALTH_STALE,
    'radar_silent_absent' => false,
    'entry_deadline_ms' => $nowMs - 1000,
    'recent_open' => true,
    'last_open_ms' => $closeMs - 8000,
    'last_close_ms' => $closeMs,
]));
check('ENTRY_VERIFY sin evidencia → UNCERTAIN', $d['state'] === P::STATE_OCCUPANCY_UNCERTAIN, (string) $d['state']);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
