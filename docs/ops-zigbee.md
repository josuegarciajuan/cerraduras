# Zigbee local — operación y puesta en marcha (F91)

## Topología actual (servidor definitivo en el hotel)

- El servidor definitivo es el nodo `cerraduras` (Ubuntu 24.04) que se instala
  en el hotel. Allí corren Zigbee2MQTT y Mosquitto en Docker
  (`/opt/cerraduras-zigbee`).
- El coordinador es un **Dongle-M por Ethernet** (no USB), accesible por TCP en
  `ZIGBEE_ADAPTER_HOST:6638` (en el banco, `172.16.51.215`).
- Los tres dispositivos siguen emparejados. No se re-emparejan al mover el
  servidor: se restaura el backup de `data/zigbee2mqtt` (incluye la red y la
  `database.db`).
- El broker escucha solo en `127.0.0.1:1883` dentro del servidor del hotel.
- La app y el dominio siguen en el VPS `liveyourdre2` (`92.113.151.136`). El VPS
  consume el broker por un **túnel SSH inverso** iniciado por el hotel:
  `VPS:127.0.0.1:1884` → `hotel:127.0.0.1:1883`.
- No se abre ningún puerto en el router del hotel. El hotel solo necesita salida
  SSH (22; si se bloquea, ver "Contingencia de red").

## Servicios en el VPS

Instalar la unidad del ingress (el túnel ya no se instala en el VPS):

```bash
install -m0644 docs/systemd/cerraduras-zigbee-ingress.service /etc/systemd/system/
install -m0644 docs/systemd/cerraduras-zigbee-spool.service /etc/systemd/system/
systemctl daemon-reload
```

`start-all.sh` arranca solo el ingress y el spool si en `api/.env` están activos:

```text
ZIGBEE_INGRESS_ENABLED=true
ZIGBEE_SPOOL_ENABLED=true
ZIGBEE_MQTT_HOST=127.0.0.1
ZIGBEE_MQTT_PORT=1884
ZIGBEE_MQTT_USERNAME=<usuario>
ZIGBEE_MQTT_PASSWORD_FILE=run/zigbee-mqtt.pass
```

El fichero de contraseña debe ser `0600` y estar fuera de Git.

## Servidor del hotel (nodo `cerraduras`)

- Proyecto: `/opt/cerraduras-zigbee` (Docker Compose aislado).
- `.env`: copiado del banco, con `ZIGBEE_ADAPTER_HOST` apuntando al Dongle-M y la
  misma credencial MQTT que el VPS.
- `docker-compose.override.yml` fija
  `ZIGBEE2MQTT_CONFIG_SERIAL_PORT=tcp://${ZIGBEE_ADAPTER_HOST}:${ZIGBEE_ADAPTER_PORT}`
  para que cambiar la IP del Dongle sea solo editar `.env`.
- Datos: `data/zigbee2mqtt` (1000:1000, 0700) y `data/mosquitto` (1883:1883,
  0700; `passwd` 0400). No se versionan.
- Túnel inverso: `zigbee-reverse-tunnel.service` (systemd, usuario `lock`) con:
  - `127.0.0.1:1884` → Mosquitto
  - `127.0.0.1:2222` → sshd del hotel
  - `127.0.0.1:8082` → UI de Zigbee2MQTT
- En el VPS, el usuario `zigbee-tunnel` solo acepta esa clave y solo puede
  escuchar esos tres puertos loopback.

## Acceso remoto (sin IP fija ni puertos en el hotel)

Desde un portátil con la clave `admin-cerraduras`:

```bash
ssh -J root@92.113.151.136 -p 2222 lock@127.0.0.1
```

O en `~/.ssh/config`:

```sshconfig
Host cerraduras-hotel
    HostName 127.0.0.1
    Port 2222
    User lock
    ProxyJump root@92.113.151.136
    IdentityFile ~/.ssh/id_ed25519_cerraduras
    ServerAliveInterval 30
```

UI de Zigbee2MQTT:

```bash
ssh -J root@92.113.151.136 -p 2222 \
  -L 8080:127.0.0.1:8080 lock@127.0.0.1 -N
# http://127.0.0.1:8080
```

## Puesta en marcha en el hotel

1. Conectar el servidor y el Dongle-M a la red del hotel por Ethernet.
2. El servidor coge DHCP; el túnel funciona con cualquier IP.
3. Localizar el Dongle-M (MAC `20:e7:c8:d1:ad:eb`) y su IP:
   ```bash
   ip neigh | grep -i '20:e7:c8:d1:ad:eb'
   # o escanear el puerto 6638 en la LAN
   sudo nmap -p 6638 192.168.X.0/24
   ```
4. Fijar IP estática al Dongle (recomendado) o actualizar
   `ZIGBEE_ADAPTER_HOST` en `/opt/cerraduras-zigbee/.env` y reiniciar:
   ```bash
   sudo docker compose up -d --force-recreate zigbee2mqtt
   ```
5. Verificar `3 devices joined` y el flujo en la app.

## Contingencia de red

Si el hotel bloquea la salida al puerto 22 del VPS, usar un VPS con el puerto
443 libre para el túnel o `wstunnel` sobre 443. El túnel inverso no necesita
ningún puerto entrante en el hotel.

## Dependencias

```bash
bash api/bin/zigbee-install-deps.sh
```

## Comprobación

