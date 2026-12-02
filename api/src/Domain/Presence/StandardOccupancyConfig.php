<?php
declare(strict_types=1);

namespace App\Domain\Presence;

/**
 * StandardOccupancyConfig — F139.
 *
 * Parámetros del motor STANDARD. Todo configurable por entorno; los valores por
 * defecto son deliberadamente conservadores (nunca vaciar por prisa).
 *
 * El motor v1 (F138) sigue siendo el comportamiento por defecto. El v2 se
 * activa por sala con `STANDARD_OCCUPANCY_V2_ROOMS` (lista de ids separada por
 * comas) para poder desplegar en oficina antes que en producción.
 */
final class StandardOccupancyConfig
{
    public const POLICY_V1 = 'v1';
    public const POLICY_V2 = 'v2';

    /** @var array<int,bool>|null */
    private static ?array $v2Rooms = null;

    public static function policyFor(int $roomId): string
    {
        if (!\App\Support\Config::getBool('STANDARD_OCCUPANCY_V2_ENABLED', true)) {
            return self::POLICY_V1;
        }
        $rooms = self::v2Rooms();
        if ($rooms === []) {
            return self::POLICY_V1;
        }
        return isset($rooms[$roomId]) ? self::POLICY_V2 : self::POLICY_V1;
    }

    /** @return array<int,bool> */
    public static function v2Rooms(): array
    {
        if (self::$v2Rooms !== null) {
            return self::$v2Rooms;
        }
        $raw = (string) (\App\Support\Config::get('STANDARD_OCCUPANCY_V2_ROOMS') ?? '');
        $out = [];
        foreach (explode(',', $raw) as $chunk) {
            $id = (int) trim($chunk);
            if ($id > 0) {
                $out[$id] = true;
            }
        }
        return self::$v2Rooms = $out;
    }

    /** Ventana de entrada: tiempo para confirmar que se entró. */
    public static function entryWindowSeconds(): int
    {
        return self::envInt('STANDARD_V2_ENTRY_WINDOW_SECONDS', 30, 5, 300);
    }

    /** F139: margen tras cerrar antes de evaluar la liberación (G). */
    public static function exitGraceSeconds(): int
    {
        return self::envInt('STANDARD_V2_EXIT_GRACE_SECONDS', 3, 0, 30);
    }

    /** F139: límite para informar «salida sin confirmar» (M), no para vaciar. */
    public static function exitUnconfirmedSeconds(): int
    {
        return self::envInt('STANDARD_V2_EXIT_UNCONFIRMED_SECONDS', 180, 30, 900);
    }

    /** F139: calma corta cuando el riesgo de que quede alguien es bajo. */
    public static function quietShortSeconds(): int
    {
        return self::envInt('STANDARD_V2_QUIET_SHORT_SECONDS', 30, 5, 300);
    }

    /** F139: calma larga cuando hubo visitas, de noche o modo degradado. */
    public static function quietLongSeconds(): int
    {
        return self::envInt('STANDARD_V2_QUIET_LONG_SECONDS', 180, 30, 1800);
    }

    /** F139: calma con sensor de puerta no fiable. */
    public static function quietDegradedSeconds(): int
    {
        return self::envInt('STANDARD_V2_QUIET_DEGRADED_SECONDS', 1200, 120, 7200);
    }

    /** F139: validez del contexto de acceso creado por una credencial. */
    public static function accessPendingSeconds(): int
    {
        return self::envInt('STANDARD_V2_ACCESS_PENDING_SECONDS', 600, 60, 3600);
    }

    /** F139: antigüedad de una puerta abierta que pasa a sospechosa. */
    public static function doorOpenSuspectSeconds(): int
    {
        return self::envInt('STANDARD_V2_DOOR_OPEN_SUSPECT_SECONDS', 10800, 600, 86400);
    }

    /**
     * F202: ausencia sostenida con la puerta abierta que permite cerrar la
     * ocupación. `0` desactiva la regla (se conserva la protección anterior).
     */
    public static function doorOpenVacancySeconds(): int
    {
        return self::envInt('STANDARD_DOOR_OPEN_VACANCY_SECONDS', 1800, 0, 86400);
    }

    /** Ventana de cortesía tras un cierre de salida. */
    public static function exitWatchSeconds(bool $night = false): int
    {
        return $night
            ? self::envInt('STANDARD_V2_EXIT_WATCH_NIGHT_SECONDS', 180, 30, 900)
            : self::envInt('STANDARD_V2_EXIT_WATCH_SECONDS', 90, 15, 600);
    }

    /** Margen tras el cierre en el que la evidencia aún es del que sale. */
    public static function closeGraceSeconds(): int
    {
        return self::envInt('STANDARD_V2_CLOSE_GRACE_SECONDS', 3, 0, 30);
    }

    /** Ventana de reversión: si hay actividad tras declarar vacío, vuelve. */
    public static function revertWindowSeconds(): int
    {
        return self::envInt('STANDARD_V2_REVERT_WINDOW_SECONDS', 300, 30, 1800);
    }

    /** Silencio necesario para salir de UNCERTAIN sin ciclo de puerta. */
    public static function uncertainResolveSeconds(): int
    {
        return self::envInt('STANDARD_V2_UNCERTAIN_RESOLVE_SECONDS', 600, 60, 3600);
    }

    /** Avisos sostenidos que convierten un fantasma en incertidumbre. */
    public static function ghostSustainSeconds(): int
    {
        return self::envInt('STANDARD_V2_GHOST_SUSTAIN_SECONDS', 20, 5, 300);
    }

    /**
     * Ventana configurada para considerar un cierre como ciclo de salida.
     * El motor usa `max(este valor, STANDARD_V2_EXIT_WATCH_SECONDS)` para que
     * una ausencia real no llegue después de descartar el ciclo.
     */
    public static function exitCycleMaxSeconds(): int
    {
        return self::envInt('STANDARD_EXIT_CYCLE_MAX_SECONDS', 30, 5, 300);
    }

    /** Hora local (0-23) desde la que la ventana de salida es nocturna. */
    public static function nightFromHour(): int
    {
        return self::envInt('STANDARD_V2_NIGHT_FROM_HOUR', 22, 0, 23);
    }

    /** Hora local (0-23) hasta la que la ventana de salida es nocturna. */
    public static function nightToHour(): int
    {
        return self::envInt('STANDARD_V2_NIGHT_TO_HOUR', 7, 0, 23);
    }

    public static function isNight(int $hour): bool
    {
        $from = self::nightFromHour();
        $to = self::nightToHour();
        if ($from === $to) {
            return false;
        }
        return $from < $to ? ($hour >= $from && $hour < $to) : ($hour >= $from || $hour < $to);
    }

    /** Solo para pruebas: olvida la lista de salas memorizada. */
    public static function reset(): void
    {
        self::$v2Rooms = null;
    }

    private static function envInt(string $key, int $default, int $min, int $max): int
    {
        $raw = \App\Support\Config::get($key);
        if ($raw === null || $raw === '' || !is_numeric($raw)) {
            return $default;
        }
        return max($min, min($max, (int) $raw));
    }
}
