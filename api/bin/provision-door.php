<?php
declare(strict_types=1);

/**
 * bin/provision-door.php — sensor de apertura Zigbee por pack/sala.
 *
 * Da de alta o mueve un sensor de puerta (entidad `contact` → `PROXIMITY`)
 * sobre el canal Zigbee indicado. Idempotente y con dry-run por defecto.
 *
 * Qué hace:
 *   1. Resuelve la sala y su pack (`--room` o `--pack`).
 *   2. Lee la identidad real del dispositivo en el broker
 *      (`zigbee2mqtt/bridge/devices`, retenido, solo lectura).
 *   3. Crea o actualiza el `device` `PROXIMITY` del pack con su `meta_json`.
 *   4. Añade/actualiza la entrada del mapa v2 de dispositivos.
 *
 * Qué NO hace: no crea packs ni salas, no reinicia servicios, no inventa la
 * polaridad de la puerta (se detecta con F95), no borra datos.
 *
 * Uso:
 *   php bin/provision-door.php --list [--mqtt-profile=dev]
 *   php bin/provision-door.php --permit-join=240 [--mqtt-profile=dev]
 *   php bin/provision-door.php --room=HOTEL2 --ieee=0x00124b0024c1a2b3 --dry-run
 *   php bin/provision-door.php --room=HOTEL2 --ieee=0x00124b0024c1a2b3 --apply
 *   php bin/provision-door.php --room=HOTEL1 --ieee=0x983268fffe99107b --move --apply
 *
 * Opciones:
 *   --room=<code>            sala destino (su pack debe existir)
 *   --pack=<code>            pack destino si la sala no se quiere usar
 *   --ieee=<0x...>           IEEE del sensor (obligatorio en alta/movimiento)
 *   --friendly=<nombre>      nombre Z2M; por defecto el actual o <pack>-zb-puerta
 *   --model=<modelo>         modelo Z2M (defecto SNZB-04P)
 *   --mqtt-profile=dev|prod  canal del broker (defecto dev)
 *   --move                   permite mover el IEEE desde otro pack
 *   --apply                  escribe (sin él, dry-run)
 *   --map=<ruta>             mapa de dispositivos alternativo
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Devices\Device;
use App\Domain\Devices\DeviceRepository;
use App\Domain\Devices\DoorSensorNaming;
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
    'model' => DoorSensorNaming::DEFAULT_MODEL,
    'mqtt-profile' => '',
    'map' => null,
    'antenna' => null,
    'permit-join' => null,
    'move' => false,
    'apply' => false,
    'list' => false,
];

foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(room|pack|ieee|friendly|model|mqtt-profile|map|permit-join|antenna)=(.+)$/', $arg, $m) === 1) {
        $opts[$m[1]] = $m[2];
    } elseif ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '--dry-run') {
        $opts['apply'] = false;
    } elseif ($arg === '--move') {
        $opts['move'] = true;
    } elseif ($arg === '--list') {
        $opts['list'] = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/provision-door.php --room=<code> --ieee=<0x...> [--apply] [--move]\n";
        echo "     php bin/provision-door.php --list [--mqtt-profile=dev]\n";
        echo "     php bin/provision-door.php --permit-join=240 [--mqtt-profile=dev]\n";
        exit(0);
    } else {
        fwrite(STDERR, "[provision-door] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

$log = static function (string $msg): void {
    echo "[provision-door] {$msg}\n";
};
$fail = static function (string $msg, int $code = 1) use ($log): void {
    $log('ERROR: ' . $msg);
    exit($code);
};

$mqttProfile = (string) ($opts['mqtt-profile'] ?? '');
// El canal lo manda la antena del pack; `--mqtt-profile` solo lo fuerza.
$profileExplicit = $mqttProfile !== '';
if ($mqttProfile === '') {
    $mqttProfile = 'dev';
}
$profileMeta = ['mqtt_profile' => match ($mqttProfile) {
    'prod', '' => null,
    'dev' => 'dev',
    default => $mqttProfile,
}];

$antenna = null;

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
 */
