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

// F188: el veredicto de ocupación forma parte del estado publicado.
$view['occupancy_truth'] = ['verdict' => 'UNVERIFIABLE', 'reason' => 'presence_stale'];
$withTruth = MapRoomViewBuilder::hash($view);
$view['occupancy_truth'] = ['verdict' => 'OCCUPIED_CONFIRMED', 'reason' => 'fresh_presence'];
check($withTruth !== MapRoomViewBuilder::hash($view), 'un cambio de veredicto cambia el hash');
unset($view['occupancy_truth']);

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
check(substr_count($src, '->rows(') <= 16, 'número acotado de consultas', (string) substr_count($src, '->rows('));

// ── Reutiliza las derivaciones del dashboard ──────────────────────────
check(str_contains($src, 'ExitRuleEvaluator::resolveGuardSeconds'), 'usa la guarda de salida del dashboard');
check(str_contains($src, 'KeyEpisodePolicy::derive'), 'usa el episodio de llave del dashboard');
check(str_contains($src, 'RadarFreshness::stale'), 'usa la frescura del radar');
check(str_contains($src, 'RoomKpiScope::deviceState'), 'usa el estado de dispositivos de F149');

// ── Sin estados inventados ────────────────────────────────────────────
check(str_contains($src, "['lock' => false, 'light' => false"), 'las salas sin dispositivos desactivan capacidades');
// F178: el plano no calcula la presencia: solo expone la decisión del motor.
check(str_contains($src, "presence_outcome_json"), 'expone la decisión de presencia del motor');
check(str_contains($src, 'KeyEpisodePolicy::derive('), 'deriva la fase de llave');
check(str_contains($src, '$presenceAfterKey'), 'pasa los eventos de puerta a la fase de llave (fix 👍)');
check(preg_match('/StandardOccupancyPolicy/', $src) === 0, 'no reimplementa la política de presencia');

// ── F178: campos nuevos de la vista ──────────────────────────────────
check(str_contains($src, "'slot_kind'"), 'expone el tipo de hueco');
check(str_contains($src, "'last_denied'"), 'expone el último acceso denegado');
check(str_contains($src, "'device_health'"), 'expone la salud de los dispositivos');
check(str_contains($src, "'anomalies' =>"), 'expone la lista de anomalías');
check(str_contains($src, 'valid_until'), 'el fin de estancia usa la validez del QR');

$hashView = [
    'room_id' => 1, 'code' => '201', 'live' => ['door_state' => 'CLOSED'],
    'devices' => [['kind' => 'LOCK', 'online' => true, 'last_seen_at' => '2026-11-25T10:00:00Z']],
    'hash' => 'x',
];
$h1 = MapRoomViewBuilder::hash($hashView);
$hashView['devices'][0]['last_seen_at'] = '2026-11-25T11:30:00Z';
check($h1 === MapRoomViewBuilder::hash($hashView), 'last_seen_at no reemite la sala');

// ── F178: servicio de repetición ─────────────────────────────────────
$replaySrc = (string) file_get_contents($root . '/src/Domain/HotelMap/MapReplayService.php');
check(str_contains($replaySrc, 'function replay'), 'MapReplayService expone replay()');
check(str_contains($replaySrc, 'MAX_RANGE_SECONDS'), 'limita el intervalo de repetición');
check(str_contains($replaySrc, 'room_state_transitions'), 'usa el historial de transiciones');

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

// ── F188: veracidad de ocupación ─────────────────────────────────────
$builder = (string) file_get_contents($root . '/src/Domain/HotelMap/MapRoomViewBuilder.php');
check(str_contains($builder, 'RoomOccupancyTruth::evaluate'), 'el builder usa el veredicto único');
check(str_contains($builder, "'occupancy_truth'"), 'el contrato publica occupancy_truth');
check(str_contains($builder, 'RoomOccupancyTruth::isOccupied'), 'el contador de ocupados usa la verdad');
check(class_exists(\App\Domain\HotelMap\RoomOccupancyTruth::class), 'el dominio declara RoomOccupancyTruth');

// ── Sin Tuya ni pollers ───────────────────────────────────────────────
foreach (['MapRoomViewBuilder.php', 'MapStateService.php', 'MapStreamGate.php'] as $file) {
    $code = (string) file_get_contents($root . '/src/Domain/HotelMap/' . $file);
    check(!preg_match('/\btuya[_-]/i', $code), $file . ' sin Tuya');
    check(!preg_match('/setInterval|setTimeout/', $code), $file . ' sin temporizadores');
}

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
