<?php
declare(strict_types=1);

/**
 * F143 — estados de una ocupación física.
 *
 *   php tests/Unit/RoomOccupationStatusTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationStatus as S;

$passed = 0;
$failed = 0;

function pass(string $m): void { global $passed; $passed++; echo "  ✅ {$m}\n"; }
function fail(string $m, string $d = ''): void { global $failed; $failed++; echo "  ❌ {$m}" . ($d !== '' ? " — {$d}" : '') . "\n"; }
function c(bool $ok, string $m, string $d = ''): void { $ok ? pass($m) : fail($m, $d); }

echo "Ocupaciones físicas — estados (F143)\n";
echo str_repeat('=', 60) . "\n\n";

c(S::ENTRY_PENDING === 'ENTRY_PENDING', 'estado pendiente de entrada');
c(S::isOpen(S::ENTRY_PENDING) && S::isOpen(S::OCCUPIED), 'pendiente y ocupada son abiertas');
c(S::isOpen(S::VACANCY_VERIFY) && S::isOpen(S::UNCERTAIN), 'verificación e incierta son abiertas');
c(!S::isOpen(S::COMPLETED), 'completada no está abierta');
c(S::isClosed(S::ENTRY_NOT_CONFIRMED) && S::isClosed(S::MANUALLY_CLOSED), 'cierre por timeout y manual son cerrados');
c(count(S::open()) === 4, 'cuatro estados abiertos');
c(count(S::closed()) === 3, 'tres estados cerrados');

c(S::canTransition(S::ENTRY_PENDING, S::OCCUPIED), 'pendiente → ocupada');
c(S::canTransition(S::ENTRY_PENDING, S::ENTRY_NOT_CONFIRMED), 'pendiente → entrada no confirmada');
c(!S::canTransition(S::ENTRY_PENDING, S::COMPLETED), 'pendiente no salta a completada');
c(S::canTransition(S::OCCUPIED, S::VACANCY_VERIFY), 'ocupada → verificando vacío');
c(S::canTransition(S::VACANCY_VERIFY, S::OCCUPIED), 'verificando → ocupada (cancelación)');
c(S::canTransition(S::VACANCY_VERIFY, S::COMPLETED), 'verificando → completada');
c(!S::canTransition(S::COMPLETED, S::OCCUPIED), 'completada no se reabre');
c(!S::canTransition(S::ENTRY_NOT_CONFIRMED, S::OCCUPIED), 'entrada no confirmada no se reabre');
c(!S::canTransition(S::MANUALLY_CLOSED, S::OCCUPIED), 'cierre manual no se reabre');
c(S::canTransition(S::OCCUPIED, S::OCCUPIED), 'mismo estado es idempotente');

c(S::label(S::COMPLETED) === 'Completada', 'etiqueta completada');
c(S::label(S::ENTRY_NOT_CONFIRMED) === 'Acceso sin ocupación confirmada', 'etiqueta entrada no confirmada');
c(S::label('UNKNOWN') === 'UNKNOWN', 'estado desconocido no rompe');

// Una ocupación cerrada debe exigir una nueva fila, no una reapertura.
$closed = [S::COMPLETED, S::ENTRY_NOT_CONFIRMED, S::MANUALLY_CLOSED];
foreach ($closed as $state) {
    c(S::isClosed($state) && !S::canTransition($state, S::OCCUPIED), "{$state} exige nueva ocupación");
}

echo "\n" . str_repeat('=', 60) . "\n";
echo "Resultado: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
