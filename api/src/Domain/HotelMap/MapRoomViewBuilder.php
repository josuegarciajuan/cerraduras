<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

use App\Domain\Presence\ExitRuleEvaluator;
use App\Domain\Presence\KeyEpisodePolicy;
use App\Domain\Rooms\RoomKpiScope;
use App\Domain\Sensors\RadarFreshness;
use App\Support\Clock;
use App\Support\Config;
use PDO;

/**
 * MapRoomViewBuilder — F149 / RF-576, RF-577.
 *
 * Construye la vista por sala que consume el plano 3D. Trabaja **por lote**
 * (una consulta por tabla, sin N+1) y reutiliza las mismas derivaciones que
 * `/dashboard`: `ExitRuleEvaluator`, `KeyEpisodePolicy`, `RadarFreshness`,
 * `RoomKpiScope` y el mismo criterio de luz de F148.
 *
 * Las salas sin pack devuelven `device_state = NO_DEVICES` y no generan
 * consultas de dispositivos ni estados inventados.
 */
final class MapRoomViewBuilder
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @return array{
     *   layout:string, revision:int, template_version:int, server_ts:string,
     *   rooms:list<array<string,mixed>>, counts:array<string,int>
     * }
     */
    public function build(string $layoutCode, ?int $floor = null): array
    {
        $now = time();
        $nowIso = Clock::nowIsoUtcMillis();

        $stmt = $this->pdo->prepare('SELECT id, revision, template_version FROM map_layouts WHERE code = :c');
        $stmt->execute([':c' => $layoutCode]);
        $layout = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($layout === false) {
            throw new \RuntimeException('layout_not_found');
        }
        $layoutId = (int) $layout['id'];

        $sql = "SELECT a.slot_key, a.floor, a.kind,
                       r.id AS room_id, r.code, r.status, r.pack_id, r.presence_check_seconds,
                       rt.code AS room_type_code, rt.name AS room_type_name,
                       rt.exit_presence_gap_seconds, rt.presence_entry_window_seconds, rt.exit_check_seconds
                  FROM map_slot_assignments a
                  JOIN rooms r ON r.id = a.room_id
                  LEFT JOIN room_types rt ON rt.id = r.room_type_id
                 WHERE a.layout_id = :l AND a.kind = 'ROOM'";
        $params = [':l' => $layoutId];
        if ($floor !== null) {
            $sql .= ' AND a.floor = :f';
            $params[':f'] = $floor;
        }
        $sql .= ' ORDER BY a.floor, a.slot_key';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $roomIds = array_map(static fn(array $r): int => (int) $r['room_id'], $rows);
        if ($roomIds === []) {
            return [
                'layout' => $layoutCode,
                'revision' => (int) $layout['revision'],
                'template_version' => (int) $layout['template_version'],
                'server_ts' => $nowIso,
                'rooms' => [],
                'counts' => ['rooms' => 0, 'no_devices' => 0, 'occupied' => 0, 'alerts' => 0],
            ];
        }
        $in = implode(',', $roomIds);

        $sessions = $this->keyedRows(
            "SELECT * FROM iot_sessions WHERE room_id IN ({$in})",
            []
        );

        $stays = [];
        foreach ($this->rows(
            "SELECT id, room_id, status, duracion_minutos, entry_confirmed_at, exit_detected_at,
                    reserved_at
               FROM stays
              WHERE room_id IN ({$in}) AND status IN ('RESERVED','OCCUPIED','OVERSTAY','EXITED')
              ORDER BY id DESC"
        ) as $s) {
            $rid = (int) $s['room_id'];
            if (!isset($stays[$rid])) {
                $stays[$rid] = $s;
            }
        }

        // Dispositivos por pack (una consulta) y cámaras por sala (una consulta).
        $packs = array_values(array_unique(array_filter(array_map(
            static fn(array $r): ?int => $r['pack_id'] !== null ? (int) $r['pack_id'] : null,
            $rows
        ))));
        $devicesByPack = [];
        if ($packs !== []) {
            $packIn = implode(',', $packs);
            foreach ($this->rows("SELECT pack_id, kind, id, meta_json FROM devices WHERE pack_id IN ({$packIn})") as $d) {
                $devicesByPack[(int) $d['pack_id']][strtoupper((string) $d['kind'])][] = $d;
            }
        }

        // F152: las cámaras cuelgan del **hueco** que ocupa la sala.
        $camerasByRoom = [];
        foreach ($this->rows(
            "SELECT a.room_id, s.camera_id, s.coverage, c.code AS camera_code, c.enabled, c.archived_at
               FROM hotel_camera_slots s
               JOIN map_slot_assignments a
                 ON a.layout_id = s.layout_id AND a.kind = 'ROOM'
                AND a.floor = s.floor AND a.slot_key = s.slot_key
               JOIN hotel_cameras c ON c.id = s.camera_id
              WHERE a.room_id IN ({$in}) AND s.layout_id = {$layoutId}"
        ) as $link) {
            $camerasByRoom[(int) $link['room_id']][] = [
                'id' => (int) $link['camera_id'],
                'code' => (string) $link['camera_code'],
                'coverage' => (string) $link['coverage'],
                'enabled' => (int) $link['enabled'] === 1 && $link['archived_at'] === null,
            ];
        }

        $anomalies = [];
        foreach ($this->rows(
            "SELECT room_id, COUNT(*) AS c FROM anomalies
              WHERE status = 'OPEN' AND room_id IN ({$in}) GROUP BY room_id"
        ) as $a) {
            $anomalies[(int) $a['room_id']] = (int) $a['c'];
        }

        $occupationOpen = [];
        foreach ($this->rows(
            "SELECT id, room_id, status, opened_at, active_marker
               FROM room_occupations
              WHERE room_id IN ({$in}) AND active_marker = 1"
        ) as $o) {
            $occupationOpen[(int) $o['room_id']] = [
                'id' => (int) $o['id'],
                'status' => (string) $o['status'],
                'started_at' => (string) $o['opened_at'],
                'participants' => 0,
            ];
        }

        $lastAccess = $this->latestPerRoom(
            "SELECT ae.room_id, ae.result, ae.occurred_at, ae.kind
               FROM access_events ae
               JOIN (SELECT room_id, MAX(occurred_at) AS m FROM access_events
                      WHERE room_id IN ({$in}) GROUP BY room_id) x
                 ON x.room_id = ae.room_id AND x.m = ae.occurred_at
              WHERE ae.room_id IN ({$in})"
        );

        $recentPresence = $this->recentPerRoom(
            "SELECT room_id, sensor, value, occurred_at
               FROM presence_events
              WHERE room_id IN ({$in}) AND applied = 1
              ORDER BY room_id ASC, occurred_at DESC, id DESC",
            3
        );

        $qrRows = [];
        foreach ($this->rows(
            "SELECT qc.room_id, qc.jti, qc.issued_at, qc.consumed_at, qc.revoked_at, qc.expires_at,
                    qc.first_used_at, qc.valid_until, s.duracion_minutos
               FROM qr_credentials qc
               JOIN stays s ON s.id = qc.stay_id
              WHERE s.room_id IN ({$in}) AND s.status IN ('RESERVED','OCCUPIED')
              ORDER BY qc.issued_at DESC"
        ) as $qr) {
            $rid = (int) $qr['room_id'];
            if (!isset($qrRows[$rid])) {
                $qrRows[$rid] = $qr;
            }
        }

        // Episodio de llave (F118.3/F118.4): solo para salas con acceso de llave.
        $keyEvents = $this->latestPerRoom(
            "SELECT room_id, key_id, worker_id, credential_type, occurred_at
               FROM key_access_events
              WHERE room_id IN ({$in}) AND result = 'OK'
              ORDER BY room_id ASC, occurred_at DESC"
        );

        $arrivalMinutes = (int) (Config::getInt('QR_ARRIVAL_WINDOW_MINUTES', 15) ?? 15);
        $globalGuard = Config::getInt('EXIT_ABSENCE_GUARD_SECONDS', null);
        $exitMaxVerify = (int) (Config::getInt('EXIT_MAX_VERIFY_SECONDS', 15) ?? 15);

        $rooms = [];
        $counts = ['rooms' => 0, 'no_devices' => 0, 'occupied' => 0, 'alerts' => 0];

        foreach ($rows as $row) {
            $rid = (int) $row['room_id'];
            $packId = $row['pack_id'] !== null ? (int) $row['pack_id'] : null;
            $typeCode = isset($row['room_type_code']) ? (string) $row['room_type_code'] : null;
            $deviceState = RoomKpiScope::deviceState($packId, $typeCode);
            $roomDevices = $packId !== null ? ($devicesByPack[$packId] ?? []) : [];

            $session = $sessions[$rid] ?? null;
            $iot = $this->sessionView(is_array($session) ? $session : null, $now);

            $caps = [
                'lock' => isset($roomDevices['LOCK']),
                'light' => isset($roomDevices['SWITCH']),
                'door' => isset($roomDevices['PROXIMITY']),
                'presence' => isset($roomDevices['PRESENCE']),
                'camera' => isset($camerasByRoom[$rid]) && $camerasByRoom[$rid] !== [],
            ];
            if ($deviceState === RoomKpiScope::DEVICE_STATE_NO_DEVICES) {
                $caps = ['lock' => false, 'light' => false, 'door' => false, 'presence' => false, 'camera' => $caps['camera']];
            }

            $light = ['installed' => false, 'state' => null, 'state_at' => null, 'last_command' => null,
                'commanded_at' => null, 'pending_confirmation' => false, 'confirmed' => false,
                'unreachable' => false, 'last_error' => null];
            if (isset($roomDevices['SWITCH'][0])) {
                $meta = json_decode((string) ($roomDevices['SWITCH'][0]['meta_json'] ?? '{}'), true) ?: [];
                $light = $this->lightView($meta);
            }

            $stay = $stays[$rid] ?? null;
            $stayView = null;
            if ($stay !== null) {
                $stayView = [
                    'id' => (int) $stay['id'],
                    'status' => (string) $stay['status'],
                    'guest_inside' => $stay['entry_confirmed_at'] !== null && $stay['exit_detected_at'] === null,
                    'entry_confirmed_at' => $stay['entry_confirmed_at'],
                    'ends_at' => $stay['reserved_at'] ?? null,
                ];
            }
            $reservation = [
                'active' => $stay !== null && in_array((string) $stay['status'], ['RESERVED', 'OCCUPIED', 'OVERSTAY'], true),
                'status' => $stay['status'] ?? null,
            ];

            $qr = ['status' => 'NONE', 'valid_until' => null];
            if (isset($qrRows[$rid])) {
                $qr = $this->qrView($qrRows[$rid], $now, $arrivalMinutes);
            }

            $guardSeconds = ExitRuleEvaluator::resolveGuardSeconds(
                $row['presence_check_seconds'] !== null ? (int) $row['presence_check_seconds'] : null,
                $globalGuard
            );
            $exitDeadline = null;
            if (is_array($session)
                && ($session['presence_state'] ?? null) === 'ABSENT'
                && ($session['door_state'] ?? null) === 'CLOSED'
                && ($session['last_absent_since'] ?? null) !== null
                && ($session['last_open_at'] ?? null) !== null
                && ($session['last_close_at'] ?? null) !== null
                && $stayView !== null
                && $stayView['entry_confirmed_at'] !== null
            ) {
                $openTs = strtotime((string) $session['last_open_at'] . ' UTC');
                $closeTs = strtotime((string) $session['last_close_at'] . ' UTC');
                $absentTs = strtotime((string) $session['last_absent_since'] . ' UTC');
                if ($openTs !== false && $closeTs !== false && $absentTs !== false && $closeTs >= $openTs) {
                    $exitDeadline = gmdate('Y-m-d\TH:i:s\Z', $absentTs + $guardSeconds);
                }
            }

            $keyEpisode = ['phase' => KeyEpisodePolicy::PHASE_IDLE];
            if (isset($keyEvents[$rid])) {
                $keyEpisode = KeyEpisodePolicy::derive(
                    $keyEvents[$rid],
                    [],
                    (string) ($iot['presence_state'] ?? 'UNKNOWN'),
                    $iot['last_absent_since'] ?? null,
                    $now,
                    $exitMaxVerify
                );
            }

            $occupied = ($stay !== null && $stayView['guest_inside'])
                || ($iot['occupancy_state'] ?? null) === 'OCCUPIED';
            $anomalyCount = $anomalies[$rid] ?? 0;

            $iot['recent_presence'] = $recentPresence[$rid] ?? [];

            $view = [
                'room_id' => $rid,
                'code' => (string) $row['code'],
                'floor' => (int) $row['floor'],
                'slot_key' => (string) $row['slot_key'],
                'status' => (string) $row['status'],
                'capabilities' => $caps,
                'device_state' => $deviceState,
                'live' => $iot,
                'occupancy' => [
                    'state' => $iot['occupancy_state'] ?? null,
                    'since' => $iot['last_activity_at'] ?? null,
                    'deadline_at' => $iot['vacancy_deadline_at'] ?? $iot['entry_deadline_at'] ?? null,
                    'light_desired' => $iot['light_desired'] ?? null,
                ],
                'key_episode' => ['phase' => (string) ($keyEpisode['phase'] ?? 'none')],
                'light' => $light,
                'qr' => $qr,
                'stay' => $stayView,
                'reservation' => $reservation,
                'occupation' => $occupationOpen[$rid] ?? null,
                'anomalies_open' => $anomalyCount,
                'last_access' => $lastAccess[$rid] ?? null,
                'exit_deadline' => $exitDeadline,
                'cameras' => $camerasByRoom[$rid] ?? [],
            ];
            $view['hash'] = self::hash($view);

            $rooms[] = $view;
            $counts['rooms']++;
            if ($deviceState === RoomKpiScope::DEVICE_STATE_NO_DEVICES) {
                $counts['no_devices']++;
            }
            if ($occupied) {
                $counts['occupied']++;
            }
            if ($anomalyCount > 0) {
                $counts['alerts'] += $anomalyCount;
            }
        }

        return [
            'layout' => $layoutCode,
            'revision' => (int) $layout['revision'],
            'template_version' => (int) $layout['template_version'],
            'server_ts' => $nowIso,
            'rooms' => $rooms,
            'counts' => $counts,
        ];
    }

    /**
     * Hash estable por sala: ignora edades y marcas de tiempo relativas para no
     * emitir eventos por el simple paso del tiempo.
     *
     * @param array<string,mixed> $view
     */
    public static function hash(array $view): string
    {
        $copy = $view;
        unset($copy['hash']);
        if (isset($copy['live']) && is_array($copy['live'])) {
            foreach (['door_age_seconds', 'presence_age_seconds', 'server_ts'] as $k) {
                unset($copy['live'][$k]);
            }
        }
        return substr(sha1(json_encode($copy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''), 0, 16);
    }

    /**
     * Vista de la sesión IoT a partir de la fila de `iot_sessions`.
     *
     * @param array<string,mixed>|null $row
     * @return array<string,mixed>
     */
    private function sessionView(?array $row, int $now): array
    {
        if ($row === null) {
            return [
                'door_state' => null, 'presence_state' => null, 'switch_state' => null,
                'switch_state_inferred' => null, 'last_open_at' => null, 'last_close_at' => null,
                'last_absent_since' => null, 'door_stale' => true, 'presence_stale' => true,
                'door_age_seconds' => null, 'presence_age_seconds' => null,
                'presence_decision' => null, 'recent_presence' => [],
                'occupancy_state' => null, 'light_desired' => null,
                'entry_deadline_at' => null, 'vacancy_deadline_at' => null,
                'last_activity_at' => null, 'radar_stale' => true,
            ];
        }
        $doorStaleSeconds = max(1, (int) (Config::getInt('DOOR_STALE_SECONDS', 300) ?? 300));
        $presenceStaleSeconds = max(1, (int) (Config::getInt('PRESENCE_STALE_SECONDS', 180) ?? 180));
        $doorTs = self::sqlEpoch($row['last_door_event_at'] ?? null);
        $presenceTs = self::sqlEpoch($row['last_presence_event_at'] ?? null);
        $doorAge = $doorTs !== null ? max(0, $now - $doorTs) : null;
        $presenceAge = $presenceTs !== null ? max(0, $now - $presenceTs) : null;
        $doorState = $row['door_state'] ?? null;
        $presenceState = $row['presence_state'] ?? null;

        return [
            'door_state' => $doorState,
            'presence_state' => $presenceState,
            'switch_state' => null,
            'switch_state_inferred' => null,
            'last_open_at' => $row['last_open_at'] ?? null,
            'last_close_at' => $row['last_close_at'] ?? null,
            'last_absent_since' => $row['last_absent_since'] ?? null,
            'door_stale' => (($doorState ?? 'UNKNOWN') === 'UNKNOWN') || $doorAge === null || $doorAge > $doorStaleSeconds,
            'presence_stale' => $presenceAge !== null && $presenceAge > $presenceStaleSeconds,
            'door_age_seconds' => $doorAge,
            'presence_age_seconds' => $presenceAge,
            'presence_decision' => null,
            'recent_presence' => [],
            'occupancy_state' => $row['occupancy_state'] ?? null,
            'light_desired' => $row['light_desired'] ?? null,
            'entry_deadline_at' => $row['entry_deadline_at'] ?? null,
            'vacancy_deadline_at' => $row['vacancy_deadline_at'] ?? null,
            'last_activity_at' => $row['last_activity_at'] ?? null,
            'radar_stale' => RadarFreshness::stale($row['last_presence_event_at'] ?? null),
        ];
    }

    /**
     * Mismo criterio que F148 (`lightViewFromMeta`).
     *
     * @param array<string,mixed> $meta
     * @return array<string,mixed>
     */
    private function lightView(array $meta): array
    {
        $raw = $meta['switch_state'] ?? null;
        $state = in_array(strtoupper((string) $raw), ['ON', 'OFF'], true) ? strtoupper((string) $raw) : null;
        $lastCommand = strtoupper((string) ($meta['last_command'] ?? ''));
        $hasCommand = in_array($lastCommand, ['ON', 'OFF'], true);

        return [
            'installed' => true,
            'state' => $state,
            'state_at' => $meta['switch_state_at'] ?? null,
            'last_command' => $hasCommand ? $lastCommand : null,
            'commanded_at' => $meta['commanded_at'] ?? null,
            'pending_confirmation' => $hasCommand && $lastCommand !== $state,
            'confirmed' => $state !== null,
            'unreachable' => ($meta['switch_unreachable'] ?? false) === true,
            'last_error' => $meta['last_error'] ?? null,
        ];
    }

    /**
     * @param array<string,mixed> $qr
     * @return array{status:string,valid_until:?string}
     */
    private function qrView(array $qr, int $now, int $arrivalMinutes): array
    {
        $status = 'SCANNABLE';
        if (!empty($qr['revoked_at'])) {
            $status = 'REVOKED';
        } elseif (!empty($qr['first_used_at']) || !empty($qr['consumed_at'])) {
            $status = 'IN_USE';
        } else {
            $issued = self::sqlEpoch($qr['issued_at'] ?? null);
            $expires = self::sqlEpoch($qr['expires_at'] ?? null);
            $validUntil = self::sqlEpoch($qr['valid_until'] ?? null);
            if ($expires !== null && $expires < $now) {
                $status = 'EXPIRED';
            } elseif ($validUntil !== null && $validUntil < $now) {
                $status = 'EXPIRED';
            } elseif ($issued !== null && ($now - $issued) > $arrivalMinutes * 60) {
                $status = 'EXPIRED';
            }
        }
        return ['status' => $status, 'valid_until' => $qr['valid_until'] ?? null];
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @param list<mixed> $params
     * @return array<int,array<string,mixed>>
     */
    private function keyedRows(string $sql, array $params = []): array
    {
        $out = [];
        foreach ($this->rows($sql, $params) as $row) {
            $out[(int) $row['room_id']] = $row;
        }
        return $out;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function latestPerRoom(string $sql): array
    {
        $out = [];
        foreach ($this->rows($sql) as $row) {
            $rid = (int) $row['room_id'];
            if (!isset($out[$rid])) {
                unset($row['room_id']);
                $out[$rid] = $row;
            }
        }
        return $out;
    }

    /**
     * @return array<int,list<array<string,mixed>>>
     */
    private function recentPerRoom(string $sql, int $limit): array
    {
        $out = [];
        foreach ($this->rows($sql) as $row) {
            $rid = (int) $row['room_id'];
            if (!isset($out[$rid])) {
                $out[$rid] = [];
            }
            if (count($out[$rid]) < $limit) {
                unset($row['room_id']);
                $out[$rid][] = $row;
            }
        }
        return $out;
    }

    private static function sqlEpoch(?string $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $ts = strtotime($value . ' UTC');
        return $ts === false ? null : $ts;
    }
}
