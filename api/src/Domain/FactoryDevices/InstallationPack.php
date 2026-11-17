<?php declare(strict_types=1);

namespace App\Domain\FactoryDevices;

use App\Support\Errors\BadRequestException;

/**
 * F144 (RF-518/RF-520): pack con el que se compiló el firmware.
 *
 * El valor es declarativo. No autoriza la asignación: el operador debe
 * reclamar el equipo a un pack real.
 */
final class InstallationPack
{
    public const PATTERN = '/^[A-Z0-9_]{1,32}$/';

    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $normalized = strtoupper(trim($value));
        if ($normalized === '') {
            return null;
        }
        if (!self::isValid($normalized)) {
            throw new BadRequestException('declared_pack must match A-Z, 0-9 or _ (max 32)');
        }
        return $normalized;
    }

    public static function isValid(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }
}
