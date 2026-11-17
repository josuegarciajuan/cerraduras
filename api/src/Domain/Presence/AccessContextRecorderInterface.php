<?php
declare(strict_types=1);

namespace App\Domain\Presence;

use DateTimeImmutable;

/**
 * AccessContextRecorderInterface — F139.1.
 *
 * Registra una credencial aceptada. No confirma entrada: la cerradura puede
 * quedar habilitada hasta que alguien abra la puerta.
 */
interface AccessContextRecorderInterface
{
    public function grant(
        int $roomId,
        DateTimeImmutable $at,
        string $source,
        string $correlationId
    ): bool;
}
