<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

use App\Domain\HotelCameras\CameraSlotPlanner;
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
     * `$revision === null` se usa desde el cajón de la habitación (F186): no se
     * compara con la revisión del cliente, pero se bloquea el layout y se
     * revalidan los huecos dentro de la transacción.
     *
     * @param list<array{floor?:int,slot_key?:string,kind?:string,room_id?:int|null,camera_id?:int|null,hotel_camera_id?:int|null,expect_empty?:bool}> $changes
     * @return array{revision:int,applied:int,'orphaned':list<array<string,mixed>>}
     */
    public function apply(string $layoutCode, ?int $revision, array $changes, ?string $actor = null, string $origin = 'map'): array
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
            if ($revision !== null && (int) $layout['revision'] !== $revision) {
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
                    // F186: el panel CRM pide que el hueco esté libre (o ya sea
                    // de esta sala). Se valida dentro de la transacción.
                    'expect_empty' => !empty($change['expect_empty']),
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
     * Vínculos cámara → **hueco** que declara la plantilla (F152 / RF-626).
     *
     * Los huecos son la autoridad: se generan desde `camera_slots[].covers[]`
     * sin mirar qué habitación los ocupa. La operación **nunca borra** vínculos
     * `manual`; con `prune` elimina los no manuales que la plantilla ya no
     * declara.
     *
     * @return array{to_create:list<array<string,mixed>>,to_delete:list<array<string,mixed>>,extra:list<array<string,mixed>>,applied:bool,created:int,deleted:int}
     */
    public function syncCameraLinks(
        string $layoutCode,
        bool $apply = false,
        ?int $floor = null,
        bool $prune = false
    ): array {
        $template = $this->template ?? $this->loadTemplate();
        $stmt = $this->pdo->prepare('SELECT id FROM map_layouts WHERE code = :c');
        $stmt->execute([':c' => $layoutCode]);
        $layoutId = $stmt->fetchColumn();
        if ($layoutId === false) {
            throw new NotFoundException('layout_not_found', ['layout' => $layoutCode]);
        }
        $layoutId = (int) $layoutId;

        // Posiciones de cámara ya colocadas en el plano.
        $sql = "SELECT floor, slot_key, hotel_camera_id
                  FROM map_slot_assignments
                 WHERE layout_id = :l AND kind = 'CAMERA' AND hotel_camera_id IS NOT NULL";
        if ($floor !== null) {
            $sql .= ' AND floor = :f';
        }
        $stmt = $this->pdo->prepare($sql);
        $params = [':l' => $layoutId];
        if ($floor !== null) {
            $params[':f'] = $floor;
        }
        $stmt->execute($params);
        $cameraAssignments = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $cameraAssignments[] = [
                'floor' => (int) $row['floor'],
                'camera_slot_key' => (string) $row['slot_key'],
                'camera_id' => (int) $row['hotel_camera_id'],
            ];
        }

        $covers = [];
        $roomSlotKeys = [];
        foreach ($template->cameraSlots() as $camSlot) {
            $covers[(string) $camSlot['key']] = array_map(
                static fn(array $c): array => [
                    'slot' => (string) ($c['slot'] ?? ''),
                    'coverage' => (string) ($c['coverage'] ?? 'direct'),
                ],
                ($camSlot['covers'] ?? [])
            );
        }
        foreach ($template->roomSlots() as $slot) {
            $roomSlotKeys[] = (string) $slot['key'];
        }

        $expected = CameraSlotPlanner::expectedFromTemplate($cameraAssignments, $covers, $roomSlotKeys);

        $sql = 'SELECT floor, slot_key, camera_id, coverage FROM hotel_camera_slots WHERE layout_id = :l';
        if ($floor !== null) {
            $sql .= ' AND floor = :f';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $existing = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $existing[] = [
                'floor' => (int) $row['floor'],
                'slot_key' => (string) $row['slot_key'],
                'camera_id' => (int) $row['camera_id'],
                'coverage' => (string) $row['coverage'],
            ];
        }

        $diff = CameraSlotPlanner::diff($expected, $existing);

        $created = 0;
        $deleted = 0;
        if ($apply) {
            $this->pdo->beginTransaction();
            try {
                $insert = $this->pdo->prepare(
                    'INSERT INTO hotel_camera_slots (layout_id, floor, slot_key, camera_id, coverage)
                     VALUES (:l, :f, :s, :c, :v)
                     ON DUPLICATE KEY UPDATE coverage = VALUES(coverage)'
                );
                foreach ($diff['to_create'] as $link) {
                    $insert->execute([
                        ':l' => $layoutId,
                        ':f' => $link['floor'],
                        ':s' => $link['slot_key'],
                        ':c' => $link['camera_id'],
                        ':v' => $link['coverage'],
                    ]);
                    $created++;
                }
                if ($prune) {
                    $delete = $this->pdo->prepare(
                        'DELETE FROM hotel_camera_slots
                          WHERE layout_id = :l AND floor = :f AND slot_key = :s
                            AND camera_id = :c AND coverage <> :manual'
                    );
                    foreach ($diff['to_delete'] as $link) {
                        $delete->execute([
                            ':l' => $layoutId,
                            ':f' => $link['floor'],
                            ':s' => $link['slot_key'],
                            ':c' => $link['camera_id'],
                            ':manual' => 'manual',
                        ]);
                        $deleted += $delete->rowCount();
                    }
                }
                $this->pdo->commit();
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        }

        return [
            'to_create' => $diff['to_create'],
            'to_delete' => $diff['to_delete'],
            'extra' => $diff['extra'],
            'applied' => $apply,
            'created' => $created,
            'deleted' => $deleted,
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

        // F186: el hueco debe estar libre (o ser ya de esta misma sala).
        if (!empty($change['expect_empty'])
            && $current !== false
            && $current['room_id'] !== null
            && (int) $current['room_id'] !== (int) $change['room_id']
        ) {
            throw new ConflictException(
                'slot_in_use',
                'Esa posición del plano ya está ocupada por otra habitación',
                [
                    'slot_key' => (string) $change['slot_key'],
                    'floor' => (int) $change['floor'],
                    'room_id' => (int) $current['room_id'],
                    'room_code' => $this->roomCode((int) $current['room_id']),
                ]
            );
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

    private function roomCode(int $roomId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT code FROM rooms WHERE id = :id');
        $stmt->execute([':id' => $roomId]);
        $code = $stmt->fetchColumn();
        return $code === false ? null : (string) $code;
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
