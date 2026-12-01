<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

/**
 * LocalClipStore — F192.
 *
 * Almacén anterior: el fichero vive bajo `api/data/hotel-cameras`. Se conserva
 * como modo `local` y como referencia para las pruebas: la API del contrato es
 * idéntica a la remota.
 */
final class LocalClipStore implements HotelClipStore
{
    public function __construct(
        private string $apiRoot,
        private string $mode = self::MODE_LOCAL
    ) {
    }

    public function mode(): string
    {
        return $this->mode;
    }

    public function nodeName(): string
    {
        return 'local';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function put(string $localPath, array $clip): ?array
    {
        if (!is_file($localPath)) {
            return null;
        }
        $bytes = (int) filesize($localPath);
        $sha = hash_file('sha256', $localPath);
        if ($sha === false) {
            return null;
        }
        return ['sha256' => $sha, 'bytes' => $bytes, 'path' => $this->relativePath($clip)];
    }

    public function stat(array $clip): ?array
    {
        $abs = $this->absolute($clip);
        if ($abs === null || !is_file($abs)) {
            return null;
        }
        return [
            'bytes' => (int) filesize($abs),
            'sha256' => (string) hash_file('sha256', $abs),
            'state' => 'ORIGINAL',
        ];
    }

    public function readRange(array $clip, int $offset, int $length): ?string
    {
        $abs = $this->absolute($clip);
        if ($abs === null || !is_file($abs) || $length <= 0) {
            return null;
        }
        $fp = @fopen($abs, 'rb');
        if ($fp === false) {
            return null;
        }
        fseek($fp, $offset);
        $data = '';
        $remaining = $length;
        while ($remaining > 0 && !feof($fp)) {
            $chunk = fread($fp, min(262144, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $data .= $chunk;
            $remaining -= strlen($chunk);
        }
        fclose($fp);
        return $data;
    }

    public function delete(array $clip): bool
    {
        $abs = $this->absolute($clip);
        if ($abs !== null && is_file($abs)) {
            return @unlink($abs);
        }
        return true;
    }

    public function df(): ?array
    {
        $free = @disk_free_space($this->apiRoot);
        $total = @disk_total_space($this->apiRoot);
        if ($free === false || $total === false) {
            return null;
        }
        return ['free_bytes' => (int) $free, 'total_bytes' => (int) $total];
    }

    /** @param array<string,mixed> $clip */
    private function relativePath(array $clip): string
    {
        return (string) ($clip['file_path'] ?? '');
    }

    /** @param array<string,mixed> $clip */
    private function absolute(array $clip): ?string
    {
        $rel = (string) ($clip['file_path'] ?? '');
        if ($rel === '') {
            return null;
        }
        return $rel[0] === '/' ? $rel : $this->apiRoot . '/' . $rel;
    }
}
