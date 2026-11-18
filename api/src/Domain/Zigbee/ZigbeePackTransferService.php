<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

use App\Infrastructure\Radar\RadarModelRegistry;
use App\Infrastructure\Radar\RadarProfileResolver;
use App\Infrastructure\Zigbee\AntennaRuntimeConfig;
use App\Infrastructure\Zigbee\DeviceMapFile;
use App\Infrastructure\Zigbee\ZigbeeBridgeClient;
use App\Support\Errors\ApiException;
use PDO;
use Throwable;

/**
 * ZigbeePackTransferService — F147.
 *
 * Orquesta el cambio de antena de un pack:
 *   preview → start (permit_join) → sweep (renombrar/adoptar) → retry/finish.
 *
 * Invariantes:
 *  - Solo se adoptan IEEE que ya existen en la BD para ese pack.
 *  - `devices.antenna_id` es la verdad; el pack solo cambia al completar.
 *  - Un fallo se registra por dispositivo y el reintento solo espera a los que
 *    faltan. Nunca se marca el pack como completo en falso.
 *  - El mapa se escribe en lote (un backup) y se reinicia solo el spool.
 */
final class ZigbeePackTransferService
{
    private const PAIRING_SECONDS = 240;
    private const ZIGBEE_KINDS = ['PROXIMITY', 'PRESENCE', 'SWITCH'];

    private PDO $pdo;
    private ZigbeeAntennaRepository $antennas;
    private ZigbeePackTransferRepository $transfers;
    private ZigbeeBridgeClient $bridge;
    private AntennaRuntimeConfig $runtime;
    private string $apiDir;
    /** @var callable(string):void|null */
    private $restartUnit;

