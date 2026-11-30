<?php
declare(strict_types=1);

namespace App\Domain\Devices;

use App\Domain\Rooms\RoomRepositoryInterface;
use App\Support\Errors\ConflictException;
use App\Support\Errors\ForbiddenException;
use App\Support\Errors\NotFoundException;
use App\Support\Errors\UnprocessableException;

/**
 * DeviceService: admin-facing operations for devices.
 *
 * Enforces:
 *  - The parent room exists.
 *  - kind is one of the supported ENUM values.
 *  - At most one device per (room, kind).
 *  - External id uniqueness per kind.
 *  - RPI devices MAY link to an api_clients row; the validity of that row
 *    is delegated to the FK and looked up on demand from callers.
 */
final class DeviceService
{
    private DeviceRepositoryInterface $devices;
    private RoomRepositoryInterface $rooms;

    public function __construct(DeviceRepositoryInterface $devices, RoomRepositoryInterface $rooms)
    {
        $this->devices = $devices;
        $this->rooms = $rooms;
    }

    /** @return list<Device> */
    public function listForRoom(int $roomId): array
    {
        return $this->devices->listForRoom($roomId);
    }

    /** @return list<Device> */
    public function listAll(): array
    {
        return $this->devices->findAll();
    }

    public function findForRoomKind(int $roomId, string $kind): ?Device
    {
        return $this->devices->findForRoomKind($roomId, $kind);
    }

    /**
     * Resolve the room associated to a given RPI device external id.
     * Used by QrValidateService to map the Raspberry's device_id to its room.
     * Canonical model (F30): the room always resolves through the pack.
     */
    public function findRoomIdForRpiExternalId(string $externalId): ?int
    {
        $d = $this->devices->findByKindAndExternalId(Device::KIND_RPI, $externalId);
        if ($d === null || $d->packId === null) {
            return null;
        }
        return $this->devices->resolveRoomId($d->id);
    }

    /**
     * @param array<string,mixed>|null $meta
     */
    public function create(
        int $packId,
        string $kind,
        string $externalId,
        ?string $label,
        ?int $apiClientId,
        ?array $meta,
        ?string $subtype = null,
        ?string $transport = null
    ): Device {
        $this->validateKind($kind);
        // F97: legacy clients that omit subtype keep creating ESP-cerradura.
        if ($kind === Device::KIND_RPI) {
            $subtype = Device::normalizeEspVariant($subtype);
        }
        $this->validateSubtype($kind, $subtype);
        $this->validateExternalId($externalId);
        $this->validateTransport($transport);

        if ($this->devices->findByKindAndExternalId($kind, $externalId) !== null) {
            throw new ConflictException(
                'device_external_exists',
                'Ya existe un dispositivo con ese external_id para este tipo',
                ['kind' => $kind, 'external_id' => $externalId]
            );
        }

        $id = $this->devices->insert(
            $packId,
            $kind,
            $externalId,
            $label,
            $apiClientId,
            $meta,
            $subtype,
            Device::normalizeTransport($transport)
        );
        $device = $this->devices->findById($id);
        if ($device === null) {
            throw new \RuntimeException('Device not found after insert');
        }
        return $device;
    }

    /**
     * Canonical (F30): create a device inside the pack assigned to a room.
     * Devices never bind to a room directly; the pack owns them. If the room
     * has no pack, there is nowhere canonical to place the device.
     *
     * @param array<string,mixed>|null $meta
     */
    public function createInRoom(
        int $roomId,
        string $kind,
        string $externalId,
        ?string $label,
        ?int $apiClientId,
        ?array $meta,
        ?string $subtype = null,
        ?string $transport = null
    ): Device {
        $room = $this->rooms->findById($roomId);
        if ($room === null) {
            throw new NotFoundException('Room not found', ['room_id' => $roomId]);
        }
        if ($room->packId === null) {
            throw new UnprocessableException(
                'room_has_no_pack',
                'La habitación no tiene pack asignado; asigna un pack antes de crear dispositivos',
                ['room_id' => $roomId]
            );
        }
        return $this->create(
            $room->packId,
            $kind,
            $externalId,
            $label,
            $apiClientId,
            $meta,
            $subtype,
            $transport
        );
    }

