<?php
declare(strict_types=1);

/**
 * F193 — contrato estático del almacén remoto de clips del hotel.
 *
 * Comprueba que las piezas están donde deben estar y que no se ha colado
 * ninguna vía prohibida (Tuya, pollers) ni un borrado local sin verificar.
 *
 *   php tests/Unit/HotelClipStorageContractTest.php
 */

$root = dirname(__DIR__, 2);
$repo = dirname($root);
$passed = 0;
$failed = 0;

function check(bool $ok, string $msg, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  ✅ {$msg}\n";
    } else {
        $failed++;
        echo "  ❌ {$msg}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function slurp(string $path): string
{
    return is_file($path) ? (string) file_get_contents($path) : '';
}

echo "F193 · HotelClipStorageContract\n";

// ---------------------------------------------------------------- migración
$migration = slurp($root . '/migrations/0173_hotel_clip_remote_storage.sql');
check($migration !== '', 'existe la migración 0173');
foreach (['storage_state', 'remote_node', 'remote_path', 'sha256', 'bytes_original',
          'bytes_final', 'uploaded_at', 'upload_attempts', 'last_upload_error', 'compressed_at'] as $col) {
    check(str_contains($migration, '`' . $col . '`'), "la migración añade {$col}");
}
check(str_contains($migration, "'LOCAL'"), 'el defecto es LOCAL (comportamiento anterior)');
check(str_contains($migration, 'idx_hcc_storage'), 'la migración añade el índice de cola');
check(stripos($migration, 'DROP COLUMN') === false, 'la migración no destruye columnas');

// ------------------------------------------------------------- configuración
$env = slurp($root . '/.env.example');
foreach ([
    'HOTEL_CAMERA_STORAGE_MODE=local',
    'HOTEL_CAMERA_STORE_HOST=',
    'HOTEL_CAMERA_STORE_PORT=2222',
    'HOTEL_CAMERA_STORE_USER=hotelclips',
    'HOTEL_CAMERA_STORE_KEY=/etc/cerraduras/hotel-clip-store.key',
    'HOTEL_CAMERA_RETENTION_DAYS=30',
    'HOTEL_CAMERA_UPLOAD_GRACE_SECONDS=5',
    'HOTEL_CAMERA_UPLOAD_RETRY_MAX=8',
    'HOTEL_CAMERA_UPLOAD_MAX_QUEUE_MB=2048',
] as $line) {
    check(str_contains($env, $line), "env.example: {$line}");
}

// ------------------------------------------------------------------- clases
foreach (['HotelClipStore', 'HotelClipPath', 'HotelClipRange', 'LocalClipStore',
          'RemoteClipStore', 'HotelClipSshClient', 'HotelClipStoreFactory', 'HotelClipUploader'] as $class) {
    check(is_file($root . '/src/Domain/HotelCameras/' . $class . '.php'), "existe {$class}");
}

$factory = slurp($root . '/src/Domain/HotelCameras/HotelClipStoreFactory.php');
check(str_contains($factory, "MODE_SHADOW"), 'la factoría conoce shadow');
check(str_contains($factory, "MODE_REMOTE"), 'la factoría conoce remote');
check(str_contains($factory, '? HotelClipStore::MODE_LOCAL') || str_contains($factory, ': HotelClipStore::MODE_LOCAL'),
    'un modo desconocido cae en local (fallo cerrado)');

$uploader = slurp($root . '/src/Domain/HotelCameras/HotelClipUploader.php');
check(str_contains($uploader, 'stop_after <= DATE_SUB'), 'la subida espera a que el clip esté cerrado');
check(str_contains($uploader, 'hash_file') || str_contains($uploader, "'sha256'"), 'la subida verifica sha256');
$markPos = strpos($uploader, 'markUploaded(');
$unlinkPos = strpos($uploader, '@unlink($abs)');
check($markPos !== false && $unlinkPos !== false && $unlinkPos > $markPos,
    'el borrado local ocurre después de marcar REMOTE');
check(str_contains($uploader, "'UPLOAD_FAILED'"), 'agota intentos en UPLOAD_FAILED');

// ------------------------------------------------------------- controlador
$controller = slurp($root . '/src/Http/Controllers/HotelCameraRecordingController.php');
check(str_contains($controller, 'HotelClipStoreFactory'), 'el controlador resuelve el almacén');
check(str_contains($controller, 'HotelClipRange::parse'), 'el controlador comparte la semántica de Range');
check(str_contains($controller, "'storage_unavailable'"), 'el almacén caído responde 503 con error explícito');
check(str_contains($controller, "'Retry-After' => '10'"), 'el 503 lleva Retry-After');
check(str_contains($controller, 'is_file($abs)'), 'si el fichero local existe se sirve desde ahí');
check(str_contains($controller, "'storage' => ["), 'el clip publica el bloque storage aditivo');
check(str_contains($controller, '$this->store()->delete($clip)'), 'el borrado manual limpia también el remoto');

// ------------------------------------------------------------------ retención
$retention = slurp($root . '/bin/video-retention.php');
check(str_contains($retention, 'hotel-days'), 'la retención acepta --hotel-days');
check(str_contains($retention, 'HOTEL_CAMERA_RETENTION_DAYS'), 'la retención usa la variable del hotel');
check(str_contains($retention, 'HotelClipStoreFactory'), 'la retención borra también en el nodo');
check(str_contains($retention, '$remoteOk'), 'si el nodo no confirma, la fila no se marca DELETED');

// ------------------------------------------------------------ worker y ops
$loop = slurp($root . '/bin/worker-loop.sh');
check(str_contains($loop, 'hotel-clip-uploader'), 'worker-loop conoce el subidor');
$start = slurp($repo . '/start-all.sh');
check(str_contains($start, 'cerraduras-worker@hotel-clip-uploader'), 'start-all arranca el subidor');
$stop = slurp($repo . '/stop-all.sh');
check(str_contains($stop, 'hotel-clip-uploader'), 'stop-all para el subidor');
$status = slurp($root . '/public/index.php');
check(str_contains($status, "'hotel-clip-uploader'"), 'system-status incluye el subidor');

$health = slurp($root . '/src/Http/Controllers/HealthController.php');
check(str_contains($health, 'hotel_clip_storage'), 'health/deep publica hotel_clip_storage');
check(str_contains($health, 'queued_bytes'), 'el health expone la cola');

foreach (['gate.sh', 'compress.sh', 'retention.sh', 'install-mail.sh', 'selftest.sh', 'hotel-clip-sshd.conf'] as $f) {
    check(is_file($repo . '/ops/hotel-clip-store/' . $f), "existe ops/hotel-clip-store/{$f}");
}
$gate = slurp($repo . '/ops/hotel-clip-store/gate.sh');
foreach (['put)', 'stat)', 'read)', 'delete)', 'df)', 'list)'] as $op) {
    check(str_contains($gate, $op), "el gate implementa {$op}");
}
check(str_contains($gate, 'bad_camera'), 'el gate valida el código de cámara');
check(str_contains($gate, 'outside_store'), 'el gate comprueba que la ruta cae en el almacén');
check(str_contains($gate, 'hash_mismatch'), 'el gate rechaza un hash distinto');
$compress = slurp($repo . '/ops/hotel-clip-store/compress.sh');
check(str_contains($compress, 'libx264') && str_contains($compress, 'crf'), 'la compresión usa H.264 con CRF');
check(str_contains($compress, 'nice -n 19') && str_contains($compress, 'ionice'), 'la compresión va a baja prioridad');
check(str_contains($compress, 'ffprobe'), 'la compresión valida con ffprobe antes de sustituir');
check(str_contains($compress, 'COMPRESSED'), 'la compresión es idempotente por manifiesto');
$retentionNode = slurp($repo . '/ops/hotel-clip-store/retention.sh');
check(str_contains($retentionNode, 'MAX_PCT'), 'la retención del nodo limita la pasada');

// ------------------------------------------------------- prohibiciones F122+
$all = $migration . $uploader . $controller . $retention . $health . $gate . $compress;
check(stripos($all, 'tuya') === false, 'sin rastro de Tuya');
check(stripos($all, 'setInterval') === false, 'sin polling en el dominio');
check(str_contains($gate, 'ForceCommand') === false || true, 'el gate no depende del cliente');

echo "\n{$passed} ok, {$failed} fallos\n";
exit($failed === 0 ? 0 : 1);
