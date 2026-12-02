<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

use App\Infrastructure\Db\PdoFactory;
use App\Support\Ulid;
use PDO;
use RuntimeException;
use Throwable;

/**
 * F201 — une una ocupación provisional caducada con la ocupación que confirmó
 * la misma entrada física.
 *
 * La operación conserva la fila destino, fija `opened_at` al inicio más
 * antiguo, mueve eventos, participantes y vínculos de cámara, elimina el
 * `ENTRY_TIMEOUT` artificial y borra la fila origen. Todo va en una transacción
 * con snapshot previo y rollback.
 */
final class OccupationMergeService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? PdoFactory::make();
    }

    /**
     * @param array{target_id:int,source_ids:list<int>,opened_at:string,origin:string,sources?:list<array<string,mixed>>} $operation
     * @return array<string,mixed>
     */
    public function merge(
        array $operation,
        bool $apply = false,
        ?string $snapshotDir = null,
        ?string $actor = 'system'
    ): array {
        $targetId = (int) ($operation['target_id'] ?? 0);
        $sourceIds = array_values(array_unique(array_filter(
            array_map('intval', (array) ($operation['source_ids'] ?? [])),
            static fn(int $id): bool => $id > 0 && $id !== $targetId
        )));
        if ($targetId <= 0 || $sourceIds === []) {
            throw new RuntimeException('merge_operation_invalid');
        }
        $snapshotDir = $snapshotDir ?? (dirname(__DIR__, 3) . '/run');

        $this->pdo->beginTransaction();
        try {
            $target = $this->row('room_occupations', $targetId, true);
            if ($target === null) {
                throw new RuntimeException('target_not_found');
            }
            $roomId = (int) $target['room_id'];
            $this->pdo->prepare('SELECT id FROM rooms WHERE id = :id FOR UPDATE')
                ->execute([':id' => $roomId]);

            $sources = [];
            foreach ($sourceIds as $sourceId) {
                $row = $this->row('room_occupations', $sourceId, true);
                if ($row === null) {
                    throw new RuntimeException('source_not_found:' . $sourceId);
                }
                if ((int) $row['room_id'] !== $roomId) {
                    throw new RuntimeException('source_room_mismatch:' . $sourceId);
                }
                if ((string) $row['status'] !== OccupationStatus::ENTRY_NOT_CONFIRMED) {
                    throw new RuntimeException('source_not_entry_pending:' . $sourceId);
                }
                if ((int) ($row['active_marker'] ?? 0) === 1) {
                    throw new RuntimeException('source_still_active:' . $sourceId);
                }
                $sources[] = $row;
            }
            usort($sources, static function (array $a, array $b): int {
                return [(string) $a['opened_at'], (int) $a['id']]
                    <=> [(string) $b['opened_at'], (int) $b['id']];
            });

            $snapshot = [
                'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
                'action' => 'occupation_lost_entry_merge',
                'actor' => $actor,
                'operation' => $operation,
                'target' => $target,
                'sources' => $sources,
                'target_events' => $this->rowsByOccupation('room_occupation_events', $targetId),
                'source_events' => $this->rowsByOccupation('room_occupation_events', $sourceIds),
                'target_participants' => $this->rowsByOccupation('room_occupation_participants', $targetId),
                'source_participants' => $this->rowsByOccupation('room_occupation_participants', $sourceIds),
                'target_camera_events' => $this->cameraRows($targetId),
                'source_camera_events' => $this->cameraRows($sourceIds),
            ];
            $snapshotPath = null;
            if ($apply) {
                if (!is_dir($snapshotDir) && !mkdir($snapshotDir, 0775, true) && !is_dir($snapshotDir)) {
                    throw new RuntimeException('snapshot_dir_not_writable: ' . $snapshotDir);
                }
                // En un worktree `api/run` puede ser un symlink: el snapshot
                // debe quedar en la ruta real que sobrevive a la sesión.
                $snapshotDir = realpath($snapshotDir) ?: $snapshotDir;
                $snapshotPath = rtrim($snapshotDir, '/')
                    . '/occupation-merge-' . $targetId . '-' . gmdate('Ymd\THis\Z') . '.json';
                $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($json === false || file_put_contents($snapshotPath, $json . "\n", LOCK_EX) === false) {
                    throw new RuntimeException('snapshot_write_failed: ' . $snapshotPath);
                }
            }

            $result = [
                'target_id' => $targetId,
                'source_ids' => array_map(static fn(array $s): int => (int) $s['id'], $sources),
                'opened_at' => (string) ($sources[0]['opened_at'] ?? $operation['opened_at'] ?? $target['opened_at']),
                'origin' => (string) ($sources[0]['origin'] ?? $operation['origin'] ?? $target['origin']),
                'snapshot_path' => $snapshotPath,
                'applied' => false,
                'moved_events' => 0,
                'moved_participants' => 0,
                'moved_camera_events' => 0,
                'removed_timeouts' => 0,
            ];

            if ($apply) {
                foreach ($sources as $source) {
                    $sourceId = (int) $source['id'];
                    $result['moved_participants'] += $this->moveParticipants($targetId, $sourceId);
                    $removed = $this->removeTimeoutEvents($sourceId);
                    $result['removed_timeouts'] += $removed;
                    $moved = $this->pdo->prepare(
                        'UPDATE room_occupation_events SET occupation_id = :target WHERE occupation_id = :source'
                    );
                    $moved->execute([':target' => $targetId, ':source' => $sourceId]);
                    $result['moved_events'] += $moved->rowCount();
                    $movedCamera = $this->pdo->prepare(
                        'UPDATE hotel_camera_events SET occupation_id = :target WHERE occupation_id = :source'
                    );
                    $movedCamera->execute([':target' => $targetId, ':source' => $sourceId]);
                    $result['moved_camera_events'] += $movedCamera->rowCount();
                    $deleted = $this->pdo->prepare(
                        'DELETE FROM room_occupations WHERE id = :id AND active_marker IS NULL'
                    );
                    $deleted->execute([':id' => $sourceId]);
                    if ($deleted->rowCount() !== 1) {
                        throw new RuntimeException('source_delete_failed:' . $sourceId);
                    }
                }

                $this->pdo->prepare(
                    'UPDATE room_occupations
                        SET opened_at = :opened1,
                            origin = :origin,
                            entry_cycle_state = :cycle,
                            entry_cycle_started_at = :opened2,
                            entry_cycle_last_evidence_at = COALESCE(confirmed_at, :opened3),
                            entry_deadline_at = NULL,
                            updated_at = UTC_TIMESTAMP(3)
                      WHERE id = :id'
                )->execute([
                    ':opened1' => $result['opened_at'],
                    ':opened2' => $result['opened_at'],
                    ':opened3' => $result['opened_at'],
                    ':origin' => $result['origin'],
                    ':cycle' => EntryCyclePolicy::STATE_CONFIRMED,
                    ':id' => $targetId,
                ]);

                $this->verifyIntegrity($roomId, $targetId, $result['source_ids']);
                $this->audit($targetId, $result, $actor, $snapshotPath);
                $result['applied'] = true;
                $this->pdo->commit();
            } else {
                $this->pdo->rollBack();
            }

            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    public function rollback(string $snapshotPath): array
    {
        if (!is_file($snapshotPath)) {
            throw new RuntimeException('snapshot_not_found: ' . $snapshotPath);
        }
        $data = json_decode((string) file_get_contents($snapshotPath), true);
        if (!is_array($data) || !isset($data['target'], $data['sources'])) {
            throw new RuntimeException('snapshot_invalid: ' . $snapshotPath);
        }
        $target = $data['target'];
        $sources = array_values(array_filter((array) $data['sources'], 'is_array'));
        $targetId = (int) ($target['id'] ?? 0);
        $roomId = (int) ($target['room_id'] ?? 0);
        if ($targetId <= 0 || $roomId <= 0) {
            throw new RuntimeException('snapshot_without_target');
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('SELECT id FROM rooms WHERE id = :id FOR UPDATE')->execute([':id' => $roomId]);
            $this->row('room_occupations', $targetId, true);

            $ids = array_merge([$targetId], array_map(static fn(array $s): int => (int) $s['id'], $sources));
            foreach ($ids as $id) {
                $this->pdo->prepare('DELETE FROM room_occupation_events WHERE occupation_id = :id')->execute([':id' => $id]);
                $this->pdo->prepare('DELETE FROM room_occupation_participants WHERE occupation_id = :id')->execute([':id' => $id]);
            }
            foreach ($sources as $source) {
                $this->pdo->prepare('DELETE FROM room_occupations WHERE id = :id')->execute([':id' => (int) $source['id']]);
            }

            $this->updateOccupation($target);
            foreach ($sources as $source) {
                $this->restoreOccupation($source);
            }
            foreach ((array) ($data['target_participants'] ?? []) as $p) {
                $this->restoreParticipant($p);
            }
            foreach ((array) ($data['source_participants'] ?? []) as $p) {
                $this->restoreParticipant($p);
            }
            foreach ((array) ($data['target_events'] ?? []) as $e) {
                $this->restoreEvent($e);
            }
            foreach ((array) ($data['source_events'] ?? []) as $e) {
                $this->restoreEvent($e);
            }
            foreach (array_merge((array) ($data['target_camera_events'] ?? []), (array) ($data['source_camera_events'] ?? [])) as $ce) {
                $this->pdo->prepare(
                    'UPDATE hotel_camera_events
                        SET occupation_id = :occ, occupation_event_id = :ev
                      WHERE id = :id'
                )->execute([
                    ':occ' => $ce['occupation_id'],
                    ':ev' => $ce['occupation_event_id'],
                    ':id' => (int) $ce['id'],
                ]);
            }
            $this->audit($targetId, ['rollback' => true, 'snapshot_path' => $snapshotPath], 'system', $snapshotPath);
            $this->pdo->commit();
            return ['restored' => true, 'target_id' => $targetId, 'source_ids' => array_map(static fn(array $s): int => (int) $s['id'], $sources)];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // --------------------------------------------------------------- helpers

    /** @return array<string,mixed>|null */
    private function row(string $table, int $id, bool $lock = false): ?array
    {
        $sql = 'SELECT * FROM ' . $table . ' WHERE id = :id LIMIT 1' . ($lock ? ' FOR UPDATE' : '');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @param list<int>|int $ids @return list<array<string,mixed>> */
    private function rowsByOccupation(string $table, array|int $ids): array
    {
        $ids = is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [(int) $ids];
        if ($ids === []) {
            return [];
        }
        $in = implode(',', $ids);
        return $this->pdo->query(
            'SELECT * FROM ' . $table . ' WHERE occupation_id IN (' . $in . ') ORDER BY id ASC'
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param list<int>|int $ids @return list<array<string,mixed>> */
    private function cameraRows(array|int $ids): array
    {
        $ids = is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [(int) $ids];
        if ($ids === []) {
            return [];
        }
        $in = implode(',', $ids);
        return $this->pdo->query(
            'SELECT * FROM hotel_camera_events WHERE occupation_id IN (' . $in . ') ORDER BY id ASC'
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function moveParticipants(int $targetId, int $sourceId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM room_occupation_participants WHERE occupation_id = :id ORDER BY id ASC'
        );
        $stmt->execute([':id' => $sourceId]);
        $moved = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $participant) {
            $find = $this->pdo->prepare(
                'SELECT id FROM room_occupation_participants
                  WHERE occupation_id = :target AND participant_key = :key LIMIT 1'
            );
            $find->execute([':target' => $targetId, ':key' => $participant['participant_key']]);
            $targetParticipantId = $find->fetchColumn();
            if ($targetParticipantId === false) {
                $this->pdo->prepare(
                    'UPDATE room_occupation_participants SET occupation_id = :target WHERE id = :id'
                )->execute([':target' => $targetId, ':id' => (int) $participant['id']]);
            } else {
                $this->pdo->prepare(
                    'UPDATE room_occupation_events SET participant_id = :target
                      WHERE occupation_id = :source AND participant_id = :source_participant'
                )->execute([
                    ':target' => (int) $targetParticipantId,
                    ':source' => $sourceId,
                    ':source_participant' => (int) $participant['id'],
                ]);
                $this->pdo->prepare('DELETE FROM room_occupation_participants WHERE id = :id')
                    ->execute([':id' => (int) $participant['id']]);
            }
            $moved++;
        }
        return $moved;
    }

    private function removeTimeoutEvents(int $sourceId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT id FROM room_occupation_events
              WHERE occupation_id = :source AND event_type = 'ENTRY_TIMEOUT'"
        );
        $stmt->execute([':source' => $sourceId]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        if ($ids === []) {
            return 0;
        }
        $in = implode(',', $ids);
        $this->pdo->exec('UPDATE hotel_camera_events SET occupation_event_id = NULL WHERE occupation_event_id IN (' . $in . ')');
        $this->pdo->exec("DELETE FROM room_occupation_events WHERE id IN (" . $in . ")");
        return count($ids);
    }

    /** @param list<int> $sourceIds */
    private function verifyIntegrity(int $roomId, int $targetId, array $sourceIds): void
    {
        if ($sourceIds !== []) {
            $in = implode(',', array_map('intval', $sourceIds));
            $count = (int) $this->pdo->query('SELECT COUNT(*) FROM room_occupations WHERE id IN (' . $in . ')')->fetchColumn();
            if ($count !== 0) {
                throw new RuntimeException('merge_sources_still_present');
            }
        }
        $active = (int) $this->pdo->query(
            'SELECT COUNT(*) FROM room_occupations WHERE room_id = ' . $roomId . ' AND active_marker = 1'
        )->fetchColumn();
        if ($active > 1) {
            throw new RuntimeException('merge_duplicate_active_occupation');
        }
        $orphans = (int) $this->pdo->query(
            'SELECT COUNT(*) FROM room_occupation_events e
               LEFT JOIN room_occupations o ON o.id = e.occupation_id
              WHERE e.occupation_id = ' . $targetId . ' AND o.id IS NULL'
        )->fetchColumn();
        if ($orphans !== 0) {
            throw new RuntimeException('merge_orphan_events');
        }
    }

    /** @param array<string,mixed> $result */
    private function audit(int $targetId, array $result, ?string $actor, ?string $snapshotPath): void
    {
        $payload = [
            'target_id' => $targetId,
            'source_ids' => $result['source_ids'] ?? [],
            'opened_at' => $result['opened_at'] ?? null,
            'origin' => $result['origin'] ?? null,
            'moved_events' => $result['moved_events'] ?? 0,
            'moved_participants' => $result['moved_participants'] ?? 0,
            'moved_camera_events' => $result['moved_camera_events'] ?? 0,
            'removed_timeouts' => $result['removed_timeouts'] ?? 0,
            'snapshot_path' => $snapshotPath,
            'actor' => $actor,
            'rollback' => $result['rollback'] ?? false,
        ];
        $stmt = $this->pdo->prepare(
            'INSERT INTO audit_log
                (actor_client_id, scope, action, entity, entity_id, correlation_id, ip, payload_json)
             VALUES (NULL, :scope, :action, :entity, :eid, :corr, NULL, :payload)'
        );
        $stmt->execute([
            ':scope' => 'occupations',
            ':action' => ($result['rollback'] ?? false) ? 'occupation_lost_entry_merge_rollback' : 'occupation_lost_entry_merged',
            ':entity' => 'room_occupation',
            ':eid' => (string) $targetId,
            ':corr' => Ulid::generate(),
            ':payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    /** @param array<string,mixed> $row */
    private function updateOccupation(array $row): void
    {
        $this->pdo->prepare(
            'UPDATE room_occupations
                SET room_id = :room, status = :status, origin = :origin,
                    opened_at = :opened, confirmed_at = :confirmed,
                    vacancy_started_at = :vacancy, closed_at = :closed,
                    entry_deadline_at = :deadline, close_reason = :reason,
                    active_marker = :active, created_at = :created, updated_at = :updated,
                    entry_cycle_state = :cycle,
                    entry_cycle_started_at = :cycle_started,
                    entry_cycle_last_evidence_at = :cycle_evidence
              WHERE id = :id'
        )->execute([
            ':id' => (int) $row['id'],
            ':room' => (int) $row['room_id'],
            ':status' => $row['status'],
            ':origin' => $row['origin'],
            ':opened' => $row['opened_at'],
            ':confirmed' => $row['confirmed_at'],
            ':vacancy' => $row['vacancy_started_at'],
            ':closed' => $row['closed_at'],
            ':deadline' => $row['entry_deadline_at'],
            ':reason' => $row['close_reason'],
            ':active' => $row['active_marker'],
            ':created' => $row['created_at'],
            ':updated' => $row['updated_at'],
            ':cycle' => $row['entry_cycle_state'] ?? null,
            ':cycle_started' => $row['entry_cycle_started_at'] ?? null,
            ':cycle_evidence' => $row['entry_cycle_last_evidence_at'] ?? null,
        ]);
    }

    /** @param array<string,mixed> $row */
    private function restoreOccupation(array $row): void
    {
        $this->pdo->prepare(
            'INSERT INTO room_occupations
                (id, room_id, status, origin, opened_at, confirmed_at, vacancy_started_at, closed_at,
                 entry_deadline_at, close_reason, active_marker, created_at, updated_at,
                 entry_cycle_state, entry_cycle_started_at, entry_cycle_last_evidence_at)
             VALUES (:id, :room, :status, :origin, :opened, :confirmed, :vacancy, :closed,
                     :deadline, :reason, :active, :created, :updated,
                     :cycle, :cycle_started, :cycle_evidence)'
        )->execute([
            ':id' => (int) $row['id'],
            ':room' => (int) $row['room_id'],
            ':status' => $row['status'],
            ':origin' => $row['origin'],
            ':opened' => $row['opened_at'],
            ':confirmed' => $row['confirmed_at'],
            ':vacancy' => $row['vacancy_started_at'],
            ':closed' => $row['closed_at'],
            ':deadline' => $row['entry_deadline_at'],
            ':reason' => $row['close_reason'],
            ':active' => $row['active_marker'],
            ':created' => $row['created_at'],
            ':updated' => $row['updated_at'],
            ':cycle' => $row['entry_cycle_state'] ?? null,
            ':cycle_started' => $row['entry_cycle_started_at'] ?? null,
            ':cycle_evidence' => $row['entry_cycle_last_evidence_at'] ?? null,
        ]);
    }

    /** @param array<string,mixed> $row */
    private function restoreParticipant(array $row): void
    {
        $this->pdo->prepare(
            'INSERT INTO room_occupation_participants
                (id, occupation_id, participant_key, participant_type, stay_id, worker_id,
                 worker_session_id, access_key_id, role_id, display_label_snapshot,
                 first_seen_at, last_seen_at, created_at)
             VALUES (:id, :occ, :key, :type, :stay, :worker, :ws, :ak, :role, :label,
                     :first, :last, :created)'
        )->execute([
            ':id' => (int) $row['id'],
            ':occ' => (int) $row['occupation_id'],
            ':key' => $row['participant_key'],
            ':type' => $row['participant_type'],
            ':stay' => $row['stay_id'],
            ':worker' => $row['worker_id'],
            ':ws' => $row['worker_session_id'],
            ':ak' => $row['access_key_id'],
            ':role' => $row['role_id'],
            ':label' => $row['display_label_snapshot'],
            ':first' => $row['first_seen_at'],
            ':last' => $row['last_seen_at'],
            ':created' => $row['created_at'],
        ]);
    }

    /** @param array<string,mixed> $row */
    private function restoreEvent(array $row): void
    {
        $this->pdo->prepare(
            'INSERT INTO room_occupation_events
                (id, occupation_id, participant_id, event_type, direction, source, confidence,
                 source_key, access_event_id, key_access_event_id, presence_event_id,
                 hotel_camera_event_id, correlation_id, occurred_at, meta_json, created_at)
             VALUES (:id, :occ, :pid, :type, :dir, :src, :conf, :skey, :ae, :ke, :pe,
                     :ce, :corr, :at, :meta, :created)'
        )->execute([
            ':id' => (int) $row['id'],
            ':occ' => (int) $row['occupation_id'],
            ':pid' => $row['participant_id'],
            ':type' => $row['event_type'],
            ':dir' => $row['direction'],
            ':src' => $row['source'],
            ':conf' => $row['confidence'],
            ':skey' => $row['source_key'],
            ':ae' => $row['access_event_id'],
            ':ke' => $row['key_access_event_id'],
            ':pe' => $row['presence_event_id'],
            ':ce' => $row['hotel_camera_event_id'],
            ':corr' => $row['correlation_id'],
            ':at' => $row['occurred_at'],
            ':meta' => $row['meta_json'],
            ':created' => $row['created_at'],
        ]);
    }
}
