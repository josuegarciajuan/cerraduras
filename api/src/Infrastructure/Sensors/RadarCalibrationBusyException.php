<?php
declare(strict_types=1);

namespace App\Infrastructure\Sensors;

use RuntimeException;

/**
 * RadarCalibrationBusyException — F181.1.
 *
 * Otro radar de la misma habitación tiene una calibración activa. El
 * controlador lo traduce a `409 radar_room_calibration_active` con la
 * identidad del propietario para que la UI pueda ofrecer «ir a ese radar».
 */
final class RadarCalibrationBusyException extends RuntimeException
{
    /** @var array<string,mixed> */
    private array $owner;

    /** @param array<string,mixed> $owner */
    public function __construct(array $owner)
    {
        parent::__construct('radar_room_calibration_active');
        $this->owner = $owner;
    }

    /** @return array<string,mixed> */
    public function owner(): array
    {
        return $this->owner;
    }
}
