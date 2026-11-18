<?php
declare(strict_types=1);

/**
 * bin/provision-switch.php — F148
 *
 * Da de alta (o mueve) un interruptor de luz Zigbee (`SWITCH`) en el pack de
 * una sala, sin crear packs/salas ni reiniciar servicios. Dry-run por defecto.
 *
 *   1. Resuelve la sala y su pack (`--room` o `--pack`).
 *   2. Lee la identidad real del dispositivo en el broker (solo lectura).
 *   3. Crea/actualiza el `device` SWITCH con su `meta_json` (friendly/topic/perfil).
 *   4. Añade/actualiza la entrada del mapa v2 del canal (`state` → `SWITCH`).
 *   5. Fija `devices.antenna_id` con la antena del perfil o `--antenna`.
 *
 * Qué NO hace: no crea packs ni salas, no reinicia servicios, no toca Tuya.
 *
 * Uso:
 *   php bin/provision-switch.php --room=HOTEL4 --ieee=0x… --dry-run
 *   php bin/provision-switch.php --room=HOTEL4 --ieee=0x… \
 *     --friendly=hotel4-zb-luz --model=ZBMINIL2 --mqtt-profile=dev --apply
 *
 * Opciones:
 *   --room=<code>            sala destino (su pack debe existir)
 *   --pack=<code>            pack destino si la sala no se quiere usar
 *   --ieee=<0x...>           IEEE del interruptor (obligatorio en alta/movimiento)
 *   --friendly=<nombre>      nombre Z2M; por defecto el actual o <pack>-zb-luz
 *   --model=<modelo>         modelo Z2M (defecto ZBMINIL2)
 *   --mqtt-profile=dev|prod  canal del broker (defecto dev)
 *   --antenna=<code>         antena Zigbee (defecto: única del perfil)
 *   --move                   permite mover el IEEE desde otro pack
 *   --apply                  escribe (sin él, dry-run)
 *   --map=<ruta>             mapa de dispositivos alternativo
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Devices\Device;
use App\Domain\Devices\DeviceRepository;
use App\Domain\Zigbee\ZigbeeAntennaNaming;
use App\Infrastructure\Db\PdoFactory;
use App\Infrastructure\Zigbee\DeviceMapFile;
use App\Infrastructure\Zigbee\ZigbeeMqttProfile;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

const DEFAULT_DEV_MAP = '/etc/cerraduras/zigbee-dev-map.json';

$opts = [
    'room' => null,
    'pack' => null,
    'ieee' => null,
    'friendly' => null,
    'model' => 'ZBMINIL2',
    'mqtt-profile' => 'dev',
    'antenna' => null,
    'map' => null,
    'move' => false,
    'apply' => false,
];

foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(room|pack|ieee|friendly|model|mqtt-profile|antenna|map)=(.+)$/', $arg, $m) === 1) {
        $opts[$m[1]] = $m[2];
    } elseif ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '--dry-run') {
        $opts['apply'] = false;
    } elseif ($arg === '--move') {
        $opts['move'] = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/provision-switch.php --room=<code> --ieee=<0x...> [--apply] [--move]\n";
        echo "     php bin/provision-switch.php --pack=<code> --ieee=<0x...> \\
  [--friendly=<nombre>] [--model=ZBMINIL2] [--mqtt-profile=dev] [--antenna=<code>] [--apply]\n";
        exit(0);
    } else {
        fwrite(STDERR, "[provision-switch] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

$log = static function (string $msg): void {
    echo "[provision-switch] {$msg}\n";
};
$fail = static function (string $msg, int $code = 1) use ($log): void {
    $log('ERROR: ' . $msg);
    exit($code);
};

$mqttProfile = (string) ($opts['mqtt-profile'] ?? 'dev');
if (!in_array($mqttProfile, ['dev', 'prod'], true)) {
    $fail('--mqtt-profile debe ser dev o prod');
}

$mapPath = (string) ($opts['map'] ?? '');
if ($mapPath === '') {
    $mapPath = $mqttProfile === 'dev'
        ? (string) (Config::get('ZIGBEE_DEV_MAP_FILE') ?? DEFAULT_DEV_MAP)
        : (string) (Config::get('ZIGBEE_MQTT_MAP_FILE', 'config/zigbee2mqtt-devices.json') ?? 'config/zigbee2mqtt-devices.json');
    if ($mapPath !== '' && $mapPath[0] !== '/') {
        $mapPath = dirname(__DIR__) . '/' . $mapPath;
    }
}

/**
 * Ejecuta un helper de Node con el entorno del perfil MQTT y devuelve su stdout.
 *
 * @param array<int,string> $args
 * @return array{code:int,stdout:string,stderr:string}
 */
