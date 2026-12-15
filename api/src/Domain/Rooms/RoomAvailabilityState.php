<?php
declare(strict_types=1);

namespace App\Domain\Rooms;

/**
 * RoomAvailabilityState — F205.
 *
 * Pure projection from persisted room signals to the four availability
 * states exposed by GET /api/v1/rooms/availability. Precedence is fixed:
 *   UNAVAILABLE -> OCCUPIED -> RESERVED -> FREE
 */
final class RoomAvailabilityState
{
    public const OCCUPIED    = 'OCCUPIED';
    public const RESERVED    = 'RESERVED';
    public const FREE        = 'FREE';
    public const UNAVAILABLE = 'UNAVAILABLE';

    /** Room.status values that take a STANDARD room out of the listing. */
    private const OUT_OF_SERVICE_STATUSES = [
        Room::STATUS_CLEANING,
        Room::STATUS_OUT_OF_SERVICE,
    ];

    /**
     * @param array{
     *   status?:?string,
     *   stay_status?:?string,
     *   guest_inside?:bool,
     *   workers_inside?:int
     * } $room
     */
    public static function classify(array $room): string
    {
        $status = strtoupper(trim((string) ($room['status'] ?? Room::STATUS_FREE)));
        if (in_array($status, self::OUT_OF_SERVICE_STATUSES, true)) {
            return self::UNAVAILABLE;
        }

        $stayStatus = $room['stay_status'] ?? null;
        $stayStatus = $stayStatus !== null ? strtoupper(trim((string) $stayStatus)) : null;

        if (
            $stayStatus === Room::STATUS_OCCUPIED
            || $stayStatus === Room::STATUS_OVERSTAY
            || !empty($room['guest_inside'])
            || (int) ($room['workers_inside'] ?? 0) > 0
        ) {
            return self::OCCUPIED;
        }

        if ($stayStatus === Room::STATUS_RESERVED) {
            return self::RESERVED;
        }

        return self::FREE;
    }

    /**
     * Guest inside = confirmed entry on the active stay or a live presence
     * report (PRESENT, not stale). Unknown or stale presence never counts.
     */
    public static function guestInside(
        ?string $presenceState,
        ?string $presenceEventAt,
        ?string $entryConfirmedAt,
        int $now,
        int $presenceStaleSeconds
    ): bool {
        if ($entryConfirmedAt !== null && trim($entryConfirmedAt) !== '') {
            return true;
        }
        if (strtoupper(trim((string) $presenceState)) !== 'PRESENT') {
            return false;
        }
        if ($presenceEventAt === null || trim($presenceEventAt) === '') {
            return false;
        }
        $ts = strtotime(trim($presenceEventAt) . ' UTC');
        if ($ts === false) {
            return false;
        }
        return ($now - $ts) <= max(1, $presenceStaleSeconds);
    }
}
