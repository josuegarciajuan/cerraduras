<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

use App\Support\Config;

/**
 * MapSessionService — F149 / RF-582.
 *
 * Sesión propia del plano para el acceso independiente (`/viavalentia`), tras
 * superar el gate de patrón. Es un token firmado (HMAC-SHA256) con claims
 * mínimos y un `csrf` de doble envío; no concede `locks:override`.
 *
 * La cookie es `HttpOnly`, `Secure`, `SameSite=Strict` y `Path=/`. La revocación
 * se guarda en `api/run/map-sessions-revoked.json` (jti → exp).
 */
final class MapSessionService
{
    public const COOKIE = 'map_session';
    public const VERSION = 1;
    /** Solo lectura: ve el plano y sus controles, no edita posiciones. */
    public const ROLE_VIEWER = 'viewer';
    /** Lectura y edición (map:write). */
    public const ROLE_EDITOR = 'editor';

    private string $secret;
    private int $ttlHours;
    private string $revokedFile;

    public function __construct(?string $secret = null, ?int $ttlHours = null, ?string $revokedFile = null)
    {
        $this->secret = $secret ?? (string) Config::getRequired('MAP_SESSION_SECRET');
        $this->ttlHours = max(1, $ttlHours ?? (int) (Config::getInt('MAP_SESSION_TTL_HOURS', 12) ?? 12));
        $this->revokedFile = $revokedFile ?? dirname(__DIR__, 3) . '/run/map-sessions-revoked.json';
    }

    public function cookieName(): string
    {
        return self::COOKIE;
    }

    public function ttlSeconds(): int
    {
        return $this->ttlHours * 3600;
    }

    /**
     * @param string $role `viewer` (defecto) o `editor`; cualquier otro valor
     *                     degrada a solo lectura.
     * @return array{token:string,payload:array<string,mixed>}
     */
    public function issue(?string $actor = null, ?int $now = null, string $role = self::ROLE_VIEWER): array
    {
        $now = $now ?? time();
        $payload = [
            'v' => self::VERSION,
            'iat' => $now,
            'exp' => $now + $this->ttlSeconds(),
            'jti' => bin2hex(random_bytes(12)),
            'csrf' => bin2hex(random_bytes(16)),
            'actor' => $actor !== null ? substr($actor, 0, 64) : 'gate',
            'role' => self::normalizeRole($role),
        ];
        $body = self::b64(json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '');
        $token = $body . '.' . self::b64(hash_hmac('sha256', $body, $this->secret, true));
        return ['token' => $token, 'payload' => $payload];
    }

    /**
     * @return array<string,mixed>|null claims válidos o null
     */
    public function validate(?string $token, ?int $now = null): ?array
    {
        if ($token === null || $token === '' || substr_count($token, '.') !== 1) {
            return null;
        }
        [$body, $mac] = explode('.', $token, 2);
        $expected = self::b64(hash_hmac('sha256', $body, $this->secret, true));
        if (!hash_equals($expected, $mac)) {
            return null;
        }
        $raw = self::unb64($body);
        $payload = $raw === null ? null : json_decode($raw, true);
        if (!is_array($payload) || (int) ($payload['v'] ?? 0) !== self::VERSION) {
            return null;
        }
        $now = $now ?? time();
        if ((int) ($payload['exp'] ?? 0) <= $now) {
            return null;
        }
        if ($this->isRevoked((string) ($payload['jti'] ?? ''))) {
            return null;
        }
        // Las sesiones anteriores a F149.5 no traen rol: son de solo lectura.
        $payload['role'] = self::normalizeRole($payload['role'] ?? null);
        return $payload;
    }

    /** Cualquier valor distinto de `editor` degrada a `viewer`. */
    public static function normalizeRole(mixed $role): string
    {
        return $role === self::ROLE_EDITOR ? self::ROLE_EDITOR : self::ROLE_VIEWER;
    }

    /** @param array<string,mixed>|null $claims */
    public static function canEdit(?array $claims): bool
    {
        return is_array($claims)
            && self::normalizeRole($claims['role'] ?? null) === self::ROLE_EDITOR;
    }

    public function revoke(string $jti): void
    {
        $map = $this->loadRevoked();
        $map[$jti] = time() + $this->ttlSeconds();
        $this->saveRevoked($map);
    }

    public function isRevoked(string $jti): bool
    {
        if ($jti === '') {
            return false;
        }
        $map = $this->loadRevoked();
        return isset($map[$jti]) && (int) $map[$jti] > time();
    }

    /** @return array<string,string> opciones de la cookie */
    public function cookieOptions(): array
    {
        return [
            'expires' => time() + $this->ttlSeconds(),
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Strict',
        ];
    }

    /** @return array<string,int> */
    private function loadRevoked(): array
    {
        if (!is_file($this->revokedFile)) {
            return [];
        }
        $raw = (string) @file_get_contents($this->revokedFile);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return [];
        }
        $now = time();
        $out = [];
        foreach ($data as $jti => $exp) {
            if ((int) $exp > $now) {
                $out[(string) $jti] = (int) $exp;
            }
        }
        return $out;
    }

    /** @param array<string,int> $map */
    private function saveRevoked(array $map): void
    {
        $dir = dirname($this->revokedFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($this->revokedFile, json_encode($map, JSON_UNESCAPED_SLASHES), LOCK_EX);
        @chmod($this->revokedFile, 0660);
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $encoded): ?string
    {
        $pad = strlen($encoded) % 4;
        if ($pad > 0) {
            $encoded .= str_repeat('=', 4 - $pad);
        }
        $raw = base64_decode(strtr($encoded, '-_', '+/'), true);
        return $raw === false ? null : $raw;
    }
}
