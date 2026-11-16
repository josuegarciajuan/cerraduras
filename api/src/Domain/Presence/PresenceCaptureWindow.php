<?php
declare(strict_types=1);

namespace App\Domain\Presence;

/**
 * PresenceCaptureWindow — F139.
 *
 * Ventana temporal (por sala) en la que se guardan TODAS las tramas del sensor
 * para calibración y pruebas guionizadas. Fuera de ella solo se persisten
 * transiciones (ver PresenceEventIngestPolicy).
 *
 * Estado en ficheros (`api/run/presence-capture/room-<id>.json`), con flock y
 * escritura atómica. Sin BD, sin MQTT y sin temporizadores de fondo.
 */
final class PresenceCaptureWindow
{
    public const DEFAULT_SECONDS = 900;
    public const MAX_SECONDS = 86400;

    public function __construct(private string $baseDir)
    {
    }

    public function enable(int $roomId, int $seconds = self::DEFAULT_SECONDS, string $reason = 'manual'): array
    {
        if ($roomId <= 0) {
            throw new \InvalidArgumentException('room_id inválido');
        }
        $seconds = max(30, min(self::MAX_SECONDS, $seconds));
        $now = time();
        $payload = [
            'room_id' => $roomId,
            'reason' => $reason,
            'started_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $now + $seconds),
            'expires_epoch' => $now + $seconds,
        ];
        $this->write($roomId, $payload);
        return $payload;
    }

    public function disable(int $roomId): void
    {
        $file = $this->path($roomId);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    public function isActive(int $roomId, ?int $now = null): bool
    {
        $state = $this->state($roomId);
        if ($state === null) {
            return false;
        }
        $expires = (int) ($state['expires_epoch'] ?? 0);
        return $expires > ($now ?? time());
    }

    /** @return array<string,mixed>|null */
    public function state(int $roomId): ?array
    {
        $file = $this->path($roomId);
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /** @param array<string,mixed> $payload */
    private function write(int $roomId, array $payload): void
    {
        if (!is_dir($this->baseDir) && !@mkdir($this->baseDir, 0775, true) && !is_dir($this->baseDir)) {
            throw new \RuntimeException('no se pudo crear el directorio de captura');
        }
        $file = $this->path($roomId);
        $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || @file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            throw new \RuntimeException('no se pudo escribir la ventana de captura');
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new \RuntimeException('no se pudo publicar la ventana de captura');
        }
    }

    private function path(int $roomId): string
    {
        return rtrim($this->baseDir, '/') . '/room-' . $roomId . '.json';
    }
}
