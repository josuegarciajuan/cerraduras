<?php
declare(strict_types=1);

namespace App\Infrastructure\Sensors;

use App\Domain\Radar\RadarAssessmentProviderInterface;
use App\Domain\Radar\RadarStateStore;
use App\Domain\Radar\RadarTime;
use App\Domain\Radar\RoomRadarFusion;
use PDO;

/**
 * RadarAssessmentProvider — F139.1 / F181.
 *
 * Devuelve la evaluación vigente de la sala a partir del `RadarStateStore`.
 *
 * F181: una sala STANDARD puede tener dos radares. Cada uno se evalúa con su
 * propio estado (fichero por `device_id`) y el resultado se fusiona:
 *
 *   - cualquier PRESENT ocupa;
 *   - solo dos ABSENT fiables vacían;
 *   - uno caído deja la sala en UNKNOWN.
 *
 * El bloque `devices[]` viaja de forma aditiva para el panel y el diagnóstico.
 * Con un solo radar la salida es la de siempre.
 */
final class RadarAssessmentProvider implements RadarAssessmentProviderInterface
{
    private ?RoomRadarResolver $resolver = null;

    public function __construct(
        private PDO $pdo,
        private RadarStateStore $store
    ) {
    }

    public static function make(PDO $pdo): self
    {
        return new self($pdo, new RadarStateStore(RadarStateStore::defaultDir()));
    }

    public function forRoom(int $roomId): ?array
    {
        $devices = $this->resolver()->activeForRoom($roomId);
        if ($devices === []) {
            return null;
        }
        $nowMs = RadarTime::nowMs();
        $entries = [];
        foreach ($devices as $device) {
            // F181.1: RoomRadarFusion trabaja con arrays. Normalizar aquí evita
            // que la fusión vea objetos RadarAssessment y los trate como vacíos.
            $entries[] = [
                'device_id' => (int) $device['id'],
                'label' => (string) ($device['radar_label'] ?? ($device['label'] ?? '')),
                'assessment' => $this->assessmentArrayFor((int) $device['id'], $nowMs),
            ];
        }
        $fusion = RoomRadarFusion::fuse($entries);

        $fused = [
            'level' => (string) $fusion['level'],
            'health' => (string) $fusion['health'],
            'zone' => $this->zoneFor($entries),
            'presence_fraction' => $this->presenceFractionFor($entries),
            'reasons' => $fusion['reasons'],
            'revision' => $this->revisionForEntries($entries),
            'last_frame_age_seconds' => $this->frameAgeFor($entries),
            'last_presence_value' => $this->lastPresenceFor($entries),
            // F181: contrato aditivo.
            'signal' => (string) $fusion['signal'],
            'deciding_device_id' => $fusion['deciding_device_id'],
            'devices' => RoomRadarFusion::devicesView($fusion['devices']),
            'fusion' => [
                'signal' => (string) $fusion['signal'],
                'health' => (string) $fusion['health'],
                'reasons' => $fusion['reasons'],
                'deciding_device_id' => $fusion['deciding_device_id'],
                'device_count' => count($devices),
            ],
        ];

        // Compatibilidad: con un único radar se conserva exactamente la forma
        // anterior (incluida la distancia/consistencia del propio dispositivo).
        if (count($entries) === 1) {
            $single = $entries[0]['assessment'];
            if ($single !== null) {
                $singleArray = $single instanceof \App\Domain\Radar\RadarAssessment
                    ? $single->toArray($nowMs)
                    : (array) $single;
                $fused = array_merge($singleArray, [
                    'last_presence_value' => $this->lastPresenceFor($entries),
                    'signal' => (string) $fusion['signal'],
                    'deciding_device_id' => $fusion['deciding_device_id'],
                    'devices' => RoomRadarFusion::devicesView($fusion['devices']),
                    'fusion' => [
                        'signal' => (string) $fusion['signal'],
                        'health' => (string) $fusion['health'],
                        'reasons' => $fusion['reasons'],
                        'deciding_device_id' => $fusion['deciding_device_id'],
                        'device_count' => 1,
                    ],
                ]);
            }
        }

        return $fused;
    }

