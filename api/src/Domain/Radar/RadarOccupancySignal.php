<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarOccupancySignal — F139.1.
 *
 * Traduce la evaluación única del radar a la señal que el motor de ocupación
 * puede usar. Es una función pura: la misma evaluación produce la misma señal
 * en el motor, el replay y los tests.
 *
 * Regla irrenunciable: DP9 nunca crea ausencia por sí sola. Si la salud no es
 * fiable, `unknown` protege; jamás vacía. Excepción F142.3: un modelo con
 * `authority: absent` puede convertir la contradicción en `ABSENT` (ausencia),
 * siempre con salud `ok`, DP1 presente, mediana de ecos fuera de zona y sin
 * lectura interior reciente.
 */
final class RadarOccupancySignal
{
    public static function fromAssessment(RadarAssessment $assessment): RadarOccupancySignalResult
    {
        $health = $assessment->health;
        $level = $assessment->level;
        $reasons = $assessment->reasons;
        $healthy = $health === StandardRadarHealth::OK;

        if (!$healthy) {
            return new RadarOccupancySignalResult(
                RadarOccupancySignalResult::SIGNAL_UNKNOWN,
                $health,
                $level,
                $assessment->zone,
                $assessment->configKey === null ? 0 : (int) ($assessment->revision ?? 0),
                false,
                array_values(array_unique(array_merge($reasons, ['radar_not_reliable'])))
            );
        }

        $signal = match ($level) {
            RadarAssessment::LEVEL_CONFIRMED,
            RadarAssessment::LEVEL_PROBABLE => RadarOccupancySignalResult::SIGNAL_PRESENT,
            RadarAssessment::LEVEL_NONE => RadarOccupancySignalResult::SIGNAL_ABSENT,
            default => RadarOccupancySignalResult::SIGNAL_UNKNOWN,
        };

        // F142.1/F142.3: una contradicción DP1/DP9 aplicada (enforce) sustituye
        // la señal DP1. Por defecto es UNKNOWN (ni ocupa ni vacía); un modelo
        // con autoridad `absent` la convierte en AUSENTE.
        $override = self::consistencyOverride($assessment->distanceConsistency);
        if ($override !== null) {
            return new RadarOccupancySignalResult(
                $override,
                $health,
                $level,
                $assessment->zone,
                (int) ($assessment->revision ?? 0),
                $override === RadarOccupancySignalResult::SIGNAL_PRESENT,
                array_values(array_unique(array_merge($reasons, ['distance_contradiction'])))
            );
        }

        return new RadarOccupancySignalResult(
            $signal,
            $health,
            $level,
            $assessment->zone,
            (int) ($assessment->revision ?? 0),
            $signal === RadarOccupancySignalResult::SIGNAL_PRESENT,
            $reasons
        );
    }

    /**
     * Construye una señal a partir del array serializado del assessment (el que
     * viaja en el evento y en el snapshot). Evita acoplar el motor a la clase.
     *
     * @param array<string,mixed> $assessment
     */
    public static function fromArray(array $assessment): RadarOccupancySignalResult
    {
        $health = strtolower((string) ($assessment['health'] ?? StandardRadarHealth::UNAVAILABLE));
        $level = strtolower((string) ($assessment['level'] ?? RadarAssessment::LEVEL_UNKNOWN));
        $reasons = is_array($assessment['reasons'] ?? null) ? $assessment['reasons'] : [];
        $healthy = $health === StandardRadarHealth::OK;

        if (!$healthy) {
            return new RadarOccupancySignalResult(
                RadarOccupancySignalResult::SIGNAL_UNKNOWN,
                $health,
                $level,
                (string) ($assessment['zone'] ?? RadarProfile::ZONE_UNKNOWN),
                (int) ($assessment['revision'] ?? 0),
                false,
                array_values(array_unique(array_merge($reasons, ['radar_not_reliable'])))
            );
        }

        $signal = match ($level) {
            RadarAssessment::LEVEL_CONFIRMED,
            RadarAssessment::LEVEL_PROBABLE => RadarOccupancySignalResult::SIGNAL_PRESENT,
            RadarAssessment::LEVEL_NONE => RadarOccupancySignalResult::SIGNAL_ABSENT,
            default => RadarOccupancySignalResult::SIGNAL_UNKNOWN,
        };

        $override = self::consistencyOverride(
            is_array($assessment['distance_consistency'] ?? null) ? $assessment['distance_consistency'] : null
        );
        if ($override !== null) {
            return new RadarOccupancySignalResult(
                $override,
                $health,
                $level,
                (string) ($assessment['zone'] ?? RadarProfile::ZONE_UNKNOWN),
                (int) ($assessment['revision'] ?? 0),
                $override === RadarOccupancySignalResult::SIGNAL_PRESENT,
                array_values(array_unique(array_merge($reasons, ['distance_contradiction'])))
            );
        }

        return new RadarOccupancySignalResult(
            $signal,
            $health,
            $level,
            (string) ($assessment['zone'] ?? RadarProfile::ZONE_UNKNOWN),
            (int) ($assessment['revision'] ?? 0),
            $signal === RadarOccupancySignalResult::SIGNAL_PRESENT,
            $reasons
        );
    }

    /**
     * F142.1/F142.3: la política solo gobierna cuando está en `enforce` y su
     * señal efectiva sustituye a la DP1. En `shadow` se publica el diagnóstico
     * pero la señal operativa no cambia.
     *
     * @param array<string,mixed>|null $consistency
     * @return string|null señal a usar, o null si DP1 manda
     */
    private static function consistencyOverride(?array $consistency): ?string
    {
        if ($consistency === null) {
            return null;
        }
        if (($consistency['status'] ?? '') !== RadarDistanceConsistencyResult::STATUS_CONTRADICTED
            || ($consistency['effective_mode'] ?? '') !== RadarDistanceConsistencyResult::MODE_ENFORCE
        ) {
            return null;
        }

        $signal = (string) ($consistency['effective_signal'] ?? '');

        return match ($signal) {
            RadarDistanceConsistencyResult::SIGNAL_ABSENT => RadarOccupancySignalResult::SIGNAL_ABSENT,
            RadarDistanceConsistencyResult::SIGNAL_UNKNOWN => RadarOccupancySignalResult::SIGNAL_UNKNOWN,
            default => null,
        };
    }
}
