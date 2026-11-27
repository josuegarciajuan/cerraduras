<?php
declare(strict_types=1);

/**
 * Movimiento de radares de presencia entre packs (HOTEL1).
 *
 * Guardas estáticas de `bin/radar-provision.php`: no toca base de datos, mapa
 * ni MQTT.
 *
 * Run:
 *   php tests/Unit/PresenceProvisioningTest.php
 */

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

$path = __DIR__ . '/../../bin/radar-provision.php';
$script = file_get_contents($path);
if ($script === false) {
    fwrite(STDERR, "No se pudo leer {$path}\n");
    exit(1);
}

echo "Movimiento de radares por pack\n";
echo str_repeat('=', 60) . "\n\n";

check('exige --move para cambiar de pack', str_contains($script, 'Usa --move para reasignarlo'));
check('acepta --move', str_contains($script, "=== '--move'"));
// F181: el segundo radar ya no exige flag; el máximo es 2 por pack.
check('acepta dos radares por pack', str_contains($script, 'RoomRadarResolver::MAX_RADARS'));
check('rechaza el tercer radar', str_contains($script, 'ya tiene ')
    && str_contains($script, 'El máximo es ')
    || str_contains($script, 'el máximo es '));
check('acepta --allow-multiple por compatibilidad', str_contains($script, "=== '--allow-multiple'")
    && str_contains($script, "\$opts['allow-multiple'] = true"));
check('con el flag audita la coexistencia', str_contains($script, 'coexistencia autorizada'));
check('acepta --label y etiqueta el radar', str_contains($script, 'radar_label'));
check('acepta --antenna=<code>', str_contains($script, '|antenna)=')
    && str_contains($script, "\$opts['antenna']"));
check('valida el perfil de pipeline de la antena', str_contains($script, 'usa perfil ')
    && str_contains($script, 'pipeline_profile'));
check('fija devices.antenna_id', str_contains($script, 'UPDATE devices SET antenna_id = :a'));
check('avisa si el pack está en otra antena', str_contains($script, 'está vinculado a la antena'));
check('acepta --staging', str_contains($script, "=== '--staging'")
    && str_contains($script, "\$meta['staging'] = true"));
check('acepta --activate y retira el modo banco', str_contains($script, "=== '--activate'")
    && str_contains($script, "unset(\$meta['staging'])"));
check('actualiza pack_id al mover', str_contains($script, "\$fields['pack_id'] = (int) \$room['pack_id']"));
check('conserva el perfil MQTT del dispositivo', str_contains($script, '$existing->meta[\'mqtt_profile\']'));
check('perfil por defecto solo si no hay meta', str_contains($script, '$previousProfile = is_array($existing?->meta')
    && str_contains($script, "\$previousProfile : ''"));
check('conserva el nombre existente sin --friendly', str_contains($script, '$previousFriendly ??'));
check('acepta --friendly', str_contains($script, 'friendly=') || str_contains($script, "opts['friendly']"));
check('renombra en Z2M al cambiar de nombre', str_contains($script, 'renombrado Z2M'));
check('tolera nombre ya aplicado', str_contains($script, 'already in use'));
check('limpia la entrada antigua del mapa', str_contains($script, 'DeviceMapFile::remove'));
check('conserva calibración y perfil del radar', str_contains($script, "'radar_profile' => \$profile")
    && str_contains($script, '$meta = $existing !== null && is_array($existing->meta) ? $existing->meta : []'));
check('no reinicia servicios', !str_contains($script, 'systemctl'));
check('no inventa polaridad', !str_contains($script, 'door_polarity ='));
check('el alta marca transport ZIGBEE2MQTT', str_contains($script, "Device::TRANSPORT_ZIGBEE2MQTT\n        );")
    || str_contains($script, 'Device::TRANSPORT_ZIGBEE2MQTT'));

// F181b: alta sin pack vinculada solo a la antena.
check('acepta --no-pack', str_contains($script, "=== '--no-pack'")
    && str_contains($script, "\$opts['no-pack'] = true"));
check('--no-pack exige antena', str_contains($script, '--no-pack exige --antenna=<code>'));
check('--no-pack no resuelve sala', str_contains($script, 'if (!$noPack) {'));
check('--no-pack fuerza el modo banco', str_contains($script, 'sin pack: las tramas no tocan ninguna sala'));
check('--no-pack persiste sin pack', str_contains($script, "\$room !== null ? (int) \$room['pack_id'] : null"));
check('la antena manda en el perfil MQTT', str_contains($script, "\$expectedPipeline = (string) \$antenna['pipeline_profile'];"));
check('mapa por antena', str_contains($script, "\$antenna['map_file']"));
check('las unidades se nombran por perfil', str_contains($script, "'dev' => '-dev',"));
check('--no-pack exige --move para salir de un pack', str_contains($script, 'Usa --move para dejarlo sin pack.'));
check('--no-pack --move deja pack_id NULL', str_contains($script, "\$fields['pack_id'] = null;"));
check('la etiqueta se usa como nombre del dispositivo', str_contains($script, "'Radar · ' . (\$labelHint"));

echo "\n";
echo str_repeat('-', 60) . "\n";
echo "Resultado: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
