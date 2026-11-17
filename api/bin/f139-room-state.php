<?php
declare(strict_types=1);

/**
 * bin/f139-room-state.php — F139.1/TSK-31
 *
 * Inspecciona o repara SOLO el estado transitorio de ocupación de una sala
 * F139.1. No toca estancias, accesos, dispositivos, calibración ni packs.
 *
 * Uso:
 *   php bin/f139-room-state.php --room=201 --report
 *   php bin/f139-room-state.php --room=201 --reset-transient --confirm
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Infrastructure\Db\PdoFactory;

$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--')) {
        [$k, $v] = array_pad(explode('=', substr($arg, 2), 2), 2, '1');
        $opts[$k] = $v;
    }
}
$room = isset($opts['room']) ? (int) $opts['room'] : 0;
if ($room <= 0) {
    fwrite(STDERR, "Uso: php bin/f139-room-state.php --room=ID [--report|--reset-transient --confirm]\n");
    exit(2);
}

$pdo = PdoFactory::make();

$load = static function (PDO $pdo, int $room): ?array {
    $stmt = $pdo->prepare('SELECT * FROM iot_sessions WHERE room_id = :rid LIMIT 1');
    $stmt->execute([':rid' => $room]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
};

$summary = static function (array $row): array {
    $occ = is_string($row['occupancy_json'] ?? null)
        ? (json_decode((string) $row['occupancy_json'], true) ?: []) : [];
    return [
        'room_id' => (int) $row['room_id'],
        'occupancy_state' => $row['occupancy_state'],
        'presence_state' => $row['presence_state'],
        'door_state' => $row['door_state'],
        'radar_health' => $row['radar_health'],
        'entry_deadline_at' => $row['entry_deadline_at'],
        'vacancy_deadline_at' => $row['vacancy_deadline_at'],
        'access_pending_until' => $row['access_pending_until'],
        'light_off_at' => $row['light_off_at'],
        'light_desired' => $row['light_desired'],
        'exit_phase' => $occ['exit_phase'] ?? null,
        'exit_close_ms' => $occ['exit_close_ms'] ?? null,
        'ghost_since_ms' => $occ['ghost_since_ms'] ?? null,
        'vacated_ms' => $occ['vacated_ms'] ?? null,
    ];
};

$row = $load($pdo, $room);
if ($row === null) {
    fwrite(STDERR, "[f139] la sala {$room} no tiene sesión IoT\n");
    exit(1);
}

if (isset($opts['report']) || !isset($opts['reset-transient'])) {
    echo json_encode($summary($row), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

if (!isset($opts['confirm'])) {
    echo "[f139] dry-run (añade --confirm para aplicar):\n";
    echo json_encode([
        'limpiaria' => [
            'entry_deadline_at',
            'vacancy_deadline_at',
            'access_pending_until',
            'light_off_at',
            'occupancy_json.exit_phase',
            'occupancy_json.exit_close_ms',
            'occupancy_json.ghost_since_ms',
            'occupancy_json.vacated_ms',
        ],
        'estado_actual' => $summary($row),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

$occ = is_string($row['occupancy_json'] ?? null)
    ? (json_decode((string) $row['occupancy_json'], true) ?: []) : [];
unset($occ['exit_phase'], $occ['exit_close_ms'], $occ['ghost_since_ms'], $occ['vacated_ms']);
$occ['reason'] = 'manual_transient_reset';
$occ['reset_at'] = gmdate('Y-m-d\TH:i:s.v\Z');

$pdo->prepare(
    'UPDATE iot_sessions
        SET entry_deadline_at = NULL,
            vacancy_deadline_at = NULL,
            access_pending_until = NULL,
            light_off_at = NULL,
            occupancy_json = :json,
            updated_at = UTC_TIMESTAMP(3)
      WHERE room_id = :rid'
)->execute([
    ':json' => json_encode($occ, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ':rid' => $room,
]);

echo "[f139] estado transitorio limpiado en la sala {$room}\n";
echo json_encode($summary($load($pdo, $room) ?? []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
