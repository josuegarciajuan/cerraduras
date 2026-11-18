<?php
declare(strict_types=1);

/**
 * bin/occupation-split-backfill.php — F143/RF-501.
 *
 * Divide una ocupación histórica abierta en varios episodios físicos usando
 * cortes explícitos (el `closed_at` de cada episodio). No inventa entradas ni
 * salidas: reasigna los eventos y participantes existentes y añade un evento
 * `MANUAL_CLOSE` con la evidencia del corte.
 *
 * Uso:
 *   php bin/occupation-split-backfill.php --occupation=125 \
 *       --cut="2026-11-17 21:21:52.483" \
 *       --cut="2026-11-17 23:47:43.640" \
 *       --cut="2026-11-18 00:18:06.016"
 *
 * Sin `--apply` solo muestra el plan (dry-run). Con `--apply` ejecuta la
 * transacción, escribe un snapshot en `api/run/` y valida el resultado.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationBackfillPlanner;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = ['apply' => false, 'reason' => 'backfill_split'];
$cuts = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '-h' || $arg === '--help') {
        $opts['help'] = true;
    } elseif (preg_match('/^--occupation=(\d+)$/', $arg, $m)) {
        $opts['occupation'] = (int) $m[1];
    } elseif (preg_match('/^--reason=(.+)$/', $arg, $m)) {
        $opts['reason'] = trim($m[1]);
    } elseif (preg_match('/^--snapshot-dir=(.+)$/', $arg, $m)) {
        $opts['snapshot_dir'] = trim($m[1]);
    } elseif (preg_match('/^--cut=(.+)$/', $arg, $m)) {
        foreach (explode(',', $m[1]) as $cut) {
            $cut = trim($cut);
            if ($cut !== '') {
                $cuts[] = $cut;
            }
        }
    } else {
        fwrite(STDERR, "[occupation-split] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

if (!empty($opts['help']) || empty($opts['occupation'])) {
    echo "Uso: php bin/occupation-split-backfill.php --occupation=ID --cut=Y-m-d H:i:s.v [--cut=...] [--apply] [--reason=backfill_split] [--snapshot-dir=PATH]\n";
    exit(empty($opts['help']) ? 2 : 0);
}
if ($cuts === []) {
    fwrite(STDERR, "[occupation-split] falta al menos un --cut\n");
    exit(2);
}

$pdo = PdoFactory::make();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$occupationId = (int) $opts['occupation'];
$reason = (string) $opts['reason'];
$apply = (bool) $opts['apply'];
$snapshotDir = (string) ($opts['snapshot_dir'] ?? (dirname(__DIR__) . '/run'));

$run = static function (PDO $pdo, int $occupationId, array $cuts, string $reason, bool $apply, string $snapshotDir): array {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM room_occupations WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $occupationId]);
        $occupation = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($occupation === false) {
            throw new RuntimeException('occupation_not_found');
        }
        if ((int) $occupation['active_marker'] !== 1) {
            throw new RuntimeException('occupation_not_active');
        }
        if (!in_array(strtoupper((string) $occupation['status']), ['OCCUPIED', 'VACANCY_VERIFY', 'UNCERTAIN'], true)) {
            throw new RuntimeException('occupation_status_not_open');
        }
        $pdo->prepare('SELECT id FROM rooms WHERE id = :id FOR UPDATE')
            ->execute([':id' => (int) $occupation['room_id']]);

        $stmt = $pdo->prepare(
            'SELECT * FROM room_occupation_events WHERE occupation_id = :id ORDER BY occurred_at ASC, id ASC'
        );
        $stmt->execute([':id' => $occupationId]);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($events === []) {
            throw new RuntimeException('occupation_without_events');
        }

        $stmt = $pdo->prepare('SELECT * FROM room_occupation_participants WHERE occupation_id = :id ORDER BY id ASC');
        $stmt->execute([':id' => $occupationId]);
        $participants = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $participantsById = [];
        foreach ($participants as $participant) {
            $participantsById[(int) $participant['id']] = $participant;
        }

        $stmt = $pdo->prepare(
            'SELECT * FROM hotel_camera_events WHERE occupation_id = :id ORDER BY occurred_at ASC, id ASC'
        );
        $stmt->execute([':id' => $occupationId]);
        $cameraEvents = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $plan = OccupationBackfillPlanner::planWithSummary($occupation, $events, $cuts);
        if ($plan['errors'] !== []) {
            throw new RuntimeException('plan_invalid: ' . implode('; ', $plan['errors']));
        }
        $episodes = $plan['episodes'];
        if (count($episodes) !== count($cuts)) {
            throw new RuntimeException('plan_episode_count_mismatch');
        }

        $snapshot = [
            'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'occupation_id' => $occupationId,
            'room_id' => (int) $occupation['room_id'],
            'reason' => $reason,
            'cuts' => $cuts,
            'occupation' => $occupation,
            'events' => $events,
            'participants' => $participants,
            'camera_events' => $cameraEvents,
            'plan' => $plan,
        ];

        $newIds = [];
        $auditEvents = [];
        $cameraAssignments = [];
        $participantAssignments = [];

        if ($apply) {
            if (!is_dir($snapshotDir) && !mkdir($snapshotDir, 0775, true) && !is_dir($snapshotDir)) {
                throw new RuntimeException('snapshot_dir_not_writable: ' . $snapshotDir);
            }
            $snapshotPath = rtrim($snapshotDir, '/') . '/occupation-split-' . $occupationId . '-' . gmdate('Ymd\THis\Z') . '.json';
            $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false || file_put_contents($snapshotPath, $json . "\n", LOCK_EX) === false) {
                throw new RuntimeException('snapshot_write_failed: ' . $snapshotPath);
            }
            $snapshot['snapshot_path'] = $snapshotPath;
        } else {
            $snapshotPath = null;
        }

        // 1. Preparar los IDs de los nuevos episodios antes de insertar para
        //    poder reasignar eventos y cámaras.
        for ($i = 1; $i < count($episodes); $i++) {
            $episode = $episodes[$i];
            if ($apply) {
                $insert = $pdo->prepare(
                    'INSERT INTO room_occupations
                        (room_id, status, origin, opened_at, confirmed_at, vacancy_started_at,
                         closed_at, entry_deadline_at, close_reason, active_marker)
                     VALUES (:room, :status, :origin, :opened, :confirmed, :vacancy,
                             :closed, NULL, :reason, NULL)'
                );
                $insert->execute([
                    ':room' => (int) $occupation['room_id'],
                    ':status' => 'COMPLETED',
                    ':origin' => (string) $episode['origin'],
                    ':opened' => (string) $episode['opened_at'],
                    ':confirmed' => $episode['confirmed_at'],
                    ':vacancy' => (string) $episode['vacancy_started_at'],
                    ':closed' => (string) $episode['closed_at'],
                    ':reason' => $reason,
                ]);
                $newIds[$i] = (int) $pdo->lastInsertId();
            } else {
                $newIds[$i] = -$i;
            }
        }

        // 2. Cerrar la ocupación original como episodio 1.
        $episode0 = $episodes[0];
        if ($apply) {
            $close = $pdo->prepare(
                'UPDATE room_occupations
                    SET status = :status,
                        closed_at = :closed,
                        vacancy_started_at = :vacancy,
                        entry_deadline_at = NULL,
                        close_reason = :reason,
                        active_marker = NULL,
                        updated_at = UTC_TIMESTAMP(3)
                  WHERE id = :id AND active_marker = 1'
            );
            $close->execute([
                ':status' => 'COMPLETED',
                ':closed' => (string) $episode0['closed_at'],
                ':vacancy' => (string) $episode0['vacancy_started_at'],
                ':reason' => $reason,
                ':id' => $occupationId,
            ]);
            if ($close->rowCount() !== 1) {
                throw new RuntimeException('original_occupation_close_failed');
            }
        }

        // 3. Reasignar eventos y participantes de los episodios nuevos.
        for ($i = 1; $i < count($episodes); $i++) {
            $episode = $episodes[$i];
            $newId = $newIds[$i];

            $byParticipant = [];
            foreach ($events as $event) {
                if (in_array((int) $event['id'], $episode['event_ids'], true) && $event['participant_id'] !== null) {
                    $byParticipant[(int) $event['participant_id']][] = (int) $event['id'];
                }
            }

            foreach ($byParticipant as $oldParticipantId => $eventIds) {
                $original = $participantsById[$oldParticipantId] ?? null;
                if ($original === null) {
                    throw new RuntimeException('participant_not_found: ' . $oldParticipantId);
                }
                $times = [];
                foreach ($events as $event) {
                    if (in_array((int) $event['id'], $eventIds, true)) {
                        $times[] = (string) $event['occurred_at'];
                    }
                }
                $first = min($times);
                $last = max($times);
                if ($apply) {
                    $insert = $pdo->prepare(
                        'INSERT INTO room_occupation_participants
                            (occupation_id, participant_key, participant_type, stay_id, worker_id,
                             worker_session_id, access_key_id, role_id, display_label_snapshot,
                             first_seen_at, last_seen_at)
                         VALUES (:occ, :key, :type, :stay, :worker, :ws, :ak, :role, :label, :first, :last)'
                    );
                    $insert->execute([
                        ':occ' => $newId,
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
                    $newParticipantId = (int) $pdo->lastInsertId();
                    $in = implode(',', array_map('intval', $eventIds));
                    $pdo->exec(
                        "UPDATE room_occupation_events SET participant_id = {$newParticipantId}
                          WHERE occupation_id = {$occupationId} AND id IN ({$in})"
                    );
                } else {
                    $newParticipantId = -$oldParticipantId;
                }
                $participantAssignments[$i][] = [
                    'old_participant_id' => $oldParticipantId,
                    'new_participant_id' => $newParticipantId,
                    'first_seen_at' => $first,
                    'last_seen_at' => $last,
                ];
            }

            if ($apply) {
                $in = implode(',', array_map('intval', $episode['event_ids']));
                $pdo->exec("UPDATE room_occupation_events SET occupation_id = {$newId} WHERE id IN ({$in})");
            }
        }

        // 4. Ajustar last_seen_at de los participantes del episodio original.
        if ($apply) {
            $byParticipant = [];
            foreach ($events as $event) {
                if (in_array((int) $event['id'], $episode0['event_ids'], true) && $event['participant_id'] !== null) {
                    $byParticipant[(int) $event['participant_id']][] = (string) $event['occurred_at'];
                }
            }
            foreach ($byParticipant as $participantId => $times) {
                $pdo->prepare(
                    'UPDATE room_occupation_participants SET last_seen_at = :last WHERE id = :id'
                )->execute([':last' => max($times), ':id' => $participantId]);
            }
        }

        // 5. Reasignar eventos de cámara por rango de cada episodio.
        $assignedCameraIds = [];
        foreach ($episodes as $i => $episode) {
            $targetId = $i === 0 ? $occupationId : $newIds[$i];
            $ids = [];
            foreach ($cameraEvents as $cameraEvent) {
                $at = (string) $cameraEvent['occurred_at'];
                $previous = $episode['previous_cut'];
                $closed = (string) $episode['closed_at'];
                if (($previous === null || $at > $previous) && $at <= $closed) {
                    $ids[] = (int) $cameraEvent['id'];
                }
            }
            if ($ids !== []) {
                if ($apply) {
                    $in = implode(',', array_map('intval', $ids));
                    $pdo->exec("UPDATE hotel_camera_events SET occupation_id = {$targetId} WHERE id IN ({$in})");
                }
                $assignedCameraIds = array_merge($assignedCameraIds, $ids);
                $cameraAssignments[$i] = ['occupation_id' => $targetId, 'camera_event_ids' => $ids];
            }
        }
        $unassignedCameraIds = [];
        foreach ($cameraEvents as $cameraEvent) {
            if (!in_array((int) $cameraEvent['id'], $assignedCameraIds, true)) {
                $unassignedCameraIds[] = (int) $cameraEvent['id'];
            }
        }
        if ($unassignedCameraIds !== []) {
            throw new RuntimeException('camera_events_outside_episode_ranges: ' . implode(',', $unassignedCameraIds));
        }

        // 6. Evento de auditoría del corte en cada episodio.
        foreach ($episodes as $i => $episode) {
            $targetId = $i === 0 ? $occupationId : $newIds[$i];
            $sourceKey = 'backfill:split:' . $targetId;
            $meta = [
                'reason' => $reason,
                'backfill' => true,
                'actor' => 'system',
                'evidence' => [
                    'cut' => (string) $episode['closed_at'],
                    'previous_cut' => $episode['previous_cut'],
                    'last_event_at' => (string) $episode['last_event_at'],
                    'event_count' => (int) $episode['event_count'],
                    'origin' => (string) $episode['origin'],
                    'camera_event_ids' => $episode['camera_event_ids'],
                ],
            ];
            if ($apply) {
                $insert = $pdo->prepare(
                    'INSERT INTO room_occupation_events
                        (occupation_id, participant_id, event_type, direction, source, confidence,
                         source_key, occurred_at, meta_json)
                     VALUES (:occ, NULL, :type, :dir, :src, :conf, :skey, :at, :meta)'
                );
                $insert->execute([
                    ':occ' => $targetId,
                    ':type' => 'MANUAL_CLOSE',
                    ':dir' => 'EXIT',
                    ':src' => 'MANUAL',
                    ':conf' => 'INFERRED',
                    ':skey' => $sourceKey,
                    ':at' => (string) $episode['closed_at'],
                    ':meta' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }
            $auditEvents[$i] = ['occupation_id' => $targetId, 'source_key' => $sourceKey, 'occurred_at' => (string) $episode['closed_at']];
        }

        // 7. Verificación en la misma transacción.
        if ($apply) {
            $expected = [];
            foreach ($episodes as $i => $episode) {
                $expected[$i === 0 ? $occupationId : $newIds[$i]] = count($episode['event_ids']) + 1; // + MANUAL_CLOSE
            }
            foreach ($expected as $id => $count) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM room_occupation_events WHERE occupation_id = :id');
                $stmt->execute([':id' => $id]);
                if ((int) $stmt->fetchColumn() !== $count) {
                    throw new RuntimeException('event_count_mismatch_for_occupation_' . $id);
                }
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM room_occupations WHERE room_id = :room AND active_marker = 1');
            $stmt->execute([':room' => (int) $occupation['room_id']]);
            if ((int) $stmt->fetchColumn() !== 0) {
                throw new RuntimeException('active_occupation_still_present');
            }
        }

        if (!$apply) {
            $pdo->rollBack();
            return [
                'applied' => false,
                'occupation' => $occupation,
                'plan' => $plan,
                'new_ids' => $newIds,
                'audit_events' => $auditEvents,
                'camera_assignments' => $cameraAssignments,
                'participant_assignments' => $participantAssignments,
                'snapshot_path' => $snapshotPath,
            ];
        }

        $pdo->commit();
        return [
            'applied' => true,
            'occupation' => $occupation,
            'plan' => $plan,
            'new_ids' => $newIds,
            'audit_events' => $auditEvents,
            'camera_assignments' => $cameraAssignments,
            'participant_assignments' => $participantAssignments,
            'snapshot_path' => $snapshotPath,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
};

try {
    $result = $run($pdo, $occupationId, $cuts, $reason, $apply, $snapshotDir);
} catch (Throwable $e) {
    fwrite(STDERR, '[occupation-split] ' . $e->getMessage() . "\n");
    exit(1);
}

$occupation = $result['occupation'];
$plan = $result['plan'];
$episodes = $plan['episodes'];

echo sprintf(
    "[occupation-split] occupation=%d room=%d status=%s active=%s %s\n",
    $occupationId,
    (int) $occupation['room_id'],
    (string) $occupation['status'],
    (string) $occupation['active_marker'],
    $result['applied'] ? 'APPLIED' : 'DRY-RUN (usa --apply para ejecutar)'
);
foreach ($episodes as $i => $episode) {
    $targetId = $i === 0 ? $occupationId : ($result['applied'] ? ($result['new_ids'][$i] ?? null) : null);
    echo sprintf(
        "  episodio %d: occ=%s %s → %s (%s) origen=%s eventos=%d participantes=%s camara=%s\n",
        $i + 1,
        $result['applied'] ? (string) $targetId : ($i === 0 ? (string) $occupationId : '(nuevo)'),
        (string) $episode['opened_at'],
        (string) $episode['closed_at'],
        format_duration((int) $episode['duration_seconds']),
        (string) $episode['origin'],
        (int) $episode['event_count'],
        implode(',', array_map('intval', $episode['participant_ids'])),
        implode(',', array_map('intval', $episode['camera_event_ids']))
    );
}
echo '  resumen: ' . json_encode($plan['summary'], JSON_UNESCAPED_SLASHES) . "\n";
if ($result['snapshot_path'] !== null) {
    echo '  snapshot: ' . $result['snapshot_path'] . "\n";
}
if (!$result['applied']) {
    echo "[occupation-split] no se ha escrito nada\n";
}

function format_duration(int $seconds): string
{
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    if ($h > 0) {
        return sprintf('%dh %dm %ds', $h, $m, $s);
    }
    if ($m > 0) {
        return sprintf('%dm %ds', $m, $s);
    }
    return sprintf('%ds', $s);
}
