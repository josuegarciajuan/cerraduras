<?php
declare(strict_types=1);

namespace App\Domain\Devices;

use App\Domain\Presence\RoomAutomationPauseRepository;

use App\Domain\Rooms\Room;
use App\Domain\Rooms\RoomRepositoryInterface;
use App\Infrastructure\Gateways\Switch\SwitchGatewayFactory;
use App\Infrastructure\Gateways\Switch\SwitchGatewayInterface;
use App\Support\Clock;
use App\Support\Config;
use App\Support\Errors\ConflictException;/**
 * SwitchService: operations for the room light switch (Zigbee2MQTT) — RF-16/F122.
 *
 * Responsibilities:
 *   - turnOn(): find the SWITCH device for a room and turn it on.
 *   - turnOff(): find the SWITCH device for a room and turn it off.
 *   - getSwitchForRoom(): return the Switch device for a room (or null).
 *
 * Best-effort semantics: if no SWITCH device is registered for the room,
 * operations are no-ops (return OK) UNLESS the room has no pack at all
 * (409 room_without_pack). If the gateway fails, the error is
 * logged and returned but never thrown as an exception. This ensures that
 * switch failures never block the primary flow (QR validation, stay close).
 *
 * See design.md §2.4b, TSK-SW7.
 */
final class SwitchService
{
    private DeviceRepositoryInterface $devices;
    private RoomRepositoryInterface $rooms;

    public function __construct(
        DeviceRepositoryInterface $devices,
        RoomRepositoryInterface $rooms,
        private ?RoomAutomationPauseRepository $automationPause = null
    ) {
        $this->devices = $devices;
        $this->rooms   = $rooms;
    }

    /**
     * Turn on the switch for the given room (best-effort).
     *
     * @return array{ok:bool, provider:string, error:string|null}
     */
    public function turnOn(int $roomId, bool $force = false): array
    {
        if ($this->automationPause !== null && $this->automationPause->isPaused($roomId)) {
            return ['ok' => false, 'provider' => 'PAUSED', 'error' => 'automation_paused'];
        }
        if (!$force) {
            $unreachable = $this->unreachableResult($roomId);
            if ($unreachable !== null) {
                return $unreachable;
            }
        }
        $gateway = $this->resolveGateway($roomId);
        if ($gateway === null) {
            return $this->noSwitchResult();
        }
        // F197/RF-F197.3: la marca de la orden se captura ANTES de publicar.
        // Si se guardara después, un reporte que llegue durante la publicación
        // parecería anterior a su propia orden y la confirmación se perdería.
        $commandedAt = Clock::nowIsoUtcMillis();
        try {
            $result = $gateway->turnOn($roomId);
            if ($result['ok']) {
                $this->persistLastCommand($roomId, 'ON', $commandedAt);
            } else {
                error_log(sprintf(
                    '[SwitchService][WARNING] turnOn failed room=%d provider=%s error=%s',
                    $roomId,
                    (string) ($result['provider'] ?? 'UNKNOWN'),
                    (string) ($result['error'] ?? 'unknown')
                ));
            }
            return $result;
        } catch (\Throwable $e) {
            error_log('[SwitchService] turnOn failed for room ' . $roomId . ': ' . $e->getMessage());
            return ['ok' => false, 'provider' => $gateway->getProvider(), 'error' => $e->getMessage()];
        }
    }

    /**
     * Turn off the switch for the given room (best-effort).
     *
     * @return array{ok:bool, provider:string, error:string|null}
     */
    public function turnOff(int $roomId, bool $force = false): array
    {
        if ($this->automationPause !== null && $this->automationPause->isPaused($roomId)) {
            return ['ok' => false, 'provider' => 'PAUSED', 'error' => 'automation_paused'];
        }
        if (!$force) {
            $unreachable = $this->unreachableResult($roomId);
            if ($unreachable !== null) {
                return $unreachable;
            }
        }
        $gateway = $this->resolveGateway($roomId);
        if ($gateway === null) {
            return $this->noSwitchResult();
        }
        // F197/RF-F197.3: misma marca previa a la publicación que en turnOn().
        $commandedAt = Clock::nowIsoUtcMillis();
        try {
            $result = $gateway->turnOff($roomId);
            if ($result['ok']) {
                $this->persistLastCommand($roomId, 'OFF', $commandedAt);
            } else {
                error_log(sprintf(
                    '[SwitchService][WARNING] turnOff failed room=%d provider=%s error=%s',
                    $roomId,
                    (string) ($result['provider'] ?? 'UNKNOWN'),
                    (string) ($result['error'] ?? 'unknown')
                ));
            }
            return $result;
        } catch (\Throwable $e) {
            error_log('[SwitchService] turnOff failed for room ' . $roomId . ': ' . $e->getMessage());
            return ['ok' => false, 'provider' => $gateway->getProvider(), 'error' => $e->getMessage()];
        }
    }

