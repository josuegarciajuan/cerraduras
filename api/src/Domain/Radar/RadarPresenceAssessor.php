<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarPresenceAssessor — F139.
 *
 * El algoritmo: una sola función pura que decide qué está viendo el radar.
 *
 * Reglas (justificadas con datos en docs/radar-algoritmo-f139.md):
 *
 *  1. Sin tramas dentro de la ventana de salud → UNKNOWN. El silencio no es
 *     ausencia: el radar publica cada ~1,6 s en reposo.
 *  2. La presencia se mide por FRACCIÓN DE TIEMPO en la ventana corta, no por
 *     número de muestras (la cadencia cambia 10× entre reposo y objetivo).
 *  3. La zona sale de la DISTANCIA NUEVA más reciente dentro de su edad máxima.
 *     Una distancia cacheada, cero o de otra configuración no cuenta.
 *  4. Nivel:
 *       - CONFIRMED: fracción ≥ fuerte y (zona dentro o episodio claramente
 *         más largo que el fading o varios episodios en la ventana).
 *       - PROBABLE: fracción ≥ umbral probable, o zona dentro con actividad.
 *       - WEAK: hubo algún POSITIVO pero poco tiempo.
 *       - NONE: sin presencia en la ventana.
 *  5. Con ciclo de puerta abierto (contexto) se baja el umbral: perder una
 *     entrada cuesta más que asumir un falso positivo puntual.
 *  6. Una DP9 fuera de alcance NO crea ausencia por sí sola: solo resta
 *     respaldo a la zona, nunca presencia ya medida por DP1. Excepción F142.3:
 *     un modelo con `authority: absent` (distancia fiable y frecuente) hace que
 *     una contradicción sostenida —con la mediana de ecos fuera de alcance—
 *     convierta la presencia en ausencia; el eco bruto se conserva.
 */
