<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

use PDO;

/**
 * ZigbeePackTransferRepository — F147.
 */
final class ZigbeePackTransferRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function findById(int $id): ?ZigbeePackTransfer
    {
        $stmt = $this->pdo->prepare('SELECT * FROM zigbee_pack_transfers WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $transfer = new ZigbeePackTransfer($row);
        $transfer->devices = $this->findDevices($id);
        return $transfer;
    }

    public function findActiveByPack(int $packId): ?ZigbeePackTransfer
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM zigbee_pack_transfers
              WHERE pack_id = :pid AND status IN ('IN_PROGRESS','PARTIAL')
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':pid' => $packId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $transfer = new ZigbeePackTransfer($row);
        $transfer->devices = $this->findDevices($transfer->id);
        return $transfer;
    }

    /** @return list<ZigbeePackTransfer> */
    public function listByPack(int $packId, int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM zigbee_pack_transfers WHERE pack_id = :pid ORDER BY id DESC LIMIT ' . max(1, min(100, $limit))
        );
        $stmt->execute([':pid' => $packId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $transfer = new ZigbeePackTransfer($row);
            $transfer->devices = $this->findDevices($transfer->id);
            $out[] = $transfer;
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $fields
     */
    public function create(array $fields): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO zigbee_pack_transfers
                (pack_id, from_antenna_id, to_antenna_id, status, attempts, expected_count,
                 adopted_count, deadline_at, window_closed, created_by, notes)
             VALUES
                (:pack_id, :from_antenna_id, :to_antenna_id, :status, :attempts, :expected_count,
                 :adopted_count, :deadline_at, :window_closed, :created_by, :notes)'
        );
        $stmt->execute([
            ':pack_id'         => (int) $fields['pack_id'],
            ':from_antenna_id' => $fields['from_antenna_id'] ?? null,
            ':to_antenna_id'   => (int) $fields['to_antenna_id'],
            ':status'          => $fields['status'] ?? 'IN_PROGRESS',
            ':attempts'        => (int) ($fields['attempts'] ?? 1),
            ':expected_count'  => (int) ($fields['expected_count'] ?? 0),
            ':adopted_count'   => (int) ($fields['adopted_count'] ?? 0),
            ':deadline_at'     => $fields['deadline_at'] ?? null,
            ':window_closed'   => !empty($fields['window_closed']) ? 1 : 0,
            ':created_by'      => $fields['created_by'] ?? null,
            ':notes'           => $fields['notes'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $fields */
    public function update(int $id, array $fields): void
    {
        $allowed = [
            'status', 'attempts', 'expected_count', 'adopted_count', 'deadline_at',
            'window_closed', 'finished_at', 'created_by', 'notes',
        ];
        $sets = [];
        $params = [':id' => $id];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $fields)) {
                continue;
            }
            $sets[] = "`{$key}` = :{$key}";
            $params[":{$key}"] = $key === 'window_closed'
                ? (!empty($fields[$key]) ? 1 : 0)
                : $fields[$key];
        }
        if ($sets === []) {
            return;
        }
        $this->pdo->prepare('UPDATE zigbee_pack_transfers SET ' . implode(', ', $sets) . ' WHERE id = :id')
            ->execute($params);
    }

    public function addDevice(
        int $transferId,
        int $deviceId,
        string $ieee,
        string $kind,
        ?int $fromAntennaId,
        string $status = 'PENDING'
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO zigbee_pack_transfer_devices
                (transfer_id, device_id, ieee, kind, from_antenna_id, status)
             VALUES (:t, :d, :ieee, :kind, :from, :status)
             ON DUPLICATE KEY UPDATE from_antenna_id = VALUES(from_antenna_id)'
        );
        $stmt->execute([
            ':t'      => $transferId,
            ':d'      => $deviceId,
            ':ieee'   => strtolower($ieee),
            ':kind'   => $kind,
            ':from'   => $fromAntennaId,
            ':status' => $status,
        ]);
    }

    /** @param array<string,mixed> $fields */
    public function updateDevice(int $id, array $fields): void
    {
        $allowed = [
            'status', 'attempts', 'error_code', 'error_message', 'detected_at',
            'adopted_at', 'from_antenna_id',
        ];
        $sets = [];
        $params = [':id' => $id];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $fields)) {
                continue;
            }
            $sets[] = "`{$key}` = :{$key}";
            $params[":{$key}"] = $fields[$key];
        }
        if ($sets === []) {
            return;
        }
        $this->pdo->prepare('UPDATE zigbee_pack_transfer_devices SET ' . implode(', ', $sets) . ' WHERE id = :id')
            ->execute($params);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function findDevices(int $transferId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.*,
                    d.label, d.external_id,
                    a.id AS current_antenna_id, a.external_name AS current_antenna_name,
                    fa.external_name AS from_antenna_name
               FROM zigbee_pack_transfer_devices t
               JOIN devices d ON d.id = t.device_id
               LEFT JOIN zigbee_antennas a ON a.id = d.antenna_id
               LEFT JOIN zigbee_antennas fa ON fa.id = t.from_antenna_id
              WHERE t.transfer_id = :tid
              ORDER BY FIELD(t.kind, \'PROXIMITY\', \'PRESENCE\', \'SWITCH\'), t.id'
        );
        $stmt->execute([':tid' => $transferId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM zigbee_pack_transfers WHERE id = :id')->execute([':id' => $id]);
    }
}