    /**
     * F124/RF-344: encender la luz cuando una credencial válida abre la
     * habitación (QR de huésped, QR de llave, ficha NFC o QR maestro).
     *
     * Es el plan B cuando el sensor de puerta no emite `OPEN`: el encendido no
     * depende de ningún evento físico. Se omite en las salas especiales cuyo
     * encendido lo gobierna su propio flujo (almacén y timbrado), igual que el
     * encendido por apertura de puerta de `IotSessionService`.
     *
     * Best-effort: un fallo del switch nunca bloquea la validación ni la
     * apertura (se registra y se ignora).
     */
    public function turnOnForCredentialOpen(int $roomId, ?string $roomTypeCode): void
    {
        $code = strtoupper(trim((string) $roomTypeCode));
        if (in_array($code, ['ALMACEN_BEBIDAS', 'TIMBRADO'], true)) {
            return;
        }
        try {
            $this->turnOn($roomId);
        } catch (\Throwable $e) {
            error_log('[SwitchService] turnOnForCredentialOpen failed room=' . $roomId . ': ' . $e->getMessage());
        }
    }

    /**
     * Turn on the switch for the given pack (pack-based, no room required).
     *
     * @return array{ok:bool, provider:string, error:string|null}
     */
    public function turnOnByPack(int $packId): array
    {
        return $this->turnByPack($packId, true);
    }

    /**
     * Turn off the switch for the given pack (pack-based, no room required).
     *
     * @return array{ok:bool, provider:string, error:string|null}
     */
    public function turnOffByPack(int $packId): array
    {
        return $this->turnByPack($packId, false);
    }

    /**
     * Return the SWITCH device for a room, or null if none is registered.
     */
    public function getSwitchForRoom(int $roomId): ?Device
    {
        return $this->devices->findForRoomKind($roomId, Device::KIND_SWITCH);
    }

