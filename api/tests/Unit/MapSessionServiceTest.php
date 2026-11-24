<?php
declare(strict_types=1);

/**
 * F149 / RF-582 — sesión propia del plano (`map_session`).
 *
 * Sin base de datos: usa un secreto y un fichero de revocación temporales.
 *
 * Run: php tests/Unit/MapSessionServiceTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelMap\MapSessionService;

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

$revoked = sys_get_temp_dir() . '/f149-revoked-' . bin2hex(random_bytes(3)) . '.json';
$secret = bin2hex(random_bytes(32));
$service = new MapSessionService($secret, 12, $revoked);

echo "MapSessionServiceTest (F149 / RF-582)\n";
echo str_repeat('=', 60) . "\n\n";

// ── Emisión y validación ──────────────────────────────────────────────
$issued = $service->issue('gate', 1_800_000_000);
$token = $issued['token'];
$payload = $issued['payload'];
check(substr_count($token, '.') === 1, 'el token tiene dos partes');
check(($payload['v'] ?? 0) === MapSessionService::VERSION, 'versión del contrato');
check(strlen((string) $payload['csrf']) === 32, 'claim csrf de 32 hex');
check(($payload['exp'] - $payload['iat']) === 12 * 3600, 'TTL de 12 h');

$claims = $service->validate($token, 1_800_000_100);
check($claims !== null && $claims['jti'] === $payload['jti'], 'valida un token fresco');

// ── Caducidad ─────────────────────────────────────────────────────────
check($service->validate($token, $payload['exp'] + 1) === null, 'rechaza un token caducado');

// ── Manipulación ──────────────────────────────────────────────────────
$tampered = substr($token, 0, -4) . 'AAAA';
check($service->validate($tampered, 1_800_000_100) === null, 'rechaza una firma manipulada');
check($service->validate('basura', 1_800_000_100) === null, 'rechaza un token sin formato');
check($service->validate('', 1_800_000_100) === null, 'rechaza un token vacío');
check($service->validate(null, 1_800_000_100) === null, 'rechaza null');

// Otro secreto no valida el token.
$other = new MapSessionService(bin2hex(random_bytes(32)), 12, $revoked);
check($other->validate($token, 1_800_000_100) === null, 'otro secreto no valida el token');

// ── Revocación ────────────────────────────────────────────────────────
check(!$service->isRevoked($payload['jti']), 'la sesión no está revocada');
$service->revoke($payload['jti']);
check($service->isRevoked($payload['jti']), 'tras revocar, el jti consta como revocado');
check($service->validate($token, 1_800_000_100) === null, 'un token revocado no valida');

// ── Rol de acceso (F149.5) ────────────────────────────────────────────
$viewer = $service->issue('gate', 1_800_000_000);
check(($viewer['payload']['role'] ?? '') === MapSessionService::ROLE_VIEWER, 'por defecto la sesión es viewer');
check(!MapSessionService::canEdit($viewer['payload']), 'viewer no puede editar');

$editor = $service->issue('gate', 1_800_000_000, MapSessionService::ROLE_EDITOR);
check(($editor['payload']['role'] ?? '') === MapSessionService::ROLE_EDITOR, 'la sesión de edición lleva role=editor');
check(MapSessionService::canEdit($editor['payload']), 'editor puede editar');
$editorClaims = $service->validate($editor['token'], 1_800_000_100);
check($editorClaims !== null && MapSessionService::canEdit($editorClaims), 'el token de edición valida su rol');

$bogus = $service->issue('gate', 1_800_000_000, 'superadmin');
check(($bogus['payload']['role'] ?? '') === MapSessionService::ROLE_VIEWER, 'un rol desconocido degrada a viewer');
check(!MapSessionService::canEdit($bogus['payload']), 'un rol desconocido no concede edición');

check(!MapSessionService::canEdit(null), 'sin claims no hay edición');
check(!MapSessionService::canEdit([]), 'sin claim role no hay edición (sesiones F149 antiguas)');
check(MapSessionService::canEdit(['role' => 'editor']), 'claim role=editor concede edición');
check(MapSessionService::normalizeRole('EDITOR') === MapSessionService::ROLE_VIEWER, 'el rol es sensible a mayúsculas');

// ── Unicidad ──────────────────────────────────────────────────────────
$a = $service->issue('gate', 1_800_000_000);
$b = $service->issue('gate', 1_800_000_000);
check($a['token'] !== $b['token'], 'dos emisiones dan tokens distintos');
check($a['payload']['csrf'] !== $b['payload']['csrf'], 'cada sesión tiene su propio csrf');

// ── Cookie ────────────────────────────────────────────────────────────
$opts = $service->cookieOptions();
check($opts['httponly'] === true, 'cookie HttpOnly');
check($opts['secure'] === true, 'cookie Secure');
check($opts['samesite'] === 'Strict', 'cookie SameSite=Strict');
check($opts['path'] === '/', 'cookie Path=/');
check($service->cookieName() === 'map_session', 'nombre de cookie map_session');

// ── Configuración ─────────────────────────────────────────────────────
check($service->ttlSeconds() === 12 * 3600, 'ttlSeconds coherente');

@unlink($revoked);

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
