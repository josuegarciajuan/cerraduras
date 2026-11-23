<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use App\Domain\Warehouse\Go2rtcClient;

/**
 * HotelCameraStreamRegistry — F141.
 *
 * Registers each hotel camera in go2rtc under a stable loopback alias
 * (`hotel_camera_<id>`). The recorder consumes that alias instead of the real
 * camera URL, so credentials never appear in the ffmpeg process list.
 */
final class HotelCameraStreamRegistry
{
    public function __construct(private Go2rtcClient $go2rtc)
    {
    }

    public static function streamName(int $cameraId): string
    {
        return 'hotel_camera_' . $cameraId;
    }

    /**
     * URL pública del directo MJPEG. Usa el mismo servidor `cameras-live.js`
     * del almacén (`CAMERAS_LIVE_BASE_URL`) distinguiendo las cámaras del hotel
     * con el parámetro `hc` (los ids de hotel y de dispositivo no se mezclan).
     */
    public static function liveUrl(int $cameraId): ?string
    {
        $base = trim((string) (\App\Support\Config::get('CAMERAS_LIVE_BASE_URL', '') ?? ''));
        if ($base === '') {
            return null;
        }
        return rtrim($base, '/') . '?hc=' . $cameraId;
    }

    /** Local input URL for ffmpeg (RTSP re-mux through go2rtc). */
    public static function localInputUrl(int $cameraId): string
    {
        $base = rtrim((string) (\App\Support\Config::get('GO2RTC_RTSP_BASE_URL', 'rtsp://127.0.0.1:8554') ?? 'rtsp://127.0.0.1:8554'), '/');
        return $base . '/' . self::streamName($cameraId);
    }

    public function enabled(): bool
    {
        return $this->go2rtc->enabled();
    }

    public function sync(int $cameraId, string $plainUrl, bool $enabled): bool
    {
        if (!$this->go2rtc->enabled()) {
            return false;
        }
        $name = self::streamName($cameraId);
        if (!$enabled || trim($plainUrl) === '') {
            return $this->go2rtc->remove($name);
        }
        return $this->go2rtc->upsert($name, $plainUrl);
    }

    public function remove(int $cameraId): bool
    {
        if (!$this->go2rtc->enabled()) {
            return false;
        }
        return $this->go2rtc->remove(self::streamName($cameraId));
    }
}
