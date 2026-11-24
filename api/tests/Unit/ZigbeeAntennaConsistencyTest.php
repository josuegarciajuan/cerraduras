<?php
declare(strict_types=1);

/**
 * F153 — coherencia entre la BD y lo que la antena lista de verdad.
 *
 * Reproduce el incidente del 2026-11-24: el sensor de puerta de HOTEL1 estaba
 * asignado en la BD a `oficina-2` y la antena ya no lo tenía (`device_leave`).
 * Antes nadie lo detectaba; ahora sale como LEFT_NETWORK.
 *
 * No toca MQTT ni BD: se inyecta un listado de bridge falso.
 *
 * Run: php tests/Unit/ZigbeeAntennaConsistencyTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeeAntenna;
use App\Domain\Zigbee\ZigbeeAntennaConsistency;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ok  {$label}\n";
        return;
    }
    $fail++;
    echo "  FAIL {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

$tmp = sys_get_temp_dir() . '/f153-consistency-' . getmypid();
@mkdir($tmp . '/run', 0777, true);

// ── PDO falso: solo responde a `devices` ──────────────────────────────────
final class FakeStmtF153 extends PDOStatement
{
    /** @var list<array<string,mixed>> */
    public static array $rows = [];
    public function __construct() {}
    #[\ReturnTypeWillChange]
    public function execute(?array $params = null): bool { return true; }
    #[\ReturnTypeWillChange]
    public function fetchAll(int $mode = PDO::FETCH_BOTH, mixed ...$args): array { return self::$rows; }
    #[\ReturnTypeWillChange]
    public function fetchColumn(int $column = 0): mixed { return false; }
}

final class FakePdoF153 extends PDO
{
    public function __construct() {}
    #[\ReturnTypeWillChange]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        check('consulta de dispositivos por antena', str_contains($query, 'antenna_id = :a'));
        return new FakeStmtF153();
    }
}

$antenna = new ZigbeeAntenna([
    'id' => 11,
    'code' => 'oficina-2',
    'external_name' => 'Antena2 desarrollo',
    'enabled' => 1,
    'pipeline_profile' => 'dev2',
    'topic_prefix' => 'zigbee2mqtt',
    'ingress_status_file' => $tmp . '/run/zigbee-ingress-status-dev2.json',
]);

$now = gmdate('Y-m-d H:i:s');
$device = static fn (int $id, string $ieee, string $kind, ?string $seen, string $friendly): array => [
    'id' => $id,
    'kind' => $kind,
    'label' => $kind . ' ' . $id,
    'external_id' => $ieee,
    'last_seen_at' => $seen,
    'meta_friendly' => $friendly,
];

FakeStmtF153::$rows = [
    $device(1461, '0x983268fffe99107b', 'PROXIMITY', '2026-11-24 11:34:41', 'hotel1-zb-puerta'),
    $device(1339, '0xa4c1388a2b7269af', 'PRESENCE', $now, 'hotel1-zb-presencia'),
    $device(1651, '0xf044d3fffe5dada9', 'SWITCH', $now, 'hotel1-zb-luz'),
];

// Histórico: el sensor salió de la red 12 s después de que lo dieran por bueno.
file_put_contents($tmp . '/run/zigbee-bridge-events-dev2.jsonl', implode("\n", [
    json_encode(['ms' => 1795520075258, 'at' => '2026-11-24T11:34:35.258Z', 'type' => 'device_joined', 'ieee' => '0x983268fffe99107b', 'status' => null, 'friendly_name' => 'hotel1-zb-puerta']),
    json_encode(['ms' => 1795520093509, 'at' => '2026-11-24T11:34:53.509Z', 'type' => 'device_leave', 'ieee' => '0x983268fffe99107b', 'status' => null, 'friendly_name' => 'hotel1-zb-puerta']),
]) . "\n");

$bridgeDevices = [
    ['ieee_address' => '0xa4c1388a2b7269af', 'friendly_name' => 'hotel1-zb-presencia', 'type' => 'Router', 'interview_completed' => true, 'supported' => true],
    ['ieee_address' => '0xf044d3fffe5dada9', 'friendly_name' => 'hotel1-zb-luz', 'type' => 'EndDevice', 'interview_completed' => true, 'supported' => true],
    ['ieee_address' => '0xf044d3fffe5dada9', 'friendly_name' => 'duplicado-ignorado', 'type' => 'EndDevice', 'interview_completed' => true, 'supported' => true],
    ['ieee_address' => '0xffffffffffffffff', 'friendly_name' => 'ajeno', 'type' => 'EndDevice', 'interview_completed' => true, 'supported' => true],
    ['ieee_address' => '0x00000000c0ffee01', 'friendly_name' => 'coord', 'type' => 'Coordinator', 'interview_completed' => true, 'supported' => true],
];

$service = new ZigbeeAntennaConsistency(
    new FakePdoF153(),
    static fn (ZigbeeAntenna $a): array => $bridgeDevices,
    $tmp
);

$payload = $service->forAntenna($antenna);
$byIeee = [];
foreach ($payload['devices'] as $d) {
    $byIeee[$d['ieee']] = $d;
}

