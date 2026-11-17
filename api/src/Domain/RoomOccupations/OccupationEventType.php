<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

/**
 * F143 — vocabulario de eventos de una ocupación física.
 */
final class OccupationEventType
{
    public const CREDENTIAL_ACCEPTED     = 'CREDENTIAL_ACCEPTED';
    public const ENTRY_CONFIRMED         = 'ENTRY_CONFIRMED';
    public const DOOR_MOVEMENT           = 'DOOR_MOVEMENT';
    public const PRESENCE_CONFIRMED      = 'PRESENCE_CONFIRMED';
    public const VACANCY_VERIFY_STARTED  = 'VACANCY_VERIFY_STARTED';
    public const VACANCY_VERIFY_CANCELLED = 'VACANCY_VERIFY_CANCELLED';
    public const VACANCY_CONFIRMED       = 'VACANCY_CONFIRMED';
    public const ENTRY_TIMEOUT           = 'ENTRY_TIMEOUT';
    public const MANUAL_CLOSE            = 'MANUAL_CLOSE';

    public const DIRECTION_ENTRY   = 'ENTRY';
    public const DIRECTION_EXIT    = 'EXIT';
    public const DIRECTION_UNKNOWN = 'UNKNOWN';

    public const SOURCE_CREDENTIAL = 'CREDENTIAL';
    public const SOURCE_DOOR       = 'DOOR';
    public const SOURCE_PRESENCE   = 'PRESENCE';
    public const SOURCE_ENGINE     = 'ENGINE';
    public const SOURCE_MANUAL     = 'MANUAL';

    public const CONFIDENCE_CONFIRMED = 'CONFIRMED';
    public const CONFIDENCE_INFERRED  = 'INFERRED';
    public const CONFIDENCE_UNKNOWN   = 'UNKNOWN';
}
