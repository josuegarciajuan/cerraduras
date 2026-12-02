<?php
declare(strict_types=1);

/**
 * bin/worker-session-rebuild.php — F198.
 *
 * Rebuilds employee visits (`worker_sessions`) from accepted, confirmed
 * accesses, using the same 120 s sliding window as the live path. Each group of
 * consecutive accesses (gap <= 120 s) becomes one visit. When a previous visit
 * has no consolidated physical exit, it is closed at the next group's first
 * access with `exit_kind=NEXT_ACCESS`.
 *
 * Default is --dry-run (no writes). --apply writes inside a transaction and
 * leaves a snapshot in api/run/. --rollback restores a snapshot.
 *
 * Usage:
 *   php bin/worker-session-rebuild.php --from=2026-11-10
 *   php bin/worker-session-rebuild.php --from=2026-11-10 --dry-run --json=api/run/f198.json
 *   php bin/worker-session-rebuild.php --from=2026-11-10 --apply
 *   php bin/worker-session-rebuild.php --rollback=api/run/f198-....json
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Workers\WorkerSessionRebuildPlanner;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = [
    'apply'    => false,
    'rollback' => null,
    'from'     => null,
    'to'       => null,
    'room'     => null,
    'worker'   => null,
    'json'     => null,
];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '--dry-run') {
        $opts['apply'] = false;
    } elseif ($arg === '-h' || $arg === '--help') {
        $opts['help'] = true;
    } elseif (preg_match('/^--from=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) {
        $opts['from'] = $m[1] . ' 00:00:00';
    } elseif (preg_match('/^--to=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) {
        $opts['to'] = $m[1] . ' 00:00:00';
    } elseif (preg_match('/^--room=(.+)$/', $arg, $m)) {
        $opts['room'] = trim($m[1]);
    } elseif (preg_match('/^--worker=(\d+)$/', $arg, $m)) {
        $opts['worker'] = (int) $m[1];
    } elseif (preg_match('/^--json=(.+)$/', $arg, $m)) {
        $opts['json'] = trim($m[1]);
    } elseif (preg_match('/^--rollback=(.+)$/', $arg, $m)) {
        $opts['rollback'] = trim($m[1]);
    } else {
        fwrite(STDERR, "[f198] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

if (!empty($opts['help'])) {
    echo "Uso: php bin/worker-session-rebuild.php --from=YYYY-MM-DD [--to=YYYY-MM-DD]\n";
    echo "     [--room=CODE] [--worker=ID] [--dry-run|--apply] [--json=PATH]\n";
    echo "     [--rollback=SNAPSHOT.json]\n";
    exit(0);
}

$pdo = PdoFactory::make();

if ($opts['rollback'] !== null) {
    exit(rollback($pdo, $opts['rollback']));
}

if ($opts['from'] === null) {
    fwrite(STDERR, "[f198] --from=YYYY-MM-DD es obligatorio\n");
    exit(2);
}

$from = $opts['from'];
$to   = $opts['to'] ?? gmdate('Y-m-d H:i:s');

// ---- Load accepted scans (unified: every key/NFC/master scan writes a
//      QR_VALIDATE access_event with worker_session_id). -------------------
$where = [
    "ae.kind = 'QR_VALIDATE'",
    "ae.result = 'OK'",
    'ae.worker_session_id IS NOT NULL',
    'ae.occurred_at >= :from',
    'ae.occurred_at < :to',
    "rt.code <> 'TIMBRADO'",
    // Only accesses with a confirmed opening for the same correlation.
    "EXISTS (SELECT 1 FROM access_events aeo
              WHERE aeo.correlation_id = ae.correlation_id
                AND aeo.kind = 'OPEN' AND aeo.result = 'OK'
                AND aeo.worker_session_id = ae.worker_session_id)",
];
$params = [':from' => $from, ':to' => $to];
if ($opts['room'] !== null) {
    $where[] = 'r.code = :room';
    $params[':room'] = $opts['room'];
}
if ($opts['worker'] !== null) {
    $where[] = 'ws.worker_id = :worker';
    $params[':worker'] = $opts['worker'];
}

$sql = 'SELECT ae.id AS ae_id, ae.occurred_at, ae.correlation_id,
               ae.worker_session_id, ws.worker_id, ws.room_id, r.code AS room_code
          FROM access_events ae
          JOIN worker_sessions ws ON ws.id = ae.worker_session_id
          JOIN rooms r ON r.id = ae.room_id
          JOIN room_types rt ON rt.id = r.room_type_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY ws.worker_id, ws.room_id, ae.occurred_at, ae.id';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$scans = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

// ---- Group scans by worker+room and plan -------------------------------
$buckets = [];
foreach ($scans as $scan) {
    $key = $scan['worker_id'] . ':' . $scan['room_id'];
    $buckets[$key]['room_code'] = $scan['room_code'];
    $buckets[$key]['scans'][] = [
        'ae_id'             => (int) $scan['ae_id'],
        'occurred_at'       => (string) $scan['occurred_at'],
        'worker_session_id' => (int) $scan['worker_session_id'],
    ];
}

$totalGroups = 0;
$totalNew = 0;
$totalInferred = 0;
$totalPhysical = 0;
$planByBucket = [];

foreach ($buckets as $key => $bucket) {
    $sessionIds = array_values(array_unique(array_map(
        static fn(array $s): int => (int) $s['worker_session_id'],
        $bucket['scans']
    )));
    $sessionMeta = loadSessionMeta($pdo, $sessionIds);
    $plan = WorkerSessionRebuildPlanner::plan($bucket['scans'], $sessionMeta);

    foreach ($plan as $row) {
        $totalGroups++;
        if ($row['action'] === 'new') {
            $totalNew++;
        }
        if ($row['exit_kind'] === 'NEXT_ACCESS') {
            $totalInferred++;
        } elseif ($row['exit_kind'] !== null) {
            $totalPhysical++;
        }
    }

    $planByBucket[$key] = [
        'room_code' => $bucket['room_code'],
        'worker_id' => (int) explode(':', $key)[0],
        'room_id'   => (int) explode(':', $key)[1],
        'plan'      => $plan,
    ];
}

$report = [
    'version'    => 1,
    'generated'  => gmdate('c'),
    'from'       => $from,
    'to'         => $to,
    'rooms'      => $opts['room'],
    'worker'     => $opts['worker'],
    'totals'     => [
        'scans'          => count($scans),
        'groups'         => $totalGroups,
        'new_visits'     => $totalNew,
        'inferred_exits' => $totalInferred,
        'physical_exits' => $totalPhysical,
    ],
    'buckets'    => $planByBucket,
];

echo "[f198] from={$from} to={$to}\n";
echo sprintf(
    "[f198] scans=%d groups=%d new=%d inferred=%d physical=%d\n",
    count($scans),
    $totalGroups,
    $totalNew,
    $totalInferred,
    $totalPhysical
);
foreach ($planByBucket as $b) {
    echo sprintf(
        "  %-12s worker=%d groups=%d\n",
        $b['room_code'],
        $b['worker_id'],
        count($b['plan'])
    );
}

if ($opts['json'] !== null) {
    $dir = dirname($opts['json']);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    file_put_contents($opts['json'], json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    echo "[f198] informe escrito en {$opts['json']}\n";
}

if (!$opts['apply']) {
    echo "[f198] modo dry-run: no se ha escrito nada. Usa --apply para aplicar.\n";
    exit(0);
}

// ---- Apply -------------------------------------------------------------
exit(apply($pdo, $planByBucket, $opts));

// ========================================================================

/** @param list<int> $ids @return array<int,array{exited_at:?string, exit_kind:?string}> */
function loadSessionMeta(PDO $pdo, array $ids): array
{
    if ($ids === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, exited_at, exit_kind FROM worker_sessions WHERE id IN ($in)");
    $stmt->execute($ids);
    $meta = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $meta[(int) $row['id']] = [
            'exited_at' => $row['exited_at'] !== null ? (string) $row['exited_at'] : null,
            'exit_kind' => $row['exit_kind'] !== null ? (string) $row['exit_kind'] : null,
        ];
    }
    return $meta;
}

