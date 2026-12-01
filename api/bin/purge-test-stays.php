<?php
declare(strict_types=1);

/**
 * bin/purge-test-stays.php — F192
 *
 * Elimina las estancias que el runner de regresión creaba en habitaciones
 * reales (101/102). El runner insertaba estancias de dos formas:
 *
 *   1. POST /api/v1/qr, /api/v1/qr-test/create y /api/v1/qr-test/reset con
 *      `room_id=1` o `room_id=2` (estancias sin ninguna referencia VB6).
 *   2. INSERT directo en `stays` con `vb6_codtic=1` y `vb6_codcli=1`
 *      (bloques 21, 22, F41 y F42).
 *
 * Criterio (documentado y estable):
 *   - La sala tiene código en `--rooms` (por defecto 101,102).
 *   - Y se cumple una de estas dos firmas:
 *       a) todas las referencias VB6 son NULL (estancia emitida por QR de
 *          pruebas / emisión sin datos de reserva);
 *       b) `vb6_codtic = 1 AND vb6_codcli = 1 AND vb6_codalq IS NULL`
 *          (INSERT directo del runner).
 *
 * Las estancias con referencias VB6 reales (p. ej. `vb6_codalq` informado) NO
 * se tocan: se listan como excluidas para revisión manual.
 *
 * Uso:
 *   php bin/purge-test-stays.php [--rooms=101,102] [--demo-and-test-rooms]
 *                               [--from-idempotency] [--dry-run] [--apply]
 *                               [--json=PATH] [--rollback=PATH]
 *
 *   --dry-run    (por defecto) solo cuenta y lista una muestra.
 *   --apply      borra en una transacción y escribe el snapshot.
 *   --json=PATH  fichero de snapshot (por defecto api/run/test-stays-purge-<ts>.json).
 *   --rollback=PATH restaura estancias y dependencias desde el snapshot.
 *   --demo-and-test-rooms  añade las salas DEMO-* con la misma firma y las
 *                          claves de idempotencia de prueba.
 *   --from-idempotency     añade las estancias referenciadas por las claves de
 *                          idempotencia de la regresión en cualquier sala.
 *
 * Las claves de idempotencia de prueba se borran siempre, aunque su estancia ya
 * no exista (F194).
 *
 * Orden FK-safe:
 *   qr_credentials (RESTRICT) → debts (RESTRICT) →
 *   access_events / iot_sessions / anomalies / room_occupation_participants
 *   (SET NULL) → stays.
 *
 * Sin migración, sin Tuya y sin pollers.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Stays\TestStaySignature;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$argv = $_SERVER['argv'] ?? [];
$rooms = ['101', '102'];
$apply = false;
$jsonPath = null;
$rollbackPath = null;
$help = false;
$fromIdempotency = false;
$demoAndTestRooms = false;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif ($arg === '--dry-run') {
        $apply = false;
    } elseif ($arg === '--help' || $arg === '-h') {
        $help = true;
    } elseif (str_starts_with($arg, '--rooms=')) {
        $rooms = array_values(array_filter(array_map('trim', explode(',', substr($arg, 8))), static fn ($c) => $c !== ''));
    } elseif (str_starts_with($arg, '--json=')) {
        $jsonPath = substr($arg, 7);
    } elseif (str_starts_with($arg, '--rollback=')) {
        $rollbackPath = substr($arg, 11);
    } elseif ($arg === '--from-idempotency') {
        // Incluye estancias referenciadas por claves de idempotencia de la
        // regresión y de los simuladores, en cualquier sala.
        $fromIdempotency = true;
    } elseif ($arg === '--demo-and-test-rooms') {
        // Salas DEMO-* con la misma firma + claves de idempotencia (F194).
        $demoAndTestRooms = true;
        $fromIdempotency = true;
    } else {
        fwrite(STDERR, "Argumento no reconocido: {$arg}\n");
        exit(2);
    }
}

if ($help) {
    $prefixList = implode(', ', TestStaySignature::idempotencyPrefixes());
    echo <<<TXT
purge-test-stays.php — F192/F194

  --rooms=101,102     códigos de habitación a purgar (def. 101,102)
  --demo-and-test-rooms  añade DEMO-* (misma firma) y claves de idempotencia
  --dry-run           solo informa (por defecto)
  --apply             borra y escribe snapshot
  --json=PATH         ruta del snapshot
  --rollback=PATH     restaura desde un snapshot anterior
  --from-idempotency  añade las estancias emitidas por la regresión y los
                      simuladores en cualquier sala

Prefijos de idempotencia ({$prefixList}): se borran siempre, aunque su estancia
ya no exista.

Criterio de sala: estancias de esas salas sin referencias VB6 (todas NULL) o con
vb6_codtic=1 + vb6_codcli=1 + vb6_codalq NULL. Las que tengan referencias
VB6 reales no se tocan y se listan aparte.

TXT;
    exit(0);
}

if ($rooms === []) {
    fwrite(STDERR, "La lista de salas no puede estar vacía.\n");
    exit(2);
}

/** Marca de la estancia de prueba dentro del SQL (fuente única). */
const TEST_SIGNATURE = TestStaySignature::SQL;

