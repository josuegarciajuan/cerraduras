<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

use App\Infrastructure\Radar\RadarModelRegistry;
use App\Infrastructure\Radar\RadarProfileResolver;
use App\Infrastructure\Zigbee\AntennaRuntimeConfig;
use App\Infrastructure\Zigbee\DeviceMapFile;
use App\Infrastructure\Zigbee\ZigbeeAntennaConnectivityService;
use App\Infrastructure\Zigbee\ZigbeeBridgeClient;
use App\Infrastructure\Zigbee\ZigbeeBridgeEvents;
use App\Support\Errors\ApiException;
use PDO;
use Throwable;

/**
 * ZigbeePackTransferService — F147 + F150.
 *
 * Orquesta el cambio de antena de un pack:
 *   preview → start (permit_join + confirmación del operador)
 *           → tick del motor (detectar → entrevistar → renombrar → adoptar
 *             → verificar → limpiar origen → cerrar ventana) → estado final.
 *
 * Invariantes:
 *  - Solo se adoptan IEEE que ya existen en la BD para ese pack.
 *  - `devices.antenna_id` es la verdad; el pack solo cambia al completar.
 *  - Un dispositivo ajeno que se une a la antena no se adopta: se audita.
 *  - El motor avanza aunque el panel esté cerrado (`tick()` desde el worker).
 *  - El pack queda `PARTIAL` si algo no aparece; el reintento solo espera a los
 *    que faltan. Nunca se marca completo en falso.
 *  - El mapa se escribe en lote (un backup) y se reinicia solo el spool.
 */
final class ZigbeePackTransferService
{
    private const PAIRING_SECONDS = 240;
    private const VERIFY_SECONDS = 60;
    private const ZIGBEE_KINDS = ['PROXIMITY', 'PRESENCE', 'SWITCH'];
    /**
     * F153: dispositivos que duermen y no pueden demostrar por push que siguen
     * emparejados. Se les pide una acción física y no se dan por buenos solos.
     */
    private const PHYSICAL_PROOF_KINDS = ['PROXIMITY'];
    /** F153: margen total para conseguir el dato real antes de dar por parcial. */
    private const VERIFY_GRACE_SECONDS = 180;
    /** F153: reverificación diferida tras terminar (segundos desde la adopción). */
    private const RECHECK_DELAYS = [20, 60, 180];
    /** F153: aviso de transferencias seguidas sobre el mismo pack. */
    private const RECENT_TRANSFER_SECONDS = 300;
    /**
     * F153.1: tope de reintentos de la limpieza del origen. Con el tope se pasa
     * a `FAILED` (visible) en vez de reintentar para siempre.
     */
    private const MAX_CLEANUP_ATTEMPTS = 5;

    private PDO $pdo;
    private ZigbeeAntennaRepository $antennas;
    private ZigbeePackTransferRepository $transfers;
    private ZigbeeBridgeClient $bridge;
    private AntennaRuntimeConfig $runtime;
    private ZigbeeAntennaConnectivityService $connectivity;
    private string $apiDir;
    /** @var callable(string):void|null */
    private $restartUnit;

    public function __construct(
        PDO $pdo,
        ?ZigbeeAntennaRepository $antennas = null,
        ?ZigbeePackTransferRepository $transfers = null,
        ?ZigbeeBridgeClient $bridge = null,
        ?AntennaRuntimeConfig $runtime = null,
        ?callable $restartUnit = null,
        ?ZigbeeAntennaConnectivityService $connectivity = null
    ) {
        $this->pdo = $pdo;
        $this->antennas = $antennas ?? new ZigbeeAntennaRepository($pdo);
        $this->transfers = $transfers ?? new ZigbeePackTransferRepository($pdo);
        $this->bridge = $bridge ?? new ZigbeeBridgeClient();
        $this->runtime = $runtime ?? new AntennaRuntimeConfig();
        $this->apiDir = dirname(__DIR__, 3);
        $this->restartUnit = $restartUnit;
        $this->connectivity = $connectivity ?? new ZigbeeAntennaConnectivityService($this->apiDir);
    }

