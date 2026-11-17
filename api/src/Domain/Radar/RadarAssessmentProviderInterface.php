<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarAssessmentProviderInterface — F139.1.
 *
 * Entrega la evaluación vigente del radar de una sala. El motor y el worker de
 * plazos no conocen ni el dispositivo ni el fichero: piden la sala.
 */
interface RadarAssessmentProviderInterface
{
    /**
     * @return array<string,mixed>|null Assessment serializado, o null si no hay.
     */
    public function forRoom(int $roomId): ?array;
}
