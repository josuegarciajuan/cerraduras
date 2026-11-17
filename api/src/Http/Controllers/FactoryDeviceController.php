<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\FactoryDevices\FactoryDeviceService;
use App\Http\Request;
use App\Http\Response;
use App\Support\Json\JsonBody;
use App\Support\Errors\ForbiddenException;
use App\Support\TransportSecurity;

final class FactoryDeviceController
{
    public function __construct(private FactoryDeviceService $service) {}

    public function announce(Request $request): Response
    {
        if (!TransportSecurity::isHttps($request)) {
            throw new ForbiddenException('https_required', 'HTTPS is required');
        }
        $body = JsonBody::require($request->jsonBody);
        $declaredPack = isset($body['declared_pack']) && is_string($body['declared_pack']) ? $body['declared_pack'] : null;
        $declaredVariant = isset($body['firmware_variant']) && is_string($body['firmware_variant']) ? $body['firmware_variant'] : null;
        $declaredVersion = isset($body['firmware_version']) && is_string($body['firmware_version']) ? $body['firmware_version'] : null;
        $result = $this->service->announce(
            JsonBody::string($body, 'chip_id'),
            JsonBody::string($body, 'factory_key', 128),
            $declaredPack,
            $declaredVariant,
            $declaredVersion
        );
        return Response::json($result['created'] ? 201 : 200, $result);
    }

    public function list(Request $request): Response
    {
        return Response::json(200, ['data' => $this->service->list($request->query('status', 'PENDING') ?? 'PENDING')]);
    }

    public function claim(Request $request): Response
    {
        $crmUser = $request->attr('crm_user');
        $client = $request->attr('api_client');
        $actor = is_object($crmUser) && isset($crmUser->username) ? (string)$crmUser->username
            : (is_object($client) && isset($client->code) ? (string)$client->code : 'unknown');
        $actorClientId = is_object($client) && isset($client->id) && (int)$client->id > 0 ? (int)$client->id : null;
        $body = JsonBody::require($request->jsonBody);
        $label = isset($body['label']) && is_string($body['label']) && trim($body['label']) !== '' ? trim($body['label']) : null;
        $packId = isset($body['pack_id']) && is_int($body['pack_id']) ? $body['pack_id'] : (isset($body['pack_id']) && ctype_digit((string)$body['pack_id']) ? (int)$body['pack_id'] : null);
        $subtype = isset($body['subtype']) && is_string($body['subtype']) && trim($body['subtype']) !== '' ? trim($body['subtype']) : null;
        $confirmPackMismatch = isset($body['confirm_pack_mismatch']) && filter_var($body['confirm_pack_mismatch'], FILTER_VALIDATE_BOOLEAN);
        return Response::json(200, ['data' => $this->service->claim((int)$request->routeParam('id'), $actor, $actorClientId, $label, $packId, $subtype, $confirmPackMismatch)]);
    }
}
