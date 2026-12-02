<?php
declare(strict_types=1);

namespace App\Domain\Workers;

/**
 * WorkerVisitPolicy — F198.
 *
 * A worker visit is a physical entry into a room. F123 reused the active
 * worker session for every access-key scan. F198 replaces that behaviour:
 *
 *   - No active visit            → NEW
 *   - Access within the window   → RETRY (same visit)
 *   - Access beyond the window   → CLOSE_AND_NEW (previous visit ends here)
 *
 * The window is measured between consecutive accepted accesses of the same
 * visit (`access_events` QR_VALIDATE OK). It is inclusive: exactly 120 s is
 * still a retry.
 *
 * This policy is pure so both the live path and the historical rebuild share
 * the same decision.
 */
final class WorkerVisitPolicy
{
    public const ACTION_NEW           = 'NEW';
    public const ACTION_RETRY         = 'RETRY';
    public const ACTION_CLOSE_AND_NEW = 'CLOSE_AND_NEW';

    /** Inclusive retry window in seconds. */
    public const RETRY_WINDOW_SECONDS = 120;

    /**
     * @param WorkerSession|null $activeVisit      Active visit for the worker+room.
     * @param int|null           $lastAttemptEpoch Last accepted access epoch (seconds), or null.
     * @param int                $nowEpoch         Current access epoch (seconds).
     * @param int                $windowSeconds    Inclusive retry window.
     * @return array{action:string, session:?WorkerSession}
     */
    public static function decide(
        ?WorkerSession $activeVisit,
        ?int $lastAttemptEpoch,
        int $nowEpoch,
        int $windowSeconds = self::RETRY_WINDOW_SECONDS
    ): array {
        if ($activeVisit === null) {
            return ['action' => self::ACTION_NEW, 'session' => null];
        }

        // Fail-safe: an active visit without a usable previous attempt keeps
        // the visit instead of fabricating a close. Splitting a real visit is
        // worse than two scans in one.
        if ($lastAttemptEpoch === null) {
            return ['action' => self::ACTION_RETRY, 'session' => $activeVisit];
        }

        $delta = $nowEpoch - $lastAttemptEpoch;
        $window = max(0, $windowSeconds);

        if ($delta <= $window) {
            return ['action' => self::ACTION_RETRY, 'session' => $activeVisit];
        }

        return ['action' => self::ACTION_CLOSE_AND_NEW, 'session' => $activeVisit];
    }

    /**
     * Parse a `YYYY-mm-dd HH:ii:ss(.fff)` UTC timestamp into epoch seconds.
     */
    public static function toEpoch(?string $timestamp): ?int
    {
        if ($timestamp === null || trim($timestamp) === '') {
            return null;
        }
        $ts = strtotime($timestamp . ' UTC');
        return $ts === false ? null : $ts;
    }
}
