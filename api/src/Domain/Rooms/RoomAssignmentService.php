<?php
declare(strict_types=1);

namespace App\Domain\Rooms;

use App\Domain\Devices\ApplyPackService;
use App\Domain\Devices\DevicePackRepository;
use App\Domain\Devices\DeviceRepository;
use App\Domain\HotelCameras\CameraTargetResolver;
use App\Domain\HotelMap\MapAssignmentService;
use App\Domain\HotelMap\MapTemplate;
use App\Support\Errors\NotFoundException;
use App\Support\Errors\UnprocessableException;
use PDO;

/**
 * RoomAssignmentService — F185.
 *
 * Punto único para cambiar el pack y el hueco del plano de una habitación
 * desde el cajón del panel CRM.
 *
 * Invariantes (las tres se validan dentro de una transacción):
 *   - un pack pertenece como máximo a una habitación;
 *   - un hueco del plano lo ocupa como máximo una habitación;
 *   - quitar el pack no borra el hueco, y mover la habitación de hueco no
 *     cambia su pack.
 *
 * Los packs y huecos ocupados se devuelven igualmente (`free=false` +
 * `used_by`) para que la interfaz los muestre deshabilitados.
 */
final class RoomAssignmentService
{
    private PDO $pdo;
    private ApplyPackService $applyPack;
    private MapAssignmentService $map;

    public function __construct(PDO $pdo, ApplyPackService $applyPack, MapAssignmentService $map)
    {
        $this->pdo = $pdo;
        $this->applyPack = $applyPack;
        $this->map = $map;
    }

    public static function make(PDO $pdo): self
    {
        return new self(
            $pdo,
            new ApplyPackService(
                new DevicePackRepository($pdo),
                new DeviceRepository($pdo),
                new RoomRepository($pdo),
                $pdo
            ),
            new MapAssignmentService($pdo)
        );
    }