```bash
php api/bin/zigbee-readiness.php
curl -s http://127.0.0.1:8080/api/v1/health/deep | jq .checks.zigbee
```

`checks.zigbee.pipelines` distingue `prod` y `dev`. Un pipeline habilitado con
la unidad systemd parada aparece como `stopped` y degrada `health/deep`; un
`connected:true` de un fichero de estado viejo ya no se toma como prueba de que
la ingesta sigue viva.

Si el radar aparece `stale` pero el pipeline está parado, `/sensores` muestra
«INGESTA ZIGBEE DETENIDA» y `/dashboard`/`/panel` avisan de que el sensor puede
estar conectado. En ese caso revisar:

```bash
systemctl status cerraduras-zigbee-ingress cerraduras-zigbee-spool
systemctl status cerraduras-zigbee-ingress-dev cerraduras-zigbee-spool-dev
```

## Cambio de nombres en Zigbee2MQTT

Renombrar (sin re-emparejar) a:

- `almacen-zb-puerta`
- `almacen-zb-presencia`
- `almacen-zb-luz`

El mapa `api/config/zigbee2mqtt-devices.json` ya usa esos topics.

## Cámaras RTSP del piloto

Las dos cámaras de `almacenZigbee` (room `14`) son **RTSP**, no dispositivos
Zigbee: siguen con `kind=CAMERA` y `transport` sin declarar, y solo se asociaron
a `PACK_ZIGBEE` para que la sala las resuelva por pack (F30).

- `cerraduras-cameras-live.service` sirve MJPEG con `CAMERAS_LIVE_ROOM_ID=14`.
- `cerraduras-camera-motion.service` vigila la cámara INTERIOR con
  `CAMERA_MOTION_ROOM_ID=14`.
- go2rtc registra `almacen_14_EXTERIOR` y `almacen_14_INTERIOR`; los antiguos
  `almacen_12_*` de PROTO2 se retiraron al mover las cámaras.
- La grabación se controla por cámara (`meta_json.record_enabled`) y el recorder
  escribe en `data/cameras/14/`.

## Modo de presencia

`almacenZigbee` usa `mixed`:

- puerta cerrada → `radar_door` (entrada segura);
- puerta abierta → `radar_only` (salidas o retornos con la puerta abierta).

`radar_only_shadow` calcula radar-only sin actuar; `radar_only` decide solo con
el radar.

## Modo normal temporal (pruebas de `/dashboard`)

El piloto puede cambiarse a `TIPO_NORMAL` para probar en `/dashboard` el flujo de
estancia/QR/regla de salida con los mismos dispositivos del `PACK_ZIGBEE`. En este
modo la sala deja de aparecer en `/almacen` y no crea visitas ni grabaciones.

```bash
# 1. Pasar la sala a tipo normal y limpiar el override de presencia
mysql ... <<'SQL'
UPDATE rooms
   SET room_type_id = (SELECT id FROM room_types WHERE code = 'TIPO_NORMAL'),
       presence_mode_override = NULL
 WHERE code = 'almacenZigbee';
SQL

# 2. Reset completo del ciclo (cierra estancia/QR, IoT UNKNOWN, luz OFF)
curl -s -X POST http://127.0.0.1:8080/dashboard-api/rooms/reset \
  -H 'Content-Type: application/json' \
  -d '{"room_id":14}'

# 3. El detector de movimiento no aplica fuera del almacén; pararlo mientras dure la prueba
systemctl stop cerraduras-camera-motion
```

`provision-zigbee-almacen.php` detecta este estado: el `--dry-run` informa y no
escribe; `--apply` exige restaurar `ALMACEN_BEBIDAS` antes de continuar.

Rollback:

```bash
mysql ... <<'SQL'
UPDATE rooms
   SET room_type_id = (SELECT id FROM room_types WHERE code = 'ALMACEN_BEBIDAS'),
       presence_mode_override = 'mixed'
 WHERE code = 'almacenZigbee';
SQL
curl -s -X POST http://127.0.0.1:8080/dashboard-api/rooms/reset \
  -H 'Content-Type: application/json' -d '{"room_id":14}'
systemctl start cerraduras-camera-motion
```

## Estado de conectividad en `/dashboard` (F92)

El panel decide la liveness por transporte, no por `kind`:

- Zigbee usa `availability` de Zigbee2MQTT si está fresca; si no, el estado de
  integración (`operational`/`degraded`) y el último push.
- Las cámaras usan una sonda RTSP bajo demanda (ffprobe con fallback TCP) al
  cargar el panel o pulsar **Comprobar dispositivos**. No hay polling.
- Zigbee y cámaras nunca llaman a la API de Tuya.

Para detección real de `offline` en Zigbee, activar en Zigbee2MQTT:

```yaml
availability:
  enabled: true
  active: { timeout: 30 }
  passive: { timeout: 1500 }
```

- `active` aplica a routers/alimentados (la luz). `passive` aplica a batería
  (la puerta): un dispositivo silencioso puede tardar en marcar `offline`; es el
  límite físico de un end-device dormido.
- Los mensajes `<topic>/availability` solo actualizan conectividad; no cambian
  presencia, puerta, visitas ni grabaciones.

### F185 — Availability activada en todas las antenas

- **Estado (2026-11-30)**: `availability.enabled: true` en `dev`
  (`/opt/cerraduras-zigbee-dev`), `dev2` (`/opt/cerraduras-zigbee-dev2`) y
  `prod` (`/opt/cerraduras-zigbee`, hotel). `active.timeout=30` y
  `passive.timeout=1500` (minutos, como en el esquema de Zigbee2MQTT).
