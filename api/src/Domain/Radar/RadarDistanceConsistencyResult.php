<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarDistanceConsistencyResult — F142.1.
 *
 * Resultado explicable de contrastar DP1 con la evidencia DP9. No decide por
 * sí solo: expone qué se observó y qué señal habría producido (o produce) la
 * política. El motor y la UI consumen este mismo objeto serializado.
 */
final class RadarDistanceConsistencyResult
{
    public const STATUS_DISABLED = 'disabled';
    public const STATUS_CONSISTENT = 'consistent';
    public const STATUS_CONTRADICTED = 'contradicted';
    public const STATUS_INSUFFICIENT = 'insufficient';
    public const STATUS_UNAVAILABLE = 'unavailable';

    public const MODE_OFF = 'off';
    public const MODE_SHADOW = 'shadow';
    public const MODE_ENFORCE = 'enforce';

    public const SIGNAL_UNKNOWN = 'UNKNOWN';
    public const SIGNAL_PRESENT = 'PRESENT';

    /**
     * @param list<string> $reasons
     */
    public function __construct(
        public readonly string $status,
        public readonly array $reasons,
        public readonly int $sampleCount,
        public readonly int $insideCount,
        public readonly int $borderCount,
        public readonly int $outsideCount,
        public readonly float $outsideFraction,
        public readonly float $spanSeconds,
        public readonly float $maximumRange,
        public readonly float $tolerance,
        public readonly ?string $configKey,
        public readonly string $configScheme,
        public readonly string $requestedMode,
        public readonly string $effectiveMode,
        public readonly ?string $wouldSignal,
        public readonly ?string $effectiveSignal,
        public readonly int $windowSeconds,
        public readonly ?int $firstSampleMs = null,
        public readonly ?int $lastSampleMs = null,
        public readonly ?int $lastInsideMs = null
    ) {
    }

    public function isContradicted(): bool
    {
        return $this->status === self::STATUS_CONTRADICTED;
    }

    /** La política gobierna de verdad (no es solo observación). */
    public function appliesToOccupancy(): bool
    {
        return $this->status === self::STATUS_CONTRADICTED
            && $this->effectiveMode === self::MODE_ENFORCE;
    }

    /** ¿Debe el motor usar `UNKNOWN` en lugar de la señal DP1? */
    public function overridesSignal(): bool
    {
        return $this->appliesToOccupancy() && $this->effectiveSignal === self::SIGNAL_UNKNOWN;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'reasons' => $this->reasons,
            'sample_count' => $this->sampleCount,
            'inside_count' => $this->insideCount,
            'border_count' => $this->borderCount,
            'outside_count' => $this->outsideCount,
            'outside_fraction' => round($this->outsideFraction, 3),
            'span_s' => round($this->spanSeconds, 2),
            'window_s' => $this->windowSeconds,
            'maximum_range_m' => round($this->maximumRange, 2),
            'tolerance_m' => round($this->tolerance, 2),
            'config_key' => $this->configKey,
            'config_scheme' => $this->configScheme,
            'requested_mode' => $this->requestedMode,
            'effective_mode' => $this->effectiveMode,
            'would_signal' => $this->wouldSignal,
            'effective_signal' => $this->effectiveSignal,
            'first_sample_ms' => $this->firstSampleMs,
            'last_sample_ms' => $this->lastSampleMs,
            'last_inside_ms' => $this->lastInsideMs,
        ];
    }
}
