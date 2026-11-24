<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Zigbee\ZigbeeAntenna;
use App\Domain\Zigbee\ZigbeeAntennaRepository;
use App\Domain\Zigbee\ZigbeeServerRepository;
use App\Http\Request;
use App\Http\Response;
use App\Infrastructure\Sensors\ZigbeePipelineStatusService;
use App\Infrastructure\Zigbee\AntennaPipeline;
use App\Infrastructure\Zigbee\ZigbeeAntennaConnectivityService;
use App\Infrastructure\Zigbee\ZigbeeBridgeClient;
use App\Support\Errors\ApiException;
use App\Support\Json\JsonBody;
use PDO;

/**
 * ZigbeeAntennaController — F147.
 */
final class ZigbeeAntennaController
{
    private PDO $pdo;
    private ZigbeeAntennaRepository $antennas;
    private ZigbeeServerRepository $servers;
    private ZigbeeBridgeClient $bridge;
    private AntennaPipeline $pipeline;
    private ZigbeePipelineStatusService $health;
    private ZigbeeAntennaConnectivityService $connectivity;

    public function __construct(
        PDO $pdo,
        ZigbeeAntennaRepository $antennas,
        ZigbeeServerRepository $servers,
        ?ZigbeeBridgeClient $bridge = null,
        ?AntennaPipeline $pipeline = null,
        ?ZigbeePipelineStatusService $health = null,
        ?ZigbeeAntennaConnectivityService $connectivity = null
    ) {
        $this->pdo = $pdo;
        $this->antennas = $antennas;
        $this->servers = $servers;
        $this->bridge = $bridge ?? new ZigbeeBridgeClient();
        $this->pipeline = $pipeline ?? new AntennaPipeline($antennas);
        $this->health = $health ?? new ZigbeePipelineStatusService();
        $this->connectivity = $connectivity ?? new ZigbeeAntennaConnectivityService();
    }

    public function index(Request $request): Response
    {
        $items = [];
        foreach ($this->antennas->findAll() as $antenna) {
            $items[] = $this->serialize($antenna);
        }
        return Response::json(200, ['items' => $items]);
    }

    public function show(Request $request): Response
    {
        $antenna = $this->antennas->findById((int) $request->routeParam('id'));
        if ($antenna === null) {
            throw new ApiException(404, 'not_found', 'Antena no encontrada');
        }
        return Response::json(200, $this->serialize($antenna));
    }

    public function create(Request $request): Response
    {
        $body = JsonBody::require($request->jsonBody);
        $fields = $this->fields($body, true);
        if ($this->antennas->findByCode((string) $fields['code']) !== null) {
            throw new ApiException(409, 'conflict', 'Ya existe una antena con ese código');
        }
        if ($this->antennas->findByProfile((string) $fields['pipeline_profile']) !== null) {
            throw new ApiException(409, 'profile_in_use', 'Ese perfil de pipeline ya está en uso');
        }
        $this->writePasswordIfGiven($body, (string) $fields['password_file']);
        $id = $this->antennas->insert($fields);
        $fresh = $this->antennas->findById($id);
        if ($fresh === null) {
            throw new ApiException(500, 'create_failed', 'No se pudo releer la antena creada');
        }
        return Response::json(201, $this->serialize($fresh));
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $antenna = $this->antennas->findById($id);
        if ($antenna === null) {
            throw new ApiException(404, 'not_found', 'Antena no encontrada');
        }
        $body = JsonBody::require($request->jsonBody);
        $fields = $this->fields($body, false, $antenna);
        if (isset($fields['code'])) {
            $byCode = $this->antennas->findByCode((string) $fields['code']);
            if ($byCode !== null && $byCode->id !== $id) {
                throw new ApiException(409, 'conflict', 'Ya existe otra antena con ese código');
            }
        }
        if (isset($fields['pipeline_profile'])) {
            $byProfile = $this->antennas->findByProfile((string) $fields['pipeline_profile']);
            if ($byProfile !== null && $byProfile->id !== $id) {
                throw new ApiException(409, 'profile_in_use', 'Ese perfil de pipeline ya está en uso');
            }
            if ((string) $fields['pipeline_profile'] !== $antenna->pipelineProfile
                && ($this->antennas->countDevices($id) > 0 || $this->antennas->countPacks($id) > 0)
            ) {
                throw new ApiException(
                    409,
                    'profile_locked',
                    'La antena tiene dispositivos o packs; mueve el contenido antes de cambiar el perfil de pipeline'
                );
            }
        }
        if (isset($fields['topic_prefix']) && (string) $fields['topic_prefix'] !== $antenna->topicPrefix
            && ($this->antennas->countDevices($id) > 0 || $this->antennas->countPacks($id) > 0)
        ) {
            throw new ApiException(
                409,
                'topic_prefix_locked',
                'La antena tiene dispositivos o packs; mueve el contenido antes de cambiar el prefijo MQTT'
            );
        }
        if (isset($fields['password_file'])) {
            $this->writePasswordIfGiven($body, (string) $fields['password_file']);
        }
        // Solo los cambios de pipeline invalidan la configuración aplicada.
        $pipelineKeys = [
            'pipeline_profile', 'topic_prefix', 'mqtt_host', 'mqtt_port', 'mqtt_username',
            'password_file', 'map_file', 'spool_dir', 'ingress_status_file',
            'spool_status_file', 'ingress_unit', 'spool_unit', 'enabled',
        ];
        foreach ($pipelineKeys as $key) {
            if (array_key_exists($key, $fields)) {
                $fields['config_applied_at'] = null;
                break;
            }
        }
        $this->antennas->update($id, $fields);
        return Response::json(200, $this->serialize($this->antennas->findById($id) ?? $antenna));
    }

