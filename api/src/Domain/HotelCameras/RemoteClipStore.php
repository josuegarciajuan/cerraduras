<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

/**
 * RemoteClipStore — F193.
 *
 * Almacén en el nodo `mail` a través del gate. La ruta remota se deriva de la
 * propia fila del clip (`HotelClipPath`), de modo que subida, lectura y borrado
 * apuntan siempre al mismo sitio sin guardar estado duplicado.
 */
final class RemoteClipStore implements HotelClipStore
{
    public function __construct(
        private HotelClipSshClient $ssh,
        private string $nodeName,
        private string $mode = self::MODE_REMOTE
    ) {
    }

    public function mode(): string
    {
        return $this->mode;
    }

    public function nodeName(): string
    {
        return $this->nodeName;
    }

    public function isAvailable(): bool
    {
        return $this->ssh->ping();
    }

    public function put(string $localPath, array $clip): ?array
    {
        if (!is_file($localPath)) {
            return null;
        }
        $bytes = (int) filesize($localPath);
        $sha = hash_file('sha256', $localPath);
        if ($sha === false || $bytes <= 0) {
            return null;
        }
        $cmd = sprintf(
            'put %s %s %d %s %d',
            HotelClipPath::cameraCode($clip),
            HotelClipPath::day($clip),
            HotelClipPath::clipId($clip),
            $sha,
            $bytes
        );
        $out = $this->ssh->run($cmd, $localPath, 300, $error);
        if ($out === null) {
            return null;
        }
        if (!preg_match('/^OK ([0-9a-f]{64}) (\d+)\s*$/', trim($out), $m)) {
            return null;
        }
        if ($m[1] !== $sha || (int) $m[2] !== $bytes) {
            return null;
        }
        return [
            'sha256' => $sha,
            'bytes' => $bytes,
            'path' => HotelClipPath::relative($clip),
        ];
    }

    public function stat(array $clip): ?array
    {
        $out = $this->ssh->run($this->clipCommand('stat', $clip), null, 30);
        if ($out === null) {
            return null;
        }
        if (!preg_match('/^OK (\d+) ([0-9a-f-]+) ([A-Z]+)\s*$/', trim($out), $m)) {
            return null;
        }
        if ($m[3] === 'MISSING') {
            return null;
        }
        return ['bytes' => (int) $m[1], 'sha256' => (string) $m[2], 'state' => (string) $m[3]];
    }

    public function readRange(array $clip, int $offset, int $length): ?string
    {
        if ($offset < 0 || $length <= 0 || $length > 32 * 1024 * 1024) {
            return null;
        }
        $cmd = $this->clipCommand('read', $clip) . ' ' . $offset . ' ' . $length;
        $out = $this->ssh->run($cmd, null, 60);
        if ($out === null || strlen($out) !== $length) {
            return null;
        }
        return $out;
    }

    public function delete(array $clip): bool
    {
        $out = $this->ssh->run($this->clipCommand('delete', $clip), null, 30);
        return $out !== null && str_starts_with(trim($out), 'OK');
    }

    public function df(): ?array
    {
        $out = $this->ssh->run('df', null, 20);
        if ($out === null || !preg_match('/^OK (\d+) (\d+)\s*$/', trim($out), $m)) {
            return null;
        }
        return ['free_bytes' => (int) $m[1], 'total_bytes' => (int) $m[2]];
    }

    /**
     * Inventario del almacén para la auditoría.
     *
     * @return array<string,int>|null ruta relativa → bytes
     */
    public function inventory(int $timeout = 120): ?array
    {
        $out = $this->ssh->run('list', null, $timeout);
        if ($out === null) {
            return null;
        }
        $map = [];
        foreach (explode("\n", trim($out)) as $line) {
            $line = trim($line);
            if ($line === '' || !preg_match('#^([\w.-]+/\d{4}-\d{2}-\d{2}/\d+\.mp4) (\d+)$#', $line, $m)) {
                continue;
            }
            $map[$m[1]] = (int) $m[2];
        }
        return $map;
    }

    /** @param array<string,mixed> $clip */
    private function clipCommand(string $op, array $clip): string
    {
        return sprintf(
            '%s %s %s %d',
            $op,
            HotelClipPath::cameraCode($clip),
            HotelClipPath::day($clip),
            HotelClipPath::clipId($clip)
        );
    }
}
