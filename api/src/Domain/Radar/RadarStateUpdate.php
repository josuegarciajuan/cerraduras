<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarStateUpdate — F139.1.
 *
 * Resultado de aplicar una trama al estado del radar. El llamador decide con
 * `material` si merece una fila en `presence_events` y con `refreshesHealth` si
 * la recepción prueba que el sensor sigue vivo.
 */
final class RadarStateUpdate
{
    public const REASON_APPLIED = 'applied';
    public const REASON_CACHED = 'cached_frame';
    public const REASON_DUPLICATE = 'duplicate_frame';
    public const REASON_STALE = 'stale_frame';
    public const REASON_PROFILE = 'profile_changed';
    public const REASON_INVALID = 'invalid_frame';
    public const REASON_UNSUPPORTED = 'unsupported_snapshot';

    public function __construct(
        public readonly RadarAssessment $assessment,
        public readonly int $revision,
        public readonly bool $accepted,
        public readonly bool $material,
        public readonly bool $refreshesHealth,
        public readonly string $reason
    ) {
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'revision' => $this->revision,
            'accepted' => $this->accepted,
            'material' => $this->material,
            'refreshes_health' => $this->refreshesHealth,
            'reason' => $this->reason,
        ];
    }
}
