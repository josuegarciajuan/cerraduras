<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarDistanceConsistencyPolicy — F142.1.
 *
 * Contrasta la presencia DP1 con la evidencia DP9 de la MISMA configuración.
 * Sirve para detectar radares que se declaran presentes con lecturas
 * mayoritariamente fuera del alcance configurado (observado en un modelo
 * Wenzhi con alcance 1,5 m y ecos de 2,3–4,9 m).
 *
 * Regla irrenunciable: una contradicción NO crea ausencia por defecto. En
 * `enforce` degrada la señal a `UNKNOWN`, que protege las dos direcciones:
 *   - no crea ocupación en una sala vacía;
 *   - no confirma salida ni apaga la luz en una sala ocupada.
 *
 * F142.3: un modelo puede declarar `authority: absent` cuando su DP9 es fiable
 * y llega con frecuencia. En ese caso, y solo si la MEDIANA de los últimos
 * ecos también está fuera de alcance, la presencia se convierte en ausencia.
 * La mediana evita decidir con un único eco ruidoso.
 *
 * Clase pura: sin I/O, sin configuración global y sin nombres de modelo.
 */
final class RadarDistanceConsistencyPolicy
{
    /** @var array<string,mixed> */
    public const DEFAULT_CONFIG = [
        'enabled' => false,
        'window_s' => 15,
        'min_span_s' => 8,
        'min_samples' => 5,
        'outside_fraction' => 0.80,
        'inside_grace_s' => 3,
        'authority' => RadarDistanceConsistencyResult::AUTHORITY_UNKNOWN,
        'median_samples' => 5,
        'median_max_age_s' => 8,
    ];

    /**
     * Normaliza un bloque de configuración arbitrario. Un valor inválido
     * desactiva la política entera: nunca se aplican umbrales a medias.
     *
     * @param array<string,mixed>|null $raw
     * @return array{enabled:bool,window_s:int,min_span_s:int,min_samples:int,outside_fraction:float,inside_grace_s:int,authority:string,median_samples:int,median_max_age_s:int}
     */
    public static function normalizeConfig(?array $raw): array
    {
        $cfg = self::DEFAULT_CONFIG;
        if ($raw === null || $raw === []) {
            return $cfg;
        }

        $enabled = ($raw['enabled'] ?? false) === true;

        $int = static function ($value, int $min, int $max, int $fallback): int {
            if (!is_numeric($value)) {
                return $fallback;
            }
            $v = (int) round((float) $value);

            return $v < $min || $v > $max ? $fallback : $v;
        };
        $float = static function ($value, float $min, float $max, float $fallback): float {
            if (!is_numeric($value)) {
                return $fallback;
            }
            $v = (float) $value;

            return $v < $min || $v > $max ? $fallback : $v;
        };

        $window = $int($raw['window_s'] ?? null, 5, 120, (int) $cfg['window_s']);
        $minSpan = $int($raw['min_span_s'] ?? null, 1, $window, (int) $cfg['min_span_s']);
        $minSamples = $int($raw['min_samples'] ?? null, 2, 100, (int) $cfg['min_samples']);
        $outside = $float($raw['outside_fraction'] ?? null, 0.5, 1.0, (float) $cfg['outside_fraction']);
        $grace = $int($raw['inside_grace_s'] ?? null, 0, 30, (int) $cfg['inside_grace_s']);
        $authority = self::normalizeAuthority($raw['authority'] ?? null);
        $medianSamples = $int($raw['median_samples'] ?? null, 3, 9, (int) $cfg['median_samples']);
        $medianMaxAge = $int($raw['median_max_age_s'] ?? null, 2, 30, (int) $cfg['median_max_age_s']);

        return [
            'enabled' => $enabled,
            'window_s' => $window,
            'min_span_s' => $minSpan,
            'min_samples' => $minSamples,
            'outside_fraction' => $outside,
            'inside_grace_s' => $grace,
            'authority' => $authority,
            'median_samples' => $medianSamples,
            'median_max_age_s' => $medianMaxAge,
        ];
    }

