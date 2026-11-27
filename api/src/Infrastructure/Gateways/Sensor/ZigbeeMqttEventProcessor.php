<?php
declare(strict_types=1);

namespace App\Infrastructure\Gateways\Sensor;

use App\Domain\Devices\Device;
use App\Domain\Devices\DeviceRepositoryInterface;
use App\Domain\Presence\DoorPolarity;
use App\Domain\Presence\PresenceEvent;
use App\Domain\Radar\RadarAssessment;
use App\Domain\Radar\RadarOccupancySignal;
use App\Domain\Radar\RadarStateStore;
use App\Domain\Radar\RadarStateUpdate;
use App\Domain\Radar\RadarTime;
use App\Domain\Presence\PresenceCaptureWindow;
use App\Domain\Presence\IotSessionService;
use App\Domain\Sensors\RadarDistanceReportRepository;
use App\Domain\Sensors\RadarPresenceReportRepository;
use App\Infrastructure\Radar\RadarIdentification;
use App\Infrastructure\Zigbee\RadarCalibrationConvergence;
use InvalidArgumentException;
use Throwable;

/** Resolves configured Zigbee identities and delegates state changes to the domain writer. */
final class ZigbeeMqttEventProcessor
{
    public function __construct(
        private DeviceRepositoryInterface $devices,
        private IotSessionService $iotSessions,
        private ?ZigbeeSwitchStateService $switchStates = null,
        private ?RadarDistanceReportRepository $distanceReports = null,
        private ?RadarPresenceReportRepository $presenceReports = null,
        private ?RadarCalibrationConvergence $calibrationConvergence = null,
        private ?RadarStateStore $radarStates = null,
        private ?PresenceCaptureWindow $capture = null,
        private ?RadarIdentification $radarIdentification = null
    ) {
        $this->switchStates ??= new ZigbeeSwitchStateService($devices);
    }

    /**
     * Persist a Zigbee2MQTT availability message as connectivity evidence only
     * (F92/RF-153.3). It never touches presence, door state or visits.
     *
     * @param array<string,mixed> $mapped Output from ZigbeeMqttMessageMapper.
     * @return array{status:string,reason?:string,state?:string}
     */
    /**
     * F139: ¿la trama aporta información nueva que merezca una fila?
     * Un marcador DP1 nuevo, una DP9 nueva o un cambio de ajustes sí; una
     * república cacheada no. La salud se sigue con el estado del radar.
     *
     * @param array<string,mixed> $meta
     * @return array{store:bool,reason:string}
     */
    private function materialHint(
        array $meta,
        string $sensor,
        int $roomId,
        ?RadarStateUpdate $update = null
    ): array {
        if ($sensor !== PresenceEvent::SENSOR_PRESENCE) {
            return ['store' => true, 'reason' => 'door_event'];
        }
        // Una ventana de captura guarda todo: calibración y pruebas guionizadas.
        if ($this->capture !== null && $this->capture->isActive($roomId)) {
            return ['store' => true, 'reason' => 'capture'];
        }
        if ($update !== null) {
            return [
                'store' => $update->material,
                'reason' => $update->material ? $update->reason : RadarStateUpdate::REASON_CACHED,
            ];
        }
        $presenceNew = ($meta['presence_report']['is_new'] ?? false) === true;
        $distanceNew = is_array($meta['distance_report'] ?? null)
            && ($meta['distance_report']['is_new'] ?? false) === true;
        if ($presenceNew || $distanceNew) {
            return ['store' => true, 'reason' => $presenceNew ? 'dp1_new' : 'dp9_new'];
        }
        return ['store' => false, 'reason' => 'cached'];
    }

