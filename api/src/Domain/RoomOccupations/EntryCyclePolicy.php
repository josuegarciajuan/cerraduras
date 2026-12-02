<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

use DateTimeImmutable;
use DateTimeZone;

/**
 * F201 — reglas puras del ciclo de entrada.
 *
 * Una ocupación provisional recorre:
 *
 *   AWAITING_DOOR (credencial) → OPEN (apertura real) → CLOSED (cierre real)
 *   → CONFIRMED (el motor confirma la entrada) | EXPIRED (vence el plazo).
 *
 * El plazo no se reinicia con cada presencia: el tope de apertura es absoluto
 * desde la primera evidencia física. Así una conversación de varios minutos
 * conserva la misma ocupación, pero una puerta olvidada horas no fecha la
 * visita posterior con la apertura vieja.
 */
final class EntryCyclePolicy
{
    public const STATE_AWAITING_DOOR = 'AWAITING_DOOR';
    public const STATE_OPEN          = 'OPEN';
    public const STATE_CLOSED        = 'CLOSED';
    public const STATE_CONFIRMED     = 'CONFIRMED';
    public const STATE_EXPIRED       = 'EXPIRED';

    public const REASON_CREDENTIAL_NOT_USED = 'credential_not_used';
    public const REASON_OPEN_CYCLE_EXPIRED  = 'open_cycle_expired';
    public const REASON_CLOSED_NOT_CONFIRMED = 'entry_not_confirmed_after_close';
    public const REASON_ENTRY_TIMEOUT        = 'entry_timeout';

    /** @return array{state:string,started_at:string,deadline_at:string} */
    public static function initialForCredential(string $at, int $credentialWaitSeconds): array
    {
        return [
            'state' => self::STATE_AWAITING_DOOR,
            'started_at' => $at,
            'deadline_at' => self::plusSeconds($at, $credentialWaitSeconds),
        ];
    }

    /** @return array{state:string,started_at:string,deadline_at:string} */
    public static function initialForDoorOpen(string $at, int $openCapSeconds): array
    {
        return [
            'state' => self::STATE_OPEN,
            'started_at' => $at,
            'deadline_at' => self::plusSeconds($at, $openCapSeconds),
        ];
    }

    /**
     * Primera apertura de una credencial o nueva apertura tras un cierre.
     * Una apertura repetida no amplía el plazo: conserva el inicio más antiguo.
     *
     * @return array{state:string,started_at:string,deadline_at:string}
     */
    public static function onDoorOpen(
        string $currentState,
        ?string $currentStartedAt,
        string $at,
        int $openCapSeconds
    ): array {
        $started = $at;
        if ($currentState === self::STATE_OPEN && $currentStartedAt !== null && $currentStartedAt !== '') {
            $started = min($currentStartedAt, $at);
        }
        return [
            'state' => self::STATE_OPEN,
            'started_at' => $started,
            'deadline_at' => self::plusSeconds($started, $openCapSeconds),
        ];
    }

    /** @return array{state:string,deadline_at:string} */
    public static function onDoorClose(string $at, int $closeGuardSeconds): array
    {
        return [
            'state' => self::STATE_CLOSED,
            'deadline_at' => self::plusSeconds($at, $closeGuardSeconds),
        ];
    }

    /** @return array{state:string,deadline_at:null} */
    public static function onConfirmed(): array
    {
        return ['state' => self::STATE_CONFIRMED, 'deadline_at' => null];
    }

    public static function expirationReason(?string $state): string
    {
        return match ($state) {
            self::STATE_AWAITING_DOOR => self::REASON_CREDENTIAL_NOT_USED,
            self::STATE_OPEN          => self::REASON_OPEN_CYCLE_EXPIRED,
            self::STATE_CLOSED        => self::REASON_CLOSED_NOT_CONFIRMED,
            default                   => self::REASON_ENTRY_TIMEOUT,
        };
    }

    public static function isPendingState(?string $state): bool
    {
        return in_array($state, [
            self::STATE_AWAITING_DOOR,
            self::STATE_OPEN,
            self::STATE_CLOSED,
        ], true);
    }

    public static function plusSeconds(string $at, int $seconds): string
    {
        $dt = self::parse($at);
        if ($dt === null) {
            $dt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        }
        return $dt->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds')
            ->format('Y-m-d H:i:s.v');
    }

    public static function parse(string $at): ?DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($at, new DateTimeZone('UTC'));
        } catch (\Throwable $e) {
            return null;
        }
    }
}
