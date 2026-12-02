<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

/**
 * F199.1 — planificador del relleno del estado de puerta histórico.
 *
 * Antes de F199 las filas de puerta se guardaban como `DOOR_MOVEMENT` con
 * `direction=UNKNOWN`. La evidencia del estado físico sí estaba persistida en
 * el `presence_events` vinculado (`PROXIMITY` = `OPEN`/`CLOSED`), así que se
 * puede rellenar sin inventar nada.
 *
 * Clase pura: no toca BD. La usa `bin/occupation-door-state-backfill.php`.
 */
final class OccupationDoorStatePlanner
{
    public const FROM_TYPE = OccupationEventType::DOOR_MOVEMENT;
    public const TO_OPENED = OccupationEventType::DOOR_OPENED;
    public const TO_CLOSED = OccupationEventType::DOOR_CLOSED;

    /**
     * Tipo destino para una fila, o `null` si no hay evidencia utilizable.
     */
    public static function targetFor(?string $sensor, ?string $value): ?string
    {
        if (strtoupper((string) $sensor) !== 'PROXIMITY') {
            return null;
        }
        return match (strtoupper((string) $value)) {
            'OPEN' => self::TO_OPENED,
            'CLOSED' => self::TO_CLOSED,
            default => null,
        };
    }

    /**
     * @param list<array<string,mixed>> $rows Cada fila con `id`, `event_type`,
     *        `presence_sensor` y `presence_value`.
     * @return list<array{id:int,from:string,to:string,door_state:string}>
     */
    public static function plan(array $rows): array
    {
        $plan = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $from = strtoupper((string) ($row['event_type'] ?? ''));
            if ($id <= 0 || $from !== self::FROM_TYPE) {
                continue;
            }
            $to = self::targetFor(
                isset($row['presence_sensor']) ? (string) $row['presence_sensor'] : null,
                isset($row['presence_value']) ? (string) $row['presence_value'] : null
            );
            if ($to === null) {
                continue;
            }
            $plan[] = [
                'id' => $id,
                'from' => $from,
                'to' => $to,
                'door_state' => $to === self::TO_CLOSED ? 'CLOSED' : 'OPEN',
            ];
        }
        return $plan;
    }

    /**
     * @param list<array{to:string}> $plan
     * @return array{total:int,opened:int,closed:int}
     */
    public static function summary(array $plan): array
    {
        $opened = 0;
        $closed = 0;
        foreach ($plan as $entry) {
            if (($entry['to'] ?? '') === self::TO_CLOSED) {
                $closed++;
            } else {
                $opened++;
            }
        }
        return ['total' => count($plan), 'opened' => $opened, 'closed' => $closed];
    }
}
