<?php
declare(strict_types=1);

/**
 * Unit tests for WorkerSessionRebuildPlanner (F198).
 *
 * Run: php tests/Unit/WorkerSessionRebuildPlannerTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Workers\WorkerSessionRebuildPlanner;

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

function scan(int $aeId, string $at, int $sid): array
{
    return ['ae_id' => $aeId, 'occurred_at' => $at, 'worker_session_id' => $sid];
}

// T1: two scans 30 s apart → one group, keep the session.
$p = WorkerSessionRebuildPlanner::plan(
    [scan(1, '2026-12-01 10:00:00.000', 100), scan(2, '2026-12-01 10:00:30.000', 100)],
    [100 => ['exited_at' => null, 'exit_kind' => null]]
);
(count($p) === 1 && $p[0]['action'] === 'keep' && $p[0]['scan_count'] === 2)
    ? ok('T1: dos escaneos próximos → un grupo keep')
    : bad('T1', json_encode($p));

// T2: 121 s apart → two groups, second is new, first closed NEXT_ACCESS.
$p = WorkerSessionRebuildPlanner::plan(
    [scan(1, '2026-12-01 10:00:00.000', 100), scan(2, '2026-12-01 10:02:01.000', 100)],
    [100 => ['exited_at' => null, 'exit_kind' => null]]
);
(count($p) === 2
    && $p[0]['action'] === 'keep'
    && $p[0]['exit_kind'] === 'NEXT_ACCESS'
    && $p[0]['exited_at'] === '2026-12-01 10:02:01.000'
    && $p[1]['action'] === 'new'
    && $p[1]['exit_kind'] === null)
    ? ok('T2: 121 s → dos grupos, cierre inferido')
    : bad('T2', json_encode($p));

// T3: exactly 120 s apart → one group.
$p = WorkerSessionRebuildPlanner::plan(
    [scan(1, '2026-12-01 10:00:00.000', 100), scan(2, '2026-12-01 10:02:00.000', 100)],
    [100 => ['exited_at' => null, 'exit_kind' => null]]
);
(count($p) === 1)
    ? ok('T3: 120 s exactos → un grupo')
    : bad('T3', json_encode($p));

// T4: physical exit within group 1 is preserved.
$p = WorkerSessionRebuildPlanner::plan(
    [scan(1, '2026-12-01 10:00:00.000', 100), scan(2, '2026-12-01 12:00:00.000', 100)],
    [100 => ['exited_at' => '2026-12-01 10:30:00.000', 'exit_kind' => 'DOOR_EVENT']]
);
(count($p) === 2
    && $p[0]['exit_kind'] === 'DOOR_EVENT'
    && $p[0]['exited_at'] === '2026-12-01 10:30:00.000')
    ? ok('T4: salida física conservada')
    : bad('T4', json_encode($p));

// T5: three groups from one reused session → keep + new + new.
$p = WorkerSessionRebuildPlanner::plan(
    [
        scan(1, '2026-12-01 10:00:00.000', 100),
        scan(2, '2026-12-01 11:00:00.000', 100),
        scan(3, '2026-12-01 12:00:00.000', 100),
    ],
    [100 => ['exited_at' => null, 'exit_kind' => null]]
);
(count($p) === 3 && $p[0]['action'] === 'keep' && $p[1]['action'] === 'new' && $p[2]['action'] === 'new')
    ? ok('T5: tres grupos → keep + new + new')
    : bad('T5', json_encode($p));

// T6: last group with physical exit keeps it.
$p = WorkerSessionRebuildPlanner::plan(
    [scan(1, '2026-12-01 10:00:00.000', 100)],
    [100 => ['exited_at' => '2026-12-01 10:40:00.000', 'exit_kind' => 'EXIT_RULE']]
);
($p[0]['exit_kind'] === 'EXIT_RULE' && $p[0]['exited_at'] === '2026-12-01 10:40:00.000')
    ? ok('T6: único grupo con salida física')
    : bad('T6', json_encode($p));

// T7: empty input → empty plan.
(WorkerSessionRebuildPlanner::plan([], []) === [])
    ? ok('T7: sin escaneos → plan vacío')
    : bad('T7');

echo "\n  Result: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
