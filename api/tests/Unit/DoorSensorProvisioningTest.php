<?php
declare(strict_types=1);

/**
 * Provisioning de sensores de apertura Zigbee por pack (HOTEL1/HOTEL2/HOTEL3).
 *
 * Verifica las funciones puras de nombres/entradas de mapa y las guardas del
 * comando `bin/provision-door.php` sin tocar base de datos, mapa ni MQTT.
 *
 * Run:
 *   php tests/Unit/DoorSensorProvisioningTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Devices\Device;
use App\Domain\Devices\DoorSensorNaming;

$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}\n";
}

function check(string $label, bool $ok): void
{
    $ok ? pass($label) : fail($label);
}

echo "Provisioning de sensores de apertura Zigbee\n";
echo str_repeat('=', 60) . "\n\n";

echo "Nombres canónicos\n";
check('friendly HOTEL1', DoorSensorNaming::friendlyForPack('HOTEL1') === 'hotel1-zb-puerta');
check('friendly HOTEL2', DoorSensorNaming::friendlyForPack('HOTEL2') === 'hotel2-zb-puerta');
check('friendly HOTEL3', DoorSensorNaming::friendlyForPack('HOTEL3') === 'hotel3-zb-puerta');
check('friendly HOTEL4', DoorSensorNaming::friendlyForPack('HOTEL4') === 'hotel4-zb-puerta');
check('friendly minúsculas y guiones', DoorSensorNaming::friendlyForPack(' hotel_2 ') === 'hotel-2-zb-puerta');
check('friendly sin guiones sobrantes', DoorSensorNaming::friendlyForPack('/A//') === 'a-zb-puerta');
check('friendly vacío usa fallback', DoorSensorNaming::friendlyForPack('///') === 'puerta-zb-puerta');
check('topic de estado', DoorSensorNaming::topic('hotel1-zb-puerta') === 'zigbee2mqtt/hotel1-zb-puerta');
check('etiqueta de sala', DoorSensorNaming::labelForRoom('HOTEL2') === 'Zigbee · Puerta · HOTEL2');

echo "\nIEEE\n";
check('IEEE normalizado', DoorSensorNaming::normalizeIeee('0x983268FFFE99107B') === '0x983268fffe99107b');
check('IEEE sin prefijo rechazado', DoorSensorNaming::normalizeIeee('983268fffe99107b') === null);
check('IEEE corto rechazado', DoorSensorNaming::normalizeIeee('0x983268') === null);
check('IEEE no hex rechazado', DoorSensorNaming::normalizeIeee('0xzz3268fffe99107b') === null);

echo "\nEntrada de mapa\n";
$entry = DoorSensorNaming::mapEntry('0x983268fffe99107b');
check('external_id', $entry['external_id'] === '0x983268fffe99107b');
check('contact es PROXIMITY', $entry['entities']['contact']['sensor'] === Device::KIND_PROXIMITY);
check('contact true = OPEN', $entry['entities']['contact']['values']['true'] === 'OPEN');
check('contact false = CLOSED', $entry['entities']['contact']['values']['false'] === 'CLOSED');

echo "\nMeta del dispositivo\n";
$meta = DoorSensorNaming::mergeMeta([], '0x983268fffe99107b', 'hotel1-zb-puerta', 'SNZB-04P', 'dev');
check('provider Zigbee', $meta['provider'] === Device::TRANSPORT_ZIGBEE2MQTT);
check('modelo', $meta['model'] === 'SNZB-04P');
check('friendly_name', $meta['friendly_name'] === 'hotel1-zb-puerta');
check('topic', $meta['topic'] === 'zigbee2mqtt/hotel1-zb-puerta');
check('ieee', $meta['ieee'] === '0x983268fffe99107b');
check('mqtt_profile dev', ($meta['mqtt_profile'] ?? null) === 'dev');

$kept = DoorSensorNaming::mergeMeta(
    ['door_polarity' => 'normal', 'mqtt_profile' => 'dev'],
    '0x983268fffe99107b',
    'dev-zb-puerta',
    'SNZB-04P',
    'dev'
);
check('conserva door_polarity al reasignar', ($kept['door_polarity'] ?? null) === 'normal');
check('conserva el friendly existente', $kept['friendly_name'] === 'dev-zb-puerta');

$prod = DoorSensorNaming::mergeMeta(['mqtt_profile' => 'dev'], '0x983268fffe99107b', 'hotel3-zb-puerta', 'SNZB-04P', 'prod');
check('perfil prod limpia mqtt_profile', !array_key_exists('mqtt_profile', $prod));

echo "\nGuardas del comando\n";
$scriptPath = __DIR__ . '/../../bin/provision-door.php';
$script = file_get_contents($scriptPath);
if ($script === false) {
    fail('no se pudo leer ' . $scriptPath);
    $script = '';
}
check('dry-run por defecto', str_contains($script, "--dry-run: no se escribe nada"));
check('exige --move para cambiar de pack', str_contains($script, 'Usa --move para reasignarlo'));
check('rechaza segundo sensor en el pack', str_contains($script, 'ya tiene un sensor de puerta'));
check('no crea packs ni salas', !str_contains($script, 'INSERT INTO device_packs') && !str_contains($script, 'INSERT INTO rooms'));
check('no reinicia servicios', !str_contains($script, 'systemctl'));
check('no escribe polaridad', !str_contains($script, 'door_polarity ='));
check('emparejamiento acotado a 254 s', str_contains($script, 'entre 0 y 254 segundos'));
check('usar helper de bridge', str_contains($script, 'publish-request.js'));
check('cualquier perfil MQTT validado por la clase', str_contains($script, "ZigbeeMqttProfile::resolve(['mqtt_profile'"));
check('el canal lo manda la antena del pack', str_contains($script, "dp JOIN zigbee_antennas a ON a.id = dp.antenna_id"));
check('el mapa sale de la antena', str_contains($script, "trim((string) (\$antenna['map_file']"));
check('guarda devices.antenna_id', str_contains($script, "['antenna_id' => \$antennaId]"));
check('no provisiona un pack en otra antena', str_contains($script, 'cambia la antena del pack antes de provisionar'));

$helperPath = __DIR__ . '/../../bin/zigbee-ingress/publish-request.js';
$helper = is_file($helperPath) ? (string) file_get_contents($helperPath) : '';
check('helper existe', $helper !== '');
check('helper no lee credenciales por argv', !str_contains($helper, 'argv[3] instanceof') && str_contains($helper, 'ZIGBEE_MQTT_PASSWORD_FILE'));
check('helper admite permit_join y rename', str_contains($helper, "'permit_join'") && str_contains($helper, "'device/rename'"));
check('helper falla cerrado en acciones desconocidas', str_contains($helper, 'invalid_action'));

echo "\nRenombrado del topic\n";
check('renombra en Z2M al cambiar de friendly', str_contains($script, 'renombrado Z2M'));
check('tolera nombre ya aplicado', str_contains($script, 'already in use'));
check('limpia la entrada antigua del mapa', str_contains($script, 'DeviceMapFile::remove'));

$tmpMap = sys_get_temp_dir() . '/f145-map-' . getmypid() . '.json';
@unlink($tmpMap);
$entryA = DoorSensorNaming::mapEntry('0x983268fffe99107b');
$entryB = DoorSensorNaming::mapEntry('0x403802fffe02f33d');
$upsertA = \App\Infrastructure\Zigbee\DeviceMapFile::upsert($tmpMap, 'zigbee2mqtt/dev-zb-puerta', $entryA);
\App\Infrastructure\Zigbee\DeviceMapFile::upsert($tmpMap, 'zigbee2mqtt/hotel1-zb-puerta', $entryA);
\App\Infrastructure\Zigbee\DeviceMapFile::upsert($tmpMap, 'zigbee2mqtt/hotel2-zb-puerta', $entryB);
check('upsert crea la entrada', $upsertA['action'] === 'create');

$skipped = \App\Infrastructure\Zigbee\DeviceMapFile::remove($tmpMap, 'zigbee2mqtt/hotel2-zb-puerta', '0x983268fffe99107b');
check('remove no borra la entrada de otro IEEE', $skipped['action'] === 'skipped');

$removed = \App\Infrastructure\Zigbee\DeviceMapFile::remove($tmpMap, 'zigbee2mqtt/dev-zb-puerta', '0x983268fffe99107b');
check('remove borra solo el topic indicado', $removed['action'] === 'remove');
$mapNow = \App\Infrastructure\Zigbee\DeviceMapFile::load($tmpMap) ?? [];
check('el topic nuevo se conserva', isset($mapNow['devices']['zigbee2mqtt/hotel1-zb-puerta']));
check('el topic viejo desaparece', !isset($mapNow['devices']['zigbee2mqtt/dev-zb-puerta']));
check('el otro dispositivo sigue mapeado', isset($mapNow['devices']['zigbee2mqtt/hotel2-zb-puerta']));

$again = \App\Infrastructure\Zigbee\DeviceMapFile::remove($tmpMap, 'zigbee2mqtt/dev-zb-puerta', '0x983268fffe99107b');
check('remove es idempotente', $again['action'] === 'noop');

@unlink($tmpMap);
foreach (glob($tmpMap . '.bak-*') ?: [] as $bak) {
    @unlink($bak);
}

echo "\n";
echo str_repeat('-', 60) . "\n";
echo "Resultado: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
