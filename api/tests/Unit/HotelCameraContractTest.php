<?php
declare(strict_types=1);

/**
 * F141: contrato estático del módulo de cámaras del hotel.
 *
 * Comprueba que las rutas, los puntos de integración y las protecciones
 * existen en el código, sin necesitar servidor ni base de datos.
 *
 *   php tests/Unit/HotelCameraContractTest.php
 */

$root = dirname(__DIR__, 2);
$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg, string $detail = ''): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function check(bool $ok, string $msg, string $detail = ''): void
{
    $ok ? pass($msg) : fail($msg, $detail);
}

function readFileSafe(string $path): string
{
    return is_file($path) ? (string) file_get_contents($path) : '';
}

// ── Migración ────────────────────────────────────────────────────────────────
$migration = readFileSafe($root . '/migrations/0158_hotel_cameras.sql');
foreach (['hotel_cameras', 'hotel_camera_rooms', 'hotel_camera_events', 'hotel_camera_clips', 'hotel_camera_event_targets'] as $table) {
    check(str_contains($migration, '`' . $table . '`'), "migración 0158 declara {$table}");
}
check(str_contains($migration, 'connection_ciphertext'), 'la conexión se guarda cifrada');
check(!str_contains($migration, 'FakePass#'), 'la migración no contiene credenciales');

// ── Ficheros del dominio ────────────────────────────────────────────────────
$files = [
    'src/Domain/HotelCameras/CameraConnectionUrl.php',
    'src/Domain/HotelCameras/CameraConnectionCipher.php',
    'src/Domain/HotelCameras/HotelCameraRepository.php',
    'src/Domain/HotelCameras/HotelCameraAssignmentService.php',
    'src/Domain/HotelCameras/HotelCameraRecordingService.php',
    'src/Domain/HotelCameras/HotelCameraExitTransition.php',
    'src/Domain/HotelCameras/HotelCameraProbe.php',
    'src/Domain/HotelCameras/HotelCameraStreamRegistry.php',
    'src/Http/Controllers/HotelCameraController.php',
    'src/Http/Controllers/HotelCameraRecordingController.php',
    'bin/hotel-camera-recorder.php',
    'bin/hotel-camera-sync.php',
    'bin/hotel-camera-provision.php',
    'bin/hotel-camera-key-init.php',
];
foreach ($files as $f) {
    check(is_file($root . '/' . $f), "existe {$f}");
}

// ── Rutas y scopes ──────────────────────────────────────────────────────────
$index = readFileSafe($root . '/public/index.php');
$routes = [
    "'/api/v1/hotel-cameras'",
    "'/api/v1/hotel-cameras/{id}'",
    "'/api/v1/hotel-cameras/{id}/probe'",
    "'/api/v1/rooms/{id}/hotel-cameras'",
    "'/api/v1/rooms/{id}/hotel-cameras/{cameraId}'",
    "'/api/v1/rooms/{id}/hotel-camera-events'",
    "'/api/v1/rooms/{id}/hotel-camera-clips'",
    "'/api/v1/hotel-camera-clips/{id}/video'",
    "'/api/v1/hotel-camera-clips/{id}/poster'",
];
foreach ($routes as $r) {
    check(str_contains($index, $r), "ruta {$r}");
}
check(str_contains($index, "['rooms:write']"), 'las altas exigen rooms:write');
check(str_contains($index, "['audit:read']"), 'los clips exigen audit:read');

// ── Integración con credenciales ────────────────────────────────────────────
$qr = readFileSafe($root . '/src/Domain/Qr/QrValidateService.php');
$keys = readFileSafe($root . '/src/Domain/AccessKeys/AccessKeyService.php');
$master = readFileSafe($root . '/src/Domain/Workers/WorkerQrService.php');
check(str_contains($qr, "RESERVATION_QR"), 'QR de reserva registra ENTRADA');
check(str_contains($keys, "'KEY_QR'") && str_contains($keys, "'NFC'"), 'llave QR y ficha NFC registran ENTRADA');
check(str_contains($master, "MASTER_QR"), 'QR maestro registra ENTRADA');
foreach ([['QR de reserva', $qr], ['llaves', $keys], ['QR maestro', $master]] as [$name, $src]) {
    check(str_contains($src, 'HotelCameraRecordingService::entrySafe'), "{$name}: hook hotelero presente");
}

