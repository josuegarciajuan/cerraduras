<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Rooms\RoomAvailabilityService;
use App\Http\Request;
use App\Http\Response;
use PDO;

/**
 * RoomAvailabilityController — F206.
 *
 * GET /api/v1/rooms/availability: one availability state per STANDARD room.
 */
final class RoomAvailabilityController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function index(Request $request): Response
    {
        return Response::json(200, (new RoomAvailabilityService($this->pdo))->list());
    }
}
