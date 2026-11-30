<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

/**
 * F190 — auditor de episodios físicos de una ocupación.
 *
 * Una ocupación agrupa un episodio continuo de uso de la sala. Cuando el motor
 * no pudo confirmar el vacío (radar intermitente, silencio antes de la ventana
 * de ausencia, cierres repetidos…), varias visitas reales quedan fusionadas en
 * una sola fila. Este auditor detecta esos cortes a partir de la evidencia
 * física:
 *
 *   - la sala queda VACÍA cuando la puerta está CERRADA y el radar dice ABSENT;
 *   - si esa situación se mantiene `minGapSeconds` o más;
 *   - y después aparece una entrada (credencial aceptada, apertura de puerta o
 *     presencia), empieza un episodio nuevo.
 *
 * Es una clase pura: no lee ni escribe en la base de datos. El comando
 * `bin/occupation-audit.php` la alimenta con `presence_events`, `access_events`
 * y `key_access_events`.
 */
final class OccupationEpisodeAuditor
{
    public const KIND_PRESENCE_PRESENT = 'presence_present';
    public const KIND_PRESENCE_ABSENT  = 'presence_absent';
    public const KIND_DOOR_OPEN        = 'door_open';
    public const KIND_DOOR_CLOSED      = 'door_closed';
    public const KIND_ENTRY            = 'entry';

    public const CONFIDENCE_HIGH   = 'high';
    public const CONFIDENCE_MEDIUM = 'medium';

    /**
     * Una apertura de puerta tras este tiempo de vaciedad demuestra una entrada
     * nueva (nadie podía estar dentro: puerta cerrada y radar ABSENT).
     */
    public const AUTO_DOOR_MIN_GAP_SECONDS = 300;

