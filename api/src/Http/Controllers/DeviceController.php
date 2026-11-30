<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Devices\DeviceIntegrationStatusService;
use App\Domain\Devices\DevicePackSwapService;
use App\Domain\Devices\DeviceService;
use App\Http\Request;
use App\Http\Response;
use App\Support\Errors\BadRequestException;
use App\Support\Json\JsonBody;

/**
 * DeviceController: admin endpoints for managing room devices.
 *
 * Routes (not explicitly in contracts.md §2.2 but required for configuration;
 * guarded by rooms:write):
 *   GET    /rooms/{id}/devices
 *   POST   /rooms/{id}/devices
 *   PATCH  /devices/{id}
 *   DELETE /devices/{id}
 */
final class DeviceController
{
    private DeviceService $devices;
    private DeviceIntegrationStatusService $status;
    private ?DevicePackSwapService $swap;

    public function __construct(
        DeviceService $devices,
        ?DeviceIntegrationStatusService $status = null,
        ?DevicePackSwapService $swap = null
    ) {
        $this->devices = $devices;
        $this->status = $status ?? new DeviceIntegrationStatusService();
        $this->swap = $swap;
    }

    /** @return array<string,mixed> */
    private function serialize(\App\Domain\Devices\Device $device): array
    {
        $data = $device->toArray();
        $data['integration_status'] = $this->status->forDevice($device);
        return $data;
    }

    /**
     * List every device (pack-assigned and unassigned, e.g. RPI claimed
     * from factory without a pack — RF-39.4.5).
     * GET /api/v1/devices (scope: rooms:read)
     */
    public function index(Request $request): Response
    {
        $list = $this->devices->listAll();
        return Response::json(200, [
            'items' => array_map(fn($d) => $this->serialize($d), $list),
        ]);
    }

    public function listForRoom(Request $request): Response
    {
        $roomId = (int) $request->routeParam('id');
        $list = $this->devices->listForRoom($roomId);
        return Response::json(200, [
            'items' => array_map(fn($d) => $this->serialize($d), $list),
        ]);
    }

    /**
     * Create a device in the pack assigned to the given room (canonical F30:
     * devices belong to a pack, never directly to a room).
     * POST /api/v1/rooms/{id}/devices (scope: rooms:write)
     */
    public function create(Request $request): Response
    {
        $roomId = (int) $request->routeParam('id');
        $body = JsonBody::require($request->jsonBody);
        $kind = JsonBody::string($body, 'kind', 32);
        $externalId = JsonBody::string($body, 'external_id', 128);
        $label = isset($body['label']) && $body['label'] !== '' ? (string) $body['label'] : null;
        $apiClientId = JsonBody::intOpt($body, 'api_client_id', 1);
        $subtype = isset($body['subtype']) && $body['subtype'] !== '' ? (string) $body['subtype'] : null;
        $transport = isset($body['transport']) && $body['transport'] !== '' ? (string) $body['transport'] : null;
        $meta = null;
        if (array_key_exists('meta', $body)) {
            $m = $body['meta'];
            if ($m !== null && !is_array($m)) {
                throw new BadRequestException('meta must be an object or null');
            }
            $meta = $m;
        }
        $device = $this->devices->createInRoom($roomId, $kind, $externalId, $label, $apiClientId, $meta, $subtype, $transport);
        return Response::json(201, $this->serialize($device));
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $body = JsonBody::require($request->jsonBody);
        $fields = [];
        if (array_key_exists('external_id', $body)) {
            $fields['external_id'] = $body['external_id'];
        }
        if (array_key_exists('label', $body)) {
            $fields['label'] = $body['label'];
        }
        if (array_key_exists('api_client_id', $body)) {
            $fields['api_client_id'] = $body['api_client_id'];
        }
        if (array_key_exists('meta', $body)) {
            $fields['meta'] = $body['meta'];
        }
        if (array_key_exists('pack_id', $body)) {
            $fields['pack_id'] = $body['pack_id'];
        }
        if (array_key_exists('subtype', $body)) {
            $fields['subtype'] = $body['subtype'];
        }
        if (array_key_exists('transport', $body)) {
            $fields['transport'] = $body['transport'];
        }
        $device = $this->devices->update($id, $fields);
        return Response::json(200, $this->serialize($device));
    }

    public function delete(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $this->devices->delete($id);
        return Response::json(200, ['result' => 'ok', 'id' => $id]);
    }

