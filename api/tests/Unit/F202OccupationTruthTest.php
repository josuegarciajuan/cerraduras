<?php
declare(strict_types=1);

/**
 * F202 — veracidad de la ocupación: puerta abierta, actividad vieja y
 * entrada repetida.
 *
 * Cubre:
 *   1. La actividad del ABSENT no cancela la salida (el eco de la ventana de
 *      5 s no es «alguien quedó dentro»).
 *   2. La salida se confirma en la calma aunque la última actividad sea muy
 *      anterior; solo cancela si la actividad ocurrió DENTRO de la calma.
 *   3. Puerta abierta + ausencia sostenida + radar sano ⇒ vacío (F202), con
 *      estancia activa o radar no sano ⇒ protección.
 *   4. Una república cacheada de OPEN no reinicia el reloj de puerta abierta.
 *   5. `recordOccupancyConfirmed` no crea una «entrada» por cada vuelta de
 *      INCERTIDUMBRE a OCUPADO.
 *   6. El recorte exacto (`open_at`) del planificador deja un hueco sin
 *      eventos entre episodios.
 *
 * Run: php tests/Unit/F202OccupationTruthTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\IotSession;
use App\Domain\Presence\PresenceEvent;
use App\Domain\Presence\StandardOccupancyEngine;
use App\Domain\Presence\StandardOccupancyPolicy as P;
use App\Domain\RoomOccupations\OccupationBackfillPlanner;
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

const NOW = 1_796_000_000_000;
const MIN = 60_000;

function base(array $overrides = []): array
{
    return array_merge([
        'state' => P::STATE_OCCUPIED,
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
        'last_close_ms' => null,
        'last_open_ms' => null,
        'last_activity_ms' => null,
        'vacated_ms' => null,
        'ghost_since_ms' => null,
        'access_pending' => false,
        'door_trusted' => true,
        'risk_high' => false,
    ], $overrides);
}

function resolve(array $o): array
{
    return P::resolve(base($o));
}

function session(): IotSession
{
    return new IotSession(
        1, 12, null,
        IotSession::DOOR_CLOSED,
        IotSession::PRESENCE_ABSENT,
        null, null, null, null,
        '2026-12-01 00:00:00.000'
    );
}

function ev(string $sensor, string $value, string $at, array $radar = []): array
{
    $event = [
        'room_id' => 12,
        'sensor' => $sensor,
        'value' => $value,
        'provider' => PresenceEvent::PROVIDER_ZIGBEE2MQTT,
        'occurred_at' => $at,
        'source_event_id' => $sensor . '-' . $value . '-' . $at,
        'meta' => [],
    ];
    if ($radar !== []) {
        $event['radar'] = $radar;
    }
    return $event;
}

$rt = new RoomType(1, 'STANDARD', 'Standard', 30, 15, 20, 30, 20);

echo "F202 — ocupación veraz\n";
echo str_repeat('=', 64) . "\n\n";

// --- 1. El ABSENT no genera actividad --------------------------------------
$s = session();
$s->lastActivityAt = '2026-12-01 03:26:25.000';
$s->occupancyState = P::STATE_OCCUPIED;
StandardOccupancyEngine::apply(
    $s,
    ev(
        PresenceEvent::SENSOR_PRESENCE,
        PresenceEvent::VALUE_ABSENT,
        '2026-12-01T03:30:00Z',
        ['level' => 'probable', 'health' => 'ok', 'zone' => 'inside', 'presence_fraction' => 1.0]
    ),
    null,
    $rt,
    new DateTimeImmutable('2026-12-01T03:30:00Z', new DateTimeZone('UTC'))
);
check(
    'una trama ABSENT no actualiza lastActivityAt',
    $s->lastActivityAt === '2026-12-01 03:26:25.000',
    (string) $s->lastActivityAt
);

StandardOccupancyEngine::apply(
    $s,
    ev(PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-12-01T03:31:00Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-12-01T03:31:00Z', new DateTimeZone('UTC'))
);
check(
    'un PRESENT sí actualiza lastActivityAt',
    $s->lastActivityAt === '2026-12-01 03:31:00.000',
    (string) $s->lastActivityAt
);

// --- 2. La actividad vieja no cancela la salida ----------------------------
$r = resolve([
    'state' => P::STATE_EXIT_VERIFY,
    'door_state' => IotSession::DOOR_CLOSED,
    'presence' => IotSession::PRESENCE_ABSENT,
    'last_close_ms' => NOW - 200_000,
    'last_activity_ms' => NOW - 190_000, // 10 s tras cerrar, antes de la calma
    'last_open_ms' => NOW - 300_000,
    'vacancy_deadline_ms' => NOW - 1_000,
    'exit_phase' => 'quiet',
    'night' => true,
    'quiet_long_ms' => 180_000,
]);
check('actividad anterior al inicio de la calma no cancela la salida',
    $r['state'] === P::STATE_VACANT_CONFIRMED, (string) ($r['state'] ?? ''));
check('la salida vieja conserva el motivo', ($r['reason'] ?? '') === P::REASON_EXIT_CONFIRMED);

$r = resolve([
    'state' => P::STATE_EXIT_VERIFY,
    'door_state' => IotSession::DOOR_CLOSED,
    'presence' => IotSession::PRESENCE_ABSENT,
    'last_close_ms' => NOW - 200_000,
    'last_activity_ms' => NOW - 100_000, // dentro de la calma
    'last_open_ms' => NOW - 300_000,
    'vacancy_deadline_ms' => NOW - 1_000,
    'exit_phase' => 'quiet',
    'night' => true,
    'quiet_long_ms' => 180_000,
]);
check('actividad dentro de la calma cancela la salida',
    $r['state'] === P::STATE_OCCUPIED && ($r['reason'] ?? '') === P::REASON_ACTIVITY_IN_WINDOW);

// --- 3. Puerta abierta + ausencia sostenida --------------------------------
$openDoor = [
    'state' => P::STATE_DOOR_OPEN,
    'door_state' => IotSession::DOOR_OPEN,
    'presence' => IotSession::PRESENCE_ABSENT,
    'last_open_ms' => NOW - 40 * MIN,
    'last_activity_ms' => NOW - 31 * MIN,
    'door_open_vacancy_ms' => 30 * MIN,
    'policy' => 'v2',
];

$r = resolve($openDoor);
check('F202 v2 puerta abierta + ausencia → VACANT', $r['state'] === P::STATE_VACANT_CONFIRMED,
    (string) ($r['state'] ?? ''));
check('F202 v2 motivo door_open_long_absence', ($r['reason'] ?? '') === P::REASON_DOOR_OPEN_LONG_ABSENCE);
check('F202 v2 apaga la luz', $r['light'] === P::LIGHT_OFF);

$r = resolve(array_merge($openDoor, ['policy' => 'v1']));
check('F202 v1 también vacía', $r['state'] === P::STATE_VACANT_CONFIRMED,
    (string) ($r['state'] ?? ''));

$r = resolve(array_merge($openDoor, ['active_stay' => true]));
check('F202 con estancia activa NO vacía', $r['state'] !== P::STATE_VACANT_CONFIRMED,
    (string) ($r['state'] ?? ''));

$r = resolve(array_merge($openDoor, ['access_pending' => true]));
check('F202 con acceso pendiente NO vacía', $r['state'] !== P::STATE_VACANT_CONFIRMED);

$r = resolve(array_merge($openDoor, ['radar_health' => P::HEALTH_STALE]));
check('F202 con radar no sano NO vacía', $r['state'] !== P::STATE_VACANT_CONFIRMED);

$r = resolve(array_merge($openDoor, ['presence' => IotSession::PRESENCE_PRESENT]));
check('F202 con presencia NO vacía', $r['state'] !== P::STATE_VACANT_CONFIRMED);

$r = resolve(array_merge($openDoor, ['last_activity_ms' => NOW - 10 * MIN]));
check('F202 antes del umbral sigue en DOOR_OPEN', $r['state'] === P::STATE_DOOR_OPEN,
    (string) ($r['state'] ?? ''));
check('F202 programa la revisión', ($r['vacancy_deadline_ms'] ?? 0) === (NOW - 10 * MIN) + 30 * MIN);

$r = resolve(array_merge($openDoor, ['door_open_vacancy_ms' => 0]));
check('F202 con la regla desactivada no vacía', $r['state'] !== P::STATE_VACANT_CONFIRMED);

// --- 4. La república cacheada de OPEN no reinicia el reloj -----------------
$s = session();
$s->doorState = IotSession::DOOR_OPEN;
$s->occupancyState = P::STATE_DOOR_OPEN;
$s->lastDoorValue = PresenceEvent::VALUE_OPEN;
$s->lastOpenAt = '2026-12-01 03:14:22.000';
StandardOccupancyEngine::apply(
    $s,
    ev(PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-12-01T04:14:15Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-12-01T04:14:15Z', new DateTimeZone('UTC'))
);
check('F202 OPEN repetido no mueve lastOpenAt',
    $s->lastOpenAt === '2026-12-01 03:14:22.000', (string) $s->lastOpenAt);

$s = session();
$s->lastDoorValue = PresenceEvent::VALUE_CLOSED;
StandardOccupancyEngine::apply(
    $s,
    ev(PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-12-01T05:00:00Z'),
    null,
    $rt,
    new DateTimeImmutable('2026-12-01T05:00:00Z', new DateTimeZone('UTC'))
);
check('F202 un OPEN real sí mueve lastOpenAt',
    $s->lastOpenAt === '2026-12-01 05:00:00.000', (string) $s->lastOpenAt);

// --- 5. Contrato: la presencia no crea una entrada por cada vuelta --------
$service = file_get_contents(__DIR__ . '/../../src/Domain/RoomOccupations/RoomOccupationService.php');
check('F202 recordOccupancyConfirmed solo inserta en un inicio/entrada pendiente',
    str_contains($service, '$insertEvent = false;') && str_contains($service, 'if (!$insertEvent) {'));
check('F202 el cierre por ausencia admite motivo', str_contains($service, 'door_open_long_absence'));

$panel = file_get_contents(__DIR__ . '/../../public/panel/assets/panel-v2.js');
check('F202 el panel traduce el motivo del cierre',
    str_contains($panel, 'door_open_long_absence'));

// --- 6. Recorte exacto con hueco ------------------------------------------
$occupation = ['opened_at' => '2026-12-01 00:21:03.544'];
$events = [
    ['id' => 1, 'event_type' => 'PRESENCE_CONFIRMED', 'occurred_at' => '2026-12-01 00:21:03.544', 'participant_id' => 10],
    ['id' => 2, 'event_type' => 'DOOR_OPENED', 'occurred_at' => '2026-12-01 02:14:22.839', 'participant_id' => 10],
    ['id' => 3, 'event_type' => 'PRESENCE_CONFIRMED', 'occurred_at' => '2026-12-01 06:52:58.053', 'participant_id' => 10],
    ['id' => 4, 'event_type' => 'VACANCY_CONFIRMED', 'occurred_at' => '2026-12-01 07:16:46.603', 'participant_id' => null],
];
$plan = OccupationBackfillPlanner::plan(
    $occupation,
    $events,
    ['2026-12-01 02:26:25.761', '2026-12-01 07:16:46.603'],
    '2026-12-01 06:52:30.864'
);
check('F202 recorte exacto sin errores', $plan['errors'] === [], implode('; ', $plan['errors']));
check('F202 dos episodios', count($plan['episodes'] ?? []) === 2, (string) count($plan['episodes'] ?? []));
check('F202 la noche cierra en la última presencia', ($plan['episodes'][0]['closed_at'] ?? '') === '2026-12-01 02:26:25.761');
check('F202 la mañana abre en open_at', ($plan['episodes'][1]['opened_at'] ?? '') === '2026-12-01 06:52:30.864');
check('F202 la mañana solo tiene sus eventos', count($plan['episodes'][1]['event_ids'] ?? []) === 2);

$plan = OccupationBackfillPlanner::plan(
    $occupation,
    $events,
    ['2026-12-01 02:26:25.761', '2026-12-01 07:16:46.603'],
    '2026-12-01 07:00:00.000'
);
check('F202 open_at posterior a un evento deja de ser válido', $plan['errors'] !== []);

echo "\n============================================================\n";
echo "Resultado: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
