<?php
declare(strict_types=1);

namespace App\Domain\FactoryDevices;

use App\Domain\Devices\Device;
use App\Support\Errors\BadRequestException;
use App\Support\Errors\ConflictException;
use App\Support\Errors\NotFoundException;

final class FactoryDeviceService
{
    public function __construct(private FactoryDeviceRepositoryInterface $repository) {}

    /** @return array{data:array<string,mixed>,created:bool} */
    public function announce(
        string $chipId,
        string $factoryKey,
        ?string $declaredPack = null,
        ?string $declaredVariant = null,
        ?string $declaredVersion = null
    ): array {
        if (!preg_match('/^[0-9a-f]{12}$/', $chipId)) {
            throw new BadRequestException('chip_id must be exactly 12 lowercase hexadecimal characters');
        }
        if (!FactoryCredential::validKey($factoryKey)) {
            throw new BadRequestException('factory credential is invalid');
        }
        $pack = InstallationPack::normalize($declaredPack);
        $variant = $declaredVariant !== null ? strtoupper(trim($declaredVariant)) : null;
        if ($variant === '') {
            $variant = null;
        }
        if ($variant !== null && !in_array($variant, ['CERRADURA', 'IMAN'], true)) {
            throw new BadRequestException('declared_variant must be CERRADURA or IMAN');
        }
        $version = $declaredVersion !== null ? trim($declaredVersion) : null;
        if ($version === '') {
            $version = null;
        }
        if ($version !== null && strlen($version) > 32) {
            throw new BadRequestException('declared_firmware_version is too long');
        }
        [$device, $created] = $this->repository->announce(
            $chipId,
            FactoryCredential::hash($factoryKey),
            $pack,
            $variant,
            $version
        );
        return ['data' => $device->toArray(), 'created' => $created];
    }

    /** @return list<array<string,mixed>> */
    public function list(string $status = 'PENDING'): array
    {
        $status = strtoupper($status);
        if (!in_array($status, ['PENDING', 'CLAIMED', 'ALL'], true)) {
            throw new BadRequestException('status must be PENDING, CLAIMED or ALL');
        }
        return array_map(fn (FactoryDevice $d) => $d->toArray(), $this->repository->list($status));
    }

    /**
     * F144/RF-521: el pack declarado es informativo. Si el operador elige otro,
     * debe confirmarlo explícitamente y queda auditado.
     *
     * @return array<string,mixed>
     */
    public function claim(
        int $id,
        string $actor,
        ?int $actorClientId = null,
        ?string $label = null,
        ?int $packId = null,
        ?string $subtype = null,
        bool $confirmPackMismatch = false
    ): array {
        // F97: every claimed ESP is an RPI. Legacy callers without subtype keep
        // creating ESP-cerradura; an explicit IMAN is validated here.
        $variant = Device::normalizeEspVariant($subtype);
        if (!Device::isValidSubtype(Device::KIND_RPI, $variant)) {
            throw new BadRequestException('subtype must be CERRADURA or IMAN');
        }
        $device = $this->repository->findById($id);
        if ($device === null) {
            $device = $this->repository->findClaimedById($id);
            if ($device === null) throw new NotFoundException('Factory device not found');
            return $device->toArray();
        }

        if (!$confirmPackMismatch && $device->declaredPack !== null && $packId !== null) {
            $assignedCode = $this->repository->packCodeById($packId);
            if ($assignedCode === null) {
                throw new NotFoundException('Pack no encontrado');
            }
            if (strtoupper($assignedCode) !== $device->declaredPack) {
                throw new ConflictException(
                    'declared_pack_mismatch',
                    'Firmware declares a different pack',
                    [
                        'declared_pack' => $device->declaredPack,
                        'requested_pack_id' => $packId,
                        'requested_pack_code' => strtoupper($assignedCode),
                    ]
                );
            }
        }

        $claimed = $this->repository->claimAndAudit($id, $actor, $actorClientId, $label, $packId, $variant);
        return ($claimed ?? $device)->toArray();
    }
}
