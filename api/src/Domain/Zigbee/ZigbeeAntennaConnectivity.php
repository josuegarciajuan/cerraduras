<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

use App\Support\Config;

/**
 * ZigbeeAntennaConnectivity — F150.
 *
 * Decide, con datos ya persistidos, si una antena está realmente conectada:
 * unidad de ingesta activa, ingress conectado al broker, `bridge/state` de
 * Zigbee2MQTT en `online` y coordinador esperado. Es pura: no lee ficheros, no
 * ejecuta systemctl ni habla con MQTT.
 *
 * Motivos posibles (campo `reason`):
 *   disabled, ingress_stopped, ingress_missing, ingress_stale,
 *   broker_unreachable, bridge_unknown, z2m_offline, coordinator_mismatch, ok.
 */
final class ZigbeeAntennaConnectivity
{
    public const ONLINE = 'online';

    private int $staleSeconds;
    /** Umbral para ingestas antiguas que aún no publican `heartbeat_at`. */
    private int $legacyStaleSeconds;

    public function __construct(?int $staleSeconds = null, ?int $legacyStaleSeconds = null)
    {
        // F150.1: el latido del proceso llega cada 15 s; 45 s da tres latidos de
        // margen. El umbral antiguo (180 s) se conserva para ficheros sin latido.
        $this->staleSeconds = $staleSeconds
            ?? max(15, (int) (Config::get('ZIGBEE_ANTENNA_HEARTBEAT_STALE_SECONDS', '45') ?? 45));
        $this->legacyStaleSeconds = $legacyStaleSeconds
            ?? max(30, (int) (Config::get('ZIGBEE_ANTENNA_STALE_SECONDS', '180') ?? 180));
    }

