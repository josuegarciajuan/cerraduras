<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

use App\Infrastructure\Zigbee\ZigbeeAntennaConnectivityService;
use App\Infrastructure\Zigbee\ZigbeeBridgeClient;
use App\Infrastructure\Zigbee\ZigbeeBridgeEvents;
use PDO;
use Throwable;

/**
 * ZigbeeAntennaConsistency — F153.
 *
 * Compara lo que la base de datos cree (cada dispositivo y su antena) con lo
 * que Zigbee2MQTT tiene realmente en esa antena (`bridge/devices`) y con su
 * histórico de eventos (`device_leave`).
 *
 * Motivo: el 2026-11-24 el sensor de puerta de HOTEL1 se dio por vinculado y la
 * transferencia terminó `COMPLETED`; 12 s después había salido de la antena. El
 * panel y el health seguían diciendo que todo estaba bien.
 *
 * Estados por dispositivo:
 *   OK                     presente, entrevistado, soportado y con actividad
 *   MISSING_IN_ANTENNA     la BD lo asigna a esta antena y el bridge no lo tiene
 *   LEFT_NETWORK           salió de la red (`device_leave`) después de su última actividad
 *   INTERVIEW_INCOMPLETE   apareció pero Zigbee2MQTT no completó la entrevista
 *   UNSUPPORTED            Zigbee2MQTT no lo soporta (sin definición)
 *   SILENT                 presente pero sin actividad más allá del umbral de su tipo
 *   EXTRA_IN_ANTENNA       el bridge lo tiene y la BD no lo asigna a esta antena
 *   UNKNOWN                no se pudo leer la antena: no se declara nada
 *
 * Solo lee. No publica MQTT, no escribe en BD y no toca Tuya.
 */
final class ZigbeeAntennaConsistency
{
    public const OK = 'OK';
    public const MISSING = 'MISSING_IN_ANTENNA';
    public const LEFT = 'LEFT_NETWORK';
    public const INTERVIEW = 'INTERVIEW_INCOMPLETE';
    public const UNSUPPORTED = 'UNSUPPORTED';
    public const SILENT = 'SILENT';
    public const EXTRA = 'EXTRA_IN_ANTENNA';
    public const UNKNOWN = 'UNKNOWN';

    /** Umbral de silencio por tipo (segundos). 0 = no se evalúa. */
    public const SILENT_SECONDS = [
        // El radar publica en ráfaga al detectar y casi nada en reposo; con
        // ingreso selectivo (F139) una sala vacía puede pasar minutos sin filas.
        // 15 min evita avisos falsos sin ocultar un sensor caído.
        'PRESENCE' => 900,
        'SWITCH' => 86400,
        'PROXIMITY' => 86400,
    ];

    private PDO $pdo;
    /** @var callable(ZigbeeAntenna):list<array<string,mixed>>|null */
    private $listBridge;
    private ZigbeeAntennaConnectivityService $connectivity;
    private ZigbeeAntennaRepository $antennas;
    private string $apiDir;
    private string $cacheDir;

    public function __construct(
        PDO $pdo,
        ?callable $listBridge = null,
        ?string $apiDir = null,
        ?ZigbeeAntennaConnectivityService $connectivity = null,
        ?ZigbeeAntennaRepository $antennas = null
    ) {
        $this->pdo = $pdo;
        $this->listBridge = $listBridge;
        $this->apiDir = rtrim($apiDir ?? dirname(__DIR__, 3), '/');
        $this->connectivity = $connectivity ?? new ZigbeeAntennaConnectivityService($this->apiDir);
        $this->antennas = $antennas ?? new ZigbeeAntennaRepository($pdo);
        $this->cacheDir = $this->apiDir . '/run/zigbee-consistency';
    }

