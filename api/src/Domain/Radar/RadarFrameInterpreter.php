<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarFrameInterpreter — F139.
 *
 * Convierte una trama normalizada del radar en eventos con identidad.
 *
 * Reglas (medidas en F139):
 *   - Zigbee2MQTT republica el estado completo con cada cambio de iluminancia,
 *     así que una trama NO es un reporte;
 *   - DP1 y DP9 llevan marcadores independientes: un marcador nuevo es un
 *     reporte real, el mismo marcador es una república cacheada;
 *   - mientras el radar mantiene PRESENT puede no emitir ninguna DP9.
 *
 * Clase pura: sin I/O. El estado «ya visto» lo aporta el llamador.
 */
final class RadarFrameInterpreter
{
    public const EVENT_PRESENCE = 'presence';        // DP1 nuevo
    public const EVENT_DISTANCE = 'distance';        // DP9 nuevo
    public const EVENT_SETTINGS = 'settings';        // cambio de configuración
    public const EVENT_UNKNOWN = 'unknown';

    /**
     * @param array<string,mixed>|null $meta
     * @return list<array{type:string,at:int,value:?string,distance:?float,cached:bool,config_key:?string}>
     */
    public static function interpret(
        string $value,
        ?array $meta,
        int $atMs,
        ?string $lastPresenceMarker,
        ?string $lastDistanceMarker,
        ?string $lastConfigKey
    ): array {
        $events = [];
        $meta ??= [];

        // F142.1: el cambio de configuración se interpreta PRIMERO. El buffer
        // invalida las DP9 de la configuración anterior al aplicar `settings`;
        // si la distancia se procesara antes, la primera medición de la nueva
        // configuración se borraría acto seguido.
        $settings = is_array($meta['settings'] ?? null) ? $meta['settings'] : [];
        $configKey = RadarConfigurationFingerprint::fromSettings($settings);
        if ($configKey !== null && $configKey !== $lastConfigKey) {
            $events[] = [
                'type' => self::EVENT_SETTINGS,
                'at' => $atMs,
                'value' => null,
                'distance' => null,
                'cached' => false,
                'config_key' => $configKey,
            ];
        }

        $presenceMarker = self::marker($meta['presence_report'] ?? null);
        $presenceCached = $presenceMarker !== null && $lastPresenceMarker !== null
            && $presenceMarker === $lastPresenceMarker;
        if (!$presenceCached) {
            $events[] = [
                'type' => self::EVENT_PRESENCE,
                'at' => $atMs,
                'value' => strtoupper($value),
                'distance' => null,
                'cached' => false,
                'config_key' => null,
            ];
        }

        $distanceReport = $meta['distance_report'] ?? null;
        if (is_array($distanceReport)) {
            $distanceMarker = self::marker($distanceReport);
            $distanceCached = $distanceMarker !== null && $lastDistanceMarker !== null
                && $distanceMarker === $lastDistanceMarker;
            if (!$distanceCached) {
                $distance = is_numeric($distanceReport['distance_m'] ?? null)
                    ? (float) $distanceReport['distance_m'] : null;
                $events[] = [
                    'type' => self::EVENT_DISTANCE,
                    'at' => $atMs,
                    'value' => null,
                    'distance' => $distance,
                    'cached' => false,
                    'config_key' => isset($distanceReport['config_key']) && is_string($distanceReport['config_key'])
                        ? $distanceReport['config_key'] : null,
                ];
            }
        }

        return $events;
    }

    /**
     * Hueco de comunicación: el radar debería publicar en reposo cada ~1,6 s.
     * Un silencio mayor que `gapMs` es información (sensor ciego), no ausencia.
     */
    public static function isGap(int $lastFrameMs, int $nowMs, int $gapMs): bool
    {
        return $lastFrameMs > 0 && ($nowMs - $lastFrameMs) > $gapMs;
    }

    /** @param mixed $report */
    private static function marker($report): ?string
    {
        if (!is_array($report)) {
            return null;
        }
        $marker = $report['marker'] ?? null;
        if (!is_string($marker) || $marker === '') {
            return null;
        }
        return $marker;
    }
}
