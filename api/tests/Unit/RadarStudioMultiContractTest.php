<?php
declare(strict_types=1);

/**
 * RadarStudioMultiContractTest — F181.1.
 *
 * Guardias de contrato y de regresión del Radar Studio con dos radares:
 * construcción única del proveedor, separación señal individual/fusión,
 * exclusión mutua de calibración, identidad en respuestas y consola dual.
 *
 * Run: php tests/Unit/RadarStudioMultiContractTest.php
 */

$root = dirname(__DIR__, 2);
$controller = (string) file_get_contents($root . '/src/Http/Controllers/RadarStudioController.php');
$live = (string) file_get_contents($root . '/src/Infrastructure/Sensors/RadarLiveService.php');
$provider = (string) file_get_contents($root . '/src/Infrastructure/Sensors/RadarAssessmentProvider.php');
$guard = (string) file_get_contents($root . '/src/Infrastructure/Sensors/RadarRoomCalibrationGuard.php');
$html = (string) file_get_contents($root . '/public/sensores.html');
$js = (string) file_get_contents($root . '/public/assets/radar-studio.js');
$multiJs = (string) file_get_contents($root . '/public/assets/radar-multi-ui.js');

$P = 0;
$F = 0;
function same(string $label, $expected, $actual): void
{
    global $P, $F;
    if ($expected === $actual) {
        $P++;
        return;
    }
    $F++;
    fwrite(STDERR, "FAIL {$label}: expected " . var_export($expected, true)
        . ' got ' . var_export($actual, true) . "\n");
}
function ok(string $label, bool $condition): void
{
    same($label, true, $condition);
}

// ── 1. Constructor único de RadarAssessmentProvider ──────────────────────
foreach (glob($root . '/src/Infrastructure/Sensors/*.php') ?: [] as $file) {
    $src = (string) file_get_contents($file);
    ok('sin constructor de un argumento en ' . basename($file),
        !preg_match('/new\s+RadarAssessmentProvider\s*\(\s*\$[A-Za-z_]+(?:->\w+\(\))?\s*\)/', $src));
}
foreach (glob($root . '/src/Http/Controllers/*.php') ?: [] as $file) {
    $src = (string) file_get_contents($file);
    ok('controlador sin constructor inválido: ' . basename($file),
        !preg_match('/new\s+RadarAssessmentProvider\s*\(/', $src));
}
ok('el controlador usa la factoría', str_contains($controller, 'RadarAssessmentProvider::make('));
ok('el live usa la factoría', str_contains($live, 'RadarAssessmentProvider::make('));

// ── 2. Normalización antes de fusionar ───────────────────────────────────
ok('el provider normaliza a array antes de fusionar',
    str_contains($provider, 'assessmentArrayFor') && str_contains($provider, "'assessment' => \$this->assessmentArrayFor("));
ok('el provider no pasa objetos a la fusión',
    !str_contains($provider, "'assessment' => \$this->assessmentFor("));

// ── 3. Señal individual vs fusión ────────────────────────────────────────
ok('el live distingue multi antes de sobrescribir la señal',
    str_contains($live, 'if ($multi) {') && str_contains($live, 'con dos radares, `radar` es la proyección FUSIONADA'));
ok('el live publica roster y fusión', str_contains($live, "'radars' => \$radarRoster") && str_contains($live, "'fusion' => \$fusion"));
ok('el scope usa la señal del radar seleccionado', str_contains($controller, '$scopeDeviceId !== null ? $selectedSignal : $authentic[\'state\']'));

// ── 4. Contrato del roster en ambos endpoints ────────────────────────────
foreach (['external_id', 'model', 'signal', 'health', 'level', 'age_s', 'calibrated', 'selected'] as $field) {
    ok('el roster del scope expone ' . $field, str_contains($controller, "'{$field}' =>"));
}
ok('el scope publica la fusión de sala', str_contains($controller, '$fusionForRoom') && str_contains($controller, "'fusion' => \$fusionForRoom"));

