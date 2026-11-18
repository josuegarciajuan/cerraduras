<?php
declare(strict_types=1);

namespace App\Domain\Devices;

use App\Domain\Sensors\RadarFreshness;
use App\Support\Config;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * DeviceIntegrationStatusService (F91/RF-144.5/RF-144.6).
 *
 * Derives a provisioning/health status from data already persisted:
 *   - device transport and pack assignment
 *   - the configured MQTT map (does it contain this external_id?)
 *   - devices.last_seen_at (last received event, not a probe)
 *   - quarantined spool records (if the ingress spool exists)
 *
 * It NEVER performs network I/O, MQTT requests, Tuya probes or polling. A quiet
 * battery door or relay is not degraded just because it has not reported for a
 * while: those devices are edge-triggered. Only periodic presence reports are
 * subject to a freshness threshold.
 */
final class DeviceIntegrationStatusService
{
    private const STATUS_DRAFT           = 'draft';
    private const STATUS_ASSOCIATED      = 'associated';
    private const STATUS_PENDING_MAPPING = 'pending_mapping';
    private const STATUS_WAITING_SIGNAL  = 'waiting_signal';
    private const STATUS_OPERATIONAL     = 'operational';
    private const STATUS_DEGRADED        = 'degraded';
    private const STATUS_ATTENTION       = 'attention';

    private string $mapFile;
    private string $spoolDir;
    private int $presenceStaleSeconds;
    private ?\App\Infrastructure\Zigbee\AntennaRuntimeConfig $runtime;

    /** Ventana de cuarentena que degrada el estado (evita ruido histórico). */
    private const QUARANTINE_WINDOW_SECONDS = 86400;

    /** @var array<string,array<string,true>> */
    private array $mappedByFile = [];

    public function __construct(
        ?string $mapFile = null,
        ?string $spoolDir = null,
        int $presenceStaleSeconds = 300,
        ?\App\Infrastructure\Zigbee\AntennaRuntimeConfig $runtime = null
    ) {
        $this->mapFile = self::resolvePath($mapFile ?? 'config/zigbee2mqtt-devices.json');
        $this->spoolDir = self::resolvePath($spoolDir ?? 'run/zigbee-spool');
        $this->presenceStaleSeconds = max(1, $presenceStaleSeconds);
        $this->runtime = $runtime ?? new \App\Infrastructure\Zigbee\AntennaRuntimeConfig();
    }

    /** @return array<string,mixed> */
    public function forDevice(Device $device): array
    {
        return $this->forRow([
            'id' => $device->id,
            'pack_id' => $device->packId,
            'kind' => $device->kind,
            'external_id' => $device->externalId,
            'transport' => $device->transport,
            'last_seen_at' => $device->lastSeenAt,
            'mqtt_profile' => is_array($device->meta) ? ($device->meta['mqtt_profile'] ?? null) : null,
        ]);
    }

    /**
     * @param array<string,mixed> $row Keys: id, pack_id, kind, external_id,
     *        transport, last_seen_at. Extra keys are ignored.
     * @return array{status:string,mapping_configured:bool,last_signal_at:?string,last_signal_age_seconds:?int,reason:?string}
     */
    public function forRow(array $row): array
    {
        $packId = isset($row['pack_id']) && $row['pack_id'] !== null ? (int) $row['pack_id'] : null;
        $transport = Device::normalizeTransport(
            isset($row['transport']) && $row['transport'] !== null ? (string) $row['transport'] : null
        );
        $externalId = isset($row['external_id']) ? (string) $row['external_id'] : '';
        $kind = isset($row['kind']) ? (string) $row['kind'] : '';
        $lastSignalAt = isset($row['last_seen_at']) && $row['last_seen_at'] !== null
            ? (string) $row['last_seen_at']
            : null;
        $age = $this->ageSeconds($lastSignalAt);
        $profile = null;
        if (isset($row['mqtt_profile']) && is_string($row['mqtt_profile'])) {
            $profile = $row['mqtt_profile'];
        } elseif (is_array($row['meta'] ?? null) && isset($row['meta']['mqtt_profile'])
            && is_string($row['meta']['mqtt_profile'])) {
            // Los listados de packs entregan `meta` pero no promueven el perfil
            // a primer nivel; sin esto un pack del canal dev se compara con el
            // mapa de producción y aparece como `pending_mapping`.
            $profile = $row['meta']['mqtt_profile'];
        }
        [$mapFile, $spoolDir] = $this->pathsFor($profile);

        if ($packId === null) {
            return $this->result(self::STATUS_DRAFT, false, $lastSignalAt, $age, 'no_pack');
        }
        if ($transport === null) {
            return $this->result(self::STATUS_ASSOCIATED, false, $lastSignalAt, $age, 'unknown_transport');
        }
        if ($transport !== Device::TRANSPORT_ZIGBEE2MQTT) {
            // Non-Zigbee transports do not use the MQTT map. Their liveness is
            // shown separately by the existing device-status endpoint.
            return $this->result(self::STATUS_ASSOCIATED, false, $lastSignalAt, $age, null);
        }

        $mapped = $this->isMapped($externalId, $mapFile);

        if ($this->quarantineCount($spoolDir) > 0) {
            return $this->result(self::STATUS_ATTENTION, $mapped, $lastSignalAt, $age, 'quarantine');
        }
        if (!$mapped) {
            return $this->result(self::STATUS_PENDING_MAPPING, false, $lastSignalAt, $age, 'missing_mapping');
        }
        if ($lastSignalAt === null) {
            return $this->result(self::STATUS_WAITING_SIGNAL, true, null, null, 'no_signal');
        }
        $threshold = $kind === Device::KIND_PRESENCE
            ? RadarFreshness::staleSeconds()
            : $this->presenceStaleSeconds;
        if ($kind === Device::KIND_PRESENCE && $age !== null && $age > $threshold) {
            return $this->result(self::STATUS_DEGRADED, true, $lastSignalAt, $age, 'stale');
        }

        return $this->result(self::STATUS_OPERATIONAL, true, $lastSignalAt, $age, null);
    }

