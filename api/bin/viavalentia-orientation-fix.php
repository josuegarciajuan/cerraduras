#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * viavalentia-orientation-fix.php — F149.3 / RF-612…RF-616.
 *
 * Corrige la orientación del plano «Vía Valentia»: la plantilla estaba
 * espejada respecto al croquis real, así que la 201 quedaba donde va la 220
 * (y así en las tres plantas) y los pares de cámaras C1/C2 y C4/C5 llevaban
 * el canal contrario.
 *
 * Qué hace:
 *   1. Coloca cada sala `NNN` en el hueco que le da la plantilla corregida
 *      (`H{n}` ↔ sufijo `21−n`).
 *   2. Intercambia el `hotel_camera_id` de las posiciones C1↔C2 y C4↔C5.
 *   3. Recalcula los vínculos cámara → sala de la plantilla: **nunca toca los
 *      vínculos `manual`**.
 *   4. Actualiza la nota de la sala (`F149 Vía Valentia · Hxx`) y el hash de
 *      la plantilla del layout.
 *   5. Deja un lote en `api/run/viavalentia-orientation-<ts>.json` con el
 *      estado anterior para `--rollback`.
 *
 * Es idempotente: si ya está corregido no escribe nada y sale con 0.
 *
 * Uso:
 *   php bin/viavalentia-orientation-fix.php                 # dry-run
 *   php bin/viavalentia-orientation-fix.php --apply
 *   php bin/viavalentia-orientation-fix.php --apply --floors=2,3
 *   php bin/viavalentia-orientation-fix.php --rollback=api/run/viavalentia-orientation-XXX.json
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelMap\MapTemplate;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

// ── Argumentos ────────────────────────────────────────────────────────
$mode = 'dry-run';
$floorFilter = [];
$layoutCode = 'viavalentia';
$codePrefix = '';
$rollbackFile = '';
$dryWrite = false;
$templateFile = __DIR__ . '/../config/map/viavalentia.v1.json';

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $mode = 'apply';
    } elseif ($arg === '--dry-write') {
        // Escribe todo y deshace la transacción: prueba de punta a punta sin dejar rastro.
        $mode = 'apply';
        $dryWrite = true;
    } elseif (preg_match('/^--floors=(.+)$/', $arg, $m)) {
        foreach (explode(',', $m[1]) as $f) {
            $f = trim($f);
            if ($f !== '' && ctype_digit($f)) {
                $floorFilter[] = (int) $f;
            }
        }
    } elseif (preg_match('/^--layout=(.+)$/', $arg, $m)) {
        $layoutCode = trim($m[1]);
    } elseif (preg_match('/^--code-prefix=(.*)$/', $arg, $m)) {
        $codePrefix = (string) $m[1];
    } elseif (preg_match('/^--rollback=(.+)$/', $arg, $m)) {
        $rollbackFile = (string) $m[1];
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Uso: php bin/viavalentia-orientation-fix.php [--apply] [--floors=2,3,4] [--layout=viavalentia] [--code-prefix=X]\n"
            . "     php bin/viavalentia-orientation-fix.php --rollback=api/run/viavalentia-orientation-XXX.json\n");
        exit(0);
    } else {
        fwrite(STDERR, "[viavalentia-orientation-fix] argumento no reconocido: {$arg}\n");
        exit(2);
    }
}

$out = static function (string $line): void {
    fwrite(STDOUT, $line . "\n");
};
$err = static function (string $line): void {
    fwrite(STDERR, $line . "\n");
};

/**
 * Sustituye las asignaciones de las plantas indicadas por las filas dadas.
 * Borra e inserta dentro de la transacción del llamante: respeta las claves
 * foráneas y los `UNIQUE` sin desplazamientos temporales.
 *
 * @param list<array{floor:int,slot_key:string,kind:string,room_id:?int,camera_id:?int}> $rows
 */
