<?php
declare(strict_types=1);

namespace App\Domain\Rooms;

use App\Support\Config;
use PDO;

/**
 * RoomAvailabilityService — F206.
 *
 * Lightweight, read-only listing of STANDARD rooms with a single availability
 * state. One local query, no components/lights/cameras, no network calls.
 */
final class RoomAvailabilityService
{
    private PDO $pdo;
    private int $presenceStaleSeconds;

    public function __construct(PDO $pdo, ?int $presenceStaleSeconds = null)
    {
        $this->pdo = $pdo;
        $this->presenceStaleSeconds = $presenceStaleSeconds
            ?? max(1, (int) (Config::getInt('PRESENCE_STALE_SECONDS', 180) ?? 180));
    }

    /**
     * @return array{generated_at:string, rooms:list<array{room_id:int, code:string, state:string}>}
     */
    public function list(): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT r.id AS room_id, r.code, r.status,
                    (SELECT s.status FROM stays s
                      WHERE s.room_id = r.id AND s.status IN ('RESERVED','OCCUPIED','OVERSTAY')
                      ORDER BY s.id DESC LIMIT 1) AS stay_status,
                    (SELECT s.entry_confirmed_at FROM stays s
                      WHERE s.room_id = r.id AND s.status IN ('RESERVED','OCCUPIED','OVERSTAY')
                      ORDER BY s.id DESC LIMIT 1) AS stay_entry_confirmed_at,
                    (SELECT COUNT(*) FROM worker_sessions ws
                      WHERE ws.room_id = r.id AND ws.exited_at IS NULL) AS workers_inside,
                    i.presence_state, i.last_presence_event_at
             FROM rooms r
             INNER JOIN room_types rt ON rt.id = r.room_type_id
             LEFT JOIN iot_sessions i ON i.room_id = r.id
             WHERE rt.code = 'STANDARD'
             ORDER BY r.code ASC"
        );
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $now = time();
        $rooms = [];
        foreach ($rows as $r) {
            $guestInside = RoomAvailabilityState::guestInside(
                isset($r['presence_state']) ? (string) $r['presence_state'] : null,
                isset($r['last_presence_event_at']) ? (string) $r['last_presence_event_at'] : null,
                isset($r['stay_entry_confirmed_at']) ? (string) $r['stay_entry_confirmed_at'] : null,
                $now,
                $this->presenceStaleSeconds
            );
            $rooms[] = [
                'room_id' => (int) $r['room_id'],
                'code' => (string) $r['code'],
                'state' => RoomAvailabilityState::classify([
                    'status' => $r['status'],
                    'stay_status' => $r['stay_status'] ?? null,
                    'guest_inside' => $guestInside,
                    'workers_inside' => (int) ($r['workers_inside'] ?? 0),
                ]),
            ];
        }

        return [
            'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'rooms' => $rooms,
        ];
    }
}
