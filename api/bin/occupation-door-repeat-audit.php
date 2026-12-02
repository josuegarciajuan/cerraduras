<?php
declare(strict_types=1);

/**
 * bin/occupation-door-repeat-audit.php — F191.
 *
 * Detecta y (solo con `--apply`) purga las ocupaciones fantasma creadas por
 * una repetición del contacto de puerta. El sensor SNZB-04P republica su
 * estado cacheado cada ~1 h; antes de F191, cada `OPEN` repetido abría una
 * ocupación `SENSORS` de un solo `DOOR_MOVEMENT` y grababa un clip de cámara
 * con la puerta quieta.
 *
 * Criterio de detección:
 *   - origin = SENSORS y status = ENTRY_NOT_CONFIRMED.
 *   - Sus eventos son exactamente un DOOR_MOVEMENT (y opcionalmente un
 *     ENTRY_TIMEOUT), sin otros tipos.
 *   - El `presence_event_id` del DOOR_MOVEMENT es una repetición: existe un
 *     PROXIMITY aplicado anterior con el mismo valor dentro de las 2 h previas
 *     y ningún CLOSED aplicado entre ambos.
 *
 * Uso:
 *   php bin/occupation-door-repeat-audit.php
 *   php bin/occupation-door-repeat-audit.php --room=HOTEL2
 *   php bin/occupation-door-repeat-audit.php --since=2026-11-24
 *   php bin/occupation-door-repeat-audit.php --json=/tmp/f191.json
 *   php bin/occupation-door-repeat-audit.php --apply
 *   php bin/occupation-door-repeat-audit.php --rollback=api/run/f191-....json
 *
 * Sin `--apply` no escribe nada. Con `--apply` guarda un snapshot en
 * `api/run/` y borra las ocupaciones, participantes, eventos y los
 * `hotel_camera_events`/`hotel_camera_clips` correlacionados en una
 * transacción. Los ficheros de vídeo NO se borran (solo sus filas) para que el
 * snapshot sea reversible.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

const F191_REPEAT_WINDOW_SECONDS = 7200;
const F191_STATUS = 'ENTRY_NOT_CONFIRMED';
const F191_ORIGIN = 'SENSORS';

$opts = [
    'apply' => false,
    'since' => '2026-11-24',
];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '-h' || $arg === '--help') {
        $opts['help'] = true;
    } elseif (preg_match('/^--room=(.+)$/', $arg, $m)) {
        $opts['room'] = trim($m[1]);
    } elseif (preg_match('/^--since=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) {
        $opts['since'] = $m[1];
    } elseif (preg_match('/^--json=(.+)$/', $arg, $m)) {
        $opts['json'] = trim($m[1]);
    } elseif (preg_match('/^--rollback=(.+)$/', $arg, $m)) {
        $opts['rollback'] = trim($m[1]);
    } else {
        fwrite(STDERR, "[occupation-door-repeat-audit] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

if (!empty($opts['help'])) {
    echo "Uso: php bin/occupation-door-repeat-audit.php [--room=CODE] [--since=YYYY-MM-DD]\n";
    echo "     [--json=PATH] [--apply] [--rollback=SNAPSHOT.json]\n";
    exit(0);
}

$pdo = PdoFactory::make();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

/**
 * @return list<array<string,mixed>>
 */