function replaceRows(PDO $pdo, int $layoutId, array $floors, array $rows, int $version): int
{
    if ($floors === []) {
        return 0;
    }
    $in = implode(',', array_map('intval', $floors));
    $pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id = {$layoutId} AND floor IN ({$in})");
    $ins = $pdo->prepare(
        'INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
         VALUES (:l, :f, :s, :k, :r, :c, :v)'
    );
    $n = 0;
    foreach ($rows as $row) {
        $ins->execute([
            ':l' => $layoutId,
            ':f' => (int) $row['floor'],
            ':s' => (string) $row['slot_key'],
            ':k' => (string) $row['kind'],
            ':r' => $row['room_id'] !== null ? (int) $row['room_id'] : null,
            ':c' => $row['camera_id'] !== null ? (int) $row['camera_id'] : null,
            ':v' => $version,
        ]);
        $n++;
    }
    return $n;
}

$pdo = PdoFactory::make();

// ── Rollback ──────────────────────────────────────────────────────────
if ($rollbackFile !== '') {
    $batch = json_decode((string) file_get_contents($rollbackFile), true);
    if (!is_array($batch) || ($batch['kind'] ?? '') !== 'viavalentia-orientation') {
        $err('[viavalentia-orientation-fix] el fichero de rollback no es válido');
        exit(2);
    }
    $stmt = $pdo->prepare('SELECT id, revision FROM map_layouts WHERE code = :c');
    $stmt->execute([':c' => (string) ($batch['layout_code'] ?? $layoutCode)]);
    $layout = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($layout === false) {
        $err('[viavalentia-orientation-fix] layout no encontrado');
        exit(2);
    }
    $layoutId = (int) $layout['id'];

    $out('[viavalentia-orientation-fix] rollback ' . basename($rollbackFile));
    $out(sprintf('  asignaciones a restaurar: %d · vínculos a reponer: %d',
        count($batch['previous']['rooms'] ?? []) + count($batch['previous']['cameras'] ?? []),
        count($batch['previous']['deleted_links'] ?? [])));

    if ($mode !== 'apply') {
        $out('[viavalentia-orientation-fix] dry-run: añade --apply para escribir.');
        exit(0);
    }

    $pdo->beginTransaction();
    try {
        $template = MapTemplate::fromFile($templateFile);
        $version = $template->version();
        $floors = array_map('intval', $batch['floors'] ?? []);
        if ($floors === []) {
            $floors = [2, 3, 4];
        }
        replaceRows($pdo, $layoutId, $floors, $batch['previous']['rows'] ?? [], $version);

        $insLink = $pdo->prepare(
            'INSERT IGNORE INTO hotel_camera_slots (layout_id, floor, slot_key, camera_id, coverage)
             VALUES (:l, :f, :s, :c, :v)'
        );
        foreach ($batch['previous']['deleted_links'] ?? [] as $link) {
            $insLink->execute([
                ':l' => $layoutId,
                ':f' => (int) $link['floor'],
                ':s' => (string) $link['slot_key'],
                ':c' => (int) $link['camera_id'],
                ':v' => (string) $link['coverage'],
            ]);
        }
        $updNote = $pdo->prepare('UPDATE rooms SET notes = :n WHERE id = :id');
        foreach ($batch['previous']['notes'] ?? [] as $row) {
            $updNote->execute([':n' => $row['note'], ':id' => (int) $row['room_id']]);
        }
        $rev = (int) $layout['revision'] + 1;
        $pdo->prepare('UPDATE map_layouts SET revision = :r WHERE id = :id')->execute([':r' => $rev, ':id' => $layoutId]);
        $pdo->prepare(
            'INSERT INTO map_assignment_history (layout_id, revision, actor, origin, changes_json)
             VALUES (:l, :r, :a, :o, :c)'
        )->execute([
            ':l' => $layoutId, ':r' => $rev, ':a' => 'bin/viavalentia-orientation-fix', ':o' => 'rollback',
            ':c' => json_encode($batch['previous'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $err('[viavalentia-orientation-fix] rollback falló: ' . $e->getMessage());
        exit(1);
    }
    $out('[viavalentia-orientation-fix] rollback aplicado.');
    exit(0);
}

// ── Plan ──────────────────────────────────────────────────────────────
$template = MapTemplate::fromFile($templateFile);
$errors = $template->validate();
if ($errors !== []) {
    $err('[viavalentia-orientation-fix] la plantilla no es válida:');
    foreach ($errors as $e) {
        $err(' - ' . $e['code'] . ' ' . $e['path'] . ': ' . $e['message']);
    }
    exit(2);
}

$stmt = $pdo->prepare('SELECT id, revision, template_version, template_sha256 FROM map_layouts WHERE code = :c');
$stmt->execute([':c' => $layoutCode]);
$layout = $stmt->fetch(PDO::FETCH_ASSOC);
if ($layout === false) {
    $err('[viavalentia-orientation-fix] layout no encontrado: ' . $layoutCode);
    exit(2);
}
$layoutId = (int) $layout['id'];
$version = $template->version();

$floors = [];
foreach ($template->floors() as $f) {
    $n = (int) $f['n'];
    if ($floorFilter === [] || in_array($n, $floorFilter, true)) {
        $floors[] = $n;
    }
}
if ($floors === []) {
    $err('[viavalentia-orientation-fix] ninguna planta seleccionada');
    exit(2);
}

// Salas deseadas: código = planta·100 + sufijo.
$findRoom = $pdo->prepare('SELECT id, floor, notes FROM rooms WHERE code = :c');
$roomDesired = [];   // "floor/slot" => ['room_id'=>int,'code'=>string]
$roomByCode = [];
$roomCodeById = [];
foreach ($floors as $floor) {
    foreach ($template->roomSlots() as $slot) {
        $suffix = (int) $slot['suffix'];
        $code = $codePrefix . (string) ($floor * 100 + $suffix);
        $findRoom->execute([':c' => $code]);
        $row = $findRoom->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            $err('[viavalentia-orientation-fix] falta la sala ' . $code);
            exit(3);
        }
        if ((int) $row['floor'] !== $floor && (int) $row['floor'] !== 0) {
            $err(sprintf('[viavalentia-orientation-fix] la sala %s está en la planta %d', $code, (int) $row['floor']));
            exit(3);
        }
        $roomDesired[$floor . '/' . $slot['key']] = [
            'room_id' => (int) $row['id'],
            'code' => $code,
            'notes' => (string) ($row['notes'] ?? ''),
        ];
        $roomByCode[$code] = (int) $row['id'];
        $roomCodeById[(int) $row['id']] = $code;
    }
}

// Cámaras deseadas: la plantilla manda el canal de cada posición.
$channels = $template->cameraChannels();
$findCam = $pdo->prepare('SELECT id, code, archived_at FROM hotel_cameras WHERE code = :c');
$camDesired = [];    // "floor/slot" => ['camera_id'=>int,'code'=>string]
$camCodeById = [];
foreach ($floors as $floor) {
    $map = $channels[(string) $floor] ?? [];
    foreach ($template->cameraSlots() as $cam) {
        $key = (string) $cam['key'];
        $code = (string) ($map[$key] ?? '');
        if ($code === '') {
            $err(sprintf('[viavalentia-orientation-fix] la plantilla no declara canal para %d/%s', $floor, $key));
            exit(3);
        }
        $findCam->execute([':c' => $code]);
        $row = $findCam->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            $err('[viavalentia-orientation-fix] falta la cámara ' . $code);
            exit(3);
        }
        if ($row['archived_at'] !== null) {
            $err('[viavalentia-orientation-fix] la cámara ' . $code . ' está archivada');
            exit(3);
        }
        $camDesired[$floor . '/' . $key] = ['camera_id' => (int) $row['id'], 'code' => $code];
        $camCodeById[(int) $row['id']] = $code;
    }
}

// Estado actual.
$current = [];
$stmt = $pdo->prepare(
    'SELECT floor, slot_key, kind, room_id, hotel_camera_id FROM map_slot_assignments
      WHERE layout_id = :l AND floor IN (' . implode(',', array_map('intval', $floors)) . ')'
);
$stmt->execute([':l' => $layoutId]);
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
    $current[(int) $row['floor'] . '/' . (string) $row['slot_key']] = $row;
}

// Vínculos cámara → hueco esperados (F152: la unidad es el hueco, no la sala).
// Se derivan de `camera_slots[].covers[]` tras el intercambio de canales.
$roomSlots = [];
foreach ($template->roomSlots() as $slot) {
    $roomSlots[(string) $slot['key']] = true;
}
$expectedLinks = [];   // "floor|slot|cam" => ['floor','slot_key','camera_id','coverage']
foreach ($floors as $floor) {
    foreach ($template->cameraSlots() as $cam) {
        $key = (int) $floor . '/' . (string) $cam['key'];
        $camRow = $camDesired[$key] ?? null;
        if ($camRow === null) {
            continue;
        }
        foreach (($cam['covers'] ?? []) as $cover) {
            $roomSlot = (string) ($cover['slot'] ?? '');
            if (!isset($roomSlots[$roomSlot])) {
                continue;
            }
            $linkKey = $floor . '|' . $roomSlot . '|' . $camRow['camera_id'];
            $expectedLinks[$linkKey] = [
                'floor' => (int) $floor,
                'slot_key' => $roomSlot,
                'camera_id' => (int) $camRow['camera_id'],
                'coverage' => (string) ($cover['coverage'] ?? 'direct'),
            ];
        }
    }
}

$roomChanges = [];
foreach ($roomDesired as $slotKey => $want) {
    $have = $current[$slotKey] ?? null;
    if ($have !== null && $have['kind'] === 'ROOM' && (int) $have['room_id'] === $want['room_id']) {
        continue;
    }
    [$floor, $slot] = explode('/', $slotKey, 2);
    $roomChanges[] = [
        'floor' => (int) $floor,
        'slot_key' => $slot,
        'from_room_id' => $have !== null && $have['room_id'] !== null ? (int) $have['room_id'] : null,
        'room_id' => $want['room_id'],
        'code' => $want['code'],
    ];
}
$camChanges = [];
foreach ($camDesired as $slotKey => $want) {
    $have = $current[$slotKey] ?? null;
    if ($have !== null && $have['kind'] === 'CAMERA' && (int) $have['hotel_camera_id'] === $want['camera_id']) {
        continue;
    }
    [$floor, $slot] = explode('/', $slotKey, 2);
    $camChanges[] = [
        'floor' => (int) $floor,
        'slot_key' => $slot,
        'from_camera_id' => $have !== null && $have['hotel_camera_id'] !== null ? (int) $have['hotel_camera_id'] : null,
        'camera_id' => $want['camera_id'],
        'code' => $want['code'],
    ];
}

// Vínculos actuales cámara → hueco de las plantas seleccionadas.
$stmt = $pdo->prepare(
    'SELECT floor, slot_key, camera_id, coverage FROM hotel_camera_slots
      WHERE layout_id = :l AND floor IN (' . implode(',', array_map('intval', $floors)) . ')'
);
$stmt->execute([':l' => $layoutId]);
$linksToDelete = [];
$existingLinks = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
    $linkKey = (int) $row['floor'] . '|' . (string) $row['slot_key'] . '|' . (int) $row['camera_id'];
    $coverage = (string) $row['coverage'];
    $existingLinks[$linkKey] = $coverage;
    if (isset($expectedLinks[$linkKey]) || $coverage === 'manual') {
        continue;
    }
    $linksToDelete[] = [
        'floor' => (int) $row['floor'],
        'slot_key' => (string) $row['slot_key'],
        'camera_id' => (int) $row['camera_id'],
        'coverage' => $coverage,
    ];
}
$linksToCreate = [];
foreach ($expectedLinks as $key => $link) {
    if (!isset($existingLinks[$key])) {
        $linksToCreate[] = $link;
    }
}

