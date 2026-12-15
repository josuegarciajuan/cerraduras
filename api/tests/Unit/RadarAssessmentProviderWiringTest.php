<?php
declare(strict_types=1);

/**
 * Cableado de RadarAssessmentProvider.
 *
 * El constructor exige `PDO` y `RadarStateStore` (F181). Llamarlo con un solo
 * argumento rompía `/radar/live` y `/radar/scope` con `live_failed`. La fábrica
 * `RadarAssessmentProvider::make($pdo)` es la única forma admitida.
 *
 * Run:
 *   php tests/Unit/RadarAssessmentProviderWiringTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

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

function check(string $label, bool $ok): void
{
    $ok ? pass($label) : fail($label);
}

echo "Cableado de RadarAssessmentProvider\n";
echo str_repeat('=', 60) . "\n\n";

$root = dirname(__DIR__, 2) . '/src';
$offenders = [];
$usesFactory = 0;
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
foreach ($iterator as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $code = (string) file_get_contents($file->getPathname());
    if (str_contains($code, 'new RadarAssessmentProvider(')) {
        $offenders[] = substr($file->getPathname(), strlen($root) + 1);
    }
    $usesFactory += substr_count($code, 'RadarAssessmentProvider::make(');
}
sort($offenders);

check('ningún `new RadarAssessmentProvider` en src', $offenders === []);
if ($offenders !== []) {
    echo '     → ' . implode(', ', $offenders) . "\n";
}
check('la fábrica make() se usa en src', $usesFactory > 0);

$reflection = new ReflectionClass(\App\Infrastructure\Sensors\RadarAssessmentProvider::class);
$ctor = $reflection->getConstructor();
check('el constructor exige 2 parámetros', $ctor !== null && $ctor->getNumberOfRequiredParameters() === 2);

$live = (string) file_get_contents($root . '/Infrastructure/Sensors/RadarLiveService.php');
check('RadarLiveService usa la fábrica', str_contains($live, 'RadarAssessmentProvider::make(')
    && !str_contains($live, 'new RadarAssessmentProvider('));
$studio = (string) file_get_contents($root . '/Http/Controllers/RadarStudioController.php');
check('RadarStudioController usa la fábrica', str_contains($studio, 'RadarAssessmentProvider::make(')
    && !str_contains($studio, 'new RadarAssessmentProvider('));

echo "\n" . str_repeat('-', 60) . "\n";
echo "Resultado: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
