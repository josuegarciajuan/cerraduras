# Algoritmo de detección del radar (F139)

Radar: `ZY-M100-S_2` (`TS0601`, `_TZE204_qasjif9e`), Zigbee 3.0, integrado por
Zigbee2MQTT local con conversor externo. **No hay nube ni API de fabricante en
el camino de datos.**

## 1. Qué publica el sensor (medido)

| Señal | Significado | Cadencia observada |
|---|---|---|
| DP1 `presence` | presencia (booleano) | solo al cambiar, más un latido propio (~10 min) |
| DP9 `target_distance` | distancia al objetivo (m) | en reposo: 1 reporte cada ~1,6 s **con valor 0**; con objetivo presente: puede callarse completamente |
| DP12/DP104 | iluminancia | ~1 vez/s; es lo que genera la mayoría del tráfico |
| DP2/3/4/101/102 | sensibilidad, rango mínimo/máximo, retardo, fading | al cambiar la configuración |

Hallazgos que condicionan el diseño:

1. **Zigbee2MQTT republica el estado completo** en cada cambio de cualquier
   atributo. Una trama no es un reporte: casi todas son copias cacheadas.
2. **DP1 y DP9 no son simultáneos.** En solo el 19–33 % de los episodios llega
   una DP9 positiva en los primeros 3 s; en el 42–54 % no llega nunca.
3. **Con objetivo presente el radar deja de emitir DP1 y DP9.** Se observó el
   contador DP9 congelado durante minutos con `presence: true`.
4. **La distancia puede salirse del alcance configurado** (314 lecturas a 2,75 m
   de media con alcance 1,95 m en un día de calibración).
5. **La valla de alcance no es una frontera fiable**: es una evidencia, no una
   garantía.
6. Una consulta directa (`dataQuery`) se entrega al dispositivo pero no obtuvo
   respuesta (ver `docs/hardware/radar-query-test-f139.md`).

## 2. Recorrido del dato

```
sensor → Zigbee2MQTT → ingress (spool duradero) → spool worker
       → ZigbeeMqttMessageMapper (mapa de entidades)
       → ZigbeeMqttEventProcessor
             ├─ evidencia DP1/DP9 (radar_presence_reports / radar_distance_reports)
             ├─ RadarStateStore (estado único, fichero atómico)
             └─ IotSessionService.processEvent
                     └─ StandardOccupancyEngine / StandardOccupancyPolicy
```

## 3. Piezas

- **`RadarFrameInterpreter`**: convierte una trama en eventos con identidad
  comparando marcadores. Marcador igual ⇒ república cacheada (no es evidencia
  nueva). Marcador nuevo ⇒ reporte real.
- **`RadarEvidenceBuffer`**: buffer **por tiempo**. Guarda intervalos de
  presencia y muestras de distancia; responde «fracción de tiempo en PRESENT» y
  «transiciones» en una ventana. Un cambio de configuración invalida la
  evidencia anterior.
- **`RadarProfile`**: configuración efectiva (alcance, tolerancia, fading) y su
  huella (`config_key`). Clasifica una distancia en dentro / borde / fuera.
- **`RadarPresenceAssessor`**: la función que decide el nivel:
  - `unknown`: sin tramas dentro de la salud. **No es ausencia.**
  - `none`: sin presencia en la ventana.
  - `weak`: positivo breve ya terminado.
  - `probable`: presencia en curso o fracción suficiente.
  - `confirmed`: fracción alta y (zona dentro, episodio más largo que el fading
    o varios episodios).
  Con ciclo de puerta abierto el umbral baja: perder una entrada cuesta más que
  un falso positivo puntual.
  Tras fijar el nivel se evalúa la consistencia DP1/DP9: con autoridad
  `absent` (F142.3) una contradicción sostenida baja el nivel a `none` y la
  señal operativa a `ABSENT`, conservando la zona y el eco bruto.
- **`RadarStateStore`**: estado por dispositivo (buffer + perfil + marcadores +
  evaluación) en un fichero con `flock` y escritura atómica. Un único escritor.
  Se actualiza con **cada** trama (también las cacheadas, que prueban que el
  sensor vive) y **no escribe en BD**.

## 4. Persistencia: qué se guarda y qué no