$runNode = static function (array $args) use ($mqttProfile): array {
    $node = (string) (Config::get('ZIGBEE_NODE_BIN', 'node') ?? 'node');
    $env = ZigbeeMqttProfile::childEnv(ZigbeeMqttProfile::envForDevice(
        ['mqtt_profile' => $mqttProfile === 'dev' ? 'dev' : null]
    ));
    $process = proc_open(
        array_merge([$node], $args),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__),
        $env
    );
    if (!is_resource($process)) {
        return ['code' => 1, 'stdout' => '', 'stderr' => 'proc_open falló'];
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]) ?: '';
    $stderr = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
};

/** Lee `zigbee2mqtt/bridge/devices` (retenido) y devuelve la lista. */
$readBridgeDevices = static function () use ($runNode): array {
    $helper = dirname(__DIR__) . '/bin/zigbee-ingress/read-next.js';
    $res = $runNode([$helper, 'zigbee2mqtt/bridge/devices', '8']);
    $decoded = json_decode(trim($res['stdout']), true);
    $payload = is_array($decoded) && isset($decoded['payload']) ? $decoded['payload'] : $decoded;
    return is_array($payload) ? $payload : [];
};

$ieee = strtolower(trim((string) ($opts['ieee'] ?? '')));
if (preg_match('/^0x[0-9a-f]{16}$/', $ieee) !== 1) {
    $fail('--ieee=<0x...> inválido o ausente');
}

$pdo = PdoFactory::make();
$repo = new DeviceRepository($pdo);

