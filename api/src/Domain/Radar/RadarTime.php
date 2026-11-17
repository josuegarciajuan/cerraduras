<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarTime — F139.1.
 *
 * Conversión de sellos ISO a milisegundos sin perder la fracción. El radar
 * entrega el contador del DP con milisegundos; truncarlos a segundos hacía que
 * dos transiciones del mismo segundo se ordenaran por llegada (bug F58).
 *
 * Un sello sin zona se interpreta en UTC, que es el reloj del dominio. No se
 * concatenan zonas al texto: añadir « UTC» a un ISO con `Z` o `+00:00` es
 * frágil y ya produjo lecturas inconsistentes.
 */
final class RadarTime
{
    public static function toMs(?string $iso): int
    {
        $iso = trim((string) $iso);
        if ($iso === '') {
            return 0;
        }
        $micro = 0;
        if (preg_match('/\.(\d{1,6})/', $iso, $match) === 1) {
            $micro = (int) str_pad($match[1], 6, '0');
        }
        $hasZone = preg_match('/([Zz]|[+-]\d{2}:?\d{2})$/', $iso) === 1;
        try {
            $dt = $hasZone
                ? new \DateTimeImmutable($iso)
                : new \DateTimeImmutable($iso, new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return 0;
        }
        return $dt->getTimestamp() * 1000 + intdiv($micro, 1000);
    }

    public static function nowMs(): int
    {
        return (int) round(microtime(true) * 1000);
    }

    public static function toIso(int $ms): string
    {
        return gmdate('Y-m-d\TH:i:s', intdiv($ms, 1000))
            . sprintf('.%03d', $ms % 1000)
            . 'Z';
    }
}
