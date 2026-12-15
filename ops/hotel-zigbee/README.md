# Vigilancia y recuperación automática del Zigbee del hotel (F204)

## Qué vigila

Demonio `zigbee-watchdog` (systemd) que cada 15 s observa en el nodo
`cerraduras` (hotel):

- Contenedor `zigbee-local-zigbee2mqtt-1`: `Running`, `Status`, `StartedAt`,
  `RestartCount`, `Health`.
- Estado retenido `zigbee2mqtt/bridge/state` en Mosquitto local
  (`zigbee-local-mosquitto-1`), leyendo credenciales de
  `/opt/cerraduras-zigbee/.env`. Si no puede leer el broker, el estado es
  `unknown` con su motivo (`broker_down`, `sub_error`, `timeout`, `parse_error`)
  y se trata aparte (ver más abajo).
- TCP al adaptador Dongle-M (`ZIGBEE_ADAPTER_HOST:ZIGBEE_ADAPTER_PORT`, def.
  `192.168.1.7:6638`).

No hace polling de sensores, no toca Z2M, no reempareja nada y **no llama a
Tuya**.

## Escalera de recuperación

Si el pipeline no está sano (bridge `offline` o contenedor no `Running`)
durante `--grace` (def. 60 s):

1. `restart_container`: `docker restart` del contenedor Z2M (máx. 2/hora).
   Si detecta bucle de reinicios (2 reinicios en 120 s o `StartedAt` cambiando
   dos veces) hace `docker stop`, espera `--loop-pause` (60 s) y `docker start`.
   Después espera **90 s** de estabilización.
2. `reboot_mg24`: reinicio del NCP MG24 vía panel del Dongle-M (máx. 2/hora).
   Después espera **120 s**.
3. `reboot_all`: reinicio completo del Dongle-M (máx. 1 cada 30 min).
   Después espera **240 s** (el Dongle tardó ~2 min en el incidente real).
4. `needs_physical`: espera corta de `--long-cooldown` (def. 300 s), registra
   motivo y pasa a reintentar `reboot_all` cuando la cuota lo permite. No
   martillea el Dongle.

Los tiempos de estabilización tienen flags propios (`--restart-stabilization`,
`--mg24-stabilization`, `--reboot-all-stabilization`) y la espera mínima entre
acciones es `--min-action-interval` (def. 30 s).

### Bridge `unknown` (diagnóstico, sin escalar al Dongle)

Un `unknown` significa que no se pudo leer el broker, **no** que Zigbee2MQTT haya
caído. Por eso no aplica la escalera anterior:

- No escala a `reboot_mg24` ni `reboot_all` jamás.
- Si el broker está caído (`broker_down`) o el TCP no responde, no actúa.
- Si tras `--unknown-grace` (def. 300 s) el contenedor Z2M sigue corriendo, el
  broker está vivo y el TCP responde, permite **un único** `docker restart` de
  diagnóstico y después solo monitoriza.

### Recuperación

- Se exige `bridge/state = online` sostenido `--online-stable` (def. 120 s)
  para declarar `ok` y reiniciar la etapa. Un parpadeo no borra la etapa.
- Los intentos caducan por tiempo (1 h); no se borran al recuperar, así que la
  cuota por hora se respeta.

## Ficheros y comandos

- Estado JSON atómico (0644): `/var/lib/cerraduras-zigbee-watchdog/state.json`
  (`updated_at`, `state` `ok|recovering|needs_physical`, `bridge_state`,
  `unknown_reason`, `broker_running`, `container`, `adapter_tcp_ok`,
  `attempts`, `last_action`, `last_error`, `stage`, `healthy_since`).
- Logs: `journalctl -u cerraduras-zigbee-watchdog -f`
- Estado: `systemctl status cerraduras-zigbee-watchdog`
- Fichero de estado: `cat /var/lib/cerraduras-zigbee-watchdog/state.json`
- Prueba manual del panel Dongle-M:

```bash
python3 /opt/cerraduras-zigbee-watchdog/dongle_ctrl.py info
python3 /opt/cerraduras-zigbee-watchdog/dongle_ctrl.py reboot mg24
python3 /opt/cerraduras-zigbee-watchdog/dongle_ctrl.py reboot all   # o DEVICE
```

`reboot` devuelve exit 0 si el panel acepta la orden (`error: 0`).

## Instalación / desactivación

```bash
# En el hotel, como root
bash ops/hotel-zigbee/install.sh --dry-run
bash ops/hotel-zigbee/install.sh

# Desactivar
systemctl disable --now cerraduras-zigbee-watchdog
```

El instalador copia scripts y unidad a `/opt/cerraduras-zigbee-watchdog/` y
`/etc/systemd/system/`, crea el directorio de estado, inicializa
`/etc/cerraduras/dongle-m.pass` si falta (0600, nunca la imprime) y habilita el
servicio.

## Contraseña del panel Dongle-M

- Vive en `/etc/cerraduras/dongle-m.pass` (0600 root), 24 caracteres
  alfanuméricos; nunca se imprime.
- Rotarla: entrar en el panel del Dongle-M (http://192.168.1.7), cambiar la
  contraseña, sustituir el contenido del fichero y reiniciar el watchdog.
  Para inicializar desde cero, borrar el fichero y ejecutar `dongle_ctrl.py
  info` (sin `--no-create-password`).

## Ante `needs_physical`

1. Cortar alimentación del Dongle-M (PoE o enchufe) unos 10 s y volver a
   encender.
2. Comprobar el panel web http://192.168.1.7: modo `coordinator`, firmware
   MG24, y que el adaptador responde en `192.168.1.7:6638`.
3. **No reemparejar** ni tocar la configuración de Zigbee2MQTT/red.
4. El watchdog volverá solo a `ok` cuando `bridge/state` publique `online`.

## Incidente 2026-12-09

`zigbee2mqtt/bridge/state` pasó a `offline` el 2026-12-09 13:20:56Z. El NCP
EFR32MG24 del Dongle-M entró en bucle: Z2M conectaba ASH, `EZSP started`,
`RESET_SOFTWARE` / `HOST_FATAL_ERROR` / `ASH_ERROR_TIMEOUTS`, y Docker
reiniciaba Z2M cada ~27 s. Los reinicios por software (`mg24` y `all`) no lo
recuperaron; requiere corte de alimentación física. El broker, el túnel y los
workers del VPS seguían sanos. Este watchdog detecta el bucle, rompe el reinicio
en cascada y deja constancia de `needs_physical`.

## Seguridad

- Sin polling de sensores ni llamadas a Tuya.
- Sin credenciales en logs ni en línea de órdenes del watchdog (la contraseña
  MQTT se pasa a `mosquitto_sub` dentro del contenedor; la del panel solo la lee
  `dongle_ctrl.py`).
- El watchdog no modifica configuración de Z2M ni de red y no reempareja
  dispositivos.
