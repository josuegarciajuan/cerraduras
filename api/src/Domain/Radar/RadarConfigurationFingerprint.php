<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarConfigurationFingerprint — F142.1.
 *
 * AUTORIDAD ÚNICA de la huella de configuración del radar. Antes convivían dos
 * cálculos incompatibles: un SHA-1 de 32 caracteres en `RadarProfile` y un
 * SHA-256 de 64 en `RadarDistanceReport`. El buffer comparaba ambos como si
 * fueran el mismo identificador, así que las DP9 nuevas se descartaban por
 * "otra configuración" y Radar Studio ocultaba ecos reales.
 *
 * Reglas:
 *  - Cinco campos canónicos, en orden fijo, redondeados a 3 decimales.
 *  - Un campo ausente o no numérico se representa como `null`.
 *  - Si no hay ningún campo conocido, la huella es `null` (configuración
 *    desconocida: nunca se compara con evidencia existente).
 *  - SHA-256 hexadecimal de 64 caracteres.
 *
 * Clase pura: sin I/O y sin estado.
 */
final class RadarConfigurationFingerprint
{
    public const SCHEME = 'sha256-v1';
    public const SCHEME_LEGACY = 'legacy_sha1';
    public const SCHEME_NONE = 'none';
    public const SCHEME_UNKNOWN = 'unknown';

    /** Campos que cambian el significado de una medición de distancia. */
    public const KEYS = [
        'maximum_range',
        'minimum_range',
        'radar_sensitivity',
        'fading_time',
        'detection_delay',
    ];

    /**
     * @param array<string,mixed> $settings
     */
    public static function fromSettings(array $settings): ?string
    {
        $out = [];
        $known = 0;
        foreach (self::KEYS as $key) {
            if (!array_key_exists($key, $settings) || !is_numeric($settings[$key])) {
                $out[$key] = null;
                continue;
            }
            $out[$key] = round((float) $settings[$key], 3);
            $known++;
        }
        if ($known === 0) {
            return null;
        }

        return hash('sha256', json_encode($out, JSON_THROW_ON_ERROR));
    }

    public static function isCanonical(?string $key): bool
    {
        return is_string($key) && preg_match('/^[0-9a-f]{64}$/', $key) === 1;
    }

    public static function isLegacy(?string $key): bool
    {
        return is_string($key) && preg_match('/^[0-9a-f]{32}$/', $key) === 1;
    }

    public static function scheme(?string $key): string
    {
        if ($key === null || $key === '') {
            return self::SCHEME_NONE;
        }
        if (self::isCanonical($key)) {
            return self::SCHEME;
        }
        if (self::isLegacy($key)) {
            return self::SCHEME_LEGACY;
        }

        return self::SCHEME_UNKNOWN;
    }

    /**
     * Una clave solo puede gobernar decisiones si es canónica. Una huella
     * legada (SHA-1) o desconocida es evidencia de una migración pendiente.
     */
    public static function isUsable(?string $key): bool
    {
        return self::isCanonical($key);
    }
}
