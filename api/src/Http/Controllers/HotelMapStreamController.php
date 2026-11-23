<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\HotelMap\MapRoomViewBuilder;
use App\Domain\HotelMap\MapStateService;
use App\Domain\HotelMap\MapStreamGate;
use App\Support\Clock;
use App\Support\Config;
use PDO;

/**
 * HotelMapStreamController — F149 / RF-576, RF-585.
 *
 * GET /api/v1/map/event-stream?layout=viavalentia&floor=2
 *
 * Un **único** SSE por cliente para todas las salas del plano:
 *   - `snapshot` al conectar (o nada si `Last-Event-ID` coincide);
 *   - `rooms` con solo las salas cuyo hash cambió;
 *   - `layout` cuando cambia la revisión;
 *   - `ping` cada 5 s.
 *
 * Vida máxima 60 s (el cliente reconecta). Un `MapStreamGate` limita cuántos
 * streams pueden estar abiertos a la vez; por encima responde 503 y el cliente
 * pasa a polling con ETag.
 */
final class HotelMapStreamController
{
    private const MAX_LIFETIME_S = 25;
    private const PING_S = 5;
    private const FINGERPRINT_US = 750_000;

    private PDO $pdo;
    private MapStateService $service;
    private MapStreamGate $gate;

    public function __construct(PDO $pdo, ?MapStreamGate $gate = null)
    {
        $this->pdo = $pdo;
        $this->service = new MapStateService($pdo, new MapRoomViewBuilder($pdo));
        $max = Config::getInt('MAP_SSE_MAX_STREAMS', MapStreamGate::DEFAULT_MAX) ?? MapStreamGate::DEFAULT_MAX;
        $dir = dirname(__DIR__, 3) . '/run/map-sse';
        $this->gate = $gate ?? new MapStreamGate($dir, $max);
    }

    public function stream(): void
    {
        $layout = (string) ($_GET['layout'] ?? 'viavalentia');
        $floorParam = $_GET['floor'] ?? null;
        $floor = ($floorParam === null || $floorParam === '') ? null : (int) $floorParam;

        $slot = $this->gate->acquire();
        if ($slot === null) {
            http_response_code(503);
            header('Content-Type: application/json; charset=utf-8');
            header('Retry-After: 5');
            echo json_encode([
                'error' => 'map_stream_limit',
                'message' => 'Demasiados planos abiertos; usa consultas periódicas.',
                'max_streams' => $this->gate->max(),
            ], JSON_UNESCAPED_UNICODE);
            exit(0);
        }

        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
        // Sin esto el worker no se entera de que el cliente cerró y el slot del
        // semáforo queda retenido hasta el final de la vida del stream.
        ignore_user_abort(false);
        if (ob_get_level()) {
            ob_end_clean();
        }
        ini_set('output_buffering', '0');
        ini_set('zlib.output_compression', '0');
        if (function_exists('apache_setenv')) {
            apache_setenv('no-gzip', '1');
        }

        echo "retry: 3000\n\n";
        flush();

        $lastEventId = (string) ($_SERVER['HTTP_LAST_EVENT_ID'] ?? '');
        $start = time();
        $lastPing = $start;
        $known = [];
        $lastFingerprint = '';
        $lastRevision = -1;
        $sentSnapshot = false;

        try {
            while (true) {
                $now = time();
                if ($now - $start > self::MAX_LIFETIME_S) {
                    $this->send('close', ['reason' => 'max_lifetime']);
                    break;
                }
                if (connection_aborted()) {
                    break;
                }
                // Latido mínimo: provoca la detección de la desconexión del
                // cliente en el servidor built-in (no hay otro mecanismo).
                echo ": keepalive\n\n";
                flush();
                if (connection_aborted()) {
                    break;
                }

                $fingerprint = $this->service->fingerprint($layout, $floor);
                $revision = $this->revision($layout);

                if (!$sentSnapshot || $fingerprint !== $lastFingerprint) {
                    $lastFingerprint = $fingerprint;
                    $state = $this->service->state($layout, $floor);
                    $etag = $state['etag'];
                    $state = $state['state'];

                    if (!$sentSnapshot) {
                        $sentSnapshot = true;
                        if ($lastEventId === '' || $lastEventId !== $etag) {
                            $this->send('snapshot', $state, $etag);
                        }
                    } else {
                        $changed = [];
                        foreach ($state['rooms'] as $room) {
                            $key = (string) $room['room_id'];
                            if (($known[$key] ?? null) !== $room['hash']) {
                                $changed[] = $room;
                            }
                        }
                        if ($changed !== []) {
                            $this->send('rooms', [
                                'server_ts' => Clock::nowIsoUtcMillis(),
                                'changed' => $changed,
                            ], $etag);
                        }
                    }
                    foreach ($state['rooms'] as $room) {
                        $known[(string) $room['room_id']] = $room['hash'];
                    }

                    if ($revision !== $lastRevision) {
                        $lastRevision = $revision;
                        if ($sentSnapshot) {
                            $this->send('layout', ['revision' => $revision]);
                        }
                    }
                }

                if ($now - $lastPing >= self::PING_S) {
                    $lastPing = $now;
                    $this->send('ping', ['ts' => gmdate('Y-m-d\TH:i:s\Z'), 'streams' => $this->gate->active()]);
                    $this->gate->renew($slot);
                }

                usleep(self::FINGERPRINT_US);
            }
        } finally {
            $this->gate->release($slot);
        }

        exit(0);
    }

    /** @param array<string,mixed> $payload */
    private function send(string $event, array $payload, ?string $id = null): void
    {
        if ($id !== null) {
            echo 'id: ' . $id . "\n";
        }
        echo 'event: ' . $event . "\n";
        echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
        flush();
    }

    private function revision(string $layout): int
    {
        // Sin caché: el editor publica cambios de revisión mientras el stream
        // está abierto y el cliente debe recibir el evento `layout`.
        $stmt = $this->pdo->prepare('SELECT revision FROM map_layouts WHERE code = :c');
        $stmt->execute([':c' => $layout]);
        $rev = $stmt->fetchColumn();
        return $rev === false ? -1 : (int) $rev;
    }
}
