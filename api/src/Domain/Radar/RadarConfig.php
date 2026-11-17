<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarConfig — F139.
 *
 * Parámetros del algoritmo del radar. Un solo sitio; los consumidores no
 * duplican umbrales. Todos configurables por entorno con valores conservadores.
 */
final class RadarConfig
{
    /** Ventana del buffer corto (segundos). 3–5 s según las medidas. */
    public const WINDOW = 'RADAR_WINDOW_SECONDS';
    /** Fracción de tiempo en PRESENT para considerar presencia sostenida. */
    public const STRONG_FRACTION = 'RADAR_STRONG_FRACTION';
    /** Fracción mínima para «presencia probable». */
    public const PROBABLE_FRACTION = 'RADAR_PROBABLE_FRACTION';
    /** Edad máxima de una distancia para usarla como evidencia de zona. */
    public const DISTANCE_MAX_AGE = 'RADAR_DISTANCE_MAX_AGE_SECONDS';
    /** Sin tramas durante estos segundos, la salud pasa a stale. */
    public const STALE_SECONDS = 'RADAR_FRAME_STALE_SECONDS';
    /** Tolerancia de alcance para clasificar dentro/borde/fuera. */
    public const TOLERANCE = 'RADAR_ZONE_TOLERANCE_M';
    /** Mínimo de transiciones para considerar un episodio «repetido». */
    public const REPEAT_EPISODES = 'RADAR_REPEAT_EPISODES';

    /** @var array<string,string>|null */
    private static ?array $cache = null;

    public static function int(string $key, int $default, int $min, int $max): int
    {
        $raw = self::value($key);
        if ($raw === null || $raw === '' || !is_numeric($raw)) {
            return $default;
        }
        return max($min, min($max, (int) $raw));
    }

    public static function float(string $key, float $default, float $min, float $max): float
    {
        $raw = self::value($key);
        if ($raw === null || $raw === '' || !is_numeric($raw)) {
            return $default;
        }
        return max($min, min($max, (float) $raw));
    }

    public static function value(string $key): ?string
    {
        if (self::$cache === null) {
            self::$cache = [];
        }
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }
        $value = \App\Support\Config::get($key);
        return self::$cache[$key] = $value === null ? null : (string) $value;
    }

    /** Solo para pruebas. */
    public static function reset(): void
    {
        self::$cache = null;
    }

    public static function windowSeconds(): int
    {
        return self::int(self::WINDOW, 5, 2, 60);
    }

    public static function strongFraction(): float
    {
        return self::float(self::STRONG_FRACTION, 0.90, 0.5, 1.0);
    }

    public static function probableFraction(): float
    {
        return self::float(self::PROBABLE_FRACTION, 0.35, 0.05, 0.99);
    }

    public static function distanceMaxAgeSeconds(?RadarTraits $traits = null): int
    {
        $default = $traits !== null ? (int) round($traits->distanceMaxAgeS) : 30;
        return self::int(self::DISTANCE_MAX_AGE, $default, 5, 300);
    }

    /**
     * F142: la frescura es un parámetro del radar concreto. Prioridad:
     * entorno (`RADAR_FRAME_STALE_SECONDS`) > rasgos del modelo > defecto.
     */
    public static function staleSeconds(?RadarTraits $traits = null): int
    {
        $default = $traits !== null ? (int) round($traits->frameStaleS) : 30;
        return self::int(self::STALE_SECONDS, $default, 5, 300);
    }

    /** F142: tolerancia de zona del modelo (entorno manda). */
    public static function toleranceM(?RadarTraits $traits = null): float
    {
        $default = $traits !== null ? $traits->toleranceM : 0.2;
        return self::float(self::TOLERANCE, $default, 0.0, 1.0);
    }

    public static function repeatEpisodes(): int
    {
        return self::int(self::REPEAT_EPISODES, 2, 1, 10);
    }
}
