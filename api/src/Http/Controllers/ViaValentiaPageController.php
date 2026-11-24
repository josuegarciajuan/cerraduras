<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\HotelMap\MapSessionService;
use App\Http\Request;
use App\Http\Response;
use App\Support\Config;

/**
 * ViaValentiaPageController — F149 / RF-582, RF-583.
 *
 * GET /viavalentia      acceso independiente: exige el token del gate de patrón
 *                       y emite la cookie `map_session`.
 * GET /panel/map-frame  la misma página en modo embebido (sesión CRM, sin
 *                       patrón, `frame-ancestors 'self'`).
 *
 * La página es estática; aquí solo se sirve con las cabeceras y metadatos que el
 * cliente necesita (modo, CSRF y CSP).
 */
final class ViaValentiaPageController
{
    private string $publicDir;
    private ?MapSessionService $session;

    public function __construct(?string $publicDir = null, ?MapSessionService $session = null)
    {
        $this->publicDir = $publicDir ?? dirname(__DIR__, 3) . '/public/viavalentia';
        $this->session = $session;
    }

    /**
     * GET /viavalentia
     *
     * El rol lo decide el gate según el patrón usado (`X-VV-Gate-Role`). Si la
     * cookie existente pertenece al otro rol se reemite: así entrar con el
     * patrón de edición no conserva una sesión de solo lectura (ni al revés).
     */
    public function page(Request $request): Response
    {
        if (!$this->gateTokenValid()) {
            return Response::json(403, ['error' => ['code' => 'gate_required', 'message' => 'Pass through the pattern gate']]);
        }

        $session = $this->sessionService();
        $role = MapSessionService::normalizeRole($_SERVER['HTTP_X_VV_GATE_ROLE'] ?? null);
        $existing = $session->validate($request->cookie($session->cookieName()));
        $sameRole = is_array($existing)
            && MapSessionService::normalizeRole($existing['role'] ?? null) === $role;

        if ($sameRole) {
            return $this->html('standalone', (string) ($existing['csrf'] ?? ''), "'none'", $role);
        }

        $issued = $session->issue('gate', null, $role);
        $claims = $issued['payload'];
        $response = $this->html('standalone', (string) $claims['csrf'], "'none'", $role);
        $opts = $session->cookieOptions();
        $response->withCookie(
            $session->cookieName(),
            $issued['token'],
            (int) $opts['expires'],
            '/',
            '',
            (bool) $opts['secure'],
            (bool) $opts['httponly'],
            (string) $opts['samesite']
        );
        return $response;
    }

    /**
     * GET /panel/map-frame (CrmSessionMiddleware + PanelAccessMiddleware)
     *
     * El modo embebido no usa la sesión del plano: manda la sesión CRM. El rol
     * de edición se deduce del usuario CRM con los mismos roles que reciben
     * `map:write` en `AuthApiKeyMiddleware` (admin y operator).
     */
    public function panelFrame(Request $request): Response
    {
        $user = $request->attr('crm_user');
        $crmRole = is_object($user) && isset($user->role) ? (string) $user->role : '';
        $role = in_array($crmRole, ['admin', 'operator'], true)
            ? MapSessionService::ROLE_EDITOR
            : MapSessionService::ROLE_VIEWER;

        return $this->html('embed', '', "'self'", $role);
    }

    /**
     * GET /viavalentia/{path} — assets estáticos de la página (JS, CSS, vendor).
     */
    public function asset(Request $request): Response
    {
        $path = ltrim((string) $request->routeParam('path'), '/');
        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            return new Response(404, ['Content-Type' => 'text/plain; charset=utf-8'], 'not found');
        }
        $file = $this->publicDir . '/' . $path;
        $real = realpath($file);
        $base = realpath($this->publicDir);
        if ($real === false || $base === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            return new Response(404, ['Content-Type' => 'text/plain; charset=utf-8'], 'not found');
        }
        $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
        $types = [
            'js' => 'text/javascript; charset=utf-8',
            'mjs' => 'text/javascript; charset=utf-8',
            'css' => 'text/css; charset=utf-8',
            'json' => 'application/json; charset=utf-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'woff2' => 'font/woff2',
            'glb' => 'model/gltf-binary',
        ];
        $type = $types[$ext] ?? 'application/octet-stream';

        return new Response(200, [
            'Content-Type' => $type,
            // `no-cache` = revalidar siempre: el plano se despliega con cambios
            // frecuentes y una caché de 5 min servía JS viejo.
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ], (string) file_get_contents($real));
    }

    private function html(string $mode, string $csrf, string $frameAncestors, string $role = MapSessionService::ROLE_VIEWER): Response
    {
        $role = MapSessionService::normalizeRole($role);
        $canEdit = $role === MapSessionService::ROLE_EDITOR ? 'true' : 'false';
        $file = $this->publicDir . '/index.html';
        if (!is_file($file)) {
            return new Response(500, ['Content-Type' => 'text/plain; charset=utf-8'], 'viavalentia/index.html no existe');
        }
        $nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        $html = (string) file_get_contents($file);
        $html = str_replace(
            ['{{VV_MODE}}', '{{VV_CSRF}}', '{{VV_NONCE}}', '{{VV_ROLE}}', '{{VV_CAN_EDIT}}'],
            [htmlspecialchars($mode, ENT_QUOTES), htmlspecialchars($csrf, ENT_QUOTES), $nonce, $role, $canEdit],
            $html
        );

        return new Response(200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => trim(
                "default-src 'self'; img-src 'self' data: blob: http://127.0.0.1:8086; "
                . "media-src 'self' blob:; style-src 'self' 'unsafe-inline'; "
                . "script-src 'self' 'nonce-" . $nonce . "'; "
                . "connect-src 'self'; worker-src 'self' blob:; object-src 'none'; base-uri 'self'; "
                . "form-action 'self'; frame-ancestors " . $frameAncestors
            ),
        ], $html);
    }

    /** Comprueba el token que solo añade el gate (comparación en tiempo constante). */
    private function gateTokenValid(): bool
    {
        $expected = $this->gateToken();
        if ($expected === '') {
            return false;
        }
        $sent = (string) ($_SERVER['HTTP_X_VV_GATE_TOKEN'] ?? '');
        if ($sent === '') {
            return false;
        }
        return hash_equals($expected, $sent);
    }

    private function gateToken(): string
    {
        $file = (string) (Config::get('MAP_GATE_TOKEN_FILE') ?? '/etc/cerraduras/viavalentia-gate.secret');
        if (!is_file($file)) {
            return '';
        }
        $token = trim((string) @file_get_contents($file));
        return $token;
    }

    private function sessionService(): MapSessionService
    {
        if ($this->session === null) {
            $this->session = new MapSessionService();
        }
        return $this->session;
    }
}