    /**
     * F153: transferencia recién terminada sobre el mismo pack.
     *
     * @return array{id:int,status:string,finished_at:?string,age_seconds:int}|null
     */
    private function recentTransfer(int $packId): ?array
    {
        $last = $this->transfers->lastFinishedByPack($packId);
        if ($last === null || $last->finishedAt === null || $last->finishedAt === '') {
            return null;
        }
        $ts = (int) (strtotime($last->finishedAt . ' UTC') ?: 0);
        if ($ts <= 0) {
            return null;
        }
        $age = time() - $ts;
        if ($age >= self::RECENT_TRANSFER_SECONDS) {
            return null;
        }
        return [
            'id' => $last->id,
            'status' => $last->status,
            'finished_at' => $last->finishedAt,
            'age_seconds' => max(0, $age),
        ];
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * Instrucciones de emparejamiento por tipo. Se muestran antes de aceptar y
     * durante la ventana: sin el dispositivo en modo emparejamiento no se une.
     *
     * @return array<string,array{kind:string,label:string,instruction:string}>
     */
    public static function pairingInstructions(): array
    {
        return [
            'PROXIMITY' => [
                'kind' => 'PROXIMITY',
                'label' => 'Sensor de puerta',
                'instruction' => 'Pulsa el botón de emparejamiento unos 5 s hasta que el LED parpadee.',
            ],
            'PRESENCE' => [
                'kind' => 'PRESENCE',
                'label' => 'Radar de presencia',
                'instruction' => 'Corta y vuelve a dar alimentación; el LED debe parpadear en azul.',
            ],
            'SWITCH' => [
                'kind' => 'SWITCH',
                'label' => 'Luz / relé',
                'instruction' => 'Mantén pulsado el botón unos 10 s hasta que el LED parpadee.',
            ],
        ];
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
        $zigbee = $this->zigbeeDevices($devices);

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

        $plans = ZigbeePackTransferPlanner::plan(
            (string) $pack['code'],
            $target->id,
            array_map(fn (array $d): array => $this->plannerDevice($d), $zigbee),
            $bridgeDevices,
            $this->mapTopics($target),
            $target->topicPrefix
        );
        $planById = [];
        foreach ($plans as $plan) {
            $planById[(int) $plan['device_id']] = $plan;
        }

        $fromAntennaId = $this->fromAntennaId($pack, $devices);
        $from = $fromAntennaId !== null ? $this->antennas->findById($fromAntennaId) : null;

        $items = [];
        $counts = ['total' => 0, 'ready' => 0, 'waiting' => 0, 'already' => 0, 'failed' => 0, 'repair' => 0];
        $kinds = [];
        $inTarget = [];
        foreach ($bridgeDevices as $entry) {
            $ieee = strtolower((string) ($entry['ieee_address'] ?? ''));
            if ($ieee !== '') {
                $inTarget[$ieee] = true;
            }
        }
        foreach ($zigbee as $device) {
            $plan = $planById[(int) $device['id']] ?? null;
            $status = $plan['status'] ?? ZigbeePackTransferPlanner::WAIT;
            $ieee = strtolower((string) $device['external_id']);
            $listed = isset($inTarget[$ieee]);
            $kinds[strtoupper((string) $device['kind'])] = true;
            $items[] = [
                'id' => (int) $device['id'],
                'label' => (string) ($device['label'] ?? ''),
                'kind' => (string) $device['kind'],
                'ieee' => (string) $device['external_id'],
                'friendly_name' => $plan['desired_friendly'] ?? null,
                'current_friendly' => $plan['current_friendly'] ?? null,
                'current_antenna_id' => $device['antenna_id'] !== null ? (int) $device['antenna_id'] : null,
                'current_antenna_name' => $device['antenna_name'] ?? null,
                // F153.2: la antena destino es la que manda; la BD puede decir
                // que el dispositivo está aquí y la antena no tenerlo.
                'listed_in_target' => $listed,
                'status' => $status === ZigbeePackTransferPlanner::ADOPT ? 'pending'
                    : ($status === ZigbeePackTransferPlanner::SKIP ? 'already' : $status),
                'error_code' => $plan['error_code'] ?? null,
                'error_message' => $plan['error_message'] ?? null,
                'instruction' => self::pairingInstructions()[strtoupper((string) $device['kind'])]['instruction'] ?? null,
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
            // Reparar = la BD lo asigna a esta antena y la antena no lo tiene.
            if (!$listed && $device['antenna_id'] !== null && (int) $device['antenna_id'] === $target->id) {
                $counts['repair']++;
            }
        }
        $repairInPlace = $counts['repair'] > 0;
        $isCurrentAntenna = $pack['antenna_id'] !== null && (int) $pack['antenna_id'] === $target->id;
        // "Ya está todo" es que la antena destino los liste, no que la BD lo diga.
        $allInTarget = $counts['total'] > 0 && $counts['already'] === $counts['total'];
        $onlyPendingAntenna = $pack['pending_antenna_id'] !== null
            && (int) $pack['pending_antenna_id'] === $target->id
            && !$isCurrentAntenna;

        $connectivity = $this->connectivity->forAntenna($target);
        $fromConnectivity = $from !== null ? $this->connectivity->forAntenna($from) : null;

        $warnings = [];
        if ($counts['failed'] > 0) {
            $warnings[] = 'Hay dispositivos con un problema que impide adoptarlos; revisa el detalle.';
        }
        if ($zigbee === []) {
            $warnings[] = 'El pack no tiene dispositivos Zigbee: se asignará la antena sin emparejar.';
        }
        if (!$connectivity['online']) {
            $warnings[] = 'La antena destino no está conectada: ' . (string) ($connectivity['detail'] ?? '');
        }
        if ($from !== null && !(bool) ($fromConnectivity['online'] ?? false)) {
            $warnings[] = 'La antena actual no está conectada: el cambio continuará y la retirada de sus '
                . 'dispositivos quedará pendiente hasta que vuelva.';
        }
        if ($from !== null && $from->id !== $target->id
            && strcasecmp((string) $from->coordinatorIeee, (string) $target->coordinatorIeee) === 0
            && (string) $from->coordinatorIeee !== ''
        ) {
            $warnings[] = 'La antena destino es la misma red que la actual: no hay nada que emparejar.';
        }

        // F153.2: reparar en la misma antena. Solo se piden los dispositivos que
        // la antena no tiene; el resto no se toca y no se hace un viaje doble.
        $repairSameAntenna = ($isCurrentAntenna || $onlyPendingAntenna) && $repairInPlace;
        if ($repairSameAntenna) {
            $warnings[] = 'Modo reparar: esta es la antena donde están los dispositivos del pack y falta ' . $counts['repair']
                . ' dispositivo(s). Solo se pedirá emparejar esos; los demás no se tocan.';
        } elseif (($isCurrentAntenna || $onlyPendingAntenna) && $allInTarget) {
            $warnings[] = 'Todos los dispositivos del pack ya están en esta antena: no hay nada que reparar.';
        }

        $recent = $this->recentTransfer($packId);
        $requiresRecentConfirmation = false;
        // En reparación en sitio no se pide confirmación por cambio reciente:
        // no hay cambio de antena.
        if ($recent !== null && !$repairSameAntenna) {
            $requiresRecentConfirmation = true;
            $warnings[] = 'Este pack cambió de antena hace ' . $recent['age_seconds'] . ' s (transferencia #'
                . $recent['id'] . ', ' . $recent['status'] . '). Espera unos minutos o confirma el cambio.';
        }

        $blocked = [];
        if (!$connectivity['online']) {
            $blocked[] = ['code' => 'antenna_offline', 'message' => (string) ($connectivity['detail'] ?? 'Antena no conectada')];
        }
        if ($active !== null) {
            $blocked[] = ['code' => 'transfer_in_progress', 'message' => 'Ya hay una transferencia en curso para este pack'];
        }

        $instructions = [];
        foreach (array_keys($kinds) as $kind) {
            if (isset(self::pairingInstructions()[$kind])) {
                $instructions[] = self::pairingInstructions()[$kind];
            }
        }

        return [
            'pack' => $this->packPayload($pack),
            'from_antenna' => $from?->toArray(),
            'from_connectivity' => $fromConnectivity,
            'to_antenna' => $this->antennaPayload($target) + ['connectivity' => $connectivity],
            'devices' => $items,
            'counts' => $counts,
            'warnings' => $warnings,
            'blocked' => $blocked,
            'pairing_instructions' => $instructions,
            'requires_confirmation' => $zigbee !== [],
            'assign_only' => $zigbee === [],
            'active_transfer_id' => $active?->id,
            'requires_recent_confirmation' => $requiresRecentConfirmation,
            'recent_transfer' => $repairSameAntenna ? null : $recent,
            'repair' => $repairSameAntenna,
            'is_current_antenna' => $isCurrentAntenna,
            'nothing_to_repair' => ($isCurrentAntenna || $onlyPendingAntenna) && $allInTarget,
            'can_start' => $active === null
                && (bool) $connectivity['online']
                && !$allInTarget
                && ($counts['ready'] + $counts['waiting'] + $counts['already'] > 0 || $zigbee === []),
            'pairing_seconds' => self::PAIRING_SECONDS,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function start(
        int $packId,
        int $targetAntennaId,
        ?string $createdBy = null,
        bool $pairingConfirmed = false,
        bool $recentConfirmed = false
    ): array {
        $pack = $this->packOrFail($packId);
        $target = $this->antennaOrFail($targetAntennaId);
        if (!$target->enabled) {
            throw new ApiException(409, 'antenna_disabled', 'La antena destino está deshabilitada');
        }

        $isCurrentAntenna = $pack['antenna_id'] !== null && (int) $pack['antenna_id'] === $target->id;
        $isPendingAntenna = $pack['pending_antenna_id'] !== null
            && (int) $pack['pending_antenna_id'] === $target->id;
        $repairTarget = $isCurrentAntenna || $isPendingAntenna;

        // F153.2: reparar en la antena del pack no es un cambio de antena, así
        // que no se aplica el freno de cambios seguidos.
        if (!$recentConfirmed && !$repairTarget) {
            $recent = $this->recentTransfer($packId);
            if ($recent !== null) {
                throw new ApiException(
                    409,
                    'recent_transfer',
                    'Este pack cambió de antena hace ' . $recent['age_seconds']
                    . ' s; espera o confirma el cambio (confirm_recent)',
                    ['recent_transfer' => $recent]
                );
            }
        }

        $connectivity = $this->connectivity->forAntenna($target);
        if (!(bool) $connectivity['online']) {
            throw new ApiException(
                409,
                'antenna_offline',
                'La antena destino no está conectada: ' . (string) ($connectivity['detail'] ?? '')
            );
        }

        $active = $this->transfers->findActiveByPack($packId);
        if ($active !== null) {
            if ($active->toAntennaId === $target->id) {
                return $this->status($active->id);
            }
            throw new ApiException(409, 'transfer_in_progress', 'El pack ya tiene una transferencia activa a otra antena');
        }

        $devices = $this->packDevices($packId);
        $zigbee = $this->zigbeeDevices($devices);

        // Sin dispositivos Zigbee solo se asigna la antena: no hay ventana.
        if ($zigbee === []) {
            $this->setPackAntenna($packId, $target->id);
            return [
                'assigned' => true,
                'pack' => $this->packPayload($this->packOrFail($packId)),
                'to_antenna' => $this->antennaPayload($target),
            ];
        }

        // F153.2: se planifica antes de abrir la ventana. Así "reparar en la
        // antena actual" no abre 240 s si no hay nada que reparar y el estado
        // "ya estaba" sale de la antena real, no de la BD.
        $bridgeDevices = [];
        try {
            $bridgeDevices = $this->bridge->devices($target);
        } catch (Throwable) {
            // El motor lo reintentará; no bloquea la apertura de la ventana.
        }
        $plans = ZigbeePackTransferPlanner::plan(
            (string) $pack['code'],
            $target->id,
            array_map(fn (array $d): array => $this->plannerDevice($d), $zigbee),
            $bridgeDevices,
            $this->mapTopics($target),
            $target->topicPrefix
        );
        $planById = [];
        $needsWork = 0;
        foreach ($plans as $plan) {
            $planById[(int) $plan['device_id']] = $plan;
            if (($plan['status'] ?? '') !== ZigbeePackTransferPlanner::SKIP) {
                $needsWork++;
            }
        }
        if ($repairTarget && $needsWork === 0) {
            throw new ApiException(
                409,
                'nothing_to_repair',
                'Todos los dispositivos del pack están en esta antena: no hay nada que reparar'
            );
        }

        if (!$pairingConfirmed) {
            throw new ApiException(
                409,
                'pairing_not_confirmed',
                'Confirma que todos los dispositivos del pack están en modo emparejamiento antes de abrir la ventana'
            );
        }

        try {
            $packing = $this->bridge->setPermitJoin($target, self::PAIRING_SECONDS);
        } catch (Throwable $e) {
            $this->markProbe($target, false, $e->getMessage());
            throw new ApiException(502, 'antenna_unreachable', 'No se pudo abrir el emparejamiento: ' . $e->getMessage());
        }
        if (!$packing['ok']) {
            throw new ApiException(502, 'pairing_failed', 'La antena no confirmó el emparejamiento: ' . $packing['raw']);
        }

        $fromAntennaId = $this->fromAntennaId($pack, $devices);
        $now = gmdate('Y-m-d H:i:s.v');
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
        $this->transfers->update($transferId, [
            'phase' => ZigbeePackTransferEnginePlanner::PHASE_WINDOW_OPENING,
            'pairing_confirmed_at' => $now,
            'window_opened_at' => $now,
        ]);

        foreach ($zigbee as $device) {
            $deviceId = (int) $device['id'];
            $meta = is_array($device['meta'] ?? null) ? $device['meta'] : [];
            $plan = $planById[$deviceId] ?? null;
            // F153.2: "ya está" solo si la antena destino lo lista de verdad. La
            // BD puede decir que sí y la antena no tenerlo (dispositivo perdido).
            $already = $plan !== null && ($plan['status'] ?? '') === ZigbeePackTransferPlanner::SKIP;
            $this->transfers->addDevice(
                $transferId,
                $deviceId,
                (string) $device['external_id'],
                (string) $device['kind'],
                $device['antenna_id'] !== null ? (int) $device['antenna_id'] : null,
                $already ? 'SKIPPED' : 'PENDING'
            );
            $this->pdo->prepare(
                'UPDATE zigbee_pack_transfer_devices
                    SET source_friendly = :s, target_friendly = :t, phase = :p
                  WHERE transfer_id = :tid AND device_id = :did'
            )->execute([
                ':s' => isset($meta['friendly_name']) ? (string) $meta['friendly_name'] : null,
                ':t' => $plan['desired_friendly'] ?? null,
                ':p' => $already
                    ? ZigbeePackTransferEnginePlanner::D_ADOPTED
                    : ZigbeePackTransferEnginePlanner::D_PENDING,
                ':tid' => $transferId,
                ':did' => $deviceId,
            ]);
            $this->event($transferId, [
                'device_id' => $deviceId,
                'phase' => $already
                    ? ZigbeePackTransferEnginePlanner::D_ADOPTED
                    : ZigbeePackTransferEnginePlanner::D_PENDING,
                'level' => 'info',
                'code' => $already ? 'device_already_on_target' : 'device_queued',
                'message' => $already
                    ? 'ya estaba en la antena destino'
                    : 'en cola: pon el dispositivo en modo emparejamiento',
            ]);
        }

        $this->pdo->prepare(
            "UPDATE device_packs SET pending_antenna_id = :a, antenna_state = 'IN_PROGRESS' WHERE id = :id"
        )->execute([':a' => $target->id, ':id' => $packId]);

        if (($packing['confirmed'] ?? null) === false) {
            $this->event($transferId, [
                'phase' => ZigbeePackTransferEnginePlanner::PHASE_WINDOW_OPENING,
                'level' => 'warn',
                'code' => 'window_open_unconfirmed',
                'message' => 'la antena no confirma aún la ventana; se reintentará durante el proceso',
            ]);
        }

        $this->event($transferId, [
            'phase' => ZigbeePackTransferEnginePlanner::PHASE_WINDOW_OPENING,
            'level' => 'ok',
            'code' => 'transfer_started',
            'message' => 'ventana de emparejamiento abierta en ' . $target->externalName,
            'data' => [
                'pairing_seconds' => self::PAIRING_SECONDS,
                'confirmed_by_antenna' => $packing['confirmed'] ?? null,
            ],
        ]);

        $this->transfers->update($transferId, [
            'phase' => ZigbeePackTransferEnginePlanner::PHASE_WAITING,
            'window_opened_at' => $now,
        ]);

        return $this->status($transferId);
    }

    /**
     * Lectura del estado. No muta nada: el motor es quien avanza.
     *
     * @return array<string,mixed>
     */
    public function status(int $transferId): array
    {
        $transfer = $this->transfers->findById($transferId);
        if ($transfer === null) {
            throw new ApiException(404, 'not_found', 'Transferencia no encontrada');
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
        if (!in_array($transfer->status, ['PARTIAL', 'FAILED', 'DEGRADED'], true)) {
            throw new ApiException(409, 'transfer_not_retryable', 'La transferencia no se puede reintentar');
        }
        $target = $this->antennaOrFail($transfer->toAntennaId);
        $connectivity = $this->connectivity->forAntenna($target);
        if (!(bool) $connectivity['online']) {
            throw new ApiException(
                409,
                'antenna_offline',
                'La antena destino no está conectada: ' . (string) ($connectivity['detail'] ?? '')
            );
        }

        // F153.2: también se reintentan los que quedaron adoptados pero se
        // perdieron (`LOST`). Antes el reintento los daba por buenos.
        $pending = array_values(array_filter($transfer->devices, static function (array $row): bool {
            $status = (string) $row['status'];
            $verify = strtoupper((string) ($row['verify_state'] ?? ''));
            return !in_array($status, ['ADOPTED', 'SKIPPED'], true)
                || $verify === 'LOST';
        }));
        if ($pending === []) {
            return $this->statusPayload($transfer);
        }

        try {
            $res = $this->bridge->setPermitJoin($target, self::PAIRING_SECONDS);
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
                'phase' => ZigbeePackTransferEnginePlanner::D_PENDING,
                'error_code' => null,
                'error_message' => null,
                'detected_at' => null,
                'adopted_at' => null,
                'joined_at' => null,
                'interviewed_at' => null,
                'renamed_at' => null,
                'mapped_at' => null,
                'verified_at' => null,
                'verify_state' => 'PENDING',
                'listed_at' => null,
                'live_at' => null,
                'left_at' => null,
                'source_cleanup_state' => 'PENDING',
                'source_cleanup_error' => null,
                'source_cleanup_attempts' => 0,
            ]);
        }
        $now = gmdate('Y-m-d H:i:s.v');
        $this->transfers->update($transferId, [
            'status' => 'IN_PROGRESS',
            'phase' => ZigbeePackTransferEnginePlanner::PHASE_WAITING,
            'attempts' => $transfer->attempts + 1,
            'deadline_at' => gmdate('Y-m-d H:i:s.v', time() + self::PAIRING_SECONDS),
            'window_closed' => 0,
            'close_requested' => 0,
            'window_closed_confirmed_at' => null,
            'finished_at' => null,
            'pairing_confirmed_at' => $now,
            'window_opened_at' => $now,
            // F153.2: se reinicia la reverificación diferida.
            'recheck_at' => null,
            'recheck_count' => 0,
        ]);
        $this->pdo->prepare(
            "UPDATE device_packs SET pending_antenna_id = :a, antenna_state = 'IN_PROGRESS' WHERE id = :id"
        )->execute([':a' => $target->id, ':id' => $transfer->packId]);

        $this->event($transferId, [
            'phase' => ZigbeePackTransferEnginePlanner::PHASE_WAITING,
            'level' => 'ok',
            'code' => 'transfer_retry',
            'message' => 'reintento abierto para ' . count($pending) . ' dispositivo(s)',
            'data' => ['attempts' => $transfer->attempts + 1],
        ]);

        return $this->status($transferId);
    }

    /**
     * Cierre pedido por el operador: el motor cierra la ventana y resuelve.
     *
     * @return array<string,mixed>
     */
    public function finish(int $transferId): array
    {
        $transfer = $this->transfers->findById($transferId);
        if ($transfer === null) {
            throw new ApiException(404, 'not_found', 'Transferencia no encontrada');
        }
        $this->transfers->update($transferId, ['close_requested' => 1]);
        $transfer = $this->transfers->findById($transferId) ?? $transfer;
        $transfer = $this->advance($transfer, true);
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
            'phase' => ZigbeePackTransferEnginePlanner::PHASE_DONE,
            'window_closed' => 1,
            'close_requested' => 1,
            'finished_at' => gmdate('Y-m-d H:i:s.v'),
        ]);
        $this->pdo->prepare(
            "UPDATE device_packs SET pending_antenna_id = NULL, antenna_state = 'STABLE' WHERE id = :id"
        )->execute([':id' => $transfer->packId]);
        $this->event($transferId, [
            'phase' => ZigbeePackTransferEnginePlanner::PHASE_DONE,
            'level' => 'warn',
            'code' => 'transfer_cancelled',
            'message' => 'transferencia cancelada por el operador',
        ]);

        return $this->statusPayload($this->transfers->findById($transferId) ?? $transfer);
    }

    // ─────────────────────────────────────────────────────────────────────
    // Motor
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Una pasada del motor: avanza las transferencias activas y reintenta las
     * limpiezas de origen que quedaron pendientes. Idempotente.
     *
     * @return array<string,mixed>
     */
    public function tick(): array
    {
        $report = ['transfers' => 0, 'completed' => 0, 'partial' => 0, 'cleanups' => 0, 'rechecks' => 0, 'errors' => 0];
        foreach ($this->transfers->listActive() as $transfer) {
            $report['transfers']++;
            try {
                $advanced = $this->advance($transfer);
                if ($advanced->status === 'COMPLETED') {
                    $report['completed']++;
                } elseif ($advanced->status === 'PARTIAL') {
                    $report['partial']++;
                }
            } catch (Throwable $e) {
                $report['errors']++;
            }
        }
        foreach ($this->transfers->dueForRecheck() as $transfer) {
            try {
                $this->recheck($transfer->id);
                $report['rechecks']++;
            } catch (Throwable $e) {
                $report['errors']++;
            }
        }
        $report['cleanups'] = $this->flushPendingCleanups();
        return $report;
    }

    /** Una pasada forzada para una transferencia concreta. */
    public function advanceById(int $transferId, bool $forceClose = false): ZigbeePackTransfer
    {
        $transfer = $this->transfers->findById($transferId);
        if ($transfer === null) {
            throw new ApiException(404, 'not_found', 'Transferencia no encontrada');
        }
        return $this->advance($transfer, $forceClose);
    }

    /**
     * F153: reverificación diferida de una transferencia ya terminada.
     *
     * Motivo: el 2026-11-24 el sensor de puerta de HOTEL1 se marcó `VERIFIED` y
     * `COMPLETED` y salió de la red 12 s después. El motor ahora relee la antena
     * a los 20/60/180 s: si un dispositivo ya no está (o hay un `device_leave`
     * posterior a su adopción), la transferencia pasa a `DEGRADED` y el pack a
     * `PARTIAL` en lugar de seguir diciendo que todo está bien.
     */
    public function recheck(int $transferId): ZigbeePackTransfer
    {
        $transfer = $this->transfers->findById($transferId);
        if ($transfer === null) {
            throw new ApiException(404, 'not_found', 'Transferencia no encontrada');
        }
        if (!in_array($transfer->status, ['COMPLETED', 'DEGRADED', 'PENDING_VERIFICATION', 'PARTIAL'], true)) {
            return $transfer;
        }
        $target = $this->antennas->findById($transfer->toAntennaId);
        if ($target === null) {
            return $transfer;
        }
        try {
            $lock = $this->lock($transfer->id);
        } catch (ApiException $e) {
            return $transfer;
        }

        try {
            $byIeee = [];
            $bridgeOk = true;
            try {
                foreach ($this->bridge->devices($target) as $entry) {
                    $ieee = strtolower((string) ($entry['ieee_address'] ?? ''));
                    if ($ieee !== '') {
                        $byIeee[$ieee] = $entry;
                    }
                }
            } catch (Throwable $e) {
                $bridgeOk = false;
            }
            if (!$bridgeOk) {
                // Sin lectura fiable no se degrada nada.
                $this->transfers->update($transfer->id, [
                    'recheck_at' => gmdate('Y-m-d H:i:s.v', time() + 60),
                    'recheck_count' => min(9, $transfer->recheckCount + 1),
                ]);
                return $this->transfers->findById($transfer->id) ?? $transfer;
            }

            $leaves = $this->bridgeLeavesSince($target, $transfer);
            foreach ($transfer->devices as $row) {
                if (!in_array(strtoupper((string) $row['status']), ['ADOPTED', 'SKIPPED'], true)) {
                    continue;
                }
                if (strtoupper((string) ($row['verify_state'] ?? '')) === 'LOST') {
                    continue;
                }
                $ieee = strtolower((string) $row['ieee']);
                $adoptedAt = (string) ($row['adopted_at'] ?? '');
                $adoptedTs = $adoptedAt !== '' ? (int) (strtotime($adoptedAt . ' UTC') ?: 0) : 0;
                $entry = $byIeee[$ieee] ?? null;
                $left = $this->deviceLeftSince($ieee, $leaves, $adoptedTs);
                $live = $this->deviceLiveSince((int) $row['device_id'], $row);

                if ($left !== null) {
                    $this->transfers->updateDevice((int) $row['id'], [
                        'verify_state' => 'LOST',
                        'left_at' => (string) ($row['left_at'] ?? '') !== '' ? $row['left_at'] : gmdate('Y-m-d H:i:s.v'),
                        'error_code' => 'device_lost',
                        'error_message' => 'salió de la red después de vincularse',
                    ]);
                    $this->eventOnce($transfer->id, 'lost:' . (int) $row['device_id'], [
                        'device_id' => (int) $row['device_id'],
                        'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                        'level' => 'error',
                        'code' => 'device_lost',
                        'message' => 'el dispositivo salió de la red después de vincularse',
                        'data' => ['ieee' => $ieee, 'left_at' => $left, 'source' => 'recheck'],
                    ]);
                    continue;
                }
                if ($live) {
                    if (!in_array(strtoupper((string) ($row['verify_state'] ?? '')), ['VERIFIED_LIVE', 'VERIFIED'], true)) {
                        $this->transfers->updateDevice((int) $row['id'], [
                            'verify_state' => 'VERIFIED_LIVE',
                            'verified_at' => gmdate('Y-m-d H:i:s.v'),
                            'live_at' => (string) ($row['live_at'] ?? '') !== '' ? $row['live_at'] : gmdate('Y-m-d H:i:s.v'),
                            'error_code' => null,
                            'error_message' => null,
                        ]);
                        $this->event($transfer->id, [
                            'device_id' => (int) $row['device_id'],
                            'phase' => ZigbeePackTransferEnginePlanner::D_VERIFIED,
                            'level' => 'ok',
                            'code' => 'device_verified_live',
                            'message' => 'confirmado con datos reales en la reverificación',
                        ]);
                    }
                    continue;
                }
                if ($entry === null) {
                    // Estaba dado por bueno y ha desaparecido de la antena.
                    if (in_array(strtoupper((string) ($row['verify_state'] ?? '')), ['VERIFIED_LIVE', 'VERIFIED', 'LISTED', 'AWAITING_PHYSICAL'], true)) {
                        $this->transfers->updateDevice((int) $row['id'], [
                            'verify_state' => 'LOST',
                            'left_at' => (string) ($row['left_at'] ?? '') !== '' ? $row['left_at'] : gmdate('Y-m-d H:i:s.v'),
                            'error_code' => 'device_vanished',
                            'error_message' => 'la antena ya no lo lista',
                        ]);
                        $this->eventOnce($transfer->id, 'vanished:' . (int) $row['device_id'], [
                            'device_id' => (int) $row['device_id'],
                            'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                            'level' => 'error',
                            'code' => 'device_vanished',
                            'message' => 'la antena ya no lista el dispositivo tras vincularlo',
                            'data' => ['ieee' => $ieee],
                        ]);
                    }
                }
            }

            $fresh = $this->transfers->findById($transfer->id) ?? $transfer;
            $lastAdoptedTs = 0;
            foreach ($fresh->devices as $row) {
                if (in_array(strtoupper((string) $row['status']), ['ADOPTED', 'SKIPPED'], true)
                    && (string) ($row['adopted_at'] ?? '') !== ''
                ) {
                    $lastAdoptedTs = max($lastAdoptedTs, (int) (strtotime((string) $row['adopted_at'] . ' UTC') ?: 0));
                }
            }
            $grace = $lastAdoptedTs > 0 && (time() - $lastAdoptedTs) > self::VERIFY_GRACE_SECONDS;
            $post = ZigbeePackTransferEnginePlanner::decidePostCheck($fresh->devices, $grace);
            $nextCount = $fresh->recheckCount + 1;
            $nextDelay = self::RECHECK_DELAYS[$nextCount] ?? null;

            $fields = [
                'recheck_count' => min(9, $nextCount),
                'recheck_at' => $nextDelay !== null ? gmdate('Y-m-d H:i:s.v', time() + $nextDelay) : null,
            ];
            if ($post['status'] !== $fresh->status) {
                $fields['status'] = $post['status'];
                $fields['phase'] = $post['phase'];
                $fields['finished_at'] = $fresh->finishedAt ?? gmdate('Y-m-d H:i:s.v');
                if ($post['status'] === 'COMPLETED') {
                    $this->setPackAntenna($fresh->packId, $target->id);
                } else {
                    $this->pdo->prepare(
                        "UPDATE device_packs SET pending_antenna_id = :a, antenna_state = :s WHERE id = :id"
                    )->execute([
                        ':a' => $target->id,
                        ':s' => $post['status'] === 'DEGRADED' ? 'DEGRADED' : 'PARTIAL',
                        ':id' => $fresh->packId,
                    ]);
                }
                $this->event($fresh->id, [
                    'phase' => $post['phase'],
                    'level' => $post['status'] === 'COMPLETED' ? 'ok'
                        : ($post['status'] === 'DEGRADED' ? 'error' : 'warn'),
                    'code' => match ($post['status']) {
                        'COMPLETED' => 'transfer_completed',
                        'DEGRADED' => 'transfer_degraded',
                        'PARTIAL' => 'transfer_partial',
                        default => 'transfer_pending_verification',
                    },
                    'message' => match ($post['status']) {
                        'COMPLETED' => 'verificación diferida: todo confirmado con datos reales',
                        'DEGRADED' => 'verificación diferida: ' . $post['lost'] . ' dispositivo(s) ya no están en la antena',
                        'PARTIAL' => 'verificación diferida: ' . $post['unverified'] . ' dispositivo(s) sin confirmar',
                        default => 'verificación diferida: esperando datos reales',
                    },
                ]);
            }
            $this->transfers->update($fresh->id, $fields);

            $updated = $this->transfers->findById($fresh->id) ?? $fresh;
            $summary = $this->resultSummary($updated, $target, $updated->status);
            $this->transfers->update($fresh->id, [
                'result_json' => json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            return $this->transfers->findById($fresh->id) ?? $updated;
        } finally {
            $this->unlock($lock);
        }
    }

    /**
     * Avanza una transferencia. Debe ser idempotente y seguro entre procesos.
     */
    private function advance(ZigbeePackTransfer $transfer, bool $forceClose = false): ZigbeePackTransfer    {
        if (!in_array($transfer->status, ['IN_PROGRESS', 'PARTIAL'], true)) {
            return $transfer;
        }

        $target = $this->antennas->findById($transfer->toAntennaId);
        if ($target === null) {
            $this->transfers->update($transfer->id, ['status' => 'FAILED', 'finished_at' => gmdate('Y-m-d H:i:s.v')]);
            return $this->transfers->findById($transfer->id) ?? $transfer;
        }

        try {
            $lock = $this->lock($transfer->id);
        } catch (ApiException $e) {
            // Otro proceso (worker u operador) lo está moviendo ahora mismo.
            return $transfer;
        }

        try {
            $deadline = $transfer->deadlineTimestamp();
            $windowExpired = $deadline !== null && time() >= $deadline;
            $closeRequested = $transfer->closeRequested || $forceClose;
            $forceClose = $closeRequested || $windowExpired;

            // 1) Snapshot de la antena y de sus eventos de bridge.
            $bridgeDevices = [];
            $bridgeOk = true;
            try {
                $bridgeDevices = $this->bridge->devices($target);
                $this->markProbe($target, true, null);
            } catch (Throwable $e) {
                $bridgeOk = false;
                $this->markProbe($target, false, $e->getMessage());
                $this->eventOnce($transfer->id, 'antenna_unreachable', [
                    'phase' => (string) $transfer->phase,
                    'level' => 'warn',
                    'code' => 'antenna_unreachable',
                    'message' => 'no se pudo leer la antena: ' . mb_substr($e->getMessage(), 0, 120),
                ]);
            }

            $joined = $this->bridgeEventsSince($target, $transfer);
            $leaves = $this->bridgeLeavesSince($target, $transfer);
            $byIeee = [];
            foreach ($bridgeDevices as $entry) {
                $ieee = strtolower((string) ($entry['ieee_address'] ?? ''));
                if ($ieee !== '') {
                    $byIeee[$ieee] = $entry;
                }
            }

            if ($bridgeOk) {
                $this->adoptForeignDevices($transfer, $byIeee, $joined);
            }

            // 2) Planificación por dispositivo.
            $openRows = array_values(array_filter($transfer->devices, static function (array $row): bool {
                return !in_array((string) $row['status'], ['FAILED', 'NOT_SEEN'], true);
            }));

            $plans = [];
            if ($openRows !== []) {
                $plans = ZigbeePackTransferPlanner::plan(
                    (string) $this->packRow($transfer->packId)['code'],
                    $target->id,
                    array_map(fn (array $row): array => $this->plannerDeviceFromTransfer($row), $openRows),
                    $bridgeDevices,
                    $this->mapTopics($target),
                    $target->topicPrefix
                );
            }
            $planByDevice = [];
            foreach ($plans as $plan) {
                $planByDevice[(int) $plan['device_id']] = $plan;
            }

            $adoptRows = [];
            $upserts = [];
            foreach ($openRows as $row) {
                $deviceId = (int) $row['device_id'];
                $ieee = strtolower((string) $row['ieee']);
                $status = strtoupper((string) $row['status']);
                $inBridge = isset($byIeee[$ieee]);
                $interviewComplete = $inBridge
                    && (bool) ($byIeee[$ieee]['interview_completed'] ?? false);
                $adoptedAt = (string) ($row['adopted_at'] ?? '');
                $adoptedTs = $adoptedAt !== '' ? (int) (strtotime($adoptedAt . ' UTC') ?: 0) : 0;
                $verifyExpired = $adoptedTs > 0 && (time() - $adoptedTs) > self::VERIFY_SECONDS;
                $graceExpired = $adoptedTs > 0 && (time() - $adoptedTs) > self::VERIFY_GRACE_SECONDS;
                $left = $this->deviceLeftSince($ieee, $leaves, $adoptedTs);
                $listed = $inBridge
                    && $interviewComplete
                    && (!array_key_exists('supported', $byIeee[$ieee]) || (bool) $byIeee[$ieee]['supported']);
                $live = $this->deviceLiveSince($deviceId, $row);
                $decision = ZigbeePackTransferEnginePlanner::decideDevice(
                    $row,
                    $planByDevice[$deviceId] ?? null,
                    [
                        'in_bridge' => $inBridge,
                        'interview_complete' => $interviewComplete,
                        'window_expired' => $windowExpired,
                        'force_close' => $forceClose,
                        'device_seen' => $live,
                        'live' => $live,
                        'listed' => $listed,
                        'left' => $left !== null,
                        'physical_required' => in_array(strtoupper((string) ($row['kind'] ?? '')), self::PHYSICAL_PROOF_KINDS, true),
                        'verify_expired' => $verifyExpired,
                        'bridge_ok' => $bridgeOk,
                    ]
                );
                if ($listed && (string) ($row['listed_at'] ?? '') === '') {
                    $this->transfers->updateDevice((int) $row['id'], ['listed_at' => gmdate('Y-m-d H:i:s.v')]);
                    $row['listed_at'] = gmdate('Y-m-d H:i:s.v');
                }
                if ($left !== null && (string) ($row['left_at'] ?? '') === '') {
                    $this->transfers->updateDevice((int) $row['id'], ['left_at' => gmdate('Y-m-d H:i:s.v')]);
                    $row['left_at'] = gmdate('Y-m-d H:i:s.v');
                }

                switch ($decision['action']) {
                    case 'detected':
                        $this->transfers->updateDevice((int) $row['id'], [
                            'status' => 'DETECTED',
                            'phase' => $decision['phase'],
                            'detected_at' => gmdate('Y-m-d H:i:s.v'),
                            'joined_at' => gmdate('Y-m-d H:i:s.v'),
                        ]);
                        $this->event($transfer->id, [
                            'device_id' => $deviceId,
                            'phase' => $decision['phase'],
                            'level' => 'ok',
                            'code' => 'device_joined',
                            'message' => 'dispositivo detectado en la antena nueva',
                        ]);
                        break;
                    case 'interview_incomplete':
                        if ($status !== 'DETECTED' || (string) ($row['phase'] ?? '') !== $decision['phase']) {
                            $this->transfers->updateDevice((int) $row['id'], [
                                'status' => 'DETECTED',
                                'phase' => $decision['phase'],
                                'detected_at' => $row['detected_at'] ?? gmdate('Y-m-d H:i:s.v'),
                                'joined_at' => $row['joined_at'] ?? gmdate('Y-m-d H:i:s.v'),
                                'error_code' => $decision['error_code'],
                                'error_message' => $decision['error_message'],
                            ]);
                            $this->event($transfer->id, [
                                'device_id' => $deviceId,
                                'phase' => $decision['phase'],
                                'level' => 'info',
                                'code' => 'interview_incomplete',
                                'message' => (string) $decision['error_message'],
                            ]);
                        }
                        break;
                    case 'rename':
                        $plan = $planByDevice[$deviceId] ?? null;
                        if ($plan === null) {
                            break;
                        }
                        $current = (string) ($plan['current_friendly'] ?? '');
                        $friendly = (string) $plan['desired_friendly'];
                        $rename = $this->bridge->rename($target, $current, $friendly);
                        if (!$rename['ok'] && !$rename['already_in_use']) {
                            $this->transfers->updateDevice((int) $row['id'], [
                                'status' => 'FAILED',
                                'phase' => ZigbeePackTransferEnginePlanner::D_FAILED,
                                'error_code' => 'rename_failed',
                                'error_message' => mb_substr($rename['raw'], 0, 255),
                            ]);
                            $this->event($transfer->id, [
                                'device_id' => $deviceId,
                                'phase' => ZigbeePackTransferEnginePlanner::D_FAILED,
                                'level' => 'error',
                                'code' => 'rename_failed',
                                'message' => 'no se pudo renombrar: ' . mb_substr($rename['raw'], 0, 160),
                            ]);
                            break;
                        }
                        $this->transfers->updateDevice((int) $row['id'], [
                            'phase' => ZigbeePackTransferEnginePlanner::D_RENAMED,
                            'renamed_at' => gmdate('Y-m-d H:i:s.v'),
                            'target_friendly' => $friendly,
                        ]);
                        $this->event($transfer->id, [
                            'device_id' => $deviceId,
                            'phase' => ZigbeePackTransferEnginePlanner::D_RENAMED,
                            'level' => 'ok',
                            'code' => 'device_renamed',
                            'message' => 'renombrado a ' . $friendly,
                        ]);
                        // Se adopta en la misma pasada siguiente.
                        $plan['current_friendly'] = $friendly;
                        $planByDevice[$deviceId] = $plan;
                        break;
                    case 'adopt':
                        $plan = $planByDevice[$deviceId] ?? null;
                        if ($plan === null) {
                            break;
                        }
                        $friendly = (string) $plan['desired_friendly'];
                        $adoptRows[] = ['row' => $row, 'plan' => $plan, 'friendly' => $friendly];
                        $upserts[ZigbeeAntennaNaming::topic($friendly, $target->topicPrefix)] =
                            ZigbeeAntennaNaming::mapEntry(
                                (string) $plan['ieee'],
                                (string) $plan['kind'],
                                self::planRadarModel($plan),
                                self::planRadarProfile($plan)
                            );
                        break;
                    case 'already':
                        $this->transfers->updateDevice((int) $row['id'], [
                            'status' => 'SKIPPED',
                            'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                            'verify_state' => 'VERIFIED',
                            'verified_at' => gmdate('Y-m-d H:i:s.v'),
                            'source_cleanup_state' => 'SKIPPED',
                        ]);
                        $this->event($transfer->id, [
                            'device_id' => $deviceId,
                            'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                            'level' => 'info',
                            'code' => 'device_already_on_target',
                            'message' => 'ya estaba en la antena destino',
                        ]);
                        break;
                    case 'verify':
                    case 'verify_live':
                        $this->transfers->updateDevice((int) $row['id'], [
                            'verify_state' => 'VERIFIED_LIVE',
                            'verified_at' => gmdate('Y-m-d H:i:s.v'),
                            'live_at' => (string) ($row['live_at'] ?? '') !== ''
                                ? $row['live_at'] : gmdate('Y-m-d H:i:s.v'),
                            'phase' => ZigbeePackTransferEnginePlanner::D_VERIFIED,
                            'error_code' => null,
                            'error_message' => null,
                        ]);
                        $this->event($transfer->id, [
                            'device_id' => $deviceId,
                            'phase' => ZigbeePackTransferEnginePlanner::D_VERIFIED,
                            'level' => 'ok',
                            'code' => 'device_verified',
                            'message' => 'la antena nueva lo lista y ya recibe datos reales del dispositivo',
                        ]);
                        break;
                    case 'listed':
                        $this->transfers->updateDevice((int) $row['id'], [
                            'verify_state' => 'LISTED',
                            'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                        ]);
                        $this->event($transfer->id, [
                            'device_id' => $deviceId,
                            'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                            'level' => 'info',
                            'code' => 'device_listed',
                            'message' => 'la antena nueva lo lista y está entrevistado; falta tráfico real',
                        ]);
                        break;
                    case 'await_physical':
                        $this->transfers->updateDevice((int) $row['id'], [
                            'verify_state' => 'AWAITING_PHYSICAL',
                            'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                            'error_code' => null,
                            'error_message' => null,
                        ]);
                        $this->eventOnce($transfer->id, 'await_physical:' . $deviceId, [
                            'device_id' => $deviceId,
                            'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                            'level' => 'warn',
                            'code' => 'awaiting_physical_proof',
                            'message' => 'abre y cierra el sensor para confirmar que sigue emparejado',
                        ]);
                        break;
                    case 'lost':
                        $this->transfers->updateDevice((int) $row['id'], [
                            'verify_state' => 'LOST',
                            'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                            'left_at' => (string) ($row['left_at'] ?? '') !== ''
                                ? $row['left_at'] : gmdate('Y-m-d H:i:s.v'),
                            'error_code' => 'device_lost',
                            'error_message' => 'salió de la red después de vincularse',
                        ]);
                        $this->event($transfer->id, [
                            'device_id' => $deviceId,
                            'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                            'level' => 'error',
                            'code' => 'device_lost',
                            'message' => 'el dispositivo salió de la red después de vincularse',
                            'data' => ['ieee' => $ieee, 'left_at' => $left],
                        ]);
                        break;
                    case 'unverified':
                        if ($verifyExpired && (string) ($row['verify_state'] ?? '') === 'PENDING') {
                            $this->transfers->updateDevice((int) $row['id'], ['verify_state' => 'UNVERIFIED']);
                            $this->event($transfer->id, [
                                'device_id' => $deviceId,
                                'phase' => (string) ($row['phase'] ?? ''),
                                'level' => 'warn',
                                'code' => 'device_unverified',
                                'message' => 'vinculado, pero aún no se ha visto tráfico suyo en la antena nueva',
                            ]);
                        }
                        break;
                    case 'fail':
                        $this->transfers->updateDevice((int) $row['id'], [
                            'status' => 'FAILED',
                            'phase' => ZigbeePackTransferEnginePlanner::D_FAILED,
                            'error_code' => $decision['error_code'],
                            'error_message' => $decision['error_message'],
                        ]);
                        $this->event($transfer->id, [
                            'device_id' => $deviceId,
                            'phase' => ZigbeePackTransferEnginePlanner::D_FAILED,
                            'level' => 'error',
                            'code' => (string) ($decision['error_code'] ?? 'plan_error'),
                            'message' => (string) ($decision['error_message'] ?? 'error'),
                        ]);
                        break;
                    case 'not_seen':
                        $this->transfers->updateDevice((int) $row['id'], [
                            'status' => 'NOT_SEEN',
                            'phase' => ZigbeePackTransferEnginePlanner::D_NOT_SEEN,
                            'error_code' => $decision['error_code'],
                            'error_message' => $decision['error_message'],
                        ]);
                        $this->event($transfer->id, [
                            'device_id' => $deviceId,
                            'phase' => ZigbeePackTransferEnginePlanner::D_NOT_SEEN,
                            'level' => 'error',
                            'code' => 'device_not_seen',
                            'message' => (string) $decision['error_message'],
                        ]);
                        break;
                    default:
                        break;
                }
            }

            // 3) Adopción en lote (BD + mapa) y reinicio del spool una vez.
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
                            'phase' => ZigbeePackTransferEnginePlanner::D_FAILED,
                            'error_code' => 'map_write_failed',
                            'error_message' => mb_substr($e->getMessage(), 0, 255),
                        ]);
                    }
                    $this->event($transfer->id, [
                        'phase' => ZigbeePackTransferEnginePlanner::PHASE_ADOPTING,
                        'level' => 'error',
                        'code' => 'adopt_batch_failed',
                        'message' => 'no se pudo escribir el mapa/BD: ' . mb_substr($e->getMessage(), 0, 160),
                    ]);
                }
            }

            // 4) Limpieza de la antena de origen de los dispositivos adoptados.
            $cleanupPending = $this->cleanupAdopted($transfer, $target);

            // 5) Cierre de ventana confirmado por la antena.
            $transfer = $this->transfers->findById($transfer->id) ?? $transfer;
            $everythingDone = array_filter($transfer->devices, static function (array $row): bool {
                return !in_array((string) $row['status'], ['ADOPTED', 'SKIPPED', 'FAILED', 'NOT_SEEN'], true);
            }) === [];

            // Con la antena ilegible no se puede decidir el final: se reintenta.
            if (!$bridgeOk && !$everythingDone) {
                $this->transfers->update($transfer->id, [
                    'phase' => (string) $transfer->phase,
                    'adopted_count' => count(array_filter($transfer->devices, static function (array $row): bool {
                        return in_array((string) $row['status'], ['ADOPTED', 'SKIPPED'], true);
                    })),
                ]);
                return $this->transfers->findById($transfer->id) ?? $transfer;
            }

            $closeWindowNow = $closeRequested
                || ($windowExpired && $everythingDone);
            $closePending = false;
            if ($closeWindowNow) {
                $closePending = !$this->closeWindowConfirmed($transfer, $target);
            } elseif ($everythingDone && (bool) ($this->bridgeInfoPermitJoin($target) ?? false)) {
                // Todo vinculado: no tiene sentido dejar la ventana abierta.
                $closePending = !$this->closeWindowConfirmed($transfer, $target);
            }

            // 6) Decisión global.
            $lastAdoptedTs = 0;
            foreach ($transfer->devices as $row) {
                if (in_array(strtoupper((string) $row['status']), ['ADOPTED', 'SKIPPED'], true)
                    && (string) ($row['adopted_at'] ?? '') !== ''
                ) {
                    $lastAdoptedTs = max($lastAdoptedTs, (int) (strtotime((string) $row['adopted_at'] . ' UTC') ?: 0));
                }
            }
            $graceExpired = $lastAdoptedTs > 0 && (time() - $lastAdoptedTs) > self::VERIFY_GRACE_SECONDS;

            $decision = ZigbeePackTransferEnginePlanner::decideTransfer($transfer->devices, [
                'window_expired' => $windowExpired,
                'force_close' => $closeRequested,
                'cleanup_pending' => $cleanupPending,
                'window_close_pending' => $closePending,
                'verify_grace_expired' => $graceExpired,
            ]);

            $this->transfers->update($transfer->id, [
                'phase' => $decision['phase'],
                'adopted_count' => $decision['adopted'] + $decision['skipped'],
            ]);

            if (in_array($decision['status'], ['COMPLETED', 'PARTIAL', 'PENDING_VERIFICATION', 'DEGRADED'], true)) {
                $this->finalize($transfer->id, $decision['status'], $target, $decision);
            }

            return $this->transfers->findById($transfer->id) ?? $transfer;
        } finally {
            $this->unlock($lock);
        }
    }

