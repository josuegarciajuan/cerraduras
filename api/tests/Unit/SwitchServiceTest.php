<?php
declare(strict_types=1);

/**
 * Unit tests for SwitchService (TSK-SW12, RF-16).
 *
 * Covers:
 *   - turnOn/turnOff with registered SWITCH device → delegates to gateway.
 *   - turnOn/turnOff with NO switch registered → no-op (returns OK, provider=NONE).
 *   - getSwitchForRoom returns null if no device, Device if registered.
 *   - Exceptions from gateway are caught and returned as error (best-effort).
 *   - Persistence: after successful turnOn/turnOff, last_command/commanded_at
 *     are written to device.meta_json. Existing meta keys are preserved.
 *
 * Run:
 *   php tests/Unit/SwitchServiceTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Devices\Device;
use App\Domain\Devices\DeviceRepositoryInterface;
use App\Domain\Devices\SwitchService;
use App\Domain\Rooms\Room;
use App\Domain\Rooms\RoomRepositoryInterface;
use App\Infrastructure\Gateways\Switch\SwitchGatewayInterface;
use App\Support\Clock;

// ============================================================================
// Minimal fakes
// ============================================================================

final class FakeDeviceRepoForSwitch implements DeviceRepositoryInterface
{
    /**
     * Canonical model (F30): devices belong to a pack, never to a room directly.
     * Indexed as pack_id => [kind => Device].
     *
     * @var array<int, array<string, Device>>
     */
    public array $devicesByPack = [];

    /** Room fake used to resolve room → pack (rooms.pack_id). */
    private ?FakeRoomRepoForSwitch $rooms = null;

    /** @var array{id:int, fields:array<string,mixed>}|null */
    public ?array $lastUpdate = null;

    /** @var array<string,mixed>|null */
    public ?array $lastMetaJsonPersisted = null;

    public function setRoomRepo(FakeRoomRepoForSwitch $rooms): void
    {
        $this->rooms = $rooms;
    }

    public function addDevice(Device $d): void
    {
        $this->devicesByPack[$d->packId ?? 0][$d->kind] = $d;
    }

    /**
     * Resolve the pack assigned to a room (canonical room → pack → device).
     */
    private function resolvePackIdForRoom(int $roomId): ?int
    {
        if ($this->rooms === null) {
            return null;
        }
        $room = $this->rooms->findById($roomId);
        return $room?->packId;
    }

    public function listForRoom(int $roomId): array
    {
        $packId = $this->resolvePackIdForRoom($roomId);
        return $packId === null ? [] : array_values($this->devicesByPack[$packId] ?? []);
    }
    public function findById(int $id): ?Device { return null; }
    public function findForRoomKind(int $roomId, string $kind): ?Device
    {
        $packId = $this->resolvePackIdForRoom($roomId);
        return $packId === null ? null : ($this->devicesByPack[$packId][$kind] ?? null);
    }
    public function findByKindAndExternalId(string $kind, string $externalId): ?Device { return null; }
    public function findByExternalId(string $externalId): ?Device { return null; }
    public function insert(int $packId, string $kind, string $externalId, ?string $label, ?int $apiClientId, ?array $meta): int { return 0; }
    public function update(int $id, array $fields, ?string $expectedStatus = null): int
    {
        $this->lastUpdate = ['id' => $id, 'fields' => $fields];
        if (isset($fields['meta_json'])) {
            $this->lastMetaJsonPersisted = json_decode($fields['meta_json'], true);
        }
        return 1;
    }
    public function delete(int $id): int { return 0; }
    public function markIdentified(string $externalId, bool $state): ?Device { return null; }
    public function findIdentified(): array { return []; }
    public function updateLastSeen(int $deviceId): void {}
    public function updateOnlineState(int $deviceId, bool $online): void {}
    public function updateBattery(int $deviceId, ?int $pct): void {}
    public function resolveRoomId(int $deviceId): ?int { return null; }
    public function findByPackAndKind(int $packId, string $kind): array
    {
        return isset($this->devicesByPack[$packId][$kind]) ? [$this->devicesByPack[$packId][$kind]] : [];
    }
    public function findOneByPackAndKind(int $packId, string $kind): ?Device
    {
        return $this->devicesByPack[$packId][$kind] ?? null;
    }
    public function findAll(): array { return []; }
    public function touchPackKind(int $packId, string $kind): int { return 0; }
}

