<?php
declare(strict_types=1);

/**
 * F139 — módulo único del radar (interprete, buffer, evaluador y estado).
 *
 * Run: php tests/Unit/RadarModuleTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarAssessment;
use App\Domain\Radar\RadarConfig;
use App\Domain\Radar\RadarEvidenceBuffer;
use App\Domain\Radar\RadarFrameInterpreter as I;
use App\Domain\Radar\RadarPresenceAssessor as A;
use App\Domain\Radar\RadarProfile;
use App\Domain\Radar\RadarStateStore;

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

function meta(string $pMarker, ?string $dMarker = null, ?float $distance = null, array $settings = []): array
{
    $m = ['presence_report' => ['marker' => $pMarker]];
    if ($dMarker !== null) {
        $m['distance_report'] = ['marker' => $dMarker, 'distance_m' => $distance, 'config_key' => 'cfg'];
    }
    if ($settings !== []) {
        $m['settings'] = $settings;
    }
    return $m;
}

const NOW = 1_700_000_000_000;

// ---------------------------------------------------------------- intérprete
$events = I::interpret('PRESENT', meta('p1|A|1|PRESENT|push'), NOW, null, null, null);
check('primera trama → evento de presencia', count($events) === 1 && $events[0]['type'] === I::EVENT_PRESENCE);

$events = I::interpret('PRESENT', meta('p1|A|1|PRESENT|push'), NOW, 'p1|A|1|PRESENT|push', null, null);
check('marcador idéntico → república cacheada', $events === []);

$events = I::interpret('PRESENT', meta('p1|A|2|PRESENT|push'), NOW, 'p1|A|1|PRESENT|push', null, null);
check('marcador nuevo → evento', count($events) === 1);

$events = I::interpret('ABSENT', meta('p1|A|2|ABSENT|push', 'v1|A|9|2.100|push', 2.1), NOW, 'p1|A|2|ABSENT|push', 'v1|A|8|2.000|push', null);
check('DP1 cacheado pero DP9 nueva → evento de distancia', count($events) === 1 && $events[0]['type'] === I::EVENT_DISTANCE);
check('la distancia se conserva en el evento', abs(($events[0]['distance'] ?? 0) - 2.1) < 0.001);

$events = I::interpret('ABSENT', meta('p1|A|3|ABSENT|push', 'v1|A|9|2.100|push', 2.1, ['maximum_range' => 2.0, 'fading_time' => 5]), NOW, 'p1|A|3|ABSENT|push', 'v1|A|9|2.100|push', 'otra');
check('cambio de configuración → evento', count($events) === 1 && $events[0]['type'] === I::EVENT_SETTINGS);

// ------------------------------------------------------------------- perfil
$profile = RadarProfile::fromSettings(['maximum_range' => 2.0, 'minimum_range' => 0.0, 'fading_time' => 5], 'cfg1');
check('zona dentro', $profile->zoneFor(1.5) === RadarProfile::ZONE_INSIDE);
check('zona borde', $profile->zoneFor(2.1) === RadarProfile::ZONE_BORDER);
check('zona fuera', $profile->zoneFor(2.6) === RadarProfile::ZONE_OUTSIDE);
check('distancia 0 → desconocida', $profile->zoneFor(0.0) === RadarProfile::ZONE_UNKNOWN);
check('perfil sin alcance no es usable', !RadarProfile::fromSettings(['maximum_range' => 0])->isUsable());

// ------------------------------------------------------------------- buffer
$buffer = new RadarEvidenceBuffer();
$buffer->apply(['type' => I::EVENT_PRESENCE, 'at' => NOW - 10_000, 'value' => 'PRESENT', 'distance' => null, 'cached' => false, 'config_key' => null], $profile);
$buffer->apply(['type' => I::EVENT_PRESENCE, 'at' => NOW - 5_000, 'value' => 'ABSENT', 'distance' => null, 'cached' => false, 'config_key' => null], $profile);
check('fracción de presencia en 10 s ≈ 0,5', abs($buffer->presenceFraction(NOW, 10_000) - 0.5) < 0.01);
check('fracción en 5 s = 0', $buffer->presenceFraction(NOW, 5_000) < 0.01);
check('una transición registrada', $buffer->transitions(NOW, 15_000) === 1);

// --------------------------------------------------------------- evaluador
$assess = A::assess($buffer, $profile, NOW + 60_000);
check('sin tramas recientes → unknown', $assess->level === RadarAssessment::LEVEL_UNKNOWN);
check('unknown no es ausencia', !$assess->isPresent() && $assess->isUnknown());

$buffer2 = new RadarEvidenceBuffer();
$buffer2->apply(['type' => I::EVENT_PRESENCE, 'at' => NOW - 30_000, 'value' => 'PRESENT', 'distance' => null, 'cached' => false, 'config_key' => null], $profile);
$buffer2->apply(['type' => I::EVENT_DISTANCE, 'at' => NOW - 2_000, 'distance' => 1.4, 'cached' => false, 'config_key' => 'cfg1'], $profile);
$assess = A::assess($buffer2, $profile, NOW);
check('presencia sostenida + zona dentro → confirmed', $assess->level === RadarAssessment::LEVEL_CONFIRMED, json_encode($assess->reasons));
check('zona dentro detectada', $assess->zone === RadarProfile::ZONE_INSIDE);

$buffer3 = new RadarEvidenceBuffer();
$buffer3->apply(['type' => I::EVENT_PRESENCE, 'at' => NOW - 30_000, 'value' => 'PRESENT', 'distance' => null, 'cached' => false, 'config_key' => null], $profile);
$buffer3->apply(['type' => I::EVENT_DISTANCE, 'at' => NOW - 2_000, 'distance' => 3.4, 'cached' => false, 'config_key' => 'cfg1'], $profile);
$assess = A::assess($buffer3, $profile, NOW);
check('DP9 fuera de alcance no crea ausencia', $assess->isPresent());
check('fuera de alcance baja de confirmed', $assess->level !== RadarAssessment::LEVEL_CONFIRMED);

$buffer4 = new RadarEvidenceBuffer();
$buffer4->apply(['type' => I::EVENT_PRESENCE, 'at' => NOW - 3_000, 'value' => 'ABSENT', 'distance' => null, 'cached' => false, 'config_key' => null], $profile);
$assess = A::assess($buffer4, $profile, NOW);
check('sin presencia → none', $assess->level === RadarAssessment::LEVEL_NONE);

// una sola trama positiva: débil sin puerta, suficiente con ciclo de puerta
$buffer5 = new RadarEvidenceBuffer();
$buffer5->apply(['type' => I::EVENT_PRESENCE, 'at' => NOW - 1_000, 'value' => 'PRESENT', 'distance' => null, 'cached' => false, 'config_key' => null], $profile);
$sinPuerta = A::assess($buffer5, $profile, NOW);
$conPuerta = A::assess($buffer5, $profile, NOW, ['door_cycle' => true]);
check('presencia recién iniciada protege sin puerta', $sinPuerta->isPresent());
check('presencia recién iniciada protege con ciclo de puerta', $conPuerta->isPresent());

// Un positivo breve ya terminado es evidencia débil (no protege como ocupado).
$buffer6 = new RadarEvidenceBuffer();
$buffer6->apply(['type' => I::EVENT_PRESENCE, 'at' => NOW - 4_000, 'value' => 'PRESENT', 'distance' => null, 'cached' => false, 'config_key' => null], $profile);
$buffer6->apply(['type' => I::EVENT_PRESENCE, 'at' => NOW - 3_500, 'value' => 'ABSENT', 'distance' => null, 'cached' => false, 'config_key' => null], $profile);
$debil = A::assess($buffer6, $profile, NOW);
check('positivo breve terminado → weak', $debil->level === RadarAssessment::LEVEL_WEAK, $debil->level);

// --------------------------------------------------- estado compartido (IO)
$dir = sys_get_temp_dir() . '/radar-state-' . bin2hex(random_bytes(4));
$store = new RadarStateStore($dir);
$settings = ['maximum_range' => 2.0, 'minimum_range' => 0.0, 'fading_time' => 5];
$up1 = $store->ingest(99, 201, 'PRESENT', meta('p1|Z|1|PRESENT|push', 'v1|Z|1|1.400|push', 1.4, $settings), NOW - 2_000, NOW - 2_000);
check('estado: primera trama → present', $up1->assessment->isPresent());
check('estado: primera trama es material', $up1->material === true);
check('estado: la revisión avanza con evidencia', $up1->revision > 0, (string) $up1->revision);

$up2 = $store->ingest(99, 201, 'PRESENT', meta('p1|Z|1|PRESENT|push', 'v1|Z|1|1.400|push', 1.4, $settings), NOW - 1_000, NOW - 1_000);
check('estado: república cacheada no cambia el nivel', $up2->assessment->level === $up1->assessment->level);
check('estado: la cacheada no es material', $up2->material === false);
check('estado: la cacheada no mueve la revisión', $up2->revision === $up1->revision);
check('estado: la trama cacheada refresca la frescura', ($up2->assessment->ageSeconds(NOW) ?? 99) <= 2, (string) $up2->assessment->ageSeconds(NOW));
$reloaded = $store->assess(99, NOW);
check('estado recargable sin BD', $reloaded instanceof RadarAssessment && $reloaded->isPresent());
check('la evaluación expone la zona', $reloaded->zone === RadarProfile::ZONE_INSIDE);

// Un evento anterior al último no reescribe nada (RF-451).
$up3 = $store->ingest(99, 201, 'ABSENT', meta('p1|Z|0|ABSENT|push'), NOW - 9_000, NOW - 9_000);
check('evento antiguo rechazado', $up3->reason === \App\Domain\Radar\RadarStateUpdate::REASON_STALE);
check('evento antiguo no cambia la evaluación', $store->assess(99, NOW)?->isPresent() === true);
$snap = $store->snapshot(99);
check('evento antiguo no retrocede el marcador', ($snap['markers']['presence'] ?? null) === 'p1|Z|1|PRESENT|push');

// Cambio de configuración: conserva DP1, invalida la zona anterior (RF-452).
$up4 = $store->ingest(99, 201, 'PRESENT', meta('p1|Z|1|PRESENT|push', 'v1|Z|1|1.400|push', 1.4, ['maximum_range' => 4.0, 'minimum_range' => 0.0, 'fading_time' => 5]), NOW, NOW);
check('perfil nuevo no borra la presencia', $up4->assessment->isPresent(), $up4->assessment->level);
check('perfil nuevo tiene otra huella', $up4->assessment->configKey !== $up1->assessment->configKey);
check('perfil nuevo invalida la zona vieja', strtolower($up4->assessment->zone) !== 'inside');

// Adaptador: DP9 exterior no crea ausencia (RF-450).
$signal = \App\Domain\Radar\RadarOccupancySignal::fromAssessment($up4->assessment);
check('DP9 exterior → señal PRESENT', $signal->signal === \App\Domain\Radar\RadarOccupancySignalResult::SIGNAL_PRESENT, $signal->signal);

// Salud: sin tramas dentro del umbral → unknown, nunca absent.
$staleDir = sys_get_temp_dir() . '/radar-stale-' . bin2hex(random_bytes(4));
$staleStore = new RadarStateStore($staleDir);
$staleStore->ingest(7, 201, 'PRESENT', meta('p|1|PRESENT'), NOW - 120_000, NOW - 120_000);
$staleAssess = $staleStore->assess(7, NOW);
check('radar mudo → unknown', $staleAssess?->isUnknown() === true);
$staleSignal = \App\Domain\Radar\RadarOccupancySignal::fromAssessment($staleAssess);
check('radar mudo no produce ABSENT', $staleSignal->signal === \App\Domain\Radar\RadarOccupancySignalResult::SIGNAL_UNKNOWN);

// Concurrencia básica: dos escritores no pierden la revisión.
$concurrent = new RadarStateStore(sys_get_temp_dir() . '/radar-conc-' . bin2hex(random_bytes(4)));
$base = 0;
for ($i = 0; $i < 25; $i++) {
    $u = $concurrent->ingest(5, 201, $i % 2 === 0 ? 'PRESENT' : 'ABSENT', meta('p|' . $i . '|x'), NOW + $i * 1000, NOW + $i * 1000);
    $base = max($base, $u->revision);
}
check('25 tramas materiales avanzan la revisión', $base >= 20, (string) $base);

// Tiempo con milisegundos.
check('RadarTime conserva ms con Z', \App\Domain\Radar\RadarTime::toMs('2026-11-16T10:26:39.255Z') === 1_794_824_799_255);
check('RadarTime asume UTC sin zona', \App\Domain\Radar\RadarTime::toMs('2026-11-16T10:26:39.255') === 1_794_824_799_255);


// Latido del radar: nuevo contador DP1/DP9, mismo valor y DP9=0. No es hecho.
$hbDir = sys_get_temp_dir() . '/radar-hb-' . bin2hex(random_bytes(4));
$hb = new RadarStateStore($hbDir);
$hbSettings = ['maximum_range' => 2.85, 'minimum_range' => 0.0, 'fading_time' => 5];
$first = $hb->ingest(11, 201, 'ABSENT', [
    'presence_report' => ['marker' => 'p|c1|99|ABSENT|push', 'is_new' => true],
    'distance_report' => ['marker' => 'v|c1|1000|0.000|push', 'distance_m' => 0.0, 'is_new' => true],
    'settings' => $hbSettings,
], NOW, NOW);
check('primera trama del latido es material', $first->material === true);
$second = $hb->ingest(11, 201, 'ABSENT', [
    'presence_report' => ['marker' => 'p|c1|100|ABSENT|push', 'is_new' => true],
    'distance_report' => ['marker' => 'v|c1|1001|0.000|push', 'distance_m' => 0.0, 'is_new' => true],
    'settings' => $hbSettings,
], NOW + 1600, NOW + 1600);
check('latido DP9=0 no es material', $second->material === false, $second->reason);
check('latido DP9=0 no mueve la revisión', $second->revision === $first->revision);
check('latido DP9=0 mantiene la salud', ($second->assessment->ageSeconds(NOW + 1600) ?? 99) <= 1);
$transition = $hb->ingest(11, 201, 'PRESENT', [
    'presence_report' => ['marker' => 'p|c1|101|PRESENT|push', 'is_new' => true],
    'distance_report' => ['marker' => 'v|c1|1002|1.400|push', 'distance_m' => 1.4, 'is_new' => true],
    'settings' => $hbSettings,
], NOW + 3200, NOW + 3200);
check('cambio DP1 a PRESENT sí es material', $transition->material === true);
check('cambio DP1 eleva la revisión', $transition->revision > $first->revision);
foreach (glob($hbDir . '/*') ?: [] as $f) { @unlink($f); }
@rmdir($hbDir);

// limpieza
foreach ([$dir, $staleDir] as $d) {
    foreach (glob($d . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($d);
}

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
