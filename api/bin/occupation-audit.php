<?php
declare(strict_types=1);

/**
 * bin/occupation-audit.php — F190.
 *
 * Revisa las ocupaciones físicas del sistema y detecta episodios fusionados:
 * periodos en los que la sala quedó demostrablemente vacía (puerta cerrada +
 * radar ABSENT de forma sostenida) y después volvió a entrar alguien.
 *
 * Uso:
 *   php bin/occupation-audit.php                       # informe de todas
 *   php bin/occupation-audit.php --only-with-cuts      # solo las que tienen cortes
 *   php bin/occupation-audit.php --occupation=503      # una ocupación
 *   php bin/occupation-audit.php --room=PROTO2
 *   php bin/occupation-audit.php --json=/tmp/audit.json
 *   php bin/occupation-audit.php --apply               # aplica cortes de alta confianza
 *   php bin/occupation-audit.php --apply --include-medium
 *   php bin/occupation-audit.php --rollback=<snapshot.json>
 *
 * Sin `--apply` no escribe nada. Con `--apply` escribe un snapshot por
 * ocupación y un manifiesto del lote en `api/run/`.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationEpisodeAuditor;
use App\Domain\RoomOccupations\OccupationSplitService;
use App\Domain\RoomOccupations\OccupationStatus;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = [
    'apply' => false,
    'include-medium' => false,
    'only-with-cuts' => false,
    'min-gap' => 180,
    'limit' => 0,
];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '--include-medium') {
        $opts['include-medium'] = true;
    } elseif ($arg === '--only-with-cuts') {
        $opts['only-with-cuts'] = true;
    } elseif ($arg === '-h' || $arg === '--help') {
        $opts['help'] = true;
    } elseif (preg_match('/^--occupation=(\d+)$/', $arg, $m)) {
        $opts['occupation'] = (int) $m[1];
    } elseif (preg_match('/^--room=(.+)$/', $arg, $m)) {
        $opts['room'] = trim($m[1]);
    } elseif (preg_match('/^--min-gap=(\d+)$/', $arg, $m)) {
        $opts['min-gap'] = max(30, (int) $m[1]);
    } elseif (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $opts['limit'] = (int) $m[1];
    } elseif (preg_match('/^--json=(.+)$/', $arg, $m)) {
        $opts['json'] = trim($m[1]);
    } elseif (preg_match('/^--rollback=(.+)$/', $arg, $m)) {
        $opts['rollback'] = trim($m[1]);
    } else {
        fwrite(STDERR, "[occupation-audit] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

if (!empty($opts['help'])) {
    echo "Uso: php bin/occupation-audit.php [--occupation=ID] [--room=CODE] [--min-gap=180]\n";
    echo "     [--only-with-cuts] [--limit=N] [--json=PATH]\n";
    echo "     [--apply [--include-medium]] [--rollback=SNAPSHOT_OR_MANIFEST.json]\n";
    exit(0);
}

$pdo = PdoFactory::make();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

/**
 * @return list<array{at:string,kind:string,ref:int|string|null}>
 */