    public function delete(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $antenna = $this->antennas->findById($id);
        if ($antenna === null) {
            throw new ApiException(404, 'not_found', 'Antena no encontrada');
        }
        $packs = $this->antennas->countPacks($id);
        $devices = $this->antennas->countDevices($id);
        if ($packs > 0 || $devices > 0) {
            throw new ApiException(
                409,
                'antenna_in_use',
                'La antena tiene ' . $packs . ' pack(s) y ' . $devices . ' dispositivo(s); reasígnalos antes de borrarla'
            );
        }
        if (str_contains($antenna->ingressUnit, '@') || str_contains($antenna->spoolUnit, '@')) {
            @exec(
                'systemctl disable --now ' . escapeshellarg($antenna->ingressUnit) . ' '
                . escapeshellarg($antenna->spoolUnit) . ' 2>/dev/null'
            );
        }
        $this->antennas->delete($id);
        return Response::json(200, ['deleted' => true]);
    }

    public function probe(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $antenna = $this->antennas->findById($id);
        if ($antenna === null) {
            throw new ApiException(404, 'not_found', 'Antena no encontrada');
        }
        try {
            $info = $this->bridge->info($antenna);
            $devices = $this->bridge->devices($antenna);
        } catch (\Throwable $e) {
            $this->antennas->update($id, [
                'probe_state' => 'unreachable',
                'last_probe_at' => gmdate('Y-m-d H:i:s.v'),
                'last_probe_error' => mb_substr($e->getMessage(), 0, 255),
            ]);
            throw new ApiException(502, 'antenna_unreachable', 'No se pudo leer la antena: ' . $e->getMessage());
        }
        $this->antennas->update($id, [
            'probe_state' => 'ok',
            'last_probe_at' => gmdate('Y-m-d H:i:s.v'),
            'last_probe_error' => null,
            'coordinator_ieee' => isset($info['coordinator']['ieee_address'])
                ? strtolower((string) $info['coordinator']['ieee_address']) : $antenna->coordinatorIeee,
            'channel' => isset($info['network']['channel']) ? (int) $info['network']['channel'] : $antenna->channel,
            'pan_id' => isset($info['network']['pan_id']) ? (int) $info['network']['pan_id'] : $antenna->panId,
            'z2m_version' => isset($info['version']) ? (string) $info['version'] : $antenna->z2mVersion,
        ]);
        $fresh = $this->antennas->findById($id) ?? $antenna;
        return Response::json(200, [
            'antenna' => $this->serialize($fresh),
            'info' => $info,
            'devices' => $this->bridgeDevicesWithDb($devices),
        ]);
    }

