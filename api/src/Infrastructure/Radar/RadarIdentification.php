<?php
declare(strict_types=1);

namespace App\Infrastructure\Radar;

use App\Domain\Devices\Device;
use App\Domain\Devices\DeviceRepositoryInterface;

/**
 * RadarIdentification — F142.
 *
 * Identifica el modelo de radar en la primera conexión, sin intervención del
 * operador, y lo persiste en `devices.meta_json.radar_profile`:
 *
 *  - `identity`  : fabricante + model_id (+ build) que publica Zigbee2MQTT.
 *  - `conservative` : varias variantes con la misma identidad → se trabaja con
 *    la más conservadora hasta que la caracterización las separe.
 *  - `characterization` : evidencia real de episodios DP1/DP9.
 *
 * No bloquea la ingesta: si algo falla, el dispositivo sigue con su perfil
 * actual. Idempotente: solo escribe cuando el perfil cambia.
 */
final class RadarIdentification
{
    public function __construct(
        private DeviceRepositoryInterface $devices,
        private ?RadarModelRegistry $registry = null,
        private ?RadarProfileResolver $resolver = null
    ) {
        $this->registry ??= RadarModelRegistry::default();
        $this->resolver ??= new RadarProfileResolver($this->registry);
    }

    /**
     * Identifica (o re-identifica) un dispositivo si procede.
     *
     * @param array<string,mixed> $meta meta_json actual del dispositivo
     * @param array{manufacturer:?string,model_id:?string,software_build_id:?string}|null $identity
     * @return array{changed:bool,profile:array<string,mixed>}
     */
    public function identify(Device $device, array $meta, ?array $identity): array
    {
        $current = is_array($meta['radar_profile'] ?? null) ? $meta['radar_profile'] : null;
        // F142: sin identidad publicada no se adivina el modelo. Un radar en
        // marcha no puede degradarse a `generic-dp1` por una trama sin datos.
        if (trim((string) ($identity['manufacturer'] ?? '')) === '' && $current === null) {
            return ['changed' => false, 'profile' => ['id' => null, 'status' => 'unknown']];
        }
        if ($current !== null) {
            $reconciled = $this->resolver->reconcile($current, $identity);
            if ($reconciled === null) {
                return ['changed' => false, 'profile' => $current];
            }
            $meta['radar_profile'] = $reconciled;
            $this->devices->updateMeta($device->id, $meta);
            return ['changed' => true, 'profile' => $reconciled];
        }

        $profile = $this->resolver->resolve($identity);
        $meta['radar_profile'] = $profile;
        if (is_string($identity['manufacturer'] ?? null)) {
            $meta['identity'] = [
                'manufacturer' => $identity['manufacturer'],
                'model_id' => $identity['model_id'] ?? null,
                'software_build_id' => $identity['software_build_id'] ?? null,
                'seen_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ];
        }
        $this->devices->updateMeta($device->id, $meta);
        return ['changed' => true, 'profile' => $profile];
    }

    /**
     * Afina un perfil provisional con evidencia acumulada de episodios.
     *
     * @param array{episodes:int,with_distance:int} $evidence
     */
    public function characterize(Device $device, array $meta, array $evidence): ?array
    {
        $current = is_array($meta['radar_profile'] ?? null) ? $meta['radar_profile'] : null;
        if ($current === null || ($current['status'] ?? '') !== RadarProfileResolver::STATUS_PROVISIONAL) {
            return null;
        }
        $next = $this->resolver->characterize($current, $evidence);
        if ($next === $current) {
            return null;
        }
        $meta['radar_profile'] = $next;
        $this->devices->updateMeta($device->id, $meta);
        return $next;
    }

    /** @param array<string,mixed> $meta */
    public function traitsFor(array $meta): \App\Domain\Radar\RadarTraits
    {
        return $this->registry->traitsForDeviceMeta($meta);
    }

    /** @param array<string,mixed> $meta */
    public function modelFor(array $meta): \App\Domain\Radar\RadarModel
    {
        return $this->registry->forDeviceMeta($meta);
    }
}
