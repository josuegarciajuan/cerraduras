<?php
declare(strict_types=1);

/**
 * bin/hotel-clip-uploader.php — F192.
 *
 * Sube al almacén remoto (`mail`) los clips del hotel ya cerrados y verifica
 * la copia antes de borrar el MP4 local. Lo supervisa systemd como
 * `cerraduras-worker@hotel-clip-uploader` (worker-loop.sh, cada 2 s).
 *
 * - Modo `local`: no hace nada (el fichero se queda en disco).
 * - Modo `shadow`: sube y verifica, pero no borra el local.
 * - Modo `remote`: sube, verifica y borra el MP4 local. El póster se queda.
 *
 * Si el nodo no responde, los clips se acumulan en local sin perderse: el
 * worker reintenta con espera exponencial y `health/deep` publica la cola.
 *
 * Uso:
 *   php bin/hotel-clip-uploader.php            # bucle (systemd)
 *   php bin/hotel-clip-uploader.php --once     # una pasada (tests/CLI)
 *   php bin/hotel-clip-uploader.php --once --limit=50 --retry-failed
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelCameras\HotelClipStore;
use App\Domain\HotelCameras\HotelClipStoreFactory;
use App\Domain\HotelCameras\HotelClipUploader;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = getopt('', ['once', 'limit:', 'retry-failed', 'help', 'verbose', 'mode:', 'clip-id:']);
if (isset($opts['help'])) {
    fwrite(STDOUT, "Uso: php bin/hotel-clip-uploader.php [--once] [--limit=20] [--retry-failed] [--verbose]\n");
    fwrite(STDOUT, "     [--mode=local|shadow|remote] [--clip-id=N]\n");
    exit(0);
}
// --mode y --clip-id existen para operación y pruebas: no tocan el .env.
$modeOverride = isset($opts['mode']) ? strtolower((string) $opts['mode']) : null;
$onlyClipId = isset($opts['clip-id']) ? (int) $opts['clip-id'] : null;

$once = array_key_exists('once', $opts);
$verbose = array_key_exists('verbose', $opts);
$limit = max(1, min(200, (int) ($opts['limit'] ?? 20)));
$retryFailed = array_key_exists('retry-failed', $opts);

$log = static function (string $msg) use ($verbose): void {
    if ($verbose) {
        fwrite(STDOUT, '[hotel-clip-uploader] ' . gmdate('Y-m-d H:i:s') . ' ' . $msg . "\n");
    }
};

$storageRoot = dirname(__DIR__) . '/data/hotel-cameras';
$grace = Config::getInt('HOTEL_CAMERA_UPLOAD_GRACE_SECONDS', 5) ?? 5;
$maxAttempts = Config::getInt('HOTEL_CAMERA_UPLOAD_RETRY_MAX', 8) ?? 8;
$maxQueueMb = Config::getInt('HOTEL_CAMERA_UPLOAD_MAX_QUEUE_MB', 2048) ?? 2048;

$mode = $modeOverride ?? HotelClipStoreFactory::mode();
if ($mode === HotelClipStore::MODE_LOCAL) {
    if ($once) {
        fwrite(STDOUT, "[hotel-clip-uploader] modo local: no hay nada que subir\n");
        exit(0);
    }
    // Sin almacén configurado el worker no tiene trabajo: no se queda girando
    // en vacío contra la BD; systemd lo mantiene vivo y solo comprueba cada minuto.
    while (true) {
        sleep(60);
    }
}

$store = HotelClipStoreFactory::make(dirname(__DIR__), $modeOverride);
$pdo = PdoFactory::make();

$uploader = new HotelClipUploader($pdo, $store, $storageRoot, $grace, $maxAttempts, $log, null, $onlyClipId);

if ($once) {
    $uploader->resetStale();
    $stats = $uploader->runOnce($limit, $retryFailed);
    fwrite(STDOUT, sprintf(
        "[hotel-clip-uploader] modo=%s subidos=%d fallos=%d saltados=%d bytes=%d\n",
        $store->mode(),
        $stats['uploaded'],
        $stats['failed'],
        $stats['skipped'],
        $stats['bytes']
    ));
    exit($stats['failed'] > 0 ? 1 : 0);
}

$backoff = 0;
while (true) {
    try {
        $uploader->resetStale();
        $stats = $uploader->runOnce($limit, $retryFailed);
        $didWork = $stats['uploaded'] > 0 || $stats['failed'] > 0;

        // Aviso de cola: nunca se para la grabación, pero se deja rastro.
        $pendingBytes = (int) $pdo->query(
            "SELECT COALESCE(SUM(size_bytes), 0) FROM hotel_camera_clips
              WHERE storage_state = 'LOCAL' AND status = 'SAVED'"
        )->fetchColumn();
        if ($pendingBytes > $maxQueueMb * 1024 * 1024) {
            $log(sprintf('cola local por encima del tope: %d MB (tope %d MB)', intdiv($pendingBytes, 1048576), $maxQueueMb));
        }

        if ($stats['failed'] > 0) {
            $backoff = min(300, max(5, $backoff * 2));
        } else {
            $backoff = 0;
        }
        sleep($didWork ? 1 : ($backoff > 0 ? $backoff : 5));
    } catch (Throwable $e) {
        $log('error: ' . $e->getMessage());
        sleep(10);
    }
}
