<?php
declare(strict_types=1);

/**
 * bin/video-retention.php — Retención unificada de vídeo de cámaras.
 *
 * Cubre las tres familias de grabaciones, que antes tenían políticas
 * distintas (o ninguna):
 *   - almacén  → camera_recordings (visit_id)
 *   - timbre   → camera_recordings (timbre_movement_id)
 *   - hotel    → hotel_camera_clips (F141)
 *
 * Borra las grabaciones terminadas (SAVED) más antiguas que N horas,
 * elimina su fichero MP4 y su póster, y barre los restos huérfanos bajo
 * data/cameras y data/hotel-cameras. Las filas del hotel se marcan
 * DELETED (auditoría) igual que el borrado manual del panel.
 *
 * Uso:
 *   php bin/video-retention.php                 # aplica 24 h
 *   php bin/video-retention.php --hours=24
 *   php bin/video-retention.php --dry-run
 *   php bin/video-retention.php --hours=0        # desactiva (no borra)
 *
 * Seguridad:
 *   - Solo actúa dentro de api/data/cameras y api/data/hotel-cameras.
 *   - Nunca toca filas PENDING/RECORDING/FINALIZING.
 *   - Un fichero referenciado por cualquier fila de la BD no se barre como
 *     huérfano.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = getopt('', ['hours:', 'hotel-days:', 'dry-run', 'help']);
if (isset($opts['help'])) {
    fwrite(STDOUT, "Uso: php bin/video-retention.php [--hours=24] [--hotel-days=30] [--dry-run]\n");
    fwrite(STDOUT, "  --hours       retención de almacén y timbre (def. video.retention_hours o 24)\n");
    fwrite(STDOUT, "  --hotel-days  retención de clips del hotel (def. HOTEL_CAMERA_RETENTION_DAYS o 30)\n");
    exit(0);
}

$api = dirname(__DIR__);
$dry = array_key_exists('dry-run', $opts);

// Sin tocar la BD cuando se pide desactivar explícitamente.
if (isset($opts['hours']) && (int) $opts['hours'] <= 0) {
    fwrite(STDOUT, "[video-retention] retención desactivada (hours=0); no se borra nada\n");
    exit(0);
}

$setting = static function (PDO $pdo, string $key, int $default): int {
    $stmt = $pdo->prepare("SELECT value FROM system_settings WHERE service='api' AND setting_key=:k LIMIT 1");
    $stmt->execute([':k' => $key]);
    $val = $stmt->fetchColumn();
    return ($val !== false && $val !== null && $val !== '') ? (int) $val : $default;
};

$pdo = PdoFactory::make();

if (isset($opts['hours'])) {
    $hours = max(0, (int) $opts['hours']);
} else {
    $hours = $setting($pdo, 'video.retention_hours', 24);
}

if ($hours <= 0) {
    fwrite(STDOUT, "[video-retention] retención desactivada (hours=0); no se borra nada\n");
    exit(0);
}

$tableExists = static function (PDO $pdo, string $table): bool {
    try {
        $pdo->query("SELECT 1 FROM {$table} LIMIT 0");
        return true;
    } catch (Throwable $e) {
        return false;
    }
};

/** Raíces permitidas y su forma canónica. */
$roots = [];
foreach (['cameras', 'hotel-cameras'] as $dir) {
    $abs = $api . '/data/' . $dir;
    if (!is_dir($abs)) {
        continue;
    }
    $real = realpath($abs);
    if ($real !== false) {
        $roots[$real] = true;
    }
}

/**
 * Resuelve una ruta de BD y comprueba que cae dentro de una raíz permitida.
 * Devuelve null si no es segura o no existe.
 */
$safePath = static function (?string $rel) use ($api, $roots): ?string {
    $rel = trim((string) $rel);
    if ($rel === '') {
        return null;
    }
    $abs = $rel[0] === '/' ? $rel : $api . '/' . $rel;
    $real = realpath($abs);
    if ($real === false) {
        return null;
    }
    foreach (array_keys($roots) as $root) {
        if (strpos($real, $root . '/') === 0) {
            return $real;
        }
    }
    return null;
};

$freed = 0;
$files = 0;

$unlink = static function (?string $path) use ($dry, &$freed, &$files): bool {
    if ($path === null || !is_file($path)) {
        return false;
    }
    $size = (int) (filesize($path) ?: 0);
    if (!$dry && !@unlink($path)) {
        return false;
    }
    $freed += $size;
    $files++;
    return true;
};

// ---------------------------------------------------------------------------
// 1. Filas SAVED caducadas → ficheros + registro
// ---------------------------------------------------------------------------
$purgedRows = 0;
$cutoff = gmdate('Y-m-d H:i:s.v', time() - $hours * 3600);

// 1a. warehouse / timbre (camera_recordings): se borra la fila, como hasta ahora.
if ($tableExists($pdo, 'camera_recordings')) {
    $stmt = $pdo->prepare(
        "SELECT id, file_path, poster_path FROM camera_recordings
          WHERE status='SAVED' AND stopped_at IS NOT NULL AND stopped_at < :cut
            AND (visit_id IS NOT NULL OR timbre_movement_id IS NOT NULL)"
    );
    $stmt->execute([':cut' => $cutoff]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $unlink($safePath($row['file_path'] ?? null));
        $unlink($safePath($row['poster_path'] ?? null));
        if (!$dry) {
            $pdo->prepare('DELETE FROM camera_recordings WHERE id=:id')
                ->execute([':id' => (int) $row['id']]);
        }
        $purgedRows++;
    }
}

