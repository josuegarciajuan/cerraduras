# Operación — Cámaras del hotel (F141)

Guía corta para dar de alta cámaras IP compartidas y revisar las grabaciones de
entrada/salida de las habitaciones `STANDARD`. Desde F152 las cámaras se
vinculan a **huecos del plano**, no a habitaciones.

## 1. Clave de cifrado

La URL de cada cámara se guarda cifrada. La clave vive solo en el servidor:

```bash
php api/bin/hotel-camera-key-init.php        # idempotente
ls -l /etc/cerraduras/hotel-camera.key       # -rw-r----- root root, 32 bytes
```

Ruta configurable con `HOTEL_CAMERA_CIPHER_FILE`. **Nunca** se versiona.

## 2. Alta de cámaras

Desde el panel: `Sistema → Cámaras del hotel → Nueva cámara`.

- Formatos admitidos:
  - `rtsp://usuario:clave@IP:PUERTO/cam/realmonitor?channel=N&subtype=0`
  - `rtsp://usuario:clave@IP:PUERTO/chID=1&streamType=main`
  - `http(s)://…` (MJPEG / puente ESP)
- Si la clave contiene `#`, debe ir codificada como `%23`.
- La URL no se vuelve a mostrar: en edición se deja en blanco para conservarla.

Por CLI, sin secretos en el historial:

```bash
HOTEL_CAMERA_PROVISION_USER=... HOTEL_CAMERA_PROVISION_PASSWORD=... \
  php api/bin/hotel-camera-provision.php \
    --host=80.28.208.122 --port=556 --channels=13,15 --room=PROTO2
```

`--probe=0` omite la sonda inicial. El script es idempotente por `code`
(`hotel-realm-chN`).

Para dar de alta más canales del mismo NVR sin volver a introducir la clave, se
clona la conexión de una cámara existente (solo cambia `channel=N`) y se dejan
sin asignar:

```bash
php api/bin/hotel-camera-provision.php \
  --from-code=hotel-realm-ch13 \
  --channels=1,2,3,4,5,6,7,8,9,10,11,12,14 --no-assign
```

## 2.1 Directo

`Sistema → Cámaras del hotel → ▶ Directo` abre un MJPEG en el cajón lateral.
La imagen la sirve `cameras-live.js` (`?hc=<id>`) leyendo el alias go2rtc
`hotel_camera_<id>`: no hay credenciales en el navegador ni en el proceso de
ffmpeg, y el proceso se detiene 5 s después de cerrar el directo.

Si la cámara está deshabilitada o archivada el botón aparece deshabilitado
(`mjpeg_url: null`). El directo no graba: para eso está el recorder.

## 3. Asignación por hueco (F152)

La unidad de asignación es el **hueco** del plano, no la habitación. Una cámara
puede cubrir varios huecos y un hueco puede tener varias cámaras.

- `Sistema → Cámaras del hotel`: columna **Huecos** con las etiquetas `NNN`
  (el hueco de la 201 es `201`). `✕` desvincula; el selector + **Vincular**
  añade otro hueco.
- El detalle de la habitación muestra en solo lectura **«Cámaras del hueco
  NNN»**. Si la sala no está en el plano: «Esta habitación no está en el plano»
  y no se graba vídeo.
- Mover una habitación a otro hueco **no mueve las cámaras**: el nuevo ocupante
  graba con las del hueco.
- API: `GET|PUT|DELETE /api/v1/map/layouts/{code}/slots/{floor}/{slot}/cameras[/{id}]`
  y `GET /api/v1/map/layouts/{code}/slot-cameras`. Las rutas de escritura por
  habitación responden `410 assignment_moved_to_slot`.
- Estado por defecto: layout `viavalentia` (`HOTEL_CAMERA_MAP_LAYOUT`).

### Migración inicial

```bash
php api/bin/camera-slots-migrate.php            # dry-run
php api/bin/camera-slots-migrate.php --apply    # deja lote en api/run/
php api/bin/camera-slots-migrate.php --rollback=api/run/camera-slots-<ts>.json
```

