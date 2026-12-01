<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

/**
 * HotelClipSshClient — F192.
 *
 * Ejecuta una operación del gate del almacén por SSH con la clave restringida.
 * Reutiliza la conexión (`ControlMaster`/`ControlPersist`), de modo que el
 * primer byte de un vídeo llega sin repetir el handshake en cada rango.
 *
 * Todas las llamadas son síncronas y con tope de tiempo: si el nodo no
 * responde, el llamador recibe null y decide (no se cuelga el worker ni la API).
 */
final class HotelClipSshClient
{
    private string $controlPath;

    public function __construct(
        private string $host,
        private int $port = 2222,
        private string $user = 'hotelclips',
        private string $keyPath = '/etc/cerraduras/hotel-clip-store.key',
        private string $knownHosts = '/etc/cerraduras/hotel-clip-known-hosts',
        private int $connectTimeout = 5,
        private int $timeoutSeconds = 60,
        ?string $controlDir = null
    ) {
        $dir = $controlDir ?? (sys_get_temp_dir() . '/cerraduras-hotel-clip');
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $this->controlPath = rtrim($dir, '/') . '/ssh-%C';
    }

    public function host(): string
    {
        return $this->host;
    }

    /**
     * Ejecuta una operación del gate.
     *
     * @param string      $command  p. ej. "stat cam 2026-12-01 42"
     * @param string|null $bodyPath fichero que se envía por stdin (subida)
     * @param int|null    $timeout  tope en segundos para esta llamada
     * @return string|null stdout, o null si falló
     */
    public function run(string $command, ?string $bodyPath = null, ?int $timeout = null, ?string &$error = null): ?string
    {
        if ($this->host === '' || !is_file($this->keyPath)) {
            $error = 'store_not_configured';
            return null;
        }

        $argv = [
            'ssh',
            '-i', $this->keyPath,
            '-o', 'IdentitiesOnly=yes',
            '-o', 'BatchMode=yes',
            '-o', 'StrictHostKeyChecking=accept-new',
            '-o', 'UserKnownHostsFile=' . $this->knownHosts,
            '-o', 'ConnectTimeout=' . $this->connectTimeout,
            '-o', 'ServerAliveInterval=15',
            '-o', 'ServerAliveCountMax=2',
            '-o', 'ControlMaster=auto',
            '-o', 'ControlPath=' . $this->controlPath,
            '-o', 'ControlPersist=120',
            '-o', 'LogLevel=ERROR',
            '-T',
            '-p', (string) $this->port,
            $this->user . '@' . $this->host,
            $command,
        ];

        $descriptors = [
            0 => $bodyPath !== null ? ['file', $bodyPath, 'r'] : ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = @proc_open($argv, $descriptors, $pipes);
        if (!is_resource($proc)) {
            $error = 'spawn_failed';
            return null;
        }
        if ($bodyPath === null && isset($pipes[0])) {
            fclose($pipes[0]);
            unset($pipes[0]);
        }

        $out = '';
        $err = '';
        $deadline = microtime(true) + ($timeout ?? $this->timeoutSeconds);
        $maxBytes = 64 * 1024 * 1024;

        foreach ([1 => 'out', 2 => 'err'] as $fd => $which) {
            if (isset($pipes[$fd])) {
                stream_set_blocking($pipes[$fd], false);
            }
        }

        while (isset($pipes[1]) || isset($pipes[2])) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                @proc_terminate($proc, 9);
                foreach ($pipes as $p) {
                    if (is_resource($p)) {
                        fclose($p);
                    }
                }
                @proc_close($proc);
                $error = 'timeout';
                return null;
            }
            $read = [];
            if (isset($pipes[1])) {
                $read[] = $pipes[1];
            }
            if (isset($pipes[2])) {
                $read[] = $pipes[2];
            }
            $write = null;
            $except = null;
            $sec = (int) $remaining;
            $usec = (int) (($remaining - $sec) * 1_000_000);
            $ready = @stream_select($read, $write, $except, $sec, $usec);
            if ($ready === false) {
                break;
            }
            foreach ($read as $stream) {
                $chunk = fread($stream, 65536);
                if ($chunk === false || $chunk === '') {
                    if (feof($stream)) {
                        $idx = array_search($stream, $pipes, true);
                        if ($idx !== false) {
                            fclose($pipes[$idx]);
                            unset($pipes[$idx]);
                        }
                    }
                    continue;
                }
                if ($stream === ($pipes[1] ?? null)) {
                    if (strlen($out) < $maxBytes) {
                        $out .= $chunk;
                    }
                } else {
                    if (strlen($err) < 8192) {
                        $err .= $chunk;
                    }
                }
            }
        }

        foreach ($pipes as $p) {
            if (is_resource($p)) {
                fclose($p);
            }
        }
        $exit = @proc_close($proc);

        if ($exit !== 0) {
            $error = trim($err) !== '' ? substr(trim($err), -200) : ('exit_' . $exit);
            return null;
        }
        return $out;
    }

    /** Comprueba el canal con la operación más barata. */
    public function ping(int $timeout = 6): bool
    {
        $out = $this->run('ping', null, $timeout);
        return $out !== null && str_starts_with($out, 'OK');
    }
}
