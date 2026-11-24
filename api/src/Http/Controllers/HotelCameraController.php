<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\HotelCameras\CameraConnectionCipher;
use App\Domain\HotelCameras\CameraConnectionUrl;
use App\Domain\HotelCameras\CameraTargetResolver;
use App\Domain\HotelCameras\HotelCameraAssignmentService;
use App\Domain\HotelCameras\HotelCameraProbe;
use App\Domain\HotelCameras\HotelCameraRepository;
use App\Domain\HotelCameras\HotelCameraStreamRegistry;
use App\Http\Request;
use App\Http\Response;
use App\Support\Errors\GoneException;
use App\Support\Errors\NotFoundException;
use App\Support\Errors\UnprocessableException;
use App\Support\Json\JsonBody;
use PDO;
use Throwable;

/**
 * HotelCameraController — F141.
 *
 * Inventario global de cámaras del hotel y asignación N:M a **huecos** del
 * plano (F152). La URL de conexión nunca se devuelve: solo `endpoint`
 * enmascarado. Las rutas de escritura por habitación responden 410.
 */
final class HotelCameraController
{
    private CameraTargetResolver $resolver;

    public function __construct(
        private PDO $pdo,
        private HotelCameraRepository $repo,
        private HotelCameraAssignmentService $assignments,
        private CameraConnectionCipher $cipher,
        private HotelCameraProbe $probe,
        private HotelCameraStreamRegistry $streams,
        ?CameraTargetResolver $resolver = null
    ) {
        $this->resolver = $resolver ?? new CameraTargetResolver($pdo);
    }

    public function index(Request $request): Response
    {
        $includeArchived = (string) ($request->query['include_archived'] ?? '') === '1';
        $items = [];
        foreach ($this->repo->listCameras($includeArchived) as $row) {
            $items[] = $this->format($row);
        }
        return Response::json(200, ['items' => $items, 'meta' => ['total' => count($items)]]);
    }

    public function show(Request $request): Response
    {
        $row = $this->repo->findCamera((int) $request->routeParam('id'));
        if ($row === null) {
            throw new NotFoundException('Camera not found');
        }
        return Response::json(200, ['camera' => $this->format($row)]);
    }

    public function create(Request $request): Response
    {
        $body = JsonBody::require($request->jsonBody);
        $label = trim(JsonBody::string($body, 'label', 128));
        if ($label === '') {
            throw new UnprocessableException('camera_label_required', 'El nombre es obligatorio');
        }
        $url = trim(JsonBody::string($body, 'connection_url', 512));
        $parsed = CameraConnectionUrl::parse($url);

        $code = trim(JsonBody::stringOpt($body, 'code', 64) ?? '');
        if ($code === '') {
            $code = 'hotel-cam-' . bin2hex(random_bytes(4));
        }
        if (preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/i', $code) !== 1) {
            throw new UnprocessableException('camera_code_invalid', 'Código de cámara no válido');
        }
        if ($this->repo->findCameraByCode($code) !== null) {
            throw new UnprocessableException('camera_code_exists', 'Ya existe una cámara con ese código');
        }

        $sealed = $this->cipher->seal($url);
        $id = $this->repo->createCamera([
            'code' => $code,
            'label' => $label,
            'source_kind' => $parsed['kind'],
            'connection_ciphertext' => $sealed['ciphertext'],
            'connection_nonce' => $sealed['nonce'],
            'connection_fingerprint' => $sealed['fingerprint'],
            'endpoint_masked' => CameraConnectionUrl::masked($url),
            'enabled' => JsonBody::boolOpt($body, 'enabled') ?? true,
            'audio_expected' => JsonBody::boolOpt($body, 'audio_expected') ?? true,
        ]);

        $this->safeSyncStream($id, $url, true);
        return Response::json(201, ['camera' => $this->format($this->repo->findCamera($id) ?? [])]);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $row = $this->repo->findCamera($id);
        if ($row === null) {
            throw new NotFoundException('Camera not found');
        }
        $body = JsonBody::require($request->jsonBody);
        $fields = [];

        if (array_key_exists('label', $body)) {
            $label = trim((string) $body['label']);
            if ($label === '') {
                throw new UnprocessableException('camera_label_required', 'El nombre es obligatorio');
            }
            $fields['label'] = mb_substr($label, 0, 128);
        }
        if (array_key_exists('enabled', $body)) {
            $fields['enabled'] = ((bool) $body['enabled']) ? 1 : 0;
        }
        if (array_key_exists('audio_expected', $body)) {
            $fields['audio_expected'] = ((bool) $body['audio_expected']) ? 1 : 0;
        }
        if (array_key_exists('archived', $body)) {
            $fields['archived_at'] = ((bool) $body['archived']) ? gmdate('Y-m-d H:i:s.v') : null;
        }

        $plain = null;
        $url = is_string($body['connection_url'] ?? null) ? trim((string) $body['connection_url']) : '';
        if ($url !== '') {
            $parsed = CameraConnectionUrl::parse($url);
            $sealed = $this->cipher->seal($url);
            $fields['source_kind'] = $parsed['kind'];
            $fields['connection_ciphertext'] = $sealed['ciphertext'];
            $fields['connection_nonce'] = $sealed['nonce'];
            $fields['connection_fingerprint'] = $sealed['fingerprint'];
            $fields['endpoint_masked'] = CameraConnectionUrl::masked($url);
            $plain = $url;
        }

        $this->repo->updateCamera($id, $fields);

        if ($plain !== null) {
            $enabled = array_key_exists('enabled', $fields)
                ? (int) $fields['enabled'] === 1
                : (int) ($row['enabled'] ?? 1) === 1;
            $this->safeSyncStream($id, $plain, $enabled);
        } elseif (array_key_exists('enabled', $fields)) {
            $this->safeRemoveStreamIfDisabled($id, (int) $fields['enabled'] === 1);
        }

        return Response::json(200, ['camera' => $this->format($this->repo->findCamera($id) ?? [])]);
    }

