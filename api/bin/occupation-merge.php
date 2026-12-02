<?php
declare(strict_types=1);

/**
 * bin/occupation-merge.php — F201.
 *
 * Detecta accesos que quedaron en una ocupación `ENTRY_NOT_CONFIRMED` y cuya
 * entrada real terminó confirmándose en una ocupación posterior. Sin `--apply`
 * no escribe nada: imprime el informe y, si se pide, lo guarda en JSON.
 *
 * Uso:
 *   php bin/occupation-merge.php --days=30
 *   php bin/occupation-merge.php --room=PROTO2 --json=/tmp/merge.json
 *   php bin/occupation-merge.php --days=30 --apply
 *   php bin/occupation-merge.php --rollback=api/run/occupation-merge-681-....json
 *
 * La unión conserva el inicio más antiguo, mueve eventos/participantes/cámara,
 * elimina el `ENTRY_TIMEOUT` artificial y deja snapshot + auditoría.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationLostEntryAuditor;
use App\Domain\RoomOccupations\OccupationLostEntryRepository;
use App\Domain\RoomOccupations\OccupationMergePlanner;
use App\Domain\RoomOccupations\OccupationMergeService;
use App\Domain\RoomOccupations\RoomOccupationConfig;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = [
    'apply' => false,
    'include-medium' => false,
    'days' => 30,
    'limit' => 500,
];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '--include-medium') {
        $opts['include-medium'] = true;
    } elseif ($arg === '--dry-run') {
        $opts['apply'] = false;
    } elseif ($arg === '-h' || $arg === '--help') {
        $opts['help'] = true;
    } elseif (preg_match('/^--days=(\d+)$/', $arg, $m)) {
        $opts['days'] = max(1, min(365, (int) $m[1]));
    } elseif (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $opts['limit'] = max(1, min(2000, (int) $m[1]));
    } elseif (preg_match('/^--room=(.+)$/', $arg, $m)) {
        $opts['room'] = trim($m[1]);
    } elseif (preg_match('/^--from=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) {
        $opts['from'] = $m[1];
    } elseif (preg_match('/^--to=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) {
        $opts['to'] = $m[1];
    } elseif (preg_match('/^--json=(.+)$/', $arg, $m)) {
        $opts['json'] = trim($m[1]);
    } elseif (preg_match('/^--rollback=(.+)$/', $arg, $m)) {
        $opts['rollback'] = trim($m[1]);
    } else {
        fwrite(STDERR, "[occupation-merge] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

if (!empty($opts['help'])) {
    echo "Uso: php bin/occupation-merge.php [--days=30] [--from=YYYY-MM-DD] [--to=YYYY-MM-DD]\n";
    echo "     [--room=CODE] [--limit=500] [--include-medium] [--json=PATH]\n";
    echo "     [--apply] [--rollback=SNAPSHOT.json]\n";
    exit(0);
}

$pdo = PdoFactory::make();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$service = new OccupationMergeService($pdo);

if (isset($opts['rollback'])) {
    try {
        $result = $service->rollback((string) $opts['rollback']);
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, '[occupation-merge] rollback: ' . $e->getMessage() . "\n");
        exit(1);
    }
}

$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$from = isset($opts['from'])
    ? new DateTimeImmutable((string) $opts['from'] . ' 00:00:00', new DateTimeZone('UTC'))
    : $now->modify('-' . $opts['days'] . ' days');
$to = isset($opts['to'])
    ? new DateTimeImmutable((string) $opts['to'] . ' 23:59:59.999', new DateTimeZone('UTC'))
    : $now;

$repo = new OccupationLostEntryRepository($pdo);
try {
    $raw = $repo->findCandidates(
        $from->format('Y-m-d H:i:s.v'),
        $to->format('Y-m-d H:i:s.v'),
        $opts['room'] ?? null,
        $opts['limit']
    );
} catch (Throwable $e) {
    fwrite(STDERR, '[occupation-merge] lectura: ' . $e->getMessage() . "\n");
    exit(1);
}

$openCap = RoomOccupationConfig::openCapSeconds();
$closeGuard = RoomOccupationConfig::closeGuardSeconds();
$evaluated = [];
$counts = [
    'sources' => 0,
    'candidates' => count($raw),
    'high' => 0,
    'medium' => 0,
    'reject' => 0,
    'operations' => 0,
];
foreach ($raw as $item) {
    $counts['sources']++;
    $evaluation = OccupationLostEntryAuditor::evaluate($item['candidate'], $openCap, $closeGuard);
    $item['evaluation'] = $evaluation;
    $evaluated[] = $item;
    $counts[$evaluation['confidence']] = ($counts[$evaluation['confidence']] ?? 0) + 1;
}

$operations = OccupationMergePlanner::plan($evaluated);
$counts['operations'] = count($operations);

$report = [
    'generated_at' => $now->format('Y-m-d\TH:i:s\Z'),
    'window' => [
        'from' => $from->format('Y-m-d H:i:s.v'),
        'to' => $to->format('Y-m-d H:i:s.v'),
        'room' => $opts['room'] ?? null,
    ],
    'config' => [
        'open_cap_seconds' => $openCap,
        'close_guard_seconds' => $closeGuard,
    ],
    'counts' => $counts,
    'pairs' => array_map(static function (array $item): array {
        return [
            'source' => [
                'id' => (int) $item['source']['id'],
                'room_code' => $item['source']['room_code'] ?? null,
                'opened_at' => $item['source']['opened_at'],
                'origin' => $item['source']['origin'],
                'status' => $item['source']['status'],
            ],
            'target' => [
                'id' => (int) $item['target']['id'],
                'opened_at' => $item['target']['opened_at'],
                'origin' => $item['target']['origin'],
                'status' => $item['target']['status'],
            ],
            'gap_seconds' => (int) $item['candidate']['gap_seconds'],
            'evidence' => [
                'presence_applied' => (bool) $item['candidate']['presence_applied'],
                'close_at' => $item['candidate']['close_at'],
                'close_matches_target' => (bool) $item['candidate']['close_matches_target'],
                'extra_open' => (bool) $item['candidate']['extra_open'],
                'target_first_event' => $item['candidate']['target_first_event'],
            ],
            'confidence' => $item['evaluation']['confidence'],
            'action' => $item['evaluation']['action'],
            'reasons' => $item['evaluation']['reasons'],
        ];
    }, $evaluated),
    'operations' => $operations,
];

if (isset($opts['json'])) {
    $path = (string) $opts['json'];
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        fwrite(STDERR, "[occupation-merge] no se pudo crear {$dir}\n");
        exit(1);
    }
    $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents($path, $json . "\n", LOCK_EX) === false) {
        fwrite(STDERR, "[occupation-merge] no se pudo escribir {$path}\n");
        exit(1);
    }
    echo "Informe: {$path}\n";
}

echo sprintf(
    "Ventana %s → %s | candidatos=%d high=%d medium=%d reject=%d operaciones=%d\n",
    $from->format('Y-m-d H:i'),
    $to->format('Y-m-d H:i'),
    $counts['candidates'],
    $counts['high'],
    $counts['medium'],
    $counts['reject'],
    $counts['operations']
);

foreach ($evaluated as $item) {
    $confidence = (string) $item['evaluation']['confidence'];
    if ($confidence === OccupationLostEntryAuditor::CONFIDENCE_REJECT) {
        continue;
    }
    if ($confidence === OccupationLostEntryAuditor::CONFIDENCE_MEDIUM && empty($opts['include-medium'])) {
        continue;
    }
    echo sprintf(
        "  %-6s %6d → %-6d %-10s %5ds  %s → %s  close=%s  %s\n",
        strtoupper($confidence),
        (int) $item['source']['id'],
        (int) $item['target']['id'],
        (string) ($item['source']['room_code'] ?? ''),
        (int) $item['candidate']['gap_seconds'],
        (string) $item['source']['origin'],
        (string) $item['target']['origin'],
        !empty($item['candidate']['close_matches_target']) ? 'sí' : 'no',
        implode(',', $item['evaluation']['reasons'])
    );
}

if ($counts['medium'] > 0 && empty($opts['include-medium'])) {
    echo "  ({$counts['medium']} casos medios ocultos; usa --include-medium para verlos)\n";
}

if (empty($opts['apply'])) {
    echo "Dry-run: no se ha modificado nada.\n";
    exit(0);
}

if ($operations === []) {
    echo "Nada que unir.\n";
    exit(0);
}

$batch = [
    'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'window' => $report['window'],
    'entries' => [],
];
$applied = 0;
$failed = 0;
foreach ($operations as $operation) {
    try {
        $result = $service->merge($operation, true, dirname(__DIR__) . '/run', 'cli');
        $batch['entries'][] = [
            'operation' => $operation,
            'result' => $result,
        ];
        $applied++;
        echo sprintf(
            "  APPLY  target=%d sources=%s opened_at=%s snapshot=%s\n",
            (int) $result['target_id'],
            implode(',', $result['source_ids']),
            (string) $result['opened_at'],
            (string) ($result['snapshot_path'] ?? '')
        );
    } catch (Throwable $e) {
        $failed++;
        $batch['entries'][] = [
            'operation' => $operation,
            'error' => $e->getMessage(),
        ];
        fwrite(STDERR, sprintf(
            "  ERROR  target=%d sources=%s: %s\n",
            (int) $operation['target_id'],
            implode(',', $operation['source_ids']),
            $e->getMessage()
        ));
    }
}

$runDir = realpath(dirname(__DIR__) . '/run') ?: (dirname(__DIR__) . '/run');
$batchPath = $runDir . '/occupation-merge-batch-' . gmdate('Ymd\THis\Z') . '.json';
$json = json_encode($batch, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json !== false && file_put_contents($batchPath, $json . "\n", LOCK_EX) !== false) {
    echo "Lote: {$batchPath}\n";
}

echo "Aplicadas={$applied} fallidas={$failed}\n";
exit($failed > 0 ? 1 : 0);
