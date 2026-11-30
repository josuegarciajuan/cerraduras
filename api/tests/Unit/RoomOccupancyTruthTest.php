<?php
declare(strict_types=1);

/**
 * F188 / RF-660…RF-665 — veredicto único de ocupación.
 *
 * Run: php tests/Unit/RoomOccupancyTruthTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelMap\RoomOccupancyTruth;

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

function verdict(array $input): string
{
    return RoomOccupancyTruth::evaluate($input)['verdict'];
}

echo "RoomOccupancyTruthTest (F188)\n";
echo str_repeat('=', 60) . "\n\n";

// ── Vacío confirmado ─────────────────────────────────────────────────
check(
    verdict([
        'device_state' => 'OK',
        'occupancy_state' => 'VACANT_CONFIRMED',
        'presence_state' => 'ABSENT',
        'presence_stale' => true,
        'presence_age_seconds' => 3600,
        'door_state' => 'CLOSED',
        'door_stale' => true,
        'door_age_seconds' => 1800,
    ]) === RoomOccupancyTruth::VACANT_CONFIRMED,
    'VACANT_CONFIRMED con presencia caducada sigue siendo vacío confirmado'
);

// ── Presencia fresca ─────────────────────────────────────────────────
check(
    verdict([
        'device_state' => 'OK',
        'occupancy_state' => 'OCCUPIED',
        'presence_state' => 'PRESENT',
        'presence_stale' => false,
        'presence_age_seconds' => 2,
        'door_state' => 'CLOSED',
        'door_stale' => false,
        'door_age_seconds' => 10,
    ]) === RoomOccupancyTruth::OCCUPIED_CONFIRMED,
    'presencia fresca → OCCUPIED_CONFIRMED'
);

// ── Presencia caducada: no se afirma dentro ──────────────────────────
$r = RoomOccupancyTruth::evaluate([
    'device_state' => 'OK',
    'occupancy_state' => 'OCCUPIED',
    'presence_state' => 'PRESENT',
    'presence_stale' => true,
    'presence_age_seconds' => 3600,
    'door_state' => 'CLOSED',
    'door_stale' => true,
    'door_age_seconds' => 3600,
]);
check($r['verdict'] === RoomOccupancyTruth::UNVERIFIABLE, 'PRESENT caducado → UNVERIFIABLE');
check($r['reason'] === 'presence_stale', 'motivo presence_stale');
check(RoomOccupancyTruth::isOccupied($r['verdict']) === false, 'UNVERIFIABLE no cuenta como ocupado');

// ── Contradicción estancia/ocupación ─────────────────────────────────
$r = RoomOccupancyTruth::evaluate([
    'device_state' => 'OK',
    'occupancy_state' => 'VACANT_CONFIRMED',
    'presence_state' => 'ABSENT',
    'presence_stale' => true,
    'presence_age_seconds' => 100000,
    'door_state' => 'CLOSED',
    'door_stale' => true,
    'door_age_seconds' => 2000,
    'stay' => [
        'status' => 'OVERSTAY',
        'entry_confirmed_at' => '2026-11-26 12:48:35.768',
        'exit_detected_at' => null,
    ],
]);
check($r['verdict'] === RoomOccupancyTruth::CONTRADICTION, 'estancia abierta + VACANT_CONFIRMED → CONTRADICTION');
check($r['open_stay'] === true, 'marca la estancia abierta');
check(RoomOccupancyTruth::isOccupied($r['verdict']) === false, 'una contradicción no pinta dentro');

// ── Estancia sin entrada ─────────────────────────────────────────────
$r = RoomOccupancyTruth::evaluate([
    'device_state' => 'OK',
    'occupancy_state' => 'DOOR_OPEN',
    'presence_state' => 'ABSENT',
    'presence_stale' => true,
    'presence_age_seconds' => 5000,
    'door_state' => 'OPEN',
    'door_stale' => true,
    'door_age_seconds' => 1000,
    'stay' => [
        'status' => 'OVERSTAY',
        'entry_confirmed_at' => null,
        'exit_detected_at' => null,
    ],
]);
check($r['verdict'] === RoomOccupancyTruth::NO_ENTRY, 'estancia sin entrada → NO_ENTRY');

// ── Puerta atascada ──────────────────────────────────────────────────
$r = RoomOccupancyTruth::evaluate([
    'device_state' => 'OK',
    'occupancy_state' => 'DOOR_OPEN',
    'presence_state' => 'ABSENT',
    'presence_stale' => true,
    'presence_age_seconds' => 5000,
    'door_state' => 'OPEN',
    'door_stale' => true,
    'door_age_seconds' => 300000,
]);
check($r['verdict'] === RoomOccupancyTruth::SENSOR_STUCK, 'puerta OPEN 73 h → SENSOR_STUCK');
check($r['reason'] === 'door_open_too_long', 'motivo door_open_too_long');

// ── Sin dispositivos ─────────────────────────────────────────────────
check(
    verdict(['device_state' => 'NO_DEVICES']) === RoomOccupancyTruth::NO_DEVICES,
    'sala sin pack → NO_DEVICES'
);

// ── Salas sin motor de ocupación: solo vacío con evidencia fresca ────
check(
    verdict([
        'device_state' => 'OK',
        'occupancy_state' => null,
        'presence_state' => 'ABSENT',
        'presence_stale' => false,
        'presence_age_seconds' => 3,
        'door_state' => 'CLOSED',
        'door_stale' => false,
        'door_age_seconds' => 30,
    ]) === RoomOccupancyTruth::VACANT_CONFIRMED,
    'sin motor: ABSENT fresca + puerta cerrada → vacío'
);

check(
    verdict([
        'device_state' => 'OK',
        'occupancy_state' => null,
        'presence_state' => 'ABSENT',
        'presence_stale' => true,
        'presence_age_seconds' => 300,
        'door_state' => 'CLOSED',
        'door_stale' => true,
        'door_age_seconds' => 300,
    ]) === RoomOccupancyTruth::UNVERIFIABLE,
    'sin motor y señal caducada → UNVERIFIABLE'
);

// ── Incertidumbre de ocupación ───────────────────────────────────────
$r = RoomOccupancyTruth::evaluate([
    'device_state' => 'OK',
    'occupancy_state' => 'OCCUPANCY_UNCERTAIN',
    'presence_state' => 'ABSENT',
    'presence_stale' => true,
    'presence_age_seconds' => 2500,
    'door_state' => 'CLOSED',
    'door_stale' => true,
    'door_age_seconds' => 2000,
]);
check($r['verdict'] === RoomOccupancyTruth::UNVERIFIABLE, 'OCCUPANCY_UNCERTAIN → UNVERIFIABLE');
check(str_contains($r['reason'], 'uncertain'), 'motivo de incertidumbre');

echo "\n" . str_repeat('=', 60) . "\n";
echo "passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
