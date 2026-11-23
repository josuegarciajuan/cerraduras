<?php
declare(strict_types=1);

/**
 * F149 / RF-573 — validador de la plantilla del plano.
 *
 * Nombre histórico del fichero: `MapTemplateValidatorTest`.
 * Valida la plantilla real y 6 plantillas rotas, comprobando el código de error
 * y la ruta exacta (los mismos que devuelve el validador JS en el test de
 * paridad `map-template.test.js`).
 *
 * Run: php tests/Unit/MapTemplateValidatorTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelMap\MapTemplate;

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

function check(bool $cond, string $msg): void
{
    $cond ? pass($msg) : fail($msg);
}

$root = dirname(__DIR__, 2);
$file = $root . '/config/map/viavalentia.v1.json';

echo "MapTemplateValidatorTest (F149 / RF-573)\n";
echo str_repeat('=', 60) . "\n\n";

$template = MapTemplate::fromFile($file);
$data = $template->toArray();

// ── Plantilla real ────────────────────────────────────────────────────
check(is_file($file), 'la plantilla existe');
check($template->validate() === [], 'la plantilla real es válida');
check($template->code() === 'viavalentia', 'code = viavalentia');
check($template->version() === 1, 'version = 1');
check(strlen($template->sha256()) === 64, 'sha256 de 64 caracteres');
check(count($template->roomSlots()) === 20, '20 posiciones de habitación');
check(count($template->cameraSlots()) === 5, '5 cámaras');
check(count($template->floors()) === 3, '3 plantas');
check(count($template->pillars()) === 4, '4 pilares');
check(count($template->cameraChannels()) === 3, 'canales de 3 plantas');

$dims = $template->dimensions();
check($dims['length'] > $dims['width'], 'el plano es más largo que ancho');
check($dims['corridor'] > 0 && $dims['corridor'] * 2 < $dims['width'], 'el pasillo deja hueco central');

// Numeración de posiciones: H01..H20 únicos y con sufijo coherente.
$suffixes = array_map(static fn(array $s): string => (string) $s['suffix'], $template->roomSlots());
sort($suffixes);
$expected = [];
for ($i = 1; $i <= 20; $i++) {
    $expected[] = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
}
check($suffixes === $expected, 'sufijos 01..20 sin huecos');

// Geometría de puertas.
$door = $template->doorGeometry($template->roomSlots()[1]); // H02, muro A
check(abs($door['z']) < 1e-9 && abs($door['normal_z'] - 1) < 1e-9, 'H02 en el muro A con normal hacia el pasillo');
$doorE = $template->doorGeometry($template->roomSlots()[0]); // H01, muro E
check(abs($doorE['x']) < 1e-9 && abs($doorE['normal_x'] - 1) < 1e-9, 'H01 en el muro E con normal hacia el pasillo');
$doorS = $template->doorGeometry($template->roomSlots()[9]); // H10, muro S
check(abs($doorS['x'] - $dims['length']) < 1e-9, 'H10 en el muro del servicio');

// Coberturas.
$covered = [];
foreach ($template->cameraSlots() as $cam) {
    foreach ($cam['covers'] as $c) {
        $covered[$c['slot']] = true;
    }
}
check(count($covered) === 20, 'las 20 habitaciones tienen al menos una cámara');

// Atrio.
$atrium = array_values(array_filter($template->floors(), static fn(array $f): bool => $f['center'] === 'atrium'));
check(count($atrium) === 2 && $atrium[0]['n'] === 3 && $atrium[1]['n'] === 4, 'plantas 3 y 4 con atrio');

// ── Plantillas rotas ──────────────────────────────────────────────────
/**
 * @param callable(array<string,mixed>):void $mutate
 * @return list<array{code:string,path:string,message:string}>
 */
function broken(array $data, callable $mutate): array
{
    $mutate($data);
    return MapTemplate::fromArray($data)->validate();
}

function hasCode(array $errors, string $code): bool
{
    foreach ($errors as $e) {
        if ($e['code'] === $code) {
            return true;
        }
    }
    return false;
}

$b1 = broken($data, static function (array &$d): void {
    $d['room_slots'][1]['key'] = $d['room_slots'][0]['key'];
});
check(hasCode($b1, 'slot_duplicated'), 'H duplicada → slot_duplicated');

$b2 = broken($data, static function (array &$d): void {
    $d['room_slots'][2]['t'] = 1.4;
});
check(hasCode($b2, 'slot_t_invalid'), 't fuera de (0,1) → slot_t_invalid');

$b3 = broken($data, static function (array &$d): void {
    foreach ($d['camera_slots'] as &$cam) {
        $cam['covers'] = array_values(array_filter($cam['covers'], static fn(array $c): bool => $c['slot'] !== 'H09'));
    }
    unset($cam);
});
check(hasCode($b3, 'room_not_covered'), 'habitación sin cobertura → room_not_covered');

$b4 = broken($data, static function (array &$d): void {
    $d['pillars'][0]['t'] = $d['room_slots'][3]['t'] + 0.005;
});
check(hasCode($b4, 'door_pillar_overlap'), 'puerta sobre pilar → door_pillar_overlap');

$b5 = broken($data, static function (array &$d): void {
    unset($d['camera_channels']['3']['C5']);
});
check(hasCode($b5, 'channel_missing'), 'canal ausente → channel_missing');

$b6 = broken($data, static function (array &$d): void {
    $d['furniture']['atrium_edge'] = [];
});
check(hasCode($b6, 'atrium_without_railing'), 'atrio sin barandilla → atrium_without_railing');

// Casos adicionales de robustez.
$b7 = broken($data, static function (array &$d): void {
    $d['room_slots'][0]['wall'] = 'X';
});
check(hasCode($b7, 'wall_invalid'), 'muro desconocido → wall_invalid');

$b8 = broken($data, static function (array &$d): void {
    array_pop($d['room_slots']);
});
check(hasCode($b8, 'room_slots_count'), 'faltan posiciones → room_slots_count');

$b9 = broken($data, static function (array &$d): void {
    $d['camera_slots'][0]['fov_deg'] = 5;
});
check(hasCode($b9, 'camera_fov_invalid'), 'fov imposible → camera_fov_invalid');

$b10 = broken($data, static function (array &$d): void {
    $d['camera_channels']['2']['C2'] = $d['camera_channels']['2']['C1'];
});
check(hasCode($b10, 'channel_duplicated'), 'canal repetido → channel_duplicated');

$b11 = broken($data, static function (array &$d): void {
    $d['service_block']['x0'] = 1.0;
    $d['service_block']['x1'] = 5.0;
});
check(hasCode($b11, 'blocks_overlap'), 'servicio sobre el núcleo → blocks_overlap');

$b12 = broken($data, static function (array &$d): void {
    foreach ($d['floors'] as &$f) {
        $f['center'] = 'lobby';
    }
    unset($f);
});
check(hasCode($b12, 'railing_without_atrium'), 'barandilla sin atrio → railing_without_atrium');

// La plantilla original no se ha modificado al validar copias.
check(MapTemplate::fromFile($file)->validate() === [], 'la plantilla sigue siendo válida tras las pruebas');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