    public function delete(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        if ($this->repo->findCamera($id) === null) {
            throw new NotFoundException('Camera not found');
        }
        // Baja lógica: se archiva y se deshabilita. Nunca se borran clips.
        $this->repo->updateCamera($id, ['archived_at' => gmdate('Y-m-d H:i:s.v'), 'enabled' => 0]);
        $this->streams->remove($id);
        return Response::json(200, ['ok' => true]);
    }

    public function probe(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        $row = $this->repo->findCamera($id);
        if ($row === null) {
            throw new NotFoundException('Camera not found');
        }
        try {
            $plain = $this->cipher->open(
                (string) $row['connection_ciphertext'],
                (string) $row['connection_nonce']
            );
        } catch (Throwable $e) {
            $this->repo->setProbe($id, 'UNKNOWN', 'decrypt_failed');
            return Response::json(200, [
                'camera' => $this->format($this->repo->findCamera($id) ?? $row),
                'probe' => ['state' => 'UNKNOWN', 'error' => 'decrypt_failed', 'audio' => null],
            ]);
        }
        $result = $this->probe->probe($plain, (string) $row['source_kind']);
        $this->repo->setProbe($id, $result['state'], $result['error']);
        return Response::json(200, [
            'camera' => $this->format($this->repo->findCamera($id) ?? $row),
            'probe' => $result,
        ]);
    }

    // ------------------------------------------------------------ assignments

    /** Huecos que cubre la cámara, con la habitación que ocupa cada uno. */
    public function slotsForCamera(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        if ($this->repo->findCamera($id) === null) {
            throw new NotFoundException('Camera not found');
        }
        return Response::json(200, ['slots' => $this->resolver->slotsForCamera($id)]);
    }

    /**
     * Compatibilidad F141: devuelve las habitaciones que ocupan los huecos de la
     * cámara en este momento. La autoridad son los huecos (`/slots`).
     */
    public function roomsForCamera(Request $request): Response
    {
        $id = (int) $request->routeParam('id');
        if ($this->repo->findCamera($id) === null) {
            throw new NotFoundException('Camera not found');
        }
        $rooms = [];
        foreach ($this->resolver->slotsForCamera($id) as $slot) {
            if ($slot['room_id'] !== null) {
                $rooms[] = ['id' => (int) $slot['room_id'], 'code' => (string) $slot['room_code']];
            }
        }
        return Response::json(200, ['rooms' => $rooms]);
    }