    public function applyAvailability(array $mapped): array
    {
        $diagnostic = is_array($mapped['diagnostic'] ?? null) ? $mapped['diagnostic'] : null;
        if ($diagnostic === null || ($diagnostic['kind'] ?? null) !== 'availability') {
            return ['status' => 'ignored', 'reason' => 'not_availability'];
        }
        $state = strtolower(trim((string) ($diagnostic['state'] ?? '')));
        if (!in_array($state, ['online', 'offline'], true)) {
            return ['status' => 'discarded', 'reason' => 'invalid_availability'];
        }
        $externalId = (string) ($diagnostic['device_external_id'] ?? '');
        if ($externalId === '') {
            return ['status' => 'discarded', 'reason' => 'unknown_device'];
        }
        $device = $this->devices->findByExternalId($externalId);
        if ($device === null) {
            return ['status' => 'discarded', 'reason' => 'unknown_device'];
        }
        if ($device->transport !== Device::TRANSPORT_ZIGBEE2MQTT) {
            return ['status' => 'discarded', 'reason' => 'wrong_transport'];
        }
        $this->devices->updateOnlineState($device->id, $state === 'online');
        return ['status' => 'processed', 'state' => $state];
    }

    /**
     * @param array<string,mixed> $mappedEvent Output from ZigbeeMqttMessageMapper.
     * @return array{status:string,reason?:string,result?:array<string,mixed>}
     */
    public function process(array $mappedEvent, string $correlationId): array
    {
        if (($mappedEvent['provider'] ?? null) !== PresenceEvent::PROVIDER_ZIGBEE2MQTT) {
            throw new InvalidArgumentException('Unexpected event provider');
        }

        $meta = is_array($mappedEvent['meta'] ?? null) ? $mappedEvent['meta'] : [];
        $isBootstrap = (($meta['bootstrap'] ?? false) === true);

        $externalId = $mappedEvent['device_external_id'] ?? null;
        $sensor = $mappedEvent['sensor'] ?? null;
        if (!is_string($externalId) || !is_string($sensor)) {
            throw new InvalidArgumentException('Mapped event is missing device identity or sensor');
        }

        $device = $this->devices->findByExternalId($externalId);
        if ($device === null) {
            return ['status' => 'discarded', 'reason' => 'unknown_device'];
        }
        $expectedKind = match ($sensor) {
            'PROXIMITY' => Device::KIND_PROXIMITY,
            'PRESENCE' => Device::KIND_PRESENCE,
            'SWITCH' => Device::KIND_SWITCH,
            default => null,
        };
        if ($expectedKind === null || $device->kind !== $expectedKind) {
            return ['status' => 'discarded', 'reason' => 'device_kind_mismatch'];
        }

        // F147.1: dispositivo en banco (staging). Ya está de alta en su pack y
        // vinculado a su antena, pero todavía no gobierna la ocupación: sus
        // tramas no tocan iot_sessions, luz, visitas ni ocupaciones.
        if ($sensor === PresenceEvent::SENSOR_PRESENCE
            && is_array($device->meta)
            && ($device->meta['staging'] ?? false) === true) {
            return ['status' => 'discarded', 'reason' => 'staging_device'];
        }

        // F95/RF-162: normaliza la polaridad del contacto POR DISPOSITIVO antes
        // de tocar el dominio. La auditoría conserva el valor canónico previo y
        // la polaridad aplicada; el valor crudo ya está en meta.zigbee_value.
        if ($sensor === 'PROXIMITY') {
            $rawValue = (string) ($mappedEvent['value'] ?? '');
            $meta = is_array($mappedEvent['meta'] ?? null) ? $mappedEvent['meta'] : [];
            $meta['canonical_before_polarity'] = $rawValue;
            $meta['door_polarity'] = DoorPolarity::value($device->meta);
            $mappedEvent['meta'] = $meta;
            $mappedEvent['value'] = DoorPolarity::canonical($device->meta, $rawValue);
        }

        // F142: identificación del modelo de radar en la primera conexión (y
        // reconciliación si cambia la identidad Zigbee). No bloquea la ingesta.
        if ($sensor === 'PRESENCE' && $this->radarIdentification !== null) {
            try {
                $currentMeta = is_array($device->meta) ? $device->meta : [];
                $identity = [
                    'manufacturer' => $meta['manufacturer']
                        ?? ($currentMeta['identity']['manufacturer'] ?? null),
                    'model_id' => $meta['model_id']
                        ?? ($currentMeta['identity']['model_id'] ?? null),
                    'software_build_id' => $meta['software_build_id']
                        ?? ($currentMeta['identity']['software_build_id'] ?? null),
                ];
                $identified = $this->radarIdentification->identify($device, $currentMeta, $identity);
                $device->meta = is_array($identified['profile']) ? array_merge($currentMeta, ['radar_profile' => $identified['profile']]) : $currentMeta;
                if ($identified['changed']) {
                    error_log('[radar-identification] device=' . $device->id . ' profile=' . (string) ($identified['profile']['id'] ?? '?')
                        . ' status=' . (string) ($identified['profile']['status'] ?? '?')
                        . ' by=' . (string) ($identified['profile']['resolved_by'] ?? '?'));
                }
            } catch (Throwable $e) {
                error_log('[radar-identification] ' . $e->getMessage());
            }
        }

        // A retained/bootstrap message seeds state but is not a live transition.
        if ($isBootstrap && $sensor === 'PRESENCE') {
            return ['status' => 'discarded', 'reason' => 'bootstrap'];
        }

        if ($sensor === 'SWITCH') {
            $state = $this->switchStates->apply(
                $device,
                (string) ($mappedEvent['value'] ?? ''),
                (string) ($mappedEvent['occurred_at'] ?? ''),
                !$isBootstrap
            );
            return ['status' => $isBootstrap ? 'discarded' : 'processed', 'reason' => $isBootstrap ? 'bootstrap' : null, 'result' => ['switch' => $state]];
        }

        if ($device->packId === null) {
            return ['status' => 'discarded', 'reason' => 'device_without_pack'];
        }

        $roomId = $this->devices->resolveRoomId($device->id);
        if ($roomId === null || $roomId <= 0) {
            return ['status' => 'discarded', 'reason' => 'room_not_found'];
        }

        // F107/RF-231: evidencia de distancia separada del ciclo de presencia.
        // Es un hecho del radar, no una transición de estancia: no toca
        // iot_sessions, visitas, luces ni anomalías.
        $distanceIsNew = false;
        if ($this->distanceReports !== null
            && is_array($meta['distance_report'] ?? null)
            && !$isBootstrap) {
            $distanceIsNew = $this->distanceReports->record($device->id, $externalId, $roomId, $meta['distance_report']);
            $meta['distance_report']['is_new'] = $distanceIsNew;
        }

        // F111: evidencia del DP 1, separada de la fusion de presencia. Un
        // reporte del radar no es una transicion de estancia.
        if ($this->presenceReports !== null
            && is_array($meta['presence_report'] ?? null)
            && !$isBootstrap) {
            $isNewPresenceReport = $this->presenceReports->record(
                $device->id,
                $externalId,
                $roomId,
                $meta['presence_report']
            );
            // El borde no depende de `is_new` (un reintento devuelve false),
            // pero es evidencia útil para el panel y el diagnóstico.
            $meta['presence_report']['is_new'] = $isNewPresenceReport;
        }

        if ($isBootstrap && $sensor === 'PROXIMITY') {
            $result = $this->iotSessions->applyDoorBootstrap([
                'room_id' => $roomId,
                'sensor' => $sensor,
                'value' => (string) ($mappedEvent['value'] ?? ''),
                'provider' => PresenceEvent::PROVIDER_ZIGBEE2MQTT,
                'occurred_at' => (string) ($mappedEvent['occurred_at'] ?? ''),
                'source_event_id' => (string) ($mappedEvent['source_event_id'] ?? ''),
                'meta' => $meta,
            ], $correlationId);
            return ['status' => 'discarded', 'reason' => 'bootstrap', 'result' => $result];
        }

        // F139.1/RF-454: `devices.last_seen_at` no se escribe por cada trama.
        // La salud del radar vive en su estado; la proyección DB se actualiza
        // solo con hechos materiales o con la disponibilidad del dispositivo.

        // F125.2: el radar reporta su configuración en cada push. Si difiere de
        // la calibración guardada, se re-aplica sola. La convergencia nunca
        // bloquea la ingesta ni sustituye la calibración de la BD.
        if ($sensor === 'PRESENCE'
            && !$isBootstrap
            && $this->calibrationConvergence !== null
            && is_array($meta['settings'] ?? null)
            && $meta['settings'] !== []) {
            try {
                $this->calibrationConvergence->onReport(
                    $roomId,
                    (int) $device->id,
                    $externalId,
                    $meta['settings']
                );
            } catch (Throwable $e) {
                error_log('[radar-convergence] ' . $e->getMessage());
            }
        }

        // F97.3: identidad del sensor en el hecho auditado. Permite que la
        // proyección física quede ligada al dispositivo correcto.
        $meta['device_external_id'] = $externalId;

        // F139: estado único del radar. Se actualiza con CADA trama (incluidas
        // las republicaciones cacheadas, que prueban que el sensor sigue vivo)
        // en un fichero atómico, sin escribir en BD. El motor y el panel leen
        // este mismo resultado.
        $radarUpdate = null;
        if ($sensor === PresenceEvent::SENSOR_PRESENCE && $this->radarStates !== null) {
            try {
                // F142.1: los rasgos del modelo viajan al store para que la
                // política DP1/DP9 se evalúe igual en ingesta, motor y paneles.
                $radarTraits = null;
                if ($this->radarIdentification !== null) {
                    try {
                        $radarTraits = $this->radarIdentification
                            ->traitsFor(is_array($device->meta) ? $device->meta : [])
                            ->toArray();
                    } catch (Throwable $e) {
                        error_log('[radar-traits] ' . $e->getMessage());
                    }
                }
                $radarUpdate = $this->radarStates->ingest(
                    $device->id,
                    $roomId,
                    (string) ($mappedEvent['value'] ?? ''),
                    $meta,
                    RadarTime::toMs((string) ($mappedEvent['occurred_at'] ?? '')),
                    RadarTime::nowMs(),
                    $radarTraits !== null ? ['traits' => $radarTraits] : []
                );
            } catch (Throwable $e) {
                error_log('[radar-state] ' . $e->getMessage());
            }
        }

        $material = $this->materialHint($meta, $sensor, $roomId, $radarUpdate);
        // La liveness se actualiza con hechos reales (puerta, DP1 nuevo, DP9
        // nueva, cambio de configuración), nunca con republicaciones cacheadas.
        // Con 60 radares, un UPDATE por trama (~1,6 s) es inviable.
        if ($material['store']) {
            $this->devices->updateLastSeen($device->id);
        }

        $radarArray = $radarUpdate instanceof RadarStateUpdate
            ? $radarUpdate->assessment->toArray(RadarTime::nowMs())
            : null;
        if ($radarArray !== null) {
            $radarArray['state_revision'] = $radarUpdate->revision;
            $radarArray['store_reason'] = $radarUpdate->reason;
            $signal = RadarOccupancySignal::fromArray($radarArray);
            $radarArray = array_merge($radarArray, ['signal' => $signal->signal]);
            $radarArray['signal_reasons'] = $signal->reasons;
        }

        $event = [
            'room_id' => $roomId,
            'sensor' => $sensor,
            'value' => (string) ($mappedEvent['value'] ?? ''),
            'provider' => PresenceEvent::PROVIDER_ZIGBEE2MQTT,
            'occurred_at' => (string) ($mappedEvent['occurred_at'] ?? ''),
            'source_event_id' => (string) ($mappedEvent['source_event_id'] ?? ''),
            'meta' => $meta,
            'material' => $material,
            'radar' => $radarArray,
            // F181: identidad del radar que publica. Con dos radares en la
            // misma sala, el motor guarda el estado de cada uno por separado.
            'device_id' => $device->id,
            'device_external_id' => $externalId,
        ];

        $result = $this->iotSessions->processEvent($event, $correlationId);
        return ['status' => 'processed', 'result' => $result];
    }
}