$idempotencyPrefixes = TestStaySignature::idempotencyPrefixes();

/**
 * @param list<string> $rooms
 */
function roomCodesSql(array $rooms): string
{
    $quoted = array_map(static fn (string $c): string => "'" . str_replace("'", "''", $c) . "'", $rooms);
    return '(' . implode(',', $quoted) . ')';
}

/**
 * Divide una lista de enteros en trozos para el IN (...).
 *
 * @param list<int> $ids
 * @return list<string>
 */
function chunks(array $ids, int $size = 500): array
{
    $out = [];
    foreach (TestStaySignature::chunkIds($ids, $size) as $chunk) {
        $out[] = implode(',', array_map('intval', $chunk));
    }
    return $out;
}

/** @return list<array<string,mixed>> */
function fetchAll(PDO $pdo, string $sql): array
{
    $stmt = $pdo->query($sql);
    return $stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function fetchInt(PDO $pdo, string $sql): int
{
    $stmt = $pdo->query($sql);
    return $stmt === false ? 0 : (int) $stmt->fetchColumn();
}

function insertRow(PDO $pdo, string $table, array $row): void
{
    if ($row === []) {
        return;
    }
    $columns = array_keys($row);
    $placeholders = array_map(static fn (string $c): string => ':' . $c, $columns);
    $sql = 'INSERT IGNORE INTO `' . $table . '` (`' . implode('`,`', $columns) . '`) VALUES (' . implode(',', $placeholders) . ')';
    $stmt = $pdo->prepare($sql);
    $params = [];
    foreach ($row as $column => $value) {
        $params[':' . $column] = $value;
    }
    $stmt->execute($params);
}

$pdo = PdoFactory::make();
$codes = roomCodesSql($rooms);
// F194: --demo-and-test-rooms incluye las salas DEMO-* con la misma firma.
$roomScope = $demoAndTestRooms
    ? "(r.code IN {$codes} OR r.code LIKE 'DEMO-%')"
    : "r.code IN {$codes}";

// ---------------------------------------------------------------------------
// Rollback
// ---------------------------------------------------------------------------
if ($rollbackPath !== null) {
    if (!is_file($rollbackPath)) {
        fwrite(STDERR, "Snapshot no encontrado: {$rollbackPath}\n");
        exit(2);
    }
    $snapshot = json_decode((string) file_get_contents($rollbackPath), true);
    if (!is_array($snapshot) || !isset($snapshot['stays'])) {
        fwrite(STDERR, "Snapshot inválido: {$rollbackPath}\n");
        exit(2);
    }

    $pdo->beginTransaction();
    try {
        foreach ($snapshot['stays'] as $row) {
            insertRow($pdo, 'stays', $row);
        }
        foreach ($snapshot['qr_credentials'] ?? [] as $row) {
            insertRow($pdo, 'qr_credentials', $row);
        }
        foreach ($snapshot['debts'] ?? [] as $row) {
            insertRow($pdo, 'debts', $row);
        }
        foreach ($snapshot['access_events'] ?? [] as $row) {
            $pdo->prepare('UPDATE access_events SET stay_id = :sid WHERE id = :id')
                ->execute([':sid' => $row['stay_id'], ':id' => $row['id']]);
        }
        foreach ($snapshot['participants'] ?? [] as $row) {
            $pdo->prepare('UPDATE room_occupation_participants SET stay_id = :sid WHERE id = :id')
                ->execute([':sid' => $row['stay_id'], ':id' => $row['id']]);
        }
        foreach ($snapshot['iot_sessions'] ?? [] as $row) {
            $pdo->prepare('UPDATE iot_sessions SET stay_id = :sid WHERE room_id = :rid')
                ->execute([':sid' => $row['stay_id'], ':rid' => $row['room_id']]);
        }
        foreach ($snapshot['anomalies'] ?? [] as $row) {
            $pdo->prepare('UPDATE anomalies SET stay_id = :sid WHERE id = :id')
                ->execute([':sid' => $row['stay_id'], ':id' => $row['id']]);
        }
        foreach ($snapshot['idempotency_keys'] ?? [] as $row) {
            insertRow($pdo, 'idempotency_keys', $row);
        }
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, "Rollback fallido: " . $e->getMessage() . "\n");
        exit(1);
    }
    echo "Rollback aplicado desde {$rollbackPath}: " . count($snapshot['stays']) . " estancias restauradas.\n";
    exit(0);
}

