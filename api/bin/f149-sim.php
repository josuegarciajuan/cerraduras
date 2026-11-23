#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * f149-sim.php — sala sintética con pack para las pruebas E2E del plano (F149).
 *
 * Crea (o destruye) un layout temporal `t149sim` con una sala `T149-SIM` que
 * tiene pack y los cuatro dispositivos que el plano necesita para dibujar
 * estado real (puerta, presencia, luz y cerradura). Permite avanzar el estado
 * paso a paso sin tocar ninguna habitación real.
 *
 * Uso:
 *   php bin/f149-sim.php setup            → crea y devuelve JSON {room_id, code, layout}
 *   php bin/f149-sim.php step door_open
 *   php bin/f149-sim.php step door_close
 *   php bin/f149-sim.php step presence
 *   php bin/f149-sim.php step absent
 *   php bin/f149-sim.php step light_on|light_off
 *   php bin/f149-sim.php teardown
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$cmd = $argv[1] ?? '';
$arg = $argv[2] ?? '';
$pdo = PdoFactory::make();
$layout = 't149sim';
$code = 'T149-SIM';

function out(array $data): void
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}

switch ($cmd) {
    case 'setup':
        // Limpieza previa (idempotente).
        $pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$layout}')");
        $pdo->exec("DELETE FROM map_layouts WHERE code='{$layout}'");
        $old = (int) $pdo->query("SELECT id FROM rooms WHERE code='{$code}' LIMIT 1")->fetchColumn();
        $oldPack = $old > 0 ? (int) $pdo->query("SELECT COALESCE(pack_id,0) FROM rooms WHERE id={$old}")->fetchColumn() : 0;
        if ($old > 0) {
            $pdo->exec("DELETE FROM iot_sessions WHERE room_id={$old}");
            $pdo->exec("DELETE FROM hotel_camera_rooms WHERE room_id={$old}");
            $pdo->exec("DELETE FROM rooms WHERE id={$old}");
            if ($oldPack > 0) {
                $pdo->exec("DELETE FROM devices WHERE pack_id={$oldPack}");
                $pdo->exec("DELETE FROM device_packs WHERE id={$oldPack}");
            }
        }

        $pdo->exec("INSERT INTO device_packs (code, name) VALUES ('T149-SIM-PACK', 'Pack simulado F149')");
        $packId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO devices (pack_id, kind, transport, external_id, label) VALUES (:p,'PROXIMITY','SIMULATED','t149-sim-door','Puerta sim')")->execute([':p' => $packId]);
        $pdo->prepare("INSERT INTO devices (pack_id, kind, transport, external_id, label) VALUES (:p,'PRESENCE','SIMULATED','t149-sim-radar','Radar sim')")->execute([':p' => $packId]);
        $pdo->prepare("INSERT INTO devices (pack_id, kind, transport, external_id, label, meta_json) VALUES (:p,'SWITCH','SIMULATED','t149-sim-light','Luz sim','{\"switch_state\":\"OFF\",\"last_command\":\"OFF\"}')")->execute([':p' => $packId]);
        $pdo->prepare("INSERT INTO devices (pack_id, kind, transport, external_id, label) VALUES (:p,'LOCK','SIMULATED','t149-sim-lock','Cerradura sim')")->execute([':p' => $packId]);

        $type = (int) $pdo->query("SELECT id FROM room_types WHERE code='STANDARD' LIMIT 1")->fetchColumn();
        $pdo->prepare("INSERT INTO rooms (code, room_type_id, simulated_override, status, notes, floor, pack_id)
                       VALUES (:c, :t, 1, 'FREE', 'F149 sim', 2, :p)")
            ->execute([':c' => $code, ':t' => $type, ':p' => $packId]);
        $roomId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO iot_sessions (room_id, door_state, presence_state) VALUES (:r, 'CLOSED', 'ABSENT')")
            ->execute([':r' => $roomId]);

        $pdo->prepare("INSERT INTO map_layouts (code, name, template_file, template_version, template_sha256, revision)
                       VALUES (:c, 'Simulación F149', 'viavalentia.v1.json', 1, REPEAT('f', 64), 0)")
            ->execute([':c' => $layout]);
        $layoutId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
                       VALUES (:l, 2, 'H01', 'ROOM', :r, NULL, 1)")
            ->execute([':l' => $layoutId, ':r' => $roomId]);

        out(['ok' => true, 'room_id' => $roomId, 'code' => $code, 'layout' => $layout, 'pack_id' => $packId]);
        break;

    case 'step':
        $roomId = (int) $pdo->query("SELECT id FROM rooms WHERE code='{$code}' LIMIT 1")->fetchColumn();
        if ($roomId === 0) {
            out(['ok' => false, 'error' => 'room_missing']);
            exit(2);
        }
        switch ($arg) {
            case 'door_open':
                $pdo->exec("UPDATE iot_sessions SET door_state='OPEN', presence_state='PRESENT', last_open_at=UTC_TIMESTAMP(3), last_door_event_at=UTC_TIMESTAMP(3), last_absent_since=NULL, updated_at=UTC_TIMESTAMP(3) WHERE room_id={$roomId}");
                break;
            case 'door_close':
                $pdo->exec("UPDATE iot_sessions SET door_state='CLOSED', last_close_at=UTC_TIMESTAMP(3), last_door_event_at=UTC_TIMESTAMP(3), updated_at=UTC_TIMESTAMP(3) WHERE room_id={$roomId}");
                break;
            case 'presence':
                $pdo->exec("UPDATE iot_sessions SET presence_state='PRESENT', last_presence_event_at=UTC_TIMESTAMP(3), last_absent_since=NULL, occupancy_state='OCCUPIED', updated_at=UTC_TIMESTAMP(3) WHERE room_id={$roomId}");
                break;
            case 'absent':
                $pdo->exec("UPDATE iot_sessions SET presence_state='ABSENT', last_presence_event_at=UTC_TIMESTAMP(3), last_absent_since=UTC_TIMESTAMP(3), occupancy_state='VACANT_CONFIRMED', updated_at=UTC_TIMESTAMP(3) WHERE room_id={$roomId}");
                break;
            case 'verify_exit':
                $pdo->exec("UPDATE iot_sessions SET occupancy_state='EXIT_VERIFY', vacancy_deadline_at=DATE_ADD(UTC_TIMESTAMP(3), INTERVAL 10 SECOND), updated_at=UTC_TIMESTAMP(3) WHERE room_id={$roomId}");
                break;
            case 'light_on':
                $pdo->exec("UPDATE devices SET meta_json=JSON_SET(COALESCE(meta_json,'{}'), '\$.switch_state', 'ON', '\$.last_command', 'ON', '\$.switch_state_at', DATE_FORMAT(UTC_TIMESTAMP(3), '%Y-%m-%dT%H:%i:%s.000Z')) WHERE pack_id=(SELECT pack_id FROM rooms WHERE id={$roomId}) AND kind='SWITCH'");
                break;
            case 'light_off':
                $pdo->exec("UPDATE devices SET meta_json=JSON_SET(COALESCE(meta_json,'{}'), '\$.switch_state', 'OFF', '\$.last_command', 'OFF', '\$.switch_state_at', DATE_FORMAT(UTC_TIMESTAMP(3), '%Y-%m-%dT%H:%i:%s.000Z')) WHERE pack_id=(SELECT pack_id FROM rooms WHERE id={$roomId}) AND kind='SWITCH'");
                break;
            case 'stale':
                // door_state/presence_state son NOT NULL: se envejecen las marcas.
                $pdo->exec("UPDATE iot_sessions SET last_door_event_at=DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 1 DAY), last_presence_event_at=DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 1 DAY), updated_at=UTC_TIMESTAMP(3) WHERE room_id={$roomId}");
                break;
            case 'anomaly':
                $pdo->exec("INSERT INTO anomalies (room_id, anomaly_type, severity, status, context_data, detected_at) VALUES ({$roomId}, 'A1', 'LOW', 'OPEN', '{\"source\":\"f149-sim\"}', UTC_TIMESTAMP(3))");
                break;
            default:
                out(['ok' => false, 'error' => 'unknown_step']);
                exit(2);
        }
        out(['ok' => true, 'step' => $arg, 'room_id' => $roomId]);
        break;

    case 'stat':
        $roomId = (int) $pdo->query("SELECT id FROM rooms WHERE code='{$code}' LIMIT 1")->fetchColumn();
        if ($roomId === 0) {
            out(['ok' => false, 'error' => 'room_missing']);
            exit(2);
        }
        $events = $pdo->query("SELECT kind, result, meta_json, occurred_at FROM access_events WHERE room_id={$roomId} ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $count = (int) $pdo->query("SELECT COUNT(*) FROM access_events WHERE room_id={$roomId}")->fetchColumn();
        out(['ok' => true, 'room_id' => $roomId, 'access_events' => $count, 'last' => $events]);
        break;

    case 'teardown':
        $row = $pdo->query("SELECT id, COALESCE(pack_id,0) p FROM rooms WHERE code='{$code}' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($row !== false) {
            $rid = (int) $row['id'];
            $pid = (int) $row['p'];
            $pdo->exec("DELETE FROM access_events WHERE room_id={$rid}");
            $pdo->exec("DELETE FROM anomalies WHERE room_id={$rid}");
            $pdo->exec("DELETE FROM iot_sessions WHERE room_id={$rid}");
            $pdo->exec("DELETE FROM map_slot_assignments WHERE room_id={$rid}");
            $pdo->exec("DELETE FROM hotel_camera_rooms WHERE room_id={$rid}");
            $pdo->exec("DELETE FROM rooms WHERE id={$rid}");
            if ($pid > 0) {
                $pdo->exec("DELETE FROM devices WHERE pack_id={$pid}");
                $pdo->exec("DELETE FROM device_packs WHERE id={$pid}");
            }
        }
        $pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$layout}')");
        $pdo->exec("DELETE FROM map_layouts WHERE code='{$layout}'");
        out(['ok' => true, 'removed' => true]);
        break;

    default:
        fwrite(STDERR, "Uso: php bin/f149-sim.php setup|step <accion>|teardown\n");
        exit(2);
}
