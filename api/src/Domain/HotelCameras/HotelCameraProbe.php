<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

/**
 * HotelCameraProbe — F141.
 *
 * On-demand reachability check. It reuses CameraReachabilityProbe for the
 * RTSP/TCP part and additionally asks ffprobe whether the stream carries audio,
 * so the UI can explain why a clip has no sound.
 *
 * Never runs in a loop and never logs the connection URL.
 */
final class HotelCameraProbe
{
    public function __construct(
        private ?\App\Domain\Devices\CameraReachabilityProbe $probe = null,
        private string $ffprobeBinary = ''
    ) {
    }

    /**
     * @return array{state:string, error:?string, audio:?bool}
     */
    public function probe(string $plainUrl, string $sourceKind): array
    {
        $kind = CameraConnectionUrl::parse($plainUrl)['kind'];
        if ($kind === CameraConnectionUrl::KIND_HTTP_MJPEG) {
            return $this->probeHttp($plainUrl);
        }

        $probe = $this->probe ?? new \App\Domain\Devices\CameraReachabilityProbe(null, 4.0);
        $reachable = $probe->probe($plainUrl);
        if ($reachable === true) {
            return [
                'state' => 'ONLINE',
                'error' => null,
                'audio' => $this->detectAudio($plainUrl),
            ];
        }
        if ($reachable === false) {
            return ['state' => 'OFFLINE', 'error' => 'unreachable', 'audio' => null];
        }
        return ['state' => 'UNKNOWN', 'error' => 'not_probed', 'audio' => null];
    }

    /** @return array{state:string, error:?string, audio:?bool} */
    private function probeHttp(string $url): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['state' => 'UNKNOWN', 'error' => 'curl_init', 'audio' => null];
        }
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($code >= 200 && $code < 400) {
            return ['state' => 'ONLINE', 'error' => null, 'audio' => false];
        }
        return ['state' => 'OFFLINE', 'error' => $err !== '' ? 'http_error' : 'http_' . $code, 'audio' => null];
    }

    private function detectAudio(string $url): ?bool
    {
        $bin = $this->ffprobeBinary !== ''
            ? $this->ffprobeBinary
            : (string) (\App\Support\Config::get('CAMERA_PROBE_FFPROBE', 'ffprobe') ?? 'ffprobe');
        $cmd = [
            $bin, '-v', 'error', '-rtsp_transport', 'tcp',
            '-rw_timeout', '4000000',
            '-select_streams', 'a',
            '-show_entries', 'stream=codec_type',
            '-of', 'csv=p=0',
            $url,
        ];
        $proc = @proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['file', '/dev/null', 'w'],
        ], $pipes);
        if (!is_resource($proc)) {
            return null;
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }
        $out = '';
        if (isset($pipes[1]) && is_resource($pipes[1])) {
            stream_set_blocking($pipes[1], false);
            $deadline = microtime(true) + 5.0;
            while (microtime(true) < $deadline) {
                $chunk = stream_get_contents($pipes[1]);
                if (is_string($chunk) && $chunk !== '') {
                    $out .= $chunk;
                }
                $st = proc_get_status($proc);
                if (!$st['running']) {
                    break;
                }
                usleep(100_000);
            }
            fclose($pipes[1]);
        }
        @proc_close($proc);
        return trim($out) !== '';
    }
}
