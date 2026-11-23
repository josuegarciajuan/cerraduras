<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

use App\Support\Errors\ConflictException;
use App\Support\Errors\NotFoundException;
use App\Support\Errors\UnprocessableException;
use PDO;

/**
 * MapAssignmentService — F149 / RF-574, RF-581, RF-587.
 *
 * Asigna, sustituye y libera posiciones del plano con **concurrencia optimista**
 * (la revisión del layout debe coincidir), validación de tipo de posición y
 * auditoría en `map_assignment_history`.
 *
 * Invariantes:
 *   - una posición solo admite el tipo que declara la plantilla (H→ROOM, C→CAMERA);
 *   - una sala o cámara no puede estar en dos posiciones del mismo layout;
 *   - liberar (`null`) deja el hueco vacío y visible en el plano.
 *
 * La coherencia `kind ↔ id` se valida aquí porque MariaDB no permite un CHECK
 * sobre columnas con clave foránea (error 1901).
 */
final class MapAssignmentService
{
    public const KINDS = ['ROOM', 'CAMERA'];

    private PDO $pdo;
    private ?MapTemplate $template;

    public function __construct(PDO $pdo, ?MapTemplate $template = null)
    {
        $this->pdo = $pdo;
        $this->template = $template;
    }

    /**
     * @param list<array{floor?:int,slot_key?:string,kind?:string,room_id?:int|null,camera_id?:int|null,hotel_camera_id?:int|null}> $changes
     * @return array{revision:int,applied:int,'orphaned':list<array<string,mixed>>}
     */
    public function apply(string $layoutCode, int $revision, array $changes, ?string $actor = null, string $origin = 'map'): array
    {
        if ($changes === []) {
            throw new UnprocessableException('empty_changes', 'No hay cambios que aplicar');
        }
        $template = $this->template ?? $this->loadTemplate();

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM map_layouts WHERE code = :c FOR UPDATE');
            $stmt->execute([':c' => $layoutCode]);
            $layout = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($layout === false) {
                $this->pdo->rollBack();
                throw new NotFoundException('layout_not_found', ['layout' => $layoutCode]);
            }
            $layoutId = (int) $layout['id'];
            if ((int) $layout['revision'] !== $revision) {
                $this->pdo->rollBack();
                throw new ConflictException(
                    'revision_conflict',
                    'El plano cambió desde que lo abriste',
                    ['expected' => (int) $layout['revision'], 'sent' => $revision]
                );
            }

            $slotKinds = $this->templateSlotKinds($template);
            $seenSlots = [];
            $seenRefs = [];
            $normalized = [];

            foreach ($changes as $i => $change) {
                $floor = (int) ($change['floor'] ?? 0);
                $slot = (string) ($change['slot_key'] ?? '');
                $kind = strtoupper((string) ($change['kind'] ?? ''));
                if ($floor <= 0) {
                    $this->fail('invalid_floor', 'La planta debe ser mayor que 0', ['index' => $i]);
                }
                if (!isset($slotKinds[$slot])) {
                    $this->fail('unknown_slot', 'La posición no existe en la plantilla', ['slot_key' => $slot]);
                }
                if (!in_array($kind, self::KINDS, true)) {
                    $this->fail('slot_kind_mismatch', 'kind debe ser ROOM o CAMERA', ['slot_key' => $slot]);
                }
                if ($slotKinds[$slot] !== $kind) {
                    $this->fail('slot_kind_mismatch', 'La posición no admite ese tipo', [
                        'slot_key' => $slot, 'expected' => $slotKinds[$slot], 'sent' => $kind,
                    ]);
                }
                $slotKey = $floor . '/' . $slot;
                if (isset($seenSlots[$slotKey])) {
                    $this->fail('duplicate_slot', 'La misma posición aparece dos veces', ['slot_key' => $slot, 'floor' => $floor]);
                }
                $seenSlots[$slotKey] = true;

                $roomId = null;
                $cameraId = null;
                if ($kind === 'ROOM') {
                    $value = $change['room_id'] ?? null;
                    if ($value !== null) {
                        $roomId = (int) $value;
                        if ($roomId <= 0 || !$this->roomExists($roomId)) {
                            $this->fail('unknown_room', 'La sala no existe', ['room_id' => $value]);
                        }
                        $ref = 'ROOM:' . $roomId;
                        if (isset($seenRefs[$ref])) {
                            $this->fail('duplicate_assignment', 'La sala está en dos posiciones', ['room_id' => $roomId]);
                        }
                        $seenRefs[$ref] = true;
                    }
                } else {
                    $value = $change['camera_id'] ?? $change['hotel_camera_id'] ?? null;
                    if ($value !== null) {
                        $cameraId = (int) $value;
                        if ($cameraId <= 0 || !$this->cameraExists($cameraId)) {
                            $this->fail('unknown_camera', 'La cámara no existe o está archivada', ['camera_id' => $value]);
                        }
                        $ref = 'CAMERA:' . $cameraId;
                        if (isset($seenRefs[$ref])) {
                            $this->fail('duplicate_assignment', 'La cámara está en dos posiciones', ['camera_id' => $cameraId]);
                        }
                        $seenRefs[$ref] = true;
                    }
                }

                $normalized[] = [
                    'floor' => $floor,
                    'slot_key' => $slot,
                    'kind' => $kind,
                    'room_id' => $roomId,
                    'camera_id' => $cameraId,
                ];
            }

            $applied = 0;
            foreach ($normalized as $change) {
                $applied += $this->applyOne($layoutId, $change, (int) $layout['template_version']);
            }

            $newRevision = (int) $layout['revision'] + 1;
            $this->pdo->prepare('UPDATE map_layouts SET revision = :r WHERE id = :id')
                ->execute([':r' => $newRevision, ':id' => $layoutId]);
            $this->pdo->prepare(
                'INSERT INTO map_assignment_history (layout_id, revision, actor, origin, changes_json)
                 VALUES (:l, :r, :a, :o, :c)'
            )->execute([
                ':l' => $layoutId,
                ':r' => $newRevision,
                ':a' => $actor !== null ? substr($actor, 0, 64) : null,
                ':o' => substr($origin, 0, 24),
                ':c' => json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);

            $orphaned = $this->orphaned($layoutId, $template);
            $this->pdo->commit();
        } catch (NotFoundException | ConflictException | UnprocessableException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        } catch (\PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                throw new UnprocessableException('duplicate_assignment', 'Esa posición o ese elemento ya está asignado', [
                    'sqlstate' => $e->getCode(),
                ]);
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['revision' => $newRevision, 'applied' => $applied, 'orphaned' => $orphaned];
    }

    /**
     * Salas y cámaras sin colocar (RF-574, bandeja del editor).
     *
     * @return array{rooms:list<array<string,mixed>>,cameras:list<array<string,mixed>>,server_ts:string}
     */
    public function inventory(string $layoutCode): array
    {
        $stmt = $this->pdo->prepare('SELECT id FROM map_layouts WHERE code = :c');
        $stmt->execute([':c' => $layoutCode]);
        $layoutId = $stmt->fetchColumn();
        if ($layoutId === false) {
            throw new NotFoundException('layout_not_found', ['layout' => $layoutCode]);
        }

        $rooms = [];
        $stmt = $this->pdo->prepare(
            "SELECT r.id AS room_id, r.code, r.floor, r.status, rt.code AS room_type_code
               FROM rooms r
               LEFT JOIN room_types rt ON rt.id = r.room_type_id
              WHERE NOT EXISTS (
                    SELECT 1 FROM map_slot_assignments a
                     WHERE a.layout_id = :l AND a.kind = 'ROOM' AND a.room_id = r.id)
              ORDER BY r.floor ASC, r.code ASC"
        );
        $stmt->execute([':l' => (int) $layoutId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rooms[] = [
                'room_id' => (int) $row['room_id'],
                'code' => (string) $row['code'],
                'floor' => (int) $row['floor'],
                'status' => (string) $row['status'],
                'room_type_code' => $row['room_type_code'],
            ];
        }

        $cameras = [];
        $stmt = $this->pdo->prepare(
            "SELECT c.id AS camera_id, c.code, c.label
               FROM hotel_cameras c
              WHERE c.archived_at IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM map_slot_assignments a
                     WHERE a.layout_id = :l AND a.kind = 'CAMERA' AND a.hotel_camera_id = c.id)
              ORDER BY c.code ASC"
        );
        $stmt->execute([':l' => (int) $layoutId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $cameras[] = [
                'camera_id' => (int) $row['camera_id'],
                'code' => (string) $row['code'],
                'label' => (string) $row['label'],
            ];
        }

        return ['rooms' => $rooms, 'cameras' => $cameras, 'server_ts' => gmdate('Y-m-d\TH:i:s\Z')];
    }

    /**
     * Vínculos cámara → habitación que faltan según la plantilla (RF-575).
     *
     * **Nunca borra**: informa de los vínculos existentes que no vienen de la
     * plantilla (`extra`, incluidos los manuales) y solo crea los que faltan.
     *
     * @return array{to_create:list<array<string,mixed>>,extra:list<array<string,mixed>>,applied:bool,created:int}
     */
    public function syncCameraLinks(string $layoutCode, bool $apply = false, ?int $floor = null): array
    {
        $template = $this->template ?? $this->loadTemplate();
        $stmt = $this->pdo->prepare('SELECT id FROM map_layouts WHERE code = :c');
        $stmt->execute([':c' => $layoutCode]);
        $layoutId = $stmt->fetchColumn();
        if ($layoutId === false) {
            throw new NotFoundException('layout_not_found', ['layout' => $layoutCode]);
        }

        $stmt = $this->pdo->prepare(
            "SELECT floor, slot_key, kind, room_id, hotel_camera_id FROM map_slot_assignments
              WHERE layout_id = :l" . ($floor !== null ? ' AND floor = :f' : '')
        );
        $params = [':l' => (int) $layoutId];
        if ($floor !== null) {
            $params[':f'] = $floor;
        }
        $stmt->execute($params);
        $bySlot = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $bySlot[(int) $row['floor']][(string) $row['slot_key']] = $row;
        }

        // Posiciones de habitación de la plantilla: `covers[].slot` usa la clave
        // de la posición (H01…H20), no el sufijo.
        $roomSlots = [];
        foreach ($template->roomSlots() as $slot) {
            $roomSlots[(string) $slot['key']] = true;
        }

        $expected = [];
        foreach ($bySlot as $floorNumber => $slots) {
            foreach ($template->cameraSlots() as $camSlot) {
                $camKey = (string) $camSlot['key'];
                $assignment = $slots[$camKey] ?? null;
                if ($assignment === null || $assignment['hotel_camera_id'] === null) {
                    continue;
                }
                $cameraId = (int) $assignment['hotel_camera_id'];
                foreach (($camSlot['covers'] ?? []) as $cover) {
                    $roomSlot = (string) ($cover['slot'] ?? '');
                    if (!isset($roomSlots[$roomSlot])) {
                        continue;
                    }
                    $roomAssignment = $slots[$roomSlot] ?? null;
                    if ($roomAssignment === null || $roomAssignment['room_id'] === null) {
                        continue;
                    }
                    $roomId = (int) $roomAssignment['room_id'];
                    $expected[$cameraId . '|' . $roomId] = [
                        'camera_id' => $cameraId,
                        'room_id' => $roomId,
                        'coverage' => (string) ($cover['coverage'] ?? 'direct'),
                        'floor' => (int) $floorNumber,
                        'slot' => (string) ($cover['slot'] ?? ''),
                    ];
                }
            }
        }

        $existing = [];
        $stmt = $this->pdo->prepare('SELECT camera_id, room_id, coverage FROM hotel_camera_rooms');
        $stmt->execute();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $existing[(int) $row['camera_id'] . '|' . (int) $row['room_id']] = (string) $row['coverage'];
        }

        $toCreate = [];
        foreach ($expected as $key => $link) {
            if (!isset($existing[$key])) {
                $toCreate[] = $link;
            }
        }
        // `extra`: vínculos existentes que la plantilla no generaría para este
        // layout. Solo se informan los que tocan a una cámara o a una sala del
        // layout; nunca se borran.
        $layoutCameras = [];
        $layoutRooms = [];
        foreach ($bySlot as $slots) {
            foreach ($slots as $assignment) {
                if ($assignment['hotel_camera_id'] !== null) {
                    $layoutCameras[(int) $assignment['hotel_camera_id']] = true;
                }
                if ($assignment['room_id'] !== null) {
                    $layoutRooms[(int) $assignment['room_id']] = true;
                }
            }
        }
        $extra = [];
        foreach ($existing as $key => $coverage) {
            if (isset($expected[$key])) {
                continue;
            }
            [$cameraId, $roomId] = array_map('intval', explode('|', $key));
            if (!isset($layoutCameras[$cameraId]) && !isset($layoutRooms[$roomId])) {
                continue;
            }
            $extra[] = ['camera_id' => $cameraId, 'room_id' => $roomId, 'coverage' => $coverage];
        }

        $created = 0;
        if ($apply && $toCreate !== []) {
            $insert = $this->pdo->prepare(
                'INSERT IGNORE INTO hotel_camera_rooms (camera_id, room_id, coverage) VALUES (:c, :r, :v)'
            );
            $this->pdo->beginTransaction();
            foreach ($toCreate as $link) {
                $insert->execute([':c' => $link['camera_id'], ':r' => $link['room_id'], ':v' => $link['coverage']]);
                $created += $insert->rowCount();
            }
            $this->pdo->commit();
        }

        return [
            'to_create' => $toCreate,
            'extra' => $extra,
            'applied' => $apply,
            'created' => $created,
        ];
    }

