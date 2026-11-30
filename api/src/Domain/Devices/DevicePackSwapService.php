<?php declare(strict_types=1);

namespace App\Domain\Devices;

use App\Support\Errors\ApiException;
use App\Support\Errors\ConflictException;
use App\Support\Ulid;
use PDO;

/**
 * F187 — mover e intercambiar el ESP de dos packs con una operación real.
 *
 * El intercambio físico de dos lectores entre packs se hacía con un
 * `UPDATE devices SET pack_id = …` a mano: sin validación, sin auditoría y sin
 * garantizar que el pack destino no acabara con dos ESP. Este servicio es el
 * único camino soportado para cambiar el pack de un `RPI`:
 *
 *  - `preview()` calcula el plan sin escribir (modo por defecto del CLI);
 *  - `swap()` intercambia los packs de dos ESP;
 *  - `move()` cambia un ESP de pack (sin intercambio).
 *
 * Reglas:
 *  - solo `kind = RPI`; una cerradura o un lector no se mueven de pack;
 *  - cada pack admite un único ESP: si el destino ya tiene otro, `409`;
 *  - todo ocurre en una transacción con `SELECT … FOR UPDATE`;
 *  - la etiqueta se reescribe solo si contiene el código del pack de origen,
 *    nunca se inventa ni se hardcodea un nombre;
 *  - cada aplicación deja una fila en `audit_log` (`entity=device`).
 *
 * Repetir la misma operación ya aplicada es idempotente: no reescribe filas,
 * pero deja constancia como `device_pack_swap_reconciled`.
 */
