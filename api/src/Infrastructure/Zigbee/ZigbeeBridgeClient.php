<?php
declare(strict_types=1);

namespace App\Infrastructure\Zigbee;

use App\Domain\Zigbee\ZigbeeAntenna;
use App\Support\Config;
use RuntimeException;

/**
 * ZigbeeBridgeClient — F147.
 *
 * Cliente mínimo de Zigbee2MQTT sobre los helpers Node existentes. No abre
 * conexiones propias ni inventa un protocolo: usa `read-next.js` (lectura de un
 * topic retenido) y `publish-request.js` (permit_join/rename/remove), con el
 * entorno del broker de la antena.
 *
 * No escribe en BD ni en el mapa. No toca Tuya.
 */
final class ZigbeeBridgeClient
{
    private string $apiDir;

    public function __construct(?string $apiDir = null)
    {
        $this->apiDir = rtrim($apiDir ?? dirname(__DIR__, 3), '/');
    }

    /**
     * Estado de Zigbee2MQTT publicado por el propio bridge (`bridge/state`).
     * Es un mensaje retenido y su last-will lo pone en `offline` cuando el
     * proceso cae, así que sirve para saber si está realmente encendido.
     *
     * @return array{state:?string,permit_join:?bool,coordinator_ieee:?string,z2m_version:?string,raw:array<string,mixed>}
     */
    public function bridgeSnapshot(ZigbeeAntenna $antenna): array
    {
        $state = $this->readPayload($antenna, $this->topic($antenna, 'bridge/state'));
        $stateValue = is_array($state) ? ($state['state'] ?? null) : (is_string($state) ? $state : null);
        $info = [];
        try {
            $info = $this->info($antenna);
        } catch (\Throwable) {
            // Sin `bridge/info` seguimos sabiendo si está online/offline.
        }
        return [
            'state' => is_string($stateValue) ? strtolower(trim($stateValue)) : null,
            'permit_join' => isset($info['permit_join']) && is_bool($info['permit_join'])
                ? $info['permit_join'] : null,
            'coordinator_ieee' => isset($info['coordinator']['ieee_address'])
                ? strtolower((string) $info['coordinator']['ieee_address']) : null,
            'z2m_version' => isset($info['version']) ? (string) $info['version'] : null,
            'raw' => $info,
        ];
    }