    /**
     * Cierra la ventana y comprueba con `bridge/info` que realmente se cerró.
     */
    private function closeWindowConfirmed(ZigbeePackTransfer $transfer, ZigbeeAntenna $target): bool
    {
        try {
            $res = $this->bridge->setPermitJoin($target, 0);
        } catch (Throwable $e) {
            $this->event($transfer->id, [
                'phase' => ZigbeePackTransferEnginePlanner::PHASE_WINDOW_CLOSING,
                'level' => 'warn',
                'code' => 'window_close_unconfirmed',
                'message' => 'no se pudo cerrar la ventana: ' . mb_substr($e->getMessage(), 0, 120),
            ]);
            return false;
        }
        $confirmed = $res['confirmed'] ?? null;
        if ($confirmed === false) {
            $this->transfers->update($transfer->id, [
                'window_closed' => 1,
                'window_closed_confirmed_at' => gmdate('Y-m-d H:i:s.v'),
            ]);
            $this->eventOnce($transfer->id, 'window_closed', [
                'phase' => ZigbeePackTransferEnginePlanner::PHASE_WINDOW_CLOSING,
                'level' => 'ok',
                'code' => 'window_closed',
                'message' => 'ventana de emparejamiento cerrada (confirmado por la antena)',
            ]);
            return true;
        }

        $this->eventOnce($transfer->id, 'window_close_unconfirmed', [
            'phase' => ZigbeePackTransferEnginePlanner::PHASE_WINDOW_CLOSING,
            'level' => 'warn',
            'code' => 'window_close_unconfirmed',
            'message' => 'la antena aún no confirma el cierre de la ventana; se reintentará',
        ]);
        $attempts = $this->countEvents($transfer->id, 'window_close_unconfirmed');
        $this->transfers->update($transfer->id, ['window_closed' => 1]);
        if ($attempts >= 5) {
            $this->event($transfer->id, [
                'phase' => ZigbeePackTransferEnginePlanner::PHASE_WINDOW_CLOSING,
                'level' => 'warn',
                'code' => 'window_close_expired',
                'message' => 'Z2M no confirmó el cierre; la ventana caducará sola',
            ]);
            return true;
        }
        return false;
    }

