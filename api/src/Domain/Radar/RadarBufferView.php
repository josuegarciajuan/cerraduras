<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarBufferView — F140.
 *
 * Proyección del buffer de detección para Radar Studio. Es la MISMA evidencia
 * que usa `RadarPresenceAssessor` y los MISMOS umbrales de `RadarConfig`, así
 * que la pantalla no puede contradecir al motor de ocupación.
 *
 * Aditivo y de solo lectura: no escribe BD ni estado, no publica MQTT y no
 * toca Tuya. El bloque se divide en dos partes:
 *
 *   - estática: segmentos en marcas de tiempo absolutas y ecos DP9 de la
 *     ventana (cambia solo cuando cambia la evidencia; entra en el hash SSE);
 *   - `now`: porcentaje y episodio en curso (depende del reloj, se excluye del
 *     hash para no emitir un evento cada 500 ms).
 */
final class RadarBufferView
{
    public static function build(
        RadarEvidenceBuffer $buffer,
        RadarProfile $profile,
        ?RadarAssessment $assessment,
        int $nowMs,
        int $historySeconds = 60
    ): array {
        $windowSeconds = RadarConfig::windowSeconds();
        $windowMs = $windowSeconds * 1000;
        $staleMs = RadarConfig::staleSeconds() * 1000;
        $historyMs = max($windowMs, $historySeconds * 1000);

        $lastFrameAt = $assessment?->lastFrameAtMs ?? $buffer->lastEventAt();
        // F142.1: solo una huella canónica puede filtrar evidencia. Una clave
        // legada (SHA-1) o desconocida no identifica ninguna configuración
        // válida y dejaría pasar muestras de otro perfil.
        $configKey = RadarConfigurationFingerprint::isCanonical($profile->configKey)
            ? $profile->configKey : null;
        $fraction = $buffer->presenceFraction($nowMs, $windowMs);

        $probable = RadarConfig::probableFraction();
        $strong = RadarConfig::strongFraction();
        $doorCycle = min($probable, 0.05);

        $outOfRange = $buffer->latestOutOfRange(
            $nowMs,
            RadarConfig::distanceMaxAgeSeconds() * 1000,
            $configKey
        );
        if ($outOfRange !== null) {
            $ageSeconds = max(0, (int) round(($nowMs - $outOfRange['at_ms']) / 1000));
            $outOfRange = [
                'distance_m' => $outOfRange['distance_m'],
                'beyond_m' => round(
                    $outOfRange['distance_m'] - max(0.0, $profile->maximumRange),
                    2
                ),
                'zone' => $outOfRange['zone'],
                'at_ms' => $outOfRange['at_ms'],
                'age_s' => $ageSeconds,
                'same_config' => true,
            ];
        }

        return [
            'window_s' => $windowSeconds,
            'history_s' => (int) round($historyMs / 1000),
            'config_key' => $configKey,
            'maximum_range_m' => $profile->isUsable() ? round($profile->maximumRange, 2) : null,
            'minimum_range_m' => round($profile->minimumRange, 2),
            'thresholds' => [
                'probable_pct' => (int) round($probable * 100),
                'strong_pct' => (int) round($strong * 100),
                'door_cycle_pct' => (int) round($doorCycle * 100),
            ],
            'level' => $assessment?->level ?? RadarAssessment::LEVEL_UNKNOWN,
            'reasons' => $assessment?->reasons ?? [],
            'transitions' => $buffer->transitions($nowMs, $windowMs),
            'episodes' => $buffer->completedEpisodes($nowMs, $windowMs),
            'last_frame_ms' => $lastFrameAt,
            'stale_ms' => $staleMs,
            'first_evidence_ms' => $buffer->earliestEvidenceAt(),
            'intervals' => $buffer->presenceIntervals(),
            'segments' => $buffer->windowTimeline($nowMs, $windowMs, $lastFrameAt, $staleMs),
            'history_segments' => $buffer->windowTimeline($nowMs, $historyMs, $lastFrameAt, $staleMs),
            'distances' => $buffer->distanceSamplesInWindow($nowMs, $windowMs, $configKey),
            'out_of_range' => $outOfRange,
            // F142.1: misma evaluación de contradicción que ve el motor.
            'consistency' => $assessment?->distanceConsistency,
            'now' => [
                'at_ms' => $nowMs,
                'presence_pct' => (int) round($fraction * 100),
                'current_episode_s' => round($buffer->currentEpisodeDurationMs($nowMs) / 1000, 1),
            ],
        ];
    }
}