$detect = static function (PDO $pdo, array $opts): array {
    $where = ["o.origin = :origin", 'o.status = :status', 'o.opened_at >= :since'];
    $params = [
        ':origin' => F191_ORIGIN,
        ':status' => F191_STATUS,
        ':since' => $opts['since'] . ' 00:00:00',
    ];
    if (isset($opts['room']) && $opts['room'] !== '') {
        $where[] = 'r.code = :room';
        $params[':room'] = $opts['room'];
    }

    $stmt = $pdo->prepare(
        'SELECT o.*, r.code AS room_code
           FROM room_occupations o
           JOIN rooms r ON r.id = o.room_id
          WHERE ' . implode(' AND ', $where) . '
          ORDER BY o.opened_at ASC, o.id ASC'
    );
    $stmt->execute($params);
    $occupations = $stmt->fetchAll();

    $eventsStmt = $pdo->prepare(
        'SELECT * FROM room_occupation_events
          WHERE occupation_id = :id
          ORDER BY occurred_at ASC, id ASC'
    );
    $presenceStmt = $pdo->prepare(
        'SELECT id, room_id, sensor, value, applied, occurred_at
           FROM presence_events
          WHERE id = :id
          LIMIT 1'
    );
    $priorStmt = $pdo->prepare(
        "SELECT id, occurred_at, value
           FROM presence_events
          WHERE room_id = :room
            AND sensor = 'PROXIMITY'
            AND value = :value
            AND applied = 1
            AND occurred_at < :at
            AND occurred_at >= DATE_SUB(:at2, INTERVAL " . F191_REPEAT_WINDOW_SECONDS . " SECOND)
          ORDER BY occurred_at DESC, id DESC
          LIMIT 1"
    );
    $closedStmt = $pdo->prepare(
        "SELECT COUNT(*)
           FROM presence_events
          WHERE room_id = :room
            AND sensor = 'PROXIMITY'
            AND value = 'CLOSED'
            AND applied = 1
            AND occurred_at > :from
            AND occurred_at <= :to"
    );
    $clipCountStmt = $pdo->prepare(
        'SELECT COUNT(*)
           FROM hotel_camera_event_targets t
           JOIN hotel_camera_events e ON e.id = t.event_id
          WHERE e.occupation_id = :occ'
    );

    $detected = [];
    foreach ($occupations as $occupation) {
        $eventsStmt->execute([':id' => (int) $occupation['id']]);
        $events = $eventsStmt->fetchAll();

        // F199: las aperturas nuevas se guardan como `DOOR_OPENED`; las
        // históricas como `DOOR_MOVEMENT`. Ambas son la misma evidencia.
        $doorEvents = array_values(array_filter(
            $events,
            static fn(array $e): bool => in_array(
                strtoupper((string) $e['event_type']),
                ['DOOR_MOVEMENT', 'DOOR_OPENED'],
                true
            )
        ));
        $timeoutEvents = array_values(array_filter(
            $events,
            static fn(array $e): bool => strtoupper((string) $e['event_type']) === 'ENTRY_TIMEOUT'
        ));
        if (count($doorEvents) !== 1 || count($timeoutEvents) > 1) {
            continue;
        }
        if (count($events) !== count($doorEvents) + count($timeoutEvents)) {
            continue;
        }

        $presenceId = $doorEvents[0]['presence_event_id'];
        if ($presenceId === null || (int) $presenceId <= 0) {
            continue;
        }
        $presenceStmt->execute([':id' => (int) $presenceId]);
        $presence = $presenceStmt->fetch();
        if (!is_array($presence)) {
            continue;
        }
        if (strtoupper((string) $presence['sensor']) !== 'PROXIMITY'
            || strtoupper((string) $presence['value']) !== 'OPEN'
            || (int) $presence['applied'] !== 1
        ) {
            continue;
        }

        $at = (string) $presence['occurred_at'];
        $priorStmt->execute([
            ':room' => (int) $presence['room_id'],
            ':value' => (string) $presence['value'],
            ':at' => $at,
            ':at2' => $at,
        ]);
        $prior = $priorStmt->fetch();
        if (!is_array($prior)) {
            continue;
        }

        $closedStmt->execute([
            ':room' => (int) $presence['room_id'],
            ':from' => (string) $prior['occurred_at'],
            ':to' => $at,
        ]);
        if ((int) $closedStmt->fetchColumn() > 0) {
            continue;
        }

        $clipCountStmt->execute([':occ' => (int) $occupation['id']]);
        $detected[] = [
            'occupation_id' => (int) $occupation['id'],
            'room_id' => (int) $occupation['room_id'],
            'room' => (string) $occupation['room_code'],
            'status' => (string) $occupation['status'],
            'opened_at' => (string) $occupation['opened_at'],
            'closed_at' => $occupation['closed_at'],
            'close_reason' => $occupation['close_reason'],
            'presence_event_id' => (int) $presenceId,
            'presence_at' => $at,
            'previous_presence_event_id' => (int) $prior['id'],
            'previous_presence_at' => (string) $prior['occurred_at'],
            'door_events' => count($doorEvents),
            'timeout_events' => count($timeoutEvents),
            'camera_clips' => (int) $clipCountStmt->fetchColumn(),
        ];
    }

    return $detected;
};

