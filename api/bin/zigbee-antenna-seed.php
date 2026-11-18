<?php
declare(strict_types=1);

/**
 * bin/zigbee-antenna-seed.php — F147
 *
 * Alta idempotente de los dos servidores y las dos antenas existentes, y
 * asignación inicial de packs/dispositivos Zigbee. No toca `.env`, no reinicia
 * servicios y no reasigna nada que ya tenga antena (un traslado posterior no se
 * deshace al repetir el seed).
 *
 * Uso:
 *   php bin/zigbee-antenna-seed.php --apply
 *   php bin/zigbee-antenna-seed.php --apply --no-runtime
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeeAntennaRepository;
use App\Domain\Zigbee\ZigbeeServerRepository;
use App\Infrastructure\Db\PdoFactory;
use App\Infrastructure\Zigbee\AntennaPipeline;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$apply = false;
$writeRuntime = true;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif ($arg === '--dry-run') {
        $apply = false;
    } elseif ($arg === '--no-runtime') {
        $writeRuntime = false;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/zigbee-antenna-seed.php [--apply] [--no-runtime]\n";
        exit(0);
    }
}

$log = static fn (string $m) => print("[zigbee-antenna-seed] {$m}\n");

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    $log('ERROR: no se pudo conectar a la base de datos: ' . $e->getMessage());
    exit(1);
}

$servers = new ZigbeeServerRepository($pdo);
$antennas = new ZigbeeAntennaRepository($pdo);

$serverSpecs = [
    [
        'code' => 'hotel',
        'name' => 'Servidor Zigbee hotel',
        'description' => 'Servidor del hotel con Dongle-M por Ethernet, Zigbee2MQTT y Mosquitto; túnel inverso al VPS.',
        'address' => '127.0.0.1',
        'access_command' => 'ssh -i /root/.ssh/id_ed25519_cerraduras -p 2222 lock@127.0.0.1',
        'environment' => 'production',
        'enabled' => true,
        'notes' => 'Zigbee2MQTT 2.14.2; Mosquitto 1883 en el hotel, 1884 en el VPS; UI 8082 por túnel.',
    ],
    [
        'code' => 'oficina',
        'name' => 'Servidor Zigbee oficina',
        'description' => 'Servidor de desarrollo en el nodo oficina; Zigbee2MQTT aislado y túnel al VPS.',
        'address' => '100.117.92.74',
        'access_command' => 'ssh root@100.117.92.74',
        'environment' => 'development',
        'enabled' => true,
        'notes' => 'Coordinador 172.16.51.251:6638; Mosquitto 1885; túnel 1886. Solo pruebas.',
    ],
];

$serverIds = [];
foreach ($serverSpecs as $spec) {
    $existing = $servers->findByCode($spec['code']);
    if ($existing !== null) {
        $serverIds[$spec['code']] = $existing->id;
        $log('servidor ' . $spec['code'] . ': existe (id ' . $existing->id . ')');
        continue;
    }
    $log('servidor ' . $spec['code'] . ': ' . ($apply ? 'crear' : 'crear (dry-run)'));
    if ($apply) {
        $serverIds[$spec['code']] = $servers->insert($spec);
    }
}

$prodPassword = (string) (Config::get('ZIGBEE_MQTT_PASSWORD_FILE', 'run/zigbee-mqtt.pass') ?? 'run/zigbee-mqtt.pass');
$prodPort = (int) (Config::get('ZIGBEE_MQTT_PORT', '1884') ?? 1884);
$prodUser = (string) (Config::get('ZIGBEE_MQTT_USERNAME', 'zigbee2mqtt') ?? 'zigbee2mqtt');
$prodMap = (string) (Config::get('ZIGBEE_MQTT_MAP_FILE', 'config/zigbee2mqtt-devices.json') ?? 'config/zigbee2mqtt-devices.json');
$prodSpool = (string) (Config::get('ZIGBEE_SPOOL_DIR', 'run/zigbee-spool') ?? 'run/zigbee-spool');
$prodIngressStatus = (string) (Config::get('ZIGBEE_INGRESS_STATUS_FILE', 'run/zigbee-ingress-status.json') ?? 'run/zigbee-ingress-status.json');
$prodSpoolStatus = (string) (Config::get('ZIGBEE_SPOOL_STATUS_FILE', 'run/zigbee-spool-status.json') ?? 'run/zigbee-spool-status.json');

$antennaSpecs = [
    [
        'code' => 'hotel-1',
        'external_name' => 'Antena hotel · principal',
        'description' => 'Coordinador del hotel; alimenta el pack PROTO2 y los packs que se instalen allí.',
        'server_code' => 'hotel',
        'enabled' => true,
        'pipeline_profile' => 'prod',
        'topic_prefix' => 'zigbee2mqtt',
        'mqtt_host' => '127.0.0.1',
        'mqtt_port' => $prodPort,
        'mqtt_username' => $prodUser,
        'password_file' => $prodPassword,
        'map_file' => $prodMap,
        'spool_dir' => $prodSpool,
        'ingress_status_file' => $prodIngressStatus,
        'spool_status_file' => $prodSpoolStatus,
        'ingress_unit' => 'cerraduras-zigbee-ingress',
        'spool_unit' => 'cerraduras-zigbee-spool',
        'coordinator_ieee' => '0xf044d3fffe487a3c',
        'channel' => 11,
        'pan_id' => 41322,
        'z2m_version' => '2.14.2',
        'notes' => 'Antena de producción del hotel.',
    ],
    [
        'code' => 'oficina-1',
        'external_name' => 'Antena oficina · desarrollo',
        'description' => 'Coordinador del banco de pruebas; los packs se emparejan aquí antes de viajar.',
        'server_code' => 'oficina',
        'enabled' => true,
        'pipeline_profile' => 'dev',
        'topic_prefix' => 'zigbee2mqtt',
        'mqtt_host' => '127.0.0.1',
        'mqtt_port' => 1886,
        'mqtt_username' => 'zigbee2mqtt-dev',
        'password_file' => '/etc/cerraduras/zigbee-dev-mqtt.pass',
        'map_file' => '/etc/cerraduras/zigbee-dev-map.json',
        'spool_dir' => 'run/zigbee-spool-dev',
        'ingress_status_file' => 'run/zigbee-ingress-status-dev.json',
        'spool_status_file' => 'run/zigbee-spool-status-dev.json',
        'ingress_unit' => 'cerraduras-zigbee-ingress-dev',
        'spool_unit' => 'cerraduras-zigbee-spool-dev',
        'coordinator_ieee' => '0xf044d3fffe47dae4',
        'channel' => 11,
        'pan_id' => 30856,
        'z2m_version' => '2.14.2',
        'notes' => 'Antena de desarrollo de la oficina.',
    ],
    [
        'code' => 'oficina-2',
        'external_name' => 'Antena2 desarrollo',
        'description' => 'Segundo coordinador del banco de oficina, aislado del anterior.',
        'server_code' => 'oficina',
        'enabled' => true,
        'pipeline_profile' => 'dev2',
        'topic_prefix' => 'zigbee2mqtt',
        'mqtt_host' => '127.0.0.1',
        'mqtt_port' => 1887,
        'mqtt_username' => 'zigbee2mqtt-dev2',
        'password_file' => '/etc/cerraduras/zigbee-dev2-mqtt.pass',
        'map_file' => '/etc/cerraduras/zigbee-oficina-2-map.json',
        'spool_dir' => 'run/zigbee-spool-dev2',
        'ingress_status_file' => 'run/zigbee-ingress-status-dev2.json',
        'spool_status_file' => 'run/zigbee-spool-status-dev2.json',
        'ingress_unit' => 'cerraduras-zigbee-ingress@dev2',
        'spool_unit' => 'cerraduras-zigbee-spool@dev2',
        'coordinator_ieee' => null,
        'channel' => null,
        'pan_id' => null,
        'z2m_version' => '2.14.2',
        'notes' => 'Segundo banco de desarrollo; canal propio y broker aislado en 1887.',
    ],
];

$antennaIds = [];
foreach ($antennaSpecs as $spec) {
    $serverCode = $spec['server_code'];
    unset($spec['server_code']);
    $existing = $antennas->findByCode($spec['code']);
    if ($existing !== null) {
        $antennaIds[$spec['code']] = $existing->id;
        $log('antena ' . $spec['code'] . ': existe (id ' . $existing->id . ')');
        continue;
    }
    if (!$apply) {
        $log('antena ' . $spec['code'] . ': crear (dry-run)');
        continue;
    }
    $serverId = $serverIds[$serverCode] ?? null;
    if ($serverId === null) {
        $log('ERROR: servidor ' . $serverCode . ' no disponible para la antena ' . $spec['code']);
        exit(1);
    }
    $spec['server_id'] = $serverId;
    $id = $antennas->insert($spec);
    $antennas->update($id, ['config_applied_at' => gmdate('Y-m-d H:i:s.v')]);
    $antennaIds[$spec['code']] = $id;
    $log('antena ' . $spec['code'] . ': creada (id ' . $id . ')');
}

if (!$apply) {
    $log('dry-run: no se escribe nada. Usa --apply.');
    exit(0);
}

// Asignación inicial de packs. Solo si aún no tienen antena.
$packDefaults = [
    'PACK_ZIGBEE' => 'hotel-1',
    'DEVELOPMENT' => 'oficina-1',
    'HOTEL1' => 'oficina-1',
    'HOTEL2' => 'oficina-1',
    'HOTEL3' => 'oficina-1',
    'HOTEL4' => 'oficina-1',
];
$stmt = $pdo->prepare('SELECT id FROM device_packs WHERE code = :c LIMIT 1');
$assignPack = $pdo->prepare('UPDATE device_packs SET antenna_id = :a WHERE id = :id AND antenna_id IS NULL');
foreach ($packDefaults as $packCode => $antennaCode) {
    $stmt->execute([':c' => $packCode]);
    $packId = $stmt->fetchColumn();
    $antennaId = $antennaIds[$antennaCode] ?? null;
    if ($packId === false || $antennaId === null) {
        continue;
    }
    $assignPack->execute([':a' => $antennaId, ':id' => (int) $packId]);
    if ($assignPack->rowCount() > 0) {
        $log('pack ' . $packCode . ' → ' . $antennaCode);
    }
}

// Dispositivos Zigbee: por perfil actual y solo si no tienen antena.
$hotelId = $antennaIds['hotel-1'] ?? null;
$officeId = $antennaIds['oficina-1'] ?? null;
if ($officeId !== null) {
    $officeStmt = $pdo->prepare(
        "UPDATE devices
            SET antenna_id = :a
          WHERE antenna_id IS NULL
            AND transport = 'ZIGBEE2MQTT'
            AND JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.mqtt_profile')) = 'dev'"
    );
    $officeStmt->execute([':a' => $officeId]);
    $log('dispositivos dev → oficina-1: ' . $officeStmt->rowCount());
}
if ($hotelId !== null) {
    $hotelStmt = $pdo->prepare(
        "UPDATE devices
            SET antenna_id = :a
          WHERE antenna_id IS NULL
            AND transport = 'ZIGBEE2MQTT'
            AND (meta_json IS NULL
                 OR JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.mqtt_profile')) IS NULL
                 OR JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.mqtt_profile')) IN ('null', '', 'prod', 'default'))"
    );
    $hotelStmt->execute([':a' => $hotelId]);
    $log('dispositivos prod → hotel-1: ' . $hotelStmt->rowCount());
}

if ($writeRuntime) {
    try {
        $result = (new AntennaPipeline($antennas))->syncRuntime();
        $log('runtime: ' . $result['runtime_path'] . ' (' . $result['profiles'] . ' perfiles)');
    } catch (Throwable $e) {
        $log('ERROR: runtime no escrito: ' . $e->getMessage());
        exit(1);
    }
}

$log('OK: seed aplicado');
exit(0);
