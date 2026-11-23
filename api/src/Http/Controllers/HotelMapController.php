<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\HotelMap\MapRoomViewBuilder;
use App\Domain\HotelMap\MapStateService;
use App\Domain\HotelMap\MapTemplate;
use App\Http\Request;
use App\Http\Response;
use App\Support\Errors\NotFoundException;
use PDO;

/**
 * HotelMapController — F149.
 *
 * GET /api/v1/map/layouts/{code}   plantilla + asignaciones + huérfanas
 * GET /api/v1/map/state            estado por sala con ETag / 304
 */
final class HotelMapController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function layout(Request $request): Response
    {
        $code = (string) $request->routeParam('code');
        $layout = $this->findLayout($code);
        if ($layout === null) {
            throw new NotFoundException('layout_not_found', ['code' => $code]);
        }

        $template = $this->loadTemplate((string) $layout['template_file'], (int) $layout['template_version']);
        $assignments = $this->assignments((int) $layout['id']);
        $validSlots = [];
        foreach ($template->roomSlots() as $slot) {
            $validSlots[(string) $slot['key']] = 'ROOM';
        }
        foreach ($template->cameraSlots() as $slot) {
            $validSlots[(string) $slot['key']] = 'CAMERA';
        }

        $orphaned = [];
        foreach ($assignments as $a) {
            if (!isset($validSlots[$a['slot_key']])) {
                $orphaned[] = $a;
            }
        }

        return Response::json(200, [
            'layout' => [
                'code' => (string) $layout['code'],
                'name' => (string) $layout['name'],
                'template_version' => (int) $layout['template_version'],
                'template_sha256' => (string) $layout['template_sha256'],
                'revision' => (int) $layout['revision'],
            ],
            'template' => $template->toArray(),
            'assignments' => $assignments,
            'orphaned' => $orphaned,
            'server_ts' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    public function state(Request $request): Response
    {
        $code = (string) ($request->query('layout') ?? 'viavalentia');
        $floorParam = $request->query('floor');
        $floor = ($floorParam === null || $floorParam === '') ? null : (int) $floorParam;

        $service = new MapStateService($this->pdo, new MapRoomViewBuilder($this->pdo));
        try {
            ['state' => $state, 'etag' => $etag] = $service->state($code, $floor);
        } catch (\RuntimeException $e) {
            throw new NotFoundException('layout_not_found', ['code' => $code]);
        }

        $ifNoneMatch = (string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
        if ($ifNoneMatch !== '' && trim($ifNoneMatch) === $etag) {
            return new Response(304, ['ETag' => $etag], '');
        }

        return Response::json(200, $state, ['ETag' => $etag]);
    }

    /** @return array<string,mixed>|null */
    private function findLayout(string $code): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM map_layouts WHERE code = :c');
        $stmt->execute([':c' => $code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private function loadTemplate(string $file, int $version): MapTemplate
    {
        $base = basename($file);
        $candidates = [
            dirname(__DIR__, 3) . '/config/map/' . $base,
            dirname(__DIR__, 3) . '/config/map/viavalentia.v' . $version . '.json',
            dirname(__DIR__, 3) . '/config/map/viavalentia.v1.json',
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return MapTemplate::fromFile($path);
            }
        }
        throw new \RuntimeException('template_not_found');
    }

    /** @return list<array<string,mixed>> */
    private function assignments(int $layoutId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT a.floor, a.slot_key, a.kind, a.room_id, a.hotel_camera_id,
                    a.template_version, a.updated_at,
                    r.code AS room_code,
                    c.code AS camera_code
               FROM map_slot_assignments a
               LEFT JOIN rooms r ON r.id = a.room_id
               LEFT JOIN hotel_cameras c ON c.id = a.hotel_camera_id
              WHERE a.layout_id = :l
              ORDER BY a.floor, a.slot_key"
        );
        $stmt->execute([':l' => $layoutId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = [
                'floor' => (int) $row['floor'],
                'slot_key' => (string) $row['slot_key'],
                'kind' => (string) $row['kind'],
                'room_id' => $row['room_id'] !== null ? (int) $row['room_id'] : null,
                'room_code' => $row['room_code'],
                'camera_id' => $row['hotel_camera_id'] !== null ? (int) $row['hotel_camera_id'] : null,
                'camera_code' => $row['camera_code'],
                'template_version' => (int) $row['template_version'],
                'updated_at' => $row['updated_at'],
            ];
        }
        return $out;
    }
}
