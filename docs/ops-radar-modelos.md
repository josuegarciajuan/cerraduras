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

## Consistencia DP1/DP9 (F142.1)

**Qué detecta.** Un radar puede declararse `PRESENT` (DP1) mientras la mayoría
de sus DP9 están fuera del alcance configurado. La política lo contrasta y lo
explica; **nunca convierte la presencia en ausencia**.

### Estados

| Estado | Significado |
|---|---|
| `disabled` | el modelo o el modo no tienen la política activa |
| `consistent` | DP1 y DP9 concuerdan (o hubo lectura interior reciente) |
| `insufficient` | menos de 5 muestras o ventana menor de 8 s |
| `unavailable` | radar sin salud fiable o huella de configuración no canónica |
| `contradicted` | DP1 presente y ≥ 80 % de DP9 fuera de alcance |

### Modos

```bash
# Por defecto: observar sin alterar nada.
RADAR_DISTANCE_CONSISTENCY_MODE=shadow

# Apagar por completo (rollback inmediato).
RADAR_DISTANCE_CONSISTENCY_MODE=off

# Aplicar: requiere además la autoridad del radar en enforce y la sala en la
# allowlist de F139.1.
RADAR_DISTANCE_CONSISTENCY_MODE=enforce
F139_RADAR_AUTHORITY_ENABLED=true
F139_RADAR_AUTHORITY_MODE=enforce
F139_RADAR_AUTHORITY_ROOMS=201
```

`enforce` fuera de la allowlist se comporta como `shadow`. Un valor inválido
también cae en `shadow`. `health/deep` →
`checks.radar_authority.distance_consistency` muestra `requested_mode`, `rooms`
y `enforce_rooms`.

### Efecto sobre la ocupación

- **shadow**: `would_signal=UNKNOWN`, la señal real no cambia.
- **enforce**: la señal operativa pasa a `UNKNOWN` (`distance_contradiction`).
  - una sala vacía **no** se ocupa;
  - una sala ocupada **no** se vacía ni apaga la luz.
- **enforce + `authority: absent`** (F142.3, modelos con DP9 fiable y
  frecuente, hoy el WZ-M100): la señal operativa pasa a **`ABSENT`**.
  - exige, además, que la **mediana** de los últimos `median_samples` ecos esté
    fuera de `maximum_range + tolerance`; si no, se queda en `UNKNOWN`
    (`median_guard`) y la habitación no se vacía;
  - el eco bruto se conserva: el banner de Radar Studio sigue diciendo que el
    sensor detecta, pero marca «DETECTA FUERA DE ZONA» en ámbar.

### Autoridad de la distancia (F142.3)

Un modelo puede declarar en su catálogo que su DP9 es fiable y llega con
frecuencia:

```json
"consistency": {
  "enabled": true,
  "authority": "absent",
  "median_samples": 5
}
```

- `authority: "absent"`: una contradicción sostenida convierte la presencia en
  ausencia operativa. Requiere salud `ok`, DP1 presente, ≥ 80 % de ecos fuera,
  sin lectura interior en los últimos `inside_grace_s` y **mediana** de los
  últimos ecos también fuera.
- `authority: "unknown"` (defecto y resto de modelos): la distancia solo
  informa; la señal degrada a `UNKNOWN`.
- `median_samples` (3–9, defecto 5): cuántos ecos entran en la mediana. Un pico
  aislado no cambia la decisión.

Estado actual del catálogo:

| Modelo | `authority` |
|---|---|
| `wz-m100` | `absent` (DP9 cada 1–3 s con objetivo) |
| `zy-m100` | `unknown` (DP9 esporádica) |
| `generic-dp1` | `unknown` |

Rollback de la autoridad sin tocar código: quitar `authority` del bloque
`consistency` del modelo (o ponerlo en `"unknown"`) y reiniciar la API. El
`RADAR_DISTANCE_CONSISTENCY_MODE=shadow` sigue siendo el interruptor global.

### Radar Studio

La tarjeta del buffer añade una línea con:

- estado y modo (`SIN POLÍTICA`, `COHERENTE`, `CONTRADICCIÓN SOSTENIDA`,
  `EVIDENCIA INSUFICIENTE`, `SIN DATOS`);
- `exteriores/total` y porcentaje;
- en shadow: «habría degradado la señal a DESCONOCIDA; todavía no gobierna»;
- en enforce: «la señal operativa es DESCONOCIDA»;
- con autoridad: la mediana, «autoridad: la distancia manda» y, si aplica,
  «la presencia cuenta como AUSENCIA»;
- banner de detección: con el eco fuera de zona, «DETECTA FUERA DE ZONA» en
  ámbar en lugar de «TE DETECTA» en verde.

