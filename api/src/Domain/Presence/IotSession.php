<?php
declare(strict_types=1);

namespace App\Domain\Presence;

/**
 * IotSession: derived state for one room, maintained in iot_sessions (one row
 * per room, updated on each sensor event).
 *
 * door_state:     OPEN | CLOSED | UNKNOWN
 * presence_state: PRESENT | ABSENT | UNKNOWN
 * last_open_at:         UTC DATETIME(3) of the most recent PROXIMITY=OPEN event.
 * last_close_at:        UTC DATETIME(3) of the most recent PROXIMITY=CLOSED event (F31).
 * last_absent_since:    UTC DATETIME(3) when presence first transitioned to ABSENT.
 * exit_evaluated_at:    UTC DATETIME(3) when the exit rule last fired.
 * last_door_event_at:      F41: occurred_at of the last applied door event (ordering).
 * last_presence_event_at:  F41: occurred_at of the last applied presence event.
 * last_door_value:         F41: last applied door value (OPEN|CLOSED).
 * last_presence_value:     F41: last applied presence value (PRESENT|ABSENT).
 * presence_pending_*:      F132: transición pendiente (PRESENT|ABSENT) y su plazo.
 * presence_outcome_json:   F132: último resultado operativo final para el panel.
 * presence_episode_*:      F133: episodio DP1 abierto y DP9 que lo acreditó.
 *
 * See design.md §4.10, §8.2 and Fase 41 §2.2.
 */
final class IotSession
{
    public const DOOR_OPEN    = 'OPEN';
    public const DOOR_CLOSED  = 'CLOSED';
    public const DOOR_UNKNOWN = 'UNKNOWN';

    public const PRESENCE_PRESENT = 'PRESENT';
    public const PRESENCE_ABSENT  = 'ABSENT';
    public const PRESENCE_UNKNOWN = 'UNKNOWN';

    public int $id;
    public int $roomId;
    public ?int $stayId;
    public string $doorState;
    public string $presenceState;
    public ?string $lastOpenAt;
    public ?string $lastCloseAt;       // F31: anchored to CLOSED event
    public ?string $lastAbsentSince;
    public ?string $exitEvaluatedAt;
    public string $updatedAt;

    // F41 ordering marks (nullable; NULL on legacy rows).
    public ?string $lastDoorEventAt;
    public ?string $lastPresenceEventAt;
    public ?string $lastDoorValue;
    public ?string $lastPresenceValue;
    // F139: ingreso selectivo y evidencia de actividad.
    public ?string $lastPresenceMarker = null;
    public ?string $lastActivityAt = null;
    // F139: contexto de acceso y última credencial aceptada.
    public ?string $accessPendingUntil = null;
    public ?string $lastAccessAt = null;

    // F132: transición pendiente y resultado operativo final.
    public ?string $presencePendingState = null;
    public ?string $presencePendingSince = null;
    public ?string $presencePendingDueAt = null;
    public ?string $presencePendingMarker = null;
    public ?string $presencePendingConfigKey = null;
    /** @var array<string,mixed>|null */
    public ?array $presenceOutcome = null;

    // F133: identidad del episodio de presencia y evidencia DP9 asociada.
    public ?string $presenceEpisodeMarker = null;
    public ?string $presenceEpisodeSession = null;
    public ?string $presenceEpisodeStartedAt = null;
    public ?string $presenceEpisodeDistanceMarker = null;

    // F137: instante UTC del apagado diferido de luz (NULL = sin plazo).
    public ?string $lightOffAt = null;

    // F181: estado y última evaluación por radar (mapa device_id → bloque).
    /** @var array<int,array<string,mixed>>|null */
    public ?array $presenceDevices = null;

    // F138: motor único de ocupación STANDARD.
    public ?string $occupancyState = null;
    /** @var array<string,mixed>|null */
    public ?array $occupancyData = null;
    public ?string $entryDeadlineAt = null;
    public ?string $vacancyDeadlineAt = null;
    public ?string $lightDesired = null;
    public ?string $lightLastResult = null;
    public ?string $radarHealth = null;
    public ?string $uncertainSince = null;

