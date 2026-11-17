<?php
declare(strict_types=1);

/**
 * F142.1 — política temporal de contradicción DP1/DP9.
 *
 * Run: php tests/Unit/RadarDistanceConsistencyPolicyTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarAssessment;
use App\Domain\Radar\RadarDistanceConsistencyPolicy as P;
use App\Domain\Radar\RadarDistanceConsistencyResult as R;
use App\Domain\Radar\RadarEvidenceBuffer;
use App\Domain\Radar\RadarFrameInterpreter as I;
use App\Domain\Radar\RadarProfile;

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
    ], $overrides);
}

/**
 * Buffer con un episodio DP1 abierto y muestras DP9 repartidas en el tiempo.
 *
 * @param list<array{at:int,distance:float}> $samples
 */
function buffer(array $samples, int $presentFrom = NOW - 30_000, ?string $key = null): RadarEvidenceBuffer
{
    $p = profile();
    $key = $key ?? $p->configKey;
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
            'config_key' => $key,
        ], $p);
    }

    return $buffer;
}

/** @param list<float> $distances spread evenly between NOW-12s and NOW-1s */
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
    string $health = 'ok',
    string $level = RadarAssessment::LEVEL_PROBABLE,
    bool $present = true,
    ?array $cfg = null,
    string $requested = R::MODE_SHADOW,
    string $effective = R::MODE_SHADOW
): R {
    return P::evaluate(
        $buffer,
        profile(),
        $health,
        $level,
        $present,
        $cfg ?? config(),
        $requested,
        $effective,
        NOW
    );
}

// ── Normalización de configuración ───────────────────────────────────────
$norm = P::normalizeConfig(null);
check('sin bloque → deshabilitada', $norm['enabled'] === false);
check('defaults del plan', $norm['window_s'] === 15 && $norm['min_samples'] === 5 && $norm['min_span_s'] === 8);
$bad = P::normalizeConfig(['enabled' => true, 'window_s' => 999, 'min_samples' => 'x', 'outside_fraction' => 4]);
check('valores fuera de rango vuelven al defecto', $bad['window_s'] === 15 && $bad['min_samples'] === 5 && $bad['outside_fraction'] === 0.8);
check('min_span nunca supera la ventana', P::normalizeConfig(['enabled' => true, 'window_s' => 10, 'min_span_s' => 40])['min_span_s'] === 8);
check('modo inválido → shadow', P::normalizeMode('enforce!') === R::MODE_SHADOW);

// ── Cortes por estado ────────────────────────────────────────────────────
$many = spread([2.4, 2.6, 2.8, 3.0, 3.2, 3.4, 3.6, 3.8, 4.0]);

check('política deshabilitada', evaluate(buffer($many), 'ok', 'probable', true, ['enabled' => false])->status === R::STATUS_DISABLED);
check('modo off', evaluate(buffer($many), 'ok', 'probable', true, null, R::MODE_OFF, R::MODE_OFF)->status === R::STATUS_DISABLED);
check('salud stale → unavailable', evaluate(buffer($many), 'stale')->status === R::STATUS_UNAVAILABLE);
check('salud gap → unavailable', evaluate(buffer($many), 'gap')->status === R::STATUS_UNAVAILABLE);
check('DP1 ausente → coherente', evaluate(buffer($many), 'ok', 'none', false)->status === R::STATUS_CONSISTENT);
check('DP1 débil → coherente', evaluate(buffer($many), 'ok', 'weak', true)->status === R::STATUS_CONSISTENT);

// ── Suficiencia de evidencia ─────────────────────────────────────────────
check('sin muestras → insuficiente', evaluate(buffer([]))->status === R::STATUS_INSUFFICIENT);
$few = spread([2.5, 3.0, 3.5, 4.0]);
$r = evaluate(buffer($few));
check('4 muestras < 5 → insuficiente', $r->status === R::STATUS_INSUFFICIENT, $r->status);
check('motivo few_samples', in_array('few_samples', $r->reasons, true));
// Muestras suficientes pero todas en 2 s.
$short = [];
for ($i = 0; $i < 6; $i++) {
    $short[] = ['at' => NOW - 3_000 + $i * 400, 'distance' => 3.0 + $i * 0.05];
}
$r = evaluate(buffer($short));
check('span corto → insuficiente', $r->status === R::STATUS_INSUFFICIENT, $r->status);
check('motivo short_span', in_array('short_span', $r->reasons, true));

// ── Fracción exterior ────────────────────────────────────────────────────
$floor60 = spread([2.4, 2.6, 2.8, 3.0, 3.2, 1.0, 1.2, 1.4, 1.6, 3.4]); // 6/10 = 0.60
$r = evaluate(buffer($floor60));
check('60 % exterior → coherente', $r->status === R::STATUS_CONSISTENT, $r->status . ' ' . $r->outsideFraction);
check('motivo fracción baja', in_array('outside_fraction_below_threshold', $r->reasons, true));
check('fracción calculada', abs($r->outsideFraction - 0.6) < 0.001, (string) $r->outsideFraction);
check('borde no suma como exterior', $r->borderCount === 2 && $r->insideCount === 2, $r->borderCount . '/' . $r->insideCount);