    /**
     * @return array<string,mixed> payload de `bridge/info`
     */
    public function info(ZigbeeAntenna $antenna): array
    {
        $payload = $this->readPayload($antenna, $this->topic($antenna, 'bridge/info'));
        return is_array($payload) ? $payload : [];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function devices(ZigbeeAntenna $antenna): array
    {
        $payload = $this->readPayload($antenna, $this->topic($antenna, 'bridge/devices'));
        if (!is_array($payload)) {
            return [];
        }
        $out = [];
        foreach ($payload as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            // El coordinador no es un dispositivo del pack; `bridge/info` ya lo
            // expone. Evita ruido en listados y sondas.
            if (strcasecmp((string) ($entry['type'] ?? ''), 'Coordinator') === 0) {
                continue;
            }
            $out[] = $entry;
        }
        return $out;
    }

    /**
     * @return array{ok:bool,raw:string}
     */
    public function permitJoin(ZigbeeAntenna $antenna, int $seconds): array
    {
        $seconds = max(0, min(254, $seconds));
        // Z2M 2.x solo acepta `time`; 1.x usaba `value` + `time`. Enviar ambos a
        // 2.x puede rechazar la petición, y sin ventana no hay emparejamiento.
        $major = (int) explode('.', ltrim((string) $antenna->z2mVersion, 'vV'))[0];
        $payload = ['time' => $seconds];
        if ($major < 2) {
            $payload['value'] = $seconds > 0;
        }
        return $this->request($antenna, 'permit_join', $payload, 18);
    }

    /**
     * @return array{ok:bool,already_in_use:bool,raw:string}
     */
    public function rename(ZigbeeAntenna $antenna, string $from, string $to): array
    {
        $res = $this->request($antenna, 'device/rename', ['from' => $from, 'to' => $to], 18);
        return $res + ['already_in_use' => str_contains($res['raw'], 'already in use')];
    }

    public function remove(ZigbeeAntenna $antenna, string $idOrFriendly, bool $force = false): bool
    {
        $payload = ['id' => $idOrFriendly];
        if ($force) {
            // El dispositivo ya vive en otra red: `force` borra su registro sin
            // pedirle que abandone (lo normal fallaría).
            $payload['force'] = true;
        }
        $res = $this->request($antenna, 'device/remove', $payload, 18);
        return $res['ok'];
    }

    /**
     * Publica `bridge/request/permit_join` y devuelve también si `bridge/info`
     * confirma el nuevo estado. La respuesta del request no basta: se comprueba
     * la ventana real con una lectura del mensaje retenido.
     *
     * @return array{ok:bool,raw:string,confirmed:?bool}
     */
    public function setPermitJoin(ZigbeeAntenna $antenna, int $seconds): array
    {
        $res = $this->permitJoin($antenna, $seconds);
        $confirmed = null;
        if ($res['ok']) {
            try {
                $info = $this->info($antenna);
                if (isset($info['permit_join']) && is_bool($info['permit_join'])) {
                    $confirmed = $info['permit_join'];
                }
            } catch (\Throwable) {
                $confirmed = null;
            }
        }
        return $res + ['confirmed' => $confirmed];
    }

    /**
     * @return array<string,string>
     */
    public function envFor(ZigbeeAntenna $antenna): array
    {
        $password = $antenna->passwordFile;
        if ($password !== '' && $password[0] !== '/') {
            $password = $this->apiDir . '/' . ltrim($password, '/');
        }
        return [
            'ZIGBEE_MQTT_HOST' => $antenna->mqttHost,
            'ZIGBEE_MQTT_PORT' => (string) $antenna->mqttPort,
            'ZIGBEE_MQTT_USERNAME' => $antenna->mqttUsername,
            'ZIGBEE_MQTT_PASSWORD_FILE' => $password,
            'ZIGBEE_MQTT_TOPIC_PREFIX' => $antenna->topicPrefix,
        ];
    }

    private function topic(ZigbeeAntenna $antenna, string $suffix): string
    {
        return rtrim($antenna->topicPrefix, '/') . '/' . ltrim($suffix, '/');
    }

    /** @return mixed */
    private function readPayload(ZigbeeAntenna $antenna, string $topic)
    {
        $node = (string) (Config::get('ZIGBEE_NODE_BIN', 'node') ?? 'node');
        $helper = $this->apiDir . '/bin/zigbee-ingress/read-next.js';
        $res = $this->run([$node, $helper, $topic, '8'], $this->envFor($antenna), 12);
        if ($res['code'] !== 0) {
            throw new RuntimeException('zigbee_broker_unreachable');
        }
        $decoded = json_decode(trim($res['stdout']), true);
        if (!is_array($decoded)) {
            throw new RuntimeException('zigbee_broker_invalid_payload');
        }
        return $decoded['payload'] ?? $decoded;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{ok:bool,raw:string}
     */
    private function request(ZigbeeAntenna $antenna, string $action, array $payload, int $timeout): array
    {
        $node = (string) (Config::get('ZIGBEE_NODE_BIN', 'node') ?? 'node');
        $helper = $this->apiDir . '/bin/zigbee-ingress/publish-request.js';
        $res = $this->run(
            [$node, $helper, $action, json_encode($payload), (string) $timeout],
            $this->envFor($antenna),
            $timeout + 4
        );
        $raw = trim($res['stdout'] !== '' ? $res['stdout'] : $res['stderr']);
        return ['ok' => $res['code'] === 0, 'raw' => $raw];
    }

    /**
     * @param list<string> $command
     * @param array<string,string> $overrides
     * @return array{code:int,stdout:string,stderr:string}
     */
    private function run(array $command, array $overrides, int $timeoutSeconds): array
    {
        $env = getenv();
        if (!is_array($env)) {
            $env = [];
        }
        if (!isset($env['PATH']) || $env['PATH'] === '') {
            $env['PATH'] = '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin';
        }
        $env = array_merge($env, $overrides);

        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->apiDir,
            $env
        );
        if (!is_resource($process)) {
            throw new RuntimeException('zigbee_helper_spawn_failed');
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $deadline = microtime(true) + $timeoutSeconds;
        $exitCode = null;
        while (microtime(true) < $deadline) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exitCode = (int) ($status['exitcode'] ?? -1);
                break;
            }
            usleep(50000);
        }
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        if ($exitCode === null) {
            proc_terminate($process, 9);
            proc_close($process);
            return ['code' => 124, 'stdout' => $stdout, 'stderr' => $stderr !== '' ? $stderr : 'timeout'];
        }
        proc_close($process);
        return ['code' => $exitCode, 'stdout' => $stdout, 'stderr' => $stderr];
    }
}
