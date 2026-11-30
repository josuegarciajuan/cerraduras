<?php
declare(strict_types=1);

namespace App\Domain\Rooms;

use App\Domain\Devices\Device;
use App\Domain\Devices\DeviceLivenessService;
use App\Domain\Sensors\RadarFreshness;

/**
 * RoomPackComponents — F182.
 *
 * Pure resolver that turns the devices of a pack into the six components shown
 * in `/panel → Habitaciones`:
 *
 *   esp · qr · lock · door_sensor · light_sensor · presence_radar
 *
 * It performs no network I/O: liveness comes from the persisted signals
 * (`DeviceLivenessService`) and the integration status computed by
 * `DeviceIntegrationStatusService`. Two decisions are deliberate:
 *
 *  - the QR reader and the lock are physically part of the ESP32; when the
 *    chip is alive but a satellite has no fresh signal the component is
 *    `warning` with `inherited_from_esp`, not `error`;
 *  - a quiet battery door is NOT degraded (F91/RF-144.6): only a missing
 *    mapping or the absence of any signal marks it.
 */
final class RoomPackComponents
{
    public const STATE_OK      = 'ok';
    public const STATE_WARNING = 'warning';
    public const STATE_ERROR   = 'error';
    public const STATE_MISSING = 'missing';

    private const SEVERITY = [
        self::STATE_MISSING => 0,
        self::STATE_OK      => 1,
        self::STATE_WARNING => 2,
        self::STATE_ERROR   => 3,
    ];

    private DeviceLivenessService $liveness;

    public function __construct(?DeviceLivenessService $liveness = null)
    {
        $this->liveness = $liveness ?? new DeviceLivenessService();
    }

