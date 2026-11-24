<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use App\Domain\HotelMap\MapTemplate;
use App\Support\Config;
use PDO;

/**
 * CameraTargetResolver — F152 / RF-622, RF-623.
 *
 * Única autoridad para responder «¿qué cámaras cubren esta habitación?».
 * La relación ya no cuelga de la habitación: cuelga del **hueco** del plano.
 *
 *   rooms ──map_slot_assignments (ROOM)──► hueco (layout, floor, slot_key)
 *                                              │
 *                             hotel_camera_slots (N:M) ──► hotel_cameras
 *
 * Una habitación sin hueco no tiene cámaras (decisión del operador en F152).
 * `hotel_camera_rooms` no se lee nunca desde aquí.
 */
final class CameraTargetResolver
{
    public const DEFAULT_LAYOUT = 'viavalentia';

    private PDO $pdo;
    private ?MapTemplate $template;
    private string $layoutCode;

    public function __construct(PDO $pdo, ?MapTemplate $template = null, ?string $layoutCode = null)
    {
        $this->pdo = $pdo;
        $this->template = $template;
        $this->layoutCode = self::normalizeLayoutCode($layoutCode);
    }

    public static function normalizeLayoutCode(?string $code = null): string
    {
        $candidate = $code;
        if ($candidate === null || trim($candidate) === '') {
            $candidate = (string) (Config::get('HOTEL_CAMERA_MAP_LAYOUT', self::DEFAULT_LAYOUT) ?? self::DEFAULT_LAYOUT);
        }
        $candidate = trim($candidate);
        return $candidate === '' ? self::DEFAULT_LAYOUT : $candidate;
    }

    public function layoutCode(): string
    {
        return $this->layoutCode;
    }

    public function layoutId(): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM map_layouts WHERE code = :c LIMIT 1');
        $stmt->execute([':c' => $this->layoutCode]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /**
     * Hueco que ocupa una habitación en el layout de hotel.
     *
     * @return array{layout_id:int,floor:int,slot_key:string,slot_code:int|null}|null
     */
    public function slotForRoom(int $roomId): ?array
    {
        if ($roomId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            "SELECT a.layout_id, a.floor, a.slot_key
               FROM map_slot_assignments a
               JOIN map_layouts l ON l.id = a.layout_id
              WHERE l.code = :code AND a.kind = 'ROOM' AND a.room_id = :rid
              ORDER BY a.floor ASC, a.slot_key ASC
              LIMIT 1"
        );
        $stmt->execute([':code' => $this->layoutCode, ':rid' => $roomId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $floor = (int) $row['floor'];
        $slotKey = (string) $row['slot_key'];
        return [
            'layout_id' => (int) $row['layout_id'],
            'floor' => $floor,
            'slot_key' => $slotKey,
            'slot_code' => $this->slotCode($floor, $slotKey),
        ];
    }

    /**
     * Código visible del hueco: planta · 100 + sufijo de la plantilla.
     * El hueco de la habitación 201 es planta 2 / H20 → 201.
     */
    public function slotCode(int $floor, string $slotKey): ?int
    {
        $suffix = $this->slotSuffix($slotKey);
        if ($suffix === null || $floor <= 0) {
            return null;
        }
        return $floor * 100 + $suffix;
    }

    /** @return array<string,int> slot_key → sufijo numérico */
    public function slotSuffixes(): array
    {
        $out = [];
        foreach ($this->template()->roomSlots() as $slot) {
            $key = (string) ($slot['key'] ?? '');
            $suffix = (int) ($slot['suffix'] ?? -1);
            if ($key !== '' && $suffix >= 0) {
                $out[$key] = $suffix;
            }
        }
        return $out;
    }

    /** @return list<array{floor:int,slot_key:string,slot_code:int|null}> */
    public function floorSlots(int $floor): array
    {
        $out = [];
        foreach ($this->slotSuffixes() as $key => $suffix) {
            $out[] = [
                'floor' => $floor,
                'slot_key' => $key,
                'slot_code' => $floor > 0 ? $floor * 100 + $suffix : null,
            ];
        }
        return $out;
    }

    /**
     * Cámaras que cubren la habitación (a través de su hueco).
     *
     * @return list<array<string,mixed>>
     */
    public function camerasForRoom(int $roomId, bool $onlyEnabled = false): array
    {
        $slot = $this->slotForRoom($roomId);
        if ($slot === null) {
            return [];
        }
        return $this->camerasForSlot($slot['layout_id'], $slot['floor'], $slot['slot_key'], $onlyEnabled);
    }

    /** @return list<array<string,mixed>> */
    public function camerasForSlot(int $layoutId, int $floor, string $slotKey, bool $onlyEnabled = false): array
    {
        $sql = 'SELECT c.*, s.coverage
                  FROM hotel_camera_slots s
                  JOIN hotel_cameras c ON c.id = s.camera_id
                 WHERE s.layout_id = :l AND s.floor = :f AND s.slot_key = :s
                   AND c.archived_at IS NULL';
        if ($onlyEnabled) {
            $sql .= ' AND c.enabled = 1';
        }
        $sql .= ' ORDER BY c.label ASC, c.id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':l' => $layoutId, ':f' => $floor, ':s' => $slotKey]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Huecos que cubre una cámara, con la habitación que los ocupa ahora.
     *
     * @return list<array<string,mixed>>
     */
    public function slotsForCamera(int $cameraId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.layout_id, s.floor, s.slot_key, s.coverage,
                    r.id AS room_id, r.code AS room_code
               FROM hotel_camera_slots s
               JOIN map_layouts l ON l.id = s.layout_id
               LEFT JOIN map_slot_assignments a
                      ON a.layout_id = s.layout_id AND a.kind = "ROOM"
                     AND a.floor = s.floor AND a.slot_key = s.slot_key
               LEFT JOIN rooms r ON r.id = a.room_id
              WHERE l.code = :code AND s.camera_id = :cid
              ORDER BY s.floor ASC, s.slot_key ASC'
        );
        $stmt->execute([':code' => $this->layoutCode, ':cid' => $cameraId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $floor = (int) $row['floor'];
            $slotKey = (string) $row['slot_key'];
            $code = $this->slotCode($floor, $slotKey);
            $out[] = [
                'layout_id' => (int) $row['layout_id'],
                'floor' => $floor,
                'slot_key' => $slotKey,
                'slot_code' => $code,
                'label' => $code !== null ? (string) $code : $floor . '/' . $slotKey,
                'coverage' => (string) $row['coverage'],
                'room_id' => $row['room_id'] !== null ? (int) $row['room_id'] : null,
                'room_code' => $row['room_code'] !== null ? (string) $row['room_code'] : null,
            ];
        }
        return $out;
    }

    public function slotExists(string $slotKey): bool
    {
        return isset($this->slotSuffixes()[$slotKey]);
    }

    public function slotSuffix(string $slotKey): ?int
    {
        $map = $this->slotSuffixes();
        return $map[$slotKey] ?? null;
    }

    private function template(): MapTemplate
    {
        if ($this->template === null) {
            $this->template = MapTemplate::fromFile(dirname(__DIR__, 3) . '/config/map/viavalentia.v1.json');
        }
        return $this->template;
    }
}
