<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\HotelCameras\HotelCameraRepository;
use App\Domain\HotelCameras\HotelClipRange;
use App\Domain\HotelCameras\HotelClipStore;
use App\Domain\HotelCameras\HotelClipStoreFactory;
use App\Http\Request;
use App\Http\Response;
use App\Support\Errors\NotFoundException;
use PDO;

/**
 * HotelCameraRecordingController — F141.
 *
 * Eventos y clips del hotel. Sirve el MP4 con soporte de Range (necesario para
 * buscar dentro del vídeo) y el póster. El borrado manual está disponible; los
 * clips caducados se purgan con `bin/video-retention.php`.
 *
 * F193: el clip puede vivir en el almacén remoto (`mail`). Si el fichero local
 * no existe, se sirve por el gate con la misma semántica de Range. El navegador
 * nunca habla con el nodo.
 */
final class HotelCameraRecordingController
{
    private string $storageRoot;
    private ?HotelClipStore $store;

    public function __construct(
        private PDO $pdo,
        private HotelCameraRepository $repo,
        ?string $storageRoot = null,
        ?HotelClipStore $store = null
    ) {
        $this->storageRoot = $storageRoot ?? (dirname(__DIR__, 3) . '/data/hotel-cameras');
        $this->store = $store;
    }

    public function events(Request $request): Response
    {
        $roomId = (int) $request->routeParam('id');
        if ($this->repo->roomTypeCode($roomId) === null) {
            throw new NotFoundException('Room not found');
        }
        $limit = (int) ($request->query['limit'] ?? 50);
        $offset = (int) ($request->query['offset'] ?? 0);
        $items = [];
        foreach ($this->repo->listEvents($roomId, $limit, $offset) as $event) {
            $items[] = $this->formatEvent($event);
        }
        return Response::json(200, ['items' => $items, 'meta' => ['total' => count($items)]]);
    }

