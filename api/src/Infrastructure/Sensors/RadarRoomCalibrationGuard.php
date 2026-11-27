<?php
declare(strict_types=1);

namespace App\Infrastructure\Sensors;

use App\Support\Config;
use RuntimeException;

/**
 * RadarRoomCalibrationGuard — F181.1.
 *
 * Garantiza UNA sola calibración activa por habitación, incluso cuando la sala
 * tiene dos radares equivalentes. El estado por radar sigue viviendo en
 * `RadarStudioStore` (fichero por dispositivo); esta guardia es la exclusión
 * mutua entre dispositivos de la MISMA sala.
 *
 * - `acquire()` reclama la calibración para un `device_id` concreto y rechaza
 *   la petición si otro radar de la sala la tiene.
 * - El mismo dispositivo puede renovar su propia reserva tantas veces como
 *   necesite durante la operación.
 * - La reserva caduca sola (`ttl`), así que un operador que cierra el navegador
 *   no bloquea la sala para siempre.
 * - Escritura atómica + `flock`: dos peticiones simultáneas no pueden ganar.
 *
 * No escribe en base de datos y no habla con MQTT.
 */
final class RadarRoomCalibrationGuard
{
    public const DEFAULT_TTL_SECONDS = 900;
    public const SHORT_TTL_SECONDS = 180;

    public function __construct(private string $dir)
    {
    }

    public static function make(): self
    {
        $dir = (string) (Config::get('RADAR_STUDIO_DIR') ?? (dirname(__DIR__, 3) . '/run/radar-studio'));
        return new self($dir);
    }

    /**
     * Reclama la calibración de la sala para un radar.
     *
     * @return array{ok:bool,owner:?array<string,mixed>}
     */
    public function acquire(
        int $roomId,
        int $deviceId,
        string $label,
        string $operation,
        int $ttlSeconds = self::DEFAULT_TTL_SECONDS
    ): array {
        return $this->withLock($roomId, function () use ($roomId, $deviceId, $label, $operation, $ttlSeconds): array {
            $current = $this->read($roomId);
            $now = time();
            if ($current !== null && (int) ($current['device_id'] ?? 0) > 0) {
                $expired = (int) ($current['expires_at'] ?? 0) > 0 && (int) $current['expires_at'] < $now;
                $otherDevice = (int) $current['device_id'] !== $deviceId;
                if ($otherDevice && !$expired) {
                    return ['ok' => false, 'owner' => $current];
                }
            }
            $state = [
                'room_id' => $roomId,
                'device_id' => $deviceId,
                'label' => $label,
                'operation' => $operation,
                'started_at' => $current !== null && (int) ($current['device_id'] ?? 0) === $deviceId
                    ? (string) ($current['started_at'] ?? gmdate('c'))
                    : gmdate('c'),
                'renewed_at' => gmdate('c'),
                'expires_at' => $now + max(30, min(86400, $ttlSeconds)),
            ];
            $this->write($roomId, $state);
            return ['ok' => true, 'owner' => $state];
        });
    }

    /** @return array<string,mixed>|null */
    public function owner(int $roomId): ?array
    {
        $current = $this->read($roomId);
        if ($current === null || (int) ($current['device_id'] ?? 0) <= 0) {
            return null;
        }
        $expires = (int) ($current['expires_at'] ?? 0);
        if ($expires > 0 && $expires < time()) {
            return null;
        }
        return $current;
    }

    public function release(int $roomId, int $deviceId): void
    {
        $this->withLock($roomId, function () use ($roomId, $deviceId): void {
            $current = $this->read($roomId);
            if ($current === null) {
                return;
            }
            if ((int) ($current['device_id'] ?? 0) !== $deviceId) {
                return;
            }
            @unlink($this->path($roomId));
        });
    }

    public function releaseAny(int $roomId): void
    {
        $this->withLock($roomId, function () use ($roomId): void {
            @unlink($this->path($roomId));
        });
    }

    /**
     * Sección corta y exclusiva (aplicar perfil, reaplicar). No deja reserva
     * permanente: se libera pase lo que pase.
     *
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public function withShortLock(int $roomId, int $deviceId, string $label, string $operation, callable $fn)
    {
        $claim = $this->acquire($roomId, $deviceId, $label, $operation, self::SHORT_TTL_SECONDS);
        if ($claim['ok'] !== true) {
            throw new RadarCalibrationBusyException((array) ($claim['owner'] ?? []));
        }
        try {
            return $fn();
        } finally {
            $this->release($roomId, $deviceId);
        }
    }

    /** @return array<string,mixed>|null */
    private function read(int $roomId): ?array
    {
        $path = $this->path($roomId);
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    /** @param array<string,mixed> $state */
    private function write(int $roomId, array $state): void
    {
        $this->ensureDir();
        $path = $this->path($roomId);
        $tmp = $path . '.tmp-' . getmypid();
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || file_put_contents($tmp, $json, LOCK_EX) === false) {
            throw new RuntimeException('radar_calibration_guard_write_failed');
        }
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('radar_calibration_guard_rename_failed');
        }
        @chmod($path, 0640);
    }

    /**
     * @template T
     * @param callable():T $fn
     * @return T
     */
    private function withLock(int $roomId, callable $fn)
    {
        $this->ensureDir();
        $lockPath = $this->path($roomId) . '.lock';
        $handle = fopen($lockPath, 'c');
        if ($handle === false) {
            throw new RuntimeException('radar_calibration_guard_lock_failed');
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('radar_calibration_guard_lock_busy');
            }
            return $fn();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function path(int $roomId): string
    {
        return rtrim($this->dir, '/') . '/room-' . max(1, $roomId) . '-calibration.json';
    }

    private function ensureDir(): void
    {
        if (is_dir($this->dir)) {
            return;
        }
        if (!mkdir($this->dir, 0775, true) && !is_dir($this->dir)) {
            throw new RuntimeException('radar_calibration_guard_dir_failed');
        }
    }
}