- **Payload**: Zigbee2MQTT 2.x publica `{"state":"online"}`. El mapper
  (`ZigbeeMqttMessageMapper`) acepta tanto ese JSON como el texto plano
  `online`/`offline`; cualquier otro valor se descarta como
  `invalid_availability` y **no** toca la conectividad.
- **Efecto**: `presence_events` no cambia; `devices.online_state` /
  `devices.online_probed_at` se actualizan con cada mensaje y el panel de
  habitaciones (F183) puede mostrar rojo solo con `offline` fresca.
- **Verificado** en `dev2`: `zigbee2mqtt/radar-doble-1/availability` y
  `radar-doble-2/availability` llegan al ingress y al spool; el spool los
  procesa como `availability`, no como evento de dominio.
- **Pendiente**: el coordinador del hotel (Dongle-M `192.168.1.7`) está mudo
  desde el 2026-11-29 13:31 local: Zigbee2MQTT reinicia en bucle con
  `HOST_FATAL_ERROR` / `RESET_SOFTWARE` y el NCP no responde a ASH. Sin
  coordinador no hay mensajes de availability en producción hasta recuperarlo.

## Diagnóstico de la luz (`ZBMINIL2`)

Un fallo de entrega (`Delivery failed for '<nwk>'`) no se resuelve reemparejando.
Antes de cortar la alimentación, exporta la evidencia persistida de las órdenes:

```bash
curl -s 'http://127.0.0.1:8080/dashboard-api/sensores/v2/switch/diagnostics?room_id=14&window_minutes=120'
```

Procedimiento completo, interpretación de veredictos y recogida de logs:
[`diagnostico-luz-zigbee.md`](diagnostico-luz-zigbee.md).
Los logs de Zigbee2MQTT están en CET (UTC+1); la API y la BD en UTC.

## Rollback

- Corte de Zigbee: parar el proyecto nuevo en el hotel, arrancar el antiguo en
  `oficina` (`docker compose up -d`) y reactivar el túnel antiguo en el VPS
  (`systemctl enable --now cerraduras-zigbee-tunnel.service`). Después reiniciar
  `cerraduras-zigbee-ingress`.
- Poner los flags a `false` y ejecutar `bash stop-all.sh`.
- Para desactivar un dispositivo, retirar su entrada del mapa y reiniciar ingress/spool.
- No se borran el spool ni la auditoría.
- **No hay rollback a Tuya** (F122). El rollback es restaurar el backup Zigbee y
  volver a la versión anterior del código. `almacenZigbee` no tiene equivalente Tuya.

## F125.1.2 — Perfil MQTT por dispositivo (DEV vs producción)

Hay dos brokers locales en el VPS:

| Puerto | Origen | Uso |
|---|---|---|
| `127.0.0.1:1884` | túnel de producción | `almacen-zb-puerta`, `almacen-zb-presencia`, `almacen-zb-luz` |
| `127.0.0.1:1886` | túnel de oficina/dev | `dev-zb-presencia` (DEVELOPMENTROOM) |

La API usa el `.env` (1884) por defecto. Un dispositivo puede declarar
`meta.mqtt_profile` para usar otro perfil. El fichero
`api/config/zigbee-mqtt-profiles.json` no contiene contraseñas, solo puerto,
usuario y ruta al fichero de credenciales:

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

- `devices.meta_json.mqtt_profile` ausente o `default` → `.env` (producción).
- `dev` → perfil dev (1886), sin tocar `.env` ni el control de producción.
- Un perfil desconocido o inválido impide publicar (fallo cerrado).

Diagnóstico y asignación:

```bash
php api/bin/zigbee-mqtt-profile.php --device=1339 --json
php api/bin/zigbee-mqtt-profile.php --device=1339 --set-profile=dev --dry-run
php api/bin/zigbee-mqtt-profile.php --device=1339 --set-profile=dev --apply --confirm
php api/bin/zigbee-mqtt-profile.php --device=1339 --clear --apply --confirm
```

El script guarda un backup del `meta_json` anterior en `api/run/` y nunca
imprime la contraseña. Los dispositivos de producción no se tocan y siguen
resolviendo al perfil `default` (1884).

## F125.2 — Reconexión del spool tras un hueco

`zigbee-spool-worker.php --watch` comprueba `PdoFactory::ping()` en cada vuelta.
Si MySQL cerró la conexión inactiva (`wait_timeout`), reconecta y recrea el
pipeline antes de procesar. Además, un `2006/2013` durante el procesamiento se
trata como error transitorio: el mensaje se devuelve a `incoming` sin consumir
intentos ni ir a cuarentena. Un radar apagado horas ya no deja el panel en
`SIN DATOS` al volver.

## F125.4 — Rendimiento del spool, retención y confirmación directa

### Por qué el spool se atrasaba

`ZigbeeSpoolQueue::counts()` hacía `glob()` sobre `processed` en **cada**
mensaje y `writeStatus()` se ejecutaba después de cada uno. Con cientos de
miles de ficheros en `processed`, el worker no podía seguir el ritmo del
ingress: el retraso crecía y los eventos del radar llegaban a la BD minutos
tarde.

Ahora:

- `lightCounts()` cuenta solo `incoming`, `processing` y `quarantine` (dirs
  pequeños), con caché corta.
