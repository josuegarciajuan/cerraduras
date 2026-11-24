<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

/**
 * ZigbeeAntennaNaming — F147.
 *
 * Nombres canónicos de antenas y dispositivos. Puro: no toca BD, MQTT ni
 * ficheros. El nombre amigable se deriva del **código del pack**, nunca del
 * código de la habitación, para que renombrar `rooms.code` no obligue a
 * re-emparejar.
 */
final class ZigbeeAntennaNaming
{
    public const SUFFIXES = [
        'PROXIMITY' => 'zb-puerta',
        'PRESENCE' => 'zb-presencia',
        'SWITCH' => 'zb-luz',
    ];

    public static function slug(string $value): string
    {
        $slug = strtolower(trim($value));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        return $slug === '' ? 'sin-nombre' : $slug;
    }

    public static function friendlyForKind(string $packCode, string $kind, int $index = 1): string
    {
        $suffix = self::SUFFIXES[strtoupper($kind)] ?? ('zb-' . strtolower($kind));
        $base = self::slug($packCode) . '-' . $suffix;
        return $index > 1 ? $base . '-' . $index : $base;
    }

    public static function topic(string $friendly, string $prefix = 'zigbee2mqtt'): string
    {
        return rtrim($prefix, '/') . '/' . ltrim($friendly, '/');
    }

    /**
     * Entrada del mapa de una antena.
     *
     * F142/F147.1: un radar necesita el modelo para que el mapper traduzca los
     * nombres del fabricante (`sensitivity` → `radar_sensitivity`). Sin
     * `radar_model` el ingreso usa el modelo por defecto y descarta el reporte
     * como `settings_missing`. Por eso el modelo del pack se escribe al adoptar
     * en la antena destino.
     *
     * @return array<string,mixed>
     */
    public static function mapEntry(
        string $ieee,
        string $kind,
        ?string $radarModel = null,
        ?string $radarProfile = null
    ): array {
        $entity = match (strtoupper($kind)) {
            'PROXIMITY' => ['contact', 'PROXIMITY', ['true' => 'OPEN', 'false' => 'CLOSED']],
            'PRESENCE' => ['presence', 'PRESENCE', ['true' => 'PRESENT', 'false' => 'ABSENT']],
            'SWITCH' => ['state', 'SWITCH', ['ON' => 'ON', 'OFF' => 'OFF']],
            default => throw new \InvalidArgumentException('kind no soportado: ' . $kind),
        };
        $entry = [
            'external_id' => strtolower($ieee),
            'entities' => [
                $entity[0] => [
                    'sensor' => $entity[1],
                    'values' => $entity[2],
                ],
            ],
        ];
        $model = $radarModel !== null ? trim($radarModel) : '';
        if (strtoupper($kind) === 'PRESENCE' && $model !== '') {
            $entry['radar_model'] = $model;
            $profile = $radarProfile !== null ? trim($radarProfile) : '';
            if ($profile !== '') {
                $entry['radar_profile'] = $profile;
            }
        }
        return $entry;
    }
}