### Huella de configuración

`config_key` es SHA-256 de 64 caracteres. Un snapshot antiguo con SHA-1 se
migra en la primera trama nueva: se conservan presencia, salud y revisión, se
invalidan solo las DP9 antiguas y se archiva la clave legada en
`diagnostics.legacy_config_key`. Nunca se compara una clave legada con
evidencia nueva.

### Prueba física recomendada (sala 201)

1. Confirmar calibración aplicada y pipeline `ok`, con la puerta **cerrada**.
2. Vacío real 60 s → sin presencia estable.
3. Persona a 2–4 m durante 60 s → `contradicted` con `would_signal=UNKNOWN`.
4. Persona a 0,8–1,2 m → `consistent` y señal `PRESENT`.
5. Entrada, salida y reentrada reales → ocupación correcta.
6. Cortar la ingesta (sin tocar el sensor) → `unavailable`, nunca `ABSENT`.
7. Solo después, activar `enforce` en la sala 201 y repetir 3–5.

### Rollback

```bash
RADAR_DISTANCE_CONSISTENCY_MODE=off
# reiniciar la API según la guía de operación
```

No se borran snapshots ni se toca la BD: el estado es reconstruible y conserva
el diagnóstico.

## Barrera de alcance en habitaciones STANDARD (F142.2)

**Qué resuelve.** El radar **no aplica `maximum_range` en su firmware**: con el
alcance en 1,50 m puede seguir publicando `PRESENT` con DP9 de 2,4–5,1 m. Ese
comportamiento ya estaba documentado para el ZY-M100
(`docs/radar-algoritmo-f139.md` §1.4) y también aparece en el WZ-M100.

Para las salas `STANDARD`, la barrera F130/F133 se evalúa **antes** del motor de
ocupación:

| Evidencia del episodio DP1 | Valor efectivo |
|---|---|
| DP9 nueva y correlacionada, `<= maximum_range` | `PRESENT` |
| DP9 nueva y correlacionada, `> maximum_range` | `ABSENT` operativo |
| Sin DP9 usable en el episodio | `UNVERIFIED` (no acredita, no vacía) |

La evidencia puede llegar en una trama distinta de la del DP1, pero siempre del
mismo episodio, del mismo dispositivo y de la misma `config_key`. El eco bruto se
conserva en la auditoría y en el panel.

### Cómo leerlo en Radar Studio

- **Banner** (señal del sensor): `TE DETECTA · FUERA DE LA ZONA · 3,21 m
  (zona 1,50 m)`. Es cierto: el radar detecta, pero fuera de la zona.
- **Badge operativo**: `FUERA DE ALCANCE` — el eco no cuenta como presencia
  interior; una sala vacía no se ocupa y la luz no se enciende.
- **Buffer**: la línea de consistencia explica si la política solo observa o
  gobierna.

### Configuración de la sala 201

```bash
F139_RADAR_AUTHORITY_ENABLED=true
F139_RADAR_AUTHORITY_ROOMS=201
F139_RADAR_AUTHORITY_MODE=enforce
RADAR_DISTANCE_CONSISTENCY_MODE=enforce
```

La barrera de alcance **no depende** de `RADAR_DISTANCE_CONSISTENCY_MODE`: se
aplica siempre en `STANDARD` porque es el mismo criterio operativo que ya regía
en las salas especiales. La consistencia DP1/DP9 añade la degradación a
`UNKNOWN` cuando la evidencia de episodio no es utilizable.

### Rollback

```bash
RADAR_DISTANCE_CONSISTENCY_MODE=shadow   # deja de gobernar la consistencia
```

La barrera de alcance se desactiva fijando `maximum_range` en el valor real de
la estancia (o retirando el radar de la sala). No hay migración ni Borrado de
datos.


---

## Dos radares por habitación (F181)

Una sala `STANDARD` puede tener dos radares **equivalentes** en su pack.

### Alta

```bash
php api/bin/radar-provision.php --room=HOTEL1 --ieee=0x... --label="Radar 1" --apply
php api/bin/radar-provision.php --room=HOTEL1 --ieee=0x... --label="Radar 2" --apply
```

El límite es dos. Un radar en banco (`--staging`) no cuenta para la ocupación.

### Regla de decisión

- Basta un radar en `PRESENT` para considerar la sala ocupada.
- Hacen falta los **dos** en `ABSENT` fiable para vaciarla.
- Si uno está caído o sin datos, la sala queda en `UNKNOWN`: no se vacía y la
  luz sigue protegida. El panel y `health/deep` muestran cuál falla.

### Calibración (Radar Studio)