// Notas de sala: `F149 Vía Valentia · Hxx`.
$noteChanges = [];
foreach ($roomDesired as $slotKey => $want) {
    [, $slot] = explode('/', $slotKey, 2);
    $expectedNote = 'F149 Vía Valentia · ' . $slot;
    if (preg_match('/^F149 Vía Valentia · H\d{2}$/', $want['notes']) !== 1) {
        continue;
    }
    if ($want['notes'] === $expectedNote) {
        continue;
    }
    $noteChanges[] = ['room_id' => $want['room_id'], 'code' => $want['code'], 'from' => $want['notes'], 'to' => $expectedNote];
}

$hashChanged = ((string) $layout['template_sha256']) !== $template->sha256();

// ── Informe ───────────────────────────────────────────────────────────
$out(sprintf('[viavalentia-orientation-fix] layout %s · plantas %s · %s', $layoutCode, implode(',', $floors), $mode === 'apply' ? 'APPLY' : 'dry-run'));
$out(sprintf('  salas a recolocar: %d · cámaras a intercambiar: %d', count($roomChanges), count($camChanges)));
$out(sprintf('  vínculos a borrar: %d · a crear: %d · notas a actualizar: %d',
    count($linksToDelete), count($linksToCreate), count($noteChanges)));
if ($hashChanged) {
    $out('  hash de la plantilla desactualizado: se actualizará en el layout');
}
foreach (array_slice($roomChanges, 0, 6) as $c) {
    $out(sprintf('    planta %d: %s → %s (antes %s)', $c['floor'], $c['code'], $c['slot_key'],
        $c['from_room_id'] === null ? '—' : ($roomCodeById[$c['from_room_id']] ?? (string) $c['from_room_id'])));
}
foreach (array_slice($camChanges, 0, 6) as $c) {
    $out(sprintf('    planta %d: %s → %s (antes %s)', $c['floor'], $c['slot_key'], $c['code'],
        $c['from_camera_id'] === null ? '—' : ($camCodeById[$c['from_camera_id']] ?? (string) $c['from_camera_id'])));
}