// ── 5. Exclusión mutua de calibración ────────────────────────────────────
ok('existe la guardia por habitación', str_contains($guard, 'class RadarRoomCalibrationGuard'));
ok('la guardia usa flock', str_contains($guard, 'flock($handle, LOCK_EX)'));
ok('la guardia caduca sola', str_contains($guard, 'expires_at'));
ok('la guardia libera en sección corta', str_contains($guard, '} finally {') && str_contains($guard, '$this->release($roomId, $deviceId);'));
ok('el controlador reclama la calibración', str_contains($controller, 'claimCalibration('));
ok('el controlador libera la calibración', str_contains($controller, 'releaseCalibration('));
ok('el conflicto responde 409 con código propio',
    str_contains($controller, 'radar_room_calibration_active') && str_contains($controller, "'active_device_id'"));
ok('apply_profile usa sección corta', str_contains($controller, "'apply_profile', RadarRoomCalibrationGuard::SHORT_TTL_SECONDS"));
ok('reapply usa sección corta', str_contains($controller, "'reapply', RadarRoomCalibrationGuard::SHORT_TTL_SECONDS"));
ok('la guía terminada libera la habitación', str_contains($controller, 'wizardStatusFromResponse'));

// ── 6. Identidad obligatoria ─────────────────────────────────────────────
ok('las escrituras exigen device_id en sala dual', str_contains($controller, 'requireExplicitDevice('));
ok('el error device_id_required existe', str_contains($controller, 'device_id_required'));
ok('toda mutación publica la identidad', str_contains($controller, 'targetIdentity('));
ok('la identidad incluye target_device', str_contains($controller, "'target_device' =>"));

// ── 7. Consola dual en la UI ─────────────────────────────────────────────
ok('la vista tiene consola dual', str_contains($html, 'id="radarDual"'));
ok('la consola es un radiogroup accesible', str_contains($html, 'role="radiogroup"'));
ok('existe la franja de fusión', str_contains($html, 'id="fusionBar"'));
ok('existe la comparación compacta', str_contains($html, 'id="radarCompare"'));
ok('existe la identidad del objetivo', str_contains($html, 'id="targetBanner"') && str_contains($html, 'id="targetBannerSide"'));
ok('existe el aviso de datos en pausa', str_contains($html, 'id="dataPaused"'));
ok('se carga el módulo puro', str_contains($html, 'radar-multi-ui.js'));
ok('el JS usa el módulo puro', str_contains($js, 'window.RadarMultiUI'));

// ── 8. Comportamiento del cliente ────────────────────────────────────────
ok('el cliente tiene selección explícita', str_contains($js, 'function selectRadar('));
ok('el cliente renderiza la consola dual', str_contains($js, 'function renderDual('));
ok('el cliente descarta respuestas tardías', str_contains($js, 'function answerFitsTarget('));
ok('el cliente bloquea cambiar de radar mientras escribe', str_contains($js, 'Termina la operación en curso antes de cambiar de radar'));
ok('el cliente protege cambios sin aplicar', str_contains($js, 'Tienes cambios sin aplicar en'));
ok('el cliente marca datos en pausa', str_contains($js, 'function renderPaused('));
ok('el cliente nombra el radar en los botones', str_contains($js, 'Aplicar a ' . "'") || str_contains($js, "'Aplicar a ' + name"));
ok('el cliente conserva el radar en la URL', str_contains($js, 'function syncUrlDevice('));
ok('el módulo puro detecta el bloqueo', str_contains($multiJs, 'radar_room_calibration_active'));
ok('el módulo puro fusiona sin degradar', str_contains($multiJs, 'function mergeRoster('));

// ── 9. Compatibilidad y reglas del proyecto ──────────────────────────────
ok('un solo radar conserva el selector clásico', str_contains($html, 'id="radarSel"'));
ok('un solo radar conserva el botón clásico', str_contains($html, 'id="btnApplyProfile"'));
$bundle = $controller . $live . $js . $multiJs . $html . $guard . $provider;
ok('sin integración Tuya', !preg_match('/tuya-pulsar|TUYA_ACCESS_|tuya\/webhook|tuya-quota/i', $bundle));
ok('sin pollers de sistema nuevos', !str_contains($guard, 'setInterval') && !str_contains($provider, 'setInterval'));

echo "\nTotal: {$P} passed, {$F} failed\n";
exit($F === 0 ? 0 : 1);
