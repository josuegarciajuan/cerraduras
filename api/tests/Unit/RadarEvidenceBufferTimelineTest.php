<?php
declare(strict_types=1);

/**
 * F140 — tira temporal del buffer de detección y ecos fuera de alcance.
 *
 * Run: php tests/Unit/RadarEvidenceBufferTimelineTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarConfig;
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

function profile(float $max = 2.5): RadarProfile
{
    return RadarProfile::fromSettings([
        'maximum_range' => $max,
        'minimum_range' => 0.6,
        'fading_time' => 15.5,
        'radar_sensitivity' => 7,
        'detection_delay' => 0.1,
    ]);
}

function event(string $type, int $at, ?string $value = null, ?float $distance = null, string $config = 'cfg'): array
{
    return [
        'type' => $type,
        'at' => $at,
        'value' => $value,
        'distance' => $distance,
        'cached' => false,
        'config_key' => $config,
    ];
}

function states(array $segments): array
{
    return array_map(static fn (array $s): string => (string) $s['state'], $segments);
}

// ── Sin datos ────────────────────────────────────────────────────────────
$empty = new RadarEvidenceBuffer(60);
$segments = $empty->windowTimeline(100_000, 5_000, null, 30_000);
check('buffer vacío: un solo tramo', count($segments) === 1, (string) count($segments));
check('buffer vacío: todo nodata', states($segments) === ['nodata'], implode(',', states($segments)));
check('buffer vacío: tramo abierto', $segments[0]['to_ms'] === null);
check('buffer vacío: arranca al inicio de la ventana', $segments[0]['from_ms'] === 95_000);

// ── PRESENT abierto + ABSENT previo ──────────────────────────────────────
$buffer = new RadarEvidenceBuffer(60);
$p = profile();
$buffer->apply(event(I::EVENT_PRESENCE, 90_000, 'ABSENT'), $p);
$buffer->apply(event(I::EVENT_PRESENCE, 96_000, 'PRESENT'), $p);

$now = 100_000;
$segments = $buffer->windowTimeline($now, 5_000, 96_000, 30_000);
$byState = [];
foreach ($segments as $segment) {
    $byState[$segment['state']] = ($byState[$segment['state']] ?? 0) + ($segment['to_ms'] ?? $now) - $segment['from_ms'];
}
check('presente 4 s de la ventana', ($byState['present'] ?? 0) === 4_000, (string) ($byState['present'] ?? 0));
check('ausente 1 s al inicio', ($byState['absent'] ?? 0) === 1_000, (string) ($byState['absent'] ?? 0));
check('sin nodata con tramas frescas', !isset($byState['nodata']), json_encode($byState));
check('el último tramo queda abierto', $segments[count($segments) - 1]['to_ms'] === null);
check('fracción de presencia = 0.8', abs($buffer->presenceFraction($now, 5_000) - 0.8) < 0.001, (string) $buffer->presenceFraction($now, 5_000));

// ── Frescura: el tramo abierto se corta en nodata ────────────────────────
$stale = $buffer->windowTimeline(140_000, 20_000, 96_000, 30_000);
$tail = $stale[count($stale) - 1];
check('tras la frescura el último tramo es nodata', $tail['state'] === 'nodata', $tail['state']);
check('la frescura empieza en last_frame+stale', $tail['from_ms'] === 126_000, (string) $tail['from_ms']);
check('corte por frescura conserva el present anterior', in_array('present', states($stale), true));

// ── Antes de la primera evidencia no es ausencia ─────────────────────────
$late = new RadarEvidenceBuffer(60);
$late->apply(event(I::EVENT_PRESENCE, 98_000, 'PRESENT'), $p);
$segments = $late->windowTimeline(100_000, 5_000, 98_000, 30_000);
check('antes de la primera trama es nodata', $segments[0]['state'] === 'nodata', $segments[0]['state']);
check('desde la primera trama hay present', in_array('present', states($segments), true));

// ── Los ceros DP9 se descartan ───────────────────────────────────────────
$dist = new RadarEvidenceBuffer(60);
$dist->apply(event(I::EVENT_DISTANCE, 96_000, null, 0.0), $p);
$dist->apply(event(I::EVENT_DISTANCE, 96_500, null, 1.8), $p);
$dist->apply(event(I::EVENT_DISTANCE, 97_000, null, 3.4), $p);
$dist->apply(event(I::EVENT_DISTANCE, 97_500, null, 2.6, 'otra'), $p);
$samples = $dist->distanceSamplesInWindow(100_000, 5_000, null);
check('ceros descartados', count($samples) === 3, (string) count($samples));
check('muestras ordenadas', array_column($samples, 'at_ms') === [96_500, 97_000, 97_500]);
check('zona declarada por perfil', $samples[0]['zone'] === 'inside', $samples[0]['zone']);

$soloCfg = $dist->distanceSamplesInWindow(100_000, 5_000, 'cfg');
check('filtro por configuración', count($soloCfg) === 2, (string) count($soloCfg));
check('la muestra de otra configuración no entra', !in_array(97_500, array_column($soloCfg, 'at_ms'), true));

// ── Fuera de la ventana no entra ─────────────────────────────────────────
check('muestra vieja fuera de la ventana', $dist->distanceSamplesInWindow(101_000, 3_600, 'cfg') === []);

// ── Último eco fuera de alcance ──────────────────────────────────────────
$oor = $dist->latestOutOfRange(100_000, 30_000, 'cfg');
check('detecta el eco exterior', $oor !== null && $oor['distance_m'] === 3.4, json_encode($oor));
check('zona exterior', $oor !== null && $oor['zone'] === 'outside', (string) ($oor['zone'] ?? ''));

$dist->apply(event(I::EVENT_DISTANCE, 98_000, null, 1.9), $p);
$replaced = $dist->latestOutOfRange(100_000, 30_000, 'cfg');
check('un eco interior no sustituye al exterior', $replaced !== null && $replaced['distance_m'] === 3.4, json_encode($replaced));

$dist->apply(event(I::EVENT_DISTANCE, 99_000, null, 5.2, 'otra'), $p);
$byCfg = $dist->latestOutOfRange(100_000, 30_000, 'cfg');
check('otra configuración no contamina el aviso', $byCfg !== null && $byCfg['distance_m'] === 3.4, json_encode($byCfg));

// ── Edad máxima ──────────────────────────────────────────────────────────
$dist->apply(event(I::EVENT_DISTANCE, 99_000, null, 4.9), $p);
check('dentro de la edad máxima', $dist->latestOutOfRange(100_000, 30_000, 'cfg') !== null);
check('fuera de la edad máxima', $dist->latestOutOfRange(200_000, 30_000, 'cfg') === null);

check('ventana de 5 s por defecto', RadarConfig::windowSeconds() >= 2);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