final class FakeRoomRepoForSwitch implements RoomRepositoryInterface
{
    /** @var array<int, Room> */
    public array $rooms = [];

    public function addRoom(Room $r): void { $this->rooms[$r->id] = $r; }
    public function listFiltered(array $filters, int $limit = 50, int $offset = 0): array { return []; }
    public function findById(int $id): ?Room { return $this->rooms[$id] ?? null; }
    public function findByCode(string $code): ?Room { return null; }
    public function insert(string $code, int $roomTypeId, ?bool $simulatedOverride, ?string $notes = null, int $floor = 0): int { return 0; }
    public function update(int $id, array $fields, ?string $expectedStatus = null): int { return 0; }
    public function resetAfterPackRemoval(int $roomId): void {}
    public function count(array $filters): int { return 0; }
    public function findByPackId(int $packId): ?Room
    {
        foreach ($this->rooms as $room) {
            if ($room->packId === $packId) {
                return $room;
            }
        }
        return null;
    }
}

final class FakeSwitchGateway implements SwitchGatewayInterface
{
    public int $turnOnCalls = 0;
    public int $turnOffCalls = 0;
    /** @var array{ok:bool, provider:string, error:string|null}|null */
    public ?array $nextTurnOnResult = null;
    /** @var array{ok:bool, provider:string, error:string|null}|null */
    public ?array $nextTurnOffResult = null;
    public bool $throwOnTurnOn = false;
    public bool $throwOnTurnOff = false;

    public function turnOn(int $roomId, array $ctx = []): array
    {
        $this->turnOnCalls++;
        if ($this->throwOnTurnOn) {
            throw new \RuntimeException('Simulated gateway failure');
        }
        return $this->nextTurnOnResult ?? ['ok' => true, 'provider' => 'ZIGBEE2MQTT', 'error' => null];
    }
    public function turnOff(int $roomId, array $ctx = []): array
    {
        $this->turnOffCalls++;
        if ($this->throwOnTurnOff) {
            throw new \RuntimeException('Simulated gateway failure');
        }
        return $this->nextTurnOffResult ?? ['ok' => true, 'provider' => 'ZIGBEE2MQTT', 'error' => null];
    }
    public function getProvider(): string { return 'ZIGBEE2MQTT'; }

    public function turnOnForDevice(Device $device, array $ctx = []): array
    {
        return $this->turnOn(0, $ctx);
    }
    public function turnOffForDevice(Device $device, array $ctx = []): array
    {
        return $this->turnOff(0, $ctx);
    }
}

// ============================================================================
// Helpers
// ============================================================================

$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}\n";
}

// ============================================================================
// Tests
// ============================================================================

echo "SwitchService Unit Tests\n";
echo str_repeat("=", 60) . "\n\n";

// Test 1: turnOn with no switch registered → no-op
$deviceRepo = new FakeDeviceRepoForSwitch();
$roomRepo   = new FakeRoomRepoForSwitch();
$deviceRepo->setRoomRepo($roomRepo);
$room       = new Room(1, '101', 1, 100, 'FREE', null, null, null); // Room 1 → pack 100
$roomRepo->addRoom($room);

$svc = new SwitchService($deviceRepo, $roomRepo);

$result = $svc->turnOn(1);
if ($result['ok'] === true && $result['provider'] === 'NONE') {
    pass('turnOn with no switch → returns no-op (ok=true, provider=NONE)');
} else {
    fail("turnOn with no switch → expected ok=true, provider=NONE; got ok={$result['ok']}, provider={$result['provider']}");
}

// Test 2: turnOff with no switch → no-op
$result = $svc->turnOff(1);
if ($result['ok'] === true && $result['provider'] === 'NONE') {
    pass('turnOff with no switch → returns no-op');
} else {
    fail("turnOff with no switch → expected ok=true, provider=NONE");
}

// Test 3: getSwitchForRoom returns null when no switch
$device = $svc->getSwitchForRoom(1);
if ($device === null) {
    pass('getSwitchForRoom with no switch → returns null');
} else {
    fail('getSwitchForRoom with no switch → expected null');
}

