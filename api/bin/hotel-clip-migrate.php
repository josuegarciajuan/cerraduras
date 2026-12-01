<?php
declare(strict_types=1);

/**
 * bin/hotel-clip-migrate.php — F192.
 *
 * Sube al almacén remoto los clips del hotel que aún viven en disco local.
 * Solo tiene efecto con `--apply`; sin él es un dry-run que informa de cuántos
 * clips y bytes se moverían.
 *
 * Reglas:
 *   - Los clips con más de HOTEL_CAMERA_RETENTION_DAYS días no se suben: se
 *     purgan en local (o se dejan para la retención, con --keep-expired).
 *   - Un clip que falla no se pierde: queda LOCAL con intento anotado.
 *   - Reanudable: volver a ejecutarlo continúa donde se quedó.
 *
 * Uso:
 *   php bin/hotel-clip-migrate.php                    # dry-run
 *   php bin/hotel-clip-migrate.php --apply            # sube
 *   php bin/hotel-clip-migrate.php --apply --limit=100 --keep-expired
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelCameras\HotelClipStore;
use App\Domain\HotelCameras\HotelClipStoreFactory;
use App\Domain\HotelCameras\HotelClipUploader;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = getopt('', ['apply', 'limit:', 'keep-expired', 'purge-expired', 'help']);
if (isset($opts['help'])) {
    fwrite(STDOUT, "Uso: php bin/hotel-clip-migrate.php [--apply] [--limit=N] [--keep-expired]\n");
    exit(0);
}

$apply = array_key_exists('apply', $opts);
$limit = max(1, min(5000, (int) ($opts['limit'] ?? 500)));
$keepExpired = array_key_exists('keep-expired', $opts);
$api = dirname(__DIR__);
$storageRoot = $api . '/data/hotel-cameras';
$days = Config::getInt('HOTEL_CAMERA_RETENTION_DAYS', 30) ?? 30;

$mode = HotelClipStoreFactory::mode();
if ($mode === HotelClipStore::MODE_LOCAL) {
    fwrite(STDERR, "[hotel-clip-migrate] HOTEL_CAMERA_STORAGE_MODE=local: no hay almacén remoto configurado\n");
    exit(2);
}

$pdo = PdoFactory::make();
$store = HotelClipStoreFactory::make($api);
$log = static function (string $m): void {
    fwrite(STDOUT, '[hotel-clip-migrate] ' . $m . "\n");
};

// Inventario previo (solo lectura).
$stmt = $pdo->prepare(
    "SELECT cl.id, cl.file_path, cl.requested_at, cl.stop_after, cl.size_bytes, c.code AS camera_code
       FROM hotel_camera_clips cl
       JOIN hotel_cameras c ON c.id = cl.camera_id
      WHERE cl.status = 'SAVED'
        AND cl.storage_state IN ('LOCAL','UPLOAD_FAILED')
        AND cl.file_path IS NOT NULL AND cl.file_path <> ''
      ORDER BY cl.id ASC"
);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$expired = [];
$pending = [];
$cutoff = time() - $days * 86400;
foreach ($rows as $row) {
    $at = strtotime((string) ($row['stop_after'] ?? '') . ' UTC');
    $isExpired = $at !== false && $at < $cutoff;
    if ($isExpired && !$keepExpired) {
        $expired[] = $row;
    } else {
        $pending[] = $row;
    }
}

$pendingBytes = 0;
foreach ($pending as $row) {
    $pendingBytes += (int) ($row['size_bytes'] ?? 0);
}
$log(sprintf(
    'modo=%s pendientes=%d (%d MB) caducados=%d (no se suben: %s)',
    $mode,
    count($pending),
    intdiv($pendingBytes, 1048576),
    count($expired),
    $keepExpired ? 'conservados' : 'se purgan'
));

if (!$apply) {
    $log('dry-run: nada modificado. Usa --apply para subir.');
    exit(0);
}

// Caducados: no se suben; se marcan DELETED para que la retención limpie.
$purged = 0;
foreach ($expired as $row) {
    $abs = $row['file_path'][0] === '/' ? (string) $row['file_path'] : $api . '/' . (string) $row['file_path'];
    if (is_file($abs)) {
        @unlink($abs);
    }
    $pdo->prepare("UPDATE hotel_camera_clips SET status='DELETED', file_path=NULL, poster_path=NULL WHERE id=:id")
        ->execute([':id' => (int) $row['id']]);
    $purged++;
}
if ($purged > 0) {
    $log(sprintf('purgados %d clips caducados', $purged));
}

$uploader = new HotelClipUploader(
    $pdo,
    $store,
    $storageRoot,
    Config::getInt('HOTEL_CAMERA_UPLOAD_GRACE_SECONDS', 5) ?? 5,
    Config::getInt('HOTEL_CAMERA_UPLOAD_RETRY_MAX', 8) ?? 8,
    $log
);

$done = 0;
$failed = 0;
$bytes = 0;
while (true) {
    $stats = $uploader->runOnce(min($limit, 50), true);
    $done += $stats['uploaded'];
    $failed += $stats['failed'];
    $bytes += $stats['bytes'];
    if ($stats['uploaded'] === 0 && $stats['failed'] === 0) {
        break;
    }
    if ($done >= $limit) {
        break;
    }
}

$log(sprintf('subidos=%d fallos=%d bytes=%d', $done, $failed, $bytes));
exit($failed > 0 ? 1 : 0);
