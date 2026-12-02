<?php
declare(strict_types=1);

/**
 * bin/occupation-trim.php — F202.
 *
 * Divide una ocupación histórica con un recorte exacto: cierra el episodio
 * anterior en `--cut` y abre el siguiente en `--open-at`, dejando entre ambos
 * un hueco sin eventos. A diferencia de `occupation-split-backfill.php`,
 * funciona también con ocupaciones ya cerradas y usa `OccupationSplitService`
 * (transacción con bloqueo, snapshot y verificación de integridad).
 *
 * Además puede retirar de la ocupación eventos que son artefactos de
 * republicaciones cacheadas (p. ej. los `DOOR_MOVEMENT` que genera el
 * SNZB-04P al repetir su estado cada hora). Se identifican por su
 * `presence_event_id` y se borran en la misma transacción, junto con sus
 * eventos de cámara y clips (los ficheros no se borran: el snapshot permite
 * revertir).
 *
 * Uso:
 *   php bin/occupation-trim.php --occupation=605 \
 *       --cut="2026-12-01 02:26:25.761" \
 *       --cut="2026-12-01 07:16:46.603" \
 *       --open-at="2026-12-01 06:52:30.864" \
 *       --reason-by-index="0=vacancy_silence_door_open,1=vacancy_confirmed" \
 *       --drop-presence-event=1027701 --drop-presence-event=1028273 \
 *       --drop-presence-event=1028685 --drop-presence-event=1028714 \
 *       --apply
 *
 * Sin `--apply` solo muestra el plan y los eventos que se retirarían.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationSplitService;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = [
    'apply' => false,
    'reason' => 'vacancy_audit_split',
];
$cuts = [];
$dropPresenceEvents = [];
$reasonsByIndex = [];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '-h' || $arg === '--help') {
        $opts['help'] = true;
    } elseif (preg_match('/^--occupation=(\d+)$/', $arg, $m)) {
        $opts['occupation'] = (int) $m[1];
    } elseif (preg_match('/^--cut=(.+)$/', $arg, $m)) {
        foreach (explode(',', $m[1]) as $cut) {
            $cut = trim($cut);
            if ($cut !== '') {
                $cuts[] = $cut;
            }
        }
    } elseif (preg_match('/^--open-at=(.+)$/', $arg, $m)) {
        $opts['open_at'] = trim($m[1]);
    } elseif (preg_match('/^--reason=(.+)$/', $arg, $m)) {
        $opts['reason'] = trim($m[1]);
    } elseif (preg_match('/^--reason-by-index=(.+)$/', $arg, $m)) {
        foreach (explode(',', $m[1]) as $pair) {
            $pair = trim($pair);
            if ($pair === '' || !str_contains($pair, '=')) {
                continue;
            }
            [$i, $r] = explode('=', $pair, 2);
            $reasonsByIndex[(int) trim($i)] = trim($r);
        }
    } elseif (preg_match('/^--drop-presence-event=(\d+)$/', $arg, $m)) {
        $dropPresenceEvents[] = (int) $m[1];
    } elseif (preg_match('/^--snapshot-dir=(.+)$/', $arg, $m)) {
        $opts['snapshot_dir'] = trim($m[1]);
    } else {
        fwrite(STDERR, "[occupation-trim] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

if (!empty($opts['help']) || empty($opts['occupation'])) {
    echo "Uso: php bin/occupation-trim.php --occupation=ID --cut=Y-m-d H:i:s.v [--cut=...]\n";
    echo "     [--open-at=Y-m-d H:i:s.v] [--reason=...]\n";
    echo "     [--reason-by-index=0=...,1=...] [--drop-presence-event=ID ...]\n";
    echo "     [--apply] [--snapshot-dir=PATH]\n";
    exit(empty($opts['help']) ? 2 : 0);
}
if ($cuts === []) {
    fwrite(STDERR, "[occupation-trim] falta al menos un --cut\n");
    exit(2);
}

$pdo = PdoFactory::make();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$occupationId = (int) $opts['occupation'];

$dropEventIds = [];
if ($dropPresenceEvents !== []) {
    $in = implode(',', array_map('intval', $dropPresenceEvents));
    $stmt = $pdo->query(
        "SELECT id, event_type, occurred_at, presence_event_id
           FROM room_occupation_events
          WHERE occupation_id = {$occupationId} AND presence_event_id IN ({$in})
          ORDER BY occurred_at"
    );
    $dropRows = $stmt->fetchAll() ?: [];
    foreach ($dropRows as $row) {
        $dropEventIds[] = (int) $row['id'];
    }
    echo '[occupation-trim] eventos a retirar: ' . count($dropRows) . "\n";
    foreach ($dropRows as $row) {
        echo '  - #' . $row['id'] . ' ' . $row['event_type'] . ' ' . $row['occurred_at']
            . ' (presence_event ' . $row['presence_event_id'] . ")\n";
    }
}

$snapshotDir = (string) ($opts['snapshot_dir'] ?? (dirname(__DIR__) . '/run'));
$reason = (string) $opts['reason'];
$openAt = isset($opts['open_at']) ? (string) $opts['open_at'] : null;

try {
    $service = new OccupationSplitService($pdo);
    $result = $service->split(
        $occupationId,
        $cuts,
        $reason,
        ['operation' => 'occupation_trim', 'drop_presence_events' => $dropPresenceEvents],
        (bool) $opts['apply'],
        'operator',
        $snapshotDir,
        $openAt,
        $reasonsByIndex,
        $dropEventIds
    );
} catch (Throwable $e) {
    fwrite(STDERR, '[occupation-trim] ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}

echo '[occupation-trim] ' . ($result['applied'] ? 'APLICADO' : 'DRY-RUN') . "\n";
echo '  ocupación: ' . $occupationId . ' (original_index=' . $result['original_index'] . ")\n";
echo '  open_at: ' . ($openAt ?? '—') . '  cortes: ' . implode(' | ', $cuts) . "\n";
foreach ($result['plan']['episodes'] as $ep) {
    echo '  - episodio ' . $ep['index'] . ': ' . $ep['opened_at'] . ' → ' . $ep['closed_at']
        . '  eventos=' . $ep['event_count'] . '  origen=' . $ep['origin'] . "\n";
}
echo '  ids: ' . json_encode($result['new_ids']) . "\n";
if (!empty($result['snapshot_path'])) {
    echo '  snapshot: ' . $result['snapshot_path'] . "\n";
}
