<?php
declare(strict_types=1);

namespace App\Infrastructure\Sensors;

use PDO;

/**
 * RoomRadarResolver — F181.
 *
 * Fuente única de «qué radares tiene esta sala». Antes cada consumidor elegía
 * uno con su propio criterio (menor id, mayor id, sin orden), lo que con dos
 * radares hacía que el motor y el panel pudieran mirar dispositivos distintos.
 *
 * Reglas:
 *  - solo dispositivos PRESENCE del pack de la sala;
 *  - se excluyen los de banco (`meta.staging = true`) y los deshabilitados
 *    (`meta.presence_source = disabled`);
 *  - orden estable por id, y como máximo dos radares activos;
 *  - la etiqueta visible sale de `meta.radar_label` o «Radar N».
 *
 * La resolución es de solo lectura.
 */
final class RoomRadarResolver
{
    public const MAX_RADARS = 2;

    /** @var array<int,list<array<string,mixed>>> */
    private array $cache = [];

    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string,mixed>> */
    public function forRoom(int $roomId): array
    {
        if (array_key_exists($roomId, $this->cache)) {
            return $this->cache[$roomId];
        }
        $stmt = $this->pdo->prepare(
            "SELECT d.id, d.kind, d.external_id, d.label, d.transport, d.meta_json,
                    d.last_seen_at, d.battery_pct
               FROM devices d
               JOIN rooms r ON r.pack_id = d.pack_id
              WHERE r.id = :room
                AND d.kind = 'PRESENCE'
              ORDER BY d.id"
        );
        $stmt->execute([':room' => $roomId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];
            $transport = strtoupper((string) ($row['transport'] ?? ''));
            // Un radar retirado o de otro transporte no gobierna la sala.
            if ($transport !== '' && $transport !== 'ZIGBEE2MQTT') {
                continue;
            }
            if (filter_var($meta['staging'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }
            if (strtolower((string) ($meta['presence_source'] ?? '')) === 'disabled') {
                continue;
            }
            $lastSeen = $row['last_seen_at'] !== null ? (string) $row['last_seen_at'] : null;
            $lastSeenTs = $lastSeen !== null ? strtotime($lastSeen . ' UTC') : false;
            $age = $lastSeenTs !== false ? max(0, time() - $lastSeenTs) : null;
            $health = DeviceHealth::classify(true, $age !== null && $age <= \App\Domain\Sensors\RadarFreshness::staleSeconds(), 'PRESENCE', $age);
            $out[] = [
                'id' => (int) $row['id'],
                'kind' => (string) $row['kind'],
                'external_id' => (string) $row['external_id'],
                'label' => (string) ($row['label'] ?? ''),
                'transport' => $transport,
                'last_seen_at' => $lastSeen,
                'last_seen_age_seconds' => $age,
                'fresh' => $age !== null && $age <= \App\Domain\Sensors\RadarFreshness::staleSeconds(),
                'health' => $health['state'],
                'health_label' => $health['label'],
                'health_tone' => $health['tone'],
                'health_detail' => $health['detail'],
                'expects_periodic_push' => $health['expects_periodic_push'],
                'battery_pct' => $row['battery_pct'] !== null ? (int) $row['battery_pct'] : null,
                'model' => (string) ($meta['model'] ?? ''),
                'lqi' => $meta['lqi'] ?? null,
                'door_polarity' => strtolower((string) ($meta['door_polarity'] ?? 'normal')),
                'switch_state' => strtoupper((string) ($meta['switch_state'] ?? 'UNKNOWN')),
                'switch_state_at' => $meta['switch_state_at'] ?? null,
                'calibration' => is_array($meta['calibration'] ?? null) ? $meta['calibration'] : null,
                'meta' => $meta,
            ];
        }
        if (count($out) > self::MAX_RADARS) {
            $out = array_slice($out, 0, self::MAX_RADARS);
        }
        foreach ($out as $index => &$device) {
            $device['radar_number'] = $index + 1;
            $device['radar_label'] = $this->labelFor($device, $index + 1);
        }
        unset($device);

        return $this->cache[$roomId] = $out;
    }

    /**
     * Radares que gobiernan la ocupación. En salas sin lista de multi-radar
     * (`RADAR_MULTI_ENABLED=false`) se conserva el comportamiento anterior: el
     * primero de la lista.
     *
     * @return list<array<string,mixed>>
     */
    public function activeForRoom(int $roomId): array
    {
        $devices = $this->forRoom($roomId);
        if (!$this->multiEnabled()) {
            return $devices === [] ? [] : [$devices[0]];
        }
        return $devices;
    }

    public function isMulti(int $roomId): bool
    {
        return $this->multiEnabled() && count($this->forRoom($roomId)) >= 2;
    }

    /** @return array<string,mixed>|null */
    public function findForRoom(int $roomId, ?int $deviceId): ?array
    {
        $devices = $this->forRoom($roomId);
        if ($devices === []) {
            return null;
        }
        if ($deviceId === null || $deviceId <= 0) {
            return $devices[0];
        }
        foreach ($devices as $device) {
            if ((int) $device['id'] === $deviceId) {
                return $device;
            }
        }
        return null;
    }

    public function belongsToRoom(int $roomId, int $deviceId): bool
    {
        return $this->findForRoom($roomId, $deviceId) !== null;
    }

    private function multiEnabled(): bool
    {
        $raw = \App\Support\Config::get('RADAR_MULTI_ENABLED');
        if ($raw === null || $raw === '') {
            return true;
        }
        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /** @param array<string,mixed> $device */
    private function labelFor(array $device, int $number): string
    {
        $meta = is_array($device['meta'] ?? null) ? $device['meta'] : [];
        $explicit = trim((string) ($meta['radar_label'] ?? ''));
        if ($explicit !== '') {
            return $explicit;
        }
        return 'Radar ' . $number;
    }
}
