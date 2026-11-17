<?php
declare(strict_types=1);

namespace App\Infrastructure\Sensors;

use App\Domain\Radar\RadarAuthority;
use App\Domain\Radar\RadarTime;
use PDO;

/**
 * RadarSnapshotProjector — F139.1.
 *
 * Proyección única del estado del radar para `/live`, SSE y Radar Studio. Los
 * tres consumidores reciben exactamente el mismo bloque para la misma revisión,
 * de modo que el panel no puede contradecir al motor.
 *
 * Clase de solo lectura: no escribe, no publica MQTT y no sondea el dispositivo.
 */
final class RadarSnapshotProjector
{
    private RadarAssessmentProvider $provider;
    private ?int $nowMs;

    public function __construct(
        PDO $pdo,
        ?RadarAssessmentProvider $provider = null,
        ?int $nowMs = null
    ) {
        $this->provider = $provider ?? RadarAssessmentProvider::make($pdo);
        $this->nowMs = $nowMs;
    }

    /**
     * @return array<string,mixed>|null null cuando la sala no tiene autoridad
     *   F139.1 (los consumidores conservan su comportamiento anterior).
     */
    public function forRoom(int $roomId): ?array
    {
        if (!RadarAuthority::appliesTo($roomId)) {
            return null;
        }
        $assessment = $this->provider->forRoom($roomId);
        if ($assessment === null) {
            return [
                'source' => 'radar_state_store',
                'revision' => 0,
                'device_id' => null,
                'level' => 'unknown',
                'health' => 'unavailable',
                'stale' => true,
                'zone' => 'unknown',
                'last_frame_at' => null,
                'last_frame_age_seconds' => null,
                'assessment' => null,
            ];
        }

        $health = strtolower((string) ($assessment['health'] ?? 'unavailable'));
        $stale = $health !== 'ok';
        $age = $assessment['last_frame_age_seconds'] ?? null;
        $nowMs = $this->nowMs ?? RadarTime::nowMs();
        $lastFrameAt = null;
        if (is_int($age) || is_numeric($age)) {
            $lastFrameAt = RadarTime::toIso($nowMs - ((int) $age) * 1000);
        } elseif (isset($assessment['assessed_at']) && is_string($assessment['assessed_at'])) {
            $lastFrameAt = $assessment['assessed_at'];
        }

        return [
            'source' => 'radar_state_store',
            'revision' => (int) ($assessment['revision'] ?? 0),
            'device_id' => (int) ($assessment['device_id'] ?? 0) ?: null,
            'level' => (string) ($assessment['level'] ?? 'unknown'),
            'health' => $health,
            'stale' => $stale,
            'zone' => (string) ($assessment['zone'] ?? 'unknown'),
            'last_frame_at' => $lastFrameAt,
            'last_frame_age_seconds' => $age === null ? null : (int) $age,
            'assessment' => [
                'presence_fraction' => $assessment['presence_fraction'] ?? 0.0,
                'distance_m' => $assessment['distance_m'] ?? null,
                'config_key' => $assessment['config_key'] ?? null,
                'reasons' => is_array($assessment['reasons'] ?? null) ? $assessment['reasons'] : [],
                // F142.1: diagnóstico de la política DP1/DP9 y señal efectiva.
                'distance_consistency' => $assessment['distance_consistency'] ?? null,
            ],
            'signal' => \App\Domain\Radar\RadarOccupancySignal::fromArray($assessment)->signal,
            'would_signal' => is_array($assessment['distance_consistency'] ?? null)
                ? ($assessment['distance_consistency']['would_signal'] ?? null) : null,
        ];
    }

    /** Estado DP1 legacy equivalente al nivel evaluado (para el monigote). */
    public static function legacyState(string $level): string
    {
        return match (strtolower($level)) {
            'confirmed', 'probable', 'weak' => 'PRESENT',
            'none' => 'ABSENT',
            default => 'UNKNOWN',
        };
    }
}
