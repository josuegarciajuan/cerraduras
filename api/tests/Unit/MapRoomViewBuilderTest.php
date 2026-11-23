<?php
declare(strict_types=1);

/**
 * F149 / RF-576, RF-577 — vista por sala del plano.
 *
 * Sin base de datos: comprueba el hash estable, el mapeo de `device_state`, la
 * forma del contrato y que el builder sea de lote (sin consultas por sala).
 * La paridad con `/live` sobre datos reales se verifica en el bloque HTTP.
 *
 * Run: php tests/Unit/MapRoomViewBuilderTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelMap\MapRoomViewBuilder;
use App\Domain\HotelMap\MapStateService;
use App\Domain\Rooms\RoomKpiScope;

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

$root = dirname(__DIR__, 2);

echo "MapRoomViewBuilderTest (F149 / RF-576/577)\n";
echo str_repeat('=', 60) . "\n\n";

$src = (string) file_get_contents($root . '/src/Domain/HotelMap/MapRoomViewBuilder.php');

// ── Hash estable ──────────────────────────────────────────────────────
$view = [
    'room_id' => 201,
    'code' => '201',
    'floor' => 2,
    'slot_key' => 'H01',
    'status' => 'FREE',
    'device_state' => 'NO_DEVICES',
    'live' => ['door_state' => 'CLOSED', 'door_age_seconds' => 10, 'presence_age_seconds' => 20],
    'occupancy' => ['state' => 'VACANT_CONFIRMED'],
    'light' => ['state' => 'OFF'],
    'hash' => 'x',
];
$h1 = MapRoomViewBuilder::hash($view);
$view['live']['door_age_seconds'] = 999;
$view['live']['presence_age_seconds'] = 12345;
$h2 = MapRoomViewBuilder::hash($view);
check($h1 === $h2, 'las edades no cambian el hash');
check(strlen($h1) === 16, 'hash de 16 caracteres');

$view['live']['door_state'] = 'OPEN';
check(MapRoomViewBuilder::hash($view) !== $h1, 'un cambio de estado sí cambia el hash');
check(MapRoomViewBuilder::hash($view) === MapRoomViewBuilder::hash($view), 'el hash es determinista');

// El hash no se incluye a sí mismo.
$withHash = $view;
$withHash['hash'] = 'otro';
check(MapRoomViewBuilder::hash($withHash) === MapRoomViewBuilder::hash($view), 'el campo hash no se autohashea');

// ── Device state ──────────────────────────────────────────────────────
check(RoomKpiScope::deviceState(null, 'STANDARD') === 'NO_DEVICES', 'sala sin pack → NO_DEVICES');
check(RoomKpiScope::deviceState(977, 'STANDARD') === 'OK', 'sala con pack → OK');

// ── Contrato de la vista ──────────────────────────────────────────────
foreach ([
    "'room_id'", "'code'", "'floor'", "'slot_key'", "'status'", "'capabilities'",
    "'device_state'", "'live'", "'occupancy'", "'key_episode'", "'light'", "'qr'",
    "'stay'", "'reservation'", "'occupation'", "'anomalies_open'", "'last_access'",
    "'exit_deadline'", "'cameras'", "'hash'",
] as $field) {
    check(str_contains($src, $field), 'contrato incluye ' . trim($field, "'"));
}

foreach (['lock', 'light', 'door', 'presence', 'camera'] as $cap) {
    check(str_contains($src, "'{$cap}' =>"), 'capabilities incluye ' . $cap);
}

// ── Lote, no N+1 ──────────────────────────────────────────────────────
check(
    substr_count($src, 'IN ({$in})') >= 6,
    'las consultas principales filtran por lote con IN (...)'
);
check(str_contains($src, 'FOR EACH') === false, 'sin bucles de consulta por sala');
check(substr_count($src, '->rows(') <= 14, 'número acotado de consultas', (string) substr_count($src, '->rows('));

// ── Reutiliza las derivaciones del dashboard ──────────────────────────
check(str_contains($src, 'ExitRuleEvaluator::resolveGuardSeconds'), 'usa la guarda de salida del dashboard');
check(str_contains($src, 'KeyEpisodePolicy::derive'), 'usa el episodio de llave del dashboard');
check(str_contains($src, 'RadarFreshness::stale'), 'usa la frescura del radar');
check(str_contains($src, 'RoomKpiScope::deviceState'), 'usa el estado de dispositivos de F149');

// ── Sin estados inventados ────────────────────────────────────────────
check(str_contains($src, "['lock' => false, 'light' => false"), 'las salas sin dispositivos desactivan capacidades');
check(str_contains($src, "presence_outcome_json") === false, 'no reimplementa la política de presencia');

// ── ETag ──────────────────────────────────────────────────────────────
$state = ['layout' => 'viavalentia', 'revision' => 3, 'template_version' => 1, 'rooms' => [
    ['hash' => 'aaa'], ['hash' => 'bbb'],
]];
$etag = MapStateService::etag($state);
check(str_starts_with($etag, 'W/"'), 'ETag débil');
check($etag === MapStateService::etag($state), 'ETag determinista');
$state['rooms'][0]['hash'] = 'ccc';
check($etag !== MapStateService::etag($state), 'un cambio de sala cambia la ETag');
$state2 = $state;
$state2['revision'] = 4;
check($etag !== MapStateService::etag($state2), 'un cambio de revisión cambia la ETag');

// ── Firma del servicio ────────────────────────────────────────────────
$service = (string) file_get_contents($root . '/src/Domain/HotelMap/MapStateService.php');
check(str_contains($service, 'function fingerprint'), 'el servicio expone fingerprint()');
check(str_contains($service, 'function state'), 'el servicio expone state()');
check(str_contains($service, 'CRC32'), 'el fingerprint usa un agregado barato');

// ── Sin Tuya ni pollers ───────────────────────────────────────────────
foreach (['MapRoomViewBuilder.php', 'MapStateService.php', 'MapStreamGate.php'] as $file) {
    $code = (string) file_get_contents($root . '/src/Domain/HotelMap/' . $file);
    check(!preg_match('/\btuya[_-]/i', $code), $file . ' sin Tuya');
    check(!preg_match('/setInterval|setTimeout/', $code), $file . ' sin temporizadores');
}

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
