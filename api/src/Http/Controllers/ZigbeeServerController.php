<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Zigbee\ZigbeeAntennaRepository;
use App\Domain\Zigbee\ZigbeeServerRepository;
use App\Http\Request;
use App\Http\Response;
use App\Infrastructure\Zigbee\ZigbeeBridgeClient;
use App\Support\Errors\ApiException;
use App\Support\Json\JsonBody;

/**
 * ZigbeeServerController — F147.
 *
 * CRUD de servidores Zigbee. El comando de acceso es informativo: la API nunca
 * ejecuta SSH desde un formulario. `probe` solo lee `bridge/info` y
 * `bridge/devices` de cada antena del servidor.
 */
final class ZigbeeServerController
{
    private ZigbeeServerRepository $servers;
    private ZigbeeAntennaRepository $antennas;
    private ZigbeeBridgeClient $bridge;

    public function __construct(
        ZigbeeServerRepository $servers,
        ZigbeeAntennaRepository $antennas,
        ?ZigbeeBridgeClient $bridge = null
    ) {
        $this->servers = $servers;
        $this->antennas = $antennas;
        $this->bridge = $bridge ?? new ZigbeeBridgeClient();
    }

    public function index(Request $request): Response
    {
        return Response::json(200, [
            'items' => array_map(static fn ($s) => $s->toArray(), $this->servers->findAll()),
        ]);
    }

    public function show(Request $request): Response
    {
        $server = $this->servers->findById((int) $request->routeParam('id'));
        if ($server === null) {
            throw new ApiException(404, 'not_found', 'Servidor no encontrado');
        }
        $antennas = array_values(array_filter(
            $this->antennas->findAll(),
            static fn ($a): bool => $a->serverId === $server->id
        ));
        return Response::json(200, [
            'server' => $server->toArray(),
            'antennas' => array_map(static fn ($a) => $a->toArray(), $antennas),
        ]);
    }

    public function create(Request $request): Response
    {
        $body = JsonBody::require($request->jsonBody);
        $fields = $this->fields($body, true);
        if ($this->servers->findByCode((string) $fields['code']) !== null) {
            throw new ApiException(409, 'conflict', 'Ya existe un servidor con ese código');
        }
        $id = $this->servers->insert($fields);
        return Response::json(201, $this->servers->findById($id)?->toArray() ?? []);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $server = $this->servers->findById($id);
        if ($server === null) {
            throw new ApiException(404, 'not_found', 'Servidor no encontrado');
        }
        $body = JsonBody::require($request->jsonBody);
        $fields = $this->fields($body, false, $server->code);
        if (isset($fields['code'])) {
            $byCode = $this->servers->findByCode((string) $fields['code']);
            if ($byCode !== null && $byCode->id !== $id) {
                throw new ApiException(409, 'conflict', 'Ya existe otro servidor con ese código');
            }
        }
        $this->servers->update($id, $fields);
        return Response::json(200, $this->servers->findById($id)?->toArray() ?? []);
    }

    public function delete(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $server = $this->servers->findById($id);
        if ($server === null) {
            throw new ApiException(404, 'not_found', 'Servidor no encontrado');
        }
        if ($this->servers->countAntennas($id) > 0) {
            throw new ApiException(409, 'server_has_antennas', 'Mueve o elimina sus antenas antes de borrar el servidor');
        }
        $this->servers->delete($id);
        return Response::json(200, ['deleted' => true]);
    }

    public function probe(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $server = $this->servers->findById($id);
        if ($server === null) {
            throw new ApiException(404, 'not_found', 'Servidor no encontrado');
        }
        $antennas = array_values(array_filter(
            $this->antennas->findAll(),
            static fn ($a): bool => $a->serverId === $id
        ));
        $out = [];
        foreach ($antennas as $antenna) {
            try {
                $info = $this->bridge->info($antenna);
                $devices = $this->bridge->devices($antenna);
                $this->antennas->update($antenna->id, [
                    'probe_state' => 'ok',
                    'last_probe_at' => gmdate('Y-m-d H:i:s.v'),
                    'last_probe_error' => null,
                    'coordinator_ieee' => isset($info['coordinator']['ieee_address'])
                        ? strtolower((string) $info['coordinator']['ieee_address']) : $antenna->coordinatorIeee,
                    'channel' => isset($info['network']['channel']) ? (int) $info['network']['channel'] : $antenna->channel,
                    'pan_id' => isset($info['network']['pan_id']) ? (int) $info['network']['pan_id'] : $antenna->panId,
                    'z2m_version' => isset($info['version']) ? (string) $info['version'] : $antenna->z2mVersion,
                ]);
                $out[] = [
                    'id' => $antenna->id,
                    'code' => $antenna->code,
                    'ok' => true,
                    'devices' => count($devices),
                ];
            } catch (\Throwable $e) {
                $this->antennas->update($antenna->id, [
                    'probe_state' => 'unreachable',
                    'last_probe_at' => gmdate('Y-m-d H:i:s.v'),
                    'last_probe_error' => mb_substr($e->getMessage(), 0, 255),
                ]);
                $out[] = [
                    'id' => $antenna->id,
                    'code' => $antenna->code,
                    'ok' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }
        return Response::json(200, [
            'server' => $server->toArray(),
            'antennas' => $out,
            'ok' => array_reduce($out, static fn (bool $carry, array $a): bool => $carry && $a['ok'], true),
        ]);
    }

    /**
     * @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    private function fields(array $body, bool $creating, ?string $currentCode = null): array
    {
        $out = [];
        if ($creating || array_key_exists('code', $body)) {
            $out['code'] = $this->slug(JsonBody::string($body, 'code', 32));
            if ($out['code'] === '') {
                throw new ApiException(400, 'invalid_code', 'El código debe tener letras, números o guiones');
            }
        }
        if ($creating || array_key_exists('name', $body)) {
            $out['name'] = trim(JsonBody::string($body, 'name', 128));
            if ($out['name'] === '') {
                throw new ApiException(400, 'invalid_name', 'El nombre es obligatorio');
            }
        }
        if (array_key_exists('description', $body)) {
            $out['description'] = JsonBody::stringOpt($body, 'description', 255);
        }
        if (array_key_exists('address', $body)) {
            $out['address'] = JsonBody::stringOpt($body, 'address', 128);
        }
        if (array_key_exists('access_command', $body)) {
            $out['access_command'] = JsonBody::stringOpt($body, 'access_command', 255);
        }
        if (array_key_exists('environment', $body)) {
            $env = JsonBody::string($body, 'environment', 16);
            if (!in_array($env, ['production', 'development', 'staging', 'other'], true)) {
                throw new ApiException(400, 'invalid_environment', 'Entorno no válido');
            }
            $out['environment'] = $env;
        }
        if (array_key_exists('enabled', $body)) {
            $out['enabled'] = JsonBody::bool($body, 'enabled');
        }
        if (array_key_exists('notes', $body)) {
            $out['notes'] = $body['notes'] === null ? null : (string) $body['notes'];
        }
        return $out;
    }

    private function slug(string $value): string
    {
        $slug = strtolower(trim($value));
        $slug = (string) preg_replace('/[^a-z0-9-]+/', '-', $slug);
        return trim($slug, '-');
    }
}
