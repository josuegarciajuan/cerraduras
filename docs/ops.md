# Guía de operaciones — Cerraduras Hotel

## Arranque rápido

```bash
bash /root/cerraduras/start-all.sh
```

Esto levanta:
- **API** en `0.0.0.0:8080` → `https://<api-host>/api/v1/health`
- **WS-VB6** en `0.0.0.0:8081` → `http://92.113.151.136:8081/ws-vb6/v1/health`
- **Workers** de fondo (instancia única): `exit-scan`, `overstay-scan`,
  `outbox-worker`, `anomaly-scanner`.
  (F122: **Tuya está retirado**; los sensores y la luz llegan por push de
  Zigbee2MQTT. No hay consumer ni poller de nube.)

`start-all.sh` ejecuta primero una parada determinista, de modo que es
**idempotente**: dos ejecuciones seguidas dejan exactamente una instancia por
worker, sin wrappers huérfanos. Cada worker corre en un wrapper supervisado
(`setsid`) con su PID en `api/run/<worker>.pid`.

## Requisitos previos (solo la primera vez)

```bash
sudo ufw allow 8080/tcp
sudo ufw allow 8081/tcp
```

## Parada

```bash
# Parada determinista de los workers (TERM → espera → KILL, borra PID files).
# NO toca los servidores `php -S` de API/WS-VB6.
bash /root/cerraduras/stop-all.sh

# Parada de los servidores web (cuando se quiera bajar todo):
pkill -f "php -S.*8080"
pkill -f "php -S.*8081"
```

`stop-all.sh` mata primero los wrappers `while true; do php bin/...` (para que
no relancen a sus hijos), luego los procesos hijo, y escala a `KILL` si no
terminan en `STOP_WAIT_SECS` (por defecto 6 s). Los patrones están acotados a
`bin/` y a los nombres de worker del proyecto.

## URLs de los servicios

| Servicio | URL |
|---|---|
| API | `https://<api-host>/api/v1` |
| WS-VB6 | `http://92.113.151.136:8081/ws-vb6/v1` |
| Simulación | `http://92.113.151.136:8080/sim/rooms/{id}/door` |

## Acceso a los paneles y dominios

| Dominio | Uso | Gate | Vhost |
|---|---|---|---|
| `https://cerraduras.josue.ink` | Producción | `panel-gate` (patrón) | `cerraduras.josue.ink-le-ssl.conf` |
| `https://cerraduras.duckdns.org` | Pruebas (IP fija) | **sin gate (libre)** | `cerraduras.duckdns-le-ssl.conf` |

**Producción (`cerraduras.josue.ink`)** pasa por `panel-gate`
(`127.0.0.1:8099`), que exige el patrón de desbloqueo. El gate enruta por `Host`:
los hosts que empiezan por `cerraduras.` van al backend de cerraduras
(`127.0.0.1:8080`). Rutas máquina (`/api/v1/`, endpoints de dispositivo) y
`/almacen-live` (MJPEG, `127.0.0.1:8086`) van directas a la API.

**Pruebas (`cerraduras.duckdns.org`)** va **directa a la API**
(`127.0.0.1:8080`), **sin `panel-gate`**: las interfaces son libres, sin patrón.
`/dashboard` y `/almacen` responden sin login; `/panel` redirige a su propio
login de CRM (`/panel/login`). `/almacen-live` sigue sirviéndose de `:8086`. HTTP
(:80) redirige a HTTPS. **No usar este dominio en producción**: expone los
paneles sin autenticación.

Certificados Let's Encrypt por HTTP-01 con webroot `/var/www/html`; la ruta
`/.well-known/acme-challenge` se sirve del webroot (excluida del proxy/redirect).

La cookie de sesión del gate es **host-only** (`COOKIE_DOMAIN=` vacío en
`/root/panel-gate/.env`): cada host desbloquea su propia sesión y no se comparte
entre subdominios. Solo afecta al dominio de producción.

DuckDNS: `cerraduras.duckdns.org` → `92.113.151.136` (IP fija, sin updater).

