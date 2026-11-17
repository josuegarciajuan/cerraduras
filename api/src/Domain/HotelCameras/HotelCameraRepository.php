<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use PDO;

/**
 * HotelCameraRepository — F141.
 *
 * Single data-access point for the hotel camera module. It never returns the
 * decrypted connection URL to callers that format API responses; only the
 * recorder asks for it explicitly.
 */
final class HotelCameraRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    // ---------------------------------------------------------------- cameras

    /** @return list<array<string,mixed>> */
    public function listCameras(bool $includeArchived = false): array
    {
        $sql = 'SELECT * FROM hotel_cameras';
        if (!$includeArchived) {
            $sql .= ' WHERE archived_at IS NULL';
        }
        $sql .= ' ORDER BY label ASC, id ASC';
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findCamera(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM hotel_cameras WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    public function findCameraByCode(string $code): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM hotel_cameras WHERE code = :c LIMIT 1');
        $stmt->execute([':c' => $code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @param array<string,mixed> $data @return int new camera id */
    public function createCamera(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO hotel_cameras
                (code, label, source_kind, connection_ciphertext, connection_nonce,
                 connection_fingerprint, endpoint_masked, enabled, audio_expected)
             VALUES (:code, :label, :kind, :cipher, :nonce, :fp, :masked, :enabled, :audio)'
        );
        $stmt->execute([
            ':code' => $data['code'],
            ':label' => $data['label'],
            ':kind' => $data['source_kind'],
            ':cipher' => $data['connection_ciphertext'],
            ':nonce' => $data['connection_nonce'],
            ':fp' => $data['connection_fingerprint'],
            ':masked' => $data['endpoint_masked'],
            ':enabled' => !empty($data['enabled']) ? 1 : 0,
            ':audio' => !empty($data['audio_expected']) ? 1 : 0,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $fields */
    public function updateCamera(int $id, array $fields): void
    {
        $allowed = [
            'label', 'source_kind', 'connection_ciphertext', 'connection_nonce',
            'connection_fingerprint', 'endpoint_masked', 'enabled', 'audio_expected',
            'archived_at',
        ];
        $sets = [];
        $params = [':id' => $id];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $fields)) {
                $sets[] = "`$col` = :$col";
                $params[":$col"] = $fields[$col];
            }
        }
        if ($sets === []) {
            return;
        }
        $this->pdo->prepare('UPDATE hotel_cameras SET ' . implode(', ', $sets) . ' WHERE id = :id')
            ->execute($params);
    }

    public function setProbe(int $id, string $state, ?string $error): void
    {
        $this->pdo->prepare(
            'UPDATE hotel_cameras
                SET last_probe_state = :st, last_probe_error = :err, last_probe_at = UTC_TIMESTAMP(3)
              WHERE id = :id'
        )->execute([
            ':st' => $state,
            ':err' => $error !== null ? substr($error, 0, 64) : null,
            ':id' => $id,
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function roomsForCamera(int $cameraId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.code, r.status, rt.code AS room_type_code
               FROM hotel_camera_rooms hcr
               JOIN rooms r ON r.id = hcr.room_id
               JOIN room_types rt ON rt.id = r.room_type_id
              WHERE hcr.camera_id = :cid
              ORDER BY r.code ASC'
        );
        $stmt->execute([':cid' => $cameraId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ------------------------------------------------------------- assignment

    /** @return list<array<string,mixed>> cameras assigned to a room */
    public function camerasForRoom(int $roomId, bool $onlyEnabled = false): array
    {
        $sql = 'SELECT c.*
                  FROM hotel_camera_rooms hcr
                  JOIN hotel_cameras c ON c.id = hcr.camera_id
                 WHERE hcr.room_id = :rid AND c.archived_at IS NULL';
        if ($onlyEnabled) {
            $sql .= ' AND c.enabled = 1';
        }
        $sql .= ' ORDER BY c.label ASC, c.id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':rid' => $roomId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function assign(int $cameraId, int $roomId): void
    {
        $this->pdo->prepare(
            'INSERT IGNORE INTO hotel_camera_rooms (camera_id, room_id) VALUES (:cid, :rid)'
        )->execute([':cid' => $cameraId, ':rid' => $roomId]);
    }

    public function unassign(int $cameraId, int $roomId): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM hotel_camera_rooms WHERE camera_id = :cid AND room_id = :rid'
        );
        $stmt->execute([':cid' => $cameraId, ':rid' => $roomId]);
        return $stmt->rowCount() > 0;
    }

    /** Room type code (`STANDARD`, `ALMACEN_BEBIDAS`, ...) or null. */
    public function roomTypeCode(int $roomId): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT rt.code FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id
              WHERE r.id = :rid LIMIT 1'
        );
        $stmt->execute([':rid' => $roomId]);
        $code = $stmt->fetchColumn();
        return $code === false ? null : (string) $code;
    }

    // ----------------------------------------------------------------- events

    /**
     * Idempotent event creation. Returns [id, created].
     *
     * @return array{0:int, 1:bool}
     */
    public function createEvent(array $data): array
    {
        $existing = $this->pdo->prepare('SELECT id FROM hotel_camera_events WHERE source_key = :k LIMIT 1');
        $existing->execute([':k' => $data['source_key']]);
        $id = $existing->fetchColumn();
        if ($id !== false) {
            return [(int) $id, false];
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO hotel_camera_events
                (room_id, event_type, event_status, `trigger`, credential_type,
                 correlation_id, cycle_key, occupation_id, occupation_event_id,
                 source_key, occurred_at)
             VALUES (:room, :type, :status, :trg, :cred, :corr, :cycle, :occ, :occe, :skey, :at)'
        );
        $stmt->execute([
            ':room' => $data['room_id'],
            ':type' => $data['event_type'],
            ':status' => $data['event_status'],
            ':trg' => $data['trigger'],
            ':cred' => $data['credential_type'] ?? null,
            ':corr' => $data['correlation_id'] ?? null,
            ':cycle' => $data['cycle_key'] ?? null,
            ':occ' => $data['occupation_id'] ?? null,
            ':occe' => $data['occupation_event_id'] ?? null,
            ':skey' => $data['source_key'],
            ':at' => $data['occurred_at'],
        ]);
        return [(int) $this->pdo->lastInsertId(), true];
    }

    public function findEvent(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM hotel_camera_events WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findExitEventByCycle(string $cycleKey): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM hotel_camera_events
              WHERE cycle_key = :c AND event_type = 'EXIT'
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':c' => $cycleKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function confirmExitEvent(int $eventId): void
    {
        $this->pdo->prepare(
            "UPDATE hotel_camera_events
                SET event_status = 'EXIT_CONFIRMED', resolved_at = UTC_TIMESTAMP(3)
              WHERE id = :id AND event_status = 'ATTEMPT'"
        )->execute([':id' => $eventId]);
    }

    public function closeExitEvent(int $eventId): void
    {
        $this->pdo->prepare(
            "UPDATE hotel_camera_events SET resolved_at = UTC_TIMESTAMP(3)
              WHERE id = :id AND resolved_at IS NULL"
        )->execute([':id' => $eventId]);
    }

    /** @return list<array<string,mixed>> */
    public function listEvents(int $roomId, int $limit = 100, int $offset = 0): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM hotel_camera_events
              WHERE room_id = :rid
              ORDER BY occurred_at DESC, id DESC
              LIMIT :lim OFFSET :off'
        );
        $stmt->bindValue(':rid', $roomId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':off', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function targetsForEvent(int $eventId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.*, c.label AS camera_label, c.endpoint_masked
               FROM hotel_camera_event_targets t
               JOIN hotel_cameras c ON c.id = t.camera_id
              WHERE t.event_id = :e
              ORDER BY c.label ASC'
        );
        $stmt->execute([':e' => $eventId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param list<int> $cameraIds */
    public function addTargets(int $eventId, array $cameraIds): void
    {
        if ($cameraIds === []) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO hotel_camera_event_targets (event_id, camera_id) VALUES (:e, :c)'
        );
        foreach ($cameraIds as $cameraId) {
            $stmt->execute([':e' => $eventId, ':c' => (int) $cameraId]);
        }
    }

    // ------------------------------------------------------------------ clips

    public function findActiveClipForCamera(int $cameraId): ?array
    {
        // FINALIZING no se reutiliza: su proceso ya está cerrando el fichero.
        $stmt = $this->pdo->prepare(
            "SELECT * FROM hotel_camera_clips
              WHERE camera_id = :c AND status IN ('PENDING','RECORDING')
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':c' => $cameraId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function createClip(int $cameraId, string $stopAfterSql, string $requestedAtSql): int
    {
        $this->pdo->prepare(
            "INSERT INTO hotel_camera_clips (camera_id, status, requested_at, stop_after)
             VALUES (:c, 'PENDING', :req, :stop)"
        )->execute([':c' => $cameraId, ':req' => $requestedAtSql, ':stop' => $stopAfterSql]);
        return (int) $this->pdo->lastInsertId();
    }

    public function extendClip(int $clipId, string $stopAfterSql): void
    {
        $this->pdo->prepare(
            'UPDATE hotel_camera_clips SET stop_after = GREATEST(stop_after, :stop) WHERE id = :id'
        )->execute([':stop' => $stopAfterSql, ':id' => $clipId]);
    }

    /**
     * F141: garantiza `seconds` de contenido real. El handshake RTSP puede
     * tardar 2-3 s, así que el corte se calcula también desde el arranque.
     */
    public function extendClipFromStart(int $clipId, int $seconds): void
    {
        $this->pdo->prepare(
            'UPDATE hotel_camera_clips
                SET stop_after = GREATEST(stop_after, DATE_ADD(UTC_TIMESTAMP(3), INTERVAL :sec SECOND))
              WHERE id = :id'
        )->execute([':sec' => max(1, $seconds), ':id' => $clipId]);
    }

    public function linkTarget(int $targetId, int $clipId): void
    {
        $this->pdo->prepare(
            "UPDATE hotel_camera_event_targets
                SET clip_id = :clip, status = 'LINKED', attempts = attempts + 1, error = NULL
              WHERE id = :id"
        )->execute([':clip' => $clipId, ':id' => $targetId]);
    }

    public function failTarget(int $targetId, string $error): void
    {
        $this->pdo->prepare(
            "UPDATE hotel_camera_event_targets
                SET status = 'FAILED', attempts = attempts + 1, error = :err
              WHERE id = :id"
        )->execute([':err' => substr($error, 0, 128), ':id' => $targetId]);
    }

    /** @return list<array<string,mixed>> clips with their camera and rooms */
    public function clipsForEvent(int $eventId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT cl.*, c.label AS camera_label
               FROM hotel_camera_event_targets t
               JOIN hotel_camera_clips cl ON cl.id = t.clip_id
               JOIN hotel_cameras c ON c.id = cl.camera_id
              WHERE t.event_id = :e
              ORDER BY c.label ASC, cl.id ASC'
        );
        $stmt->execute([':e' => $eventId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function findClip(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT cl.*, c.label AS camera_label, c.endpoint_masked
               FROM hotel_camera_clips cl
               JOIN hotel_cameras c ON c.id = cl.camera_id
              WHERE cl.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function pendingTargets(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT t.*, e.occurred_at AS event_at
               FROM hotel_camera_event_targets t
               JOIN hotel_camera_events e ON e.id = t.event_id
              WHERE t.status = 'PENDING'
              ORDER BY e.occurred_at ASC, t.id ASC
              LIMIT :lim"
        );
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function clipsToStart(int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM hotel_camera_clips
              WHERE status = 'PENDING'
              ORDER BY requested_at ASC, id ASC
              LIMIT :lim"
        );
        $stmt->bindValue(':lim', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function clipsToStop(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM hotel_camera_clips
              WHERE status = 'RECORDING' AND stop_after <= UTC_TIMESTAMP(3)
              ORDER BY stop_after ASC, id ASC
              LIMIT :lim"
        );
        $stmt->bindValue(':lim', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<array<string,mixed>> */
    public function recordingClips(): array
    {
        return $this->pdo->query(
            "SELECT * FROM hotel_camera_clips WHERE status = 'RECORDING'"
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function markClipRecording(int $clipId, int $pid, string $fileRel, ?bool $audioPresent): void
    {
        $this->pdo->prepare(
            "UPDATE hotel_camera_clips
                SET status = 'RECORDING', pid = :pid, started_at = UTC_TIMESTAMP(3),
                    file_path = :fp, audio_present = :audio
              WHERE id = :id"
        )->execute([
            ':pid' => $pid,
            ':fp' => $fileRel,
            ':audio' => $audioPresent === null ? null : ($audioPresent ? 1 : 0),
            ':id' => $clipId,
        ]);
    }

    public function markClipFinalizing(int $clipId): void
    {
        $this->pdo->prepare(
            "UPDATE hotel_camera_clips SET status = 'FINALIZING', pid = NULL WHERE id = :id"
        )->execute([':id' => $clipId]);
    }

    /**
     * @param array<string,mixed> $data
     */
    public function markClipSaved(int $clipId, array $data): void
    {
        $this->pdo->prepare(
            "UPDATE hotel_camera_clips
                SET status = 'SAVED', stopped_at = UTC_TIMESTAMP(3), duration_s = :dur,
                    file_path = :fp, poster_path = :pp, size_bytes = :sz,
                    audio_present = :audio, pid = NULL
              WHERE id = :id"
        )->execute([
            ':dur' => $data['duration_s'] ?? null,
            ':fp' => $data['file_path'] ?? null,
            ':pp' => $data['poster_path'] ?? null,
            ':sz' => $data['size_bytes'] ?? null,
            ':audio' => isset($data['audio_present']) ? ($data['audio_present'] ? 1 : 0) : null,
            ':id' => $clipId,
        ]);
    }

    public function markClipFailed(int $clipId, string $error): void
    {
        $this->pdo->prepare(
            "UPDATE hotel_camera_clips
                SET status = 'FAILED', error = :err, stopped_at = UTC_TIMESTAMP(3), pid = NULL
              WHERE id = :id"
        )->execute([':err' => substr($error, 0, 128), ':id' => $clipId]);
    }

    public function markClipDeleted(int $clipId): void
    {
        $this->pdo->prepare(
            "UPDATE hotel_camera_clips
                SET status = 'DELETED', file_path = NULL, poster_path = NULL, pid = NULL
              WHERE id = :id"
        )->execute([':id' => $clipId]);
    }

    /**
     * Recovery on worker start: clips left in RECORDING without a live process.
     *
     * @return list<array<string,mixed>> candidates to reconcile
     */
    public function recordingClipsForRecovery(): array
    {
        return $this->pdo->query(
            "SELECT * FROM hotel_camera_clips WHERE status IN ('RECORDING','FINALIZING')"
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,int> */
    public function healthSummary(): array
    {
        $row = $this->pdo->query(
            "SELECT
                (SELECT COUNT(*) FROM hotel_cameras WHERE archived_at IS NULL AND enabled = 1) AS cameras_enabled,
                (SELECT COUNT(*) FROM hotel_cameras WHERE archived_at IS NULL) AS cameras_total,
                (SELECT COUNT(*) FROM hotel_camera_clips WHERE status = 'RECORDING') AS clips_recording,
                (SELECT COUNT(*) FROM hotel_camera_clips WHERE status = 'PENDING') AS clips_pending,
                (SELECT COUNT(*) FROM hotel_camera_clips WHERE status = 'FAILED') AS clips_failed,
                (SELECT COUNT(*) FROM hotel_camera_events WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 24 HOUR)) AS events_24h"
        )->fetch(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn($v): int => (int) $v, $row);
    }
}
