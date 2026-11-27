<?php
declare(strict_types=1);

/**
 * F147 — nombres canónicos y planificador de transferencia de pack.
 *
 * Run: php tests/Unit/ZigbeePackTransferPlannerTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeeAntennaNaming;
use App\Domain\Zigbee\ZigbeePackTransferEnginePlanner;
use App\Domain\Zigbee\ZigbeePackTransferPlanner;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
        return;
    }
    $fail++;
    echo "  FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

check('slug de pack', ZigbeeAntennaNaming::slug('HOTEL 1') === 'hotel-1');
check('nombre puerta', ZigbeeAntennaNaming::friendlyForKind('HOTEL1', 'PROXIMITY') === 'hotel1-zb-puerta');
check('nombre radar', ZigbeeAntennaNaming::friendlyForKind('HOTEL1', 'PRESENCE') === 'hotel1-zb-presencia');
check('nombre luz', ZigbeeAntennaNaming::friendlyForKind('HOTEL1', 'SWITCH') === 'hotel1-zb-luz');
check('nombre duplicado', ZigbeeAntennaNaming::friendlyForKind('HOTEL1', 'SWITCH', 2) === 'hotel1-zb-luz-2');
check('topic con prefijo', ZigbeeAntennaNaming::topic('h-zb-puerta', 'zigbee2mqtt_h2') === 'zigbee2mqtt_h2/h-zb-puerta');
$entry = ZigbeeAntennaNaming::mapEntry('0xABC', 'PRESENCE');
check('map entry external_id normalizado', $entry['external_id'] === '0xabc');
check('map entry presence', $entry['entities']['presence']['values']['true'] === 'PRESENT');
check('sin modelo no escribe radar_model', !array_key_exists('radar_model', $entry));

$radarEntry = ZigbeeAntennaNaming::mapEntry('0xA4C1388A2B7269AF', 'PRESENCE', 'wz-m100', 'wz-m100');
check('radar: escribe radar_model', ($radarEntry['radar_model'] ?? null) === 'wz-m100');
check('radar: escribe radar_profile', ($radarEntry['radar_profile'] ?? null) === 'wz-m100');
check('radar: external_id en minúsculas', $radarEntry['external_id'] === '0xa4c1388a2b7269af');
check('radar: conserva presence', $radarEntry['entities']['presence']['values']['false'] === 'ABSENT');
$doorEntry = ZigbeeAntennaNaming::mapEntry('0x983268FFFE99107B', 'PROXIMITY', 'wz-m100');
check('puerta no escribe radar_model', !array_key_exists('radar_model', $doorEntry));

$devices = [
    [
        'id' => 1,
        'ieee' => '0x983268fffe99107b',
        'kind' => 'PROXIMITY',
        'friendly_name' => 'hotel1-zb-puerta',
        'antenna_id' => 10,
    ],
    [
        'id' => 2,
        'ieee' => '0xa4c1388a2b7269af',
        'kind' => 'PRESENCE',
        'friendly_name' => 'hotel1-zb-presencia',
        'antenna_id' => 10,
        'expected_identity' => ['manufacturer' => '_TZE204_laokfqwu', 'model_id' => 'TS0601'],
    ],
    [
        'id' => 3,
        'ieee' => '0xf044d3fffecd9e8e',
        'kind' => 'SWITCH',
        'friendly_name' => 'hotel1-zb-luz',
        'antenna_id' => 11,
    ],
];
$bridge = [
    [
        'ieee_address' => '0x983268fffe99107b',
        'friendly_name' => '0x983268fffe99107b',
        'interview_completed' => true,
        'manufacturer' => 'eWeLink',
        'model_id' => 'SNZB-04P',
    ],
    [
        'ieee_address' => '0xa4c1388a2b7269af',
        'friendly_name' => 'hotel1-zb-presencia',
        'interview_completed' => true,
        'manufacturer' => '_TZE204_laokfqwu',
        'model_id' => 'TS0601',
    ],
];

$plans = ZigbeePackTransferPlanner::plan('HOTEL1', 11, $devices, $bridge, [], 'zigbee2mqtt');
$byId = [];
foreach ($plans as $p) {
    $byId[(int) $p['device_id']] = $p;
}

check('radar sin modelo en el plan → radar_model null', $byId[2]['radar_model'] === null);
check('puerta sin modelo en el plan → radar_model null', $byId[1]['radar_model'] === null);

$withModel = $devices;
$withModel[1]['radar_model'] = 'wz-m100';
$withModel[1]['radar_profile'] = 'wz-m100';
$modelPlans = ZigbeePackTransferPlanner::plan('HOTEL1', 11, $withModel, $bridge, [], 'zigbee2mqtt');
$modelRadar = null;
foreach ($modelPlans as $p) {
    if ((int) $p['device_id'] === 2) {
        $modelRadar = $p;
    }
}
check('el plan conserva el modelo del radar', ($modelRadar['radar_model'] ?? null) === 'wz-m100');
check('el plan conserva el perfil del radar', ($modelRadar['radar_profile'] ?? null) === 'wz-m100');
check('la puerta no lleva modelo de radar', (($modelPlans[0]['radar_model'] ?? null) === null));

check('puerta detectada → adopt', $byId[1]['status'] === 'adopt');
check('puerta renombra al nombre canónico', $byId[1]['desired_friendly'] === 'hotel1-zb-puerta');
check('radar ya tiene el nombre → adopt (idempotente)', $byId[2]['status'] === 'adopt');
check('luz no aparece → wait', $byId[3]['status'] === 'wait');
check('identidad correcta no falla', ($byId[2]['error_code'] ?? null) === null);

$already = $devices[1];
$already['antenna_id'] = 11;
$skip = ZigbeePackTransferPlanner::plan('HOTEL1', 11, [$already], $bridge, [], 'zigbee2mqtt');
check('ya en antena destino y nombre correcto → skip', $skip[0]['status'] === 'skip');

$incomplete = ZigbeePackTransferPlanner::plan('HOTEL1', 11, [$devices[0]], [[
    'ieee_address' => '0x983268fffe99107b',
    'friendly_name' => '0x983268fffe99107b',
    'interview_completed' => false,
]], [], 'zigbee2mqtt');
check('entrevista incompleta → wait', $incomplete[0]['status'] === 'wait');
check('motivo entrevista', $incomplete[0]['error_code'] === 'interview_incomplete');

$identity = $devices[1];
$identity['expected_identity'] = ['manufacturer' => 'OTRO', 'model_id' => 'TS0601'];
$mismatch = ZigbeePackTransferPlanner::plan('HOTEL1', 11, [$identity], $bridge, [], 'zigbee2mqtt');
check('identidad distinta → error', $mismatch[0]['status'] === 'error');
check('código identity_mismatch', $mismatch[0]['error_code'] === 'identity_mismatch');

$collision = ZigbeePackTransferPlanner::plan(
    'HOTEL1',
    11,
    [$devices[0]],
    $bridge,
    ['zigbee2mqtt/hotel1-zb-puerta' => '0xdeadbeefdeadbeef'],
    'zigbee2mqtt'
);
check('nombre ocupado en mapa → error', $collision[0]['status'] === 'error');
check('código name_in_use', $collision[0]['error_code'] === 'name_in_use');

$derived = ZigbeePackTransferPlanner::plan('HOTEL2', 11, [[
    'id' => 9,
    'ieee' => '0x403802fffe02f33d',
    'kind' => 'PROXIMITY',
    'friendly_name' => null,
    'antenna_id' => null,
]], [[
    'ieee_address' => '0x403802fffe02f33d',
    'friendly_name' => '0x403802fffe02f33d',
    'interview_completed' => true,
]], [], 'zigbee2mqtt');
check('nombre derivado del pack', $derived[0]['desired_friendly'] === 'hotel2-zb-puerta');

$dup = ZigbeePackTransferPlanner::plan('HOTEL3', 11, [
    ['id' => 10, 'ieee' => '0xaaa0000000000001', 'kind' => 'SWITCH', 'friendly_name' => null, 'antenna_id' => null],
    ['id' => 11, 'ieee' => '0xaaa0000000000002', 'kind' => 'SWITCH', 'friendly_name' => null, 'antenna_id' => null],
], [], [], 'zigbee2mqtt');
check('primer switch', $dup[0]['desired_friendly'] === 'hotel3-zb-luz');
check('segundo switch con sufijo', $dup[1]['desired_friendly'] === 'hotel3-zb-luz-2');

// ── F153.6: la limpieza del origen no bloquea con la antena desconectada ──
$adopted = static function (string $cleanup): array {
    return [
        'status' => 'ADOPTED',
        'verify_state' => 'VERIFIED_LIVE',
        'source_cleanup_state' => $cleanup,
    ];
};
$awaiting = ZigbeePackTransferEnginePlanner::decideTransfer(
    [$adopted('AWAITING_SOURCE'), $adopted('AWAITING_SOURCE')],
    ['window_expired' => true]
);
check('origen desconectado: la transferencia cierra COMPLETED', $awaiting['status'] === 'COMPLETED');
check('origen desconectado: fase DONE', $awaiting['phase'] === ZigbeePackTransferEnginePlanner::PHASE_DONE);

$deferred = ZigbeePackTransferEnginePlanner::decideTransfer(
    [$adopted('DEFERRED')],
    ['window_expired' => true]
);
check('limpieza aplazada: sigue IN_PROGRESS', $deferred['status'] === 'IN_PROGRESS');
check('limpieza aplazada: fase SOURCE_CLEANUP', $deferred['phase'] === ZigbeePackTransferEnginePlanner::PHASE_SOURCE_CLEANUP);

$pending = ZigbeePackTransferEnginePlanner::decideTransfer(
    [$adopted('AWAITING_SOURCE')],
    ['window_expired' => true, 'cleanup_pending' => true]
);
check('el flag explícito de limpieza sigue mandando', $pending['status'] === 'IN_PROGRESS');

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
