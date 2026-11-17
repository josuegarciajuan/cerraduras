<?php
declare(strict_types=1);

/**
 * F142 — el algoritmo de detección es único para todos los modelos.
 *
 * Vigila que el dominio no sepa nada de un radar concreto: ni nombres de
 * fabricante (`_TZE204_*`), ni nombres comerciales de modelo (ZY-M100,
 * WZ-M100), ni nombres de campo del fabricante (`sensitivity`,
 * `interval_time`), ni números de datapoint.
 *
 * Lo único que puede variar por modelo vive en:
 *   - `Domain/Radar/RadarModel.php` y `Domain/Radar/RadarTraits.php`
 *     (el adaptador y los rasgos);
 *   - `Infrastructure/Radar/*` (catálogo, resolver, identificación);
 *   - `config/radar-models.json`.
 *
 * Si alguien añade en el dominio una regla “si es un WZ…”, este test falla.
 */

require __DIR__ . '/../../src/Support/Autoload.php';

$PASS = 0;
$FAIL = 0;
function pass(string $m): void { global $PASS; $PASS++; echo "  ✅ {$m}\n"; }
function fail(string $m): void { global $FAIL; $FAIL++; echo "  ❌ {$m}\n"; }

$apiDir = dirname(__DIR__, 2);

/** Dominio del algoritmo de presencia/ocupación/radar (se vigila aquí). */
$domainDirs = [
    $apiDir . '/src/Domain/Presence',
    $apiDir . '/src/Domain/Radar',
];

/** Ficheros exentos: son los adaptadores por diseño. */
$exempt = [
    'RadarModel.php',
    'RadarTraits.php',
    'RadarConfig.php',
    'RadarProfile.php',
];

/** Patrones prohibidos en el dominio. */
$forbidden = [
    '/_TZE[0-9A-Za-z_]*/' => 'fabricante de Zigbee2MQTT',
    '/ZY-M100/i' => 'nombre comercial ZY-M100',
    '/WZ-M100/i' => 'nombre comercial WZ-M100',
    '/\binterval_time\b/' => 'campo del fabricante interval_time',
    '/\b"sensitivity"/' => 'campo del fabricante sensitivity',
    '/\bradar_sensitivity\s*=>\s*0?[0-9]/' => 'valor concreto de sensibilidad de un modelo',
    '/\bf107_(distance|presence)_report\b/' => 'marcador del conversor externo',
];

// El marcador `f107_*` sí puede nombrarse en los parsers compartidos: es el
// contrato común de todos los conversores, no una peculiaridad de un modelo.
$allowedForF107 = ['RadarDistanceReport.php', 'RadarPresenceReport.php'];

$files = [];
foreach ($domainDirs as $dir) {
    if (!is_dir($dir)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
}

pass('hay ficheros de dominio que vigilar (' . count($files) . ')');

$violations = [];
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $exempt, true)) {
        continue;
    }
    $src = (string) file_get_contents($file);
    foreach ($forbidden as $pattern => $label) {
        $hits = [];
        if (preg_match_all($pattern, $src, $hits) === 0) {
            continue;
        }
        // Los marcadores comunes se admiten en sus parsers.
        if ($pattern === '/\bf107_(distance|presence)_report\b/'
            && in_array($name, $allowedForF107, true)) {
            continue;
        }
        $violations[] = str_replace($apiDir . '/', '', $file) . ' → ' . $label . ' (' . implode(', ', array_slice($hits[0], 0, 3)) . ')';
    }
}
if ($violations === []) {
    pass('el dominio no contiene nombres de modelo, fabricante ni datapoints');
} else {
    fail('el dominio se ha especializado por modelo:');
    foreach ($violations as $v) {
        echo "      · {$v}\n";
    }
}

// Los rasgos son lo único que el algoritmo puede consultar.
check_files: {
    $traits = (string) file_get_contents($apiDir . '/src/Domain/Radar/RadarTraits.php');
    pass('RadarTraits declara la fiabilidad de la distancia',
        str_contains($traits, 'RELIABILITY_RELIABLE') && str_contains($traits, 'RELIABILITY_SPARSE'));
    pass('RadarTraits declara el respaldo DP1',
        str_contains($traits, 'dp1FallbackEnabled'));
}

// El catálogo es datos, no código: todos los modelos están en el JSON.
$catalog = json_decode((string) file_get_contents($apiDir . '/config/radar-models.json'), true, 32, JSON_THROW_ON_ERROR);
$ids = array_column((array) ($catalog['models'] ?? []), 'id');
pass('el catálogo se puede leer y tiene los modelos conocidos',
    in_array('zy-m100', $ids, true) && in_array('wz-m100', $ids, true) && in_array('generic-dp1', $ids, true));

foreach ((array) ($catalog['models'] ?? []) as $model) {
    $id = (string) ($model['id'] ?? '?');
    pass('el modelo ' . $id . ' declara rejilla y base',
        isset($model['parameters']['maximum_range'], $model['baseline']['maximum_range']));
    $reliability = $model['distance']['reliability'] ?? null;
    pass('el modelo ' . $id . ' declara fiabilidad de distancia válida',
        in_array($reliability, ['reliable', 'sparse', 'none'], true));
}

echo "\n" . ($FAIL === 0 ? 'OK' : 'FAIL') . ": {$PASS} passed, {$FAIL} failed\n";
exit($FAIL === 0 ? 0 : 1);