## Variables de entorno y claves

Las claves API están en `api/seeds/dev_api_keys.txt`.

| Cliente | Uso |
|---|---|
| VB6-MAIN | Emitir QR (recepción) + control de sala (luz, apertura, reset) |
| RPI-DEV | Validar QR (lector en puerta) |
| ADMIN-CLI | Admin total |
| SIM-CLIENT | Simular sensores |
| VB6-BRIDGE | Outbox worker → WS-VB6 |

### Variables de entorno (.env)

| Variable | Valores | Default | Notas |
|---|---|---|---|
| `SIMULATED_MODE` | `true`/`false` | `true` | Sensores/locks simulados |
| `LOCK_PROVIDER` | `LOCAL`/`ESP32`/`SIMULATED` | `LOCAL` | Provider de apertura de cerradura (Tuya retirado por F122) |
| **`QR_EXP_FROM_DB`** | `true`/`false` | **`false`** | **Caducidad de QR desde BD** |
| `WAREHOUSE_MAX_RECORDING_SECONDS` | entero ≥ 0 | `0` | Tope de duración de grabaciones del almacén; `0` = sin límite (producción). En pruebas: `60`. |


### `QR_EXP_FROM_DB` — reutilización de QR físicos (pruebas)

- **`false` (producción)**: la caducidad del QR la manda el `exp` sellado
  en el token HMAC. No se puede extender un PNG ya impreso sin regenerarlo.
- **`true` (dev/testing)**: se ignora el `exp` del token; la ventana temporal
  la controla la columna `qr_credentials.expires_at` (editable vía SQL).
  Permite resetear y reutilizar el mismo PNG impreso durante varios días.

#### Cómo pasar a producción
```bash
# 1. Asegurar que el flag está en false
grep QR_EXP_FROM_DB api/.env   # debe decir =false

# 2. Reiniciar la API
bash /root/cerraduras/start-all.sh
```
A partir de ese momento, la caducidad vuelve a estar sellada en cada token.

## Base de datos

```bash
mysql -u cerraduras_user -p cerraduras_db
```

Migraciones: `php /root/cerraduras/api/bin/migrate.php`
Semillas: `php /root/cerraduras/api/bin/seed.php`

## Tests

```bash
cd /root/cerraduras/api
bash bin/run-tests.sh
```

## Logs

```
/root/cerraduras/api/logs/php-server.log
/root/cerraduras/api/logs/api.log
/root/cerraduras/ws-vb6/logs/php-server.log
/root/cerraduras/ws-vb6/logs/ws-vb6.log
```

## Calibración y verificación de sensores (F93)

Procedimiento completo (captura, marcas físicas, matriz de pruebas y criterios de
aceptación): [`ops-sensores.md`](ops-sensores.md).

```bash
cd /root/cerraduras/api
php bin/sensor-capture.php --room=14 --duration=600   # captura local, sin Tuya
php bin/sensor-capture.php --mark=PUERTA_ABRE        # marca física
php bin/sensor-capture.php --analyze=run/captures/14-....jsonl --mode=radar_only
```

## Diagnóstico de latencia de sensores (F47)

Objetivo: atribuir el retardo percibido a **sensor**, **Tuya** o **panel** sin
consumir cuota de Tuya (solo SSE local + MySQL en lectura).

```bash
cd /root/cerraduras/api
node bin/presence-latency-probe.js --room 12
```

- El **sensor de puerta es el grupo de control** (mismo camino Tuya). Si la puerta
  cae en ~1 s y la presencia tarda 15–20 s, el retardo es del sensor de presencia.
- **Marcas físicas**: escribe `DELANTE_SENSOR`, `PUERTA_ABRE`, `QUIETO`, `ALEJO`
  en stdin (Enter) o en `api/run/latency-marker` (una por línea, con ISO-8601 opcional).
- **Salida**: por cada evento, `físico→dispositivo`, `dispositivo→BD` y `BD→SSE`.
- **Panel**: abrir con `?debug=1` muestra `state age` y `skew` en un badge.

