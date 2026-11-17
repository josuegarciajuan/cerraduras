# F142 — Varios modelos de radar con un único algoritmo

Fecha: 2026-11-17 · Ámbito: Zigbee2MQTT (producción y oficina) · Sin Tuya · Sin pollers

## Qué resuelve

En el sistema conviven radares de presencia con peculiaridades distintas:

| Perfil | Serie | Fabricante Zigbee | Modelo Z2M | Cómo se reconoce |
|---|---|---|---|---|
| `zy-m100` | MCU 1.0.3 | `_TZE204_qasjif9e` | ZY-M100-S_2 | identidad |
| `wz-m100` | MCU 1.0.8 | `_TZE204_laokfqwu` | WZ-M100 | identidad |
| `generic-dp1` | — | — | — | modelo desconocido (solo DP1) |

El **algoritmo de detección es el mismo**. Solo cambian los adaptadores (nombres
de campo, límites, rejilla) y los rasgos del hardware.

## Cómo se usa

### Dar de alta un radar (identificación automática)

```bash
# Oficina (broker DEV, 1886)
php api/bin/radar-provision.php --room=DEVELOPMENTROOM --ieee=0xa4c1388a2b7269af --mqtt-profile=dev --apply

# Producción (broker 1884)
php api/bin/radar-provision.php --room=PROTO2 --ieee=0xa4c138b2a3c49dbe --apply
```

El script:

1. lee la identidad real del `bridge/devices` retenido del broker;
2. la resuelve con `RadarProfileResolver`;
3. crea/actualiza el dispositivo con `meta_json.radar_profile` e `identity`;
4. escribe `radar_model` en el mapa de dispositivos;
5. recuerda reiniciar el ingress y el spool.

Sin `--apply` es dry-run. `--profile=<id>` fuerza un modelo (queda
`resolved_by=explicit` y no se sobrescribe).

### Qué pasa en la primera conexión

`ZigbeeMqttEventProcessor` identifica en la primera trama de presencia:

- **identidad única** → perfil `identified`;
- **varias variantes con la misma identidad** → perfil `provisional` con la más
  conservadora (la que menos confía en la distancia), hasta que la
  caracterización (≥ 20 episodios DP1) decida;
- **modelo desconocido** → `generic-dp1`, estado `unsupported` y aviso.

No bloquea la ingesta. Se guarda en `devices.meta_json.radar_profile` y se
vuelve a evaluar si cambia la identidad Zigbee.

### Añadir un modelo nuevo

1. Añade su entrada a `api/config/radar-models.json` (identidad, `fields`,
   `parameters`, `baseline`, `extras`, `distance`, `cadence_ms`, `quirks`).
2. Si el radar no publica `target_distance`/`presence` con el estado real,
   añade un conversor externo en `docs/zigbee2mqtt/external_converters/` que
   emita `f107_presence_report`/`f107_distance_report` con el formato común
   (ver `wz-m100-evidence.js`).
3. Instálalo en el `external_converters` del Zigbee2MQTT correspondiente y
   reinicia el contenedor.
4. Ejecuta `php api/tests/Unit/RadarModelCatalogTest.php` y
   `node api/tests/Unit/radar-converters-parity.test.js`.

No hace falta tocar el dominio: `RadarModelAgnosticDomainTest` falla si se
introduce una regla por modelo dentro del algoritmo.

## Operación

- **Ajustes**: la API habla nombres del sistema (`radar_sensitivity`); el
  dispositivo recibe los suyos (`sensitivity` en el WZ). La lista de claves
  publicables sale del catálogo (`publish-json.js`).
- **Límites del panel**: `dp_caps` los publica el servidor por modelo. El WZ
  admite sensibilidad 1–9 y retardo 0–10 s; su fading mínimo es 5 s en pasos de
  5; su alcance se ajusta en pasos de 0,1 m.
- **Ajustes propios**: `interval_time` (WZ) se guarda en `settings_extra` y se
  aplica con la base, pero no entra en la huella de configuración.
- **Frescura y tolerancia**: por defecto las del modelo; `RADAR_FRAME_STALE_SECONDS`
  y `RADAR_ZONE_TOLERANCE_M` siguen mandando si están definidas.

## Limitaciones actuales

- La identidad Zigbee **no distingue** hoy los dos ZY-M100 (mismo fabricante y
  `swBuildId`); comparten `zy-m100` (distancia dispersa). La caracterización
  podrá separarlos si se añaden variantes al catálogo.
- El perfil `wz-m100` está `verified: false` hasta la prueba física: la rejilla
  y la cadencia son las que declara Zigbee2MQTT.
- `mcuVersionRequest` (versión real del MCU Tuya) no se consulta todavía: la
  clave de publicación solo admite números y la respuesta no está verificada.
