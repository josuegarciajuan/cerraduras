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

// ── Rol de acceso: solo lectura vs edición (F149.5) ───────────────────
$mapSource = '';
if (preg_match('/private function tryMapSession.*?\n    \}/s', $source, $m)) {
    $mapSource = $m[0];
}
check(str_contains($mapSource, 'MapSessionService::canEdit($claims)'), 'map:write depende del rol de la sesión');
check(str_contains($mapSource, "'map:read'"), 'la lectura sigue disponible para los dos roles');
check(!preg_match("/\n\s+'map:write',/", $mapSource), 'map:write no se concede de forma incondicional');

$pageSource = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Http/Controllers/ViaValentiaPageController.php');
check(str_contains($pageSource, 'HTTP_X_VV_GATE_ROLE'), 'la página lee el rol que envía el gate');
check(str_contains($pageSource, 'MapSessionService::normalizeRole'), 'normaliza el rol recibido');
check(str_contains($pageSource, '$sameRole'), 'reemite la sesión si cambia el rol');
check(str_contains($pageSource, '{{VV_ROLE}}') && str_contains($pageSource, '{{VV_CAN_EDIT}}'),
    'la plantilla recibe rol y capacidad de edición');

// Con cabecera `editor` la página habilita el editor; con `viewer`, no.
$_SERVER['HTTP_X_VV_GATE_TOKEN'] = $token;
$_SERVER['HTTP_X_VV_GATE_ROLE'] = 'editor';
$_COOKIE = [];
$editorResponse = $controller->page(Request::fromGlobals());
check($editorResponse->status === 200, 'page() con rol editor responde 200', (string) $editorResponse->status);
check(str_contains($editorResponse->body, 'name="vv-role" content="editor"'), 'la página publica el rol editor');
check(str_contains($editorResponse->body, 'name="vv-can-edit" content="true"'), 'editor recibe can-edit=true');
check(!str_contains($editorResponse->body, '{{VV_CAN_EDIT}}'), 'no quedan marcadores sin sustituir');

$_SERVER['HTTP_X_VV_GATE_ROLE'] = 'viewer';
$_COOKIE = [];
$viewerResponse = $controller->page(Request::fromGlobals());
check(str_contains($viewerResponse->body, 'name="vv-can-edit" content="false"'), 'viewer recibe can-edit=false');
check(str_contains($viewerResponse->body, 'name="vv-role" content="viewer"'), 'la página publica el rol viewer');

// Sin cabecera (p. ej. acceso antiguo) se degrada a solo lectura.
unset($_SERVER['HTTP_X_VV_GATE_ROLE']);
$_COOKIE = [];
$noHeader = $controller->page(Request::fromGlobals());
check(str_contains($noHeader->body, 'name="vv-can-edit" content="false"'), 'sin cabecera de rol → solo lectura');

// El cierre de sesión del gate borra también la sesión del mapa.
$gateServer = (string) file_get_contents(dirname(__DIR__, 3) . '/ops/viavalentia-gate/server.js');
check(str_contains($gateServer, "app.post('/__gate/logout'"), 'el gate expone cierre de sesión');
check(str_contains($gateServer, "res.cookie('map_session', ''"), 'el cierre invalida map_session');
check(str_contains($gateServer, "delete req.headers['x-vv-gate-role']"), 'el cliente no puede falsificar el rol');

// ── La página existe ──────────────────────────────────────────────────
$page = dirname(__DIR__, 2) . '/public/viavalentia/index.html';
check(is_file($page), 'existe public/viavalentia/index.html');
$html = (string) file_get_contents($page);
check(str_contains($html, '{{VV_MODE}}'), 'la página declara el modo');
check(str_contains($html, '{{VV_CSRF}}'), 'la página recibe el token CSRF');
check(str_contains($html, '{{VV_ROLE}}'), 'la página declara el rol de acceso');
check(str_contains($html, '{{VV_CAN_EDIT}}'), 'la página declara la capacidad de edición');

// El editor y el botón Salir se controlan en el cliente con esa capacidad.
$mainJs = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/viavalentia/js/main.js');
check(str_contains($mainJs, "name=\"vv-can-edit\""), 'main.js lee can-edit');
check(str_contains($mainJs, 'if (VVDrafts && canEdit)'), 'sin permiso no se crea el editor');
check(str_contains($mainJs, "fetch('/__gate/logout'"), 'el botón Salir llama al cierre de sesión');
check(str_contains($mainJs, "if (mode !== 'embed')"), 'Salir solo en el acceso independiente');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
