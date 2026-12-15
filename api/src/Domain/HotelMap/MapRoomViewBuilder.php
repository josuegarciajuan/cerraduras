<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

use App\Domain\Devices\DeviceLivenessService;
use App\Domain\Devices\SwitchStateTruth;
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
    private const KEY_PENDING_MAX_SECONDS = 90;
    private const BATTERY_LOW_PCT = 20;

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
                    first_entry_at, reserved_at, vb6_codalq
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
            foreach ($this->rows(
                "SELECT pack_id, kind, id, subtype, label, external_id, transport, meta_json,
                        last_seen_at, online_state, online_probed_at, battery_pct, updated_at
                   FROM devices WHERE pack_id IN ({$packIn})"
            ) as $d) {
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
            "SELECT room_id, anomaly_type, severity, detected_at FROM anomalies
              WHERE status = 'OPEN' AND room_id IN ({$in})
              ORDER BY room_id ASC, detected_at DESC"
        ) as $a) {
            $rid = (int) $a['room_id'];
            $anomalies[$rid][] = [
                'type' => (string) $a['anomaly_type'],
                'severity' => (string) $a['severity'],
                'detected_at' => $a['detected_at'],
            ];
        }
        $anomalyCounts = [];
        foreach ($anomalies as $rid => $list) {
            $anomalyCounts[$rid] = count($list);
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

        // F203 — última apertura sin estancia (contexto de la ficha del plano).
        // Ventana corta: el histórico completo vive en el panel y el registro.
        $unattended = (new \App\Domain\RoomOccupations\UnattendedActivityService($this->pdo))
            ->latestOpeningsForRooms($roomIds, gmdate('Y-m-d H:i:s', $now - 72 * 3600));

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
        // `MAX(id)` desempata dos accesos con la misma marca de tiempo.
        $keyEvents = $this->keyedRows(
            "SELECT k.room_id, k.key_id, k.worker_id, k.credential_type, k.occurred_at
               FROM key_access_events k
               JOIN (SELECT room_id, MAX(id) AS mid
                       FROM key_access_events
                      WHERE room_id IN ({$in}) AND result = 'OK'
                      GROUP BY room_id) x
                 ON x.room_id = k.room_id AND x.mid = k.id"
        );

        // Eventos de puerta/presencia posteriores al acceso más antiguo con
        // llave: `KeyEpisodePolicy` necesita el ciclo abrir/cerrar para salir de
        // `pending`. Sin esto cualquier acceso OK dejaba la sala «pendiente» para
        // siempre (y el monigote con el pulgar en la puerta).
        $presenceAfterKey = [];
        $minKeyTs = null;
        foreach ($keyEvents as $ev) {
            $ts = self::sqlEpoch($ev['occurred_at'] ?? null);
            if ($ts !== null && ($minKeyTs === null || $ts < $minKeyTs)) {
                $minKeyTs = $ts;
            }
        }
        if ($minKeyTs !== null) {
            foreach ($this->rows(
                "SELECT room_id, sensor, value, occurred_at
                   FROM presence_events
                  WHERE room_id IN ({$in}) AND applied = 1
                    AND sensor IN ('PROXIMITY','PRESENCE')
                    AND occurred_at >= :since
                  ORDER BY room_id ASC, occurred_at ASC, id ASC",
                [':since' => gmdate('Y-m-d H:i:s', $minKeyTs)]
            ) as $pe) {
                $presenceAfterKey[(int) $pe['room_id']][] = [
                    'sensor' => (string) $pe['sensor'],
                    'value' => (string) $pe['value'],
                    'occurred_at' => (string) $pe['occurred_at'],
                ];
            }
        }

        // Último acceso denegado: QR de cliente (`access_events`) o ficha/llave
        // (`key_access_events`). Se resuelve la credencial con `meta_json`.
        $lastDenied = [];
        foreach ($this->rows(
            "SELECT room_id, occurred_at, reason, meta_json
               FROM access_events
              WHERE room_id IN ({$in}) AND kind = 'DENIED'
              ORDER BY room_id ASC, occurred_at DESC, id DESC"
        ) as $denied) {
            $rid = (int) $denied['room_id'];
            if (isset($lastDenied[$rid])) {
                continue;
            }
            $meta = json_decode((string) ($denied['meta_json'] ?? '{}'), true) ?: [];
            $credential = 'QR';
            if (!empty($meta['key_id'])) {
                $credential = 'NFC';
            } elseif (!empty($meta['worker_id'])) {
                $credential = 'WORKER_QR';
            }
            $lastDenied[$rid] = [
                'occurred_at' => $denied['occurred_at'],
                'reason' => $denied['reason'] !== null ? (string) $denied['reason'] : null,
                'credential' => $credential,
            ];
        }
        foreach ($this->rows(
            "SELECT room_id, occurred_at, reason, credential_type
               FROM key_access_events
              WHERE room_id IN ({$in}) AND result = 'FAIL'
              ORDER BY room_id ASC, occurred_at DESC, id DESC"
        ) as $denied) {
            $rid = (int) $denied['room_id'];
            $candidate = [
                'occurred_at' => $denied['occurred_at'],
                'reason' => $denied['reason'] !== null ? (string) $denied['reason'] : null,
                'credential' => (string) ($denied['credential_type'] ?? 'NFC'),
            ];
            $currentTs = self::sqlEpoch($lastDenied[$rid]['occurred_at'] ?? null);
            $candidateTs = self::sqlEpoch($candidate['occurred_at'] ?? null);
            if (!isset($lastDenied[$rid])
                || ($candidateTs !== null && ($currentTs === null || $candidateTs > $currentTs))
            ) {
                $lastDenied[$rid] = $candidate;
            }
        }

        $arrivalMinutes = (int) (Config::getInt('QR_ARRIVAL_WINDOW_MINUTES', 0) ?? 0);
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

            $light = array_merge(['installed' => false], SwitchStateTruth::project([]));
            if (isset($roomDevices['SWITCH'][0])) {
                $meta = json_decode((string) ($roomDevices['SWITCH'][0]['meta_json'] ?? '{}'), true) ?: [];
                $light = $this->lightView($meta);
            }

            $stay = $stays[$rid] ?? null;
            $qrRow = $qrRows[$rid] ?? null;
            $qr = ['status' => 'NONE', 'valid_until' => null];
            if ($qrRow !== null) {
                $qr = $this->qrView($qrRow, $now, $arrivalMinutes);
            }
            $stayView = null;
            if ($stay !== null) {
                // El fin real de la estancia es la validez del QR (primer uso +
                // duración), no la hora de la reserva. `reserved_at` se conserva
                // como respaldo cuando todavía no hay QR emitido.
                $endsAt = $qrRow['valid_until'] ?? null;
                if ($endsAt === null) {
                    $endsAt = $stay['reserved_at'] ?? null;
                }
                $entryCredential = null;
                if ($qrRow !== null && !empty($qrRow['first_used_at'])) {
                    $entryCredential = 'RESERVATION_QR';
                } elseif (isset($keyEvents[$rid])) {
                    $entryCredential = $keyEvents[$rid]['credential_type'] !== null
                        ? (string) $keyEvents[$rid]['credential_type'] : 'NFC';
                }
                $stayView = [
                    'id' => (int) $stay['id'],
                    'status' => (string) $stay['status'],
                    'guest_inside' => $stay['entry_confirmed_at'] !== null && $stay['exit_detected_at'] === null,
                    'entry_confirmed_at' => $stay['entry_confirmed_at'],
                    'first_entry_at' => $stay['first_entry_at'] ?? null,
                    'duration_minutes' => $stay['duracion_minutos'] !== null ? (int) $stay['duracion_minutos'] : null,
                    'ends_at' => $endsAt,
                    'kind' => ($stay['vb6_codalq'] ?? null) !== null ? 'RENTAL_QR' : 'STAY',
                    'entry_credential' => $entryCredential,
                ];
            }
            $reservation = [
                'active' => $stay !== null && in_array((string) $stay['status'], ['RESERVED', 'OCCUPIED', 'OVERSTAY'], true),
                'status' => $stay['status'] ?? null,
            ];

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
                    $presenceAfterKey[$rid] ?? [],
                    (string) ($iot['presence_state'] ?? 'UNKNOWN'),
                    $iot['last_absent_since'] ?? null,
                    $now,
                    $exitMaxVerify
                );
                // Red de seguridad: un acceso sin ciclo de puerta no debe dejar
                // la sala «pendiente» eternamente (y con el pulgar en la puerta).
                if (($keyEpisode['phase'] ?? '') === KeyEpisodePolicy::PHASE_PENDING) {
                    $keyTs = self::sqlEpoch($keyEvents[$rid]['occurred_at'] ?? null);
                    if ($keyTs !== null && ($now - $keyTs) > self::KEY_PENDING_MAX_SECONDS) {
                        $keyEpisode['phase'] = KeyEpisodePolicy::PHASE_IDLE;
                    }
                }
            }

            // F188: una estancia abierta no basta para afirmar que hay alguien
            // dentro. La verdad se decide con la evidencia conjunta y se publica
            // para que el plano no pinte ocupaciones contradictorias.
            $occupancyTruth = RoomOccupancyTruth::evaluate([
                'device_state' => $deviceState,
                'presence_state' => $iot['presence_state'] ?? null,
                'presence_stale' => (bool) ($iot['presence_stale'] ?? true),
                'presence_age_seconds' => $iot['presence_age_seconds'] ?? null,
                'door_state' => $iot['door_state'] ?? null,
                'door_stale' => (bool) ($iot['door_stale'] ?? true),
                'door_age_seconds' => $iot['door_age_seconds'] ?? null,
                'occupancy_state' => $iot['occupancy_state'] ?? null,
                'radar_stale' => (bool) ($iot['radar_stale'] ?? true),
                'stay' => $stay !== null ? [
                    'status' => $stay['status'] ?? null,
                    'entry_confirmed_at' => $stay['entry_confirmed_at'] ?? null,
                    'exit_detected_at' => $stay['exit_detected_at'] ?? null,
                    'first_entry_at' => $stay['first_entry_at'] ?? null,
                ] : null,
                'door_stuck_seconds' => (int) (Config::getInt('MAP_AUDIT_DOOR_STUCK_SECONDS', RoomOccupancyTruth::DEFAULT_DOOR_STUCK_SECONDS)
                    ?? RoomOccupancyTruth::DEFAULT_DOOR_STUCK_SECONDS),
            ]);
            $occupied = RoomOccupancyTruth::isOccupied((string) $occupancyTruth['verdict']);
            $anomalyList = $anomalies[$rid] ?? [];
            $anomalyCount = $anomalyCounts[$rid] ?? 0;

            $iot['recent_presence'] = $recentPresence[$rid] ?? [];

            $deviceView = $this->deviceHealthView($roomDevices, $now);
            $occupancyMeta = $iot['occupancy_meta'] ?? [];
            unset($iot['occupancy_meta']);

            $view = [
                'room_id' => $rid,
                'code' => (string) $row['code'],
                'floor' => (int) $row['floor'],
                'slot_key' => (string) $row['slot_key'],
                'slot_kind' => $deviceState === RoomKpiScope::DEVICE_STATE_NO_DEVICES ? 'NO_DEVICES' : 'OPERATIVE',
                'status' => (string) $row['status'],
                'capabilities' => $caps,
                'device_state' => $deviceState,
                'live' => $iot,
                'occupancy' => [
                    'state' => $iot['occupancy_state'] ?? null,
                    'since' => $iot['last_activity_at'] ?? null,
                    'deadline_at' => $iot['vacancy_deadline_at'] ?? $iot['entry_deadline_at'] ?? null,
                    'light_desired' => $iot['light_desired'] ?? null,
                    'reason' => $occupancyMeta['reason'] ?? null,
                    'cycle_kind' => $occupancyMeta['cycle_kind'] ?? null,
                    'exit_phase' => $occupancyMeta['exit_phase'] ?? null,
                ],
                'key_episode' => [
                    'phase' => (string) ($keyEpisode['phase'] ?? 'none'),
                    'credential_type' => $keyEpisode['credential_type'] ?? null,
                    'occurred_at' => $keyEpisode['at'] ?? null,
                ],
                'light' => $light,
                'qr' => $qr,
                'stay' => $stayView,
                'reservation' => $reservation,
                'occupation' => $occupationOpen[$rid] ?? null,
                'occupancy_truth' => $occupancyTruth,
                'unattended_activity' => $this->unattendedView($unattended[$rid] ?? null, $iot['door_state'] ?? null),
                'anomalies_open' => $anomalyCount,
                'anomalies' => $anomalyList,
                'devices' => $deviceView['devices'],
                'device_health' => $deviceView['health'],
                'last_access' => $lastAccess[$rid] ?? null,
                'last_denied' => $lastDenied[$rid] ?? null,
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
     * F203 — nivel de la última apertura sin estancia según el estado actual
     * de la puerta. La clasificación completa vive en el detalle de la sala.
     *
     * @param array<string,mixed>|null $row
     * @return array<string,mixed>|null
     */
    private function unattendedView(?array $row, ?string $doorState): ?array
    {
        if ($row === null) {
            return null;
        }
        $open = strtoupper((string) $doorState) === 'OPEN';
        return $row + [
            'level' => $open ? 'review' : 'info',
            'reason' => $open ? 'no_close' : 'cycle_without_stay',
            'requires_review' => $open,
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
        // `last_seen_at` de cada dispositivo cambia con cada latido: no es un
        // cambio visible, así que no debe reemitir la sala.
        if (isset($copy['devices']) && is_array($copy['devices'])) {
            foreach ($copy['devices'] as $i => $device) {
                if (is_array($device)) {
                    unset($copy['devices'][$i]['last_seen_at']);
                }
            }
        }
        // F203: de la actividad sin estancia solo importa su identidad y nivel,
        // no el tiempo transcurrido desde la apertura (cambiaría cada segundo).
        if (isset($copy['unattended_activity']) && is_array($copy['unattended_activity'])) {
            $u = $copy['unattended_activity'];
            $copy['unattended_activity'] = [
                'id' => $u['id'] ?? null,
                'level' => $u['level'] ?? null,
                'reason' => $u['reason'] ?? null,
            ];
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
                'last_activity_at' => null, 'radar_stale' => true, 'occupancy_meta' => [],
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

        // Decisión del sistema de presencia (motor de ocupación + radar). El
        // plano solo la muestra: no la recalcula. Se exponen los campos estables
        // (los volátiles, como `decided_at`, se dejan fuera del hash).
        $presenceDecision = null;
        $outcome = json_decode((string) ($row['presence_outcome_json'] ?? ''), true);
        if (is_array($outcome)) {
            $presenceDecision = [
                'state' => $outcome['state'] ?? null,
                'outcome' => $outcome['outcome'] ?? null,
                'reason' => $outcome['reason'] ?? null,
                'effective_presence' => $outcome['effective_presence'] ?? null,
                'radar_health' => $outcome['radar_health'] ?? null,
            ];
        }

        $occupancyMeta = [];
        $occJson = json_decode((string) ($row['occupancy_json'] ?? ''), true);
        if (is_array($occJson)) {
            foreach (['reason', 'cycle_kind', 'exit_phase'] as $k) {
                if (array_key_exists($k, $occJson) && !is_array($occJson[$k])) {
                    $occupancyMeta[$k] = $occJson[$k];
                }
            }
        }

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
            'presence_decision' => $presenceDecision,
            'recent_presence' => [],
            'occupancy_state' => $row['occupancy_state'] ?? null,
            'light_desired' => $row['light_desired'] ?? null,
            'entry_deadline_at' => $row['entry_deadline_at'] ?? null,
            'vacancy_deadline_at' => $row['vacancy_deadline_at'] ?? null,
            'last_activity_at' => $row['last_activity_at'] ?? null,
            'radar_stale' => RadarFreshness::stale($row['last_presence_event_at'] ?? null),
            'occupancy_meta' => $occupancyMeta,
        ];
    }

    /**
     * Salud de los dispositivos del pack: qué está caído y qué batería baja.
     * Usa la misma política que el panel (`DeviceLivenessService`), sin sondeos.
     *
     * @param array<string,list<array<string,mixed>>> $roomDevices
     * @return array{devices:list<array<string,mixed>>,health:array{down:int,battery_low:int,unknown:int}}
     */
    private function deviceHealthView(array $roomDevices, int $now): array
    {
        $liveness = new DeviceLivenessService();
        $devices = [];
        $down = 0;
        $batteryLow = 0;
        $unknown = 0;
        foreach ($roomDevices as $kind => $list) {
            foreach ($list as $d) {
                $meta = json_decode((string) ($d['meta_json'] ?? ''), true);
                $row = [
                    'kind' => $kind,
                    'transport' => $d['transport'] ?? null,
                    'last_seen_at' => $d['last_seen_at'] ?? null,
                    'online_state' => $d['online_state'] ?? null,
                    'online_probed_at' => $d['online_probed_at'] ?? null,
                    'meta' => is_array($meta) ? $meta : [],
                ];
                $live = $liveness->resolve($row, $now);
                $online = $live['online'] ?? null;
                $retired = ($live['state'] ?? '') === DeviceLivenessService::STATE_RETIRED;
                $battery = isset($d['battery_pct']) && $d['battery_pct'] !== null ? (int) $d['battery_pct'] : null;
                if ($online === false && !$retired) {
                    $down++;
                } elseif ($online === null && !$retired) {
                    $unknown++;
                }
                if ($battery !== null && $battery <= self::BATTERY_LOW_PCT) {
                    $batteryLow++;
                }
                $devices[] = [
                    'id' => (int) $d['id'],
                    'kind' => $kind,
                    'label' => $d['label'] !== null ? (string) $d['label'] : null,
                    'external_id' => $d['external_id'] !== null ? (string) $d['external_id'] : null,
                    'online' => $online,
                    'state' => $live['state'] ?? null,
                    'reason' => $live['reason'] ?? null,
                    'source' => $live['source'] ?? null,
                    'last_seen_at' => $d['last_seen_at'] ?? null,
                    'battery_pct' => $battery,
                ];
            }
        }
        return [
            'devices' => $devices,
            'health' => ['down' => $down, 'battery_low' => $batteryLow, 'unknown' => $unknown],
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
        // F197/RF-F197.8: misma proyección que F148. Antes el plano calculaba
        // `confirmed` solo porque existiera un `switch_state`, así que pintaba
        // encendida una luz con una orden posterior sin confirmar.
        return array_merge(['installed' => true], SwitchStateTruth::project($meta));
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
            // F205: expires_at NULL (unlimited arrival) is ignored and arrival
            // never expires by age; only a positive arrival window does.
            if ($expires !== null && $expires < $now) {
                $status = 'EXPIRED';
            } elseif ($validUntil !== null && $validUntil < $now) {
                $status = 'EXPIRED';
            } elseif ($arrivalMinutes > 0 && $issued !== null && ($now - $issued) > $arrivalMinutes * 60) {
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