    public function __construct(
        PDO $pdo,
        ?ZigbeeAntennaRepository $antennas = null,
        ?ZigbeePackTransferRepository $transfers = null,
        ?ZigbeeBridgeClient $bridge = null,
        ?AntennaRuntimeConfig $runtime = null,
        ?callable $restartUnit = null
    ) {
        $this->pdo = $pdo;
        $this->antennas = $antennas ?? new ZigbeeAntennaRepository($pdo);
        $this->transfers = $transfers ?? new ZigbeePackTransferRepository($pdo);
        $this->bridge = $bridge ?? new ZigbeeBridgeClient();
        $this->runtime = $runtime ?? new AntennaRuntimeConfig();
        $this->apiDir = dirname(__DIR__, 3);
        $this->restartUnit = $restartUnit;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * @return array<string,mixed>
     */
    public function preview(int $packId, int $targetAntennaId): array
    {
        $pack = $this->packOrFail($packId);
        $target = $this->antennaOrFail($targetAntennaId);
        if (!$target->enabled) {
            throw new ApiException(409, 'antenna_disabled', 'La antena destino está deshabilitada');
        }

        $devices = $this->packDevices($packId);
        $zigbee = array_values(array_filter(
            $devices,
            static fn (array $d): bool => strtoupper((string) ($d['transport'] ?? '')) === 'ZIGBEE2MQTT'
                && in_array(strtoupper((string) ($d['kind'] ?? '')), self::ZIGBEE_KINDS, true)
        ));

        $active = $this->transfers->findActiveByPack($packId);
        if ($active !== null && $active->toAntennaId !== $target->id) {
            throw new ApiException(409, 'transfer_in_progress', 'El pack ya tiene una transferencia activa a otra antena');
        }

        $bridgeDevices = [];
        $probeError = null;
        try {
            $bridgeDevices = $this->bridge->devices($target);
            $this->markProbe($target, true, null);
        } catch (Throwable $e) {
            $probeError = $e->getMessage();
            $this->markProbe($target, false, $probeError);
            throw new ApiException(502, 'antenna_unreachable', 'No se pudo leer la antena destino: ' . $probeError);
        }

        $mapTopics = $this->mapTopics($target);
        $plans = ZigbeePackTransferPlanner::plan(
            (string) $pack['code'],
            $target->id,
            array_map(fn (array $d): array => $this->plannerDevice($d), $zigbee),
            $bridgeDevices,
            $mapTopics,
            $target->topicPrefix
        );
        $planById = [];
        foreach ($plans as $plan) {
            $planById[(int) $plan['device_id']] = $plan;
        }

        $fromAntennaId = $this->fromAntennaId($pack, $devices);
        $from = $fromAntennaId !== null ? $this->antennas->findById($fromAntennaId) : null;

        $items = [];
        $counts = ['total' => 0, 'ready' => 0, 'waiting' => 0, 'already' => 0, 'failed' => 0];
        foreach ($zigbee as $device) {
            $plan = $planById[(int) $device['id']] ?? null;
            $status = $plan['status'] ?? ZigbeePackTransferPlanner::WAIT;
            $items[] = [
                'id' => (int) $device['id'],
                'label' => (string) ($device['label'] ?? ''),
                'kind' => (string) $device['kind'],
                'ieee' => (string) $device['external_id'],
                'friendly_name' => $plan['desired_friendly'] ?? null,
                'current_friendly' => $plan['current_friendly'] ?? null,
                'current_antenna_id' => $device['antenna_id'] !== null ? (int) $device['antenna_id'] : null,
                'current_antenna_name' => $device['antenna_name'] ?? null,
                'status' => $status === ZigbeePackTransferPlanner::ADOPT ? 'pending'
                    : ($status === ZigbeePackTransferPlanner::SKIP ? 'already' : $status),
                'error_code' => $plan['error_code'] ?? null,
                'error_message' => $plan['error_message'] ?? null,
            ];
            $counts['total']++;
            if ($status === ZigbeePackTransferPlanner::ADOPT) {
                $counts['ready']++;
            } elseif ($status === ZigbeePackTransferPlanner::SKIP) {
                $counts['already']++;
            } elseif ($status === ZigbeePackTransferPlanner::ERROR) {
                $counts['failed']++;
            } else {
                $counts['waiting']++;
            }
        }

        $warnings = [];
        if ($counts['failed'] > 0) {
            $warnings[] = 'Hay dispositivos con un problema que impide adoptarlos; revisa el detalle.';
        }
        if ($zigbee === []) {
            $warnings[] = 'El pack no tiene dispositivos Zigbee: se asignará la antena sin emparejar.';
        }

        return [
            'pack' => $this->packPayload($pack),
            'from_antenna' => $from?->toArray(),
            'to_antenna' => $this->antennaPayload($target),
            'devices' => $items,
            'counts' => $counts,
            'warnings' => $warnings,
            'assign_only' => $zigbee === [],
            'active_transfer_id' => $active?->id,
            'can_start' => $active === null
                && ($counts['ready'] + $counts['waiting'] + $counts['already'] > 0 || $zigbee === []),
            'pairing_seconds' => self::PAIRING_SECONDS,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function start(int $packId, int $targetAntennaId, ?string $createdBy = null): array
    {
        $pack = $this->packOrFail($packId);
        $target = $this->antennaOrFail($targetAntennaId);
        if (!$target->enabled) {
            throw new ApiException(409, 'antenna_disabled', 'La antena destino está deshabilitada');
        }

        $active = $this->transfers->findActiveByPack($packId);
        if ($active !== null) {
            if ($active->toAntennaId === $target->id) {
                return $this->status($active->id);
            }
            throw new ApiException(409, 'transfer_in_progress', 'El pack ya tiene una transferencia activa a otra antena');
        }

        $devices = $this->packDevices($packId);
        $zigbee = array_values(array_filter(
            $devices,
            static fn (array $d): bool => strtoupper((string) ($d['transport'] ?? '')) === 'ZIGBEE2MQTT'
                && in_array(strtoupper((string) ($d['kind'] ?? '')), self::ZIGBEE_KINDS, true)
        ));

        // Sin dispositivos Zigbee solo se asigna la antena: no hay ventana.
        if ($zigbee === []) {
            $this->setPackAntenna($packId, $target->id);
            return [
                'assigned' => true,
                'pack' => $this->packPayload($this->packOrFail($packId)),
                'to_antenna' => $this->antennaPayload($target),
            ];
        }

        try {
            $packing = $this->bridge->permitJoin($target, self::PAIRING_SECONDS);
        } catch (Throwable $e) {
            $this->markProbe($target, false, $e->getMessage());
            throw new ApiException(502, 'antenna_unreachable', 'No se pudo abrir el emparejamiento: ' . $e->getMessage());
        }
        if (!$packing['ok']) {
            throw new ApiException(502, 'pairing_failed', 'La antena no confirmó el emparejamiento: ' . $packing['raw']);
        }

        $fromAntennaId = $this->fromAntennaId($pack, $devices);
        $deadline = gmdate('Y-m-d H:i:s.v', time() + self::PAIRING_SECONDS);
        $transferId = $this->transfers->create([
            'pack_id' => $packId,
            'from_antenna_id' => $fromAntennaId,
            'to_antenna_id' => $target->id,
            'status' => 'IN_PROGRESS',
            'expected_count' => count($zigbee),
            'adopted_count' => 0,
            'deadline_at' => $deadline,
            'created_by' => $createdBy,
        ]);

        foreach ($zigbee as $device) {
            $already = (int) ($device['antenna_id'] ?? 0) === $target->id
                && $this->friendlyMatches($device, $target);
            $this->transfers->addDevice(
                $transferId,
                (int) $device['id'],
                (string) $device['external_id'],
                (string) $device['kind'],
                $device['antenna_id'] !== null ? (int) $device['antenna_id'] : null,
                $already ? 'SKIPPED' : 'PENDING'
            );
        }

        $this->pdo->prepare(
            "UPDATE device_packs SET pending_antenna_id = :a, antenna_state = 'IN_PROGRESS' WHERE id = :id"
        )->execute([':a' => $target->id, ':id' => $packId]);

        return $this->status($transferId);
    }

    /**
     * @return array<string,mixed>
     */
    public function status(int $transferId): array
    {
        $transfer = $this->transfers->findById($transferId);
        if ($transfer === null) {
            throw new ApiException(404, 'not_found', 'Transferencia no encontrada');
        }
        if ($transfer->status === 'IN_PROGRESS') {
            $transfer = $this->sweep($transfer);
        }
        return $this->statusPayload($transfer);
    }

    /**
     * @return array<string,mixed>
     */
    public function retry(int $transferId): array
    {
        $transfer = $this->transfers->findById($transferId);
        if ($transfer === null) {
            throw new ApiException(404, 'not_found', 'Transferencia no encontrada');
        }
        if (!in_array($transfer->status, ['PARTIAL', 'FAILED'], true)) {
            throw new ApiException(409, 'transfer_not_retryable', 'La transferencia no se puede reintentar');
        }
        $target = $this->antennaOrFail($transfer->toAntennaId);

        $pending = array_values(array_filter($transfer->devices, static function (array $row): bool {
            return !in_array((string) $row['status'], ['ADOPTED', 'SKIPPED'], true);
        }));
        if ($pending === []) {
            return $this->statusPayload($transfer);
        }

        try {
            $res = $this->bridge->permitJoin($target, self::PAIRING_SECONDS);
        } catch (Throwable $e) {
            throw new ApiException(502, 'antenna_unreachable', 'No se pudo abrir el emparejamiento: ' . $e->getMessage());
        }
        if (!$res['ok']) {
            throw new ApiException(502, 'pairing_failed', 'La antena no confirmó el emparejamiento: ' . $res['raw']);
        }

        foreach ($pending as $row) {
            $this->transfers->updateDevice((int) $row['id'], [
                'status' => 'PENDING',
                'attempts' => (int) $row['attempts'] + 1,
                'error_code' => null,
                'error_message' => null,
                'detected_at' => null,
                'adopted_at' => null,
            ]);
        }
        $this->transfers->update($transferId, [
            'status' => 'IN_PROGRESS',
            'attempts' => $transfer->attempts + 1,
            'deadline_at' => gmdate('Y-m-d H:i:s.v', time() + self::PAIRING_SECONDS),
            'window_closed' => 0,
            'finished_at' => null,
        ]);
        $this->pdo->prepare(
            "UPDATE device_packs SET pending_antenna_id = :a, antenna_state = 'IN_PROGRESS' WHERE id = :id"
        )->execute([':a' => $target->id, ':id' => $transfer->packId]);

        return $this->status($transferId);
    }

    /**
     * @return array<string,mixed>
     */
    public function finish(int $transferId): array
    {
        $transfer = $this->transfers->findById($transferId);
        if ($transfer === null) {
            throw new ApiException(404, 'not_found', 'Transferencia no encontrada');
        }
        $target = $this->antennas->findById($transfer->toAntennaId);
        if ($target !== null) {
            $this->closeWindow($target);
        }
        $this->transfers->update($transferId, ['window_closed' => 1]);
        if ($transfer->status === 'IN_PROGRESS') {
            $transfer = $this->sweep($transfer, true);
        }
        return $this->statusPayload($transfer);
    }

    /**
     * @return array<string,mixed>
     */
    public function cancel(int $transferId): array
    {
        $transfer = $this->transfers->findById($transferId);
        if ($transfer === null) {
            throw new ApiException(404, 'not_found', 'Transferencia no encontrada');
        }
        $adopted = array_filter($transfer->devices, static function (array $row): bool {
            return in_array((string) $row['status'], ['ADOPTED', 'SKIPPED'], true);
        });
        if ($adopted !== []) {
            throw new ApiException(
                409,
                'transfer_has_adopted_devices',
                'Ya hay dispositivos vinculados a la antena nueva; usa Reintentar para terminar o deja el pack en parcial'
            );
        }
        $target = $this->antennas->findById($transfer->toAntennaId);
        if ($target !== null) {
            $this->closeWindow($target);
        }
        $this->transfers->update($transferId, [
            'status' => 'CANCELLED',
            'window_closed' => 1,
            'finished_at' => gmdate('Y-m-d H:i:s.v'),
        ]);
        $this->pdo->prepare(
            "UPDATE device_packs SET pending_antenna_id = NULL, antenna_state = 'STABLE' WHERE id = :id"
        )->execute([':id' => $transfer->packId]);

        return $this->statusPayload($this->transfers->findById($transferId) ?? $transfer);
    }

    /**
     * Una pasada de detección/adopción. Debe ser idempotente.
     */
    private function sweep(ZigbeePackTransfer $transfer, bool $forceClose = false): ZigbeePackTransfer
    {
        $target = $this->antennas->findById($transfer->toAntennaId);
        if ($target === null) {
            $this->transfers->update($transfer->id, ['status' => 'FAILED', 'finished_at' => gmdate('Y-m-d H:i:s.v')]);
            return $this->transfers->findById($transfer->id) ?? $transfer;
        }

        $lock = $this->lock($transfer->id);
        try {
            $pending = array_values(array_filter($transfer->devices, static function (array $row): bool {
                return !in_array((string) $row['status'], ['ADOPTED', 'SKIPPED', 'FAILED', 'NOT_SEEN'], true);
            }));

            if ($pending !== []) {
                try {
                    $bridgeDevices = $this->bridge->devices($target);
                } catch (Throwable $e) {
                    $this->markProbe($target, false, $e->getMessage());
                    $bridgeDevices = [];
                }
                $plans = ZigbeePackTransferPlanner::plan(
                    (string) $this->packRow($transfer->packId)['code'],
                    $target->id,
                    array_map(fn (array $row): array => $this->plannerDeviceFromTransfer($row), $pending),
                    $bridgeDevices,
                    $this->mapTopics($target),
                    $target->topicPrefix
                );

                $upserts = [];
                $adoptRows = [];
                foreach ($plans as $plan) {
                    $row = $this->findTransferDevice($transfer, (int) $plan['device_id']);
                    if ($row === null) {
                        continue;
                    }
                    if ($plan['status'] === ZigbeePackTransferPlanner::ERROR) {
                        $this->transfers->updateDevice((int) $row['id'], [
                            'status' => 'FAILED',
                            'error_code' => (string) $plan['error_code'],
                            'error_message' => mb_substr((string) $plan['error_message'], 0, 255),
                        ]);
                        continue;
                    }
                    if ($plan['status'] === ZigbeePackTransferPlanner::WAIT) {
                        if (($plan['error_code'] ?? null) === 'interview_incomplete') {
                            $this->transfers->updateDevice((int) $row['id'], [
                                'status' => 'DETECTED',
                                'detected_at' => gmdate('Y-m-d H:i:s.v'),
                                'error_code' => 'interview_incomplete',
                                'error_message' => 'entrevista en curso',
                            ]);
                        }
                        continue;
                    }
                    if ($plan['status'] !== ZigbeePackTransferPlanner::ADOPT) {
                        continue;
                    }

                    $friendly = (string) $plan['desired_friendly'];
                    $current = (string) ($plan['current_friendly'] ?? '');
                    if ($current !== '' && $current !== $friendly) {
                        $rename = $this->bridge->rename($target, $current, $friendly);
                        if (!$rename['ok'] && !$rename['already_in_use']) {
                            $this->transfers->updateDevice((int) $row['id'], [
                                'status' => 'FAILED',
                                'error_code' => 'rename_failed',
                                'error_message' => mb_substr($rename['raw'], 0, 255),
                            ]);
                            continue;
                        }
                    }

                    $adoptRows[] = ['row' => $row, 'plan' => $plan, 'friendly' => $friendly];
                    $upserts[ZigbeeAntennaNaming::topic($friendly, $target->topicPrefix)] =
                        ZigbeeAntennaNaming::mapEntry((string) $plan['ieee'], (string) $plan['kind']);
                }

                if ($adoptRows !== []) {
                    try {
                        if ($upserts !== []) {
                            DeviceMapFile::upsertMany($this->mapPath($target), $upserts);
                        }
                        $this->adoptBatch($transfer, $adoptRows, $target);
                        $this->restartSpool($target);
                    } catch (Throwable $e) {
                        foreach ($adoptRows as $item) {
                            $this->transfers->updateDevice((int) $item['row']['id'], [
                                'status' => 'FAILED',
                                'error_code' => 'map_write_failed',
                                'error_message' => mb_substr($e->getMessage(), 0, 255),
                            ]);
                        }
                    }
                }
            }

            $transfer = $this->transfers->findById($transfer->id) ?? $transfer;
            $done = array_filter($transfer->devices, static function (array $row): bool {
                return in_array((string) $row['status'], ['ADOPTED', 'SKIPPED'], true);
            });
            $open = array_filter($transfer->devices, static function (array $row): bool {
                return !in_array((string) $row['status'], ['ADOPTED', 'SKIPPED', 'FAILED', 'NOT_SEEN'], true);
            });

            $expired = $transfer->deadlineTimestamp() !== null && time() >= (int) $transfer->deadlineTimestamp();
            if ($open !== [] && ($expired || $forceClose)) {
                foreach ($open as $row) {
                    $this->transfers->updateDevice((int) $row['id'], [
                        'status' => 'NOT_SEEN',
                        'error_code' => 'device_not_seen',
                        'error_message' => 'no apareció en la antena nueva durante la ventana de emparejamiento',
                    ]);
                }
                $open = [];
            }

            $transfer = $this->transfers->findById($transfer->id) ?? $transfer;
            $doneCount = count(array_filter($transfer->devices, static function (array $row): bool {
                return in_array((string) $row['status'], ['ADOPTED', 'SKIPPED'], true);
            }));
            $failed = array_filter($transfer->devices, static function (array $row): bool {
                return in_array((string) $row['status'], ['FAILED', 'NOT_SEEN'], true);
            });

            if ($doneCount === $transfer->expectedCount && $transfer->expectedCount > 0) {
                $this->transfers->update($transfer->id, [
                    'status' => 'COMPLETED',
                    'adopted_count' => $doneCount,
                    'finished_at' => gmdate('Y-m-d H:i:s.v'),
                    'window_closed' => 1,
                ]);
                $this->setPackAntenna($transfer->packId, $target->id);
                $this->closeWindow($target);
            } elseif ($open === [] && ($expired || $forceClose || $failed !== [])) {
                $this->transfers->update($transfer->id, [
                    'status' => 'PARTIAL',
                    'adopted_count' => $doneCount,
                    'finished_at' => gmdate('Y-m-d H:i:s.v'),
                    'window_closed' => 1,
                ]);
                $this->pdo->prepare(
                    "UPDATE device_packs SET pending_antenna_id = :a, antenna_state = 'PARTIAL' WHERE id = :id"
                )->execute([':a' => $target->id, ':id' => $transfer->packId]);
                $this->closeWindow($target);
            } else {
                $this->transfers->update($transfer->id, ['adopted_count' => $doneCount]);
            }
        } finally {
            $this->unlock($lock);
        }

        return $this->transfers->findById($transfer->id) ?? $transfer;
    }

    /**
     * @param list<array{row:array<string,mixed>,plan:array<string,mixed>,friendly:string}> $items
     */
    private function adoptBatch(ZigbeePackTransfer $transfer, array $items, ZigbeeAntenna $target): void
    {
        $previous = [];
        foreach ($items as $item) {
            $deviceId = (int) $item['row']['device_id'];
            $stmt = $this->pdo->prepare('SELECT * FROM devices WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $deviceId]);
            $device = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($device === false) {
                continue;
            }
            $previous[$deviceId] = $device;
        }

        $resolver = new RadarProfileResolver(RadarModelRegistry::default());
        $this->pdo->beginTransaction();
        try {
            foreach ($items as $item) {
                $row = $item['row'];
                $plan = $item['plan'];
                $friendly = $item['friendly'];
                $deviceId = (int) $row['device_id'];
                $device = $previous[$deviceId] ?? null;
                if (!is_array($device)) {
                    continue;
                }
                $meta = [];
                if (!empty($device['meta_json'])) {
                    $decoded = json_decode((string) $device['meta_json'], true);
                    $meta = is_array($decoded) ? $decoded : [];
                }
                // La identidad la aporta el planner desde `bridge/devices`.
                $bridgeEntry = isset($plan['bridge_identity']) && is_array($plan['bridge_identity'])
                    ? $plan['bridge_identity'] : null;
                $topic = ZigbeeAntennaNaming::topic($friendly, $target->topicPrefix);
                $meta['provider'] = 'ZIGBEE2MQTT';
                $meta['friendly_name'] = $friendly;
                $meta['topic'] = $topic;
                $meta['ieee'] = strtolower((string) $plan['ieee']);
                if (is_array($bridgeEntry)) {
                    $meta['identity'] = array_merge($bridgeEntry, ['seen_at' => gmdate('Y-m-d\TH:i:s\Z')]);
                    $meta['model'] = $bridgeEntry['model_id'] ?? ($meta['model'] ?? null);
                }
                if ($target->isDefaultProfile()) {
                    unset($meta['mqtt_profile']);
                } else {
                    $meta['mqtt_profile'] = $target->pipelineProfile;
                }
                if (strtoupper((string) $plan['kind']) === 'PRESENCE') {
                    try {
                        $previousProfile = is_array($meta['radar_profile'] ?? null) ? $meta['radar_profile'] : null;
                        $meta['radar_profile'] = $resolver->resolve(
                            is_array($meta['identity'] ?? null) ? $meta['identity'] : null,
                            null,
                            $previousProfile
                        );
                    } catch (Throwable) {
                        // Nunca bloquea la adopción por el catálogo de modelos.
                    }
                }

                $this->pdo->prepare(
                    'UPDATE devices SET antenna_id = :a, meta_json = :m WHERE id = :id'
                )->execute([
                    ':a' => $target->id,
                    ':m' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':id' => $deviceId,
                ]);
                $this->transfers->updateDevice((int) $row['id'], [
                    'status' => 'ADOPTED',
                    'detected_at' => gmdate('Y-m-d H:i:s.v'),
                    'adopted_at' => gmdate('Y-m-d H:i:s.v'),
                    'error_code' => null,
                    'error_message' => null,
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Limpieza best-effort en la antena de origen: mapa y dispositivo.
        foreach ($items as $item) {
            $this->cleanupSource($item, $target);
        }
    }

    /**
     * @param array{row:array<string,mixed>,plan:array<string,mixed>,friendly:string} $item
     */
    private function cleanupSource(array $item, ZigbeeAntenna $target): void
    {
        $fromId = isset($item['row']['from_antenna_id']) && $item['row']['from_antenna_id'] !== null
            ? (int) $item['row']['from_antenna_id'] : null;
        if ($fromId === null || $fromId === $target->id) {
            return;
        }
        $source = $this->antennas->findById($fromId);
        if ($source === null) {
            return;
        }
        $oldFriendly = (string) ($item['plan']['current_friendly'] ?? '');
        if ($oldFriendly !== '' && $oldFriendly !== $item['friendly']) {
            try {
                DeviceMapFile::removeMany($this->mapPath($source), [
                    ZigbeeAntennaNaming::topic($oldFriendly, $source->topicPrefix) => strtolower((string) $item['plan']['ieee']),
                ]);
                $this->restartSpool($source);
            } catch (Throwable) {
                // El mapa de origen es limpieza; no invalida la adopción.
            }
        }
        try {
            $this->bridge->remove($source, $oldFriendly !== '' ? $oldFriendly : (string) $item['plan']['ieee']);
        } catch (Throwable) {
            // La antena de origen puede estar inaccesible tras el traslado.
        }
    }

    private function setPackAntenna(int $packId, int $antennaId): void
    {
        $this->pdo->prepare(
            "UPDATE device_packs
                SET antenna_id = :a, pending_antenna_id = NULL, antenna_state = 'STABLE'
              WHERE id = :id"
        )->execute([':a' => $antennaId, ':id' => $packId]);
    }

    private function closeWindow(ZigbeeAntenna $antenna): void
    {
        try {
            $this->bridge->permitJoin($antenna, 0);
        } catch (Throwable) {
            // Best-effort: Z2M cierra solo al expirar.
        }
    }

    private function restartSpool(ZigbeeAntenna $antenna): void
    {
        if ($antenna->spoolUnit === '' || preg_match('/^cerraduras-[a-z0-9@._-]+$/', $antenna->spoolUnit) !== 1) {
            return;
        }
        if ($this->restartUnit !== null) {
            ($this->restartUnit)($antenna->spoolUnit);
            return;
        }
        if (!function_exists('exec')) {
            return;
        }
        @exec('systemctl restart ' . escapeshellarg($antenna->spoolUnit) . ' 2>/dev/null', $out, $code);
    }

    /** @return resource */
    private function lock(int $transferId)
    {
        $dir = $this->apiDir . '/run/zigbee-transfers';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $fp = @fopen($dir . '/transfer-' . $transferId . '.lock', 'c');
        if ($fp === false) {
            throw new ApiException(500, 'lock_failed', 'No se pudo crear el lock de la transferencia');
        }
        if (!flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            throw new ApiException(409, 'transfer_busy', 'La transferencia se está procesando; reintenta en unos segundos');
        }
        return $fp;
    }

    /** @param resource $fp */
    private function unlock($fp): void
    {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }

    /** @return array<string,mixed> */
    private function packOrFail(int $packId): array
    {
        $row = $this->packRow($packId);
        if ($row === null) {
            throw new ApiException(404, 'not_found', 'Pack no encontrado');
        }
        return $row;
    }

    /** @return array<string,mixed>|null */
    private function packRow(int $packId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT dp.*,
                    (SELECT external_name FROM zigbee_antennas za WHERE za.id = dp.antenna_id) AS antenna_name,
                    (SELECT external_name FROM zigbee_antennas zp WHERE zp.id = dp.pending_antenna_id) AS pending_antenna_name
               FROM device_packs dp WHERE dp.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $packId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private function antennaOrFail(int $id): ZigbeeAntenna
    {
        $antenna = $this->antennas->findById($id);
        if ($antenna === null) {
            throw new ApiException(404, 'not_found', 'Antena no encontrada');
        }
        return $antenna;
    }

    /** @return list<array<string,mixed>> */
    private function packDevices(int $packId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.id, d.pack_id, d.kind, d.subtype, d.transport, d.external_id, d.label,
                    d.antenna_id, d.meta_json, a.external_name AS antenna_name
               FROM devices d
               LEFT JOIN zigbee_antennas a ON a.id = d.antenna_id
              WHERE d.pack_id = :pid
              ORDER BY FIELD(d.kind, "PROXIMITY", "PRESENCE", "SWITCH"), d.id'
        );
        $stmt->execute([':pid' => $packId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $decoded = !empty($row['meta_json']) ? json_decode((string) $row['meta_json'], true) : null;
            $row['meta'] = is_array($decoded) ? $decoded : [];
            unset($row['meta_json']);
        }
        return $rows;
    }

    /** @param array<string,mixed> $device @return array<string,mixed> */
    private function plannerDevice(array $device): array
    {
        $meta = is_array($device['meta'] ?? null) ? $device['meta'] : [];
        return [
            'id' => (int) $device['id'],
            'ieee' => strtolower((string) $device['external_id']),
            'kind' => strtoupper((string) $device['kind']),
            'friendly_name' => isset($meta['friendly_name']) ? (string) $meta['friendly_name'] : null,
            'antenna_id' => $device['antenna_id'] !== null ? (int) $device['antenna_id'] : null,
            'expected_identity' => is_array($meta['identity'] ?? null) ? $meta['identity'] : null,
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function plannerDeviceFromTransfer(array $row): array
    {
        $meta = [];
        $deviceStmt = $this->pdo->prepare('SELECT meta_json FROM devices WHERE id = :id LIMIT 1');
        $deviceStmt->execute([':id' => (int) $row['device_id']]);
        $raw = $deviceStmt->fetchColumn();
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $meta = is_array($decoded) ? $decoded : [];
        }
        return [
            'id' => (int) $row['device_id'],
            'ieee' => strtolower((string) $row['ieee']),
            'kind' => strtoupper((string) $row['kind']),
            'friendly_name' => isset($meta['friendly_name']) ? (string) $meta['friendly_name'] : null,
            'antenna_id' => $row['current_antenna_id'] !== null ? (int) $row['current_antenna_id'] : null,
            'expected_identity' => is_array($meta['identity'] ?? null) ? $meta['identity'] : null,
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed>|null */
    private function findTransferDevice(ZigbeePackTransfer $transfer, int $deviceId): ?array
    {
        foreach ($transfer->devices as $row) {
            if ((int) $row['device_id'] === $deviceId) {
                return $row;
            }
        }
        return null;
    }

    private function friendlyMatches(array $device, ZigbeeAntenna $target): bool
    {
        $meta = is_array($device['meta'] ?? null) ? $device['meta'] : [];
        $friendly = isset($meta['friendly_name']) ? trim((string) $meta['friendly_name']) : '';
        return $friendly !== '' && ($meta['topic'] ?? '') === ZigbeeAntennaNaming::topic($friendly, $target->topicPrefix);
    }

    /** @param array<string,mixed> $pack @param list<array<string,mixed>> $devices */
    private function fromAntennaId(array $pack, array $devices): ?int
    {
        if (isset($pack['antenna_id']) && $pack['antenna_id'] !== null) {
            return (int) $pack['antenna_id'];
        }
        foreach ($devices as $device) {
            if ($device['antenna_id'] !== null) {
                return (int) $device['antenna_id'];
            }
        }
        return null;
    }

    /** @return array<string,string> topic => external_id */
    private function mapTopics(ZigbeeAntenna $antenna): array
    {
        $path = $this->mapPath($antenna);
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded) || !is_array($decoded['devices'] ?? null)) {
            return [];
        }
        $out = [];
        foreach ($decoded['devices'] as $topic => $entry) {
            if (is_string($topic) && is_array($entry) && isset($entry['external_id'])) {
                $out[$topic] = strtolower((string) $entry['external_id']);
            }
        }
        return $out;
    }

    private function mapPath(ZigbeeAntenna $antenna): string
    {
        $path = $antenna->mapFile;
        if ($path === '') {
            throw new ApiException(500, 'map_missing', 'La antena no tiene mapa configurado');
        }
        return $path[0] === '/' ? $path : $this->apiDir . '/' . ltrim($path, '/');
    }

    private function markProbe(ZigbeeAntenna $antenna, bool $ok, ?string $error): void
    {
        $this->antennas->update($antenna->id, [
            'probe_state' => $ok ? 'ok' : 'unreachable',
            'last_probe_at' => gmdate('Y-m-d H:i:s.v'),
            'last_probe_error' => $error !== null ? mb_substr($error, 0, 255) : null,
        ]);
    }

    /** @param array<string,mixed> $pack @return array<string,mixed> */
    private function packPayload(array $pack): array
    {
        return [
            'id' => (int) $pack['id'],
            'code' => (string) $pack['code'],
            'name' => (string) $pack['name'],
            'room_id' => isset($pack['room_id']) ? (int) $pack['room_id'] : null,
            'antenna_id' => $pack['antenna_id'] !== null ? (int) $pack['antenna_id'] : null,
            'antenna_name' => $pack['antenna_name'] ?? null,
            'pending_antenna_id' => $pack['pending_antenna_id'] !== null ? (int) $pack['pending_antenna_id'] : null,
            'pending_antenna_name' => $pack['pending_antenna_name'] ?? null,
            'antenna_state' => (string) ($pack['antenna_state'] ?? 'STABLE'),
        ];
    }

    /** @return array<string,mixed> */
    private function antennaPayload(ZigbeeAntenna $antenna): array
    {
        return [
            'id' => $antenna->id,
            'code' => $antenna->code,
            'external_name' => $antenna->externalName,
            'server_id' => $antenna->serverId,
            'server_name' => $antenna->serverName,
            'pipeline_profile' => $antenna->pipelineProfile,
            'topic_prefix' => $antenna->topicPrefix,
            'coordinator_ieee' => $antenna->coordinatorIeee,
            'channel' => $antenna->channel,
            'probe_state' => $antenna->probeState,
        ];
    }

    /** @return array<string,mixed> */
    private function statusPayload(ZigbeePackTransfer $transfer): array
    {
        $pack = $this->packRow($transfer->packId);
        $from = $transfer->fromAntennaId !== null ? $this->antennas->findById($transfer->fromAntennaId) : null;
        $to = $this->antennas->findById($transfer->toAntennaId);
        $counts = ['expected' => $transfer->expectedCount, 'adopted' => 0, 'skipped' => 0, 'pending' => 0, 'failed' => 0];
        foreach ($transfer->devices as $row) {
            $status = (string) $row['status'];
            if ($status === 'ADOPTED') {
                $counts['adopted']++;
            } elseif ($status === 'SKIPPED') {
                $counts['skipped']++;
            } elseif ($status === 'FAILED' || $status === 'NOT_SEEN') {
                $counts['failed']++;
            } else {
                $counts['pending']++;
            }
        }
        $deadline = $transfer->deadlineTimestamp();
        return [
            'transfer' => $transfer->toArray(),
            'pack' => $pack !== null ? $this->packPayload($pack) : null,
            'from_antenna' => $from?->toArray(),
            'to_antenna' => $to !== null ? $this->antennaPayload($to) : null,
            'seconds_left' => $deadline !== null ? max(0, $deadline - time()) : 0,
            'summary' => $counts,
            'actions' => [
                'can_retry' => in_array($transfer->status, ['PARTIAL', 'FAILED'], true)
                    && ($counts['pending'] + $counts['failed']) > 0,
                'can_cancel' => $transfer->status === 'IN_PROGRESS' && $counts['adopted'] + $counts['skipped'] === 0,
                'can_finish' => $transfer->status === 'IN_PROGRESS',
            ],
        ];
    }
}
