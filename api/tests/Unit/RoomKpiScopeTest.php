<?php
declare(strict_types=1);

/**
 * F149 / RF-584 — KPIs sin salas sin dispositivos.
 *
 * RoomKpiScope es puro: decide qué salas cuentan y cuáles se cuentan aparte
 * como «sin dispositivos». No toca la BD.
 *
 * Run: php tests/Unit/RoomKpiScopeTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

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

echo "RoomKpiScopeTest (F149 / RF-584)\n";
echo str_repeat('=', 60) . "\n\n";

// ── Sala STANDARD sin pack → sin dispositivos ─────────────────────────
check(RoomKpiScope::isNoDevices(null, 'STANDARD'), 'STANDARD sin pack → sin dispositivos');
check(!RoomKpiScope::countsInKpis(null, 'STANDARD'), 'STANDARD sin pack no cuenta en KPIs');
check(RoomKpiScope::deviceState(null, 'STANDARD') === 'NO_DEVICES', 'device_state NO_DEVICES');

// ── Sala STANDARD con pack → cuenta ───────────────────────────────────
check(!RoomKpiScope::isNoDevices(977, 'STANDARD'), 'STANDARD con pack → operativa');
check(RoomKpiScope::countsInKpis(977, 'STANDARD'), 'STANDARD con pack cuenta en KPIs');
check(RoomKpiScope::deviceState(977, 'STANDARD') === 'OK', 'device_state OK');

// ── Almacén y timbrado nunca se excluyen ──────────────────────────────
check(!RoomKpiScope::isNoDevices(null, 'ALMACEN_BEBIDAS'), 'almacén sin pack sigue contando');
check(RoomKpiScope::countsInKpis(null, 'ALMACEN_BEBIDAS'), 'almacén entra en KPIs');
check(!RoomKpiScope::isNoDevices(null, 'TIMBRADO'), 'timbrado sin pack sigue contando');
check(RoomKpiScope::countsInKpis(null, 'TIMBRADO'), 'timbrado entra en KPIs');

// ── Robustez de entrada ───────────────────────────────────────────────
check(RoomKpiScope::isNoDevices(null, 'standard'), 'tipo en minúsculas');
check(RoomKpiScope::isNoDevices(null, ' STANDARD '), 'tipo con espacios');
check(RoomKpiScope::isNoDevices(0, 'STANDARD'), 'pack_id 0 tratado como ausente');
check(!RoomKpiScope::isNoDevices(null, ''), 'tipo vacío no se excluye (fail-safe)');
check(!RoomKpiScope::isNoDevices(null, null), 'tipo null no se excluye (fail-safe)');
check(!RoomKpiScope::isNoDevices(null, 'SUITE'), 'otro tipo sin pack no se excluye');

// ── SQL equivalente ───────────────────────────────────────────────────
check(
    RoomKpiScope::sqlNoDevices() === "(r.`pack_id` IS NULL AND rt.`code` = 'STANDARD')",
    'sqlNoDevices por defecto'
);
check(
    RoomKpiScope::sqlNoDevices('rooms', 'types') === "(rooms.`pack_id` IS NULL AND types.`code` = 'STANDARD')",
    'sqlNoDevices con alias'
);

// ── Constantes ────────────────────────────────────────────────────────
check(RoomKpiScope::DEVICE_STATE_NO_DEVICES === 'NO_DEVICES', 'constante NO_DEVICES');
check(RoomKpiScope::DEVICE_STATE_OK === 'OK', 'constante OK');

// ── Integración con la analítica (estático) ───────────────────────────
$root = dirname(__DIR__, 2);
$analytics = (string) file_get_contents($root . '/src/Http/Controllers/AnalyticsController.php');
check(str_contains($analytics, 'RoomKpiScope::sqlNoDevices'), 'overview usa sqlNoDevices');
check(str_contains($analytics, "'rooms_no_devices'"), 'overview expone rooms_no_devices');
check(str_contains($analytics, "'kpi_eligible'"), 'analytics/rooms expone kpi_eligible');
check(str_contains($analytics, "'device_state'"), 'analytics/live expone device_state');
check(
    str_contains($analytics, "'rooms_kpi'"),
    'analytics/live expone rooms_kpi'
);

$panel = (string) file_get_contents($root . '/public/panel/assets/panel-v2.js');
check(str_contains($panel, "x.kpi_eligible !== false"), 'el panel filtra los KPIs');
check(str_contains($panel, "v2Kpi('Sin dispositivos'"), 'el panel muestra «Sin dispositivos»');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