    /**
     * F142.3: solo `unknown` (defecto) o `absent`. Cualquier otro valor cae en
     * el defecto seguro: una errata no puede vaciar habitaciones.
     */
    public static function normalizeAuthority($value): string
    {
        $authority = is_string($value) ? strtolower(trim($value)) : '';

        return $authority === RadarDistanceConsistencyResult::AUTHORITY_ABSENT
            ? RadarDistanceConsistencyResult::AUTHORITY_ABSENT
            : RadarDistanceConsistencyResult::AUTHORITY_UNKNOWN;
    }

    /**
     * @param array<string,mixed>|null $rawConfig
     */
    public static function evaluate(
        RadarEvidenceBuffer $buffer,
        RadarProfile $profile,
        string $health,
        string $level,
        bool $currentlyPresent,
        ?array $rawConfig,
        string $requestedMode,
        string $effectiveMode,
        int $nowMs
    ): RadarDistanceConsistencyResult {
        $cfg = self::normalizeConfig($rawConfig);
        $requestedMode = self::normalizeMode($requestedMode);
        $effectiveMode = self::normalizeMode($effectiveMode);
        $configKey = RadarConfigurationFingerprint::isCanonical($profile->configKey)
            ? $profile->configKey : null;
        $scheme = RadarConfigurationFingerprint::scheme($configKey);

        $base = [
            'sampleCount' => 0,
            'insideCount' => 0,
            'borderCount' => 0,
            'outsideCount' => 0,
            'outsideFraction' => 0.0,
            'spanSeconds' => 0.0,
            'windowSeconds' => $cfg['window_s'],
        ];

        $make = static function (
            string $status,
            array $reasons,
            array $metrics,
            ?string $wouldSignal,
            ?string $effectiveSignal,
            ?int $firstMs = null,
            ?int $lastMs = null,
            ?int $lastInsideMs = null,
            ?float $medianDistance = null,
            bool $medianOutside = false
        ) use ($profile, $configKey, $scheme, $requestedMode, $effectiveMode, $cfg): RadarDistanceConsistencyResult {
            return new RadarDistanceConsistencyResult(
                $status,
                $reasons,
                (int) $metrics['sampleCount'],
                (int) $metrics['insideCount'],
                (int) $metrics['borderCount'],
                (int) $metrics['outsideCount'],
                (float) $metrics['outsideFraction'],
                (float) $metrics['spanSeconds'],
                $profile->maximumRange,
                $profile->tolerance,
                $configKey,
                $scheme,
                $requestedMode,
                $effectiveMode,
                $wouldSignal,
                $effectiveSignal,
                (int) $metrics['windowSeconds'],
                $firstMs,
                $lastMs,
                $lastInsideMs,
                $cfg['authority'],
                $medianDistance,
                $medianOutside
            );
        };

        if (!$cfg['enabled']) {
            return $make(RadarDistanceConsistencyResult::STATUS_DISABLED, ['policy_disabled'], $base, null, null);
        }
        if ($effectiveMode === RadarDistanceConsistencyResult::MODE_OFF) {
            return $make(RadarDistanceConsistencyResult::STATUS_DISABLED, ['mode_off'], $base, null, null);
        }
        if ($health !== StandardRadarHealth::OK) {
            return $make(RadarDistanceConsistencyResult::STATUS_UNAVAILABLE, ['radar_not_reliable'], $base, null, null);
        }
        if (!$currentlyPresent
            || !in_array($level, [RadarAssessment::LEVEL_CONFIRMED, RadarAssessment::LEVEL_PROBABLE], true)
        ) {
            return $make(RadarDistanceConsistencyResult::STATUS_CONSISTENT, ['dp1_not_present'], $base, null, null);
        }
        if ($configKey === null) {
            return $make(
                RadarDistanceConsistencyResult::STATUS_UNAVAILABLE,
                ['config_key_unusable', 'scheme_' . $scheme],
                $base,
                null,
                null
            );
        }

        $samples = $buffer->distanceSamplesInWindow($nowMs, $cfg['window_s'] * 1000, $configKey);

        $metrics = $base;
        $inside = 0;
        $border = 0;
        $outside = 0;
        $lastInsideMs = null;
        $firstMs = null;
        $lastMs = null;
        foreach ($samples as $sample) {
            $at = (int) $sample['at_ms'];
            $firstMs = $firstMs === null ? $at : min($firstMs, $at);
            $lastMs = $lastMs === null ? $at : max($lastMs, $at);
            $zone = (string) ($sample['zone'] ?? RadarProfile::ZONE_UNKNOWN);
            if ($zone === RadarProfile::ZONE_INSIDE) {
                $inside++;
                $lastInsideMs = $lastInsideMs === null ? $at : max($lastInsideMs, $at);
            } elseif ($zone === RadarProfile::ZONE_BORDER) {
                $border++;
            } elseif ($zone === RadarProfile::ZONE_OUTSIDE) {
                $outside++;
            }
        }
        $count = $inside + $border + $outside;
        $span = ($firstMs !== null && $lastMs !== null) ? max(0.0, ($lastMs - $firstMs) / 1000) : 0.0;
        $metrics = [
            'sampleCount' => $count,
            'insideCount' => $inside,
            'borderCount' => $border,
            'outsideCount' => $outside,
            'outsideFraction' => $count > 0 ? $outside / $count : 0.0,
            'spanSeconds' => $span,
            'windowSeconds' => $cfg['window_s'],
        ];

        // F142.3: mediana de los últimos ecos. Un pico aislado no cambia la
        // decisión; solo una mayoría de lecturas fuera la sostiene.
        $authoritative = $cfg['authority'] === RadarDistanceConsistencyResult::AUTHORITY_ABSENT;
        [$medianDistance, $medianOutside] = self::medianOutside(
            $samples,
            (int) $cfg['median_samples'],
            $profile,
            $authoritative
        );

        // F142.4: veredicto de zona por mediana para modelos con distancia
        // autoritativa. Se compara con el alcance calibrado ESTRICTO (sin
        // tolerancia), igual que la barrera por trama F130, y basta con que
        // los últimos ecos frescos lo digan: no se exige un 80 % sostenido
        // durante 8 s ni se ignoran los ecos «de borde». Así la pantalla, el
        // motor y el resolutor de plazos usan exactamente el mismo veredicto.
        if ($authoritative) {
            $verdict = self::authoritativeVerdict($samples, $cfg, $profile, $nowMs);
            if ($verdict !== null) {
                $vMedian = $verdict['median'];
                $vMedianOutside = $verdict['median_outside'];
                $vReasons = $verdict['reasons'];
                if (!$verdict['enforce_absent']) {
                    return $make(
                        RadarDistanceConsistencyResult::STATUS_CONSISTENT,
                        $vReasons,
                        $metrics,
                        null,
                        null,
                        $firstMs,
                        $lastMs,
                        $lastInsideMs,
                        $vMedian,
                        $vMedianOutside
                    );
                }
                $enforce = $effectiveMode === RadarDistanceConsistencyResult::MODE_ENFORCE;
                return $make(
                    RadarDistanceConsistencyResult::STATUS_CONTRADICTED,
                    array_merge($vReasons, ['dp1_present', 'authority_absent', $enforce ? 'enforced' : 'shadow_only']),
                    $metrics,
                    RadarDistanceConsistencyResult::SIGNAL_ABSENT,
                    $enforce ? RadarDistanceConsistencyResult::SIGNAL_ABSENT : RadarDistanceConsistencyResult::SIGNAL_PRESENT,
                    $firstMs,
                    $lastMs,
                    $lastInsideMs,
                    $vMedian,
                    $vMedianOutside
                );
            }
            // Sin una mediana fresca no se reutiliza la ventana larga de la
            // regla legacy: podría convertir en ausencia ecos ya caducados.
            return $make(
                RadarDistanceConsistencyResult::STATUS_INSUFFICIENT,
                ['insufficient_fresh_median'],
                $metrics,
                null,
                null,
                $firstMs,
                $lastMs,
                $lastInsideMs,
                $medianDistance,
                $medianOutside
            );
        }

        if ($count < $cfg['min_samples'] || $span < (float) $cfg['min_span_s']) {
            $reasons = ['insufficient_samples'];
            if ($count < $cfg['min_samples']) {
                $reasons[] = 'few_samples';
            }
            if ($span < (float) $cfg['min_span_s']) {
                $reasons[] = 'short_span';
            }

            return $make(
                RadarDistanceConsistencyResult::STATUS_INSUFFICIENT,
                $reasons,
                $metrics,
                null,
                null,
                $firstMs,
                $lastMs,
                $lastInsideMs,
                $medianDistance,
                $medianOutside
            );
        }

        // Una lectura interior reciente desmiente la contradicción.
        if ($lastInsideMs !== null
            && ($nowMs - $lastInsideMs) <= $cfg['inside_grace_s'] * 1000
        ) {
            return $make(
                RadarDistanceConsistencyResult::STATUS_CONSISTENT,
                ['recent_inside_evidence'],
                $metrics,
                null,
                null,
                $firstMs,
                $lastMs,
                $lastInsideMs,
                $medianDistance,
                $medianOutside
            );
        }

        // Comparación con epsilon: 8/10 muestras deben alcanzar 0.80 sin que el
        // redondeo binario lo convierta en 0.79999999.
        if ($metrics['outsideFraction'] + 1e-9 < $cfg['outside_fraction']) {
            return $make(
                RadarDistanceConsistencyResult::STATUS_CONSISTENT,
                ['outside_fraction_below_threshold'],
                $metrics,
                null,
                null,
                $firstMs,
                $lastMs,
                $lastInsideMs,
                $medianDistance,
                $medianOutside
            );
        }

        $reasons = ['sustained_outside', 'dp1_present'];
        if ($effectiveMode === RadarDistanceConsistencyResult::MODE_ENFORCE) {
            // F142.3: con autoridad `absent` la señal operativa es AUSENTE, pero
            // solo si la mediana de los ecos también está fuera de alcance.
            $authoritative = $cfg['authority'] === RadarDistanceConsistencyResult::AUTHORITY_ABSENT;
            if ($authoritative && !$medianOutside) {
                $reasons[] = 'median_guard';

                return $make(
                    RadarDistanceConsistencyResult::STATUS_CONTRADICTED,
                    array_merge($reasons, ['enforced']),
                    $metrics,
                    RadarDistanceConsistencyResult::SIGNAL_UNKNOWN,
                    RadarDistanceConsistencyResult::SIGNAL_UNKNOWN,
                    $firstMs,
                    $lastMs,
                    $lastInsideMs,
                    $medianDistance,
                    $medianOutside
                );
            }
            if ($authoritative) {
                $reasons[] = 'median_outside';
                $reasons[] = 'authority_absent';
            }

            return $make(
                RadarDistanceConsistencyResult::STATUS_CONTRADICTED,
                array_merge($reasons, ['enforced']),
                $metrics,
                RadarDistanceConsistencyResult::SIGNAL_UNKNOWN,
                $authoritative
                    ? RadarDistanceConsistencyResult::SIGNAL_ABSENT
                    : RadarDistanceConsistencyResult::SIGNAL_UNKNOWN,
                $firstMs,
                $lastMs,
                $lastInsideMs,
                $medianDistance,
                $medianOutside
            );
        }

        // Shadow: se observa y se explica, pero no gobierna.
        return $make(
            RadarDistanceConsistencyResult::STATUS_CONTRADICTED,
            array_merge($reasons, ['shadow_only']),
            $metrics,
            RadarDistanceConsistencyResult::SIGNAL_UNKNOWN,
            RadarDistanceConsistencyResult::SIGNAL_PRESENT,
            $firstMs,
            $lastMs,
            $lastInsideMs,
            $medianDistance,
            $medianOutside
        );
    }

