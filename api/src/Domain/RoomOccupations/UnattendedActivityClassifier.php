<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

/**
 * F203 — Actividad física sin estancia.
 *
 * Clasifica una apertura de puerta que no quedó vinculada a ninguna ocupación
 * ni a una estancia activa. El objetivo no es decidir si hubo entrada, sino
 * conservar el hecho y decir si merece una revisión del operador.
 *
 * «Sin estancia» significa sin reserva/estancia activa en ese instante. Una
 * ocupación física abierta no la descarta: es contexto, no una estancia, y el
 * histórico del panel se construye con estancias.
 *
 * Reglas (puras, sin BD):
 *  - Con estancia vigente                           → no es actividad huérfana.
 *  - Repetición de un OPEN sin CLOSED intermedio    → revisar (`repeat_open`).
 *  - Apertura sin cierre en la ventana              → revisar (`no_close`).
 *  - Ciclo cerrado sin presencia                    → revisar (`no_presence`).
 *  - Ciclo cerrado con presencia muy breve (<60 s)  → revisar (`presence_brief`).
 *  - Ciclo cerrado con presencia sostenida           → informativo
 *    (`cycle_without_stay`), por ejemplo una visita sin credencial.
 */
final class UnattendedActivityClassifier
{
    public const LEVEL_INFO = 'info';
    public const LEVEL_REVIEW = 'review';

    public const REASON_REPEAT_OPEN = 'repeat_open';
    public const REASON_NO_CLOSE = 'no_close';
    public const REASON_NO_PRESENCE = 'no_presence';
    public const REASON_PRESENCE_BRIEF = 'presence_brief';
    public const REASON_CYCLE_WITHOUT_STAY = 'cycle_without_stay';
    public const REASON_CLOSED_WITH_CREDENTIAL = 'closed_with_credential';

    /** Presencia mínima para considerar el ciclo «informativo». */
    public const BRIEF_PRESENCE_SECONDS = 60;

    /**
     * @param list<array{id:int,room_id:int,room_code:?string,occurred_at:string,
     *   closed_at:?string,left_open:bool,repeated:bool,presence_count:int,
     *   presence_seconds:int,credentials:int,occupation_id:?int,stay_id:?int}> $openings
     * @return list<array<string,mixed>> solo las que no tienen estancia/ocupación
     */
    public static function classify(array $openings): array
    {
        $out = [];
        foreach ($openings as $row) {
            // Una estancia activa justifica la actividad. La ocupación física,
            // en cambio, solo se publica como contexto.
            if (($row['stay_id'] ?? null) !== null) {
                continue;
            }

            $level = self::LEVEL_INFO;
            $reason = self::REASON_CYCLE_WITHOUT_STAY;

            if (!empty($row['repeated'])) {
                $level = self::LEVEL_REVIEW;
                $reason = self::REASON_REPEAT_OPEN;
            } elseif (!empty($row['left_open'])) {
                $level = self::LEVEL_REVIEW;
                $reason = self::REASON_NO_CLOSE;
            } elseif ((int) ($row['credentials'] ?? 0) > 0) {
                $reason = self::REASON_CLOSED_WITH_CREDENTIAL;
            } elseif ((int) ($row['presence_count'] ?? 0) === 0) {
                $level = self::LEVEL_REVIEW;
                $reason = self::REASON_NO_PRESENCE;
            } elseif ((int) ($row['presence_seconds'] ?? 0) < self::BRIEF_PRESENCE_SECONDS) {
                $level = self::LEVEL_REVIEW;
                $reason = self::REASON_PRESENCE_BRIEF;
            }

            $out[] = $row + [
                'level' => $level,
                'reason' => $reason,
                'requires_review' => $level === self::LEVEL_REVIEW,
                'without_stay' => true,
            ];
        }
        return $out;
    }

    /**
     * Resumen por nivel para cabeceras y badges.
     *
     * @param list<array<string,mixed>> $classified
     * @return array{total:int,review:int,info:int,latest_at:?string}
     */
    public static function summarize(array $classified): array
    {
        $review = 0;
        $latest = null;
        foreach ($classified as $row) {
            if (($row['level'] ?? '') === self::LEVEL_REVIEW) {
                $review++;
            }
            $at = $row['occurred_at'] ?? null;
            if (is_string($at) && ($latest === null || strcmp($at, $latest) > 0)) {
                $latest = $at;
            }
        }
        return [
            'total' => count($classified),
            'review' => $review,
            'info' => count($classified) - $review,
            'latest_at' => $latest,
        ];
    }
}