- `counts.processed` se mantiene con un contador persistido (`processed_total`)
  y no con un `glob`.
- El estado se escribe como máximo una vez por segundo (o al terminar cada
  lote).
- `processed` y `quarantine` se purgan por antigüedad.

Variables:

```dotenv
ZIGBEE_SPOOL_PROCESSED_RETENTION_DAYS=2
ZIGBEE_SPOOL_QUARANTINE_RETENTION_DAYS=14
```

Purga manual (dry-run por defecto; `--apply` borra):

```bash
cd /root/cerraduras/api
php bin/zigbee-spool-prune.php
php bin/zigbee-spool-prune.php --apply
php bin/zigbee-spool-prune.php --dir=run/zigbee-spool-dev --processed-days=2 --apply
```

Nunca toca `incoming` ni `processing`.

### Confirmación directa del radar

`ZigbeeRadarCalibrationService::apply()` y `resetToBaseline()` confirman la
orden suscribiéndose al topic de estado del radar (`readDirect`), sin esperar a
que el spool la persista. Si el broker no responde, se cae al read-back por BD.

```dotenv
RADAR_DIRECT_CONFIRM_ENABLED=true
RADAR_DIRECT_CONFIRM_TIMEOUT_SECONDS=6
```

### Panel estable

Si el último push trae un valor imposible (`maximum_range=-334889.04`), pero
hay una lectura válida dentro de la ventana de frescura, el estado usa la
válida y deja el inválido como aviso secundario (`reported_invalid`). Sin
lectura válida reciente se mantiene `invalid_reported` de forma estable; no se
alterna con `converging`.

## Canal DEV de oficina (aislado)

El banco de oficina usa su propia antena y su propio broker, con mapa y spool
separados. Nunca comparte el feed de producción (1884):

| Pieza | Valor |
|---|---|
| Coordinador | `tcp://172.16.51.251:6638` |
| Zigbee2MQTT | contenedor `zigbee-dev-zigbee2mqtt-1` (oficina) |
| Broker / túnel | `127.0.0.1:1886` (túnel SSH `cerraduras-zigbee-tunnel-dev`) |
| Mapa | `/etc/cerraduras/zigbee-dev-map.json` |
| Spool | `run/zigbee-spool-dev` |
| Unidades | `cerraduras-zigbee-ingress-dev`, `cerraduras-zigbee-spool-dev` |

Dispositivos: `dev-zb-presencia` (ZY-M100-S_2, IEEE `0xa4c138718a950dcf`) y
`dev-zb-puerta` (SNZB-04P, IEEE `0x983268fffe99107b`), ambos en el pack
`DEVELOPMENT` de la sala `DEVELOPMENTROOM` (201).

## Antena2 desarrollo (`oficina-2`)

Segundo coordinador del banco de oficina. Comparte servidor (`oficina`) pero
tiene broker, mapa y spool propios; nunca toca el feed de `oficina-1`.

| Pieza | Valor |
|---|---|
| Coordinador | SONOFF Dongle-M `172.16.51.244` (`Dongle-M-2.local`) |
| Zigbee2MQTT | contenedor `zigbee-dev2-zigbee2mqtt-1` (proyecto `zigbee-dev2`, oficina) |
| UI | `127.0.0.1:8086` en `oficina` |
| Broker / túnel | `127.0.0.1:1887` (túnel SSH `cerraduras-zigbee-tunnel-dev2`) |
| Mapa | `/etc/cerraduras/zigbee-oficina-2-map.json` |
| Spool | `run/zigbee-spool-dev2` |
| Unidades | `cerraduras-zigbee-ingress@dev2`, `cerraduras-zigbee-spool@dev2` |
| Perfil MQTT | `dev2` (`config/zigbee-mqtt-profiles.json`) |

La red Zigbee es independiente (canal 25, PAN y `network_key` propios) para no
interferir con `oficina-1` (canal 11). El alta es idempotente:

```bash
cd /root/cerraduras/api
php bin/zigbee-antenna-seed.php --apply
php bin/zigbee-antenna-sync.php --check
```

Para dispositivos de esta antena, `devices.meta_json.mqtt_profile` debe ser
`dev2`; de lo contrario sus órdenes MQTT fallan cerradas con
`unknown_mqtt_profile`.

### Conversores de evidencia por modelo (F142)

Cada familia de radar tiene su conversor externo en
`docs/zigbee2mqtt/external_converters/`:

| Modelo | Conversor | Marcadores |
|---|---|---|
| ZY-M100-S_2 (`_TZE204_qasjif9e`) | `zy-m100-distance-evidence.js` | `f107_*` |
| WZ-M100 (`_TZE204_laokfqwu`) | `wz-m100-evidence.js` | `f107_*` (idénticos) |

Instalación en el banco de oficina:

```bash
scp docs/zigbee2mqtt/external_converters/wz-m100-evidence.js oficina:/tmp/
ssh oficina 'sudo install -o oficina -g oficina -m0644 /tmp/wz-m100-evidence.js \
  /opt/cerraduras-zigbee-dev/data/zigbee2mqtt/external_converters/wz-m100-evidence.js;
  docker restart zigbee-dev-zigbee2mqtt-1'
```

El backend identifica el modelo por su identidad Zigbee; los conversores solo
aportan la evidencia DP1/DP9. Detalle del flujo: `docs/ops-radar-modelos.md`.

