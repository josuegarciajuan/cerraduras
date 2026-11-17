<?php
declare(strict_types=1);

/**
 * F142.1 — autoridad única de la huella de configuración del radar.
 *
 * Run: php tests/Unit/RadarConfigurationFingerprintTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarConfigurationFingerprint as F;
use App\Domain\Radar\RadarProfile;
use App\Domain\Sensors\RadarDistanceReport;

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

$base = [
    'maximum_range' => 1.5,
    'minimum_range' => 0.6,
    'radar_sensitivity' => 6,
    'detection_delay' => 0.1,
    'fading_time' => 15,
    'illuminance' => 1588,
    'target_distance' => 2.88,
];

$key = F::fromSettings($base);
check('huella calculada', is_string($key) && $key !== '');
check('SHA-256 de 64 caracteres', $key !== null && preg_match('/^[0-9a-f]{64}$/', $key) === 1, (string) $key);
check('esquema canónico', F::scheme($key) === F::SCHEME);
check('usable para decidir', F::isUsable($key));

// Tipos y formato numérico equivalentes.
$variants = [
    ['maximum_range' => '1.500', 'minimum_range' => 0.60, 'radar_sensitivity' => '6', 'detection_delay' => .1, 'fading_time' => 15.0],
    array_merge($base, ['radar_sensitivity' => 6.0, 'fading_time' => 15.000]),
];
foreach ($variants as $i => $settings) {
    check('formato numérico equivalente #' . $i, F::fromSettings($settings) === $key);
}

// Orden de claves irrelevante.
$reordered = [
    'fading_time' => 15,
    'detection_delay' => 0.1,
    'radar_sensitivity' => 6,
    'minimum_range' => 0.6,
    'maximum_range' => 1.5,
];
check('el orden de las claves no cambia la huella', F::fromSettings($reordered) === $key);

// Iluminancia, distancia y extras NO entran en la huella.
check('iluminancia fuera de la huella', F::fromSettings(array_merge($base, ['illuminance' => 90])) === $key);
check('target_distance fuera de la huella', F::fromSettings(array_merge($base, ['target_distance' => 9.9])) === $key);
check('interval_time (extra del modelo) fuera de la huella', F::fromSettings(array_merge($base, ['interval_time' => 60])) === $key);

// Cada ajuste canónico sí la altera.
foreach (['maximum_range' => 1.6, 'minimum_range' => 0.5, 'radar_sensitivity' => 7, 'detection_delay' => 0.2, 'fading_time' => 20] as $field => $value) {
    check("cambiar {$field} cambia la huella", F::fromSettings(array_merge($base, [$field => $value])) !== $key);
}

// Sin campos conocidos no hay huella.
check('sin ajustes → null', F::fromSettings([]) === null);
check('solo ruido → null', F::fromSettings(['illuminance' => 500, 'linkquality' => 200]) === null);
check('esquema none', F::scheme(null) === F::SCHEME_NONE);

// Clave parcial: se calcula, pero es una configuración incompleta y distinta.
$partial = F::fromSettings(['maximum_range' => 1.5]);
check('configuración parcial produce huella distinta', is_string($partial) && $partial !== $key);

// Compatibilidad: SHA-1 legado no es usable y se identifica como tal.
$legacy = substr(sha1('x'), 0, 32);
check('SHA-1 legado se reconoce', F::isLegacy($legacy));
check('SHA-1 legado no es canónico', !F::isCanonical($legacy));
check('SHA-1 legado no es usable', !F::isUsable($legacy));
check('esquema legacy', F::scheme($legacy) === F::SCHEME_LEGACY);
check('64 caracteres no hex → desconocido', F::scheme(str_repeat('z', 64)) === F::SCHEME_UNKNOWN);

// RadarsDistanceReport y RadarProfile deben generar EXACTAMENTE la misma clave.
$viaReport = RadarDistanceReport::configKey($base);
$viaProfile = RadarProfile::fingerprint($base);
check('RadarDistanceReport y RadarProfile coinciden', $viaReport === $viaProfile, var_export([$viaReport, $viaProfile], true));
check('la coincidencia es la huella canónica', $viaReport === $key);
check('RadarProfile usa la huella canónica al construirse', RadarProfile::fromSettings($base)->configKey === $key);
check('RadarProfile sin ajustes no inventa clave', RadarProfile::fromSettings([])->configKey === null);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
