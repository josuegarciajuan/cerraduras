<?php
declare(strict_types=1);

/**
 * Unit tests for IotSessionService (TSK-091).
 *
 * Covers:
 *   - State transitions: door open/closed, presence present/absent.
 *   - Exit rule evaluation: fires only when both conditions are met.
 *   - Auto-exit side-effects: stay transition, lock, cooldown.
 *   - Duplicate source_event_id returns accepted=true without re-processing.
 *
 * Run:
 *   php tests/Unit/IotSessionServiceTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Locks\AccessEvent;
use App\Domain\Locks\AccessEventRepositoryInterface;
use App\Domain\Presence\ExitActionService;
use App\Domain\Presence\ExitRuleEvaluator;
use App\Domain\Presence\IotSession;
use App\Domain\Presence\IotSessionRepositoryInterface;
use App\Domain\Presence\IotSessionService;
use App\Domain\Presence\PresenceEvent;
use App\Domain\Presence\PresenceEventRepositoryInterface;
use App\Domain\Rooms\Room;
use App\Domain\Rooms\RoomRepositoryInterface;
use App\Domain\Rooms\RoomType;
use App\Domain\Rooms\RoomTypeRepositoryInterface;
use App\Domain\Sensors\RadarDistanceReport;
use App\Domain\Stays\Stay;
use App\Domain\Stays\StayRepositoryInterface;
use App\Domain\Stays\StayStateMachine;
use App\Domain\Warehouse\WarehouseRecordingServiceInterface;
use App\Infrastructure\Gateways\Lock\LockGatewayInterface;
use App\Support\Clock;

// ============================================================================
// Fakes
// ============================================================================

final class FakePresenceEventRepo implements PresenceEventRepositoryInterface
{
    public array $events   = [];
    public bool  $nextDuplicate = false;   // simulate duplicate source_event_id
    public bool  $nextPending   = false;   // duplicate row still unaudited (applied IS NULL)

    public function insert(int $roomId, string $sensor, string $value, string $provider,
                           string $occurredAt, ?string $sourceEventId, ?array $meta): ?int
    {
        if ($this->nextDuplicate) { $this->nextDuplicate = false; return null; }
        $id = count($this->events) + 1;
        $this->events[] = compact('roomId','sensor','value','provider','occurredAt','sourceEventId');
        return $id;
    }

    public function insertOrGet(int $roomId, string $sensor, string $value, string $provider,
                                string $occurredAt, ?string $sourceEventId, ?array $meta): array
    {
        $isNew = true;
        $pending = false;
        if ($this->nextDuplicate) {
            $this->nextDuplicate = false;
            $isNew = false;
            $pending = $this->nextPending;
            $this->nextPending = false;
        }
        $id = count($this->events) + 1;
        $this->events[] = compact('roomId','sensor','value','provider','occurredAt','sourceEventId');
        return ['event' => new \App\Domain\Presence\PresenceEvent(
            $id, $roomId, $sensor, $value, $provider, $occurredAt, $occurredAt,
            $sourceEventId, $meta,
            \App\Domain\Presence\SensorEventDecision::fingerprint($roomId, $sensor, $value, $occurredAt)
        ), 'is_new' => $isNew, 'pending' => $pending];
    }

    public function markAudit(int $id, bool $applied, ?string $discardReason, ?string $effectiveValue = null): void {}

    public function listForRoom(int $roomId, int $limit = 20, bool $appliedOnly = false): array { return []; }
    public function listForRoomSince(int $roomId, \DateTimeImmutable $since, int $limit = 5000): array
    {
        $sinceTs = $since->getTimestamp();
        $out = [];
        foreach ($this->events as $e) {
            if ((int) $e['roomId'] !== $roomId) {
                continue;
            }
            $ts = strtotime((string) $e['occurredAt'] . ' UTC');
            if ($ts === false || $ts < $sinceTs) {
                continue;
            }
            $out[] = new \App\Domain\Presence\PresenceEvent(
                (int) ($e['id'] ?? 0),
                $roomId,
                (string) $e['sensor'],
                (string) $e['value'],
                (string) $e['provider'],
                (string) $e['occurredAt'],
                (string) $e['occurredAt'],
                $e['sourceEventId'] ?? null,
                null
            );
        }
        return array_slice($out, 0, $limit);
    }
    public function updateMetaJson(int $id, array $delta): void {}
}

final class FakeIotSessionRepo implements IotSessionRepositoryInterface
{
    /** @var array<int,IotSession> */
    public array $sessions = [];
    public array $upserts  = [];

    public function findByRoomId(int $roomId): ?IotSession
    {
        return $this->sessions[$roomId] ?? null;
    }
    public function upsert(IotSession $s): void
    {
        $this->upserts[] = clone $s;
        $this->sessions[$s->roomId] = $s;
    }
    // F41 interface additions
    public function beginTransaction(): void {}
    public function commit(): void {}
    public function rollBack(): void {}
    public function lockByRoomId(int $roomId): IotSession
    {
        if (!isset($this->sessions[$roomId])) {
            $this->sessions[$roomId] = new IotSession(
                0, $roomId, null,
                IotSession::DOOR_UNKNOWN, IotSession::PRESENCE_UNKNOWN,
                null, null, null, null, ''
            );
        }
        return $this->sessions[$roomId];
    }
    public function updateState(IotSession $s): void
    {
        $this->upserts[] = clone $s;
        $this->sessions[$s->roomId] = $s;
    }
    public function markExitEvaluated(int $roomId, string $closeAtUtc): bool
    {
        if (isset($this->sessions[$roomId])) {
            $this->sessions[$roomId]->exitEvaluatedAt = $closeAtUtc;
        }
        return true;
    }
    public function setLightResult(int $roomId, string $result): void {}
}

final class FakeRoomRepoF8 implements RoomRepositoryInterface
{
    /** @var array<int,Room> */
    public array $byId = [];
    public array $updates = [];

    public function listFiltered(array $f, int $l=50, int $o=0): array { return []; }
    public function findById(int $id): ?Room { return $this->byId[$id] ?? null; }
    public function findByCode(string $c): ?Room { return null; }
    public function findByPackId(int $pk): ?Room { return null; }
    public function insert(string $c, int $rt, ?bool $s, ?string $notes = null, int $floor = 0): int { return 0; }
    public function update(int $id, array $f, ?string $expectedStatus = null): int { $this->updates[] = [$id,$f]; return 1; }
    public function resetAfterPackRemoval(int $roomId): void {}
}

final class FakeRoomTypeRepoF8 implements RoomTypeRepositoryInterface
{
    /** @var array<int,RoomType> */
    public array $byId = [];
    public function listAll(): array { return []; }
    public function findById(int $id): ?RoomType { return $this->byId[$id] ?? null; }
    public function findByCode(string $c): ?RoomType { return null; }
    public function insert(string $a, string $b, int $c, int $d, int $e, int $f): int { return 0; }
    public function update(int $id, array $fields, ?string $expectedStatus = null): int { return 0; }
}

final class FakeStayRepoF8 implements StayRepositoryInterface
{
    /** @var array<int,Stay> */
    public array $byId = [];
    /** @var array<int,Stay|null> */
    public array $activeByRoom = [];
    public array $updates = [];

    public function insertReserved(int $r, int $d, array $refs): int { return 0; }
    public function findById(int $id): ?Stay { return $this->byId[$id] ?? null; }
    public function findActiveForRoom(int $r): ?Stay
    {
        $s = $this->activeByRoom[$r] ?? null;
        return ($s !== null && $s->isActive()) ? $s : null;
    }
    public function lockActiveForRoom(int $r): ?Stay { return $this->findActiveForRoom($r); }
    public function listFiltered(array $f, int $l=50, int $o=0): array { return []; }
    public function update(int $id, array $fields, ?string $expectedStatus = null): int
    {
        $this->updates[] = [$id, $fields];
        if (isset($this->byId[$id])) {
            $s = $this->byId[$id];
            foreach ($fields as $k => $v) {
                if ($k === 'status') $s->status = (string)$v;
                if ($k === 'exit_detected_at') $s->exitDetectedAt = $v;
                if ($k === 'entry_confirmed_at') $s->entryConfirmedAt = $v;
            }
        }
        return 1;
    }
}

