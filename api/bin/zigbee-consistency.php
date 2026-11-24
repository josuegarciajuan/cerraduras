<?php
declare(strict_types=1);

/**
 * bin/zigbee-consistency.php — F153
 *
 * Comprobación de solo lectura: ¿lo que la base de datos cree que está en cada
 * antena coincide con lo que Zigbee2MQTT tiene realmente?
 *
 * Motivo: el 2026-11-24 el sensor de puerta de HOTEL1 se dio por vinculado y la
 * transferencia terminó COMPLETED; 12 s después había salido de la red y el
 * asistente de /sensores se quedó esperando.
 *
 * Uso:
 *   php bin/zigbee-consistency.php                  # todas las antenas (caché)
 *   php bin/zigbee-consistency.php --probe          # todas, leyendo el broker
 *   php bin/zigbee-consistency.php --antenna=hotel-1 --probe
 *   php bin/zigbee-consistency.php --json
 *   php bin/zigbee-consistency.php --refresh        # refresca la caché del worker
 *
 * Sin Tuya, sin publicar MQTT y sin escribir en BD.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeeAntennaConsistency;
use App\Domain\Zigbee\ZigbeeAntennaRepository;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$json = false;
$probe = false;
$refresh = false;
$antennaCode = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--json') {
        $json = true;
    } elseif ($arg === '--probe') {
        $probe = true;
    } elseif ($arg === '--refresh') {
        $refresh = true;
    } elseif (preg_match('/^--antenna=(.+)$/', $arg, $m) === 1 || preg_match('/^--antena=(.+)$/', $arg, $m) === 1) {
        $antennaCode = $m[1];
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/zigbee-consistency.php [--probe] [--antenna=<code>] [--refresh] [--json]\n";
        exit(0);
    }
}

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    fwrite(STDERR, '[zigbee-consistency] ERROR BD: ' . $e->getMessage() . "\n");
    exit(1);
}

$service = new ZigbeeAntennaConsistency($pdo);
$repo = new ZigbeeAntennaRepository($pdo);

if ($refresh) {
    $report = $service->refreshCache(0);
    if ($json) {
        echo json_encode($report, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo 'Caché refrescada: ' . $report['refreshed'] . " antena(s)\n";
    }
    exit(0);
}

$payloads = [];
if ($antennaCode !== null) {
    $found = null;
    foreach ($repo->findAll() as $antenna) {
        if (strcasecmp($antenna->code, $antennaCode) === 0
            || strcasecmp($antenna->externalName, $antennaCode) === 0
        ) {
            $found = $antenna;
            break;
        }
    }
    if ($found === null) {
        fwrite(STDERR, "[zigbee-consistency] antena no encontrada: {$antennaCode}\n");
        exit(2);
    }
    $payloads[] = $probe ? $service->forAntenna($found) : $service->cachedForAntenna($found);
} else {
    $all = $service->all(['cache' => !$probe]);
    $payloads = $all['antennas'];
}

if ($json) {
    echo json_encode(['antennas' => $payloads], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

$bad = 0;
foreach ($payloads as $payload) {
    $name = (string) ($payload['antenna']['external_name'] ?? $payload['antenna']['code'] ?? '?');
    $ok = $payload['ok'] ?? null;
    $checked = (string) ($payload['checked_at'] ?? 'sin dato');
    $cached = !empty($payload['cached']) ? ' [caché]' : '';
    echo '== ' . $name . ' — ' . ($ok === true ? 'OK' : ($ok === null ? 'SIN DATO' : 'INCOHERENTE'))
        . ' (' . $checked . $cached . ")\n";
    if (($payload['error'] ?? null) !== null && ($payload['error'] ?? '') !== '') {
        echo '   ! ' . $payload['error'] . "\n";
    }
    foreach (($payload['devices'] ?? []) as $device) {
        $state = (string) ($device['state'] ?? '');
        $mark = in_array($state, ['OK', 'SILENT'], true) ? ' ' : '!';
        echo '  ' . $mark . ' ' . str_pad($state, 22)
            . str_pad((string) ($device['kind'] ?? ''), 10)
            . (string) ($device['label'] ?? '') . '  ' . (string) ($device['ieee'] ?? '') . "\n";
        foreach (($device['notes'] ?? []) as $note) {
            echo '      - ' . $note . "\n";
        }
    }
    if (($payload['ok'] ?? false) !== true) {
        $bad++;
    }
}

exit($bad > 0 ? 3 : 0);
