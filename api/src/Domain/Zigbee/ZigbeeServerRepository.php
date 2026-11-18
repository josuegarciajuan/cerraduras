<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

use PDO;

/**
 * ZigbeeServerRepository — F147.
 */
final class ZigbeeServerRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @return list<ZigbeeServer> */
    public function findAll(): array
    {
        $sql = 'SELECT s.*, (SELECT COUNT(*) FROM zigbee_antennas a WHERE a.server_id = s.id) AS antenna_count
                  FROM zigbee_servers s
                 ORDER BY s.name ASC, s.id ASC';
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn (array $row): ZigbeeServer => new ZigbeeServer($row), $rows);
    }

    public function findById(int $id): ?ZigbeeServer
    {
        $stmt = $this->pdo->prepare('SELECT * FROM zigbee_servers WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : new ZigbeeServer($row);
    }

    public function findByCode(string $code): ?ZigbeeServer
    {
        $stmt = $this->pdo->prepare('SELECT * FROM zigbee_servers WHERE code = :c LIMIT 1');
        $stmt->execute([':c' => strtolower(trim($code))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : new ZigbeeServer($row);
    }

    /** @param array<string,mixed> $fields */
    public function insert(array $fields): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO zigbee_servers (code, name, description, address, access_command, environment, enabled, notes)
             VALUES (:code, :name, :description, :address, :access_command, :environment, :enabled, :notes)'
        );
        $stmt->execute([
            ':code'           => $fields['code'],
            ':name'           => $fields['name'],
            ':description'    => $fields['description'] ?? null,
            ':address'        => $fields['address'] ?? null,
            ':access_command' => $fields['access_command'] ?? null,
            ':environment'    => $fields['environment'] ?? 'other',
            ':enabled'        => !empty($fields['enabled']) ? 1 : 0,
            ':notes'          => $fields['notes'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $fields */
    public function update(int $id, array $fields): void
    {
        $allowed = ['code', 'name', 'description', 'address', 'access_command', 'environment', 'enabled', 'notes'];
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
        $stmt = $this->pdo->prepare('UPDATE zigbee_servers SET ' . implode(', ', $sets) . ' WHERE id = :id');
        $stmt->execute($params);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM zigbee_servers WHERE id = :id')->execute([':id' => $id]);
    }

    public function countAntennas(int $id): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM zigbee_antennas WHERE server_id = :id');
        $stmt->execute([':id' => $id]);
        return (int) $stmt->fetchColumn();
    }
}
