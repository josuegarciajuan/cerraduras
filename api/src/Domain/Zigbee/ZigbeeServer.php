<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

/**
 * ZigbeeServer — F147.
 *
 * Servidor donde viven Zigbee2MQTT/Mosquitto y el coordinador. El comando de
 * acceso es informativo (se muestra y se copia); la aplicación nunca ejecuta
 * SSH desde un formulario.
 */
final class ZigbeeServer
{
    public int $id;
    public string $code;
    public string $name;
    public ?string $description;
    public ?string $address;
    public ?string $accessCommand;
    public string $environment;
    public bool $enabled;
    public ?string $notes;
    public string $createdAt;
    public string $updatedAt;
    /** @var int */
    public int $antennaCount = 0;

    /** @param array<string,mixed> $row */
    public function __construct(array $row)
    {
        $this->id            = (int) ($row['id'] ?? 0);
        $this->code          = (string) ($row['code'] ?? '');
        $this->name          = (string) ($row['name'] ?? '');
        $this->description   = isset($row['description']) ? (string) $row['description'] : null;
        $this->address       = isset($row['address']) ? (string) $row['address'] : null;
        $this->accessCommand = isset($row['access_command']) ? (string) $row['access_command'] : null;
        $this->environment   = (string) ($row['environment'] ?? 'other');
        $this->enabled       = (bool) ($row['enabled'] ?? true);
        $this->notes         = isset($row['notes']) ? (string) $row['notes'] : null;
        $this->createdAt     = (string) ($row['created_at'] ?? '');
        $this->updatedAt     = (string) ($row['updated_at'] ?? '');
        $this->antennaCount  = (int) ($row['antenna_count'] ?? 0);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id'             => $this->id,
            'code'           => $this->code,
            'name'           => $this->name,
            'description'    => $this->description,
            'address'        => $this->address,
            'access_command' => $this->accessCommand,
            'environment'    => $this->environment,
            'enabled'        => $this->enabled,
            'notes'          => $this->notes,
            'antenna_count'  => $this->antennaCount,
            'created_at'     => $this->createdAt,
            'updated_at'     => $this->updatedAt,
        ];
    }
}
