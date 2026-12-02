# Ocupación STANDARD, sensores y radar (F138)

Este documento es la referencia canónica para **todas las habitaciones STANDARD**.
No existe una rama “hotelera” separada: QR de reserva, llave QR, ficha, puerta,
radar y estancia alimentan el mismo motor.

Almacén (`ALMACEN_BEBIDAS`) y timbrado (`TIMBRADO`) conservan su flujo propio.

## 1. Capas separadas

| Capa | Qué es | Quién manda |
|---|---|---|
| Señal física | DP1 (presencia), DP9 (distancia), contacto de puerta | Sensor |
| Ocupación | `VACANT_CONFIRMED`…`OCCUPANCY_UNCERTAIN` | Motor STANDARD |
| Luz | `light_desired`, estado reportado del switch | Switch + motor |
| Presentación | banner, badge, monigote, bombilla | Proyección del servidor |

La UI **no** decide presencia, ocupación, luz ni posición. Solo representa.

## 2. Radar

- El DP de presencia es **DP1**. No hay DP0 en el conversor local.
- El DP de distancia es **DP9**.
- El alcance máximo se escribe al radar por **DP4**; además existe una barrera
  software histórica. Ninguna de las dos es una valla física perfecta.
- DP9 puede ser cero, escaso, cacheado o exterior. **No se usa para crear
  ausencia ni para apagar una sala ocupada.**
- DP1 puede llegar antes que DP9; no se espera DP9 para detectar.
- DP1 tiene un heartbeat periódico (~10 min). Un marcador nuevo con el mismo
  valor no es una transición.
- Silencio, gap o configuración incierta = incertidumbre; nunca vacío.
- Un DP9 exterior se registra como `RANGE_CHALLENGED` y no cambia la ocupación.

## 3. Estados

| Estado | Significado | Luz |
|---|---|---|
| `VACANT_CONFIRMED` | Vacío confirmado | OFF permitido |
| `ACCESS_PENDING` | Credencial válida, esperando entrada | ON |
| `DOOR_OPEN` | Puerta abierta; monigote en umbral | ON |
| `ENTRY_VERIFY` | Puerta cerrada; comprobando entrada | ON |
| `OCCUPIED` | Presencia plausible/confirmada | ON |
| `EXIT_VERIFY` | Ciclo de puerta con posible salida | ON |
| `OCCUPANCY_UNCERTAIN` | Evidencia insuficiente o contradictoria | ON protegida |

## 4. Reglas

1. **DP1 PRESENT** → presencia plausible, cancela OFF, solicita ON.
2. **DP1 ABSENT en OCCUPIED sin ciclo de salida** → `OCCUPANCY_UNCERTAIN`;
   no se apaga. Puede ser una persona inmóvil o un falso negativo.
3. **DP1 ABSENT con ciclo de salida reciente** → `EXIT_VERIFY`.
4. **Puerta abierta** → siempre `DOOR_OPEN`; el monigote no entra.
5. **Cierre con presencia** → `OCCUPIED`; si el ciclo era de salida, se
   conserva durante una ventana corta para admitir una ausencia inmediata.
6. **Cierre sin presencia** → `ENTRY_VERIFY` con plazo.
7. **Vacío** solo si: `ENTRY_VERIFY`/`EXIT_VERIFY`, DP1 ABSENT auténtico,
   continuidad del radar, ciclo de puerta/acceso y guarda cumplida.
8. **Sin datos** → incertidumbre; se conserva ocupación y luz.
9. **Switch sin confirmar** → se conserva la intención y se reintenta con
   límite. `confirmed_off` exige telemetría posterior a la orden; un PUBACK es
   `published_off_unconfirmed`. La bombilla muestra `?` si el reporte es
   anterior al último comando.
10. **Reset de ciclo** limpia ocupación, plazos, intención de luz y episodios.

## 5. Tiempos iniciales

| Variable | Default | Uso |
|---|---:|---|
| `STANDARD_PRESENCE_GUARD_MS` | 400 ms | Anti-parpadeo de presencia |
| `presence_entry_window_seconds` | 20 s (STANDARD) | Entrada sin presencia |
| `STANDARD_VACANCY_GUARD_SECONDS` | 10 s | Confirmación de vacío |
| `STANDARD_LIGHT_OFF_DELAY_SECONDS` | 1 s | Retardo de OFF cancelable |
| `STANDARD_EXIT_CYCLE_MAX_SECONDS` | 30 s | Ventana de ciclo de salida |
| `RADAR_PRESENCE_STALE_SECONDS` | 30 s | Radar “sin datos” |
| `STANDARD_EVENT_MAX_AGE_SECONDS` | 600 s | Descarta eventos históricos |
| `ZIGBEE_SPOOL_MAX_EVENT_AGE_SECONDS` | 600 s | No aplica mensajes recuperados antiguos |

La entrada se puede ajustar por tipo de sala. El vacío es deliberadamente más
lento que la presencia.

## 6. Persistencia

Columnas aditivas en `iot_sessions` (migración `0153`):