    /**
     * Packs y huecos que puede elegir la sala: los libres y los suyos.
     *
     * @return array<string,mixed>
     */
    public function options(int $roomId, ?string $layoutCode = null): array
    {
        $room = $this->room($roomId);
        $layout = $this->layout($layoutCode);

        $pack = null;
        if ($room->packId !== null) {
            $stmt = $this->pdo->prepare('SELECT id, code, name FROM device_packs WHERE id = :id');
            $stmt->execute([':id' => $room->packId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row !== false) {
                $pack = [
                    'id' => (int) $row['id'],
                    'code' => (string) $row['code'],
                    'name' => (string) $row['name'],
                ];
            }
        }

        $packs = [];
        $stmt = $this->pdo->query(
            'SELECT dp.id, dp.code, dp.name, r.id AS room_id, r.code AS room_code
               FROM device_packs dp
               LEFT JOIN rooms r ON r.pack_id = dp.id
              ORDER BY dp.name ASC, dp.code ASC'
        );
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $holderId = $row['room_id'] !== null ? (int) $row['room_id'] : null;
            $packs[] = [
                'id' => (int) $row['id'],
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'free' => $holderId === null || $holderId === $roomId,
                'current' => $holderId === $roomId,
                'used_by_room' => $holderId === null || $holderId === $roomId ? null : [
                    'id' => $holderId,
                    'code' => (string) $row['room_code'],
                ],
            ];
        }

        $slots = [];
        $currentSlot = null;
        $revision = null;
        $code = $layout['code'] ?? null;
        if ($layout !== null) {
            $revision = (int) $layout['revision'];
            $template = $this->templateFor($layout);
            $resolver = new CameraTargetResolver($this->pdo, $template, $code);
            $occupied = $this->roomAssignments((int) $layout['id']);
            foreach ($template->floors() as $floorDef) {
                $floor = (int) $floorDef['n'];
                foreach ($template->roomSlots() as $slotDef) {
                    $key = (string) $slotDef['key'];
                    $slotCode = $resolver->slotCode($floor, $key);
                    $holder = $occupied[$floor . '/' . $key] ?? null;
                    $entry = [
                        'floor' => $floor,
                        'slot_key' => $key,
                        'slot_code' => $slotCode,
                        'label' => $slotCode !== null ? (string) $slotCode : $floor . '/' . $key,
                        'free' => $holder === null || $holder['room_id'] === $roomId,
                        'current' => $holder !== null && $holder['room_id'] === $roomId,
                        'used_by_room' => $holder === null || $holder['room_id'] === $roomId ? null : [
                            'id' => $holder['room_id'],
                            'code' => $holder['room_code'],
                        ],
                    ];
                    $slots[] = $entry;
                    if ($entry['current']) {
                        $currentSlot = $entry;
                    }
                }
            }
        }

        return [
            'room' => [
                'id' => $room->id,
                'code' => $room->code,
                'pack_id' => $room->packId,
                'pack' => $pack,
            ],
            'packs' => $packs,
            'layout' => $layout === null ? null : [
                'code' => (string) $layout['code'],
                'revision' => $revision,
            ],
            'slots' => $slots,
            'slot' => $currentSlot,
            'server_ts' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * Asigna o quita el pack. `pack_id = null` lo quita de la sala.
     *
     * @return array<string,mixed>
     */
    public function assignPack(int $roomId, ?int $packId, ?string $layoutCode = null): array
    {
        $this->room($roomId);
        if ($packId === null) {
            $this->applyPack->apply($roomId, 0, 'safe');
        } else {
            $this->applyPack->apply($roomId, $packId, 'safe');
        }

        return ['ok' => true] + $this->options($roomId, $layoutCode);
    }

    /**
     * Coloca la sala en un hueco del plano, la mueve o la deja sin hueco
     * (`floor`/`slot_key` a null).
     *
     * @return array<string,mixed>
     */
    public function assignSlot(
        int $roomId,
        ?int $floor,
        ?string $slotKey,
        ?string $layoutCode = null,
        string $actor = 'panel'
    ): array {
        $layout = $this->layout($layoutCode);
        if ($layout === null) {
            throw new NotFoundException('layout_not_found', ['layout' => $layoutCode]);
        }
        $template = $this->templateFor($layout);
        $roomSlots = [];
        foreach ($template->roomSlots() as $slotDef) {
            $roomSlots[(string) $slotDef['key']] = true;
        }

        $current = $this->currentSlot((int) $layout['id'], $roomId);
        $changes = [];

        $targetKey = $slotKey === null ? null : strtoupper(trim($slotKey));
        if ($targetKey === '' || $targetKey === null || $floor === null || $floor <= 0) {
            if ($current === null) {
                return ['ok' => true, 'changed' => false] + $this->options($roomId, $layoutCode);
            }
            $changes[] = [
                'floor' => (int) $current['floor'],
                'slot_key' => (string) $current['slot_key'],
                'kind' => 'ROOM',
                'room_id' => null,
            ];
        } else {
            if (!isset($roomSlots[$targetKey])) {
                throw new UnprocessableException('unknown_slot', 'La posición no existe en la plantilla', [
                    'slot_key' => $targetKey,
                    'floor' => $floor,
                ]);
            }
            if ($current !== null
                && (int) $current['floor'] === $floor
                && (string) $current['slot_key'] === $targetKey
            ) {
                return ['ok' => true, 'changed' => false] + $this->options($roomId, $layoutCode);
            }
            if ($current !== null) {
                $changes[] = [
                    'floor' => (int) $current['floor'],
                    'slot_key' => (string) $current['slot_key'],
                    'kind' => 'ROOM',
                    'room_id' => null,
                ];
            }
            $changes[] = [
                'floor' => $floor,
                'slot_key' => $targetKey,
                'kind' => 'ROOM',
                'room_id' => $roomId,
                'expect_empty' => true,
            ];
        }

        $result = $this->map->apply((string) $layout['code'], null, $changes, $actor, 'panel');

        return ['ok' => true, 'changed' => true, 'revision' => $result['revision']]
            + $this->options($roomId, $layoutCode);
    }

    private function room(int $roomId): Room
    {
        if ($roomId <= 0) {
            throw new NotFoundException('room_not_found', ['room_id' => $roomId]);
        }
        $rooms = new RoomRepository($this->pdo);
        $room = $rooms->findById($roomId);
        if ($room === null) {
            throw new NotFoundException('room_not_found', ['room_id' => $roomId]);
        }
        return $room;
    }

    /** @return array<string,mixed>|null */
    private function layout(?string $layoutCode): ?array
    {
        $code = CameraTargetResolver::normalizeLayoutCode($layoutCode);
        $stmt = $this->pdo->prepare('SELECT * FROM map_layouts WHERE code = :c LIMIT 1');
        $stmt->execute([':c' => $code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @param array<string,mixed> $layout */
    private function templateFor(array $layout): MapTemplate
    {
        $base = basename((string) $layout['template_file']);
        $candidates = [
            dirname(__DIR__, 3) . '/config/map/' . $base,
            dirname(__DIR__, 3) . '/config/map/viavalentia.v' . (int) $layout['template_version'] . '.json',
            dirname(__DIR__, 3) . '/config/map/viavalentia.v1.json',
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return MapTemplate::fromFile($path);
            }
        }
        throw new NotFoundException('template_not_found', ['template_file' => $base]);
    }

    /**
     * @return array<string,array{room_id:int,room_code:string}> "floor/slot" → sala
     */
    private function roomAssignments(int $layoutId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT a.floor, a.slot_key, a.room_id, r.code AS room_code
               FROM map_slot_assignments a
               JOIN rooms r ON r.id = a.room_id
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

    /** @return array{floor:int,slot_key:string}|null */
    private function currentSlot(int $layoutId, int $roomId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT floor, slot_key FROM map_slot_assignments
              WHERE layout_id = :l AND kind = 'ROOM' AND room_id = :r
              ORDER BY floor ASC, slot_key ASC LIMIT 1"
        );
        $stmt->execute([':l' => $layoutId, ':r' => $roomId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return ['floor' => (int) $row['floor'], 'slot_key' => (string) $row['slot_key']];
    }
}