- Se inserta fila en `presence_events` solo si la trama aporta un DP1 nuevo, una
  DP9 nueva, un evento de puerta o hay **ventana de captura** activa.
- Una república cacheada **no** genera fila ni `UPDATE`.
- La salud se deduce del último fotograma del estado del radar, no de la
  existencia de filas.
- Captura (`bin/presence-capture.php`): guarda todo durante una calibración o
  prueba, con caducidad.
- Retención (`bin/presence-events-retention.php`): purga solo
  `noop`/`heartbeat_noop` antiguos, por lotes; nunca transiciones ni eventos
  aplicados.

## 5. Entrada

1. Credencial aceptada → `ACCESS_PENDING` con validez propia (P, 10 min). **No
   se considera entrada.** La cerradura puede quedar abierta hasta que alguien
   abra.
2. Apertura y cierre → ventana de entrada (T=30 s) contada **desde el cierre**.
3. Evidencia válida: DP1 en la ventana (basta uno), actividad entre apertura y
   cierre, o DP9 nueva dentro de alcance.
4. Sin evidencia y radar sano → no entró. Radar sin datos → incierto, luz
   protegida.

## 6. Salida (por fases)

1. **`pending`**: primeros G=3 s tras el cierre (el que sale aún está en el haz).
2. **`residual`**: el radar sigue viendo a alguien. Se espera su liberación, sin
   plazo fijo. DP1 continuo sugiere alguien dentro; intermitente y DP9 fuera de
   alcance sugieren que se aleja.
3. **`quiet`**: liberación detectada; calma Q sin evidencia:
   - Q corto (30 s) si el riesgo es bajo,
   - Q largo (180 s) si hubo visitas o es de noche,
   - Q degradado (20 min) si el sensor de puerta no es fiable.
4. **`VACANT_CONFIRMED`** solo al vencer Q, con radar sano y puerta cerrada.
   Ventana de reversión R=5 min: cualquier evidencia posterior vuelve a ocupado
   y reenciende la luz.
5. **M=3 min** sin liberación → «ocupado, salida sin confirmar»: **no vacía**,
   luz encendida, visible en el panel.

La hora de salida se registra al confirmar; si se quiere contabilizar desde el
cierre de puerta, se usa la hora candidata del cierre, nunca se inventa.

## 7. Fantasmas y sala vacía

- Un aviso suelto sin ciclo de puerta se ignora (no enciende, no protege).
- Solo pasa a incierto si se sostiene: varias franjas con actividad o DP9 en
  zona dentro de la ventana.
- Con el sensor de puerta no fiable, el silencio **no** se toma como prueba de
  salida: Q degradado y, de noche, sin vacío automático.

## 8. Límites conocidos

- Persona perfectamente inmóvil durante toda la calma: el radar puede no verla.
- Paredes finas: el radar puede ver al vecino; el alcance no lo separa.
- Distancia imprecisa: DP9 no es una valla; se usa como evidencia ponderada.
  **Excepción F142.3**: un modelo cuya DP9 es fiable y llega con frecuencia
  (hoy el WZ-M100, ~1 eco cada 1–3 s con objetivo) declara
  `consistency.authority = "absent"`. En ese caso una contradicción sostenida
  —≥ 80 % de ecos fuera de alcance, sin lectura interior reciente y con la
  **mediana** de los últimos ecos también fuera— convierte la presencia en
  ausencia operativa. El buffer DP1 sigue mandando en el resto de modelos y en
  todo lo que no sea esa contradicción explícita.
- El firmware **no aplica `maximum_range` a la detección**: puede publicar
  `PRESENT` con DP9 muy por encima del alcance configurado. La valla es del
  sistema, no del sensor. En `STANDARD`, F142.2 convierte ese `PRESENT` en
  `ABSENT` operativo (`RadarOperationalRangeDecision`), conservando el eco
  bruto. En salas especiales ya lo hacía F130.
- Un eco exterior sostenido nunca crea ocupación; tampoco demuestra por sí solo
  que la sala esté vacía si no hay un episodio DP1 correlacionado.
- Sin verdad de campo en el hotel, los umbrales se ajustan con pruebas
  guionizadas en oficina.

## 9. Configuración

