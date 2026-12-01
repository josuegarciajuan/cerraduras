<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

/**
 * HotelClipRange — F193.
 *
 * Semántica única de `Range` para los clips del hotel, tanto si el fichero es
 * local como si llega del almacén remoto. Se extrae para que la lógica se pueda
 * probar sin HTTP y para que las dos rutas no diverjan.
 */
final class HotelClipRange
{
    /**
     * @return array{type:string,start?:int,end?:int,length?:int}
     *         type: none | invalid | range
     */
    public static function parse(?string $header, int $size): array
    {
        $header = trim((string) $header);
        if ($header === '' || $size <= 0) {
            return ['type' => 'none'];
        }
        if (!preg_match('/^bytes=(\d*)-(\d*)$/', $header, $m)) {
            // Cualquier cosa que no sea un único rango se ignora (se sirve 200).
            return ['type' => 'none'];
        }
        $start = $m[1] === '' ? null : (int) $m[1];
        $end = $m[2] === '' ? null : (int) $m[2];

        if ($start === null && $end === null) {
            return ['type' => 'none'];
        }
        if ($start === null) {
            // Sufijo: los últimos N bytes.
            $start = max(0, $size - (int) $end);
            $end = $size - 1;
        } else {
            $end = ($end === null || $end >= $size) ? $size - 1 : (int) $end;
        }

        if ($start >= $size || $start > $end) {
            return ['type' => 'invalid'];
        }
        return [
            'type' => 'range',
            'start' => (int) $start,
            'end' => (int) $end,
            'length' => (int) ($end - $start + 1),
        ];
    }
}
