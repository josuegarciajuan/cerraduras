<?php
declare(strict_types=1);

/**
 * F149 / RF-582, RF-583 — token del gate y autenticación por `map_session`.
 *
 * Comprueba:
 *   - que `/viavalentia` exige el token secreto del gate (comparación en tiempo
 *     constante) y que sin él responde 403;
 *   - que la sesión del plano concede los scopes mínimos y ninguno peligroso;
 *   - que el middleware acepta `map_session` y que el orden de prioridad es el
 *     documentado.
 *
 * Run: php tests/Unit/ViaValentiaGateTokenTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelMap\MapSessionService;
use App\Http\Controllers\ViaValentiaPageController;
use App\Http\Request;
use App\Support\Config;

Config::load(__DIR__ . '/../../.env');

$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}\n";
}

function check(bool $cond, string $msg): void
{
    $cond ? pass($msg) : fail($msg);
}

echo "ViaValentiaGateTokenTest (F149 / RF-582/583)\n";
echo str_repeat('=', 60) . "\n\n";

$controller = new ViaValentiaPageController();

/** @return mixed */
function callPrivate(object $obj, string $method, array $args = [])
{
    $ref = new ReflectionMethod($obj, $method);
    $ref->setAccessible(true);
    return $ref->invokeArgs($obj, $args);
}

// ── Token del gate ────────────────────────────────────────────────────
$token = (string) callPrivate($controller, 'gateToken');
check(strlen($token) === 64, 'el token del gate se lee del fichero', 'len=' . strlen($token));

$request = Request::fromGlobals();

$_SERVER['HTTP_X_VV_GATE_TOKEN'] = '';
check(callPrivate($controller, 'gateTokenValid') === false, 'sin cabecera → inválido');

$_SERVER['HTTP_X_VV_GATE_TOKEN'] = 'token-falso';
check(callPrivate($controller, 'gateTokenValid') === false, 'token falso → inválido');

$_SERVER['HTTP_X_VV_GATE_TOKEN'] = $token;
check(callPrivate($controller, 'gateTokenValid') === true, 'token correcto → válido');

$_SERVER['HTTP_X_VV_GATE_TOKEN'] = str_repeat('a', 64);
check(callPrivate($controller, 'gateTokenValid') === false, 'otro token de igual longitud → inválido');

// La página responde 403 sin token (no filtra el HTML).
$_SERVER['HTTP_X_VV_GATE_TOKEN'] = '';
$response = $controller->page($request);
check($response->status === 403, 'page() sin token → 403', (string) $response->status);
check(str_contains($response->body, 'gate_required'), '403 con código gate_required');
check(!str_contains($response->body, 'vv-mode'), 'la respuesta 403 no sirve la página');

// ── Scopes de la sesión del plano ─────────────────────────────────────
$source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Http/Middlewares/AuthApiKeyMiddleware.php');
foreach (['map:read', 'map:write', 'rooms:read', 'switches:write', 'locks:open'] as $scope) {
    check(str_contains($source, "'{$scope}'"), "MAP-VIEW incluye {$scope}");
}
$mapBlock = '';
if (preg_match('/private function tryMapSession.*?\n    \}/s', $source, $m)) {
    $mapBlock = $m[0];
}
check($mapBlock !== '', 'existe tryMapSession()');
check(!str_contains($mapBlock, 'locks:override'), 'MAP-VIEW nunca recibe locks:override');
check(!str_contains($mapBlock, 'sim:*'), 'MAP-VIEW nunca recibe sim:*');
check(str_contains($mapBlock, "'MAP-VIEW'"), 'se identifica como MAP-VIEW');
check(str_contains($mapBlock, "cookie('map_session')"), 'lee la cookie map_session');
check(str_contains($mapBlock, 'withAttr(\'map_session\''), 'publica los claims en la petición');

// Prioridad: CRM antes que map, map antes que dashboard.
$posCrm = strpos($source, 'tryCrmSession($request)');
$posMap = strpos($source, 'tryMapSession($request)');
$posDash = strpos($source, 'tryDashboardSession($request)');
check($posCrm !== false && $posMap !== false && $posDash !== false && $posCrm < $posMap && $posMap < $posDash,
    'orden de prioridad CRM > map > dashboard');

// ── CSRF ──────────────────────────────────────────────────────────────
$csrf = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Http/Middlewares/CsrfMiddleware.php');
check(str_contains($csrf, "HTTP_X_CSRF"), 'exige la cabecera X-CSRF');
check(str_contains($csrf, "hash_equals"), 'compara en tiempo constante');
check(str_contains($csrf, "['GET', 'HEAD', 'OPTIONS']"), 'no exige CSRF en lecturas');
check(str_contains($csrf, "attr('map_session')"), 'solo aplica a map_session');

// ── Rutas de la página ────────────────────────────────────────────────
$router = (string) file_get_contents(dirname(__DIR__, 2) . '/public/index.php');
check(str_contains($router, "'/viavalentia'"), 'ruta /viavalentia registrada');
check(str_contains($router, "'/viavalentia/{path}'"), 'ruta de assets registrada');
check(str_contains($router, "'/panel/map-frame'"), 'ruta /panel/map-frame registrada');
check(str_contains($router, 'CsrfMiddleware'), 'CSRF conectado en las escrituras del plano');

// ── Sesión válida emitida por el servicio ─────────────────────────────
$session = new MapSessionService();
$issued = $session->issue('test');
check($session->validate($issued['token']) !== null, 'la sesión emitida valida con la configuración real');

// ── La página existe ──────────────────────────────────────────────────
$page = dirname(__DIR__, 2) . '/public/viavalentia/index.html';
check(is_file($page), 'existe public/viavalentia/index.html');
$html = (string) file_get_contents($page);
check(str_contains($html, '{{VV_MODE}}'), 'la página declara el modo');
check(str_contains($html, '{{VV_CSRF}}'), 'la página recibe el token CSRF');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
