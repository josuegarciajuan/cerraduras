<?php
declare(strict_types=1);

namespace App\Infrastructure\Sensors;

use App\Domain\Radar\RadarAssessment;
use App\Domain\Radar\RadarStateStore;
use App\Domain\Radar\RadarTime;
use App\Domain\Radar\StandardRadarHealth;
use App\Infrastructure\Zigbee\AntennaRuntimeConfig;
use Throwable;

/**
 * RadarComponentStatusProvider — F183.
 *
 * Traduce la salud real de un radar a los campos que pinta el panel:
 *
 *   - conectividad: `availability` del broker Zigbee (si está fresca);
 *   - telemetría: `RadarStateStore::assess()`, que usa `last_received_at_ms`
 *     (una república cacheada mantiene vivo el sensor, F139.1);
 *   - presencia: nivel del assessor, separado de la salud;
 *   - pipeline: `ZigbeePipelineStatusService`, solo para explicar por qué no
 *     llegan tramas.
 *
 * Reglas deliberadas:
 *
 *   - `ABSENT` reciente es verde: una habitación vacía no está averiada.
 *   - Una señal antigua es ámbar (`telemetry_stale`), nunca roja.
 *   - El rojo exige `availability=offline` fresca.
 *   - No consulta el radar, no habla con el broker y no escribe nada.
 */
final class RadarComponentStatusProvider
{
    public const CONNECTIVITY_ONLINE  = 'online';
    public const CONNECTIVITY_OFFLINE = 'offline';
    public const CONNECTIVITY_UNKNOWN = 'unknown';

    public const SOURCE_FRAME        = 'radar_frame';
    public const SOURCE_AVAILABILITY = 'zigbee_availability';
    public const SOURCE_NONE         = 'none';

    private const DEFAULT_PROBE_TTL = 600;

    private RadarStateStore $store;
    private ZigbeePipelineStatusService $pipelines;
    private int $probeTtlSeconds;

    public function __construct(
        ?RadarStateStore $store = null,
        ?ZigbeePipelineStatusService $pipelines = null,
        ?int $probeTtlSeconds = null
    ) {
        $this->store = $store ?? new RadarStateStore(RadarStateStore::defaultDir());
        $this->pipelines = $pipelines ?? new ZigbeePipelineStatusService();
        $this->probeTtlSeconds = $probeTtlSeconds ?? self::DEFAULT_PROBE_TTL;
    }

    /**
     * @param array<string,mixed> $device Fila de `devices` con `meta` o
     *        `meta_json`, `online_state` y `online_probed_at`.
     * @return array{
     *   state:string,reason:?string,connectivity:string,telemetry_health:string,
     *   presence:string,source:string,last_received_at:?string,age_seconds:?int,
     *   pipeline_state:?string
     * }
     */
    public function forDevice(array $device, ?int $now = null): array
    {
        $now ??= time();
        $nowMs = $now * 1000;
        $deviceId = (int) ($device['id'] ?? 0);

        $assessment = null;
        $snapshot = null;
        if ($deviceId > 0) {
            try {
                $assessment = $this->store->assess($deviceId, $nowMs);
            } catch (Throwable $e) {
                error_log('[RadarComponentStatusProvider] assess: ' . $e->getMessage());
            }
            try {
                $snapshot = $this->store->snapshot($deviceId);
            } catch (Throwable $e) {
                error_log('[RadarComponentStatusProvider] snapshot: ' . $e->getMessage());
            }
        }

        $receivedAtMs = null;
        if (is_array($snapshot)) {
            $raw = $snapshot['last_received_at_ms'] ?? $snapshot['last_event_at_ms'] ?? null;
            if (is_numeric($raw) && (int) $raw > 0) {
                $receivedAtMs = (int) $raw;
            }
        }
        $ageSeconds = $receivedAtMs === null ? null : max(0, (int) round(($nowMs - $receivedAtMs) / 1000));

        $availability = $this->availability($device, $now);
        $telemetryHealth = $this->telemetryHealth($assessment);
        $presence = $this->presence($assessment, $telemetryHealth);

        // La availability fresca y negativa es la única evidencia que permite
        // declarar el radar desconectado. Una señal antigua no lo demuestra.
        if ($availability === self::CONNECTIVITY_OFFLINE) {
            return $this->result(
                'error',
                'availability_offline',
                self::CONNECTIVITY_OFFLINE,
                $telemetryHealth,
                $presence,
                self::SOURCE_AVAILABILITY,
                $receivedAtMs,
                $ageSeconds,
                null
            );
        }

        if ($telemetryHealth === StandardRadarHealth::OK) {
            return $this->result(
                'ok',
                null,
                $availability,
                $telemetryHealth,
                $presence,
                self::SOURCE_FRAME,
                $receivedAtMs,
                $ageSeconds,
                null
            );
        }

        // Sin telemetría fiable: solo es «aviso». Se explica con la mejor
        // evidencia disponible y nunca se convierte en rojo.
        $pipeline = $this->pipeline($device);
        if ($availability === self::CONNECTIVITY_ONLINE) {
            $reason = 'online_without_telemetry';
        } elseif ($assessment === null) {
            $reason = is_array($pipeline) && ($pipeline['healthy'] ?? true) === false
                ? 'pipeline_unavailable'
                : 'no_radar_snapshot';
        } else {
            $reason = is_array($pipeline) && ($pipeline['healthy'] ?? true) === false
                ? 'pipeline_unavailable'
                : 'telemetry_stale';
        }

        return $this->result(
            'warning',
            $reason,
            $availability,
            $telemetryHealth,
            $presence,
            $assessment === null ? self::SOURCE_NONE : self::SOURCE_FRAME,
            $receivedAtMs,
            $ageSeconds,
            is_array($pipeline) ? (string) ($pipeline['state'] ?? '') : null
        );
    }

