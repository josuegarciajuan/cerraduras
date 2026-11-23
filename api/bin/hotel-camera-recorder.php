#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * hotel-camera-recorder.php — F141: grabador de cámaras del hotel.
 *
 * Responsabilidades:
 *   1. Convertir los targets PENDING de hotel_camera_event_targets en clips,
 *      reutilizando y ampliando el clip activo de cada cámara (coalescencia).
 *   2. Arrancar un ffmpeg por cámara como máximo, con vídeo H.264 y audio AAC
 *      opcional, desde el alias loopback de go2rtc (las credenciales de la
 *      cámara nunca aparecen en la lista de procesos).
 *   3. Parar el clip cuando vence su `stop_after` (último evento + 15 s),
 *      finalizar el MP4 y generar el póster.
 *   4. Reconciliar procesos y ficheros temporales tras un reinicio.
 *
 * Sin retención propia: este worker nunca borra clips guardados. La retención
 * la aplica `bin/video-retention.php` (24 h, timer horario).
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\HotelCameras\CameraConnectionCipher;
use App\Domain\HotelCameras\HotelCameraRepository;
use App\Domain\HotelCameras\HotelCameraStreamRegistry;
use App\Domain\Warehouse\Go2rtcClient;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

const TICK_US = 300_000;
const STOP_TIMEOUT = 10;

$storageRoot = dirname(__DIR__) . '/data/hotel-cameras';
$ffmpeg = (string) (Config::get('HOTEL_CAMERA_FFMPEG', 'ffmpeg') ?? 'ffmpeg');
$ffprobe = (string) (Config::get('HOTEL_CAMERA_FFPROBE', 'ffprobe') ?? 'ffprobe');
$maxConcurrent = max(1, min(32, Config::getInt('HOTEL_CAMERA_MAX_CONCURRENT', 4) ?? 4));
$clipSeconds = max(3, min(120, Config::getInt('HOTEL_CAMERA_CLIP_SECONDS', 15) ?? 15));
// El origen puede ser 1080p HEVC; se reescala y limita FPS para que el H.264
// resultante sea ligero de reproducir y de codificar con varias cámaras.
$scale = (string) (Config::get('HOTEL_CAMERA_SCALE', '1280') ?? '1280');
$fps = max(5, min(30, Config::getInt('HOTEL_CAMERA_FPS', 15) ?? 15));

$pdo = PdoFactory::make();
$repo = new HotelCameraRepository($pdo);
$cipher = new CameraConnectionCipher();
$registry = new HotelCameraStreamRegistry(new Go2rtcClient((string) (Config::get('GO2RTC_BASE_URL', '') ?? '')));

/** @var array<int, resource> $procs clip_id → proceso */
$procs = [];
$running = true;

$log = static function (string $msg): void {
    echo '[hotel-camera-recorder] ' . gmdate('Y-m-d H:i:s') . ' ' . $msg . "\n";
};

if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, static function () use (&$running): void { $running = false; });
    pcntl_signal(SIGINT, static function () use (&$running): void { $running = false; });
}

$log('starting (clip=' . $clipSeconds . 's, max=' . $maxConcurrent . ')');

recoverOnStart($pdo, $repo, $log);

