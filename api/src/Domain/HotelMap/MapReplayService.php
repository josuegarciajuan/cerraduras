<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

use App\Support\Errors\BadRequestException;
use PDO;

/**
 * MapReplayService — F178: reconstrucción del plano en un intervalo.
 *
 * Devuelve:
 *   - `rooms`: la vista de cada sala **en el instante `from`** (forma idéntica a
 *     `MapRoomViewBuilder`, para que el cliente use el mismo `derive()`),
 *   - `events`: los cambios entre `from` y `to`, ordenados, con el parche que el
 *     cliente aplica (`model/replay-view.js`),
 *   - `density`: histograma por minuto para la línea de tiempo.
 *
 * Fuentes (todas existentes salvo `room_state_transitions`):
 *   presencia/puerta → presence_events · luz/ocupación/estado →
 *   room_state_transitions · accesos → access_events + key_access_events ·
 *   estancias → stays · QR → qr_credentials · anomalías → anomalies.
 *
 * Lo que no está historizado (batería, salud de dispositivos, pestañeos del
 * radar) no se reproduce: se mantiene en el estado inicial.
 */
final class MapReplayService
{
    private const MAX_EVENTS = 8000;
    private const MAX_RANGE_SECONDS = 86400;

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @return array{layout:string,from:string,to:string,rooms:list<array<string,mixed>>,
     *               events:list<array<string,mixed>>,density:list<array<string,int>>,
     *               truncated:bool,counts:array<string,int>}
     */
    public function replay(string $layoutCode, string $from, string $to, ?int $floor = null): array
    {
        $fromTs = self::parseUtc($from);
        $toTs = self::parseUtc($to);
        if ($fromTs === null || $toTs === null) {
            throw new BadRequestException('from y to deben ser fechas ISO-8601 en UTC');
        }
        if ($toTs <= $fromTs) {
            throw new BadRequestException('to debe ser posterior a from');
        }
        if (($toTs - $fromTs) > self::MAX_RANGE_SECONDS) {
            throw new BadRequestException('el intervalo máximo es de 24 horas');
        }

        $fromSql = gmdate('Y-m-d H:i:s', $fromTs);
        $toSql = gmdate('Y-m-d H:i:s', $toTs);

        $stmt = $this->pdo->prepare('SELECT id, revision, template_version FROM map_layouts WHERE code = :c');
        $stmt->execute([':c' => $layoutCode]);
        $layout = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($layout === false) {
            throw new \RuntimeException('layout_not_found');
        }
        $layoutId = (int) $layout['id'];

        $sql = "SELECT a.room_id, r.code, a.floor, a.slot_key
                  FROM map_slot_assignments a
                  JOIN rooms r ON r.id = a.room_id
                 WHERE a.layout_id = :l AND a.kind = 'ROOM'";
        $params = [':l' => $layoutId];
        if ($floor !== null) {
            $sql .= ' AND a.floor = :f';
            $params[':f'] = $floor;
        }
        $sql .= ' ORDER BY a.floor, a.slot_key';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $slots = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($slots === []) {
            return [
                'layout' => $layoutCode, 'from' => self::iso($fromTs), 'to' => self::iso($toTs),
                'rooms' => [], 'events' => [], 'density' => [], 'truncated' => false,
                'counts' => ['rooms' => 0, 'events' => 0],
            ];
        }
        $roomIds = array_map(static fn(array $r): int => (int) $r['room_id'], $slots);
        $in = implode(',', $roomIds);

        // Base actual: nombres, capacidades y `device_state` (lo estático).
        $base = (new MapRoomViewBuilder($this->pdo))->build($layoutCode, $floor);
        $views = [];
        foreach ($base['rooms'] as $room) {
            $views[(int) $room['room_id']] = $room;
        }

        // ── Estado inicial (último valor anterior a `from`) ────────────
        foreach ($this->rows(
            "SELECT p.room_id, p.sensor, p.value, p.occurred_at
               FROM presence_events p
               JOIN (SELECT room_id, sensor, MAX(id) AS mid
                       FROM presence_events
                      WHERE room_id IN ({$in}) AND applied = 1 AND occurred_at <= :from
                      GROUP BY room_id, sensor) x ON x.mid = p.id",
            [':from' => $fromSql]
        ) as $row) {
            $rid = (int) $row['room_id'];
            if (!isset($views[$rid])) {
                continue;
            }
            $sensor = strtoupper((string) $row['sensor']);
            $value = strtoupper((string) $row['value']);
            if ($sensor === 'PROXIMITY') {
                $views[$rid]['live']['door_state'] = $value === 'OPEN' ? 'OPEN' : 'CLOSED';
                $views[$rid]['live'][$value === 'OPEN' ? 'last_open_at' : 'last_close_at'] = $row['occurred_at'];
                $views[$rid]['live']['last_absent_since'] = null;
            } else {
                $views[$rid]['live']['presence_state'] = $value === 'PRESENT' ? 'PRESENT' : 'ABSENT';
                if ($value === 'ABSENT') {
                    $views[$rid]['live']['last_absent_since'] = $row['occurred_at'];
                }
            }
        }

        foreach ($this->rows(
            "SELECT t.room_id, t.field, t.value
               FROM room_state_transitions t
               JOIN (SELECT room_id, field, MAX(id) AS mid
                       FROM room_state_transitions
                      WHERE room_id IN ({$in}) AND occurred_at <= :from
                      GROUP BY room_id, field) x ON x.mid = t.id",
            [':from' => $fromSql]
        ) as $row) {
            $rid = (int) $row['room_id'];
            if (!isset($views[$rid])) {
                continue;
            }
            $field = strtoupper((string) $row['field']);
            $value = (string) $row['value'];
            if ($field === 'LIGHT') {
                $views[$rid]['light']['installed'] = true;
                $views[$rid]['light']['state'] = $value;
                $views[$rid]['light']['confirmed'] = true;
                $views[$rid]['light']['pending_confirmation'] = false;
            } elseif ($field === 'OCCUPANCY') {
                $views[$rid]['live']['occupancy_state'] = $value;
                $views[$rid]['occupancy']['state'] = $value;
            } elseif ($field === 'ROOM_STATUS') {
                $views[$rid]['status'] = $value;
            }
        }

        // Estancias y QR vigentes en `from`.
        foreach ($this->rows(
            "SELECT s.id, s.room_id, s.status, s.first_entry_at, s.entry_confirmed_at,
                    s.exit_detected_at, s.reserved_at, s.duracion_minutos, s.vb6_codalq,
                    (SELECT qc.valid_until FROM qr_credentials qc
                      WHERE qc.stay_id = s.id ORDER BY qc.id DESC LIMIT 1) AS qr_valid_until
               FROM stays s
              WHERE s.room_id IN ({$in})
                AND (s.reserved_at <= '{$fromSql}' OR s.first_entry_at <= '{$fromSql}')
              ORDER BY s.id DESC",
            []
        ) as $stay) {
            $rid = (int) $stay['room_id'];
            if (!isset($views[$rid]) || $views[$rid]['stay'] !== null) {
                continue;
            }
            $entry = $stay['entry_confirmed_at'];
            $exit = $stay['exit_detected_at'];
            $inside = $entry !== null && $entry <= $fromSql && ($exit === null || $exit > $fromSql);
            // Estado de la estancia en `from` (no el actual).
            $status = (string) $stay['status'];
            if ($status === 'OVERSTAY' && $stay['qr_valid_until'] !== null && $stay['qr_valid_until'] > $fromSql) {
                $status = 'OCCUPIED';
            }
            if ($inside && in_array($status, ['RESERVED', 'EXITED'], true)) {
                $status = 'OCCUPIED';
            }
            $views[$rid]['stay'] = [
                'id' => (int) $stay['id'],
                'status' => $status,
                'guest_inside' => $inside,
                'entry_confirmed_at' => $entry,
                'first_entry_at' => $stay['first_entry_at'] ?? null,
                'duration_minutes' => $stay['duracion_minutos'] !== null ? (int) $stay['duracion_minutos'] : null,
                'ends_at' => $stay['qr_valid_until'] ?? $stay['reserved_at'],
                'kind' => ($stay['vb6_codalq'] ?? null) !== null ? 'RENTAL_QR' : 'STAY',
                'entry_credential' => $stay['first_entry_at'] !== null ? 'RESERVATION_QR' : null,
            ];
            $views[$rid]['reservation'] = [
                'active' => in_array($status, ['RESERVED', 'OCCUPIED', 'OVERSTAY'], true),
                'status' => $status,
            ];
        }

        foreach ($this->rows(
            "SELECT q.room_id, q.status
               FROM (
                 SELECT qc.room_id,
                        CASE
                          WHEN qc.revoked_at IS NOT NULL AND qc.revoked_at <= '{$fromSql}' THEN 'REVOKED'
                          WHEN qc.first_used_at IS NOT NULL AND qc.first_used_at <= '{$fromSql}' THEN 'IN_USE'
                          WHEN qc.valid_until IS NOT NULL AND qc.valid_until > '{$fromSql}' THEN 'SCANNABLE'
                          ELSE 'EXPIRED'
                        END AS status,
                        qc.id
                   FROM qr_credentials qc
                  WHERE qc.room_id IN ({$in}) AND qc.issued_at <= '{$fromSql}'
               ) q
               JOIN (SELECT room_id, MAX(id) AS mid FROM qr_credentials
                      WHERE room_id IN ({$in}) AND issued_at <= '{$fromSql}' GROUP BY room_id) x
                 ON x.mid = q.id",
            []
        ) as $row) {
            $rid = (int) $row['room_id'];
            if (isset($views[$rid])) {
                $views[$rid]['qr'] = ['status' => (string) $row['status'], 'valid_until' => null];
            }
        }

        foreach ($this->rows(
            "SELECT a.room_id, a.result, a.kind, a.occurred_at
               FROM access_events a
               JOIN (SELECT room_id, MAX(id) AS mid FROM access_events
                      WHERE room_id IN ({$in}) AND occurred_at <= :from GROUP BY room_id) x
                 ON x.mid = a.id",
            [':from' => $fromSql]
        ) as $row) {
            $rid = (int) $row['room_id'];
            if (isset($views[$rid])) {
                $views[$rid]['last_access'] = [
                    'result' => (string) $row['result'],
                    'kind' => (string) $row['kind'],
                    'occurred_at' => $row['occurred_at'],
                ];
            }
        }

        // ── Eventos del intervalo ──────────────────────────────────────
        $events = [];
        $add = static function (
            array &$events,
            string $at,
            int $roomId,
            string $type,
            array $data
        ): void {
            $events[] = ['t' => self::iso(self::parseUtc((string) $at) ?? 0), 'room_id' => $roomId, 'type' => $type, 'data' => $data];
        };

        foreach ($this->rows(
            "SELECT room_id, sensor, value, occurred_at
               FROM presence_events
              WHERE room_id IN ({$in}) AND applied = 1
                AND occurred_at > :from AND occurred_at <= :to
              ORDER BY occurred_at ASC, id ASC",
            [':from' => $fromSql, ':to' => $toSql]
        ) as $row) {
            $sensor = strtoupper((string) $row['sensor']);
            $value = strtoupper((string) $row['value']);
            $add($events, (string) $row['occurred_at'], (int) $row['room_id'],
                $sensor === 'PROXIMITY' ? 'door' : 'presence', ['value' => $value]);
        }

        foreach ($this->rows(
            "SELECT room_id, field, value, occurred_at
               FROM room_state_transitions
              WHERE room_id IN ({$in}) AND occurred_at > :from AND occurred_at <= :to
              ORDER BY occurred_at ASC, id ASC",
            [':from' => $fromSql, ':to' => $toSql]
        ) as $row) {
            $add($events, (string) $row['occurred_at'], (int) $row['room_id'],
                strtolower((string) $row['field']), ['value' => (string) $row['value']]);
        }

        foreach ($this->rows(
            "SELECT room_id, kind, result, occurred_at
               FROM access_events
              WHERE room_id IN ({$in}) AND occurred_at > :from AND occurred_at <= :to
              ORDER BY occurred_at ASC, id ASC",
            [':from' => $fromSql, ':to' => $toSql]
        ) as $row) {
            $add($events, (string) $row['occurred_at'], (int) $row['room_id'], 'access', [
                'kind' => (string) $row['kind'],
                'result' => (string) $row['result'],
                'credential' => 'QR',
            ]);
        }

        foreach ($this->rows(
            "SELECT room_id, credential_type, result, occurred_at
               FROM key_access_events
              WHERE room_id IN ({$in}) AND occurred_at > :from AND occurred_at <= :to
              ORDER BY occurred_at ASC, id ASC",
            [':from' => $fromSql, ':to' => $toSql]
        ) as $row) {
            $add($events, (string) $row['occurred_at'], (int) $row['room_id'], 'key', [
                'credential' => (string) ($row['credential_type'] ?? 'NFC'),
                'result' => (string) $row['result'],
            ]);
        }

        foreach ($this->rows(
            "SELECT room_id, entry_confirmed_at, exit_detected_at
               FROM stays
              WHERE room_id IN ({$in})
                AND ((entry_confirmed_at > '{$fromSql}' AND entry_confirmed_at <= '{$toSql}')
                  OR (exit_detected_at > '{$fromSql}' AND exit_detected_at <= '{$toSql}'))",
            []
        ) as $row) {
            $rid = (int) $row['room_id'];
            if ($row['entry_confirmed_at'] !== null
                && $row['entry_confirmed_at'] > $fromSql && $row['entry_confirmed_at'] <= $toSql) {
                $add($events, (string) $row['entry_confirmed_at'], $rid, 'stay_entry', []);
            }
            if ($row['exit_detected_at'] !== null
                && $row['exit_detected_at'] > $fromSql && $row['exit_detected_at'] <= $toSql) {
                $add($events, (string) $row['exit_detected_at'], $rid, 'stay_exit', []);
            }
        }

        foreach ($this->rows(
            "SELECT room_id, issued_at, first_used_at, revoked_at, valid_until
               FROM qr_credentials
              WHERE room_id IN ({$in})
                AND ((issued_at > '{$fromSql}' AND issued_at <= '{$toSql}')
                  OR (first_used_at > '{$fromSql}' AND first_used_at <= '{$toSql}')
                  OR (revoked_at > '{$fromSql}' AND revoked_at <= '{$toSql}'))",
            []
        ) as $row) {
            $rid = (int) $row['room_id'];
            foreach ([
                'issued_at' => 'qr_issued',
                'first_used_at' => 'qr_used',
                'revoked_at' => 'qr_revoked',
            ] as $col => $type) {
                if ($row[$col] !== null && $row[$col] > $fromSql && $row[$col] <= $toSql) {
                    $add($events, (string) $row[$col], $rid, $type, ['valid_until' => $row['valid_until']]);
                }
            }
        }

        foreach ($this->rows(
            "SELECT room_id, anomaly_type, severity, detected_at
               FROM anomalies
              WHERE room_id IN ({$in}) AND detected_at > :from AND detected_at <= :to
              ORDER BY detected_at ASC",
            [':from' => $fromSql, ':to' => $toSql]
        ) as $row) {
            $add($events, (string) $row['detected_at'], (int) $row['room_id'], 'anomaly', [
                'anomaly_type' => (string) $row['anomaly_type'],
                'severity' => (string) $row['severity'],
            ]);
        }

        usort($events, static fn(array $a, array $b): int => strcmp($a['t'], $b['t']));

        $truncated = count($events) > self::MAX_EVENTS;
        if ($truncated) {
            $events = array_slice($events, 0, self::MAX_EVENTS);
        }

        // Densidad por minuto (histograma de la línea de tiempo).
        $density = [];
        for ($t = $fromTs; $t < $toTs; $t += 60) {
            $density[] = ['t' => self::iso($t), 'count' => 0];
        }
        $index = [];
        foreach ($density as $i => $bucket) {
            $index[$bucket['t']] = $i;
        }
        foreach ($events as $ev) {
            $minute = substr($ev['t'], 0, 16) . ':00Z';
            if (isset($index[$minute])) {
                $density[$index[$minute]]['count']++;
            }
        }

        $rooms = array_values(array_map(
            static fn(int $rid): array => $views[$rid],
            array_values(array_filter($roomIds, static fn(int $rid): bool => isset($views[$rid])))
        ));

        return [
            'layout' => $layoutCode,
            'from' => self::iso($fromTs),
            'to' => self::iso($toTs),
            'rooms' => $rooms,
            'events' => $events,
            'density' => $density,
            'truncated' => $truncated,
            'counts' => ['rooms' => count($rooms), 'events' => count($events)],
        ];
    }

    private static function parseUtc(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $ts = strtotime(str_ends_with($value, 'Z') ? $value : $value . ' UTC');
        return $ts === false ? null : $ts;
    }

    private static function iso(int $ts): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $ts);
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
}