### Emparejar un dispositivo en DEV

1. Abrir el emparejamiento (máximo 254 s por petición):
   ```bash
   ssh oficina 'PW=$(docker exec zigbee-dev-zigbee2mqtt-1 sh -c "grep -m1 password /app/data/configuration.yaml" | sed "s/.*password: *//");
     docker exec zigbee-dev-mosquitto-1 mosquitto_pub -h localhost -u zigbee2mqtt-dev -P "$PW" \
       -t zigbee2mqtt/bridge/request/permit_join -m "{\"value\":true,\"time\":240}"'
   ```
2. Pulsar el botón del dispositivo (5 s) mientras la ventana está abierta.
3. Renombrar a `dev-zb-<algo>` y cerrar el emparejamiento con `{"value":false,"time":0}`.
4. Dar de alta el dispositivo y el mapa:
   ```bash
   php bin/provision-dev-door.php            # dry-run
   php bin/provision-dev-door.php --apply
   sudo systemctl restart cerraduras-zigbee-ingress-dev cerraduras-zigbee-spool-dev
   ```
5. La polaridad de la puerta **no se supone**: se detecta con el flujo F95
   (`v2/door/polarity`) con la puerta cerrada.

### Provisionar sensores de apertura por pack (HOTEL1/HOTEL2/HOTEL3/HOTEL4)

`bin/provision-door.php` da de alta o mueve un sensor de puerta (`contact` →
`PROXIMITY`) en el pack de una sala, sin crear packs/salas ni reiniciar
servicios. Dry-run por defecto.

```bash
cd /root/cerraduras/api

# 1. Ver qué hay emparejado en la antena de oficina y si ya está dado de alta
php bin/provision-door.php --list

# 2. Abrir la ventana de emparejamiento (0–254 s)
php bin/provision-door.php --permit-join=240
#    pulsar el botón del sensor (5 s) y esperar a que Z2M lo entreviste
php bin/provision-door.php --list          # aparece como 0x... sin alta

# 3. Renombrarlo en Z2M para que el topic sea legible
node bin/zigbee-ingress/publish-request.js device/rename \
  '{"from":"0x00124b0024c1a2b3","to":"hotel2-zb-puerta"}'
```

El rename solo funciona cuando Z2M ya terminó la entrevista. Si responde
`Device '0x…' does not exist`, espera unos segundos y reintenta; si responde
`friendly_name '…' is already in use`, el renombrado ya estaba hecho.

```bash
# 4. Alta en el sistema (pack de la sala) y en el mapa
php bin/provision-door.php --room=HOTEL2 --ieee=0x00124b0024c1a2b3
php bin/provision-door.php --room=HOTEL2 --ieee=0x00124b0024c1a2b3 --apply

# 5. Mover un sensor ya existente a otro pack (conserva topic y polaridad)
php bin/provision-door.php --room=HOTEL1 --ieee=0x983268fffe99107b --move --apply

# 6. Radar de presencia (misma antena): --move y --friendly renombran y limpian
php bin/radar-provision.php --room=HOTEL3 --ieee=0xa4c138a8ac9af583 \
  --friendly=hotel3-zb-presencia --mqtt-profile=dev --apply
php bin/radar-provision.php --room=HOTEL1 --ieee=0xa4c1388a2b7269af \
  --friendly=hotel1-zb-presencia --move --apply

# 7. Interruptor de luz Zigbee del pack (F148)
php bin/provision-switch.php --room=HOTEL4 --ieee=0x… \
  --friendly=hotel4-zb-luz --model=ZBMINIL2 --mqtt-profile=dev --apply

sudo systemctl restart cerraduras-zigbee-ingress-dev cerraduras-zigbee-spool-dev
```

`provision-switch.php` usa el mismo mapa v2 (`state` → `SWITCH`) y fija
`devices.antenna_id` con la única antena habilitada del perfil (o `--antenna`).
No crea packs/salas ni reinicia servicios; admite `--move` y es dry-run por
defecto.

Guardas: el IEEE no puede estar en dos packs (`--move` lo reasigna), un pack
solo admite un `PROXIMITY`, el dry-run no escribe y la polaridad se detecta
después con F95. El nombre amigable se conserva si el dispositivo ya lo tenía,
así mover un sensor no cambia el topic ni obliga a renombrar en Z2M.

### Radar de sustitución en banco (F147.1)

Un radar nuevo se puede dejar **dado de alta y vinculado a su antena** antes de
instalarlo, conviviendo con el radar actual del pack:

```bash
php bin/radar-provision.php --room=PROTO2 --ieee=0x… \
  --friendly=proto2-zb-presencia-2 --mqtt-profile=dev \
  --antenna=oficina-1 --allow-multiple --staging --apply
php bin/zigbee-pack-status.php --pack=PACK_ZIGBEE --probe
sudo systemctl restart cerraduras-zigbee-ingress-dev cerraduras-zigbee-spool-dev
```

- `--allow-multiple`: segundo `PRESENCE` en el pack (coexistencia temporal).
- `--antenna`: escribe `devices.antenna_id`; avisa si el pack está en otra antena.
- `--staging`: el dispositivo queda **en banco**. Sus tramas se descartan con
  `staging_device` y no tocan sesión, luz, visitas ni ocupaciones. No escribe
  `presence_events`.
- `--activate`: retira el modo banco cuando se instala sin transferir el pack.