    /**
     * F134/F138: un SWITCH marcado como inalcanzable no debe recibir comandos
     * a ciegas (Z2M los entrega al broker pero fallan en el dispositivo y
     * llenan el log). Se reintenta una vez cada
     * SWITCH_UNREACHABLE_RECHECK_SECONDS; un reporte real limpia el flag en
     * ZigbeeSwitchStateService.
     *
     * @return array{ok:bool,provider:string,error:string|null}|null
     */
    private function unreachableResult(int $roomId): ?array
    {
        try {
            $device = $this->getSwitchForRoom($roomId);
            if ($device === null || !is_array($device->meta)) {
                return null;
            }
            if (($device->meta['switch_unreachable'] ?? false) !== true) {
                return null;
            }
            $rawAt = $device->meta['switch_unreachable_at'] ?? null;
            $at = is_string($rawAt) && $rawAt !== '' ? strtotime($rawAt) : false;
            if ($at === false) {
                // Flag sin marca temporal válida: no bloquear para siempre.
                return null;
            }
            $recheck = max(0, (int) (Config::getInt('SWITCH_UNREACHABLE_RECHECK_SECONDS', 21600) ?? 21600));
            if ((time() - $at) >= $recheck) {
                // Ventana de recheck: se permite un único intento.
                return null;
            }
            return ['ok' => false, 'provider' => 'ZIGBEE2MQTT', 'error' => 'switch_unreachable'];
        } catch (\Throwable $e) {
            error_log('[SwitchService] unreachable check failed room=' . $roomId . ': ' . $e->getMessage());
            return null;
        }
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Persist the last command sent to the switch in device.meta_json,
     * so the dashboard can reflect the real switch state.
     *
     * Best-effort: failures are logged but never thrown — the primary
     * flow (turn on/off) must not be blocked by metadata persistence.
     */
    private function persistLastCommand(int $roomId, string $command, ?string $commandedAt = null): void
    {
        try {
            $device = $this->getSwitchForRoom($roomId);
            if ($device === null) {
                return; // No switch registered — nothing to persist
            }

            $now      = $commandedAt ?? Clock::nowIsoUtcMillis();
            $existing = is_array($device->meta) ? $device->meta : [];
            $merged   = array_merge($existing, [
                'last_command' => $command,
                'commanded_at' => $now,
            ]);

            $this->devices->update($device->id, ['meta_json' => json_encode($merged, JSON_UNESCAPED_UNICODE)]);

            // NOTA (estado verídico): no se refresca last_seen_at aquí. Un comando
            // publicado a MQTT no prueba que el dispositivo físico esté conectado;
            // el estado real lo determina el push/availability de Zigbee2MQTT.
        } catch (\Throwable $e) {
            error_log('[SwitchService] persistLastCommand failed for room ' . $roomId . ': ' . $e->getMessage());
        }
    }

    /**
     * Resolve the appropriate switch gateway for the given room.
     * Returns null if the room has no SWITCH device registered.
     */
    private function resolveGateway(int $roomId): ?SwitchGatewayInterface
    {
        // Check if a SWITCH device is registered for this room (via pack)
        $device = $this->devices->findForRoomKind($roomId, Device::KIND_SWITCH);
        if ($device === null) {
            // Verify room has a pack assigned — if not, this is an error
            $room = $this->rooms->findById($roomId);
            if ($room !== null && $room->packId === null) {
                throw new ConflictException(
                    'room_without_pack',
                    'La habitación no tiene un pack de dispositivos asignado',
                    ['room_id' => $roomId]
                );
            }
            // Room has pack but no SWITCH in it → legitimate no-op
            return null;
        }

        $room = $this->rooms->findById($roomId);
        return SwitchGatewayFactory::make($room, $this->devices, $device);
    }

    /**
     * Default result when switch is not present in the pack (legitimate no-op).
     */
    private function noSwitchResult(): array
    {
        return ['ok' => true, 'provider' => 'NONE', 'error' => null];
    }

    /**
     * Shared pack-based turn logic: find SWITCH device in the pack and
     * send the command via the resolved gateway, bypassing any room lookup.
     */
    private function turnByPack(int $packId, bool $turnOn): array
    {
        $device = $this->devices->findOneByPackAndKind($packId, Device::KIND_SWITCH);
        if ($device === null) {
            return $this->noSwitchResult();
        }

        // Canonical model (F30): resolve the room from the pack, never from a
        // direct device room_id.
        $room = $this->rooms->findByPackId($packId);
        $gateway = SwitchGatewayFactory::make($room, $this->devices, $device);
        $action = $turnOn ? 'ON' : 'OFF';
        // F197/RF-F197.3: marca previa a la publicación (ver turnOn()).
        $commandedAt = Clock::nowIsoUtcMillis();

        try {
            $result = $turnOn ? $gateway->turnOnForDevice($device) : $gateway->turnOffForDevice($device);
            if ($result['ok']) {
                $this->persistLastCommandForDevice($device, $action, $commandedAt);
            } else {
                error_log(sprintf(
                    '[SwitchService][WARNING] %s failed pack=%d provider=%s error=%s',
                    $turnOn ? 'turnOnByPack' : 'turnOffByPack',
                    $packId,
                    (string) ($result['provider'] ?? 'UNKNOWN'),
                    (string) ($result['error'] ?? 'unknown')
                ));
            }
            return $result;
        } catch (\Throwable $e) {
            error_log('[SwitchService] turnByPack failed for pack ' . $packId . ': ' . $e->getMessage());
            return ['ok' => false, 'provider' => $gateway->getProvider(), 'error' => $e->getMessage()];
        }
    }

    /**
     * Persist last command for a specific Device (pack-based variant).
     */
    private function persistLastCommandForDevice(Device $device, string $command, ?string $commandedAt = null): void
    {
        try {
            $now      = $commandedAt ?? Clock::nowIsoUtcMillis();
            $existing = is_array($device->meta) ? $device->meta : [];
            $merged   = array_merge($existing, [
                'last_command' => $command,
                'commanded_at' => $now,
            ]);
            $this->devices->update($device->id, ['meta_json' => json_encode($merged, JSON_UNESCAPED_UNICODE)]);

            // NOTA (estado verídico): no refrescar last_seen_at en un comando cloud
            // "aceptado"; eso fabricaba falsos online. Ver persistLastCommand().
        } catch (\Throwable $e) {
            error_log('[SwitchService] persistLastCommandForDevice failed: ' . $e->getMessage());
        }
    }
}
