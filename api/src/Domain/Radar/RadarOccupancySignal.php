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
 * Regla irrenunciable: DP9 nunca crea ausencia. Si la salud no es fiable,
 * `unknown` protege; jamás vacía.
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
}