while ($running) {
    try {
        $pdo->beginTransaction();

        // 1. Targets PENDING → vínculo con el clip activo o creación de uno nuevo.
        foreach ($repo->pendingTargets(80) as $target) {
            $camera = $repo->findCamera((int) $target['camera_id']);
            if ($camera === null) {
                $repo->failTarget((int) $target['id'], 'camera_missing');
                continue;
            }
            if ((int) $camera['enabled'] !== 1 || $camera['archived_at'] !== null) {
                $repo->failTarget((int) $target['id'], 'camera_disabled');
                continue;
            }

            $eventAtMs = strtotime((string) $target['event_at'] . ' UTC');
            $eventAtMs = $eventAtMs === false ? time() : $eventAtMs;
            $stopAfter = gmdate('Y-m-d H:i:s.v', $eventAtMs + $clipSeconds);

            $clip = $repo->findActiveClipForCamera((int) $camera['id']);
            if ($clip !== null) {
                $repo->extendClip((int) $clip['id'], $stopAfter);
                $clipId = (int) $clip['id'];
            } else {
                $requested = gmdate('Y-m-d H:i:s.v', $eventAtMs);
                $clipId = $repo->createClip((int) $camera['id'], $stopAfter, $requested);
            }
            $repo->linkTarget((int) $target['id'], $clipId);
        }

        // 2. Clips PENDING → arrancar ffmpeg respetando el límite global.
        $busy = [];
        foreach ($repo->recordingClips() as $rec) {
            $busy[(int) $rec['camera_id']] = true;
        }
        foreach ($repo->clipsToStart(20) as $clip) {
            if (count($procs) >= $maxConcurrent) {
                break;
            }
            $cameraId = (int) $clip['camera_id'];
            if (isset($busy[$cameraId])) {
                continue;
            }
            $camera = $repo->findCamera($cameraId);
            if ($camera === null || (int) $camera['enabled'] !== 1 || $camera['archived_at'] !== null) {
                $repo->markClipFailed((int) $clip['id'], 'camera_unavailable');
                continue;
            }
            $result = startClip($pdo, $repo, $cipher, $registry, $log, $ffmpeg, $storageRoot, $clip, $camera, $procs, $scale, $fps);
            if ($result) {
                $busy[$cameraId] = true;
            }
        }

        // 3. Clips vencidos → finalizar.
        foreach ($repo->clipsToStop(50) as $clip) {
            finishClip($pdo, $repo, $log, $ffprobe, $storageRoot, $clip, $procs);
        }

        // 4. Procesos muertos sin stop → FAILED.
        foreach ($repo->recordingClips() as $clip) {
            $id = (int) $clip['id'];
            if (!isset($procs[$id]) && (int) ($clip['pid'] ?? 0) > 0 && !isProcessAlive((int) $clip['pid'])) {
                $repo->markClipFailed($id, 'ffmpeg_exited');
                $log("clip {$id}: ffmpeg exited unexpectedly");
            }
        }

        // 5. Clips gestionados cuyo registro ya no existe (p. ej. borrado manual).
        if ($procs !== []) {
            $live = [];
            foreach ($repo->recordingClips() as $rec) {
                $live[(int) $rec['id']] = true;
            }
            foreach (array_keys($procs) as $id) {
                if (isset($live[$id])) {
                    continue;
                }
                terminateProcess($procs[$id]);
                unset($procs[$id]);
                $log("clip {$id}: abortado (registro eliminado)");
            }
        }

        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $log('tick error: ' . $e->getMessage());
    }

    usleep(TICK_US);
}

// Parada limpia: finaliza los clips en curso.
foreach ($procs as $id => $proc) {
    terminateProcess($proc);
    try {
        $repo->markClipFailed((int) $id, 'shutdown');
    } catch (\Throwable $e) {
        // best-effort
    }
}
$log('stopped');
exit(0);

// ---------------------------------------------------------------------------

/**
 * @param array<string,resource> $procs
 * @param array<string,mixed> $clip
 * @param array<string,mixed> $camera
 */
function startClip(
    \PDO $pdo,
    HotelCameraRepository $repo,
    CameraConnectionCipher $cipher,
    HotelCameraStreamRegistry $registry,
    callable $log,
    string $ffmpeg,
    string $storageRoot,
    array $clip,
    array $camera,
    array &$procs,
    string $scale,
    int $fps
): bool {
    $clipId = (int) $clip['id'];
    $cameraId = (int) $camera['id'];

    $input = HotelCameraStreamRegistry::localInputUrl($cameraId);
    if ($registry->enabled()) {
        try {
            $plain = $cipher->open(
                (string) $camera['connection_ciphertext'],
                (string) $camera['connection_nonce']
            );
            $registry->sync($cameraId, $plain, true);
        } catch (\Throwable $e) {
            $log("clip {$clipId}: stream sync failed (usando alias existente)");
        }
    } else {
        // Sin go2rtc: fallback directo. Se sigue sin registrar la URL.
        try {
            $input = $cipher->open(
                (string) $camera['connection_ciphertext'],
                (string) $camera['connection_nonce']
            );
        } catch (\Throwable $e) {
            $repo->markClipFailed($clipId, 'connection_unavailable');
            $log("clip {$clipId}: no connection");
            return false;
        }
    }

    $dir = $storageRoot . '/' . $cameraId . '/' . gmdate('Ymd');
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        $repo->markClipFailed($clipId, 'mkdir_failed');
        return false;
    }

    $tmp = $dir . '/' . $clipId . '.tmp.mp4';
    $final = $dir . '/' . $clipId . '.mp4';

    $cmd = [
        $ffmpeg,
        '-hide_banner', '-nostdin', '-y',
        '-rtsp_transport', 'tcp',
        '-i', $input,
        '-map', '0:v:0',
        '-map', '0:a:0?',
        '-vf', 'scale=' . $scale . ':-2',
        '-r', (string) $fps,
        '-c:v', 'libx264', '-preset', 'veryfast', '-tune', 'zerolatency',
        '-crf', '26', '-pix_fmt', 'yuv420p', '-g', '50',
        '-c:a', 'aac', '-b:a', '96k', '-ac', '2',
        '-movflags', '+faststart',
        '-f', 'mp4',
        $tmp,
    ];

    $logFile = $dir . '/' . $clipId . '.ffmpeg.log';
    $proc = @proc_open($cmd, [
        0 => ['pipe', 'r'],
        1 => ['file', '/dev/null', 'w'],
        2 => ['file', $logFile, 'w'],
    ], $pipes);
    if (!is_resource($proc)) {
        $repo->markClipFailed($clipId, 'ffmpeg_spawn');
        $log("clip {$clipId}: spawn failed");
        return false;
    }
    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }
    $status = proc_get_status($proc);
    $pid = (int) ($status['pid'] ?? 0);

    $procs[$clipId] = $proc;
    $repo->markClipRecording($clipId, $pid, relativeToApi($tmp), null);
    $repo->extendClipFromStart($clipId, max(3, min(120, Config::getInt('HOTEL_CAMERA_CLIP_SECONDS', 15) ?? 15)));
    $log("clip {$clipId}: recording (camera={$cameraId}, pid={$pid})");
    return true;
}

