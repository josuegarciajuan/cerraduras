<?php
declare(strict_types=1);

namespace App\Http\Middlewares;

use App\Domain\Auth\ApiClient;
use App\Domain\Auth\ApiClientRepository;
use App\Domain\Crm\CrmSessionRepository;
use App\Domain\Crm\CrmUserRepository;
use App\Domain\Dashboard\DashboardSessionService;
use App\Http\Middleware;
use App\Http\Request;
use App\Http\Response;
use App\Support\Errors\ForbiddenException;
use App\Support\Errors\UnauthorizedException;

/**
 * AuthApiKeyMiddleware:
 *  - Priority 1: If a valid crm_session cookie exists, auto-authenticate as a
 *    synthetic client whose scopes are derived from the CRM user role
 *    (admin/operator/viewer/key_manager).
 *  - Priority 2: Reads the X-API-Key header, hashes with SHA-256, looks up an
 *    active api_clients row.
 *  - Enforces the optional IP whitelist.
 *  - Stores the resolved ApiClient under the "api_client" request attribute
 *    so downstream middlewares/handlers (AuthScope, controllers, audit) can
 *    access it.
 *
 * This middleware only AUTHENTICATES. Authorization per-scope is the job of
 * AuthScopeMiddleware, layered on top.
 */
final class AuthApiKeyMiddleware implements Middleware
{
    private ApiClientRepository $apiClientRepo;
    private ?CrmSessionRepository $crmSessionRepo;
    private ?CrmUserRepository $crmUserRepo;
    private ?DashboardSessionService $dashboardSession;

    public function __construct(
        ApiClientRepository $apiClientRepo,
        ?CrmSessionRepository $crmSessionRepo = null,
        ?CrmUserRepository $crmUserRepo = null,
        ?DashboardSessionService $dashboardSession = null
    ) {
        $this->apiClientRepo   = $apiClientRepo;
        $this->crmSessionRepo  = $crmSessionRepo;
        $this->crmUserRepo     = $crmUserRepo;
        $this->dashboardSession = $dashboardSession;
    }

    public function handle(Request $request, callable $next): Response
    {
        // Priority 1: CRM session cookie (panel auth bypass)
        $client = $this->tryCrmSession($request);
        if ($client !== null) {
            $request->withAttr('api_client', $client);
            return $next($request);
        }

        // Priority 1b: sesión propia del plano (F149, tras el gate de patrón).
        $mapClient = $this->tryMapSession($request);
        if ($mapClient !== null) {
            $request->withAttr('api_client', $mapClient);
            return $next($request);
        }

        // Priority 2: dashboard LAN cookie (F127, limited scopes).
        $dashboardClient = $this->tryDashboardSession($request);
        if ($dashboardClient !== null) {
            $request->withAttr('api_client', $dashboardClient);
            return $next($request);
        }

        // Priority 3: X-API-Key header (standard auth)
        $key = $request->header('x-api-key');
        if ($key === null || $key === '') {
            throw new UnauthorizedException('Missing X-API-Key header');
        }

        $hash = hash('sha256', $key);
        $client = $this->apiClientRepo->findActiveByKeyHash($hash);
        if ($client === null) {
            throw new UnauthorizedException('Invalid API key');
        }

        if (!$client->ipAllowed($request->remoteIp)) {
            throw new ForbiddenException(
                'ip_not_allowed',
                'Client IP is not in the whitelist',
                ['remote_ip' => $request->remoteIp]
            );
        }

        if ($client->deviceId !== null) {
            $body = $request->jsonBody ?? [];
            $externalId = isset($body['external_id']) ? (string) $body['external_id']
                : (isset($body['device_id']) ? (string) $body['device_id'] : (string) ($request->query('external_id', '') ?? ''));
            if ($externalId !== '') {
                $bound = $this->apiClientRepo->findDeviceExternalId($client->deviceId);
                if ($bound === null || !hash_equals($bound, $externalId)) {
                    throw new ForbiddenException('device_mismatch', 'Device mismatch');
                }
            }
        }

        $request->withAttr('api_client', $client);
        return $next($request);
    }