/**
 * @param array<string,array{room_code:string,worker_id:int,room_id:int,plan:list<array<string,mixed>>}> $planByBucket
 * @param array<string,mixed> $opts
 */
function apply(PDO $pdo, array $planByBucket, array $opts): int
{
    $allAeIds = [];
    $allSessionIds = [];
    foreach ($planByBucket as $b) {
        foreach ($b['plan'] as $row) {
            $allSessionIds[] = $row['source_session_id'];
            foreach ($row['ae_ids'] as $id) {
                $allAeIds[] = $id;
            }
        }
    }
    $allSessionIds = array_values(array_unique($allSessionIds));
    $allAeIds = array_values(array_unique($allAeIds));

    $snapshot = buildSnapshot($pdo, $allSessionIds, $allAeIds);
    $snapshot['from'] = $opts['from'];
    $snapshot['to'] = $opts['to'];

    $pdo->beginTransaction();
    $created = [];
    try {
        foreach ($planByBucket as $b) {
            foreach ($b['plan'] as $row) {
                if ($row['action'] === 'keep') {
                    $targetId = (int) $row['source_session_id'];
                    $upd = $pdo->prepare(
                        'UPDATE worker_sessions SET entered_at=:e, exited_at=:x, exit_kind=:k WHERE id=:id'
                    );
                    $upd->execute([
                        ':e' => $row['entered_at'],
                        ':x' => $row['exited_at'],
                        ':k' => $row['exit_kind'],
                        ':id' => $targetId,
                    ]);
                } else {
                    $firstAe = (int) $row['ae_ids'][0];
                    $corr = correlationOf($pdo, $firstAe);
                    $ins = $pdo->prepare(
                        'INSERT INTO worker_sessions (worker_id, room_id, entered_at, exited_at, exit_kind, correlation_id)
                         VALUES (:w, :r, :e, :x, :k, :c)'
                    );
                    $ins->execute([
                        ':w' => $b['worker_id'],
                        ':r' => $b['room_id'],
                        ':e' => $row['entered_at'],
                        ':x' => $row['exited_at'],
                        ':k' => $row['exit_kind'],
                        ':c' => $corr,
                    ]);
                    $targetId = (int) $pdo->lastInsertId();
                    $created[] = $targetId;
                }
                reassignScans($pdo, $row['ae_ids'], $targetId);
            }
        }
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, "[f198] ERROR en apply: " . $e->getMessage() . "\n");
        return 1;
    }

    $snapshot['created_session_ids'] = $created;
    if (!is_dir(__DIR__ . '/../run')) {
        @mkdir(__DIR__ . '/../run', 0775, true);
    }
    $path = $opts['json'] !== null
        ? preg_replace('/\.json$/', '', $opts['json']) . '.snapshot.json'
        : __DIR__ . '/../run/worker-session-rebuild-' . gmdate('Ymd\THis\Z') . '.snapshot.json';
    file_put_contents($path, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    echo sprintf("[f198] aplicado: %d visitas nuevas; snapshot=%s\n", count($created), $path);
    return 0;
}

