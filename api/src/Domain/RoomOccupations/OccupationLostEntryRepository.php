<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

use App\Infrastructure\Db\PdoFactory;
use PDO;

/**
 * F201 — lectura de candidatos para unir accesos partidos.
 *
 * Solo lee. La decisión vive en `OccupationLostEntryAuditor` y la escritura en
 * `OccupationMergeService`.
 */
final class OccupationLostEntryRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? PdoFactory::make();
    }

    /**
     * @return list<array{source:array<string,mixed>,target:array<string,mixed>,candidate:array<string,mixed>}>
     */
    public function findCandidates(
        string $fromSql,
        string $toSql,
        ?string $roomCode = null,
        int $limit = 500
    ): array {
        $sql = 'SELECT o.*, r.code AS room_code
                  FROM room_occupations o
                  JOIN rooms r ON r.id = o.room_id
                 WHERE o.status = :status
                   AND o.opened_at >= :from
                   AND o.opened_at <= :to';
        $params = [
            ':status' => OccupationStatus::ENTRY_NOT_CONFIRMED,
            ':from' => $fromSql,
            ':to' => $toSql,
        ];
        if ($roomCode !== null && trim($roomCode) !== '') {
            $sql .= ' AND r.code = :room';
            $params[':room'] = trim($roomCode);
        }
        $sql .= ' ORDER BY o.opened_at ASC, o.id ASC LIMIT ' . max(1, min(2000, $limit));

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $sources = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $out = [];
        foreach ($sources as $source) {
            $target = $this->findNextTarget(
                (int) $source['room_id'],
                (string) $source['opened_at']
            );
            if ($target === null) {
                continue;
            }
            $evidence = $this->evidence(
                (int) $source['room_id'],
                (string) $source['opened_at'],
                (string) $target['opened_at'],
                (string) ($target['opened_at'] ?? '')
            );
            $targetFirst = $this->firstEventType((int) $target['id']);
            $gap = self::secondsBetween((string) $source['opened_at'], (string) $target['opened_at']);
            $out[] = [
                'source' => $source,
                'target' => $target,
                'candidate' => [
                    'source_status' => (string) $source['status'],
                    'target_status' => (string) $target['status'],
                    'gap_seconds' => $gap,
                    'presence_applied' => $evidence['presence_applied'],
                    'close_at' => $evidence['close_at'],
                    'target_opened_at' => (string) $target['opened_at'],
                    'close_matches_target' => $evidence['close_matches_target'],
                    'extra_open' => $evidence['extra_open'],
                    'target_first_event' => $targetFirst,
                ],
            ];
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    private function findNextTarget(int $roomId, string $openedAt): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM room_occupations
              WHERE room_id = :room
                AND opened_at > :opened
                AND status IN ('OCCUPIED','COMPLETED','VACANCY_VERIFY','UNCERTAIN')
              ORDER BY opened_at ASC, id ASC
              LIMIT 1"
        );
        $stmt->execute([':room' => $roomId, ':opened' => $openedAt]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /**
     * @return array{presence_applied:bool,close_at:?string,close_matches_target:bool,extra_open:bool}
     */
    private function evidence(int $roomId, string $from, string $to, string $targetOpened): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT sensor, value, occurred_at, applied
               FROM presence_events
              WHERE room_id = :room
                AND occurred_at >= :from
                AND occurred_at <= :to
              ORDER BY occurred_at ASC, id ASC'
        );
        $stmt->execute([':room' => $roomId, ':from' => $from, ':to' => $to]);

        $presence = false;
        $closeAt = null;
        $firstOpenAt = null;
        $extraOpen = false;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if ((int) ($row['applied'] ?? 0) !== 1) {
                continue;
            }
            $sensor = strtoupper((string) $row['sensor']);
            $value = strtoupper((string) $row['value']);
            $at = (string) $row['occurred_at'];
            if ($sensor === 'PRESENCE' && $value === 'PRESENT') {
                $presence = true;
            } elseif ($sensor === 'PROXIMITY' && $value === 'OPEN') {
                if ($firstOpenAt === null) {
                    $firstOpenAt = $at;
                } elseif (strtotime($at) > strtotime($firstOpenAt) + 1) {
                    $extraOpen = true;
                }
            } elseif ($sensor === 'PROXIMITY' && $value === 'CLOSED') {
                $closeAt = $at;
            }
        }

        $closeMatches = $closeAt !== null
            && abs(strtotime($closeAt) - strtotime($targetOpened)) <= 2;

        return [
            'presence_applied' => $presence,
            'close_at' => $closeAt,
            'close_matches_target' => $closeMatches,
            'extra_open' => $extraOpen,
        ];
    }

    private function firstEventType(int $occupationId): string
    {
        $stmt = $this->pdo->prepare(
            'SELECT event_type FROM room_occupation_events
              WHERE occupation_id = :id
              ORDER BY occurred_at ASC, id ASC LIMIT 1'
        );
        $stmt->execute([':id' => $occupationId]);
        $value = $stmt->fetchColumn();
        return $value === false ? '' : (string) $value;
    }

    private static function secondsBetween(string $from, string $to): int
    {
        return (int) strtotime($to) - (int) strtotime($from);
    }
}
