<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

/**
 * HotelClipPath — F193.
 *
 * Convención única de la ruta remota de un clip:
 *
 *     <camera_code>/<YYYY-MM-DD>/<clip_id>.mp4
 *
 * `camera_code` es `hotel_cameras.code` normalizado a minúsculas y con solo
 * [a-z0-9_-]; el gate del nodo repite la misma validación, así que ambos lados
 * rechazan cualquier cosa que no encaje. La fecha sale de `requested_at` (UTC),
 * que es el instante del evento que originó la grabación.
 */
final class HotelClipPath
{
    /** @param array<string,mixed> $clip */
    public static function cameraCode(array $clip): string
    {
        $raw = (string) ($clip['camera_code'] ?? $clip['code'] ?? '');
        $norm = strtolower(trim($raw));
        $norm = preg_replace('/[^a-z0-9_-]+/', '-', $norm) ?? '';
        $norm = trim($norm, '-_');
        if ($norm === '' || strlen($norm) > 63) {
            return 'camara-' . (string) (int) ($clip['camera_id'] ?? 0);
        }
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,62}$/', $norm)) {
            return 'camara-' . (string) (int) ($clip['camera_id'] ?? 0);
        }
        return $norm;
    }

    /** @param array<string,mixed> $clip */
    public static function day(array $clip): string
    {
        $at = (string) ($clip['requested_at'] ?? $clip['started_at'] ?? '');
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $at, $m)) {
            return $m[1];
        }
        return gmdate('Y-m-d');
    }

    /** @param array<string,mixed> $clip */
    public static function clipId(array $clip): int
    {
        return (int) ($clip['id'] ?? 0);
    }

    /** @param array<string,mixed> $clip */
    public static function relative(array $clip): string
    {
        return self::cameraCode($clip) . '/' . self::day($clip) . '/' . self::clipId($clip) . '.mp4';
    }
}
