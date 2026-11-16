<?php
declare(strict_types=1);

/**
 * bin/provision-dev-door.php — F139/TSK-139.01
 *
 * Da de alta de forma idempotente el sensor de puerta SNZB-04P del banco de
 * oficina (`dev-zb-puerta`) en el pack `DEVELOPMENT` y en el mapa aislado del
 * canal DEV (`/etc/cerraduras/zigbee-dev-map.json`).
 *
 * No crea packs, no toca la sala, no habilita MQTT y no reinicia servicios.
 * La polaridad (`meta_json.door_polarity`) NO se inventa aquí: se detecta con
 * el flujo F95 (`v2/door/polarity`) con la puerta cerrada.
 *
 * Uso:
 *   php bin/provision-dev-door.php                       # plan (dry-run)
 *   php bin/provision-dev-door.php --apply
 *   php bin/provision-dev-door.php --apply --map=/ruta/zigbee-dev-map.json
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Devices\Device;
use App\Infrastructure\Db\PdoFactory;
use App\Infrastructure\Zigbee\DeviceMapFile;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

const PACK_CODE = 'DEVELOPMENT';
const DEFAULT_DEV_MAP = '/etc/cerraduras/zigbee-dev-map.json';
const DOOR = [
    'kind' => Device::KIND_PROXIMITY,
    'ieee' => '0x983268fffe99107b',
    'model' => 'SNZB-04P',
    'friendly' => 'dev-zb-puerta',
    'label' => 'Dev · Puerta · DEVELOPMENTROOM',
    'mqtt_profile' => 'dev',
];

$apply = false;
$mapPath = (string) (Config::get('ZIGBEE_DEV_MAP_FILE') ?? DEFAULT_DEV_MAP);
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif ($arg === '--dry-run') {
        $apply = false;
    } elseif (str_starts_with($arg, '--map=')) {
        $mapPath = substr($arg, 6);
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/provision-dev-door.php [--dry-run|--apply] [--map=/ruta/zigbee-dev-map.json]\n";
        exit(0);
    } else {
        fwrite(STDERR, "[provision-dev-door] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

$log = static function (string $msg): void {
    echo "[provision-dev-door] {$msg}\n";
};
$fail = static function (string $msg, int $code = 1) use ($log): void {
    $log('ERROR: ' . $msg);
    exit($code);
};

try {
    $pdo = PdoFactory::make();
} catch (\Throwable $e) {
    $fail('conexión: ' . $e->getMessage());
}

// El paquete de oficina es explícito: no se crea si falta.
$stmt = $pdo->prepare('SELECT id, code FROM device_packs WHERE code = :c LIMIT 1');
$stmt->execute([':c' => PACK_CODE]);
$pack = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if ($pack === null) {
    $fail('no existe el pack ' . PACK_CODE . '; provisiona primero el radar de oficina');
}
$packId = (int) $pack['id'];
$log('pack ' . PACK_CODE . ' = id ' . $packId);

$stmt = $pdo->prepare('SELECT id, code FROM rooms WHERE pack_id = :pid LIMIT 1');
$stmt->execute([':pid' => $packId]);
$room = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if ($room === null) {
    $fail('el pack ' . PACK_CODE . ' no está asignado a ninguna sala');
}
$log('sala ' . $room['code'] . ' = id ' . (int) $room['id']);

$stmt = $pdo->prepare('SELECT id, pack_id, transport, meta_json FROM devices WHERE kind = :k AND external_id = :x LIMIT 1');
$stmt->execute([':k' => DOOR['kind'], ':x' => DOOR['ieee']]);
$existing = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

if ($existing !== null && (int) $existing['pack_id'] !== $packId) {
    $fail('el IEEE ' . DOOR['ieee'] . ' ya existe en otro pack (' . $existing['pack_id'] . ')');
}

if ($existing === null) {
    $stmt = $pdo->prepare('SELECT id FROM devices WHERE pack_id = :pid AND kind = :k LIMIT 1');
    $stmt->execute([':pid' => $packId, ':k' => DOOR['kind']]);
    if ($stmt->fetchColumn() !== false) {
        $fail('el pack ' . PACK_CODE . ' ya tiene otro dispositivo de tipo ' . DOOR['kind']);
    }
}

$action = $existing === null ? 'create' : 'update';
$log('dispositivo ' . DOOR['ieee'] . ': ' . $action);

$topic = 'zigbee2mqtt/' . DOOR['friendly'];
$mapEntry = [
    'external_id' => DOOR['ieee'],
    'entities' => [
        'contact' => [
            'sensor' => 'PROXIMITY',
            'values' => ['true' => 'OPEN', 'false' => 'CLOSED'],
        ],
    ],
];

$currentMap = DeviceMapFile::load($mapPath);
$mapPresent = is_array($currentMap) && isset($currentMap['devices'][$topic]);
$log('mapa ' . $mapPath . ': ' . ($mapPresent ? 'usar entrada existente' : 'añadir ' . $topic));

if (!$apply) {
    $log('--dry-run: no se escribe nada. Usa --apply para provisionar.');
    exit(0);
}

$meta = $existing !== null && is_string($existing['meta_json'] ?? null)
    ? (json_decode((string) $existing['meta_json'], true) ?: [])
    : [];
$meta = array_merge($meta, [
    'provider' => Device::TRANSPORT_ZIGBEE2MQTT,
    'model' => DOOR['model'],
    'friendly_name' => DOOR['friendly'],
    'topic' => $topic,
    'ieee' => DOOR['ieee'],
    'mqtt_profile' => DOOR['mqtt_profile'],
]);
$metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$pdo->beginTransaction();
try {
    if ($action === 'create') {
        $stmt = $pdo->prepare(
            'INSERT INTO devices (pack_id, kind, subtype, transport, external_id, label, meta_json)
             VALUES (:pid, :k, NULL, :tr, :x, :label, :meta)'
        );
        $stmt->execute([
            ':pid' => $packId,
            ':k' => DOOR['kind'],
            ':tr' => Device::TRANSPORT_ZIGBEE2MQTT,
            ':x' => DOOR['ieee'],
            ':label' => DOOR['label'],
            ':meta' => $metaJson,
        ]);
        $deviceId = (int) $pdo->lastInsertId();
    } else {
        $stmt = $pdo->prepare(
            "UPDATE devices
                SET transport = :tr,
                    label = COALESCE(NULLIF(label, ''), :label),
                    meta_json = :meta
              WHERE id = :id"
        );
        $stmt->execute([
            ':tr' => Device::TRANSPORT_ZIGBEE2MQTT,
            ':label' => DOOR['label'],
            ':meta' => $metaJson,
            ':id' => (int) $existing['id'],
        ]);
        $deviceId = (int) $existing['id'];
    }
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $fail('fallo al provisionar: ' . $e->getMessage());
}

try {
    $mapResult = DeviceMapFile::upsert($mapPath, $topic, $mapEntry);
} catch (\Throwable $e) {
    $fail('dispositivo creado, pero el mapa DEV no se pudo actualizar: ' . $e->getMessage());
}

$log('OK: dispositivo ' . $deviceId . ' (' . DOOR['kind'] . ' ' . DOOR['ieee'] . ') en pack ' . PACK_CODE);
$log('mapa: ' . $mapResult['action'] . ($mapResult['backup'] !== null ? ' (backup ' . $mapResult['backup'] . ')' : ''));
$log('Pendiente: ' . 'reiniciar cerraduras-zigbee-ingress-dev y cerraduras-zigbee-spool-dev, y detectar door_polarity con F95.');
exit(0);
