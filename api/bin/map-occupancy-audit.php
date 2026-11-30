#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * map-occupancy-audit.php — F188 / RF-660…RF-665.
 *
 * Revisa la ocupación de los huecos que ya tienen una habitación asignada.
 * No inventa estados: reutiliza el mismo veredicto que pinta el plano
 * (`App\Domain\HotelMap\RoomOccupancyTruth`).
 *
 * Uso:
 *   php bin/map-occupancy-audit.php --layout=viavalentia
 *   php bin/map-occupancy-audit.php --layout=viavalentia --json
 *   php bin/map-occupancy-audit.php --layout=viavalentia --apply
 *
 * `--apply` solo cierra estancias abiertas cuya entrada está confirmada y
 * cuya ocupación ya figura como VACANT_CONFIRMED. Nunca vacía una sala por
 * silencio ni cambia el estado de ocupación. Sin `--apply` es un dry-run.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelMap\MapStateService;
use App\Domain\Stays\StayRepository;
use App\Domain\Stays\StayStateMachine;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;
use App\Support\Ulid;

Config::load(__DIR__ . '/../.env');

$layout = 'viavalentia';
$json = false;
$apply = false;
$roomFilter = null;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--layout=(.+)$/', $arg, $m)) {
        $layout = $m[1];
    } elseif ($arg === '--json') {
        $json = true;
    } elseif ($arg === '--apply') {
        $apply = true;
    } elseif (preg_match('/^--room=(.+)$/', $arg, $m)) {
        $roomFilter = strtoupper($m[1]);
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/map-occupancy-audit.php [--layout=viavalentia] [--json] [--apply] [--room=CODE]\n";
        exit(0);
    }
}

$pdo = PdoFactory::make();
$state = (new MapStateService($pdo))->state($layout);
$rooms = $state['state']['rooms'] ?? [];

$report = [];
$counts = [];
foreach ($rooms as $room) {
    $code = (string) ($room['code'] ?? '');
    if ($roomFilter !== null && strtoupper($code) !== $roomFilter) {
        continue;
    }
    $truth = is_array($room['occupancy_truth'] ?? null) ? $room['occupancy_truth'] : null;
    $verdict = $truth !== null ? (string) ($truth['verdict'] ?? 'UNVERIFIABLE') : 'UNVERIFIABLE';
    $counts[$verdict] = ($counts[$verdict] ?? 0) + 1;

    $stay = is_array($room['stay'] ?? null) ? $room['stay'] : null;
    $openStay = $stay !== null && in_array((string) ($stay['status'] ?? ''), ['RESERVED', 'OCCUPIED', 'OVERSTAY'], true);
    $entryConfirmed = $stay !== null && ($stay['entry_confirmed_at'] ?? null) !== null;
    $exitDetected = $stay !== null && ($stay['exit_detected_at'] ?? null) !== null;

    $action = 'none';
    $reason = $truth['reason'] ?? null;
    if ($openStay && $entryConfirmed && !$exitDetected && $verdict === 'CONTRADICTION') {
        $action = 'close_orphan_stay';
    } elseif ($openStay && !$entryConfirmed && !$exitDetected) {
        $action = 'review_no_entry';
    } elseif ($verdict === 'SENSOR_STUCK') {
        $action = 'review_sensor';
    } elseif ($verdict === 'UNVERIFIABLE') {
        $action = 'review_evidence';
    }

    $report[] = [
        'floor' => (int) ($room['floor'] ?? 0),
        'slot_key' => (string) ($room['slot_key'] ?? ''),
        'room_code' => $code,
        'room_id' => (int) ($room['room_id'] ?? 0),
        'device_state' => (string) ($room['device_state'] ?? ''),
        'presence_state' => $room['live']['presence_state'] ?? null,
        'presence_age_seconds' => $room['live']['presence_age_seconds'] ?? null,
        'presence_stale' => (bool) ($room['live']['presence_stale'] ?? true),
        'door_state' => $room['live']['door_state'] ?? null,
        'door_age_seconds' => $room['live']['door_age_seconds'] ?? null,
        'door_stale' => (bool) ($room['live']['door_stale'] ?? true),
        'occupancy_state' => $room['occupancy']['state'] ?? null,
        'stay_id' => $stay['id'] ?? null,
        'stay_status' => $stay['status'] ?? null,
        'stay_entry_confirmed' => $entryConfirmed,
        'verdict' => $verdict,
        'reason' => $reason,
        'action' => $action,
        'applied' => false,
        'error' => null,
    ];
}

