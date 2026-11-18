<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

use PDO;

/**
 * ZigbeeAntennaRepository — F147.
 */
final class ZigbeeAntennaRepository
{
    private const SELECT = 'SELECT a.*, s.name AS server_name
                               FROM zigbee_antennas a
                               JOIN zigbee_servers s ON s.id = a.server_id';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @return list<ZigbeeAntenna> */
    public function findAll(): array
    {
        $rows = $this->pdo->query(self::SELECT . ' ORDER BY s.name ASC, a.external_name ASC, a.id ASC')
            ->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn (array $row): ZigbeeAntenna => new ZigbeeAntenna($row), $rows);
    }

    public function findById(int $id): ?ZigbeeAntenna
    {
        $stmt = $this->pdo->prepare(self::SELECT . ' WHERE a.id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : new ZigbeeAntenna($row);
    }

    public function findByCode(string $code): ?ZigbeeAntenna
    {
        $stmt = $this->pdo->prepare(self::SELECT . ' WHERE a.code = :c LIMIT 1');
        $stmt->execute([':c' => strtolower(trim($code))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : new ZigbeeAntenna($row);
    }

    public function findByProfile(string $profile): ?ZigbeeAntenna
    {
        $stmt = $this->pdo->prepare(self::SELECT . ' WHERE a.pipeline_profile = :p LIMIT 1');
        $stmt->execute([':p' => strtolower(trim($profile))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : new ZigbeeAntenna($row);
    }

    /** @param array<string,mixed> $fields */
    public function insert(array $fields): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO zigbee_antennas
                (code, external_name, description, server_id, enabled, pipeline_profile, topic_prefix,
                 mqtt_host, mqtt_port, mqtt_username, password_file, map_file, spool_dir,
                 ingress_status_file, spool_status_file, ingress_unit, spool_unit,
                 coordinator_ieee, channel, pan_id, z2m_version, notes)
             VALUES
                (:code, :external_name, :description, :server_id, :enabled, :pipeline_profile, :topic_prefix,
                 :mqtt_host, :mqtt_port, :mqtt_username, :password_file, :map_file, :spool_dir,
                 :ingress_status_file, :spool_status_file, :ingress_unit, :spool_unit,
                 :coordinator_ieee, :channel, :pan_id, :z2m_version, :notes)'
        );
        $stmt->execute($this->params($fields));
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $fields */
    public function update(int $id, array $fields): void
    {
        $allowed = [
            'code', 'external_name', 'description', 'server_id', 'enabled', 'pipeline_profile',
            'topic_prefix', 'mqtt_host', 'mqtt_port', 'mqtt_username', 'password_file', 'map_file',
            'spool_dir', 'ingress_status_file', 'spool_status_file', 'ingress_unit', 'spool_unit',
            'coordinator_ieee', 'channel', 'pan_id', 'z2m_version', 'probe_state', 'last_probe_at',
            'last_probe_error', 'config_applied_at', 'notes',
        ];
        $sets = [];
        $params = [':id' => $id];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $fields)) {
                continue;
            }
            $sets[] = "`{$key}` = :{$key}";
            $params[":{$key}"] = $key === 'enabled' ? (!empty($fields[$key]) ? 1 : 0) : $fields[$key];
        }
        if ($sets === []) {
            return;
        }
        $stmt = $this->pdo->prepare('UPDATE zigbee_antennas SET ' . implode(', ', $sets) . ' WHERE id = :id');
        $stmt->execute($params);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM zigbee_antennas WHERE id = :id')->execute([':id' => $id]);
    }

    public function countPacks(int $id): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM device_packs WHERE antenna_id = :a OR pending_antenna_id = :p'
        );
        $stmt->execute([':a' => $id, ':p' => $id]);
        return (int) $stmt->fetchColumn();
    }

    public function countDevices(int $id): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM devices WHERE antenna_id = :id');
        $stmt->execute([':id' => $id]);
        return (int) $stmt->fetchColumn();
    }

    /** @param array<string,mixed> $fields @return array<string,mixed> */
    private function params(array $fields): array
    {
        return [
            ':code'                => $fields['code'],
            ':external_name'       => $fields['external_name'],
            ':description'         => $fields['description'] ?? null,
            ':server_id'           => (int) $fields['server_id'],
            ':enabled'             => !empty($fields['enabled']) ? 1 : 0,
            ':pipeline_profile'    => $fields['pipeline_profile'],
            ':topic_prefix'        => $fields['topic_prefix'] ?? 'zigbee2mqtt',
            ':mqtt_host'           => $fields['mqtt_host'] ?? '127.0.0.1',
            ':mqtt_port'           => (int) $fields['mqtt_port'],
            ':mqtt_username'       => $fields['mqtt_username'],
            ':password_file'       => $fields['password_file'],
            ':map_file'            => $fields['map_file'],
            ':spool_dir'           => $fields['spool_dir'],
            ':ingress_status_file' => $fields['ingress_status_file'],
            ':spool_status_file'   => $fields['spool_status_file'],
            ':ingress_unit'        => $fields['ingress_unit'],
            ':spool_unit'          => $fields['spool_unit'],
            ':coordinator_ieee'    => $fields['coordinator_ieee'] ?? null,
            ':channel'             => $fields['channel'] ?? null,
            ':pan_id'              => $fields['pan_id'] ?? null,
            ':z2m_version'         => $fields['z2m_version'] ?? null,
            ':notes'               => $fields['notes'] ?? null,
        ];
    }
}