$loadTimeline = static function (PDO $pdo, int $roomId, string $from, string $to): array {
    $timeline = [];

    $stmt = $pdo->prepare(
        "SELECT id, occurred_at, sensor, value
           FROM presence_events
          WHERE room_id = :room
            AND occurred_at BETWEEN :from AND :to
            AND applied = 1
            AND sensor IN ('PRESENCE','PROXIMITY')
          ORDER BY occurred_at ASC, id ASC"
    );
    $stmt->execute([':room' => $roomId, ':from' => $from, ':to' => $to]);
    foreach ($stmt->fetchAll() as $row) {
        $sensor = strtoupper((string) $row['sensor']);
        $value = strtoupper((string) $row['value']);
        $kind = match (true) {
            $sensor === 'PRESENCE' && $value === 'PRESENT' => OccupationEpisodeAuditor::KIND_PRESENCE_PRESENT,
            $sensor === 'PRESENCE' && $value === 'ABSENT'  => OccupationEpisodeAuditor::KIND_PRESENCE_ABSENT,
            $sensor === 'PROXIMITY' && $value === 'OPEN'   => OccupationEpisodeAuditor::KIND_DOOR_OPEN,
            $sensor === 'PROXIMITY' && $value === 'CLOSED' => OccupationEpisodeAuditor::KIND_DOOR_CLOSED,
            default => null,
        };
        if ($kind !== null) {
            $timeline[] = ['at' => (string) $row['occurred_at'], 'kind' => $kind, 'ref' => (int) $row['id']];
        }
    }

    // Credenciales aceptadas (QR de estancia, llave o QR maestro).
    $stmt = $pdo->prepare(
        "SELECT id, occurred_at, kind
           FROM access_events
          WHERE room_id = :room
            AND occurred_at BETWEEN :from AND :to
            AND result = 'OK'
            AND kind IN ('QR_VALIDATE','OPEN')
          ORDER BY occurred_at ASC, id ASC"
    );
    $stmt->execute([':room' => $roomId, ':from' => $from, ':to' => $to]);
    $qrSeconds = [];
    foreach ($stmt->fetchAll() as $row) {
        if (strtoupper((string) $row['kind']) === 'QR_VALIDATE') {
            $qrSeconds[(int) strtotime((string) $row['occurred_at'])] = true;
            $timeline[] = [
                'at' => (string) $row['occurred_at'],
                'kind' => OccupationEpisodeAuditor::KIND_ENTRY,
                'ref' => 'access:' . (int) $row['id'],
            ];
        }
    }
    // `OPEN` solo cuenta si no hay un QR_VALIDATE en el mismo segundo.
    $stmt = $pdo->prepare(
        "SELECT id, occurred_at
           FROM access_events
          WHERE room_id = :room
            AND occurred_at BETWEEN :from AND :to
            AND result = 'OK'
            AND kind = 'OPEN'
          ORDER BY occurred_at ASC, id ASC"
    );
    $stmt->execute([':room' => $roomId, ':from' => $from, ':to' => $to]);
    foreach ($stmt->fetchAll() as $row) {
        $sec = (int) strtotime((string) $row['occurred_at']);
        if (isset($qrSeconds[$sec])) {
            continue;
        }
        $timeline[] = [
            'at' => (string) $row['occurred_at'],
            'kind' => OccupationEpisodeAuditor::KIND_ENTRY,
            'ref' => 'access:' . (int) $row['id'],
        ];
    }

    // Fichas NFC y llaves.
    $stmt = $pdo->prepare(
        "SELECT id, occurred_at
           FROM key_access_events
          WHERE room_id = :room
            AND occurred_at BETWEEN :from AND :to
            AND result = 'OK'
          ORDER BY occurred_at ASC, id ASC"
    );
    $stmt->execute([':room' => $roomId, ':from' => $from, ':to' => $to]);
    foreach ($stmt->fetchAll() as $row) {
        $timeline[] = [
            'at' => (string) $row['occurred_at'],
            'kind' => OccupationEpisodeAuditor::KIND_ENTRY,
            'ref' => 'key:' . (int) $row['id'],
        ];
    }

    return $timeline;
};

