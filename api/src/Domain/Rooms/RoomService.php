<?php
declare(strict_types=1);

namespace App\Domain\Rooms;

use App\Support\Errors\ConflictException;
use App\Support\Errors\NotFoundException;
use App\Support\Errors\UnprocessableException;

/**
 * RoomService: CRUD business logic for rooms.
 *
 * State transitions driven by operational events (RESERVED, OCCUPIED,
 * OVERSTAY, EXITED) are owned by dedicated services (StayStateMachine,
 * ExitRuleEvaluator, DebtsService). This service covers only:
 *   - Listing/filtering
 *   - Create / update metadata (code, type, simulated override)
 *   - Admin-driven state transitions (see RoomStateService).
 */
final class RoomService
{
    private RoomRepositoryInterface $rooms;
    private RoomTypeRepositoryInterface $roomTypes;

    public function __construct(RoomRepositoryInterface $rooms, RoomTypeRepositoryInterface $roomTypes)
    {
        $this->rooms = $rooms;
        $this->roomTypes = $roomTypes;
    }

    /**
     * @param array<string,mixed> $filters
     * @return list<Room>
     */
    public function listFiltered(array $filters, int $limit, int $offset): array
    {
        return $this->rooms->listFiltered($filters, $limit, $offset);
    }

    public function getOrFail(int $id): Room
    {
        $r = $this->rooms->findById($id);
        if ($r === null) {
            throw new NotFoundException('Room not found', ['room_id' => $id]);
        }
        return $r;
    }

    /**
     * F127: resolve a room by its real code (TPV/VB6 codhab).
     */
    public function getByCodeOrFail(string $code): Room
    {
        $room = $this->rooms->findByCode(trim($code));
        if ($room === null) {
            throw new NotFoundException('Room not found by code', ['code' => $code]);
        }
        return $room;
    }

    public function create(string $code, int $roomTypeId, ?bool $simulatedOverride, ?string $notes = null, mixed $floor = null): Room
    {
        $code = trim($code);
        $this->validateCode($code);
        $floor = $this->normalizeFloor($floor);
        if ($this->roomTypes->findById($roomTypeId) === null) {
            throw new NotFoundException('Room type not found', ['room_type_id' => $roomTypeId]);
        }
        if ($this->rooms->findByCode($code) !== null) {
            throw new ConflictException(
                'room_code_exists',
                'Room code already exists',
                ['code' => $code]
            );
        }
        $id = $this->rooms->insert($code, $roomTypeId, $simulatedOverride, $notes, $floor);
        return $this->getOrFail($id);
    }

    /**
     * Update metadata. Does NOT change `status`; use RoomStateService for that.
     *
     * @param array<string,mixed> $fields
     */
    public function update(int $id, array $fields): Room
    {
        $room = $this->getOrFail($id);
        $updates = [];

        if (array_key_exists('code', $fields)) {
            $newCode = trim((string) $fields['code']);
            $this->validateCode($newCode);
            if ($newCode !== $room->code) {
                $existing = $this->rooms->findByCode($newCode);
                if ($existing && $existing->id !== $room->id) {
                    throw new ConflictException('Code already used by another room');
                }
                $updates['code'] = $newCode;
            }
        }

        if (array_key_exists('room_type_id', $fields)) {
            $rtId = (int) $fields['room_type_id'];
            if ($this->roomTypes->findById($rtId) === null) {
                throw new NotFoundException('Room type not found');
            }
            $updates['room_type_id'] = $rtId;
        }

        if (array_key_exists('simulated_override', $fields)) {
            $v = $fields['simulated_override'];
            if ($v === null) {
                $updates['simulated_override'] = null;
            } else {
                $updates['simulated_override'] = (bool) $v ? 1 : 0;
            }
        }

        if (array_key_exists('notes', $fields)) {
            $updates['notes'] = $fields['notes'] === null ? null : (string) $fields['notes'];
        }
        if (array_key_exists('pack_id', $fields)) {
            $packId = ($fields['pack_id'] === null || $fields['pack_id'] === '')
                ? null
                : (int) $fields['pack_id'];
            // F185: un pack no puede estar en dos habitaciones. Antes este
            // PATCH lo "robaba" en silencio a la otra sala.
            if ($packId !== null) {
                $holder = $this->rooms->findByPackId($packId);
                if ($holder !== null && $holder->id !== $room->id) {
                    throw new ConflictException(
                        'pack_in_use',
                        'Ese pack ya está asignado a otra habitación',
                        [
                            'pack_id' => $packId,
                            'room_code' => $holder->code,
                            'rooms' => [['room_id' => $holder->id, 'room_code' => $holder->code]],
                        ]
                    );
                }
            }
            $updates['pack_id'] = $packId;
        }
        if (array_key_exists('floor', $fields)) {
            $updates['floor'] = $this->normalizeFloor($fields['floor']);
        }
        if (array_key_exists('presence_check_seconds', $fields)) {
            $v = $fields['presence_check_seconds'];
            $updates['presence_check_seconds'] = $v === null || $v === '' ? null : (int) $v;
        }
        if (array_key_exists('presence_mode_override', $fields)) {
            $v = $fields['presence_mode_override'];
            if ($v === null || $v === '') {
                $updates['presence_mode_override'] = null;
            } else {
                $mode = (string) $v;
                if (!RoomType::isValidPresenceMode($mode)) {
                    throw new UnprocessableException(
                        'invalid_presence_mode',
                        'presence_mode_override is not supported',
                        ['field' => 'presence_mode_override', 'allowed' => RoomType::presenceModes()]
                    );
                }
                $updates['presence_mode_override'] = $mode;
            }
        }

        // RF-21: detect pack removal to trigger room reset
        $packRemoved = array_key_exists('pack_id', $fields)
            && $fields['pack_id'] === null
            && $room->packId !== null;

        $this->rooms->update($id, $updates);

        if ($packRemoved) {
            $this->rooms->resetAfterPackRemoval($id);
        }

        return $this->getOrFail($id);
    }

    public function delete(int $id): void
    {
        $this->getOrFail($id);
        $this->rooms->delete($id);
    }

    private function validateCode(string $code): void
    {
        if ($code === '') {
            throw new UnprocessableException('invalid_code', 'code is required');
        }
        if (mb_strlen($code) > 32) {
            throw new UnprocessableException('invalid_code', 'code must be <= 32 chars');
        }
    }

    /**
     * F149 / RF-571: valida la planta de la habitación.
     * 0 = sin planta real (salas existentes y de pruebas); 1..99 = planta.
     */
    private function normalizeFloor(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (!is_numeric($value)) {
            throw new UnprocessableException(
                'invalid_floor',
                'floor must be an integer between 0 and 99',
                ['field' => 'floor', 'allowed' => '0..99']
            );
        }
        $floor = (int) $value;
        if ($floor < 0 || $floor > 99) {
            throw new UnprocessableException(
                'invalid_floor',
                'floor must be an integer between 0 and 99',
                ['field' => 'floor', 'allowed' => '0..99']
            );
        }
        return $floor;
    }
}
