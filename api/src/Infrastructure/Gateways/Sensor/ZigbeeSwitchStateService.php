<?php
declare(strict_types=1);

namespace App\Infrastructure\Gateways\Sensor;

use App\Domain\Devices\Device;
use App\Domain\Devices\SwitchStateTruth;
use App\Domain\Devices\DeviceRepositoryInterface;
use InvalidArgumentException;

/**
 * Persists the confirmed state of a Zigbee SWITCH (F91/RF-147).
 *
 * Only an actual state report reaches this service; a command PUBACK is not a
 * physical confirmation. The merge keeps any existing meta (commands, model).
 */
final class ZigbeeSwitchStateService
{
    public function __construct(private DeviceRepositoryInterface $devices)
    {
    }

    /**
     * @return array{state:string,state_at:string}
     */
    public function apply(Device $device, string $state, string $occurredAt, bool $touchLiveness = true): array
    {
        if (!in_array($state, ['ON', 'OFF'], true)) {
            throw new InvalidArgumentException('Invalid SWITCH state');
        }

        $meta = is_array($device->meta) ? $device->meta : [];

        // A real report proves liveness even when it repeats the same value.
        // A retained/bootstrap report is not proof of current liveness.
        if ($touchLiveness) {
            $this->devices->updateLastSeen($device->id);
        }

        // Z2M emits 2–3 state reports per command. Once the confirmed state is
        // already the same, repeated reports must not rewrite meta (dedupe),
        // unless there is a stale "unreachable" marker to clear.
        $unchanged = ($meta['switch_state'] ?? null) === $state;
        $wasUnreachable = ($meta['switch_unreachable'] ?? false) === true
            || isset($meta['switch_unreachable_at'])
            || isset($meta['last_error']);
        if ($unchanged && !$wasUnreachable) {
            // F197/RF-F197.3: un reporte real repetido con hora nueva sigue
            // siendo evidencia física. Sin refrescar `switch_state_at`, un ON
            // posterior a una orden OFF se perdía como "duplicado" y la sala
            // se quedaba en PENDING para siempre. Los reportes retenidos o de
            // arranque (touchLiveness=false) no refrescan nada.
            $previousAt = isset($meta['switch_state_at']) ? (string) $meta['switch_state_at'] : null;
            $occurredMs = SwitchStateTruth::parseMs($occurredAt);
            $previousMs = SwitchStateTruth::parseMs($previousAt);
            $isNewer = $touchLiveness
                && $occurredMs !== null
                && ($previousMs === null || $occurredMs > $previousMs);

            if ($isNewer) {
                $meta['switch_state_at'] = $occurredAt;
                $meta['switch_state_source'] = 'ZIGBEE2MQTT';
                $this->devices->update($device->id, [
                    'meta_json' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }

            return [
                'state' => $state,
                'state_at' => (string) ($meta['switch_state_at'] ?? $occurredAt),
                'duplicate' => true,
                'refreshed' => $isNewer,
            ];
        }

        $meta['switch_state'] = $state;
        $meta['switch_state_at'] = $occurredAt;
        $meta['switch_state_source'] = 'ZIGBEE2MQTT';

        // Un reporte real demuestra que el dispositivo vuelve a estar
        // alcanzable: se limpia el bloqueo de comandos.
        unset(
            $meta['switch_unreachable'],
            $meta['switch_unreachable_at'],
            $meta['last_error'],
            $meta['last_error_at']
        );

        $this->devices->update($device->id, [
            'meta_json' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        return ['state' => $state, 'state_at' => $occurredAt, 'duplicate' => $unchanged];
    }
}