// --- Sala / pack ----------------------------------------------------------
$room = null;
if (is_string($opts['room']) && $opts['room'] !== '') {
    $stmt = $pdo->prepare(
        'SELECT r.id, r.code, r.pack_id, dp.code AS pack_code
           FROM rooms r JOIN device_packs dp ON dp.id = r.pack_id
          WHERE r.code = :c LIMIT 1'
    );
    $stmt->execute([':c' => (string) $opts['room']]);
    $room = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($room === null) {
        $fail('sala no encontrada o sin pack: ' . $opts['room']);
    }
} elseif (is_string($opts['pack']) && $opts['pack'] !== '') {
    $stmt = $pdo->prepare('SELECT id, code FROM device_packs WHERE code = :c LIMIT 1');
    $stmt->execute([':c' => (string) $opts['pack']]);
    $pack = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($pack === null) {
        $fail('pack no encontrado: ' . $opts['pack']);
    }
    $stmt = $pdo->prepare('SELECT id, code FROM rooms WHERE pack_id = :pid ORDER BY id LIMIT 1');
    $stmt->execute([':pid' => (int) $pack['id']]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $room = [
        'id' => $r !== null ? (int) $r['id'] : null,
        'code' => $r !== null ? (string) $r['code'] : (string) $pack['code'],
        'pack_id' => (int) $pack['id'],
        'pack_code' => (string) $pack['code'],
    ];
} else {
    $fail('indica --room=<code> o --pack=<code>');
}

$packId = (int) $room['pack_id'];
$packCode = (string) $room['pack_code'];
$roomCode = (string) $room['code'];
$log('destino: pack ' . $packCode . ' (id ' . $packId . '), sala ' . $roomCode);

// --- Antena ---------------------------------------------------------------
$expectedPipeline = $mqttProfile === 'dev' ? 'dev' : 'prod';
$antenna = null;
$antennaCode = trim((string) ($opts['antenna'] ?? ''));
if ($antennaCode !== '') {
    $stmt = $pdo->prepare(
        'SELECT id, code, pipeline_profile, enabled FROM zigbee_antennas WHERE code = :c LIMIT 1'
    );
    $stmt->execute([':c' => $antennaCode]);
    $antenna = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($antenna === null) {
        $fail('antena no encontrada: ' . $antennaCode);
    }
    if ((int) $antenna['enabled'] !== 1) {
        $fail('antena deshabilitada: ' . $antennaCode);
    }
    if ((string) $antenna['pipeline_profile'] !== $expectedPipeline) {
        $fail('la antena ' . $antennaCode . ' usa perfil ' . $antenna['pipeline_profile']
            . ', pero --mqtt-profile=' . $mqttProfile);
    }
} else {
    $stmt = $pdo->prepare(
        'SELECT id, code, pipeline_profile FROM zigbee_antennas WHERE enabled = 1 AND pipeline_profile = :p'
    );
    $stmt->execute([':p' => $expectedPipeline]);
    $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (count($candidates) === 1) {
        $antenna = $candidates[0];
    } else {
        $log('aviso: ' . count($candidates) . ' antenas con perfil ' . $expectedPipeline
            . '; usa --antenna=<code> para fijar devices.antenna_id');
    }
}
if ($antenna !== null) {
    $log('antena: ' . $antenna['code'] . ' (id ' . (int) $antenna['id'] . ', perfil ' . $antenna['pipeline_profile'] . ')');
}

// --- Alta / movimiento ----------------------------------------------------
$existing = $repo->findByKindAndExternalId(Device::KIND_SWITCH, $ieee);
if ($existing !== null && $existing->packId !== null && (int) $existing->packId !== $packId) {
    if (!$opts['move']) {
        $fail('el IEEE ' . $ieee . ' ya existe en el pack ' . $existing->packId
            . '. Usa --move para reasignarlo.');
    }
    $log('movimiento: device ' . $existing->id . ' de pack ' . (int) $existing->packId . ' → ' . $packId);
}
if ($existing === null || (int) ($existing->packId ?? 0) !== $packId) {
    $other = $repo->findOneByPackAndKind($packId, Device::KIND_SWITCH);
    if ($other !== null && $other->externalId !== $ieee) {
        $fail('el pack ' . $packCode . ' ya tiene un interruptor (device ' . $other->id
            . ', ' . $other->externalId . ')');
    }
}

// Identidad real (informativa).
$identity = ['manufacturer' => null, 'model_id' => null, 'software_build_id' => null];
foreach ($readBridgeDevices() as $entry) {
    if (!is_array($entry) || strtolower((string) ($entry['ieee_address'] ?? '')) !== $ieee) {
        continue;
    }
    $identity = [
        'manufacturer' => $entry['manufacturer'] ?? null,
        'model_id' => $entry['model_id'] ?? null,
        'software_build_id' => $entry['software_build_id'] ?? null,
    ];
    break;
}
$log('identidad: ' . json_encode($identity, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
if (($identity['model_id'] ?? null) === null) {
    $log('aviso: el IEEE no aparece en bridge/devices del canal ' . $mqttProfile
        . ' (¿emparejado o renombrado?). Se usará el modelo indicado.');
}

// Nombre amigable: explícito > el que ya tuviera > derivado del pack.
$currentFriendly = is_array($existing?->meta ?? null) ? ($existing->meta['friendly_name'] ?? null) : null;
$friendly = is_string($opts['friendly']) && $opts['friendly'] !== ''
    ? (string) $opts['friendly']
    : (is_string($currentFriendly) && $currentFriendly !== ''
        ? $currentFriendly
        : ZigbeeAntennaNaming::friendlyForKind($packCode, Device::KIND_SWITCH));
$model = $identity['model_id'] !== null ? (string) $identity['model_id'] : (string) $opts['model'];
$label = 'Zigbee · Luz · ' . $roomCode;
$topic = ZigbeeAntennaNaming::topic($friendly);
$mapEntry = ZigbeeAntennaNaming::mapEntry($ieee, Device::KIND_SWITCH);

$meta = array_merge(
    $existing !== null && is_array($existing->meta) ? $existing->meta : [],
    [
        'provider' => Device::TRANSPORT_ZIGBEE2MQTT,
        'model' => $model,
        'friendly_name' => $friendly,
        'topic' => $topic,
        'ieee' => $ieee,
        'identity' => array_merge($identity, ['seen_at' => gmdate('Y-m-d\TH:i:s\Z')]),
    ]
);
if ($mqttProfile === 'dev') {
    $meta['mqtt_profile'] = 'dev';
} else {
    unset($meta['mqtt_profile']);
}

$log('device: ' . ($existing === null ? 'crear' : 'actualizar ' . $existing->id)
    . ' · topic ' . $topic);
$log('etiqueta: ' . $label);

$previousFriendly = is_string($currentFriendly) && $currentFriendly !== '' ? $currentFriendly : null;
$renameNeeded = $previousFriendly !== null && $previousFriendly !== $friendly;
if ($renameNeeded) {
    $log('renombrado Z2M: ' . $previousFriendly . ' → ' . $friendly);
}

if (!$opts['apply']) {
    $log('--dry-run: no se escribe nada. Usa --apply para provisionar.');
    exit(0);
}

if ($renameNeeded) {
    $helper = dirname(__DIR__) . '/bin/zigbee-ingress/publish-request.js';
    $res = $runNode([$helper, 'device/rename', json_encode([
        'from' => $previousFriendly,
        'to' => $friendly,
    ]), '15']);
    $response = trim($res['stdout']);
    if ($res['code'] !== 0) {
        if (str_contains($response, 'already in use')) {
            $log('Z2M: el nombre ya estaba aplicado');
        } else {
            $fail('el broker no confirmó el renombrado: ' . ($response !== '' ? $response : trim($res['stderr'])));
        }
    } else {
        $log('Z2M: renombrado confirmado');
    }
}

$pdo->beginTransaction();
try {
    if ($existing === null) {
        $deviceId = $repo->insert(
            $packId,
            Device::KIND_SWITCH,
            $ieee,
            $label,
            null,
            $meta,
            null,
            Device::TRANSPORT_ZIGBEE2MQTT
        );
    } else {
        $deviceId = $existing->id;
        $repo->update($deviceId, [
            'label' => $label,
            'pack_id' => $packId,
            'transport' => Device::TRANSPORT_ZIGBEE2MQTT,
        ]);
        $repo->updateMeta($deviceId, $meta);
    }
    if ($antenna !== null) {
        $pdo->prepare('UPDATE devices SET antenna_id = :a WHERE id = :id')
            ->execute([':a' => (int) $antenna['id'], ':id' => $deviceId]);
    }
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $fail('no se pudo guardar el dispositivo: ' . $e->getMessage());
}

try {
    $mapResult = DeviceMapFile::upsert($mapPath, $topic, $mapEntry);
} catch (\Throwable $e) {
    $fail('dispositivo guardado, pero el mapa no se pudo actualizar: ' . $e->getMessage());
}

if ($renameNeeded) {
    try {
        $removed = DeviceMapFile::remove($mapPath, ZigbeeAntennaNaming::topic((string) $previousFriendly), $ieee);
        if ($removed['action'] === 'remove') {
            $log('mapa: entrada antigua eliminada (' . $previousFriendly . ')');
        }
    } catch (\Throwable $e) {
        $log('aviso: no se pudo limpiar la entrada antigua del mapa: ' . $e->getMessage());
    }
}

$log('OK: device ' . $deviceId . ' (' . $ieee . ') → pack ' . $packCode);
$log('mapa: ' . $mapResult['action'] . ($mapResult['backup'] !== null ? ' (backup ' . $mapResult['backup'] . ')' : ''));
$log('Pendiente: reiniciar cerraduras-zigbee-ingress' . ($mqttProfile === 'dev' ? '-dev' : '')
    . ' y cerraduras-zigbee-spool' . ($mqttProfile === 'dev' ? '-dev' : '')
    . ', y probar la luz desde el panel.');
exit(0);
