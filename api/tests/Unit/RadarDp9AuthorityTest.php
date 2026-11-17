<?php
declare(strict_types=1);

/**
 * F142.3 — autoridad de la DP9 sobre el buffer DP1.
 *
 * Un modelo con `authority: absent` convierte una contradicción sostenida
 * (DP1 presente + ecos fuera de zona, con la mediana también fuera) en
 * AUSENCIA operativa. El resto de modelos conserva F142.1: UNKNOWN.
 *
 * Run: php tests/Unit/RadarDp9AuthorityTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarAssessment;
use App\Domain\Radar\RadarDistanceConsistencyPolicy as P;
use App\Domain\Radar\RadarDistanceConsistencyResult as R;
use App\Domain\Radar\RadarEvidenceBuffer;
use App\Domain\Radar\RadarFrameInterpreter as I;
use App\Domain\Radar\RadarOccupancySignal;
use App\Domain\Radar\RadarOccupancySignalResult as S;
use App\Domain\Radar\RadarPresenceAssessor;
use App\Domain\Radar\RadarProfile;
use App\Infrastructure\Radar\RadarModelRegistry;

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

const NOW = 1_700_000_000_000;

function settings(float $max = 1.5): array
{
    return [
        'maximum_range' => $max,
        'minimum_range' => 0.6,
        'radar_sensitivity' => 6,
        'detection_delay' => 0.1,
        'fading_time' => 15,
    ];
}

function profile(float $max = 1.5): RadarProfile
{
    return RadarProfile::fromSettings(settings($max));
}

function config(array $overrides = []): array
{
    return array_merge([
        'enabled' => true,
        'window_s' => 15,
        'min_span_s' => 8,
        'min_samples' => 5,
        'outside_fraction' => 0.8,
        'inside_grace_s' => 3,
        'authority' => R::AUTHORITY_UNKNOWN,
        'median_samples' => 5,
    ], $overrides);
}

/** Rasgos serializados tal y como los guarda el store. */
function traits(array $consistency): array
{
    return ['model_id' => 'generic-dp1', 'distance_consistency' => P::normalizeConfig($consistency)];
}

/**
 * @param list<array{at:int,distance:float}> $samples
 */
function buffer(array $samples, int $presentFrom = NOW - 30_000): RadarEvidenceBuffer
{
    $p = profile();
    $buffer = new RadarEvidenceBuffer(120);
    $buffer->apply([
        'type' => I::EVENT_PRESENCE,
        'at' => $presentFrom,
        'value' => 'PRESENT',
        'distance' => null,
        'cached' => false,
        'config_key' => null,
    ], $p);
    foreach ($samples as $sample) {
        $buffer->apply([
            'type' => I::EVENT_DISTANCE,
            'at' => $sample['at'],
            'value' => null,
            'distance' => $sample['distance'],
            'cached' => false,
            'config_key' => $p->configKey,
        ], $p);
    }

    return $buffer;
}

/** @param list<float> $distances repartidas entre NOW-12 s y NOW-1 s */
function spread(array $distances): array
{
    $out = [];
    $count = count($distances);
    $step = $count > 1 ? 11_000 / ($count - 1) : 0;
    foreach ($distances as $i => $distance) {
        $out[] = ['at' => NOW - 12_000 + (int) round($i * $step), 'distance' => $distance];
    }

    return $out;
}

function evaluate(
    RadarEvidenceBuffer $buffer,
    ?array $cfg,
    string $effective = R::MODE_ENFORCE,
    string $health = 'ok',
    string $level = RadarAssessment::LEVEL_PROBABLE,
    bool $present = true
): R {
    return P::evaluate(
        $buffer,
        profile(),
        $health,
        $level,
        $present,
        $cfg ?? config(),
        $effective,
        $effective,
        NOW
    );
}

// ── Normalización ────────────────────────────────────────────────────────
$norm = P::normalizeConfig(null);
check('sin bloque: autoridad por defecto unknown', $norm['authority'] === R::AUTHORITY_UNKNOWN);
check('sin bloque: mediana por defecto 5', $norm['median_samples'] === 5);
check(
    'autoridad válida se conserva',
    P::normalizeConfig(['enabled' => true, 'authority' => 'absent'])['authority'] === R::AUTHORITY_ABSENT
);
check(
    'autoridad inválida cae al defecto seguro',
    P::normalizeConfig(['enabled' => true, 'authority' => 'absent!'])['authority'] === R::AUTHORITY_UNKNOWN
);
check(
    'mediana fuera de rango vuelve a 5',
    P::normalizeConfig(['enabled' => true, 'median_samples' => 99])['median_samples'] === 5
);
check('autoridad no string se ignora', P::normalizeAuthority(['absent']) === R::AUTHORITY_UNKNOWN);