    /**
     * @param list<array{at:string,kind:string,ref?:int|string|null}> $timeline
     * @return array{
     *   opened_at:string,
     *   ended_at:string,
     *   event_count:int,
     *   cuts:list<array<string,mixed>>,
     *   notes:list<string>
     * }
     */
    public static function audit(
        string $openedAt,
        ?string $endedAt,
        array $timeline,
        int $minGapSeconds = 180
    ): array {
        $minGapSeconds = max(30, $minGapSeconds);
        $opened = self::normalize($openedAt);
        $ended = $endedAt !== null && $endedAt !== '' ? self::normalize($endedAt) : null;

        $rows = [];
        foreach ($timeline as $item) {
            $at = self::normalize((string) ($item['at'] ?? ''));
            $kind = (string) ($item['kind'] ?? '');
            if ($at === '' || $kind === '') {
                continue;
            }
            if ($at < $opened) {
                continue;
            }
            if ($ended !== null && $at > $ended) {
                continue;
            }
            $item['at'] = $at;
            $item['kind'] = $kind;
            $rows[] = $item;
        }
        usort($rows, static function (array $a, array $b): int {
            return [$a['at'], (string) ($a['kind'] ?? '')] <=> [$b['at'], (string) ($b['kind'] ?? '')];
        });

        $presence = null;      // 'PRESENT' | 'ABSENT' | null
        $door = null;          // 'OPEN' | 'CLOSED' | null
        $seenPresence = false;
        $emptySince = null;
        $cuts = [];
        $notes = [];

        foreach ($rows as $row) {
            $at = (string) $row['at'];
            $kind = (string) $row['kind'];
            $wasEmpty = $presence === 'ABSENT' && $door === 'CLOSED';
            // La presencia debe haberse visto ANTES de este disparo: una
            // ocupación que empieza ya vacía no genera un episodio previo.
            $hadPresence = $seenPresence;

            switch ($kind) {
                case self::KIND_PRESENCE_PRESENT:
                    $presence = 'PRESENT';
                    $seenPresence = true;
                    break;
                case self::KIND_PRESENCE_ABSENT:
                    $presence = 'ABSENT';
                    break;
                case self::KIND_DOOR_OPEN:
                    $door = 'OPEN';
                    break;
                case self::KIND_DOOR_CLOSED:
                    $door = 'CLOSED';
                    break;
                case self::KIND_ENTRY:
                    // Una credencial aceptada implica que alguien entra o
                    // intenta entrar: rompe la vaciedad aunque no haya una
                    // trama de presencia inmediata.
                    $presence = 'PRESENT';
                    $seenPresence = true;
                    break;
                default:
                    continue 2;
            }

            $isEmpty = $presence === 'ABSENT' && $door === 'CLOSED';

            if (!$wasEmpty && $isEmpty) {
                $emptySince = $at;
                continue;
            }

            if ($wasEmpty && !$isEmpty && $emptySince !== null) {
                $gap = self::secondsBetween($emptySince, $at);
                $isEntryTrigger = in_array($kind, [
                    self::KIND_ENTRY,
                    self::KIND_DOOR_OPEN,
                    self::KIND_PRESENCE_PRESENT,
                ], true);
                if ($hadPresence && $isEntryTrigger && $gap >= $minGapSeconds) {
                    $cutAt = self::plusMilliseconds($at, -1);
                    if ($cutAt > $opened && ($cuts === [] || $cutAt > $cuts[count($cuts) - 1]['cut_at'])) {
                        $cuts[] = [
                            'cut_at' => $cutAt,
                            'trigger_at' => $at,
                            'trigger_kind' => $kind,
                            'gap_start' => $emptySince,
                            'gap_end' => $at,
                            'gap_seconds' => $gap,
                            // Una credencial siempre es una entrada. Una
                            // apertura de puerta lo es si la sala llevaba
                            // vacía lo suficiente. Una presencia aislada SIN
                            // puerta ni credencial es recuperación del radar,
                            // no una entrada: nunca se aplica sola.
                            'confidence' => match (true) {
                                $kind === self::KIND_ENTRY => self::CONFIDENCE_HIGH,
                                $kind === self::KIND_DOOR_OPEN
                                    && $gap >= self::AUTO_DOOR_MIN_GAP_SECONDS => self::CONFIDENCE_HIGH,
                                default => self::CONFIDENCE_MEDIUM,
                            },
                        ];
                    }
                } elseif ($hadPresence && $isEntryTrigger && $gap > 0) {
                    $notes[] = sprintf(
                        'hueco de %ds (< %ds) en %s; no se propone corte',
                        $gap,
                        $minGapSeconds,
                        $at
                    );
                }
                $emptySince = null;
            }
        }

        return [
            'opened_at' => $opened,
            'ended_at' => $ended ?? $opened,
            'event_count' => count($rows),
            'cuts' => $cuts,
            'notes' => $notes,
        ];
    }

    /**
     * Extrae únicamente las marcas de corte, listas para
     * `OccupationBackfillPlanner`.
     *
     * @param array<string,mixed> $audit
     * @return list<string>
     */
    public static function cutTimestamps(array $audit): array
    {
        $cuts = [];
        foreach (($audit['cuts'] ?? []) as $cut) {
            $cuts[] = (string) $cut['cut_at'];
        }
        return $cuts;
    }

    private static function normalize(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $formats = ['Y-m-d H:i:s.v', 'Y-m-d H:i:s.u', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s.v\Z'];
        foreach ($formats as $format) {
            $dt = \DateTimeImmutable::createFromFormat($format, $value, new \DateTimeZone('UTC'));
            if ($dt !== false) {
                return $dt->format('Y-m-d H:i:s.v');
            }
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        } catch (\Throwable $e) {
            return '';
        }
    }

    private static function secondsBetween(string $from, string $to): int
    {
        try {
            $a = new \DateTimeImmutable($from, new \DateTimeZone('UTC'));
            $b = new \DateTimeImmutable($to, new \DateTimeZone('UTC'));
            return max(0, $b->getTimestamp() - $a->getTimestamp());
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private static function plusMilliseconds(string $at, int $ms): string
    {
        try {
            $dt = new \DateTimeImmutable($at, new \DateTimeZone('UTC'));
            return $dt->modify(($ms >= 0 ? '+' : '') . $ms . ' milliseconds')
                ->format('Y-m-d H:i:s.v');
        } catch (\Throwable $e) {
            return $at;
        }
    }
}
