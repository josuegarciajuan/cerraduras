<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

use App\Infrastructure\Db\PdoFactory;
use PDO;
use RuntimeException;
use Throwable;

/**
 * F190 — divide una ocupación histórica en episodios físicos reales.
 *
 * A diferencia de `bin/occupation-split-backfill.php` (que solo trabajaba con
 * una ocupación ACTIVA y cerraba la fila original como primer episodio), este
 * servicio admite también ocupaciones ya cerradas y conserva la fila original
 * como el episodio que le corresponde:
 *
 *   - ocupación ABIERTA  → la fila original sigue siendo el ÚLTIMO episodio
 *     (activo); los anteriores se insertan como COMPLETED.
 *   - ocupación CERRADA  → la fila original sigue siendo el PRIMER episodio;
 *     los siguientes se insertan como COMPLETED.
 *
 * Todo ocurre en una transacción con bloqueo de la ocupación y de la sala. Los
 * eventos, participantes y clips se reasignan por rango temporal y se verifica
 * que ninguno quede fuera. Se escribe un snapshot JSON antes de tocar datos.
 */
final class OccupationSplitService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? PdoFactory::make();
    }

    /**
     * @param list<string> $cuts
     * @param array<string,mixed> $evidence
     * @return array<string,mixed>
     */
    public function split(
        int $occupationId,
        array $cuts,
        string $reason = 'vacancy_audit_split',
        array $evidence = [],
        bool $apply = true,
        ?string $actor = 'system',
        ?string $snapshotDir = null,
        ?string $openAt = null,
        array $reasonsByIndex = [],
        array $dropEventIds = []
    ): array {
        $cuts = array_values(array_filter(array_map('trim', $cuts), static fn(string $c): bool => $c !== ''));
        if ($cuts === []) {
            throw new RuntimeException('at_least_one_cut_required');
        }
        $snapshotDir = $snapshotDir ?? (dirname(__DIR__, 3) . '/run');

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM room_occupations WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $occupationId]);
            $occupation = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($occupation === false) {
                throw new RuntimeException('occupation_not_found');
            }
            $status = (string) $occupation['status'];
            if ($status === OccupationStatus::ENTRY_PENDING) {
                throw new RuntimeException('occupation_entry_pending');
            }
            $isOpen = (int) $occupation['active_marker'] === 1;

            $this->pdo->prepare('SELECT id FROM rooms WHERE id = :id FOR UPDATE')
                ->execute([':id' => (int) $occupation['room_id']]);

            $stmt = $this->pdo->prepare(
                'SELECT * FROM room_occupation_events WHERE occupation_id = :id ORDER BY occurred_at ASC, id ASC'
            );
            $stmt->execute([':id' => $occupationId]);
            $eventsAll = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if ($eventsAll === []) {
                throw new RuntimeException('occupation_without_events');
            }

            // F202: artefactos que se retiran del episodio antes de dividir
            // (p. ej. las republicaciones cacheadas de la puerta, que no son
            // movimientos reales). Se borran en la misma transacción y se
            // guardan en el snapshot para poder revertirlas.
            $dropSet = array_flip(array_map('intval', $dropEventIds));
            $droppedEvents = [];
            $droppedCameraEventIds = [];
            foreach ($eventsAll as $ev) {
                if (!isset($dropSet[(int) $ev['id']])) {
                    continue;
                }
                $droppedEvents[] = $ev;
                if (!empty($ev['hotel_camera_event_id'])) {
                    $droppedCameraEventIds[] = (int) $ev['hotel_camera_event_id'];
                }
            }
            $events = array_values(array_filter(
                $eventsAll,
                static fn(array $ev): bool => !isset($dropSet[(int) $ev['id']])
            ));
            if ($events === []) {
                throw new RuntimeException('occupation_without_events');
            }

            $stmt = $this->pdo->prepare(
                'SELECT * FROM room_occupation_participants WHERE occupation_id = :id ORDER BY id ASC'
            );
            $stmt->execute([':id' => $occupationId]);
            $participants = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $participantsById = [];
            foreach ($participants as $participant) {
                $participantsById[(int) $participant['id']] = $participant;
            }

            $stmt = $this->pdo->prepare(
                'SELECT * FROM hotel_camera_events WHERE occupation_id = :id ORDER BY occurred_at ASC, id ASC'
            );
            $stmt->execute([':id' => $occupationId]);
            $cameraEventsAll = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $droppedCameraSet = array_flip($droppedCameraEventIds);
            $cameraEvents = [];
            foreach ($cameraEventsAll as $cameraEvent) {
                $ceId = (int) $cameraEvent['id'];
                $occEventId = (int) ($cameraEvent['occupation_event_id'] ?? 0);
                if (isset($droppedCameraSet[$ceId]) || ($occEventId > 0 && isset($dropSet[$occEventId]))) {
                    if (!isset($droppedCameraSet[$ceId])) {
                        $droppedCameraEventIds[] = $ceId;
                        $droppedCameraSet[$ceId] = true;
                    }
                    continue;
                }
                $cameraEvents[] = $cameraEvent;
            }

            $plan = OccupationBackfillPlanner::planWithSummary($occupation, $events, $cuts, $openAt);
            if ($plan['errors'] !== []) {
                throw new RuntimeException('plan_invalid: ' . implode('; ', $plan['errors']));
            }
            $episodes = $plan['episodes'];
            // El planificador devuelve un episodio por corte (el último corte
            // cubre el tramo final de la ocupación).
            if (count($episodes) !== count($cuts)) {
                throw new RuntimeException('plan_episode_count_mismatch');
            }

            $originalIndex = $isOpen ? count($episodes) - 1 : 0;

            $snapshot = [
                'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
                'occupation_id' => $occupationId,
                'room_id' => (int) $occupation['room_id'],
                'reason' => $reason,
                'actor' => $actor,
                'cuts' => $cuts,
                'open_at' => $openAt,
                'reasons_by_index' => $reasonsByIndex,
                'evidence' => $evidence,
                'occupation' => $occupation,
                'events' => $eventsAll,
                'participants' => $participants,
                'camera_events' => $cameraEventsAll,
                'dropped_events' => $droppedEvents,
                'dropped_camera_event_ids' => array_values(array_unique($droppedCameraEventIds)),
                'plan' => $plan,
            ];
            $snapshotPath = null;
            if ($apply) {
                if (!is_dir($snapshotDir) && !mkdir($snapshotDir, 0775, true) && !is_dir($snapshotDir)) {
                    throw new RuntimeException('snapshot_dir_not_writable: ' . $snapshotDir);
                }
                $snapshotPath = rtrim($snapshotDir, '/')
                    . '/occupation-split-' . $occupationId . '-' . gmdate('Ymd\THis\Z') . '.json';
                $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($json === false || file_put_contents($snapshotPath, $json . "\n", LOCK_EX) === false) {
                    throw new RuntimeException('snapshot_write_failed: ' . $snapshotPath);
                }
            }
            $snapshot['snapshot_path'] = $snapshotPath;

            $newIds = [];
            if ($apply && $droppedEvents !== []) {
                $droppedIds = array_map(static fn(array $e): int => (int) $e['id'], $droppedEvents);
                $dropIn = implode(',', $droppedIds);
                $cameraIds = array_values(array_unique($droppedCameraEventIds));
                if ($cameraIds !== []) {
                    $camIn = implode(',', array_map('intval', $cameraIds));
                    $clipIds = $this->pdo->query(
                        "SELECT DISTINCT clip_id FROM hotel_camera_event_targets WHERE event_id IN ({$camIn})"
                    )->fetchAll(PDO::FETCH_COLUMN) ?: [];
                    $this->pdo->exec("DELETE FROM hotel_camera_event_targets WHERE event_id IN ({$camIn})");
                    if ($clipIds !== []) {
                        $clipIn = implode(',', array_map('intval', $clipIds));
                        $this->pdo->exec("DELETE FROM hotel_camera_clips WHERE id IN ({$clipIn})");
                    }
                    $this->pdo->exec("DELETE FROM hotel_camera_events WHERE id IN ({$camIn})");
                }
                $this->pdo->exec("DELETE FROM room_occupation_events WHERE id IN ({$dropIn})");
            }
            if ($apply) {
                for ($i = 0; $i < count($episodes); $i++) {
                    if ($i === $originalIndex) {
                        $newIds[$i] = $occupationId;
                        continue;
                    }
                    $ep = $episodes[$i];
                    $epReason = $reasonsByIndex[$i] ?? $reason;
                    $insert = $this->pdo->prepare(
                        'INSERT INTO room_occupations
                            (room_id, status, origin, opened_at, confirmed_at, vacancy_started_at,
                             closed_at, entry_deadline_at, close_reason, active_marker)
                         VALUES (:room, :status, :origin, :opened, :confirmed, :vacancy,
                                 :closed, NULL, :reason, NULL)'
                    );
                    $insert->execute([
                        ':room' => (int) $occupation['room_id'],
                        ':status' => OccupationStatus::COMPLETED,
                        ':origin' => (string) $ep['origin'],
                        ':opened' => (string) $ep['opened_at'],
                        ':confirmed' => $ep['confirmed_at'],
                        ':vacancy' => (string) $ep['vacancy_started_at'],
                        ':closed' => (string) $ep['closed_at'],
                        ':reason' => $epReason,
                    ]);
                    $newIds[$i] = (int) $this->pdo->lastInsertId();
                }

                $epOriginal = $episodes[$originalIndex];
                if ($isOpen) {
                    $this->pdo->prepare(
                        'UPDATE room_occupations
                            SET opened_at = :opened,
                                confirmed_at = :confirmed,
                                vacancy_started_at = NULL,
                                closed_at = NULL,
                                entry_deadline_at = :entry,
                                close_reason = NULL,
                                active_marker = 1,
                                updated_at = UTC_TIMESTAMP(3)
                          WHERE id = :id'
                    )->execute([
                        ':opened' => (string) $epOriginal['opened_at'],
                        ':confirmed' => $epOriginal['confirmed_at'],
                        ':entry' => $epOriginal['confirmed_at'] === null
                            ? (string) $epOriginal['opened_at']
                            : null,
                        ':id' => $occupationId,
                    ]);
                } else {
                    $this->pdo->prepare(
                        'UPDATE room_occupations
                            SET status = :status,
                                closed_at = :closed,
                                vacancy_started_at = :vacancy,
                                entry_deadline_at = NULL,
                                close_reason = :reason,
                                active_marker = NULL,
                                updated_at = UTC_TIMESTAMP(3)
                          WHERE id = :id'
                    )->execute([
                        ':status' => OccupationStatus::COMPLETED,
                        ':closed' => (string) $epOriginal['closed_at'],
                        ':vacancy' => (string) $epOriginal['vacancy_started_at'],
                        ':reason' => $reasonsByIndex[$originalIndex] ?? $reason,
                        ':id' => $occupationId,
                    ]);
                }
            } else {
                foreach ($episodes as $i => $ep) {
                    $newIds[$i] = $i === $originalIndex ? $occupationId : -($i + 1);
                }
            }

            // Reasignar eventos y participantes de los episodios que no son la fila original.
            for ($i = 0; $i < count($episodes); $i++) {
                if ($i === $originalIndex) {
                    continue;
                }
                $ep = $episodes[$i];
                $targetId = $newIds[$i];
                $eventIds = array_map('intval', $ep['event_ids']);

                $byParticipant = [];
                foreach ($events as $event) {
                    if (in_array((int) $event['id'], $eventIds, true) && $event['participant_id'] !== null) {
                        $byParticipant[(int) $event['participant_id']][] = (int) $event['id'];
                    }
                }
                foreach ($byParticipant as $oldParticipantId => $ids) {
                    $original = $participantsById[$oldParticipantId] ?? null;
                    if ($original === null) {
                        throw new RuntimeException('participant_not_found: ' . $oldParticipantId);
                    }
                    $times = [];
                    foreach ($events as $event) {
                        if (in_array((int) $event['id'], $ids, true)) {
                            $times[] = (string) $event['occurred_at'];
                        }
                    }
                    $first = min($times);
                    $last = max($times);
                    if ($apply) {
                        $this->pdo->prepare(
                            'INSERT INTO room_occupation_participants
                                (occupation_id, participant_key, participant_type, stay_id, worker_id,
                                 worker_session_id, access_key_id, role_id, display_label_snapshot,
                                 first_seen_at, last_seen_at)
                             VALUES (:occ, :key, :type, :stay, :worker, :ws, :ak, :role, :label, :first, :last)'
                        )->execute([
                            ':occ' => $targetId,
                            ':key' => (string) $original['participant_key'],
                            ':type' => (string) $original['participant_type'],
                            ':stay' => $original['stay_id'],
                            ':worker' => $original['worker_id'],
                            ':ws' => $original['worker_session_id'],
                            ':ak' => $original['access_key_id'],
                            ':role' => $original['role_id'],
                            ':label' => $original['display_label_snapshot'],
                            ':first' => $first,
                            ':last' => $last,
                        ]);
                        $newParticipantId = (int) $this->pdo->lastInsertId();
                        $in = implode(',', array_map('intval', $ids));
                        $this->pdo->exec(
                            "UPDATE room_occupation_events
                                SET occupation_id = {$targetId}, participant_id = {$newParticipantId}
                              WHERE id IN ({$in})"
                        );
                    }
                }

                if ($apply) {
                    $in = implode(',', array_map('intval', $eventIds));
                    if ($in !== '') {
                        $this->pdo->exec(
                            "UPDATE room_occupation_events SET occupation_id = {$targetId} WHERE id IN ({$in})"
                        );
                    }
                }
            }

            // Ajustar last_seen_at de los participantes que quedan en la fila original
            // y borrar los que se han quedado sin eventos.
            if ($apply) {
                $epOriginal = $episodes[$originalIndex];
                $remaining = array_map('intval', $epOriginal['event_ids']);
                if ($remaining !== []) {
                    $in = implode(',', $remaining);
                    $rows = $this->pdo->query(
                        "SELECT participant_id, MAX(occurred_at) AS last_at
                           FROM room_occupation_events
                          WHERE id IN ({$in}) AND participant_id IS NOT NULL
                          GROUP BY participant_id"
                    )->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    foreach ($rows as $row) {
                        $this->pdo->prepare(
                            'UPDATE room_occupation_participants SET last_seen_at = :last WHERE id = :id'
                        )->execute([':last' => (string) $row['last_at'], ':id' => (int) $row['participant_id']]);
                    }
                }
                $this->pdo->prepare(
                    'DELETE FROM room_occupation_participants
                      WHERE occupation_id = :occ
                        AND id NOT IN (
                            SELECT DISTINCT participant_id FROM room_occupation_events
                             WHERE occupation_id = :occ2 AND participant_id IS NOT NULL
                        )'
                )->execute([':occ' => $occupationId, ':occ2' => $occupationId]);
            }

            // Reasignar eventos de cámara por rango de cada episodio.
            $assignedCameraIds = [];
            foreach ($episodes as $i => $ep) {
                $targetId = $newIds[$i];
                $ids = [];
                foreach ($cameraEvents as $cameraEvent) {
                    $at = (string) $cameraEvent['occurred_at'];
                    $previous = $ep['previous_cut'];
                    $closed = (string) $ep['closed_at'];
                    if (($previous === null || $at > $previous) && $at <= $closed) {
                        $ids[] = (int) $cameraEvent['id'];
                    }
                }
                if ($ids !== []) {
                    if ($apply) {
                        $in = implode(',', array_map('intval', $ids));
                        $this->pdo->exec(
                            "UPDATE hotel_camera_events SET occupation_id = {$targetId} WHERE id IN ({$in})"
                        );
                    }
                    $assignedCameraIds = array_merge($assignedCameraIds, $ids);
                }
            }
            $unassigned = [];
            foreach ($cameraEvents as $cameraEvent) {
                if (!in_array((int) $cameraEvent['id'], $assignedCameraIds, true)) {
                    $unassigned[] = (int) $cameraEvent['id'];
                }
            }
            if ($unassigned !== []) {
                throw new RuntimeException('camera_events_outside_episode_ranges: ' . implode(',', $unassigned));
            }

            // Evento de auditoría del corte en cada episodio CERRADO.
            foreach ($episodes as $i => $ep) {
                if ($isOpen && $i === $originalIndex) {
                    continue;
                }
                $targetId = $newIds[$i];
                $sourceKey = 'audit-split:' . $targetId;
                if ($apply) {
                    $this->pdo->prepare(
                        'INSERT INTO room_occupation_events
                            (occupation_id, participant_id, event_type, direction, source, confidence,
                             source_key, occurred_at, meta_json)
                         VALUES (:occ, NULL, :type, :dir, :src, :conf, :skey, :at, :meta)'
                    )->execute([
                        ':occ' => $targetId,
                        ':type' => OccupationEventType::MANUAL_CLOSE,
                        ':dir' => OccupationEventType::DIRECTION_EXIT,
                        ':src' => OccupationEventType::SOURCE_MANUAL,
                        ':conf' => OccupationEventType::CONFIDENCE_INFERRED,
                        ':skey' => $sourceKey,
                        ':at' => (string) $ep['closed_at'],
                        ':meta' => json_encode([
                            'reason' => $reasonsByIndex[$i] ?? $reason,
                            'backfill' => true,
                            'actor' => $actor,
                            'evidence' => $evidence,
                            'episode' => [
                                'cut' => (string) $ep['closed_at'],
                                'previous_cut' => $ep['previous_cut'],
                                'last_event_at' => (string) $ep['last_event_at'],
                                'event_count' => (int) $ep['event_count'],
                                'origin' => (string) $ep['origin'],
                            ],
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);
                }
            }

            if ($apply) {
                // Verificación: ningún evento fuera y una sola ocupación activa.
                $expected = [];
                foreach ($episodes as $i => $ep) {
                    $expected[$newIds[$i]] = count($ep['event_ids']) + (($isOpen && $i === $originalIndex) ? 0 : 1);
                }
                foreach ($expected as $id => $count) {
                    $check = $this->pdo->prepare('SELECT COUNT(*) FROM room_occupation_events WHERE occupation_id = :id');
                    $check->execute([':id' => $id]);
                    if ((int) $check->fetchColumn() !== $count) {
                        throw new RuntimeException('event_count_mismatch_for_occupation_' . $id);
                    }
                }
                if ($isOpen) {
                    $check = $this->pdo->prepare(
                        'SELECT COUNT(*) FROM room_occupations WHERE room_id = :room AND active_marker = 1'
                    );
                    $check->execute([':room' => (int) $occupation['room_id']]);
                    $active = (int) $check->fetchColumn();
                    if ($active !== 1) {
                        throw new RuntimeException('active_occupation_count_invalid: ' . $active);
                    }
                } else {
                    // La sala puede tener otra ocupación activa legítima (un
                    // huésped actual). Lo que no puede quedar es ESTA fila
                    // activa tras cerrarla.
                    $check = $this->pdo->prepare(
                        'SELECT active_marker FROM room_occupations WHERE id = :id'
                    );
                    $check->execute([':id' => $occupationId]);
                    if ($check->fetchColumn() !== null) {
                        throw new RuntimeException('closed_occupation_still_active');
                    }
                }
            }

            if ($apply) {
                $this->pdo->commit();
            } else {
                $this->pdo->rollBack();
            }

            return [
                'applied' => $apply,
                'occupation' => $occupation,
                'plan' => $plan,
                'new_ids' => $newIds,
                'original_index' => $originalIndex,
                'snapshot_path' => $snapshotPath,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
