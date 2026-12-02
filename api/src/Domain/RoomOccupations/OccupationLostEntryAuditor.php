<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

/**
 * F201 — auditor de accesos que quedaron sin la ocupación que les correspondía.
 *
 * El fallo típico: la puerta se abre, el radar detecta presencia, pero la
 * ocupación provisional caduca por un plazo fijo antes del cierre; al cerrar,
 * el motor confirma la entrada y crea una segunda ocupación. Este auditor
 * encuentra esa pareja y decide si es seguro unirla.
 *
 * Es una clase pura: no lee ni escribe en la base de datos. El repositorio le
 * entrega la evidencia ya normalizada.
 */
final class OccupationLostEntryAuditor
{
    public const CONFIDENCE_HIGH   = 'high';
    public const CONFIDENCE_MEDIUM = 'medium';
    public const CONFIDENCE_REJECT = 'reject';

    public const ACTION_MERGE  = 'merge';
    public const ACTION_REVIEW = 'review';
    public const ACTION_SKIP   = 'skip';

    /**
     * @param array{
     *   source_status:string,
     *   target_status:string,
     *   gap_seconds:int,
     *   presence_applied:bool,
     *   close_at:?string,
     *   target_opened_at:string,
     *   close_matches_target:bool,
     *   extra_open:bool,
     *   target_first_event:string
     * } $candidate
     * @return array{confidence:string,action:string,reasons:list<string>}
     */
    public static function evaluate(
        array $candidate,
        int $openCapSeconds,
        int $closeGuardSeconds
    ): array {
        $reasons = [];
        $sourceStatus = (string) ($candidate['source_status'] ?? '');
        $targetStatus = (string) ($candidate['target_status'] ?? '');
        $gap = (int) ($candidate['gap_seconds'] ?? 0);
        $presence = (bool) ($candidate['presence_applied'] ?? false);
        $closeMatches = (bool) ($candidate['close_matches_target'] ?? false);
        $extraOpen = (bool) ($candidate['extra_open'] ?? false);
        $targetFirst = (string) ($candidate['target_first_event'] ?? '');
        $maxGap = max(0, $openCapSeconds) + max(0, $closeGuardSeconds);

        if ($sourceStatus !== OccupationStatus::ENTRY_NOT_CONFIRMED) {
            $reasons[] = 'source_not_pending_entry';
        }
        if (in_array($targetStatus, [OccupationStatus::MANUALLY_CLOSED, OccupationStatus::ENTRY_NOT_CONFIRMED], true)) {
            $reasons[] = 'target_status_not_mergeable';
        }
        if ($gap < 0) {
            $reasons[] = 'target_before_source';
        } elseif ($gap > $maxGap) {
            $reasons[] = 'gap_exceeds_open_cap';
        }
        if (!$presence) {
            $reasons[] = 'no_presence_evidence';
        }
        if ($extraOpen) {
            $reasons[] = 'intervening_door_open';
        }
        if ($targetFirst === OccupationEventType::CREDENTIAL_ACCEPTED) {
            $reasons[] = 'target_has_new_credential';
        }

        if ($reasons !== []) {
            return [
                'confidence' => self::CONFIDENCE_REJECT,
                'action' => self::ACTION_SKIP,
                'reasons' => $reasons,
            ];
        }

        if ($closeMatches) {
            return [
                'confidence' => self::CONFIDENCE_HIGH,
                'action' => self::ACTION_MERGE,
                'reasons' => ['presence_seen', 'close_matches_target'],
            ];
        }

        return [
            'confidence' => self::CONFIDENCE_MEDIUM,
            'action' => self::ACTION_REVIEW,
            'reasons' => ['presence_seen', 'close_not_matched'],
        ];
    }
}
