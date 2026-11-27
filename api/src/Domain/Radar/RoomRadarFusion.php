<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RoomRadarFusion — F181.
 *
 * Una sala STANDARD puede tener dos radares equivalentes. Cada radar se evalúa
 * por separado (alcance, autoridad DP9, consistencia y episodio son suyos) y
 * esta clase pura combina las señales en una sola decisión de sala:
 *
 *   - basta un radar en PRESENT para ocupar;
 *   - hacen falta los dos en ABSENT fiable para vaciar;
 *   - si uno está caído o sin datos, la sala queda en UNKNOWN (ni ocupa ni
 *     vacía y la luz sigue protegida).
 *
 * Con un solo radar la función devuelve exactamente la señal de ese radar, así
 * que el comportamiento actual no cambia.
 *
 * El dominio no conoce modelos ni fabricantes: solo señales y salud.
 */
final class RoomRadarFusion
{
    public const SIGNAL_PRESENT = RadarOccupancySignalResult::SIGNAL_PRESENT;
    public const SIGNAL_ABSENT = RadarOccupancySignalResult::SIGNAL_ABSENT;
    public const SIGNAL_UNKNOWN = RadarOccupancySignalResult::SIGNAL_UNKNOWN;

    public const HEALTH_OK = StandardRadarHealth::OK;
    public const HEALTH_STALE = StandardRadarHealth::STALE;
    public const HEALTH_UNAVAILABLE = StandardRadarHealth::UNAVAILABLE;

    /**
     * @param list<array{device_id?:int|string,label?:string,assessment?:array<string,mixed>|null}> $devices
     * @return array{
     *   signal:string,
     *   health:string,
     *   level:string,
     *   reasons:list<string>,
     *   deciding_device_id:int|null,
     *   devices:list<array<string,mixed>>
     * }
     */
    public static function fuse(array $devices): array
    {
        $normalized = [];
        foreach ($devices as $entry) {
            $deviceId = (int) ($entry['device_id'] ?? 0);
            if ($deviceId <= 0) {
                continue;
            }
            $assessment = is_array($entry['assessment'] ?? null) ? $entry['assessment'] : null;
            $explicitSignal = strtoupper((string) ($entry['signal'] ?? ''));
            $signal = in_array($explicitSignal, [self::SIGNAL_PRESENT, self::SIGNAL_ABSENT, self::SIGNAL_UNKNOWN], true)
                ? $explicitSignal
                : self::signalFor($assessment);
            $explicitHealth = strtolower((string) ($entry['health'] ?? ''));
            $health = $explicitHealth !== ''
                ? self::normalizeHealth($explicitHealth)
                : self::healthFor($assessment);
            $level = strtolower((string) ($assessment['level'] ?? RadarAssessment::LEVEL_UNKNOWN));
            $age = $assessment['last_frame_age_seconds'] ?? null;
            $normalized[] = [
                'device_id' => $deviceId,
                'label' => self::labelFor($deviceId, $entry['label'] ?? null),
                'signal' => $signal,
                'health' => $health,
                'level' => $level,
                'age_s' => is_numeric($age) ? (int) $age : null,
                'reasons' => is_array($assessment['reasons'] ?? null) ? array_values($assessment['reasons']) : [],
                'assessment' => $assessment,
            ];
        }

        if ($normalized === []) {
            return [
                'signal' => self::SIGNAL_UNKNOWN,
                'health' => self::HEALTH_UNAVAILABLE,
                'level' => RadarAssessment::LEVEL_UNKNOWN,
                'reasons' => ['no_devices'],
                'deciding_device_id' => null,
                'devices' => [],
            ];
        }

        $reasons = [];
        $present = [];
        $unknown = [];
        $absent = [];
        $health = self::HEALTH_OK;
        foreach ($normalized as $device) {
            if ($device['signal'] === self::SIGNAL_PRESENT) {
                $present[] = $device;
            } elseif ($device['signal'] === self::SIGNAL_ABSENT) {
                $absent[] = $device;
            } else {
                $unknown[] = $device;
            }
            $health = self::worseHealth($health, (string) $device['health']);
        }

        $level = RadarAssessment::LEVEL_UNKNOWN;
        $deciding = null;
        if ($present !== []) {
            $signal = self::SIGNAL_PRESENT;
            $reasons[] = 'any_present';
            $deciding = (int) $present[0]['device_id'];
            foreach ($present as $device) {
                if ($device['level'] === RadarAssessment::LEVEL_CONFIRMED) {
                    $level = RadarAssessment::LEVEL_CONFIRMED;
                    break;
                }
                if ($device['level'] === RadarAssessment::LEVEL_PROBABLE) {
                    $level = RadarAssessment::LEVEL_PROBABLE;
                }
            }
            if ($unknown !== []) {
                $reasons[] = 'one_unreliable';
            }
        } elseif ($absent !== [] && $unknown === []) {
            // Todos los radares presentes en la sala coinciden en ausencia y su
            // salud es fiable. Es la única vía para vaciar.
            $signal = self::SIGNAL_ABSENT;
            $reasons[] = 'all_absent';
            $level = RadarAssessment::LEVEL_NONE;
        } else {
            $signal = self::SIGNAL_UNKNOWN;
            $reasons[] = $unknown === [] ? 'no_reliable_device' : 'one_unreliable';
        }
        if ($health !== self::HEALTH_OK) {
            $reasons[] = 'radar_not_reliable';
        }

        return [
            'signal' => $signal,
            'health' => $health,
            'level' => $level,
            'reasons' => array_values(array_unique($reasons)),
            'deciding_device_id' => $deciding,
            'devices' => $normalized,
        ];
    }

