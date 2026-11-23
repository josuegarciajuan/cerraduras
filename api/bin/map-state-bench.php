#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * map-state-bench.php — F149 / RF-585.
 *
 * Mide el coste de `MapStateService::state()` (vista de todas las salas) y de
 * `fingerprint()` (latido del SSE). Usa la base de datos real en modo lectura.
 *
 * Uso:
 *   php bin/map-state-bench.php [--n=50] [--layout=viavalentia]
 *
 * Sale con código 1 si el p95 supera los umbrales del plan
 * (< 80 ms para la vista y < 15 ms para el fingerprint).
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelMap\MapStateService;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$n = 50;
$layout = 'viavalentia';
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--n=(\d+)$/', $arg, $m)) {
        $n = max(5, (int) $m[1]);
    } elseif (preg_match('/^--layout=(.+)$/', $arg, $m)) {
        $layout = $m[1];
    }
}

$pdo = PdoFactory::make();
$service = new MapStateService($pdo);

$stateTimes = [];
$fingerTimes = [];
$rooms = 0;
for ($i = 0; $i < $n; $i++) {
    $t = microtime(true);
    $state = $service->state($layout);
    $stateTimes[] = (microtime(true) - $t) * 1000;
    $rooms = count($state['state']['rooms']);

    $t = microtime(true);
    $service->fingerprint($layout);
    $fingerTimes[] = (microtime(true) - $t) * 1000;
}

$pct = static function (array $values, float $p): float {
    sort($values);
    $idx = (int) floor((count($values) - 1) * $p);
    return $values[$idx];
};

$stateP50 = $pct($stateTimes, 0.50);
$stateP95 = $pct($stateTimes, 0.95);
$fingerP50 = $pct($fingerTimes, 0.50);
$fingerP95 = $pct($fingerTimes, 0.95);

printf("layout=%s rooms=%d n=%d\n", $layout, $rooms, $n);
printf("state:       p50=%.1f ms  p95=%.1f ms  (umbral 80 ms)\n", $stateP50, $stateP95);
printf("fingerprint: p50=%.1f ms  p95=%.1f ms  (umbral 15 ms)\n", $fingerP50, $fingerP95);

$ok = $stateP95 < 80.0 && $fingerP95 < 15.0;
echo $ok ? "OK: rendimiento dentro de umbral\n" : "FAIL: rendimiento por encima del umbral\n";
exit($ok ? 0 : 1);
