<?php declare(strict_types=1);

namespace App\Domain\Devices;

final class DevicePack
{
    public int $id;
    public string $code;
    public string $name;
    /** @var list<array{id:int,kind:string,external_id:string}> resolved from devices table */
    public array $devices = [];
    public ?int $roomId;
    public ?int $antennaId = null;
    public ?string $antennaName = null;
    public ?int $pendingAntennaId = null;
    public ?string $pendingAntennaName = null;
    public string $antennaState = 'STABLE';
    public string $createdAt;
    public string $updatedAt;

    /** @param array<string,mixed> $props */
    public function __construct(array $props)
    {
        $this->id        = (int) ($props['id'] ?? 0);
        $this->code      = (string) ($props['code'] ?? '');
        $this->name      = (string) ($props['name'] ?? '');
        $this->roomId    = isset($props['room_id']) && $props['room_id'] !== null ? (int) $props['room_id'] : null;
        $this->antennaId = isset($props['antenna_id']) && $props['antenna_id'] !== null ? (int) $props['antenna_id'] : null;
        $this->antennaName = isset($props['antenna_name']) && $props['antenna_name'] !== null
            ? (string) $props['antenna_name'] : null;
        $this->pendingAntennaId = isset($props['pending_antenna_id']) && $props['pending_antenna_id'] !== null
            ? (int) $props['pending_antenna_id'] : null;
        $this->pendingAntennaName = isset($props['pending_antenna_name']) && $props['pending_antenna_name'] !== null
            ? (string) $props['pending_antenna_name'] : null;
        $this->antennaState = (string) ($props['antenna_state'] ?? 'STABLE');
        $this->createdAt = (string) ($props['created_at'] ?? '');
        $this->updatedAt = (string) ($props['updated_at'] ?? '');
    }

    public function toArray(): array
    {
        return [
            'id'         => $this->id,
            'code'       => $this->code,
            'name'       => $this->name,
            'room_id'    => $this->roomId,
            'antenna_id' => $this->antennaId,
            'antenna_name' => $this->antennaName,
            'pending_antenna_id' => $this->pendingAntennaId,
            'pending_antenna_name' => $this->pendingAntennaName,
            'antenna_state' => $this->antennaState,
            'devices'    => $this->devices,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
