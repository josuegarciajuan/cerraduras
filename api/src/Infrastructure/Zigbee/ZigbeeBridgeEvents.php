<?php
declare(strict_types=1);

namespace App\Infrastructure\Zigbee;

/**
 * ZigbeeBridgeEvents — F153.
 *
 * Lectura del fichero JSONL que escribe el ingreso con los eventos de
 * `bridge/logging` (joined, interview, announce, leave). Es la única fuente que
 * deja constancia de que un dispositivo **salió** de la red: `bridge/devices`
 * solo dice quién está ahora.
 *
 * Solo lee. No abre MQTT, no escribe y no toca Tuya.
 */
final class ZigbeeBridgeEvents
{
    /**
     * Todos los eventos del fichero, en orden de llegada.
     *
     * @return list<array{type:string,ieee:string,friendly_name:string,status:?string,ms:int,at:string}>
     */
    public static function read(string $absolutePath): array
    {
        if ($absolutePath === '' || !is_file($absolutePath)) {
            return [];
        }
        $raw = @file_get_contents($absolutePath);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $out = [];
        foreach (explode("\n", $raw) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] !== '{') {
                continue;
            }
            $decoded = json_decode($line, true);
            if (!is_array($decoded)) {
                continue;
            }
            $ieee = strtolower((string) ($decoded['ieee'] ?? ''));
            if ($ieee === '') {
                continue;
            }
            $out[] = [
                'type' => (string) ($decoded['type'] ?? ''),
                'ieee' => $ieee,
                'friendly_name' => (string) ($decoded['friendly_name'] ?? ''),
                'status' => isset($decoded['status']) ? (string) $decoded['status'] : null,
                'ms' => (int) ($decoded['ms'] ?? 0),
                'at' => (string) ($decoded['at'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * Última salida de red por IEEE desde `sinceMs`.
     *
     * @return array<string,array{ms:int,at:string}>  ieee => última salida
     */
    public static function leaves(string $absolutePath, int $sinceMs = 0): array
    {
        $out = [];
        foreach (self::read($absolutePath) as $event) {
            if ($event['type'] !== 'device_leave') {
                continue;
            }
            if ($event['ms'] < $sinceMs) {
                continue;
            }
            if (!isset($out[$event['ieee']]) || $out[$event['ieee']]['ms'] < $event['ms']) {
                $out[$event['ieee']] = ['ms' => $event['ms'], 'at' => $event['at']];
            }
        }
        return $out;
    }

    /**
     * Uniones/entrevistas/anuncios por IEEE desde `sinceMs` (lo que el motor de
     * transferencias ya venía usando, ahora con la salida incluida).
     *
     * @return array<string,string>  ieee => instante ISO de la última
     */
    public static function joins(string $absolutePath, int $sinceMs = 0): array
    {
        $out = [];
        foreach (self::read($absolutePath) as $event) {
            if ($event['ms'] < $sinceMs) {
                continue;
            }
            $isJoin = $event['type'] === 'device_joined'
                || $event['type'] === 'device_announce'
                || ($event['type'] === 'device_interview'
                    && in_array(strtolower((string) $event['status']), ['successful', 'started'], true));
            if ($isJoin) {
                $out[$event['ieee']] = $event['at'];
            }
        }
        return $out;
    }
}
