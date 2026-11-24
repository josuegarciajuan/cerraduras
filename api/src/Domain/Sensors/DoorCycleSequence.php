<?php
declare(strict_types=1);

namespace App\Domain\Sensors;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * DoorCycleSequence — F104.3.2.
 *
 * Autoridad única para analizar la secuencia de puerta de un intento.
 * El contador en vivo (`AttemptEvidence`) y el veredicto final
 * (`SensorCalibrationValidator::doorFull`) delegan aquí para que nunca puedan
 * discrepar: la UI no debe habilitar «Validar puerta» para una secuencia que el
 * servidor vaya a rechazar, ni al contrario.
 *
 * Regla de normalización (incidente HOTEL1, 2026-11-24):
 * el contacto puede republicar `CLOSED` al arrancar el intento. Esos cierres
 * anteriores al primer `OPEN` son legítimos y no cuentan como ciclo; quedan
 * documentados en `ignored_leading_closed`. Desde el primer `OPEN` la
 * alternancia es estricta: `OPEN, OPEN` o `CLOSED, CLOSED` invalidan la prueba.
 *
 * Es pura: no escribe en BD ni publica nada.
 */
final class DoorCycleSequence
{
    public const WAITING_OPEN = 'open';
    public const WAITING_CLOSE = 'close';
    public const WAITING_COMPLETE = 'complete';

    /**
     * @param list<array<string,mixed>> $events Eventos de la ventana del intento.
     * @return array{
     *   raw_sequence:list<string>,
     *   evaluated_sequence:list<string>,
     *   ignored_leading_closed:int,
     *   pairs:int,
     *   cycles:list<array{open_at:string,close_at:string}>,
     *   last_value:?string,
     *   waiting_for:string,
     *   complete:bool,
     *   alternation_ok:bool,
     *   incomplete_pair:bool,
     *   invalid_index:?int,
     *   invalid_expected:?string,
     *   invalid_actual:?string,
     *   event_count:int
     * }
     */
    public static function analyze(array $events, int $target = 3): array
    {
        $doorEvents = [];
        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }
            if (strtoupper((string) ($event['sensor'] ?? '')) !== 'PROXIMITY') {
                continue;
            }
            if (($event['applied'] ?? false) !== true) {
                continue;
            }
            $value = strtoupper((string) ($event['value'] ?? ''));
            if ($value !== 'OPEN' && $value !== 'CLOSED') {
                continue;
            }
            $doorEvents[] = $event;
        }

        usort($doorEvents, static function (array $a, array $b): int {
            $ta = self::ms($a['occurred_at'] ?? null) ?? 0;
            $tb = self::ms($b['occurred_at'] ?? null) ?? 0;
            if ($ta !== $tb) {
                return $ta <=> $tb;
            }
            return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
        });

        $raw = array_map(static fn (array $e): string => strtoupper((string) ($e['value'] ?? '')), $doorEvents);
        $lastValue = $raw === [] ? null : $raw[count($raw) - 1];

        // Solo se ignoran cierres ANTERIORES al primer OPEN.
        $firstOpen = array_search('OPEN', $raw, true);
        if ($firstOpen === false) {
            return self::result($raw, [], count($raw), [], $lastValue, $target);
        }
        $ignored = (int) $firstOpen;
        $evaluated = array_slice($raw, $ignored);
        $evaluatedEvents = array_slice($doorEvents, $ignored);

        $pairs = 0;
        $cycles = [];
        $alternationOk = true;
        $incompletePair = false;
        $invalidIndex = null;
        $invalidExpected = null;
        $invalidActual = null;
        $openAt = null;

        foreach ($evaluated as $i => $value) {
            $expected = ($i % 2 === 0) ? 'OPEN' : 'CLOSED';
            if ($value !== $expected) {
                $alternationOk = false;
                $invalidIndex = $i;
                $invalidExpected = $expected;
                $invalidActual = $value;
                break;
            }
            if ($expected === 'OPEN') {
                $openAt = (string) ($evaluatedEvents[$i]['occurred_at'] ?? '');
                continue;
            }
            $cycles[] = [
                'open_at' => $openAt ?? '',
                'close_at' => (string) ($evaluatedEvents[$i]['occurred_at'] ?? ''),
            ];
            $pairs++;
            $openAt = null;
        }

        $incompletePair = $alternationOk && count($evaluated) % 2 === 1;
        if (!$alternationOk) {
            $incompletePair = false;
        }

        return self::result(
            $raw,
            $evaluated,
            $ignored,
            $cycles,
            $lastValue,
            $target,
            $alternationOk,
            $incompletePair,
            $invalidIndex,
            $invalidExpected,
            $invalidActual,
            $pairs
        );
    }

    /**
     * @param list<string> $raw
     * @param list<string> $evaluated
     * @param list<array{open_at:string,close_at:string}> $cycles
     * @return array<string,mixed>
     */
    private static function result(
        array $raw,
        array $evaluated,
        int $ignored,
        array $cycles,
        ?string $lastValue,
        int $target,
        bool $alternationOk = true,
        bool $incompletePair = false,
        ?int $invalidIndex = null,
        ?string $invalidExpected = null,
        ?string $invalidActual = null,
        ?int $pairs = null
    ): array {
        $pairs ??= count($cycles);
        $complete = $alternationOk && !$incompletePair && $pairs >= $target;
        if (!$alternationOk) {
            // Secuencia rota: no se ofrece validar; hay que repetir los ciclos.
            $waitingFor = self::WAITING_OPEN;
        } elseif ($incompletePair) {
            $waitingFor = self::WAITING_CLOSE;
        } elseif ($complete) {
            $waitingFor = self::WAITING_COMPLETE;
        } else {
            $waitingFor = self::WAITING_OPEN;
        }

        return [
            'raw_sequence' => $raw,
            'evaluated_sequence' => $evaluated,
            'ignored_leading_closed' => $ignored,
            'pairs' => $pairs,
            'cycles' => $cycles,
            'last_value' => $lastValue,
            'waiting_for' => $waitingFor,
            'complete' => $complete,
            'alternation_ok' => $alternationOk,
            'incomplete_pair' => $incompletePair,
            'invalid_index' => $invalidIndex,
            'invalid_expected' => $invalidExpected,
            'invalid_actual' => $invalidActual,
            'event_count' => count($raw),
        ];
    }

    private static function ms(mixed $value): ?int
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        try {
            $dt = new DateTimeImmutable($value, new DateTimeZone('UTC'));
            return $dt->getTimestamp() * 1000 + intdiv((int) $dt->format('u'), 1000);
        } catch (Throwable) {
            return null;
        }
    }
}
