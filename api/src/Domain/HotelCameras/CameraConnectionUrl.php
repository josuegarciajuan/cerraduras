<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use App\Support\Errors\UnprocessableException;

/**
 * CameraConnectionUrl — F141.
 *
 * Validates and classifies a hotel camera connection URL without exposing its
 * credentials. Accepted schemes:
 *
 *   rtsp://user:pass@host:554/cam/realmonitor?channel=13&subtype=0
 *   rtsp://user:pass@host:554/chID=1&streamType=main
 *   http(s)://...            (MJPEG / ESP bridge)
 *
 * Anything else (file:, pipe:, concat:, missing host, control chars, ...) is
 * rejected: the value is later handed to ffmpeg.
 */
final class CameraConnectionUrl
{
    public const KIND_RTSP = 'RTSP';
    public const KIND_HTTP_MJPEG = 'HTTP_MJPEG';

    private const ALLOWED_SCHEMES = ['rtsp', 'rtsps', 'http', 'https'];

    /**
     * @return array{kind:string, host:string, port:?int, path:string, has_credentials:bool}
     */
    public static function parse(string $url): array
    {
        $raw = trim($url);
        if ($raw === '') {
            throw new UnprocessableException('camera_url_empty', 'La URL de conexión está vacía');
        }
        // Control characters (including raw whitespace/newlines) are never valid.
        // Se comprueban sobre el valor original: `trim()` ocultaría un \n final.
        if (preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            throw new UnprocessableException('camera_url_invalid', 'La URL contiene caracteres de control');
        }
        if (strlen($raw) > 512) {
            throw new UnprocessableException('camera_url_too_long', 'La URL supera 512 caracteres');
        }
        if (preg_match('/\s/', $raw) === 1) {
            throw new UnprocessableException('camera_url_invalid', 'La URL no puede contener espacios');
        }

        $parts = @parse_url($raw);
        if (!is_array($parts)) {
            throw new UnprocessableException('camera_url_invalid', 'La URL no es válida');
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, self::ALLOWED_SCHEMES, true)) {
            throw new UnprocessableException('camera_url_scheme', 'Esquema de URL no permitido', ['scheme' => $scheme]);
        }
        $host = trim((string) ($parts['host'] ?? ''));
        if ($host === '') {
            throw new UnprocessableException('camera_url_host', 'La URL no incluye host');
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if ($port !== null && ($port < 1 || $port > 65535)) {
            throw new UnprocessableException('camera_url_port', 'Puerto fuera de rango');
        }

        $kind = in_array($scheme, ['rtsp', 'rtsps'], true)
            ? self::KIND_RTSP
            : self::KIND_HTTP_MJPEG;

        return [
            'kind' => $kind,
            'host' => $host,
            'port' => $port,
            'path' => (string) ($parts['path'] ?? ''),
            'has_credentials' => isset($parts['user']) || isset($parts['pass']),
        ];
    }

    /** Masked form safe to store/return: user and password replaced by ***. */
    public static function masked(string $url): string
    {
        $raw = trim($url);
        $parts = @parse_url($raw);
        if (!is_array($parts)) {
            return '***';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if ($host === '') {
            return '***';
        }
        $auth = '';
        if (isset($parts['user']) || isset($parts['pass'])) {
            $auth = '***:***@';
        }
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = (string) ($parts['path'] ?? '');
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
        return $scheme . '://' . $auth . $host . $port . $path . $query;
    }

    /**
     * Devuelve la misma URL apuntando a otro canal (mismas credenciales, host,
     * puerto y subtipo). Solo admite URLs que declaren `channel=N`, que es el
     * formato de las cámaras realmonitor del hotel.
     */
    public static function withChannel(string $url, int $channel): string
    {
        if ($channel < 1 || $channel > 255) {
            throw new UnprocessableException('camera_channel_invalid', 'Canal fuera de rango');
        }
        if (preg_match('/\bchannel=\d+/i', $url) !== 1) {
            throw new UnprocessableException(
                'camera_channel_unsupported',
                'La URL de origen no declara channel=N'
            );
        }
        $replaced = preg_replace_callback(
            '/\bchannel=\d+/i',
            static fn(array $m): string => 'channel=' . $channel,
            $url
        );
        if (!is_string($replaced)) {
            throw new UnprocessableException('camera_url_invalid', 'No se pudo reescribir el canal');
        }
        return $replaced;
    }

    /**
     * Build the initial realmonitor URL for provisioning. Credentials are
     * percent-encoded (the provided password contains '#').
     */
    public static function realmonitor(
        string $host,
        int $port,
        string $user,
        string $password,
        int $channel,
        int $subtype = 0,
        string $scheme = 'rtsp'
    ): string {
        return sprintf(
            '%s://%s:%s@%s:%d/cam/realmonitor?channel=%d&subtype=%d',
            $scheme,
            rawurlencode($user),
            rawurlencode($password),
            $host,
            $port,
            $channel,
            $subtype
        );
    }
}