    /** @return array<string,mixed> */
    private function result(
        string $status,
        bool $mappingConfigured,
        ?string $lastSignalAt,
        ?int $age,
        ?string $reason
    ): array {
        return [
            'status' => $status,
            'mapping_configured' => $mappingConfigured,
            'last_signal_at' => $this->toIso($lastSignalAt),
            'last_signal_age_seconds' => $age,
            'reason' => $reason,
        ];
    }

    private function isMapped(string $externalId, string $mapFile): bool
    {
        if ($externalId === '') {
            return false;
        }
        if (!isset($this->mappedByFile[$mapFile])) {
            $this->mappedByFile[$mapFile] = $this->loadMappedExternalIds($mapFile);
        }
        return isset($this->mappedByFile[$mapFile][$externalId]);
    }

    /**
     * Mapa y spool del canal MQTT del dispositivo.
     *
     * Un dispositivo de producción usa el mapa/spool del `.env`. Un
     * dispositivo con `meta.mqtt_profile=dev` vive en el canal aislado de
     * oficina: comprobarlo contra el mapa de producción lo dejaría siempre
     * en `pending_mapping`.
     *
     * @return array{0:string,1:string}
     */
    private function pathsFor(?string $profile): array
    {
        $name = strtolower(trim((string) $profile));
        if ($name === '' || $name === 'default') {
            $name = 'prod';
        }

        // F147: la antena registrada manda. Sin registro se conserva el
        // comportamiento anterior (prod/dev) para no romper un despliegue a
        // medio aplicar.
        $entry = $this->runtime !== null ? $this->runtime->forProfile($name) : null;
        if (is_array($entry)) {
            $map = (string) ($entry['map_file'] ?? '');
            $spool = (string) ($entry['spool_dir'] ?? '');
            if ($map !== '' && $spool !== '') {
                return [self::resolvePath($map), self::resolvePath($spool)];
            }
        }

        if ($name === 'prod') {
            return [$this->mapFile, $this->spoolDir];
        }
        if ($name !== 'dev') {
            // Perfil desconocido: no se adivina el canal.
            return [$this->mapFile, $this->spoolDir];
        }
        $devMap = (string) (Config::get('ZIGBEE_DEV_MAP_FILE') ?? '/etc/cerraduras/zigbee-dev-map.json');
        $devSpool = (string) (Config::get('ZIGBEE_DEV_SPOOL_DIR') ?? 'run/zigbee-spool-dev');
        return [self::resolvePath($devMap), self::resolvePath($devSpool)];
    }

    /** @return array<string,true> */
    private function loadMappedExternalIds(string $mapFile): array
    {
        if (!is_file($mapFile)) {
            return [];
        }
        $raw = @file_get_contents($mapFile);
        if ($raw === false || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['devices']) || !is_array($decoded['devices'])) {
            return [];
        }
        $ids = [];
        foreach ($decoded['devices'] as $entry) {
            if (is_array($entry) && isset($entry['external_id']) && is_string($entry['external_id'])) {
                $ids[$entry['external_id']] = true;
            }
        }
        return $ids;
    }

    /**
     * Mensajes en cuarentena *recientes*. La cuarentena se conserva días por
     * auditoría (`zigbee-spool-prune`); contar el histórico marcaría `attention`
     * para siempre.
     */
    private function quarantineCount(string $spoolDir): int
    {
        $dir = $spoolDir . '/quarantine';
        $count = 0;
        $files = is_dir($dir) ? glob($dir . '/*') : [];
        $limit = time() - self::QUARANTINE_WINDOW_SECONDS;
        foreach (is_array($files) ? $files : [] as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime >= $limit) {
                $count++;
            }
        }
        return $count;
    }

    private function ageSeconds(?string $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            $dt = new DateTimeImmutable($value, new DateTimeZone('UTC'));
        } catch (Throwable) {
            return null;
        }
        return max(0, time() - $dt->getTimestamp());
    }

    private function toIso(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            $dt = new DateTimeImmutable($value, new DateTimeZone('UTC'));
        } catch (Throwable) {
            return $value;
        }
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    private static function resolvePath(string $path): string
    {
        if ($path === '') {
            return $path;
        }
        if ($path[0] === '/' || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1) {
            return $path;
        }
        return dirname(__DIR__, 3) . '/' . ltrim($path, '/');
    }
}
