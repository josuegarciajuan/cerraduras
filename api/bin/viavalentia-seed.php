#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * viavalentia-seed.php — F149 / RF-572, RF-574, RF-575.
 *
 * Alta idempotente del hotel «Vía Valentia»:
 *   1. las 60 habitaciones (201–220, 301–320, 401–420) como STANDARD sin pack,
 *   2. el layout `viavalentia` con el hash de la plantilla,
 *   3. las 75 asignaciones de posición (60 salas + 15 cámaras),
 *   4. los 105 vínculos cámara → **hueco** con su calidad de visión (F152).
 *
 * Nunca borra, nunca renombra, nunca cambia la planta de una sala existente y
 * nunca toca los vínculos manuales previos. Cada ejecución deja un lote en
 * `api/run/viavalentia-seed-<ts>.json` que permite revertir **solo lo creado**.
 *
 * Uso:
 *   php bin/viavalentia-seed.php                      # dry-run (no escribe)
 *   php bin/viavalentia-seed.php --apply              # aplica
 *   php bin/viavalentia-seed.php --apply --floors=2,3
 *   php bin/viavalentia-seed.php --apply --code-prefix=T149- --layout=t149
 *   php bin/viavalentia-seed.php --rollback=api/run/viavalentia-seed-XXX.json
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelMap\MapSeedPlanner;
use App\Domain\HotelMap\MapTemplate;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

