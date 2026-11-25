<?php
declare(strict_types=1);

/**
 * F138 — integración pura del motor de ocupación (sin BD).
 *
 * Run: php tests/Unit/StandardOccupancyEngineTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\IotSession;
use App\Domain\Presence\PresenceEvent;
use App\Domain\Presence\StandardOccupancyEngine;
use App\Domain\Presence\StandardOccupancyPolicy;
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

function session(): IotSession
{
    return new IotSession(
        1, 12, null,
        IotSession::DOOR_CLOSED,
        IotSession::PRESENCE_ABSENT,
        null, null, null, null,
        '2026-11-13 16:00:00.000'
    );
}

function event(string $sensor, string $value, string $at): array
{
    return [
        'room_id' => 12,
        'sensor' => $sensor,
        'value' => $value,
        'provider' => PresenceEvent::PROVIDER_ZIGBEE2MQTT,
        'occurred_at' => $at,
        'source_event_id' => $sensor . '-' . $value . '-' . $at,
        'meta' => [],
    ];
}

$rt = new RoomType(1, 'STANDARD', 'Standard', 30, 15, 20, 30, 20);

echo "StandardOccupancyEngine (F138)\n";

$s = session();
$now = new DateTimeImmutable('2026-11-13T16:00:01Z', new DateTimeZone('UTC'));

$r = StandardOccupancyEngine::apply(
    $s,
    event(PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-11-13T16:00:01Z'),
    null,
    $rt,
    $now
);
check('OPEN → DOOR_OPEN', $s->occupancyState === StandardOccupancyPolicy::STATE_DOOR_OPEN);
check('OPEN → luz ON', $s->lightDesired === 'ON');
check('OPEN → puerta OPEN', $s->doorState === IotSession::DOOR_OPEN);

$r = StandardOccupancyEngine::apply(
    $s,
    event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-11-13T16:00:02Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:00:02Z', new DateTimeZone('UTC'))
);
check('PRESENT con puerta abierta → sigue DOOR_OPEN', $s->occupancyState === StandardOccupancyPolicy::STATE_DOOR_OPEN);
check('PRESENT con puerta abierta → presencia PRESENT', $s->presenceState === IotSession::PRESENCE_PRESENT);

$r = StandardOccupancyEngine::apply(
    $s,
    event(PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_CLOSED, '2026-11-13T16:00:03Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:00:03Z', new DateTimeZone('UTC'))
);
check('CLOSE con presencia → OCCUPIED', $s->occupancyState === StandardOccupancyPolicy::STATE_OCCUPIED);
check('CLOSE con presencia → outcome applied', ($s->presenceOutcome['outcome'] ?? '') === 'applied');

$r = StandardOccupancyEngine::apply(
    $s,
    event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-11-13T16:00:10Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:00:10Z', new DateTimeZone('UTC'))
);
check('ABSENT sin ciclo de salida → UNCERTAIN', $s->occupancyState === StandardOccupancyPolicy::STATE_OCCUPANCY_UNCERTAIN);
check('ABSENT sin ciclo → luz protegida ON', $s->lightDesired === 'ON');
check('ABSENT sin ciclo → no hay OFF programado', $s->lightOffAt === null);

// F138: heartbeat de una sala vacía con radar sano apaga la luz.
$s2 = session();
$s2->occupancyState = StandardOccupancyPolicy::STATE_VACANT_CONFIRMED;
$s2->presenceState = IotSession::PRESENCE_ABSENT;
$s2->lightDesired = 'ON';
$heartbeat = event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-11-13T16:01:00Z');
$heartbeat['meta'] = ['presence_report' => ['value' => 'ABSENT', 'marker' => 'p1|test|1|ABSENT|push']];
StandardOccupancyEngine::apply(
    $s2,
    $heartbeat,
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:01:00Z', new DateTimeZone('UTC'))
);
check('heartbeat en vacío → luz OFF deseada', $s2->lightDesired === 'OFF');
check('heartbeat en vacío → OFF programado', $s2->lightOffAt !== null);

// F138: un evento histórico no reescribe estado ni frescura.
$s3 = session();
$s3->occupancyState = StandardOccupancyPolicy::STATE_OCCUPIED;
$s3->presenceState = IotSession::PRESENCE_PRESENT;
$s3->lastPresenceEventAt = '2026-11-13 16:10:00.000';
$staleEvent = event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-11-13T16:00:00Z');
$staleEvent['meta'] = ['presence_report' => ['value' => 'ABSENT', 'marker' => 'p1|test|old|ABSENT|push']];
$r = StandardOccupancyEngine::apply(
    $s3,
    $staleEvent,
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:10:01Z', new DateTimeZone('UTC'))
);
check('evento anterior → stale', ($r['reason'] ?? '') === 'stale');
check('evento anterior no cambia ocupación', $s3->occupancyState === StandardOccupancyPolicy::STATE_OCCUPIED);
check('evento anterior no cambia presencia', $s3->presenceState === IotSession::PRESENCE_PRESENT);

$s4 = session();
$tooOld = event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-11-13T14:00:00Z');
$tooOld['meta'] = ['presence_report' => ['value' => 'ABSENT', 'marker' => 'p1|test|old2|ABSENT|push']];
$r = StandardOccupancyEngine::apply(
    $s4,
    $tooOld,
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:10:00Z', new DateTimeZone('UTC'))
);
check('evento demasiado antiguo → too_old', ($r['reason'] ?? '') === 'too_old');
check('evento demasiado antiguo no cambia estado', $s4->occupancyState === null);

// ─── F142.2: barrera de alcance en el motor STANDARD ─────────────────────
$gateOut = [
    'status' => 'out_of_range',
    'reason' => 'distance_above_maximum_range',
    'allow_present' => false,
    'convert_to_absent' => true,
    'discard_reason' => 'range_exceeded',
    'distance_m' => 3.21,
    'maximum_range_m' => 1.5,
    'distance_marker' => 'v1|dev|7|3.210|push',
];

$s5 = session();
$s5->presenceState = IotSession::PRESENCE_PRESENT;
$s5->lastPresenceEventAt = '2026-11-13 16:14:59.000';
$outEvent = event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-11-13T16:15:00Z');
$outEvent['meta'] = [
    'presence_report' => ['value' => 'PRESENT', 'marker' => 'p1|dev|9|PRESENT|push'],
    'range_gate' => $gateOut,
];
$r = StandardOccupancyEngine::apply(
    $s5,
    $outEvent,
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:15:01Z', new DateTimeZone('UTC'))
);
check('F142.2 PRESENT fuera de alcance → presencia ausente', $s5->presenceState === IotSession::PRESENCE_ABSENT);
check('F142.2 no se confirma ocupación', $s5->occupancyState === StandardOccupancyPolicy::STATE_OCCUPANCY_UNCERTAIN);
check('F142.2 el resultado publica la barrera', ($s5->presenceOutcome['range_status'] ?? null) === 'out_of_range');
check('F142.2 conserva el eco bruto', ($s5->presenceOutcome['range_gate']['distance_m'] ?? null) === 3.21);
check('F142.2 marca la conversión', ($s5->presenceOutcome['converted_from'] ?? null) === PresenceEvent::VALUE_PRESENT);

// Sala vacía: un eco exterior no la ocupa ni enciende la luz.
$s7 = session();
$s7->lastPresenceEventAt = '2026-11-13 16:18:59.000';
$emptyEvent = event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-11-13T16:19:00Z');
$emptyEvent['meta'] = [
    'presence_report' => ['value' => 'PRESENT', 'marker' => 'p1|dev|11|PRESENT|push'],
    'range_gate' => $gateOut,
];
$r = StandardOccupancyEngine::apply(
    $s7,
    $emptyEvent,
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:19:01Z', new DateTimeZone('UTC'))
);
check('F142.2 sala vacía sigue vacía con eco exterior', $s7->occupancyState === StandardOccupancyPolicy::STATE_VACANT_CONFIRMED);
check('F142.2 sala vacía no se ocupa', $s7->presenceState === IotSession::PRESENCE_ABSENT);
check('F142.2 sala vacía no enciende la luz', ($r['light'] ?? null) !== StandardOccupancyEngine::LIGHT_ON);

$s6 = session();
$s6->presenceState = IotSession::PRESENCE_PRESENT;
$s6->lastPresenceEventAt = '2026-11-13 16:16:59.000';
$inEvent = event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-11-13T16:17:00Z');
$inEvent['meta'] = [
    'presence_report' => ['value' => 'PRESENT', 'marker' => 'p1|dev|10|PRESENT|push'],
    'range_gate' => array_merge($gateOut, [
        'status' => 'in_range',
        'reason' => 'within_configured_range',
        'allow_present' => true,
        'convert_to_absent' => false,
        'discard_reason' => null,
        'distance_m' => 1.10,
    ]),
];
$r = StandardOccupancyEngine::apply(
    $s6,
    $inEvent,
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:17:01Z', new DateTimeZone('UTC'))
);
check('F142.2 PRESENT dentro de alcance se mantiene', $s6->presenceState === IotSession::PRESENCE_PRESENT);
check('F142.2 dentro de alcance sin conversión', ($s6->presenceOutcome['converted_from'] ?? null) === null);

// F142.2: el diagnóstico de alcance sobrevive a un evento sin barrera.
$heartbeat = event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-11-13T16:19:30Z');
$heartbeat['meta'] = ['presence_report' => ['value' => 'ABSENT', 'marker' => 'p1|dev|12|ABSENT|push']];
StandardOccupancyEngine::apply(
    $s7,
    $heartbeat,
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:19:31Z', new DateTimeZone('UTC'))
);
check('F142.2 conserva range_status sin barrera nueva', ($s7->presenceOutcome['range_status'] ?? null) === 'out_of_range');
check('F142.2 conserva el eco bruto sin barrera nueva', ($s7->presenceOutcome['range_gate']['distance_m'] ?? null) === 3.21);
check('F142.2 conserva la sesión vacía', $s7->occupancyState === StandardOccupancyPolicy::STATE_VACANT_CONFIRMED);

// F143: el ciclo de salida no caduca antes de la ventana de salida.
$s8 = session();
$s8->occupancyState = StandardOccupancyPolicy::STATE_OCCUPIED;
$s8->presenceState = IotSession::PRESENCE_PRESENT;
$s8->lastOpenAt = '2026-11-13 16:00:00.000';
$s8->lastCloseAt = '2026-11-13 16:01:00.000';
$s8->lastPresenceEventAt = '2026-11-13 16:02:00.000';
$s8->occupancyData = ['cycle_kind' => StandardOccupancyPolicy::CYCLE_EXIT];
$r = StandardOccupancyEngine::apply(
    $s8,
    event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-11-13T16:02:10Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:02:10Z', new DateTimeZone('UTC'))
);
check('F143 ausencia 70 s tras el cierre → EXIT_VERIFY', $s8->occupancyState === StandardOccupancyPolicy::STATE_EXIT_VERIFY);
check('F143 EXIT_VERIFY programa vacío', $s8->vacancyDeadlineAt !== null);
check('F143 EXIT_VERIFY usa motivo de salida', ($r['reason'] ?? '') === StandardOccupancyPolicy::REASON_EXIT_CONFIRMED);

$s9 = session();
$s9->occupancyState = StandardOccupancyPolicy::STATE_OCCUPIED;
$s9->presenceState = IotSession::PRESENCE_PRESENT;
$s9->lastOpenAt = '2026-11-13 16:00:00.000';
$s9->lastCloseAt = '2026-11-13 16:01:00.000';
$s9->lastPresenceEventAt = '2026-11-13 16:04:10.000';
$s9->occupancyData = ['cycle_kind' => StandardOccupancyPolicy::CYCLE_EXIT];
$r = StandardOccupancyEngine::apply(
    $s9,
    event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-11-13T16:04:20Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-11-13T16:04:20Z', new DateTimeZone('UTC'))
);
check('F143 ausencia 200 s tras el cierre → UNCERTAIN', $s9->occupancyState === StandardOccupancyPolicy::STATE_OCCUPANCY_UNCERTAIN);

// ─── Incidente HOTEL4 (2026-11-23): el heartbeat horario del contacto no es
// una apertura y no debe reenviar `ON` a la luz.
$s10 = session();
$rRealOpen = StandardOccupancyEngine::apply(
    $s10,
    event(PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-11-23T10:00:00Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-11-23T10:00:00Z', new DateTimeZone('UTC'))
);
check('HOTEL4 transición CLOSED→OPEN → door_repeat false', ($rRealOpen['door_repeat'] ?? true) === false);
check('HOTEL4 transición CLOSED→OPEN → luz ON', $s10->lightDesired === 'ON');

$rRepeatOpen = StandardOccupancyEngine::apply(
    $s10,
    event(PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-11-23T10:45:26Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-11-23T10:45:26Z', new DateTimeZone('UTC'))
);
check('HOTEL4 OPEN repetido (heartbeat) → door_repeat true', ($rRepeatOpen['door_repeat'] ?? false) === true);

$rClose = StandardOccupancyEngine::apply(
    $s10,
    event(PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_CLOSED, '2026-11-23T10:46:00Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-11-23T10:46:00Z', new DateTimeZone('UTC'))
);
check('HOTEL4 OPEN→CLOSED → door_repeat false', ($rClose['door_repeat'] ?? true) === false);

// ---------------------------------------------------------------------------
// F180 — prueba real de HOTEL1 (2026-11-25): abrir (con rebote del contacto),
// presencia, cerrar y quedarse dentro. La sala NO puede vaciarse sin que la
// puerta vuelva a abrirse.
// ---------------------------------------------------------------------------
$sF = session();
$seq = [
    ['PROXIMITY', 'OPEN', '2026-11-25T16:44:08.885Z'],
    ['PROXIMITY', 'OPEN', '2026-11-25T16:44:09.043Z'],
    ['PRESENCE', 'PRESENT', '2026-11-25T16:44:26.521Z'],
    ['PROXIMITY', 'CLOSED', '2026-11-25T16:44:41.432Z'],
    ['PRESENCE', 'PRESENT', '2026-11-25T16:44:46.532Z'],
];
$cycleAtClose = null;
foreach ($seq as [$sensorName, $val, $at]) {
    $evt = event(
        $sensorName === 'PROXIMITY' ? PresenceEvent::SENSOR_PROXIMITY : PresenceEvent::SENSOR_PRESENCE,
        $val,
        $at
    );
    if ($sensorName === 'PRESENCE') {
        $evt['meta'] = ['presence_report' => ['value' => $val, 'marker' => 'p1|f180|' . $at]];
    }
    StandardOccupancyEngine::apply(
        $sF,
        $evt,
        null,
        $rt,
        new DateTimeImmutable($at, new DateTimeZone('UTC'))
    );
    if ($val === 'CLOSED') {
        $cycleAtClose = $sF->occupancyData['cycle_kind'] ?? null;
    }
}
check('F180 rebote de puerta: cierre con presencia → OCCUPIED', $sF->occupancyState === StandardOccupancyPolicy::STATE_OCCUPIED);
check('F180 rebote de puerta: el ciclo no es de salida', $cycleAtClose !== StandardOccupancyPolicy::CYCLE_EXIT);
check('F180 rebote de puerta: entrada acreditada', ($sF->occupancyData['entry_evidence_ms'] ?? null) !== null);

$evtAbsent = event(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-11-25T16:45:02.469Z');
$evtAbsent['meta'] = ['presence_report' => ['value' => 'ABSENT', 'marker' => 'p1|f180|absent']];
StandardOccupancyEngine::apply(
    $sF,
    $evtAbsent,
    null,
    $rt,
    new DateTimeImmutable('2026-11-25T16:45:02.469Z', new DateTimeZone('UTC'))
);
check('F180 ausencia sin abrir la puerta → UNCERTAIN', $sF->occupancyState === StandardOccupancyPolicy::STATE_OCCUPANCY_UNCERTAIN);
check('F180 ausencia sin abrir la puerta → luz protegida', $sF->lightDesired === 'ON');
check('F180 ausencia sin abrir la puerta → sin OFF programado', $sF->lightOffAt === null);

// Un minuto después sigue sin vaciarse: no hubo ciclo de salida.
$resolved = StandardOccupancyPolicy::resolve([
    'state' => $sF->occupancyState,
    'presence' => $sF->presenceState,
    'door_state' => $sF->doorState,
    'cycle_kind' => (string) ($sF->occupancyData['cycle_kind'] ?? ''),
    'now_ms' => (int) (new DateTimeImmutable('2026-11-25T16:46:02Z', new DateTimeZone('UTC')))->format('Uv'),
    'entry_deadline_ms' => null,
    'vacancy_deadline_ms' => null,
    'uncertain_since_ms' => null,
    'entry_confirmed' => true,
    'radar_health' => StandardOccupancyPolicy::HEALTH_OK,
    'last_open_ms' => (int) (new DateTimeImmutable('2026-11-25T16:44:09Z', new DateTimeZone('UTC')))->format('Uv'),
    'last_close_ms' => (int) (new DateTimeImmutable('2026-11-25T16:44:41Z', new DateTimeZone('UTC')))->format('Uv'),
    'last_activity_ms' => (int) (new DateTimeImmutable('2026-11-25T16:45:02Z', new DateTimeZone('UTC')))->format('Uv'),
]);
check('F180 un minuto después sigue sin vaciar', $resolved['state'] === StandardOccupancyPolicy::STATE_OCCUPANCY_UNCERTAIN);

// Salida real: la puerta se abre (entrada acreditada) y se cierra sin presencia.
StandardOccupancyEngine::apply(
    $sF,
    event(PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-11-25T16:50:00Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-11-25T16:50:00Z', new DateTimeZone('UTC'))
);
check('F180 con entrada acreditada, abrir → ciclo de salida', ($sF->occupancyData['cycle_kind'] ?? '') === StandardOccupancyPolicy::CYCLE_EXIT);

echo "\nTotal: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
