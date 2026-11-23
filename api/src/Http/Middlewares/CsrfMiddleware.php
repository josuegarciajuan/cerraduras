<?php
declare(strict_types=1);

namespace App\Http\Middlewares;

use App\Http\Request;
use App\Http\Response;
use App\Support\Errors\ForbiddenException;

/**
 * CsrfMiddleware — F149 / RF-582.
 *
 * Doble envío para las peticiones que cambian estado autenticadas con la sesión
 * propia del plano (`map_session`). La página recibe el token en un `<meta>` y
 * lo envía en la cabecera `X-CSRF`.
 *
 * No afecta a `crm_session` (el panel tiene su propia protección ni a las
 * llamadas con API key.
 */
final class CsrfMiddleware implements \App\Http\Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }
        $claims = $request->attr('map_session');
        if (!is_array($claims)) {
            return $next($request);
        }
        $expected = (string) ($claims['csrf'] ?? '');
        $sent = (string) ($_SERVER['HTTP_X_CSRF'] ?? '');
        if ($expected === '' || $sent === '' || !hash_equals($expected, $sent)) {
            throw new ForbiddenException('csrf_required', 'Missing or invalid X-CSRF header', []);
        }
        return $next($request);
    }
}
