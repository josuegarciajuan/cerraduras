<?php
declare(strict_types=1);

/**
 * F140 — vista del buffer para Radar Studio (contrato aditivo de /radar/live).
 *
 * Run: php tests/Unit/RadarBufferViewTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarAssessment;
use App\Domain\Radar\RadarBufferView;
use App\Domain\Radar\RadarConfig;
use App\Domain\Radar\RadarEvidenceBuffer;
use App\Domain\Radar\RadarFrameInterpreter as I;
use App\Domain\Radar\RadarPresenceAssessor;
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

function event(string $type, int $at, ?string $value = null, ?float $distance = null): array
{
    return ['type' => $type, 'at' => $at, 'value' => $value, 'distance' => $distance, 'cached' => false, 'config_key' => null];
}

$p = profile();
$buffer = new RadarEvidenceBuffer(60);
$buffer->apply(event(I::EVENT_PRESENCE, 95_000, 'ABSENT'), $p);
$buffer->apply(event(I::EVENT_PRESENCE, 96_000, 'PRESENT'), $p);
$buffer->apply(event(I::EVENT_DISTANCE, 96_500, null, 1.8), $p);
$buffer->apply(event(I::EVENT_DISTANCE, 97_000, null, 3.4), $p);

$now = 100_000;
$assessment = RadarPresenceAssessor::assess($buffer, $p, $now, [], 97_000);
$view = RadarBufferView::build($buffer, $p, $assessment, $now, 60);

// ── Contrato ─────────────────────────────────────────────────────────────
foreach ([
    'window_s', 'history_s', 'config_key', 'maximum_range_m', 'minimum_range_m',
    'thresholds', 'level', 'reasons', 'transitions', 'episodes', 'last_frame_ms',
    'stale_ms', 'segments', 'history_segments', 'distances', 'out_of_range', 'now',
    'first_evidence_ms', 'intervals',
] as $key) {
    check("contrato: existe {$key}", array_key_exists($key, $view));
}

check('ventana = RadarConfig', $view['window_s'] === RadarConfig::windowSeconds(), (string) $view['window_s']);
check('history_s por defecto 60', $view['history_s'] === 60, (string) $view['history_s']);
check('segmentos de la ventana', is_array($view['segments']) && count($view['segments']) >= 2);
check('histórico más largo o igual que la ventana', count($view['history_segments']) >= count($view['segments']));
check('last_frame_s expuesto', $view['last_frame_ms'] === 97_000, (string) $view['last_frame_ms']);
check('stale_ms coherente', $view['stale_ms'] === RadarConfig::staleSeconds() * 1000);
check('intervals crudos presentes', is_array($view['intervals']) && count($view['intervals']) === 1, (string) count($view['intervals']));
check('intervalo abierto en crudo', array_key_exists('to_ms', $view['intervals'][0]) && $view['intervals'][0]['to_ms'] === null);
check('first_evidence_ms expuesto', $view['first_evidence_ms'] === 95_000, (string) $view['first_evidence_ms']);

// ── Umbrales: los MISMOS que el motor ────────────────────────────────────
$t = $view['thresholds'];
check('probable_pct = RadarConfig', $t['probable_pct'] === (int) round(RadarConfig::probableFraction() * 100), (string) $t['probable_pct']);
check('strong_pct = RadarConfig', $t['strong_pct'] === (int) round(RadarConfig::strongFraction() * 100), (string) $t['strong_pct']);
check('door_cycle_pct acotado a 5', $t['door_cycle_pct'] >= 5 && $t['door_cycle_pct'] <= 35, (string) $t['door_cycle_pct']);

// ── Porcentaje del buffer ────────────────────────────────────────────────
check('presence_pct = fracción del buffer', $view['now']['presence_pct'] === (int) round($buffer->presenceFraction($now, RadarConfig::windowSeconds() * 1000) * 100), (string) $view['now']['presence_pct']);
check('presence_pct es un entero 0..100', $view['now']['presence_pct'] >= 0 && $view['now']['presence_pct'] <= 100);
check('episodio en curso en segundos', $view['now']['current_episode_s'] === 4.0, (string) $view['now']['current_episode_s']);
check('now.at_ms = reloj recibido', $view['now']['at_ms'] === $now);
check('nivel propagado del assessor', $view['level'] === $assessment->level, $view['level'] . ' vs ' . $assessment->level);
check('motivos propagados', $view['reasons'] === $assessment->reasons, json_encode($view['reasons']));

// ── Ecos ─────────────────────────────────────────────────────────────────
check('dos ecos DP9', count($view['distances']) === 2, (string) count($view['distances']));
check('eco con zona', $view['distances'][0]['zone'] === 'inside', $view['distances'][0]['zone']);
check('eco ordenado', $view['distances'][0]['at_ms'] < $view['distances'][1]['at_ms']);

$oor = $view['out_of_range'];
check('eco fuera de alcance detectado', $oor !== null && $oor['distance_m'] === 3.4, json_encode($oor));
check('exceso calculado', $oor !== null && abs($oor['beyond_m'] - 0.9) < 0.001, json_encode($oor));
check('zona exterior', $oor !== null && $oor['zone'] === 'outside', (string) ($oor['zone'] ?? ''));
check('edad del eco', $oor !== null && $oor['age_s'] === 3, json_encode($oor));
check('misma configuración', $oor !== null && $oor['same_config'] === true);

// ── Sin radar / sin estado ───────────────────────────────────────────────
$unknown = RadarBufferView::build(new RadarEvidenceBuffer(60), $p, null, $now, 60);
check('sin estado: nivel unknown', $unknown['level'] === RadarAssessment::LEVEL_UNKNOWN, $unknown['level']);
check('sin estado: sin ecos', $unknown['out_of_range'] === null);
check('sin estado: segmentos nodata', ($unknown['segments'][0]['state'] ?? '') === 'nodata', (string) ($unknown['segments'][0]['state'] ?? ''));
check('sin estado: pct 0', $unknown['now']['presence_pct'] === 0);

// ── Solo lectura: construir la vista no muta el buffer ───────────────────
$before = $buffer->toArray();
RadarBufferView::build($buffer, $p, $assessment, $now, 60);
check('la vista no muta el buffer', $before === $buffer->toArray());

// ── Sin rango configurado ────────────────────────────────────────────────
$noRange = RadarBufferView::build($buffer, profile(0), $assessment, $now, 60);
check('sin alcance: maximum_range_m null', $noRange['maximum_range_m'] === null, json_encode($noRange['maximum_range_m']));

// ── Store real: la clave de configuración guardada manda ─────────────────
$dir = sys_get_temp_dir() . '/f140-view-' . bin2hex(random_bytes(4));
$store = new RadarStateStore($dir);
$settings = ['maximum_range' => 2.5, 'minimum_range' => 0.6, 'fading_time' => 15.5, 'radar_sensitivity' => 7, 'detection_delay' => 0.1];
$memory = ['presence_report' => ['marker' => 'p1'], 'distance_report' => ['marker' => 'd1', 'distance_m' => 1.9], 'settings' => $settings];
$store->ingest(42, 201, 'PRESENT', $memory, $now - 2_000, $now - 2_000);
$other = ['presence_report' => ['marker' => 'p2'], 'distance_report' => ['marker' => 'd2', 'distance_m' => 3.6], 'settings' => $settings];
$store->ingest(42, 201, 'PRESENT', $other, $now - 1_000, $now - 1_000);

$storeView = $store->bufferView(42, $now);
check('store: bufferView devuelve la vista', is_array($storeView));
check('store: las DP9 no se pierden por recálculo de la huella', count($storeView['distances'] ?? []) === 2, (string) count($storeView['distances'] ?? []));
check('store: eco fuera de alcance visible', ($storeView['out_of_range']['distance_m'] ?? null) === 3.6, json_encode($storeView['out_of_range'] ?? null));
check('store: config_key coherente', ($storeView['config_key'] ?? null) === ($storeView['distances'][0]['config_key'] ?? $storeView['config_key']));
check('store: sin estado → null', $store->bufferView(12345, $now) === null);

foreach (glob($dir . '/*') ?: [] as $file) {
    @unlink($file);
}
@rmdir($dir);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