Protocolo de prueba presencial (3–5 repeticiones):

1. Arrancar la sonda y abrir el panel con `?debug=1`.
2. `PUERTA_ABRE` → abrir con QR y marcar justo al abrir.
3. `DELANTE_SENSOR` → colocarse a 1 m del radar y marcar.
4. `QUIETO` 30 s → `ALEJO` → salir.
5. Comparar puerta vs presencia y repetir para descartar ruido.

**Estado de Zigbee**: `api/run/zigbee-ingress-status.json` y
`api/run/zigbee-spool-status.json`. Si el ingress no está conectado, revisar
`cerraduras-zigbee-ingress.service` y el túnel MQTT.

**Arranque consistente**: el pool del API debe ser 16 (ver `start-all.sh` y
`cerraduras-api.service`). `start-all.sh` avisa si el pool real no coincide.

### Presencia: credibilidad por contexto (F48/RF-57)

En los sensores 24G el valor crudo `move` (movimiento) **no respeta** `far_detection`
y dispara desde el pasillo. Por eso el pipeline:
- `presence` → `PRESENT` (señal del sensor).
- `move` → `PRESENT` **solo** dentro de la ventana de entrada (tras abrir con QR).
- Cualquier `PRESENT` exige estancia activa o ventana de entrada; en habitación FREE
  se descarta (auditado como `discard_reason='no_context'`).
- `none` → `ABSENT` siempre.

Diagnóstico sin cuota: consultar `presence_events.discard_reason` para ver si una
presencia se descartó por contexto. Ajuste fino pendiente (cuando haya cuota):
bajar `sensitivity` y/o reorientar el radar para que no mire a la puerta/pasillo.

## Hardware

### Firmware ESP32 — variantes y actualización remota (F100)

La base nueva R35D-B tiene dos sketches productivos, uno por modo del actuador:

| Variante | Sketch | Actuador |
|---|---|---|
| `CERRADURA` | `firmware/esp-cerradura/esp-cerradura.ino` | Secuencia de apertura (pulso) |
| `IMAN` | `firmware/esp-iman/esp-iman.ino` | Retención del electroimán + canal SSE de puerta |

Ambos conservan WiFiManager/NVS, credenciales de fábrica, TLS/CA, QR validate,
health, heartbeat, command-queue, identify, announce, watchdog, brownout,
R35D-B, LEDs y prioridad del QR. El sketch de un modo no se sustituye por el
otro a mano: el panel cambia de variante con una **operación OTA**, que flashea
el binario del otro modo en el slot inactivo.

- Compilar con `arduino-cli` 1.5.x, core `esp32` 3.3.12, perfil
  `esp32s3usbotg` (`min_spiffs`: `ota_0` + `ota_1` + `otadata`).
- Primer flasheo de un equipo ya instalado: **por cable** con
  `firmware/flash-variant.sh` (ver más abajo). Después, los cambios se lanzan
  desde `/panel`.
- `clearNvsIfNewFirmware()` **conserva** WiFi y credenciales en cada build
  (F97); ya no hay que re-provisionar tras un reflasheo. Para reabrir el portal
  WiFi, mantener GPIO21 pulsado durante el arranque. El portal se llama
`Cerraduras-<PACK>-<chip_id>` para identificar el pack de instalación.
- El reinicio del OTA interrumpe brevemente el actuador (en `IMAN`, la
  retención se suelta unos segundos). Hacerlo con la puerta cerrada y sin
  operación en curso.

#### Flasheo directo por cable

`firmware/flash-variant.sh` exige `--pack=<código>` (F144), compila con
`INSTALLATION_PACK`, hace backup del flash actual y escribe
`bootloader + partitions + boot_app0 + app` **sin tocar la NVS**. El `.bin`
resultante es el mismo que se publica para OTA.

