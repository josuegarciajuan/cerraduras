<?php
declare(strict_types=1);

namespace App\Infrastructure\Zigbee;

/**
 * DeviceMapFile — F139.
 *
 * Edita el mapa v2 de dispositivos Zigbee2MQTT (topic -> external_id/entidades)
 * de forma idempotente, con copia de seguridad y escritura atómica.
 *
 * No lee ni escribe la base de datos y no habla con MQTT: solo ficheros.
 * Se usa para el mapa aislado de oficina (`/etc/cerraduras/zigbee-dev-map.json`),
 * que no se versiona en el repositorio.
 */
final class DeviceMapFile
{
    /**
     * Añade o actualiza una entrada del mapa.
     *
     * @param array{external_id:string,entities:array<string,mixed>} $entry
     * @return array{action:string,backup:?string,changed:bool}
     */
    public static function upsert(string $path, string $topic, array $entry): array
    {
        $map = self::load($path);

        if ($map === null) {
            $map = ['version' => 2, 'devices' => []];
        }
        if (!isset($map['devices']) || !is_array($map['devices'])) {
            $map['devices'] = [];
        }
        if (!isset($map['version'])) {
            $map['version'] = 2;
        }

        $current = $map['devices'][$topic] ?? null;
        if (is_array($current) && self::sameEntry($current, $entry)) {
            return ['action' => 'noop', 'backup' => null, 'changed' => false];
        }

        $action = $current === null ? 'create' : 'update';
        $map['devices'][$topic] = $entry;

        $backup = self::persist($path, $map);

        // Verificación: el fichero publicado debe releerse como JSON válido.
        $check = self::load($path);
        if ($check === null || !isset($check['devices'][$topic])) {
            throw new \RuntimeException('el mapa publicado no contiene la entrada esperada');
        }

        return ['action' => $action, 'backup' => $backup, 'changed' => true];
    }

    /**
     * Elimina la entrada de un topic.
     *
     * `$expectedExternalId` evita borrar una entrada que ya pertenece a otro
     * dispositivo (defensa ante movimientos cruzados).
     *
     * @return array{action:string,backup:?string,changed:bool}
     */
    public static function remove(string $path, string $topic, ?string $expectedExternalId = null): array
    {
        $map = self::load($path);
        if ($map === null || !isset($map['devices'][$topic])) {
            return ['action' => 'noop', 'backup' => null, 'changed' => false];
        }
        $current = $map['devices'][$topic];
        if ($expectedExternalId !== null
            && (!is_array($current) || (string) ($current['external_id'] ?? '') !== $expectedExternalId)) {
            return ['action' => 'skipped', 'backup' => null, 'changed' => false];
        }

        unset($map['devices'][$topic]);
        $backup = self::persist($path, $map);

        $check = self::load($path);
        if ($check !== null && isset($check['devices'][$topic])) {
            throw new \RuntimeException('la entrada del mapa no se pudo eliminar');
        }

        return ['action' => 'remove', 'backup' => $backup, 'changed' => true];
    }

    /**
     * F147: alta/actualización de varias entradas con **un solo** backup.
     *
     * @param array<string,array<string,mixed>> $entries topic => entrada
     * @return array{action:string,backup:?string,changed:bool,count:int}
     */
    public static function upsertMany(string $path, array $entries): array
    {
        $map = self::load($path);
        if ($map === null) {
            $map = ['version' => 2, 'devices' => []];
        }
        if (!isset($map['devices']) || !is_array($map['devices'])) {
            $map['devices'] = [];
        }
        if (!isset($map['version'])) {
            $map['version'] = 2;
        }

        $changed = 0;
        foreach ($entries as $topic => $entry) {
            if (!is_string($topic) || $topic === '' || !is_array($entry)) {
                throw new \RuntimeException('entrada de mapa inválida');
            }
            $current = $map['devices'][$topic] ?? null;
            if (is_array($current) && self::sameEntry($current, $entry)) {
                continue;
            }
            $map['devices'][$topic] = $entry;
            $changed++;
        }
        if ($changed === 0) {
            return ['action' => 'noop', 'backup' => null, 'changed' => false, 'count' => 0];
        }

        $backup = self::persist($path, $map);
        $check = self::load($path);
        if ($check === null || !isset($check['devices'])) {
            throw new \RuntimeException('el mapa publicado no se pudo releer');
        }
        foreach (array_keys($entries) as $topic) {
            if (!isset($check['devices'][$topic])) {
                throw new \RuntimeException('el mapa publicado no contiene ' . $topic);
            }
        }
        return ['action' => 'update', 'backup' => $backup, 'changed' => true, 'count' => $changed];
    }

    /**
     * F147: baja de varias entradas con un solo backup.
     *
     * @param array<string,?string> $removals topic => external_id esperado
     * @return array{action:string,backup:?string,changed:bool,count:int,skipped:list<string>}
     */
    public static function removeMany(string $path, array $removals): array
    {
        $map = self::load($path);
        if ($map === null || !isset($map['devices']) || !is_array($map['devices'])) {
            return ['action' => 'noop', 'backup' => null, 'changed' => false, 'count' => 0, 'skipped' => []];
        }

        $changed = 0;
        $skipped = [];
        foreach ($removals as $topic => $expected) {
            if (!isset($map['devices'][$topic])) {
                continue;
            }
            $current = $map['devices'][$topic];
            if ($expected !== null
                && (!is_array($current) || (string) ($current['external_id'] ?? '') !== $expected)
            ) {
                $skipped[] = $topic;
                continue;
            }
            unset($map['devices'][$topic]);
            $changed++;
        }
        if ($changed === 0) {
            return ['action' => 'noop', 'backup' => null, 'changed' => false, 'count' => 0, 'skipped' => $skipped];
        }

        $backup = self::persist($path, $map);
        return ['action' => 'remove', 'backup' => $backup, 'changed' => true, 'count' => $changed, 'skipped' => $skipped];
    }

    /**
     * Copia de seguridad + escritura atómica del mapa completo.
     *
     * @param array<string,mixed> $map
     */
    private static function persist(string $path, array $map): ?string
    {
        $backup = null;
        if (is_file($path)) {
            $backup = $path . '.bak-' . gmdate('Ymd\THis\Z');
            if (!@copy($path, $backup)) {
                throw new \RuntimeException('no se pudo crear la copia de seguridad del mapa: ' . $backup);
            }
        }

        $json = json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new \RuntimeException('no se pudo serializar el mapa');
        }

        $dir = dirname($path);
        if (!is_dir($dir)) {
            throw new \RuntimeException('directorio del mapa inexistente: ' . $dir);
        }
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            throw new \RuntimeException('no se pudo escribir el mapa temporal');
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('no se pudo publicar el mapa');
        }
        @chmod($path, 0640);

        return $backup;
    }

    /** @return array<string,mixed>|null */
    public static function load(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        try {
            $decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException('mapa JSON inválido en ' . $path . ': ' . $e->getMessage());
        }
        return is_array($decoded) ? $decoded : null;
    }

    /** @param array<string,mixed> $entry */
    private static function sameEntry(array $current, array $entry): bool
    {
        $normalize = static function (array $value): string {
            ksort($value);
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        };
        return $normalize($current) === $normalize($entry);
    }
}