En `/sensores` → Radar Studio aparece un selector **Radar** cuando la sala tiene
dos. Cada radar se calibra por separado: el asistente guiado, el perfil, el
autoajuste y la reentrada trabajan sobre el seleccionado, y su estado vive en
`api/run/radar-studio/room-<sala>-dev-<dispositivo>.json`. Cambiar de pestaña no
cancela la calibración del otro.

### Diagnóstico

`/dashboard-api/sensores/v2/radar/live?room_id=N&device_id=M` devuelve `radars[]`
(señal y salud de cada uno) y `fusion` (decisión de la sala). Sin `device_id` se
usa el primero.

### Rollback

```bash
RADAR_MULTI_ENABLED=false
```

### Límites

Solo habitaciones `STANDARD`. Almacén y timbrado siguen con un único radar. Sin
Tuya y sin pollers nuevos.


---

## Radar sin pack: solo antena (F181b)

Para probar un radar en el banco sin asignarlo a ninguna habitación:

```bash
php api/bin/radar-provision.php --no-pack --ieee=0x... \
  --antenna=oficina-2 --label=radar-doble-1 --dry-run
```

- `--no-pack` exige `--antenna` y `--label`.
- `devices.pack_id` queda `NULL`: el radar no gobierna ninguna sala.
- El modo banco (`meta.staging=true`) es obligatorio; `--activate` solo lo
  retira a mano.
- El perfil MQTT y el mapa salen de la antena (`pipeline_profile`, `map_file`),
  así que `dev2` funciona sin tocar `.env`.

## Radar Studio con dos radares (F181.1)

Una habitación `STANDARD` puede tener dos radares equivalentes (puerta y fondo).
El Radar Studio los presenta a la vez pero **calibra uno cada vez**.

### Qué se ve

- **Consola dual**: una tarjeta por radar con señal, salud, edad del último
  reporte, calibración, modelo e identificador. La tarjeta activa dice
  `SELECCIONADO PARA CALIBRACIÓN`; no se depende del color.
- **Franja de fusión**: decisión de la habitación, separada de la señal
  individual.
  - `SALA OCUPADA`: al menos un radar detecta.
  - `SALA VACÍA`: los dos confirman ausencia de forma fiable.
  - `VACÍO PROTEGIDO`: algún radar no tiene datos fiables; la sala no se vacía.
- **Identidad persistente**: `CALIBRANDO <radar> · dispositivo <id> · <modelo>`
  sobre el croquis y sobre el perfil. Los botones nombran el radar
  («Aplicar a Radar puerta»).
- **Comparación compacta**: bloque plegable con señal, salud, reporte,
  calibración, modelo, alcance y sensibilidad. No duplica scopes.

### Reglas operativas

1. El scope, el buffer, la DP1, la DP9, el perfil y el asistente siempre son del
   radar seleccionado. La fusión de la sala se lee aparte.
2. Solo hay **una calibración activa por habitación**. Si se intenta calibrar el
   otro radar, la API responde `409 radar_room_calibration_active` con el radar
   que la tiene; hay que terminarla o cancelarla.
3. En una sala dual toda escritura exige `device_id`. No existe el respaldo
   silencioso al primer radar (`400 device_id_required`).
4. Mientras se aplica un cambio no se puede cambiar de sala ni de radar.
5. Si hay sliders movidos sin aplicar, cambiar de radar pide confirmación y
   **nunca** transfiere el preview al otro radar.
6. La selección vive en la URL (`?room=…&tab=radar&device_id=…`), así que una
   recarga o un enlace de soporte abre el mismo radar.

### Diagnóstico rápido

| Síntoma | Significado |
|---|---|
| `datos en pausa · última actualización hace N s` | la lectura falló; el dato visible es antiguo |
| `VACÍO PROTEGIDO` | un radar sin datos fiables; no se vacía la sala |
| `409 radar_room_calibration_active` | el otro radar tiene la calibración |
| `400 device_id_required` | escritura sin selección explícita en sala dual |
| `device_not_in_room` | la selección apuntaba a un radar que ya no está en la sala |

### Ficheros de estado

- `api/run/radar-studio/room-<id>-dev-<device>.json`: operación de autoajuste del radar.
- `api/run/radar-studio/wizard-room-<id>-dev-<device>.json`: calibración guiada del radar.
- `api/run/radar-studio/room-<id>-calibration.json`: **propietario** de la
  calibración de la habitación (exclusión mutua, caduca sola).

Para desbloquear una sala a mano (operador ausente):

```bash
rm -f api/run/radar-studio/room-<id>-calibration.json
```

La reserva también caduca por TTL, así que no hace falta si se espera.
