<?php
declare(strict_types=1);

/**
 * Contrato de la retención de vídeo de cámaras (almacén, timbre y hotel).
 *
 * No toca la BD: valida el script, su filtro de estados terminales y las
 * unidades systemd que fijan las 24 h y el barrido horario.
 *
 * Run:
 *   php tests/Unit/VideoRetentionPolicyTest.php
 */

$root = dirname(__DIR__, 2); // api/
$bin = $root . '/bin/video-retention.php';
$docs = dirname($root) . '/docs/systemd';

$checks = [];
$check = static function (string $name, bool $ok, string $detail = '') use (&$checks): void {
    $checks[] = [$name, $ok, $detail];
};

$check('script presente', is_file($bin));

$lintOut = [];
$lintRc = 0;
exec('php -l ' . escapeshellarg($bin) . ' 2>&1', $lintOut, $lintRc);
$check('script sin errores de sintaxis', $lintRc === 0, implode("\n", $lintOut));

$src = is_file($bin) ? (string) file_get_contents($bin) : '';
$check('purga almacén/timbre', str_contains($src, 'camera_recordings'));
$check('purga hotel', str_contains($src, 'hotel_camera_clips'));
$check('solo estados terminales SAVED', str_contains($src, "status='SAVED'"));
$check('conserva auditoría del hotel (DELETED)', str_contains($src, "status='DELETED'"));
$check('guarda anti path-traversal', str_contains($src, 'strpos($real, $root'));
$check('barrido de huérfanos', str_contains($src, 'RecursiveDirectoryIterator'));
$check('modo dry-run', str_contains($src, 'dry-run'));
$check('retención configurable', str_contains($src, 'video.retention_hours'));

$timer = $docs . '/cerraduras-video-retention.timer';
$service = $docs . '/cerraduras-video-retention.service';
$check('timer declarado', is_file($timer));
$check('timer horario', is_file($timer) && str_contains((string) file_get_contents($timer), 'OnCalendar=hourly'));
$check('unidad fija 24 h', is_file($service) && str_contains((string) file_get_contents($service), 'video-retention.php --hours=24'));

// El script debe ser no-op con 0 horas (sin tocar BD ni ficheros).
$out = [];
$rc = 0;
exec('php ' . escapeshellarg($bin) . ' --hours=0 2>&1', $out, $rc);
$check('--hours=0 es no-op', $rc === 0 && str_contains(implode("\n", $out), 'desactivada'), implode("\n", $out));

$failed = 0;
foreach ($checks as [$name, $ok, $detail]) {
    if ($ok) {
        echo "  ✅ {$name}\n";
    } else {
        $failed++;
        echo "  ❌ {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

echo "\nTotal: " . count($checks) . " | Passed: " . (count($checks) - $failed) . " | Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