Al **adoptar el dispositivo en la antena destino** (cambio de antena del pack),
el modo banco se retira automáticamente y el radar pasa a gobernar la ocupación.
Hasta entonces, Radar Studio y `/sensores` siguen mostrando el radar antiguo
(el primer `PRESENCE` del pack por `id`).

Procedimiento de sustitución:

1. Día 1: emparejar en la antena de banco y dar de alta con `--staging`.
2. Día 2: instalar el radar en la sala y cambiar el pack a su antena definitiva
   (panel → `📡 Antena` o `zigbee-pack-transfer.php`). El dispositivo se adopta,
   se renombra, se mueve al mapa de la antena y pierde `staging`.
3. Verificar presencia, distancia y luz; después retirar el radar antiguo del
   pack (`device/remove` en Z2M + borrar su fila y su entrada de mapa).



## Servidores y antenas Zigbee (F147)

### Alta y estado

```bash
cd /root/cerraduras/api
php bin/zigbee-antenna-seed.php --apply       # idempotente: 2 servidores + 2 antenas
php bin/zigbee-antenna-sync.php --check       # perfiles y config aplicada
php bin/zigbee-pack-status.php --all          # BD ↔ mapas
php bin/zigbee-pack-status.php --all --probe  # + broker
```

En el panel: **Sistema → Servidores Zigbee** y **Sistema → Antenas Zigbee**.
La contraseña MQTT solo se escribe; la API no la devuelve.

### Cambiar un pack de antena (F150)

**Requisitos**: la antena destino tiene que estar **conectada**. El panel solo
deja elegir antenas online; si aparece «Sin broker», «Z2M apagado» o «Ingesta
parada» hay que arreglarlo antes (ver más abajo). Se comprueba con
`bridge/state` de Zigbee2MQTT, no con un mensaje retenido de `bridge/info`.

1. Panel → **Packs** → `📡 Antena`.
2. Elegir la antena destino (las desconectadas salen deshabilitadas con el motivo).
3. Pulsar **Continuar**. El aviso indica que **todos** los dispositivos Zigbee
   del pack deben estar en modo emparejamiento y cerca de la antena destino, con
   instrucciones por tipo (puerta, radar, luz).
4. Marcar la casilla **«Todos los dispositivos están en modo emparejamiento»**.
   El botón no se habilita sin ella. La API también lo exige
   (`409 pairing_not_confirmed`).
5. **Abrir emparejamiento y vincular**.
6. Seguir el progreso: pasos (`Abriendo emparejamiento` → `Esperando
   dispositivos` → `Vinculando` → `Verificando` → `Limpiando antena anterior` →
   `Cerrando ventana` → `Terminado`), cuenta atrás de la ventana, fase de cada
   dispositivo y registro de eventos.
7. Al terminar: banner verde (COMPLETED) o ámbar (PARCIAL) con dispositivos
   vinculados, verificados, fallos, estado de la ventana y retirada del origen.
   `Copiar informe` deja el detalle completo en el portapapeles.

**Motor**: `cerraduras-worker@zigbee-transfers` ejecuta
`bin/zigbee-transfer-worker.php` cada 2 s. La transferencia avanza **aunque el
panel esté cerrado**; el modal retoma la transferencia activa al reabrirse.

**Qué hace por dispositivo**

| Paso | Qué ocurre |
|------|------------|
| Detectar | Aparece en `bridge/devices` o en `bridge/event` (`device_joined`) |
| Entrevista | Espera a `interview_completed`; si no, avisa «entrevista en curso» |
| Renombrar | `device/rename` al nombre amigable del pack en la antena destino |
| Adoptar | Mapa destino en lote + `devices.antenna_id` + perfil MQTT + sin `staging` |
| Verificar | Entrevista correcta o `last_seen_at` posterior a la adopción (máx. 60 s) |
| Limpiar origen | `device/remove` **forzado** en el Z2M anterior + borrar su mapa |

- Un dispositivo ajeno que se una durante la ventana **no se adopta**: se
  registra «dispositivo ajeno» en el log.
- Si la antena de origen está **desconectada**, la limpieza queda en
  `AWAITING_SOURCE` y **no bloquea el cierre**: el pack puede quedar
  `COMPLETED` con ese aviso. El worker reintenta sin tope y la retirada se
  completa sola cuando el origen vuelve a estar `online` (ver F153.6 más
  abajo). No se marca como «origen limpio».
- Si algo no aparece, el pack queda **PARCIAL** y «Reintentar los que faltan»
  abre una ventana nueva solo para los pendientes.

**Por SSH** (mismo motor; `--wait` avanza el motor él mismo):

```bash
php bin/zigbee-pack-transfer.php --pack=HOTEL1 --to=hotel-1
php bin/zigbee-pack-transfer.php --pack=HOTEL1 --to=hotel-1 --apply --wait=240
php bin/zigbee-pack-transfer.php --status=12
php bin/zigbee-pack-transfer.php --retry=12
```

**Diagnóstico rápido**

```bash
systemctl status cerraduras-worker@zigbee-transfers
tail -f api/logs/zigbee-transfers.log
bash api/bin/verify-f150.sh
cat api/run/zigbee-bridge-status-dev.json       # bridge/state real de Z2M dev
cat api/run/zigbee-bridge-events-dev.jsonl      # uniones y entrevistas
```

### Conectividad de antenas (F150.1)

