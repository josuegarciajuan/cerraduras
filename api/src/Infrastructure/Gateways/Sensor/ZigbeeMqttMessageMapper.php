<?php
declare(strict_types=1);

namespace App\Infrastructure\Gateways\Sensor;

use App\Domain\Presence\PresenceEvent;
use App\Domain\Radar\RadarModel;
use App\Domain\Sensors\RadarDistanceReport;
use App\Domain\Sensors\RadarPresenceReport;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use JsonException;

/**
 * Maps configured Zigbee2MQTT standard entities to canonical room sensor events.
 *
 * This class is transport- and database-independent. It intentionally contains
 * no model-specific assumptions: each device explicitly maps accepted values.
 */
final class ZigbeeMqttMessageMapper
{
    public const MAX_PAYLOAD_BYTES = 65536;
    private const ENTITIES = ['contact', 'occupancy', 'presence', 'state'];
    private const PROVIDER = PresenceEvent::PROVIDER_ZIGBEE2MQTT;

    private int $version;

    /** @var array<string,array{external_id:string,entities:array<string,array{sensor:string,values:array<string,string>}>}> */
    private array $devices;

    /** @var array<string,RadarModel> */
    private array $models = [];

    public function __construct(
        array $config,
        private string $topicPrefix = 'zigbee2mqtt',
        private ?\App\Infrastructure\Radar\RadarModelRegistry $registry = null
    ) {
        if (!$this->isValidTopic($topicPrefix)) {
            throw new InvalidArgumentException('Invalid MQTT topic prefix');
        }
        $version = $config['version'] ?? 1;
        if (!is_int($version) || !in_array($version, [1, 2], true)) {
            throw new InvalidArgumentException('Unsupported device map version');
        }
        $this->version = $version;
        // F147: una antena recién creada puede arrancar con el mapa vacío. El
        // v2 admite cero dispositivos y descarta los topics como unknown_topic;
        // el v1 histórico sigue exigiendo al menos una entrada.
        if (!isset($config['devices']) || !is_array($config['devices'])) {
            if ($version === 2) {
                $config['devices'] = [];
            } else {
                throw new InvalidArgumentException('Device map must contain at least one device');
            }
        }
        if ($config['devices'] === [] && $version !== 2) {
            throw new InvalidArgumentException('Device map must contain at least one device');
        }

        $this->devices = [];
        foreach ($config['devices'] as $topic => $deviceConfig) {
            if (!is_string($topic) || !$this->isValidTopic($topic)
                || !str_starts_with($topic, $topicPrefix . '/')
                || !is_array($deviceConfig)
            ) {
                throw new InvalidArgumentException('Invalid device topic mapping');
            }

            $externalId = $deviceConfig['external_id'] ?? null;
            $entities = $deviceConfig['entities'] ?? null;
            if (!is_string($externalId) || trim($externalId) === '' || strlen($externalId) > 128
                || !is_array($entities)
            ) {
                throw new InvalidArgumentException('Device mapping requires external_id and entities');
            }

            if ($this->version === 2 && str_ends_with(strtolower($topic), '-oficina')) {
                throw new InvalidArgumentException('Production map cannot use *-oficina topics');
            }

            $normalizedEntities = [];
            foreach ($entities as $entity => $mapping) {
                if (!is_string($entity) || !in_array($entity, self::ENTITIES, true)
                    || !is_array($mapping)
                ) {
                    throw new InvalidArgumentException('Unsupported Zigbee2MQTT entity mapping');
                }

                $sensor = $mapping['sensor'] ?? null;
                $values = $mapping['values'] ?? null;
                $allowedValues = self::allowedValuesForSensor($sensor);
                if ($allowedValues === [] || !is_array($values) || $values === []) {
                    throw new InvalidArgumentException('Invalid canonical sensor mapping');
                }
                if ($this->version === 2) {
                    $expectedSensor = match ($entity) {
                        'contact' => 'PROXIMITY',
                        'occupancy', 'presence' => 'PRESENCE',
                        'state' => 'SWITCH',
                        default => null,
                    };
                    if ($sensor !== $expectedSensor) {
                        throw new InvalidArgumentException('Entity/sensor mismatch in v2 map');
                    }
                }

                $normalizedValues = [];
                foreach ($values as $inputValue => $canonicalValue) {
                    if ((!is_string($inputValue) && !is_int($inputValue))
                        || !is_string($canonicalValue)
                        || !in_array($canonicalValue, $allowedValues, true)
                    ) {
                        throw new InvalidArgumentException('Invalid entity value mapping');
                    }
                    $key = strtolower(trim((string) $inputValue));
                    if ($key === '' || isset($normalizedValues[$key])) {
                        throw new InvalidArgumentException('Duplicate or empty entity value mapping');
                    }
                    $normalizedValues[$key] = $canonicalValue;
                }

                $normalizedEntities[$entity] = [
                    'sensor' => $sensor,
                    'values' => $normalizedValues,
                ];
            }

            $this->devices[$topic] = [
                'external_id' => trim($externalId),
                'entities' => $normalizedEntities,
            ];
            $this->models[$topic] = $this->resolveModel($deviceConfig);
        }
    }

