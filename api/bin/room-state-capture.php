<?php
declare(strict_types=1);

/**
 * bin/room-state-capture.php — F178: historial de luz / ocupación / estado.
 *
 * El modo «Reproducir» del plano necesita saber en qué instante se encendió una
 * luz, cambió la ocupación o cambió el estado administrativo de la sala. Esas
 * transiciones no se guardaban en ninguna tabla.
 *
 * Este proceso (timer cada 30 s) compara el estado **vigente** con el último
 * registrado en `room_state_transitions` y añade solo los cambios. No toca las
 * rutas calientes del motor de presencia: es una foto periódica.
 *
 * Uso:
 *   php bin/room-state-capture.php            # aplica
 *   php bin/room-state-capture.php --dry-run  # muestra sin escribir
 *   php bin/room-state-capture.php --purge --days=90
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Support\Config;
use App\Infrastructure\Db\PdoFactory;

Config::load(__DIR__ . '/../.env');

$args = array_slice($argv, 1);
$dryRun = in_array('--dry-run', $args, true);
$purge = in_array('--purge', $args, true);
$days = 90;
foreach ($args as $arg) {
    if (str_starts_with($arg, '--days=')) {
        $days = max(1, (int) substr($arg, 7));
    }
}

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    fwrite(STDERR, "[room-state-capture] ERROR: " . $e->getMessage() . "\n");
    exit(1);
}

if ($purge) {
    $sql = 'DELETE FROM room_state_transitions WHERE occurred_at < (UTC_TIMESTAMP(3) - INTERVAL :d DAY)';
    if ($dryRun) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM room_state_transitions WHERE occurred_at < (UTC_TIMESTAMP(3) - INTERVAL :d DAY)');
        $stmt->execute([':d' => $days]);
        echo "[room-state-capture] dry-run: " . (int) $stmt->fetchColumn() . " filas a purgar\n";
        exit(0);
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':d' => $days]);
    echo "[room-state-capture] purgadas " . $stmt->rowCount() . " filas (> {$days} días)\n";
    exit(0);
}

/** Último valor registrado por sala y campo. */
$last = [];
$rows = $pdo->query(
    "SELECT t.room_id, t.field, t.value
       FROM room_state_transitions t
       JOIN (SELECT room_id, field, MAX(id) AS mid
               FROM room_state_transitions GROUP BY room_id, field) x
         ON x.mid = t.id"
)->fetchAll(PDO::FETCH_ASSOC) ?: [];
foreach ($rows as $row) {
    $last[(int) $row['room_id']][(string) $row['field']] = (string) $row['value'];
}

$changes = [];

/** @return void */
function note(array &$changes, int $roomId, string $field, ?string $value): void
{
    if ($roomId <= 0 || $value === null || $value === '') {
        return;
    }
    $changes[] = ['room_id' => $roomId, 'field' => $field, 'value' => strtoupper($value)];
}

// Ocupación (la decide el motor de presencia; aquí solo se registra).
foreach ($pdo->query('SELECT room_id, occupancy_state FROM iot_sessions WHERE occupancy_state IS NOT NULL') as $r) {
    note($changes, (int) $r['room_id'], 'OCCUPANCY', (string) $r['occupancy_state']);
}

// Luz confirmada (meta del dispositivo SWITCH del pack de la sala).
$lightSql = "SELECT r.id AS room_id, d.meta_json
               FROM rooms r
               JOIN devices d ON d.pack_id = r.pack_id
              WHERE d.kind = 'SWITCH' AND r.pack_id IS NOT NULL";
foreach ($pdo->query($lightSql) as $r) {
    $meta = json_decode((string) ($r['meta_json'] ?? ''), true);
    if (!is_array($meta)) {
        continue;
    }
    $state = strtoupper((string) ($meta['switch_state'] ?? ''));
    if (in_array($state, ['ON', 'OFF'], true)) {
        note($changes, (int) $r['room_id'], 'LIGHT', $state);
    }
}

// Estado administrativo de la sala.
foreach ($pdo->query('SELECT id, status FROM rooms') as $r) {
    note($changes, (int) $r['id'], 'ROOM_STATUS', (string) $r['status']);
}

$insert = $pdo->prepare(
    'INSERT INTO room_state_transitions (room_id, field, value, occurred_at)
     VALUES (:rid, :field, :value, UTC_TIMESTAMP(3))'
);

$written = 0;
foreach ($changes as $change) {
    $current = $last[$change['room_id']][$change['field']] ?? null;
    if ($current === $change['value']) {
        continue;
    }
    if ($dryRun) {
        echo "[room-state-capture] {$change['room_id']} {$change['field']} {$current} → {$change['value']}\n";
        $written++;
        continue;
    }
    $insert->execute([
        ':rid' => $change['room_id'],
        ':field' => $change['field'],
        ':value' => $change['value'],
    ]);
    $written++;
}

// Retención: la propia captura purga lo viejo (además del timer de purga).
if (!$dryRun && $written > 0) {
    echo "[room-state-capture] {$written} transición(es) registradas\n";
} elseif ($dryRun) {
    echo "[room-state-capture] dry-run: {$written} cambio(s)\n";
} else {
    echo "[room-state-capture] sin cambios\n";
}