// ── Argumentos ────────────────────────────────────────────────────────
$mode = 'dry-run';
$floors = [];
$codePrefix = '';
$layoutCode = '';
$rollbackFile = '';
$templateFile = __DIR__ . '/../config/map/viavalentia.v1.json';

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $mode = 'apply';
    } elseif ($arg === '--dry-run') {
        $mode = 'dry-run';
    } elseif (preg_match('/^--floors=(.+)$/', $arg, $m)) {
        $floors = array_values(array_filter(array_map('intval', explode(',', $m[1])), static fn(int $n): bool => $n > 0));
    } elseif (preg_match('/^--code-prefix=(.*)$/', $arg, $m)) {
        $codePrefix = $m[1];
    } elseif (preg_match('/^--layout=(.+)$/', $arg, $m)) {
        $layoutCode = $m[1];
    } elseif (preg_match('/^--rollback=(.+)$/', $arg, $m)) {
        $rollbackFile = $m[1];
    } elseif (preg_match('/^--template=(.+)$/', $arg, $m)) {
        $templateFile = $m[1];
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Uso: php bin/viavalentia-seed.php [--apply] [--floors=2,3,4] [--code-prefix=X] [--layout=code] [--rollback=fichero]\n");
        exit(0);
    } else {
        fwrite(STDERR, "[viavalentia-seed] argumento desconocido: {$arg}\n");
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

// ── Rollback ──────────────────────────────────────────────────────────
if ($rollbackFile !== '') {
    if (!is_file($rollbackFile)) {
        $err("[viavalentia-seed] no existe el lote: {$rollbackFile}");
        exit(2);
    }
    $batch = json_decode((string) file_get_contents($rollbackFile), true);
    if (!is_array($batch)) {
        $err('[viavalentia-seed] lote ilegible');
        exit(2);
    }

    // El lote guarda los CÓDIGOS creados: si entre medias se recrearon salas,
    // los ids antiguos no sirven y el rollback debe seguir siendo fiable.
    $roomCodes = $batch['room_codes'] ?? [];
    $links = $batch['links'] ?? [];

    $roomIdByCode = [];
    $fetch = $pdo->prepare('SELECT id FROM rooms WHERE code = :c');
    foreach ($roomCodes as $code) {
        $fetch->execute([':c' => (string) $code]);
        $id = $fetch->fetchColumn();
        if ($id !== false && $id !== null) {
            $roomIdByCode[(string) $code] = (int) $id;
        }
    }

    // Nunca se revierte una sala con actividad real.
    $blocked = [];
    $activity = $pdo->prepare(
        'SELECT (SELECT COUNT(*) FROM stays WHERE room_id = :a)
              + (SELECT COUNT(*) FROM room_occupations WHERE room_id = :b)
              + (SELECT COUNT(*) FROM qr_credentials WHERE room_id = :c)
              + (SELECT COUNT(*) FROM access_events WHERE room_id = :d)'
    );
    foreach ($roomIdByCode as $code => $roomId) {
        $activity->execute([':a' => $roomId, ':b' => $roomId, ':c' => $roomId, ':d' => $roomId]);
        if ((int) $activity->fetchColumn() > 0) {
            $blocked[] = $code;
        }
    }
    if ($blocked !== []) {
        $err('[viavalentia-seed] rollback bloqueado: las salas ' . implode(', ', $blocked) . ' ya tienen actividad.');
        exit(3);
    }

    $pdo->beginTransaction();
    try {
        if (!empty($batch['assignment_ids'])) {
            $pdo->exec('DELETE FROM map_slot_assignments WHERE id IN (' . implode(',', array_map('intval', $batch['assignment_ids'])) . ')');
        }
        // Asignaciones que apunten a las salas del lote (por si cambiaron los ids).
        if ($roomIdByCode !== []) {
            $pdo->exec('DELETE FROM map_slot_assignments WHERE room_id IN (' . implode(',', array_values($roomIdByCode)) . ')');
        }

        // F152: los vínculos del seed son cámara→hueco.
        $delSlotLink = $pdo->prepare(
            'DELETE FROM hotel_camera_slots
              WHERE layout_id = :l AND floor = :f AND slot_key = :s AND camera_id = :c'
        );
        $camId = $pdo->prepare('SELECT id FROM hotel_cameras WHERE code = :c');
        $layoutLookup = null;
        foreach ($links as $pair) {
            $camId->execute([':c' => (string) ($pair['camera_code'] ?? '')]);
            $cameraId = $camId->fetchColumn();
            if ($cameraId === false || $cameraId === null) {
                continue;
            }
            if ($layoutLookup === null) {
                $layoutLookup = $pdo->prepare('SELECT id FROM map_layouts WHERE code = :c');
                $layoutLookup->execute([':c' => (string) $batch['layout_code']]);
            }
            $layoutLookup->execute([':c' => (string) $batch['layout_code']]);
            $layoutIdForLink = $layoutLookup->fetchColumn();
            if ($layoutIdForLink === false) {
                continue;
            }
            $delSlotLink->execute([
                ':l' => (int) $layoutIdForLink,
                ':f' => (int) ($pair['floor'] ?? 0),
                ':s' => (string) ($pair['slot'] ?? ''),
                ':c' => (int) $cameraId,
            ]);
        }

        if ($roomIdByCode !== []) {
            $pdo->exec('DELETE FROM rooms WHERE id IN (' . implode(',', array_values($roomIdByCode)) . ')');
        }
        if (!empty($batch['created_layout'])) {
            $pdo->prepare('DELETE FROM map_layouts WHERE code = :c')->execute([':c' => (string) $batch['layout_code']]);
        }
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        $err('[viavalentia-seed] ERROR en el rollback: ' . $e->getMessage());
        exit(4);
    }

    $left = 0;
    foreach (array_keys($roomIdByCode) as $code) {
        $fetch->execute([':c' => (string) $code]);
        if ($fetch->fetchColumn() !== false) {
            $left++;
        }
    }
    $out(sprintf('[viavalentia-seed] rollback aplicado: %s (%d salas del lote, %d vínculos)', $rollbackFile, count($roomIdByCode), count($links)));
    if ($left > 0) {
        $err('[viavalentia-seed] aviso: quedan ' . $left . ' salas del lote sin borrar');
        exit(5);
    }
    exit(0);
}

// ── Plantilla ─────────────────────────────────────────────────────────
try {
    $template = MapTemplate::fromFile($templateFile);
} catch (\Throwable $e) {
    $err('[viavalentia-seed] plantilla ilegible: ' . $e->getMessage());
    exit(2);
}
$templateErrors = $template->validate();
if ($templateErrors !== []) {
    $err('[viavalentia-seed] plantilla inválida:');
    foreach ($templateErrors as $e) {
        $err(' - ' . $e['code'] . ' @ ' . $e['path'] . ': ' . $e['message']);
    }
    exit(2);
}

$layoutCode = $layoutCode !== '' ? $layoutCode : $template->code();
$plan = MapSeedPlanner::plan($template, $floors, $codePrefix);
$plan['layout']['code'] = $layoutCode;
$summary = MapSeedPlanner::summary($plan);

$out('[viavalentia-seed] modo: ' . $mode . ' · layout: ' . $layoutCode . ' · prefijo: ' . ($codePrefix === '' ? '(ninguno)' : $codePrefix));
foreach ($summary as $k => $v) {
    $out(sprintf('  %-18s %s', $k . ':', $v));
}

// ── Preflight ─────────────────────────────────────────────────────────
$typeStmt = $pdo->query("SELECT id FROM room_types WHERE code = 'STANDARD' LIMIT 1");
$standardTypeId = $typeStmt ? (int) ($typeStmt->fetchColumn() ?: 0) : 0;
if ($standardTypeId === 0) {
    $err('[viavalentia-seed] no existe el tipo de sala STANDARD');
    exit(2);
}

$findRoom = $pdo->prepare('SELECT id, floor, pack_id FROM rooms WHERE code = :c');
$conflicts = [];
$existingRooms = [];
$toCreate = [];
foreach ($plan['rooms'] as $room) {
    $findRoom->execute([':c' => $room['code']]);
    $row = $findRoom->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        $toCreate[] = $room;
        continue;
    }
    $existingRooms[$room['code']] = (int) $row['id'];
    if ((int) $row['floor'] !== (int) $room['floor']) {
        $conflicts[] = sprintf('%s existe con planta %d (se esperaba %d)', $room['code'], (int) $row['floor'], (int) $room['floor']);
    }
}