    /**
     * F185: Zigbee2MQTT publica `availability` de dos formas según la versión:
     * texto plano (`online`/`offline`) o JSON (`{"state":"online"}`). Ambas son
     * válidas; cualquier otra cosa se descarta.
     */
    private function availabilityState(string $payload): ?string
    {
        $raw = trim($payload);
        if ($raw === '') {
            return null;
        }
        if ($raw[0] === '{') {
            try {
                $decoded = json_decode($raw, true, 4, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return null;
            }
            if (!is_array($decoded)) {
                return null;
            }
            $raw = (string) ($decoded['state'] ?? '');
        }
        $state = strtolower(trim($raw));
        return in_array($state, ['online', 'offline'], true) ? $state : null;
    }

    /**
     * @return array{
     *   events:list<array{device_external_id:string,sensor:string,value:string,provider:string,occurred_at:string,source_event_id:string,meta:array<string,mixed>}>,
     *   diagnostic:array{kind:string,state:string,device_external_id?:string}|null,
     *   discard_reason:string|null
     * }
     */
    public function mapMessage(string $topic, string $payload, ?DateTimeInterface $receivedAt = null, bool $bootstrap = false): array
    {
        $empty = ['events' => [], 'diagnostic' => null, 'discard_reason' => null];
        if (strlen($payload) > self::MAX_PAYLOAD_BYTES) {
            $empty['discard_reason'] = 'payload_too_large';
            return $empty;
        }

        $availability = str_ends_with($topic, '/availability');
        $baseTopic = $availability ? substr($topic, 0, -strlen('/availability')) : $topic;
        $device = $this->devices[$baseTopic] ?? null;
        if ($device === null) {
            $empty['discard_reason'] = 'unknown_topic';
            return $empty;
        }

        if ($availability) {
            $state = $this->availabilityState($payload);
            if ($state === null) {
                $empty['discard_reason'] = 'invalid_availability';
                return $empty;
            }
            $empty['diagnostic'] = [
                'kind' => 'availability',
                'state' => $state,
                'device_external_id' => $device['external_id'],
            ];
            return $empty;
        }

        try {
            $decoded = json_decode($payload, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $empty['discard_reason'] = 'invalid_json';
            return $empty;
        }
        if (!$decoded instanceof \stdClass) {
            $empty['discard_reason'] = 'invalid_payload_shape';
            return $empty;
        }

        $receivedAt = $receivedAt === null
            ? new DateTimeImmutable('now', new DateTimeZone('UTC'))
            : DateTimeImmutable::createFromInterface($receivedAt)->setTimezone(new DateTimeZone('UTC'));
        $occurredAt = $receivedAt->format('Y-m-d\TH:i:s.v\Z');
        $receivedSecond = $receivedAt->format('Y-m-d\TH:i:s\Z');
        $identityTime = $this->version === 2 ? $occurredAt : $receivedSecond;

        $events = [];
        $unmappedValue = false;
        foreach (get_object_vars($decoded) as $entity => $rawValue) {
            $mapping = $device['entities'][$entity] ?? null;
            if ($mapping === null) {
                continue;
            }
            if (!is_scalar($rawValue)) {
                $unmappedValue = true;
                continue;
            }

            $valueKey = $this->normalizeScalar($rawValue);
            $canonicalValue = $mapping['values'][$valueKey] ?? null;
            if ($canonicalValue === null) {
                $unmappedValue = true;
                continue;
            }

            $meta = [
                'source' => 'zigbee2mqtt',
                'topic' => $baseTopic,
                'entity' => $entity,
                'zigbee_value' => $rawValue,
                'bootstrap' => $bootstrap,
            ];
            // F93/RF-156.2: el radar Zigbee publica su configuración en cada
            // payload, pero no admite `/get`. Guardamos un snapshot acotado en el
            // propio evento de presencia para poder mostrar la configuración REAL
            // en el calibrador sin sondear el dispositivo ni inventar valores.
            if (($mapping['sensor'] ?? '') === 'PRESENCE') {
                $canonical = self::canonicalSettings($decoded, $this->models[$baseTopic] ?? null);
                $settings = $canonical['settings'];
                if ($settings !== []) {
                    $meta['settings'] = $settings;
                }
                if ($canonical['extras'] !== []) {
                    $meta['settings_extra'] = $canonical['extras'];
                }
                // F107/RF-230: el conversor externo marca las tramas que
                // contienen el DP 9. Sin esta marca no se puede distinguir una
                // distancia nueva de un valor cacheado en el estado combinado.
                $distanceReport = RadarDistanceReport::fromMarker(
                    $decoded->f107_distance_report ?? null,
                    $occurredAt
                );
                if ($distanceReport !== null) {
                    // F108/RF-242: huella de la configuración vigente en la
                    // trama, para no mezclar muestras de ajustes distintos.
                    $distanceReport['config_key'] = RadarDistanceReport::configKey($settings);
                    $meta['distance_report'] = $distanceReport;
                }
                // F111: identidad del reporte real de presencia. El campo
                // `presence` del payload combinado puede ser un valor heredado;
                // solo el marcador demuestra un DP 1 nuevo.
                $presenceReport = RadarPresenceReport::fromMarker(
                    $decoded->f107_presence_report ?? null,
                    $occurredAt
                );
                if ($presenceReport !== null) {
                    $presenceReport['config_key'] = RadarDistanceReport::configKey($settings);
                    $meta['presence_report'] = $presenceReport;
                }
            }

            $events[] = [
                'device_external_id' => $device['external_id'],
                'sensor' => $mapping['sensor'],
                'value' => $canonicalValue,
                'provider' => self::PROVIDER,
                'occurred_at' => $occurredAt,
                'source_event_id' => 'z2m-' . hash('sha256', $topic . "\0" . $payload . "\0" . $entity . "\0" . $identityTime),
                'meta' => $meta,
            ];
        }

        if ($events === []) {
            $empty['discard_reason'] = $unmappedValue ? 'unmapped_value' : 'no_mapped_entities';
            return $empty;
        }
        $empty['events'] = $events;
        return $empty;
    }

    /**
     * F93/RF-156.2: subconjunto estable de la configuración del radar presente
     * en un payload Zigbee2MQTT. No se guarda el payload completo (ruido y
     * crecimiento de BD); solo las claves que el calibrador necesita.
     *
     * @return array<string,int|float>
     */
    public static function radarSettings(\stdClass $decoded): array
    {
        $allowed = [
            'radar_sensitivity',
            'minimum_range',
            'maximum_range',
            'detection_delay',
            'fading_time',
            'target_distance',
            'illuminance',
        ];
        $out = [];
        foreach (get_object_vars($decoded) as $key => $value) {
            if (!in_array($key, $allowed, true) || !is_int($value) && !is_float($value)) {
                continue;
            }
            $out[$key] = $value;
        }
        return $out;
    }

    /**
     * F142: nombre del sistema -> valor del payload, con el perfil del modelo.
     * El radar puede publicar `sensitivity` (WZ-M100) donde otros publican
     * `radar_sensitivity` (ZY-M100); el resto del sistema solo ve el nombre
     * canónico. Los ajustes propios del modelo (`interval_time`) se devuelven
     * aparte: no forman parte de la huella de configuración.
     *
     * @return array{settings:array<string,int|float>,extras:array<string,int|float>}
     */
    public static function canonicalSettings(\stdClass $decoded, ?RadarModel $model = null): array
    {
        if ($model === null) {
            return ['settings' => self::radarSettings($decoded), 'extras' => []];
        }
        $payload = get_object_vars($decoded);
        $settings = [];
        $extras = [];
        $used = [];
        foreach ($model->fields() as $vendor => $spec) {
            if (!$spec['extra']) {
                continue;
            }
            if (isset($payload[$vendor]) && is_numeric($payload[$vendor])) {
                $extras[$spec['canonical']] = self::numeric($payload[$vendor]);
                $used[$vendor] = true;
            }
        }
        foreach ($model->fields() as $vendor => $spec) {
            $canonical = $spec['canonical'];
            if ($spec['extra'] || isset($settings[$canonical]) || isset($used[$vendor])) {
                continue;
            }
            $value = $payload[$vendor] ?? $payload[$canonical] ?? null;
            if (is_numeric($value)) {
                $settings[$canonical] = self::numeric($value);
                $used[$vendor] = true;
                $used[$canonical] = true;
            }
        }
        // target_distance e illuminance son universales aunque el perfil no los
        // declare: el algoritmo los usa para zonas y diagnóstico.
        foreach (['target_distance', 'illuminance'] as $universal) {
            if (!isset($settings[$universal]) && isset($payload[$universal]) && is_numeric($payload[$universal])) {
                $settings[$universal] = self::numeric($payload[$universal]);
            }
        }
        return ['settings' => $settings, 'extras' => $extras];
    }

    private static function numeric(mixed $value): int|float
    {
        if (is_int($value)) {
            return $value;
        }
        $float = (float) $value;
        return floor($float) === $float ? (int) $float : $float;
    }

    /** @param array<string,mixed> $deviceConfig */
    private function resolveModel(array $deviceConfig): RadarModel
    {
        $this->registry ??= \App\Infrastructure\Radar\RadarModelRegistry::default();
        $explicit = $deviceConfig['radar_model'] ?? null;
        if (is_string($explicit) && $explicit !== '') {
            $model = $this->registry->byId($explicit);
            if ($model !== null) {
                return $model;
            }
            foreach ($this->registry->all() as $candidate) {
                if (strcasecmp($candidate->family(), $explicit) === 0) {
                    return $candidate;
                }
            }
        }
        $profile = $deviceConfig['radar_profile'] ?? null;
        if (is_array($profile)) {
            $model = $this->registry->byId(is_string($profile['id'] ?? null) ? $profile['id'] : null);
            if ($model !== null) {
                return $model;
            }
        }
        $family = $deviceConfig['model'] ?? null;
        if (is_string($family) && $family !== '') {
            foreach ($this->registry->all() as $candidate) {
                if (strcasecmp($candidate->family(), $family) === 0) {
                    return $candidate;
                }
            }
        }
        return $this->registry->defaultModel();
    }

    /**
     * Ajustes del sistema de un topic concreto (según su modelo).
     *
     * @return array{settings:array<string,int|float>,extras:array<string,int|float>}
     */
    public function settingsFor(\stdClass $decoded, string $topic): array
    {
        return self::canonicalSettings($decoded, $this->models[$topic] ?? null);
    }

    public function modelForTopic(string $topic): ?RadarModel
    {
        return $this->models[$topic] ?? null;
    }

    /** @return list<string> */
    private static function allowedValuesForSensor(mixed $sensor): array
    {
        return match ($sensor) {
            'PROXIMITY' => ['OPEN', 'CLOSED'],
            'PRESENCE' => ['PRESENT', 'ABSENT'],
            'SWITCH' => ['ON', 'OFF'],
            default => [],
        };
    }

    private function isValidTopic(string $topic): bool
    {
        return $topic !== ''
            && strlen($topic) <= 200
            && preg_match('/^[A-Za-z0-9._-]+(?:\/[A-Za-z0-9._-]+)*$/', $topic) === 1;
    }

    private function normalizeScalar(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        return strtolower(trim((string) $value));
    }
}