    /**
     * F142.3: mediana de los últimos `$take` ecos (de los ya filtrados por
     * configuración). Devuelve [distancia, fueraDeAlcance]. Fuera de alcance
     * significa estrictamente por encima de `maximum_range + tolerance`; el
     * borde no cuenta como exterior.
     *
     * @param list<array{at_ms:int,distance_m:float,zone:string}> $samples
     * @return array{0:?float,1:bool}
     */
    private static function medianOutside(array $samples, int $take, RadarProfile $profile, bool $strict = false): array
    {
        if ($samples === [] || $take <= 0) {
            return [null, false];
        }
        $distances = array_map(
            static fn (array $s): float => (float) $s['distance_m'],
            array_slice($samples, -$take)
        );
        sort($distances, SORT_NUMERIC);
        $count = count($distances);
        $middle = intdiv($count, 2);
        $median = $count % 2 === 0
            ? ($distances[$middle - 1] + $distances[$middle]) / 2
            : $distances[$middle];

        // F142.4: con autoridad se usa el alcance calibrado estricto (en cm,
        // como la barrera F130). Sin autoridad se conserva el margen de borde.
        if ($strict) {
            return [round($median, 3), (int) round($median * 100) > (int) round($profile->maximumRange * 100)];
        }
        $limit = $profile->maximumRange + $profile->tolerance;

        return [round($median, 3), $median > $limit];
    }

