<?php
declare(strict_types=1);

/**
 * F139 — ventana de captura por sala.
 *
 * Run: php tests/Unit/PresenceCaptureWindowTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\PresenceCaptureWindow;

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

$dir = sys_get_temp_dir() . '/capture-' . bin2hex(random_bytes(4));
$w = new PresenceCaptureWindow($dir);

check('sin ventana → inactiva', $w->isActive(201) === false);

$state = $w->enable(201, 120, 'test');
check('enable devuelve expiración futura', (int) $state['expires_epoch'] > time());
check('activa tras enable', $w->isActive(201) === true);
check('otra sala no se ve afectada', $w->isActive(12) === false);
check('estado legible', ($w->state(201)['reason'] ?? '') === 'test');

// Caducidad simulada: se reescribe el fichero con expiración pasada.
$file = $dir . '/room-201.json';
$raw = json_decode((string) file_get_contents($file), true) ?: [];
$raw['expires_epoch'] = time() - 5;
file_put_contents($file, json_encode($raw));
clearstatcache();
check('caducada → inactiva', $w->isActive(201) === false);

$w->enable(201, 60, 'segunda');
check('se puede reactivar', $w->isActive(201) === true);

$w->disable(201);
check('disable → inactiva', $w->isActive(201) === false);
check('disable borra el fichero', !is_file($file));

// Límites: segundos fuera de rango se acotan sin romper.
$state = $w->enable(12, 1, 'min');
check('mínimo 30 s', ((int) $state['expires_epoch'] - time()) >= 25);
$state = $w->enable(12, 999999, 'max');
check('máximo 24 h', ((int) $state['expires_epoch'] - time()) <= PresenceCaptureWindow::MAX_SECONDS);

foreach (glob($dir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($dir);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