    public function pairing(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $antenna = $this->antennas->findById($id);
        if ($antenna === null) {
            throw new ApiException(404, 'not_found', 'Antena no encontrada');
        }
        $body = JsonBody::require($request->jsonBody);
        $seconds = JsonBody::int($body, 'seconds', 0, 254);
        try {
            $res = $this->bridge->permitJoin($antenna, $seconds);
        } catch (\Throwable $e) {
            throw new ApiException(502, 'antenna_unreachable', $e->getMessage());
        }
        if (!$res['ok']) {
            throw new ApiException(502, 'pairing_failed', $res['raw']);
        }
        return Response::json(200, ['ok' => true, 'seconds' => $seconds, 'raw' => $res['raw']]);
    }

    /**
     * F153: coherencia entre la BD y lo que la antena lista de verdad.
     *
     * ?probe=1 fuerza una lectura del broker; sin él se devuelve la última
     * lectura hecha por el worker (caché de 60 s), para no abrir un proceso
     * Node por cada refresco del panel.
     */
    public function consistency(Request $request): Response
    {
        $service = new \App\Domain\Zigbee\ZigbeeAntennaConsistency($this->pdo);
        $probe = in_array(strtolower((string) $request->query('probe', '0')), ['1', 'true', 'yes'], true);
        $id = $request->routeParam('id');
        if ($id !== null && $id !== '') {
            $antenna = $this->antennas->findById((int) $id);
            if ($antenna === null) {
                throw new ApiException(404, 'not_found', 'Antena no encontrada');
            }
            $payload = $probe ? $service->forAntenna($antenna) : $service->cachedForAntenna($antenna);
            return Response::json(200, $payload);
        }
        return Response::json(200, $service->all(['cache' => !$probe]));
    }

    public function devices(Request $request): Response
    {        $id = (int) $request->routeParam('id');
        $antenna = $this->antennas->findById($id);
        if ($antenna === null) {
            throw new ApiException(404, 'not_found', 'Antena no encontrada');
        }
        try {
            $devices = $this->bridge->devices($antenna);
        } catch (\Throwable $e) {
            throw new ApiException(502, 'antenna_unreachable', $e->getMessage());
        }
        return Response::json(200, ['items' => $this->bridgeDevicesWithDb($devices)]);
    }

    public function pipelineApply(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $antenna = $this->antennas->findById($id);
        if ($antenna === null) {
            throw new ApiException(404, 'not_found', 'Antena no encontrada');
        }
        $body = JsonBody::require($request->jsonBody);
        if (!JsonBody::bool($body, 'confirm')) {
            throw new ApiException(400, 'confirm_required', 'Confirma la aplicación del pipeline en el servidor');
        }
        $result = $this->pipeline->apply($antenna);
        $this->antennas->update($id, ['config_applied_at' => gmdate('Y-m-d H:i:s.v')]);
        return Response::json(200, $result);
    }

    /** @return array<string,mixed> */
    private function serialize(ZigbeeAntenna $antenna): array
    {
        $data = $antenna->toArray();
        $data['pipeline'] = $this->health->forProfile($antenna->pipelineProfile);
        $data['connectivity'] = $this->connectivity->forAntenna($antenna);
        $data['pack_count'] = $this->antennas->countPacks($antenna->id);
        $data['device_count'] = $this->antennas->countDevices($antenna->id);
        $data['config_pending'] = $antenna->configAppliedAt === null;
        return $data;
    }

    /**
     * F150: conectividad de todas las antenas de una sola pasada, sin MQTT.
     * La usa el selector de antena destino del cambio de pack y el refresco
     * periódico del panel.
     */
    public function connectivityStatus(Request $request): Response
    {
        $items = [];
        foreach ($this->antennas->findAll() as $antenna) {
            $connectivity = $this->connectivity->forAntenna($antenna);
            $items[] = [
                'id' => $antenna->id,
                'code' => $antenna->code,
                'external_name' => $antenna->externalName,
                'enabled' => $antenna->enabled,
                'connectivity' => $connectivity,
            ];
        }
        return Response::json(200, ['items' => $items, 'checked_at' => gmdate('Y-m-d\TH:i:s\Z')]);
    }

