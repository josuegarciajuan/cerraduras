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
 *
 * F152: «assigned right now» significa las cámaras del **hueco** que ocupa la
 * habitación en el plano (CameraTargetResolver). Una habitación sin hueco no
 * tiene cámaras y no genera evento.
 */
final class HotelCameraRecordingService
{
    private const STANDARD_CODE = 'STANDARD';

    private CameraTargetResolver $resolver;

    public function __construct(
        private PDO $pdo,
        private HotelCameraRepository $repo,
        ?CameraTargetResolver $resolver = null
    ) {
        $this->resolver = $resolver ?? new CameraTargetResolver($pdo);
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
    public function recordEntry(
        int $roomId,
        string $credentialType,
        string $correlationId,
        ?int $occupationId = null,
        ?int $occupationEventId = null
    ): void {
        if (!$this->roomIsStandard($roomId)) {
            return;
        }
        $cameras = $this->resolver->camerasForRoom($roomId, true);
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
            'occupation_id' => $occupationId,
            'occupation_event_id' => $occupationEventId,
            'source_key' => $sourceKey,
            'occurred_at' => $now->format('Y-m-d H:i:s.v'),
        ]);
        $this->repo->addTargets($eventId, array_map(
            static fn(array $c): int => (int) $c['id'],
            $cameras
        ));
        if ($occupationEventId !== null && $occupationEventId > 0) {
            try {
                (new \App\Domain\RoomOccupations\RoomOccupationService($this->pdo))
                    ->linkCameraEvent($occupationEventId, $eventId);
            } catch (\Throwable $e) {
                error_log('[hotel-cameras] link occupation entry failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * F143: movimiento de puerta sin dirección demostrable.
     */
    public function recordMovement(
        int $roomId,
        string $sourceKey,
        string $occurredAt,
        ?int $occupationId = null,
        ?int $occupationEventId = null
    ): void {
        if (!$this->roomIsStandard($roomId)) {
            return;
        }
        $cameras = $this->resolver->camerasForRoom($roomId, true);
        if ($cameras === []) {
            return;
        }
        [$eventId] = $this->repo->createEvent([
            'room_id' => $roomId,
            'event_type' => 'MOVEMENT',
            'event_status' => 'CONFIRMED',
            'trigger' => 'OCCUPANCY',
            'credential_type' => null,
            'correlation_id' => null,
            'cycle_key' => null,
            'occupation_id' => $occupationId,
            'occupation_event_id' => $occupationEventId,
            'source_key' => 'movement:' . $roomId . ':' . $sourceKey,
            'occurred_at' => $occurredAt,
        ]);
        $this->repo->addTargets($eventId, array_map(
            static fn(array $c): int => (int) $c['id'],
            $cameras
        ));
        if ($occupationEventId !== null && $occupationEventId > 0) {
            try {
                (new \App\Domain\RoomOccupations\RoomOccupationService($this->pdo))
                    ->linkCameraEvent($occupationEventId, $eventId);
            } catch (\Throwable $e) {
                error_log('[hotel-cameras] link occupation movement failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Occupancy engine entered EXIT_VERIFY for the first time in this cycle.
     */
    public function recordExitStart(
        int $roomId,
        string $cycleKey,
        string $occurredAt,
        ?int $occupationId = null,
        ?int $occupationEventId = null
    ): void {
        if (!$this->roomIsStandard($roomId) || $cycleKey === '') {
            return;
        }
        $cameras = $this->resolver->camerasForRoom($roomId, true);
        if ($cameras === []) {
            return;
        }
        $existing = $this->repo->findExitEventByCycle($cycleKey);
        if ($existing !== null) {
            if ($occupationEventId !== null && $occupationEventId > 0) {
                try {
                    (new \App\Domain\RoomOccupations\RoomOccupationService($this->pdo))
                        ->linkCameraEvent($occupationEventId, (int) $existing['id']);
                } catch (\Throwable $e) {
                    error_log('[hotel-cameras] link existing exit failed: ' . $e->getMessage());
                }
            }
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
            'occupation_id' => $occupationId,
            'occupation_event_id' => $occupationEventId,
            'source_key' => 'exit:' . $roomId . ':' . $cycleKey,
            'occurred_at' => $occurredAt,
        ]);
        $this->repo->addTargets($eventId, array_map(
            static fn(array $c): int => (int) $c['id'],
            $cameras
        ));
        if ($occupationEventId !== null && $occupationEventId > 0) {
            try {
                (new \App\Domain\RoomOccupations\RoomOccupationService($this->pdo))
                    ->linkCameraEvent($occupationEventId, $eventId);
            } catch (\Throwable $e) {
                error_log('[hotel-cameras] link occupation exit start failed: ' . $e->getMessage());
            }
        }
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

    public static function entrySafe(
        int $roomId,
        string $credentialType,
        string $correlationId,
        ?int $occupationId = null,
        ?int $occupationEventId = null
    ): void {
        try {
            $pdo = \App\Infrastructure\Db\PdoFactory::make();
            (new self($pdo, new HotelCameraRepository($pdo)))
                ->recordEntry($roomId, $credentialType, $correlationId, $occupationId, $occupationEventId);
        } catch (Throwable $e) {
            error_log('[hotel-cameras] entry failed: ' . $e->getMessage());
        }
    }

    /**
     * F143: movimiento de puerta best-effort.
     */
    public static function movementSafe(
        int $roomId,
        string $sourceKey,
        string $occurredAt,
        ?int $occupationId = null,
        ?int $occupationEventId = null
    ): void {
        try {
            $pdo = \App\Infrastructure\Db\PdoFactory::make();
            (new self($pdo, new HotelCameraRepository($pdo)))
                ->recordMovement($roomId, $sourceKey, $occurredAt, $occupationId, $occupationEventId);
        } catch (Throwable $e) {
            error_log('[hotel-cameras] movement failed: ' . $e->getMessage());
        }
    }
}