/**
 * @param array<string,resource> $procs
 * @param array<string,mixed> $clip
 */
function finishClip(
    \PDO $pdo,
    HotelCameraRepository $repo,
    callable $log,
    string $ffprobe,
    string $storageRoot,
    array $clip,
    array &$procs
): void {
    $clipId = (int) $clip['id'];
    $repo->markClipFinalizing($clipId);

    if (isset($procs[$clipId]) && is_resource($procs[$clipId])) {
        $proc = $procs[$clipId];
        @proc_terminate($proc, 2);
        $deadline = time() + STOP_TIMEOUT;
        while (time() < $deadline) {
            $st = proc_get_status($proc);
            if (!$st['running']) {
                break;
            }
            usleep(100_000);
        }
        $st = proc_get_status($proc);
        if (($st['running'] ?? false) === true) {
            @proc_terminate($proc, 9);
        }
        @proc_close($proc);
        unset($procs[$clipId]);
    } elseif ((int) ($clip['pid'] ?? 0) > 0 && isProcessAlive((int) $clip['pid'])) {
        @exec('kill -INT ' . (int) $clip['pid'] . ' 2>/dev/null');
        usleep(500_000);
    }

    $rel = (string) ($clip['file_path'] ?? '');
    $tmpAbs = $rel !== '' ? absoluteFromApi($rel) : null;
    if ($tmpAbs === null || !is_file($tmpAbs)) {
        $repo->markClipFailed($clipId, 'missing_file');
        $log("clip {$clipId}: missing tmp file");
        return;
    }

    $finalAbs = preg_replace('/\.tmp\.mp4$/', '.mp4', $tmpAbs) ?? $tmpAbs;
    if (!@rename($tmpAbs, $finalAbs)) {
        $repo->markClipFailed($clipId, 'rename_failed');
        return;
    }
    $size = @filesize($finalAbs) ?: 0;
    if ($size <= 0) {
        @unlink($finalAbs);
        $repo->markClipFailed($clipId, 'empty_file');
        return;
    }

    $posterAbs = preg_replace('/\.mp4$/', '.poster.jpg', $finalAbs) ?? '';
    $posterRel = null;
    if ($posterAbs !== '' && makePoster($ffprobe, $finalAbs, $posterAbs)) {
        $posterRel = relativeToApi($posterAbs);
    }

    $audio = hasAudio($ffprobe, $finalAbs);
    $duration = mediaDurationSeconds($ffprobe, $finalAbs) ?? durationSeconds($pdo, $clipId);

    $repo->markClipSaved($clipId, [
        'duration_s' => $duration,
        'file_path' => relativeToApi($finalAbs),
        'poster_path' => $posterRel,
        'size_bytes' => $size,
        'audio_present' => $audio,
    ]);
    $log("clip {$clipId}: saved ({$size} bytes, audio=" . ($audio ? '1' : '0') . ')');
}

