<?php
declare(strict_types=1);

namespace App\Domain\Rooms;

/**
 * RoomKpiScope — F149 / RF-584.
 *
 * Decide qué salas cuentan en los KPIs de habitaciones (total, ocupadas,
 * libres). Una sala STANDARD sin pack no tiene luz, cerradura ni sensores: sus
 * estados no son operativos y no deben inflar las métricas. Se cuentan aparte
 * como «sin dispositivos».
 *
 * El almacén y el timbrado NO se ven afectados: pueden no tener pack y siguen
 * contando como sala operativa.
 */
final class RoomKpiScope
{
    public const DEVICE_STATE_OK         = 'OK';
    public const DEVICE_STATE_NO_DEVICES = 'NO_DEVICES';

    /** ¿La sala entra en total/ocupadas/libres? */
    public static function countsInKpis(?int $packId, ?string $roomTypeCode): bool
    {
        return !self::isNoDevices($packId, $roomTypeCode);
    }

    /** Sala STANDARD sin pack → «sin dispositivos». */
    public static function isNoDevices(?int $packId, ?string $roomTypeCode): bool
    {
        $type = strtoupper(trim((string) $roomTypeCode));

        return $type === 'STANDARD' && ($packId === null || $packId === 0);
    }

    /** Estado operativo mínimo de dispositivos para el plano y la analítica. */
    public static function deviceState(?int $packId, ?string $roomTypeCode): string
    {
        return self::isNoDevices($packId, $roomTypeCode)
            ? self::DEVICE_STATE_NO_DEVICES
            : self::DEVICE_STATE_OK;
    }

    /**
     * Condición SQL equivalente a isNoDevices() para excluir esas salas.
     *
     * @param string $roomAlias alias de `rooms` en la consulta
     * @param string $typeAlias alias de `room_types` en la consulta
     */
    public static function sqlNoDevices(string $roomAlias = 'r', string $typeAlias = 'rt'): string
    {
        return sprintf(
            "(%s.`pack_id` IS NULL AND %s.`code` = 'STANDARD')",
            $roomAlias,
            $typeAlias
        );
    }
}
