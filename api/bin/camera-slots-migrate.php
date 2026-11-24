#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * camera-slots-migrate.php — F152 / RF-624.
 *
 * Traslada los vínculos cámara → habitación heredados (`hotel_camera_rooms`) al
 * **hueco** equivalente del plano (`hotel_camera_slots`):
 *
 *   1. habitación con código `NNN` → hueco de planta N con sufijo NN
 *      (la 201 → hueco 201, que es planta 2 / H20);
 *   2. si no, el hueco que ocupa esa habitación en el layout;
 *   3. si no está en el plano, el vínculo se descarta y se informa.
 *
 * La cobertura (`direct`, `pillar`, `corridor`, `manual`) se conserva. Es
 * idempotente: solo inserta lo que falta. `hotel_camera_rooms` no se modifica.
 *
 * Uso:
 *   php bin/camera-slots-migrate.php                                  # dry-run
 *   php bin/camera-slots-migrate.php --apply                          # aplica
 *   php bin/camera-slots-migrate.php --apply --layout=viavalentia
 *   php bin/camera-slots-migrate.php --rollback=api/run/camera-slots-XXX.json
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelCameras\CameraSlotPlanner;
use App\Domain\HotelCameras\CameraTargetResolver;
use App\Domain\HotelMap\MapTemplate;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$mode = 'dry-run';
$layoutCode = CameraTargetResolver::normalizeLayoutCode();
$rollbackFile = '';
$templateFile = __DIR__ . '/../config/map/viavalentia.v1.json';

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $mode = 'apply';
    } elseif ($arg === '--dry-run') {
        $mode = 'dry-run';
    } elseif (preg_match('/^--layout=(.+)$/', $arg, $m)) {
        $layoutCode = CameraTargetResolver::normalizeLayoutCode($m[1]);
    } elseif (preg_match('/^--rollback=(.+)$/', $arg, $m)) {
        $rollbackFile = $m[1];
    } elseif (preg_match('/^--template=(.+)$/', $arg, $m)) {
        $templateFile = $m[1];
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Uso: php bin/camera-slots-migrate.php [--apply] [--layout=viavalentia] [--rollback=fichero]\n");
        exit(0);
    } else {
        fwrite(STDERR, "[camera-slots-migrate] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

$pdo = PdoFactory::make();
$out = static function (string $s): void {
    fwrite(STDOUT, $s . "\n");
};
$err = static function (string $s): void {
    fwrite(STDERR, $s . "\n");
};

$template = MapTemplate::fromFile($templateFile);
$resolver = new CameraTargetResolver($pdo, $template, $layoutCode);

$stmt = $pdo->prepare('SELECT id, revision, template_version FROM map_layouts WHERE code = :c');
$stmt->execute([':c' => $layoutCode]);
$layout = $stmt->fetch(PDO::FETCH_ASSOC);
if ($layout === false) {
    $err("[camera-slots-migrate] layout no encontrado: {$layoutCode}");
    exit(2);
}
$layoutId = (int) $layout['id'];

// ── Rollback ──────────────────────────────────────────────────────────
if ($rollbackFile !== '') {
    if (!is_file($rollbackFile)) {
        $err("[camera-slots-migrate] no existe el lote: {$rollbackFile}");
        exit(2);
    }
    $batch = json_decode((string) file_get_contents($rollbackFile), true);
    if (!is_array($batch) || !isset($batch['created'], $batch['before'])) {
        $err('[camera-slots-migrate] lote ilegible');
        exit(2);
    }
    $pdo->beginTransaction();
    try {
        $del = $pdo->prepare(
            'DELETE FROM hotel_camera_slots
              WHERE layout_id = :l AND floor = :f AND slot_key = :s AND camera_id = :c'
        );
        foreach ($batch['created'] as $row) {
            $del->execute([
                ':l' => $layoutId,
                ':f' => (int) $row['floor'],
                ':s' => (string) $row['slot_key'],
                ':c' => (int) $row['camera_id'],
            ]);
        }
        $ins = $pdo->prepare(
            'INSERT IGNORE INTO hotel_camera_slots (layout_id, floor, slot_key, camera_id, coverage)
             VALUES (:l, :f, :s, :c, :v)'
        );
        foreach ($batch['before'] as $row) {
            $ins->execute([
                ':l' => $layoutId,
                ':f' => (int) $row['floor'],
                ':s' => (string) $row['slot_key'],
                ':c' => (int) $row['camera_id'],
                ':v' => CameraSlotPlanner::normalizeCoverage((string) ($row['coverage'] ?? 'manual')),
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $err('[camera-slots-migrate] rollback falló: ' . $e->getMessage());
        exit(1);
    }
    $out('[camera-slots-migrate] rollback aplicado.');
    exit(0);
}

// ── Estado heredado ───────────────────────────────────────────────────
$links = [];
foreach ($pdo->query(
    'SELECT h.camera_id, h.room_id, h.coverage, r.code AS room_code, c.archived_at
       FROM hotel_camera_rooms h
       JOIN rooms r ON r.id = h.room_id
       JOIN hotel_cameras c ON c.id = h.camera_id
      ORDER BY h.camera_id ASC, r.code ASC'
)->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
    if ($row['archived_at'] !== null) {
        continue;
    }
    $links[] = [
        'camera_id' => (int) $row['camera_id'],
        'room_id' => (int) $row['room_id'],
        'room_code' => (string) $row['room_code'],
        'coverage' => (string) ($row['coverage'] ?? 'manual'),
    ];
}

$slotByRoom = [];
$stmt = $pdo->prepare(
    "SELECT room_id, floor, slot_key FROM map_slot_assignments
      WHERE layout_id = :l AND kind = 'ROOM' AND room_id IS NOT NULL"
);
$stmt->execute([':l' => $layoutId]);
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
    $slotByRoom[(int) $row['room_id']] = [
        'floor' => (int) $row['floor'],
        'slot_key' => (string) $row['slot_key'],
    ];
}

$plan = CameraSlotPlanner::migrationPlan($links, $slotByRoom, $resolver->slotSuffixes());

// ── Estado actual de hotel_camera_slots ───────────────────────────────
$stmt = $pdo->prepare('SELECT floor, slot_key, camera_id, coverage FROM hotel_camera_slots WHERE layout_id = :l');
$stmt->execute([':l' => $layoutId]);
$existing = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
    $existing[(int) $row['floor'] . '/' . (string) $row['slot_key'] . '/' . (int) $row['camera_id']] = [
        'floor' => (int) $row['floor'],
        'slot_key' => (string) $row['slot_key'],
        'camera_id' => (int) $row['camera_id'],
        'coverage' => (string) $row['coverage'],
    ];
}

$toCreate = [];
foreach ($plan['migrate'] as $row) {
    $key = $row['floor'] . '/' . $row['slot_key'] . '/' . $row['camera_id'];
    $slotCode = $resolver->slotCode((int) $row['floor'], (string) $row['slot_key']);
    $label = $slotCode !== null ? (string) $slotCode : $row['floor'] . '/' . $row['slot_key'];
    if (!isset($existing[$key])) {
        $toCreate[] = $row + ['label' => $label];
        continue;
    }
    $out(sprintf(
        '  = cámara %d ya cubre el hueco %s (%s)',
        $row['camera_id'],
        $label,
        $existing[$key]['coverage']
    ));
}

$out(sprintf('[camera-slots-migrate] layout %s (#%d), %d vínculos heredados', $layoutCode, $layoutId, count($links)));
foreach ($toCreate as $row) {
    $out(sprintf(
        '  + cámara %d → hueco %s (%d/%s, %s, %s) desde habitación %s',
        $row['camera_id'],
        $row['label'],
        $row['floor'],
        $row['slot_key'],
        $row['coverage'],
        $row['source'],
        $row['room_code']
    ));
}
foreach ($plan['conflicts'] as $row) {
    $out(sprintf('  ! conflicto cámara %d hueco %d/%s: se conserva %s', $row['camera_id'], $row['floor'], $row['slot_key'], $row['kept'] ?? '?'));
}
foreach ($plan['discarded'] as $row) {
    $out(sprintf(
        '  - descartado cámara %d · habitación %s (%s)',
        $row['camera_id'],
        $row['room_code'],
        $row['reason']
    ));
}

if ($toCreate === []) {
    $out('[camera-slots-migrate] nada que migrar (idempotente).');
    exit(0);
}

if ($mode !== 'apply') {
    $out(sprintf('[camera-slots-migrate] dry-run: %d vínculo(s) pendientes. Usa --apply.', count($toCreate)));
    exit(0);
}

$batch = [
    'kind' => 'camera-slots-migration',
    'layout' => $layoutCode,
    'layout_id' => $layoutId,
    'created_at' => gmdate('c'),
    'created' => array_map(static fn(array $r): array => [
        'floor' => (int) $r['floor'],
        'slot_key' => (string) $r['slot_key'],
        'camera_id' => (int) $r['camera_id'],
        'coverage' => (string) $r['coverage'],
    ], $toCreate),
    'before' => array_values($existing),
    'discarded' => $plan['discarded'],
];

$pdo->beginTransaction();
try {
    $ins = $pdo->prepare(
        'INSERT IGNORE INTO hotel_camera_slots (layout_id, floor, slot_key, camera_id, coverage)
         VALUES (:l, :f, :s, :c, :v)'
    );
    foreach ($toCreate as $row) {
        $ins->execute([
            ':l' => $layoutId,
            ':f' => $row['floor'],
            ':s' => $row['slot_key'],
            ':c' => $row['camera_id'],
            ':v' => CameraSlotPlanner::normalizeCoverage((string) $row['coverage']),
        ]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $err('[camera-slots-migrate] fallo aplicando: ' . $e->getMessage());
    exit(1);
}

$runDir = __DIR__ . '/../run';
if (!is_dir($runDir)) {
    @mkdir($runDir, 0775, true);
}
$file = $runDir . '/camera-slots-' . gmdate('Ymd\THis\Z') . '.json';
file_put_contents($file, json_encode($batch, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$out(sprintf('[camera-slots-migrate] %d vínculo(s) migrados. Lote: %s', count($toCreate), $file));
exit(0);