$runNode = static function (array $args) use (&$mqttProfile): array {
    $node = (string) (Config::get('ZIGBEE_NODE_BIN', 'node') ?? 'node');
    $env = ZigbeeMqttProfile::childEnv(ZigbeeMqttProfile::envForDevice(
        ['mqtt_profile' => in_array($mqttProfile, ['dev', 'prod'], true) ? ($mqttProfile === 'prod' ? null : 'dev') : $mqttProfile]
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

// --- Emparejamiento -------------------------------------------------------
if ($opts['permit-join'] !== null) {
    $seconds = (int) $opts['permit-join'];
    if ($seconds < 0 || $seconds > 254) {
        $fail('--permit-join debe estar entre 0 y 254 segundos');
    }
    $helper = dirname(__DIR__) . '/bin/zigbee-ingress/publish-request.js';
    $res = $runNode([$helper, 'permit_join', json_encode(['value' => $seconds > 0, 'time' => $seconds]), '15']);
    $log('permit_join=' . ($seconds > 0 ? 'true' : 'false') . " ({$seconds}s) · " . trim($res['stdout']));
    if ($res['code'] !== 0) {
        $fail('el broker no confirmó permit_join: ' . trim($res['stderr']));
    }
    $log($seconds > 0
        ? 'Pulsa el botón del sensor (5 s) dentro de la ventana y luego usa --list.'
        : 'Ventana de emparejamiento cerrada.');
    exit(0);
}

// --- Listado de dispositivos del broker -----------------------------------
if ($opts['list']) {
    $devices = $readBridgeDevices();
    if ($devices === []) {
        $fail('no se pudo leer bridge/devices del canal ' . $mqttProfile);
    }
    $pdo = PdoFactory::make();
    $repo = new DeviceRepository($pdo);
    $log('canal ' . $mqttProfile . ' · mapa ' . $mapPath);
    foreach ($devices as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $ieee = strtolower((string) ($entry['ieee_address'] ?? ''));
        $friendly = (string) ($entry['friendly_name'] ?? '');
        $type = (string) ($entry['type'] ?? '');
        $model = (string) ($entry['model_id'] ?? '');
        $vendor = (string) ($entry['manufacturer'] ?? '');
        if ($type === 'Coordinator') {
            continue;
        }
        $known = $repo->findByExternalId($ieee);
        $status = $known === null
            ? 'sin alta'
            : 'device ' . $known->id . ' ' . $known->kind . ' pack ' . (int) $known->packId;
        printf("%-20s %-24s %-10s %-14s %-16s %s\n", $ieee, $friendly, $type, $model, $vendor, $status);
    }
    exit(0);
}

// --- Alta / movimiento ----------------------------------------------------
$ieee = DoorSensorNaming::normalizeIeee((string) ($opts['ieee'] ?? ''));
if ($ieee === null) {
    $fail('--ieee=<0x...> inválido o ausente');
}

$pdo = PdoFactory::make();
$repo = new DeviceRepository($pdo);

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

// Antena: la del pack (o `--antenna=<code>`). Manda en el canal MQTT y en el
// mapa de dispositivos; el pack no se puede provisionar en otra antena.
$antennaId = null;
$stmt = $pdo->prepare(
    'SELECT a.id, a.code, a.pipeline_profile, a.map_file
       FROM device_packs dp JOIN zigbee_antennas a ON a.id = dp.antenna_id
      WHERE dp.id = :pid LIMIT 1'
);
$stmt->execute([':pid' => $packId]);
$packAntenna = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if (is_string($opts['antenna']) && $opts['antenna'] !== '') {
    $stmt = $pdo->prepare(
        'SELECT id, code, pipeline_profile, map_file FROM zigbee_antennas WHERE code = :c LIMIT 1'
    );
    $stmt->execute([':c' => (string) $opts['antenna']]);
    $antenna = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($antenna === null) {
        $fail('antena no encontrada: ' . $opts['antenna']);
    }
    if ($packAntenna !== null && (int) $packAntenna['id'] !== (int) $antenna['id']) {
        $fail('el pack ' . $packCode . ' está vinculado a la antena ' . $packAntenna['code']
            . '; cambia la antena del pack antes de provisionar sus dispositivos');
    }
} else {
    $antenna = $packAntenna;
}
if ($antenna !== null) {
    $antennaId = (int) $antenna['id'];
    if (!$profileExplicit) {
        $mqttProfile = (string) $antenna['pipeline_profile'];
    }
    if (($opts['map'] ?? null) === null && trim((string) ($antenna['map_file'] ?? '')) !== '') {
        $mapPath = (string) $antenna['map_file'];
        if ($mapPath !== '' && $mapPath[0] !== '/') {
            $mapPath = dirname(__DIR__) . '/' . $mapPath;
        }
    }
    $profileMeta = ['mqtt_profile' => match ($mqttProfile) {
        'prod', '' => null,
        'dev' => 'dev',
        default => $mqttProfile,
    }];
    $log('antena: ' . $antenna['code'] . ' (id ' . $antennaId . ', perfil ' . $mqttProfile . ')');
}
if ($mqttProfile !== '') {
    try {
        ZigbeeMqttProfile::resolve(['mqtt_profile' => $mqttProfile === 'prod' ? null : $mqttProfile]);
    } catch (\Throwable $e) {
        $fail('perfil MQTT desconocido: ' . $mqttProfile);
    }
}

$existing = $repo->findByKindAndExternalId(Device::KIND_PROXIMITY, $ieee);
if ($existing !== null && $existing->packId !== null && (int) $existing->packId !== $packId) {
    if (!$opts['move']) {
        $fail('el IEEE ' . $ieee . ' ya existe en el pack ' . $existing->packId
            . '. Usa --move para reasignarlo.');
    }
    $log('movimiento: device ' . $existing->id . ' de pack ' . (int) $existing->packId . ' → ' . $packId);
}
if ($existing === null || (int) ($existing->packId ?? 0) !== $packId) {
    $other = $repo->findOneByPackAndKind($packId, Device::KIND_PROXIMITY);
    if ($other !== null && $other->externalId !== $ieee) {
        $fail('el pack ' . $packCode . ' ya tiene un sensor de puerta (device ' . $other->id
            . ', ' . $other->externalId . ')');
    }
}

// Identidad real (solo informativa para el meta).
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

// Nombre amigable: explícito > el que ya tuviera el dispositivo > derivado del pack.
$currentFriendly = is_array($existing?->meta ?? null) ? ($existing->meta['friendly_name'] ?? null) : null;
$friendly = is_string($opts['friendly']) && $opts['friendly'] !== ''
    ? (string) $opts['friendly']
    : (is_string($currentFriendly) && $currentFriendly !== ''
        ? $currentFriendly
        : DoorSensorNaming::friendlyForPack($packCode));
$model = $identity['model_id'] !== null ? (string) $identity['model_id'] : (string) $opts['model'];

$meta = DoorSensorNaming::mergeMeta(
    $existing !== null && is_array($existing->meta) ? $existing->meta : [],
    $ieee,
    $friendly,
    $model,
    $mqttProfile
);
$meta['identity'] = array_merge($identity, ['seen_at' => gmdate('Y-m-d\TH:i:s\Z')]);
$label = DoorSensorNaming::labelForRoom($roomCode);
$topic = DoorSensorNaming::topic($friendly);
$mapEntry = DoorSensorNaming::mapEntry($ieee, $model);

$log('device: ' . ($existing === null ? 'crear' : 'actualizar ' . $existing->id)
    . ' · topic ' . $topic);
$log('etiqueta: ' . $label);

// Renombrado en Z2M: solo si cambia el nombre y el dispositivo ya existía.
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
        // Si el nombre destino ya está en uso, el renombrado ya se hizo antes.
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
            Device::KIND_PROXIMITY,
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
    if ($antennaId !== null) {
        $repo->update($deviceId, ['antenna_id' => $antennaId]);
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

// El topic anterior no debe quedarse apuntando al mismo IEEE.
if ($renameNeeded) {
    try {
        $removed = DeviceMapFile::remove($mapPath, DoorSensorNaming::topic((string) $previousFriendly), $ieee);
        if ($removed['action'] === 'remove') {
            $log('mapa: entrada antigua eliminada (' . $previousFriendly . ')');
        }
    } catch (\Throwable $e) {
        $log('aviso: no se pudo limpiar la entrada antigua del mapa: ' . $e->getMessage());
    }
}

$log('OK: device ' . $deviceId . ' (' . $ieee . ') → pack ' . $packCode);
$log('mapa: ' . $mapResult['action'] . ($mapResult['backup'] !== null ? ' (backup ' . $mapResult['backup'] . ')' : ''));
$unitSuffix = match ($mqttProfile) {
    'dev' => '-dev',
    'prod', '' => '',
    default => '@' . $mqttProfile,
};
$log('Pendiente: reiniciar cerraduras-zigbee-ingress' . $unitSuffix
    . ' y cerraduras-zigbee-spool' . $unitSuffix
    . ', y detectar la polaridad con F95 (/sensores).');
exit(0);