    public function clips(Request $request): Response
    {
        $roomId = (int) $request->routeParam('id');
        $limit = (int) ($request->query['limit'] ?? 100);
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT cl.*, c.label AS camera_label, c.endpoint_masked, e.room_id, e.event_type, e.event_status, e.occurred_at
               FROM hotel_camera_event_targets t
               JOIN hotel_camera_events e ON e.id = t.event_id
               JOIN hotel_camera_clips cl ON cl.id = t.clip_id
               JOIN hotel_cameras c ON c.id = cl.camera_id
              WHERE e.room_id = :rid
              ORDER BY e.occurred_at DESC, cl.id ASC
              LIMIT :lim"
        );
        $stmt->bindValue(':rid', $roomId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $items = array_map(fn(array $r): array => $this->formatClip($r), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        return Response::json(200, ['items' => $items, 'meta' => ['total' => count($items)]]);
    }

    public function showClip(Request $request): Response
    {
        $clip = $this->repo->findClip((int) $request->routeParam('id'));
        if ($clip === null) {
            throw new NotFoundException('Clip not found');
        }
        return Response::json(200, ['clip' => $this->formatClip($clip)]);
    }

    public function video(Request $request): Response
    {
        $clip = $this->repo->findClip((int) $request->routeParam('id'));
        if ($clip === null) {
            return Response::json(404, ['error' => 'not_found']);
        }
        if ((string) $clip['status'] === 'DELETED') {
            return Response::json(410, ['error' => 'gone']);
        }
        if ((string) $clip['status'] !== 'SAVED') {
            return Response::json(404, ['error' => 'not_found']);
        }

        // F193: mientras exista el fichero local se sirve desde aquí (modo local,
        // modo shadow y subidas pendientes). Es la ruta más rápida y no depende
        // del nodo.
        $abs = $this->resolveSafe((string) ($clip['file_path'] ?? ''));
        if ($abs !== null && is_file($abs)) {
            return $this->streamFile($abs, 'video/mp4');
        }

        $state = (string) ($clip['storage_state'] ?? 'LOCAL');
        if (in_array($state, ['REMOTE', 'COMPRESSED'], true)) {
            return $this->streamRemote($clip);
        }

        return Response::json(404, ['error' => 'not_found']);
    }

    public function poster(Request $request): Response
    {
        $clip = $this->repo->findClip((int) $request->routeParam('id'));
        if ($clip === null) {
            return Response::json(404, ['error' => 'not_found']);
        }
        $abs = $this->resolveSafe((string) ($clip['poster_path'] ?? ''));
        if ($abs === null || !is_file($abs)) {
            return Response::json(404, ['error' => 'not_found']);
        }
        return $this->streamFile($abs, 'image/jpeg');
    }

    /** Borrado manual: fichero + póster + fila marcada DELETED (auditoría). */
    public function destroyClip(Request $request): Response
    {
        $clip = $this->repo->findClip((int) $request->routeParam('id'));
        if ($clip === null) {
            throw new NotFoundException('Clip not found');
        }
        if ((string) $clip['status'] === 'RECORDING' || (string) $clip['status'] === 'PENDING') {
            return Response::json(409, ['error' => 'clip_in_progress']);
        }
        foreach (['file_path', 'poster_path'] as $col) {
            $abs = $this->resolveSafe((string) ($clip[$col] ?? ''));
            if ($abs !== null && is_file($abs)) {
                @unlink($abs);
            }
        }
        // F193: si el clip vive en el almacén, se borra también allí. Un fallo
        // del nodo no impide marcar la fila: la retención lo barrerá después.
        $state = (string) ($clip['storage_state'] ?? 'LOCAL');
        if (in_array($state, ['REMOTE', 'COMPRESSED', 'UPLOAD_FAILED'], true)) {
            $this->store()->delete($clip);
        }
        $this->repo->markClipDeleted((int) $clip['id']);
        return Response::json(200, ['ok' => true]);
    }

    // ---------------------------------------------------------------- helpers

    /** @param array<string,mixed> $event @return array<string,mixed> */
    private function formatEvent(array $event): array
    {
        $id = (int) $event['id'];
        $clips = array_map(
            fn(array $c): array => $this->formatClip($c),
            $this->repo->clipsForEvent($id)
        );
        return [
            'id' => $id,
            'room_id' => (int) $event['room_id'],
            'event_type' => (string) $event['event_type'],
            'event_status' => (string) $event['event_status'],
            'trigger' => (string) $event['trigger'],
            'credential_type' => $event['credential_type'],
            'occurred_at' => (string) $event['occurred_at'],
            'resolved_at' => $event['resolved_at'],
            'clips' => $clips,
        ];
    }

    /** @param array<string,mixed> $clip @return array<string,mixed> */
    private function formatClip(array $clip): array
    {
        $id = (int) $clip['id'];
        $status = (string) $clip['status'];
        $playable = $status === 'SAVED';
        return [
            'id' => $id,
            'camera_id' => (int) $clip['camera_id'],
            'camera_label' => $clip['camera_label'] ?? null,
            'status' => $status,
            'requested_at' => $clip['requested_at'] ?? null,
            'started_at' => $clip['started_at'] ?? null,
            'stopped_at' => $clip['stopped_at'] ?? null,
            'duration_s' => $clip['duration_s'] !== null ? (int) $clip['duration_s'] : null,
            'size_bytes' => $clip['size_bytes'] !== null ? (int) $clip['size_bytes'] : null,
            'audio_present' => $clip['audio_present'] === null ? null : (int) $clip['audio_present'] === 1,
            'error' => $clip['error'] ?? null,
            'event_type' => $clip['event_type'] ?? null,
            'event_status' => $clip['event_status'] ?? null,
            'occurred_at' => $clip['occurred_at'] ?? null,
            'video_url' => $playable ? '/api/v1/hotel-camera-clips/' . $id . '/video' : null,
            'poster_url' => $playable && !empty($clip['poster_path'])
                ? '/api/v1/hotel-camera-clips/' . $id . '/poster'
                : null,
            // F193: dónde vive el clip (aditivo; los clientes actuales lo ignoran).
            'storage' => [
                'state' => (string) ($clip['storage_state'] ?? 'LOCAL'),
                'node' => $clip['remote_node'] ?? null,
                'remote' => in_array((string) ($clip['storage_state'] ?? ''), ['REMOTE', 'COMPRESSED'], true),
                'bytes_original' => isset($clip['bytes_original']) ? (int) $clip['bytes_original'] : null,
                'bytes_final' => isset($clip['bytes_final']) ? (int) $clip['bytes_final'] : null,
                'compressed' => (string) ($clip['storage_state'] ?? '') === 'COMPRESSED',
            ],
        ];
    }

    private function store(): HotelClipStore
    {
        return $this->store ??= HotelClipStoreFactory::make(dirname(__DIR__, 3));
    }

    /**
     * Sirve un clip que vive en el almacén remoto con la misma semántica que un
     * fichero local: `Range`, `ETag`, `206`, `304` y `416`.
     *
     * @param array<string,mixed> $clip
     */
    private function streamRemote(array $clip): Response
    {
        $store = $this->store();
        $meta = $store->stat($clip);
        if ($meta === null) {
            // El nodo no contesta o el fichero no está: nunca un 404 falso,
            // porque el clip existe en la base y el fallo es del almacén.
            return new Response(503, [
                'Retry-After' => '10',
                'Cache-Control' => 'no-store',
            ], json_encode(['error' => 'storage_unavailable'], JSON_UNESCAPED_SLASHES) ?: '');
        }

        $size = (int) $meta['bytes'];
        $etag = '"' . $meta['sha256'] . '"';
        $headers = [
            'Content-Type' => 'video/mp4',
            'Accept-Ranges' => 'bytes',
            'ETag' => $etag,
            'Cache-Control' => 'private, max-age=3600',
        ];

        if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
            return new Response(304, $headers, '');
        }

        $range = HotelClipRange::parse($_SERVER['HTTP_RANGE'] ?? null, $size);
        if (($range['type'] ?? 'none') === 'invalid') {
            return new Response(416, $headers + ['Content-Range' => "bytes */{$size}"], '');
        }
        if (($range['type'] ?? 'none') === 'range') {
            $start = (int) $range['start'];
            $end = (int) $range['end'];
            $length = (int) $range['length'];
            $body = $store->readRange($clip, $start, $length);
            if ($body === null) {
                return new Response(503, [
                    'Retry-After' => '10',
                    'Cache-Control' => 'no-store',
                ], json_encode(['error' => 'storage_unavailable'], JSON_UNESCAPED_SLASHES) ?: '');
            }
            return new Response(206, $headers + [
                'Content-Range' => "bytes {$start}-{$end}/{$size}",
                'Content-Length' => (string) $length,
            ], $body);
        }

        $body = $store->readRange($clip, 0, $size);
        if ($body === null) {
            return new Response(503, [
                'Retry-After' => '10',
                'Cache-Control' => 'no-store',
            ], json_encode(['error' => 'storage_unavailable'], JSON_UNESCAPED_SLASHES) ?: '');
        }
        return new Response(200, $headers + ['Content-Length' => (string) $size], $body);
    }

