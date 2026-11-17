<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\RoomOccupations\RoomOccupationService;
use App\Http\Request;
use App\Http\Response;

/**
 * RoomOccupationController — F143.
 *
 * Solo lectura. Las ocupaciones las escribe el dominio (credenciales, motor de
 * ocupación, reset). El panel carga el listado al abrir el drawer y el detalle
 * al expandir una fila; los vídeos se sirven por las rutas F141 existentes.
 */
final class RoomOccupationController
{
    public function __construct(private RoomOccupationService $occupations)
    {
    }

    public function index(Request $request): Response
    {
        $roomId = (int) $request->routeParam('id');
        if ($roomId <= 0) {
            return Response::json(400, ['error' => ['code' => 'invalid_room', 'message' => 'Room id required']]);
        }
        $from = $this->dateOrNull($request->query['from'] ?? null);
        $to = $this->dateOrNull($request->query['to'] ?? null);
        if ($from !== null && $to !== null && $from > $to) {
            return Response::json(400, ['error' => ['code' => 'invalid_range', 'message' => 'from must be <= to']]);
        }
        $limit = (int) ($request->query['limit'] ?? 50);
        $limit = max(1, min(100, $limit));
        $cursor = isset($request->query['cursor']) ? (string) $request->query['cursor'] : null;

        $result = $this->occupations->listForRoom($roomId, [
            'from' => $from,
            'to' => $to,
            'status' => isset($request->query['status']) ? (string) $request->query['status'] : null,
            'origin' => isset($request->query['origin']) ? (string) $request->query['origin'] : null,
            'with_video' => $this->truthy($request->query['with_video'] ?? null),
            'limit' => $limit,
            'cursor' => $cursor,
        ]);

        return Response::json(200, [
            'room_id' => $roomId,
            'items' => $result['items'],
            'next_cursor' => $result['next_cursor'],
            'server_ts' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    public function show(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $detail = $this->occupations->detail($id);
        if ($detail === null) {
            return Response::json(404, ['error' => ['code' => 'occupation_not_found', 'message' => 'Occupation not found']]);
        }
        return Response::json(200, ['occupation' => $detail, 'server_ts' => gmdate('Y-m-d\TH:i:s\Z')]);
    }

    private function dateOrNull(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    private function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (!is_string($value)) {
            return false;
        }
        return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
    }
}