// ── Contradicción con autoridad ──────────────────────────────────────────
$outside = spread([2.4, 2.6, 2.8, 3.0, 3.2, 3.4, 3.6, 3.8, 4.0, 4.2, 4.4, 4.6, 4.8, 5.0, 5.2]);

$absent = evaluate(buffer($outside), config(['authority' => R::AUTHORITY_ABSENT]));
check('fuera de zona sostenido: contradicción', $absent->status === R::STATUS_CONTRADICTED, $absent->status);
check('autoridad absent: señal AUSENTE', $absent->effectiveSignal === R::SIGNAL_ABSENT, (string) $absent->effectiveSignal);
check('autoridad absent: mediana fuera', $absent->medianOutside === true);
check(
    'autoridad absent: motivos',
    in_array('authority_absent', $absent->reasons, true) && in_array('median_outside', $absent->reasons, true),
    implode(',', $absent->reasons)
);
check('enforcesAbsence() cierto', $absent->enforcesAbsence() === true);

$unknown = evaluate(buffer($outside), config());
check('sin autoridad: señal DESCONOCIDA', $unknown->effectiveSignal === R::SIGNAL_UNKNOWN, (string) $unknown->effectiveSignal);
check('sin autoridad: no hay ausencia', $unknown->enforcesAbsence() === false);
check('sin autoridad: motivos de F142.1', in_array('enforced', $unknown->reasons, true));

$shadow = evaluate(buffer($outside), config(['authority' => R::AUTHORITY_ABSENT]), R::MODE_SHADOW);
check('shadow no gobierna aunque declare autoridad', $shadow->effectiveSignal === R::SIGNAL_PRESENT);

// ── Guarda de mediana ────────────────────────────────────────────────────
// 12 ecos exteriores + 3 interiores recientes: 80 % fuera, pero la mediana de
// los 5 últimos está dentro. Un pico no debe vaciar la habitación.
$mixed = [
    ['at' => NOW - 15_000, 'distance' => 4.0],
    ['at' => NOW - 14_000, 'distance' => 4.1],
    ['at' => NOW - 13_000, 'distance' => 4.2],
    ['at' => NOW - 12_000, 'distance' => 4.3],
    ['at' => NOW - 11_000, 'distance' => 4.4],
    ['at' => NOW - 10_000, 'distance' => 4.5],
    ['at' => NOW - 9_000, 'distance' => 4.6],
    ['at' => NOW - 8_000, 'distance' => 4.7],
    ['at' => NOW - 7_000, 'distance' => 4.8],
    ['at' => NOW - 6_000, 'distance' => 4.9],
    ['at' => NOW - 5_000, 'distance' => 1.2],
    ['at' => NOW - 4_500, 'distance' => 1.3],
    ['at' => NOW - 4_000, 'distance' => 1.4],
    ['at' => NOW - 3_500, 'distance' => 5.0],
    ['at' => NOW - 3_000, 'distance' => 5.1],
];
$guarded = evaluate(
    buffer($mixed),
    config(['authority' => R::AUTHORITY_ABSENT, 'inside_grace_s' => 0])
);
check('mediana interior: sigue siendo contradicción', $guarded->status === R::STATUS_CONTRADICTED, $guarded->status);
check('mediana interior: NO convierte en ausencia', $guarded->effectiveSignal === R::SIGNAL_UNKNOWN, (string) $guarded->effectiveSignal);
check('mediana interior: motivo median_guard', in_array('median_guard', $guarded->reasons, true), implode(',', $guarded->reasons));

// ── Lectura interior reciente y salud ────────────────────────────────────
$recentInside = spread([4.0, 4.1, 4.2, 4.3, 4.4, 4.5, 4.6, 4.7, 4.8, 1.1]);
$insideCfg = config(['authority' => R::AUTHORITY_ABSENT, 'inside_grace_s' => 3]);
check(
    'lectura interior reciente desmiente la ausencia',
    evaluate(buffer($recentInside), $insideCfg)->enforcesAbsence() === false
);
$sick = evaluate(buffer($outside), config(['authority' => R::AUTHORITY_ABSENT]), R::MODE_ENFORCE, 'stale');
check('salud no fiable nunca vacía', $sick->effectiveSignal === null && $sick->status === R::STATUS_UNAVAILABLE, $sick->status);

