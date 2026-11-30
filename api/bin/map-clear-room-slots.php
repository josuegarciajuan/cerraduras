#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * map-clear-room-slots.php — F149.9.
 *
 * Libera **todas** las posiciones de habitación (`kind=ROOM`) del plano sin
 * borrar ni tocar las salas: las deja en la bandeja del editor y los huecos
 * quedan vacíos. Las posiciones de cámara (`kind=CAMERA`) y los vínculos
 * cámara → hueco (`hotel_camera_slots`) **no se tocan**.
 *
 * La operación se hace con `MapAssignmentService::apply()`, así que:
 *   - sube la `revision` del layout (los clientes recargan el plano),
 *   - deja auditoría en `map_assignment_history`,
 *   - respeta las claves foráneas y los `UNIQUE`.
 *
 * Antes de escribir guarda un lote en `api/run/map-clear-room-slots-<ts>.json`
 * con las asignaciones anteriores para poder restaurarlas con `--rollback`.
 *
 * Uso:
 *   php bin/map-clear-room-slots.php                 # dry-run (no escribe)
 *   php bin/map-clear-room-slots.php --apply         # libera los huecos
 *   php bin/map-clear-room-slots.php --apply --floors=2,3
 *   php bin/map-clear-room-slots.php --rollback=api/run/map-clear-room-slots-XXX.json
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelMap\MapAssignmentService;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

// ── Argumentos ────────────────────────────────────────────────────────
$mode = 'dry-run';
$layoutCode = 'viavalentia';
$floorFilter = [];
$rollbackFile = '';

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $mode = 'apply';
    } elseif (preg_match('/^--floors=(.+)$/', $arg, $m)) {
        foreach (explode(',', $m[1]) as $f) {
            $f = trim($f);
            if ($f !== '' && ctype_digit($f)) {
                $floorFilter[] = (int) $f;
            }
        }
    } elseif (preg_match('/^--layout=(.+)$/', $arg, $m)) {
        $layoutCode = trim($m[1]);
    } elseif (preg_match('/^--rollback=(.+)$/', $arg, $m)) {
        $rollbackFile = (string) $m[1];
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Uso: php bin/map-clear-room-slots.php [--apply] [--floors=2,3,4] [--layout=viavalentia]\n"
            . "     php bin/map-clear-room-slots.php --rollback=api/run/map-clear-room-slots-XXX.json\n");
        exit(0);
    } else {
        fwrite(STDERR, "[map-clear-room-slots] argumento no reconocido: {$arg}\n");
        exit(2);
    }
}

$out = static function (string $line): void {
    fwrite(STDOUT, $line . "\n");
};
$err = static function (string $line): void {
    fwrite(STDERR, $line . "\n");
};

$pdo = PdoFactory::make();

$layoutStmt = $pdo->prepare('SELECT id, revision FROM map_layouts WHERE code = :c');
$layoutStmt->execute([':c' => $layoutCode]);
$layout = $layoutStmt->fetch(PDO::FETCH_ASSOC);
if ($layout === false) {
    $err("[map-clear-room-slots] no existe el layout «{$layoutCode}»");
    exit(2);
}
$layoutId = (int) $layout['id'];

/**
 * Lee las asignaciones de habitación ocupadas respetando el filtro de plantas.
 *
 * @param list<int> $floors
 * @return list<array{floor:int,slot_key:string,room_id:int,room_code:?string}>
 */
function occupiedRoomSlots(PDO $pdo, int $layoutId, array $floors): array
{
    $sql = "SELECT a.floor, a.slot_key, a.room_id, r.code AS room_code
              FROM map_slot_assignments a
              LEFT JOIN rooms r ON r.id = a.room_id
             WHERE a.layout_id = :l AND a.kind = 'ROOM' AND a.room_id IS NOT NULL";
    $params = [':l' => $layoutId];
    if ($floors !== []) {
        $sql .= ' AND a.floor IN (' . implode(',', array_map('intval', $floors)) . ')';
    }
    $sql .= ' ORDER BY a.floor ASC, a.slot_key ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $rows[] = [
            'floor' => (int) $row['floor'],
            'slot_key' => (string) $row['slot_key'],
            'room_id' => (int) $row['room_id'],
            'room_code' => $row['room_code'] !== null ? (string) $row['room_code'] : null,
        ];
    }
    return $rows;
}

