#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * map-sse-slots.php — estado del semáforo SSE del plano (F149).
 *
 * Uso:
 *   php bin/map-sse-slots.php --count     # número de streams activos
 *   php bin/map-sse-slots.php --free      # exit 0 si no hay streams activos
 *   php bin/map-sse-slots.php --wait=30   # espera a que estén libres (máx 30 s)
 *
 * Se usa desde `api/bin/verify-f149.sh` para que las comprobaciones del
 * semáforo sean deterministas.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelMap\MapStreamGate;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$dir = dirname(__DIR__) . '/run/map-sse';
$max = (int) (Config::getInt('MAP_SSE_MAX_STREAMS', MapStreamGate::DEFAULT_MAX) ?? MapStreamGate::DEFAULT_MAX);
$gate = new MapStreamGate($dir, $max);

$mode = '--count';
$wait = 0;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--count' || $arg === '--free') {
        $mode = $arg;
    } elseif (preg_match('/^--wait=(\d+)$/', $arg, $m)) {
        $wait = (int) $m[1];
    }
}

$deadline = time() + $wait;
do {
    $active = $gate->active();
    if ($active === 0 || time() >= $deadline) {
        break;
    }
    usleep(500_000);
} while (true);

if ($mode === '--free') {
    echo $active === 0 ? "free\n" : "busy:{$active}\n";
    exit($active === 0 ? 0 : 1);
}

echo $active . "\n";
exit(0);