// 1b. hotel (hotel_camera_clips): F193, 30 días y borrado también en el nodo.
//     La fila se marca DELETED (auditoría) solo cuando el fichero remoto ya no
//     existe: si el nodo no responde, se reintenta en la siguiente pasada y la
//     retención propia del nodo (30 d) actúa como red de seguridad.
if ($tableExists($pdo, 'hotel_camera_clips')) {
    $hotelDays = isset($opts['hotel-days'])
        ? max(1, (int) $opts['hotel-days'])
        : max(1, (int) ($setting($pdo, 'video.hotel_retention_days', 0)
            ?: (int) (Config::get('HOTEL_CAMERA_RETENTION_DAYS', '30') ?? 30)));
    $hotelCutoff = gmdate('Y-m-d H:i:s.v', time() - $hotelDays * 86400);
    $store = null;
    try {
        $store = \App\Domain\HotelCameras\HotelClipStoreFactory::make($api);
    } catch (Throwable $e) {
        $store = null;
    }

    $stmt = $pdo->prepare(
        "SELECT cl.id, cl.file_path, cl.poster_path, cl.storage_state, cl.remote_path,
                c.code AS camera_code
           FROM hotel_camera_clips cl
           JOIN hotel_cameras c ON c.id = cl.camera_id
          WHERE cl.status='SAVED'
            AND COALESCE(cl.stopped_at, cl.stop_after) < :cut"
    );
    $stmt->execute([':cut' => $hotelCutoff]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $state = (string) ($row['storage_state'] ?? 'LOCAL');
        $remoteOk = true;
        if (in_array($state, ['REMOTE', 'COMPRESSED', 'UPLOAD_FAILED'], true)) {
            if ($store === null || $store->mode() === \App\Domain\HotelCameras\HotelClipStore::MODE_LOCAL) {
                $remoteOk = false;
            } else {
                $clipRow = [
                    'id' => (int) $row['id'],
                    'camera_code' => (string) ($row['camera_code'] ?? ''),
                ];
                // La fecha del camino remoto sale de requested_at; se recupera
                // de la propia ruta guardada para no depender de otra columna.
                if (preg_match('#/(\d{4}-\d{2}-\d{2})/#', (string) ($row['remote_path'] ?? ''), $m)) {
                    $clipRow['requested_at'] = $m[1];
                }
                $remoteOk = $dry ? true : $store->delete($clipRow);
            }
        }
        if (!$remoteOk) {
            fwrite(STDOUT, "[video-retention] clip {$row['id']}: el almacén no confirmó el borrado; se reintenta\n");
            continue;
        }
        $unlink($safePath($row['file_path'] ?? null));
        $unlink($safePath($row['poster_path'] ?? null));
        if (!$dry) {
            $pdo->prepare(
                "UPDATE hotel_camera_clips
                    SET status='DELETED', file_path=NULL, poster_path=NULL, pid=NULL
                  WHERE id=:id"
            )->execute([':id' => (int) $row['id']]);
        }
        $purgedRows++;
    }
}

// ---------------------------------------------------------------------------
// 2. Barrido de huérfanos: ficheros antiguos sin ninguna fila que los nombre
// ---------------------------------------------------------------------------
$referenced = [];
$collect = static function (PDO $pdo, string $table, array $cols) use (&$referenced, $api): void {
    $sql = 'SELECT ' . implode(',', $cols) . " FROM {$table}";
    foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        foreach ($cols as $col) {
            $rel = trim((string) ($row[$col] ?? ''));
            if ($rel === '') {
                continue;
            }
            $abs = $rel[0] === '/' ? $rel : $api . '/' . $rel;
            $referenced[$abs] = true;
            $real = realpath($abs);
            if ($real !== false) {
                $referenced[$real] = true;
            }
        }
    }
};
if ($tableExists($pdo, 'camera_recordings')) {
    $collect($pdo, 'camera_recordings', ['file_path', 'poster_path']);
}
if ($tableExists($pdo, 'hotel_camera_clips')) {
    $collect($pdo, 'hotel_camera_clips', ['file_path', 'poster_path']);
}

$orphanCut = time() - $hours * 3600;
$orphans = 0;
foreach (array_keys($roots) as $root) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $path = $file->getPathname();
        if ($file->getMTime() >= $orphanCut) {
            continue;
        }
        if (isset($referenced[$path])) {
            continue;
        }
        $real = realpath($path);
        if ($real === false || isset($referenced[$real])) {
            continue;
        }
        $name = $file->getFilename();
        if (!preg_match('/\.(mp4|jpg|jpeg|tmp\.mp4|webm|log)$/', $name)) {
            continue;
        }
        if ($unlink($path)) {
            $orphans++;
        }
    }
}

// ---------------------------------------------------------------------------
// 3. Directorios vacíos de días anteriores
// ---------------------------------------------------------------------------
$dirsRemoved = 0;
if (!$dry) {
    foreach (array_keys($roots) as $root) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $entry) {
            if (!$entry->isDir()) {
                continue;
            }
            $path = $entry->getPathname();
            if ($path === $root || $entry->getMTime() >= $orphanCut) {
                continue;
            }
            $items = @scandir($path);
            if ($items !== false && count($items) === 2) {
                if (@rmdir($path)) {
                    $dirsRemoved++;
                }
            }
        }
    }
}

$mb = static fn (int $bytes): string => sprintf('%.1f MB', $bytes / 1048576);
fwrite(STDOUT, sprintf(
    "[video-retention] %s: %d grabación(es), %d huérfano(s), %d directorio(s) — %s liberados (retención %dh)\n",
    $dry ? 'DRY-RUN' : 'aplicado',
    $purgedRows,
    $orphans,
    $dirsRemoved,
    $mb($freed),
    $hours
));
exit(0);
