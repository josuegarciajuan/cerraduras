<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Rooms\RoomAssignmentService;
use App\Http\Request;
use App\Http\Response;
use App\Support\Errors\BadRequestException;
use PDO;

/**
 * RoomAssignmentController — F185.
 *
 *   GET  /api/v1/rooms/{id}/assignables   packs y huecos (libres/ocupados)
 *   PUT  /api/v1/rooms/{id}/pack          {"pack_id": 12|null}
 *   PUT  /api/v1/rooms/{id}/slot          {"floor": 3, "slot_key": "H05"|null}
 *
 * Los dos PUT son seguros: `pack_in_use` / `slot_in_use` (409) cuando el
 * recurso pertenece a otra habitación. Nunca se roba en silencio.
 */
final class RoomAssignmentController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function assignables(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $layout = $request->query('layout');
        $service = RoomAssignmentService::make($this->pdo);

        return Response::json(200, $service->options($id, $layout === null ? null : (string) $layout));
    }

    public function assignPack(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $body = is_array($request->jsonBody ?? null) ? $request->jsonBody : [];
        if (!array_key_exists('pack_id', $body)) {
            throw new BadRequestException('pack_id is required (null to remove the pack)');
        }
        $raw = $body['pack_id'];
        if ($raw !== null && !is_int($raw) && !(is_string($raw) && ctype_digit($raw))) {
            throw new BadRequestException('pack_id must be an integer or null');
        }
        $packId = $raw === null ? null : (int) $raw;

        $service = RoomAssignmentService::make($this->pdo);
        $layout = isset($body['layout']) ? (string) $body['layout'] : null;

        return Response::json(200, $service->assignPack($id, $packId, $layout));
    }

    public function assignSlot(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $body = is_array($request->jsonBody ?? null) ? $request->jsonBody : [];

        $floor = $body['floor'] ?? null;
        if ($floor !== null && !is_int($floor) && !(is_string($floor) && ctype_digit($floor))) {
            throw new BadRequestException('floor must be an integer or null');
        }
        $slotKey = $body['slot_key'] ?? null;
        if ($slotKey !== null && !is_string($slotKey)) {
            throw new BadRequestException('slot_key must be a string or null');
        }

        $crmUser = $request->attr('crm_user');
        $client = $request->attr('api_client');
        $actor = 'unknown';
        if (is_object($crmUser) && isset($crmUser->email)) {
            $actor = 'crm:' . (string) $crmUser->email;
        } elseif (is_object($client) && method_exists($client, 'code')) {
            $actor = 'client:' . (string) $client->code();
        }

        $service = RoomAssignmentService::make($this->pdo);

        return Response::json(200, $service->assignSlot(
            $id,
            $floor === null ? null : (int) $floor,
            $slotKey,
            isset($body['layout']) ? (string) $body['layout'] : null,
            $actor
        ));
    }
}
