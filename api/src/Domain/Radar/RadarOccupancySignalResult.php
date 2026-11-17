<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarOccupancySignalResult — F139.1.
 *
 * Lo único que el motor de ocupación puede usar como señal del radar en una
 * sala F139.1. `mappedEvent.value` queda como auditoría, no como decisión.
 */
final class RadarOccupancySignalResult
{
    public const SIGNAL_PRESENT = 'PRESENT';
    public const SIGNAL_ABSENT = 'ABSENT';
    public const SIGNAL_UNKNOWN = 'UNKNOWN';

    /** @param list<string> $reasons */
    public function __construct(
        public readonly string $signal,
        public readonly string $health,
        public readonly string $level,
        public readonly string $zone,
        public readonly int $revision,
        public readonly bool $activity,
        public readonly array $reasons = []
    ) {
    }

    public function isPresent(): bool
    {
        return $this->signal === self::SIGNAL_PRESENT;
    }

    public function isAbsent(): bool
    {
        return $this->signal === self::SIGNAL_ABSENT;
    }

    public function isUnknown(): bool
    {
        return $this->signal === self::SIGNAL_UNKNOWN;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'signal' => $this->signal,
            'health' => $this->health,
            'level' => $this->level,
            'zone' => $this->zone,
            'revision' => $this->revision,
            'activity' => $this->activity,
            'reasons' => $this->reasons,
        ];
    }
}