```bash
# En el nodo de banco (arduino-cli en /tmp/cerraduras-tools, core en /home/oficina)
ARDUINO_DIRECTORIES_DATA=/home/oficina/.arduino15 \
ARDUINO_DIRECTORIES_USER=/home/oficina/Arduino \
  ./firmware/flash-variant.sh --variant=IMAN --pack=HOTEL1 --port=/dev/ttyACM0
```

Después, publicar el binario (desde el servidor, con el mismo fichero):

```bash
php api/bin/firmware-publish.php --variant=IMAN --version=2.7-ota \
  --file=/tmp/fw-esp-iman.XXXX/esp-iman.ino.bin --commit=$(git rev-parse --short HEAD)

# CERRADURA 2.9-ota-r2 (incluye `INSTALLATION_PACK`, `open` y reset de WiFi con pulsación larga)
php api/bin/firmware-publish.php --variant=CERRADURA --version=2.9-ota-r2 \
  --file=/tmp/fw-esp-cerradura.XXXX/esp-cerradura.ino.bin --commit=$(git rev-parse --short HEAD)

# CERRADURA 2.9-ota (histórico: incluía `INSTALLATION_PACK` y el comando remoto `open`)
php api/bin/firmware-publish.php --variant=CERRADURA --version=2.9-ota \
  --file=/tmp/fw-esp-cerradura.XXXX/esp-cerradura.ino.bin --commit=$(git rev-parse --short HEAD)
```

#### Rutas OTA de dispositivo (Apache)

El ESP pide el manifiesto, descarga y confirma por HTTPS. Estas cuatro rutas
deben ir **antes** del catch-all a `127.0.0.1:8099` en el vhost de
`cerraduras.josue.ink` (como `device-heartbeat`):

```
/dashboard-api/firmware-update
/dashboard-api/firmware-download
/dashboard-api/firmware-progress
/dashboard-api/firmware-confirm
```

Sin ellas, el panel-gate devuelve HTML 200 y el dispositivo no puede actualizar.
El firmware valida que la respuesta sea JSON (confirm/manifiesto) y que la
descarga sea `application/octet-stream` con el tamaño/SHA-256 anunciados.

#### Apertura remota desde `/timbre` (F116)

La variante `CERRADURA` **2.9-ota** (y `2.9-ota-r2`) incorpora el comando remoto `open`:

- `POST /almacen-api/door/open` encola un comando `open` para el RPI del pack.
- El ESP32 consulta la cola cada **2 s** (con backoff si la API falla) y ejecuta
  `startLockSequence()`. El resultado se reporta cuando el relé vuelve a reposo.
- El firmware anuncia `remote_open_capable:true`; sin ese anuncio (o con una
  versión anterior a `2.7-ota`) la API responde `409 remote_open_unavailable` y
  no encola nada.
- La apertura **no** emite `EV_DOOR_OPEN` al motor de grabación: la visita la
  confirma el push del sensor Zigbee. Así no se crean visitas `NO_SHOW`
  fantasma si el comando no llega o el relé falla.
- Sin polling a Tuya: solo se consulta la API local.

#### Operación y reinicio

El OTA **reinicia el ESP automáticamente** al terminar de escribir la imagen. No
hace falta reiniciarlo a mano: el mensaje del panel (“se aplicará al reiniciar”)
describe ese reinicio. Tras el arranque, el nuevo sketch llama a
`firmware-confirm`; solo entonces el panel pasa a `COMPLETED` y se actualiza
`devices.subtype`.

Un cambio de variante **no debe borrar WiFi/NVS**: ambos sketches conservan la
red y la credencial individual (`device-cred`) en cada build. Si el sketch borra
la NVS, el equipo cae al portal `Cerraduras-Setup-<chip>` y el OTA no puede
confirmar.

Incidencias corregidas el 2026-10-30:
- `CERRADURA` borraba `ssid/pass/last_ssid` y reiniciaba en cada build (ahora
  conserva WiFi/NVS igual que `IMAN`).
- `HTTPClient` no expone headers sin `collectHeaders()`: `Content-Type` y
  `X-Firmware-SHA256` llegaban vacíos y se rechazaba la descarga.
