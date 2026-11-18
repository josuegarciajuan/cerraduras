<?php
declare(strict_types=1);

/**
 * F147 — registro runtime de antenas.
 *
 * Run: php tests/Unit/ZigbeeAntennaRuntimeTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeeAntenna;
use App\Infrastructure\Zigbee\AntennaRuntimeConfig;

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

$dir = sys_get_temp_dir() . '/antruntime-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
$path = $dir . '/zigbee-antennas.json';

$hotel = new ZigbeeAntenna([
    'id' => 1,
    'code' => 'hotel-1',
    'external_name' => 'Antena hotel',
    'server_id' => 1,
    'pipeline_profile' => 'prod',
    'topic_prefix' => 'zigbee2mqtt',
    'mqtt_host' => '127.0.0.1',
    'mqtt_port' => 1884,
    'mqtt_username' => 'zigbee2mqtt',
    'password_file' => 'run/zigbee-mqtt.pass',
    'map_file' => 'config/zigbee2mqtt-devices.json',
    'spool_dir' => 'run/zigbee-spool',
    'ingress_status_file' => 'run/zigbee-ingress-status.json',
    'spool_status_file' => 'run/zigbee-spool-status.json',
    'ingress_unit' => 'cerraduras-zigbee-ingress',
    'spool_unit' => 'cerraduras-zigbee-spool',
]);
$office = new ZigbeeAntenna([
    'id' => 2,
    'code' => 'oficina-1',
    'external_name' => 'Antena oficina',
    'server_id' => 2,
    'pipeline_profile' => 'dev',
    'topic_prefix' => 'zigbee2mqtt',
    'mqtt_host' => '127.0.0.1',
    'mqtt_port' => 1886,
    'mqtt_username' => 'zigbee2mqtt-dev',
    'password_file' => '/etc/cerraduras/zigbee-dev-mqtt.pass',
    'map_file' => '/etc/cerraduras/zigbee-dev-map.json',
    'spool_dir' => 'run/zigbee-spool-dev',
    'ingress_status_file' => 'run/zigbee-ingress-status-dev.json',
    'spool_status_file' => 'run/zigbee-spool-status-dev.json',
    'ingress_unit' => 'cerraduras-zigbee-ingress-dev',
    'spool_unit' => 'cerraduras-zigbee-spool-dev',
]);

$doc = AntennaRuntimeConfig::build([$hotel, $office]);
check('documento version 1', ($doc['version'] ?? 0) === 1);
check('dos perfiles', count($doc['antennas'] ?? []) === 2);
check('perfil prod presente', isset($doc['antennas']['prod']));
check('perfil dev presente', isset($doc['antennas']['dev']));
check('puerto prod', ($doc['antennas']['prod']['port'] ?? 0) === 1884);

$runtime = new AntennaRuntimeConfig($path);
check('fichero ausente → vacío', $runtime->all() === []);
$backup = $runtime->write($doc);
check('escritura sin backup previo', $backup === null);
$loaded = $runtime->all();
check('relee dos perfiles', count($loaded) === 2);
check('forProfile prod', ($runtime->forProfile('prod')['code'] ?? '') === 'hotel-1');
check('forProfile desconocido → null', $runtime->forProfile('hotel-9') === null);
check('prefijo por defecto', $runtime->topicPrefix('prod') === 'zigbee2mqtt');
check('perfil vacío se normaliza a prod', ($runtime->forProfile('')['code'] ?? '') === 'hotel-1');

$before = glob($path . '.bak-*') ?: [];
$runtime->write($doc);
$after = glob($path . '.bak-*') ?: [];
check('segunda escritura crea backup', count($after) === count($before) + 1);

$meta = ['mqtt_profile' => 'dev'];
check('profileForMeta dev', AntennaRuntimeConfig::profileForMeta($meta) === 'dev');
check('profileForMeta vacío', AntennaRuntimeConfig::profileForMeta([]) === 'prod');
$meta['mqtt_profile'] = null;
check('profileForMeta null', AntennaRuntimeConfig::profileForMeta($meta) === 'prod');

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