final class RadarPresenceAssessor
{
    /**
     * @param array<string,mixed> $context {door_cycle: bool}
     * @param array<string,mixed>|null $traits rasgos del modelo (F142.1)
     */
    public static function assess(
        RadarEvidenceBuffer $buffer,
        RadarProfile $profile,
        int $nowMs,
        array $context = [],
        ?int $lastFrameAtMsOverride = null,
        ?array $traits = null,
        int $roomId = 0
    ): RadarAssessment {
        $windowSeconds = RadarConfig::windowSeconds();
        $windowMs = $windowSeconds * 1000;
        $staleMs = RadarConfig::staleSeconds() * 1000;
        $distanceMaxAgeMs = RadarConfig::distanceMaxAgeSeconds() * 1000;
        $doorCycle = (bool) ($context['door_cycle'] ?? false);
        $consistencyConfig = RadarTraits::consistencyFromArray($traits);
        $requestedMode = RadarDistanceConsistencyControl::requestedMode();
        $effectiveMode = RadarDistanceConsistencyControl::effectiveMode($roomId);

        // F139.1: la frescura la manda la RECEPCIÓN, no el último hecho nuevo.
        // Una república cacheada prueba que el sensor sigue vivo.
        $lastFrameAt = $lastFrameAtMsOverride ?? $buffer->lastEventAt();
        $reasons = [];

        if ($lastFrameAt === null || ($nowMs - $lastFrameAt) > $staleMs) {
            return new RadarAssessment(
                RadarAssessment::LEVEL_UNKNOWN,
                RadarProfile::ZONE_UNKNOWN,
                0.0,
                0,
                0,
                null,
                $lastFrameAt,
                StandardRadarHealth::STALE,
                null,
                $profile->configKey,
                $nowMs,
                ['no_frames'],
                $profile->toArray(),
                0,
                RadarDistanceConsistencyPolicy::evaluate(
                    $buffer,
                    $profile,
                    StandardRadarHealth::STALE,
                    RadarAssessment::LEVEL_UNKNOWN,
                    false,
                    $consistencyConfig,
                    $requestedMode,
                    $effectiveMode,
                    $nowMs
                )->toArray()
            );
        }

        $fraction = $buffer->presenceFraction($nowMs, $windowMs);
        $transitions = $buffer->transitions($nowMs, $windowMs);
        $episodes = $buffer->completedEpisodes($nowMs, $windowMs);
        $episodeMs = $buffer->currentEpisodeDurationMs($nowMs);
        $distance = $buffer->latestDistance($nowMs, $distanceMaxAgeMs);
        $zone = $distance === null ? RadarProfile::ZONE_UNKNOWN : (string) $distance['zone'];

        $strong = RadarConfig::strongFraction();
        $probable = RadarConfig::probableFraction();
        if ($doorCycle) {
            // Con puerta de por medio, un único positivo ya bloquea el vacío.
            $probable = min($probable, 0.05);
        }

        $fadingMs = (int) round($profile->fadingSeconds * 1000);
        $longEpisode = $episodeMs > ($fadingMs + 2000);
        $repeated = $episodes >= RadarConfig::repeatEpisodes();
        $insideZone = $zone === RadarProfile::ZONE_INSIDE;
        $outsideZone = $zone === RadarProfile::ZONE_OUTSIDE;

        $level = RadarAssessment::LEVEL_NONE;
        if ($fraction >= $strong && ($insideZone || $longEpisode || $repeated)) {
            $level = RadarAssessment::LEVEL_CONFIRMED;
            $reasons[] = 'sustained';
        } elseif ($fraction >= $probable && $fraction > 0.0) {
            $level = RadarAssessment::LEVEL_PROBABLE;
            $reasons[] = 'probable_activity';
        } elseif ($fraction > 0.0 || $transitions > 0) {
            $level = RadarAssessment::LEVEL_WEAK;
            $reasons[] = 'sporadic';
        }

        // Un PRESENT recién llegado aún no tiene fracción de tiempo, pero es
        // evidencia real: nunca se descarta por «acaba de empezar».
        if (in_array($level, [RadarAssessment::LEVEL_NONE, RadarAssessment::LEVEL_WEAK], true)
            && $buffer->isCurrentlyPresent()) {
            // Un PRESENT en curso protege aunque su fracción de ventana sea
            // todavía pequeña (acaba de empezar o cae al borde de la ventana).
            $level = RadarAssessment::LEVEL_PROBABLE;
            $reasons[] = 'ongoing_presence';
        }

        // F142.1/F142.3: se evalúa la contradicción DP1/DP9 antes de publicar
        // el nivel. Con `authority: absent` la distancia manda y el nivel pasa
        // a `none`; con `unknown` (defecto) solo se informa del motivo.
        $consistency = RadarDistanceConsistencyPolicy::evaluate(
            $buffer,
            $profile,
            StandardRadarHealth::OK,
            $level,
            $buffer->isCurrentlyPresent(),
            $consistencyConfig,
            $requestedMode,
            $effectiveMode,
            $nowMs
        );

        if ($level !== RadarAssessment::LEVEL_NONE && $insideZone) {
            $reasons[] = 'distance_inside';
        }
        if ($level !== RadarAssessment::LEVEL_NONE && $outsideZone) {
            // No se convierte en ausencia: solo pierde el refuerzo de zona.
            $reasons[] = 'distance_outside';
            if ($level === RadarAssessment::LEVEL_CONFIRMED) {
                $level = RadarAssessment::LEVEL_PROBABLE;
            }
        }
        if ($level !== RadarAssessment::LEVEL_NONE && $zone === RadarProfile::ZONE_UNKNOWN) {
            $reasons[] = 'distance_unknown';
        }

        if ($consistency->enforcesAbsence()) {
            // La DP9 sostenida y fuera de zona manda sobre el buffer DP1.
            // El eco bruto se conserva: el sensor sigue detectando.
            $reasons[] = 'distance_outside_authoritative';
            $reasons[] = 'radar_detects_outside_zone';
            $level = RadarAssessment::LEVEL_NONE;
        }

        return new RadarAssessment(
            $level,
            $zone,
            $fraction,
            $transitions,
            $episodes,
            $level === RadarAssessment::LEVEL_NONE ? null : $nowMs,
            $lastFrameAt,
            StandardRadarHealth::OK,
            $distance['distance'] ?? null,
            $profile->configKey,
            $nowMs,
            $reasons,
            $profile->toArray(),
            0,
            $consistency->toArray()
        );
    }
}