- Enviar un reporte de progreso con la misma sesión HTTP durante la descarga
  cortaba el stream (`download_invalid` / `ota_write`).
- `WiFiClientSecure.connected()` puede pasar a `false` con bytes aún en el
  buffer TLS; el bucle de escritura debe vaciar el buffer antes de abortar.
- La confirmación solo limpia la operación si la respuesta es JSON de la API
  (un HTML del panel-gate ya no se da por bueno).

### Identificación de fábrica integrada

El firmware productivo anuncia en segundo plano su `chip_id` eFuse al endpoint de
inventario usando la credencial individual generada por la placa. Un estado
`PENDING` se reintenta con backoff temporizado; `CLAIMED` pausa únicamente los
anuncios de ese arranque. El estado no se guarda en NVS, porque un reflasheo lo
limpia y el backend es la fuente autoritativa.

### Credenciales individuales ESP32 (F40)

El anuncio requiere TLS real; el claim se protege mediante autorización
administrativa/sesión. La API considera TLS directo solo si
PHP recibe `HTTPS` activo o `SERVER_PORT=443`; detrás de un terminador solo se
acepta `X-Forwarded-Proto=https` desde IPs listadas explícitamente en
`TRUSTED_PROXY_IPS`. Un cliente directo no puede falsificar ese encabezado.
El proxy debe eliminar/recrear el encabezado y el despliegue debe publicar un
certificado válido antes de activar el firmware.

La placa genera su clave una sola vez en el namespace NVS `device-cred`; se usa
para anuncio y operación, pero nunca se muestra por Serial ni WiFiManager. El
panel reclama por id de registro y no solicita la clave. Si una red ya guardada
falla, el equipo no vuelve a abrir el portal automáticamente.
Para reabrirlo, mantener GPIO4 pulsado durante el arranque: se limpia solo el
namespace WiFi, nunca `device-cred`. El backend conserva únicamente el hash.
El firmware productivo exige definir `CERRADURAS_API_CA_PEM` en la
configuración protegida de compilación; usa `WiFiClientSecure` y CA/pinning,
por lo que no existe una ruta HTTP alternativa. Ejemplo de build: añadir
`-DCERRADURAS_API_CA_PEM=R"CERT(...certificado desplegado...)CERT"` sin
commitear ese fichero/flag.

Para migrar legacy, no se acepta cualquier clave para un chip ya conocido:
provisiona de nuevo la placa y ejecuta el anuncio con su clave individual; si
la fila legacy tiene `enrollment_key_hash` nulo, un operador debe migrarla con
un procedimiento controlado de mantenimiento antes de reclamarla. Los
clientes API legacy sin `device_id` siguen operando durante la transición;
revócalos/desactívalos después de verificar QR, heartbeat e identify y de
confirmar que cada RPI usa su cliente vinculado.

### Recuperación: credencial de fábrica desincronizada (`403 invalid_factory_credential`)

Síntoma: el ESP32 conecta por WiFi y hace heartbeat/command-queue con
normalidad, pero repite `[FACTORY] anuncio HTTP 403` y en `api/logs/api.log`
aparece `invalid_factory_credential`. Significa que el `factory_key` de la NVS
no coincide con el hash del `api_clients` ya vinculado a la placa; como la
clave plana nunca se persiste, no se puede recuperar y hay que re-enrolar.
Mientras persista, el QR `validate`/`identify` de esa placa fallará con 401.

Re-enrolado (manual, solo afecta al chip indicado):

1. Apagar la placa ESP32 (evita que anuncie entre pasos).
2. Liberar el binding obsoleto en la BD:
   ```sql
   SET @chip := '<chip_id>';
   DELETE FROM factory_devices WHERE chip_id = @chip;
   DELETE FROM api_clients WHERE code = CONCAT('RPI-', @chip);
   ```
   Las FK `ON DELETE SET NULL` desvinculan `devices.api_client_id`
   automáticamente.
