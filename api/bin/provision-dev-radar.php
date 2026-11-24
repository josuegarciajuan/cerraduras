<?php
declare(strict_types=1);

/**
 * bin/provision-dev-radar.php
 *
 * Sustituye, de forma idempotente, el radar de presencia del pack `DEVELOPMENT`
 * (banco de oficina) por otro radar ya emparejado en el Zigbee2MQTT DEV.
 *
 * El dispositivo existente se actualiza EN EL SITIO (mismo id, pack y sala) para
 * conservar histórico. La identidad y la calibración anteriores se guardan en
 * `meta_json.replaced_radar` y se limpian las calibraciones activas, porque la
 * configuración deseada del radar viejo no es válida para otro modelo.
 *
 * No crea packs, no toca la sala, no reinicia servicios.
 *
 * Uso:
 *   php bin/provision-dev-radar.php                       # plan (dry-run)
 *   php bin/provision-dev-radar.php --apply
 *   php bin/provision-dev-radar.php --apply --ieee=0x... --friendly=dev-zb-presencia-2 --model=WZ-M100
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Devices\Device;
use App\Domain\Zigbee\ZigbeeAntennaNaming;
use App\Infrastructure\Db\PdoFactory;
use App\Infrastructure\Zigbee\DeviceMapFile;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

const PACK_CODE = 'DEVELOPMENT';
const DEFAULT_DEV_MAP = '/etc/cerraduras/zigbee-dev-map.json';

$apply = false;
$ieee = '0xa4c1388a2b7269af';
$friendly = 'dev-zb-presencia-2';
$model = 'WZ-M100';
$mapPath = (string) (Config::get('ZIGBEE_DEV_MAP_FILE') ?? DEFAULT_DEV_MAP);
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif ($arg === '--dry-run') {
        $apply = false;
    } elseif (str_starts_with($arg, '--ieee=')) {
        $ieee = strtolower(substr($arg, 7));
    } elseif (str_starts_with($arg, '--friendly=')) {
        $friendly = substr($arg, 11);
    } elseif (str_starts_with($arg, '--model=')) {
        $model = substr($arg, 8);
    } elseif (str_starts_with($arg, '--map=')) {
        $mapPath = substr($arg, 6);
    } else {
        fwrite(STDERR, "[provision-dev-radar] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

$log = static function (string $msg): void {
    echo "[provision-dev-radar] {$msg}\n";
};
$fail = static function (string $msg, int $code = 1) use ($log): void {
    $log('ERROR: ' . $msg);
    exit($code);
};

if (preg_match('/^0x[0-9a-f]{16}$/', $ieee) !== 1) {
    $fail('IEEE inválido: ' . $ieee, 2);
}
if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $friendly) !== 1) {
    $fail('friendly_name inválido', 2);
}

try {
    $pdo = PdoFactory::make();
} catch (\Throwable $e) {
    $fail('conexión: ' . $e->getMessage());
}

$stmt = $pdo->prepare('SELECT id FROM device_packs WHERE code = :c LIMIT 1');
$stmt->execute([':c' => PACK_CODE]);
$packId = $stmt->fetchColumn();
if ($packId === false) {
    $fail('no existe el pack ' . PACK_CODE);
}
$packId = (int) $packId;

$stmt = $pdo->prepare('SELECT id, pack_id FROM devices WHERE kind = :k AND external_id = :x LIMIT 1');
$stmt->execute([':k' => Device::KIND_PRESENCE, ':x' => $ieee]);
$byIeee = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

$stmt = $pdo->prepare('SELECT id, external_id, label, meta_json FROM devices WHERE pack_id = :p AND kind = :k');
$stmt->execute([':p' => $packId, ':k' => Device::KIND_PRESENCE]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($rows) !== 1) {
    $fail('el pack ' . PACK_CODE . ' debe tener exactamente 1 PRESENCE y tiene ' . count($rows));
}
$row = $rows[0];
$deviceId = (int) $row['id'];
if ($byIeee !== null && (int) $byIeee['id'] !== $deviceId) {
    $fail('el IEEE ' . $ieee . ' ya pertenece al dispositivo ' . $byIeee['id']);
}

$meta = json_decode((string) ($row['meta_json'] ?? ''), true);
$meta = is_array($meta) ? $meta : [];
$already = strtolower((string) $row['external_id']) === $ieee;
$log('dispositivo ' . $deviceId . ' (' . $row['external_id'] . ') -> ' . $ieee . ($already ? ' [ya aplicado]' : ''));

$topic = 'zigbee2mqtt/' . $friendly;
// F147.1: el mapa debe declarar el modelo del radar; sin `radar_model` el
// mapper no traduce `sensitivity` y el reporte se descarta como
// `settings_missing`.
$radarModel = strtolower($model) !== '' ? strtolower($model) : null;
$mapEntry = ZigbeeAntennaNaming::mapEntry($ieee, 'PRESENCE', $radarModel, $radarModel);
$currentMap = DeviceMapFile::load($mapPath);
$log('mapa ' . $mapPath . ': ' . (is_array($currentMap) && isset($currentMap['devices'][$topic]) ? 'entrada existente' : 'añadir ' . $topic));

if (!$apply) {
    $log('--dry-run: no se escribe nada. Usa --apply.');
    exit(0);
}

if (!$already) {
    $replaced = [
        'ieee' => $meta['ieee'] ?? $row['external_id'],
        'friendly_name' => $meta['friendly_name'] ?? null,
        'model' => $meta['model'] ?? null,
        'topic' => $meta['topic'] ?? null,
        'replaced_at' => gmdate('c'),
    ];
    foreach (['calibration', 'calibration_state', 'calibration_previous'] as $k) {
        if (array_key_exists($k, $meta)) {
            $replaced[$k] = $meta[$k];
            unset($meta[$k]);
        }
    }
    $meta['replaced_radar'] = $replaced;
}
$meta = array_merge($meta, [
    'provider' => Device::TRANSPORT_ZIGBEE2MQTT,
    'model' => $model,
    'friendly_name' => $friendly,
    'topic' => $topic,
    'ieee' => $ieee,
    'mqtt_profile' => 'dev',
]);

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare('UPDATE devices SET external_id = :x, meta_json = :m WHERE id = :id');
    $stmt->execute([
        ':x' => $ieee,
        ':m' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':id' => $deviceId,
    ]);
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $fail('fallo al actualizar: ' . $e->getMessage());
}

try {
    $res = DeviceMapFile::upsert($mapPath, $topic, $mapEntry);
} catch (\Throwable $e) {
    $fail('dispositivo actualizado, pero el mapa DEV falló: ' . $e->getMessage());
}
$log('OK: dispositivo ' . $deviceId . ' ahora ' . $ieee . '; mapa: ' . $res['action']);
$log('Pendiente: reiniciar cerraduras-zigbee-ingress-dev y cerraduras-zigbee-spool-dev.');
exit(0);
