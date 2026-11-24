<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use App\Support\Errors\NotFoundException;
use App\Support\Errors\UnprocessableException;
use PDO;

/**
 * HotelCameraAssignmentService — F141, revisado en F152.
 *
 * La asignación ya no es cámara→habitación sino **cámara→hueco del plano**.
 * Sigue siendo N:M e idempotente: una cámara puede cubrir varios huecos y un
 * hueco puede tener varias cámaras. Desasignar nunca destruye historial.
 */
final class HotelCameraAssignmentService
{
    public const COVERAGES = ['direct', 'pillar', 'corridor', 'manual'];

    private PDO $pdo;
    private HotelCameraRepository $repo;
    private CameraTargetResolver $resolver;

    public function __construct(PDO $pdo, HotelCameraRepository $repo, ?CameraTargetResolver $resolver = null)
    {
        $this->pdo = $pdo;
        $this->repo = $repo;
        $this->resolver = $resolver ?? new CameraTargetResolver($pdo);
    }

    /**
     * @return array{layout_id:int,floor:int,slot_key:string,slot_code:int|null,camera_id:int,coverage:string}
     */
    public function assignSlot(
        string $layoutCode,
        int $floor,
        string $slotKey,
        int $cameraId,
        string $coverage = 'manual'
    ): array {
        $layoutId = $this->requireLayout($layoutCode);
        $slotKey = strtoupper(trim($slotKey));
        if ($floor <= 0) {
            throw new UnprocessableException('invalid_floor', 'La planta debe ser mayor que 0', ['floor' => $floor]);
        }
        if (!$this->resolver->slotExists($slotKey)) {
            throw new UnprocessableException('unknown_slot', 'La posición no existe en la plantilla', [
                'slot_key' => $slotKey,
            ]);
        }
        $coverage = strtolower(trim($coverage));
        if (!in_array($coverage, self::COVERAGES, true)) {
            throw new UnprocessableException('invalid_coverage', 'Cobertura no válida', [
                'coverage' => $coverage, 'allowed' => self::COVERAGES,
            ]);
        }
        $camera = $this->repo->findCamera($cameraId);
        if ($camera === null) {
            throw new NotFoundException('Camera not found', ['camera_id' => $cameraId]);
        }
        if ($camera['archived_at'] !== null) {
            throw new UnprocessableException('camera_archived', 'La cámara está archivada', [
                'camera_id' => $cameraId,
            ]);
        }

        $this->repo->assignSlot($layoutId, $floor, $slotKey, $cameraId, $coverage);

        return [
            'layout_id' => $layoutId,
            'floor' => $floor,
            'slot_key' => $slotKey,
            'slot_code' => $this->resolver->slotCode($floor, $slotKey),
            'camera_id' => $cameraId,
            'coverage' => $coverage,
        ];
    }

    public function unassignSlot(string $layoutCode, int $floor, string $slotKey, int $cameraId): bool
    {
        $layoutId = $this->requireLayout($layoutCode);
        return $this->repo->unassignSlot($layoutId, $floor, strtoupper(trim($slotKey)), $cameraId);
    }

    /** Hueco de la habitación, o null si la sala no está en el plano. */
    public function slotForRoom(int $roomId): ?array
    {
        return $this->resolver->slotForRoom($roomId);
    }

    private function requireLayout(string $layoutCode): int
    {
        $code = $layoutCode !== '' ? $layoutCode : $this->resolver->layoutCode();
        $stmt = $this->pdo->prepare('SELECT id FROM map_layouts WHERE code = :c LIMIT 1');
        $stmt->execute([':c' => $code]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw new NotFoundException('layout_not_found', ['layout' => $code]);
        }
        return (int) $id;
    }
}
