<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarDeviceState — F181.
 *
 * Estado por radar dentro de una fila de `iot_sessions`
 * (`presence_devices_json`). Cada bloque guarda lo que antes era único de la
 * sala (episodio DP1, último valor, salud y evaluación) para que el radar A no
 * cierre el episodio del radar B.
 *
 * Los campos escalares de `iot_sessions` siguen siendo la vista FUSIONADA.
 * Funciones puras: sin BD ni MQTT.
 */
final class RadarDeviceState
{
    /**
     * Normaliza el JSON leído de la columna a `device_id => bloque`.
     *
     * @param array<string|int,mixed>|null $raw
     * @return array<int,array<string,mixed>>
     */
    public static function all(?array $raw): array
    {
        if ($raw === null) {
            return [];
        }
        $out = [];
        foreach ($raw as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            $deviceId = (int) ($value['device_id'] ?? $key);
            if ($deviceId <= 0) {
                continue;
            }
            $out[$deviceId] = self::normalizeBlock($value) + ['device_id' => $deviceId];
        }
        return $out;
    }

    /**
     * @param array<int,array<string,mixed>> $blocks
     * @return array<string,mixed>
     */
    public static function get(array $blocks, int $deviceId): array
    {
        return $blocks[$deviceId] ?? ['device_id' => $deviceId, 'signal' => RoomRadarFusion::SIGNAL_UNKNOWN];
    }

    /**
     * @param array<int,array<string,mixed>> $blocks
     * @param array<string,mixed> $block
     * @return array<int,array<string,mixed>>
     */
    public static function put(array $blocks, int $deviceId, array $block): array
    {
        if ($deviceId <= 0) {
            return $blocks;
        }
        $blocks[$deviceId] = self::normalizeBlock($block) + ['device_id' => $deviceId];
        return $blocks;
    }

    /**
     * @param array<int,array<string,mixed>> $blocks
     * @return array<int,array<string,mixed>>
     */
    public static function without(array $blocks, int $deviceId): array
    {
        unset($blocks[$deviceId]);
        return $blocks;
    }

    /**
     * Entradas para `RoomRadarFusion::fuse()`. Un radar que aún no ha emitido
     * entra como UNKNOWN: no ocupa ni permite vaciar hasta que publique.
     *
     * @param array<int,array<string,mixed>> $blocks
     * @param list<int> $deviceIds
     * @return list<array<string,mixed>>
     */
    public static function fusionEntries(array $blocks, array $deviceIds): array
    {
        $entries = [];
        foreach ($deviceIds as $deviceId) {
            $block = self::get($blocks, (int) $deviceId);
            $assessment = is_array($block['assessment'] ?? null) ? $block['assessment'] : null;
            $signal = strtoupper((string) ($block['signal'] ?? ''));
            if (!in_array($signal, [
                RoomRadarFusion::SIGNAL_PRESENT,
                RoomRadarFusion::SIGNAL_ABSENT,
                RoomRadarFusion::SIGNAL_UNKNOWN,
            ], true)) {
                $signal = RoomRadarFusion::signalFor($assessment);
            }
            $health = (string) ($block['health'] ?? '');
            $entries[] = [
                'device_id' => (int) $deviceId,
                'label' => (string) ($block['label'] ?? ('Radar ' . $deviceId)),
                'signal' => $signal,
                'health' => $health !== '' ? $health : RoomRadarFusion::healthFor($assessment),
                'assessment' => $assessment,
            ];
        }
        return $entries;
    }

    /**
     * @param array<int,array<string,mixed>> $blocks
     * @param list<int> $deviceIds
     * @return array<string,mixed>
     */
    public static function fuse(array $blocks, array $deviceIds): array
    {
        return RoomRadarFusion::fuse(self::fusionEntries($blocks, $deviceIds));
    }

    /** @param array<string,mixed> $block */
    public static function normalizeBlock(array $block): array
    {
        $out = [];
        $out['signal'] = strtoupper((string) ($block['signal'] ?? RoomRadarFusion::SIGNAL_UNKNOWN));
        $out['health'] = RoomRadarFusion::normalizeHealth((string) ($block['health'] ?? 'unavailable'));
        $out['at'] = isset($block['at']) ? (string) $block['at'] : null;
        $out['marker'] = isset($block['marker']) ? (string) $block['marker'] : null;
        $out['value'] = isset($block['value']) ? strtoupper((string) $block['value']) : null;
        $out['label'] = isset($block['label']) ? (string) $block['label'] : null;
        $out['episode'] = is_array($block['episode'] ?? null) ? $block['episode'] : null;
        $out['pending'] = is_array($block['pending'] ?? null) ? $block['pending'] : null;
        $out['range_gate'] = is_array($block['range_gate'] ?? null) ? $block['range_gate'] : null;
        $out['assessment'] = is_array($block['assessment'] ?? null) ? $block['assessment'] : null;
        return $out;
    }

    /**
     * Recorta la evaluación del radar a lo que hace falta para fusionar y para
     * el diagnóstico. Evita guardar series o estructuras grandes.
     *
     * @param array<string,mixed>|null $assessment
     * @return array<string,mixed>|null
     */
    public static function trimAssessment(?array $assessment): ?array
    {
        if ($assessment === null) {
            return null;
        }
        $keys = [
            'level', 'health', 'zone', 'presence_fraction', 'reasons', 'revision',
            'last_frame_age_seconds', 'last_presence_value', 'signal',
            'distance_consistency', 'config_key', 'state_revision', 'store_reason',
        ];
        $out = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $assessment)) {
                $out[$key] = $assessment[$key];
            }
        }
        return $out;
    }
}