/**
 * Captura todas las filas que `--apply` va a borrar para poder restaurarlas.
 *
 * @return array<string,mixed>
 */
$snapshotEntry = static function (PDO $pdo, int $occupationId): array {
    $occupation = $pdo->prepare('SELECT * FROM room_occupations WHERE id = :id');
    $occupation->execute([':id' => $occupationId]);

    $participants = $pdo->prepare('SELECT * FROM room_occupation_participants WHERE occupation_id = :id ORDER BY id');
    $participants->execute([':id' => $occupationId]);

    $events = $pdo->prepare('SELECT * FROM room_occupation_events WHERE occupation_id = :id ORDER BY id');
    $events->execute([':id' => $occupationId]);

    $cameraEvents = $pdo->prepare('SELECT * FROM hotel_camera_events WHERE occupation_id = :id ORDER BY id');
    $cameraEvents->execute([':id' => $occupationId]);
    $cameraRows = $cameraEvents->fetchAll();

    $targets = [];
    $clips = [];
    if ($cameraRows !== []) {
        $ids = array_map(static fn(array $r): int => (int) $r['id'], $cameraRows);
        $in = implode(',', array_map('intval', $ids));
        $targets = $pdo->query("SELECT * FROM hotel_camera_event_targets WHERE event_id IN ({$in}) ORDER BY id")->fetchAll();
        $clipIds = array_values(array_unique(array_filter(
            array_map(static fn(array $t): int => (int) $t['clip_id'], $targets),
            static fn(int $id): bool => $id > 0
        )));
        if ($clipIds !== []) {
            $inClips = implode(',', $clipIds);
            $clips = $pdo->query("SELECT * FROM hotel_camera_clips WHERE id IN ({$inClips}) ORDER BY id")->fetchAll();
        }
    }

    return [
        'occupation' => $occupation->fetch(),
        'participants' => $participants->fetchAll(),
        'events' => $events->fetchAll(),
        'camera_events' => $cameraRows,
        'camera_targets' => $targets,
        'clips' => $clips,
    ];
};

/**
 * Restaura una entrada del snapshot en la transacción abierta.
 *
 * @param array<string,mixed> $entry
 */