// ── Assessor ─────────────────────────────────────────────────────────────
// `enforce` exige allowlist y autoridad F139.1 en enforce (fail-safe F142.1).
putenv('RADAR_DISTANCE_CONSISTENCY_MODE=enforce');
putenv('F139_RADAR_AUTHORITY_ENABLED=true');
putenv('F139_RADAR_AUTHORITY_MODE=enforce');
putenv('F139_RADAR_AUTHORITY_ROOMS=201');
$roomId = 201;

$traitsAbsent = traits(config(['authority' => R::AUTHORITY_ABSENT]));
$assessedAbsent = RadarPresenceAssessor::assess(
    buffer($outside),
    profile(),
    NOW,
    [],
    NOW - 500,
    $traitsAbsent,
    $roomId
);
check('assessor: nivel none', $assessedAbsent->level === RadarAssessment::LEVEL_NONE, $assessedAbsent->level);
check(
    'assessor: motivos de autoridad',
    in_array('distance_outside_authoritative', $assessedAbsent->reasons, true)
        && in_array('radar_detects_outside_zone', $assessedAbsent->reasons, true),
    implode(',', $assessedAbsent->reasons)
);
check('assessor: conserva la zona exterior', $assessedAbsent->zone === RadarProfile::ZONE_OUTSIDE, $assessedAbsent->zone);
check('assessor: sin instante creíble', $assessedAbsent->lastCredibleAtMs === null);

$traitsDefault = traits(config());
$assessedDefault = RadarPresenceAssessor::assess(
    buffer($outside),
    profile(),
    NOW,
    [],
    NOW - 500,
    $traitsDefault,
    $roomId
);
check(
    'assessor: sin autoridad conserva la presencia (F142.1)',
    $assessedDefault->level === RadarAssessment::LEVEL_PROBABLE,
    $assessedDefault->level
);

// ── Señal de ocupación ───────────────────────────────────────────────────
$signal = RadarOccupancySignal::fromAssessment($assessedAbsent);
check('señal: AUSENTE', $signal->signal === S::SIGNAL_ABSENT, $signal->signal);
check('señal: no es presencia', $signal->isPresent() === false);
check('señal: motivo de contradicción', in_array('distance_contradiction', $signal->reasons, true));

$fromArray = RadarOccupancySignal::fromArray($assessedAbsent->toArray(NOW));
check('señal desde array: AUSENTE', $fromArray->signal === S::SIGNAL_ABSENT, $fromArray->signal);

$signalDefault = RadarOccupancySignal::fromAssessment($assessedDefault);
check(
    'señal sin autoridad en enforce: DESCONOCIDA (F142.1)',
    $signalDefault->signal === S::SIGNAL_UNKNOWN,
    $signalDefault->signal
);

// Robusta ante una contradicción de modelo antiguo (sin `authority`).
$legacy = $assessedAbsent->toArray(NOW);
unset($legacy['distance_consistency']['authority']);
$legacy['distance_consistency']['effective_signal'] = R::SIGNAL_UNKNOWN;
check(
    'contradicción sin autoridad sigue siendo DESCONOCIDA',
    RadarOccupancySignal::fromArray($legacy)->signal === S::SIGNAL_UNKNOWN
);

// ── Catálogo ─────────────────────────────────────────────────────────────
$registry = RadarModelRegistry::default();
$models = [];
foreach ($registry->all() as $model) {
    $models[$model->id] = $model->distanceConsistency();
}
check(
    'el modelo con DP9 fiable y frecuente declara autoridad',
    ($models['wz-m100']['authority'] ?? null) === R::AUTHORITY_ABSENT,
    (string) ($models['wz-m100']['authority'] ?? 'missing')
);
check(
    'el modelo de distancia esporádica conserva unknown',
    ($models['zy-m100']['authority'] ?? null) === R::AUTHORITY_UNKNOWN
);
check(
    'el genérico conserva unknown',
    ($models['generic-dp1']['authority'] ?? null) === R::AUTHORITY_UNKNOWN
);
check(
    'la mediana declarada por el catálogo se respeta',
    ($models['wz-m100']['median_samples'] ?? null) === 5
);

// ── Contrato serializado ─────────────────────────────────────────────────
$payload = $absent->toArray();
check('contrato: authority', ($payload['authority'] ?? null) === R::AUTHORITY_ABSENT);
check('contrato: median_distance_m', ($payload['median_distance_m'] ?? null) !== null);
check('contrato: median_outside', ($payload['median_outside'] ?? null) === true);
check('contrato: effective_signal ABSENT', ($payload['effective_signal'] ?? null) === R::SIGNAL_ABSENT);

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
