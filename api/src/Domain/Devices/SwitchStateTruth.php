<?php
declare(strict_types=1);

namespace App\Domain\Devices;

/**
 * F197/RF-F197.1…RF-F197.3 — proyección única y veraz del estado de la luz.
 *
 * El panel publicaba `ON|OFF` como estado «actual» con cualquier reporte
 * histórico del dispositivo, aunque después se hubiera enviado una orden que
 * nunca se confirmó (HOTEL7: reporte ON del 30/11 y orden OFF del 01/12 sobre
 * un switch inalcanzable). Esta clase separa los hechos:
 *
 *   - `reported_state`  → último hecho físico del dispositivo.
 *   - `requested_state` → última orden del sistema.
 *   - `state`           → estado ACTUAL utilizable por la interfaz.
 *
 * Solo se publica `ON`/`OFF` en `state` cuando hay telemetría válida y no
 * contradicha por una orden posterior. Sin evidencia suficiente el estado es
 * `null` (desconocido) y nunca se reutiliza el reporte anterior como actual.
 *
 * Puro: no toca BD, MQTT ni red. Lo consumen el listado/detalle de
 * habitaciones, el plano, `/live`, el SSE y la respuesta de las órdenes.
 */
final class SwitchStateTruth
{
    /** Reporte posterior a la orden y coincidente con lo solicitado. */
    public const CONFIRMED = 'CONFIRMED';
    /** Reporte válido y ninguna orden posterior. */
    public const REPORTED = 'REPORTED';
    /** Orden posterior al último reporte, sin fallo declarado todavía. */
    public const PENDING = 'PENDING';
    /** Orden posterior sin confirmación y dispositivo inalcanzable. */
    public const UNREACHABLE = 'UNREACHABLE';
    /** Reporte posterior a la orden, pero contrario a lo solicitado. */
    public const CONFLICT = 'CONFLICT';
    /** Nunca hubo un reporte físico válido. */
    public const NO_DATA = 'NO_DATA';
    /** Fechas ausentes o imposibles: no se puede demostrar nada. */
    public const INVALID_TIMELINE = 'INVALID_TIMELINE';

    /**
     * @param array<string,mixed> $meta
     * @return array<string,mixed>
     */
    public static function project(array $meta): array
    {
        $reported = self::normalizeState($meta['switch_state'] ?? null);
        $reportedAt = self::stringOrNull($meta['switch_state_at'] ?? null);
        $requested = self::normalizeState($meta['last_command'] ?? null);
        $requestedAt = self::stringOrNull($meta['commanded_at'] ?? null);
        $unreachable = ($meta['switch_unreachable'] ?? false) === true;
        $lastError = isset($meta['last_error']) && $meta['last_error'] !== ''
            ? (string) $meta['last_error']
            : null;
        $lastErrorAt = self::stringOrNull($meta['last_error_at'] ?? null);

        $reportedMs = self::parseMs($reportedAt);
        $requestedMs = self::parseMs($requestedAt);

        $status = self::NO_DATA;
        $state = null;
        $reason = 'no_data';

        if ($reported === null) {
            $status = self::NO_DATA;
            $state = null;
            $reason = 'no_report';
        } elseif ($requested === null) {
            $status = self::REPORTED;
            $state = $reported;
            $reason = 'reported_only';
        } elseif ($reportedMs === null || $requestedMs === null) {
            $status = self::INVALID_TIMELINE;
            $state = null;
            $reason = 'invalid_timeline';
        } elseif ($reportedMs >= $requestedMs) {
            if ($reported === $requested) {
                $status = self::CONFIRMED;
                $state = $reported;
                $reason = 'command_confirmed';
            } else {
                $status = self::CONFLICT;
                $state = $reported;
                $reason = 'order_not_applied';
            }
        } else {
            // El reporte es anterior a la orden: la orden sigue sin evidencia.
            $errorMs = self::parseMs($lastErrorAt);
            $errorAfterOrder = $lastError !== null && $errorMs !== null && $errorMs >= $requestedMs;
            if ($unreachable || $errorAfterOrder) {
                $status = self::UNREACHABLE;
                $state = null;
                $reason = $lastError ?? 'no_state_confirmation';
            } else {
                $status = self::PENDING;
                $state = null;
                $reason = 'awaiting_confirmation';
            }
        }

        $stateConfirmed = in_array($status, [self::CONFIRMED, self::REPORTED, self::CONFLICT], true);
        $commandConfirmed = $status === self::CONFIRMED;

        return [
            'state'                => $state,
            'reported_state'       => $reported,
            'reported_at'          => $reportedAt,
            'requested_state'      => $requested,
            'requested_at'         => $requestedAt,
            'verification_status'  => $status,
            'state_confirmed'      => $stateConfirmed,
            'command_confirmed'    => $commandConfirmed,
            'pending_confirmation' => $status === self::PENDING,
            'unreachable'          => $unreachable,
            'reason'               => $reason,
            'last_error'           => $lastError,
            'last_error_at'        => $lastErrorAt,
            // Alias compatibles (F148). No expresan por sí solos el estado actual.
            'state_at'             => $reportedAt,
            'last_command'         => $requested,
            'commanded_at'         => $requestedAt,
            'confirmed'            => $stateConfirmed,
        ];
    }

    /**
     * Normaliza `ON`/`OFF` ignorando mayúsculas y espacios. Cualquier otro
     * valor (incluido `UNKNOWN`, `null`) es ausencia de información.
     */
    public static function normalizeState(mixed $raw): ?string
    {
        if (!is_string($raw)) {
            return null;
        }
        $state = strtoupper(trim($raw));
        return in_array($state, ['ON', 'OFF'], true) ? $state : null;
    }

    /**
     * Epoch en milisegundos de una marca ISO-8601 (con o sin fracción y con
     * `Z`/offset). Devuelve `null` si no se puede interpretar.
     */
    public static function parseMs(mixed $raw): ?int
    {
        if (!is_string($raw)) {
            return null;
        }
        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        // Fractional seconds: normalizamos a microsegundos para strtotime.
        if (preg_match('/^(.*T\d{2}:\d{2}:\d{2})\.(\d+)(Z|[+-]\d{2}:?\d{2})?$/', $value, $m) === 1) {
            $fraction = substr(str_pad($m[2], 6, '0'), 0, 6);
            $value = $m[1] . '.' . $fraction . ($m[3] ?? '');
        }

        $parsed = strtotime($value);
        if ($parsed === false) {
            return null;
        }

        $ms = 0;
        if (preg_match('/\.(\d{3})\d*(Z|[+-]|$)/', $raw, $mm) === 1) {
            $ms = (int) $mm[1];
        } elseif (preg_match('/\.(\d{1,2})(Z|[+-]|$)/', $raw, $mm) === 1) {
            $ms = (int) str_pad($mm[1], 3, '0');
        }

        return $parsed * 1000 + $ms;
    }

    private static function stringOrNull(mixed $raw): ?string
    {
        return is_string($raw) && trim($raw) !== '' ? $raw : null;
    }
}