    /**
     * Estado de una antena. No usa caché salvo que se pida explícitamente.
     *
     * @param array{probe?:bool} $opts
     * @return array<string,mixed>
     */
    public function forAntenna(ZigbeeAntenna $antenna, array $opts = []): array
    {
        $bridgeDevices = null;
        $bridgeError = null;
        try {
            $bridgeDevices = $this->listBridge !== null
                ? ($this->listBridge)($antenna)
                : (new ZigbeeBridgeClient($this->apiDir))->devices($antenna);
        } catch (Throwable $e) {
            $bridgeError = mb_substr($e->getMessage(), 0, 160);
        }

        $byIeee = [];
        if (is_array($bridgeDevices)) {
            foreach ($bridgeDevices as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                if (strcasecmp((string) ($entry['type'] ?? ''), 'Coordinator') === 0) {
                    continue;
                }
                $ieee = strtolower((string) ($entry['ieee_address'] ?? ''));
                if ($ieee !== '') {
                    $byIeee[$ieee] = $entry;
                }
            }
        }

        $leaves = $this->leaves($antenna);
        $rows = $this->dbDevices((int) $antenna->id);
        $devices = [];
        $counts = [
            'total' => 0,
            self::OK => 0,
            self::MISSING => 0,
            self::LEFT => 0,
            self::INTERVIEW => 0,
            self::UNSUPPORTED => 0,
            self::SILENT => 0,
            self::EXTRA => 0,
            self::UNKNOWN => 0,
        ];

        foreach ($rows as $row) {
            $ieee = strtolower((string) $row['external_id']);
            $kind = strtoupper((string) $row['kind']);
            $entry = $byIeee[$ieee] ?? null;
            $friendly = (string) ($row['meta_friendly'] ?? '');
            $lastSeen = $row['last_seen_at'] !== null ? (string) $row['last_seen_at'] : null;
            $lastSeenTs = $lastSeen !== null ? (int) (strtotime($lastSeen . ' UTC') ?: 0) : 0;
            $leave = $leaves[$ieee] ?? null;

            $state = self::UNKNOWN;
            $notes = [];
            if (!is_array($bridgeDevices)) {
                $state = self::UNKNOWN;
                $notes[] = 'no se pudo leer la antena: ' . (string) $bridgeError;
            } elseif (!isset($byIeee[$ieee])) {
                if ($leave !== null && (int) ($leave['ms'] / 1000) >= $lastSeenTs) {
                    $state = self::LEFT;
                    $notes[] = 'salió de la red (' . (string) $leave['at'] . ')';
                } else {
                    $state = self::MISSING;
                    $notes[] = 'la antena no lo lista en bridge/devices';
                }
            } else {
                $entry = $byIeee[$ieee];
                if (!(bool) ($entry['interview_completed'] ?? false)) {
                    $state = self::INTERVIEW;
                    $notes[] = 'entrevista sin completar';
                } elseif (array_key_exists('supported', $entry) && !(bool) $entry['supported']) {
                    $state = self::UNSUPPORTED;
                    $notes[] = 'Zigbee2MQTT no tiene definición para este modelo';
                } else {
                    $threshold = (int) (self::SILENT_SECONDS[$kind] ?? 0);
                    $age = $lastSeenTs > 0 ? max(0, time() - $lastSeenTs) : null;
                    if ($threshold > 0 && ($age === null || $age > $threshold)) {
                        $state = self::SILENT;
                        $notes[] = $age === null
                            ? 'sin actividad registrada'
                            : 'sin actividad desde hace ' . $age . ' s';
                    } else {
                        $state = self::OK;
                    }
                    $entryFriendly = (string) ($entry['friendly_name'] ?? '');
                    if ($friendly !== '' && $entryFriendly !== '' && $entryFriendly !== $friendly) {
                        $notes[] = 'nombre en la antena: ' . $entryFriendly . ' (esperado ' . $friendly . ')';
                    }
                }
            }

            $counts['total']++;
            $counts[$state] = ($counts[$state] ?? 0) + 1;
            $devices[] = [
                'device_id' => (int) $row['id'],
                'kind' => $kind,
                'label' => (string) ($row['label'] ?? ''),
                'ieee' => $ieee,
                'friendly_name' => $friendly,
                'state' => $state,
                'in_antenna' => isset($byIeee[$ieee]),
                'interview_completed' => isset($byIeee[$ieee])
                    ? (bool) ($byIeee[$ieee]['interview_completed'] ?? false) : null,
                'supported' => isset($byIeee[$ieee]) && array_key_exists('supported', $byIeee[$ieee])
                    ? (bool) $byIeee[$ieee]['supported'] : null,
                'last_seen_at' => $lastSeen,
                'last_seen_age_seconds' => $lastSeenTs > 0 ? max(0, time() - $lastSeenTs) : null,
                'left_at' => $leave['at'] ?? null,
                'notes' => $notes,
            ];
        }

        // Dispositivos que la antena tiene y la BD no le asigna.
        if (is_array($bridgeDevices)) {
            $known = [];
            foreach ($rows as $row) {
                $known[strtolower((string) $row['external_id'])] = true;
            }
            foreach ($byIeee as $ieee => $entry) {
                if (isset($known[$ieee])) {
                    continue;
                }
                $counts['total']++;
                $counts[self::EXTRA] = ($counts[self::EXTRA] ?? 0) + 1;
                $devices[] = [
                    'device_id' => null,
                    'kind' => (string) ($entry['type'] ?? ''),
                    'label' => (string) ($entry['friendly_name'] ?? $ieee),
                    'ieee' => $ieee,
                    'friendly_name' => (string) ($entry['friendly_name'] ?? ''),
                    'state' => self::EXTRA,
                    'in_antenna' => true,
                    'interview_completed' => (bool) ($entry['interview_completed'] ?? false),
                    'supported' => array_key_exists('supported', $entry) ? (bool) $entry['supported'] : null,
                    'last_seen_at' => null,
                    'last_seen_age_seconds' => null,
                    'left_at' => null,
                    'notes' => ['está en la antena y la base de datos no lo asigna a ella'],
                ];
            }
        }

        $blocking = [self::MISSING, self::LEFT, self::INTERVIEW, self::UNSUPPORTED];
        $ok = is_array($bridgeDevices)
            ? !array_filter($devices, static fn (array $d): bool => in_array($d['state'], $blocking, true))
            : null;
        $warnings = [];
        foreach ($devices as $device) {
            if (in_array($device['state'], $blocking, true)) {
                $warnings[] = $device['label'] . ': ' . (string) ($device['notes'][0] ?? $device['state']);
            }
        }

        return [
            'antenna' => [
                'id' => $antenna->id,
                'code' => $antenna->code,
                'external_name' => $antenna->externalName,
                'pipeline_profile' => $antenna->pipelineProfile,
            ],
            'reachable' => is_array($bridgeDevices),
            'error' => $bridgeError,
            'ok' => $ok,
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'counts' => $counts,
            'warnings' => $warnings,
            'devices' => $devices,
        ];
    }

