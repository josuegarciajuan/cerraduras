<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use App\Support\Config;

/**
 * HotelClipStoreFactory — F193.
 *
 * Resuelve el almacén a partir de la configuración:
 *
 *   HOTEL_CAMERA_STORAGE_MODE=local   → disco local (comportamiento F141)
 *   HOTEL_CAMERA_STORAGE_MODE=shadow  → sube y verifica, pero la lectura sigue
 *                                       siendo local (el fichero no se borra)
 *   HOTEL_CAMERA_STORAGE_MODE=remote  → borra local tras verificar y sirve del
 *                                       nodo de almacén
 *
 * Un modo desconocido cae en `local` (fallo cerrado: nunca se sirve un 404 por
 * una errata de configuración).
 */
final class HotelClipStoreFactory
{
    public static function mode(): string
    {
        $raw = strtolower(trim((string) (Config::get('HOTEL_CAMERA_STORAGE_MODE', 'local') ?? 'local')));
        return in_array($raw, [
            HotelClipStore::MODE_LOCAL,
            HotelClipStore::MODE_SHADOW,
            HotelClipStore::MODE_REMOTE,
        ], true) ? $raw : HotelClipStore::MODE_LOCAL;
    }

    public static function make(?string $apiRoot = null, ?string $modeOverride = null): HotelClipStore
    {
        $mode = $modeOverride !== null && in_array($modeOverride, [
            HotelClipStore::MODE_LOCAL,
            HotelClipStore::MODE_SHADOW,
            HotelClipStore::MODE_REMOTE,
        ], true) ? $modeOverride : self::mode();
        $apiRoot = $apiRoot ?? dirname(__DIR__, 3);

        if ($mode === HotelClipStore::MODE_LOCAL) {
            return new LocalClipStore($apiRoot, HotelClipStore::MODE_LOCAL);
        }

        $host = trim((string) (Config::get('HOTEL_CAMERA_STORE_HOST', '') ?? ''));
        $user = trim((string) (Config::get('HOTEL_CAMERA_STORE_USER', 'hotelclips') ?? 'hotelclips'));
        $port = Config::getInt('HOTEL_CAMERA_STORE_PORT', 2222) ?? 2222;
        $key = (string) (Config::get('HOTEL_CAMERA_STORE_KEY', '/etc/cerraduras/hotel-clip-store.key')
            ?? '/etc/cerraduras/hotel-clip-store.key');
        $knownHosts = (string) (Config::get(
            'HOTEL_CAMERA_STORE_KNOWN_HOSTS',
            '/etc/cerraduras/hotel-clip-known-hosts'
        ) ?? '/etc/cerraduras/hotel-clip-known-hosts');

        $client = new HotelClipSshClient(
            $host,
            $port,
            $user,
            $key,
            $knownHosts,
            Config::getInt('HOTEL_CAMERA_STORE_CONNECT_TIMEOUT', 5) ?? 5,
            Config::getInt('HOTEL_CAMERA_STORE_TIMEOUT', 60) ?? 60
        );

        $node = $host !== '' ? (string) (Config::get('HOTEL_CAMERA_STORE_NODE', 'mail') ?? 'mail') : 'unconfigured';
        return new RemoteClipStore($client, $node, $mode);
    }
}