    /**
     * F142.4: veredicto de zona por mediana de los últimos ecos FRESCOS.
     * Devuelve null si no hay ecos suficientes (>= 3) o el más reciente no es
     * fresco: entonces no se decide nada por distancia.
     *
     * @param list<array{at_ms:int,distance_m:float,zone:string}> $samples
     * @param array<string,mixed> $cfg
     * @return array{
     *   median:float,
     *   median_outside:bool,
     *   enforce_absent:bool,
     *   reasons:list<string>
     * }|null
     */
    private static function authoritativeVerdict(array $samples, array $cfg, RadarProfile $profile, int $nowMs): ?array
    {
        if ($samples === [] || $profile->maximumRange <= 0.0) {
            return null;
        }
        $maxAgeMs = (int) $cfg['median_max_age_s'] * 1000;
        $fresh = array_values(array_filter(
            $samples,
            static fn (array $s): bool => ($nowMs - (int) $s['at_ms']) <= $maxAgeMs
        ));
        $take = array_slice($fresh, -((int) $cfg['median_samples']));
        if (count($take) < 3) {
            return null;
        }
        [$median, $outside] = self::medianOutside($take, count($take), $profile, true);
        if ($median === null) {
            return null;
        }

        // Una lectura interior estricta y muy reciente desmiente temporalmente
        // la ausencia aunque la mediana todavía arrastre ecos exteriores.
        $insideGraceMs = (int) $cfg['inside_grace_s'] * 1000;
        $strictMaximumCm = (int) round($profile->maximumRange * 100);
        $recentInside = false;
        foreach ($take as $sample) {
            $distanceCm = (int) round((float) $sample['distance_m'] * 100);
            if ($distanceCm <= $strictMaximumCm
                && ($nowMs - (int) $sample['at_ms']) <= $insideGraceMs
            ) {
                $recentInside = true;
                break;
            }
        }

        return [
            'median' => $median,
            'median_outside' => $outside,
            'enforce_absent' => $outside && !$recentInside,
            'reasons' => $recentInside
                ? ['recent_inside_evidence']
                : ($outside ? ['median_outside', 'sustained_outside'] : ['median_inside']),
        ];
    }

    public static function normalizeMode(string $mode): string
    {
        $mode = strtolower(trim($mode));

        return in_array($mode, [
            RadarDistanceConsistencyResult::MODE_OFF,
            RadarDistanceConsistencyResult::MODE_SHADOW,
            RadarDistanceConsistencyResult::MODE_ENFORCE,
        ], true) ? $mode : RadarDistanceConsistencyResult::MODE_SHADOW;
    }
}
