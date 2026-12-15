<?php
declare(strict_types=1);

namespace App\Domain\Qr;

/**
 * QrWindows: pure, side-effect-free logic for the guest QR two-phase lifetime
 * (Fase 51 / Bug 4, F205).
 *
 * The guest QR has TWO consecutive windows:
 *
 *   1. ARRIVAL window (phase 1) — from issuance until the FIRST scan.
 *      Governed by the single global `QR_ARRIVAL_WINDOW_MINUTES` (default 0),
 *      common to every room. F205: `<= 0` (or absent) means UNLIMITED arrival:
 *      the QR waits to be scanned once for as long as needed. A positive value
 *      keeps the legacy finite arrival window.
 *
 *   2. USAGE window (phase 2) — from the first scan until
 *      `first_used_at + stay.duracion_minutos`. During this window the QR is
 *      MULTI-USE (re-entry) for the same stay.
 *
 * Once the usage window is exhausted the credential is invalid
 * (`qr_expired{usage}`). With a finite arrival window, exhausting it before
 * the first scan yields `qr_expired{arrival}`.
 *
 * Everything here is epoch-based and deterministic so it can be unit-tested
 * without a database, clock or HTTP layer.
 */
final class QrWindows
{
    /** Never used and still inside the arrival window (or unlimited). */
    public const STATE_OK_UNUSED = 'ok_unused';

    /** Never used and the arrival deadline has passed → qr_expired{arrival}. */
    public const STATE_EXPIRED_ARRIVAL = 'expired_arrival';

    /** Already used and still inside the stay usage window → re-entry allowed. */
    public const STATE_OK_IN_USE = 'ok_in_use';

    /** Already used and the usage deadline has passed → qr_expired{usage}. */
    public const STATE_EXPIRED_USAGE = 'expired_usage';

    /**
     * F205: sentinel `exp - iat` (10 years) used in the signed token when the
     * arrival window is unlimited. The token cannot carry an infinite exp and
     * the validity is governed by the DB credential (`valid_until`), so the
     * validator skips the token exp check while arrival is unlimited.
     */
    public const TOKEN_EXP_FALLBACK_SECONDS = 315360000;

    /**
     * Epoch at which the un-scanned QR stops being valid, or null when
     * `$arrivalMinutes <= 0` (unlimited arrival).
     */
    public static function arrivalDeadline(int $issuedAtEpoch, int $arrivalMinutes): ?int
    {
        if ($arrivalMinutes <= 0) {
            return null;
        }
        return $issuedAtEpoch + $arrivalMinutes * 60;
    }

    /** Epoch at which a first-used QR stops being valid. */
    public static function usageDeadline(int $firstUsedAtEpoch, int $duracionMinutes): int
    {
        return $firstUsedAtEpoch + $duracionMinutes * 60;
    }

    /**
     * Evaluate which phase/window the credential is in.
     *
     * @param int      $issuedAtEpoch   credential issued_at (epoch UTC)
     * @param int|null $firstUsedAtEpoch first_used_at (or consumed_at fallback); null if never used
     * @param int|null $validUntilEpoch  valid_until; when null the usage deadline is derived
     *                                   from first_used_at + duracion_minutos
     * @param int      $duracionMinutes  stay duration
     * @param int      $arrivalMinutes   global arrival window (<= 0 = unlimited)
     * @param int      $nowEpoch        current epoch UTC
     */
    public static function evaluate(
        int $issuedAtEpoch,
        ?int $firstUsedAtEpoch,
        ?int $validUntilEpoch,
        int $duracionMinutes,
        int $arrivalMinutes,
        int $nowEpoch
    ): string {
        if ($firstUsedAtEpoch === null) {
            if ($arrivalMinutes <= 0) {
                return self::STATE_OK_UNUSED;
            }
            return $nowEpoch > self::arrivalDeadline($issuedAtEpoch, $arrivalMinutes)
                ? self::STATE_EXPIRED_ARRIVAL
                : self::STATE_OK_UNUSED;
        }

        $deadline = $validUntilEpoch ?? self::usageDeadline($firstUsedAtEpoch, $duracionMinutes);
        return $nowEpoch > $deadline ? self::STATE_EXPIRED_USAGE : self::STATE_OK_IN_USE;
    }
}
