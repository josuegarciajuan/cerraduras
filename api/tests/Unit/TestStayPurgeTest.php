<?php
declare(strict_types=1);

/**
 * F192 — firma de las estancias de prueba del runner.
 *
 * Verifica el criterio único que usa `bin/purge-test-stays.php`:
 *   - estancias sin ninguna referencia VB6 (QR de pruebas) → se purgan;
 *   - estancias con `vb6_codtic=1`, `vb6_codcli=1` y sin `codalq` (INSERT
 *     directo del runner) → se purgan;
 *   - estancias con reserva real (`codalq` informado) → NO se purgan;
 *   - otros códigos VB6 (p. ej. 9001/500) → NO se purgan.
 *
 * También comprueba el troceado de ids, los prefijos de idempotencia y que el
 * runner ya no crea estancias en las salas reales 101/102.
 *
 * Run: php tests/Unit/TestStayPurgeTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Stays\TestStaySignature;

$passed = 0;
$failed = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  PASS  {$label}\n";
        return;
    }
    $failed++;
    echo "  FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

echo "F192 — purga de estancias de prueba\n";

$sinRefs = [
    'vb6_codalq' => null, 'vb6_codtic' => null, 'vb6_codcli' => null,
    'vb6_codhab_raw' => null, 'vb6_temporada' => null, 'vb6_empresa' => null,
    'vb6_departamento' => null,
];
check('estancia sin referencias VB6 es de prueba', TestStaySignature::matches($sinRefs));

check(
    'INSERT directo del runner (codtic=1, codcli=1, codalq NULL) es de prueba',
    TestStaySignature::matches(['vb6_codtic' => 1, 'vb6_codcli' => 1, 'vb6_codalq' => null])
);

check(
    'cadenas vacías cuentan como NULL',
    TestStaySignature::matches(['vb6_codtic' => '', 'vb6_codcli' => '', 'vb6_codalq' => '', 'vb6_temporada' => null])
);

check(
    'reserva con codalq informado NO es de prueba',
    !TestStaySignature::matches(['vb6_codalq' => 10846, 'vb6_codtic' => 19995, 'vb6_codcli' => 2291])
);

check(
    'VB6 real (codtic=9001, codcli=500) NO es de prueba',
    !TestStaySignature::matches(['vb6_codtic' => 9001, 'vb6_codcli' => 500, 'vb6_temporada' => '2026'])
);

check(
    'codhab informado NO es de prueba',
    !TestStaySignature::matches(['vb6_codhab_raw' => '101', 'vb6_temporada' => '2026'])
);

check(
    'la marca del fixture demo (DEMO_F120) es de prueba (F193)',
    TestStaySignature::matches(['vb6_codhab_raw' => 'DEMO_F120', 'vb6_codalq' => null])
);

check(
    'codtic=1 sin codcli NO es de prueba',
    !TestStaySignature::matches(['vb6_codtic' => 1, 'vb6_codcli' => null])
);

check(
    'codtic=1/codcli=1 con codalq NO es de prueba',
    !TestStaySignature::matches(['vb6_codtic' => 1, 'vb6_codcli' => 1, 'vb6_codalq' => 12345])
);

check('el SQL contiene la firma sin referencias', str_contains(TestStaySignature::SQL, 'vb6_departamento IS NULL'));
check('el SQL contiene la firma del INSERT directo', str_contains(TestStaySignature::SQL, 'vb6_codtic = 1'));
check('el SQL contiene la firma del fixture demo', str_contains(TestStaySignature::SQL, "DEMO_F120"));

$chunks = TestStaySignature::chunkIds(range(1, 1201), 500);
check('troceado por 500 ids', count($chunks) === 3, 'chunks=' . count($chunks));
check('el troceado no pierde ids', array_sum(array_map('count', $chunks)) === 1201);
check('un chunk vacío no produce trozos', TestStaySignature::chunkIds([], 500) === []);
check('tamaño inválido se corrige a 1', count(TestStaySignature::chunkIds([1, 2], 0)) === 2);

$prefixes = TestStaySignature::idempotencyPrefixes();
check('prefijos de idempotencia incluyen test-qr-r2', in_array('test-qr-r2', $prefixes, true));
check('prefijos de idempotencia incluyen f59-real', in_array('f59-real', $prefixes, true));
check('prefijos de idempotencia incluyen sim-qr', in_array('sim-qr', $prefixes, true));
check('prefijos de idempotencia incluyen e2e-f54', in_array('e2e-f54', $prefixes, true));
check('prefijos de idempotencia incluyen f127-code', in_array('f127-code', $prefixes, true));
check('prefijos de idempotencia incluyen test-close', in_array('test-close', $prefixes, true));
check(
    'la clave de la estancia 10344 (sim-qr-168-1796119065) se reconoce',
    TestStaySignature::matchesIdempotencyKey('sim-qr-168-1796119065')
);
check('una clave ajena no se reconoce', !TestStaySignature::matchesIdempotencyKey('f126-unlock-1'));
check(
    'la estancia 10344 (sin referencias VB6 en DEMO) coincide con la firma',
    TestStaySignature::matches([
        'vb6_codalq' => null, 'vb6_codtic' => null, 'vb6_codcli' => null,
        'vb6_codhab_raw' => null, 'vb6_temporada' => null, 'vb6_empresa' => null,
        'vb6_departamento' => null,
    ])
);

$bin = dirname(__DIR__, 2) . '/bin/purge-test-stays.php';
check('existe bin/purge-test-stays.php', is_file($bin));
$purgerSrc = is_file($bin) ? (string) file_get_contents($bin) : '';
check('el purgador acepta --demo-and-test-rooms', str_contains($purgerSrc, '--demo-and-test-rooms'));
check('el purgador selecciona DEMO-% con la firma', str_contains($purgerSrc, "r.code LIKE 'DEMO-%'"));
check(
    'la ayuda del purgador se genera desde los prefijos',
    str_contains($purgerSrc, 'TestStaySignature::idempotencyPrefixes()')
);
check(
    'el purgador borra las claves aunque no exista la estancia',
    str_contains($purgerSrc, 'DELETE FROM idempotency_keys')
);

$runner = dirname(__DIR__, 2) . '/bin/run-tests.sh';
$runnerSrc = is_file($runner) ? (string) file_get_contents($runner) : '';
check('el runner existe', $runnerSrc !== '');
check(
    'el runner define la sala sintética',
    str_contains($runnerSrc, 'SYNTH_ROOM_ID') && str_contains($runnerSrc, 'synthetic_room_create')
);
check(
    'el runner ya no emite QR con room_id=1 fijo en los bloques de estancia',
    !preg_match('/-d \'\{"room_id":1,"duracion_minutos":60\}\'/', $runnerSrc)
);
check(
    'el runner tiene la guardia global de estancias (F193)',
    str_contains($runnerSrc, '_assert_no_real_room_stays') && str_contains($runnerSrc, "_real_room_stay_list")
);
check(
    'la guardia F193 ignora solo las salas TST-',
    preg_match("/r.code NOT LIKE 'TST-%'/", $runnerSrc) === 1
);
check(
    'el runner purga la sala sintética al terminar',
    str_contains($runnerSrc, 'purge_synthetic_room "$SYNTH_ROOM_ID"')
);
check(
    'F126 usa una sala TST-* propia',
    str_contains($runnerSrc, 'F126_CODE="TST-F126-$$"')
);
check(
    'F188 usa una sala TST-* propia',
    str_contains($runnerSrc, 'F188_ROOM="TST-F188-T$F188_TS"')
);
check(
    'el runner limpia las claves de idempotencia de prueba',
    str_contains($runnerSrc, '_cleanup_test_idempotency')
);

// Cada prefijo documentado debe existir en el código que lo genera.
$allSrc = $runnerSrc . $purgerSrc;
$sim = dirname(__DIR__, 2) . '/bin/sim-scenario.php';
$simSrc = is_file($sim) ? (string) file_get_contents($sim) : '';
$allSrc .= $simSrc;
foreach ($prefixes as $prefix) {
    check("el prefijo documentado '{$prefix}' existe en el código", str_contains($allSrc, $prefix));
}

// ---------------------------------------------------------------------------
// Simuladores y utilidades: no pueden crear estancias en salas reales.
// ---------------------------------------------------------------------------
check('sim-scenario aplica TestRoomPolicy', str_contains($simSrc, 'TestRoomPolicy::assertSafeRoom'));
check('sim-scenario no auto-elige sala', !str_contains($simSrc, 'ORDER BY id ASC'));
check('sim-scenario no admite --allow-real', !str_contains($simSrc, '$allowReal'));
check('sim-scenario aborta con SKIP en sala no sintética', str_contains($simSrc, 'no es sintética'));
check(
    'sim-scenario sin --room-id sale sin tocar la BD',
    str_contains($simSrc, 'falta --room-id')
);

$dev = dirname(__DIR__, 2) . '/bin/dev-create-stay.php';
$devSrc = is_file($dev) ? (string) file_get_contents($dev) : '';
check(
    'dev-create-stay aplica TestRoomPolicy',
    str_contains($devSrc, 'TestRoomPolicy::assertSafeRoom') && str_contains($devSrc, 'refusing')
);
check('dev-create-stay no admite --allow-real', !str_contains($devSrc, '$allowReal'));

check(
    'el runner pasa --room-id a sim-scenario',
    str_contains($runnerSrc, 'sim-scenario.php --room-id=')
);
check(
    'el runner limpia la estancia E2E (F54) al terminar',
    str_contains($runnerSrc, '_cleanup_e2e_stay')
);
check(
    'la guardia F143.2 ignora las salas sintéticas TST-',
    preg_match("/OCC_LEAK=.*NOT LIKE 'TST-%'/", $runnerSrc) === 1
);

echo "\nTotal: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
