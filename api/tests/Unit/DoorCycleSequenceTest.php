<?php
declare(strict_types=1);

/**
 * F104.3.2/RF-219.2 — análisis único de la secuencia de puerta.
 *
 * Regresión del incidente HOTEL1 (2026-11-24): un CLOSED republicado al
 * arrancar el intento hacía que el validador final contara 0 pares aunque la
 * UI ya mostraba 3/3.
 *
 * Run:
 *   php tests/Unit/DoorCycleSequenceTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Sensors\DoorCycleSequence;

$passed = 0;
$failed = 0;
function pass(string $m): void { global $passed; $passed++; echo "  ✅ {$m}\n"; }
function fail(string $m): void { global $failed; $failed++; echo "  ❌ {$m}\n"; }
function same(string $m, mixed $a, mixed $e): void
{
    if ($a === $e) { pass($m); return; }
    fail($m . ' — expected ' . var_export($e, true) . ', got ' . var_export($a, true));
}
function check(string $m, bool $c, string $d = ''): void
{
    $c ? pass($m) : fail($m . ($d ? " — {$d}" : ''));
}

/**
 * @param list<string> $values
 * @return list<array<string,mixed>>
 */
function seq(array $values, int $startMs = 0, bool $applied = true): array
{
    $out = [];
    foreach ($values as $i => $value) {
        $ts = $startMs + $i * 1500;
        $out[] = [
            'id' => $i + 1,
            'sensor' => 'PROXIMITY',
            'value' => $value,
            'occurred_at' => gmdate('Y-m-d H:i:s', intdiv($ts, 1000))
                . sprintf('.%03d', $ts % 1000),
            'applied' => $applied,
        ];
    }
    return $out;
}

function closes(int $pairs): array
{
    $out = [];
    for ($i = 0; $i < $pairs; $i++) {
        $out[] = 'OPEN';
        $out[] = 'CLOSED';
    }
    return $out;
}

echo "Door cycle sequence (F104.3.2)\n";

// ── Regresión exacta de HOTEL1 ──────────────────────────────────────────────
$hotel1 = DoorCycleSequence::analyze(seq(['CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED']));
same('HOTEL1: 3 pares', $hotel1['pairs'], 3);
same('HOTEL1: un cierre inicial ignorado', $hotel1['ignored_leading_closed'], 1);
same('HOTEL1: secuencia cruda intacta', $hotel1['raw_sequence'],
    ['CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED']);
same('HOTEL1: secuencia evaluada', $hotel1['evaluated_sequence'],
    ['OPEN', 'CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED']);
same('HOTEL1: alternancia válida', $hotel1['alternation_ok'], true);
same('HOTEL1: sin apertura pendiente', $hotel1['incomplete_pair'], false);
same('HOTEL1: completo', $hotel1['complete'], true);
same('HOTEL1: espera completa', $hotel1['waiting_for'], DoorCycleSequence::WAITING_COMPLETE);
same('HOTEL1: último valor', $hotel1['last_value'], 'CLOSED');
same('HOTEL1: tres ciclos con instantes', count($hotel1['cycles']), 3);
check('HOTEL1: cada ciclo tiene apertura y cierre',
    isset($hotel1['cycles'][0]['open_at'], $hotel1['cycles'][0]['close_at'])
    && $hotel1['cycles'][0]['open_at'] !== '' && $hotel1['cycles'][0]['close_at'] !== '');

// ── Varios cierres iniciales ───────────────────────────────────────────────
$twoLeading = DoorCycleSequence::analyze(seq(['CLOSED', 'CLOSED', 'CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED']));
same('tres cierres iniciales se ignoran', $twoLeading['ignored_leading_closed'], 3);
same('tres cierres iniciales: 3 pares', $twoLeading['pairs'], 3);
same('tres cierres iniciales: completo', $twoLeading['complete'], true);

// ── Sin cierre inicial ─────────────────────────────────────────────────────
$plain = DoorCycleSequence::analyze(seq(closes(3)));
same('sin cierre inicial: 0 ignorados', $plain['ignored_leading_closed'], 0);
same('sin cierre inicial: 3 pares', $plain['pairs'], 3);
same('sin cierre inicial: completo', $plain['complete'], true);

// ── Cuatro pares ───────────────────────────────────────────────────────────
$four = DoorCycleSequence::analyze(seq(closes(4)));
same('cuatro pares', $four['pairs'], 4);

// ── Apertura pendiente ─────────────────────────────────────────────────────
$open = DoorCycleSequence::analyze(seq(array_merge(closes(2), ['OPEN'])));
same('apertura pendiente: marcada', $open['incomplete_pair'], true);
same('apertura pendiente: espera cierre', $open['waiting_for'], DoorCycleSequence::WAITING_CLOSE);
same('apertura pendiente: no completa', $open['complete'], false);
same('apertura pendiente: alternancia sigue válida', $open['alternation_ok'], true);