    /**
     * Partial update of an existing device. `kind` is intentionally immutable;
     * to "move" a device between packs, update its `pack_id`.
     *
     * @param array<string,mixed> $fields
     */
    public function update(int $id, array $fields): Device
    {
        $current = $this->devices->findById($id);
        if ($current === null) {
            throw new NotFoundException('Device not found', ['device_id' => $id]);
        }
        $sanitized = [];
        if (array_key_exists('external_id', $fields) && $fields['external_id'] !== null) {
            $ext = (string) $fields['external_id'];
            $this->validateExternalId($ext);
            if ($ext !== $current->externalId) {
                $conflict = $this->devices->findByKindAndExternalId($current->kind, $ext);
                if ($conflict !== null && $conflict->id !== $id) {
                    throw new ConflictException(
                        'device_external_id_taken',
                        'Another device of this kind uses the same external_id',
                        ['kind' => $current->kind, 'external_id' => $ext]
                    );
                }
            }
            $sanitized['external_id'] = $ext;
        }
        if (array_key_exists('api_client_id', $fields)) {
            $v = $fields['api_client_id'];
            $sanitized['api_client_id'] = $v === null ? null : (int) $v;
        }
        if (array_key_exists('meta', $fields)) {
            $m = $fields['meta'];
            if ($m !== null && !is_array($m)) {
                throw new UnprocessableException('invalid_meta', 'meta must be an object or null');
            }
            $sanitized['meta_json'] = $m === null ? null : json_encode($m, JSON_UNESCAPED_UNICODE);
        }
        if (array_key_exists('pack_id', $fields)) {
            $destPack = $fields['pack_id'] === null ? null : (int) $fields['pack_id'];
            // F187: un pack admite un único ESP. Cualquier PATCH (incluido el
            // modal de packs) falla si el destino ya tiene otro RPI, en lugar de
            // dejar dos placas en el mismo pack.
            if ($current->kind === Device::KIND_RPI
                && $destPack !== null
                && $destPack !== $current->packId
            ) {
                $occupant = $this->devices->findOneByPackAndKind($destPack, Device::KIND_RPI);
                if ($occupant !== null && $occupant->id !== $current->id) {
                    throw new ConflictException(
                        'pack_has_multiple_esp',
                        'El pack destino ya tiene otro ESP',
                        [
                            'pack_id' => $destPack,
                            'device_id' => $occupant->id,
                            'external_id' => $occupant->externalId,
                        ]
                    );
                }
            }
            $sanitized['pack_id'] = $destPack;
        }
        if (array_key_exists('label', $fields)) {
            $sanitized['label'] = $fields['label'] === null ? null : (string) $fields['label'];
        }
        if (array_key_exists('subtype', $fields)) {
            $st = $fields['subtype'] === null ? null : (string) $fields['subtype'];
            if ($current->kind === Device::KIND_RPI) {
                $st = Device::normalizeEspVariant($st);
                // F100: la variante efectiva de un RPI solo cambia con una
                // operación OTA confirmada. El panel usa
                // POST /devices/{id}/firmware-update.
                if ($st !== Device::normalizeEspVariant($current->subtype)) {
                    throw new UnprocessableException(
                        'firmware_update_required',
                        'Changing the ESP variant requires a remote firmware update',
                        ['current' => Device::normalizeEspVariant($current->subtype), 'requested' => $st]
                    );
                }
            }
            $this->validateSubtype($current->kind, $st);
            $sanitized['subtype'] = $st;
        }
        if (array_key_exists('transport', $fields)) {
            $tr = $fields['transport'] === null ? null : (string) $fields['transport'];
            $this->validateTransport($tr);
            $sanitized['transport'] = Device::normalizeTransport($tr);
        }
        if (!empty($sanitized)) {
            $this->devices->update($id, $sanitized);
        }
        $reloaded = $this->devices->findById($id);
        if ($reloaded === null) {
            throw new \RuntimeException('Device disappeared during update');
        }
        return $reloaded;
    }