    /**
     * @param array{
     *   enabled?:bool,
     *   ingress_unit_active?:bool|null,
     *   ingress?:array<string,mixed>|null,
     *   bridge?:array<string,mixed>|null,
     *   expected_coordinator?:?string
     * } $ctx
     * @return array<string,mixed>
     */
    public function evaluate(array $ctx, ?int $now = null): array
    {
        $now = $now ?? time();
        $ingress = is_array($ctx['ingress'] ?? null) ? $ctx['ingress'] : null;
        $bridge = is_array($ctx['bridge'] ?? null) ? $ctx['bridge'] : null;
        $unitActive = $ctx['ingress_unit_active'] ?? null;
        $enabled = (bool) ($ctx['enabled'] ?? true);

        $bridgeState = isset($bridge['state']) ? strtolower((string) $bridge['state']) : null;
        if ($bridgeState === '') {
            $bridgeState = null;
        }
        $permitJoin = isset($bridge['permit_join']) && is_bool($bridge['permit_join'])
            ? $bridge['permit_join']
            : null;

        $payload = [
            'state' => 'unknown',
            'online' => false,
            'reason' => 'bridge_unknown',
            'detail' => 'Sin datos de la antena todavía',
            'enabled' => $enabled,
            'bridge_state' => $bridgeState,
            'z2m_online' => $bridgeState === 'online',
            'permit_join' => $permitJoin,
            'permit_join_end' => $bridge['permit_join_end'] ?? null,
            'coordinator_ieee' => isset($bridge['coordinator_ieee']) ? (string) $bridge['coordinator_ieee'] : null,
            'coordinator_matches' => null,
            'channel' => $bridge['channel'] ?? null,
            'z2m_version' => $bridge['z2m_version'] ?? null,
            'ingress_connected' => (bool) ($ingress['connected'] ?? false),
            'unit_active' => $unitActive,
            'last_seen_at' => null,
            'last_traffic_at' => null,
            'heartbeat_at' => null,
            'heartbeat_age_seconds' => null,
            'traffic_age_seconds' => null,
            'age_seconds' => null,
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
        ];

        $expected = trim((string) ($ctx['expected_coordinator'] ?? ''));
        if ($expected !== '' && ($payload['coordinator_ieee'] ?? null) !== null) {
            $payload['coordinator_matches'] = strcasecmp($expected, (string) $payload['coordinator_ieee']) === 0;
        }

        // Tráfico real (solo informativo): una antena sin dispositivos puede no
        // publicar nada en horas y sigue estando perfectamente conectada.
        $lastTraffic = $this->latest([
            $ingress['last_received_at'] ?? null,
            $bridge['state_at'] ?? null,
        ]);
        $payload['last_seen_at'] = $lastTraffic;
        $payload['last_traffic_at'] = $lastTraffic;
        $payload['traffic_age_seconds'] = $this->ageSeconds($lastTraffic, $now);

        // Salud del proceso: latido si existe; si no, el volcado de estado.
        $heartbeatAt = $ingress['heartbeat_at'] ?? null;
        $processAt = $heartbeatAt ?? ($ingress['updated_at'] ?? null);
        $payload['heartbeat_at'] = $heartbeatAt;
        $payload['heartbeat_age_seconds'] = $this->ageSeconds($processAt, $now);
        $payload['age_seconds'] = $payload['heartbeat_age_seconds'];

        if (!$enabled) {
            return array_merge($payload, [
                'state' => 'disabled',
                'reason' => 'disabled',
                'detail' => 'La antena está deshabilitada',
            ]);
        }
        if ($unitActive === false) {
            return array_merge($payload, [
                'state' => 'ingress_stopped',
                'reason' => 'ingress_stopped',
                'detail' => 'El servicio de ingesta de la antena está parado',
            ]);
        }
        if ($ingress === null) {
            return array_merge($payload, [
                'state' => 'ingress_stale',
                'reason' => 'ingress_missing',
                'detail' => 'La antena no ha reportado estado todavía',
            ]);
        }
        $threshold = $heartbeatAt !== null ? $this->staleSeconds : $this->legacyStaleSeconds;
        $ingressAge = $payload['heartbeat_age_seconds'];
        if ($ingressAge === null || $ingressAge > $threshold) {
            return array_merge($payload, [
                'state' => 'ingress_stale',
                'reason' => 'ingress_stale',
                'detail' => 'El estado de la ingesta está atrasado',
            ]);
        }
        if (!(bool) ($ingress['connected'] ?? false)) {
            return array_merge($payload, [
                'state' => 'disconnected',
                'reason' => 'broker_unreachable',
                'detail' => 'La ingesta no está conectada al broker MQTT',
            ]);
        }
        if ($bridgeState === null) {
            return array_merge($payload, [
                'state' => 'unknown',
                'reason' => 'bridge_unknown',
                'detail' => 'Zigbee2MQTT no ha publicado su estado',
            ]);
        }
        if ($bridgeState !== 'online') {
            return array_merge($payload, [
                'state' => 'z2m_offline',
                'reason' => 'z2m_offline',
                'detail' => 'Zigbee2MQTT está apagado o no responde',
            ]);
        }
        if (($payload['coordinator_matches'] ?? null) === false) {
            return array_merge($payload, [
                'state' => 'coordinator_mismatch',
                'reason' => 'coordinator_mismatch',
                'detail' => 'El coordinador de la antena no es el esperado',
            ]);
        }

        return array_merge($payload, [
            'state' => self::ONLINE,
            'online' => true,
            'reason' => 'ok',
            'detail' => 'Antena conectada',
        ]);
    }

    /** @param list<mixed> $values */
    private function latest(array $values): ?string
    {
        $candidates = [];
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                $candidates[] = $value;
            }
        }
        if ($candidates === []) {
            return null;
        }
        sort($candidates, SORT_STRING);
        return $candidates[count($candidates) - 1];
    }

    private function ageSeconds(?string $iso, int $now): ?int
    {
        if ($iso === null || trim($iso) === '') {
            return null;
        }
        $ts = strtotime(str_replace('T', ' ', rtrim($iso, 'Z')) . ' UTC');
        if ($ts === false) {
            return null;
        }
        return max(0, $now - $ts);
    }
}