// 8/10 exterior con 2 interiores antiguos (fuera de la gracia) → umbral exacto.
$atThreshold = [
    ['at' => NOW - 11_000, 'distance' => 1.0],
    ['at' => NOW - 10_500, 'distance' => 1.2],
    ['at' => NOW - 10_000, 'distance' => 2.0],
    ['at' => NOW - 9_000, 'distance' => 2.2],
    ['at' => NOW - 8_000, 'distance' => 2.4],
    ['at' => NOW - 7_000, 'distance' => 2.6],
    ['at' => NOW - 6_000, 'distance' => 2.8],
    ['at' => NOW - 5_000, 'distance' => 3.0],
    ['at' => NOW - 4_000, 'distance' => 3.2],
    ['at' => NOW - 3_000, 'distance' => 3.4],
];
$r = evaluate(buffer($atThreshold));
check('80 % exterior alcanza el umbral', $r->isContradicted(), $r->status . ' ' . $r->outsideFraction);
check('gracia interior solo cubre 3 s', !in_array('recent_inside_evidence', $r->reasons, true));

$allOutside = evaluate(buffer($many));
check('100 % exterior + DP1 presente → contradicción', $allOutside->isContradicted(), $allOutside->status);
check('shadow: would=UNKNOWN', $allOutside->wouldSignal === R::SIGNAL_UNKNOWN);
check('shadow: effective=PRESENT (no gobierna)', $allOutside->effectiveSignal === R::SIGNAL_PRESENT);
check('shadow no aplica a ocupación', !$allOutside->appliesToOccupancy());
check('motivo shadow_only', in_array('shadow_only', $allOutside->reasons, true));
check('contadores coherentes', $allOutside->outsideCount === 9 && $allOutside->sampleCount === 9, $allOutside->outsideCount . '/' . $allOutside->sampleCount);

// ── Borde y tolerancia ───────────────────────────────────────────────────
$atMax = evaluate(buffer(spread(array_fill(0, 6, 1.5))));
check('justo en el máximo no es exterior', !$atMax->isContradicted(), $atMax->status);
$inTolerance = evaluate(buffer(spread(array_fill(0, 6, 1.69))));
check('máximo + tolerancia (borde) no es exterior', !$inTolerance->isContradicted(), $inTolerance->status);
$border = evaluate(buffer(spread(array_fill(0, 6, 1.6))));
check('zona de borde no cuenta como exterior', !$border->isContradicted(), $border->status);
$justOutside = evaluate(buffer(spread(array_fill(0, 6, 1.71))));
check('por encima de máximo + tolerancia sí es exterior', $justOutside->isContradicted(), $justOutside->status);

// ── Gracia interior ──────────────────────────────────────────────────────
$withRecentInside = array_merge(
    spread([2.4, 2.6, 2.8, 3.0, 3.2, 3.4, 3.6, 3.8]),
    [['at' => NOW - 1_000, 'distance' => 1.0]]
);
$r = evaluate(buffer($withRecentInside));
check('lectura interior reciente desmiente', $r->status === R::STATUS_CONSISTENT, $r->status);
check('motivo recent_inside_evidence', in_array('recent_inside_evidence', $r->reasons, true));

// Interior ANTIGUA (a 12 s) no desmiente la contradicción actual.
$oldInside = [
    ['at' => NOW - 12_000, 'distance' => 1.0],
    ['at' => NOW - 10_000, 'distance' => 2.5],
    ['at' => NOW - 9_000, 'distance' => 2.7],
    ['at' => NOW - 8_000, 'distance' => 2.9],
    ['at' => NOW - 7_000, 'distance' => 3.1],
    ['at' => NOW - 6_000, 'distance' => 3.3],
    ['at' => NOW - 5_000, 'distance' => 3.5],
    ['at' => NOW - 4_000, 'distance' => 3.7],
    ['at' => NOW - 3_000, 'distance' => 3.9],
];
$r = evaluate(buffer($oldInside));
check('interior antigua no salva', $r->status === R::STATUS_CONTRADICTED, $r->status . ' ' . json_encode($r->reasons));

// ── Aislamiento por configuración ────────────────────────────────────────
$otherKey = RadarProfile::fromSettings(settings(6.0))->configKey;
$mixed = buffer($many, NOW - 30_000, $otherKey);
$r = evaluate($mixed);
check('DP9 de otra configuración no cuenta', $r->status === R::STATUS_INSUFFICIENT, $r->status);

// ── Modo enforce ─────────────────────────────────────────────────────────
$enforced = evaluate(buffer($many), 'ok', 'probable', true, null, R::MODE_ENFORCE, R::MODE_ENFORCE);
check('enforce: contradicción', $enforced->isContradicted());
check('enforce: effective=UNKNOWN', $enforced->effectiveSignal === R::SIGNAL_UNKNOWN);
check('enforce: gobierna ocupación', $enforced->appliesToOccupancy());
check('enforce: overridesSignal', $enforced->overridesSignal());
check('enforce: motivo enforced', in_array('enforced', $enforced->reasons, true));

$enforceClean = evaluate(
    buffer(spread([1.0, 1.1, 1.2, 1.3, 1.4, 1.2, 1.1, 1.0, 1.3])),
    'ok',
    'probable',
    true,
    null,
    R::MODE_ENFORCE,
    R::MODE_ENFORCE
);
check('enforce con presencia interior → coherente', $enforceClean->status === R::STATUS_CONSISTENT);
check('enforce coherente no sobrescribe señal', !$enforceClean->overridesSignal());

// ── Serialización (contrato) ─────────────────────────────────────────────
$array = $allOutside->toArray();
foreach ([
    'status', 'reasons', 'sample_count', 'inside_count', 'border_count', 'outside_count',
    'outside_fraction', 'span_s', 'window_s', 'maximum_range_m', 'tolerance_m',
    'config_key', 'config_scheme', 'requested_mode', 'effective_mode',
    'would_signal', 'effective_signal',
] as $key) {
    check("contrato: existe {$key}", array_key_exists($key, $array));
}
check('config_scheme canónico', ($array['config_scheme'] ?? '') === 'sha256-v1');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
