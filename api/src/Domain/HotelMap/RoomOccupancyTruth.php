<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

/**
 * RoomOccupancyTruth — F188 / RF-660…RF-665.
 *
 * Única fuente de verdad sobre si una habitación está realmente ocupada.
 * No consulta la base de datos ni muta nada: recibe la evidencia ya cargada
 * (sesión IoT, estancia y salud del dispositivo) y devuelve un veredicto con
 * su motivo.
 *
 * Reglas de seguridad:
 *   - La ausencia de datos NUNCA se convierte en vacío.
 *   - Una última lectura PRESENT caducada se queda en UNVERIFIABLE: el motor
 *     de ocupación puede seguir protegiendo la sala, pero el plano no afirma
 *     que haya alguien dentro.
 *   - Una estancia abierta no puede contradecir un VACANT_CONFIRMED.
 *
 * El plano y el CLI de auditoría usan exactamente este veredicto.
 */
final class RoomOccupancyTruth
{
    public const VACANT_CONFIRMED = 'VACANT_CONFIRMED';
    public const OCCUPIED_CONFIRMED = 'OCCUPIED_CONFIRMED';
    public const UNVERIFIABLE = 'UNVERIFIABLE';
    public const CONTRADICTION = 'CONTRADICTION';
    public const SENSOR_STUCK = 'SENSOR_STUCK';
    public const NO_ENTRY = 'NO_ENTRY';
    public const NO_DEVICES = 'NO_DEVICES';

    /** Umbral por defecto para considerar una puerta abierta "atascada". */
    public const DEFAULT_DOOR_STUCK_SECONDS = 21600;

    /**
     * @param array{
     *   device_state?: ?string,
     *   presence_state?: ?string,
     *   presence_stale?: bool,
     *   presence_age_seconds?: ?int,
     *   door_state?: ?string,
     *   door_stale?: bool,
     *   door_age_seconds?: ?int,
     *   occupancy_state?: ?string,
     *   radar_stale?: bool,
     *   stay?: ?array{
     *     status?: ?string,
     *     entry_confirmed_at?: ?string,
     *     exit_detected_at?: ?string,
     *     first_entry_at?: ?string
     *   },
     *   door_stuck_seconds?: int
     * } $input
     * @return array{
     *   verdict:string,
     *   reason:string,
     *   fresh_presence:bool,
     *   stale:bool,
     *   open_stay:bool,
     *   guest_inside_evidence:bool
     * }
     */
    public static function evaluate(array $input): array
    {
        $deviceState = strtoupper((string) ($input['device_state'] ?? ''));
        $presenceState = strtoupper((string) ($input['presence_state'] ?? ''));
        $doorState = strtoupper((string) ($input['door_state'] ?? ''));
        $occupancyState = strtoupper((string) ($input['occupancy_state'] ?? ''));
        $presenceStale = (bool) ($input['presence_stale'] ?? true);
        $doorStale = (bool) ($input['door_stale'] ?? true);
        $presenceAge = isset($input['presence_age_seconds']) ? (int) $input['presence_age_seconds'] : null;
        $doorAge = isset($input['door_age_seconds']) ? (int) $input['door_age_seconds'] : null;
        $doorStuckSeconds = isset($input['door_stuck_seconds'])
            ? max(60, (int) $input['door_stuck_seconds'])
            : self::DEFAULT_DOOR_STUCK_SECONDS;

        $stay = is_array($input['stay'] ?? null) ? $input['stay'] : null;
        $stayStatus = strtoupper((string) ($stay['status'] ?? ''));
        $entryConfirmed = ($stay['entry_confirmed_at'] ?? null) !== null
            && (string) $stay['entry_confirmed_at'] !== '';
        $exitDetected = ($stay['exit_detected_at'] ?? null) !== null
            && (string) $stay['exit_detected_at'] !== '';
        $activeStay = $stay !== null
            && in_array($stayStatus, ['RESERVED', 'OCCUPIED', 'OVERSTAY'], true);
        $guestInsideEvidence = $activeStay && $entryConfirmed && !$exitDetected;
        $freshPresence = $presenceState === 'PRESENT' && $presenceAge !== null && !$presenceStale;

        $base = [
            'fresh_presence' => $freshPresence,
            'stale' => $presenceStale || $doorStale,
            'open_stay' => $guestInsideEvidence,
            'guest_inside_evidence' => $guestInsideEvidence,
        ];

        $out = static function (string $verdict, string $reason, array $extra = []) use ($base): array {
            return array_merge($base, ['verdict' => $verdict, 'reason' => $reason], $extra);
        };

        if ($deviceState === 'NO_DEVICES') {
            return $out(self::NO_DEVICES, 'room_without_devices');
        }

        // Puerta abierta durante demasiado tiempo: el dato no es fiable.
        if ($doorState === 'OPEN' && $doorAge !== null && $doorAge >= $doorStuckSeconds) {
            return $out(self::SENSOR_STUCK, 'door_open_too_long');
        }

        // Estancia abierta sin entrada confirmada: no es evidencia de nadie dentro.
        if ($activeStay && !$entryConfirmed && !$exitDetected) {
            return $out(self::NO_ENTRY, 'stay_without_entry_confirmation');
        }

        // Contradicción: la estancia dice dentro, la ocupación confirma vacío.
        if ($guestInsideEvidence && $occupancyState === self::VACANT_CONFIRMED) {
            return $out(self::CONTRADICTION, 'open_stay_but_vacant_confirmed');
        }

        // Ocupación confirmada con presencia fresca.
        if ($freshPresence) {
            return $out(self::OCCUPIED_CONFIRMED, 'fresh_presence');
        }

        // Ocupación confirmada por el motor y sin evidencia en contra.
        if ($occupancyState === 'OCCUPIED' && !$presenceStale) {
            return $out(self::OCCUPIED_CONFIRMED, 'occupancy_occupied');
        }

        // Vacío confirmado por el motor de ocupación.
        if ($occupancyState === self::VACANT_CONFIRMED) {
            return $out(self::VACANT_CONFIRMED, 'occupancy_vacant_confirmed');
        }

        // Salas sin motor de ocupación (flujo histórico): solo se afirma vacío
        // con ausencia fresca y puerta cerrada.
        if ($presenceState === 'ABSENT' && !$presenceStale && $doorState === 'CLOSED' && !$doorStale) {
            return $out(self::VACANT_CONFIRMED, 'fresh_absence');
        }

        // Última lectura PRESENT caducada: se protege, pero no se afirma dentro.
        if ($presenceState === 'PRESENT') {
            return $out(self::UNVERIFIABLE, 'presence_stale');
        }

        if (in_array($occupancyState, ['OCCUPANCY_UNCERTAIN', 'EXIT_VERIFY', 'ENTRY_VERIFY', 'DOOR_OPEN', 'ACCESS_PENDING'], true)) {
            return $out(self::UNVERIFIABLE, 'occupancy_' . strtolower($occupancyState));
        }

        return $out(self::UNVERIFIABLE, 'no_recent_evidence');
    }

    /** ¿El veredicto permite pintar a alguien dentro con certeza? */
    public static function isOccupied(string $verdict): bool
    {
        return $verdict === self::OCCUPIED_CONFIRMED;
    }

    /** ¿El veredicto permite afirmar que la sala está vacía? */
    public static function isVacant(string $verdict): bool
    {
        return $verdict === self::VACANT_CONFIRMED;
    }
}
