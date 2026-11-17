<?php
declare(strict_types=1);

/**
 * F141: transiciones de salida → acciones de cámara del hotel (puro).
 *
 *   php tests/Unit/HotelCameraExitTransitionTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelCameras\HotelCameraExitTransition as T;
use App\Domain\Presence\StandardOccupancyPolicy as P;

$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg, string $detail = ''): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function same(string $name, mixed $expected, mixed $got): void
{
    $expected === $got ? pass($name) : fail($name, 'expected=' . json_encode($expected) . ' got=' . json_encode($got));
}

same(
    'OCCUPIED → EXIT_VERIFY inicia intento',
    [T::ACTION_START],
    T::actionsFor(P::STATE_OCCUPIED, P::STATE_EXIT_VERIFY)
);
same(
    'DOOR_OPEN → EXIT_VERIFY inicia intento',
    [T::ACTION_START],
    T::actionsFor(P::STATE_DOOR_OPEN, P::STATE_EXIT_VERIFY)
);
same(
    'ENTRY_VERIFY → EXIT_VERIFY inicia intento',
    [T::ACTION_START],
    T::actionsFor(P::STATE_ENTRY_VERIFY, P::STATE_EXIT_VERIFY)
);
same(
    'EXIT_VERIFY → VACANT_CONFIRMED confirma',
    [T::ACTION_CONFIRM],
    T::actionsFor(P::STATE_EXIT_VERIFY, P::STATE_VACANT_CONFIRMED)
);
same(
    'EXIT_VERIFY → OCCUPIED conserva intento',
    [T::ACTION_CANCEL],
    T::actionsFor(P::STATE_EXIT_VERIFY, P::STATE_OCCUPIED)
);
same(
    'EXIT_VERIFY → OCCUPANCY_UNCERTAIN conserva intento',
    [T::ACTION_CANCEL],
    T::actionsFor(P::STATE_EXIT_VERIFY, P::STATE_OCCUPANCY_UNCERTAIN)
);
same(
    'EXIT_VERIFY → EXIT_VERIFY no repite',
    [],
    T::actionsFor(P::STATE_EXIT_VERIFY, P::STATE_EXIT_VERIFY)
);
same(
    'VACANT_CONFIRMED → OCCUPIED no genera salida',
    [],
    T::actionsFor(P::STATE_VACANT_CONFIRMED, P::STATE_OCCUPIED)
);
same(
    'OCCUPIED → VACANT_CONFIRMED (sin pasar por EXIT_VERIFY) no genera salida',
    [],
    T::actionsFor(P::STATE_OCCUPIED, P::STATE_VACANT_CONFIRMED)
);
same(
    'mismo estado no genera acciones',
    [],
    T::actionsFor(P::STATE_OCCUPIED, P::STATE_OCCUPIED)
);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