    /**
     * register: convenience endpoint for device registration (canonical F30:
     * registration is by pack_id; room_id is no longer accepted).
     *
     * POST /api/v1/devices/register
     * Body: { "pack_id": 5, "kind": "RPI", "external_id": "92f57630" }
     */
    public function register(Request $request): Response
    {
        $body       = JsonBody::require($request->jsonBody);
        $packId     = JsonBody::int($body, 'pack_id');
        $kind       = JsonBody::string($body, 'kind', 32);
        $externalId = JsonBody::string($body, 'external_id', 128);
        $apiClientId = JsonBody::intOpt($body, 'api_client_id', 1);
        $subtype = isset($body['subtype']) && $body['subtype'] !== '' ? (string) $body['subtype'] : null;
        $transport = isset($body['transport']) && $body['transport'] !== '' ? (string) $body['transport'] : null;
        $meta = null;
        if (array_key_exists('meta', $body)) {
            $m = $body['meta'];
            if ($m !== null && !is_array($m)) {
                throw new BadRequestException('meta must be an object or null');
            }
            $meta = $m;
        }
        $device = $this->devices->create($packId, $kind, $externalId, null, $apiClientId, $meta, $subtype, $transport);
        return Response::json(201, $this->serialize($device));
    }

    /**
     * F187 — intercambia el ESP de dos packs con una operación real.
     * POST /api/v1/devices/pack-swap (scope: rooms:write)
     *
     * Body: { "a": "<chip>", "b": "<chip>", "apply": true }
     *
     * Sin `apply` devuelve solo el plan (dry-run): no escribe nada.
     */
    public function packSwap(Request $request): Response
    {
        $body = JsonBody::require($request->jsonBody);
        $a = JsonBody::string($body, 'a', 128);
        $b = JsonBody::string($body, 'b', 128);
        $apply = $this->wantsApply($body);

        return Response::json(200, $this->swapResult(
            fn () => $this->swapService()->swap($a, $b, $apply, $this->actorId($request), $request->remoteIp),
            $apply
        ));
    }

    /**
     * F187 — cambia un ESP de pack (sin intercambio).
     * POST /api/v1/devices/pack-move (scope: rooms:write)
     *
     * Body: { "chip": "<chip>", "pack_code": "HOTEL2", "apply": true }
     *       { "chip": "<chip>", "pack_id": 978, "apply": true }
     *       { "chip": "<chip>", "pack_id": null, "apply": true }  (sin pack)
     */
    public function packMove(Request $request): Response
    {
        $body = JsonBody::require($request->jsonBody);
        $chip = JsonBody::string($body, 'chip', 128);
        $apply = $this->wantsApply($body);

        if (array_key_exists('pack_code', $body) && is_string($body['pack_code']) && trim($body['pack_code']) !== '') {
            $packId = $this->packIdByCode(trim($body['pack_code']));
        } elseif (array_key_exists('pack_id', $body)) {
            $packId = $body['pack_id'] === null ? 0 : (int) $body['pack_id'];
        } else {
            throw new BadRequestException('pack_id or pack_code is required (null pack_id to unassign)');
        }

        return Response::json(200, $this->swapResult(
            fn () => $this->swapService()->move($chip, $packId, $apply, $this->actorId($request), $request->remoteIp),
            $apply
        ));
    }

    /** @param array<string,mixed> $body */
    private function wantsApply(array $body): bool
    {
        if (array_key_exists('apply', $body)) {
            return (bool) $body['apply'];
        }
        // Sin `apply` explícito la API nunca escribe: el panel y el CLI deciden.
        return false;
    }

    /** @param callable():array<string,mixed> $run */
    private function swapResult(callable $run, bool $apply): array
    {
        $result = $run();
        return [
            'applied' => $apply,
            'changed' => (bool) $result['changed'],
            'already_swapped' => (bool) $result['already_swapped'],
            'plan' => $result['plan'],
        ];
    }

    private function swapService(): DevicePackSwapService
    {
        if ($this->swap === null) {
            throw new \RuntimeException('DevicePackSwapService no está configurado');
        }
        return $this->swap;
    }

    private function actorId(Request $request): ?int
    {
        $client = $request->attr('api_client');
        return is_array($client) && isset($client['id']) ? (int) $client['id'] : null;
    }

    private function packIdByCode(string $code): int
    {
        return $this->swapService()->packIdByCode($code);
    }

    /**
     * Mark/unmark a device as identified ("mírame").
     * POST /api/v1/devices/identify (scope: rpi)
     *
     * Body: { "external_id": "92f57630", "state": true }
     */
    public function identify(Request $request): Response
    {
        $body       = JsonBody::require($request->jsonBody);
        $externalId = JsonBody::string($body, 'external_id', 128);
        $state      = JsonBody::bool($body, 'state');

        $result = $this->devices->identify($externalId, $state);
        return Response::json(200, $result);
    }

    /**
     * Admin force-unidentify a device.
     * DELETE /api/v1/devices/{id}/identify (scope: rooms:write)
     */
    public function unidentify(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $this->devices->unidentify($id);
        return Response::json(200, ['identified' => false, 'device_id' => $id]);
    }
}