3. Borrar la NVS (`esptool erase_flash`) y reflashear la variante productiva; al
   arrancar genera `factory_key` nueva y pide provisioning WiFi.
4. Reprovisionar WiFi y esperar el anuncio `PENDING` (200/201).
5. Reclamar desde el panel "Identificación de fábrica" (etiqueta/pack).
   Reutiliza el `devices` existente por `external_id` y crea un `api_client`
   nuevo con la clave actual.
6. Verificar: `[FACTORY] chip_id=… CLAIMED`, sin más 403, y lectura QR real.

El firmware productivo detiene el anuncio ante un 4xx terminal (salvo 429) en
vez de reintentar cada 30 s; tras re-enrolar hay que reiniciar la placa.

### Callbacks USB y red (crash al conectar el lector)

En `scanner-relay-prod-12v-robusto-lowpower.ino`, los callbacks `usb.onDeviceConnected`
y `usb.onKeyboard` corren en la **tarea del host USB**. Nunca deben usar el
`WiFiClientSecure`/`HTTPClient` compartidos (variable estática `apiTlsClient()`):
`loop()` los usa a la vez y el uso concurrente provoca un panic
`LoadProhibited` y reinicio en bucle al enchufar el lector HID.

Regla: los callbacks solo registran estado/flags (`scannerConnected`,
`scannerBeatPending`); el heartbeat de SCANNER se envía desde `loop()` junto al
resto de I/O de red, de forma secuencial.

### Relé (GPIO16) — polaridad configurable

El relé recuperado `SONGLE SRD-12VDC-SL-C` va sobre un módulo **ACTIVE-LOW**:
conduce con nivel **LOW** y su reposo limpio es **FLOAT** (`INPUT`). Poner la
entrada a HIGH la deja en zona indeterminada y el relé **zumba**; por eso el
reposo nunca es HIGH. En `scanner-relay-prod-12v-robusto-lowpower.ino`:

- `#define RELAY_ACTIVE_LOW 1` → `relayOn() = OUTPUT + LOW`, `relayOff() = INPUT`.
- `#define RELAY_ACTIVE_LOW 0` → módulo ACTIVE-HIGH original (idle LOW), por compatibilidad.

Alimentación del módulo: `VCC` a **12 V**, `GND` común con el ESP32, señal
`IN1 → GPIO16`. El contacto de potencia: `COM → 12 V`, `NO → cerradura`, con
diodo flyback en paralelo con el solenoide.

### Nueva base R35D-B (pinout definitivo)

La base nueva usa un ESP32-S3-USB-OTG y un lector **R35D-B por RS-485** (UART1,
9600). Su pinout es distinto al del firmware productivo anterior; el detalle
definitivo está en
[`docs/hardware/esp32-s3-r35d-pinmap.md`](hardware/esp32-s3-r35d-pinmap.md).

> El firmware `scanner-relay-prod-12v-robusto-lowpower.ino` sigue siendo el de
> la base anterior (GM65 por USB Host, relé GPIO16, pulsador GPIO4) y **no debe
> flashearse en la base nueva** sin adaptar los pines.

Pruebas básicas de la nueva placa (lectura R35D-B, relé GPIO15 y LEDs):
[`docs/esp32-qr-reader/r35d-basic-test.md`](esp32-qr-reader/r35d-basic-test.md).

### ESP32 + GM65 (lector QR)

> El sketch productivo lee el GM65 por **USB-Host** (`EspUsbHost`), **no por UART**.
> ⚠️ **GPIO16 es el relé**, no un pin del lector: no cablear el GM65 a GPIO16/17
> (la sección UART de abajo es legado).

- Interfaz: USB-Host (el GM65 se conecta al puerto USB-OTG como teclado HID)
- Device ID: chip ID del ESP32 (hex sin `:`, ej. `92f57630`)
- Registro en BD: tabla `devices`, `kind=RPI`, `external_id=chip_id`
- Firmware: `docs/esp32-qr-reader/scanner-relay-prod-12v-robusto-lowpower.ino`