    /**
     * F149 / RF-582: sesión del plano (`map_session`), emitida tras el gate de
     * patrón. Scopes mínimos; nunca `locks:override`.
     *
     * @return ApiClient|null
     */
    private function tryMapSession(Request $request): ?ApiClient
    {
        $raw = $request->cookie('map_session');
        if ($raw === null || $raw === '') {
            return null;
        }
        try {
            $session = new \App\Domain\HotelMap\MapSessionService();
        } catch (\Throwable $e) {
            // Sin secreto configurado la cookie no puede validarse: no autentica.
            return null;
        }
        $claims = $session->validate($raw);
        if ($claims === null) {
            return null;
        }
        $request->withAttr('map_session', $claims);

        // F149.5: `map:write` solo para la sesión abierta con el patrón de
        // edición. Sin ese scope, ocultar el botón en el cliente es defensa en
        // profundidad: la API rechaza cualquier escritura con 403.
        $scopes = [
            'map:read',
            'rooms:read',
            'switches:write',
            'locks:open',
            // La ficha del plano muestra la cronología de la sala; el gate de
            // patrón ya protege esta sesión de solo lectura.
            'audit:read',
        ];
        if (\App\Domain\HotelMap\MapSessionService::canEdit($claims)) {
            $scopes[] = 'map:write';
        }

        return new ApiClient(
            0,
            'MAP-VIEW',
            'MAP',
            $scopes,
            null,
            true
        );
    }

    /**
     * If a valid crm_session cookie is present, authenticate as synthetic ADMIN.
     * Returns ApiClient or null.
     */
    private function tryCrmSession(Request $request): ?ApiClient
    {
        if ($this->crmSessionRepo === null || $this->crmUserRepo === null) {
            return null;
        }

        $token = $request->cookie('crm_session');
        if ($token === null || $token === '') {
            return null;
        }

        $userId = $this->crmSessionRepo->validate($token);
        if ($userId === null) {
            return null;
        }

        $user = $this->crmUserRepo->findById($userId);
        if ($user === null || !$user->active) {
            return null;
        }

        // Store CRM user in request attributes for audit/logging
        $request->withAttr('crm_user', $user);
        $request->withAttr('crm_session_token', $token);

        // Map CRM roles to scopes
        $scopes = $this->scopesForRole($user->role);

        return new ApiClient(
            0, // synthetic, no real api_client row
            'CRM-' . $user->username,
            'ADMIN',
            $scopes,
            null, // no IP whitelist for CRM
            true
        );
    }

    private function tryDashboardSession(Request $request): ?ApiClient
    {
        if ($this->dashboardSession === null || !$this->dashboardSession->enabled()) {
            return null;
        }
        $token = $request->cookie($this->dashboardSession->cookieName());
        if ($token === null || $token === '') {
            return null;
        }
        $payload = $this->dashboardSession->validate($token);
        if ($payload === null) {
            return null;
        }
        $request->withAttr('dashboard_session', $payload);

        return new ApiClient(
            0,
            'DASHBOARD-LAN',
            'DASHBOARD',
            [
                'rooms:read',
                'switches:write',
                'locks:open',
                'rooms:state',
            ],
            null,
            true
        );
    }

    /** @return list<string> */
    private function scopesForRole(string $role): array
    {
        switch ($role) {
            case 'admin':
                // Full access: all scopes
                return [
                    'qr:issue', 'qr:validate', 'qr:revoke',
                    'rooms:read', 'rooms:write', 'rooms:state',
                    'time-slots:read', 'time-slots:write',
                    'locks:open', 'locks:lock', 'locks:override',
                    'presence:read', 'presence:write',
                    'switches:write',
                    'stays:read', 'stays:write',
                    'debts:read', 'debts:sync',
                    'audit:read',
                    'workers:read', 'workers:write',
                    'worker-roles:read', 'worker-roles:write',
                    'keys:read', 'keys:write',
                    'nfc-cards:read', 'nfc-cards:write',
                    'factory:claim',
                    'zigbee:read', 'zigbee:write',
                    'map:read', 'map:write',
                    'sim:*',
                    'vb6-bridge:read', 'vb6-bridge:write',
                ];
            case 'operator':
                // Operational: manage rooms, stays, QRs, devices — no system config
                return [
                    'qr:issue', 'qr:validate', 'qr:revoke',
                    'rooms:read', 'rooms:write', 'rooms:state',
                    'time-slots:read',
                    'locks:open', 'locks:lock',
                    'presence:read',
                    'switches:write',
                    'stays:read', 'stays:write',
                    'debts:read', 'debts:sync',
                    'audit:read',
                    'workers:read', 'workers:write',
                    'worker-roles:read', 'worker-roles:write',
                    'keys:read', 'keys:write',
                    'nfc-cards:read', 'nfc-cards:write',
                    'zigbee:read', 'zigbee:write',
                    'map:read', 'map:write',
                ];
            case 'viewer':
                // Read-only
                return [
                    'rooms:read',
                    'time-slots:read',
                    'presence:read',
                    'stays:read',
                    'debts:read',
                    'audit:read',
                    'zigbee:read',
                    'map:read',
                ];
            case 'key_manager':
                // F98/RF-179: key desk only. No nfc-cards:write, audit:read,
                // rooms:write, qr:* or locks:*.
                return [
                    'workers:read', 'workers:write',
                    'worker-roles:read',
                    'rooms:read',
                    'keys:read', 'keys:write',
                ];
            default:
                return [];
        }
    }
}