- `occupancy_state`
- `occupancy_json`
- `entry_deadline_at`
- `vacancy_deadline_at`
- `light_desired`
- `light_last_result`
- `radar_health`
- `uncertain_since`

Migración `0154` limpia `presence_mode_override` en STANDARD para que ninguna UI
o servicio antiguo presente otra política. Las salas especiales no se tocan.

## 7. Invariantes de regresión

- Misma secuencia de hechos con 0, 1 o varias UIs → mismo estado.
- Ningún GET mueve ocupación, luz o calibración operativa.
- Ningún timeout solo apaga si hay presencia o duda.
- DP9 exterior no vacía una sala ocupada.
- Puerta abierta → monigote en umbral.
- Bombilla = estado reportado del switch; si no hay, último comando con `?`.
- Almacén y timbrado no cambian.

## 8. Pruebas

- `tests/Unit/StandardOccupancyPolicyTest.php`
- `tests/Unit/StandardOccupancyEngineTest.php`
- `croquis-logic.test.js` (monigote y umbral)
- `radar-scope.test.js` (raw vs ocupación)
- Regresión completa aislada antes de publicar.

La validación física se hace en PROTO2 con puerta, radar y luz. DEVELOPMENTROOM
sirve para probar el sensor aislado, no para validar la ocupación completa.

## 9. F139 — ingreso selectivo y ventana de cortesía (v2)

**Persistencia.** Fuera de una ventana de captura solo se guarda una fila en
`presence_events` cuando cambia el valor o llega un marcador DP1 nuevo
(`PresenceEventIngestPolicy`). Las republicaciones cacheadas solo refrescan
`iot_sessions.last_presence_event_at` (como mucho cada
`PRESENCE_FRESHNESS_REFRESH_SECONDS`). Una habitación vacía no genera filas.

- `php bin/presence-capture.php --room=201 --seconds=900 --reason=radar-studio`
  activa la captura íntegra (calibración y pruebas guionizadas).
- `php bin/presence-events-retention.php --report|--dry-run|--apply` purga el
  ruido histórico; `cerraduras-presence-retention.timer` lo hace a diario.

**Motor v2.** Se activa por sala con `STANDARD_OCCUPANCY_V2_ROOMS` (ids). Sin
esa lista el motor sigue siendo F138.

| Regla | v1 (F138) | v2 (F139) |
|---|---|---|
| Cierre sin presencia | vacío a los 10 s | ventana de vigilancia (`STANDARD_V2_EXIT_WATCH_SECONDS`, 90 s; de noche 180 s) |
| Evidencia | estado en el instante del cierre | cualquier actividad entre apertura y fin de la ventana |
| Sala vacía con aviso suelto | `UNCERTAIN` con luz | fantasma ignorado; luz OFF |
| Fantasma sostenido (>20 s) | — | `UNCERTAIN` (protege) |
| Actividad tras declarar vacío | no se reconsidera | vuelve a `OCCUPIED` durante `STANDARD_V2_REVERT_WINDOW_SECONDS` (300 s) |
| `UNCERTAIN` sin ciclo | sin salida | se resuelve por silencio (`STANDARD_V2_UNCERTAIN_RESOLVE_SECONDS`, 600 s) |

La actividad incluye una presencia retenida y una DP9 positiva dentro del
alcance configurado. Un hueco de radar durante la ventana no vacía: pasa a
`UNCERTAIN` con luz protegida.

**Repetición sin tocar producción:**

```bash
php bin/occupancy-replay.php --file=/root/cerraduras-data/corpus/frames-rooms-12-201.tsv --room=201 --policy=v2
```

## 10. F201 — ciclo de entrada y unión de ocupaciones partidas

La ocupación provisional ya no caduca con un plazo fijo mientras la puerta está
abierta. El ciclo es `AWAITING_DOOR → OPEN → CLOSED → CONFIRMED/EXPIRED`:

- credencial aceptada: espera `ROOM_OCCUPATION_CREDENTIAL_WAIT_SECONDS` (600 s);
- apertura real: tope absoluto `ROOM_OCCUPATION_OPEN_CAP_SECONDS` (600 s), no
  renovable con heartbeats;
- cierre real: guarda `ROOM_OCCUPATION_CLOSE_GUARD_SECONDS` (60 s), nunca menor
  que la ventana de entrada del motor;
- confirmación del motor: reutiliza la misma ocupación y conserva `opened_at`;
- tope vencido: `ENTRY_NOT_CONFIRMED` con `open_cycle_expired`; una visita
  posterior empieza con su propia hora.

Diagnóstico y reparación de históricos:

```bash
# Solo lectura: informe de parejas partidas.
php api/bin/occupation-merge.php --days=30 --include-medium --json=/tmp/merge.json

# Aplica solo las parejas de alta confianza (snapshot + auditoría + rollback).
php api/bin/occupation-merge.php --days=30 --apply

# Restaura una operación concreta.
php api/bin/occupation-merge.php --rollback=/root/cerraduras/api/run/occupation-merge-681-....json
```

Rollback operativo sin revertir código: `ROOM_OCCUPATION_CYCLE_ENABLED=false`.
La migración `0174` es aditiva; las filas anteriores conservan su
comportamiento.
