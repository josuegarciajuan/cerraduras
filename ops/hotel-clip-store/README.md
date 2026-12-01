# Almacén de clips del hotel en `mail` (F192)

Los vídeos de entrada y salida de cada habitación con cámara se guardan en el
nodo `mail` (reconocimientoFacial de producción, tailnet `100.106.48.118`),
comprimidos y durante **30 días**. El navegador sigue usando la misma URL de
siempre: es cerraduras quien lee del nodo y le sirve el vídeo.

```
cerraduras                              mail
 recorder → clip local                   /srv/hotel-clips/store/<cam>/<fecha>/<id>.mp4
   │  hotel-clip-uploader (cola)          + <id>.json (manifiesto)
   │  ssh -p 2222 (clave restringida) ──► hotel-clip-gate
   ▼                                      └─ compresión 03:00 · retención 04:00
 BD: storage_state, remote_path, sha256
 navegador → /api/v1/hotel-camera-clips/{id}/video ──► proxy Range ──► mail
```

## Por qué un sshd propio en 2222

El nodo tiene **Tailscale SSH** activo: intercepta el puerto 22 y **no lee**
`authorized_keys`, así que una clave restringida no se aplicaría. Por eso el
almacén usa un sshd dedicado (`cerraduras-hotel-clip-sshd.service`) que escucha
**solo** en la IP del tailnet y en loopback, en el puerto 2222, con
`AllowUsers hotelclips` y `ForceCommand` al gate. No se expone ningún puerto
público (ufw solo permite 2222 `in on tailscale0`).

## Instalación (nodo `mail`)

```bash
# 1) Clave en cerraduras (una vez)
test -f /etc/cerraduras/hotel-clip-store.key || \
  ssh-keygen -t ed25519 -N '' -C 'cerraduras-hotel-clip-store@liveyourdre2' \
    -f /etc/cerraduras/hotel-clip-store.key
chmod 600 /etc/cerraduras/hotel-clip-store.key

# 2) Copiar ops/hotel-clip-store al nodo y ejecutar el instalador
tar -czf /tmp/hcs.tgz -C ops/hotel-clip-store .
tailscale ssh root@mail 'mkdir -p /tmp/hcs && tar -xzf - -C /tmp/hcs' < /tmp/hcs.tgz
tailscale ssh root@mail 'cat > /tmp/hotel-clip.pub' < /etc/cerraduras/hotel-clip-store.key.pub
tailscale ssh root@mail 'bash /tmp/hcs/install-mail.sh --key=/tmp/hotel-clip.pub'
```

El instalador es idempotente. Crea el usuario `hotelclips`, los directorios,
el gate, los timers, el sshd dedicado y la regla de ufw del tailnet.

## Verificación del nodo

```bash
tailscale ssh root@mail 'bash /tmp/hcs/selftest.sh'
```

Comprueba gate (ping, traversal, hash, lectura de rangos), compresión,
retención y borrado, sin depender de la red.

## Operación

| Acción | Comando |
|---|---|
| Estado de la cola | `php api/bin/hotel-clip-audit` → `GET /api/v1/health/deep` (`hotel_clip_storage`) |
| Subir un clip concreto | `php bin/hotel-clip-uploader.php --once --clip-id=N --verbose` |
| Forzar el modo (sin tocar `.env`) | `php bin/hotel-clip-uploader.php --once --mode=remote` |
| Migrar históricos | `php bin/hotel-clip-migrate.php` (dry-run) · `--apply` |
| Auditoría local↔nodo | `php bin/hotel-clip-audit.php --json` · `--sync-meta` |
| Retención manual | `php bin/video-retention.php --hotel-days=30` · `--dry-run` |
| Espacio del nodo | `tailscale ssh root@mail df -h /srv` |

## Modos (`HOTEL_CAMERA_STORAGE_MODE`)

- `local`: todo como antes (defecto en una instalación nueva).
- `shadow`: sube y verifica, pero **no borra** el local. Paso previo al corte.
- `remote`: borra el MP4 local tras verificar y sirve del nodo.

Un modo desconocido cae en `local` (nunca se sirve un 404 por una errata).

## Reglas que no se deben romper

- **El local se borra solo con verificación**: sha256 y tamaño confirmados por
  el nodo. Si algo falla, el clip se queda en local y se reintenta.
- **Un clip ampliable no se sube**: se espera `HOTEL_CAMERA_CLIP_SECONDS + 5 s`
  desde `stop_after`.
- **La compresión es un extra, nunca un requisito**: si falla, el original se
  conserva. Solo sustituye si el nuevo fichero es más pequeño y `ffprobe`
  valida duración y frames.
- **La retención nunca deja huérfanos**: si el nodo no confirma el borrado, la
  fila no se marca `DELETED` y se reintenta en la pasada siguiente.
- **Baja prioridad siempre**: `nice 19`, `ionice -c3`, `CPUQuota` y ventana
  nocturna. `mail` es un servidor compartido con producción.

## Resultado medido (2026-12-01)

- Clip real de 15 s (H.264 1280×724, 15 fps): **2.556.458 → 512.422 bytes**
  (−80 %) con H.264 CRF 30 a 10 fps, sin audio, en 5 s de CPU a `nice 19`.
- Volumen estimado: ~130 MB/día en bruto → ~4 GB a 30 días sin comprimir,
  **~1 GB comprimido**.
- Lectura remota: 5 MB en 2,4 s con `ControlMaster`; rango de 64 KB en 0,4 s.
