<?php
declare(strict_types=1);

namespace App\Domain\Radar;

use App\Support\Config;

/**
 * RadarAuthority — F139.1.
 *
 * Decide qué salas usan el radar autoritativo y en qué modo. Un solo lugar:
 * ni el motor ni los paneles repiten la lista de salas.
 *
 *   off      → comportamiento anterior (F138/F139 sin autoridad).
 *   shadow   → el store calcula y se audita, pero no gobierna la ocupación.
 *   enforce  → la señal del store gobierna esas salas.
 */
final class RadarAuthority
{
    public const MODE_OFF = 'off';
    public const MODE_SHADOW = 'shadow';
    public const MODE_ENFORCE = 'enforce';

    public static function mode(): string
    {
        if (!self::enabled()) {
            return self::MODE_OFF;
        }
        $mode = strtolower(trim((string) (Config::get('F139_RADAR_AUTHORITY_MODE') ?? self::MODE_OFF)));
        return in_array($mode, [self::MODE_OFF, self::MODE_SHADOW, self::MODE_ENFORCE], true)
            ? $mode
            : self::MODE_OFF;
    }

    public static function enabled(): bool
    {
        $raw = Config::get('F139_RADAR_AUTHORITY_ENABLED');
        if ($raw === null || $raw === '') {
            return false;
        }
        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /** @return list<int> */
    public static function rooms(): array
    {
        $raw = (string) (Config::get('F139_RADAR_AUTHORITY_ROOMS') ?? '');
        $rooms = [];
        foreach (explode(',', $raw) as $part) {
            $part = trim($part);
            if ($part !== '' && ctype_digit($part) && (int) $part > 0) {
                $rooms[] = (int) $part;
            }
        }
        sort($rooms);
        return array_values(array_unique($rooms));
    }

    public static function appliesTo(int $roomId): bool
    {
        return self::mode() !== self::MODE_OFF && in_array($roomId, self::rooms(), true);
    }

    public static function enforces(int $roomId): bool
    {
        return self::mode() === self::MODE_ENFORCE && in_array($roomId, self::rooms(), true);
    }

    public static function shadows(int $roomId): bool
    {
        return self::mode() === self::MODE_SHADOW && in_array($roomId, self::rooms(), true);
    }
}
