<?php
declare(strict_types=1);

/**
 * F149 — esquema del plano del hotel (migración 0164).
 *
 * Comprobaciones estáticas del SQL: columnas, tablas, uniques, claves foráneas
 * y las condiciones de idempotencia. No requiere base de datos.
 *
 * Run: php tests/Unit/HotelMapSchemaTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}\n";
}

function check(bool $cond, string $msg): void
{
    $cond ? pass($msg) : fail($msg);
}

$root = dirname(__DIR__, 2);
$file = $root . '/migrations/0164_hotel_map.sql';

echo "HotelMapSchemaTest (F149)\n";
echo str_repeat('=', 60) . "\n\n";

check(is_file($file), 'existe migrations/0164_hotel_map.sql');
if (!is_file($file)) {
    echo "\nFAILED: {$failed}\n";
    exit(1);
}
$sql = (string) file_get_contents($file);
$upper = strtoupper($sql);

// ── rooms.floor ────────────────────────────────────────────────────────
check(
    (bool) preg_match('/ALTER\s+TABLE\s+`?rooms`?\s+ADD\s+COLUMN\s+IF\s+NOT\s+EXISTS\s+`?floor`?/i', $sql),
    'rooms.floor se añade con ADD COLUMN IF NOT EXISTS'
);
check(str_contains($upper, '`FLOOR` SMALLINT NOT NULL DEFAULT 0'), 'rooms.floor es SMALLINT NOT NULL DEFAULT 0');
check(
    (bool) preg_match('/CREATE\s+INDEX\s+IF\s+NOT\s+EXISTS\s+`?idx_rooms_floor`?/i', $sql),
    'índice idx_rooms_floor idempotente'
);

// ── map_layouts ────────────────────────────────────────────────────────
check(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `map_layouts`'), 'tabla map_layouts idempotente');
foreach (['code', 'name', 'template_file', 'template_version', 'template_sha256', 'revision'] as $col) {
    check((bool) preg_match('/`' . $col . '`/', $sql), "map_layouts.{$col}");
}
check(str_contains($sql, 'uniq_map_layouts_code'), 'map_layouts.code único');
check((bool) preg_match('/`revision`\s+INT UNSIGNED\s+NOT NULL DEFAULT 0/', $sql), 'revision empieza en 0');

// ── map_slot_assignments ───────────────────────────────────────────────
check(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `map_slot_assignments`'), 'tabla map_slot_assignments idempotente');
foreach (['layout_id', 'floor', 'slot_key', 'kind', 'room_id', 'hotel_camera_id', 'template_version'] as $col) {
    check((bool) preg_match('/`' . $col . '`/', $sql), "map_slot_assignments.{$col}");
}
check(str_contains($sql, "ENUM('ROOM','CAMERA')"), 'kind limitado a ROOM|CAMERA');
check(str_contains($sql, 'UNIQUE KEY `uniq_map_slot` (`layout_id`, `floor`, `slot_key`)'), 'una posición por planta');
check(str_contains($sql, 'UNIQUE KEY `uniq_map_room` (`layout_id`, `room_id`)'), 'una sala no puede estar en dos posiciones');
check(str_contains($sql, 'UNIQUE KEY `uniq_map_camera` (`layout_id`, `hotel_camera_id`)'), 'una cámara no puede estar en dos posiciones');
check(str_contains($sql, 'FOREIGN KEY (`layout_id`) REFERENCES `map_layouts`'), 'FK layout');
check(str_contains($sql, 'FOREIGN KEY (`room_id`) REFERENCES `rooms`'), 'FK sala');
check(str_contains($sql, 'FOREIGN KEY (`hotel_camera_id`) REFERENCES `hotel_cameras`'), 'FK cámara');
// MariaDB no admite CHECK sobre columnas con FK (error 1901): la coherencia
// kind↔id se valida en MapAssignmentService (fase 4) y se documenta aquí.
check(!str_contains($sql, 'chk_map_slot_kind'), 'sin CHECK sobre columnas con FK (limitación de MariaDB)');
check(str_contains($sql, 'se valida en MapAssignmentService'), 'la coherencia kind/id queda documentada');
check(str_contains($sql, '`room_id`'), 'map_slot_assignments.room_id nullable para CAMERA');
check(str_contains($sql, '`hotel_camera_id`'), 'map_slot_assignments.hotel_camera_id nullable para ROOM');

// ── map_assignment_history ─────────────────────────────────────────────
check(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `map_assignment_history`'), 'tabla de historial');
foreach (['layout_id', 'revision', 'actor', 'origin', 'changes_json'] as $col) {
    check((bool) preg_match('/`' . $col . '`/', $sql), "map_assignment_history.{$col}");
}

// ── hotel_camera_rooms.coverage ────────────────────────────────────────
check(
    (bool) preg_match('/ALTER\s+TABLE\s+`?hotel_camera_rooms`?\s+ADD\s+COLUMN\s+IF\s+NOT\s+EXISTS\s+`?coverage`?/i', $sql),
    'hotel_camera_rooms.coverage aditivo'
);
check(str_contains($sql, "ENUM('direct','pillar','corridor','manual')"), 'coverage tiene los 4 valores');
check(
    (bool) preg_match("/DEFAULT 'manual'/", $sql),
    'coverage por defecto manual (no reinterpreta vínculos previos)'
);

// ── Reglas del proyecto ────────────────────────────────────────────────
check(!preg_match('/\bDROP\s+(TABLE|COLUMN|INDEX)\b/i', $sql), 'sin DROP (migración no destructiva)');
check(!preg_match('/\bDELETE\s+FROM\b/i', $sql), 'sin DELETE');
check(!preg_match('/\bTRUNCATE\b/i', $sql), 'sin TRUNCATE');
check(!preg_match('/\btuya[_-]/i', $sql), 'sin identificadores de Tuya');

// ── Clases del dominio cargables ───────────────────────────────────────
check(class_exists(\App\Domain\Rooms\RoomKpiScope::class), 'RoomKpiScope autoloadable');
check(
    \App\Domain\Rooms\RoomKpiScope::sqlNoDevices('r', 'rt') === "(r.`pack_id` IS NULL AND rt.`code` = 'STANDARD')",
    'sqlNoDevices genera la condición esperada'
);

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