Cada ingesta escribe su fichero de estado **cada 15 s** aunque no llegue ningún
mensaje (`ZIGBEE_INGRESS_HEARTBEAT_SECONDS`). Ese volcado es `heartbeat_at`.

- **Antena vacía**: sin dispositivos no hay tráfico, pero el latido mantiene el
  estado fresco. Sigue `ONLINE`. Es el caso de `oficina-2`.
- **Proceso colgado**: el latido deja de avanzar; a los 45 s
  (`ZIGBEE_ANTENNA_HEARTBEAT_STALE_SECONDS`, 3 latidos) pasa a `ingress_stale`.
- **Broker caído**: `connected:false` → `broker_unreachable`.
- **Z2M apagado**: `bridge/state = offline` → `z2m_offline`.
- **Ingestas antiguas sin latido**: se usa el umbral anterior de 180 s
  (`ZIGBEE_ANTENNA_STALE_SECONDS`) para no marcar todo como caído a medio
  despliegue.

`traffic_age_seconds` es solo informativo: indica cuánto hace del último mensaje
real y **no** decide la salud. Un radar dormido o una antena sin dispositivos
pueden acumular horas sin tráfico estando perfectamente sanos.

- **Antena OFFLINE aunque Z2M esté vivo**: revisar `cerraduras-zigbee-ingress*`
  y `bridge/state`. `bridge/info` es retenido y no demuestra que Z2M esté up.
- **`antenna_offline` al iniciar**: el servidor revalida la conectividad; no se
  puede forzar desde la API.
- **La ventana no se cierra**: el motor reintenta y, tras 5 intentos, deja que
  Z2M la cierre sola (`window_close_expired`).

### Antenas nuevas

1. Crear la antena en el panel con su servidor, perfil, broker y credenciales.
2. Pulsar **Aplicar**: escribe `/etc/cerraduras/antennas/<perfil>.env`, el
   registro runtime y arranca `cerraduras-zigbee-ingress@<perfil>` /
   `cerraduras-zigbee-spool@<perfil>`.
3. En el servidor remoto, añadir el Z2M/Mosquitto y el túnel al puerto local que
   use la antena (mismo patrón que 1884/1886).
4. Comprobar con **Probar** y `zigbee-pack-status --probe`.

### Diagnóstico

- `config_pending` en la antena = aún no se aplicó el runtime/plantilla.
- `probe_state=unreachable` = broker o túnel caído; revisar el túnel y el puerto.
- Un pack `PARTIAL` no se oculta: la columna Antena muestra el reparto y el
  reintento solo espera a los que faltan.
- El mapa vacío de una antena nueva es normal; el spool descarta `unknown_topic`
  hasta que se adopta el primer dispositivo.


### Conversor WZ-M100 en el hotel (F147)

El servidor del hotel debe cargar el conversor de evidencia del WZ-M100 antes de
emparejar los radares de los packs. Es aditivo: no toca el conversor del ZY.

```bash
cd /root/cerraduras
cat docs/zigbee2mqtt/external_converters/wz-m100-evidence.js | \
  ssh -i /root/.ssh/id_ed25519_cerraduras -p 2222 lock@127.0.0.1 \
  'docker exec -i zigbee-local-zigbee2mqtt-1 sh -c "cat > /app/data/external_converters/wz-m100-evidence.js"'
ssh -i /root/.ssh/id_ed25519_cerraduras -p 2222 lock@127.0.0.1 \
  'docker restart zigbee-local-zigbee2mqtt-1'
ssh -i /root/.ssh/id_ed25519_cerraduras -p 2222 lock@127.0.0.1 \
  'docker logs --tail 80 zigbee-local-zigbee2mqtt-1 2>&1 | grep "Loaded external converter"'
```

Debe aparecer `Loaded external converter 'wz-m100-evidence.js'.` y
`Loaded external converter 'zy-m100-distance-evidence.js'.` Tras el reinicio,
`health/deep` debe seguir con `prod: ok` y los dispositivos de PROTO2 intactos.

## Comprobar que un dispositivo sigue realmente en su antena (F153)

`bridge/devices` es la verdad de lo que la antena tiene ahora; la base de datos
es lo que el sistema cree. Cuando no coinciden, el panel miente.

```bash
# Caché (la refresca el worker de transferencias cada 60 s)
php api/bin/zigbee-consistency.php

# Lectura en vivo del broker
php api/bin/zigbee-consistency.php --probe

# Una antena y en JSON
php api/bin/zigbee-consistency.php --antenna=oficina-2 --probe --json

# Estado por pack (incluye coherencia por dispositivo)
php api/bin/zigbee-pack-status.php --all --probe
```

Estados: `OK`, `MISSING_IN_ANTENNA` (la BD lo asigna y la antena no lo lista),
`LEFT_NETWORK` (hay `device_leave` posterior a su última actividad),
`INTERVIEW_INCOMPLETE`, `UNSUPPORTED`, `SILENT` (presente pero sin actividad),
`EXTRA_IN_ANTENNA` (la antena lo tiene y la BD no lo asigna) y `UNKNOWN` (no se
pudo leer la antena: no se declara nada).

Salida 0 = todo coherente; 3 = hay incoherencias. También está en
`GET /api/v1/zigbee/antennas/consistency` y en `health/deep`
(`checks.zigbee.consistency`).

### Cambio de antena: qué significa cada estado

