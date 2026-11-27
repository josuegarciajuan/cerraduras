<?php
declare(strict_types=1);

/**
 * Alta de pack + habitación (room-pack-provision.php) y canales MQTT de la
 * puerta Zigbee por antena.
 *
 * Verifica las guardas y el SQL del comando sin tocar base de datos, mapa ni
 * MQTT.
 *
 * Run:
 *   php tests/Unit/RoomPackProvisioningTest.php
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

echo "Alta de pack y habitación\n";
echo str_repeat('=', 60) . "\n\n";

$path = __DIR__ . '/../../bin/room-pack-provision.php';
$script = file_get_contents($path);
if ($script === false) {
    fail('no se pudo leer ' . $path);
    $script = '';
}

echo "Guaras del comando\n";
check('existe el comando', $script !== '');
check('dry-run por defecto', str_contains($script, "--dry-run: no se escribe nada"));
check('exige pack', str_contains($script, "--pack=<code> obligatorio"));
check('exige room', str_contains($script, "--room=<code> obligatorio"));
check('exige antena', str_contains($script, "--antenna=<code> obligatorio"));
check('valida el máximo del código', str_contains($script, "mb_strlen(\$roomCode) > 32"));
check('busca la antena por código', str_contains($script, "FROM zigbee_antennas WHERE code = :c"));
check('rechaza antena deshabilitada', str_contains($script, 'está deshabilitada'));
check('no cambia la antena de un pack existente', str_contains($script, 'ya está vinculado a la antena id'));
check('no roba una sala de otro pack', str_contains($script, 'ya pertenece al pack id'));
check('tipo de sala por código', str_contains($script, "FROM room_types WHERE code = :c"));
check('sala tipo STANDARD por defecto', str_contains($script, "'type' => 'STANDARD'"));

echo "\nEscritura\n";
check('inserta el pack con antenna_id', str_contains($script, 'INSERT INTO device_packs (code, name, antenna_id, antenna_state'));
check('vincula pack y sala en el insert', str_contains($script, 'INSERT INTO rooms (code, room_type_id, pack_id'));
check('transacción con rollback', str_contains($script, '$pdo->rollBack()'));
check('idempotente: reutiliza pack y sala', str_contains($script, 'ya está vinculada al pack'));

echo "\nNinguna arista prohibida\n";
check('sin Tuya', !str_contains($script, 'tuya') && !str_contains($script, 'TUYA'));
check('sin polling', !str_contains($script, 'setInterval'));
check('no reinicia servicios', !str_contains($script, 'systemctl'));

echo "\n" . str_repeat('-', 60) . "\n";
echo "Resultado: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