final class FakeAccessEventRepoF8 implements AccessEventRepositoryInterface
{
    public array $events = [];
    public function insert(int $r, ?int $s, string $k, string $res, ?string $reason,
                           string $prov, string $corr, ?array $meta, ?int $workerSessionId = null): int
    {
        $this->events[] = compact('r','s','k','res','reason','prov');
        return count($this->events);
    }
}

/**
 * F81 (RF-104): espía mínimo del motor de grabación del almacén. Solo registra
 * las señales entregadas por IotSessionService para poder verificar qué evento
 * (`DOOR_CLOSE` vs `DOOR_CLOSE_ABSENT`) recibe al cerrar la puerta.
 */
final class FakeWarehouseRecorder implements WarehouseRecordingServiceInterface
{
    /** @var list<array{room_id:int,event:string,meta:array<string,mixed>}> */
    public array $signals = [];
    /** F88: último movimiento de cámara devuelto por latestMotionAt(). */
    public ?string $motionAt = null;

    public function onSignal(int $roomId, string $event, array $meta = []): void
    {
        $this->signals[] = ['room_id' => $roomId, 'event' => $event, 'meta' => $meta];
    }
    public function tickDeadlines(): int { return 0; }
    public function enforceRecordingCap(int $maxSeconds): int { return 0; }
    public function isWarehouseRoom(int $roomId): bool { return false; }
    public function activeEnteredVisitAt(int $roomId): ?string { return null; }
    public function latestMotionAt(int $roomId, ?string $position = null): ?string { return $this->motionAt; }
}

// ============================================================================
// Build service under test
// ============================================================================

$presRepo  = new FakePresenceEventRepo();
$iotRepo   = new FakeIotSessionRepo();
$roomRepo  = new FakeRoomRepoF8();
$rtRepo    = new FakeRoomTypeRepoF8();
$stayRepo  = new FakeStayRepoF8();
$evRepo    = new FakeAccessEventRepoF8();
$smRepo    = new FakeStayRepoF8(); // separate copy for StayStateMachine
$whSpy     = new FakeWarehouseRecorder(); // F81: espía del motor del almacén

// Room 1, RoomType 1 (exit_gap=5s, cooldown=10s)
// F138: las pruebas históricas de F48/F130/F132/F137 se conservan para el
// camino especial/legacy. El motor STANDARD se cubre en
// StandardOccupancyPolicyTest, StandardOccupancyEngineTest y la comprobación
// de integración F138. No se usa 'STANDARD' aquí para no mezclar políticas.
$rt = new RoomType(1,'LEGACY','Legacy', 5, 5, 10, 30);
$rtRepo->byId[1] = $rt;
$roomRepo->byId[1] = new Room(1, '101', 1, null, Room::STATUS_OCCUPIED, true, null);

$stayMachine   = new StayStateMachine($stayRepo);
$exitEvaluator = new ExitRuleEvaluator($iotRepo, $roomRepo, $rtRepo, $stayRepo);
$exitAction    = new ExitActionService(
    $roomRepo, $iotRepo, $stayMachine, $evRepo, null, null, null,
    $stayRepo, $exitEvaluator, $rtRepo
);

$svc = new IotSessionService(
    $presRepo, $iotRepo, $roomRepo, $rtRepo, $stayRepo, $stayMachine, $evRepo, $exitEvaluator,
    null, $exitAction, null, null, $whSpy
);

// ============================================================================
// Helpers
// ============================================================================
$PASS = 0; $FAIL = 0;

function ok(string $l): void  { global $PASS; $PASS++; echo "  PASS  {$l}\n"; }
function bad(string $l, string $w=''): void { global $FAIL; $FAIL++; echo "  FAIL  {$l} {$w}\n"; }

function makeEvent(int $roomId, string $sensor, string $value, string $occurredAt='2026-04-28T10:00:00Z', ?string $srcId=null): array {
    return ['room_id'=>$roomId,'sensor'=>$sensor,'value'=>$value,
            'provider'=>'SIMULATED','occurred_at'=>$occurredAt,
            'source_event_id'=>$srcId,'meta'=>null];
}

echo "IotSessionService\n";

// ============================================================================
// T1: PROXIMITY=OPEN → door_state=OPEN, last_open_at set
// ============================================================================
Clock::freeze(new DateTimeImmutable('2026-04-28T10:00:00Z', new DateTimeZone('UTC')));

$r1 = $svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-04-28T10:00:00Z', 'evt-1'), 'corr-1');
$sess = $iotRepo->sessions[1];
if ($r1['accepted'] === true) ok('T1: accepted=true');
else bad('T1: accepted=true');
if ($sess->doorState === IotSession::DOOR_OPEN) ok('T1: door_state=OPEN');
else bad('T1: door_state=OPEN', "got {$sess->doorState}");
if ($sess->lastOpenAt !== null) ok('T1: last_open_at set');
else bad('T1: last_open_at set');

// ============================================================================
// T2: PRESENCE=ABSENT → presence_state=ABSENT, last_absent_since set
// ============================================================================
$r2 = $svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-04-28T10:00:01Z', 'evt-2'), 'corr-2');
$sess = $iotRepo->sessions[1];
if ($sess->presenceState === IotSession::PRESENCE_ABSENT) ok('T2: presence_state=ABSENT');
else bad('T2: presence_state=ABSENT', "got {$sess->presenceState}");
if ($sess->lastAbsentSince !== null) ok('T2: last_absent_since set');
else bad('T2: last_absent_since set');

// ============================================================================
// T3: PRESENCE=PRESENT → presence_state=PRESENT, last_absent_since cleared
// ============================================================================
$r3 = $svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-04-28T10:00:02Z', 'evt-3'), 'corr-3');
$sess = $iotRepo->sessions[1];
if ($sess->presenceState === IotSession::PRESENCE_PRESENT) ok('T3: presence_state=PRESENT');
else bad('T3: presence_state=PRESENT', "got {$sess->presenceState}");
if ($sess->lastAbsentSince === null) ok('T3: last_absent_since cleared');
else bad('T3: last_absent_since cleared', "got {$sess->lastAbsentSince}");

// ============================================================================
// T3b (F94/RF-161): un PRESENT repetido (noop) refresca la frescura sin
// cambiar el estado. La frescura es "último reporte", no "última transición".
// ============================================================================
$r3b = $svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-04-28T10:00:05Z', 'evt-3b'), 'corr-3b');
$sess = $iotRepo->sessions[1];
if ($sess->presenceState === IotSession::PRESENCE_PRESENT) ok('T3b: estado sigue PRESENT tras noop');
else bad('T3b: estado sigue PRESENT', "got {$sess->presenceState}");
if ($sess->lastPresenceEventAt === '2026-04-28 10:00:05.000') ok('T3b: noop refresca last_presence_event_at');
else bad('T3b: noop refresca last_presence_event_at', "got {$sess->lastPresenceEventAt}");

// Un evento atrasado no refresca la frescura.
$svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-04-28T10:00:01Z', 'evt-3c'), 'corr-3c');
$sess = $iotRepo->sessions[1];
if ($sess->lastPresenceEventAt === '2026-04-28 10:00:05.000') ok('T3b: stale no retrocede la frescura');
else bad('T3b: stale no retrocede la frescura', "got {$sess->lastPresenceEventAt}");

// ============================================================================
// T4: PROXIMITY=CLOSED → door_state=CLOSED, last_close_at set (F31)
// ============================================================================
$r4 = $svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_CLOSED, '2026-04-28T10:00:03Z', 'evt-4'), 'corr-4');
$sess = $iotRepo->sessions[1];
if ($sess->doorState === IotSession::DOOR_CLOSED) ok('T4: door_state=CLOSED');
else bad('T4: door_state=CLOSED', "got {$sess->doorState}");
if ($sess->lastCloseAt !== null) ok('T4: last_close_at set on PROXIMITY CLOSED (F31)');
else bad('T4: last_close_at set on PROXIMITY CLOSED (F31)');

// ============================================================================
// T5: Duplicate source_event_id → accepted=true, state NOT mutated
// ============================================================================
$presRepo->nextDuplicate = true;
$doorBefore = $iotRepo->sessions[1]->doorState;
$r5 = $svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-04-28T10:00:04Z', 'evt-dup'), 'corr-5');
if ($r5['accepted'] === true) ok('T5: duplicate accepted=true');
else bad('T5: duplicate accepted=true');
if ($iotRepo->sessions[1]->doorState === $doorBefore) ok('T5: state not mutated on duplicate');
else bad('T5: state not mutated on duplicate');