    /**
     * @param list<array<string,mixed>> $bridgeDevices
     * @return list<array<string,mixed>>
     */
    private function bridgeDevicesWithDb(array $bridgeDevices): array
    {
        $ieees = [];
        foreach ($bridgeDevices as $entry) {
            $ieee = strtolower((string) ($entry['ieee_address'] ?? ''));
            if ($ieee !== '') {
                $ieees[] = $ieee;
            }
        }
        $known = [];
        if ($ieees !== []) {
            $placeholders = implode(',', array_fill(0, count($ieees), '?'));
            $stmt = $this->pdo->prepare(
                'SELECT d.id, d.external_id, d.kind, d.label, d.pack_id, dp.code AS pack_code,
                        r.code AS room_code, d.antenna_id
                   FROM devices d
                   LEFT JOIN device_packs dp ON dp.id = d.pack_id
                   LEFT JOIN rooms r ON r.pack_id = dp.id
                  WHERE LOWER(d.external_id) IN (' . $placeholders . ')'
            );
            $stmt->execute($ieees);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $known[strtolower((string) $row['external_id'])] = $row;
            }
        }
        $out = [];
        foreach ($bridgeDevices as $entry) {
            $ieee = strtolower((string) ($entry['ieee_address'] ?? ''));
            $db = $known[$ieee] ?? null;
            $out[] = [
                'ieee' => $ieee,
                'friendly_name' => $entry['friendly_name'] ?? null,
                'type' => $entry['type'] ?? null,
                'model_id' => $entry['model_id'] ?? null,
                'manufacturer' => $entry['manufacturer'] ?? null,
                'interview_completed' => (bool) ($entry['interview_completed'] ?? false),
                'interview_state' => $entry['interview_state'] ?? null,
                'linked' => $db !== null,
                'device' => $db,
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp((string) $a['friendly_name'], (string) $b['friendly_name']));
        return $out;
    }

