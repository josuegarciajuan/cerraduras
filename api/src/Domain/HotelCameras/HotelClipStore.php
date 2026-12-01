<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

/**
 * HotelClipStore — F192.
 *
 * Contrato único del almacén de clips del hotel, sea local o remoto.
 * Quien consume (uploader, controlador de vídeo, retención, health) no sabe
 * dónde vive el fichero.
 */
interface HotelClipStore
{
    public const MODE_LOCAL = 'local';
    public const MODE_SHADOW = 'shadow';
    public const MODE_REMOTE = 'remote';

    /** Modo efectivo: local | shadow | remote. */
    public function mode(): string;

    /** Identificador del nodo (p. ej. `mail`) o `local`. */
    public function nodeName(): string;

    /** True si el almacén remoto existe y es alcanzable (modo local: true). */
    public function isAvailable(): bool;

    /**
     * Sube un clip y devuelve la verificación del almacén.
     *
     * @param array<string,mixed> $clip fila de hotel_camera_clips (+ camera_code)
     * @return array{sha256:string,bytes:int,path:string}|null null si falló
     */
    public function put(string $localPath, array $clip): ?array;

    /**
     * @param array<string,mixed> $clip
     * @return array{bytes:int,sha256:string,state:string}|null
     */
    public function stat(array $clip): ?array;

    /**
     * Lee un rango exacto del clip remoto.
     *
     * @param array<string,mixed> $clip
     */
    public function readRange(array $clip, int $offset, int $length): ?string;

    /**
     * @param array<string,mixed> $clip
     */
    public function delete(array $clip): bool;

    /**
     * @return array{free_bytes:int,total_bytes:int}|null
     */
    public function df(): ?array;
}
