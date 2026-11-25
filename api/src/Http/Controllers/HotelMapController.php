<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\HotelCameras\CameraSlotPlanner;
use App\Domain\HotelCameras\CameraTargetResolver;
use App\Domain\HotelCameras\HotelCameraAssignmentService;
use App\Domain\HotelCameras\HotelCameraRepository;
use App\Domain\HotelMap\MapAssignmentService;
use App\Domain\HotelMap\MapRoomViewBuilder;
use App\Domain\HotelMap\MapStateService;
use App\Domain\HotelMap\MapTemplate;
use App\Http\Request;
use App\Http\Response;
use App\Support\Errors\BadRequestException;
use App\Support\Errors\NotFoundException;
use App\Support\Errors\UnprocessableException;
use PDO;

/**
 * HotelMapController — F149.
 *
 * GET /api/v1/map/layouts/{code}   plantilla + asignaciones + huérfanas
 * GET /api/v1/map/state            estado por sala con ETag / 304
 * F152: cámaras por hueco (`slot-cameras`, `slots/{floor}/{slot}/cameras`).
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

    /**
     * GET /api/v1/map/replay?layout=&from=&to=&floor=  (map:read)
     *
     * F178: reconstrucción para el modo «Reproducir».
     */
    public function replay(Request $request): Response
    {
        $code = (string) ($request->query('layout') ?? 'viavalentia');
        $from = (string) ($request->query('from') ?? '');
        $to = (string) ($request->query('to') ?? '');
        if ($from === '' || $to === '') {
            throw new BadRequestException('from y to son obligatorios');
        }
        $floorParam = $request->query('floor');
        $floor = ($floorParam === null || $floorParam === '') ? null : (int) $floorParam;

        $service = new \App\Domain\HotelMap\MapReplayService($this->pdo);
        try {
            $replay = $service->replay($code, $from, $to, $floor);
        } catch (\RuntimeException $e) {
            throw new NotFoundException('layout_not_found', ['code' => $code]);
        }

        return Response::json(200, $replay);
    }

    /**
     * PUT /api/v1/map/layouts/{code}/assignments  (map:write)
     *
     * Cuerpo: {"revision": 7, "changes": [{floor, slot_key, kind, room_id|room_id:null,
     * camera_id|camera_id:null}]}
     */
    public function putAssignments(Request $request): Response
    {
        $code = (string) $request->routeParam('code');
        $body = $request->jsonBody ?? [];
        if (!is_array($body)) {
            throw new BadRequestException('JSON body required');
        }
        $revision = $body['revision'] ?? null;
        if (!is_int($revision) && !(is_string($revision) && ctype_digit($revision))) {
            throw new BadRequestException('revision must be an integer');
        }
        $changes = $body['changes'] ?? null;
        if (!is_array($changes)) {
            throw new BadRequestException('changes must be an array');
        }

        $client = $request->attr('api_client');
        $crmUser = $request->attr('crm_user');
        $actor = 'unknown';
        if (is_object($crmUser) && isset($crmUser->email)) {
            $actor = 'crm:' . (string) $crmUser->email;
        } elseif (is_object($client) && method_exists($client, 'code')) {
            $actor = 'client:' . (string) $client->code();
        }
        $origin = (string) ($_SERVER['HTTP_X_CLIENT_ORIGIN'] ?? 'map');

        $service = new MapAssignmentService($this->pdo, $this->loadTemplate('viavalentia.v1.json', 1));
        $result = $service->apply($code, (int) $revision, array_values($changes), $actor, $origin);

        return Response::json(200, $result);
    }

    /**
     * GET /api/v1/map/layouts/{code}/inventory  (map:read)
     */
    public function inventory(Request $request): Response
    {
        $code = (string) $request->routeParam('code');
        $service = new MapAssignmentService($this->pdo, $this->loadTemplate('viavalentia.v1.json', 1));
        return Response::json(200, $service->inventory($code));
    }

    /**
     * POST /api/v1/map/layouts/{code}/camera-links/sync  (map:write)
     *
     * Cuerpo opcional: {"apply": true, "floor": 3}
     */
    public function cameraLinkSync(Request $request): Response
    {
        $code = (string) $request->routeParam('code');
        $body = $request->jsonBody ?? [];
        $apply = is_array($body) ? (bool) ($body['apply'] ?? false) : false;
        $prune = is_array($body) ? (bool) ($body['prune'] ?? false) : false;
        $floor = is_array($body) && isset($body['floor']) && $body['floor'] !== null
            ? (int) $body['floor']
            : null;

        $service = new MapAssignmentService($this->pdo, $this->loadTemplate('viavalentia.v1.json', 1));
        return Response::json(200, $service->syncCameraLinks($code, $apply, $floor, $prune));
    }


    // ------------------------------------------------------- F152: hueco↔cámara

    /**
     * GET /api/v1/map/layouts/{code}/slot-cameras  (map:read)
     *
     * Inventario de huecos de habitación del layout (con la sala que los ocupa
     * ahora) y todos los vínculos cámara→hueco. Es la fuente del editor.
     */
    public function slotCameras(Request $request): Response
    {
        $code = (string) $request->routeParam('code');
        $layout = $this->findLayout($code);
        if ($layout === null) {
            throw new NotFoundException('layout_not_found', ['code' => $code]);
        }
        $template = $this->loadTemplate((string) $layout['template_file'], (int) $layout['template_version']);
        $resolver = new CameraTargetResolver($this->pdo, $template, $code);
        $repository = new HotelCameraRepository($this->pdo);

        $floors = [];
        foreach ($template->floors() as $f) {
            $floors[] = (int) $f['n'];
        }

        $occupied = $this->roomAssignments((int) $layout['id']);
        $slots = [];
        foreach ($floors as $floor) {
            foreach ($template->roomSlots() as $slot) {
                $key = (string) $slot['key'];
                $code = $resolver->slotCode($floor, $key);
                $room = $occupied[$floor . '/' . $key] ?? null;
                $slots[] = [
                    'floor' => $floor,
                    'slot_key' => $key,
                    'slot_code' => $code,
                    'label' => $code !== null ? (string) $code : $floor . '/' . $key,
                    'room_id' => $room['room_id'] ?? null,
                    'room_code' => $room['room_code'] ?? null,
                ];
            }
        }

        $links = [];
        foreach ($repository->slotLinks((int) $layout['id']) as $row) {
            $floor = (int) $row['floor'];
            $key = (string) $row['slot_key'];
            $slotCode = $resolver->slotCode($floor, $key);
            $links[] = [
                'camera_id' => (int) $row['camera_id'],
                'camera_code' => (string) $row['camera_code'],
                'camera_label' => (string) $row['camera_label'],
                'camera_enabled' => (int) $row['enabled'] === 1,
                'floor' => $floor,
                'slot_key' => $key,
                'slot_code' => $slotCode,
                'label' => $slotCode !== null ? (string) $slotCode : $floor . '/' . $key,
                'coverage' => (string) $row['coverage'],
            ];
        }

        return Response::json(200, [
            'layout' => [
                'code' => (string) $layout['code'],
                'revision' => (int) $layout['revision'],
            ],
            'slots' => $slots,
            'links' => $links,
            'server_ts' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    /** GET /api/v1/map/layouts/{code}/slots/{floor}/{slot}/cameras  (map:read) */
    public function slotCameraList(Request $request): Response
    {
        $layout = $this->requireLayout((string) $request->routeParam('code'));
        $floor = (int) $request->routeParam('floor');
        $slotKey = strtoupper((string) $request->routeParam('slot'));
        $resolver = $this->resolverFor($layout);
        $items = [];
        foreach ($resolver->camerasForSlot((int) $layout['id'], $floor, $slotKey) as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'code' => (string) $row['code'],
                'label' => (string) $row['label'],
                'enabled' => (int) $row['enabled'] === 1,
                'archived' => $row['archived_at'] !== null,
                'coverage' => (string) ($row['coverage'] ?? 'manual'),
            ];
        }
        $slotCode = $resolver->slotCode($floor, $slotKey);
        return Response::json(200, [
            'slot' => [
                'floor' => $floor,
                'slot_key' => $slotKey,
                'slot_code' => $slotCode,
                'label' => $slotCode !== null ? (string) $slotCode : $floor . '/' . $slotKey,
            ],
            'items' => $items,
            'meta' => ['total' => count($items)],
        ]);
    }

    /** PUT /api/v1/map/layouts/{code}/slots/{floor}/{slot}/cameras/{cameraId}  (map:write) */
    public function slotCameraAssign(Request $request): Response
    {
        $layout = $this->requireLayout((string) $request->routeParam('code'));
        $body = is_array($request->jsonBody ?? null) ? $request->jsonBody : [];
        $coverage = (string) ($body['coverage'] ?? 'manual');
        $result = $this->assignmentService()->assignSlot(
            (string) $layout['code'],
            (int) $request->routeParam('floor'),
            (string) $request->routeParam('slot'),
            (int) $request->routeParam('cameraId'),
            $coverage
        );
        return Response::json(200, ['ok' => true] + $result);
    }

    /** DELETE /api/v1/map/layouts/{code}/slots/{floor}/{slot}/cameras/{cameraId}  (map:write) */
    public function slotCameraUnassign(Request $request): Response
    {
        $layout = $this->requireLayout((string) $request->routeParam('code'));
        $removed = $this->assignmentService()->unassignSlot(
            (string) $layout['code'],
            (int) $request->routeParam('floor'),
            (string) $request->routeParam('slot'),
            (int) $request->routeParam('cameraId')
        );
        return Response::json(200, ['ok' => true, 'removed' => $removed]);
    }

    /** @return array<string,mixed> */
    private function requireLayout(string $code): array
    {
        $layout = $this->findLayout($code !== '' ? $code : CameraTargetResolver::DEFAULT_LAYOUT);
        if ($layout === null) {
            throw new NotFoundException('layout_not_found', ['code' => $code]);
        }
        return $layout;
    }

    /** @param array<string,mixed> $layout */
    private function resolverFor(array $layout): CameraTargetResolver
    {
        $template = $this->loadTemplate((string) $layout['template_file'], (int) $layout['template_version']);
        return new CameraTargetResolver($this->pdo, $template, (string) $layout['code']);
    }

    private function assignmentService(): HotelCameraAssignmentService
    {
        $repository = new HotelCameraRepository($this->pdo);
        return new HotelCameraAssignmentService($this->pdo, $repository, new CameraTargetResolver($this->pdo));
    }

    /**
     * Habitación asignada a cada hueco del layout.
     *
     * @return array<string,array{room_id:int,room_code:string}> "floor/slot" → sala
     */
    private function roomAssignments(int $layoutId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT a.floor, a.slot_key, a.room_id, r.code AS room_code
               FROM map_slot_assignments a
               LEFT JOIN rooms r ON r.id = a.room_id
              WHERE a.layout_id = :l AND a.kind = 'ROOM' AND a.room_id IS NOT NULL"
        );
        $stmt->execute([':l' => $layoutId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['floor'] . '/' . (string) $row['slot_key']] = [
                'room_id' => (int) $row['room_id'],
                'room_code' => (string) $row['room_code'],
            ];
        }
        return $out;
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