$findCam = $pdo->prepare('SELECT id, archived_at FROM hotel_cameras WHERE code = :c');
$cameraIds = [];
foreach ($plan['camera_assignments'] as $cam) {
    $findCam->execute([':c' => $cam['camera_code']]);
    $row = $findCam->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        $conflicts[] = 'la cámara ' . $cam['camera_code'] . ' no existe';
        continue;
    }
    if ($row['archived_at'] !== null) {
        $conflicts[] = 'la cámara ' . $cam['camera_code'] . ' está archivada';
    }
    $cameraIds[$cam['camera_code']] = (int) $row['id'];
}

// Aviso explícito del id interno 201 (DEVELOPMENTROOM) frente al código 201.
$note = $pdo->query("SELECT id, code FROM rooms WHERE id = 201 LIMIT 1");
if ($note instanceof PDOStatement) {
    $row = $note->fetch(PDO::FETCH_ASSOC);
    if ($row !== false && (string) $row['code'] !== $codePrefix . '201') {
        $out(sprintf(
            '  AVISO: el id interno 201 pertenece a «%s». El código de habitación %s201 es distinto; la API del plano resuelve por id asignado y el TPV por código.',
            (string) $row['code'],
            $codePrefix
        ));
    }
}

if ($conflicts !== []) {
    $err('[viavalentia-seed] conflictos que impiden continuar:');
    foreach ($conflicts as $c) {
        $err(' - ' . $c);
    }
    exit(3);
}

$out(sprintf('  habitaciones ya existentes: %d · a crear: %d', count($existingRooms), count($toCreate)));

if ($mode === 'dry-run') {
    $out('[viavalentia-seed] dry-run: no se ha escrito nada. Usa --apply para aplicar.');
    exit(0);
}

// ── Aplicación ────────────────────────────────────────────────────────
$batch = [
    'ts' => gmdate('c'),
    'layout_code' => $layoutCode,
    'code_prefix' => $codePrefix,
    'template_version' => $template->version(),
    'template_sha256' => $template->sha256(),
    'created_layout' => false,
    'room_ids' => [],
    'room_codes' => [],
    'assignment_ids' => [],
    'links' => [],
];