$restoreEntry = static function (PDO $pdo, array $entry): void {
    $o = is_array($entry['occupation'] ?? null) ? $entry['occupation'] : [];
    if ($o === []) {
        return;
    }
    $pdo->prepare(
        'INSERT INTO room_occupations
            (id, room_id, status, origin, opened_at, confirmed_at, vacancy_started_at,
             closed_at, entry_deadline_at, close_reason, active_marker, created_at)
         VALUES (:id, :room, :status, :origin, :opened, :confirmed, :vacancy,
                 :closed, :entry, :reason, :active, :created)'
    )->execute([
        ':id' => (int) $o['id'],
        ':room' => (int) $o['room_id'],
        ':status' => (string) $o['status'],
        ':origin' => (string) $o['origin'],
        ':opened' => (string) $o['opened_at'],
        ':confirmed' => $o['confirmed_at'],
        ':vacancy' => $o['vacancy_started_at'],
        ':closed' => $o['closed_at'],
        ':entry' => $o['entry_deadline_at'],
        ':reason' => $o['close_reason'],
        ':active' => $o['active_marker'],
        ':created' => (string) $o['created_at'],
    ]);

    foreach ((array) ($entry['participants'] ?? []) as $p) {
        $pdo->prepare(
            'INSERT INTO room_occupation_participants
                (id, occupation_id, participant_key, participant_type, stay_id, worker_id,
                 worker_session_id, access_key_id, role_id, display_label_snapshot,
                 first_seen_at, last_seen_at, created_at)
             VALUES (:id, :occ, :key, :type, :stay, :worker, :ws, :ak, :role, :label,
                     :first, :last, :created)'
        )->execute([
            ':id' => (int) $p['id'],
            ':occ' => (int) $p['occupation_id'],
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

    foreach ((array) ($entry['events'] ?? []) as $e) {
        $pdo->prepare(
            'INSERT INTO room_occupation_events
                (id, occupation_id, participant_id, event_type, direction, source, confidence,
                 source_key, access_event_id, key_access_event_id, presence_event_id,
                 hotel_camera_event_id, correlation_id, occurred_at, meta_json, created_at)
             VALUES (:id, :occ, :pid, :type, :dir, :src, :conf, :skey, :ae, :ke, :pe, :ce,
                     :corr, :at, :meta, :created)'
        )->execute([
            ':id' => (int) $e['id'],
            ':occ' => (int) $e['occupation_id'],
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

    foreach ((array) ($entry['clips'] ?? []) as $c) {
        $pdo->prepare(
            'INSERT INTO hotel_camera_clips
                (id, camera_id, status, requested_at, started_at, stop_after, stopped_at,
                 duration_s, file_path, poster_path, size_bytes, audio_present, pid, error,
                 created_at, updated_at)
             VALUES (:id, :camera, :status, :requested, :started, :stop_after, :stopped,
                     :duration, :file, :poster, :size, :audio, :pid, :error, :created, :updated)'
        )->execute([
            ':id' => (int) $c['id'],
            ':camera' => (int) $c['camera_id'],
            ':status' => (string) $c['status'],
            ':requested' => (string) $c['requested_at'],
            ':started' => $c['started_at'],
            ':stop_after' => (string) $c['stop_after'],
            ':stopped' => $c['stopped_at'],
            ':duration' => $c['duration_s'],
            ':file' => $c['file_path'],
            ':poster' => $c['poster_path'],
            ':size' => $c['size_bytes'],
            ':audio' => $c['audio_present'],
            ':pid' => $c['pid'],
            ':error' => $c['error'],
            ':created' => (string) $c['created_at'],
            ':updated' => (string) $c['updated_at'],
        ]);
    }

    foreach ((array) ($entry['camera_events'] ?? []) as $e) {
        $pdo->prepare(
            'INSERT INTO hotel_camera_events
                (id, room_id, event_type, event_status, trigger, credential_type,
                 correlation_id, cycle_key, source_key, occurred_at, resolved_at, created_at,
                 occupation_id, occupation_event_id)
             VALUES (:id, :room, :type, :status, :trigger, :cred, :corr, :cycle, :skey, :at,
                     :resolved, :created, :occ, :occ_event)'
        )->execute([
            ':id' => (int) $e['id'],
            ':room' => (int) $e['room_id'],
            ':type' => (string) $e['event_type'],
            ':status' => (string) $e['event_status'],
            ':trigger' => (string) $e['trigger'],
            ':cred' => $e['credential_type'],
            ':corr' => $e['correlation_id'],
            ':cycle' => $e['cycle_key'],
            ':skey' => $e['source_key'],
            ':at' => (string) $e['occurred_at'],
            ':resolved' => $e['resolved_at'],
            ':created' => (string) $e['created_at'],
            ':occ' => $e['occupation_id'],
            ':occ_event' => $e['occupation_event_id'],
        ]);
    }

    foreach ((array) ($entry['camera_targets'] ?? []) as $t) {
        $pdo->prepare(
            'INSERT INTO hotel_camera_event_targets
                (id, event_id, camera_id, clip_id, status, attempts, error, created_at, updated_at)
             VALUES (:id, :event, :camera, :clip, :status, :attempts, :error, :created, :updated)'
        )->execute([
            ':id' => (int) $t['id'],
            ':event' => (int) $t['event_id'],
            ':camera' => (int) $t['camera_id'],
            ':clip' => $t['clip_id'],
            ':status' => (string) $t['status'],
            ':attempts' => (int) $t['attempts'],
            ':error' => $t['error'],
            ':created' => (string) $t['created_at'],
            ':updated' => (string) $t['updated_at'],
        ]);
    }
};

if (isset($opts['rollback'])) {
    $path = (string) $opts['rollback'];
    if (!is_file($path)) {
        fwrite(STDERR, "[occupation-door-repeat-audit] snapshot no encontrado: {$path}\n");
        exit(1);
    }
    $data = json_decode((string) file_get_contents($path), true);
    if (!is_array($data) || !isset($data['entries']) || !is_array($data['entries'])) {
        fwrite(STDERR, "[occupation-door-repeat-audit] snapshot inválido: {$path}\n");
        exit(1);
    }
    $pdo->beginTransaction();
    try {
        foreach ($data['entries'] as $entry) {
            $restoreEntry($pdo, is_array($entry) ? $entry : []);
        }
        $pdo->commit();
        echo '[occupation-door-repeat-audit] rollback OK: ' . count($data['entries']) . " ocupaciones\n";
        exit(0);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        fwrite(STDERR, '[occupation-door-repeat-audit] rollback failed: ' . $e->getMessage() . "\n");
        exit(1);
    }
}

$detected = $detect($pdo, $opts);
$batchId = gmdate('Ymd\THis\Z');

$snapshot = [
    'batch' => $batchId,
    'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'since' => $opts['since'],
    'room' => $opts['room'] ?? null,
    'detected' => $detected,
    'entries' => [],
];
$snapshotPath = null;

if ($opts['apply'] && $detected !== []) {
    $snapshotPath = dirname(__DIR__) . '/run/occupation-door-repeat-audit-' . $batchId . '.json';
    if (!is_dir(dirname($snapshotPath))) {
        mkdir(dirname($snapshotPath), 0775, true);
    }

    $pdo->beginTransaction();
    try {
        foreach ($detected as $row) {
            $occupationId = (int) $row['occupation_id'];
            $entry = $snapshotEntry($pdo, $occupationId);

            // Orden inverso a las claves foráneas.
            $pdo->prepare(
                'DELETE t FROM hotel_camera_event_targets t
                   JOIN hotel_camera_events e ON e.id = t.event_id
                  WHERE e.occupation_id = :occ'
            )->execute([':occ' => $occupationId]);

            $clipIds = array_map(
                static fn(array $c): int => (int) $c['id'],
                (array) ($entry['clips'] ?? [])
            );
            $pdo->prepare('DELETE FROM hotel_camera_events WHERE occupation_id = :occ')
                ->execute([':occ' => $occupationId]);
            if ($clipIds !== []) {
                $in = implode(',', $clipIds);
                $pdo->exec("DELETE FROM hotel_camera_clips WHERE id IN ({$in})");
            }
            $pdo->prepare('DELETE FROM room_occupation_events WHERE occupation_id = :occ')
                ->execute([':occ' => $occupationId]);
            $pdo->prepare('DELETE FROM room_occupation_participants WHERE occupation_id = :occ')
                ->execute([':occ' => $occupationId]);
            $pdo->prepare('DELETE FROM room_occupations WHERE id = :occ')
                ->execute([':occ' => $occupationId]);

            $correlationId = bin2hex(random_bytes(13));
            $pdo->prepare(
                'INSERT INTO audit_log
                    (scope, action, entity, entity_id, correlation_id, payload_json)
                 VALUES (:scope, :action, :entity, :entity_id, :corr, :payload)'
            )->execute([
                ':scope' => 'occupations',
                ':action' => 'occupation_door_repeat_purged',
                ':entity' => 'occupation',
                ':entity_id' => (string) $occupationId,
                ':corr' => $correlationId,
                ':payload' => json_encode([
                    'room' => $row['room'],
                    'presence_event_id' => $row['presence_event_id'],
                    'previous_presence_event_id' => $row['previous_presence_event_id'],
                    'camera_clips' => $row['camera_clips'],
                    'batch' => $batchId,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);

            $snapshot['entries'][] = $entry;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        fwrite(STDERR, '[occupation-door-repeat-audit] apply failed: ' . $e->getMessage() . "\n");
        exit(1);
    }

    file_put_contents(
        $snapshotPath,
        json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
        LOCK_EX
    );
    echo '[occupation-door-repeat-audit] snapshot: ' . $snapshotPath . "\n";
}

if (isset($opts['json'])) {
    file_put_contents(
        (string) $opts['json'],
        json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
        LOCK_EX
    );
}

echo sprintf(
    "[occupation-door-repeat-audit] detectadas=%d since=%s%s%s\n",
    count($detected),
    (string) $opts['since'],
    isset($opts['room']) ? ' room=' . $opts['room'] : '',
    $opts['apply'] ? ' APPLY' : ' DRY-RUN'
);
foreach ($detected as $row) {
    printf(
        "  occ=%d %s %s abortada=%s presencia=%d (%s) previa=%d (%s) clips=%d\n",
        (int) $row['occupation_id'],
        (string) $row['room'],
        (string) $row['opened_at'],
        (string) $row['close_reason'],
        (int) $row['presence_event_id'],
        (string) $row['presence_at'],
        (int) $row['previous_presence_event_id'],
        (string) $row['previous_presence_at'],
        (int) $row['camera_clips']
    );
}
