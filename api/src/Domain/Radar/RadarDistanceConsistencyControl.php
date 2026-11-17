<?php
declare(strict_types=1);

namespace App\Domain\Radar;

use App\Support\Config;

/**
 * RadarDistanceConsistencyControl — F142.1.
 *
 * Decide en qué modo se evalúa la contradicción DP1/DP9 y en qué salas puede
 * gobernar de verdad. Igual que `RadarAuthority`, es el único lugar donde se
 * interpretan las variables de entorno.
 *
 *   off      → ni se evalúa para ocupación.
 *   shadow   → se evalúa y se explica, pero no cambia la señal.
 *   enforce  → una contradicción sostenida convierte PRESENT en UNKNOWN.
 *
 * `enforce` exige una allowlist explícita de salas. Sin ella, degrada a
 * `shadow`: es imposible activar la política "para todo el hotel" por error.
 */
final class RadarDistanceConsistencyControl
{
    public const MODE_OFF = RadarDistanceConsistencyResult::MODE_OFF;
    public const MODE_SHADOW = RadarDistanceConsistencyResult::MODE_SHADOW;
    public const MODE_ENFORCE = RadarDistanceConsistencyResult::MODE_ENFORCE;

    public const ENV_MODE = 'RADAR_DISTANCE_CONSISTENCY_MODE';

    /**
     * Modo solicitado por configuración. Un valor ausente o inválido cae en
     * `shadow`: observar no altera negocio y deja evidencia para la decisión.
     */
    public static function requestedMode(): string
    {
        $raw = Config::get(self::ENV_MODE);
        if (!is_string($raw) || trim($raw) === '') {
            return self::MODE_SHADOW;
        }

        return RadarDistanceConsistencyPolicy::normalizeMode($raw);
    }

    /** @return list<int> salas donde `enforce` puede gobernar */
    public static function rooms(): array
    {
        return RadarAuthority::rooms();
    }

    /**
     * Modo que realmente se aplica a una sala.
     *
     * - `off` solicitado → off.
     * - `enforce` solicitado fuera de allowlist → shadow.
     * - `shadow` solicitado → shadow.
     */
    public static function effectiveMode(int $roomId): string
    {
        $requested = self::requestedMode();
        if ($requested === self::MODE_OFF) {
            return self::MODE_OFF;
        }
        if ($requested === self::MODE_ENFORCE) {
            $allowed = $roomId > 0
                && in_array($roomId, self::rooms(), true)
                && RadarAuthority::enforces($roomId);

            return $allowed ? self::MODE_ENFORCE : self::MODE_SHADOW;
        }

        return self::MODE_SHADOW;
    }

    public static function enforces(int $roomId): bool
    {
        return self::effectiveMode($roomId) === self::MODE_ENFORCE;
    }

    public static function shadows(int $roomId): bool
    {
        return self::effectiveMode($roomId) === self::MODE_SHADOW;
    }

    /** @return array<string,mixed> bloque aditivo para `health/deep` */
    public static function healthBlock(): array
    {
        return [
            'requested_mode' => self::requestedMode(),
            'rooms' => self::rooms(),
            'enforce_rooms' => array_values(array_filter(
                self::rooms(),
                static fn (int $roomId): bool => self::enforces($roomId)
            )),
        ];
    }
}