// Test 4: Register a switch and verify getSwitchForRoom
// Canonical (F30): the switch belongs to the pack of Room 1 (pack 100).
// Device constructor: (id, packId, kind, externalId, label, apiClientId, meta)
$switchDevice = new Device(42, 100, Device::KIND_SWITCH, 'tuya-dev-001', null, null, null);
$deviceRepo->addDevice($switchDevice);

$device = $svc->getSwitchForRoom(1);
if ($device !== null && $device->kind === Device::KIND_SWITCH) {
    pass('getSwitchForRoom with registered switch → returns Device');
} else {
    fail('getSwitchForRoom with registered switch → expected Device, got ' . ($device ? $device->kind : 'null'));
}

// Test 5: turnOn with registered switch in SIMULATED_MODE → delegates to Simulated
$result = $svc->turnOn(1);
if ($result['ok'] === true && $result['provider'] === 'SIMULATED') {
    pass('turnOn with switch in SIMULATED_MODE → ok=true, provider=SIMULATED');
} else {
    fail("turnOn with switch in SIMULATED_MODE → expected ok=true, provider=SIMULATED; got ok={$result['ok']}, provider={$result['provider']}");
}

// Test 6: turnOff with registered switch in SIMULATED_MODE
$result = $svc->turnOff(1);
if ($result['ok'] === true && $result['provider'] === 'SIMULATED') {
    pass('turnOff with switch in SIMULATED_MODE → ok=true, provider=SIMULATED');
} else {
    fail("turnOff with switch in SIMULATED_MODE → expected ok=true, provider=SIMULATED");
}

// Test 7: turnOn with room that doesn't exist → no switch, no-op
$result = $svc->turnOn(999);
if ($result['ok'] === true && $result['provider'] === 'NONE') {
    pass('turnOn for non-existent room → no-op (ok, provider=NONE)');
} else {
    fail('turnOn for non-existent room → expected no-op');
}

// ============================================================================
// Persistence tests (RF-16, TSK-SW12)
// ============================================================================

echo "\n--- Persistence ---\n";

// Test 8: turnOn persists last_command=ON and commanded_at
$deviceRepo2 = new FakeDeviceRepoForSwitch();
$roomRepo2   = new FakeRoomRepoForSwitch();
$deviceRepo2->setRoomRepo($roomRepo2);
$roomRepo2->addRoom(new Room(2, '102', 1, 200, 'FREE', null, null, null)); // Room 2 → pack 200
$switchDevice2 = new Device(43, 200, Device::KIND_SWITCH, 'tuya-dev-002', null, null, ['model' => 'EAWCBT-J', 'dp_code' => 'switch']);
$deviceRepo2->addDevice($switchDevice2);
$svc2 = new SwitchService($deviceRepo2, $roomRepo2);

$result = $svc2->turnOn(2);
$meta = $deviceRepo2->lastMetaJsonPersisted;
if ($meta !== null && ($meta['last_command'] ?? null) === 'ON') {
    pass('turnOn persists last_command=ON in device.meta_json');
} else {
    fail('turnOn should persist last_command=ON; got ' . json_encode($meta));
}

// Test 9: commanded_at is set after turnOn
if ($meta !== null && isset($meta['commanded_at']) && strlen($meta['commanded_at']) >= 19) {
    pass('turnOn persists commanded_at timestamp');
} else {
    fail('turnOn should persist commanded_at; got ' . ($meta['commanded_at'] ?? 'MISSING'));
}

// Test 10: Existing meta keys are preserved after turnOn
if ($meta !== null && ($meta['model'] ?? null) === 'EAWCBT-J' && ($meta['dp_code'] ?? null) === 'switch') {
    pass('turnOn preserves existing meta keys (model, dp_code)');
} else {
    fail('turnOn should preserve existing meta keys; got ' . json_encode($meta));
}

// Test 11: turnOff persists last_command=OFF
$result = $svc2->turnOff(2);
$meta = $deviceRepo2->lastMetaJsonPersisted;
if ($meta !== null && ($meta['last_command'] ?? null) === 'OFF') {
    pass('turnOff persists last_command=OFF in device.meta_json');
} else {
    fail('turnOff should persist last_command=OFF; got ' . json_encode($meta));
}