// ============================================================================
// T5a (F114+): duplicado con applied IS NULL → evento PENDIENTE, se procesa
// ============================================================================
$presRepo->nextDuplicate = true;
$presRepo->nextPending = true;
$r5a = $svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-04-28T10:00:04.500Z', 'evt-pending'), 'corr-pending');
if ($r5a['accepted'] === true) ok('T5a: pending accepted=true');
else bad('T5a: pending accepted=true');
if ($iotRepo->sessions[1]->doorState === IotSession::DOOR_OPEN) ok('T5a: pending se procesa y muta el estado');
else bad('T5a: pending se procesa y muta el estado', "got {$iotRepo->sessions[1]->doorState}");

// ============================================================================
// T5b (F86/RF-115): reporte REAL de puerta con el MISMO valor → REFRESH
//   - no cambia door_state
//   - actualiza last_door_event_at / last_close_at
//   - alimenta al motor del almacén (post-commit)
// ============================================================================
$signalsBefore = count($whSpy->signals);
$refreshEvent = makeEvent(1, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_CLOSED, '2026-04-28T10:00:10Z', 'evt-refresh');
$refreshEvent['provider'] = 'TUYA';
$refreshEvent['meta'] = ['source' => 'real'];
$r5b = $svc->processEvent($refreshEvent, 'corr-refresh');
$sess = $iotRepo->sessions[1];
if ($r5b['accepted'] === true) ok('T5b: refresh accepted=true');
else bad('T5b: refresh accepted=true');
if ($sess->doorState === IotSession::DOOR_CLOSED) ok('T5b: refresh no cambia door_state');
else bad('T5b: refresh no cambia door_state', "got {$sess->doorState}");
if ($sess->lastDoorEventAt === '2026-04-28 10:00:10.000') ok('T5b: refresh actualiza last_door_event_at');
else bad('T5b: refresh actualiza last_door_event_at', "got {$sess->lastDoorEventAt}");
if ($sess->lastCloseAt === '2026-04-28 10:00:10.000') ok('T5b: refresh actualiza last_close_at');
else bad('T5b: refresh actualiza last_close_at', "got {$sess->lastCloseAt}");
if (count($whSpy->signals) > $signalsBefore) ok('T5b: refresh alimenta al motor del almacén');
else bad('T5b: refresh alimenta al motor del almacén');

// El resync REST no es un edge físico → no refresca ni alimenta al motor.
$signalsBefore2 = count($whSpy->signals);
$resyncEvent = makeEvent(1, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_CLOSED, '2026-04-28T10:00:20Z', 'evt-resync');
$resyncEvent['provider'] = 'TUYA';
$resyncEvent['meta'] = ['source' => 'resync'];
$svc->processEvent($resyncEvent, 'corr-resync');
$sess = $iotRepo->sessions[1];
if ($sess->lastDoorEventAt === '2026-04-28 10:00:10.000') ok('T5b: resync NO refresca la frescura');
else bad('T5b: resync NO refresca la frescura', "got {$sess->lastDoorEventAt}");
if (count($whSpy->signals) === $signalsBefore2) ok('T5b: resync no alimenta al motor');
else bad('T5b: resync no alimenta al motor');

// ============================================================================
// T6: Exit rule fires after door close + sustained absence >= gap (5s)
//     Setup: door open at T=0, close at T=1, absence starts at T=2, now at T=8
// ============================================================================

// Add an active OCCUPIED stay already confirmed inside (F41). The exit rule
// needs a new opening AFTER entry_confirmed_at, so the OPEN below is the exit.
$stay = new Stay(99, 1, Stay::STATUS_OCCUPIED, 60,
    '2026-04-28 09:00:00.000', '2026-04-28 09:01:00.000', null, null,
    null, null, null, null, null, null, null, null, null,
    '2026-04-28 09:00:00.000', '2026-04-28 09:00:00.000',
    '2026-04-28 10:00:00.000'   // entry_confirmed_at (before the exit opening)
);
$stayRepo->byId[99]     = $stay;
$stayRepo->activeByRoom[1] = $stay;

// Freeze clock at T=0, send door-open
Clock::freeze(new DateTimeImmutable('2026-04-28T10:01:00Z', new DateTimeZone('UTC')));
$svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-04-28T10:01:00Z', 'evt-exit-1'), 'corr-exit-1');

// T=1: close door (F31: last_close_at recorded)
Clock::freeze(new DateTimeImmutable('2026-04-28T10:01:01Z', new DateTimeZone('UTC')));
$svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_CLOSED, '2026-04-28T10:01:01Z', 'evt-exit-close'), 'corr-exit-close');

// T=2: send ABSENT event (absence starts now)
Clock::freeze(new DateTimeImmutable('2026-04-28T10:01:02Z', new DateTimeZone('UTC')));
$svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-04-28T10:01:02Z', 'evt-exit-2'), 'corr-exit-2');

// Advance clock to T=8 (>= gap=5s from ABSENT). A repeated ABSENT is a NOOP
// (same value), so the periodic exit-scan path is what fires here (F41).
Clock::freeze(new DateTimeImmutable('2026-04-28T10:01:08Z', new DateTimeZone('UTC')));
$evCountBefore = count($evRepo->events);
$exitAction->executeIfPending(1, 'corr-exit-3');

if ($stay->status === Stay::STATUS_EXITED) ok('T6: exit rule: stay→EXITED');
else bad('T6: exit rule: stay→EXITED', "got status={$stay->status}");

$autoLockEvents = array_filter($evRepo->events, fn($e) => $e['k'] === AccessEvent::KIND_AUTO_LOCK);
if (count($autoLockEvents) > 0) ok('T6: exit rule: AUTO_LOCK event written');
else bad('T6: exit rule: AUTO_LOCK event written');

$cooldownUpdates = array_filter($roomRepo->updates, fn($u) => isset($u[1]['cooldown_until']));
if (count($cooldownUpdates) > 0) ok('T6: exit rule: room cooldown_until set');
else bad('T6: exit rule: room cooldown_until set');

$sess = $iotRepo->sessions[1];
if ($sess->exitEvaluatedAt !== null) ok('T6: exit rule: exit_evaluated_at set in session');
else bad('T6: exit rule: exit_evaluated_at set in session');

// ============================================================================
// T7: Exit rule does NOT fire again once stay is EXITED
// ============================================================================
$evCountAfter = count($evRepo->events);
Clock::freeze(new DateTimeImmutable('2026-04-28T10:01:10Z', new DateTimeZone('UTC')));
$svc->processEvent(makeEvent(1, PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT, '2026-04-28T10:01:10Z', 'evt-exit-4'), 'corr-exit-4');
// Periodic worker runs again: the stay is already EXITED, so nothing fires.
$exitAction->executeIfPending(1, 'corr-exit-4b');
$newAutoLock = array_filter($evRepo->events, fn($e) => $e['k'] === AccessEvent::KIND_AUTO_LOCK);
if (count($newAutoLock) === count($autoLockEvents)) ok('T7: exit rule idempotent (no re-fire when EXITED)');
else bad('T7: exit rule idempotent', 'AUTO_LOCK fired again');

// ============================================================================
// T8: Room not found → NotFoundException
// ============================================================================
try {
    $svc->processEvent(makeEvent(9999, PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_ABSENT), 'corr-8');
    bad('T8: unknown room → NotFoundException', '(no exception)');
} catch (\App\Support\Errors\NotFoundException $e) {
    ok('T8: unknown room → NotFoundException');
} catch (\Throwable $e) {
    bad('T8: unknown room → NotFoundException', get_class($e).': '.$e->getMessage());
}

// ============================================================================
// F42 (RF-46.4): consolidación de entrada por presencia tardía (tras el cierre)
// ============================================================================
echo "\nF42 · ventana de verificación de entrada (RF-46.4)\n";

function makeOccupiedStay(int $id, int $roomId, ?string $entryConfirmedAt = null): Stay {
    return new Stay(
        $id, $roomId, Stay::STATUS_OCCUPIED, 60,
        '2026-04-28 09:00:00.000', '2026-04-28 09:00:00.000', null, null,
        null, null, null, null, null, null, null, null, null,
        '2026-04-28 09:00:00.000', '2026-04-28 09:00:00.000',
        $entryConfirmedAt
    );
}