    /**
     * @param array<string,mixed> $device
     * @return array{state:string,healthy:bool}|null
     */
    private function pipeline(array $device): ?array
    {
        try {
            $state = $this->pipelines->forDevice($device);
        } catch (Throwable $e) {
            error_log('[RadarComponentStatusProvider] pipeline: ' . $e->getMessage());
            return null;
        }
        return [
            'state' => (string) ($state['state'] ?? 'unknown'),
            'healthy' => (bool) ($state['healthy'] ?? false),
        ];
    }

    /** @param array<string,mixed> $device */
    private function availability(array $device, int $now): string
    {
        $raw = $device['online_probed_at'] ?? null;
        if ($raw === null || $raw === '') {
            return self::CONNECTIVITY_UNKNOWN;
        }
        $probedAt = strtotime((string) $raw . ' UTC');
        if ($probedAt === false) {
            return self::CONNECTIVITY_UNKNOWN;
        }
        if (($now - $probedAt) > $this->probeTtlSeconds) {
            return self::CONNECTIVITY_UNKNOWN;
        }
        $state = $device['online_state'] ?? null;
        if ($state === null || $state === '') {
            return self::CONNECTIVITY_UNKNOWN;
        }
        return (int) $state === 1 ? self::CONNECTIVITY_ONLINE : self::CONNECTIVITY_OFFLINE;
    }

    private function telemetryHealth(?RadarAssessment $assessment): string
    {
        if ($assessment === null) {
            return StandardRadarHealth::UNAVAILABLE;
        }
        $health = strtolower((string) $assessment->health);
        return match ($health) {
            StandardRadarHealth::OK, StandardRadarHealth::STALE => $health,
            default => StandardRadarHealth::UNAVAILABLE,
        };
    }

    private function presence(?RadarAssessment $assessment, string $telemetryHealth): string
    {
        if ($assessment === null || $telemetryHealth !== StandardRadarHealth::OK) {
            return 'unknown';
        }
        return match ($assessment->level) {
            RadarAssessment::LEVEL_NONE => 'absent',
            RadarAssessment::LEVEL_PROBABLE, RadarAssessment::LEVEL_CONFIRMED => 'present',
            default => 'unknown',
        };
    }

    /** @return array<string,mixed> */
    private function result(
        string $state,
        ?string $reason,
        string $connectivity,
        string $telemetryHealth,
        string $presence,
        string $source,
        ?int $receivedAtMs,
        ?int $ageSeconds,
        ?string $pipelineState
    ): array {
        return [
            'state' => $state,
            'reason' => $reason,
            'connectivity' => $connectivity,
            'telemetry_health' => $telemetryHealth,
            'presence' => $presence,
            'source' => $source,
            'last_received_at' => $receivedAtMs === null
                ? null
                : gmdate('Y-m-d\TH:i:s\Z', intdiv($receivedAtMs, 1000)),
            'age_seconds' => $ageSeconds,
            'pipeline_state' => $pipelineState,
        ];
    }
}
