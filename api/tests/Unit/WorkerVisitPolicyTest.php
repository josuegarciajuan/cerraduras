<?php
declare(strict_types=1);

/**
 * Unit tests for WorkerVisitPolicy (F198).
 *
 * Run: php tests/Unit/WorkerVisitPolicyTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Workers\WorkerSession;
use App\Domain\Workers\WorkerVisitPolicy;

$pass = 0;
$fail = 0;

function ok(string $label): void
{
    global $pass;
    $pass++;
    echo "  PASS  {$label}\n";
}

function bad(string $label, string $detail = ''): void
{
    global $fail;
    $fail++;
    echo "  FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function vsession(int $id, int $workerId, int $roomId): WorkerSession
{
    return new WorkerSession($id, $workerId, $roomId, '2026-12-01 10:00:00.000', null, null, 'c', '', '');
}

$now = 1700000000;

// T1: no active visit → NEW.
$d = WorkerVisitPolicy::decide(null, null, $now);
($d['action'] === WorkerVisitPolicy::ACTION_NEW && $d['session'] === null)
    ? ok('T1: sin visita activa → NEW')
    : bad('T1: sin visita activa', json_encode($d));

// T2: 0 s → RETRY.
$d = WorkerVisitPolicy::decide(vsession(1, 172, 12), $now, $now);
($d['action'] === WorkerVisitPolicy::ACTION_RETRY)
    ? ok('T2: mismo instante → RETRY')
    : bad('T2: mismo instante', json_encode($d));

// T3: 119 s → RETRY.
$d = WorkerVisitPolicy::decide(vsession(1, 172, 12), $now - 119, $now);
($d['action'] === WorkerVisitPolicy::ACTION_RETRY)
    ? ok('T3: 119 s → RETRY')
    : bad('T3: 119 s', json_encode($d));

// T4: exactly 120 s → RETRY (inclusive).
$d = WorkerVisitPolicy::decide(vsession(1, 172, 12), $now - 120, $now);
($d['action'] === WorkerVisitPolicy::ACTION_RETRY)
    ? ok('T4: 120 s exactos → RETRY (inclusivo)')
    : bad('T4: 120 s exactos', json_encode($d));

// T5: 121 s → CLOSE_AND_NEW.
$d = WorkerVisitPolicy::decide(vsession(1, 172, 12), $now - 121, $now);
($d['action'] === WorkerVisitPolicy::ACTION_CLOSE_AND_NEW)
    ? ok('T5: 121 s → CLOSE_AND_NEW')
    : bad('T5: 121 s', json_encode($d));

// T6: active visit without usable last attempt → RETRY (fail-safe).
$d = WorkerVisitPolicy::decide(vsession(1, 172, 12), null, $now);
($d['action'] === WorkerVisitPolicy::ACTION_RETRY)
    ? ok('T6: última hora desconocida → RETRY (fail-safe)')
    : bad('T6: última hora desconocida', json_encode($d));

// T7: zero window disables retry except same instant.
$d = WorkerVisitPolicy::decide(vsession(1, 172, 12), $now - 1, $now, 0);
($d['action'] === WorkerVisitPolicy::ACTION_CLOSE_AND_NEW)
    ? ok('T7: ventana 0 y 1 s → CLOSE_AND_NEW')
    : bad('T7: ventana 0', json_encode($d));

// T8: toEpoch parses millisecond timestamp.
$e = WorkerVisitPolicy::toEpoch('2026-12-01 10:00:00.250');
($e !== null && $e === strtotime('2026-12-01 10:00:00 UTC'))
    ? ok('T8: toEpoch con milisegundos')
    : bad('T8: toEpoch con milisegundos', (string) $e);

// T9: toEpoch rejects invalid input.
(WorkerVisitPolicy::toEpoch('not-a-date') === null)
    ? ok('T9: toEpoch inválido → null')
    : bad('T9: toEpoch inválido');

echo "\n  Result: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