function recoverOnStart(\PDO $pdo, HotelCameraRepository $repo, callable $log): void
{
    foreach ($repo->recordingClipsForRecovery() as $clip) {
        $id = (int) $clip['id'];
        $pid = (int) ($clip['pid'] ?? 0);
        if ($pid > 0 && isProcessAlive($pid)) {
            @exec('kill -INT ' . $pid . ' 2>/dev/null');
            usleep(500_000);
        }
        $rel = (string) ($clip['file_path'] ?? '');
        $abs = $rel !== '' ? absoluteFromApi($rel) : null;
        if ($abs !== null && is_file($abs)) {
            $final = preg_replace('/\.tmp\.mp4$/', '.mp4', $abs) ?? $abs;
            if (@rename($abs, $final)) {
                $repo->markClipSaved($id, [
                    'duration_s' => durationSeconds($pdo, $id),
                    'file_path' => relativeToApi($final),
                    'poster_path' => null,
                    'size_bytes' => @filesize($final) ?: 0,
                ]);
                $log("clip {$id}: recuperado tras reinicio");
                continue;
            }
        }
        $repo->markClipFailed($id, 'interrupted');
        $log("clip {$id}: interrumpido");
    }
}

function makePoster(string $ffprobe, string $video, string $poster): bool
{
    $ffmpegBin = (string) (Config::get('HOTEL_CAMERA_FFMPEG', 'ffmpeg') ?? 'ffmpeg');
    $proc = @proc_open([
        $ffmpegBin, '-hide_banner', '-nostdin', '-y', '-i', $video,
        '-frames:v', '1', '-q:v', '3', $poster,
    ], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    if (!is_resource($proc)) {
        return false;
    }
    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }
    $deadline = time() + STOP_TIMEOUT;
    while (time() < $deadline) {
        if (!proc_get_status($proc)['running']) {
            break;
        }
        usleep(100_000);
    }
    proc_close($proc);
    return is_file($poster);
}

function hasAudio(string $ffprobe, string $file): bool
{
    $proc = @proc_open([
        $ffprobe, '-v', 'error', '-select_streams', 'a',
        '-show_entries', 'stream=codec_type', '-of', 'csv=p=0', $file,
    ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    if (!is_resource($proc)) {
        return false;
    }
    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }
    $out = '';
    if (isset($pipes[1]) && is_resource($pipes[1])) {
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
    }
    proc_close($proc);
    return trim($out) !== '';
}

function durationSeconds(\PDO $pdo, int $clipId): int
{
    $stmt = $pdo->prepare(
        'SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, started_at, UTC_TIMESTAMP(3)))
           FROM hotel_camera_clips WHERE id = :id'
    );
    $stmt->execute([':id' => $clipId]);
    return (int) ($stmt->fetchColumn() ?: 0);
}

/** Duración real del MP4 (segundos redondeados) o null si ffprobe falla. */
function mediaDurationSeconds(string $ffprobe, string $file): ?int
{
    $proc = @proc_open([
        $ffprobe, '-v', 'error', '-show_entries', 'format=duration',
        '-of', 'default=nw=1:nk=1', $file,
    ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    if (!is_resource($proc)) {
        return null;
    }
    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }
    $out = '';
    if (isset($pipes[1]) && is_resource($pipes[1])) {
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
    }
    proc_close($proc);
    $raw = trim($out);
    if ($raw === '' || !is_numeric($raw)) {
        return null;
    }
    return max(0, (int) round((float) $raw));
}

function terminateProcess($proc): void
{
    if (!is_resource($proc)) {
        return;
    }
    @proc_terminate($proc, 2);
    $deadline = time() + 5;
    while (time() < $deadline) {
        $st = proc_get_status($proc);
        if (!$st['running']) {
            break;
        }
        usleep(100_000);
    }
    $st = proc_get_status($proc);
    if (($st['running'] ?? false) === true) {
        @proc_terminate($proc, 9);
    }
    @proc_close($proc);
}

function isProcessAlive(int $pid): bool
{
    if ($pid <= 0) {
        return false;
    }
    return @posix_kill($pid, 0) === true;
}

function relativeToApi(string $abs): string
{
    $api = dirname(__DIR__);
    if (strpos($abs, $api . '/') === 0) {
        return substr($abs, strlen($api) + 1);
    }
    return $abs;
}

function absoluteFromApi(string $rel): ?string
{
    if ($rel === '') {
        return null;
    }
    return $rel[0] === '/' ? $rel : dirname(__DIR__) . '/' . $rel;
}