    /**
     * Evaluación de un radar concreto de la sala. Devuelve null si el
     * dispositivo no pertenece a la sala.
     *
     * @return array<string,mixed>|null
     */
    public function forDevice(int $roomId, int $deviceId): ?array
    {
        if (!$this->resolver()->belongsToRoom($roomId, $deviceId)) {
            return null;
        }
        $nowMs = RadarTime::nowMs();
        $assessment = $this->assessmentFor($deviceId, $nowMs);
        if ($assessment === null) {
            return [
                'level' => 'unknown',
                'health' => 'unavailable',
                'zone' => 'unknown',
                'presence_fraction' => 0.0,
                'reasons' => ['no_state_snapshot'],
                'revision' => 0,
                'last_frame_age_seconds' => null,
                'last_presence_value' => $this->store->snapshot($deviceId)['last_presence_value'] ?? null,
            ];
        }
        $out = $assessment->toArray($nowMs);
        $out['last_presence_value'] = $this->store->snapshot($deviceId)['last_presence_value'] ?? null;
        return $out;
    }

    public function revisionForRoom(int $roomId): int
    {
        $devices = $this->resolver()->activeForRoom($roomId);
        $revision = 0;
        foreach ($devices as $device) {
            $snapshot = $this->store->snapshot((int) $device['id']);
            $revision = max($revision, (int) ($snapshot['revision'] ?? 0));
        }
        return $revision;
    }

    private function resolver(): RoomRadarResolver
    {
        return $this->resolver ??= new RoomRadarResolver($this->pdo);
    }

    /** @return \App\Domain\Radar\RadarAssessment|null */
    private function assessmentFor(int $deviceId, int $nowMs)
    {
        return $this->store->assess($deviceId, $nowMs);
    }

    /**
     * F181.1: evaluación de un radar ya normalizada a array.
     *
     * @return array<string,mixed>|null
     */
    private function assessmentArrayFor(int $deviceId, int $nowMs): ?array
    {
        $assessment = $this->store->assess($deviceId, $nowMs);
        if ($assessment === null) {
            return null;
        }
        return $assessment instanceof \App\Domain\Radar\RadarAssessment
            ? $assessment->toArray($nowMs)
            : (array) $assessment;
    }

    /** @param list<array<string,mixed>> $entries */
    private function zoneFor(array $entries): string
    {
        foreach ($entries as $entry) {
            $assessment = $entry['assessment'];
            if (is_array($assessment) && ($assessment['zone'] ?? '') !== '') {
                return (string) $assessment['zone'];
            }
        }
        return 'unknown';
    }

    /** @param list<array<string,mixed>> $entries */
    private function presenceFractionFor(array $entries): float
    {
        $max = 0.0;
        foreach ($entries as $entry) {
            $assessment = $entry['assessment'];
            if (is_array($assessment) && is_numeric($assessment['presence_fraction'] ?? null)) {
                $max = max($max, (float) $assessment['presence_fraction']);
            }
        }
        return $max;
    }

    /** @param list<array<string,mixed>> $entries */
    private function revisionForEntries(array $entries): int
    {
        $revision = 0;
        foreach ($entries as $entry) {
            $assessment = $entry['assessment'];
            if (is_array($assessment)) {
                $revision = max($revision, (int) ($assessment['revision'] ?? 0));
            }
        }
        return $revision;
    }

    /** @param list<array<string,mixed>> $entries */
    private function frameAgeFor(array $entries): ?int
    {
        $min = null;
        foreach ($entries as $entry) {
            $assessment = $entry['assessment'];
            if (!is_array($assessment)) {
                continue;
            }
            $age = $assessment['last_frame_age_seconds'] ?? null;
            if (!is_numeric($age)) {
                continue;
            }
            $age = (int) $age;
            $min = $min === null ? $age : min($min, $age);
        }
        return $min;
    }

    /**
     * Valor de presencia «crudo» de la sala para F179:
     *  - PRESENT si algún radar está en PRESENT;
     *  - ABSENT solo si TODOS lo están;
     *  - null si falta información.
     *
     * @param list<array<string,mixed>> $entries
     */
    private function lastPresenceFor(array $entries): ?string
    {
        $values = [];
        foreach ($entries as $entry) {
            $assessment = $entry['assessment'];
            if (!is_array($assessment)) {
                return null;
            }
            $value = strtoupper((string) ($assessment['last_presence_value'] ?? ''));
            if ($value === '') {
                return null;
            }
            $values[] = $value;
        }
        if ($values === []) {
            return null;
        }
        if (in_array('PRESENT', $values, true)) {
            return 'PRESENT';
        }
        return count(array_unique($values)) === 1 ? $values[0] : null;
    }
}
