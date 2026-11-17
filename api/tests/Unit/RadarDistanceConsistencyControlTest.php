<?php
declare(strict_types=1);

/**
 * F142.1 — activación gradual de la política de consistencia.
 *
 * Run: php tests/Unit/RadarDistanceConsistencyControlTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarDistanceConsistencyControl as C;
use App\Domain\Radar\RadarDistanceConsistencyResult as R;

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

function env(array $values): void
{
    foreach ($values as $key => $value) {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
            continue;
        }
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

function authorityEnforce(): array
{
    return [
        'F139_RADAR_AUTHORITY_ENABLED' => 'true',
        'F139_RADAR_AUTHORITY_MODE' => 'enforce',
        'F139_RADAR_AUTHORITY_ROOMS' => '201',
    ];
}

// ── Sin configuración → shadow (observar no altera nada) ────────────────
env([
    'RADAR_DISTANCE_CONSISTENCY_MODE' => null,
] + authorityEnforce());
check('sin variable → shadow', C::requestedMode() === C::MODE_SHADOW);
check('sala sin allowlist → shadow', C::effectiveMode(14) === C::MODE_SHADOW);
check('sala en allowlist pero sin enforce solicitado → shadow', C::effectiveMode(201) === C::MODE_SHADOW);
check('enforces(201) falso por defecto', !C::enforces(201));
check('shadows(201) cierto por defecto', C::shadows(201));
check('shadows(14)', C::shadows(14));

// ── Modo off ────────────────────────────────────────────────────────────
env(['RADAR_DISTANCE_CONSISTENCY_MODE' => 'off'] + authorityEnforce());
check('off solicitado', C::requestedMode() === C::MODE_OFF);
check('off en cualquier sala', C::effectiveMode(201) === C::MODE_OFF);
check('off no aplica', !C::enforces(201) && !C::shadows(201));

// ── Modo shadow ─────────────────────────────────────────────────────────
env(['RADAR_DISTANCE_CONSISTENCY_MODE' => 'shadow'] + authorityEnforce());
check('shadow solicitado', C::requestedMode() === C::MODE_SHADOW);
check('shadow en allowlist', C::effectiveMode(201) === C::MODE_SHADOW);

// ── Modo enforce ────────────────────────────────────────────────────────
env(['RADAR_DISTANCE_CONSISTENCY_MODE' => 'enforce'] + authorityEnforce());
check('enforce solicitado', C::requestedMode() === C::MODE_ENFORCE);
check('enforce dentro de allowlist', C::effectiveMode(201) === C::MODE_ENFORCE);
check('enforce fuera de allowlist degrada', C::effectiveMode(14) === C::MODE_SHADOW);
check('enforce con room 0 degrada', C::effectiveMode(0) === C::MODE_SHADOW);

// Enforce sin allowlist: degrada a shadow (imposible activar globalmente).
env(['F139_RADAR_AUTHORITY_ROOMS' => '']);
check('enforce sin allowlist degrada', C::effectiveMode(201) === C::MODE_SHADOW);
check('sin allowlist no se aplica', !C::enforces(201));

// Enforce con autoridad en shadow: la política no puede gobernar sola.
env(['F139_RADAR_AUTHORITY_MODE' => 'shadow', 'F139_RADAR_AUTHORITY_ROOMS' => '201']);
check('autoridad en shadow → consistencia shadow', C::effectiveMode(201) === C::MODE_SHADOW);

// Autoridad apagada: tampoco.
env(['F139_RADAR_AUTHORITY_ENABLED' => 'false', 'F139_RADAR_AUTHORITY_MODE' => 'enforce', 'F139_RADAR_AUTHORITY_ROOMS' => '201']);
check('autoridad apagada → consistencia shadow', C::effectiveMode(201) === C::MODE_SHADOW);

// ── Valor inválido ──────────────────────────────────────────────────────
env(['RADAR_DISTANCE_CONSISTENCY_MODE' => 'enforce!'] + authorityEnforce());
check('valor inválido → shadow', C::requestedMode() === C::MODE_SHADOW);

// ── Bloque de health ────────────────────────────────────────────────────
env(['RADAR_DISTANCE_CONSISTENCY_MODE' => 'enforce'] + authorityEnforce());
$health = C::healthBlock();
check('health: modo solicitado', ($health['requested_mode'] ?? '') === C::MODE_ENFORCE);
check('health: salas declaradas', ($health['rooms'] ?? []) === [201]);
check('health: salas realmente aplicadas', ($health['enforce_rooms'] ?? []) === [201]);
env(['RADAR_DISTANCE_CONSISTENCY_MODE' => 'shadow'] + authorityEnforce());
$health = C::healthBlock();
check('health: shadow no acredita ninguna sala', ($health['enforce_rooms'] ?? []) === []);

// Limpieza
env([
    'RADAR_DISTANCE_CONSISTENCY_MODE' => null,
    'F139_RADAR_AUTHORITY_ENABLED' => null,
    'F139_RADAR_AUTHORITY_MODE' => null,
    'F139_RADAR_AUTHORITY_ROOMS' => null,
]);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
