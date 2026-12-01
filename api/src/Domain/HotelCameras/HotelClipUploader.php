<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use PDO;

/**
 * HotelClipUploader — F192.
 *
 * Sube al almacén los clips cerrados y verifica la copia antes de borrar la
 * local. La regla de oro: **el MP4 local solo desaparece cuando el almacén ha
 * confirmado sha256 y tamaño** (RF-772).
 *
 * Un clip puede ser ampliado por un segundo evento de la misma cámara
 * (`extendClipFromStart`), así que no se sube hasta que `stop_after` lleva una
 * ventana de gracia sin moverse (RF-773). Así nunca se copia una cola de MP4 a
 * medio escribir.
 */
final class HotelClipUploader
{
    public function __construct(
        private PDO $pdo,
        private HotelClipStore $store,
        private string $storageRoot,
        private int $graceSeconds = 5,
        private int $maxAttempts = 8,
        /** @var callable(string):void|null */
        private $logger = null,
        ?string $apiRoot = null,
        private ?int $onlyClipId = null
    ) {
        $this->apiRoot = $apiRoot ?? dirname(__DIR__, 3);
    }

    private string $apiRoot;

    /**
     * @return array{uploaded:int,failed:int,skipped:int,bytes:int}
     */
    public function runOnce(int $limit = 20, bool $includeFailed = false, ?int $onlyClipId = null): array
    {
        $stats = ['uploaded' => 0, 'failed' => 0, 'skipped' => 0, 'bytes' => 0, 'locals_purged' => 0];
        // Paso shadow → remote: un clip ya verificado puede conservar su MP4
        // local (lo dejó el modo shadow). En remote se retira, con el hash
        // comprobado, para no acumular copias invisibles.
        $stats['locals_purged'] = $this->purgeVerifiedLocals();

        foreach ($this->candidates($limit, $includeFailed, $onlyClipId ?? $this->onlyClipId) as $clip) {
            $id = (int) $clip['id'];
            if (!$this->claim($id)) {
                $stats['skipped']++;
                continue;
            }

            $abs = $this->absoluteLocal((string) ($clip['file_path'] ?? ''));
            if ($abs === null || !is_file($abs)) {
                $this->fail($id, 'file_missing', (int) $clip['upload_attempts']);
                $stats['failed']++;
                continue;
            }

            try {
                $result = $this->store->put($abs, $clip);
            } catch (\Throwable $e) {
                $result = null;
                $this->log(sprintf('clip %d: excepción en la subida (%s)', $id, $e->getMessage()));
            }
            if ($result === null) {
                $this->fail($id, 'store_rejected', (int) $clip['upload_attempts']);
                $stats['failed']++;
                continue;
            }

            // Verificación independiente: el almacén debe devolver los mismos bytes.
            $check = $this->store->stat($clip);
            if ($check === null
                || $check['sha256'] !== $result['sha256']
                || $check['bytes'] !== $result['bytes']
            ) {
                $this->fail($id, 'verify_mismatch', (int) $clip['upload_attempts']);
                $stats['failed']++;
                continue;
            }

            try {
                $this->markUploaded($id, $result);
            } catch (\Throwable $e) {
                $this->fail($id, 'mark_failed', (int) $clip['upload_attempts']);
                $stats['failed']++;
                continue;
            }
            $stats['uploaded']++;
            $stats['bytes'] += $result['bytes'];

            if ($this->store->mode() === HotelClipStore::MODE_REMOTE) {
                if (!@unlink($abs)) {
                    $this->log(sprintf('aviso: no se pudo borrar el local del clip %d', $id));
                }
            }
        }
        return $stats;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function candidates(int $limit, bool $includeFailed = false, ?int $onlyClipId = null): array
    {
        $states = $includeFailed ? "('LOCAL','UPLOAD_FAILED')" : "('LOCAL')";
        $sql = "SELECT cl.*, c.code AS camera_code, c.label AS camera_label
                  FROM hotel_camera_clips cl
                  JOIN hotel_cameras c ON c.id = cl.camera_id
                 WHERE cl.status = 'SAVED'
                   AND cl.storage_state IN {$states}
                   AND cl.file_path IS NOT NULL
                   AND cl.file_path <> ''
                   AND cl.stop_after <= DATE_SUB(UTC_TIMESTAMP(3), INTERVAL :grace SECOND)
                   AND cl.upload_attempts < :max";
        if ($onlyClipId !== null) {
            $sql .= ' AND cl.id = :only';
        }
        $sql .= ' ORDER BY cl.id ASC LIMIT :lim';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':grace', $this->graceSeconds, PDO::PARAM_INT);
        $stmt->bindValue(':max', $this->maxAttempts, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        if ($onlyClipId !== null) {
            $stmt->bindValue(':only', $onlyClipId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Borra los MP4 locales de clips ya verificados en el almacén. Solo en
     * modo remote y solo si el hash local coincide con el guardado (o no hay
     * hash aún). Conserva el póster.
     */
    public function purgeVerifiedLocals(int $limit = 200): int
    {
        if ($this->store->mode() !== HotelClipStore::MODE_REMOTE) {
            return 0;
        }
        $stmt = $this->pdo->prepare(
            "SELECT id, file_path, sha256 FROM hotel_camera_clips
              WHERE storage_state IN ('REMOTE','COMPRESSED')
                AND file_path IS NOT NULL AND file_path <> ''
              ORDER BY id DESC
              LIMIT :lim"
        );
        $stmt->bindValue(':lim', max(1, min(2000, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $purged = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $abs = $this->absoluteLocal((string) $row['file_path']);
            if ($abs === null || !is_file($abs)) {
                continue;
            }
            $expected = (string) ($row['sha256'] ?? '');
            if ($expected !== '' && hash_file('sha256', $abs) !== $expected) {
                $this->log(sprintf('clip %d: el local no coincide con el remoto; no se borra', (int) $row['id']));
                continue;
            }
            if (@unlink($abs)) {
                $purged++;
            }
        }
        return $purged;
    }

    /**
     * Devuelve a la cola los clips que quedaron en UPLOADING por un corte del
     * worker (kill, reinicio, excepción no capturada). Sin esto quedarían
     * atascados para siempre.
     */
    public function resetStale(int $minutes = 10): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE hotel_camera_clips
                SET storage_state = 'LOCAL'
              WHERE storage_state = 'UPLOADING'
                AND stop_after < DATE_SUB(UTC_TIMESTAMP(3), INTERVAL :min MINUTE)"
        );
        $stmt->execute([':min' => max(1, $minutes)]);
        return $stmt->rowCount();
    }

    private function claim(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE hotel_camera_clips
                SET storage_state = 'UPLOADING'
              WHERE id = :id AND storage_state IN ('LOCAL','UPLOAD_FAILED')"
        );
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() === 1;
    }

    /** @param array{sha256:string,bytes:int,path:string} $result */
    private function markUploaded(int $id, array $result): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE hotel_camera_clips
                SET storage_state = 'REMOTE',
                    remote_node = :node,
                    remote_path = :path,
                    sha256 = :sha,
                    bytes_original = :b1,
                    bytes_final = :b2,
                    uploaded_at = UTC_TIMESTAMP(3),
                    last_upload_error = NULL
              WHERE id = :id"
        );
        $stmt->execute([
            ':node' => $this->store->nodeName(),
            ':path' => $result['path'],
            ':sha' => $result['sha256'],
            ':b1' => $result['bytes'],
            ':b2' => $result['bytes'],
            ':id' => $id,
        ]);
    }

    private function fail(int $id, string $error, int $attempts): void
    {
        $next = $attempts + 1;
        $state = $next >= $this->maxAttempts ? 'UPLOAD_FAILED' : 'LOCAL';
        $stmt = $this->pdo->prepare(
            'UPDATE hotel_camera_clips
                SET storage_state = :state,
                    upload_attempts = :attempts,
                    last_upload_error = :err
              WHERE id = :id'
        );
        $stmt->execute([
            ':state' => $state,
            ':attempts' => $next,
            ':err' => substr($error, 0, 128),
            ':id' => $id,
        ]);
        $this->log(sprintf('clip %d no se pudo subir (%s, intento %d)', $id, $error, $next));
    }

    private function absoluteLocal(string $rel): ?string
    {
        if ($rel === '') {
            return null;
        }
        $abs = $rel[0] === '/' ? $rel : $this->apiRoot . '/' . $rel;
        $real = realpath($abs);
        $root = realpath($this->storageRoot);
        if ($real === false || $root === false || !str_starts_with($real, $root)) {
            return null;
        }
        return $real;
    }

    private function log(string $message): void
    {
        if (is_callable($this->logger)) {
            ($this->logger)($message);
        }
    }
}
