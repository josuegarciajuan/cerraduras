<?php
declare(strict_types=1);

/**
 * F147.1 — radar en banco (staging).
 *
 * Un radar dado de alta y vinculado a su antena pero todavía no instalado no
 * gobierna la ocupación: sus tramas de presencia se descartan antes de tocar
 * `IotSessionService` (sesión, luz, visitas y ocupaciones).
 *
 * Run:
 *   php tests/Unit/RadarStagingIngestTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Devices\Device;
use App\Domain\Devices\DeviceRepositoryInterface;
use App\Domain\Presence\IotSessionService;
use App\Domain\Presence\PresenceEvent;
use App\Infrastructure\Gateways\Sensor\ZigbeeMqttEventProcessor;

$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg, string $detail = ''): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function check(string $label, bool $ok, string $detail = ''): void
{
    $ok ? pass($label) : fail($label, $detail);
}

final class FakeRepoForStaging implements DeviceRepositoryInterface
{
    /** @var array<string,Device> */
    public array $devices = [];
    /** @var list<int> */
    public array $lastSeen = [];

    public function listForRoom(int $roomId): array { return []; }
    public function findAll(): array { return array_values($this->devices); }
    public function findById(int $id): ?Device { return null; }
    public function findForRoomKind(int $roomId, string $kind): ?Device { return null; }
    public function findByPackAndKind(int $packId, string $kind): array { return []; }
    public function findOneByPackAndKind(int $packId, string $kind): ?Device { return null; }
    public function findByKindAndExternalId(string $kind, string $externalId): ?Device { return null; }
    public function findByExternalId(string $externalId): ?Device { return $this->devices[$externalId] ?? null; }
    public function insert(int $packId, string $kind, string $externalId, ?string $label, ?int $apiClientId, ?array $meta): int { return 0; }
    public function update(int $id, array $fields): int { return 0; }
    public function delete(int $id): int { return 0; }
    public function markIdentified(string $externalId, bool $state): ?Device { return null; }
    public function findIdentified(): array { return []; }
    public function updateLastSeen(int $deviceId): void { $this->lastSeen[] = $deviceId; }
    public function updateOnlineState(int $deviceId, bool $online): void {}
    public function touchPackKind(int $packId, string $kind): int { return 0; }
    public function resolveRoomId(int $deviceId): ?int { return 12; }
    public function updateBattery(int $deviceId, ?int $pct): void {}
}

$ieee = '0xa4c13886eb830efc';
$repo = new FakeRepoForStaging();
$repo->devices[$ieee] = new Device(
    1638,
    532,
    Device::KIND_PRESENCE,
    $ieee,
    'Radar · PROTO2',
    null,
    ['staging' => true, 'mqtt_profile' => 'dev'],
    100,
    false,
    null,
    null,
    Device::TRANSPORT_ZIGBEE2MQTT
);

// Sin constructor: si el procesador tocara la sesión, el test fallaría.
$iot = (new ReflectionClass(IotSessionService::class))->newInstanceWithoutConstructor();
$processor = new ZigbeeMqttEventProcessor($repo, $iot);

echo "Radar en banco (F147.1)\n";
echo str_repeat('=', 60) . "\n\n";

$event = [
    'provider' => PresenceEvent::PROVIDER_ZIGBEE2MQTT,
    'device_external_id' => $ieee,
    'sensor' => PresenceEvent::SENSOR_PRESENCE,
    'value' => 'PRESENT',
    'occurred_at' => '2026-11-18T11:28:40.000Z',
    'source_event_id' => 'staging-1',
    'meta' => ['presence_report' => ['is_new' => true]],
];

$result = $processor->process($event, 'corr-staging-1');
check('descarta la trama con motivo staging_device', ($result['status'] ?? '') === 'discarded'
    && ($result['reason'] ?? '') === 'staging_device', json_encode($result));
check('no escribe last_seen ni toca la sesión', $repo->lastSeen === [], json_encode($repo->lastSeen));

$event['value'] = 'ABSENT';
$result = $processor->process($event, 'corr-staging-2');
check('también descarta ABSENT', ($result['reason'] ?? '') === 'staging_device', json_encode($result));

// Un dispositivo sin la marca no entra por la rama de banco: con la sesión sin
// construir debe fallar al intentar gobernar la ocupación.
$plainIeee = '0xa4c1380000000001';
$repo->devices[$plainIeee] = new Device(
    1639,
    532,
    Device::KIND_PRESENCE,
    $plainIeee,
    'Radar activo',
    null,
    ['staging' => false],
    100,
    false,
    null,
    null,
    Device::TRANSPORT_ZIGBEE2MQTT
);
$plainEvent = [
    'provider' => PresenceEvent::PROVIDER_ZIGBEE2MQTT,
    'device_external_id' => $plainIeee,
    'sensor' => PresenceEvent::SENSOR_PRESENCE,
    'value' => 'PRESENT',
    'occurred_at' => '2026-11-18T11:29:00.000Z',
    'source_event_id' => 'staging-3',
    'meta' => ['presence_report' => ['is_new' => true]],
];
$reachedDomain = false;
try {
    $processor->process($plainEvent, 'corr-staging-3');
} catch (Throwable $e) {
    $reachedDomain = true;
}
check('sin la marca sigue el flujo normal de dominio', $reachedDomain);

$transfer = file_get_contents(__DIR__ . '/../../src/Domain/Zigbee/ZigbeePackTransferService.php') ?: '';
check('la adopción en la antena destino retira el modo banco',
    str_contains($transfer, "unset(\$meta['staging']);"));

echo "\n";
echo str_repeat('-', 60) . "\n";
echo "Resultado: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
