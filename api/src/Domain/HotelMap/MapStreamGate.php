<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

/**
 * MapStreamGate — F149 / RF-585.
 *
 * Limita cuántas conexiones SSE del plano pueden estar abiertas a la vez.
 * Cada SSE ocupa un worker del servidor PHP integrado (16 en total) y el
 * dashboard, Radar Studio y el almacén comparten ese pool (incidente F46).
 *
 * Implementación por ficheros con `flock`: un slot por stream (`slot-<n>.json`
 * con pid y caducidad). Un slot caducado se reutiliza.
 */
final class MapStreamGate
{
    public const DEFAULT_MAX = 3;
    public const TTL_SECONDS = 90;

    private string $dir;
    private int $max;
    private int $now;

    public function __construct(string $dir, ?int $max = null, ?int $now = null)
    {
        $this->dir = rtrim($dir, '/');
        $this->max = max(1, $max ?? self::DEFAULT_MAX);
        $this->now = $now ?? time();
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
    }

    /**
     * Reserva un slot. Devuelve el número de slot o null si no hay libres.
     */
    public function acquire(): ?int
    {
        for ($i = 1; $i <= $this->max; $i++) {
            $file = $this->path($i);
            $handle = @fopen($file, 'c+');
            if ($handle === false) {
                continue;
            }
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                fclose($handle);
                continue;
            }
            $raw = stream_get_contents($handle);
            $current = json_decode((string) $raw, true);
            $expiresAt = is_array($current) ? (int) ($current['expires_at'] ?? 0) : 0;
            // Un slot con proceso muerto se libera al instante: el servidor PHP
            // built-in no detecta la desconexión del cliente y el worker puede
            // tardar hasta `max_lifetime` en terminar (F46).
            $alive = is_array($current) && self::processAlive((int) ($current['pid'] ?? 0));
            if (is_array($current) && $expiresAt > $this->now && $alive) {
                // Slot ocupado por otro stream vivo.
                flock($handle, LOCK_UN);
                fclose($handle);
                continue;
            }
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode([
                'pid' => getmypid(),
                'started_at' => $this->now,
                'expires_at' => $this->now + self::TTL_SECONDS,
            ], JSON_UNESCAPED_SLASHES));
            fflush($handle);
            flock($handle, LOCK_UN);
            fclose($handle);
            return $i;
        }
        return null;
    }

    /** Renueva el slot (late heartbeat del stream). */
    public function renew(int $slot): void
    {
        $this->write($slot, [
            'pid' => getmypid(),
            'started_at' => $this->now,
            'expires_at' => $this->now + self::TTL_SECONDS,
        ]);
    }

    /** Libera el slot al cerrar el stream. */
    public function release(int $slot): void
    {
        $file = $this->path($slot);
        $handle = @fopen($file, 'c+');
        if ($handle === false) {
            return;
        }
        if (flock($handle, LOCK_EX)) {
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, '');
            fflush($handle);
            flock($handle, LOCK_UN);
        }
        fclose($handle);
    }

    /** Número de streams activos ahora mismo. */
    public function active(): int
    {
        $n = 0;
        for ($i = 1; $i <= $this->max; $i++) {
            $raw = @file_get_contents($this->path($i));
            $current = json_decode((string) $raw, true);
            if (is_array($current)
                && (int) ($current['expires_at'] ?? 0) > $this->now
                && self::processAlive((int) ($current['pid'] ?? 0))) {
                $n++;
            }
        }
        return $n;
    }

    public function max(): int
    {
        return $this->max;
    }

    /** @param array<string,mixed> $data */
    private function write(int $slot, array $data): void
    {
        $handle = @fopen($this->path($slot), 'c+');
        if ($handle === false) {
            return;
        }
        if (flock($handle, LOCK_EX)) {
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($data, JSON_UNESCAPED_SLASHES));
            fflush($handle);
            flock($handle, LOCK_UN);
        }
        fclose($handle);
    }

    /** ¿Sigue vivo el proceso que abrió el stream? (Linux: /proc). */
    private static function processAlive(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0) === true;
        }
        return is_dir('/proc/' . $pid);
    }

    private function path(int $slot): string
    {
        return $this->dir . '/slot-' . $slot . '.json';
    }
}
