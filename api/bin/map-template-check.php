#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * map-template-check.php — valida la plantilla del plano (F149 / RF-573).
 *
 * Uso:
 *   php bin/map-template-check.php [--json] [ruta/a/plantilla.json]
 *
 * Sin `--json` imprime un informe legible y sale con 1 si hay errores.
 * Con `--json` imprime `{"ok":bool,"version":int,"sha256":"…","errors":[…]}`,
 * que es lo que consume el test de paridad PHP⇄JS.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelMap\MapTemplate;

$jsonOut = false;
$file = __DIR__ . '/../config/map/viavalentia.v1.json';
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--json') {
        $jsonOut = true;
    } elseif ($arg !== '') {
        $file = $arg;
    }
}

try {
    $template = MapTemplate::fromFile($file);
} catch (\Throwable $e) {
    if ($jsonOut) {
        echo json_encode(['ok' => false, 'errors' => [['code' => 'template_unreadable', 'path' => '', 'message' => $e->getMessage()]]], JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        fwrite(STDERR, '[map-template] ERROR: ' . $e->getMessage() . "\n");
    }
    exit(2);
}

$errors = $template->validate();

if ($jsonOut) {
    echo json_encode([
        'ok' => $errors === [],
        'code' => $template->code(),
        'version' => $template->version(),
        'sha256' => $template->sha256(),
        'errors' => $errors,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit($errors === [] ? 0 : 1);
}

echo 'Plantilla: ' . $file . "\n";
echo 'Código: ' . $template->code() . ' · versión ' . $template->version() . "\n";
echo 'sha256: ' . $template->sha256() . "\n";
echo 'Posiciones: ' . count($template->roomSlots()) . ' habitaciones, '
    . count($template->cameraSlots()) . ' cámaras, ' . count($template->floors()) . " plantas\n";
if ($errors === []) {
    echo "OK: plantilla válida\n";
    exit(0);
}
echo 'ERRORES: ' . count($errors) . "\n";
foreach ($errors as $e) {
    echo ' - ' . $e['code'] . ' @ ' . $e['path'] . ': ' . $e['message'] . "\n";
}
exit(1);
