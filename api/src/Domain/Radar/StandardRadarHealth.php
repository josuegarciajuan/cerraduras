<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * StandardRadarHealth — F139.
 *
 * Vocabulario único de salud del radar, compartido por el motor y el panel.
 */
final class StandardRadarHealth
{
    public const OK = 'ok';
    public const STALE = 'stale';
    public const GAP = 'gap';
    public const UNAVAILABLE = 'unavailable';
}
