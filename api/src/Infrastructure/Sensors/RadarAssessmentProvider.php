<?php
declare(strict_types=1);

namespace App\Infrastructure\Sensors;

use App\Domain\Radar\RadarAssessmentProviderInterface;
use App\Domain\Radar\RadarStateStore;
use App\Domain\Radar\RadarTime;
use PDO;

/**
 * RadarAssessmentProvider — F139.1.
 *
 * Resuelve el dispositivo de presencia de la sala y devuelve la evaluación
 * vigente del `RadarStateStore`. Una sola lectura; sin escrituras ni polling.
 */
final class RadarAssessmentProvider implements RadarAssessmentProviderInterface
{
    /** @var array<int,int|null> */
    private array $deviceCache = [];

    public function __construct(
        private PDO $pdo,
        private RadarStateStore $store
    ) {
    }

    public static function make(PDO $pdo): self
    {
        return new self($pdo, new RadarStateStore(RadarStateStore::defaultDir()));
    }

    public function forRoom(int $roomId): ?array
    {
        $deviceId = $this->presenceDeviceId($roomId);
        if ($deviceId === null) {
            return null;
        }
        $nowMs = RadarTime::nowMs();
        $assessment = $this->store->assess($deviceId, $nowMs);
        // F179: el motor necesita saber cuál fue la ÚLTIMA lectura de presencia
        // del radar para no confundir «sin tramas» con «sensor averiado».
        $snapshot = $this->store->snapshot($deviceId);
        $lastPresence = $snapshot['last_presence_value'] ?? null;
        if ($assessment === null) {
            return [
                'level' => 'unknown',
                'health' => 'unavailable',
                'zone' => 'unknown',
                'presence_fraction' => 0.0,
                'reasons' => ['no_state_snapshot'],
                'revision' => 0,
                'last_frame_age_seconds' => null,
                'last_presence_value' => $lastPresence,
            ];
        }
        $out = $assessment->toArray($nowMs);
        $out['last_presence_value'] = $lastPresence;
        return $out;
    }

    public function revisionForRoom(int $roomId): int
    {
        $deviceId = $this->presenceDeviceId($roomId);
        if ($deviceId === null) {
            return 0;
        }
        $snapshot = $this->store->snapshot($deviceId);
        return (int) ($snapshot['revision'] ?? 0);
    }

    private function presenceDeviceId(int $roomId): ?int
    {
        if (array_key_exists($roomId, $this->deviceCache)) {
            return $this->deviceCache[$roomId];
        }
        $stmt = $this->pdo->prepare(
            "SELECT d.id
               FROM devices d
               JOIN rooms r ON r.pack_id = d.pack_id
              WHERE r.id = :room
                AND d.kind = 'PRESENCE'
                AND d.transport = 'ZIGBEE2MQTT'
                -- F147.1: un radar de banco (staging) no puede suplantar al
                -- radar real de la sala en la proyección de frescura.
                AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(d.meta_json, '$.staging')), 'false') <> 'true'
              ORDER BY d.id
              LIMIT 1"
        );
        $stmt->execute([':room' => $roomId]);
        $id = $stmt->fetchColumn();
        $value = $id === false || $id === null ? null : (int) $id;
        return $this->deviceCache[$roomId] = $value;
    }
}