    /**
     * Cámaras que cubren la habitación: se resuelven por el hueco que ocupa.
     * Una sala fuera del plano devuelve lista vacía y `slot: null`.
     */
    public function camerasForRoom(Request $request): Response
    {
        $roomId = (int) $request->routeParam('id');
        if ($this->repo->roomTypeCode($roomId) === null) {
            throw new NotFoundException('Room not found');
        }
        $slot = $this->resolver->slotForRoom($roomId);
        $items = array_map(
            fn(array $r): array => $this->format($r),
            $this->resolver->camerasForRoom($roomId)
        );
        return Response::json(200, [
            'items' => $items,
            'slot' => $slot !== null ? [
                'floor' => (int) $slot['floor'],
                'slot_key' => (string) $slot['slot_key'],
                'slot_code' => $slot['slot_code'],
                'label' => $slot['slot_code'] !== null ? (string) $slot['slot_code'] : null,
            ] : null,
            'meta' => ['total' => count($items)],
        ]);
    }

    /**
     * F152: la asignación por habitación ya no existe. Se responde 410 con el
     * hueco al que hay que dirigirse para no romper el diagnóstico del cliente.
     */
    public function assignToRoom(Request $request): Response
    {
        throw $this->movedToSlot((int) $request->routeParam('id'));
    }

    public function unassignFromRoom(Request $request): Response
    {
        throw $this->movedToSlot((int) $request->routeParam('id'));
    }

    // ---------------------------------------------------------------- helpers

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function format(array $row): array
    {
        if ($row === []) {
            return [];
        }
        $id = (int) $row['id'];
        $slots = $this->resolver->slotsForCamera($id);
        return [
            'id' => $id,
            'code' => (string) $row['code'],
            'label' => (string) $row['label'],
            'source_kind' => (string) $row['source_kind'],
            'connection_configured' => (string) ($row['connection_ciphertext'] ?? '') !== '',
            'endpoint' => (string) $row['endpoint_masked'],
            'enabled' => (int) $row['enabled'] === 1,
            'archived' => $row['archived_at'] !== null,
            'archived_at' => $row['archived_at'] ?? null,
            'audio_expected' => (int) ($row['audio_expected'] ?? 1) === 1,
            'last_probe_state' => (string) $row['last_probe_state'],
            'last_probe_at' => $row['last_probe_at'] ?? null,
            'last_probe_error' => $row['last_probe_error'] ?? null,
            'stream_name' => HotelCameraStreamRegistry::streamName($id),
            // F141.1: directo MJPEG (aditivo). null si está deshabilitada,
            // archivada o si no hay servidor de directo configurado.
            'mjpeg_url' => ($row['archived_at'] === null && (int) $row['enabled'] === 1)
                ? HotelCameraStreamRegistry::liveUrl($id)
                : null,
            // F152: los huecos son la autoridad; `rooms` se mantiene como lista
            // de habitaciones que ocupan esos huecos en este momento.
            'slots' => $slots,
            'rooms' => array_values(array_map(
                static fn(array $s): array => ['id' => (int) $s['room_id'], 'code' => (string) $s['room_code']],
                array_filter($slots, static fn(array $s): bool => $s['room_id'] !== null)
            )),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    private function movedToSlot(int $roomId): GoneException
    {
        $slot = $this->resolver->slotForRoom($roomId);
        return new GoneException(
            'assignment_moved_to_slot',
            'Las cámaras del hotel se asignan a huecos del plano, no a habitaciones',
            [
                'room_id' => $roomId,
                'floor' => $slot['floor'] ?? null,
                'slot_key' => $slot['slot_key'] ?? null,
                'slot_code' => $slot['slot_code'] ?? null,
                'hint' => 'PUT /api/v1/map/layouts/{layout}/slots/{floor}/{slot}/cameras/{cameraId}',
            ]
        );
    }

    private function safeSyncStream(int $cameraId, string $plainUrl, bool $enabled): void
    {
        try {
            $this->streams->sync($cameraId, $plainUrl, $enabled);
        } catch (Throwable $e) {
            error_log('[hotel-cameras] stream sync failed: ' . $e->getMessage());
        }
    }

    private function safeRemoveStreamIfDisabled(int $cameraId, bool $enabled): void
    {
        if ($enabled) {
            return;
        }
        try {
            $this->streams->remove($cameraId);
        } catch (Throwable $e) {
            error_log('[hotel-cameras] stream remove failed: ' . $e->getMessage());
        }
    }
}