| Variable | Defecto | Uso |
|---|---|---|
| `RADAR_WINDOW_SECONDS` | 5 | ventana del buffer |
| `RADAR_STRONG_FRACTION` | 0.90 | fracción para `confirmed` |
| `RADAR_PROBABLE_FRACTION` | 0.35 | fracción para `probable` |
| `RADAR_DISTANCE_MAX_AGE_SECONDS` | 30 | edad máxima de una DP9 |
| `consistency.authority` | `unknown` | `absent` = la mediana DP9 fuera de zona convierte la presencia en ausencia (por modelo) |
| `consistency.median_samples` | 5 | ecos que entran en la mediana (3–9) |
| `RADAR_FRAME_STALE_SECONDS` | 30 | sin tramas ⇒ unknown |
| `RADAR_ZONE_TOLERANCE_M` | 0.20 | borde del alcance |
| `STANDARD_V2_EXIT_GRACE_SECONDS` | 3 | margen del que sale |
| `STANDARD_V2_EXIT_UNCONFIRMED_SECONDS` | 180 | límite M |
| `STANDARD_V2_QUIET_SHORT_SECONDS` | 30 | calma corta |
| `STANDARD_V2_QUIET_LONG_SECONDS` | 180 | calma larga |
| `STANDARD_V2_QUIET_DEGRADED_SECONDS` | 1200 | calma con puerta no fiable |
| `STANDARD_V2_ACCESS_PENDING_SECONDS` | 600 | validez del acceso |
| `RADAR_STATE_DIR` | `api/run/radar-state` | estado compartido |

## 10. Pruebas

- `tests/Unit/RadarModuleTest.php`: intérprete, buffer, evaluador y estado.
- `tests/Unit/StandardOccupancyV2Test.php`: entrada, salida por fases, acceso
  pendiente, puerta no fiable, fantasmas y reversión.
- `bin/occupancy-replay.php`: repetición sobre corpus real sin BD ni MQTT.

## 11. F139.1 — autoridad única y ocupación autónoma

La primera versión de F139 dejaba tres autoridades conviviendo (el store, el
valor crudo DP1 con la barrera de alcance y la frescura de `iot_sessions`). En
una sala F139.1 eso se corrige así:

**Autoridades.** `RadarStateStore` manda en señal, salud, perfil, buffer y
revisión. `iot_sessions` manda en ocupación, deadlines, luz y `ACCESS_PENDING`.
Nadie recalcula frescura desde `presence_events`, `devices.last_seen_at` ni
`last_presence_event_at`.

**Snapshot v2.** `revision` monotónica, `last_event_at_ms` (ordena la
evidencia) y `last_received_at_ms` (determina la salud). Una trama anterior al
último evento se rechaza. Una república cacheada recibida ahora mantiene el
sensor vivo sin escribir en BD.

**Concurrencia.** `ingest()` es una sección crítica `load → apply → save` bajo
un `device-<id>.lock` estable; el `rename()` solo publica.

**Perfil.** Un cambio de `config_key` conserva los intervalos DP1 y la salud, e
invalida únicamente las distancias del perfil anterior. Antes se borraba todo y
una presencia real aparecía como `none`.

**Señal.** `RadarOccupancySignal` traduce la evaluación:
`confirmed|probable → PRESENT`, `weak → UNKNOWN`, `none + ok → ABSENT`, y
cualquier salud no fiable → `UNKNOWN`. DP9 exterior nunca cambia el signo.

**Ocupación.** Una credencial aceptada mueve una sala vacía a `ACCESS_PENDING`
inmediatamente (transacción con `FOR UPDATE`). `exit-scan` expira el acceso,
resuelve las fases de salida y la revisión de puerta abierta. M deja
`OCCUPIED/unconfirmed`; una ausencia posterior vuelve a `quiet` y puede
confirmar el vacío.

**Proyección.** `/live`, SSE y `/radar/live` comparten el bloque `radar`
(`source`, `revision`, `level`, `health`, `stale`, `zone`, edad, assessment). El
fingerprint SSE incluye la revisión y el cruce de frescura.

**Activación.** `F139_RADAR_AUTHORITY_MODE=off|shadow|enforce` y
`F139_RADAR_AUTHORITY_ROOMS`. En `shadow` el store calcula y se audita, pero no
gobierna. Rollback: `MODE=off` y `ROOMS=` vacío.