    /**
     * Estado de todas las antenas habilitadas.
     *
     * @param array{probe?:bool} $opts
     * @return array{antennas:list<array<string,mixed>>,ok:bool}
     */
    public function all(array $opts = []): array
    {
        $items = [];
        $ok = true;
        foreach ($this->antennas->findAll() as $antenna) {
            if (!$antenna->enabled) {
                continue;
            }
            $item = isset($opts['cache']) && $opts['cache'] === true
                ? $this->cachedForAntenna($antenna)
                : $this->forAntenna($antenna, $opts);
            if (($item['ok'] ?? false) !== true) {
                $ok = false;
            }
            $items[] = $item;
        }
        return ['antennas' => $items, 'ok' => $ok];
    }

    /**
     * Estado de una antena a partir de la caché (la refresca el worker).
     *
     * @return array<string,mixed>
     */
    public function cachedForAntenna(ZigbeeAntenna $antenna): array
    {
        $path = $this->cacheDir . '/antenna-' . (int) $antenna->id . '.json';
        if (is_file($path)) {
            $raw = @file_get_contents($path);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $decoded['cached'] = true;
                return $decoded;
            }
        }
        return [
            'antenna' => [
                'id' => $antenna->id,
                'code' => $antenna->code,
                'external_name' => $antenna->externalName,
                'pipeline_profile' => $antenna->pipelineProfile,
            ],
            'reachable' => null,
            'error' => 'sin dato reciente',
            'ok' => null,
            'cached' => true,
            'checked_at' => null,
            'counts' => [],
            'warnings' => [],
            'devices' => [],
        ];
    }

    /**
     * Refresca la caché de las antenas cuya lectura toca. Lo llama el worker de
     * transferencias: un proceso Node a la vez, nunca por petición del panel.
     *
     * @return array{refreshed:int,skipped:int}
     */
    public function refreshCache(int $ttlSeconds = 60): array
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
        $refreshed = 0;
        $skipped = 0;
        foreach ($this->antennas->findAll() as $antenna) {
            if (!$antenna->enabled) {
                continue;
            }
            $path = $this->cacheDir . '/antenna-' . (int) $antenna->id . '.json';
            $age = is_file($path) ? max(0, time() - (int) filemtime($path)) : PHP_INT_MAX;
            if ($age < $ttlSeconds) {
                $skipped++;
                continue;
            }
            $payload = $this->forAntenna($antenna);
            $payload['cached'] = false;
            @file_put_contents(
                $path . '.tmp',
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                LOCK_EX
            );
            @rename($path . '.tmp', $path);
            $refreshed++;
        }
        return ['refreshed' => $refreshed, 'skipped' => $skipped];
    }

    /**
     * Huérfanos: dispositivos asignados a una antena que no los lista.
     *
     * @param array<string,mixed> $payload salida de forAntenna()
     * @return list<array<string,mixed>>
     */
    public static function orphans(array $payload): array
    {
        return array_values(array_filter(
            is_array($payload['devices'] ?? null) ? $payload['devices'] : [],
            static fn (array $d): bool => in_array($d['state'] ?? '', [self::MISSING, self::LEFT, self::INTERVIEW], true)
        ));
    }

    /** @return array<string,array{ms:int,at:string}> */
    private function leaves(ZigbeeAntenna $antenna): array
    {
        $relative = ZigbeeAntennaConnectivityService::eventsFileFor($antenna->ingressStatusFile);
        if ($relative === '') {
            return [];
        }
        $absolute = $relative[0] === '/' ? $relative : $this->apiDir . '/' . ltrim($relative, '/');
        return ZigbeeBridgeEvents::leaves($absolute);
    }

    /** @return list<array<string,mixed>> */
    private function dbDevices(int $antennaId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, kind, label, external_id, last_seen_at, meta_json
               FROM devices
              WHERE antenna_id = :a AND transport = 'ZIGBEE2MQTT'
              ORDER BY FIELD(kind, 'PROXIMITY', 'PRESENCE', 'SWITCH'), id"
        );
        $stmt->execute([':a' => $antennaId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $meta = [];
            if (!empty($row['meta_json'])) {
                $decoded = json_decode((string) $row['meta_json'], true);
                $meta = is_array($decoded) ? $decoded : [];
            }
            $row['meta_friendly'] = isset($meta['friendly_name']) ? (string) $meta['friendly_name'] : '';
            unset($row['meta_json']);
        }
        return $rows;
    }
}