Traslada cada vínculo cámara→habitación al hueco equivalente (por código `NNN`
o por la posición actual de la sala) conservando la cobertura. Las salas fuera
del plano (laboratorio) se informan como descartadas. `hotel_camera_rooms` se
conserva sin uso para poder revertir.

### Recalcular desde la plantilla

```bash
curl -X POST -H "X-API-Key: ..." -H 'Content-Type: application/json' \
  -d '{"apply":true,"prune":false}' \
  https://<host>/api/v1/map/layouts/viavalentia/camera-links/sync
```

Genera los huecos que declara `camera_slots[].covers[]`. `prune` (opcional)
elimina solo los vínculos no `manual` que ya no declara la plantilla.

## 4. Qué se graba

- **Entrada**: QR de reserva, QR de llave, ficha NFC y QR maestro aceptados.
  Se graba aunque la cerradura falle.
- **Salida**: primera transición a `EXIT_VERIFY` (evento de sensor o
  `exit-scan`). Si acaba en `VACANT_CONFIRMED` → `EXIT_CONFIRMED`; si vuelve a
  ocupado → `EXIT_ATTEMPT` (se conserva).
- Duración: ~15 s de contenido desde el último disparo. Un segundo evento sobre
  una cámara que ya graba amplía el mismo clip.

## 5. Servicio

```bash
systemctl status cerraduras-hotel-camera-recorder
journalctl -u cerraduras-hotel-camera-recorder -n 100 --no-pager
```

- Un `ffmpeg` por cámara; máximo global `HOTEL_CAMERA_MAX_CONCURRENT`.
- Entrada por el alias `rtsp://127.0.0.1:8554/hotel_camera_<id>` (go2rtc), de
  modo que las credenciales no aparecen en la lista de procesos.
- Salida H.264 1280×720 @15 fps + audio AAC si la fuente lo publica.

Sincronizar aliases manualmente:

```bash
php api/bin/hotel-camera-sync.php            # todas
php api/bin/hotel-camera-sync.php --camera=1
```

## 6. Ficheros y retención

```text
api/data/hotel-cameras/<camera_id>/<YYYYMMDD>/<clip_id>.mp4
api/data/hotel-cameras/<camera_id>/<YYYYMMDD>/<clip_id>.poster.jpg
```

**Retención automática: 24 h.** El timer `cerraduras-video-retention.timer`
ejecuta cada hora `api/bin/video-retention.php --hours=24`, que purga las
grabaciones terminadas más antiguas de un día en las tres familias (almacén,
timbre y hotel), borra MP4 + póster y barre huérfanos dentro de
`data/cameras` y `data/hotel-cameras`.

- Los clips del hotel se marcan `DELETED` (se conserva la fila de auditoría).
- El desfase máximo real es de ~25 h porque el barrido es horario.
- `video.retention_hours` en `system_settings` ajusta las horas; `0` desactiva.
- Ensayo sin borrar: `php api/bin/video-retention.php --dry-run`.
- Ajuste puntual: `php api/bin/video-retention.php --hours=48 --dry-run`.

El borrado manual desde el panel sigue disponible:

```bash
curl -X DELETE -H "X-Api-Key: $ADMIN_KEY" \
  http://127.0.0.1:8080/api/v1/hotel-camera-clips/<id>
```

Vigilar el uso de disco: `health/deep` → `checks.hotel_cameras.summary`.

## 7. Diagnóstico rápido

| Síntoma | Comprobación |
|---------|--------------|
| Clip `FAILED` con `camera_unavailable` | cámara deshabilitada/archivada |
| Clip `FAILED` con `no rtsp_url`/`connection_unavailable` | sonda del panel en `OFFLINE`; revisar IP/puerto/clave |
| Clip `FAILED` con `ffmpeg_exited` | `journalctl` + `<clip>.ffmpeg.log` |
| Sin clips tras un acceso | ¿cámaras asignadas a la sala? ¿sala `STANDARD`? |
| Sin audio | `probe.audio=false` → la fuente no publica pista de audio |

La sonda (`POST /api/v1/hotel-cameras/{id}/probe`) se ejecuta solo bajo demanda.
