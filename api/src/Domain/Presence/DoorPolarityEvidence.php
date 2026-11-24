<?php
declare(strict_types=1);

namespace App\Domain\Presence;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * DoorPolarityEvidence — F104.3 / F104.3.1.
 *
 * El operador confirma que la puerta está físicamente CERRADA antes de pulsar
 * «Comprobar polaridad». Esa confirmación es la verdad física: el último valor
 * CRUDO del contacto de ESE dispositivo define la polaridad.
 *
 * Motivo de F104.3.1 (HOTEL1, 2026-11-24): la versión anterior exigía que el
 * evento estuviera ya canonizado como `CLOSED` con la polaridad vigente. Con la
 * polaridad equivocada el reporte actual (crudo `true`, físicamente cerrada) se
 * descartaba como `OPEN` y el algoritmo retrocedía a un `CLOSED` histórico para
 * reconfirmar la polaridad errónea: inferencia circular que nunca corrige.
 *
 * Ahora se usa el reporte crudo más reciente del contacto, sin mirar cómo lo
 * canonizó la polaridad vigente:
 *   - crudo `false`/`0` ⇒ la puerta cerrada reporta `false` ⇒ polaridad normal;
 *   - crudo `true`/`1`  ⇒ la puerta cerrada reporta `true`  ⇒ polaridad invertida.
 *
 * Es pura: no escribe en BD ni publica nada.
 */
final class DoorPolarityEvidence
{
    /** El valor crudo del último reporte coincide con la puerta cerrada. */
    public const BASIS_PHYSICAL_CLOSED_RAW = 'physical_closed_raw';
    /** No hay ningún reporte crudo utilizable: no se puede verificar. */
    public const BASIS_MISSING_RAW = 'missing_raw';
    /** @deprecated Se conserva para leer corridas antiguas. */
    public const BASIS_ASSUMED = 'assumed_current';

    /**
     * @param list<array<string,mixed>> $events Eventos de PROXIMITY, preferiblemente del más reciente al más antiguo.
     * @param string|null $deviceExternalId Si se indica, solo cuenta ese dispositivo.
     * @return array{polarity:string,changed:bool,basis:string,verified:bool,raw:mixed,
     *               event_id:?int,occurred_at:?string,age_seconds:?int,device_external_id:?string}
     */
    public static function infer(array $events, string $currentPolarity, ?string $deviceExternalId = null): array
    {
        $current = self::normalizePolarity($currentPolarity);
        $expectedDevice = $deviceExternalId !== null ? strtolower(trim($deviceExternalId)) : '';

        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }
            $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
            if (isset($meta['entity']) && strtolower((string) $meta['entity']) !== 'contact') {
                continue;
            }
            if (($meta['bootstrap'] ?? false) === true) {
                continue;
            }
            $source = strtolower((string) ($meta['source'] ?? ''));
            $discard = strtolower((string) ($event['discard_reason'] ?? ''));
            if ($source === 'resync' || in_array($discard, ['bootstrap', 'resync'], true)) {
                continue;
            }
            // Un reporte de otro sensor no describe el montaje de este contacto.
            $eventDevice = strtolower(trim((string) ($meta['device_external_id'] ?? '')));
            if ($expectedDevice !== '' && $eventDevice !== '' && $eventDevice !== $expectedDevice) {
                continue;
            }
            // OJO: no se filtra por `value` ni por `meta.door_polarity`. Ese
            // filtro era precisamente la inferencia circular: el valor crudo es
            // independiente de la polaridad y es la única evidencia válida.

            $raw = $meta['zigbee_value'] ?? null;
            if ($raw === null && isset($meta['canonical_before_polarity'])) {
                // Compatibilidad con eventos antiguos que solo guardaban el
                // valor previo a aplicar la polaridad (true→OPEN, false→CLOSED).
                $raw = strtoupper((string) $meta['canonical_before_polarity']) === 'OPEN';
            }
            if ($raw === null || !is_scalar($raw)) {
                continue;
            }

            $rawClosed = self::isClosedRaw($raw);
            $polarity = $rawClosed ? DoorPolarity::NORMAL : DoorPolarity::INVERTED;
            $occurredAt = isset($event['occurred_at']) ? (string) $event['occurred_at'] : null;

            return [
                'polarity' => $polarity,
                'changed' => $polarity !== $current,
                'basis' => self::BASIS_PHYSICAL_CLOSED_RAW,
                'verified' => true,
                'raw' => $raw,
                'event_id' => isset($event['id']) ? (int) $event['id'] : null,
                'occurred_at' => $occurredAt,
                'age_seconds' => self::ageSeconds($occurredAt),
                'device_external_id' => $eventDevice !== '' ? $eventDevice : ($expectedDevice !== '' ? $expectedDevice : null),
            ];
        }

        return [
            'polarity' => $current,
            'changed' => false,
            'basis' => self::BASIS_MISSING_RAW,
            'verified' => false,
            'raw' => null,
            'event_id' => null,
            'occurred_at' => null,
            'age_seconds' => null,
            'device_external_id' => $expectedDevice !== '' ? $expectedDevice : null,
        ];
    }

    public static function isClosedRaw(mixed $raw): bool
    {
        if ($raw === false || $raw === 0) {
            return true;
        }
        $value = strtolower(trim((string) $raw));
        return in_array($value, ['false', '0', 'closed', 'off'], true);
    }

    private static function ageSeconds(?string $occurredAt): ?int
    {
        if ($occurredAt === null || trim($occurredAt) === '') {
            return null;
        }
        try {
            $at = new DateTimeImmutable($occurredAt, new DateTimeZone('UTC'));
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $age = $now->getTimestamp() - $at->getTimestamp();
            return $age >= 0 ? $age : 0;
        } catch (Throwable) {
            return null;
        }
    }

    private static function normalizePolarity(string $polarity): string
    {
        return strtolower(trim($polarity)) === DoorPolarity::INVERTED
            ? DoorPolarity::INVERTED
            : DoorPolarity::NORMAL;
    }
}