final class DevicePackSwapService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Intercambia el pack de dos ESP identificados por su chip (`external_id`).
     *
     * @return array{changed:bool,already_swapped:bool,plan:list<array<string,mixed>>}
     */
    public function swap(string $chipA, string $chipB, bool $apply = false, ?int $actorId = null, ?string $ip = null): array
    {
        $a = $this->loadEsp($chipA);
        $b = $this->loadEsp($chipB);

        if ($a['id'] === $b['id']) {
            throw new ApiException(422, 'device_swap_same_device', 'Los dos identificadores apuntan al mismo dispositivo');
        }
        if ($a['pack_id'] === null || $b['pack_id'] === null) {
            throw new ApiException(422, 'device_without_pack', 'Los dos ESP deben pertenecer a un pack para intercambiarse', [
                'devices' => [$a['external_id'] => $a['pack_id'], $b['external_id'] => $b['pack_id']],
            ]);
        }
        if ($a['pack_id'] === $b['pack_id']) {
            throw new ConflictException('same_pack', 'Los dos ESP ya están en el mismo pack', [
                'pack_id' => $a['pack_id'],
            ]);
        }

        $plans = [
            $this->planFor($a, $b['pack_id'], $b['pack_code']),
            $this->planFor($b, $a['pack_id'], $a['pack_code']),
        ];

        return $this->commit($plans, 'device_pack_swap', $apply, $actorId, $ip);
    }

    /**
     * Cambia un ESP de pack. `$packId = 0` lo deja sin pack.
     *
     * @return array{changed:bool,already_swapped:bool,plan:list<array<string,mixed>>}
     */
    public function move(string $chip, int $packId, bool $apply = false, ?int $actorId = null, ?string $ip = null): array
    {
        $device = $this->loadEsp($chip);
        $target = $packId === 0 ? null : $packId;

        if ($device['pack_id'] === $target) {
            throw new ConflictException('same_pack', 'El ESP ya pertenece a ese pack', ['pack_id' => $target]);
        }
        $packCode = null;
        if ($target !== null) {
            $packCode = $this->loadPack($target)['code'];
        }

        $plan = $this->planFor($device, $target, $packCode);
        return $this->commit([$plan], 'device_pack_move', $apply, $actorId, $ip);
    }

    /**
     * Deja constancia de la disposición actual de dos ESP sin tocar las filas.
     *
     * Sirve para el caso en que el intercambio ya se hizo (por ejemplo, antes
     * de que existiera esta operación): la base y las placas ya son la verdad
     * y solo falta la auditoría. No modifica `devices`.
     *
     * @return array{changed:bool,already_swapped:bool,plan:list<array<string,mixed>>}
     */
    public function confirm(string $chipA, string $chipB, ?int $actorId = null, ?string $ip = null): array
    {
        $a = $this->loadEsp($chipA);
        $b = $this->loadEsp($chipB);

        if ($a['id'] === $b['id']) {
            throw new ApiException(422, 'device_swap_same_device', 'Los dos identificadores apuntan al mismo dispositivo');
        }

        $plans = [
            $this->planFor($a, $a['pack_id'] !== null ? (int) $a['pack_id'] : null, $a['pack_code']),
            $this->planFor($b, $b['pack_id'] !== null ? (int) $b['pack_id'] : null, $b['pack_code']),
        ];

        $this->pdo->beginTransaction();
        try {
            $this->audit('device_pack_swap_confirmed', $plans, false, $actorId, $ip);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['changed' => false, 'already_swapped' => true, 'plan' => $plans];
    }

    /**
     * Resuelve un pack por código (mayúsculas o minúsculas).
     */
    public function packIdByCode(string $code): int
    {
        $code = strtoupper(trim($code));
        $stmt = $this->pdo->prepare('SELECT id FROM device_packs WHERE code = :c LIMIT 1');
        $stmt->execute([':c' => $code]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw new ApiException(404, 'pack_not_found', 'Pack no encontrado', ['pack_code' => $code]);
        }
        return (int) $id;
    }

    /**
     * Aplica (o solo calcula) un plan de movimientos.
     *
     * @param list<array<string,mixed>> $plans
     * @return array{changed:bool,already_swapped:bool,plan:list<array<string,mixed>>}
     */
    private function commit(array $plans, string $action, bool $apply, ?int $actorId, ?string $ip): array
    {
        $changed = false;

        $this->pdo->beginTransaction();
        try {
            // Bloqueo de las filas implicadas: dos operadores no pueden dejar
            // dos ESP en el mismo pack por carrera.
            $locked = [];
            foreach ($plans as $plan) {
                $row = $this->lockDevice((int) $plan['device_id']);
                $locked[$row['id']] = $row;
            }

            // El destino no puede tener otro ESP distinto de los que se mueven.
            $moving = array_map(static fn (array $p): int => (int) $p['device_id'], $plans);
            foreach ($plans as $plan) {
                $target = $plan['to_pack_id'];
                if ($target === null) {
                    continue;
                }
                $occupant = $this->espInPack((int) $target, $moving);
                if ($occupant !== null) {
                    throw new ConflictException('pack_has_multiple_esp', 'El pack destino ya tiene otro ESP', [
                        'pack_id' => (int) $target,
                        'pack_code' => $plan['to_pack_code'],
                        'device_id' => (int) $occupant['id'],
                        'external_id' => (string) $occupant['external_id'],
                    ]);
                }
            }

            $updates = [];
            foreach ($plans as $plan) {
                $row = $locked[(int) $plan['device_id']];
                $fromId = $row['pack_id'] !== null ? (int) $row['pack_id'] : null;
                $toId = $plan['to_pack_id'];
                if ($fromId === $toId) {
                    continue;
                }
                $changed = true;
                $label = self::retagLabel((string) ($row['label'] ?? ''), $plan['from_pack_code'], $plan['to_pack_code']);
                $updates[] = [
                    'id' => (int) $row['id'],
                    'external_id' => (string) $row['external_id'],
                    'from_pack_id' => $fromId,
                    'from_pack_code' => $plan['from_pack_code'],
                    'to_pack_id' => $toId,
                    'to_pack_code' => $plan['to_pack_code'],
                    'label_before' => $row['label'],
                    'label_after' => $label,
                ];
            }

            if ($apply && $updates !== []) {
                $stmt = $this->pdo->prepare(
                    'UPDATE devices SET pack_id = :pid, label = :label, updated_at = UTC_TIMESTAMP(3) WHERE id = :id'
                );
                foreach ($updates as $u) {
                    $stmt->bindValue(':pid', $u['to_pack_id'], $u['to_pack_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                    $stmt->bindValue(':label', $u['label_after'], $u['label_after'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
                    $stmt->bindValue(':id', $u['id'], PDO::PARAM_INT);
                    $stmt->execute();
                }
            }

            if ($apply) {
                $this->audit(
                    $updates === [] ? $action . '_reconciled' : $action,
                    $updates === [] ? $plans : $updates,
                    $changed,
                    $actorId,
                    $ip
                );
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'changed' => $changed,
            'already_swapped' => $apply && !$changed,
            'plan' => $plans,
        ];
    }

    /**
     * Plan de un dispositivo: antes y después. No escribe nada.
     *
     * @param array<string,mixed> $device
     * @return array<string,mixed>
     */
    private function planFor(array $device, ?int $toPackId, ?string $toPackCode): array
    {
        $fromPackId = $device['pack_id'] !== null ? (int) $device['pack_id'] : null;
        $label = (string) ($device['label'] ?? '');

        return [
            'device_id' => (int) $device['id'],
            'external_id' => (string) $device['external_id'],
            'kind' => (string) $device['kind'],
            'from_pack_id' => $fromPackId,
            'from_pack_code' => $device['pack_code'],
            'to_pack_id' => $toPackId,
            'to_pack_code' => $toPackCode,
            'label_before' => $label,
            'label_after' => self::retagLabel($label, $device['pack_code'], $toPackCode),
            'declared_pack' => $this->declaredPack($device['meta_json'] ?? null),
        ];
    }

    /**
     * Reescribe el código del pack dentro de la etiqueta existente.
     *
     * Solo sustituye apariciones completas del código de origen. Si la etiqueta
     * no lo menciona se deja tal cual: no se inventa un nombre ni se hardcodea
     * «Lector QR …».
     *
     * Público y estático para poder probarlo sin BD: es la única regla que
     * toca texto y no debe arrastrar datos fijos.
     */
    public static function retagLabel(string $label, ?string $fromCode, ?string $toCode): string
    {
        if ($fromCode === null || $fromCode === '' || $toCode === null || $toCode === '' || $label === '') {
            return $label;
        }
        if (strcasecmp($fromCode, $toCode) === 0) {
            return $label;
        }
        $pattern = '/(?<![A-Za-z0-9])' . preg_quote($fromCode, '/') . '(?![A-Za-z0-9])/i';
        return (string) preg_replace($pattern, $toCode, $label);
    }

    /** @return array<string,mixed> */
    private function loadEsp(string $chip): array
    {
        $chip = strtolower(trim($chip));
        if ($chip === '') {
            throw new ApiException(422, 'invalid_chip', 'Falta el identificador del ESP');
        }
        $stmt = $this->pdo->prepare(
            'SELECT d.id, d.pack_id, d.kind, d.external_id, d.label, d.meta_json, p.code AS pack_code
               FROM devices d LEFT JOIN device_packs p ON p.id = d.pack_id
              WHERE LOWER(d.external_id) = :x AND d.kind = :k LIMIT 1'
        );
        $stmt->execute([':x' => $chip, ':k' => Device::KIND_RPI]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            $exists = $this->pdo->prepare('SELECT kind FROM devices WHERE LOWER(external_id) = :x LIMIT 1');
            $exists->execute([':x' => $chip]);
            $kind = $exists->fetchColumn();
            if ($kind !== false) {
                throw new ApiException(422, 'only_esp_can_move', 'Solo se mueve el ESP (RPI) de un pack', [
                    'external_id' => $chip,
                    'kind' => (string) $kind,
                ]);
            }
            throw new ApiException(404, 'device_not_found', 'No hay ningún dispositivo con ese identificador', [
                'external_id' => $chip,
            ]);
        }
        return $row;
    }

    /** @return array{id:int,code:string,name:string} */
    private function loadPack(int $packId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, code, name FROM device_packs WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $packId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new ApiException(404, 'pack_not_found', 'Pack no encontrado', ['pack_id' => $packId]);
        }
        return ['id' => (int) $row['id'], 'code' => (string) $row['code'], 'name' => (string) $row['name']];
    }

    /** @return array<string,mixed> */
    private function lockDevice(int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, pack_id, kind, external_id, label FROM devices WHERE id = :id FOR UPDATE'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new ApiException(404, 'device_not_found', 'Dispositivo no encontrado', ['device_id' => $id]);
        }
        return $row;
    }

    /**
     * Otro ESP del pack destino que no forma parte de la operación.
     *
     * @param list<int> $exclude
     * @return array{id:int,external_id:string}|null
     */
    private function espInPack(int $packId, array $exclude): ?array
    {
        $sql = 'SELECT id, external_id FROM devices WHERE pack_id = :pid AND kind = :k';
        $params = [':pid' => $packId, ':k' => Device::KIND_RPI];
        if ($exclude !== []) {
            $in = implode(',', array_map(static fn (int $i): string => ':' . 'x' . $i, array_keys($exclude)));
            foreach ($exclude as $i => $id) {
                $params[':x' . $i] = $id;
            }
            $sql .= ' AND id NOT IN (' . $in . ')';
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return ['id' => (int) $row['id'], 'external_id' => (string) $row['external_id']];
    }

    private function declaredPack(mixed $metaJson): ?string
    {
        if (!is_string($metaJson) || $metaJson === '') {
            return null;
        }
        $meta = json_decode($metaJson, true);
        if (!is_array($meta)) {
            return null;
        }
        $declared = $meta['installation_pack'] ?? null;
        return is_string($declared) && $declared !== '' ? $declared : null;
    }

    /**
     * Deja constancia en `audit_log`. No se escribe nada fuera de la
     * transacción de la operación.
     *
     * @param list<array<string,mixed>> $rows
     */
    private function audit(string $action, array $rows, bool $changed, ?int $actorId, ?string $ip): void
    {
        $payload = [
            'changed' => $changed,
            'devices' => array_map(static function (array $r): array {
                return [
                    // Las filas actualizadas usan `id`; los planes usan
                    // `device_id`. Ambos deben auditarse igual.
                    'device_id' => (int) ($r['device_id'] ?? $r['id'] ?? 0),
                    'external_id' => (string) ($r['external_id'] ?? ''),
                    'from_pack_id' => $r['from_pack_id'] ?? null,
                    'from_pack_code' => $r['from_pack_code'] ?? null,
                    'to_pack_id' => $r['to_pack_id'] ?? null,
                    'to_pack_code' => $r['to_pack_code'] ?? null,
                    'label_before' => $r['label_before'] ?? null,
                    'label_after' => $r['label_after'] ?? null,
                    'declared_pack' => $r['declared_pack'] ?? null,
                ];
            }, $rows),
        ];
        $first = $rows[0] ?? null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO audit_log
                (actor_client_id, scope, action, entity, entity_id, correlation_id, ip, payload_json)
             VALUES (:client, :scope, :action, :entity, :eid, :corr, :ip, :payload)'
        );
        $stmt->bindValue(':client', $actorId, $actorId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':scope', 'devices');
        $stmt->bindValue(':action', $action);
        $stmt->bindValue(':entity', 'device');
        $stmt->bindValue(':eid', $first !== null ? (string) ($first['device_id'] ?? $first['id'] ?? '') : null);
        $stmt->bindValue(':corr', Ulid::generate());
        $stmt->bindValue(':ip', $ip);
        $stmt->bindValue(':payload', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $stmt->execute();
    }
}