    /**
     * @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    private function fields(array $body, bool $creating, ?ZigbeeAntenna $current = null): array
    {
        $out = [];
        $code = $current?->code;
        if ($creating || array_key_exists('code', $body)) {
            $code = $this->slug(JsonBody::string($body, 'code', 32));
            if ($code === '') {
                throw new ApiException(400, 'invalid_code', 'El código debe tener letras, números o guiones');
            }
            $out['code'] = $code;
        }
        if ($creating || array_key_exists('external_name', $body)) {
            $name = trim(JsonBody::string($body, 'external_name', 128));
            if ($name === '') {
                throw new ApiException(400, 'invalid_external_name', 'El nombre externo es obligatorio');
            }
            $out['external_name'] = $name;
        }
        if (array_key_exists('description', $body)) {
            $out['description'] = JsonBody::stringOpt($body, 'description', 255);
        }
        if ($creating || array_key_exists('server_id', $body)) {
            $serverId = JsonBody::int($body, 'server_id');
            if ($this->servers->findById($serverId) === null) {
                throw new ApiException(400, 'invalid_server', 'El servidor indicado no existe');
            }
            $out['server_id'] = $serverId;
        }
        if (array_key_exists('enabled', $body)) {
            $out['enabled'] = JsonBody::bool($body, 'enabled');
        }
        $profile = $current?->pipelineProfile;
        if ($creating || array_key_exists('pipeline_profile', $body)) {
            $profile = strtolower(trim(JsonBody::string($body, 'pipeline_profile', 32)));
            if (preg_match('/^[a-z0-9_-]{1,32}$/', $profile) !== 1) {
                throw new ApiException(400, 'invalid_profile', 'Perfil de pipeline no válido');
            }
            $out['pipeline_profile'] = $profile;
        }
        if ($creating && $profile === null) {
            $profile = $code;
            $out['pipeline_profile'] = $profile;
        }
        $profile = (string) ($out['pipeline_profile'] ?? $profile ?? '');
        $slugCode = $code ?? 'antena';
        if (array_key_exists('topic_prefix', $body)) {
            $prefix = trim(JsonBody::string($body, 'topic_prefix', 64));
            if (preg_match('/^[A-Za-z0-9._-]{1,64}$/', $prefix) !== 1) {
                throw new ApiException(400, 'invalid_topic_prefix', 'Prefijo MQTT no válido');
            }
            $out['topic_prefix'] = $prefix;
        }
        if (array_key_exists('mqtt_host', $body)) {
            $out['mqtt_host'] = trim(JsonBody::string($body, 'mqtt_host', 128));
        }
        if ($creating || array_key_exists('mqtt_port', $body)) {
            $out['mqtt_port'] = JsonBody::int($body, 'mqtt_port', 1, 65535);
        }
        if ($creating || array_key_exists('mqtt_username', $body)) {
            $out['mqtt_username'] = trim(JsonBody::string($body, 'mqtt_username', 64));
        }
        if ($creating || array_key_exists('password_file', $body)) {
            $rawPasswordFile = array_key_exists('password_file', $body)
                ? JsonBody::string($body, 'password_file', 255)
                : '';
            $out['password_file'] = $this->safePath(
                $rawPasswordFile,
                '/etc/cerraduras/zigbee-' . $slugCode . '.pass'
            );
        }
        foreach ([
            'map_file' => '/etc/cerraduras/zigbee-' . $slugCode . '-map.json',
            'spool_dir' => 'run/zigbee-spool-' . $slugCode,
            'ingress_status_file' => 'run/zigbee-ingress-status-' . $slugCode . '.json',
            'spool_status_file' => 'run/zigbee-spool-status-' . $slugCode . '.json',
            'ingress_unit' => 'cerraduras-zigbee-ingress@' . $profile,
            'spool_unit' => 'cerraduras-zigbee-spool@' . $profile,
        ] as $key => $default) {
            if (array_key_exists($key, $body)) {
                $value = trim(JsonBody::string($body, $key, 255));
                if ($key === 'ingress_unit' || $key === 'spool_unit') {
                    if (preg_match('/^cerraduras-[a-z0-9@._-]+$/', $value) !== 1) {
                        throw new ApiException(400, 'invalid_unit', 'Unidad systemd no válida');
                    }
                }
                $out[$key] = $value;
            } elseif ($creating) {
                $out[$key] = $default;
            }
        }
        foreach (['coordinator_ieee', 'z2m_version'] as $key) {
            if (array_key_exists($key, $body)) {
                $out[$key] = JsonBody::stringOpt($body, $key, 32);
            }
        }
        if (array_key_exists('channel', $body)) {
            $out['channel'] = JsonBody::intOpt($body, 'channel', 11, 26);
        }
        if (array_key_exists('pan_id', $body)) {
            $out['pan_id'] = JsonBody::intOpt($body, 'pan_id', 0, 65535);
        }
        if (array_key_exists('notes', $body)) {
            $out['notes'] = $body['notes'] === null ? null : (string) $body['notes'];
        }
        return $out;
    }

    private function safePath(string $value, string $default): string
    {
        $path = trim($value);
        if ($path === '') {
            $path = $default;
        }
        $absolute = $path[0] === '/' ? $path : '/root/cerraduras/api/' . ltrim($path, '/');
        $allowed = str_starts_with($absolute, '/etc/cerraduras/')
            || str_starts_with($absolute, '/root/cerraduras/api/run/');
        if (!$allowed) {
            throw new ApiException(
                400,
                'invalid_path',
                'La ruta debe estar bajo /etc/cerraduras/ o api/run/'
            );
        }
        return $path;
    }

    /** @param array<string,mixed> $body */
    private function writePasswordIfGiven(array $body, string $passwordFile): void
    {
        $password = isset($body['password']) ? (string) $body['password'] : '';
        if ($password === '') {
            return;
        }
        $path = $this->safePath($passwordFile, $passwordFile);
        $absolute = $path[0] === '/' ? $path : '/root/cerraduras/api/' . ltrim($path, '/');
        $dir = dirname($absolute);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            throw new ApiException(500, 'password_write_failed', 'No se pudo crear el directorio de credenciales');
        }
        if (@file_put_contents($absolute, $password . "\n") === false) {
            throw new ApiException(500, 'password_write_failed', 'No se pudo guardar la contraseña');
        }
        @chmod($absolute, 0600);
    }

    private function slug(string $value): string
    {
        $slug = strtolower(trim($value));
        $slug = (string) preg_replace('/[^a-z0-9-]+/', '-', $slug);
        return trim($slug, '-');
    }
}
