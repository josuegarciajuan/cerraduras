<?php
declare(strict_types=1);

/**
 * F142 — entrada de ajustes por modelo en el mapper.
 *
 * El radar puede publicar `sensitivity` (WZ-M100) donde otros publican
 * `radar_sensitivity` (ZY-M100). El sistema solo ve el nombre canónico; los
 * ajustes propios del modelo (`interval_time`) se guardan aparte y no entran
 * en la huella de configuración.
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Sensors\RadarDistanceReport;
use App\Infrastructure\Gateways\Sensor\ZigbeeMqttMessageMapper;

$PASS = 0;
$FAIL = 0;
function pass(string $m): void { global $PASS; $PASS++; echo "  ✅ {$m}\n"; }
function fail(string $m): void { global $FAIL; $FAIL++; echo "  ❌ {$m}\n"; }
function same(string $l, mixed $a, mixed $e): void
{
    $a === $e ? pass($l) : fail($l . ' — expected ' . var_export($e, true) . ', got ' . var_export($a, true));
}
function check(string $l, bool $c): void { $c ? pass($l) : fail($l); }

function config(array $extra = []): array
{
    return [
        'version' => 2,
        'devices' => [
            'zigbee2mqtt/dev-zb-presencia-2' => array_merge([
                'external_id' => '0xa4c1388a2b7269af',
                'entities' => [
                    'presence' => ['sensor' => 'PRESENCE', 'values' => ['true' => 'PRESENT', 'false' => 'ABSENT']],
                ],
            ], $extra),
        ],
    ];
}

$at = new DateTimeImmutable('2026-11-17T12:00:00.000Z');

// ---------- WZ-M100: payload nativo ----------
$mapper = new ZigbeeMqttMessageMapper(config(['radar_model' => 'wz-m100']), 'zigbee2mqtt');
$payload = json_encode([
    'presence' => true,
    'target_distance' => 2.71,
    'sensitivity' => 7,
    'minimum_range' => 0.6,
    'maximum_range' => 6,
    'interval_time' => 5,
    'detection_delay' => 0.1,
    'fading_time' => 15,
    'illuminance' => 120,
    'f107_presence_report' => 'p1|sess|1|PRESENT|push',
    'f107_distance_report' => 'v1|sess|9|2.710|push',
], JSON_UNESCAPED_SLASHES);
$mapped = $mapper->mapMessage('zigbee2mqtt/dev-zb-presencia-2', $payload, $at);
same('WZ: una transición de presencia', count($mapped['events']), 1);
same('WZ: valor canónico de presencia', $mapped['events'][0]['value'], 'PRESENT');
$meta = $mapped['events'][0]['meta'];
same('WZ: sensitivity se convierte en radar_sensitivity', $meta['settings']['radar_sensitivity'] ?? null, 7);
same('WZ: alcance máximo intacto', $meta['settings']['maximum_range'] ?? null, 6);
same('WZ: fading y retardo intactos', [$meta['settings']['fading_time'] ?? null, $meta['settings']['detection_delay'] ?? null], [15, 0.1]);
same('WZ: la distancia viaja como target_distance', $meta['settings']['target_distance'] ?? null, 2.71);
same('WZ: interval_time va aparte, no en la huella', $meta['settings_extra']['interval_time'] ?? null, 5);
check('WZ: interval_time no se cuela en settings', !array_key_exists('interval_time', $meta['settings']));
same('WZ: el marcador de presencia se interpreta igual', $meta['presence_report']['value'] ?? null, 'PRESENT');
same('WZ: el marcador de distancia se interpreta igual', $meta['distance_report']['distance_m'] ?? null, 2.71);
check('WZ: la huella se calcula con los nombres canónicos', isset($meta['distance_report']['config_key']));

// ---------- ZY-M100: no cambia nada ----------
$zyMapper = new ZigbeeMqttMessageMapper(config(['radar_model' => 'zy-m100']), 'zigbee2mqtt');
$zyPayload = json_encode([
    'presence' => true,
    'target_distance' => 3.0,
    'radar_sensitivity' => 6,
    'minimum_range' => 0.6,
    'maximum_range' => 2.1,
    'detection_delay' => 0.1,
    'fading_time' => 5,
    'illuminance' => 90,
    'f107_presence_report' => 'p1|sess|2|PRESENT|push',
    'f107_distance_report' => 'v1|sess|10|3.000|push',
], JSON_UNESCAPED_SLASHES);
$zy = $zyMapper->mapMessage('zigbee2mqtt/dev-zb-presencia-2', $zyPayload, $at);
$zyMeta = $zy['events'][0]['meta'];
same('ZY: radar_sensitivity sigue igual', $zyMeta['settings']['radar_sensitivity'] ?? null, 6);
same('ZY: no aparece interval_time', array_key_exists('settings_extra', $zyMeta), false);
same('ZY: el alcance se conserva', $zyMeta['settings']['maximum_range'] ?? null, 2.1);

// ---------- sin modelo declarado: se usa el perfil por defecto (ZY) ----------
$legacy = new ZigbeeMqttMessageMapper(config(), 'zigbee2mqtt');
$legacyMapped = $legacy->mapMessage('zigbee2mqtt/dev-zb-presencia-2', $zyPayload, $at);
same('sin radar_model manda el perfil por defecto', $legacyMapped['events'][0]['meta']['settings']['radar_sensitivity'] ?? null, 6);

// ---------- modelo por perfil guardado ----------
$byProfile = new ZigbeeMqttMessageMapper(config(['radar_profile' => ['id' => 'wz-m100']]), 'zigbee2mqtt');
$byProfileMapped = $byProfile->mapMessage('zigbee2mqtt/dev-zb-presencia-2', $payload, $at);
same('el perfil guardado también traduce', $byProfileMapped['events'][0]['meta']['settings']['radar_sensitivity'] ?? null, 7);

// ---------- modelo sin traducir: un nombre desconocido no rompe ----------
$unknown = new ZigbeeMqttMessageMapper(config(['radar_model' => 'no-existe']), 'zigbee2mqtt');
$unknownMapped = $unknown->mapMessage('zigbee2mqtt/dev-zb-presencia-2', $payload, $at);
same('un modelo desconocido cae al perfil por defecto', $unknownMapped['events'][0]['meta']['settings']['radar_sensitivity'] ?? null, null);

// ---------- la huella no cambia por el nombre del campo ----------
$wzKey = RadarDistanceReport::configKey($meta['settings']);
$zyKey = RadarDistanceReport::configKey($zyMeta['settings']);
same('mismos valores → misma huella aunque cambie el nombre', $wzKey === $zyKey, false);
$sameValuesZy = $zyMeta['settings'];
$sameValuesZy['radar_sensitivity'] = 6;
same('la huella depende de los valores, no del payload', RadarDistanceReport::configKey($sameValuesZy), $zyKey);

// ---------- el mapper expone con qué modelo trabaja ----------
same('el mapper conoce el modelo del topic', $mapper->modelForTopic('zigbee2mqtt/dev-zb-presencia-2')?->id, 'wz-m100');

echo "\n" . ($FAIL === 0 ? 'OK' : 'FAIL') . ": {$PASS} passed, {$FAIL} failed\n";
exit($FAIL === 0 ? 0 : 1);
