<?php
declare(strict_types=1);

/**
 * bin/radar-provision.php — F142
 *
 * Da de alta (o re-da de alta) un radar de presencia Zigbee identificándolo
 * automáticamente en la primera conexión:
 *
 *  1. Lee su identidad del `bridge/devices` retenido del Zigbee2MQTT que
 *     corresponda (producción por el `.env`, o DEV con `--profile=dev`).
 *  2. Resuelve el modelo con `RadarProfileResolver` (único → identificado;
 *     varias variantes → la más conservadora y queda provisional).
 *  3. Crea/actualiza `devices` (pack de la sala) con `meta_json.radar_profile`,
 *     `identity` y `mqtt_profile`.
 *  4. Añade `radar_model` a la entrada del mapa de dispositivos del broker.
 *
 * No crea packs, no crea salas, no reinicia servicios. Idempotente.
 *
 * Uso:
 *   php bin/radar-provision.php --room=DEVELOPMENTROOM --ieee=0xa4c1388a2b7269af --dry-run
 *   php bin/radar-provision.php --room=DEVELOPMENTROOM --ieee=0xa4c1388a2b7269af --apply
 *   php bin/radar-provision.php --room=PROTO2 --ieee=0xa4c138b2a3c49dbe --apply --profile=zy-m100
 *     (--profile aquí fuerza el modelo; --mqtt-profile=dev elige broker)
 *   php bin/radar-provision.php --room=PROTO2 --ieee=0x... --mqtt-profile=dev \
 *     --antenna=oficina-1 --allow-multiple --staging --apply
 *     (coexistencia temporal: segundo radar en el pack, en banco; F147 fija
 *     devices.antenna_id y `--activate` lo pone en servicio)
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Devices\Device;
use App\Domain\Devices\DeviceRepository;
use App\Infrastructure\Db\PdoFactory;
use App\Infrastructure\Radar\RadarModelRegistry;
use App\Infrastructure\Radar\RadarProfileResolver;
use App\Infrastructure\Zigbee\DeviceMapFile;
use App\Infrastructure\Zigbee\ZigbeeMqttProfile;
use App\Infrastructure\Sensors\RoomRadarResolver;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = [
    'room' => null,
    'ieee' => null,
    'apply' => false,
    'profile' => null,
    'mqtt-profile' => null,
    'friendly' => null,
    'label' => null,
    'map' => null,
    'move' => false,
    'allow-multiple' => false,
    'antenna' => null,
    'staging' => null,
    'no-pack' => false,
];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(room|ieee|profile|mqtt-profile|friendly|label|map|antenna)=(.+)$/', $arg, $m) === 1) {
        $opts[$m[1]] = $m[2];
    } elseif ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '--dry-run') {
        $opts['apply'] = false;
    } elseif ($arg === '--move') {
        $opts['move'] = true;
    } elseif ($arg === '--allow-multiple') {
        $opts['allow-multiple'] = true;
    } elseif ($arg === '--no-pack') {
        $opts['no-pack'] = true;
    } elseif ($arg === '--staging') {
        $opts['staging'] = true;
    } elseif ($arg === '--activate') {
        $opts['staging'] = false;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/radar-provision.php --room=<code> --ieee=<0x...> [--profile=<id>] "
            . "[--mqtt-profile=dev|prod] [--friendly=<nombre>] [--label=<texto>] [--move] [--allow-multiple] "
            . "[--antenna=<code>] [--staging|--activate] [--apply] [--map=/ruta] [--no-pack]\n"
            . "  --no-pack         alta sin pack (solo se vincula a la antena; fuerza --staging)\n"
            . "  --allow-multiple  compatibilidad: el segundo radar ya está permitido (máx. 2)\n"
            . "  --antenna         antena Zigbee (zigbee_antennas.code); por defecto la del perfil MQTT\n"
            . "  --staging         alta en banco: sus tramas no gobiernan la ocupación de la sala\n"
            . "  --activate        retira el modo banco (dispositivo instalado en su ubicación)\n";
        exit(0);
    } else {
        fwrite(STDERR, "[radar-provision] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

$log = static fn (string $m) => print("[radar-provision] {$m}\n");
$fail = static function (string $m) use ($log): void {
    $log('ERROR: ' . $m);
    exit(1);
};

$roomCode = (string) ($opts['room'] ?? '');
$ieee = strtolower((string) ($opts['ieee'] ?? ''));
$noPack = (bool) $opts['no-pack'];
if (preg_match('/^0x[0-9a-f]{16}$/', $ieee) !== 1) {
    $fail('uso: --ieee=<0x...> (y --room=<code> o --no-pack --antenna=<code>)');
}
if ($noPack && trim((string) ($opts['antenna'] ?? '')) === '') {
    $fail('--no-pack exige --antenna=<code>: sin pack solo se puede vincular a una antena');
}
if (!$noPack && $roomCode === '') {
    $fail('uso: --room=<code> --ieee=<0x...> (o --no-pack --antenna=<code>)');
}

$pdo = PdoFactory::make();
$repo = new DeviceRepository($pdo);
$existing = $repo->findByKindAndExternalId(Device::KIND_PRESENCE, $ieee);

$room = null;
if (!$noPack) {
    $stmt = $pdo->prepare(
        'SELECT r.id, r.code, r.pack_id, dp.code AS pack_code, dp.antenna_id AS pack_antenna_id
           FROM rooms r JOIN device_packs dp ON dp.id = r.pack_id
          WHERE r.code = :c LIMIT 1'
    );
    $stmt->execute([':c' => $roomCode]);
    $room = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($room === null) {
        $fail('sala no encontrada o sin pack: ' . $roomCode);
    }
} else {
    $log('modo sin pack: el dispositivo se vincula solo a la antena y queda en banco');
}

// Canal MQTT: el explícito manda; si no, el que ya tuviera el dispositivo
// (un radar de oficina debe seguir en `dev` al moverlo de pack). F181b: si hay
// antena y aún no hay perfil, se hereda el de la antena (`dev2`, `hotel`, ...).
$mqttProfile = (string) ($opts['mqtt-profile'] ?? '');
$previousProfile = is_array($existing?->meta ?? null) ? ($existing->meta['mqtt_profile'] ?? null) : null;
if ($mqttProfile === '') {
    $mqttProfile = is_string($previousProfile) && $previousProfile !== '' ? $previousProfile : '';
}
if ($mqttProfile !== '' && preg_match('/^[a-z0-9_-]{1,32}$/', $mqttProfile) !== 1) {
    $fail('--mqtt-profile no es un nombre de perfil válido');
}

// F147: antena dueña del canal. Explícita, o la única antena habilitada del
// perfil de pipeline. `devices.antenna_id` es la verdad por dispositivo; el
// pack conserva su antena.
$antenna = null;
$antennaCode = trim((string) ($opts['antenna'] ?? ''));
if ($antennaCode !== '') {
    $stmt = $pdo->prepare(
        'SELECT id, code, pipeline_profile, enabled, map_file FROM zigbee_antennas WHERE code = :c LIMIT 1'
    );
    $stmt->execute([':c' => $antennaCode]);
    $antenna = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($antenna === null) {
        $fail('antena no encontrada: ' . $antennaCode);
    }
    if ((int) $antenna['enabled'] !== 1) {
        $fail('antena deshabilitada: ' . $antennaCode);
    }
    // F181b: la antena manda en el canal. `prod` es el `.env` global; cualquier
    // otro perfil (`dev`, `dev2`, ...) tiene que coincidir con su pipeline.
    $expectedPipeline = (string) $antenna['pipeline_profile'];
    if ($mqttProfile === '') {
        $mqttProfile = $expectedPipeline === 'prod' ? 'prod' : $expectedPipeline;
    }
    if ($mqttProfile !== $expectedPipeline) {
        $fail('la antena ' . $antennaCode . ' usa perfil ' . $expectedPipeline
            . ', pero --mqtt-profile=' . $mqttProfile);
    }
} else {
    if ($noPack) {
        $fail('--no-pack exige --antenna=<code>');
    }
    if ($mqttProfile === '') {
        $mqttProfile = 'prod';
    }
    $expectedPipeline = $mqttProfile === 'dev' ? 'dev' : 'prod';
    $stmt = $pdo->prepare(
        'SELECT id, code, pipeline_profile, enabled, map_file FROM zigbee_antennas WHERE enabled = 1 AND pipeline_profile = :p'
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
if ($mqttProfile === '') {
    $mqttProfile = 'prod';
}
if ($antenna !== null) {
    $log('antena: ' . $antenna['code'] . ' (id ' . (int) $antenna['id'] . ', perfil ' . $antenna['pipeline_profile'] . ')');
    $packAntennaId = $room !== null && $room['pack_antenna_id'] !== null ? (int) $room['pack_antenna_id'] : null;
    if ($packAntennaId !== null && $packAntennaId !== (int) $antenna['id']) {
        $log('aviso: el pack ' . $room['pack_code'] . ' está vinculado a la antena ' . $packAntennaId
            . '; este dispositivo quedará en ' . $antenna['code']
            . ' hasta la puesta en marcha en su ubicación definitiva');
    }
}

$registry = RadarModelRegistry::default();
$resolver = new RadarProfileResolver($registry);

// El mapa de cada canal es distinto: producción (config local) vs DEV aislado.
$mapPath = (string) ($opts['map'] ?? '');
if ($mapPath === '') {
    // F181b: la antena conoce su mapa (`zigbee_antennas.map_file`). Es la
    // fuente correcta para cualquier perfil (`dev`, `dev2`, prod...).
    if ($antenna !== null && trim((string) ($antenna['map_file'] ?? '')) !== '') {
        $mapPath = (string) $antenna['map_file'];
    } elseif ($mqttProfile === 'dev') {
        $mapPath = (string) (Config::get('ZIGBEE_DEV_MAP_FILE') ?? '/etc/cerraduras/zigbee-dev-map.json');
    } else {
        $mapPath = (string) (Config::get('ZIGBEE_MQTT_MAP_FILE', 'config/zigbee2mqtt-devices.json') ?? 'config/zigbee2mqtt-devices.json');
    }
    if ($mapPath !== '' && $mapPath[0] !== '/') {
        $mapPath = dirname(__DIR__) . '/' . $mapPath;
    }
}

// 1) Identidad real del dispositivo en el broker (mensaje retenido
//    `zigbee2mqtt/bridge/devices`; solo lectura).
$identity = ['manufacturer' => null, 'model_id' => null, 'software_build_id' => null];
try {
    $profileEnv = ZigbeeMqttProfile::envForDevice(['mqtt_profile' => $mqttProfile === 'prod' ? null : $mqttProfile]);
    $node = (string) (Config::get('ZIGBEE_NODE_BIN', 'node') ?? 'node');
    $helper = dirname(__DIR__) . '/bin/zigbee-ingress/read-next.js';
    $process = proc_open(
        [$node, $helper, 'zigbee2mqtt/bridge/devices', '8'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__),
        ZigbeeMqttProfile::childEnv($profileEnv)
    );
    $raw = '';
    if (is_resource($process)) {
        fclose($pipes[0]);
        $raw = stream_get_contents($pipes[1]) ?: '';
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
    }
    $decoded = json_decode($raw, true);
    $devices = is_array($decoded['payload'] ?? null) ? $decoded['payload'] : (is_array($decoded) ? $decoded : []);
    if (is_array($devices)) {
        foreach ($devices as $entry) {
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
    }
} catch (Throwable $e) {
    $log('aviso: no se pudo leer bridge/devices (' . $e->getMessage() . '); sigue sin identidad');
}
$log('identidad: ' . json_encode($identity, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

$profile = $resolver->resolve($identity, $opts['profile'] !== null ? (string) $opts['profile'] : null);
$model = $registry->byId((string) $profile['id']) ?? $registry->defaultModel();
$log('perfil: ' . $profile['id'] . ' (' . $profile['status'] . ', por ' . $profile['resolved_by'] . ')');

// 2) Ficha del dispositivo.
// F181b: sin pack no hay comprobaciones de pack; solo antena y etiqueta. Un
// dispositivo que ya estaba en un pack solo deja de estarlo con `--move`.
if ($room === null) {
    $log('sin pack: no se aplican límites por pack');
    if ($existing !== null && $existing->packId !== null) {
        if (!$opts['move']) {
            $fail('el IEEE ' . $ieee . ' está en el pack ' . (int) $existing->packId
                . '. Usa --move para dejarlo sin pack.');
        }
        $log('movimiento: device ' . $existing->id . ' sale del pack ' . (int) $existing->packId
            . ' (queda solo en la antena, en banco)');
    }
} elseif ($existing !== null && $existing->packId !== null && (int) $existing->packId !== (int) $room['pack_id']) {
    if (!$opts['move']) {
        $fail('el IEEE ' . $ieee . ' ya existe en otro pack (' . $existing->packId . '). '
            . 'Usa --move para reasignarlo.');
    }
    $log('movimiento: device ' . $existing->id . ' de pack ' . (int) $existing->packId
        . ' → ' . (int) $room['pack_id']);
}
if ($room !== null && ($existing === null || (int) ($existing->packId ?? 0) !== (int) $room['pack_id'])) {
    // F181: dos radares equivalentes por pack STANDARD. El límite es 2; un
    // tercero se rechaza. `--allow-multiple` se mantiene por compatibilidad,
    // pero ya no es necesario para el segundo radar.
    $others = array_values(array_filter(
        $repo->findByPackAndKind((int) $room['pack_id'], Device::KIND_PRESENCE),
        static fn (Device $d): bool => $d->externalId !== $ieee
    ));
    if (count($others) >= RoomRadarResolver::MAX_RADARS) {
        $fail('el pack ' . $room['pack_code'] . ' ya tiene ' . count($others)
            . ' radares; el máximo es ' . RoomRadarResolver::MAX_RADARS
            . '. Retira uno antes de dar de alta otro.');
    }
    if ($others !== [] && $opts['allow-multiple']) {
        $log('segundo radar: el pack ' . $room['pack_code'] . ' ya tiene el radar '
            . $others[0]->id . ' (' . $others[0]->externalId . '); coexistencia autorizada');
    }
}

$meta = $existing !== null && is_array($existing->meta) ? $existing->meta : [];
$previousFriendly = is_string($meta['friendly_name'] ?? null) && $meta['friendly_name'] !== ''
    ? (string) $meta['friendly_name']
    : null;
// F181b: el broker manda en el nombre real. Un radar recién unido aparece con
// su IEEE aunque la ficha aún no lo tenga: sin esto no se renombraría nunca.
foreach (($devices ?? []) as $entry) {
    if (!is_array($entry) || strtolower((string) ($entry['ieee_address'] ?? '')) !== $ieee) {
        continue;
    }
    $brokerFriendly = trim((string) ($entry['friendly_name'] ?? ''));
    if ($brokerFriendly !== '') {
        $previousFriendly = $brokerFriendly;
    }
    break;
}
$friendly = is_string($opts['friendly']) && $opts['friendly'] !== ''
    ? (string) $opts['friendly']
    : ($previousFriendly ?? 'radar-' . strtolower(str_replace('0x', '', $ieee)));
$labelHint = is_string($opts['label'] ?? null) ? trim((string) $opts['label']) : '';
$label = $room !== null
    ? 'Radar · ' . $room['code']
    : 'Radar · ' . ($labelHint !== '' ? $labelHint : strtolower(str_replace('0x', '', $ieee)));
$meta = array_merge($meta, [
    'provider' => Device::TRANSPORT_ZIGBEE2MQTT,
    'model' => $model->family(),
    'friendly_name' => $friendly,
    'topic' => 'zigbee2mqtt/' . $friendly,
    'ieee' => $ieee,
    'identity' => array_merge($identity, ['seen_at' => gmdate('Y-m-d\TH:i:s\Z')]),
    'radar_profile' => $profile,
]);
// F147.1: modo banco. El dispositivo se da de alta y se vincula a su antena,
// pero no gobierna la ocupación hasta que esté físicamente instalado.
if ($noPack) {
    // F181b: un radar sin pack no debe gobernar ninguna sala. Se fuerza el modo
    // banco aunque no se pase `--staging`; `--activate` lo retira a mano.
    if ($opts['staging'] === false) {
        unset($meta['staging']);
        $log('staging: retirado a mano (--activate); el radar no tiene pack');
    } else {
        $meta['staging'] = true;
        $log('staging: activo (sin pack: las tramas no tocan ninguna sala)');
    }
} elseif ($opts['staging'] === true) {
    $meta['staging'] = true;
    $log('staging: activo (las tramas de presencia no tocan la ocupación de la sala)');
} elseif ($opts['staging'] === false) {
    unset($meta['staging']);
    $log('staging: retirado (dispositivo activo para ocupación)');
}
if ($mqttProfile !== 'prod' && $mqttProfile !== '') {
    $meta['mqtt_profile'] = $mqttProfile;
} else {
    unset($meta['mqtt_profile']);
}
// F181: etiqueta visible del radar dentro de la sala («Radar 1», «Radar 2»).
$radarLabel = is_string($opts['label'] ?? null) ? trim((string) $opts['label']) : '';
if ($radarLabel !== '') {
    $meta['radar_label'] = mb_substr($radarLabel, 0, 40);
} elseif ($existing === null && $room !== null) {
    // Sin etiqueta explícita, el número se asigna por orden de alta.
    $count = count($repo->findByPackAndKind((int) $room['pack_id'], Device::KIND_PRESENCE));
    $meta['radar_label'] = 'Radar ' . max(1, $count + 1);
}
if ($noPack && $radarLabel === '' && !isset($meta['radar_label'])) {
    $fail('--no-pack exige --label=<nombre> para identificar el radar en la antena');
}
$log('dispositivo: ' . ($existing === null ? 'crear' : 'actualizar ' . $existing->id) . ' topic ' . $meta['topic']);
$renameNeeded = $previousFriendly !== null && $previousFriendly !== $friendly;
if ($renameNeeded) {
    $log('renombrado Z2M: ' . $previousFriendly . ' → ' . $friendly);
}

$mapEntry = [
    'external_id' => $ieee,
    'entities' => [
        'presence' => [
            'sensor' => 'PRESENCE',
            'values' => ['true' => 'PRESENT', 'false' => 'ABSENT'],
        ],
    ],
    'radar_model' => $model->family(),
    'radar_profile' => $profile['id'],
];

if (!$opts['apply']) {
    $log('--dry-run: no se escribe nada.');
    exit(0);
}

if ($renameNeeded) {
    $profileEnv = ZigbeeMqttProfile::envForDevice(['mqtt_profile' => $mqttProfile === 'prod' ? null : $mqttProfile]);
    $node = (string) (Config::get('ZIGBEE_NODE_BIN', 'node') ?? 'node');
    $helper = dirname(__DIR__) . '/bin/zigbee-ingress/publish-request.js';
    $process = proc_open(
        [$node, $helper, 'device/rename', json_encode([
            'from' => (string) $previousFriendly,
            'to' => $friendly,
        ]), '15'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__),
        ZigbeeMqttProfile::childEnv($profileEnv)
    );
    $response = '';
    if (is_resource($process)) {
        fclose($pipes[0]);
        $response = trim(stream_get_contents($pipes[1]) ?: '');
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
    } else {
        $code = 1;
    }
    // F181b: el dispositivo pudo unirse con su IEEE como nombre (o ya haberse
    // renombrado a mano). Si el nombre destino ya existe en el broker, el
    // renombrado es idempotente: no hay nada que hacer.
    $targetExists = false;
    foreach (($devices ?? []) as $entry) {
        if (is_array($entry) && (string) ($entry['friendly_name'] ?? '') === $friendly) {
            $targetExists = true;
            break;
        }
    }
    $renameOk = ($code ?? 1) === 0
        || str_contains($response, 'already in use')
        || ($targetExists && str_contains($response, 'does not exist'));
    if (!$renameOk) {
        $fail('el broker no confirmó el renombrado: ' . ($response !== '' ? $response : 'sin respuesta'));
    }
    $log('Z2M: ' . ((($code ?? 1) === 0) ? 'renombrado confirmado' : 'el nombre ya estaba aplicado'));
}

$pdo->beginTransaction();
try {
    if ($existing === null) {
        $deviceId = $repo->insert(
            $room !== null ? (int) $room['pack_id'] : null,
            Device::KIND_PRESENCE,
            $ieee,
            $label,
            null,
            $meta,
            null,
            Device::TRANSPORT_ZIGBEE2MQTT
        );
    } else {
        $deviceId = $existing->id;
        $fields = [
            'label' => $label,
            'transport' => Device::TRANSPORT_ZIGBEE2MQTT,
        ];
        if ($room !== null) {
            $fields['pack_id'] = (int) $room['pack_id'];
        } elseif ($opts['move']) {
            // F181b: `--no-pack --move` retira el dispositivo de su pack.
            $fields['pack_id'] = null;
        }
        $repo->update($deviceId, $fields);
        $repo->updateMeta($deviceId, $meta);
    }
    // F147: la antena del canal es la verdad por dispositivo.
    if ($antenna !== null) {
        $pdo->prepare('UPDATE devices SET antenna_id = :a WHERE id = :id')
            ->execute([':a' => (int) $antenna['id'], ':id' => $deviceId]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $fail('no se pudo guardar el dispositivo: ' . $e->getMessage());
}

try {
    $res = DeviceMapFile::upsert($mapPath, (string) $meta['topic'], $mapEntry);
} catch (Throwable $e) {
    $fail('dispositivo guardado, pero el mapa falló: ' . $e->getMessage());
}

if ($renameNeeded && $previousFriendly !== null) {
    try {
        $removed = DeviceMapFile::remove($mapPath, 'zigbee2mqtt/' . $previousFriendly, $ieee);
        if ($removed['action'] === 'remove') {
            $log('mapa: entrada antigua eliminada (' . $previousFriendly . ')');
        }
    } catch (Throwable $e) {
        $log('aviso: no se pudo limpiar la entrada antigua del mapa: ' . $e->getMessage());
    }
}

$log('OK: dispositivo ' . $deviceId . ' → ' . $meta['topic'] . '; mapa ' . $res['action']);
$unitSuffix = match ($mqttProfile) {
    'prod', '' => '',
    'dev' => '-dev',
    default => '@' . $mqttProfile,
};
$log('Pendiente: reiniciar cerraduras-zigbee-ingress' . $unitSuffix
    . ' y cerraduras-zigbee-spool' . $unitSuffix . '.');
exit(0);
