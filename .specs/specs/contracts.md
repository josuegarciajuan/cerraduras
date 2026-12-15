# Contracts — Cerraduras Hotel

> **F92 — Estado**: aprobado; implementación en curso.
> **F91 — Estado**: contratos aprobados para provisión aislada, ingesta con ACK posterior a
> persistencia, presencia por radar y luz operativa. Implementación pendiente.
> **F90 — Estado**: software, paquete de despliegue y tres dispositivos emparejados en banco;
> mapping definitivo, caracterización funcional e integración pendientes.

---

# Fase 141: contratos de cámaras del hotel

## `GET /api/v1/hotel-cameras`

- Ámbito: `rooms:read`. `?include_archived=1` incluye archivadas.
- Respuesta `200`:

```json
{
  "items": [
    {
      "id": 1,
      "code": "hotel-realm-ch13",
      "label": "Hotel canal 13",
      "source_kind": "RTSP",
      "connection_configured": true,
      "endpoint": "rtsp://***:***@80.28.208.122:556/cam/realmonitor?channel=13&subtype=0",
      "enabled": true,
      "archived": false,
      "audio_expected": true,
      "last_probe_state": "ONLINE",
      "last_probe_at": "2026-11-17 10:00:00.000",
      "last_probe_error": null,
      "stream_name": "hotel_camera_1",
      "mjpeg_url": "https://cerraduras.josue.ink/almacen-live?hc=1",
      "rooms": [{"id": 14, "code": "PROTO2"}]
    }
  ],
  "meta": {"total": 1}
}
```

Nunca se devuelve `connection_url`.

**F141.1 — `mjpeg_url` (aditivo)**: URL del directo MJPEG servida por
`cameras-live.js` (`CAMERAS_LIVE_BASE_URL?hc=<id>`). Es `null` si la cámara está
deshabilitada, archivada o no hay servidor de directo configurado. El parámetro
`hc` usa el alias go2rtc `hotel_camera_<id>` y no colisiona con `?id=<device_id>`
de las cámaras de almacén/timbrado.

## `POST /api/v1/hotel-cameras`

- Ámbito: `rooms:write`.
- Cuerpo: `label` (obligatorio), `connection_url` (obligatorio), `code`
  (opcional, `[a-z0-9][a-z0-9._-]{1,63}`), `enabled`, `audio_expected`.
- `201 {camera:{...}}`.
- Errores: `422 camera_url_empty|camera_url_invalid|camera_url_scheme|
  camera_url_host|camera_url_port|camera_url_too_long|camera_code_invalid|
  camera_code_exists|camera_label_required`.

## `PATCH /api/v1/hotel-cameras/{id}`

- `label`, `enabled`, `audio_expected`, `archived`, `connection_url`.
- `connection_url` vacío o ausente conserva la conexión actual.

## `DELETE /api/v1/hotel-cameras/{id}`

- Baja lógica (`archived_at`, `enabled=0`) y eliminación del alias go2rtc.
- No borra clips ni asignaciones históricas.

## `POST /api/v1/hotel-cameras/{id}/probe`

- Sonda bajo demanda. `200 {camera:{...}, probe:{state:ONLINE|OFFLINE|UNKNOWN,
  error:null|string, audio:true|false|null}}`.

## `GET /api/v1/rooms/{id}/hotel-cameras`

- `200 {items:[camera...], meta:{total}}`. Cualquier tipo de sala responde
  (lista vacía si no aplica); 404 si la sala no existe.

## `PUT|DELETE /api/v1/rooms/{id}/hotel-cameras/{cameraId}`

- `200 {ok:true}` (`DELETE` añade `removed`).
- `422 room_type_not_supported` si la sala no es `STANDARD`.

## `GET /api/v1/rooms/{id}/hotel-camera-events`

- Ámbito: `audit:read`. `?limit` (1..500, def. 50), `?offset`.

```json
{
  "items": [
    {
      "id": 10,
      "room_id": 14,
      "event_type": "ENTRY",
      "event_status": "CONFIRMED",
      "trigger": "CREDENTIAL",
      "credential_type": "KEY_QR",
      "occurred_at": "2026-11-17 10:00:00.000",
      "resolved_at": null,
      "clips": [
        {
          "id": 501,
          "camera_id": 1,
          "camera_label": "Hotel canal 13",
          "status": "SAVED",
          "duration_s": 15,
          "audio_present": true,
          "video_url": "/api/v1/hotel-camera-clips/501/video",
          "poster_url": "/api/v1/hotel-camera-clips/501/poster"
        }
      ]
    }
  ],
  "meta": {"total": 1}
}
```

`event_status`: `CONFIRMED` (entrada), `ATTEMPT` (salida no confirmada),
`EXIT_CONFIRMED` (salida confirmada).

## `GET /api/v1/hotel-camera-clips/{id}` y `.../video` / `.../poster`

- `video` sirve `video/mp4` con `Accept-Ranges` y `206`; `410` si el clip fue
  borrado; `404` si no está `SAVED`.
- `poster` sirve `image/jpeg`.

## `DELETE /api/v1/hotel-camera-clips/{id}`

- `rooms:write`. `409 clip_in_progress` si está `PENDING|RECORDING`.
- Borra fichero y póster y marca `DELETED`.

## Compatibilidad

- No cambia ninguna ruta existente ni la semántica de almacén/timbrado.
- Nueva migración aditiva `0158`.


---

# Fase 131: Contratos de fichas EM decimales

## `POST /api/v1/nfc-cards`

Sin ruta nueva. El cuerpo acepta:

```json
{
  "number": "0015705531",
  "code": "0015705531",
  "notes": "Lote noviembre"
}
```

- `number` es opcional; si falta se usa el código canónico.
- `code` admite 10 dígitos decimales o 8 hexadecimales equivalentes; ambos se
  guardan con el mismo hash decimal canónico.
- Respuesta `201` sin cambios de forma: `data.id`, `data.number`,
  `data.code_masked`, `data.status`, etc.
- Errores:
  - `422 validation_error` si el código está vacío, fuera de longitud o fuera
    del rango de 32 bits.
  - `409 nfc_code_exists` si ya existe la misma ficha en cualquier
    representación.

## `PATCH /api/v1/nfc-cards/{id}`

Sin cambios: `number` y `notes` se pueden editar; el código no cambia.

## `POST /api/v1/qr/validate` y `POST /api/v1/keys/validate`

Sin cambios de cuerpo ni respuesta. Para `qr_text` o `ficha_code`:

- `"0015705531"` valida el hash decimal canónico.
- `"00EFA5BB"` se convierte a `"0015705531"` y valida el mismo hash.
- Si no hay hash canónico, se prueba el hash hexadecimal legado `"00EFA5BB"`,
  por lo que la ficha existente sigue abriendo.

## Compatibilidad

- No hay migración.
- `GET /api/v1/nfc-cards` mantiene `number`, `code_last4` y `code_masked`.
- La ficha `number=EM-00EFA5BB` conserva sus datos y su llave.

---

# Fase 122: Contratos de la retirada de Tuya

## Rutas eliminadas

- `POST /api/v1/tuya/webhook` -> 404 (ruta eliminada).
- `GET /dashboard-api/tuya-quota` -> eliminada.
- `POST /dashboard-api/battery-refresh` -> eliminada.
- `GET|POST /dashboard-api/simula/*` -> eliminadas.

## Cambios de forma

### `GET /dashboard-api/device-status`

- Se elimina el campo `tuya_cloud`.
- `state` puede ser `online|offline|unknown|retired`.
- `checked_via` puede ser `ZIGBEE|CAMERA|ESP32|RETIRED|NONE`.

### `POST /dashboard-api/ping-all-devices`

- Se elimina `verify_tuya` del cuerpo.
- Un device retirado devuelve `checked_via='RETIRED'`, `state='retired'`.

### `POST /almacen-api/sensors/refresh`

- Zigbee: `200 {ok:true, probed:false, reason:"zigbee_push", state}`.
- No Zigbee: `422 {ok:false, reason:"sensor_not_zigbee"}`.

### Altas y edición de devices

- `transport=TUYA` -> `422 tuya_transport_removed`.

## Compatibilidad histórica

`provider='TUYA'` sigue siendo válido al leer eventos antiguos. No se cambia
ningún enum de BD ni se borran filas.

---

# Fase 99: Contrato de reactivación de llaves

## `POST /api/v1/keys/{id}/reactivate`

- Ámbito: `keys:write`.
- Cuerpo: vacío (se ignora cualquier cuerpo enviado).
- Respuesta `200`:

```json
{
  "data": {
    "id": 42,
    "status": "ACTIVE",
    "effective_status": "ACTIVE",
    "revoked_at": null,
    "key_type": "QR",
    "valid_until": "2026-11-01 12:00:00.000",
    "qr_token": null
  }
}
```

- La credencial no se devuelve: un QR ya emitido sigue siendo válido; una ficha
  NFC vuelve a quedar `ASSIGNED` a la llave.
- Errores:

| HTTP | `error.code` | Motivo |
|---|---|---|
| 404 | `not_found` | La llave no existe |
| 422 | `not_revoked` | La llave no está `REVOKED` |
| 422 | `key_expired` | `valid_until` ya pasó |
| 422 | `worker_inactive` | El trabajador titular está de baja |
| 409 | `nfc_card_unavailable` | La ficha no existe, está deshabilitada o pertenece a otra llave |

- Forma del error: la misma que el resto de la API
  (`{"error":{"code":"...","message":"..."}}`).
- No se modifica ninguna otra ruta ni la forma de `GET /api/v1/keys`.

---

# Fase 92: Contratos del estado de conectividad por transporte

## `GET /dashboard-api/device-status?room_id=N`

Sin cambios de forma; semántica actualizada:

- `tuya_cloud`: `true` solo para `transport=TUYA`, o para filas legacy `transport=NULL` con
  `kind` en `PRESENCE|PROXIMITY|SWITCH`.
- `state`: `online|offline|unknown` (se mantiene).
- `online`: `true|false|null` (se mantiene).
- Aditivo por dispositivo:
  - `liveness_source`: `camera_probe|zigbee_availability|zigbee_push|tuya_probe|tuya_push|
    esp32_heartbeat|none`.
  - `liveness_reason`: `not_probed|stale|no_signal|missing_mapping|quarantine|unknown_transport|
    null`.
- `online_probed_at` pasa a significar «última verificación de conectividad» para cámara/Zigbee
  (Tuya conserva su semántica).

## `POST /dashboard-api/ping-all-devices`

Cuerpo:

```json
{"device_ids":[1,2,3],"verify_tuya":true,"verify_cameras":true}
```

- `verify_tuya` (existente): solo afecta a dispositivos de categoría Tuya.
- `verify_cameras` (nuevo, default `false`): ejecuta la sonda RTSP de las cámaras indicadas.
- Resultado por dispositivo (misma forma, valores nuevos):
  - Zigbee: `checked_via="ZIGBEE"`, estado calculado sin red.
  - Cámara: `checked_via="CAMERA"`, `state` = `online|offline|unknown`.
  - Tuya: `checked_via="TUYA"` (solo categoría Tuya).
  - ESP32: `checked_via="PULL"|"HEARTBEAT"`.
- Ningún dispositivo con `transport` distinto de Tuya ejecuta `GET /v1.0/iot-03/devices/{id}`.

## Availability Zigbee

- Topic: `<base>/availability`, payload `online|offline`.
- Persistencia: `devices.online_state` (`1|0`) y `devices.online_probed_at` (UTC).
- No genera evento de dominio ni modifica `iot_sessions`.

## Sonda de cámara

- Entrada: `meta_json.rtsp_url`.
- Sin `rtsp_url`, con `meta.enabled=false` o URL inválida → `unknown`, sin red.
- Timeout máximo: 3 s por cámara; fallback TCP 2 s si `ffprobe` no está disponible.
- Las credenciales de la URL no se incluyen en logs, errores ni respuestas.

## Errores

- `400` si falta `device_ids`.
- Un fallo de sonda no es error HTTP: se devuelve `state="unknown"` con `error` descriptivo.
- No se crean rutas nuevas.

---

# Fase 91: Contratos de la integración Zigbee aislada

## Límite

Esta fase amplía de forma **aditiva** el contrato F90. No cambia la forma de las rutas públicas
existentes ni introduce polling Tuya. Zigbee2MQTT y Mosquitto siguen siendo locales; el panel y la
API no exponen el broker.

## Configuración

| Variable | Default | Regla |
|---|---|---|
| `ZIGBEE_INGRESS_ENABLED` | `false` | Solo `true`/`1` inicia el ingreso MQTT. |
| `ZIGBEE_MQTT_HOST` | `127.0.0.1` | Host del broker. |
| `ZIGBEE_MQTT_PORT` | `1883` | Entero 1–65535. |
| `ZIGBEE_MQTT_TOPIC_PREFIX` | `zigbee2mqtt` | Prefijo suscrito. |
| `ZIGBEE_MQTT_CLIENT_ID` | `cerraduras-zigbee-ingress` | Sesión persistente; una instancia por id. |
| `ZIGBEE_MQTT_USERNAME` / `ZIGBEE_MQTT_PASSWORD_FILE` | — | Credenciales fuera de Git; nunca en `argv` ni logs. |
| `ZIGBEE_MAP_FILE` | `config/zigbee2mqtt-devices.json` | Mapa v2; debe existir y validar al habilitar. |
| `ZIGBEE_SPOOL_DIR` | `run/zigbee-spool` | Fuera de Git, permisos `0700`. |
| `ZIGBEE_SPOOL_MAX_AGE_SECONDS` | `86400` | Antigüedad máxima antes de backpressure. |
| `ZIGBEE_SPOOL_MAX_FILES` | `10000` | Límite de pendientes. |
| `ZIGBEE_SPOOL_MAX_BYTES` | `268435456` | Límite de bytes pendientes. |
| `ZIGBEE_SWITCH_TIMEOUT_SECONDS` | `5` | Espera de confirmación de estado. |
| `ZIGBEE_SWITCH_MAX_ATTEMPTS` | `2` | Intentos acotados; nunca bucle. |
| `ZIGBEE_PRESENCE_STALE_SECONDS` | `180` | Frescura por defecto; configurable por tipo de sala. |

Sin `ZIGBEE_INGRESS_ENABLED=true`, ni el ingreso ni el consumidor de spool escriben en dominio.
El mapa ausente, vacío o inválido hace fallar el arranque antes de conectar.

## Mapa v2

El ejemplo F90 de `contact` queda **derogado** por invertir la semántica observada. El mapa v2 es:

```json
{
  "version": 2,
  "devices": {
    "zigbee2mqtt/almacen-zb-puerta": {
      "external_id": "0xc09b9efffef431fb",
      "entities": {
        "contact": {"sensor": "PROXIMITY", "values": {"true": "OPEN", "false": "CLOSED"}}
      }
    },
    "zigbee2mqtt/almacen-zb-presencia": {
      "external_id": "0xa4c138b2a3c49dbe",
      "entities": {
        "presence": {"sensor": "PRESENCE", "values": {"true": "PRESENT", "false": "ABSENT"}}
      }
    },
    "zigbee2mqtt/almacen-zb-luz": {
      "external_id": "0xf044d3fffecd9e8e",
      "entities": {
        "state": {"sensor": "SWITCH", "values": {"ON": "ON", "OFF": "OFF"}}
      }
    }
  }
}
```

Reglas:

- `version` obligatoria; `1` sigue admitido solo para `contact`/`occupancy` legacy.
- Cada topic declara `external_id` y una tabla exhaustiva `values`.
- `contact` → `PROXIMITY` (`OPEN|CLOSED`), `presence` → `PRESENCE` (`PRESENT|ABSENT`),
  `state` → `SWITCH` (`ON|OFF`). Un `state` mapeado a `PROXIMITY` en v2 es inválido.
- `availability` se registra como diagnóstico `online|offline`; no genera evento de dominio.
- Los topics `*-oficina` se rechazan en el mapa productivo.
- JSON inválido, >64 KiB, topic no mapeado, valor no mapeado o dispositivo desconocido se
  descartan con diagnóstico sin mutar estado.

## Spool de entrada

Cada registro es un JSON con este contrato:

```json
{
  "schema": 1,
  "topic": "zigbee2mqtt/almacen-zb-puerta",
  "payload": "{\"contact\":true,\"linkquality\":150}",
  "payload_sha256": "<sha256-hex>",
  "qos": 1,
  "dup": false,
  "received_at": "2026-10-27T09:00:00.000Z",
  "attempts": 0,
  "bootstrap": false
}
```

- `received_at` es UTC con milisegundos y se fija al persistir, no al procesar.
- `bootstrap=true` identifica un mensaje retenido/recuperado al arrancar: actualiza el último
  valor conocido y **no** crea una transición.
- La escritura es atómica (`tmp` + `fsync` + `rename`). El ACK QoS 1 se emite después.
- El consumidor mueve el registro a `processed/` solo tras el éxito del dominio; tras el límite de
  reintentos pasa a `quarantine/`.
- Antigüedad, número y bytes están acotados. Al superar un límite se deja de confirmar; no se
  descarta silenciosamente.
- El replay requiere confirmación, conserva el original y marca la copia para auditoría.
- Garantía declarada: at-least-once broker→spool; la deduplicación de dominio evita efectos
  duplicados. No se declara exactly-once.

## Evento canónico interno

### Puerta y presencia

```json
{
  "device_external_id": "0xc09b9efffef431fb",
  "sensor": "PROXIMITY",
  "value": "OPEN",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "2026-10-27T09:00:00.000Z",
  "source_event_id": "z2m-<sha256-topic-payload-entity-received_at>",
  "meta": {
    "source": "zigbee2mqtt",
    "topic": "zigbee2mqtt/almacen-zb-puerta",
    "entity": "contact",
    "bootstrap": false
  }
}
```

- `source_event_id` incluye `received_at` con ms para no colapsar una transición real posterior.
  La idempotencia sigue en `IotSessionService`.
- `meta.bootstrap=true` no genera transición.
- `provider` es siempre `ZIGBEE2MQTT`.

### Luz

```json
{
  "device_external_id": "0xf044d3fffecd9e8e",
  "sensor": "SWITCH",
  "value": "ON",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "2026-10-27T09:00:00.000Z",
  "source_event_id": "z2m-<sha256>",
  "meta": {"source": "zigbee2mqtt", "topic": "zigbee2mqtt/almacen-zb-luz", "entity": "state"}
}
```

El evento `SWITCH` actualiza el estado confirmado del dispositivo y notifica al panel; no entra en
la máquina de estados de puerta/presencia ni crea visitas.

## Decisión de presencia

La API y la auditoría exponen de forma aditiva:

```json
{
  "mode": "camera_fusion|radar_door|radar_only_shadow|radar_only|mixed",
  "raw": "PRESENT|ABSENT|UNKNOWN",
  "state": "UNKNOWN|CANDIDATE_PRESENT|PRESENT_CONFIRMED|CANDIDATE_ABSENT|ABSENT_CONFIRMED",
  "confirmed": true,
  "evidence_score": 8,
  "reports": 4,
  "span_seconds": 7.2,
  "door_corroborated": false,
  "stale": false,
  "discard_reason": "uncorroborated|candidate|stale|null",
  "decided_at": "2026-10-27T09:00:07.200Z",
  "shadow": {
    "state": "PRESENT_CONFIRMED",
    "confirmed": true,
    "disagrees": false
  }
}
```

`shadow` solo aparece en `radar_only_shadow`. Solo `state=PRESENT_CONFIRMED` y `confirmed=true`
pueden generar `EV_PRESENT` en modos radar.

## Columnas de configuración

Añadidas de forma aditiva a `room_types`:

| Columna | Default | Regla |
|---|---|---|
| `presence_mode` | `camera_fusion` | Enum de los cuatro modos. |
| `presence_confirm_reports` | `3` | 1–20. |
| `presence_confirm_window_seconds` | `12` | 1–300. |
| `presence_min_span_seconds` | `6` | 0–300. |
| `presence_hold_seconds` | `20` | 0–600. |
| `presence_absent_reports` | `3` | 1–20. |
| `presence_absent_window_seconds` | `30` | 1–600. |
| `presence_door_window_seconds` | `90` | 0–600. |
| `presence_stale_seconds` | `180` | 30–86400. |

`almacenZigbee` se provisiona con `mixed`. `radar_only` requiere aprobación explícita tras la
aceptación.

## API aditiva

### Dispositivos y panel

- `GET /api/v1/devices`, `GET /api/v1/rooms/{id}/devices`, pack detail y
  `GET /dashboard-api/device-status` incluyen:
  - `transport`: `TUYA|ZIGBEE2MQTT|LOCAL|SIMULATED|UNKNOWN`.
  - `integration_status`: `{status, mapping_configured, last_signal_at,
    last_signal_age_seconds, reason}`.
- `POST /api/v1/devices/register` acepta `transport` opcional; default `UNKNOWN`.
- `PATCH /api/v1/devices/{id}` acepta `transport`.
- `GET/POST/PATCH /api/v1/rooms` y `POST /api/v1/rooms/{id}/apply-pack/{pack_id}` no cambian de
  forma. El panel usa `apply-pack`, no un `PATCH` de `pack_id`.

### Estado del almacén

`GET /almacen-api/state` añade:

```json
{
  "live": {
    "presence_decision": { "...": "contrato anterior" },
    "switch": {
      "state": "ON|OFF|UNKNOWN",
      "state_at": "2026-10-27T09:00:00.000Z",
      "transport": "ZIGBEE2MQTT",
      "confirmed": true,
      "pending_command": null
    }
  },
  "buffer": {
    "pending": 0,
    "quarantined": 0,
    "oldest_age_seconds": 0,
    "last_received_at": "2026-10-27T09:00:00.000Z",
    "last_processed_at": "2026-10-27T09:00:00.500Z"
  },
  "devices": [
    {"id": 1, "transport": "ZIGBEE2MQTT", "integration_status": {"status": "operational"}}
  ]
}
```

Los campos son aditivos; los clientes existentes ignoran lo que no conocen. El SSE incluye
`presence_decision`, `switch` y `buffer` en su fingerprint sin incluir edades que cambian cada
segundo.

## Control de luz

`POST /almacen-api/switch`

Request:

```json
{"state": "ON"}
```

- Resuelve el único `SWITCH` del pack de la sala activa.
- Usa el gateway del `transport` del dispositivo.
- Autorización: la misma que `POST /almacen-api/door/open`.
- Respuestas:
  - `200 {ok:true, state:"ON", confirmed:true, command_id}` cuando el estado ya está confirmado.
  - `202 {ok:true, state:"ON", confirmed:false, command_id}` cuando la orden se publicó y queda
    pendiente de confirmación.
  - `404` si la sala no tiene `SWITCH`.
  - `409` si el transporte no soporta control.
  - `503` si el transporte falla al publicar.
- No acepta `TOGGLE`. No hace polling. Un timeout deja la orden `unconfirmed` y se refleja en
  `pending_command`.

## Errores y diagnóstico

- El ingreso no responde por HTTP; registra métricas y estado en `api/run/zigbee-ingress-status.json`
  (sin secretos).
- El consumidor registra contadores de recibidos, procesados, descartados, duplicados,
  cuarentena, antigüedad y última entrega.
- Los motivos de descarte son estables y consultables: `unmapped_topic`, `unmapped_entity`,
  `unmapped_value`, `unknown_device`, `kind_mismatch`, `bootstrap`, `stale`, `uncorroborated`,
  `candidate`, `quarantine`.
- Ningún diagnóstico expone credenciales, payload completo de configuración ni claves de red.

## Endurecimiento del canal local (F91)

- `ALMACEN_MOTION_TOKEN` (vacío por defecto): si está configurado, `POST /almacen-api/motion`
  exige `X-Almacen-Motion-Token` y responde `403 motion_forbidden` si falta o no coincide.
- Sin token, solo se admite una petición directa desde `127.0.0.1`/`::1` sin
  `X-Forwarded-For`/`X-Real-IP`; en caso contrario `403 motion_auth_required`. Con reverse proxy
  debe configurarse el token.
- El spool usa directorios `0700` y ficheros `0600`. `--requeue` exige `--yes` y escribe
  `replay.log` con origen, destino, usuario y hash.
- Las credenciales MQTT no se pasan como argumentos ni se escriben en mapas, spool o logs.

## Compatibilidad y rollback

- El contrato F90 sigue válido para el worker legacy; F91 lo sustituye por ingreso con ACK
  posterior a persistencia.
- Desactivar un dispositivo Zigbee es retirar su entrada del mapa y su gateway de salida; no se
  borran auditoría, spool ni topología.
- Restaurar Tuya para un rol no cambia rutas ni cuerpos públicos.
- No se modifica `/live`, SSE, QR, reglas de salida ni el almacén existente salvo los campos
  aditivos indicados.

# Fase 90: Contrato del consumidor MQTT local

## Límite de contrato

Zigbee2MQTT publica en Mosquitto y un worker PHP opcional consume mediante `mosquitto_sub`. No se
publica ruta HTTP. El worker está **desactivado por defecto**; esta fase no instala ni inicia broker,
Zigbee2MQTT, systemd ni hardware. El prefijo/topic del fabricante se configura tras recibir los
equipos; no se codifican topics ni payloads de SNZB.

### Configuración del proceso

| Variable | Default | Regla |
|---|---|---|
| `ZIGBEE_MQTT_ENABLED` | `false` | Solo `true`/`1` habilita el consumo continuo. |
| `ZIGBEE_MQTT_HOST` | `127.0.0.1` | Host del broker local; sin conexión si el worker no está habilitado. |
| `ZIGBEE_MQTT_PORT` | `1883` | Entero 1–65535. |
| `ZIGBEE_MQTT_TOPIC_PREFIX` | `zigbee2mqtt` | Prefijo MQTT suscrito como `<prefix>/#`. |
| `ZIGBEE_MQTT_CLIENT_ID` | `cerraduras-zigbee-consumer` | Identificador de sesión persistente MQTT; una instancia activa por id. |
| `ZIGBEE_MQTT_MAP_FILE` | `config/zigbee2mqtt-devices.json` | Ruta JSON local; debe existir y validar al habilitar. |
| `MOSQUITTO_SUB_BIN` | `mosquitto_sub` | Cliente de línea de comandos Mosquitto >=1.6, validado solo al habilitar. |

El archivo de ejemplo `api/config/zigbee2mqtt-devices.example.json` tiene `devices` vacío y es solo
plantilla. Para habilitar consumo el mapa debe tener al menos un dispositivo; vacío o ausente falla
antes de conectar a MQTT/BD. Una entrada real declara el topic base y el `external_id` ya registrado:

```json
{
  "devices": {
    "zigbee2mqtt/<topic-descubierto>": {
      "external_id": "<external_id-registrado>",
      "entities": {
        "contact": {"sensor": "PROXIMITY", "values": {"true": "CLOSED", "false": "OPEN"}},
        "occupancy": {"sensor": "PRESENCE", "values": {"true": "PRESENT", "false": "ABSENT"}},
        "state": {"sensor": "PROXIMITY", "values": {"ON": "OPEN", "OFF": "CLOSED"}}
      }
    }
  }
}
```

Los valores del ejemplo son ilustrativos y solo son efectivos si se declaran por dispositivo; no
son defaults ni afirman semántica de un modelo. Cada entidad permitida debe declarar `sensor` y
tabla completa `values`; no se aceptan propiedades fuera de `contact`, `occupancy`, `state` ni
valores fuera del dominio (`PROXIMITY`: `OPEN|CLOSED`; `PRESENCE`: `PRESENT|ABSENT`). El parser
acepta valores JSON escalares solamente. `availability` en `<topic-base>/availability` admite
`online|offline` como diagnóstico y nunca genera evento de dominio. JSON inválido, >64 KiB, topic
no mapeado, property/value no mapeado o dispositivo desconocido se descarta sin mutación.

No se configuran credenciales de broker, TLS ni ACL en esta fase; antes de desplegar fuera del host/red de
confianza deben aprobarse junto con la ubicación definitiva del broker. No almacenar credenciales
en el mapa ni pasar datos sensibles como argumentos de proceso.

## Entrada canónica interna prevista

El adaptador solo podrá invocar el punto de entrada existente del dominio con un evento
normalizado equivalente a:

```json
{
  "device_external_id": "<identidad-descubierta>",
  "sensor": "PROXIMITY|PRESENCE",
  "value": "OPEN|CLOSED|PRESENT|ABSENT",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "<hora-de-recepción-ISO-8601-UTC-ms>",
  "source_event_id": "z2m-<sha256-topic-payload-entity-reception-second>",
  "meta": {
    "source": "zigbee2mqtt",
    "topic": "<topic-base>"
  }
}
```

- El mensaje de entrada se normaliza en cero o más eventos; cada entidad mapeada genera a lo sumo
  un evento. Hora de recepción UTC se usa como `occurred_at`, ya que no se presupone timestamp.
- `source_event_id` es SHA-256 determinista sobre topic, payload original, entidad y segundo de
  recepción UTC, prefijado `z2m-` (longitud <128). Reentregas en el mismo segundo colapsan; una
  transición posterior al mismo valor tiene identidad nueva. La huella del dominio sigue siendo
  la defensa contra duplicados dentro del segundo.
- La resolución de `device_external_id` sigue `device → pack → room`; el worker exige que `kind`
  registrado sea compatible con el sensor canónico y descarta el mapeo incompatible.
- `meta` conserva fuente/topic/entidad/valor mapeado, no el payload entero; el evento raw completo
  no se guarda en `presence_events`.
- `IotSessionService` mantiene sus garantías existentes: auditoría de todo evento, dedupe,
  orden temporal y descarte sin reversión de estado.
- API HTTP y worker reutilizan la fábrica de dominio compartida y conservan sus efectos post-commit.
  El worker no agrega clientes/lecturas REST Tuya; los actuadores ya configurados en Tuya siguen
  sujetos al comportamiento existente del servicio durante la coexistencia.
- El único proveedor nuevo es `ZIGBEE2MQTT` en `presence_events.provider` (migración aditiva).
- No existe contrato de polling de Tuya. Los dispositivos no migrados pueden seguir usando su
  ruta Tuya temporal; los migrados reciben eventos MQTT push.
- No cambia la forma de ninguna respuesta/ruta pública (`/live`, SSE, presencia, QR, almacén).

### Interfaz de prueba sin transporte

`php api/bin/zigbee-mqtt-worker.php --stdin --dry-run` consume líneas `topic<TAB>payload`, ejecuta
el mismo parser/mapa y emite solo eventos normalizados a stdout. No abre socket, no conecta PDO,
no requiere `mosquitto_sub` y no llama Tuya. El worker normal sin `--stdin` valida el flag disabled
antes de iniciar dependencias de transporte/BD.

### Reintento de transporte

El proceso vigila la salida de `mosquitto_sub`; al terminar/rechazar conexión espera backoff
determinista `min(2^(fallo-1), 30)` s y vuelve a ejecutarlo. El límite de 30 s evita ciclos rápidos;
fallos de parsing individuales no reinician MQTT. La policy se expone como función pura para tests.
La suscripción usa QoS 1 y sesión persistente (`-c` + client id); una instancia por id. El CLI puede
ACKear antes del commit de dominio: si PDO falla después del ACK, el evento no se puede recuperar de
la cola y requiere reconciliación. No se declara atomicidad entre broker y BD.

## Compatibilidad y rollback

La forma de `/live`, SSE, QR y reglas de salida no cambia en esta fase de software. Cada
migración futura debe poder desactivar solo la fuente Zigbee del dispositivo afectado y restaurar
la fuente Tuya anterior, conservando la evidencia recibida y el vínculo canónico.

## Contrato del paquete de despliegue aislado (F90)

### Límite

`deploy/zigbee/` es un proyecto Compose autónomo para Mosquitto y Zigbee2MQTT. No publica rutas
HTTP de la aplicación, no se integra en `start-all.sh`/`stop-all.sh`, no crea units systemd y no
se ejecuta en `oficina` como parte de esta entrega. Su salida pública es el propio paquete y su
README; no hay endpoint ni comando administrativo nuevo de la API hotelera.

### Variables de entorno

Todas viven en `deploy/zigbee/.env` (ignorado por Git) y se documentan en `.env.example` con
placeholders inválidos. No se admiten valores reales en el repositorio.

| Variable | Obligatoria | Default | Regla |
|---|---|---|---|
| `COMPOSE_PROJECT_NAME` | sí | — | Nombre único; usado por todos los comandos. |
| `MOSQUITTO_IMAGE` | sí | — | Imagen con tag o digest fijo; prohibido `latest`. |
| `Z2M_IMAGE` | sí | — | Imagen con tag o digest fijo; prohibido `latest`. |
| `MQTT_HOST_PORT` | sí | `1883` | Puerto host 1–65535, publicado solo en loopback. |
| `Z2M_UI_HOST_PORT` | sí | `8080` | Puerto host 1–65535, publicado solo en loopback. |
| `MQTT_USERNAME` | sí | — | Usuario MQTT no vacío. |
| `MQTT_PASSWORD` | sí | — | Secreto fuera de Git; el placeholder de ejemplo es inválido. |
| `ZIGBEE_ADAPTER_HOST` | sí | — | Host/IP del adaptador TCP; no se cablea ninguna IP. |
| `ZIGBEE_ADAPTER_PORT` | sí | `6638` | Puerto TCP del adaptador, 1–65535. |
| `MOSQUITTO_UID` / `MOSQUITTO_GID` | sí | `1883` / `1883` | Entero no `0`; inicial a confirmar con la imagen fijada. |
| `Z2M_UID` / `Z2M_GID` | sí | `1000` / `1000` | Entero no `0`; inicial a confirmar con la imagen fijada. |
| `TZ` | no | `UTC` | Zona horaria IANA de los contenedores. |
| `MIN_FREE_DISK_MB` | no | `2048` | Umbral de preflight para el directorio de datos. |
| `MOSQUITTO_CPUS` / `MOSQUITTO_MEM_LIMIT` | no | `1.0` / `256m` | Límites del broker. |
| `Z2M_CPUS` / `Z2M_MEM_LIMIT` | no | `1.0` / `512m` | Límites de Zigbee2MQTT. |

`deploy.sh` aborta si falta una variable obligatoria, si una imagen es `latest`, si el password
sigue siendo el placeholder, si el adaptador es el placeholder o si una plantilla/fichero de
contraseñas no existe. No imprime valores secretos.

### Invariantes del Compose

- `services` contiene exactamente `mosquitto` y `zigbee2mqtt`; el proyecto solo se invoca con
  `-p "$COMPOSE_PROJECT_NAME"`.
- Puertos publicados por defecto: `"127.0.0.1:${MQTT_HOST_PORT}:1883"` y
  `"127.0.0.1:${Z2M_UI_HOST_PORT}:8080"`.
- `restart: unless-stopped`, `cap_drop: [ALL]`, `no-new-privileges`, límites de CPU/memoria/PIDs,
  logs `json-file` con rotación, `read_only: true` y `tmpfs` mínimos.
- `user: "${MOSQUITTO_UID:-1883}:${MOSQUITTO_GID:-1883}"` y
  `user: "${Z2M_UID:-1000}:${Z2M_GID:-1000}"`; nunca `root` ni UID/GID `0`.
- Prohibidos: modo privilegiado, red del host, namespaces PID/red del host y montajes de `/`,
  `/dev`, socket Docker o home completo.
- Los únicos bind mounts son: configuración Mosquitto en solo lectura,
  `./data/mosquitto/data`, y `./data/zigbee2mqtt`.
- Healthchecks propios: Mosquitto responde en su listener; Zigbee2MQTT responde en su UI local.
  No se usan healthchecks que muten datos de dominio.

### Contrato de las plantillas

`mosquitto/mosquitto.conf.example` declara `persistence true`, autenticación obligatoria,
`password_file /run/secrets/mqtt_passwd`, listener interno y `log_dest stdout`.

`zigbee2mqtt/configuration.yaml.example` declara:

```yaml
permit_join: false
mqtt:
  server: mqtt://mosquitto:1883
serial:
  adapter: ember
  port: tcp://${ZIGBEE_ADAPTER_HOST}:${ZIGBEE_ADAPTER_PORT}
  baudrate: 115200
  rtscts: false
frontend:
  port: 8080
  host: 0.0.0.0
```

`host: 0.0.0.0` es solo dentro del contenedor; la publicación en el host sigue siendo loopback.
No se incluyen modelos, entidades ni topics de dispositivos. `permit_join` debe permanecer en
`false` salvo emparejamiento explícito y temporal del operador.

### Contrato de los scripts

Todos usan `set -eu`, resuelven su raíz desde su propio directorio y no dependen del directorio
de trabajo actual. Todos aceptan opcionalmente `--env-file <ruta>` donde aplica y nunca imprimen
valores de secretos. Códigos: `0` éxito, `1` validación/entorno, `2` uso incorrecto.

- `preflight.sh`: solo lectura. Comprueba Docker y Compose v2, espacio libre, puertos host,
  TCP del adaptador, colisión de proyecto, UID/GID numéricos no-root y propietarios esperados de
  `data/`/`passwd`. Falla cerrado; no instala, no reinicia ni modifica propietarios.
- `deploy.sh`: valida `.env`, imágenes, plantillas, contraseñas y UID/GID; ejecuta preflight;
  como root crea/ajusta directorios 700 con owner configurado y `passwd` `0400`; sin root valida
  que ya lo sean o aborta. Copia plantillas solo si faltan y renderiza la configuración inicial
  de Zigbee sin sobrescribirla; lanza únicamente `docker compose -p <proyecto> up -d`. No imprime
  secretos.
- `verify.sh`: consulta estado/salud, listeners, hace una publicación/suscripción MQTT temporal
  en un topic de verificación con QoS 1 y revisa logs recientes contra el secreto. No modifica el
  sistema ni reinicia servicios.
- `backup.sh [--output-dir DIR]`: crea `zigbee-backup-<UTC>.tar.gz` y `.sha256` con permisos
  restrictivos; incluye `data/zigbee2mqtt` y la configuración Mosquitto. No imprime contenido.
- `restore.sh <archivo.tar.gz> <destino-nuevo>`: valida hash si existe, rechaza rutas absolutas o
  `..`, exige confirmación explícita y extrae solo en un destino nuevo. No toca datos vivos ni
  ejecuta `chown`; advierte de reajustar los propietarios de `data/` a los UID/GID configurados.
- `rollback.sh [--yes]`: ejecuta el `down` del proyecto Compose y conserva volúmenes/datos. La
  eliminación de datos queda fuera del comportamiento por defecto.

### Formato de backup

El archivo contiene rutas relativas (`data/zigbee2mqtt/...`, `data/mosquitto/config/...`) y
puede incluir `secret.yaml`, `database.db`, `configuration.yaml`, `coordinator_backup.json` y el
fichero de contraseñas. Por ello el directorio `backups/` y los archivos `*.tar.gz`/`*.sha256`
están ignorados por Git. El hash se calcula sobre el archivo comprimido; el restore verifica el
hash cuando el `.sha256` acompañante existe.

## Entidades MQTT observadas en el banco (F90, 2026-10-26)

Este bloque es **evidencia de lo observado**, no el mapping definitivo del worker. La integración
en el dominio sigue pendiente y no se ha añadido ninguna ruta HTTP nueva.

| Dispositivo | Topic de estado | Entidades y semántica observada |
|---|---|---|
| `puerta-oficina` | `zigbee2mqtt/puerta-oficina` | `contact=false` cerrado, `contact=true` abierto; `tamper` tapa; `battery`, `battery_low`, `voltage`, `linkquality`, `update` |
| `presencia-oficina` | `zigbee2mqtt/presencia-oficina` | `presence` booleano; `illuminance` lx; `target_distance` m (0 en todas las muestras); `radar_sensitivity`, `minimum_range`, `maximum_range`, `detection_delay`, `fading_time`, `linkquality` |
| `luz-oficina` | `zigbee2mqtt/luz-oficina` | `state` `ON`/`OFF`; `power_on_behavior` `off|on|toggle|previous`; `linkquality`, `update` |

Topics de comando/consulta:

- Relé: `zigbee2mqtt/luz-oficina/set` con `{"state":"ON"}` o `{"state":"OFF"}`. La respuesta de
  estado llega por el topic de estado; un `PUBACK` no prueba cambio físico.
- Sensores: `zigbee2mqtt/<friendly_name>/get` para atributos que lo admitan; no se asume que
  `contact` o `presence` sean consultables (la ficha Z2M indica que no lo son).
- Disponibilidad: `zigbee2mqtt/<friendly_name>/availability` (`online`/`offline`), diagnóstico;
  no equivale a ausencia física.
- Emparejamiento: `zigbee2mqtt/bridge/request/permit_join` con `{"time":254}` para abrir y
  `{"time":0}` para cerrar; renombrado con `zigbee2mqtt/bridge/request/device/rename`.

El contrato de integración definitivo (mapping a `PROXIMITY`/`PRESENCE`/`SWITCH`, deduplicación,
orden y entrega al `IotSessionService`) se aprobará tras la caracterización y no se deduce de
esta tabla.

# Fase 1: Robustez firmware ESP32 QR Reader

## Endpoints usados por el ESP32

Estos contratos ya existen en la API. Se documentan aquí solo para referencia.

### 1. Validación QR
```
POST /api/v1/qr/validate
Header:  X-API-Key: <API_KEY>
Header:  Content-Type: application/json
Body:    {"qr_text":"<token>","device_id":"<chipId>"}
Response 200: {"allow":true,"stay_id":<int>,"room_id":<int>,"action":"open"}
Response 403: {"error":{"code":"qr_invalid_signature|qr_expired|...","message":"..."}}
```

### 2. Health check
```
GET /api/v1/health
Response 200: {"status":"ok"}
```

#### 2.1 Deep health check
```
GET /api/v1/health/deep
Response 200: {
  "status": "healthy|degraded",
  "time": "<iso8601-utc-ms>",
  "checks": {
    "database":      {"status":"ok|error", ...},
    "outbox_failed": {"status":"ok|warning","count":<int>,"note":"<string|null>"},
    "outbox_dead":   {"status":"ok|warning","count":<int>,"note":"<string|null>"},
    "workers":       {"<nombre>":"running|stopped"},
    "ws_vb6":        "reachable|unreachable",
    "battery":       {"status":"ok|warning|error", ...},
    "circuit_breaker": { ... }
  }
}
```

- `outbox_failed`: items `FAILED` con más de 1 h sin resolverse (reintentables). Si `count > 0`,
  `status='warning'` y el chequeo **degrada** el servicio (`overall.status='degraded'`).
- `outbox_dead` (N6 / RF-60): items en la cola muerta (`status='DEAD'`, venenos 4xx que nunca se
  aceptarán). `status='ok'` si `count == 0`, `'warning'` si `count > 0`. Es **informativo**: no
  altera `allOk` y por tanto **no degrada** `overall.status`. El `note` indica
  `"<N> mensajes en cola muerta; reintentar desde el panel"`.
- El endpoint siempre responde HTTP 200; la salud se expresa en el campo `status`.

### 2.2 Reintento manual de un item de outbox
```
POST /admin/outbox/{id}/retry
Response 200: {"retried":true}
Response 404: {"error":{"code":"not_found","message":"Outbox item not found"}}
```

- Acepta cualquier item (`PENDING`, `FAILED` o `DEAD`): reinicia `status='PENDING'`, `attempts=0`,
  `last_error=NULL`, `next_attempt_at=now`. Es la vía de recuperación de la cola muerta.

### 3. Device heartbeat
```
POST /dashboard-api/device-heartbeat
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>","sub_kinds":["RPI","SCANNER","LOCK"]}
Response 200: {"ok":true,"has_pending_commands":false}
```

### 4. Blink light (solo en WiFi nueva)
```
POST /dashboard-api/blink-light
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>"}
Response 200: {"ok":true}
```

### 5. Identify button
```
POST /api/v1/devices/identify
Header:  X-API-Key: <API_KEY>
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>","state":true|false}
Response 200: {"ok":true}
```

### 6. Pending commands (F33)
```
GET /dashboard-api/pending-command?external_id=<chipId>
Response 200: {"id":<int>,"command":"check",...}
```

### 7. Command result (F33)
```
POST /dashboard-api/command-result
Header:  Content-Type: application/json
Body:    {"command_id":<int>,"external_id":"<chipId>","results":{"RPI":true,"SCANNER":true|false,"LOCK":true|false}}
Response 200: {"ok":true}
```

## Contratos internos del firmware

### Variables de configuración (sin cambios)
- `API_BASE_URL` = `"http://92.113.151.136:8080"`
- `API_KEY` = `"<API_KEY>"`
- `RELAY_PIN` = 16, `OPEN_DURATION_MS` = 3000
- `LED_PIN` = 2, `LED_ON_MS` = 4500
- `IDENTIFY_PIN` = 4
- Heartbeat cada 30000ms

### Variables globales nuevas (no expuestas externamente)
| Variable | Tipo | Default |
|----------|------|---------|
| `relayOffAt` | `unsigned long` | `0` |
| `relayPulsing` | `bool` | `false` |
| `ledOffAt` | `unsigned long` | `0` |
| `wifiDownSince` | `unsigned long` | `0` |

### Watchdog
- Timeout: 60 segundos
- Librería: `esp_task_wdt.h` (incluida en ESP32 Arduino core)
- Configuración inicial en `setup()`. La firma de `esp_task_wdt_init()` cambió entre cores:
  - Core ≥3 (IDF 5.x): `esp_task_wdt_config_t{timeout_ms=60000, idle_core_mask=0, trigger_panic=true}` → `esp_task_wdt_init(&cfg)` (timeout 60s, reinicio automático al expirar).
  - Core 2.x legado (IDF 4.x): `esp_task_wdt_init(60, true)`.
  - El sketch usa un `#if ESP_ARDUINO_VERSION_MAJOR >= 3` para cubrir ambos.
- `esp_task_wdt_reset()` — llamado al inicio de cada `loop()`

---

# Fase 35: Detección de anomalías en el flujo de sensores

## 1. Tipos de anomalía (enum)

| Código | Nombre | Severidad | Disparador |
|--------|--------|-----------|------------|
| `A1` | `presence_without_door_open` | `HIGH` | PRESENCE=PRESENT sin PROXIMITY=OPEN previo |
| `A2` | `presence_without_stay` | `HIGH` | PRESENCE=PRESENT en room sin stay activo |
| `A3` | `door_open_without_qr` | `CRITICAL` | PROXIMITY=OPEN sin QR validado ni stay |
| `A4` | `presence_without_door_activity` | `HIGH` | PRESENCE prolongada sin eventos de puerta |
| `A5` | `exited_without_door_open` | `MEDIUM` | stay → EXITED sin PROXIMITY=OPEN de salida |
| `A6` | `presence_after_exit` | `HIGH` | PRESENCE tras stay EXITED |
| `A7` | `door_open_without_presence` | `MEDIUM` | door OPEN + absence sostenida >120s |
| `A8` | `sensor_flapping` | `LOW` | ≥5 transiciones del mismo sensor en 30s |

## 2. Estados de anomalía

| Estado | Significado | Transiciones válidas |
|--------|-------------|---------------------|
| `OPEN` | Detectada, no revisada | → `ACKNOWLEDGED`, → `DISMISSED` (auto) |
| `ACKNOWLEDGED` | Revisada por un operador | → `DISMISSED` (auto) |
| `DISMISSED` | Cerrada (condición resuelta o reconocida y resuelta) | terminal |

## 3. API endpoints

### 3.1 Listar anomalías

```
GET /api/v1/anomalies
Header: X-API-Key: <ADMIN-CLI>
Query params:
  room_id     (int, optional)    — filtrar por habitación
  anomaly_type (string, optional) — filtrar por tipo (A1..A8)
  severity    (string, optional) — LOW, MEDIUM, HIGH, CRITICAL
  status      (string, optional) — OPEN, ACKNOWLEDGED, DISMISSED (default: OPEN)
  limit       (int, default 50)
  offset      (int, default 0)

Response 200:
{
    "data": [
        {
            "id": 42,
            "room_id": 3,
            "room_code": "101",
            "stay_id": 15,
            "anomaly_type": "A1",
            "severity": "HIGH",
            "status": "OPEN",
            "context_data": {
                "door_state": "CLOSED",
                "presence_state": "PRESENT",
                "stay_status": "OCCUPIED",
                "first_entry_at": "2026-07-25T10:00:00.000Z",
                "last_open_at": null
            },
            "detected_at": "2026-07-25T10:30:00.000Z",
            "acknowledged_at": null,
            "acknowledged_by": null,
            "dismissed_at": null,
            "dismissed_by": null
        }
    ],
    "meta": {
        "total": 1,
        "limit": 50,
        "offset": 0
    }
}
```

### 3.2 Reconocer anomalía

```
POST /api/v1/anomalies/{id}/acknowledge
Header: X-API-Key: <ADMIN-CLI>
Body: (opcional) {"actor": "operador@hotel.com"}

Response 200:
{
    "ok": true,
    "anomaly": { ... }  // anomalía con status=ACKNOWLEDGED
}

Response 404:
{"error":{"code":"anomaly_not_found","message":"Anomaly not found"}}

Response 409:
{"error":{"code":"anomaly_not_open","message":"Anomaly is not in OPEN status"}}
```

### 3.3 Anomalías en RoomLive

El endpoint existente `GET /api/v1/rooms/{id}/live` incluye anomalías activas. Ver §6 del design.

### 3.4 Dismiss automático

No tiene endpoint público. El worker `anomaly-scanner.php` evalúa periódicamente y transiciona `OPEN → DISMISSED` cuando la condición deja de cumplirse.

## 4. Contratos internos

### 4.1 `AnomalyDetector` (interfaz PHP)

```php
interface AnomalyDetector {
    /**
     * @return AnomalyResult|null — null si no se detecta anomalía
     */
    public function detect(
        IotSession $session,
        PresenceEvent $trigger,
        ?Stay $stay
    ): ?AnomalyResult;
}
```

### 4.2 `AnomalyResult` (DTO)

```php
class AnomalyResult {
    public function __construct(
        public readonly string $type,        // 'A1'..'A8'
        public readonly string $severity,    // 'LOW','MEDIUM','HIGH','CRITICAL'
        public readonly array  $contextData, // snapshot del estado IoT
    ) {}
}
```

### 4.3 `AnomalyService` (interfaz)

```php
interface AnomalyServiceInterface {
    /** Evalúa y persiste anomalías disparadas por un evento de sensor */
    public function detectAndPersist(
        IotSession $session,
        PresenceEvent $trigger,
        ?Stay $stay
    ): array; // retorna Anomaly[] creadas

    /** Marca anomalía como reconocida por un operador */
    public function acknowledge(int $anomalyId, string $actor): void;

    /** Cierra automáticamente anomalías cuya condición ya no se cumple */
    public function autoResolve(int $roomId): void;

    /** Lista anomalías con filtros */
    public function findAll(array $filters): array;
}
```

### 4.4 Umbrales configurables

| Parámetro | Default | Descripción |
|-----------|---------|-------------|
| `A3_QR_WINDOW_SECONDS` | 30 | Ventana hacia atrás para buscar QR validado |
| `A4_ABSENCE_OF_DOOR_HOURS` | 2 | Horas sin evento PROXIMITY para A4 |
| `A5_EXIT_DOOR_GAP_HOURS` | 2 | Antigüedad máxima de last_open_at para considerar salida normal |
| `A7_MAX_OPEN_ABSENT_SECONDS` | 120 | Tiempo máximo de puerta abierta sin presencia |
| `A8_FLAPPING_THRESHOLD` | 5 | Número de transiciones para considerar flapping |
| `A8_FLAPPING_WINDOW_SECONDS` | 30 | Ventana de tiempo para contar transiciones |

---

# Fase 36: Monitoreo de batería del sensor de puerta MC400D

## 1. Nuevo endpoint: Refresco de batería bajo demanda

### 1.1 POST /dashboard-api/battery-refresh

```
POST /dashboard-api/battery-refresh
Content-Type: application/json
Body:    {"device_id": <int>}

Response 200:
{
  "ok": true,
  "device_id": 5,
  "kind": "PROXIMITY",
  "battery_pct": 87,
  "state": "normal"
}

Response 400: {"error": "device_id required"}
Response 404: {"error": "Device not found"}
Response 502: {"ok":false, "error": "Tuya API error: ..."}
```

**Estados de batería (`state`)**:

| Valor | Condición |
|-------|-----------|
| `"normal"` | `battery_pct > 20` |
| `"low"` | `10 < battery_pct <= 20` |
| `"critical"` | `battery_pct <= 10` |
| `"unknown"` | `battery_pct IS NULL` |

**Comportamiento**:
1. Busca el dispositivo por `device_id`
2. Llama a Tuya API: `GET /v1.0/iot-03/devices/{external_id}/status`
3. Extrae DP `battery_percentage` de la respuesta
4. Persiste en `devices.battery_pct`
5. Retorna el valor y estado clasificado

## 2. Endpoints modificados

### 2.1 GET /dashboard-api/device-status?room_id=N

**Nuevo campo en cada dispositivo**:
```json
{
  "devices": [
    {
      "id": 3,
      "kind": "PROXIMITY",
      "external_id": "bf4c7e7d2cef28cea2nkwk",
      "label": "Sensor Puerta",
      "last_seen_at": "2026-07-28 12:00:00.000",
      "online": true,
      "battery_pct": 87,
      "meta": {...}
    }
  ]
}
```

### 2.2 GET /dashboard-api/pack-detail?pack_id=N

**Mismo cambio**: campo `battery_pct` añadido a cada dispositivo.

### 2.3 GET /api/v1/rooms/{id}/live

**Nuevo campo en la respuesta**:
```json
{
  "room_id": 1,
  ...
  "battery": {
    "device_id": 3,
    "kind": "PROXIMITY",
    "label": "Sensor Puerta",
    "pct": 87,
    "state": "normal"
  }
}
```

El campo `battery` solo se incluye si la habitación tiene un dispositivo `PROXIMITY` en su pack asignado. Si no hay dispositivo o no tiene pack, el campo es `null`.

---

# Fase 37: Vista de anomalías con filtro de estado

## 1. API — endpoint modificado

### 1.1 GET /api/v1/anomalies — nuevo valor de status

El query param `status` ahora acepta un valor adicional:

| Valor | Comportamiento |
|-------|---------------|
| `OPEN` | Solo anomalías pendientes (default) |
| `ACKNOWLEDGED` | Solo anomalías reconocidas |
| `DISMISSED` | Solo anomalías descartadas |
| `ALL` | Todas las anomalías, sin filtro de estado |
| (no enviado) | Igual que `OPEN` (retrocompatibilidad) |

El resto de parámetros (`room_id`, `anomaly_type`, `severity`, `limit`, `offset`) no cambian.

## 2. Repositorio — nuevo método

### 2.1 `AnomalyRepositoryInterface::findResolvableForRoom()`

```php
/**
 * Find all resolvable (OPEN + ACKNOWLEDGED) anomalies for a room.
 * Used by anomaly-scanner worker to auto-dismiss anomalies whose
 * triggering condition has cleared.
 *
 * @return list<Anomaly>
 */
public function findResolvableForRoom(int $roomId): array;
```

## 3. Frontend — contrato visual

### 3.1 Badges de estado

| Estado | Clase CSS | Color |
|--------|-----------|-------|
| OPEN / Pendiente | `status-open` | Rojo (#ff5252) |
| ACKNOWLEDGED / Reconocida | `status-acked` | Naranja (#ff9100) |
| DISMISSED / Descartada | `status-dismissed` | Verde (#69f0ae) |

### 3.2 Columna de acción

- **OPEN**: botón "✓ Reconocer" que llama a `POST /api/v1/anomalies/{id}/acknowledge`
- **ACKNOWLEDGED**: texto "por {acknowledged_by} · {acknowledged_at}"
- **DISMISSED**: texto "por {dismissed_by} · {dismissed_at}"


---
# Fase 38: Workers — Trabajadores del hotel con QR maestro

## 1. Workers CRUD

### 1.1 Listar trabajadores
```
GET /api/v1/workers?role_id=1&active=true
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 1,
      "name": "María García",
      "role": {"id": 1, "name": "Limpieza"},
      "active": true,
      "current_room": null,
      "last_access_at": "2026-08-05 10:30:00.000",
      "sessions_today": 5,
      "created_at": "2026-01-15 08:00:00.000"
    }
  ],
  "meta": {"total": 1}
}
```

### 1.2 Crear trabajador
```
POST /api/v1/workers
Header: X-API-Key: <ADMIN-CLI>
Body:
{
  "name": "María García",
  "role_id": 1,
  "notes": "Turno mañana"
}
Response 201:
{
  "data": {
    "id": 1,
    "name": "María García",
    "role": {"id": 1, "name": "Limpieza"},
    "active": true,
    "qr_token": "eyJhbGciOi...worker_jwt...",   <-- solo aquí
    "notes": "Turno mañana",
    "created_at": "2026-08-05 10:00:00.000"
  }
}
Response 422 (validación): {"error": {"code": "validation_error", "message": "..."}}
```

### 1.3 Ver trabajador
```
GET /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "id": 1,
    "name": "María García",
    "role": {"id": 1, "name": "Limpieza"},
    "active": true,
    "current_room": {"id": 3, "code": "H-103"},
    "notes": "Turno mañana",
    "created_at": "...",
    "updated_at": "..."
  }
}
```

### 1.4 Editar trabajador
```
PATCH /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Body: {"name": "María G.", "role_id": 2, "notes": "..."}
Response 200: {"data": {...}}
```

### 1.5 Desactivar trabajador
```
DELETE /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {"id": 1, "active": false, "qr_revoked": true}}
Response 404: {"error": {"code": "not_found", "message": "Worker not found"}}
```

### 1.6 Regenerar QR
```
POST /api/v1/workers/1/qr
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "id": 1,
    "qr_token": "eyJhbGciOi...new_worker_jwt...",
    "message": "QR regenerado. El token anterior ha sido revocado."
  }
}
```

### 1.7 Sesiones del trabajador
```
GET /api/v1/workers/1/sessions?from=2026-08-01&to=2026-08-05&room_id=3&limit=50
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 42,
      "room": {"id": 3, "code": "H-103"},
      "entered_at": "2026-08-05 09:15:00.000",
      "exited_at": "2026-08-05 10:05:00.000",
      "duration_minutes": 50,
      "exit_kind": "DOOR_EVENT"
    }
  ],
  "meta": {"total": 1}
}
```

### 1.8 Workers dentro ahora
```
GET /api/v1/workers/inside
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "worker": {"id": 1, "name": "María García", "role": "Limpieza"},
      "room": {"id": 3, "code": "H-103"},
      "entered_at": "2026-08-05 11:30:00.000",
      "duration_minutes": 15
    }
  ]
}
```

## 2. Validación QR worker

### 2.1 Validar QR y abrir puerta
```
POST /api/v1/workers/qr/validate
Header: X-API-Key: <SCANNER-KEY>
Body:
{
  "token": "eyJhbGciOi...worker_jwt...",
  "room_id": 3,
  "device_id": "ESP32-SCAN-A001"
}
Response 200:
{
  "ok": true,
  "worker": {"id": 1, "name": "María García"},
  "worker_session_id": 42,
  "action": "open"
}
Response 403 (qr_revoked):
{
  "error": {"code": "qr_revoked", "message": "Worker QR no longer valid"}
}
Response 403 (access_denied):
{
  "error": {"code": "access_denied", "message": "Worker role cannot access this room type"}
}
Response 409 (already_inside):
{
  "error": {"code": "already_inside", "message": "Worker already has an active session in this room"}
}
```

## 3. Worker Roles CRUD

### 3.1 Listar roles
```
GET /api/v1/worker-roles
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 1,
      "name": "Limpieza",
      "description": "Personal de limpieza de habitaciones",
      "room_types": [{"id": 1, "code": "ESTANDAR"}, {"id": 2, "code": "SUITE"}],
      "workers_count": 3,
      "created_at": "..."
    }
  ]
}
```

### 3.2 Crear rol
```
POST /api/v1/worker-roles
Header: X-API-Key: <ADMIN-CLI>
Body:
{
  "name": "Limpieza",
  "description": "Personal de limpieza",
  "room_type_ids": [1, 2]
}
Response 201: {"data": {"id": 1, ...}}
Response 422: {"error": {"code": "validation_error", "message": "room_type_ids must be an array"}}
```

### 3.3 Ver rol
```
GET /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {...}}
```

### 3.4 Editar rol
```
PATCH /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Body: {"name": "Limpieza General", "room_type_ids": [1, 2, 3]}
Response 200: {"data": {...}}
```

### 3.5 Eliminar rol
```
DELETE /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {"id": 1, "deleted": true}}
Response 409: {"error": {"code": "role_in_use", "message": "Cannot delete: N workers assigned"}}
```

## 4. Ocupación en tiempo real

### 4.1 Ocupantes de habitación
```
GET /api/v1/rooms/3/occupants
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "room": {"id": 3, "code": "H-103"},
    "occupants": [
      {"type": "guest", "id": 101, "name": "Juan Pérez", "entered_at": "...", "duration_minutes": 45},
      {"type": "worker", "id": 42, "name": "María García", "role": "Limpieza", "entered_at": "...", "duration_minutes": 15}
    ]
  }
}
```

## 5. Access events — nuevo kind

### 5.1 WORKER_EXIT
```
{
  "kind": "WORKER_EXIT",
  "room_id": 3,
  "worker_session_id": 42,
  "result": "OK",
  "provider": "TUYA",
  "meta_json": {"exit_kind": "EXIT_RULE", "worker_id": 1}
}
```

## 6. Frontend — contratos visuales

### 6.1 Worker badge en dashboard

Estado | Clase CSS | Color
--- | --- | ---
Activo | `worker-active` | Verde (#69f0ae)
Inactivo | `worker-inactive` | Gris (#9e9e9e)
Dentro de habitación | `worker-inside` | Azul (#448aff)
Alerta activa | `worker-alert` | Rojo (#ff5252)

### 6.2 Componentes panel

- **WorkerRow**: nombre, rol badge, status badge, última acción, ubicación actual, acciones (editar, desactivar, regenerar QR)
- **WorkerDetail**: tabs: Historial | Métricas | Alertas
- **RoleForm**: nombre, descripción, checklist de room_types con toggle
- **WorkerQRModal**: modal con QR token (solo en creación/regeneración), botón copiar
- **WorkerAlertsBadge**: badge numérico en navbar con dropdown de alertas activas

---

# Fase 39: Identificación de fábrica integrada en ESP32 productivo

## 1. Registro de fábrica

### 1.1 Anunciar ESP32

```text
POST /api/v1/factory-devices/announce
Header: X-API-Key: <FACTORY_DEVICE_KEY>
Header: Content-Type: application/json
Body: { "chip_id": "a1b2c3d4e5f6" }
```

El `chip_id` es exactamente la representación lowercase, sin separadores, de los
6 bytes de `ESP.getEfuseMac()` (12 caracteres hexadecimales). La operación es
idempotente por `chip_id`.

Primera aceptación:

```json
{
  "data": {
    "id": 12,
    "chip_id": "a1b2c3d4e5f6",
    "status": "PENDING",
    "first_announced_at": "2026-08-26 10:00:00.000",
    "last_announced_at": "2026-08-26 10:00:00.000",
    "claimed_at": null,
    "claimed_by": null,
    "device_id": null
  },
  "created": true
}
```

La primera aceptación devuelve `201`. Un reintento o anuncio repetido devuelve
`200`, `created: false` y el registro existente. Si ya está `CLAIMED`, conserva
`status`, `claimed_at` y `claimed_by`; nunca se rebaja ni se duplica.

Errores: `400` para `chip_id` ausente o inválido y `401/403` para autenticación
o autorización inválida.

### 1.2 Listar pendientes para el panel

```text
GET /api/v1/factory-devices?status=PENDING
Header: X-API-Key: <ADMIN-CLI>

Response 200:
{
  "data": [
    {
      "id": 12,
      "chip_id": "a1b2c3d4e5f6",
      "status": "PENDING",
      "first_announced_at": "2026-08-26 10:00:00.000",
      "last_announced_at": "2026-08-26 10:00:00.000",
      "device_id": null
    }
  ]
}
```

El filtro acepta `PENDING`, `CLAIMED` o `ALL`; el panel usa `PENDING` para la
cola de equipos por reclamar.

### 1.3 Reclamar equipo

```text
POST /api/v1/factory-devices/12/claim
Header: X-API-Key: <ADMIN-CLI>
Header: Content-Type: application/json
Body: {}

Response 200:
{
  "data": {
    "id": 12,
    "chip_id": "a1b2c3d4e5f6",
    "status": "CLAIMED",
    "claimed_at": "2026-08-26 10:05:00.000",
    "claimed_by": "<operator-id>",
    "device_id": 34
  }
}
```

El actor se obtiene de la identidad autenticada del panel. Repetir el claim
sobre un registro `CLAIMED` devuelve `200` con el estado persistente y no cambia
el actor ni la fecha. El primer claim crea o vincula, en la misma transacción,
un `devices.kind=RPI` con `external_id=chip_id`, `pack_id=null` y `room_id=null`,
y guarda su id en `factory_devices.device_id`. Un identificador inexistente
devuelve `404`.

## 2. Contrato firmware integrado

- El único sketch F39 es `docs/esp32-qr-reader/scanner-relay-prod.ino`; no hay
  contrato para `factory-identification.ino` ni otro firmware aislado.
- `chip_id` son los 6 bytes de `ESP.getEfuseMac()`, serializados como 12
  caracteres hexadecimales lowercase sin separadores.
- WiFiManager/NVS conservan su contrato productivo actual. Al detectar WiFi,
  el scheduler integrado anuncia automáticamente sin requerir GPIO4, QR,
  habitación o acción humana.
- Mientras `status=PENDING`, programa reintentos periódicos acotados. Ante
  timeout/error, programa el siguiente intento y continúa el loop; no bloquea
  QR, USB, relé, GPIO4, watchdog, heartbeat ni command queue.
- Ante `status=CLAIMED`, deshabilita anuncios solo en RAM hasta el final de ese
  arranque. No persiste `factory_claimed` ni otro estado autoritativo en NVS.
  En el siguiente boot, reflasheo o NVS wipe vuelve a anunciar para consultar
  el backend, que decide el estado.
- F39 no altera el comportamiento de QR, relé, GPIO4, heartbeat, locks,
  sensores, sesiones, habitaciones o estancias.

## 3. Estados persistentes

| Estado | Entrada | Anuncio posterior | Acción válida |
|--------|---------|-------------------|---------------|
| `PENDING` | primer anuncio | permanece `PENDING`; firmware reintenta durante el boot | claim manual |
| `CLAIMED` | claim manual | permanece `CLAIMED`; firmware detiene anuncio solo durante ese boot | claim idempotente, sin cambio |

---

# Fase 40: Credenciales individuales ESP32

## Correcciones de provisioning y claim

El claim es indivisible: crea o vincula exactamente un `RPI` por `external_id=chip_id` y exactamente un `api_client` por `device_id`; ningún cliente puede quedar huérfano. Después de eliminar `factory_devices`, repetir el claim devuelve `200` con `CLAIMED` reconstruido desde RPI/auditoría, sin cambiar actor/fecha ni crear recursos.

Cada build nuevo compara `build_marker = ESP.getSketchMD5() + "-" + __DATE__ + "-" + __TIME__`. Si cambia, elimina solo `ssid`, `pass`, `last_ssid` y `build_marker` de `Preferences("cerraduras")`, guarda el nuevo marcador y reinicia. Nunca usa `Preferences::clear()` ni modifica `Preferences("device-cred")`.

## Anuncio

```text
POST /api/v1/factory-devices/announce
HTTPS obligatorio
Content-Type: application/json
Body: { "chip_id": "a1b2c3d4e5f6", "factory_key": "<clave generada por placa>" }
```

Responde solo metadatos (`chip_id`, `status`, fechas, `device_id`); nunca la
clave ni su hash. `201` es alta, `200` reintento, `400` formato inválido y
`401/403` credencial o transporte inválido.

## Claim

```text
POST /api/v1/factory-devices/{id}/claim
CRM/sesión administrativa o cliente con scope `factory:claim`
Body: { "label": "opcional", "pack_id": 12 }
```

El servidor obtiene el hash de enrollment del registro anunciado. La respuesta
solo contiene metadatos y nunca contiene `factory_key` ni su hash. El claim es
idempotente: registro inexistente `404`, registro sin hash `409
enrollment_required`, binding incompatible `409 device_client_conflict` y
datos inválidos `422`.

## 3. Claim consumido y anuncio posterior

Tras un claim exitoso, la fila `factory_devices` se elimina en la misma
transacción, después de crear/vincular el RPI, vincular su cliente API y escribir
la auditoría. `audit_log`, el RPI y el cliente API permanecen. Un anuncio
posterior responde `200`, `created: false` y `data.status: "CLAIMED"` con
`device_id`; una credencial distinta responde `403` sin recrear `PENDING`.

## Binding

Un `api_client` bound solo puede operar sobre su único RPI. La incompatibilidad
devuelve `403` con código `device_mismatch`. Clientes legacy sin binding siguen
autorizándose por scope hasta su migración.

El registro de auditoría del claim incluye `chip_id`, `status_before`,
`status_after`, `actor` y `created_at`.

## CR — Calibración de sensor de presencia (RF-41)

### `GET /dashboard-api/presence-calibrate/status?room_id=N` (LAN dashboard, sin auth)
- `400` si falta `room_id`. `404` si la habitación no tiene sensor de presencia
  (cuerpo `{error}`). `502` si la API Tuya falla o hay backoff de cuota
  (cuerpo incluye `error` y `device`).
- Respuesta `200`:
  ```json
  {
    "room_id": 1,
    "device": { "id": 5, "external_id": "bf98d27d…", "label": "...", "online": true },
    "far_detection": 300,          // cm
    "sensitivity": 9,              // 0-9
    "presence_state": "presence",  // 'presence' | 'none' | null
    "target_dis_closest": 120,
    "mode": "ON",                  // 'ON' | 'OFF' (OFF ⇔ far_detection <= 1)
    "effective_presence": "PRESENT", // 'PRESENT' | 'ABSENT' (radio<=1 ⇒ 'ABSENT')
    "saved": { "far_detection": 300, "sensitivity": 9, "calibrated_at": "…Z", "source": "dashboard-calib" }
  }
  ```

### `POST /dashboard-api/presence-calibrate/set`
- Body: `{ "room_id": 1, "far_detection": 250, "sensitivity": 9 }` (uno o ambos campos).
- `400` si falta `room_id`, ambos campos vacíos o fuera de rango
  (`far_detection` 0–1000, `sensitivity` 0–9). `404` sin sensor. `502` Tuya falla.
- `200`: `{ "ok": true, "saved": {…snapshot persistido…}, "elapsed_ms": … }`.
- Efecto: escribe los DP `far_detection`/`sensitivity` en el dispositivo Tuya y
  persiste el snapshot en `devices.meta_json.calibration` de la habitación.

---

# Fase 41 — Contratos: Robustez del pipeline de sensores y coreografía

## 0. Alcance y trazabilidad

Este apartado formaliza **solo los cambios de contrato observables externamente**
(esquema de BD, endpoints HTTP/SSE y semántica de deduplicación) introducidos por la Fase 41.
La refactorización de atomicidad (lock de fila, `SELECT … FOR UPDATE`) es **interna** y no
cambia la forma externa de ningún endpoint.

| RF | Contrato afectado | Sección |
|----|-------------------|---------|
| RF-43 | (interno) punto único de escritura; sin cambio de forma HTTP | §7 |
| RF-44 | Migración `0108`; semántica `applied`/`discard_reason` | §1, §2 |
| RF-46 / RF-47 | `GET /api/v1/rooms/{id}/live` (campos nuevos y semántica de `exit_deadline`) | §3 |
| RF-49 | `GET /dashboard-api/event-stream` (evento `ping`) | §4 |
| RF-48 | `GET /dashboard-api/system-status` (esquema nuevo) | §5 |
| RF-47 | `POST /dashboard-api/rooms/reset` (limpieza de marcas) | §6 |

---

## 1. Migración `0108_sensor_event_ordering.sql`

Archivo nuevo: `api/migrations/0108_sensor_event_ordering.sql` (siguiente libre tras `0107`).
Aditiva y nullable; segura de aplicar en caliente sobre producción.

### 1.1 DDL exacto

```sql
-- 0108_sensor_event_ordering.sql — Orden temporal, idempotencia y consolidación de entrada
-- Trazabilidad: RF-43, RF-44, RF-46, RF-47.

ALTER TABLE iot_sessions
  ADD COLUMN last_door_event_at     DATETIME(3) NULL DEFAULT NULL AFTER last_absent_since,
  ADD COLUMN last_presence_event_at DATETIME(3) NULL DEFAULT NULL AFTER last_door_event_at,
  ADD COLUMN last_door_value        VARCHAR(8)  NULL DEFAULT NULL AFTER last_presence_event_at,
  ADD COLUMN last_presence_value    VARCHAR(8)  NULL DEFAULT NULL AFTER last_door_value;

ALTER TABLE presence_events
  ADD COLUMN event_fingerprint CHAR(40)    NULL DEFAULT NULL AFTER source_event_id,
  ADD COLUMN applied           TINYINT(1)  NULL DEFAULT NULL AFTER event_fingerprint,
  ADD COLUMN discard_reason    VARCHAR(16) NULL DEFAULT NULL AFTER applied,
  ADD UNIQUE KEY uq_presence_fingerprint (event_fingerprint),
  ADD KEY idx_presence_room_occurred (room_id, occurred_at);

ALTER TABLE stays
  ADD COLUMN entry_confirmed_at DATETIME(3) NULL DEFAULT NULL AFTER first_entry_at;
```

### 1.2 Semántica de las columnas nuevas

**`iot_sessions`** (marcas de orden temporal por sensor):

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `last_door_event_at` | `DATETIME(3)` | sí | `occurred_at` del último evento de puerta **aplicado**. |
| `last_presence_event_at` | `DATETIME(3)` | sí | `occurred_at` del último evento de presencia **aplicado**. |
| `last_door_value` | `VARCHAR(8)` | sí | Último valor de puerta aplicado: `OPEN` \| `CLOSED`. |
| `last_presence_value` | `VARCHAR(8)` | sí | Último valor de presencia aplicado: `PRESENT` \| `ABSENT`. |

**`presence_events`** (auditoría de aplicación y deduplicación):

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `event_fingerprint` | `CHAR(40)` | sí | Identidad lógica del hecho (SHA-1 hexadecimal de 40 chars). `UNIQUE`. |
| `applied` | `TINYINT(1)` | sí | `1` = aplicado al estado; `0` = descartado; `NULL` = fila legacy. |
| `discard_reason` | `VARCHAR(16)` | sí | `duplicate` \| `stale` \| `noop` \| `no_context` (solo si `applied = 0`). |

**`stays`**:

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `entry_confirmed_at` | `DATETIME(3)` | sí | Instante en que la entrada del huésped quedó confirmada (puerta cerrada con presencia vista durante la apertura). `NULL` = aún no confirmado. Es la autoridad de "huésped dentro" para la coreografía y la precondición de salida. |

> `first_entry_at` se conserva tal cual (informativo). `entry_confirmed_at` lo complementa y
> **no lo reemplaza** en el modelo de datos.

### 1.3 Compatibilidad y rollback

- **Aditiva**: ninguna columna existente se modifica ni se elimina; los endpoints actuales
  que no leen los campos nuevos siguen funcionando.
- **Nullable**: las filas existentes quedan con `NULL`. Los consumidores deben tratar `NULL`
  como "desconocido/legacy" (p. ej. no usar `applied` para decidir).
- **`UNIQUE` sobre columna nullable**: MySQL/MariaDB permiten múltiples `NULL`, por lo que las
  filas legacy de `presence_events` no colisionan entre sí.
- **Rollback**: `DROP COLUMN` de las 8 columnas nuevas + `DROP INDEX uq_presence_fingerprint`
  y `DROP INDEX idx_presence_room_occurred`. Es reversible a nivel de esquema, pero
  **destruye** la información de orden/consolidación acumulada; hacerlo solo con backup previo
  y tras confirmar que no hay procesos dependientes.

---

## 2. Semántica de deduplicación y orden de eventos

### 2.1 Identidad lógica (fingerprint)

```
event_fingerprint = SHA1( room_id | sensor | value | floor(occurred_at, segundo) )
```

- Salida: 40 caracteres hexadecimales (`CHAR(40)`).
- Incluye `value`, de modo que `OPEN` y `CLOSED` en el mismo segundo son hechos distintos.
- Trunca `occurred_at` a segundo (precisión real de la fuente Tuya/poller).
- `source_event_id` (id de transporte) **se conserva** y su `UNIQUE` sigue vigente; el
  fingerprint es una segunda capa que cubre reenvíos con distinto `t`.

### 2.2 Valores de `applied` y `discard_reason`

| `applied` | `discard_reason` | Significado |
|-----------|------------------|-------------|
| `1` | `NULL` | El evento se aplicó al estado IoT. |
| `0` | `duplicate` | Ya existía un evento con el mismo `event_fingerprint` (o `source_event_id`). No altera el estado. |
| `0` | `stale` | `occurred_at` es anterior al último evento aplicado del mismo sensor. No revierte transiciones más nuevas. |
| `0` | `noop` | El valor ya estaba vigente; no representa una transición. |
| `0` | `no_context` | F48/RF-57: PRESENT de presencia no creíble por contexto (p. ej. `move` fuera de la ventana de entrada, o presencia en habitación FREE sin estancia). No altera el estado; evita presencia fantasma del pasillo. |
| `NULL` | `NULL` | Fila previa a la migración `0108` (legacy); no participa en la decisión. |

- Todo evento recibido se persiste íntegro (auditoría bruta), **aunque no se aplique**
  (RF-44.3). Un descarte nunca borra evidencia.
- El evento queda auditable con `applied`/`discard_reason` rellenados en la misma transacción
  que aplica el estado.

### 2.3 Regla de decisión (contrato de dominio)

| Caso | `discard_reason` |
|------|------------------|
| Fingerprint ya existente | `duplicate` |
| `occurred_at < last_<sensor>_event_at` | `stale` |
| `occurred_at == last_<sensor>_event_at` y `value == last_<sensor>_value` | `duplicate` |
| `value == last_<sensor>_value` (sin cambio) | `noop` |
| F48: `sensor=PRESENCE`, `value=PRESENT` y `tuya_raw_val=move` fuera de la ventana de entrada | `no_context` |
| F48: `sensor=PRESENCE`, `value=PRESENT` sin estancia activa ni ventana de entrada (habitación FREE) | `no_context` |
| En cualquier otro caso | se **aplica** (`applied = 1`) |

> F48 (RF-57): `no_context` **solo** aplica a transiciones a `PRESENT`. `ABSENT` (`none`)
> siempre se aplica para poder limpiar el estado.

---

## 3. `GET /api/v1/rooms/{id}/live`

Endpoint y forma general **sin cambios**. Se añaden campos aditivos y se precisa la semántica
de `exit_deadline`. El mismo payload es el que viaja en el evento SSE `state` (§4).

### 3.1 Campos nuevos en `iot_session`

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `last_door_event_at` | string ISO-8601 UTC | sí | `occurred_at` del último evento de puerta aplicado. |
| `last_presence_event_at` | string ISO-8601 UTC | sí | `occurred_at` del último evento de presencia aplicado. |
| `last_door_value` | string | sí | `OPEN` \| `CLOSED` aplicado. |
| `last_presence_value` | string | sí | `PRESENT` \| `ABSENT` aplicado. |

### 3.2 Campo nuevo en `active_stay`

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `entry_confirmed_at` | string ISO-8601 UTC | sí | Confirmación de entrada (huésped dentro). Autoridad de `hasBeenInside` para la coreografía y precondición de la regla de salida. |

Cuando no hay estancia activa, `active_stay` sigue siendo `null` y el campo no aparece.

### 3.3 Campos con cambio de semántica (retrocompatible)

| Campo | Contrato anterior | Contrato Fase 41 / 42 |
|-------|-------------------|------------------|
| `exit_deadline` | Se emitía con `presence_state=ABSENT` + `door_state=CLOSED` + ancla en `last_close_at`/`last_open_at` dentro de la ventana. | Se mantiene el campo y su tipo (ISO-8601 UTC o `null`). Se emite **solo** cuando `presence_state=ABSENT`, existe un **ciclo de puerta acreditado** (`last_open_at` y `last_close_at` presentes, `last_close_at >= last_open_at`), la puerta está `CLOSED` **y `active_stay.entry_confirmed_at` no es nulo** (F42 / RF-46.4). Se calcula como `last_absent_since + exit_guard_seconds` (Bug 1). Se limpia (`null`) si la puerta se reabre, reaparece presencia o la entrada aún no se ha consolidado. El poller lo usa como señal de ventana de verificación. |
| `gap_seconds` | Override de habitación > tipo de habitación > 15 s. | **Legacy (Bug 1)**: se mantiene el campo y su resolución (override de sala ?? `room_type.exit_presence_gap_seconds` ?? 15) por compatibilidad, pero **ya no** gobierna la regla de salida ni la ventana de entrada. |
| `exit_guard_seconds` | — | **Nuevo, aditivo (Bug 1)**: guarda de ausencia sostenida de la SALIDA, en segundos. Resolución `room.presence_check_seconds` (>0) > `EXIT_ABSENCE_GUARD_SECONDS` (>0) > 3. `exit_deadline = last_absent_since + exit_guard_seconds`. |
| `first_entry_at` | Se usaba como indicador de "dentro". | Se mantiene informativo. La autoridad de "dentro" pasa a `active_stay.entry_confirmed_at`. |
| `iot_session.last_open_at` / `last_close_at` | Anclas de la regla de salida. | Sin cambios de formato; siguen siendo las anclas del ciclo de puerta. No se expone ningún campo compuesto `door_cycle`: los consumidores lo derivan de estos dos. |

**Nota (retrocompatibilidad)**: los campos nuevos son aditivos; ningún campo existente cambia
de nombre ni de tipo. Un consumidor que ignore `entry_confirmed_at` y
`last_*_event_at`/`last_*_value` sigue funcionando con la semántica anterior.

**Nota F42 (RF-46.4) / Bug 1**: la ventana de verificación de entrada es **client-side** y se
deriva de `iot_session.last_close_at` + `entry_window_seconds` (`room_types.presence_entry_window_seconds`,
default 90 s) mientras `active_stay.entry_confirmed_at` es nulo. El backend consolida
`entry_confirmed_at` al recibir `PRESENCE=PRESENT` con `door_state=CLOSED` dentro de
`entry_window_seconds` del cierre; con la puerta abierta no consolida. La guarda de SALIDA es
independiente (`exit_guard_seconds`, default 3 s) y `gap_seconds` queda como campo legacy.

### 3.4 Ejemplo de respuesta (fragmento)

```json
{
  "room_id": 12,
  "code": "PROTO2",
  "status": "OCCUPIED",
  "presence_check_seconds": null,
  "cooldown_until": null,
  "iot_session": {
    "door_state": "CLOSED",
    "presence_state": "PRESENT",
    "last_open_at": "2026-09-16T10:20:01.000Z",
    "last_close_at": "2026-09-16T10:20:05.000Z",
    "last_absent_since": null,
    "last_door_event_at": "2026-09-16T10:20:05.000Z",
    "last_presence_event_at": "2026-09-16T10:20:06.000Z",
    "last_door_value": "CLOSED",
    "last_presence_value": "PRESENT"
  },
  "active_stay": {
    "id": 305,
    "status": "OCCUPIED",
    "duracion_minutos": 60,
    "first_entry_at": "2026-09-16T10:19:55.000Z",
    "entry_confirmed_at": "2026-09-16T10:20:05.000Z",
    "exited_at": null
  },
  "exit_deadline": null,
  "gap_seconds": 15,
  "exit_guard_seconds": 3,
  "qr_status": { "...": "sin cambios" },
  "recent_events": [],
  "recent_presence": [],
  "anomalies": []
}
```

> **F48/RF-57.2.2**: `recent_presence` (tanto en `/live` como en el evento SSE `state`)
> expone **solo hechos aplicados** (`presence_events.applied = 1`). Los descartados
> (`duplicate`/`stale`/`noop`/`no_context`) no deben alimentar la coreografía del panel.

`exit_deadline` con conteo activo (fragmento):

```json
{
  "iot_session": {
    "door_state": "CLOSED",
    "presence_state": "ABSENT",
    "last_open_at": "2026-09-16T11:00:00.000Z",
    "last_close_at": "2026-09-16T11:00:03.000Z",
    "last_absent_since": "2026-09-16T11:00:04.000Z"
  },
  "active_stay": { "status": "OCCUPIED", "entry_confirmed_at": "2026-09-16T10:20:05.000Z" },
  "exit_deadline": "2026-09-16T11:00:07.000Z",
  "gap_seconds": 15,
  "exit_guard_seconds": 3
}
```

### 3.5 Campos nuevos en `switch_state` (aditivo)

Campos **opcionales** que solo aparecen cuando la habitación tiene un dispositivo
`SWITCH` registrado (si no hay `switch_state`, no aplican). Son aditivos y nullable: un
consumidor que los ignore sigue funcionando. Reflejan el estado real reportado por push y
el último fallo clasificado de Tuya.

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `state` | string | no | **F50**: estado REAL del relé según el push de Tuya: `ON` \| `OFF` \| `UNKNOWN`. `UNKNOWN` mientras no haya llegado ningún push con DP `switch`/`switch_1`. No procede de sondeo REST (sin cuota). |
| `state_at` | string ISO-8601 UTC (`Y-m-d\TH:i:s\Z`) | sí | **F50**: `occurred_at` derivado del sello `t` del DP de switch. `null` si no hay estado reportado. |
| `last_error` | string | sí | Mensaje del último fallo de Tuya (incluye `code` y `msg`). `null` si el último comando fue aceptado. |
| `last_error_at` | string ISO-8601 UTC (`Y-m-d\TH:i:s.v\Z`) | sí | Marca UTC del último fallo. `null` si no hay error. |
| `last_error_category` | string | sí | Taxonomía del fallo: `quota` \| `offline` \| `dp_invalid` \| `unknown`. `null` si no hay error. |

> En caso de comando exitoso se limpian `last_error` y `last_error_category`; `last_command`
> y `commanded_at` conservan su contrato. El evento SSE `state` transporta el mismo payload.
> `state`/`state_at` (F50) los escribe el push del `TuyaSensorIngress` en `devices.meta_json`
> (`switch_state`/`switch_state_at`), en paralelo a `last_command`/`commanded_at` (comando).
> Un comando puede ir por delante del push; el panel debe poder mostrar ambos.

### 3.6 `POST /api/v1/tuya/webhook` — descartes no-op (F50, aditivo)

El webhook sigue devolviendo **202** para eventos `_noop` (heartbeats, batería, switch) y
ahora también para `NotFoundException` (p. ej. sala inexistente), en vez de 500: Tuya ya
entregó el push y un 500 solo provoca reenvíos/ruido. Forma de la respuesta (aditiva):

| Caso | HTTP | Cuerpo |
|------|------|--------|
| Evento `_noop` sin motivo (batería/heartbeat) | 202 | `{"accepted":true,"note":"no_actionable_dps"}` |
| Push de `SWITCH` con DP de switch | 202 | `{"accepted":true,"note":"no_actionable_dps","discard_reason":"switch_state"}` |
| Device sin sala resuelta (`device → pack → room` sin room) | 202 | `{"accepted":true,"note":"no_actionable_dps","discard_reason":"room_not_found"}` |
| `NotFoundException` en `processEvent` (sala ausente) | 202 | `{"accepted":false,"discard_reason":"room_not_found"}` |
| Error inesperado | 500 | `{"accepted":false,"error":"…"}` |

> `discard_reason` en esta respuesta es **aditivo** y no forma parte del enum de
> `presence_events.discard_reason` (§2.2): los eventos `room_not_found`/`switch_state` no
> llegan a `presence_events` (se cortan antes del pipeline de dominio). El 500 se reserva
> para errores inesperados.

---

## 4. `GET /dashboard-api/event-stream?room_id=N`

Sin cambios en cabeceras, autenticación ni ciclo de vida. Se añade un evento de latido.

### 4.1 Tabla de eventos SSE

| `event` | `data` | Cuándo se emite |
|---------|--------|-----------------|
| `connected` | `{ "room_id": N, "ts": "ISO-8601Z" }` | Al establecer el stream. |
| `state` | Mismo payload que `GET /api/v1/rooms/{id}/live` (§3). | Cuando cambia el fingerprint del estado (Tier 1) o en el primer ciclo. |
| `ping` | `{ "room_id": N, "ts": "ISO-8601Z" }` | Cada ~5 s mientras el stream está vivo. |
| `close` | `{ "reason": "max_lifetime" \| "too_many_connections", ... }` | Al cerrar el stream por límite de vida o de conexiones. |

El comentario `keepalive` (`: keepalive <ISO>`, cada 15 s) se mantiene **además** para evitar
timeouts de proxies; no es visible para `EventSource` y no sustituye a `ping`.

### 4.2 Contrato del evento `ping`

```text
event: ping
data: {"room_id":12,"ts":"2026-09-16T11:00:00Z"}
```

- Frecuencia objetivo: **~5 s** (mientras el stream está abierto).
- El panel lo usa como señal de vida: si no recibe `state` ni `ping` durante > 5 s (pestaña
  visible), dispara una resincronización puntual de `/live`; si el silencio supera ~15 s,
  fuerza la reconexión del stream (RF-49.1).
- `ping` no modifica ningún estado de dominio ni de UI.

### 4.3 Compatibilidad

- El objeto `state` **no se reestructura**: conserva sus claves actuales. Los campos aditivos
  de §3 viajan dentro de `iot_session` y `active_stay`.
- Un cliente que ignore el evento `ping` sigue funcionando (los eventos desconocidos se
  descartan en `EventSource` sin listener).

---

## 5. `GET /dashboard-api/system-status`

Esquema ampliado. Retrocompatible en campos: `label`, `online` y `pid` se conservan.

### 5.1 Esquema

Respuesta `200`, objeto `{clave: worker}` con las claves exactas:

| Clave | Worker supervisado | `expected` |
|-------|--------------------|-----------|
| `exit-scan` | `bin/exit-scan.php` | 1 |
| `overstay-scan` | `bin/overstay-scan.php` | 1 |
| `outbox-worker` | `bin/outbox-worker.php` | 1 |
| `anomaly-scanner` | `bin/anomaly-scanner.php` | 1 |
| `pulsar-consumer` | `tuya-pulsar-consumer` | 1 |

> **F78/RF-101**: `presence-poller-manager` fue **eliminado**. No existe ningún
> poller de Tuya; la presencia llega por push (Pulsar). El esquema tiene **5** claves.

Cada entrada:

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `label` | string | Nombre legible (sin cambios). |
| `online` | bool | `instances >= 1`. Deriva de `instances`. |
| `pid` | int \| null | PID representativo (el primero), o `null` si no hay. Retrocompatible. |
| `expected` | int | Instancias esperadas (siempre `1`). |
| `instances` | int | Nº real de procesos vivos con ese patrón. |
| `pids` | int[] | Lista de PIDs; `[]` si no hay procesos. |
| `healthy` | bool | `instances === expected`. |
| `degraded` | bool | `instances > expected` (duplicado/huérfano). |

### 5.2 Ejemplo de respuesta

```json
{
  "exit-scan": {
    "label": "Regla de Salida (Exit)",
    "online": true,
    "pid": 12345,
    "expected": 1,
    "instances": 1,
    "pids": [12345],
    "healthy": true,
    "degraded": false
  },
  "overstay-scan": {
    "label": "Overstay Scanner",
    "online": true,
    "pid": 12346,
    "expected": 1,
    "instances": 1,
    "pids": [12346],
    "healthy": true,
    "degraded": false
  },
  "outbox-worker": {
    "label": "Outbox Worker",
    "online": true,
    "pid": 12347,
    "expected": 1,
    "instances": 1,
    "pids": [12347],
    "healthy": true,
    "degraded": false
  },
  "anomaly-scanner": {
    "label": "Anomaly Scanner",
    "online": true,
    "pid": 12348,
    "expected": 1,
    "instances": 1,
    "pids": [12348],
    "healthy": true,
    "degraded": false
  },
  "pulsar-consumer": {
    "label": "Eventos Tuya (Pulsar)",
    "online": false,
    "pid": null,
    "expected": 1,
    "instances": 0,
    "pids": [],
    "healthy": false,
    "degraded": false
  }
}
```

### 5.3 Reglas de estado

| Situación | `online` | `healthy` | `degraded` |
|-----------|----------|-----------|------------|
| 1 proceso vivo | `true` | `true` | `false` |
| 0 procesos | `false` | `false` | `false` |
| >1 proceso (duplicado/huérfano) | `true` | `false` | `true` |

- No hay endpoint de escritura: `system-status` es de solo lectura.
- Los procesos que no coinciden con ningún patrón no aparecen.

---

## 6. `POST /dashboard-api/rooms/reset`

### 6.1 Request / Response

```text
POST /dashboard-api/rooms/reset
Content-Type: application/json
Body: { "room_id": 12 }

Response 200 (forma sin cambios):
{
  "ok": true,
  "room_id": 12,
  "status": "FREE",
  "message": "Habitación reseteada. Panel en blanco."
}

Response 400: {"error":"room_id required"}
Response 404: {"error":"room_not_found"}
```

### 6.2 Estado que limpia (ampliado)

Además de lo que ya limpia hoy (QRs activos, estancias activas, `rooms.status/cooldown`,
`last_open_at`, `last_absent_since`, `exit_evaluated_at`, deudas, outbox y luz), debe limpiar
**todas** las marcas temporales y el estado de deduplicación de la habitación:

| Tabla | Campos que se reinician |
|-------|-------------------------|
| `iot_sessions` | `door_state='CLOSED'`, `presence_state='ABSENT'`, `last_open_at=NULL`, **`last_close_at=NULL`**, `last_absent_since=NULL`, `exit_evaluated_at=NULL`, `last_door_event_at=NULL`, `last_presence_event_at=NULL`, `last_door_value=NULL`, `last_presence_value=NULL`. |
| `stays` | Las estancias activas pasan a `CLOSED`; `entry_confirmed_at` de esas estancias deja de usarse (la siguiente estancia nace con `NULL`). |
| `presence_events` | No se borra la auditoría; el reset no reescribe `applied`/`discard_reason` (la auditoría es inmutable). La deduplicación por fingerprint se reinicia de facto al no haber estado previo que descartar. |

**Nota (RC-6)**: hoy `last_close_at` no se limpiaba, de modo que tras un reset el ciclo de
puerta anterior seguía "acreditado". Con este contrato, un reset deja la habitación lista para
una secuencia de apertura/cierre nueva (RF-47.5).

- La forma de la respuesta no cambia; solo cambia el conjunto de campos internos limpiados.
- La operación sigue siendo idempotente: repetir el reset no falla.

---

## 7. Contratos internos (sin cambio observable)

- **`IotSessionService::processEvent(array $event, string $correlationId): array`**: se
  conserva como punto de entrada público, con la **misma firma y el mismo retorno**
  (`{accepted, derived_state}`). La atomicidad (lock de fila), el orden temporal y la
  idempotencia son cambios **internos**. El webhook y los tests existentes no requieren
  cambios de llamada.
- **`IotSessionRepositoryInterface::upsert()`**: deja de ser el camino de escritura de estado
  usado por el servicio, pero su contrato no se elimina; el servicio pasa a usar operaciones
  internas de lock/update. No es observable externamente.
- **Poller de presencia**: `ENTRY_WINDOW_MS` (90 s) y el watchdog de captura máxima (120 s)
  son estado **interno** del proceso Node; no se exponen en `/live` ni en la API.
- **`pendingExitVerification(live, now)`** (RF-51.1.6): función **interna** del poller, sin
  representación HTTP. Determina si, tras un ciclo de salida acreditado, el muestreo debe
  continuar pese a `presence_state=PRESENT`. No altera la forma de `/live` ni del webhook;
  solo decide si el proceso gasta cuota Tuya.
- **`DOOR_CYCLE_MAX_S`**: constante de dominio con valor por defecto **300 s**; no es
  configuración externa ni campo de API.
- **Anomalías A1–A8**: siguen siendo informativas; su contrato (F35) no cambia.

---

## 8. Nota de no regresión

Los siguientes contratos **no cambian** con la Fase 41:

- **QR**: `POST /api/v1/qr/validate`, formato de token, códigos de error y `qr_status` en
  `/live`.
- **Workers (F38)**: CRUD de trabajadores y roles, `POST /api/v1/workers/qr/validate`,
  `GET /api/v1/rooms/{id}/occupants`, `GET /api/v1/workers/inside`, `access_events` kind
  `WORKER_EXIT`. El cierre de `worker_session` por evento de puerta se mantiene.
- **Anomalías (F35)**: enum A1–A8, severidades, estados `OPEN`/`ACKNOWLEDGED`/`DISMISSED`,
  endpoints `/api/v1/anomalies*` y su presencia en `/live` (`anomalies`). No bloquean el flujo.
- **Dispositivos (RF-42)**: `GET /dashboard-api/device-status`, `pack-detail`,
  `ping-all-devices` y la semántica `online`/`unknown` de dispositivos Tuya cloud.
- **Calibración (RF-41)**: `presence-calibrate/status` y `/set`.
- **Fábrica (F39/F40)**: `factory-devices/announce`, `claim` y binding.
- **Firmware ESP32**: ningún endpoint del sketch (`heartbeat`, `identify`, `commands`,
  `command-result`, blink) cambia.
- El evento SSE `connected`/`close` y el comentario `keepalive` conservan su contrato.

---

## 9. Discrepancias documentadas con `design.md`

Se adoptan las resoluciones del usuario. Las siguientes diferencias con lo redactado en
`design.md` §7/§8 quedan documentadas (no bloquean):

1. **Claves de `system-status`**: la resolución original fijaba `presence-poller-manager` y
   `pulsar-consumer` (además de `outbox-worker` y `anomaly-scanner`). **F78/RF-101 elimina
   `presence-poller-manager`**: no hay poller de Tuya, así que el contrato queda con 5 claves
   (`exit-scan`, `overstay-scan`, `outbox-worker`, `anomaly-scanner`, `pulsar-consumer`).
2. **`healthy`**: `design.md` §7.2 definía `healthy = online ∧ instances == 1`. La resolución
   define `healthy = instances === expected` (con `expected = 1`). Se adopta la resolución;
   en la práctica coinciden salvo por la interpretación de `online`.
3. **`exit_deadline`**: `design.md` §8.1 decía que se calcula "sin exigir estado actual
   `CLOSED`" para la **regla interna** de salida. La resolución exige `door_state=CLOSED` para
   **emitir el campo** `exit_deadline` en `/live`. Se documenta la distinción: la regla de
   confirmación no depende del estado actual de puerta (usa ciclo acreditado), mientras que el
   campo de UI sí requiere `CLOSED`; si la puerta queda inconsistente, el backend puede
   confirmar igualmente la salida vía `exit-scan`.
4. **Forma del evento SSE `state`**: la resolución indica que "el objeto `state` no cambia de
   forma". Se interpreta como que **no se reestructura** (conserva sus claves); los campos
   aditivos de §3 viajan anidadados en `iot_session`/`active_stay`, sin romper consumidores.
5. **`ENTRY_WINDOW_MS` y `DOOR_CYCLE_MAX_S`**: coherentes con `design.md` §4 y §3;
   respectivamente interno del poller (90 s) y constante de dominio (300 s).

---

## Anexo F44 — Tiempo real de sensores y presencia bajo demanda

### 1. `/api/v1/rooms/{id}/live` — campos aditivos (RF-51.3)

Se añaden dos campos, sin romper consumidores existentes:

```json
{
  "entry_window_seconds": 90,
  "exit_check_seconds": 25,
  "exit_guard_seconds": 3
}
```

- `entry_window_seconds`: `room_types.presence_entry_window_seconds` (default 90). Ventana de
  muestreo tras la apertura de puerta hasta detectar presencia.
- `exit_check_seconds`: `gap_seconds + 10`. Ventana de muestreo tras el cierre para decidir
  la salida real.
- `exit_guard_seconds` (Bug 1, aditivo): guarda de ausencia sostenida de la SALIDA
  (`rooms.presence_check_seconds` > `EXIT_ABSENCE_GUARD_SECONDS` > 3). `exit_deadline =
  last_absent_since + exit_guard_seconds`. `gap_seconds` queda como campo legacy.

### 2. Consumer Pulsar (RF-50)

- **No contrato HTTP**: consume el WS de Tuya y hace `POST /api/v1/tuya/webhook`.
- **Dueño único**: `cerraduras-pulsar-consumer.service`. `start-all.sh` solo reinicia el
  servicio; `stop-all.sh` solo lo detiene vía `systemctl stop`.
- **Lista de devices rastreados (push)**: derivada de la BD
  (`TRACKED_KINDS = PROXIMITY, PRESENCE, SWITCH`), reconciliada cada 60 s. No hay
  `SENSOR_DEVICE_IDS` hardcodeado. El SWITCH se rastrea para conocer su estado real por push
  (sin cuota IoT Core).
- **Resync**: en cada `open`, `GET /v1.0/iot-03/devices/{id}/status` **solo** por device de
  `RESYNC_KINDS = PROXIMITY, PRESENCE` (el SWITCH nunca se sondea → sin cuota),
  rate-limited a 20 s, reenviado al webhook como `{devId, status:[{code,value,t}]}`.
- **Watchdog de silencio**: backstop de 15 min (`CONSUMER_SILENCE_MS`, default `900000`); el
  ping proactivo de 30 s detecta sockets muertos y el silencio en reposo (packs solo-puerta)
  es normal, por lo que un umbral corto causaba churn de reconexión.
- **Reintento ante fallo sin `close`** (p. ej. DNS `getaddrinfo EAI_AGAIN`): `scheduleReconnect()`
  se comparte entre `close` y `error` con guarda anti-dobles-timers, manteniendo backoff
  exponencial base 1 s.

### 3. Presencia (RF-52)

- Se elimina del pipeline de producción la semántica `far_detection ≤ 1 → ABSENT`.
- `far_detection` es config (cm) del dispositivo; solo aparece en `/dashboard-api/presence-calibrate/*`
  y en la calibración (`/simula` conserva su semántica propia de simulación).
- Presencia efectiva = `presence_state ∈ {presence, move}` → `PRESENT`; `none` → `ABSENT`.
- **`target_dis_closest` (RF-52.4.3)**: el 24G V3 lo declara pero reporta siempre `0`; no forma
  parte de ninguna decisión de presencia. El modo **prueba de paseo** (RF-52.4) reutiliza los
  endpoints `presence-calibrate/status|set` sin cambios de contrato (mismos campos, `persist:false`
  para aplicar en vivo).

### 4. `system-status` (RF-50.2.4)

`pulsar-consumer` mantiene el esquema `{expected, instances, pids, healthy, degraded}` con
`expected = 1`; `instances` debe ser 1 y `healthy = (instances === expected)`.

---

## Anexo F47 — Latencia, robustez de recepción y arranque consistente

### 1. Sonda CLI `bin/presence-latency-probe.js` (RF-53)

CLI de diagnóstico, sin contrato HTTP. Salida por stdout, una línea por observación:

```
[2026-09-17T11:17:12.917Z] PRESENCE PRESENT
  physical ≈ 2026-09-17T11:16:53.000Z (DELANTE_SENSOR)
  device_t = 2026-09-17T11:17:12.000Z   received_at = 2026-09-17T11:17:12.917Z
  deltas: physical→device=19.0s  device→db=0.9s  db→now=0.0s
```

Ejemplo de marcas por stdin / fichero `api/run/latency-marker`:

```
DELANTE_SENSOR 2026-09-17T11:16:53.000Z
```

Formato de marca: `<ETIQUETA> [ISO-8601]`; sin ISO se usa el instante de lectura.

**Garantía**: la sonda NO realiza peticiones a Tuya. Solo `EventSource`/HTTP local al SSE y
`mysql` en lectura.

### 2. Estado del consumer — `api/run/pulsar-consumer-status.json` (RF-54.4.2)

Fichero de runtime (no versionado). Esquema:

```json
{
  "connected": true,
  "last_msg_at": "2026-09-17T11:21:45.123Z",
  "last_pong_at": "2026-09-17T11:21:45.100Z",
  "known_devices": 2,
  "resyncs": 1,
  "updated_at": "2026-09-17T11:21:45.123Z"
}
```

- `connected`: estado del WS (`ws.readyState === OPEN`).
- `last_msg_at`: instante UTC del último mensaje recibido (cualquier DP).
- `last_pong_at` (**F50, aditivo**): instante UTC del último `pong` del servidor; `null` si
  nunca hubo. Es solo observabilidad: **no** fuerza reconexión (no está probado que Tuya
  responda siempre con pong).
- `known_devices`: tamaño de la lista reconciliada (incluye SWITCH desde F50).
- `resyncs`: contador de resyncs ejecutados desde el arranque.
- `updated_at`: instante de la última escritura del fichero.

Consumo: `system-status` expone estos datos en la entrada `pulsar-consumer` como
campos **ADITIVOS**, sin alterar el contrato F41:
`ws_connected` (bool), `ws_silent` (bool) y `status_reason`
(`ws_disconnected` | `ws_silent` | `null`). `healthy`/`degraded` siguen siendo
`(instances === expected)` / `(instances > expected)` (contracts.md §5).

### 3. `system-status` (RF-55, opcional)

Si se añade el pool del API, la entrada mantiene el esquema F41:

```json
{
  "api-server": {
    "label": "API server (pool)",
    "online": true,
    "expected": 16,
    "instances": 16,
    "healthy": true,
    "degraded": false
  }
}
```

### 4. Firmware ESP32 (RF-56)

- Nuevo log serie: `[QR] Encolado→POST: %lu ms` (tiempo desde el callback USB al inicio del
  POST) además del existente `[QR] Validación HTTP %d (%lu ms)`.
- Sin cambios de contrato HTTP ni de TLS. Prioridad del QR = reordenación del `loop()`.

---

# Fase 51: Ciclo de vida del QR de huésped (Bug 4)

## 1. `POST /api/v1/qr/validate` — `qr_expired` con ventana

El código de error `qr_expired` se mantiene **estable** (sin cambios de estructura). Se añade,
de forma **aditiva**, el campo `window` en el detalle de la respuesta de error para distinguir la
ventana agotada:

```json
403 {"error":{"code":"qr_expired","message":"...","details":{"jti":"<uuid>","window":"arrival"}}}
403 {"error":{"code":"qr_expired","message":"...","details":{"jti":"<uuid>","window":"usage"}}}
```

- `window: "arrival"` → nunca se escaneó y se agotó una ventana de llegada **finita**
  (`QR_ARRIVAL_WINDOW_MINUTES > 0`). Con llegada ilimitada (`<= 0`, default desde F205) este
  error no se alcanza.
- `window: "usage"`   → ya usado y se agotó `first_used_at + stays.duracion_minutos`.
- El `exp` sellado puede producir `qr_expired` **sin** `window` (comportamiento previo); los
  clientes deben tratar `window` como opcional.

`qr_already_used` deja de emitirse en el flujo de huésped (la reentrada dentro de la ventana de
uso es válida). No hay cambios en la respuesta 200 de éxito.

## 2. `qr_status` (en `/live` y SSE) — campos aditivos

`qr_status` conserva todos sus campos y añade cuatro. `consumed`, `revoked`, `expired`,
`scannable`, `jti`, `stay_id`, `expires_at` y `qr_text` mantienen su semántica.

```json
{
  "qr_status": {
    "scannable": true,
    "consumed": false,
    "revoked": false,
    "expired": false,
    "jti": "<uuid>",
    "stay_id": 123,
    "expires_at": null,
    "qr_text": "<token HMAC reconstruido de issued_at/expires_at>",
    "first_used_at": null,
    "valid_until": null,
    "arrival_deadline": null,
    "in_use": false
  }
}
```

| Campo | Tipo | Semántica |
|-------|------|-----------|
| `first_used_at` | `string\|null` | Instante del primer escaneo (UTC `DATETIME(3)`); `null` si no usado. |
| `valid_until` | `string\|null` | `first_used_at + duracion_minutos`; `null` si no usado. |
| `arrival_deadline` | `string\|null` | `issued_at + QR_ARRIVAL_WINDOW_MINUTES` (UTC `DATETIME(3)`); `null` con llegada ilimitada (`QR_ARRIVAL_WINDOW_MINUTES <= 0`). |
| `in_use` | `bool` | `true` si el QR ya tuvo su primer uso. |

`expired` pasa a calcularse así:

- Sin uso → con llegada ilimitada (`<= 0`, default) nunca expira por llegada; con ventana
  finita, `now > issued_at + QR_ARRIVAL_WINDOW_MINUTES`.
- Con uso → `now > valid_until` (o `first_used_at + duracion_minutos` si `valid_until` es `null`).

Cuando no hay credencial, los cuatro campos aditivos se devuelven a `null`/`false` junto al resto
del objeto por defecto.

## 3. Emisión — sello del token

Sin cambios de esquema de respuesta en `POST /api/v1/qr`: `issued_at` y `expires_at` siguen
presentes. F205: con llegada ilimitada `expires_at` es `null` (también en BD,
`qr_credentials.expires_at = NULL`). Con ventana finita, `expires_at` es
`issued_at + (QR_ARRIVAL_WINDOW_MINUTES + duracion_minutos)` con ventana finita; con llegada
ilimitada (F205, default) `expires_at` es `null` y el token se sella con `exp` centinela
`iat + 10 años` (`QrWindows::TOKEN_EXP_FALLBACK_SECONDS`). `room_type.qr_usage_window_minutes`
queda deprecado para el QR de huésped.

## 4. Configuración

| Variable | Default | Descripción |
|----------|---------|-------------|
| `QR_ARRIVAL_WINDOW_MINUTES` | `0` | Ventana de llegada global (minutos); común a todas las habitaciones. `<= 0` (o ausente) = llegada ilimitada (F205). Un valor positivo restaura la ventana clásica (rollback: `15`). |

---

# Fase 54: Batería de aceptación E2E (BLOCK 42)

## 0. Alcance

**No hay cambios de contrato de API.** Esta fase es exclusivamente un test de aceptación en
`api/bin/run-tests.sh` (BLOCK 42) sobre PROTO2 (`rooms.id=12`). Se documentan aquí las llamadas
que el test encadena y los campos de `/live` que usa como aserciones, para que una futura
modificación de contrato sepa qué rompe la aceptación.

## 1. Secuencia de llamadas

| # | Método y ruta | Auth | Códigos | Efecto/observación |
|---|---------------|------|---------|--------------------|
| S0 | `POST /dashboard-api/rooms/reset` | pública | 200 / 400 / 404 | Reset determinista previo (`{"room_id":12}`) |
| S1 | `POST /api/v1/qr` | `VB6-MAIN` + `Idempotency-Key` | 201 / 409 / 422 | Crea stay `RESERVED`; devuelve `stay_id`, `jti`, `qr_text`, `issued_at`, `expires_at` |
| S2 | `GET /api/v1/rooms/12/live` | pública | 200 / 404 | `active_stay.status`, `qr_status` |
| S3 | `POST /api/v1/qr/validate` | `RPI-DEV` | 200 / 403 | `RESERVED→OCCUPIED`, `first_used_at`, lock (SIMULATED) |
| S4 | `GET /api/v1/rooms/12/live` | pública | 200 | `active_stay.status=OCCUPIED`, `qr_status.in_use=true` |
| S5 | `POST /sim/rooms/12/presence` + `POST /sim/rooms/12/door` ×2 | `SIM-CLIENT` | 202 / 403 | `PRESENT` + `OPEN` + `CLOSED` |
| S6 | `GET /api/v1/rooms/12/live` | pública | 200 | `entry_confirmed_at` no nulo, `exit_deadline` nulo |
| S7 | `POST /sim/rooms/12/door` ×2 + `POST /sim/rooms/12/presence` | `SIM-CLIENT` | 202 | `OPEN`+`CLOSED` (post-entrada) + `ABSENT` |
| S8 | `GET /api/v1/rooms/12/live` | pública | 200 | `exit_deadline` no nulo |
| S9 | worker `bin/exit-scan.php` (no HTTP) | — | — | `OCCUPIED→EXITED`, sala `FREE`, `AUTO_LOCK` |
| S10 | `POST /api/v1/stays/{id}/close` | `ADMIN-CLI` + `Idempotency-Key` | 200 / 409 | `EXITED→CLOSED`; encola `stay.closed` en `outbox_vb6` |
| S11 | `GET /api/v1/stays/{id}/overstay` | `ADMIN-CLI` | 200 / 404 / 409 | Lectura de overstay (opcional) |

Notas de contrato relevantes:
- **No existe `POST /api/v1/stays`**: la estancia la crea `POST /api/v1/qr` (`QrIssueService`).
- `/sim/rooms/{id}/door|presence` exigen `SIMULATED_MODE=true` **o** `rooms.simulated_override=1`.
- `POST /api/v1/qr` puede responder `422 slot_not_rentable` fuera de franja rentable o
  `409 room_busy` si la sala tiene estancia activa (el test normaliza antes).
- `POST /api/v1/qr/validate` exige que `device_id` sea un `RPI` del pack de la sala
  (`403 device_mismatch`).
- `POST /stays/{id}/close` encola `stay.closed` (efecto de contrato conocido).

## 2. Campos de `GET /api/v1/rooms/12/live` usados como aserciones

```json
{
  "room_id": 12,
  "status": "FREE",
  "iot_session": { "door_state": "CLOSED", "presence_state": "ABSENT", "last_absent_since": "..." },
  "active_stay": {
    "id": 123, "status": "OCCUPIED", "duracion_minutos": 60,
    "first_entry_at": "...", "entry_confirmed_at": "..." 
  },
  "exit_deadline": "2026-09-28 10:00:09.000",
  "gap_seconds": 15,
  "exit_guard_seconds": 5,
  "entry_window_seconds": 90,
  "exit_check_seconds": 40,
  "qr_status": {
    "scannable": false, "consumed": true, "in_use": true,
    "first_used_at": "...", "valid_until": "...", "arrival_deadline": "..."
  }
}
```

Aserciones por paso:
- **S2**: `active_stay.status == "RESERVED"`, `qr_status.scannable == true`, `in_use == false`.
- **S4**: `active_stay.status == "OCCUPIED"`, `qr_status.in_use == true`.
- **S6**: `active_stay.entry_confirmed_at` no nulo, `iot_session.presence_state == "PRESENT"`,
  `door_state == "CLOSED"`, `exit_deadline` nulo.
- **S8**: `iot_session.presence_state == "ABSENT"`, `door_state == "CLOSED"`, `exit_deadline` no nulo.

> Formato de fechas de `/live`: `Y-m-d H:i:s.v` (espacio, sin `T`/`Z`), según la serialización
> vigente del proyecto.

## 3. Idempotencia

- Claves por ejecución: `Idempotency-Key: e2e-f54-qr-<ts>` (S1) y `e2e-f54-close-<ts>` (S10).
- `/sim/*` no requieren `Idempotency-Key`; `rooms/reset` es seguro de repetir.

## 4. No regresión de contrato

Al no añadir rutas, campos ni códigos, ningún consumidor existente se ve afectado. La fase solo
verifica contratos ya vigentes.

---

# Fase 55: Panel de aceptación manual `/pruebas`

## 1. Rutas nuevas (aditivas, sin auth — LAN/MVP)

| Método | Ruta | Cuerpo / Query | Respuestas |
|--------|------|----------------|------------|
| GET | `/pruebas` | — | `200 text/html` (panel) |
| POST | `/dashboard-api/acceptance/save` | `{run_id, operator, room_id, commit, started_at, updated_at, revision, config, tests}` | `200 {ok,run_id,saved_at}` · `400` (`run_id` inválido / `tests` ausente) · `500` (escritura) |
| GET | `/dashboard-api/acceptance/list` | — | `200 [ {run_id,operator,room_id,commit,started_at,updated_at,pass,fail,na,pending,total,green} ]` |
| GET | `/dashboard-api/acceptance/get` | `?id=<run_id>` | `200 <corrida>` · `400` (id inválido) · `404` |
| DELETE | `/dashboard-api/acceptance/delete` | `?id=<run_id>` | `200 {ok,deleted}` · `400` · `404` |

- `run_id` debe cumplir `^[A-Za-z0-9_-]{1,64}$` (si no, `400`) → sin path traversal.
- Persistencia: `api/run/acceptance/<run_id>.json`; el `summary` lo recalcula el servidor
  (`green` = `pending=0 && fail=0 && (naCountsAsGreen || na=0)`).

## 2. Catálogo (`public/assets/acceptance-tests.json`)

```json
{
  "version": 1,
  "room_id": 12,
  "blocks": [ { "id": "0", "name": "Precondiciones", "order": 0 } ],
  "tests":  [ { "id": "P1", "block": "0", "type": "shell", "title": "…",
                "action": "…", "expected": "…", "evidence": "…" } ]
}
```

`type ∈ {shell, nav, fisico, mixto}`. 53 pruebas, `id` único.

## 3. Snapshot de evidencia

`📸 Capturar estado` hace `GET /api/v1/rooms/<room_id>/live` y `GET /api/v1/health/deep` (mismo
origen) y adjunta a la prueba `{captured_at, room_id, live, health, errors[]}`. Son contratos ya
vigentes; no se modifican.

## 4. No regresión

Rutas aditivas; ningún contrato existente cambia. `api/run/` es gitignored (no se versionan datos).

---

# Fase 56: La puerta del croquis sigue al sensor físico (RF-63)

## 1. Sin cambios de contrato

F56 es **solo panel** (regla visual pura + render). No añade ni modifica rutas, campos,
códigos de estado ni formatos de `/live`, SSE, outbox o `/sim/*`.

Los campos existentes mantienen su semántica:

- `iot_session.door_state`: `OPEN` **solo** con `PROXIMITY OPEN` aplicado; el comando del relé
  no lo altera (ya era así en backend desde F28).
- `recent_events`: sigue incluyendo `OPEN OK` (comando); el panel deja de usarlo para pintar
  la puerta y lo conserva para el toast de acceso.
- `recent_presence` (solo `applied = 1`): fuente del pulso visual anti-colapso de la puerta.

## 2. No regresión

Ningún consumidor externo se ve afectado; la verificación es la regresión completa del runner
(`BLOCK 33` incluye los unit tests JS de la regla pura).

---

# Fase 57: Verificación de salida visible y coherente (RF-64)

## 1. Sin cambios de contrato

F57 es **solo panel** (ventana de verificación pura + render del timer). No añade ni modifica
rutas, campos, códigos de estado ni formatos de `/live`, SSE, outbox o `/sim/*`.

Campos existentes, sin cambios de semántica:

- `exit_deadline`: sigue emitiéndose solo con `presence_state = ABSENT`, ciclo de puerta
  acreditado, puerta `CLOSED` y `entry_confirmed_at`; el panel ahora lo usa como deadline
  **preferente** dentro de la ventana de salida.
- `exit_guard_seconds` / `entry_window_seconds` / `gap_seconds`: sin cambios. `gap_seconds`
  sigue siendo legacy y ya no se usa como total del arco en el panel.
- `iot_session.last_close_at`: ancla de la ventana local de 20 s
  (`DEFAULT_EXIT_VERIFY_SECONDS`); no cambia su formato.

## 2. No regresión

Ningún consumidor externo se ve afectado. El conteo de entrada (RF-46.4) conserva su anclaje y
ventana; la verificación es la regresión completa del runner (`BLOCK 33` incluye los unit tests
JS de la coreografía).

---

# Fase 58: Orden por milisegundos de los eventos de sensor (RF-65)

## 1. Formato de `occurred_at` (precisión)

- Sin cambios de forma: sigue siendo ISO-8601 UTC (`Y-m-d\TH:i:s.v\Z` para eventos reales de
  Tuya; un sello en segundos se acepta como fallback).
- **Cambio de precisión**: los eventos reales de Tuya conservan ahora los **milisegundos** del
  DP `status[].t` (antes se truncaban a segundos). Afecta a:
  - `presence_events.occurred_at` (la columna ya era `DATETIME(3)`),
  - `iot_session.last_door_event_at` / `last_presence_event_at`,
  - `recent_presence[].occurred_at` en `/live` y SSE (misma forma, con `.sss`).
- Los consumidores existentes parsean la fracción (el panel usa `Choreography.parseTime`);
  `strtotime()` de PHP la ignora donde solo se comparan segundos (regla de salida).

## 2. Idempotencia

El `event_fingerprint` lógico **no cambia** (`sha1(room|sensor|value|segundo)`): los reenvíos
del mismo hecho en el mismo segundo siguen colapsando. El orden entre eventos del mismo segundo
se decide por `occurred_at` en milisegundos (`stale` si es anterior al último aplicado).

## 3. No regresión

Rutas, códigos, campos y eventos `SIMULATED` intactos; sin migración (columnas `DATETIME(3)` ya
existentes). La verificación es la regresión completa del runner con el caso nuevo de llegada
invertida del mismo segundo.

---

# Fase 59: Un QR nuevo limpia el ciclo anterior (RF-66)

## 1. Semántica de creación/emisión (sin cambios de forma)

Toda creación de QR deja la habitación sin el ciclo anterior:

- `POST /dashboard-api/qr-test/create` → `201` (mismos campos), previa limpieza:
  `rooms.cooldown_until = NULL` + `iot_sessions` a `UNKNOWN`/marcas `NULL`.
- `POST /api/v1/qr` (emisión real) → igual semántica, conservando `room_busy` (409) y el resto
  de validaciones. Mismos campos de respuesta.
- `POST /dashboard-api/qr-test/reset` y `POST /dashboard-api/rooms/reset` reutilizan la misma
  limpieza (antes duplicada); sus pasos adicionales (revocar QR, cerrar estancias, deudas, luz)
  no cambian.

La limpieza **no** modifica `rooms.status`, estancias, credenciales ni deudas; no hay columnas ni
migraciones nuevas.

## 2. No regresión

Rutas, códigos y campos intactos; la coreografía (`ANTI_REENTRADA`), F56/F57/F58, la regla de
salida, la luz y las anomalías no se tocan. Verificación: regresión completa del runner con el
caso de cooldown + IoT sucios antes de crear/emitir.

---

# Fase 60: Tipo AlmacenBebidas, cámara IP y pack (RF-67/68)

## 1. Tipo de habitación (extiende `/api/v1/room-types`)

Los objetos `room_type` añaden dos campos (mismos endpoints y códigos):

```json
{
  "id": 7, "code": "ALMACEN_BEBIDAS", "name": "Almacén de bebidas",
  "grace_minutes": 5, "exit_presence_gap_seconds": 15, "reentry_cooldown_seconds": 20,
  "qr_usage_window_minutes": 30, "presence_entry_window_seconds": 90, "exit_check_seconds": 40,
  "warehouse_confirm_seconds": 40, "warehouse_exterior_margin_seconds": 5
}
```
- `POST`/`PATCH` aceptan ambos campos; validación pura devuelve `400 validation_error` con
  `field` si X ∉ [10,600] o M ∉ [0,60]. Ausentes en un tipo no-almacén (defaults del esquema).

## 2. Dispositivo `CAMERA` (extiende `/api/v1/devices*`)

Representación:
```json
{
  "id": 91, "pack_id": 5, "kind": "CAMERA", "subtype": "EXTERIOR",
  "external_id": "CAM-ALM-EXT", "label": "Cámara pasillo",
  "meta": { "rtsp_url": "rtsp://user:pw@host:554/...", "enabled": true,
            "record_enabled": true, "resolution": "1920x1080", "note": "" },
  "online": null, "battery_pct": null
}
```
- `POST /api/v1/devices/register` acepta `subtype` (obligatorio si `kind=CAMERA`); si falta o es
  inválido → `422 validation_error` (`subtype_required` / `subtype_invalid`).
- `PATCH /api/v1/devices/{id}` admite `subtype`, `label`, `meta_json`.
- `Device::allKinds()` incluye `CAMERA`; el resto de endpoints de dispositivos no cambian.
- **Privacidad**: `meta.rtsp_url` puede contener credenciales; las respuestas de listado del panel
  público la **enmascaran** (`rtsp://***`), y solo se devuelve completa en `/almacen-api/cameras`
  del módulo almacén (MVP LAN) o nunca en logs.

## 3. Pack

Sin cambios de contrato: el pack de almacén es un `device_packs` con devices `pack_id`
(`kind=CAMERA` incluido).

---

# Fase 61: Gestión de cámaras y directo con go2rtc (RF-68/72)

## 1. `/almacen-api/cameras`

- `GET /almacen-api/cameras?room_id=N` →
  ```json
  { "cameras": [ { "id": 91, "position": "EXTERIOR", "label": "Cámara pasillo",
      "enabled": true, "record_enabled": true, "online": true, "recording": false,
      "stream": "almacen_1_EXTERIOR", "live_url": "http://92.113.151.136:1984/stream.html?src=almacen_1_EXTERIOR" } ] }
  ```
  `online` es `true|false|null` (null = sin verificar); `recording` refleja
  `camera_recordings.status='RECORDING'`.
- `POST /almacen-api/cameras`
  Body `{ "room_id": 1, "pack_id": 5, "position": "INTERIOR", "external_id": "CAM-ALM-INT",
  "label": "…", "rtsp_url": "rtsp://…", "enabled": true, "record_enabled": true }` → `201`
  `{ "camera": {…} }`. `position` ∈ `EXTERIOR|INTERIOR`; `rtsp_url` obligatoria
  (`422 validation_error`).
- `PATCH /almacen-api/cameras/{id}` → `{ "camera": {…} }`. Tras crear/editar/borrar se invoca
  `go2rtc-sync`; si go2rtc falla → `502 upstream_error` pero la cámara queda persistida.
- `DELETE /almacen-api/cameras/{id}` → `200 { "ok": true }` (desactiva `enabled=0` y borra stream).
- `POST /almacen-api/cameras/sync` → `200 { "ok": true, "streams": N }`.

## 2. Directo (go2rtc)

- Nombre canónico de stream `almacen_<room_id>_<position>`; `live_url` apunta a
  `<GO2RTC_BASE>/stream.html?src=<stream>` (WebRTC/MSE). `GO2RTC_BASE` configurable en `.env`
  (`GO2RTC_BASE_URL`, por defecto `http://<host>:1984`).
- Si `GO2RTC_BASE_URL` no está configurada o go2rtc no responde → `live_url: null` y el panel
  muestra "directo no disponible"; nunca rompe la página.

---

# Fase 62: Permisos rol + excepción por empleado (RF-69)

## 1. `/almacen-api/access?room_type_id=N`

```json
{
  "room_type": { "id": 7, "code": "ALMACEN_BEBIDAS" },
  "roles": [ { "id": 1, "name": "Limpieza", "allowed": true } ],
  "workers": [ { "id": 3, "name": "Ana", "role_id": 1, "role_allowed": true,
                 "override": null, "effective": true } ]
}
```
`override` ∈ `"ALLOW" | "DENY" | null`; `effective` es el resultado de la política.

## 2. Modificaciones (públicas LAN)

- `PUT /almacen-api/access/role/{role_id}` body `{ "room_type_id": 7, "allow": true }`
  → `200 { "role": {…} }`. Reutiliza `assignRoomTypes`/`getRoomTypesForRole`.
- `PUT /almacen-api/access/worker/{worker_id}` body
  `{ "room_type_id": 7, "effect": "ALLOW" | "DENY" | null }` → `200 { "worker": {…} }`.
  `null` borra la excepción (vuelve al rol).
- Errores: `404 not_found` (worker/rol/tipo inexistente), `422 validation_error` (`effect` o
  `allow` inválidos).

## 3. Validación de QR de empleado (sin cambios de forma)

`POST /api/v1/workers/qr/validate` mantiene su request/response. Cambia **solo** la decisión
interna de permisos (excepción sobre rol). Rechazo por permisos: `403` con
`{"error":"access_denied","message":"…"}` y `access_event` `DENIED` con motivo
`access_denied`; **sin** abrir puerta ni crear grabaciones.

---

# Fase 63: Visitas y motor de grabación (RF-70/71)

## 1. `/almacen-api/visits`

`GET /almacen-api/visits?room_id=1&worker_id=&from=2026-09-30T00:00:00Z&to=…&outcome=&limit=50`
→
```json
{
  "visits": [
    { "id": 12, "room_id": 1, "worker": { "id": 3, "name": "Ana" },
      "entry_trigger": "QR", "outcome": "ENTERED",
      "qr_at": "2026-09-30T10:00:00.123Z", "entered_at": "2026-09-30T10:00:40.000Z",
      "exited_at": "2026-09-30T10:04:10.000Z",
      "recordings": [
        { "id": 40, "position": "EXTERIOR", "episode": "ENTRY", "status": "SAVED",
          "started_at": "…", "stopped_at": "…", "duration_s": 42, "size_bytes": 1234567,
          "video_url": "/almacen-api/recordings/40/video",
          "poster_url": "/almacen-api/recordings/40/poster" },
        { "id": 41, "position": "INTERIOR", "episode": "ENTRY", "status": "DISCARDED", "…": "…" }
      ] }
  ]
}
```
- `outcome` ∈ `ENTERED|NO_SHOW|ANONYMOUS|DENIED`; `entry_trigger` ∈ `QR|DOOR|PRESENCE`.
- Los registros `DISCARDED` no tienen `video_url` (o devuelve `410 gone`).
- `GET /almacen-api/visits/{id}` → `{ "visit": {…} }`; `404 not_found` si no existe.
- **F79 (RF-102.3)**: por defecto se **excluyen** los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`) y las visitas disparadas solo por `PRESENCE`
  (radar; F80/RF-103 las mantiene para el croquis en vivo, no para el listado).
  `include_no_show=1` las incluye; un `outcome=NO_SHOW` explícito también muestra los intentos.
  Los `NO_SHOW` con `QR` siempre se listan.
- **Revisado por F82/RF-105**: las visitas solo-`PRESENCE` ya no se ocultan por defecto.

## 1b. Origen de las señales del motor (F79, RF-102.1/102.2)

El motor del almacén ignora las señales que no son un ciclo real. El ingress Tuya propaga
`meta.source` (campo interno `_source` del payload; p.ej. `resync`) y el provider
(`TUYA|SIMULATED`). `WarehouseRecordingService::onSignal` no tiene efecto con
`provider=SIMULATED` o `source=resync`. No cambia la forma pública de ningún endpoint.

## 2. Máquina de estados (contrato interno)

Las transiciones de §27.2 del diseño no son un contrato HTTP externo; se exponen como
`warehouse_state.state` ∈ `IDLE|QR_PENDING|RECORDING_INSIDE|EXTERIOR_ONLY|EXIT_PENDING` dentro de
`/almacen-api/state`. Los tests unitarios cubren la tabla completa.

## 3. Motivos de resultado

- `NO_SHOW`: disparó pero no hubo presencia en X. En trigger `QR`, INT descartada y EXT guardada;
  en trigger `DOOR`, ambas descartadas.
- `DENIED`: permisos denegados; sin vídeo.
- `ANONYMOUS`: presencia sin QR identificado.

---

# Fase 64: Recorder y retención (RF-73)

## 1. Servido de grabaciones

- `GET /almacen-api/recordings/{id}/video` → `200 video/mp4` con `Accept-Ranges: bytes`,
  `ETag`, soporte `Range` (`206` con `Content-Range`, `416` fuera de rango, `304` si
  `If-None-Match`). `404 not_found` si no existe o `410 gone` si `status=DISCARDED`.
- `GET /almacen-api/recordings/{id}/poster` → `200 image/jpeg`; `404` si no hay miniatura.
- Ruta resuelta **siempre** validada bajo `data/cameras/` (anti path-traversal) → si no, `403`.

## 2. Retención (configuración)

- `system_settings` clave `warehouse.retention_days` (servicio `api`, categoría `warehouse`).
  Valor `1` en pruebas; `0`/negativo = sin borrado automático. Expuesto (solo lectura) en
  `/almacen-api/state.retention` = `{ "days": 1, "auto": true, "disk_used_pct": 41 }`.

## 3. Recorder

- No expone HTTP; su contrato es la fila `camera_recordings` (`status` y transiciones
  `PENDING→RECORDING→SAVED|DISCARDED|FAILED`) y `pid`/`stop_requested`. El daemon es el único que
  escribe `file_path`/`size_bytes`/`poster_path`.

---

# Fase 65: Panel `/almacen` (RF-74/75)

## 1. Página

- `GET /almacen` → `200 text/html`, página única pública LAN (sin login). Si falta el HTML →
  `404` (patrón `/dashboard`).

## 2. Estado en vivo

- `GET /almacen-api/state?room_id=1` →
  ```json
  {
    "room": { "id": 1, "code": "ALMACEN" },
    "warehouse": { "state": "RECORDING_INSIDE", "occupied": true,
      "current_visit": { "id": 12, "worker": {"id":3,"name":"Ana"},
                         "entered_at": "…", "seconds_inside": 120 },
      "presence": "PRESENT", "door": "CLOSED" },
    "cameras": [ { "position": "EXTERIOR", "recording": true, "online": true, "live_url": "…" } ],
    "recordings_active": [ { "position": "INTERIOR", "episode": "ENTRY", "started_at": "…" } ],
    "retention": { "days": 1, "auto": true, "disk_used_pct": 41 },
    "server_ts": "2026-09-30T10:02:00.000Z"
  }
  ```
- `GET /almacen-api/event-stream?room_id=1` → SSE con eventos `connected`, `state` (misma forma
  que arriba), `ping` cada 5 s y `close` (`max_lifetime`); `retry: 3000`. Bypass de middleware
  (patrón F46). La página reconecta y hace fallback a `state` cada 2 s.

## 3. Controles

- `POST /almacen-api/door/open` body `{ "room_id": 1 }` → `200 { "ok": true, "mode": "manual" }`;
  registra `access_event` (`OPEN`, `reason='manual_almacen'`). Rechaza `409 room_busy` si ya hay
  apertura en curso (misma guarda de LockService).
- `RF-75` (métricas, alertas, export CSV, snapshots, salud, abrir/forzar, multi-almacén) se
  especifican como **deseables**; sus endpoints concretos se congelarán en la fase en que se
  implementen (no bloquean F60–F66).

## 4. Forma de error común

`{ "error": "<snake_case>", "message": "<texto>", "field": "<opcional>" }` con `400/403/404/409/410/422/502`.

---

# Fase 66: No regresión (RF-76)

- Todas las rutas, códigos y campos de `/api/v1/*` y `/dashboard-api/*` existentes se mantienen.
- Sin excepción de permiso, la validación del QR de empleado resuelve **igual** que antes.
- El motor de grabación no actúa en habitaciones que no sean `ALMACEN_BEBIDAS`: huésped, QR de
  huésped, `stays`, deudas, anomalías y coreografía del panel no se ven afectados.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 44** nuevo.

---

# Fase 67: Croquis en vivo del almacén (RF-77)

## 1. `GET /almacen-api/state?room_id=`

**Aditivo** sobre la forma de Fase 65. Se añade el bloque `live`; ningún campo existente cambia.

```json
{
  "room": { "id": 12, "code": "PROTO2", "room_type_id": 7 },
  "warehouse": { "state": "IDLE", "occupied": false, "current_visit": null },
  "live": {
    "door_state": "OPEN",
    "presence_state": "ABSENT",
    "switch_state": "UNKNOWN",
    "last_open_at": "2026-10-01 05:17:34.773",
    "last_close_at": "2026-09-30 17:00:20.900",
    "last_absent_since": "2026-09-30 15:01:32.968"
  },
  "cameras": [ { "id": 324, "position": "EXTERIOR", "recording": false,
                 "enabled": true, "live_url": "…" } ],
  "recordings_active": [],
  "retention": { "days": 1, "auto": true, "disk_used_pct": 41 },
  "server_ts": "2026-10-01T08:00:00Z"
}
```

- `door_state ∈ {OPEN, CLOSED, UNKNOWN}`; `presence_state ∈ {PRESENT, ABSENT, UNKNOWN}`;
  `switch_state ∈ {ON, OFF, UNKNOWN}`.
- Sin fila en `iot_sessions` o sin `SWITCH`: valores `UNKNOWN` y timestamps `null`.
- Si no hay sala `ALMACEN_BEBIDAS`, se mantiene la forma actual (`room: null`,
  `warehouse: null`) **más** `"live": null`.

## 2. `GET /almacen-api/event-stream?room_id=`

- Misma forma de eventos (`connected`, `state`, `ping`, `close`); el evento `state` incluye el
  bloque `live`. El **fingerprint** que decide emitir `state` pasa a ser
  `md5(json_encode([warehouse, cameras, recordings_active, live]))`.

## 3. No regresión

- Rutas, códigos y campos existentes intactos. El bloque `live` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 45** nuevo.

---

# Fase 68: Reproducción de visitas (RF-78)

## 1. `GET /almacen-api/visits/{id}`

**Aditivo** sobre la forma de Fase 63/65. Cada elemento de `recordings` añade `requested_at`;
ningún campo existente cambia.

```json
{
  "visit": {
    "id": 42,
    "room_id": 12,
    "worker": { "id": 3, "name": "Ana" },
    "entry_trigger": "QR",
    "outcome": "ENTERED",
    "qr_at": "2026-10-01 09:13:48.120",
    "entered_at": "2026-10-01 09:13:52.400",
    "exited_at": "2026-10-01 09:18:20.900",
    "created_at": "2026-10-01 09:13:48.120",
    "recordings": [
      {
        "id": 501,
        "position": "EXTERIOR",
        "episode": "ENTRY",
        "trigger": "QR",
        "status": "SAVED",
        "started_at": "2026-10-01 09:13:49.000",
        "stopped_at": "2026-10-01 09:18:26.000",
        "duration_s": 277,
        "requested_at": "2026-10-01 09:13:48.300",
        "video_url": "/almacen-api/recordings/501/video",
        "poster_url": "/almacen-api/recordings/501/poster"
      }
    ]
  }
}
```

- `requested_at` (DATETIME(3)) es el instante en que el motor solicitó la grabación (más próximo
  al evento que `started_at`); se usa como origen de sincronización.
- Si un `recording` no tiene `requested_at`, el campo es `null` y el cliente cae a `started_at`.

## 2. No regresión

- Rutas, códigos y campos existentes intactos. `requested_at` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 46** nuevo.

---

# Fase 69: Vista en directo y encendido de cámaras (RF-79)

## 1. Endpoints reutilizados (sin rutas nuevas)

- `PATCH /almacen-api/cameras/{id}` body `{ "enabled": true }` → `200 { "camera": { "enabled": true, "live_url": "…" } }`.
- `POST /almacen-api/cameras/sync` → `200 { "ok": true, "streams": N }`.
- `GET /almacen-api/state` sigue exponiendo `cameras[].{id, position, enabled, live_url}` (F66/F67).

## 2. Contrato de comportamiento

- "Ver en directo" **no** modifica `record_enabled`.
- Tras encender y sincronizar, `GET /almacen-api/state` devuelve `enabled=true` y `live_url` no
  nulo para las cámaras encendidas.

## 3. No regresión

- Rutas, códigos y campos existentes intactos. Verificación: `bash bin/run-tests.sh` con
  **0 failures** y **BLOCK 47** nuevo.

---

# Fase 70: Directo de cámaras por MJPEG (RF-80)

## 1. `GET /almacen-api/state` y `GET /almacen-api/cameras`

**Aditivo**: cada cámara incluye `mjpeg_url`.

```json
{
  "id": 324,
  "position": "EXTERIOR",
  "enabled": true,
  "live_url": "http://92.113.151.136:1984/stream.html?src=almacen_12_EXTERIOR",
  "mjpeg_url": "https://cerraduras.josue.ink/almacen-live?id=324"
}
```

- `mjpeg_url` es `null` si `CAMERAS_LIVE_BASE_URL` no está definida (compatibilidad).
- `live_url` (go2rtc) se mantiene como fallback.

## 2. Servicio interno MJPEG (no es parte de la API pública)

- `GET /almacen-live?id=<deviceId>` (vía Apache → `127.0.0.1:8086/live`) →
  `200 multipart/x-mixed-replace; boundary=frame`.
- `GET /status` (solo local) → `{ "ok": true, "cameras": N, "streams": M }`.
- Cámara inexistente/no habilitada → `404`; sin URL RTSP → `404`.

## 3. No regresión

- Rutas, códigos y campos de `/almacen-api/*` intactos; `mjpeg_url` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 48** nuevo.

---

# Fase 71: Presencia real del almacén y frescura de señal (RF-81 / RF-82)

## 1. `GET /almacen-api/state` — bloque `live` (aditivo)

```json
{
  "live": {
    "door_state": "CLOSED",
    "presence_state": "PRESENT",
    "switch_state": "ON",
    "last_open_at": "2026-10-02 09:10:37.900",
    "last_close_at": "2026-10-02 09:11:21.092",
    "last_absent_since": null,
    "door_age_seconds": 321,
    "presence_age_seconds": 3
  }
}
```

- `door_age_seconds` / `presence_age_seconds`: entero ≥ 0 = segundos desde el último evento
  **recibido** de ese sensor (`presence_events.received_at`); `null` si nunca hubo evento.
- No se elimina ni renombra ningún campo previo. `server_ts` sigue siendo el ancla temporal.

## 2. Comportamiento de dominio

- Para salas `ALMACEN_BEBIDAS`, un `PRESENT` de `PRESENCE` (TUYA) se aplica a
  `iot_sessions.presence_state` sin exigir estancia ni ventana de entrada.
- `GET /almacen-api/state` refleja `warehouse.occupied=true` y `live.presence_state="PRESENT"`
  mientras el sensor detecta presencia.
- `POST /api/v1/presence/events` (sensor=PRESENCE, value=PRESENT) sobre una sala de almacén
  devuelve `accepted=true` y `derived_state.presence_state="PRESENT"` (antes `ABSENT` con
  `discard_reason=no_context`).

## 3. No regresión

- Rutas, códigos y campos existentes intactos; `door_age_seconds`/`presence_age_seconds` son
  **aditivos**. El comportamiento F48 de habitaciones de huésped no cambia.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 49** nuevo.

---

# Fase 72: Estado persistente de la puerta y resync periódico (RF-83 / RF-84)

## 1. Contrato de comportamiento del croquis (puerta)

- `door_state = OPEN` (o pulso F56 vigente) → chip **`PUERTA ABIERTA`**, independientemente de
  `door_age_seconds`.
- `door_state = CLOSED` → chip **`PUERTA CERRADA`**, independientemente de `door_age_seconds`.
- `door_state` ausente/`UNKNOWN` → chip **`PUERTA SIN DATOS`**.
- `door_age_seconds` / `presence_age_seconds` permanecen en `live` como **diagnóstico** y no
  alteran ningún chip.

## 2. Contrato interno del resync periódico (no es API pública)

- Variable de entorno `CONSUMER_DOOR_RESYNC_MS` (por defecto `600000`).
- Solo se sondea `kind = PROXIMITY` por REST (`/v1.0/iot-03/devices/{id}/status`).
- Con `WS` no conectado, o presupuesto `tuya-quota.json` agotado, el ciclo se omite sin error.
- El estado sondeado se reenvía a `POST /api/v1/tuya/webhook` (mismo camino que el push), por lo
  que `presence_events.received_at` se refresca y una transición perdida se aplica.

## 3. No regresión

- Sin rutas nuevas ni campos eliminados; `door_age_seconds`/`presence_age_seconds` se mantienen.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 50** nuevo.

---

# Fase 73: Tope de grabación en pruebas y purga del almacén (RF-85 / RF-86)

## 1. Contrato interno del recorder (no es API pública)

- Variable de entorno `WAREHOUSE_MAX_RECORDING_SECONDS` (entero ≥ 0; por defecto `0` = sin
  límite).
- Al alcanzar el tope, la fila `camera_recordings` pasa de `RECORDING` a `SAVED` con
  `duration_s` ≤ tope + 1 tick y `file_path` final (`.mp4`), conservando el póster.
- No se crean nuevos clips hasta que el motor emita `A_START_*`.

## 2. Herramienta de mantenimiento (no es API pública)

- `php bin/warehouse-purge.php --room=N` (o `--all`) → resumen
  `recordings=<n> visits=<n> state=<n> files=<n>`.
- Solo elimina ficheros cuya ruta real quede dentro de `data/cameras/`.

## 3. No regresión

- Rutas, códigos y campos de `/almacen-api/*` intactos.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 51** nuevo.
---

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

## 1. Contrato de comportamiento

- **No existe** ningún sondeo REST periódico a Tuya. El consumer no define
  `CONSUMER_DOOR_RESYNC_MS` ni un temporizador que llame a `/devices/{id}/status`.
- El estado de puerta/presencia entra **solo por push** y persiste como último estado conocido
  (RF-83); no se refresca por tiempo.
- Se conserva **únicamente** el resync puntual al (re)conectar el WS (event-driven, pre-F72).

## 2. API pública

- `GET /almacen-api/state` y el SSE no cambian: siguen exponiendo `live` con
  `door_state`, `presence_state`, `switch_state`, `last_*` y `*_age_seconds` (diagnóstico).

## 3. No regresión

- Sin rutas nuevas ni campos eliminados; se elimina únicamente el resync periódico interno.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 50** actualizado (la sección
  de polling periódico de Fase 72 §2 queda **derogada**).

---

# Fase 75: Refresco de sensores del almacén bajo demanda (RF-88/89/90)

## 1. `POST /almacen-api/sensors/refresh` (nueva, aditiva)

Request opcional:
```json
{ "room_id": 12 }
```
Respuestas:
```json
// lectura realizada
{ "ok": true, "probed": true, "reason": "ok",
  "state": { "room": {...}, "live": {...}, "warehouse": {...} } }

// cooldown vigente (sin gastar crédito)
{ "ok": true, "probed": false, "reason": "throttled", "state": { ... } }

// cuota/backoff de Tuya o error de red
{ "ok": false, "probed": false, "reason": "quota|unavailable", "error": "..." }
```
- La ruta es **pública LAN** (igual que el resto de `/almacen-api/*`), sin autenticación.
- **Nunca** se invoca por temporizador. Cooldown por defecto 1800 s
  (`ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS`), persistido en `devices.meta_json.status_probed_at`.

## 2. Semántica de presencia del almacén (RF-89)

- En `ALMACEN_BEBIDAS`, `PRESENT` solo se aplica con `tuya_raw_val="presence"`; `move` → `no_context`.
- `ABSENT` siempre se aplica. Contrato de `GET /almacen-api/state` sin cambios (mismos campos).

## 3. No regresión

- `GET /almacen-api/state`, SSE y `/api/v1/*` intactos; la nueva ruta es aditiva.
- `run-tests.sh` no borra el estado de la sala de almacén (RF-90).
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 52** nuevo.

---

# Fase 76: Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

## 1. Semántica de presencia del almacén (sin cambios de API)

- `PRESENT` en `ALMACEN_BEBIDAS` solo se aplica si `tuya_raw_val="presence"` **y**:
  - `door_state ≠ OPEN`, y
  - hay ventana de entrada (apertura/cierre recientes) **o** una visita ENTRADA con trigger
    `DOOR`/`QR` sin apertura posterior.
- En caso contrario → `discard_reason="no_context"` (auditado en `presence_events`).
- `ABSENT` se sigue aplicando siempre. `GET /almacen-api/state` no cambia de forma.

## 2. Ancla de estancia

- `WarehouseRecordingServiceInterface::activeEnteredVisitAt()` (interno, no API pública): solo
  visitas `entry_trigger IN ('DOOR','QR')`; las de `PRESENCE` no anclan.

## 3. No regresión

- Rutas y campos intactos; el comportamiento F48 de huéspedes no cambia.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 52** amplía marcadores F76.

## 4. Fase 77 (panel /almacen): cambios aditivos

- `GET /almacen-api/state` → bloque `live` añade `door_stale` (bool) y `door_stale_seconds` (int);
  `switch_state_inferred` (`"ON"|"OFF"|null`). No cambia la forma de los campos existentes.
- `door_age_seconds`/`presence_age_seconds` cambian de fuente (último evento **aplicado**), más honesta.
- `GET /almacen-api/recordings/{id}/video|poster`: sirve el fichero resolviendo desde `api/` (200).
- `api/run/tuya-quota.json` pasa a ser escrito también por el resync REST del consumer Pulsar.
- Sin rutas nuevas ni eliminación de campos.

---

# Fase 80: Presencia del almacén en tiempo real (RF-103)

## 1. Semántica de presencia del almacén (sin cambios de forma de API)

- En `ALMACEN_BEBIDAS` todo `PRESENT` de provider TUYA (`tuya_raw_val` `presence` **o** `move`) se
  aplica (`iot_sessions.presence_state=PRESENT`); no hay veto por puerta `OPEN` ni exigencia de ciclo
  de puerta. `ABSENT` (`none`) se aplica siempre.
- `GET /dashboard-api/event-stream` (panel de huéspedes) y la credibilidad F48 de habitaciones **no
  cambian**.
- Deroga la semántica de Fase 76 (RF-91.2/RF-92.1).

## 2. `GET /almacen-api/state` — bloque `live` (aditivo)

- Añade `live.recent_presence`: lista de los últimos eventos de presencia **aplicados** con
  `{ sensor: "PRESENCE", value: "PRESENT"|"ABSENT", occurred_at: "<MySQL UTC>" }` (máx. 10, más
  reciente primero); `[]` si no hay.
- Campos existentes (`door_state`, `presence_state`, `switch_state`, `last_open_at`, `last_close_at`,
  `last_absent_since`, `door_age_seconds`, `presence_age_seconds`, `door_stale_seconds`, `door_stale`,
  `switch_state_inferred`) no cambian de forma.
- El evento SSE `state` de `/almacen-api/event-stream` incluye `live.recent_presence` y lo considera
  en su fingerprint.

## 3. No regresión

- Sin rutas nuevas ni eliminación de campos; `/dashboard` intacto.
- Sin sondeo periódico de Tuya (RF-101).
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 53** nuevo.

---

# Fase 81: Cierre de visita del almacén (RF-104)

## 1. API pública: sin cambios

- **No se añaden ni modifican endpoints**.
- `GET /almacen-api/state` mantiene su forma: `live.presence_state` sigue siendo la autoridad del
  croquis. No cambian `door_state`, `presence_state`, `switch_state`, `last_*` ni los campos
  aditivos de fases anteriores.

## 2. Contrato de comportamiento del motor (interno)

- **Inicio** (cualquiera de los 3 disparadores):
  - `QR_OK` o `DOOR_OPEN` → `QR_PENDING` (`CREATE_VISIT`, arrancan EXT+INT, `X`).
  - `PRESENT` → `RECORDING_INSIDE` (`CREATE_VISIT`, `CONFIRM_ENTRY`, arrancan EXT+INT).
- **Fin** (desde `RECORDING_INSIDE`):
  - `ABSENT` → `STOP_INT`, `MARK_EXIT`, `SET_DEADLINE_M` → `EXIT_PENDING`.
  - `DOOR_CLOSE_ABSENT` (cierre con `presence_state ≠ PRESENT`) → idéntico → `EXIT_PENDING`.
  - `DOOR_CLOSE` (cierre con `presence_state = PRESENT`) → no-op → `RECORDING_INSIDE`.
- El clip EXTERIOR continúa durante el margen `M` de `EXIT_PENDING`; `M_EXPIRED` cierra la visita
  (contrato de Fase 63 sin cambios).

## 3. Croquis (lógica pura, sin API nueva)

- `deriveCroquis` devuelve `phase='inside'` si hay presencia (`PRESENT`/`occupied`),
  independientemente de `door_state`; `near` si solo hay puerta abierta; `outside` por defecto.
- El panel consume el bloque `live` ya existente; no requiere campos nuevos.

## 4. Sin cuota Tuya

- El cierre se decide con la sesión IoT mutada por push; no se añade ninguna llamada a la API de
  Tuya (hereda RF-101).

## 5. No regresión

- Sin rutas nuevas ni campos eliminados; `QR_PENDING` intacto.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; BLOCK del runner con marcadores F81.

---

# Fase 82: Listado de visitas del almacén con presencia (RF-105)

## 1. `GET /almacen-api/visits` — cambio de comportamiento por defecto

- **Breaking intencional** (único consumidor el panel interno de `/almacen`): las visitas con
  `entry_trigger='PRESENCE'` se listan **por defecto**, sin parámetros.
- Se mantiene la exclusión por defecto de los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`). `include_no_show=1` sigue incluyéndolos; un
  `outcome=NO_SHOW` explícito también los muestra.
- **Forma del JSON sin cambios**: `visits[]` conserva los mismos campos y tipos que las fases
  anteriores. Solo cambia el conjunto devuelto por defecto.

## 2. Sin cuota Tuya

- El listado se resuelve con consultas locales a BD; no se añade ninguna llamada a la API de Tuya
  (hereda RF-101).

## 3. No regresión

- Sin rutas nuevas ni campos eliminados.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; BLOCK del runner con marcadores F82.

---

# Fase 83: Presencia fiel en el panel del almacén (RF-106)

## 1. `GET /almacen-api/state` — campos aditivos y cambio de semántica

**Bloque `live` (aditivo)**:
- `live.presence_active` (bool): presencia real del radar (`presence_state='PRESENT'`).
- `live.presence_known` (bool): hay lectura del radar (`PRESENT`/`ABSENT`); `false` cuando
  `presence_state='UNKNOWN'`.
- Los campos previos (`presence_state`, `door_state`, `recent_presence`, `last_*`, `*_age_seconds`, …)
  conservan su forma.

**Bloque `warehouse`**:
- **Cambio de semántica de `warehouse.occupied`** (breaking semántico intencional; único consumidor el
  panel interno `/almacen`): antes = "visita activa" (`outcome='ENTERED'`); ahora = **presencia real**
  con fallback:
  - `presence_state='PRESENT'` → `true`;
  - `presence_state='ABSENT'` → `false` (aunque exista visita enlazada);
  - `presence_state='UNKNOWN'` → `true` solo si hay visita activa confirmada sin salida
    (`outcome='ENTERED'` y `exited_at IS NULL`).
- `warehouse.exiting` (bool, aditivo): estado `EXIT_PENDING` **o** visita con `exited_at` marcado
  (cámara EXTERIOR aún en el margen `M`).

**Bloque `warehouse.current_visit`**:
- `exited_at` (string MySQL UTC | null, aditivo): hora de salida registrada por el motor.

## 2. Comportamiento de representación y sin cuota

- El croquis (`croquis-logic.js`, pura) deriva `personInside` de la presencia **conocida**
  (`PRESENT`/`ABSENT`) y solo usa `occupied` como fallback con `UNKNOWN`; un `PRESENT` anterior no
  vuelve a colocar al muñeco dentro tras un `ABSENT`. El panel (`almacen.js`) muestra `SALIENDO` /
  `OCUPADO` / `LIBRE` y "Dentro" solo con `PRESENT`.
- El motor F81/RF-104.4 (cierre con presencia interior no termina la visita) **no cambia**.
- Sin nuevas rutas ni parámetros; sin sondeo periódico ni llamadas a la API de Tuya (RF-101 intacto):
  todo se resuelve con el estado ya persistido por push.

## 3. No regresión

- `/dashboard`, el motor de grabación y los contratos de las fases previas quedan intactos.
- Verificación: `cd /root/cerraduras/api && bash bin/run-tests.sh` con **0 failures**; **BLOCK 56**
  nuevo con marcadores F83.

## 4. Nota F80/F81

- Revisa parcialmente la Fase 80/RF-103.4 (la fase del croquis ya no se recoloca a `inside` por un
  `PRESENT` anterior a un `ABSENT`) y la Fase 81/RF-104.5 (con `UNKNOWN` + visita activa el muñeco se
  muestra atenuado, sin afirmar presencia).
- La Fase 82/RF-105 (listado de visitas) no se ve afectada.

---

# Fase 84: Antiruido del radar y reproducción fiel de la puerta (RF-107 / RF-108)

## 1. Base de datos

- `warehouse_visits.outcome` admite el nuevo valor **`NOISE`** (migración `0122`).
- `room_types` incorpora los umbrales configurables (idempotente):
  `warehouse_presence_min_moves` (def. 2), `warehouse_presence_min_events` (def. 3),
  `warehouse_presence_static_seconds` (def. 300).

## 2. `GET /almacen-api/visits` — conjunto devuelto por defecto

- **Cambio de comportamiento** (único consumidor el panel interno `/almacen`): se ocultan por defecto
  las visitas con `outcome='NOISE'` (falsos positivos del radar), además de los `NO_SHOW` con
  `entry_trigger='DOOR'` ya ocultos (F79). Se muestran con `include_noise=1` o `outcome=NOISE`.
- **Forma del JSON sin cambios**: `visits[]` conserva campos y tipos; solo cambia el conjunto por
  defecto. `include_no_show` mantiene su semántica.

## 3. `GET /almacen-api/visits/{id}` — campo aditivo `door`

```json
{
  "visit": {
    "...": "campos actuales sin cambios",
    "door": {
      "state_at_start": "OPEN" | "CLOSED" | null,
      "events": [ { "value": "OPEN"|"CLOSED", "occurred_at": "YYYY-MM-DDTHH:MM:SS.mmmZ" } ]
    }
  }
}
```

- `state_at_start`: último `PROXIMITY` **aplicado** anterior a `created_at` de la visita.
- `events[]`: eventos `PROXIMITY` aplicados en la ventana de la visita, ordenados por `occurred_at`.
- **Aditivo**: los clientes que no lo lean no se ven afectados.

## 4. Sin cuota Tuya / no regresión

- Todo se resuelve con BD local y push ya persistido; no se añade ninguna llamada a la API de Tuya
  (RF-101 intacto) ni sondeo periódico.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 57** nuevo con marcadores F84.
  Los tests F80 (credibilidad al instante) permanecen.

---

# Fase 85: Modelo de detección del pack almacén (RF-109…RF-114)

## 1. `POST /almacen-api/sensors/refresh`

- **Forma sin cambios**: petición `{ room_id? }`; respuesta `{ ok, probed, reason?, applied?, error?, state }`.
- **Comportamiento nuevo**: si el cooldown está vigente **pero** `state.live.door_stale === true` y hay
  un evento `PROXIMITY` aplicado posterior a `devices.meta_json.status_probed_at`, se ejecuta la
  lectura y se responde con `reason:"unresolved_transition"` (valor **aditivo** de `reason`; los
  existentes `ok`/`throttled`/`no_door_sensor`/`unavailable`/`quota` no cambian).
- Se mantiene el respeto al presupuesto compartido (`api/run/tuya-quota.json`).

## 2. Motor de visitas de almacén (`warehouse_visits`)

- **Sin cambio de forma**: `entry_trigger` ∈ `QR|DOOR|PRESENCE`; `outcome` ∈
  `ENTERED|NO_SHOW|ANONYMOUS|DENIED|NOISE`; campos y tipos iguales.
- **Cambio de comportamiento**:
  - Una **re-entrada** tras `ABSENT` crea una **fila nueva** con `entry_trigger='PRESENCE'` (la
    anterior conserva su `exited_at`).
  - `QR_OK` (o `QR_OK`+apertura) **sin** presencia en `X` descarta **todas** las grabaciones
    (`camera_recordings.status='DISCARDED'`) y deja la visita en `NO_SHOW`.
- **`camera_recordings`**: la visita nueva genera sus propias filas EXT+INT; el recorder no arranca
  un `PENDING` cuyo `device_id` ya tenga una fila `RECORDING` (sin cambio de esquema).

## 3. `room_types.warehouse_reentry_context_seconds`

- Columna nueva (migración `0123`), `INT UNSIGNED NOT NULL DEFAULT 300`, idempotente.
  `ALMACEN_BEBIDAS` queda a `300`. Configura RF-112 sin desplegar.

## 4. `POST /almacen-api/door/open`

- **Forma sin cambios**. Efecto lateral aditivo: emite `EV_DOOR_OPEN` al motor del almacén con
  `source='panel'`. La respuesta puede incluir `visit_started` (booleano, **aditivo**); los clientes
  actuales lo ignoran.

## 5. Panel `/almacen` (UI)

- Filtro de resultados: nueva opción `NOISE` y checkbox **"mostrar descartes"**
  (`include_noise=1` / `include_no_show=1`). **Sin rutas nuevas**.
- El croquis mantiene `PUERTA SIN DATOS` para `door_stale` y se auto-recupera con la sonda acotada.

## 6. Sin cuota Tuya / no regresión

- Todo se resuelve con push ya persistido + BD local; la única sonda REST nueva es la de
  `sensors/refresh` (ya existente, con presupuesto y cooldown). No se añade ningún temporizador.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 58** nuevo con marcadores F85.

---

# Fase 86: Puerta fiel ante reportes repetidos (RF-115)

## 1. `presence_events.discard_reason` — valor aditivo `refresh`

- La columna es `VARCHAR(16)`; se admite el valor **`refresh`** para los reportes reales de puerta
  con el mismo valor (aplicados al estado pero auditados como descarte-refresco). **Sin migración**
  y sin cambio de forma.
- Valores existentes sin cambios: `duplicate`, `stale`, `noop`, `no_context`.

## 2. Estado IoT (`iot_sessions`)

- **Sin cambio de forma**. Comportamiento: un `refresh` de `PROXIMITY` actualiza
  `last_door_event_at` y `last_open_at`/`last_close_at` sin cambiar `door_state`/`last_door_value`.
- `GET /almacen-api/state` refleja la frescura resultante (`door_age_seconds`/`door_stale`) sin
  campos nuevos.

## 3. Motor del almacén

- **Sin cambio de forma**. Un `refresh` de puerta alimenta `WarehouseRecordingService::onSignal`
  como si fuera un APPLY; en `IDLE`, un `OPEN` crea visita `DOOR` (consistente con RF-109).
- RF-112 queda revisada: la re-entrada exige `door_state='OPEN'` (contexto de puerta).

## 4. Sin rutas nuevas / sin cuota / no regresión

- No se añaden endpoints ni llamadas a Tuya; el resync REST sigue en `noop`.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 59** nuevo con marcadores F86.

---

# Fase 87: Veracidad de presencia y limpieza de grabaciones (RF-116…RF-121)

## §F87.1 `GET /almacen-api/state` — `live.presence_stale` (aditivo)

- **Forma sin cambios** salvo un campo **aditivo** en `live`:
  ```json
  "live": {
    "presence_state": "PRESENT",
    "presence_age_seconds": 612,
    "presence_stale": true,
    "door_stale_seconds": 300,
    "door_stale": false
  }
  ```
- `presence_stale` (bool) = `presence_state === 'PRESENT'` y `presence_age_seconds` es `null` o
  supera `PRESENCE_STALE_SECONDS` (def. 180). Los clientes que lo ignoren no cambian.
- `warehouse.occupied` pasa a `false` cuando la presencia está stale (asesorar LIBRE), sin cerrar la
  visita ni cambiar `warehouse.state`. Semántica aditiva, misma forma del bloque `warehouse`.

## §F87.2 Panel `/almacen` (UI) — presencia honesta

- El croquis usa `presence_stale`: chip de presencia "SIN DATOS" y `personInside=false`; no se pinta
  el monigote dentro. **Sin rutas nuevas** y sin polling.

## §F87.3 Evidencia de visita por presencia (interna)

- **Sin cambio de formato de API**. Cambia el criterio interno de `PresenceEvidence::isConfirmed`:
  confirmación por `moves >= min_moves` (def. 2), `seconds >= static_seconds` (def. **1800**) o
  evento de puerta aplicado. `min_events` deja de usarse.
- Migración `0124` (idempotente): `warehouse_presence_static_seconds` default `1800` y valor `1800`
  para `ALMACEN_BEBIDAS`; declara `system_settings.warehouse.retention_days='1'` sin pisar valores.

## §F87.4 Grabación fiel al ciclo de puerta (interna)

- Nueva acción `A_ENSURE_RECORDING` (interno del motor). `RECORDING_INSIDE + DOOR_OPEN` la emite; el
  servicio arranca EXT+INT solo si no hay grabación `PENDING`/`RECORDING` para la visita.
- El tope `WAREHOUSE_MAX_RECORDING_SECONDS` (60 en pruebas) **no cambia**; no se encadenan clips.

## §F87.5 Descarte de grabaciones (interno / datos)

- `camera_recordings` gana uso de `discard_requested` sobre estados distintos de `DISCARDED`. Sin
  cambio de columnas. El recorder borra fichero + póster y pasa a `DISCARDED`.

## §F87.6 Retención (operativa)

- Sin cambios de API. Nuevo timer systemd diario que ejecuta `warehouse-retention.php`; el
  presupuesto de cuota Tuya no se toca (solo BD/filesystem).

## §F87.7 Sin cuota / no regresión

- Ningún endpoint, job ni timer llama a la API de Tuya. La única sonda REST sigue siendo
  `POST /almacen-api/sensors/refresh` (bajo demanda).
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 60** nuevo con marcadores F87.

---

# Fase 88: Presencia robusta por fusión de sensores (RF-122…RF-126)

## §F88.1 `POST /almacen-api/motion` (nuevo)

- **Uso interno** (loopback, LAN sin auth): el worker de movimiento publica que una cámara ha
  detectado movimiento.
- Request: `{ "device_id": 325 }`.
- Respuesta `200`: `{ "ok": true, "device_id": 325, "at": "2026-10-08 10:00:00.123" }`.
- `400` si falta `device_id`; `404` si no es una cámara de una sala `ALMACEN_BEBIDAS`.
- Efecto: `devices.last_motion_at = UTC_TIMESTAMP(3)`. Sin cuota Tuya.

## §F88.2 `GET /almacen-api/cameras` y `GET /almacen-api/state` (aditivo)

- Cada cámara añade:
  ```json
  { "last_motion_at": "2026-10-08 10:00:00.123", "motion_active": true }
  ```
- `live` añade `motion_active` (bool) y `motion_age_seconds` (int|null). Los campos anteriores no
  cambian de forma.

## §F88.3 Decisión de presencia (interna)

- Nuevo valor de `presence_events.discard_reason`: **`uncorroborated`** (`VARCHAR(16)` lo admite;
  sin migración de columna).
- Un `PRESENT` de radar `TUYA` en `ALMACEN_BEBIDAS` sin evidencia física se audita `uncorroborated`
  y **no** cambia `iot_sessions` ni dispara el motor del almacén.
- Evidencia física = movimiento de cámara INTERIOR reciente (`FUSION_MOTION_WINDOW_SECONDS`, def.
  20 s) **o** evento de puerta reciente (`FUSION_DOOR_WINDOW_SECONDS`, def. 90 s). Configurable por
  `.env`; `FUSION_INCLUDE_EXTERIOR` (def. false) añade la cámara EXTERIOR.

## §F88.4 `devices.last_motion_at` (migración 0125)

```sql
ALTER TABLE devices ADD COLUMN IF NOT EXISTS last_motion_at DATETIME(3) NULL;
```
Columna idempotente, sin backfill.

## §F88.5 Sin cuota / no regresión

- El worker de movimiento y `POST /almacen-api/motion` son locales; no tocan Tuya.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 61** nuevo con marcadores F88.

---

# Fase 89: Contrato interno del firmware productivo R35D-B

> **No hay cambios de contrato HTTP.** Se reutilizan exactamente los endpoints
> de F1/F33/F39/F40 documentados arriba. Esta sección fija el contrato de
> hardware/operación del sketch `scanner-relay-prod-r35d.ino`.

## §F89.1 Pines y niveles

| Recurso | GPIO | Contrato |
|---|---|---|
| UART1 RX — R35D-B | 18 | Entrada, 9600 8N1 |
| UART1 TX — R35D-B | 17 | Salida, no se usa en operación normal |
| DIR RS-485 | 7 | Salida: **LOW = lectura**, HIGH = escritura |
| Cerradura | 15 | Salida **activo-alto**: HIGH = activado, LOW = reposo |
| LED rojo externo | 1 | Salida; ON = cerrado |
| LED verde externo | 2 | Salida; ON = apertura (3 s) |
| Pulsador | 9 | Entrada `INPUT_PULLUP`; LOW = pulsado |

- El LED verde integrado de la placa está en GPIO15 (macro `LED_GREEN` del
  variant) y **no** es el indicador de apertura: parpadea con la cerradura.
- `Serial1` se inicializa en `setup()`, después de `initVariant()`. El sketch no
  habilita el host USB ni reutiliza GPIO17/18 como control USB.

## §F89.2 Protocolo del lector

- Texto ASCII imprimible terminado en **CRLF** (`0D 0A`). **No es MODBUS.**
- El firmware cierra tramas por `\n` o por silencio de 120 ms, recorta CR/LF y
  rechaza bytes no imprimibles. `QR_MIN_LEN = 8`; **no** exige dos puntos.
- El texto se envía tal cual a `POST /api/v1/qr/validate`:
  ```json
  {"qr_text":"<texto leído>","device_id":"<chipId>"}
  ```
  Solo HTTP 200 inicia la apertura. No hay token hardcodeado.
- Mismo token: ignorado durante 2000 ms.

## §F89.3 Secuencia de cerradura

```text
GPIO15 HIGH 250 ms
125 × (HIGH 1 ms / LOW 1 ms)
30  × (HIGH 5 ms / LOW 5 ms)
GPIO15 LOW (reposo)
```

- Se ejecuta en una tarea FreeRTOS dedicada; no bloquea `loop()` ni TLS.
- `checkLock` (comando `check`) hace un pulso de 5 ms HIGH y no se solapa con
  una apertura.

## §F89.4 LEDs y pulsador

- Reposo: rojo ON, verde OFF.
- Apertura: rojo OFF, verde ON durante `OPEN_LED_MS` (3000); después vuelve a
  reposo.
- Diagnóstico de arranque por parpadeos del **rojo** (1 normal, 2 cuelgue SW,
  3 brownout), restaurando rojo fijo.
- GPIO21: identify en runtime; mantenido al arrancar ejecuta
  `factoryResetProvisioning()` (solo WiFi) y reinicia.

## §F89.5 Diagnóstico de rechazos

`POST /api/v1/devices/qr-rejected` conserva el cuerpo de FIX #1 y añade
`"fw":"r35d-prod"`:

```json
{"external_id":"<chipId>","len":12,"dots":0,
 "hex_head":"...","hex_tail":"...","fw":"r35d-prod"}
```

El endpoint lo acepta sin cambios (campo aditivo).

## §F89.6 Verificación

- Compilación: `arduino-cli compile --fqbn esp32:esp32:esp32s3usbotg`.
- Unit: `php api/tests/Unit/R35dProductionSketchTest.php`.
- Regresión: `cd api && bash bin/run-tests.sh` con 0 failures.
- Sin polling Tuya (F74/RF-87 y F78/RF-101 intactos).


# §F93 — Contratos de calibración y presencia

## §F93.1 `GET /dashboard-api/presence-calibrate/status?room_id=N`

Aditivo. Tuya conserva su forma. Con transporte Zigbee:

```json
{
  "room_id": 14,
  "transport": "ZIGBEE2MQTT",
  "device": {"id": 42, "external_id": "0xa4c1...", "label": "...", "transport": "ZIGBEE2MQTT", "online": true},
  "dp_caps": {"far_min": 15, "far_max": 950, "far_step": 15,
              "sens_min": 0, "sens_max": 9, "off_far": null,
              "target_scale": 1, "near_min": 0},
  "far_detection": 600,
  "near_detection": 60,
  "sensitivity": 7,
  "detection_delay_s": 0.1,
  "fading_time_s": 15,
  "presence_state": "presence",
  "target_distance_m": 2.4,
  "illuminance_value": 55,
  "mode": "ON",
  "effective_presence": "PRESENT",
  "settings": {"radar_sensitivity": 7, "minimum_range": 0.6, "maximum_range": 6,
               "detection_delay": 0.1, "fading_time": 15},
  "settings_at": "2026-10-28 10:00:00.123",
  "settings_age_seconds": 2,
  "stale": false,
  "saved": {"source": "dashboard-calib-zigbee", "calibrated_at": "...",
            "maximum_range": 6, "radar_sensitivity": 7}
}
```

`far_detection`/`near_detection` se expresan en **cm** para reutilizar el panel;
`settings` conserva las unidades del dispositivo. Si el último push tiene más de
300 s, `stale=true`, `presence_state` y `effective_presence` son `null` (el panel no
afirma presencia con una señal vieja).

## §F93.2 `POST /dashboard-api/presence-calibrate/set`

Cuerpo Zigbee (todos opcionales, al menos uno):

```json
{"room_id": 14, "persist": true,
 "far_detection": 600, "sensitivity": 7,
 "minimum_range_m": 0.6, "detection_delay_s": 0.1, "fading_time_s": 15}
```

Respuesta:

```json
{"ok": true, "applied": true, "persisted": true, "saved": {...},
 "warning": null, "published_at": "...", "commands": {"maximum_range": 6, "radar_sensitivity": 7},
 "status": { ...ver §F93.1... }}
```

- `400` parámetro inválido o sin parámetros.
- `502`/error de publicación: `ok=false`, `applied=false`.
- `applied=true` exige un evento nuevo con `meta.settings` coincidente.
- `persist=true` sin `applied` no guarda.

## §F93.3 `GET /api/v1/rooms/{id}/live`

Aditivo: `presence_decision` = última decisión radar auditada, o `null`.

```json
"presence_decision": {"state": "CANDIDATE_ABSENT", "raw": "ABSENT",
  "confirmed": false, "apply": false, "discard_reason": "candidate_absent",
  "reports": 1, "span_seconds": 0, "decided_at": "..."}
```

## §F93.4 Decisión radar

`apply = confirmed`. Estados: `UNKNOWN`, `CANDIDATE_PRESENT`, `PRESENT_CONFIRMED`,
`CANDIDATE_ABSENT`, `ABSENT_CONFIRMED`. `discard_reason` para candidatos:
`candidate`, `uncorroborated`, `candidate_absent`.

## §F93.5 Captura CLI (no es API)

```bash
php api/bin/sensor-capture.php --room=14 --duration=600
php api/bin/sensor-capture.php --mark=PUERTA_ABRE
php api/bin/sensor-capture.php --analyze=api/run/captures/14-....jsonl --mode=radar_only
```

JSONL: `{"type":"event"|"mark"|"session"|"session_end", ...}`. Solo lectura de BD;
sin MQTT ni Tuya.


# §F94 — Asistente de verificación de sensores

## §F94.1 Página

`GET /sensores` → HTML del asistente. Catálogo: `GET /assets/sensor-tests.json`.

## §F94.2 Contexto y eventos

`GET /dashboard-api/sensores/context?room_id=N`

```json
{"room": {"id": 14, "code": "almacenZigbee", "room_type_id": 1},
 "transport": "ZIGBEE2MQTT",
 "devices": {"presence": {...}, "proximity": {...}, "switch": {...}},
 "live": {"door_state": "...", "presence_state": "...", "presence_stale": false,
          "presence_decision": {...}|null, "...": "..."},
 "settings": {...}, "settings_at": "...", "settings_age_seconds": 3,
 "effects": {"visits": 0, "recordings": 0, "stays": 0, "access_events": 0,
             "anomalies": 0, "switch_on": 0},
 "events": [{"id": 1, "sensor": "PRESENCE", "value": "PRESENT", "applied": true,
             "discard_reason": null, "radar_state": "PRESENT_CONFIRMED"}]}
```

`GET /dashboard-api/sensores/events?room_id=N&limit=25` → últimos eventos + `live` +
`settings` (solo lectura local).

## §F94.3 Corrida y pasos

- `POST /dashboard-api/sensores/run/start` `{room_id, operator}` → `201 {run}`.
- `POST /dashboard-api/sensores/step/start` `{run_id, step_id, reset?}` → `{step}`.
  No reinicia un paso ya validado salvo `reset=true`.
- `POST /dashboard-api/sensores/step/check`
  `{run_id, step_id, override?, notes?}` →
  `{status, verdict:{status,reason,details}, evidence:{...}, summary:{...}, log_file}`.
  `override ∈ {PASS,FAIL,SKIP}` sustituye el resultado automático y conserva el original
  en `verdict.details.auto`.
- `POST /dashboard-api/sensores/run/finish` `{run_id}` → `{run}` con `summary`.
- `GET /dashboard-api/sensores/runs` → lista de resúmenes.
- `GET /dashboard-api/sensores/get?id=RUN` → corrida completa.
- `GET /dashboard-api/sensores/export?id=RUN&format=json|md` → descarga.

Errores: `400` parámetros, `404` corrida/paso/sala.

## §F94.4 Almacenamiento

`api/run/sensores/<run_id>.json` + `.jsonl`, permisos 0600, `run_id`
`^[A-Za-z0-9_-]{1,80}$`. Sin migración de BD y sin secretos.


# §F95 — API del flujo universal

## §F95.1 Preflight y salas

- `GET /dashboard-api/sensores/v2/rooms`
- `GET /dashboard-api/sensores/v2/preflight?room_id=N` → `room`, `devices`
  (proximity/presence/switch con `fresh`, `last_seen_age_seconds`, `model`,
  `door_polarity`, `switch_state`), `settings`, `live`, `issues`, `can_start`,
  `plan`, `active_attempt`.

## §F95.2 Corrida e intentos

- `POST .../v2/run/start` `{room_id, operator}` → `201 {run, plan}`.
- `POST .../v2/run/reset` `{run_id, operator?}` → `201 {old_run_id, run, plan}`.
  Archiva la corrida actual como `abandoned`, cancela/audita intentos activos y crea
  una corrida nueva desde Puerta; conserva ambos archivos de auditoría.
- `POST .../v2/attempt/start` `{run_id, step_id}` → `201 {attempt}`;
  `409 attempt_in_progress`; `409 polarity_not_checked` para `door`.
- `POST .../v2/attempt/check` `{run_id, step_id, attempt_id, check_id, human?}` →
  `{status, verdict, attempt, summary}`; idempotente por `attempt_id`+`check_id`;
  `409 attempt_not_active`.
- `POST .../v2/attempt/cancel` `{run_id, step_id, attempt_id}`.
- `POST .../v2/run/finish` `{run_id}` → `{run}` con `verdict` y `soak`.
- `POST .../v2/run/soak` `{run_id}` → 422 `too_early` si <30 min; si no,
  `{soak, verdict}`.

## §F95.3 Acciones

- `POST .../v2/door/polarity` `{room_id, run_id?, physical:"CLOSED"|restore}`
  → `{polarity, raw, session_state, message}`; 422 si no hay evento fresco.
- `POST .../v2/radar/tune` `{run_id, step_id, attempt_id, phase:"inside"|"outside"}`
  → `{action, applied, settings, detected}`.
- `POST .../v2/switch/test` `{room_id, action:"ON"|"OFF"}` →
  `{ok, reported_state, pending_confirmation}`.

## §F95.4 Lectura e informes

- `GET .../v2/runs` · `GET .../v2/get?id=` · `GET .../v2/export?id=&format=json|md`
- `GET .../v2/events?room_id=N`

Estados de paso: `PENDING`, `IN_PROGRESS`, `PASS`, `FAIL`, `SKIP`, `UNVERIFIED`.
Veredicto: `CORRECT`, `WITH_RESERVES`, `REVIEW`, `INCOMPLETE`, `NOT_EVALUABLE`.

## §F96 — Llaves y fichas NFC

- `GET /api/v1/nfc-cards?status=&q=` → `{data:[card]}`.
- `POST /api/v1/nfc-cards` `{number, code, notes?}` → `201 {data:card}`;
  `409 nfc_number_exists|nfc_code_exists`.
- `PATCH /api/v1/nfc-cards/{id}` `{number?, notes?}`; `DELETE` desactiva.
- `GET /api/v1/keys?status=&owner_type=&worker_id=&role_id=&key_type=&q=`.
- `POST /api/v1/keys` `{label, owner_type, worker_id|role_id, key_type,
  valid_until, all_room_types, room_type_ids[], nfc_card_id?, notes?}` →
  `201 {data:key}`; QR incluye `qr_token` **solo en esta respuesta**.
- `GET/PATCH/DELETE /api/v1/keys/{id}`; `POST /api/v1/keys/{id}/qr` regenera el
  token (solo QR activo no caducado).
- `GET /api/v1/keys/defaults?worker_id=|role_id=` → `{room_type_ids, source}`.
- `POST /api/v1/keys/validate` `{qr_text|ficha_code, room_id?, device_id}` →
  `{allow, key_id, owner_type, worker_id, room_id, room_type_id, action}`.
- `GET /api/v1/keys/accesses?worker_id=&key_id=&result=&from=&to=`.
- `GET /api/v1/keys/{id}/accesses`.
- `/api/v1/qr/validate` y `/api/v1/workers/qr/validate` aceptan tokens `sub=key`.

Errores de llave: `key_expired`, `key_revoked`, `key_room_denied`,
`room_unresolved`, `already_inside`, `ficha_invalid`, `ficha_unassigned`.

### Diagnóstico serie del R35D-B

- Salida de `r35d-tag-probe.ino` por USB/UART0 a **115200**, DTR/RTS off.
- Por cada trama: `[TAG] seq`, `len`, `term` (`CRLF|CR|LF|NONE`), `HEX`, `ASCII`,
  `content` y una pista (`possible-EM-UID`, `possible-QR/text`, `unknown`).
- `[ALIVE] uptime`, `frames`, `bytes`, `heap` cada 5 s.
- No hay contrato HTTP: el sketch no llama a la API.

---

# F97 — Contratos de variantes ESP y canal de puerta

## Dispositivos

`GET /api/v1/devices`, `GET /api/v1/rooms/{id}/devices` y el detalle de pack
añaden, de forma aditiva:

```json
{"kind":"RPI","subtype":"IMAN","firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10"}
```

- `POST /api/v1/devices/register` y `POST /api/v1/rooms/{id}/devices` aceptan
  `subtype` para `kind=RPI`: `CERRADURA|IMAN`. Omitirlo equivale a `CERRADURA`.
- `PATCH /api/v1/devices/{id}` acepta `subtype`, pero el panel no lo ofrece
  para un RPI ya creado.
- Un subtipo no válido responde `422 subtype_invalid`.
- `POST /api/v1/factory-devices/{id}/claim` acepta `subtype`; sin él crea
  `CERRADURA`.

## Heartbeat

`POST /dashboard-api/device-heartbeat` acepta aditivamente:

```json
{"external_id":"<chip>","sub_kinds":["RPI","SCANNER","LOCK"],
 "firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10"}
```

Respuesta aditiva:

```json
{"ok":true,"has_pending_commands":false,
 "firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10","variant_mismatch":false}
```

`variant_mismatch` compara la variante declarada con el subtipo configurado.
No cambia el subtipo ni bloquea la operación.

## SSE de puerta para ESP-imán

`GET /dashboard-api/door-events?external_id=<chip>&since_id=<id>`
con `X-API-Key` de la credencial individual del ESP.

- `401` sin credencial válida.
- `403 device_mismatch` si `external_id` no es el del cliente.
- `403 variant_mismatch` si el dispositivo no es `RPI` + `IMAN`.
- `409 device_without_pack|room_not_found|door_sensor_unavailable` si falta la
  asociación o no hay `PROXIMITY` Zigbee en el pack.
- `200 text/event-stream` con:

```text
event: snapshot
data: {"protocol":1,"door_state":"CLOSED","last_event_id":123,"contiguous":true,
       "since_id":123,"sensor_external_id":"0x...","ts":"..."}

event: door
data: {"protocol":1,"event_id":124,"state":"OPEN",
       "occurred_at":"...","received_at":"..."}
```

`contiguous` es `false` si `since_id` es 0, mayor que el último id o si hay
eventos aplicados intermedios. El firmware no rearma con un snapshot no
contiguo. Si `state_source=event` y `since_id>0`, el servidor reproduce los
eventos aplicados perdidos (en orden) para reconstruir la transición. Con
`manual_confirm`/`invalidated` no se reenvía historia antigua.
# Contracts — Cerraduras Hotel

> **F92 — Estado**: aprobado; implementación en curso.
> **F91 — Estado**: contratos aprobados para provisión aislada, ingesta con ACK posterior a
> persistencia, presencia por radar y luz operativa. Implementación pendiente.
> **F90 — Estado**: software, paquete de despliegue y tres dispositivos emparejados en banco;
> mapping definitivo, caracterización funcional e integración pendientes.

---

# Fase 92: Contratos del estado de conectividad por transporte

## `GET /dashboard-api/device-status?room_id=N`

Sin cambios de forma; semántica actualizada:

- `tuya_cloud`: `true` solo para `transport=TUYA`, o para filas legacy `transport=NULL` con
  `kind` en `PRESENCE|PROXIMITY|SWITCH`.
- `state`: `online|offline|unknown` (se mantiene).
- `online`: `true|false|null` (se mantiene).
- Aditivo por dispositivo:
  - `liveness_source`: `camera_probe|zigbee_availability|zigbee_push|tuya_probe|tuya_push|
    esp32_heartbeat|none`.
  - `liveness_reason`: `not_probed|stale|no_signal|missing_mapping|quarantine|unknown_transport|
    null`.
- `online_probed_at` pasa a significar «última verificación de conectividad» para cámara/Zigbee
  (Tuya conserva su semántica).

## `POST /dashboard-api/ping-all-devices`

Cuerpo:

```json
{"device_ids":[1,2,3],"verify_tuya":true,"verify_cameras":true}
```

- `verify_tuya` (existente): solo afecta a dispositivos de categoría Tuya.
- `verify_cameras` (nuevo, default `false`): ejecuta la sonda RTSP de las cámaras indicadas.
- Resultado por dispositivo (misma forma, valores nuevos):
  - Zigbee: `checked_via="ZIGBEE"`, estado calculado sin red.
  - Cámara: `checked_via="CAMERA"`, `state` = `online|offline|unknown`.
  - Tuya: `checked_via="TUYA"` (solo categoría Tuya).
  - ESP32: `checked_via="PULL"|"HEARTBEAT"`.
- Ningún dispositivo con `transport` distinto de Tuya ejecuta `GET /v1.0/iot-03/devices/{id}`.

## Availability Zigbee

- Topic: `<base>/availability`, payload `online|offline`.
- Persistencia: `devices.online_state` (`1|0`) y `devices.online_probed_at` (UTC).
- No genera evento de dominio ni modifica `iot_sessions`.

## Sonda de cámara

- Entrada: `meta_json.rtsp_url`.
- Sin `rtsp_url`, con `meta.enabled=false` o URL inválida → `unknown`, sin red.
- Timeout máximo: 3 s por cámara; fallback TCP 2 s si `ffprobe` no está disponible.
- Las credenciales de la URL no se incluyen en logs, errores ni respuestas.

## Errores

- `400` si falta `device_ids`.
- Un fallo de sonda no es error HTTP: se devuelve `state="unknown"` con `error` descriptivo.
- No se crean rutas nuevas.

---

# Fase 91: Contratos de la integración Zigbee aislada

## Límite

Esta fase amplía de forma **aditiva** el contrato F90. No cambia la forma de las rutas públicas
existentes ni introduce polling Tuya. Zigbee2MQTT y Mosquitto siguen siendo locales; el panel y la
API no exponen el broker.

## Configuración

| Variable | Default | Regla |
|---|---|---|
| `ZIGBEE_INGRESS_ENABLED` | `false` | Solo `true`/`1` inicia el ingreso MQTT. |
| `ZIGBEE_MQTT_HOST` | `127.0.0.1` | Host del broker. |
| `ZIGBEE_MQTT_PORT` | `1883` | Entero 1–65535. |
| `ZIGBEE_MQTT_TOPIC_PREFIX` | `zigbee2mqtt` | Prefijo suscrito. |
| `ZIGBEE_MQTT_CLIENT_ID` | `cerraduras-zigbee-ingress` | Sesión persistente; una instancia por id. |
| `ZIGBEE_MQTT_USERNAME` / `ZIGBEE_MQTT_PASSWORD_FILE` | — | Credenciales fuera de Git; nunca en `argv` ni logs. |
| `ZIGBEE_MAP_FILE` | `config/zigbee2mqtt-devices.json` | Mapa v2; debe existir y validar al habilitar. |
| `ZIGBEE_SPOOL_DIR` | `run/zigbee-spool` | Fuera de Git, permisos `0700`. |
| `ZIGBEE_SPOOL_MAX_AGE_SECONDS` | `86400` | Antigüedad máxima antes de backpressure. |
| `ZIGBEE_SPOOL_MAX_FILES` | `10000` | Límite de pendientes. |
| `ZIGBEE_SPOOL_MAX_BYTES` | `268435456` | Límite de bytes pendientes. |
| `ZIGBEE_SWITCH_TIMEOUT_SECONDS` | `5` | Espera de confirmación de estado. |
| `ZIGBEE_SWITCH_MAX_ATTEMPTS` | `2` | Intentos acotados; nunca bucle. |
| `ZIGBEE_PRESENCE_STALE_SECONDS` | `180` | Frescura por defecto; configurable por tipo de sala. |

Sin `ZIGBEE_INGRESS_ENABLED=true`, ni el ingreso ni el consumidor de spool escriben en dominio.
El mapa ausente, vacío o inválido hace fallar el arranque antes de conectar.

## Mapa v2

El ejemplo F90 de `contact` queda **derogado** por invertir la semántica observada. El mapa v2 es:

```json
{
  "version": 2,
  "devices": {
    "zigbee2mqtt/almacen-zb-puerta": {
      "external_id": "0xc09b9efffef431fb",
      "entities": {
        "contact": {"sensor": "PROXIMITY", "values": {"true": "OPEN", "false": "CLOSED"}}
      }
    },
    "zigbee2mqtt/almacen-zb-presencia": {
      "external_id": "0xa4c138b2a3c49dbe",
      "entities": {
        "presence": {"sensor": "PRESENCE", "values": {"true": "PRESENT", "false": "ABSENT"}}
      }
    },
    "zigbee2mqtt/almacen-zb-luz": {
      "external_id": "0xf044d3fffecd9e8e",
      "entities": {
        "state": {"sensor": "SWITCH", "values": {"ON": "ON", "OFF": "OFF"}}
      }
    }
  }
}
```

Reglas:

- `version` obligatoria; `1` sigue admitido solo para `contact`/`occupancy` legacy.
- Cada topic declara `external_id` y una tabla exhaustiva `values`.
- `contact` → `PROXIMITY` (`OPEN|CLOSED`), `presence` → `PRESENCE` (`PRESENT|ABSENT`),
  `state` → `SWITCH` (`ON|OFF`). Un `state` mapeado a `PROXIMITY` en v2 es inválido.
- `availability` se registra como diagnóstico `online|offline`; no genera evento de dominio.
- Los topics `*-oficina` se rechazan en el mapa productivo.
- JSON inválido, >64 KiB, topic no mapeado, valor no mapeado o dispositivo desconocido se
  descartan con diagnóstico sin mutar estado.

## Spool de entrada

Cada registro es un JSON con este contrato:

```json
{
  "schema": 1,
  "topic": "zigbee2mqtt/almacen-zb-puerta",
  "payload": "{\"contact\":true,\"linkquality\":150}",
  "payload_sha256": "<sha256-hex>",
  "qos": 1,
  "dup": false,
  "received_at": "2026-10-27T09:00:00.000Z",
  "attempts": 0,
  "bootstrap": false
}
```

- `received_at` es UTC con milisegundos y se fija al persistir, no al procesar.
- `bootstrap=true` identifica un mensaje retenido/recuperado al arrancar: actualiza el último
  valor conocido y **no** crea una transición.
- La escritura es atómica (`tmp` + `fsync` + `rename`). El ACK QoS 1 se emite después.
- El consumidor mueve el registro a `processed/` solo tras el éxito del dominio; tras el límite de
  reintentos pasa a `quarantine/`.
- Antigüedad, número y bytes están acotados. Al superar un límite se deja de confirmar; no se
  descarta silenciosamente.
- El replay requiere confirmación, conserva el original y marca la copia para auditoría.
- Garantía declarada: at-least-once broker→spool; la deduplicación de dominio evita efectos
  duplicados. No se declara exactly-once.

## Evento canónico interno

### Puerta y presencia

```json
{
  "device_external_id": "0xc09b9efffef431fb",
  "sensor": "PROXIMITY",
  "value": "OPEN",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "2026-10-27T09:00:00.000Z",
  "source_event_id": "z2m-<sha256-topic-payload-entity-received_at>",
  "meta": {
    "source": "zigbee2mqtt",
    "topic": "zigbee2mqtt/almacen-zb-puerta",
    "entity": "contact",
    "bootstrap": false
  }
}
```

- `source_event_id` incluye `received_at` con ms para no colapsar una transición real posterior.
  La idempotencia sigue en `IotSessionService`.
- `meta.bootstrap=true` no genera transición.
- `provider` es siempre `ZIGBEE2MQTT`.

### Luz

```json
{
  "device_external_id": "0xf044d3fffecd9e8e",
  "sensor": "SWITCH",
  "value": "ON",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "2026-10-27T09:00:00.000Z",
  "source_event_id": "z2m-<sha256>",
  "meta": {"source": "zigbee2mqtt", "topic": "zigbee2mqtt/almacen-zb-luz", "entity": "state"}
}
```

El evento `SWITCH` actualiza el estado confirmado del dispositivo y notifica al panel; no entra en
la máquina de estados de puerta/presencia ni crea visitas.

## Decisión de presencia

La API y la auditoría exponen de forma aditiva:

```json
{
  "mode": "camera_fusion|radar_door|radar_only_shadow|radar_only|mixed",
  "raw": "PRESENT|ABSENT|UNKNOWN",
  "state": "UNKNOWN|CANDIDATE_PRESENT|PRESENT_CONFIRMED|CANDIDATE_ABSENT|ABSENT_CONFIRMED",
  "confirmed": true,
  "evidence_score": 8,
  "reports": 4,
  "span_seconds": 7.2,
  "door_corroborated": false,
  "stale": false,
  "discard_reason": "uncorroborated|candidate|stale|null",
  "decided_at": "2026-10-27T09:00:07.200Z",
  "shadow": {
    "state": "PRESENT_CONFIRMED",
    "confirmed": true,
    "disagrees": false
  }
}
```

`shadow` solo aparece en `radar_only_shadow`. Solo `state=PRESENT_CONFIRMED` y `confirmed=true`
pueden generar `EV_PRESENT` en modos radar.

## Columnas de configuración

Añadidas de forma aditiva a `room_types`:

| Columna | Default | Regla |
|---|---|---|
| `presence_mode` | `camera_fusion` | Enum de los cuatro modos. |
| `presence_confirm_reports` | `3` | 1–20. |
| `presence_confirm_window_seconds` | `12` | 1–300. |
| `presence_min_span_seconds` | `6` | 0–300. |
| `presence_hold_seconds` | `20` | 0–600. |
| `presence_absent_reports` | `3` | 1–20. |
| `presence_absent_window_seconds` | `30` | 1–600. |
| `presence_door_window_seconds` | `90` | 0–600. |
| `presence_stale_seconds` | `180` | 30–86400. |

`almacenZigbee` se provisiona con `mixed`. `radar_only` requiere aprobación explícita tras la
aceptación.

## API aditiva

### Dispositivos y panel

- `GET /api/v1/devices`, `GET /api/v1/rooms/{id}/devices`, pack detail y
  `GET /dashboard-api/device-status` incluyen:
  - `transport`: `TUYA|ZIGBEE2MQTT|LOCAL|SIMULATED|UNKNOWN`.
  - `integration_status`: `{status, mapping_configured, last_signal_at,
    last_signal_age_seconds, reason}`.
- `POST /api/v1/devices/register` acepta `transport` opcional; default `UNKNOWN`.
- `PATCH /api/v1/devices/{id}` acepta `transport`.
- `GET/POST/PATCH /api/v1/rooms` y `POST /api/v1/rooms/{id}/apply-pack/{pack_id}` no cambian de
  forma. El panel usa `apply-pack`, no un `PATCH` de `pack_id`.

### Estado del almacén

`GET /almacen-api/state` añade:

```json
{
  "live": {
    "presence_decision": { "...": "contrato anterior" },
    "switch": {
      "state": "ON|OFF|UNKNOWN",
      "state_at": "2026-10-27T09:00:00.000Z",
      "transport": "ZIGBEE2MQTT",
      "confirmed": true,
      "pending_command": null
    }
  },
  "buffer": {
    "pending": 0,
    "quarantined": 0,
    "oldest_age_seconds": 0,
    "last_received_at": "2026-10-27T09:00:00.000Z",
    "last_processed_at": "2026-10-27T09:00:00.500Z"
  },
  "devices": [
    {"id": 1, "transport": "ZIGBEE2MQTT", "integration_status": {"status": "operational"}}
  ]
}
```

Los campos son aditivos; los clientes existentes ignoran lo que no conocen. El SSE incluye
`presence_decision`, `switch` y `buffer` en su fingerprint sin incluir edades que cambian cada
segundo.

## Control de luz

`POST /almacen-api/switch`

Request:

```json
{"state": "ON"}
```

- Resuelve el único `SWITCH` del pack de la sala activa.
- Usa el gateway del `transport` del dispositivo.
- Autorización: la misma que `POST /almacen-api/door/open`.
- Respuestas:
  - `200 {ok:true, state:"ON", confirmed:true, command_id}` cuando el estado ya está confirmado.
  - `202 {ok:true, state:"ON", confirmed:false, command_id}` cuando la orden se publicó y queda
    pendiente de confirmación.
  - `404` si la sala no tiene `SWITCH`.
  - `409` si el transporte no soporta control.
  - `503` si el transporte falla al publicar.
- No acepta `TOGGLE`. No hace polling. Un timeout deja la orden `unconfirmed` y se refleja en
  `pending_command`.

## Errores y diagnóstico

- El ingreso no responde por HTTP; registra métricas y estado en `api/run/zigbee-ingress-status.json`
  (sin secretos).
- El consumidor registra contadores de recibidos, procesados, descartados, duplicados,
  cuarentena, antigüedad y última entrega.
- Los motivos de descarte son estables y consultables: `unmapped_topic`, `unmapped_entity`,
  `unmapped_value`, `unknown_device`, `kind_mismatch`, `bootstrap`, `stale`, `uncorroborated`,
  `candidate`, `quarantine`.
- Ningún diagnóstico expone credenciales, payload completo de configuración ni claves de red.

## Endurecimiento del canal local (F91)

- `ALMACEN_MOTION_TOKEN` (vacío por defecto): si está configurado, `POST /almacen-api/motion`
  exige `X-Almacen-Motion-Token` y responde `403 motion_forbidden` si falta o no coincide.
- Sin token, solo se admite una petición directa desde `127.0.0.1`/`::1` sin
  `X-Forwarded-For`/`X-Real-IP`; en caso contrario `403 motion_auth_required`. Con reverse proxy
  debe configurarse el token.
- El spool usa directorios `0700` y ficheros `0600`. `--requeue` exige `--yes` y escribe
  `replay.log` con origen, destino, usuario y hash.
- Las credenciales MQTT no se pasan como argumentos ni se escriben en mapas, spool o logs.

## Compatibilidad y rollback

- El contrato F90 sigue válido para el worker legacy; F91 lo sustituye por ingreso con ACK
  posterior a persistencia.
- Desactivar un dispositivo Zigbee es retirar su entrada del mapa y su gateway de salida; no se
  borran auditoría, spool ni topología.
- Restaurar Tuya para un rol no cambia rutas ni cuerpos públicos.
- No se modifica `/live`, SSE, QR, reglas de salida ni el almacén existente salvo los campos
  aditivos indicados.

# Fase 90: Contrato del consumidor MQTT local

## Límite de contrato

Zigbee2MQTT publica en Mosquitto y un worker PHP opcional consume mediante `mosquitto_sub`. No se
publica ruta HTTP. El worker está **desactivado por defecto**; esta fase no instala ni inicia broker,
Zigbee2MQTT, systemd ni hardware. El prefijo/topic del fabricante se configura tras recibir los
equipos; no se codifican topics ni payloads de SNZB.

### Configuración del proceso

| Variable | Default | Regla |
|---|---|---|
| `ZIGBEE_MQTT_ENABLED` | `false` | Solo `true`/`1` habilita el consumo continuo. |
| `ZIGBEE_MQTT_HOST` | `127.0.0.1` | Host del broker local; sin conexión si el worker no está habilitado. |
| `ZIGBEE_MQTT_PORT` | `1883` | Entero 1–65535. |
| `ZIGBEE_MQTT_TOPIC_PREFIX` | `zigbee2mqtt` | Prefijo MQTT suscrito como `<prefix>/#`. |
| `ZIGBEE_MQTT_CLIENT_ID` | `cerraduras-zigbee-consumer` | Identificador de sesión persistente MQTT; una instancia activa por id. |
| `ZIGBEE_MQTT_MAP_FILE` | `config/zigbee2mqtt-devices.json` | Ruta JSON local; debe existir y validar al habilitar. |
| `MOSQUITTO_SUB_BIN` | `mosquitto_sub` | Cliente de línea de comandos Mosquitto >=1.6, validado solo al habilitar. |

El archivo de ejemplo `api/config/zigbee2mqtt-devices.example.json` tiene `devices` vacío y es solo
plantilla. Para habilitar consumo el mapa debe tener al menos un dispositivo; vacío o ausente falla
antes de conectar a MQTT/BD. Una entrada real declara el topic base y el `external_id` ya registrado:

```json
{
  "devices": {
    "zigbee2mqtt/<topic-descubierto>": {
      "external_id": "<external_id-registrado>",
      "entities": {
        "contact": {"sensor": "PROXIMITY", "values": {"true": "CLOSED", "false": "OPEN"}},
        "occupancy": {"sensor": "PRESENCE", "values": {"true": "PRESENT", "false": "ABSENT"}},
        "state": {"sensor": "PROXIMITY", "values": {"ON": "OPEN", "OFF": "CLOSED"}}
      }
    }
  }
}
```

Los valores del ejemplo son ilustrativos y solo son efectivos si se declaran por dispositivo; no
son defaults ni afirman semántica de un modelo. Cada entidad permitida debe declarar `sensor` y
tabla completa `values`; no se aceptan propiedades fuera de `contact`, `occupancy`, `state` ni
valores fuera del dominio (`PROXIMITY`: `OPEN|CLOSED`; `PRESENCE`: `PRESENT|ABSENT`). El parser
acepta valores JSON escalares solamente. `availability` en `<topic-base>/availability` admite
`online|offline` como diagnóstico y nunca genera evento de dominio. JSON inválido, >64 KiB, topic
no mapeado, property/value no mapeado o dispositivo desconocido se descarta sin mutación.

No se configuran credenciales de broker, TLS ni ACL en esta fase; antes de desplegar fuera del host/red de
confianza deben aprobarse junto con la ubicación definitiva del broker. No almacenar credenciales
en el mapa ni pasar datos sensibles como argumentos de proceso.

## Entrada canónica interna prevista

El adaptador solo podrá invocar el punto de entrada existente del dominio con un evento
normalizado equivalente a:

```json
{
  "device_external_id": "<identidad-descubierta>",
  "sensor": "PROXIMITY|PRESENCE",
  "value": "OPEN|CLOSED|PRESENT|ABSENT",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "<hora-de-recepción-ISO-8601-UTC-ms>",
  "source_event_id": "z2m-<sha256-topic-payload-entity-reception-second>",
  "meta": {
    "source": "zigbee2mqtt",
    "topic": "<topic-base>"
  }
}
```

- El mensaje de entrada se normaliza en cero o más eventos; cada entidad mapeada genera a lo sumo
  un evento. Hora de recepción UTC se usa como `occurred_at`, ya que no se presupone timestamp.
- `source_event_id` es SHA-256 determinista sobre topic, payload original, entidad y segundo de
  recepción UTC, prefijado `z2m-` (longitud <128). Reentregas en el mismo segundo colapsan; una
  transición posterior al mismo valor tiene identidad nueva. La huella del dominio sigue siendo
  la defensa contra duplicados dentro del segundo.
- La resolución de `device_external_id` sigue `device → pack → room`; el worker exige que `kind`
  registrado sea compatible con el sensor canónico y descarta el mapeo incompatible.
- `meta` conserva fuente/topic/entidad/valor mapeado, no el payload entero; el evento raw completo
  no se guarda en `presence_events`.
- `IotSessionService` mantiene sus garantías existentes: auditoría de todo evento, dedupe,
  orden temporal y descarte sin reversión de estado.
- API HTTP y worker reutilizan la fábrica de dominio compartida y conservan sus efectos post-commit.
  El worker no agrega clientes/lecturas REST Tuya; los actuadores ya configurados en Tuya siguen
  sujetos al comportamiento existente del servicio durante la coexistencia.
- El único proveedor nuevo es `ZIGBEE2MQTT` en `presence_events.provider` (migración aditiva).
- No existe contrato de polling de Tuya. Los dispositivos no migrados pueden seguir usando su
  ruta Tuya temporal; los migrados reciben eventos MQTT push.
- No cambia la forma de ninguna respuesta/ruta pública (`/live`, SSE, presencia, QR, almacén).

### Interfaz de prueba sin transporte

`php api/bin/zigbee-mqtt-worker.php --stdin --dry-run` consume líneas `topic<TAB>payload`, ejecuta
el mismo parser/mapa y emite solo eventos normalizados a stdout. No abre socket, no conecta PDO,
no requiere `mosquitto_sub` y no llama Tuya. El worker normal sin `--stdin` valida el flag disabled
antes de iniciar dependencias de transporte/BD.

### Reintento de transporte

El proceso vigila la salida de `mosquitto_sub`; al terminar/rechazar conexión espera backoff
determinista `min(2^(fallo-1), 30)` s y vuelve a ejecutarlo. El límite de 30 s evita ciclos rápidos;
fallos de parsing individuales no reinician MQTT. La policy se expone como función pura para tests.
La suscripción usa QoS 1 y sesión persistente (`-c` + client id); una instancia por id. El CLI puede
ACKear antes del commit de dominio: si PDO falla después del ACK, el evento no se puede recuperar de
la cola y requiere reconciliación. No se declara atomicidad entre broker y BD.

## Compatibilidad y rollback

La forma de `/live`, SSE, QR y reglas de salida no cambia en esta fase de software. Cada
migración futura debe poder desactivar solo la fuente Zigbee del dispositivo afectado y restaurar
la fuente Tuya anterior, conservando la evidencia recibida y el vínculo canónico.

## Contrato del paquete de despliegue aislado (F90)

### Límite

`deploy/zigbee/` es un proyecto Compose autónomo para Mosquitto y Zigbee2MQTT. No publica rutas
HTTP de la aplicación, no se integra en `start-all.sh`/`stop-all.sh`, no crea units systemd y no
se ejecuta en `oficina` como parte de esta entrega. Su salida pública es el propio paquete y su
README; no hay endpoint ni comando administrativo nuevo de la API hotelera.

### Variables de entorno

Todas viven en `deploy/zigbee/.env` (ignorado por Git) y se documentan en `.env.example` con
placeholders inválidos. No se admiten valores reales en el repositorio.

| Variable | Obligatoria | Default | Regla |
|---|---|---|---|
| `COMPOSE_PROJECT_NAME` | sí | — | Nombre único; usado por todos los comandos. |
| `MOSQUITTO_IMAGE` | sí | — | Imagen con tag o digest fijo; prohibido `latest`. |
| `Z2M_IMAGE` | sí | — | Imagen con tag o digest fijo; prohibido `latest`. |
| `MQTT_HOST_PORT` | sí | `1883` | Puerto host 1–65535, publicado solo en loopback. |
| `Z2M_UI_HOST_PORT` | sí | `8080` | Puerto host 1–65535, publicado solo en loopback. |
| `MQTT_USERNAME` | sí | — | Usuario MQTT no vacío. |
| `MQTT_PASSWORD` | sí | — | Secreto fuera de Git; el placeholder de ejemplo es inválido. |
| `ZIGBEE_ADAPTER_HOST` | sí | — | Host/IP del adaptador TCP; no se cablea ninguna IP. |
| `ZIGBEE_ADAPTER_PORT` | sí | `6638` | Puerto TCP del adaptador, 1–65535. |
| `MOSQUITTO_UID` / `MOSQUITTO_GID` | sí | `1883` / `1883` | Entero no `0`; inicial a confirmar con la imagen fijada. |
| `Z2M_UID` / `Z2M_GID` | sí | `1000` / `1000` | Entero no `0`; inicial a confirmar con la imagen fijada. |
| `TZ` | no | `UTC` | Zona horaria IANA de los contenedores. |
| `MIN_FREE_DISK_MB` | no | `2048` | Umbral de preflight para el directorio de datos. |
| `MOSQUITTO_CPUS` / `MOSQUITTO_MEM_LIMIT` | no | `1.0` / `256m` | Límites del broker. |
| `Z2M_CPUS` / `Z2M_MEM_LIMIT` | no | `1.0` / `512m` | Límites de Zigbee2MQTT. |

`deploy.sh` aborta si falta una variable obligatoria, si una imagen es `latest`, si el password
sigue siendo el placeholder, si el adaptador es el placeholder o si una plantilla/fichero de
contraseñas no existe. No imprime valores secretos.

### Invariantes del Compose

- `services` contiene exactamente `mosquitto` y `zigbee2mqtt`; el proyecto solo se invoca con
  `-p "$COMPOSE_PROJECT_NAME"`.
- Puertos publicados por defecto: `"127.0.0.1:${MQTT_HOST_PORT}:1883"` y
  `"127.0.0.1:${Z2M_UI_HOST_PORT}:8080"`.
- `restart: unless-stopped`, `cap_drop: [ALL]`, `no-new-privileges`, límites de CPU/memoria/PIDs,
  logs `json-file` con rotación, `read_only: true` y `tmpfs` mínimos.
- `user: "${MOSQUITTO_UID:-1883}:${MOSQUITTO_GID:-1883}"` y
  `user: "${Z2M_UID:-1000}:${Z2M_GID:-1000}"`; nunca `root` ni UID/GID `0`.
- Prohibidos: modo privilegiado, red del host, namespaces PID/red del host y montajes de `/`,
  `/dev`, socket Docker o home completo.
- Los únicos bind mounts son: configuración Mosquitto en solo lectura,
  `./data/mosquitto/data`, y `./data/zigbee2mqtt`.
- Healthchecks propios: Mosquitto responde en su listener; Zigbee2MQTT responde en su UI local.
  No se usan healthchecks que muten datos de dominio.

### Contrato de las plantillas

`mosquitto/mosquitto.conf.example` declara `persistence true`, autenticación obligatoria,
`password_file /run/secrets/mqtt_passwd`, listener interno y `log_dest stdout`.

`zigbee2mqtt/configuration.yaml.example` declara:

```yaml
permit_join: false
mqtt:
  server: mqtt://mosquitto:1883
serial:
  adapter: ember
  port: tcp://${ZIGBEE_ADAPTER_HOST}:${ZIGBEE_ADAPTER_PORT}
  baudrate: 115200
  rtscts: false
frontend:
  port: 8080
  host: 0.0.0.0
```

`host: 0.0.0.0` es solo dentro del contenedor; la publicación en el host sigue siendo loopback.
No se incluyen modelos, entidades ni topics de dispositivos. `permit_join` debe permanecer en
`false` salvo emparejamiento explícito y temporal del operador.

### Contrato de los scripts

Todos usan `set -eu`, resuelven su raíz desde su propio directorio y no dependen del directorio
de trabajo actual. Todos aceptan opcionalmente `--env-file <ruta>` donde aplica y nunca imprimen
valores de secretos. Códigos: `0` éxito, `1` validación/entorno, `2` uso incorrecto.

- `preflight.sh`: solo lectura. Comprueba Docker y Compose v2, espacio libre, puertos host,
  TCP del adaptador, colisión de proyecto, UID/GID numéricos no-root y propietarios esperados de
  `data/`/`passwd`. Falla cerrado; no instala, no reinicia ni modifica propietarios.
- `deploy.sh`: valida `.env`, imágenes, plantillas, contraseñas y UID/GID; ejecuta preflight;
  como root crea/ajusta directorios 700 con owner configurado y `passwd` `0400`; sin root valida
  que ya lo sean o aborta. Copia plantillas solo si faltan y renderiza la configuración inicial
  de Zigbee sin sobrescribirla; lanza únicamente `docker compose -p <proyecto> up -d`. No imprime
  secretos.
- `verify.sh`: consulta estado/salud, listeners, hace una publicación/suscripción MQTT temporal
  en un topic de verificación con QoS 1 y revisa logs recientes contra el secreto. No modifica el
  sistema ni reinicia servicios.
- `backup.sh [--output-dir DIR]`: crea `zigbee-backup-<UTC>.tar.gz` y `.sha256` con permisos
  restrictivos; incluye `data/zigbee2mqtt` y la configuración Mosquitto. No imprime contenido.
- `restore.sh <archivo.tar.gz> <destino-nuevo>`: valida hash si existe, rechaza rutas absolutas o
  `..`, exige confirmación explícita y extrae solo en un destino nuevo. No toca datos vivos ni
  ejecuta `chown`; advierte de reajustar los propietarios de `data/` a los UID/GID configurados.
- `rollback.sh [--yes]`: ejecuta el `down` del proyecto Compose y conserva volúmenes/datos. La
  eliminación de datos queda fuera del comportamiento por defecto.

### Formato de backup

El archivo contiene rutas relativas (`data/zigbee2mqtt/...`, `data/mosquitto/config/...`) y
puede incluir `secret.yaml`, `database.db`, `configuration.yaml`, `coordinator_backup.json` y el
fichero de contraseñas. Por ello el directorio `backups/` y los archivos `*.tar.gz`/`*.sha256`
están ignorados por Git. El hash se calcula sobre el archivo comprimido; el restore verifica el
hash cuando el `.sha256` acompañante existe.

## Entidades MQTT observadas en el banco (F90, 2026-10-26)

Este bloque es **evidencia de lo observado**, no el mapping definitivo del worker. La integración
en el dominio sigue pendiente y no se ha añadido ninguna ruta HTTP nueva.

| Dispositivo | Topic de estado | Entidades y semántica observada |
|---|---|---|
| `puerta-oficina` | `zigbee2mqtt/puerta-oficina` | `contact=false` cerrado, `contact=true` abierto; `tamper` tapa; `battery`, `battery_low`, `voltage`, `linkquality`, `update` |
| `presencia-oficina` | `zigbee2mqtt/presencia-oficina` | `presence` booleano; `illuminance` lx; `target_distance` m (0 en todas las muestras); `radar_sensitivity`, `minimum_range`, `maximum_range`, `detection_delay`, `fading_time`, `linkquality` |
| `luz-oficina` | `zigbee2mqtt/luz-oficina` | `state` `ON`/`OFF`; `power_on_behavior` `off|on|toggle|previous`; `linkquality`, `update` |

Topics de comando/consulta:

- Relé: `zigbee2mqtt/luz-oficina/set` con `{"state":"ON"}` o `{"state":"OFF"}`. La respuesta de
  estado llega por el topic de estado; un `PUBACK` no prueba cambio físico.
- Sensores: `zigbee2mqtt/<friendly_name>/get` para atributos que lo admitan; no se asume que
  `contact` o `presence` sean consultables (la ficha Z2M indica que no lo son).
- Disponibilidad: `zigbee2mqtt/<friendly_name>/availability` (`online`/`offline`), diagnóstico;
  no equivale a ausencia física.
- Emparejamiento: `zigbee2mqtt/bridge/request/permit_join` con `{"time":254}` para abrir y
  `{"time":0}` para cerrar; renombrado con `zigbee2mqtt/bridge/request/device/rename`.

El contrato de integración definitivo (mapping a `PROXIMITY`/`PRESENCE`/`SWITCH`, deduplicación,
orden y entrega al `IotSessionService`) se aprobará tras la caracterización y no se deduce de
esta tabla.

# Fase 1: Robustez firmware ESP32 QR Reader

## Endpoints usados por el ESP32

Estos contratos ya existen en la API. Se documentan aquí solo para referencia.

### 1. Validación QR
```
POST /api/v1/qr/validate
Header:  X-API-Key: <API_KEY>
Header:  Content-Type: application/json
Body:    {"qr_text":"<token>","device_id":"<chipId>"}
Response 200: {"allow":true,"stay_id":<int>,"room_id":<int>,"action":"open"}
Response 403: {"error":{"code":"qr_invalid_signature|qr_expired|...","message":"..."}}
```

### 2. Health check
```
GET /api/v1/health
Response 200: {"status":"ok"}
```

#### 2.1 Deep health check
```
GET /api/v1/health/deep
Response 200: {
  "status": "healthy|degraded",
  "time": "<iso8601-utc-ms>",
  "checks": {
    "database":      {"status":"ok|error", ...},
    "outbox_failed": {"status":"ok|warning","count":<int>,"note":"<string|null>"},
    "outbox_dead":   {"status":"ok|warning","count":<int>,"note":"<string|null>"},
    "workers":       {"<nombre>":"running|stopped"},
    "ws_vb6":        "reachable|unreachable",
    "battery":       {"status":"ok|warning|error", ...},
    "circuit_breaker": { ... }
  }
}
```

- `outbox_failed`: items `FAILED` con más de 1 h sin resolverse (reintentables). Si `count > 0`,
  `status='warning'` y el chequeo **degrada** el servicio (`overall.status='degraded'`).
- `outbox_dead` (N6 / RF-60): items en la cola muerta (`status='DEAD'`, venenos 4xx que nunca se
  aceptarán). `status='ok'` si `count == 0`, `'warning'` si `count > 0`. Es **informativo**: no
  altera `allOk` y por tanto **no degrada** `overall.status`. El `note` indica
  `"<N> mensajes en cola muerta; reintentar desde el panel"`.
- El endpoint siempre responde HTTP 200; la salud se expresa en el campo `status`.

### 2.2 Reintento manual de un item de outbox
```
POST /admin/outbox/{id}/retry
Response 200: {"retried":true}
Response 404: {"error":{"code":"not_found","message":"Outbox item not found"}}
```

- Acepta cualquier item (`PENDING`, `FAILED` o `DEAD`): reinicia `status='PENDING'`, `attempts=0`,
  `last_error=NULL`, `next_attempt_at=now`. Es la vía de recuperación de la cola muerta.

### 3. Device heartbeat
```
POST /dashboard-api/device-heartbeat
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>","sub_kinds":["RPI","SCANNER","LOCK"]}
Response 200: {"ok":true,"has_pending_commands":false}
```

### 4. Blink light (solo en WiFi nueva)
```
POST /dashboard-api/blink-light
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>"}
Response 200: {"ok":true}
```

### 5. Identify button
```
POST /api/v1/devices/identify
Header:  X-API-Key: <API_KEY>
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>","state":true|false}
Response 200: {"ok":true}
```

### 6. Pending commands (F33)
```
GET /dashboard-api/pending-command?external_id=<chipId>
Response 200: {"id":<int>,"command":"check",...}
```

### 7. Command result (F33)
```
POST /dashboard-api/command-result
Header:  Content-Type: application/json
Body:    {"command_id":<int>,"external_id":"<chipId>","results":{"RPI":true,"SCANNER":true|false,"LOCK":true|false}}
Response 200: {"ok":true}
```

## Contratos internos del firmware

### Variables de configuración (sin cambios)
- `API_BASE_URL` = `"http://92.113.151.136:8080"`
- `API_KEY` = `"<API_KEY>"`
- `RELAY_PIN` = 16, `OPEN_DURATION_MS` = 3000
- `LED_PIN` = 2, `LED_ON_MS` = 4500
- `IDENTIFY_PIN` = 4
- Heartbeat cada 30000ms

### Variables globales nuevas (no expuestas externamente)
| Variable | Tipo | Default |
|----------|------|---------|
| `relayOffAt` | `unsigned long` | `0` |
| `relayPulsing` | `bool` | `false` |
| `ledOffAt` | `unsigned long` | `0` |
| `wifiDownSince` | `unsigned long` | `0` |

### Watchdog
- Timeout: 60 segundos
- Librería: `esp_task_wdt.h` (incluida en ESP32 Arduino core)
- Configuración inicial en `setup()`. La firma de `esp_task_wdt_init()` cambió entre cores:
  - Core ≥3 (IDF 5.x): `esp_task_wdt_config_t{timeout_ms=60000, idle_core_mask=0, trigger_panic=true}` → `esp_task_wdt_init(&cfg)` (timeout 60s, reinicio automático al expirar).
  - Core 2.x legado (IDF 4.x): `esp_task_wdt_init(60, true)`.
  - El sketch usa un `#if ESP_ARDUINO_VERSION_MAJOR >= 3` para cubrir ambos.
- `esp_task_wdt_reset()` — llamado al inicio de cada `loop()`

---

# Fase 35: Detección de anomalías en el flujo de sensores

## 1. Tipos de anomalía (enum)

| Código | Nombre | Severidad | Disparador |
|--------|--------|-----------|------------|
| `A1` | `presence_without_door_open` | `HIGH` | PRESENCE=PRESENT sin PROXIMITY=OPEN previo |
| `A2` | `presence_without_stay` | `HIGH` | PRESENCE=PRESENT en room sin stay activo |
| `A3` | `door_open_without_qr` | `CRITICAL` | PROXIMITY=OPEN sin QR validado ni stay |
| `A4` | `presence_without_door_activity` | `HIGH` | PRESENCE prolongada sin eventos de puerta |
| `A5` | `exited_without_door_open` | `MEDIUM` | stay → EXITED sin PROXIMITY=OPEN de salida |
| `A6` | `presence_after_exit` | `HIGH` | PRESENCE tras stay EXITED |
| `A7` | `door_open_without_presence` | `MEDIUM` | door OPEN + absence sostenida >120s |
| `A8` | `sensor_flapping` | `LOW` | ≥5 transiciones del mismo sensor en 30s |

## 2. Estados de anomalía

| Estado | Significado | Transiciones válidas |
|--------|-------------|---------------------|
| `OPEN` | Detectada, no revisada | → `ACKNOWLEDGED`, → `DISMISSED` (auto) |
| `ACKNOWLEDGED` | Revisada por un operador | → `DISMISSED` (auto) |
| `DISMISSED` | Cerrada (condición resuelta o reconocida y resuelta) | terminal |

## 3. API endpoints

### 3.1 Listar anomalías

```
GET /api/v1/anomalies
Header: X-API-Key: <ADMIN-CLI>
Query params:
  room_id     (int, optional)    — filtrar por habitación
  anomaly_type (string, optional) — filtrar por tipo (A1..A8)
  severity    (string, optional) — LOW, MEDIUM, HIGH, CRITICAL
  status      (string, optional) — OPEN, ACKNOWLEDGED, DISMISSED (default: OPEN)
  limit       (int, default 50)
  offset      (int, default 0)

Response 200:
{
    "data": [
        {
            "id": 42,
            "room_id": 3,
            "room_code": "101",
            "stay_id": 15,
            "anomaly_type": "A1",
            "severity": "HIGH",
            "status": "OPEN",
            "context_data": {
                "door_state": "CLOSED",
                "presence_state": "PRESENT",
                "stay_status": "OCCUPIED",
                "first_entry_at": "2026-07-25T10:00:00.000Z",
                "last_open_at": null
            },
            "detected_at": "2026-07-25T10:30:00.000Z",
            "acknowledged_at": null,
            "acknowledged_by": null,
            "dismissed_at": null,
            "dismissed_by": null
        }
    ],
    "meta": {
        "total": 1,
        "limit": 50,
        "offset": 0
    }
}
```

### 3.2 Reconocer anomalía

```
POST /api/v1/anomalies/{id}/acknowledge
Header: X-API-Key: <ADMIN-CLI>
Body: (opcional) {"actor": "operador@hotel.com"}

Response 200:
{
    "ok": true,
    "anomaly": { ... }  // anomalía con status=ACKNOWLEDGED
}

Response 404:
{"error":{"code":"anomaly_not_found","message":"Anomaly not found"}}

Response 409:
{"error":{"code":"anomaly_not_open","message":"Anomaly is not in OPEN status"}}
```

### 3.3 Anomalías en RoomLive

El endpoint existente `GET /api/v1/rooms/{id}/live` incluye anomalías activas. Ver §6 del design.

### 3.4 Dismiss automático

No tiene endpoint público. El worker `anomaly-scanner.php` evalúa periódicamente y transiciona `OPEN → DISMISSED` cuando la condición deja de cumplirse.

## 4. Contratos internos

### 4.1 `AnomalyDetector` (interfaz PHP)

```php
interface AnomalyDetector {
    /**
     * @return AnomalyResult|null — null si no se detecta anomalía
     */
    public function detect(
        IotSession $session,
        PresenceEvent $trigger,
        ?Stay $stay
    ): ?AnomalyResult;
}
```

### 4.2 `AnomalyResult` (DTO)

```php
class AnomalyResult {
    public function __construct(
        public readonly string $type,        // 'A1'..'A8'
        public readonly string $severity,    // 'LOW','MEDIUM','HIGH','CRITICAL'
        public readonly array  $contextData, // snapshot del estado IoT
    ) {}
}
```

### 4.3 `AnomalyService` (interfaz)

```php
interface AnomalyServiceInterface {
    /** Evalúa y persiste anomalías disparadas por un evento de sensor */
    public function detectAndPersist(
        IotSession $session,
        PresenceEvent $trigger,
        ?Stay $stay
    ): array; // retorna Anomaly[] creadas

    /** Marca anomalía como reconocida por un operador */
    public function acknowledge(int $anomalyId, string $actor): void;

    /** Cierra automáticamente anomalías cuya condición ya no se cumple */
    public function autoResolve(int $roomId): void;

    /** Lista anomalías con filtros */
    public function findAll(array $filters): array;
}
```

### 4.4 Umbrales configurables

| Parámetro | Default | Descripción |
|-----------|---------|-------------|
| `A3_QR_WINDOW_SECONDS` | 30 | Ventana hacia atrás para buscar QR validado |
| `A4_ABSENCE_OF_DOOR_HOURS` | 2 | Horas sin evento PROXIMITY para A4 |
| `A5_EXIT_DOOR_GAP_HOURS` | 2 | Antigüedad máxima de last_open_at para considerar salida normal |
| `A7_MAX_OPEN_ABSENT_SECONDS` | 120 | Tiempo máximo de puerta abierta sin presencia |
| `A8_FLAPPING_THRESHOLD` | 5 | Número de transiciones para considerar flapping |
| `A8_FLAPPING_WINDOW_SECONDS` | 30 | Ventana de tiempo para contar transiciones |

---

# Fase 36: Monitoreo de batería del sensor de puerta MC400D

## 1. Nuevo endpoint: Refresco de batería bajo demanda

### 1.1 POST /dashboard-api/battery-refresh

```
POST /dashboard-api/battery-refresh
Content-Type: application/json
Body:    {"device_id": <int>}

Response 200:
{
  "ok": true,
  "device_id": 5,
  "kind": "PROXIMITY",
  "battery_pct": 87,
  "state": "normal"
}

Response 400: {"error": "device_id required"}
Response 404: {"error": "Device not found"}
Response 502: {"ok":false, "error": "Tuya API error: ..."}
```

**Estados de batería (`state`)**:

| Valor | Condición |
|-------|-----------|
| `"normal"` | `battery_pct > 20` |
| `"low"` | `10 < battery_pct <= 20` |
| `"critical"` | `battery_pct <= 10` |
| `"unknown"` | `battery_pct IS NULL` |

**Comportamiento**:
1. Busca el dispositivo por `device_id`
2. Llama a Tuya API: `GET /v1.0/iot-03/devices/{external_id}/status`
3. Extrae DP `battery_percentage` de la respuesta
4. Persiste en `devices.battery_pct`
5. Retorna el valor y estado clasificado

## 2. Endpoints modificados

### 2.1 GET /dashboard-api/device-status?room_id=N

**Nuevo campo en cada dispositivo**:
```json
{
  "devices": [
    {
      "id": 3,
      "kind": "PROXIMITY",
      "external_id": "bf4c7e7d2cef28cea2nkwk",
      "label": "Sensor Puerta",
      "last_seen_at": "2026-07-28 12:00:00.000",
      "online": true,
      "battery_pct": 87,
      "meta": {...}
    }
  ]
}
```

### 2.2 GET /dashboard-api/pack-detail?pack_id=N

**Mismo cambio**: campo `battery_pct` añadido a cada dispositivo.

### 2.3 GET /api/v1/rooms/{id}/live

**Nuevo campo en la respuesta**:
```json
{
  "room_id": 1,
  ...
  "battery": {
    "device_id": 3,
    "kind": "PROXIMITY",
    "label": "Sensor Puerta",
    "pct": 87,
    "state": "normal"
  }
}
```

El campo `battery` solo se incluye si la habitación tiene un dispositivo `PROXIMITY` en su pack asignado. Si no hay dispositivo o no tiene pack, el campo es `null`.

---

# Fase 37: Vista de anomalías con filtro de estado

## 1. API — endpoint modificado

### 1.1 GET /api/v1/anomalies — nuevo valor de status

El query param `status` ahora acepta un valor adicional:

| Valor | Comportamiento |
|-------|---------------|
| `OPEN` | Solo anomalías pendientes (default) |
| `ACKNOWLEDGED` | Solo anomalías reconocidas |
| `DISMISSED` | Solo anomalías descartadas |
| `ALL` | Todas las anomalías, sin filtro de estado |
| (no enviado) | Igual que `OPEN` (retrocompatibilidad) |

El resto de parámetros (`room_id`, `anomaly_type`, `severity`, `limit`, `offset`) no cambian.

## 2. Repositorio — nuevo método

### 2.1 `AnomalyRepositoryInterface::findResolvableForRoom()`

```php
/**
 * Find all resolvable (OPEN + ACKNOWLEDGED) anomalies for a room.
 * Used by anomaly-scanner worker to auto-dismiss anomalies whose
 * triggering condition has cleared.
 *
 * @return list<Anomaly>
 */
public function findResolvableForRoom(int $roomId): array;
```

## 3. Frontend — contrato visual

### 3.1 Badges de estado

| Estado | Clase CSS | Color |
|--------|-----------|-------|
| OPEN / Pendiente | `status-open` | Rojo (#ff5252) |
| ACKNOWLEDGED / Reconocida | `status-acked` | Naranja (#ff9100) |
| DISMISSED / Descartada | `status-dismissed` | Verde (#69f0ae) |

### 3.2 Columna de acción

- **OPEN**: botón "✓ Reconocer" que llama a `POST /api/v1/anomalies/{id}/acknowledge`
- **ACKNOWLEDGED**: texto "por {acknowledged_by} · {acknowledged_at}"
- **DISMISSED**: texto "por {dismissed_by} · {dismissed_at}"


---
# Fase 38: Workers — Trabajadores del hotel con QR maestro

## 1. Workers CRUD

### 1.1 Listar trabajadores
```
GET /api/v1/workers?role_id=1&active=true
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 1,
      "name": "María García",
      "role": {"id": 1, "name": "Limpieza"},
      "active": true,
      "current_room": null,
      "last_access_at": "2026-08-05 10:30:00.000",
      "sessions_today": 5,
      "created_at": "2026-01-15 08:00:00.000"
    }
  ],
  "meta": {"total": 1}
}
```

### 1.2 Crear trabajador
```
POST /api/v1/workers
Header: X-API-Key: <ADMIN-CLI>
Body:
{
  "name": "María García",
  "role_id": 1,
  "notes": "Turno mañana"
}
Response 201:
{
  "data": {
    "id": 1,
    "name": "María García",
    "role": {"id": 1, "name": "Limpieza"},
    "active": true,
    "qr_token": "eyJhbGciOi...worker_jwt...",   <-- solo aquí
    "notes": "Turno mañana",
    "created_at": "2026-08-05 10:00:00.000"
  }
}
Response 422 (validación): {"error": {"code": "validation_error", "message": "..."}}
```

### 1.3 Ver trabajador
```
GET /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "id": 1,
    "name": "María García",
    "role": {"id": 1, "name": "Limpieza"},
    "active": true,
    "current_room": {"id": 3, "code": "H-103"},
    "notes": "Turno mañana",
    "created_at": "...",
    "updated_at": "..."
  }
}
```

### 1.4 Editar trabajador
```
PATCH /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Body: {"name": "María G.", "role_id": 2, "notes": "..."}
Response 200: {"data": {...}}
```

### 1.5 Desactivar trabajador
```
DELETE /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {"id": 1, "active": false, "qr_revoked": true}}
Response 404: {"error": {"code": "not_found", "message": "Worker not found"}}
```

### 1.6 Regenerar QR
```
POST /api/v1/workers/1/qr
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "id": 1,
    "qr_token": "eyJhbGciOi...new_worker_jwt...",
    "message": "QR regenerado. El token anterior ha sido revocado."
  }
}
```

### 1.7 Sesiones del trabajador
```
GET /api/v1/workers/1/sessions?from=2026-08-01&to=2026-08-05&room_id=3&limit=50
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 42,
      "room": {"id": 3, "code": "H-103"},
      "entered_at": "2026-08-05 09:15:00.000",
      "exited_at": "2026-08-05 10:05:00.000",
      "duration_minutes": 50,
      "exit_kind": "DOOR_EVENT"
    }
  ],
  "meta": {"total": 1}
}
```

### 1.8 Workers dentro ahora
```
GET /api/v1/workers/inside
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "worker": {"id": 1, "name": "María García", "role": "Limpieza"},
      "room": {"id": 3, "code": "H-103"},
      "entered_at": "2026-08-05 11:30:00.000",
      "duration_minutes": 15
    }
  ]
}
```

## 2. Validación QR worker

### 2.1 Validar QR y abrir puerta
```
POST /api/v1/workers/qr/validate
Header: X-API-Key: <SCANNER-KEY>
Body:
{
  "token": "eyJhbGciOi...worker_jwt...",
  "room_id": 3,
  "device_id": "ESP32-SCAN-A001"
}
Response 200:
{
  "ok": true,
  "worker": {"id": 1, "name": "María García"},
  "worker_session_id": 42,
  "action": "open"
}
Response 403 (qr_revoked):
{
  "error": {"code": "qr_revoked", "message": "Worker QR no longer valid"}
}
Response 403 (access_denied):
{
  "error": {"code": "access_denied", "message": "Worker role cannot access this room type"}
}
Response 409 (already_inside):
{
  "error": {"code": "already_inside", "message": "Worker already has an active session in this room"}
}
```

## 3. Worker Roles CRUD

### 3.1 Listar roles
```
GET /api/v1/worker-roles
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 1,
      "name": "Limpieza",
      "description": "Personal de limpieza de habitaciones",
      "room_types": [{"id": 1, "code": "ESTANDAR"}, {"id": 2, "code": "SUITE"}],
      "workers_count": 3,
      "created_at": "..."
    }
  ]
}
```

### 3.2 Crear rol
```
POST /api/v1/worker-roles
Header: X-API-Key: <ADMIN-CLI>
Body:
{
  "name": "Limpieza",
  "description": "Personal de limpieza",
  "room_type_ids": [1, 2]
}
Response 201: {"data": {"id": 1, ...}}
Response 422: {"error": {"code": "validation_error", "message": "room_type_ids must be an array"}}
```

### 3.3 Ver rol
```
GET /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {...}}
```

### 3.4 Editar rol
```
PATCH /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Body: {"name": "Limpieza General", "room_type_ids": [1, 2, 3]}
Response 200: {"data": {...}}
```

### 3.5 Eliminar rol
```
DELETE /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {"id": 1, "deleted": true}}
Response 409: {"error": {"code": "role_in_use", "message": "Cannot delete: N workers assigned"}}
```

## 4. Ocupación en tiempo real

### 4.1 Ocupantes de habitación
```
GET /api/v1/rooms/3/occupants
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "room": {"id": 3, "code": "H-103"},
    "occupants": [
      {"type": "guest", "id": 101, "name": "Juan Pérez", "entered_at": "...", "duration_minutes": 45},
      {"type": "worker", "id": 42, "name": "María García", "role": "Limpieza", "entered_at": "...", "duration_minutes": 15}
    ]
  }
}
```

## 5. Access events — nuevo kind

### 5.1 WORKER_EXIT
```
{
  "kind": "WORKER_EXIT",
  "room_id": 3,
  "worker_session_id": 42,
  "result": "OK",
  "provider": "TUYA",
  "meta_json": {"exit_kind": "EXIT_RULE", "worker_id": 1}
}
```

## 6. Frontend — contratos visuales

### 6.1 Worker badge en dashboard

Estado | Clase CSS | Color
--- | --- | ---
Activo | `worker-active` | Verde (#69f0ae)
Inactivo | `worker-inactive` | Gris (#9e9e9e)
Dentro de habitación | `worker-inside` | Azul (#448aff)
Alerta activa | `worker-alert` | Rojo (#ff5252)

### 6.2 Componentes panel

- **WorkerRow**: nombre, rol badge, status badge, última acción, ubicación actual, acciones (editar, desactivar, regenerar QR)
- **WorkerDetail**: tabs: Historial | Métricas | Alertas
- **RoleForm**: nombre, descripción, checklist de room_types con toggle
- **WorkerQRModal**: modal con QR token (solo en creación/regeneración), botón copiar
- **WorkerAlertsBadge**: badge numérico en navbar con dropdown de alertas activas

---

# Fase 39: Identificación de fábrica integrada en ESP32 productivo

## 1. Registro de fábrica

### 1.1 Anunciar ESP32

```text
POST /api/v1/factory-devices/announce
Header: X-API-Key: <FACTORY_DEVICE_KEY>
Header: Content-Type: application/json
Body: { "chip_id": "a1b2c3d4e5f6" }
```

El `chip_id` es exactamente la representación lowercase, sin separadores, de los
6 bytes de `ESP.getEfuseMac()` (12 caracteres hexadecimales). La operación es
idempotente por `chip_id`.

Primera aceptación:

```json
{
  "data": {
    "id": 12,
    "chip_id": "a1b2c3d4e5f6",
    "status": "PENDING",
    "first_announced_at": "2026-08-26 10:00:00.000",
    "last_announced_at": "2026-08-26 10:00:00.000",
    "claimed_at": null,
    "claimed_by": null,
    "device_id": null
  },
  "created": true
}
```

La primera aceptación devuelve `201`. Un reintento o anuncio repetido devuelve
`200`, `created: false` y el registro existente. Si ya está `CLAIMED`, conserva
`status`, `claimed_at` y `claimed_by`; nunca se rebaja ni se duplica.

Errores: `400` para `chip_id` ausente o inválido y `401/403` para autenticación
o autorización inválida.

### 1.2 Listar pendientes para el panel

```text
GET /api/v1/factory-devices?status=PENDING
Header: X-API-Key: <ADMIN-CLI>

Response 200:
{
  "data": [
    {
      "id": 12,
      "chip_id": "a1b2c3d4e5f6",
      "status": "PENDING",
      "first_announced_at": "2026-08-26 10:00:00.000",
      "last_announced_at": "2026-08-26 10:00:00.000",
      "device_id": null
    }
  ]
}
```

El filtro acepta `PENDING`, `CLAIMED` o `ALL`; el panel usa `PENDING` para la
cola de equipos por reclamar.

### 1.3 Reclamar equipo

```text
POST /api/v1/factory-devices/12/claim
Header: X-API-Key: <ADMIN-CLI>
Header: Content-Type: application/json
Body: {}

Response 200:
{
  "data": {
    "id": 12,
    "chip_id": "a1b2c3d4e5f6",
    "status": "CLAIMED",
    "claimed_at": "2026-08-26 10:05:00.000",
    "claimed_by": "<operator-id>",
    "device_id": 34
  }
}
```

El actor se obtiene de la identidad autenticada del panel. Repetir el claim
sobre un registro `CLAIMED` devuelve `200` con el estado persistente y no cambia
el actor ni la fecha. El primer claim crea o vincula, en la misma transacción,
un `devices.kind=RPI` con `external_id=chip_id`, `pack_id=null` y `room_id=null`,
y guarda su id en `factory_devices.device_id`. Un identificador inexistente
devuelve `404`.

## 2. Contrato firmware integrado

- El único sketch F39 es `docs/esp32-qr-reader/scanner-relay-prod.ino`; no hay
  contrato para `factory-identification.ino` ni otro firmware aislado.
- `chip_id` son los 6 bytes de `ESP.getEfuseMac()`, serializados como 12
  caracteres hexadecimales lowercase sin separadores.
- WiFiManager/NVS conservan su contrato productivo actual. Al detectar WiFi,
  el scheduler integrado anuncia automáticamente sin requerir GPIO4, QR,
  habitación o acción humana.
- Mientras `status=PENDING`, programa reintentos periódicos acotados. Ante
  timeout/error, programa el siguiente intento y continúa el loop; no bloquea
  QR, USB, relé, GPIO4, watchdog, heartbeat ni command queue.
- Ante `status=CLAIMED`, deshabilita anuncios solo en RAM hasta el final de ese
  arranque. No persiste `factory_claimed` ni otro estado autoritativo en NVS.
  En el siguiente boot, reflasheo o NVS wipe vuelve a anunciar para consultar
  el backend, que decide el estado.
- F39 no altera el comportamiento de QR, relé, GPIO4, heartbeat, locks,
  sensores, sesiones, habitaciones o estancias.

## 3. Estados persistentes

| Estado | Entrada | Anuncio posterior | Acción válida |
|--------|---------|-------------------|---------------|
| `PENDING` | primer anuncio | permanece `PENDING`; firmware reintenta durante el boot | claim manual |
| `CLAIMED` | claim manual | permanece `CLAIMED`; firmware detiene anuncio solo durante ese boot | claim idempotente, sin cambio |

---

# Fase 40: Credenciales individuales ESP32

## Correcciones de provisioning y claim

El claim es indivisible: crea o vincula exactamente un `RPI` por `external_id=chip_id` y exactamente un `api_client` por `device_id`; ningún cliente puede quedar huérfano. Después de eliminar `factory_devices`, repetir el claim devuelve `200` con `CLAIMED` reconstruido desde RPI/auditoría, sin cambiar actor/fecha ni crear recursos.

Cada build nuevo compara `build_marker = ESP.getSketchMD5() + "-" + __DATE__ + "-" + __TIME__`. Si cambia, elimina solo `ssid`, `pass`, `last_ssid` y `build_marker` de `Preferences("cerraduras")`, guarda el nuevo marcador y reinicia. Nunca usa `Preferences::clear()` ni modifica `Preferences("device-cred")`.

## Anuncio

```text
POST /api/v1/factory-devices/announce
HTTPS obligatorio
Content-Type: application/json
Body: { "chip_id": "a1b2c3d4e5f6", "factory_key": "<clave generada por placa>" }
```

Responde solo metadatos (`chip_id`, `status`, fechas, `device_id`); nunca la
clave ni su hash. `201` es alta, `200` reintento, `400` formato inválido y
`401/403` credencial o transporte inválido.

## Claim

```text
POST /api/v1/factory-devices/{id}/claim
CRM/sesión administrativa o cliente con scope `factory:claim`
Body: { "label": "opcional", "pack_id": 12 }
```

El servidor obtiene el hash de enrollment del registro anunciado. La respuesta
solo contiene metadatos y nunca contiene `factory_key` ni su hash. El claim es
idempotente: registro inexistente `404`, registro sin hash `409
enrollment_required`, binding incompatible `409 device_client_conflict` y
datos inválidos `422`.

## 3. Claim consumido y anuncio posterior

Tras un claim exitoso, la fila `factory_devices` se elimina en la misma
transacción, después de crear/vincular el RPI, vincular su cliente API y escribir
la auditoría. `audit_log`, el RPI y el cliente API permanecen. Un anuncio
posterior responde `200`, `created: false` y `data.status: "CLAIMED"` con
`device_id`; una credencial distinta responde `403` sin recrear `PENDING`.

## Binding

Un `api_client` bound solo puede operar sobre su único RPI. La incompatibilidad
devuelve `403` con código `device_mismatch`. Clientes legacy sin binding siguen
autorizándose por scope hasta su migración.

El registro de auditoría del claim incluye `chip_id`, `status_before`,
`status_after`, `actor` y `created_at`.

## CR — Calibración de sensor de presencia (RF-41)

### `GET /dashboard-api/presence-calibrate/status?room_id=N` (LAN dashboard, sin auth)
- `400` si falta `room_id`. `404` si la habitación no tiene sensor de presencia
  (cuerpo `{error}`). `502` si la API Tuya falla o hay backoff de cuota
  (cuerpo incluye `error` y `device`).
- Respuesta `200`:
  ```json
  {
    "room_id": 1,
    "device": { "id": 5, "external_id": "bf98d27d…", "label": "...", "online": true },
    "far_detection": 300,          // cm
    "sensitivity": 9,              // 0-9
    "presence_state": "presence",  // 'presence' | 'none' | null
    "target_dis_closest": 120,
    "mode": "ON",                  // 'ON' | 'OFF' (OFF ⇔ far_detection <= 1)
    "effective_presence": "PRESENT", // 'PRESENT' | 'ABSENT' (radio<=1 ⇒ 'ABSENT')
    "saved": { "far_detection": 300, "sensitivity": 9, "calibrated_at": "…Z", "source": "dashboard-calib" }
  }
  ```

### `POST /dashboard-api/presence-calibrate/set`
- Body: `{ "room_id": 1, "far_detection": 250, "sensitivity": 9 }` (uno o ambos campos).
- `400` si falta `room_id`, ambos campos vacíos o fuera de rango
  (`far_detection` 0–1000, `sensitivity` 0–9). `404` sin sensor. `502` Tuya falla.
- `200`: `{ "ok": true, "saved": {…snapshot persistido…}, "elapsed_ms": … }`.
- Efecto: escribe los DP `far_detection`/`sensitivity` en el dispositivo Tuya y
  persiste el snapshot en `devices.meta_json.calibration` de la habitación.

---

# Fase 41 — Contratos: Robustez del pipeline de sensores y coreografía

## 0. Alcance y trazabilidad

Este apartado formaliza **solo los cambios de contrato observables externamente**
(esquema de BD, endpoints HTTP/SSE y semántica de deduplicación) introducidos por la Fase 41.
La refactorización de atomicidad (lock de fila, `SELECT … FOR UPDATE`) es **interna** y no
cambia la forma externa de ningún endpoint.

| RF | Contrato afectado | Sección |
|----|-------------------|---------|
| RF-43 | (interno) punto único de escritura; sin cambio de forma HTTP | §7 |
| RF-44 | Migración `0108`; semántica `applied`/`discard_reason` | §1, §2 |
| RF-46 / RF-47 | `GET /api/v1/rooms/{id}/live` (campos nuevos y semántica de `exit_deadline`) | §3 |
| RF-49 | `GET /dashboard-api/event-stream` (evento `ping`) | §4 |
| RF-48 | `GET /dashboard-api/system-status` (esquema nuevo) | §5 |
| RF-47 | `POST /dashboard-api/rooms/reset` (limpieza de marcas) | §6 |

---

## 1. Migración `0108_sensor_event_ordering.sql`

Archivo nuevo: `api/migrations/0108_sensor_event_ordering.sql` (siguiente libre tras `0107`).
Aditiva y nullable; segura de aplicar en caliente sobre producción.

### 1.1 DDL exacto

```sql
-- 0108_sensor_event_ordering.sql — Orden temporal, idempotencia y consolidación de entrada
-- Trazabilidad: RF-43, RF-44, RF-46, RF-47.

ALTER TABLE iot_sessions
  ADD COLUMN last_door_event_at     DATETIME(3) NULL DEFAULT NULL AFTER last_absent_since,
  ADD COLUMN last_presence_event_at DATETIME(3) NULL DEFAULT NULL AFTER last_door_event_at,
  ADD COLUMN last_door_value        VARCHAR(8)  NULL DEFAULT NULL AFTER last_presence_event_at,
  ADD COLUMN last_presence_value    VARCHAR(8)  NULL DEFAULT NULL AFTER last_door_value;

ALTER TABLE presence_events
  ADD COLUMN event_fingerprint CHAR(40)    NULL DEFAULT NULL AFTER source_event_id,
  ADD COLUMN applied           TINYINT(1)  NULL DEFAULT NULL AFTER event_fingerprint,
  ADD COLUMN discard_reason    VARCHAR(16) NULL DEFAULT NULL AFTER applied,
  ADD UNIQUE KEY uq_presence_fingerprint (event_fingerprint),
  ADD KEY idx_presence_room_occurred (room_id, occurred_at);

ALTER TABLE stays
  ADD COLUMN entry_confirmed_at DATETIME(3) NULL DEFAULT NULL AFTER first_entry_at;
```

### 1.2 Semántica de las columnas nuevas

**`iot_sessions`** (marcas de orden temporal por sensor):

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `last_door_event_at` | `DATETIME(3)` | sí | `occurred_at` del último evento de puerta **aplicado**. |
| `last_presence_event_at` | `DATETIME(3)` | sí | `occurred_at` del último evento de presencia **aplicado**. |
| `last_door_value` | `VARCHAR(8)` | sí | Último valor de puerta aplicado: `OPEN` \| `CLOSED`. |
| `last_presence_value` | `VARCHAR(8)` | sí | Último valor de presencia aplicado: `PRESENT` \| `ABSENT`. |

**`presence_events`** (auditoría de aplicación y deduplicación):

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `event_fingerprint` | `CHAR(40)` | sí | Identidad lógica del hecho (SHA-1 hexadecimal de 40 chars). `UNIQUE`. |
| `applied` | `TINYINT(1)` | sí | `1` = aplicado al estado; `0` = descartado; `NULL` = fila legacy. |
| `discard_reason` | `VARCHAR(16)` | sí | `duplicate` \| `stale` \| `noop` \| `no_context` (solo si `applied = 0`). |

**`stays`**:

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `entry_confirmed_at` | `DATETIME(3)` | sí | Instante en que la entrada del huésped quedó confirmada (puerta cerrada con presencia vista durante la apertura). `NULL` = aún no confirmado. Es la autoridad de "huésped dentro" para la coreografía y la precondición de salida. |

> `first_entry_at` se conserva tal cual (informativo). `entry_confirmed_at` lo complementa y
> **no lo reemplaza** en el modelo de datos.

### 1.3 Compatibilidad y rollback

- **Aditiva**: ninguna columna existente se modifica ni se elimina; los endpoints actuales
  que no leen los campos nuevos siguen funcionando.
- **Nullable**: las filas existentes quedan con `NULL`. Los consumidores deben tratar `NULL`
  como "desconocido/legacy" (p. ej. no usar `applied` para decidir).
- **`UNIQUE` sobre columna nullable**: MySQL/MariaDB permiten múltiples `NULL`, por lo que las
  filas legacy de `presence_events` no colisionan entre sí.
- **Rollback**: `DROP COLUMN` de las 8 columnas nuevas + `DROP INDEX uq_presence_fingerprint`
  y `DROP INDEX idx_presence_room_occurred`. Es reversible a nivel de esquema, pero
  **destruye** la información de orden/consolidación acumulada; hacerlo solo con backup previo
  y tras confirmar que no hay procesos dependientes.

---

## 2. Semántica de deduplicación y orden de eventos

### 2.1 Identidad lógica (fingerprint)

```
event_fingerprint = SHA1( room_id | sensor | value | floor(occurred_at, segundo) )
```

- Salida: 40 caracteres hexadecimales (`CHAR(40)`).
- Incluye `value`, de modo que `OPEN` y `CLOSED` en el mismo segundo son hechos distintos.
- Trunca `occurred_at` a segundo (precisión real de la fuente Tuya/poller).
- `source_event_id` (id de transporte) **se conserva** y su `UNIQUE` sigue vigente; el
  fingerprint es una segunda capa que cubre reenvíos con distinto `t`.

### 2.2 Valores de `applied` y `discard_reason`

| `applied` | `discard_reason` | Significado |
|-----------|------------------|-------------|
| `1` | `NULL` | El evento se aplicó al estado IoT. |
| `0` | `duplicate` | Ya existía un evento con el mismo `event_fingerprint` (o `source_event_id`). No altera el estado. |
| `0` | `stale` | `occurred_at` es anterior al último evento aplicado del mismo sensor. No revierte transiciones más nuevas. |
| `0` | `noop` | El valor ya estaba vigente; no representa una transición. |
| `0` | `no_context` | F48/RF-57: PRESENT de presencia no creíble por contexto (p. ej. `move` fuera de la ventana de entrada, o presencia en habitación FREE sin estancia). No altera el estado; evita presencia fantasma del pasillo. |
| `NULL` | `NULL` | Fila previa a la migración `0108` (legacy); no participa en la decisión. |

- Todo evento recibido se persiste íntegro (auditoría bruta), **aunque no se aplique**
  (RF-44.3). Un descarte nunca borra evidencia.
- El evento queda auditable con `applied`/`discard_reason` rellenados en la misma transacción
  que aplica el estado.

### 2.3 Regla de decisión (contrato de dominio)

| Caso | `discard_reason` |
|------|------------------|
| Fingerprint ya existente | `duplicate` |
| `occurred_at < last_<sensor>_event_at` | `stale` |
| `occurred_at == last_<sensor>_event_at` y `value == last_<sensor>_value` | `duplicate` |
| `value == last_<sensor>_value` (sin cambio) | `noop` |
| F48: `sensor=PRESENCE`, `value=PRESENT` y `tuya_raw_val=move` fuera de la ventana de entrada | `no_context` |
| F48: `sensor=PRESENCE`, `value=PRESENT` sin estancia activa ni ventana de entrada (habitación FREE) | `no_context` |
| En cualquier otro caso | se **aplica** (`applied = 1`) |

> F48 (RF-57): `no_context` **solo** aplica a transiciones a `PRESENT`. `ABSENT` (`none`)
> siempre se aplica para poder limpiar el estado.

---

## 3. `GET /api/v1/rooms/{id}/live`

Endpoint y forma general **sin cambios**. Se añaden campos aditivos y se precisa la semántica
de `exit_deadline`. El mismo payload es el que viaja en el evento SSE `state` (§4).

### 3.1 Campos nuevos en `iot_session`

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `last_door_event_at` | string ISO-8601 UTC | sí | `occurred_at` del último evento de puerta aplicado. |
| `last_presence_event_at` | string ISO-8601 UTC | sí | `occurred_at` del último evento de presencia aplicado. |
| `last_door_value` | string | sí | `OPEN` \| `CLOSED` aplicado. |
| `last_presence_value` | string | sí | `PRESENT` \| `ABSENT` aplicado. |

### 3.2 Campo nuevo en `active_stay`

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `entry_confirmed_at` | string ISO-8601 UTC | sí | Confirmación de entrada (huésped dentro). Autoridad de `hasBeenInside` para la coreografía y precondición de la regla de salida. |

Cuando no hay estancia activa, `active_stay` sigue siendo `null` y el campo no aparece.

### 3.3 Campos con cambio de semántica (retrocompatible)

| Campo | Contrato anterior | Contrato Fase 41 / 42 |
|-------|-------------------|------------------|
| `exit_deadline` | Se emitía con `presence_state=ABSENT` + `door_state=CLOSED` + ancla en `last_close_at`/`last_open_at` dentro de la ventana. | Se mantiene el campo y su tipo (ISO-8601 UTC o `null`). Se emite **solo** cuando `presence_state=ABSENT`, existe un **ciclo de puerta acreditado** (`last_open_at` y `last_close_at` presentes, `last_close_at >= last_open_at`), la puerta está `CLOSED` **y `active_stay.entry_confirmed_at` no es nulo** (F42 / RF-46.4). Se calcula como `last_absent_since + exit_guard_seconds` (Bug 1). Se limpia (`null`) si la puerta se reabre, reaparece presencia o la entrada aún no se ha consolidado. El poller lo usa como señal de ventana de verificación. |
| `gap_seconds` | Override de habitación > tipo de habitación > 15 s. | **Legacy (Bug 1)**: se mantiene el campo y su resolución (override de sala ?? `room_type.exit_presence_gap_seconds` ?? 15) por compatibilidad, pero **ya no** gobierna la regla de salida ni la ventana de entrada. |
| `exit_guard_seconds` | — | **Nuevo, aditivo (Bug 1)**: guarda de ausencia sostenida de la SALIDA, en segundos. Resolución `room.presence_check_seconds` (>0) > `EXIT_ABSENCE_GUARD_SECONDS` (>0) > 3. `exit_deadline = last_absent_since + exit_guard_seconds`. |
| `first_entry_at` | Se usaba como indicador de "dentro". | Se mantiene informativo. La autoridad de "dentro" pasa a `active_stay.entry_confirmed_at`. |
| `iot_session.last_open_at` / `last_close_at` | Anclas de la regla de salida. | Sin cambios de formato; siguen siendo las anclas del ciclo de puerta. No se expone ningún campo compuesto `door_cycle`: los consumidores lo derivan de estos dos. |

**Nota (retrocompatibilidad)**: los campos nuevos son aditivos; ningún campo existente cambia
de nombre ni de tipo. Un consumidor que ignore `entry_confirmed_at` y
`last_*_event_at`/`last_*_value` sigue funcionando con la semántica anterior.

**Nota F42 (RF-46.4) / Bug 1**: la ventana de verificación de entrada es **client-side** y se
deriva de `iot_session.last_close_at` + `entry_window_seconds` (`room_types.presence_entry_window_seconds`,
default 90 s) mientras `active_stay.entry_confirmed_at` es nulo. El backend consolida
`entry_confirmed_at` al recibir `PRESENCE=PRESENT` con `door_state=CLOSED` dentro de
`entry_window_seconds` del cierre; con la puerta abierta no consolida. La guarda de SALIDA es
independiente (`exit_guard_seconds`, default 3 s) y `gap_seconds` queda como campo legacy.

### 3.4 Ejemplo de respuesta (fragmento)

```json
{
  "room_id": 12,
  "code": "PROTO2",
  "status": "OCCUPIED",
  "presence_check_seconds": null,
  "cooldown_until": null,
  "iot_session": {
    "door_state": "CLOSED",
    "presence_state": "PRESENT",
    "last_open_at": "2026-09-16T10:20:01.000Z",
    "last_close_at": "2026-09-16T10:20:05.000Z",
    "last_absent_since": null,
    "last_door_event_at": "2026-09-16T10:20:05.000Z",
    "last_presence_event_at": "2026-09-16T10:20:06.000Z",
    "last_door_value": "CLOSED",
    "last_presence_value": "PRESENT"
  },
  "active_stay": {
    "id": 305,
    "status": "OCCUPIED",
    "duracion_minutos": 60,
    "first_entry_at": "2026-09-16T10:19:55.000Z",
    "entry_confirmed_at": "2026-09-16T10:20:05.000Z",
    "exited_at": null
  },
  "exit_deadline": null,
  "gap_seconds": 15,
  "exit_guard_seconds": 3,
  "qr_status": { "...": "sin cambios" },
  "recent_events": [],
  "recent_presence": [],
  "anomalies": []
}
```

> **F48/RF-57.2.2**: `recent_presence` (tanto en `/live` como en el evento SSE `state`)
> expone **solo hechos aplicados** (`presence_events.applied = 1`). Los descartados
> (`duplicate`/`stale`/`noop`/`no_context`) no deben alimentar la coreografía del panel.

`exit_deadline` con conteo activo (fragmento):

```json
{
  "iot_session": {
    "door_state": "CLOSED",
    "presence_state": "ABSENT",
    "last_open_at": "2026-09-16T11:00:00.000Z",
    "last_close_at": "2026-09-16T11:00:03.000Z",
    "last_absent_since": "2026-09-16T11:00:04.000Z"
  },
  "active_stay": { "status": "OCCUPIED", "entry_confirmed_at": "2026-09-16T10:20:05.000Z" },
  "exit_deadline": "2026-09-16T11:00:07.000Z",
  "gap_seconds": 15,
  "exit_guard_seconds": 3
}
```

### 3.5 Campos nuevos en `switch_state` (aditivo)

Campos **opcionales** que solo aparecen cuando la habitación tiene un dispositivo
`SWITCH` registrado (si no hay `switch_state`, no aplican). Son aditivos y nullable: un
consumidor que los ignore sigue funcionando. Reflejan el estado real reportado por push y
el último fallo clasificado de Tuya.

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `state` | string | no | **F50**: estado REAL del relé según el push de Tuya: `ON` \| `OFF` \| `UNKNOWN`. `UNKNOWN` mientras no haya llegado ningún push con DP `switch`/`switch_1`. No procede de sondeo REST (sin cuota). |
| `state_at` | string ISO-8601 UTC (`Y-m-d\TH:i:s\Z`) | sí | **F50**: `occurred_at` derivado del sello `t` del DP de switch. `null` si no hay estado reportado. |
| `last_error` | string | sí | Mensaje del último fallo de Tuya (incluye `code` y `msg`). `null` si el último comando fue aceptado. |
| `last_error_at` | string ISO-8601 UTC (`Y-m-d\TH:i:s.v\Z`) | sí | Marca UTC del último fallo. `null` si no hay error. |
| `last_error_category` | string | sí | Taxonomía del fallo: `quota` \| `offline` \| `dp_invalid` \| `unknown`. `null` si no hay error. |

> En caso de comando exitoso se limpian `last_error` y `last_error_category`; `last_command`
> y `commanded_at` conservan su contrato. El evento SSE `state` transporta el mismo payload.
> `state`/`state_at` (F50) los escribe el push del `TuyaSensorIngress` en `devices.meta_json`
> (`switch_state`/`switch_state_at`), en paralelo a `last_command`/`commanded_at` (comando).
> Un comando puede ir por delante del push; el panel debe poder mostrar ambos.

### 3.6 `POST /api/v1/tuya/webhook` — descartes no-op (F50, aditivo)

El webhook sigue devolviendo **202** para eventos `_noop` (heartbeats, batería, switch) y
ahora también para `NotFoundException` (p. ej. sala inexistente), en vez de 500: Tuya ya
entregó el push y un 500 solo provoca reenvíos/ruido. Forma de la respuesta (aditiva):

| Caso | HTTP | Cuerpo |
|------|------|--------|
| Evento `_noop` sin motivo (batería/heartbeat) | 202 | `{"accepted":true,"note":"no_actionable_dps"}` |
| Push de `SWITCH` con DP de switch | 202 | `{"accepted":true,"note":"no_actionable_dps","discard_reason":"switch_state"}` |
| Device sin sala resuelta (`device → pack → room` sin room) | 202 | `{"accepted":true,"note":"no_actionable_dps","discard_reason":"room_not_found"}` |
| `NotFoundException` en `processEvent` (sala ausente) | 202 | `{"accepted":false,"discard_reason":"room_not_found"}` |
| Error inesperado | 500 | `{"accepted":false,"error":"…"}` |

> `discard_reason` en esta respuesta es **aditivo** y no forma parte del enum de
> `presence_events.discard_reason` (§2.2): los eventos `room_not_found`/`switch_state` no
> llegan a `presence_events` (se cortan antes del pipeline de dominio). El 500 se reserva
> para errores inesperados.

---

## 4. `GET /dashboard-api/event-stream?room_id=N`

Sin cambios en cabeceras, autenticación ni ciclo de vida. Se añade un evento de latido.

### 4.1 Tabla de eventos SSE

| `event` | `data` | Cuándo se emite |
|---------|--------|-----------------|
| `connected` | `{ "room_id": N, "ts": "ISO-8601Z" }` | Al establecer el stream. |
| `state` | Mismo payload que `GET /api/v1/rooms/{id}/live` (§3). | Cuando cambia el fingerprint del estado (Tier 1) o en el primer ciclo. |
| `ping` | `{ "room_id": N, "ts": "ISO-8601Z" }` | Cada ~5 s mientras el stream está vivo. |
| `close` | `{ "reason": "max_lifetime" \| "too_many_connections", ... }` | Al cerrar el stream por límite de vida o de conexiones. |

El comentario `keepalive` (`: keepalive <ISO>`, cada 15 s) se mantiene **además** para evitar
timeouts de proxies; no es visible para `EventSource` y no sustituye a `ping`.

### 4.2 Contrato del evento `ping`

```text
event: ping
data: {"room_id":12,"ts":"2026-09-16T11:00:00Z"}
```

- Frecuencia objetivo: **~5 s** (mientras el stream está abierto).
- El panel lo usa como señal de vida: si no recibe `state` ni `ping` durante > 5 s (pestaña
  visible), dispara una resincronización puntual de `/live`; si el silencio supera ~15 s,
  fuerza la reconexión del stream (RF-49.1).
- `ping` no modifica ningún estado de dominio ni de UI.

### 4.3 Compatibilidad

- El objeto `state` **no se reestructura**: conserva sus claves actuales. Los campos aditivos
  de §3 viajan dentro de `iot_session` y `active_stay`.
- Un cliente que ignore el evento `ping` sigue funcionando (los eventos desconocidos se
  descartan en `EventSource` sin listener).

---

## 5. `GET /dashboard-api/system-status`

Esquema ampliado. Retrocompatible en campos: `label`, `online` y `pid` se conservan.

### 5.1 Esquema

Respuesta `200`, objeto `{clave: worker}` con las claves exactas:

| Clave | Worker supervisado | `expected` |
|-------|--------------------|-----------|
| `exit-scan` | `bin/exit-scan.php` | 1 |
| `overstay-scan` | `bin/overstay-scan.php` | 1 |
| `outbox-worker` | `bin/outbox-worker.php` | 1 |
| `anomaly-scanner` | `bin/anomaly-scanner.php` | 1 |
| `pulsar-consumer` | `tuya-pulsar-consumer` | 1 |

> **F78/RF-101**: `presence-poller-manager` fue **eliminado**. No existe ningún
> poller de Tuya; la presencia llega por push (Pulsar). El esquema tiene **5** claves.

Cada entrada:

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `label` | string | Nombre legible (sin cambios). |
| `online` | bool | `instances >= 1`. Deriva de `instances`. |
| `pid` | int \| null | PID representativo (el primero), o `null` si no hay. Retrocompatible. |
| `expected` | int | Instancias esperadas (siempre `1`). |
| `instances` | int | Nº real de procesos vivos con ese patrón. |
| `pids` | int[] | Lista de PIDs; `[]` si no hay procesos. |
| `healthy` | bool | `instances === expected`. |
| `degraded` | bool | `instances > expected` (duplicado/huérfano). |

### 5.2 Ejemplo de respuesta

```json
{
  "exit-scan": {
    "label": "Regla de Salida (Exit)",
    "online": true,
    "pid": 12345,
    "expected": 1,
    "instances": 1,
    "pids": [12345],
    "healthy": true,
    "degraded": false
  },
  "overstay-scan": {
    "label": "Overstay Scanner",
    "online": true,
    "pid": 12346,
    "expected": 1,
    "instances": 1,
    "pids": [12346],
    "healthy": true,
    "degraded": false
  },
  "outbox-worker": {
    "label": "Outbox Worker",
    "online": true,
    "pid": 12347,
    "expected": 1,
    "instances": 1,
    "pids": [12347],
    "healthy": true,
    "degraded": false
  },
  "anomaly-scanner": {
    "label": "Anomaly Scanner",
    "online": true,
    "pid": 12348,
    "expected": 1,
    "instances": 1,
    "pids": [12348],
    "healthy": true,
    "degraded": false
  },
  "pulsar-consumer": {
    "label": "Eventos Tuya (Pulsar)",
    "online": false,
    "pid": null,
    "expected": 1,
    "instances": 0,
    "pids": [],
    "healthy": false,
    "degraded": false
  }
}
```

### 5.3 Reglas de estado

| Situación | `online` | `healthy` | `degraded` |
|-----------|----------|-----------|------------|
| 1 proceso vivo | `true` | `true` | `false` |
| 0 procesos | `false` | `false` | `false` |
| >1 proceso (duplicado/huérfano) | `true` | `false` | `true` |

- No hay endpoint de escritura: `system-status` es de solo lectura.
- Los procesos que no coinciden con ningún patrón no aparecen.

---

## 6. `POST /dashboard-api/rooms/reset`

### 6.1 Request / Response

```text
POST /dashboard-api/rooms/reset
Content-Type: application/json
Body: { "room_id": 12 }

Response 200 (forma sin cambios):
{
  "ok": true,
  "room_id": 12,
  "status": "FREE",
  "message": "Habitación reseteada. Panel en blanco."
}

Response 400: {"error":"room_id required"}
Response 404: {"error":"room_not_found"}
```

### 6.2 Estado que limpia (ampliado)

Además de lo que ya limpia hoy (QRs activos, estancias activas, `rooms.status/cooldown`,
`last_open_at`, `last_absent_since`, `exit_evaluated_at`, deudas, outbox y luz), debe limpiar
**todas** las marcas temporales y el estado de deduplicación de la habitación:

| Tabla | Campos que se reinician |
|-------|-------------------------|
| `iot_sessions` | `door_state='CLOSED'`, `presence_state='ABSENT'`, `last_open_at=NULL`, **`last_close_at=NULL`**, `last_absent_since=NULL`, `exit_evaluated_at=NULL`, `last_door_event_at=NULL`, `last_presence_event_at=NULL`, `last_door_value=NULL`, `last_presence_value=NULL`. |
| `stays` | Las estancias activas pasan a `CLOSED`; `entry_confirmed_at` de esas estancias deja de usarse (la siguiente estancia nace con `NULL`). |
| `presence_events` | No se borra la auditoría; el reset no reescribe `applied`/`discard_reason` (la auditoría es inmutable). La deduplicación por fingerprint se reinicia de facto al no haber estado previo que descartar. |

**Nota (RC-6)**: hoy `last_close_at` no se limpiaba, de modo que tras un reset el ciclo de
puerta anterior seguía "acreditado". Con este contrato, un reset deja la habitación lista para
una secuencia de apertura/cierre nueva (RF-47.5).

- La forma de la respuesta no cambia; solo cambia el conjunto de campos internos limpiados.
- La operación sigue siendo idempotente: repetir el reset no falla.

---

## 7. Contratos internos (sin cambio observable)

- **`IotSessionService::processEvent(array $event, string $correlationId): array`**: se
  conserva como punto de entrada público, con la **misma firma y el mismo retorno**
  (`{accepted, derived_state}`). La atomicidad (lock de fila), el orden temporal y la
  idempotencia son cambios **internos**. El webhook y los tests existentes no requieren
  cambios de llamada.
- **`IotSessionRepositoryInterface::upsert()`**: deja de ser el camino de escritura de estado
  usado por el servicio, pero su contrato no se elimina; el servicio pasa a usar operaciones
  internas de lock/update. No es observable externamente.
- **Poller de presencia**: `ENTRY_WINDOW_MS` (90 s) y el watchdog de captura máxima (120 s)
  son estado **interno** del proceso Node; no se exponen en `/live` ni en la API.
- **`pendingExitVerification(live, now)`** (RF-51.1.6): función **interna** del poller, sin
  representación HTTP. Determina si, tras un ciclo de salida acreditado, el muestreo debe
  continuar pese a `presence_state=PRESENT`. No altera la forma de `/live` ni del webhook;
  solo decide si el proceso gasta cuota Tuya.
- **`DOOR_CYCLE_MAX_S`**: constante de dominio con valor por defecto **300 s**; no es
  configuración externa ni campo de API.
- **Anomalías A1–A8**: siguen siendo informativas; su contrato (F35) no cambia.

---

## 8. Nota de no regresión

Los siguientes contratos **no cambian** con la Fase 41:

- **QR**: `POST /api/v1/qr/validate`, formato de token, códigos de error y `qr_status` en
  `/live`.
- **Workers (F38)**: CRUD de trabajadores y roles, `POST /api/v1/workers/qr/validate`,
  `GET /api/v1/rooms/{id}/occupants`, `GET /api/v1/workers/inside`, `access_events` kind
  `WORKER_EXIT`. El cierre de `worker_session` por evento de puerta se mantiene.
- **Anomalías (F35)**: enum A1–A8, severidades, estados `OPEN`/`ACKNOWLEDGED`/`DISMISSED`,
  endpoints `/api/v1/anomalies*` y su presencia en `/live` (`anomalies`). No bloquean el flujo.
- **Dispositivos (RF-42)**: `GET /dashboard-api/device-status`, `pack-detail`,
  `ping-all-devices` y la semántica `online`/`unknown` de dispositivos Tuya cloud.
- **Calibración (RF-41)**: `presence-calibrate/status` y `/set`.
- **Fábrica (F39/F40)**: `factory-devices/announce`, `claim` y binding.
- **Firmware ESP32**: ningún endpoint del sketch (`heartbeat`, `identify`, `commands`,
  `command-result`, blink) cambia.
- El evento SSE `connected`/`close` y el comentario `keepalive` conservan su contrato.

---

## 9. Discrepancias documentadas con `design.md`

Se adoptan las resoluciones del usuario. Las siguientes diferencias con lo redactado en
`design.md` §7/§8 quedan documentadas (no bloquean):

1. **Claves de `system-status`**: la resolución original fijaba `presence-poller-manager` y
   `pulsar-consumer` (además de `outbox-worker` y `anomaly-scanner`). **F78/RF-101 elimina
   `presence-poller-manager`**: no hay poller de Tuya, así que el contrato queda con 5 claves
   (`exit-scan`, `overstay-scan`, `outbox-worker`, `anomaly-scanner`, `pulsar-consumer`).
2. **`healthy`**: `design.md` §7.2 definía `healthy = online ∧ instances == 1`. La resolución
   define `healthy = instances === expected` (con `expected = 1`). Se adopta la resolución;
   en la práctica coinciden salvo por la interpretación de `online`.
3. **`exit_deadline`**: `design.md` §8.1 decía que se calcula "sin exigir estado actual
   `CLOSED`" para la **regla interna** de salida. La resolución exige `door_state=CLOSED` para
   **emitir el campo** `exit_deadline` en `/live`. Se documenta la distinción: la regla de
   confirmación no depende del estado actual de puerta (usa ciclo acreditado), mientras que el
   campo de UI sí requiere `CLOSED`; si la puerta queda inconsistente, el backend puede
   confirmar igualmente la salida vía `exit-scan`.
4. **Forma del evento SSE `state`**: la resolución indica que "el objeto `state` no cambia de
   forma". Se interpreta como que **no se reestructura** (conserva sus claves); los campos
   aditivos de §3 viajan anidadados en `iot_session`/`active_stay`, sin romper consumidores.
5. **`ENTRY_WINDOW_MS` y `DOOR_CYCLE_MAX_S`**: coherentes con `design.md` §4 y §3;
   respectivamente interno del poller (90 s) y constante de dominio (300 s).

---

## Anexo F44 — Tiempo real de sensores y presencia bajo demanda

### 1. `/api/v1/rooms/{id}/live` — campos aditivos (RF-51.3)

Se añaden dos campos, sin romper consumidores existentes:

```json
{
  "entry_window_seconds": 90,
  "exit_check_seconds": 25,
  "exit_guard_seconds": 3
}
```

- `entry_window_seconds`: `room_types.presence_entry_window_seconds` (default 90). Ventana de
  muestreo tras la apertura de puerta hasta detectar presencia.
- `exit_check_seconds`: `gap_seconds + 10`. Ventana de muestreo tras el cierre para decidir
  la salida real.
- `exit_guard_seconds` (Bug 1, aditivo): guarda de ausencia sostenida de la SALIDA
  (`rooms.presence_check_seconds` > `EXIT_ABSENCE_GUARD_SECONDS` > 3). `exit_deadline =
  last_absent_since + exit_guard_seconds`. `gap_seconds` queda como campo legacy.

### 2. Consumer Pulsar (RF-50)

- **No contrato HTTP**: consume el WS de Tuya y hace `POST /api/v1/tuya/webhook`.
- **Dueño único**: `cerraduras-pulsar-consumer.service`. `start-all.sh` solo reinicia el
  servicio; `stop-all.sh` solo lo detiene vía `systemctl stop`.
- **Lista de devices rastreados (push)**: derivada de la BD
  (`TRACKED_KINDS = PROXIMITY, PRESENCE, SWITCH`), reconciliada cada 60 s. No hay
  `SENSOR_DEVICE_IDS` hardcodeado. El SWITCH se rastrea para conocer su estado real por push
  (sin cuota IoT Core).
- **Resync**: en cada `open`, `GET /v1.0/iot-03/devices/{id}/status` **solo** por device de
  `RESYNC_KINDS = PROXIMITY, PRESENCE` (el SWITCH nunca se sondea → sin cuota),
  rate-limited a 20 s, reenviado al webhook como `{devId, status:[{code,value,t}]}`.
- **Watchdog de silencio**: backstop de 15 min (`CONSUMER_SILENCE_MS`, default `900000`); el
  ping proactivo de 30 s detecta sockets muertos y el silencio en reposo (packs solo-puerta)
  es normal, por lo que un umbral corto causaba churn de reconexión.
- **Reintento ante fallo sin `close`** (p. ej. DNS `getaddrinfo EAI_AGAIN`): `scheduleReconnect()`
  se comparte entre `close` y `error` con guarda anti-dobles-timers, manteniendo backoff
  exponencial base 1 s.

### 3. Presencia (RF-52)

- Se elimina del pipeline de producción la semántica `far_detection ≤ 1 → ABSENT`.
- `far_detection` es config (cm) del dispositivo; solo aparece en `/dashboard-api/presence-calibrate/*`
  y en la calibración (`/simula` conserva su semántica propia de simulación).
- Presencia efectiva = `presence_state ∈ {presence, move}` → `PRESENT`; `none` → `ABSENT`.
- **`target_dis_closest` (RF-52.4.3)**: el 24G V3 lo declara pero reporta siempre `0`; no forma
  parte de ninguna decisión de presencia. El modo **prueba de paseo** (RF-52.4) reutiliza los
  endpoints `presence-calibrate/status|set` sin cambios de contrato (mismos campos, `persist:false`
  para aplicar en vivo).

### 4. `system-status` (RF-50.2.4)

`pulsar-consumer` mantiene el esquema `{expected, instances, pids, healthy, degraded}` con
`expected = 1`; `instances` debe ser 1 y `healthy = (instances === expected)`.

---

## Anexo F47 — Latencia, robustez de recepción y arranque consistente

### 1. Sonda CLI `bin/presence-latency-probe.js` (RF-53)

CLI de diagnóstico, sin contrato HTTP. Salida por stdout, una línea por observación:

```
[2026-09-17T11:17:12.917Z] PRESENCE PRESENT
  physical ≈ 2026-09-17T11:16:53.000Z (DELANTE_SENSOR)
  device_t = 2026-09-17T11:17:12.000Z   received_at = 2026-09-17T11:17:12.917Z
  deltas: physical→device=19.0s  device→db=0.9s  db→now=0.0s
```

Ejemplo de marcas por stdin / fichero `api/run/latency-marker`:

```
DELANTE_SENSOR 2026-09-17T11:16:53.000Z
```

Formato de marca: `<ETIQUETA> [ISO-8601]`; sin ISO se usa el instante de lectura.

**Garantía**: la sonda NO realiza peticiones a Tuya. Solo `EventSource`/HTTP local al SSE y
`mysql` en lectura.

### 2. Estado del consumer — `api/run/pulsar-consumer-status.json` (RF-54.4.2)

Fichero de runtime (no versionado). Esquema:

```json
{
  "connected": true,
  "last_msg_at": "2026-09-17T11:21:45.123Z",
  "last_pong_at": "2026-09-17T11:21:45.100Z",
  "known_devices": 2,
  "resyncs": 1,
  "updated_at": "2026-09-17T11:21:45.123Z"
}
```

- `connected`: estado del WS (`ws.readyState === OPEN`).
- `last_msg_at`: instante UTC del último mensaje recibido (cualquier DP).
- `last_pong_at` (**F50, aditivo**): instante UTC del último `pong` del servidor; `null` si
  nunca hubo. Es solo observabilidad: **no** fuerza reconexión (no está probado que Tuya
  responda siempre con pong).
- `known_devices`: tamaño de la lista reconciliada (incluye SWITCH desde F50).
- `resyncs`: contador de resyncs ejecutados desde el arranque.
- `updated_at`: instante de la última escritura del fichero.

Consumo: `system-status` expone estos datos en la entrada `pulsar-consumer` como
campos **ADITIVOS**, sin alterar el contrato F41:
`ws_connected` (bool), `ws_silent` (bool) y `status_reason`
(`ws_disconnected` | `ws_silent` | `null`). `healthy`/`degraded` siguen siendo
`(instances === expected)` / `(instances > expected)` (contracts.md §5).

### 3. `system-status` (RF-55, opcional)

Si se añade el pool del API, la entrada mantiene el esquema F41:

```json
{
  "api-server": {
    "label": "API server (pool)",
    "online": true,
    "expected": 16,
    "instances": 16,
    "healthy": true,
    "degraded": false
  }
}
```

### 4. Firmware ESP32 (RF-56)

- Nuevo log serie: `[QR] Encolado→POST: %lu ms` (tiempo desde el callback USB al inicio del
  POST) además del existente `[QR] Validación HTTP %d (%lu ms)`.
- Sin cambios de contrato HTTP ni de TLS. Prioridad del QR = reordenación del `loop()`.

---

# Fase 51: Ciclo de vida del QR de huésped (Bug 4)

## 1. `POST /api/v1/qr/validate` — `qr_expired` con ventana

El código de error `qr_expired` se mantiene **estable** (sin cambios de estructura). Se añade,
de forma **aditiva**, el campo `window` en el detalle de la respuesta de error para distinguir la
ventana agotada:

```json
403 {"error":{"code":"qr_expired","message":"...","details":{"jti":"<uuid>","window":"arrival"}}}
403 {"error":{"code":"qr_expired","message":"...","details":{"jti":"<uuid>","window":"usage"}}}
```

- `window: "arrival"` → nunca se escaneó y se agotó una ventana de llegada **finita**
  (`QR_ARRIVAL_WINDOW_MINUTES > 0`). Con llegada ilimitada (`<= 0`, default desde F205) este
  error no se alcanza.
- `window: "usage"`   → ya usado y se agotó `first_used_at + stays.duracion_minutos`.
- El `exp` sellado puede producir `qr_expired` **sin** `window` (comportamiento previo); los
  clientes deben tratar `window` como opcional.

`qr_already_used` deja de emitirse en el flujo de huésped (la reentrada dentro de la ventana de
uso es válida). No hay cambios en la respuesta 200 de éxito.

## 2. `qr_status` (en `/live` y SSE) — campos aditivos

`qr_status` conserva todos sus campos y añade cuatro. `consumed`, `revoked`, `expired`,
`scannable`, `jti`, `stay_id`, `expires_at` y `qr_text` mantienen su semántica.

```json
{
  "qr_status": {
    "scannable": true,
    "consumed": false,
    "revoked": false,
    "expired": false,
    "jti": "<uuid>",
    "stay_id": 123,
    "expires_at": null,
    "qr_text": "<token HMAC reconstruido de issued_at/expires_at>",
    "first_used_at": null,
    "valid_until": null,
    "arrival_deadline": null,
    "in_use": false
  }
}
```

| Campo | Tipo | Semántica |
|-------|------|-----------|
| `first_used_at` | `string\|null` | Instante del primer escaneo (UTC `DATETIME(3)`); `null` si no usado. |
| `valid_until` | `string\|null` | `first_used_at + duracion_minutos`; `null` si no usado. |
| `arrival_deadline` | `string\|null` | `issued_at + QR_ARRIVAL_WINDOW_MINUTES` (UTC `DATETIME(3)`); `null` con llegada ilimitada (`QR_ARRIVAL_WINDOW_MINUTES <= 0`). |
| `in_use` | `bool` | `true` si el QR ya tuvo su primer uso. |

`expired` pasa a calcularse así:

- Sin uso → con llegada ilimitada (`<= 0`, default) nunca expira por llegada; con ventana
  finita, `now > issued_at + QR_ARRIVAL_WINDOW_MINUTES`.
- Con uso → `now > valid_until` (o `first_used_at + duracion_minutos` si `valid_until` es `null`).

Cuando no hay credencial, los cuatro campos aditivos se devuelven a `null`/`false` junto al resto
del objeto por defecto.

## 3. Emisión — sello del token

Sin cambios de esquema de respuesta en `POST /api/v1/qr`: `issued_at` y `expires_at` siguen
presentes. F205: con llegada ilimitada `expires_at` es `null` (también en BD,
`qr_credentials.expires_at = NULL`). Con ventana finita, `expires_at` es
`issued_at + (QR_ARRIVAL_WINDOW_MINUTES + duracion_minutos)` con ventana finita; con llegada
ilimitada (F205, default) `expires_at` es `null` y el token se sella con `exp` centinela
`iat + 10 años` (`QrWindows::TOKEN_EXP_FALLBACK_SECONDS`). `room_type.qr_usage_window_minutes`
queda deprecado para el QR de huésped.

## 4. Configuración

| Variable | Default | Descripción |
|----------|---------|-------------|
| `QR_ARRIVAL_WINDOW_MINUTES` | `0` | Ventana de llegada global (minutos); común a todas las habitaciones. `<= 0` (o ausente) = llegada ilimitada (F205). Un valor positivo restaura la ventana clásica (rollback: `15`). |

---

# Fase 54: Batería de aceptación E2E (BLOCK 42)

## 0. Alcance

**No hay cambios de contrato de API.** Esta fase es exclusivamente un test de aceptación en
`api/bin/run-tests.sh` (BLOCK 42) sobre PROTO2 (`rooms.id=12`). Se documentan aquí las llamadas
que el test encadena y los campos de `/live` que usa como aserciones, para que una futura
modificación de contrato sepa qué rompe la aceptación.

## 1. Secuencia de llamadas

| # | Método y ruta | Auth | Códigos | Efecto/observación |
|---|---------------|------|---------|--------------------|
| S0 | `POST /dashboard-api/rooms/reset` | pública | 200 / 400 / 404 | Reset determinista previo (`{"room_id":12}`) |
| S1 | `POST /api/v1/qr` | `VB6-MAIN` + `Idempotency-Key` | 201 / 409 / 422 | Crea stay `RESERVED`; devuelve `stay_id`, `jti`, `qr_text`, `issued_at`, `expires_at` |
| S2 | `GET /api/v1/rooms/12/live` | pública | 200 / 404 | `active_stay.status`, `qr_status` |
| S3 | `POST /api/v1/qr/validate` | `RPI-DEV` | 200 / 403 | `RESERVED→OCCUPIED`, `first_used_at`, lock (SIMULATED) |
| S4 | `GET /api/v1/rooms/12/live` | pública | 200 | `active_stay.status=OCCUPIED`, `qr_status.in_use=true` |
| S5 | `POST /sim/rooms/12/presence` + `POST /sim/rooms/12/door` ×2 | `SIM-CLIENT` | 202 / 403 | `PRESENT` + `OPEN` + `CLOSED` |
| S6 | `GET /api/v1/rooms/12/live` | pública | 200 | `entry_confirmed_at` no nulo, `exit_deadline` nulo |
| S7 | `POST /sim/rooms/12/door` ×2 + `POST /sim/rooms/12/presence` | `SIM-CLIENT` | 202 | `OPEN`+`CLOSED` (post-entrada) + `ABSENT` |
| S8 | `GET /api/v1/rooms/12/live` | pública | 200 | `exit_deadline` no nulo |
| S9 | worker `bin/exit-scan.php` (no HTTP) | — | — | `OCCUPIED→EXITED`, sala `FREE`, `AUTO_LOCK` |
| S10 | `POST /api/v1/stays/{id}/close` | `ADMIN-CLI` + `Idempotency-Key` | 200 / 409 | `EXITED→CLOSED`; encola `stay.closed` en `outbox_vb6` |
| S11 | `GET /api/v1/stays/{id}/overstay` | `ADMIN-CLI` | 200 / 404 / 409 | Lectura de overstay (opcional) |

Notas de contrato relevantes:
- **No existe `POST /api/v1/stays`**: la estancia la crea `POST /api/v1/qr` (`QrIssueService`).
- `/sim/rooms/{id}/door|presence` exigen `SIMULATED_MODE=true` **o** `rooms.simulated_override=1`.
- `POST /api/v1/qr` puede responder `422 slot_not_rentable` fuera de franja rentable o
  `409 room_busy` si la sala tiene estancia activa (el test normaliza antes).
- `POST /api/v1/qr/validate` exige que `device_id` sea un `RPI` del pack de la sala
  (`403 device_mismatch`).
- `POST /stays/{id}/close` encola `stay.closed` (efecto de contrato conocido).

## 2. Campos de `GET /api/v1/rooms/12/live` usados como aserciones

```json
{
  "room_id": 12,
  "status": "FREE",
  "iot_session": { "door_state": "CLOSED", "presence_state": "ABSENT", "last_absent_since": "..." },
  "active_stay": {
    "id": 123, "status": "OCCUPIED", "duracion_minutos": 60,
    "first_entry_at": "...", "entry_confirmed_at": "..." 
  },
  "exit_deadline": "2026-09-28 10:00:09.000",
  "gap_seconds": 15,
  "exit_guard_seconds": 5,
  "entry_window_seconds": 90,
  "exit_check_seconds": 40,
  "qr_status": {
    "scannable": false, "consumed": true, "in_use": true,
    "first_used_at": "...", "valid_until": "...", "arrival_deadline": "..."
  }
}
```

Aserciones por paso:
- **S2**: `active_stay.status == "RESERVED"`, `qr_status.scannable == true`, `in_use == false`.
- **S4**: `active_stay.status == "OCCUPIED"`, `qr_status.in_use == true`.
- **S6**: `active_stay.entry_confirmed_at` no nulo, `iot_session.presence_state == "PRESENT"`,
  `door_state == "CLOSED"`, `exit_deadline` nulo.
- **S8**: `iot_session.presence_state == "ABSENT"`, `door_state == "CLOSED"`, `exit_deadline` no nulo.

> Formato de fechas de `/live`: `Y-m-d H:i:s.v` (espacio, sin `T`/`Z`), según la serialización
> vigente del proyecto.

## 3. Idempotencia

- Claves por ejecución: `Idempotency-Key: e2e-f54-qr-<ts>` (S1) y `e2e-f54-close-<ts>` (S10).
- `/sim/*` no requieren `Idempotency-Key`; `rooms/reset` es seguro de repetir.

## 4. No regresión de contrato

Al no añadir rutas, campos ni códigos, ningún consumidor existente se ve afectado. La fase solo
verifica contratos ya vigentes.

---

# Fase 55: Panel de aceptación manual `/pruebas`

## 1. Rutas nuevas (aditivas, sin auth — LAN/MVP)

| Método | Ruta | Cuerpo / Query | Respuestas |
|--------|------|----------------|------------|
| GET | `/pruebas` | — | `200 text/html` (panel) |
| POST | `/dashboard-api/acceptance/save` | `{run_id, operator, room_id, commit, started_at, updated_at, revision, config, tests}` | `200 {ok,run_id,saved_at}` · `400` (`run_id` inválido / `tests` ausente) · `500` (escritura) |
| GET | `/dashboard-api/acceptance/list` | — | `200 [ {run_id,operator,room_id,commit,started_at,updated_at,pass,fail,na,pending,total,green} ]` |
| GET | `/dashboard-api/acceptance/get` | `?id=<run_id>` | `200 <corrida>` · `400` (id inválido) · `404` |
| DELETE | `/dashboard-api/acceptance/delete` | `?id=<run_id>` | `200 {ok,deleted}` · `400` · `404` |

- `run_id` debe cumplir `^[A-Za-z0-9_-]{1,64}$` (si no, `400`) → sin path traversal.
- Persistencia: `api/run/acceptance/<run_id>.json`; el `summary` lo recalcula el servidor
  (`green` = `pending=0 && fail=0 && (naCountsAsGreen || na=0)`).

## 2. Catálogo (`public/assets/acceptance-tests.json`)

```json
{
  "version": 1,
  "room_id": 12,
  "blocks": [ { "id": "0", "name": "Precondiciones", "order": 0 } ],
  "tests":  [ { "id": "P1", "block": "0", "type": "shell", "title": "…",
                "action": "…", "expected": "…", "evidence": "…" } ]
}
```

`type ∈ {shell, nav, fisico, mixto}`. 53 pruebas, `id` único.

## 3. Snapshot de evidencia

`📸 Capturar estado` hace `GET /api/v1/rooms/<room_id>/live` y `GET /api/v1/health/deep` (mismo
origen) y adjunta a la prueba `{captured_at, room_id, live, health, errors[]}`. Son contratos ya
vigentes; no se modifican.

## 4. No regresión

Rutas aditivas; ningún contrato existente cambia. `api/run/` es gitignored (no se versionan datos).

---

# Fase 56: La puerta del croquis sigue al sensor físico (RF-63)

## 1. Sin cambios de contrato

F56 es **solo panel** (regla visual pura + render). No añade ni modifica rutas, campos,
códigos de estado ni formatos de `/live`, SSE, outbox o `/sim/*`.

Los campos existentes mantienen su semántica:

- `iot_session.door_state`: `OPEN` **solo** con `PROXIMITY OPEN` aplicado; el comando del relé
  no lo altera (ya era así en backend desde F28).
- `recent_events`: sigue incluyendo `OPEN OK` (comando); el panel deja de usarlo para pintar
  la puerta y lo conserva para el toast de acceso.
- `recent_presence` (solo `applied = 1`): fuente del pulso visual anti-colapso de la puerta.

## 2. No regresión

Ningún consumidor externo se ve afectado; la verificación es la regresión completa del runner
(`BLOCK 33` incluye los unit tests JS de la regla pura).

---

# Fase 57: Verificación de salida visible y coherente (RF-64)

## 1. Sin cambios de contrato

F57 es **solo panel** (ventana de verificación pura + render del timer). No añade ni modifica
rutas, campos, códigos de estado ni formatos de `/live`, SSE, outbox o `/sim/*`.

Campos existentes, sin cambios de semántica:

- `exit_deadline`: sigue emitiéndose solo con `presence_state = ABSENT`, ciclo de puerta
  acreditado, puerta `CLOSED` y `entry_confirmed_at`; el panel ahora lo usa como deadline
  **preferente** dentro de la ventana de salida.
- `exit_guard_seconds` / `entry_window_seconds` / `gap_seconds`: sin cambios. `gap_seconds`
  sigue siendo legacy y ya no se usa como total del arco en el panel.
- `iot_session.last_close_at`: ancla de la ventana local de 20 s
  (`DEFAULT_EXIT_VERIFY_SECONDS`); no cambia su formato.

## 2. No regresión

Ningún consumidor externo se ve afectado. El conteo de entrada (RF-46.4) conserva su anclaje y
ventana; la verificación es la regresión completa del runner (`BLOCK 33` incluye los unit tests
JS de la coreografía).

---

# Fase 58: Orden por milisegundos de los eventos de sensor (RF-65)

## 1. Formato de `occurred_at` (precisión)

- Sin cambios de forma: sigue siendo ISO-8601 UTC (`Y-m-d\TH:i:s.v\Z` para eventos reales de
  Tuya; un sello en segundos se acepta como fallback).
- **Cambio de precisión**: los eventos reales de Tuya conservan ahora los **milisegundos** del
  DP `status[].t` (antes se truncaban a segundos). Afecta a:
  - `presence_events.occurred_at` (la columna ya era `DATETIME(3)`),
  - `iot_session.last_door_event_at` / `last_presence_event_at`,
  - `recent_presence[].occurred_at` en `/live` y SSE (misma forma, con `.sss`).
- Los consumidores existentes parsean la fracción (el panel usa `Choreography.parseTime`);
  `strtotime()` de PHP la ignora donde solo se comparan segundos (regla de salida).

## 2. Idempotencia

El `event_fingerprint` lógico **no cambia** (`sha1(room|sensor|value|segundo)`): los reenvíos
del mismo hecho en el mismo segundo siguen colapsando. El orden entre eventos del mismo segundo
se decide por `occurred_at` en milisegundos (`stale` si es anterior al último aplicado).

## 3. No regresión

Rutas, códigos, campos y eventos `SIMULATED` intactos; sin migración (columnas `DATETIME(3)` ya
existentes). La verificación es la regresión completa del runner con el caso nuevo de llegada
invertida del mismo segundo.

---

# Fase 59: Un QR nuevo limpia el ciclo anterior (RF-66)

## 1. Semántica de creación/emisión (sin cambios de forma)

Toda creación de QR deja la habitación sin el ciclo anterior:

- `POST /dashboard-api/qr-test/create` → `201` (mismos campos), previa limpieza:
  `rooms.cooldown_until = NULL` + `iot_sessions` a `UNKNOWN`/marcas `NULL`.
- `POST /api/v1/qr` (emisión real) → igual semántica, conservando `room_busy` (409) y el resto
  de validaciones. Mismos campos de respuesta.
- `POST /dashboard-api/qr-test/reset` y `POST /dashboard-api/rooms/reset` reutilizan la misma
  limpieza (antes duplicada); sus pasos adicionales (revocar QR, cerrar estancias, deudas, luz)
  no cambian.

La limpieza **no** modifica `rooms.status`, estancias, credenciales ni deudas; no hay columnas ni
migraciones nuevas.

## 2. No regresión

Rutas, códigos y campos intactos; la coreografía (`ANTI_REENTRADA`), F56/F57/F58, la regla de
salida, la luz y las anomalías no se tocan. Verificación: regresión completa del runner con el
caso de cooldown + IoT sucios antes de crear/emitir.

---

# Fase 60: Tipo AlmacenBebidas, cámara IP y pack (RF-67/68)

## 1. Tipo de habitación (extiende `/api/v1/room-types`)

Los objetos `room_type` añaden dos campos (mismos endpoints y códigos):

```json
{
  "id": 7, "code": "ALMACEN_BEBIDAS", "name": "Almacén de bebidas",
  "grace_minutes": 5, "exit_presence_gap_seconds": 15, "reentry_cooldown_seconds": 20,
  "qr_usage_window_minutes": 30, "presence_entry_window_seconds": 90, "exit_check_seconds": 40,
  "warehouse_confirm_seconds": 40, "warehouse_exterior_margin_seconds": 5
}
```
- `POST`/`PATCH` aceptan ambos campos; validación pura devuelve `400 validation_error` con
  `field` si X ∉ [10,600] o M ∉ [0,60]. Ausentes en un tipo no-almacén (defaults del esquema).

## 2. Dispositivo `CAMERA` (extiende `/api/v1/devices*`)

Representación:
```json
{
  "id": 91, "pack_id": 5, "kind": "CAMERA", "subtype": "EXTERIOR",
  "external_id": "CAM-ALM-EXT", "label": "Cámara pasillo",
  "meta": { "rtsp_url": "rtsp://user:pw@host:554/...", "enabled": true,
            "record_enabled": true, "resolution": "1920x1080", "note": "" },
  "online": null, "battery_pct": null
}
```
- `POST /api/v1/devices/register` acepta `subtype` (obligatorio si `kind=CAMERA`); si falta o es
  inválido → `422 validation_error` (`subtype_required` / `subtype_invalid`).
- `PATCH /api/v1/devices/{id}` admite `subtype`, `label`, `meta_json`.
- `Device::allKinds()` incluye `CAMERA`; el resto de endpoints de dispositivos no cambian.
- **Privacidad**: `meta.rtsp_url` puede contener credenciales; las respuestas de listado del panel
  público la **enmascaran** (`rtsp://***`), y solo se devuelve completa en `/almacen-api/cameras`
  del módulo almacén (MVP LAN) o nunca en logs.

## 3. Pack

Sin cambios de contrato: el pack de almacén es un `device_packs` con devices `pack_id`
(`kind=CAMERA` incluido).

---

# Fase 61: Gestión de cámaras y directo con go2rtc (RF-68/72)

## 1. `/almacen-api/cameras`

- `GET /almacen-api/cameras?room_id=N` →
  ```json
  { "cameras": [ { "id": 91, "position": "EXTERIOR", "label": "Cámara pasillo",
      "enabled": true, "record_enabled": true, "online": true, "recording": false,
      "stream": "almacen_1_EXTERIOR", "live_url": "http://92.113.151.136:1984/stream.html?src=almacen_1_EXTERIOR" } ] }
  ```
  `online` es `true|false|null` (null = sin verificar); `recording` refleja
  `camera_recordings.status='RECORDING'`.
- `POST /almacen-api/cameras`
  Body `{ "room_id": 1, "pack_id": 5, "position": "INTERIOR", "external_id": "CAM-ALM-INT",
  "label": "…", "rtsp_url": "rtsp://…", "enabled": true, "record_enabled": true }` → `201`
  `{ "camera": {…} }`. `position` ∈ `EXTERIOR|INTERIOR`; `rtsp_url` obligatoria
  (`422 validation_error`).
- `PATCH /almacen-api/cameras/{id}` → `{ "camera": {…} }`. Tras crear/editar/borrar se invoca
  `go2rtc-sync`; si go2rtc falla → `502 upstream_error` pero la cámara queda persistida.
- `DELETE /almacen-api/cameras/{id}` → `200 { "ok": true }` (desactiva `enabled=0` y borra stream).
- `POST /almacen-api/cameras/sync` → `200 { "ok": true, "streams": N }`.

## 2. Directo (go2rtc)

- Nombre canónico de stream `almacen_<room_id>_<position>`; `live_url` apunta a
  `<GO2RTC_BASE>/stream.html?src=<stream>` (WebRTC/MSE). `GO2RTC_BASE` configurable en `.env`
  (`GO2RTC_BASE_URL`, por defecto `http://<host>:1984`).
- Si `GO2RTC_BASE_URL` no está configurada o go2rtc no responde → `live_url: null` y el panel
  muestra "directo no disponible"; nunca rompe la página.

---

# Fase 62: Permisos rol + excepción por empleado (RF-69)

## 1. `/almacen-api/access?room_type_id=N`

```json
{
  "room_type": { "id": 7, "code": "ALMACEN_BEBIDAS" },
  "roles": [ { "id": 1, "name": "Limpieza", "allowed": true } ],
  "workers": [ { "id": 3, "name": "Ana", "role_id": 1, "role_allowed": true,
                 "override": null, "effective": true } ]
}
```
`override` ∈ `"ALLOW" | "DENY" | null`; `effective` es el resultado de la política.

## 2. Modificaciones (públicas LAN)

- `PUT /almacen-api/access/role/{role_id}` body `{ "room_type_id": 7, "allow": true }`
  → `200 { "role": {…} }`. Reutiliza `assignRoomTypes`/`getRoomTypesForRole`.
- `PUT /almacen-api/access/worker/{worker_id}` body
  `{ "room_type_id": 7, "effect": "ALLOW" | "DENY" | null }` → `200 { "worker": {…} }`.
  `null` borra la excepción (vuelve al rol).
- Errores: `404 not_found` (worker/rol/tipo inexistente), `422 validation_error` (`effect` o
  `allow` inválidos).

## 3. Validación de QR de empleado (sin cambios de forma)

`POST /api/v1/workers/qr/validate` mantiene su request/response. Cambia **solo** la decisión
interna de permisos (excepción sobre rol). Rechazo por permisos: `403` con
`{"error":"access_denied","message":"…"}` y `access_event` `DENIED` con motivo
`access_denied`; **sin** abrir puerta ni crear grabaciones.

---

# Fase 63: Visitas y motor de grabación (RF-70/71)

## 1. `/almacen-api/visits`

`GET /almacen-api/visits?room_id=1&worker_id=&from=2026-09-30T00:00:00Z&to=…&outcome=&limit=50`
→
```json
{
  "visits": [
    { "id": 12, "room_id": 1, "worker": { "id": 3, "name": "Ana" },
      "entry_trigger": "QR", "outcome": "ENTERED",
      "qr_at": "2026-09-30T10:00:00.123Z", "entered_at": "2026-09-30T10:00:40.000Z",
      "exited_at": "2026-09-30T10:04:10.000Z",
      "recordings": [
        { "id": 40, "position": "EXTERIOR", "episode": "ENTRY", "status": "SAVED",
          "started_at": "…", "stopped_at": "…", "duration_s": 42, "size_bytes": 1234567,
          "video_url": "/almacen-api/recordings/40/video",
          "poster_url": "/almacen-api/recordings/40/poster" },
        { "id": 41, "position": "INTERIOR", "episode": "ENTRY", "status": "DISCARDED", "…": "…" }
      ] }
  ]
}
```
- `outcome` ∈ `ENTERED|NO_SHOW|ANONYMOUS|DENIED`; `entry_trigger` ∈ `QR|DOOR|PRESENCE`.
- Los registros `DISCARDED` no tienen `video_url` (o devuelve `410 gone`).
- `GET /almacen-api/visits/{id}` → `{ "visit": {…} }`; `404 not_found` si no existe.
- **F79 (RF-102.3)**: por defecto se **excluyen** los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`) y las visitas disparadas solo por `PRESENCE`
  (radar; F80/RF-103 las mantiene para el croquis en vivo, no para el listado).
  `include_no_show=1` las incluye; un `outcome=NO_SHOW` explícito también muestra los intentos.
  Los `NO_SHOW` con `QR` siempre se listan.
- **Revisado por F82/RF-105**: las visitas solo-`PRESENCE` ya no se ocultan por defecto.

## 1b. Origen de las señales del motor (F79, RF-102.1/102.2)

El motor del almacén ignora las señales que no son un ciclo real. El ingress Tuya propaga
`meta.source` (campo interno `_source` del payload; p.ej. `resync`) y el provider
(`TUYA|SIMULATED`). `WarehouseRecordingService::onSignal` no tiene efecto con
`provider=SIMULATED` o `source=resync`. No cambia la forma pública de ningún endpoint.

## 2. Máquina de estados (contrato interno)

Las transiciones de §27.2 del diseño no son un contrato HTTP externo; se exponen como
`warehouse_state.state` ∈ `IDLE|QR_PENDING|RECORDING_INSIDE|EXTERIOR_ONLY|EXIT_PENDING` dentro de
`/almacen-api/state`. Los tests unitarios cubren la tabla completa.

## 3. Motivos de resultado

- `NO_SHOW`: disparó pero no hubo presencia en X. En trigger `QR`, INT descartada y EXT guardada;
  en trigger `DOOR`, ambas descartadas.
- `DENIED`: permisos denegados; sin vídeo.
- `ANONYMOUS`: presencia sin QR identificado.

---

# Fase 64: Recorder y retención (RF-73)

## 1. Servido de grabaciones

- `GET /almacen-api/recordings/{id}/video` → `200 video/mp4` con `Accept-Ranges: bytes`,
  `ETag`, soporte `Range` (`206` con `Content-Range`, `416` fuera de rango, `304` si
  `If-None-Match`). `404 not_found` si no existe o `410 gone` si `status=DISCARDED`.
- `GET /almacen-api/recordings/{id}/poster` → `200 image/jpeg`; `404` si no hay miniatura.
- Ruta resuelta **siempre** validada bajo `data/cameras/` (anti path-traversal) → si no, `403`.

## 2. Retención (configuración)

- `system_settings` clave `warehouse.retention_days` (servicio `api`, categoría `warehouse`).
  Valor `1` en pruebas; `0`/negativo = sin borrado automático. Expuesto (solo lectura) en
  `/almacen-api/state.retention` = `{ "days": 1, "auto": true, "disk_used_pct": 41 }`.

## 3. Recorder

- No expone HTTP; su contrato es la fila `camera_recordings` (`status` y transiciones
  `PENDING→RECORDING→SAVED|DISCARDED|FAILED`) y `pid`/`stop_requested`. El daemon es el único que
  escribe `file_path`/`size_bytes`/`poster_path`.

---

# Fase 65: Panel `/almacen` (RF-74/75)

## 1. Página

- `GET /almacen` → `200 text/html`, página única pública LAN (sin login). Si falta el HTML →
  `404` (patrón `/dashboard`).

## 2. Estado en vivo

- `GET /almacen-api/state?room_id=1` →
  ```json
  {
    "room": { "id": 1, "code": "ALMACEN" },
    "warehouse": { "state": "RECORDING_INSIDE", "occupied": true,
      "current_visit": { "id": 12, "worker": {"id":3,"name":"Ana"},
                         "entered_at": "…", "seconds_inside": 120 },
      "presence": "PRESENT", "door": "CLOSED" },
    "cameras": [ { "position": "EXTERIOR", "recording": true, "online": true, "live_url": "…" } ],
    "recordings_active": [ { "position": "INTERIOR", "episode": "ENTRY", "started_at": "…" } ],
    "retention": { "days": 1, "auto": true, "disk_used_pct": 41 },
    "server_ts": "2026-09-30T10:02:00.000Z"
  }
  ```
- `GET /almacen-api/event-stream?room_id=1` → SSE con eventos `connected`, `state` (misma forma
  que arriba), `ping` cada 5 s y `close` (`max_lifetime`); `retry: 3000`. Bypass de middleware
  (patrón F46). La página reconecta y hace fallback a `state` cada 2 s.

## 3. Controles

- `POST /almacen-api/door/open` body `{ "room_id": 1 }` → `200 { "ok": true, "mode": "manual" }`;
  registra `access_event` (`OPEN`, `reason='manual_almacen'`). Rechaza `409 room_busy` si ya hay
  apertura en curso (misma guarda de LockService).
- `RF-75` (métricas, alertas, export CSV, snapshots, salud, abrir/forzar, multi-almacén) se
  especifican como **deseables**; sus endpoints concretos se congelarán en la fase en que se
  implementen (no bloquean F60–F66).

## 4. Forma de error común

`{ "error": "<snake_case>", "message": "<texto>", "field": "<opcional>" }` con `400/403/404/409/410/422/502`.

---

# Fase 66: No regresión (RF-76)

- Todas las rutas, códigos y campos de `/api/v1/*` y `/dashboard-api/*` existentes se mantienen.
- Sin excepción de permiso, la validación del QR de empleado resuelve **igual** que antes.
- El motor de grabación no actúa en habitaciones que no sean `ALMACEN_BEBIDAS`: huésped, QR de
  huésped, `stays`, deudas, anomalías y coreografía del panel no se ven afectados.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 44** nuevo.

---

# Fase 67: Croquis en vivo del almacén (RF-77)

## 1. `GET /almacen-api/state?room_id=`

**Aditivo** sobre la forma de Fase 65. Se añade el bloque `live`; ningún campo existente cambia.

```json
{
  "room": { "id": 12, "code": "PROTO2", "room_type_id": 7 },
  "warehouse": { "state": "IDLE", "occupied": false, "current_visit": null },
  "live": {
    "door_state": "OPEN",
    "presence_state": "ABSENT",
    "switch_state": "UNKNOWN",
    "last_open_at": "2026-10-01 05:17:34.773",
    "last_close_at": "2026-09-30 17:00:20.900",
    "last_absent_since": "2026-09-30 15:01:32.968"
  },
  "cameras": [ { "id": 324, "position": "EXTERIOR", "recording": false,
                 "enabled": true, "live_url": "…" } ],
  "recordings_active": [],
  "retention": { "days": 1, "auto": true, "disk_used_pct": 41 },
  "server_ts": "2026-10-01T08:00:00Z"
}
```

- `door_state ∈ {OPEN, CLOSED, UNKNOWN}`; `presence_state ∈ {PRESENT, ABSENT, UNKNOWN}`;
  `switch_state ∈ {ON, OFF, UNKNOWN}`.
- Sin fila en `iot_sessions` o sin `SWITCH`: valores `UNKNOWN` y timestamps `null`.
- Si no hay sala `ALMACEN_BEBIDAS`, se mantiene la forma actual (`room: null`,
  `warehouse: null`) **más** `"live": null`.

## 2. `GET /almacen-api/event-stream?room_id=`

- Misma forma de eventos (`connected`, `state`, `ping`, `close`); el evento `state` incluye el
  bloque `live`. El **fingerprint** que decide emitir `state` pasa a ser
  `md5(json_encode([warehouse, cameras, recordings_active, live]))`.

## 3. No regresión

- Rutas, códigos y campos existentes intactos. El bloque `live` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 45** nuevo.

---

# Fase 68: Reproducción de visitas (RF-78)

## 1. `GET /almacen-api/visits/{id}`

**Aditivo** sobre la forma de Fase 63/65. Cada elemento de `recordings` añade `requested_at`;
ningún campo existente cambia.

```json
{
  "visit": {
    "id": 42,
    "room_id": 12,
    "worker": { "id": 3, "name": "Ana" },
    "entry_trigger": "QR",
    "outcome": "ENTERED",
    "qr_at": "2026-10-01 09:13:48.120",
    "entered_at": "2026-10-01 09:13:52.400",
    "exited_at": "2026-10-01 09:18:20.900",
    "created_at": "2026-10-01 09:13:48.120",
    "recordings": [
      {
        "id": 501,
        "position": "EXTERIOR",
        "episode": "ENTRY",
        "trigger": "QR",
        "status": "SAVED",
        "started_at": "2026-10-01 09:13:49.000",
        "stopped_at": "2026-10-01 09:18:26.000",
        "duration_s": 277,
        "requested_at": "2026-10-01 09:13:48.300",
        "video_url": "/almacen-api/recordings/501/video",
        "poster_url": "/almacen-api/recordings/501/poster"
      }
    ]
  }
}
```

- `requested_at` (DATETIME(3)) es el instante en que el motor solicitó la grabación (más próximo
  al evento que `started_at`); se usa como origen de sincronización.
- Si un `recording` no tiene `requested_at`, el campo es `null` y el cliente cae a `started_at`.

## 2. No regresión

- Rutas, códigos y campos existentes intactos. `requested_at` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 46** nuevo.

---

# Fase 69: Vista en directo y encendido de cámaras (RF-79)

## 1. Endpoints reutilizados (sin rutas nuevas)

- `PATCH /almacen-api/cameras/{id}` body `{ "enabled": true }` → `200 { "camera": { "enabled": true, "live_url": "…" } }`.
- `POST /almacen-api/cameras/sync` → `200 { "ok": true, "streams": N }`.
- `GET /almacen-api/state` sigue exponiendo `cameras[].{id, position, enabled, live_url}` (F66/F67).

## 2. Contrato de comportamiento

- "Ver en directo" **no** modifica `record_enabled`.
- Tras encender y sincronizar, `GET /almacen-api/state` devuelve `enabled=true` y `live_url` no
  nulo para las cámaras encendidas.

## 3. No regresión

- Rutas, códigos y campos existentes intactos. Verificación: `bash bin/run-tests.sh` con
  **0 failures** y **BLOCK 47** nuevo.

---

# Fase 70: Directo de cámaras por MJPEG (RF-80)

## 1. `GET /almacen-api/state` y `GET /almacen-api/cameras`

**Aditivo**: cada cámara incluye `mjpeg_url`.

```json
{
  "id": 324,
  "position": "EXTERIOR",
  "enabled": true,
  "live_url": "http://92.113.151.136:1984/stream.html?src=almacen_12_EXTERIOR",
  "mjpeg_url": "https://cerraduras.josue.ink/almacen-live?id=324"
}
```

- `mjpeg_url` es `null` si `CAMERAS_LIVE_BASE_URL` no está definida (compatibilidad).
- `live_url` (go2rtc) se mantiene como fallback.

## 2. Servicio interno MJPEG (no es parte de la API pública)

- `GET /almacen-live?id=<deviceId>` (vía Apache → `127.0.0.1:8086/live`) →
  `200 multipart/x-mixed-replace; boundary=frame`.
- `GET /status` (solo local) → `{ "ok": true, "cameras": N, "streams": M }`.
- Cámara inexistente/no habilitada → `404`; sin URL RTSP → `404`.

## 3. No regresión

- Rutas, códigos y campos de `/almacen-api/*` intactos; `mjpeg_url` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 48** nuevo.

---

# Fase 71: Presencia real del almacén y frescura de señal (RF-81 / RF-82)

## 1. `GET /almacen-api/state` — bloque `live` (aditivo)

```json
{
  "live": {
    "door_state": "CLOSED",
    "presence_state": "PRESENT",
    "switch_state": "ON",
    "last_open_at": "2026-10-02 09:10:37.900",
    "last_close_at": "2026-10-02 09:11:21.092",
    "last_absent_since": null,
    "door_age_seconds": 321,
    "presence_age_seconds": 3
  }
}
```

- `door_age_seconds` / `presence_age_seconds`: entero ≥ 0 = segundos desde el último evento
  **recibido** de ese sensor (`presence_events.received_at`); `null` si nunca hubo evento.
- No se elimina ni renombra ningún campo previo. `server_ts` sigue siendo el ancla temporal.

## 2. Comportamiento de dominio

- Para salas `ALMACEN_BEBIDAS`, un `PRESENT` de `PRESENCE` (TUYA) se aplica a
  `iot_sessions.presence_state` sin exigir estancia ni ventana de entrada.
- `GET /almacen-api/state` refleja `warehouse.occupied=true` y `live.presence_state="PRESENT"`
  mientras el sensor detecta presencia.
- `POST /api/v1/presence/events` (sensor=PRESENCE, value=PRESENT) sobre una sala de almacén
  devuelve `accepted=true` y `derived_state.presence_state="PRESENT"` (antes `ABSENT` con
  `discard_reason=no_context`).

## 3. No regresión

- Rutas, códigos y campos existentes intactos; `door_age_seconds`/`presence_age_seconds` son
  **aditivos**. El comportamiento F48 de habitaciones de huésped no cambia.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 49** nuevo.

---

# Fase 72: Estado persistente de la puerta y resync periódico (RF-83 / RF-84)

## 1. Contrato de comportamiento del croquis (puerta)

- `door_state = OPEN` (o pulso F56 vigente) → chip **`PUERTA ABIERTA`**, independientemente de
  `door_age_seconds`.
- `door_state = CLOSED` → chip **`PUERTA CERRADA`**, independientemente de `door_age_seconds`.
- `door_state` ausente/`UNKNOWN` → chip **`PUERTA SIN DATOS`**.
- `door_age_seconds` / `presence_age_seconds` permanecen en `live` como **diagnóstico** y no
  alteran ningún chip.

## 2. Contrato interno del resync periódico (no es API pública)

- Variable de entorno `CONSUMER_DOOR_RESYNC_MS` (por defecto `600000`).
- Solo se sondea `kind = PROXIMITY` por REST (`/v1.0/iot-03/devices/{id}/status`).
- Con `WS` no conectado, o presupuesto `tuya-quota.json` agotado, el ciclo se omite sin error.
- El estado sondeado se reenvía a `POST /api/v1/tuya/webhook` (mismo camino que el push), por lo
  que `presence_events.received_at` se refresca y una transición perdida se aplica.

## 3. No regresión

- Sin rutas nuevas ni campos eliminados; `door_age_seconds`/`presence_age_seconds` se mantienen.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 50** nuevo.

---

# Fase 73: Tope de grabación en pruebas y purga del almacén (RF-85 / RF-86)

## 1. Contrato interno del recorder (no es API pública)

- Variable de entorno `WAREHOUSE_MAX_RECORDING_SECONDS` (entero ≥ 0; por defecto `0` = sin
  límite).
- Al alcanzar el tope, la fila `camera_recordings` pasa de `RECORDING` a `SAVED` con
  `duration_s` ≤ tope + 1 tick y `file_path` final (`.mp4`), conservando el póster.
- No se crean nuevos clips hasta que el motor emita `A_START_*`.

## 2. Herramienta de mantenimiento (no es API pública)

- `php bin/warehouse-purge.php --room=N` (o `--all`) → resumen
  `recordings=<n> visits=<n> state=<n> files=<n>`.
- Solo elimina ficheros cuya ruta real quede dentro de `data/cameras/`.

## 3. No regresión

- Rutas, códigos y campos de `/almacen-api/*` intactos.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 51** nuevo.
---

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

## 1. Contrato de comportamiento

- **No existe** ningún sondeo REST periódico a Tuya. El consumer no define
  `CONSUMER_DOOR_RESYNC_MS` ni un temporizador que llame a `/devices/{id}/status`.
- El estado de puerta/presencia entra **solo por push** y persiste como último estado conocido
  (RF-83); no se refresca por tiempo.
- Se conserva **únicamente** el resync puntual al (re)conectar el WS (event-driven, pre-F72).

## 2. API pública

- `GET /almacen-api/state` y el SSE no cambian: siguen exponiendo `live` con
  `door_state`, `presence_state`, `switch_state`, `last_*` y `*_age_seconds` (diagnóstico).

## 3. No regresión

- Sin rutas nuevas ni campos eliminados; se elimina únicamente el resync periódico interno.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 50** actualizado (la sección
  de polling periódico de Fase 72 §2 queda **derogada**).

---

# Fase 75: Refresco de sensores del almacén bajo demanda (RF-88/89/90)

## 1. `POST /almacen-api/sensors/refresh` (nueva, aditiva)

Request opcional:
```json
{ "room_id": 12 }
```
Respuestas:
```json
// lectura realizada
{ "ok": true, "probed": true, "reason": "ok",
  "state": { "room": {...}, "live": {...}, "warehouse": {...} } }

// cooldown vigente (sin gastar crédito)
{ "ok": true, "probed": false, "reason": "throttled", "state": { ... } }

// cuota/backoff de Tuya o error de red
{ "ok": false, "probed": false, "reason": "quota|unavailable", "error": "..." }
```
- La ruta es **pública LAN** (igual que el resto de `/almacen-api/*`), sin autenticación.
- **Nunca** se invoca por temporizador. Cooldown por defecto 1800 s
  (`ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS`), persistido en `devices.meta_json.status_probed_at`.

## 2. Semántica de presencia del almacén (RF-89)

- En `ALMACEN_BEBIDAS`, `PRESENT` solo se aplica con `tuya_raw_val="presence"`; `move` → `no_context`.
- `ABSENT` siempre se aplica. Contrato de `GET /almacen-api/state` sin cambios (mismos campos).

## 3. No regresión

- `GET /almacen-api/state`, SSE y `/api/v1/*` intactos; la nueva ruta es aditiva.
- `run-tests.sh` no borra el estado de la sala de almacén (RF-90).
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 52** nuevo.

---

# Fase 76: Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

## 1. Semántica de presencia del almacén (sin cambios de API)

- `PRESENT` en `ALMACEN_BEBIDAS` solo se aplica si `tuya_raw_val="presence"` **y**:
  - `door_state ≠ OPEN`, y
  - hay ventana de entrada (apertura/cierre recientes) **o** una visita ENTRADA con trigger
    `DOOR`/`QR` sin apertura posterior.
- En caso contrario → `discard_reason="no_context"` (auditado en `presence_events`).
- `ABSENT` se sigue aplicando siempre. `GET /almacen-api/state` no cambia de forma.

## 2. Ancla de estancia

- `WarehouseRecordingServiceInterface::activeEnteredVisitAt()` (interno, no API pública): solo
  visitas `entry_trigger IN ('DOOR','QR')`; las de `PRESENCE` no anclan.

## 3. No regresión

- Rutas y campos intactos; el comportamiento F48 de huéspedes no cambia.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 52** amplía marcadores F76.

## 4. Fase 77 (panel /almacen): cambios aditivos

- `GET /almacen-api/state` → bloque `live` añade `door_stale` (bool) y `door_stale_seconds` (int);
  `switch_state_inferred` (`"ON"|"OFF"|null`). No cambia la forma de los campos existentes.
- `door_age_seconds`/`presence_age_seconds` cambian de fuente (último evento **aplicado**), más honesta.
- `GET /almacen-api/recordings/{id}/video|poster`: sirve el fichero resolviendo desde `api/` (200).
- `api/run/tuya-quota.json` pasa a ser escrito también por el resync REST del consumer Pulsar.
- Sin rutas nuevas ni eliminación de campos.

---

# Fase 80: Presencia del almacén en tiempo real (RF-103)

## 1. Semántica de presencia del almacén (sin cambios de forma de API)

- En `ALMACEN_BEBIDAS` todo `PRESENT` de provider TUYA (`tuya_raw_val` `presence` **o** `move`) se
  aplica (`iot_sessions.presence_state=PRESENT`); no hay veto por puerta `OPEN` ni exigencia de ciclo
  de puerta. `ABSENT` (`none`) se aplica siempre.
- `GET /dashboard-api/event-stream` (panel de huéspedes) y la credibilidad F48 de habitaciones **no
  cambian**.
- Deroga la semántica de Fase 76 (RF-91.2/RF-92.1).

## 2. `GET /almacen-api/state` — bloque `live` (aditivo)

- Añade `live.recent_presence`: lista de los últimos eventos de presencia **aplicados** con
  `{ sensor: "PRESENCE", value: "PRESENT"|"ABSENT", occurred_at: "<MySQL UTC>" }` (máx. 10, más
  reciente primero); `[]` si no hay.
- Campos existentes (`door_state`, `presence_state`, `switch_state`, `last_open_at`, `last_close_at`,
  `last_absent_since`, `door_age_seconds`, `presence_age_seconds`, `door_stale_seconds`, `door_stale`,
  `switch_state_inferred`) no cambian de forma.
- El evento SSE `state` de `/almacen-api/event-stream` incluye `live.recent_presence` y lo considera
  en su fingerprint.

## 3. No regresión

- Sin rutas nuevas ni eliminación de campos; `/dashboard` intacto.
- Sin sondeo periódico de Tuya (RF-101).
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 53** nuevo.

---

# Fase 81: Cierre de visita del almacén (RF-104)

## 1. API pública: sin cambios

- **No se añaden ni modifican endpoints**.
- `GET /almacen-api/state` mantiene su forma: `live.presence_state` sigue siendo la autoridad del
  croquis. No cambian `door_state`, `presence_state`, `switch_state`, `last_*` ni los campos
  aditivos de fases anteriores.

## 2. Contrato de comportamiento del motor (interno)

- **Inicio** (cualquiera de los 3 disparadores):
  - `QR_OK` o `DOOR_OPEN` → `QR_PENDING` (`CREATE_VISIT`, arrancan EXT+INT, `X`).
  - `PRESENT` → `RECORDING_INSIDE` (`CREATE_VISIT`, `CONFIRM_ENTRY`, arrancan EXT+INT).
- **Fin** (desde `RECORDING_INSIDE`):
  - `ABSENT` → `STOP_INT`, `MARK_EXIT`, `SET_DEADLINE_M` → `EXIT_PENDING`.
  - `DOOR_CLOSE_ABSENT` (cierre con `presence_state ≠ PRESENT`) → idéntico → `EXIT_PENDING`.
  - `DOOR_CLOSE` (cierre con `presence_state = PRESENT`) → no-op → `RECORDING_INSIDE`.
- El clip EXTERIOR continúa durante el margen `M` de `EXIT_PENDING`; `M_EXPIRED` cierra la visita
  (contrato de Fase 63 sin cambios).

## 3. Croquis (lógica pura, sin API nueva)

- `deriveCroquis` devuelve `phase='inside'` si hay presencia (`PRESENT`/`occupied`),
  independientemente de `door_state`; `near` si solo hay puerta abierta; `outside` por defecto.
- El panel consume el bloque `live` ya existente; no requiere campos nuevos.

## 4. Sin cuota Tuya

- El cierre se decide con la sesión IoT mutada por push; no se añade ninguna llamada a la API de
  Tuya (hereda RF-101).

## 5. No regresión

- Sin rutas nuevas ni campos eliminados; `QR_PENDING` intacto.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; BLOCK del runner con marcadores F81.

---

# Fase 82: Listado de visitas del almacén con presencia (RF-105)

## 1. `GET /almacen-api/visits` — cambio de comportamiento por defecto

- **Breaking intencional** (único consumidor el panel interno de `/almacen`): las visitas con
  `entry_trigger='PRESENCE'` se listan **por defecto**, sin parámetros.
- Se mantiene la exclusión por defecto de los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`). `include_no_show=1` sigue incluyéndolos; un
  `outcome=NO_SHOW` explícito también los muestra.
- **Forma del JSON sin cambios**: `visits[]` conserva los mismos campos y tipos que las fases
  anteriores. Solo cambia el conjunto devuelto por defecto.

## 2. Sin cuota Tuya

- El listado se resuelve con consultas locales a BD; no se añade ninguna llamada a la API de Tuya
  (hereda RF-101).

## 3. No regresión

- Sin rutas nuevas ni campos eliminados.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; BLOCK del runner con marcadores F82.

---

# Fase 83: Presencia fiel en el panel del almacén (RF-106)

## 1. `GET /almacen-api/state` — campos aditivos y cambio de semántica

**Bloque `live` (aditivo)**:
- `live.presence_active` (bool): presencia real del radar (`presence_state='PRESENT'`).
- `live.presence_known` (bool): hay lectura del radar (`PRESENT`/`ABSENT`); `false` cuando
  `presence_state='UNKNOWN'`.
- Los campos previos (`presence_state`, `door_state`, `recent_presence`, `last_*`, `*_age_seconds`, …)
  conservan su forma.

**Bloque `warehouse`**:
- **Cambio de semántica de `warehouse.occupied`** (breaking semántico intencional; único consumidor el
  panel interno `/almacen`): antes = "visita activa" (`outcome='ENTERED'`); ahora = **presencia real**
  con fallback:
  - `presence_state='PRESENT'` → `true`;
  - `presence_state='ABSENT'` → `false` (aunque exista visita enlazada);
  - `presence_state='UNKNOWN'` → `true` solo si hay visita activa confirmada sin salida
    (`outcome='ENTERED'` y `exited_at IS NULL`).
- `warehouse.exiting` (bool, aditivo): estado `EXIT_PENDING` **o** visita con `exited_at` marcado
  (cámara EXTERIOR aún en el margen `M`).

**Bloque `warehouse.current_visit`**:
- `exited_at` (string MySQL UTC | null, aditivo): hora de salida registrada por el motor.

## 2. Comportamiento de representación y sin cuota

- El croquis (`croquis-logic.js`, pura) deriva `personInside` de la presencia **conocida**
  (`PRESENT`/`ABSENT`) y solo usa `occupied` como fallback con `UNKNOWN`; un `PRESENT` anterior no
  vuelve a colocar al muñeco dentro tras un `ABSENT`. El panel (`almacen.js`) muestra `SALIENDO` /
  `OCUPADO` / `LIBRE` y "Dentro" solo con `PRESENT`.
- El motor F81/RF-104.4 (cierre con presencia interior no termina la visita) **no cambia**.
- Sin nuevas rutas ni parámetros; sin sondeo periódico ni llamadas a la API de Tuya (RF-101 intacto):
  todo se resuelve con el estado ya persistido por push.

## 3. No regresión

- `/dashboard`, el motor de grabación y los contratos de las fases previas quedan intactos.
- Verificación: `cd /root/cerraduras/api && bash bin/run-tests.sh` con **0 failures**; **BLOCK 56**
  nuevo con marcadores F83.

## 4. Nota F80/F81

- Revisa parcialmente la Fase 80/RF-103.4 (la fase del croquis ya no se recoloca a `inside` por un
  `PRESENT` anterior a un `ABSENT`) y la Fase 81/RF-104.5 (con `UNKNOWN` + visita activa el muñeco se
  muestra atenuado, sin afirmar presencia).
- La Fase 82/RF-105 (listado de visitas) no se ve afectada.

---

# Fase 84: Antiruido del radar y reproducción fiel de la puerta (RF-107 / RF-108)

## 1. Base de datos

- `warehouse_visits.outcome` admite el nuevo valor **`NOISE`** (migración `0122`).
- `room_types` incorpora los umbrales configurables (idempotente):
  `warehouse_presence_min_moves` (def. 2), `warehouse_presence_min_events` (def. 3),
  `warehouse_presence_static_seconds` (def. 300).

## 2. `GET /almacen-api/visits` — conjunto devuelto por defecto

- **Cambio de comportamiento** (único consumidor el panel interno `/almacen`): se ocultan por defecto
  las visitas con `outcome='NOISE'` (falsos positivos del radar), además de los `NO_SHOW` con
  `entry_trigger='DOOR'` ya ocultos (F79). Se muestran con `include_noise=1` o `outcome=NOISE`.
- **Forma del JSON sin cambios**: `visits[]` conserva campos y tipos; solo cambia el conjunto por
  defecto. `include_no_show` mantiene su semántica.

## 3. `GET /almacen-api/visits/{id}` — campo aditivo `door`

```json
{
  "visit": {
    "...": "campos actuales sin cambios",
    "door": {
      "state_at_start": "OPEN" | "CLOSED" | null,
      "events": [ { "value": "OPEN"|"CLOSED", "occurred_at": "YYYY-MM-DDTHH:MM:SS.mmmZ" } ]
    }
  }
}
```

- `state_at_start`: último `PROXIMITY` **aplicado** anterior a `created_at` de la visita.
- `events[]`: eventos `PROXIMITY` aplicados en la ventana de la visita, ordenados por `occurred_at`.
- **Aditivo**: los clientes que no lo lean no se ven afectados.

## 4. Sin cuota Tuya / no regresión

- Todo se resuelve con BD local y push ya persistido; no se añade ninguna llamada a la API de Tuya
  (RF-101 intacto) ni sondeo periódico.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 57** nuevo con marcadores F84.
  Los tests F80 (credibilidad al instante) permanecen.

---

# Fase 85: Modelo de detección del pack almacén (RF-109…RF-114)

## 1. `POST /almacen-api/sensors/refresh`

- **Forma sin cambios**: petición `{ room_id? }`; respuesta `{ ok, probed, reason?, applied?, error?, state }`.
- **Comportamiento nuevo**: si el cooldown está vigente **pero** `state.live.door_stale === true` y hay
  un evento `PROXIMITY` aplicado posterior a `devices.meta_json.status_probed_at`, se ejecuta la
  lectura y se responde con `reason:"unresolved_transition"` (valor **aditivo** de `reason`; los
  existentes `ok`/`throttled`/`no_door_sensor`/`unavailable`/`quota` no cambian).
- Se mantiene el respeto al presupuesto compartido (`api/run/tuya-quota.json`).

## 2. Motor de visitas de almacén (`warehouse_visits`)

- **Sin cambio de forma**: `entry_trigger` ∈ `QR|DOOR|PRESENCE`; `outcome` ∈
  `ENTERED|NO_SHOW|ANONYMOUS|DENIED|NOISE`; campos y tipos iguales.
- **Cambio de comportamiento**:
  - Una **re-entrada** tras `ABSENT` crea una **fila nueva** con `entry_trigger='PRESENCE'` (la
    anterior conserva su `exited_at`).
  - `QR_OK` (o `QR_OK`+apertura) **sin** presencia en `X` descarta **todas** las grabaciones
    (`camera_recordings.status='DISCARDED'`) y deja la visita en `NO_SHOW`.
- **`camera_recordings`**: la visita nueva genera sus propias filas EXT+INT; el recorder no arranca
  un `PENDING` cuyo `device_id` ya tenga una fila `RECORDING` (sin cambio de esquema).

## 3. `room_types.warehouse_reentry_context_seconds`

- Columna nueva (migración `0123`), `INT UNSIGNED NOT NULL DEFAULT 300`, idempotente.
  `ALMACEN_BEBIDAS` queda a `300`. Configura RF-112 sin desplegar.

## 4. `POST /almacen-api/door/open`

- **Forma sin cambios**. Efecto lateral aditivo: emite `EV_DOOR_OPEN` al motor del almacén con
  `source='panel'`. La respuesta puede incluir `visit_started` (booleano, **aditivo**); los clientes
  actuales lo ignoran.

## 5. Panel `/almacen` (UI)

- Filtro de resultados: nueva opción `NOISE` y checkbox **"mostrar descartes"**
  (`include_noise=1` / `include_no_show=1`). **Sin rutas nuevas**.
- El croquis mantiene `PUERTA SIN DATOS` para `door_stale` y se auto-recupera con la sonda acotada.

## 6. Sin cuota Tuya / no regresión

- Todo se resuelve con push ya persistido + BD local; la única sonda REST nueva es la de
  `sensors/refresh` (ya existente, con presupuesto y cooldown). No se añade ningún temporizador.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 58** nuevo con marcadores F85.

---

# Fase 86: Puerta fiel ante reportes repetidos (RF-115)

## 1. `presence_events.discard_reason` — valor aditivo `refresh`

- La columna es `VARCHAR(16)`; se admite el valor **`refresh`** para los reportes reales de puerta
  con el mismo valor (aplicados al estado pero auditados como descarte-refresco). **Sin migración**
  y sin cambio de forma.
- Valores existentes sin cambios: `duplicate`, `stale`, `noop`, `no_context`.

## 2. Estado IoT (`iot_sessions`)

- **Sin cambio de forma**. Comportamiento: un `refresh` de `PROXIMITY` actualiza
  `last_door_event_at` y `last_open_at`/`last_close_at` sin cambiar `door_state`/`last_door_value`.
- `GET /almacen-api/state` refleja la frescura resultante (`door_age_seconds`/`door_stale`) sin
  campos nuevos.

## 3. Motor del almacén

- **Sin cambio de forma**. Un `refresh` de puerta alimenta `WarehouseRecordingService::onSignal`
  como si fuera un APPLY; en `IDLE`, un `OPEN` crea visita `DOOR` (consistente con RF-109).
- RF-112 queda revisada: la re-entrada exige `door_state='OPEN'` (contexto de puerta).

## 4. Sin rutas nuevas / sin cuota / no regresión

- No se añaden endpoints ni llamadas a Tuya; el resync REST sigue en `noop`.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 59** nuevo con marcadores F86.

---

# Fase 87: Veracidad de presencia y limpieza de grabaciones (RF-116…RF-121)

## §F87.1 `GET /almacen-api/state` — `live.presence_stale` (aditivo)

- **Forma sin cambios** salvo un campo **aditivo** en `live`:
  ```json
  "live": {
    "presence_state": "PRESENT",
    "presence_age_seconds": 612,
    "presence_stale": true,
    "door_stale_seconds": 300,
    "door_stale": false
  }
  ```
- `presence_stale` (bool) = `presence_state === 'PRESENT'` y `presence_age_seconds` es `null` o
  supera `PRESENCE_STALE_SECONDS` (def. 180). Los clientes que lo ignoren no cambian.
- `warehouse.occupied` pasa a `false` cuando la presencia está stale (asesorar LIBRE), sin cerrar la
  visita ni cambiar `warehouse.state`. Semántica aditiva, misma forma del bloque `warehouse`.

## §F87.2 Panel `/almacen` (UI) — presencia honesta

- El croquis usa `presence_stale`: chip de presencia "SIN DATOS" y `personInside=false`; no se pinta
  el monigote dentro. **Sin rutas nuevas** y sin polling.

## §F87.3 Evidencia de visita por presencia (interna)

- **Sin cambio de formato de API**. Cambia el criterio interno de `PresenceEvidence::isConfirmed`:
  confirmación por `moves >= min_moves` (def. 2), `seconds >= static_seconds` (def. **1800**) o
  evento de puerta aplicado. `min_events` deja de usarse.
- Migración `0124` (idempotente): `warehouse_presence_static_seconds` default `1800` y valor `1800`
  para `ALMACEN_BEBIDAS`; declara `system_settings.warehouse.retention_days='1'` sin pisar valores.

## §F87.4 Grabación fiel al ciclo de puerta (interna)

- Nueva acción `A_ENSURE_RECORDING` (interno del motor). `RECORDING_INSIDE + DOOR_OPEN` la emite; el
  servicio arranca EXT+INT solo si no hay grabación `PENDING`/`RECORDING` para la visita.
- El tope `WAREHOUSE_MAX_RECORDING_SECONDS` (60 en pruebas) **no cambia**; no se encadenan clips.

## §F87.5 Descarte de grabaciones (interno / datos)

- `camera_recordings` gana uso de `discard_requested` sobre estados distintos de `DISCARDED`. Sin
  cambio de columnas. El recorder borra fichero + póster y pasa a `DISCARDED`.

## §F87.6 Retención (operativa)

- Sin cambios de API. Nuevo timer systemd diario que ejecuta `warehouse-retention.php`; el
  presupuesto de cuota Tuya no se toca (solo BD/filesystem).

## §F87.7 Sin cuota / no regresión

- Ningún endpoint, job ni timer llama a la API de Tuya. La única sonda REST sigue siendo
  `POST /almacen-api/sensors/refresh` (bajo demanda).
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 60** nuevo con marcadores F87.

---

# Fase 88: Presencia robusta por fusión de sensores (RF-122…RF-126)

## §F88.1 `POST /almacen-api/motion` (nuevo)

- **Uso interno** (loopback, LAN sin auth): el worker de movimiento publica que una cámara ha
  detectado movimiento.
- Request: `{ "device_id": 325 }`.
- Respuesta `200`: `{ "ok": true, "device_id": 325, "at": "2026-10-08 10:00:00.123" }`.
- `400` si falta `device_id`; `404` si no es una cámara de una sala `ALMACEN_BEBIDAS`.
- Efecto: `devices.last_motion_at = UTC_TIMESTAMP(3)`. Sin cuota Tuya.

## §F88.2 `GET /almacen-api/cameras` y `GET /almacen-api/state` (aditivo)

- Cada cámara añade:
  ```json
  { "last_motion_at": "2026-10-08 10:00:00.123", "motion_active": true }
  ```
- `live` añade `motion_active` (bool) y `motion_age_seconds` (int|null). Los campos anteriores no
  cambian de forma.

## §F88.3 Decisión de presencia (interna)

- Nuevo valor de `presence_events.discard_reason`: **`uncorroborated`** (`VARCHAR(16)` lo admite;
  sin migración de columna).
- Un `PRESENT` de radar `TUYA` en `ALMACEN_BEBIDAS` sin evidencia física se audita `uncorroborated`
  y **no** cambia `iot_sessions` ni dispara el motor del almacén.
- Evidencia física = movimiento de cámara INTERIOR reciente (`FUSION_MOTION_WINDOW_SECONDS`, def.
  20 s) **o** evento de puerta reciente (`FUSION_DOOR_WINDOW_SECONDS`, def. 90 s). Configurable por
  `.env`; `FUSION_INCLUDE_EXTERIOR` (def. false) añade la cámara EXTERIOR.

## §F88.4 `devices.last_motion_at` (migración 0125)

```sql
ALTER TABLE devices ADD COLUMN IF NOT EXISTS last_motion_at DATETIME(3) NULL;
```
Columna idempotente, sin backfill.

## §F88.5 Sin cuota / no regresión

- El worker de movimiento y `POST /almacen-api/motion` son locales; no tocan Tuya.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 61** nuevo con marcadores F88.

---

# Fase 89: Contrato interno del firmware productivo R35D-B

> **No hay cambios de contrato HTTP.** Se reutilizan exactamente los endpoints
> de F1/F33/F39/F40 documentados arriba. Esta sección fija el contrato de
> hardware/operación del sketch `scanner-relay-prod-r35d.ino`.

## §F89.1 Pines y niveles

| Recurso | GPIO | Contrato |
|---|---|---|
| UART1 RX — R35D-B | 18 | Entrada, 9600 8N1 |
| UART1 TX — R35D-B | 17 | Salida, no se usa en operación normal |
| DIR RS-485 | 7 | Salida: **LOW = lectura**, HIGH = escritura |
| Cerradura | 15 | Salida **activo-alto**: HIGH = activado, LOW = reposo |
| LED rojo externo | 1 | Salida; ON = cerrado |
| LED verde externo | 2 | Salida; ON = apertura (3 s) |
| Pulsador | 9 | Entrada `INPUT_PULLUP`; LOW = pulsado |

- El LED verde integrado de la placa está en GPIO15 (macro `LED_GREEN` del
  variant) y **no** es el indicador de apertura: parpadea con la cerradura.
- `Serial1` se inicializa en `setup()`, después de `initVariant()`. El sketch no
  habilita el host USB ni reutiliza GPIO17/18 como control USB.

## §F89.2 Protocolo del lector

- Texto ASCII imprimible terminado en **CRLF** (`0D 0A`). **No es MODBUS.**
- El firmware cierra tramas por `\n` o por silencio de 120 ms, recorta CR/LF y
  rechaza bytes no imprimibles. `QR_MIN_LEN = 8`; **no** exige dos puntos.
- El texto se envía tal cual a `POST /api/v1/qr/validate`:
  ```json
  {"qr_text":"<texto leído>","device_id":"<chipId>"}
  ```
  Solo HTTP 200 inicia la apertura. No hay token hardcodeado.
- Mismo token: ignorado durante 2000 ms.

## §F89.3 Secuencia de cerradura

```text
GPIO15 HIGH 250 ms
125 × (HIGH 1 ms / LOW 1 ms)
30  × (HIGH 5 ms / LOW 5 ms)
GPIO15 LOW (reposo)
```

- Se ejecuta en una tarea FreeRTOS dedicada; no bloquea `loop()` ni TLS.
- `checkLock` (comando `check`) hace un pulso de 5 ms HIGH y no se solapa con
  una apertura.

## §F89.4 LEDs y pulsador

- Reposo: rojo ON, verde OFF.
- Apertura: rojo OFF, verde ON durante `OPEN_LED_MS` (3000); después vuelve a
  reposo.
- Diagnóstico de arranque por parpadeos del **rojo** (1 normal, 2 cuelgue SW,
  3 brownout), restaurando rojo fijo.
- GPIO21: identify en runtime; mantenido al arrancar ejecuta
  `factoryResetProvisioning()` (solo WiFi) y reinicia.

## §F89.5 Diagnóstico de rechazos

`POST /api/v1/devices/qr-rejected` conserva el cuerpo de FIX #1 y añade
`"fw":"r35d-prod"`:

```json
{"external_id":"<chipId>","len":12,"dots":0,
 "hex_head":"...","hex_tail":"...","fw":"r35d-prod"}
```

El endpoint lo acepta sin cambios (campo aditivo).

## §F89.6 Verificación

- Compilación: `arduino-cli compile --fqbn esp32:esp32:esp32s3usbotg`.
- Unit: `php api/tests/Unit/R35dProductionSketchTest.php`.
- Regresión: `cd api && bash bin/run-tests.sh` con 0 failures.
- Sin polling Tuya (F74/RF-87 y F78/RF-101 intactos).


# §F93 — Contratos de calibración y presencia

## §F93.1 `GET /dashboard-api/presence-calibrate/status?room_id=N`

Aditivo. Tuya conserva su forma. Con transporte Zigbee:

```json
{
  "room_id": 14,
  "transport": "ZIGBEE2MQTT",
  "device": {"id": 42, "external_id": "0xa4c1...", "label": "...", "transport": "ZIGBEE2MQTT", "online": true},
  "dp_caps": {"far_min": 15, "far_max": 950, "far_step": 15,
              "sens_min": 0, "sens_max": 9, "off_far": null,
              "target_scale": 1, "near_min": 0},
  "far_detection": 600,
  "near_detection": 60,
  "sensitivity": 7,
  "detection_delay_s": 0.1,
  "fading_time_s": 15,
  "presence_state": "presence",
  "target_distance_m": 2.4,
  "illuminance_value": 55,
  "mode": "ON",
  "effective_presence": "PRESENT",
  "settings": {"radar_sensitivity": 7, "minimum_range": 0.6, "maximum_range": 6,
               "detection_delay": 0.1, "fading_time": 15},
  "settings_at": "2026-10-28 10:00:00.123",
  "settings_age_seconds": 2,
  "stale": false,
  "saved": {"source": "dashboard-calib-zigbee", "calibrated_at": "...",
            "maximum_range": 6, "radar_sensitivity": 7}
}
```

`far_detection`/`near_detection` se expresan en **cm** para reutilizar el panel;
`settings` conserva las unidades del dispositivo. Si el último push tiene más de
300 s, `stale=true`, `presence_state` y `effective_presence` son `null` (el panel no
afirma presencia con una señal vieja).

## §F93.2 `POST /dashboard-api/presence-calibrate/set`

Cuerpo Zigbee (todos opcionales, al menos uno):

```json
{"room_id": 14, "persist": true,
 "far_detection": 600, "sensitivity": 7,
 "minimum_range_m": 0.6, "detection_delay_s": 0.1, "fading_time_s": 15}
```

Respuesta:

```json
{"ok": true, "applied": true, "persisted": true, "saved": {...},
 "warning": null, "published_at": "...", "commands": {"maximum_range": 6, "radar_sensitivity": 7},
 "status": { ...ver §F93.1... }}
```

- `400` parámetro inválido o sin parámetros.
- `502`/error de publicación: `ok=false`, `applied=false`.
- `applied=true` exige un evento nuevo con `meta.settings` coincidente.
- `persist=true` sin `applied` no guarda.

## §F93.3 `GET /api/v1/rooms/{id}/live`

Aditivo: `presence_decision` = última decisión radar auditada, o `null`.

```json
"presence_decision": {"state": "CANDIDATE_ABSENT", "raw": "ABSENT",
  "confirmed": false, "apply": false, "discard_reason": "candidate_absent",
  "reports": 1, "span_seconds": 0, "decided_at": "..."}
```

## §F93.4 Decisión radar

`apply = confirmed`. Estados: `UNKNOWN`, `CANDIDATE_PRESENT`, `PRESENT_CONFIRMED`,
`CANDIDATE_ABSENT`, `ABSENT_CONFIRMED`. `discard_reason` para candidatos:
`candidate`, `uncorroborated`, `candidate_absent`.

## §F93.5 Captura CLI (no es API)

```bash
php api/bin/sensor-capture.php --room=14 --duration=600
php api/bin/sensor-capture.php --mark=PUERTA_ABRE
php api/bin/sensor-capture.php --analyze=api/run/captures/14-....jsonl --mode=radar_only
```

JSONL: `{"type":"event"|"mark"|"session"|"session_end", ...}`. Solo lectura de BD;
sin MQTT ni Tuya.


# §F94 — Asistente de verificación de sensores

## §F94.1 Página

`GET /sensores` → HTML del asistente. Catálogo: `GET /assets/sensor-tests.json`.

## §F94.2 Contexto y eventos

`GET /dashboard-api/sensores/context?room_id=N`

```json
{"room": {"id": 14, "code": "almacenZigbee", "room_type_id": 1},
 "transport": "ZIGBEE2MQTT",
 "devices": {"presence": {...}, "proximity": {...}, "switch": {...}},
 "live": {"door_state": "...", "presence_state": "...", "presence_stale": false,
          "presence_decision": {...}|null, "...": "..."},
 "settings": {...}, "settings_at": "...", "settings_age_seconds": 3,
 "effects": {"visits": 0, "recordings": 0, "stays": 0, "access_events": 0,
             "anomalies": 0, "switch_on": 0},
 "events": [{"id": 1, "sensor": "PRESENCE", "value": "PRESENT", "applied": true,
             "discard_reason": null, "radar_state": "PRESENT_CONFIRMED"}]}
```

`GET /dashboard-api/sensores/events?room_id=N&limit=25` → últimos eventos + `live` +
`settings` (solo lectura local).

## §F94.3 Corrida y pasos

- `POST /dashboard-api/sensores/run/start` `{room_id, operator}` → `201 {run}`.
- `POST /dashboard-api/sensores/step/start` `{run_id, step_id, reset?}` → `{step}`.
  No reinicia un paso ya validado salvo `reset=true`.
- `POST /dashboard-api/sensores/step/check`
  `{run_id, step_id, override?, notes?}` →
  `{status, verdict:{status,reason,details}, evidence:{...}, summary:{...}, log_file}`.
  `override ∈ {PASS,FAIL,SKIP}` sustituye el resultado automático y conserva el original
  en `verdict.details.auto`.
- `POST /dashboard-api/sensores/run/finish` `{run_id}` → `{run}` con `summary`.
- `GET /dashboard-api/sensores/runs` → lista de resúmenes.
- `GET /dashboard-api/sensores/get?id=RUN` → corrida completa.
- `GET /dashboard-api/sensores/export?id=RUN&format=json|md` → descarga.

Errores: `400` parámetros, `404` corrida/paso/sala.

## §F94.4 Almacenamiento

`api/run/sensores/<run_id>.json` + `.jsonl`, permisos 0600, `run_id`
`^[A-Za-z0-9_-]{1,80}$`. Sin migración de BD y sin secretos.


# §F95 — API del flujo universal

## §F95.1 Preflight y salas

- `GET /dashboard-api/sensores/v2/rooms`
- `GET /dashboard-api/sensores/v2/preflight?room_id=N` → `room`, `devices`
  (proximity/presence/switch con `fresh`, `last_seen_age_seconds`, `model`,
  `door_polarity`, `switch_state`), `settings`, `live`, `issues`, `can_start`,
  `plan`, `active_attempt`.

## §F95.2 Corrida e intentos

- `POST .../v2/run/start` `{room_id, operator}` → `201 {run, plan}`.
- `POST .../v2/attempt/start` `{run_id, step_id}` → `201 {attempt}`;
  `409 attempt_in_progress`; `409 polarity_not_checked` para `door`.
- `POST .../v2/attempt/check` `{run_id, step_id, attempt_id, check_id, human?}` →
  `{status, verdict, attempt, summary}`; idempotente por `attempt_id`+`check_id`;
  `409 attempt_not_active`.
- `POST .../v2/attempt/cancel` `{run_id, step_id, attempt_id}`.
- `POST .../v2/run/finish` `{run_id}` → `{run}` con `verdict` y `soak`.
- `POST .../v2/run/soak` `{run_id}` → 422 `too_early` si <30 min; si no,
  `{soak, verdict}`.

## §F95.3 Acciones

- `POST .../v2/door/polarity` `{room_id, run_id?, physical:"CLOSED"|restore}`
  → `{polarity, raw, session_state, message}`; 422 si no hay evento fresco.
- `POST .../v2/radar/tune` `{run_id, step_id, attempt_id, phase:"inside"|"outside"}`
  → `{action, applied, settings, detected}`.
- `POST .../v2/switch/test` `{room_id, action:"ON"|"OFF"}` →
  `{ok, reported_state, pending_confirmation}`.

## §F95.4 Lectura e informes

- `GET .../v2/runs` · `GET .../v2/get?id=` · `GET .../v2/export?id=&format=json|md`
- `GET .../v2/events?room_id=N`

Estados de paso: `PENDING`, `IN_PROGRESS`, `PASS`, `FAIL`, `SKIP`, `UNVERIFIED`.
Veredicto: `CORRECT`, `WITH_RESERVES`, `REVIEW`, `INCOMPLETE`, `NOT_EVALUABLE`.

## §F96 — Llaves y fichas NFC

- `GET /api/v1/nfc-cards?status=&q=` → `{data:[card]}`.
- `POST /api/v1/nfc-cards` `{number, code, notes?}` → `201 {data:card}`;
  `409 nfc_number_exists|nfc_code_exists`.
- `PATCH /api/v1/nfc-cards/{id}` `{number?, notes?}`; `DELETE` desactiva.
- `GET /api/v1/keys?status=&owner_type=&worker_id=&role_id=&key_type=&q=`.
- `POST /api/v1/keys` `{label, owner_type, worker_id|role_id, key_type,
  valid_until, all_room_types, room_type_ids[], nfc_card_id?, notes?}` →
  `201 {data:key}`; QR incluye `qr_token` **solo en esta respuesta**.
- `GET/PATCH/DELETE /api/v1/keys/{id}`; `POST /api/v1/keys/{id}/qr` regenera el
  token (solo QR activo no caducado).
- `GET /api/v1/keys/defaults?worker_id=|role_id=` → `{room_type_ids, source}`.
- `POST /api/v1/keys/validate` `{qr_text|ficha_code, room_id?, device_id}` →
  `{allow, key_id, owner_type, worker_id, room_id, room_type_id, action}`.
- `GET /api/v1/keys/accesses?worker_id=&key_id=&result=&from=&to=`.
- `GET /api/v1/keys/{id}/accesses`.
- `/api/v1/qr/validate` y `/api/v1/workers/qr/validate` aceptan tokens `sub=key`.

Errores de llave: `key_expired`, `key_revoked`, `key_room_denied`,
`room_unresolved`, `already_inside`, `ficha_invalid`, `ficha_unassigned`.

### Diagnóstico serie del R35D-B

- Salida de `r35d-tag-probe.ino` por USB/UART0 a **115200**, DTR/RTS off.
- Por cada trama: `[TAG] seq`, `len`, `term` (`CRLF|CR|LF|NONE`), `HEX`, `ASCII`,
  `content` y una pista (`possible-EM-UID`, `possible-QR/text`, `unknown`).
- `[ALIVE] uptime`, `frames`, `bytes`, `heap` cada 5 s.
- No hay contrato HTTP: el sketch no llama a la API.

---

# F97 — Contratos de variantes ESP y canal de puerta

## Dispositivos

`GET /api/v1/devices`, `GET /api/v1/rooms/{id}/devices` y el detalle de pack
añaden, de forma aditiva:

```json
{"kind":"RPI","subtype":"IMAN","firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10"}
```

- `POST /api/v1/devices/register` y `POST /api/v1/rooms/{id}/devices` aceptan
  `subtype` para `kind=RPI`: `CERRADURA|IMAN`. Omitirlo equivale a `CERRADURA`.
- `PATCH /api/v1/devices/{id}` acepta `subtype`, pero el panel no lo ofrece
  para un RPI ya creado.
- Un subtipo no válido responde `422 subtype_invalid`.
- `POST /api/v1/factory-devices/{id}/claim` acepta `subtype`; sin él crea
  `CERRADURA`.

## Heartbeat

`POST /dashboard-api/device-heartbeat` acepta aditivamente:

```json
{"external_id":"<chip>","sub_kinds":["RPI","SCANNER","LOCK"],
 "firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10"}
```

Respuesta aditiva:

```json
{"ok":true,"has_pending_commands":false,
 "firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10","variant_mismatch":false}
```

`variant_mismatch` compara la variante declarada con el subtipo configurado.
No cambia el subtipo ni bloquea la operación.

## SSE de puerta para ESP-imán

`GET /dashboard-api/door-events?external_id=<chip>&since_id=<id>`
con `X-API-Key` de la credencial individual del ESP.

- `401` sin credencial válida.
- `403 device_mismatch` si `external_id` no es el del cliente.
- `403 variant_mismatch` si el dispositivo no es `RPI` + `IMAN`.
- `409 device_without_pack|room_not_found|door_sensor_unavailable` si falta la
  asociación o no hay `PROXIMITY` Zigbee en el pack.
- `200 text/event-stream` con:

```text
event: snapshot
data: {"protocol":1,"door_state":"CLOSED","last_event_id":123,"contiguous":true,
       "since_id":123,"sensor_external_id":"0x...","ts":"..."}

event: door
data: {"protocol":1,"event_id":124,"state":"OPEN",
       "occurred_at":"...","received_at":"..."}
```

`contiguous` es `false` si `since_id` es 0, mayor que el último id o si hay
eventos aplicados intermedios. El firmware no rearma con un snapshot no
contiguo. Si `state_source=event` y `since_id>0`, el servidor reproduce los
eventos aplicados perdidos (en orden) para reconstruir la transición. Con
`manual_confirm`/`invalidated` no se reenvía historia antigua.


## §F95.5 Evidencia del intento

`GET .../v2/attempt/events?run_id=&step_id=&attempt_id=` → `200`:

```json
{"elapsed_seconds": 18, "door": {"cycles": [{"open_at":"...","close_at":"..."}],
 "count": 1, "target": 3, "waiting_for": "open", "complete": false},
 "presence": {"presents": 4, "span_seconds": 18, "continuous": true, "active": true},
 "switch": {"state": "OFF", "state_at": "...", "reported": true},
 "settings": {...}, "server_ts": "..."}
```

`409 attempt_not_active` si el intento ya se validó o canceló.

## §F95.6 Luz

`POST .../v2/switch/test` añade `command_at`, `state_at` y `fresh`. `fresh=true`
solo si el reporte es posterior a la orden. El check de luz acepta
`human.prep_off` y `params.require_prepare_off`.

# §F98 — Panel de gestión de llaves (/llaves)

## §F98.1 Páginas

| Método | Ruta | Respuesta |
|---|---|---|
| `GET` | `/llaves` | `public/llaves/index.html` |
| `GET` | `/llaves/login` | `public/llaves/login.html` |
| `GET` | `/llaves/{path}` | assets de `public/llaves/` |

- `/llaves/login` es público.
- `/llaves` y `/llaves/*` exigen cookie `crm_session` válida con rol
  `key_manager` o `admin`.
- Sin sesión: `302` a `/llaves/login`.
- Sesión con rol no autorizado: `403` en API o redirección a `/llaves` en
  página.
- `/panel` y `/panel/*` quedan restringidos a `admin`, `operator` y `viewer`.
  Un `key_manager` recibe `403` o redirección a `/llaves`.

## §F98.2 Autenticación reutilizada

- `POST /api/v1/crm/login` `{username, password}` → `200 {user, expires_in}` y
  cookie `crm_session` (`HttpOnly`, `SameSite=Lax`).
- `POST /api/v1/crm/logout` → `200 {ok:true}` y borra la cookie.
- `GET /api/v1/crm/me` → `200 {user}`; `401` sin sesión.
- `crm_users.role ∈ {admin, operator, viewer, key_manager}`.

## §F98.3 Scopes

`key_manager` recibe exactamente:

```text
workers:read workers:write worker-roles:read rooms:read keys:read keys:write
```

No recibe `nfc-cards:write`, `audit:read`, `rooms:write`, `qr:*` ni `locks:*`.

Las rutas `/api/v1/keys/*` cambian de `rooms:read`/`rooms:write` a
`keys:read`/`keys:write`:

| Método | Ruta | Scope |
|---|---|---|
| `GET` | `/api/v1/keys` | `keys:read` |
| `POST` | `/api/v1/keys` | `keys:write` |
| `GET` | `/api/v1/keys/{id}` | `keys:read` |
| `PATCH` | `/api/v1/keys/{id}` | `keys:write` |
| `DELETE` | `/api/v1/keys/{id}` | `keys:write` |
| `POST` | `/api/v1/keys/{id}/revoke` | `keys:write` |
| `POST` | `/api/v1/keys/{id}/qr` | `keys:write` |
| `GET` | `/api/v1/keys/defaults` | `keys:read` |

`admin` y `operator` ya tienen ambos scopes. Las rutas de fichas
(`/api/v1/nfc-cards`, GET y mutaciones) pasan a exigir `nfc-cards:read` /
`nfc-cards:write`; `key_manager` no recibe ninguno de los dos, por lo que no
puede ni listarlas ni gestionarlas. La migración `0132` amplía de forma
idempotente los `api_clients` existentes que ya tienen `rooms:write` añadiendo
`keys:read`, `keys:write`, `nfc-cards:read`, `nfc-cards:write`,
`workers:read`, `workers:write`, `worker-roles:read`.

## §F98.4 API reutilizada

- `GET /api/v1/workers?q=` · `POST /api/v1/workers`
- `GET/PATCH/DELETE /api/v1/workers/{id}`
- `GET /api/v1/worker-roles`
- `GET /api/v1/room-types`
- `GET /api/v1/keys?status=&owner_type=&worker_id=&role_id=&key_type=&q=`
- `POST /api/v1/keys` `{label, owner_type, worker_id|role_id, key_type,
  valid_until, all_room_types, room_type_ids[], nfc_card_id?, notes?}` →
  `201 {data:key}`; el QR incluye `qr_token` **solo en esta respuesta**.
- `PATCH /api/v1/keys/{id}` `{label?, valid_until?, all_room_types?,
  room_type_ids?, nfc_card_id?}`.
- `DELETE /api/v1/keys/{id}` revoca con confirmación de UI.
- `POST /api/v1/keys/{id}/qr` regenera el token; solo para QR activo no
  caducado. El token anterior deja de funcionar.
- `GET /api/v1/keys/defaults?worker_id=|role_id=` →
  `{room_type_ids, source}`.

## §F98.5 Fichas disponibles

```http
GET /api/v1/llaves/nfc-available
```

Scope: `keys:read`.

Respuesta `200`:

```json
{"data":[{"id":1,"number":"F-001"}]}
```

Solo incluye fichas `AVAILABLE`. Nunca devuelve `code_hash`, el código
completo ni datos de fichas asignadas o deshabilitadas.

## §F98.6 Errores

| Código | HTTP | Cuándo |
|---|---|---|
| `unauthorized` | `401` | API sin sesión CRM válida |
| `forbidden` | `403` | rol sin el scope requerido |
| `nfc_card_unavailable` | `409` | la ficha dejó de estar `AVAILABLE` al crear/editar |
| `key_expired` | `422` | caducidad no futura o ya vencida |
| `key_revoked` | `409` | operación sobre llave revocada |

La UI traduce `409 nfc_card_unavailable` a un mensaje claro y recarga
`GET /api/v1/llaves/nfc-available`.

## §F98.7 Migración 0132

- Documenta el rol `key_manager` como valor válido de `crm_users.role`; no crea
  tabla de roles ni usuarios.
- La migración `0133` amplía `crm_users.role` para admitir `key_manager`
  (ENUM original: admin/operator/viewer). No crea usuarios.
- Amplía scopes de `api_clients` con `rooms:write` de forma idempotente:
  `keys:read`, `keys:write`, `nfc-cards:read`, `nfc-cards:write`,
  `workers:read`, `workers:write`, `worker-roles:read`.
- No borra scopes ni modifica llaves, trabajadores o fichas existentes.

## §F98.8 Assets de marca

| Ruta | Tipo | Público |
|---|---|---|
| `/llaves/assets/brand-tokens.css` | `text/css` | sí |
| `/llaves/assets/via-valentia-logo.png` | `image/png` | sí |

- Ambas rutas usan el servidor de estáticos de `/llaves/assets/{path}` y no
  requieren sesión.
- El logo es una copia local del original corporativo (181×56). No se
  enlaza `viavalentia.com` desde el panel.
- Los tokens exponen variables `--vv-*`; `llaves.css` y el CSS inline del
  login las consumen con fallback.
- No hay cambios en endpoints, permisos, sesión ni datos.
# Contracts — Cerraduras Hotel

> **F92 — Estado**: aprobado; implementación en curso.
> **F91 — Estado**: contratos aprobados para provisión aislada, ingesta con ACK posterior a
> persistencia, presencia por radar y luz operativa. Implementación pendiente.
> **F90 — Estado**: software, paquete de despliegue y tres dispositivos emparejados en banco;
> mapping definitivo, caracterización funcional e integración pendientes.

---

# Fase 92: Contratos del estado de conectividad por transporte

## `GET /dashboard-api/device-status?room_id=N`

Sin cambios de forma; semántica actualizada:

- `tuya_cloud`: `true` solo para `transport=TUYA`, o para filas legacy `transport=NULL` con
  `kind` en `PRESENCE|PROXIMITY|SWITCH`.
- `state`: `online|offline|unknown` (se mantiene).
- `online`: `true|false|null` (se mantiene).
- Aditivo por dispositivo:
  - `liveness_source`: `camera_probe|zigbee_availability|zigbee_push|tuya_probe|tuya_push|
    esp32_heartbeat|none`.
  - `liveness_reason`: `not_probed|stale|no_signal|missing_mapping|quarantine|unknown_transport|
    null`.
- `online_probed_at` pasa a significar «última verificación de conectividad» para cámara/Zigbee
  (Tuya conserva su semántica).

## `POST /dashboard-api/ping-all-devices`

Cuerpo:

```json
{"device_ids":[1,2,3],"verify_tuya":true,"verify_cameras":true}
```

- `verify_tuya` (existente): solo afecta a dispositivos de categoría Tuya.
- `verify_cameras` (nuevo, default `false`): ejecuta la sonda RTSP de las cámaras indicadas.
- Resultado por dispositivo (misma forma, valores nuevos):
  - Zigbee: `checked_via="ZIGBEE"`, estado calculado sin red.
  - Cámara: `checked_via="CAMERA"`, `state` = `online|offline|unknown`.
  - Tuya: `checked_via="TUYA"` (solo categoría Tuya).
  - ESP32: `checked_via="PULL"|"HEARTBEAT"`.
- Ningún dispositivo con `transport` distinto de Tuya ejecuta `GET /v1.0/iot-03/devices/{id}`.

## Availability Zigbee

- Topic: `<base>/availability`, payload `online|offline`.
- Persistencia: `devices.online_state` (`1|0`) y `devices.online_probed_at` (UTC).
- No genera evento de dominio ni modifica `iot_sessions`.

## Sonda de cámara

- Entrada: `meta_json.rtsp_url`.
- Sin `rtsp_url`, con `meta.enabled=false` o URL inválida → `unknown`, sin red.
- Timeout máximo: 3 s por cámara; fallback TCP 2 s si `ffprobe` no está disponible.
- Las credenciales de la URL no se incluyen en logs, errores ni respuestas.

## Errores

- `400` si falta `device_ids`.
- Un fallo de sonda no es error HTTP: se devuelve `state="unknown"` con `error` descriptivo.
- No se crean rutas nuevas.

---

# Fase 91: Contratos de la integración Zigbee aislada

## Límite

Esta fase amplía de forma **aditiva** el contrato F90. No cambia la forma de las rutas públicas
existentes ni introduce polling Tuya. Zigbee2MQTT y Mosquitto siguen siendo locales; el panel y la
API no exponen el broker.

## Configuración

| Variable | Default | Regla |
|---|---|---|
| `ZIGBEE_INGRESS_ENABLED` | `false` | Solo `true`/`1` inicia el ingreso MQTT. |
| `ZIGBEE_MQTT_HOST` | `127.0.0.1` | Host del broker. |
| `ZIGBEE_MQTT_PORT` | `1883` | Entero 1–65535. |
| `ZIGBEE_MQTT_TOPIC_PREFIX` | `zigbee2mqtt` | Prefijo suscrito. |
| `ZIGBEE_MQTT_CLIENT_ID` | `cerraduras-zigbee-ingress` | Sesión persistente; una instancia por id. |
| `ZIGBEE_MQTT_USERNAME` / `ZIGBEE_MQTT_PASSWORD_FILE` | — | Credenciales fuera de Git; nunca en `argv` ni logs. |
| `ZIGBEE_MAP_FILE` | `config/zigbee2mqtt-devices.json` | Mapa v2; debe existir y validar al habilitar. |
| `ZIGBEE_SPOOL_DIR` | `run/zigbee-spool` | Fuera de Git, permisos `0700`. |
| `ZIGBEE_SPOOL_MAX_AGE_SECONDS` | `86400` | Antigüedad máxima antes de backpressure. |
| `ZIGBEE_SPOOL_MAX_FILES` | `10000` | Límite de pendientes. |
| `ZIGBEE_SPOOL_MAX_BYTES` | `268435456` | Límite de bytes pendientes. |
| `ZIGBEE_SWITCH_TIMEOUT_SECONDS` | `5` | Espera de confirmación de estado. |
| `ZIGBEE_SWITCH_MAX_ATTEMPTS` | `2` | Intentos acotados; nunca bucle. |
| `ZIGBEE_PRESENCE_STALE_SECONDS` | `180` | Frescura por defecto; configurable por tipo de sala. |

Sin `ZIGBEE_INGRESS_ENABLED=true`, ni el ingreso ni el consumidor de spool escriben en dominio.
El mapa ausente, vacío o inválido hace fallar el arranque antes de conectar.

## Mapa v2

El ejemplo F90 de `contact` queda **derogado** por invertir la semántica observada. El mapa v2 es:

```json
{
  "version": 2,
  "devices": {
    "zigbee2mqtt/almacen-zb-puerta": {
      "external_id": "0xc09b9efffef431fb",
      "entities": {
        "contact": {"sensor": "PROXIMITY", "values": {"true": "OPEN", "false": "CLOSED"}}
      }
    },
    "zigbee2mqtt/almacen-zb-presencia": {
      "external_id": "0xa4c138b2a3c49dbe",
      "entities": {
        "presence": {"sensor": "PRESENCE", "values": {"true": "PRESENT", "false": "ABSENT"}}
      }
    },
    "zigbee2mqtt/almacen-zb-luz": {
      "external_id": "0xf044d3fffecd9e8e",
      "entities": {
        "state": {"sensor": "SWITCH", "values": {"ON": "ON", "OFF": "OFF"}}
      }
    }
  }
}
```

Reglas:

- `version` obligatoria; `1` sigue admitido solo para `contact`/`occupancy` legacy.
- Cada topic declara `external_id` y una tabla exhaustiva `values`.
- `contact` → `PROXIMITY` (`OPEN|CLOSED`), `presence` → `PRESENCE` (`PRESENT|ABSENT`),
  `state` → `SWITCH` (`ON|OFF`). Un `state` mapeado a `PROXIMITY` en v2 es inválido.
- `availability` se registra como diagnóstico `online|offline`; no genera evento de dominio.
- Los topics `*-oficina` se rechazan en el mapa productivo.
- JSON inválido, >64 KiB, topic no mapeado, valor no mapeado o dispositivo desconocido se
  descartan con diagnóstico sin mutar estado.

## Spool de entrada

Cada registro es un JSON con este contrato:

```json
{
  "schema": 1,
  "topic": "zigbee2mqtt/almacen-zb-puerta",
  "payload": "{\"contact\":true,\"linkquality\":150}",
  "payload_sha256": "<sha256-hex>",
  "qos": 1,
  "dup": false,
  "received_at": "2026-10-27T09:00:00.000Z",
  "attempts": 0,
  "bootstrap": false
}
```

- `received_at` es UTC con milisegundos y se fija al persistir, no al procesar.
- `bootstrap=true` identifica un mensaje retenido/recuperado al arrancar: actualiza el último
  valor conocido y **no** crea una transición.
- La escritura es atómica (`tmp` + `fsync` + `rename`). El ACK QoS 1 se emite después.
- El consumidor mueve el registro a `processed/` solo tras el éxito del dominio; tras el límite de
  reintentos pasa a `quarantine/`.
- Antigüedad, número y bytes están acotados. Al superar un límite se deja de confirmar; no se
  descarta silenciosamente.
- El replay requiere confirmación, conserva el original y marca la copia para auditoría.
- Garantía declarada: at-least-once broker→spool; la deduplicación de dominio evita efectos
  duplicados. No se declara exactly-once.

## Evento canónico interno

### Puerta y presencia

```json
{
  "device_external_id": "0xc09b9efffef431fb",
  "sensor": "PROXIMITY",
  "value": "OPEN",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "2026-10-27T09:00:00.000Z",
  "source_event_id": "z2m-<sha256-topic-payload-entity-received_at>",
  "meta": {
    "source": "zigbee2mqtt",
    "topic": "zigbee2mqtt/almacen-zb-puerta",
    "entity": "contact",
    "bootstrap": false
  }
}
```

- `source_event_id` incluye `received_at` con ms para no colapsar una transición real posterior.
  La idempotencia sigue en `IotSessionService`.
- `meta.bootstrap=true` no genera transición.
- `provider` es siempre `ZIGBEE2MQTT`.

### Luz

```json
{
  "device_external_id": "0xf044d3fffecd9e8e",
  "sensor": "SWITCH",
  "value": "ON",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "2026-10-27T09:00:00.000Z",
  "source_event_id": "z2m-<sha256>",
  "meta": {"source": "zigbee2mqtt", "topic": "zigbee2mqtt/almacen-zb-luz", "entity": "state"}
}
```

El evento `SWITCH` actualiza el estado confirmado del dispositivo y notifica al panel; no entra en
la máquina de estados de puerta/presencia ni crea visitas.

## Decisión de presencia

La API y la auditoría exponen de forma aditiva:

```json
{
  "mode": "camera_fusion|radar_door|radar_only_shadow|radar_only|mixed",
  "raw": "PRESENT|ABSENT|UNKNOWN",
  "state": "UNKNOWN|CANDIDATE_PRESENT|PRESENT_CONFIRMED|CANDIDATE_ABSENT|ABSENT_CONFIRMED",
  "confirmed": true,
  "evidence_score": 8,
  "reports": 4,
  "span_seconds": 7.2,
  "door_corroborated": false,
  "stale": false,
  "discard_reason": "uncorroborated|candidate|stale|null",
  "decided_at": "2026-10-27T09:00:07.200Z",
  "shadow": {
    "state": "PRESENT_CONFIRMED",
    "confirmed": true,
    "disagrees": false
  }
}
```

`shadow` solo aparece en `radar_only_shadow`. Solo `state=PRESENT_CONFIRMED` y `confirmed=true`
pueden generar `EV_PRESENT` en modos radar.

## Columnas de configuración

Añadidas de forma aditiva a `room_types`:

| Columna | Default | Regla |
|---|---|---|
| `presence_mode` | `camera_fusion` | Enum de los cuatro modos. |
| `presence_confirm_reports` | `3` | 1–20. |
| `presence_confirm_window_seconds` | `12` | 1–300. |
| `presence_min_span_seconds` | `6` | 0–300. |
| `presence_hold_seconds` | `20` | 0–600. |
| `presence_absent_reports` | `3` | 1–20. |
| `presence_absent_window_seconds` | `30` | 1–600. |
| `presence_door_window_seconds` | `90` | 0–600. |
| `presence_stale_seconds` | `180` | 30–86400. |

`almacenZigbee` se provisiona con `mixed`. `radar_only` requiere aprobación explícita tras la
aceptación.

## API aditiva

### Dispositivos y panel

- `GET /api/v1/devices`, `GET /api/v1/rooms/{id}/devices`, pack detail y
  `GET /dashboard-api/device-status` incluyen:
  - `transport`: `TUYA|ZIGBEE2MQTT|LOCAL|SIMULATED|UNKNOWN`.
  - `integration_status`: `{status, mapping_configured, last_signal_at,
    last_signal_age_seconds, reason}`.
- `POST /api/v1/devices/register` acepta `transport` opcional; default `UNKNOWN`.
- `PATCH /api/v1/devices/{id}` acepta `transport`.
- `GET/POST/PATCH /api/v1/rooms` y `POST /api/v1/rooms/{id}/apply-pack/{pack_id}` no cambian de
  forma. El panel usa `apply-pack`, no un `PATCH` de `pack_id`.

### Estado del almacén

`GET /almacen-api/state` añade:

```json
{
  "live": {
    "presence_decision": { "...": "contrato anterior" },
    "switch": {
      "state": "ON|OFF|UNKNOWN",
      "state_at": "2026-10-27T09:00:00.000Z",
      "transport": "ZIGBEE2MQTT",
      "confirmed": true,
      "pending_command": null
    }
  },
  "buffer": {
    "pending": 0,
    "quarantined": 0,
    "oldest_age_seconds": 0,
    "last_received_at": "2026-10-27T09:00:00.000Z",
    "last_processed_at": "2026-10-27T09:00:00.500Z"
  },
  "devices": [
    {"id": 1, "transport": "ZIGBEE2MQTT", "integration_status": {"status": "operational"}}
  ]
}
```

Los campos son aditivos; los clientes existentes ignoran lo que no conocen. El SSE incluye
`presence_decision`, `switch` y `buffer` en su fingerprint sin incluir edades que cambian cada
segundo.

## Control de luz

`POST /almacen-api/switch`

Request:

```json
{"state": "ON"}
```

- Resuelve el único `SWITCH` del pack de la sala activa.
- Usa el gateway del `transport` del dispositivo.
- Autorización: la misma que `POST /almacen-api/door/open`.
- Respuestas:
  - `200 {ok:true, state:"ON", confirmed:true, command_id}` cuando el estado ya está confirmado.
  - `202 {ok:true, state:"ON", confirmed:false, command_id}` cuando la orden se publicó y queda
    pendiente de confirmación.
  - `404` si la sala no tiene `SWITCH`.
  - `409` si el transporte no soporta control.
  - `503` si el transporte falla al publicar.
- No acepta `TOGGLE`. No hace polling. Un timeout deja la orden `unconfirmed` y se refleja en
  `pending_command`.

## Errores y diagnóstico

- El ingreso no responde por HTTP; registra métricas y estado en `api/run/zigbee-ingress-status.json`
  (sin secretos).
- El consumidor registra contadores de recibidos, procesados, descartados, duplicados,
  cuarentena, antigüedad y última entrega.
- Los motivos de descarte son estables y consultables: `unmapped_topic`, `unmapped_entity`,
  `unmapped_value`, `unknown_device`, `kind_mismatch`, `bootstrap`, `stale`, `uncorroborated`,
  `candidate`, `quarantine`.
- Ningún diagnóstico expone credenciales, payload completo de configuración ni claves de red.

## Endurecimiento del canal local (F91)

- `ALMACEN_MOTION_TOKEN` (vacío por defecto): si está configurado, `POST /almacen-api/motion`
  exige `X-Almacen-Motion-Token` y responde `403 motion_forbidden` si falta o no coincide.
- Sin token, solo se admite una petición directa desde `127.0.0.1`/`::1` sin
  `X-Forwarded-For`/`X-Real-IP`; en caso contrario `403 motion_auth_required`. Con reverse proxy
  debe configurarse el token.
- El spool usa directorios `0700` y ficheros `0600`. `--requeue` exige `--yes` y escribe
  `replay.log` con origen, destino, usuario y hash.
- Las credenciales MQTT no se pasan como argumentos ni se escriben en mapas, spool o logs.

## Compatibilidad y rollback

- El contrato F90 sigue válido para el worker legacy; F91 lo sustituye por ingreso con ACK
  posterior a persistencia.
- Desactivar un dispositivo Zigbee es retirar su entrada del mapa y su gateway de salida; no se
  borran auditoría, spool ni topología.
- Restaurar Tuya para un rol no cambia rutas ni cuerpos públicos.
- No se modifica `/live`, SSE, QR, reglas de salida ni el almacén existente salvo los campos
  aditivos indicados.

# Fase 90: Contrato del consumidor MQTT local

## Límite de contrato

Zigbee2MQTT publica en Mosquitto y un worker PHP opcional consume mediante `mosquitto_sub`. No se
publica ruta HTTP. El worker está **desactivado por defecto**; esta fase no instala ni inicia broker,
Zigbee2MQTT, systemd ni hardware. El prefijo/topic del fabricante se configura tras recibir los
equipos; no se codifican topics ni payloads de SNZB.

### Configuración del proceso

| Variable | Default | Regla |
|---|---|---|
| `ZIGBEE_MQTT_ENABLED` | `false` | Solo `true`/`1` habilita el consumo continuo. |
| `ZIGBEE_MQTT_HOST` | `127.0.0.1` | Host del broker local; sin conexión si el worker no está habilitado. |
| `ZIGBEE_MQTT_PORT` | `1883` | Entero 1–65535. |
| `ZIGBEE_MQTT_TOPIC_PREFIX` | `zigbee2mqtt` | Prefijo MQTT suscrito como `<prefix>/#`. |
| `ZIGBEE_MQTT_CLIENT_ID` | `cerraduras-zigbee-consumer` | Identificador de sesión persistente MQTT; una instancia activa por id. |
| `ZIGBEE_MQTT_MAP_FILE` | `config/zigbee2mqtt-devices.json` | Ruta JSON local; debe existir y validar al habilitar. |
| `MOSQUITTO_SUB_BIN` | `mosquitto_sub` | Cliente de línea de comandos Mosquitto >=1.6, validado solo al habilitar. |

El archivo de ejemplo `api/config/zigbee2mqtt-devices.example.json` tiene `devices` vacío y es solo
plantilla. Para habilitar consumo el mapa debe tener al menos un dispositivo; vacío o ausente falla
antes de conectar a MQTT/BD. Una entrada real declara el topic base y el `external_id` ya registrado:

```json
{
  "devices": {
    "zigbee2mqtt/<topic-descubierto>": {
      "external_id": "<external_id-registrado>",
      "entities": {
        "contact": {"sensor": "PROXIMITY", "values": {"true": "CLOSED", "false": "OPEN"}},
        "occupancy": {"sensor": "PRESENCE", "values": {"true": "PRESENT", "false": "ABSENT"}},
        "state": {"sensor": "PROXIMITY", "values": {"ON": "OPEN", "OFF": "CLOSED"}}
      }
    }
  }
}
```

Los valores del ejemplo son ilustrativos y solo son efectivos si se declaran por dispositivo; no
son defaults ni afirman semántica de un modelo. Cada entidad permitida debe declarar `sensor` y
tabla completa `values`; no se aceptan propiedades fuera de `contact`, `occupancy`, `state` ni
valores fuera del dominio (`PROXIMITY`: `OPEN|CLOSED`; `PRESENCE`: `PRESENT|ABSENT`). El parser
acepta valores JSON escalares solamente. `availability` en `<topic-base>/availability` admite
`online|offline` como diagnóstico y nunca genera evento de dominio. JSON inválido, >64 KiB, topic
no mapeado, property/value no mapeado o dispositivo desconocido se descarta sin mutación.

No se configuran credenciales de broker, TLS ni ACL en esta fase; antes de desplegar fuera del host/red de
confianza deben aprobarse junto con la ubicación definitiva del broker. No almacenar credenciales
en el mapa ni pasar datos sensibles como argumentos de proceso.

## Entrada canónica interna prevista

El adaptador solo podrá invocar el punto de entrada existente del dominio con un evento
normalizado equivalente a:

```json
{
  "device_external_id": "<identidad-descubierta>",
  "sensor": "PROXIMITY|PRESENCE",
  "value": "OPEN|CLOSED|PRESENT|ABSENT",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "<hora-de-recepción-ISO-8601-UTC-ms>",
  "source_event_id": "z2m-<sha256-topic-payload-entity-reception-second>",
  "meta": {
    "source": "zigbee2mqtt",
    "topic": "<topic-base>"
  }
}
```

- El mensaje de entrada se normaliza en cero o más eventos; cada entidad mapeada genera a lo sumo
  un evento. Hora de recepción UTC se usa como `occurred_at`, ya que no se presupone timestamp.
- `source_event_id` es SHA-256 determinista sobre topic, payload original, entidad y segundo de
  recepción UTC, prefijado `z2m-` (longitud <128). Reentregas en el mismo segundo colapsan; una
  transición posterior al mismo valor tiene identidad nueva. La huella del dominio sigue siendo
  la defensa contra duplicados dentro del segundo.
- La resolución de `device_external_id` sigue `device → pack → room`; el worker exige que `kind`
  registrado sea compatible con el sensor canónico y descarta el mapeo incompatible.
- `meta` conserva fuente/topic/entidad/valor mapeado, no el payload entero; el evento raw completo
  no se guarda en `presence_events`.
- `IotSessionService` mantiene sus garantías existentes: auditoría de todo evento, dedupe,
  orden temporal y descarte sin reversión de estado.
- API HTTP y worker reutilizan la fábrica de dominio compartida y conservan sus efectos post-commit.
  El worker no agrega clientes/lecturas REST Tuya; los actuadores ya configurados en Tuya siguen
  sujetos al comportamiento existente del servicio durante la coexistencia.
- El único proveedor nuevo es `ZIGBEE2MQTT` en `presence_events.provider` (migración aditiva).
- No existe contrato de polling de Tuya. Los dispositivos no migrados pueden seguir usando su
  ruta Tuya temporal; los migrados reciben eventos MQTT push.
- No cambia la forma de ninguna respuesta/ruta pública (`/live`, SSE, presencia, QR, almacén).

### Interfaz de prueba sin transporte

`php api/bin/zigbee-mqtt-worker.php --stdin --dry-run` consume líneas `topic<TAB>payload`, ejecuta
el mismo parser/mapa y emite solo eventos normalizados a stdout. No abre socket, no conecta PDO,
no requiere `mosquitto_sub` y no llama Tuya. El worker normal sin `--stdin` valida el flag disabled
antes de iniciar dependencias de transporte/BD.

### Reintento de transporte

El proceso vigila la salida de `mosquitto_sub`; al terminar/rechazar conexión espera backoff
determinista `min(2^(fallo-1), 30)` s y vuelve a ejecutarlo. El límite de 30 s evita ciclos rápidos;
fallos de parsing individuales no reinician MQTT. La policy se expone como función pura para tests.
La suscripción usa QoS 1 y sesión persistente (`-c` + client id); una instancia por id. El CLI puede
ACKear antes del commit de dominio: si PDO falla después del ACK, el evento no se puede recuperar de
la cola y requiere reconciliación. No se declara atomicidad entre broker y BD.

## Compatibilidad y rollback

La forma de `/live`, SSE, QR y reglas de salida no cambia en esta fase de software. Cada
migración futura debe poder desactivar solo la fuente Zigbee del dispositivo afectado y restaurar
la fuente Tuya anterior, conservando la evidencia recibida y el vínculo canónico.

## Contrato del paquete de despliegue aislado (F90)

### Límite

`deploy/zigbee/` es un proyecto Compose autónomo para Mosquitto y Zigbee2MQTT. No publica rutas
HTTP de la aplicación, no se integra en `start-all.sh`/`stop-all.sh`, no crea units systemd y no
se ejecuta en `oficina` como parte de esta entrega. Su salida pública es el propio paquete y su
README; no hay endpoint ni comando administrativo nuevo de la API hotelera.

### Variables de entorno

Todas viven en `deploy/zigbee/.env` (ignorado por Git) y se documentan en `.env.example` con
placeholders inválidos. No se admiten valores reales en el repositorio.

| Variable | Obligatoria | Default | Regla |
|---|---|---|---|
| `COMPOSE_PROJECT_NAME` | sí | — | Nombre único; usado por todos los comandos. |
| `MOSQUITTO_IMAGE` | sí | — | Imagen con tag o digest fijo; prohibido `latest`. |
| `Z2M_IMAGE` | sí | — | Imagen con tag o digest fijo; prohibido `latest`. |
| `MQTT_HOST_PORT` | sí | `1883` | Puerto host 1–65535, publicado solo en loopback. |
| `Z2M_UI_HOST_PORT` | sí | `8080` | Puerto host 1–65535, publicado solo en loopback. |
| `MQTT_USERNAME` | sí | — | Usuario MQTT no vacío. |
| `MQTT_PASSWORD` | sí | — | Secreto fuera de Git; el placeholder de ejemplo es inválido. |
| `ZIGBEE_ADAPTER_HOST` | sí | — | Host/IP del adaptador TCP; no se cablea ninguna IP. |
| `ZIGBEE_ADAPTER_PORT` | sí | `6638` | Puerto TCP del adaptador, 1–65535. |
| `MOSQUITTO_UID` / `MOSQUITTO_GID` | sí | `1883` / `1883` | Entero no `0`; inicial a confirmar con la imagen fijada. |
| `Z2M_UID` / `Z2M_GID` | sí | `1000` / `1000` | Entero no `0`; inicial a confirmar con la imagen fijada. |
| `TZ` | no | `UTC` | Zona horaria IANA de los contenedores. |
| `MIN_FREE_DISK_MB` | no | `2048` | Umbral de preflight para el directorio de datos. |
| `MOSQUITTO_CPUS` / `MOSQUITTO_MEM_LIMIT` | no | `1.0` / `256m` | Límites del broker. |
| `Z2M_CPUS` / `Z2M_MEM_LIMIT` | no | `1.0` / `512m` | Límites de Zigbee2MQTT. |

`deploy.sh` aborta si falta una variable obligatoria, si una imagen es `latest`, si el password
sigue siendo el placeholder, si el adaptador es el placeholder o si una plantilla/fichero de
contraseñas no existe. No imprime valores secretos.

### Invariantes del Compose

- `services` contiene exactamente `mosquitto` y `zigbee2mqtt`; el proyecto solo se invoca con
  `-p "$COMPOSE_PROJECT_NAME"`.
- Puertos publicados por defecto: `"127.0.0.1:${MQTT_HOST_PORT}:1883"` y
  `"127.0.0.1:${Z2M_UI_HOST_PORT}:8080"`.
- `restart: unless-stopped`, `cap_drop: [ALL]`, `no-new-privileges`, límites de CPU/memoria/PIDs,
  logs `json-file` con rotación, `read_only: true` y `tmpfs` mínimos.
- `user: "${MOSQUITTO_UID:-1883}:${MOSQUITTO_GID:-1883}"` y
  `user: "${Z2M_UID:-1000}:${Z2M_GID:-1000}"`; nunca `root` ni UID/GID `0`.
- Prohibidos: modo privilegiado, red del host, namespaces PID/red del host y montajes de `/`,
  `/dev`, socket Docker o home completo.
- Los únicos bind mounts son: configuración Mosquitto en solo lectura,
  `./data/mosquitto/data`, y `./data/zigbee2mqtt`.
- Healthchecks propios: Mosquitto responde en su listener; Zigbee2MQTT responde en su UI local.
  No se usan healthchecks que muten datos de dominio.

### Contrato de las plantillas

`mosquitto/mosquitto.conf.example` declara `persistence true`, autenticación obligatoria,
`password_file /run/secrets/mqtt_passwd`, listener interno y `log_dest stdout`.

`zigbee2mqtt/configuration.yaml.example` declara:

```yaml
permit_join: false
mqtt:
  server: mqtt://mosquitto:1883
serial:
  adapter: ember
  port: tcp://${ZIGBEE_ADAPTER_HOST}:${ZIGBEE_ADAPTER_PORT}
  baudrate: 115200
  rtscts: false
frontend:
  port: 8080
  host: 0.0.0.0
```

`host: 0.0.0.0` es solo dentro del contenedor; la publicación en el host sigue siendo loopback.
No se incluyen modelos, entidades ni topics de dispositivos. `permit_join` debe permanecer en
`false` salvo emparejamiento explícito y temporal del operador.

### Contrato de los scripts

Todos usan `set -eu`, resuelven su raíz desde su propio directorio y no dependen del directorio
de trabajo actual. Todos aceptan opcionalmente `--env-file <ruta>` donde aplica y nunca imprimen
valores de secretos. Códigos: `0` éxito, `1` validación/entorno, `2` uso incorrecto.

- `preflight.sh`: solo lectura. Comprueba Docker y Compose v2, espacio libre, puertos host,
  TCP del adaptador, colisión de proyecto, UID/GID numéricos no-root y propietarios esperados de
  `data/`/`passwd`. Falla cerrado; no instala, no reinicia ni modifica propietarios.
- `deploy.sh`: valida `.env`, imágenes, plantillas, contraseñas y UID/GID; ejecuta preflight;
  como root crea/ajusta directorios 700 con owner configurado y `passwd` `0400`; sin root valida
  que ya lo sean o aborta. Copia plantillas solo si faltan y renderiza la configuración inicial
  de Zigbee sin sobrescribirla; lanza únicamente `docker compose -p <proyecto> up -d`. No imprime
  secretos.
- `verify.sh`: consulta estado/salud, listeners, hace una publicación/suscripción MQTT temporal
  en un topic de verificación con QoS 1 y revisa logs recientes contra el secreto. No modifica el
  sistema ni reinicia servicios.
- `backup.sh [--output-dir DIR]`: crea `zigbee-backup-<UTC>.tar.gz` y `.sha256` con permisos
  restrictivos; incluye `data/zigbee2mqtt` y la configuración Mosquitto. No imprime contenido.
- `restore.sh <archivo.tar.gz> <destino-nuevo>`: valida hash si existe, rechaza rutas absolutas o
  `..`, exige confirmación explícita y extrae solo en un destino nuevo. No toca datos vivos ni
  ejecuta `chown`; advierte de reajustar los propietarios de `data/` a los UID/GID configurados.
- `rollback.sh [--yes]`: ejecuta el `down` del proyecto Compose y conserva volúmenes/datos. La
  eliminación de datos queda fuera del comportamiento por defecto.

### Formato de backup

El archivo contiene rutas relativas (`data/zigbee2mqtt/...`, `data/mosquitto/config/...`) y
puede incluir `secret.yaml`, `database.db`, `configuration.yaml`, `coordinator_backup.json` y el
fichero de contraseñas. Por ello el directorio `backups/` y los archivos `*.tar.gz`/`*.sha256`
están ignorados por Git. El hash se calcula sobre el archivo comprimido; el restore verifica el
hash cuando el `.sha256` acompañante existe.

## Entidades MQTT observadas en el banco (F90, 2026-10-26)

Este bloque es **evidencia de lo observado**, no el mapping definitivo del worker. La integración
en el dominio sigue pendiente y no se ha añadido ninguna ruta HTTP nueva.

| Dispositivo | Topic de estado | Entidades y semántica observada |
|---|---|---|
| `puerta-oficina` | `zigbee2mqtt/puerta-oficina` | `contact=false` cerrado, `contact=true` abierto; `tamper` tapa; `battery`, `battery_low`, `voltage`, `linkquality`, `update` |
| `presencia-oficina` | `zigbee2mqtt/presencia-oficina` | `presence` booleano; `illuminance` lx; `target_distance` m (0 en todas las muestras); `radar_sensitivity`, `minimum_range`, `maximum_range`, `detection_delay`, `fading_time`, `linkquality` |
| `luz-oficina` | `zigbee2mqtt/luz-oficina` | `state` `ON`/`OFF`; `power_on_behavior` `off|on|toggle|previous`; `linkquality`, `update` |

Topics de comando/consulta:

- Relé: `zigbee2mqtt/luz-oficina/set` con `{"state":"ON"}` o `{"state":"OFF"}`. La respuesta de
  estado llega por el topic de estado; un `PUBACK` no prueba cambio físico.
- Sensores: `zigbee2mqtt/<friendly_name>/get` para atributos que lo admitan; no se asume que
  `contact` o `presence` sean consultables (la ficha Z2M indica que no lo son).
- Disponibilidad: `zigbee2mqtt/<friendly_name>/availability` (`online`/`offline`), diagnóstico;
  no equivale a ausencia física.
- Emparejamiento: `zigbee2mqtt/bridge/request/permit_join` con `{"time":254}` para abrir y
  `{"time":0}` para cerrar; renombrado con `zigbee2mqtt/bridge/request/device/rename`.

El contrato de integración definitivo (mapping a `PROXIMITY`/`PRESENCE`/`SWITCH`, deduplicación,
orden y entrega al `IotSessionService`) se aprobará tras la caracterización y no se deduce de
esta tabla.

# Fase 1: Robustez firmware ESP32 QR Reader

## Endpoints usados por el ESP32

Estos contratos ya existen en la API. Se documentan aquí solo para referencia.

### 1. Validación QR
```
POST /api/v1/qr/validate
Header:  X-API-Key: <API_KEY>
Header:  Content-Type: application/json
Body:    {"qr_text":"<token>","device_id":"<chipId>"}
Response 200: {"allow":true,"stay_id":<int>,"room_id":<int>,"action":"open"}
Response 403: {"error":{"code":"qr_invalid_signature|qr_expired|...","message":"..."}}
```

### 2. Health check
```
GET /api/v1/health
Response 200: {"status":"ok"}
```

#### 2.1 Deep health check
```
GET /api/v1/health/deep
Response 200: {
  "status": "healthy|degraded",
  "time": "<iso8601-utc-ms>",
  "checks": {
    "database":      {"status":"ok|error", ...},
    "outbox_failed": {"status":"ok|warning","count":<int>,"note":"<string|null>"},
    "outbox_dead":   {"status":"ok|warning","count":<int>,"note":"<string|null>"},
    "workers":       {"<nombre>":"running|stopped"},
    "ws_vb6":        "reachable|unreachable",
    "battery":       {"status":"ok|warning|error", ...},
    "circuit_breaker": { ... }
  }
}
```

- `outbox_failed`: items `FAILED` con más de 1 h sin resolverse (reintentables). Si `count > 0`,
  `status='warning'` y el chequeo **degrada** el servicio (`overall.status='degraded'`).
- `outbox_dead` (N6 / RF-60): items en la cola muerta (`status='DEAD'`, venenos 4xx que nunca se
  aceptarán). `status='ok'` si `count == 0`, `'warning'` si `count > 0`. Es **informativo**: no
  altera `allOk` y por tanto **no degrada** `overall.status`. El `note` indica
  `"<N> mensajes en cola muerta; reintentar desde el panel"`.
- El endpoint siempre responde HTTP 200; la salud se expresa en el campo `status`.

### 2.2 Reintento manual de un item de outbox
```
POST /admin/outbox/{id}/retry
Response 200: {"retried":true}
Response 404: {"error":{"code":"not_found","message":"Outbox item not found"}}
```

- Acepta cualquier item (`PENDING`, `FAILED` o `DEAD`): reinicia `status='PENDING'`, `attempts=0`,
  `last_error=NULL`, `next_attempt_at=now`. Es la vía de recuperación de la cola muerta.

### 3. Device heartbeat
```
POST /dashboard-api/device-heartbeat
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>","sub_kinds":["RPI","SCANNER","LOCK"]}
Response 200: {"ok":true,"has_pending_commands":false}
```

### 4. Blink light (solo en WiFi nueva)
```
POST /dashboard-api/blink-light
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>"}
Response 200: {"ok":true}
```

### 5. Identify button
```
POST /api/v1/devices/identify
Header:  X-API-Key: <API_KEY>
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>","state":true|false}
Response 200: {"ok":true}
```

### 6. Pending commands (F33)
```
GET /dashboard-api/pending-command?external_id=<chipId>
Response 200: {"id":<int>,"command":"check",...}
```

### 7. Command result (F33)
```
POST /dashboard-api/command-result
Header:  Content-Type: application/json
Body:    {"command_id":<int>,"external_id":"<chipId>","results":{"RPI":true,"SCANNER":true|false,"LOCK":true|false}}
Response 200: {"ok":true}
```

## Contratos internos del firmware

### Variables de configuración (sin cambios)
- `API_BASE_URL` = `"http://92.113.151.136:8080"`
- `API_KEY` = `"<API_KEY>"`
- `RELAY_PIN` = 16, `OPEN_DURATION_MS` = 3000
- `LED_PIN` = 2, `LED_ON_MS` = 4500
- `IDENTIFY_PIN` = 4
- Heartbeat cada 30000ms

### Variables globales nuevas (no expuestas externamente)
| Variable | Tipo | Default |
|----------|------|---------|
| `relayOffAt` | `unsigned long` | `0` |
| `relayPulsing` | `bool` | `false` |
| `ledOffAt` | `unsigned long` | `0` |
| `wifiDownSince` | `unsigned long` | `0` |

### Watchdog
- Timeout: 60 segundos
- Librería: `esp_task_wdt.h` (incluida en ESP32 Arduino core)
- Configuración inicial en `setup()`. La firma de `esp_task_wdt_init()` cambió entre cores:
  - Core ≥3 (IDF 5.x): `esp_task_wdt_config_t{timeout_ms=60000, idle_core_mask=0, trigger_panic=true}` → `esp_task_wdt_init(&cfg)` (timeout 60s, reinicio automático al expirar).
  - Core 2.x legado (IDF 4.x): `esp_task_wdt_init(60, true)`.
  - El sketch usa un `#if ESP_ARDUINO_VERSION_MAJOR >= 3` para cubrir ambos.
- `esp_task_wdt_reset()` — llamado al inicio de cada `loop()`

---

# Fase 35: Detección de anomalías en el flujo de sensores

## 1. Tipos de anomalía (enum)

| Código | Nombre | Severidad | Disparador |
|--------|--------|-----------|------------|
| `A1` | `presence_without_door_open` | `HIGH` | PRESENCE=PRESENT sin PROXIMITY=OPEN previo |
| `A2` | `presence_without_stay` | `HIGH` | PRESENCE=PRESENT en room sin stay activo |
| `A3` | `door_open_without_qr` | `CRITICAL` | PROXIMITY=OPEN sin QR validado ni stay |
| `A4` | `presence_without_door_activity` | `HIGH` | PRESENCE prolongada sin eventos de puerta |
| `A5` | `exited_without_door_open` | `MEDIUM` | stay → EXITED sin PROXIMITY=OPEN de salida |
| `A6` | `presence_after_exit` | `HIGH` | PRESENCE tras stay EXITED |
| `A7` | `door_open_without_presence` | `MEDIUM` | door OPEN + absence sostenida >120s |
| `A8` | `sensor_flapping` | `LOW` | ≥5 transiciones del mismo sensor en 30s |

## 2. Estados de anomalía

| Estado | Significado | Transiciones válidas |
|--------|-------------|---------------------|
| `OPEN` | Detectada, no revisada | → `ACKNOWLEDGED`, → `DISMISSED` (auto) |
| `ACKNOWLEDGED` | Revisada por un operador | → `DISMISSED` (auto) |
| `DISMISSED` | Cerrada (condición resuelta o reconocida y resuelta) | terminal |

## 3. API endpoints

### 3.1 Listar anomalías

```
GET /api/v1/anomalies
Header: X-API-Key: <ADMIN-CLI>
Query params:
  room_id     (int, optional)    — filtrar por habitación
  anomaly_type (string, optional) — filtrar por tipo (A1..A8)
  severity    (string, optional) — LOW, MEDIUM, HIGH, CRITICAL
  status      (string, optional) — OPEN, ACKNOWLEDGED, DISMISSED (default: OPEN)
  limit       (int, default 50)
  offset      (int, default 0)

Response 200:
{
    "data": [
        {
            "id": 42,
            "room_id": 3,
            "room_code": "101",
            "stay_id": 15,
            "anomaly_type": "A1",
            "severity": "HIGH",
            "status": "OPEN",
            "context_data": {
                "door_state": "CLOSED",
                "presence_state": "PRESENT",
                "stay_status": "OCCUPIED",
                "first_entry_at": "2026-07-25T10:00:00.000Z",
                "last_open_at": null
            },
            "detected_at": "2026-07-25T10:30:00.000Z",
            "acknowledged_at": null,
            "acknowledged_by": null,
            "dismissed_at": null,
            "dismissed_by": null
        }
    ],
    "meta": {
        "total": 1,
        "limit": 50,
        "offset": 0
    }
}
```

### 3.2 Reconocer anomalía

```
POST /api/v1/anomalies/{id}/acknowledge
Header: X-API-Key: <ADMIN-CLI>
Body: (opcional) {"actor": "operador@hotel.com"}

Response 200:
{
    "ok": true,
    "anomaly": { ... }  // anomalía con status=ACKNOWLEDGED
}

Response 404:
{"error":{"code":"anomaly_not_found","message":"Anomaly not found"}}

Response 409:
{"error":{"code":"anomaly_not_open","message":"Anomaly is not in OPEN status"}}
```

### 3.3 Anomalías en RoomLive

El endpoint existente `GET /api/v1/rooms/{id}/live` incluye anomalías activas. Ver §6 del design.

### 3.4 Dismiss automático

No tiene endpoint público. El worker `anomaly-scanner.php` evalúa periódicamente y transiciona `OPEN → DISMISSED` cuando la condición deja de cumplirse.

## 4. Contratos internos

### 4.1 `AnomalyDetector` (interfaz PHP)

```php
interface AnomalyDetector {
    /**
     * @return AnomalyResult|null — null si no se detecta anomalía
     */
    public function detect(
        IotSession $session,
        PresenceEvent $trigger,
        ?Stay $stay
    ): ?AnomalyResult;
}
```

### 4.2 `AnomalyResult` (DTO)

```php
class AnomalyResult {
    public function __construct(
        public readonly string $type,        // 'A1'..'A8'
        public readonly string $severity,    // 'LOW','MEDIUM','HIGH','CRITICAL'
        public readonly array  $contextData, // snapshot del estado IoT
    ) {}
}
```

### 4.3 `AnomalyService` (interfaz)

```php
interface AnomalyServiceInterface {
    /** Evalúa y persiste anomalías disparadas por un evento de sensor */
    public function detectAndPersist(
        IotSession $session,
        PresenceEvent $trigger,
        ?Stay $stay
    ): array; // retorna Anomaly[] creadas

    /** Marca anomalía como reconocida por un operador */
    public function acknowledge(int $anomalyId, string $actor): void;

    /** Cierra automáticamente anomalías cuya condición ya no se cumple */
    public function autoResolve(int $roomId): void;

    /** Lista anomalías con filtros */
    public function findAll(array $filters): array;
}
```

### 4.4 Umbrales configurables

| Parámetro | Default | Descripción |
|-----------|---------|-------------|
| `A3_QR_WINDOW_SECONDS` | 30 | Ventana hacia atrás para buscar QR validado |
| `A4_ABSENCE_OF_DOOR_HOURS` | 2 | Horas sin evento PROXIMITY para A4 |
| `A5_EXIT_DOOR_GAP_HOURS` | 2 | Antigüedad máxima de last_open_at para considerar salida normal |
| `A7_MAX_OPEN_ABSENT_SECONDS` | 120 | Tiempo máximo de puerta abierta sin presencia |
| `A8_FLAPPING_THRESHOLD` | 5 | Número de transiciones para considerar flapping |
| `A8_FLAPPING_WINDOW_SECONDS` | 30 | Ventana de tiempo para contar transiciones |

---

# Fase 36: Monitoreo de batería del sensor de puerta MC400D

## 1. Nuevo endpoint: Refresco de batería bajo demanda

### 1.1 POST /dashboard-api/battery-refresh

```
POST /dashboard-api/battery-refresh
Content-Type: application/json
Body:    {"device_id": <int>}

Response 200:
{
  "ok": true,
  "device_id": 5,
  "kind": "PROXIMITY",
  "battery_pct": 87,
  "state": "normal"
}

Response 400: {"error": "device_id required"}
Response 404: {"error": "Device not found"}
Response 502: {"ok":false, "error": "Tuya API error: ..."}
```

**Estados de batería (`state`)**:

| Valor | Condición |
|-------|-----------|
| `"normal"` | `battery_pct > 20` |
| `"low"` | `10 < battery_pct <= 20` |
| `"critical"` | `battery_pct <= 10` |
| `"unknown"` | `battery_pct IS NULL` |

**Comportamiento**:
1. Busca el dispositivo por `device_id`
2. Llama a Tuya API: `GET /v1.0/iot-03/devices/{external_id}/status`
3. Extrae DP `battery_percentage` de la respuesta
4. Persiste en `devices.battery_pct`
5. Retorna el valor y estado clasificado

## 2. Endpoints modificados

### 2.1 GET /dashboard-api/device-status?room_id=N

**Nuevo campo en cada dispositivo**:
```json
{
  "devices": [
    {
      "id": 3,
      "kind": "PROXIMITY",
      "external_id": "bf4c7e7d2cef28cea2nkwk",
      "label": "Sensor Puerta",
      "last_seen_at": "2026-07-28 12:00:00.000",
      "online": true,
      "battery_pct": 87,
      "meta": {...}
    }
  ]
}
```

### 2.2 GET /dashboard-api/pack-detail?pack_id=N

**Mismo cambio**: campo `battery_pct` añadido a cada dispositivo.

### 2.3 GET /api/v1/rooms/{id}/live

**Nuevo campo en la respuesta**:
```json
{
  "room_id": 1,
  ...
  "battery": {
    "device_id": 3,
    "kind": "PROXIMITY",
    "label": "Sensor Puerta",
    "pct": 87,
    "state": "normal"
  }
}
```

El campo `battery` solo se incluye si la habitación tiene un dispositivo `PROXIMITY` en su pack asignado. Si no hay dispositivo o no tiene pack, el campo es `null`.

---

# Fase 37: Vista de anomalías con filtro de estado

## 1. API — endpoint modificado

### 1.1 GET /api/v1/anomalies — nuevo valor de status

El query param `status` ahora acepta un valor adicional:

| Valor | Comportamiento |
|-------|---------------|
| `OPEN` | Solo anomalías pendientes (default) |
| `ACKNOWLEDGED` | Solo anomalías reconocidas |
| `DISMISSED` | Solo anomalías descartadas |
| `ALL` | Todas las anomalías, sin filtro de estado |
| (no enviado) | Igual que `OPEN` (retrocompatibilidad) |

El resto de parámetros (`room_id`, `anomaly_type`, `severity`, `limit`, `offset`) no cambian.

## 2. Repositorio — nuevo método

### 2.1 `AnomalyRepositoryInterface::findResolvableForRoom()`

```php
/**
 * Find all resolvable (OPEN + ACKNOWLEDGED) anomalies for a room.
 * Used by anomaly-scanner worker to auto-dismiss anomalies whose
 * triggering condition has cleared.
 *
 * @return list<Anomaly>
 */
public function findResolvableForRoom(int $roomId): array;
```

## 3. Frontend — contrato visual

### 3.1 Badges de estado

| Estado | Clase CSS | Color |
|--------|-----------|-------|
| OPEN / Pendiente | `status-open` | Rojo (#ff5252) |
| ACKNOWLEDGED / Reconocida | `status-acked` | Naranja (#ff9100) |
| DISMISSED / Descartada | `status-dismissed` | Verde (#69f0ae) |

### 3.2 Columna de acción

- **OPEN**: botón "✓ Reconocer" que llama a `POST /api/v1/anomalies/{id}/acknowledge`
- **ACKNOWLEDGED**: texto "por {acknowledged_by} · {acknowledged_at}"
- **DISMISSED**: texto "por {dismissed_by} · {dismissed_at}"


---
# Fase 38: Workers — Trabajadores del hotel con QR maestro

## 1. Workers CRUD

### 1.1 Listar trabajadores
```
GET /api/v1/workers?role_id=1&active=true
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 1,
      "name": "María García",
      "role": {"id": 1, "name": "Limpieza"},
      "active": true,
      "current_room": null,
      "last_access_at": "2026-08-05 10:30:00.000",
      "sessions_today": 5,
      "created_at": "2026-01-15 08:00:00.000"
    }
  ],
  "meta": {"total": 1}
}
```

### 1.2 Crear trabajador
```
POST /api/v1/workers
Header: X-API-Key: <ADMIN-CLI>
Body:
{
  "name": "María García",
  "role_id": 1,
  "notes": "Turno mañana"
}
Response 201:
{
  "data": {
    "id": 1,
    "name": "María García",
    "role": {"id": 1, "name": "Limpieza"},
    "active": true,
    "qr_token": "eyJhbGciOi...worker_jwt...",   <-- solo aquí
    "notes": "Turno mañana",
    "created_at": "2026-08-05 10:00:00.000"
  }
}
Response 422 (validación): {"error": {"code": "validation_error", "message": "..."}}
```

### 1.3 Ver trabajador
```
GET /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "id": 1,
    "name": "María García",
    "role": {"id": 1, "name": "Limpieza"},
    "active": true,
    "current_room": {"id": 3, "code": "H-103"},
    "notes": "Turno mañana",
    "created_at": "...",
    "updated_at": "..."
  }
}
```

### 1.4 Editar trabajador
```
PATCH /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Body: {"name": "María G.", "role_id": 2, "notes": "..."}
Response 200: {"data": {...}}
```

### 1.5 Desactivar trabajador
```
DELETE /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {"id": 1, "active": false, "qr_revoked": true}}
Response 404: {"error": {"code": "not_found", "message": "Worker not found"}}
```

### 1.6 Regenerar QR
```
POST /api/v1/workers/1/qr
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "id": 1,
    "qr_token": "eyJhbGciOi...new_worker_jwt...",
    "message": "QR regenerado. El token anterior ha sido revocado."
  }
}
```

### 1.7 Sesiones del trabajador
```
GET /api/v1/workers/1/sessions?from=2026-08-01&to=2026-08-05&room_id=3&limit=50
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 42,
      "room": {"id": 3, "code": "H-103"},
      "entered_at": "2026-08-05 09:15:00.000",
      "exited_at": "2026-08-05 10:05:00.000",
      "duration_minutes": 50,
      "exit_kind": "DOOR_EVENT"
    }
  ],
  "meta": {"total": 1}
}
```

### 1.8 Workers dentro ahora
```
GET /api/v1/workers/inside
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "worker": {"id": 1, "name": "María García", "role": "Limpieza"},
      "room": {"id": 3, "code": "H-103"},
      "entered_at": "2026-08-05 11:30:00.000",
      "duration_minutes": 15
    }
  ]
}
```

## 2. Validación QR worker

### 2.1 Validar QR y abrir puerta
```
POST /api/v1/workers/qr/validate
Header: X-API-Key: <SCANNER-KEY>
Body:
{
  "token": "eyJhbGciOi...worker_jwt...",
  "room_id": 3,
  "device_id": "ESP32-SCAN-A001"
}
Response 200:
{
  "ok": true,
  "worker": {"id": 1, "name": "María García"},
  "worker_session_id": 42,
  "action": "open"
}
Response 403 (qr_revoked):
{
  "error": {"code": "qr_revoked", "message": "Worker QR no longer valid"}
}
Response 403 (access_denied):
{
  "error": {"code": "access_denied", "message": "Worker role cannot access this room type"}
}
Response 409 (already_inside):
{
  "error": {"code": "already_inside", "message": "Worker already has an active session in this room"}
}
```

## 3. Worker Roles CRUD

### 3.1 Listar roles
```
GET /api/v1/worker-roles
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 1,
      "name": "Limpieza",
      "description": "Personal de limpieza de habitaciones",
      "room_types": [{"id": 1, "code": "ESTANDAR"}, {"id": 2, "code": "SUITE"}],
      "workers_count": 3,
      "created_at": "..."
    }
  ]
}
```

### 3.2 Crear rol
```
POST /api/v1/worker-roles
Header: X-API-Key: <ADMIN-CLI>
Body:
{
  "name": "Limpieza",
  "description": "Personal de limpieza",
  "room_type_ids": [1, 2]
}
Response 201: {"data": {"id": 1, ...}}
Response 422: {"error": {"code": "validation_error", "message": "room_type_ids must be an array"}}
```

### 3.3 Ver rol
```
GET /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {...}}
```

### 3.4 Editar rol
```
PATCH /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Body: {"name": "Limpieza General", "room_type_ids": [1, 2, 3]}
Response 200: {"data": {...}}
```

### 3.5 Eliminar rol
```
DELETE /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {"id": 1, "deleted": true}}
Response 409: {"error": {"code": "role_in_use", "message": "Cannot delete: N workers assigned"}}
```

## 4. Ocupación en tiempo real

### 4.1 Ocupantes de habitación
```
GET /api/v1/rooms/3/occupants
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "room": {"id": 3, "code": "H-103"},
    "occupants": [
      {"type": "guest", "id": 101, "name": "Juan Pérez", "entered_at": "...", "duration_minutes": 45},
      {"type": "worker", "id": 42, "name": "María García", "role": "Limpieza", "entered_at": "...", "duration_minutes": 15}
    ]
  }
}
```

## 5. Access events — nuevo kind

### 5.1 WORKER_EXIT
```
{
  "kind": "WORKER_EXIT",
  "room_id": 3,
  "worker_session_id": 42,
  "result": "OK",
  "provider": "TUYA",
  "meta_json": {"exit_kind": "EXIT_RULE", "worker_id": 1}
}
```

## 6. Frontend — contratos visuales

### 6.1 Worker badge en dashboard

Estado | Clase CSS | Color
--- | --- | ---
Activo | `worker-active` | Verde (#69f0ae)
Inactivo | `worker-inactive` | Gris (#9e9e9e)
Dentro de habitación | `worker-inside` | Azul (#448aff)
Alerta activa | `worker-alert` | Rojo (#ff5252)

### 6.2 Componentes panel

- **WorkerRow**: nombre, rol badge, status badge, última acción, ubicación actual, acciones (editar, desactivar, regenerar QR)
- **WorkerDetail**: tabs: Historial | Métricas | Alertas
- **RoleForm**: nombre, descripción, checklist de room_types con toggle
- **WorkerQRModal**: modal con QR token (solo en creación/regeneración), botón copiar
- **WorkerAlertsBadge**: badge numérico en navbar con dropdown de alertas activas

---

# Fase 39: Identificación de fábrica integrada en ESP32 productivo

## 1. Registro de fábrica

### 1.1 Anunciar ESP32

```text
POST /api/v1/factory-devices/announce
Header: X-API-Key: <FACTORY_DEVICE_KEY>
Header: Content-Type: application/json
Body: { "chip_id": "a1b2c3d4e5f6" }
```

El `chip_id` es exactamente la representación lowercase, sin separadores, de los
6 bytes de `ESP.getEfuseMac()` (12 caracteres hexadecimales). La operación es
idempotente por `chip_id`.

Primera aceptación:

```json
{
  "data": {
    "id": 12,
    "chip_id": "a1b2c3d4e5f6",
    "status": "PENDING",
    "first_announced_at": "2026-08-26 10:00:00.000",
    "last_announced_at": "2026-08-26 10:00:00.000",
    "claimed_at": null,
    "claimed_by": null,
    "device_id": null
  },
  "created": true
}
```

La primera aceptación devuelve `201`. Un reintento o anuncio repetido devuelve
`200`, `created: false` y el registro existente. Si ya está `CLAIMED`, conserva
`status`, `claimed_at` y `claimed_by`; nunca se rebaja ni se duplica.

Errores: `400` para `chip_id` ausente o inválido y `401/403` para autenticación
o autorización inválida.

### 1.2 Listar pendientes para el panel

```text
GET /api/v1/factory-devices?status=PENDING
Header: X-API-Key: <ADMIN-CLI>

Response 200:
{
  "data": [
    {
      "id": 12,
      "chip_id": "a1b2c3d4e5f6",
      "status": "PENDING",
      "first_announced_at": "2026-08-26 10:00:00.000",
      "last_announced_at": "2026-08-26 10:00:00.000",
      "device_id": null
    }
  ]
}
```

El filtro acepta `PENDING`, `CLAIMED` o `ALL`; el panel usa `PENDING` para la
cola de equipos por reclamar.

### 1.3 Reclamar equipo

```text
POST /api/v1/factory-devices/12/claim
Header: X-API-Key: <ADMIN-CLI>
Header: Content-Type: application/json
Body: {}

Response 200:
{
  "data": {
    "id": 12,
    "chip_id": "a1b2c3d4e5f6",
    "status": "CLAIMED",
    "claimed_at": "2026-08-26 10:05:00.000",
    "claimed_by": "<operator-id>",
    "device_id": 34
  }
}
```

El actor se obtiene de la identidad autenticada del panel. Repetir el claim
sobre un registro `CLAIMED` devuelve `200` con el estado persistente y no cambia
el actor ni la fecha. El primer claim crea o vincula, en la misma transacción,
un `devices.kind=RPI` con `external_id=chip_id`, `pack_id=null` y `room_id=null`,
y guarda su id en `factory_devices.device_id`. Un identificador inexistente
devuelve `404`.

## 2. Contrato firmware integrado

- El único sketch F39 es `docs/esp32-qr-reader/scanner-relay-prod.ino`; no hay
  contrato para `factory-identification.ino` ni otro firmware aislado.
- `chip_id` son los 6 bytes de `ESP.getEfuseMac()`, serializados como 12
  caracteres hexadecimales lowercase sin separadores.
- WiFiManager/NVS conservan su contrato productivo actual. Al detectar WiFi,
  el scheduler integrado anuncia automáticamente sin requerir GPIO4, QR,
  habitación o acción humana.
- Mientras `status=PENDING`, programa reintentos periódicos acotados. Ante
  timeout/error, programa el siguiente intento y continúa el loop; no bloquea
  QR, USB, relé, GPIO4, watchdog, heartbeat ni command queue.
- Ante `status=CLAIMED`, deshabilita anuncios solo en RAM hasta el final de ese
  arranque. No persiste `factory_claimed` ni otro estado autoritativo en NVS.
  En el siguiente boot, reflasheo o NVS wipe vuelve a anunciar para consultar
  el backend, que decide el estado.
- F39 no altera el comportamiento de QR, relé, GPIO4, heartbeat, locks,
  sensores, sesiones, habitaciones o estancias.

## 3. Estados persistentes

| Estado | Entrada | Anuncio posterior | Acción válida |
|--------|---------|-------------------|---------------|
| `PENDING` | primer anuncio | permanece `PENDING`; firmware reintenta durante el boot | claim manual |
| `CLAIMED` | claim manual | permanece `CLAIMED`; firmware detiene anuncio solo durante ese boot | claim idempotente, sin cambio |

---

# Fase 40: Credenciales individuales ESP32

## Correcciones de provisioning y claim

El claim es indivisible: crea o vincula exactamente un `RPI` por `external_id=chip_id` y exactamente un `api_client` por `device_id`; ningún cliente puede quedar huérfano. Después de eliminar `factory_devices`, repetir el claim devuelve `200` con `CLAIMED` reconstruido desde RPI/auditoría, sin cambiar actor/fecha ni crear recursos.

Cada build nuevo compara `build_marker = ESP.getSketchMD5() + "-" + __DATE__ + "-" + __TIME__`. Si cambia, elimina solo `ssid`, `pass`, `last_ssid` y `build_marker` de `Preferences("cerraduras")`, guarda el nuevo marcador y reinicia. Nunca usa `Preferences::clear()` ni modifica `Preferences("device-cred")`.

## Anuncio

```text
POST /api/v1/factory-devices/announce
HTTPS obligatorio
Content-Type: application/json
Body: { "chip_id": "a1b2c3d4e5f6", "factory_key": "<clave generada por placa>" }
```

Responde solo metadatos (`chip_id`, `status`, fechas, `device_id`); nunca la
clave ni su hash. `201` es alta, `200` reintento, `400` formato inválido y
`401/403` credencial o transporte inválido.

## Claim

```text
POST /api/v1/factory-devices/{id}/claim
CRM/sesión administrativa o cliente con scope `factory:claim`
Body: { "label": "opcional", "pack_id": 12 }
```

El servidor obtiene el hash de enrollment del registro anunciado. La respuesta
solo contiene metadatos y nunca contiene `factory_key` ni su hash. El claim es
idempotente: registro inexistente `404`, registro sin hash `409
enrollment_required`, binding incompatible `409 device_client_conflict` y
datos inválidos `422`.

## 3. Claim consumido y anuncio posterior

Tras un claim exitoso, la fila `factory_devices` se elimina en la misma
transacción, después de crear/vincular el RPI, vincular su cliente API y escribir
la auditoría. `audit_log`, el RPI y el cliente API permanecen. Un anuncio
posterior responde `200`, `created: false` y `data.status: "CLAIMED"` con
`device_id`; una credencial distinta responde `403` sin recrear `PENDING`.

## Binding

Un `api_client` bound solo puede operar sobre su único RPI. La incompatibilidad
devuelve `403` con código `device_mismatch`. Clientes legacy sin binding siguen
autorizándose por scope hasta su migración.

El registro de auditoría del claim incluye `chip_id`, `status_before`,
`status_after`, `actor` y `created_at`.

## CR — Calibración de sensor de presencia (RF-41)

### `GET /dashboard-api/presence-calibrate/status?room_id=N` (LAN dashboard, sin auth)
- `400` si falta `room_id`. `404` si la habitación no tiene sensor de presencia
  (cuerpo `{error}`). `502` si la API Tuya falla o hay backoff de cuota
  (cuerpo incluye `error` y `device`).
- Respuesta `200`:
  ```json
  {
    "room_id": 1,
    "device": { "id": 5, "external_id": "bf98d27d…", "label": "...", "online": true },
    "far_detection": 300,          // cm
    "sensitivity": 9,              // 0-9
    "presence_state": "presence",  // 'presence' | 'none' | null
    "target_dis_closest": 120,
    "mode": "ON",                  // 'ON' | 'OFF' (OFF ⇔ far_detection <= 1)
    "effective_presence": "PRESENT", // 'PRESENT' | 'ABSENT' (radio<=1 ⇒ 'ABSENT')
    "saved": { "far_detection": 300, "sensitivity": 9, "calibrated_at": "…Z", "source": "dashboard-calib" }
  }
  ```

### `POST /dashboard-api/presence-calibrate/set`
- Body: `{ "room_id": 1, "far_detection": 250, "sensitivity": 9 }` (uno o ambos campos).
- `400` si falta `room_id`, ambos campos vacíos o fuera de rango
  (`far_detection` 0–1000, `sensitivity` 0–9). `404` sin sensor. `502` Tuya falla.
- `200`: `{ "ok": true, "saved": {…snapshot persistido…}, "elapsed_ms": … }`.
- Efecto: escribe los DP `far_detection`/`sensitivity` en el dispositivo Tuya y
  persiste el snapshot en `devices.meta_json.calibration` de la habitación.

---

# Fase 41 — Contratos: Robustez del pipeline de sensores y coreografía

## 0. Alcance y trazabilidad

Este apartado formaliza **solo los cambios de contrato observables externamente**
(esquema de BD, endpoints HTTP/SSE y semántica de deduplicación) introducidos por la Fase 41.
La refactorización de atomicidad (lock de fila, `SELECT … FOR UPDATE`) es **interna** y no
cambia la forma externa de ningún endpoint.

| RF | Contrato afectado | Sección |
|----|-------------------|---------|
| RF-43 | (interno) punto único de escritura; sin cambio de forma HTTP | §7 |
| RF-44 | Migración `0108`; semántica `applied`/`discard_reason` | §1, §2 |
| RF-46 / RF-47 | `GET /api/v1/rooms/{id}/live` (campos nuevos y semántica de `exit_deadline`) | §3 |
| RF-49 | `GET /dashboard-api/event-stream` (evento `ping`) | §4 |
| RF-48 | `GET /dashboard-api/system-status` (esquema nuevo) | §5 |
| RF-47 | `POST /dashboard-api/rooms/reset` (limpieza de marcas) | §6 |

---

## 1. Migración `0108_sensor_event_ordering.sql`

Archivo nuevo: `api/migrations/0108_sensor_event_ordering.sql` (siguiente libre tras `0107`).
Aditiva y nullable; segura de aplicar en caliente sobre producción.

### 1.1 DDL exacto

```sql
-- 0108_sensor_event_ordering.sql — Orden temporal, idempotencia y consolidación de entrada
-- Trazabilidad: RF-43, RF-44, RF-46, RF-47.

ALTER TABLE iot_sessions
  ADD COLUMN last_door_event_at     DATETIME(3) NULL DEFAULT NULL AFTER last_absent_since,
  ADD COLUMN last_presence_event_at DATETIME(3) NULL DEFAULT NULL AFTER last_door_event_at,
  ADD COLUMN last_door_value        VARCHAR(8)  NULL DEFAULT NULL AFTER last_presence_event_at,
  ADD COLUMN last_presence_value    VARCHAR(8)  NULL DEFAULT NULL AFTER last_door_value;

ALTER TABLE presence_events
  ADD COLUMN event_fingerprint CHAR(40)    NULL DEFAULT NULL AFTER source_event_id,
  ADD COLUMN applied           TINYINT(1)  NULL DEFAULT NULL AFTER event_fingerprint,
  ADD COLUMN discard_reason    VARCHAR(16) NULL DEFAULT NULL AFTER applied,
  ADD UNIQUE KEY uq_presence_fingerprint (event_fingerprint),
  ADD KEY idx_presence_room_occurred (room_id, occurred_at);

ALTER TABLE stays
  ADD COLUMN entry_confirmed_at DATETIME(3) NULL DEFAULT NULL AFTER first_entry_at;
```

### 1.2 Semántica de las columnas nuevas

**`iot_sessions`** (marcas de orden temporal por sensor):

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `last_door_event_at` | `DATETIME(3)` | sí | `occurred_at` del último evento de puerta **aplicado**. |
| `last_presence_event_at` | `DATETIME(3)` | sí | `occurred_at` del último evento de presencia **aplicado**. |
| `last_door_value` | `VARCHAR(8)` | sí | Último valor de puerta aplicado: `OPEN` \| `CLOSED`. |
| `last_presence_value` | `VARCHAR(8)` | sí | Último valor de presencia aplicado: `PRESENT` \| `ABSENT`. |

**`presence_events`** (auditoría de aplicación y deduplicación):

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `event_fingerprint` | `CHAR(40)` | sí | Identidad lógica del hecho (SHA-1 hexadecimal de 40 chars). `UNIQUE`. |
| `applied` | `TINYINT(1)` | sí | `1` = aplicado al estado; `0` = descartado; `NULL` = fila legacy. |
| `discard_reason` | `VARCHAR(16)` | sí | `duplicate` \| `stale` \| `noop` \| `no_context` (solo si `applied = 0`). |

**`stays`**:

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `entry_confirmed_at` | `DATETIME(3)` | sí | Instante en que la entrada del huésped quedó confirmada (puerta cerrada con presencia vista durante la apertura). `NULL` = aún no confirmado. Es la autoridad de "huésped dentro" para la coreografía y la precondición de salida. |

> `first_entry_at` se conserva tal cual (informativo). `entry_confirmed_at` lo complementa y
> **no lo reemplaza** en el modelo de datos.

### 1.3 Compatibilidad y rollback

- **Aditiva**: ninguna columna existente se modifica ni se elimina; los endpoints actuales
  que no leen los campos nuevos siguen funcionando.
- **Nullable**: las filas existentes quedan con `NULL`. Los consumidores deben tratar `NULL`
  como "desconocido/legacy" (p. ej. no usar `applied` para decidir).
- **`UNIQUE` sobre columna nullable**: MySQL/MariaDB permiten múltiples `NULL`, por lo que las
  filas legacy de `presence_events` no colisionan entre sí.
- **Rollback**: `DROP COLUMN` de las 8 columnas nuevas + `DROP INDEX uq_presence_fingerprint`
  y `DROP INDEX idx_presence_room_occurred`. Es reversible a nivel de esquema, pero
  **destruye** la información de orden/consolidación acumulada; hacerlo solo con backup previo
  y tras confirmar que no hay procesos dependientes.

---

## 2. Semántica de deduplicación y orden de eventos

### 2.1 Identidad lógica (fingerprint)

```
event_fingerprint = SHA1( room_id | sensor | value | floor(occurred_at, segundo) )
```

- Salida: 40 caracteres hexadecimales (`CHAR(40)`).
- Incluye `value`, de modo que `OPEN` y `CLOSED` en el mismo segundo son hechos distintos.
- Trunca `occurred_at` a segundo (precisión real de la fuente Tuya/poller).
- `source_event_id` (id de transporte) **se conserva** y su `UNIQUE` sigue vigente; el
  fingerprint es una segunda capa que cubre reenvíos con distinto `t`.

### 2.2 Valores de `applied` y `discard_reason`

| `applied` | `discard_reason` | Significado |
|-----------|------------------|-------------|
| `1` | `NULL` | El evento se aplicó al estado IoT. |
| `0` | `duplicate` | Ya existía un evento con el mismo `event_fingerprint` (o `source_event_id`). No altera el estado. |
| `0` | `stale` | `occurred_at` es anterior al último evento aplicado del mismo sensor. No revierte transiciones más nuevas. |
| `0` | `noop` | El valor ya estaba vigente; no representa una transición. |
| `0` | `no_context` | F48/RF-57: PRESENT de presencia no creíble por contexto (p. ej. `move` fuera de la ventana de entrada, o presencia en habitación FREE sin estancia). No altera el estado; evita presencia fantasma del pasillo. |
| `NULL` | `NULL` | Fila previa a la migración `0108` (legacy); no participa en la decisión. |

- Todo evento recibido se persiste íntegro (auditoría bruta), **aunque no se aplique**
  (RF-44.3). Un descarte nunca borra evidencia.
- El evento queda auditable con `applied`/`discard_reason` rellenados en la misma transacción
  que aplica el estado.

### 2.3 Regla de decisión (contrato de dominio)

| Caso | `discard_reason` |
|------|------------------|
| Fingerprint ya existente | `duplicate` |
| `occurred_at < last_<sensor>_event_at` | `stale` |
| `occurred_at == last_<sensor>_event_at` y `value == last_<sensor>_value` | `duplicate` |
| `value == last_<sensor>_value` (sin cambio) | `noop` |
| F48: `sensor=PRESENCE`, `value=PRESENT` y `tuya_raw_val=move` fuera de la ventana de entrada | `no_context` |
| F48: `sensor=PRESENCE`, `value=PRESENT` sin estancia activa ni ventana de entrada (habitación FREE) | `no_context` |
| En cualquier otro caso | se **aplica** (`applied = 1`) |

> F48 (RF-57): `no_context` **solo** aplica a transiciones a `PRESENT`. `ABSENT` (`none`)
> siempre se aplica para poder limpiar el estado.

---

## 3. `GET /api/v1/rooms/{id}/live`

Endpoint y forma general **sin cambios**. Se añaden campos aditivos y se precisa la semántica
de `exit_deadline`. El mismo payload es el que viaja en el evento SSE `state` (§4).

### 3.1 Campos nuevos en `iot_session`

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `last_door_event_at` | string ISO-8601 UTC | sí | `occurred_at` del último evento de puerta aplicado. |
| `last_presence_event_at` | string ISO-8601 UTC | sí | `occurred_at` del último evento de presencia aplicado. |
| `last_door_value` | string | sí | `OPEN` \| `CLOSED` aplicado. |
| `last_presence_value` | string | sí | `PRESENT` \| `ABSENT` aplicado. |

### 3.2 Campo nuevo en `active_stay`

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `entry_confirmed_at` | string ISO-8601 UTC | sí | Confirmación de entrada (huésped dentro). Autoridad de `hasBeenInside` para la coreografía y precondición de la regla de salida. |

Cuando no hay estancia activa, `active_stay` sigue siendo `null` y el campo no aparece.

### 3.3 Campos con cambio de semántica (retrocompatible)

| Campo | Contrato anterior | Contrato Fase 41 / 42 |
|-------|-------------------|------------------|
| `exit_deadline` | Se emitía con `presence_state=ABSENT` + `door_state=CLOSED` + ancla en `last_close_at`/`last_open_at` dentro de la ventana. | Se mantiene el campo y su tipo (ISO-8601 UTC o `null`). Se emite **solo** cuando `presence_state=ABSENT`, existe un **ciclo de puerta acreditado** (`last_open_at` y `last_close_at` presentes, `last_close_at >= last_open_at`), la puerta está `CLOSED` **y `active_stay.entry_confirmed_at` no es nulo** (F42 / RF-46.4). Se calcula como `last_absent_since + exit_guard_seconds` (Bug 1). Se limpia (`null`) si la puerta se reabre, reaparece presencia o la entrada aún no se ha consolidado. El poller lo usa como señal de ventana de verificación. |
| `gap_seconds` | Override de habitación > tipo de habitación > 15 s. | **Legacy (Bug 1)**: se mantiene el campo y su resolución (override de sala ?? `room_type.exit_presence_gap_seconds` ?? 15) por compatibilidad, pero **ya no** gobierna la regla de salida ni la ventana de entrada. |
| `exit_guard_seconds` | — | **Nuevo, aditivo (Bug 1)**: guarda de ausencia sostenida de la SALIDA, en segundos. Resolución `room.presence_check_seconds` (>0) > `EXIT_ABSENCE_GUARD_SECONDS` (>0) > 3. `exit_deadline = last_absent_since + exit_guard_seconds`. |
| `first_entry_at` | Se usaba como indicador de "dentro". | Se mantiene informativo. La autoridad de "dentro" pasa a `active_stay.entry_confirmed_at`. |
| `iot_session.last_open_at` / `last_close_at` | Anclas de la regla de salida. | Sin cambios de formato; siguen siendo las anclas del ciclo de puerta. No se expone ningún campo compuesto `door_cycle`: los consumidores lo derivan de estos dos. |

**Nota (retrocompatibilidad)**: los campos nuevos son aditivos; ningún campo existente cambia
de nombre ni de tipo. Un consumidor que ignore `entry_confirmed_at` y
`last_*_event_at`/`last_*_value` sigue funcionando con la semántica anterior.

**Nota F42 (RF-46.4) / Bug 1**: la ventana de verificación de entrada es **client-side** y se
deriva de `iot_session.last_close_at` + `entry_window_seconds` (`room_types.presence_entry_window_seconds`,
default 90 s) mientras `active_stay.entry_confirmed_at` es nulo. El backend consolida
`entry_confirmed_at` al recibir `PRESENCE=PRESENT` con `door_state=CLOSED` dentro de
`entry_window_seconds` del cierre; con la puerta abierta no consolida. La guarda de SALIDA es
independiente (`exit_guard_seconds`, default 3 s) y `gap_seconds` queda como campo legacy.

### 3.4 Ejemplo de respuesta (fragmento)

```json
{
  "room_id": 12,
  "code": "PROTO2",
  "status": "OCCUPIED",
  "presence_check_seconds": null,
  "cooldown_until": null,
  "iot_session": {
    "door_state": "CLOSED",
    "presence_state": "PRESENT",
    "last_open_at": "2026-09-16T10:20:01.000Z",
    "last_close_at": "2026-09-16T10:20:05.000Z",
    "last_absent_since": null,
    "last_door_event_at": "2026-09-16T10:20:05.000Z",
    "last_presence_event_at": "2026-09-16T10:20:06.000Z",
    "last_door_value": "CLOSED",
    "last_presence_value": "PRESENT"
  },
  "active_stay": {
    "id": 305,
    "status": "OCCUPIED",
    "duracion_minutos": 60,
    "first_entry_at": "2026-09-16T10:19:55.000Z",
    "entry_confirmed_at": "2026-09-16T10:20:05.000Z",
    "exited_at": null
  },
  "exit_deadline": null,
  "gap_seconds": 15,
  "exit_guard_seconds": 3,
  "qr_status": { "...": "sin cambios" },
  "recent_events": [],
  "recent_presence": [],
  "anomalies": []
}
```

> **F48/RF-57.2.2**: `recent_presence` (tanto en `/live` como en el evento SSE `state`)
> expone **solo hechos aplicados** (`presence_events.applied = 1`). Los descartados
> (`duplicate`/`stale`/`noop`/`no_context`) no deben alimentar la coreografía del panel.

`exit_deadline` con conteo activo (fragmento):

```json
{
  "iot_session": {
    "door_state": "CLOSED",
    "presence_state": "ABSENT",
    "last_open_at": "2026-09-16T11:00:00.000Z",
    "last_close_at": "2026-09-16T11:00:03.000Z",
    "last_absent_since": "2026-09-16T11:00:04.000Z"
  },
  "active_stay": { "status": "OCCUPIED", "entry_confirmed_at": "2026-09-16T10:20:05.000Z" },
  "exit_deadline": "2026-09-16T11:00:07.000Z",
  "gap_seconds": 15,
  "exit_guard_seconds": 3
}
```

### 3.5 Campos nuevos en `switch_state` (aditivo)

Campos **opcionales** que solo aparecen cuando la habitación tiene un dispositivo
`SWITCH` registrado (si no hay `switch_state`, no aplican). Son aditivos y nullable: un
consumidor que los ignore sigue funcionando. Reflejan el estado real reportado por push y
el último fallo clasificado de Tuya.

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `state` | string | no | **F50**: estado REAL del relé según el push de Tuya: `ON` \| `OFF` \| `UNKNOWN`. `UNKNOWN` mientras no haya llegado ningún push con DP `switch`/`switch_1`. No procede de sondeo REST (sin cuota). |
| `state_at` | string ISO-8601 UTC (`Y-m-d\TH:i:s\Z`) | sí | **F50**: `occurred_at` derivado del sello `t` del DP de switch. `null` si no hay estado reportado. |
| `last_error` | string | sí | Mensaje del último fallo de Tuya (incluye `code` y `msg`). `null` si el último comando fue aceptado. |
| `last_error_at` | string ISO-8601 UTC (`Y-m-d\TH:i:s.v\Z`) | sí | Marca UTC del último fallo. `null` si no hay error. |
| `last_error_category` | string | sí | Taxonomía del fallo: `quota` \| `offline` \| `dp_invalid` \| `unknown`. `null` si no hay error. |

> En caso de comando exitoso se limpian `last_error` y `last_error_category`; `last_command`
> y `commanded_at` conservan su contrato. El evento SSE `state` transporta el mismo payload.
> `state`/`state_at` (F50) los escribe el push del `TuyaSensorIngress` en `devices.meta_json`
> (`switch_state`/`switch_state_at`), en paralelo a `last_command`/`commanded_at` (comando).
> Un comando puede ir por delante del push; el panel debe poder mostrar ambos.

### 3.6 `POST /api/v1/tuya/webhook` — descartes no-op (F50, aditivo)

El webhook sigue devolviendo **202** para eventos `_noop` (heartbeats, batería, switch) y
ahora también para `NotFoundException` (p. ej. sala inexistente), en vez de 500: Tuya ya
entregó el push y un 500 solo provoca reenvíos/ruido. Forma de la respuesta (aditiva):

| Caso | HTTP | Cuerpo |
|------|------|--------|
| Evento `_noop` sin motivo (batería/heartbeat) | 202 | `{"accepted":true,"note":"no_actionable_dps"}` |
| Push de `SWITCH` con DP de switch | 202 | `{"accepted":true,"note":"no_actionable_dps","discard_reason":"switch_state"}` |
| Device sin sala resuelta (`device → pack → room` sin room) | 202 | `{"accepted":true,"note":"no_actionable_dps","discard_reason":"room_not_found"}` |
| `NotFoundException` en `processEvent` (sala ausente) | 202 | `{"accepted":false,"discard_reason":"room_not_found"}` |
| Error inesperado | 500 | `{"accepted":false,"error":"…"}` |

> `discard_reason` en esta respuesta es **aditivo** y no forma parte del enum de
> `presence_events.discard_reason` (§2.2): los eventos `room_not_found`/`switch_state` no
> llegan a `presence_events` (se cortan antes del pipeline de dominio). El 500 se reserva
> para errores inesperados.

---

## 4. `GET /dashboard-api/event-stream?room_id=N`

Sin cambios en cabeceras, autenticación ni ciclo de vida. Se añade un evento de latido.

### 4.1 Tabla de eventos SSE

| `event` | `data` | Cuándo se emite |
|---------|--------|-----------------|
| `connected` | `{ "room_id": N, "ts": "ISO-8601Z" }` | Al establecer el stream. |
| `state` | Mismo payload que `GET /api/v1/rooms/{id}/live` (§3). | Cuando cambia el fingerprint del estado (Tier 1) o en el primer ciclo. |
| `ping` | `{ "room_id": N, "ts": "ISO-8601Z" }` | Cada ~5 s mientras el stream está vivo. |
| `close` | `{ "reason": "max_lifetime" \| "too_many_connections", ... }` | Al cerrar el stream por límite de vida o de conexiones. |

El comentario `keepalive` (`: keepalive <ISO>`, cada 15 s) se mantiene **además** para evitar
timeouts de proxies; no es visible para `EventSource` y no sustituye a `ping`.

### 4.2 Contrato del evento `ping`

```text
event: ping
data: {"room_id":12,"ts":"2026-09-16T11:00:00Z"}
```

- Frecuencia objetivo: **~5 s** (mientras el stream está abierto).
- El panel lo usa como señal de vida: si no recibe `state` ni `ping` durante > 5 s (pestaña
  visible), dispara una resincronización puntual de `/live`; si el silencio supera ~15 s,
  fuerza la reconexión del stream (RF-49.1).
- `ping` no modifica ningún estado de dominio ni de UI.

### 4.3 Compatibilidad

- El objeto `state` **no se reestructura**: conserva sus claves actuales. Los campos aditivos
  de §3 viajan dentro de `iot_session` y `active_stay`.
- Un cliente que ignore el evento `ping` sigue funcionando (los eventos desconocidos se
  descartan en `EventSource` sin listener).

---

## 5. `GET /dashboard-api/system-status`

Esquema ampliado. Retrocompatible en campos: `label`, `online` y `pid` se conservan.

### 5.1 Esquema

Respuesta `200`, objeto `{clave: worker}` con las claves exactas:

| Clave | Worker supervisado | `expected` |
|-------|--------------------|-----------|
| `exit-scan` | `bin/exit-scan.php` | 1 |
| `overstay-scan` | `bin/overstay-scan.php` | 1 |
| `outbox-worker` | `bin/outbox-worker.php` | 1 |
| `anomaly-scanner` | `bin/anomaly-scanner.php` | 1 |
| `pulsar-consumer` | `tuya-pulsar-consumer` | 1 |

> **F78/RF-101**: `presence-poller-manager` fue **eliminado**. No existe ningún
> poller de Tuya; la presencia llega por push (Pulsar). El esquema tiene **5** claves.

Cada entrada:

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `label` | string | Nombre legible (sin cambios). |
| `online` | bool | `instances >= 1`. Deriva de `instances`. |
| `pid` | int \| null | PID representativo (el primero), o `null` si no hay. Retrocompatible. |
| `expected` | int | Instancias esperadas (siempre `1`). |
| `instances` | int | Nº real de procesos vivos con ese patrón. |
| `pids` | int[] | Lista de PIDs; `[]` si no hay procesos. |
| `healthy` | bool | `instances === expected`. |
| `degraded` | bool | `instances > expected` (duplicado/huérfano). |

### 5.2 Ejemplo de respuesta

```json
{
  "exit-scan": {
    "label": "Regla de Salida (Exit)",
    "online": true,
    "pid": 12345,
    "expected": 1,
    "instances": 1,
    "pids": [12345],
    "healthy": true,
    "degraded": false
  },
  "overstay-scan": {
    "label": "Overstay Scanner",
    "online": true,
    "pid": 12346,
    "expected": 1,
    "instances": 1,
    "pids": [12346],
    "healthy": true,
    "degraded": false
  },
  "outbox-worker": {
    "label": "Outbox Worker",
    "online": true,
    "pid": 12347,
    "expected": 1,
    "instances": 1,
    "pids": [12347],
    "healthy": true,
    "degraded": false
  },
  "anomaly-scanner": {
    "label": "Anomaly Scanner",
    "online": true,
    "pid": 12348,
    "expected": 1,
    "instances": 1,
    "pids": [12348],
    "healthy": true,
    "degraded": false
  },
  "pulsar-consumer": {
    "label": "Eventos Tuya (Pulsar)",
    "online": false,
    "pid": null,
    "expected": 1,
    "instances": 0,
    "pids": [],
    "healthy": false,
    "degraded": false
  }
}
```

### 5.3 Reglas de estado

| Situación | `online` | `healthy` | `degraded` |
|-----------|----------|-----------|------------|
| 1 proceso vivo | `true` | `true` | `false` |
| 0 procesos | `false` | `false` | `false` |
| >1 proceso (duplicado/huérfano) | `true` | `false` | `true` |

- No hay endpoint de escritura: `system-status` es de solo lectura.
- Los procesos que no coinciden con ningún patrón no aparecen.

---

## 6. `POST /dashboard-api/rooms/reset`

### 6.1 Request / Response

```text
POST /dashboard-api/rooms/reset
Content-Type: application/json
Body: { "room_id": 12 }

Response 200 (forma sin cambios):
{
  "ok": true,
  "room_id": 12,
  "status": "FREE",
  "message": "Habitación reseteada. Panel en blanco."
}

Response 400: {"error":"room_id required"}
Response 404: {"error":"room_not_found"}
```

### 6.2 Estado que limpia (ampliado)

Además de lo que ya limpia hoy (QRs activos, estancias activas, `rooms.status/cooldown`,
`last_open_at`, `last_absent_since`, `exit_evaluated_at`, deudas, outbox y luz), debe limpiar
**todas** las marcas temporales y el estado de deduplicación de la habitación:

| Tabla | Campos que se reinician |
|-------|-------------------------|
| `iot_sessions` | `door_state='CLOSED'`, `presence_state='ABSENT'`, `last_open_at=NULL`, **`last_close_at=NULL`**, `last_absent_since=NULL`, `exit_evaluated_at=NULL`, `last_door_event_at=NULL`, `last_presence_event_at=NULL`, `last_door_value=NULL`, `last_presence_value=NULL`. |
| `stays` | Las estancias activas pasan a `CLOSED`; `entry_confirmed_at` de esas estancias deja de usarse (la siguiente estancia nace con `NULL`). |
| `presence_events` | No se borra la auditoría; el reset no reescribe `applied`/`discard_reason` (la auditoría es inmutable). La deduplicación por fingerprint se reinicia de facto al no haber estado previo que descartar. |

**Nota (RC-6)**: hoy `last_close_at` no se limpiaba, de modo que tras un reset el ciclo de
puerta anterior seguía "acreditado". Con este contrato, un reset deja la habitación lista para
una secuencia de apertura/cierre nueva (RF-47.5).

- La forma de la respuesta no cambia; solo cambia el conjunto de campos internos limpiados.
- La operación sigue siendo idempotente: repetir el reset no falla.

---

## 7. Contratos internos (sin cambio observable)

- **`IotSessionService::processEvent(array $event, string $correlationId): array`**: se
  conserva como punto de entrada público, con la **misma firma y el mismo retorno**
  (`{accepted, derived_state}`). La atomicidad (lock de fila), el orden temporal y la
  idempotencia son cambios **internos**. El webhook y los tests existentes no requieren
  cambios de llamada.
- **`IotSessionRepositoryInterface::upsert()`**: deja de ser el camino de escritura de estado
  usado por el servicio, pero su contrato no se elimina; el servicio pasa a usar operaciones
  internas de lock/update. No es observable externamente.
- **Poller de presencia**: `ENTRY_WINDOW_MS` (90 s) y el watchdog de captura máxima (120 s)
  son estado **interno** del proceso Node; no se exponen en `/live` ni en la API.
- **`pendingExitVerification(live, now)`** (RF-51.1.6): función **interna** del poller, sin
  representación HTTP. Determina si, tras un ciclo de salida acreditado, el muestreo debe
  continuar pese a `presence_state=PRESENT`. No altera la forma de `/live` ni del webhook;
  solo decide si el proceso gasta cuota Tuya.
- **`DOOR_CYCLE_MAX_S`**: constante de dominio con valor por defecto **300 s**; no es
  configuración externa ni campo de API.
- **Anomalías A1–A8**: siguen siendo informativas; su contrato (F35) no cambia.

---

## 8. Nota de no regresión

Los siguientes contratos **no cambian** con la Fase 41:

- **QR**: `POST /api/v1/qr/validate`, formato de token, códigos de error y `qr_status` en
  `/live`.
- **Workers (F38)**: CRUD de trabajadores y roles, `POST /api/v1/workers/qr/validate`,
  `GET /api/v1/rooms/{id}/occupants`, `GET /api/v1/workers/inside`, `access_events` kind
  `WORKER_EXIT`. El cierre de `worker_session` por evento de puerta se mantiene.
- **Anomalías (F35)**: enum A1–A8, severidades, estados `OPEN`/`ACKNOWLEDGED`/`DISMISSED`,
  endpoints `/api/v1/anomalies*` y su presencia en `/live` (`anomalies`). No bloquean el flujo.
- **Dispositivos (RF-42)**: `GET /dashboard-api/device-status`, `pack-detail`,
  `ping-all-devices` y la semántica `online`/`unknown` de dispositivos Tuya cloud.
- **Calibración (RF-41)**: `presence-calibrate/status` y `/set`.
- **Fábrica (F39/F40)**: `factory-devices/announce`, `claim` y binding.
- **Firmware ESP32**: ningún endpoint del sketch (`heartbeat`, `identify`, `commands`,
  `command-result`, blink) cambia.
- El evento SSE `connected`/`close` y el comentario `keepalive` conservan su contrato.

---

## 9. Discrepancias documentadas con `design.md`

Se adoptan las resoluciones del usuario. Las siguientes diferencias con lo redactado en
`design.md` §7/§8 quedan documentadas (no bloquean):

1. **Claves de `system-status`**: la resolución original fijaba `presence-poller-manager` y
   `pulsar-consumer` (además de `outbox-worker` y `anomaly-scanner`). **F78/RF-101 elimina
   `presence-poller-manager`**: no hay poller de Tuya, así que el contrato queda con 5 claves
   (`exit-scan`, `overstay-scan`, `outbox-worker`, `anomaly-scanner`, `pulsar-consumer`).
2. **`healthy`**: `design.md` §7.2 definía `healthy = online ∧ instances == 1`. La resolución
   define `healthy = instances === expected` (con `expected = 1`). Se adopta la resolución;
   en la práctica coinciden salvo por la interpretación de `online`.
3. **`exit_deadline`**: `design.md` §8.1 decía que se calcula "sin exigir estado actual
   `CLOSED`" para la **regla interna** de salida. La resolución exige `door_state=CLOSED` para
   **emitir el campo** `exit_deadline` en `/live`. Se documenta la distinción: la regla de
   confirmación no depende del estado actual de puerta (usa ciclo acreditado), mientras que el
   campo de UI sí requiere `CLOSED`; si la puerta queda inconsistente, el backend puede
   confirmar igualmente la salida vía `exit-scan`.
4. **Forma del evento SSE `state`**: la resolución indica que "el objeto `state` no cambia de
   forma". Se interpreta como que **no se reestructura** (conserva sus claves); los campos
   aditivos de §3 viajan anidadados en `iot_session`/`active_stay`, sin romper consumidores.
5. **`ENTRY_WINDOW_MS` y `DOOR_CYCLE_MAX_S`**: coherentes con `design.md` §4 y §3;
   respectivamente interno del poller (90 s) y constante de dominio (300 s).

---

## Anexo F44 — Tiempo real de sensores y presencia bajo demanda

### 1. `/api/v1/rooms/{id}/live` — campos aditivos (RF-51.3)

Se añaden dos campos, sin romper consumidores existentes:

```json
{
  "entry_window_seconds": 90,
  "exit_check_seconds": 25,
  "exit_guard_seconds": 3
}
```

- `entry_window_seconds`: `room_types.presence_entry_window_seconds` (default 90). Ventana de
  muestreo tras la apertura de puerta hasta detectar presencia.
- `exit_check_seconds`: `gap_seconds + 10`. Ventana de muestreo tras el cierre para decidir
  la salida real.
- `exit_guard_seconds` (Bug 1, aditivo): guarda de ausencia sostenida de la SALIDA
  (`rooms.presence_check_seconds` > `EXIT_ABSENCE_GUARD_SECONDS` > 3). `exit_deadline =
  last_absent_since + exit_guard_seconds`. `gap_seconds` queda como campo legacy.

### 2. Consumer Pulsar (RF-50)

- **No contrato HTTP**: consume el WS de Tuya y hace `POST /api/v1/tuya/webhook`.
- **Dueño único**: `cerraduras-pulsar-consumer.service`. `start-all.sh` solo reinicia el
  servicio; `stop-all.sh` solo lo detiene vía `systemctl stop`.
- **Lista de devices rastreados (push)**: derivada de la BD
  (`TRACKED_KINDS = PROXIMITY, PRESENCE, SWITCH`), reconciliada cada 60 s. No hay
  `SENSOR_DEVICE_IDS` hardcodeado. El SWITCH se rastrea para conocer su estado real por push
  (sin cuota IoT Core).
- **Resync**: en cada `open`, `GET /v1.0/iot-03/devices/{id}/status` **solo** por device de
  `RESYNC_KINDS = PROXIMITY, PRESENCE` (el SWITCH nunca se sondea → sin cuota),
  rate-limited a 20 s, reenviado al webhook como `{devId, status:[{code,value,t}]}`.
- **Watchdog de silencio**: backstop de 15 min (`CONSUMER_SILENCE_MS`, default `900000`); el
  ping proactivo de 30 s detecta sockets muertos y el silencio en reposo (packs solo-puerta)
  es normal, por lo que un umbral corto causaba churn de reconexión.
- **Reintento ante fallo sin `close`** (p. ej. DNS `getaddrinfo EAI_AGAIN`): `scheduleReconnect()`
  se comparte entre `close` y `error` con guarda anti-dobles-timers, manteniendo backoff
  exponencial base 1 s.

### 3. Presencia (RF-52)

- Se elimina del pipeline de producción la semántica `far_detection ≤ 1 → ABSENT`.
- `far_detection` es config (cm) del dispositivo; solo aparece en `/dashboard-api/presence-calibrate/*`
  y en la calibración (`/simula` conserva su semántica propia de simulación).
- Presencia efectiva = `presence_state ∈ {presence, move}` → `PRESENT`; `none` → `ABSENT`.
- **`target_dis_closest` (RF-52.4.3)**: el 24G V3 lo declara pero reporta siempre `0`; no forma
  parte de ninguna decisión de presencia. El modo **prueba de paseo** (RF-52.4) reutiliza los
  endpoints `presence-calibrate/status|set` sin cambios de contrato (mismos campos, `persist:false`
  para aplicar en vivo).

### 4. `system-status` (RF-50.2.4)

`pulsar-consumer` mantiene el esquema `{expected, instances, pids, healthy, degraded}` con
`expected = 1`; `instances` debe ser 1 y `healthy = (instances === expected)`.

---

## Anexo F47 — Latencia, robustez de recepción y arranque consistente

### 1. Sonda CLI `bin/presence-latency-probe.js` (RF-53)

CLI de diagnóstico, sin contrato HTTP. Salida por stdout, una línea por observación:

```
[2026-09-17T11:17:12.917Z] PRESENCE PRESENT
  physical ≈ 2026-09-17T11:16:53.000Z (DELANTE_SENSOR)
  device_t = 2026-09-17T11:17:12.000Z   received_at = 2026-09-17T11:17:12.917Z
  deltas: physical→device=19.0s  device→db=0.9s  db→now=0.0s
```

Ejemplo de marcas por stdin / fichero `api/run/latency-marker`:

```
DELANTE_SENSOR 2026-09-17T11:16:53.000Z
```

Formato de marca: `<ETIQUETA> [ISO-8601]`; sin ISO se usa el instante de lectura.

**Garantía**: la sonda NO realiza peticiones a Tuya. Solo `EventSource`/HTTP local al SSE y
`mysql` en lectura.

### 2. Estado del consumer — `api/run/pulsar-consumer-status.json` (RF-54.4.2)

Fichero de runtime (no versionado). Esquema:

```json
{
  "connected": true,
  "last_msg_at": "2026-09-17T11:21:45.123Z",
  "last_pong_at": "2026-09-17T11:21:45.100Z",
  "known_devices": 2,
  "resyncs": 1,
  "updated_at": "2026-09-17T11:21:45.123Z"
}
```

- `connected`: estado del WS (`ws.readyState === OPEN`).
- `last_msg_at`: instante UTC del último mensaje recibido (cualquier DP).
- `last_pong_at` (**F50, aditivo**): instante UTC del último `pong` del servidor; `null` si
  nunca hubo. Es solo observabilidad: **no** fuerza reconexión (no está probado que Tuya
  responda siempre con pong).
- `known_devices`: tamaño de la lista reconciliada (incluye SWITCH desde F50).
- `resyncs`: contador de resyncs ejecutados desde el arranque.
- `updated_at`: instante de la última escritura del fichero.

Consumo: `system-status` expone estos datos en la entrada `pulsar-consumer` como
campos **ADITIVOS**, sin alterar el contrato F41:
`ws_connected` (bool), `ws_silent` (bool) y `status_reason`
(`ws_disconnected` | `ws_silent` | `null`). `healthy`/`degraded` siguen siendo
`(instances === expected)` / `(instances > expected)` (contracts.md §5).

### 3. `system-status` (RF-55, opcional)

Si se añade el pool del API, la entrada mantiene el esquema F41:

```json
{
  "api-server": {
    "label": "API server (pool)",
    "online": true,
    "expected": 16,
    "instances": 16,
    "healthy": true,
    "degraded": false
  }
}
```

### 4. Firmware ESP32 (RF-56)

- Nuevo log serie: `[QR] Encolado→POST: %lu ms` (tiempo desde el callback USB al inicio del
  POST) además del existente `[QR] Validación HTTP %d (%lu ms)`.
- Sin cambios de contrato HTTP ni de TLS. Prioridad del QR = reordenación del `loop()`.

---

# Fase 51: Ciclo de vida del QR de huésped (Bug 4)

## 1. `POST /api/v1/qr/validate` — `qr_expired` con ventana

El código de error `qr_expired` se mantiene **estable** (sin cambios de estructura). Se añade,
de forma **aditiva**, el campo `window` en el detalle de la respuesta de error para distinguir la
ventana agotada:

```json
403 {"error":{"code":"qr_expired","message":"...","details":{"jti":"<uuid>","window":"arrival"}}}
403 {"error":{"code":"qr_expired","message":"...","details":{"jti":"<uuid>","window":"usage"}}}
```

- `window: "arrival"` → nunca se escaneó y se agotó una ventana de llegada **finita**
  (`QR_ARRIVAL_WINDOW_MINUTES > 0`). Con llegada ilimitada (`<= 0`, default desde F205) este
  error no se alcanza.
- `window: "usage"`   → ya usado y se agotó `first_used_at + stays.duracion_minutos`.
- El `exp` sellado puede producir `qr_expired` **sin** `window` (comportamiento previo); los
  clientes deben tratar `window` como opcional.

`qr_already_used` deja de emitirse en el flujo de huésped (la reentrada dentro de la ventana de
uso es válida). No hay cambios en la respuesta 200 de éxito.

## 2. `qr_status` (en `/live` y SSE) — campos aditivos

`qr_status` conserva todos sus campos y añade cuatro. `consumed`, `revoked`, `expired`,
`scannable`, `jti`, `stay_id`, `expires_at` y `qr_text` mantienen su semántica.

```json
{
  "qr_status": {
    "scannable": true,
    "consumed": false,
    "revoked": false,
    "expired": false,
    "jti": "<uuid>",
    "stay_id": 123,
    "expires_at": null,
    "qr_text": "<token HMAC reconstruido de issued_at/expires_at>",
    "first_used_at": null,
    "valid_until": null,
    "arrival_deadline": null,
    "in_use": false
  }
}
```

| Campo | Tipo | Semántica |
|-------|------|-----------|
| `first_used_at` | `string\|null` | Instante del primer escaneo (UTC `DATETIME(3)`); `null` si no usado. |
| `valid_until` | `string\|null` | `first_used_at + duracion_minutos`; `null` si no usado. |
| `arrival_deadline` | `string\|null` | `issued_at + QR_ARRIVAL_WINDOW_MINUTES` (UTC `DATETIME(3)`); `null` con llegada ilimitada (`QR_ARRIVAL_WINDOW_MINUTES <= 0`). |
| `in_use` | `bool` | `true` si el QR ya tuvo su primer uso. |

`expired` pasa a calcularse así:

- Sin uso → con llegada ilimitada (`<= 0`, default) nunca expira por llegada; con ventana
  finita, `now > issued_at + QR_ARRIVAL_WINDOW_MINUTES`.
- Con uso → `now > valid_until` (o `first_used_at + duracion_minutos` si `valid_until` es `null`).

Cuando no hay credencial, los cuatro campos aditivos se devuelven a `null`/`false` junto al resto
del objeto por defecto.

## 3. Emisión — sello del token

Sin cambios de esquema de respuesta en `POST /api/v1/qr`: `issued_at` y `expires_at` siguen
presentes. F205: con llegada ilimitada `expires_at` es `null` (también en BD,
`qr_credentials.expires_at = NULL`). Con ventana finita, `expires_at` es
`issued_at + (QR_ARRIVAL_WINDOW_MINUTES + duracion_minutos)` con ventana finita; con llegada
ilimitada (F205, default) `expires_at` es `null` y el token se sella con `exp` centinela
`iat + 10 años` (`QrWindows::TOKEN_EXP_FALLBACK_SECONDS`). `room_type.qr_usage_window_minutes`
queda deprecado para el QR de huésped.

## 4. Configuración

| Variable | Default | Descripción |
|----------|---------|-------------|
| `QR_ARRIVAL_WINDOW_MINUTES` | `0` | Ventana de llegada global (minutos); común a todas las habitaciones. `<= 0` (o ausente) = llegada ilimitada (F205). Un valor positivo restaura la ventana clásica (rollback: `15`). |

---

# Fase 54: Batería de aceptación E2E (BLOCK 42)

## 0. Alcance

**No hay cambios de contrato de API.** Esta fase es exclusivamente un test de aceptación en
`api/bin/run-tests.sh` (BLOCK 42) sobre PROTO2 (`rooms.id=12`). Se documentan aquí las llamadas
que el test encadena y los campos de `/live` que usa como aserciones, para que una futura
modificación de contrato sepa qué rompe la aceptación.

## 1. Secuencia de llamadas

| # | Método y ruta | Auth | Códigos | Efecto/observación |
|---|---------------|------|---------|--------------------|
| S0 | `POST /dashboard-api/rooms/reset` | pública | 200 / 400 / 404 | Reset determinista previo (`{"room_id":12}`) |
| S1 | `POST /api/v1/qr` | `VB6-MAIN` + `Idempotency-Key` | 201 / 409 / 422 | Crea stay `RESERVED`; devuelve `stay_id`, `jti`, `qr_text`, `issued_at`, `expires_at` |
| S2 | `GET /api/v1/rooms/12/live` | pública | 200 / 404 | `active_stay.status`, `qr_status` |
| S3 | `POST /api/v1/qr/validate` | `RPI-DEV` | 200 / 403 | `RESERVED→OCCUPIED`, `first_used_at`, lock (SIMULATED) |
| S4 | `GET /api/v1/rooms/12/live` | pública | 200 | `active_stay.status=OCCUPIED`, `qr_status.in_use=true` |
| S5 | `POST /sim/rooms/12/presence` + `POST /sim/rooms/12/door` ×2 | `SIM-CLIENT` | 202 / 403 | `PRESENT` + `OPEN` + `CLOSED` |
| S6 | `GET /api/v1/rooms/12/live` | pública | 200 | `entry_confirmed_at` no nulo, `exit_deadline` nulo |
| S7 | `POST /sim/rooms/12/door` ×2 + `POST /sim/rooms/12/presence` | `SIM-CLIENT` | 202 | `OPEN`+`CLOSED` (post-entrada) + `ABSENT` |
| S8 | `GET /api/v1/rooms/12/live` | pública | 200 | `exit_deadline` no nulo |
| S9 | worker `bin/exit-scan.php` (no HTTP) | — | — | `OCCUPIED→EXITED`, sala `FREE`, `AUTO_LOCK` |
| S10 | `POST /api/v1/stays/{id}/close` | `ADMIN-CLI` + `Idempotency-Key` | 200 / 409 | `EXITED→CLOSED`; encola `stay.closed` en `outbox_vb6` |
| S11 | `GET /api/v1/stays/{id}/overstay` | `ADMIN-CLI` | 200 / 404 / 409 | Lectura de overstay (opcional) |

Notas de contrato relevantes:
- **No existe `POST /api/v1/stays`**: la estancia la crea `POST /api/v1/qr` (`QrIssueService`).
- `/sim/rooms/{id}/door|presence` exigen `SIMULATED_MODE=true` **o** `rooms.simulated_override=1`.
- `POST /api/v1/qr` puede responder `422 slot_not_rentable` fuera de franja rentable o
  `409 room_busy` si la sala tiene estancia activa (el test normaliza antes).
- `POST /api/v1/qr/validate` exige que `device_id` sea un `RPI` del pack de la sala
  (`403 device_mismatch`).
- `POST /stays/{id}/close` encola `stay.closed` (efecto de contrato conocido).

## 2. Campos de `GET /api/v1/rooms/12/live` usados como aserciones

```json
{
  "room_id": 12,
  "status": "FREE",
  "iot_session": { "door_state": "CLOSED", "presence_state": "ABSENT", "last_absent_since": "..." },
  "active_stay": {
    "id": 123, "status": "OCCUPIED", "duracion_minutos": 60,
    "first_entry_at": "...", "entry_confirmed_at": "..." 
  },
  "exit_deadline": "2026-09-28 10:00:09.000",
  "gap_seconds": 15,
  "exit_guard_seconds": 5,
  "entry_window_seconds": 90,
  "exit_check_seconds": 40,
  "qr_status": {
    "scannable": false, "consumed": true, "in_use": true,
    "first_used_at": "...", "valid_until": "...", "arrival_deadline": "..."
  }
}
```

Aserciones por paso:
- **S2**: `active_stay.status == "RESERVED"`, `qr_status.scannable == true`, `in_use == false`.
- **S4**: `active_stay.status == "OCCUPIED"`, `qr_status.in_use == true`.
- **S6**: `active_stay.entry_confirmed_at` no nulo, `iot_session.presence_state == "PRESENT"`,
  `door_state == "CLOSED"`, `exit_deadline` nulo.
- **S8**: `iot_session.presence_state == "ABSENT"`, `door_state == "CLOSED"`, `exit_deadline` no nulo.

> Formato de fechas de `/live`: `Y-m-d H:i:s.v` (espacio, sin `T`/`Z`), según la serialización
> vigente del proyecto.

## 3. Idempotencia

- Claves por ejecución: `Idempotency-Key: e2e-f54-qr-<ts>` (S1) y `e2e-f54-close-<ts>` (S10).
- `/sim/*` no requieren `Idempotency-Key`; `rooms/reset` es seguro de repetir.

## 4. No regresión de contrato

Al no añadir rutas, campos ni códigos, ningún consumidor existente se ve afectado. La fase solo
verifica contratos ya vigentes.

---

# Fase 55: Panel de aceptación manual `/pruebas`

## 1. Rutas nuevas (aditivas, sin auth — LAN/MVP)

| Método | Ruta | Cuerpo / Query | Respuestas |
|--------|------|----------------|------------|
| GET | `/pruebas` | — | `200 text/html` (panel) |
| POST | `/dashboard-api/acceptance/save` | `{run_id, operator, room_id, commit, started_at, updated_at, revision, config, tests}` | `200 {ok,run_id,saved_at}` · `400` (`run_id` inválido / `tests` ausente) · `500` (escritura) |
| GET | `/dashboard-api/acceptance/list` | — | `200 [ {run_id,operator,room_id,commit,started_at,updated_at,pass,fail,na,pending,total,green} ]` |
| GET | `/dashboard-api/acceptance/get` | `?id=<run_id>` | `200 <corrida>` · `400` (id inválido) · `404` |
| DELETE | `/dashboard-api/acceptance/delete` | `?id=<run_id>` | `200 {ok,deleted}` · `400` · `404` |

- `run_id` debe cumplir `^[A-Za-z0-9_-]{1,64}$` (si no, `400`) → sin path traversal.
- Persistencia: `api/run/acceptance/<run_id>.json`; el `summary` lo recalcula el servidor
  (`green` = `pending=0 && fail=0 && (naCountsAsGreen || na=0)`).

## 2. Catálogo (`public/assets/acceptance-tests.json`)

```json
{
  "version": 1,
  "room_id": 12,
  "blocks": [ { "id": "0", "name": "Precondiciones", "order": 0 } ],
  "tests":  [ { "id": "P1", "block": "0", "type": "shell", "title": "…",
                "action": "…", "expected": "…", "evidence": "…" } ]
}
```

`type ∈ {shell, nav, fisico, mixto}`. 53 pruebas, `id` único.

## 3. Snapshot de evidencia

`📸 Capturar estado` hace `GET /api/v1/rooms/<room_id>/live` y `GET /api/v1/health/deep` (mismo
origen) y adjunta a la prueba `{captured_at, room_id, live, health, errors[]}`. Son contratos ya
vigentes; no se modifican.

## 4. No regresión

Rutas aditivas; ningún contrato existente cambia. `api/run/` es gitignored (no se versionan datos).

---

# Fase 56: La puerta del croquis sigue al sensor físico (RF-63)

## 1. Sin cambios de contrato

F56 es **solo panel** (regla visual pura + render). No añade ni modifica rutas, campos,
códigos de estado ni formatos de `/live`, SSE, outbox o `/sim/*`.

Los campos existentes mantienen su semántica:

- `iot_session.door_state`: `OPEN` **solo** con `PROXIMITY OPEN` aplicado; el comando del relé
  no lo altera (ya era así en backend desde F28).
- `recent_events`: sigue incluyendo `OPEN OK` (comando); el panel deja de usarlo para pintar
  la puerta y lo conserva para el toast de acceso.
- `recent_presence` (solo `applied = 1`): fuente del pulso visual anti-colapso de la puerta.

## 2. No regresión

Ningún consumidor externo se ve afectado; la verificación es la regresión completa del runner
(`BLOCK 33` incluye los unit tests JS de la regla pura).

---

# Fase 57: Verificación de salida visible y coherente (RF-64)

## 1. Sin cambios de contrato

F57 es **solo panel** (ventana de verificación pura + render del timer). No añade ni modifica
rutas, campos, códigos de estado ni formatos de `/live`, SSE, outbox o `/sim/*`.

Campos existentes, sin cambios de semántica:

- `exit_deadline`: sigue emitiéndose solo con `presence_state = ABSENT`, ciclo de puerta
  acreditado, puerta `CLOSED` y `entry_confirmed_at`; el panel ahora lo usa como deadline
  **preferente** dentro de la ventana de salida.
- `exit_guard_seconds` / `entry_window_seconds` / `gap_seconds`: sin cambios. `gap_seconds`
  sigue siendo legacy y ya no se usa como total del arco en el panel.
- `iot_session.last_close_at`: ancla de la ventana local de 20 s
  (`DEFAULT_EXIT_VERIFY_SECONDS`); no cambia su formato.

## 2. No regresión

Ningún consumidor externo se ve afectado. El conteo de entrada (RF-46.4) conserva su anclaje y
ventana; la verificación es la regresión completa del runner (`BLOCK 33` incluye los unit tests
JS de la coreografía).

---

# Fase 58: Orden por milisegundos de los eventos de sensor (RF-65)

## 1. Formato de `occurred_at` (precisión)

- Sin cambios de forma: sigue siendo ISO-8601 UTC (`Y-m-d\TH:i:s.v\Z` para eventos reales de
  Tuya; un sello en segundos se acepta como fallback).
- **Cambio de precisión**: los eventos reales de Tuya conservan ahora los **milisegundos** del
  DP `status[].t` (antes se truncaban a segundos). Afecta a:
  - `presence_events.occurred_at` (la columna ya era `DATETIME(3)`),
  - `iot_session.last_door_event_at` / `last_presence_event_at`,
  - `recent_presence[].occurred_at` en `/live` y SSE (misma forma, con `.sss`).
- Los consumidores existentes parsean la fracción (el panel usa `Choreography.parseTime`);
  `strtotime()` de PHP la ignora donde solo se comparan segundos (regla de salida).

## 2. Idempotencia

El `event_fingerprint` lógico **no cambia** (`sha1(room|sensor|value|segundo)`): los reenvíos
del mismo hecho en el mismo segundo siguen colapsando. El orden entre eventos del mismo segundo
se decide por `occurred_at` en milisegundos (`stale` si es anterior al último aplicado).

## 3. No regresión

Rutas, códigos, campos y eventos `SIMULATED` intactos; sin migración (columnas `DATETIME(3)` ya
existentes). La verificación es la regresión completa del runner con el caso nuevo de llegada
invertida del mismo segundo.

---

# Fase 59: Un QR nuevo limpia el ciclo anterior (RF-66)

## 1. Semántica de creación/emisión (sin cambios de forma)

Toda creación de QR deja la habitación sin el ciclo anterior:

- `POST /dashboard-api/qr-test/create` → `201` (mismos campos), previa limpieza:
  `rooms.cooldown_until = NULL` + `iot_sessions` a `UNKNOWN`/marcas `NULL`.
- `POST /api/v1/qr` (emisión real) → igual semántica, conservando `room_busy` (409) y el resto
  de validaciones. Mismos campos de respuesta.
- `POST /dashboard-api/qr-test/reset` y `POST /dashboard-api/rooms/reset` reutilizan la misma
  limpieza (antes duplicada); sus pasos adicionales (revocar QR, cerrar estancias, deudas, luz)
  no cambian.

La limpieza **no** modifica `rooms.status`, estancias, credenciales ni deudas; no hay columnas ni
migraciones nuevas.

## 2. No regresión

Rutas, códigos y campos intactos; la coreografía (`ANTI_REENTRADA`), F56/F57/F58, la regla de
salida, la luz y las anomalías no se tocan. Verificación: regresión completa del runner con el
caso de cooldown + IoT sucios antes de crear/emitir.

---

# Fase 60: Tipo AlmacenBebidas, cámara IP y pack (RF-67/68)

## 1. Tipo de habitación (extiende `/api/v1/room-types`)

Los objetos `room_type` añaden dos campos (mismos endpoints y códigos):

```json
{
  "id": 7, "code": "ALMACEN_BEBIDAS", "name": "Almacén de bebidas",
  "grace_minutes": 5, "exit_presence_gap_seconds": 15, "reentry_cooldown_seconds": 20,
  "qr_usage_window_minutes": 30, "presence_entry_window_seconds": 90, "exit_check_seconds": 40,
  "warehouse_confirm_seconds": 40, "warehouse_exterior_margin_seconds": 5
}
```
- `POST`/`PATCH` aceptan ambos campos; validación pura devuelve `400 validation_error` con
  `field` si X ∉ [10,600] o M ∉ [0,60]. Ausentes en un tipo no-almacén (defaults del esquema).

## 2. Dispositivo `CAMERA` (extiende `/api/v1/devices*`)

Representación:
```json
{
  "id": 91, "pack_id": 5, "kind": "CAMERA", "subtype": "EXTERIOR",
  "external_id": "CAM-ALM-EXT", "label": "Cámara pasillo",
  "meta": { "rtsp_url": "rtsp://user:pw@host:554/...", "enabled": true,
            "record_enabled": true, "resolution": "1920x1080", "note": "" },
  "online": null, "battery_pct": null
}
```
- `POST /api/v1/devices/register` acepta `subtype` (obligatorio si `kind=CAMERA`); si falta o es
  inválido → `422 validation_error` (`subtype_required` / `subtype_invalid`).
- `PATCH /api/v1/devices/{id}` admite `subtype`, `label`, `meta_json`.
- `Device::allKinds()` incluye `CAMERA`; el resto de endpoints de dispositivos no cambian.
- **Privacidad**: `meta.rtsp_url` puede contener credenciales; las respuestas de listado del panel
  público la **enmascaran** (`rtsp://***`), y solo se devuelve completa en `/almacen-api/cameras`
  del módulo almacén (MVP LAN) o nunca en logs.

## 3. Pack

Sin cambios de contrato: el pack de almacén es un `device_packs` con devices `pack_id`
(`kind=CAMERA` incluido).

---

# Fase 61: Gestión de cámaras y directo con go2rtc (RF-68/72)

## 1. `/almacen-api/cameras`

- `GET /almacen-api/cameras?room_id=N` →
  ```json
  { "cameras": [ { "id": 91, "position": "EXTERIOR", "label": "Cámara pasillo",
      "enabled": true, "record_enabled": true, "online": true, "recording": false,
      "stream": "almacen_1_EXTERIOR", "live_url": "http://92.113.151.136:1984/stream.html?src=almacen_1_EXTERIOR" } ] }
  ```
  `online` es `true|false|null` (null = sin verificar); `recording` refleja
  `camera_recordings.status='RECORDING'`.
- `POST /almacen-api/cameras`
  Body `{ "room_id": 1, "pack_id": 5, "position": "INTERIOR", "external_id": "CAM-ALM-INT",
  "label": "…", "rtsp_url": "rtsp://…", "enabled": true, "record_enabled": true }` → `201`
  `{ "camera": {…} }`. `position` ∈ `EXTERIOR|INTERIOR`; `rtsp_url` obligatoria
  (`422 validation_error`).
- `PATCH /almacen-api/cameras/{id}` → `{ "camera": {…} }`. Tras crear/editar/borrar se invoca
  `go2rtc-sync`; si go2rtc falla → `502 upstream_error` pero la cámara queda persistida.
- `DELETE /almacen-api/cameras/{id}` → `200 { "ok": true }` (desactiva `enabled=0` y borra stream).
- `POST /almacen-api/cameras/sync` → `200 { "ok": true, "streams": N }`.

## 2. Directo (go2rtc)

- Nombre canónico de stream `almacen_<room_id>_<position>`; `live_url` apunta a
  `<GO2RTC_BASE>/stream.html?src=<stream>` (WebRTC/MSE). `GO2RTC_BASE` configurable en `.env`
  (`GO2RTC_BASE_URL`, por defecto `http://<host>:1984`).
- Si `GO2RTC_BASE_URL` no está configurada o go2rtc no responde → `live_url: null` y el panel
  muestra "directo no disponible"; nunca rompe la página.

---

# Fase 62: Permisos rol + excepción por empleado (RF-69)

## 1. `/almacen-api/access?room_type_id=N`

```json
{
  "room_type": { "id": 7, "code": "ALMACEN_BEBIDAS" },
  "roles": [ { "id": 1, "name": "Limpieza", "allowed": true } ],
  "workers": [ { "id": 3, "name": "Ana", "role_id": 1, "role_allowed": true,
                 "override": null, "effective": true } ]
}
```
`override` ∈ `"ALLOW" | "DENY" | null`; `effective` es el resultado de la política.

## 2. Modificaciones (públicas LAN)

- `PUT /almacen-api/access/role/{role_id}` body `{ "room_type_id": 7, "allow": true }`
  → `200 { "role": {…} }`. Reutiliza `assignRoomTypes`/`getRoomTypesForRole`.
- `PUT /almacen-api/access/worker/{worker_id}` body
  `{ "room_type_id": 7, "effect": "ALLOW" | "DENY" | null }` → `200 { "worker": {…} }`.
  `null` borra la excepción (vuelve al rol).
- Errores: `404 not_found` (worker/rol/tipo inexistente), `422 validation_error` (`effect` o
  `allow` inválidos).

## 3. Validación de QR de empleado (sin cambios de forma)

`POST /api/v1/workers/qr/validate` mantiene su request/response. Cambia **solo** la decisión
interna de permisos (excepción sobre rol). Rechazo por permisos: `403` con
`{"error":"access_denied","message":"…"}` y `access_event` `DENIED` con motivo
`access_denied`; **sin** abrir puerta ni crear grabaciones.

---

# Fase 63: Visitas y motor de grabación (RF-70/71)

## 1. `/almacen-api/visits`

`GET /almacen-api/visits?room_id=1&worker_id=&from=2026-09-30T00:00:00Z&to=…&outcome=&limit=50`
→
```json
{
  "visits": [
    { "id": 12, "room_id": 1, "worker": { "id": 3, "name": "Ana" },
      "entry_trigger": "QR", "outcome": "ENTERED",
      "qr_at": "2026-09-30T10:00:00.123Z", "entered_at": "2026-09-30T10:00:40.000Z",
      "exited_at": "2026-09-30T10:04:10.000Z",
      "recordings": [
        { "id": 40, "position": "EXTERIOR", "episode": "ENTRY", "status": "SAVED",
          "started_at": "…", "stopped_at": "…", "duration_s": 42, "size_bytes": 1234567,
          "video_url": "/almacen-api/recordings/40/video",
          "poster_url": "/almacen-api/recordings/40/poster" },
        { "id": 41, "position": "INTERIOR", "episode": "ENTRY", "status": "DISCARDED", "…": "…" }
      ] }
  ]
}
```
- `outcome` ∈ `ENTERED|NO_SHOW|ANONYMOUS|DENIED`; `entry_trigger` ∈ `QR|DOOR|PRESENCE`.
- Los registros `DISCARDED` no tienen `video_url` (o devuelve `410 gone`).
- `GET /almacen-api/visits/{id}` → `{ "visit": {…} }`; `404 not_found` si no existe.
- **F79 (RF-102.3)**: por defecto se **excluyen** los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`) y las visitas disparadas solo por `PRESENCE`
  (radar; F80/RF-103 las mantiene para el croquis en vivo, no para el listado).
  `include_no_show=1` las incluye; un `outcome=NO_SHOW` explícito también muestra los intentos.
  Los `NO_SHOW` con `QR` siempre se listan.
- **Revisado por F82/RF-105**: las visitas solo-`PRESENCE` ya no se ocultan por defecto.

## 1b. Origen de las señales del motor (F79, RF-102.1/102.2)

El motor del almacén ignora las señales que no son un ciclo real. El ingress Tuya propaga
`meta.source` (campo interno `_source` del payload; p.ej. `resync`) y el provider
(`TUYA|SIMULATED`). `WarehouseRecordingService::onSignal` no tiene efecto con
`provider=SIMULATED` o `source=resync`. No cambia la forma pública de ningún endpoint.

## 2. Máquina de estados (contrato interno)

Las transiciones de §27.2 del diseño no son un contrato HTTP externo; se exponen como
`warehouse_state.state` ∈ `IDLE|QR_PENDING|RECORDING_INSIDE|EXTERIOR_ONLY|EXIT_PENDING` dentro de
`/almacen-api/state`. Los tests unitarios cubren la tabla completa.

## 3. Motivos de resultado

- `NO_SHOW`: disparó pero no hubo presencia en X. En trigger `QR`, INT descartada y EXT guardada;
  en trigger `DOOR`, ambas descartadas.
- `DENIED`: permisos denegados; sin vídeo.
- `ANONYMOUS`: presencia sin QR identificado.

---

# Fase 64: Recorder y retención (RF-73)

## 1. Servido de grabaciones

- `GET /almacen-api/recordings/{id}/video` → `200 video/mp4` con `Accept-Ranges: bytes`,
  `ETag`, soporte `Range` (`206` con `Content-Range`, `416` fuera de rango, `304` si
  `If-None-Match`). `404 not_found` si no existe o `410 gone` si `status=DISCARDED`.
- `GET /almacen-api/recordings/{id}/poster` → `200 image/jpeg`; `404` si no hay miniatura.
- Ruta resuelta **siempre** validada bajo `data/cameras/` (anti path-traversal) → si no, `403`.

## 2. Retención (configuración)

- `system_settings` clave `warehouse.retention_days` (servicio `api`, categoría `warehouse`).
  Valor `1` en pruebas; `0`/negativo = sin borrado automático. Expuesto (solo lectura) en
  `/almacen-api/state.retention` = `{ "days": 1, "auto": true, "disk_used_pct": 41 }`.

## 3. Recorder

- No expone HTTP; su contrato es la fila `camera_recordings` (`status` y transiciones
  `PENDING→RECORDING→SAVED|DISCARDED|FAILED`) y `pid`/`stop_requested`. El daemon es el único que
  escribe `file_path`/`size_bytes`/`poster_path`.

---

# Fase 65: Panel `/almacen` (RF-74/75)

## 1. Página

- `GET /almacen` → `200 text/html`, página única pública LAN (sin login). Si falta el HTML →
  `404` (patrón `/dashboard`).

## 2. Estado en vivo

- `GET /almacen-api/state?room_id=1` →
  ```json
  {
    "room": { "id": 1, "code": "ALMACEN" },
    "warehouse": { "state": "RECORDING_INSIDE", "occupied": true,
      "current_visit": { "id": 12, "worker": {"id":3,"name":"Ana"},
                         "entered_at": "…", "seconds_inside": 120 },
      "presence": "PRESENT", "door": "CLOSED" },
    "cameras": [ { "position": "EXTERIOR", "recording": true, "online": true, "live_url": "…" } ],
    "recordings_active": [ { "position": "INTERIOR", "episode": "ENTRY", "started_at": "…" } ],
    "retention": { "days": 1, "auto": true, "disk_used_pct": 41 },
    "server_ts": "2026-09-30T10:02:00.000Z"
  }
  ```
- `GET /almacen-api/event-stream?room_id=1` → SSE con eventos `connected`, `state` (misma forma
  que arriba), `ping` cada 5 s y `close` (`max_lifetime`); `retry: 3000`. Bypass de middleware
  (patrón F46). La página reconecta y hace fallback a `state` cada 2 s.

## 3. Controles

- `POST /almacen-api/door/open` body `{ "room_id": 1 }` → `200 { "ok": true, "mode": "manual" }`;
  registra `access_event` (`OPEN`, `reason='manual_almacen'`). Rechaza `409 room_busy` si ya hay
  apertura en curso (misma guarda de LockService).
- `RF-75` (métricas, alertas, export CSV, snapshots, salud, abrir/forzar, multi-almacén) se
  especifican como **deseables**; sus endpoints concretos se congelarán en la fase en que se
  implementen (no bloquean F60–F66).

## 4. Forma de error común

`{ "error": "<snake_case>", "message": "<texto>", "field": "<opcional>" }` con `400/403/404/409/410/422/502`.

---

# Fase 66: No regresión (RF-76)

- Todas las rutas, códigos y campos de `/api/v1/*` y `/dashboard-api/*` existentes se mantienen.
- Sin excepción de permiso, la validación del QR de empleado resuelve **igual** que antes.
- El motor de grabación no actúa en habitaciones que no sean `ALMACEN_BEBIDAS`: huésped, QR de
  huésped, `stays`, deudas, anomalías y coreografía del panel no se ven afectados.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 44** nuevo.

---

# Fase 67: Croquis en vivo del almacén (RF-77)

## 1. `GET /almacen-api/state?room_id=`

**Aditivo** sobre la forma de Fase 65. Se añade el bloque `live`; ningún campo existente cambia.

```json
{
  "room": { "id": 12, "code": "PROTO2", "room_type_id": 7 },
  "warehouse": { "state": "IDLE", "occupied": false, "current_visit": null },
  "live": {
    "door_state": "OPEN",
    "presence_state": "ABSENT",
    "switch_state": "UNKNOWN",
    "last_open_at": "2026-10-01 05:17:34.773",
    "last_close_at": "2026-09-30 17:00:20.900",
    "last_absent_since": "2026-09-30 15:01:32.968"
  },
  "cameras": [ { "id": 324, "position": "EXTERIOR", "recording": false,
                 "enabled": true, "live_url": "…" } ],
  "recordings_active": [],
  "retention": { "days": 1, "auto": true, "disk_used_pct": 41 },
  "server_ts": "2026-10-01T08:00:00Z"
}
```

- `door_state ∈ {OPEN, CLOSED, UNKNOWN}`; `presence_state ∈ {PRESENT, ABSENT, UNKNOWN}`;
  `switch_state ∈ {ON, OFF, UNKNOWN}`.
- Sin fila en `iot_sessions` o sin `SWITCH`: valores `UNKNOWN` y timestamps `null`.
- Si no hay sala `ALMACEN_BEBIDAS`, se mantiene la forma actual (`room: null`,
  `warehouse: null`) **más** `"live": null`.

## 2. `GET /almacen-api/event-stream?room_id=`

- Misma forma de eventos (`connected`, `state`, `ping`, `close`); el evento `state` incluye el
  bloque `live`. El **fingerprint** que decide emitir `state` pasa a ser
  `md5(json_encode([warehouse, cameras, recordings_active, live]))`.

## 3. No regresión

- Rutas, códigos y campos existentes intactos. El bloque `live` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 45** nuevo.

---

# Fase 68: Reproducción de visitas (RF-78)

## 1. `GET /almacen-api/visits/{id}`

**Aditivo** sobre la forma de Fase 63/65. Cada elemento de `recordings` añade `requested_at`;
ningún campo existente cambia.

```json
{
  "visit": {
    "id": 42,
    "room_id": 12,
    "worker": { "id": 3, "name": "Ana" },
    "entry_trigger": "QR",
    "outcome": "ENTERED",
    "qr_at": "2026-10-01 09:13:48.120",
    "entered_at": "2026-10-01 09:13:52.400",
    "exited_at": "2026-10-01 09:18:20.900",
    "created_at": "2026-10-01 09:13:48.120",
    "recordings": [
      {
        "id": 501,
        "position": "EXTERIOR",
        "episode": "ENTRY",
        "trigger": "QR",
        "status": "SAVED",
        "started_at": "2026-10-01 09:13:49.000",
        "stopped_at": "2026-10-01 09:18:26.000",
        "duration_s": 277,
        "requested_at": "2026-10-01 09:13:48.300",
        "video_url": "/almacen-api/recordings/501/video",
        "poster_url": "/almacen-api/recordings/501/poster"
      }
    ]
  }
}
```

- `requested_at` (DATETIME(3)) es el instante en que el motor solicitó la grabación (más próximo
  al evento que `started_at`); se usa como origen de sincronización.
- Si un `recording` no tiene `requested_at`, el campo es `null` y el cliente cae a `started_at`.

## 2. No regresión

- Rutas, códigos y campos existentes intactos. `requested_at` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 46** nuevo.

---

# Fase 69: Vista en directo y encendido de cámaras (RF-79)

## 1. Endpoints reutilizados (sin rutas nuevas)

- `PATCH /almacen-api/cameras/{id}` body `{ "enabled": true }` → `200 { "camera": { "enabled": true, "live_url": "…" } }`.
- `POST /almacen-api/cameras/sync` → `200 { "ok": true, "streams": N }`.
- `GET /almacen-api/state` sigue exponiendo `cameras[].{id, position, enabled, live_url}` (F66/F67).

## 2. Contrato de comportamiento

- "Ver en directo" **no** modifica `record_enabled`.
- Tras encender y sincronizar, `GET /almacen-api/state` devuelve `enabled=true` y `live_url` no
  nulo para las cámaras encendidas.

## 3. No regresión

- Rutas, códigos y campos existentes intactos. Verificación: `bash bin/run-tests.sh` con
  **0 failures** y **BLOCK 47** nuevo.

---

# Fase 70: Directo de cámaras por MJPEG (RF-80)

## 1. `GET /almacen-api/state` y `GET /almacen-api/cameras`

**Aditivo**: cada cámara incluye `mjpeg_url`.

```json
{
  "id": 324,
  "position": "EXTERIOR",
  "enabled": true,
  "live_url": "http://92.113.151.136:1984/stream.html?src=almacen_12_EXTERIOR",
  "mjpeg_url": "https://cerraduras.josue.ink/almacen-live?id=324"
}
```

- `mjpeg_url` es `null` si `CAMERAS_LIVE_BASE_URL` no está definida (compatibilidad).
- `live_url` (go2rtc) se mantiene como fallback.

## 2. Servicio interno MJPEG (no es parte de la API pública)

- `GET /almacen-live?id=<deviceId>` (vía Apache → `127.0.0.1:8086/live`) →
  `200 multipart/x-mixed-replace; boundary=frame`.
- `GET /status` (solo local) → `{ "ok": true, "cameras": N, "streams": M }`.
- Cámara inexistente/no habilitada → `404`; sin URL RTSP → `404`.

## 3. No regresión

- Rutas, códigos y campos de `/almacen-api/*` intactos; `mjpeg_url` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 48** nuevo.

---

# Fase 71: Presencia real del almacén y frescura de señal (RF-81 / RF-82)

## 1. `GET /almacen-api/state` — bloque `live` (aditivo)

```json
{
  "live": {
    "door_state": "CLOSED",
    "presence_state": "PRESENT",
    "switch_state": "ON",
    "last_open_at": "2026-10-02 09:10:37.900",
    "last_close_at": "2026-10-02 09:11:21.092",
    "last_absent_since": null,
    "door_age_seconds": 321,
    "presence_age_seconds": 3
  }
}
```

- `door_age_seconds` / `presence_age_seconds`: entero ≥ 0 = segundos desde el último evento
  **recibido** de ese sensor (`presence_events.received_at`); `null` si nunca hubo evento.
- No se elimina ni renombra ningún campo previo. `server_ts` sigue siendo el ancla temporal.

## 2. Comportamiento de dominio

- Para salas `ALMACEN_BEBIDAS`, un `PRESENT` de `PRESENCE` (TUYA) se aplica a
  `iot_sessions.presence_state` sin exigir estancia ni ventana de entrada.
- `GET /almacen-api/state` refleja `warehouse.occupied=true` y `live.presence_state="PRESENT"`
  mientras el sensor detecta presencia.
- `POST /api/v1/presence/events` (sensor=PRESENCE, value=PRESENT) sobre una sala de almacén
  devuelve `accepted=true` y `derived_state.presence_state="PRESENT"` (antes `ABSENT` con
  `discard_reason=no_context`).

## 3. No regresión

- Rutas, códigos y campos existentes intactos; `door_age_seconds`/`presence_age_seconds` son
  **aditivos**. El comportamiento F48 de habitaciones de huésped no cambia.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 49** nuevo.

---

# Fase 72: Estado persistente de la puerta y resync periódico (RF-83 / RF-84)

## 1. Contrato de comportamiento del croquis (puerta)

- `door_state = OPEN` (o pulso F56 vigente) → chip **`PUERTA ABIERTA`**, independientemente de
  `door_age_seconds`.
- `door_state = CLOSED` → chip **`PUERTA CERRADA`**, independientemente de `door_age_seconds`.
- `door_state` ausente/`UNKNOWN` → chip **`PUERTA SIN DATOS`**.
- `door_age_seconds` / `presence_age_seconds` permanecen en `live` como **diagnóstico** y no
  alteran ningún chip.

## 2. Contrato interno del resync periódico (no es API pública)

- Variable de entorno `CONSUMER_DOOR_RESYNC_MS` (por defecto `600000`).
- Solo se sondea `kind = PROXIMITY` por REST (`/v1.0/iot-03/devices/{id}/status`).
- Con `WS` no conectado, o presupuesto `tuya-quota.json` agotado, el ciclo se omite sin error.
- El estado sondeado se reenvía a `POST /api/v1/tuya/webhook` (mismo camino que el push), por lo
  que `presence_events.received_at` se refresca y una transición perdida se aplica.

## 3. No regresión

- Sin rutas nuevas ni campos eliminados; `door_age_seconds`/`presence_age_seconds` se mantienen.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 50** nuevo.

---

# Fase 73: Tope de grabación en pruebas y purga del almacén (RF-85 / RF-86)

## 1. Contrato interno del recorder (no es API pública)

- Variable de entorno `WAREHOUSE_MAX_RECORDING_SECONDS` (entero ≥ 0; por defecto `0` = sin
  límite).
- Al alcanzar el tope, la fila `camera_recordings` pasa de `RECORDING` a `SAVED` con
  `duration_s` ≤ tope + 1 tick y `file_path` final (`.mp4`), conservando el póster.
- No se crean nuevos clips hasta que el motor emita `A_START_*`.

## 2. Herramienta de mantenimiento (no es API pública)

- `php bin/warehouse-purge.php --room=N` (o `--all`) → resumen
  `recordings=<n> visits=<n> state=<n> files=<n>`.
- Solo elimina ficheros cuya ruta real quede dentro de `data/cameras/`.

## 3. No regresión

- Rutas, códigos y campos de `/almacen-api/*` intactos.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 51** nuevo.
---

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

## 1. Contrato de comportamiento

- **No existe** ningún sondeo REST periódico a Tuya. El consumer no define
  `CONSUMER_DOOR_RESYNC_MS` ni un temporizador que llame a `/devices/{id}/status`.
- El estado de puerta/presencia entra **solo por push** y persiste como último estado conocido
  (RF-83); no se refresca por tiempo.
- Se conserva **únicamente** el resync puntual al (re)conectar el WS (event-driven, pre-F72).

## 2. API pública

- `GET /almacen-api/state` y el SSE no cambian: siguen exponiendo `live` con
  `door_state`, `presence_state`, `switch_state`, `last_*` y `*_age_seconds` (diagnóstico).

## 3. No regresión

- Sin rutas nuevas ni campos eliminados; se elimina únicamente el resync periódico interno.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 50** actualizado (la sección
  de polling periódico de Fase 72 §2 queda **derogada**).

---

# Fase 75: Refresco de sensores del almacén bajo demanda (RF-88/89/90)

## 1. `POST /almacen-api/sensors/refresh` (nueva, aditiva)

Request opcional:
```json
{ "room_id": 12 }
```
Respuestas:
```json
// lectura realizada
{ "ok": true, "probed": true, "reason": "ok",
  "state": { "room": {...}, "live": {...}, "warehouse": {...} } }

// cooldown vigente (sin gastar crédito)
{ "ok": true, "probed": false, "reason": "throttled", "state": { ... } }

// cuota/backoff de Tuya o error de red
{ "ok": false, "probed": false, "reason": "quota|unavailable", "error": "..." }
```
- La ruta es **pública LAN** (igual que el resto de `/almacen-api/*`), sin autenticación.
- **Nunca** se invoca por temporizador. Cooldown por defecto 1800 s
  (`ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS`), persistido en `devices.meta_json.status_probed_at`.

## 2. Semántica de presencia del almacén (RF-89)

- En `ALMACEN_BEBIDAS`, `PRESENT` solo se aplica con `tuya_raw_val="presence"`; `move` → `no_context`.
- `ABSENT` siempre se aplica. Contrato de `GET /almacen-api/state` sin cambios (mismos campos).

## 3. No regresión

- `GET /almacen-api/state`, SSE y `/api/v1/*` intactos; la nueva ruta es aditiva.
- `run-tests.sh` no borra el estado de la sala de almacén (RF-90).
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 52** nuevo.

---

# Fase 76: Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

## 1. Semántica de presencia del almacén (sin cambios de API)

- `PRESENT` en `ALMACEN_BEBIDAS` solo se aplica si `tuya_raw_val="presence"` **y**:
  - `door_state ≠ OPEN`, y
  - hay ventana de entrada (apertura/cierre recientes) **o** una visita ENTRADA con trigger
    `DOOR`/`QR` sin apertura posterior.
- En caso contrario → `discard_reason="no_context"` (auditado en `presence_events`).
- `ABSENT` se sigue aplicando siempre. `GET /almacen-api/state` no cambia de forma.

## 2. Ancla de estancia

- `WarehouseRecordingServiceInterface::activeEnteredVisitAt()` (interno, no API pública): solo
  visitas `entry_trigger IN ('DOOR','QR')`; las de `PRESENCE` no anclan.

## 3. No regresión

- Rutas y campos intactos; el comportamiento F48 de huéspedes no cambia.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 52** amplía marcadores F76.

## 4. Fase 77 (panel /almacen): cambios aditivos

- `GET /almacen-api/state` → bloque `live` añade `door_stale` (bool) y `door_stale_seconds` (int);
  `switch_state_inferred` (`"ON"|"OFF"|null`). No cambia la forma de los campos existentes.
- `door_age_seconds`/`presence_age_seconds` cambian de fuente (último evento **aplicado**), más honesta.
- `GET /almacen-api/recordings/{id}/video|poster`: sirve el fichero resolviendo desde `api/` (200).
- `api/run/tuya-quota.json` pasa a ser escrito también por el resync REST del consumer Pulsar.
- Sin rutas nuevas ni eliminación de campos.

---

# Fase 80: Presencia del almacén en tiempo real (RF-103)

## 1. Semántica de presencia del almacén (sin cambios de forma de API)

- En `ALMACEN_BEBIDAS` todo `PRESENT` de provider TUYA (`tuya_raw_val` `presence` **o** `move`) se
  aplica (`iot_sessions.presence_state=PRESENT`); no hay veto por puerta `OPEN` ni exigencia de ciclo
  de puerta. `ABSENT` (`none`) se aplica siempre.
- `GET /dashboard-api/event-stream` (panel de huéspedes) y la credibilidad F48 de habitaciones **no
  cambian**.
- Deroga la semántica de Fase 76 (RF-91.2/RF-92.1).

## 2. `GET /almacen-api/state` — bloque `live` (aditivo)

- Añade `live.recent_presence`: lista de los últimos eventos de presencia **aplicados** con
  `{ sensor: "PRESENCE", value: "PRESENT"|"ABSENT", occurred_at: "<MySQL UTC>" }` (máx. 10, más
  reciente primero); `[]` si no hay.
- Campos existentes (`door_state`, `presence_state`, `switch_state`, `last_open_at`, `last_close_at`,
  `last_absent_since`, `door_age_seconds`, `presence_age_seconds`, `door_stale_seconds`, `door_stale`,
  `switch_state_inferred`) no cambian de forma.
- El evento SSE `state` de `/almacen-api/event-stream` incluye `live.recent_presence` y lo considera
  en su fingerprint.

## 3. No regresión

- Sin rutas nuevas ni eliminación de campos; `/dashboard` intacto.
- Sin sondeo periódico de Tuya (RF-101).
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 53** nuevo.

---

# Fase 81: Cierre de visita del almacén (RF-104)

## 1. API pública: sin cambios

- **No se añaden ni modifican endpoints**.
- `GET /almacen-api/state` mantiene su forma: `live.presence_state` sigue siendo la autoridad del
  croquis. No cambian `door_state`, `presence_state`, `switch_state`, `last_*` ni los campos
  aditivos de fases anteriores.

## 2. Contrato de comportamiento del motor (interno)

- **Inicio** (cualquiera de los 3 disparadores):
  - `QR_OK` o `DOOR_OPEN` → `QR_PENDING` (`CREATE_VISIT`, arrancan EXT+INT, `X`).
  - `PRESENT` → `RECORDING_INSIDE` (`CREATE_VISIT`, `CONFIRM_ENTRY`, arrancan EXT+INT).
- **Fin** (desde `RECORDING_INSIDE`):
  - `ABSENT` → `STOP_INT`, `MARK_EXIT`, `SET_DEADLINE_M` → `EXIT_PENDING`.
  - `DOOR_CLOSE_ABSENT` (cierre con `presence_state ≠ PRESENT`) → idéntico → `EXIT_PENDING`.
  - `DOOR_CLOSE` (cierre con `presence_state = PRESENT`) → no-op → `RECORDING_INSIDE`.
- El clip EXTERIOR continúa durante el margen `M` de `EXIT_PENDING`; `M_EXPIRED` cierra la visita
  (contrato de Fase 63 sin cambios).

## 3. Croquis (lógica pura, sin API nueva)

- `deriveCroquis` devuelve `phase='inside'` si hay presencia (`PRESENT`/`occupied`),
  independientemente de `door_state`; `near` si solo hay puerta abierta; `outside` por defecto.
- El panel consume el bloque `live` ya existente; no requiere campos nuevos.

## 4. Sin cuota Tuya

- El cierre se decide con la sesión IoT mutada por push; no se añade ninguna llamada a la API de
  Tuya (hereda RF-101).

## 5. No regresión

- Sin rutas nuevas ni campos eliminados; `QR_PENDING` intacto.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; BLOCK del runner con marcadores F81.

---

# Fase 82: Listado de visitas del almacén con presencia (RF-105)

## 1. `GET /almacen-api/visits` — cambio de comportamiento por defecto

- **Breaking intencional** (único consumidor el panel interno de `/almacen`): las visitas con
  `entry_trigger='PRESENCE'` se listan **por defecto**, sin parámetros.
- Se mantiene la exclusión por defecto de los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`). `include_no_show=1` sigue incluyéndolos; un
  `outcome=NO_SHOW` explícito también los muestra.
- **Forma del JSON sin cambios**: `visits[]` conserva los mismos campos y tipos que las fases
  anteriores. Solo cambia el conjunto devuelto por defecto.

## 2. Sin cuota Tuya

- El listado se resuelve con consultas locales a BD; no se añade ninguna llamada a la API de Tuya
  (hereda RF-101).

## 3. No regresión

- Sin rutas nuevas ni campos eliminados.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; BLOCK del runner con marcadores F82.

---

# Fase 83: Presencia fiel en el panel del almacén (RF-106)

## 1. `GET /almacen-api/state` — campos aditivos y cambio de semántica

**Bloque `live` (aditivo)**:
- `live.presence_active` (bool): presencia real del radar (`presence_state='PRESENT'`).
- `live.presence_known` (bool): hay lectura del radar (`PRESENT`/`ABSENT`); `false` cuando
  `presence_state='UNKNOWN'`.
- Los campos previos (`presence_state`, `door_state`, `recent_presence`, `last_*`, `*_age_seconds`, …)
  conservan su forma.

**Bloque `warehouse`**:
- **Cambio de semántica de `warehouse.occupied`** (breaking semántico intencional; único consumidor el
  panel interno `/almacen`): antes = "visita activa" (`outcome='ENTERED'`); ahora = **presencia real**
  con fallback:
  - `presence_state='PRESENT'` → `true`;
  - `presence_state='ABSENT'` → `false` (aunque exista visita enlazada);
  - `presence_state='UNKNOWN'` → `true` solo si hay visita activa confirmada sin salida
    (`outcome='ENTERED'` y `exited_at IS NULL`).
- `warehouse.exiting` (bool, aditivo): estado `EXIT_PENDING` **o** visita con `exited_at` marcado
  (cámara EXTERIOR aún en el margen `M`).

**Bloque `warehouse.current_visit`**:
- `exited_at` (string MySQL UTC | null, aditivo): hora de salida registrada por el motor.

## 2. Comportamiento de representación y sin cuota

- El croquis (`croquis-logic.js`, pura) deriva `personInside` de la presencia **conocida**
  (`PRESENT`/`ABSENT`) y solo usa `occupied` como fallback con `UNKNOWN`; un `PRESENT` anterior no
  vuelve a colocar al muñeco dentro tras un `ABSENT`. El panel (`almacen.js`) muestra `SALIENDO` /
  `OCUPADO` / `LIBRE` y "Dentro" solo con `PRESENT`.
- El motor F81/RF-104.4 (cierre con presencia interior no termina la visita) **no cambia**.
- Sin nuevas rutas ni parámetros; sin sondeo periódico ni llamadas a la API de Tuya (RF-101 intacto):
  todo se resuelve con el estado ya persistido por push.

## 3. No regresión

- `/dashboard`, el motor de grabación y los contratos de las fases previas quedan intactos.
- Verificación: `cd /root/cerraduras/api && bash bin/run-tests.sh` con **0 failures**; **BLOCK 56**
  nuevo con marcadores F83.

## 4. Nota F80/F81

- Revisa parcialmente la Fase 80/RF-103.4 (la fase del croquis ya no se recoloca a `inside` por un
  `PRESENT` anterior a un `ABSENT`) y la Fase 81/RF-104.5 (con `UNKNOWN` + visita activa el muñeco se
  muestra atenuado, sin afirmar presencia).
- La Fase 82/RF-105 (listado de visitas) no se ve afectada.

---

# Fase 84: Antiruido del radar y reproducción fiel de la puerta (RF-107 / RF-108)

## 1. Base de datos

- `warehouse_visits.outcome` admite el nuevo valor **`NOISE`** (migración `0122`).
- `room_types` incorpora los umbrales configurables (idempotente):
  `warehouse_presence_min_moves` (def. 2), `warehouse_presence_min_events` (def. 3),
  `warehouse_presence_static_seconds` (def. 300).

## 2. `GET /almacen-api/visits` — conjunto devuelto por defecto

- **Cambio de comportamiento** (único consumidor el panel interno `/almacen`): se ocultan por defecto
  las visitas con `outcome='NOISE'` (falsos positivos del radar), además de los `NO_SHOW` con
  `entry_trigger='DOOR'` ya ocultos (F79). Se muestran con `include_noise=1` o `outcome=NOISE`.
- **Forma del JSON sin cambios**: `visits[]` conserva campos y tipos; solo cambia el conjunto por
  defecto. `include_no_show` mantiene su semántica.

## 3. `GET /almacen-api/visits/{id}` — campo aditivo `door`

```json
{
  "visit": {
    "...": "campos actuales sin cambios",
    "door": {
      "state_at_start": "OPEN" | "CLOSED" | null,
      "events": [ { "value": "OPEN"|"CLOSED", "occurred_at": "YYYY-MM-DDTHH:MM:SS.mmmZ" } ]
    }
  }
}
```

- `state_at_start`: último `PROXIMITY` **aplicado** anterior a `created_at` de la visita.
- `events[]`: eventos `PROXIMITY` aplicados en la ventana de la visita, ordenados por `occurred_at`.
- **Aditivo**: los clientes que no lo lean no se ven afectados.

## 4. Sin cuota Tuya / no regresión

- Todo se resuelve con BD local y push ya persistido; no se añade ninguna llamada a la API de Tuya
  (RF-101 intacto) ni sondeo periódico.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 57** nuevo con marcadores F84.
  Los tests F80 (credibilidad al instante) permanecen.

---

# Fase 85: Modelo de detección del pack almacén (RF-109…RF-114)

## 1. `POST /almacen-api/sensors/refresh`

- **Forma sin cambios**: petición `{ room_id? }`; respuesta `{ ok, probed, reason?, applied?, error?, state }`.
- **Comportamiento nuevo**: si el cooldown está vigente **pero** `state.live.door_stale === true` y hay
  un evento `PROXIMITY` aplicado posterior a `devices.meta_json.status_probed_at`, se ejecuta la
  lectura y se responde con `reason:"unresolved_transition"` (valor **aditivo** de `reason`; los
  existentes `ok`/`throttled`/`no_door_sensor`/`unavailable`/`quota` no cambian).
- Se mantiene el respeto al presupuesto compartido (`api/run/tuya-quota.json`).

## 2. Motor de visitas de almacén (`warehouse_visits`)

- **Sin cambio de forma**: `entry_trigger` ∈ `QR|DOOR|PRESENCE`; `outcome` ∈
  `ENTERED|NO_SHOW|ANONYMOUS|DENIED|NOISE`; campos y tipos iguales.
- **Cambio de comportamiento**:
  - Una **re-entrada** tras `ABSENT` crea una **fila nueva** con `entry_trigger='PRESENCE'` (la
    anterior conserva su `exited_at`).
  - `QR_OK` (o `QR_OK`+apertura) **sin** presencia en `X` descarta **todas** las grabaciones
    (`camera_recordings.status='DISCARDED'`) y deja la visita en `NO_SHOW`.
- **`camera_recordings`**: la visita nueva genera sus propias filas EXT+INT; el recorder no arranca
  un `PENDING` cuyo `device_id` ya tenga una fila `RECORDING` (sin cambio de esquema).

## 3. `room_types.warehouse_reentry_context_seconds`

- Columna nueva (migración `0123`), `INT UNSIGNED NOT NULL DEFAULT 300`, idempotente.
  `ALMACEN_BEBIDAS` queda a `300`. Configura RF-112 sin desplegar.

## 4. `POST /almacen-api/door/open`

- **Forma sin cambios**. Efecto lateral aditivo: emite `EV_DOOR_OPEN` al motor del almacén con
  `source='panel'`. La respuesta puede incluir `visit_started` (booleano, **aditivo**); los clientes
  actuales lo ignoran.

## 5. Panel `/almacen` (UI)

- Filtro de resultados: nueva opción `NOISE` y checkbox **"mostrar descartes"**
  (`include_noise=1` / `include_no_show=1`). **Sin rutas nuevas**.
- El croquis mantiene `PUERTA SIN DATOS` para `door_stale` y se auto-recupera con la sonda acotada.

## 6. Sin cuota Tuya / no regresión

- Todo se resuelve con push ya persistido + BD local; la única sonda REST nueva es la de
  `sensors/refresh` (ya existente, con presupuesto y cooldown). No se añade ningún temporizador.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 58** nuevo con marcadores F85.

---

# Fase 86: Puerta fiel ante reportes repetidos (RF-115)

## 1. `presence_events.discard_reason` — valor aditivo `refresh`

- La columna es `VARCHAR(16)`; se admite el valor **`refresh`** para los reportes reales de puerta
  con el mismo valor (aplicados al estado pero auditados como descarte-refresco). **Sin migración**
  y sin cambio de forma.
- Valores existentes sin cambios: `duplicate`, `stale`, `noop`, `no_context`.

## 2. Estado IoT (`iot_sessions`)

- **Sin cambio de forma**. Comportamiento: un `refresh` de `PROXIMITY` actualiza
  `last_door_event_at` y `last_open_at`/`last_close_at` sin cambiar `door_state`/`last_door_value`.
- `GET /almacen-api/state` refleja la frescura resultante (`door_age_seconds`/`door_stale`) sin
  campos nuevos.

## 3. Motor del almacén

- **Sin cambio de forma**. Un `refresh` de puerta alimenta `WarehouseRecordingService::onSignal`
  como si fuera un APPLY; en `IDLE`, un `OPEN` crea visita `DOOR` (consistente con RF-109).
- RF-112 queda revisada: la re-entrada exige `door_state='OPEN'` (contexto de puerta).

## 4. Sin rutas nuevas / sin cuota / no regresión

- No se añaden endpoints ni llamadas a Tuya; el resync REST sigue en `noop`.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 59** nuevo con marcadores F86.

---

# Fase 87: Veracidad de presencia y limpieza de grabaciones (RF-116…RF-121)

## §F87.1 `GET /almacen-api/state` — `live.presence_stale` (aditivo)

- **Forma sin cambios** salvo un campo **aditivo** en `live`:
  ```json
  "live": {
    "presence_state": "PRESENT",
    "presence_age_seconds": 612,
    "presence_stale": true,
    "door_stale_seconds": 300,
    "door_stale": false
  }
  ```
- `presence_stale` (bool) = `presence_state === 'PRESENT'` y `presence_age_seconds` es `null` o
  supera `PRESENCE_STALE_SECONDS` (def. 180). Los clientes que lo ignoren no cambian.
- `warehouse.occupied` pasa a `false` cuando la presencia está stale (asesorar LIBRE), sin cerrar la
  visita ni cambiar `warehouse.state`. Semántica aditiva, misma forma del bloque `warehouse`.

## §F87.2 Panel `/almacen` (UI) — presencia honesta

- El croquis usa `presence_stale`: chip de presencia "SIN DATOS" y `personInside=false`; no se pinta
  el monigote dentro. **Sin rutas nuevas** y sin polling.

## §F87.3 Evidencia de visita por presencia (interna)

- **Sin cambio de formato de API**. Cambia el criterio interno de `PresenceEvidence::isConfirmed`:
  confirmación por `moves >= min_moves` (def. 2), `seconds >= static_seconds` (def. **1800**) o
  evento de puerta aplicado. `min_events` deja de usarse.
- Migración `0124` (idempotente): `warehouse_presence_static_seconds` default `1800` y valor `1800`
  para `ALMACEN_BEBIDAS`; declara `system_settings.warehouse.retention_days='1'` sin pisar valores.

## §F87.4 Grabación fiel al ciclo de puerta (interna)

- Nueva acción `A_ENSURE_RECORDING` (interno del motor). `RECORDING_INSIDE + DOOR_OPEN` la emite; el
  servicio arranca EXT+INT solo si no hay grabación `PENDING`/`RECORDING` para la visita.
- El tope `WAREHOUSE_MAX_RECORDING_SECONDS` (60 en pruebas) **no cambia**; no se encadenan clips.

## §F87.5 Descarte de grabaciones (interno / datos)

- `camera_recordings` gana uso de `discard_requested` sobre estados distintos de `DISCARDED`. Sin
  cambio de columnas. El recorder borra fichero + póster y pasa a `DISCARDED`.

## §F87.6 Retención (operativa)

- Sin cambios de API. Nuevo timer systemd diario que ejecuta `warehouse-retention.php`; el
  presupuesto de cuota Tuya no se toca (solo BD/filesystem).

## §F87.7 Sin cuota / no regresión

- Ningún endpoint, job ni timer llama a la API de Tuya. La única sonda REST sigue siendo
  `POST /almacen-api/sensors/refresh` (bajo demanda).
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 60** nuevo con marcadores F87.

---

# Fase 88: Presencia robusta por fusión de sensores (RF-122…RF-126)

## §F88.1 `POST /almacen-api/motion` (nuevo)

- **Uso interno** (loopback, LAN sin auth): el worker de movimiento publica que una cámara ha
  detectado movimiento.
- Request: `{ "device_id": 325 }`.
- Respuesta `200`: `{ "ok": true, "device_id": 325, "at": "2026-10-08 10:00:00.123" }`.
- `400` si falta `device_id`; `404` si no es una cámara de una sala `ALMACEN_BEBIDAS`.
- Efecto: `devices.last_motion_at = UTC_TIMESTAMP(3)`. Sin cuota Tuya.

## §F88.2 `GET /almacen-api/cameras` y `GET /almacen-api/state` (aditivo)

- Cada cámara añade:
  ```json
  { "last_motion_at": "2026-10-08 10:00:00.123", "motion_active": true }
  ```
- `live` añade `motion_active` (bool) y `motion_age_seconds` (int|null). Los campos anteriores no
  cambian de forma.

## §F88.3 Decisión de presencia (interna)

- Nuevo valor de `presence_events.discard_reason`: **`uncorroborated`** (`VARCHAR(16)` lo admite;
  sin migración de columna).
- Un `PRESENT` de radar `TUYA` en `ALMACEN_BEBIDAS` sin evidencia física se audita `uncorroborated`
  y **no** cambia `iot_sessions` ni dispara el motor del almacén.
- Evidencia física = movimiento de cámara INTERIOR reciente (`FUSION_MOTION_WINDOW_SECONDS`, def.
  20 s) **o** evento de puerta reciente (`FUSION_DOOR_WINDOW_SECONDS`, def. 90 s). Configurable por
  `.env`; `FUSION_INCLUDE_EXTERIOR` (def. false) añade la cámara EXTERIOR.

## §F88.4 `devices.last_motion_at` (migración 0125)

```sql
ALTER TABLE devices ADD COLUMN IF NOT EXISTS last_motion_at DATETIME(3) NULL;
```
Columna idempotente, sin backfill.

## §F88.5 Sin cuota / no regresión

- El worker de movimiento y `POST /almacen-api/motion` son locales; no tocan Tuya.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 61** nuevo con marcadores F88.

---

# Fase 89: Contrato interno del firmware productivo R35D-B

> **No hay cambios de contrato HTTP.** Se reutilizan exactamente los endpoints
> de F1/F33/F39/F40 documentados arriba. Esta sección fija el contrato de
> hardware/operación del sketch `scanner-relay-prod-r35d.ino`.

## §F89.1 Pines y niveles

| Recurso | GPIO | Contrato |
|---|---|---|
| UART1 RX — R35D-B | 18 | Entrada, 9600 8N1 |
| UART1 TX — R35D-B | 17 | Salida, no se usa en operación normal |
| DIR RS-485 | 7 | Salida: **LOW = lectura**, HIGH = escritura |
| Cerradura | 15 | Salida **activo-alto**: HIGH = activado, LOW = reposo |
| LED rojo externo | 1 | Salida; ON = cerrado |
| LED verde externo | 2 | Salida; ON = apertura (3 s) |
| Pulsador | 9 | Entrada `INPUT_PULLUP`; LOW = pulsado |

- El LED verde integrado de la placa está en GPIO15 (macro `LED_GREEN` del
  variant) y **no** es el indicador de apertura: parpadea con la cerradura.
- `Serial1` se inicializa en `setup()`, después de `initVariant()`. El sketch no
  habilita el host USB ni reutiliza GPIO17/18 como control USB.

## §F89.2 Protocolo del lector

- Texto ASCII imprimible terminado en **CRLF** (`0D 0A`). **No es MODBUS.**
- El firmware cierra tramas por `\n` o por silencio de 120 ms, recorta CR/LF y
  rechaza bytes no imprimibles. `QR_MIN_LEN = 8`; **no** exige dos puntos.
- El texto se envía tal cual a `POST /api/v1/qr/validate`:
  ```json
  {"qr_text":"<texto leído>","device_id":"<chipId>"}
  ```
  Solo HTTP 200 inicia la apertura. No hay token hardcodeado.
- Mismo token: ignorado durante 2000 ms.

## §F89.3 Secuencia de cerradura

```text
GPIO15 HIGH 250 ms
125 × (HIGH 1 ms / LOW 1 ms)
30  × (HIGH 5 ms / LOW 5 ms)
GPIO15 LOW (reposo)
```

- Se ejecuta en una tarea FreeRTOS dedicada; no bloquea `loop()` ni TLS.
- `checkLock` (comando `check`) hace un pulso de 5 ms HIGH y no se solapa con
  una apertura.

## §F89.4 LEDs y pulsador

- Reposo: rojo ON, verde OFF.
- Apertura: rojo OFF, verde ON durante `OPEN_LED_MS` (3000); después vuelve a
  reposo.
- Diagnóstico de arranque por parpadeos del **rojo** (1 normal, 2 cuelgue SW,
  3 brownout), restaurando rojo fijo.
- GPIO21: identify en runtime; mantenido al arrancar ejecuta
  `factoryResetProvisioning()` (solo WiFi) y reinicia.

## §F89.5 Diagnóstico de rechazos

`POST /api/v1/devices/qr-rejected` conserva el cuerpo de FIX #1 y añade
`"fw":"r35d-prod"`:

```json
{"external_id":"<chipId>","len":12,"dots":0,
 "hex_head":"...","hex_tail":"...","fw":"r35d-prod"}
```

El endpoint lo acepta sin cambios (campo aditivo).

## §F89.6 Verificación

- Compilación: `arduino-cli compile --fqbn esp32:esp32:esp32s3usbotg`.
- Unit: `php api/tests/Unit/R35dProductionSketchTest.php`.
- Regresión: `cd api && bash bin/run-tests.sh` con 0 failures.
- Sin polling Tuya (F74/RF-87 y F78/RF-101 intactos).


# §F93 — Contratos de calibración y presencia

## §F93.1 `GET /dashboard-api/presence-calibrate/status?room_id=N`

Aditivo. Tuya conserva su forma. Con transporte Zigbee:

```json
{
  "room_id": 14,
  "transport": "ZIGBEE2MQTT",
  "device": {"id": 42, "external_id": "0xa4c1...", "label": "...", "transport": "ZIGBEE2MQTT", "online": true},
  "dp_caps": {"far_min": 15, "far_max": 950, "far_step": 15,
              "sens_min": 0, "sens_max": 9, "off_far": null,
              "target_scale": 1, "near_min": 0},
  "far_detection": 600,
  "near_detection": 60,
  "sensitivity": 7,
  "detection_delay_s": 0.1,
  "fading_time_s": 15,
  "presence_state": "presence",
  "target_distance_m": 2.4,
  "illuminance_value": 55,
  "mode": "ON",
  "effective_presence": "PRESENT",
  "settings": {"radar_sensitivity": 7, "minimum_range": 0.6, "maximum_range": 6,
               "detection_delay": 0.1, "fading_time": 15},
  "settings_at": "2026-10-28 10:00:00.123",
  "settings_age_seconds": 2,
  "stale": false,
  "saved": {"source": "dashboard-calib-zigbee", "calibrated_at": "...",
            "maximum_range": 6, "radar_sensitivity": 7}
}
```

`far_detection`/`near_detection` se expresan en **cm** para reutilizar el panel;
`settings` conserva las unidades del dispositivo. Si el último push tiene más de
300 s, `stale=true`, `presence_state` y `effective_presence` son `null` (el panel no
afirma presencia con una señal vieja).

## §F93.2 `POST /dashboard-api/presence-calibrate/set`

Cuerpo Zigbee (todos opcionales, al menos uno):

```json
{"room_id": 14, "persist": true,
 "far_detection": 600, "sensitivity": 7,
 "minimum_range_m": 0.6, "detection_delay_s": 0.1, "fading_time_s": 15}
```

Respuesta:

```json
{"ok": true, "applied": true, "persisted": true, "saved": {...},
 "warning": null, "published_at": "...", "commands": {"maximum_range": 6, "radar_sensitivity": 7},
 "status": { ...ver §F93.1... }}
```

- `400` parámetro inválido o sin parámetros.
- `502`/error de publicación: `ok=false`, `applied=false`.
- `applied=true` exige un evento nuevo con `meta.settings` coincidente.
- `persist=true` sin `applied` no guarda.

## §F93.3 `GET /api/v1/rooms/{id}/live`

Aditivo: `presence_decision` = última decisión radar auditada, o `null`.

```json
"presence_decision": {"state": "CANDIDATE_ABSENT", "raw": "ABSENT",
  "confirmed": false, "apply": false, "discard_reason": "candidate_absent",
  "reports": 1, "span_seconds": 0, "decided_at": "..."}
```

## §F93.4 Decisión radar

`apply = confirmed`. Estados: `UNKNOWN`, `CANDIDATE_PRESENT`, `PRESENT_CONFIRMED`,
`CANDIDATE_ABSENT`, `ABSENT_CONFIRMED`. `discard_reason` para candidatos:
`candidate`, `uncorroborated`, `candidate_absent`.

## §F93.5 Captura CLI (no es API)

```bash
php api/bin/sensor-capture.php --room=14 --duration=600
php api/bin/sensor-capture.php --mark=PUERTA_ABRE
php api/bin/sensor-capture.php --analyze=api/run/captures/14-....jsonl --mode=radar_only
```

JSONL: `{"type":"event"|"mark"|"session"|"session_end", ...}`. Solo lectura de BD;
sin MQTT ni Tuya.


# §F94 — Asistente de verificación de sensores

## §F94.1 Página

`GET /sensores` → HTML del asistente. Catálogo: `GET /assets/sensor-tests.json`.

## §F94.2 Contexto y eventos

`GET /dashboard-api/sensores/context?room_id=N`

```json
{"room": {"id": 14, "code": "almacenZigbee", "room_type_id": 1},
 "transport": "ZIGBEE2MQTT",
 "devices": {"presence": {...}, "proximity": {...}, "switch": {...}},
 "live": {"door_state": "...", "presence_state": "...", "presence_stale": false,
          "presence_decision": {...}|null, "...": "..."},
 "settings": {...}, "settings_at": "...", "settings_age_seconds": 3,
 "effects": {"visits": 0, "recordings": 0, "stays": 0, "access_events": 0,
             "anomalies": 0, "switch_on": 0},
 "events": [{"id": 1, "sensor": "PRESENCE", "value": "PRESENT", "applied": true,
             "discard_reason": null, "radar_state": "PRESENT_CONFIRMED"}]}
```

`GET /dashboard-api/sensores/events?room_id=N&limit=25` → últimos eventos + `live` +
`settings` (solo lectura local).

## §F94.3 Corrida y pasos

- `POST /dashboard-api/sensores/run/start` `{room_id, operator}` → `201 {run}`.
- `POST /dashboard-api/sensores/step/start` `{run_id, step_id, reset?}` → `{step}`.
  No reinicia un paso ya validado salvo `reset=true`.
- `POST /dashboard-api/sensores/step/check`
  `{run_id, step_id, override?, notes?}` →
  `{status, verdict:{status,reason,details}, evidence:{...}, summary:{...}, log_file}`.
  `override ∈ {PASS,FAIL,SKIP}` sustituye el resultado automático y conserva el original
  en `verdict.details.auto`.
- `POST /dashboard-api/sensores/run/finish` `{run_id}` → `{run}` con `summary`.
- `GET /dashboard-api/sensores/runs` → lista de resúmenes.
- `GET /dashboard-api/sensores/get?id=RUN` → corrida completa.
- `GET /dashboard-api/sensores/export?id=RUN&format=json|md` → descarga.

Errores: `400` parámetros, `404` corrida/paso/sala.

## §F94.4 Almacenamiento

`api/run/sensores/<run_id>.json` + `.jsonl`, permisos 0600, `run_id`
`^[A-Za-z0-9_-]{1,80}$`. Sin migración de BD y sin secretos.


# §F95 — API del flujo universal

## §F95.1 Preflight y salas

- `GET /dashboard-api/sensores/v2/rooms`
- `GET /dashboard-api/sensores/v2/preflight?room_id=N` → `room`, `devices`
  (proximity/presence/switch con `fresh`, `last_seen_age_seconds`, `model`,
  `door_polarity`, `switch_state`), `settings`, `live`, `issues`, `can_start`,
  `plan`, `active_attempt`.

## §F95.2 Corrida e intentos

- `POST .../v2/run/start` `{room_id, operator}` → `201 {run, plan}`.
- `POST .../v2/attempt/start` `{run_id, step_id}` → `201 {attempt}`;
  `409 attempt_in_progress`; `409 polarity_not_checked` para `door`.
- `POST .../v2/attempt/check` `{run_id, step_id, attempt_id, check_id, human?}` →
  `{status, verdict, attempt, summary}`; idempotente por `attempt_id`+`check_id`;
  `409 attempt_not_active`.
- `POST .../v2/attempt/cancel` `{run_id, step_id, attempt_id}`.
- `POST .../v2/run/finish` `{run_id}` → `{run}` con `verdict` y `soak`.
- `POST .../v2/run/soak` `{run_id}` → 422 `too_early` si <30 min; si no,
  `{soak, verdict}`.

## §F95.3 Acciones

- `POST .../v2/door/polarity` `{room_id, run_id?, physical:"CLOSED"|restore}`
  → `{polarity, raw, session_state, message}`; 422 si no hay evento fresco.
- `POST .../v2/radar/tune` `{run_id, step_id, attempt_id, phase:"inside"|"outside"}`
  → `{action, applied, settings, detected}`.
- `POST .../v2/switch/test` `{room_id, action:"ON"|"OFF"}` →
  `{ok, reported_state, pending_confirmation}`.

## §F95.4 Lectura e informes

- `GET .../v2/runs` · `GET .../v2/get?id=` · `GET .../v2/export?id=&format=json|md`
- `GET .../v2/events?room_id=N`

Estados de paso: `PENDING`, `IN_PROGRESS`, `PASS`, `FAIL`, `SKIP`, `UNVERIFIED`.
Veredicto: `CORRECT`, `WITH_RESERVES`, `REVIEW`, `INCOMPLETE`, `NOT_EVALUABLE`.

## §F96 — Llaves y fichas NFC

- `GET /api/v1/nfc-cards?status=&q=` → `{data:[card]}`.
- `POST /api/v1/nfc-cards` `{number, code, notes?}` → `201 {data:card}`;
  `409 nfc_number_exists|nfc_code_exists`.
- `PATCH /api/v1/nfc-cards/{id}` `{number?, notes?}`; `DELETE` desactiva.
- `GET /api/v1/keys?status=&owner_type=&worker_id=&role_id=&key_type=&q=`.
- `POST /api/v1/keys` `{label, owner_type, worker_id|role_id, key_type,
  valid_until, all_room_types, room_type_ids[], nfc_card_id?, notes?}` →
  `201 {data:key}`; QR incluye `qr_token` **solo en esta respuesta**.
- `GET/PATCH/DELETE /api/v1/keys/{id}`; `POST /api/v1/keys/{id}/qr` regenera el
  token (solo QR activo no caducado).
- `GET /api/v1/keys/defaults?worker_id=|role_id=` → `{room_type_ids, source}`.
- `POST /api/v1/keys/validate` `{qr_text|ficha_code, room_id?, device_id}` →
  `{allow, key_id, owner_type, worker_id, room_id, room_type_id, action}`.
- `GET /api/v1/keys/accesses?worker_id=&key_id=&result=&from=&to=`.
- `GET /api/v1/keys/{id}/accesses`.
- `/api/v1/qr/validate` y `/api/v1/workers/qr/validate` aceptan tokens `sub=key`.

Errores de llave: `key_expired`, `key_revoked`, `key_room_denied`,
`room_unresolved`, `already_inside`, `ficha_invalid`, `ficha_unassigned`.

### Diagnóstico serie del R35D-B

- Salida de `r35d-tag-probe.ino` por USB/UART0 a **115200**, DTR/RTS off.
- Por cada trama: `[TAG] seq`, `len`, `term` (`CRLF|CR|LF|NONE`), `HEX`, `ASCII`,
  `content` y una pista (`possible-EM-UID`, `possible-QR/text`, `unknown`).
- `[ALIVE] uptime`, `frames`, `bytes`, `heap` cada 5 s.
- No hay contrato HTTP: el sketch no llama a la API.

---

# F97 — Contratos de variantes ESP y canal de puerta

## Dispositivos

`GET /api/v1/devices`, `GET /api/v1/rooms/{id}/devices` y el detalle de pack
añaden, de forma aditiva:

```json
{"kind":"RPI","subtype":"IMAN","firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10"}
```

- `POST /api/v1/devices/register` y `POST /api/v1/rooms/{id}/devices` aceptan
  `subtype` para `kind=RPI`: `CERRADURA|IMAN`. Omitirlo equivale a `CERRADURA`.
- `PATCH /api/v1/devices/{id}` acepta `subtype`, pero el panel no lo ofrece
  para un RPI ya creado.
- Un subtipo no válido responde `422 subtype_invalid`.
- `POST /api/v1/factory-devices/{id}/claim` acepta `subtype`; sin él crea
  `CERRADURA`.

## Heartbeat

`POST /dashboard-api/device-heartbeat` acepta aditivamente:

```json
{"external_id":"<chip>","sub_kinds":["RPI","SCANNER","LOCK"],
 "firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10"}
```

Respuesta aditiva:

```json
{"ok":true,"has_pending_commands":false,
 "firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10","variant_mismatch":false}
```

`variant_mismatch` compara la variante declarada con el subtipo configurado.
No cambia el subtipo ni bloquea la operación.

## SSE de puerta para ESP-imán

`GET /dashboard-api/door-events?external_id=<chip>&since_id=<id>`
con `X-API-Key` de la credencial individual del ESP.

- `401` sin credencial válida.
- `403 device_mismatch` si `external_id` no es el del cliente.
- `403 variant_mismatch` si el dispositivo no es `RPI` + `IMAN`.
- `409 device_without_pack|room_not_found|door_sensor_unavailable` si falta la
  asociación o no hay `PROXIMITY` Zigbee en el pack.
- `200 text/event-stream` con:

```text
event: snapshot
data: {"protocol":1,"door_state":"CLOSED","last_event_id":123,"contiguous":true,
       "since_id":123,"sensor_external_id":"0x...","ts":"..."}

event: door
data: {"protocol":1,"event_id":124,"state":"OPEN",
       "occurred_at":"...","received_at":"..."}
```

`contiguous` es `false` si `since_id` es 0, mayor que el último id o si hay
eventos aplicados intermedios. El firmware no rearma con un snapshot no
contiguo. Si `state_source=event` y `since_id>0`, el servidor reproduce los
eventos aplicados perdidos (en orden) para reconstruir la transición. Con
`manual_confirm`/`invalidated` no se reenvía historia antigua.
# Contracts — Cerraduras Hotel

> **F92 — Estado**: aprobado; implementación en curso.
> **F91 — Estado**: contratos aprobados para provisión aislada, ingesta con ACK posterior a
> persistencia, presencia por radar y luz operativa. Implementación pendiente.
> **F90 — Estado**: software, paquete de despliegue y tres dispositivos emparejados en banco;
> mapping definitivo, caracterización funcional e integración pendientes.

---

# Fase 92: Contratos del estado de conectividad por transporte

## `GET /dashboard-api/device-status?room_id=N`

Sin cambios de forma; semántica actualizada:

- `tuya_cloud`: `true` solo para `transport=TUYA`, o para filas legacy `transport=NULL` con
  `kind` en `PRESENCE|PROXIMITY|SWITCH`.
- `state`: `online|offline|unknown` (se mantiene).
- `online`: `true|false|null` (se mantiene).
- Aditivo por dispositivo:
  - `liveness_source`: `camera_probe|zigbee_availability|zigbee_push|tuya_probe|tuya_push|
    esp32_heartbeat|none`.
  - `liveness_reason`: `not_probed|stale|no_signal|missing_mapping|quarantine|unknown_transport|
    null`.
- `online_probed_at` pasa a significar «última verificación de conectividad» para cámara/Zigbee
  (Tuya conserva su semántica).

## `POST /dashboard-api/ping-all-devices`

Cuerpo:

```json
{"device_ids":[1,2,3],"verify_tuya":true,"verify_cameras":true}
```

- `verify_tuya` (existente): solo afecta a dispositivos de categoría Tuya.
- `verify_cameras` (nuevo, default `false`): ejecuta la sonda RTSP de las cámaras indicadas.
- Resultado por dispositivo (misma forma, valores nuevos):
  - Zigbee: `checked_via="ZIGBEE"`, estado calculado sin red.
  - Cámara: `checked_via="CAMERA"`, `state` = `online|offline|unknown`.
  - Tuya: `checked_via="TUYA"` (solo categoría Tuya).
  - ESP32: `checked_via="PULL"|"HEARTBEAT"`.
- Ningún dispositivo con `transport` distinto de Tuya ejecuta `GET /v1.0/iot-03/devices/{id}`.

## Availability Zigbee

- Topic: `<base>/availability`, payload `online|offline`.
- Persistencia: `devices.online_state` (`1|0`) y `devices.online_probed_at` (UTC).
- No genera evento de dominio ni modifica `iot_sessions`.

## Sonda de cámara

- Entrada: `meta_json.rtsp_url`.
- Sin `rtsp_url`, con `meta.enabled=false` o URL inválida → `unknown`, sin red.
- Timeout máximo: 3 s por cámara; fallback TCP 2 s si `ffprobe` no está disponible.
- Las credenciales de la URL no se incluyen en logs, errores ni respuestas.

## Errores

- `400` si falta `device_ids`.
- Un fallo de sonda no es error HTTP: se devuelve `state="unknown"` con `error` descriptivo.
- No se crean rutas nuevas.

---

# Fase 91: Contratos de la integración Zigbee aislada

## Límite

Esta fase amplía de forma **aditiva** el contrato F90. No cambia la forma de las rutas públicas
existentes ni introduce polling Tuya. Zigbee2MQTT y Mosquitto siguen siendo locales; el panel y la
API no exponen el broker.

## Configuración

| Variable | Default | Regla |
|---|---|---|
| `ZIGBEE_INGRESS_ENABLED` | `false` | Solo `true`/`1` inicia el ingreso MQTT. |
| `ZIGBEE_MQTT_HOST` | `127.0.0.1` | Host del broker. |
| `ZIGBEE_MQTT_PORT` | `1883` | Entero 1–65535. |
| `ZIGBEE_MQTT_TOPIC_PREFIX` | `zigbee2mqtt` | Prefijo suscrito. |
| `ZIGBEE_MQTT_CLIENT_ID` | `cerraduras-zigbee-ingress` | Sesión persistente; una instancia por id. |
| `ZIGBEE_MQTT_USERNAME` / `ZIGBEE_MQTT_PASSWORD_FILE` | — | Credenciales fuera de Git; nunca en `argv` ni logs. |
| `ZIGBEE_MAP_FILE` | `config/zigbee2mqtt-devices.json` | Mapa v2; debe existir y validar al habilitar. |
| `ZIGBEE_SPOOL_DIR` | `run/zigbee-spool` | Fuera de Git, permisos `0700`. |
| `ZIGBEE_SPOOL_MAX_AGE_SECONDS` | `86400` | Antigüedad máxima antes de backpressure. |
| `ZIGBEE_SPOOL_MAX_FILES` | `10000` | Límite de pendientes. |
| `ZIGBEE_SPOOL_MAX_BYTES` | `268435456` | Límite de bytes pendientes. |
| `ZIGBEE_SWITCH_TIMEOUT_SECONDS` | `5` | Espera de confirmación de estado. |
| `ZIGBEE_SWITCH_MAX_ATTEMPTS` | `2` | Intentos acotados; nunca bucle. |
| `ZIGBEE_PRESENCE_STALE_SECONDS` | `180` | Frescura por defecto; configurable por tipo de sala. |

Sin `ZIGBEE_INGRESS_ENABLED=true`, ni el ingreso ni el consumidor de spool escriben en dominio.
El mapa ausente, vacío o inválido hace fallar el arranque antes de conectar.

## Mapa v2

El ejemplo F90 de `contact` queda **derogado** por invertir la semántica observada. El mapa v2 es:

```json
{
  "version": 2,
  "devices": {
    "zigbee2mqtt/almacen-zb-puerta": {
      "external_id": "0xc09b9efffef431fb",
      "entities": {
        "contact": {"sensor": "PROXIMITY", "values": {"true": "OPEN", "false": "CLOSED"}}
      }
    },
    "zigbee2mqtt/almacen-zb-presencia": {
      "external_id": "0xa4c138b2a3c49dbe",
      "entities": {
        "presence": {"sensor": "PRESENCE", "values": {"true": "PRESENT", "false": "ABSENT"}}
      }
    },
    "zigbee2mqtt/almacen-zb-luz": {
      "external_id": "0xf044d3fffecd9e8e",
      "entities": {
        "state": {"sensor": "SWITCH", "values": {"ON": "ON", "OFF": "OFF"}}
      }
    }
  }
}
```

Reglas:

- `version` obligatoria; `1` sigue admitido solo para `contact`/`occupancy` legacy.
- Cada topic declara `external_id` y una tabla exhaustiva `values`.
- `contact` → `PROXIMITY` (`OPEN|CLOSED`), `presence` → `PRESENCE` (`PRESENT|ABSENT`),
  `state` → `SWITCH` (`ON|OFF`). Un `state` mapeado a `PROXIMITY` en v2 es inválido.
- `availability` se registra como diagnóstico `online|offline`; no genera evento de dominio.
- Los topics `*-oficina` se rechazan en el mapa productivo.
- JSON inválido, >64 KiB, topic no mapeado, valor no mapeado o dispositivo desconocido se
  descartan con diagnóstico sin mutar estado.

## Spool de entrada

Cada registro es un JSON con este contrato:

```json
{
  "schema": 1,
  "topic": "zigbee2mqtt/almacen-zb-puerta",
  "payload": "{\"contact\":true,\"linkquality\":150}",
  "payload_sha256": "<sha256-hex>",
  "qos": 1,
  "dup": false,
  "received_at": "2026-10-27T09:00:00.000Z",
  "attempts": 0,
  "bootstrap": false
}
```

- `received_at` es UTC con milisegundos y se fija al persistir, no al procesar.
- `bootstrap=true` identifica un mensaje retenido/recuperado al arrancar: actualiza el último
  valor conocido y **no** crea una transición.
- La escritura es atómica (`tmp` + `fsync` + `rename`). El ACK QoS 1 se emite después.
- El consumidor mueve el registro a `processed/` solo tras el éxito del dominio; tras el límite de
  reintentos pasa a `quarantine/`.
- Antigüedad, número y bytes están acotados. Al superar un límite se deja de confirmar; no se
  descarta silenciosamente.
- El replay requiere confirmación, conserva el original y marca la copia para auditoría.
- Garantía declarada: at-least-once broker→spool; la deduplicación de dominio evita efectos
  duplicados. No se declara exactly-once.

## Evento canónico interno

### Puerta y presencia

```json
{
  "device_external_id": "0xc09b9efffef431fb",
  "sensor": "PROXIMITY",
  "value": "OPEN",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "2026-10-27T09:00:00.000Z",
  "source_event_id": "z2m-<sha256-topic-payload-entity-received_at>",
  "meta": {
    "source": "zigbee2mqtt",
    "topic": "zigbee2mqtt/almacen-zb-puerta",
    "entity": "contact",
    "bootstrap": false
  }
}
```

- `source_event_id` incluye `received_at` con ms para no colapsar una transición real posterior.
  La idempotencia sigue en `IotSessionService`.
- `meta.bootstrap=true` no genera transición.
- `provider` es siempre `ZIGBEE2MQTT`.

### Luz

```json
{
  "device_external_id": "0xf044d3fffecd9e8e",
  "sensor": "SWITCH",
  "value": "ON",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "2026-10-27T09:00:00.000Z",
  "source_event_id": "z2m-<sha256>",
  "meta": {"source": "zigbee2mqtt", "topic": "zigbee2mqtt/almacen-zb-luz", "entity": "state"}
}
```

El evento `SWITCH` actualiza el estado confirmado del dispositivo y notifica al panel; no entra en
la máquina de estados de puerta/presencia ni crea visitas.

## Decisión de presencia

La API y la auditoría exponen de forma aditiva:

```json
{
  "mode": "camera_fusion|radar_door|radar_only_shadow|radar_only|mixed",
  "raw": "PRESENT|ABSENT|UNKNOWN",
  "state": "UNKNOWN|CANDIDATE_PRESENT|PRESENT_CONFIRMED|CANDIDATE_ABSENT|ABSENT_CONFIRMED",
  "confirmed": true,
  "evidence_score": 8,
  "reports": 4,
  "span_seconds": 7.2,
  "door_corroborated": false,
  "stale": false,
  "discard_reason": "uncorroborated|candidate|stale|null",
  "decided_at": "2026-10-27T09:00:07.200Z",
  "shadow": {
    "state": "PRESENT_CONFIRMED",
    "confirmed": true,
    "disagrees": false
  }
}
```

`shadow` solo aparece en `radar_only_shadow`. Solo `state=PRESENT_CONFIRMED` y `confirmed=true`
pueden generar `EV_PRESENT` en modos radar.

## Columnas de configuración

Añadidas de forma aditiva a `room_types`:

| Columna | Default | Regla |
|---|---|---|
| `presence_mode` | `camera_fusion` | Enum de los cuatro modos. |
| `presence_confirm_reports` | `3` | 1–20. |
| `presence_confirm_window_seconds` | `12` | 1–300. |
| `presence_min_span_seconds` | `6` | 0–300. |
| `presence_hold_seconds` | `20` | 0–600. |
| `presence_absent_reports` | `3` | 1–20. |
| `presence_absent_window_seconds` | `30` | 1–600. |
| `presence_door_window_seconds` | `90` | 0–600. |
| `presence_stale_seconds` | `180` | 30–86400. |

`almacenZigbee` se provisiona con `mixed`. `radar_only` requiere aprobación explícita tras la
aceptación.

## API aditiva

### Dispositivos y panel

- `GET /api/v1/devices`, `GET /api/v1/rooms/{id}/devices`, pack detail y
  `GET /dashboard-api/device-status` incluyen:
  - `transport`: `TUYA|ZIGBEE2MQTT|LOCAL|SIMULATED|UNKNOWN`.
  - `integration_status`: `{status, mapping_configured, last_signal_at,
    last_signal_age_seconds, reason}`.
- `POST /api/v1/devices/register` acepta `transport` opcional; default `UNKNOWN`.
- `PATCH /api/v1/devices/{id}` acepta `transport`.
- `GET/POST/PATCH /api/v1/rooms` y `POST /api/v1/rooms/{id}/apply-pack/{pack_id}` no cambian de
  forma. El panel usa `apply-pack`, no un `PATCH` de `pack_id`.

### Estado del almacén

`GET /almacen-api/state` añade:

```json
{
  "live": {
    "presence_decision": { "...": "contrato anterior" },
    "switch": {
      "state": "ON|OFF|UNKNOWN",
      "state_at": "2026-10-27T09:00:00.000Z",
      "transport": "ZIGBEE2MQTT",
      "confirmed": true,
      "pending_command": null
    }
  },
  "buffer": {
    "pending": 0,
    "quarantined": 0,
    "oldest_age_seconds": 0,
    "last_received_at": "2026-10-27T09:00:00.000Z",
    "last_processed_at": "2026-10-27T09:00:00.500Z"
  },
  "devices": [
    {"id": 1, "transport": "ZIGBEE2MQTT", "integration_status": {"status": "operational"}}
  ]
}
```

Los campos son aditivos; los clientes existentes ignoran lo que no conocen. El SSE incluye
`presence_decision`, `switch` y `buffer` en su fingerprint sin incluir edades que cambian cada
segundo.

## Control de luz

`POST /almacen-api/switch`

Request:

```json
{"state": "ON"}
```

- Resuelve el único `SWITCH` del pack de la sala activa.
- Usa el gateway del `transport` del dispositivo.
- Autorización: la misma que `POST /almacen-api/door/open`.
- Respuestas:
  - `200 {ok:true, state:"ON", confirmed:true, command_id}` cuando el estado ya está confirmado.
  - `202 {ok:true, state:"ON", confirmed:false, command_id}` cuando la orden se publicó y queda
    pendiente de confirmación.
  - `404` si la sala no tiene `SWITCH`.
  - `409` si el transporte no soporta control.
  - `503` si el transporte falla al publicar.
- No acepta `TOGGLE`. No hace polling. Un timeout deja la orden `unconfirmed` y se refleja en
  `pending_command`.

## Errores y diagnóstico

- El ingreso no responde por HTTP; registra métricas y estado en `api/run/zigbee-ingress-status.json`
  (sin secretos).
- El consumidor registra contadores de recibidos, procesados, descartados, duplicados,
  cuarentena, antigüedad y última entrega.
- Los motivos de descarte son estables y consultables: `unmapped_topic`, `unmapped_entity`,
  `unmapped_value`, `unknown_device`, `kind_mismatch`, `bootstrap`, `stale`, `uncorroborated`,
  `candidate`, `quarantine`.
- Ningún diagnóstico expone credenciales, payload completo de configuración ni claves de red.

## Endurecimiento del canal local (F91)

- `ALMACEN_MOTION_TOKEN` (vacío por defecto): si está configurado, `POST /almacen-api/motion`
  exige `X-Almacen-Motion-Token` y responde `403 motion_forbidden` si falta o no coincide.
- Sin token, solo se admite una petición directa desde `127.0.0.1`/`::1` sin
  `X-Forwarded-For`/`X-Real-IP`; en caso contrario `403 motion_auth_required`. Con reverse proxy
  debe configurarse el token.
- El spool usa directorios `0700` y ficheros `0600`. `--requeue` exige `--yes` y escribe
  `replay.log` con origen, destino, usuario y hash.
- Las credenciales MQTT no se pasan como argumentos ni se escriben en mapas, spool o logs.

## Compatibilidad y rollback

- El contrato F90 sigue válido para el worker legacy; F91 lo sustituye por ingreso con ACK
  posterior a persistencia.
- Desactivar un dispositivo Zigbee es retirar su entrada del mapa y su gateway de salida; no se
  borran auditoría, spool ni topología.
- Restaurar Tuya para un rol no cambia rutas ni cuerpos públicos.
- No se modifica `/live`, SSE, QR, reglas de salida ni el almacén existente salvo los campos
  aditivos indicados.

# Fase 90: Contrato del consumidor MQTT local

## Límite de contrato

Zigbee2MQTT publica en Mosquitto y un worker PHP opcional consume mediante `mosquitto_sub`. No se
publica ruta HTTP. El worker está **desactivado por defecto**; esta fase no instala ni inicia broker,
Zigbee2MQTT, systemd ni hardware. El prefijo/topic del fabricante se configura tras recibir los
equipos; no se codifican topics ni payloads de SNZB.

### Configuración del proceso

| Variable | Default | Regla |
|---|---|---|
| `ZIGBEE_MQTT_ENABLED` | `false` | Solo `true`/`1` habilita el consumo continuo. |
| `ZIGBEE_MQTT_HOST` | `127.0.0.1` | Host del broker local; sin conexión si el worker no está habilitado. |
| `ZIGBEE_MQTT_PORT` | `1883` | Entero 1–65535. |
| `ZIGBEE_MQTT_TOPIC_PREFIX` | `zigbee2mqtt` | Prefijo MQTT suscrito como `<prefix>/#`. |
| `ZIGBEE_MQTT_CLIENT_ID` | `cerraduras-zigbee-consumer` | Identificador de sesión persistente MQTT; una instancia activa por id. |
| `ZIGBEE_MQTT_MAP_FILE` | `config/zigbee2mqtt-devices.json` | Ruta JSON local; debe existir y validar al habilitar. |
| `MOSQUITTO_SUB_BIN` | `mosquitto_sub` | Cliente de línea de comandos Mosquitto >=1.6, validado solo al habilitar. |

El archivo de ejemplo `api/config/zigbee2mqtt-devices.example.json` tiene `devices` vacío y es solo
plantilla. Para habilitar consumo el mapa debe tener al menos un dispositivo; vacío o ausente falla
antes de conectar a MQTT/BD. Una entrada real declara el topic base y el `external_id` ya registrado:

```json
{
  "devices": {
    "zigbee2mqtt/<topic-descubierto>": {
      "external_id": "<external_id-registrado>",
      "entities": {
        "contact": {"sensor": "PROXIMITY", "values": {"true": "CLOSED", "false": "OPEN"}},
        "occupancy": {"sensor": "PRESENCE", "values": {"true": "PRESENT", "false": "ABSENT"}},
        "state": {"sensor": "PROXIMITY", "values": {"ON": "OPEN", "OFF": "CLOSED"}}
      }
    }
  }
}
```

Los valores del ejemplo son ilustrativos y solo son efectivos si se declaran por dispositivo; no
son defaults ni afirman semántica de un modelo. Cada entidad permitida debe declarar `sensor` y
tabla completa `values`; no se aceptan propiedades fuera de `contact`, `occupancy`, `state` ni
valores fuera del dominio (`PROXIMITY`: `OPEN|CLOSED`; `PRESENCE`: `PRESENT|ABSENT`). El parser
acepta valores JSON escalares solamente. `availability` en `<topic-base>/availability` admite
`online|offline` como diagnóstico y nunca genera evento de dominio. JSON inválido, >64 KiB, topic
no mapeado, property/value no mapeado o dispositivo desconocido se descarta sin mutación.

No se configuran credenciales de broker, TLS ni ACL en esta fase; antes de desplegar fuera del host/red de
confianza deben aprobarse junto con la ubicación definitiva del broker. No almacenar credenciales
en el mapa ni pasar datos sensibles como argumentos de proceso.

## Entrada canónica interna prevista

El adaptador solo podrá invocar el punto de entrada existente del dominio con un evento
normalizado equivalente a:

```json
{
  "device_external_id": "<identidad-descubierta>",
  "sensor": "PROXIMITY|PRESENCE",
  "value": "OPEN|CLOSED|PRESENT|ABSENT",
  "provider": "ZIGBEE2MQTT",
  "occurred_at": "<hora-de-recepción-ISO-8601-UTC-ms>",
  "source_event_id": "z2m-<sha256-topic-payload-entity-reception-second>",
  "meta": {
    "source": "zigbee2mqtt",
    "topic": "<topic-base>"
  }
}
```

- El mensaje de entrada se normaliza en cero o más eventos; cada entidad mapeada genera a lo sumo
  un evento. Hora de recepción UTC se usa como `occurred_at`, ya que no se presupone timestamp.
- `source_event_id` es SHA-256 determinista sobre topic, payload original, entidad y segundo de
  recepción UTC, prefijado `z2m-` (longitud <128). Reentregas en el mismo segundo colapsan; una
  transición posterior al mismo valor tiene identidad nueva. La huella del dominio sigue siendo
  la defensa contra duplicados dentro del segundo.
- La resolución de `device_external_id` sigue `device → pack → room`; el worker exige que `kind`
  registrado sea compatible con el sensor canónico y descarta el mapeo incompatible.
- `meta` conserva fuente/topic/entidad/valor mapeado, no el payload entero; el evento raw completo
  no se guarda en `presence_events`.
- `IotSessionService` mantiene sus garantías existentes: auditoría de todo evento, dedupe,
  orden temporal y descarte sin reversión de estado.
- API HTTP y worker reutilizan la fábrica de dominio compartida y conservan sus efectos post-commit.
  El worker no agrega clientes/lecturas REST Tuya; los actuadores ya configurados en Tuya siguen
  sujetos al comportamiento existente del servicio durante la coexistencia.
- El único proveedor nuevo es `ZIGBEE2MQTT` en `presence_events.provider` (migración aditiva).
- No existe contrato de polling de Tuya. Los dispositivos no migrados pueden seguir usando su
  ruta Tuya temporal; los migrados reciben eventos MQTT push.
- No cambia la forma de ninguna respuesta/ruta pública (`/live`, SSE, presencia, QR, almacén).

### Interfaz de prueba sin transporte

`php api/bin/zigbee-mqtt-worker.php --stdin --dry-run` consume líneas `topic<TAB>payload`, ejecuta
el mismo parser/mapa y emite solo eventos normalizados a stdout. No abre socket, no conecta PDO,
no requiere `mosquitto_sub` y no llama Tuya. El worker normal sin `--stdin` valida el flag disabled
antes de iniciar dependencias de transporte/BD.

### Reintento de transporte

El proceso vigila la salida de `mosquitto_sub`; al terminar/rechazar conexión espera backoff
determinista `min(2^(fallo-1), 30)` s y vuelve a ejecutarlo. El límite de 30 s evita ciclos rápidos;
fallos de parsing individuales no reinician MQTT. La policy se expone como función pura para tests.
La suscripción usa QoS 1 y sesión persistente (`-c` + client id); una instancia por id. El CLI puede
ACKear antes del commit de dominio: si PDO falla después del ACK, el evento no se puede recuperar de
la cola y requiere reconciliación. No se declara atomicidad entre broker y BD.

## Compatibilidad y rollback

La forma de `/live`, SSE, QR y reglas de salida no cambia en esta fase de software. Cada
migración futura debe poder desactivar solo la fuente Zigbee del dispositivo afectado y restaurar
la fuente Tuya anterior, conservando la evidencia recibida y el vínculo canónico.

## Contrato del paquete de despliegue aislado (F90)

### Límite

`deploy/zigbee/` es un proyecto Compose autónomo para Mosquitto y Zigbee2MQTT. No publica rutas
HTTP de la aplicación, no se integra en `start-all.sh`/`stop-all.sh`, no crea units systemd y no
se ejecuta en `oficina` como parte de esta entrega. Su salida pública es el propio paquete y su
README; no hay endpoint ni comando administrativo nuevo de la API hotelera.

### Variables de entorno

Todas viven en `deploy/zigbee/.env` (ignorado por Git) y se documentan en `.env.example` con
placeholders inválidos. No se admiten valores reales en el repositorio.

| Variable | Obligatoria | Default | Regla |
|---|---|---|---|
| `COMPOSE_PROJECT_NAME` | sí | — | Nombre único; usado por todos los comandos. |
| `MOSQUITTO_IMAGE` | sí | — | Imagen con tag o digest fijo; prohibido `latest`. |
| `Z2M_IMAGE` | sí | — | Imagen con tag o digest fijo; prohibido `latest`. |
| `MQTT_HOST_PORT` | sí | `1883` | Puerto host 1–65535, publicado solo en loopback. |
| `Z2M_UI_HOST_PORT` | sí | `8080` | Puerto host 1–65535, publicado solo en loopback. |
| `MQTT_USERNAME` | sí | — | Usuario MQTT no vacío. |
| `MQTT_PASSWORD` | sí | — | Secreto fuera de Git; el placeholder de ejemplo es inválido. |
| `ZIGBEE_ADAPTER_HOST` | sí | — | Host/IP del adaptador TCP; no se cablea ninguna IP. |
| `ZIGBEE_ADAPTER_PORT` | sí | `6638` | Puerto TCP del adaptador, 1–65535. |
| `MOSQUITTO_UID` / `MOSQUITTO_GID` | sí | `1883` / `1883` | Entero no `0`; inicial a confirmar con la imagen fijada. |
| `Z2M_UID` / `Z2M_GID` | sí | `1000` / `1000` | Entero no `0`; inicial a confirmar con la imagen fijada. |
| `TZ` | no | `UTC` | Zona horaria IANA de los contenedores. |
| `MIN_FREE_DISK_MB` | no | `2048` | Umbral de preflight para el directorio de datos. |
| `MOSQUITTO_CPUS` / `MOSQUITTO_MEM_LIMIT` | no | `1.0` / `256m` | Límites del broker. |
| `Z2M_CPUS` / `Z2M_MEM_LIMIT` | no | `1.0` / `512m` | Límites de Zigbee2MQTT. |

`deploy.sh` aborta si falta una variable obligatoria, si una imagen es `latest`, si el password
sigue siendo el placeholder, si el adaptador es el placeholder o si una plantilla/fichero de
contraseñas no existe. No imprime valores secretos.

### Invariantes del Compose

- `services` contiene exactamente `mosquitto` y `zigbee2mqtt`; el proyecto solo se invoca con
  `-p "$COMPOSE_PROJECT_NAME"`.
- Puertos publicados por defecto: `"127.0.0.1:${MQTT_HOST_PORT}:1883"` y
  `"127.0.0.1:${Z2M_UI_HOST_PORT}:8080"`.
- `restart: unless-stopped`, `cap_drop: [ALL]`, `no-new-privileges`, límites de CPU/memoria/PIDs,
  logs `json-file` con rotación, `read_only: true` y `tmpfs` mínimos.
- `user: "${MOSQUITTO_UID:-1883}:${MOSQUITTO_GID:-1883}"` y
  `user: "${Z2M_UID:-1000}:${Z2M_GID:-1000}"`; nunca `root` ni UID/GID `0`.
- Prohibidos: modo privilegiado, red del host, namespaces PID/red del host y montajes de `/`,
  `/dev`, socket Docker o home completo.
- Los únicos bind mounts son: configuración Mosquitto en solo lectura,
  `./data/mosquitto/data`, y `./data/zigbee2mqtt`.
- Healthchecks propios: Mosquitto responde en su listener; Zigbee2MQTT responde en su UI local.
  No se usan healthchecks que muten datos de dominio.

### Contrato de las plantillas

`mosquitto/mosquitto.conf.example` declara `persistence true`, autenticación obligatoria,
`password_file /run/secrets/mqtt_passwd`, listener interno y `log_dest stdout`.

`zigbee2mqtt/configuration.yaml.example` declara:

```yaml
permit_join: false
mqtt:
  server: mqtt://mosquitto:1883
serial:
  adapter: ember
  port: tcp://${ZIGBEE_ADAPTER_HOST}:${ZIGBEE_ADAPTER_PORT}
  baudrate: 115200
  rtscts: false
frontend:
  port: 8080
  host: 0.0.0.0
```

`host: 0.0.0.0` es solo dentro del contenedor; la publicación en el host sigue siendo loopback.
No se incluyen modelos, entidades ni topics de dispositivos. `permit_join` debe permanecer en
`false` salvo emparejamiento explícito y temporal del operador.

### Contrato de los scripts

Todos usan `set -eu`, resuelven su raíz desde su propio directorio y no dependen del directorio
de trabajo actual. Todos aceptan opcionalmente `--env-file <ruta>` donde aplica y nunca imprimen
valores de secretos. Códigos: `0` éxito, `1` validación/entorno, `2` uso incorrecto.

- `preflight.sh`: solo lectura. Comprueba Docker y Compose v2, espacio libre, puertos host,
  TCP del adaptador, colisión de proyecto, UID/GID numéricos no-root y propietarios esperados de
  `data/`/`passwd`. Falla cerrado; no instala, no reinicia ni modifica propietarios.
- `deploy.sh`: valida `.env`, imágenes, plantillas, contraseñas y UID/GID; ejecuta preflight;
  como root crea/ajusta directorios 700 con owner configurado y `passwd` `0400`; sin root valida
  que ya lo sean o aborta. Copia plantillas solo si faltan y renderiza la configuración inicial
  de Zigbee sin sobrescribirla; lanza únicamente `docker compose -p <proyecto> up -d`. No imprime
  secretos.
- `verify.sh`: consulta estado/salud, listeners, hace una publicación/suscripción MQTT temporal
  en un topic de verificación con QoS 1 y revisa logs recientes contra el secreto. No modifica el
  sistema ni reinicia servicios.
- `backup.sh [--output-dir DIR]`: crea `zigbee-backup-<UTC>.tar.gz` y `.sha256` con permisos
  restrictivos; incluye `data/zigbee2mqtt` y la configuración Mosquitto. No imprime contenido.
- `restore.sh <archivo.tar.gz> <destino-nuevo>`: valida hash si existe, rechaza rutas absolutas o
  `..`, exige confirmación explícita y extrae solo en un destino nuevo. No toca datos vivos ni
  ejecuta `chown`; advierte de reajustar los propietarios de `data/` a los UID/GID configurados.
- `rollback.sh [--yes]`: ejecuta el `down` del proyecto Compose y conserva volúmenes/datos. La
  eliminación de datos queda fuera del comportamiento por defecto.

### Formato de backup

El archivo contiene rutas relativas (`data/zigbee2mqtt/...`, `data/mosquitto/config/...`) y
puede incluir `secret.yaml`, `database.db`, `configuration.yaml`, `coordinator_backup.json` y el
fichero de contraseñas. Por ello el directorio `backups/` y los archivos `*.tar.gz`/`*.sha256`
están ignorados por Git. El hash se calcula sobre el archivo comprimido; el restore verifica el
hash cuando el `.sha256` acompañante existe.

## Entidades MQTT observadas en el banco (F90, 2026-10-26)

Este bloque es **evidencia de lo observado**, no el mapping definitivo del worker. La integración
en el dominio sigue pendiente y no se ha añadido ninguna ruta HTTP nueva.

| Dispositivo | Topic de estado | Entidades y semántica observada |
|---|---|---|
| `puerta-oficina` | `zigbee2mqtt/puerta-oficina` | `contact=false` cerrado, `contact=true` abierto; `tamper` tapa; `battery`, `battery_low`, `voltage`, `linkquality`, `update` |
| `presencia-oficina` | `zigbee2mqtt/presencia-oficina` | `presence` booleano; `illuminance` lx; `target_distance` m (0 en todas las muestras); `radar_sensitivity`, `minimum_range`, `maximum_range`, `detection_delay`, `fading_time`, `linkquality` |
| `luz-oficina` | `zigbee2mqtt/luz-oficina` | `state` `ON`/`OFF`; `power_on_behavior` `off|on|toggle|previous`; `linkquality`, `update` |

Topics de comando/consulta:

- Relé: `zigbee2mqtt/luz-oficina/set` con `{"state":"ON"}` o `{"state":"OFF"}`. La respuesta de
  estado llega por el topic de estado; un `PUBACK` no prueba cambio físico.
- Sensores: `zigbee2mqtt/<friendly_name>/get` para atributos que lo admitan; no se asume que
  `contact` o `presence` sean consultables (la ficha Z2M indica que no lo son).
- Disponibilidad: `zigbee2mqtt/<friendly_name>/availability` (`online`/`offline`), diagnóstico;
  no equivale a ausencia física.
- Emparejamiento: `zigbee2mqtt/bridge/request/permit_join` con `{"time":254}` para abrir y
  `{"time":0}` para cerrar; renombrado con `zigbee2mqtt/bridge/request/device/rename`.

El contrato de integración definitivo (mapping a `PROXIMITY`/`PRESENCE`/`SWITCH`, deduplicación,
orden y entrega al `IotSessionService`) se aprobará tras la caracterización y no se deduce de
esta tabla.

# Fase 1: Robustez firmware ESP32 QR Reader

## Endpoints usados por el ESP32

Estos contratos ya existen en la API. Se documentan aquí solo para referencia.

### 1. Validación QR
```
POST /api/v1/qr/validate
Header:  X-API-Key: <API_KEY>
Header:  Content-Type: application/json
Body:    {"qr_text":"<token>","device_id":"<chipId>"}
Response 200: {"allow":true,"stay_id":<int>,"room_id":<int>,"action":"open"}
Response 403: {"error":{"code":"qr_invalid_signature|qr_expired|...","message":"..."}}
```

### 2. Health check
```
GET /api/v1/health
Response 200: {"status":"ok"}
```

#### 2.1 Deep health check
```
GET /api/v1/health/deep
Response 200: {
  "status": "healthy|degraded",
  "time": "<iso8601-utc-ms>",
  "checks": {
    "database":      {"status":"ok|error", ...},
    "outbox_failed": {"status":"ok|warning","count":<int>,"note":"<string|null>"},
    "outbox_dead":   {"status":"ok|warning","count":<int>,"note":"<string|null>"},
    "workers":       {"<nombre>":"running|stopped"},
    "ws_vb6":        "reachable|unreachable",
    "battery":       {"status":"ok|warning|error", ...},
    "circuit_breaker": { ... }
  }
}
```

- `outbox_failed`: items `FAILED` con más de 1 h sin resolverse (reintentables). Si `count > 0`,
  `status='warning'` y el chequeo **degrada** el servicio (`overall.status='degraded'`).
- `outbox_dead` (N6 / RF-60): items en la cola muerta (`status='DEAD'`, venenos 4xx que nunca se
  aceptarán). `status='ok'` si `count == 0`, `'warning'` si `count > 0`. Es **informativo**: no
  altera `allOk` y por tanto **no degrada** `overall.status`. El `note` indica
  `"<N> mensajes en cola muerta; reintentar desde el panel"`.
- El endpoint siempre responde HTTP 200; la salud se expresa en el campo `status`.

### 2.2 Reintento manual de un item de outbox
```
POST /admin/outbox/{id}/retry
Response 200: {"retried":true}
Response 404: {"error":{"code":"not_found","message":"Outbox item not found"}}
```

- Acepta cualquier item (`PENDING`, `FAILED` o `DEAD`): reinicia `status='PENDING'`, `attempts=0`,
  `last_error=NULL`, `next_attempt_at=now`. Es la vía de recuperación de la cola muerta.

### 3. Device heartbeat
```
POST /dashboard-api/device-heartbeat
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>","sub_kinds":["RPI","SCANNER","LOCK"]}
Response 200: {"ok":true,"has_pending_commands":false}
```

### 4. Blink light (solo en WiFi nueva)
```
POST /dashboard-api/blink-light
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>"}
Response 200: {"ok":true}
```

### 5. Identify button
```
POST /api/v1/devices/identify
Header:  X-API-Key: <API_KEY>
Header:  Content-Type: application/json
Body:    {"external_id":"<chipId>","state":true|false}
Response 200: {"ok":true}
```

### 6. Pending commands (F33)
```
GET /dashboard-api/pending-command?external_id=<chipId>
Response 200: {"id":<int>,"command":"check",...}
```

### 7. Command result (F33)
```
POST /dashboard-api/command-result
Header:  Content-Type: application/json
Body:    {"command_id":<int>,"external_id":"<chipId>","results":{"RPI":true,"SCANNER":true|false,"LOCK":true|false}}
Response 200: {"ok":true}
```

## Contratos internos del firmware

### Variables de configuración (sin cambios)
- `API_BASE_URL` = `"http://92.113.151.136:8080"`
- `API_KEY` = `"<API_KEY>"`
- `RELAY_PIN` = 16, `OPEN_DURATION_MS` = 3000
- `LED_PIN` = 2, `LED_ON_MS` = 4500
- `IDENTIFY_PIN` = 4
- Heartbeat cada 30000ms

### Variables globales nuevas (no expuestas externamente)
| Variable | Tipo | Default |
|----------|------|---------|
| `relayOffAt` | `unsigned long` | `0` |
| `relayPulsing` | `bool` | `false` |
| `ledOffAt` | `unsigned long` | `0` |
| `wifiDownSince` | `unsigned long` | `0` |

### Watchdog
- Timeout: 60 segundos
- Librería: `esp_task_wdt.h` (incluida en ESP32 Arduino core)
- Configuración inicial en `setup()`. La firma de `esp_task_wdt_init()` cambió entre cores:
  - Core ≥3 (IDF 5.x): `esp_task_wdt_config_t{timeout_ms=60000, idle_core_mask=0, trigger_panic=true}` → `esp_task_wdt_init(&cfg)` (timeout 60s, reinicio automático al expirar).
  - Core 2.x legado (IDF 4.x): `esp_task_wdt_init(60, true)`.
  - El sketch usa un `#if ESP_ARDUINO_VERSION_MAJOR >= 3` para cubrir ambos.
- `esp_task_wdt_reset()` — llamado al inicio de cada `loop()`

---

# Fase 35: Detección de anomalías en el flujo de sensores

## 1. Tipos de anomalía (enum)

| Código | Nombre | Severidad | Disparador |
|--------|--------|-----------|------------|
| `A1` | `presence_without_door_open` | `HIGH` | PRESENCE=PRESENT sin PROXIMITY=OPEN previo |
| `A2` | `presence_without_stay` | `HIGH` | PRESENCE=PRESENT en room sin stay activo |
| `A3` | `door_open_without_qr` | `CRITICAL` | PROXIMITY=OPEN sin QR validado ni stay |
| `A4` | `presence_without_door_activity` | `HIGH` | PRESENCE prolongada sin eventos de puerta |
| `A5` | `exited_without_door_open` | `MEDIUM` | stay → EXITED sin PROXIMITY=OPEN de salida |
| `A6` | `presence_after_exit` | `HIGH` | PRESENCE tras stay EXITED |
| `A7` | `door_open_without_presence` | `MEDIUM` | door OPEN + absence sostenida >120s |
| `A8` | `sensor_flapping` | `LOW` | ≥5 transiciones del mismo sensor en 30s |

## 2. Estados de anomalía

| Estado | Significado | Transiciones válidas |
|--------|-------------|---------------------|
| `OPEN` | Detectada, no revisada | → `ACKNOWLEDGED`, → `DISMISSED` (auto) |
| `ACKNOWLEDGED` | Revisada por un operador | → `DISMISSED` (auto) |
| `DISMISSED` | Cerrada (condición resuelta o reconocida y resuelta) | terminal |

## 3. API endpoints

### 3.1 Listar anomalías

```
GET /api/v1/anomalies
Header: X-API-Key: <ADMIN-CLI>
Query params:
  room_id     (int, optional)    — filtrar por habitación
  anomaly_type (string, optional) — filtrar por tipo (A1..A8)
  severity    (string, optional) — LOW, MEDIUM, HIGH, CRITICAL
  status      (string, optional) — OPEN, ACKNOWLEDGED, DISMISSED (default: OPEN)
  limit       (int, default 50)
  offset      (int, default 0)

Response 200:
{
    "data": [
        {
            "id": 42,
            "room_id": 3,
            "room_code": "101",
            "stay_id": 15,
            "anomaly_type": "A1",
            "severity": "HIGH",
            "status": "OPEN",
            "context_data": {
                "door_state": "CLOSED",
                "presence_state": "PRESENT",
                "stay_status": "OCCUPIED",
                "first_entry_at": "2026-07-25T10:00:00.000Z",
                "last_open_at": null
            },
            "detected_at": "2026-07-25T10:30:00.000Z",
            "acknowledged_at": null,
            "acknowledged_by": null,
            "dismissed_at": null,
            "dismissed_by": null
        }
    ],
    "meta": {
        "total": 1,
        "limit": 50,
        "offset": 0
    }
}
```

### 3.2 Reconocer anomalía

```
POST /api/v1/anomalies/{id}/acknowledge
Header: X-API-Key: <ADMIN-CLI>
Body: (opcional) {"actor": "operador@hotel.com"}

Response 200:
{
    "ok": true,
    "anomaly": { ... }  // anomalía con status=ACKNOWLEDGED
}

Response 404:
{"error":{"code":"anomaly_not_found","message":"Anomaly not found"}}

Response 409:
{"error":{"code":"anomaly_not_open","message":"Anomaly is not in OPEN status"}}
```

### 3.3 Anomalías en RoomLive

El endpoint existente `GET /api/v1/rooms/{id}/live` incluye anomalías activas. Ver §6 del design.

### 3.4 Dismiss automático

No tiene endpoint público. El worker `anomaly-scanner.php` evalúa periódicamente y transiciona `OPEN → DISMISSED` cuando la condición deja de cumplirse.

## 4. Contratos internos

### 4.1 `AnomalyDetector` (interfaz PHP)

```php
interface AnomalyDetector {
    /**
     * @return AnomalyResult|null — null si no se detecta anomalía
     */
    public function detect(
        IotSession $session,
        PresenceEvent $trigger,
        ?Stay $stay
    ): ?AnomalyResult;
}
```

### 4.2 `AnomalyResult` (DTO)

```php
class AnomalyResult {
    public function __construct(
        public readonly string $type,        // 'A1'..'A8'
        public readonly string $severity,    // 'LOW','MEDIUM','HIGH','CRITICAL'
        public readonly array  $contextData, // snapshot del estado IoT
    ) {}
}
```

### 4.3 `AnomalyService` (interfaz)

```php
interface AnomalyServiceInterface {
    /** Evalúa y persiste anomalías disparadas por un evento de sensor */
    public function detectAndPersist(
        IotSession $session,
        PresenceEvent $trigger,
        ?Stay $stay
    ): array; // retorna Anomaly[] creadas

    /** Marca anomalía como reconocida por un operador */
    public function acknowledge(int $anomalyId, string $actor): void;

    /** Cierra automáticamente anomalías cuya condición ya no se cumple */
    public function autoResolve(int $roomId): void;

    /** Lista anomalías con filtros */
    public function findAll(array $filters): array;
}
```

### 4.4 Umbrales configurables

| Parámetro | Default | Descripción |
|-----------|---------|-------------|
| `A3_QR_WINDOW_SECONDS` | 30 | Ventana hacia atrás para buscar QR validado |
| `A4_ABSENCE_OF_DOOR_HOURS` | 2 | Horas sin evento PROXIMITY para A4 |
| `A5_EXIT_DOOR_GAP_HOURS` | 2 | Antigüedad máxima de last_open_at para considerar salida normal |
| `A7_MAX_OPEN_ABSENT_SECONDS` | 120 | Tiempo máximo de puerta abierta sin presencia |
| `A8_FLAPPING_THRESHOLD` | 5 | Número de transiciones para considerar flapping |
| `A8_FLAPPING_WINDOW_SECONDS` | 30 | Ventana de tiempo para contar transiciones |

---

# Fase 36: Monitoreo de batería del sensor de puerta MC400D

## 1. Nuevo endpoint: Refresco de batería bajo demanda

### 1.1 POST /dashboard-api/battery-refresh

```
POST /dashboard-api/battery-refresh
Content-Type: application/json
Body:    {"device_id": <int>}

Response 200:
{
  "ok": true,
  "device_id": 5,
  "kind": "PROXIMITY",
  "battery_pct": 87,
  "state": "normal"
}

Response 400: {"error": "device_id required"}
Response 404: {"error": "Device not found"}
Response 502: {"ok":false, "error": "Tuya API error: ..."}
```

**Estados de batería (`state`)**:

| Valor | Condición |
|-------|-----------|
| `"normal"` | `battery_pct > 20` |
| `"low"` | `10 < battery_pct <= 20` |
| `"critical"` | `battery_pct <= 10` |
| `"unknown"` | `battery_pct IS NULL` |

**Comportamiento**:
1. Busca el dispositivo por `device_id`
2. Llama a Tuya API: `GET /v1.0/iot-03/devices/{external_id}/status`
3. Extrae DP `battery_percentage` de la respuesta
4. Persiste en `devices.battery_pct`
5. Retorna el valor y estado clasificado

## 2. Endpoints modificados

### 2.1 GET /dashboard-api/device-status?room_id=N

**Nuevo campo en cada dispositivo**:
```json
{
  "devices": [
    {
      "id": 3,
      "kind": "PROXIMITY",
      "external_id": "bf4c7e7d2cef28cea2nkwk",
      "label": "Sensor Puerta",
      "last_seen_at": "2026-07-28 12:00:00.000",
      "online": true,
      "battery_pct": 87,
      "meta": {...}
    }
  ]
}
```

### 2.2 GET /dashboard-api/pack-detail?pack_id=N

**Mismo cambio**: campo `battery_pct` añadido a cada dispositivo.

### 2.3 GET /api/v1/rooms/{id}/live

**Nuevo campo en la respuesta**:
```json
{
  "room_id": 1,
  ...
  "battery": {
    "device_id": 3,
    "kind": "PROXIMITY",
    "label": "Sensor Puerta",
    "pct": 87,
    "state": "normal"
  }
}
```

El campo `battery` solo se incluye si la habitación tiene un dispositivo `PROXIMITY` en su pack asignado. Si no hay dispositivo o no tiene pack, el campo es `null`.

---

# Fase 37: Vista de anomalías con filtro de estado

## 1. API — endpoint modificado

### 1.1 GET /api/v1/anomalies — nuevo valor de status

El query param `status` ahora acepta un valor adicional:

| Valor | Comportamiento |
|-------|---------------|
| `OPEN` | Solo anomalías pendientes (default) |
| `ACKNOWLEDGED` | Solo anomalías reconocidas |
| `DISMISSED` | Solo anomalías descartadas |
| `ALL` | Todas las anomalías, sin filtro de estado |
| (no enviado) | Igual que `OPEN` (retrocompatibilidad) |

El resto de parámetros (`room_id`, `anomaly_type`, `severity`, `limit`, `offset`) no cambian.

## 2. Repositorio — nuevo método

### 2.1 `AnomalyRepositoryInterface::findResolvableForRoom()`

```php
/**
 * Find all resolvable (OPEN + ACKNOWLEDGED) anomalies for a room.
 * Used by anomaly-scanner worker to auto-dismiss anomalies whose
 * triggering condition has cleared.
 *
 * @return list<Anomaly>
 */
public function findResolvableForRoom(int $roomId): array;
```

## 3. Frontend — contrato visual

### 3.1 Badges de estado

| Estado | Clase CSS | Color |
|--------|-----------|-------|
| OPEN / Pendiente | `status-open` | Rojo (#ff5252) |
| ACKNOWLEDGED / Reconocida | `status-acked` | Naranja (#ff9100) |
| DISMISSED / Descartada | `status-dismissed` | Verde (#69f0ae) |

### 3.2 Columna de acción

- **OPEN**: botón "✓ Reconocer" que llama a `POST /api/v1/anomalies/{id}/acknowledge`
- **ACKNOWLEDGED**: texto "por {acknowledged_by} · {acknowledged_at}"
- **DISMISSED**: texto "por {dismissed_by} · {dismissed_at}"


---
# Fase 38: Workers — Trabajadores del hotel con QR maestro

## 1. Workers CRUD

### 1.1 Listar trabajadores
```
GET /api/v1/workers?role_id=1&active=true
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 1,
      "name": "María García",
      "role": {"id": 1, "name": "Limpieza"},
      "active": true,
      "current_room": null,
      "last_access_at": "2026-08-05 10:30:00.000",
      "sessions_today": 5,
      "created_at": "2026-01-15 08:00:00.000"
    }
  ],
  "meta": {"total": 1}
}
```

### 1.2 Crear trabajador
```
POST /api/v1/workers
Header: X-API-Key: <ADMIN-CLI>
Body:
{
  "name": "María García",
  "role_id": 1,
  "notes": "Turno mañana"
}
Response 201:
{
  "data": {
    "id": 1,
    "name": "María García",
    "role": {"id": 1, "name": "Limpieza"},
    "active": true,
    "qr_token": "eyJhbGciOi...worker_jwt...",   <-- solo aquí
    "notes": "Turno mañana",
    "created_at": "2026-08-05 10:00:00.000"
  }
}
Response 422 (validación): {"error": {"code": "validation_error", "message": "..."}}
```

### 1.3 Ver trabajador
```
GET /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "id": 1,
    "name": "María García",
    "role": {"id": 1, "name": "Limpieza"},
    "active": true,
    "current_room": {"id": 3, "code": "H-103"},
    "notes": "Turno mañana",
    "created_at": "...",
    "updated_at": "..."
  }
}
```

### 1.4 Editar trabajador
```
PATCH /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Body: {"name": "María G.", "role_id": 2, "notes": "..."}
Response 200: {"data": {...}}
```

### 1.5 Desactivar trabajador
```
DELETE /api/v1/workers/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {"id": 1, "active": false, "qr_revoked": true}}
Response 404: {"error": {"code": "not_found", "message": "Worker not found"}}
```

### 1.6 Regenerar QR
```
POST /api/v1/workers/1/qr
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "id": 1,
    "qr_token": "eyJhbGciOi...new_worker_jwt...",
    "message": "QR regenerado. El token anterior ha sido revocado."
  }
}
```

### 1.7 Sesiones del trabajador
```
GET /api/v1/workers/1/sessions?from=2026-08-01&to=2026-08-05&room_id=3&limit=50
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 42,
      "room": {"id": 3, "code": "H-103"},
      "entered_at": "2026-08-05 09:15:00.000",
      "exited_at": "2026-08-05 10:05:00.000",
      "duration_minutes": 50,
      "exit_kind": "DOOR_EVENT"
    }
  ],
  "meta": {"total": 1}
}
```

### 1.8 Workers dentro ahora
```
GET /api/v1/workers/inside
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "worker": {"id": 1, "name": "María García", "role": "Limpieza"},
      "room": {"id": 3, "code": "H-103"},
      "entered_at": "2026-08-05 11:30:00.000",
      "duration_minutes": 15
    }
  ]
}
```

## 2. Validación QR worker

### 2.1 Validar QR y abrir puerta
```
POST /api/v1/workers/qr/validate
Header: X-API-Key: <SCANNER-KEY>
Body:
{
  "token": "eyJhbGciOi...worker_jwt...",
  "room_id": 3,
  "device_id": "ESP32-SCAN-A001"
}
Response 200:
{
  "ok": true,
  "worker": {"id": 1, "name": "María García"},
  "worker_session_id": 42,
  "action": "open"
}
Response 403 (qr_revoked):
{
  "error": {"code": "qr_revoked", "message": "Worker QR no longer valid"}
}
Response 403 (access_denied):
{
  "error": {"code": "access_denied", "message": "Worker role cannot access this room type"}
}
Response 409 (already_inside):
{
  "error": {"code": "already_inside", "message": "Worker already has an active session in this room"}
}
```

## 3. Worker Roles CRUD

### 3.1 Listar roles
```
GET /api/v1/worker-roles
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": [
    {
      "id": 1,
      "name": "Limpieza",
      "description": "Personal de limpieza de habitaciones",
      "room_types": [{"id": 1, "code": "ESTANDAR"}, {"id": 2, "code": "SUITE"}],
      "workers_count": 3,
      "created_at": "..."
    }
  ]
}
```

### 3.2 Crear rol
```
POST /api/v1/worker-roles
Header: X-API-Key: <ADMIN-CLI>
Body:
{
  "name": "Limpieza",
  "description": "Personal de limpieza",
  "room_type_ids": [1, 2]
}
Response 201: {"data": {"id": 1, ...}}
Response 422: {"error": {"code": "validation_error", "message": "room_type_ids must be an array"}}
```

### 3.3 Ver rol
```
GET /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {...}}
```

### 3.4 Editar rol
```
PATCH /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Body: {"name": "Limpieza General", "room_type_ids": [1, 2, 3]}
Response 200: {"data": {...}}
```

### 3.5 Eliminar rol
```
DELETE /api/v1/worker-roles/1
Header: X-API-Key: <ADMIN-CLI>
Response 200: {"data": {"id": 1, "deleted": true}}
Response 409: {"error": {"code": "role_in_use", "message": "Cannot delete: N workers assigned"}}
```

## 4. Ocupación en tiempo real

### 4.1 Ocupantes de habitación
```
GET /api/v1/rooms/3/occupants
Header: X-API-Key: <ADMIN-CLI>
Response 200:
{
  "data": {
    "room": {"id": 3, "code": "H-103"},
    "occupants": [
      {"type": "guest", "id": 101, "name": "Juan Pérez", "entered_at": "...", "duration_minutes": 45},
      {"type": "worker", "id": 42, "name": "María García", "role": "Limpieza", "entered_at": "...", "duration_minutes": 15}
    ]
  }
}
```

## 5. Access events — nuevo kind

### 5.1 WORKER_EXIT
```
{
  "kind": "WORKER_EXIT",
  "room_id": 3,
  "worker_session_id": 42,
  "result": "OK",
  "provider": "TUYA",
  "meta_json": {"exit_kind": "EXIT_RULE", "worker_id": 1}
}
```

## 6. Frontend — contratos visuales

### 6.1 Worker badge en dashboard

Estado | Clase CSS | Color
--- | --- | ---
Activo | `worker-active` | Verde (#69f0ae)
Inactivo | `worker-inactive` | Gris (#9e9e9e)
Dentro de habitación | `worker-inside` | Azul (#448aff)
Alerta activa | `worker-alert` | Rojo (#ff5252)

### 6.2 Componentes panel

- **WorkerRow**: nombre, rol badge, status badge, última acción, ubicación actual, acciones (editar, desactivar, regenerar QR)
- **WorkerDetail**: tabs: Historial | Métricas | Alertas
- **RoleForm**: nombre, descripción, checklist de room_types con toggle
- **WorkerQRModal**: modal con QR token (solo en creación/regeneración), botón copiar
- **WorkerAlertsBadge**: badge numérico en navbar con dropdown de alertas activas

---

# Fase 39: Identificación de fábrica integrada en ESP32 productivo

## 1. Registro de fábrica

### 1.1 Anunciar ESP32

```text
POST /api/v1/factory-devices/announce
Header: X-API-Key: <FACTORY_DEVICE_KEY>
Header: Content-Type: application/json
Body: { "chip_id": "a1b2c3d4e5f6" }
```

El `chip_id` es exactamente la representación lowercase, sin separadores, de los
6 bytes de `ESP.getEfuseMac()` (12 caracteres hexadecimales). La operación es
idempotente por `chip_id`.

Primera aceptación:

```json
{
  "data": {
    "id": 12,
    "chip_id": "a1b2c3d4e5f6",
    "status": "PENDING",
    "first_announced_at": "2026-08-26 10:00:00.000",
    "last_announced_at": "2026-08-26 10:00:00.000",
    "claimed_at": null,
    "claimed_by": null,
    "device_id": null
  },
  "created": true
}
```

La primera aceptación devuelve `201`. Un reintento o anuncio repetido devuelve
`200`, `created: false` y el registro existente. Si ya está `CLAIMED`, conserva
`status`, `claimed_at` y `claimed_by`; nunca se rebaja ni se duplica.

Errores: `400` para `chip_id` ausente o inválido y `401/403` para autenticación
o autorización inválida.

### 1.2 Listar pendientes para el panel

```text
GET /api/v1/factory-devices?status=PENDING
Header: X-API-Key: <ADMIN-CLI>

Response 200:
{
  "data": [
    {
      "id": 12,
      "chip_id": "a1b2c3d4e5f6",
      "status": "PENDING",
      "first_announced_at": "2026-08-26 10:00:00.000",
      "last_announced_at": "2026-08-26 10:00:00.000",
      "device_id": null
    }
  ]
}
```

El filtro acepta `PENDING`, `CLAIMED` o `ALL`; el panel usa `PENDING` para la
cola de equipos por reclamar.

### 1.3 Reclamar equipo

```text
POST /api/v1/factory-devices/12/claim
Header: X-API-Key: <ADMIN-CLI>
Header: Content-Type: application/json
Body: {}

Response 200:
{
  "data": {
    "id": 12,
    "chip_id": "a1b2c3d4e5f6",
    "status": "CLAIMED",
    "claimed_at": "2026-08-26 10:05:00.000",
    "claimed_by": "<operator-id>",
    "device_id": 34
  }
}
```

El actor se obtiene de la identidad autenticada del panel. Repetir el claim
sobre un registro `CLAIMED` devuelve `200` con el estado persistente y no cambia
el actor ni la fecha. El primer claim crea o vincula, en la misma transacción,
un `devices.kind=RPI` con `external_id=chip_id`, `pack_id=null` y `room_id=null`,
y guarda su id en `factory_devices.device_id`. Un identificador inexistente
devuelve `404`.

## 2. Contrato firmware integrado

- El único sketch F39 es `docs/esp32-qr-reader/scanner-relay-prod.ino`; no hay
  contrato para `factory-identification.ino` ni otro firmware aislado.
- `chip_id` son los 6 bytes de `ESP.getEfuseMac()`, serializados como 12
  caracteres hexadecimales lowercase sin separadores.
- WiFiManager/NVS conservan su contrato productivo actual. Al detectar WiFi,
  el scheduler integrado anuncia automáticamente sin requerir GPIO4, QR,
  habitación o acción humana.
- Mientras `status=PENDING`, programa reintentos periódicos acotados. Ante
  timeout/error, programa el siguiente intento y continúa el loop; no bloquea
  QR, USB, relé, GPIO4, watchdog, heartbeat ni command queue.
- Ante `status=CLAIMED`, deshabilita anuncios solo en RAM hasta el final de ese
  arranque. No persiste `factory_claimed` ni otro estado autoritativo en NVS.
  En el siguiente boot, reflasheo o NVS wipe vuelve a anunciar para consultar
  el backend, que decide el estado.
- F39 no altera el comportamiento de QR, relé, GPIO4, heartbeat, locks,
  sensores, sesiones, habitaciones o estancias.

## 3. Estados persistentes

| Estado | Entrada | Anuncio posterior | Acción válida |
|--------|---------|-------------------|---------------|
| `PENDING` | primer anuncio | permanece `PENDING`; firmware reintenta durante el boot | claim manual |
| `CLAIMED` | claim manual | permanece `CLAIMED`; firmware detiene anuncio solo durante ese boot | claim idempotente, sin cambio |

---

# Fase 40: Credenciales individuales ESP32

## Correcciones de provisioning y claim

El claim es indivisible: crea o vincula exactamente un `RPI` por `external_id=chip_id` y exactamente un `api_client` por `device_id`; ningún cliente puede quedar huérfano. Después de eliminar `factory_devices`, repetir el claim devuelve `200` con `CLAIMED` reconstruido desde RPI/auditoría, sin cambiar actor/fecha ni crear recursos.

Cada build nuevo compara `build_marker = ESP.getSketchMD5() + "-" + __DATE__ + "-" + __TIME__`. Si cambia, elimina solo `ssid`, `pass`, `last_ssid` y `build_marker` de `Preferences("cerraduras")`, guarda el nuevo marcador y reinicia. Nunca usa `Preferences::clear()` ni modifica `Preferences("device-cred")`.

## Anuncio

```text
POST /api/v1/factory-devices/announce
HTTPS obligatorio
Content-Type: application/json
Body: { "chip_id": "a1b2c3d4e5f6", "factory_key": "<clave generada por placa>" }
```

Responde solo metadatos (`chip_id`, `status`, fechas, `device_id`); nunca la
clave ni su hash. `201` es alta, `200` reintento, `400` formato inválido y
`401/403` credencial o transporte inválido.

## Claim

```text
POST /api/v1/factory-devices/{id}/claim
CRM/sesión administrativa o cliente con scope `factory:claim`
Body: { "label": "opcional", "pack_id": 12 }
```

El servidor obtiene el hash de enrollment del registro anunciado. La respuesta
solo contiene metadatos y nunca contiene `factory_key` ni su hash. El claim es
idempotente: registro inexistente `404`, registro sin hash `409
enrollment_required`, binding incompatible `409 device_client_conflict` y
datos inválidos `422`.

## 3. Claim consumido y anuncio posterior

Tras un claim exitoso, la fila `factory_devices` se elimina en la misma
transacción, después de crear/vincular el RPI, vincular su cliente API y escribir
la auditoría. `audit_log`, el RPI y el cliente API permanecen. Un anuncio
posterior responde `200`, `created: false` y `data.status: "CLAIMED"` con
`device_id`; una credencial distinta responde `403` sin recrear `PENDING`.

## Binding

Un `api_client` bound solo puede operar sobre su único RPI. La incompatibilidad
devuelve `403` con código `device_mismatch`. Clientes legacy sin binding siguen
autorizándose por scope hasta su migración.

El registro de auditoría del claim incluye `chip_id`, `status_before`,
`status_after`, `actor` y `created_at`.

## CR — Calibración de sensor de presencia (RF-41)

### `GET /dashboard-api/presence-calibrate/status?room_id=N` (LAN dashboard, sin auth)
- `400` si falta `room_id`. `404` si la habitación no tiene sensor de presencia
  (cuerpo `{error}`). `502` si la API Tuya falla o hay backoff de cuota
  (cuerpo incluye `error` y `device`).
- Respuesta `200`:
  ```json
  {
    "room_id": 1,
    "device": { "id": 5, "external_id": "bf98d27d…", "label": "...", "online": true },
    "far_detection": 300,          // cm
    "sensitivity": 9,              // 0-9
    "presence_state": "presence",  // 'presence' | 'none' | null
    "target_dis_closest": 120,
    "mode": "ON",                  // 'ON' | 'OFF' (OFF ⇔ far_detection <= 1)
    "effective_presence": "PRESENT", // 'PRESENT' | 'ABSENT' (radio<=1 ⇒ 'ABSENT')
    "saved": { "far_detection": 300, "sensitivity": 9, "calibrated_at": "…Z", "source": "dashboard-calib" }
  }
  ```

### `POST /dashboard-api/presence-calibrate/set`
- Body: `{ "room_id": 1, "far_detection": 250, "sensitivity": 9 }` (uno o ambos campos).
- `400` si falta `room_id`, ambos campos vacíos o fuera de rango
  (`far_detection` 0–1000, `sensitivity` 0–9). `404` sin sensor. `502` Tuya falla.
- `200`: `{ "ok": true, "saved": {…snapshot persistido…}, "elapsed_ms": … }`.
- Efecto: escribe los DP `far_detection`/`sensitivity` en el dispositivo Tuya y
  persiste el snapshot en `devices.meta_json.calibration` de la habitación.

---

# Fase 41 — Contratos: Robustez del pipeline de sensores y coreografía

## 0. Alcance y trazabilidad

Este apartado formaliza **solo los cambios de contrato observables externamente**
(esquema de BD, endpoints HTTP/SSE y semántica de deduplicación) introducidos por la Fase 41.
La refactorización de atomicidad (lock de fila, `SELECT … FOR UPDATE`) es **interna** y no
cambia la forma externa de ningún endpoint.

| RF | Contrato afectado | Sección |
|----|-------------------|---------|
| RF-43 | (interno) punto único de escritura; sin cambio de forma HTTP | §7 |
| RF-44 | Migración `0108`; semántica `applied`/`discard_reason` | §1, §2 |
| RF-46 / RF-47 | `GET /api/v1/rooms/{id}/live` (campos nuevos y semántica de `exit_deadline`) | §3 |
| RF-49 | `GET /dashboard-api/event-stream` (evento `ping`) | §4 |
| RF-48 | `GET /dashboard-api/system-status` (esquema nuevo) | §5 |
| RF-47 | `POST /dashboard-api/rooms/reset` (limpieza de marcas) | §6 |

---

## 1. Migración `0108_sensor_event_ordering.sql`

Archivo nuevo: `api/migrations/0108_sensor_event_ordering.sql` (siguiente libre tras `0107`).
Aditiva y nullable; segura de aplicar en caliente sobre producción.

### 1.1 DDL exacto

```sql
-- 0108_sensor_event_ordering.sql — Orden temporal, idempotencia y consolidación de entrada
-- Trazabilidad: RF-43, RF-44, RF-46, RF-47.

ALTER TABLE iot_sessions
  ADD COLUMN last_door_event_at     DATETIME(3) NULL DEFAULT NULL AFTER last_absent_since,
  ADD COLUMN last_presence_event_at DATETIME(3) NULL DEFAULT NULL AFTER last_door_event_at,
  ADD COLUMN last_door_value        VARCHAR(8)  NULL DEFAULT NULL AFTER last_presence_event_at,
  ADD COLUMN last_presence_value    VARCHAR(8)  NULL DEFAULT NULL AFTER last_door_value;

ALTER TABLE presence_events
  ADD COLUMN event_fingerprint CHAR(40)    NULL DEFAULT NULL AFTER source_event_id,
  ADD COLUMN applied           TINYINT(1)  NULL DEFAULT NULL AFTER event_fingerprint,
  ADD COLUMN discard_reason    VARCHAR(16) NULL DEFAULT NULL AFTER applied,
  ADD UNIQUE KEY uq_presence_fingerprint (event_fingerprint),
  ADD KEY idx_presence_room_occurred (room_id, occurred_at);

ALTER TABLE stays
  ADD COLUMN entry_confirmed_at DATETIME(3) NULL DEFAULT NULL AFTER first_entry_at;
```

### 1.2 Semántica de las columnas nuevas

**`iot_sessions`** (marcas de orden temporal por sensor):

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `last_door_event_at` | `DATETIME(3)` | sí | `occurred_at` del último evento de puerta **aplicado**. |
| `last_presence_event_at` | `DATETIME(3)` | sí | `occurred_at` del último evento de presencia **aplicado**. |
| `last_door_value` | `VARCHAR(8)` | sí | Último valor de puerta aplicado: `OPEN` \| `CLOSED`. |
| `last_presence_value` | `VARCHAR(8)` | sí | Último valor de presencia aplicado: `PRESENT` \| `ABSENT`. |

**`presence_events`** (auditoría de aplicación y deduplicación):

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `event_fingerprint` | `CHAR(40)` | sí | Identidad lógica del hecho (SHA-1 hexadecimal de 40 chars). `UNIQUE`. |
| `applied` | `TINYINT(1)` | sí | `1` = aplicado al estado; `0` = descartado; `NULL` = fila legacy. |
| `discard_reason` | `VARCHAR(16)` | sí | `duplicate` \| `stale` \| `noop` \| `no_context` (solo si `applied = 0`). |

**`stays`**:

| Columna | Tipo | Null | Semántica |
|---------|------|------|-----------|
| `entry_confirmed_at` | `DATETIME(3)` | sí | Instante en que la entrada del huésped quedó confirmada (puerta cerrada con presencia vista durante la apertura). `NULL` = aún no confirmado. Es la autoridad de "huésped dentro" para la coreografía y la precondición de salida. |

> `first_entry_at` se conserva tal cual (informativo). `entry_confirmed_at` lo complementa y
> **no lo reemplaza** en el modelo de datos.

### 1.3 Compatibilidad y rollback

- **Aditiva**: ninguna columna existente se modifica ni se elimina; los endpoints actuales
  que no leen los campos nuevos siguen funcionando.
- **Nullable**: las filas existentes quedan con `NULL`. Los consumidores deben tratar `NULL`
  como "desconocido/legacy" (p. ej. no usar `applied` para decidir).
- **`UNIQUE` sobre columna nullable**: MySQL/MariaDB permiten múltiples `NULL`, por lo que las
  filas legacy de `presence_events` no colisionan entre sí.
- **Rollback**: `DROP COLUMN` de las 8 columnas nuevas + `DROP INDEX uq_presence_fingerprint`
  y `DROP INDEX idx_presence_room_occurred`. Es reversible a nivel de esquema, pero
  **destruye** la información de orden/consolidación acumulada; hacerlo solo con backup previo
  y tras confirmar que no hay procesos dependientes.

---

## 2. Semántica de deduplicación y orden de eventos

### 2.1 Identidad lógica (fingerprint)

```
event_fingerprint = SHA1( room_id | sensor | value | floor(occurred_at, segundo) )
```

- Salida: 40 caracteres hexadecimales (`CHAR(40)`).
- Incluye `value`, de modo que `OPEN` y `CLOSED` en el mismo segundo son hechos distintos.
- Trunca `occurred_at` a segundo (precisión real de la fuente Tuya/poller).
- `source_event_id` (id de transporte) **se conserva** y su `UNIQUE` sigue vigente; el
  fingerprint es una segunda capa que cubre reenvíos con distinto `t`.

### 2.2 Valores de `applied` y `discard_reason`

| `applied` | `discard_reason` | Significado |
|-----------|------------------|-------------|
| `1` | `NULL` | El evento se aplicó al estado IoT. |
| `0` | `duplicate` | Ya existía un evento con el mismo `event_fingerprint` (o `source_event_id`). No altera el estado. |
| `0` | `stale` | `occurred_at` es anterior al último evento aplicado del mismo sensor. No revierte transiciones más nuevas. |
| `0` | `noop` | El valor ya estaba vigente; no representa una transición. |
| `0` | `no_context` | F48/RF-57: PRESENT de presencia no creíble por contexto (p. ej. `move` fuera de la ventana de entrada, o presencia en habitación FREE sin estancia). No altera el estado; evita presencia fantasma del pasillo. |
| `NULL` | `NULL` | Fila previa a la migración `0108` (legacy); no participa en la decisión. |

- Todo evento recibido se persiste íntegro (auditoría bruta), **aunque no se aplique**
  (RF-44.3). Un descarte nunca borra evidencia.
- El evento queda auditable con `applied`/`discard_reason` rellenados en la misma transacción
  que aplica el estado.

### 2.3 Regla de decisión (contrato de dominio)

| Caso | `discard_reason` |
|------|------------------|
| Fingerprint ya existente | `duplicate` |
| `occurred_at < last_<sensor>_event_at` | `stale` |
| `occurred_at == last_<sensor>_event_at` y `value == last_<sensor>_value` | `duplicate` |
| `value == last_<sensor>_value` (sin cambio) | `noop` |
| F48: `sensor=PRESENCE`, `value=PRESENT` y `tuya_raw_val=move` fuera de la ventana de entrada | `no_context` |
| F48: `sensor=PRESENCE`, `value=PRESENT` sin estancia activa ni ventana de entrada (habitación FREE) | `no_context` |
| En cualquier otro caso | se **aplica** (`applied = 1`) |

> F48 (RF-57): `no_context` **solo** aplica a transiciones a `PRESENT`. `ABSENT` (`none`)
> siempre se aplica para poder limpiar el estado.

---

## 3. `GET /api/v1/rooms/{id}/live`

Endpoint y forma general **sin cambios**. Se añaden campos aditivos y se precisa la semántica
de `exit_deadline`. El mismo payload es el que viaja en el evento SSE `state` (§4).

### 3.1 Campos nuevos en `iot_session`

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `last_door_event_at` | string ISO-8601 UTC | sí | `occurred_at` del último evento de puerta aplicado. |
| `last_presence_event_at` | string ISO-8601 UTC | sí | `occurred_at` del último evento de presencia aplicado. |
| `last_door_value` | string | sí | `OPEN` \| `CLOSED` aplicado. |
| `last_presence_value` | string | sí | `PRESENT` \| `ABSENT` aplicado. |

### 3.2 Campo nuevo en `active_stay`

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `entry_confirmed_at` | string ISO-8601 UTC | sí | Confirmación de entrada (huésped dentro). Autoridad de `hasBeenInside` para la coreografía y precondición de la regla de salida. |

Cuando no hay estancia activa, `active_stay` sigue siendo `null` y el campo no aparece.

### 3.3 Campos con cambio de semántica (retrocompatible)

| Campo | Contrato anterior | Contrato Fase 41 / 42 |
|-------|-------------------|------------------|
| `exit_deadline` | Se emitía con `presence_state=ABSENT` + `door_state=CLOSED` + ancla en `last_close_at`/`last_open_at` dentro de la ventana. | Se mantiene el campo y su tipo (ISO-8601 UTC o `null`). Se emite **solo** cuando `presence_state=ABSENT`, existe un **ciclo de puerta acreditado** (`last_open_at` y `last_close_at` presentes, `last_close_at >= last_open_at`), la puerta está `CLOSED` **y `active_stay.entry_confirmed_at` no es nulo** (F42 / RF-46.4). Se calcula como `last_absent_since + exit_guard_seconds` (Bug 1). Se limpia (`null`) si la puerta se reabre, reaparece presencia o la entrada aún no se ha consolidado. El poller lo usa como señal de ventana de verificación. |
| `gap_seconds` | Override de habitación > tipo de habitación > 15 s. | **Legacy (Bug 1)**: se mantiene el campo y su resolución (override de sala ?? `room_type.exit_presence_gap_seconds` ?? 15) por compatibilidad, pero **ya no** gobierna la regla de salida ni la ventana de entrada. |
| `exit_guard_seconds` | — | **Nuevo, aditivo (Bug 1)**: guarda de ausencia sostenida de la SALIDA, en segundos. Resolución `room.presence_check_seconds` (>0) > `EXIT_ABSENCE_GUARD_SECONDS` (>0) > 3. `exit_deadline = last_absent_since + exit_guard_seconds`. |
| `first_entry_at` | Se usaba como indicador de "dentro". | Se mantiene informativo. La autoridad de "dentro" pasa a `active_stay.entry_confirmed_at`. |
| `iot_session.last_open_at` / `last_close_at` | Anclas de la regla de salida. | Sin cambios de formato; siguen siendo las anclas del ciclo de puerta. No se expone ningún campo compuesto `door_cycle`: los consumidores lo derivan de estos dos. |

**Nota (retrocompatibilidad)**: los campos nuevos son aditivos; ningún campo existente cambia
de nombre ni de tipo. Un consumidor que ignore `entry_confirmed_at` y
`last_*_event_at`/`last_*_value` sigue funcionando con la semántica anterior.

**Nota F42 (RF-46.4) / Bug 1**: la ventana de verificación de entrada es **client-side** y se
deriva de `iot_session.last_close_at` + `entry_window_seconds` (`room_types.presence_entry_window_seconds`,
default 90 s) mientras `active_stay.entry_confirmed_at` es nulo. El backend consolida
`entry_confirmed_at` al recibir `PRESENCE=PRESENT` con `door_state=CLOSED` dentro de
`entry_window_seconds` del cierre; con la puerta abierta no consolida. La guarda de SALIDA es
independiente (`exit_guard_seconds`, default 3 s) y `gap_seconds` queda como campo legacy.

### 3.4 Ejemplo de respuesta (fragmento)

```json
{
  "room_id": 12,
  "code": "PROTO2",
  "status": "OCCUPIED",
  "presence_check_seconds": null,
  "cooldown_until": null,
  "iot_session": {
    "door_state": "CLOSED",
    "presence_state": "PRESENT",
    "last_open_at": "2026-09-16T10:20:01.000Z",
    "last_close_at": "2026-09-16T10:20:05.000Z",
    "last_absent_since": null,
    "last_door_event_at": "2026-09-16T10:20:05.000Z",
    "last_presence_event_at": "2026-09-16T10:20:06.000Z",
    "last_door_value": "CLOSED",
    "last_presence_value": "PRESENT"
  },
  "active_stay": {
    "id": 305,
    "status": "OCCUPIED",
    "duracion_minutos": 60,
    "first_entry_at": "2026-09-16T10:19:55.000Z",
    "entry_confirmed_at": "2026-09-16T10:20:05.000Z",
    "exited_at": null
  },
  "exit_deadline": null,
  "gap_seconds": 15,
  "exit_guard_seconds": 3,
  "qr_status": { "...": "sin cambios" },
  "recent_events": [],
  "recent_presence": [],
  "anomalies": []
}
```

> **F48/RF-57.2.2**: `recent_presence` (tanto en `/live` como en el evento SSE `state`)
> expone **solo hechos aplicados** (`presence_events.applied = 1`). Los descartados
> (`duplicate`/`stale`/`noop`/`no_context`) no deben alimentar la coreografía del panel.

`exit_deadline` con conteo activo (fragmento):

```json
{
  "iot_session": {
    "door_state": "CLOSED",
    "presence_state": "ABSENT",
    "last_open_at": "2026-09-16T11:00:00.000Z",
    "last_close_at": "2026-09-16T11:00:03.000Z",
    "last_absent_since": "2026-09-16T11:00:04.000Z"
  },
  "active_stay": { "status": "OCCUPIED", "entry_confirmed_at": "2026-09-16T10:20:05.000Z" },
  "exit_deadline": "2026-09-16T11:00:07.000Z",
  "gap_seconds": 15,
  "exit_guard_seconds": 3
}
```

### 3.5 Campos nuevos en `switch_state` (aditivo)

Campos **opcionales** que solo aparecen cuando la habitación tiene un dispositivo
`SWITCH` registrado (si no hay `switch_state`, no aplican). Son aditivos y nullable: un
consumidor que los ignore sigue funcionando. Reflejan el estado real reportado por push y
el último fallo clasificado de Tuya.

| Campo | Tipo | Null | Descripción |
|-------|------|------|-------------|
| `state` | string | no | **F50**: estado REAL del relé según el push de Tuya: `ON` \| `OFF` \| `UNKNOWN`. `UNKNOWN` mientras no haya llegado ningún push con DP `switch`/`switch_1`. No procede de sondeo REST (sin cuota). |
| `state_at` | string ISO-8601 UTC (`Y-m-d\TH:i:s\Z`) | sí | **F50**: `occurred_at` derivado del sello `t` del DP de switch. `null` si no hay estado reportado. |
| `last_error` | string | sí | Mensaje del último fallo de Tuya (incluye `code` y `msg`). `null` si el último comando fue aceptado. |
| `last_error_at` | string ISO-8601 UTC (`Y-m-d\TH:i:s.v\Z`) | sí | Marca UTC del último fallo. `null` si no hay error. |
| `last_error_category` | string | sí | Taxonomía del fallo: `quota` \| `offline` \| `dp_invalid` \| `unknown`. `null` si no hay error. |

> En caso de comando exitoso se limpian `last_error` y `last_error_category`; `last_command`
> y `commanded_at` conservan su contrato. El evento SSE `state` transporta el mismo payload.
> `state`/`state_at` (F50) los escribe el push del `TuyaSensorIngress` en `devices.meta_json`
> (`switch_state`/`switch_state_at`), en paralelo a `last_command`/`commanded_at` (comando).
> Un comando puede ir por delante del push; el panel debe poder mostrar ambos.

### 3.6 `POST /api/v1/tuya/webhook` — descartes no-op (F50, aditivo)

El webhook sigue devolviendo **202** para eventos `_noop` (heartbeats, batería, switch) y
ahora también para `NotFoundException` (p. ej. sala inexistente), en vez de 500: Tuya ya
entregó el push y un 500 solo provoca reenvíos/ruido. Forma de la respuesta (aditiva):

| Caso | HTTP | Cuerpo |
|------|------|--------|
| Evento `_noop` sin motivo (batería/heartbeat) | 202 | `{"accepted":true,"note":"no_actionable_dps"}` |
| Push de `SWITCH` con DP de switch | 202 | `{"accepted":true,"note":"no_actionable_dps","discard_reason":"switch_state"}` |
| Device sin sala resuelta (`device → pack → room` sin room) | 202 | `{"accepted":true,"note":"no_actionable_dps","discard_reason":"room_not_found"}` |
| `NotFoundException` en `processEvent` (sala ausente) | 202 | `{"accepted":false,"discard_reason":"room_not_found"}` |
| Error inesperado | 500 | `{"accepted":false,"error":"…"}` |

> `discard_reason` en esta respuesta es **aditivo** y no forma parte del enum de
> `presence_events.discard_reason` (§2.2): los eventos `room_not_found`/`switch_state` no
> llegan a `presence_events` (se cortan antes del pipeline de dominio). El 500 se reserva
> para errores inesperados.

---

## 4. `GET /dashboard-api/event-stream?room_id=N`

Sin cambios en cabeceras, autenticación ni ciclo de vida. Se añade un evento de latido.

### 4.1 Tabla de eventos SSE

| `event` | `data` | Cuándo se emite |
|---------|--------|-----------------|
| `connected` | `{ "room_id": N, "ts": "ISO-8601Z" }` | Al establecer el stream. |
| `state` | Mismo payload que `GET /api/v1/rooms/{id}/live` (§3). | Cuando cambia el fingerprint del estado (Tier 1) o en el primer ciclo. |
| `ping` | `{ "room_id": N, "ts": "ISO-8601Z" }` | Cada ~5 s mientras el stream está vivo. |
| `close` | `{ "reason": "max_lifetime" \| "too_many_connections", ... }` | Al cerrar el stream por límite de vida o de conexiones. |

El comentario `keepalive` (`: keepalive <ISO>`, cada 15 s) se mantiene **además** para evitar
timeouts de proxies; no es visible para `EventSource` y no sustituye a `ping`.

### 4.2 Contrato del evento `ping`

```text
event: ping
data: {"room_id":12,"ts":"2026-09-16T11:00:00Z"}
```

- Frecuencia objetivo: **~5 s** (mientras el stream está abierto).
- El panel lo usa como señal de vida: si no recibe `state` ni `ping` durante > 5 s (pestaña
  visible), dispara una resincronización puntual de `/live`; si el silencio supera ~15 s,
  fuerza la reconexión del stream (RF-49.1).
- `ping` no modifica ningún estado de dominio ni de UI.

### 4.3 Compatibilidad

- El objeto `state` **no se reestructura**: conserva sus claves actuales. Los campos aditivos
  de §3 viajan dentro de `iot_session` y `active_stay`.
- Un cliente que ignore el evento `ping` sigue funcionando (los eventos desconocidos se
  descartan en `EventSource` sin listener).

---

## 5. `GET /dashboard-api/system-status`

Esquema ampliado. Retrocompatible en campos: `label`, `online` y `pid` se conservan.

### 5.1 Esquema

Respuesta `200`, objeto `{clave: worker}` con las claves exactas:

| Clave | Worker supervisado | `expected` |
|-------|--------------------|-----------|
| `exit-scan` | `bin/exit-scan.php` | 1 |
| `overstay-scan` | `bin/overstay-scan.php` | 1 |
| `outbox-worker` | `bin/outbox-worker.php` | 1 |
| `anomaly-scanner` | `bin/anomaly-scanner.php` | 1 |
| `pulsar-consumer` | `tuya-pulsar-consumer` | 1 |

> **F78/RF-101**: `presence-poller-manager` fue **eliminado**. No existe ningún
> poller de Tuya; la presencia llega por push (Pulsar). El esquema tiene **5** claves.

Cada entrada:

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `label` | string | Nombre legible (sin cambios). |
| `online` | bool | `instances >= 1`. Deriva de `instances`. |
| `pid` | int \| null | PID representativo (el primero), o `null` si no hay. Retrocompatible. |
| `expected` | int | Instancias esperadas (siempre `1`). |
| `instances` | int | Nº real de procesos vivos con ese patrón. |
| `pids` | int[] | Lista de PIDs; `[]` si no hay procesos. |
| `healthy` | bool | `instances === expected`. |
| `degraded` | bool | `instances > expected` (duplicado/huérfano). |

### 5.2 Ejemplo de respuesta

```json
{
  "exit-scan": {
    "label": "Regla de Salida (Exit)",
    "online": true,
    "pid": 12345,
    "expected": 1,
    "instances": 1,
    "pids": [12345],
    "healthy": true,
    "degraded": false
  },
  "overstay-scan": {
    "label": "Overstay Scanner",
    "online": true,
    "pid": 12346,
    "expected": 1,
    "instances": 1,
    "pids": [12346],
    "healthy": true,
    "degraded": false
  },
  "outbox-worker": {
    "label": "Outbox Worker",
    "online": true,
    "pid": 12347,
    "expected": 1,
    "instances": 1,
    "pids": [12347],
    "healthy": true,
    "degraded": false
  },
  "anomaly-scanner": {
    "label": "Anomaly Scanner",
    "online": true,
    "pid": 12348,
    "expected": 1,
    "instances": 1,
    "pids": [12348],
    "healthy": true,
    "degraded": false
  },
  "pulsar-consumer": {
    "label": "Eventos Tuya (Pulsar)",
    "online": false,
    "pid": null,
    "expected": 1,
    "instances": 0,
    "pids": [],
    "healthy": false,
    "degraded": false
  }
}
```

### 5.3 Reglas de estado

| Situación | `online` | `healthy` | `degraded` |
|-----------|----------|-----------|------------|
| 1 proceso vivo | `true` | `true` | `false` |
| 0 procesos | `false` | `false` | `false` |
| >1 proceso (duplicado/huérfano) | `true` | `false` | `true` |

- No hay endpoint de escritura: `system-status` es de solo lectura.
- Los procesos que no coinciden con ningún patrón no aparecen.

---

## 6. `POST /dashboard-api/rooms/reset`

### 6.1 Request / Response

```text
POST /dashboard-api/rooms/reset
Content-Type: application/json
Body: { "room_id": 12 }

Response 200 (forma sin cambios):
{
  "ok": true,
  "room_id": 12,
  "status": "FREE",
  "message": "Habitación reseteada. Panel en blanco."
}

Response 400: {"error":"room_id required"}
Response 404: {"error":"room_not_found"}
```

### 6.2 Estado que limpia (ampliado)

Además de lo que ya limpia hoy (QRs activos, estancias activas, `rooms.status/cooldown`,
`last_open_at`, `last_absent_since`, `exit_evaluated_at`, deudas, outbox y luz), debe limpiar
**todas** las marcas temporales y el estado de deduplicación de la habitación:

| Tabla | Campos que se reinician |
|-------|-------------------------|
| `iot_sessions` | `door_state='CLOSED'`, `presence_state='ABSENT'`, `last_open_at=NULL`, **`last_close_at=NULL`**, `last_absent_since=NULL`, `exit_evaluated_at=NULL`, `last_door_event_at=NULL`, `last_presence_event_at=NULL`, `last_door_value=NULL`, `last_presence_value=NULL`. |
| `stays` | Las estancias activas pasan a `CLOSED`; `entry_confirmed_at` de esas estancias deja de usarse (la siguiente estancia nace con `NULL`). |
| `presence_events` | No se borra la auditoría; el reset no reescribe `applied`/`discard_reason` (la auditoría es inmutable). La deduplicación por fingerprint se reinicia de facto al no haber estado previo que descartar. |

**Nota (RC-6)**: hoy `last_close_at` no se limpiaba, de modo que tras un reset el ciclo de
puerta anterior seguía "acreditado". Con este contrato, un reset deja la habitación lista para
una secuencia de apertura/cierre nueva (RF-47.5).

- La forma de la respuesta no cambia; solo cambia el conjunto de campos internos limpiados.
- La operación sigue siendo idempotente: repetir el reset no falla.

---

## 7. Contratos internos (sin cambio observable)

- **`IotSessionService::processEvent(array $event, string $correlationId): array`**: se
  conserva como punto de entrada público, con la **misma firma y el mismo retorno**
  (`{accepted, derived_state}`). La atomicidad (lock de fila), el orden temporal y la
  idempotencia son cambios **internos**. El webhook y los tests existentes no requieren
  cambios de llamada.
- **`IotSessionRepositoryInterface::upsert()`**: deja de ser el camino de escritura de estado
  usado por el servicio, pero su contrato no se elimina; el servicio pasa a usar operaciones
  internas de lock/update. No es observable externamente.
- **Poller de presencia**: `ENTRY_WINDOW_MS` (90 s) y el watchdog de captura máxima (120 s)
  son estado **interno** del proceso Node; no se exponen en `/live` ni en la API.
- **`pendingExitVerification(live, now)`** (RF-51.1.6): función **interna** del poller, sin
  representación HTTP. Determina si, tras un ciclo de salida acreditado, el muestreo debe
  continuar pese a `presence_state=PRESENT`. No altera la forma de `/live` ni del webhook;
  solo decide si el proceso gasta cuota Tuya.
- **`DOOR_CYCLE_MAX_S`**: constante de dominio con valor por defecto **300 s**; no es
  configuración externa ni campo de API.
- **Anomalías A1–A8**: siguen siendo informativas; su contrato (F35) no cambia.

---

## 8. Nota de no regresión

Los siguientes contratos **no cambian** con la Fase 41:

- **QR**: `POST /api/v1/qr/validate`, formato de token, códigos de error y `qr_status` en
  `/live`.
- **Workers (F38)**: CRUD de trabajadores y roles, `POST /api/v1/workers/qr/validate`,
  `GET /api/v1/rooms/{id}/occupants`, `GET /api/v1/workers/inside`, `access_events` kind
  `WORKER_EXIT`. El cierre de `worker_session` por evento de puerta se mantiene.
- **Anomalías (F35)**: enum A1–A8, severidades, estados `OPEN`/`ACKNOWLEDGED`/`DISMISSED`,
  endpoints `/api/v1/anomalies*` y su presencia en `/live` (`anomalies`). No bloquean el flujo.
- **Dispositivos (RF-42)**: `GET /dashboard-api/device-status`, `pack-detail`,
  `ping-all-devices` y la semántica `online`/`unknown` de dispositivos Tuya cloud.
- **Calibración (RF-41)**: `presence-calibrate/status` y `/set`.
- **Fábrica (F39/F40)**: `factory-devices/announce`, `claim` y binding.
- **Firmware ESP32**: ningún endpoint del sketch (`heartbeat`, `identify`, `commands`,
  `command-result`, blink) cambia.
- El evento SSE `connected`/`close` y el comentario `keepalive` conservan su contrato.

---

## 9. Discrepancias documentadas con `design.md`

Se adoptan las resoluciones del usuario. Las siguientes diferencias con lo redactado en
`design.md` §7/§8 quedan documentadas (no bloquean):

1. **Claves de `system-status`**: la resolución original fijaba `presence-poller-manager` y
   `pulsar-consumer` (además de `outbox-worker` y `anomaly-scanner`). **F78/RF-101 elimina
   `presence-poller-manager`**: no hay poller de Tuya, así que el contrato queda con 5 claves
   (`exit-scan`, `overstay-scan`, `outbox-worker`, `anomaly-scanner`, `pulsar-consumer`).
2. **`healthy`**: `design.md` §7.2 definía `healthy = online ∧ instances == 1`. La resolución
   define `healthy = instances === expected` (con `expected = 1`). Se adopta la resolución;
   en la práctica coinciden salvo por la interpretación de `online`.
3. **`exit_deadline`**: `design.md` §8.1 decía que se calcula "sin exigir estado actual
   `CLOSED`" para la **regla interna** de salida. La resolución exige `door_state=CLOSED` para
   **emitir el campo** `exit_deadline` en `/live`. Se documenta la distinción: la regla de
   confirmación no depende del estado actual de puerta (usa ciclo acreditado), mientras que el
   campo de UI sí requiere `CLOSED`; si la puerta queda inconsistente, el backend puede
   confirmar igualmente la salida vía `exit-scan`.
4. **Forma del evento SSE `state`**: la resolución indica que "el objeto `state` no cambia de
   forma". Se interpreta como que **no se reestructura** (conserva sus claves); los campos
   aditivos de §3 viajan anidadados en `iot_session`/`active_stay`, sin romper consumidores.
5. **`ENTRY_WINDOW_MS` y `DOOR_CYCLE_MAX_S`**: coherentes con `design.md` §4 y §3;
   respectivamente interno del poller (90 s) y constante de dominio (300 s).

---

## Anexo F44 — Tiempo real de sensores y presencia bajo demanda

### 1. `/api/v1/rooms/{id}/live` — campos aditivos (RF-51.3)

Se añaden dos campos, sin romper consumidores existentes:

```json
{
  "entry_window_seconds": 90,
  "exit_check_seconds": 25,
  "exit_guard_seconds": 3
}
```

- `entry_window_seconds`: `room_types.presence_entry_window_seconds` (default 90). Ventana de
  muestreo tras la apertura de puerta hasta detectar presencia.
- `exit_check_seconds`: `gap_seconds + 10`. Ventana de muestreo tras el cierre para decidir
  la salida real.
- `exit_guard_seconds` (Bug 1, aditivo): guarda de ausencia sostenida de la SALIDA
  (`rooms.presence_check_seconds` > `EXIT_ABSENCE_GUARD_SECONDS` > 3). `exit_deadline =
  last_absent_since + exit_guard_seconds`. `gap_seconds` queda como campo legacy.

### 2. Consumer Pulsar (RF-50)

- **No contrato HTTP**: consume el WS de Tuya y hace `POST /api/v1/tuya/webhook`.
- **Dueño único**: `cerraduras-pulsar-consumer.service`. `start-all.sh` solo reinicia el
  servicio; `stop-all.sh` solo lo detiene vía `systemctl stop`.
- **Lista de devices rastreados (push)**: derivada de la BD
  (`TRACKED_KINDS = PROXIMITY, PRESENCE, SWITCH`), reconciliada cada 60 s. No hay
  `SENSOR_DEVICE_IDS` hardcodeado. El SWITCH se rastrea para conocer su estado real por push
  (sin cuota IoT Core).
- **Resync**: en cada `open`, `GET /v1.0/iot-03/devices/{id}/status` **solo** por device de
  `RESYNC_KINDS = PROXIMITY, PRESENCE` (el SWITCH nunca se sondea → sin cuota),
  rate-limited a 20 s, reenviado al webhook como `{devId, status:[{code,value,t}]}`.
- **Watchdog de silencio**: backstop de 15 min (`CONSUMER_SILENCE_MS`, default `900000`); el
  ping proactivo de 30 s detecta sockets muertos y el silencio en reposo (packs solo-puerta)
  es normal, por lo que un umbral corto causaba churn de reconexión.
- **Reintento ante fallo sin `close`** (p. ej. DNS `getaddrinfo EAI_AGAIN`): `scheduleReconnect()`
  se comparte entre `close` y `error` con guarda anti-dobles-timers, manteniendo backoff
  exponencial base 1 s.

### 3. Presencia (RF-52)

- Se elimina del pipeline de producción la semántica `far_detection ≤ 1 → ABSENT`.
- `far_detection` es config (cm) del dispositivo; solo aparece en `/dashboard-api/presence-calibrate/*`
  y en la calibración (`/simula` conserva su semántica propia de simulación).
- Presencia efectiva = `presence_state ∈ {presence, move}` → `PRESENT`; `none` → `ABSENT`.
- **`target_dis_closest` (RF-52.4.3)**: el 24G V3 lo declara pero reporta siempre `0`; no forma
  parte de ninguna decisión de presencia. El modo **prueba de paseo** (RF-52.4) reutiliza los
  endpoints `presence-calibrate/status|set` sin cambios de contrato (mismos campos, `persist:false`
  para aplicar en vivo).

### 4. `system-status` (RF-50.2.4)

`pulsar-consumer` mantiene el esquema `{expected, instances, pids, healthy, degraded}` con
`expected = 1`; `instances` debe ser 1 y `healthy = (instances === expected)`.

---

## Anexo F47 — Latencia, robustez de recepción y arranque consistente

### 1. Sonda CLI `bin/presence-latency-probe.js` (RF-53)

CLI de diagnóstico, sin contrato HTTP. Salida por stdout, una línea por observación:

```
[2026-09-17T11:17:12.917Z] PRESENCE PRESENT
  physical ≈ 2026-09-17T11:16:53.000Z (DELANTE_SENSOR)
  device_t = 2026-09-17T11:17:12.000Z   received_at = 2026-09-17T11:17:12.917Z
  deltas: physical→device=19.0s  device→db=0.9s  db→now=0.0s
```

Ejemplo de marcas por stdin / fichero `api/run/latency-marker`:

```
DELANTE_SENSOR 2026-09-17T11:16:53.000Z
```

Formato de marca: `<ETIQUETA> [ISO-8601]`; sin ISO se usa el instante de lectura.

**Garantía**: la sonda NO realiza peticiones a Tuya. Solo `EventSource`/HTTP local al SSE y
`mysql` en lectura.

### 2. Estado del consumer — `api/run/pulsar-consumer-status.json` (RF-54.4.2)

Fichero de runtime (no versionado). Esquema:

```json
{
  "connected": true,
  "last_msg_at": "2026-09-17T11:21:45.123Z",
  "last_pong_at": "2026-09-17T11:21:45.100Z",
  "known_devices": 2,
  "resyncs": 1,
  "updated_at": "2026-09-17T11:21:45.123Z"
}
```

- `connected`: estado del WS (`ws.readyState === OPEN`).
- `last_msg_at`: instante UTC del último mensaje recibido (cualquier DP).
- `last_pong_at` (**F50, aditivo**): instante UTC del último `pong` del servidor; `null` si
  nunca hubo. Es solo observabilidad: **no** fuerza reconexión (no está probado que Tuya
  responda siempre con pong).
- `known_devices`: tamaño de la lista reconciliada (incluye SWITCH desde F50).
- `resyncs`: contador de resyncs ejecutados desde el arranque.
- `updated_at`: instante de la última escritura del fichero.

Consumo: `system-status` expone estos datos en la entrada `pulsar-consumer` como
campos **ADITIVOS**, sin alterar el contrato F41:
`ws_connected` (bool), `ws_silent` (bool) y `status_reason`
(`ws_disconnected` | `ws_silent` | `null`). `healthy`/`degraded` siguen siendo
`(instances === expected)` / `(instances > expected)` (contracts.md §5).

### 3. `system-status` (RF-55, opcional)

Si se añade el pool del API, la entrada mantiene el esquema F41:

```json
{
  "api-server": {
    "label": "API server (pool)",
    "online": true,
    "expected": 16,
    "instances": 16,
    "healthy": true,
    "degraded": false
  }
}
```

### 4. Firmware ESP32 (RF-56)

- Nuevo log serie: `[QR] Encolado→POST: %lu ms` (tiempo desde el callback USB al inicio del
  POST) además del existente `[QR] Validación HTTP %d (%lu ms)`.
- Sin cambios de contrato HTTP ni de TLS. Prioridad del QR = reordenación del `loop()`.

---

# Fase 51: Ciclo de vida del QR de huésped (Bug 4)

## 1. `POST /api/v1/qr/validate` — `qr_expired` con ventana

El código de error `qr_expired` se mantiene **estable** (sin cambios de estructura). Se añade,
de forma **aditiva**, el campo `window` en el detalle de la respuesta de error para distinguir la
ventana agotada:

```json
403 {"error":{"code":"qr_expired","message":"...","details":{"jti":"<uuid>","window":"arrival"}}}
403 {"error":{"code":"qr_expired","message":"...","details":{"jti":"<uuid>","window":"usage"}}}
```

- `window: "arrival"` → nunca se escaneó y se agotó una ventana de llegada **finita**
  (`QR_ARRIVAL_WINDOW_MINUTES > 0`). Con llegada ilimitada (`<= 0`, default desde F205) este
  error no se alcanza.
- `window: "usage"`   → ya usado y se agotó `first_used_at + stays.duracion_minutos`.
- El `exp` sellado puede producir `qr_expired` **sin** `window` (comportamiento previo); los
  clientes deben tratar `window` como opcional.

`qr_already_used` deja de emitirse en el flujo de huésped (la reentrada dentro de la ventana de
uso es válida). No hay cambios en la respuesta 200 de éxito.

## 2. `qr_status` (en `/live` y SSE) — campos aditivos

`qr_status` conserva todos sus campos y añade cuatro. `consumed`, `revoked`, `expired`,
`scannable`, `jti`, `stay_id`, `expires_at` y `qr_text` mantienen su semántica.

```json
{
  "qr_status": {
    "scannable": true,
    "consumed": false,
    "revoked": false,
    "expired": false,
    "jti": "<uuid>",
    "stay_id": 123,
    "expires_at": null,
    "qr_text": "<token HMAC reconstruido de issued_at/expires_at>",
    "first_used_at": null,
    "valid_until": null,
    "arrival_deadline": null,
    "in_use": false
  }
}
```

| Campo | Tipo | Semántica |
|-------|------|-----------|
| `first_used_at` | `string\|null` | Instante del primer escaneo (UTC `DATETIME(3)`); `null` si no usado. |
| `valid_until` | `string\|null` | `first_used_at + duracion_minutos`; `null` si no usado. |
| `arrival_deadline` | `string\|null` | `issued_at + QR_ARRIVAL_WINDOW_MINUTES` (UTC `DATETIME(3)`); `null` con llegada ilimitada (`QR_ARRIVAL_WINDOW_MINUTES <= 0`). |
| `in_use` | `bool` | `true` si el QR ya tuvo su primer uso. |

`expired` pasa a calcularse así:

- Sin uso → con llegada ilimitada (`<= 0`, default) nunca expira por llegada; con ventana
  finita, `now > issued_at + QR_ARRIVAL_WINDOW_MINUTES`.
- Con uso → `now > valid_until` (o `first_used_at + duracion_minutos` si `valid_until` es `null`).

Cuando no hay credencial, los cuatro campos aditivos se devuelven a `null`/`false` junto al resto
del objeto por defecto.

## 3. Emisión — sello del token

Sin cambios de esquema de respuesta en `POST /api/v1/qr`: `issued_at` y `expires_at` siguen
presentes. F205: con llegada ilimitada `expires_at` es `null` (también en BD,
`qr_credentials.expires_at = NULL`). Con ventana finita, `expires_at` es
`issued_at + (QR_ARRIVAL_WINDOW_MINUTES + duracion_minutos)` con ventana finita; con llegada
ilimitada (F205, default) `expires_at` es `null` y el token se sella con `exp` centinela
`iat + 10 años` (`QrWindows::TOKEN_EXP_FALLBACK_SECONDS`). `room_type.qr_usage_window_minutes`
queda deprecado para el QR de huésped.

## 4. Configuración

| Variable | Default | Descripción |
|----------|---------|-------------|
| `QR_ARRIVAL_WINDOW_MINUTES` | `0` | Ventana de llegada global (minutos); común a todas las habitaciones. `<= 0` (o ausente) = llegada ilimitada (F205). Un valor positivo restaura la ventana clásica (rollback: `15`). |

---

# Fase 54: Batería de aceptación E2E (BLOCK 42)

## 0. Alcance

**No hay cambios de contrato de API.** Esta fase es exclusivamente un test de aceptación en
`api/bin/run-tests.sh` (BLOCK 42) sobre PROTO2 (`rooms.id=12`). Se documentan aquí las llamadas
que el test encadena y los campos de `/live` que usa como aserciones, para que una futura
modificación de contrato sepa qué rompe la aceptación.

## 1. Secuencia de llamadas

| # | Método y ruta | Auth | Códigos | Efecto/observación |
|---|---------------|------|---------|--------------------|
| S0 | `POST /dashboard-api/rooms/reset` | pública | 200 / 400 / 404 | Reset determinista previo (`{"room_id":12}`) |
| S1 | `POST /api/v1/qr` | `VB6-MAIN` + `Idempotency-Key` | 201 / 409 / 422 | Crea stay `RESERVED`; devuelve `stay_id`, `jti`, `qr_text`, `issued_at`, `expires_at` |
| S2 | `GET /api/v1/rooms/12/live` | pública | 200 / 404 | `active_stay.status`, `qr_status` |
| S3 | `POST /api/v1/qr/validate` | `RPI-DEV` | 200 / 403 | `RESERVED→OCCUPIED`, `first_used_at`, lock (SIMULATED) |
| S4 | `GET /api/v1/rooms/12/live` | pública | 200 | `active_stay.status=OCCUPIED`, `qr_status.in_use=true` |
| S5 | `POST /sim/rooms/12/presence` + `POST /sim/rooms/12/door` ×2 | `SIM-CLIENT` | 202 / 403 | `PRESENT` + `OPEN` + `CLOSED` |
| S6 | `GET /api/v1/rooms/12/live` | pública | 200 | `entry_confirmed_at` no nulo, `exit_deadline` nulo |
| S7 | `POST /sim/rooms/12/door` ×2 + `POST /sim/rooms/12/presence` | `SIM-CLIENT` | 202 | `OPEN`+`CLOSED` (post-entrada) + `ABSENT` |
| S8 | `GET /api/v1/rooms/12/live` | pública | 200 | `exit_deadline` no nulo |
| S9 | worker `bin/exit-scan.php` (no HTTP) | — | — | `OCCUPIED→EXITED`, sala `FREE`, `AUTO_LOCK` |
| S10 | `POST /api/v1/stays/{id}/close` | `ADMIN-CLI` + `Idempotency-Key` | 200 / 409 | `EXITED→CLOSED`; encola `stay.closed` en `outbox_vb6` |
| S11 | `GET /api/v1/stays/{id}/overstay` | `ADMIN-CLI` | 200 / 404 / 409 | Lectura de overstay (opcional) |

Notas de contrato relevantes:
- **No existe `POST /api/v1/stays`**: la estancia la crea `POST /api/v1/qr` (`QrIssueService`).
- `/sim/rooms/{id}/door|presence` exigen `SIMULATED_MODE=true` **o** `rooms.simulated_override=1`.
- `POST /api/v1/qr` puede responder `422 slot_not_rentable` fuera de franja rentable o
  `409 room_busy` si la sala tiene estancia activa (el test normaliza antes).
- `POST /api/v1/qr/validate` exige que `device_id` sea un `RPI` del pack de la sala
  (`403 device_mismatch`).
- `POST /stays/{id}/close` encola `stay.closed` (efecto de contrato conocido).

## 2. Campos de `GET /api/v1/rooms/12/live` usados como aserciones

```json
{
  "room_id": 12,
  "status": "FREE",
  "iot_session": { "door_state": "CLOSED", "presence_state": "ABSENT", "last_absent_since": "..." },
  "active_stay": {
    "id": 123, "status": "OCCUPIED", "duracion_minutos": 60,
    "first_entry_at": "...", "entry_confirmed_at": "..." 
  },
  "exit_deadline": "2026-09-28 10:00:09.000",
  "gap_seconds": 15,
  "exit_guard_seconds": 5,
  "entry_window_seconds": 90,
  "exit_check_seconds": 40,
  "qr_status": {
    "scannable": false, "consumed": true, "in_use": true,
    "first_used_at": "...", "valid_until": "...", "arrival_deadline": "..."
  }
}
```

Aserciones por paso:
- **S2**: `active_stay.status == "RESERVED"`, `qr_status.scannable == true`, `in_use == false`.
- **S4**: `active_stay.status == "OCCUPIED"`, `qr_status.in_use == true`.
- **S6**: `active_stay.entry_confirmed_at` no nulo, `iot_session.presence_state == "PRESENT"`,
  `door_state == "CLOSED"`, `exit_deadline` nulo.
- **S8**: `iot_session.presence_state == "ABSENT"`, `door_state == "CLOSED"`, `exit_deadline` no nulo.

> Formato de fechas de `/live`: `Y-m-d H:i:s.v` (espacio, sin `T`/`Z`), según la serialización
> vigente del proyecto.

## 3. Idempotencia

- Claves por ejecución: `Idempotency-Key: e2e-f54-qr-<ts>` (S1) y `e2e-f54-close-<ts>` (S10).
- `/sim/*` no requieren `Idempotency-Key`; `rooms/reset` es seguro de repetir.

## 4. No regresión de contrato

Al no añadir rutas, campos ni códigos, ningún consumidor existente se ve afectado. La fase solo
verifica contratos ya vigentes.

---

# Fase 55: Panel de aceptación manual `/pruebas`

## 1. Rutas nuevas (aditivas, sin auth — LAN/MVP)

| Método | Ruta | Cuerpo / Query | Respuestas |
|--------|------|----------------|------------|
| GET | `/pruebas` | — | `200 text/html` (panel) |
| POST | `/dashboard-api/acceptance/save` | `{run_id, operator, room_id, commit, started_at, updated_at, revision, config, tests}` | `200 {ok,run_id,saved_at}` · `400` (`run_id` inválido / `tests` ausente) · `500` (escritura) |
| GET | `/dashboard-api/acceptance/list` | — | `200 [ {run_id,operator,room_id,commit,started_at,updated_at,pass,fail,na,pending,total,green} ]` |
| GET | `/dashboard-api/acceptance/get` | `?id=<run_id>` | `200 <corrida>` · `400` (id inválido) · `404` |
| DELETE | `/dashboard-api/acceptance/delete` | `?id=<run_id>` | `200 {ok,deleted}` · `400` · `404` |

- `run_id` debe cumplir `^[A-Za-z0-9_-]{1,64}$` (si no, `400`) → sin path traversal.
- Persistencia: `api/run/acceptance/<run_id>.json`; el `summary` lo recalcula el servidor
  (`green` = `pending=0 && fail=0 && (naCountsAsGreen || na=0)`).

## 2. Catálogo (`public/assets/acceptance-tests.json`)

```json
{
  "version": 1,
  "room_id": 12,
  "blocks": [ { "id": "0", "name": "Precondiciones", "order": 0 } ],
  "tests":  [ { "id": "P1", "block": "0", "type": "shell", "title": "…",
                "action": "…", "expected": "…", "evidence": "…" } ]
}
```

`type ∈ {shell, nav, fisico, mixto}`. 53 pruebas, `id` único.

## 3. Snapshot de evidencia

`📸 Capturar estado` hace `GET /api/v1/rooms/<room_id>/live` y `GET /api/v1/health/deep` (mismo
origen) y adjunta a la prueba `{captured_at, room_id, live, health, errors[]}`. Son contratos ya
vigentes; no se modifican.

## 4. No regresión

Rutas aditivas; ningún contrato existente cambia. `api/run/` es gitignored (no se versionan datos).

---

# Fase 56: La puerta del croquis sigue al sensor físico (RF-63)

## 1. Sin cambios de contrato

F56 es **solo panel** (regla visual pura + render). No añade ni modifica rutas, campos,
códigos de estado ni formatos de `/live`, SSE, outbox o `/sim/*`.

Los campos existentes mantienen su semántica:

- `iot_session.door_state`: `OPEN` **solo** con `PROXIMITY OPEN` aplicado; el comando del relé
  no lo altera (ya era así en backend desde F28).
- `recent_events`: sigue incluyendo `OPEN OK` (comando); el panel deja de usarlo para pintar
  la puerta y lo conserva para el toast de acceso.
- `recent_presence` (solo `applied = 1`): fuente del pulso visual anti-colapso de la puerta.

## 2. No regresión

Ningún consumidor externo se ve afectado; la verificación es la regresión completa del runner
(`BLOCK 33` incluye los unit tests JS de la regla pura).

---

# Fase 57: Verificación de salida visible y coherente (RF-64)

## 1. Sin cambios de contrato

F57 es **solo panel** (ventana de verificación pura + render del timer). No añade ni modifica
rutas, campos, códigos de estado ni formatos de `/live`, SSE, outbox o `/sim/*`.

Campos existentes, sin cambios de semántica:

- `exit_deadline`: sigue emitiéndose solo con `presence_state = ABSENT`, ciclo de puerta
  acreditado, puerta `CLOSED` y `entry_confirmed_at`; el panel ahora lo usa como deadline
  **preferente** dentro de la ventana de salida.
- `exit_guard_seconds` / `entry_window_seconds` / `gap_seconds`: sin cambios. `gap_seconds`
  sigue siendo legacy y ya no se usa como total del arco en el panel.
- `iot_session.last_close_at`: ancla de la ventana local de 20 s
  (`DEFAULT_EXIT_VERIFY_SECONDS`); no cambia su formato.

## 2. No regresión

Ningún consumidor externo se ve afectado. El conteo de entrada (RF-46.4) conserva su anclaje y
ventana; la verificación es la regresión completa del runner (`BLOCK 33` incluye los unit tests
JS de la coreografía).

---

# Fase 58: Orden por milisegundos de los eventos de sensor (RF-65)

## 1. Formato de `occurred_at` (precisión)

- Sin cambios de forma: sigue siendo ISO-8601 UTC (`Y-m-d\TH:i:s.v\Z` para eventos reales de
  Tuya; un sello en segundos se acepta como fallback).
- **Cambio de precisión**: los eventos reales de Tuya conservan ahora los **milisegundos** del
  DP `status[].t` (antes se truncaban a segundos). Afecta a:
  - `presence_events.occurred_at` (la columna ya era `DATETIME(3)`),
  - `iot_session.last_door_event_at` / `last_presence_event_at`,
  - `recent_presence[].occurred_at` en `/live` y SSE (misma forma, con `.sss`).
- Los consumidores existentes parsean la fracción (el panel usa `Choreography.parseTime`);
  `strtotime()` de PHP la ignora donde solo se comparan segundos (regla de salida).

## 2. Idempotencia

El `event_fingerprint` lógico **no cambia** (`sha1(room|sensor|value|segundo)`): los reenvíos
del mismo hecho en el mismo segundo siguen colapsando. El orden entre eventos del mismo segundo
se decide por `occurred_at` en milisegundos (`stale` si es anterior al último aplicado).

## 3. No regresión

Rutas, códigos, campos y eventos `SIMULATED` intactos; sin migración (columnas `DATETIME(3)` ya
existentes). La verificación es la regresión completa del runner con el caso nuevo de llegada
invertida del mismo segundo.

---

# Fase 59: Un QR nuevo limpia el ciclo anterior (RF-66)

## 1. Semántica de creación/emisión (sin cambios de forma)

Toda creación de QR deja la habitación sin el ciclo anterior:

- `POST /dashboard-api/qr-test/create` → `201` (mismos campos), previa limpieza:
  `rooms.cooldown_until = NULL` + `iot_sessions` a `UNKNOWN`/marcas `NULL`.
- `POST /api/v1/qr` (emisión real) → igual semántica, conservando `room_busy` (409) y el resto
  de validaciones. Mismos campos de respuesta.
- `POST /dashboard-api/qr-test/reset` y `POST /dashboard-api/rooms/reset` reutilizan la misma
  limpieza (antes duplicada); sus pasos adicionales (revocar QR, cerrar estancias, deudas, luz)
  no cambian.

La limpieza **no** modifica `rooms.status`, estancias, credenciales ni deudas; no hay columnas ni
migraciones nuevas.

## 2. No regresión

Rutas, códigos y campos intactos; la coreografía (`ANTI_REENTRADA`), F56/F57/F58, la regla de
salida, la luz y las anomalías no se tocan. Verificación: regresión completa del runner con el
caso de cooldown + IoT sucios antes de crear/emitir.

---

# Fase 60: Tipo AlmacenBebidas, cámara IP y pack (RF-67/68)

## 1. Tipo de habitación (extiende `/api/v1/room-types`)

Los objetos `room_type` añaden dos campos (mismos endpoints y códigos):

```json
{
  "id": 7, "code": "ALMACEN_BEBIDAS", "name": "Almacén de bebidas",
  "grace_minutes": 5, "exit_presence_gap_seconds": 15, "reentry_cooldown_seconds": 20,
  "qr_usage_window_minutes": 30, "presence_entry_window_seconds": 90, "exit_check_seconds": 40,
  "warehouse_confirm_seconds": 40, "warehouse_exterior_margin_seconds": 5
}
```
- `POST`/`PATCH` aceptan ambos campos; validación pura devuelve `400 validation_error` con
  `field` si X ∉ [10,600] o M ∉ [0,60]. Ausentes en un tipo no-almacén (defaults del esquema).

## 2. Dispositivo `CAMERA` (extiende `/api/v1/devices*`)

Representación:
```json
{
  "id": 91, "pack_id": 5, "kind": "CAMERA", "subtype": "EXTERIOR",
  "external_id": "CAM-ALM-EXT", "label": "Cámara pasillo",
  "meta": { "rtsp_url": "rtsp://user:pw@host:554/...", "enabled": true,
            "record_enabled": true, "resolution": "1920x1080", "note": "" },
  "online": null, "battery_pct": null
}
```
- `POST /api/v1/devices/register` acepta `subtype` (obligatorio si `kind=CAMERA`); si falta o es
  inválido → `422 validation_error` (`subtype_required` / `subtype_invalid`).
- `PATCH /api/v1/devices/{id}` admite `subtype`, `label`, `meta_json`.
- `Device::allKinds()` incluye `CAMERA`; el resto de endpoints de dispositivos no cambian.
- **Privacidad**: `meta.rtsp_url` puede contener credenciales; las respuestas de listado del panel
  público la **enmascaran** (`rtsp://***`), y solo se devuelve completa en `/almacen-api/cameras`
  del módulo almacén (MVP LAN) o nunca en logs.

## 3. Pack

Sin cambios de contrato: el pack de almacén es un `device_packs` con devices `pack_id`
(`kind=CAMERA` incluido).

---

# Fase 61: Gestión de cámaras y directo con go2rtc (RF-68/72)

## 1. `/almacen-api/cameras`

- `GET /almacen-api/cameras?room_id=N` →
  ```json
  { "cameras": [ { "id": 91, "position": "EXTERIOR", "label": "Cámara pasillo",
      "enabled": true, "record_enabled": true, "online": true, "recording": false,
      "stream": "almacen_1_EXTERIOR", "live_url": "http://92.113.151.136:1984/stream.html?src=almacen_1_EXTERIOR" } ] }
  ```
  `online` es `true|false|null` (null = sin verificar); `recording` refleja
  `camera_recordings.status='RECORDING'`.
- `POST /almacen-api/cameras`
  Body `{ "room_id": 1, "pack_id": 5, "position": "INTERIOR", "external_id": "CAM-ALM-INT",
  "label": "…", "rtsp_url": "rtsp://…", "enabled": true, "record_enabled": true }` → `201`
  `{ "camera": {…} }`. `position` ∈ `EXTERIOR|INTERIOR`; `rtsp_url` obligatoria
  (`422 validation_error`).
- `PATCH /almacen-api/cameras/{id}` → `{ "camera": {…} }`. Tras crear/editar/borrar se invoca
  `go2rtc-sync`; si go2rtc falla → `502 upstream_error` pero la cámara queda persistida.
- `DELETE /almacen-api/cameras/{id}` → `200 { "ok": true }` (desactiva `enabled=0` y borra stream).
- `POST /almacen-api/cameras/sync` → `200 { "ok": true, "streams": N }`.

## 2. Directo (go2rtc)

- Nombre canónico de stream `almacen_<room_id>_<position>`; `live_url` apunta a
  `<GO2RTC_BASE>/stream.html?src=<stream>` (WebRTC/MSE). `GO2RTC_BASE` configurable en `.env`
  (`GO2RTC_BASE_URL`, por defecto `http://<host>:1984`).
- Si `GO2RTC_BASE_URL` no está configurada o go2rtc no responde → `live_url: null` y el panel
  muestra "directo no disponible"; nunca rompe la página.

---

# Fase 62: Permisos rol + excepción por empleado (RF-69)

## 1. `/almacen-api/access?room_type_id=N`

```json
{
  "room_type": { "id": 7, "code": "ALMACEN_BEBIDAS" },
  "roles": [ { "id": 1, "name": "Limpieza", "allowed": true } ],
  "workers": [ { "id": 3, "name": "Ana", "role_id": 1, "role_allowed": true,
                 "override": null, "effective": true } ]
}
```
`override` ∈ `"ALLOW" | "DENY" | null`; `effective` es el resultado de la política.

## 2. Modificaciones (públicas LAN)

- `PUT /almacen-api/access/role/{role_id}` body `{ "room_type_id": 7, "allow": true }`
  → `200 { "role": {…} }`. Reutiliza `assignRoomTypes`/`getRoomTypesForRole`.
- `PUT /almacen-api/access/worker/{worker_id}` body
  `{ "room_type_id": 7, "effect": "ALLOW" | "DENY" | null }` → `200 { "worker": {…} }`.
  `null` borra la excepción (vuelve al rol).
- Errores: `404 not_found` (worker/rol/tipo inexistente), `422 validation_error` (`effect` o
  `allow` inválidos).

## 3. Validación de QR de empleado (sin cambios de forma)

`POST /api/v1/workers/qr/validate` mantiene su request/response. Cambia **solo** la decisión
interna de permisos (excepción sobre rol). Rechazo por permisos: `403` con
`{"error":"access_denied","message":"…"}` y `access_event` `DENIED` con motivo
`access_denied`; **sin** abrir puerta ni crear grabaciones.

---

# Fase 63: Visitas y motor de grabación (RF-70/71)

## 1. `/almacen-api/visits`

`GET /almacen-api/visits?room_id=1&worker_id=&from=2026-09-30T00:00:00Z&to=…&outcome=&limit=50`
→
```json
{
  "visits": [
    { "id": 12, "room_id": 1, "worker": { "id": 3, "name": "Ana" },
      "entry_trigger": "QR", "outcome": "ENTERED",
      "qr_at": "2026-09-30T10:00:00.123Z", "entered_at": "2026-09-30T10:00:40.000Z",
      "exited_at": "2026-09-30T10:04:10.000Z",
      "recordings": [
        { "id": 40, "position": "EXTERIOR", "episode": "ENTRY", "status": "SAVED",
          "started_at": "…", "stopped_at": "…", "duration_s": 42, "size_bytes": 1234567,
          "video_url": "/almacen-api/recordings/40/video",
          "poster_url": "/almacen-api/recordings/40/poster" },
        { "id": 41, "position": "INTERIOR", "episode": "ENTRY", "status": "DISCARDED", "…": "…" }
      ] }
  ]
}
```
- `outcome` ∈ `ENTERED|NO_SHOW|ANONYMOUS|DENIED`; `entry_trigger` ∈ `QR|DOOR|PRESENCE`.
- Los registros `DISCARDED` no tienen `video_url` (o devuelve `410 gone`).
- `GET /almacen-api/visits/{id}` → `{ "visit": {…} }`; `404 not_found` si no existe.
- **F79 (RF-102.3)**: por defecto se **excluyen** los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`) y las visitas disparadas solo por `PRESENCE`
  (radar; F80/RF-103 las mantiene para el croquis en vivo, no para el listado).
  `include_no_show=1` las incluye; un `outcome=NO_SHOW` explícito también muestra los intentos.
  Los `NO_SHOW` con `QR` siempre se listan.
- **Revisado por F82/RF-105**: las visitas solo-`PRESENCE` ya no se ocultan por defecto.

## 1b. Origen de las señales del motor (F79, RF-102.1/102.2)

El motor del almacén ignora las señales que no son un ciclo real. El ingress Tuya propaga
`meta.source` (campo interno `_source` del payload; p.ej. `resync`) y el provider
(`TUYA|SIMULATED`). `WarehouseRecordingService::onSignal` no tiene efecto con
`provider=SIMULATED` o `source=resync`. No cambia la forma pública de ningún endpoint.

## 2. Máquina de estados (contrato interno)

Las transiciones de §27.2 del diseño no son un contrato HTTP externo; se exponen como
`warehouse_state.state` ∈ `IDLE|QR_PENDING|RECORDING_INSIDE|EXTERIOR_ONLY|EXIT_PENDING` dentro de
`/almacen-api/state`. Los tests unitarios cubren la tabla completa.

## 3. Motivos de resultado

- `NO_SHOW`: disparó pero no hubo presencia en X. En trigger `QR`, INT descartada y EXT guardada;
  en trigger `DOOR`, ambas descartadas.
- `DENIED`: permisos denegados; sin vídeo.
- `ANONYMOUS`: presencia sin QR identificado.

---

# Fase 64: Recorder y retención (RF-73)

## 1. Servido de grabaciones

- `GET /almacen-api/recordings/{id}/video` → `200 video/mp4` con `Accept-Ranges: bytes`,
  `ETag`, soporte `Range` (`206` con `Content-Range`, `416` fuera de rango, `304` si
  `If-None-Match`). `404 not_found` si no existe o `410 gone` si `status=DISCARDED`.
- `GET /almacen-api/recordings/{id}/poster` → `200 image/jpeg`; `404` si no hay miniatura.
- Ruta resuelta **siempre** validada bajo `data/cameras/` (anti path-traversal) → si no, `403`.

## 2. Retención (configuración)

- `system_settings` clave `warehouse.retention_days` (servicio `api`, categoría `warehouse`).
  Valor `1` en pruebas; `0`/negativo = sin borrado automático. Expuesto (solo lectura) en
  `/almacen-api/state.retention` = `{ "days": 1, "auto": true, "disk_used_pct": 41 }`.

## 3. Recorder

- No expone HTTP; su contrato es la fila `camera_recordings` (`status` y transiciones
  `PENDING→RECORDING→SAVED|DISCARDED|FAILED`) y `pid`/`stop_requested`. El daemon es el único que
  escribe `file_path`/`size_bytes`/`poster_path`.

---

# Fase 65: Panel `/almacen` (RF-74/75)

## 1. Página

- `GET /almacen` → `200 text/html`, página única pública LAN (sin login). Si falta el HTML →
  `404` (patrón `/dashboard`).

## 2. Estado en vivo

- `GET /almacen-api/state?room_id=1` →
  ```json
  {
    "room": { "id": 1, "code": "ALMACEN" },
    "warehouse": { "state": "RECORDING_INSIDE", "occupied": true,
      "current_visit": { "id": 12, "worker": {"id":3,"name":"Ana"},
                         "entered_at": "…", "seconds_inside": 120 },
      "presence": "PRESENT", "door": "CLOSED" },
    "cameras": [ { "position": "EXTERIOR", "recording": true, "online": true, "live_url": "…" } ],
    "recordings_active": [ { "position": "INTERIOR", "episode": "ENTRY", "started_at": "…" } ],
    "retention": { "days": 1, "auto": true, "disk_used_pct": 41 },
    "server_ts": "2026-09-30T10:02:00.000Z"
  }
  ```
- `GET /almacen-api/event-stream?room_id=1` → SSE con eventos `connected`, `state` (misma forma
  que arriba), `ping` cada 5 s y `close` (`max_lifetime`); `retry: 3000`. Bypass de middleware
  (patrón F46). La página reconecta y hace fallback a `state` cada 2 s.

## 3. Controles

- `POST /almacen-api/door/open` body `{ "room_id": 1 }` → `200 { "ok": true, "mode": "manual" }`;
  registra `access_event` (`OPEN`, `reason='manual_almacen'`). Rechaza `409 room_busy` si ya hay
  apertura en curso (misma guarda de LockService).
- `RF-75` (métricas, alertas, export CSV, snapshots, salud, abrir/forzar, multi-almacén) se
  especifican como **deseables**; sus endpoints concretos se congelarán en la fase en que se
  implementen (no bloquean F60–F66).

## 4. Forma de error común

`{ "error": "<snake_case>", "message": "<texto>", "field": "<opcional>" }` con `400/403/404/409/410/422/502`.

---

# Fase 66: No regresión (RF-76)

- Todas las rutas, códigos y campos de `/api/v1/*` y `/dashboard-api/*` existentes se mantienen.
- Sin excepción de permiso, la validación del QR de empleado resuelve **igual** que antes.
- El motor de grabación no actúa en habitaciones que no sean `ALMACEN_BEBIDAS`: huésped, QR de
  huésped, `stays`, deudas, anomalías y coreografía del panel no se ven afectados.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 44** nuevo.

---

# Fase 67: Croquis en vivo del almacén (RF-77)

## 1. `GET /almacen-api/state?room_id=`

**Aditivo** sobre la forma de Fase 65. Se añade el bloque `live`; ningún campo existente cambia.

```json
{
  "room": { "id": 12, "code": "PROTO2", "room_type_id": 7 },
  "warehouse": { "state": "IDLE", "occupied": false, "current_visit": null },
  "live": {
    "door_state": "OPEN",
    "presence_state": "ABSENT",
    "switch_state": "UNKNOWN",
    "last_open_at": "2026-10-01 05:17:34.773",
    "last_close_at": "2026-09-30 17:00:20.900",
    "last_absent_since": "2026-09-30 15:01:32.968"
  },
  "cameras": [ { "id": 324, "position": "EXTERIOR", "recording": false,
                 "enabled": true, "live_url": "…" } ],
  "recordings_active": [],
  "retention": { "days": 1, "auto": true, "disk_used_pct": 41 },
  "server_ts": "2026-10-01T08:00:00Z"
}
```

- `door_state ∈ {OPEN, CLOSED, UNKNOWN}`; `presence_state ∈ {PRESENT, ABSENT, UNKNOWN}`;
  `switch_state ∈ {ON, OFF, UNKNOWN}`.
- Sin fila en `iot_sessions` o sin `SWITCH`: valores `UNKNOWN` y timestamps `null`.
- Si no hay sala `ALMACEN_BEBIDAS`, se mantiene la forma actual (`room: null`,
  `warehouse: null`) **más** `"live": null`.

## 2. `GET /almacen-api/event-stream?room_id=`

- Misma forma de eventos (`connected`, `state`, `ping`, `close`); el evento `state` incluye el
  bloque `live`. El **fingerprint** que decide emitir `state` pasa a ser
  `md5(json_encode([warehouse, cameras, recordings_active, live]))`.

## 3. No regresión

- Rutas, códigos y campos existentes intactos. El bloque `live` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 45** nuevo.

---

# Fase 68: Reproducción de visitas (RF-78)

## 1. `GET /almacen-api/visits/{id}`

**Aditivo** sobre la forma de Fase 63/65. Cada elemento de `recordings` añade `requested_at`;
ningún campo existente cambia.

```json
{
  "visit": {
    "id": 42,
    "room_id": 12,
    "worker": { "id": 3, "name": "Ana" },
    "entry_trigger": "QR",
    "outcome": "ENTERED",
    "qr_at": "2026-10-01 09:13:48.120",
    "entered_at": "2026-10-01 09:13:52.400",
    "exited_at": "2026-10-01 09:18:20.900",
    "created_at": "2026-10-01 09:13:48.120",
    "recordings": [
      {
        "id": 501,
        "position": "EXTERIOR",
        "episode": "ENTRY",
        "trigger": "QR",
        "status": "SAVED",
        "started_at": "2026-10-01 09:13:49.000",
        "stopped_at": "2026-10-01 09:18:26.000",
        "duration_s": 277,
        "requested_at": "2026-10-01 09:13:48.300",
        "video_url": "/almacen-api/recordings/501/video",
        "poster_url": "/almacen-api/recordings/501/poster"
      }
    ]
  }
}
```

- `requested_at` (DATETIME(3)) es el instante en que el motor solicitó la grabación (más próximo
  al evento que `started_at`); se usa como origen de sincronización.
- Si un `recording` no tiene `requested_at`, el campo es `null` y el cliente cae a `started_at`.

## 2. No regresión

- Rutas, códigos y campos existentes intactos. `requested_at` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 46** nuevo.

---

# Fase 69: Vista en directo y encendido de cámaras (RF-79)

## 1. Endpoints reutilizados (sin rutas nuevas)

- `PATCH /almacen-api/cameras/{id}` body `{ "enabled": true }` → `200 { "camera": { "enabled": true, "live_url": "…" } }`.
- `POST /almacen-api/cameras/sync` → `200 { "ok": true, "streams": N }`.
- `GET /almacen-api/state` sigue exponiendo `cameras[].{id, position, enabled, live_url}` (F66/F67).

## 2. Contrato de comportamiento

- "Ver en directo" **no** modifica `record_enabled`.
- Tras encender y sincronizar, `GET /almacen-api/state` devuelve `enabled=true` y `live_url` no
  nulo para las cámaras encendidas.

## 3. No regresión

- Rutas, códigos y campos existentes intactos. Verificación: `bash bin/run-tests.sh` con
  **0 failures** y **BLOCK 47** nuevo.

---

# Fase 70: Directo de cámaras por MJPEG (RF-80)

## 1. `GET /almacen-api/state` y `GET /almacen-api/cameras`

**Aditivo**: cada cámara incluye `mjpeg_url`.

```json
{
  "id": 324,
  "position": "EXTERIOR",
  "enabled": true,
  "live_url": "http://92.113.151.136:1984/stream.html?src=almacen_12_EXTERIOR",
  "mjpeg_url": "https://cerraduras.josue.ink/almacen-live?id=324"
}
```

- `mjpeg_url` es `null` si `CAMERAS_LIVE_BASE_URL` no está definida (compatibilidad).
- `live_url` (go2rtc) se mantiene como fallback.

## 2. Servicio interno MJPEG (no es parte de la API pública)

- `GET /almacen-live?id=<deviceId>` (vía Apache → `127.0.0.1:8086/live`) →
  `200 multipart/x-mixed-replace; boundary=frame`.
- `GET /status` (solo local) → `{ "ok": true, "cameras": N, "streams": M }`.
- Cámara inexistente/no habilitada → `404`; sin URL RTSP → `404`.

## 3. No regresión

- Rutas, códigos y campos de `/almacen-api/*` intactos; `mjpeg_url` es **aditivo**.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 48** nuevo.

---

# Fase 71: Presencia real del almacén y frescura de señal (RF-81 / RF-82)

## 1. `GET /almacen-api/state` — bloque `live` (aditivo)

```json
{
  "live": {
    "door_state": "CLOSED",
    "presence_state": "PRESENT",
    "switch_state": "ON",
    "last_open_at": "2026-10-02 09:10:37.900",
    "last_close_at": "2026-10-02 09:11:21.092",
    "last_absent_since": null,
    "door_age_seconds": 321,
    "presence_age_seconds": 3
  }
}
```

- `door_age_seconds` / `presence_age_seconds`: entero ≥ 0 = segundos desde el último evento
  **recibido** de ese sensor (`presence_events.received_at`); `null` si nunca hubo evento.
- No se elimina ni renombra ningún campo previo. `server_ts` sigue siendo el ancla temporal.

## 2. Comportamiento de dominio

- Para salas `ALMACEN_BEBIDAS`, un `PRESENT` de `PRESENCE` (TUYA) se aplica a
  `iot_sessions.presence_state` sin exigir estancia ni ventana de entrada.
- `GET /almacen-api/state` refleja `warehouse.occupied=true` y `live.presence_state="PRESENT"`
  mientras el sensor detecta presencia.
- `POST /api/v1/presence/events` (sensor=PRESENCE, value=PRESENT) sobre una sala de almacén
  devuelve `accepted=true` y `derived_state.presence_state="PRESENT"` (antes `ABSENT` con
  `discard_reason=no_context`).

## 3. No regresión

- Rutas, códigos y campos existentes intactos; `door_age_seconds`/`presence_age_seconds` son
  **aditivos**. El comportamiento F48 de habitaciones de huésped no cambia.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 49** nuevo.

---

# Fase 72: Estado persistente de la puerta y resync periódico (RF-83 / RF-84)

## 1. Contrato de comportamiento del croquis (puerta)

- `door_state = OPEN` (o pulso F56 vigente) → chip **`PUERTA ABIERTA`**, independientemente de
  `door_age_seconds`.
- `door_state = CLOSED` → chip **`PUERTA CERRADA`**, independientemente de `door_age_seconds`.
- `door_state` ausente/`UNKNOWN` → chip **`PUERTA SIN DATOS`**.
- `door_age_seconds` / `presence_age_seconds` permanecen en `live` como **diagnóstico** y no
  alteran ningún chip.

## 2. Contrato interno del resync periódico (no es API pública)

- Variable de entorno `CONSUMER_DOOR_RESYNC_MS` (por defecto `600000`).
- Solo se sondea `kind = PROXIMITY` por REST (`/v1.0/iot-03/devices/{id}/status`).
- Con `WS` no conectado, o presupuesto `tuya-quota.json` agotado, el ciclo se omite sin error.
- El estado sondeado se reenvía a `POST /api/v1/tuya/webhook` (mismo camino que el push), por lo
  que `presence_events.received_at` se refresca y una transición perdida se aplica.

## 3. No regresión

- Sin rutas nuevas ni campos eliminados; `door_age_seconds`/`presence_age_seconds` se mantienen.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 50** nuevo.

---

# Fase 73: Tope de grabación en pruebas y purga del almacén (RF-85 / RF-86)

## 1. Contrato interno del recorder (no es API pública)

- Variable de entorno `WAREHOUSE_MAX_RECORDING_SECONDS` (entero ≥ 0; por defecto `0` = sin
  límite).
- Al alcanzar el tope, la fila `camera_recordings` pasa de `RECORDING` a `SAVED` con
  `duration_s` ≤ tope + 1 tick y `file_path` final (`.mp4`), conservando el póster.
- No se crean nuevos clips hasta que el motor emita `A_START_*`.

## 2. Herramienta de mantenimiento (no es API pública)

- `php bin/warehouse-purge.php --room=N` (o `--all`) → resumen
  `recordings=<n> visits=<n> state=<n> files=<n>`.
- Solo elimina ficheros cuya ruta real quede dentro de `data/cameras/`.

## 3. No regresión

- Rutas, códigos y campos de `/almacen-api/*` intactos.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 51** nuevo.
---

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

## 1. Contrato de comportamiento

- **No existe** ningún sondeo REST periódico a Tuya. El consumer no define
  `CONSUMER_DOOR_RESYNC_MS` ni un temporizador que llame a `/devices/{id}/status`.
- El estado de puerta/presencia entra **solo por push** y persiste como último estado conocido
  (RF-83); no se refresca por tiempo.
- Se conserva **únicamente** el resync puntual al (re)conectar el WS (event-driven, pre-F72).

## 2. API pública

- `GET /almacen-api/state` y el SSE no cambian: siguen exponiendo `live` con
  `door_state`, `presence_state`, `switch_state`, `last_*` y `*_age_seconds` (diagnóstico).

## 3. No regresión

- Sin rutas nuevas ni campos eliminados; se elimina únicamente el resync periódico interno.
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 50** actualizado (la sección
  de polling periódico de Fase 72 §2 queda **derogada**).

---

# Fase 75: Refresco de sensores del almacén bajo demanda (RF-88/89/90)

## 1. `POST /almacen-api/sensors/refresh` (nueva, aditiva)

Request opcional:
```json
{ "room_id": 12 }
```
Respuestas:
```json
// lectura realizada
{ "ok": true, "probed": true, "reason": "ok",
  "state": { "room": {...}, "live": {...}, "warehouse": {...} } }

// cooldown vigente (sin gastar crédito)
{ "ok": true, "probed": false, "reason": "throttled", "state": { ... } }

// cuota/backoff de Tuya o error de red
{ "ok": false, "probed": false, "reason": "quota|unavailable", "error": "..." }
```
- La ruta es **pública LAN** (igual que el resto de `/almacen-api/*`), sin autenticación.
- **Nunca** se invoca por temporizador. Cooldown por defecto 1800 s
  (`ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS`), persistido en `devices.meta_json.status_probed_at`.

## 2. Semántica de presencia del almacén (RF-89)

- En `ALMACEN_BEBIDAS`, `PRESENT` solo se aplica con `tuya_raw_val="presence"`; `move` → `no_context`.
- `ABSENT` siempre se aplica. Contrato de `GET /almacen-api/state` sin cambios (mismos campos).

## 3. No regresión

- `GET /almacen-api/state`, SSE y `/api/v1/*` intactos; la nueva ruta es aditiva.
- `run-tests.sh` no borra el estado de la sala de almacén (RF-90).
- Verificación: `bash bin/run-tests.sh` con **0 failures** y **BLOCK 52** nuevo.

---

# Fase 76: Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

## 1. Semántica de presencia del almacén (sin cambios de API)

- `PRESENT` en `ALMACEN_BEBIDAS` solo se aplica si `tuya_raw_val="presence"` **y**:
  - `door_state ≠ OPEN`, y
  - hay ventana de entrada (apertura/cierre recientes) **o** una visita ENTRADA con trigger
    `DOOR`/`QR` sin apertura posterior.
- En caso contrario → `discard_reason="no_context"` (auditado en `presence_events`).
- `ABSENT` se sigue aplicando siempre. `GET /almacen-api/state` no cambia de forma.

## 2. Ancla de estancia

- `WarehouseRecordingServiceInterface::activeEnteredVisitAt()` (interno, no API pública): solo
  visitas `entry_trigger IN ('DOOR','QR')`; las de `PRESENCE` no anclan.

## 3. No regresión

- Rutas y campos intactos; el comportamiento F48 de huéspedes no cambia.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 52** amplía marcadores F76.

## 4. Fase 77 (panel /almacen): cambios aditivos

- `GET /almacen-api/state` → bloque `live` añade `door_stale` (bool) y `door_stale_seconds` (int);
  `switch_state_inferred` (`"ON"|"OFF"|null`). No cambia la forma de los campos existentes.
- `door_age_seconds`/`presence_age_seconds` cambian de fuente (último evento **aplicado**), más honesta.
- `GET /almacen-api/recordings/{id}/video|poster`: sirve el fichero resolviendo desde `api/` (200).
- `api/run/tuya-quota.json` pasa a ser escrito también por el resync REST del consumer Pulsar.
- Sin rutas nuevas ni eliminación de campos.

---

# Fase 80: Presencia del almacén en tiempo real (RF-103)

## 1. Semántica de presencia del almacén (sin cambios de forma de API)

- En `ALMACEN_BEBIDAS` todo `PRESENT` de provider TUYA (`tuya_raw_val` `presence` **o** `move`) se
  aplica (`iot_sessions.presence_state=PRESENT`); no hay veto por puerta `OPEN` ni exigencia de ciclo
  de puerta. `ABSENT` (`none`) se aplica siempre.
- `GET /dashboard-api/event-stream` (panel de huéspedes) y la credibilidad F48 de habitaciones **no
  cambian**.
- Deroga la semántica de Fase 76 (RF-91.2/RF-92.1).

## 2. `GET /almacen-api/state` — bloque `live` (aditivo)

- Añade `live.recent_presence`: lista de los últimos eventos de presencia **aplicados** con
  `{ sensor: "PRESENCE", value: "PRESENT"|"ABSENT", occurred_at: "<MySQL UTC>" }` (máx. 10, más
  reciente primero); `[]` si no hay.
- Campos existentes (`door_state`, `presence_state`, `switch_state`, `last_open_at`, `last_close_at`,
  `last_absent_since`, `door_age_seconds`, `presence_age_seconds`, `door_stale_seconds`, `door_stale`,
  `switch_state_inferred`) no cambian de forma.
- El evento SSE `state` de `/almacen-api/event-stream` incluye `live.recent_presence` y lo considera
  en su fingerprint.

## 3. No regresión

- Sin rutas nuevas ni eliminación de campos; `/dashboard` intacto.
- Sin sondeo periódico de Tuya (RF-101).
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 53** nuevo.

---

# Fase 81: Cierre de visita del almacén (RF-104)

## 1. API pública: sin cambios

- **No se añaden ni modifican endpoints**.
- `GET /almacen-api/state` mantiene su forma: `live.presence_state` sigue siendo la autoridad del
  croquis. No cambian `door_state`, `presence_state`, `switch_state`, `last_*` ni los campos
  aditivos de fases anteriores.

## 2. Contrato de comportamiento del motor (interno)

- **Inicio** (cualquiera de los 3 disparadores):
  - `QR_OK` o `DOOR_OPEN` → `QR_PENDING` (`CREATE_VISIT`, arrancan EXT+INT, `X`).
  - `PRESENT` → `RECORDING_INSIDE` (`CREATE_VISIT`, `CONFIRM_ENTRY`, arrancan EXT+INT).
- **Fin** (desde `RECORDING_INSIDE`):
  - `ABSENT` → `STOP_INT`, `MARK_EXIT`, `SET_DEADLINE_M` → `EXIT_PENDING`.
  - `DOOR_CLOSE_ABSENT` (cierre con `presence_state ≠ PRESENT`) → idéntico → `EXIT_PENDING`.
  - `DOOR_CLOSE` (cierre con `presence_state = PRESENT`) → no-op → `RECORDING_INSIDE`.
- El clip EXTERIOR continúa durante el margen `M` de `EXIT_PENDING`; `M_EXPIRED` cierra la visita
  (contrato de Fase 63 sin cambios).

## 3. Croquis (lógica pura, sin API nueva)

- `deriveCroquis` devuelve `phase='inside'` si hay presencia (`PRESENT`/`occupied`),
  independientemente de `door_state`; `near` si solo hay puerta abierta; `outside` por defecto.
- El panel consume el bloque `live` ya existente; no requiere campos nuevos.

## 4. Sin cuota Tuya

- El cierre se decide con la sesión IoT mutada por push; no se añade ninguna llamada a la API de
  Tuya (hereda RF-101).

## 5. No regresión

- Sin rutas nuevas ni campos eliminados; `QR_PENDING` intacto.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; BLOCK del runner con marcadores F81.

---

# Fase 82: Listado de visitas del almacén con presencia (RF-105)

## 1. `GET /almacen-api/visits` — cambio de comportamiento por defecto

- **Breaking intencional** (único consumidor el panel interno de `/almacen`): las visitas con
  `entry_trigger='PRESENCE'` se listan **por defecto**, sin parámetros.
- Se mantiene la exclusión por defecto de los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`). `include_no_show=1` sigue incluyéndolos; un
  `outcome=NO_SHOW` explícito también los muestra.
- **Forma del JSON sin cambios**: `visits[]` conserva los mismos campos y tipos que las fases
  anteriores. Solo cambia el conjunto devuelto por defecto.

## 2. Sin cuota Tuya

- El listado se resuelve con consultas locales a BD; no se añade ninguna llamada a la API de Tuya
  (hereda RF-101).

## 3. No regresión

- Sin rutas nuevas ni campos eliminados.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; BLOCK del runner con marcadores F82.

---

# Fase 83: Presencia fiel en el panel del almacén (RF-106)

## 1. `GET /almacen-api/state` — campos aditivos y cambio de semántica

**Bloque `live` (aditivo)**:
- `live.presence_active` (bool): presencia real del radar (`presence_state='PRESENT'`).
- `live.presence_known` (bool): hay lectura del radar (`PRESENT`/`ABSENT`); `false` cuando
  `presence_state='UNKNOWN'`.
- Los campos previos (`presence_state`, `door_state`, `recent_presence`, `last_*`, `*_age_seconds`, …)
  conservan su forma.

**Bloque `warehouse`**:
- **Cambio de semántica de `warehouse.occupied`** (breaking semántico intencional; único consumidor el
  panel interno `/almacen`): antes = "visita activa" (`outcome='ENTERED'`); ahora = **presencia real**
  con fallback:
  - `presence_state='PRESENT'` → `true`;
  - `presence_state='ABSENT'` → `false` (aunque exista visita enlazada);
  - `presence_state='UNKNOWN'` → `true` solo si hay visita activa confirmada sin salida
    (`outcome='ENTERED'` y `exited_at IS NULL`).
- `warehouse.exiting` (bool, aditivo): estado `EXIT_PENDING` **o** visita con `exited_at` marcado
  (cámara EXTERIOR aún en el margen `M`).

**Bloque `warehouse.current_visit`**:
- `exited_at` (string MySQL UTC | null, aditivo): hora de salida registrada por el motor.

## 2. Comportamiento de representación y sin cuota

- El croquis (`croquis-logic.js`, pura) deriva `personInside` de la presencia **conocida**
  (`PRESENT`/`ABSENT`) y solo usa `occupied` como fallback con `UNKNOWN`; un `PRESENT` anterior no
  vuelve a colocar al muñeco dentro tras un `ABSENT`. El panel (`almacen.js`) muestra `SALIENDO` /
  `OCUPADO` / `LIBRE` y "Dentro" solo con `PRESENT`.
- El motor F81/RF-104.4 (cierre con presencia interior no termina la visita) **no cambia**.
- Sin nuevas rutas ni parámetros; sin sondeo periódico ni llamadas a la API de Tuya (RF-101 intacto):
  todo se resuelve con el estado ya persistido por push.

## 3. No regresión

- `/dashboard`, el motor de grabación y los contratos de las fases previas quedan intactos.
- Verificación: `cd /root/cerraduras/api && bash bin/run-tests.sh` con **0 failures**; **BLOCK 56**
  nuevo con marcadores F83.

## 4. Nota F80/F81

- Revisa parcialmente la Fase 80/RF-103.4 (la fase del croquis ya no se recoloca a `inside` por un
  `PRESENT` anterior a un `ABSENT`) y la Fase 81/RF-104.5 (con `UNKNOWN` + visita activa el muñeco se
  muestra atenuado, sin afirmar presencia).
- La Fase 82/RF-105 (listado de visitas) no se ve afectada.

---

# Fase 84: Antiruido del radar y reproducción fiel de la puerta (RF-107 / RF-108)

## 1. Base de datos

- `warehouse_visits.outcome` admite el nuevo valor **`NOISE`** (migración `0122`).
- `room_types` incorpora los umbrales configurables (idempotente):
  `warehouse_presence_min_moves` (def. 2), `warehouse_presence_min_events` (def. 3),
  `warehouse_presence_static_seconds` (def. 300).

## 2. `GET /almacen-api/visits` — conjunto devuelto por defecto

- **Cambio de comportamiento** (único consumidor el panel interno `/almacen`): se ocultan por defecto
  las visitas con `outcome='NOISE'` (falsos positivos del radar), además de los `NO_SHOW` con
  `entry_trigger='DOOR'` ya ocultos (F79). Se muestran con `include_noise=1` o `outcome=NOISE`.
- **Forma del JSON sin cambios**: `visits[]` conserva campos y tipos; solo cambia el conjunto por
  defecto. `include_no_show` mantiene su semántica.

## 3. `GET /almacen-api/visits/{id}` — campo aditivo `door`

```json
{
  "visit": {
    "...": "campos actuales sin cambios",
    "door": {
      "state_at_start": "OPEN" | "CLOSED" | null,
      "events": [ { "value": "OPEN"|"CLOSED", "occurred_at": "YYYY-MM-DDTHH:MM:SS.mmmZ" } ]
    }
  }
}
```

- `state_at_start`: último `PROXIMITY` **aplicado** anterior a `created_at` de la visita.
- `events[]`: eventos `PROXIMITY` aplicados en la ventana de la visita, ordenados por `occurred_at`.
- **Aditivo**: los clientes que no lo lean no se ven afectados.

## 4. Sin cuota Tuya / no regresión

- Todo se resuelve con BD local y push ya persistido; no se añade ninguna llamada a la API de Tuya
  (RF-101 intacto) ni sondeo periódico.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 57** nuevo con marcadores F84.
  Los tests F80 (credibilidad al instante) permanecen.

---

# Fase 85: Modelo de detección del pack almacén (RF-109…RF-114)

## 1. `POST /almacen-api/sensors/refresh`

- **Forma sin cambios**: petición `{ room_id? }`; respuesta `{ ok, probed, reason?, applied?, error?, state }`.
- **Comportamiento nuevo**: si el cooldown está vigente **pero** `state.live.door_stale === true` y hay
  un evento `PROXIMITY` aplicado posterior a `devices.meta_json.status_probed_at`, se ejecuta la
  lectura y se responde con `reason:"unresolved_transition"` (valor **aditivo** de `reason`; los
  existentes `ok`/`throttled`/`no_door_sensor`/`unavailable`/`quota` no cambian).
- Se mantiene el respeto al presupuesto compartido (`api/run/tuya-quota.json`).

## 2. Motor de visitas de almacén (`warehouse_visits`)

- **Sin cambio de forma**: `entry_trigger` ∈ `QR|DOOR|PRESENCE`; `outcome` ∈
  `ENTERED|NO_SHOW|ANONYMOUS|DENIED|NOISE`; campos y tipos iguales.
- **Cambio de comportamiento**:
  - Una **re-entrada** tras `ABSENT` crea una **fila nueva** con `entry_trigger='PRESENCE'` (la
    anterior conserva su `exited_at`).
  - `QR_OK` (o `QR_OK`+apertura) **sin** presencia en `X` descarta **todas** las grabaciones
    (`camera_recordings.status='DISCARDED'`) y deja la visita en `NO_SHOW`.
- **`camera_recordings`**: la visita nueva genera sus propias filas EXT+INT; el recorder no arranca
  un `PENDING` cuyo `device_id` ya tenga una fila `RECORDING` (sin cambio de esquema).

## 3. `room_types.warehouse_reentry_context_seconds`

- Columna nueva (migración `0123`), `INT UNSIGNED NOT NULL DEFAULT 300`, idempotente.
  `ALMACEN_BEBIDAS` queda a `300`. Configura RF-112 sin desplegar.

## 4. `POST /almacen-api/door/open`

- **Forma sin cambios**. Efecto lateral aditivo: emite `EV_DOOR_OPEN` al motor del almacén con
  `source='panel'`. La respuesta puede incluir `visit_started` (booleano, **aditivo**); los clientes
  actuales lo ignoran.

## 5. Panel `/almacen` (UI)

- Filtro de resultados: nueva opción `NOISE` y checkbox **"mostrar descartes"**
  (`include_noise=1` / `include_no_show=1`). **Sin rutas nuevas**.
- El croquis mantiene `PUERTA SIN DATOS` para `door_stale` y se auto-recupera con la sonda acotada.

## 6. Sin cuota Tuya / no regresión

- Todo se resuelve con push ya persistido + BD local; la única sonda REST nueva es la de
  `sensors/refresh` (ya existente, con presupuesto y cooldown). No se añade ningún temporizador.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 58** nuevo con marcadores F85.

---

# Fase 86: Puerta fiel ante reportes repetidos (RF-115)

## 1. `presence_events.discard_reason` — valor aditivo `refresh`

- La columna es `VARCHAR(16)`; se admite el valor **`refresh`** para los reportes reales de puerta
  con el mismo valor (aplicados al estado pero auditados como descarte-refresco). **Sin migración**
  y sin cambio de forma.
- Valores existentes sin cambios: `duplicate`, `stale`, `noop`, `no_context`.

## 2. Estado IoT (`iot_sessions`)

- **Sin cambio de forma**. Comportamiento: un `refresh` de `PROXIMITY` actualiza
  `last_door_event_at` y `last_open_at`/`last_close_at` sin cambiar `door_state`/`last_door_value`.
- `GET /almacen-api/state` refleja la frescura resultante (`door_age_seconds`/`door_stale`) sin
  campos nuevos.

## 3. Motor del almacén

- **Sin cambio de forma**. Un `refresh` de puerta alimenta `WarehouseRecordingService::onSignal`
  como si fuera un APPLY; en `IDLE`, un `OPEN` crea visita `DOOR` (consistente con RF-109).
- RF-112 queda revisada: la re-entrada exige `door_state='OPEN'` (contexto de puerta).

## 4. Sin rutas nuevas / sin cuota / no regresión

- No se añaden endpoints ni llamadas a Tuya; el resync REST sigue en `noop`.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 59** nuevo con marcadores F86.

---

# Fase 87: Veracidad de presencia y limpieza de grabaciones (RF-116…RF-121)

## §F87.1 `GET /almacen-api/state` — `live.presence_stale` (aditivo)

- **Forma sin cambios** salvo un campo **aditivo** en `live`:
  ```json
  "live": {
    "presence_state": "PRESENT",
    "presence_age_seconds": 612,
    "presence_stale": true,
    "door_stale_seconds": 300,
    "door_stale": false
  }
  ```
- `presence_stale` (bool) = `presence_state === 'PRESENT'` y `presence_age_seconds` es `null` o
  supera `PRESENCE_STALE_SECONDS` (def. 180). Los clientes que lo ignoren no cambian.
- `warehouse.occupied` pasa a `false` cuando la presencia está stale (asesorar LIBRE), sin cerrar la
  visita ni cambiar `warehouse.state`. Semántica aditiva, misma forma del bloque `warehouse`.

## §F87.2 Panel `/almacen` (UI) — presencia honesta

- El croquis usa `presence_stale`: chip de presencia "SIN DATOS" y `personInside=false`; no se pinta
  el monigote dentro. **Sin rutas nuevas** y sin polling.

## §F87.3 Evidencia de visita por presencia (interna)

- **Sin cambio de formato de API**. Cambia el criterio interno de `PresenceEvidence::isConfirmed`:
  confirmación por `moves >= min_moves` (def. 2), `seconds >= static_seconds` (def. **1800**) o
  evento de puerta aplicado. `min_events` deja de usarse.
- Migración `0124` (idempotente): `warehouse_presence_static_seconds` default `1800` y valor `1800`
  para `ALMACEN_BEBIDAS`; declara `system_settings.warehouse.retention_days='1'` sin pisar valores.

## §F87.4 Grabación fiel al ciclo de puerta (interna)

- Nueva acción `A_ENSURE_RECORDING` (interno del motor). `RECORDING_INSIDE + DOOR_OPEN` la emite; el
  servicio arranca EXT+INT solo si no hay grabación `PENDING`/`RECORDING` para la visita.
- El tope `WAREHOUSE_MAX_RECORDING_SECONDS` (60 en pruebas) **no cambia**; no se encadenan clips.

## §F87.5 Descarte de grabaciones (interno / datos)

- `camera_recordings` gana uso de `discard_requested` sobre estados distintos de `DISCARDED`. Sin
  cambio de columnas. El recorder borra fichero + póster y pasa a `DISCARDED`.

## §F87.6 Retención (operativa)

- Sin cambios de API. Nuevo timer systemd diario que ejecuta `warehouse-retention.php`; el
  presupuesto de cuota Tuya no se toca (solo BD/filesystem).

## §F87.7 Sin cuota / no regresión

- Ningún endpoint, job ni timer llama a la API de Tuya. La única sonda REST sigue siendo
  `POST /almacen-api/sensors/refresh` (bajo demanda).
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 60** nuevo con marcadores F87.

---

# Fase 88: Presencia robusta por fusión de sensores (RF-122…RF-126)

## §F88.1 `POST /almacen-api/motion` (nuevo)

- **Uso interno** (loopback, LAN sin auth): el worker de movimiento publica que una cámara ha
  detectado movimiento.
- Request: `{ "device_id": 325 }`.
- Respuesta `200`: `{ "ok": true, "device_id": 325, "at": "2026-10-08 10:00:00.123" }`.
- `400` si falta `device_id`; `404` si no es una cámara de una sala `ALMACEN_BEBIDAS`.
- Efecto: `devices.last_motion_at = UTC_TIMESTAMP(3)`. Sin cuota Tuya.

## §F88.2 `GET /almacen-api/cameras` y `GET /almacen-api/state` (aditivo)

- Cada cámara añade:
  ```json
  { "last_motion_at": "2026-10-08 10:00:00.123", "motion_active": true }
  ```
- `live` añade `motion_active` (bool) y `motion_age_seconds` (int|null). Los campos anteriores no
  cambian de forma.

## §F88.3 Decisión de presencia (interna)

- Nuevo valor de `presence_events.discard_reason`: **`uncorroborated`** (`VARCHAR(16)` lo admite;
  sin migración de columna).
- Un `PRESENT` de radar `TUYA` en `ALMACEN_BEBIDAS` sin evidencia física se audita `uncorroborated`
  y **no** cambia `iot_sessions` ni dispara el motor del almacén.
- Evidencia física = movimiento de cámara INTERIOR reciente (`FUSION_MOTION_WINDOW_SECONDS`, def.
  20 s) **o** evento de puerta reciente (`FUSION_DOOR_WINDOW_SECONDS`, def. 90 s). Configurable por
  `.env`; `FUSION_INCLUDE_EXTERIOR` (def. false) añade la cámara EXTERIOR.

## §F88.4 `devices.last_motion_at` (migración 0125)

```sql
ALTER TABLE devices ADD COLUMN IF NOT EXISTS last_motion_at DATETIME(3) NULL;
```
Columna idempotente, sin backfill.

## §F88.5 Sin cuota / no regresión

- El worker de movimiento y `POST /almacen-api/motion` son locales; no tocan Tuya.
- Verificación: `bash bin/run-tests.sh` con **0 failures**; **BLOCK 61** nuevo con marcadores F88.

---

# Fase 89: Contrato interno del firmware productivo R35D-B

> **No hay cambios de contrato HTTP.** Se reutilizan exactamente los endpoints
> de F1/F33/F39/F40 documentados arriba. Esta sección fija el contrato de
> hardware/operación del sketch `scanner-relay-prod-r35d.ino`.

## §F89.1 Pines y niveles

| Recurso | GPIO | Contrato |
|---|---|---|
| UART1 RX — R35D-B | 18 | Entrada, 9600 8N1 |
| UART1 TX — R35D-B | 17 | Salida, no se usa en operación normal |
| DIR RS-485 | 7 | Salida: **LOW = lectura**, HIGH = escritura |
| Cerradura | 15 | Salida **activo-alto**: HIGH = activado, LOW = reposo |
| LED rojo externo | 1 | Salida; ON = cerrado |
| LED verde externo | 2 | Salida; ON = apertura (3 s) |
| Pulsador | 9 | Entrada `INPUT_PULLUP`; LOW = pulsado |

- El LED verde integrado de la placa está en GPIO15 (macro `LED_GREEN` del
  variant) y **no** es el indicador de apertura: parpadea con la cerradura.
- `Serial1` se inicializa en `setup()`, después de `initVariant()`. El sketch no
  habilita el host USB ni reutiliza GPIO17/18 como control USB.

## §F89.2 Protocolo del lector

- Texto ASCII imprimible terminado en **CRLF** (`0D 0A`). **No es MODBUS.**
- El firmware cierra tramas por `\n` o por silencio de 120 ms, recorta CR/LF y
  rechaza bytes no imprimibles. `QR_MIN_LEN = 8`; **no** exige dos puntos.
- El texto se envía tal cual a `POST /api/v1/qr/validate`:
  ```json
  {"qr_text":"<texto leído>","device_id":"<chipId>"}
  ```
  Solo HTTP 200 inicia la apertura. No hay token hardcodeado.
- Mismo token: ignorado durante 2000 ms.

## §F89.3 Secuencia de cerradura

```text
GPIO15 HIGH 250 ms
125 × (HIGH 1 ms / LOW 1 ms)
30  × (HIGH 5 ms / LOW 5 ms)
GPIO15 LOW (reposo)
```

- Se ejecuta en una tarea FreeRTOS dedicada; no bloquea `loop()` ni TLS.
- `checkLock` (comando `check`) hace un pulso de 5 ms HIGH y no se solapa con
  una apertura.

## §F89.4 LEDs y pulsador

- Reposo: rojo ON, verde OFF.
- Apertura: rojo OFF, verde ON durante `OPEN_LED_MS` (3000); después vuelve a
  reposo.
- Diagnóstico de arranque por parpadeos del **rojo** (1 normal, 2 cuelgue SW,
  3 brownout), restaurando rojo fijo.
- GPIO21: identify en runtime; mantenido al arrancar ejecuta
  `factoryResetProvisioning()` (solo WiFi) y reinicia.

## §F89.5 Diagnóstico de rechazos

`POST /api/v1/devices/qr-rejected` conserva el cuerpo de FIX #1 y añade
`"fw":"r35d-prod"`:

```json
{"external_id":"<chipId>","len":12,"dots":0,
 "hex_head":"...","hex_tail":"...","fw":"r35d-prod"}
```

El endpoint lo acepta sin cambios (campo aditivo).

## §F89.6 Verificación

- Compilación: `arduino-cli compile --fqbn esp32:esp32:esp32s3usbotg`.
- Unit: `php api/tests/Unit/R35dProductionSketchTest.php`.
- Regresión: `cd api && bash bin/run-tests.sh` con 0 failures.
- Sin polling Tuya (F74/RF-87 y F78/RF-101 intactos).


# §F93 — Contratos de calibración y presencia

## §F93.1 `GET /dashboard-api/presence-calibrate/status?room_id=N`

Aditivo. Tuya conserva su forma. Con transporte Zigbee:

```json
{
  "room_id": 14,
  "transport": "ZIGBEE2MQTT",
  "device": {"id": 42, "external_id": "0xa4c1...", "label": "...", "transport": "ZIGBEE2MQTT", "online": true},
  "dp_caps": {"far_min": 15, "far_max": 950, "far_step": 15,
              "sens_min": 0, "sens_max": 9, "off_far": null,
              "target_scale": 1, "near_min": 0},
  "far_detection": 600,
  "near_detection": 60,
  "sensitivity": 7,
  "detection_delay_s": 0.1,
  "fading_time_s": 15,
  "presence_state": "presence",
  "target_distance_m": 2.4,
  "illuminance_value": 55,
  "mode": "ON",
  "effective_presence": "PRESENT",
  "settings": {"radar_sensitivity": 7, "minimum_range": 0.6, "maximum_range": 6,
               "detection_delay": 0.1, "fading_time": 15},
  "settings_at": "2026-10-28 10:00:00.123",
  "settings_age_seconds": 2,
  "stale": false,
  "saved": {"source": "dashboard-calib-zigbee", "calibrated_at": "...",
            "maximum_range": 6, "radar_sensitivity": 7}
}
```

`far_detection`/`near_detection` se expresan en **cm** para reutilizar el panel;
`settings` conserva las unidades del dispositivo. Si el último push tiene más de
300 s, `stale=true`, `presence_state` y `effective_presence` son `null` (el panel no
afirma presencia con una señal vieja).

## §F93.2 `POST /dashboard-api/presence-calibrate/set`

Cuerpo Zigbee (todos opcionales, al menos uno):

```json
{"room_id": 14, "persist": true,
 "far_detection": 600, "sensitivity": 7,
 "minimum_range_m": 0.6, "detection_delay_s": 0.1, "fading_time_s": 15}
```

Respuesta:

```json
{"ok": true, "applied": true, "persisted": true, "saved": {...},
 "warning": null, "published_at": "...", "commands": {"maximum_range": 6, "radar_sensitivity": 7},
 "status": { ...ver §F93.1... }}
```

- `400` parámetro inválido o sin parámetros.
- `502`/error de publicación: `ok=false`, `applied=false`.
- `applied=true` exige un evento nuevo con `meta.settings` coincidente.
- `persist=true` sin `applied` no guarda.

## §F93.3 `GET /api/v1/rooms/{id}/live`

Aditivo: `presence_decision` = última decisión radar auditada, o `null`.

```json
"presence_decision": {"state": "CANDIDATE_ABSENT", "raw": "ABSENT",
  "confirmed": false, "apply": false, "discard_reason": "candidate_absent",
  "reports": 1, "span_seconds": 0, "decided_at": "..."}
```

## §F93.4 Decisión radar

`apply = confirmed`. Estados: `UNKNOWN`, `CANDIDATE_PRESENT`, `PRESENT_CONFIRMED`,
`CANDIDATE_ABSENT`, `ABSENT_CONFIRMED`. `discard_reason` para candidatos:
`candidate`, `uncorroborated`, `candidate_absent`.

## §F93.5 Captura CLI (no es API)

```bash
php api/bin/sensor-capture.php --room=14 --duration=600
php api/bin/sensor-capture.php --mark=PUERTA_ABRE
php api/bin/sensor-capture.php --analyze=api/run/captures/14-....jsonl --mode=radar_only
```

JSONL: `{"type":"event"|"mark"|"session"|"session_end", ...}`. Solo lectura de BD;
sin MQTT ni Tuya.


# §F94 — Asistente de verificación de sensores

## §F94.1 Página

`GET /sensores` → HTML del asistente. Catálogo: `GET /assets/sensor-tests.json`.

## §F94.2 Contexto y eventos

`GET /dashboard-api/sensores/context?room_id=N`

```json
{"room": {"id": 14, "code": "almacenZigbee", "room_type_id": 1},
 "transport": "ZIGBEE2MQTT",
 "devices": {"presence": {...}, "proximity": {...}, "switch": {...}},
 "live": {"door_state": "...", "presence_state": "...", "presence_stale": false,
          "presence_decision": {...}|null, "...": "..."},
 "settings": {...}, "settings_at": "...", "settings_age_seconds": 3,
 "effects": {"visits": 0, "recordings": 0, "stays": 0, "access_events": 0,
             "anomalies": 0, "switch_on": 0},
 "events": [{"id": 1, "sensor": "PRESENCE", "value": "PRESENT", "applied": true,
             "discard_reason": null, "radar_state": "PRESENT_CONFIRMED"}]}
```

`GET /dashboard-api/sensores/events?room_id=N&limit=25` → últimos eventos + `live` +
`settings` (solo lectura local).

## §F94.3 Corrida y pasos

- `POST /dashboard-api/sensores/run/start` `{room_id, operator}` → `201 {run}`.
- `POST /dashboard-api/sensores/step/start` `{run_id, step_id, reset?}` → `{step}`.
  No reinicia un paso ya validado salvo `reset=true`.
- `POST /dashboard-api/sensores/step/check`
  `{run_id, step_id, override?, notes?}` →
  `{status, verdict:{status,reason,details}, evidence:{...}, summary:{...}, log_file}`.
  `override ∈ {PASS,FAIL,SKIP}` sustituye el resultado automático y conserva el original
  en `verdict.details.auto`.
- `POST /dashboard-api/sensores/run/finish` `{run_id}` → `{run}` con `summary`.
- `GET /dashboard-api/sensores/runs` → lista de resúmenes.
- `GET /dashboard-api/sensores/get?id=RUN` → corrida completa.
- `GET /dashboard-api/sensores/export?id=RUN&format=json|md` → descarga.

Errores: `400` parámetros, `404` corrida/paso/sala.

## §F94.4 Almacenamiento

`api/run/sensores/<run_id>.json` + `.jsonl`, permisos 0600, `run_id`
`^[A-Za-z0-9_-]{1,80}$`. Sin migración de BD y sin secretos.


# §F95 — API del flujo universal

## §F95.1 Preflight y salas

- `GET /dashboard-api/sensores/v2/rooms`
- `GET /dashboard-api/sensores/v2/preflight?room_id=N` → `room`, `devices`
  (proximity/presence/switch con `fresh`, `last_seen_age_seconds`, `model`,
  `door_polarity`, `switch_state`), `settings`, `live`, `issues`, `can_start`,
  `plan`, `active_attempt`.

## §F95.2 Corrida e intentos

- `POST .../v2/run/start` `{room_id, operator}` → `201 {run, plan}`.
- `POST .../v2/attempt/start` `{run_id, step_id}` → `201 {attempt}`;
  `409 attempt_in_progress`; `409 polarity_not_checked` para `door`.
- `POST .../v2/attempt/check` `{run_id, step_id, attempt_id, check_id, human?}` →
  `{status, verdict, attempt, summary}`; idempotente por `attempt_id`+`check_id`;
  `409 attempt_not_active`.
- `POST .../v2/attempt/cancel` `{run_id, step_id, attempt_id}`.
- `POST .../v2/run/finish` `{run_id}` → `{run}` con `verdict` y `soak`.
- `POST .../v2/run/soak` `{run_id}` → 422 `too_early` si <30 min; si no,
  `{soak, verdict}`.

## §F95.3 Acciones

- `POST .../v2/door/polarity` `{room_id, run_id?, physical:"CLOSED"|restore}`
  → `{polarity, raw, session_state, message}`; 422 si no hay evento fresco.
- `POST .../v2/radar/tune` `{run_id, step_id, attempt_id, phase:"inside"|"outside"}`
  → `{action, applied, settings, detected}`.
- `POST .../v2/switch/test` `{room_id, action:"ON"|"OFF"}` →
  `{ok, reported_state, pending_confirmation}`.

## §F95.4 Lectura e informes

- `GET .../v2/runs` · `GET .../v2/get?id=` · `GET .../v2/export?id=&format=json|md`
- `GET .../v2/events?room_id=N`

Estados de paso: `PENDING`, `IN_PROGRESS`, `PASS`, `FAIL`, `SKIP`, `UNVERIFIED`.
Veredicto: `CORRECT`, `WITH_RESERVES`, `REVIEW`, `INCOMPLETE`, `NOT_EVALUABLE`.

## §F96 — Llaves y fichas NFC

- `GET /api/v1/nfc-cards?status=&q=` → `{data:[card]}`.
- `POST /api/v1/nfc-cards` `{number, code, notes?}` → `201 {data:card}`;
  `409 nfc_number_exists|nfc_code_exists`.
- `PATCH /api/v1/nfc-cards/{id}` `{number?, notes?}`; `DELETE` desactiva.
- `GET /api/v1/keys?status=&owner_type=&worker_id=&role_id=&key_type=&q=`.
- `POST /api/v1/keys` `{label, owner_type, worker_id|role_id, key_type,
  valid_until, all_room_types, room_type_ids[], nfc_card_id?, notes?}` →
  `201 {data:key}`; QR incluye `qr_token` **solo en esta respuesta**.
- `GET/PATCH/DELETE /api/v1/keys/{id}`; `POST /api/v1/keys/{id}/qr` regenera el
  token (solo QR activo no caducado).
- `GET /api/v1/keys/defaults?worker_id=|role_id=` → `{room_type_ids, source}`.
- `POST /api/v1/keys/validate` `{qr_text|ficha_code, room_id?, device_id}` →
  `{allow, key_id, owner_type, worker_id, room_id, room_type_id, action}`.
- `GET /api/v1/keys/accesses?worker_id=&key_id=&result=&from=&to=`.
- `GET /api/v1/keys/{id}/accesses`.
- `/api/v1/qr/validate` y `/api/v1/workers/qr/validate` aceptan tokens `sub=key`.

Errores de llave: `key_expired`, `key_revoked`, `key_room_denied`,
`room_unresolved`, `already_inside`, `ficha_invalid`, `ficha_unassigned`.

### Diagnóstico serie del R35D-B

- Salida de `r35d-tag-probe.ino` por USB/UART0 a **115200**, DTR/RTS off.
- Por cada trama: `[TAG] seq`, `len`, `term` (`CRLF|CR|LF|NONE`), `HEX`, `ASCII`,
  `content` y una pista (`possible-EM-UID`, `possible-QR/text`, `unknown`).
- `[ALIVE] uptime`, `frames`, `bytes`, `heap` cada 5 s.
- No hay contrato HTTP: el sketch no llama a la API.

---

# F97 — Contratos de variantes ESP y canal de puerta

## Dispositivos

`GET /api/v1/devices`, `GET /api/v1/rooms/{id}/devices` y el detalle de pack
añaden, de forma aditiva:

```json
{"kind":"RPI","subtype":"IMAN","firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10"}
```

- `POST /api/v1/devices/register` y `POST /api/v1/rooms/{id}/devices` aceptan
  `subtype` para `kind=RPI`: `CERRADURA|IMAN`. Omitirlo equivale a `CERRADURA`.
- `PATCH /api/v1/devices/{id}` acepta `subtype`, pero el panel no lo ofrece
  para un RPI ya creado.
- Un subtipo no válido responde `422 subtype_invalid`.
- `POST /api/v1/factory-devices/{id}/claim` acepta `subtype`; sin él crea
  `CERRADURA`.

## Heartbeat

`POST /dashboard-api/device-heartbeat` acepta aditivamente:

```json
{"external_id":"<chip>","sub_kinds":["RPI","SCANNER","LOCK"],
 "firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10"}
```

Respuesta aditiva:

```json
{"ok":true,"has_pending_commands":false,
 "firmware_variant":"IMAN","firmware_version":"2.4-iman-pulse10","variant_mismatch":false}
```

`variant_mismatch` compara la variante declarada con el subtipo configurado.
No cambia el subtipo ni bloquea la operación.

## SSE de puerta para ESP-imán

`GET /dashboard-api/door-events?external_id=<chip>&since_id=<id>`
con `X-API-Key` de la credencial individual del ESP.

- `401` sin credencial válida.
- `403 device_mismatch` si `external_id` no es el del cliente.
- `403 variant_mismatch` si el dispositivo no es `RPI` + `IMAN`.
- `409 device_without_pack|room_not_found|door_sensor_unavailable` si falta la
  asociación o no hay `PROXIMITY` Zigbee en el pack.
- `200 text/event-stream` con:

```text
event: snapshot
data: {"protocol":1,"door_state":"CLOSED","last_event_id":123,"contiguous":true,
       "since_id":123,"sensor_external_id":"0x...","ts":"..."}

event: door
data: {"protocol":1,"event_id":124,"state":"OPEN",
       "occurred_at":"...","received_at":"..."}
```

`contiguous` es `false` si `since_id` es 0, mayor que el último id o si hay
eventos aplicados intermedios. El firmware no rearma con un snapshot no
contiguo. Si `state_source=event` y `since_id>0`, el servidor reproduce los
eventos aplicados perdidos (en orden) para reconstruir la transición. Con
`manual_confirm`/`invalidated` no se reenvía historia antigua.


## §F95.5 Evidencia del intento

`GET .../v2/attempt/events?run_id=&step_id=&attempt_id=` → `200`:

```json
{"elapsed_seconds": 18, "door": {"cycles": [{"open_at":"...","close_at":"..."}],
 "count": 1, "target": 3, "waiting_for": "open", "complete": false},
 "presence": {"presents": 4, "span_seconds": 18, "continuous": true, "active": true},
 "switch": {"state": "OFF", "state_at": "...", "reported": true},
 "settings": {...}, "server_ts": "..."}
```

`409 attempt_not_active` si el intento ya se validó o canceló.

## §F95.6 Luz

`POST .../v2/switch/test` añade `command_at`, `state_at` y `fresh`. `fresh=true`
solo si el reporte es posterior a la orden. El check de luz acepta
`human.prep_off` y `params.require_prepare_off`.

# §F98 — Panel de gestión de llaves (/llaves)

## §F98.1 Páginas

| Método | Ruta | Respuesta |
|---|---|---|
| `GET` | `/llaves` | `public/llaves/index.html` |
| `GET` | `/llaves/login` | `public/llaves/login.html` |
| `GET` | `/llaves/{path}` | assets de `public/llaves/` |

- `/llaves/login` es público.
- `/llaves` y `/llaves/*` exigen cookie `crm_session` válida con rol
  `key_manager` o `admin`.
- Sin sesión: `302` a `/llaves/login`.
- Sesión con rol no autorizado: `403` en API o redirección a `/llaves` en
  página.
- `/panel` y `/panel/*` quedan restringidos a `admin`, `operator` y `viewer`.
  Un `key_manager` recibe `403` o redirección a `/llaves`.

## §F98.2 Autenticación reutilizada

- `POST /api/v1/crm/login` `{username, password}` → `200 {user, expires_in}` y
  cookie `crm_session` (`HttpOnly`, `SameSite=Lax`).
- `POST /api/v1/crm/logout` → `200 {ok:true}` y borra la cookie.
- `GET /api/v1/crm/me` → `200 {user}`; `401` sin sesión.
- `crm_users.role ∈ {admin, operator, viewer, key_manager}`.

## §F98.3 Scopes

`key_manager` recibe exactamente:

```text
workers:read workers:write worker-roles:read rooms:read keys:read keys:write
```

No recibe `nfc-cards:write`, `audit:read`, `rooms:write`, `qr:*` ni `locks:*`.

Las rutas `/api/v1/keys/*` cambian de `rooms:read`/`rooms:write` a
`keys:read`/`keys:write`:

| Método | Ruta | Scope |
|---|---|---|
| `GET` | `/api/v1/keys` | `keys:read` |
| `POST` | `/api/v1/keys` | `keys:write` |
| `GET` | `/api/v1/keys/{id}` | `keys:read` |
| `PATCH` | `/api/v1/keys/{id}` | `keys:write` |
| `DELETE` | `/api/v1/keys/{id}` | `keys:write` |
| `POST` | `/api/v1/keys/{id}/revoke` | `keys:write` |
| `POST` | `/api/v1/keys/{id}/qr` | `keys:write` |
| `GET` | `/api/v1/keys/defaults` | `keys:read` |

`admin` y `operator` ya tienen ambos scopes. Las rutas de fichas
(`/api/v1/nfc-cards`, GET y mutaciones) pasan a exigir `nfc-cards:read` /
`nfc-cards:write`; `key_manager` no recibe ninguno de los dos, por lo que no
puede ni listarlas ni gestionarlas. La migración `0132` amplía de forma
idempotente los `api_clients` existentes que ya tienen `rooms:write` añadiendo
`keys:read`, `keys:write`, `nfc-cards:read`, `nfc-cards:write`,
`workers:read`, `workers:write`, `worker-roles:read`.

## §F98.4 API reutilizada

- `GET /api/v1/workers?q=` · `POST /api/v1/workers`
- `GET/PATCH/DELETE /api/v1/workers/{id}`
- `GET /api/v1/worker-roles`
- `GET /api/v1/room-types`
- `GET /api/v1/keys?status=&owner_type=&worker_id=&role_id=&key_type=&q=`
- `POST /api/v1/keys` `{label, owner_type, worker_id|role_id, key_type,
  valid_until, all_room_types, room_type_ids[], nfc_card_id?, notes?}` →
  `201 {data:key}`; el QR incluye `qr_token` **solo en esta respuesta**.
- `PATCH /api/v1/keys/{id}` `{label?, valid_until?, all_room_types?,
  room_type_ids?, nfc_card_id?}`.
- `DELETE /api/v1/keys/{id}` revoca con confirmación de UI.
- `POST /api/v1/keys/{id}/qr` regenera el token; solo para QR activo no
  caducado. El token anterior deja de funcionar.
- `GET /api/v1/keys/defaults?worker_id=|role_id=` →
  `{room_type_ids, source}`.

## §F98.5 Fichas disponibles

```http
GET /api/v1/llaves/nfc-available
```

Scope: `keys:read`.

Respuesta `200`:

```json
{"data":[{"id":1,"number":"F-001"}]}
```

Solo incluye fichas `AVAILABLE`. Nunca devuelve `code_hash`, el código
completo ni datos de fichas asignadas o deshabilitadas.

## §F98.6 Errores

| Código | HTTP | Cuándo |
|---|---|---|
| `unauthorized` | `401` | API sin sesión CRM válida |
| `forbidden` | `403` | rol sin el scope requerido |
| `nfc_card_unavailable` | `409` | la ficha dejó de estar `AVAILABLE` al crear/editar |
| `key_expired` | `422` | caducidad no futura o ya vencida |
| `key_revoked` | `409` | operación sobre llave revocada |

La UI traduce `409 nfc_card_unavailable` a un mensaje claro y recarga
`GET /api/v1/llaves/nfc-available`.

## §F98.7 Migración 0132

- Documenta el rol `key_manager` como valor válido de `crm_users.role`; no crea
  tabla de roles ni usuarios.
- La migración `0133` amplía `crm_users.role` para admitir `key_manager`
  (ENUM original: admin/operator/viewer). No crea usuarios.
- Amplía scopes de `api_clients` con `rooms:write` de forma idempotente:
  `keys:read`, `keys:write`, `nfc-cards:read`, `nfc-cards:write`,
  `workers:read`, `workers:write`, `worker-roles:read`.
- No borra scopes ni modifica llaves, trabajadores o fichas existentes.

## §F98.8 Assets de marca

| Ruta | Tipo | Público |
|---|---|---|
| `/llaves/assets/brand-tokens.css` | `text/css` | sí |
| `/llaves/assets/via-valentia-logo.png` | `image/png` | sí |

- Ambas rutas usan el servidor de estáticos de `/llaves/assets/{path}` y no
  requieren sesión.
- El logo es una copia local del original corporativo (181×56). No se
  enlaza `viavalentia.com` desde el panel.
- Los tokens exponen variables `--vv-*`; `llaves.css` y el CSS inline del
  login las consumen con fallback.
- No hay cambios en endpoints, permisos, sesión ni datos.


## §F96 Calibración del radar

`POST .../v2/radar/calibrate` con `{run_id, step_id, attempt_id, action}`:

- `measure`: guarda la medida de la fase actual y devuelve `distance` (calidad,
  muestras, min/max/mediana/dispersión), `presence` y `session`.
- `apply`: planifica y aplica un cambio; devuelve `plan`, `applied`, `warning`,
  `session`.
- `reentry`: comprueba un `PRESENT` posterior al ajuste; guarda
  `first_present_at`.
- `restore`: publica los ajustes iniciales y exige confirmación.

`GET .../v2/attempt/events` añade `distance` y `calibration_session`.

Estados de calidad: `good`, `fair`, `poor`. Motivos de fallo nuevos:
`inside_not_detected_calibration`, `outside_detected_calibration`,
`reentry_not_verified`; PASS con reentrada: `outside_and_reentry_ok`.

## F97.3 — Estado físico del contacto

`GET /dashboard-api/door-events` añade al snapshot:

```json
{"state_source":"event|manual_confirm|invalidated|none",
 "state_updated_at":"2026-10-29 16:20:00.000"}
```

`door_state` sale de `room_sensor_state` (`PROXIMITY` + `ZIGBEE2MQTT`). Si no
hay lectura fiable, es `UNKNOWN`. `last_event_id` es la barrera del estado,
no necesariamente el máximo global.

`POST /dashboard-api/sensores/v2/door/state`

```json
{"room_id":14,"state":"CLOSED","confirm":true}
```

Respuesta `200`:

```json
{"ok":true,"room_id":14,"state":"CLOSED","provider":"ZIGBEE2MQTT",
 "state_source":"manual_confirm","barrier_event_id":123}
```

`400 confirm_required` si falta la confirmación; `422 invalid_state` si el
valor no es `OPEN|CLOSED`.

## F97.4 — Telemetría del ESP

`POST /dashboard-api/device-heartbeat` acepta aditivamente:

```json
{"actuator_state":"HOLDING","actuator_reason":"holding",
 "output_on":true,"door_link":true,"door_state":"CLOSED"}
```

Se persisten en `devices.meta_json` y se devuelven en la respuesta. No cambian
el subtipo ni la lógica eléctrica.

---

## F100 — Contratos de actualización remota de firmware

### Panel

`GET /api/v1/firmware/releases?variant=IMAN` → `{items:[{id,variant,version,sha256,size_bytes,published,...}]}`

`POST /api/v1/devices/{id}/firmware-update`
```json
{"variant":"IMAN"}
```
o
```json
{"upgrade":true}
```
Respuestas: `202 {created:true, operation:{...}}`; `200 {created:false, operation:null}`
si no cambia la variante; `422 ota_not_capable | firmware_release_not_found`;
`409 firmware_operation_active`.

`GET /api/v1/devices/{id}/firmware-operations` → `{items:[operation...]}`

`GET /api/v1/firmware-operations/{id}` → operación con `status_label`.

`POST /api/v1/firmware-operations/{id}/cancel` → solo `WAITING`; `409` en otro estado.

### Dispositivo

`GET /dashboard-api/firmware-update?external_id=<chip>`
```json
{"ok":true,"operation":{"id":12,"status":"PREPARING","variant":"IMAN","version":"2.6-ota","protocol":"ota-v1","sha256":"...","size_bytes":123456,"download_path":"/dashboard-api/firmware-download?operation_id=12"}}
```
Sin trabajo: `{"ok":true,"operation":null}`.

`GET /dashboard-api/firmware-download?operation_id=<id>&external_id=<chip>`
→ `application/octet-stream`, cabecera `X-Firmware-SHA256`.

`POST /dashboard-api/firmware-progress`
```json
{"external_id":"...","operation_id":12,"status":"DOWNLOADING","progress_pct":40}
```
Estados aceptados: `PREPARING`, `DOWNLOADING`, `VERIFYING`, `REBOOTING`,
`VALIDATING`, `FAILED`, `ROLLED_BACK`, `UNCONFIRMED`. `COMPLETED` se rechaza aquí.

`POST /dashboard-api/firmware-confirm`
```json
{"external_id":"...","operation_id":12,"ok":true,"variant":"IMAN","version":"2.6-ota"}
```
Solo `ok:true` con variante y versión coincidentes consolida `devices.subtype`.
`ok:false` confirma rollback y conserva la variante anterior.

### Errores
`firmware_operation_mismatch` (403), `firmware_invalid_transition` (409),
`firmware_completion_requires_confirmation` (422), `firmware_binary_corrupt` (409).

## F101 — Edición fiable de dispositivos en el panel

Sin rutas ni cuerpos nuevos. El panel compone los contratos F100 existentes:

1. `POST /api/v1/devices/{id}/firmware-update` con `{"variant":"IMAN"}` cuando la
   variante difiere de la efectiva. Si responde `422`/`409`, no se envía el `PATCH`.
2. `PATCH /api/v1/devices/{id}` con `external_id`, `label`, `pack_id`, `transport` y
   `meta`. `subtype` solo se envía cuando **no** cambia.
3. `POST /api/v1/firmware-operations/{id}/cancel` para compensar un `PATCH` fallido y
   para que el operador cancele una operación `WAITING`.

Invariantes:
- `devices.subtype` sigue siendo la variante efectiva; la solicitada vive en la operación.
- Un fallo de OTA nunca deja aplicados cambios parciales del formulario.
- El panel muestra el `error.code` de dominio traducido; no inventa estados.
- Sin polling a Tuya.


## §F102 Operaciones del radar

`GET /dashboard-api/sensores/v2/radar/state?run_id=&step_id=` → fase, estado,
`config_version`, settings, operación activa, mediciones, `next_actions`,
`countdown`, título, instrucción y mensaje.

`POST /dashboard-api/sensores/v2/radar/operation`
`{run_id, step_id, attempt_id, action}` con acciones:
`start_measure`, `finish_measure`, `adjust`, `check_confirmation`,
`start_reentry`, `finish_reentry`, `restore`, `cancel`.

`409 operation_pending` si hay otra operación; `409 measure_in_progress` si la
ventana no ha terminado. `restore` no exige intento activo.

## §F103 Evidencia event-driven del radar

`GET /dashboard-api/sensores/v2/radar/state` añade de forma aditiva:

- `presence_state`: presencia efectiva de la sala.
- `presence_stale_seconds`: umbral de frescura de la sala.
- `raw_presence_state`, `raw_presence_at`, `raw_presence_age_seconds`,
  `raw_presence_stale`: último reporte crudo del radar (fuente de calibración).
- `manual_start_required`: tras un ajuste de pasillo/reentrada, la UI no debe
  auto-arrancar; el técnico vuelve a colocarse y pulsa Empezar medición.
- `last_measurement.evidence_mode`: `reports|state_hold|transition`.
- `last_measurement.seeded`, `seed_state`, `seed_age_seconds`, `window_seconds`,
  `continuous`, `any_present`, `last_state`, `held_seconds`.

`POST /dashboard-api/sensores/v2/radar/operation` mantiene las acciones. Cambios:

- `start_measure`/`start_reentry` usan la señal cruda para la guarda de frescura.
- `409 presence_stale` cuando el estado crudo conocido supera
  `presence_stale_seconds`.
- `409 reentry_not_clear` si el radar crudo sigue en `PRESENT` al iniciar reentrada.
- `start_measure` en fase `REENTRY` se interpreta como reentrada.
- Un ajuste en `REENTRY` reinicia la fase a `OUTSIDE_FIXED`.

## §F104 Autocalibración por punto exterior

`GET /dashboard-api/sensores/v2/radar/state` añade de forma aditiva:

- `model`: `outside_point_v1` en sesiones nuevas.
- `outside_measure`: medición estática del punto exterior (`sufficient`,
  `detected`, `distance`, `reports`, `config_version`, `seed_distance_used`).
- `calibration`: `inside_reference`, `outside_point`, `target_range`,
  `sensitivity`, `confidence`, `attempts`, `reason`, `applied`, `updated_at`.
- `next_actions`: `start_measure`/`finish_measure` para el punto exterior y
  `start_verify`/`finish_verify` para la verificación.

`POST /dashboard-api/sensores/v2/radar/operation`:

- `start_measure` en `OUTSIDE_MEASURE`: abre la ventana estática de 20-30 s.
- `finish_measure`: mide `P`. Si `detected=false`, mantiene el alcance y pasa a
  `OUTSIDE_PASS`. Si `detected=true`, aplica el punto medio `(I+P)/2`.
- `start_verify`/`finish_verify`: verifican el mismo punto.
- Errores/estados nuevos: `outside_insufficient:*`,
  `outside_distance_missing`, `outside_already_clear`, `no_distance_separation`.
- `start_scan`/`finish_scan` quedan solo como compatibilidad con sesiones
  antiguas; el flujo nuevo no los usa.

## §F104.3 Polaridad y arranque de puerta

`POST /dashboard-api/sensores/v2/door/polarity` añade:

- `force`: `normal|inverted` (opcional). Fija la polaridad manualmente para el
  botón «Invertir polaridad y repetir».
- Respuesta aditiva: `changed`, `verified`, `basis`
  (`physical_closed_raw|missing_raw|forced|restore`), `event_id`, `occurred_at`,
  `age_seconds`, `device_external_id`, `needs_report`.
- `verified=false` (`basis=missing_raw`) significa que no hay ningún valor crudo
  del contacto: se conserva la polaridad y no se permite empezar los ciclos.
- No devuelve 422 por evento antiguo; la confirmación del operador de puerta
  cerrada es la verdad física.

`POST /dashboard-api/sensores/v2/attempt/start` con `step_id=door`:

- Exige una comprobación de polaridad previa (`checked_at`). Si quedó sin
  verificar, responde `409 polarity_unverified`.
- Confirma `CLOSED` antes de crear el intento y pone barrera de eventos.
- El intento incluye `door_closed_confirmed_at` y
  `initial_live.door_state=CLOSED`.
- La UI no valida mientras `AttemptEvidence.door.waiting_for='close'`.

### F104.3.2 — detalle del veredicto de ciclos

`SensorCalibrationValidator::doorFull()` añade al `details`:

- `sequence`: secuencia cruda aplicada (sin cambios de significado).
- `evaluated_sequence`: eventos desde el primer `OPEN`.
- `ignored_leading_closed`: cierres iniciales descartados.
- `alternation_ok`: alternancia estricta desde el primer `OPEN`.
- `incomplete_pair`: apertura final sin cierre.
- `invalid_index` / `invalid_expected` / `invalid_actual`: primer punto inválido.

`reason` nuevos o precisados:

- `door_not_closed_at_end` cubre la apertura final pendiente.
- `door_sequence_mismatch` solo para transiciones repetidas o fuera de orden.

La secuencia `CLOSED, OPEN, CLOSED, OPEN, CLOSED, OPEN, CLOSED` con estado
inicial y final `CLOSED` es `PASS` y `pairs=3`.

## §F105 Medición por punto

`GET /dashboard-api/sensores/v2/radar/state` añade de forma aditiva:

- `point`: análisis del punto en curso o del último medido:
  `status` (`accepted|insufficient|unstable|config_changed|not_detected`),
  `sufficient`, `reason`, `help`, `readings[]`, `fresh_readings`,
  `cluster[]`, `excluded[]`, `mean`, `min`, `max`, `spread`, `median`,
  `tolerance`, `min_samples`, `attempt`, `observations[]`.
- `point_tolerance`, `point_min_samples`, `point_max_attempts`.
- `point_attempts`: contador por fase (`INSIDE`, `OUTSIDE_MEASURE`).
- `inside_point`, `outside_point`: último punto aceptado con su media.

`POST /dashboard-api/sensores/v2/radar/operation`:

- `start_measure` guarda `point_attempt` en la operación.
- `finish_measure` en `INSIDE`/`OUTSIDE_MEASURE` usa las lecturas nuevas y
  coherentes; `last_measurement.point` contiene el análisis.
- Si el punto no es suficiente y quedan intentos, el estado queda `MEASURED`
  con `last_measurement.sufficient=false` y se ofrece `start_measure`.
- Al agotar intentos: `STOPPED` con `inside_point_*` u `outside_point_*`.
- Cálculo: `outside_not_farther` si la media exterior no es mayor;
  `points_too_close` si la separación no supera la tolerancia.

## §F106 Diagnóstico de captura del radar

Aditivo en `point` de `GET /dashboard-api/sensores/v2/radar/state`:

- `window_seconds`: duración de la ventana analizada.
- `has_reports`: `true` si llegó al menos un evento de presencia del radar.
- `first_report_at`, `last_report_at`: instantes del primer y último reporte.
- `last_report_age_seconds`: segundos desde el último reporte hasta el cierre de
  la ventana.
- `last_distance`, `last_distance_at`: última distancia positiva observada,
  aunque fuera repetida.
- `repeated_values`: número de valores positivos repetidos que no cuentan como
  lectura nueva.

Motivos nuevos de `point.reason`:

- `no_reports`: la ventana no recibió ningún evento del radar.
- `not_present`: llegaron eventos, pero ninguno indicó presencia.

`STOPPED` mantiene `inside_point_*` y `outside_point_*`; el mensaje distingue
silencio del sensor, ausencia de presencia y falta de lecturas nuevas. No hay
rutas nuevas ni cambios de forma incompatibles.

## §F107 Evidencia de distancia del radar

Aditivo en el topic `zigbee2mqtt/<radar>`:

- `f107_distance_report`: string opaco
  `v1|<session>|<counter>|<value>|<origin>`.
  - `session`: identidad del proceso que generó las marcas.
  - `counter`: entero creciente por reporte.
  - `value`: metros con tres decimales.
  - `origin`: `push|query`.
- Solo aparece cuando la trama contiene el DP 9. Si no cambia respecto al
  mensaje anterior, no es una lectura nueva.
- El formato no sustituye `target_distance`; lo complementa.

Aditivo en `zigbee2mqtt/<radar>/set`:

- `{"distance_query":"request"}` solicita **una** lectura DP 9. Es una orden de
  diagnóstico/calibración, nunca un poller.

Persistencia interna:

- `radar_distance_reports` (`0136`), única por `(device_id, marker)`.
- No hay rutas HTTP nuevas ni cambios incompatibles en `/radar/state`.

## §F107 Algoritmo por reportes

`RadarDistancePointMeasurement::analyze(reports, windowStart, windowEnd, options)`
es una función pura. Devuelve:

- `status`: `accepted|insufficient|short_window|unstable|no_distance|no_reports`.
- `sufficient`, `reason`.
- `reports`, `positive_reports`, `zero_reports`, `query_reports`.
- `first_report_at`, `last_report_at`, `span_seconds`.
- `readings[]` (`at`, `distance`, `origin`).
- `cluster[]`, `excluded[]`, `coverage`.
- `mean`, `min`, `max`, `spread`, `median`.
- `tolerance`, `min_samples`, `min_span_seconds`.

Parámetros por defecto: `min_samples=2`, `min_span_seconds=5`,
`tolerance=0.30`, `coverage=0.80`. No hay endpoints nuevos en esta fase.

## §F107 Integración sombra en `/radar/state`

Aditivo:

- `distance_mode`: `off|shadow|active`.
- `distance_point`: resultado de `RadarDistancePointMeasurement` o `null`.
- `distance_query`: `{enabled, at, ok, error}`.

En `shadow` el resultado es **provisional**: no cambia `point`, `sufficient`,
`next_actions` ni la calibración aplicada. La UI lo etiqueta como provisional.

Al iniciar una medición se puede publicar una sola orden
`{"distance_query":"request"}`. `distance_query` refleja el resultado de la
publicación, no la confirmación física del dispositivo.

## §F108 Calibración fiable del radar

Aditivo en `GET /dashboard-api/sensores/v2/radar/state`:

- `distance_authority`: `legacy|shadow|distance_evidence`.
- `distance_point.window`: límites reales congelados.
- `distance_point.frozen`: `true` cuando la ventana se cerró.
- `distance_point.positive_span_seconds`: cobertura de las muestras positivas.
- `distance_query`: objeto con:
  - `request_id`, `status`, `error`;
  - `requested_at`, `broker_at`, `executed_at`, `response_at`;
  - `response_dp9`, `correlated`.
- `distance_query.status`: `requested|broker_accepted|command_executed|
  device_response|distance_reported|timeout|error|unattributed`.

Aditivo en MQTT:

- `f107_distance_report` puede incluir `query_id` cuando exista correlación.
- `distance_query` acepta un identificador de solicitud o `request`.
- Una petición publicada solo pasa a `broker_accepted`; no a respuesta.

Persistencia interna:

- `radar_distance_queries` (`0137`).
- `radar_distance_reports.query_id` (`0137`), nullable.
- Sin rutas HTTP nuevas obligatorias; los campos se exponen en el estado.

Reglas de compatibilidad:

- En `legacy`/`shadow`, el resultado no cambia las decisiones antiguas.
- En `distance_evidence`, el servidor decide con la nueva evidencia.
- Nunca se presenta `unattributed` como respuesta confirmada.

### F108 Fase 2 — consulta no disponible

- `distance_query.status` puede ser `unsupported` cuando el envío Zigbee no se
  entrega (`ZIGBEE_DELIVERY_FAILED`).
- `distance_query.ok` deja de representar una consulta confirmada; solo podrá
  indicar que la petición fue aceptada por el broker si el campo se conserva
  por compatibilidad.
- El contrato no promete `device_response` ni `distance_reported` sin una
  correlación demostrada.
- Las órdenes `distance_query` no se envían en el flujo normal; permanecen
  desactivadas por configuración.
- `origin=query` solo podrá usarse con correlación real. En caso contrario,
  `unattributed`.

### F108 Fase 4 — algoritmo congelado

Aditivo en `distance_point`:

- `positive_span_seconds`: cobertura de las muestras positivas.
- `report_span_seconds`: cobertura de todos los reportes (diagnóstico).
- `positive_first_at`, `positive_last_at`.
- `discarded_device`, `discarded_config`.
- `frozen`: `true` si la ventana ya cerró.
- `authority`: `off|shadow|active`.

`device_id` y `config_key` se usan como filtros internos; no se exponen como
datos de otras salas.

### F108 Fase 5 — autoridad

- `distance_authority`: `legacy|distance_evidence`.
- En una sesión `distance_evidence_v1`, `point` refleja la evidencia DP 9 para
  distancia y suficiencia; `detected` sigue viniendo de presencia.
- Las sesiones v3 anteriores no cambian de significado.
- La activación real queda para la fase de despliegue/prueba física.

### F108 Fase 6 — exterior

- `outside_already_clear` solo puede emitirse con evidencia explícita de
  ausencia (>=2 ABSENT y último ABSENT), sin distancia positiva.
- Motivos nuevos: `outside_point_no_reports`,
  `outside_point_absence_unconfirmed`, `verify_insufficient:no_absence_evidence`.
- El silencio no cambia el estado de presencia ni permite aplicar un alcance.

### F108 Fase 7 — panel

- `distance_point.frozen` y `positive_span_seconds` se muestran al usuario.
- `distance_authority` distingue autoridad DP 9 de modo sombra.
- No se muestran instrucciones de movimiento durante la medición.
- La consulta directa se muestra como no disponible; no se usa `ok` de PUBACK
  como confirmación.

### F108 — Suficiencia

- En `distance_point`, `min_samples` puede ser 1 y `positive_span_seconds` 0.
- Una muestra fresca aceptada se presenta con su recuento real; no se inventan
  dos lecturas.
- `config_key` es un SHA-256 hexadecimal de 64 caracteres.
- El algoritmo F105 tradicional no cambia.

## §F109 Pausa manual y sonda de luz

`POST /dashboard-api/sensores/v2/automation/pause`:

```json
{ "room_id": 14, "run_id": "14-...", "action": "pause|resume" }
```

Respuesta: `{ "ok": true, "automation_pause": { "paused": bool, "run_id": ..., "paused_at": ..., "resumed_at": ... } }`.

- `preflight.automation_pause` expone el estado.
- `switch/test` añade `reachable`.
- `startAttempt` de luz puede devolver `409 switch_unreachable`.


## §F110 Base y calibración solo interior

- `run.calibration.initial_settings` pasa a ser la base confirmada:
  `maximum_range=6.0`, `minimum_range=0.6`, `radar_sensitivity=7`,
  `detection_delay=0.1`, `fading_time=15.5`.
- `startRun`/`resetRun` pueden devolver `409 radar_baseline_failed` si la base
  no se confirma por push.
- La sesión nueva es `version=5`, `model=distance_inside_only_v1`.
- `radar/state` mantiene la forma; añade `outside_message` cuando se reduce el
  alcance tras detectar presencia fuera.
- `radar_outside` se valida con `outside_valid`/`outside_pass` de presencia; no
  exige `outside_point` ni distancia exterior.
- La evidencia interior admite `reason=lateral_median`; no usa el rechazo
  `incoherent_readings` del modo estático.
- `reason=seed_distance_hold` acepta la distancia PRESENT de la primera
  subfase (<=60 s) si no hay DP9 nuevo.
- `radar_distance_reports` solo contiene `distance_m > 0`; retención 30 días.
- En `distance_inside_only_v1`, `outside_valid`/`outside_pass` pueden ser de
  presencia: `sufficient=true`, `reason=presence_absent`, `detected=false`,
  `absent_reports>=2`, último `ABSENT`, misma `config_version`.
- `switch/test` añade `reachability_source=command|probe`; `reachable` indica
  conexión y `fresh` indica reporte nuevo. Un comando redundante no es
  `switch_unreachable`.
- Motivos nuevos: `inside_only_no_range`, `inside_only_no_separation`,
  `inside_only_apply_failed`.
- `devices.meta_json.calibration_previous` conserva la calibración anterior.


## §F111 Calibración interior mínima y evidencia de presencia

### Marcador DP 1 (Zigbee2MQTT)

```text
f107_presence_report = p1|<session>|<counter>|<PRESENT|ABSENT>|push
```

- `session`: identificador del conversor (base36, máximo 64).
- `counter`: entero decimal, independiente del contador DP 9.
- `value`: `PRESENT` o `ABSENT` (se normaliza a mayúsculas).
- `origin`: `push` (se rechaza `query`).

Aditivo. El campo se ignora en versiones anteriores del backend.

### Tabla `radar_presence_reports`

| Columna | Tipo | Notas |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `device_id` | BIGINT UNSIGNED | FK `devices.id` |
| `external_id` | VARCHAR(128) | identidad Zigbee |
| `room_id` | BIGINT UNSIGNED | sala resuelta |
| `marker` | VARCHAR(160) | identidad única del reporte |
| `session_id` | VARCHAR(64) | origen |
| `report_counter` | BIGINT UNSIGNED | orden dentro de la sesión |
| `value` | VARCHAR(8) | `PRESENT` / `ABSENT` |
| `origin` | VARCHAR(16) | por defecto `push` |
| `config_key` | VARCHAR(64) NULL | huella de configuración |
| `received_at` | DATETIME(3) | instante del mensaje |
| `created_at` | DATETIME(3) | alta |

Índices: `UNIQUE(device_id, marker)`, `(room_id, received_at)`,
`(device_id, received_at)` y `(room_id, config_key, received_at)`.

### `GET /dashboard-api/sensores/v2/radar/state`

Campo aditivo:

```json
"presence_report": {
  "value": "ABSENT",
  "occurred_at": "2026-11-03 10:11:20.415",
  "age_seconds": 6,
  "marker": "p1|mw0gscxb|2|ABSENT|push",
  "session_id": "mw0gscxb",
  "report_counter": 2,
  "config_key": "<sha256>"
}
```

`null` si todavía no hay ningún reporte DP 1 identificado.

### Motivos previstos (fase 3)

`outside_no_evidence`, `outside_detected`, `outside_clear`,
`reentry_not_detected`, `inside_not_confirmed`, `evidence_invalidated`,
`communication_gap`.

### Compatibilidad

- No se modifican campos existentes de `/radar/state`.
- `raw_presence_state` se conserva; `presence_report` es la evidencia auténtica.
- Las corridas con sesión < v6 conservan su comportamiento.

La implementación software F111 añade la evaluación determinista de reportes DP1:
`detected` para cualquier `PRESENT` nuevo, `clear` solo con al menos dos `ABSENT`
reales y último `ABSENT`, e `inconclusive` ante silencio o evidencia incompatible.
La aceptación física no forma parte de este contrato de entrega.

## §F112 Diagnóstico de luz y prueba de luz reanudable

### `POST /dashboard-api/sensores/v2/switch/test` (aditivo)

Cuerpo: se conserva `{ room_id, action }` y se añade opcionalmente:

```json
{ "room_id": 14, "action": "ON", "operation_id": "<uuid>", "origin": "sensores_light" }
```

- `operation_id` es la clave de idempotencia. Repetir la misma pareja
  `operation_id` + `action` devuelve el resultado previo con `200` y
  `idempotent: true`, sin publicar de nuevo.
- Si el `operation_id` ya existe con otra acción: `409 operation_conflict`.
- `origin` es una etiqueta corta; por defecto `manual`.

Respuesta: se conservan todos los campos actuales y se añade:

```json
{
  "ok": true,
  "operation_id": "<uuid>",
  "verdict": "confirmed|unconfirmed|discrepant|publish_failed|indeterminate",
  "published": true,
  "report": {
    "state": "ON",
    "at": "2026-11-03T11:28:27.265Z",
    "fresh": true,
    "source": "command|probe|none",
    "age_seconds": 0
  },
  "evidence": { "recorded": true, "error": null }
}
```

Compatibilidad: `reachable`, `reachability_source`, `action`, `error`,
`command_at`, `pending_confirmation`, `reported_state`, `state_at` y `fresh`
mantienen su significado actual.

### `GET /dashboard-api/sensores/v2/switch/diagnostics`

Parámetros:

- `room_id` (obligatorio)
- `window_minutes` (opcional, 5…1440, por defecto 60)
- `limit` (opcional, 1…200, por defecto 50)

Respuesta:

```json
{
  "ok": true,
  "room_id": 14,
  "device": { "id": 439, "kind": "SWITCH", "external_id": "0xf044d3fffecd9e8e" },
  "window": { "from": "...", "to": "...", "minutes": 60 },
  "last_operation": {
    "operation_id": "<uuid>", "action": "OFF", "requested_at": "...",
    "published": true, "publish_error": null,
    "reported_state": "OFF", "reported_at": "...", "fresh": true,
    "human_state": null, "verdict": "confirmed", "diagnosis": null
  },
  "state": {
    "last_reported": "OFF",
    "reported_at": "...",
    "age_seconds": 12,
    "last_seen_at": "...",
    "online_state": null
  },
  "operations": [ { "...": "hasta limit" } ],
  "sources": [
    { "name": "device_telemetry", "status": "ok" },
    { "name": "zigbee2mqtt_log", "status": "unavailable", "reason": "sin acceso de lectura" },
    { "name": "zigbee_services", "status": "ok" }
  ],
  "notes": ["..."]
}
```

- `sources[].status` ∈ `ok | partial | unavailable`; el motivo es obligatorio
  cuando no es `ok`.
- No se expone ninguna credencial, topic completo ni clave de red.
- Un fallo de una fuente no invalida la respuesta.

### `GET /dashboard-api/sensores/v2/switch/diagnostics/export`

Mismos parámetros más `format=json|md` (por defecto `md`).

- Genera un documento descargable con la misma información.
- `Content-Type: application/json` o `text/markdown`.
- Sin datos sensibles; se aplica el mismo filtro que la consulta.

### Fases del paso `light`

Se exponen de forma aditiva dentro de la corrida (`GET .../run/state` o el
listado de pasos ya existente):

```json
"light": {
  "phase": "PREPARE_OFF|READY_TO_START|ON_PENDING|CONFIRM_ON|OFF_PENDING|CONFIRM_OFF|READY_TO_VALIDATE|DONE|INDETERMINATE",
  "operations": { "on": "<uuid>", "off": "<uuid>" },
  "human": { "prep_off": null, "on": null, "off": null },
  "telemetry": { "on": null, "off": null },
  "updated_at": "..."
}
```

Transiciones:

- `attempt/start` de `light` prepara el paso en `PREPARE_OFF`; **no** envía
  ninguna orden.
- Una acción explícita `light/phase` (o el endpoint aditivo equivalente que se
  fije en el Bloque 3) avanza de fase; validar el orden es responsabilidad del
  servidor.
- Transición no permitida: `409 light_phase_invalid` con `phase` vigente.
- Repetición idempotente: `200` con el estado actual y `idempotent: true`.
- La respuesta de `light/phase` añade `fresh` (nulable) con la frescura de la
  última telemetría de esa transición, y `order.fresh` dentro de `order`.
  `fresh=false` significa «sin reporte nuevo», no fallo del dispositivo.

### Fases y acciones (F112, revisión bloque 6)

Fases: `PREPARE_OFF → READY_TO_START → CONFIRM_ON → READY_TO_TURN_OFF →
CONFIRM_OFF → READY_TO_VALIDATE` (más `INDETERMINATE` y `DONE`).

Acciones de `light/phase`:

| Acción | Efecto | Orden enviada |
|---|---|---|
| `prepare_off` | apaga bajo demanda | `OFF` |
| `confirm_prep_off` | confirma el apagado inicial | ninguna |
| `start_on` | enciende la lámpara | `ON` |
| `confirm_on` | confirma el encendido | **ninguna** |
| `turn_off` | apaga la lámpara | `OFF` |
| `confirm_off` | confirma el apagado | ninguna |
| `retry` | nuevo ciclo desde `PREPARE_OFF` | ninguna |

Reglas:

- `confirm_on` **no** apaga: el apagado exige la acción explícita `turn_off`.
- `confirm_prep_off`, `confirm_on` y `confirm_off` exigen `value` booleano.
- Cada orden usa un `operation_id` derivado de corrida + intento + ciclo + clave.
- Si una orden ya se publicó, un reintento **reconcilia** con el estado actual y
  **no vuelve a publicar**; la respuesta incluye `reconciled: true`.
- La respuesta de orden incluye `elapsed_ms` (espera real de confirmación).

### Errores nuevos

`operation_conflict`, `light_phase_invalid`, `light_not_prepared`,
`evidence_unavailable`.

Se conservan `switch_unreachable`, `switch_not_found` y los códigos actuales.

`light/phase` devuelve `500 { "error": "light_order_failed", "operation_id": ...,
"retryable": true }` si la operación falla. El detalle técnico se registra en
`api.log` y en el JSONL de la corrida (`light_order_failed`), nunca en la
respuesta. Un reintento con el mismo `operation_id` no duplica la orden.

### Esperas acotadas

- `SWITCH_STATE_WAIT_MS` (def. 3000): espera de telemetría posterior a la orden.
- `SWITCH_REACHABLE_WAIT_MS` (def. 2500): espera de actividad del dispositivo.
- `SWITCH_PROBE_WAIT_MS` (def. 4000): sonda puntual `/get` bajo demanda.

### `/radar/state` — bloque aditivo `inside_only`

```json
"inside_only": {
  "start_range": 3.6,
  "tested_range": 3.45,
  "floor": 2.6,
  "attempts": 1,
  "max_attempts": 4,
  "remaining": 3,
  "max_reduction": 1.0,
  "stop_reason": null,
  "presence_evidence": { "status": "detected", "presents": 3, "absents": 0, "reports": 3 }
}
```

- `start_range`: alcance inicial confirmado tras medir dentro.
- `tested_range`: último alcance aplicado.
- `floor`: suelo de prueba (`start_range - 1,00`, nunca bajo el mínimo).
- `attempts` / `max_attempts`: reducciones consumidas y límite (4).
- `stop_reason`: motivo si se detuvo (`max_attempts_reached`,
  `reduction_limit_reached`, `range_min_reached`).
- `presence_evidence`: resultado DP1 de la ventana; puede reforzar la detección,
  nunca declarar ausencia.

Motivos de parada expuestos en la sesión: `outside_reduction_attempts_reached`,
`outside_reduction_limit_reached`, `outside_range_min_reached`.

Ninguna de estas esperas crea polling: solo aplican dentro de la petición.

### Sin migración de contrato

- Ningún campo existente se renombra, elimina ni cambia de tipo.
- Las corridas antiguas sin fases persistidas siguen siendo legibles; el panel
  ofrece cancelar y repetir solo la luz.
- Migración de datos: `0140_switch_command_evidence.sql` (solo crea tabla e
  índices).

---

# F113 — Ficha NFC por texto plano en `/api/v1/qr/validate`

## Entrada

`POST /api/v1/qr/validate` conserva el cuerpo actual:

```json
{"qr_text":"<texto>","device_id":"<external_id>","room_id":123}
```

`room_id` sigue siendo opcional. De forma **aditiva**:

- Si `qr_text` es un token firmado (`sub=key` o de estancia), el
  comportamiento no cambia.
- Si `qr_text` no es un token, no contiene `.`, es imprimible y mide 4–64
  caracteres, se valida como ficha NFC (texto plano del lector).

## Salida correcta

Igual que una llave NFC (`/api/v1/keys/validate` con `ficha_code`):

```json
{"allow":true,"key_id":1,"key_label":"…","owner_type":"WORKER",
 "worker_id":172,"room_id":14,"room_type_id":6,"action":"open","reason":null}
```

## Errores

`403`: `ficha_invalid`, `ficha_unassigned`, `key_expired`, `key_revoked`,
`worker_inactive`, `room_unresolved`, `key_room_denied`.
`409`: `already_inside`.
Un token corrupto con `.` conserva `qr_invalid_signature`.

## Compatibilidad

- No se renombran ni eliminan campos.
- `/api/v1/keys/validate` no cambia.
- Un QR de estancia válido sigue abriendo por el flujo actual.
- El firmware sigue enviando solo `qr_text`; no hay cambios de sketch.
- La ficha se guarda y compara por SHA-256 del texto normalizado; nunca se
  devuelve el código en claro.

---

# F114 — Salida con puerta abierta y reentrada por radar

## Sin cambios de rutas ni de esquema

- No se añaden rutas.
- No se añaden columnas ni migraciones: `rooms.presence_mode_override` ya
  existe y admite `mixed` (`RoomType::presenceModes()`), y
  `room_types.presence_mode` no se modifica.
- La calibración del radar no forma parte de este contrato.

## Configuración de sala

`PATCH /api/v1/rooms/{id}` (con `rooms:write`) acepta el campo existente:

```json
{"presence_mode_override":"mixed"}
```

- `mixed`: puerta abierta → `radar_only`; puerta cerrada → `radar_door`.
- `null` o `""`: vuelve a heredar `room_types.presence_mode`
  (`camera_fusion`), que es el rollback.
- Un valor no soportado responde `422 invalid_presence_mode`.

## Estado expuesto por el panel

`GET /almacen-api/state?room_id=14` ya expone, sin cambios de forma:

- `live.presence_mode`: modo efectivo de la sala (`mixed`).
- `live.presence_decision.mode`: modo configurado.
- `live.presence_decision.operational_mode`: modo operativo efectivo
  (`radar_only` con puerta abierta, `radar_door` con puerta cerrada).
- `live.presence_decision.state`: `PRESENT_CONFIRMED`, `CANDIDATE_PRESENT`,
  `ABSENT_CONFIRMED`, `CANDIDATE_ABSENT` o `UNKNOWN`.
- `live.presence_decision.apply`: `true` solo cuando la decisión se aplica.

## Croquis (contrato de fases)

`deriveCroquis(snapshot, now).phase` mantiene los valores
`inside | near | outside`, con nueva precedencia:

1. `inside` si hay presencia confirmada.
2. `outside` si `presence_stale` o `ABSENT_CONFIRMED` (o `ABSENT` estable sin
   apertura reciente), aunque `door_state=OPEN`.
3. `near` si hay puerta abierta/reciente o `CANDIDATE_PRESENT`.
4. `outside` en el resto.

No cambian los chips ni el resto de campos (`personInside`, `doorOpen`,
`classes`, `desc`).

## Motor de visitas

Sin cambios de eventos ni de estados:

- Salida con puerta abierta = `ABSENT_CONFIRMED` → `EV_ABSENT` (mismo camino
  que hoy).
- Reentrada = `IDLE + EV_PRESENT` → visita `PRESENCE` (mismo camino que hoy).
- El filtro de ruido `PresenceEvidence` se mantiene intacto.

---

# F115 — Contrato del video portero (`/timbre`)

## 115.1 Ruta nueva

```
GET /timbre                 → 200 text/html (timbre.html)
GET /timbre?room=N          → 200 text/html; la selección se resuelve en cliente
```

Pública como `/almacen` en `cerraduras.duckdns.org`. No crea endpoints de
datos nuevos ni modifica los existentes.

## 115.2 Datos consumidos (sin cambios de forma)

- `GET /dashboard-api/rooms` → `[{ id, code, room_type_code, ... }]`.
  Se filtran las filas con `room_type_code = ALMACEN_BEBIDAS`.
- `GET /almacen-api/state?room_id=N` → snapshot ya existente. Campos usados:
  - `room.{id,code}`;
  - `warehouse.{occupied,state,current_visit}` (solo texto secundario);
  - `live.{presence_state,presence_stale,presence_active,presence_decision,
    door_state,door_stale,last_open_at}`;
  - `cameras[].{id,position,label,enabled,mjpeg_url}`.
- `GET /almacen-api/event-stream?room_id=N` → eventos `connected`, `state`,
  `ping`, `close` ya existentes.
- `PATCH /almacen-api/cameras/{id}` `{enabled:true}` → enciende la cámara
  INTERIOR y sincroniza go2rtc (comportamiento existente).
- `POST /almacen-api/door/open` `{room_id}` → `{ok, result, provider,
  visit_started}`. La UI exige `result = ok`; un 200 con `result = error` se
  trata como fallo.

## 115.3 Reglas de presentación

- Marco verde ⇔ `presence_state = "PRESENT"` **y** `presence_stale = false`.
- `warehouse.occupied` no pinta verde (puede venir de una visita sin radar).
- Puerta abierta ⇔ `door_state = "OPEN"` no stale, o pulso de 1,2 s desde
  `last_open_at`. `CLOSED` stale sigue mostrándose cerrada.
- El MJPEG no se recarga en cada evento SSE; solo ante cambio de cámara,
  `enabled`, `mjpeg_url` o reintento manual.

## 115.4 Errores y estados

- Sin almacenes → “Timbre no asignado”; no hay apertura.
- Snapshot de otra sala → “Sala no disponible”; no se pinta.
- Cámara apagada/sin señal/sin URL → placeholder honesto y acción manual.
- `POST door/open` vacío → 400 `room_id_required` (probado sin efecto físico).
- Sin confirmación de puerta en 8 s → aviso ámbar, no error de hardware.

---

# F117 — Contrato del timbrado de oficina

## 116.1 Rutas

```
GET  /timbre-api/state?room_id=N
GET  /timbre-api/event-stream?room_id=N
GET  /timbre-api/openings?room_id=N&limit=50
POST /timbre-api/door/open            { room_id }
POST /timbre-api/keys                 { room_id, owner_type, worker_id|role_id|owner_name, valid_until, label?, notes? }
```

Públicas LAN, igual que `/almacen-api`.

## 116.2 `GET /timbre-api/state`

```json
{
  "room": { "id": 15, "code": "oficina", "room_type_id": 7 },
  "live": {
    "door_state": "CLOSED|OPEN|UNKNOWN",
    "presence_state": "PRESENT|ABSENT|UNKNOWN",
    "presence_stale": false,
    "last_open_at": null,
    "last_close_at": null,
    "switch_state": "ON|OFF|null"
  },
  "camera": {
    "id": 325, "label": "tests", "enabled": true,
    "recording": false, "mjpeg_url": "/almacen-live?id=325"
  },
  "movement": { "id": 12, "direction": "ENTRY", "status": "RECORDING" },
  "last_movement_id": 12
}
```

`camera` es solo la `INTERIOR`; puede ser `null`.

## 116.3 `GET /timbre-api/openings`

```json
{
  "room_id": 15,
  "openings": [{
    "id": 12,
    "occurred_at": "2026-11-05 10:00:00.000",
    "type": "sinllave|qr|ficha",
    "trigger": "scan|door|radar",
    "direction": "entry|exit|crossing|unknown",
    "status": "recording|completed|no_door|no_presence|left_open|max_reached|cancelled",
    "owner": "Josue",
    "presence_before": true,
    "door_left_open": false,
    "door_open_seconds": null,
    "recordings": [{
      "id": 44, "status": "SAVED", "duration_s": 33,
      "video_url": "/almacen-api/recordings/44/video",
      "poster_url": "/almacen-api/recordings/44/poster"
    }]
  }]
}
```

## 116.4 `POST /timbre-api/door/open`

`{ room_id }` → `{ ok, result, provider, movement_started }`.
El motor recibe `DOOR_OPEN` con `provider=PANEL`. Sin `room_id` → 400.

## 116.5 `POST /timbre-api/keys`

- `owner_type`: `WORKER` | `ROLE` | `FREE`.
- `valid_until`: obligatorio y futuro (ISO/UTC).
- `FREE` guarda una llave de rol sin rol (`owner_type=ROLE`, `role_id=null`)
  con permiso explícito al tipo `TIMBRADO`.
- 201 `{ data: { id, label, key_type:"QR", valid_until, qr_token, ... } }`.
- Nunca devuelve `token_hash`.

## 116.6 Errores

- `400 room_id_required`
- `404 timbre_room_not_found`
- `422 validation_error` / `owner_room_denied`
- `409 door_error`
# F116 — Apertura remota del almacén

## 116.1 `POST /almacen-api/door/open` (forma aditiva)

Request sin cambios:
```json
{ "room_id": 14 }
```

200 en el camino local/ESP32:
```json
{
  "ok": true,
  "mode": "manual",
  "result": "ok",
  "provider": "ESP32",
  "queued": true,
  "command_id": 123,
  "visit_started": false
}
```

Variantes aditivas:
- puerta ya abierta: `{ "queued": false, "already_open": true }`;
- comando reciente: `{ "queued": true, "command_id": 123, "deduplicated": true }`.

Errores:
- `400 room_id_required`;
- `404 not_found` (sala inexistente o no `ALMACEN_BEBIDAS`);
- `409 lock_not_configured`, `409 rpi_not_configured`;
- `409 remote_open_unavailable` si el firmware no anuncia capacidad/versión;
- `409 command_queue_unavailable`.

Ya **no** se emite `EV_DOOR_OPEN` al motor del almacén en esta ruta.

## 116.2 `GET /dashboard-api/pending-command` — comando `open`

Sin cambios de forma. `command_name` puede ser `check` u `open`.
Payload de `open` en `payload_json`:
```json
{
  "room_id": 14,
  "requested_by": "panel",
  "requested_at": "2026-11-05T15:00:00Z",
  "source": "timbre",
  "protocol": "remote-open-v1"
}
```

`POST /dashboard-api/command-result` recibe, para `open`:
```json
{
  "command_id": 123,
  "external_id": "d443229fc114",
  "results": {
    "RPI": true,
    "SCANNER": true,
    "LOCK": true,
    "action": "open",
    "accepted": true
  }
}
```

## 116.3 Heartbeat `remote_open_capable`

`POST /dashboard-api/device-heartbeat` acepta y devuelve el campo aditivo
booleano `remote_open_capable`. Se persiste en `devices.meta_json`. Si llega
`firmware_version` sin el campo, se persiste `false` (rollback seguro).

## 116.4 Sin cambios de esquema

No hay migración: se usan `device_commands.payload_json`, `devices.meta_json`,
`access_events` (provider `ESP32`) e `iot_sessions` ya existentes.

## 118.1 Campos aditivos de frescura en `/live` y SSE

`GET /api/v1/rooms/{id}/live` y los eventos `state` de
`/dashboard-api/event-stream` añaden dentro de `iot_session`:

| Campo | Tipo | Descripción |
|---|---|---|
| `door_age_seconds` | int\|null | Segundos desde el último evento de puerta aplicado. |
| `presence_age_seconds` | int\|null | Segundos desde el último evento de presencia aplicado. |
| `door_stale_seconds` | int | Umbral efectivo de puerta. |
| `presence_stale_seconds` | int | Umbral efectivo de presencia. |
| `door_stale` | bool | `door_state=UNKNOWN` o edad > umbral. |
| `presence_stale` | bool | `presence_state=PRESENT` y edad > umbral. |

Son campos aditivos: no cambian la forma ni el significado de los existentes.
No hay rutas nuevas ni migración. El fingerprint del SSE incluye `door_stale` y
`presence_stale`.

## 118.2 Sin cambios de contrato por F118.1

La corrección del monigote y la protección de la calibración no añaden rutas ni
campos nuevos. `radar-apply-profile.php` gana la opción CLI `--profile-file`
(herramienta operativa, no contrato HTTP). Los campos `door_stale`/
`presence_stale` de §118.1 se mantienen.

## 118.3 Campo aditivo `key_episode`

`GET /api/v1/rooms/{id}/live` y los eventos `state` del SSE añaden el objeto
`key_episode`:

```json
{ "active": true, "key_id": 468, "worker_id": 172,
  "credential_type": "NFC", "at": "2026-11-06 15:01:49.439" }
```

Es aditivo; sin rutas nuevas ni migración. El fingerprint del SSE incluye el
`MAX(id)` de `key_access_events` para empujar el cambio al escanear una ficha.

## 118.4 `server_ts` y fase de ficha

`GET /api/v1/rooms/{id}/live` y los eventos `state` del SSE añaden:

- `server_ts`: ISO-8601 UTC con milisegundos.
- `key_episode.phase`: `idle|pending|inside|exit|outside`.
- `key_episode.entry_open_at`, `entry_closed_at`, `entry_confirmed`,
  `exit_open_at`, `exit_closed_at`.

Aditivos; sin rutas nuevas ni migración. El fingerprint del SSE incluye el
`MAX(id)` de `key_access_events` y los eventos de puerta/presencia ya existentes.

## F119 — Analítica del panel (solo lectura)

Todos los endpoints aceptan `?days=N` (1..366, por defecto 7) y devuelven JSON.
Requieren los scopes indicados; sin credencial devuelven 401.

| Endpoint | Scope | Respuesta |
|---|---|---|
| `GET /api/v1/analytics/overview` | `rooms:read` | `range`, `kpis`, `status_distribution`, `occupancy_series`, `activity_series`, `access_summary`, `anomaly_summary`, `device_summary`, `warehouse`, `top_workers`*, `top_rooms`, `recent_activity` |
| `GET /api/v1/analytics/live` | `rooms:read` | `rooms`, `workers_inside`, `alerts`, `counts`, `server_ts` |
| `GET /api/v1/analytics/workers` | `workers:read` | `items[]` con sesiones, minutos, salas, llaves y denegaciones |
| `GET /api/v1/analytics/workers/{id}` | `workers:read` | `worker`, `totals`, `sessions`, `per_room`, `daily`, `heatmap`, `keys`, `key_events`, `current_room` |
| `GET /api/v1/analytics/rooms` | `rooms:read` | `items[]` con sesiones, accesos, denegaciones, anomalías, visitas |
| `GET /api/v1/analytics/rooms/{id}` | `rooms:read` | `room`, `sessions`, `accesses`, `key_accesses`, `stays`, `visits`, `anomalies`, `devices`, `daily` |
| `GET /api/v1/analytics/accesses` | `audit:read` | `summary`, `by_result`, `by_kind`, `by_credential`, `denial_reasons`, `top_workers`, `top_keys`, `series`, `recent` |
| `GET /api/v1/analytics/keys` | `keys:read` | `counts`, `expiring_soon`, `top_keys`, `unused_keys`, `nfc` |
| `GET /api/v1/analytics/devices` | `rooms:read` | `summary`, `by_kind`, `by_transport`, `low_battery`, `packs`, `firmware` |
| `GET /api/v1/analytics/anomalies` | `presence:read` | `by_status`, `by_severity`, `by_type`, `top_rooms`, `mtta_minutes`, `series`, `recent` |
| `GET /api/v1/analytics/warehouse` | `rooms:read` | `by_trigger`, `by_outcome`, `top_workers`, `recordings`, `series`, `recent` |
| `GET /api/v1/analytics/search?q=` | `rooms:read` | `groups[]` con rooms, workers, keys, devices, packs, anomalies y stays |

\* `top_workers` se omite (array vacío) si el cliente no tiene `workers:read`.
Los campos son aditivos y no alteran contratos existentes.

## F120 — Extensiones aditivas del panel

Todas las rutas requieren autenticación y conservan los scopes existentes. Los
campos nuevos son aditivos; ningún contrato previo cambia de forma.

### Anomalías

| Método | Ruta | Body | Respuesta |
|---|---|---|---|
| POST | `/api/v1/anomalies/{id}/reopen` | `{ "reason": "texto", "actor"?: "texto" }` | `{ ok, anomaly }` |
| GET | `/api/v1/anomalies` | — | añade `reopened_at`, `reopened_by`, `reopen_reason` |

`409 anomaly_not_dismissed` si no está descartada; `409 anomaly_auto_dismissed`
si `dismissed_by='system'`; `400 reason_required` sin motivo.

### Analítica

| Ruta | Respuesta |
|---|---|
| `GET /api/v1/analytics/occupations?days=&kind=&status=&room_id=&q=` | `items[]`, `summary`, `filters` |
| `GET /api/v1/analytics/occupations/{kind}/{id}?days=` | `occupation`, `qr`, `debts`, `accesses`, `anomalies`, `timeline` |
| `GET /api/v1/analytics/warehouse?days=&room_id=` | añade `rooms[]`, `recordings`, `visit_summary` |
| `GET /api/v1/analytics/warehouse/logs?days=&room_id=&kind=&applied=` | `items[]`, `meta` |
| `GET /api/v1/analytics/warehouse/visits/{id}` | `visit`, `recordings`, `room` |

`kind` de ocupación: `stay` \| `worker`. `access_medium`:
`QR_STAY` \| `QR_KEY` \| `NFC` \| `WORKER_QR` \| `UNKNOWN`.

### Sensores

`GET /sensores?room=ID` selecciona esa sala antes que `localStorage`.

### Demo

`php api/bin/panel-demo-fixture.php --create` y `--purge`; JSON con
`created`, `skipped`, `purged`. Idempotentes y limitados a `DEMO-*`.

## F121 — Filtros aditivos de listados

Extensiones aditivas. Ningún campo ni respuesta previa cambia de forma o tipo.

### Analítica de accesos

`GET /api/v1/analytics/accesses?days=&room_id=&type=&worker_id=&result=&from=&to=`

| Parámetro | Tipo | Descripción |
|---|---|---|
| `days` | int 1..366 | Periodo por defecto (7). |
| `room_id` | int | Filtra por sala en ambas ramas. |
| `type` | string | `QR`/`NFC` (credencial) o `QR_VALIDATE`/`OPEN`/`AUTO_LOCK`/`MANUAL_LOCK`/`DENIED`/`WORKER_EXIT` (evento). |
| `worker_id` | int | Filtra por trabajador; en eventos usa `worker_sessions`. |
| `result` | `OK`/`FAIL` | Resultado del intento. |
| `from` / `to` | datetime local | Rango exacto que prevalece sobre `days`. |

La respuesta conserva `summary`, `by_result`, `by_kind`, `by_credential`,
`denial_reasons`, `top_workers`, `top_keys`, `series` y `recent`. `summary`,
`recent` y `series` reflejan los filtros.

### Deudas

`GET /api/v1/debts?status=&stay_id=&room_id=&from=&to=&limit=&offset=`

Se añade `room_id` (int, opcional) al filtrado existente.

### Listados que solo cambian en el cliente

- `GET /api/v1/qr?room_id=&status=&jti=&limit=`
- `GET /api/v1/nfc-cards?status=&q=`
- `GET /api/v1/keys?status=&key_type=&worker_id=&q=`
- `GET /api/v1/admin/access-events?room_id=&kind=&result=&limit=&cursor=`

Todos mantienen sus scopes actuales y sus respuestas existentes.

## F123 — Llaves de acceso sin bloqueo + sesiones autocurables

Cambios aditivos; el QR maestro conserva su contrato.

### Validación de llaves

`POST /api/v1/qr/validate` y `POST /api/v1/keys/validate` con una llave de
titular `WORKER` (token `sub=key` o `ficha_code`) responden `200` aunque el
trabajador tenga una sesión activa en la sala:

```json
{
  "allow": true,
  "key_id": 468,
  "owner_type": "WORKER",
  "worker_id": 172,
  "worker_session_id": 723,
  "session_reused": true,
  "room_id": 12,
  "room_type_id": 2,
  "action": "open",
  "reason": null
}
```

- `session_reused=true` indica que se reutilizó la sesión existente.
- El error `already_inside` **ya no aplica** a llaves de acceso; sigue en
  `/api/v1/workers/qr/validate` (409).
- `WORKER_SESSION_STALE_SECONDS` (def. 43200) cierra una sesión vieja como
  `AUTO` antes de abrir. No hay cambio de forma en la respuesta.

### Cierre manual de sesión

```
POST /api/v1/workers/sessions/{id}/close
Header: X-API-Key: <ADMIN-CLI>
Body: {"reason": "manual_panel"}
Response 200:
{
  "data": {
    "session": { "id": 723, "worker_id": 172, "room_id": 12,
                 "entered_at": "...", "exited_at": "...",
                 "exit_kind": "AUTO", ... },
    "already_closed": false
  }
}
```

- Idempotente: una segunda llamada devuelve `already_closed=true` con la misma
  sesión cerrada.
- Escribe `access_events(kind=WORKER_EXIT, worker_session_id=...)` con
  `meta.reason`.
- Scope `workers:write`; 404 si la sesión no existe.

### Lecturas aditivas

- `GET /api/v1/workers/inside`: cada elemento añade `session_id`.
- `GET /api/v1/workers/{id}` y `GET /api/v1/workers`: `current_room` añade
  `session_id` y `entered_at`.
- El QR maestro (`/api/v1/workers/qr/validate`) mantiene el 409
  `already_inside` y ahora deja un `access_events` `DENIED` con motivo
  `already_inside` y `worker_session_id`.

## F124 — Efecto de luz al abrir por credencial

Sin cambios de forma en las peticiones ni en las respuestas. Efecto secundario
aditivo en los flujos que abren cerradura:

- `POST /api/v1/qr/validate` (QR de huésped), `POST /api/v1/keys/validate`
  (QR de llave y ficha NFC) y `POST /api/v1/workers/qr/validate` (QR maestro):
  si la credencial es válida y el cerrojo abre (`open.ok=true`), se enciende la
  luz de la habitación.
- Se omite en salas `ALMACEN_BEBIDAS` y `TIMBRADO`.
- Si el cerrojo no abre, o el switch falla, la respuesta no cambia (el
  encendido es best-effort).
- La apertura física por sensor (`PROXIMITY=OPEN`) mantiene el mismo
  comportamiento. Sin migración ni endpoints nuevos.
## F125 — Radar Studio

Todas las rutas viven bajo `/dashboard-api/sensores/v2/radar` y son aditivas.
No requieren API key (igual que el resto de `/sensores`, herramienta LAN).

### `GET /scope?room_id=<id>&window=60`

`window` se acota a 10…300 s. Devuelve `200`:

```json
{
  "ok": true,
  "room_id": 14,
  "room": { "id": 14, "code": "almacenZigbee", "presence_mode": "mixed",
            "presence_mode_source": "override", "room_type_code": "ALMACEN_BEBIDAS" },
  "device": { "id": 23, "label": "radar", "model": "ZY-M100-S_2",
              "health": "online", "lqi": 120, "battery_pct": null },
  "settings": { "maximum_range": 3.0, "minimum_range": 0.6,
                "radar_sensitivity": 7, "detection_delay": 0.1, "fading_time": 15.5 },
  "baseline": { "maximum_range": 6.0, "minimum_range": 0.6,
                "radar_sensitivity": 7, "detection_delay": 0.1, "fading_time": 15.5 },
  "scope": {
    "window_seconds": 60,
    "raw": { "state": "PRESENT", "age_seconds": 2, "stale": false },
    "series": [ { "age_s": 1.2, "distance_m": 1.34 } ],
    "presence_series": [ { "age_s": 30, "value": "ABSENT", "marker": "..." } ],
    "stats": { "reports": 40, "rate_per_min": 40, "median": 1.4, "p90": 2.1,
               "motion_recent": true, "latest_presence": "PRESENT" },
    "boundary": { "found": true, "distance_m": 3.2, "samples": 3,
                  "suggested_max": 2.85, "margin_m": 0.3 },
    "suggestions": {
      "maximum_range": { "value": 2.85, "reason": "walk_boundary", "confidence": "high" },
      "radar_sensitivity": { "value": 7, "reason": "detects_reliably", "confidence": "high" }
    },
    "diagnosis": [ { "code": "motion_without_presence", "severity": "warn",
                     "message": "..." } ],
    "status": "attention",
    "axes": { "max_m": 3.5, "grid_m": 0.5 },
    "presence_mode": "mixed",
    "door_state": "CLOSED",
    "active_operation": null
  }
}
```

`404 presence_device_missing` si la sala no tiene radar. `settings_invalid` se
refleja en `scope.diagnosis` y `scope.status=blocked`.

### `POST /profile`

```json
{ "room_id": 14,
  "settings": { "maximum_range": 2.85, "minimum_range": 0.6,
                "radar_sensitivity": 8, "detection_delay": 0.1, "fading_time": 15.5 } }
```

- `200 {ok:true, result:{applied:true, persisted:true, commands:{...}}, scope:{...}}`.
- `409 not_confirmed` si el radar no reemite la configuración por push. No se
  persiste nada. La respuesta incluye `scope` actualizado.
- `400 settings_required` / `400 no_parameters`.

### `POST /autotune`

Cuerpo base: `{ "room_id": 14, "action": "<acción>", "operator": "..." }`.

| Acción | Efecto |
|---|---|
| `auto_range_start` | Guarda el perfil, aplica 9,5 m temporal y deja el paseo en curso. `409 presence_not_detected` si el radar no te ve. |
| `auto_range_finish` | Calcula el borde y aplica el alcance sugerido con persistencia. `409 boundary_not_found` si no hubo `ABSENT`. |
| `sensitivity_recommend` | Devuelve `recommendation {value, reason, confidence, stats}` sin escribir. |
| `sensitivity_apply` | `{value:0..9}` aplica y confirma sensibilidad. |
| `soak_start` | Exige radar en `ABSENT`; inicia el reposo. `409 presence_still_detected` si aún te detecta. |
| `soak_check` | Devuelve `reducing` (baja 0,30 m), `clear`, `stopped` o `inconclusive` con `verdict`. |
| `reentry_mark` | Marca la salida en `ABSENT` y espera un `PRESENT` nuevo. |
| `reentry_check` | Devuelve `entered`, `waiting` o `timeout`. |
| `restore` | Aplica el perfil original guardado o la base F110. |
| `cancel` | Cancela y restaura si había una operación con perfil temporal. |
| `status` | Devuelve `state` y `scope` sin modificar nada. |

Todas las respuestas incluyen `scope` cuando aplica. Una segunda operación
concurrente en la misma sala devuelve `409` (lock de fichero).

### Persistencia

`devices.meta_json.calibration` con `source`:
`radar-studio-v1` (perfil final), `radar-studio-v1-temp` (prueba temporal) y
`radar-studio-v1-restore` (vuelta atrás). El estado efímero vive en
`api/run/radar-studio/room-<id>.json` (no es dato de negocio).
---

# Fase 126: Control remoto de habitaciones

## `GET /api/v1/rooms/controls`

- Scope: `rooms:read`.
- Respuesta `200`:
  `{ "items": [ { "room_id", "code", "status", "room_type", "pack_name",
  "reservation": {"active","status","started","overstay"},
  "occupancy": {"guest_inside","workers_inside"},
  "door": {"state","stale"},
  "light": {"installed","state","state_at","last_command","commanded_at",
  "pending_confirmation","confirmed","unreachable","last_error",
  "last_error_at"},
  "anomalies_open", "capabilities": {"light","unlock","reset"} } ],
  "server_ts" }`.
- Sin N+1: una sola llamada para el listado.
- F148 (aditivo): `light` incorpora los campos de confirmación, orden y
  alcance del switch; los campos anteriores conservan su forma.

## `GET /api/v1/rooms/light-states` (F148)

- Scope: `rooms:read`.
- Ruta estática registrada antes de `/rooms/{id}` (igual que `controls`).
- `200 { "items": [ { "room_id", "installed", "state", "state_at",
  "last_command", "commanded_at", "pending_confirmation", "confirmed",
  "unreachable", "last_error", "last_error_at" } ], "server_ts" }`.
- Solo lectura local de `devices.meta_json` (una consulta); no publica MQTT ni
  consulta dispositivos. Lo consume el poller del listado de `/panel`.

## `GET /api/v1/rooms/{id}/status`

- Scope: `rooms:read`.
- `200` con `room`, `reservation`, `occupancy`, `door`, `light`, `lock`,
  `qr`, `devices`, `firmware`, `warehouse` (solo almacén/timbrado),
  `anomalies`, `debt`, `capabilities`, `server_ts`.
- `404 room_not_found`.

## `GET /api/v1/rooms/{id}/light`

- Scope: `rooms:read`.
- `200 { "room_id", "light": { "installed", "transport", "state",
  "state_at", "last_command", "commanded_at", "pending_confirmation",
  "unreachable", "last_error" } }`.

## `POST /api/v1/rooms/{id}/light/on` y `/off`

- Scope: `switches:write`.
- `200`/`202 { "ok", "room_id", "action":"on|off", "provider",
  "requested_state", "confirmed", "state", "state_at", "command_id" }`.
- `404 switch_not_found`; `409 automation_paused`; `502` si el gateway falla.
- `202` cuando la orden se entregó pero aún no hay confirmación por push.

## `POST /api/v1/rooms/{id}/unlock`

- Scope: `locks:open`; `Idempotency-Key` obligatoria.
- Cuerpo: `{ "reason"?: string, "override_cooldown"?: bool }`.
- `override_cooldown=true` exige `locks:override`.
- `200 { "room_id", "mode":"lock|remote", "result":"ok", "provider",
  "queued", "already_open", "deduplicated" }`.
- `403 cooldown`; `409 remote_open_unavailable|lock_not_configured`;
  `404 room_not_found`.

## `POST /api/v1/rooms/{id}/reset`

- Scope: `rooms:state`.
- Cuerpo: `{ "confirm": true }`.
- `200 { "ok":true, "room_id", "status":"FREE",
  "summary": { "qr_revoked", "stays_closed", "debts_deleted",
  "iot_cycle_reset", "light_off" } }`.
- No crea QR nuevo. `422 confirm_required` sin confirmación.

## Fachada dashboard

- `GET /dashboard-api/rooms/controls` y `GET /dashboard-api/rooms/{id}/status`
  devuelven las mismas formas que las canónicas.
- `POST /dashboard-api/rooms/{id}/light` con
  `{ "state":"ON|OFF" }` → misma respuesta que on/off.
- `POST /dashboard-api/rooms/{id}/unlock` → misma respuesta, siempre
  `override_cooldown=false`.
- `POST /dashboard-api/rooms/{id}/reset` → misma respuesta.
- `POST /dashboard-api/rooms/reset` se conserva.

## Acciones reutilizadas

- `POST /api/v1/stays/{id}/close`
- `POST /api/v1/qr/{jti}/revoke`
- `PATCH /api/v1/rooms/{id}/state`
- `POST /dashboard-api/ping-all-devices`
- `POST /api/v1/devices/identify`
- `POST /dashboard-api/sensores/v2/automation/pause`
- `GET/PATCH /almacen-api/cameras`, `POST /almacen-api/cameras/sync`
- `GET /almacen-api/state`, `GET /almacen-api/visits`
- `GET /api/v1/firmware/releases`
- `GET /api/v1/devices/{id}/firmware-operations`
- `POST /api/v1/devices/{id}/firmware-update`
- `POST /api/v1/firmware-operations/{id}/cancel`

---

# Fase 127: API unificada y códigos reales

## Sesión LAN

`GET /dashboard` responde `200 text/html` y añade:

```http
Set-Cookie: dashboard_session=<token>; Expires=...; Path=/; HttpOnly; SameSite=Lax
```

La cookie permite llamar a `/api/v1/rooms/...` con los scopes
`rooms:read`, `switches:write`, `locks:open` y `rooms:state`. Sin cookie ni
API key, `401`.

## `POST /api/v1/rooms/{id}/light`

- Scope: `switches:write`.
- Body: `{ "state": "ON" | "OFF" }`.
- Misma respuesta que `/light/on|off`.
- `400 invalid_state`.

## `GET /api/v1/rooms/by-code/{code}`

- Scope: `rooms:read`.
- `200` con la sala y sus dispositivos.
- `404 not_found` con `details.code` si no existe.

## `POST /api/v1/qr` — selectores

- Acepta exactamente uno de `room_id` o `room_code`.
- `422 room_selector_required` si no viene ninguno.
- `422 room_selector_ambiguous` si vienen ambos.
- `409 room_code_mismatch` si `codhab` no coincide con `rooms.code`.
- Respuesta `201` añade `room_code` y `room: {id, code}`.

## Alias deprecados

- `/dashboard-api/rooms/controls`
- `/dashboard-api/rooms/{id}/status`
- `/dashboard-api/rooms/{id}/light`
- `/dashboard-api/rooms/{id}/unlock`
- `/dashboard-api/rooms/{id}/reset`
- `/dashboard-api/rooms/reset`

Siguen funcionando, pero responden con `Deprecation: true` y `Link` al sucesor
`/api/v1/...`. No se documentan como API nueva.

---

# Fase 128: rutas de control por código real

| Método | Ruta | Scope |
|---|---|---|
| GET | `/api/v1/rooms/by-code/{code}/status` | `rooms:read` |
| GET | `/api/v1/rooms/by-code/{code}/light` | `rooms:read` |
| POST | `/api/v1/rooms/by-code/{code}/light` | `switches:write` |
| POST | `/api/v1/rooms/by-code/{code}/light/on` | `switches:write` |
| POST | `/api/v1/rooms/by-code/{code}/light/off` | `switches:write` |
| POST | `/api/v1/rooms/by-code/{code}/unlock` | `locks:open` + `Idempotency-Key` |
| POST | `/api/v1/rooms/by-code/{code}/reset` | `rooms:state` |

`{code}` es `rooms.code` (mismo valor que `codhab`). Mismo cuerpo y respuesta
que las rutas por `{id}`. Código inexistente → `404 not_found`.

## F125.1 — Wizard de calibración guiada

### `GET /dashboard-api/sensores/v2/radar/wizard?room_id=<id>`

Devuelve `200`:

```json
{
  "ok": true,
  "wizard": {
    "status": "running",
    "current_step": "sees_you",
    "settings": { "maximum_range": 3.0, "minimum_range": 0.0,
                  "radar_sensitivity": 7, "detection_delay": 0.1, "fading_time": 15.5 },
    "summary": null
  },
  "current_step": "sees_you",
  "wizard_status": "running",
  "steps": [
    { "id": "profile", "title": "Ajuste manual", "kind": "profile",
      "status": "passed", "description": "...", "detail": { "message": "..." } },
    { "id": "sees_you", "title": "¿El radar te ve?", "kind": "present",
      "status": "pending", "duration": 10, "detail": { "message": "..." } }
  ],
  "scope": { "...": "mismo bloque que /radar/scope" },
  "server_ts": "..."
}
```

`404 presence_device_missing` si la sala no tiene radar. `wizard=null` cuando
no hay calibración guiada iniciada.

### `POST /dashboard-api/sensores/v2/radar/wizard`

Cuerpo base: `{ "room_id": 12, "action": "<acción>", "operator": "..." }`.

| Acción | Efecto |
|---|---|
| `profile_applied` | Crea/reinicia el wizard y marca el perfil como aplicado. |
| `step_start` | `{step_id}` inicia el paso actual. |
| `step_pass` | Marca el paseo como «Prueba buena» (solo paso `walk`). |
| `sensitivity_accept` | Aplica la sensibilidad recomendada y avanza. |
| `sensitivity_keep` | Mantiene la sensibilidad y avanza. |
| `retry` | Reinicia el paso actual a `pending`. |
| `reset` | Borra el wizard y vuelve al ajuste manual. |
| `finish` | Persiste el resumen si el estado ya es `done`. |
| `status` | Devuelve el estado y evalúa los pasos automáticos. |

Errores: `409 step_locked`, `409 step_not_started`, `409 not_awaiting_decision`,
`409 not_confirmed`, `409 profile_not_ready`, `409 wizard_not_started`.

Persistencia final: `devices.meta_json.calibration.source =
"radar-studio-guided-v1"` con `wizard` (resumen de pasos, paseo y sensibilidad).

## F125.1.2 — Perfil MQTT por dispositivo

### Metadatos

`devices.meta_json.mqtt_profile` (string opcional):

- ausente o `"default"`: usar `.env` (producción, 1884);
- `"dev"`: usar el perfil `dev` de `config/zigbee-mqtt-profiles.json`.

### Fichero de perfiles

`api/config/zigbee-mqtt-profiles.json`:

```json
{
  "version": 1,
  "profiles": {
    "dev": {
      "port": 1886,
      "username": "zigbee2mqtt-dev",
      "password_file": "/etc/cerraduras/zigbee-dev-mqtt.pass"
    }
  }
}
```

Sin contraseñas. `password_file` debe ser absoluto, existente y estar bajo
`/etc/cerraduras/` o `api/run/`. Claves desconocidas → perfil inválido.

### Diagnóstico

```bash
php bin/zigbee-mqtt-profile.php --device=1339 --json
php bin/zigbee-mqtt-profile.php --device=1339 --set-profile=dev --dry-run
php bin/zigbee-mqtt-profile.php --device=1339 --set-profile=dev --apply --confirm
php bin/zigbee-mqtt-profile.php --device=1339 --clear --apply --confirm
```

El JSON devuelve `device`, `room`, `label`, `current_profile`,
`target_profile`, `applied`, `dry_run`, `backup` y `resolved` (host, port,
username, password_file, password_file_exists, env_keys). Nunca imprime la
contraseña.

### Errores

`unknown_mqtt_profile`, `mqtt_profile_invalid`,
`mqtt_profile_invalid_port`, `mqtt_profile_invalid_username`,
`mqtt_profile_invalid_password_file`, `mqtt_profile_password_file_missing`,
`mqtt_profile_password_file_path`, `mqtt_profiles_config_missing`,
`mqtt_profiles_config_invalid`.

El fallo de resolución impide publicar; no se cae al broker por defecto.

## F125.1.6 — Distancia actual en `/radar/live`

Aditivo en `GET /dashboard-api/sensores/v2/radar/live?room_id=<id>`:

| Campo | Tipo | Significado |
|---|---|---|
| `last_distance` | `number \| null` | Distancia positiva actual en metros |
| `last_distance_at` | `string \| null` | Instante UTC de la lectura elegida |
| `last_distance_age_s` | `integer \| null` | Antigüedad de la lectura elegida |
| `last_distance_source` | `"target" \| "report" \| null` | Origen de la distancia |
| `stats.last_distance` | `number \| null` | Igual que `last_distance` |
| `stats.last_distance_age_s` | `integer \| null` | Igual que `last_distance_age_s` |

Solo se devuelve una distancia con antigüedad ≤ `stale_seconds` (30 s por
defecto). Si no hay lectura positiva fresca, los campos de distancia son
`null`. Los campos existentes (`raw`, `stats`, `series`, `settings`, etc.) no
cambian de forma ni de significado.

## F125.1.7 — Evidencia DP9 (`distance_evidence`)

Aditivo en `GET /dashboard-api/sensores/v2/radar/live?room_id=<id>` y dentro de
`scope` en `GET /dashboard-api/sensores/v2/radar/scope?room_id=<id>`:

```json
"distance_evidence": {
  "distance_m": 0.94,
  "age_seconds": 3,
  "at": "2026-11-24T15:44:52.474Z",
  "source": "dp9_report",
  "marker": "v1|mwm4iz83|4706|0.940|push",
  "device_id": 1339,
  "config_key": "f10e…2802",
  "same_device": true,
  "same_config": true,
  "fresh": true,
  "max_age_seconds": 30
}
```

| Campo | Tipo | Significado |
|---|---|---|
| `distance_m` | `number \| null` | Distancia DP9 positiva del reporte |
| `age_seconds` | `integer \| null` | Edad calculada con `received_at` del DP9 |
| `at` | `string \| null` | Instante UTC del reporte DP9 |
| `source` | `"dp9_report" \| null` | Origen estable de la evidencia |
| `marker` | `string \| null` | Identidad del reporte DP9 |
| `device_id` | `integer \| null` | Radar que midió |
| `config_key` | `string \| null` | Configuración con la que se midió |
| `same_device` | `boolean` | Coincide con el radar de la sala |
| `same_config` | `boolean` | Coincide con la configuración vigente |
| `fresh` | `boolean` | `age_seconds <= max_age_seconds` |
| `max_age_seconds` | `integer` | Ventana aplicada (5…300) |

Reglas de contrato:

- `distance_m` es `null` cuando no hay DP9 válida, cuando `same_device` o
  `same_config` son `false`, o cuando la distancia no es positiva.
- `fresh` es `false` si la evidencia existe pero está caducada; en ese caso se
  conservan `distance_m`, `age_seconds` y `marker` para diagnóstico, pero
  `last_distance` (live y scope), `stats.last_distance` y `series` son `null`.
- `settings.target_distance` sigue existiendo como telemetría del dispositivo y
  **no** es evidencia: puede repetirse en cada república con el mismo marcador.
- `raw`, `stats`, `presence_decision`, `range_gate` y el resto del contrato no
  cambian de forma.

## F125.3 — Reporte inválido del radar

### `calibration` en `/radar/{live,scope,direct}`

Aditivo: `calibration.status` puede ser `invalid_reported`. En ese caso:

| Campo | Tipo | Significado |
|---|---|---|
| `status` | `"invalid_reported"` | El radar publicó una configuración imposible |
| `reason` | `"reported_settings_invalid"` | Motivo estable |
| `invalid_reason` | `string` | `maximum_range_out_of_bounds`, etc. |
| `reported` | `object` | Valores recibidos, sin sanear |
| `desired` | `object` | Calibración guardada (fuente de verdad) |
| `differences` | `[]` | Un reporte inválido no es una deriva |

Los campos existentes no cambian de forma.

### `POST /dashboard-api/sensores/v2/radar/profile` y `/reapply`

Nuevo error `409`:

```json
{
  "ok": false,
  "error": "reported_settings_invalid",
  "message": "El radar está reportando un valor inválido (...). Revisa el broker/converter Zigbee2MQTT; la calibración no se ha modificado.",
  "result": {
    "applied": false,
    "warning": "reported_settings_invalid:maximum_range_out_of_bounds",
    "settings_invalid_reason": "maximum_range_out_of_bounds",
    "invalid_reports": 3
  }
}
```

`not_confirmed` sigue existiendo para la ausencia real de confirmación.

## F125.4 — Spool y estado del radar

### Variables nuevas

| Variable | Defecto | Significado |
|---|---|---|
| `ZIGBEE_SPOOL_PROCESSED_RETENTION_DAYS` | `2` | Días que se conservan los ficheros de `processed` (`0` no purga) |
| `ZIGBEE_SPOOL_QUARANTINE_RETENTION_DAYS` | `14` | Días de `quarantine` |
| `RADAR_DIRECT_CONFIRM_ENABLED` | `true` | Confirma apply/reset por MQTT directo |
| `RADAR_DIRECT_CONFIRM_TIMEOUT_SECONDS` | `6` | Ventana máxima de confirmación directa |

### `config.zigbee-spool-status.json`

`counts.processed` pasa a ser un contador acumulado persistido
(`processed_total`), no el número exacto de ficheros en disco. `incoming`,
`processing` y `quarantine` siguen siendo conteos reales. Se añade
`processed_total` al JSON.

### `radar/live` y `radar/scope` (aditivo)

`calibration` añade:

| Campo | Tipo | Significado |
|---|---|---|
| `reported_invalid` | `bool` | El último push traía un valor imposible |
| `reported_invalid_reason` | `string \| null` | Motivo (`maximum_range_out_of_bounds`, etc.) |
| `latest_reported_settings` | `object` | Último reporte tal cual (diagnóstico) |

`status` (interno) añade `reported_invalid`, `reported_invalid_reason`,
`latest_reported_settings` y `using_valid_snapshot`. Los campos existentes no
cambian de forma.

### `apply/reset`

`confirmed_by` puede ser `direct_push` además de `push`/`stored_state`. El
`status.settings` de la respuesta refleja la lectura directa confirmada.

### F125.4.1 — Inestabilidad

`calibration` añade:

| Campo | Tipo | Significado |
|---|---|---|
| `reported_unstable` | `bool` | Hay ≥2 configuraciones válidas distintas en la ventana |
| `reported_variants` | `array` | Lista de configuraciones válidas observadas (máx. 3) |

Variables nuevas: `RADAR_UNSTABLE_WINDOW_SECONDS` (def. 10) y
`RADAR_RECONCILE_SETTLE_REPORTS` (def. 5). `calibration_state` añade
`applied_streak`.

### F130 — Alcance operativo del radar

`GET /dashboard-api/sensores/v2/radar/live`, su SSE y `scope` añaden de forma
aditiva:

```json
{
  "presence_decision": {
    "state": "ABSENT_CONFIRMED",
    "apply": true,
    "discard_reason": null,
    "at": "2026-11-12T15:12:26.124Z",
    "converted_from": "PRESENT"
  },
  "range_gate": {
    "status": "out_of_range",
    "reason": "distance_above_maximum_range",
    "allow_present": false,
    "convert_to_absent": true,
    "discard_reason": "range_exceeded",
    "distance_m": 2.64,
    "maximum_range_m": 1.95,
    "distance_marker": "v1|...",
    "precision_m": 0.01
  },
  "range_evaluation": { "...": "mismo objeto que range_gate" }
}
```

Estados de `range_gate.status`: `in_range`, `out_of_range`, `unverified`,
`not_applicable`. Motivos: `within_configured_range`,
`distance_above_maximum_range`, `no_dp9`, `zero_dp9`, `config_mismatch`,
`invalid_maximum_range`, `not_range_capable`, `absent`.

`presence_events.meta_json.radar_decision` incorpora `range_gate`. Los motivos
de descarte nuevos son `range_unverified` y `range_exceeded` (caben en la
columna vigente). El diagnóstico de `/radar/scope` añade
`distance_outside_configured_range`.

Los campos previos (`raw`, `last_distance`, `series`, `settings`) no cambian.
Un `PRESENT` fuera de alcance se refleja como `ABSENT` en `presence_state`,
pero el DP9 bruto permanece en `series`/`radar_distance_reports`.

### F132 — Resultado operativo final de presencia (aditivo)

`GET /dashboard-api/sensores/v2/radar/live` y `/radar/scope` añaden, sin romper
campos existentes:

```json
"presence_decision": {
  "state": "CANDIDATE_ABSENT",
  "apply": false,
  "discard_reason": "candidate_absent",
  "outcome": "pending_absent",
  "outcome_reason": "candidate_absent",
  "value": "ABSENT",
  "effective_presence": "PRESENT",
  "decided_at": "2026-11-13T10:00:00.000Z",
  "source": "dp1_edge",
  "pending": {
    "state": "ABSENT",
    "since": "2026-11-13 10:00:00.000",
    "due_at": "2026-11-13 10:00:04.000",
    "marker": "..."
  }
},
"presence_state": "PRESENT"
```

- `outcome` ∈ `applied|maintained|pending_present|pending_absent|blocked|
  unverified|out_of_range|noop|duplicate|stale`.
- `effective_presence` es el estado de `iot_sessions.presence_state` tras el
  procesamiento (o el vigente mientras la transición está pendiente).
- Los clientes antiguos que solo lean `apply`/`discard_reason` mantienen su
  comportamiento; un `apply=false` con `candidate_absent` sigue siendo no
  aplicado.
- La fuente autoritativa es `iot_sessions.presence_outcome_json`; si no existe,
  se conserva la lectura del meta del último evento.


### F133 — Episodio y evidencia DP9 (aditivo)

`/radar/live` y `/radar/scope` añaden dentro de `presence_decision`:

```json
"episode": {
  "marker": "p1|session|2510|PRESENT|push",
  "session": "session",
  "started_at": "2026-11-13 08:11:39.967",
  "distance_marker": "v1|session|44436|1.110|push"
},
"evidence_source": "persisted_episode",
"evidence_reason": "episode_evidence_in_range",
"evidence_distance_m": 1.11,
"evidence_marker": "v1|session|44436|1.110|push",
"evidence_age_s": 0.4
```

- `evidence_source` ∈ `episode|persisted_episode|already_credited|not_range_capable`.
- Cuando la DP9 no acredita el episodio, `evidence_reason` explica el motivo
  (`no_dp9`, `zero_dp9`, `config_mismatch`, `session_mismatch`,
  `evidence_outside_episode`, `cached_evidence`, `distance_above_maximum_range`).
- Los campos son aditivos; los consumidores antiguos que solo lean
  `apply`/`discard_reason` conservan su comportamiento.
- `presence_outcome_json` incorpora `episode`, `evidence_*` y `converted_from`.

#### F133.1 — Evidencia `dp1_only`

`presence_decision.evidence_source` admite `dp1_only` cuando la presencia se
acredita por DP1 tras la gracia y sin distancia. `evidence_reason` vale
`dp1_without_distance`. Los campos son aditivos y `apply` sigue indicando si la
presencia se aplicó.

### F136 — Vista de presencia compartida (aditivo)

`GET /api/v1/rooms/{id}/live` y el evento SSE `state` añaden:

- `presence_mode` (`string|null`) y `presence_mode_override` (`string|null`).
- `presence_outcome` (`object|null`): resultado operativo decodificado de
  `presence_outcome_json`, con `state`, `outcome`, `outcome_reason`,
  `effective_presence`, `pending`, `episode`, `range_gate`, `decided_at`,
  `age_seconds` y `stale`.
- `presence_pending` (`object|null`) y `presence_episode` (`object|null`).
- `radar` (`object`): `state` (`PRESENT|ABSENT|UNKNOWN`), `age_seconds`,
  `stale` y `presence_report`.
- `radar_stale` (`bool`), `radar_room` (`bool`).
- `entry_window_seconds` y `exit_check_seconds` también en el SSE.

`presence_decision` pasa a priorizar `presence_outcome` sobre el meta del último
evento, manteniendo la forma anterior para compatibilidad. Los endpoints
`/dashboard-api/sensores/v2/radar/{live,scope}` no cambian de forma. Sin
migración.

### F137 — Apagado de luz en salas con política radar

Cambios **aditivos**, sin modificar rutas ni formas de respuesta existentes:

- `iot_sessions.light_off_at DATETIME(3) NULL` (migración `0152`): instante UTC
  del OFF diferido. NULL = sin plazo.
- `IotSession::toArray()` incluye `light_off_at` (diagnóstico; los consumidores
  que no lo lean no cambian).
- Configuración: `RADAR_ROOM_LIGHT_AUTOMATION` (bool, def. true) y
  `RADAR_ROOM_LIGHT_OFF_DELAY_SECONDS` (int 0–10, def. 1). No hay endpoint
  nuevo.
- `exit-scan` escribe en su log `RADAR LIGHT OFF room=<id> ok=<0|1>` o
  `RADAR LIGHT OFF cancelado room=<id> presence=<estado>`. No forma parte de
  ningún contrato HTTP.
- La automatización no aplica a `ALMACEN_BEBIDAS` ni `TIMBRADO`; esas salas
  conservan `warehouse_state.light_off_at` y su flujo propio.

### F139.1 — Contratos del radar autoritativo

**Snapshot interno (`api/run/radar-state/device-<id>.json`).** `version`=2,
`device_id`, `room_id`, `revision`, `last_event_at_ms`, `last_received_at_ms`,
`last_frame_id`, `markers.{presence,distance}`, `profile`, `buffer`,
`assessment`, `diagnostics`. Lectura compatible con v1; versión desconocida ⇒
`unavailable`.

**`RadarStateUpdate`.** `assessment: RadarAssessment`, `revision: int`,
`accepted: bool`, `material: bool`, `refreshesHealth: bool`,
`reason: applied|cached_frame|duplicate_frame|stale_frame|profile_changed|invalid_frame|unsupported_snapshot`.

**`RadarOccupancySignalResult`.** `signal: PRESENT|ABSENT|UNKNOWN`, `health`,
`level`, `zone`, `revision`, `activity: bool`, `reasons: string[]`.

**Bloque HTTP/SSE aditivo `radar`.**

```json
{
  "source": "radar_state_store",
  "revision": 1842,
  "device_id": 1339,
  "level": "probable",
  "health": "ok",
  "stale": false,
  "zone": "outside",
  "last_frame_at": "2026-11-16T18:20:34.123Z",
  "last_frame_age_seconds": 1,
  "assessment": {
    "presence_fraction": 0.72,
    "distance_m": 3.4,
    "config_key": "...",
    "reasons": ["ongoing_presence", "distance_outside"]
  }
}
```

Invariantes: `stale === (health !== "ok")`; para la misma revisión
`/live.radar == SSE.state.radar == /radar/live.radar`. Los campos legacy siguen
existiendo y en salas F139.1 se derivan del bloque autoritativo.

**Ocupación.** Se mantienen los estados canónicos. Se añade a `occupancy` de
forma aditiva `radar_revision`, `radar_level` y `radar_health`. M se representa
como `state=OCCUPIED`, `exit_phase=unconfirmed`, `reason=exit_unconfirmed`.

**Configuración.**

| Variable | Defecto | Uso |
|---|---|---|
| `F139_RADAR_AUTHORITY_ENABLED` | `false` | Interruptor general |
| `F139_RADAR_AUTHORITY_ROOMS` | vacío | Salas en modo F139.1 (inicialmente `201`) |
| `F139_RADAR_AUTHORITY_MODE` | `off` | `off`, `shadow`, `enforce` |
| `STANDARD_V2_DOOR_OPEN_SUSPECT_SECONDS` | 10800 | Revisión de puerta abierta |
| `RADAR_STATE_DIR` | `api/run/radar-state` | Directorio del snapshot (absoluto o resuelto contra `api/`) |

No hay endpoint nuevo. `bin/run-tests.sh` BLOCK 107 verifica contratos y
cableado. `health/deep` añade `checks.radar_authority` (modo, salas, store,
revisión, edad, frames ignorados, errores).

## F140 — `/dashboard-api/sensores/v2/radar/live` → `buffer`

Aditivo. Presente también en el evento SSE `live`. `null` si no hay estado del
radar.

```json
"buffer": {
  "window_s": 5, "history_s": 60,
  "config_key": "…", "maximum_range_m": 2.5, "minimum_range_m": 0.6,
  "thresholds": { "probable_pct": 35, "strong_pct": 90, "door_cycle_pct": 5 },
  "level": "probable", "reasons": ["probable_activity", "distance_inside"],
  "transitions": 1, "episodes": 0,
  "last_frame_ms": 1763000000000, "stale_ms": 30000,
  "first_evidence_ms": 1762990000000,
  "intervals": [{ "from_ms": 1762997000000, "to_ms": null }],
  "segments":  [{ "from_ms": 1763000000000, "to_ms": null, "state": "present" }],
  "history_segments": [ … ],
  "distances": [{ "at_ms": 1763000000000, "distance_m": 1.82, "zone": "inside" }],
  "out_of_range": { "distance_m": 3.4, "beyond_m": 0.9, "zone": "outside",
                    "at_ms": 1763000000000, "age_s": 2, "same_config": true },
  "now": { "at_ms": 1763000000000, "presence_pct": 72, "current_episode_s": 3.1 }
}
```

- `segments[].state ∈ {present, absent, nodata}`; el último `to_ms` es `null`.
- `distances` excluye `0.000` y otra configuración.
- `out_of_range.zone ∈ {border, outside}` y `null` si no hay eco reciente.
- `now.presence_pct` = `round(presenceFraction × 100)`; `now` no entra en el
  hash SSE.
- `intervals` son los intervalos DP1 crudos en marcas absolutas. El cliente
  reconstruye la tira con ellos; `segments` y `history_segments` son el mismo
  dato ya recortado (útil fuera del navegador) y **no** entran en el hash SSE
  porque su borde se desplaza con el reloj.
- Sin nuevos endpoints, códigos de error ni cabeceras.

## F142 — Contrato de perfiles de radar (aditivo)

`/dashboard-api/sensores/v2/radar/status` y `/radar/live` añaden:

```json
{
  "profile": {
    "id": "wz-m100",
    "label": "WZ-M100 (Wenzhi, MCU 1.0.8)",
    "verified": false,
    "traits": {
      "model_id": "wz-m100",
      "reliability": "sparse",
      "tolerance_m": 0.2,
      "distance_max_age_s": 30,
      "dp1_fallback": { "enabled": true, "grace_s": 1.5, "max_range_m": 3.0 },
      "cadence_ms": 1700,
      "frame_stale_s": 30,
      "quirks": ["grid_unverified", "interval_time_only"]
    }
  },
  "dp_caps": {
    "far_min": 10, "far_max": 1000, "far_step": 10,
    "sens_min": 1, "sens_max": 9,
    "near_min": 0,
    "far_step_m": 0.1, "near_step_m": 0.1,
    "fading_min_s": 5, "fading_max_s": 1500, "fading_step_s": 5,
    "delay_min_s": 0, "delay_max_s": 10, "delay_step_s": 0.1
  }
}
```

- `profile.id` ∈ `zy-m100 | wz-m100 | generic-dp1 | <id del catálogo>`.
- `dp_caps` conserva las claves históricas (`far_min`, `far_max`, `far_step`,
  `sens_min`, `sens_max`, `off_far`, `target_scale`, `near_min`) y añade las
  nuevas en metros y segundos.
- Sin cambios de forma en peticiones. Las claves que no reconoce el modelo se
  descartan al publicar.
- `radar_profile` de `devices.meta_json`:
  ```json
  {"id":"wz-m100","label":"…","family":"wz-m100","status":"identified",
   "resolved_by":"identity","resolved_at":"…","catalog_version":1,
   "identity":{"manufacturer":"_TZE204_laokfqwu","model_id":"TS0601","software_build_id":"…"},
   "traits":{…},"evidence":{}}
  ```
  `status` ∈ `identified | provisional | unsupported`;
  `resolved_by` ∈ `identity | conservative | characterization | explicit | generic`.

## F143 — Contrato de ocupaciones físicas

### Tablas

- `room_occupations(id, room_id, status, origin, opened_at, confirmed_at,
  vacancy_started_at, closed_at, entry_deadline_at, close_reason, active_marker,
  created_at, updated_at)`.
- `room_occupation_participants(id, occupation_id, participant_key,
  participant_type, stay_id, worker_id, worker_session_id, access_key_id,
  role_id, display_label_snapshot, first_seen_at, last_seen_at, created_at)`.
- `room_occupation_events(id, occupation_id, participant_id, event_type,
  direction, source, confidence, source_key, access_event_id,
  key_access_event_id, presence_event_id, hotel_camera_event_id,
  correlation_id, occurred_at, meta_json, created_at)`.

Estados: `ENTRY_PENDING`, `OCCUPIED`, `VACANCY_VERIFY`, `UNCERTAIN`,
`COMPLETED`, `ENTRY_NOT_CONFIRMED`, `MANUALLY_CLOSED`.
Participantes: `STAY`, `WORKER`, `ACCESS_KEY`, `ROLE_KEY`, `MASTER_KEY`,
`SENSOR_ONLY`, `UNKNOWN`.
Eventos: `CREDENTIAL_ACCEPTED`, `ENTRY_CONFIRMED`, `DOOR_MOVEMENT`,
`PRESENCE_CONFIRMED`, `VACANCY_VERIFY_STARTED`, `VACANCY_VERIFY_CANCELLED`,
`VACANCY_CONFIRMED`, `ENTRY_TIMEOUT`, `MANUAL_CLOSE`.
Direcciones: `ENTRY`, `EXIT`, `UNKNOWN`.

### Endpoints

`GET /api/v1/rooms/{id}/occupations?from&to&status&origin&with_video&cursor&limit`
(`rooms:read`). Devuelve `room_id`, `items`, `next_cursor`, `server_ts`.
Cada item incluye estado, origen, fechas, duración, participantes, contadores,
resumen de vídeo y alertas.

`GET /api/v1/room-occupations/{id}` (`rooms:read`). Devuelve `occupation` con
participantes, eventos, clips y `legacy_events`.

Los vídeos usan las rutas F141 ya existentes (`audit:read`). Errores:
`invalid_room`, `invalid_range`, `occupation_not_found`.

### Cámara

`hotel_camera_events.event_type` admite `MOVEMENT`. Las columnas
`occupation_id` y `occupation_event_id` son nullable para conservar el histórico.

## F142.1 — Contrato de huella y consistencia del radar (aditivo)

**Huella.** `config_key` es SHA-256 hexadecimal de 64 caracteres cuando la
configuración se conoce; puede ser `null`. `config_key_scheme` ∈
`sha256-v1 | legacy_sha1 | none | unknown`.

### `assessment.distance_consistency`

Presente en `/dashboard-api/sensores/v2/radar/live`, en el evento SSE `live`,
en el bloque `radar` de `/live` y en `health/deep`. `null` si no se evaluó.

```json
{
  "status": "contradicted",
  "reasons": ["sustained_outside", "dp1_present", "shadow_only"],
  "sample_count": 9,
  "inside_count": 0,
  "border_count": 1,
  "outside_count": 8,
  "outside_fraction": 0.889,
  "span_s": 11.5,
  "window_s": 15,
  "maximum_range_m": 1.5,
  "tolerance_m": 0.2,
  "config_key": "<sha256>",
  "config_scheme": "sha256-v1",
  "requested_mode": "shadow",
  "effective_mode": "shadow",
  "would_signal": "UNKNOWN",
  "effective_signal": "PRESENT",
  "first_sample_ms": 1763000000000,
  "last_sample_ms": 1763000011500,
  "last_inside_ms": null
}
```

- `status` ∈ `disabled | consistent | contradicted | insufficient | unavailable`.
- `would_signal` ∈ `UNKNOWN | null`. `effective_signal` ∈ `UNKNOWN | PRESENT | null`.
- `requested_mode` ∈ `off | shadow | enforce`; `effective_mode` puede ser
  `shadow` aunque se solicite `enforce` (fuera de allowlist o sin autoridad
  F139.1 en `enforce`).
- `outside_fraction` = `outside_count / sample_count`; `border_count` no cuenta
  como exterior.

### `buffer.consistency`

Mismo objeto que `assessment.distance_consistency`. Se añade también en
`/radar/scope`. No entra en el hash SSE (es estable, pero se mantiene fuera para
no duplicar el payload).

### `radar.signal` / `radar.would_signal`

- `radar.signal` ∈ `PRESENT | ABSENT | UNKNOWN`; es la señal que el motor usa
  realmente (incluye `distance_contradiction` en `enforce`).
- `radar.would_signal` refleja lo que habría decidido la política en `shadow`.

### `profile.traits.distance_consistency`

```json
{
  "enabled": true,
  "window_s": 15,
  "min_span_s": 8,
  "min_samples": 5,
  "outside_fraction": 0.8,
  "inside_grace_s": 3
}
```

F142.3/F142.4 añaden:

```json
{
  "authority": "absent",
  "median_samples": 5,
  "median_max_age_s": 8
}
```

- `authority` ∈ `unknown | absent`.
- `median_samples` se acota a `3..9`.
- `median_max_age_s` se acota a `2..30`.
- `assessment.distance_consistency` y `buffer.consistency` exponen
  aditivamente `authority`, `median_distance_m` y `median_outside`.
- Con `authority=absent`, `effective_mode=enforce` y mediana exterior fresca,
  `would_signal` y `effective_signal` son `ABSENT`.
- Sin tres muestras frescas el estado es `insufficient` y
  `effective_signal=null`.

### Configuración

| Variable | Defecto | Uso |
|---|---|---|
| `RADAR_DISTANCE_CONSISTENCY_MODE` | `shadow` | `off`, `shadow`, `enforce` |

La allowlist es la de `F139_RADAR_AUTHORITY_ROOMS`. Sin
`F139_RADAR_AUTHORITY_ENABLED=true` y `F139_RADAR_AUTHORITY_MODE=enforce`,
`RADAR_DISTANCE_CONSISTENCY_MODE=enforce` se comporta como `shadow`.

### `health/deep` → `checks.radar_authority.distance_consistency`

```json
{
  "requested_mode": "shadow",
  "rooms": [201],
  "enforce_rooms": []
}
```

Cada entrada de `snapshots` añade `mode` y `distance_consistency.status`.

**Sin migración de BD, sin endpoints nuevos y sin cambios en las peticiones.**

## F144 — Contrato de pack declarado

### `POST /api/v1/factory-devices/announce` (aditivo)

```json
{
  "chip_id": "4423d19fc114",
  "factory_key": "<credencial>",
  "declared_pack": "HOTEL1",
  "firmware_variant": "CERRADURA",
  "firmware_version": "2.9-ota"
}
```

`declared_pack`, `declared_variant` y `declared_firmware_version` son opcionales
y se validan por formato. La respuesta añade:
`declared_pack`, `declared_variant`, `declared_firmware_version`, `declared_at`.

### `GET /api/v1/factory-devices?status=PENDING|CLAIMED|ALL`

Cada elemento añade los mismos campos `declared_*`.

### `POST /api/v1/factory-devices/{id}/claim`

Cuerpo actual más `confirm_pack_mismatch` (bool, opcional). Si el pack solicitado
no coincide con `declared_pack`, responde `409 declared_pack_mismatch` y detalla
`declared_pack` y `requested_pack`. Con `confirm_pack_mismatch=true` reclama y
audita ambos valores. El `devices.meta_json` del RPI guarda
`installation_pack` y `declared_firmware_*`.

### `POST /dashboard-api/device-heartbeat` (aditivo)

Acepta `installation_pack` y lo persiste en `devices.meta_json`. La respuesta
añade `installation_pack`.

## F147 — Contratos de servidores, antenas y transferencia

### Servidores

- `GET /api/v1/zigbee/servers` → `{items:[{id,code,name,description,address,access_command,environment,enabled,notes,antenna_count,...}]}`
- `GET /api/v1/zigbee/servers/{id}` → `{server,antennas[]}`
- `POST /api/v1/zigbee/servers` (201), `PUT /{id}` (200), `DELETE /{id}` (200;
  409 `server_has_antennas`), `POST /{id}/probe` (200).
- Scopes: lectura `rooms:read`; escritura `zigbee:write`.

### Antenas

- `GET /api/v1/zigbee/antennas` → `{items:[{id,code,external_name,...,pipeline,pack_count,device_count,config_pending}]}`.
- `POST/PUT/DELETE /api/v1/zigbee/antennas[/{id}]`; `password` es opcional y
  write-only; `password_file`, `map_file`, `spool_dir`, unidades y estado se
  derivan si no se envían.
- `POST /{id}/probe` → `{antenna,info,devices[]}`; actualiza coordinador, canal,
  PAN, versión y estado de sonda.
- `POST /{id}/pairing` `{seconds:0..254}`.
- `POST /{id}/pipeline/apply` `{confirm:true}` → escribe runtime/env y
  arranca unidades plantilla.
- `GET /{id}/devices` → dispositivos del broker cruzados con BD.
- Errores: `antenna_unreachable` (502), `invalid_path` (400), `profile_in_use`
  (409), `antenna_in_use` (409), `antenna_disabled` (409).

### Transferencia

- `POST /api/v1/device-packs/{id}/antenna-preview` `{antenna_id}` → pack,
  antenas, dispositivos con estado, counts, warnings, `can_start`, `assign_only`.
- `POST /api/v1/device-packs/{id}/antenna-transfer` `{antenna_id}` → 201 con
  estado; 502 `antenna_unreachable`/`pairing_failed`; 409 `transfer_in_progress`.
- `GET /api/v1/zigbee/transfers/{id}` → `{transfer,pack,from_antenna,to_antenna,seconds_left,summary,actions}`.
- `POST /api/v1/zigbee/transfers/{id}/retry|finish|cancel` (200).
- `GET /api/v1/device-packs/{id}/antenna-transfers` (histórico) y
  `.../antenna-transfer/active`.
- Estados de dispositivo: `PENDING`, `DETECTED`, `ADOPTED`, `SKIPPED`, `FAILED`,
  `NOT_SEEN`. Estados de transferencia: `IN_PROGRESS`, `COMPLETED`, `PARTIAL`,
  `FAILED`, `CANCELLED`.
- Errores por dispositivo: `device_not_seen`, `interview_incomplete`,
  `identity_mismatch`, `name_in_use`, `rename_failed`, `map_write_failed`.

---

# Fase 149 — Contratos del plano 3D «Vía Valentia»

Todos los contratos son **aditivos**. Autenticación por cookie `crm_session`,
`map_session`, `dashboard_session` o API key, según `AuthApiKeyMiddleware`.
Errores con el sobre habitual `{error:{code,message,details?}}`.

## Scopes

| Scope | Roles CRM | Uso |
|---|---|---|
| `map:read` | todos | Leer plantilla, estado y SSE |
| `map:write` | admin, operador | Editar asignaciones y sincronizar vínculos |

`MAP-VIEW` (cookie `map_session`) recibe `map:read`, `map:write`, `rooms:read`,
`switches:write` y `locks:open`. Nunca `locks:override`.

## Plantilla y estado

`GET /api/v1/map/layouts/{code}` → 200
```json
{ "layout": {"code":"viavalentia","name":"Vía Valentia","template_version":1,
             "template_sha256":"…","revision":7},
  "template": { "...": "contenido de viavalentia.v1.json" },
  "assignments": [ {"floor":2,"slot_key":"H01","kind":"ROOM","room_id":700,
                    "room_code":"201","template_version":1},
                   {"floor":2,"slot_key":"C1","kind":"CAMERA","camera_id":4,
                    "camera_code":"hotel-realm-ch1"} ],
  "orphaned": [],
  "server_ts": "2026-11-23T10:00:00Z" }
```
Errores: `404 layout_not_found`.

`GET /api/v1/map/layouts/{code}/inventory` → 200
```json
{ "rooms": [{"room_id":701,"code":"202","floor":2,"status":"FREE"}],
  "cameras": [{"camera_id":7,"code":"hotel-realm-ch4"}],
  "server_ts": "…" }
```

`PUT /api/v1/map/layouts/{code}/assignments` (`map:write`)
```json
{ "revision": 7,
  "changes": [ {"floor":2,"slot_key":"H01","kind":"ROOM","room_id":701},
               {"floor":2,"slot_key":"C2","kind":"CAMERA","camera_id":null} ] }
```
→ 200 `{ "revision": 8, "assignment": {...}, "orphaned": [] }`

| Código | HTTP | Cuándo |
|---|---|---|
| `revision_conflict` | 409 | La revisión enviada no es la vigente |
| `duplicate_assignment` | 422 | Sala o cámara ya asignada en ese layout |
| `slot_kind_mismatch` | 422 | Sala en posición de cámara o al contrario |
| `unknown_room` / `unknown_camera` | 422 | No existe o está archivada |

`POST /api/v1/map/layouts/{code}/camera-links/sync` (`map:write`)
```json
{ "apply": false, "floor": 3 }
```
→ 200 `{ "to_create":[{"camera_id":10,"room_id":712,"coverage":"direct"}],
         "extra":[{"camera_id":1,"room_id":12,"coverage":"manual"}],
         "applied": false }`
`apply:true` crea solo las faltantes. **Nunca borra**; `extra` es informativo.

`GET /api/v1/map/state?layout=viavalentia&floor=2` → 200 (ETag, `If-None-Match`
→ 304)
```json
{ "layout":"viavalentia","revision":7,"template_version":1,
  "server_ts":"2026-11-23T10:00:00.123Z",
  "rooms":[ {"room_id":700,"code":"201","floor":2,"slot_key":"H01",
             "status":"FREE",
             "capabilities":{"lock":false,"light":false,"door":false,
                             "presence":false,"camera":true},
             "device_state":"NO_DEVICES",
             "live":{"door_state":null,"presence_state":null,"switch_state":null,
                     "switch_state_inferred":null,"last_open_at":null,
                     "last_close_at":null,"last_absent_since":null,
                     "door_stale":true,"presence_stale":true,
                     "door_age_seconds":null,"presence_age_seconds":null,
                     "presence_decision":null,"recent_presence":[]},
             "occupancy":{"state":null,"since":null,"deadline_at":null,
                          "light_desired":null},
             "key_episode":{"phase":"none"},
             "light":{"installed":false,"state":null,"state_at":null,
                      "last_command":null,"commanded_at":null,
                      "pending_confirmation":false,"confirmed":false,
                      "unreachable":false,"last_error":null},
             "qr":{"status":null,"valid_until":null},
             "stay":null,"reservation":{"active":false,"status":null},
             "occupation":null,"anomalies_open":0,"last_access":null,
             "exit_deadline":null,
             "cameras":[{"id":4,"code":"hotel-realm-ch1","coverage":"direct"}],
             "hash":"…"} ],
  "counts":{"rooms":60,"no_devices":60,"occupied":0,"alerts":0} }
```

`GET /api/v1/map/event-stream?layout=viavalentia` (`text/event-stream`)
- `event: snapshot` `data: {...estado completo…}` (o ninguno si `Last-Event-ID`
  coincide con la revisión de datos).
- `event: rooms` `data: {"server_ts":"…","changed":[ ...MapRoomView... ]}`.
- `event: layout` `data: {"revision":8}`.
- `event: ping` cada 5 s. Vida máxima 60 s.
- Con más de `MAP_SSE_MAX_STREAMS` conexiones → `503` + `Retry-After: 5`.

## Páginas

`GET /viavalentia` (gate) → 200 HTML con `<meta name="vv-mode" content="standalone">`,
`<meta name="vv-csrf">` y `Set-Cookie: map_session=…`.
Sin `X-VV-Gate-Token` válido → `403 gate_required`. `frame-ancestors 'none'`.

`GET /panel/map-frame` (sesión CRM) → 200 HTML con `vv-mode=embed`, sin cookie
nueva y `frame-ancestors 'self'`. Sin sesión CRM → `302 /panel/login`.

## Acciones reutilizadas

- `POST /api/v1/rooms/{id}/unlock` (`locks:open`, `Idempotency-Key` obligatoria,
  cabecera `X-Client-Origin: map`). Repetir la misma clave → `replayed:true`.
- `POST /api/v1/rooms/{id}/light` `{state:"ON"|"OFF"}` (`switches:write`).
- `GET /api/v1/rooms/{id}/status`, `GET /api/v1/rooms/{id}/occupations`,
  `GET /api/v1/room-occupations/{id}`, `GET /api/v1/rooms/{id}/hotel-cameras`.
- Directo MJPEG: `GET /almacen-live?hc=<hotel_camera_id>` (F141.1).

## Migración

`0164_hotel_map.sql` (aditiva e idempotente): `rooms.floor`,
`map_layouts`, `map_slot_assignments`, `map_assignment_history`,
`hotel_camera_rooms.coverage`.

---

# Fase 149.1 — Contratos de cliente del plano

No hay API nueva ni migraciones. Se documentan los contratos internos del cliente y las
garantías que las pruebas verifican.

## Scopes

No cambian: `map:read`, `map:write`, `MAP-VIEW` (cookie `map_session`) con
`rooms:read`, `switches:write`, `locks:open`, sin `locks:override`.

## Cámara resuelta

```ts
type ResolvedMapCamera = {
  slot: "C1" | "C2" | "C3" | "C4" | "C5";
  floor: 2 | 3 | 4;
  x: number; y: number; z: number;
  yawDeg: number; pitchDeg: number; fovDeg: number;
  target: { x: number; y: number; z: number } | null;
  covers: Array<{ slot: string; coverage: "direct" | "pillar" | "corridor" }>;
  channelCode: string | null;      // hotel-realm-chN (plantilla)
  channelNumber: number | null;    // N
  channelLabel: string;            // "CH 09" | "CH —"
  cameraId: number | null;         // hotel_camera_id (layout.assignments)
  cameraCode: string | null;
  assigned: boolean;
};
```

Reglas: `cameraId` **solo** sale de `map_slot_assignments` con
`kind=CAMERA`, misma planta y mismo `slot_key`. Sin asignación: `cameraId=null`,
`assigned=false` y el visor no crea `<img>`. El directo es
`/almacen-live?hc=<cameraId>`.

## Plantilla

`camera_slots[].target` es opcional:

```json
{ "x": 6.8, "y": 1.05, "z": 7.0 }
```

Validación (PHP `MapTemplate` y JS `model/template.js`, con paridad):
`camera_target_invalid` (no numérico), `camera_target_outside` (fuera del plano),
`camera_target_height` (y fuera de 0..height), `camera_target_self` (coincide con la
cámara). `geometry.js` propaga `target` a la cámara de la planta.

## Estado del viaje

```ts
type FloorTravelState =
  | { phase: "idle"; floor: 2 | 3 | 4 }
  | { phase: "travelling"; from: number; to: number; progress: 0..1 }
  | { phase: "done"; floor: 2 | 3 | 4 };
```

Invariantes: al terminar, la planta origen queda `visible=false`, `y=0`, escala 1; la
destino `visible=true`, `y=0`, escala 1. Nunca se mutan materiales compartidos.

## Demo

```
/viavalentia?demo=320
```

- Solo el valor exacto `320` y un único `demo` activan la demo.
- Requiere asignación real (`ROOM`, `room_code=320`); si falta, no se activa.
- Garantía: **cero** peticiones `POST/PUT/PATCH/DELETE` desde la página.
- `MapRoomView` demo: `status=OCCUPIED`, `device_state=OK`, `stay.guest_inside=true`,
  `light.state=ON` + `confirmed=true`, `live.door_state=CLOSED`,
  `live.presence_state=PRESENT`, `demo={enabled:true,label:"Vista de demostración",
  realAssignment:true}`.

## DOM y atributos estables para E2E

| Selector | Uso |
|---|---|
| `#vv-explore`, `#vv-explore-toggle`, `[data-explore-open]` | Panel Explorar |
| `#vv-search`, `[data-filter]`, `[data-filter-count]`, `.vv-roomlist__item` | Búsqueda y filtros |
| `.vv-elevator`, `[data-floor]`, `[data-display-floor]`, `.vv-elevator__door` | Ascensor |
| `.vv-label--camera`, `.vv-label--floor` | Canal y planta visibles |
| `.vv-camera-popup--open img` | Directo MJPEG |
| `#vv-demo-badge`, `.vv-demo-banner` | Demo |
| `window.__vv.{floor,setFloor,visual,cameras,demo,view,screenPoint,rig,elevator,explore}` | API de pruebas |

`window.__vv.screenPoint(name)` devuelve el centro en píxeles del objeto **usando el
rectángulo real del canvas** (el escenario no ocupa toda la ventana).

## No incluido

Endpoints, migraciones, esquemas de BD, nuevas variables de entorno de backend, cambios
de gate o de `ufw`.

# Fase 149.2 — Contratos de presentación e interacción del plano

No hay cambios en la API HTTP, en la base de datos, en el gate ni en `ufw`. Los
contratos nuevos son del cliente y se mantienen aditivos.

## DOM (rótulos CSS2D)

| Atributo | Elemento | Semántica |
|---|---|---|
| `data-vv-room="<code>"` | rótulo del número de habitación | abre ficha + menú de esa sala |
| `data-vv-floor="<n>"` | rótulo del número de habitación | planta del hueco (informativo) |
| `data-vv-camera="<slot>"` | rótulo `CH nn` | abre el directo de la cámara de ese slot |

Los dos son `role="button"`, `tabindex="0"` y `aria-label` explícito; Enter y
Espacio disparan el mismo `click`. La delegación es única en `main.js`
(`document.addEventListener('click')`), para no duplicar manejadores por planta.

## Escena 3D

| Objeto | Nombre | `userData.pick` |
|---|---|---|
| volumen de habitación | `room-shell-<code>` | `{kind:'room', code, slot}` |
| abanico/anillo | `room-fan-<code>`, `room-ring-<code>` | `{kind:'room', code, slot}` |
| domo de cámara | `camera-<slot>` | `{kind:'camera', camera}` |
| esfera de clic | `camera-hit-<slot>` | `{kind:'camera', camera}` (radio 0,62 m) |
| cono de orientación | `camera-cone-<slot>` | `{kind:'camera', camera}` |

`picking.js` devuelve `{kind:'room', code, slot}` o `{kind:'camera', camera,
cameraId, channelLabel}`. La base ancha del cono queda en el sentido de
`VVCameraMap.direction(camera)`.

## API del cliente (`window.__vv`)

- `openRoom(code)` — misma ruta que un clic real: ficha + menú. Un código sin
  sala asignada produce ficha vacía y menú desactivado.
- `openCamera(slot)` — abre el directo del slot de la planta activa.
- `openSheet(code)` y `openMenu(code)` se conservan sin cambios de firma.

`VVRigPolicy.fitDistance(dims, aspect)` y `overview(dims, aspect)` son aditivas:
sin `aspect` se mantiene la distancia general de la política.

## Acciones del menú

`VVCommands.actionsFor(visual, opts)` acepta `visual.unassigned = true`: las cuatro
acciones quedan `enabled:false` con `reason` «Hueco sin habitación asignada». Con la
ficha ya abierta, `info` resalta la ficha y no vuelve a pedir estado a la API.

## Verificación

- Fase 20 de `api/bin/verify-f149.sh` (estática + units + E2E).
- `tools/spec-trace-check.sh F149.2` debe dar `RESULT: PASS`.

# Fase 149.3 — Contratos de orientación del plano

Sin endpoints nuevos, sin migraciones y sin cambios en la API HTTP.

## Plantilla (`api/config/map/viavalentia.v1.json`)

| Campo | Contrato |
|---|---|
| `room_slots[].suffix` | `21 − n` donde `n` es el número de la clave `Hnn`. `H01`→`"20"`, `H20`→`"01"` |
| `room_slots[].key` | estable (`H01…H20`); es la clave de `map_slot_assignments.slot_key` |
| `camera_channels[<planta>].C1` | canal de la posición `C1`; intercambiado con `C2` |
| `camera_channels[<planta>].C4` | canal de la posición `C4`; intercambiado con `C5` |
| `camera_channels[<planta>].C3` | sin cambios |
| `camera_slots[].covers[].slot` | sigue en claves `Hxx`, no en sufijos |

## Script de corrección

`php api/bin/viavalentia-orientation-fix.php [--apply] [--floors=2,3,4]
[--layout=viavalentia] [--code-prefix=X]` y `--rollback=<lote>`.

- Sin `--apply` es dry-run: informa y **no escribe**.
- Salida `0` si aplica o si ya estaba corregido; `2` argumentos/plantilla/layout; `3`
  sala o cámara ausente o archivada; `1` fallo al escribir.
- Nunca borra vínculos con `coverage='manual'`.
- Cada ejecución con cambios deja `api/run/viavalentia-orientation-<ts>-<rand>.json`
  con `kind="viavalentia-orientation"` y el estado anterior.

## F151 — Pinout definitivo de la base R35D-B

| GPIO | Función | Dirección / nivel |
|---|---|---|
| 1 | LED rojo | salida |
| 2 | LED verde | salida |
| 18 | UART1 RX — lectura QR | entrada |
| 17 | UART1 TX — escritura QR | salida |
| 16 | Dirección del puerto QR | salida, LOW = lectura |
| 15 | Control de cerradura | salida, HIGH = activado |
| 21 | Pulsador | entrada `INPUT_PULLUP`, LOW = pulsado |

- `Serial1.begin(9600, SERIAL_8N1, 18, 17)` tras `initVariant()`.
- DIR en LOW desde el inicio de `setup()`.
- Versiones declaradas: `CERRADURA 2.9-ota` e `IMAN 2.7-ota`.
- Sin cambios en contratos HTTP, migraciones ni polling.

## F152 — Cámaras por hueco

### Tabla `hotel_camera_slots` (migración `0165`)

| Columna | Tipo | Notas |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `layout_id` | BIGINT UNSIGNED | FK `map_layouts(id)` |
| `floor` | SMALLINT | planta del hueco |
| `slot_key` | VARCHAR(16) | `H01`…`H20` |
| `camera_id` | BIGINT UNSIGNED | FK `hotel_cameras(id)` |
| `coverage` | ENUM | `direct`,`pillar`,`corridor`,`manual` (def. `manual`) |
| `created_at` / `updated_at` | DATETIME(3) | |

`UNIQUE (layout_id, floor, slot_key, camera_id)`, `KEY (camera_id)`.

### Identidad del hueco

- `slot_code` = `floor * 100 + sufijo de la plantilla`; el hueco de la 201 es
  planta 2 `H20` → `201`.
- `slot_label` = `NNN` (`201`). No se inventa si el `slot_key` no existe en la
  plantilla: se rechaza con `unknown_slot`.

### HTTP

| Método | Ruta | Scope | Respuesta |
|---|---|---|---|
| GET | `/api/v1/rooms/{id}/hotel-cameras` | `rooms:read` | `{items[], slot:{floor,slot_key,slot_code}\|null}` |
| GET | `/api/v1/hotel-cameras/{id}/slots` | `rooms:read` | `{slots:[{floor,slot_key,slot_code,room_code,coverage}]}` |
| GET | `/api/v1/map/layouts/{code}/slot-cameras` | `map:read` | `{layout,slots[],links[]}` |
| GET | `/api/v1/map/layouts/{code}/slots/{floor}/{slot}/cameras` | `map:read` | `{slot,items[]}` |
| PUT | `/api/v1/map/layouts/{code}/slots/{floor}/{slot}/cameras/{cameraId}` | `map:write` + CSRF | `{ok,slot_code}` |
| DELETE | `/api/v1/map/layouts/{code}/slots/{floor}/{slot}/cameras/{cameraId}` | `map:write` + CSRF | `{ok,removed}` |
| PUT/DELETE | `/api/v1/rooms/{id}/hotel-cameras/{cameraId}` | `rooms:write` | `410 assignment_moved_to_slot` |

`PUT` de hueco admite cuerpo opcional `{"coverage":"direct|pillar|corridor|manual"}`
(por defecto `manual`).

### Errores

- `410 assignment_moved_to_slot` → `details {floor, slot_key, slot_code}`.
- `404 layout_not_found`, `404 slot_not_found`, `404 camera_not_found`.
- `422 unknown_slot`, `422 room_not_in_plan` (habitación sin hueco).

### `POST /api/v1/map/layouts/{code}/camera-links/sync`

Cuerpo `{"apply":bool,"floor":int|null,"prune":bool}`. Genera vínculos
hueco→cámara desde `camera_slots[].covers[]`; con `prune` (solo `apply`)
elimina los vínculos no `manual` que ya no corresponden. Devuelve
`{to_create[],to_delete[],extra[],applied,created,deleted}`.

### CLI

`php api/bin/camera-slots-migrate.php [--apply] [--rollback=<lote>] [--layout=viavalentia]`.

### Fase 153 — Coherencia y verificación real

`GET /api/v1/zigbee/antennas/consistency[?probe=1]` (scope `rooms:read`)
devuelve `{antennas:[{antenna,reachable,error,ok,checked_at,cached,counts,warnings,devices[]}]}`.
Cada dispositivo trae `state` (`OK`, `MISSING_IN_ANTENNA`, `LEFT_NETWORK`,
`INTERVIEW_INCOMPLETE`, `UNSUPPORTED`, `SILENT`, `EXTRA_IN_ANTENNA`,
`UNKNOWN`), `in_antenna`, `interview_completed`, `supported`,
`last_seen_age_seconds` y `left_at`. Sin `probe` se sirve la caché de 60 s.

`GET /api/v1/zigbee/antennas/{id}/consistency` devuelve el mismo objeto para una
antena.

`POST /api/v1/zigbee/transfers/{id}/recheck` (scope `zigbee:write`) fuerza la
reverificación y devuelve el estado de la transferencia.

`POST /api/v1/device-packs/{id}/antenna-preview` añade
`requires_recent_confirmation` y `recent_transfer{id,status,finished_at,age_seconds}`.
`POST /api/v1/device-packs/{id}/antenna-transfer` acepta
`confirm_recent: bool`; sin él, una transferencia del mismo pack en menos de
300 s responde `409 recent_transfer` con `error.details.recent_transfer`.

Estados nuevos de la transferencia: `PENDING_VERIFICATION` y `DEGRADED`. Campos
aditivos por dispositivo en el estado: `listed_at`, `live_at`, `left_at`,
`verify_state` ampliado y `source_cleanup_state=UNCONFIRMED`.
`summary` añade `verified_live`, `listed`, `awaiting_physical`, `lost` y
`cleanup_unconfirmed`. `health/deep` añade `checks.zigbee.consistency`.

CLI: `php api/bin/zigbee-consistency.php [--probe] [--antenna=<code>] [--refresh] [--json]`
(salida 0 coherente, 3 incoherente).

F153.1: `source_cleanup_state` distingue `DONE` (la antena de origen ya no lo
lista), `UNCONFIRMED` (sigue listándolo o no se pudo releer) y `FAILED` (tope de
5 intentos). La verdad es la ausencia en `bridge/devices` del origen; la
confirmación del `device:remove` es informativa.

F153.2: `GET /api/v1/device-packs/{id}/antenna-transfer/resumable` devuelve el
mismo payload que `.../active` para transferencias `IN_PROGRESS`, `PARTIAL`,
`DEGRADED` o `PENDING_VERIFICATION` (404 si no hay ninguna).
`POST .../antenna-preview` añade `repair`, `is_current_antenna`,
`nothing_to_repair` y por dispositivo `listed_in_target`, y `counts.repair`
(dispositivos que la BD asigna a la antena destino y la antena no lista).
`POST .../antenna-transfer` sobre la antena actual responde
`409 nothing_to_repair` si no falta ninguno y no aplica `recent_transfer`.
`POST /api/v1/zigbee/transfers/{id}/retry` reabre también los dispositivos
`LOST` (resetea `listed_at`, `live_at`, `left_at`, limpieza y reverificación).

## F151.1 — Heartbeat con diagnóstico de provisioning (aditivo)

`POST /dashboard-api/device-heartbeat` acepta tres campos opcionales:

```json
{
  "provisioning_reason": "wifi_fail",
  "provisioning_count": 2,
  "provisioning_wifi_status": 6
}
```

- `provisioning_reason`: `^[a-z0-9_]{1,24}$` (`no_ssid`, `wifi_fail`, `button`,
  `none`). Un valor inválido se ignora.
- `provisioning_count`: entero 0…1000000. `provisioning_wifi_status`: -1…255.
- Se persisten en `devices.meta_json.provisioning` como
  `{reason, count, wifi_status, at}`.
- Sin estos campos el comportamiento es el actual (histórico compatible).

## F179 — Salud del radar y ausencia por silencio (aditivo, sin cambios de forma)

- `GET /radar/live`, `GET /radar/scope` y `/live` no cambian de forma.
- `iot_sessions.occupancy_json` y `presence_outcome_json` añaden la clave
  booleana `radar_silence_absence`.
- Motivos nuevos en `occupancy_json.reason`:
  - `radar_silence_absence`: la ausencia se aceptó por silencio del radar con
    última lectura `ABSENT`.
  - `entry_cycle_cleared`: incertidumbre sin entrada confirmada resuelta por su
    propio ciclo de puerta.
- `occupancy_state` sigue usando los mismos valores; no hay estados nuevos.
- Variables de entorno: `RADAR_SILENCE_ABSENCE_SECONDS` (0…7200, def. 300;
  `0` desactiva la aceptación por silencio).
- Sin rutas nuevas, sin migración y sin cambios en el firmware.

## F180 — Sentido del ciclo de puerta (aditivo, sin cambios de forma)

- `iot_sessions.occupancy_json` añade `entry_evidence_ms` (entero, ms UTC): hora
  en la que la sala quedó ocupada con evidencia de sensores. Se borra al pasar a
  `VACANT_CONFIRMED`.
- `occupancy_json.reason` admite el motivo `door_repeat_ignored`: el sensor
  repitió el valor de puerta y el motor conservó el ciclo vigente.
- `cycle_kind` sigue siendo `entry|exit|null`. La regla de decisión cambia; no
  la forma del dato.
- `exit_scan` deja de emitir `STANDARD DEADLINE ERROR ... Invalid parameter
  number` al marcar `switch_unreachable`; `light_last_result` pasa a
  `off_unconfirmed`/`off_failed` tras 3 intentos.
- Sin rutas nuevas, sin migración, sin cambios en el firmware y sin Tuya.

### F180.1 — `entry_confirmed` no cambia de significado

La entrada acreditada por sensores viaja como `entry_evidence`: no sustituye a
`entry_confirmed`. `confirmed_entry` sigue describiendo la estancia, así que
`stays.entry_confirmed_at` se consolida igual que antes (F41/F42). Sin este
corte, una habitación que ya estaba ocupada no reportaba la nueva entrada.


---

## F181 — Contratos de dos radares

### Entrada (aditiva)

- `device_id` (int, opcional) en query o cuerpo de
  `/dashboard-api/sensores/v2/radar/{scope,live,direct,reapply,profile,autotune,wizard,event-stream}`.
- Sin `device_id` se usa el primer radar de la sala (comportamiento anterior).
- Un `device_id` que no pertenece a la sala responde `404 device_not_in_room`.

### Salida (aditiva)

- `radar.devices[]`: `device_id`, `label`, `signal`, `health`, `level`, `zone`,
  `age_s`, `revision`, `last_presence_value`, `reasons`.
- `radar.fusion`: `signal`, `health`, `reasons[]`, `deciding_device_id`,
  `device_count`.
- `/radar/live`: `multi_radar`, `selected_device_id`, `radars[]`, `fusion`.
- `/radar/scope`: `multi_radar`, `selected_device_id`, `radars[]`.

### Estado

- `iot_sessions.presence_devices_json` (migración 0171): mapa
  `device_id → {signal, health, at, marker, value, episode, range_gate,
  assessment}`. Los campos escalares siguen siendo la vista fusionada.

### Errores

- `device_not_in_room` (404): el radar no pertenece a la sala.
- `presence_device_missing` (409, sin cambios): la sala no tiene radar.


### F181b — Radar sin pack (solo antena)

- **RF-F181b-01.** `radar-provision.php --no-pack --antenna=<code> --label=<n>`
  da de alta un radar sin pack (`devices.pack_id = NULL`) vinculado a la antena.
- **RF-F181b-02.** Sin pack no se aplica el límite de dos radares por pack.
- **RF-F181b-03.** El perfil MQTT y el mapa se heredan de la antena
  (`pipeline_profile`, `map_file`); se admiten perfiles distintos de `dev`.
- **RF-F181b-04.** Sin pack el modo banco es obligatorio.
- **RF-F181b-05.** `devices.pack_id` pasa a admitir `NULL` en `DeviceRepository::insert`.

## Fase F181.1 — Contratos del Radar Studio dual

**Roster (`radars[]`) en `/radar/live` y `/radar/scope`:**
`device_id`, `label`, `radar_number`, `external_id`, `model`, `signal`,
`health`, `level`, `age_s`, `calibrated`, `last_seen_at`, `selected`.

**Fusión (`fusion`):** `signal`, `health`, `reasons`, `deciding_device_id`,
`device_count`.

**Identidad de respuesta (lecturas y escrituras del Radar Studio):**
`room_id`, `selected_device_id`, `target_device{id,label,external_id}`.

**Errores nuevos**

| Código | HTTP | Cuándo |
|---|---|---|
| `radar_room_calibration_active` | 409 | otro radar de la sala tiene una calibración activa |
| `device_id_required` | 400 | escritura en sala dual sin `device_id` |

`radar_room_calibration_active` incluye `active_device_id`,
`active_device_label`, `operation`, `started_at` y `renewed_at`.

**Compatibilidad.** Sin `device_id`, las lecturas siguen usando el primer radar.
Las escrituras de una sala con un solo radar mantienen el contrato anterior.

## F182 — Componentes del pack (aditivo a `GET /api/v1/rooms/controls`)

Cada ítem añade:

```
"components": {
  "esp":            { "installed", "state", "reason", "device_id", "label",
                      "last_signal_at", "age_seconds", "liveness", "detail" },
  "qr":             { ... },
  "lock":           { ... },
  "door_sensor":    { ... },
  "light_sensor":   { ... "value" },
  "presence_radar": { ... "count", "radars": [ ... ] }
},
"components_summary": { "ok", "warning", "error", "missing" }
```

- `state`: `ok | warning | error | missing`.
- `reason`: `offline`, `esp_error`, `inherited_from_esp`, `stale`,
  `no_signal`, `missing_mapping`, `no_state_confirmation`, `quarantine`,
  `installation_pack_mismatch`, `retired`, `not_installed`.
- Sin cambios de forma en los campos anteriores y sin rutas nuevas.

## F183 — Salud real del radar (aditivo a `components.presence_radar`)

Campos añadidos (los anteriores conservan su forma):

```
"presence_radar": {
  "state": "ok|warning|error|missing",
  "reason": null|"telemetry_stale"|"no_radar_snapshot"|"pipeline_unavailable"|
            "online_without_telemetry"|"availability_offline"|"not_installed",
  "connectivity": "online|offline|unknown",
  "telemetry_health": "ok|stale|unavailable",
  "presence": "present|absent|unknown",
  "source": "radar_frame|zigbee_availability|none",
  "last_received_at": "ISO-8601|null",
  "age_seconds": 0,
  "pipeline_state": "ok|stopped|disconnected|stale|unknown|disabled|null",
  "count": 1,
  "radars": [ { "device_id", "label", "model", "state", "reason",
                "presence", "connectivity", "last_signal_at", "age_seconds" } ]
}
```

- `state=ok` exige telemetría `ok` (o, en dos radares, todos operativos).
- `state=error` solo con `availability_offline` fresca.
- La presencia no altera el color: una sala vacía con radar sano es `ok/absent`.
- Sin rutas nuevas ni migración.

## F184 — Estado por componente en `GET /api/v1/device-packs` (aditivo)

Cada pack añade `health_summary`:

```
"health_summary": {
  "ok": 0, "warning": 0, "error": 0, "missing": 0,
  "total": 0,          // dispositivos contables (excluye modo banco)
  "bench": 0,          // dispositivos en modo banco
  "worst_state": "ok|warning|error|missing"
}
```

Cada dispositivo añade `component_status` (nunca sustituye a
`integration_status`, que conserva su forma y semántica Zigbee):

```
"component_status": {
  "id": 123,
  "kind": "RPI|SCANNER|LOCK|PROXIMITY|SWITCH|PRESENCE|CAMERA|…",
  "state": "ok|warning|error|missing",
  "reason": null|"no_signal"|"stale"|"idle_no_changes"|"missing_mapping"|
            "inherited_from_esp"|"quarantine"|"retired"|"bench"|
            "installation_pack_mismatch"|"no_state_confirmation"|…,
  "liveness": "online|offline|idle|unknown|bench|retired",
  "edge_triggered": true,          // puerta y luz
  "inherited": false,              // QR/cerradura heredan del ESP
  "bench": false,                  // meta.staging
  "installed": true,
  "label": "…|null",
  "last_signal_at": "ISO-8601|null",
  "age_seconds": 0,
  "headline": "Cerrada",
  "detail": "CERRADURA 2.9-ota-r2",
  // solo radar:
  "presence": "present|absent|unknown",
  "connectivity": "online|offline|unknown",
  "telemetry_health": "ok|stale|unavailable"
}
```

- `component_status` se calcula con `RoomPackComponents::statusByDevice()`,
  reutilizando la lógica de F182/F183.
- Puerta y luz con mapeo correcto y alguna señal previa nunca pasan a `error`
  por silencio: se marcan `state=ok`, `liveness=idle`,
  `reason=idle_no_changes`.
- `health_summary.total` excluye los dispositivos con `meta.staging`.
- El orden de `devices` y el resto de campos no cambian; el contrato es
  aditivo y compatible con clientes antiguos.

## F186 — Pack y hueco desde el cajón

```
GET  /api/v1/rooms/{id}/assignables?layout=viavalentia     (rooms:read)
PUT  /api/v1/rooms/{id}/pack    {"pack_id": 12|null, "layout": "viavalentia"}   (rooms:write)
PUT  /api/v1/rooms/{id}/slot    {"floor": 3, "slot_key": "H05"|null, "layout": "viavalentia"}   (map:write)
```

`assignables` (respuesta, y también cuerpo de los dos `PUT` tras el éxito):

```json
{
  "ok": true,
  "room": {"id": 205, "code": "205", "pack_id": 12, "pack": {"id": 12, "code": "PACK_A", "name": "…"}},
  "packs": [{"id": 12, "code": "PACK_A", "name": "…", "free": true, "current": true, "used_by_room": null},
            {"id": 13, "code": "PACK_B", "name": "…", "free": false, "current": false,
             "used_by_room": {"id": 201, "code": "201"}}],
  "layout": {"code": "viavalentia", "revision": 41},
  "slots": [{"floor": 2, "slot_key": "H20", "slot_code": 201, "label": "201",
             "free": true, "current": false, "used_by_room": null}],
  "slot": {"floor": 2, "slot_key": "H20", "slot_code": 205, "label": "205", "free": true, "current": true, "used_by_room": null},
  "server_ts": "…"
}
```

- Errores: `409 pack_in_use` (`details.room_code`, `details.rooms`),
  `409 slot_in_use` (`details.room_code`), `409 revision_conflict` (sin
  `revision` explícita no se envía), `422 unknown_slot`, `404 layout_not_found`,
  `404 room_not_found`.
- `pack_id: null` quita el pack (libera la sala si estaba reservada u ocupada).
  `floor: null` + `slot_key: null` deja la sala sin posición.
- Los cuerpos son aditivos: los campos nuevos no cambian las respuestas previas
  de `/rooms/{id}` ni de `/map/layouts/{code}`.

## F188 — `occupancy_truth` en el estado del plano

`GET /api/v1/map/state`, su SSE y el CLI de auditoría añaden de forma aditiva:

```json
"occupancy_truth": {
  "verdict": "UNVERIFIABLE|OCCUPIED_CONFIRMED|VACANT_CONFIRMED|CONTRADICTION|SENSOR_STUCK|NO_ENTRY|NO_DEVICES",
  "reason": "presence_stale|open_stay_but_vacant_confirmed|door_open_too_long|…",
  "fresh_presence": false,
  "stale": true,
  "open_stay": false,
  "guest_inside_evidence": false
}
```

- `stay.guest_inside` se conserva como dato histórico, pero el cliente usa
  `occupancy_truth` para decidir la figura.
- El CLI devuelve `counts` y `rooms[]` con `floor`, `slot_key`, `room_code`,
  `verdict`, `reason`, `action`, `applied` y `error`.

## Fase 149.11 — Contrato del listado de ocupaciones en el plano

- **Endpoint existente, sin cambios de forma**:
  `GET /api/v1/rooms/{id}/occupations` (`rooms:read`).
- **Parámetros que usa el plano**: `limit` (20), `from`, `to`
  (`YYYY-MM-DD`, siempre ambos si el periodo no es *Todas*), `status`,
  `origin`, `with_video=1` y `cursor`. Los vacíos se omiten.
- **Respuesta**: `{ room_id, items[], next_cursor, server_ts }`. Cada ítem
  conserva `status`, `status_label`, `origin`, `opened_at`, `closed_at`,
  `open`, `duration_seconds`, `participants[]`, `video{state,saved,clips}` y
  `attention[]`.
- **Detalle**: `GET /api/v1/room-occupations/{id}` con `occupation.events[]`,
  `occupation.legacy_events[]` y `occupation.participants[]`; los clips traen
  `video_url` y `poster_url`.
- **Consecuencia**: sin `from`/`to` el servidor devuelve «abiertas + hoy»; el
  plano nunca depende de ese modo implícito.

# Fase 192 — Contratos del almacén remoto de clips

## Variables de entorno (`api/.env`)

| Variable | Defecto | Significado |
|---|---|---|
| `HOTEL_CAMERA_STORAGE_MODE` | `local` | `local` \| `shadow` \| `remote` |
| `HOTEL_CAMERA_STORE_HOST` | — | IP del tailnet del nodo |
| `HOTEL_CAMERA_STORE_PORT` | `2222` | Puerto del sshd dedicado |
| `HOTEL_CAMERA_STORE_USER` | `hotelclips` | Usuario del almacén |
| `HOTEL_CAMERA_STORE_KEY` | `/etc/cerraduras/hotel-clip-store.key` | Clave restringida |
| `HOTEL_CAMERA_RETENTION_DAYS` | `30` | Retención de clips del hotel |
| `HOTEL_CAMERA_UPLOAD_MAX_QUEUE_MB` | `2048` | Tope de cola local |
| `HOTEL_CAMERA_UPLOAD_RETRY_MAX` | `8` | Reintentos por clip |
| `HOTEL_CAMERA_UPLOAD_GRACE_SECONDS` | `5` | Ventana de cierre del clip |

## Protocolo del gate (por SSH, una operación por conexión)

| Comando | Entrada | Salida |
|---|---|---|
| `ping` | — | `OK <version>` |
| `df` | — | `OK <bytes_libres> <bytes_totales>` |
| `put <cam> <fecha> <id> <sha256> [bytes]` | cuerpo por stdin | `OK <sha256> <bytes>` |
| `stat <cam> <fecha> <id>` | — | `OK <bytes> <sha256> <ORIGINAL\|COMPRESSED>` o `OK 0 - MISSING` |
| `read <cam> <fecha> <id> <offset> <len>` | — | bytes exactos |
| `delete <cam> <fecha> <id>` | — | `OK deleted` \| `OK not_found` |

Errores: `ERR <código>` con `bad_command`, `bad_camera`, `bad_date`, `bad_id`,
`bad_sha`, `hash_mismatch`, `size_mismatch`, `not_found`, `outside_store`,
`df_failed`, `unknown_op`. Un error nunca deja un fichero en `store/`.

## Datos

`hotel_camera_clips` añade (todas aditivas y con defecto seguro):
`storage_state ENUM('LOCAL','UPLOADING','REMOTE','COMPRESSED','UPLOAD_FAILED')`,
`remote_node VARCHAR(64) NULL`, `remote_path VARCHAR(255) NULL`,
`sha256 CHAR(64) NULL`, `bytes_original BIGINT NULL`, `bytes_final BIGINT NULL`,
`uploaded_at DATETIME(3) NULL`, `upload_attempts SMALLINT NOT NULL DEFAULT 0`,
`last_upload_error VARCHAR(128) NULL`, `compressed_at DATETIME(3) NULL`.
Las filas existentes quedan `LOCAL` con el resto a `NULL`.

## API (sin cambios de forma; solo aditivo)

`GET /api/v1/hotel-camera-clips/{id}` añade `storage`:
`{state, node, remote, bytes_original, bytes_final, compressed}`.
`GET /api/v1/hotel-camera-clips/{id}/video` mantiene la misma semántica de
`Range`/`ETag`/`416`; cuando el clip es remoto y el almacén no responde,
`503` + `Retry-After: 10` + `{error:"storage_unavailable"}`.

## Salud

`GET /api/v1/health/deep` → `checks.hotel_clip_storage`:
`{mode, reachable, queued_clips, queued_bytes, failed, free_bytes, total_bytes,
last_upload_at, last_compress_at, degraded}`.

## CLI

- `php bin/hotel-clip-uploader.php [--once] [--limit=N]` — worker de cola.
- `php bin/hotel-clip-migrate.php [--apply] [--limit=N]` — sube el histórico.
- `php bin/hotel-clip-audit.php [--json]` — huérfanos local/remoto (solo lectura).

## F194 — Contrato de las herramientas de prueba

- **CLI `sim-scenario.php`**: sin `--room-id` → SKIP (exit 0, sin BD). Con
  `--room-id=N` → resuelve `rooms.code`; si no empieza por `TST-` responde
  `not_synthetic_room` y exit 2 sin escribir. `--api-base` se conserva.
- **CLI `dev-create-stay.php <room_id>`**: mismo motivo de rechazo y exit 2.
- **CLI `purge-test-stays.php`**:
  `[--rooms=101,102] [--demo-and-test-rooms] [--from-idempotency]
   [--dry-run|--apply] [--json=PATH] [--rollback=PATH]`.
  `--demo-and-test-rooms` incluye `DEMO-%` con `TestStaySignature`; la ayuda
  lista los prefijos de `TestStaySignature::idempotencyPrefixes()`
  (`test-qr-r2`, `test-validate-r1`, `tsk235`, `f59-real`, `sim-qr`,
  `e2e-f54`, `f127-code`, `test-close`).
- **Salida de la guardia del runner**: PASS/FAIL con la lista de
  `code:id` nuevos y un aviso si crecen las claves de idempotencia; no depende
  de ids fijos.

## F197 — Contrato del estado de la luz

Aplica a `GET /api/v1/rooms/controls`, `GET /api/v1/rooms/{id}/status`,
`GET /api/v1/rooms/by-code/{code}/status`, `GET /api/v1/rooms/light-states`,
`POST /api/v1/rooms/{id}/light`, sus alias `/by-code/...` y el bloque
`switch_state` de `/api/v1/rooms/{id}/live` y del SSE.

### Bloque `light` (aditivo)

```json
{
  "installed": true,
  "state": "UNKNOWN",
  "reported_state": "ON",
  "reported_at": "2026-11-30T10:55:21.391Z",
  "requested_state": "OFF",
  "requested_at": "2026-12-01T06:34:03.000Z",
  "verification_status": "UNREACHABLE",
  "state_confirmed": false,
  "command_confirmed": false,
  "pending_confirmation": false,
  "unreachable": true,
  "reason": "no_state_confirmation",
  "last_error": "no_state_confirmation",
  "last_error_at": "2026-12-01T06:34:03Z",
  "state_at": "2026-11-30T10:55:21.391Z",
  "last_command": "OFF",
  "commanded_at": "2026-12-01T06:34:03.000Z",
  "confirmed": false
}
```

- `state` es el estado actual: `ON`, `OFF` o `null` cuando no hay evidencia.
- `reported_state`/`reported_at` son el último hecho físico y no cambian.
- `state_at`, `last_command`, `commanded_at` y `confirmed` son alias
  compatibles de los campos anteriores.
- `verification_status` ∈ `CONFIRMED|REPORTED|PENDING|UNREACHABLE|CONFLICT|
  NO_DATA|INVALID_TIMELINE`.

### `POST /api/v1/rooms/{id}/light`

- `200` con `confirmed=true` solo si `command_confirmed` es cierto.
- `202` si la orden se publicó pero el estado no está confirmado; devuelve
  `state`, `verification_status`, `pending_confirmation` y `command_id`.
- `502` si la publicación falló o el switch está bloqueado por inalcanzable
  (con `error.code`).

## Fase F198 — Contrato de Estancias de empleado

### `GET /api/v1/analytics/occupations`

Elementos de empleado (`kind="worker"`):

```json
{
  "kind": "worker",
  "id": 1549,
  "room_code": "HOTEL7",
  "worker_name": "Josue",
  "status": "OUTSIDE",
  "exit_kind": "NEXT_ACCESS",
  "exit_confidence": "INFERRED",
  "attempt_count": 3,
  "first_attempt_at": "2026-12-01T17:00:09.000Z",
  "last_attempt_at": "2026-12-01T17:00:26.000Z",
  "entered_at": "2026-12-01T17:00:09.000Z",
  "exited_at": "2026-12-01T19:34:48.000Z"
}
```

- `exit_kind`: `NEXT_ACCESS` para salida inferida; el resto son los tipos ya
  existentes (`DOOR_EVENT`, `EXIT_RULE`, `AUTO`, `QR_SCAN`). Los huéspedes lo
  reciben como `null`.
- `exit_confidence`: `OPEN` sin salida, `INFERRED` si `exit_kind=NEXT_ACCESS`,
  `CONFIRMED` en el resto.
- `attempt_count`: accesos `QR_VALIDATE OK` asociados a la visita.
- `first_attempt_at`/`last_attempt_at`: primer y último intento registrado.
- Filtro temporal por solapamiento:
  `entered_at < :to AND (exited_at IS NULL OR exited_at >= :from)`.
- Los campos existentes no se eliminan ni cambian de tipo.

## Fase F201 — Contrato del ciclo de entrada y de la unión histórica

### Esquema (aditivo)

`room_occupations` añade:

- `entry_cycle_state VARCHAR(16) NULL`: `AWAITING_DOOR`, `OPEN`, `CLOSED`,
  `CONFIRMED` o `EXPIRED`.
- `entry_cycle_started_at DATETIME(3) NULL`: primera evidencia física del ciclo.
- `entry_cycle_last_evidence_at DATETIME(3) NULL`: última evidencia observada.

`entry_deadline_at` sigue siendo el plazo efectivo que consulta
`expirePending()`. Los campos existentes no cambian de tipo ni de nombre.

### CLI `bin/occupation-merge.php`

```bash
php bin/occupation-merge.php --days=30 --json=/tmp/merge.json
php bin/occupation-merge.php --room=PROTO2 --include-medium
php bin/occupation-merge.php --days=30 --apply
php bin/occupation-merge.php --rollback=api/run/occupation-merge-681-....json
```

- Sin `--apply`: solo lee y escribe el informe si se pide `--json`.
- `--apply`: aplica únicamente parejas `high`; `medium` y `reject` se quedan en
  el informe.
- `--rollback`: restaura un snapshot individual. El manifiesto de lote incluye
  una entrada por operación con su snapshot.

### Informe JSON

```json
{
  "generated_at": "2026-12-02T15:49:38Z",
  "window": {"from": "2026-11-02 15:49:38.000", "to": "2026-12-02 15:49:38.000", "room": null},
  "config": {"open_cap_seconds": 600, "close_guard_seconds": 60},
  "counts": {"sources": 143, "candidates": 143, "high": 19, "medium": 3, "reject": 121, "operations": 18},
  "pairs": [
    {
      "source": {"id": 680, "room_code": "PROTO2", "opened_at": "...", "origin": "SENSORS", "status": "ENTRY_NOT_CONFIRMED"},
      "target": {"id": 681, "opened_at": "...", "origin": "SENSORS", "status": "OCCUPIED"},
      "gap_seconds": 38,
      "evidence": {"presence_applied": true, "close_at": "...", "close_matches_target": true, "extra_open": false, "target_first_event": "PRESENCE_CONFIRMED"},
      "confidence": "high",
      "action": "merge",
      "reasons": ["presence_seen", "close_matches_target"]
    }
  ],
  "operations": [
    {"target_id": 681, "source_ids": [680], "opened_at": "...", "origin": "SENSORS", "sources": [], "reasons": ["high_confidence", "earliest_entry_preserved"]}
  ]
}
```

### Resultado de la unión

```json
{
  "target_id": 681,
  "source_ids": [680],
  "opened_at": "2026-12-01 19:53:33.972",
  "origin": "SENSORS",
  "snapshot_path": "/root/cerraduras/api/run/occupation-merge-681-....json",
  "applied": true,
  "moved_events": 1,
  "moved_participants": 1,
  "moved_camera_events": 0,
  "removed_timeouts": 1
}
```

### Garantías

- La operación conserva `opened_at` y `origin` del inicio más antiguo.
- `confirmed_at` y `closed_at` del destino no se alteran.
- No se crean dos ocupaciones activas por sala.
- El rollback restaura filas, eventos, participantes y vínculos de cámara con
  sus ids originales.
- No hay cambios en las rutas HTTP de ocupaciones ni en sus campos actuales.

## Fase F203 — Contrato de la actividad física sin estancia

Proyección **de solo lectura**. No crea tablas, no escribe y no cambia ningún
contrato existente: todos los campos nuevos son aditivos.

### Criterio

Una apertura `PROXIMITY=OPEN` aplicada cuenta como **actividad sin estancia**
cuando en el instante `occurred_at` no había ninguna estancia vigente en la sala
(`stays.status <> 'CANCELED'` con `reserved_at <= occurred_at <= closed_at`).
Una ocupación física abierta **no** la descarta: es contexto, no una estancia.

### `GET /api/v1/analytics/unattended-activity`

Scopes: `rooms:read`. Query: `days` (1..366, def. 7), `from`/`to` (hora local),
`room_id`, `level` (`info|review`), `limit` (1..200, def. 100).

```json
{
  "range": {"from": "2026-11-27 00:00:00", "to": "2026-12-03 12:00:00", "days": 7},
  "items": [{
    "id": 1058981,
    "room_id": 12,
    "room_code": "PROTO2",
    "occurred_at": "2026-12-03 05:43:41.600",
    "closed_at": null,
    "seconds_open": 65779,
    "left_open": true,
    "repeated": true,
    "previous_value": "OPEN",
    "presence_count": 1,
    "presence_seconds": 16,
    "credentials": 0,
    "occupation_id": null,
    "open_occupation_id": 681,
    "stay_id": null,
    "level": "review",
    "reason": "repeat_open",
    "requires_review": true,
    "without_stay": true
  }],
  "summary": {"total": 3, "review": 3, "info": 0, "latest_at": "2026-12-03 05:43:41.600"},
  "meta": {"count": 3, "limit": 100}
}
```

Motivos: `repeat_open`, `no_close`, `no_presence`, `presence_brief`,
`cycle_without_stay`, `closed_with_credential`. Solo los dos primeros y los dos
de presencia son `review`; el resto es `info`.

### Aditivos

- `GET /api/v1/analytics/events`: cada ítem incluye `without_stay` (bool),
  `activity_level` (`info|review|null`) y `activity_reason` (string|null).
  Nuevo filtro `without_stay=1` (restringe a categoría `door`).
- `GET /api/v1/analytics/rooms/{id}`: nuevo bloque `unattended_activity` con
  `{rows, summary}` del periodo.
- `GET /api/v1/rooms/controls`: cada sala añade `unattended_activity` con
  `{presence_event_id, occurred_at, level, reason}` o `null`.
- `GET /api/v1/map/state`: cada sala añade `unattended_activity` con la última
  apertura sin estancia de las últimas 72 h (o `null`). El `hash` de la sala
  solo tiene en cuenta `id`, `level` y `reason` para no reemitir por tiempo.

### Garantías

- Solo lectura: no escribe en `presence_events`, `stays`, `room_occupations`
  ni en ninguna otra tabla.
- Sin Tuya, sin MQTT y sin pollers.
- Un evento con estancia vigente nunca aparece como actividad sin estancia.

## Fase F204 — Detección de bridge Zigbee offline

### `GET /api/v1/health/deep` (aditivo)
`checks.zigbee` añade:
- `bridge_state`: `"online" | "offline" | null` del pipeline `prod`.
- `bridge_state_at`: ISO-8601 del último `bridge/state` o `null`.
- `z2m_online`: `true` solo si `bridge_state === "online"`.
- `pipelines.<perfil>` añade `bridge_state`, `bridge_state_at`,
  `bridge_age_seconds` y puede devolver `state: "z2m_offline"` con
  `healthy: false`, `reason: "z2m_offline"`.
- `warnings[]` incluye `<perfil>: z2m_offline`; `status` global pasa a `degraded`.

### Fichero de bridge (existente, F150)
- Ruta derivada: `zigbee-ingress-status*.json` → `zigbee-bridge-status*.json`.
- Forma: `{ "state": "online|offline", "state_at": "<ISO>", ... }`.

### Estado persistido del watchdog del hotel
Archivo `--state-file` (def. `/var/lib/cerraduras-zigbee-watchdog/state.json`),
JSON atómico:
```json
{
  "updated_at": "<ISO-8601>",
  "state": "ok|recovering|needs_physical",
  "bridge_state": "online|offline|unknown",
  "container": {"running": true, "restart_count": 0, "started_at": "<ISO>", "health": "healthy"},
  "adapter_tcp_ok": true,
  "attempts": [{"at": "<ISO>", "action": "restart_container|reboot_mg24|reboot_all", "result": "ok|error|skipped"}],
  "last_action": null,
  "last_error": null
}
```
- Contrato interno del hotel; la API no lo lee. Los campos son aditivos.

### CLI hotel
- `python3 dongle_ctrl.py info`
- `python3 dongle_ctrl.py reboot mg24|esp32|all`

## Fase F206 — Contrato de disponibilidad de habitaciones

### `GET /api/v1/rooms/availability`
Scope: `rooms:read`. Solo lectura.

Respuesta 200:
```json
{
  "generated_at": "2026-12-15T12:00:00Z",
  "rooms": [
    {"room_id": 12, "code": "201", "state": "FREE"}
  ]
}
```
- `rooms[]`: solo salas `STANDARD`, ordenadas por `code` ascendente.
- `state`: `UNAVAILABLE | OCCUPIED | RESERVED | FREE`.
- `UNAVAILABLE`: `rooms.status` en `CLEANING` u `OUT_OF_SERVICE`.
- `OCCUPIED`: huésped dentro (presencia `PRESENT` fresca o
  `stays.entry_confirmed_at`), `workers_inside > 0`, o estancia
  `OCCUPIED`/`OVERSTAY`.
- `RESERVED`: estancia `RESERVED` sin entrada confirmada.
- `FREE`: cualquier otro caso (también salas sin pack ni dispositivos).
- Errores: `401 auth_required`, `403 auth_insufficient_scope` como el resto de
  la API.
