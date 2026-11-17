<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

/**
 * F143 — estados canónicos de una ocupación física.
 *
 * Una ocupación agrupa un episodio continuo de uso de la sala. No se reabre:
 * tras COMPLETED/ENTRY_NOT_CONFIRMED/MANUALLY_CLOSED una nueva entrada crea
 * otra ocupación.
 */
final class OccupationStatus
{
    public const ENTRY_PENDING       = 'ENTRY_PENDING';
    public const OCCUPIED            = 'OCCUPIED';
    public const VACANCY_VERIFY      = 'VACANCY_VERIFY';
    public const UNCERTAIN           = 'UNCERTAIN';
    public const COMPLETED           = 'COMPLETED';
    public const ENTRY_NOT_CONFIRMED = 'ENTRY_NOT_CONFIRMED';
    public const MANUALLY_CLOSED     = 'MANUALLY_CLOSED';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::ENTRY_PENDING,
            self::OCCUPIED,
            self::VACANCY_VERIFY,
            self::UNCERTAIN,
            self::COMPLETED,
            self::ENTRY_NOT_CONFIRMED,
            self::MANUALLY_CLOSED,
        ];
    }

    /** @return list<string> */
    public static function open(): array
    {
        return [self::ENTRY_PENDING, self::OCCUPIED, self::VACANCY_VERIFY, self::UNCERTAIN];
    }

    /** @return list<string> */
    public static function closed(): array
    {
        return [self::COMPLETED, self::ENTRY_NOT_CONFIRMED, self::MANUALLY_CLOSED];
    }

    public static function isOpen(string $status): bool
    {
        return in_array($status, self::open(), true);
    }

    public static function isClosed(string $status): bool
    {
        return in_array($status, self::closed(), true);
    }

    /**
     * Transiciones permitidas dentro de una misma ocupación.
     */
    public static function canTransition(string $from, string $to): bool
    {
        if ($from === $to) {
            return true;
        }
        $allowed = [
            self::ENTRY_PENDING => [
                self::OCCUPIED, self::UNCERTAIN, self::ENTRY_NOT_CONFIRMED,
                self::MANUALLY_CLOSED,
            ],
            self::OCCUPIED => [
                self::VACANCY_VERIFY, self::UNCERTAIN, self::COMPLETED,
                self::MANUALLY_CLOSED,
            ],
            self::VACANCY_VERIFY => [
                self::OCCUPIED, self::UNCERTAIN, self::COMPLETED,
                self::MANUALLY_CLOSED,
            ],
            self::UNCERTAIN => [
                self::OCCUPIED, self::VACANCY_VERIFY, self::COMPLETED,
                self::ENTRY_NOT_CONFIRMED, self::MANUALLY_CLOSED,
            ],
        ];
        return in_array($to, $allowed[$from] ?? [], true);
    }

    /** Etiqueta legible para la API/UI. */
    public static function label(string $status): string
    {
        $map = [
            self::ENTRY_PENDING       => 'Pendiente de entrada',
            self::OCCUPIED            => 'Ocupada',
            self::VACANCY_VERIFY      => 'Verificando vacío',
            self::UNCERTAIN           => 'Incierta',
            self::COMPLETED           => 'Completada',
            self::ENTRY_NOT_CONFIRMED => 'Acceso sin ocupación confirmada',
            self::MANUALLY_CLOSED     => 'Cerrada manualmente',
        ];
        return $map[$status] ?? $status;
    }
}
