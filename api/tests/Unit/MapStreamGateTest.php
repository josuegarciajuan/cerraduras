<?php
declare(strict_types=1);

/**
 * F149 / RF-585 — semáforo de streams SSE del plano.
 *
 * Sin base de datos: usa un directorio temporal.
 *
 * Run: php tests/Unit/MapStreamGateTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelMap\MapStreamGate;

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

$dir = sys_get_temp_dir() . '/f149-gate-' . bin2hex(random_bytes(3));
@mkdir($dir, 0775, true);

echo "MapStreamGateTest (F149 / RF-585)\n";
echo str_repeat('=', 60) . "\n\n";

$now = 1_800_000_000;
$gate = new MapStreamGate($dir, 3, $now);

check(is_dir($dir), 'crea el directorio de slots');

$a = $gate->acquire();
$b = $gate->acquire();
$c = $gate->acquire();
check($a !== null && $b !== null && $c !== null, 'reserva los 3 slots');
check(count(array_unique([$a, $b, $c])) === 3, 'los slots son distintos');
check($gate->active() === 3, 'active() = 3');
check($gate->acquire() === null, 'el cuarto stream se rechaza (límite 3)');

$gate->release($b);
check($gate->active() === 2, 'al liberar queda 1 hueco (2 activos)');
$d = $gate->acquire();
check($d !== null, 'el hueco liberado se reutiliza');
check($d === $b, 'reutiliza el mismo número de slot');

// Renovación: mantiene el slot vivo.
$gate->renew($a);
check($gate->active() === 3, 'renew no libera el slot');

// Caducidad: un slot sin renovar deja de contar.
$later = new MapStreamGate($dir, 3, $now + MapStreamGate::TTL_SECONDS + 1);
check($later->active() === 0, 'los slots caducan a los ' . MapStreamGate::TTL_SECONDS . ' s');
check($later->acquire() === 1, 'un slot caducado se puede reutilizar');

// max() y límites.
$small = new MapStreamGate($dir . '-1', 1, $now);
check($small->max() === 1, 'max() respeta el límite configurado');
check($small->acquire() === 1 && $small->acquire() === null, 'límite 1 funciona');

// Default del contrato.
check(MapStreamGate::DEFAULT_MAX === 3, 'límite por defecto 3');
check(MapStreamGate::TTL_SECONDS === 90, 'TTL por defecto 90 s');

// Limpieza.
foreach (glob($dir . '/slot-*.json') ?: [] as $f) {
    @unlink($f);
}
@rmdir($dir);
@rmdir($dir . '-1');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
