<?php
declare(strict_types=1);

/**
 * bin/presence-capture.php — F139/TSK-139.04
 *
 * Activa o desactiva la ventana de captura de una sala: mientras esté activa
 * se guardan TODAS las tramas del sensor (calibración y pruebas guionizadas).
 * Fuera de ella solo se persisten transiciones.
 *
 * Uso:
 *   php bin/presence-capture.php --status
 *   php bin/presence-capture.php --room=201 --seconds=900 --reason=radar-studio
 *   php bin/presence-capture.php --room=201 --off
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Presence\PresenceCaptureWindow;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$roomId = 0;
$seconds = PresenceCaptureWindow::DEFAULT_SECONDS;
$reason = 'manual';
$off = false;
$status = false;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--room=')) {
        $roomId = (int) substr($arg, 7);
    } elseif (str_starts_with($arg, '--seconds=')) {
        $seconds = (int) substr($arg, 10);
    } elseif (str_starts_with($arg, '--reason=')) {
        $reason = substr($arg, 9);
    } elseif ($arg === '--off') {
        $off = true;
    } elseif ($arg === '--status') {
        $status = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/presence-capture.php [--status | --room=ID [--seconds=N] [--reason=TEXTO] | --room=ID --off]\n";
        exit(0);
    } else {
        fwrite(STDERR, "[presence-capture] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

$window = new PresenceCaptureWindow(
    (string) (Config::get('PRESENCE_CAPTURE_DIR') ?? (dirname(__DIR__) . '/run/presence-capture'))
);

if ($status) {
    $dir = (string) (Config::get('PRESENCE_CAPTURE_DIR') ?? (dirname(__DIR__) . '/run/presence-capture'));
    $files = glob(rtrim($dir, '/') . '/room-*.json') ?: [];
    if ($files === []) {
        echo "[presence-capture] sin ventanas\n";
        exit(0);
    }
    foreach ($files as $file) {
        $state = json_decode((string) file_get_contents($file), true) ?: [];
        $rid = (int) ($state['room_id'] ?? 0);
        echo sprintf(
            "[presence-capture] sala %d %s hasta %s (%s)\n",
            $rid,
            $window->isActive($rid) ? 'ACTIVA' : 'caducada',
            (string) ($state['expires_at'] ?? '?'),
            (string) ($state['reason'] ?? '?')
        );
    }
    exit(0);
}

if ($roomId <= 0) {
    fwrite(STDERR, "[presence-capture] falta --room=ID\n");
    exit(2);
}

if ($off) {
    $window->disable($roomId);
    echo "[presence-capture] sala {$roomId}: ventana desactivada\n";
    exit(0);
}

$state = $window->enable($roomId, $seconds, $reason);
echo sprintf(
    "[presence-capture] sala %d: captura ACTIVA hasta %s (%s)\n",
    $roomId,
    (string) $state['expires_at'],
    (string) $state['reason']
);
exit(0);