if ($roomChanges === [] && $camChanges === [] && $linksToDelete === [] && $linksToCreate === []
    && $noteChanges === [] && !$hashChanged) {
    $out('[viavalentia-orientation-fix] ya está corregido: no hay nada que hacer.');
    exit(0);
}

if ($mode !== 'apply') {
    $out('[viavalentia-orientation-fix] dry-run: no se ha escrito nada. Usa --apply para aplicar.');
    exit(0);
}

// ── Aplicación ────────────────────────────────────────────────────────
$previous = [
    'rows' => array_values(array_map(static fn(array $row): array => [
        'floor' => (int) $row['floor'],
        'slot_key' => (string) $row['slot_key'],
        'kind' => (string) $row['kind'],
        'room_id' => $row['room_id'] !== null ? (int) $row['room_id'] : null,
        'camera_id' => $row['hotel_camera_id'] !== null ? (int) $row['hotel_camera_id'] : null,
    ], $current)),
    'deleted_links' => $linksToDelete,
    'notes' => [],
];
foreach ($noteChanges as $c) {
    $previous['notes'][] = ['room_id' => $c['room_id'], 'note' => $c['from']];
}

// Filas deseadas de todas las plantas seleccionadas (salas + cámaras).
$desiredRows = [];
foreach ($roomDesired as $slotKey => $want) {
    [$floor, $slot] = explode('/', $slotKey, 2);
    $desiredRows[] = ['floor' => (int) $floor, 'slot_key' => $slot, 'kind' => 'ROOM',
        'room_id' => $want['room_id'], 'camera_id' => null];
}
foreach ($camDesired as $slotKey => $want) {
    [$floor, $slot] = explode('/', $slotKey, 2);
    $desiredRows[] = ['floor' => (int) $floor, 'slot_key' => $slot, 'kind' => 'CAMERA',
        'room_id' => null, 'camera_id' => $want['camera_id']];
}

