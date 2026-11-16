<?php
declare(strict_types=1);

/**
 * F139 — DeviceMapFile: mapa Zigbee2MQTT v2 idempotente.
 *
 * Run: php tests/Unit/DeviceMapFileTest.php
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

$dir = sys_get_temp_dir() . '/devmap-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
$map = $dir . '/zigbee-dev-map.json';
$topic = 'zigbee2mqtt/dev-zb-puerta';
$entry = [
    'external_id' => '0x983268fffe99107b',
    'entities' => [
        'contact' => [
            'sensor' => 'PROXIMITY',
            'values' => ['true' => 'OPEN', 'false' => 'CLOSED'],
        ],
    ],
];

// 1. Fichero inexistente: se crea con version 2.
$r = DeviceMapFile::upsert($map, $topic, $entry);
check('mapa inexistente → create', $r['action'] === 'create' && $r['changed'] === true);
check('sin backup al crear', $r['backup'] === null);
$loaded = DeviceMapFile::load($map);
check('mapa escrito es JSON válido', is_array($loaded));
check('version 2', (int) ($loaded['version'] ?? 0) === 2);
check('entrada con external_id correcto', ($loaded['devices'][$topic]['external_id'] ?? '') === '0x983268fffe99107b');
check('entidad contact → PROXIMITY', ($loaded['devices'][$topic]['entities']['contact']['sensor'] ?? '') === 'PROXIMITY');
check('mapeo true→OPEN', ($loaded['devices'][$topic]['entities']['contact']['values']['true'] ?? '') === 'OPEN');

// 2. Repetir la misma entrada: noop, sin copia y sin tocar el fichero.
$before = filemtime($map);
$r2 = DeviceMapFile::upsert($map, $topic, $entry);
check('misma entrada → noop', $r2['action'] === 'noop' && $r2['changed'] === false);
check('noop no crea backup', $r2['backup'] === null);
clearstatcache();
check('noop no reescribe el fichero', filemtime($map) === $before);

// 3. Cambiar la entidad: update con copia de seguridad.
$entry2 = $entry;
$entry2['entities']['contact']['sensor'] = 'PROXIMITY';
$entry2['entities']['contact']['values']['false'] = 'CLOSED';
$entry2['label'] = 'puerta oficina';
$r3 = DeviceMapFile::upsert($map, $topic, $entry2);
check('entrada distinta → update', $r3['action'] === 'update' && $r3['changed'] === true);
check('update crea backup', is_string($r3['backup']) && is_file((string) $r3['backup']));
$loaded3 = DeviceMapFile::load($map);
check('update persistido', ($loaded3['devices'][$topic]['label'] ?? '') === 'puerta oficina');

// 4. Se conservan las entradas existentes.
$other = 'zigbee2mqtt/dev-zb-presencia';
$radar = ['external_id' => '0xa4c138718a950dcf', 'entities' => ['presence' => ['sensor' => 'PRESENCE', 'values' => ['true' => 'PRESENT', 'false' => 'ABSENT']]]];
$map2 = $dir . '/map2.json';
file_put_contents($map2, json_encode(['version' => 2, 'devices' => [$other => $radar]], JSON_PRETTY_PRINT));
DeviceMapFile::upsert($map2, $topic, $entry);
$loaded4 = DeviceMapFile::load($map2);
check('conserva el radar existente', ($loaded4['devices'][$other]['external_id'] ?? '') === '0xa4c138718a950dcf');
check('añade la puerta', isset($loaded4['devices'][$topic]));

// 5. JSON inválido: error explícito, sin sobrescribir.
$bad = $dir . '/bad.json';
file_put_contents($bad, '{ esto no es json');
$threw = false;
try {
    DeviceMapFile::upsert($bad, $topic, $entry);
} catch (RuntimeException $e) {
    $threw = str_contains($e->getMessage(), 'JSON inválido');
}
check('JSON inválido lanza error claro', $threw);
check('JSON inválido no se sobrescribe', trim((string) file_get_contents($bad)) === '{ esto no es json');

// 6. Directorio inexistente: error explícito.
$threw2 = false;
try {
    DeviceMapFile::upsert($dir . '/no-existe/map.json', $topic, $entry);
} catch (RuntimeException $e) {
    $threw2 = str_contains($e->getMessage(), 'directorio');
}
check('directorio inexistente lanza error', $threw2);

// limpieza
foreach (glob($dir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($dir);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