check('antena leída', $payload['reachable'] === true);
check('la antena no está OK', $payload['ok'] === false);
check('el sensor que salió no está en la antena', ($byIeee['0x983268fffe99107b']['in_antenna'] ?? true) === false);
check('el sensor que salió queda LEFT_NETWORK', ($byIeee['0x983268fffe99107b']['state'] ?? '') === ZigbeeAntennaConsistency::LEFT);
check('se registra la hora de salida', str_contains((string) ($byIeee['0x983268fffe99107b']['left_at'] ?? ''), '11:34:53'));
check('el radar está OK', ($byIeee['0xa4c1388a2b7269af']['state'] ?? '') === ZigbeeAntennaConsistency::OK);
check('la luz está OK', ($byIeee['0xf044d3fffe5dada9']['state'] ?? '') === ZigbeeAntennaConsistency::OK);
check('el coordinador no se cuenta', !isset($byIeee['0x00000000c0ffee01']));
check('un ajeno se marca EXTRA_IN_ANTENNA', ($byIeee['0xffffffffffffffff']['state'] ?? '') === ZigbeeAntennaConsistency::EXTRA);
check('hay un huérfano que reportar', count(ZigbeeAntennaConsistency::orphans($payload)) === 1);
check('el huérfano es el sensor de puerta', (ZigbeeAntennaConsistency::orphans($payload)[0]['ieee'] ?? '') === '0x983268fffe99107b');
check('hay aviso legible', $payload['warnings'] !== []);

// Sin `device_leave`: el dispositivo simplemente no está en la antena.
@unlink($tmp . '/run/zigbee-bridge-events-dev2.jsonl');
$payload2 = $service->forAntenna($antenna);
$sensor2 = null;
foreach ($payload2['devices'] as $d) {
    if ($d['ieee'] === '0x983268fffe99107b') {
        $sensor2 = $d;
    }
}
check('sin histórico queda MISSING_IN_ANTENNA', ($sensor2['state'] ?? '') === ZigbeeAntennaConsistency::MISSING);

// Antena ilegible: no se declara nada.
$broken = new ZigbeeAntennaConsistency(
    new FakePdoF153(),
    static function (ZigbeeAntenna $a): array { throw new RuntimeException('broker caído'); },
    $tmp
);
$payload3 = $broken->forAntenna($antenna);
check('antena ilegible no se declara incoherente', $payload3['ok'] === null && $payload3['reachable'] === false);
check('antena ilegible marca UNKNOWN', ($payload3['devices'][0]['state'] ?? '') === ZigbeeAntennaConsistency::UNKNOWN);
check('antena ilegible no genera huérfanos', ZigbeeAntennaConsistency::orphans($payload3) === []);

// Entrevista pendiente y modelo no soportado.
$bridgeBad = [
    ['ieee_address' => '0x983268fffe99107b', 'friendly_name' => 'hotel1-zb-puerta', 'type' => 'EndDevice', 'interview_completed' => false, 'supported' => true],
    ['ieee_address' => '0xa4c1388a2b7269af', 'friendly_name' => 'hotel1-zb-presencia', 'type' => 'Router', 'interview_completed' => true, 'supported' => false],
    ['ieee_address' => '0xf044d3fffe5dada9', 'friendly_name' => 'hotel1-zb-luz', 'type' => 'EndDevice', 'interview_completed' => true, 'supported' => true],
];
$serviceBad = new ZigbeeAntennaConsistency(
    new FakePdoF153(),
    static fn (ZigbeeAntenna $a): array => $bridgeBad,
    $tmp
);
$payload4 = $serviceBad->forAntenna($antenna);
$states = [];
foreach ($payload4['devices'] as $d) {
    $states[$d['ieee']] = $d['state'];
}
check('entrevista pendiente detectada', ($states['0x983268fffe99107b'] ?? '') === ZigbeeAntennaConsistency::INTERVIEW);
check('modelo no soportado detectado', ($states['0xa4c1388a2b7269af'] ?? '') === ZigbeeAntennaConsistency::UNSUPPORTED);

// Caché: se lee sin tocar el bridge (la escribe el worker de transferencias).
@mkdir($tmp . '/run/zigbee-consistency', 0777, true);
file_put_contents($tmp . '/run/zigbee-consistency/antenna-11.json', json_encode([
    'antenna' => ['id' => 11, 'code' => 'oficina-2', 'external_name' => 'Antena2 desarrollo'],
    'reachable' => true,
    'ok' => false,
    'checked_at' => '2026-11-24T12:00:00Z',
    'counts' => ['LEFT_NETWORK' => 1],
    'warnings' => ['sensor perdido'],
    'devices' => [],
]));
$cached = $serviceBad->cachedForAntenna($antenna);
check('la caché se lee', ($cached['cached'] ?? false) === true && ($cached['ok'] ?? null) === false);
check('la caché trae su marca de tiempo', ($cached['checked_at'] ?? '') === '2026-11-24T12:00:00Z');
$empty = (new ZigbeeAntennaConsistency(new FakePdoF153(), null, $tmp))->cachedForAntenna(
    new ZigbeeAntenna(['id' => 99, 'code' => 'otra', 'external_name' => 'Otra'])
);
check('sin caché no se inventa un estado', array_key_exists('ok', $empty) && $empty['ok'] === null);

array_map('unlink', glob($tmp . '/run/zigbee-consistency/*') ?: []);
@rmdir($tmp . '/run/zigbee-consistency');
array_map('unlink', glob($tmp . '/run/*') ?: []);
@rmdir($tmp . '/run');
@rmdir($tmp);

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
