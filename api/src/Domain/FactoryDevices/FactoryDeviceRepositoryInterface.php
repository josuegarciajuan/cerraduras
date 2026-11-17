<?php
declare(strict_types=1);

namespace App\Domain\FactoryDevices;

interface FactoryDeviceRepositoryInterface
{
    public function findById(int $id): ?FactoryDevice;
    public function findByChipId(string $chipId): ?FactoryDevice;
    public function findClaimedById(int $id): ?FactoryDevice;
    /** @return array{0:FactoryDevice,1:bool} */
    public function announce(
        string $chipId,
        string $enrollmentHash,
        ?string $declaredPack = null,
        ?string $declaredVariant = null,
        ?string $declaredVersion = null
    ): array;
    public function claimAndAudit(int $id, string $actor, ?int $actorClientId = null, ?string $label = null, ?int $packId = null, ?string $subtype = null): ?FactoryDevice;
    /** @return list<FactoryDevice> */
    public function list(string $status): array;
    public function packCodeById(int $packId): ?string;
}