$pdo->beginTransaction();
try {
    // Layout.
    $stmt = $pdo->prepare('SELECT id, template_version, template_sha256, revision FROM map_layouts WHERE code = :c');
    $stmt->execute([':c' => $layoutCode]);
    $layout = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($layout === false) {
        $pdo->prepare(
            'INSERT INTO map_layouts (code, name, template_file, template_version, template_sha256, revision)
             VALUES (:c, :n, :f, :v, :s, 0)'
        )->execute([
            ':c' => $layoutCode,
            ':n' => $plan['layout']['name'],
            ':f' => basename($templateFile),
            ':v' => $template->version(),
            ':s' => $template->sha256(),
        ]);
        $layoutId = (int) $pdo->lastInsertId();
        $batch['created_layout'] = true;
    } else {
        $layoutId = (int) $layout['id'];
        if ((string) $layout['template_sha256'] !== $template->sha256()) {
            $pdo->prepare('UPDATE map_layouts SET template_version = :v, template_sha256 = :s WHERE id = :id')
                ->execute([':v' => $template->version(), ':s' => $template->sha256(), ':id' => $layoutId]);
            $out('  plantilla actualizada (hash nuevo); las asignaciones se conservan');
        }
    }

    // Salas.
    $insertRoom = $pdo->prepare(
        "INSERT INTO rooms (code, room_type_id, simulated_override, status, notes, floor)
         VALUES (:c, :rt, NULL, 'FREE', :notes, :floor)"
    );
    foreach ($toCreate as $room) {
        $insertRoom->execute([
            ':c' => $room['code'],
            ':rt' => $standardTypeId,
            ':notes' => 'F149 Vía Valentia · ' . $room['slot'],
            ':floor' => $room['floor'],
        ]);
        $id = (int) $pdo->lastInsertId();
        $existingRooms[$room['code']] = $id;
        $batch['room_ids'][] = $id;
        $batch['room_codes'][] = $room['code'];
    }

    // Asignaciones de sala.
    $insertAssignment = $pdo->prepare(
        'INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
         VALUES (:l, :f, :s, :k, :r, :c, :v)'
    );
    $findAssignment = $pdo->prepare('SELECT id, kind, room_id, hotel_camera_id FROM map_slot_assignments WHERE layout_id = :l AND floor = :f AND slot_key = :s');
    $noop = 0;
    foreach ($plan['room_assignments'] as $a) {
        $roomId = $existingRooms[$a['room_code']] ?? 0;
        if ($roomId === 0) {
            continue;
        }
        $findAssignment->execute([':l' => $layoutId, ':f' => $a['floor'], ':s' => $a['slot']]);
        $current = $findAssignment->fetch(PDO::FETCH_ASSOC);
        if ($current !== false) {
            if ((string) $current['kind'] === 'ROOM' && (int) $current['room_id'] === $roomId) {
                $noop++;
            } else {
                $err(sprintf('  AVISO: la posición %d/%s ya está ocupada por otro elemento; se conserva', $a['floor'], $a['slot']));
            }
            continue;
        }
        $insertAssignment->execute([
            ':l' => $layoutId, ':f' => $a['floor'], ':s' => $a['slot'], ':k' => 'ROOM',
            ':r' => $roomId, ':c' => null, ':v' => $template->version(),
        ]);
        $batch['assignment_ids'][] = (int) $pdo->lastInsertId();
    }
    foreach ($plan['camera_assignments'] as $a) {
        $cameraId = $cameraIds[$a['camera_code']] ?? 0;
        if ($cameraId === 0) {
            continue;
        }
        $findAssignment->execute([':l' => $layoutId, ':f' => $a['floor'], ':s' => $a['slot']]);
        $current = $findAssignment->fetch(PDO::FETCH_ASSOC);
        if ($current !== false) {
            if ((string) $current['kind'] === 'CAMERA' && (int) $current['hotel_camera_id'] === $cameraId) {
                $noop++;
            } else {
                $err(sprintf('  AVISO: la posición %d/%s ya está ocupada por otro elemento; se conserva', $a['floor'], $a['slot']));
            }
            continue;
        }
        $insertAssignment->execute([
            ':l' => $layoutId, ':f' => $a['floor'], ':s' => $a['slot'], ':k' => 'CAMERA',
            ':r' => null, ':c' => $cameraId, ':v' => $template->version(),
        ]);
        $batch['assignment_ids'][] = (int) $pdo->lastInsertId();
    }

    // Vínculos cámara → hueco (F152): solo crea los que faltan y respeta los manuales.
    $findLink = $pdo->prepare(
        'SELECT coverage FROM hotel_camera_slots
          WHERE layout_id = :l AND floor = :f AND slot_key = :s AND camera_id = :c'
    );
    $insertLink = $pdo->prepare(
        'INSERT INTO hotel_camera_slots (layout_id, floor, slot_key, camera_id, coverage)
         VALUES (:l, :f, :s, :c, :v)'
    );
    $updateLink = $pdo->prepare(
        'UPDATE hotel_camera_slots SET coverage = :v
          WHERE layout_id = :l AND floor = :f AND slot_key = :s AND camera_id = :c'
    );
    $linksCreated = 0;
    foreach ($plan['camera_links'] as $link) {
        $cameraId = $cameraIds[$link['camera_code']] ?? 0;
        if ($cameraId === 0) {
            continue;
        }
        $slotKey = (string) ($link['slot'] ?? '');
        if ($slotKey === '') {
            continue;
        }
        $findLink->execute([':l' => $layoutId, ':f' => $link['floor'], ':s' => $slotKey, ':c' => $cameraId]);
        $current = $findLink->fetch(PDO::FETCH_ASSOC);
        if ($current !== false) {
            if ((string) $current['coverage'] === 'manual') {
                // Un vínculo manual previo se respeta y no se reinterpreta.
                continue;
            }
            if ((string) $current['coverage'] !== $link['coverage']) {
                $updateLink->execute([
                    ':v' => $link['coverage'],
                    ':l' => $layoutId,
                    ':f' => $link['floor'],
                    ':s' => $slotKey,
                    ':c' => $cameraId,
                ]);
            }
            continue;
        }
        $insertLink->execute([
            ':l' => $layoutId,
            ':f' => $link['floor'],
            ':s' => $slotKey,
            ':c' => $cameraId,
            ':v' => $link['coverage'],
        ]);
        $batch['links'][] = [
            'camera_id' => $cameraId,
            'floor' => (int) $link['floor'],
            'slot' => $slotKey,
            'camera_code' => $link['camera_code'],
            'coverage' => $link['coverage'],
        ];
        $linksCreated++;
    }

    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    $err('[viavalentia-seed] ERROR: ' . $e->getMessage() . ' — no se aplicó nada');
    exit(4);
}

$out(sprintf(
    '  creado: %d salas, %d asignaciones, %d vínculos · sin cambios: %d',
    count($batch['room_ids']),
    count($batch['assignment_ids']),
    $linksCreated,
    $noop
));

$batch['counts'] = [
    'rooms_created' => count($batch['room_ids']),
    'assignments_created' => count($batch['assignment_ids']),
    'links_created' => $linksCreated,
    'noop' => $noop,
];
$runDir = __DIR__ . '/../run';
if (!is_dir($runDir)) {
    @mkdir($runDir, 0775, true);
}
// Nombre único por ejecución: dos apply en el mismo segundo no deben pisarse.
$batchFile = $runDir . '/viavalentia-seed-' . gmdate('Ymd\THis\Z') . '-' . bin2hex(random_bytes(3)) . '.json';
file_put_contents($batchFile, json_encode($batch, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
$out('[viavalentia-seed] lote guardado en ' . $batchFile);
$out('[viavalentia-seed] hecho. Nada borrado, nada renombrado.');
exit(0);