    /**
     * Vista pública por dispositivo, sin la evaluación completa (para contratos
     * y paneles).
     *
     * @param list<array<string,mixed>> $devices
     * @return list<array<string,mixed>>
     */
    public static function devicesView(array $devices): array
    {
        return array_map(static function (array $device): array {
            $assessment = is_array($device['assessment'] ?? null) ? $device['assessment'] : [];
            $distance = is_array($assessment['distance_consistency'] ?? null)
                ? $assessment['distance_consistency'] : null;
            return [
                'device_id' => (int) $device['device_id'],
                'label' => (string) $device['label'],
                'signal' => (string) $device['signal'],
                'health' => (string) $device['health'],
                'level' => (string) $device['level'],
                'zone' => (string) ($assessment['zone'] ?? RadarProfile::ZONE_UNKNOWN),
                'age_s' => $device['age_s'] ?? null,
                'revision' => (int) ($assessment['revision'] ?? 0),
                'last_presence_value' => $assessment['last_presence_value'] ?? null,
                'reasons' => $device['reasons'] ?? [],
                'distance_consistency' => $distance,
            ];
        }, $devices);
    }

    /** @param array<string,mixed>|null $assessment */
    public static function signalFor(?array $assessment): string
    {
        if ($assessment === null) {
            return self::SIGNAL_UNKNOWN;
        }
        return RadarOccupancySignal::fromArray($assessment)->signal;
    }

    /** @param array<string,mixed>|null $assessment */
    public static function healthFor(?array $assessment): string
    {
        if ($assessment === null) {
            return self::HEALTH_UNAVAILABLE;
        }
        return self::normalizeHealth((string) ($assessment['health'] ?? self::HEALTH_UNAVAILABLE));
    }

    public static function normalizeHealth(string $health): string
    {
        $health = strtolower(trim($health));
        return match ($health) {
            self::HEALTH_OK => self::HEALTH_OK,
            self::HEALTH_STALE => self::HEALTH_STALE,
            default => self::HEALTH_UNAVAILABLE,
        };
    }

    private static function worseHealth(string $current, string $incoming): string
    {
        $rank = [
            self::HEALTH_OK => 0,
            self::HEALTH_STALE => 1,
            self::HEALTH_UNAVAILABLE => 2,
        ];
        $a = $rank[$current] ?? 2;
        $b = $rank[$incoming] ?? 2;
        return $b > $a ? $incoming : $current;
    }

    private static function labelFor(int $deviceId, mixed $label): string
    {
        $text = is_string($label) ? trim($label) : '';
        return $text !== '' ? $text : ('Radar ' . $deviceId);
    }
}
