<?php
declare(strict_types=1);

namespace App\Domain\Sensors;

/**
 * RadarLiveDistance — F125.1.6 / F125.1.7.
 *
 * Selecciona la evidencia DP9 (target_distance) que puede mostrarse como
 * ACTUAL en Radar Studio.
 *
 * F125.1.7: la edad de la presencia DP1 NUNCA puede rejuvenecer una distancia.
 * Zigbee2MQTT republica el estado completo en cada cambio de iluminancia o de
 * presencia, así que `target_distance` puede seguir viajando en el payload con
 * el mismo marcador DP9 mucho después de la última medición real. La única
 * fuente válida es la fila persistida en `radar_distance_reports`, con su
 * propio `received_at`, `marker`, `device_id` y `config_key`.
 *
 * Es PURA: no lee la BD ni el reloj global si se le pasan los datos.
 */
final class RadarLiveDistance
{
    public const DEFAULT_MAX_AGE_SECONDS = 30;
    public const MIN_MAX_AGE_SECONDS = 5;
    public const MAX_MAX_AGE_SECONDS = 300;

    public const SOURCE_DP9_REPORT = 'dp9_report';

    /**
     * @param array{distance_m?:mixed,received_at?:mixed,marker?:mixed,device_id?:mixed,config_key?:mixed}|null $report
     * @return array{
     *   distance_m: ?float,
     *   age_seconds: ?int,
     *   at: ?string,
     *   source: ?string,
     *   marker: ?string,
     *   device_id: ?int,
     *   config_key: ?string,
     *   same_device: bool,
     *   same_config: bool,
     *   fresh: bool,
     *   max_age_seconds: int
     * }
     */
    public static function evidence(
        ?array $report,
        int $maxAgeSeconds = self::DEFAULT_MAX_AGE_SECONDS,
        ?string $nowUtc = null,
        ?int $expectedDeviceId = null,
        ?string $expectedConfigKey = null
    ): array {
        $maxAge = max(self::MIN_MAX_AGE_SECONDS, min(self::MAX_MAX_AGE_SECONDS, $maxAgeSeconds));
        $nowMs = RadarAutoTune::toMs($nowUtc) ?? (int) round(microtime(true) * 1000);

        $out = [
            'distance_m' => null,
            'age_seconds' => null,
            'at' => null,
            'source' => null,
            'marker' => null,
            'device_id' => null,
            'config_key' => null,
            'same_device' => true,
            'same_config' => true,
            'fresh' => false,
            'max_age_seconds' => $maxAge,
        ];
        if (!is_array($report)) {
            return $out;
        }

        $distance = isset($report['distance_m']) && is_numeric($report['distance_m'])
            ? (float) $report['distance_m'] : null;
        if ($distance === null || !is_finite($distance) || $distance <= 0.0) {
            return $out;
        }

        $deviceId = isset($report['device_id']) && is_numeric($report['device_id'])
            ? (int) $report['device_id'] : null;
        $configKey = isset($report['config_key']) && is_string($report['config_key']) && $report['config_key'] !== ''
            ? $report['config_key'] : null;
        $marker = isset($report['marker']) && is_string($report['marker']) && $report['marker'] !== ''
            ? $report['marker'] : null;
        $receivedAt = isset($report['received_at']) && is_string($report['received_at'])
            ? $report['received_at'] : null;
        $receivedMs = $receivedAt !== null ? RadarAutoTune::toMs($receivedAt) : null;
        if ($receivedMs === null) {
            // Sin hora propia no hay forma de saber si el eco es actual.
            return $out;
        }

        $sameDevice = $expectedDeviceId === null || $deviceId === $expectedDeviceId;
        $sameConfig = $expectedConfigKey === null
            || ($configKey !== null && $configKey === $expectedConfigKey);

        $out['device_id'] = $deviceId;
        $out['config_key'] = $configKey;
        $out['marker'] = $marker;
        $out['same_device'] = $sameDevice;
        $out['same_config'] = $sameConfig;

        if (!$sameDevice || !$sameConfig) {
            // Evidencia de otro radar o de otra configuración: no se muestra.
            return $out;
        }

        $age = max(0, (int) round(($nowMs - $receivedMs) / 1000));

        $out['distance_m'] = round($distance, 3);
        $out['age_seconds'] = $age;
        $out['at'] = $receivedAt;
        $out['source'] = self::SOURCE_DP9_REPORT;
        $out['fresh'] = $age <= $maxAge;

        return $out;
    }
}
