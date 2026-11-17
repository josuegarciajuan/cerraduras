<?php
declare(strict_types=1);

/**
 * F142 — catálogo de modelos de radar, perfiles y rasgos.
 *
 * Comprueba:
 *  - el registro carga el catálogo real y conserva los valores del ZY-M100 que
 *    ya estaban en producción (no se ha perdido el modelo anterior);
 *  - la identidad Zigbee resuelve el modelo correcto;
 *  - el WZ-M100 traduce `sensitivity` → `radar_sensitivity` y publica en sus
 *    propios nombres;
 *  - un radar desconocido cae en el perfil genérico sin inventar distancia.
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarModel;
use App\Domain\Radar\RadarTraits;
use App\Infrastructure\Radar\RadarModelRegistry;
use App\Infrastructure\Radar\RadarProfileResolver;
use App\Infrastructure\Zigbee\ZigbeeRadarCalibrationService;

$PASS = 0;
$FAIL = 0;

function pass(string $m): void { global $PASS; $PASS++; echo "  ✅ {$m}\n"; }
function fail(string $m): void { global $FAIL; $FAIL++; echo "  ❌ {$m}\n"; }
function same(string $l, mixed $a, mixed $e): void
{
    $a === $e ? pass($l) : fail($l . ' — expected ' . var_export($e, true) . ', got ' . var_export($a, true));
}
function check(string $l, bool $c): void { $c ? pass($l) : fail($l); }

$registry = RadarModelRegistry::default();

// ---------- catálogo ----------
check('el catálogo real se carga (no cae al mínimo)', count($registry->all()) >= 3);
check('existe zy-m100', $registry->has('zy-m100'));
check('existe wz-m100', $registry->has('wz-m100'));
check('existe generic-dp1', $registry->has('generic-dp1'));

$zy = $registry->byId('zy-m100');
$wz = $registry->byId('wz-m100');

// ---------- no se ha perdido el modelo anterior ----------
same('ZY conserva la sensibilidad 0–9', $zy->parameters()['radar_sensitivity']['min'], 0.0);
same('ZY conserva la rejilla de 0,15 m', $zy->parameters()['maximum_range']['step'], 0.15);
same('ZY conserva su base (alcance 6,0)', $zy->baseline()['maximum_range'], 6.0);
same('ZY conserva su base (fading 15,5)', $zy->baseline()['fading_time'], 15.5);
same('ZY no inventa nombres: escribe 5 claves', count($zy->writableFields()), 5);
check('ZY publica radar_sensitivity', in_array('radar_sensitivity', $zy->writableFields(), true));
check('ZY no publica sensitivity', !in_array('sensitivity', $zy->writableFields(), true));
same('ZY no tiene ajustes propios', $zy->extras(), []);
same('ZY conserva el tope de 9,5 m', $zy->parameters()['maximum_range']['max'], 9.5);
same(
    'la rejilla del ZY coincide con las constantes históricas',
    ZigbeeRadarCalibrationService::normalizeCommands(['maximum_range' => 3.0], $zy),
    ['maximum_range' => 3.0]
);
same(
    'el ZY sigue aceptando sensibilidad 0',
    $zy->normalizeCommands(['radar_sensitivity' => 0])['radar_sensitivity'],
    0
);

// ---------- peculiaridades del WZ ----------
same('WZ exige sensibilidad mínima 1', $wz->parameters()['radar_sensitivity']['min'], 1.0);
same('WZ baja la sensibilidad 0 a 1', $wz->normalizeCommands(['radar_sensitivity' => 0])['radar_sensitivity'], 1);
same('WZ rejilla de alcance 0,1 m', $wz->parameters()['maximum_range']['step'], 0.1);
same('WZ fading mínimo 5 s', $wz->parameters()['fading_time']['min'], 5.0);
check('WZ escribe sensitivity, no radar_sensitivity', in_array('sensitivity', $wz->writableFields(), true) && !in_array('radar_sensitivity', $wz->writableFields(), true));
check('WZ declara interval_time como ajuste propio', isset($wz->extras()['interval_time']));
same(
    'WZ traduce los comandos a sus nombres',
    $wz->toDevicePayload(['radar_sensitivity' => 7, 'maximum_range' => 2.4, 'interval_time' => 5]),
    ['sensitivity' => 7, 'maximum_range' => 2.4, 'interval_time' => 5]
);
same(
    'WZ no publica claves que no conoce',
    $wz->toDevicePayload(['radar_sensitivity' => 7, 'invented' => 1]),
    ['sensitivity' => 7]
);
same(
    'WZ ajusta fading 7 a su rejilla de 5',
    $wz->normalizeCommands(['fading_time' => 7])['fading_time'],
    5.0
);
same('WZ arrastra interval_time de su perfil', $wz->normalizeCommands([])['interval_time'], 5.0);

// ---------- identidad ----------
$zyIdentity = ['manufacturer' => '_TZE204_qasjif9e', 'model_id' => 'TS0601', 'software_build_id' => 'Zigbee module: 1.0.10, MCU module: 1.0.3'];
$wzIdentity = ['manufacturer' => '_TZE204_laokfqwu', 'model_id' => 'TS0601', 'software_build_id' => 'Zigbee module: 1.0.10, MCU module: 1.0.8'];
same('la identidad del ZY resuelve zy-m100', array_map(fn ($m) => $m->id, $registry->matches($zyIdentity)), ['zy-m100']);
same('la identidad del WZ resuelve wz-m100', array_map(fn ($m) => $m->id, $registry->matches($wzIdentity)), ['wz-m100']);
same('un fabricante desconocido no resuelve nada', $registry->matches(['manufacturer' => '_X', 'model_id' => 'TS0601', 'software_build_id' => null]), []);

// ---------- rasgos ----------
$zyTraits = RadarTraits::fromModel($zy);
$wzTraits = RadarTraits::fromModel($wz);
check('ZY declara la distancia dispersa (no fiable)', $zyTraits->distanceIsSparse() && !$zyTraits->trustsDistance());
check('WZ declara la distancia dispersa', $wzTraits->distanceIsSparse());
check('el perfil genérico no confía en la distancia', !RadarTraits::generic()->trustsDistance());
same('el perfil genérico no tiene modelo', RadarTraits::generic()->modelId, 'generic-dp1');
check('ZY conserva el quirk de quedarse mudo con presencia', $zyTraits->hasQuirk(RadarTraits::QUIRK_MUTE_WHEN_PRESENT));

// ---------- resolución por ficha ----------
$metaWz = ['model' => 'wz-m100'];
same('la ficha sin perfil usa el modelo declarado', $registry->forDeviceMeta($metaWz)->id, 'wz-m100');
$metaProfile = ['model' => 'wz-m100', 'radar_profile' => ['id' => 'zy-m100']];
same('el perfil guardado manda sobre el campo model', $registry->forDeviceMeta($metaProfile)->id, 'zy-m100');
same('una ficha sin nada usa el modelo por defecto', $registry->forDeviceMeta([])->id, 'zy-m100');
same(
    'la ficha de un radar desconocido conserva su perfil genérico',
    $registry->forDeviceMeta(['radar_profile' => ['id' => 'generic-dp1']])->id,
    'generic-dp1'
);

// ---------- resolución de perfil ----------
$resolver = new RadarProfileResolver($registry);
$p = $resolver->resolve($wzIdentity);
same('primera conexión del WZ: identificado por identidad', [$p['id'], $p['status'], $p['resolved_by']], ['wz-m100', 'identified', 'identity']);
$p = $resolver->resolve($zyIdentity);
same('primera conexión del ZY: identificado por identidad', [$p['id'], $p['status']], ['zy-m100', 'identified']);
$p = $resolver->resolve(['manufacturer' => '_X', 'model_id' => 'TS0601', 'software_build_id' => null]);
same('modelo desconocido: genérico y avisado', [$p['id'], $p['status'], $p['resolved_by']], ['generic-dp1', 'unsupported', 'generic']);
$p = $resolver->resolve(null);
same('sin identidad: provisional genérico', [$p['id'], $p['status']], ['generic-dp1', 'provisional']);
$p = $resolver->resolve($wzIdentity, 'zy-m100');
same('el perfil explícito manda', [$p['id'], $p['resolved_by']], ['zy-m100', 'explicit']);

// Una identidad que coincide con dos variantes → conservadora y provisional.
$twoMatchCatalog = json_decode(file_get_contents(__DIR__ . '/../../config/radar-models.json'), true);
$twoMatchCatalog['models'][] = [
    'id' => 'zy-m100-b',
    'label' => 'ZY-M100 variante B',
    'family' => 'zy-m100',
    'identity' => [
        'manufacturers' => ['_TZE204_qasjif9e'],
        'model_ids' => ['TS0601'],
    ],
    'fields' => ['radar_sensitivity' => ['canonical' => 'radar_sensitivity', 'write' => true]],
    'parameters' => ['radar_sensitivity' => ['min' => 0, 'max' => 9, 'step' => 1], 'minimum_range' => ['min' => 0, 'max' => 9.5, 'step' => 0.15], 'maximum_range' => ['min' => 0.15, 'max' => 9.5, 'step' => 0.15], 'detection_delay' => ['min' => 0, 'max' => 10, 'step' => 0.1], 'fading_time' => ['min' => 0.5, 'max' => 1500, 'step' => 0.5]],
    'baseline' => ['maximum_range' => 6, 'minimum_range' => 0.6, 'radar_sensitivity' => 7, 'detection_delay' => 0.1, 'fading_time' => 15.5],
    'distance' => ['reliability' => 'none'],
];
$twoRegistry = RadarModelRegistry::fromArray($twoMatchCatalog);
$twoResolver = new RadarProfileResolver($twoRegistry);
$p = $twoResolver->resolve($zyIdentity);
same('identidad ambigua: se usa la variante conservadora', [$p['status'], $p['resolved_by'], $p['id']], ['provisional', 'conservative', 'zy-m100-b']);
check('la ambigüedad guarda los candidatos', in_array('zy-m100-b', (array) ($p['evidence']['candidates'] ?? []), true));

// Caracterización: con muchos episodios sin DP9, la variante fiable se descarta.
$c = $twoResolver->characterize($p, ['episodes' => 40, 'with_distance' => 2]);
same('caracterización elige la variante que encaja con la evidencia', [$c['id'], $c['status'], $c['resolved_by']], ['zy-m100-b', 'identified', 'characterization']);
$p2 = $twoResolver->resolve($zyIdentity);
$c2 = $twoResolver->characterize($p2, ['episodes' => 5, 'with_distance' => 1]);
same('con pocos episodios no se decide', $c2['status'], 'provisional');

// Reconciliación: si cambia la identidad, se vuelve a resolver.
$stored = $resolver->resolve($wzIdentity);
check('sin cambios de identidad no se reescribe', $resolver->reconcile($stored, $wzIdentity) === null);
$changed = $resolver->reconcile($stored, $zyIdentity);
same('un cambio de identidad re-resuelve el perfil', $changed['id'] ?? null, 'zy-m100');

echo "\n" . ($FAIL === 0 ? "OK" : "FAIL") . ": {$PASS} passed, {$FAIL} failed\n";
exit($FAIL === 0 ? 0 : 1);
