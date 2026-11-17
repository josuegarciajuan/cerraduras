<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarProfile — F139.
 *
 * Fotografía de la configuración efectiva del radar para una evidencia
 * concreta. La evidencia de una configuración no se mezcla con la de otra:
 * es el error que produjo las lecturas basura de F125.
 */
final class RadarProfile
{
    public const ZONE_INSIDE = 'inside';
    public const ZONE_BORDER = 'border';
    public const ZONE_OUTSIDE = 'outside';
    public const ZONE_UNKNOWN = 'unknown';

    public function __construct(
        public readonly float $maximumRange,
        public readonly float $minimumRange,
        public readonly float $tolerance,
        public readonly float $fadingSeconds,
        public readonly string $configKey
    ) {
    }

    /**
     * @param array<string,mixed> $settings
     * @param array<string,mixed>|null $traits rasgos del modelo (`RadarTraits::toArray()`)
     */
    public static function fromSettings(array $settings, ?string $configKey = null, ?array $traits = null): self
    {
        $max = is_numeric($settings['maximum_range'] ?? null) ? (float) $settings['maximum_range'] : 0.0;
        $min = is_numeric($settings['minimum_range'] ?? null) ? (float) $settings['minimum_range'] : 0.0;
        $fading = is_numeric($settings['fading_time'] ?? null) ? (float) $settings['fading_time'] : 0.0;
        // F142: la tolerancia por defecto es la del modelo; el entorno manda.
        $tolerance = (float) (RadarConfig::value('RADAR_ZONE_TOLERANCE_M')
            ?? ($traits['tolerance_m'] ?? 0.20));
        $tolerance = max(0.0, min(1.0, $tolerance));

        return new self(
            $max > 0 && $max <= 20 ? $max : 0.0,
            max(0.0, $min),
            $tolerance,
            max(0.0, $fading),
            $configKey !== null && $configKey !== '' ? $configKey : self::fingerprint($settings)
        );
    }

    /** @param array<string,mixed> $settings */
    public static function fingerprint(array $settings): string
    {
        $keys = ['maximum_range', 'minimum_range', 'radar_sensitivity', 'detection_delay', 'fading_time'];
        $parts = [];
        foreach ($keys as $key) {
            $value = $settings[$key] ?? null;
            $parts[] = $key . '=' . (is_numeric($value) ? rtrim(rtrim(sprintf('%.3f', (float) $value), '0'), '.') : '?');
        }
        return substr(sha1(implode('|', $parts)), 0, 32);
    }

    public function isUsable(): bool
    {
        return $this->maximumRange > 0.0;
    }

    public function zoneFor(?float $distance): string
    {
        if ($distance === null || $distance <= 0.0) {
            return self::ZONE_UNKNOWN;
        }
        if (!$this->isUsable()) {
            return self::ZONE_UNKNOWN;
        }
        if ($distance <= $this->maximumRange - $this->tolerance) {
            return self::ZONE_INSIDE;
        }
        if ($distance >= $this->maximumRange + $this->tolerance) {
            return self::ZONE_OUTSIDE;
        }
        return self::ZONE_BORDER;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'maximum_range' => $this->maximumRange,
            'minimum_range' => $this->minimumRange,
            'tolerance' => $this->tolerance,
            'fading_time' => $this->fadingSeconds,
            'config_key' => $this->configKey,
        ];
    }
}