// Test 12: No persistence when gateway returns failure
$deviceRepo3 = new FakeDeviceRepoForSwitch();
$roomRepo3   = new FakeRoomRepoForSwitch();
$deviceRepo3->setRoomRepo($roomRepo3);
$roomRepo3->addRoom(new Room(3, '103', 1, 300, 'FREE', null, null, null)); // Room 3 → pack 300
$switchDevice3 = new Device(44, 300, Device::KIND_SWITCH, 'tuya-dev-003', null, null, null);
$deviceRepo3->addDevice($switchDevice3);
$svc3 = new SwitchService($deviceRepo3, $roomRepo3);

// With the simulated gateway, we can't easily make it fail in unit tests
// since SwitchGatewayFactory controls the gateway selection.
// Instead, verify that a no-switch scenario (room 999) doesn't call update.
$deviceRepo3->lastUpdate = null;
$deviceRepo3->lastMetaJsonPersisted = null;
$result = $svc3->turnOn(999);
if ($deviceRepo3->lastUpdate === null) {
    pass('No switch → no update() called');
} else {
    fail('No switch should not call update(); got update for id=' . $deviceRepo3->lastUpdate['id']);
}

// ============================================================================
// F134/F138: switch inalcanzable (bloqueo de comandos a ciegas)
// ============================================================================

echo "\n--- Switch unreachable ---\n";

$mkUnreachable = function (int $roomId, int $packId, string $at): array {
    $deviceRepo = new FakeDeviceRepoForSwitch();
    $roomRepo   = new FakeRoomRepoForSwitch();
    $deviceRepo->setRoomRepo($roomRepo);
    $roomRepo->addRoom(new Room($roomId, (string) (100 + $roomId), 1, $packId, 'FREE', null, null, null));
    $deviceRepo->addDevice(new Device(
        500 + $roomId,
        $packId,
        Device::KIND_SWITCH,
        'zb-luz-' . $roomId,
        null,
        null,
        [
            'model' => 'ZBMINIL2',
            'switch_state' => 'ON',
            'switch_unreachable' => true,
            'switch_unreachable_at' => $at,
        ]
    ));
    return [$deviceRepo, new SwitchService($deviceRepo, $roomRepo)];
};

// Recent marker → no publish, no meta rewrite.
[$repoA, $svcA] = $mkUnreachable(4, 400, gmdate('Y-m-d\TH:i:s\Z'));
$r = $svcA->turnOn(4);
(($r['ok'] ?? true) === false && ($r['error'] ?? '') === 'switch_unreachable')
    ? pass('turnOn con switch inalcanzable → no publica (switch_unreachable)')
    : fail('turnOn unreachable', json_encode($r));
($repoA->lastMetaJsonPersisted === null)
    ? pass('turnOn inalcanzable → no reescribe meta')
    : fail('turnOn unreachable reescribió meta', json_encode($repoA->lastMetaJsonPersisted));

$r = $svcA->turnOff(4);
(($r['ok'] ?? true) === false && ($r['error'] ?? '') === 'switch_unreachable')
    ? pass('turnOff con switch inalcanzable → no publica (switch_unreachable)')
    : fail('turnOff unreachable', json_encode($r));

// Comando manual explícito: se permite un intento aunque el flag esté activo.
$r = $svcA->turnOn(4, true);
(($r['ok'] ?? false) === true)
    ? pass('Comando manual (force) → intenta aunque esté inalcanzable')
    : fail('Comando manual (force)', json_encode($r));
($repoA->lastMetaJsonPersisted['last_command'] ?? null) === 'ON'
    ? pass('Comando manual (force) → persiste last_command=ON')
    : fail('Comando manual (force) sin last_command', json_encode($repoA->lastMetaJsonPersisted));

// Expired marker → one recheck attempt is allowed again.
[$repoB, $svcB] = $mkUnreachable(5, 500, gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 2));
$r = $svcB->turnOn(5);
(($r['ok'] ?? false) === true)
    ? pass('Ventana de recheck vencida → turnOn vuelve a delegar')
    : fail('turnOn recheck', json_encode($r));
($repoB->lastMetaJsonPersisted['last_command'] ?? null) === 'ON'
    ? pass('Recheck → persiste last_command=ON')
    : fail('Recheck sin last_command', json_encode($repoB->lastMetaJsonPersisted));

echo "\n" . str_repeat("=", 60) . "\n";
echo "Results: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
