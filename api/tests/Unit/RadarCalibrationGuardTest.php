<?php
declare(strict_types=1);

/**
 * RadarCalibrationGuardTest — F181.1.
 *
 * Exclusión mutua de calibración por habitación cuando la sala tiene dos
 * radares. Sin base de datos: la guardia solo usa ficheros con flock.
 */

require __DIR__ . '/../../src/Support/Autoload.php';
require __DIR__ . '/../../src/Infrastructure/Sensors/RadarCalibrationBusyException.php';
require __DIR__ . '/../../src/Infrastructure/Sensors/RadarRoomCalibrationGuard.php';

use App\Infrastructure\Sensors\RadarCalibrationBusyException;
use App\Infrastructure\Sensors\RadarRoomCalibrationGuard;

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

function bad(string $label): void
{
    global $F;
    $F++;
    fwrite(STDERR, "FAIL {$label}\n");
}

$dir = sys_get_temp_dir() . '/radar-guard-' . getmypid() . '-' . bin2hex(random_bytes(4));
mkdir($dir, 0775, true);

$guard = new RadarRoomCalibrationGuard($dir);
$room = 201;
$devA = 1638;
$devB = 1642;

// ── 1. Primera reclamación libre ─────────────────────────────────────────
$first = $guard->acquire($room, $devA, 'Radar puerta', 'wizard:profile_applied');
same('la primera reclamación se concede', $first['ok'], true);
same('el propietario es el radar A', (int) $first['owner']['device_id'], $devA);
same('la etiqueta se conserva', $first['owner']['label'], 'Radar puerta');

// ── 2. El mismo radar puede renovar ──────────────────────────────────────
$again = $guard->acquire($room, $devA, 'Radar puerta', 'wizard:step_start');
same('el mismo radar renueva su reserva', $again['ok'], true);

// ── 3. El otro radar queda bloqueado ─────────────────────────────────────
$blocked = $guard->acquire($room, $devB, 'Radar fondo', 'wizard:profile_applied');
same('el otro radar no puede calibrar', $blocked['ok'], false);
same('el bloqueo informa del propietario', (int) $blocked['owner']['device_id'], $devA);
same('el bloqueo informa de la operación', $blocked['owner']['operation'], 'wizard:step_start');

// ── 4. Lecturas del propietario ──────────────────────────────────────────
$owner = $guard->owner($room);
same('owner() devuelve el radar activo', (int) $owner['device_id'], $devA);
same('owner() en otra sala es null', $guard->owner(999), null);

// ── 5. Liberar por otro radar no libera ──────────────────────────────────
$guard->release($room, $devB);
same('un radar ajeno no puede liberar la reserva', (int) $guard->owner($room)['device_id'], $devA);

// ── 6. Liberar por el propietario sí libera ──────────────────────────────
$guard->release($room, $devA);
same('el propietario libera la reserva', $guard->owner($room), null);

// ── 7. Ahora el radar B puede empezar ────────────────────────────────────
$second = $guard->acquire($room, $devB, 'Radar fondo', 'autotune:soak_start');
same('el radar B puede calibrar tras liberar A', $second['ok'], true);

// ── 8. Sección corta: bloquea y se libera sola ───────────────────────────
$ran = false;
try {
    $guard->withShortLock($room, $devA, 'Radar puerta', 'apply_profile', function () use (&$ran) {
        $ran = true;
        return 'done';
    });
    bad('la sección corta no puede ejecutarse con otro radar activo');
} catch (RadarCalibrationBusyException $e) {
    same('la sección corta lanza el error contractual', $e->getMessage(), 'radar_room_calibration_active');
    same('la sección corta no ejecuta el cuerpo', $ran, false);
}
same('el radar B conserva la reserva', (int) $guard->owner($room)['device_id'], $devB);

$guard->release($room, $devB);
$result = $guard->withShortLock($room, $devA, 'Radar puerta', 'apply_profile', function () {
    return 'ok';
});
same('la sección corta devuelve el resultado', $result, 'ok');
same('la sección corta libera al terminar', $guard->owner($room), null);

// ── 9. Sección corta que falla también libera ────────────────────────────
try {
    $guard->withShortLock($room, $devA, 'Radar puerta', 'apply_profile', function () {
        throw new RuntimeException('boom');
    });
    bad('la excepción debe propagarse');
} catch (RuntimeException $e) {
    same('la excepción del cuerpo se propaga', $e->getMessage(), 'boom');
}
same('la sección corta libera aunque falle', $guard->owner($room), null);

// ── 10. Caducidad: una reserva vieja no bloquea ──────────────────────────
$guard->acquire($room, $devA, 'Radar puerta', 'wizard:step_start', 30);
// Se envejece el fichero a mano: el TTL mínimo son 30 s.
$path = $dir . '/room-' . $room . '-calibration.json';
$state = json_decode((string) file_get_contents($path), true);
$state['expires_at'] = time() - 5;
file_put_contents($path, json_encode($state));
same('una reserva caducada no cuenta como propietario', $guard->owner($room), null);
$takeover = $guard->acquire($room, $devB, 'Radar fondo', 'wizard:profile_applied');
same('un radar puede tomar una reserva caducada', $takeover['ok'], true);
same('la reserva caducada pasa al radar que la reclama', (int) $takeover['owner']['device_id'], $devB);
same('la nueva reserva tiene fecha válida', is_string($takeover['owner']['started_at']), true);

// ── 11. releaseAny limpia la sala ────────────────────────────────────────
$guard->releaseAny($room);
same('releaseAny limpia la reserva', $guard->owner($room), null);

// ── 12. Salas distintas son independientes ───────────────────────────────
$guard->acquire(201, $devA, 'Radar puerta', 'wizard:profile_applied');
$other = $guard->acquire(202, $devA, 'Radar puerta', 'wizard:profile_applied');
same('otra habitación no queda bloqueada', $other['ok'], true);
$guard->releaseAny(201);
$guard->releaseAny(202);

// Limpieza
foreach (glob($dir . '/*') ?: [] as $file) {
    @unlink($file);
}
@rmdir($dir);

echo "\nTotal: {$P} passed, {$F} failed\n";
exit($F === 0 ? 0 : 1);
