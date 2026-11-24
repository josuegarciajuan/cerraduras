<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

/**
 * ZigbeePackTransferPlanner — F147.
 *
 * Decide, para cada dispositivo Zigbee de un pack, qué hacer al moverlo a una
 * antena: adoptar, esperar a que aparezca, saltar (ya está) o fallar. Es pura:
 * recibe la lista de dispositivos del pack, la lista de `bridge/devices` de la
 * antena destino y el mapa destino; no habla con MQTT, BD ni ficheros.
 */
final class ZigbeePackTransferPlanner
{
    public const SKIP = 'skip';
    public const ADOPT = 'adopt';
    public const WAIT = 'wait';
    public const ERROR = 'error';

    /**
     * @param list<array{id:int,ieee:string,kind:string,friendly_name?:?string,antenna_id?:?int,expected_identity?:?array,radar_model?:?string,radar_profile?:?string}> $devices
     * @param list<array<string,mixed>> $bridgeDevices
     * @param array<string,string> $targetMapTopics topic => external_id
     * @return list<array<string,mixed>>
     */
    public static function plan(
        string $packCode,
        int $targetAntennaId,
        array $devices,
        array $bridgeDevices,
        array $targetMapTopics = [],
        string $topicPrefix = 'zigbee2mqtt'
    ): array {
        $byIeee = [];
        $byFriendly = [];
        foreach ($bridgeDevices as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $ieee = strtolower((string) ($entry['ieee_address'] ?? ''));
            if ($ieee === '') {
                continue;
            }
            $byIeee[$ieee] = $entry;
            $friendly = (string) ($entry['friendly_name'] ?? '');
            if ($friendly !== '') {
                $byFriendly[$friendly] = $ieee;
            }
        }

        $kindCounters = [];
        $out = [];
        foreach ($devices as $device) {
            $ieee = strtolower(trim((string) ($device['ieee'] ?? '')));
            $kind = strtoupper((string) ($device['kind'] ?? ''));
            $kindCounters[$kind] = ($kindCounters[$kind] ?? 0) + 1;
            $index = $kindCounters[$kind];

            $stored = isset($device['friendly_name']) && is_string($device['friendly_name'])
                ? trim($device['friendly_name']) : '';
            $desired = $stored !== ''
                ? $stored
                : ZigbeeAntennaNaming::friendlyForKind($packCode, $kind, $index);
            $desired = trim($desired);
            $topic = ZigbeeAntennaNaming::topic($desired, $topicPrefix);

            $plan = [
                'device_id' => (int) ($device['id'] ?? 0),
                'ieee' => $ieee,
                'kind' => $kind,
                'desired_friendly' => $desired,
                // F147.1: el modelo del radar viaja con el plan para que la
                // antena destino lo escriba en su mapa al adoptar.
                'radar_model' => isset($device['radar_model']) && is_string($device['radar_model'])
                    && trim($device['radar_model']) !== '' ? trim($device['radar_model']) : null,
                'radar_profile' => isset($device['radar_profile']) && is_string($device['radar_profile'])
                    && trim($device['radar_profile']) !== '' ? trim($device['radar_profile']) : null,
                'metadata_status' => self::WAIT,
                'error_code' => null,
                'error_message' => null,
            ];

            $bridge = $byIeee[$ieee] ?? null;
            $currentFriendly = is_array($bridge) ? (string) ($bridge['friendly_name'] ?? '') : null;
            $plan['current_friendly'] = $currentFriendly;
            if (is_array($bridge)) {
                $plan['bridge_identity'] = [
                    'manufacturer' => $bridge['manufacturer'] ?? null,
                    'model_id' => $bridge['model_id'] ?? null,
                    'software_build_id' => $bridge['software_build_id'] ?? null,
                ];
            }

            if ((int) ($device['antenna_id'] ?? 0) === $targetAntennaId
                && $currentFriendly !== null
                && $currentFriendly === $desired
            ) {
                $plan['status'] = self::SKIP;
                $out[] = $plan;
                continue;
            }

            if (!is_array($bridge)) {
                $plan['status'] = self::WAIT;
                $plan['metadata_status'] = self::WAIT;
                $out[] = $plan;
                continue;
            }

            if (($bridge['interview_completed'] ?? false) !== true) {
                $plan['status'] = self::WAIT;
                $plan['error_code'] = 'interview_incomplete';
                $plan['error_message'] = 'el dispositivo apareció pero aún no completó la entrevista';
                $out[] = $plan;
                continue;
            }

            $expected = $device['expected_identity'] ?? null;
            if (is_array($expected)) {
                $man = trim((string) ($expected['manufacturer'] ?? ''));
                $model = trim((string) ($expected['model_id'] ?? ''));
                $bMan = trim((string) ($bridge['manufacturer'] ?? ''));
                $bModel = trim((string) ($bridge['model_id'] ?? ''));
                if (($man !== '' && $bMan !== '' && $man !== $bMan)
                    || ($model !== '' && $bModel !== '' && $model !== $bModel)
                ) {
                    $plan['status'] = self::ERROR;
                    $plan['error_code'] = 'identity_mismatch';
                    $plan['error_message'] = 'la identidad del dispositivo no coincide con la guardada';
                    $out[] = $plan;
                    continue;
                }
            }

            if (isset($targetMapTopics[$topic]) && strtolower((string) $targetMapTopics[$topic]) !== $ieee) {
                $plan['status'] = self::ERROR;
                $plan['error_code'] = 'name_in_use';
                $plan['error_message'] = 'el nombre ' . $desired . ' ya está asignado a otro dispositivo en la antena destino';
                $out[] = $plan;
                continue;
            }
            if (isset($byFriendly[$desired]) && strtolower($byFriendly[$desired]) !== $ieee) {
                $plan['status'] = self::ERROR;
                $plan['error_code'] = 'name_in_use';
                $plan['error_message'] = 'el nombre ' . $desired . ' ya lo usa otro dispositivo en la antena destino';
                $out[] = $plan;
                continue;
            }

            $plan['status'] = self::ADOPT;
            $out[] = $plan;
        }

        return $out;
    }
}
