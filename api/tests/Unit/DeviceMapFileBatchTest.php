<?php
declare(strict_types=1);

/**
 * F147 — altas/bajas en lote del mapa de dispositivos.
 *
 * Run: php tests/Unit/DeviceMapFileBatchTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Infrastructure\Zigbee\DeviceMapFile;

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

$dir = sys_get_temp_dir() . '/devmapbatch-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
$map = $dir . '/map.json';

$entries = [
    'zigbee2mqtt/hotel1-zb-puerta' => [
        'external_id' => '0x983268fffe99107b',
        'entities' => ['contact' => ['sensor' => 'PROXIMITY', 'values' => ['true' => 'OPEN', 'false' => 'CLOSED']]],
    ],
    'zigbee2mqtt/hotel1-zb-presencia' => [
        'external_id' => '0xa4c1388a2b7269af',
        'entities' => ['presence' => ['sensor' => 'PRESENCE', 'values' => ['true' => 'PRESENT', 'false' => 'ABSENT']]],
    ],
];
$res = DeviceMapFile::upsertMany($map, $entries);
check('alta en lote', $res['changed'] === true && $res['count'] === 2);
check('primer alta sin backup', $res['backup'] === null);
$loaded = DeviceMapFile::load($map);
check('dos entradas', count($loaded['devices'] ?? []) === 2);
check('external_id correcto', ($loaded['devices']['zigbee2mqtt/hotel1-zb-presencia']['external_id'] ?? '') === '0xa4c1388a2b7269af');

$one = $entries;
$one['zigbee2mqtt/hotel1-zb-presencia']['external_id'] = '0xa4c1388a2b7269af';
$one['zigbee2mqtt/hotel1-zb-luz'] = [
    'external_id' => '0xf044d3fffecd9e8e',
    'entities' => ['state' => ['sensor' => 'SWITCH', 'values' => ['ON' => 'ON', 'OFF' => 'OFF']]],
];
$res2 = DeviceMapFile::upsertMany($map, $one);
check('segundo lote crea un backup', $res2['backup'] !== null && count(glob($map . '.bak-*') ?: []) === 1);
$loaded = DeviceMapFile::load($map);
check('tres entradas tras el segundo lote', count($loaded['devices'] ?? []) === 3);

$noop = DeviceMapFile::upsertMany($map, $entries);
check('repetir lote → noop', $noop['changed'] === false && $noop['count'] === 0);

$remove = DeviceMapFile::removeMany($map, [
    'zigbee2mqtt/hotel1-zb-puerta' => '0x983268fffe99107b',
    'zigbee2mqtt/hotel1-zb-presencia' => '0xaaaaaaaaaaaaaaaa',
]);
check('baja con IEEE correcto', $remove['count'] === 1);
check('IEEE distinto queda omitido', in_array('zigbee2mqtt/hotel1-zb-presencia', $remove['skipped'], true));
$loaded = DeviceMapFile::load($map);
check('queda la entrada no borrada', isset($loaded['devices']['zigbee2mqtt/hotel1-zb-presencia']));
check('desaparece la borrada', !isset($loaded['devices']['zigbee2mqtt/hotel1-zb-puerta']));

$missing = DeviceMapFile::removeMany($dir . '/nope.json', ['zigbee2mqtt/x' => null]);
check('mapa inexistente → noop', $missing['changed'] === false);

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