// ---------------------------------------------------------------------------
// Selección
// ---------------------------------------------------------------------------
$testStays = fetchAll(
    $pdo,
    "SELECT s.*, r.code AS room_code
       FROM stays s
       JOIN rooms r ON r.id = s.room_id
      WHERE {$roomScope} AND " . TEST_SIGNATURE . '
      ORDER BY s.id'
);

if ($fromIdempotency) {
    $likesIdem = [];
    foreach ($idempotencyPrefixes as $prefix) {
        $likesIdem[] = "key_value LIKE '" . str_replace("'", "''", $prefix) . "%'";
    }
    $idemRows = fetchAll($pdo, 'SELECT key_value, response_body FROM idempotency_keys WHERE ' . implode(' OR ', $likesIdem));
    $originIds = [];
    foreach ($idemRows as $row) {
        $decoded = json_decode((string) ($row['response_body'] ?? ''), true);
        if (!is_array($decoded)) {
            continue;
        }
        foreach (['stay_id', 'id'] as $key) {
            if (isset($decoded[$key]) && is_numeric($decoded[$key])) {
                $originIds[] = (int) $decoded[$key];
            }
        }
    }
    $originIds = array_values(array_unique(array_filter($originIds, static fn (int $id): bool => $id > 0)));
    $known = array_map(static fn (array $r): int => (int) $r['id'], $testStays);
    foreach (chunks($originIds) as $in) {
        foreach (fetchAll($pdo, "SELECT s.*, r.code AS room_code FROM stays s JOIN rooms r ON r.id = s.room_id WHERE s.id IN ({$in}) ORDER BY s.id") as $row) {
            if (!in_array((int) $row['id'], $known, true)) {
                $testStays[] = $row;
                $known[] = (int) $row['id'];
            }
        }
    }
    usort($testStays, static fn (array $a, array $b): int => ((int) $a['id']) <=> ((int) $b['id']));
    $ids = array_map(static fn (array $row): int => (int) $row['id'], $testStays);
    $chunks = chunks($ids);
    echo "  origen idempotencia:   " . count($originIds) . " estancias referenciadas\n";
}

$excluded = fetchAll(
    $pdo,
    "SELECT s.id, r.code AS room_code, s.status, s.vb6_codtic, s.vb6_codalq,
            s.vb6_codcli, s.vb6_codhab_raw, s.created_at
       FROM stays s
       JOIN rooms r ON r.id = s.room_id
      WHERE {$roomScope} AND NOT " . TEST_SIGNATURE . '
      ORDER BY s.id'
);

$ids = array_map(static fn (array $row): int => (int) $row['id'], $testStays);
$chunks = chunks($ids);

$qrCredentials = [];
$debts = [];
$accessEvents = [];
$participants = [];
$iotSessions = [];
$anomalies = [];
foreach ($chunks as $in) {
    $qrCredentials = array_merge($qrCredentials, fetchAll($pdo, "SELECT * FROM qr_credentials WHERE stay_id IN ({$in})"));
    $debts = array_merge($debts, fetchAll($pdo, "SELECT * FROM debts WHERE stay_id IN ({$in})"));
    $accessEvents = array_merge($accessEvents, fetchAll($pdo, "SELECT id, stay_id FROM access_events WHERE stay_id IN ({$in})"));
    $participants = array_merge($participants, fetchAll($pdo, "SELECT id, stay_id FROM room_occupation_participants WHERE stay_id IN ({$in})"));
    $iotSessions = array_merge($iotSessions, fetchAll($pdo, "SELECT room_id, stay_id FROM iot_sessions WHERE stay_id IN ({$in})"));
    $anomalies = array_merge($anomalies, fetchAll($pdo, "SELECT id, stay_id FROM anomalies WHERE stay_id IN ({$in})"));
}

