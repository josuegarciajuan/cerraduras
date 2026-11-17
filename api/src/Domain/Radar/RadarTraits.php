<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarTraits — F142.
 *
 * Lo único que el algoritmo de detección sabe de un radar concreto. No dice
 * "es un WZ": dice si su distancia es fiable, cada cuánto publica y si admite
 * el respaldo por DP1.
 *
 * Cualquier cambio conceptual de detección se hace en el dominio y afecta a
 * todos los modelos; aquí solo hay parámetros del hardware.
 */
final class RadarTraits
{
    public const RELIABILITY_RELIABLE = RadarModel::RELIABILITY_RELIABLE;
    public const RELIABILITY_SPARSE = RadarModel::RELIABILITY_SPARSE;
    public const RELIABILITY_NONE = RadarModel::RELIABILITY_NONE;

    public const QUIRK_MUTE_WHEN_PRESENT = 'mute_when_present';
    public const QUIRK_INVALID_RANGE_REPORTS = 'invalid_range_reports';
    public const QUIRK_GRID_UNVERIFIED = 'grid_unverified';
    public const QUIRK_NO_DISTANCE = 'no_distance';

    /**
     * @param array<string,mixed> $consistency F142.1: política DP1/DP9 del modelo
     * @param list<string> $quirks
     */
    public function __construct(
        public readonly string $modelId,
        public readonly string $reliability,
        public readonly float $toleranceM,
        public readonly float $distanceMaxAgeS,
        public readonly bool $dp1FallbackEnabled,
        public readonly float $dp1FallbackGraceS,
        public readonly float $dp1FallbackMaxRangeM,
        public readonly int $cadenceMs,
        public readonly float $frameStaleS,
        public readonly array $quirks = [],
        public readonly array $consistency = []
    ) {
    }

    public static function fromModel(RadarModel $model): self
    {
        $fallback = $model->dp1Fallback();
        return new self(
            $model->id,
            $model->reliability(),
            $model->distanceToleranceM(),
            $model->distanceMaxAgeS(),
            $fallback['enabled'],
            $fallback['grace_s'],
            $fallback['max_range_m'],
            $model->cadenceMs(),
            $model->frameStaleS(),
            $model->quirks(),
            $model->distanceConsistency()
        );
    }

    /** @return self the conservative traits used when no catalog matches */
    public static function generic(): self
    {
        return new self('generic-dp1', self::RELIABILITY_NONE, 0.2, 30.0, true, 2.0, 3.0, 3000, 60.0, [
            self::QUIRK_NO_DISTANCE,
        ], RadarDistanceConsistencyPolicy::normalizeConfig(['enabled' => false]));
    }

    /**
     * Normaliza un array serializado de rasgos (el que viaja en el snapshot o
     * en el resultado de la identificación) a la configuración de consistencia.
     *
     * @param array<string,mixed>|null $traits
     * @return array{enabled:bool,window_s:int,min_span_s:int,min_samples:int,outside_fraction:float,inside_grace_s:int,authority:string,median_samples:int,median_max_age_s:int}
     */
    public static function consistencyFromArray(?array $traits): array
    {
        $block = is_array($traits['distance_consistency'] ?? null)
            ? $traits['distance_consistency']
            : (is_array($traits['distance']['consistency'] ?? null) ? $traits['distance']['consistency'] : null);

        return RadarDistanceConsistencyPolicy::normalizeConfig($block);
    }

    /**
     * ¿Se puede usar la distancia de este radar para decidir zonas?
     */
    public function trustsDistance(): bool
    {
        return $this->reliability === self::RELIABILITY_RELIABLE;
    }

    /**
     * ¿La distancia llega de forma esporádica? Entonces la ausencia de DP9 no
     * puede interpretarse ni como presencia ni como ausencia.
     */
    public function distanceIsSparse(): bool
    {
        return $this->reliability === self::RELIABILITY_SPARSE;
    }

    public function hasQuirk(string $quirk): bool
    {
        return in_array($quirk, $this->quirks, true);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'model_id' => $this->modelId,
            'reliability' => $this->reliability,
            'tolerance_m' => $this->toleranceM,
            'distance_max_age_s' => $this->distanceMaxAgeS,
            'dp1_fallback' => [
                'enabled' => $this->dp1FallbackEnabled,
                'grace_s' => $this->dp1FallbackGraceS,
                'max_range_m' => $this->dp1FallbackMaxRangeM,
            ],
            'cadence_ms' => $this->cadenceMs,
            'frame_stale_s' => $this->frameStaleS,
            'quirks' => $this->quirks,
            // F142.1: bloque aditivo leído por el motor y Radar Studio.
            'distance_consistency' => $this->consistency !== []
                ? RadarDistanceConsistencyPolicy::normalizeConfig($this->consistency)
                : RadarDistanceConsistencyPolicy::normalizeConfig(null),
        ];
    }
}
