<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * F203 — Actividad física sin estancia.
 *
 * Proyección de solo lectura sobre `presence_events` (puerta y presencia),
 * `access_events` / `key_access_events` (credenciales) y `stays`. No escribe,
 * no crea tablas y no toca los motores de ocupación ni de luz.
 *
 * Se consideran aperturas (`PROXIMITY=OPEN` aplicadas) que en el momento de
 * ocurrir no tenían una estancia vigente en la sala. Las repeticiones y los
 * ciclos incompletos se conservan para que el operador los vea.
 */
final class UnattendedActivityService
{
    /** Ventana de contexto previa para detectar el estado anterior de la puerta. */
    private const LOOKBACK_SECONDS = 6 * 3600;

    /** Una credencial se considera asociada si ocurre ±2 min de la apertura. */
    private const CREDENTIAL_WINDOW_SECONDS = 120;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? \App\Infrastructure\Db\PdoFactory::make();
    }

    /**
     * Actividad sin estancia de una sala o de todo el sistema.
     *
     * @param array{room_id?:?int,level?:?string,limit?:int} $filters
     * @return array{rows:list<array<string,mixed>>,summary:array<string,mixed>}
     */
    public function search(string $from, string $to, array $filters = []): array
    {
        $roomId = isset($filters['room_id']) && $filters['room_id'] !== null ? (int) $filters['room_id'] : null;
        $level = isset($filters['level']) && in_array($filters['level'], ['info', 'review'], true)
            ? (string) $filters['level'] : null;
        $limit = (int) ($filters['limit'] ?? 100);
        $limit = max(1, min(200, $limit));

        $classified = $this->classifyRange($from, $to, $roomId);
        if ($level !== null) {
            $classified = array_values(array_filter(
                $classified,
                static fn (array $row): bool => ($row['level'] ?? '') === $level
            ));
        }
        $summary = UnattendedActivityClassifier::summarize($classified);

        usort($classified, static function (array $a, array $b): int {
            return strcmp((string) $b['occurred_at'], (string) $a['occurred_at']);
        });

        return ['rows' => array_slice($classified, 0, $limit), 'summary' => $summary];
    }

    /**
     * Última apertura sin estancia por sala, sin clasificar (consulta barata
     * para el listado y el plano). El llamador deriva el nivel con el estado
     * actual de la puerta; el detalle completo vive en `search()`.
     *
     * @param list<int> $roomIds
     * @return array<int,array{id:int,room_id:int,occurred_at:string}>
     */
    public function latestOpeningsForRooms(array $roomIds, string $since): array
    {
        $roomIds = array_values(array_unique(array_map('intval', $roomIds)));
        if ($roomIds === []) {
            return [];
        }
        // Una consulta indexada por sala (ORDER BY room_id, occurred_at):
        // más barato que un NOT EXISTS correlacionado sobre todas las salas.
        $stmt = $this->pdo->prepare(
            "SELECT id, occurred_at FROM presence_events
              WHERE room_id = :room AND sensor = 'PROXIMITY' AND applied = 1
                AND value = 'OPEN' AND occurred_at >= :since
                AND NOT EXISTS (SELECT 1 FROM stays s
                                 WHERE s.room_id = presence_events.room_id
                                   AND s.status <> 'CANCELED'
                                   AND s.reserved_at <= presence_events.occurred_at
                                   AND (s.closed_at IS NULL OR s.closed_at >= presence_events.occurred_at))
              ORDER BY occurred_at DESC, id DESC LIMIT 1"
        );
        $latest = [];
        foreach ($roomIds as $roomId) {
            $stmt->execute([':room' => $roomId, ':since' => $since]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                continue;
            }
            $latest[$roomId] = [
                'id' => (int) $row['id'],
                'room_id' => $roomId,
                'occurred_at' => (string) $row['occurred_at'],
            ];
        }
        return $latest;
    }

    /**
     * @param list<int> $onlyRooms
     * @return list<array<string,mixed>>
     */
    private function classifyRange(string $from, string $to, ?int $roomId, array $onlyRooms = []): array
    {
        $lookback = (new DateTimeImmutable($from . ' UTC'))
            ->modify('-' . self::LOOKBACK_SECONDS . ' seconds')
            ->format('Y-m-d H:i:s');

        $doorRows = $this->doorEvents($lookback, $to, $roomId, $onlyRooms);
        if ($doorRows === []) {
            return [];
        }
        $occupationLinks = $this->occupationLinks($lookback, $to, $roomId, $onlyRooms);

        $presence = $this->presenceEvents($lookback, $to, $roomId, $onlyRooms);
        $credentials = $this->credentialTimes($lookback, $to, $roomId, $onlyRooms);
        $stays = $this->stays($lookback, $to, $roomId, $onlyRooms);
        $openOccupations = $this->openOccupations($roomId, $onlyRooms);

        $byRoom = [];
        foreach ($doorRows as $row) {
            $byRoom[(int) $row['room_id']][] = $row;
        }
        $fromTs = $this->ts($from);
        $toTs = $this->ts($to);

        $openings = [];
        foreach ($byRoom as $rid => $events) {
            $count = count($events);
            // Presencia precalculada: intervalos [inicio, fin] y marcas PRESENT.
            [$intervals, $presentMarks, $intervalsPrefix] = $this->presenceIndex($presence[$rid] ?? [], (int) $toTs);

            $pendingOpen = null;   // índice de la última apertura sin cierre
            $previousValue = null;

            foreach ($events as $i => $event) {
                $value = (string) $event['value'];

                if ($value === 'OPEN') {
                    // La apertura anterior (si seguía pendiente) queda sin cierre:
                    // su presencia termina en esta nueva apertura.
                    if ($pendingOpen !== null) {
                        $prev = $openings[$pendingOpen];
                        [$pc, $ps] = $this->presenceWindowFromIndex(
                            $prev['_intervals'], $prev['_present_marks'], $prev['_prefix'],
                            $prev['_open_ts'], $this->ts((string) $event['occurred_at'])
                        );
                        $openings[$pendingOpen]['presence_count'] = $pc;
                        $openings[$pendingOpen]['presence_seconds'] = $ps;
                        $openings[$pendingOpen]['credentials'] = $this->countCredentials($prev['_credentials'], $prev['_open_ts']);
                        $openings[$pendingOpen]['_resolved'] = true;
                    }
                    $previous = $previousValue;
                    $repeated = $previous === 'OPEN';
                    $openTs = $this->ts((string) $event['occurred_at']);

                    // Ciclo cerrado: se resuelve al encontrar el CLOSED.
                    $inRange = $fromTs !== null && $openTs !== null && $openTs >= $fromTs;
                    if ($inRange) {
                        $openings[] = [
                            'id' => (int) $event['id'],
                            'room_id' => (int) $rid,
                            'room_code' => $event['room_code'] ?? null,
                            'occurred_at' => (string) $event['occurred_at'],
                            'closed_at' => null,
                            'seconds_open' => null,
                            'left_open' => true,
                            'repeated' => $repeated,
                            'previous_value' => $previous,
                            'presence_count' => 0,
                            'presence_seconds' => 0,
                            'credentials' => 0,
                            'occupation_id' => isset($occupationLinks[(int) $event['id']]) ? (int) $occupationLinks[(int) $event['id']] : null,
                            'open_occupation_id' => $openOccupations[(int) $rid] ?? null,
                            'stay_id' => $this->activeStayId($stays[$rid] ?? [], (string) $event['occurred_at']),
                            '_intervals' => $intervals,
                            '_present_marks' => $presentMarks,
                            '_prefix' => $intervalsPrefix,
                            '_open_ts' => $openTs,
                            '_credentials' => $credentials[$rid] ?? [],
                            '_resolved' => false,
                        ];
                        $pendingOpen = count($openings) - 1;
                    } else {
                        $pendingOpen = null;
                    }
                } elseif ($value === 'CLOSED' && $pendingOpen !== null) {
                    $idx = $pendingOpen;
                    $closedTs = $this->ts((string) $event['occurred_at']);
                    $openTs = $openings[$idx]['_open_ts'];
                    $openings[$idx]['closed_at'] = (string) $event['occurred_at'];
                    $openings[$idx]['left_open'] = false;
                    $openings[$idx]['seconds_open'] = ($closedTs !== null && $openTs !== null)
                        ? max(0, $closedTs - $openTs) : null;
                    [$pc, $ps] = $this->presenceWindowFromIndex(
                        $openings[$idx]['_intervals'],
                        $openings[$idx]['_present_marks'],
                        $openings[$idx]['_prefix'],
                        $openTs,
                        $closedTs
                    );
                    $openings[$idx]['presence_count'] = $pc;
                    $openings[$idx]['presence_seconds'] = $ps;
                    $openings[$idx]['credentials'] = $this->countCredentials($openings[$idx]['_credentials'], $openTs);
                    $pendingOpen = null;
                }

                $previousValue = $value;
            }

            // Aperturas que quedaron abiertas al final de la ventana.
            foreach ($openings as $i => $row) {
                if ($row['room_id'] !== (int) $rid || $row['left_open'] !== true
                    || !empty($row['_resolved']) || $row['_open_ts'] === null) {
                    continue;
                }
                [$pc, $ps] = $this->presenceWindowFromIndex(
                    $row['_intervals'],
                    $row['_present_marks'],
                    $row['_prefix'],
                    $row['_open_ts'],
                    $toTs
                );
                $openings[$i]['presence_count'] = $pc;
                $openings[$i]['presence_seconds'] = $ps;
                $openings[$i]['credentials'] = $this->countCredentials($row['_credentials'], $row['_open_ts']);
            }
        }

        // Limpieza de campos internos antes de clasificar.
        foreach ($openings as $i => $row) {
            unset($openings[$i]['_intervals'], $openings[$i]['_present_marks'], $openings[$i]['_prefix'], $openings[$i]['_open_ts'], $openings[$i]['_credentials'], $openings[$i]['_resolved']);
        }

        return UnattendedActivityClassifier::classify($openings);
    }

    /** @return list<array<string,mixed>> */
    private function doorEvents(string $from, string $to, ?int $roomId, array $onlyRooms): array
    {
        $where = [
            "pe.sensor = 'PROXIMITY'",
            'pe.applied = 1',
            'pe.occurred_at BETWEEN :from AND :to',
        ];
        $params = [':from' => $from, ':to' => $to];
        if ($roomId !== null) {
            $where[] = 'pe.room_id = :room';
            $params[':room'] = (string) $roomId;
        } elseif ($onlyRooms !== []) {
            $in = [];
            foreach ($onlyRooms as $n => $id) {
                $in[] = ':r' . $n;
                $params[':r' . $n] = (string) $id;
            }
            $where[] = 'pe.room_id IN (' . implode(',', $in) . ')';
        }

        return $this->rows(
            "SELECT pe.id, pe.room_id, r.code AS room_code, pe.value, pe.occurred_at
               FROM presence_events pe
               JOIN rooms r ON r.id = pe.room_id
              WHERE " . implode(' AND ', $where) . "
              ORDER BY pe.room_id ASC, pe.occurred_at ASC, pe.id ASC",
            $params
        );
    }

    /**
     * Vínculo de cada evento de puerta con su ocupación (contexto).
     *
     * @param list<int> $onlyRooms
     * @return array<int,int> presence_event_id => occupation_id
     */
    private function occupationLinks(string $from, string $to, ?int $roomId, array $onlyRooms): array
    {
        $where = [
            "pe.sensor = 'PROXIMITY'",
            'pe.applied = 1',
            'pe.occurred_at BETWEEN :from AND :to',
        ];
        $params = [':from' => $from, ':to' => $to];
        if ($roomId !== null) {
            $where[] = 'pe.room_id = :room';
            $params[':room'] = (string) $roomId;
        } elseif ($onlyRooms !== []) {
            $in = [];
            foreach ($onlyRooms as $n => $id) {
                $in[] = ':r' . $n;
                $params[':r' . $n] = (string) $id;
            }
            $where[] = 'pe.room_id IN (' . implode(',', $in) . ')';
        }
        $out = [];
        foreach ($this->rows(
            'SELECT oe.presence_event_id AS id, MIN(oe.occupation_id) AS occupation_id
               FROM room_occupation_events oe
               JOIN presence_events pe ON pe.id = oe.presence_event_id
              WHERE ' . implode(' AND ', $where) . '
              GROUP BY oe.presence_event_id',
            $params
        ) as $row) {
            $out[(int) $row['id']] = (int) $row['occupation_id'];
        }
        return $out;
    }

    /** @return array<int,list<array{value:string,at:string}>> */
    private function presenceEvents(string $from, string $to, ?int $roomId, array $onlyRooms): array
    {
        $where = [
            "sensor = 'PRESENCE'",
            'applied = 1',
            'occurred_at BETWEEN :from AND :to',
        ];
        $params = [':from' => $from, ':to' => $to];
        if ($roomId !== null) {
            $where[] = 'room_id = :room';
            $params[':room'] = (string) $roomId;
        } elseif ($onlyRooms !== []) {
            $in = [];
            foreach ($onlyRooms as $n => $id) {
                $in[] = ':r' . $n;
                $params[':r' . $n] = (string) $id;
            }
            $where[] = 'room_id IN (' . implode(',', $in) . ')';
        }
        $out = [];
        foreach ($this->rows(
            'SELECT room_id, value, occurred_at FROM presence_events WHERE '
            . implode(' AND ', $where)
            . ' ORDER BY room_id ASC, occurred_at ASC, id ASC',
            $params
        ) as $row) {
            $out[(int) $row['room_id']][] = [
                'value' => (string) $row['value'],
                'at' => (string) $row['occurred_at'],
            ];
        }
        return $out;
    }

    /** @return array<int,list<string>> */
    private function credentialTimes(string $from, string $to, ?int $roomId, array $onlyRooms): array
    {
        $out = [];

        $where = ['result = \'OK\'', 'occurred_at BETWEEN :from AND :to'];
        $params = [':from' => $from, ':to' => $to];
        if ($roomId !== null) {
            $where[] = 'room_id = :room';
            $params[':room'] = (string) $roomId;
        } elseif ($onlyRooms !== []) {
            $in = [];
            foreach ($onlyRooms as $n => $id) {
                $in[] = ':r' . $n;
                $params[':r' . $n] = (string) $id;
            }
            $where[] = 'room_id IN (' . implode(',', $in) . ')';
        }
        foreach (['access_events', 'key_access_events'] as $table) {
            foreach ($this->rows(
                "SELECT room_id, occurred_at FROM {$table} WHERE " . implode(' AND ', $where)
                . ' ORDER BY occurred_at ASC',
                $params
            ) as $row) {
                $out[(int) $row['room_id']][] = (string) $row['occurred_at'];
            }
        }
        return $out;
    }

    /** @return array<int,list<array{id:int,status:string,from:string,to:?string}>> */
    private function stays(string $from, string $to, ?int $roomId, array $onlyRooms): array
    {
        $where = [
            'reserved_at <= :to',
            '(closed_at IS NULL OR closed_at >= :from)',
            "status <> 'CANCELED'",
        ];
        $params = [':from' => $from, ':to' => $to];
        if ($roomId !== null) {
            $where[] = 'room_id = :room';
            $params[':room'] = (string) $roomId;
        } elseif ($onlyRooms !== []) {
            $in = [];
            foreach ($onlyRooms as $n => $id) {
                $in[] = ':r' . $n;
                $params[':r' . $n] = (string) $id;
            }
            $where[] = 'room_id IN (' . implode(',', $in) . ')';
        }
        $out = [];
        foreach ($this->rows(
            'SELECT id, room_id, status, reserved_at, closed_at FROM stays WHERE '
            . implode(' AND ', $where),
            $params
        ) as $row) {
            $out[(int) $row['room_id']][] = [
                'id' => (int) $row['id'],
                'status' => (string) $row['status'],
                'from' => (string) $row['reserved_at'],
                'to' => $row['closed_at'] !== null ? (string) $row['closed_at'] : null,
            ];
        }
        return $out;
    }

    /**
     * Ocupación física abierta en cada sala (contexto, nunca una estancia).
     *
     * @param list<int> $onlyRooms
     * @return array<int,int>
     */
    private function openOccupations(?int $roomId, array $onlyRooms): array
    {
        $where = ['active_marker = 1'];
        $params = [];
        if ($roomId !== null) {
            $where[] = 'room_id = :room';
            $params[':room'] = (string) $roomId;
        } elseif ($onlyRooms !== []) {
            $in = [];
            foreach ($onlyRooms as $n => $id) {
                $in[] = ':r' . $n;
                $params[':r' . $n] = (string) $id;
            }
            $where[] = 'room_id IN (' . implode(',', $in) . ')';
        }
        $out = [];
        foreach ($this->rows(
            'SELECT id, room_id FROM room_occupations WHERE ' . implode(' AND ', $where),
            $params
        ) as $row) {
            $out[(int) $row['room_id']] = (int) $row['id'];
        }
        return $out;
    }

    /**
     * @param list<string> $times
     */
    private function countCredentials(array $times, ?int $openTs): int
    {
        if ($openTs === null) {
            return 0;
        }
        $count = 0;
        foreach ($times as $at) {
            $ts = $this->ts($at);
            if ($ts !== null && abs($ts - $openTs) <= self::CREDENTIAL_WINDOW_SECONDS) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * @param list<array{id:int,status:string,from:string,to:?string}> $stays
     */
    private function activeStayId(array $stays, string $at): ?int
    {
        foreach ($stays as $stay) {
            $from = $this->ts($stay['from']);
            $to = $stay['to'] !== null ? $this->ts($stay['to']) : null;
            $when = $this->ts($at);
            if ($from === null || $when === null) {
                continue;
            }
            if ($when >= $from && ($to === null || $when <= $to)) {
                return (int) $stay['id'];
            }
        }
        return null;
    }

    /**
     * Precalcula la presencia de una sala: intervalos con presencia y número
     * de marcas PRESENT. Permite consultar N ventanas sin recorrer la lista.
     *
     * @param list<array{value:string,at:string}> $events
     * @return array{0:list<array{0:int,1:int}>,1:list<int>,2:list<int>}
     */
    private function presenceIndex(array $events, int $toTs): array
    {
        $intervals = [];
        $marks = [];
        $start = null;
        foreach ($events as $event) {
            $ts = $this->ts($event['at']);
            if ($ts === null) {
                continue;
            }
            if ($ts > $toTs) {
                break;
            }
            if ($event['value'] === 'PRESENT') {
                $marks[] = $ts;
                if ($start === null) {
                    $start = $ts;
                }
            } elseif ($event['value'] === 'ABSENT' && $start !== null) {
                $intervals[] = [$start, $ts];
                $start = null;
            }
        }
        if ($start !== null) {
            $intervals[] = [$start, $toTs];
        }
        $prefix = [0];
        foreach ($intervals as $i => $interval) {
            $prefix[$i + 1] = $prefix[$i] + max(0, $interval[1] - $interval[0]);
        }
        return [$intervals, $marks, $prefix];
    }

    /**
     * Presencia (transiciones y segundos) en [start, end].
     *
     * @param list<array{0:int,1:int}> $intervals
     * @param list<int> $marks
     * @param list<int> $prefix
     * @return array{0:int,1:int}
     */
    private function presenceWindowFromIndex(array $intervals, array $marks, array $prefix, ?int $start, ?int $end): array
    {
        if ($start === null || $end === null || $end <= $start) {
            return [0, 0];
        }
        $count = $this->countInRange($marks, $start, $end);
        if ($intervals === []) {
            return [$count, 0];
        }
        // Primer intervalo cuyo fin cae dentro o después de la ventana.
        $lo = 0;
        $hi = count($intervals);
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($intervals[$mid][1] <= $start) {
                $lo = $mid + 1;
            } else {
                $hi = $mid;
            }
        }
        $seconds = 0;
        for ($i = $lo; $i < count($intervals); $i++) {
            [$a, $b] = $intervals[$i];
            if ($a >= $end) {
                break;
            }
            $seconds += max(0, min($b, $end) - max($a, $start));
        }
        return [$count, $seconds];
    }

    /** @param list<int> $sorted */
    private function countInRange(array $sorted, int $start, int $end): int
    {
        $lo = 0;
        $hi = count($sorted);
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($sorted[$mid] < $start) {
                $lo = $mid + 1;
            } else {
                $hi = $mid;
            }
        }
        $first = $lo;
        $hi = count($sorted);
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($sorted[$mid] <= $end) {
                $lo = $mid + 1;
            } else {
                $hi = $mid;
            }
        }
        return max(0, $lo - $first);
    }

    private function ts(string $value): ?int
    {
        $dt = new DateTimeImmutable($value, new DateTimeZone('UTC'));
        return $dt->getTimestamp();
    }

    private function nowSql(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    /** @param array<string,mixed> $params */
    private function rows(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
