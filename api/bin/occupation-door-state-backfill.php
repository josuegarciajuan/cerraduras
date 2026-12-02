<?php
declare(strict_types=1);

/**
 * bin/occupation-door-state-backfill.php — F199.1.
 *
 * Rellena el estado físico de las filas de puerta históricas:
 * `DOOR_MOVEMENT` → `DOOR_OPENED` / `DOOR_CLOSED`, usando el evento de
 * presencia vinculado (`presence_events.sensor='PROXIMITY'`). Antes de F199
 * todas las filas se guardaban como movimiento sin estado y la cronología del
 * panel no podía decir si la puerta se abrió o se cerró.
 *
 * Sin `--apply` no escribe nada. Con `--apply` guarda un snapshot en
 * `api/run/`, actualiza en una transacción y deja `audit_log`.
 *
 * Uso:
 *   php bin/occupation-door-state-backfill.php
 *   php bin/occupation-door-state-backfill.php --room=HOTEL1
 *   php bin/occupation-door-state-backfill.php --json=/tmp/f1991.json
 *   php bin/occupation-door-state-backfill.php --apply
 *   php bin/occupation-door-state-backfill.php --rollback=api/run/f1991-....json
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationDoorStatePlanner;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = ['apply' => false];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '--dry-run') {
        $opts['apply'] = false;
    } elseif ($arg === '-h' || $arg === '--help') {
        $opts['help'] = true;
    } elseif (preg_match('/^--room=(.+)$/', $arg, $m)) {
        $opts['room'] = trim($m[1]);
    } elseif (preg_match('/^--json=(.+)$/', $arg, $m)) {
        $opts['json'] = trim($m[1]);
    } elseif (preg_match('/^--rollback=(.+)$/', $arg, $m)) {
        $opts['rollback'] = trim($m[1]);
    } else {
        fwrite(STDERR, "[occupation-door-state-backfill] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

if (!empty($opts['help'])) {
    echo "Uso: php bin/occupation-door-state-backfill.php [--dry-run|--apply]\n";
    echo "     [--room=CODE] [--json=PATH] [--rollback=SNAPSHOT.json]\n";
    exit(0);
}

$pdo = PdoFactory::make();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$runDir = __DIR__ . '/../run';
if (!is_dir($runDir)) {
    mkdir($runDir, 0775, true);
}

// ── Rollback ───────────────────────────────────────────────────────────────
if (isset($opts['rollback'])) {
    $path = $opts['rollback'];
    if (!is_file($path)) {
        fwrite(STDERR, "[occupation-door-state-backfill] snapshot no encontrado: {$path}\n");
        exit(2);
    }
    $snap = json_decode((string) file_get_contents($path), true);
    $rows = is_array($snap['rows'] ?? null) ? $snap['rows'] : [];
    if ($rows === []) {
        fwrite(STDERR, "[occupation-door-state-backfill] snapshot sin filas\n");
        exit(2);
    }
    $restored = 0;
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'UPDATE room_occupation_events
                SET event_type = :type, meta_json = :meta
              WHERE id = :id'
        );
        foreach ($rows as $row) {
            $stmt->execute([
                ':type' => (string) $row['from'],
                ':meta' => $row['meta_json'] === null ? null : (string) $row['meta_json'],
                ':id' => (int) $row['id'],
            ]);
            $restored += $stmt->rowCount();
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, "[occupation-door-state-backfill] rollback falló: {$e->getMessage()}\n");
        exit(1);
    }
    echo "Restauradas {$restored} filas desde {$path}\n";
    exit(0);
}

// ── Plan ───────────────────────────────────────────────────────────────────
$where = [
    "e.event_type = 'DOOR_MOVEMENT'",
    "pe.sensor = 'PROXIMITY'",
    "pe.value IN ('OPEN','CLOSED')",
];
$params = [];
if (isset($opts['room']) && $opts['room'] !== '') {
    $where[] = 'r.code = :room';
    $params[':room'] = $opts['room'];
}
$stmt = $pdo->prepare(
    'SELECT e.id, e.event_type, e.meta_json,
            pe.sensor AS presence_sensor, pe.value AS presence_value
       FROM room_occupation_events e
       JOIN presence_events pe ON pe.id = e.presence_event_id
       JOIN room_occupations o ON o.id = e.occupation_id
       JOIN rooms r ON r.id = o.room_id
      WHERE ' . implode(' AND ', $where) . '
      ORDER BY e.id ASC'
);
$stmt->execute($params);
$candidates = $stmt->fetchAll();
$plan = OccupationDoorStatePlanner::plan($candidates);
$summary = OccupationDoorStatePlanner::summary($plan);

$byId = [];
foreach ($candidates as $row) {
    $byId[(int) $row['id']] = $row;
}

echo "Filas DOOR_MOVEMENT con evidencia de presencia: " . count($candidates) . "\n";
echo "Plan: {$summary['total']} (aperturas={$summary['opened']}, cierres={$summary['closed']})\n";

if (!$opts['apply']) {
    foreach (array_slice($plan, 0, 10) as $entry) {
        echo "  #{$entry['id']} {$entry['from']} -> {$entry['to']}\n";
    }
    if (count($plan) > 10) {
        echo '  … y ' . (count($plan) - 10) . " más\n";
    }
    echo "Dry-run: no se ha escrito nada. Usa --apply para aplicar.\n";
    if (isset($opts['json'])) {
        file_put_contents($opts['json'], json_encode([
            'mode' => 'dry-run',
            'summary' => $summary,
            'plan' => $plan,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
        echo "Informe: {$opts['json']}\n";
    }
    exit(0);
}

if ($plan === []) {
    echo "Nada que migrar.\n";
    exit(0);
}

// ── Snapshot ───────────────────────────────────────────────────────────────
$snapPath = (realpath($runDir) ?: $runDir) . '/f1991-door-state-' . gmdate('Ymd\THis\Z') . '.json';
$snapRows = [];
foreach ($plan as $entry) {
    $row = $byId[$entry['id']];
    $snapRows[] = [
        'id' => $entry['id'],
        'from' => $row['event_type'],
        'to' => $entry['to'],
        'meta_json' => $row['meta_json'],
    ];
}
file_put_contents($snapPath, json_encode([
    'generated_at' => gmdate('c'),
    'summary' => $summary,
    'rows' => $snapRows,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");

// ── Apply ──────────────────────────────────────────────────────────────────
$updated = 0;
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare(
        "UPDATE room_occupation_events
            SET event_type = :to,
                meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()), '$.door_state', :state)
          WHERE id = :id AND event_type = 'DOOR_MOVEMENT'"
    );
    foreach ($plan as $entry) {
        $stmt->execute([
            ':to' => $entry['to'],
            ':state' => $entry['door_state'],
            ':id' => $entry['id'],
        ]);
        $updated += $stmt->rowCount();
    }
    $pdo->prepare(
        'INSERT INTO audit_log
            (scope, action, entity, entity_id, correlation_id, payload_json)
         VALUES (:scope, :action, :entity, :entity_id, :corr, :payload)'
    )->execute([
        ':scope' => 'occupations',
        ':action' => 'occupation_door_state_backfilled',
        ':entity' => 'room_occupation_event',
        ':entity_id' => null,
        // `audit_log.correlation_id` es NOT NULL CHAR(26): se usa un ULID-like.
        ':corr' => bin2hex(random_bytes(13)),
        ':payload' => json_encode([
            'summary' => $summary,
            'snapshot' => basename($snapPath),
        ], JSON_UNESCAPED_UNICODE),
    ]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "[occupation-door-state-backfill] apply falló: {$e->getMessage()}\n");
    exit(1);
}

echo "Actualizadas {$updated} filas. Snapshot: {$snapPath}\n";
if (isset($opts['json'])) {
    file_put_contents($opts['json'], json_encode([
        'mode' => 'apply',
        'updated' => $updated,
        'summary' => $summary,
        'snapshot' => $snapPath,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
    echo "Informe: {$opts['json']}\n";
}
