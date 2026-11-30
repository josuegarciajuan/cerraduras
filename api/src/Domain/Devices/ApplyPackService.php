<?php declare(strict_types=1);

namespace App\Domain\Devices;

use App\Domain\Rooms\RoomRepository;
use App\Support\Errors\ApiException;
use App\Support\Errors\ConflictException;
use PDO;

final class ApplyPackService
{
    private RoomRepository $roomRepo;
    private DeviceRepository $deviceRepo;
    private DevicePackRepository $packRepo;
    private PDO $pdo;

    public function __construct(
        DevicePackRepository $packRepo,
        DeviceRepository $deviceRepo,
        RoomRepository $roomRepo,
        PDO $pdo
    ) {
        $this->packRepo    = $packRepo;
        $this->deviceRepo  = $deviceRepo;
        $this->roomRepo    = $roomRepo;
        $this->pdo         = $pdo;
    }

    /**
     * Assigns or removes a pack on a room.
     *
     * Modes:
     *   - `replace` (legacy): si el pack está en otra sala se le quita en
     *     silencio y esa sala se resetea. Lo usan los flujos históricos
     *     (`/apply-pack`, registro de dispositivos).
     *   - `safe` (panel CRM, F186): un pack que ya pertenece a otra sala
     *     responde `409 pack_in_use` con la sala que lo ocupa. Nunca se roba.
     *
     * @param int $packId 0 to remove the pack from the room.
     */
    public function apply(int $roomId, int $packId, string $mode = 'replace'): array
    {
        $room = $this->roomRepo->findById($roomId);
        if (!$room) {
            throw new ApiException(404, 'not_found', 'Habitación no encontrada');
        }

        // Run all mutations inside a transaction so the pack assignment is
        // atomic: either the old rooms are cleared AND the new room gets the
        // pack, or nothing changes (Fase 2 — T2.3).
        $this->pdo->beginTransaction();

        try {
            // pack_id = 0 means "remove pack"
            if ($packId === 0) {
                $stmt = $this->pdo->prepare('UPDATE rooms SET pack_id = NULL WHERE id = :rid');
                $stmt->bindValue(':rid', $roomId, PDO::PARAM_INT);
                $stmt->execute();

                // RF-21: reset status to FREE + close stays if RESERVED/OCCUPIED
                $this->roomRepo->resetAfterPackRemoval($roomId);

                $this->pdo->commit();

                return [
                    'room_id'   => $roomId,
                    'pack_id'   => null,
                    'message'   => 'Pack quitado de la habitación',
                ];
            }

            $pack = $this->packRepo->findById($packId);
            if (!$pack) {
                throw new ApiException(404, 'not_found', 'Pack no encontrado');
            }

            // F186: en modo `safe` se comprueba (y bloquea) quién tiene el pack
            // dentro de la misma transacción, así dos asignaciones simultáneas
            // no pueden dejarlo en dos salas.
            $oldRooms = $this->pdo->prepare(
                'SELECT id, code, status FROM rooms WHERE pack_id = :pid AND id != :rid FOR UPDATE'
            );
            $oldRooms->execute([':pid' => $packId, ':rid' => $roomId]);
            $oldRoomIds = $oldRooms->fetchAll(PDO::FETCH_ASSOC);

            if ($mode === 'safe' && $oldRoomIds !== []) {
                $holders = array_map(
                    static fn(array $r): array => ['room_id' => (int) $r['id'], 'room_code' => (string) $r['code']],
                    $oldRoomIds
                );
                throw new ConflictException(
                    'pack_in_use',
                    'Ese pack ya está asignado a otra habitación',
                    ['pack_id' => $packId, 'rooms' => $holders, 'room_code' => $holders[0]['room_code']]
                );
            }

            // When replacing, clear the pack from any other room that currently holds it
            if ($mode === 'replace' && $oldRoomIds !== []) {
                $stmt = $this->pdo->prepare('UPDATE rooms SET pack_id = NULL WHERE pack_id = :pid AND id != :rid');
                $stmt->bindValue(':pid', $packId, PDO::PARAM_INT);
                $stmt->bindValue(':rid', $roomId, PDO::PARAM_INT);
                $stmt->execute();

                foreach ($oldRoomIds as $old) {
                    $this->roomRepo->resetAfterPackRemoval((int) $old['id']);
                }
            }

            // Set the pack on the target room
            $stmt = $this->pdo->prepare('UPDATE rooms SET pack_id = :pid WHERE id = :rid');
            $stmt->bindValue(':pid', $packId, PDO::PARAM_INT);
            $stmt->bindValue(':rid', $roomId, PDO::PARAM_INT);
            $stmt->execute();

            $this->pdo->commit();

            return [
                'room_id' => $roomId,
                'pack_id' => $packId,
                'pack_name' => $pack->name,
                'room_code' => $room->code,
                'message' => 'Pack asignado a la habitación',
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
