<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use App\Domain\Presence\StandardOccupancyPolicy;
use App\Infrastructure\Db\PdoFactory;

/**
 * HotelCameraExitTransition — F141.
 *
 * Pure mapping from a STANDARD occupancy transition to hotel-camera actions.
 * Kept side-effect free so it can be unit tested without a database.
 *
 *   enters EXIT_VERIFY           → ['start']
 *   EXIT_VERIFY → VACANT_CONFIRMED → ['confirm']
 *   EXIT_VERIFY → anything else    → ['cancel'  (se conserva como ATTEMPT)]
 *   other transitions            → []
 */
final class HotelCameraExitTransition
{
    public const ACTION_START = 'start';
    public const ACTION_CONFIRM = 'confirm';
    public const ACTION_CANCEL = 'cancel';

    /**
     * @return list<string>
     */
    public static function actionsFor(string $previous, string $current): array
    {
        $exit = StandardOccupancyPolicy::STATE_EXIT_VERIFY;
        if ($previous !== $exit && $current === $exit) {
            return [self::ACTION_START];
        }
        if ($previous === $exit && $current === StandardOccupancyPolicy::STATE_VACANT_CONFIRMED) {
            return [self::ACTION_CONFIRM];
        }
        if ($previous === $exit && $current !== $exit) {
            return [self::ACTION_CANCEL];
        }
        return [];
    }

    /**
     * Best-effort runtime application. Never throws.
     *
     * @param list<string> $actions
     */
    public static function applySafe(
        int $roomId,
        string $cycleKey,
        string $occurredAt,
        array $actions,
        ?int $occupationId = null,
        ?int $occupationEventId = null
    ): void {
        if ($actions === [] || $cycleKey === '') {
            return;
        }
        try {
            $pdo = PdoFactory::make();
            $service = new HotelCameraRecordingService($pdo, new HotelCameraRepository($pdo));
            foreach ($actions as $action) {
                match ($action) {
                    self::ACTION_START => $service->recordExitStart(
                        $roomId, $cycleKey, $occurredAt, $occupationId, $occupationEventId
                    ),
                    self::ACTION_CONFIRM => $service->recordExitConfirmed($roomId, $cycleKey),
                    self::ACTION_CANCEL => $service->recordExitCancelled($roomId, $cycleKey),
                    default => null,
                };
            }
        } catch (\Throwable $e) {
            error_log('[hotel-cameras] exit transition failed: ' . $e->getMessage());
        }
    }
}
