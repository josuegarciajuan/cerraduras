<?php
declare(strict_types=1);

/**
 * bin/hotel-clip-audit.php — F192.
 *
 * Solo lectura. Compara lo que dice la base con lo que hay en el almacén y en
 * el disco local:
 *
 *   - REMOTE/COMPRESSED sin fichero en el nodo   → `missing_remote`
 *   - LOCAL con fichero local ausente            → `missing_local`
 *   - fichero en el nodo sin fila en la base     → `orphan_remote`
 *   - fichero local sin fila en la base          → `orphan_local`
 *
 * Con `--sync-meta` actualiza `storage_state=COMPRESSED`, `bytes_final` y
 * `compressed_at` para los clips que el nodo ya recomprimió (una pasada diaria
 * basta). Sin ese flag no escribe nada.
 *
 * Uso:
 *   php bin/hotel-clip-audit.php [--json] [--sync-meta] [--limit=2000]
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelCameras\HotelClipPath;
use App\Domain\HotelCameras\HotelClipStore;
use App\Domain\HotelCameras\HotelClipStoreFactory;
use App\Domain\HotelCameras\HotelCameraRepository;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = getopt('', ['json', 'sync-meta', 'limit:', 'help']);
if (isset($opts['help'])) {
    fwrite(STDOUT, "Uso: php bin/hotel-clip-audit.php [--json] [--sync-meta] [--limit=2000]\n");
    exit(0);
}
$asJson = array_key_exists('json', $opts);
$sync = array_key_exists('sync-meta', $opts);
$limit = max(1, min(20000, (int) ($opts['limit'] ?? 2000)));
$api = dirname(__DIR__);
$storageRoot = $api . '/data/hotel-cameras';

$mode = HotelClipStoreFactory::mode();
$pdo = PdoFactory::make();
$repo = new HotelCameraRepository($pdo);

$report = [
    'mode' => $mode,
    'checked' => 0,
    'missing_remote' => [],
    'missing_local' => [],
    'orphan_remote' => [],
    'orphan_local' => [],
    'compressed_synced' => 0,
    'errors' => [],
];

$store = $mode === HotelClipStore::MODE_LOCAL ? null : HotelClipStoreFactory::make($api);

// 1. Filas remotas: ¿sigue su fichero en el nodo?
$remoteRows = $pdo->query(
    "SELECT cl.id, cl.storage_state, cl.remote_path, cl.camera_code, cl.requested_at
       FROM (SELECT cl.*, c.code AS camera_code
               FROM hotel_camera_clips cl
               JOIN hotel_cameras c ON c.id = cl.camera_id
              WHERE cl.storage_state IN ('REMOTE','COMPRESSED','UPLOADING')
              ORDER BY cl.id DESC
              LIMIT {$limit}) cl"
)->fetchAll(PDO::FETCH_ASSOC) ?: [];

$inventory = null;
if ($store !== null) {
    $inventory = $store->inventory();
    if ($inventory === null) {
        $report['errors'][] = 'store_unreachable';
    }
}

if ($store !== null) {
    foreach ($remoteRows as $row) {
        $report['checked']++;
        $clip = [
            'id' => (int) $row['id'],
            'camera_code' => (string) ($row['camera_code'] ?? ''),
            'requested_at' => (string) ($row['requested_at'] ?? ''),
        ];
        $rel = HotelClipPath::relative($clip);
        if ($inventory !== null && !isset($inventory[$rel])) {
            $report['missing_remote'][] = ['clip_id' => (int) $row['id'], 'path' => $rel];
            continue;
        }
        if ($sync && ($row['storage_state'] ?? '') === 'REMOTE') {
            $meta = $store->stat($clip);
            if ($meta !== null && $meta['state'] === 'COMPRESSED') {
                $repo->markClipCompressed((int) $row['id'], $meta['bytes']);
                $report['compressed_synced']++;
            }
        }
    }
}

// 2. Filas locales: ¿sigue el fichero en disco?
$localRows = $pdo->query(
    "SELECT id, file_path FROM hotel_camera_clips
      WHERE status = 'SAVED' AND storage_state IN ('LOCAL','UPLOAD_FAILED')
        AND file_path IS NOT NULL AND file_path <> ''
      ORDER BY id DESC
      LIMIT {$limit}"
)->fetchAll(PDO::FETCH_ASSOC) ?: [];

$referencedLocal = [];
foreach ($localRows as $row) {
    $rel = (string) $row['file_path'];
    $abs = $rel[0] === '/' ? $rel : $api . '/' . $rel;
    $referencedLocal[realpath($abs) ?: $abs] = (int) $row['id'];
    if (!is_file($abs)) {
        $report['missing_local'][] = ['clip_id' => (int) $row['id'], 'path' => $rel];
    }
}

// 3. Huérfanos remotos: fichero en el nodo sin fila que lo nombre.
if ($inventory !== null) {
    $known = [];
    foreach ($remoteRows as $row) {
        $known[HotelClipPath::relative([
            'id' => (int) $row['id'],
            'camera_code' => (string) ($row['camera_code'] ?? ''),
            'requested_at' => (string) ($row['requested_at'] ?? ''),
        ])] = true;
    }
    foreach ($inventory as $rel => $bytes) {
        if (!isset($known[$rel])) {
            $report['orphan_remote'][] = ['path' => $rel, 'bytes' => $bytes];
        }
    }
}

// 4. Huérfanos locales dentro de data/hotel-cameras.
if (is_dir($storageRoot)) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($storageRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $file) {
        if (!$file->isFile() || !preg_match('/\.mp4$/', $file->getFilename())) {
            continue;
        }
        $abs = $file->getPathname();
        $real = realpath($abs) ?: $abs;
        if (!isset($referencedLocal[$real])) {
            $report['orphan_local'][] = ['path' => $abs, 'bytes' => (int) $file->getSize()];
        }
    }
}

$report['summary'] = [
    'missing_remote' => count($report['missing_remote']),
    'missing_local' => count($report['missing_local']),
    'orphan_remote' => count($report['orphan_remote']),
    'orphan_local' => count($report['orphan_local']),
];

if ($asJson) {
    fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
} else {
    fwrite(STDOUT, sprintf(
        "[hotel-clip-audit] modo=%s revisados=%d remotos_perdidos=%d locales_perdidos=%d huérfanos_remotos=%d huérfanos_locales=%d comprimidos_sincronizados=%d\n",
        $report['mode'],
        $report['checked'],
        $report['summary']['missing_remote'],
        $report['summary']['missing_local'],
        $report['summary']['orphan_remote'],
        $report['summary']['orphan_local'],
        $report['compressed_synced']
    ));
    foreach ($report['errors'] as $err) {
        fwrite(STDOUT, "  error: {$err}\n");
    }
    foreach (['missing_remote', 'missing_local', 'orphan_remote'] as $key) {
        foreach (array_slice($report[$key], 0, 20) as $item) {
            fwrite(STDOUT, "  {$key}: " . json_encode($item, JSON_UNESCAPED_SLASHES) . "\n");
        }
    }
}

$bad = $report['summary']['missing_remote']
    + $report['summary']['missing_local']
    + $report['summary']['orphan_remote']
    + count($report['errors']);
exit($bad > 0 ? 1 : 0);