### Conexión GM65 ↔ ESP32 (legado UART — NO usar con el sketch productivo)

```
GM65 VCC (rojo)  → ESP32 VIN
GM65 GND (verde) → ESP32 GND
GM65 TX           → Level shifter → ESP32 GPIO16   ← reservado para el relé
GM65 RX           → Level shifter → ESP32 GPIO17
```

### Registro masivo de dispositivos

```bash
php /root/cerraduras/api/bin/register-devices.php devices.csv
```

Formato CSV: `external_id,room_code` (ej. `92f57630,101`)

## Panel CRM v2 (F119)

- **URL**: `/panel` (login propio en `/panel/login`).
- **Secciones**: Dashboard, Habitaciones, Packs, Estancias, QRs, Deudas,
  Trabajadores, Roles, Llaves, Fichas NFC, Accesos, Analítica, Anomalías,
  Dispositivos, Fábrica, Monitor, Usuarios, API Clients, Salud y Configuración.
- **Búsqueda global**: `Ctrl/Cmd+K`.
- **Rango de fechas**: Hoy, 7, 30 o 90 días. Afecta al dashboard y a la
  analítica.
- **Enlaces profundos**: el hash de la URL identifica la sección (`#w`,
  `#ro`, `#ana`, `#an`…).
- **Datos**: todo se calcula en la BD local. **No hay llamadas a Tuya ni
  pollers nuevos**; el refresco automático es local cada 20 s y solo con la
  pestaña visible.
- **Endpoints**: `GET /api/v1/analytics/{overview,live,workers,rooms,accesses,
  keys,devices,anomalies,warehouse,search}` (ver `contracts.md` §F119).
- **Migración**: `php api/bin/migrate.php` aplica `0144_analytics_indexes.sql`
  (solo índices).
- **Pruebas**: `php api/tests/Unit/PanelV2UiTest.php`,
  `bash api/bin/run-tests.sh` (BLOCK 88) y regresión completa.
- **Requisito de entorno**: el servidor necesita `node_modules` de
  `api/bin/zigbee-ingress` y `api/run/zigbee-mqtt.pass` para los tests de
  calibración del radar; son datos de runtime, no se versionan.

## Control remoto de habitaciones (F126)

- **Panel**: en Habitaciones, cada fila muestra reserva, ocupación, puerta,
  luz y anomalías, con botones `💡`, `🔓`, `🧾` y `🔄`. El drawer añade el
  estado completo, operativas seguras, almacén y firmware.
- **Dashboard**: barra de control junto al selector con luz, apertura,
  estado y reset. El acceso sigue siendo LAN sin sesión CRM.
- **API canónica**: `GET /api/v1/rooms/controls`,
  `GET /api/v1/rooms/{id}/status`, `GET /api/v1/rooms/{id}/light`,
  `POST /api/v1/rooms/{id}/light/{on|off}`,
  `POST /api/v1/rooms/{id}/unlock` y `POST /api/v1/rooms/{id}/reset`.
- **Fachada LAN**: las mismas lecturas y acciones bajo
  `/dashboard-api/rooms/...`; `unlock` nunca fuerza el cooldown.
- **Apertura**: salas normales usan `LockService`; `ALMACEN_BEBIDAS` y
  `TIMBRADO` usan la cola remota del ESP32. La confirmación física sigue
  llegando por el sensor.
- **Reset**: cierra estancias, revoca QR, elimina deudas, limpia el ciclo IoT
  y apaga la luz. No crea un QR nuevo.
- **Almacén**: cámaras on/off, grabación, sincronización go2rtc, visitas y
  directo desde el drawer de la sala.
- **OTA**: variante, versión, capacidad, releases y operación activa por ESP;
  actualizar, cambiar variante y cancelar desde la sala.
- **Sin cuota**: cero llamadas a Tuya y cero pollers nuevos. Las lecturas son
  locales y bajo demanda; el dashboard refresca el estado cada 20 s.
