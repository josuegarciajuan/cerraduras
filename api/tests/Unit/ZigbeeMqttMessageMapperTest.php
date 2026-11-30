<?php
declare(strict_types=1);

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Infrastructure\Gateways\Sensor\ZigbeeMqttMessageMapper;

$PASS = 0;
$FAIL = 0;

function pass(string $message): void
{
    global $PASS;
    $PASS++;
    echo "  ✅ {$message}\n";
}

function fail(string $message): void
{
    global $FAIL;
    $FAIL++;
    echo "  ❌ {$message}\n";
}

function same(string $label, mixed $actual, mixed $expected): void
{
    if ($actual === $expected) {
        pass($label);
        return;
    }
    fail($label . ' — expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

function check(string $label, bool $condition): void
{
    $condition ? pass($label) : fail($label);
}

function mapperConfig(): array
{
    return [
        'devices' => [
            'zigbee2mqtt/door-contact' => [
                'external_id' => 'ieee-door-contact',
                'entities' => [
                    'contact' => [
                        'sensor' => 'PROXIMITY',
                        'values' => ['true' => 'CLOSED', 'false' => 'OPEN'],
                    ],
                    'occupancy' => [
                        'sensor' => 'PRESENCE',
                        'values' => ['true' => 'PRESENT', 'false' => 'ABSENT'],
                    ],
                    'state' => [
                        'sensor' => 'PROXIMITY',
                        'values' => ['ON' => 'OPEN', 'OFF' => 'CLOSED'],
                    ],
                ],
            ],
        ],
    ];
}

$mapper = new ZigbeeMqttMessageMapper(mapperConfig(), 'zigbee2mqtt');
$at = new DateTimeImmutable('2026-10-26T12:34:56.789Z');

// Configured properties map explicitly; unknown properties are ignored.
$mapped = $mapper->mapMessage(
    'zigbee2mqtt/door-contact',
    '{"contact":false,"occupancy":true,"linkquality":88}',
    $at
);
same('F90: mapped event count from configured standard entities', count($mapped['events']), 2);
same('F90: contact mapping is device-configured', $mapped['events'][0]['sensor'] ?? null, 'PROXIMITY');
same('F90: contact false value uses configured canonical value', $mapped['events'][0]['value'] ?? null, 'OPEN');
same('F90: occupancy maps independently', $mapped['events'][1]['value'] ?? null, 'PRESENT');
same('F90: canonical provider is Zigbee2MQTT', $mapped['events'][0]['provider'] ?? null, 'ZIGBEE2MQTT');
same('F90: received timestamp is UTC with milliseconds', $mapped['events'][0]['occurred_at'] ?? null, '2026-10-26T12:34:56.789Z');
same('F90: event does not retain whole raw payload', $mapped['events'][0]['meta']['raw'] ?? null, null);
same('F93: proximity event carries no radar settings', $mapped['events'][0]['meta']['settings'] ?? null, null);

// F93/RF-156.2: el radar publica su configuración dentro de cada payload; se
// guarda un snapshot acotado (no el payload completo) para leer el estado real.
$withSettings = $mapper->mapMessage(
    'zigbee2mqtt/door-contact',
    '{"occupancy":true,"radar_sensitivity":7,"minimum_range":0.6,"maximum_range":6,'
    . '"detection_delay":0.1,"fading_time":15,"target_distance":2.4,"illuminance":55,"linkquality":160}',
    $at
);
$settings = $withSettings['events'][0]['meta']['settings'] ?? null;
same('F93: settings snapshot keeps radar sensitivity', $settings['radar_sensitivity'] ?? null, 7);
same('F93: settings snapshot keeps maximum range', $settings['maximum_range'] ?? null, 6);
same('F93: settings snapshot keeps fading time', $settings['fading_time'] ?? null, 15);
check('F93: settings snapshot drops linkquality', !array_key_exists('linkquality', (array) $settings));
check('F93: settings snapshot does not retain raw payload', !array_key_exists('raw', (array) $settings));

// Entity string values are also explicit; case matching does not infer semantics.
$state = $mapper->mapMessage('zigbee2mqtt/door-contact', '{"state":"on"}', $at);
same('F90: explicit state mapping is case-insensitive', $state['events'][0]['value'] ?? null, 'OPEN');

// Availability remains diagnostic and cannot become a room absence event.
$availability = $mapper->mapMessage('zigbee2mqtt/door-contact/availability', 'offline', $at);
same('F90: availability produces no domain event', $availability['events'] ?? null, []);
same('F90: availability is diagnostic only', $availability['diagnostic']['state'] ?? null, 'offline');

// F185: Zigbee2MQTT 2.x publica availability como JSON; se acepta igual.
$availabilityJson = $mapper->mapMessage('zigbee2mqtt/door-contact/availability', '{"state":"online"}', $at);
same('F185: availability JSON produces no domain event', $availabilityJson['events'] ?? null, []);
same('F185: availability JSON is diagnostic only', $availabilityJson['diagnostic']['state'] ?? null, 'online');
same('F185: availability JSON keeps the device', $availabilityJson['diagnostic']['device_external_id'] ?? null, 'ieee-door-contact');
$availabilityJsonOff = $mapper->mapMessage('zigbee2mqtt/door-contact/availability', '{ "state" : "OFFLINE" }', $at);
same('F185: availability JSON offline is normalized', $availabilityJsonOff['diagnostic']['state'] ?? null, 'offline');
$availabilityBad = $mapper->mapMessage('zigbee2mqtt/door-contact/availability', '{"state":"unknown"}', $at);
same('F185: unknown availability is discarded', $availabilityBad['discard_reason'] ?? null, 'invalid_availability');
$availabilityBadPayload = $mapper->mapMessage('zigbee2mqtt/door-contact/availability', '{"foo":1}', $at);
same('F185: availability without state is discarded', $availabilityBadPayload['discard_reason'] ?? null, 'invalid_availability');
$availabilityGarbage = $mapper->mapMessage('zigbee2mqtt/door-contact/availability', '{not json', $at);
same('F185: malformed availability is discarded', $availabilityGarbage['discard_reason'] ?? null, 'invalid_availability');

// Stable per-second identity collapses immediate QoS duplicates but distinguishes later repeats.
$first = $mapper->mapMessage('zigbee2mqtt/door-contact', '{"contact":false}', $at)['events'][0]['source_event_id'] ?? null;
$duplicate = $mapper->mapMessage(
    'zigbee2mqtt/door-contact',
    '{"contact":false}',
    new DateTimeImmutable('2026-10-26T12:34:56.999Z')
)['events'][0]['source_event_id'] ?? null;
$later = $mapper->mapMessage(
    'zigbee2mqtt/door-contact',
    '{"contact":false}',
    new DateTimeImmutable('2026-10-26T12:34:57.000Z')
)['events'][0]['source_event_id'] ?? null;
same('F90: identical delivery in same second has stable id', $duplicate, $first);
check('F90: repeated transition in a later second has a distinct id', is_string($first) && $first !== $later);
check('F90: event id fits existing VARCHAR(128)', is_string($first) && strlen($first) < 128);

// Unconfigured or invalid input is rejected without producing a canonical event.
$unknownTopic = $mapper->mapMessage('zigbee2mqtt/unconfigured', '{"contact":true}', $at);
same('F90: unknown topic has no event', $unknownTopic['events'] ?? null, []);
same('F90: unknown topic is diagnosable', $unknownTopic['discard_reason'] ?? null, 'unknown_topic');
$unknownValue = $mapper->mapMessage('zigbee2mqtt/door-contact', '{"contact":"ajar"}', $at);
same('F90: unmapped value has no event', $unknownValue['events'] ?? null, []);
same('F90: unmapped value is diagnosable', $unknownValue['discard_reason'] ?? null, 'unmapped_value');
$invalidJson = $mapper->mapMessage('zigbee2mqtt/door-contact', '{bad json', $at);
same('F90: malformed JSON is discarded', $invalidJson['discard_reason'] ?? null, 'invalid_json');
$oversized = $mapper->mapMessage('zigbee2mqtt/door-contact', str_repeat(' ', 65537), $at);
same('F90: payload over 64 KiB is discarded', $oversized['discard_reason'] ?? null, 'payload_too_large');
$notObject = $mapper->mapMessage('zigbee2mqtt/door-contact', '[true]', $at);
same('F90: JSON array is not accepted as a device object', $notObject['discard_reason'] ?? null, 'invalid_payload_shape');

// F107: la marca del conversor externo solo se adjunta al evento PRESENCE.
$distance = $mapper->mapMessage(
    'zigbee2mqtt/door-contact',
    '{"occupancy":true,"target_distance":2.71,"maximum_range":3.9,"minimum_range":0.6,'
    . '"radar_sensitivity":7,"fading_time":15.5,"detection_delay":0.1,'
    . '"f107_distance_report":"v1|sess|9|2.710|push"}',
    $at
);
$distanceReport = $distance['events'][0]['meta']['distance_report'] ?? null;
same('F107: marca adjunta al evento de presencia', $distanceReport['marker'] ?? null, 'v1|sess|9|2.710|push');
same('F107: distancia parseada', $distanceReport['distance_m'] ?? null, 2.71);
same('F107: origen parseado', $distanceReport['origin'] ?? null, 'push');
check('F108: huella de configuración presente', isset($distanceReport['config_key']) && is_string($distanceReport['config_key']));

$legacyQuery = $mapper->mapMessage(
    'zigbee2mqtt/door-contact',
    '{"occupancy":true,"target_distance":2.71,"f107_distance_report":"v1|sess|10|2.710|query"}',
    $at
);
same('F108: marca query antigua no se atribuye', $legacyQuery['events'][0]['meta']['distance_report']['origin'] ?? null, 'unattributed');

$noMarker = $mapper->mapMessage('zigbee2mqtt/door-contact', '{"occupancy":true,"target_distance":2.71}', $at);
same('F107: sin marca no hay evidencia', $noMarker['events'][0]['meta']['distance_report'] ?? null, null);
same('F107: el estado combinado sigue siendo diagnóstico', $noMarker['events'][0]['meta']['settings']['target_distance'] ?? null, 2.71);

// F111: el marcador DP 1 identifica un reporte real de presencia.
$presenceMarker = $mapper->mapMessage(
    'zigbee2mqtt/door-contact',
    '{"occupancy":true,"target_distance":2.71,"maximum_range":3.9,"minimum_range":0.6,'
    . '"radar_sensitivity":7,"fading_time":15.5,"detection_delay":0.1,'
    . '"f107_presence_report":"p1|sess|1|PRESENT|push"}',
    $at
);
$presenceReport = $presenceMarker['events'][0]['meta']['presence_report'] ?? null;
same('F111: marca DP1 adjunta', $presenceReport['marker'] ?? null, 'p1|sess|1|PRESENT|push');
same('F111: valor DP1', $presenceReport['value'] ?? null, 'PRESENT');
same('F111: contador DP1', $presenceReport['report_counter'] ?? null, 1);
check('F111: huella de configuración en DP1', isset($presenceReport['config_key']) && is_string($presenceReport['config_key']));

$bothMarkers = $mapper->mapMessage(
    'zigbee2mqtt/door-contact',
    '{"occupancy":true,"target_distance":2.71,'
    . '"f107_presence_report":"p1|sess|2|PRESENT|push",'
    . '"f107_distance_report":"v1|sess|11|2.710|push"}',
    $at
);
$bothMeta = $bothMarkers['events'][0]['meta'] ?? [];
same('F111: DP1 y DP9 conviven', $bothMeta['presence_report']['value'] ?? null, 'PRESENT');
same('F111: DP9 intacto junto a DP1', $bothMeta['distance_report']['distance_m'] ?? null, 2.71);

$noPresenceMarker = $mapper->mapMessage(
    'zigbee2mqtt/door-contact',
    '{"occupancy":true,"target_distance":2.71,"f107_distance_report":"v1|sess|12|2.710|push"}',
    $at
);
same('F111: sin marca DP1 no hay evidencia', $noPresenceMarker['events'][0]['meta']['presence_report'] ?? null, null);

$badPresenceMarker = $mapper->mapMessage(
    'zigbee2mqtt/door-contact',
    '{"occupancy":true,"f107_presence_report":"p1|sess|x|PRESENT|push"}',
    $at
);
same('F111: marca DP1 inválida se ignora', $badPresenceMarker['events'][0]['meta']['presence_report'] ?? null, null);

// Bad configuration fails closed before any transport can start.
$invalidConfig = mapperConfig();
$invalidConfig['devices']['zigbee2mqtt/door-contact']['entities']['model_dp'] = [
    'sensor' => 'PRESENCE',
    'values' => ['occupied' => 'PRESENT'],
];
try {
    new ZigbeeMqttMessageMapper($invalidConfig, 'zigbee2mqtt');
    fail('F90: non-standard entity mapping is rejected');
} catch (InvalidArgumentException) {
    pass('F90: non-standard entity mapping is rejected');
}

try {
    new ZigbeeMqttMessageMapper(['devices' => []], 'zigbee2mqtt');
    fail('F90: empty live device map is rejected');
} catch (InvalidArgumentException) {
    pass('F90: empty live device map is rejected');
}

echo "\nTotal: {$PASS} passed, {$FAIL} failed\n\n";
exit($FAIL === 0 ? 0 : 1);