    private function countEvents(int $transferId, string $code): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM zigbee_pack_transfer_events WHERE transfer_id = :t AND code = :c'
        );
        $stmt->execute([':t' => $transferId, ':c' => $code]);
        return (int) $stmt->fetchColumn();
    }

    private function bridgeInfoPermitJoin(ZigbeeAntenna $target): ?bool
    {
        try {
            $info = $this->bridge->info($target);
        } catch (Throwable) {
            return null;
        }
        return isset($info['permit_join']) && is_bool($info['permit_join']) ? $info['permit_join'] : null;
    }

    /**
     * Retira del Z2M de origen los dispositivos ya adoptados.
     * Devuelve true si queda alguna limpieza pendiente.
     */
    private function cleanupAdopted(ZigbeePackTransfer $transfer, ZigbeeAntenna $target): bool
    {
        $pending = false;
        foreach ($transfer->devices as $row) {
            $status = strtoupper((string) $row['status']);
            $cleanup = strtoupper((string) ($row['source_cleanup_state'] ?? 'PENDING'));
            if (!in_array($status, ['ADOPTED', 'SKIPPED'], true)) {
                continue;
            }
            if (in_array($cleanup, ['DONE', 'SKIPPED', 'FAILED'], true)) {
                continue;
            }
            $result = $this->cleanupSource($row, $target);
            $this->applyCleanupResult($row, $result);
            // F153.6: el origen desconectado espera turno; no bloquea el cierre.
            if (!in_array($result['state'], ['DONE', 'SKIPPED', ZigbeePackTransferEnginePlanner::CLEANUP_AWAITING_SOURCE], true)) {
                $pending = true;
            }
            if ($result['changed']) {
                $this->event($transfer->id, [
                    'device_id' => (int) $row['device_id'],
                    'phase' => ZigbeePackTransferEnginePlanner::PHASE_SOURCE_CLEANUP,
                    'level' => $result['state'] === 'DONE' ? 'ok' : ($result['state'] === 'SKIPPED' ? 'info' : 'warn'),
                    'code' => 'source_cleanup_' . strtolower($result['state']),
                    'message' => $result['message'],
                ]);
            }
        }
        return $pending;
    }

    /** Reintenta limpiezas de transferencias ya cerradas. */
    private function flushPendingCleanups(): int
    {
        $count = 0;
        foreach ($this->transfers->pendingSourceCleanup() as $row) {
            $target = $this->antennas->findById((int) $row['to_antenna_id']);
            if ($target === null) {
                continue;
            }
            $result = $this->cleanupSource($row, $target);
            $this->applyCleanupResult($row, $result);
            $count++;
        }
        return $count;
    }

    /**
     * Persiste el veredicto de la limpieza. Los intentos solo cuentan cuando
     * de verdad se habló con la antena: esperar a que vuelva no los agota.
     *
     * @param array<string,mixed> $row
     * @param array{state:string,error:?string,changed:bool,attempted:bool,message:string} $result
     */
    private function applyCleanupResult(array $row, array $result): void
    {
        $fields = [
            'source_cleanup_state' => $result['state'],
            'source_cleanup_error' => $result['error'],
        ];
        if ($result['attempted'] ?? true) {
            $fields['source_cleanup_attempts'] = (int) ($row['source_cleanup_attempts'] ?? 0) + 1;
        }
        $this->transfers->updateDevice((int) $row['id'], $fields);
    }

    /**
     * @param array<string,mixed> $row
     * @return array{state:string,error:?string,changed:bool,attempted:bool,message:string}
     */
    private function cleanupSource(array $row, ZigbeeAntenna $target): array
    {
        $previous = strtoupper((string) ($row['source_cleanup_state'] ?? 'PENDING'));
        $attempts = (int) ($row['source_cleanup_attempts'] ?? 0);
        $fromId = isset($row['from_antenna_id']) && $row['from_antenna_id'] !== null
            ? (int) $row['from_antenna_id'] : null;
        if ($fromId === null || $fromId === $target->id) {
            return ['state' => 'SKIPPED', 'error' => null, 'changed' => $previous !== 'SKIPPED', 'attempted' => false, 'message' => 'sin antena de origen'];
        }
        $source = $this->antennas->findById($fromId);
        if ($source === null) {
            return ['state' => 'SKIPPED', 'error' => null, 'changed' => $previous !== 'SKIPPED', 'attempted' => false, 'message' => 'antena de origen inexistente'];
        }

        $ieee = strtolower((string) ($row['ieee'] ?? ''));
        $oldFriendly = trim((string) ($row['source_friendly'] ?? ''));

        $connectivity = $this->connectivity->forAntenna($source);
        if (!(bool) ($connectivity['online'] ?? false)) {
            // F153.6: un origen desconectado no se reintenta ni se abandona: el
            // cambio de antena sigue y la retirada queda ESPERANDO a que esa
            // antena vuelva. No cuenta como intento (no hay ninguno remoto).
            // Se retira ya del mapa local para que el spool de origen no siga
            // atribuyéndole tráfico de un dispositivo que ya vive en otra red.
            if ($oldFriendly !== '' && $ieee !== '') {
                try {
                    DeviceMapFile::removeMany($this->mapPath($source), [
                        ZigbeeAntennaNaming::topic($oldFriendly, $source->topicPrefix) => $ieee,
                    ]);
                    $this->restartSpool($source);
                } catch (Throwable) {
                    // Limpieza local best-effort.
                }
            }
            $reason = (string) ($connectivity['detail'] ?? 'antena de origen no conectada');
            return [
                'state' => ZigbeePackTransferEnginePlanner::CLEANUP_AWAITING_SOURCE,
                'error' => mb_substr('origen sin conexión: ' . $reason, 0, 255),
                'changed' => $previous !== ZigbeePackTransferEnginePlanner::CLEANUP_AWAITING_SOURCE,
                'attempted' => false,
                'message' => 'antena anterior desconectada (' . $reason . '): el cambio continúa; '
                    . 'la retirada se completará cuando vuelva',
            ];
        }

        $removed = false;
        try {
            $removed = $this->bridge->remove($source, $oldFriendly !== '' ? $oldFriendly : $ieee, true);
        } catch (Throwable $e) {
            return [
                'state' => 'DEFERRED',
                'error' => mb_substr($e->getMessage(), 0, 255),
                'changed' => $previous !== 'DEFERRED',
                'attempted' => true,
                'message' => 'limpieza del origen aplazada: ' . mb_substr($e->getMessage(), 0, 160),
            ];
        }

        // F153: el `ok` del request no demuestra nada. Se relee la antena de
        // origen y solo se da por limpio si el IEEE ya no está en su lista.
        $stillListed = null;
        try {
            $stillListed = false;
            foreach ($this->bridge->devices($source) as $entry) {
                if (strtolower((string) ($entry['ieee_address'] ?? '')) === $ieee) {
                    $stillListed = true;
                    break;
                }
            }
        } catch (Throwable) {
            $stillListed = null;
        }

        if ($oldFriendly !== '') {
            try {
                DeviceMapFile::removeMany($this->mapPath($source), [
                    ZigbeeAntennaNaming::topic($oldFriendly, $source->topicPrefix) => $ieee,
                ]);
                $this->restartSpool($source);
            } catch (Throwable) {
                // El mapa de origen es limpieza; no invalida la adopción.
            }
        }

        $verdict = ZigbeePackTransferEnginePlanner::decideCleanup(
            $stillListed,
            $removed,
            $attempts,
            self::MAX_CLEANUP_ATTEMPTS
        );
        return [
            'state' => $verdict['state'],
            'error' => $verdict['error'],
            // Solo se audita cuando cambia el estado: sin esto el motor escribía
            // un aviso cada pocos segundos (F153.1).
            'changed' => $verdict['state'] !== $previous,
            'attempted' => true,
            'message' => $verdict['message'],
        ];
    }

    /**
     * Escribe el estado final, el resumen para el panel y cierra la ventana.
     *
     * @param array<string,mixed> $decision
     */
    private function finalize(int $transferId, string $status, ZigbeeAntenna $target, array $decision): void
    {
        $transfer = $this->transfers->findById($transferId);
        if ($transfer === null) {
            return;
        }
        $recheckAt = null;
        if (in_array($status, ['PENDING_VERIFICATION', 'COMPLETED', 'DEGRADED'], true)) {
            $delay = self::RECHECK_DELAYS[min(max(0, $transfer->recheckCount), count(self::RECHECK_DELAYS) - 1)] ?? 60;
            $recheckAt = gmdate('Y-m-d H:i:s.v', time() + $delay);
        }
        if ($transfer->status !== $status) {
            $this->transfers->update($transferId, [
                'status' => $status,
                'adopted_count' => (int) $decision['adopted'] + (int) $decision['skipped'],
                'finished_at' => gmdate('Y-m-d H:i:s.v'),
                'window_closed' => 1,
                'phase' => ZigbeePackTransferEnginePlanner::PHASE_DONE,
                'recheck_at' => $recheckAt,
            ]);
        } elseif ($recheckAt !== null) {
            $this->transfers->update($transferId, ['recheck_at' => $recheckAt]);
        }

        if ($status === 'COMPLETED') {
            $this->setPackAntenna($transfer->packId, $target->id);
        } else {
            $this->pdo->prepare(
                "UPDATE device_packs
                    SET pending_antenna_id = :a, antenna_state = :s
                  WHERE id = :id"
            )->execute([
                ':a' => $target->id,
                ':s' => $status === 'DEGRADED' ? 'DEGRADED' : 'PARTIAL',
                ':id' => $transfer->packId,
            ]);
        }

        $fresh = $this->transfers->findById($transferId) ?? $transfer;
        $summary = $this->resultSummary($fresh, $target, $status);
        $this->transfers->update($transferId, [
            'result_json' => json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $level = match ($status) {
            'COMPLETED' => 'ok',
            'PENDING_VERIFICATION' => 'warn',
            'DEGRADED' => 'error',
            default => 'warn',
        };
        $message = match ($status) {
            'COMPLETED' => 'pack vinculado a la antena nueva y verificado con datos reales',
            'PENDING_VERIFICATION' => 'vinculado, pendiente de confirmar con datos reales',
            'DEGRADED' => 'algún dispositivo dejó de estar en la antena después de vincularlo',
            default => $summary['failed'] . ' dispositivo(s) no se vincularon',
        };
        $this->event($transferId, [
            'phase' => ZigbeePackTransferEnginePlanner::PHASE_DONE,
            'level' => $level,
            'code' => match ($status) {
                'COMPLETED' => 'transfer_completed',
                'PENDING_VERIFICATION' => 'transfer_pending_verification',
                'DEGRADED' => 'transfer_degraded',
                default => 'transfer_partial',
            },
            'message' => $message,
        ]);
    }

    /**
     * Resumen final legible. Alimenta el banner del panel y el informe.
     *
     * @return array<string,mixed>
     */
    private function resultSummary(ZigbeePackTransfer $transfer, ZigbeeAntenna $target, string $status): array
    {
        $devices = [];
        $adopted = 0;
        $skipped = 0;
        $failed = 0;
        $unverified = 0;
        $cleanupDone = 0;
        $cleanupPending = 0;
        $cleanupUnconfirmed = 0;
        $cleanupAwaiting = 0;
        $lost = 0;
        $awaiting = 0;
        foreach ($transfer->devices as $row) {
            $rowStatus = strtoupper((string) $row['status']);
            if ($rowStatus === 'ADOPTED') {
                $adopted++;
            } elseif ($rowStatus === 'SKIPPED') {
                $skipped++;
            } elseif (in_array($rowStatus, ['FAILED', 'NOT_SEEN'], true)) {
                $failed++;
            }
            $verifyState = strtoupper((string) ($row['verify_state'] ?? ''));
            if ($verifyState === 'UNVERIFIED') {
                $unverified++;
            } elseif ($verifyState === 'LOST') {
                $lost++;
            } elseif ($verifyState === 'AWAITING_PHYSICAL') {
                $awaiting++;
            }
            $cleanup = strtoupper((string) ($row['source_cleanup_state'] ?? 'PENDING'));
            if ($cleanup === 'DONE') {
                $cleanupDone++;
            } elseif ($cleanup === 'UNCONFIRMED') {
                // F153: no se puede decir "origen limpio" sin confirmación.
                $cleanupUnconfirmed++;
            } elseif ($cleanup === ZigbeePackTransferEnginePlanner::CLEANUP_AWAITING_SOURCE) {
                // F153.6: pendiente de que la antena de origen vuelva.
                $cleanupAwaiting++;
            } elseif (in_array($cleanup, ['PENDING', 'DEFERRED', 'FAILED'], true)
                && $rowStatus !== 'FAILED' && $rowStatus !== 'NOT_SEEN'
            ) {
                $cleanupPending++;
            }
            $devices[] = [
                'device_id' => (int) $row['device_id'],
                'kind' => (string) $row['kind'],
                'ieee' => (string) $row['ieee'],
                'label' => (string) ($row['label'] ?? ''),
                'status' => $rowStatus,
                'phase' => (string) ($row['phase'] ?? ''),
                'verify_state' => (string) ($row['verify_state'] ?? ''),
                'listed_at' => $row['listed_at'] ?? null,
                'live_at' => $row['live_at'] ?? null,
                'left_at' => $row['left_at'] ?? null,
                'source_cleanup_state' => $cleanup,
                'error_code' => $row['error_code'] ?? null,
                'error_message' => $row['error_message'] ?? null,
            ];
        }

        return [
            'status' => $status,
            'ok' => $status === 'COMPLETED',
            'adopted' => $adopted,
            'skipped' => $skipped,
            'failed' => $failed,
            'unverified' => $unverified,
            'lost' => $lost,
            'awaiting_physical' => $awaiting,
            'window_closed' => $transfer->windowClosed,
            'window_closed_confirmed_at' => $transfer->windowClosedConfirmedAt,
            'source_cleanup' => [
                'done' => $cleanupDone,
                'pending' => $cleanupPending,
                'unconfirmed' => $cleanupUnconfirmed,
                'awaiting_source' => $cleanupAwaiting,
            ],
            'from_antenna_id' => $transfer->fromAntennaId,
            'to_antenna_id' => $target->id,
            'to_antenna_name' => $target->externalName,
            'finished_at' => gmdate('Y-m-d H:i:s.v'),
            'devices' => $devices,
        ];
    }

    /**
     * Detecta IEEE que aparecen en la antena destino durante la ventana sin
     * pertenecer al pack. Los dispositivos que ya estaban antes no se avisan.
     *
     * @param array<string,array<string,mixed>> $byIeee
     * @param array<string,string> $joined ieee => instante (solo los aparecidos en la ventana)
     */
    private function adoptForeignDevices(ZigbeePackTransfer $transfer, array $byIeee, array $joined): void
    {
        $own = [];
        foreach ($transfer->devices as $row) {
            $own[strtolower((string) $row['ieee'])] = true;
        }
        foreach ($joined as $ieee => $at) {
            if (isset($own[$ieee]) || !isset($byIeee[$ieee])) {
                continue;
            }
            $friendly = (string) ($byIeee[$ieee]['friendly_name'] ?? $ieee);
            $this->eventOnce($transfer->id, 'foreign_device:' . $ieee, [
                'phase' => ZigbeePackTransferEnginePlanner::PHASE_WAITING,
                'level' => 'warn',
                'code' => 'foreign_device_joined',
                'message' => 'se unió un dispositivo ajeno (' . $friendly . '); no se adopta',
                'data' => ['ieee' => $ieee, 'friendly_name' => $friendly],
            ]);
        }
    }

    /**
     * F153: ¿ha enviado el dispositivo datos reales después de adoptarlo?
     *
     * Antes bastaba con que apareciera un `device_joined`/`announce` en el log
     * del bridge (…) y eso daba por verificado un sensor que 12 s después había
     * salido de la red. Ahora solo cuenta `devices.last_seen_at`, que únicamente
     * se actualiza con tráfico de datos del propio dispositivo.
     *
     * @param array<string,mixed> $row
     */
    private function deviceLiveSince(int $deviceId, array $row): bool
    {
        $adoptedAt = (string) ($row['adopted_at'] ?? '');
        if ($adoptedAt === '') {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT last_seen_at FROM devices WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $deviceId]);
        $seen = $stmt->fetchColumn();
        if (!is_string($seen) || $seen === '') {
            return false;
        }
        return strcmp($seen, $adoptedAt) >= 0;
    }

    /**
     * Eventos de bridge (fichero JSONL) desde que empezó la ventana.
     *
     * @return array<string,string>
     */
    private function bridgeEventsSince(ZigbeeAntenna $target, ZigbeePackTransfer $transfer): array
    {
        return ZigbeeBridgeEvents::joins($this->bridgeEventsPath($target), $this->windowSinceMs($transfer));
    }

    /**
     * F153: salidas de red vistas en la antena desde que empezó la ventana.
     *
     * @return array<string,array{ms:int,at:string}>
     */
    private function bridgeLeavesSince(ZigbeeAntenna $target, ZigbeePackTransfer $transfer): array
    {
        return ZigbeeBridgeEvents::leaves($this->bridgeEventsPath($target), $this->windowSinceMs($transfer));
    }

    private function bridgeEventsPath(ZigbeeAntenna $antenna): string
    {
        $path = ZigbeeAntennaConnectivityService::eventsFileFor($antenna->ingressStatusFile);
        if ($path === '') {
            return '';
        }
        return $path[0] === '/' ? $path : $this->apiDir . '/' . ltrim($path, '/');
    }

    private function windowSinceMs(ZigbeePackTransfer $transfer): int
    {
        return $transfer->windowOpenedAt !== null
            ? (int) (strtotime($transfer->windowOpenedAt . ' UTC') ?: 0) * 1000
            : 0;
    }

    /**
     * F153: ¿hay constancia de que el dispositivo salió de la red después de
     * adoptarlo? Devuelve el instante de la salida o null.
     *
     * @param array<string,array{ms:int,at:string}> $leaves
     */
    private function deviceLeftSince(string $ieee, array $leaves, int $adoptedTs): ?string
    {
        $leave = $leaves[$ieee] ?? null;
        if ($leave === null) {
            return null;
        }
        if ($adoptedTs > 0 && (int) floor($leave['ms'] / 1000) < $adoptedTs) {
            return null;
        }
        return (string) $leave['at'];
    }

    private function event(int $transferId, array $fields): void
    {
        $this->transfers->addEvent($transferId, $fields);
    }

    /** Evita repetir el mismo aviso en cada tick. */
    private function eventOnce(int $transferId, string $key, array $fields): void
    {
        static $seen = [];
        $id = $transferId . ':' . $key;
        if (isset($seen[$id])) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM zigbee_pack_transfer_events WHERE transfer_id = :t AND code = :c LIMIT 1'
        );
        $stmt->execute([':t' => $transferId, ':c' => (string) ($fields['code'] ?? $key)]);
        if ($stmt->fetchColumn() !== false) {
            $seen[$id] = true;
            return;
        }
        $seen[$id] = true;
        $this->transfers->addEvent($transferId, $fields);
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
                // F147.1: adoptar en la antena destino implica que el dispositivo
                // ya está instalado en su ubicación; se retira el modo banco.
                unset($meta['staging']);
                if (strtoupper((string) $plan['kind']) === 'PRESENCE') {
                    try {
                        $previousProfile = is_array($meta['radar_profile'] ?? null) ? $meta['radar_profile'] : null;
                        $meta['radar_profile'] = $resolver->resolve(
                            is_array($meta['identity'] ?? null) ? $meta['identity'] : null,
                            null,
                            $previousProfile
                        );
                    } catch (Throwable) {
                        // Never block adoption on the radar model catalog.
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
                    'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                    'detected_at' => gmdate('Y-m-d H:i:s.v'),
                    'adopted_at' => gmdate('Y-m-d H:i:s.v'),
                    'mapped_at' => gmdate('Y-m-d H:i:s.v'),
                    'target_friendly' => $friendly,
                    'verify_state' => 'PENDING',
                    'source_cleanup_state' => 'PENDING',
                    'error_code' => null,
                    'error_message' => null,
                ]);
                $this->event($transfer->id, [
                    'device_id' => $deviceId,
                    'phase' => ZigbeePackTransferEnginePlanner::D_ADOPTED,
                    'level' => 'ok',
                    'code' => 'device_adopted',
                    'message' => 'vinculado como ' . $friendly . ' en la antena nueva',
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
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

    /**
     * @param list<array<string,mixed>> $devices
     * @return list<array<string,mixed>>
     */
    private function zigbeeDevices(array $devices): array
    {
        return array_values(array_filter(
            $devices,
            static fn (array $d): bool => strtoupper((string) ($d['transport'] ?? '')) === 'ZIGBEE2MQTT'
                && in_array(strtoupper((string) ($d['kind'] ?? '')), self::ZIGBEE_KINDS, true)
        ));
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
            ...self::radarModelFields($meta),
        ];
    }

    /**
     * F147.1: modelo de radar conservado en el dispositivo. La transferencia lo
     * escribe en el mapa de la antena destino; sin él el mapper no traduce los
     * nombres del fabricante y el radar queda en `settings_missing`.
     *
     * @param array<string,mixed> $meta
     * @return array{radar_model?:string,radar_profile?:string}
     */
    private static function radarModelFields(array $meta): array
    {
        $profile = is_array($meta['radar_profile'] ?? null) ? $meta['radar_profile'] : [];
        $model = trim((string) ($profile['id'] ?? ''));
        $fields = $model !== '' ? ['radar_model' => $model, 'radar_profile' => $model] : [];
        return $fields;
    }

    /** @param array<string,mixed> $plan */
    private static function planRadarModel(array $plan): ?string
    {
        $model = trim((string) ($plan['radar_model'] ?? ''));
        return $model !== '' ? $model : null;
    }

    /** @param array<string,mixed> $plan */
    private static function planRadarProfile(array $plan): ?string
    {
        $profile = trim((string) ($plan['radar_profile'] ?? ''));
        return $profile !== '' ? $profile : null;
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
            ...self::radarModelFields($meta),
        ];
    }

    private function friendlyMatches(array $device, ZigbeeAntenna $target): bool
    {
        $meta = is_array($device['meta'] ?? null) ? $device['meta'] : [];
        $friendly = isset($meta['friendly_name']) ? trim((string) $meta['friendly_name']) : '';
        return $friendly !== '' && ($meta['topic'] ?? '') === ZigbeeAntennaNaming::topic($friendly, $target->topicPrefix);
    }

    /** @param array<string,mixed> $pack @param list<array<string,mixed>> $devices */
    /**
     * F153.2: el origen real de la limpieza es la antena en la que están los
     * dispositivos, no el último pack completado. Tras una transferencia
     * degradada `device_packs.antenna_id` puede apuntar a otra antena y la
     * limpieza acabaría en el sitio equivocado.
     */
    private function fromAntennaId(array $pack, array $devices): ?int
    {
        $counts = [];
        foreach ($devices as $device) {
            if ($device['antenna_id'] !== null) {
                $id = (int) $device['antenna_id'];
                $counts[$id] = ($counts[$id] ?? 0) + 1;
            }
        }
        if ($counts !== []) {
            arsort($counts);
            return (int) array_key_first($counts);
        }
        if (isset($pack['antenna_id']) && $pack['antenna_id'] !== null) {
            return (int) $pack['antenna_id'];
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
            'connectivity' => $this->connectivity->forAntenna($antenna),
        ];
    }

    /** @return array<string,mixed> */
    private function statusPayload(ZigbeePackTransfer $transfer): array
    {
        $pack = $this->packRow($transfer->packId);
        $from = $transfer->fromAntennaId !== null ? $this->antennas->findById($transfer->fromAntennaId) : null;
        $to = $this->antennas->findById($transfer->toAntennaId);
        $counts = [
            'expected' => $transfer->expectedCount,
            'adopted' => 0,
            'skipped' => 0,
            'pending' => 0,
            'failed' => 0,
            'verified' => 0,
            'verified_live' => 0,
            'listed' => 0,
            'awaiting_physical' => 0,
            'lost' => 0,
            'unverified' => 0,
            'cleanup_pending' => 0,
            'cleanup_unconfirmed' => 0,
            'cleanup_awaiting_source' => 0,
        ];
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
            $verify = strtoupper((string) ($row['verify_state'] ?? ''));
            if ($verify === 'VERIFIED_LIVE') {
                $counts['verified_live']++;
                $counts['verified']++;
            } elseif ($verify === 'VERIFIED') {
                $counts['verified']++;
            } elseif ($verify === 'LISTED') {
                $counts['listed']++;
            } elseif ($verify === 'AWAITING_PHYSICAL') {
                $counts['awaiting_physical']++;
            } elseif ($verify === 'LOST') {
                $counts['lost']++;
            } elseif ($verify === 'UNVERIFIED') {
                $counts['unverified']++;
            }
            $cleanup = strtoupper((string) ($row['source_cleanup_state'] ?? 'PENDING'));
            if ($cleanup === 'UNCONFIRMED') {
                $counts['cleanup_unconfirmed']++;
            }
            if ($cleanup === ZigbeePackTransferEnginePlanner::CLEANUP_AWAITING_SOURCE) {
                $counts['cleanup_awaiting_source']++;
            }
            if (in_array($cleanup, ['PENDING', 'DEFERRED', 'FAILED'], true)
                && in_array($status, ['ADOPTED', 'SKIPPED'], true)
            ) {
                $counts['cleanup_pending']++;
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
            'pairing_instructions' => self::pairingInstructions(),
            'events' => $this->transfers->listEvents($transfer->id, 200),
            'actions' => [
                'can_retry' => in_array($transfer->status, ['PARTIAL', 'FAILED', 'DEGRADED'], true)
                    && ($counts['pending'] + $counts['failed'] + $counts['lost']) > 0,
                'can_cancel' => $transfer->status === 'IN_PROGRESS' && $counts['adopted'] + $counts['skipped'] === 0,
                'can_finish' => $transfer->status === 'IN_PROGRESS',
                'can_recheck' => in_array($transfer->status, ['COMPLETED', 'DEGRADED', 'PENDING_VERIFICATION'], true),
                'can_view_report' => in_array($transfer->status, ['COMPLETED', 'PARTIAL', 'DEGRADED', 'PENDING_VERIFICATION'], true),
            ],
        ];
    }
}
