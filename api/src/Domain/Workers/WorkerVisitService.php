<?php
declare(strict_types=1);

namespace App\Domain\Workers;

use App\Domain\Locks\AccessEvent;
use App\Domain\Locks\AccessEventRepositoryInterface;
use App\Support\Clock;
use PDO;

/**
 * WorkerVisitService — F198.
 *
 * Single authority that decides, after a confirmed lock opening, whether a
 * worker access is a retry of the current visit or a new visit. It closes the
 * previous visit with `NEXT_ACCESS` when the retry window has elapsed.
 *
 * The decision and writes run inside a transaction with a row lock over the
 * worker's active visits for the room, so two concurrent scans cannot create
 * two visits for the same access.
 */
final class WorkerVisitService
{
    public function __construct(
        private PDO $pdo,
        private ?AccessEventRepositoryInterface $accessEvents = null
    ) {
    }

    /**
     * Resolve the visit for a confirmed opening.
     *
     * @return array{worker_session_id:int, session_reused:bool, action:string, closed_session_id:?int}
     */
    public function resolveForOpen(
        int $workerId,
        int $roomId,
        string $correlationId,
        string $provider,
        ?\DateTimeImmutable $now = null,
        int $windowSeconds = WorkerVisitPolicy::RETRY_WINDOW_SECONDS
    ): array {
        $now    = $now ?? Clock::nowUtc();
        $nowStr = $now->format('Y-m-d H:i:s.v');
        $nowEpoch = $now->getTimestamp();

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $active = $this->lockActiveVisit($workerId, $roomId);

            if ($active === null) {
                $id = $this->insertVisit($workerId, $roomId, $nowStr, $correlationId);
                $result = [
                    'worker_session_id' => $id,
                    'session_reused'    => false,
                    'action'            => WorkerVisitPolicy::ACTION_NEW,
                    'closed_session_id' => null,
                ];
            } else {
                $session = $this->hydrate($active);
                $lastAttempt = $this->lastAttemptEpoch((int) $active['id']);
                $decision = WorkerVisitPolicy::decide($session, $lastAttempt, $nowEpoch, $windowSeconds);

                if ($decision['action'] === WorkerVisitPolicy::ACTION_RETRY) {
                    $result = [
                        'worker_session_id' => (int) $active['id'],
                        'session_reused'    => true,
                        'action'            => WorkerVisitPolicy::ACTION_RETRY,
                        'closed_session_id' => null,
                    ];
                } else {
                    $this->closeVisit((int) $active['id'], WorkerSession::EXIT_KIND_NEXT_ACCESS, $nowStr);
                    $this->writeExitEvent($roomId, $session, $provider, $correlationId);
                    $id = $this->insertVisit($workerId, $roomId, $nowStr, $correlationId);
                    $result = [
                        'worker_session_id' => $id,
                        'session_reused'    => false,
                        'action'            => WorkerVisitPolicy::ACTION_CLOSE_AND_NEW,
                        'closed_session_id' => (int) $active['id'],
                    ];
                }
            }

            if ($ownTx) {
                $this->pdo->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($ownTx) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @return array<string,mixed>|null */
    private function lockActiveVisit(int $workerId, int $roomId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM worker_sessions
              WHERE worker_id = :w AND room_id = :r AND exited_at IS NULL
              ORDER BY entered_at DESC, id DESC
              LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':w' => $workerId, ':r' => $roomId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private function lastAttemptEpoch(int $sessionId): ?int
    {
        $stmt = $this->pdo->prepare(
            "SELECT MAX(occurred_at) FROM access_events
              WHERE worker_session_id = :id
                AND kind = 'QR_VALIDATE' AND result = 'OK'"
        );
        $stmt->execute([':id' => $sessionId]);
        $value = $stmt->fetchColumn();
        return WorkerVisitPolicy::toEpoch($value === false ? null : (string) $value);
    }

    private function insertVisit(int $workerId, int $roomId, string $enteredAt, string $correlationId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO worker_sessions (worker_id, room_id, entered_at, correlation_id)
             VALUES (:w, :r, :e, :c)'
        );
        $stmt->execute([
            ':w' => $workerId,
            ':r' => $roomId,
            ':e' => $enteredAt,
            ':c' => $correlationId,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    private function closeVisit(int $id, string $exitKind, string $exitedAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE worker_sessions SET exited_at = :e, exit_kind = :k
              WHERE id = :id AND exited_at IS NULL'
        );
        $stmt->execute([':e' => $exitedAt, ':k' => $exitKind, ':id' => $id]);
    }

    private function writeExitEvent(int $roomId, WorkerSession $session, string $provider, string $correlationId): void
    {
        if ($this->accessEvents === null) {
            return;
        }
        try {
            $this->accessEvents->insert(
                $roomId,
                null,
                AccessEvent::KIND_WORKER_EXIT,
                AccessEvent::RESULT_OK,
                null,
                $provider,
                $correlationId,
                [
                    'exit_kind' => WorkerSession::EXIT_KIND_NEXT_ACCESS,
                    'worker_id' => $session->workerId,
                    'reason'    => 'next_access',
                ],
                $session->id
            );
        } catch (\Throwable $e) {
            error_log('[WorkerVisitService] WORKER_EXIT event failed: ' . $e->getMessage());
        }
    }

    /** @param array<string,mixed> $row */
    private function hydrate(array $row): WorkerSession
    {
        return new WorkerSession(
            (int) $row['id'],
            (int) $row['worker_id'],
            (int) $row['room_id'],
            (string) $row['entered_at'],
            $row['exited_at'] !== null ? (string) $row['exited_at'] : null,
            $row['exit_kind'] !== null ? (string) $row['exit_kind'] : null,
            $row['correlation_id'] !== null ? (string) $row['correlation_id'] : null,
            (string) ($row['created_at'] ?? ''),
            (string) ($row['updated_at'] ?? '')
        );
    }
}
