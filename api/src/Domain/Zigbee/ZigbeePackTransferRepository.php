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

    /**
     * Transferencia que el panel debe retomar (F153.2): incluye las degradadas
     * y las pendientes de verificar, no solo las que siguen en curso.
     */
    public function findResumableByPack(int $packId): ?ZigbeePackTransfer
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM zigbee_pack_transfers
              WHERE pack_id = :pid
                AND status IN ('IN_PROGRESS','PARTIAL','DEGRADED','PENDING_VERIFICATION')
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

    /**
     * Transferencias que el motor debe seguir avanzando (F150).
     *
     * @return list<ZigbeePackTransfer>
     */
    public function listActive(int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM zigbee_pack_transfers
              WHERE status = 'IN_PROGRESS'
                 OR (status = 'PARTIAL' AND window_closed = 0)
              ORDER BY id ASC LIMIT " . max(1, min(50, $limit))
        );
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $transfer = new ZigbeePackTransfer($row);
            $transfer->devices = $this->findDevices($transfer->id);
            $out[] = $transfer;
        }
        return $out;
    }

    /**
     * Dispositivos adoptados con limpieza de origen pendiente (F150).
     *
     * @return list<array<string,mixed>>
     */
    public function pendingSourceCleanup(int $limit = 100): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT t.*, tr.status AS transfer_status, tr.to_antenna_id
               FROM zigbee_pack_transfer_devices t
               JOIN zigbee_pack_transfers tr ON tr.id = t.transfer_id
              WHERE t.status IN ('ADOPTED','SKIPPED')
                AND (
                      -- F153.6: esperando a que el origen vuelva. Sin tope:
                      -- no se ha intentado nada, solo se está esperando.
                      t.source_cleanup_state = 'AWAITING_SOURCE'
                      OR (
                          t.source_cleanup_state IN ('PENDING','DEFERRED','UNCONFIRMED')
                          AND (t.source_cleanup_attempts < 5
                               OR (t.source_cleanup_state = 'DEFERRED' AND t.source_cleanup_attempts < 7))
                      )
                )
                AND t.updated_at < (NOW(3) - INTERVAL 30 SECOND)
              ORDER BY t.id ASC LIMIT " . max(1, min(500, $limit))
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param array<string,mixed> $fields */
    public function addEvent(int $transferId, array $fields): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO zigbee_pack_transfer_events
                (transfer_id, device_id, event_ms, phase, level, code, message, data_json)
             VALUES (:t, :d, :ms, :phase, :level, :code, :message, :data)'
        );
        $data = $fields['data'] ?? null;
        $stmt->execute([
            ':t'       => $transferId,
            ':d'       => $fields['device_id'] ?? null,
            ':ms'      => (int) round(microtime(true) * 1000),
            ':phase'   => mb_substr((string) ($fields['phase'] ?? ''), 0, 24),
            ':level'   => in_array(($fields['level'] ?? 'info'), ['info', 'ok', 'warn', 'error'], true)
                ? (string) $fields['level'] : 'info',
            ':code'    => mb_substr((string) ($fields['code'] ?? 'event'), 0, 48),
            ':message' => mb_substr((string) ($fields['message'] ?? ''), 0, 255),
            ':data'    => $data !== null
                ? mb_substr((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 60000)
                : null,
        ]);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listEvents(int $transferId, int $limit = 200): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, device_id, event_at, event_ms, phase, level, code, message, data_json
               FROM zigbee_pack_transfer_events
              WHERE transfer_id = :t
              ORDER BY id DESC LIMIT ' . max(1, min(500, $limit))
        );
        $stmt->execute([':t' => $transferId]);
        $rows = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        foreach ($rows as &$row) {
            $row['device_id'] = $row['device_id'] !== null ? (int) $row['device_id'] : null;
            $row['event_ms'] = (int) $row['event_ms'];
            $decoded = $row['data_json'] !== null ? json_decode((string) $row['data_json'], true) : null;
            $row['data'] = is_array($decoded) ? $decoded : null;
            unset($row['data_json']);
        }
        return $rows;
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
     * Transferencias terminadas que toca reverificar (F153).
     *
     * @return list<ZigbeePackTransfer>
     */
    public function dueForRecheck(int $limit = 10): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM zigbee_pack_transfers
              WHERE status IN ('COMPLETED','DEGRADED','PENDING_VERIFICATION')
                AND recheck_at IS NOT NULL
                AND recheck_at <= NOW(3)
              ORDER BY recheck_at ASC LIMIT " . max(1, min(50, $limit))
        );
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $transfer = new ZigbeePackTransfer($row);
            $transfer->devices = $this->findDevices($transfer->id);
            $out[] = $transfer;
        }
        return $out;
    }

    /**
     * Última transferencia terminada de un pack (F153: freno de cambios seguidos).
     */
    public function lastFinishedByPack(int $packId): ?ZigbeePackTransfer
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM zigbee_pack_transfers
              WHERE pack_id = :pid AND status IN ('COMPLETED','PARTIAL','DEGRADED','FAILED','CANCELLED')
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
            'phase', 'pairing_confirmed_at', 'window_opened_at',
            'window_closed_confirmed_at', 'close_requested', 'result_json',
            'recheck_at', 'recheck_count',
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
            'phase', 'source_friendly', 'target_friendly', 'joined_at',
            'interviewed_at', 'renamed_at', 'mapped_at', 'verified_at',
            'verify_state', 'source_cleanup_state', 'source_cleanup_error',
            'source_cleanup_attempts',
            'listed_at', 'live_at', 'left_at',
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