$likes = [];
foreach ($idempotencyPrefixes as $prefix) {
    $likes[] = "key_value LIKE '" . str_replace("'", "''", $prefix) . "%'";
}
$idempotencyKeys = fetchAll($pdo, 'SELECT * FROM idempotency_keys WHERE ' . implode(' OR ', $likes));

$snapshot = [
    'generated_at' => gmdate('c'),
    'rooms' => $rooms,
    'criteria' => 'sin referencias VB6 o vb6_codtic=1/vb6_codcli=1 sin codalq',
    'stays' => $testStays,
    'qr_credentials' => $qrCredentials,
    'debts' => $debts,
    'access_events' => $accessEvents,
    'participants' => $participants,
    'iot_sessions' => $iotSessions,
    'anomalies' => $anomalies,
    'idempotency_keys' => $idempotencyKeys,
];

echo "F192 · purga de estancias de prueba\n";
echo "  salas:                 " . implode(',', $rooms) . "\n";
echo "  estancias a borrar:    " . count($testStays) . "\n";
echo "  qr_credentials:        " . count($qrCredentials) . "\n";
echo "  debts:                 " . count($debts) . "\n";
echo "  access_events (FK):    " . count($accessEvents) . "\n";
echo "  ocupación (participa): " . count($participants) . "\n";
echo "  iot_sessions (FK):     " . count($iotSessions) . "\n";
echo "  anomalies (FK):        " . count($anomalies) . "\n";
echo "  idempotency_keys:      " . count($idempotencyKeys) . "\n";
echo "  excluidas (VB6 real):  " . count($excluded) . "\n";

if ($excluded !== []) {
    echo "  ⚠ Estancias NO purgadas (revisión manual):\n";
    foreach ($excluded as $row) {
        echo "    - id={$row['id']} room={$row['room_code']} status={$row['status']}"
            . " codtic={$row['vb6_codtic']} codalq={$row['vb6_codalq']}"
            . " codcli={$row['vb6_codcli']} codhab={$row['vb6_codhab_raw']}"
            . " created={$row['created_at']}\n";
    }
}

if (!$apply) {
    $sample = array_slice($testStays, 0, 5);
    if ($sample !== []) {
        echo "  muestra: " . implode(', ', array_map(static fn ($r) => $r['id'] . '/' . $r['room_code'], $sample)) . "\n";
    }
    echo "  (dry-run: no se ha modificado nada; usa --apply)\n";
    exit(0);
}

// ---------------------------------------------------------------------------
// Aplicar
// ---------------------------------------------------------------------------
$target = $jsonPath;
if ($target === null) {
    $target = __DIR__ . '/../run/test-stays-purge-' . gmdate('Ymd\THis\Z') . '.json';
}
$dir = dirname($target);
if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
    fwrite(STDERR, "No se pudo crear el directorio del snapshot: {$dir}\n");
    exit(1);
}
$encoded = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($encoded === false || file_put_contents($target, $encoded . "\n") === false) {
    fwrite(STDERR, "No se pudo escribir el snapshot: {$target}\n");
    exit(1);
}
echo "  snapshot:              {$target}\n";

$pdo->beginTransaction();
try {
    foreach ($chunks as $in) {
        $pdo->exec("DELETE FROM qr_credentials WHERE stay_id IN ({$in})");
        $pdo->exec("DELETE FROM debts WHERE stay_id IN ({$in})");
        $pdo->exec("UPDATE access_events SET stay_id = NULL WHERE stay_id IN ({$in})");
        $pdo->exec("UPDATE iot_sessions SET stay_id = NULL WHERE stay_id IN ({$in})");
        $pdo->exec("UPDATE anomalies SET stay_id = NULL WHERE stay_id IN ({$in})");
        $pdo->exec("UPDATE room_occupation_participants SET stay_id = NULL WHERE stay_id IN ({$in})");
        $pdo->exec("DELETE FROM stays WHERE id IN ({$in})");
    }
    $pdo->exec('DELETE FROM idempotency_keys WHERE ' . implode(' OR ', $likes));
    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Purga fallida (rollback aplicado): " . $e->getMessage() . "\n");
    exit(1);
}

$remaining = fetchInt($pdo, "SELECT COUNT(*) FROM stays s JOIN rooms r ON r.id = s.room_id WHERE {$roomScope}");
echo "  ✅ estancias eliminadas: " . count($testStays) . "\n";
echo "  estancias restantes en esas salas: {$remaining}\n";
exit(0);
