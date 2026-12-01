<?php
declare(strict_types=1);

namespace App\Domain\Stays;

use InvalidArgumentException;

/**
 * TestRoomPolicy — F193.
 *
 * Política única de las salas que pueden recibir estancias de un script de
 * prueba, demo o simulador. Solo la sala sintética de la regresión, cuyo código
 * empieza por `TST-`, está permitida.
 *
 * Prohibidas expresamente (mismo motivo `not_synthetic_room`):
 *   - cualquier sala real (101, 102, HOTEL1, PROTO2, …);
 *   - las salas de demostración `DEMO-*`, que el operador usa como datos de
 *     panel y no deben recibir estancias de pruebas;
 *   - las salas sintéticas históricas de otros bloques (`F38-*`, `F96-*`,
 *     `F126-*`, `F127-*`, `F128-*`).
 *
 * El runner crea y borra sus propias salas `TST-*`; cualquier otro proceso que
 * quiera escribir una estancia debe pasar por esta clase antes de tocar la BD.
 */
final class TestRoomPolicy
{
    public const REASON_NOT_SYNTHETIC = 'not_synthetic_room';

    /** Prefijo canónico de la sala sintética de la regresión. */
    public const SYNTHETIC_PREFIX = 'TST-';

    public static function isSyntheticCode(string $code): bool
    {
        return preg_match('/^' . preg_quote(self::SYNTHETIC_PREFIX, '/') . '/', trim($code)) === 1;
    }

    /**
     * Devuelve el código normalizado o lanza si la sala no es sintética.
     *
     * @throws InvalidArgumentException con el motivo `not_synthetic_room`.
     */
    public static function safeRoomCode(string $code): string
    {
        $normalized = trim($code);
        if (!self::isSyntheticCode($normalized)) {
            throw new InvalidArgumentException(
                self::REASON_NOT_SYNTHETIC . ': ' . ($normalized === '' ? '(vacío)' : $normalized)
            );
        }

        return $normalized;
    }

    /**
     * @throws InvalidArgumentException con el motivo `not_synthetic_room`.
     */
    public static function assertSafeRoom(string $code): void
    {
        self::safeRoomCode($code);
    }
}