// ── Secuencias inválidas ───────────────────────────────────────────────────
$doubleOpen = DoorCycleSequence::analyze(seq(['OPEN', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED']));
same('OPEN repetido: alternancia inválida', $doubleOpen['alternation_ok'], false);
same('OPEN repetido: índice', $doubleOpen['invalid_index'], 1);
same('OPEN repetido: esperado', $doubleOpen['invalid_expected'], 'CLOSED');
same('OPEN repetido: recibido', $doubleOpen['invalid_actual'], 'OPEN');
same('OPEN repetido: no completa', $doubleOpen['complete'], false);
same('OPEN repetido: no ofrece validar', $doubleOpen['waiting_for'], DoorCycleSequence::WAITING_OPEN);

$doubleClose = DoorCycleSequence::analyze(seq(['OPEN', 'CLOSED', 'CLOSED', 'OPEN', 'CLOSED']));
same('CLOSED repetido: alternancia inválida', $doubleClose['alternation_ok'], false);
same('CLOSED repetido: índice', $doubleClose['invalid_index'], 2);

// Un cierre repetido no debe ocultarse aunque ya haya tres pares completos.
$threeThenRepeat = DoorCycleSequence::analyze(seq(['OPEN', 'CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED', 'CLOSED']));
same('3 pares + CLOSED repetido: inválida', $threeThenRepeat['alternation_ok'], false);
same('3 pares + CLOSED repetido: no completa', $threeThenRepeat['complete'], false);

// ── Sin aperturas ──────────────────────────────────────────────────────────
$onlyClosed = DoorCycleSequence::analyze(seq(['CLOSED', 'CLOSED']));
same('solo cierres: 0 pares', $onlyClosed['pairs'], 0);
same('solo cierres: todo ignorado', $onlyClosed['ignored_leading_closed'], 2);
same('solo cierres: sin evaluar', $onlyClosed['evaluated_sequence'], []);
same('solo cierres: no completa', $onlyClosed['complete'], false);

$empty = DoorCycleSequence::analyze([]);
same('sin eventos: 0 pares', $empty['pairs'], 0);
same('sin eventos: secuencia vacía', $empty['raw_sequence'], []);
same('sin eventos: último nulo', $empty['last_value'], null);
same('sin eventos: no completa', $empty['complete'], false);

// ── Filtrado ───────────────────────────────────────────────────────────────
$notApplied = DoorCycleSequence::analyze(seq(['OPEN', 'CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED'], 0, false));
same('eventos no aplicados no cuentan', $notApplied['pairs'], 0);
same('eventos no aplicados: sin secuencia', $notApplied['raw_sequence'], []);

$mixed = seq(closes(3));
array_splice($mixed, 1, 0, [[
    'id' => 99,
    'sensor' => 'PRESENCE',
    'value' => 'PRESENT',
    'occurred_at' => '2026-11-24 15:03:32.000',
    'applied' => true,
]]);
$filtered = DoorCycleSequence::analyze($mixed);
same('eventos de presencia se ignoran', $filtered['pairs'], 3);
same('presencia: secuencia solo de puerta', $filtered['raw_sequence'],
    ['OPEN', 'CLOSED', 'OPEN', 'CLOSED', 'OPEN', 'CLOSED']);

$unknown = seq(['OPEN', 'CLOSED']);
$unknown[1]['value'] = 'MOVING';
same('valores no de puerta se ignoran', DoorCycleSequence::analyze($unknown)['pairs'], 0);

// ── Orden por milisegundos ─────────────────────────────────────────────────
$reordered = seq(['CLOSED', 'OPEN', 'CLOSED']);
$reordered = array_reverse($reordered);
$sorted = DoorCycleSequence::analyze($reordered);
same('se ordena por ocurrencia, no por llegada', $sorted['raw_sequence'], ['CLOSED', 'OPEN', 'CLOSED']);
same('orden por ms: 1 par', $sorted['pairs'], 1);

// Mismo instante: el desempate estable por id evita invertir el par.
$sameMs = [
    ['id' => 10, 'sensor' => 'PROXIMITY', 'value' => 'CLOSED', 'applied' => true,
        'occurred_at' => '2026-11-24 15:03:39.220'],
    ['id' => 9, 'sensor' => 'PROXIMITY', 'value' => 'OPEN', 'applied' => true,
        'occurred_at' => '2026-11-24 15:03:39.220'],
];
$tie = DoorCycleSequence::analyze($sameMs);
same('empate en ms: gana el id anterior', $tie['raw_sequence'], ['OPEN', 'CLOSED']);
same('empate en ms: 1 par', $tie['pairs'], 1);

echo "\nTotal: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