    public function __construct(
        int     $id,
        int     $roomId,
        ?int    $stayId,
        string  $doorState,
        string  $presenceState,
        ?string $lastOpenAt,
        ?string $lastCloseAt,
        ?string $lastAbsentSince,
        ?string $exitEvaluatedAt,
        string  $updatedAt,
        ?string $lastDoorEventAt = null,
        ?string $lastPresenceEventAt = null,
        ?string $lastDoorValue = null,
        ?string $lastPresenceValue = null,
        ?string $presencePendingState = null,
        ?string $presencePendingSince = null,
        ?string $presencePendingDueAt = null,
        ?string $presencePendingMarker = null,
        ?string $presencePendingConfigKey = null,
        ?array $presenceOutcome = null,
        ?string $presenceEpisodeMarker = null,
        ?string $presenceEpisodeSession = null,
        ?string $presenceEpisodeStartedAt = null,
        ?string $presenceEpisodeDistanceMarker = null,
        ?string $lightOffAt = null,
        ?string $occupancyState = null,
        ?array $occupancyData = null,
        ?string $entryDeadlineAt = null,
        ?string $vacancyDeadlineAt = null,
        ?string $lightDesired = null,
        ?string $lightLastResult = null,
        ?string $radarHealth = null,
        ?string $uncertainSince = null,
        ?string $lastPresenceMarker = null,
        ?string $lastActivityAt = null,
        ?string $accessPendingUntil = null,
        ?string $lastAccessAt = null,
        ?array $presenceDevices = null
    ) {
        $this->id                  = $id;
        $this->roomId              = $roomId;
        $this->stayId              = $stayId;
        $this->doorState           = $doorState;
        $this->presenceState       = $presenceState;
        $this->lastOpenAt          = $lastOpenAt;
        $this->lastCloseAt         = $lastCloseAt;
        $this->lastAbsentSince     = $lastAbsentSince;
        $this->exitEvaluatedAt     = $exitEvaluatedAt;
        $this->updatedAt           = $updatedAt;
        $this->lastDoorEventAt     = $lastDoorEventAt;
        $this->lastPresenceEventAt = $lastPresenceEventAt;
        $this->lastDoorValue       = $lastDoorValue;
        $this->lastPresenceValue   = $lastPresenceValue;
        $this->presencePendingState = $presencePendingState;
        $this->presencePendingSince = $presencePendingSince;
        $this->presencePendingDueAt = $presencePendingDueAt;
        $this->presencePendingMarker = $presencePendingMarker;
        $this->presencePendingConfigKey = $presencePendingConfigKey;
        $this->presenceOutcome = $presenceOutcome;
        $this->presenceEpisodeMarker = $presenceEpisodeMarker;
        $this->presenceEpisodeSession = $presenceEpisodeSession;
        $this->presenceEpisodeStartedAt = $presenceEpisodeStartedAt;
        $this->presenceEpisodeDistanceMarker = $presenceEpisodeDistanceMarker;
        $this->lightOffAt = $lightOffAt;
        $this->occupancyState = $occupancyState;
        $this->occupancyData = $occupancyData;
        $this->entryDeadlineAt = $entryDeadlineAt;
        $this->vacancyDeadlineAt = $vacancyDeadlineAt;
        $this->lightDesired = $lightDesired;
        $this->lightLastResult = $lightLastResult;
        $this->radarHealth = $radarHealth;
        $this->uncertainSince = $uncertainSince;
        $this->lastPresenceMarker = $lastPresenceMarker;
        $this->lastActivityAt = $lastActivityAt;
        $this->accessPendingUntil = $accessPendingUntil;
        $this->lastAccessAt = $lastAccessAt;
        $this->presenceDevices = $presenceDevices;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'door_state'       => $this->doorState,
            'presence_state'   => $this->presenceState,
            'last_open_at'     => $this->lastOpenAt,
            'last_close_at'    => $this->lastCloseAt,
            'last_absent_since'=> $this->lastAbsentSince,
            'last_door_event_at'     => $this->lastDoorEventAt,
            'last_presence_event_at' => $this->lastPresenceEventAt,
            'last_door_value'        => $this->lastDoorValue,
            'last_presence_value'    => $this->lastPresenceValue,
            'presence_pending_state' => $this->presencePendingState,
            'presence_pending_since' => $this->presencePendingSince,
            'presence_pending_due_at' => $this->presencePendingDueAt,
            'presence_pending_marker' => $this->presencePendingMarker,
            'presence_pending_config_key' => $this->presencePendingConfigKey,
            'presence_outcome_json' => $this->presenceOutcome,
            'presence_episode_marker' => $this->presenceEpisodeMarker,
            'presence_episode_session' => $this->presenceEpisodeSession,
            'presence_episode_started_at' => $this->presenceEpisodeStartedAt,
            'presence_episode_distance_marker' => $this->presenceEpisodeDistanceMarker,
            'light_off_at' => $this->lightOffAt,
            'occupancy_state' => $this->occupancyState,
            'occupancy' => $this->occupancyData,
            'entry_deadline_at' => $this->entryDeadlineAt,
            'vacancy_deadline_at' => $this->vacancyDeadlineAt,
            'light_desired' => $this->lightDesired,
            'light_last_result' => $this->lightLastResult,
            'radar_health' => $this->radarHealth,
            'uncertain_since' => $this->uncertainSince,
            'last_presence_marker' => $this->lastPresenceMarker,
            'last_activity_at' => $this->lastActivityAt,
            'access_pending_until' => $this->accessPendingUntil,
            'last_access_at' => $this->lastAccessAt,
            'presence_devices' => $this->presenceDevices,
        ];
    }
}