- **Pruebas**: `api/tests/Unit/RoomControlTest.php`,
  `ResetCleanupTest.php`, BLOCK 94 del runner y regresión completa.

## API unificada y códigos reales (F127)

- **Dashboard**: `/dashboard` emite la cookie firmada `dashboard_session`.
  El frontend llama a `/api/v1/rooms/...` sin login manual.
- **Variables**: `DASHBOARD_SESSION_SECRET` (fallback `QR_SIGNING_SECRET`) y
  `DASHBOARD_SESSION_TTL_SECONDS` (def. 28800).
- **Rutas canónicas**: `GET /api/v1/rooms/controls`,
  `GET /api/v1/rooms/{id}/status`, `GET /api/v1/rooms/{id}/light`,
  `POST /api/v1/rooms/{id}/light`, `POST /api/v1/rooms/{id}/unlock` y
  `POST /api/v1/rooms/{id}/reset`.
- **Código real**: `GET /api/v1/rooms/by-code/{code}`. `rooms.code` coincide
  con el `codhab` del TPV/VB6.
- **QR**: `POST /api/v1/qr` acepta exactamente uno de `room_id` o
  `room_code`; `codhab` incoherente devuelve `409 room_code_mismatch`.
- **Alias**: `/dashboard-api/rooms/...` sigue funcionando con cabecera
  `Deprecation`; no se documenta como API nueva.
- **Herramientas**: `make-reservation-qr` usa `CERRADURAS_API_KEY`,
  `CERRADURAS_API_BASE` y `CERRADURAS_SSH_HOST`. No contiene secretos.

## Control de sala por código real (F128)

Además de `/api/v1/rooms/{id}/...`, existen rutas equivalentes por
`rooms.code`/`codhab`:

```text
GET  /api/v1/rooms/by-code/{code}/status
GET  /api/v1/rooms/by-code/{code}/light
POST /api/v1/rooms/by-code/{code}/light
POST /api/v1/rooms/by-code/{code}/light/on
POST /api/v1/rooms/by-code/{code}/light/off
POST /api/v1/rooms/by-code/{code}/unlock
POST /api/v1/rooms/by-code/{code}/reset
```

Usan los mismos scopes, cuerpos, respuestas e `Idempotency-Key` que las rutas
por `{id}`. El controlador resuelve la sala con un único `resolveRoomId()`.

## F143 — Ocupaciones físicas por habitación

- **Lectura**: `/panel → Habitaciones → 👥 Ocupaciones`. Abre una **emergente a
  pantalla completa** con las ocupaciones abiertas y las cerradas del día; los
  filtros permiten 7 días, 30 días o un intervalo personalizado. Se cierra con
  ✕ o `Esc`. En móvil la tabla se muestra como tarjetas apiladas.
- **API**: `GET /api/v1/rooms/{id}/occupations` y
  `GET /api/v1/room-occupations/{id}`. Requieren `rooms:read`; los vídeos
  conservan `audit:read` de F141.
- **Escritura**: automática desde credenciales aceptadas, sensores y reset.
  No hay pollers ni procesos nuevos.
- **Interruptor**: `ROOM_OCCUPATIONS_ENABLED=false` detiene las escrituras sin
  borrar datos ni afectar a accesos, sensores o cámaras. La lectura sigue
  funcionando.
- **Vencimiento**: `cerraduras-worker@exit-scan.service` cierra las entradas
  pendientes cada segundo según `room_types.presence_entry_window_seconds`.
- **Histórico**: los eventos de cámara anteriores a F143 tienen
  `occupation_id NULL` y aparecen como “eventos anteriores sin agrupar”.
- **Rollback**: desactivar el interruptor y ocultar el botón si fuese necesario;
  las tablas son aditivas y no se deben borrar durante una incidencia.
- **Regresión**: `run-tests.sh` valida credenciales solo contra un pack y una
  sala sintéticos (`F38-*`, `F96-*`) y purga la sala al terminar. Si aparecen
  ocupaciones o clips en una habitación real tras una corrida, el origen es un
  bloque que no usa esa sala aislada.
