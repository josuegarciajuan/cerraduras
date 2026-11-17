<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

/**
 * F143 — resuelve el participante de una credencial aceptada.
 *
 * Regla de oro: nunca se atribuye una llave de rol a una persona concreta.
 * Si no hay identidad, el participante es la llave o el rol, no un trabajador
 * inventado.
 */
final class OccupationParticipantResolver
{
    public const TYPE_STAY        = 'STAY';
    public const TYPE_WORKER      = 'WORKER';
    public const TYPE_ACCESS_KEY  = 'ACCESS_KEY';
    public const TYPE_ROLE_KEY    = 'ROLE_KEY';
    public const TYPE_MASTER_KEY  = 'MASTER_KEY';
    public const TYPE_SENSOR_ONLY = 'SENSOR_ONLY';
    public const TYPE_UNKNOWN     = 'UNKNOWN';

    /**
     * @param array<string,mixed> $context
     * @return array{
     *   participant_key:string, participant_type:string, stay_id:?int,
     *   worker_id:?int, worker_session_id:?int, access_key_id:?int,
     *   role_id:?int, display_label:string
     * }
     */
    public static function resolve(string $credentialType, array $context = []): array
    {
        $type = strtoupper(trim($credentialType));
        $workerId = self::intOrNull($context['worker_id'] ?? null);
        $roleId = self::intOrNull($context['role_id'] ?? null);
        $keyId = self::intOrNull($context['access_key_id'] ?? null);
        $stayId = self::intOrNull($context['stay_id'] ?? null);
        $sessionId = self::intOrNull($context['worker_session_id'] ?? null);
        $workerName = self::text($context['worker_name'] ?? null);
        $roleName = self::text($context['role_name'] ?? null);
        $keyLabel = self::text($context['key_label'] ?? null);

        if ($type === 'RESERVATION_QR') {
            $stayLabel = self::text($context['stay_label'] ?? null);
            $label = $stayLabel !== null
                ? 'Huésped · ' . $stayLabel
                : ($stayId !== null ? 'Huésped · estancia #' . $stayId : 'Huésped');
            return self::build('stay:' . ($stayId ?? 'unknown'), self::TYPE_STAY, $label, [
                'stay_id' => $stayId,
                'worker_session_id' => $sessionId,
            ]);
        }

        if ($type === 'MASTER_QR') {
            if ($workerId !== null) {
                return self::build('worker:' . $workerId, self::TYPE_WORKER,
                    $workerName ?? ('Trabajador #' . $workerId), [
                        'worker_id' => $workerId,
                        'worker_session_id' => $sessionId,
                    ]);
            }
            return self::build('master:unknown', self::TYPE_MASTER_KEY, 'QR maestro', [
                'worker_session_id' => $sessionId,
            ]);
        }

        // KEY_QR / NFC
        if ($workerId !== null) {
            return self::build('worker:' . $workerId, self::TYPE_WORKER,
                $workerName ?? ('Trabajador #' . $workerId), [
                    'worker_id' => $workerId,
                    'worker_session_id' => $sessionId,
                    'access_key_id' => $keyId,
                    'role_id' => $roleId,
                ]);
        }
        if ($roleId !== null) {
            return self::build('role:' . $roleId, self::TYPE_ROLE_KEY,
                'Llave de rol' . ($roleName !== null ? ': ' . $roleName : ''),
                ['role_id' => $roleId, 'access_key_id' => $keyId]);
        }
        if ($keyId !== null) {
            return self::build('key:' . $keyId, self::TYPE_ACCESS_KEY,
                $keyLabel !== null ? ('Llave · ' . $keyLabel) : ('Llave #' . $keyId),
                ['access_key_id' => $keyId]);
        }

        return self::build('credential:' . $type, self::TYPE_UNKNOWN, 'Credencial ' . $type, []);
    }

    /**
     * Ocupación iniciada solo por sensores (puerta/presencia).
     *
     * @return array<string,mixed>
     */
    public static function sensorOnly(): array
    {
        return self::build('sensor', self::TYPE_SENSOR_ONLY, 'Sensores', []);
    }

    /** @param array<string,mixed> $extra @return array<string,mixed> */
    private static function build(string $key, string $type, string $label, array $extra): array
    {
        return array_merge([
            'participant_key' => substr($key, 0, 191),
            'participant_type' => $type,
            'stay_id' => null,
            'worker_id' => null,
            'worker_session_id' => null,
            'access_key_id' => null,
            'role_id' => null,
            'display_label' => substr($label, 0, 191),
        ], $extra);
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        $int = (int) $value;
        return $int > 0 ? $int : null;
    }

    private static function text(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