    /**
     * @param list<array<string,mixed>> $devices Rows of one pack. Keys used:
     *        id, kind, external_id, label, transport, last_seen_at,
     *        online_state, online_probed_at, meta_json|meta, integration_status,
     *        firmware_variant, firmware_version.
     * @param array{now?:int,pack_code?:?string,probe_ttl?:int,push_ttl?:int,presence_stale?:int} $options
     * @return array{components:array<string,array<string,mixed>>,summary:array<string,int>}
     */
    public function forDevices(array $devices, array $options = []): array
    {
        $now = (int) ($options['now'] ?? time());
        $packCode = $options['pack_code'] ?? null;
        $probeTtl = (int) ($options['probe_ttl'] ?? 600);
        $pushTtl  = (int) ($options['push_ttl'] ?? 600);
        $presenceStale = (int) ($options['presence_stale'] ?? 300);

        $byKind = [];
        foreach ($devices as $device) {
            $kind = strtoupper((string) ($device['kind'] ?? ''));
            if ($kind === '') {
                continue;
            }
            $byKind[$kind][] = $device;
        }
        foreach ($byKind as &$list) {
            usort($list, static fn(array $a, array $b): int => ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0)));
        }
        unset($list);

        $esp = $this->single($byKind[Device::KIND_RPI][0] ?? null, $now, $probeTtl, $pushTtl, $presenceStale, $packCode);

        $qr   = $this->satellite($byKind[Device::KIND_SCANNER][0] ?? null, $esp, $now, $probeTtl, $pushTtl, $presenceStale);
        $lock = $this->satellite($byKind[Device::KIND_LOCK][0] ?? null, $esp, $now, $probeTtl, $pushTtl, $presenceStale);

        $door = $this->single($byKind[Device::KIND_PROXIMITY][0] ?? null, $now, $probeTtl, $pushTtl, $presenceStale, $packCode);

        $light = $this->light($byKind[Device::KIND_SWITCH][0] ?? null, $now, $probeTtl, $pushTtl, $presenceStale);

        $radars = $byKind[Device::KIND_PRESENCE] ?? [];
        $radar = $this->radars($radars, $now, $probeTtl, $pushTtl, $presenceStale);

        $components = [
            'esp'             => $esp,
            'qr'              => $qr,
            'lock'            => $lock,
            'door_sensor'     => $door,
            'light_sensor'    => $light,
            'presence_radar'  => $radar,
        ];

        $summary = [
            self::STATE_OK => 0,
            self::STATE_WARNING => 0,
            self::STATE_ERROR => 0,
            self::STATE_MISSING => 0,
        ];
        foreach ($components as $component) {
            $state = (string) ($component['state'] ?? self::STATE_MISSING);
            if (!array_key_exists($state, $summary)) {
                $state = self::STATE_WARNING;
            }
            $summary[$state]++;
        }

        return ['components' => $components, 'summary' => $summary];
    }

    /**
     * F183: el radar se evalúa con su salud viva (`radar_status`), no con
     * `devices.last_seen_at`. `last_seen_at` solo avanza con evidencia
     * material; una república cacheada mantiene el sensor vivo sin tocarlo.
     *
     * @param list<array<string,mixed>> $radars
     */
    private function radars(array $radars, int $now, int $probeTtl, int $pushTtl, int $presenceStale): array
    {
        if ($radars === []) {
            return $this->missing('not_installed');
        }
        $items = [];
        $worst = null;
        foreach ($radars as $radar) {
            $component = is_array($radar['radar_status'] ?? null)
                ? $this->radarFromStatus($radar, $radar['radar_status'])
                : $this->single($radar, $now, $probeTtl, $pushTtl, $presenceStale, null);
            $items[] = [
                'device_id'      => (int) ($radar['id'] ?? 0),
                'label'          => isset($radar['label']) ? (string) $radar['label'] : null,
                'model'          => $this->modelOf($radar),
                'state'            => $component['state'],
                'reason'           => $component['reason'],
                'presence'         => $component['presence'] ?? null,
                'connectivity'     => $component['connectivity'] ?? null,
                'telemetry_health' => $component['telemetry_health'] ?? null,
                'last_signal_at'   => $component['last_signal_at'],
                'age_seconds'    => $component['age_seconds'],
            ];
            if ($worst === null || $this->severity($component['state']) > $this->severity($worst['state'])) {
                $worst = $component;
            }
        }
        $worst = $worst ?? $this->missing('not_installed');
        $worst['count'] = count($radars);
        $worst['radars'] = $items;
        if (count($radars) > 1) {
            // Una sala puede tener dos radares: la presencia se fusiona como en
            // RoomRadarFusion (cualquier PRESENT ocupa, todos ABSENT vacían).
            $worst['presence'] = $this->fusePresence($items);
            $worst['connectivity'] = $this->fuseConnectivity($items);
            $worst['telemetry_health'] = $this->worstTelemetry($items);
            $worst['detail'] = trim(($worst['detail'] ?? '') . ' · ' . count($radars) . ' radares');
        }
        return $worst;
    }

    /**
     * Convierte el estado vivo del radar (F183) en el mismo bloque de
     * componente que el resto de la tira.
     *
     * @param array<string,mixed> $device
     * @param array<string,mixed> $status
     * @return array<string,mixed>
     */
    private function radarFromStatus(array $device, array $status): array
    {
        $meta = $this->metaOf($device);
        $state = (string) ($status['state'] ?? self::STATE_WARNING);
        if (!in_array($state, [self::STATE_OK, self::STATE_WARNING, self::STATE_ERROR], true)) {
            $state = self::STATE_WARNING;
        }
        $receivedAt = isset($status['last_received_at']) && is_string($status['last_received_at'])
            ? $status['last_received_at']
            : null;
        $age = $status['age_seconds'] ?? null;

        return [
            'installed'        => true,
            'state'            => $state,
            'reason'           => $status['reason'] ?? null,
            'device_id'        => (int) ($device['id'] ?? 0),
            'label'            => isset($device['label']) ? (string) $device['label'] : null,
            'last_signal_at'   => $receivedAt,
            'age_seconds'      => is_numeric($age) ? (int) $age : null,
            'liveness'         => $state === self::STATE_OK ? 'online' : 'unknown',
            'presence'         => (string) ($status['presence'] ?? 'unknown'),
            'connectivity'     => (string) ($status['connectivity'] ?? 'unknown'),
            'telemetry_health' => (string) ($status['telemetry_health'] ?? 'unavailable'),
            'source'           => (string) ($status['source'] ?? 'none'),
            'detail'           => $this->detailOf($device, $meta),
        ];
    }

    /**
     * @param list<array<string,mixed>> $items
     */
    private function fusePresence(array $items): string
    {
        $values = [];
        foreach ($items as $item) {
            $values[] = (string) ($item['presence'] ?? 'unknown');
        }
        if (in_array('present', $values, true)) {
            return 'present';
        }
        if ($values !== [] && count(array_unique($values)) === 1 && $values[0] === 'absent') {
            return 'absent';
        }
        return 'unknown';
    }

    /**
     * @param list<array<string,mixed>> $items
     */
    private function fuseConnectivity(array $items): string
    {
        $values = [];
        foreach ($items as $item) {
            $values[] = (string) ($item['connectivity'] ?? 'unknown');
        }
        if (in_array('offline', $values, true)) {
            return 'offline';
        }
        if ($values !== [] && count(array_unique($values)) === 1 && $values[0] === 'online') {
            return 'online';
        }
        return 'unknown';
    }

    /**
     * @param list<array<string,mixed>> $items
     */
    private function worstTelemetry(array $items): string
    {
        $rank = ['ok' => 0, 'stale' => 1, 'unavailable' => 2];
        $worst = 'ok';
        foreach ($items as $item) {
            $value = (string) ($item['telemetry_health'] ?? 'unavailable');
            if (!isset($rank[$value])) {
                $value = 'unavailable';
            }
            if ($rank[$value] > $rank[$worst]) {
                $worst = $value;
            }
        }
        return $worst;
    }

    private function light(?array $device, int $now, int $probeTtl, int $pushTtl, int $presenceStale): array
    {
        $component = $this->single($device, $now, $probeTtl, $pushTtl, $presenceStale, null);
        if ($component['state'] === self::STATE_MISSING || $device === null) {
            return $component;
        }
        $meta = $this->metaOf($device);
        $value = isset($meta['switch_state']) && is_string($meta['switch_state'])
            ? strtoupper($meta['switch_state'])
            : null;
        $component['value'] = $value;

        if (!empty($meta['switch_unreachable']) && $component['state'] === self::STATE_OK) {
            $component['state'] = self::STATE_WARNING;
            $component['reason'] = 'no_state_confirmation';
            if (isset($meta['last_error']) && is_string($meta['last_error']) && $meta['last_error'] !== '') {
                $component['detail'] = trim('último error: ' . $meta['last_error']);
            }
        } elseif ($component['state'] === self::STATE_OK && $value !== null) {
            $component['detail'] = trim('estado: ' . $value);
        }
        return $component;
    }

    /**
     * QR reader and lock: they are part of the same ESP32 when the transport is
     * not Zigbee. Their own silence never escalates to `error` while the chip
     * is alive.
     */
    private function satellite(?array $device, array $esp, int $now, int $probeTtl, int $pushTtl, int $presenceStale): array
    {
        $own = $this->single($device, $now, $probeTtl, $pushTtl, $presenceStale, null);
        if ($own['state'] === self::STATE_MISSING || $device === null) {
            return $own;
        }
        if ($own['state'] === self::STATE_OK) {
            return $own;
        }
        if (($esp['state'] ?? null) === self::STATE_OK) {
            $own['state'] = self::STATE_WARNING;
            $own['reason'] = 'inherited_from_esp';
            return $own;
        }
        if (($esp['state'] ?? null) === self::STATE_MISSING) {
            return $own;
        }
        $own['state'] = (string) $esp['state'];
        $own['reason'] = 'esp_' . (string) ($esp['state'] ?? 'unknown');
        return $own;
    }

    private function single(
        ?array $device,
        int $now,
        int $probeTtl,
        int $pushTtl,
        int $presenceStale,
        ?string $packCode
    ): array {
        if ($device === null) {
            return $this->missing('not_installed');
        }
        $meta = $this->metaOf($device);
        $row = [
            'kind'               => (string) ($device['kind'] ?? ''),
            'transport'          => $device['transport'] ?? null,
            'last_seen_at'       => $device['last_seen_at'] ?? null,
            'online_state'       => $device['online_state'] ?? null,
            'online_probed_at'   => $device['online_probed_at'] ?? null,
            'meta'               => $meta,
            'integration_status' => is_array($device['integration_status'] ?? null)
                ? $device['integration_status']
                : null,
        ];
        $liveness = $this->liveness->resolve($row, $now, $probeTtl, $pushTtl, $presenceStale);
        [$state, $reason] = $this->fromLiveness($liveness);

        $component = [
            'installed'      => true,
            'state'          => $state,
            'reason'         => $reason,
            'device_id'      => (int) ($device['id'] ?? 0),
            'label'          => isset($device['label']) ? (string) $device['label'] : null,
            'last_signal_at' => $device['last_seen_at'] ?? null,
            'age_seconds'    => RadarFreshness::ageSeconds(
                isset($device['last_seen_at']) ? (string) $device['last_seen_at'] : null,
                $now
            ),
            'liveness'       => $liveness['state'],
            'detail'         => $this->detailOf($device, $meta),
        ];

        // F144: the pack declared in the firmware is informational, but a
        // mismatch is worth surfacing in the tooltip. It never hides a real
        // offline state.
        if ((string) ($device['kind'] ?? '') === Device::KIND_RPI
            && is_string($packCode) && $packCode !== ''
            && isset($meta['installation_pack']) && is_string($meta['installation_pack'])
            && $meta['installation_pack'] !== ''
            && strcasecmp($meta['installation_pack'], $packCode) !== 0
        ) {
            if ($component['state'] === self::STATE_OK) {
                $component['state'] = self::STATE_WARNING;
                $component['reason'] = 'installation_pack_mismatch';
            } elseif ($component['reason'] === null) {
                $component['reason'] = 'installation_pack_mismatch';
            }
            $component['detail'] = trim(
                ($component['detail'] !== '' ? $component['detail'] . ' · ' : '')
                . 'pack grabado ' . $meta['installation_pack']
            );
        }

        return $component;
    }

    /** @param array{state:string,online:?bool,source:string,reason:?string} $liveness */
    private function fromLiveness(array $liveness): array
    {
        $state = (string) ($liveness['state'] ?? 'unknown');
        $reason = $liveness['reason'] ?? null;
        if ($state === 'online') {
            return [self::STATE_OK, null];
        }
        if ($state === 'offline') {
            return [self::STATE_ERROR, is_string($reason) && $reason !== '' ? $reason : 'offline'];
        }
        if ($state === 'retired') {
            return [self::STATE_MISSING, 'retired'];
        }
        // unknown: configured but without a trustworthy signal.
        return [self::STATE_WARNING, is_string($reason) && $reason !== '' ? $reason : 'no_signal'];
    }

    /** @return array<string,mixed> */
    private function missing(string $reason): array
    {
        return [
            'installed'      => false,
            'state'          => self::STATE_MISSING,
            'reason'         => $reason,
            'device_id'      => null,
            'label'          => null,
            'last_signal_at' => null,
            'age_seconds'    => null,
            'liveness'       => null,
            'detail'         => '',
        ];
    }

    /** @return array<string,mixed> */
    private function metaOf(array $device): array
    {
        if (is_array($device['meta'] ?? null)) {
            return $device['meta'];
        }
        $raw = $device['meta_json'] ?? null;
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function detailOf(array $device, array $meta): string
    {
        $parts = [];
        $variant = $device['firmware_variant'] ?? null;
        $version = $device['firmware_version'] ?? null;
        if (is_string($variant) && $variant !== '') {
            $parts[] = trim($variant . ($version !== null && $version !== '' ? ' ' . $version : ''));
        }
        $model = $this->modelOf($device);
        if ($model !== null && !in_array($model, $parts, true)) {
            $parts[] = $model;
        }
        return implode(' · ', array_filter($parts, static fn(string $p): bool => $p !== ''));
    }

    private function modelOf(array $device): ?string
    {
        $meta = $this->metaOf($device);
        if (isset($meta['model']) && is_string($meta['model']) && $meta['model'] !== '') {
            return $meta['model'];
        }
        if (isset($meta['radar_model']) && is_string($meta['radar_model']) && $meta['radar_model'] !== '') {
            return $meta['radar_model'];
        }
        $profile = $meta['radar_profile']['id'] ?? null;
        return is_string($profile) && $profile !== '' ? $profile : null;
    }

    private function severity(string $state): int
    {
        return self::SEVERITY[$state] ?? self::SEVERITY[self::STATE_WARNING];
    }
}
