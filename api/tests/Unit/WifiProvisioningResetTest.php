<?php
declare(strict_types=1);

/**
 * F151.1 (RF-646…RF-650) — Reset de WiFi por pulsación larga y motivo del portal.
 *
 * Motivo del incidente (HOTEL1, 2026-11-24): el ESP `4423d19fc114` dejó de latir
 * a las 10:13 tras el OTA a `2.9-ota` y reapareció el AP de provisioning. El
 * firmware borraba las credenciales WiFi con UNA sola lectura LOW en GPIO21 al
 * arrancar, y la espera de liberación no tenía tope.
 *
 * Comprobaciones estáticas sobre el sketch:
 *   - el borrado exige mantener el pulsador 3 s (no una lectura LOW);
 *   - la espera de liberación está acotada (no puede colgar el arranque);
 *   - la conexión se reintenta antes de abrir el portal, sin borrar credenciales;
 *   - el motivo del portal se guarda en NVS y viaja en el heartbeat;
 *   - la copia canónica de docs/ es idéntica.
 *
 * Run:
 *   php tests/Unit/WifiProvisioningResetTest.php
 */

$PASS = 0;
$FAIL = 0;

function pass(string $m): void
{
    global $PASS;
    $PASS++;
    echo "  ✅ {$m}\n";
}

function fail(string $m): void
{
    global $FAIL;
    $FAIL++;
    echo "  ❌ {$m}\n";
}

echo "WifiProvisioningReset (F151.1) Unit Tests\n";
echo str_repeat("=", 60) . "\n\n";

$root = dirname(__DIR__, 3);
$sketchPath = $root . '/firmware/esp-cerradura/esp-cerradura.ino';
$canonicalPath = $root . '/docs/esp32-qr-reader/esp-cerradura.ino';

if (!is_file($sketchPath)) {
    fail("sketch no encontrado: {$sketchPath}");
    echo "\nTotal: {$PASS} passed, {$FAIL} failed\n";
    exit(1);
}

$src = (string) file_get_contents($sketchPath);
$contains = static fn (string $needle): bool => str_contains($src, $needle);

// ── 1. Pulsación larga ────────────────────────────────────────────────────
$contains('#define FACTORY_RESET_HOLD_MS    3000UL')
    ? pass('el borrado de WiFi exige 3 s de pulsación')
    : fail('FACTORY_RESET_HOLD_MS no está definido a 3 s');
$contains('bool factoryResetHeldAtBoot()')
    ? pass('existe el detector de pulsación larga al arrancar')
    : fail('falta factoryResetHeldAtBoot()');

// La rama antigua borraba con la primera lectura LOW; ya no debe existir.
$oldBranch = 'if (lastIdentifyState == LOW) {';
str_contains($src, $oldBranch)
    ? fail('sigue la rama que borra el WiFi con una sola lectura LOW')
    : pass('una lectura LOW al arrancar no borra el WiFi');
$contains('if (factoryResetHeldAtBoot())')
    ? pass('setup() sólo borra tras la pulsación larga')
    : fail('setup() no usa la pulsación larga');

// ── 2. Espera de liberación acotada ───────────────────────────────────────
$contains('#define FACTORY_RESET_RELEASE_MS 10000UL')
    ? pass('la espera de liberación está acotada')
    : fail('la espera de liberación puede colgar el arranque');
preg_match('/while \(digitalRead\(IDENTIFY_PIN\) == LOW &&\s+millis\(\) - releaseStart < FACTORY_RESET_RELEASE_MS\)/', $src)
    ? pass('el bucle de liberación consulta el tope')
    : fail('el bucle de liberación no consulta el tope');

// ── 3. Reintento de conexión sin borrar credenciales ──────────────────────
$contains('#define WIFI_CONNECT_ATTEMPTS    3')
    ? pass('la conexión guardada se reintenta 3 veces antes del portal')
    : fail('WIFI_CONNECT_ATTEMPTS no definido');
$contains('for (int attempt = 1; attempt <= WIFI_CONNECT_ATTEMPTS; attempt++)')
    ? pass('connectWithNvs() itera los intentos')
    : fail('connectWithNvs() sigue haciendo un único intento');
$contains('WiFi.disconnect(false, false)')
    ? pass('entre intentos no se borran credenciales ni AP')
    : fail('el reintento podría borrar credenciales');
$contains('prefs.clear()') || $contains('nvs_flash_erase')
    ? fail('el sketch borra toda la NVS (perdería la credencial de fábrica)')
    : pass('el sketch no borra la NVS completa');

// ── 4. Motivo del provisioning ────────────────────────────────────────────
$contains('recordProvisioningReason("no_ssid"')
    ? pass('se anota el motivo no_ssid')
    : fail('no se anota el motivo cuando falta el SSID');
$contains('recordProvisioningReason("wifi_fail"')
    ? pass('se anota el motivo wifi_fail y el estado WiFi')
    : fail('no se anota el fallo de conexión');
$contains('recordProvisioningReason("button"')
    ? pass('se anota el borrado por pulsador')
    : fail('no se anota el borrado por pulsador');
$contains('\\"provisioning_reason\\":\\"') && $contains('provisioning_wifi_status')
    ? pass('el heartbeat envía motivo, contador y estado WiFi')
    : fail('el heartbeat no informa del provisioning');

// ── 5. Versión y copia canónica ───────────────────────────────────────────
$contains('#define OTA_FW_VERSION               "2.9-ota-r2"')
    ? pass('CERRADURA declara 2.9-ota-r2')
    : fail('OTA_FW_VERSION no se ha actualizado');
$contains('#define IDENTIFY_PIN             21')
    ? pass('el pulsador sigue en GPIO21')
    : fail('el pulsador no es GPIO21');
is_file($canonicalPath)
    && hash_file('sha256', $sketchPath) === hash_file('sha256', $canonicalPath)
    ? pass('copia canónica de docs/ sincronizada')
    : fail('docs/esp32-qr-reader/esp-cerradura.ino difiere de firmware/');

// ── 6. El servidor persiste el diagnóstico ────────────────────────────────
$apiIndex = (string) file_get_contents($root . '/api/public/index.php');
(str_contains($apiIndex, '$provisioningReason') && str_contains($apiIndex, "meta['provisioning']"))
    ? pass('device-heartbeat guarda el motivo en meta_json')
    : fail('el heartbeat del servidor no persiste el motivo');

echo "\nTotal: {$PASS} passed, {$FAIL} failed\n";
exit($FAIL === 0 ? 0 : 1);