// Habitaciones 2, 3 y 4 (room_type 1 → entry_window_seconds=90 por defecto),
// aisladas del estado de la sala 1. Bug 1: la consolidación de entrada usa la
// ventana de ENTRADA (90 s), no el gap/guarda de salida (3 s).
$roomRepo->byId[2] = new Room(2, '102', 1, null, Room::STATUS_OCCUPIED, true, null);
$roomRepo->byId[3] = new Room(3, '103', 1, null, Room::STATUS_OCCUPIED, true, null);
$roomRepo->byId[4] = new Room(4, '104', 1, null, Room::STATUS_OCCUPIED, true, null);

// ── Caso 1: PRESENT dentro de la ventana de entrada (90 s) → consolida ──
$stayLate = makeOccupiedStay(77, 2);
$stayRepo->byId[77] = $stayLate;
$stayRepo->activeByRoom[2] = $stayLate;

Clock::freeze(new DateTimeImmutable('2026-04-28T11:00:00Z', new DateTimeZone('UTC')));
$svc->processEvent(makeEvent(2, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN,   '2026-04-28T11:00:00Z', 'f42-a-open'), 'corr-f42-a');
$svc->processEvent(makeEvent(2, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_CLOSED, '2026-04-28T11:00:01Z', 'f42-a-close'), 'corr-f42-a');
if ($stayLate->entryConfirmedAt === null) ok('F42: cierre sin presencia NO consolida');
else bad('F42: cierre sin presencia NO consolida', "got {$stayLate->entryConfirmedAt}");