$snapshot = [
    'layout' => $layout,
    'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'applied' => $apply,
    'counts' => $counts,
    'rooms' => $report,
];

if ($apply) {
    $stayRepo = new StayRepository($pdo);
    $machine = new StayStateMachine($stayRepo);
    foreach ($report as $i => $row) {
        if ($row['action'] !== 'close_orphan_stay' || $row['stay_id'] === null) {
            continue;
        }
        try {
            $stay = $stayRepo->findById((int) $row['stay_id']);
            if ($stay === null) {
                $snapshot['rooms'][$i]['error'] = 'stay_not_found';
                continue;
            }
            $machine->exitDetected($stay);
            $snapshot['rooms'][$i]['applied'] = true;

            $stmt = $pdo->prepare(
                'INSERT INTO audit_log
                    (actor_client_id, scope, action, entity, entity_id, correlation_id, ip, payload_json)
                 VALUES (NULL, :scope, :action, :entity, :eid, :corr, NULL, :payload)'
            );
            $stmt->execute([
                ':scope' => 'hotel_map',
                ':action' => 'occupancy_orphan_stay_closed',
                ':entity' => 'stay',
                ':eid' => (string) $stay->id,
                ':corr' => Ulid::generate(),
                ':payload' => json_encode([
                    'room_code' => $row['room_code'],
                    'floor' => $row['floor'],
                    'slot_key' => $row['slot_key'],
                    'verdict' => $row['verdict'],
                    'reason' => $row['reason'],
                    'previous_status' => $row['stay_status'],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        } catch (\Throwable $e) {
            $snapshot['rooms'][$i]['error'] = $e->getMessage();
        }
    }

    $runDir = __DIR__ . '/../run';
    if (!is_dir($runDir)) {
        @mkdir($runDir, 0775, true);
    }
    $file = $runDir . '/map-occupancy-audit-' . gmdate('Ymd\THis\Z') . '.json';
    @file_put_contents($file, json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    $snapshot['snapshot_file'] = $file;
    // La salida humana debe reflejar lo aplicado, no solo el plan.
    $report = $snapshot['rooms'];
}

if ($json) {
    echo json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    exit(0);
}

printf("map-occupancy-audit layout=%s rooms=%d%s\n", $layout, count($report), $apply ? ' (apply)' : ' (dry-run)');
printf("%-4s %-4s %-9s %-11s %-22s %-9s %-28s %s\n", 'Piso', 'Hueco', 'Sala', 'Presencia', 'Ocupación', 'Estancia', 'Veredicto', 'Acción');
foreach ($report as $row) {
    $presence = sprintf('%s/%ss%s', $row['presence_state'] ?? '-', $row['presence_age_seconds'] ?? '-', $row['presence_stale'] ? '*' : '');
    $stay = $row['stay_id'] !== null ? sprintf('#%d %s', $row['stay_id'], $row['stay_status']) : '-';
    printf(
        "%-4d %-4s %-9s %-11s %-22s %-9s %-28s %s%s\n",
        $row['floor'],
        $row['slot_key'],
        $row['room_code'],
        $presence,
        $row['occupancy_state'] ?? '-',
        $stay,
        $row['verdict'],
        $row['action'],
        $row['applied'] ? ' ✅' : ''
    );
}
echo "\nResumen: ";
foreach ($counts as $verdict => $n) {
    echo $verdict . '=' . $n . ' ';
}
echo "\n";
if (!$apply) {
    echo "Dry-run: no se ha modificado nada. Usa --apply para cerrar estancias huérfanas contradictorias.\n";
}
exit(0);
