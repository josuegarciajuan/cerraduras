<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Auth\ApiClient;
use App\Domain\Zigbee\ZigbeePackTransferRepository;
use App\Domain\Zigbee\ZigbeePackTransferService;
use App\Http\Request;
use App\Http\Response;
use App\Support\Errors\ApiException;
use App\Support\Json\JsonBody;

/**
 * ZigbeePackTransferController — F147.
 *
 * Preview, arranque, estado, reintento, cierre y cancelación del cambio de
 * antena de un pack. La lógica vive en ZigbeePackTransferService.
 */
final class ZigbeePackTransferController
{
    private ZigbeePackTransferService $service;
    private ZigbeePackTransferRepository $transfers;

    public function __construct(ZigbeePackTransferService $service, ?ZigbeePackTransferRepository $transfers = null)
    {
        $this->service = $service;
        $this->transfers = $transfers ?? new ZigbeePackTransferRepository($service->pdo());
    }

    public function preview(Request $request): Response
    {
        $packId = (int) $request->routeParam('id');
        $body = JsonBody::require($request->jsonBody);
        $antennaId = JsonBody::int($body, 'antenna_id');
        return Response::json(200, $this->service->preview($packId, $antennaId));
    }

    public function start(Request $request): Response
    {
        $packId = (int) $request->routeParam('id');
        $body = JsonBody::require($request->jsonBody);
        $antennaId = JsonBody::int($body, 'antenna_id');
        $confirmed = ($body['pairing_confirmed'] ?? false) === true
            || (string) ($body['pairing_confirmed'] ?? '') === '1';
        $recentConfirmed = ($body['confirm_recent'] ?? false) === true
            || (string) ($body['confirm_recent'] ?? '') === '1';
        $client = $request->attr('api_client');
        $createdBy = $client instanceof ApiClient ? $client->code : null;
        return Response::json(201, $this->service->start($packId, $antennaId, $createdBy, $confirmed, $recentConfirmed));
    }

    /**
     * F153: reverificación bajo demanda (botón «Comprobar ahora» del panel).
     */
    public function recheck(Request $request): Response
    {
        $transfer = $this->service->recheck((int) $request->routeParam('id'));
        return Response::json(200, $this->service->status($transfer->id));
    }

    public function status(Request $request): Response
    {
        return Response::json(200, $this->service->status((int) $request->routeParam('id')));
    }

    public function retry(Request $request): Response
    {
        return Response::json(200, $this->service->retry((int) $request->routeParam('id')));
    }

    public function finish(Request $request): Response
    {
        return Response::json(200, $this->service->finish((int) $request->routeParam('id')));
    }

    public function cancel(Request $request): Response
    {
        return Response::json(200, $this->service->cancel((int) $request->routeParam('id')));
    }

    public function history(Request $request): Response
    {
        $packId = (int) $request->routeParam('id');
        $items = array_map(
            static fn ($t) => $t->toArray(),
            $this->transfers->listByPack($packId, 20)
        );
        return Response::json(200, ['items' => $items]);
    }

    public function active(Request $request): Response
    {
        $packId = (int) $request->routeParam('id');
        $active = $this->transfers->findActiveByPack($packId);
        if ($active === null) {
            throw new ApiException(404, 'not_found', 'El pack no tiene una transferencia activa');
        }
        return Response::json(200, $this->service->status($active->id));
    }

    /**
     * F153.2: transferencia que el panel puede retomar, incluidas las degradadas
     * y las pendientes de verificar.
     */
    public function resumable(Request $request): Response
    {
        $packId = (int) $request->routeParam('id');
        $transfer = $this->transfers->findResumableByPack($packId);
        if ($transfer === null) {
            throw new ApiException(404, 'not_found', 'El pack no tiene ninguna transferencia que retomar');
        }
        return Response::json(200, $this->service->status($transfer->id));
    }
}
