<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

use App\Support\Config;
use RuntimeException;

/**
 * CameraConnectionCipher — F141.
 *
 * Encrypts camera connection URLs with sodium_crypto_secretbox. The 32-byte key
 * lives outside the repository (default: /etc/cerraduras/hotel-camera.key) and
 * is referenced only by path through HOTEL_CAMERA_CIPHER_FILE.
 *
 * The plain URL is never persisted, logged or returned by the API.
 */
final class CameraConnectionCipher
{
    public const DEFAULT_KEY_FILE = '/etc/cerraduras/hotel-camera.key';

    private string $keyPath;
    private ?string $key = null;

    public function __construct(?string $keyPath = null)
    {
        $path = $keyPath
            ?? (string) (Config::get('HOTEL_CAMERA_CIPHER_FILE') ?? self::DEFAULT_KEY_FILE);
        $this->keyPath = trim($path) !== '' ? trim($path) : self::DEFAULT_KEY_FILE;
    }

    public function available(): bool
    {
        return $this->keyPath !== '' && is_file($this->keyPath) && is_readable($this->keyPath);
    }

    public function keyPath(): string
    {
        return $this->keyPath;
    }

    /**
     * @return array{ciphertext:string, nonce:string, fingerprint:string}
     */
    public function seal(string $plainUrl): array
    {
        $key = $this->key();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($plainUrl, $nonce, $key);
        if ($cipher === '') {
            throw new RuntimeException('hotel_camera_cipher_failed');
        }
        $fingerprint = hash('sha256', $plainUrl . '|' . $this->stablePepper());

        return [
            'ciphertext' => $cipher,
            'nonce' => $nonce,
            'fingerprint' => $fingerprint,
        ];
    }

    public function open(string $ciphertext, string $nonce): string
    {
        $plain = sodium_crypto_secretbox_open($ciphertext, $nonce, $this->key());
        if ($plain === false) {
            throw new RuntimeException('hotel_camera_decrypt_failed');
        }
        return $plain;
    }

    /** Create a new random key file with restrictive permissions (idempotent). */
    public static function ensureKeyFile(string $path): bool
    {
        if (is_file($path)) {
            return false;
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('hotel_camera_key_dir_failed');
        }
        $key = random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        $written = @file_put_contents($path, $key, LOCK_EX);
        if ($written === false || $written !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('hotel_camera_key_write_failed');
        }
        @chmod($path, 0640);
        return true;
    }

    private function key(): string
    {
        if ($this->key !== null) {
            return $this->key;
        }
        if (!$this->available()) {
            throw new RuntimeException('hotel_camera_key_missing');
        }
        $raw = @file_get_contents($this->keyPath);
        if (!is_string($raw) || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('hotel_camera_key_invalid');
        }
        $this->key = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        return $this->key;
    }

    /**
     * Fingerprint pepper: derived from the same key file so it never leaks the
     * URL and cannot be computed without the runtime key.
     */
    private function stablePepper(): string
    {
        return hash('sha256', $this->key(), true);
    }
}