$rollback = static function (PDO $pdo, string $path) use (&$rollback): array {
    if (!is_file($path)) {
        throw new RuntimeException('snapshot_not_found: ' . $path);
    }
    $data = json_decode((string) file_get_contents($path), true);
    if (!is_array($data)) {
        throw new RuntimeException('snapshot_invalid_json: ' . $path);
    }
    // Manifiesto de lote.
    if (isset($data['entries']) && is_array($data['entries'])) {
        $restored = 0;
        foreach ($data['entries'] as $entry) {
            if (!is_string($entry['snapshot'] ?? null) || !is_file((string) $entry['snapshot'])) {
                continue;
            }
            $rollback($pdo, (string) $entry['snapshot']);
            $restored++;
        }
        return ['restored' => $restored];
    }
    $occupationId = (int) ($data['occupation_id'] ?? 0);
    if ($occupationId <= 0) {
        throw new RuntimeException('snapshot_without_occupation');
    }
    $newIds = array_values(array_filter(
        array_map('intval', (array) ($data['new_ids'] ?? [])),
        static fn(int $id): bool => $id > 0 && $id !== $occupationId
    ));
    $occupation = is_array($data['occupation'] ?? null) ? $data['occupation'] : [];

    $pdo->beginTransaction();
    try {
        $pdo->prepare('SELECT id FROM rooms WHERE id = :id FOR UPDATE')
            ->execute([':id' => (int) $occupation['room_id']]);
        $pdo->prepare('SELECT id FROM room_occupations WHERE id = :id FOR UPDATE')
            ->execute([':id' => $occupationId]);

        foreach ($newIds as $id) {
            $pdo->prepare("DELETE FROM room_occupation_events WHERE occupation_id = :id AND source_key LIKE 'audit-split:%'")
                ->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM room_occupation_events WHERE occupation_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM room_occupation_participants WHERE occupation_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM room_occupations WHERE id = :id')->execute([':id' => $id]);
        }
        $pdo->prepare("DELETE FROM room_occupation_events WHERE occupation_id = :id AND source_key LIKE 'audit-split:%'")
            ->execute([':id' => $occupationId]);

        // Restaurar eventos y participantes con sus ids originales.
        $pdo->prepare('DELETE FROM room_occupation_events WHERE occupation_id = :id')->execute([':id' => $occupationId]);
        $pdo->prepare('DELETE FROM room_occupation_participants WHERE occupation_id = :id')->execute([':id' => $occupationId]);

        foreach ((array) ($data['participants'] ?? []) as $p) {
            $pdo->prepare(
                'INSERT INTO room_occupation_participants
                    (id, occupation_id, participant_key, participant_type, stay_id, worker_id,
                     worker_session_id, access_key_id, role_id, display_label_snapshot,
                     first_seen_at, last_seen_at, created_at)
                 VALUES (:id, :occ, :key, :type, :stay, :worker, :ws, :ak, :role, :label,
                         :first, :last, :created)'
            )->execute([
                ':id' => (int) $p['id'],
                ':occ' => $occupationId,
                ':key' => $p['participant_key'],
                ':type' => $p['participant_type'],
                ':stay' => $p['stay_id'],
                ':worker' => $p['worker_id'],
                ':ws' => $p['worker_session_id'],
                ':ak' => $p['access_key_id'],
                ':role' => $p['role_id'],
                ':label' => $p['display_label_snapshot'],
                ':first' => $p['first_seen_at'],
                ':last' => $p['last_seen_at'],
                ':created' => $p['created_at'],
            ]);
        }
        foreach ((array) ($data['events'] ?? []) as $e) {
            $pdo->prepare(
                'INSERT INTO room_occupation_events
                    (id, occupation_id, participant_id, event_type, direction, source, confidence,
                     source_key, access_event_id, key_access_event_id, presence_event_id,
                     hotel_camera_event_id, correlation_id, occurred_at, meta_json, created_at)
                 VALUES (:id, :occ, :pid, :type, :dir, :src, :conf, :skey, :ae, :ke, :pe, :ce,
                         :corr, :at, :meta, :created)'
            )->execute([
                ':id' => (int) $e['id'],
                ':occ' => $occupationId,
                ':pid' => $e['participant_id'],
                ':type' => $e['event_type'],
                ':dir' => $e['direction'],
                ':src' => $e['source'],
                ':conf' => $e['confidence'],
                ':skey' => $e['source_key'],
                ':ae' => $e['access_event_id'],
                ':ke' => $e['key_access_event_id'],
                ':pe' => $e['presence_event_id'],
                ':ce' => $e['hotel_camera_event_id'],
                ':corr' => $e['correlation_id'],
                ':at' => $e['occurred_at'],
                ':meta' => $e['meta_json'],
                ':created' => $e['created_at'],
            ]);
        }

        // Restaurar la fila de la ocupación original.
        $pdo->prepare(
            'UPDATE room_occupations
                SET status = :status, origin = :origin, opened_at = :opened, confirmed_at = :confirmed,
                    vacancy_started_at = :vacancy, closed_at = :closed, entry_deadline_at = :entry,
                    close_reason = :reason, active_marker = :active, created_at = :created,
                    updated_at = UTC_TIMESTAMP(3)
              WHERE id = :id'
        )->execute([
            ':status' => (string) ($occupation['status'] ?? OccupationStatus::COMPLETED),
            ':origin' => (string) ($occupation['origin'] ?? 'SENSORS'),
            ':opened' => (string) $occupation['opened_at'],
            ':confirmed' => $occupation['confirmed_at'],
            ':vacancy' => $occupation['vacancy_started_at'],
            ':closed' => $occupation['closed_at'],
            ':entry' => $occupation['entry_deadline_at'],
            ':reason' => $occupation['close_reason'],
            ':active' => $occupation['active_marker'],
            ':created' => $occupation['created_at'],
            ':id' => $occupationId,
        ]);

        foreach ((array) ($data['camera_events'] ?? []) as $ce) {
            $pdo->prepare('UPDATE hotel_camera_events SET occupation_id = :occ WHERE id = :id')
                ->execute([':occ' => $occupationId, ':id' => (int) $ce['id']]);
        }

        $pdo->commit();
        return ['restored' => 1, 'occupation_id' => $occupationId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
};

if (isset($opts['rollback'])) {
    try {
        $result = $rollback($pdo, (string) $opts['rollback']);
        echo '[occupation-audit] rollback OK: ' . json_encode($result, JSON_UNESCAPED_UNICODE) . "\n";
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, '[occupation-audit] rollback failed: ' . $e->getMessage() . "\n");
        exit(1);
    }
}

$where = ["o.status IN ('COMPLETED','OCCUPIED','VACANCY_VERIFY','UNCERTAIN','MANUALLY_CLOSED')"];
$params = [];
if (isset($opts['occupation'])) {
    $where[] = 'o.id = :id';
    $params[':id'] = $opts['occupation'];
}
if (isset($opts['room'])) {
    $where[] = 'r.code = :room';
    $params[':room'] = $opts['room'];
}
$sql = 'SELECT o.*, r.code AS room_code
          FROM room_occupations o
          JOIN rooms r ON r.id = o.room_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY o.opened_at ASC, o.id ASC';
if ($opts['limit'] > 0) {
    $sql .= ' LIMIT ' . (int) $opts['limit'];
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$occupations = $stmt->fetchAll();

$report = [];
$batchId = gmdate('Ymd\THis\Z');
$manifest = [
    'batch' => $batchId,
    'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'min_gap_seconds' => $opts['min-gap'],
    'entries' => [],
];

foreach ($occupations as $occupation) {
    $openedAt = (string) $occupation['opened_at'];
    $endedAt = $occupation['closed_at'] !== null ? (string) $occupation['closed_at'] : gmdate('Y-m-d H:i:s');
    $timeline = $loadTimeline($pdo, (int) $occupation['room_id'], $openedAt, $endedAt);
    $audit = OccupationEpisodeAuditor::audit($openedAt, $endedAt, $timeline, (int) $opts['min-gap']);

    $cuts = $audit['cuts'];
    // El evento de ocupación de una credencial puede escribirse unos
    // milisegundos ANTES que el evento de acceso. Para no mandar esa credencial
    // al episodio anterior, el corte se ancla al primer evento de ocupación
    // posterior al inicio del hueco.
    $firstOccEvent = $pdo->prepare(
        "SELECT MIN(occurred_at) FROM room_occupation_events
          WHERE occupation_id = :id
            AND occurred_at >= :gap
            AND event_type IN ('CREDENTIAL_ACCEPTED','DOOR_MOVEMENT','DOOR_OPENED','DOOR_CLOSED','PRESENCE_CONFIRMED')"
    );
    foreach ($cuts as &$cut) {
        $firstOccEvent->execute([':id' => (int) $occupation['id'], ':gap' => (string) $cut['gap_start']]);
        $first = $firstOccEvent->fetchColumn();
        if (is_string($first) && $first !== '' && $first < (string) $cut['cut_at']) {
            $cut['cut_at'] = minus_millisecond((string) $first);
            $cut['snapped_to'] = (string) $first;
        }
    }
    unset($cut);

    $eligible = [];
    foreach ($cuts as $cut) {
        $isHigh = $cut['confidence'] === OccupationEpisodeAuditor::CONFIDENCE_HIGH;
        // Una presencia aislada sin puerta ni credencial es recuperación del
        // radar: nunca se aplica, ni siquiera con --include-medium.
        $isDoorMedium = $opts['include-medium']
            && $cut['confidence'] === OccupationEpisodeAuditor::CONFIDENCE_MEDIUM
            && $cut['trigger_kind'] === OccupationEpisodeAuditor::KIND_DOOR_OPEN;
        if ($isHigh || $isDoorMedium) {
            $eligible[] = $cut;
        }
    }
    // Solo cortes consecutivos elegibles: si uno de confianza media queda en
    // medio, se conserva el anterior únicamente si su propio hueco es válido.
    $cutTimes = array_map(static fn(array $c): string => (string) $c['cut_at'], $eligible);
    if ($cutTimes !== []) {
        // El planificador exige que el último corte cubra el último evento: el
        // cierre del último episodio actúa como corte terminal.
        $terminal = $occupation['closed_at'] !== null
            ? (string) $occupation['closed_at']
            : gmdate('Y-m-d H:i:s.v');
        if (end($cutTimes) < $terminal) {
            $cutTimes[] = $terminal;
        }
    }

    $entry = [
        'occupation_id' => (int) $occupation['id'],
        'room' => (string) $occupation['room_code'],
        'room_id' => (int) $occupation['room_id'],
        'origin' => (string) $occupation['origin'],
        'status' => (string) $occupation['status'],
        'open' => (int) $occupation['active_marker'] === 1,
        'opened_at' => $openedAt,
        'closed_at' => $occupation['closed_at'],
        'duration_seconds' => max(0, strtotime($endedAt) - strtotime($openedAt)),
        'timeline_events' => $audit['event_count'],
        'cuts' => $cuts,
        'eligible_cuts' => $cutTimes,
        'notes' => $audit['notes'],
    ];

    if ($opts['only-with-cuts'] && $cuts === []) {
        continue;
    }

    if ($opts['apply'] && $cutTimes !== []) {
        try {
            $service = new OccupationSplitService($pdo);
            $result = $service->split(
                (int) $occupation['id'],
                $cutTimes,
                'vacancy_audit_split',
                ['auditor' => 'occupation-audit', 'batch' => $batchId, 'cuts' => $eligible],
                true,
                'system',
                dirname(__DIR__) . '/run'
            );
            $entry['applied'] = true;
            $entry['new_ids'] = $result['new_ids'];
            $entry['snapshot'] = $result['snapshot_path'];
            // El snapshot se escribe antes de conocer los ids nuevos: se
            // completan aquí para que `--rollback` pueda deshacer el lote.
            if (is_string($result['snapshot_path']) && is_file($result['snapshot_path'])) {
                $snap = json_decode((string) file_get_contents($result['snapshot_path']), true);
                if (is_array($snap)) {
                    $snap['new_ids'] = $result['new_ids'];
                    $snap['manifest_batch'] = $batchId;
                    file_put_contents(
                        $result['snapshot_path'],
                        json_encode($snap, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
                        LOCK_EX
                    );
                }
            }
            $manifest['entries'][] = [
                'occupation_id' => (int) $occupation['id'],
                'snapshot' => $result['snapshot_path'],
            ];
        } catch (Throwable $e) {
            $entry['applied'] = false;
            $entry['error'] = $e->getMessage();
        }
    }

    $report[] = $entry;
}

if ($opts['apply'] && $manifest['entries'] !== []) {
    $manifestPath = dirname(__DIR__) . '/run/occupation-audit-' . $batchId . '.json';
    if (!is_dir(dirname($manifestPath))) {
        mkdir(dirname($manifestPath), 0775, true);
    }
    file_put_contents(
        $manifestPath,
        json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
        LOCK_EX
    );
    echo '[occupation-audit] manifiesto: ' . $manifestPath . "\n";
}

if (isset($opts['json'])) {
    file_put_contents(
        (string) $opts['json'],
        json_encode(['batch' => $batchId, 'report' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
        LOCK_EX
    );
}

$withCuts = 0;
$totalCuts = 0;
foreach ($report as $entry) {
    if ($entry['cuts'] === []) {
        continue;
    }
    $withCuts++;
    $totalCuts += count($entry['cuts']);
}

echo sprintf(
    "[occupation-audit] ocupaciones=%d con cortes=%d cortes propuestos=%d min_gap=%ds%s\n",
    count($report),
    $withCuts,
    $totalCuts,
    (int) $opts['min-gap'],
    $opts['apply'] ? ' APPLY' : ' DRY-RUN'
);

foreach ($report as $entry) {
    if ($entry['cuts'] === []) {
        continue;
    }
    printf(
        "  occ=%d %s %s %s%s -> %s dur=%s cortes=%d\n",
        $entry['occupation_id'],
        $entry['room'],
        $entry['origin'],
        $entry['opened_at'],
        $entry['open'] ? ' (ABIERTA)' : '',
        $entry['closed_at'] ?? 'ahora',
        format_duration((int) $entry['duration_seconds']),
        count($entry['cuts'])
    );
    foreach ($entry['cuts'] as $cut) {
        printf(
            "    - corte %s  hueco=%ds  disparo=%s@%s  confianza=%s%s\n",
            $cut['cut_at'],
            (int) $cut['gap_seconds'],
            $cut['trigger_kind'],
            $cut['trigger_at'],
            $cut['confidence'],
            in_array($cut['cut_at'], $entry['eligible_cuts'], true) ? '' : ' (no elegible)'
        );
    }
    if (isset($entry['error'])) {
        echo '    ! ' . $entry['error'] . "\n";
    }
    if (!empty($entry['applied'])) {
        echo '    ✓ aplicado, nuevos episodios: ' . implode(',', array_map('strval', $entry['new_ids'])) . "\n";
    }
}

function minus_millisecond(string $at): string
{
    try {
        return (new DateTimeImmutable($at, new DateTimeZone('UTC')))
            ->modify('-1 millisecond')
            ->format('Y-m-d H:i:s.v');
    } catch (Throwable $e) {
        return $at;
    }
}

function format_duration(int $seconds): string
{
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    return $h > 0 ? "{$h}h {$m}m" : "{$m}m";
}
