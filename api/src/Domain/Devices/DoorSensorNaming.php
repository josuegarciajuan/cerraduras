<?php
declare(strict_types=1);

namespace App\Domain\Devices;

/**
 * DoorSensorNaming — nombres canónicos de los sensores de apertura Zigbee.
 *
 * Funciones puras: no tocan base de datos, ni mapa, ni MQTT. Las usan
 * `bin/provision-door.php` y sus tests.
 */
final class DoorSensorNaming
{
    public const DEFAULT_MODEL = 'SNZB-04P';
    public const SUFFIX = '-zb-puerta';

    /**
     * Topic de estado de Zigbee2MQTT para un nombre amigable.
     */
    public static function topic(string $friendly): string
    {
        return 'zigbee2mqtt/' . $friendly;
    }

    /**
     * Nombre amigable derivado del código de pack (`HOTEL2` → `hotel2-zb-puerta`).
     *
     * Solo `a-z0-9-`: cualquier otro carácter se colapsa a un guion, sin
     * guiones al principio ni al final.
     */
    public static function friendlyForPack(string $packCode): string
    {
        $slug = strtolower(trim($packCode));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = 'puerta';
        }
        return $slug . self::SUFFIX;
    }

    /**
     * Etiqueta visible en el panel (`Zigbee · Puerta · HOTEL2`).
     */
    public static function labelForRoom(string $roomCode): string
    {
        return 'Zigbee · Puerta · ' . $roomCode;
    }

    /**
     * IEEE en minúsculas, con `0x` y 16 hex. Devuelve null si no es válido.
     */
    public static function normalizeIeee(string $ieee): ?string
    {
        $value = strtolower(trim($ieee));
        if (preg_match('/^0x[0-9a-f]{16}$/', $value) !== 1) {
            return null;
        }
        return $value;
    }

    /**
     * Entrada del mapa v2 de dispositivos para una entidad `contact`.
     *
     * @return array{external_id:string,entities:array<string,array<string,mixed>>}
     */
    public static function mapEntry(string $ieee, string $model = self::DEFAULT_MODEL): array
    {
        return [
            'external_id' => $ieee,
            'entities' => [
                'contact' => [
                    'sensor' => Device::KIND_PROXIMITY,
                    'values' => ['true' => 'OPEN', 'false' => 'CLOSED'],
                ],
            ],
        ];
    }

    /**
     * `meta_json` del dispositivo, conservando las claves que ya tuviera.
     *
     * @param array<string,mixed> $existing
     * @return array<string,mixed>
     */
    public static function mergeMeta(
        array $existing,
        string $ieee,
        string $friendly,
        string $model = self::DEFAULT_MODEL,
        ?string $mqttProfile = null
    ): array {
        $meta = array_merge($existing, [
            'provider' => Device::TRANSPORT_ZIGBEE2MQTT,
            'model' => $model,
            'friendly_name' => $friendly,
            'topic' => self::topic($friendly),
            'ieee' => $ieee,
        ]);
        if ($mqttProfile === null || $mqttProfile === '' || $mqttProfile === 'prod') {
            unset($meta['mqtt_profile']);
        } else {
            $meta['mqtt_profile'] = $mqttProfile;
        }
        return $meta;
    }
}
