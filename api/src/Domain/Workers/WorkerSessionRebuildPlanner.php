<?php
declare(strict_types=1);

namespace App\Domain\Workers;

/**
 * WorkerSessionRebuildPlanner — F198.
 *
 * Pure planner for the historical rebuild of `worker_sessions`. It groups a
 * worker+room scan sequence with the same 120 s sliding window used live and
 * decides, for each group, whether it keeps the original session id or needs a
 * new visit row.
 *
 * Input scans must be ordered by occurred_at ascending. `sessionMeta` maps an
 * original session id to its `exited_at` / `exit_kind` so a consolidated
 * physical exit is preserved.
 */
final class WorkerSessionRebuildPlanner
{
    public const WINDOW_SECONDS = WorkerVisitPolicy::RETRY_WINDOW_SECONDS;

    /**
     * @param list<array{ae_id:int, occurred_at:string, worker_session_id:int}> $scans
     * @param array<int,array{exited_at:?string, exit_kind:?string}> $sessionMeta
     * @return list<array{
     *   action:string, source_session_id:int, entered_at:string,
     *   exited_at:?string, exit_kind:?string,
     *   ae_ids:list<int>, scan_count:int
     * }>
     */
    public static function plan(array $scans, array $sessionMeta, int $window = self::WINDOW_SECONDS): array
    {
        if ($scans === []) {
            return [];
        }

        // Group by consecutive gap <= window.
        $groups = [];
        $current = [];
        $prevEpoch = null;
        foreach ($scans as $scan) {
            $epoch = WorkerVisitPolicy::toEpoch((string) $scan['occurred_at']) ?? 0;
            if ($current !== [] && $prevEpoch !== null && ($epoch - $prevEpoch) > $window) {
                $groups[] = $current;
                $current = [];
            }
            $current[] = $scan;
            $prevEpoch = $epoch;
        }
        if ($current !== []) {
            $groups[] = $current;
        }

        $used = [];
        $out = [];
        $total = count($groups);
        foreach ($groups as $i => $group) {
            $first = $group[0];
            $candidate = (int) $first['worker_session_id'];
            $keep = !isset($used[$candidate]);
            if ($keep) {
                $used[$candidate] = true;
            }

            $isLast = ($i === $total - 1);
            $nextEntered = $isLast ? null : (string) $groups[$i + 1][0]['occurred_at'];

            $exitedAt = null;
            $exitKind = null;
            $meta = $sessionMeta[$candidate] ?? ['exited_at' => null, 'exit_kind' => null];

            if ($keep && !empty($meta['exited_at'])) {
                // Consolidated physical exit of the original session.
                $exitedAt = (string) $meta['exited_at'];
                $exitKind = $meta['exit_kind'] !== null ? (string) $meta['exit_kind'] : null;
                if (!$isLast && self::lte($exitedAt, $nextEntered)) {
                    // Physical exit belongs to this group; keep it.
                } elseif (!$isLast) {
                    // Exit inconsistent with a later scan; infer at next access.
                    $exitedAt = $nextEntered;
                    $exitKind = WorkerSession::EXIT_KIND_NEXT_ACCESS;
                }
            } elseif (!$isLast) {
                $exitedAt = $nextEntered;
                $exitKind = WorkerSession::EXIT_KIND_NEXT_ACCESS;
            }

            $aeIds = [];
            foreach ($group as $scan) {
                $aeIds[] = (int) $scan['ae_id'];
            }

            $out[] = [
                'action'            => $keep ? 'keep' : 'new',
                'source_session_id' => $candidate,
                'entered_at'        => (string) $first['occurred_at'],
                'exited_at'         => $exitedAt,
                'exit_kind'         => $exitKind,
                'ae_ids'            => $aeIds,
                'scan_count'        => count($group),
            ];
        }

        return $out;
    }

    private static function lte(string $a, string $b): bool
    {
        return (WorkerVisitPolicy::toEpoch($a) ?? 0) <= (WorkerVisitPolicy::toEpoch($b) ?? 0);
    }
}
