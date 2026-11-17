<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarAssessment — F139.
 *
 * Resultado único y explicable de interpretar el radar. Es lo que consumen el
 * motor de ocupación, Radar Studio, la calibración y el panel, para que todos
 * digan lo mismo del mismo dato.
 */
final class RadarAssessment
{
    public const LEVEL_NONE = 'none';            // sin evidencia de presencia
    public const LEVEL_WEAK = 'weak';            // aviso aislado
    public const LEVEL_PROBABLE = 'probable';    // buena parte de la ventana
    public const LEVEL_CONFIRMED = 'confirmed';  // sostenida y con respaldo
    public const LEVEL_UNKNOWN = 'unknown';      // sin datos: no es ausencia

    /**
     * @param list<string> $reasons
     * @param array<string,mixed> $profile
     * @param array<string,mixed>|null $distanceConsistency F142.1
     */
    public function __construct(
        public readonly string $level,
        public readonly string $zone,
        public readonly float $presenceFraction,
        public readonly int $transitions,
        public readonly int $episodes,
        public readonly ?int $lastCredibleAtMs,
        public readonly ?int $lastFrameAtMs,
        public readonly string $health,
        public readonly ?float $distance,
        public readonly ?string $configKey,
        public readonly int $assessedAtMs,
        public readonly array $reasons = [],
        public readonly array $profile = [],
        public readonly int $revision = 0,
        public readonly ?array $distanceConsistency = null
    ) {
    }

    /** Devuelve la misma evaluación con la revisión del store. */
    public function withRevision(int $revision, int $assessedAtMs): self
    {
        return new self(
            $this->level,
            $this->zone,
            $this->presenceFraction,
            $this->transitions,
            $this->episodes,
            $this->lastCredibleAtMs,
            $this->lastFrameAtMs,
            $this->health,
            $this->distance,
            $this->configKey,
            $assessedAtMs,
            $this->reasons,
            $this->profile,
            $revision,
            $this->distanceConsistency
        );
    }

    public function isPresent(): bool
    {
        return $this->level === self::LEVEL_PROBABLE || $this->level === self::LEVEL_CONFIRMED;
    }

    public function isConfirmed(): bool
    {
        return $this->level === self::LEVEL_CONFIRMED;
    }

    public function isUnknown(): bool
    {
        return $this->level === self::LEVEL_UNKNOWN;
    }

    public function ageSeconds(int $nowMs): ?int
    {
        if ($this->lastFrameAtMs === null) {
            return null;
        }
        return max(0, (int) round(($nowMs - $this->lastFrameAtMs) / 1000));
    }

    /** @return array<string,mixed> */
    public function toArray(int $nowMs): array
    {
        return [
            'level' => $this->level,
            'zone' => $this->zone,
            'presence_fraction' => round($this->presenceFraction, 3),
            'transitions' => $this->transitions,
            'episodes' => $this->episodes,
            'last_credible_at' => $this->lastCredibleAtMs === null ? null : gmdate('Y-m-d\TH:i:s\Z', intdiv($this->lastCredibleAtMs, 1000)),
            'last_frame_age_seconds' => $this->ageSeconds($nowMs),
            'health' => $this->health,
            'distance_m' => $this->distance,
            'config_key' => $this->configKey,
            'revision' => $this->revision,
            'assessed_at' => gmdate('Y-m-d\TH:i:s\Z', intdiv($this->assessedAtMs, 1000)),
            'reasons' => $this->reasons,
            'profile' => $this->profile,
            // F142.1: bloque aditivo. Null cuando la política no se evaluó.
            'distance_consistency' => $this->distanceConsistency,
        ];
    }
}
