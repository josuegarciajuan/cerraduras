<?php
declare(strict_types=1);

namespace App\Domain\Presence;

use PDO;

/**
 * PresenceIngestGate — F139.
 *
 * Puerta de ingreso de tramas de sensor. Combina la decisión pura
 * (PresenceEventIngestPolicy) con dos efectos persistidos:
 *
 *   - recuerda en memoria el último marcador/valor por sala (el consumidor del
 *     spool es un proceso largo, así que evita releer la sesión en cada trama);
 *   - cuando una trama se descarta, refresca la frescura de la sesión con un
 *     UPDATE limitado en frecuencia, para que la salud del radar siga siendo
 *     real sin escribir filas.
 *
 * No decide presencia ni ocupación: eso sigue siendo del motor.
 */
final class PresenceIngestGate
{
    /** @var array<int,array{marker:?string,value:?string}> */
    private array $cache = [];

    /** @var array<int,int> */
    private array $lastRefresh = [];

    private int $refreshSeconds;

    public function __construct(
        private PDO $pdo,
        private PresenceCaptureWindow $capture,
        ?int $refreshSeconds = null
    ) {
        $raw = $refreshSeconds ?? (int) (\App\Support\Config::get('PRESENCE_FRESHNESS_REFRESH_SECONDS') ?? 5);
        $this->refreshSeconds = max(1, min(60, $raw));
    }

    /**
     * @param array<string,mixed>|null $meta
     * @return array{store:bool,reason:string}
     */
    public function decide(int $roomId, string $sensor, string $value, string $provider, ?array $meta, ?int $now = null): array
    {
        if ($provider !== PresenceEvent::PROVIDER_ZIGBEE2MQTT) {
            return ['store' => true, 'reason' => PresenceEventIngestPolicy::REASON_TRANSITION];
        }

        $capture = $this->capture->isActive($roomId, $now);
        if ($capture) {
            // Dentro de una ventana de captura se guarda todo, incluida la puerta.
            return ['store' => true, 'reason' => PresenceEventIngestPolicy::REASON_CAPTURE];
        }

        if ($sensor !== PresenceEvent::SENSOR_PRESENCE) {
            return ['store' => true, 'reason' => PresenceEventIngestPolicy::REASON_TRANSITION];
        }

        $state = $this->cache[$roomId] ?? $this->loadState($roomId);
        $decision = PresenceEventIngestPolicy::decide(
            $sensor,
            $value,
            $meta,
            $state['marker'] ?? null,
            $state['value'] ?? null,
            false
        );

        return $decision;
    }

    /** Guarda en memoria el marcador de una trama persistida. */
    public function remember(int $roomId, string $value, ?array $meta): void
    {
        $this->cache[$roomId] = [
            'marker' => PresenceEventIngestPolicy::presenceMarker($meta),
            'value' => $value,
        ];
    }

    /**
     * Refresca `last_presence_event_at` sin insertar fila, con límite de
     * frecuencia por sala y proceso.
     */
    public function refreshFreshness(int $roomId, string $occurredUtc, ?int $now = null): bool
    {
        $now ??= time();
        $last = $this->lastRefresh[$roomId] ?? 0;
        if ($now - $last < $this->refreshSeconds) {
            return false;
        }
        $this->lastRefresh[$roomId] = $now;

        $cutoff = gmdate('Y-m-d H:i:s.v', $now - $this->refreshSeconds);
        $stmt = $this->pdo->prepare(
            'UPDATE iot_sessions
                SET last_presence_event_at = :at,
                    updated_at = UTC_TIMESTAMP(3)
              WHERE room_id = :rid
                AND (last_presence_event_at IS NULL OR last_presence_event_at < :cutoff)'
        );
        $stmt->execute([':at' => $occurredUtc, ':rid' => $roomId, ':cutoff' => $cutoff]);
        return $stmt->rowCount() > 0;
    }

    /** @return array{marker:?string,value:?string} */
    private function loadState(int $roomId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT last_presence_marker, last_presence_value
               FROM iot_sessions WHERE room_id = :rid LIMIT 1'
        );
        $stmt->execute([':rid' => $roomId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $state = [
            'marker' => isset($row['last_presence_marker']) && $row['last_presence_marker'] !== ''
                ? (string) $row['last_presence_marker'] : null,
            'value' => isset($row['last_presence_value']) && $row['last_presence_value'] !== ''
                ? (string) $row['last_presence_value'] : null,
        ];
        $this->cache[$roomId] = $state;
        return $state;
    }
}
