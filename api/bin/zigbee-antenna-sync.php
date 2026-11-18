<?php
declare(strict_types=1);

/**
 * bin/zigbee-antenna-sync.php — F147
 *
 * Materializa las antenas de la BD en el host:
 *   - --check   muestra perfiles y si el runtime está al día
 *   - --apply   escribe /etc/cerraduras/zigbee-antennas.json
 *   - --code=X --apply  además escribe env y arranca unidades plantilla
 *
 * Las antenas `prod`/`dev` solo actualizan el registro runtime; sus unidades no
 * se reinician.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeeAntennaRepository;
use App\Infrastructure\Db\PdoFactory;
use App\Infrastructure\Zigbee\AntennaPipeline;
use App\Infrastructure\Zigbee\AntennaRuntimeConfig;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$apply = false;
$start = false;
$code = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif ($arg === '--check' || $arg === '--dry-run') {
        $apply = false;
    } elseif ($arg === '--start') {
        $start = true;
    } elseif (preg_match('/^--code=(.+)$/', $arg, $m) === 1) {
        $code = $m[1];
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/zigbee-antenna-sync.php [--check|--apply] [--code=<code>] [--start]\n";
        exit(0);
    }
}

$log = static fn (string $m) => print("[zigbee-antenna-sync] {$m}\n");

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    $log('ERROR: BD no disponible: ' . $e->getMessage());
    exit(1);
}

$repo = new ZigbeeAntennaRepository($pdo);
$all = $repo->findAll();
$runtime = new AntennaRuntimeConfig();
$pipeline = new AntennaPipeline($repo, $runtime);

$log('runtime: ' . $runtime->path());
foreach ($all as $antenna) {
    $log(sprintf(
        '%-12s perfil=%-10s servidor=%-10s broker=%s:%d prefijo=%s unidades=%s/%s aplicado=%s',
        $antenna->code,
        $antenna->pipelineProfile,
        (string) $antenna->serverName,
        $antenna->mqttHost,
        $antenna->mqttPort,
        $antenna->topicPrefix,
        $antenna->ingressUnit,
        $antenna->spoolUnit,
        $antenna->configAppliedAt ?? 'pendiente'
    ));
}

if ($code !== null) {
    $antenna = $repo->findByCode($code);
    if ($antenna === null) {
        $log('ERROR: antena no encontrada: ' . $code);
        exit(1);
    }
    if (!$apply) {
        $log('dry-run: se aplicaría ' . $antenna->code . ' (' . $antenna->pipelineProfile . ')');
        exit(0);
    }
    try {
        $result = $pipeline->apply($antenna, $start);
        $repo->update($antenna->id, ['config_applied_at' => gmdate('Y-m-d H:i:s.v')]);
        $log('aplicada ' . $antenna->code . ': ' . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    } catch (Throwable $e) {
        $log('ERROR: ' . $e->getMessage());
        exit(1);
    }
    exit(0);
}

if (!$apply) {
    $doc = AntennaRuntimeConfig::build($all);
    $log('perfiles que se escribirían: ' . implode(', ', array_keys($doc['antennas'] ?? [])));
    exit(0);
}

try {
    $result = $pipeline->syncRuntime();
    $log('runtime escrito: ' . $result['runtime_path'] . ' (' . $result['profiles'] . ' perfiles)');
} catch (Throwable $e) {
    $log('ERROR: ' . $e->getMessage());
    exit(1);
}
exit(0);