// ── Rollback ──────────────────────────────────────────────────────────
if ($rollbackFile !== '') {
    if (!is_file($rollbackFile)) {
        $err("[map-clear-room-slots] no existe el lote: {$rollbackFile}");
        exit(2);
    }
    $batch = json_decode((string) file_get_contents($rollbackFile), true);
    if (!is_array($batch) || !isset($batch['assignments']) || !is_array($batch['assignments'])) {
        $err('[map-clear-room-slots] lote inválido');
        exit(2);
    }
    if (($batch['layout'] ?? $layoutCode) !== $layoutCode) {
        $err('[map-clear-room-slots] el lote pertenece a otro layout: ' . (string) $batch['layout']);
        exit(2);
    }

    $changes = [];
    foreach ($batch['assignments'] as $row) {
        $changes[] = [
            'floor' => (int) $row['floor'],
            'slot_key' => (string) $row['slot_key'],
            'kind' => 'ROOM',
            'room_id' => (int) $row['room_id'],
        ];
    }
    if ($changes === []) {
        $out('[map-clear-room-slots] el lote no tiene asignaciones que restaurar');
        exit(0);
    }

    $service = new MapAssignmentService($pdo);
    $result = $service->apply($layoutCode, null, $changes, 'cli:map-clear-room-slots', 'cli');
    $out("[map-clear-room-slots] restauradas {$result['applied']} asignaciones; revisión {$result['revision']}");
    exit(0);
}

// ── Liberar huecos ────────────────────────────────────────────────────
$rows = occupiedRoomSlots($pdo, $layoutId, $floorFilter);
$total = count($rows);
$rev = (int) $layout['revision'];

$out("[map-clear-room-slots] layout={$layoutCode} revisión={$rev} habitaciones_colocadas={$total}");
foreach ($rows as $row) {
    $code = $row['room_code'] ?? ('#' . $row['room_id']);
    $out(sprintf('  - planta %d · hueco %-4s ← %s', $row['floor'], $row['slot_key'], $code));
}

if ($total === 0) {
    $out('[map-clear-room-slots] no hay habitaciones colocadas; nada que liberar');
    exit(0);
}

if ($mode !== 'apply') {
    $out('[map-clear-room-slots] dry-run: no se ha escrito nada. Usa --apply para liberar los huecos.');
    exit(0);
}

// Lote de respaldo antes de tocar la BD.
$runDir = __DIR__ . '/../run';
if (!is_dir($runDir) && !mkdir($runDir, 0775, true) && !is_dir($runDir)) {
    $err("[map-clear-room-slots] no se pudo crear {$runDir}");
    exit(2);
}
$stamp = gmdate('Ymd\THis\Z');
$batchFile = $runDir . '/map-clear-room-slots-' . $stamp . '.json';
$batch = [
    'kind' => 'map-clear-room-slots',
    'layout' => $layoutCode,
    'created_at' => gmdate('c'),
    'revision_before' => $rev,
    'assignments' => $rows,
];
if (file_put_contents($batchFile, json_encode($batch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n") === false) {
    $err('[map-clear-room-slots] no se pudo escribir el lote de respaldo; no se toca la BD');
    exit(2);
}
$out("[map-clear-room-slots] lote de respaldo: {$batchFile}");

$changes = [];
foreach ($rows as $row) {
    $changes[] = [
        'floor' => $row['floor'],
        'slot_key' => $row['slot_key'],
        'kind' => 'ROOM',
        'room_id' => null,
    ];
}

try {
    $service = new MapAssignmentService($pdo);
    $result = $service->apply($layoutCode, null, $changes, 'cli:map-clear-room-slots', 'cli');
} catch (Throwable $e) {
    $err('[map-clear-room-slots] error: ' . $e->getMessage());
    $err('[map-clear-room-slots] el lote de respaldo se conserva en ' . $batchFile);
    exit(1);
}

$out("[map-clear-room-slots] liberados {$result['applied']} huecos; revisión {$result['revision']}");
$out('[map-clear-room-slots] las salas siguen existiendo; solo han dejado de estar colocadas en el plano');
exit(0);
