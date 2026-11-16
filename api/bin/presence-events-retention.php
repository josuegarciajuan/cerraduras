<?php
declare(strict_types=1);

/**
 * bin/presence-events-retention.php — F139/TSK-139.03
 *
 * Borra de `presence_events` el ruido histórico (republicaciones cacheadas),
 * conservando transiciones y todo lo aplicado. Borra por lotes para no bloquear
 * la tabla y respeta las ventanas de captura activas.
 *
 * Por defecto NO borra: exige `--apply`.
 *
 * Uso:
 *   php bin/presence-events-retention.php --report
 *   php bin/presence-events-retention.php --dry-run [--days=7] [--batch=5000]
 *   php bin/presence-events-retention.php --apply   [--days=7] [--batch=5000]
 *
 * Variables:
 *   PRESENCE_EVENTS_RETENTION_DAYS  (def. 7)   días de ruido a conservar
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Presence\PresenceCaptureWindow;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$apply = false;
$report = false;
$days = null;
$batch = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif ($arg === '--dry-run') {
        $apply = false;
    } elseif ($arg === '--report') {
        $report = true;
    } elseif (str_starts_with($arg, '--days=')) {
        $days = (int) substr($arg, 7);
    } elseif (str_starts_with($arg, '--batch=')) {
        $batch = (int) substr($arg, 8);
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/presence-events-retention.php [--report|--dry-run|--apply] [--days=7] [--batch=5000]\n";
        exit(0);
    } else {
        fwrite(STDERR, "[presence-retention] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

$days = $days ?? (int) (Config::get('PRESENCE_EVENTS_RETENTION_DAYS') ?? 2);
$days = max(0, min(3650, $days));
$batch = max(200, min(50000, $batch ?? 5000));

// Solo republicaciones sin información. El resto de descartes conserva valor
// diagnóstico (candidatos, fuera de alcance, refrescos) y no se purga.
$noiseReasons = ['noop', 'heartbeat_noop'];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--reasons=')) {
        $list = array_filter(array_map('trim', explode(',', substr($arg, 10))));
        if ($list !== []) {
            $noiseReasons = $list;
        }
    }
}
$reasonsSql = implode(',', array_map(static fn (string $r): string => "'" . $r . "'", $noiseReasons));

$log = static function (string $msg): void {
    echo "[presence-retention] {$msg}\n";
};

try {
    $pdo = PdoFactory::make();
} catch (\Throwable $e) {
    $log('ERROR de conexión: ' . $e->getMessage());
    exit(1);
}

$capture = new PresenceCaptureWindow(
    (string) (Config::get('PRESENCE_CAPTURE_DIR') ?? (dirname(__DIR__) . '/run/presence-capture'))
);
$capturing = [];
foreach ($pdo->query('SELECT room_id FROM iot_sessions') as $row) {
    $rid = (int) $row['room_id'];
    if ($capture->isActive($rid)) {
        $capturing[] = $rid;
    }
}

$size = $pdo->query('SELECT ROUND((data_length + index_length) / 1048576) AS mb
                       FROM information_schema.tables
                      WHERE table_schema = DATABASE() AND table_name = "presence_events"')->fetch(PDO::FETCH_ASSOC) ?: [];
$totals = ['n' => (int) $pdo->query('SELECT COUNT(*) FROM presence_events')->fetchColumn(), 'mb' => $size['mb'] ?? '?'];
$noise = $pdo->query("SELECT COUNT(*) FROM presence_events
                       WHERE applied = 0 AND discard_reason IN ({$reasonsSql})")->fetchColumn();

$log(sprintf(
    'tabla: %s filas, %s MB; ruido total: %s filas; retención: %d días; lotes: %d',
    number_format((int) ($totals['n'] ?? 0), 0, ',', '.'),
    (string) ($totals['mb'] ?? '?'),
    number_format((int) $noise, 0, ',', '.'),
    $days,
    $batch
));
if ($capturing !== []) {
    $log('ventanas de captura activas (no se toca ese ruido): salas ' . implode(',', $capturing));
}

$cutoff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
    ->modify('-' . $days . ' days')
    ->format('Y-m-d H:i:s.v');

$captureSql = $capturing === [] ? '' : ' AND room_id NOT IN (' . implode(',', $capturing) . ')';
$candidates = $pdo->prepare(
    "SELECT COUNT(*) FROM presence_events
      WHERE applied = 0
        AND discard_reason IN ({$reasonsSql})
        AND occurred_at < :cutoff{$captureSql}"
);
$candidates->execute([':cutoff' => $cutoff]);
$count = (int) $candidates->fetchColumn();
$log('a borrar: ' . number_format($count, 0, ',', '.') . ' filas anteriores a ' . $cutoff);

if ($report || !$apply) {
    $log($report ? 'informe: no se borra nada' : 'dry-run: no se borra nada (usa --apply)');
    exit(0);
}

$deleted = 0;
$stmts = 0;
do {
    $stmt = $pdo->prepare(
        "DELETE FROM presence_events
          WHERE applied = 0
            AND discard_reason IN ({$reasonsSql})
            AND occurred_at < :cutoff{$captureSql}
          LIMIT {$batch}"
    );
    $stmt->execute([':cutoff' => $cutoff]);
    $n = $stmt->rowCount();
    $deleted += $n;
    $stmts++;
    if ($n > 0) {
        echo "  lote {$stmts}: -{$n} (total " . number_format($deleted, 0, ',', '.') . ")\n";
    }
    usleep(50_000);
} while ($n === $batch);

$log('borradas ' . number_format($deleted, 0, ',', '.') . ' filas en ' . $stmts . ' lotes');
$log('siguiente paso recomendado (hora baja): OPTIMIZE TABLE presence_events;');
exit(0);
