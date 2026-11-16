<?php
declare(strict_types=1);

namespace App\Domain\Presence;

/**
 * PresenceEventIngestPolicy — F139.
 *
 * Decide si una trama de sensor merece una fila en `presence_events`.
 *
 * El radar publica ~0,85 mensajes/s; la mayoría son republicaciones cacheadas
 * del mismo estado (marcador DP1 idéntico) o de la distancia/iluminancia. En
 * una sala vacía eso son decenas de miles de filas al día sin información.
 *
 * Regla: se guarda una fila cuando
 *   - cambia el valor (transición),
 *   - llega un marcador DP1 nuevo (incluye el latido del sensor), o
 *   - hay una ventana de captura activa (calibración/pruebas).
 *
 * Tipo puro: sin I/O ni reloj global.
 */
final class PresenceEventIngestPolicy
{
    public const REASON_CAPTURE = 'capture_window';
    public const REASON_TRANSITION = 'transition';
    public const REASON_NEW_MARKER = 'new_marker';
    public const REASON_CACHED = 'cached_repeat';

    /**
     * @param array<string,mixed>|null $meta
     * @return array{store:bool,reason:string}
     */
    public static function decide(
        string $sensor,
        string $value,
        ?array $meta,
        ?string $lastMarker,
        ?string $lastValue,
        bool $captureActive
    ): array {
        if ($captureActive) {
            return ['store' => true, 'reason' => self::REASON_CAPTURE];
        }

        // La puerta es edge-triggered y de bajo volumen: siempre se audita.
        if ($sensor !== PresenceEvent::SENSOR_PRESENCE) {
            return ['store' => true, 'reason' => self::REASON_TRANSITION];
        }

        if ($lastValue === null || strtoupper($lastValue) !== strtoupper($value)) {
            return ['store' => true, 'reason' => self::REASON_TRANSITION];
        }

        $marker = self::presenceMarker($meta);
        if ($marker !== null && $marker !== $lastMarker) {
            return ['store' => true, 'reason' => self::REASON_NEW_MARKER];
        }

        return ['store' => false, 'reason' => self::REASON_CACHED];
    }

    /** @param array<string,mixed>|null $meta */
    public static function presenceMarker(?array $meta): ?string
    {
        if (!is_array($meta['presence_report'] ?? null)) {
            return null;
        }
        $marker = $meta['presence_report']['marker'] ?? null;
        return is_string($marker) && $marker !== '' ? $marker : null;
    }
}