    /** @param array<string,mixed> $change */
    private function applyOne(int $layoutId, array $change, int $templateVersion): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, kind, room_id, hotel_camera_id FROM map_slot_assignments
              WHERE layout_id = :l AND floor = :f AND slot_key = :s FOR UPDATE'
        );
        $stmt->execute([':l' => $layoutId, ':f' => $change['floor'], ':s' => $change['slot_key']]);
        $current = $stmt->fetch(PDO::FETCH_ASSOC);

        $refColumn = $change['kind'] === 'ROOM' ? 'room_id' : 'hotel_camera_id';
        $refValue = $change['kind'] === 'ROOM' ? $change['room_id'] : $change['camera_id'];

        if ($refValue === null) {
            // Liberar el hueco.
            if ($current === false) {
                return 0;
            }
            $this->pdo->prepare('DELETE FROM map_slot_assignments WHERE id = :id')->execute([':id' => (int) $current['id']]);
            return 1;
        }

        // La referencia no puede estar en otra posición.
        $stmt = $this->pdo->prepare(
            "SELECT id, floor, slot_key FROM map_slot_assignments
              WHERE layout_id = :l AND {$refColumn} = :r LIMIT 1"
        );
        $stmt->execute([':l' => $layoutId, ':r' => $refValue]);
        $holder = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($holder !== false && ($current === false || (int) $holder['id'] !== (int) $current['id'])) {
            $label = (int) $holder['floor'] . '/' . (string) $holder['slot_key'];
            $this->fail('duplicate_assignment', 'El elemento ya ocupa otra posición', [
                'occupied_at' => $label, 'kind' => $change['kind'],
            ]);
        }

        if ($current !== false) {
            $this->pdo->prepare(
                'UPDATE map_slot_assignments
                    SET kind = :k, room_id = :r, hotel_camera_id = :c, template_version = :v
                  WHERE id = :id'
            )->execute([
                ':k' => $change['kind'],
                ':r' => $change['room_id'],
                ':c' => $change['camera_id'],
                ':v' => $templateVersion,
                ':id' => (int) $current['id'],
            ]);
            return 1;
        }

        $this->pdo->prepare(
            'INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
             VALUES (:l, :f, :s, :k, :r, :c, :v)'
        )->execute([
            ':l' => $layoutId,
            ':f' => $change['floor'],
            ':s' => $change['slot_key'],
            ':k' => $change['kind'],
            ':r' => $change['room_id'],
            ':c' => $change['camera_id'],
            ':v' => $templateVersion,
        ]);
        return 1;
    }

    /**
     * @return array<string,string> slot_key → kind
     */
    private function templateSlotKinds(MapTemplate $template): array
    {
        $kinds = [];
        foreach ($template->roomSlots() as $slot) {
            $kinds[(string) $slot['key']] = 'ROOM';
        }
        foreach ($template->cameraSlots() as $slot) {
            $kinds[(string) $slot['key']] = 'CAMERA';
        }
        return $kinds;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function orphaned(int $layoutId, MapTemplate $template): array
    {
        $valid = $this->templateSlotKinds($template);
        $stmt = $this->pdo->prepare('SELECT floor, slot_key, kind FROM map_slot_assignments WHERE layout_id = :l');
        $stmt->execute([':l' => $layoutId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if (!isset($valid[(string) $row['slot_key']])) {
                $out[] = ['floor' => (int) $row['floor'], 'slot_key' => (string) $row['slot_key'], 'kind' => (string) $row['kind']];
            }
        }
        return $out;
    }

    private function roomExists(int $roomId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM rooms WHERE id = :id');
        $stmt->execute([':id' => $roomId]);
        return $stmt->fetchColumn() !== false;
    }

    private function cameraExists(int $cameraId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM hotel_cameras WHERE id = :id AND archived_at IS NULL');
        $stmt->execute([':id' => $cameraId]);
        return $stmt->fetchColumn() !== false;
    }

    private function roomInLayout(int $layoutId, int $roomId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM map_slot_assignments WHERE layout_id = :l AND kind = 'ROOM' AND room_id = :r"
        );
        $stmt->execute([':l' => $layoutId, ':r' => $roomId]);
        return $stmt->fetchColumn() !== false;
    }

    private function loadTemplate(): MapTemplate
    {
        $path = dirname(__DIR__, 3) . '/config/map/viavalentia.v1.json';
        return MapTemplate::fromFile($path);
    }

    /** @param array<string,mixed> $details */
    private function fail(string $code, string $message, array $details = []): never
    {
        throw new UnprocessableException($code, $message, $details);
    }
}
