<?php
declare(strict_types=1);

/**
 * Provisioning de interruptores de luz Zigbee por pack (F148).
 *
 * Verifica nombres/entradas de mapa y las guardas de
 * `bin/provision-switch.php` sin tocar base de datos, mapa ni MQTT.
 *
 * Run:
 *   php tests/Unit/SwitchProvisioningTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Devices\Device;
use App\Domain\Zigbee\ZigbeeAntennaNaming;
use App\Infrastructure\Zigbee\DeviceMapFile;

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

echo "Provisioning de interruptores Zigbee\n";
echo str_repeat('=', 60) . "\n\n";

echo "Nombres canónicos\n";
check('friendly HOTEL4', ZigbeeAntennaNaming::friendlyForKind('HOTEL4', 'SWITCH') === 'hotel4-zb-luz');
check('friendly índice 2', ZigbeeAntennaNaming::friendlyForKind('HOTEL4', 'SWITCH', 2) === 'hotel4-zb-luz-2');
check('friendly minúsculas y guiones', ZigbeeAntennaNaming::friendlyForKind(' hotel_4 ', 'SWITCH') === 'hotel-4-zb-luz');
check('topic de estado', ZigbeeAntennaNaming::topic('hotel4-zb-luz') === 'zigbee2mqtt/hotel4-zb-luz');
check('prefijo alternativo', ZigbeeAntennaNaming::topic('hotel4-zb-luz', 'casa') === 'casa/hotel4-zb-luz');

echo "\nEntrada de mapa\n";
$entry = ZigbeeAntennaNaming::mapEntry('0xF044D3FFFEABC123', 'SWITCH');
check('external_id normalizado', $entry['external_id'] === '0xf044d3fffeabc123');
check('state es SWITCH', $entry['entities']['state']['sensor'] === Device::KIND_SWITCH);
check('state ON = ON', $entry['entities']['state']['values']['ON'] === 'ON');
check('state OFF = OFF', $entry['entities']['state']['values']['OFF'] === 'OFF');

echo "\nGuardas del comando\n";
$scriptPath = __DIR__ . '/../../bin/provision-switch.php';
$script = file_get_contents($scriptPath);
if ($script === false) {
    fail('no se pudo leer ' . $scriptPath);
    $script = '';
}
check('existe el comando', $script !== '');
check('dry-run por defecto', str_contains($script, '--dry-run: no se escribe nada'));
check('exige --move para cambiar de pack', str_contains($script, 'Usa --move para reasignarlo'));
check('rechaza segundo interruptor en el pack', str_contains($script, 'ya tiene un interruptor'));
check('valida la antena del perfil', str_contains($script, 'pero --mqtt-profile='));
check('fija devices.antenna_id', str_contains($script, 'UPDATE devices SET antenna_id'));
check('usa el naming canónico', str_contains($script, 'ZigbeeAntennaNaming::friendlyForKind'));
check('usa el mapa de ZigbeeAntennaNaming', str_contains($script, 'ZigbeeAntennaNaming::mapEntry'));
check('no crea packs ni salas', !str_contains($script, 'INSERT INTO device_packs') && !str_contains($script, 'INSERT INTO rooms'));
check('no reinicia servicios', !str_contains($script, 'systemctl'));
check('sin integración Tuya', !str_contains($script, 'TUYA_ACCESS') && !str_contains($script, 'tuya-pulsar'));

echo "\nRenombrado del topic\n";
check('renombra en Z2M al cambiar de friendly', str_contains($script, 'renombrado Z2M'));
check('tolera nombre ya aplicado', str_contains($script, 'already in use'));
check('limpia la entrada antigua del mapa', str_contains($script, 'DeviceMapFile::remove'));

$tmpMap = sys_get_temp_dir() . '/f148-map-' . getmypid() . '.json';
@unlink($tmpMap);
$light = ZigbeeAntennaNaming::mapEntry('0xf044d3fffeabc123', 'SWITCH');
$created = DeviceMapFile::upsert($tmpMap, 'zigbee2mqtt/hotel4-zb-luz', $light);
check('upsert crea la entrada', $created['action'] === 'create');
$loaded = DeviceMapFile::load($tmpMap) ?? [];
check('el topic queda mapeado', isset($loaded['devices']['zigbee2mqtt/hotel4-zb-luz']));
check('el sensor es SWITCH', ($loaded['devices']['zigbee2mqtt/hotel4-zb-luz']['entities']['state']['sensor'] ?? '') === 'SWITCH');
@unlink($tmpMap);
foreach (glob($tmpMap . '.bak-*') ?: [] as $bak) {
    @unlink($bak);
}

echo "\n";
echo str_repeat('-', 60) . "\n";
echo "Resultado: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