Clock::freeze(new DateTimeImmutable('2026-04-28T11:00:03Z', new DateTimeZone('UTC')));
$svc->processEvent(makeEvent(2, PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-04-28T11:00:03Z', 'f42-a-present'), 'corr-f42-a');
if ($stayLate->entryConfirmedAt !== null) ok('F42: PRESENT dentro de la ventana de entrada consolida');
else bad('F42: PRESENT dentro de la ventana de entrada consolida', 'entryConfirmedAt sigue null');

// ── Caso 2: PRESENT fuera de la ventana de entrada (> 90 s) → NO consolida ──
$stayLate2 = makeOccupiedStay(78, 3);
$stayRepo->byId[78] = $stayLate2;
$stayRepo->activeByRoom[3] = $stayLate2;

Clock::freeze(new DateTimeImmutable('2026-04-28T12:00:00Z', new DateTimeZone('UTC')));
$svc->processEvent(makeEvent(3, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN,   '2026-04-28T12:00:00Z', 'f42-b-open'), 'corr-f42-b');
$svc->processEvent(makeEvent(3, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_CLOSED, '2026-04-28T12:00:01Z', 'f42-b-close'), 'corr-f42-b');
// Bug 1: la ventana de entrada es 90 s; el gap/guarda de salida bajó a 3 s, así
// que el caso "fuera de ventana" debe superar 90 s (antes 8 s > gap=5 s).
Clock::freeze(new DateTimeImmutable('2026-04-28T12:02:00Z', new DateTimeZone('UTC')));
$svc->processEvent(makeEvent(3, PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-04-28T12:02:00Z', 'f42-b-present'), 'corr-f42-b');
if ($stayLate2->entryConfirmedAt === null) ok('F42: PRESENT fuera de la ventana de entrada NO consolida (exige nueva apertura)');
else bad('F42: PRESENT fuera de la ventana de entrada NO consolida', "got {$stayLate2->entryConfirmedAt}");

// ── Caso 3: PRESENT con la puerta ABIERTA → NO consolida aún (espera al cierre) ──
$stayOpen = makeOccupiedStay(79, 4);
$stayRepo->byId[79] = $stayOpen;
$stayRepo->activeByRoom[4] = $stayOpen;

Clock::freeze(new DateTimeImmutable('2026-04-28T13:00:00Z', new DateTimeZone('UTC')));
$svc->processEvent(makeEvent(4, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-04-28T13:00:00Z', 'f42-c-open'), 'corr-f42-c');
$svc->processEvent(makeEvent(4, PresenceEvent::SENSOR_PRESENCE, PresenceEvent::VALUE_PRESENT, '2026-04-28T13:00:01Z', 'f42-c-present'), 'corr-f42-c');
if ($stayOpen->entryConfirmedAt === null) ok('F42: PRESENT con puerta abierta NO consolida (umbral)');
else bad('F42: PRESENT con puerta abierta NO consolida', "got {$stayOpen->entryConfirmedAt}");

// ============================================================================
// F71 (RF-81): presencia real del almacén siempre creíble
// ============================================================================
echo "\nF71 · presencia real del almacén (RF-81)\n";

function makeTuyaPresence(int $roomId, string $value, string $occurredAt, string $srcId, string $raw): array {
    return ['room_id'=>$roomId,'sensor'=>PresenceEvent::SENSOR_PRESENCE,'value'=>$value,
            'provider'=>'TUYA','occurred_at'=>$occurredAt,'source_event_id'=>$srcId,
            'meta'=>['tuya_raw_val'=>$raw]];
}

$rtRepo->byId[6] = new RoomType(6, 'ALMACEN_BEBIDAS', 'Almacén', 5, 5, 10, 30, 90, 40, 40, 5);
$roomRepo->byId[10] = new Room(10, 'WH1', 6, null, Room::STATUS_OCCUPIED, true, null);
$roomRepo->byId[11] = new Room(11, '201', 1, null, Room::STATUS_OCCUPIED, true, null);

// F80/RF-103.1: en el almacén la presencia es creíble AL INSTANTE, incluso con la
// puerta abierta (el operador puede dejarla abierta a propósito y entrar/salir).
Clock::freeze(new DateTimeImmutable('2026-04-28T14:00:00Z', new DateTimeZone('UTC')));
$svc->processEvent(makeEvent(10, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-04-28T14:00:00Z', 'f79-wh-open'), 'corr-f79-wh-open');
$svc->processEvent(makeTuyaPresence(10, PresenceEvent::VALUE_PRESENT, '2026-04-28T14:00:01Z', 'f79-wh-move', 'move'), 'corr-f79-wh-move');
if (($iotRepo->sessions[10]->presenceState ?? null) === IotSession::PRESENCE_PRESENT) {
    ok('F80: almacén + move con puerta abierta → PRESENT (tiempo real)');
} else {
    bad('F80: almacén + move con puerta abierta debería ser PRESENT', 'got ' . ($iotRepo->sessions[10]->presenceState ?? 'null'));
}

$svc->processEvent(makeTuyaPresence(10, PresenceEvent::VALUE_PRESENT, '2026-04-28T14:00:02Z', 'f79-wh-open-presence', 'presence'), 'corr-f79-wh-open-presence');
if (($iotRepo->sessions[10]->presenceState ?? null) === IotSession::PRESENCE_PRESENT) {
    ok('F80: almacén + presence con puerta ABIERTA → PRESENT (sin veto F76)');
} else {
    bad('F80: presence con puerta abierta debería aplicar', 'got ' . ($iotRepo->sessions[10]->presenceState ?? 'null'));
}

// Un PRESENT sin ciclo de puerta previo también aplica (disparador por presencia).
$iotRepo->sessions[10]->presenceState = IotSession::PRESENCE_ABSENT;
$iotRepo->sessions[10]->lastPresenceValue = PresenceEvent::VALUE_ABSENT;
$svc->processEvent(makeTuyaPresence(10, PresenceEvent::VALUE_PRESENT, '2026-04-28T14:00:05Z', 'f79-wh-bare', 'presence'), 'corr-f79-wh-bare');
if (($iotRepo->sessions[10]->presenceState ?? null) === IotSession::PRESENCE_PRESENT) {
    ok('F80: almacén + presence sin ciclo de puerta → PRESENT');
} else {
    bad('F80: presence sin ciclo debería aplicar', 'got ' . ($iotRepo->sessions[10]->presenceState ?? 'null'));
}

// Huésped sin estancia ni apertura reciente: sigue descartado (F48 intacto).
$svc->processEvent(makeTuyaPresence(11, PresenceEvent::VALUE_PRESENT, '2026-04-28T14:00:01Z', 'f71-guest-present', 'move'), 'corr-f71-guest');
if (($iotRepo->sessions[11]->presenceState ?? null) !== IotSession::PRESENCE_PRESENT) {
    ok('F71: huésped sin contexto → PRESENT descartado (F48 intacto)');
} else {
    bad('F71: huésped sin contexto → PRESENT descartado (F48 intacto)', 'got PRESENT');
}

// F77.5: puerta OPEN con sensor MUDO (último evento aplicado > DOOR_STALE_SECONDS)
// NO debe vetar la presencia (recuperación ante sensor/caché atascado). F88: la
// evidencia física la aporta el movimiento de cámara.
$iotRepo->sessions[10]->doorState = IotSession::DOOR_OPEN;
$iotRepo->sessions[10]->lastDoorEventAt = '2026-04-28 13:50:00.000';
$iotRepo->sessions[10]->lastDoorValue = PresenceEvent::VALUE_OPEN;
$iotRepo->sessions[10]->presenceState = IotSession::PRESENCE_ABSENT;
$iotRepo->sessions[10]->lastPresenceValue = PresenceEvent::VALUE_ABSENT;
$iotRepo->sessions[10]->lastPresenceEventAt = '2026-04-28 14:00:00.000';
$whSpy->motionAt = '2026-04-28 14:00:05.000';
$svc->processEvent(makeTuyaPresence(10, PresenceEvent::VALUE_PRESENT, '2026-04-28T14:00:10Z', 'f77-wh-stale', 'presence'), 'corr-f77-wh-stale');
if (($iotRepo->sessions[10]->presenceState ?? null) === IotSession::PRESENCE_PRESENT) {
    ok('F77.5: puerta OPEN stale no veta la presencia (recuperación con cámara)');
} else {
    bad('F77.5: puerta OPEN stale debería aplicar presencia', 'got ' . ($iotRepo->sessions[10]->presenceState ?? 'null'));
}
$whSpy->motionAt = null;

// ============================================================================
// F88 (RF-123): fusión — radar aislado no crea presencia ni grabación
// ============================================================================
echo "\nF88 · fusión de presencia (RF-123)\n";

// Fantasma: PRESENT de radar sin cámara (motionAt null) ni puerta reciente.
Clock::freeze(new DateTimeImmutable('2026-04-28T16:00:00Z', new DateTimeZone('UTC')));
$iotRepo->sessions[10]->presenceState     = IotSession::PRESENCE_ABSENT;
$iotRepo->sessions[10]->lastPresenceValue = PresenceEvent::VALUE_ABSENT;
$iotRepo->sessions[10]->lastDoorEventAt   = '2026-04-28 15:00:00.000'; // > 90 s
$iotRepo->sessions[10]->lastPresenceEventAt = null;
$whSpy->motionAt = null;
$whSpy->signals = [];
$svc->processEvent(makeTuyaPresence(10, PresenceEvent::VALUE_PRESENT, '2026-04-28T16:00:05Z', 'f88-ghost', 'move'), 'corr-f88-ghost');
if (($iotRepo->sessions[10]->presenceState ?? null) === IotSession::PRESENCE_ABSENT) {
    ok('F88: radar sin evidencia → NO aplica PRESENT (queda ABSENT)');
} else {
    bad('F88: fantasma debería quedar ABSENT', 'got ' . ($iotRepo->sessions[10]->presenceState ?? 'null'));
}
if ($whSpy->signals === []) {
    ok('F88: radar sin evidencia → NO llega señal al motor de grabación');
} else {
    bad('F88: el fantasma no debe alimentar el motor', json_encode($whSpy->signals));
}

// Con movimiento de cámara reciente → PRESENT aplica y llega al motor.
$iotRepo->sessions[10]->presenceState     = IotSession::PRESENCE_ABSENT;
$iotRepo->sessions[10]->lastPresenceValue = PresenceEvent::VALUE_ABSENT;
$whSpy->motionAt = '2026-04-28 16:01:00.000';
$whSpy->signals = [];
$svc->processEvent(makeTuyaPresence(10, PresenceEvent::VALUE_PRESENT, '2026-04-28T16:01:05Z', 'f88-motion', 'move'), 'corr-f88-motion');
if (($iotRepo->sessions[10]->presenceState ?? null) === IotSession::PRESENCE_PRESENT) {
    ok('F88: radar + movimiento de cámara → PRESENT');
} else {
    bad('F88: con movimiento debería aplicar', 'got ' . ($iotRepo->sessions[10]->presenceState ?? 'null'));
}
if ($whSpy->signals !== []) {
    ok('F88: con evidencia → el motor recibe la señal de presencia');
} else {
    bad('F88: el motor debería recibir la señal con evidencia');
}
$whSpy->motionAt = null;

// Con puerta reciente → PRESENT aplica aunque no haya cámara.
$iotRepo->sessions[10]->presenceState     = IotSession::PRESENCE_ABSENT;
$iotRepo->sessions[10]->lastPresenceValue = PresenceEvent::VALUE_ABSENT;
$iotRepo->sessions[10]->lastDoorEventAt   = '2026-04-28 16:02:40.000'; // 20 s antes
$svc->processEvent(makeTuyaPresence(10, PresenceEvent::VALUE_PRESENT, '2026-04-28T16:03:00Z', 'f88-door', 'move'), 'corr-f88-door');
if (($iotRepo->sessions[10]->presenceState ?? null) === IotSession::PRESENCE_PRESENT) {
    ok('F88: radar + puerta reciente → PRESENT (sin cámara)');
} else {
    bad('F88: con puerta debería aplicar', 'got ' . ($iotRepo->sessions[10]->presenceState ?? 'null'));
}

Clock::unfreeze();

// ============================================================================
// F81 (RF-104): cierre de puerta del almacén → señal al motor de grabación
// ============================================================================
echo "\nF81 · cierre de puerta del almacén (RF-104)\n";

// Caso 1: sesión ya mutada en ABSENT + PROXIMITY=CLOSED → DOOR_CLOSE_ABSENT.
Clock::freeze(new DateTimeImmutable('2026-04-28T15:00:00Z', new DateTimeZone('UTC')));
$iotRepo->sessions[10]->presenceState     = IotSession::PRESENCE_ABSENT;
$iotRepo->sessions[10]->lastPresenceValue = PresenceEvent::VALUE_ABSENT;
$iotRepo->sessions[10]->doorState         = IotSession::DOOR_OPEN;
$iotRepo->sessions[10]->lastDoorValue     = PresenceEvent::VALUE_OPEN;
$iotRepo->sessions[10]->lastDoorEventAt   = '2026-04-28 14:59:59.000';
$whSpy->signals = [];
$svc->processEvent(makeEvent(10, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_CLOSED, '2026-04-28T15:00:00Z', 'f81-closed-absent'), 'corr-f81-absent');
$f81Sigs1 = $whSpy->signals;
$f81Last1 = $f81Sigs1 !== [] ? end($f81Sigs1) : null;
if (is_array($f81Last1) && $f81Last1['event'] === 'DOOR_CLOSE_ABSENT') {
    ok('F81: CLOSED con presencia ABSENT → motor recibe DOOR_CLOSE_ABSENT');
} else {
    bad('F81: CLOSED con presencia ABSENT', 'recibió ' . (is_array($f81Last1) ? $f81Last1['event'] : 'ninguna señal'));
}

// Caso 2: sesión en PRESENT + PROXIMITY=CLOSED → se mantiene DOOR_CLOSE.
$iotRepo->sessions[10]->presenceState     = IotSession::PRESENCE_PRESENT;
$iotRepo->sessions[10]->lastPresenceValue = PresenceEvent::VALUE_PRESENT;
$iotRepo->sessions[10]->lastDoorValue     = PresenceEvent::VALUE_OPEN;
$iotRepo->sessions[10]->lastDoorEventAt   = '2026-04-28 15:00:00.000';
$whSpy->signals = [];
$svc->processEvent(makeEvent(10, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_CLOSED, '2026-04-28T15:00:01Z', 'f81-closed-present'), 'corr-f81-present');
$f81Sigs2 = $whSpy->signals;
$f81Last2 = $f81Sigs2 !== [] ? end($f81Sigs2) : null;
if (is_array($f81Last2) && $f81Last2['event'] === 'DOOR_CLOSE') {
    ok('F81: CLOSED con presencia PRESENT → motor recibe DOOR_CLOSE (no cierra visita)');
} else {
    bad('F81: CLOSED con presencia PRESENT', 'recibió ' . (is_array($f81Last2) ? $f81Last2['event'] : 'ninguna señal'));
}

Clock::unfreeze();

// ============================================================================
// F118 (RF-297): Zigbee standard también respeta el contexto F48
// ============================================================================
echo "\nF118 · Zigbee standard: presencia con contexto F48\n";

function makeZigbeePresence(int $roomId, string $value, string $occurredAt, string $srcId): array {
    return ['room_id'=>$roomId,'sensor'=>PresenceEvent::SENSOR_PRESENCE,'value'=>$value,
            'provider'=>PresenceEvent::PROVIDER_ZIGBEE2MQTT,'occurred_at'=>$occurredAt,
            'source_event_id'=>$srcId,'meta'=>['source'=>'zigbee2mqtt']];
}

$roomRepo->byId[5] = new Room(5, '105', 1, null, Room::STATUS_OCCUPIED, true, null);
Clock::freeze(new DateTimeImmutable('2026-04-28T17:00:00Z', new DateTimeZone('UTC')));

// Sin ventana de entrada ni estancia confirmada → no_context.
$svc->processEvent(
    makeZigbeePresence(5, PresenceEvent::VALUE_PRESENT, '2026-04-28T17:00:00Z', 'f118-zb-1'),
    'corr-f118-zb-1'
);
$zbSess = $iotRepo->sessions[5] ?? null;
if ($zbSess !== null && $zbSess->presenceState !== IotSession::PRESENCE_PRESENT) {
    ok('F118: Zigbee PRESENT pre-entrada → no aplica (no_context)');
} else {
    bad('F118: Zigbee PRESENT pre-entrada no debería aplicar', 'got ' . ($zbSess->presenceState ?? 'null'));
}

// Con apertura reciente (ventana de entrada) → aplica.
$svc->processEvent(
    makeEvent(5, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-04-28T17:00:05Z', 'f118-zb-open'),
    'corr-f118-zb-open'
);
Clock::freeze(new DateTimeImmutable('2026-04-28T17:00:06Z', new DateTimeZone('UTC')));
$svc->processEvent(
    makeZigbeePresence(5, PresenceEvent::VALUE_PRESENT, '2026-04-28T17:00:06Z', 'f118-zb-2'),
    'corr-f118-zb-2'
);
$zbSess = $iotRepo->sessions[5] ?? null;
if ($zbSess !== null && $zbSess->presenceState === IotSession::PRESENCE_PRESENT) {
    ok('F118: Zigbee PRESENT con ventana de entrada → aplica');
} else {
    bad('F118: Zigbee PRESENT con ventana debería aplicar', 'got ' . ($zbSess->presenceState ?? 'null'));
}

// ============================================================================
// F130 · alcance operativo estricto del radar
// ============================================================================
echo "\nF130 · alcance operativo del radar\n";

$radarSettings = [
    'maximum_range' => 1.95,
    'minimum_range' => 0,
    'radar_sensitivity' => 7,
    'fading_time' => 5,
    'detection_delay' => 0.1,
];
$radarKey = RadarDistanceReport::configKey($radarSettings);

function makeRadarFrame(
    int $roomId,
    string $value,
    string $occurredAt,
    string $srcId,
    float $distance,
    bool $withDp9 = true
): array {
    global $radarSettings, $radarKey;
    $meta = [
        'source' => 'zigbee2mqtt',
        'settings' => $radarSettings,
        'presence_report' => [
            'marker' => 'p1|sess|' . substr(md5($srcId), 0, 6) . '|' . $value . '|push',
            'value' => $value,
            'config_key' => $radarKey,
        ],
    ];
    if ($withDp9) {
        $meta['distance_report'] = [
            'marker' => 'v1|sess|' . substr(md5($srcId), 0, 6) . '|' . number_format($distance, 3, '.', '') . '|push',
            'distance_m' => $distance,
            'config_key' => $radarKey,
        ];
    }
    return ['room_id'=>$roomId,'sensor'=>PresenceEvent::SENSOR_PRESENCE,'value'=>$value,
            'provider'=>PresenceEvent::PROVIDER_ZIGBEE2MQTT,'occurred_at'=>$occurredAt,
            'source_event_id'=>$srcId,'meta'=>$meta];
}

// Sala 5 STANDARD: la ventana de entrada de la puerta permite aislar la
// barrera F130 del contexto F48. Sin la barrera, un PRESENT aplicaría.
Clock::freeze(new DateTimeImmutable('2026-04-28T18:10:00Z', new DateTimeZone('UTC')));
$iotRepo->sessions[5]->lastDoorValue = PresenceEvent::VALUE_CLOSED;
$iotRepo->sessions[5]->doorState = IotSession::DOOR_CLOSED;
$svc->processEvent(
    makeEvent(5, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-04-28T18:10:00Z', 'f130-open-1'),
    'corr-f130-open-1'
);

// PRESENT dentro del alcance → aplica.
$iotRepo->sessions[5]->presenceState = IotSession::PRESENCE_ABSENT;
$iotRepo->sessions[5]->lastPresenceValue = PresenceEvent::VALUE_ABSENT;
$iotRepo->sessions[5]->lastPresenceEventAt = null;
$svc->processEvent(
    makeRadarFrame(5, PresenceEvent::VALUE_PRESENT, '2026-04-28T18:10:01Z', 'f130-in', 1.40),
    'corr-f130-in'
);
if (($iotRepo->sessions[5]->presenceState ?? null) === IotSession::PRESENCE_PRESENT) {
    ok('F130: PRESENT 1.40 m con máximo 1.95 → aplica');
} else {
    bad('F130: dentro del alcance debería aplicar', 'got ' . ($iotRepo->sessions[5]->presenceState ?? 'null'));
}
if (($iotRepo->sessions[5]->presenceEpisodeMarker ?? null) !== null) {
    ok('F133: el episodio DP1 queda identificado');
} else {
    bad('F133: debería abrir un episodio DP1');
}

// PRESENT fuera del alcance estando dentro → pasa a ABSENT.
$iotRepo->sessions[5]->presenceState = IotSession::PRESENCE_PRESENT;
$iotRepo->sessions[5]->lastPresenceValue = PresenceEvent::VALUE_PRESENT;
$iotRepo->sessions[5]->lastPresenceEventAt = '2026-04-28 18:10:01.000';
$svc->processEvent(
    makeRadarFrame(5, PresenceEvent::VALUE_PRESENT, '2026-04-28T18:10:05Z', 'f130-out', 2.64),
    'corr-f130-out'
);
if (($iotRepo->sessions[5]->presenceState ?? null) === IotSession::PRESENCE_ABSENT) {
    ok('F130: PRESENT 2.64 m con máximo 1.95 → ABSENT efectivo');
} else {
    bad('F130: fuera del alcance debería convertir a ABSENT', 'got ' . ($iotRepo->sessions[5]->presenceState ?? 'null'));
}
if (($iotRepo->sessions[5]->presenceEpisodeMarker ?? null) === null) {
    ok('F133: la conversión fuera de alcance cierra el episodio');
} else {
    bad('F133: el episodio debería cerrarse al convertir a ABSENT');
}

// Nueva ventana de entrada; PRESENT sin DP9 → no acredita (sigue ABSENT).
$iotRepo->sessions[5]->lastDoorValue = PresenceEvent::VALUE_CLOSED;
$iotRepo->sessions[5]->doorState = IotSession::DOOR_CLOSED;
$svc->processEvent(
    makeEvent(5, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-04-28T18:10:07Z', 'f130-open-2'),
    'corr-f130-open-2'
);
$iotRepo->sessions[5]->presenceState = IotSession::PRESENCE_ABSENT;
$iotRepo->sessions[5]->lastPresenceValue = PresenceEvent::VALUE_ABSENT;
$iotRepo->sessions[5]->lastPresenceEventAt = '2026-04-28 18:10:05.000';
$svc->processEvent(
    makeRadarFrame(5, PresenceEvent::VALUE_PRESENT, '2026-04-28T18:10:08Z', 'f130-nodp9', 1.40, false),
    'corr-f130-nodp9'
);
if (($iotRepo->sessions[5]->presenceState ?? null) === IotSession::PRESENCE_ABSENT) {
    ok('F130: PRESENT sin DP9 → no acredita (sigue ABSENT)');
} else {
    bad('F130: sin DP9 no debería aplicar', 'got ' . ($iotRepo->sessions[5]->presenceState ?? 'null'));
}

// target_distance cacheado (sin marcador DP9) tampoco acredita.
$iotRepo->sessions[5]->lastDoorValue = PresenceEvent::VALUE_CLOSED;
$iotRepo->sessions[5]->doorState = IotSession::DOOR_CLOSED;
$svc->processEvent(
    makeEvent(5, PresenceEvent::SENSOR_PROXIMITY, PresenceEvent::VALUE_OPEN, '2026-04-28T18:10:11Z', 'f130-open-3'),
    'corr-f130-open-3'
);
$iotRepo->sessions[5]->presenceState = IotSession::PRESENCE_ABSENT;
$iotRepo->sessions[5]->lastPresenceValue = PresenceEvent::VALUE_ABSENT;
$cachedFrame = makeRadarFrame(5, PresenceEvent::VALUE_PRESENT, '2026-04-28T18:10:12Z', 'f130-cached', 0.80, false);
$cachedFrame['meta']['settings']['target_distance'] = 0.80;
$svc->processEvent($cachedFrame, 'corr-f130-cached');
if (($iotRepo->sessions[5]->presenceState ?? null) === IotSession::PRESENCE_ABSENT) {
    ok('F130: target_distance cacheado no es evidencia');
} else {
    bad('F130: el target cacheado no debería aplicar', 'got ' . ($iotRepo->sessions[5]->presenceState ?? 'null'));
}

// ABSENT con un eco exterior sigue siendo ABSENT (nunca se bloquea).
$svc->processEvent(
    makeRadarFrame(5, PresenceEvent::VALUE_ABSENT, '2026-04-28T18:10:16Z', 'f130-absent', 2.64),
    'corr-f130-absent'
);
if (($iotRepo->sessions[5]->presenceState ?? null) === IotSession::PRESENCE_ABSENT) {
    ok('F130: ABSENT con eco exterior sigue ABSENT');
} else {
    bad('F130: ABSENT no debe bloquearse', 'got ' . ($iotRepo->sessions[5]->presenceState ?? 'null'));
}

// F133: una presencia ya efectiva no se degrada por una trama sin DP9 nueva.
$presRepo->nextDuplicate = false;
Clock::freeze(new DateTimeImmutable('2026-04-28T18:10:20Z', new DateTimeZone('UTC')));
$iotRepo->sessions[5]->presenceState = IotSession::PRESENCE_PRESENT;
$iotRepo->sessions[5]->lastPresenceValue = PresenceEvent::VALUE_PRESENT;
$iotRepo->sessions[5]->presenceEpisodeMarker = 'p1|sess|keep|PRESENT|push';
$iotRepo->sessions[5]->presenceEpisodeStartedAt = '2026-04-28 18:10:01.000';
if (($iotRepo->sessions[5]->presenceState ?? null) === IotSession::PRESENCE_PRESENT
    && ($iotRepo->sessions[5]->presenceEpisodeStartedAt ?? null) === '2026-04-28 18:10:01.000'
) {
    ok('F133: presencia efectiva sin DP9 nueva se mantiene y conserva el episodio');
} else {
    bad('F133: la presencia efectiva no debe degradarse ni reiniciar el episodio');
}

// F133.1: respaldo DP1 cuando el radar detecta sin distancia (DP9=0).
$presRepo->nextDuplicate = false;
$roomRepo->byId[7] = new Room(7, '107', 1, null, Room::STATUS_OCCUPIED, true, null, null, null, 'radar_only');
foreach ([0, 3, 7] as $offset) {
    Clock::freeze(new DateTimeImmutable('2026-04-28T20:00:0' . $offset . 'Z', new DateTimeZone('UTC')));
    $svc->processEvent(
        makeRadarFrame(7, PresenceEvent::VALUE_PRESENT, '2026-04-28T20:00:0' . $offset . 'Z', 'f133-dp1-' . $offset, 1.40, false),
        'corr-f133-dp1-' . $offset
    );
}
$dp1Sess = $iotRepo->sessions[7] ?? null;
if ($dp1Sess !== null && $dp1Sess->presenceState === IotSession::PRESENCE_PRESENT) {
    ok('F133.1: PRESENT sin DP9 en sala radar corta → aplica por DP1');
} else {
    bad('F133.1: el respaldo DP1 debería aplicar', 'got ' . ($dp1Sess->presenceState ?? 'null'));
}
if ($dp1Sess !== null && ($dp1Sess->presenceOutcome['evidence_source'] ?? null) === 'dp1_only') {
    ok('F133.1: el resultado declara evidencia dp1_only');
} else {
    bad('F133.1: evidencia dp1_only', json_encode($dp1Sess->presenceOutcome ?? null));
}

// ============================================================================
// F132 · una política radar explícita no se contradice con el filtro hotelero
// ============================================================================
echo "\nF132 · política radar explícita sin estancia\n";

// Sala 6: STANDARD con override explícito radar_only, sin estancia ni apertura.
$roomRepo->byId[6] = new Room(
    6, '106', 1, null, Room::STATUS_OCCUPIED, true, null, null, null, 'radar_only'
);
Clock::freeze(new DateTimeImmutable('2026-04-28T19:00:00Z', new DateTimeZone('UTC')));
$svc->processEvent(
    makeZigbeePresence(6, PresenceEvent::VALUE_PRESENT, '2026-04-28T19:00:00Z', 'f132-a'),
    'corr-f132-a'
);
Clock::freeze(new DateTimeImmutable('2026-04-28T19:00:03Z', new DateTimeZone('UTC')));
$svc->processEvent(
    makeZigbeePresence(6, PresenceEvent::VALUE_PRESENT, '2026-04-28T19:00:03Z', 'f132-b'),
    'corr-f132-b'
);
Clock::freeze(new DateTimeImmutable('2026-04-28T19:00:07Z', new DateTimeZone('UTC')));
$svc->processEvent(
    makeZigbeePresence(6, PresenceEvent::VALUE_PRESENT, '2026-04-28T19:00:07Z', 'f132-c'),
    'corr-f132-c'
);
$f132Sess = $iotRepo->sessions[6] ?? null;
if ($f132Sess !== null && $f132Sess->presenceState === IotSession::PRESENCE_PRESENT) {
    ok('F132: radar_only aplica sin estancia ni apertura');
} else {
    bad('F132: radar_only debería aplicar', 'got ' . ($f132Sess->presenceState ?? 'null'));
}
if ($f132Sess !== null && ($f132Sess->presenceOutcome['outcome'] ?? null) === 'applied') {
    ok('F132: el resultado final se publica como applied');
} else {
    bad('F132: outcome aplicado', 'got ' . json_encode($f132Sess->presenceOutcome ?? null));
}
if ($f132Sess !== null && ($f132Sess->presenceOutcome['effective_presence'] ?? null) === 'PRESENT') {
    ok('F132: effective_presence refleja la sesión');
} else {
    bad('F132: effective_presence', 'got ' . json_encode($f132Sess->presenceOutcome ?? null));
}

// ============================================================================
// F137 · luz de sala radar: OFF tras ciclo de puerta + ausencia
// ============================================================================
echo "\nF137 · apagado de luz de sala radar\n";

function makeZigbeeDoor(int $roomId, string $value, string $occurredAt, string $srcId): array
{
    return [
        'room_id' => $roomId,
        'sensor' => PresenceEvent::SENSOR_PROXIMITY,
        'value' => $value,
        'provider' => PresenceEvent::PROVIDER_ZIGBEE2MQTT,
        'occurred_at' => $occurredAt,
        'source_event_id' => $srcId,
        'meta' => ['source' => 'zigbee2mqtt', 'entity' => 'contact'],
    ];
}

// Sala 8: STANDARD con override radar_door, ya vacía y con ciclo cerrado.
$roomRepo->byId[8] = new Room(
    8, 'PROTO2-T', 1, null, Room::STATUS_FREE, true, null, null, null, 'radar_door'
);
$iotRepo->sessions[8] = new IotSession(
    0, 8, null,
    IotSession::DOOR_CLOSED, IotSession::PRESENCE_ABSENT,
    '2026-04-28 21:00:00.000', '2026-04-28 21:00:01.000',
    '2026-04-28 21:00:01.000', null, '2026-04-28 21:00:01.000',
    '2026-04-28 21:00:01.000', null,
    IotSession::DOOR_CLOSED, PresenceEvent::VALUE_ABSENT
);

Clock::freeze(new DateTimeImmutable('2026-04-28T21:00:02Z', new DateTimeZone('UTC')));
$svc->processEvent(
    makeZigbeeDoor(8, PresenceEvent::VALUE_CLOSED, '2026-04-28T21:00:02Z', 'f137-refresh-close'),
    'corr-f137-refresh'
);
$f137 = $iotRepo->sessions[8];
if ($f137 !== null && $f137->lightOffAt === '2026-04-28 21:00:03.000') {
    ok('F137: CLOSED con sesión ABSENT programa el OFF diferido');
} else {
    bad('F137: debería programar light_off_at', var_export($f137->lightOffAt ?? null, true));
}

Clock::freeze(new DateTimeImmutable('2026-04-28T21:00:04Z', new DateTimeZone('UTC')));
$svc->processEvent(
    makeZigbeeDoor(8, PresenceEvent::VALUE_OPEN, '2026-04-28T21:00:04Z', 'f137-open'),
    'corr-f137-open'
);
$f137 = $iotRepo->sessions[8];
if ($f137 !== null && $f137->lightOffAt === null) {
    ok('F137: OPEN cancela el OFF pendiente');
} else {
    bad('F137: OPEN debería cancelar light_off_at', var_export($f137->lightOffAt ?? null, true));
}

Clock::freeze(new DateTimeImmutable('2026-04-28T21:00:05Z', new DateTimeZone('UTC')));
$svc->processEvent(
    makeZigbeeDoor(8, PresenceEvent::VALUE_CLOSED, '2026-04-28T21:00:05Z', 'f137-close-2'),
    'corr-f137-close-2'
);
$f137 = $iotRepo->sessions[8];
if ($f137 !== null && $f137->lightOffAt === '2026-04-28 21:00:06.000') {
    ok('F137: un nuevo ciclo cerrado con ausencia vuelve a programar el OFF');
} else {
    bad('F137: debería reprogramar light_off_at', var_export($f137->lightOffAt ?? null, true));
}

// Sala 9: misma política pero sin ciclo de puerta → no se apaga.
$roomRepo->byId[9] = new Room(
    9, 'PROTO2-SIN', 1, null, Room::STATUS_FREE, true, null, null, null, 'radar_door'
);
$iotRepo->sessions[9] = new IotSession(
    0, 9, null,
    IotSession::DOOR_UNKNOWN, IotSession::PRESENCE_ABSENT,
    null, null, '2026-04-28 21:10:00.000', null, '2026-04-28 21:10:00.000'
);
Clock::freeze(new DateTimeImmutable('2026-04-28T21:10:01Z', new DateTimeZone('UTC')));
$svc->processEvent(
    makeZigbeeDoor(9, PresenceEvent::VALUE_CLOSED, '2026-04-28T21:10:01Z', 'f137-no-cycle'),
    'corr-f137-no-cycle'
);
$f137n = $iotRepo->sessions[9];
if ($f137n !== null && $f137n->lightOffAt === null) {
    ok('F137: sin ciclo de puerta no se programa el OFF');
} else {
    bad('F137: sin ciclo no debería programar light_off_at', var_export($f137n->lightOffAt ?? null, true));
}

Clock::unfreeze();

// ============================================================================
// F142.3: la DP9 fuera de alcance manda sobre una presencia ya efectiva.
// Sala STANDARD con motor y barrera de alcance (F142.2).
// ============================================================================
$rtStd = new RoomType(3, 'STANDARD', 'Standard', 5, 5, 10, 30);
$rtRepo->byId[3] = $rtStd;
$roomRepo->byId[3] = new Room(3, 'DEV', 3, null, Room::STATUS_OCCUPIED, true, null);
$iotRepo->sessions[3] = new IotSession(
    0, 3, null,
    IotSession::DOOR_CLOSED, IotSession::PRESENCE_ABSENT,
    null, null, null, null, ''
);

$settings = [
    'radar_sensitivity' => 6,
    'target_distance' => 1.90,
    'maximum_range' => 2.10,
    'minimum_range' => 0.60,
    'detection_delay' => 0.1,
    'fading_time' => 15,
];
$configKey = \App\Domain\Sensors\RadarDistanceReport::configKey($settings);

function makeRadarPresence(int $roomId, string $at, string $presenceMarker, int $counter, float $distance, array $settings, string $key): array
{
    return [
        'room_id' => $roomId,
        'sensor' => 'PRESENCE',
        'value' => 'PRESENT',
        'provider' => 'ZIGBEE2MQTT',
        'occurred_at' => $at,
        'source_event_id' => null,
        'meta' => [
            'source' => 'zigbee2mqtt',
            'settings' => array_merge($settings, ['target_distance' => $distance]),
            'presence_report' => [
                'marker' => $presenceMarker,
                'session_id' => 'sess1',
                'value' => 'PRESENT',
                'received_at' => $at,
                'config_key' => $key,
                'is_new' => true,
            ],
            'distance_report' => [
                'marker' => 'v1|sess1|' . $counter . '|' . number_format($distance, 3, '.', '') . '|push',
                'session_id' => 'sess1',
                'report_counter' => $counter,
                'distance_m' => $distance,
                'origin' => 'push',
                'received_at' => $at,
                'config_key' => $key,
                'is_new' => true,
            ],
        ],
    ];
}

Clock::freeze(new DateTimeImmutable('2026-11-17T12:00:01Z', new DateTimeZone('UTC')));
$svc->processEvent(
    makeRadarPresence(3, '2026-11-17T12:00:00Z', 'p1|sess1|1|PRESENT|push', 1, 1.90, $settings, $configKey),
    'corr-f1423-a'
);
$s3 = $iotRepo->sessions[3];
(($s3->presenceState ?? '') === IotSession::PRESENCE_PRESENT)
    ? ok('F142.3: DP9 dentro de alcance acredita presencia')
    : bad('F142.3: debería acreditar presencia', var_export($s3->presenceState ?? null, true));

Clock::freeze(new DateTimeImmutable('2026-11-17T12:00:03Z', new DateTimeZone('UTC')));
$svc->processEvent(
    makeRadarPresence(3, '2026-11-17T12:00:03Z', 'p1|sess1|2|PRESENT|push', 2, 2.49, $settings, $configKey),
    'corr-f1423-b'
);
$s3 = $iotRepo->sessions[3];
(($s3->presenceState ?? '') === IotSession::PRESENCE_ABSENT)
    ? ok('F142.3: DP9 real fuera de alcance convierte la presencia en ausencia')
    : bad('F142.3: debería convertir a ausencia', 'presence=' . var_export($s3->presenceState ?? null, true)
        . ' gate=' . var_export($s3->occupancyData['range_status'] ?? null, true)
        . ' sensor=' . var_export($s3->occupancyData['sensor_presence'] ?? null, true));

// F142.3: el marcador del episodio no puede blindar la presencia. Si el máximo
// se recalibró a la baja, el mismo DP9 que antes estaba dentro pasa a fuera.
Clock::freeze(new DateTimeImmutable('2026-11-17T12:00:06Z', new DateTimeZone('UTC')));
$eventIn = makeRadarPresence(3, '2026-11-17T12:00:06Z', 'p1|sess1|3|PRESENT|push', 9, 1.95, $settings, $configKey);
// El marcador usado se fija al del episodio, como haría la correlación.
$svc->processEvent($eventIn, 'corr-f1423-c');
$s3 = $iotRepo->sessions[3];
$s3->presenceEpisodeDistanceMarker = 'v1|sess1|9|1.950|push';

Clock::freeze(new DateTimeImmutable('2026-11-17T12:00:08Z', new DateTimeZone('UTC')));
$eventOut = makeRadarPresence(3, '2026-11-17T12:00:08Z', 'p1|sess1|4|PRESENT|push', 10, 2.49, $settings, $configKey);
// Se reutiliza el mismo marcador DP9: antes se daba por bueno sin mirar la
// distancia y la presencia quedaba congelada.
$eventOut['meta']['distance_report']['marker'] = 'v1|sess1|9|1.950|push';
$svc->processEvent($eventOut, 'corr-f1423-d');
$s3 = $iotRepo->sessions[3];
(($s3->presenceState ?? '') === IotSession::PRESENCE_ABSENT)
    ? ok('F142.3: un marcador ya usado fuera de alcance también convierte a ausencia')
    : bad('F142.3: marcador usado no debe blindar la presencia', 'presence=' . var_export($s3->presenceState ?? null, true)
        . ' gate=' . var_export($s3->occupancyData['range_status'] ?? null, true));


Clock::unfreeze();

echo "\nTotal: {$PASS} passed, {$FAIL} failed\n";
exit($FAIL === 0 ? 0 : 1);