// ── Integración con la salida ───────────────────────────────────────────────
$iot = readFileSafe($root . '/src/Domain/Presence/IotSessionService.php');
check(str_contains($iot, 'HotelCameraExitTransition::actionsFor'), 'motor STANDARD emite transiciones de salida');
check(str_contains($iot, 'hotelExitCycleKey'), 'clave de ciclo de salida estable');
$engine = readFileSafe($root . '/src/Domain/Presence/StandardOccupancyEngine.php');
check(str_contains($engine, 'previous_occupancy_state'), 'el motor expone el estado previo');

// ── Seguridad de la URL ─────────────────────────────────────────────────────
$controller = readFileSafe($root . '/src/Http/Controllers/HotelCameraController.php');
check(!str_contains($controller, "'connection_url' =>"), 'la API no devuelve la URL real');
check(str_contains($controller, 'endpoint_masked'), 'la API devuelve solo el endpoint enmascarado');
$recorder = readFileSafe($root . '/bin/hotel-camera-recorder.php');
check(str_contains($recorder, 'localInputUrl'), 'el recorder usa el alias local de go2rtc');
check(!str_contains($recorder, "error_log(\$url"), 'el recorder no registra la URL');

// ── Arranque y systemd ──────────────────────────────────────────────────────
$start = readFileSafe(dirname($root, 1) . '/start-all.sh');
$stop = readFileSafe(dirname($root, 1) . '/stop-all.sh');
check(str_contains($start, 'cerraduras-hotel-camera-recorder'), 'start-all arranca el recorder');
check(str_contains($stop, 'cerraduras-hotel-camera-recorder'), 'stop-all para el recorder');
check(is_file(dirname($root, 1) . '/docs/systemd/cerraduras-hotel-camera-recorder.service'), 'unit systemd presente');

// ── Panel ───────────────────────────────────────────────────────────────────
$panel = readFileSafe($root . '/public/panel/index.html');
check(str_contains($panel, "nav('hc')"), 'el panel expone la sección Cámaras del hotel');
$panelJs = readFileSafe($root . '/public/panel/assets/panel-v2.js');
check(str_contains($panelJs, 'hotelCamerasPageV2'), 'página de inventario implementada');
check(str_contains($panelJs, 'renderRoomHotelCameras'), 'tarjeta de habitación implementada');
check(str_contains($panelJs, 'openHotelClip'), 'reproductor de clips implementado');

// ── F141.1: directo MJPEG y alta de canales sin asignar ─────────────────────
check(str_contains($controller, "'mjpeg_url' =>"), 'la API expone mjpeg_url del directo');
check(str_contains(readFileSafe($root . '/src/Domain/HotelCameras/HotelCameraStreamRegistry.php'), 'CAMERAS_LIVE_BASE_URL'), 'el directo reutiliza el servidor MJPEG existente');
$live = readFileSafe($root . '/bin/cameras-live.js');
check(str_contains($live, "'hc='") || str_contains($live, "'hc'"), 'cameras-live resuelve cámaras del hotel por ?hc=');
check(str_contains($live, 'hotel_camera_'), 'cameras-live consume el alias go2rtc hotel_camera_<id>');
check(str_contains($panelJs, 'openHotelLive'), 'el listado ofrece botón de directo por cámara');
$prov = readFileSafe($root . '/bin/hotel-camera-provision.php');
check(str_contains($prov, "--no-assign"), 'el provisionado permite alta sin asignar');
check(str_contains($prov, '--from-code') || str_contains($prov, "'from-code'"), 'el provisionado clona la conexión de otra cámara');
check(str_contains(readFileSafe($root . '/src/Domain/HotelCameras/CameraConnectionUrl.php'), 'withChannel'), 'reescritura de canal aislada y testeable');

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
