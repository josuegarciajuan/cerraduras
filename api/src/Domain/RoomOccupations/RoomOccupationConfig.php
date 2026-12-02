<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

use App\Support\Config;

/**
 * F201 — parámetros del ciclo físico de entrada.
 *
 * El plazo de una ocupación provisional no es un temporizador fijo: depende de
 * lo que esté haciendo la puerta. Los valores se pueden ajustar por entorno y
 * el interruptor `ROOM_OCCUPATION_CYCLE_ENABLED` permite volver al
 * comportamiento anterior sin revertir el código.
 */
final class RoomOccupationConfig
{
    public static function cycleEnabled(): bool
    {
        return Config::getBool('ROOM_OCCUPATION_CYCLE_ENABLED', true);
    }

    /**
     * Tiempo que se espera a que una credencial aceptada abra la puerta.
     * Alineado con el contexto de acceso de F139.1 (600 s por defecto).
     */
    public static function credentialWaitSeconds(): int
    {
        return self::bounded('ROOM_OCCUPATION_CREDENTIAL_WAIT_SECONDS', 600, 60, 3600);
    }

    /**
     * Tope absoluto de un ciclo con la puerta abierta. No se renueva con
     * heartbeats: una puerta olvidada deja de ser contexto válido.
     */
    public static function openCapSeconds(): int
    {
        return self::bounded('ROOM_OCCUPATION_OPEN_CAP_SECONDS', 600, 60, 7200);
    }

    /**
     * Margen tras el cierre para que el motor confirme la entrada. Debe cubrir
     * la ventana de verificación de entrada del motor (30 s por defecto) para
     * que la ocupación no desaparezca antes de la confirmación.
     */
    public static function closeGuardSeconds(): int
    {
        $base = self::bounded('ROOM_OCCUPATION_CLOSE_GUARD_SECONDS', 60, 10, 600);
        $engine = max(0, (int) (Config::getInt('STANDARD_V2_ENTRY_WINDOW_SECONDS', 30) ?? 30));
        return max($base, $engine + 10);
    }

    private static function bounded(string $key, int $default, int $min, int $max): int
    {
        $value = Config::getInt($key, null);
        if ($value === null) {
            return $default;
        }
        return max($min, min($max, $value));
    }
}
