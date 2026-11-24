<?php
declare(strict_types=1);

/**
 * bin/zigbee-pack-status.php — F147
 *
 * Revisión de solo lectura: por cada pack muestra la antena asignada, el estado
 * de la transferencia y, por dispositivo Zigbee, dónde está en la BD, en los
 * mapas de las antenas y en el broker (si --probe).
 *
 * Uso:
 *   php bin/zigbee-pack-status.php --all
 *   php bin/zigbee-pack-status.php --pack=HOTEL1 --probe
 *   php bin/zigbee-pack-status.php --all --json
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeeAntennaRepository;
use App\Infrastructure\Db\PdoFactory;
use App\Infrastructure\Zigbee\ZigbeeBridgeClient;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$packCode = null;
$json = false;
$probe = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--json') {
        $json = true;
    } elseif ($arg === '--probe') {
        $probe = true;
    } elseif (preg_match('/^--pack=(.+)$/', $arg, $m) === 1) {
        $packCode = $m[1];
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/zigbee-pack-status.php [--all] [--pack=<code>] [--probe] [--json]\n";
        exit(0);
    }
}

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    fwrite(STDERR, "[zigbee-pack-status] ERROR BD: " . $e->getMessage() . "\n");
    exit(1);
}

$antennaRepo = new ZigbeeAntennaRepository($pdo);
$antennas = $antennaRepo->findAll();
$profiles = [];
$maps = [];
$broker = [];
$bridge = new ZigbeeBridgeClient();
foreach ($antennas as $antenna) {
    $profiles[$antenna->id] = $antenna;
    $mapPath = $antenna->mapFile;
    if ($mapPath !== '' && $mapPath[0] !== '/') {
        $mapPath = dirname(__DIR__) . '/' . ltrim($mapPath, '/');
    }
    $ids = [];
    if (is_file($mapPath)) {
        $decoded = json_decode((string) @file_get_contents($mapPath), true);
        foreach (($decoded['devices'] ?? []) as $entry) {
            if (is_array($entry) && isset($entry['external_id'])) {
                $ids[strtolower((string) $entry['external_id'])] = true;
            }
        }
    }
    $maps[$antenna->id] = $ids;
    if ($probe) {
        try {
            $broker[$antenna->id] = [];
            foreach ($bridge->devices($antenna) as $entry) {
                $ieee = strtolower((string) ($entry['ieee_address'] ?? ''));
                if ($ieee !== '') {
                    $broker[$antenna->id][$ieee] = (string) ($entry['interview_state'] ?? '');
                }
            }
        } catch (Throwable $e) {
            $broker[$antenna->id] = null;
        }
    }
}

$sql = 'SELECT dp.id, dp.code, dp.antenna_id, dp.pending_antenna_id, dp.antenna_state,
               r.code AS room_code
          FROM device_packs dp
          LEFT JOIN rooms r ON r.pack_id = dp.id';
$params = [];
if ($packCode !== null && $packCode !== '') {
    $sql .= ' WHERE dp.code = :c';
    $params[':c'] = $packCode;
}
$sql .= ' ORDER BY dp.code';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$packs = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$devStmt = $pdo->prepare(
    "SELECT d.id, d.kind, d.external_id, d.label, d.antenna_id,
            JSON_UNQUOTE(JSON_EXTRACT(d.meta_json, '$.friendly_name')) AS friendly
       FROM devices d
      WHERE d.pack_id = :pid AND d.transport = 'ZIGBEE2MQTT'
      ORDER BY FIELD(d.kind, 'PROXIMITY', 'PRESENCE', 'SWITCH'), d.id"
);

$out = [];
$consistencyService = new \App\Domain\Zigbee\ZigbeeAntennaConsistency($pdo);
foreach ($packs as $pack) {
    $devStmt->execute([':pid' => (int) $pack['id']]);
    $devices = [];
    foreach ($devStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $d) {
        $ieee = strtolower((string) $d['external_id']);
        $deviceAntenna = $d['antenna_id'] !== null ? (int) $d['antenna_id'] : null;
        $inMaps = [];
        foreach ($maps as $aid => $ids) {
            if (isset($ids[$ieee])) {
                $inMaps[] = $profiles[$aid]->code;
            }
        }
        $inBroker = [];
        if ($probe) {
            foreach ($broker as $aid => $list) {
                if (is_array($list) && array_key_exists($ieee, $list)) {
                    $inBroker[] = $profiles[$aid]->code;
                }
            }
        }
        $devices[] = [
            'device_id' => (int) $d['id'],
            'kind' => $d['kind'],
            'ieee' => $ieee,
            'friendly' => $d['friendly'],
            'antenna_id' => $deviceAntenna,
            'antenna' => $deviceAntenna !== null && isset($profiles[$deviceAntenna])
                ? $profiles[$deviceAntenna]->code : null,
            'maps' => $inMaps,
            'brokers' => $inBroker,
            'consistent' => $deviceAntenna !== null
                && in_array($profiles[$deviceAntenna]->code ?? '', $inMaps, true)
                && (!$probe || in_array($profiles[$deviceAntenna]->code ?? '', $inBroker, true)),
        ];
    }
    $assigned = $pack['antenna_id'] !== null && isset($profiles[(int) $pack['antenna_id']])
        ? $profiles[(int) $pack['antenna_id']]->code : null;
    $pending = $pack['pending_antenna_id'] !== null && isset($profiles[(int) $pack['pending_antenna_id']])
        ? $profiles[(int) $pack['pending_antenna_id']]->code : null;

    // F153: qué dice la antena de verdad de cada dispositivo del pack.
    $consistency = null;
    $states = [];
    if ($pack['antenna_id'] !== null && isset($profiles[(int) $pack['antenna_id']])) {
        $antenna = $profiles[(int) $pack['antenna_id']];
        try {
            $consistency = $probe
                ? $consistencyService->forAntenna($antenna)
                : $consistencyService->cachedForAntenna($antenna);
            foreach (($consistency['devices'] ?? []) as $entry) {
                $states[strtolower((string) $entry['ieee'])] = (string) $entry['state'];
            }
        } catch (Throwable $e) {
            $consistency = ['ok' => null, 'error' => $e->getMessage()];
        }
    }
    foreach ($devices as &$d) {
        $d['consistency'] = $states[$d['ieee']] ?? null;
    }
    unset($d);
    $out[] = [
        'pack' => $pack['code'],
        'room' => $pack['room_code'],
        'antenna' => $assigned,
        'pending_antenna' => $pending,
        'state' => $pack['antenna_state'],
        'consistency' => $consistency !== null ? [
            'ok' => $consistency['ok'] ?? null,
            'checked_at' => $consistency['checked_at'] ?? null,
            'cached' => $consistency['cached'] ?? false,
            'warning' => $consistency['error'] ?? null,
        ] : null,
        'devices' => $devices,
    ];
}

if ($json) {
    echo json_encode(['items' => $out], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

foreach ($out as $pack) {
    printf(
        "%-14s sala=%-12s antena=%-12s estado=%-10s pendiente=%s\n",
        $pack['pack'],
        (string) $pack['room'],
        (string) $pack['antenna'],
        $pack['state'],
        (string) $pack['pending_antenna']
    );
    foreach ($pack['devices'] as $d) {
        printf(
            "  %-10s %-20s %-24s antena=%-10s mapas=%-20s brokers=%-10s %s%s\n",
            $d['kind'],
            $d['ieee'],
            (string) $d['friendly'],
            (string) $d['antenna'],
            implode(',', $d['maps']),
            implode(',', $d['brokers']),
            $d['consistent'] ? 'OK' : 'REVISAR',
            $d['consistency'] !== null ? ' · antena=' . $d['consistency'] : ''
        );
    }
}
exit(0);