- `COMPLETED`: todos los dispositivos están en la antena destino y han enviado
  datos reales después de adoptarlos.
- `PENDING_VERIFICATION`: están vinculados pero falta dato real (en `PROXIMITY`
  hay que abrir y cerrar). Se reverifica a los 20/60/180 s; si no llega, el pack
  queda `PARTIAL`.
- `DEGRADED`: alguno salió de la red después de vincularlo (`device_leave` o ya
  no está en `bridge/devices`). El pack queda `PARTIAL`: hay que reiniciar y
  volver a emparejar el dispositivo.
- Limpieza de origen `UNCONFIRMED`: la antena anterior no confirma la retirada;
  se reintenta sola y no cuenta como limpio.
- Limpieza de origen `AWAITING_SOURCE` (F153.6): la antena anterior estaba
  desconectada. No cuenta como limpio ni como fallo; se reintenta sin tope y
  no impide que el pack cierre `COMPLETED`.

Si el mismo pack cambia de antena dos veces en menos de 5 minutos, la API
responde `409 recent_transfer` y el panel pide confirmación explícita.

### Origen desconectado durante el cambio (F153.6)

Antes de tocar la antena de origen, el motor pregunta a
`ZigbeeAntennaConnectivity` si está `online`. Con el origen desconectado:

- **No se intenta** el `device/remove`: no hay a quién pedírselo.
- La fila del dispositivo queda en `source_cleanup_state = AWAITING_SOURCE`.
  Ese estado **no cuenta como intento** (`source_cleanup_attempts` no sube) y
  **no bloquea** el cierre: la transferencia puede terminar `COMPLETED`.
- El dispositivo se retira ya del **mapa local** del origen para que su spool
  no siga atribuyéndole tráfico de una red a la que ya no pertenece.
- `pendingSourceCleanup()` devuelve esas filas **sin tope** mientras el origen
  siga caído. En cuanto la antena vuelve a estar `online`, la siguiente pasada
  del worker hace la retirada normal (remove + relectura) y pasa a `DONE`.

Qué ve el panel: «origen desconectado · retirada pendiente» en la fila del
dispositivo y un recuento `source_cleanup.awaiting_source` en el resumen y en
«Copiar informe». Un `PARTIAL` por dispositivos no vistos sigue siendo
`PARTIAL`: eso es otro problema (no entraron en la antena destino).

Si tras reconectar el origen la retirada no avanza, revisar
`systemctl status cerraduras-worker@zigbee-transfers` y
`conectividad`/`probe_state` de la antena de origen.

### Limpieza de la antena anterior (F153.1)

La retirada se da por buena cuando la antena de origen **ya no lista** el IEEE,
aunque Zigbee2MQTT no devuelva la confirmación del `device:remove` (pasa a
menudo). Solo se queda en `UNCONFIRMED` si el dispositivo sigue apareciendo en la
antena anterior o si no se puede releer.

Los reintentos tienen tope (5) y solo se registra un evento cuando el estado
cambia, así el registro no se llena de avisos repetidos. Agotado el tope el
estado es `FAILED`, visible en el panel.

## F204 — Vigilancia y recuperación automática del hotel

- Guía operativa: [`ops/hotel-zigbee/README.md`](../ops/hotel-zigbee/README.md).
- El watchdog (`cerraduras-zigbee-watchdog.service`, en
  `/opt/cerraduras-zigbee-watchdog/`) vigila cada 15 s el contenedor
  `zigbee-local-zigbee2mqtt-1`, el estado retenido `bridge/state` en el broker
  local y el TCP del Dongle-M (`ZIGBEE_ADAPTER_HOST:6638`). Estado en
  `/var/lib/cerraduras-zigbee-watchdog/state.json`.
- Escalera tras `--grace` (60 s) sin pipeline sano (`bridge/state=offline` o
  contenedor caído): `restart_container` (máx. 2/hora) con espera de 90 s; si
  detecta bucle de reinicios (2 en 120 s), `docker stop` + pausa de 60 s +
  `docker start`; después `reboot_mg24` (máx. 2/hora) con 120 s; `reboot_all`
  (máx. 1 cada 30 min) con 240 s; y, agotado, `needs_physical` con cooldown
  corto (300 s) tras el cual se reintenta `reboot_all` si la cuota lo permite.
  La recuperación exige `online` sostenido 120 s y los intentos caducan por
  tiempo (1 h), sin borrarse al recuperar.
- `bridge/state=unknown` (no se pudo leer el broker) es solo diagnóstico: no
  escala al Dongle. Si el broker está caído o el TCP no responde no actúa; tras
  5 min de `unknown` con Z2M corriendo, broker vivo y TCP correcto permite un
  único `docker restart` y luego solo monitoriza.
- Contraseña del panel Dongle-M en `/etc/cerraduras/dongle-m.pass` (0600);
  `dongle_ctrl.py info|reboot mg24|esp32|all` (alias `DEVICE`).
- El estado `bridge/state` también se expone en `health/deep`
  (`checks.zigbee.bridge_state`, `bridge_state_at`, `z2m_online`) y degrada si
  Z2M está `offline` (`STATE_Z2M_OFFLINE`).
- Ante `needs_physical`: corte de alimentación del Dongle-M, comprobar panel
  web `192.168.1.7` (coordinador MG24) y no reemparejar.
- Sin polling de sensores, sin Tuya y sin tocar la configuración de Z2M/red.