// No se borra nada que no esté contemplado: cualquier fila ajena en estas
// plantas (otra posición o de otro tipo) haría que la sustitución la perdiera.
$desiredSlots = [];
foreach ($desiredRows as $row) {
    $desiredSlots[$row['floor'] . '/' . $row['slot_key']] = $row['kind'];
}
foreach ($current as $slotKey => $row) {
    if (!isset($desiredSlots[$slotKey])) {
        $err('[viavalentia-orientation-fix] asignación inesperada en ' . $slotKey . ': se aborta sin tocar nada');
        exit(3);
    }
    if ($desiredSlots[$slotKey] !== (string) $row['kind']) {
        $err('[viavalentia-orientation-fix] tipo inesperado en ' . $slotKey . ': se aborta sin tocar nada');
        exit(3);
    }
}

$runDir = __DIR__ . '/../run';
if (!is_dir($runDir) && !mkdir($runDir, 0775, true) && !is_dir($runDir)) {
    $err('[viavalentia-orientation-fix] no se pudo crear ' . $runDir);
    exit(1);
}
$batchFile = $runDir . '/viavalentia-orientation-' . gmdate('Ymd\THis\Z') . '-' . bin2hex(random_bytes(3)) . '.json';
$batch = [
    'kind' => 'viavalentia-orientation',
    'ts' => gmdate('c'),
    'layout_code' => $layoutCode,
    'floors' => $floors,
    'template_sha256_before' => (string) $layout['template_sha256'],
    'template_sha256_after' => $template->sha256(),
    'previous' => $previous,
];
file_put_contents($batchFile, json_encode($batch, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

$pdo->beginTransaction();
try {
    $touchedRows = replaceRows($pdo, $layoutId, $floors, $desiredRows, $version);
    $touchedRooms = count($roomDesired);
    $touchedCams = count($camDesired);

    $delLink = $pdo->prepare(
        'DELETE FROM hotel_camera_slots
          WHERE layout_id = :l AND floor = :f AND slot_key = :s AND camera_id = :c AND coverage = :v'
    );
    foreach ($linksToDelete as $link) {
        $delLink->execute([
            ':l' => $layoutId,
            ':f' => $link['floor'],
            ':s' => $link['slot_key'],
            ':c' => $link['camera_id'],
            ':v' => $link['coverage'],
        ]);
    }
    $insLink = $pdo->prepare(
        'INSERT IGNORE INTO hotel_camera_slots (layout_id, floor, slot_key, camera_id, coverage)
         VALUES (:l, :f, :s, :c, :v)'
    );
    $linksCreated = 0;
    foreach ($linksToCreate as $link) {
        $insLink->execute([
            ':l' => $layoutId,
            ':f' => $link['floor'],
            ':s' => $link['slot_key'],
            ':c' => $link['camera_id'],
            ':v' => $link['coverage'],
        ]);
        $linksCreated += $insLink->rowCount();
    }

    $updNote = $pdo->prepare('UPDATE rooms SET notes = :n WHERE id = :id');
    foreach ($noteChanges as $c) {
        $updNote->execute([':n' => $c['to'], ':id' => $c['room_id']]);
    }

    if ($hashChanged) {
        $pdo->prepare('UPDATE map_layouts SET template_version = :v, template_sha256 = :s WHERE id = :id')
            ->execute([':v' => $version, ':s' => $template->sha256(), ':id' => $layoutId]);
    }

    $rev = (int) $layout['revision'] + 1;
    $pdo->prepare('UPDATE map_layouts SET revision = :r WHERE id = :id')->execute([':r' => $rev, ':id' => $layoutId]);
    $pdo->prepare(
        'INSERT INTO map_assignment_history (layout_id, revision, actor, origin, changes_json)
         VALUES (:l, :r, :a, :o, :c)'
    )->execute([
        ':l' => $layoutId, ':r' => $rev, ':a' => 'bin/viavalentia-orientation-fix', ':o' => 'orientation-fix',
        ':c' => json_encode([
            'rooms' => $roomChanges,
            'cameras' => $camChanges,
            'links_deleted' => count($linksToDelete),
            'links_created' => $linksCreated,
            'notes' => count($noteChanges),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);

    if ($dryWrite) {
        $pdo->rollBack();
        @unlink($batchFile);
        $out(sprintf('[viavalentia-orientation-fix] dry-write: %d filas escritas y deshechas (sin rastro)',
            $touchedRows));
        exit(0);
    }
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $err('[viavalentia-orientation-fix] fallo al aplicar: ' . $e->getMessage());
    $err('  lote para rollback: ' . $batchFile);
    exit(1);
}

$out(sprintf('[viavalentia-orientation-fix] aplicado: %d filas (%d salas, %d cámaras), %d vínculos borrados, %d creados, %d notas · revisión %d',
    $touchedRows, $touchedRooms, $touchedCams, count($linksToDelete), $linksCreated, count($noteChanges), $rev));
$out('  lote de rollback: ' . $batchFile);
exit(0);