    private function resolveSafe(string $rel): ?string
    {
        if ($rel === '') {
            return null;
        }
        $api = dirname(__DIR__, 3);
        $abs = $rel[0] === '/' ? $rel : $api . '/' . $rel;
        $real = realpath($abs);
        $root = realpath($this->storageRoot);
        if ($real === false || $root === false || strpos($real, $root) !== 0) {
            return null;
        }
        return $real;
    }

    private function streamFile(string $file, string $mime): Response
    {
        $size = filesize($file);
        if ($size === false) {
            return Response::json(500, ['error' => 'file_error']);
        }
        $etag = '"' . md5($file . $size . (string) filemtime($file)) . '"';
        $headers = [
            'Content-Type' => $mime,
            'Accept-Ranges' => 'bytes',
            'ETag' => $etag,
            'Cache-Control' => 'private, max-age=3600',
        ];
        if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
            return new Response(304, $headers, '');
        }
        $range = HotelClipRange::parse($_SERVER['HTTP_RANGE'] ?? null, $size);
        if (($range['type'] ?? 'none') === 'invalid') {
            return new Response(416, $headers + ['Content-Range' => "bytes */{$size}"], '');
        }
        if (($range['type'] ?? 'none') === 'range') {
            $start = (int) $range['start'];
            $end = (int) $range['end'];
            $length = (int) $range['length'];
            $fp = fopen($file, 'rb');
            if ($fp === false) {
                return Response::json(500, ['error' => 'file_error']);
            }
            fseek($fp, $start);
            $body = '';
            $remaining = $length;
            while ($remaining > 0 && !feof($fp)) {
                $chunk = fread($fp, min(262144, $remaining));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $body .= $chunk;
                $remaining -= strlen($chunk);
            }
            fclose($fp);
            return new Response(206, $headers + [
                'Content-Range' => "bytes {$start}-{$end}/{$size}",
                'Content-Length' => (string) $length,
            ], $body);
        }
        return new Response(200, $headers + ['Content-Length' => (string) $size], (string) @file_get_contents($file));
    }
}
