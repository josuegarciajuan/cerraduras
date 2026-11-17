<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use App\Support\Errors\NotFoundException;
use App\Support\Errors\UnprocessableException;
use PDO;

/**
 * HotelCameraAssignmentService — F141.
 *
 * Enforces the product rule: only STANDARD rooms can receive hotel cameras.
 * Assignment is N:M and idempotent; unassignment never destroys history.
 */
final class HotelCameraAssignmentService
{
    public function __construct(
        private PDO $pdo,
        private HotelCameraRepository $repo
    ) {
    }

    public function assign(int $cameraId, int $roomId): void
    {
        if ($this->repo->findCamera($cameraId) === null) {
            throw new NotFoundException('Camera not found', ['camera_id' => $cameraId]);
        }
        $code = $this->repo->roomTypeCode($roomId);
        if ($code === null) {
            throw new NotFoundException('Room not found', ['room_id' => $roomId]);
        }
        if ($code !== 'STANDARD') {
            throw new UnprocessableException(
                'room_type_not_supported',
                'Solo las habitaciones STANDARD admiten cámaras del hotel',
                ['room_type' => $code]
            );
        }
        $this->repo->assign($cameraId, $roomId);
    }

    public function unassign(int $cameraId, int $roomId): bool
    {
        return $this->repo->unassign($cameraId, $roomId);
    }
}