    public function delete(int $id): void
    {
        $existing = $this->devices->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Device not found', ['device_id' => $id]);
        }
        $this->devices->delete($id);
    }

    private function validateKind(string $kind): void
    {
        if (!in_array($kind, Device::allKinds(), true)) {
            throw new UnprocessableException(
                'invalid_kind',
                'Unsupported device kind',
                ['allowed' => Device::allKinds()]
            );
        }
    }

    /**
     * Camera devices (KIND_CAMERA) must declare EXTERIOR|INTERIOR; any other
     * kind must not carry a subtype (F60/RF-68.2).
     */
    public function validateSubtype(string $kind, ?string $subtype): void
    {
        if (Device::isValidSubtype($kind, $subtype)) {
            return;
        }
        if ($kind === Device::KIND_CAMERA) {
            if ($subtype === null || $subtype === '') {
                throw new UnprocessableException(
                    'subtype_required',
                    'Las cámaras requieren subtipo EXTERIOR o INTERIOR',
                    ['field' => 'subtype', 'allowed' => Device::cameraPositions()]
                );
            }
            throw new UnprocessableException(
                'subtype_invalid',
                'Subtipo de cámara no válido',
                ['field' => 'subtype', 'allowed' => Device::cameraPositions()]
            );
        }
        if ($kind === Device::KIND_RPI) {
            throw new UnprocessableException(
                'subtype_invalid',
                'El ESP requiere subtipo CERRADURA o IMAN',
                ['field' => 'subtype', 'allowed' => Device::espVariants()]
            );
        }
        throw new UnprocessableException(
            'subtype_not_allowed',
            'Solo las cámaras y los ESP admiten subtipo',
            ['field' => 'subtype']
        );
    }

    private function validateTransport(?string $transport): void
    {
        if (strtoupper(trim((string) $transport)) === Device::TRANSPORT_TUYA) {
            throw new UnprocessableException(
                'tuya_transport_removed',
                'Tuya devices are retired; only Zigbee2MQTT/local transports are accepted',
                ['field' => 'transport']
            );
        }
        if (Device::isValidTransport($transport)) {
            return;
        }
        throw new UnprocessableException(
            'invalid_transport',
            'Unsupported device transport',
            ['field' => 'transport', 'allowed' => Device::transports()]
        );
    }

    private function validateExternalId(string $externalId): void
    {
        $externalId = trim($externalId);
        if ($externalId === '') {
            throw new UnprocessableException('invalid_external_id', 'external_id is required');
        }
        if (mb_strlen($externalId) > 128) {
            throw new UnprocessableException(
                'invalid_external_id',
                'external_id must be <= 128 chars'
            );
        }
    }

    /**
     * Mark/unmark a device as identified ("mírame") by its chip/external id.
     * Called by the ESP32 when the physical identify button is pressed/released.
     *
     * @return array{identified:bool,room_id:int,device_id:int,identified_at?:string,previously_identified_at?:string}
     */
    public function identify(string $externalId, bool $state): array
    {
        $before = $this->devices->findByKindAndExternalId(Device::KIND_RPI, $externalId);
        if ($before === null) {
            throw new ForbiddenException(
                'device_mismatch',
                'Device not registered',
                ['external_id' => $externalId]
            );
        }

        $previouslyAt = $before->identifiedAt;

        $updated = $this->devices->markIdentified($externalId, $state);
        if ($updated === null) {
            throw new \RuntimeException('Device disappeared during identify');
        }

        // Canonical model (F30): the room always resolves through the pack.
        $roomId = ($updated->packId !== null) ? $this->devices->resolveRoomId($updated->id) : null;

        $result = [
            'identified' => $updated->isIdentified,
            'room_id'    => $roomId,
            'device_id'  => $updated->id,
        ];

        if ($updated->isIdentified) {
            $result['identified_at'] = $updated->identifiedAt ?? '';
        } elseif ($previouslyAt !== null) {
            $result['previously_identified_at'] = $previouslyAt;
        }

        return $result;
    }

    /** @return list<array{room_id:int,code:string,device_id:int,external_id:string,identified_at:string}> */
    public function findIdentified(): array
    {
        return $this->devices->findIdentified();
    }

    /**
     * Admin force-unidentify a device by id.
     */
    public function unidentify(int $deviceId): void
    {
        $device = $this->devices->findById($deviceId);
        if ($device === null) {
            throw new NotFoundException('Device not found', ['device_id' => $deviceId]);
        }
        $this->devices->markIdentified($device->externalId, false);
    }
}