/** @param list<int> $sessionIds @param list<int> $aeIds */
function buildSnapshot(PDO $pdo, array $sessionIds, array $aeIds): array
{
    return [
        'version'     => 1,
        'created_at'  => gmdate('c'),
        'sessions'    => selectIn($pdo, '*', 'worker_sessions', 'id', $sessionIds),
        'access_events' => selectColumnsIn($pdo, 'id, worker_session_id', 'access_events', 'id', $aeIds),
        'key_access_events' => selectColumnsBySession($pdo, 'id, worker_session_id, correlation_id', 'key_access_events', $sessionIds),
        'warehouse_visits' => selectColumnsBySession($pdo, 'id, worker_session_id, correlation_id', 'warehouse_visits', $sessionIds),
        'room_occupation_participants' => selectColumnsBySession($pdo, 'id, worker_session_id', 'room_occupation_participants', $sessionIds),
    ];
}

/** @param list<int> $ids */
function selectIn(PDO $pdo, string $cols, string $table, string $col, array $ids): array
{
    if ($ids === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT $cols FROM $table WHERE $col IN ($in)");
    $stmt->execute($ids);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/** @param list<int> $ids */
function selectColumnsIn(PDO $pdo, string $cols, string $table, string $col, array $ids): array
{
    return selectIn($pdo, $cols, $table, $col, $ids);
}

/** Row-safe helper for tables that may/may not have correlation_id. */
function selectColumnsBySession(PDO $pdo, string $cols, string $table, array $sessionIds): array
{
    if ($sessionIds === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($sessionIds), '?'));
    try {
        $stmt = $pdo->prepare("SELECT $cols FROM $table WHERE worker_session_id IN ($in)");
        $stmt->execute($sessionIds);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (\Throwable $e) {
        return [];
    }
}

function correlationOf(PDO $pdo, int $aeId): ?string
{
    $stmt = $pdo->prepare('SELECT correlation_id FROM access_events WHERE id = :id');
    $stmt->execute([':id' => $aeId]);
    $v = $stmt->fetchColumn();
    return $v === false || $v === null || $v === '' ? null : (string) $v;
}

/** @param list<int> $aeIds */
function reassignScans(PDO $pdo, array $aeIds, int $targetId): void
{
    if ($aeIds === []) {
        return;
    }
    $in = implode(',', array_fill(0, count($aeIds), '?'));
    $corrStmt = $pdo->prepare("SELECT DISTINCT correlation_id FROM access_events WHERE id IN ($in) AND correlation_id IS NOT NULL");
    $corrStmt->execute($aeIds);
    $correlations = array_map('strval', $corrStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);

    $upd = $pdo->prepare("UPDATE access_events SET worker_session_id = ? WHERE id IN ($in)");
    $upd->execute(array_merge([$targetId], $aeIds));

    // Move every event sharing the scan's correlation (QR_VALIDATE + OPEN and
    // any other kind) so the visit is internally consistent.
    foreach ($correlations as $corr) {
        try {
            $pdo->prepare('UPDATE access_events SET worker_session_id = :sid WHERE correlation_id = :c')
                ->execute([':sid' => $targetId, ':c' => $corr]);
        } catch (\Throwable $e) {
        }
        foreach (['key_access_events', 'warehouse_visits', 'room_occupation_participants'] as $table) {
            try {
                $u = $pdo->prepare("UPDATE $table SET worker_session_id = :sid WHERE correlation_id = :c");
                $u->execute([':sid' => $targetId, ':c' => $corr]);
            } catch (\Throwable $e) {
                // Tables without correlation_id are skipped silently.
            }
        }
    }
}

function rollback(PDO $pdo, string $path): int
{
    if (!is_file($path)) {
        fwrite(STDERR, "[f198] snapshot no encontrado: {$path}\n");
        return 2;
    }
    $snap = json_decode((string) file_get_contents($path), true);
    if (!is_array($snap) || ($snap['version'] ?? 0) !== 1) {
        fwrite(STDERR, "[f198] snapshot inválido\n");
        return 2;
    }

    $pdo->beginTransaction();
    try {
        foreach ($snap['access_events'] ?? [] as $row) {
            $pdo->prepare('UPDATE access_events SET worker_session_id = :s WHERE id = :id')
                ->execute([':s' => $row['worker_session_id'], ':id' => $row['id']]);
        }
        foreach (['key_access_events', 'warehouse_visits', 'room_occupation_participants'] as $table) {
            foreach ($snap[$table] ?? [] as $row) {
                try {
                    $pdo->prepare("UPDATE $table SET worker_session_id = :s WHERE id = :id")
                        ->execute([':s' => $row['worker_session_id'], ':id' => $row['id']]);
                } catch (\Throwable $e) {
                }
            }
        }
        // Restore original session columns.
        foreach ($snap['sessions'] ?? [] as $row) {
            $pdo->prepare(
                'UPDATE worker_sessions SET entered_at=:e, exited_at=:x, exit_kind=:k, correlation_id=:c WHERE id=:id'
            )->execute([
                ':e' => $row['entered_at'],
                ':x' => $row['exited_at'],
                ':k' => $row['exit_kind'],
                ':c' => $row['correlation_id'],
                ':id' => $row['id'],
            ]);
        }
        // Delete sessions created by the batch.
        foreach ($snap['created_session_ids'] ?? [] as $sid) {
            $pdo->prepare('DELETE FROM worker_sessions WHERE id = :id')->execute([':id' => (int) $sid]);
        }
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, "[f198] ERROR en rollback: " . $e->getMessage() . "\n");
        return 1;
    }

    echo "[f198] rollback aplicado desde {$path}\n";
    return 0;
}
