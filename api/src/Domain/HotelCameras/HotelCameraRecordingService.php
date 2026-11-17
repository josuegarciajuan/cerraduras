<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use App\Support\Clock;
use App\Support\Config;
use PDO;
use Throwable;

/**
 * HotelCameraRecordingService — F141.
 *
 * Single entry point for the two realities that request hotel evidence:
 *
 *   - recordEntry(): an accepted credential (reservation QR, key QR, NFC card
 *     or master QR). It runs even when the lock fails afterwards.
 *   - recordExitStart()/recordExitConfirmed()/recordExitCancelled(): the
 *     STANDARD occupancy engine crossing EXIT_VERIFY.
 *
 * Everything here is best-effort: a recording failure must never block a door,
 * a credential validation or a sensor transition.
 *
 * Clips are not spawned in the request. The service materialises the event and
 * a snapshot of the cameras assigned right now (hotel_camera_event_targets);
 * the background worker performs the coalescing and the ffmpeg process.
 */
final class HotelCameraRecordingService
{
    private const STANDARD_CODE = 'STANDARD';

    public function __construct(
        private PDO $pdo,
        private HotelCameraRepository $repo
    ) {
    }

    /** Clip length in seconds after the last trigger (15 s by default). */
    public static function clipSeconds(): int
    {
        return max(3, min(120, Config::getInt('HOTEL_CAMERA_CLIP_SECONDS', 15) ?? 15));
    }

    public function roomIsStandard(int $roomId): bool
    {
        if ($roomId <= 0) {
            return false;
        }
        return $this->repo->roomTypeCode($roomId) === self::STANDARD_CODE;
    }

    /**
     * Accepted credential → ENTRY evidence.
     *
     * @param string $credentialType RESERVATION_QR|KEY_QR|NFC|MASTER_QR
     */
    public function recordEntry(int $roomId, string $credentialType, string $correlationId): void
    {
        if (!$this->roomIsStandard($roomId)) {
            return;
        }
        $cameras = $this->repo->camerasForRoom($roomId, true);
        if ($cameras === []) {
            return;
        }
        $now = Clock::nowUtc();
        $sourceKey = 'entry:' . $roomId . ':' . ($correlationId !== '' ? $correlationId : bin2hex(random_bytes(8)));
        [$eventId] = $this->repo->createEvent([
            'room_id' => $roomId,
            'event_type' => 'ENTRY',
            'event_status' => 'CONFIRMED',
            'trigger' => 'CREDENTIAL',
            'credential_type' => $credentialType,
            'correlation_id' => $correlationId !== '' ? $correlationId : null,
            'cycle_key' => null,
            'source_key' => $sourceKey,
            'occurred_at' => $now->format('Y-m-d H:i:s.v'),
        ]);
        $this->repo->addTargets($eventId, array_map(
            static fn(array $c): int => (int) $c['id'],
            $cameras
        ));
    }

    /**
     * Occupancy engine entered EXIT_VERIFY for the first time in this cycle.
     */
    public function recordExitStart(int $roomId, string $cycleKey, string $occurredAt): void
    {
        if (!$this->roomIsStandard($roomId) || $cycleKey === '') {
            return;
        }
        $cameras = $this->repo->camerasForRoom($roomId, true);
        if ($cameras === []) {
            return;
        }
        $existing = $this->repo->findExitEventByCycle($cycleKey);
        if ($existing !== null) {
            return;
        }
        [$eventId] = $this->repo->createEvent([
            'room_id' => $roomId,
            'event_type' => 'EXIT',
            'event_status' => 'ATTEMPT',
            'trigger' => 'OCCUPANCY',
            'credential_type' => null,
            'correlation_id' => null,
            'cycle_key' => $cycleKey,
            'source_key' => 'exit:' . $roomId . ':' . $cycleKey,
            'occurred_at' => $occurredAt,
        ]);
        $this->repo->addTargets($eventId, array_map(
            static fn(array $c): int => (int) $c['id'],
            $cameras
        ));
    }

    public function recordExitConfirmed(int $roomId, string $cycleKey): void
    {
        if ($cycleKey === '') {
            return;
        }
        $event = $this->repo->findExitEventByCycle($cycleKey);
        if ($event === null) {
            return;
        }
        $this->repo->confirmExitEvent((int) $event['id']);
    }

    public function recordExitCancelled(int $roomId, string $cycleKey): void
    {
        if ($cycleKey === '') {
            return;
        }
        $event = $this->repo->findExitEventByCycle($cycleKey);
        if ($event === null) {
            return;
        }
        // Se conserva como EXIT_ATTEMPT: la evidencia del intento sigue viva.
        $this->repo->closeExitEvent((int) $event['id']);
    }

    // -- safe wrappers used by credential services (never throw) --------------

    public static function entrySafe(int $roomId, string $credentialType, string $correlationId): void
    {
        try {
            $pdo = \App\Infrastructure\Db\PdoFactory::make();
            (new self($pdo, new HotelCameraRepository($pdo)))
                ->recordEntry($roomId, $credentialType, $correlationId);
        } catch (Throwable $e) {
            error_log('[hotel-cameras] entry failed: ' . $e->getMessage());
        }
    }
}
