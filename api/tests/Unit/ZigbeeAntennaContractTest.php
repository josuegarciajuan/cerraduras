<?php
declare(strict_types=1);

/**
 * F147 — contrato de rutas, scopes y migración.
 *
 * Run: php tests/Unit/ZigbeeAntennaContractTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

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

$root = dirname(__DIR__, 2);
$routes = (string) file_get_contents($root . '/public/index.php');
check('ruta servidores', str_contains($routes, "/api/v1/zigbee/servers"));
check('ruta antenas', str_contains($routes, "/api/v1/zigbee/antennas"));
check('ruta probe antena', str_contains($routes, "/api/v1/zigbee/antennas/{id}/probe"));
check('ruta pairing', str_contains($routes, "/api/v1/zigbee/antennas/{id}/pairing"));
check('ruta pipeline', str_contains($routes, "/api/v1/zigbee/antennas/{id}/pipeline/apply"));
check('ruta preview pack', str_contains($routes, "/api/v1/device-packs/{id}/antenna-preview"));
check('ruta transfer pack', str_contains($routes, "/api/v1/device-packs/{id}/antenna-transfer"));
check('ruta estado transfer', str_contains($routes, "/api/v1/zigbee/transfers/{id}"));
check('ruta retry', str_contains($routes, "/api/v1/zigbee/transfers/{id}/retry"));
check('ruta finish', str_contains($routes, "/api/v1/zigbee/transfers/{id}/finish"));
check('ruta cancel', str_contains($routes, "/api/v1/zigbee/transfers/{id}/cancel"));
check('scope zigbee:write', substr_count($routes, 'zigbee:write') >= 8);
check('scope zigbee:read', str_contains($routes, 'zigbee:read') || str_contains($routes, "rooms:read"));

$auth = (string) file_get_contents($root . '/src/Http/Middlewares/AuthApiKeyMiddleware.php');
check('admin tiene zigbee:write', str_contains($auth, "'zigbee:read', 'zigbee:write'"));
check('operator tiene zigbee:read', substr_count($auth, "'zigbee:read'") >= 2);

$migration = (string) file_get_contents($root . '/migrations/0163_zigbee_antennas.sql');
foreach (['zigbee_servers', 'zigbee_antennas', 'zigbee_pack_transfers', 'zigbee_pack_transfer_devices'] as $table) {
    check('tabla ' . $table, str_contains($migration, $table));
}
check('packs con antenna_id', str_contains($migration, 'ADD COLUMN `antenna_id`'));
check('devices con antenna_id', str_contains($migration, 'ADD COLUMN `antenna_id` BIGINT UNSIGNED NULL AFTER `transport`'));

$start = (string) file_get_contents($root . '/../start-all.sh');
$stop = (string) file_get_contents($root . '/../stop-all.sh');
check('start-all soporta unidades @', str_contains($start, 'cerraduras-zigbee-ingress@*'));
check('stop-all soporta unidades @', str_contains($stop, 'cerraduras-zigbee-spool@*'));

$seed = (string) file_get_contents($root . '/bin/zigbee-antenna-seed.php');
check('seed con HOTEL1', str_contains($seed, "'HOTEL1' => 'oficina-1'"));
check('seed con HOTEL4', str_contains($seed, "'HOTEL4' => 'oficina-1'"));
check('seed con PACK_ZIGBEE', str_contains($seed, "'PACK_ZIGBEE' => 'hotel-1'"));
check('seed no pisa antenas existentes', str_contains($seed, 'antenna_id IS NULL'));

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
