# Requirements — Cerraduras Hotel

> **Última revisión de F92**: 2026-10-27 · **Estado**: aprobada; implementación en curso.
> **Última revisión de F91**: 2026-10-27 · **Estado**: especificación aprobada para integrar los
> tres dispositivos Zigbee en un pack y una sala de almacén aislados. Implementación pendiente.
> **Última revisión de F90**: 2026-10-26 · **Estado**: tres dispositivos emparejados en banco;
> caracterización funcional e integración pendientes. **Cadencia**: antes de cada paso de
> migración.

---

# Fase 141: Cámaras del hotel (F141)

**Motivo**: las habitaciones STANDARD no tienen evidencia audiovisual de las
entradas y salidas. El hotel dispone de cámaras IP compartidas (una cámara puede
cubrir varias habitaciones) y quiere grabar unos segundos en cada acceso.

## RF-469: Inventario global de cámaras

- **RF-469.1**: existe un inventario de cámaras del hotel independiente de los
  packs, del almacén y del timbrado.
- **RF-469.2**: una cámara tiene código estable, nombre, tipo de fuente
  (`RTSP` o `HTTP_MJPEG`), URL de conexión, estado habilitada/archivada y último
  diagnóstico.
- **RF-469.3**: se admiten URLs `rtsp://`, `rtsps://`, `http://` y `https://`.
  Se rechazan `file:`, `pipe:`, `concat:`, URLs sin host, puertos inválidos y
  caracteres de control.
- **RF-469.4**: el alta acepta la URL completa introducida por el operador.
- **RF-469.5**: la URL y sus credenciales nunca se devuelven por API, ni se
  escriben en logs, ni se guardan en claro en base de datos.

## RF-470: Asignación a habitaciones STANDARD

- **RF-470.1**: cada cámara puede asignarse a cualquier número de habitaciones y
  cada habitación STANDARD puede tener cero o varias cámaras.
- **RF-470.2**: una habitación que no sea `STANDARD` no admite asignaciones
  (`422 room_type_not_supported`).
- **RF-470.3**: desasignar no borra la cámara ni el historial de clips.

## RF-471: Grabación de entrada por credencial

- **RF-471.1**: toda credencial aceptada inicia la grabación de entrada:
  QR de reserva, QR de llave, ficha NFC y QR maestro.
- **RF-471.2**: se graba aunque la orden de apertura de la cerradura falle.
- **RF-471.3**: una credencial denegada no graba.
- **RF-471.4**: el evento se registra de forma idempotente por correlación.

## RF-472: Grabación de salida por ocupación

- **RF-472.1**: la primera transición a `EXIT_VERIFY` de una habitación STANDARD
  inicia un clip de salida.
- **RF-472.2**: si el ciclo termina en `VACANT_CONFIRMED`, el clip se confirma
  como `EXIT_CONFIRMED`.
- **RF-472.3**: si el ciclo vuelve a ocupado, el clip se conserva como
  `EXIT_ATTEMPT`.
- **RF-472.4**: la transición resuelta por `exit-scan` produce el mismo efecto
  que la resuelta por evento de sensor.

## RF-473: Coalescencia y duración

- **RF-473.1**: cada clip dura 15 segundos desde el último disparo.
- **RF-473.2**: una cámara nunca ejecuta dos grabaciones simultáneas.
- **RF-473.3**: un segundo evento sobre una cámara que ya graba reutiliza el clip
  y amplía su final; el clip queda vinculado a todos los eventos implicados.
- **RF-473.4**: un evento nuevo mientras el clip se está finalizando crea un
  clip nuevo.

## RF-474: Audio

- **RF-474.1**: el clip incluye audio cuando la cámara lo ofrece.
- **RF-474.2**: una cámara sin audio no hace fallar la grabación.

## RF-475: Gestión y reproducción en el panel

- **RF-475.1**: el panel permite alta, edición, habilitación, sonda y archivo de
  cámaras del hotel.
- **RF-475.2**: el detalle de una habitación STANDARD permite asignar y quitar
  cámaras.
- **RF-475.3**: el detalle de la habitación lista los eventos y permite
  reproducir y descargar los clips.
- **RF-475.4**: un clip se puede borrar manualmente.

## RF-476: Sin retención automática

- **RF-476.1**: no existe purga automática de clips.
- **RF-476.2**: el panel muestra estado y uso de disco para operar manualmente.

## RF-477: Seguridad y no regresión

- **RF-477.1**: las grabaciones son best-effort y nunca bloquean credenciales,
  cerradura, sensores ni salidas.
- **RF-477.2**: el grabador consume un alias loopback de go2rtc, de modo que las
  credenciales no aparecen en la lista de procesos.
- **RF-477.3**: sin Tuya, sin pollers de nube y sin cambios de semántica en
  almacén o timbrado.
- **RF-477.4**: migración aditiva y unitarios + `BLOCK 109` en la regresión.


---

# Fase 131: Fichas EM con número decimal impreso

**Motivo**: el número impreso en las fichas EM es el identificador decimal de
10 dígitos. El alta debe poder hacerse sin lector y la lectura del R35D-B
(UID hexadecimal de 8 caracteres) debe seguir abriendo la misma ficha.

## RF-401: Alta por número impreso

- **RF-401.1**: una ficha nueva se registra con el número decimal impreso de
  10 dígitos, conservando los ceros iniciales.
- **RF-401.2**: el panel muestra un único campo «Número impreso» y lo envía
  como `number` visible y como `code` validable.
- **RF-401.3**: si no se envía `number`, la API usa el código canónico.
- **RF-401.4**: el código se guarda solo como hash; `code_last4` corresponde a
  los cuatro últimos dígitos del código canónico.

## RF-402: Lectura en ambos formatos

- **RF-402.1**: una lectura de 10 dígitos decimales se valida directamente.
- **RF-402.2**: una lectura de 8 hexadecimales se convierte a decimal de 10
  dígitos antes de buscar la ficha.
- **RF-402.3**: una ficha nueva registrada en decimal abre con la lectura
  decimal y con la lectura hexadecimal equivalente.

## RF-403: Compatibilidad con fichas existentes

- **RF-403.1**: la ficha existente `number=EM-00EFA5BB` conserva su hash de
  `00EFA5BB` y sigue abriendo sin migración ni edición.
- **RF-403.2**: la validación intenta primero el hash canónico y, si no existe,
  el hash hexadecimal legado.
- **RF-403.3**: el alta rechaza duplicados entre representaciones equivalentes
  decimal y hexadecimal.
- **RF-403.4**: los códigos de texto libre existentes mantienen su flujo.

## RF-404: Alcance

- **RF-404.1**: sin migración de base de datos.
- **RF-404.2**: sin cambios en el firmware, el protocolo QR, permisos ni
  cerradura.
- **RF-404.3**: sin llamadas a Tuya ni pollers nuevos.

## RF-405: Verificación

- **RF-405.1**: unit de conversión, límites de 32 bits y candidatos heredados.
- **RF-405.2**: `BLOCK 69` cubre alta decimal, apertura con decimal y con
  hexadecimal, y compatibilidad de la ficha heredada.
- **RF-405.3**: regresión completa sin fallos nuevos.

---

# Fase 122: Retirada completa de Tuya — Zigbee como única vía

## Contexto

Tuya deja de usarse por completo: sensores, switch de luz y cerradura. La única
fuente real de sensores y luz es Zigbee2MQTT; la cerradura es LOCAL/ESP32 y
SIMULATED queda solo para tests/demo. Esta fase supersede las afirmaciones de
coexistencia temporal de F90/F91 y las fases históricas de push/sonda Tuya.

## RF-331: Única vía de sensores y actuadores

- **RF-331.1**: `ZIGBEE2MQTT` es la única fuente de sensores (PROXIMITY/PRESENCE)
  y del switch de luz.
- **RF-331.2**: la cerradura usa `LOCAL` o `ESP32`; `SIMULATED` solo para tests.
- **RF-331.3**: no se admiten altas ni cambios con `transport=TUYA`.

## RF-332: Sin integración de nube Tuya

- **RF-332.1**: no existe consumer Pulsar, webhook, credenciales, SDK ni llamada
  REST a Tuya en el código ejecutable.
- **RF-332.2**: no existe poller, sonda periódica ni temporizador de cuota.
- **RF-332.3**: el arranque deshabilita cualquier unit o proceso Tuya legado.

## RF-333: Baja lógica de dispositivos legacy

- **RF-333.1**: los devices Tuya se marcan `transport='TUYA'`,
  `meta.retired_at` y `presence_source='disabled'` cuando aplica.
- **RF-333.2**: no se borran filas, no se cambian packs ni el mapping
  `room → pack → device`.
- **RF-333.3**: un device retirado nunca se sondea ni recibe comandos; se
  muestra como `retired`.

## RF-334: Contratos retirados

- **RF-334.1**: se elimina `POST /api/v1/tuya/webhook`.
- **RF-334.2**: se eliminan `/dashboard-api/tuya-quota`,
  `/dashboard-api/battery-refresh` y `/dashboard-api/simula/*`.
- **RF-334.3**: `device-status` deja de exponer `tuya_cloud`; `ping-all-devices`
  no acepta `verify_tuya`.
- **RF-334.4**: `almacen-api/sensors/refresh` responde `zigbee_push` o
  `sensor_not_zigbee`.

## RF-335: Auditoría histórica

- **RF-335.1**: `presence_events.provider='TUYA'` y
  `access_events.provider='TUYA'` se conservan y siguen siendo legibles.
- **RF-335.2**: la analítica no se rompe por la retirada.

## RF-336: UI y operación

- **RF-336.1**: `/dashboard`, `/panel` y `/almacen` no muestran cuotas, sondas,
  calibración ni etiquetas Tuya.
- **RF-336.2**: la documentación operativa vigente describe solo Zigbee.
- **RF-336.3**: los runbooks y material PoC Tuya se eliminan o marcan obsoletos.

## RF-337: Verificación

- **RF-337.1**: nueva migración `0147` idempotente de baja lógica.
- **RF-337.2**: unit de retirada y guardia `BLOCK 90` que falla si Tuya
  reaparece en código, rutas, servicios, entorno o UI.
- **RF-337.3**: regresión completa sin fallos nuevos.

---

# Fase 99: Reactivar llaves desactivadas

**Motivo**: en `/llaves` una llave desactivada no ofrecía ninguna acción para
volver a habilitarla, aunque el caso de uso (baja temporal, error del operador)
es habitual. F99 añade una reactivación explícita y restringida.

## RF-186: Acción de reactivación en el panel

- **RF-186.1**: cada tarjeta y el detalle de una llave `REVOKED` no caducada
  muestran un botón «Reactivar».
- **RF-186.2**: la acción pide confirmación, informa del resultado y actualiza
  la tarjeta sin perder los filtros activos.
- **RF-186.3**: los errores se muestran con el mecanismo accesible existente y
  la llave permanece desactivada.
- **RF-186.4**: las llaves caducadas no muestran la acción; la regla también se
  aplica en el servidor.

## RF-187: Reglas de reactivación

- **RF-187.1**: solo se reactiva una llave en estado `REVOKED`.
- **RF-187.2**: la llave no puede estar caducada (`valid_until` en el pasado).
- **RF-187.3**: si el titular es un trabajador, debe seguir activo.
- **RF-187.4**: si la llave es de ficha NFC, la ficha debe existir y estar
  disponible o seguir vinculada a esa misma llave.
- **RF-187.5**: la reactivación conserva la credencial existente: el QR no se
  rota y la ficha física vuelve a asignarse. No se generan credenciales nuevas.

## RF-188: Contrato y persistencia

- **RF-188.1**: nuevo endpoint `POST /api/v1/keys/{id}/reactivate` con ámbito
  `keys:write`.
- **RF-188.2**: devuelve la llave reactivada con `status=ACTIVE` y
  `revoked_at=null`.
- **RF-188.3**: transición atómica `REVOKED → ACTIVE`; para NFC también se
  reasigna la ficha en la misma transacción.
- **RF-188.4**: las respuestas y rutas existentes no cambian de forma.

## RF-189: Verificación

- **RF-189.1**: unit de la política de reactivación (estados, caducidad,
  trabajador inactivo y ficha).
- **RF-189.2**: bloque de runner que cubre QR conservado, doble reactivación,
  caducidad, titular de baja y ficha NFC.
- **RF-189.3**: regresión completa `bash api/bin/run-tests.sh` con 0 fallos.

---

# Fase 92: Estado de conectividad por transporte (Zigbee y cámaras)

## Contexto

El panel `/dashboard` mostraba `sin verificar` los tres dispositivos Zigbee y las dos cámaras del
pack `PACK_ZIGBEE` aunque estaban encendidos. La liveness se decidía por `kind` (los Zigbee caían
en la rama Tuya cloud) y las cámaras no tenían sonda. Además, `ping-all-devices` podía sondear
Tuya con los IEEE Zigbee y con los `external_id` de cámara, gastando cuota y falseando el estado.

## RF-152: Liveness determinada por el transporte declarado

- **RF-152.1**: Si `devices.transport` está declarado, la liveness se decide por ese valor; no se
  infiere Tuya desde `kind`, `external_id`, etiqueta ni pack.
- **RF-152.2**: `ZIGBEE2MQTT`, `LOCAL` y `SIMULATED` nunca realizan llamadas a la API REST de Tuya.
- **RF-152.3**: Las filas con `transport=NULL` conservan el comportamiento legacy por `kind` para
  no romper salas existentes; la API sigue presentándolas como `UNKNOWN`.
- **RF-152.4**: `tuya_cloud` solo es `true` para `transport=TUYA` o para filas legacy NULL con
  `kind` Tuya (`PRESENCE`, `PROXIMITY`, `SWITCH`).
- **RF-152.5**: `probeTuyaOnlineOnce()` y las rutas de diagnóstico (`tuya-quota`, reset/apply-pack,
  calibración de presencia) rechazan dispositivos con transporte distinto de Tuya o legacy NULL.

## RF-153: Liveness Zigbee por push y availability

- **RF-153.1**: Zigbee `operational` se muestra `online`; `degraded` (presencia sin reportes)
  se muestra `unknown` con motivo `stale`; `waiting_signal`, `pending_mapping`, `attention` y
  `draft` se muestran `unknown` con su motivo.
- **RF-153.2**: Los dispositivos Zigbee edge-triggered (`PROXIMITY`, `SWITCH`) no se degradan por
  antigüedad de `last_seen_at`; una puerta o luz silenciosa puede seguir operativa.
- **RF-153.3**: Si llega `<topic>/availability` (`online|offline`), se persiste como verificación
  de conectividad en `devices.online_state` + `devices.online_probed_at` y prevalece sobre la
  inferencia por integración mientras esté fresca.
- **RF-153.4**: La availability nunca modifica `door_state`, `presence_state`, visitas ni genera
  `ABSENT`; es solo conectividad.

## RF-154: Sonda de cámaras bajo demanda

- **RF-154.1**: `CAMERA` se clasifica por categoría propia y no usa `last_seen_at`.
- **RF-154.2**: La sonda valida alcance del stream RTSP (ffprobe con timeout acotado; fallback TCP
  al puerto) y persiste `online_state`/`online_probed_at`.
- **RF-154.3**: La sonda se ejecuta solo al cargar el panel o pulsar «Comprobar dispositivos»,
  nunca en el poll periódico.
- **RF-154.4**: Sin sonda fresca el estado es `unknown`; una cámara deshabilitada o sin
  `rtsp_url` se reporta `unknown` con motivo y no se sondea.
- **RF-154.5**: Las credenciales RTSP nunca se escriben en logs ni en la respuesta HTTP.

## RF-155: Contrato del panel de dispositivos

- **RF-155.1**: `GET /dashboard-api/device-status` mantiene la forma y añade
  `liveness_source` y `liveness_reason` por dispositivo.
- **RF-155.2**: `POST /dashboard-api/ping-all-devices` acepta `verify_cameras` (default `false`).
- **RF-155.3**: Zigbee devuelve `checked_via="ZIGBEE"` sin sonda Tuya; cámara devuelve
  `checked_via="CAMERA"`; cámara nunca se reporta como `HEARTBEAT`.
- **RF-155.4**: Los contadores `online/offline/unknown` del pack siguen sumando `total`.

## RF-156: Presentación en `/dashboard`

- **RF-156.1**: Zigbee se etiqueta «vía Zigbee2MQTT»; cámara «vía sonda»; nunca Zigbee «vía Tuya».
- **RF-156.2**: Los estados `unknown` muestran el motivo (`sin señal reciente`, `sin verificar`,
  `esperando primera señal`, etc.) en lugar de un texto genérico.
- **RF-156.3**: `autoPingDevicesIfRoomHasPack()` y «Comprobar dispositivos» solicitan
  `verify_tuya` y `verify_cameras` solo para los transportes que correspondan.

## RF-157: Verificación

- **RF-157.1**: Unit de la política de liveness (Zigbee, cámara, legacy, `tuya_cloud`) y del
  parseo RTSP.
- **RF-157.2**: Bloque de runner F92 que comprueba sala 14, ausencia de sonda Tuya para Zigbee,
  rama de cámara y coherencia de contadores.
- **RF-157.3**: Regresión completa `bash api/bin/run-tests.sh` con 0 failures.
- **RF-157.4**: Verificación manual en `/dashboard`: pack `Pack Zigbee` en verde con los 9
  dispositivos cuando las cámaras respondan.

---

# Fase 91: Integración Zigbee aislada en `almacenZigbee`

## Contexto y decisiones aprobadas

Los tres dispositivos validados en el banco se integrarán en una topología nueva y aislada, sin
modificar el almacén de bebidas existente ni reactivar ningún poller o lectura periódica de Tuya.
La fuente de señal es exclusivamente MQTT push local (Zigbee2MQTT → Mosquitto).

Decisiones del operador que esta fase debe cumplir:

- Pack nuevo `Pack Zigbee` (`PACK_ZIGBEE`) y sala nueva `almacenZigbee` de tipo
  `ALMACEN_BEBIDAS`, independientes del almacén actual.
- El relé será **luz operativa**, controlable por la coreografía y manualmente desde el panel.
- Se intentará un algoritmo de presencia basado solo en el radar; el algoritmo de fusión con
  cámara **no se elimina** y queda seleccionable como salvaguarda.
- Los nombres MQTT `*-oficina` no se usarán en producción; se sustituyen por nombres definitivos.
- Objetivo de aceptación: **cero efectos falsos** (visitas, grabaciones, aperturas o luces
  provocadas por presencia no confirmada). No se promete que el radar físico nunca emita una
  señal errónea; se exige que el sistema no actúe sobre ella.
- La detección no puede depender de que la sala esté vacía un tiempo mínimo ni de que exista una
  ventana sin ocupación: debe soportar ocupación continua de 24 h o más.
- Ninguna decisión de esta fase puede introducir polling Tuya. F74/RF-87 y F78/RF-101 siguen
  vigentes sin excepción.

### Identidad de la provisión

| Elemento | Valor obligatorio |
|---|---|
| Tipo de sala | `ALMACEN_BEBIDAS` existente (no se crea otro tipo) |
| Código de sala | `almacenZigbee` |
| Nombre del pack | `Pack Zigbee` |
| Código del pack | `PACK_ZIGBEE` |
| Puerta | `PROXIMITY`, IEEE `0xc09b9efffef431fb`, etiqueta `Zigbee · Puerta · almacenZigbee` |
| Presencia | `PRESENCE`, IEEE `0xa4c138b2a3c49dbe`, etiqueta `Zigbee · Presencia · almacenZigbee` |
| Luz | `SWITCH`, IEEE `0xf044d3fffecd9e8e`, etiqueta `Zigbee · Luz · almacenZigbee` |
| Nombres MQTT | `almacen-zb-puerta`, `almacen-zb-presencia`, `almacen-zb-luz` |

## RF-143: Provisión aislada de pack, sala y dispositivos

- **RF-143.1**: Debe existir una sala nueva con código exacto `almacenZigbee` y tipo
  `ALMACEN_BEBIDAS`. No se reutiliza ni se renombra la sala del almacén actual.
- **RF-143.2**: Debe existir un pack nuevo `Pack Zigbee` con código `PACK_ZIGBEE`, asociado
  exclusivamente a `almacenZigbee`.
- **RF-143.3**: La sala se vincula al pack mediante el flujo canónico
  `device → pack → room`; no se crea una relación directa dispositivo-habitación.
- **RF-143.4**: Se registran exactamente los tres dispositivos de la tabla de identidad, con
  `external_id` igual al IEEE estable y sin duplicar los dispositivos del banco.
- **RF-143.5**: El provisioning es idempotente y falla cerrado ante colisiones de código, pack o
  `(kind, external_id)`; no modifica otras salas, packs ni dispositivos.
- **RF-143.6**: La provisión no habilita MQTT, no arranca workers, no instala systemd y no
  contacta con Tuya ni con el broker.
- **RF-143.7**: `almacenZigbee` debe funcionar sin cámaras. La ausencia de cámara es un estado
  válido y visible, no un error de configuración.

## RF-144: Alta y distinción de dispositivos en `/panel`

- **RF-144.1**: El panel debe permitir crear y editar habitaciones con código, tipo, notas y pack
  asignado; la asignación de pack usa el endpoint canónico `apply-pack`.
- **RF-144.2**: El panel debe permitir crear el pack, editarlo y añadir dispositivos dentro de él.
- **RF-144.3**: El alta de un dispositivo exige un pack seleccionado; no se ofrece un guardado que
  el contrato vaya a rechazar. “Sin pack” solo puede existir en inventario importado o edición
  explícita.
- **RF-144.4**: Cada dispositivo debe declarar un atributo explícito `transport` con valores
  `TUYA`, `ZIGBEE2MQTT`, `LOCAL`, `SIMULATED` o `UNKNOWN`. Los dispositivos se distinguen por
  `kind` (función) y `transport` (origen), no por el nombre del pack ni por heurísticas.
- **RF-144.5**: `transport` se expone de forma aditiva en las respuestas de dispositivos, pack y
  detalle de sala. Las filas existentes sin clasificar se muestran como `UNKNOWN` (“origen sin
  declarar”); no se infiere Tuya ni Zigbee a partir de `kind`, `external_id` o metadatos.
- **RF-144.6**: El panel muestra una insignia visible de transporte y una etiqueta de estado de
  provisión: borrador, asociado, pendiente de mapping, esperando primera señal, operativo,
  degradado o atención.
- **RF-144.7**: La sala `almacenZigbee` se presenta como piloto Zigbee independiente y no se
  confunde visualmente con el almacén existente.
- **RF-144.8**: Los formularios nuevos deben ser operables por teclado, con diálogo accesible,
  foco gestionado y anuncios `aria-live` para asociaciones y errores.

## RF-145: Ingesta MQTT definitiva de puerta y presencia

- **RF-145.1**: Los topics definitivos son `zigbee2mqtt/almacen-zb-puerta`,
  `zigbee2mqtt/almacen-zb-presencia` y `zigbee2mqtt/almacen-zb-luz`. El mapa productivo no puede
  contener nombres `*-oficina`.
- **RF-145.2**: La puerta mapea `contact=true → OPEN` y `contact=false → CLOSED`. Esta semántica
  debe probarse explícitamente para evitar una inversión que afecte a coreografía, luz y salidas.
- **RF-145.3**: La presencia mapea `presence=true → PRESENT` y `presence=false → ABSENT`.
  `illuminance`, `target_distance`, `linkquality`, ajustes de radar, `update` y metadatos OTA no
  generan eventos de dominio.
- **RF-145.4**: `availability` es solo telemetría de disponibilidad. `offline` no equivale a
  ausencia, no cierra estancia, no apaga la luz y no crea un evento de salida.
- **RF-145.5**: Todo evento se audita con `provider=ZIGBEE2MQTT`, topic, entidad, valor,
  `received_at` UTC con milisegundos y motivo de aplicación o descarte. No se guarda el payload
  completo si contiene datos innecesarios.
- **RF-145.6**: El orden y la deduplicación siguen siendo responsabilidad del dominio. Una
  reentrega MQTT no puede producir una segunda transición; una transición real posterior con el
  mismo valor sí debe aplicarse.
- **RF-145.7**: El arranque tardío del consumidor no puede convertir un estado retenido o cacheado
  en una transición nueva. Los estados de arranque se etiquetan como `bootstrap`, con edad, y solo
  actualizan el último valor conocido.
- **RF-145.8**: La configuración MQTT recomendada es QoS 1 para puerta y relé, QoS 0 para el
  radar, `retain=true` solo para puerta y relé, y filtrado de atributos del radar no usados. Cualquier
  cambio debe quedar documentado por dispositivo.
- **RF-145.9**: El consumidor no ejecuta `/get`, interview remoto ni ninguna lectura bajo demanda
  sobre `contact` o `presence`; ambos son push-only.
- **RF-145.10**: El flujo Zigbee no importa, instancia ni invoca clientes, credenciales, URLs o
  temporizadores de Tuya. Una guardia automática debe impedirlo.

## RF-146: Buffer de entrada duradero con ACK posterior a persistencia

- **RF-146.1**: Se sustituye el consumo directo con `mosquitto_sub` por un ingreso MQTT que
  confirma QoS 1 **solo después** de persistir el mensaje en un spool local duradero. No se
  confirma al broker un evento que todavía no está en disco.
- **RF-146.2**: Cada registro del spool contiene versión de esquema, topic, payload, hash,
  `received_at`, QoS, flag de duplicado y estado de procesamiento. La escritura usa fichero
  temporal, `fsync` del fichero y del directorio, y `rename` atómico.
- **RF-146.3**: Un consumidor de dominio separado procesa el spool en orden, normaliza y entrega a
  `IotSessionService`. No se elimina ni marca como completado un registro antes de confirmar el
  procesamiento del dominio.
- **RF-146.4**: La garantía contratada es **at-least-once desde el broker hasta el spool** más
  idempotencia de dominio. No se declara exactly-once ni atomicidad entre broker y base de datos.
- **RF-146.5**: Ante fallo de dominio se aplica reintento con backoff acotado y, tras el límite,
  cuarentena con diagnóstico. Un registro corrupto no bloquea el resto.
- **RF-146.6**: El spool tiene límites de antigüedad, número y tamaño. Al alcanzarlos se aplica
  backpressure o se detiene el ACK; nunca se descartan silenciosamente eventos para “seguir
  consumiendo”.
- **RF-146.7**: Existe una herramienta de inspección y replay manual del spool. El replay no
  consulta sensores, no usa Tuya y no duplica efectos gracias a la deduplicación de dominio.
- **RF-146.8**: Se exponen métricas operativas: pendientes, procesados, cuarentena, antigüedad del
  más antiguo, última recepción y última entrega al dominio.
- **RF-146.9**: El spool vive fuera de Git, con permisos restrictivos, y no contiene credenciales
  MQTT ni datos de Tuya.

## RF-147: Luz Zigbee operativa y control manual

- **RF-147.1**: El ZBMINIL2 se integra como `SWITCH` operativo, no como mera telemetría. La
  coreografía existente puede encenderlo y apagarlo.
- **RF-147.2**: Las órdenes se publican en `zigbee2mqtt/almacen-zb-luz/set` con
  `{"state":"ON"}` o `{"state":"OFF"}` y QoS 1. No se usa `TOGGLE` ni se hacen lecturas repetidas.
- **RF-147.3**: Una orden solo se considera aplicada cuando llega un reporte de estado MQTT con el
  valor solicitado. El PUBACK del broker solo prueba entrega al broker, no cambio físico.
- **RF-147.4**: Si no llega confirmación dentro de un timeout configurable, el estado queda
  `unconfirmed` con auditoría y el panel lo muestra. No hay reintentos infinitos ni polling.
- **RF-147.5**: Zigbee2MQTT debe configurarse con `optimistic:false` y `power_on_behavior:off`
  para este dispositivo. Los 2–3 reportes por orden se deduplican.
- **RF-147.6**: El panel permite control manual `ON`/`OFF` con la misma autorización que las
  acciones del almacén. La acción manual queda auditada con usuario, hora y resultado.
- **RF-147.7**: Un cambio manual físico del interruptor actualiza el panel por push, sin sondeo.
- **RF-147.8**: La instalación eléctrica del relé la realiza únicamente un electricista autorizado,
  con circuito desenergizado y comprobación final. El software no sustituye ninguna medida de
  seguridad eléctrica.

## RF-148: Algoritmo de presencia por radar con cámara conservada como respaldo

- **RF-148.1**: Deben existir modos de decisión por sala configurables:
  `camera_fusion` (comportamiento F88 actual), `radar_door` (radar con corroboración de puerta, sin
  cámara), `radar_only_shadow` (calcula radar-only pero no actúa), `radar_only` (radar como
  decisión principal, sin cámara ni requisito de puerta) y `mixed` (puerta cerrada → `radar_door`;
  puerta abierta → `radar_only`, para salidas con la puerta abierta).
- **RF-148.2**: El modo por defecto de `almacenZigbee` será `mixed` hasta completar la aceptación;
  `radar_only` solo se activa tras aprobación explícita. El modo `camera_fusion` se
  conserva intacto para las salas actuales y como rollback.
- **RF-148.3**: El algoritmo parte de los eventos push recibidos, no de lecturas adicionales. Cada
  episodio de presencia se evalúa con evidencia temporal: número de reportes, separación entre
  ellos, duración del episodio, transición de subida, huecos y corroboración de puerta si el modo
  la admite.
- **RF-148.4**: La presencia candidata se confirma al alcanzar el umbral configurado. La
  configuración mínima por tipo de sala incluye: reportes de confirmación, ventana de confirmación,
  duración mínima del episodio, tiempo de sostenimiento ante huecos, reportes de ausencia, ventana
  de ausencia, ventana de puerta y antigüedad máxima.
- **RF-148.5**: `ABSENT` explícito se aplica siempre y no puede quedar bloqueado por un filtro de
  ruido. La ausencia se confirma con los reportes configurados o con la combinación equivalente que
  se apruebe en diseño; la falta de reportes por sí sola **no** confirma ausencia.
- **RF-148.6**: Un sensor que deja de reportar se marca `stale`/`sin datos`, conserva el último
  estado confirmado y no simula una salida. La interfaz no pinta ocupación confirmada con datos
  vencidos.
- **RF-148.7**: La confirmación de presencia nunca se basa en `target_distance`, iluminancia ni
  LQI. `target_distance` puede mostrarse como diagnóstico.
- **RF-148.8**: El algoritmo debe soportar ocupación continua de 24 h o más sin exigir una sala
  vacía previa, sin cierres automáticos por tiempo y sin degradar una presencia sostenida.
- **RF-148.9**: Un `PRESENT` que no alcanza evidencia suficiente se audita como
  `uncorroborated`/`candidate` y no crea visita, grabación, apertura ni luz. El objetivo de
  aceptación es cero efectos falsos, aunque el sensor emita señales erróneas.
- **RF-148.10**: En `radar_only_shadow` se registran en paralelo la decisión radar y la decisión de
  referencia (cámara o puerta) para medir discrepancias, sin cambiar el comportamiento operativo.
- **RF-148.11**: El algoritmo de cámara de F88 no se elimina ni se desactiva globalmente. Sigue
  disponible por configuración y se usa como referencia/rollback.
- **RF-148.12**: La decisión final, el modo, la evidencia, el motivo de descarte y las marcas de
  frescura se exponen de forma aditiva al panel y a la auditoría.

## RF-149: Panel del almacén Zigbee

- **RF-149.1**: `/almacen` debe poder operar la sala `almacenZigbee` sin mezclarla con el almacén
  actual; la selección de sala y el título deben identificar el piloto Zigbee.
- **RF-149.2**: El panel muestra para cada sensor: transporte, valor confirmado, edad del último
  evento, estado `stale`, modo de presencia y motivo de descarte cuando aplique.
- **RF-149.3**: Se distingue visualmente presencia confirmada, presencia candidata/no corroborada y
  ausencia confirmada. No se usa el mismo indicador para las tres.
- **RF-149.4**: Se muestra la salud del buffer: pendientes, cuarentena, antigüedad y última entrega.
- **RF-149.5**: El panel permite controlar la luz Zigbee y muestra el resultado confirmado, la orden
  pendiente o el fallo, sin polling.
- **RF-149.6**: El panel no ofrece “refrescar sensores” ni ninguna acción que pueda derivar en una
  lectura Tuya para los dispositivos Zigbee.
- **RF-149.7**: Los estados de transporte, provisión y frescura se comunican con texto además de
  color y son accesibles por teclado y lector de pantalla.

## RF-150: Aceptación, despliegue gradual y rollback

- **RF-150.1**: Antes de activar producción deben pasar las pruebas unitarias, de integración y la
  regresión completa `bash api/bin/run-tests.sh` con 0 fallos.
- **RF-150.2**: La aceptación física incluye: 10 ciclos de puerta con orden y deduplicación;
  entrada, permanencia y salida real; ocupación continua prolongada; periodos de sala vacía sin
  efectos falsos; ciclos de luz con confirmación; reinicio de worker, broker y base de datos; y
  recuperación del spool.
- **RF-150.3**: La aceptación de presencia exige cero visitas, grabaciones, luces o aperturas
  provocadas por presencia no confirmada, y cero entradas reales perdidas en el guion de pruebas.
  Los falsos `PRESENT` crudos se documentan y deben quedar descartados por el algoritmo.
- **RF-150.4**: La validación debe cubrir tanto actividad como ocupación continua de al menos 24 h;
  no se exige que la sala esté vacía durante un tiempo predeterminado.
- **RF-150.5**: La migración es por dispositivo: puerta, presencia y luz. Cada una tiene criterio de
  aceptación, ventana, responsable y rollback individual.
- **RF-150.6**: El rollback desactiva solo la fuente Zigbee del dispositivo afectado, restaura la
  fuente anterior si existe y conserva auditoría, spool y topología. No borra datos.
- **RF-150.7**: Las guardias F74/F78 deben demostrar que no aparece ningún poller, temporizador,
  REST Tuya ni servicio eliminado. BLOCK 35 y las guardias F90 siguen en verde.
- **RF-150.8**: El cierre de cada fase debe informar cambios, verificación y siguiente fase, y
  actualizar los cuatro documentos SDD con los resultados reales.

## RF-151: Endurecimiento del canal local

- **RF-151.1**: El broker MQTT y la UI de Zigbee2MQTT permanecen en loopback o red de confianza,
  con autenticación y ACL aprobadas antes de exponerse fuera de ese límite.
- **RF-151.2**: Las credenciales MQTT no se pasan como argumentos de proceso ni se escriben en
  logs, mapas o spool. El ingreso las lee de entorno o fichero restringido.
- **RF-151.3**: `POST /almacen-api/motion` se restringe a loopback, worker autenticado o proxy de
  confianza; no puede aceptar movimiento arbitrario desde la LAN sin control.
- **RF-151.4**: Las herramientas de replay e inspección del spool son de solo lectura por defecto;
  el replay requiere confirmación explícita y deja auditoría.
- **RF-151.5**: Los backups de Zigbee2MQTT y del spool no se versionan y conservan permisos
  restrictivos.

# Fase 90: Integración de software Zigbee local — software, banco y dispositivos

## Contexto y alcance

Esta entrega implementa únicamente el software host-agnóstico previo a hardware; no instala,
configura ni despliega el broker, Zigbee2MQTT o hardware. La validación de modelos y la migración
física quedan para una fase posterior. Parte del antecedente
`.specs/specs/plan-control-local.md`: la PoC previa de control local Tuya no migra producción
y sus hallazgos no prueban capacidades de los equipos Zigbee nuevos.

El orden aprobado es: banco de pruebas en la oficina; tras su aceptación, los mismos equipos
se instalarán en el almacén de bebidas del hotel. La coexistencia con Tuya será temporal y la
migración será de un dispositivo cada vez, con rollback por dispositivo.

Hardware confirmado para recepción, no para capacidades aún verificadas:

| Rol previsto | Equipo |
|---|---|
| Coordinador | SONOFF Dongle-M EFR32MG24 con PoE y Ethernet |
| Puerta | SONOFF SNZB-04P |
| Presencia | SONOFF SNZB-06P |
| Relé | SONOFF ZBMINIL2 sin neutro |

## RF-133: Arquitectura local y continuidad del dominio

- **RF-133.1**: La integración prevista usa Zigbee2MQTT y Mosquitto locales, seguidos por un
  adaptador MQTT hacia el `IotSessionService` existente.
- **RF-133.2**: El adaptador conservará el modelo canónico `device → pack → room`; no creará
  una asociación paralela directa de dispositivo a habitación.
- **RF-133.3**: Los cambios de puerta y presencia entrarán como eventos push. Se conservarán
  orden por `occurred_at`, deduplicación y auditoría de eventos recibidos/aplicados/descartados.
- **RF-133.4**: No se introducirá polling continuo de Tuya ni se reactivará ningún poller
  eliminado. Tuya queda solo como coexistencia temporal del dispositivo aún no migrado.

## RF-134: Descubrimiento y banco de pruebas

- **RF-134.1**: Antes de diseñar mapeos definitivos, se descubrirán en Zigbee2MQTT las
  exposiciones, valores, disponibilidad de batería y comportamiento de cada equipo recibido.
  Ninguna capacidad no observada se da por garantizada en esta especificación.
- **RF-134.2**: El banco de oficina verificará recepción MQTT, reinicio/reconexión, eventos de
  puerta, eventos de presencia y el control previsto del relé, con evidencia fechada por equipo.
- **RF-134.3**: No se autoriza el traslado al almacén hasta aprobar los documentos actualizados
  de requisitos, diseño, contratos y tareas con los hallazgos reales del banco.

## RF-135: Migración, seguridad y rollback

- **RF-135.1**: En el almacén se migrará un único dispositivo por vez; el dispositivo Tuya
  equivalente no se retirará hasta que se acepte la recepción del sustituto.
- **RF-135.2**: Cada corte tendrá criterios de aceptación, ventana, responsable y rollback al
  dispositivo Tuya anterior sin modificar el modelo de dominio.
- **RF-135.3**: El ZBMINIL2 es trabajo eléctrico obligatorio: solo un electricista disponible y
  autorizado podrá instalarlo, con circuito desenergizado, verificación de ausencia de tensión y
  comprobación final conforme a normativa local. No se permiten pruebas, cableado ni cambios en
  tensión por personal no cualificado.

## RF-136: Consumidor MQTT local, apagado por defecto

- **RF-136.1**: Implementar un worker PHP independiente del host, configurable por variables de
  entorno para activar/desactivar, host/puerto del broker, prefijo de topic y archivo JSON de mapa.
  El default es `ZIGBEE_MQTT_ENABLED=false`; no se inicia desde `start-all.sh`, systemd ni cron en
  esta entrega. Si se habilita, un mapa ausente o sin dispositivos debe hacer fallar el arranque.
- **RF-136.2**: El transporte usa `mosquitto_sub` (cliente oficial Mosquitto, MQTT 3.1.1 o posterior)
  con argumentos sin shell. Se elige el binario ya asociado al broker planificado en vez de añadir
  un paquete PHP/Node o implementar el protocolo MQTT propio. La presencia del binario se valida
  solamente al activar el worker; no se instala en este cambio.
- **RF-136.3**: El mapa configurable relaciona topic Zigbee2MQTT con `device.external_id` y define
  explícitamente para cada entidad estándar `contact`, `occupancy` o `state` el sensor canónico y
  los valores admitidos. No habrá conversiones implícitas ni mappings específicos de SNZB. Los
  mensajes `availability` solo son telemetría de disponibilidad y nunca se convierten en ABSENT.
- **RF-136.4**: El worker resuelve el dispositivo por `external_id`, luego la habitación por el pack
  (`device → pack → room`) y entrega cada señal válida a `IotSessionService::processEvent()`. No
  escribe `iot_sessions`, `presence_events` ni otro estado de dominio directamente. Los eventos
  guardan proveedor `ZIGBEE2MQTT`, hora de recepción UTC, metadatos acotados y un identificador
  determinista por topic/mensaje/entidad/segundo de recepción para soportar reentrega QoS y
  deduplicación existente sin colapsar transiciones posteriores al mismo valor.
- **RF-136.5**: Mensajes malformados, topic/dispositivo desconocido, entidad sin mapping y valor no
  permitido se descartan con diagnóstico sin mutar estado. Una desconexión/fin del cliente MQTT se
  reintenta con backoff exponencial acotado. El worker no invoca APIs Tuya, no lee credenciales de
  Tuya y no añade temporizadores, pollers ni lógica de sondeo cloud.
- **RF-136.6**: Se provee modo de entrada simulada por stdin/dry-run y tests unitarios sin broker,
  hardware, red ni base de datos para mapping, validación, deduplicación e incremento de backoff.
  La guardia de regresión debe comprobar que el worker permanece deshabilitado por defecto y no
  contiene una ruta de acceso a Tuya.
- **RF-136.7**: Se amplía la enumeración de `presence_events.provider` para auditar la nueva fuente.
  No se añaden rutas HTTP ni se cambia la forma de contratos existentes.
- **RF-136.8**: Esta entrega no provisiona devices/packs, no decide host definitivo, autenticación,
  TLS ni ACL del broker, no instala/configura Zigbee2MQTT/Mosquitto y no habilita servicios.
  Esas decisiones y la comprobación de payloads reales siguen bloqueadas hasta recibir hardware.
- **RF-136.9**: La suscripción usará QoS 1 y client id persistente configurable para permitir cola
  MQTT durante desconexión. Es entrega al menos una vez, no exactly-once: un fallo de base de datos
  tras la recepción puede requerir reconciliación; no se afirmará garantía superior a la del broker.
- **RF-136.10**: El worker construirá el mismo grafo de dominio que el API mediante una fábrica
  compartida; no duplicará reglas ni efectos post-commit. El consumidor no incorporará cliente ni
  llamadas REST Tuya, sondeos o temporizadores. Los efectos de actuador ya existentes en
  `IotSessionService` conservan su provider configurado para dispositivos aún no migrados.

## RF-137: Paquete de despliegue reproducible y aislado

- **RF-137.1**: Se entrega `deploy/zigbee/` como proyecto Compose propio con nombre de proyecto,
  red, puertos, volúmenes y directorios de datos exclusivos. No forma parte del despliegue de la
  aplicación hotelera ni se enlaza desde sus scripts de arranque.
- **RF-137.2**: El paquete es host-agnóstico: no contiene IPs de `oficina`, rutas absolutas de
  `oficina`, nombres de usuario del host ni referencias al árbol de trabajo local. Todo lo
  dependiente del host se declara en `.env`, con `.env.example` sin secretos.
- **RF-137.3**: Las imágenes de Mosquitto y Zigbee2MQTT se fijan obligatoriamente por variables
  (`MOSQUITTO_IMAGE`, `Z2M_IMAGE`). El despliegue falla cerrado si no están definidas o si usan
  `latest`; no se inventan versiones no verificables.
- **RF-137.4**: Por defecto los puertos publicados se ligan a `127.0.0.1` (broker MQTT y UI de
  Zigbee2MQTT), sin exposición a Internet. El cambio de bind requiere edición explícita y
  revisión de firewall por el operador del host definitivo.
- **RF-137.5**: El paquete no usa `privileged`, `network_mode: host`, namespaces PID/red del
  host ni montajes de `/`, `/dev`, del socket de Docker o del home completo. Aplica
  `cap_drop: [ALL]`, solo las capabilities imprescindibles, `no-new-privileges`, límites de
  CPU/memoria/PIDs, `read_only` donde sea viable, `tmpfs` mínimos y logs acotados.
- **RF-137.6**: Zigbee2MQTT se configura para adaptador TCP (`ZIGBEE_ADAPTER_HOST`,
  `ZIGBEE_ADAPTER_PORT=6638`), `adapter: ember`, `baudrate: 115200` y `rtscts: false` como
  valores iniciales a validar en banco. `permit_join: false` es el default. No se asumen
  modelos, entidades ni topics SNZB.
- **RF-137.7**: Los contenedores corren con `user:` no-root configurable
  (`MOSQUITTO_UID/GID`, `Z2M_UID/GID`), valores numéricos distintos de `0`. Los bind mounts de
  datos y el fichero de contraseñas pertenecen a esos UID/GID; los valores `1883`/`1000` son
  iniciales y deben confirmarse con las imágenes fijadas en el host real.

## RF-138: Preflight de solo lectura y despliegue idempotente

- **RF-138.1**: `preflight.sh` es estrictamente de solo lectura: comprueba Docker y Docker
  Compose, espacio libre mínimo, puertos libres, alcanzabilidad TCP del dongle y ausencia de
  otro proyecto Compose con el mismo nombre. No instala, reinicia, crea contenedores ni modifica
  el sistema; falla cerrado con diagnóstico claro.
- **RF-138.2**: `deploy.sh` valida `.env`, plantillas, UID/GID numéricos no-root y preflight
  antes de actuar. Como root crea/ajusta solo los directorios de datos del proyecto con modo
  `0700` y propietario configurado, y deja `passwd` en `0400`; sin root exige que esos
  propietarios ya sean correctos y aborta con instrucciones, sin elevar privilegios ni hacer
  `chown` silencioso. No sobrescribe secretos ni configuración existente, no imprime secretos y
  levanta únicamente su proyecto Compose.
- **RF-138.3**: Los secretos (credenciales MQTT, `secret.yaml`, `database.db` y backups) se
  provisionan fuera de Git. El repositorio solo contiene plantillas con placeholders inválidos
  evidentes y documentados.
- **RF-138.4**: Un fallo de validación, preflight o provisión deja el host sin contenedores
  nuevos del proyecto y sin cambios en servicios existentes.

## RF-139: Verificación, backup, restore y rollback

- **RF-139.1**: `verify.sh` comprueba estado y salud de los contenedores del proyecto, que los
  listeners estén ligados a loopback por defecto, una prueba MQTT controlada con el topic de
  verificación y que los logs recientes no contengan secretos. No modifica servicios del sistema.
- **RF-139.2**: `backup.sh` genera un `tar.gz` con configuración y datos de Zigbee2MQTT
  (incluyendo `database.db`, `configuration.yaml`, `secret.yaml` y `coordinator_backup.json`
  cuando exista) y su `sha256`, sin imprimir contenido. Los backups son locales, restrictivos y
  quedan fuera de Git.
- **RF-139.3**: `restore.sh` exige confirmación explícita, verifica el archivo y restaura en un
  destino nuevo; no sobrescribe datos vivos. Advierte de que, antes de promover, el
  administrador debe ajustar manualmente los propietarios de `data/` a los UID/GID configurados
  (no ejecuta `chown`). La promoción a producción es un paso manual del operador tras parar el
  proyecto.
- **RF-139.4**: `rollback.sh` ejecuta únicamente el `down` del proyecto Compose y conserva
  volúmenes y datos. La eliminación de datos nunca es la acción por defecto.

## RF-140: No interferencia con el host de banco

- **RF-140.1**: El paquete no modifica red, Docker preexistente, firewall, systemd, servicios del
  sistema, escritorio ni agentes de cámara. No se añaden unidades, cron ni wiring en
  `start-all.sh`/`stop-all.sh`.
- **RF-140.2**: `oficina` se considera banco de pruebas y ordenador de trabajo: no se ejecuta el
  despliegue ni se toca su Docker, red o servicios como parte de esta entrega.
- **RF-140.3**: La verificación de no interferencia se realiza con tests estáticos: no se
  requieren Docker, red, broker ni hardware para aprobar la entrega.

## RF-141: Pruebas y entrega pre-host

- **RF-141.1**: Se añade `api/tests/Unit/ZigbeeDeployPackageTest.php` auto-descubierto con
  comprobaciones de archivos, prohibiciones de seguridad, binds loopback, `permit_join: false`,
  imágenes sin `latest`, ausencia de secretos/IPs/rutas de `oficina`, `set -eu` en scripts y
  ausencia de wiring en arranque/systemd.
- **RF-141.2**: Se añade BLOCK 63 al runner con marcadores F90 y guardias de no interferencia,
  sin Docker, red ni hardware.
- **RF-141.3**: La validación incluye `bash -n` de todos los scripts, parseo YAML con Python y
  `shellcheck` cuando esté disponible. El README declara requisitos, provisión de secretos,
  banco, traslado al host definitivo, backup/restore de la red Zigbee y rollback.
- **RF-141.4**: La entrega no afirma haber desplegado ni validado hardware; deja explícito qué
  falta cuando exista el host definitivo.

## RF-142: Inventario de los tres dispositivos validados en banco (2026-10-26)

- **RF-142.1**: Se documentan como emparejados y operativos en el banco `oficina`:
  `puerta-oficina` (SONOFF SNZB-04P, EndDevice, IEEE `0xc09b9efffef431fb`),
  `presencia-oficina` (Tuya ZY-M100-S_2, Router, IEEE `0xa4c138b2a3c49dbe`) y
  `luz-oficina` (SONOFF ZBMINIL2, EndDevice, IEEE `0xf044d3fffecd9e8e`).
- **RF-142.2**: Las capacidades documentadas deben ser observadas en Zigbee2MQTT; no se
  presuponen funciones por el nombre comercial ni por el manual del fabricante.
- **RF-142.3**: El SNZB-04P queda validado en banco para `contact` (cerrado/abierto), `tamper`,
  batería y persistencia tras reinicio. Su alcance/ubicación real sigue pendiente.
- **RF-142.4**: El ZY-M100-S_2 queda emparejado y publica `presence`, `illuminance` y parámetros
  de radar. Su retorno a `false`, falsos positivos, latencia, fiabilidad de `target_distance` y
  volumen de mensajes quedan pendientes de caracterización.
- **RF-142.5**: El ZBMINIL2 queda validado con lámpara en 3 ciclos ON/OFF, con confirmación de
  estado por MQTT y respuesta física. No es router Zigbee; `S1`/`S2` quedan sin conectar en la
  prueba. Botón físico, interruptor externo y comportamiento tras corte siguen pendientes.
- **RF-142.6**: La documentación de banco no contiene contraseñas, claves de red ni contenido de
  `.env`; los backups con secretos permanecen fuera de Git.

# Fase 1: Robustez firmware ESP32 QR Reader

## RF-1: Watchdog Timer
- **RF-1.1**: El ESP32 debe configurar un watchdog hardware (`esp_task_wdt_init`) con timeout de 60 segundos. (Nota de implementación: en Arduino-ESP32 core 3.x / IDF 5.x la llamada usa `esp_task_wdt_config_t{timeout_ms=60000, idle_core_mask=0, trigger_panic=true}`; en core 2.x legado `esp_task_wdt_init(60, true)`.)
- **RF-1.2**: El `loop()` principal debe resetear el watchdog (`esp_task_wdt_reset`) en cada iteración.
- **RF-1.3**: Si el código se bloquea >60s (delay infinito, deadlock, crash lógico), el watchdog debe forzar un reinicio automático del ESP32.

## RF-2: Eliminar delays bloqueantes del loop()
- **RF-2.1**: El `delay(1)` al final del loop (L639) se elimina → reemplazar por `yield()` o `vTaskDelay(1)`.
- **RF-2.2**: El `delay(1000)` en la ruta `hasPending && !ensureWiFi()` (L464) se reemplaza por una máquina de estados no bloqueante basada en `millis()`.
- **RF-2.3**: El `delay(3000)` en `relayPulse()` (L143) se reemplaza por un timer no bloqueante: `relayOn()` inmediato, `relayOff()` programado a `millis() + OPEN_DURATION_MS`.
- **RF-2.4**: El `delay(4500)` en `wifiConnectedFeedback()` (L102) se reemplaza por un timer no bloqueante: LED ON inmediato, LED OFF programado a `millis() + LED_ON_MS`.
- **RF-2.5**: Los `delay(500)` en `connectWithNvs()` (L181) y `delay(500)` en `ensureWiFi()` (L239) se mantienen en `setup()` (fuera del loop, no críticos).

## RF-3: Prevenir fragmentación de heap en construcción de JSON
- **RF-3.1**: Cada `String` usado para construir cuerpos JSON debe llamar a `.reserve(N)` antes de las concatenaciones, con N ≥ tamaño máximo esperado del cuerpo.
- **RF-3.2**: El `String body` en el POST de validación QR (L483) debe reservar 600 bytes.
- **RF-3.3**: El `String body` en `sendIdentify()` (L251) debe reservar 200 bytes.
- **RF-3.4**: El `String` del heartbeat batch (L534) debe reservar 250 bytes.
- **RF-3.5**: El `String` de command-result (L588-594) debe reservar 350 bytes.

## RF-4: Auto-reinicio si WiFi caído > 2 minutos
- **RF-4.1**: El ESP32 debe llevar un contador de tiempo sin WiFi (`wifiDownSince`).
- **RF-4.2**: En cada iteración del loop, si WiFi está desconectado y `wifiDownSince == 0`, registrar `millis()` actual.
- **RF-4.3**: Si WiFi sigue desconectado y han pasado >120 segundos desde `wifiDownSince`, ejecutar `ESP.restart()`.
- **RF-4.4**: Si WiFi se reconecta, reiniciar `wifiDownSince = 0`.

## RF-5: Regresión — mantener funcionalidad existente
- **RF-5.1**: El flujo de validación QR (POST /api/v1/qr/validate) debe seguir funcionando exactamente igual.
- **RF-5.2**: El relay debe activarse durante `OPEN_DURATION_MS` (3s) al recibir HTTP 200.
- **RF-5.3**: El heartbeat cada 30s debe seguir funcionando.
- **RF-5.4**: El botón identify (GPIO4) debe seguir funcionando.
- **RF-5.5**: El comando F33 (check SCANNER/LOCK) debe seguir funcionando.
- **RF-5.6**: La conexión WiFi vía NVS + WiFiManager debe seguir funcionando.
- **RF-5.7**: El LED de feedback (GPIO2) debe encenderse `LED_ON_MS` (4500ms) al conectar WiFi por primera vez.

## RF-6: Diagnóstico — log de heap
- **RF-6.1**: En cada heartbeat (cada 30s), incluir `ESP.getFreeHeap()` en el log Serial.
- **RF-6.2**: Si el heap libre baja de 20KB, loguear un warning.

---

# Fase 35: Detección de anomalías en el flujo de sensores

## Contexto

El sistema Cerraduras gobierna el ciclo de vida de una estancia hotelera mediante 4 máquinas de estado acopladas: **Stay** (RESERVED → OCCUPIED → EXITED → CLOSED), **Room** (FREE → RESERVED → OCCUPIED → FREE), **IoT Session** (door_state × presence_state), y **QR Credential** (issued → consumed → expired).

El flujo correcto de entrada y salida está gobernado por dos tipos de sensores físicos:
- **PROXIMITY** (contacto magnético en la puerta): valores `OPEN` / `CLOSED`
- **PRESENCE** (radar mmWave en la habitación): valores `PRESENT` / `ABSENT`

Una **anomalía** es cualquier secuencia de eventos de sensores que viola el flujo físico esperado dado el estado actual del sistema. No son bugs del software, sino señales de que algo inesperado está ocurriendo en el mundo físico (fallo de sensor, intrusión, fraude, olvido).

## Catálogo de anomalías (A1–A8)

### A1 — Presencia detectada sin apertura de puerta previa
- **RF-35.A1.1**: El sistema debe detectar cuando `presence_state` transita a `PRESENT` sin que exista un evento `PROXIMITY=OPEN` en la sesión IoT actual.
- **RF-35.A1.2**: La ventana de búsqueda hacia atrás para el evento de apertura debe ser desde `first_entry_at` del stay activo (si existe) o desde la última transición a `FREE` de la room.
- **RF-35.A1.3**: Severidad: **ALTA**.

### A2 — Presencia detectada en habitación sin stay activo
- **RF-35.A2.1**: El sistema debe detectar cuando `presence_state = PRESENT` y la room **no** tiene un stay en estado `OCCUPIED` ni `EXITED` (room efectivamente `FREE`).
- **RF-35.A2.2**: Esta anomalía cubre tanto la presencia inicial sin stay como la persistencia de presencia tras un checkout.
- **RF-35.A2.3**: Severidad: **ALTA**.

### A3 — Apertura de puerta sin QR validado y sin stay activo
- **RF-35.A3.1**: El sistema debe detectar cuando `door_state` transita a `OPEN` en una room cuyo stay más reciente no es `OCCUPIED` ni tiene un QR validado en los últimos N segundos (N = 30s por defecto, configurable).
- **RF-35.A3.2**: Quedan excluidas las aperturas por comando de administración (`LOCK_OPEN` vía dashboard).
- **RF-35.A3.3**: Severidad: **CRÍTICA**.

### A4 — Presencia persistente sin actividad de puerta durante tiempo prolongado
- **RF-35.A4.1**: El sistema debe detectar cuando `presence_state = PRESENT` de forma ininterrumpida durante más de `duracion_minutos + umbral_horas` (umbral por defecto: 2h) sin ningún evento `PROXIMITY` (ni OPEN ni CLOSED) en ese intervalo.
- **RF-35.A4.2**: Debe distinguirse del overstay normal (que también implica exceso de tiempo pero con actividad de puerta normal).
- **RF-35.A4.3**: Severidad: **ALTA** (posible huésped incapacitado o sensor atascado).

### A5 — Salida detectada (stay → EXITED) sin apertura de puerta de salida reciente
- **RF-35.A5.1**: El sistema debe detectar cuando la regla de salida dispara (`stay.status → EXITED`) pero el último `PROXIMITY=OPEN` ocurrió hace más de 2 horas (o nunca ocurrió tras el `first_entry_at`).
- **RF-35.A5.2**: Indica que el sensor de puerta falló en detectar la apertura de salida, o que la regla de salida se disparó incorrectamente por un falso ABSENT del radar.
- **RF-35.A5.3**: Severidad: **MEDIA**.

### A6 — Presencia detectada tras salida (re-entrada no autorizada)
- **RF-35.A6.1**: El sistema debe detectar cuando, tras un `EXITED` confirmado, se recibe un evento `PRESENCE=PRESENT` sin que exista un QR validado que justifique una nueva entrada.
- **RF-35.A6.2**: El periodo de vigilancia post-exit debe ser al menos hasta que la room sea asignada a un nuevo stay (o indefinidamente si la room queda FREE).
- **RF-35.A6.3**: Severidad: **ALTA**.

### A7 — Puerta abierta con ausencia prolongada (habitación desatendida)
- **RF-35.A7.1**: El sistema debe detectar cuando `door_state = OPEN` y `presence_state = ABSENT` de forma simultánea durante más de `max_open_absent_seconds` (por defecto: 120s).
- **RF-35.A7.2**: No debe activarse durante la salida normal (donde OPEN+ABSENT es transitorio hasta que la puerta se cierra).
- **RF-35.A7.3**: Severidad: **MEDIA**.

### A8 — Flapping de sensor (oscilación rápida de estado)
- **RF-35.A8.1**: El sistema debe detectar cuando un mismo sensor (PROXIMITY o PRESENCE) cambia de estado más de `flapping_threshold` veces dentro de una ventana de `flapping_window_seconds`.
- **RF-35.A8.2**: Umbrales por defecto: 5 transiciones en 30 segundos.
- **RF-35.A8.3**: Severidad: **BAJA** (hardware defectuoso, no evento de negocio).

## Requisitos funcionales del sistema de anomalías

### RF-35.1: Catálogo de anomalías
- **RF-35.1.1**: El sistema debe reconocer los 8 tipos de anomalía (A1–A8) definidos en el catálogo.
- **RF-35.1.2**: Cada tipo de anomalía tiene un código único, nombre, severidad, y descripción.
- **RF-35.1.3**: La severidad sigue la escala: `LOW`, `MEDIUM`, `HIGH`, `CRITICAL`.

### RF-35.2: Detección en tiempo real
- **RF-35.2.1**: La detección de anomalías debe ejecutarse como paso adicional en el pipeline de procesamiento de eventos de sensor (`IotSessionService::processEvent()`), después de actualizar el estado IoT y antes de evaluar la regla de salida.
- **RF-35.2.2**: Las anomalías A4 (presencia sin actividad de puerta), A7 (puerta abierta sin presencia) y A8 (flapping) requieren evaluación periódica además de por evento, ya que dependen de ventanas temporales.
- **RF-35.2.3**: Las anomalías deben detectarse en ambos modos: producción (Tuya/Pulsar) y simulación (`/sim/*`).

### RF-35.3: Estado y ciclo de vida
- **RF-35.3.1**: Cada anomalía detectada debe persistirse con estado: `OPEN`, `ACKNOWLEDGED`, `DISMISSED`.
- **RF-35.3.2**: Una anomalía `OPEN` no debe volver a generarse para la misma room y mismo tipo mientras la anterior no haya sido reconocida (deduplicación por room + tipo + estado OPEN).
- **RF-35.3.3**: Una anomalía `OPEN` debe transitar automáticamente a `DISMISSED` si la condición que la originó deja de cumplirse (ej. A7: se cierra la puerta).

### RF-35.4: Exposición en API
- **RF-35.4.1**: El endpoint `GET /api/v1/rooms/{id}/live` debe incluir las anomalías activas (`OPEN`) para esa room.
- **RF-35.4.2**: Debe existir un endpoint `GET /api/v1/anomalies` con filtros por room, severidad, tipo y estado.
- **RF-35.4.3**: Debe existir un endpoint `POST /api/v1/anomalies/{id}/acknowledge` para marcar una anomalía como revisada.

### RF-35.5: Trazabilidad y auditoría
- **RF-35.5.1**: Cada anomalía debe registrar `detected_at`, `room_id`, `stay_id` (si aplica), `anomaly_type`, y los `context_data` (snapshot del estado IoT en el momento de detección).
- **RF-35.5.2**: Los cambios de estado (`ACKNOWLEDGED`, `DISMISSED`) deben auditarse con `acted_by`.
- **RF-35.5.3**: Las anomalías no bloquean el flujo normal de negocio (QR, exit, lock). Son puramente informativas y de auditoría.

### RF-35.6: Dashboard
- **RF-35.6.1**: El panel debe mostrar un indicador visual de anomalías activas por room (badge/icono en la vista de rooms).
- **RF-35.6.2**: El panel debe tener una vista de lista de anomalías con filtros y capacidad de acknowledge.
- **RF-35.6.3**: Las anomalías de severidad `HIGH` o `CRITICAL` deben destacarse visualmente (color rojo/naranja) respecto a `MEDIUM` (amarillo) y `LOW` (gris).

---

# Fase 36: Monitoreo de batería del sensor de puerta MC400D

## Contexto

El sensor magnético de puerta MC400D (PROXIMITY) es el único dispositivo del sistema que funciona con pilas. La API de Tuya reporta el nivel de batería a través de los siguientes Data Points (DPs):

| DP Code | Descripción |
|----------|-------------|
| `battery_percentage` | Porcentaje de batería (0-100) |
| `battery_state` | Estado cualitativo (low/medium/high) |
| `battery_value` | Voltaje mV de la batería |

Estos DPs llegan en cada push webhook de Tuya (junto con `doorcontact_state` en cada evento de apertura/cierre) y también son consultables vía la API de Tuya `/v1.0/iot-03/devices/{id}/status`.

Actualmente el sistema recibe estos DPs pero los descarta sin persistirlos (clasificados como `INFO_DPS` en `TuyaSensorIngress`).

## Requisitos funcionales

### RF-36.1: Persistencia de batería desde push webhook
- **RF-36.1.1**: Cuando el webhook de Tuya notifica un evento del sensor MC400D que incluya el DP `battery_percentage`, el sistema debe persistir su valor en el campo `battery_pct` del dispositivo correspondiente en la tabla `devices`.
- **RF-36.1.2**: La persistencia debe ocurrir incluso si el resto de DPs del push son solo informativos (sin cambios en `doorcontact_state`).
- **RF-36.1.3**: El valor debe redondearse a entero (0-100).

### RF-36.2: Consulta de batería bajo demanda
- **RF-36.2.1**: Debe existir un endpoint que, dado un `device_id`, consulte la API de Tuya (`GET /v1.0/iot-03/devices/{id}/status`) y devuelva el valor actual de `battery_percentage`.
- **RF-36.2.2**: El valor consultado debe persistirse en `devices.battery_pct` tras cada consulta exitosa.
- **RF-36.2.3**: El endpoint debe funcionar tanto para dispositivos PROXIMITY como PRESENCE (si aplicara en el futuro).

### RF-36.3: Exposición de batería en API de dashboard
- **RF-36.3.1**: El endpoint `GET /dashboard-api/device-status?room_id=N` debe incluir el campo `battery_pct` para cada dispositivo.
- **RF-36.3.2**: El endpoint `GET /dashboard-api/pack-detail?pack_id=N` debe incluir el campo `battery_pct` para cada dispositivo.
- **RF-36.3.3**: El endpoint `GET /api/v1/rooms/{id}/live` debe incluir un campo `battery` con `{device_id, kind, label, pct, state}` para el dispositivo PROXIMITY de la habitación.

### RF-36.4: Umbrales de batería
- **RF-36.4.1**: El sistema debe clasificar el nivel de batería en 4 estados:
  - `"normal"`: `battery_pct > 20`
  - `"low"`: `10 < battery_pct <= 20`
  - `"critical"`: `battery_pct <= 10`
  - `"unknown"`: `battery_pct` es null
- **RF-36.4.2**: Esta clasificación debe aplicarse en todos los endpoints que exponen batería.

### RF-36.5: Panel de control
- **RF-36.5.1**: El CRM Panel debe mostrar, en el modal de detalle de habitación, el nivel de batería del sensor PROXIMITY (si existe en el pack).
- **RF-36.5.2**: El CRM Panel debe ofrecer un botón "Refrescar batería" que llame al endpoint on-demand y actualice el valor mostrado.
- **RF-36.5.3**: El dashboard de habitación (`dashboard.html`) debe mostrar el nivel de batería en el panel de dispositivos o sensores.

---

# Fase 37: Vista de anomalías con filtro de estado

## Contexto

F35 implementó la detección y listado de anomalías, pero la vista del panel solo mostraba anomalías `OPEN`. Al pulsar "Reconocer", la anomalía pasaba a `ACKNOWLEDGED` y desaparecía de la vista sin que el usuario pudiera consultarla después. Además, el worker `anomaly-scanner.php` solo auto-resolvía anomalías `OPEN`, dejando las `ACKNOWLEDGED` en un limbo perpetuo.

## Requisitos funcionales

### RF-37.1: Filtro de estado en el panel
- **RF-37.1.1**: El panel de anomalías debe incluir un filtro desplegable de estado con opciones: Pendientes (OPEN), Reconocidas (ACKNOWLEDGED), Histórico (DISMISSED), Todas (ALL).
- **RF-37.1.2**: El filtro por defecto debe ser OPEN (Pendientes), preservando el comportamiento actual.
- **RF-37.1.3**: Los demás filtros (habitación, tipo, severidad) deben combinarse con el filtro de estado.

### RF-37.2: Visualización adaptativa por estado
- **RF-37.2.1**: Cada fila de la tabla debe mostrar una columna "Estado" con badge de color (rojo=OPEN, naranja=ACKNOWLEDGED, verde=DISMISSED).
- **RF-37.2.2**: Solo las anomalías OPEN deben mostrar el botón "✓ Reconocer". Las ACKNOWLEDGED y DISMISSED deben mostrar quién actuó y cuándo.
- **RF-37.2.3**: El encabezado de la sección debe reflejar el filtro activo ("Anomalías — Pendientes", "Anomalías — Histórico", etc.).
- **RF-37.2.4**: El mensaje de lista vacía debe ser contextual ("Sin anomalías pendientes", "Sin anomalías reconocidas", etc.).

### RF-37.3: Auto-resolución de anomalías ACKNOWLEDGED
- **RF-37.3.1**: El worker `anomaly-scanner.php` debe evaluar tanto anomalías OPEN como ACKNOWLEDGED para auto-dismiss.
- **RF-37.3.2**: Cuando la condición desaparezca, una anomalía ACKNOWLEDGED debe transitar automáticamente a DISMISSED (igual que OPEN).

### RF-37.4: API — filtro "todas"
- **RF-37.4.1**: El endpoint `GET /api/v1/anomalies` debe soportar `status=ALL` para devolver anomalías de todos los estados.
- **RF-37.4.2**: Si no se especifica `status`, el comportamiento por defecto sigue siendo `OPEN` (retrocompatibilidad).

---
# Fase 38: Workers — Trabajadores del hotel con QR maestro

## Contexto

Actualmente el sistema solo gestiona QRs de huésped vinculados a estancias (`stays`). Los trabajadores del hotel (limpieza, mantenimiento, recepción, etc.) necesitan acceder a las habitaciones con un QR maestro permanente, sin estar sujetos a las reglas de estancia (cooldown, stay activo, time slots).

Cada trabajador tiene un QR fijo que actúa como llave universal. El sistema debe registrar cada entrada y salida, mostrar ocupación en tiempo real, y ofrecer métricas y alertas desde el panel CRM.

## RF-W1: CRUD de trabajadores

- **RF-W1.1**: El sistema debe permitir crear trabajadores con: nombre, rol, notas. El QR maestro se genera automáticamente al crear.
- **RF-W1.2**: El token QR se devuelve **una sola vez** en la respuesta de creación (mismo patrón que guest QR). Solo se persiste el hash SHA-256.
- **RF-W1.3**: El sistema debe permitir listar, ver detalle, editar y desactivar (soft delete) trabajadores.
- **RF-W1.4**: Al desactivar un trabajador (`active=false`), su QR debe quedar revocado inmediatamente.

## RF-W2: CRUD de roles de trabajador

- **RF-W2.1**: El sistema debe permitir crear, listar, editar y eliminar roles de trabajador.
- **RF-W2.2**: Cada rol define a qué `room_types` tiene acceso el trabajador (tabla pivote `worker_role_room_types`).
- **RF-W2.3**: No se puede eliminar un rol que tenga trabajadores asignados.

## RF-W3: Validación de QR maestro

- **RF-W3.1**: Endpoint `POST /api/v1/workers/qr/validate` que acepta `{token, room_id, device_id}`.
- **RF-W3.2**: El QR maestro **no** está sujeto a: cooldown de habitación, presencia de stay activo, time slots, ni límite de usos.
- **RF-W3.3**: El QR maestro **sí** verifica: firma HMAC, worker existe + activo, rol permite el room_type de la habitación.
- **RF-W3.4**: La validación exitosa abre la puerta y crea una `worker_session` (entrada).
- **RF-W3.5**: Si el worker ya tiene una sesión activa (no cerrada) en la misma habitación, se rechaza (no puede entrar dos veces sin haber salido).

## RF-W4: QR token del trabajador

- **RF-W4.1**: El token usa el mismo formato JWT que el guest QR, con discriminador `sub: "worker"` y claims: `wid` (worker_id), `jti`, `iat`, `exp`.
- **RF-W4.2**: La expiración del token es de ~10 años (QR fijo, no temporal).
- **RF-W4.3**: El endpoint `POST /api/v1/workers/{id}/qr` regenera el QR (revoca el anterior) y devuelve el nuevo token una sola vez.
- **RF-W4.4**: Al regenerar, se actualiza `workers.qr_jti` y `workers.qr_token_hash`. El token anterior deja de ser válido.

## RF-W5: Sesiones de trabajador (worker_sessions)

- **RF-W5.1**: Cada entrada de un trabajador a una habitación crea una `worker_session` con `entered_at`.
- **RF-W5.2**: La salida se detecta por sensores (no por QR). Cuando se detecta salida, se establece `exited_at` y `exit_kind` (EXIT_RULE o DOOR_EVENT).
- **RF-W5.3**: El sistema debe permitir consultar el histórico de sesiones de un trabajador y de una habitación.

## RF-W6: Regla de salida con trabajadores

- **RF-W6.1**: Escenario A — salida total (door CLOSED + absence sostenida): se cierran todas las `worker_sessions` activas en la habitación (`exit_kind=EXIT_RULE`), y luego se procesa el stay del huésped con el comportamiento actual.
- **RF-W6.2**: Escenario B — solo sale el worker (door CLOSED + presence PRESENT): al detectarse el cierre de puerta, si hay `worker_sessions` activas y presencia sigue detectada, se cierra la sesión más reciente del worker (`exit_kind=DOOR_EVENT`). El huésped se asume que permanece dentro.
- **RF-W6.3**: Se escribe un `access_event` con kind `WORKER_EXIT` por cada worker_session cerrada.

## RF-W7: Ocupación en tiempo real

- **RF-W7.1**: Endpoint `GET /api/v1/rooms/{id}/occupants` devuelve quién está dentro ahora: guests (stay activo) + workers (worker_sessions sin exited_at).
- **RF-W7.2**: Endpoint `GET /api/v1/workers/inside` devuelve todos los workers actualmente dentro de alguna habitación.

## RF-W8: Panel CRM — trabajadores y roles

- **RF-W8.1**: Vista de listado de trabajadores con filtro por rol y estado (activo/inactivo).
- **RF-W8.2**: Formulario de creación/edición con generación de QR (mostrado una sola vez).
- **RF-W8.3**: Vista de gestión de roles con asignación de room_types.
- **RF-W8.4**: Vista de detalle de trabajador con: historial de sesiones (habitación, entrada, salida, duración), contador de habitaciones visitadas hoy, ubicación actual, último acceso, tiempo medio por tipo de habitación.
- **RF-W8.5**: Vista de detalle de habitación enriquecida con: trabajadores que han entrado hoy, tiempo acumulado de servicio, último servicio.

## RF-W9: Alertas de trabajadores

- **RF-W9.1**: Alerta por tiempo excesivo: si un worker lleva más de X minutos (configurable, default 120) en una habitación, se genera una alerta visible en el panel.
- **RF-W9.2**: Alerta por hora extraña: si un worker entra a una habitación fuera del horario laboral configurable (default: 22:00–07:00), se genera una alerta.
- **RF-W9.3**: Las alertas deben ser visibles en el panel y registrarse en el sistema (audit_log o tabla específica).

---

# Fase 39: Identificación de fábrica integrada en ESP32 productivo

## Contexto

La identificación de fábrica se incorpora al sketch productivo existente
`docs/esp32-qr-reader/scanner-relay-prod.ino`; no existe ni se distribuirá un
firmware/sketch aislado para fábrica. Tras obtener WiFi mediante el flujo actual
(NVS + WiFiManager), la placa se anuncia automáticamente al backend para poder
ser identificada antes o después del montaje, sin asociarse automáticamente a
una habitación o pack.

El anuncio es trabajo auxiliar en segundo plano: mientras el backend responda
`PENDING`, se reintenta periódicamente y nunca bloquea QR, USB Host, relé,
GPIO4, watchdog, heartbeats ni command queue. `CLAIMED` detiene los anuncios
solo durante el arranque actual. El backend, no NVS ni el firmware, conserva el
estado autoritativo tras reflasheos, reinicios o borrados de NVS.

## RF-39.1: Identificador físico estable

- **RF-39.1.1**: El sketch productivo debe obtener `chip_id` exclusivamente de `ESP.getEfuseMac()`.
- **RF-39.1.2**: El `chip_id` debe serializarse en formato hexadecimal determinista, lowercase, sin separadores, y ser igual en cada arranque de la misma placa.
- **RF-39.1.3**: SSID, IP, MAC de interfaz WiFi y valores aleatorios no pueden ser la identidad principal.

## RF-39.2: Activación automática integrada

- **RF-39.2.1**: Se reutiliza el provisioning WiFi existente del sketch productivo (credenciales NVS + WiFiManager/AP cuando corresponda); F39 no introduce un modo WiFi ni AP de fábrica separado.
- **RF-39.2.2**: Cuando WiFi esté conectado, el sketch debe programar automáticamente el primer anuncio sin requerir GPIO4, un QR, una habitación o intervención del operador.
- **RF-39.2.3**: El anuncio debe ejecutarse como una máquina de estados temporizada y no bloqueante; conexiones, timeouts y reintentos no pueden usar esperas que impidan el loop operativo.

## RF-39.3: Anuncio idempotente y ciclo `PENDING`

- **RF-39.3.1**: El sketch debe enviar `chip_id` a `POST /api/v1/factory-devices/announce` y tratar cada envío como parte de una única alta lógica idempotente por `chip_id`.
- **RF-39.3.2**: El primer anuncio crea o mantiene un registro `PENDING`; timeout, pérdida de red, reinicio o reintento no crean duplicados.
- **RF-39.3.3**: Mientras una respuesta válida del backend indique `PENDING`, el sketch debe seguir programando anuncios periódicos durante ese arranque.
- **RF-39.3.4**: Los fallos transportables o respuestas no concluyentes deben registrar diagnóstico y reintentarse con intervalo acotado, sin alterar el flujo operativo.
- **RF-39.3.5**: El backend debe registrar como mínimo `chip_id`, `first_announced_at`, `last_announced_at` y `status`; anuncios repetidos preservan los datos de claim.

## RF-39.4: `CLAIMED`, fuente autoritativa y claim manual

- **RF-39.4.1**: Una respuesta válida `CLAIMED` debe detener los anuncios de F39 únicamente hasta que termine el arranque actual, sin detener ninguna capacidad productiva.
- **RF-39.4.2**: El sketch no debe persistir `CLAIMED` como verdad de negocio ni usar NVS para omitir el anuncio de futuros arranques.
- **RF-39.4.3**: Tras reflashear, borrar NVS o reiniciar, la placa debe volver a anunciar su mismo `chip_id`; el backend devuelve el estado persistente y sigue siendo la fuente autoritativa.
- **RF-39.4.4**: El panel CRM debe listar registros `PENDING` por `chip_id` y permitir un claim manual y explícito.
- **RF-39.4.5**: El claim cambia atómicamente `PENDING → CLAIMED`, registra actor y fecha, y crea o vincula un `devices.kind=RPI` con `external_id=chip_id`, sin pack ni habitación.
- **RF-39.4.6**: Un anuncio posterior nunca rebaja `CLAIMED`; repetir el claim devuelve el estado existente sin modificar `claimed_at` ni `claimed_by`.

## RF-39.5: No regresión del sketch productivo

- **RF-39.5.1**: F39 no debe bloquear, desactivar ni cambiar el flujo de QR ni los callbacks USB.
- **RF-39.5.2**: F39 no debe bloquear, desactivar ni cambiar relé, GPIO4/identify, watchdog, heartbeats o command queue.
- **RF-39.5.3**: F39 no debe requerir, asignar ni inferir una habitación o pack desde el anuncio; el claim tampoco asigna pack ni habitación.
- **RF-39.5.4**: El estado de fábrica es observacional y de inventario; no condiciona validación QR, apertura, sensores, sesiones, estancias ni comandos operativos.

## RF-39.6: Persistencia, seguridad y trazabilidad

- **RF-39.6.1**: `PENDING` y `CLAIMED` persisten exclusivamente en backend y sobreviven reinicios de servicio, reflasheos y NVS wipes de la placa.
- **RF-39.6.2**: El registro conserva `chip_id`, `status`, `first_announced_at`, `last_announced_at`, `claimed_at`, `claimed_by` y el `device_id` RPI creado/vinculado por claim.
- **RF-39.6.3**: El anuncio y claim reutilizan autenticación/autorización API existentes, sin incorporar secretos nuevos al sketch ni a estos documentos.
- **RF-39.6.4**: El claim manual queda auditado con `chip_id`, estado anterior/posterior, actor y timestamp.

---

# Fase 40: Credenciales individuales de dispositivos ESP32

## RF-40.1: Enrollment seguro

- **RF-40.1.1**: Cada ESP32 genera una `factory_key` aleatoria una sola vez y la conserva en un namespace NVS separado del namespace de WiFi.
- **RF-40.1.2**: `POST /api/v1/factory-devices/announce` requiere HTTPS y recibe `chip_id` + `factory_key`; no usa una API key compartida.
- **RF-40.1.3**: El backend solo almacena el hash de `factory_key`; nunca persiste ni devuelve la clave plana.
- **RF-40.1.4**: El anuncio es idempotente por `chip_id` y no modifica datos de claim existentes.

## RF-40.2: Claim directo administrativo

- **RF-40.2.1**: El claim requiere únicamente autorización administrativa/sesión y el id del registro; acepta `label` y `pack_id` opcionales.
- **RF-40.2.2**: Usa el `enrollment_key_hash` almacenado por el anuncio; el cliente nunca envía ni recibe `factory_key`.
- **RF-40.2.3**: En una transacción se crea o reutiliza un `api_client` individual y se vincula `devices.api_client_id`; cada cliente solo puede vincularse a un device.
- **RF-40.2.4**: El claim es idempotente; un registro sin hash o un binding incompatible se rechaza con conflicto.
- **RF-40.2.5**: La respuesta y el panel nunca muestran `factory_key` después del claim.

## RF-40.3: Operación y compatibilidad

- **RF-40.3.1**: El firmware usa la clave individual en anuncio y llamadas operativas, sin modificar QR, USB, relé, GPIO4, watchdog, heartbeat ni command queue.
- **RF-40.3.2**: Las rutas que conocen el dispositivo devuelven `device_mismatch` cuando el binding no coincide; clientes legacy sin binding siguen funcionando.
- **RF-40.3.3**: `clearNvsIfNewFirmware()` no borra el namespace de credenciales.
- **RF-40.3.4**: La credencial individual se conserva en NVS para anuncio y operación, pero nunca se muestra por Serial ni WiFiManager; `chip_id` permanece visible.
- **RF-40.3.5**: TLS directo se determina por el runtime; `X-Forwarded-Proto` solo es válido desde `TRUSTED_PROXY_IPS` explícitamente configurados.
- **RF-40.3.6**: El namespace NVS de credenciales no se borra al cambiar firmware; el portal solo se reabre mediante reset de fábrica explícito.

## RF-40.4: Finalización del claim y anuncios posteriores
- **RF-40.4.1**: Un claim válido crea o vincula el RPI y su cliente API, registra auditoría y elimina la fila operativa de `factory_devices` dentro de la misma transacción.
- **RF-40.4.2**: El claim no deja clientes API huérfanos; cada cliente creado queda vinculado a un único RPI o la transacción revierte completamente.
- **RF-40.4.3**: No puede existir más de un RPI para el mismo `ESP.getEfuseMac()` ni más de un cliente vinculado al mismo dispositivo.
- **RF-40.4.4**: Tras consumir la fila, un anuncio con credencial válida devuelve lógicamente `CLAIMED` sin recrear `PENDING`; una credencial inválida no tiene efectos laterales.
- **RF-40.4.5**: Cada sketch nuevo borra únicamente `ssid`, `pass`, `last_ssid` y el marcador de build de `Preferences("cerraduras")`; conserva `device-cred`, `factory_key`, la identidad eFuse y otras claves.
- **RF-40.4.6**: El marcador cambia automáticamente mediante digest del sketch y `__DATE__`/`__TIME__`; compilar y cargar el sketch real es el único requisito, sin editar constantes.
- **RF-40.4.2**: El borrado no elimina ni modifica `audit_log`, el RPI ni su cliente API.
- **RF-40.4.3**: Un anuncio posterior para un `chip_id` vinculado a un RPI devuelve metadatos lógicos `CLAIMED` y no crea `PENDING`.
- **RF-40.4.4**: Una credencial distinta se rechaza sin efectos laterales.
- **RF-40.4.5**: Se preservan compatibilidad, autenticación, auditoría y no regresión.

## Panel /dashboard — Calibración de sensor de presencia (RF-41)

- **RF-41.1**: El panel `/dashboard` debe permitir calibrar, por habitación seleccionada, el **radio de detección** (`far_detection`, en cm) y la **sensibilidad** (`sensitivity`, 0–9) del sensor de presencia Tuya ZY-M100-5 asignado a esa habitación (canonical room→pack→device).
- **RF-41.2**: Cada sensor se asigna a una habitación distinta; la configuración calibrada debe **persistirse por habitación/dispositivo** (`devices.meta_json.calibration`) y recuperarse al reabrir el panel.
- **RF-41.3**: El panel debe mostrar una **insignia en vivo** verde/roja de presencia basada en la **lectura directa al sensor** (polling ~2 s solo mientras el modal está abierto), no en el estado de dominio (que llega vía webhook y puede ir con retardo).
- **RF-41.4**: Semántica OFF: cuando el radio `far_detection ≤ 1` el sensor se considera apagado → presencia efectiva `ABSENT` y la insignia muestra estado `RADIO APAGADO`.
- **RF-41.5**: La calibración **no inyecta** eventos de presencia en `iot_session` ni en el dominio, para no ensuciar anomalías mientras el técnico entra/sale.
- **RF-41.6**: La calibración respeta la **cuota de la API Tuya**: no más de ~1 llamada cada 2 s (poll + escrituras), con backoff y mensaje de espera cuando se agota la cuota.
- **RF-41.7**: Guardas: habitación sin sensor de presencia → aviso y controles deshabilitados; sensor offline → modal de solo lectura con reintento hasta primera lectura OK.

## Panel /dashboard — Estado verídico de dispositivos (RF-42)

- **RF-42.1**: El punto de cada dispositivo en el panel "Dispositivos" (y el indicador del pack) debe reflejar su **estado real de conectividad**, nunca un estado "online" reactivo derivado de un evento/comando cloud aceptado.
- **RF-42.2**: Los dispositivos **ESP32/local** (`RPI`, `SCANNER`, `LOCK`) se verifican de forma **gratuita y periódica** vía heartbeat (`device-heartbeat`) y command-queue `check`; su estado se deriva de `last_seen_at`/check fresco.
- **RF-42.3**: Los dispositivos **Tuya cloud** (`PRESENCE`, `PROXIMITY`, `SWITCH`) consumen **cuota** de la API Tuya; solo se verifican con una **sonda real** (`GET /devices/{id}` → `result.online`) **al cargar el panel y al pulsar "Comprobar dispositivos"**. **NUNCA** en un poll periódico.
- **RF-42.4**: Un dispositivo Tuya **sin sonda fresca** se muestra como **`unknown` ("sin verificar", ámbar)**, no como verde. Solo una sonda real que devuelva `online=true` pinta verde; `online=false` pinta rojo.
- **RF-42.5**: `POST /dashboard-api/ping-all-devices` sondea Tuya solo cuando el cliente envía `verify_tuya:true` (carga/manual). Sin la flag, los Tuya cloud se devuelven como `unknown` **sin consumir cuota** y sin marcarlos online.
- **RF-42.6**: Un comando Tuya "aceptado" por el cloud (que puede encolarlo aunque el dispositivo físico esté apagado) **no** debe marcar el dispositivo como online (`SwitchService` no refresca `last_seen` por ello).
- **RF-42.7**: El auto-recheck periódico del panel (10 s) solo re-comprueba sub-dispositivos ESP32 (`SCANNER`/`LOCK`); nunca dispositivos Tuya cloud.

---

# Fase 41: Robustez del pipeline de sensores y coreografía del panel

## Contexto

Auditoría en producción realizada el 16-sep-2026 sobre la puerta real de la habitación 12
(«PROTO2», pack 305). El flujo físico de entrada/salida y la representación del mismo en el
panel dejan de ser fiables en varios escenarios encadenados.

**Fallos observados por el usuario:**

1. Tras escanear QR → acceso concedido → apertura de puerta → presencia, el monigote debería
   avanzar hasta la altura de la puerta (umbral) y no lo hace de forma fiable.
2. En el escenario anterior, al cerrar la puerta manteniendo presencia, el monigote debería
   quedar dentro de la habitación.
3. Con el monigote ya dentro, al abrir y cerrar la puerta el sensor de puerta no marca
   apertura/cierre hasta resetear la habitación.
4. El poller de presencia no se desactiva en los momentos oportunos: (a) cuando el monigote ya
   está completamente dentro y (b) cuando la habitación queda 100 % vacía.
5. Al abandonar la habitación: con el monigote dentro se abre la puerta → se cierra → empieza
   un temporizador de verificación y el monigote se queda en el umbral; cuando el radar ya no
   detecta presencia, el conteo debe terminar/detenerse, el monigote debe salir fuera y la luz
   debe apagarse.

**Causas raíz confirmadas (evidencia en BD y logs):**

- **RC-1**: actualización no atómica del estado IoT por habitación. Con varios workers PHP
  concurrentes (webhook Tuya de puerta + presencia) y varios procesos de escaneo de salida
  duplicados, la última escritura gana: una escritura de presencia puede arrastrar un estado de
  puerta obsoleto y pisar un cierre recién confirmado.
- **RC-2**: no existe orden temporal ni idempotencia real por evento. Los eventos se aplican en
  orden de llegada, no por su marca de ocurrencia; los reenvíos/duplicados del mensajero se
  procesan como hechos nuevos y pueden llegar en desorden.
- **RC-3 (frontend)**: el cruce por la puerta solo se representa si el estado de puerta está
  abierto; si el evento de apertura se pierde, el avatar salta de «acceso concedido» a «dentro»
  sin pasar por el umbral. Además, la ventana de reciente validación de QR y el instante de
  primera entrada (fijado al validar el QR, antes de entrar) hacen que una apertura tardía se
  confunda con una posible salida, y una bandera de presencia vista durante la apertura queda
  adherida y hace que la verificación de salida se salte.
- **RC-4 (infra)**: procesos de escaneo de salida huérfanos (el arranque no termina los
  wrappers previos), y workers de escaneo de anomalías/overstay que no están corriendo.
- **RC-5 (poller)**: la decisión de capturar depende del estado de puerta; con la puerta
  atascada en abierto el poller captura indefinidamente. La parada «al estar dentro» depende de
  una bandera frágil; no hay condición ligada al estado de dominio (estancia activa/presencia)
  ni al vacío total.
- **RC-6 (salida)**: la evaluación de la regla de salida exige puerta cerrada; con la puerta
  mal el cierre de estancia no dispara y quedan estancia ocupada, luz encendida y monigote en el
  umbral. El reset de habitación tampoco limpia la marca temporal de último cierre.

**Decisiones aprobadas por el usuario:**

- Alcance del cambio: backend + poller de presencia + panel/frontend + infraestructura de workers.
- La habitación se confirma vacía cuando (precondición) hubo presencia y la puerta se abrió y se
  cerró, y después el radar reporta ausencia; entonces se espera un intervalo prudencial
  («unos segundos», configurable, por defecto el `exit_presence_gap_seconds` de la
  habitación/tipo, 15 s) y solo entonces se cierra la estancia, se saca al monigote fuera y se
  apaga la luz. Si la presencia reaparece antes, se cancela y la habitación vuelve a ocupada.
- Coreografía de entrada: el monigote permanece en el umbral (a la altura de la puerta) mientras
  la puerta está abierta, y avanza a dentro cuando la puerta se cierra (con presencia confirmada
  o presencia vista durante la apertura).
- Se autoriza reiniciar workers y limpiar procesos huérfanos.

## RF-43: Consistencia atómica del estado IoT por habitación

### RF-43.1: Serialización y atomicidad por habitación
- **RF-43.1.1**: Todo evento de sensor (puerta o presencia) de una misma habitación debe aplicarse de forma serializada y atómica sobre el estado IoT de esa habitación; dos eventos concurrentes de la misma habitación no pueden intercalar su ciclo de lectura-modificación-escritura.
- **RF-43.1.2**: Toda actualización debe afectar únicamente al estado derivado del evento recibido; no puede reescribir ni sobrescribir estados derivados de otros sensores con una copia obsoleta.
- **RF-43.1.3**: Una escritura originada por un evento antiguo no puede revertir una transición más reciente ya aplicada (por ejemplo, una lectura de presencia no puede volver a marcar la puerta en un estado anterior al último cierre confirmado).
- **RF-43.1.4**: La aplicación de un evento es todo-o-nada: si no puede aplicarse de forma consistente, no debe dejar el estado parcialmente modificado.
- **RF-43.1.5**: El sistema debe garantizar estas propiedades con el número real de productores concurrentes en operación (webhook de puerta, webhook/poll de presencia y procesos de escaneo de salida).

### RF-43.2: Fuente única de verdad y concurrencia entre productores
- **RF-43.2.1**: El estado IoT por habitación debe tener un único punto de escritura autoritativo; ni los webhooks de sensores ni los workers de escaneo pueden escribirlo por caminos independientes que compitan entre sí.
- **RF-43.2.2**: Todos los productores deben aplicar sus eventos a través de ese punto único.
- **RF-43.2.3**: Toda decisión de dominio (regla de salida, coreografía, poller) debe basarse en el estado más reciente confirmado; no se admiten decisiones tomadas sobre copias desactualizadas.

### RF-43.3: Verificación de no regresión
- **RF-43.3.1**: Sometido a ráfagas de eventos de puerta y presencia concurrentes, el estado final debe corresponder a la secuencia temporal real de los hechos y no a la del último escritor.
- **RF-43.3.2**: No debe observarse ningún caso en que un cierre de puerta confirmado quede sobrescrito por una escritura posterior que no aporte un hecho de puerta más nuevo.

## RF-44: Orden temporal e idempotencia de eventos de sensor

### RF-44.1: Orden por marca temporal de ocurrencia
- **RF-44.1.1**: Los eventos de sensor deben aplicarse según su marca temporal de ocurrencia (`occurred_at`), no según el orden de llegada al backend.
- **RF-44.1.2**: Un evento cuya marca temporal sea anterior a la última transición aplicada para ese mismo sensor debe considerarse atrasado y no puede modificar el estado actual.
- **RF-44.1.3**: Cuando el orden relativo entre sensores distintos sea determinante para la coreografía de una misma habitación, la aplicación debe respetar dicho orden temporal.
- **RF-44.1.4** *(F58/RF-65)*: La marca temporal debe conservar la **precisión de milisegundos** que entrega Tuya (`status[].t`); comparar a segundos hacía que dos eventos del mismo segundo (p. ej. OPEN+CLOSED de una puerta) se ordenaran por llegada/lock, revirtiendo el cierre. Los eventos con la misma marca de ms se resuelven por llegada.

### RF-44.2: Idempotencia y descarte de duplicados
- **RF-44.2.1**: Cada evento de sensor debe tener una identidad lógica que permita reconocer reenvíos o duplicados del mismo hecho físico, aunque cambie la marca temporal del mensajero.
- **RF-44.2.2**: Procesar dos veces el mismo hecho físico no puede producir una segunda transición de estado ni duplicar efectos de dominio.
- **RF-44.2.3**: Los duplicados y los eventos atrasados deben descartarse de la aplicación sin corromper el estado ni bloquear el resto del pipeline.

### RF-44.3: Registro íntegro del evento bruto
- **RF-44.3.1**: Todo evento de sensor recibido (incluidos duplicados, atrasados o descartados) debe registrarse de forma íntegra como evidencia bruta de auditoría.
- **RF-44.3.2**: Para cada evento debe poder distinguirse si fue aplicado o descartado y el motivo (duplicado, atrasado, inconsistente).
- **RF-44.3.3**: La recepción y el registro del evento bruto no deben depender de que su aplicación al estado tenga éxito.

## RF-45: Desactivación del poller de presencia basada en estado de dominio

### RF-45.1: Condiciones de parada
- **RF-45.1.1**: El poller de presencia debe detener sus llamadas al sensor (y por tanto no consumir cuota) cuando la habitación tenga estancia activa ocupada, presencia confirmada y puerta cerrada (huésped dentro).
- **RF-45.1.2**: El poller debe detenerse cuando no exista estancia activa, la presencia esté ausente y la habitación esté fuera de toda ventana de verificación (habitación 100 % vacía).
- **RF-45.1.3**: El poller solo puede permanecer activo mientras exista una condición de dominio que lo justifique (por ejemplo, entrada en curso o verificación de salida pendiente).

### RF-45.2: Independencia de banderas frágiles
- **RF-45.2.1**: La decisión de capturar debe basarse en el estado de dominio (estancia, presencia, puerta) y no en banderas efímeras que puedan quedar adheridas entre ciclos.
- **RF-45.2.2**: Un cambio de estado de dominio debe reevaluar la captura aunque no haya llegado un nuevo evento de sensor.

### RF-45.3: Watchdog de captura máxima
- **RF-45.3.1**: Debe existir un tiempo máximo de captura continua; al superarse, el poller debe detenerse aunque la condición de dominio aparente justificarlo.
- **RF-45.3.2**: Protege contra puerta atascada o estado inconsistente, impidiendo bucles de captura infinitos.
- **RF-45.3.3**: La superación del máximo debe quedar registrada como señal de diagnóstico.
- **RF-45.3.4**: El watchdog no debe impedir una nueva ventana de captura legítima posterior.

## RF-46: Coreografía de entrada del panel

### RF-46.1: Avance al umbral
- **RF-46.1.1**: Tras un QR validado y la concesión de acceso, el avatar debe avanzar hasta el umbral (altura de la puerta) y permanecer allí mientras la puerta esté abierta.
- **RF-46.1.2**: El avance al umbral debe ocurrir de forma fiable aunque el evento de apertura llegue tarde, se pierda o llegue antes que la validación del QR.
- **RF-46.1.3**: Mientras la puerta esté abierta y exista presencia confirmada o presencia vista durante la apertura, el avatar no debe entrar en la habitación; espera en el umbral.

### RF-46.2: Paso al interior
- **RF-46.2.1**: El paso al interior debe ocurrir cuando la puerta se cierre con presencia confirmada o con presencia vista durante la apertura.
- **RF-46.2.2**: El tránsito por el umbral no debe interpretarse como salida ni disparar la verificación de salida.
- **RF-46.2.3**: Si la puerta no se cierra, el avatar permanece en el umbral; la coreografía no puede saltar directamente de acceso concedido a interior sin transitar el umbral.
- **RF-46.2.4**: Una apertura tardía tras la validación del QR no puede confundirse con una apertura de salida.

### RF-46.3: Consistencia con el estado real
- **RF-46.3.1**: La posición del avatar debe reconciliarse con el estado de dominio real (estancia, puerta, presencia), no solo con eventos sueltos.
- **RF-46.3.2**: Al recargar o resincronizar el panel, la posición debe reflejar el estado real y no una secuencia parcial de eventos.

### RF-46.4: Ventana de verificación de entrada (F42)
- **RF-46.4.1**: Tras un QR validado, una apertura acreditada y el cierre de la puerta, si aún no se ha detectado presencia, el avatar debe permanecer en el umbral (no volver fuera), con la puerta cerrada, símbolo de interrogación y un conteo de espera visible durante `entry_window_seconds` (`room_types.presence_entry_window_seconds`, por defecto 90 s).
- **RF-46.4.2**: Si la presencia se detecta dentro de la ventana, el avatar debe avanzar al interior y la entrada debe consolidarse (aunque el radar confirme después del cierre).
- **RF-46.4.3**: Si la ventana se agota sin presencia, se asume que no entró nadie: el avatar vuelve fuera, la entrada queda sin consolidar y se exige una nueva apertura acreditada para reintentar la entrada.
- **RF-46.4.4**: Mientras la puerta esté abierta con presencia detectada, el avatar espera en el umbral sin contar; al cerrarse la puerta, avanza al interior.
- **RF-46.4.5**: Una entrada sin consolidar no debe mostrar el conteo de salida ni emitir `exit_deadline`.

## RF-47: Verificación y confirmación de salida

### RF-47.1: Precondición de la verificación
- **RF-47.1.1**: La verificación de salida solo puede iniciarse cuando se cumplan como precondición: hubo presencia, la puerta se abrió y después se cerró.
- **RF-47.1.2**: Sin esa secuencia acreditada, la ausencia del radar no debe cerrar la estancia.

### RF-47.2: Espera prudencial tras la ausencia
- **RF-47.2.1**: Detectado el cierre de puerta, si el radar deja de detectar presencia, el sistema debe iniciar un conteo de espera de unos segundos antes de confirmar el vacío.
- **RF-47.2.2**: La duración de la espera debe ser configurable por habitación/tipo, con valor por defecto de 15 segundos (`exit_presence_gap_seconds`, expuesto como `gap_seconds`). **Legacy**: este valor ya **no** gobierna ni la consolidación de entrada ni la guarda de salida; se mantiene por compatibilidad de contrato.
- **RF-47.2.3**: El conteo debe terminar o detenerse en cuanto el radar vuelva a detectar presencia.
- **RF-47.2.4**: La guarda de ausencia sostenida que confirma la salida (`exit_guard_seconds`) debe ser configurable: global mediante `EXIT_ABSENCE_GUARD_SECONDS` (valor por defecto **3 s**) y sobrescribible por habitación mediante `rooms.presence_check_seconds`. La resolución es: override de sala (> 0) → global (> 0) → 3 s.
- **RF-47.2.5**: La guarda de salida (`exit_guard_seconds`, default 3 s) es **independiente** de la ventana de consolidación de entrada (`entry_window_seconds`, `room_types.presence_entry_window_seconds`, default 90 s). `gap_seconds` queda como campo legacy de compatibilidad y no gobierna ninguna de las dos.

### RF-47.3: Cancelación por reaparición de presencia
- **RF-47.3.1**: Si la presencia reaparece antes de agotarse la espera, la verificación debe cancelarse y la habitación debe volver a considerarse ocupada.
- **RF-47.3.2**: La cancelación no debe dejar residuos de estado que impidan una nueva verificación futura.

### RF-47.4: Efectos finales de la salida confirmada
- **RF-47.4.1**: Confirmado el vacío tras la espera, deben ejecutarse los tres efectos: cierre de la estancia, salida del avatar fuera de la habitación y apagado de la luz.
- **RF-47.4.2**: Los efectos deben ser consistentes a nivel de dominio: no puede quedar estancia cerrada con luz encendida ni avatar dentro.
- **RF-47.4.3**: La confirmación de salida no debe depender de que la puerta permanezca en un estado concreto si la secuencia de apertura y cierre ya quedó acreditada.

### RF-47.5: Reset de habitación
- **RF-47.5.1**: La operación de reset de habitación debe limpiar todas las marcas temporales de actividad de puerta y presencia, dejando la habitación lista para una nueva secuencia.
- **RF-47.5.2**: Tras un reset no deben quedar condiciones heredadas que bloqueen la detección de nuevas aperturas y cierres.

## RF-48: Operación de workers

### RF-48.1: Instancia única
- **RF-48.1.1**: Cada worker (exit-scan, overstay-scan, outbox, anomaly-scanner) debe ejecutarse como máximo en una instancia a la vez.
- **RF-48.1.2**: El arranque o reinicio debe terminar los procesos previos, incluidos sus wrappers, antes de lanzar la nueva instancia, sin dejar huérfanos.
- **RF-48.1.3**: anomaly-scanner y overstay-scan deben quedar operativos como parte del arranque normal; su ausencia no puede pasar desapercibida.

### RF-48.2: Visibilidad del estado de los workers
- **RF-48.2.1**: El estado del sistema debe exponer qué workers están corriendo y cuántas instancias de cada uno, de forma consultable.
- **RF-48.2.2**: Una instancia duplicada o ausente debe ser detectable como condición anómala de operación.

### RF-48.3: Separación de responsabilidades de escritura
- **RF-48.3.1**: exit-scan no debe competir en la escritura del estado IoT con el webhook de puerta; su función se limita a disparar o delegar la evaluación, nunca a reescribir el estado de sensores.

### RF-48.4: Idempotencia del reinicio
- **RF-48.4.1**: Reiniciar los workers repetidamente debe converger siempre al mismo estado (una instancia por worker) sin acumular procesos ni efectos duplicados.

## RF-49: Observabilidad y auto-recuperación del panel

### RF-49.1: Resincronización tras pérdida del stream
- **RF-49.1.1**: Si el canal de tiempo real deja de emitir, el panel debe detectar la pérdida y resincronizar el estado real en un tiempo acotado.
- **RF-49.1.2**: La resincronización no debe requerir intervención manual ni recargar la página.
- **RF-49.1.3**: Tras resincronizar, la posición del avatar, la estancia y el estado de sensores mostrados deben corresponder al estado real del backend.

### RF-49.2: Conteo de verificación visible
- **RF-49.2.1**: Mientras exista una verificación activa (de salida o de entrada, RF-46.4), el panel debe mostrar de forma fiable el conteo restante.
- **RF-49.2.2**: El conteo debe reflejar el estado real (inicio, cancelación por reaparición de presencia, confirmación) y no quedar congelado ni mostrarse cuando ya no hay verificación.
- **RF-49.2.3**: El conteo de entrada se ancla al cierre de puerta (`last_close_at`) y usa `entry_window_seconds`; el de salida arranca en el cierre acreditado con la ventana prudencial de RF-64 (20 s) y **se apoya en `exit_deadline`** (`last_absent_since + exit_guard_seconds`) en cuanto el backend lo emite. *(Extendido por RF-64.)*

### RF-49.3: Trazabilidad de la coreografía
- **RF-49.3.1**: Las transiciones de coreografía (umbral, interior, verificación de salida, salida confirmada) deben ser observables y diagnosticables a partir de logs o estado consultable.

### RF-49.4: Convivencia con anomalías informativas
- **RF-49.4.1**: Las anomalías A1–A8 siguen siendo informativas y no pueden bloquear ni alterar la coreografía de entrada/salida, la desactivación del poller ni el cierre de estancia.
- **RF-49.4.2**: Ninguna anomalía puede enmascarar la coreografía ni impedir la confirmación de salida cuando se cumplan las precondiciones de RF-47.1.

## RF-50: Frescura y fiabilidad de la puerta (push Pulsar)

### RF-50.1: Sin listas hardcodeadas
- **RF-50.1.1**: El consumer Pulsar debe resolver los dispositivos que reenvía desde la fuente canónica (`devices` → `pack` → `room`), nunca desde una lista de `external_id` hardcodeada.
- **RF-50.1.2**: Cualquier sensor de cualquier pack asignado (p.ej. PROTO2) debe entrar automáticamente en la ruta de tiempo real al reconciliarse la lista.
- **RF-50.1.3**: La reconciliación de la lista debe ser periódica y no bloquear el bucle de mensajes.

### RF-50.2: Instancia única del consumer
- **RF-50.2.1**: El consumer Pulsar debe tener un único dueño (el unit systemd `cerraduras-pulsar-consumer.service`).
- **RF-50.2.2**: El arranque (`start-all.sh`) no debe lanzar un segundo consumer; debe reiniciar el servicio existente.
- **RF-50.2.3**: La parada (`stop-all.sh`) no debe matar por patrón el proceso gestionado por systemd; debe detenerlo por servicio.
- **RF-50.2.4**: `system-status` debe exponer `instances` real y `healthy` del worker `pulsar-consumer`.

### RF-50.3: Recuperación de eventos tras reconexión
- **RF-50.3.1**: El Reader `messageId=latest` pierde mensajes durante el hueco de reconexión; al (re)conectar debe ejecutarse una resincronización puntual del estado de los sensores rastreados.
- **RF-50.3.2**: La resincronización debe estar limitada en frecuencia (rate-limited) para no consumir cuota ante reconexiones frecuentes.
- **RF-50.3.3**: La resincronización debe reenviar el estado por el mismo pipeline de ingesta (deduplicación incluida).

### RF-50.4: Panel sin degradación permanente
- **RF-50.4.1**: Si el stream SSE se cierra por parte del servidor (p.ej. `max_lifetime` de 30 min), el panel debe reconectar SSE automáticamente con backoff.
- **RF-50.4.2**: El panel no puede quedar en modo polling permanente tras un cierre del servidor.

## RF-51: Poller de presencia bajo demanda (ventanas acotadas)

### RF-51.1: Muestreo solo en ventanas justificadas
- **RF-51.1.1**: El poller de presencia solo consulta Tuya dentro de ventanas con justificación de dominio; en reposo (huésped dentro o habitación vacía) no realiza ninguna llamada.
- **RF-51.1.2**: Al **abrirse la puerta** se inicia la ventana de entrada y debe hacerse un muestreo inmediato, sin esperar al throttle.
- **RF-51.1.3**: La ventana de entrada se mantiene hasta detectar presencia o agotar `entry_window_seconds` (configurable, por defecto 90 s).
- **RF-51.1.4**: Al **cerrarse la puerta con presencia confirmada** (huésped dentro) se detiene el muestreo y se asume presencia hasta la siguiente apertura.
- **RF-51.1.5**: Al **cerrarse la puerta sin presencia** se mantiene el muestreo hasta `exit_check_seconds` (configurable; por defecto `gap_seconds + 10 s`) para decidir si la persona salió o solo se abrió y cerró la puerta.
- **RF-51.1.6**: Al cerrarse la puerta tras un **ciclo de salida acreditado** (una apertura posterior a `entry_confirmed_at`, seguida de cierre) el muestreo **no se detiene** aunque `presence_state` sea `PRESENT`: se mantiene hasta observar `ABSENT` o agotar `exit_check_seconds`. Evita perder el `none` real por una lectura `PRESENT` obsoleta o de un objetivo fuera del radio útil (F44+).

### RF-51.2: Frescura dentro de la ventana
- **RF-51.2.1**: Dentro de una ventana activa, el intervalo entre llamadas a Tuya debe ser el mínimo viable sin saturar cuota (objetivo 2 s), nunca el intervalo lento histórico de 5 s.
- **RF-51.2.2**: La ventana debe respetar el watchdog de captura máxima y el cooldown vigentes (RF-45.3).

### RF-51.3: Configurabilidad
- **RF-51.3.1**: `entry_window_seconds` debe ser configurable por tipo de habitación y exponerse en `/live`.
- **RF-51.3.2**: `exit_check_seconds` debe derivarse de la configuración existente del gap de salida y exponerse en `/live`.

## RF-52: Semántica de calibración y detección de presencia

### RF-52.1: `far_detection` es configuración, no señal
- **RF-52.1.1**: `far_detection` (radio de detección, cm) no puede traducirse por sí mismo en `ABSENT`; la regla heredada `far_detection ≤ 1 → ABSENT` queda eliminada del pipeline de producción.
- **RF-52.1.2**: Un payload que solo contenga `far_detection` no debe generar un evento de presencia; se considera no-op.

### RF-52.2: Presencia decidida por `presence_state`
- **RF-52.2.1**: La presencia efectiva se decide exclusivamente por `presence_state`: `presence` o `move` → `PRESENT`; `none` → `ABSENT` (RF-43, 24G V3 incluido).

### RF-52.3: Calibración de rango corto
- **RF-52.3.1**: El panel debe permitir fijar radio (`far_detection`, respetando `dp_caps`) y sensibilidad (`sensitivity`), persistiéndolo por dispositivo/habitación.
- **RF-52.3.2**: Para detección ágil en rango corto (~1 m) con corte eficaz al salir del rango, se usará el menor radio del rango del dispositivo (paso 75 cm en 24G V3) y sensibilidad máxima.
- **RF-52.3.3**: Si el firmware del dispositivo impone un radio mínimo superior (p.ej. el 24G V3 rechaza 75 cm y su mínimo efectivo es 150 cm), se usará ese mínimo con sensibilidad máxima y se documentará la limitación.

### RF-52.4: Prueba de paseo y DP de distancia no fiable
- **RF-52.4.1**: El panel debe ofrecer un modo **prueba de paseo** guiado que muestre en vivo `presence_state` mientras el técnico se coloca en el límite deseado y luego se aleja, para elegir empíricamente `far_detection` (respetando `dp_caps`; mínimo efectivo 150 cm en 24G V3) y `sensitivity`.
- **RF-52.4.2**: El modo prueba de paseo aplica los cambios en vivo (`persist:false`) y solo persiste el snapshot con la acción explícita de guardar; debe respetar el cooldown de cuota de la calibración.
- **RF-52.4.3**: El 24G V3 declara `target_dis_closest` pero **no reporta distancia utilizable** (siempre 0). Ninguna decisión de presencia puede basarse en ese DP ni prometerse umbrales métricos por distancia con este modelo.

# Fase 47: Diagnóstico de latencia end-to-end, robustez de recepción Tuya y arranque consistente

## RF-53: Medición de latencia end-to-end sin consumo de cuota

### RF-53.1: Sonda de latencia medible
- **RF-53.1.1**: Debe existir una sonda que, para cada cambio observable de estado de sensor (`presence_events` y `access_events`), registre: el sello del dispositivo (`tuya_t`), `occurred_at`, `received_at`, el `server_ts` del evento SSE y el instante físico marcado por el operador.
- **RF-53.1.2**: La sonda debe poder marcar eventos físicos (p. ej. `PUERTA_ABRE`, `DELANTE_SENSOR`, `ALEJO`) para comparar el instante real con el de llegada.
- **RF-53.1.3**: La salida debe permitir calcular, por evento, los tramos `físico→dispositivo`, `dispositivo→BD`, `BD→SSE` y total.

### RF-53.2: Sin consumo de cuota IoT Core
- **RF-53.2.1**: La sonda no debe realizar ninguna llamada a la API de Tuya (IoT Core); solo lee SSE y base de datos.
- **RF-53.2.2**: La atribución sensor vs. Tuya vs. panel no puede depender de sondeos REST a Tuya.

### RF-53.3: Grupo de control con el sensor de puerta
- **RF-53.3.1**: El sensor de puerta (`PROXIMITY`) actúa como grupo de control al compartir el mismo camino Tuya (Message Service → consumer → webhook → BD → SSE) y tener un instante físico observable.
- **RF-53.3.2**: Si la puerta reporta en ~segundos y la presencia tarda un orden de magnitud más, el retardo se atribuye al sensor de presencia; si ambos tardan igual, la causa está en Tuya o en el panel.

## RF-54: Salud y auto-recuperación del consumer Pulsar

### RF-54.1: Reconexión rápida acotada
- **RF-54.1.1**: La reconexión base del consumer debe ser ≤1 s, conservando el backoff exponencial hasta 60 s ante fallos persistentes.
- **RF-54.1.2**: El `jitter` debe mantenerse para no sincronizar reintentos.

### RF-54.2: Resync según hueco real
- **RF-54.2.1**: El resync al (re)conectar debe ejecutarse cuando el hueco de conexión haya sido real (duración registrada), no cuando es un parpadeo, sin el bloqueo ciego de 20 s.
- **RF-54.2.2**: El resync sigue reenviando por el pipeline de ingesta (deduplicación incluida).

### RF-54.3: Watchdog de silencio del consumer
- **RF-54.3.1**: Si existen devices rastreados y no se recibe ningún mensaje del WS durante un umbral configurable, el consumer debe forzar la reconexión.
- **RF-54.3.2**: El watchdog no debe dispararse cuando no hay devices rastreados.

### RF-54.4: Observabilidad
- **RF-54.4.1**: El consumer debe registrar la latencia de recepción (`recv - tuya_t`) en milisegundos.
- **RF-54.4.2**: El consumer debe exponer su salud (`connected`, `last_msg_at`) en un fichero de estado legible sin endpoint nuevo.

### RF-54.5: Sin cuota
- **RF-54.5.1**: Ninguna de estas mejoras puede consumir cuota de IoT Core (el Message Service es un canal distinto).

## RF-55: Arranque consistente (sin divergencia de workers)

### RF-55.1: Fuente única del número de workers
- **RF-55.1.1**: El número de workers del API (16) no puede divergir entre `start-all.sh` y `cerraduras-api.service`.
- **RF-55.1.2**: El fallback manual de `start-all.sh` debe usar exactamente los mismos valores que los units systemd.

### RF-55.2: Verificación post-arranque
- **RF-55.2.1**: `start-all.sh` debe comprobar tras el arranque que el pool del API coincide con el esperado y avisar (sin abortar) si no.
- **RF-55.3.1**: El cambio no debe reintroducir la degradación del SSE de F46 (pool agotado por SSE zombie).

## RF-56: Latencia del mecanismo de puerta (sin reuso de TLS)

### RF-56.1: Medición en firmware
- **RF-56.1.1**: El firmware debe registrar el tiempo desde el encolado del QR (callback USB) hasta el inicio del POST (`scan→post`) y el tiempo del POST (`postMs`), para separar espera de bucle de handshake.
- **RF-56.1.2**: La medición debe ser observable por el monitor serie.

### RF-56.2: Prioridad del QR
- **RF-56.2.1**: Con un QR pendiente, el bucle no debe iniciar tareas TLS de mantenimiento (health/heartbeat/announce) que retrasen la validación.
- **RF-56.2.2**: El fix debe ser lógica de bucle, sin cambios en la configuración TLS.

### RF-56.3: No reintroducir reuso de TLS
- **RF-56.3.1**: No se debe habilitar `setReuse(true)` sobre el cliente TLS compartido si puede reintroducir cuelgues.
- **RF-56.3.2**: Si tras medir el handshake sigue siendo dominante, cualquier alternativa se decide con el operador y sin reuso de TLS.

### RF-56.4: Keep-alive TLS con salvaguardas
- **RF-56.4.1**: El firmware puede reutilizar la conexión TLS (keep-alive) para evitar el handshake por petición, **con estas salvaguardas obligatorias**: timeout de socket corto (≤4 s), cierre de la conexión si el hueco entre peticiones supera el umbral (≤60 s), y reintento único con conexión nueva en el path de QR.
- **RF-56.4.2**: Si se acumulan fallos consecutivos con la conexión reutilizada (≥3), el firmware debe desactivar el keep-alive en caliente y volver al modo de conexión nueva.
- **RF-56.4.3**: El servidor debe mantener la conexión el tiempo suficiente para cubrir el intervalo de heartbeat del dispositivo (Apache `KeepAliveTimeout` > intervalo de heartbeat).
- **RF-56.4.4**: El cambio no debe exponer el tráfico en claro: se mantiene HTTPS.

## RF-57: Credibilidad de presencia por contexto

### RF-57.1: Presencia con contexto (v2)
- **RF-57.1.1**: El valor crudo `move` de `presence_state` **no** debe contar como `PRESENT` por sí solo: en los sensores 24G su alcance no respeta `far_detection` y dispara desde el pasillo/exterior.
- **RF-57.1.2 (entrada en curso)**: una transición a `PRESENT` (`presence` o `move`) es creíble si hay una **apertura reciente** y la entrada **aún no está confirmada** (`entry_confirmed_at IS NULL`), dentro de `presence_entry_window_seconds`.
- **RF-57.1.3 (huésped dentro)**: también es creíble si hay **estancia confirmada** y **ninguna apertura posterior** a la confirmación (`last_open_at < entry_confirmed_at`). Una apertura posterior (ciclo de salida) **invalida** el contexto: la presencia de pasillo no re-afirma el estado.
- **RF-57.1.4**: `presence` y `move` comparten la misma regla de credibilidad; `ABSENT` (`none`) siempre se aplica.

### RF-57.2: Contención por contexto
- **RF-57.2.1**: En una habitación sin estancia activa y sin ventana de entrada (FREE), ninguna transición a `PRESENT` debe alterar el estado IoT ni el panel; se audita como `no_context`.
- **RF-57.2.2**: Ningún evento de presencia **descartado** (`applied = 0`) debe llegar a la coreografía del panel: `/live` y el stream SSE solo exponen eventos aplicados en `recent_presence`.

### RF-57.3: Trazabilidad
- **RF-57.3.1**: Los descartes por contexto deben quedar auditados en `presence_events.discard_reason = 'no_context'` (misma transacción, sin pérdida de evidencia).
- **RF-57.3.2**: La decisión debe ser lógica pura y testeable sin hardware ni cuota Tuya.

### RF-57.4: No regresión de entrada/salida
- **RF-57.4.1**: La entrada (QR + apertura + presencia) debe seguir consolidándose de forma ágil dentro de la ventana.
- **RF-57.4.2**: La salida (`none` + ciclo acreditado + CLOSED) no debe verse afectada por `move` de pasillo.
- **RF-57.4.3**: El cambio no debe consumir cuota Tuya (opera sobre el push).

### RF-57.5: Latencia percibida de la puerta (panel)
- **RF-57.5.1**: ~~El panel debe mostrar la puerta como abierta desde el **evento de apertura del relé** (`access_events` `OPEN` OK, ~instantáneo) hasta que el magneto Tuya confirme un `CLOSED` posterior, con timeout de seguridad (12 s).~~ **SUPERSEDED por RF-63.1** (F56): el comando del relé no debe abrir la puerta del croquis; ver Fase 56.
- **RF-57.5.2**: La animación no debe contradecir el estado real: si llega el `CLOSED` del magneto, la puerta vuelve a cerrada. (Reforzado por RF-63.)

# Fase 50: Estado real del SWITCH por push y robustez del consumer Pulsar

## RF-58: Rastreo push del SWITCH sin cuota

### RF-58.1: El SWITCH se rastrea por push
- **RF-58.1.1**: El consumer Pulsar debe rastrear también los devices `kind = SWITCH` (`TRACKED_KINDS` los incluye) y reenviar su push crudo al webhook, para conocer el estado real de la luz (Bug 2) sin depender de comandos.
- **RF-58.1.2**: El resync REST (`GET /devices/{id}/status`) **no** debe sondear el SWITCH (`RESYNC_KINDS = PROXIMITY, PRESENCE`): el estado llega por push y no debe consumir cuota IoT Core.
- **RF-58.1.3**: El `TuyaSensorIngress` debe extraer el DP `switch` o `switch_1` (case-insensitive) y persistir `switch_state` (`ON`/`OFF`) y `switch_state_at` en `devices.meta_json`, devolviendo un no-op auditable para no alterar el pipeline de puerta/presencia.
- **RF-58.1.4**: `/live` y el SSE deben exponer el estado real en `switch_state.state` (`UNKNOWN` si aún no hay push) y `switch_state.state_at`, de forma aditiva.

### RF-58.2: Robustez de recepción del consumer
- **RF-58.2.1**: El watchdog de silencio debe ser un backstop largo (default 15 min, `CONSUMER_SILENCE_MS` configurable): el ping proactivo de 30 s detecta sockets muertos y el silencio en reposo (packs solo-puerta) es legítimo. Un umbral corto provocaba churn de reconexión y huecos donde se perdían eventos de puerta (Bug 5).
- **RF-58.2.2**: Un `error` del WS (p. ej. DNS `getaddrinfo EAI_AGAIN`) debe reprogramar la reconexión aunque no llegue `close`, con guarda anti-dobles-timers y manteniendo el backoff exponencial base 1 s.
- **RF-58.2.3**: El fichero de estado del consumer debe exponer `last_pong_at` (aditivo) como observabilidad; el `pong` **no** debe forzar reconexión.

### RF-58.3: No pérdida de push sin sala (N10)
- **RF-58.3.1**: Si un device Tuya no resuelve a sala, el ingress debe devolver un no-op con `discard_reason='room_not_found'` (logueando `dev`/`kind`) en vez de dejar fluir `room_id = null`; el webhook debe responder **202** y no 500.
- **RF-58.3.2**: Una `NotFoundException` en `processEvent` (p. ej. sala inexistente) debe responder 202 `{accepted:false, discard_reason:'room_not_found'}`. El 500 se reserva para errores inesperados.

---

# Fase 51: Ciclo de vida del QR de huésped — llegada + estancia (Bug 4)

**Motivo**: el QR de huésped se sellaba con `room_type.qr_usage_window_minutes` (p. ej. 30 min)
contado desde la emisión. Un huésped que tardaba en llegar más de esa ventana no podía entrar, y
como el token HMAC no se puede re-firmar, no había forma de alargarlo sin reimprimir. Se define un
ciclo de vida en DOS ventanas consecutivas.

## RF-59: Doble ventana de validez del QR de huésped

### RF-59.1: Ventana de LLEGADA
- **RF-59.1.1**: El QR de huésped es válido desde su emisión hasta el **primer escaneo**, durante
  una ventana global `QR_ARRIVAL_WINDOW_MINUTES` (default **15** min), común a todas las
  habitaciones (no depende del `room_type`).
- **RF-59.1.2**: Si el primer escaneo llega con la ventana de llegada agotada, la validación
  responde **403 `qr_expired`** con detalle `{"window":"arrival"}`.

### RF-59.2: Ventana de USO (estancia, multi-uso)
- **RF-59.2.1**: En el primer escaneo válido el QR pasa a estado **EN USO** (`first_used_at` queda
  fijado) y es válido hasta `first_used_at + stays.duracion_minutos`.
- **RF-59.2.2**: Durante esa ventana el QR permite **reentradas** (mismo stay), sin exigir que el
  stay siga `OCCUPIED` por la marca de uso; el estado del stay sigue validándose
  (`RESERVED | OCCUPIED`).
- **RF-59.2.3**: Agotada la ventana de uso, la validación responde **403 `qr_expired`** con
  detalle `{"window":"usage"}`.
- **RF-59.2.4**: El primer uso se reclama de forma **atómica** (`UPDATE ... WHERE consumed_at IS
  NULL`): solo un llamador concurrente gana y fija `valid_until`.

### RF-59.3: Sello del token HMAC
- **RF-59.3.1**: Como el token no se puede re-firmar, al emitir se sella
  `exp = emisión + (QR_ARRIVAL_WINDOW_MINUTES + duracion_minutos)`, cubriendo ambas ventanas.
- **RF-59.3.2**: `room_type.qr_usage_window_minutes` queda **deprecado** para el QR de huésped:
  no interviene en el sello ni en la validación.

### RF-59.4: Compatibilidad y auditoría
- **RF-59.4.1**: `consumed_at` se conserva como marca del **primer uso** (compatibilidad y
  auditoría), sincronizada con `first_used_at`.
- **RF-59.4.2**: `qr_credentials` incorpora `first_used_at DATETIME(3) NULL` y
  `valid_until DATETIME(3) NULL` (migración `0114_qr_arrival_window.sql`, con backfill idempotente
  desde `consumed_at` y `stays.duracion_minutos`).
- **RF-59.4.3**: El código de error `qr_expired` se mantiene estable; `qr_already_used` deja de
  emitirse en el flujo de huésped.

### RF-59.5: Panel (`qr_status`)
- **RF-59.5.1**: `expired` se recalcula según la ventana vigente (llegada si no hay uso; uso si
  ya se usó).
- **RF-59.5.2**: `qr_status` expone de forma **aditiva** `first_used_at`, `valid_until`,
  `arrival_deadline` e `in_use`, manteniendo `consumed` por compatibilidad.

---

# Fase 52: Cola muerta del outbox (N6)

**Motivo**: los mensajes veneno del `outbox_vb6` (4xx del bridge WS-VB6, p. ej.
`ApiException(client_error) ... HTTP 422`) acababan en `status='FAILED'` con `attempts>=20`.
`GET /health/deep` los contaba como `outbox_failed` y el sistema quedaba **`degraded` para
siempre**, aunque esos mensajes nunca serán aceptados. La cola muerta los hace visibles sin
degradar permanentemente el servicio.

## RF-60: Cola muerta (dead-letter) del outbox WS-VB6

### RF-60.1: Estado terminal `DEAD`
- **RF-60.1.1**: El enum `outbox_vb6.status` incorpora el valor `DEAD`
  (`ENUM('PENDING','SENDING','SENT','FAILED','DEAD')`, migración `0115_outbox_dead_letter.sql`).
- **RF-60.1.2**: `markPermanentlyFailed()` (4xx del bridge) mueve el item a `'DEAD'`.
- **RF-60.1.3**: `markFailed()` mueve a `'DEAD'` cuando `nextAttempts >= 20`; por debajo de ese
  techo sigue reintentando con `status='PENDING'`.
- **RF-60.1.4**: Los items `DEAD` **no** se reintentan automáticamente (`fetchDue` solo procesa
  `PENDING`).

### RF-60.2: Reclasificación idempotente de venenos
- **RF-60.2.1**: La migración `0115` reclasifica a `DEAD` los items existentes con
  `status='FAILED' AND attempts >= 20 AND last_error LIKE '%client_error%'`.
- **RF-60.2.2**: Tanto el `MODIFY` del enum como el `UPDATE` son idempotentes/repetibles.

### RF-60.3: Reintento manual
- **RF-60.3.1**: `POST /admin/outbox/{id}/retry` acepta cualquier estado (`PENDING`, `FAILED` o
  `DEAD`) y reinicia `status='PENDING'`, `attempts=0`, `last_error=NULL`.
- **RF-60.3.2**: `scheduleRetry($idempotencyKey)` permite reencolar también `DEAD`
  (`status IN ('PENDING','FAILED','DEAD')`).

### RF-60.4: Observabilidad sin degradar
- **RF-60.4.1**: `GET /health/deep` mantiene `outbox_failed` como COUNT de `FAILED` con
  `updated_at < NOW() - INTERVAL 1 HOUR` (reintentables) y **degrada** si `> 0`.
- **RF-60.4.2**: `GET /health/deep` añade `outbox_dead` con `count` de `DEAD` y
  `status='ok'` si `0` / `'warning'` si `> 0`, sin alterar `allOk` (informativo, **no** degrada).
- **RF-60.4.3**: El contrato de `/health/deep` es aditivo: no se rompe la semántica previa.
- **RF-60.4.4**: El panel de administración puede listar/reintentar los items `DEAD`
  (resumen de estados incluye `dead`).

---

# Fase 54: Batería de aceptación E2E (BLOCK 42)

**Motivo**: la suite cubre cada pieza por separado (unitarias y bloques por fase), pero no existía
una prueba que recorriera el **ciclo de vida completo de un huésped** encadenando los endpoints
reales con los simulados `/sim/*`. Una regresión de integración (p. ej. que la salida F49 no
dispare tras una entrada F42, o que el QR de F51 no transicione RESERVED→OCCUPIED antes de la
coreografía) podía pasar desapercibida aunque cada bloque aislado siguiera en verde.

**Sala de banco**: PROTO2 (`rooms.id=12`, `code='PROTO2'`, pack `305`, RPI `a0e549858428`,
`room_type` STANDARD con franja RENTABLE 24/7).

## RF-61: Batería de aceptación end-to-end determinista (BLOCK 42)

### RF-61.1: Objetivo y alcance
- **RF-61.1.1**: debe existir un único bloque secuencial de aceptación (`BLOCK 42` en
  `api/bin/run-tests.sh`) que recorra el ciclo completo de un huésped sobre PROTO2, compartiendo
  el estado (`stay_id`, `jti`, `qr_text`) entre pasos.
- **RF-61.1.2**: el ciclo mínimo es: emisión de QR (crea stay `RESERVED`) → validación de QR +
  apertura → entrada simulada → consolidación de `entry_confirmed_at` → salida simulada →
  `exit_deadline` → confirmación de salida por el worker `exit-scan` → cierre de la estancia.
- **RF-61.1.3**: cada paso asertará tanto la respuesta HTTP como el estado observable en
  `GET /api/v1/rooms/12/live` y/o la BD (`stays`, `qr_credentials`, `iot_sessions`,
  `access_events`).
- **RF-61.1.4**: el bloque es el último de la suite (tras `BLOCK 41`) y no altera la semántica de
  los bloques 1–41.

### RF-61.2: Determinismo, sin hardware y sin cuota
- **RF-61.2.1**: el bloque no depende de hardware físico: la puerta y la presencia se inyectan con
  `POST /sim/rooms/12/door` y `POST /sim/rooms/12/presence` (`provider=SIMULATED`).
- **RF-61.2.2**: el bloque no consume cuota Tuya/IoT Core: con `rooms.simulated_override=1`,
  `LockGatewayFactory` resuelve `SimulatedLockGateway` (no acciona el relé real) y
  `SensorIngressFactory` resuelve el ingress simulado; no se invoca la nube ni el poller.
- **RF-61.2.3**: las esperas son acotadas y con sondeo (poll con timeout), no `sleep` fijos
  arbitrarios; el bloque no queda colgado si una precondición no se cumple.

### RF-61.3: Precondiciones y SKIP explicativo
- **RF-61.3.1**: si falta el servidor HTTP, alguna de las claves `SIM-CLIENT`, `VB6-MAIN`,
  `RPI-DEV` o `ADMIN-CLI`, o el acceso a BD, el bloque completo se marca **SKIP** con motivo
  explícito (nunca FAIL).
- **RF-61.3.2**: si PROTO2 no tiene un **pack con dispositivo `RPI` resoluble**, se hace SKIP del
  bloque con mensaje.
- **RF-61.3.3**: si `POST /api/v1/qr` no devuelve `201` (p. ej. `409 room_busy` o
  `422 slot_not_rentable`), se hace SKIP del flujo completo, no FAIL.
- **RF-61.3.4**: si no hay ningún worker `exit-scan` en ejecución, el bloque arranca uno propio y
  lo detiene en el cleanup.

### RF-61.4: Idempotencia y limpieza
- **RF-61.4.1**: el bloque es repetible: al inicio normaliza PROTO2 (cierra estancias activas,
  limpia `iot_sessions`/`presence_events`, fija `simulated_override=1` y `presence_check_seconds=5`)
  y usa `POST /dashboard-api/rooms/reset` como reset determinista.
- **RF-61.4.2**: al terminar (éxito o fallo) restaura `simulated_override` y
  `presence_check_seconds` al valor previo, cierra su estancia, borra su `iot_sessions`/
  `presence_events`, deja la sala en `FREE` sin `cooldown_until` y mata solo el `exit-scan` que él
  haya arrancado.
- **RF-61.4.3**: las claves de idempotencia se generan por ejecución (`e2e-f54-qr-…-$(date +%s)`,
  `e2e-f54-close-…-$(date +%s)`) para permitir repetición sin colisiones.
- **RF-61.4.4**: se preservan `access_events` y `qr_credentials` como auditoría (patrón `BLOCK 22`).

### RF-61.5: Trazabilidad
- **RF-61.5.1**: el bloque se documenta en `AGENTS.md` (tabla de fases → runner) como
  `F54 / BLOCK 42`.
- **RF-61.5.2**: cada aserción indica el requisito que cubre (F51 para el ciclo de QR, F42 para la
  ventana de entrada, F49/RF-47 para la salida, F41 para la atomicidad/dedup).
- **RF-61.5.3**: el bloque no introduce cambios de contrato de API (ver `contracts.md`, Fase 54).

### RF-61.6: No regresión
- **RF-61.6.1**: `bash bin/run-tests.sh` termina con **0 failures**; el nuevo bloque solo añade
  PASS o SKIP.
- **RF-61.6.2**: el bloque no degrada `health/deep` por su cuenta más allá del efecto real de
  `POST /stays/{id}/close` (encola `stay.closed` en `outbox_vb6`).

---

# Fase 55: Panel de aceptación manual `/pruebas` (dev tool)

**Motivo**: la batería E2E (F54/BLOCK 42) es automática y determinista, pero las pruebas que
requieren hardware real (escaneo físico del QR, apertura del relé, sensor de puerta, presencia
24G, switch) deben ejecutarse a mano. Faltaba una herramienta de campo para recorrerlas, anotar el
resultado de cada una y guardar corridas comparables hasta que todo quede en verde.

## RF-62: Panel de aceptación manual

### RF-62.1: Página y catálogo
- **RF-62.1.1**: debe existir una página pública (`GET /pruebas`, sin auth, coherente con
  `/dashboard` y `/simula`) que liste las **53 pruebas** del protocolo manual de PROTO2.
- **RF-62.1.2**: el catálogo vive versionado en `api/public/assets/acceptance-tests.json` con
  `blocks` y `tests` (campos `id`, `block`, `type`, `title`, `action`, `expected`, `evidence`);
  la página lo carga con `fetch` y muestra un estado de error si falta o está malformado.
- **RF-62.1.3**: cada prueba es marcable como **PASS / FAIL / N/A / Pendiente** con notas libres;
  `N/A` exige nota por defecto.

### RF-62.2: Progreso y navegación
- **RF-62.2.1**: la UI muestra el progreso global (contadores por estado y porcentaje), la tira de
  celdas por prueba, el bloque actual y la posición (`N/53`).
- **RF-62.2.2**: existen "siguiente pendiente", navegación anterior/siguiente, índice por bloques
  y salto directo a una prueba.
- **RF-62.2.3**: el estado se distingue **nunca solo por color** (icono + etiqueta + forma/patrón).
- **RF-62.2.4**: la página es usable en móvil (objetivos táctiles grandes, barra de veredictos fija)
  y en escritorio (índice lateral + detalle).

### RF-62.3: Captura de estado y criterio de cierre
- **RF-62.3.1**: cada prueba ofrece **📸 Capturar estado**, que adjunta a esa prueba un snapshot de
  `GET /api/v1/rooms/<room>/live` y `GET /api/v1/health/deep` (con `captured_at` y errores si son
  parciales).
- **RF-62.3.2**: el banner **TODO EN VERDE** aparece solo cuando `pending=0` y `fail=0`; por defecto
  `N/A` cuenta como verde (`config.naCountsAsGreen=true`), con modo estricto alternativo.

### RF-62.4: Persistencia y corridas
- **RF-62.4.1**: las corridas se guardan en `api/run/acceptance/<run-id>.json` (fuera de git) a
  través de `POST /dashboard-api/acceptance/save`; `run_id` saneado por whitelist
  `^[A-Za-z0-9_-]{1,64}$` y escritura atómica.
- **RF-62.4.2**: `GET /dashboard-api/acceptance/list` lista las corridas (metadatos y resumen) y
  `GET /dashboard-api/acceptance/get?id=` devuelve una corrida completa.
- **RF-62.4.3**: `DELETE /dashboard-api/acceptance/delete?id=` borra una corrida.
- **RF-62.4.4**: la UI autoguarda (debounce + indicador), permite reanudar una corrida en curso,
  cargar una anterior, exportar JSON/Markdown e imprimir.

### RF-62.5: No regresión
- **RF-62.5.1**: los endpoints existentes no cambian de contrato; las rutas nuevas son aditivas.
- **RF-62.5.2**: `bash bin/run-tests.sh` termina con **0 failures** con el nuevo `BLOCK 43`.
- **RF-62.5.3**: la lógica pura se cubre con `tests/Unit/acceptance-logic.test.js` (sin DOM/red/BD).

# Fase 56: La puerta del croquis sigue al sensor físico (Bug del panel)

**Motivo**: al escanear un QR válido, el panel abría la puerta del croquis en el mismo instante
del comando al relé (`access_events` `OPEN` OK), 5–7 s antes de que la puerta se abriera de
verdad (magneto `PROXIMITY OPEN`). El comando del relé no es apertura física: solo libera el
pestillo. Esto revoca la decisión de RF-57.5.1 (F48/TSK-F48-05).

## RF-63: Puerta visual = evidencia física

### RF-63.1: Al escanear el QR solo cambia el pestillo
- **RF-63.1.1**: al validar un QR, el croquis debe mantener la puerta **cerrada**; el único
  cambio visual de acceso es el **pestillo en verde** (y el toast de acceso concedido).
- **RF-63.1.2**: el comando de apertura (`access_events` `OPEN` OK) **no** debe alterar el
  estado visual de la puerta (arco/hoja) ni encender la bombilla por sí mismo.

### RF-63.2: La puerta se abre con el sensor de puerta
- **RF-63.2.1**: la puerta del croquis se abre **únicamente** con evidencia física:
  `iot_session.door_state = OPEN` (evento `PROXIMITY OPEN` aplicado) o el pulso anti-colapso
  derivado de un `PROXIMITY OPEN` real reciente (`DOOR_PULSE_HOLD_MS = 1200 ms`), que cubre
  `OPEN`+`CLOSED` colapsados en el mismo ciclo SSE.
- **RF-63.2.2**: la puerta vuelve a cerrada con `PROXIMITY CLOSED` (o al expirar el pulso si
  no llega el `CLOSED`).

### RF-63.3: Sin regresiones ni cuota
- **RF-63.3.1**: no cambian contratos de API (`/live`, SSE, `recent_events`, `recent_presence`),
  ni la coreografía del monigote, ni la regla de salida, ni las anomalías.
- **RF-63.3.2**: la decisión visual es una **función pura** testeable sin DOM/red/BD.
- **RF-63.3.3**: no consume cuota Tuya (opera sobre el push y el SSE existentes).
- **RF-63.3.4**: la regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

# Fase 57: Verificación de salida visible y coherente (Bug del panel)

**Motivo**: con el huésped dentro, al abrir y cerrar la puerta el panel se quedaba 4–5 s sin
reaccionar (sin timer) y después saltaba de dentro a verificando/fuera. Causas: el conteo de
salida solo existía si ya había `exit_deadline` (es decir, `presence = ABSENT`), y la ventana
interna esperaba un `PRESENT` fresco con un hold corto (6 s) que el radar (4–8 s entre eventos,
13–40 s para reportar ausencia) no cubría.

## RF-64: Ventana de verificación de salida visible

### RF-64.1: La verificación arranca al cerrar
- **RF-64.1.1**: tras un cierre de puerta con ciclo de salida acreditado (apertura posterior a
  `entry_confirmed_at`), el monigote debe pasar **inmediatamente** al umbral con `?`.
- **RF-64.1.2**: durante toda la ventana debe verse un **timer encima de la cabeza** del
  monigote, con independencia de que `presence_state` sea `PRESENT`, `ABSENT` o `UNKNOWN`.

### RF-64.2: Ventana prudencial
- **RF-64.2.1**: la ventana dura **20 s** por defecto, anclada en `last_close_at`
  (`DEFAULT_EXIT_VERIFY_SECONDS` en `assets/choreography.js`), nunca menos que
  `exit_guard_seconds + 3` para no contradecir guardas mayores por sala.
- **RF-64.2.2**: si durante la ventana llega un `PRESENT` nuevo tras el cierre, el `?` se
  mantiene hasta agotar la ventana (espera prudencial completa) y solo entonces el monigote
  vuelve dentro.
- **RF-64.2.3**: si la ventana se agota sin ausencia confirmada (presencia o desconocido), la
  verificación se cancela y el monigote vuelve dentro (`DENTRO`), sin residuos de episodio.

### RF-64.3: La ausencia corta la verificación
- **RF-64.3.1**: cuando el backend emite `exit_deadline` (`last_absent_since + exit_guard_seconds`),
  el timer pasa a ese deadline (manda sobre la ventana local).
- **RF-64.3.2**: al confirmar el dominio la salida (`stay.status = EXITED`), el timer se corta y
  el monigote sale fuera (`SALIDA_CONFIRMADA`); no se inventa la confirmación en el cliente.

### RF-64.4: Sin regresiones ni cuota
- **RF-64.4.1**: la verificación de **entrada** (`VERIFICANDO_ENTRADA`, RF-46.4) no cambia;
  tampoco la puerta/pestillo (RF-63), la luz, las anomalías ni la regla de salida del backend.
- **RF-64.4.2**: no cambian contratos de API; la lógica nueva es **pura y testeable** sin
  DOM/red/BD; no consume cuota Tuya.
- **RF-64.4.3**: la regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

# Fase 58: Orden por milisegundos de los eventos de sensor (Bug del panel)

**Motivo**: con el huésped dentro, al abrir y cerrar la puerta, el croquis mostraba a veces el
cierre 4–5 s tarde. El pipeline es rápido (0,1–1,3 s) y el panel pinta de `door_state`; la causa
es que Tuya entrega el sello del dispositivo en milisegundos (`status[].t`) pero el pipeline lo
**truncaba a segundos** y comparaba a segundos, por lo que OPEN+CLOSED del mismo segundo se
ordenaban por llegada/lock (no por ocurrencia) y el OPEN podía aplicarse **después** del CLOSED,
dejando `door_state=OPEN` tras un cierre físico hasta el siguiente evento (3–5 s).

## RF-65: Orden por ocurrencia con precisión de milisegundos

### RF-65.1: Conservación del sello del dispositivo
- **RF-65.1.1**: `occurred_at` de un evento real de Tuya debe conservar los milisegundos del
  sello `status[].t` (13 dígitos); un sello en segundos (10 dígitos) se acepta como fallback.
- **RF-65.1.2**: `presence_events.occurred_at` e `iot_sessions.last_door_event_at` /
  `last_presence_event_at` (ya `DATETIME(3)`) deben almacenar la fracción; sin migración.

### RF-65.2: Decisión por ms
- **RF-65.2.1**: `SensorEventDecision::decide()` debe comparar `occurred_at` en **milisegundos**:
  un evento con ms anterior al último aplicado del mismo sensor es `stale` aunque esté en el
  mismo segundo (p. ej. OPEN llegado tarde tras CLOSED).
- **RF-65.2.2**: El `fingerprint` lógico (`sha1(room|sensor|value|segundo)`) se mantiene a
  segundos para conservar la idempotencia de reenvíos; la igualdad de ms + mismo valor sigue
  siendo `duplicate`.
- **RF-65.2.3**: Sellos convertidos a MySQL (auditoría y estado de sesión) deben preservar la
  fracción; los parsers aceptan ISO-8601 con `.sss`.

### RF-65.3: No regresión
- **RF-65.3.1**: No cambian contratos de forma, rutas, códigos ni la lógica de puerta/presencia,
  la coreografía del panel (F56/F57), la regla de salida, la luz ni las anomalías.
- **RF-65.3.2**: Los eventos simulados (`/sim/*`, `provider=SIMULATED`) y las estancias no se
  ven afectados; la lógica es **pura y testeable**.
- **RF-65.3.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**,
  con un caso nuevo que reproduce la llegada invertida del mismo segundo.

# Fase 59: Un QR nuevo limpia el ciclo anterior (Bug del panel)

**Motivo**: tras una prueba completa (salida confirmada, monigote fuera), al generar un nuevo QR
el monigote saltaba dentro. La salida deja `rooms.cooldown_until = +20 s` (anti-reentrada) y
marcas IoT del ciclo anterior; la creación de QR (`/dashboard-api/qr-test/create` y la emisión
real `POST /api/v1/qr`) **no limpiaba** ni el cooldown ni el estado IoT. La coreografía evalúa
`cooldown && (OCCUPIED || RESERVED)` antes del grupo QR → `ANTI_REENTRADA` (monigote `INSIDE`).
Además, tras una salida el panel no muestra QR activo (`qr_status` solo considera estancias
RESERVED/OCCUPIED), por lo que el único botón visible es "➕ Crear QR": la UI empujaba a la ruta
sin reset.

## RF-66: La emisión de un QR nuevo parte de un ciclo limpio

### RF-66.1: Limpieza al crear/emitir
- **RF-66.1.1**: Al crear un QR nuevo (panel de pruebas `POST /dashboard-api/qr-test/create` y
  emisión real `POST /api/v1/qr`), la habitación debe quedar sin cooldown heredado
  (`rooms.cooldown_until = NULL`).
- **RF-66.1.2**: El estado IoT heredado del ciclo anterior debe quedar neutro:
  `door_state`/`presence_state = UNKNOWN` y `last_open_at`, `last_close_at`,
  `last_absent_since`, `last_door_event_at`, `last_presence_event_at`, `last_door_value` y
  `last_presence_value` a `NULL`. La limpieza es **idempotente** y compartida por ambos flujos.
- **RF-66.1.3**: No se crean/alteran estancias, deudas ni credenciales por la limpieza; cada
  flujo conserva sus guardas (`404`/`409`/`422` en el panel de pruebas, `room_busy` en la
  emisión real) y su respuesta sin cambios de forma.

### RF-66.2: Efecto en panel y validación
- **RF-66.2.1**: Tras generar un QR nuevo no debe mostrarse `ANTI_REENTRADA` por el ciclo
  anterior; el panel debe representar el estado del QR nuevo (p. ej. `QR_DISPONIBLE`, fuera).
- **RF-66.2.2**: El QR nuevo debe poder escanearse sin el rechazo `room_cooldown` provocado por
  el ciclo anterior.

### RF-66.3: No regresión
- **RF-66.3.1**: No se altera la semántica de `ANTI_REENTRADA` en la coreografía, ni F56/F57/F58,
  ni la regla de salida, la luz, las anomalías o el resto de endpoints.
- **RF-66.3.2**: La limpieza es una pieza **única y compartida** (interfaz + implementación PDO)
  usada por el panel de pruebas (crear/reset) y por la emisión real; sin SQL duplicado divergente.
- **RF-66.3.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**, con
  un caso que ensucia cooldown + IoT y verifica la limpieza al crear el QR (panel y real).

# Fase 60–F66: Almacén de bebidas — tipo `AlmacenBebidas`, cámaras IP y panel `/almacen`

**Motivo**: se quiere controlar un almacén de bebidas con acceso por QR de empleado y evidencia
en vídeo de cada entrada/salida. El sistema ya modela habitaciones, packs de dispositivos,
empleados con QR propio, permisos rol→tipo de habitación, sensores de puerta/presencia y un
pipeline IoT. Falta: un tipo de habitación de almacén, un dispositivo **cámara IP con subtipo**
(EXTERIOR/INTERIOR), **permisos por empleado**, el **registro de visitas con sus vídeos** y un
panel único en `/almacen`.

**Decisiones aprobadas** (2026-09-30): cámaras IP estilo `reconocimientoFacial` (RTSP); directo
con **go2rtc + WebRTC**; retención por defecto **1 día** (pruebas) / sin borrado en real;
permisos **rol + excepción por empleado (la excepción manda)**; panel **público en LAN**;
entrega de esta fase = **especificaciones**.

## RF-67: Tipo de habitación AlmacenBebidas y pack
- **RF-67.1**: Debe existir un tipo de habitación `ALMACEN_BEBIDAS` (código único) con nombre
  "Almacén de bebidas", reutilizando `room_types` (misma validación de código/ventanas).
- **RF-67.2**: El tipo define dos ventanas nuevas: `warehouse_confirm_seconds` (X, por defecto
  **40**) y `warehouse_exterior_margin_seconds` (M, por defecto **5**), validadas de forma pura
  (X ≥ 10 y ≤ 600; M ≥ 0 y ≤ 60).
- **RF-67.3**: Una habitación de tipo AlmacenBebidas es una `rooms` normal (estado, `pack_id`,
  cooldown, QR de huésped/empleado) y recibe un pack de dispositivos, sin campos especiales.
- **RF-67.4**: Debe poder crearse un pack de almacén con `RPI`, `LOCK`, `PROXIMITY`, `PRESENCE`,
  `SWITCH` y **2× `CAMERA`** (una EXTERIOR y una INTERIOR).

## RF-68: Dispositivo cámara IP y subtipo
- **RF-68.1**: `devices.kind` admite `CAMERA`; `Device::KIND_CAMERA` y `Device::allKinds()` lo
  incluyen y `DeviceService::validateKind()` lo acepta.
- **RF-68.2**: La cámara tiene **subtipo de posición** `EXTERIOR` o `INTERIOR`
  (`devices.subtype`), que determina **en qué momento se activa**; un valor distinto se rechaza.
- **RF-68.3**: La conexión RTSP (`rtsp://…`) y flags (`enabled`, `record_enabled`) se guardan en
  `devices.meta_json`, editables desde el panel; **nunca en git** (las URLs contienen credenciales).
- **RF-68.4**: Un pack puede tener más de una cámara
  (`uniq_devices_external(kind, external_id)` lo permite).
- **RF-68.5**: Las cámaras **no** consumen cuota Tuya ni entran en el pipeline ESP32/Tuya: no se
  añaden a `DEVICE_KIND_ESP32`/`DEVICE_KIND_TUYA`, a los pull-kinds, a `TRACKED_KINDS`/
  `RESYNC_KINDS` del consumer Pulsar ni al heartbeat.

## RF-69: Permisos de acceso (rol + excepción por empleado)
- **RF-69.1**: Sin excepción, la decisión es la existente `worker_role_room_types`
  (rol→tipo de habitación: concedido / denegado).
- **RF-69.2**: Se puede registrar una **excepción por empleado** (`worker_room_overrides`) con
  efecto `ALLOW` o `DENY` sobre un tipo de habitación; `UNIQUE(worker_id, room_type_id)`.
- **RF-69.3**: **La excepción del empleado manda sobre su rol**: `ALLOW` añade acceso aunque el
  rol no lo conceda; `DENY` lo quita aunque el rol sí lo conceda.
- **RF-69.4**: La política se aplica en la validación del QR de empleado (`WorkerQrService`)
  **antes** de abrir la puerta; el rechazo conserva el código/motivo existente `access_denied`.
- **RF-69.5**: El panel `/almacen` permite consultar y editar permisos de rol y de empleado.
- **RF-69.6**: La política es pura y testeable (`WarehouseAccessPolicy`); sin excepción el
  comportamiento es idéntico al actual (retrocompatible).

## RF-70: Visitas al almacén
- **RF-70.1**: Cada ciclo de acceso genera una `warehouse_visit` documentada con: empleado (si
  hubo QR), disparador (`QR`/`DOOR`/`PRESENCE`), hora de QR, entrada confirmada, salida y
  resultado (`ENTERED`/`NO_SHOW`/`ANONYMOUS`/`DENIED`).
- **RF-70.2**: La visita agrupa sus grabaciones por cámara y por episodio
  (`ENTRY`/`EXIT`/`PRESENCE`).
- **RF-70.3**: Las visitas son consultables y filtrables por empleado, fecha y resultado.
- **RF-70.4**: Un acceso denegado por permisos se registra como intento `DENIED` con motivo,
  **sin** abrir puerta ni iniciar grabación.
- **RF-70.5**: Una visita `NO_SHOW` (QR/door sin presencia en X) queda documentada con la
  evidencia exterior (caso QR) o sin vídeo (caso door), según RF-71.

## RF-71: Motor de grabación (casos de uso)
**Señales**: `QR_OK`, `DOOR_OPEN`, `DOOR_CLOSE`, `PRESENT`, `ABSENT`. **Ventanas**: X =
`warehouse_confirm_seconds` (40 s), M = `warehouse_exterior_margin_seconds` (5 s).
- **RF-71.1**: QR válido → se inician **ambas** cámaras (episodio `ENTRY`) y arranca la ventana X
  (sin presencia todavía).
- **RF-71.2**: Si en X **no** hay presencia interior → se para y **descarta** la grabación
  INTERIOR; la EXTERIOR **se conserva** (hasta cierre de puerta + M) como evidencia del intento.
  Resultado `NO_SHOW`.
- **RF-71.3**: Si en X **hay** presencia → la entrada se consolida (`ENTERED`) y se sigue grabando
  hasta la salida.
- **RF-71.4**: La puerta abre **sin** QR → se inician ambas; si en X no hay presencia se paran y
  **descartan las dos**. Se refleja como visita (y anomalía `DoorOpenWithoutQr` ya existente).
- **RF-71.5**: Se detecta **presencia sin grabación activa** (p. ej. puerta que quedó abierta de un
  ciclo anterior) → se inician ambas (episodio `PRESENCE`).
- **RF-71.6**: Tras haber habido presencia, al perderse (`ABSENT`): **INTERIOR para ya**;
  **EXTERIOR para M segundos después**; se cierra la visita (`exited_at`).
- **RF-71.7**: Orden por **milisegundos** (F58) y deduplicación de señales (fingerprint);
  los eventos simulados (`/sim`, `provider=SIMULATED`) son soportados.
- **RF-71.8**: La decisión es **pura y testeable** (`WarehouseRecordingDecision`); el servicio
  **ignora** habitaciones cuyo tipo no sea `ALMACEN_BEBIDAS` (no afecta al flujo de huésped).

## RF-72: Directo con go2rtc
- **RF-72.1**: go2rtc se instala como servicio `systemd` y mantiene un stream por cámara a partir
  de su `meta_json.rtsp_url`.
- **RF-72.2**: El panel muestra el directo de ambas cámaras (EXTERIOR/INTERIOR) con indicador de
  grabación por cámara.
- **RF-72.3**: La sincronización de streams con go2rtc ocurre al crear/editar/borrar cámaras y en
  el arranque; **las URLs RTSP no se escriben en logs**.
- **RF-72.4**: El directo es **bajo demanda** (solo mientras hay panel abierto); sin espectadores
  no se decodifica vídeo.

## RF-73: Recorder y retención
- **RF-73.1**: Un daemon `systemd` (`warehouse-recorder`) arranca/para `ffmpeg` por cámara según el
  motor; graba MP4/H.264 en `.tmp` y **renombra al cerrar limpio** (patrón `reconocimientoFacial`).
- **RF-73.2**: El descarte borra el parcial/fichero y marca `DISCARDED`; un error marca `FAILED`
  con motivo; nunca se deja un `.tmp` huérfano.
- **RF-73.3**: Retención configurable en `system_settings` (`warehouse.retention_days`, por defecto
  **1** en pruebas; `0`/negativo = **sin borrado automático**, entorno real).
- **RF-73.4**: Los clips se sirven con soporte **HTTP Range** (seek) y **miniatura** (poster).
- **RF-73.5**: Todo es local; **cero cuota Tuya** y sin dependencia de la nube para grabar.

## RF-74: Panel `/almacen`
- **RF-74.1**: `GET /almacen` sirve una **página única** (una sola vista, sin secciones),
  pública en LAN, servida por el mismo PHP (patrón de `/dashboard`).
- **RF-74.2**: La página muestra: estado del almacén (libre/ocupado), visita activa (empleado y
  tiempo dentro), directo de las 2 cámaras, visitas con sus vídeos de entrada/salida, permisos y
  controles.
- **RF-74.3**: Estado en vivo por **SSE propio** (`/almacen-api/event-stream`) con reconexión y
  fallback a polling; nunca queda en polling permanente.
- **RF-74.4**: Interfaz **sencilla y responsiva**; en MVP LAN **sin login**.
- **RF-74.5**: Endpoints `/almacen-api/*` públicos con forma estable: `state`, `visits`,
  `visits/{id}`, `recordings/{id}/video|poster`, `cameras` (CRUD), `access`, `door/open`,
  `event-stream`.
- **RF-74.6**: Los vídeos de una visita se ven **juntos** (entrada y salida) desde el mismo panel.

## RF-75: Brainstorm — qué más ver/controlar (deseable, no bloqueante)
Requisitos **deseables/futuros** para el mismo panel (lista ampliable):
- **RF-75.1**: Ocupación en vivo, tiempo dentro, última entrada/salida, aforo.
- **RF-75.2**: Métricas: visitas/día, duración media, horas punta, empleado más frecuente.
- **RF-75.3**: Alertas: puerta abierta demasiado, presencia sin QR, cámara offline, grabación
  fallida, retención/espacio en disco.
- **RF-75.4**: Buscar/filtrar visitas (empleado, fecha, resultado) y exportar CSV.
- **RF-75.5**: Miniatura (snapshot) por visita y descarga de clips.
- **RF-75.6**: Historial de accesos denegados con motivo.
- **RF-75.7**: Matriz de permisos rol × empleado editable.
- **RF-75.8**: Salud de cámaras/go2rtc/recorder y uso de disco.
- **RF-75.9**: Abrir puerta, forzar grabación y marcar incidencia.
- **RF-75.10**: Selector de varios almacenes si hubiera más habitaciones del tipo.
- **RF-75.11**: (Futuro) inventario de bebidas, temperatura, audio bidireccional si la cámara lo
  permite.

## RF-76: No regresión y pruebas
- **RF-76.1**: No se alteran rutas, códigos ni campos existentes; el tipo y los permisos nuevos
  son **retrocompatibles** (sin excepción = comportamiento actual).
- **RF-76.2**: Tests unitarios puros (decisión de grabación, política de acceso, validación de
  subtipo) + **BLOCK 44** del runner (HTTP/BD).
- **RF-76.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

---

# Fase 67: Croquis en vivo del almacén en `/almacen` (RF-77)

**Motivo**: el panel `/almacen` muestra el directo de las cámaras, las visitas y los permisos,
pero no hay una representación visual inmediata del estado físico de la sala. Se quiere un
**croquis compacto y simple** (no el plano detallado del `/dashboard`) que permita ver de un
vistazo si la puerta está abierta, si hay alguien dentro, la luz y las cámaras. Debe integrarse
en el panel existente **sin añadir secciones nuevas**.

## RF-77: Croquis en vivo del almacén
- **RF-77.1**: El panel `/almacen` muestra un **croquis compacto en vivo**, integrado dentro de la
  sección existente **"Directo"** (junto a las cámaras), **sin crear secciones nuevas**. El croquis
  representa: puerta abierta/cerrada, persona dentro/fuera, luz (switch) y cámaras
  (EXTERIOR/INTERIOR, con indicador de grabación).
- **RF-77.2**: El croquis incluye **etiquetas de texto** (p. ej. `PUERTA ABIERTA`, `PRESENTE`,
  `VACÍO`, `LUZ ON/OFF`) y la **última entrada/salida** (`last_open_at`/`last_close_at`), de modo
  que el estado no dependa solo del color.
- **RF-77.3**: `GET /almacen-api/state` expone un bloque **aditivo** `live` con
  `door_state`, `presence_state`, `switch_state`, `last_open_at`, `last_close_at` y
  `last_absent_since` de la sala `ALMACEN_BEBIDAS`, leídos de `iot_sessions` y del
  `devices.meta_json.switch_state` del `SWITCH`. **No se altera ningún campo existente.**
- **RF-77.4**: El SSE `/almacen-api/event-stream` incluye el bloque `live` en su fingerprint, de
  modo que un cambio de puerta/presencia/luz se empuja sin recargar la página.
- **RF-77.5**: La puerta del croquis sigue la **regla F56** (`Choreography.resolveDoorOpen`): se
  abre **solo** con el sensor físico `PROXIMITY` (más pulso anti-colapso derivado de
  `last_open_at`); el comando del relé **no** la abre.
- **RF-77.6**: El croquis es **responsivo** (columna en móvil, lado a lado en escritorio) y
  **accesible**: texto además de color, `role="img"` con `<title>/<desc>`, y respeta
  `prefers-reduced-motion`.
- **RF-77.7**: **No regresión**: no se alteran rutas, códigos ni campos existentes de
  `/almacen-api/*` ni `/api/v1/*`; la regresión completa (`bash bin/run-tests.sh`) termina con
  **0 failures** y un **BLOCK 45** nuevo.

---

# Fase 68: Reproducción de visitas en `/almacen` (RF-78)

**Motivo**: el panel permite ver los clips de una visita, pero no **reconstruir visualmente** lo
que ocurrió. Se quiere poder pulsar **"Reproducir visita"** y ver, sincronizado, al monigote
del croquis escaneando el QR, cruzando la puerta, permaneciendo dentro (con el tiempo dentro
avanzando) y saliendo, mientras el reloj de la visita avanza y las cámaras reproducen sus
grabaciones. Debe ser lo más visual y entendible posible y **no crear secciones nuevas**.

## RF-78: Reproducción de una visita
- **RF-78.1**: Cada visita del listado ofrece una acción **"Reproducir visita"** que activa el
  **modo reproducción** en la sección existente **"Directo"** (croquis + cámaras), sin secciones
  nuevas.
- **RF-78.2**: En modo reproducción, el croquis **anima al monigote** según los hitos de la
  visita: acercamiento al lector, **escaneo del QR**, cruce de la puerta (puerta abierta),
  **estancia dentro** (halo y luz) y salida. El croquis incorpora un **lector QR** junto a la
  puerta.
- **RF-78.3**: Entre el croquis y las cámaras se muestra una **banda de tiempo** con: reloj de la
  **hora real** de la visita (`HH:MM:SS`), hora de **entrada** y **salida**, **contador de tiempo
  dentro** y una **barra con marcadores** (QR · Entrada · Salida) navegable.
- **RF-78.4**: Las **cámaras** (EXTERIOR/INTERIOR) reproducen en modo reproducción los clips
  guardados de la visita, **sincronizados** con el reloj maestra. Sin grabación en un tramo se
  muestra un aviso ("sin grabación").
- **RF-78.5**: Controles: **play/pausa**, **búsqueda** (scrub) y **velocidades 1×/2×/4×/8×**; botón
  **"Volver en vivo"** que restaura el panel en directo.
- **RF-78.6**: Visitas **sin grabaciones** (p. ej. `NO_SHOW` o cámaras desactivadas) se reproducen
  igualmente con croquis + reloj; las cámaras muestran "sin grabación".
- **RF-78.7**: `GET /almacen-api/visits/{id}` añade **aditivamente** `requested_at` a cada
  `recording` (origen de sincronización). No cambia ningún campo ni ruta existente.
- **RF-78.8**: La lógica de reconstrucción es **pura y testeable** (`visit-playback.js`): construye
  la línea de tiempo y resuelve el fotograma por instante sin DOM ni red.
- **RF-78.9**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 46** nuevo.

---

# Fase 69: Vista en directo y encendido de cámaras en `/almacen` (RF-79)

**Motivo**: al reproducir una visita o si las cámaras están apagadas, no hay una forma directa y
visible de volver al **estado actual** de la sala. Se quiere un botón superior **"Ver en directo"**
que muestre el croquis con el estado real de los sensores (presencia, puerta, posición del
monigote) y las cámaras en directo, **encendiendo las cámaras** si están apagadas.

## RF-79: Vista en directo y encendido de cámaras
- **RF-79.1**: La cabecera del panel `/almacen` ofrece un botón **"Ver en directo"**.
- **RF-79.2**: Al pulsarlo, si había una **reproducción** activa se cierra y se muestra la vista
  en vivo: el croquis con el **estado actual** (presencia, puerta abierta/cerrada y **posición del
  monigote según los sensores**) y las cámaras en directo.
- **RF-79.3**: Si alguna cámara está **apagada** (`devices.meta_json.enabled = false`), el botón
  la **enciende** (`enabled=true`) y **sincroniza go2rtc** para que el directo funcione. Reutiliza
  `PATCH /almacen-api/cameras/{id}` y `POST /almacen-api/cameras/sync` (sin rutas nuevas).
- **RF-79.4**: El botón refleja su estado (**en directo** / **cámaras apagadas**); si hay cámaras
  apagadas, la sección "Directo" muestra un aviso con la acción de encender.
- **RF-79.5**: El botón **no** altera `record_enabled` (encender el directo no cambia la política
  de grabación).
- **RF-79.6**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 47** nuevo.

---

# Fase 70: Directo de cámaras por MJPEG en `/almacen` (RF-80)

**Motivo**: el iframe de go2rtc (`http://…:1984/stream.html`) se ve **negro** porque el puerto
1984 **no está abierto en el firewall** (ufw) y WebRTC/MSE no es fiable. El proyecto de
**reconocimiento facial** ya resuelve esto con un servidor **MJPEG** propio (un `ffmpeg` por
cámara, `multipart/x-mixed-replace`) mostrado en el navegador con un simple `<img>`. Se replica
ese enfoque en el panel `/almacen`.

## RF-80: Directo de cámaras por MJPEG
- **RF-80.1**: Un **servidor MJPEG** propio (`api/bin/cameras-live.js`) sirve cada cámara del
  almacén como `multipart/x-mixed-replace` a partir de su RTSP, con **un único `ffmpeg` por
  cámara compartido** entre espectadores y parada en reposo (idle).
- **RF-80.2**: El servidor escucha en **loopback** (`127.0.0.1`, puerto configurable, por defecto
  `8086`) y se expone al navegador por **proxy Apache** (`/almacen-live`), usando un puerto ya
  abierto (443/80). **No** se abre ningún puerto nuevo en el firewall.
- **RF-80.3**: El servidor se supervisa con **systemd** (`cerraduras-cameras-live.service`,
  `Restart=always`) e integra en `start-all.sh`/`stop-all.sh`.
- **RF-80.4**: `GET /almacen-api/state` (y `/almacen-api/cameras`) exponen **aditivamente**
  `mjpeg_url` por cámara, construido desde `CAMERAS_LIVE_BASE_URL`.
- **RF-80.5**: El panel `/almacen` muestra el directo con un **`<img>`** apuntando a `mjpeg_url`;
  si una cámara no responde, muestra **"sin señal"** sin romper el resto. Si `mjpeg_url` no está
  configurado, se conserva el iframe de go2rtc como **fallback**.
- **RF-80.6**: La lista de cámaras del servidor MJPEG se refresca periódicamente desde la API
  local (`/almacen-api/state` + `/almacen-api/cameras`), solo cámaras **habilitadas**; no se
  registran credenciales RTSP en logs.
- **RF-80.7**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 48** nuevo.

---

# Fase 71: Presencia real del almacén y frescura de señal (RF-81 / RF-82)

**Motivo**: en la sala `ALMACEN_BEBIDAS` (PROTO2) el croquis del panel `/almacen` no muestra al
monigote dentro aunque el sensor de presencia 24G sí detecta gente. Los eventos `PRESENT` llegan
por push, pero la credibilidad F48 (`no_context`) los descarta porque la sala no tiene `stays`/QR;
`iot_sessions.presence_state` queda en `ABSENT`. Además, cuando el sensor de puerta deja de
empujar, el croquis afirma `PUERTA CERRADA` con datos antiguos en lugar de indicar "sin datos".
La puerta física reporta CERRADA en Tuya (incidencia de montaje/sensor, fuera de alcance del
software): el panel debe reflejarlo con honestidad y marcar la señal como no fresca.

## RF-81: Presencia real del almacén
- **RF-81.1**: Los eventos `PRESENT` del sensor `PRESENCE` (provider TUYA) en salas
  `ALMACEN_BEBIDAS` son **siempre creíbles**: no se les aplica el filtro de contexto F48
  (`entryWindowActive`/`insideNoExitCycle`) pensado para habitaciones con estancia.
- **RF-81.2**: El croquis muestra al **monigote dentro** cuando `presence_state = PRESENT`, aunque
  no exista una visita de almacén (QR/puerta) activa.
- **RF-81.3**: Los eventos de presencia se propagan al motor de grabación
  (`WarehouseRecordingDecision`: `EV_PRESENT`/`EV_ABSENT`), de modo que un ciclo iniciado por
  presencia es posible.
- **RF-81.4**: En salas `ALMACEN_BEBIDAS` **no** se generan anomalías de huésped (p. ej. A2
  `presence_without_stay`) por la presencia normal del almacén.
- **RF-81.5**: El comportamiento F48 de las habitaciones de huésped **no cambia**.

## RF-82: Frescura de la señal en el croquis
- **RF-82.1**: `GET /almacen-api/state` expone **aditivamente** en `live`
  `door_age_seconds` y `presence_age_seconds`, calculados desde el último evento **recibido** por
  sensor (`presence_events.received_at`); `null` si no hay evento previo.
- **RF-82.2**: El croquis trata la puerta como **"sin datos"** (no como `CERRADA`) cuando la edad
  de la señal supera un umbral de frescura (`DOOR_STALE_SECONDS`). *(Derogado por RF-83.2, F72.)*
- **RF-82.3**: El SSE `/almacen-api/event-stream` incluye los nuevos campos en su fingerprint.
- **RF-82.4**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 49** nuevo.

---

# Fase 72: Estado persistente de la puerta y resync periódico (RF-83 / RF-84)

**Motivo**: el sensor de puerta MC400D es **edge-triggered**: solo emite al abrir/cerrar. Por eso
un estado `OPEN` (o `CLOSED`) es la **última verdad conocida** y debe permanecer hasta que llegue el
evento contrario; no debe caducar a "sin datos" por el mero paso del tiempo (RF-82.2 resultó
incorrecto). Como contrapartida, si un push se pierde (hueco real observado 09:19–10:20), el estado
se queda congelado en el valor anterior; se añade un **resync REST periódico** del sensor de puerta
para recuperar transiciones perdidas.

## RF-83: El croquis conserva el último estado de puerta conocido
- **RF-83.1**: El chip/estado de puerta del croquis se decide **solo** por el último estado de
  dominio: `OPEN` → `PUERTA ABIERTA` (regla F56), `CLOSED` → `PUERTA CERRADA`.
- **RF-83.2**: El croquis muestra `PUERTA SIN DATOS` **únicamente** cuando nunca hubo estado
  (`door_state` ausente/`UNKNOWN`). La antigüedad de la señal (`door_age_seconds`) **no** degrada
  el chip; queda como dato de diagnóstico.
- **RF-83.3**: El croquis de presencia no cambia: `PRESENT` pinta al monigote dentro.

## RF-84: Resync REST periódico del sensor de puerta  *(DEROGADO por RF-87, F74)*
- **RF-84.1**: El consumer Pulsar sondea por REST (`GET /devices/{id}/status`) solo el sensor
  **PROXIMITY** del almacén cada `CONSUMER_DOOR_RESYNC_MS` (por defecto `600000` ms = 10 min),
  además del resync puntual al (re)conectar el WS.
- **RF-84.2**: El contador de rate-limit del resync periódico es **independiente** del de
  `ws-open`, para no suprimir el resync tras una reconexión.
- **RF-84.3**: El sondeo periódico respeta el **presupuesto de cuota** compartido
  (`api/run/tuya-quota.json`): si el presupuesto horario/diario está agotado, no sondea.
- **RF-84.4**: El resync reenvía el estado por el webhook, de modo que un `OPEN`/`CLOSED` perdido
  se recupera y `door_age_seconds` se refresca. Sin rutas nuevas ni llamadas a Tuya desde el panel.
- **RF-84.5**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 50** nuevo.

---

# Fase 73: Tope de duración de grabaciones en pruebas y purga del almacén (RF-85 / RF-86)

**Motivo**: en pruebas (`cerraduras.duckdns.org`) las grabaciones de `/almacen` pueden durar toda
la estancia: el motor solo detiene al cambiar de estado y una presencia ruidosa prolonga el clip.
Observado: 22 clips = 912 MB y subiendo. Hasta pasar a producción se limita cada grabación a 1
minuto y se añade una purga total de la sala.

## RF-85: Tope configurable de duración de grabación
- **RF-85.1**: El recorder detiene y **finaliza como `SAVED`** toda grabación en estado
  `RECORDING` cuya `started_at` supere `WAREHOUSE_MAX_RECORDING_SECONDS`.
- **RF-85.2**: El tope aplica por igual a `EXTERIOR` e `INTERIOR`; cada episodio produce como
  máximo un clip acotado (no se encadena hasta que el motor cambie de estado).
- **RF-85.3**: `WAREHOUSE_MAX_RECORDING_SECONDS=0` o ausente = **sin límite** (valor de
  producción). Se lee de `.env`; por defecto `0`.
- **RF-85.4**: La finalización reutiliza el camino existente (`stop_requested` → renombrado,
  póster y `duration_s`); los clips acotados no se marcan como `FAILED`.

## RF-86: Purga total de grabaciones y visitas del almacén
- **RF-86.1**: Existe una herramienta de mantenimiento que elimina, para una sala
  `ALMACEN_BEBIDAS` (o todas), las filas de `camera_recordings`, `warehouse_visits` y
  `warehouse_state`, y los ficheros bajo `data/cameras/<room_id>/`.
- **RF-86.2**: La herramienta solo borra ficheros dentro de `data/cameras/` (anti path-traversal)
  y detiene antes las grabaciones activas para no dejar procesos ffmpeg huérfanos.
- **RF-86.3**: **No regresión**: no se alteran rutas, códigos ni campos de la API existente; la
  regresión completa termina con **0 failures** y un **BLOCK 51** nuevo.
---

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

**Motivo**: la cuenta de Tuya se factura por llamadas a la API. Cualquier sondeo REST **periódico**
(el resync de puerta de RF-84) gasta créditos de forma continua sin que el usuario lo controle. La
recepción de sensores debe depender **solo de los push del Message Service de Tuya** (sin cuota);
las consultas REST quedan reservadas a acciones explícitas del operador (cargar el panel, pulsar
"Comprobar dispositivos", calibración) y, como máximo, al resync puntual que ya existía al
(re)conectar el WS. Se elimina el resync periódico introducido en F72.

## RF-87: Sin polling periódico de cuota Tuya
- **RF-87.1**: Ningún proceso consulta la API REST de Tuya mediante un temporizador (`setInterval`)
  que consuma cuota. Se elimina el resync periódico del sensor de puerta.
- **RF-87.2**: El estado de puerta y presencia llega por **push** (consumer Pulsar → webhook) y se
  conserva como último estado conocido (RF-83). No se refresca por sondeo temporal.
- **RF-87.3**: Se mantiene **solo** el resync puntual al (re)conectar el WS (comportamiento previo
  a F72), que no es periódico.
- **RF-87.4**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y el **BLOCK 50** actualizado.

---

# Fase 75: Refresco de sensores del almacén bajo demanda (RF-88 / RF-89 / RF-90)

**Motivo**: la puerta del almacén aparecía "cerrada/sin datos" estando físicamente abierta porque la
batería E2E (`run-tests.sh`, BLOCK 42) borra `iot_sessions` y `presence_events` de PROTO2 (la sala
del almacén), y el sensor MC400D es edge-triggered: al seguir abierta no reemite, así que el sistema
no puede re-aprender el estado sin una relectura. Además, la presencia del 24G se mostraba con
`move` (movimiento del pasillo), generando monigote dentro sin nadie. Se resuelve sin ningún sondeo
periódico: una lectura puntual al abrir el panel (con cooldown) y un botón manual, y presencia
estricta.

## RF-88: Refresco de sensores bajo demanda (sin cuota periódica)
- **RF-88.1**: `POST /almacen-api/sensors/refresh` (público LAN, como el resto de `/almacen-api`)
  realiza **una** lectura REST del sensor de puerta (`PROXIMITY`) de la sala y la aplica al estado
  de dominio por la ingesta existente (`TuyaSensorIngress` + `IotSessionService`).
- **RF-88.2**: La lectura respeta el **presupuesto/backoff** compartido de Tuya
  (`api/run/tuya-quota.json`) y **nunca** se ejecuta por temporizador; solo por petición del panel.
- **RF-88.3**: Existe un **cooldown** en servidor (`ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS`, por
  defecto `1800`) por dispositivo de puerta, persistido en `devices.meta_json.status_probed_at`. Si
  está vigente, responde `throttled` sin gastar crédito.
- **RF-88.4**: El panel `/almacen` realiza **una** lectura al abrirse (tras conectar el SSE) y
  ofrece un botón **"Actualizar estado"** que fuerza la lectura. La respuesta se aplica al croquis.
- **RF-88.5**: La ruta es **aditiva**; no se alteran rutas, códigos ni campos existentes.

## RF-89: Presencia estricta del almacén (solo `presence`, no `move`)
- **RF-89.1**: En salas `ALMACEN_BEBIDAS`, un evento `PRESENT` de presencia solo es creíble si
  `tuya_raw_val === 'presence'`; los `move` se auditan como `no_context` y **no** cambian el estado.
- **RF-89.2**: `ABSENT` (`none`) se sigue aplicando siempre.
- **RF-89.3**: Se mantiene el resto del comportamiento de F48 para habitaciones de huésped.

## RF-90: La regresión no borra el estado del almacén
- **RF-90.1**: `run-tests.sh` (BLOCK 42, E2E PROTO2) **no** borra `presence_events` ni
  `iot_sessions` de una sala `ALMACEN_BEBIDAS`: guarda y restaura la fila `iot_sessions` y conserva
  el historial de eventos.
- **RF-90.2**: **No regresión**: la regresión completa termina con **0 failures** y un **BLOCK 52**
  nuevo.

---

# Fase 76: Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

**Motivo**: el sensor 24G reporta `presence` (no solo `move`) con el almacén vacío, y como F71/F75
la hacían siempre creíble, creaba visitas falsas (`entry_trigger=PRESENCE`) que a su vez
"justificaban" la presencia. Con la puerta abierta el sensor ve el pasillo por el hueco. Se ancla la
presencia al ciclo de puerta (F48 aplicado al almacén) y se impide que la propia presencia ancle la
estancia, **sin ningún sondeo periódico**.

## RF-91: Contexto de puerta para la presencia del almacén
- **RF-91.1**: En `ALMACEN_BEBIDAS`, un `PRESENT` (con `tuya_raw_val="presence"`) solo es creíble si
  hay contexto de ciclo de puerta: apertura/cierre reciente dentro de `presence_entry_window_seconds`
  (entrada en curso) **o** una visita ENTRADA con trigger `DOOR`/`QR` y sin apertura posterior
  (huésped dentro).
- **RF-91.2**: Con `door_state = OPEN`, la presencia **no** es creíble (el 24G puede ver el pasillo a
  través del hueco), evitando el fantasma mientras la puerta está abierta.
- **RF-91.3**: El flujo F48 de habitaciones de huésped no cambia.

## RF-92: La presencia no ancla la estancia
- **RF-92.1**: Para el contexto "huésped dentro" solo cuentan las visitas de almacén con
  `entry_trigger IN ('DOOR','QR')`; una visita creada solo por presencia (`PRESENCE`) **no** ancla la
  credibilidad (rompe la auto-justificación).
- **RF-92.2**: **No regresión**: la regresión completa termina con **0 failures**; el **BLOCK 52**
  se amplía con los marcadores F76.

## RF-93 (F77.1): Los clips del almacén se sirven de verdad
- **RF-93.1**: `GET /almacen-api/recordings/{id}/video|poster` resuelve la ruta relativa desde la raíz
  `api/` (no `api/src/`), de modo que un clip `SAVED` con fichero existente responde 200 (antes siempre 404).
- **RF-93.2**: Se mantiene el bloqueo de path traversal (nada fuera de `data/cameras/`).

## RF-94 (F77.5): Estado de puerta robusto
- **RF-94.1**: `door_age_seconds`/`presence_age_seconds` se calculan desde el último evento **aplicado**
  (`iot_sessions.last_door_event_at`/`last_presence_event_at`), no desde `MAX(received_at)`.
- **RF-94.2**: `GET /almacen-api/state` expone `door_stale` y `door_stale_seconds`; un `OPEN` viejo se
  pinta como `PUERTA SIN DATOS` en el croquis.
- **RF-94.3**: Con sensor de puerta mudo (`> DOOR_STALE_SECONDS`, default 300 s) la presencia **no** se
  veta (se recupera F71). Con sensor fresco y puerta `OPEN` se mantiene la supresión de fantasmas (F76).

## RF-95 (F77.2): Reproducción coherente con el tope de grabación
- **RF-95.1**: El inicio de la fase de salida se ancla a `exited_at` (un clip EXIT explícito manda), no al
  fin del clip INTERIOR; con clips más cortos que la estancia el monigote permanece DENTRO.

## RF-96 (F77.3): Directo estable
- **RF-96.1**: El fingerprint SSE excluye las edades de señal (diagnóstico) y el panel no recrea el DOM de
  cámaras si no cambia nada relevante, evitando reiniciar el MJPEG en cada push.

## RF-97 (F77.4): Sin poll periódico a Tuya
- **RF-97.1**: El watchdog de silencio considera el PONG del ping proactivo como señal de vida; un socket
  sano en reposo no se reconecta (antes cada 15 min → resync REST ~192 llamadas/día).
- **RF-97.2**: El resync puntual REST respeta y contabiliza el presupuesto compartido
  (`api/run/tuya-quota.json`, `TUYA_HOURLY_BUDGET`/`TUYA_DAILY_BUDGET`, `backoffUntil`).

## RF-98 (F77.6): Purga sin ffmpeg huérfanos
- **RF-98.1**: El recorder aborta los ffmpeg gestionados cuyo registro ya no existe en `camera_recordings`.

## RF-99 (F77.7): Estado de luz honesto
- **RF-99.1**: Sin push del SWITCH, `/state` expone `switch_state_inferred` (último comando); el croquis lo
  muestra como estimación (`LUZ ON?`) sin encender el foco.

## RF-100 (F77.8): Detalle de visita persistente
- **RF-100.1**: El refresco periódico de la lista no cierra el detalle de la visita seleccionada.

## RF-101 (F78): Prohibido el sondeo continuo de la API Tuya
- **RF-101.1**: El sistema NO debe mantener ningún proceso que sondee en bucle la API REST de Tuya
  (ni en `start-all.sh`, ni en systemd, ni en cron, ni en workers). El poller de presencia de
  F44/F46 (`presence-poller-manager.sh`, `tuya-presence-poller.js`) queda eliminado por completo.
- **RF-101.2**: El estado de presencia/puerta llega **solo** por push del Message Service (consumer
  `tuya-pulsar-consumer`) o por **sondas REST bajo demanda** (acción explícita del usuario) sujetas
  al presupuesto compartido `api/run/tuya-quota.json`.
- **RF-101.3**: `GET /dashboard-api/system-status` expone **5** workers (sin
  `presence-poller-manager`) y `HealthController` no comprueba ningún poller.
- **RF-101.4**: El runner (`api/bin/run-tests.sh`, BLOCK 35) y `start-all.sh` incluyen una guardia
  que falla/remedia si reaparecen los scripts, un proceso `tuya-presence-poller.js` o el unit
  legacy `cerraduras-presence-poller` habilitado.
- **RF-101.5**: Si un sensor no entrega por push, la solución documentada es ampliar la regla de
  mensajes de Tuya (`design.md` §13.9), nunca reintroducir un poller.

---

# Fase 79: Visitas fantasma del almacén (RF-102)

## RF-102 (F79): Visitas fantasma del almacén
- **RF-102.1**: El motor de grabación del almacén (`WarehouseRecordingService::onSignal`) **NO**
  crea ni modifica visitas ni grabaciones a partir de señales que no sean un ciclo real:
  - eventos con `provider=SIMULATED` (inyecciones `/sim/*` y panel de pruebas), y
  - eventos reenviados por el **resync REST** del consumer Pulsar al (re)conectar
    (`meta.source='resync'`).
  El estado IoT (`iot_sessions`) sí se sigue actualizando; solo se evita el efecto sobre
  `warehouse_visits`/`camera_recordings`/`warehouse_state`.
- **RF-102.2**: El resync del consumer marca los payloads reenviados con `_source='resync'`; el
  ingress Tuya lo propaga a `meta.source` y `IotSessionService` lo entrega al motor del almacén.
- **RF-102.3**: `GET /almacen-api/visits` **oculta por defecto** los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`), que no tienen vídeo (RF-70.5/71.4). Se pueden
  listar con `include_no_show=1` o filtrando `outcome=NO_SHOW`. Los `NO_SHOW` con `QR`
  (con evidencia exterior) se mantienen visibles.
- **RF-102.4**: El runner de tests (`api/bin/run-tests.sh`) **no contamina** la sala/dispositivo
  de producción:
  - BLOCK 17 usa un device **sintético** para el webhook (nunca `bf4c7e7d2cef28cea2nkwk`).
  - BLOCK 42 (F54) hace snapshot/restore de `warehouse_visits`, `camera_recordings` y
    `warehouse_state` de la sala del almacén y purga los clips generados; si la suite deja
    visitas nuevas, el runner falla.
- **RF-102.5**: Se purgan las visitas fantasma existentes (78/79/81) y sus clips, dejando solo
  las visitas reales.

---

# Fase 80: Presencia del almacén en tiempo real (RF-103)

**Motivo**: el croquis de `/almacen` no refleja la presencia al instante. El motor de grabación ya
acepta QR, puerta o **presencia** como disparadores de visita (RF-71), pero F75/F76 descartan el
`PRESENT` del 24G antes de llegar al motor (con la puerta abierta o sin ciclo de puerta previo) y el
croquis solo pinta el estado final. Requisito del panel: una visita puede empezar al escanear QR, al
abrir la puerta (pueden entrar sin escanear) **o directamente al detectar presencia**, y la puerta
puede quedar abierta a propósito (salir y volver). Se restaura la inmediatez de F71 y se representa el
monigote por fases, tomando como muestra el dashboard operativo (`/dashboard`, sin modificarlo).

## RF-103: Presencia del almacén en tiempo real
- **RF-103.1**: En `ALMACEN_BEBIDAS`, todo `PRESENT` del sensor `PRESENCE` (provider TUYA, valores
  crudos `presence` **o** `move`) es **creíble al instante**: no se aplica el filtro de contexto F48 ni
  el veto de puerta de F76. `ABSENT` (`none`) se aplica siempre (limpia el estado).
- **RF-103.2**: Un `PRESENT` sin ciclo de puerta inicia una visita de almacén
  (`entry_trigger=PRESENCE`, `outcome=ENTERED`) y arranca ambas cámaras
  (`WarehouseRecordingDecision`), también con la puerta abierta (RF-71.5).
- **RF-103.3**: `GET /almacen-api/state` expone **aditivamente** en `live.recent_presence` los últimos
  eventos de presencia **aplicados** (`sensor`, `value`, `occurred_at`); el SSE lo incluye en su
  fingerprint.
- **RF-103.4**: El croquis de `/almacen` refleja la presencia al instante y anima el monigote por
  fases en vivo (`near`, `qr`, `crossing`, `inside`, `outside`), usando `live` + `recent_presence` y
  reutilizando `Choreography.resolveDoorOpen`. La lógica de fases es pura y testeable.
- **RF-103.5**: La representación del dashboard operativo (`/dashboard`) **no se modifica**.
- **RF-103.6**: **No regresión / sin cuota**: no se introduce ningún sondeo periódico de Tuya (RF-101);
  la regresión completa termina con **0 failures** y un **BLOCK 53** nuevo.
- **RF-103.7**: Se **derogan** RF-91.2 (veto de presencia con puerta `OPEN`) y RF-92.1 (la presencia no
  ancla la estancia); RF-91.1/RF-91.3, RF-88 (refresco bajo demanda) y RF-101 quedan vigentes.

---

# Fase 81: Cierre de visita del almacén (RF-104)

**Motivo**: con la puerta abierta y el radar marcando presencia interior, al salir la visita y la
grabación no terminaban hasta que se cerraba la puerta. El operador puede salir y dejar la puerta
abierta a propósito; la salida debe finalizar la visita cuando el radar deja de detectar presencia,
y el cierre de puerta sin presencia debe iniciar la verificación de salida (`EXIT_PENDING`) sin
esperar. El cierre con presencia interior no debe cortar la grabación.

## RF-104: Cierre de visita del almacén
- **RF-104.1**: El **inicio** de visita del almacén funciona con **cualquiera de los 3 disparadores**:
  lectura de QR (`QR_OK`), apertura de puerta (`DOOR_OPEN`) o detección de presencia (`PRESENT`), con
  el comportamiento actual del motor (`QR_PENDING` para QR/puerta; `RECORDING_INSIDE` para presencia).
- **RF-104.2**: En `RECORDING_INSIDE`, la **ausencia del radar** (`ABSENT`) termina la fase interior
  **aunque la puerta siga abierta**: para la cámara interior (`STOP_INT`), marca la salida
  (`MARK_EXIT`) y fija el margen exterior (`SET_DEADLINE_M`) → `EXIT_PENDING`.
- **RF-104.3**: En `RECORDING_INSIDE`, el **cierre de puerta sin presencia interior**
  (`presence_state ≠ PRESENT`) inicia la verificación de salida exactamente igual que `ABSENT`
  (`STOP_INT`, `MARK_EXIT`, `SET_DEADLINE_M`) → `EXIT_PENDING`; el clip exterior continúa hasta agotar
  su margen `M`.
- **RF-104.4**: El **cierre de puerta con presencia interior** (`presence_state = PRESENT`) **no**
  termina la visita ni la grabación: es un no-op y la visita permanece en `RECORDING_INSIDE`.
- **RF-104.5**: El croquis sitúa al **monigote dentro de la habitación** en cuanto se detecta presencia
  (`presence_state=PRESENT`/`occupied`), con la puerta abierta o cerrada; la puerta abierta sin
  presencia se representa como `near`, no como "medio afuera". Deroga **parcialmente RF-103.4**: la
  fase `crossing` deja de usarse en vivo (se conserva solo en la reproducción de visitas, F68).
- **RF-104.6**: **Sin cuota Tuya**: el cierre de visita se decide con el estado de la sesión IoT ya
  mutada por push; no se introduce ningún sondeo periódico ni llamada bajo demanda (hereda RF-101).
- **RF-104.7**: **Alcance**: `QR_PENDING` no cambia (la ventana de llegada X sigue igual; un cierre
  sin presencia en `QR_PENDING` sigue esperando X). Solo cambia `RECORDING_INSIDE`.
- **RF-104.8**: **No regresión**: la regresión completa termina con **0 failures** y el runner
  incorpora los marcadores F81.

---

# Fase 82: Listado de visitas del almacén con presencia (RF-105)

**Motivo**: F80/RF-103 convirtió la detección de presencia en un disparador válido de visita del
almacén (`entry_trigger='PRESENCE'`, con inicio y fin reales según F81/RF-104), pero el listado de
`/almacen` seguía ocultándolas por defecto (F79/RF-102.3). El listado debe reflejar la realidad del
almacén y mostrar esas visitas sin parámetros. Se mantiene la ocultación de los intentos sin entrada.

## RF-105: Listado de visitas del almacén
- **RF-105.1**: `GET /almacen-api/visits` **muestra por defecto** las visitas con
  `entry_trigger='PRESENCE'` (creadas por detección de presencia), sin necesidad de parámetros.
- **RF-105.2**: se **mantiene** la ocultación por defecto de los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`), visibles con `include_no_show=1`.
- **RF-105.3**: **sin cambio de forma** del contrato (mismos endpoints, campos y tipos); solo cambia
  el conjunto devuelto por defecto.
- **RF-105.4**: **sin cuota Tuya** (RF-101 intacto) y **no regresión** (runner con 0 failures y
  marcadores F82).
- **Nota**: **revisa parcialmente RF-102.3**, que ocultaba por defecto las visitas disparadas solo por
  `PRESENCE`.

---

# Fase 83: Presencia fiel en el panel del almacén (RF-106)

**Motivo**: en `/almacen` el croquis mostraba `PRESENTE` mientras existía una visita enlazada, aunque
el radar ya hubiera reportado `ABSENT`. Evidencia (visita 94, 2026-10-05): `ABSENT` aplicado
14:14:16.247 con la puerta abierta; la visita registró salida 14:14:16.596 y paró la cámara INTERIOR
14:14:17.289; la puerta cerró 14:14:18.942; la cámara EXTERIOR paró 14:14:22.723 (margen). El backend
actuó bien; el defecto era la **representación del panel**: `warehouse.occupied` significaba "visita
activa", no "presencia real", y el croquis dejaba que `occupied`/`recent_presence` taparan un `ABSENT`
confirmado. Revisa parcialmente RF-103.4 y RF-104.5.

## RF-106: Presencia fiel en el panel del almacén
- **RF-106.1**: `ABSENT` manda sobre la visita histórica, sobre `occupied` y sobre cualquier evento
  `PRESENT` anterior. Con `presence_state=ABSENT` el croquis representa al monigote **fuera**, aunque
  exista una visita activa/enlazada o la puerta siga abierta.
- **RF-106.2**: Fidelidad al radar: `PRESENT` → dentro; `ABSENT` → fuera; `UNKNOWN` → chip
  **"SIN DATOS"** y nunca se afirma presencia. Con `UNKNOWN` **y** una visita activa confirmada sin
  salida se permite, como **fallback**, mostrar el muñeco dentro **atenuado** (indicador "SIN DATOS"),
  sin afirmar PRESENCIA. `UNKNOWN` no es del radar: es "sin datos" (nunca llegó evento o se limpió); no
  significa ausencia.
- **RF-106.3**: `ABSENT` cierra la visita, para la cámara INTERIOR al instante y programa la parada de
  la EXTERIOR tras el margen `M` (**10 s** en `ALMACEN_BEBIDAS`) para registrar cómo se va el individuo.
- **RF-106.4**: el cierre de puerta con presencia interior **no** termina la visita (se mantiene
  F81/RF-104.4).
- **RF-106.5**: `warehouse.occupied` pasa a significar **presencia real** (`PRESENT`→`true` /
  `ABSENT`→`false` / `UNKNOWN`→visita activa sin salida). Es un **cambio de semántica de contrato**; el
  único consumidor es el panel `/almacen`.
- **RF-106.6**: **sin cuota Tuya** (RF-101 intacto) y **no regresión**: la regresión completa termina
  con **0 failures** y marcadores F83 (**BLOCK 56**).
- **Nota**: revisa parcialmente **RF-103.4** (la fase ya no se recoloca a `inside` por un `PRESENT`
  anterior) y **RF-104.5** (el fallback `UNKNOWN`+visita activa se muestra atenuado, nunca como
  presencia afirmada).

---

# Fase 84: Antiruido del radar del almacén y reproducción fiel de la puerta (RF-107 / RF-108)

**Motivo**: la madrugada del 2026-10-06 el radar del almacén (24G V3, room 12) emitió 73 secuencias
`move`→`presence`→`none` con la sala vacía; F80 las acepta al instante (con o sin contexto) y cada
una creó una visita `entry_trigger=PRESENCE` y grabó clips (~1,1 GB). El dato crudo de un falso
positivo es **indistinguible** del de una entrada real (mismo DP `presence_state`), y F80 se mantiene
por requisito del operador (la presencia debe crear/grabar con o sin contexto, p. ej. volver a entrar
con la puerta abierta). La separación se hace con **evidencia del propio radar**: una persona en
movimiento reemite transiciones (`move`/`presence`) mientras que el fantasma es un parpadeo único
(1 `move` + 1 `presence`). Además, la reproducción de visitas pintaba la puerta de forma sintética
(`phase=enter/exit`) aunque el sensor MC400D no la hubiese abierto.

## RF-107: Antiruido del radar del almacén (visita provisional + evidencia)
- **RF-107.1**: F80 se mantiene intacto: en `ALMACEN_BEBIDAS` todo `PRESENT` del radar (provider TUYA,
  `presence` **o** `move`) es creíble al instante, con o sin contexto; crea la visita
  (`entry_trigger=PRESENCE`) y arranca ambas cámaras desde el primer segundo. Volver a detectar
  presencia (p. ej. tras dejar la puerta abierta) vuelve a crear visita y grabar.
- **RF-107.2**: Al terminar un episodio de una visita iniciada **solo por presencia**
  (`entry_trigger='PRESENCE'`), el motor clasifica el episodio como **real** si se cumple al menos una
  condición de evidencia:
  - `moves` (eventos `move` distintos) ≥ `warehouse_presence_min_moves` (def. **2**), **o**
  - eventos `PRESENT` distintos (move+presence, incluidos los auditados como `noop`) ≥
    `warehouse_presence_min_events` (def. **3**), **o**
  - duración del episodio ≥ `warehouse_presence_static_seconds` (def. **300 s**), **o**
  - un evento `PROXIMITY` aplicado dentro del episodio (evidencia adicional; **no** es un requisito
    de contexto ni un veto).
- **RF-107.3**: Si el episodio **no** tiene evidencia, la visita pasa a `outcome='NOISE'`, se solicita
  el descarte de sus clips (`discard_requested=1`, el recorder borra los ficheros) y queda **oculta
  por defecto** en `GET /almacen-api/visits` (visible con `include_noise=1` o `outcome=NOISE`). No
  genera basura visible ni conserva vídeo del falso positivo.
- **RF-107.4**: Con evidencia, el comportamiento es el actual: `outcome='ENTERED'`, clips
  conservados, `ABSENT`/`DOOR_CLOSE_ABSENT` → `EXIT_PENDING` con margen `M` (F81/F83).
- **RF-107.5**: Los umbrales son configurables por tipo de sala
  (`room_types.warehouse_presence_min_moves|min_events|static_seconds`, migración `0122`), con los
  valores por defecto anteriores. Ajustarlos no requiere desplegar.
- **RF-107.6**: **Sin tocar el detector** (ni `far_detection`, ni `sensitivity`, ni orientación) y
  **sin cuota Tuya**: la evidencia sale de `presence_events` (push ya persistido) y de la BD.
- **RF-107.7**: Las visitas `NOISE` se conservan como auditoría (no se borran filas); la consulta por
  id sigue disponible.
- **RF-107.8**: **No regresión**: la regresión completa termina con **0 failures**; los tests F80
  existentes permanecen válidos (la credibilidad del radar no cambia) y se añade **BLOCK 57**.

## RF-108: Reproducción fiel de la puerta en las visitas (RF-108)
- **RF-108.1**: `GET /almacen-api/visits/{id}` expone **aditivamente** `visit.door`
  (`{ state_at_start, events[] }`): `state_at_start` es el último valor aplicado de `PROXIMITY`
  anterior al inicio de la visita (`OPEN`/`CLOSED`/`null`) y `events` la lista de eventos
  `PROXIMITY` aplicados (`OPEN`/`CLOSED` + `occurred_at`) que caen en la ventana de la visita.
- **RF-108.2**: `visit-playback.js` deriva `doorOpen` de esos intervalos reales OPEN→CLOSED. **Nunca**
  inventa una apertura: sin eventos de puerta en la visita, la puerta se muestra cerrada. La fase y el
  movimiento del monigote no cambian.
- **RF-108.3**: Compatibilidad: si la respuesta no trae `door` (cliente antiguo), se conserva el
  comportamiento sintético previo como fallback.
- **RF-108.4**: Sin cuota Tuya y sin cambios en el motor ni en el resto de contratos.

---

# Fase 85: Modelo de detección del pack almacén, puerta fiel y re-entradas (RF-109…RF-114)

**Motivo**: el 2026-10-06 (13:34–13:43, sala 12) se detectaron dos fallos:

1. La secuencia *entrar → `ABSENT` → re-entrar a los ~6 s* se fusionó en **una** visita: el motor
   reabría la misma visita en `EXIT_PENDING + PRESENT` (`WarehouseRecordingDecision`), de modo que la
   re-entrada no quedó como visita propia.
2. El push `CLOSED` de la puerta (MC400D, edge-triggered) no llegó por Tuya. Sin el resync periódico
   (derogado en F74) y con la relectura F75 solo al abrir el panel con cooldown de 30 min,
   `iot_sessions.door_state` quedó `OPEN` y el croquis no marcó la puerta como cerrada.

Además, el operador fija el **modelo de detección del pack almacén**, que es **distinto** del
`/dashboard` de habitaciones de hotel y que se documenta aquí como contrato de comportamiento. El
`/dashboard` **no se modifica**.

## RF-109: Modelo de entrada/salida del pack almacén

- **RF-109.1**: En un pack `ALMACEN_BEBIDAS`, la **entrada** se detecta por el **primer** disparador
  de: `QR_OK`, `DOOR_OPEN` (sensor físico de puerta) o `PRESENCE`. Ese primero define
  `warehouse_visits.entry_trigger` (`QR`/`DOOR`/`PRESENCE`).
- **RF-109.2**: Dentro del **mismo ciclo**, un disparador posterior **no** crea otra visita ni cambia
  el `entry_trigger` (p. ej. QR + apertura + presencia = 1 visita con trigger `QR`). La deduplicación
  usa el estado de `warehouse_state.state`.
- **RF-109.3**: La **salida** se determina al **dejar de haber presencia** (`PRESENT`→`ABSENT`, o
  `DOOR_CLOSE_ABSENT` con ausencia). Se fija `exited_at`.
- **RF-109.4**: Una **re-entrada** tras una salida acreditada (`ABSENT`) crea **siempre una visita
  nueva**, aunque la puerta siga abierta y aunque el margen exterior `M` de la visita anterior no
  haya expirado. La visita anterior se cierra en su `exited_at`; su clip EXTERIOR puede terminar con
  el margen `M` (o al reanudar la grabación de la nueva visita).
- **RF-109.5**: Este modelo es exclusivo de packs `ALMACEN_BEBIDAS`; el flujo de habitaciones de hotel
  del `/dashboard` no cambia.

## RF-110: Fallbacks por disparador (casos de error de entrada)

- **RF-110.1**: `QR_OK` sin apertura de puerta y sin presencia dentro de `X`
  (`warehouse_confirm_seconds`): no hubo entrada. Se descartan **todas** las grabaciones de la
  tentativa (INTERIOR y EXTERIOR) y la visita queda `NO_SHOW` (oculta por defecto, RF-102.3). Revisa
  el comportamiento previo de `EXTERIOR_ONLY` (que conservaba el clip exterior).
- **RF-110.2**: `DOOR_OPEN` sin presencia dentro de `X`: no hubo entrada; se descartan ambas
  grabaciones y la visita queda `NO_SHOW`.
- **RF-110.3**: `QR_OK` + apertura de puerta pero sin presencia dentro de `X`: se trata como
  RF-110.1 (descartar todo).
- **RF-110.4**: `PRESENCE` sin `QR_OK` ni apertura: es una entrada válida
  (`entry_trigger='PRESENCE'`, RF-103). Aplica la evidencia de RF-112.
- **RF-110.5**: Un disparador ya usado en la tentativa no vuelve a disparar por sí solo (un segundo
  `DOOR_OPEN` en `QR_PENDING`/`RECORDING_INSIDE`/`EXIT_PENDING` no crea visita; la re-entrada la
  produce el `PRESENT` tras el `ABSENT`, RF-109.4).
- **RF-110.6**: El descarte usa el camino existente (`discard_requested=1`); el recorder borra los
  ficheros (F64/F73) y no se conserva vídeo de la tentativa.
- **RF-110.7**: Un fallo de sensor (push perdido) **no** se resuelve sondeando en bucle: aplica
  RF-111 (sonda acotada) y RF-101 (sin poller).

## RF-111: Estado de puerta fiel y recuperación acotada (sin poller)

- **RF-111.1**: Se mantiene el último estado de puerta conocido (RF-83) y el marcado `door_stale`
  (RF-94); un `OPEN` viejo se pinta `PUERTA SIN DATOS`.
- **RF-111.2**: `POST /almacen-api/sensors/refresh` permite **una** lectura REST del sensor de
  puerta **aunque el cooldown esté vigente** cuando `live.door_stale === true` **y** existe un evento
  `PROXIMITY` aplicado posterior a `devices.meta_json.status_probed_at` (transición sin resolver). En
  cualquier otro caso se mantiene el cooldown (`throttled`, sin gastar crédito).
- **RF-111.3**: El panel `/almacen` ejecuta esa lectura **una sola vez** al abrirse y cuando observa
  `door_stale` en el SSE; **nunca** por temporizador periódico (RF-88/RF-101 intactos). El botón
  "Actualizar estado" sigue forzando la lectura.
- **RF-111.4**: La apertura manual del panel (`POST /almacen-api/door/open`) emite al motor del
  almacén `EV_DOOR_OPEN` con fuente `panel` (no `SIMULATED`), para no depender solo del push del
  sensor. No altera la semántica del relé ni el resto de contratos.
- **RF-111.5**: Sin cuota extra: la sonda respeta y contabiliza el presupuesto compartido
  (`api/run/tuya-quota.json`); no se introduce ningún proceso de sondeo continuo.

## RF-112: Evidencia de re-entradas tras un ciclo real (revisa RF-107.2)

- **RF-112.1**: Una visita iniciada por `PRESENCE` que ocurre **inmediatamente después** de una
  visita real (`entry_trigger IN ('DOOR','QR')`, `outcome='ENTERED'`) **cerrada** en la misma sala
  dentro de la ventana `warehouse_reentry_context_seconds` (def. **300 s**) se considera **real**
  (no `NOISE`), aunque su episodio de radar tenga un solo `move`.
- **RF-112.2**: Los falsos positivos **sin** ciclo real reciente siguen clasificándose `NOISE`
  (RF-107.3); no se relaja el umbral global `min_moves`/`min_events`.
- **RF-112.3**: El umbral de contexto es configurable por tipo de sala
  (`room_types.warehouse_reentry_context_seconds`), sin desplegar.

## RF-113: Visibilidad y auditoría en el panel

- **RF-113.1**: El filtro de visitas de `/almacen` incluye la opción `NOISE` (falsos positivos) y un
  control para mostrar `NO_SHOW` y `NOISE`; por defecto se mantiene el comportamiento F79/F84
  (ocultos).
- **RF-113.2**: La UI no introduce rutas nuevas: usa `outcome=NOISE` / `include_noise=1` /
  `include_no_show=1` ya existentes.

## RF-114: No regresión

- **RF-114.1**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**.
- **RF-114.2**: Los tests del `/dashboard` de habitaciones permanecen verdes; este modelo no los toca.
- **RF-114.3**: Se añade un bloque nuevo al runner (**BLOCK 58**) con marcadores F85 y units
  (`WarehouseRecordingDecisionTest`, `WarehouseReentryTest`, `PresenceEvidenceTest`,
  `croquis-logic.test.js`).

---

# Fase 86: Puerta fiel ante reportes repetidos y re-entrada con contexto (RF-115)

**Motivo**: el 2026-10-06, con la puerta atascada en `OPEN` por un `CLOSED` perdido, una apertura
real (14:36:46) llegó como `PROXIMITY=OPEN` con el **mismo valor** y se descartó como `noop`: no
refrescó `last_open_at`/`last_door_event_at`, no reseteó `door_stale`, no empujó al panel (SSE) y no
avisó al motor (la visita salió `PRESENCE` en vez de `DOOR`). Además, la evidencia de re-entrada de
F85/RF-112 podía confirmar fantasmas del radar con la puerta cerrada.

## RF-115: Frescura de puerta y re-entrada con contexto

- **RF-115.1**: Un `PROXIMITY` real (provider TUYA, `meta.source != 'resync'`) con el **mismo valor**
  que el último aplicado y un **instante nuevo** se clasifica `refresh`: **no** cambia
  `door_state`, pero actualiza `last_door_event_at` y `last_open_at`/`last_close_at`.
- **RF-115.2**: El `refresh` de puerta dispara los **mismos efectos post-commit** que un APPLY de
  puerta: luz (F28) y motor del almacén (`EV_DOOR_OPEN`/`EV_DOOR_CLOSE`); un `OPEN` refrescado en
  `IDLE` crea visita `DOOR`.
- **RF-115.3**: El resync REST (`meta.source='resync'`) sigue en `noop` (mantiene F77.5). El sondeo
  bajo demanda `POST /almacen-api/sensors/refresh` **sí** refresca (acción explícita del usuario).
- **RF-115.4**: La confirmación de re-entrada (RF-112) exige además **contexto de puerta**
  (`iot_sessions.door_state='OPEN'`); un episodio de radar con la puerta cerrada no se confirma por
  el mero hecho de haber una visita real reciente.
- **RF-115.5**: `presence_events.discard_reason` admite el valor **aditivo** `refresh`
  (`VARCHAR(16)`, sin migración).
- **RF-115.6**: **No regresión**: la regresión completa termina con **0 failures**; **BLOCK 59**
  nuevo con marcadores F86. Sin cambios de UI (decisión del operador: el sensor manda).

---

# Fase 87: Veracidad de presencia y limpieza de grabaciones del almacén (RF-116…RF-121)

**Motivo** (2026-10-08): el panel `/almacen` muestra el monigote "dentro" con la sala vacía, las
visitas fantasma se confirman como reales y los clips NOISE no se borran. Evidencia en vivo:
`iot_sessions.presence_state=PRESENT` durante **9 min** con el almacén vacío (08:40:47→08:50:04) →
`warehouse_state=RECORDING_INSIDE` y visita 896 `ENTERED` con **557 s**; **410 grabaciones NOISE en
`SAVED` = 4,7 GB** (el tope F73 de 60 s las finaliza antes de que llegue el descarte); ~25–30 visitas
NOISE/hora; `warehouse-retention.php` no se ejecuta desde ningún timer/cron.

## RF-116: Frescura y credibilidad de la presencia del almacén

- **RF-116.1**: `GET /almacen-api/state` añade de forma **aditiva** `live.presence_stale` (bool),
  calculado desde `iot_sessions.last_presence_event_at` con umbral `PRESENCE_STALE_SECONDS`
  (configurable; por defecto **180 s**). `presence_age_seconds` se conserva como diagnóstico.
- **RF-116.2**: Cuando `presence_stale=true`, el panel **no afirma** presencia: el chip pasa a
  "SIN DATOS" y `warehouse.occupied=false`; el monigote no se pinta dentro. **La visita del motor
  no se cierra** por antigüedad de señal (decisión del operador: no cortar una estancia real
  silenciosa).
- **RF-116.3**: La frescura se difunde por SSE (entra en el fingerprint) sin campos que cambien
  cada segundo. Sin rutas nuevas y sin sondeo a Tuya.

## RF-117: Evidencia reforzada de las visitas disparadas por presencia

- **RF-117.1**: `PresenceEvidence::isConfirmed` confirma una visita iniciada **solo** por presencia
  únicamente si se cumple alguna de estas condiciones:
  - `moves >= min_moves` (eventos `move` distintos; defecto 2), **o**
  - hubo un evento de puerta `PROXIMITY` aplicado dentro del episodio, **o**
  - duración `>= static_seconds` (configurable; defecto **1800 s**).
- **RF-117.2**: Se **elimina** el criterio `events >= min_events` (contaba `presence` no-op y
  confirmaba parpadeos `m1 p2`). La columna `warehouse_presence_min_events` se conserva por
  compatibilidad, sin efecto en la decisión.
- **RF-117.3**: Migración `0124`: `warehouse_presence_static_seconds` pasa a `1800` (default y valor
  de `ALMACEN_BEBIDAS`), idempotente.
- **RF-117.4**: Se mantienen sin cambios el contexto de re-entrada F85 (`warehouse_reentry_context_seconds`)
  y el requisito de puerta abierta F86/RF-115.4.

## RF-118: Grabación fiel al ciclo de puerta

- **RF-118.1**: En `STATE_RECORDING_INSIDE`, un `EV_DOOR_OPEN` real (no-op actual) devuelve la acción
  `A_ENSURE_RECORDING`.
- **RF-118.2**: `WarehouseRecordingService` ejecuta `A_ENSURE_RECORDING`: si la visita no tiene
  ninguna grabación `PENDING`/`RECORDING`, arranca EXT+INT del episodio actual; si ya hay una
  activa, no hace nada. No se encadenan clips por tiempo (el tope F73 de 60 s se mantiene).
- **RF-118.3**: Una apertura real de puerta nunca deja la visita sin grabación por venir de un
  estado heredado de un fantasma de radar.

## RF-119: Descarte efectivo de clips (incluidos los finalizados por el tope)

- **RF-119.1**: `requestDiscard` marca `discard_requested=1, stop_requested=1` en **todas** las
  filas de la visita/posición con `status <> 'DISCARDED'` (incluye `SAVED`, `PENDING`, `RECORDING`,
  `FAILED`), no solo `PENDING`/`RECORDING`.
- **RF-119.2**: El recorder procesa las filas `SAVED`/`PENDING`/`FAILED` con `discard_requested=1`:
  borra el fichero y el póster (si los hay) y las pasa a `DISCARDED` con `stopped_at`.
- **RF-119.3**: Limpieza puntual de los clips NOISE históricos (`status='SAVED'` con visita
  `outcome='NOISE'`) mediante `warehouse-purge`/retención.

## RF-120: Retención automática del almacén

- **RF-120.1**: Nuevo par systemd `cerraduras-warehouse-retention.service` + `.timer` (diario) que
  ejecuta `bin/warehouse-retention.php`.
- **RF-120.2**: `start-all.sh` habilita/arranca el timer si el unit está instalado (sin duplicar);
  `stop-all.sh` lo detiene.
- **RF-120.3**: `system_settings.warehouse.retention_days` queda declarado (migración `0124`);
  `1` en pruebas, `0` desactiva el borrado.

## RF-121: Sin cuota Tuya / no regresión

- **RF-121.1**: Ningún cambio añade llamadas a la API REST de Tuya ni temporizadores de sondeo
  (F74/RF-87 y F78/RF-101 intactos).
- **RF-121.2**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**.
- **RF-121.3**: Se añade **BLOCK 60** al runner con marcadores F87 y se actualizan los units
  `PresenceEvidenceTest`, `WarehouseRecordingDecisionTest` y `croquis-logic.test.js`.
- **RF-121.4**: La UI del `/dashboard` de habitaciones no se toca.

---

# Fase 88: Presencia robusta del almacén por fusión de sensores (RF-122…RF-126)

**Motivo** (2026-10-08): el radar 24G emite con la sala vacía un ciclo `move` → `presence` → `none`
cada 1–3 min (`source=real`). F80 acepta el primer `PRESENT` al instante → visita + grabación; el
tope F73 corta a 60 s y F87 lo marca `NOISE`, pero **el ciclo se repite continuamente** (visitas
920–931 seguidas). El radar es la única señal y no es fiable. Se introduce un sistema de presencia
por **fusión de sensores**: la presencia se confirma con **evidencia física** (movimiento de cámara
o ciclo de puerta); el radar solo **mantiene** la ocupación.

## RF-122: Worker de movimiento de cámaras (nuevo, local, sin cuota Tuya)

- **RF-122.1**: `bin/camera-motion-worker.js` (Node) mantiene un `ffmpeg` por cámara habilitada del
  almacén, leyendo el **restream RTSP de go2rtc** (`rtsp://127.0.0.1:8554/<stream>`) para compartir
  la conexión con las cámaras, a baja resolución y en escala de grises.
- **RF-122.2**: Detecta movimiento por diferencia de frames (umbral de píxel + % mínimo de píxeles
  cambiados) con **histéresis** (K de N frames) y anti-rebote, y publica
  `POST /almacen-api/motion {device_id}` al iniciar un episodio de movimiento.
- **RF-122.3**: Se reconecta si `ffmpeg` muere; **nunca** registra la URL RTSP. Sin llamadas a Tuya.
  Gestionado por systemd (`cerraduras-camera-motion.service`, `Restart=always`) y por
  `start-all.sh`/`stop-all.sh`.
- **RF-122.4**: Parámetros por `.env`: `CAMERA_MOTION_FPS`, `CAMERA_MOTION_SCALE`,
  `CAMERA_MOTION_THRESHOLD`, `CAMERA_MOTION_MIN_PCT`, `CAMERA_MOTION_MIN_FRAMES`.

## RF-123: Fusión de presencia (cámara + puerta + radar)

- **RF-123.1**: Migración `0125`: `devices.last_motion_at DATETIME(3) NULL`.
- **RF-123.2**: `POST /almacen-api/motion` valida un dispositivo `CAMERA` del almacén y actualiza
  `last_motion_at`; `/almacen-api/cameras` y el bloque `live` lo exponen de forma **aditiva**.
- **RF-123.3**: Un `PRESENT` de radar (`provider=TUYA`) en una sala `ALMACEN_BEBIDAS` solo se
  **aplica** si hay evidencia física: movimiento de la cámara **INTERIOR** dentro de
  `FUSION_MOTION_WINDOW_SECONDS` (def. **20**) **o** un evento de puerta dentro de
  `FUSION_DOOR_WINDOW_SECONDS` (def. **90**). Si no, se audita con `discard_reason='uncorroborated'`
  y **no** se aplica: no se crea visita ni grabación.
- **RF-123.4**: `FUSION_INCLUDE_EXTERIOR` (def. `false`) permite que el movimiento de la cámara
  EXTERIOR también corrobore. Si la sala no tiene cámara INTERIOR, solo la puerta corrobora (modo
  degradado).
- **RF-123.5**: `ABSENT` (`none`) siempre se aplica. Los eventos de puerta siguen alimentando al
  motor de grabación como hasta ahora (F85/F86).
- **RF-123.6**: **Fail-safe**: si no hay `last_motion_at` (worker caído), el radar aislado se
  rechaza; un ciclo de puerta sigue confirmando (no se pierde una entrada real).

## RF-124: Panel y observabilidad

- **RF-124.1**: El croquis y `warehouse.occupied` reflejan la presencia fusionada; se mantiene
  `presence_stale` (F87). Se expone `live.motion_active` (aditivo).
- **RF-124.2**: `/almacen-api/cameras` incluye `last_motion_at` y `motion_active` por cámara.

## RF-125: Diagnóstico y hardware

- **RF-125.1**: `bin/presence-fusion-report.php` cruza `presence_events` con `last_motion_at` de un
  periodo (solo lectura, sin cuota) para cuantificar fantasmas y validar umbrales.
- **RF-125.2**: Documentar la revisión del **MC400D** (se atasca en `OPEN`; `door_stale`) y la
  **recalibración del 24G** (`far_detection`/`sensitivity`/orientación).

## RF-126: Sin cuota / no regresión

- **RF-126.1**: Ningún cambio añade llamadas a la API REST de Tuya ni temporizadores de sondeo
  (F74/RF-87 y F78/RF-101 intactos).
- **RF-126.2**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**;
  **BLOCK 61** nuevo con marcadores F88 y units (`SensorEventDecisionTest`, `IotSessionServiceTest`,
  `camera-motion-worker.test.js`).
- **RF-126.3**: La UI del `/dashboard` de habitaciones no se toca.

---

# Fase 89: Firmware productivo para la base nueva R35D-B (RF-127…RF-132)

**Motivo** (2026-10-19): la base definitiva ya está validada a nivel de hardware
(`r35d-basic-test.ino`), pero el firmware productivo sigue siendo el del prototipo
(GM65 por USB Host, relé GPIO16 activo-bajo, pulsador GPIO4). Se crea el sketch
definitivo partiendo del productivo y cambiando **solo** el hardware.

## RF-127: Base y continuidad productiva

- **RF-127.1**: El sketch nuevo se crea en
  `docs/esp32-qr-reader/scanner-relay-prod-r35d.ino` partiendo de
  `scanner-relay-prod-12v-robusto-lowpower.ino`; no es una reescritura desde cero.
- **RF-127.2**: Conserva WiFiManager/NVS, wipe de WiFi por build nuevo, credencial
  individual `device-cred`, TLS con CA embebida, NTP, `/api/v1/qr/validate`,
  health, heartbeat, command-queue (`check`), identify, announce de fábrica,
  watchdog de 60 s, mitigaciones de brownout, prioridad del QR y keep-alive.
- **RF-127.3**: No cambia ningún contrato HTTP ni endpoint existente.

## RF-128: Adaptación al hardware nuevo

- **RF-128.1**: Elimina el host USB y sus callbacks. No incluye ni inicializa la
  librería del host USB.
- **RF-128.2**: Lee el R35D-B por UART1 a **9600 8N1**, RX=GPIO18, TX=GPIO17,
  DIR=GPIO7 (LOW=lectura, HIGH=escritura), texto ASCII plano + CRLF. Inicializa
  `Serial1` en `setup()`, después de `initVariant()`, y amplía el buffer RX para
  un JWT de ~200 bytes.
- **RF-128.3**: La cerradura usa GPIO15 **activo-alto** y la secuencia validada
  del proveedor: 250 ms HIGH + 125×(1 ms ON / 1 ms OFF) + 30×(5 ms ON / 5 ms OFF)
  + LOW final. No reutiliza `relayOn`/`relayOff` ni el reposo tri-state.
- **RF-128.4**: La secuencia no bloquea `loop()`/TLS: corre en una tarea FreeRTOS
  dedicada, replica los tiempos y termina siempre en LOW.
- **RF-128.5**: LEDs externos rojo GPIO1 y verde GPIO2. Por defecto rojo ON,
  verde OFF; al abrir, verde ON y rojo OFF durante 3 s y después vuelve al estado
  cerrado. El LED verde integrado (GPIO15) no se usa como indicador.
- **RF-128.6**: El pulsador de identify y el reset de provisioning pasan a GPIO9
  (`INPUT_PULLUP`, LOW = pulsado). Mantenerlo al arrancar borra solo las
  credenciales WiFi y reabre el portal, como GPIO4 en el prototipo.
- **RF-128.7**: Los códigos de diagnóstico de arranque (1 normal, 2 cuelgue SW,
  3 brownout) usan el LED rojo externo y vuelven a rojo fijo; no usan el verde.

## RF-129: Lectura QR, autoridad de la API y antirrebote

- **RF-129.1**: El pre-filtro del R35D-B descarta vacío, no imprimible y longitud
  mínima, pero **no** exige dos puntos ni un formato JWT concreto. El texto puede
  ser un JWT de ~200 bytes.
- **RF-129.2**: No se hardcodea ningún token de prueba. Todo texto válido se envía
  a `/api/v1/qr/validate` y la cerradura solo se acciona con **HTTP 200**.
- **RF-129.3**: Se mantiene un cooldown/debounce de 2 s para el mismo token.
- **RF-129.4**: Las lecturas descartadas se reportan de forma diferida a
  `/api/v1/devices/qr-rejected` con `len`/`dots`/hex y `fw="r35d-prod"`.

## RF-130: Operación segura y no regresión

- **RF-130.1**: La red no se usa con la cerradura activa: heartbeat periódico,
  SCANNER, announce e identify se difieren mientras `relayPulsing`.
- **RF-130.2**: El firmware no introduce polling ni llamadas a la API REST de
  Tuya (F74/RF-87 y F78/RF-101 intactos).
- **RF-130.3**: El sketch del prototipo no se modifica ni se flashea en la base
  nueva; el sketch nuevo no se flashea en la base antigua.

## RF-131: Verificación

- **RF-131.1**: Compila para `esp32:esp32:esp32s3usbotg` sin errores.
- **RF-131.2**: Unit estático `R35dProductionSketchTest.php` que verifica pines,
  protocolo, secuencia, LEDs, botón, endpoints, ausencia de USB Host, ausencia
  del token local y ausencia de polling Tuya.
- **RF-131.3**: Regresión completa `bash api/bin/run-tests.sh` con 0 failures.
- **RF-131.4**: Validación física en la placa nueva: QR válido abre, QR inválido
  no abre, LEDs correctos, identify GPIO9, heartbeat/command-queue, WiFi/TLS.


# Fase 93: Calibración, filtrado y veracidad de sensores (puerta y presencia)

**Motivo**: el sistema ya recibe puerta y presencia por push (Tuya/Zigbee) y tiene un
filtro radar (`RadarPresenceDecision`), pero faltaba un procedimiento medible de
calibración y varios bordes podían producir efectos falsos: una **ausencia candidata
cerraba la presencia** (`apply=true` sin evidencia suficiente), el **contacto cacheado**
podía refrescar la puerta Zigbee, la decisión radar no estaba serializada con la sesión,
el histórico usaba un `LIMIT` fijo y el calibrador solo atendía Tuya. Esta fase cierra
esos bordes y añade la instrumentación necesaria para calibrar con datos reales.

## RF-154: Presencia con evidencia temporal e histéresis

- **RF-154.1**: El modo radar se resuelve por sala. En el almacén se hereda
  `room_types.presence_mode`; en una sala normal solo se activa con
  `rooms.presence_mode_override` explícito. Sin override, el flujo de estancia/F48 no
  cambia.
- **RF-154.2**: Ni un `PRESENT` ni un `ABSENT` **candidato** alteran la ocupación
  efectiva: se auditan con `discard_reason` (`candidate`/`uncorroborated`/
  `candidate_absent`) y no crean visitas, grabaciones, luces ni salidas. Solo una
  decisión confirmada se aplica.
- **RF-154.3**: La decisión radar se calcula dentro de la transacción y con la sesión
  bloqueada. El histórico se acota por **tiempo** (todas las ventanas configuradas,
  con margen), nunca por un número arbitrario de filas.
- **RF-154.4**: La frescura (`stale`) sigue siendo una marca de comunicación: un sensor
  mudo no equivale a ausencia ni cierra la ocupación.
- **RF-154.5**: Se mantiene la prohibición de pollers y de llamadas periódicas a Tuya.

## RF-155: Puerta fiel por transporte

- **RF-155.1**: La puerta mostrada y aplicada sigue al contacto físico; el comando del
  relé no la abre.
- **RF-155.2**: En Zigbee, solo un evento cuyo `meta.entity = contact` es un reporte
  real de la puerta. Los campos `contact` cacheados que viajan en payloads de presencia,
  batería o iluminancia **no** refrescan la frescura ni crean transiciones.
- **RF-155.3**: Un reporte real de puerta con el mismo valor y un instante nuevo
  refresca la frescura sin cambiar el estado (F86/RF-115), también en Zigbee.
- **RF-155.4**: El arranque (`bootstrap`) siembra estado sin tratarse como transición.

## RF-156: Calibración del radar Zigbee sin cuota

- **RF-156.1**: `GET /dashboard-api/presence-calibrate/status?room_id=N` atiende ambos
  transportes. Para Zigbee devuelve `transport: ZIGBEE2MQTT`, `dp_caps`, los valores
  reales recibidos por push y `settings_age_seconds`.
- **RF-156.2**: Zigbee2MQTT publica la configuración del radar en cada reporte de
  presencia; el mapper guarda un snapshot acotado (`meta.settings`) con
  `radar_sensitivity`, `minimum_range`, `maximum_range`, `detection_delay`,
  `fading_time`, `target_distance` e `illuminance`. No se guarda el payload completo.
- **RF-156.3**: `POST /dashboard-api/presence-calibrate/set` publica en `<topic>/set`
  (QoS 1) solo parámetros del radar. Un PUBACK no basta: `applied=true` exige un evento
  **nuevo** cuyo snapshot coincida con lo pedido. Sin confirmación no se guarda.
- **RF-156.4**: La calibración Zigbee no admite `/get` ni sonda REST: no consume cuota
  Tuya ni crea procesos de fondo.
- **RF-156.5**: El panel adapta el modal al transporte y muestra ajustes avanzados solo
  para Zigbee; el guardado conserva un snapshot por dispositivo.

## RF-157: Representación honesta en ambos paneles

- **RF-157.1**: `GET /api/v1/rooms/{id}/live` expone aditivamente `presence_decision`
  (última decisión radar auditada). `/dashboard` distingue `PRESENT?`/`PRESENT` y
  `ABSENT?`/`ABSENT`, con el motivo en el `title`.
- **RF-157.2**: `/almacen` mantiene su croquis; una ausencia candidata muestra
  “AUSENCIA NO CONFIRMADA” y no pinta a la persona fuera mientras la ocupación siga
  vigente.
- **RF-157.3**: Ningún panel presenta una señal atrasada o un candidato como un hecho.

## RF-158: Captura reproducible y criterios de aceptación

- **RF-158.1**: `bin/sensor-capture.php --room=N` registra en JSONL los eventos ya
  persistidos (señal, `applied`, `discard_reason`, decisión radar y `settings`) junto
  con marcas físicas (`--mark=ETIQUETA`). Solo lee la BD local; no sondea Tuya.
- **RF-158.2**: `--analyze=archivo` recalcula la decisión sobre la captura sin efectos y
  resume confirmaciones, candidatos y transiciones.
- **RF-158.3**: La aceptación exige: 10 transiciones normales de puerta correctas,
  ninguna entrada real perdida, ningún efecto falso en sala vacía durante la ventana
  acordada, coherencia panel-servidor y regresión con 0 fallos.
- **RF-158.4**: Los valores finales de calibración y de ventanas se eligen con las
  medidas; el repositorio aporta el procedimiento y la configuración inicial.


# Fase 94: Asistente de verificación física de sensores

**Motivo**: las comprobaciones físicas de F93 necesitaban una herramienta que guiara al
operador paso a paso, validara cada acción en el momento y dejara un registro analizable,
sin depender de una sesión de asistencia y sin procesos de fondo.

## RF-159: Asistente guiado con validación en servidor

- **RF-159.1**: `GET /sensores` sirve una página sin frameworks con pasos ordenados por
  bloques (puerta, radar, calibración, paneles y cierre).
- **RF-159.2**: Cada paso declara acción, resultado esperado y una regla del catálogo
  `assets/sensor-tests.json`; la validación se ejecuta **en el servidor** y no confía en
  reglas enviadas por el cliente.
- **RF-159.3**: Al pulsar `Hecho, validar` se evalúa la ventana desde el inicio del paso y
  se devuelve PASS/FAIL/SKIP con motivo y detalles; el operador puede forzar FAIL o SKIP.
- **RF-159.4**: Los pasos largos (sala vacía, persona inmóvil) indican una duración mínima;
  si no se cumple, el resultado es SKIP con el tiempo medido, no FAIL.
- **RF-159.5**: La UI muestra en vivo el estado de puerta/presencia y los últimos eventos
  (aplicado/descartado y motivo). El refresco es una lectura local a la BD y solo ocurre
  con la pestaña visible.

## RF-160: Corridas persistentes y análisis

- **RF-160.1**: Cada corrida se guarda en `api/run/sensores/<run_id>.json` (estado,
  pasos, evidencias y resumen) y `<run_id>.jsonl` (log append-only de inicio de paso,
  validaciones y ventana de eventos).
- **RF-160.2**: Se pueden listar, abrir, exportar (JSON/Markdown) y finalizar corridas.
  El informe incluye PASS/FAIL/SKIP por paso, motivos, efectos observados y la
  configuración inicial del radar.
- **RF-160.3**: El asistente incluye la calibración del radar Zigbee (mismos endpoints de
  F93) y registra los valores iniciales para poder verificar su restauración.
- **RF-160.4**: Sin pollers ni llamadas a Tuya: solo BD local y MQTT cuando el paso lo
  requiere.


## RF-161: Frescura por último reporte del sensor

- **RF-161.1**: `presence_stale` se calcula desde el último **reporte** de presencia
  (aplicado o descartado), no desde la última transición aplicada. Un radar que repite
  `PRESENT` mantiene la señal fresca aunque no cambie el estado.
- **RF-161.2**: Un evento `stale` (atrasado) no refresca la frescura ni retrocede las
  marcas de orden.
- **RF-161.3**: El estado (`presence_state`) solo cambia con decisiones aplicadas; la
  frescura no altera la ocupación, solo su validez.


# Fase 95: Flujo universal de verificación Zigbee

**Alcance**: los tres dispositivos Zigbee definitivos de `almacenZigbee`:
puerta SONOFF SNZB-04P, radar Tuya ZY-M100-S_2 y luz SONOFF ZBMINIL2.
Sin Tuya cloud, sin cuota y sin pollers. Un único flujo, sin modo experto.

## RF-162: Polaridad automática por dispositivo

- **RF-162.1**: el contacto puede montarse invertido. La app lo detecta con la
  puerta cerrada y lo corrige **solo en ese dispositivo** mediante
  `devices.meta_json.door_polarity` (`normal`|`inverted`).
- **RF-162.2**: la inversión se aplica en el ingress Zigbee antes del dominio, de
  modo que paneles, ventanas y reglas de salida ven la semántica canónica.
- **RF-162.3**: la corrección exige un evento `contact` fresco (≤90 s) y la
  confirmación humana de que la puerta está cerrada; se audita y se puede deshacer.
- **RF-162.4**: al corregir la polaridad se actualiza el estado de sesión a
  `CLOSED` para que el primer ciclo posterior se aplique correctamente.
- **RF-162.5**: la tarjeta de puerta valida 3 ciclos (normal, lento y rápido) con
  secuencia exacta y final cerrado; tolera un ciclo extra, no flapping.

## RF-163: Preflight y dispositivos

- **RF-163.1**: antes de empezar se detectan los 3 dispositivos, transporte,
  última señal, batería, LQI y configuración del radar.
- **RF-163.2**: la tira de dispositivos muestra verde si están reconocidos y con
  señal reciente, rojo si no hay acceso/estado, ámbar si no hay datos.
- **RF-163.3**: puerta y radar son obligatorios; la luz es opcional
  (`NO INSTALADO`) y no bloquea el veredicto.
- **RF-163.4**: la salud distingue dispositivos periódicos y de evento. El radar
  (Router) sin push reciente es `SIN DATOS`; la puerta (SNZB-04P) y la luz
  (ZBMINIL2), que solo emiten al cambiar, muestran `RECONOCIDO` con “sin actividad
  hace X” en verde, nunca `SIN DATOS` ni rojo por silencio.

## RF-164: Ventanas e intentos

- **RF-164.1**: la ventana de un paso empieza al pulsar `Empezar prueba`
  (`attempt/start`), nunca al abrir la tarjeta.
- **RF-164.2**: solo puede haber un intento activo por sala; una segunda petición
  devuelve `409`.
- **RF-164.3**: los intentos son inmutables; repetir un paso crea uno nuevo y el
  anterior queda auditado.
- **RF-164.4**: `stale`/sin señal se trata como `UNVERIFIED`, nunca PASS.
- **RF-164.5**: `SKIP` no cuenta como PASS.
- **RF-164.6**: desde cualquier fase, el técnico puede reiniciar toda la
  verificación. El servidor archiva la corrida como `abandoned`, cancela/audita
  el intento activo y crea una corrida nueva desde Puerta; no borra la evidencia
  anterior ni restaura automáticamente la configuración física.

## RF-165: Radar dentro

- **RF-165.1**: detecta presencia **real** (incluye descartes por `no_context`),
  no solo la decisión de dominio.
- **RF-165.2**: exige 30 s de presencia continua; si no detecta en 20 s, la app
  puede subir sensibilidad (+2) y luego alcance (+0,75 m), con confirmación por
  push y máximo 2 escalados.
- **RF-165.3**: si el sensor está stale, el resultado es `UNVERIFIED`.

## RF-166: Radar fuera

- **RF-166.1**: exige 50–60 s de ventana, sin `PRESENT` real tras un margen de
  fading de 20 s, y ausencia final confirmada.
- **RF-166.2**: si detecta de más, baja alcance (−0,75 m) o sensibilidad (−1),
  máximo 2 ajustes, y repite.
- **RF-166.3**: no debe crear visitas, grabaciones ni estancias (`effects_delta`).

## RF-167: Luz y veredicto

- **RF-167.1**: la app envía ON/OFF al gateway Zigbee y espera el estado reportado
  ≤10 s; el técnico confirma físicamente encendido y apagado.
- **RF-167.2**: discrepancia entre telemetría y confirmación humana → FAIL.
- **RF-167.3**: veredicto por dispositivo y global: `CORRECT`, `WITH_RESERVES`,
  `REVIEW`, `INCOMPLETE`, `NOT_EVALUABLE`. Un `FAIL` instalado bloquea el verde.
- **RF-167.4**: el veredicto se da al terminar; el “reposo” de 30 min se comprueba
  después, al reabrir la sala o pulsar `Comprobar reposo`, sin proceso de fondo.

## RF-168: Fichas NFC

- **RF-168.1**: cada ficha tiene un número único y un código único; el código se
  guarda protegido (hash) y solo se muestran los últimos 4 caracteres.
- **RF-168.2**: una ficha puede estar `AVAILABLE`, `ASSIGNED` o `DISABLED`.
- **RF-168.3**: una ficha asignada no puede asignarse a otra llave vigente; al
  revocar la llave vuelve a estar disponible.
- **RF-168.4**: la integración con lectores NFC no forma parte de esta fase.

## RF-169: Roles operativos

- **RF-169.1**: se añaden los roles Encargado, Camarero y Dirección; Limpieza ya
  existía. Los roles determinan los permisos por tipo de sala.
- **RF-169.2**: el trabajador conserva un único rol. Los permisos de una llave
  individual se copian del rol al crearla y luego pueden personalizarse.

## RF-170: Llaves

- **RF-170.1**: una llave tiene etiqueta, titular (`WORKER` o `ROLE`), tipo
  (`QR` o `NFC`), fin de validez y permisos por tipo de sala o “todos”.
- **RF-170.2**: la llave de trabajador identifica al trabajador y abre sesión.
- **RF-170.3**: la llave de rol es compartida y anónima: no identifica a una
  persona ni crea sesión individual.
- **RF-170.4**: una llave caducada o revocada no ordena abrir la cerradura.
- **RF-170.5**: el QR se genera una vez, puede regenerarse y se descarga como
  imagen PNG desde el panel.
- **RF-170.6**: una llave NFC exige una ficha disponible en el momento de crearse.

## RF-171: Validación desde cualquier lector QR

- **RF-171.1**: `/api/v1/qr/validate`, `/api/v1/workers/qr/validate` y
  `/api/v1/keys/validate` aceptan QR de llave.
- **RF-171.2**: el permiso se evalúa contra el tipo de sala del lector/sala
  indicada; “todos los tipos” incluye tipos creados después.
- **RF-171.3**: toda decisión, concedida o denegada, queda auditada con llave,
  sala, lector, resultado y motivo.

## RF-172: Historial

- **RF-172.1**: se consulta por trabajador, por llave y globalmente, con filtros
  por fecha, sala y resultado.
- **RF-172.2**: las llaves de rol muestran “compartida” y nunca un trabajador
  inventado.

## RF-173: Verificación física del lector RFID del R35D-B

- **RF-173.1**: el diagnóstico debe leer el R35D-B por UART1 9600 8N1
  (RX=18, TX=17, DIR=7 en LOW), sin WiFi, sin API, sin NVS y con GPIO15 en LOW.
- **RF-173.2**: debe volcar cada trama cruda (longitud, terminador, HEX y ASCII)
  y emitir una señal `ALIVE` periódica para distinguir silencio de un monitor
  desconectado.
- **RF-173.3**: antes de flashear el diagnóstico se debe respaldar la flash
  completa; la restauración preferente es escribir ese mismo respaldo.
- **RF-173.4**: la prueba se considera correcta si un QR de control produce una
  trama y el mismo llavero produce el mismo identificador en lecturas repetidas.
- **RF-173.5**: el diagnóstico no introduce polling ni consumo de cuota Tuya.

---

## RF-174: Dos variantes de ESP (cerradura e imán)

- **RF-174.1**: los ESP siguen siendo `kind=RPI`; `subtype` declara el actuador:
  `CERRADURA` (ESP-cerradura) o `IMAN` (ESP-imán).
- **RF-174.2**: un alta o reclamación sin subtipo se interpreta como
  `CERRADURA` para no romper clientes existentes. Los RPI históricos se
  migran a `CERRADURA`.
- **RF-174.3**: el panel permite elegir la variante al crear o reclamar un
  ESP y no permite cambiarla después desde la edición ordinaria.
- **RF-174.4**: el subtipo no cambia el hardware: solo identifica qué sketch
  debe cargarse. La variante declarada por el firmware se registra aparte.

## RF-175: Telemetría de variante y versión del firmware

- **RF-175.1**: el heartbeat del ESP envía `firmware_variant` y
  `firmware_version`; se persisten sin alterar el subtipo configurado.
- **RF-175.2**: si la variante del sketch no coincide con el subtipo del
  panel, el heartbeat responde `variant_mismatch=true` y el desajuste queda
  visible en la respuesta/log del dispositivo.

## RF-176: Canal push de puerta Zigbee para ESP-imán

- **RF-176.1**: el ESP-imán conoce el estado de puerta por el sensor
  `PROXIMITY` con `transport=ZIGBEE2MQTT` de su mismo pack. No se consulta
  Tuya ni se hace `/get` al sensor.
- **RF-176.2**: el canal es `GET /dashboard-api/door-events`, autenticado con
  la credencial individual del ESP; solo puede escuchar la puerta de su pack.
- **RF-176.3**: el snapshot incluye `door_state`, `last_event_id` y
  `contiguous`. `contiguous=true` solo si no se ha perdido ningún evento
  aplicado desde el `since_id` presentado por el ESP.
- **RF-176.4**: si el hueco no es demostrable, el firmware no rearma el imán
  con el estado cacheado: exige una transición nueva del contacto.
- **RF-176.5**: los eventos de puerta se entregan ordenados por id, sin
  replay de eventos antiguos y sin interpretar batería/availability como
  transición.
- **RF-176.6**: sin sondeo periódico a Tuya; el canal usa push MQTT ya
  persistido y una conexión SSE de vida acotada.

## RF-177: Control seguro del imán

- **RF-177.1**: en reposo y con la puerta cerrada, la salida se mantiene con
  alimentación de mantenimiento configurable (ensayo F97.2b: 10 ms ON / 5 ms OFF; continuo y 950/50 conservados para revertir) para no
  sobrecalentar la fuente.
- **RF-177.2**: un QR autorizado corta la corriente de inmediato y espera
  hasta 4 s la apertura física.
- **RF-177.3**: si la puerta no se abre en la ventana, se rearma solo si el
  estado sigue siendo cerrado y el canal es fiable.
- **RF-177.4**: si la puerta se abre, el imán queda sin corriente de forma
  indefinida; ningún temporizador lo rearma.
- **RF-177.5**: al confirmarse el cierre estable (300 ms) se rearma; una
  reapertura durante la confirmación cancela el rearme.
- **RF-177.6**: un arranque o una pérdida de canal se resuelven en OFF hasta
  disponer de snapshot contiguo o de una transición nueva.
- **RF-177.7**: el diagnóstico de dispositivos y el comando `check` nunca
  pulsan el imán. Un único controlador escribe GPIO15.
# Requirements — Cerraduras Hotel

> **Última revisión de F92**: 2026-10-27 · **Estado**: aprobada; implementación en curso.
> **Última revisión de F91**: 2026-10-27 · **Estado**: especificación aprobada para integrar los
> tres dispositivos Zigbee en un pack y una sala de almacén aislados. Implementación pendiente.
> **Última revisión de F90**: 2026-10-26 · **Estado**: tres dispositivos emparejados en banco;
> caracterización funcional e integración pendientes. **Cadencia**: antes de cada paso de
> migración.

---

# Fase 92: Estado de conectividad por transporte (Zigbee y cámaras)

## Contexto

El panel `/dashboard` mostraba `sin verificar` los tres dispositivos Zigbee y las dos cámaras del
pack `PACK_ZIGBEE` aunque estaban encendidos. La liveness se decidía por `kind` (los Zigbee caían
en la rama Tuya cloud) y las cámaras no tenían sonda. Además, `ping-all-devices` podía sondear
Tuya con los IEEE Zigbee y con los `external_id` de cámara, gastando cuota y falseando el estado.

## RF-152: Liveness determinada por el transporte declarado

- **RF-152.1**: Si `devices.transport` está declarado, la liveness se decide por ese valor; no se
  infiere Tuya desde `kind`, `external_id`, etiqueta ni pack.
- **RF-152.2**: `ZIGBEE2MQTT`, `LOCAL` y `SIMULATED` nunca realizan llamadas a la API REST de Tuya.
- **RF-152.3**: Las filas con `transport=NULL` conservan el comportamiento legacy por `kind` para
  no romper salas existentes; la API sigue presentándolas como `UNKNOWN`.
- **RF-152.4**: `tuya_cloud` solo es `true` para `transport=TUYA` o para filas legacy NULL con
  `kind` Tuya (`PRESENCE`, `PROXIMITY`, `SWITCH`).
- **RF-152.5**: `probeTuyaOnlineOnce()` y las rutas de diagnóstico (`tuya-quota`, reset/apply-pack,
  calibración de presencia) rechazan dispositivos con transporte distinto de Tuya o legacy NULL.

## RF-153: Liveness Zigbee por push y availability

- **RF-153.1**: Zigbee `operational` se muestra `online`; `degraded` (presencia sin reportes)
  se muestra `unknown` con motivo `stale`; `waiting_signal`, `pending_mapping`, `attention` y
  `draft` se muestran `unknown` con su motivo.
- **RF-153.2**: Los dispositivos Zigbee edge-triggered (`PROXIMITY`, `SWITCH`) no se degradan por
  antigüedad de `last_seen_at`; una puerta o luz silenciosa puede seguir operativa.
- **RF-153.3**: Si llega `<topic>/availability` (`online|offline`), se persiste como verificación
  de conectividad en `devices.online_state` + `devices.online_probed_at` y prevalece sobre la
  inferencia por integración mientras esté fresca.
- **RF-153.4**: La availability nunca modifica `door_state`, `presence_state`, visitas ni genera
  `ABSENT`; es solo conectividad.

## RF-154: Sonda de cámaras bajo demanda

- **RF-154.1**: `CAMERA` se clasifica por categoría propia y no usa `last_seen_at`.
- **RF-154.2**: La sonda valida alcance del stream RTSP (ffprobe con timeout acotado; fallback TCP
  al puerto) y persiste `online_state`/`online_probed_at`.
- **RF-154.3**: La sonda se ejecuta solo al cargar el panel o pulsar «Comprobar dispositivos»,
  nunca en el poll periódico.
- **RF-154.4**: Sin sonda fresca el estado es `unknown`; una cámara deshabilitada o sin
  `rtsp_url` se reporta `unknown` con motivo y no se sondea.
- **RF-154.5**: Las credenciales RTSP nunca se escriben en logs ni en la respuesta HTTP.

## RF-155: Contrato del panel de dispositivos

- **RF-155.1**: `GET /dashboard-api/device-status` mantiene la forma y añade
  `liveness_source` y `liveness_reason` por dispositivo.
- **RF-155.2**: `POST /dashboard-api/ping-all-devices` acepta `verify_cameras` (default `false`).
- **RF-155.3**: Zigbee devuelve `checked_via="ZIGBEE"` sin sonda Tuya; cámara devuelve
  `checked_via="CAMERA"`; cámara nunca se reporta como `HEARTBEAT`.
- **RF-155.4**: Los contadores `online/offline/unknown` del pack siguen sumando `total`.

## RF-156: Presentación en `/dashboard`

- **RF-156.1**: Zigbee se etiqueta «vía Zigbee2MQTT»; cámara «vía sonda»; nunca Zigbee «vía Tuya».
- **RF-156.2**: Los estados `unknown` muestran el motivo (`sin señal reciente`, `sin verificar`,
  `esperando primera señal`, etc.) en lugar de un texto genérico.
- **RF-156.3**: `autoPingDevicesIfRoomHasPack()` y «Comprobar dispositivos» solicitan
  `verify_tuya` y `verify_cameras` solo para los transportes que correspondan.

## RF-157: Verificación

- **RF-157.1**: Unit de la política de liveness (Zigbee, cámara, legacy, `tuya_cloud`) y del
  parseo RTSP.
- **RF-157.2**: Bloque de runner F92 que comprueba sala 14, ausencia de sonda Tuya para Zigbee,
  rama de cámara y coherencia de contadores.
- **RF-157.3**: Regresión completa `bash api/bin/run-tests.sh` con 0 failures.
- **RF-157.4**: Verificación manual en `/dashboard`: pack `Pack Zigbee` en verde con los 9
  dispositivos cuando las cámaras respondan.

---

# Fase 91: Integración Zigbee aislada en `almacenZigbee`

## Contexto y decisiones aprobadas

Los tres dispositivos validados en el banco se integrarán en una topología nueva y aislada, sin
modificar el almacén de bebidas existente ni reactivar ningún poller o lectura periódica de Tuya.
La fuente de señal es exclusivamente MQTT push local (Zigbee2MQTT → Mosquitto).

Decisiones del operador que esta fase debe cumplir:

- Pack nuevo `Pack Zigbee` (`PACK_ZIGBEE`) y sala nueva `almacenZigbee` de tipo
  `ALMACEN_BEBIDAS`, independientes del almacén actual.
- El relé será **luz operativa**, controlable por la coreografía y manualmente desde el panel.
- Se intentará un algoritmo de presencia basado solo en el radar; el algoritmo de fusión con
  cámara **no se elimina** y queda seleccionable como salvaguarda.
- Los nombres MQTT `*-oficina` no se usarán en producción; se sustituyen por nombres definitivos.
- Objetivo de aceptación: **cero efectos falsos** (visitas, grabaciones, aperturas o luces
  provocadas por presencia no confirmada). No se promete que el radar físico nunca emita una
  señal errónea; se exige que el sistema no actúe sobre ella.
- La detección no puede depender de que la sala esté vacía un tiempo mínimo ni de que exista una
  ventana sin ocupación: debe soportar ocupación continua de 24 h o más.
- Ninguna decisión de esta fase puede introducir polling Tuya. F74/RF-87 y F78/RF-101 siguen
  vigentes sin excepción.

### Identidad de la provisión

| Elemento | Valor obligatorio |
|---|---|
| Tipo de sala | `ALMACEN_BEBIDAS` existente (no se crea otro tipo) |
| Código de sala | `almacenZigbee` |
| Nombre del pack | `Pack Zigbee` |
| Código del pack | `PACK_ZIGBEE` |
| Puerta | `PROXIMITY`, IEEE `0xc09b9efffef431fb`, etiqueta `Zigbee · Puerta · almacenZigbee` |
| Presencia | `PRESENCE`, IEEE `0xa4c138b2a3c49dbe`, etiqueta `Zigbee · Presencia · almacenZigbee` |
| Luz | `SWITCH`, IEEE `0xf044d3fffecd9e8e`, etiqueta `Zigbee · Luz · almacenZigbee` |
| Nombres MQTT | `almacen-zb-puerta`, `almacen-zb-presencia`, `almacen-zb-luz` |

## RF-143: Provisión aislada de pack, sala y dispositivos

- **RF-143.1**: Debe existir una sala nueva con código exacto `almacenZigbee` y tipo
  `ALMACEN_BEBIDAS`. No se reutiliza ni se renombra la sala del almacén actual.
- **RF-143.2**: Debe existir un pack nuevo `Pack Zigbee` con código `PACK_ZIGBEE`, asociado
  exclusivamente a `almacenZigbee`.
- **RF-143.3**: La sala se vincula al pack mediante el flujo canónico
  `device → pack → room`; no se crea una relación directa dispositivo-habitación.
- **RF-143.4**: Se registran exactamente los tres dispositivos de la tabla de identidad, con
  `external_id` igual al IEEE estable y sin duplicar los dispositivos del banco.
- **RF-143.5**: El provisioning es idempotente y falla cerrado ante colisiones de código, pack o
  `(kind, external_id)`; no modifica otras salas, packs ni dispositivos.
- **RF-143.6**: La provisión no habilita MQTT, no arranca workers, no instala systemd y no
  contacta con Tuya ni con el broker.
- **RF-143.7**: `almacenZigbee` debe funcionar sin cámaras. La ausencia de cámara es un estado
  válido y visible, no un error de configuración.

## RF-144: Alta y distinción de dispositivos en `/panel`

- **RF-144.1**: El panel debe permitir crear y editar habitaciones con código, tipo, notas y pack
  asignado; la asignación de pack usa el endpoint canónico `apply-pack`.
- **RF-144.2**: El panel debe permitir crear el pack, editarlo y añadir dispositivos dentro de él.
- **RF-144.3**: El alta de un dispositivo exige un pack seleccionado; no se ofrece un guardado que
  el contrato vaya a rechazar. “Sin pack” solo puede existir en inventario importado o edición
  explícita.
- **RF-144.4**: Cada dispositivo debe declarar un atributo explícito `transport` con valores
  `TUYA`, `ZIGBEE2MQTT`, `LOCAL`, `SIMULATED` o `UNKNOWN`. Los dispositivos se distinguen por
  `kind` (función) y `transport` (origen), no por el nombre del pack ni por heurísticas.
- **RF-144.5**: `transport` se expone de forma aditiva en las respuestas de dispositivos, pack y
  detalle de sala. Las filas existentes sin clasificar se muestran como `UNKNOWN` (“origen sin
  declarar”); no se infiere Tuya ni Zigbee a partir de `kind`, `external_id` o metadatos.
- **RF-144.6**: El panel muestra una insignia visible de transporte y una etiqueta de estado de
  provisión: borrador, asociado, pendiente de mapping, esperando primera señal, operativo,
  degradado o atención.
- **RF-144.7**: La sala `almacenZigbee` se presenta como piloto Zigbee independiente y no se
  confunde visualmente con el almacén existente.
- **RF-144.8**: Los formularios nuevos deben ser operables por teclado, con diálogo accesible,
  foco gestionado y anuncios `aria-live` para asociaciones y errores.

## RF-145: Ingesta MQTT definitiva de puerta y presencia

- **RF-145.1**: Los topics definitivos son `zigbee2mqtt/almacen-zb-puerta`,
  `zigbee2mqtt/almacen-zb-presencia` y `zigbee2mqtt/almacen-zb-luz`. El mapa productivo no puede
  contener nombres `*-oficina`.
- **RF-145.2**: La puerta mapea `contact=true → OPEN` y `contact=false → CLOSED`. Esta semántica
  debe probarse explícitamente para evitar una inversión que afecte a coreografía, luz y salidas.
- **RF-145.3**: La presencia mapea `presence=true → PRESENT` y `presence=false → ABSENT`.
  `illuminance`, `target_distance`, `linkquality`, ajustes de radar, `update` y metadatos OTA no
  generan eventos de dominio.
- **RF-145.4**: `availability` es solo telemetría de disponibilidad. `offline` no equivale a
  ausencia, no cierra estancia, no apaga la luz y no crea un evento de salida.
- **RF-145.5**: Todo evento se audita con `provider=ZIGBEE2MQTT`, topic, entidad, valor,
  `received_at` UTC con milisegundos y motivo de aplicación o descarte. No se guarda el payload
  completo si contiene datos innecesarios.
- **RF-145.6**: El orden y la deduplicación siguen siendo responsabilidad del dominio. Una
  reentrega MQTT no puede producir una segunda transición; una transición real posterior con el
  mismo valor sí debe aplicarse.
- **RF-145.7**: El arranque tardío del consumidor no puede convertir un estado retenido o cacheado
  en una transición nueva. Los estados de arranque se etiquetan como `bootstrap`, con edad, y solo
  actualizan el último valor conocido.
- **RF-145.8**: La configuración MQTT recomendada es QoS 1 para puerta y relé, QoS 0 para el
  radar, `retain=true` solo para puerta y relé, y filtrado de atributos del radar no usados. Cualquier
  cambio debe quedar documentado por dispositivo.
- **RF-145.9**: El consumidor no ejecuta `/get`, interview remoto ni ninguna lectura bajo demanda
  sobre `contact` o `presence`; ambos son push-only.
- **RF-145.10**: El flujo Zigbee no importa, instancia ni invoca clientes, credenciales, URLs o
  temporizadores de Tuya. Una guardia automática debe impedirlo.

## RF-146: Buffer de entrada duradero con ACK posterior a persistencia

- **RF-146.1**: Se sustituye el consumo directo con `mosquitto_sub` por un ingreso MQTT que
  confirma QoS 1 **solo después** de persistir el mensaje en un spool local duradero. No se
  confirma al broker un evento que todavía no está en disco.
- **RF-146.2**: Cada registro del spool contiene versión de esquema, topic, payload, hash,
  `received_at`, QoS, flag de duplicado y estado de procesamiento. La escritura usa fichero
  temporal, `fsync` del fichero y del directorio, y `rename` atómico.
- **RF-146.3**: Un consumidor de dominio separado procesa el spool en orden, normaliza y entrega a
  `IotSessionService`. No se elimina ni marca como completado un registro antes de confirmar el
  procesamiento del dominio.
- **RF-146.4**: La garantía contratada es **at-least-once desde el broker hasta el spool** más
  idempotencia de dominio. No se declara exactly-once ni atomicidad entre broker y base de datos.
- **RF-146.5**: Ante fallo de dominio se aplica reintento con backoff acotado y, tras el límite,
  cuarentena con diagnóstico. Un registro corrupto no bloquea el resto.
- **RF-146.6**: El spool tiene límites de antigüedad, número y tamaño. Al alcanzarlos se aplica
  backpressure o se detiene el ACK; nunca se descartan silenciosamente eventos para “seguir
  consumiendo”.
- **RF-146.7**: Existe una herramienta de inspección y replay manual del spool. El replay no
  consulta sensores, no usa Tuya y no duplica efectos gracias a la deduplicación de dominio.
- **RF-146.8**: Se exponen métricas operativas: pendientes, procesados, cuarentena, antigüedad del
  más antiguo, última recepción y última entrega al dominio.
- **RF-146.9**: El spool vive fuera de Git, con permisos restrictivos, y no contiene credenciales
  MQTT ni datos de Tuya.

## RF-147: Luz Zigbee operativa y control manual

- **RF-147.1**: El ZBMINIL2 se integra como `SWITCH` operativo, no como mera telemetría. La
  coreografía existente puede encenderlo y apagarlo.
- **RF-147.2**: Las órdenes se publican en `zigbee2mqtt/almacen-zb-luz/set` con
  `{"state":"ON"}` o `{"state":"OFF"}` y QoS 1. No se usa `TOGGLE` ni se hacen lecturas repetidas.
- **RF-147.3**: Una orden solo se considera aplicada cuando llega un reporte de estado MQTT con el
  valor solicitado. El PUBACK del broker solo prueba entrega al broker, no cambio físico.
- **RF-147.4**: Si no llega confirmación dentro de un timeout configurable, el estado queda
  `unconfirmed` con auditoría y el panel lo muestra. No hay reintentos infinitos ni polling.
- **RF-147.5**: Zigbee2MQTT debe configurarse con `optimistic:false` y `power_on_behavior:off`
  para este dispositivo. Los 2–3 reportes por orden se deduplican.
- **RF-147.6**: El panel permite control manual `ON`/`OFF` con la misma autorización que las
  acciones del almacén. La acción manual queda auditada con usuario, hora y resultado.
- **RF-147.7**: Un cambio manual físico del interruptor actualiza el panel por push, sin sondeo.
- **RF-147.8**: La instalación eléctrica del relé la realiza únicamente un electricista autorizado,
  con circuito desenergizado y comprobación final. El software no sustituye ninguna medida de
  seguridad eléctrica.

## RF-148: Algoritmo de presencia por radar con cámara conservada como respaldo

- **RF-148.1**: Deben existir modos de decisión por sala configurables:
  `camera_fusion` (comportamiento F88 actual), `radar_door` (radar con corroboración de puerta, sin
  cámara), `radar_only_shadow` (calcula radar-only pero no actúa), `radar_only` (radar como
  decisión principal, sin cámara ni requisito de puerta) y `mixed` (puerta cerrada → `radar_door`;
  puerta abierta → `radar_only`, para salidas con la puerta abierta).
- **RF-148.2**: El modo por defecto de `almacenZigbee` será `mixed` hasta completar la aceptación;
  `radar_only` solo se activa tras aprobación explícita. El modo `camera_fusion` se
  conserva intacto para las salas actuales y como rollback.
- **RF-148.3**: El algoritmo parte de los eventos push recibidos, no de lecturas adicionales. Cada
  episodio de presencia se evalúa con evidencia temporal: número de reportes, separación entre
  ellos, duración del episodio, transición de subida, huecos y corroboración de puerta si el modo
  la admite.
- **RF-148.4**: La presencia candidata se confirma al alcanzar el umbral configurado. La
  configuración mínima por tipo de sala incluye: reportes de confirmación, ventana de confirmación,
  duración mínima del episodio, tiempo de sostenimiento ante huecos, reportes de ausencia, ventana
  de ausencia, ventana de puerta y antigüedad máxima.
- **RF-148.5**: `ABSENT` explícito se aplica siempre y no puede quedar bloqueado por un filtro de
  ruido. La ausencia se confirma con los reportes configurados o con la combinación equivalente que
  se apruebe en diseño; la falta de reportes por sí sola **no** confirma ausencia.
- **RF-148.6**: Un sensor que deja de reportar se marca `stale`/`sin datos`, conserva el último
  estado confirmado y no simula una salida. La interfaz no pinta ocupación confirmada con datos
  vencidos.
- **RF-148.7**: La confirmación de presencia nunca se basa en `target_distance`, iluminancia ni
  LQI. `target_distance` puede mostrarse como diagnóstico.
- **RF-148.8**: El algoritmo debe soportar ocupación continua de 24 h o más sin exigir una sala
  vacía previa, sin cierres automáticos por tiempo y sin degradar una presencia sostenida.
- **RF-148.9**: Un `PRESENT` que no alcanza evidencia suficiente se audita como
  `uncorroborated`/`candidate` y no crea visita, grabación, apertura ni luz. El objetivo de
  aceptación es cero efectos falsos, aunque el sensor emita señales erróneas.
- **RF-148.10**: En `radar_only_shadow` se registran en paralelo la decisión radar y la decisión de
  referencia (cámara o puerta) para medir discrepancias, sin cambiar el comportamiento operativo.
- **RF-148.11**: El algoritmo de cámara de F88 no se elimina ni se desactiva globalmente. Sigue
  disponible por configuración y se usa como referencia/rollback.
- **RF-148.12**: La decisión final, el modo, la evidencia, el motivo de descarte y las marcas de
  frescura se exponen de forma aditiva al panel y a la auditoría.

## RF-149: Panel del almacén Zigbee

- **RF-149.1**: `/almacen` debe poder operar la sala `almacenZigbee` sin mezclarla con el almacén
  actual; la selección de sala y el título deben identificar el piloto Zigbee.
- **RF-149.2**: El panel muestra para cada sensor: transporte, valor confirmado, edad del último
  evento, estado `stale`, modo de presencia y motivo de descarte cuando aplique.
- **RF-149.3**: Se distingue visualmente presencia confirmada, presencia candidata/no corroborada y
  ausencia confirmada. No se usa el mismo indicador para las tres.
- **RF-149.4**: Se muestra la salud del buffer: pendientes, cuarentena, antigüedad y última entrega.
- **RF-149.5**: El panel permite controlar la luz Zigbee y muestra el resultado confirmado, la orden
  pendiente o el fallo, sin polling.
- **RF-149.6**: El panel no ofrece “refrescar sensores” ni ninguna acción que pueda derivar en una
  lectura Tuya para los dispositivos Zigbee.
- **RF-149.7**: Los estados de transporte, provisión y frescura se comunican con texto además de
  color y son accesibles por teclado y lector de pantalla.

## RF-150: Aceptación, despliegue gradual y rollback

- **RF-150.1**: Antes de activar producción deben pasar las pruebas unitarias, de integración y la
  regresión completa `bash api/bin/run-tests.sh` con 0 fallos.
- **RF-150.2**: La aceptación física incluye: 10 ciclos de puerta con orden y deduplicación;
  entrada, permanencia y salida real; ocupación continua prolongada; periodos de sala vacía sin
  efectos falsos; ciclos de luz con confirmación; reinicio de worker, broker y base de datos; y
  recuperación del spool.
- **RF-150.3**: La aceptación de presencia exige cero visitas, grabaciones, luces o aperturas
  provocadas por presencia no confirmada, y cero entradas reales perdidas en el guion de pruebas.
  Los falsos `PRESENT` crudos se documentan y deben quedar descartados por el algoritmo.
- **RF-150.4**: La validación debe cubrir tanto actividad como ocupación continua de al menos 24 h;
  no se exige que la sala esté vacía durante un tiempo predeterminado.
- **RF-150.5**: La migración es por dispositivo: puerta, presencia y luz. Cada una tiene criterio de
  aceptación, ventana, responsable y rollback individual.
- **RF-150.6**: El rollback desactiva solo la fuente Zigbee del dispositivo afectado, restaura la
  fuente anterior si existe y conserva auditoría, spool y topología. No borra datos.
- **RF-150.7**: Las guardias F74/F78 deben demostrar que no aparece ningún poller, temporizador,
  REST Tuya ni servicio eliminado. BLOCK 35 y las guardias F90 siguen en verde.
- **RF-150.8**: El cierre de cada fase debe informar cambios, verificación y siguiente fase, y
  actualizar los cuatro documentos SDD con los resultados reales.

## RF-151: Endurecimiento del canal local

- **RF-151.1**: El broker MQTT y la UI de Zigbee2MQTT permanecen en loopback o red de confianza,
  con autenticación y ACL aprobadas antes de exponerse fuera de ese límite.
- **RF-151.2**: Las credenciales MQTT no se pasan como argumentos de proceso ni se escriben en
  logs, mapas o spool. El ingreso las lee de entorno o fichero restringido.
- **RF-151.3**: `POST /almacen-api/motion` se restringe a loopback, worker autenticado o proxy de
  confianza; no puede aceptar movimiento arbitrario desde la LAN sin control.
- **RF-151.4**: Las herramientas de replay e inspección del spool son de solo lectura por defecto;
  el replay requiere confirmación explícita y deja auditoría.
- **RF-151.5**: Los backups de Zigbee2MQTT y del spool no se versionan y conservan permisos
  restrictivos.

# Fase 90: Integración de software Zigbee local — software, banco y dispositivos

## Contexto y alcance

Esta entrega implementa únicamente el software host-agnóstico previo a hardware; no instala,
configura ni despliega el broker, Zigbee2MQTT o hardware. La validación de modelos y la migración
física quedan para una fase posterior. Parte del antecedente
`.specs/specs/plan-control-local.md`: la PoC previa de control local Tuya no migra producción
y sus hallazgos no prueban capacidades de los equipos Zigbee nuevos.

El orden aprobado es: banco de pruebas en la oficina; tras su aceptación, los mismos equipos
se instalarán en el almacén de bebidas del hotel. La coexistencia con Tuya será temporal y la
migración será de un dispositivo cada vez, con rollback por dispositivo.

Hardware confirmado para recepción, no para capacidades aún verificadas:

| Rol previsto | Equipo |
|---|---|
| Coordinador | SONOFF Dongle-M EFR32MG24 con PoE y Ethernet |
| Puerta | SONOFF SNZB-04P |
| Presencia | SONOFF SNZB-06P |
| Relé | SONOFF ZBMINIL2 sin neutro |

## RF-133: Arquitectura local y continuidad del dominio

- **RF-133.1**: La integración prevista usa Zigbee2MQTT y Mosquitto locales, seguidos por un
  adaptador MQTT hacia el `IotSessionService` existente.
- **RF-133.2**: El adaptador conservará el modelo canónico `device → pack → room`; no creará
  una asociación paralela directa de dispositivo a habitación.
- **RF-133.3**: Los cambios de puerta y presencia entrarán como eventos push. Se conservarán
  orden por `occurred_at`, deduplicación y auditoría de eventos recibidos/aplicados/descartados.
- **RF-133.4**: No se introducirá polling continuo de Tuya ni se reactivará ningún poller
  eliminado. Tuya queda solo como coexistencia temporal del dispositivo aún no migrado.

## RF-134: Descubrimiento y banco de pruebas

- **RF-134.1**: Antes de diseñar mapeos definitivos, se descubrirán en Zigbee2MQTT las
  exposiciones, valores, disponibilidad de batería y comportamiento de cada equipo recibido.
  Ninguna capacidad no observada se da por garantizada en esta especificación.
- **RF-134.2**: El banco de oficina verificará recepción MQTT, reinicio/reconexión, eventos de
  puerta, eventos de presencia y el control previsto del relé, con evidencia fechada por equipo.
- **RF-134.3**: No se autoriza el traslado al almacén hasta aprobar los documentos actualizados
  de requisitos, diseño, contratos y tareas con los hallazgos reales del banco.

## RF-135: Migración, seguridad y rollback

- **RF-135.1**: En el almacén se migrará un único dispositivo por vez; el dispositivo Tuya
  equivalente no se retirará hasta que se acepte la recepción del sustituto.
- **RF-135.2**: Cada corte tendrá criterios de aceptación, ventana, responsable y rollback al
  dispositivo Tuya anterior sin modificar el modelo de dominio.
- **RF-135.3**: El ZBMINIL2 es trabajo eléctrico obligatorio: solo un electricista disponible y
  autorizado podrá instalarlo, con circuito desenergizado, verificación de ausencia de tensión y
  comprobación final conforme a normativa local. No se permiten pruebas, cableado ni cambios en
  tensión por personal no cualificado.

## RF-136: Consumidor MQTT local, apagado por defecto

- **RF-136.1**: Implementar un worker PHP independiente del host, configurable por variables de
  entorno para activar/desactivar, host/puerto del broker, prefijo de topic y archivo JSON de mapa.
  El default es `ZIGBEE_MQTT_ENABLED=false`; no se inicia desde `start-all.sh`, systemd ni cron en
  esta entrega. Si se habilita, un mapa ausente o sin dispositivos debe hacer fallar el arranque.
- **RF-136.2**: El transporte usa `mosquitto_sub` (cliente oficial Mosquitto, MQTT 3.1.1 o posterior)
  con argumentos sin shell. Se elige el binario ya asociado al broker planificado en vez de añadir
  un paquete PHP/Node o implementar el protocolo MQTT propio. La presencia del binario se valida
  solamente al activar el worker; no se instala en este cambio.
- **RF-136.3**: El mapa configurable relaciona topic Zigbee2MQTT con `device.external_id` y define
  explícitamente para cada entidad estándar `contact`, `occupancy` o `state` el sensor canónico y
  los valores admitidos. No habrá conversiones implícitas ni mappings específicos de SNZB. Los
  mensajes `availability` solo son telemetría de disponibilidad y nunca se convierten en ABSENT.
- **RF-136.4**: El worker resuelve el dispositivo por `external_id`, luego la habitación por el pack
  (`device → pack → room`) y entrega cada señal válida a `IotSessionService::processEvent()`. No
  escribe `iot_sessions`, `presence_events` ni otro estado de dominio directamente. Los eventos
  guardan proveedor `ZIGBEE2MQTT`, hora de recepción UTC, metadatos acotados y un identificador
  determinista por topic/mensaje/entidad/segundo de recepción para soportar reentrega QoS y
  deduplicación existente sin colapsar transiciones posteriores al mismo valor.
- **RF-136.5**: Mensajes malformados, topic/dispositivo desconocido, entidad sin mapping y valor no
  permitido se descartan con diagnóstico sin mutar estado. Una desconexión/fin del cliente MQTT se
  reintenta con backoff exponencial acotado. El worker no invoca APIs Tuya, no lee credenciales de
  Tuya y no añade temporizadores, pollers ni lógica de sondeo cloud.
- **RF-136.6**: Se provee modo de entrada simulada por stdin/dry-run y tests unitarios sin broker,
  hardware, red ni base de datos para mapping, validación, deduplicación e incremento de backoff.
  La guardia de regresión debe comprobar que el worker permanece deshabilitado por defecto y no
  contiene una ruta de acceso a Tuya.
- **RF-136.7**: Se amplía la enumeración de `presence_events.provider` para auditar la nueva fuente.
  No se añaden rutas HTTP ni se cambia la forma de contratos existentes.
- **RF-136.8**: Esta entrega no provisiona devices/packs, no decide host definitivo, autenticación,
  TLS ni ACL del broker, no instala/configura Zigbee2MQTT/Mosquitto y no habilita servicios.
  Esas decisiones y la comprobación de payloads reales siguen bloqueadas hasta recibir hardware.
- **RF-136.9**: La suscripción usará QoS 1 y client id persistente configurable para permitir cola
  MQTT durante desconexión. Es entrega al menos una vez, no exactly-once: un fallo de base de datos
  tras la recepción puede requerir reconciliación; no se afirmará garantía superior a la del broker.
- **RF-136.10**: El worker construirá el mismo grafo de dominio que el API mediante una fábrica
  compartida; no duplicará reglas ni efectos post-commit. El consumidor no incorporará cliente ni
  llamadas REST Tuya, sondeos o temporizadores. Los efectos de actuador ya existentes en
  `IotSessionService` conservan su provider configurado para dispositivos aún no migrados.

## RF-137: Paquete de despliegue reproducible y aislado

- **RF-137.1**: Se entrega `deploy/zigbee/` como proyecto Compose propio con nombre de proyecto,
  red, puertos, volúmenes y directorios de datos exclusivos. No forma parte del despliegue de la
  aplicación hotelera ni se enlaza desde sus scripts de arranque.
- **RF-137.2**: El paquete es host-agnóstico: no contiene IPs de `oficina`, rutas absolutas de
  `oficina`, nombres de usuario del host ni referencias al árbol de trabajo local. Todo lo
  dependiente del host se declara en `.env`, con `.env.example` sin secretos.
- **RF-137.3**: Las imágenes de Mosquitto y Zigbee2MQTT se fijan obligatoriamente por variables
  (`MOSQUITTO_IMAGE`, `Z2M_IMAGE`). El despliegue falla cerrado si no están definidas o si usan
  `latest`; no se inventan versiones no verificables.
- **RF-137.4**: Por defecto los puertos publicados se ligan a `127.0.0.1` (broker MQTT y UI de
  Zigbee2MQTT), sin exposición a Internet. El cambio de bind requiere edición explícita y
  revisión de firewall por el operador del host definitivo.
- **RF-137.5**: El paquete no usa `privileged`, `network_mode: host`, namespaces PID/red del
  host ni montajes de `/`, `/dev`, del socket de Docker o del home completo. Aplica
  `cap_drop: [ALL]`, solo las capabilities imprescindibles, `no-new-privileges`, límites de
  CPU/memoria/PIDs, `read_only` donde sea viable, `tmpfs` mínimos y logs acotados.
- **RF-137.6**: Zigbee2MQTT se configura para adaptador TCP (`ZIGBEE_ADAPTER_HOST`,
  `ZIGBEE_ADAPTER_PORT=6638`), `adapter: ember`, `baudrate: 115200` y `rtscts: false` como
  valores iniciales a validar en banco. `permit_join: false` es el default. No se asumen
  modelos, entidades ni topics SNZB.
- **RF-137.7**: Los contenedores corren con `user:` no-root configurable
  (`MOSQUITTO_UID/GID`, `Z2M_UID/GID`), valores numéricos distintos de `0`. Los bind mounts de
  datos y el fichero de contraseñas pertenecen a esos UID/GID; los valores `1883`/`1000` son
  iniciales y deben confirmarse con las imágenes fijadas en el host real.

## RF-138: Preflight de solo lectura y despliegue idempotente

- **RF-138.1**: `preflight.sh` es estrictamente de solo lectura: comprueba Docker y Docker
  Compose, espacio libre mínimo, puertos libres, alcanzabilidad TCP del dongle y ausencia de
  otro proyecto Compose con el mismo nombre. No instala, reinicia, crea contenedores ni modifica
  el sistema; falla cerrado con diagnóstico claro.
- **RF-138.2**: `deploy.sh` valida `.env`, plantillas, UID/GID numéricos no-root y preflight
  antes de actuar. Como root crea/ajusta solo los directorios de datos del proyecto con modo
  `0700` y propietario configurado, y deja `passwd` en `0400`; sin root exige que esos
  propietarios ya sean correctos y aborta con instrucciones, sin elevar privilegios ni hacer
  `chown` silencioso. No sobrescribe secretos ni configuración existente, no imprime secretos y
  levanta únicamente su proyecto Compose.
- **RF-138.3**: Los secretos (credenciales MQTT, `secret.yaml`, `database.db` y backups) se
  provisionan fuera de Git. El repositorio solo contiene plantillas con placeholders inválidos
  evidentes y documentados.
- **RF-138.4**: Un fallo de validación, preflight o provisión deja el host sin contenedores
  nuevos del proyecto y sin cambios en servicios existentes.

## RF-139: Verificación, backup, restore y rollback

- **RF-139.1**: `verify.sh` comprueba estado y salud de los contenedores del proyecto, que los
  listeners estén ligados a loopback por defecto, una prueba MQTT controlada con el topic de
  verificación y que los logs recientes no contengan secretos. No modifica servicios del sistema.
- **RF-139.2**: `backup.sh` genera un `tar.gz` con configuración y datos de Zigbee2MQTT
  (incluyendo `database.db`, `configuration.yaml`, `secret.yaml` y `coordinator_backup.json`
  cuando exista) y su `sha256`, sin imprimir contenido. Los backups son locales, restrictivos y
  quedan fuera de Git.
- **RF-139.3**: `restore.sh` exige confirmación explícita, verifica el archivo y restaura en un
  destino nuevo; no sobrescribe datos vivos. Advierte de que, antes de promover, el
  administrador debe ajustar manualmente los propietarios de `data/` a los UID/GID configurados
  (no ejecuta `chown`). La promoción a producción es un paso manual del operador tras parar el
  proyecto.
- **RF-139.4**: `rollback.sh` ejecuta únicamente el `down` del proyecto Compose y conserva
  volúmenes y datos. La eliminación de datos nunca es la acción por defecto.

## RF-140: No interferencia con el host de banco

- **RF-140.1**: El paquete no modifica red, Docker preexistente, firewall, systemd, servicios del
  sistema, escritorio ni agentes de cámara. No se añaden unidades, cron ni wiring en
  `start-all.sh`/`stop-all.sh`.
- **RF-140.2**: `oficina` se considera banco de pruebas y ordenador de trabajo: no se ejecuta el
  despliegue ni se toca su Docker, red o servicios como parte de esta entrega.
- **RF-140.3**: La verificación de no interferencia se realiza con tests estáticos: no se
  requieren Docker, red, broker ni hardware para aprobar la entrega.

## RF-141: Pruebas y entrega pre-host

- **RF-141.1**: Se añade `api/tests/Unit/ZigbeeDeployPackageTest.php` auto-descubierto con
  comprobaciones de archivos, prohibiciones de seguridad, binds loopback, `permit_join: false`,
  imágenes sin `latest`, ausencia de secretos/IPs/rutas de `oficina`, `set -eu` en scripts y
  ausencia de wiring en arranque/systemd.
- **RF-141.2**: Se añade BLOCK 63 al runner con marcadores F90 y guardias de no interferencia,
  sin Docker, red ni hardware.
- **RF-141.3**: La validación incluye `bash -n` de todos los scripts, parseo YAML con Python y
  `shellcheck` cuando esté disponible. El README declara requisitos, provisión de secretos,
  banco, traslado al host definitivo, backup/restore de la red Zigbee y rollback.
- **RF-141.4**: La entrega no afirma haber desplegado ni validado hardware; deja explícito qué
  falta cuando exista el host definitivo.

## RF-142: Inventario de los tres dispositivos validados en banco (2026-10-26)

- **RF-142.1**: Se documentan como emparejados y operativos en el banco `oficina`:
  `puerta-oficina` (SONOFF SNZB-04P, EndDevice, IEEE `0xc09b9efffef431fb`),
  `presencia-oficina` (Tuya ZY-M100-S_2, Router, IEEE `0xa4c138b2a3c49dbe`) y
  `luz-oficina` (SONOFF ZBMINIL2, EndDevice, IEEE `0xf044d3fffecd9e8e`).
- **RF-142.2**: Las capacidades documentadas deben ser observadas en Zigbee2MQTT; no se
  presuponen funciones por el nombre comercial ni por el manual del fabricante.
- **RF-142.3**: El SNZB-04P queda validado en banco para `contact` (cerrado/abierto), `tamper`,
  batería y persistencia tras reinicio. Su alcance/ubicación real sigue pendiente.
- **RF-142.4**: El ZY-M100-S_2 queda emparejado y publica `presence`, `illuminance` y parámetros
  de radar. Su retorno a `false`, falsos positivos, latencia, fiabilidad de `target_distance` y
  volumen de mensajes quedan pendientes de caracterización.
- **RF-142.5**: El ZBMINIL2 queda validado con lámpara en 3 ciclos ON/OFF, con confirmación de
  estado por MQTT y respuesta física. No es router Zigbee; `S1`/`S2` quedan sin conectar en la
  prueba. Botón físico, interruptor externo y comportamiento tras corte siguen pendientes.
- **RF-142.6**: La documentación de banco no contiene contraseñas, claves de red ni contenido de
  `.env`; los backups con secretos permanecen fuera de Git.

# Fase 1: Robustez firmware ESP32 QR Reader

## RF-1: Watchdog Timer
- **RF-1.1**: El ESP32 debe configurar un watchdog hardware (`esp_task_wdt_init`) con timeout de 60 segundos. (Nota de implementación: en Arduino-ESP32 core 3.x / IDF 5.x la llamada usa `esp_task_wdt_config_t{timeout_ms=60000, idle_core_mask=0, trigger_panic=true}`; en core 2.x legado `esp_task_wdt_init(60, true)`.)
- **RF-1.2**: El `loop()` principal debe resetear el watchdog (`esp_task_wdt_reset`) en cada iteración.
- **RF-1.3**: Si el código se bloquea >60s (delay infinito, deadlock, crash lógico), el watchdog debe forzar un reinicio automático del ESP32.

## RF-2: Eliminar delays bloqueantes del loop()
- **RF-2.1**: El `delay(1)` al final del loop (L639) se elimina → reemplazar por `yield()` o `vTaskDelay(1)`.
- **RF-2.2**: El `delay(1000)` en la ruta `hasPending && !ensureWiFi()` (L464) se reemplaza por una máquina de estados no bloqueante basada en `millis()`.
- **RF-2.3**: El `delay(3000)` en `relayPulse()` (L143) se reemplaza por un timer no bloqueante: `relayOn()` inmediato, `relayOff()` programado a `millis() + OPEN_DURATION_MS`.
- **RF-2.4**: El `delay(4500)` en `wifiConnectedFeedback()` (L102) se reemplaza por un timer no bloqueante: LED ON inmediato, LED OFF programado a `millis() + LED_ON_MS`.
- **RF-2.5**: Los `delay(500)` en `connectWithNvs()` (L181) y `delay(500)` en `ensureWiFi()` (L239) se mantienen en `setup()` (fuera del loop, no críticos).

## RF-3: Prevenir fragmentación de heap en construcción de JSON
- **RF-3.1**: Cada `String` usado para construir cuerpos JSON debe llamar a `.reserve(N)` antes de las concatenaciones, con N ≥ tamaño máximo esperado del cuerpo.
- **RF-3.2**: El `String body` en el POST de validación QR (L483) debe reservar 600 bytes.
- **RF-3.3**: El `String body` en `sendIdentify()` (L251) debe reservar 200 bytes.
- **RF-3.4**: El `String` del heartbeat batch (L534) debe reservar 250 bytes.
- **RF-3.5**: El `String` de command-result (L588-594) debe reservar 350 bytes.

## RF-4: Auto-reinicio si WiFi caído > 2 minutos
- **RF-4.1**: El ESP32 debe llevar un contador de tiempo sin WiFi (`wifiDownSince`).
- **RF-4.2**: En cada iteración del loop, si WiFi está desconectado y `wifiDownSince == 0`, registrar `millis()` actual.
- **RF-4.3**: Si WiFi sigue desconectado y han pasado >120 segundos desde `wifiDownSince`, ejecutar `ESP.restart()`.
- **RF-4.4**: Si WiFi se reconecta, reiniciar `wifiDownSince = 0`.

## RF-5: Regresión — mantener funcionalidad existente
- **RF-5.1**: El flujo de validación QR (POST /api/v1/qr/validate) debe seguir funcionando exactamente igual.
- **RF-5.2**: El relay debe activarse durante `OPEN_DURATION_MS` (3s) al recibir HTTP 200.
- **RF-5.3**: El heartbeat cada 30s debe seguir funcionando.
- **RF-5.4**: El botón identify (GPIO4) debe seguir funcionando.
- **RF-5.5**: El comando F33 (check SCANNER/LOCK) debe seguir funcionando.
- **RF-5.6**: La conexión WiFi vía NVS + WiFiManager debe seguir funcionando.
- **RF-5.7**: El LED de feedback (GPIO2) debe encenderse `LED_ON_MS` (4500ms) al conectar WiFi por primera vez.

## RF-6: Diagnóstico — log de heap
- **RF-6.1**: En cada heartbeat (cada 30s), incluir `ESP.getFreeHeap()` en el log Serial.
- **RF-6.2**: Si el heap libre baja de 20KB, loguear un warning.

---

# Fase 35: Detección de anomalías en el flujo de sensores

## Contexto

El sistema Cerraduras gobierna el ciclo de vida de una estancia hotelera mediante 4 máquinas de estado acopladas: **Stay** (RESERVED → OCCUPIED → EXITED → CLOSED), **Room** (FREE → RESERVED → OCCUPIED → FREE), **IoT Session** (door_state × presence_state), y **QR Credential** (issued → consumed → expired).

El flujo correcto de entrada y salida está gobernado por dos tipos de sensores físicos:
- **PROXIMITY** (contacto magnético en la puerta): valores `OPEN` / `CLOSED`
- **PRESENCE** (radar mmWave en la habitación): valores `PRESENT` / `ABSENT`

Una **anomalía** es cualquier secuencia de eventos de sensores que viola el flujo físico esperado dado el estado actual del sistema. No son bugs del software, sino señales de que algo inesperado está ocurriendo en el mundo físico (fallo de sensor, intrusión, fraude, olvido).

## Catálogo de anomalías (A1–A8)

### A1 — Presencia detectada sin apertura de puerta previa
- **RF-35.A1.1**: El sistema debe detectar cuando `presence_state` transita a `PRESENT` sin que exista un evento `PROXIMITY=OPEN` en la sesión IoT actual.
- **RF-35.A1.2**: La ventana de búsqueda hacia atrás para el evento de apertura debe ser desde `first_entry_at` del stay activo (si existe) o desde la última transición a `FREE` de la room.
- **RF-35.A1.3**: Severidad: **ALTA**.

### A2 — Presencia detectada en habitación sin stay activo
- **RF-35.A2.1**: El sistema debe detectar cuando `presence_state = PRESENT` y la room **no** tiene un stay en estado `OCCUPIED` ni `EXITED` (room efectivamente `FREE`).
- **RF-35.A2.2**: Esta anomalía cubre tanto la presencia inicial sin stay como la persistencia de presencia tras un checkout.
- **RF-35.A2.3**: Severidad: **ALTA**.

### A3 — Apertura de puerta sin QR validado y sin stay activo
- **RF-35.A3.1**: El sistema debe detectar cuando `door_state` transita a `OPEN` en una room cuyo stay más reciente no es `OCCUPIED` ni tiene un QR validado en los últimos N segundos (N = 30s por defecto, configurable).
- **RF-35.A3.2**: Quedan excluidas las aperturas por comando de administración (`LOCK_OPEN` vía dashboard).
- **RF-35.A3.3**: Severidad: **CRÍTICA**.

### A4 — Presencia persistente sin actividad de puerta durante tiempo prolongado
- **RF-35.A4.1**: El sistema debe detectar cuando `presence_state = PRESENT` de forma ininterrumpida durante más de `duracion_minutos + umbral_horas` (umbral por defecto: 2h) sin ningún evento `PROXIMITY` (ni OPEN ni CLOSED) en ese intervalo.
- **RF-35.A4.2**: Debe distinguirse del overstay normal (que también implica exceso de tiempo pero con actividad de puerta normal).
- **RF-35.A4.3**: Severidad: **ALTA** (posible huésped incapacitado o sensor atascado).

### A5 — Salida detectada (stay → EXITED) sin apertura de puerta de salida reciente
- **RF-35.A5.1**: El sistema debe detectar cuando la regla de salida dispara (`stay.status → EXITED`) pero el último `PROXIMITY=OPEN` ocurrió hace más de 2 horas (o nunca ocurrió tras el `first_entry_at`).
- **RF-35.A5.2**: Indica que el sensor de puerta falló en detectar la apertura de salida, o que la regla de salida se disparó incorrectamente por un falso ABSENT del radar.
- **RF-35.A5.3**: Severidad: **MEDIA**.

### A6 — Presencia detectada tras salida (re-entrada no autorizada)
- **RF-35.A6.1**: El sistema debe detectar cuando, tras un `EXITED` confirmado, se recibe un evento `PRESENCE=PRESENT` sin que exista un QR validado que justifique una nueva entrada.
- **RF-35.A6.2**: El periodo de vigilancia post-exit debe ser al menos hasta que la room sea asignada a un nuevo stay (o indefinidamente si la room queda FREE).
- **RF-35.A6.3**: Severidad: **ALTA**.

### A7 — Puerta abierta con ausencia prolongada (habitación desatendida)
- **RF-35.A7.1**: El sistema debe detectar cuando `door_state = OPEN` y `presence_state = ABSENT` de forma simultánea durante más de `max_open_absent_seconds` (por defecto: 120s).
- **RF-35.A7.2**: No debe activarse durante la salida normal (donde OPEN+ABSENT es transitorio hasta que la puerta se cierra).
- **RF-35.A7.3**: Severidad: **MEDIA**.

### A8 — Flapping de sensor (oscilación rápida de estado)
- **RF-35.A8.1**: El sistema debe detectar cuando un mismo sensor (PROXIMITY o PRESENCE) cambia de estado más de `flapping_threshold` veces dentro de una ventana de `flapping_window_seconds`.
- **RF-35.A8.2**: Umbrales por defecto: 5 transiciones en 30 segundos.
- **RF-35.A8.3**: Severidad: **BAJA** (hardware defectuoso, no evento de negocio).

## Requisitos funcionales del sistema de anomalías

### RF-35.1: Catálogo de anomalías
- **RF-35.1.1**: El sistema debe reconocer los 8 tipos de anomalía (A1–A8) definidos en el catálogo.
- **RF-35.1.2**: Cada tipo de anomalía tiene un código único, nombre, severidad, y descripción.
- **RF-35.1.3**: La severidad sigue la escala: `LOW`, `MEDIUM`, `HIGH`, `CRITICAL`.

### RF-35.2: Detección en tiempo real
- **RF-35.2.1**: La detección de anomalías debe ejecutarse como paso adicional en el pipeline de procesamiento de eventos de sensor (`IotSessionService::processEvent()`), después de actualizar el estado IoT y antes de evaluar la regla de salida.
- **RF-35.2.2**: Las anomalías A4 (presencia sin actividad de puerta), A7 (puerta abierta sin presencia) y A8 (flapping) requieren evaluación periódica además de por evento, ya que dependen de ventanas temporales.
- **RF-35.2.3**: Las anomalías deben detectarse en ambos modos: producción (Tuya/Pulsar) y simulación (`/sim/*`).

### RF-35.3: Estado y ciclo de vida
- **RF-35.3.1**: Cada anomalía detectada debe persistirse con estado: `OPEN`, `ACKNOWLEDGED`, `DISMISSED`.
- **RF-35.3.2**: Una anomalía `OPEN` no debe volver a generarse para la misma room y mismo tipo mientras la anterior no haya sido reconocida (deduplicación por room + tipo + estado OPEN).
- **RF-35.3.3**: Una anomalía `OPEN` debe transitar automáticamente a `DISMISSED` si la condición que la originó deja de cumplirse (ej. A7: se cierra la puerta).

### RF-35.4: Exposición en API
- **RF-35.4.1**: El endpoint `GET /api/v1/rooms/{id}/live` debe incluir las anomalías activas (`OPEN`) para esa room.
- **RF-35.4.2**: Debe existir un endpoint `GET /api/v1/anomalies` con filtros por room, severidad, tipo y estado.
- **RF-35.4.3**: Debe existir un endpoint `POST /api/v1/anomalies/{id}/acknowledge` para marcar una anomalía como revisada.

### RF-35.5: Trazabilidad y auditoría
- **RF-35.5.1**: Cada anomalía debe registrar `detected_at`, `room_id`, `stay_id` (si aplica), `anomaly_type`, y los `context_data` (snapshot del estado IoT en el momento de detección).
- **RF-35.5.2**: Los cambios de estado (`ACKNOWLEDGED`, `DISMISSED`) deben auditarse con `acted_by`.
- **RF-35.5.3**: Las anomalías no bloquean el flujo normal de negocio (QR, exit, lock). Son puramente informativas y de auditoría.

### RF-35.6: Dashboard
- **RF-35.6.1**: El panel debe mostrar un indicador visual de anomalías activas por room (badge/icono en la vista de rooms).
- **RF-35.6.2**: El panel debe tener una vista de lista de anomalías con filtros y capacidad de acknowledge.
- **RF-35.6.3**: Las anomalías de severidad `HIGH` o `CRITICAL` deben destacarse visualmente (color rojo/naranja) respecto a `MEDIUM` (amarillo) y `LOW` (gris).

---

# Fase 36: Monitoreo de batería del sensor de puerta MC400D

## Contexto

El sensor magnético de puerta MC400D (PROXIMITY) es el único dispositivo del sistema que funciona con pilas. La API de Tuya reporta el nivel de batería a través de los siguientes Data Points (DPs):

| DP Code | Descripción |
|----------|-------------|
| `battery_percentage` | Porcentaje de batería (0-100) |
| `battery_state` | Estado cualitativo (low/medium/high) |
| `battery_value` | Voltaje mV de la batería |

Estos DPs llegan en cada push webhook de Tuya (junto con `doorcontact_state` en cada evento de apertura/cierre) y también son consultables vía la API de Tuya `/v1.0/iot-03/devices/{id}/status`.

Actualmente el sistema recibe estos DPs pero los descarta sin persistirlos (clasificados como `INFO_DPS` en `TuyaSensorIngress`).

## Requisitos funcionales

### RF-36.1: Persistencia de batería desde push webhook
- **RF-36.1.1**: Cuando el webhook de Tuya notifica un evento del sensor MC400D que incluya el DP `battery_percentage`, el sistema debe persistir su valor en el campo `battery_pct` del dispositivo correspondiente en la tabla `devices`.
- **RF-36.1.2**: La persistencia debe ocurrir incluso si el resto de DPs del push son solo informativos (sin cambios en `doorcontact_state`).
- **RF-36.1.3**: El valor debe redondearse a entero (0-100).

### RF-36.2: Consulta de batería bajo demanda
- **RF-36.2.1**: Debe existir un endpoint que, dado un `device_id`, consulte la API de Tuya (`GET /v1.0/iot-03/devices/{id}/status`) y devuelva el valor actual de `battery_percentage`.
- **RF-36.2.2**: El valor consultado debe persistirse en `devices.battery_pct` tras cada consulta exitosa.
- **RF-36.2.3**: El endpoint debe funcionar tanto para dispositivos PROXIMITY como PRESENCE (si aplicara en el futuro).

### RF-36.3: Exposición de batería en API de dashboard
- **RF-36.3.1**: El endpoint `GET /dashboard-api/device-status?room_id=N` debe incluir el campo `battery_pct` para cada dispositivo.
- **RF-36.3.2**: El endpoint `GET /dashboard-api/pack-detail?pack_id=N` debe incluir el campo `battery_pct` para cada dispositivo.
- **RF-36.3.3**: El endpoint `GET /api/v1/rooms/{id}/live` debe incluir un campo `battery` con `{device_id, kind, label, pct, state}` para el dispositivo PROXIMITY de la habitación.

### RF-36.4: Umbrales de batería
- **RF-36.4.1**: El sistema debe clasificar el nivel de batería en 4 estados:
  - `"normal"`: `battery_pct > 20`
  - `"low"`: `10 < battery_pct <= 20`
  - `"critical"`: `battery_pct <= 10`
  - `"unknown"`: `battery_pct` es null
- **RF-36.4.2**: Esta clasificación debe aplicarse en todos los endpoints que exponen batería.

### RF-36.5: Panel de control
- **RF-36.5.1**: El CRM Panel debe mostrar, en el modal de detalle de habitación, el nivel de batería del sensor PROXIMITY (si existe en el pack).
- **RF-36.5.2**: El CRM Panel debe ofrecer un botón "Refrescar batería" que llame al endpoint on-demand y actualice el valor mostrado.
- **RF-36.5.3**: El dashboard de habitación (`dashboard.html`) debe mostrar el nivel de batería en el panel de dispositivos o sensores.

---

# Fase 37: Vista de anomalías con filtro de estado

## Contexto

F35 implementó la detección y listado de anomalías, pero la vista del panel solo mostraba anomalías `OPEN`. Al pulsar "Reconocer", la anomalía pasaba a `ACKNOWLEDGED` y desaparecía de la vista sin que el usuario pudiera consultarla después. Además, el worker `anomaly-scanner.php` solo auto-resolvía anomalías `OPEN`, dejando las `ACKNOWLEDGED` en un limbo perpetuo.

## Requisitos funcionales

### RF-37.1: Filtro de estado en el panel
- **RF-37.1.1**: El panel de anomalías debe incluir un filtro desplegable de estado con opciones: Pendientes (OPEN), Reconocidas (ACKNOWLEDGED), Histórico (DISMISSED), Todas (ALL).
- **RF-37.1.2**: El filtro por defecto debe ser OPEN (Pendientes), preservando el comportamiento actual.
- **RF-37.1.3**: Los demás filtros (habitación, tipo, severidad) deben combinarse con el filtro de estado.

### RF-37.2: Visualización adaptativa por estado
- **RF-37.2.1**: Cada fila de la tabla debe mostrar una columna "Estado" con badge de color (rojo=OPEN, naranja=ACKNOWLEDGED, verde=DISMISSED).
- **RF-37.2.2**: Solo las anomalías OPEN deben mostrar el botón "✓ Reconocer". Las ACKNOWLEDGED y DISMISSED deben mostrar quién actuó y cuándo.
- **RF-37.2.3**: El encabezado de la sección debe reflejar el filtro activo ("Anomalías — Pendientes", "Anomalías — Histórico", etc.).
- **RF-37.2.4**: El mensaje de lista vacía debe ser contextual ("Sin anomalías pendientes", "Sin anomalías reconocidas", etc.).

### RF-37.3: Auto-resolución de anomalías ACKNOWLEDGED
- **RF-37.3.1**: El worker `anomaly-scanner.php` debe evaluar tanto anomalías OPEN como ACKNOWLEDGED para auto-dismiss.
- **RF-37.3.2**: Cuando la condición desaparezca, una anomalía ACKNOWLEDGED debe transitar automáticamente a DISMISSED (igual que OPEN).

### RF-37.4: API — filtro "todas"
- **RF-37.4.1**: El endpoint `GET /api/v1/anomalies` debe soportar `status=ALL` para devolver anomalías de todos los estados.
- **RF-37.4.2**: Si no se especifica `status`, el comportamiento por defecto sigue siendo `OPEN` (retrocompatibilidad).

---
# Fase 38: Workers — Trabajadores del hotel con QR maestro

## Contexto

Actualmente el sistema solo gestiona QRs de huésped vinculados a estancias (`stays`). Los trabajadores del hotel (limpieza, mantenimiento, recepción, etc.) necesitan acceder a las habitaciones con un QR maestro permanente, sin estar sujetos a las reglas de estancia (cooldown, stay activo, time slots).

Cada trabajador tiene un QR fijo que actúa como llave universal. El sistema debe registrar cada entrada y salida, mostrar ocupación en tiempo real, y ofrecer métricas y alertas desde el panel CRM.

## RF-W1: CRUD de trabajadores

- **RF-W1.1**: El sistema debe permitir crear trabajadores con: nombre, rol, notas. El QR maestro se genera automáticamente al crear.
- **RF-W1.2**: El token QR se devuelve **una sola vez** en la respuesta de creación (mismo patrón que guest QR). Solo se persiste el hash SHA-256.
- **RF-W1.3**: El sistema debe permitir listar, ver detalle, editar y desactivar (soft delete) trabajadores.
- **RF-W1.4**: Al desactivar un trabajador (`active=false`), su QR debe quedar revocado inmediatamente.

## RF-W2: CRUD de roles de trabajador

- **RF-W2.1**: El sistema debe permitir crear, listar, editar y eliminar roles de trabajador.
- **RF-W2.2**: Cada rol define a qué `room_types` tiene acceso el trabajador (tabla pivote `worker_role_room_types`).
- **RF-W2.3**: No se puede eliminar un rol que tenga trabajadores asignados.

## RF-W3: Validación de QR maestro

- **RF-W3.1**: Endpoint `POST /api/v1/workers/qr/validate` que acepta `{token, room_id, device_id}`.
- **RF-W3.2**: El QR maestro **no** está sujeto a: cooldown de habitación, presencia de stay activo, time slots, ni límite de usos.
- **RF-W3.3**: El QR maestro **sí** verifica: firma HMAC, worker existe + activo, rol permite el room_type de la habitación.
- **RF-W3.4**: La validación exitosa abre la puerta y crea una `worker_session` (entrada).
- **RF-W3.5**: Si el worker ya tiene una sesión activa (no cerrada) en la misma habitación, se rechaza (no puede entrar dos veces sin haber salido).

## RF-W4: QR token del trabajador

- **RF-W4.1**: El token usa el mismo formato JWT que el guest QR, con discriminador `sub: "worker"` y claims: `wid` (worker_id), `jti`, `iat`, `exp`.
- **RF-W4.2**: La expiración del token es de ~10 años (QR fijo, no temporal).
- **RF-W4.3**: El endpoint `POST /api/v1/workers/{id}/qr` regenera el QR (revoca el anterior) y devuelve el nuevo token una sola vez.
- **RF-W4.4**: Al regenerar, se actualiza `workers.qr_jti` y `workers.qr_token_hash`. El token anterior deja de ser válido.

## RF-W5: Sesiones de trabajador (worker_sessions)

- **RF-W5.1**: Cada entrada de un trabajador a una habitación crea una `worker_session` con `entered_at`.
- **RF-W5.2**: La salida se detecta por sensores (no por QR). Cuando se detecta salida, se establece `exited_at` y `exit_kind` (EXIT_RULE o DOOR_EVENT).
- **RF-W5.3**: El sistema debe permitir consultar el histórico de sesiones de un trabajador y de una habitación.

## RF-W6: Regla de salida con trabajadores

- **RF-W6.1**: Escenario A — salida total (door CLOSED + absence sostenida): se cierran todas las `worker_sessions` activas en la habitación (`exit_kind=EXIT_RULE`), y luego se procesa el stay del huésped con el comportamiento actual.
- **RF-W6.2**: Escenario B — solo sale el worker (door CLOSED + presence PRESENT): al detectarse el cierre de puerta, si hay `worker_sessions` activas y presencia sigue detectada, se cierra la sesión más reciente del worker (`exit_kind=DOOR_EVENT`). El huésped se asume que permanece dentro.
- **RF-W6.3**: Se escribe un `access_event` con kind `WORKER_EXIT` por cada worker_session cerrada.

## RF-W7: Ocupación en tiempo real

- **RF-W7.1**: Endpoint `GET /api/v1/rooms/{id}/occupants` devuelve quién está dentro ahora: guests (stay activo) + workers (worker_sessions sin exited_at).
- **RF-W7.2**: Endpoint `GET /api/v1/workers/inside` devuelve todos los workers actualmente dentro de alguna habitación.

## RF-W8: Panel CRM — trabajadores y roles

- **RF-W8.1**: Vista de listado de trabajadores con filtro por rol y estado (activo/inactivo).
- **RF-W8.2**: Formulario de creación/edición con generación de QR (mostrado una sola vez).
- **RF-W8.3**: Vista de gestión de roles con asignación de room_types.
- **RF-W8.4**: Vista de detalle de trabajador con: historial de sesiones (habitación, entrada, salida, duración), contador de habitaciones visitadas hoy, ubicación actual, último acceso, tiempo medio por tipo de habitación.
- **RF-W8.5**: Vista de detalle de habitación enriquecida con: trabajadores que han entrado hoy, tiempo acumulado de servicio, último servicio.

## RF-W9: Alertas de trabajadores

- **RF-W9.1**: Alerta por tiempo excesivo: si un worker lleva más de X minutos (configurable, default 120) en una habitación, se genera una alerta visible en el panel.
- **RF-W9.2**: Alerta por hora extraña: si un worker entra a una habitación fuera del horario laboral configurable (default: 22:00–07:00), se genera una alerta.
- **RF-W9.3**: Las alertas deben ser visibles en el panel y registrarse en el sistema (audit_log o tabla específica).

---

# Fase 39: Identificación de fábrica integrada en ESP32 productivo

## Contexto

La identificación de fábrica se incorpora al sketch productivo existente
`docs/esp32-qr-reader/scanner-relay-prod.ino`; no existe ni se distribuirá un
firmware/sketch aislado para fábrica. Tras obtener WiFi mediante el flujo actual
(NVS + WiFiManager), la placa se anuncia automáticamente al backend para poder
ser identificada antes o después del montaje, sin asociarse automáticamente a
una habitación o pack.

El anuncio es trabajo auxiliar en segundo plano: mientras el backend responda
`PENDING`, se reintenta periódicamente y nunca bloquea QR, USB Host, relé,
GPIO4, watchdog, heartbeats ni command queue. `CLAIMED` detiene los anuncios
solo durante el arranque actual. El backend, no NVS ni el firmware, conserva el
estado autoritativo tras reflasheos, reinicios o borrados de NVS.

## RF-39.1: Identificador físico estable

- **RF-39.1.1**: El sketch productivo debe obtener `chip_id` exclusivamente de `ESP.getEfuseMac()`.
- **RF-39.1.2**: El `chip_id` debe serializarse en formato hexadecimal determinista, lowercase, sin separadores, y ser igual en cada arranque de la misma placa.
- **RF-39.1.3**: SSID, IP, MAC de interfaz WiFi y valores aleatorios no pueden ser la identidad principal.

## RF-39.2: Activación automática integrada

- **RF-39.2.1**: Se reutiliza el provisioning WiFi existente del sketch productivo (credenciales NVS + WiFiManager/AP cuando corresponda); F39 no introduce un modo WiFi ni AP de fábrica separado.
- **RF-39.2.2**: Cuando WiFi esté conectado, el sketch debe programar automáticamente el primer anuncio sin requerir GPIO4, un QR, una habitación o intervención del operador.
- **RF-39.2.3**: El anuncio debe ejecutarse como una máquina de estados temporizada y no bloqueante; conexiones, timeouts y reintentos no pueden usar esperas que impidan el loop operativo.

## RF-39.3: Anuncio idempotente y ciclo `PENDING`

- **RF-39.3.1**: El sketch debe enviar `chip_id` a `POST /api/v1/factory-devices/announce` y tratar cada envío como parte de una única alta lógica idempotente por `chip_id`.
- **RF-39.3.2**: El primer anuncio crea o mantiene un registro `PENDING`; timeout, pérdida de red, reinicio o reintento no crean duplicados.
- **RF-39.3.3**: Mientras una respuesta válida del backend indique `PENDING`, el sketch debe seguir programando anuncios periódicos durante ese arranque.
- **RF-39.3.4**: Los fallos transportables o respuestas no concluyentes deben registrar diagnóstico y reintentarse con intervalo acotado, sin alterar el flujo operativo.
- **RF-39.3.5**: El backend debe registrar como mínimo `chip_id`, `first_announced_at`, `last_announced_at` y `status`; anuncios repetidos preservan los datos de claim.

## RF-39.4: `CLAIMED`, fuente autoritativa y claim manual

- **RF-39.4.1**: Una respuesta válida `CLAIMED` debe detener los anuncios de F39 únicamente hasta que termine el arranque actual, sin detener ninguna capacidad productiva.
- **RF-39.4.2**: El sketch no debe persistir `CLAIMED` como verdad de negocio ni usar NVS para omitir el anuncio de futuros arranques.
- **RF-39.4.3**: Tras reflashear, borrar NVS o reiniciar, la placa debe volver a anunciar su mismo `chip_id`; el backend devuelve el estado persistente y sigue siendo la fuente autoritativa.
- **RF-39.4.4**: El panel CRM debe listar registros `PENDING` por `chip_id` y permitir un claim manual y explícito.
- **RF-39.4.5**: El claim cambia atómicamente `PENDING → CLAIMED`, registra actor y fecha, y crea o vincula un `devices.kind=RPI` con `external_id=chip_id`, sin pack ni habitación.
- **RF-39.4.6**: Un anuncio posterior nunca rebaja `CLAIMED`; repetir el claim devuelve el estado existente sin modificar `claimed_at` ni `claimed_by`.

## RF-39.5: No regresión del sketch productivo

- **RF-39.5.1**: F39 no debe bloquear, desactivar ni cambiar el flujo de QR ni los callbacks USB.
- **RF-39.5.2**: F39 no debe bloquear, desactivar ni cambiar relé, GPIO4/identify, watchdog, heartbeats o command queue.
- **RF-39.5.3**: F39 no debe requerir, asignar ni inferir una habitación o pack desde el anuncio; el claim tampoco asigna pack ni habitación.
- **RF-39.5.4**: El estado de fábrica es observacional y de inventario; no condiciona validación QR, apertura, sensores, sesiones, estancias ni comandos operativos.

## RF-39.6: Persistencia, seguridad y trazabilidad

- **RF-39.6.1**: `PENDING` y `CLAIMED` persisten exclusivamente en backend y sobreviven reinicios de servicio, reflasheos y NVS wipes de la placa.
- **RF-39.6.2**: El registro conserva `chip_id`, `status`, `first_announced_at`, `last_announced_at`, `claimed_at`, `claimed_by` y el `device_id` RPI creado/vinculado por claim.
- **RF-39.6.3**: El anuncio y claim reutilizan autenticación/autorización API existentes, sin incorporar secretos nuevos al sketch ni a estos documentos.
- **RF-39.6.4**: El claim manual queda auditado con `chip_id`, estado anterior/posterior, actor y timestamp.

---

# Fase 40: Credenciales individuales de dispositivos ESP32

## RF-40.1: Enrollment seguro

- **RF-40.1.1**: Cada ESP32 genera una `factory_key` aleatoria una sola vez y la conserva en un namespace NVS separado del namespace de WiFi.
- **RF-40.1.2**: `POST /api/v1/factory-devices/announce` requiere HTTPS y recibe `chip_id` + `factory_key`; no usa una API key compartida.
- **RF-40.1.3**: El backend solo almacena el hash de `factory_key`; nunca persiste ni devuelve la clave plana.
- **RF-40.1.4**: El anuncio es idempotente por `chip_id` y no modifica datos de claim existentes.

## RF-40.2: Claim directo administrativo

- **RF-40.2.1**: El claim requiere únicamente autorización administrativa/sesión y el id del registro; acepta `label` y `pack_id` opcionales.
- **RF-40.2.2**: Usa el `enrollment_key_hash` almacenado por el anuncio; el cliente nunca envía ni recibe `factory_key`.
- **RF-40.2.3**: En una transacción se crea o reutiliza un `api_client` individual y se vincula `devices.api_client_id`; cada cliente solo puede vincularse a un device.
- **RF-40.2.4**: El claim es idempotente; un registro sin hash o un binding incompatible se rechaza con conflicto.
- **RF-40.2.5**: La respuesta y el panel nunca muestran `factory_key` después del claim.

## RF-40.3: Operación y compatibilidad

- **RF-40.3.1**: El firmware usa la clave individual en anuncio y llamadas operativas, sin modificar QR, USB, relé, GPIO4, watchdog, heartbeat ni command queue.
- **RF-40.3.2**: Las rutas que conocen el dispositivo devuelven `device_mismatch` cuando el binding no coincide; clientes legacy sin binding siguen funcionando.
- **RF-40.3.3**: `clearNvsIfNewFirmware()` no borra el namespace de credenciales.
- **RF-40.3.4**: La credencial individual se conserva en NVS para anuncio y operación, pero nunca se muestra por Serial ni WiFiManager; `chip_id` permanece visible.
- **RF-40.3.5**: TLS directo se determina por el runtime; `X-Forwarded-Proto` solo es válido desde `TRUSTED_PROXY_IPS` explícitamente configurados.
- **RF-40.3.6**: El namespace NVS de credenciales no se borra al cambiar firmware; el portal solo se reabre mediante reset de fábrica explícito.

## RF-40.4: Finalización del claim y anuncios posteriores
- **RF-40.4.1**: Un claim válido crea o vincula el RPI y su cliente API, registra auditoría y elimina la fila operativa de `factory_devices` dentro de la misma transacción.
- **RF-40.4.2**: El claim no deja clientes API huérfanos; cada cliente creado queda vinculado a un único RPI o la transacción revierte completamente.
- **RF-40.4.3**: No puede existir más de un RPI para el mismo `ESP.getEfuseMac()` ni más de un cliente vinculado al mismo dispositivo.
- **RF-40.4.4**: Tras consumir la fila, un anuncio con credencial válida devuelve lógicamente `CLAIMED` sin recrear `PENDING`; una credencial inválida no tiene efectos laterales.
- **RF-40.4.5**: Cada sketch nuevo borra únicamente `ssid`, `pass`, `last_ssid` y el marcador de build de `Preferences("cerraduras")`; conserva `device-cred`, `factory_key`, la identidad eFuse y otras claves.
- **RF-40.4.6**: El marcador cambia automáticamente mediante digest del sketch y `__DATE__`/`__TIME__`; compilar y cargar el sketch real es el único requisito, sin editar constantes.
- **RF-40.4.2**: El borrado no elimina ni modifica `audit_log`, el RPI ni su cliente API.
- **RF-40.4.3**: Un anuncio posterior para un `chip_id` vinculado a un RPI devuelve metadatos lógicos `CLAIMED` y no crea `PENDING`.
- **RF-40.4.4**: Una credencial distinta se rechaza sin efectos laterales.
- **RF-40.4.5**: Se preservan compatibilidad, autenticación, auditoría y no regresión.

## Panel /dashboard — Calibración de sensor de presencia (RF-41)

- **RF-41.1**: El panel `/dashboard` debe permitir calibrar, por habitación seleccionada, el **radio de detección** (`far_detection`, en cm) y la **sensibilidad** (`sensitivity`, 0–9) del sensor de presencia Tuya ZY-M100-5 asignado a esa habitación (canonical room→pack→device).
- **RF-41.2**: Cada sensor se asigna a una habitación distinta; la configuración calibrada debe **persistirse por habitación/dispositivo** (`devices.meta_json.calibration`) y recuperarse al reabrir el panel.
- **RF-41.3**: El panel debe mostrar una **insignia en vivo** verde/roja de presencia basada en la **lectura directa al sensor** (polling ~2 s solo mientras el modal está abierto), no en el estado de dominio (que llega vía webhook y puede ir con retardo).
- **RF-41.4**: Semántica OFF: cuando el radio `far_detection ≤ 1` el sensor se considera apagado → presencia efectiva `ABSENT` y la insignia muestra estado `RADIO APAGADO`.
- **RF-41.5**: La calibración **no inyecta** eventos de presencia en `iot_session` ni en el dominio, para no ensuciar anomalías mientras el técnico entra/sale.
- **RF-41.6**: La calibración respeta la **cuota de la API Tuya**: no más de ~1 llamada cada 2 s (poll + escrituras), con backoff y mensaje de espera cuando se agota la cuota.
- **RF-41.7**: Guardas: habitación sin sensor de presencia → aviso y controles deshabilitados; sensor offline → modal de solo lectura con reintento hasta primera lectura OK.

## Panel /dashboard — Estado verídico de dispositivos (RF-42)

- **RF-42.1**: El punto de cada dispositivo en el panel "Dispositivos" (y el indicador del pack) debe reflejar su **estado real de conectividad**, nunca un estado "online" reactivo derivado de un evento/comando cloud aceptado.
- **RF-42.2**: Los dispositivos **ESP32/local** (`RPI`, `SCANNER`, `LOCK`) se verifican de forma **gratuita y periódica** vía heartbeat (`device-heartbeat`) y command-queue `check`; su estado se deriva de `last_seen_at`/check fresco.
- **RF-42.3**: Los dispositivos **Tuya cloud** (`PRESENCE`, `PROXIMITY`, `SWITCH`) consumen **cuota** de la API Tuya; solo se verifican con una **sonda real** (`GET /devices/{id}` → `result.online`) **al cargar el panel y al pulsar "Comprobar dispositivos"**. **NUNCA** en un poll periódico.
- **RF-42.4**: Un dispositivo Tuya **sin sonda fresca** se muestra como **`unknown` ("sin verificar", ámbar)**, no como verde. Solo una sonda real que devuelva `online=true` pinta verde; `online=false` pinta rojo.
- **RF-42.5**: `POST /dashboard-api/ping-all-devices` sondea Tuya solo cuando el cliente envía `verify_tuya:true` (carga/manual). Sin la flag, los Tuya cloud se devuelven como `unknown` **sin consumir cuota** y sin marcarlos online.
- **RF-42.6**: Un comando Tuya "aceptado" por el cloud (que puede encolarlo aunque el dispositivo físico esté apagado) **no** debe marcar el dispositivo como online (`SwitchService` no refresca `last_seen` por ello).
- **RF-42.7**: El auto-recheck periódico del panel (10 s) solo re-comprueba sub-dispositivos ESP32 (`SCANNER`/`LOCK`); nunca dispositivos Tuya cloud.

---

# Fase 41: Robustez del pipeline de sensores y coreografía del panel

## Contexto

Auditoría en producción realizada el 16-sep-2026 sobre la puerta real de la habitación 12
(«PROTO2», pack 305). El flujo físico de entrada/salida y la representación del mismo en el
panel dejan de ser fiables en varios escenarios encadenados.

**Fallos observados por el usuario:**

1. Tras escanear QR → acceso concedido → apertura de puerta → presencia, el monigote debería
   avanzar hasta la altura de la puerta (umbral) y no lo hace de forma fiable.
2. En el escenario anterior, al cerrar la puerta manteniendo presencia, el monigote debería
   quedar dentro de la habitación.
3. Con el monigote ya dentro, al abrir y cerrar la puerta el sensor de puerta no marca
   apertura/cierre hasta resetear la habitación.
4. El poller de presencia no se desactiva en los momentos oportunos: (a) cuando el monigote ya
   está completamente dentro y (b) cuando la habitación queda 100 % vacía.
5. Al abandonar la habitación: con el monigote dentro se abre la puerta → se cierra → empieza
   un temporizador de verificación y el monigote se queda en el umbral; cuando el radar ya no
   detecta presencia, el conteo debe terminar/detenerse, el monigote debe salir fuera y la luz
   debe apagarse.

**Causas raíz confirmadas (evidencia en BD y logs):**

- **RC-1**: actualización no atómica del estado IoT por habitación. Con varios workers PHP
  concurrentes (webhook Tuya de puerta + presencia) y varios procesos de escaneo de salida
  duplicados, la última escritura gana: una escritura de presencia puede arrastrar un estado de
  puerta obsoleto y pisar un cierre recién confirmado.
- **RC-2**: no existe orden temporal ni idempotencia real por evento. Los eventos se aplican en
  orden de llegada, no por su marca de ocurrencia; los reenvíos/duplicados del mensajero se
  procesan como hechos nuevos y pueden llegar en desorden.
- **RC-3 (frontend)**: el cruce por la puerta solo se representa si el estado de puerta está
  abierto; si el evento de apertura se pierde, el avatar salta de «acceso concedido» a «dentro»
  sin pasar por el umbral. Además, la ventana de reciente validación de QR y el instante de
  primera entrada (fijado al validar el QR, antes de entrar) hacen que una apertura tardía se
  confunda con una posible salida, y una bandera de presencia vista durante la apertura queda
  adherida y hace que la verificación de salida se salte.
- **RC-4 (infra)**: procesos de escaneo de salida huérfanos (el arranque no termina los
  wrappers previos), y workers de escaneo de anomalías/overstay que no están corriendo.
- **RC-5 (poller)**: la decisión de capturar depende del estado de puerta; con la puerta
  atascada en abierto el poller captura indefinidamente. La parada «al estar dentro» depende de
  una bandera frágil; no hay condición ligada al estado de dominio (estancia activa/presencia)
  ni al vacío total.
- **RC-6 (salida)**: la evaluación de la regla de salida exige puerta cerrada; con la puerta
  mal el cierre de estancia no dispara y quedan estancia ocupada, luz encendida y monigote en el
  umbral. El reset de habitación tampoco limpia la marca temporal de último cierre.

**Decisiones aprobadas por el usuario:**

- Alcance del cambio: backend + poller de presencia + panel/frontend + infraestructura de workers.
- La habitación se confirma vacía cuando (precondición) hubo presencia y la puerta se abrió y se
  cerró, y después el radar reporta ausencia; entonces se espera un intervalo prudencial
  («unos segundos», configurable, por defecto el `exit_presence_gap_seconds` de la
  habitación/tipo, 15 s) y solo entonces se cierra la estancia, se saca al monigote fuera y se
  apaga la luz. Si la presencia reaparece antes, se cancela y la habitación vuelve a ocupada.
- Coreografía de entrada: el monigote permanece en el umbral (a la altura de la puerta) mientras
  la puerta está abierta, y avanza a dentro cuando la puerta se cierra (con presencia confirmada
  o presencia vista durante la apertura).
- Se autoriza reiniciar workers y limpiar procesos huérfanos.

## RF-43: Consistencia atómica del estado IoT por habitación

### RF-43.1: Serialización y atomicidad por habitación
- **RF-43.1.1**: Todo evento de sensor (puerta o presencia) de una misma habitación debe aplicarse de forma serializada y atómica sobre el estado IoT de esa habitación; dos eventos concurrentes de la misma habitación no pueden intercalar su ciclo de lectura-modificación-escritura.
- **RF-43.1.2**: Toda actualización debe afectar únicamente al estado derivado del evento recibido; no puede reescribir ni sobrescribir estados derivados de otros sensores con una copia obsoleta.
- **RF-43.1.3**: Una escritura originada por un evento antiguo no puede revertir una transición más reciente ya aplicada (por ejemplo, una lectura de presencia no puede volver a marcar la puerta en un estado anterior al último cierre confirmado).
- **RF-43.1.4**: La aplicación de un evento es todo-o-nada: si no puede aplicarse de forma consistente, no debe dejar el estado parcialmente modificado.
- **RF-43.1.5**: El sistema debe garantizar estas propiedades con el número real de productores concurrentes en operación (webhook de puerta, webhook/poll de presencia y procesos de escaneo de salida).

### RF-43.2: Fuente única de verdad y concurrencia entre productores
- **RF-43.2.1**: El estado IoT por habitación debe tener un único punto de escritura autoritativo; ni los webhooks de sensores ni los workers de escaneo pueden escribirlo por caminos independientes que compitan entre sí.
- **RF-43.2.2**: Todos los productores deben aplicar sus eventos a través de ese punto único.
- **RF-43.2.3**: Toda decisión de dominio (regla de salida, coreografía, poller) debe basarse en el estado más reciente confirmado; no se admiten decisiones tomadas sobre copias desactualizadas.

### RF-43.3: Verificación de no regresión
- **RF-43.3.1**: Sometido a ráfagas de eventos de puerta y presencia concurrentes, el estado final debe corresponder a la secuencia temporal real de los hechos y no a la del último escritor.
- **RF-43.3.2**: No debe observarse ningún caso en que un cierre de puerta confirmado quede sobrescrito por una escritura posterior que no aporte un hecho de puerta más nuevo.

## RF-44: Orden temporal e idempotencia de eventos de sensor

### RF-44.1: Orden por marca temporal de ocurrencia
- **RF-44.1.1**: Los eventos de sensor deben aplicarse según su marca temporal de ocurrencia (`occurred_at`), no según el orden de llegada al backend.
- **RF-44.1.2**: Un evento cuya marca temporal sea anterior a la última transición aplicada para ese mismo sensor debe considerarse atrasado y no puede modificar el estado actual.
- **RF-44.1.3**: Cuando el orden relativo entre sensores distintos sea determinante para la coreografía de una misma habitación, la aplicación debe respetar dicho orden temporal.
- **RF-44.1.4** *(F58/RF-65)*: La marca temporal debe conservar la **precisión de milisegundos** que entrega Tuya (`status[].t`); comparar a segundos hacía que dos eventos del mismo segundo (p. ej. OPEN+CLOSED de una puerta) se ordenaran por llegada/lock, revirtiendo el cierre. Los eventos con la misma marca de ms se resuelven por llegada.

### RF-44.2: Idempotencia y descarte de duplicados
- **RF-44.2.1**: Cada evento de sensor debe tener una identidad lógica que permita reconocer reenvíos o duplicados del mismo hecho físico, aunque cambie la marca temporal del mensajero.
- **RF-44.2.2**: Procesar dos veces el mismo hecho físico no puede producir una segunda transición de estado ni duplicar efectos de dominio.
- **RF-44.2.3**: Los duplicados y los eventos atrasados deben descartarse de la aplicación sin corromper el estado ni bloquear el resto del pipeline.

### RF-44.3: Registro íntegro del evento bruto
- **RF-44.3.1**: Todo evento de sensor recibido (incluidos duplicados, atrasados o descartados) debe registrarse de forma íntegra como evidencia bruta de auditoría.
- **RF-44.3.2**: Para cada evento debe poder distinguirse si fue aplicado o descartado y el motivo (duplicado, atrasado, inconsistente).
- **RF-44.3.3**: La recepción y el registro del evento bruto no deben depender de que su aplicación al estado tenga éxito.

## RF-45: Desactivación del poller de presencia basada en estado de dominio

### RF-45.1: Condiciones de parada
- **RF-45.1.1**: El poller de presencia debe detener sus llamadas al sensor (y por tanto no consumir cuota) cuando la habitación tenga estancia activa ocupada, presencia confirmada y puerta cerrada (huésped dentro).
- **RF-45.1.2**: El poller debe detenerse cuando no exista estancia activa, la presencia esté ausente y la habitación esté fuera de toda ventana de verificación (habitación 100 % vacía).
- **RF-45.1.3**: El poller solo puede permanecer activo mientras exista una condición de dominio que lo justifique (por ejemplo, entrada en curso o verificación de salida pendiente).

### RF-45.2: Independencia de banderas frágiles
- **RF-45.2.1**: La decisión de capturar debe basarse en el estado de dominio (estancia, presencia, puerta) y no en banderas efímeras que puedan quedar adheridas entre ciclos.
- **RF-45.2.2**: Un cambio de estado de dominio debe reevaluar la captura aunque no haya llegado un nuevo evento de sensor.

### RF-45.3: Watchdog de captura máxima
- **RF-45.3.1**: Debe existir un tiempo máximo de captura continua; al superarse, el poller debe detenerse aunque la condición de dominio aparente justificarlo.
- **RF-45.3.2**: Protege contra puerta atascada o estado inconsistente, impidiendo bucles de captura infinitos.
- **RF-45.3.3**: La superación del máximo debe quedar registrada como señal de diagnóstico.
- **RF-45.3.4**: El watchdog no debe impedir una nueva ventana de captura legítima posterior.

## RF-46: Coreografía de entrada del panel

### RF-46.1: Avance al umbral
- **RF-46.1.1**: Tras un QR validado y la concesión de acceso, el avatar debe avanzar hasta el umbral (altura de la puerta) y permanecer allí mientras la puerta esté abierta.
- **RF-46.1.2**: El avance al umbral debe ocurrir de forma fiable aunque el evento de apertura llegue tarde, se pierda o llegue antes que la validación del QR.
- **RF-46.1.3**: Mientras la puerta esté abierta y exista presencia confirmada o presencia vista durante la apertura, el avatar no debe entrar en la habitación; espera en el umbral.

### RF-46.2: Paso al interior
- **RF-46.2.1**: El paso al interior debe ocurrir cuando la puerta se cierre con presencia confirmada o con presencia vista durante la apertura.
- **RF-46.2.2**: El tránsito por el umbral no debe interpretarse como salida ni disparar la verificación de salida.
- **RF-46.2.3**: Si la puerta no se cierra, el avatar permanece en el umbral; la coreografía no puede saltar directamente de acceso concedido a interior sin transitar el umbral.
- **RF-46.2.4**: Una apertura tardía tras la validación del QR no puede confundirse con una apertura de salida.

### RF-46.3: Consistencia con el estado real
- **RF-46.3.1**: La posición del avatar debe reconciliarse con el estado de dominio real (estancia, puerta, presencia), no solo con eventos sueltos.
- **RF-46.3.2**: Al recargar o resincronizar el panel, la posición debe reflejar el estado real y no una secuencia parcial de eventos.

### RF-46.4: Ventana de verificación de entrada (F42)
- **RF-46.4.1**: Tras un QR validado, una apertura acreditada y el cierre de la puerta, si aún no se ha detectado presencia, el avatar debe permanecer en el umbral (no volver fuera), con la puerta cerrada, símbolo de interrogación y un conteo de espera visible durante `entry_window_seconds` (`room_types.presence_entry_window_seconds`, por defecto 90 s).
- **RF-46.4.2**: Si la presencia se detecta dentro de la ventana, el avatar debe avanzar al interior y la entrada debe consolidarse (aunque el radar confirme después del cierre).
- **RF-46.4.3**: Si la ventana se agota sin presencia, se asume que no entró nadie: el avatar vuelve fuera, la entrada queda sin consolidar y se exige una nueva apertura acreditada para reintentar la entrada.
- **RF-46.4.4**: Mientras la puerta esté abierta con presencia detectada, el avatar espera en el umbral sin contar; al cerrarse la puerta, avanza al interior.
- **RF-46.4.5**: Una entrada sin consolidar no debe mostrar el conteo de salida ni emitir `exit_deadline`.

## RF-47: Verificación y confirmación de salida

### RF-47.1: Precondición de la verificación
- **RF-47.1.1**: La verificación de salida solo puede iniciarse cuando se cumplan como precondición: hubo presencia, la puerta se abrió y después se cerró.
- **RF-47.1.2**: Sin esa secuencia acreditada, la ausencia del radar no debe cerrar la estancia.

### RF-47.2: Espera prudencial tras la ausencia
- **RF-47.2.1**: Detectado el cierre de puerta, si el radar deja de detectar presencia, el sistema debe iniciar un conteo de espera de unos segundos antes de confirmar el vacío.
- **RF-47.2.2**: La duración de la espera debe ser configurable por habitación/tipo, con valor por defecto de 15 segundos (`exit_presence_gap_seconds`, expuesto como `gap_seconds`). **Legacy**: este valor ya **no** gobierna ni la consolidación de entrada ni la guarda de salida; se mantiene por compatibilidad de contrato.
- **RF-47.2.3**: El conteo debe terminar o detenerse en cuanto el radar vuelva a detectar presencia.
- **RF-47.2.4**: La guarda de ausencia sostenida que confirma la salida (`exit_guard_seconds`) debe ser configurable: global mediante `EXIT_ABSENCE_GUARD_SECONDS` (valor por defecto **3 s**) y sobrescribible por habitación mediante `rooms.presence_check_seconds`. La resolución es: override de sala (> 0) → global (> 0) → 3 s.
- **RF-47.2.5**: La guarda de salida (`exit_guard_seconds`, default 3 s) es **independiente** de la ventana de consolidación de entrada (`entry_window_seconds`, `room_types.presence_entry_window_seconds`, default 90 s). `gap_seconds` queda como campo legacy de compatibilidad y no gobierna ninguna de las dos.

### RF-47.3: Cancelación por reaparición de presencia
- **RF-47.3.1**: Si la presencia reaparece antes de agotarse la espera, la verificación debe cancelarse y la habitación debe volver a considerarse ocupada.
- **RF-47.3.2**: La cancelación no debe dejar residuos de estado que impidan una nueva verificación futura.

### RF-47.4: Efectos finales de la salida confirmada
- **RF-47.4.1**: Confirmado el vacío tras la espera, deben ejecutarse los tres efectos: cierre de la estancia, salida del avatar fuera de la habitación y apagado de la luz.
- **RF-47.4.2**: Los efectos deben ser consistentes a nivel de dominio: no puede quedar estancia cerrada con luz encendida ni avatar dentro.
- **RF-47.4.3**: La confirmación de salida no debe depender de que la puerta permanezca en un estado concreto si la secuencia de apertura y cierre ya quedó acreditada.

### RF-47.5: Reset de habitación
- **RF-47.5.1**: La operación de reset de habitación debe limpiar todas las marcas temporales de actividad de puerta y presencia, dejando la habitación lista para una nueva secuencia.
- **RF-47.5.2**: Tras un reset no deben quedar condiciones heredadas que bloqueen la detección de nuevas aperturas y cierres.

## RF-48: Operación de workers

### RF-48.1: Instancia única
- **RF-48.1.1**: Cada worker (exit-scan, overstay-scan, outbox, anomaly-scanner) debe ejecutarse como máximo en una instancia a la vez.
- **RF-48.1.2**: El arranque o reinicio debe terminar los procesos previos, incluidos sus wrappers, antes de lanzar la nueva instancia, sin dejar huérfanos.
- **RF-48.1.3**: anomaly-scanner y overstay-scan deben quedar operativos como parte del arranque normal; su ausencia no puede pasar desapercibida.

### RF-48.2: Visibilidad del estado de los workers
- **RF-48.2.1**: El estado del sistema debe exponer qué workers están corriendo y cuántas instancias de cada uno, de forma consultable.
- **RF-48.2.2**: Una instancia duplicada o ausente debe ser detectable como condición anómala de operación.

### RF-48.3: Separación de responsabilidades de escritura
- **RF-48.3.1**: exit-scan no debe competir en la escritura del estado IoT con el webhook de puerta; su función se limita a disparar o delegar la evaluación, nunca a reescribir el estado de sensores.

### RF-48.4: Idempotencia del reinicio
- **RF-48.4.1**: Reiniciar los workers repetidamente debe converger siempre al mismo estado (una instancia por worker) sin acumular procesos ni efectos duplicados.

## RF-49: Observabilidad y auto-recuperación del panel

### RF-49.1: Resincronización tras pérdida del stream
- **RF-49.1.1**: Si el canal de tiempo real deja de emitir, el panel debe detectar la pérdida y resincronizar el estado real en un tiempo acotado.
- **RF-49.1.2**: La resincronización no debe requerir intervención manual ni recargar la página.
- **RF-49.1.3**: Tras resincronizar, la posición del avatar, la estancia y el estado de sensores mostrados deben corresponder al estado real del backend.

### RF-49.2: Conteo de verificación visible
- **RF-49.2.1**: Mientras exista una verificación activa (de salida o de entrada, RF-46.4), el panel debe mostrar de forma fiable el conteo restante.
- **RF-49.2.2**: El conteo debe reflejar el estado real (inicio, cancelación por reaparición de presencia, confirmación) y no quedar congelado ni mostrarse cuando ya no hay verificación.
- **RF-49.2.3**: El conteo de entrada se ancla al cierre de puerta (`last_close_at`) y usa `entry_window_seconds`; el de salida arranca en el cierre acreditado con la ventana prudencial de RF-64 (20 s) y **se apoya en `exit_deadline`** (`last_absent_since + exit_guard_seconds`) en cuanto el backend lo emite. *(Extendido por RF-64.)*

### RF-49.3: Trazabilidad de la coreografía
- **RF-49.3.1**: Las transiciones de coreografía (umbral, interior, verificación de salida, salida confirmada) deben ser observables y diagnosticables a partir de logs o estado consultable.

### RF-49.4: Convivencia con anomalías informativas
- **RF-49.4.1**: Las anomalías A1–A8 siguen siendo informativas y no pueden bloquear ni alterar la coreografía de entrada/salida, la desactivación del poller ni el cierre de estancia.
- **RF-49.4.2**: Ninguna anomalía puede enmascarar la coreografía ni impedir la confirmación de salida cuando se cumplan las precondiciones de RF-47.1.

## RF-50: Frescura y fiabilidad de la puerta (push Pulsar)

### RF-50.1: Sin listas hardcodeadas
- **RF-50.1.1**: El consumer Pulsar debe resolver los dispositivos que reenvía desde la fuente canónica (`devices` → `pack` → `room`), nunca desde una lista de `external_id` hardcodeada.
- **RF-50.1.2**: Cualquier sensor de cualquier pack asignado (p.ej. PROTO2) debe entrar automáticamente en la ruta de tiempo real al reconciliarse la lista.
- **RF-50.1.3**: La reconciliación de la lista debe ser periódica y no bloquear el bucle de mensajes.

### RF-50.2: Instancia única del consumer
- **RF-50.2.1**: El consumer Pulsar debe tener un único dueño (el unit systemd `cerraduras-pulsar-consumer.service`).
- **RF-50.2.2**: El arranque (`start-all.sh`) no debe lanzar un segundo consumer; debe reiniciar el servicio existente.
- **RF-50.2.3**: La parada (`stop-all.sh`) no debe matar por patrón el proceso gestionado por systemd; debe detenerlo por servicio.
- **RF-50.2.4**: `system-status` debe exponer `instances` real y `healthy` del worker `pulsar-consumer`.

### RF-50.3: Recuperación de eventos tras reconexión
- **RF-50.3.1**: El Reader `messageId=latest` pierde mensajes durante el hueco de reconexión; al (re)conectar debe ejecutarse una resincronización puntual del estado de los sensores rastreados.
- **RF-50.3.2**: La resincronización debe estar limitada en frecuencia (rate-limited) para no consumir cuota ante reconexiones frecuentes.
- **RF-50.3.3**: La resincronización debe reenviar el estado por el mismo pipeline de ingesta (deduplicación incluida).

### RF-50.4: Panel sin degradación permanente
- **RF-50.4.1**: Si el stream SSE se cierra por parte del servidor (p.ej. `max_lifetime` de 30 min), el panel debe reconectar SSE automáticamente con backoff.
- **RF-50.4.2**: El panel no puede quedar en modo polling permanente tras un cierre del servidor.

## RF-51: Poller de presencia bajo demanda (ventanas acotadas)

### RF-51.1: Muestreo solo en ventanas justificadas
- **RF-51.1.1**: El poller de presencia solo consulta Tuya dentro de ventanas con justificación de dominio; en reposo (huésped dentro o habitación vacía) no realiza ninguna llamada.
- **RF-51.1.2**: Al **abrirse la puerta** se inicia la ventana de entrada y debe hacerse un muestreo inmediato, sin esperar al throttle.
- **RF-51.1.3**: La ventana de entrada se mantiene hasta detectar presencia o agotar `entry_window_seconds` (configurable, por defecto 90 s).
- **RF-51.1.4**: Al **cerrarse la puerta con presencia confirmada** (huésped dentro) se detiene el muestreo y se asume presencia hasta la siguiente apertura.
- **RF-51.1.5**: Al **cerrarse la puerta sin presencia** se mantiene el muestreo hasta `exit_check_seconds` (configurable; por defecto `gap_seconds + 10 s`) para decidir si la persona salió o solo se abrió y cerró la puerta.
- **RF-51.1.6**: Al cerrarse la puerta tras un **ciclo de salida acreditado** (una apertura posterior a `entry_confirmed_at`, seguida de cierre) el muestreo **no se detiene** aunque `presence_state` sea `PRESENT`: se mantiene hasta observar `ABSENT` o agotar `exit_check_seconds`. Evita perder el `none` real por una lectura `PRESENT` obsoleta o de un objetivo fuera del radio útil (F44+).

### RF-51.2: Frescura dentro de la ventana
- **RF-51.2.1**: Dentro de una ventana activa, el intervalo entre llamadas a Tuya debe ser el mínimo viable sin saturar cuota (objetivo 2 s), nunca el intervalo lento histórico de 5 s.
- **RF-51.2.2**: La ventana debe respetar el watchdog de captura máxima y el cooldown vigentes (RF-45.3).

### RF-51.3: Configurabilidad
- **RF-51.3.1**: `entry_window_seconds` debe ser configurable por tipo de habitación y exponerse en `/live`.
- **RF-51.3.2**: `exit_check_seconds` debe derivarse de la configuración existente del gap de salida y exponerse en `/live`.

## RF-52: Semántica de calibración y detección de presencia

### RF-52.1: `far_detection` es configuración, no señal
- **RF-52.1.1**: `far_detection` (radio de detección, cm) no puede traducirse por sí mismo en `ABSENT`; la regla heredada `far_detection ≤ 1 → ABSENT` queda eliminada del pipeline de producción.
- **RF-52.1.2**: Un payload que solo contenga `far_detection` no debe generar un evento de presencia; se considera no-op.

### RF-52.2: Presencia decidida por `presence_state`
- **RF-52.2.1**: La presencia efectiva se decide exclusivamente por `presence_state`: `presence` o `move` → `PRESENT`; `none` → `ABSENT` (RF-43, 24G V3 incluido).

### RF-52.3: Calibración de rango corto
- **RF-52.3.1**: El panel debe permitir fijar radio (`far_detection`, respetando `dp_caps`) y sensibilidad (`sensitivity`), persistiéndolo por dispositivo/habitación.
- **RF-52.3.2**: Para detección ágil en rango corto (~1 m) con corte eficaz al salir del rango, se usará el menor radio del rango del dispositivo (paso 75 cm en 24G V3) y sensibilidad máxima.
- **RF-52.3.3**: Si el firmware del dispositivo impone un radio mínimo superior (p.ej. el 24G V3 rechaza 75 cm y su mínimo efectivo es 150 cm), se usará ese mínimo con sensibilidad máxima y se documentará la limitación.

### RF-52.4: Prueba de paseo y DP de distancia no fiable
- **RF-52.4.1**: El panel debe ofrecer un modo **prueba de paseo** guiado que muestre en vivo `presence_state` mientras el técnico se coloca en el límite deseado y luego se aleja, para elegir empíricamente `far_detection` (respetando `dp_caps`; mínimo efectivo 150 cm en 24G V3) y `sensitivity`.
- **RF-52.4.2**: El modo prueba de paseo aplica los cambios en vivo (`persist:false`) y solo persiste el snapshot con la acción explícita de guardar; debe respetar el cooldown de cuota de la calibración.
- **RF-52.4.3**: El 24G V3 declara `target_dis_closest` pero **no reporta distancia utilizable** (siempre 0). Ninguna decisión de presencia puede basarse en ese DP ni prometerse umbrales métricos por distancia con este modelo.

# Fase 47: Diagnóstico de latencia end-to-end, robustez de recepción Tuya y arranque consistente

## RF-53: Medición de latencia end-to-end sin consumo de cuota

### RF-53.1: Sonda de latencia medible
- **RF-53.1.1**: Debe existir una sonda que, para cada cambio observable de estado de sensor (`presence_events` y `access_events`), registre: el sello del dispositivo (`tuya_t`), `occurred_at`, `received_at`, el `server_ts` del evento SSE y el instante físico marcado por el operador.
- **RF-53.1.2**: La sonda debe poder marcar eventos físicos (p. ej. `PUERTA_ABRE`, `DELANTE_SENSOR`, `ALEJO`) para comparar el instante real con el de llegada.
- **RF-53.1.3**: La salida debe permitir calcular, por evento, los tramos `físico→dispositivo`, `dispositivo→BD`, `BD→SSE` y total.

### RF-53.2: Sin consumo de cuota IoT Core
- **RF-53.2.1**: La sonda no debe realizar ninguna llamada a la API de Tuya (IoT Core); solo lee SSE y base de datos.
- **RF-53.2.2**: La atribución sensor vs. Tuya vs. panel no puede depender de sondeos REST a Tuya.

### RF-53.3: Grupo de control con el sensor de puerta
- **RF-53.3.1**: El sensor de puerta (`PROXIMITY`) actúa como grupo de control al compartir el mismo camino Tuya (Message Service → consumer → webhook → BD → SSE) y tener un instante físico observable.
- **RF-53.3.2**: Si la puerta reporta en ~segundos y la presencia tarda un orden de magnitud más, el retardo se atribuye al sensor de presencia; si ambos tardan igual, la causa está en Tuya o en el panel.

## RF-54: Salud y auto-recuperación del consumer Pulsar

### RF-54.1: Reconexión rápida acotada
- **RF-54.1.1**: La reconexión base del consumer debe ser ≤1 s, conservando el backoff exponencial hasta 60 s ante fallos persistentes.
- **RF-54.1.2**: El `jitter` debe mantenerse para no sincronizar reintentos.

### RF-54.2: Resync según hueco real
- **RF-54.2.1**: El resync al (re)conectar debe ejecutarse cuando el hueco de conexión haya sido real (duración registrada), no cuando es un parpadeo, sin el bloqueo ciego de 20 s.
- **RF-54.2.2**: El resync sigue reenviando por el pipeline de ingesta (deduplicación incluida).

### RF-54.3: Watchdog de silencio del consumer
- **RF-54.3.1**: Si existen devices rastreados y no se recibe ningún mensaje del WS durante un umbral configurable, el consumer debe forzar la reconexión.
- **RF-54.3.2**: El watchdog no debe dispararse cuando no hay devices rastreados.

### RF-54.4: Observabilidad
- **RF-54.4.1**: El consumer debe registrar la latencia de recepción (`recv - tuya_t`) en milisegundos.
- **RF-54.4.2**: El consumer debe exponer su salud (`connected`, `last_msg_at`) en un fichero de estado legible sin endpoint nuevo.

### RF-54.5: Sin cuota
- **RF-54.5.1**: Ninguna de estas mejoras puede consumir cuota de IoT Core (el Message Service es un canal distinto).

## RF-55: Arranque consistente (sin divergencia de workers)

### RF-55.1: Fuente única del número de workers
- **RF-55.1.1**: El número de workers del API (16) no puede divergir entre `start-all.sh` y `cerraduras-api.service`.
- **RF-55.1.2**: El fallback manual de `start-all.sh` debe usar exactamente los mismos valores que los units systemd.

### RF-55.2: Verificación post-arranque
- **RF-55.2.1**: `start-all.sh` debe comprobar tras el arranque que el pool del API coincide con el esperado y avisar (sin abortar) si no.
- **RF-55.3.1**: El cambio no debe reintroducir la degradación del SSE de F46 (pool agotado por SSE zombie).

## RF-56: Latencia del mecanismo de puerta (sin reuso de TLS)

### RF-56.1: Medición en firmware
- **RF-56.1.1**: El firmware debe registrar el tiempo desde el encolado del QR (callback USB) hasta el inicio del POST (`scan→post`) y el tiempo del POST (`postMs`), para separar espera de bucle de handshake.
- **RF-56.1.2**: La medición debe ser observable por el monitor serie.

### RF-56.2: Prioridad del QR
- **RF-56.2.1**: Con un QR pendiente, el bucle no debe iniciar tareas TLS de mantenimiento (health/heartbeat/announce) que retrasen la validación.
- **RF-56.2.2**: El fix debe ser lógica de bucle, sin cambios en la configuración TLS.

### RF-56.3: No reintroducir reuso de TLS
- **RF-56.3.1**: No se debe habilitar `setReuse(true)` sobre el cliente TLS compartido si puede reintroducir cuelgues.
- **RF-56.3.2**: Si tras medir el handshake sigue siendo dominante, cualquier alternativa se decide con el operador y sin reuso de TLS.

### RF-56.4: Keep-alive TLS con salvaguardas
- **RF-56.4.1**: El firmware puede reutilizar la conexión TLS (keep-alive) para evitar el handshake por petición, **con estas salvaguardas obligatorias**: timeout de socket corto (≤4 s), cierre de la conexión si el hueco entre peticiones supera el umbral (≤60 s), y reintento único con conexión nueva en el path de QR.
- **RF-56.4.2**: Si se acumulan fallos consecutivos con la conexión reutilizada (≥3), el firmware debe desactivar el keep-alive en caliente y volver al modo de conexión nueva.
- **RF-56.4.3**: El servidor debe mantener la conexión el tiempo suficiente para cubrir el intervalo de heartbeat del dispositivo (Apache `KeepAliveTimeout` > intervalo de heartbeat).
- **RF-56.4.4**: El cambio no debe exponer el tráfico en claro: se mantiene HTTPS.

## RF-57: Credibilidad de presencia por contexto

### RF-57.1: Presencia con contexto (v2)
- **RF-57.1.1**: El valor crudo `move` de `presence_state` **no** debe contar como `PRESENT` por sí solo: en los sensores 24G su alcance no respeta `far_detection` y dispara desde el pasillo/exterior.
- **RF-57.1.2 (entrada en curso)**: una transición a `PRESENT` (`presence` o `move`) es creíble si hay una **apertura reciente** y la entrada **aún no está confirmada** (`entry_confirmed_at IS NULL`), dentro de `presence_entry_window_seconds`.
- **RF-57.1.3 (huésped dentro)**: también es creíble si hay **estancia confirmada** y **ninguna apertura posterior** a la confirmación (`last_open_at < entry_confirmed_at`). Una apertura posterior (ciclo de salida) **invalida** el contexto: la presencia de pasillo no re-afirma el estado.
- **RF-57.1.4**: `presence` y `move` comparten la misma regla de credibilidad; `ABSENT` (`none`) siempre se aplica.

### RF-57.2: Contención por contexto
- **RF-57.2.1**: En una habitación sin estancia activa y sin ventana de entrada (FREE), ninguna transición a `PRESENT` debe alterar el estado IoT ni el panel; se audita como `no_context`.
- **RF-57.2.2**: Ningún evento de presencia **descartado** (`applied = 0`) debe llegar a la coreografía del panel: `/live` y el stream SSE solo exponen eventos aplicados en `recent_presence`.

### RF-57.3: Trazabilidad
- **RF-57.3.1**: Los descartes por contexto deben quedar auditados en `presence_events.discard_reason = 'no_context'` (misma transacción, sin pérdida de evidencia).
- **RF-57.3.2**: La decisión debe ser lógica pura y testeable sin hardware ni cuota Tuya.

### RF-57.4: No regresión de entrada/salida
- **RF-57.4.1**: La entrada (QR + apertura + presencia) debe seguir consolidándose de forma ágil dentro de la ventana.
- **RF-57.4.2**: La salida (`none` + ciclo acreditado + CLOSED) no debe verse afectada por `move` de pasillo.
- **RF-57.4.3**: El cambio no debe consumir cuota Tuya (opera sobre el push).

### RF-57.5: Latencia percibida de la puerta (panel)
- **RF-57.5.1**: ~~El panel debe mostrar la puerta como abierta desde el **evento de apertura del relé** (`access_events` `OPEN` OK, ~instantáneo) hasta que el magneto Tuya confirme un `CLOSED` posterior, con timeout de seguridad (12 s).~~ **SUPERSEDED por RF-63.1** (F56): el comando del relé no debe abrir la puerta del croquis; ver Fase 56.
- **RF-57.5.2**: La animación no debe contradecir el estado real: si llega el `CLOSED` del magneto, la puerta vuelve a cerrada. (Reforzado por RF-63.)

# Fase 50: Estado real del SWITCH por push y robustez del consumer Pulsar

## RF-58: Rastreo push del SWITCH sin cuota

### RF-58.1: El SWITCH se rastrea por push
- **RF-58.1.1**: El consumer Pulsar debe rastrear también los devices `kind = SWITCH` (`TRACKED_KINDS` los incluye) y reenviar su push crudo al webhook, para conocer el estado real de la luz (Bug 2) sin depender de comandos.
- **RF-58.1.2**: El resync REST (`GET /devices/{id}/status`) **no** debe sondear el SWITCH (`RESYNC_KINDS = PROXIMITY, PRESENCE`): el estado llega por push y no debe consumir cuota IoT Core.
- **RF-58.1.3**: El `TuyaSensorIngress` debe extraer el DP `switch` o `switch_1` (case-insensitive) y persistir `switch_state` (`ON`/`OFF`) y `switch_state_at` en `devices.meta_json`, devolviendo un no-op auditable para no alterar el pipeline de puerta/presencia.
- **RF-58.1.4**: `/live` y el SSE deben exponer el estado real en `switch_state.state` (`UNKNOWN` si aún no hay push) y `switch_state.state_at`, de forma aditiva.

### RF-58.2: Robustez de recepción del consumer
- **RF-58.2.1**: El watchdog de silencio debe ser un backstop largo (default 15 min, `CONSUMER_SILENCE_MS` configurable): el ping proactivo de 30 s detecta sockets muertos y el silencio en reposo (packs solo-puerta) es legítimo. Un umbral corto provocaba churn de reconexión y huecos donde se perdían eventos de puerta (Bug 5).
- **RF-58.2.2**: Un `error` del WS (p. ej. DNS `getaddrinfo EAI_AGAIN`) debe reprogramar la reconexión aunque no llegue `close`, con guarda anti-dobles-timers y manteniendo el backoff exponencial base 1 s.
- **RF-58.2.3**: El fichero de estado del consumer debe exponer `last_pong_at` (aditivo) como observabilidad; el `pong` **no** debe forzar reconexión.

### RF-58.3: No pérdida de push sin sala (N10)
- **RF-58.3.1**: Si un device Tuya no resuelve a sala, el ingress debe devolver un no-op con `discard_reason='room_not_found'` (logueando `dev`/`kind`) en vez de dejar fluir `room_id = null`; el webhook debe responder **202** y no 500.
- **RF-58.3.2**: Una `NotFoundException` en `processEvent` (p. ej. sala inexistente) debe responder 202 `{accepted:false, discard_reason:'room_not_found'}`. El 500 se reserva para errores inesperados.

---

# Fase 51: Ciclo de vida del QR de huésped — llegada + estancia (Bug 4)

**Motivo**: el QR de huésped se sellaba con `room_type.qr_usage_window_minutes` (p. ej. 30 min)
contado desde la emisión. Un huésped que tardaba en llegar más de esa ventana no podía entrar, y
como el token HMAC no se puede re-firmar, no había forma de alargarlo sin reimprimir. Se define un
ciclo de vida en DOS ventanas consecutivas.

## RF-59: Doble ventana de validez del QR de huésped

### RF-59.1: Ventana de LLEGADA
- **RF-59.1.1**: El QR de huésped es válido desde su emisión hasta el **primer escaneo**, durante
  una ventana global `QR_ARRIVAL_WINDOW_MINUTES` (default **15** min), común a todas las
  habitaciones (no depende del `room_type`).
- **RF-59.1.2**: Si el primer escaneo llega con la ventana de llegada agotada, la validación
  responde **403 `qr_expired`** con detalle `{"window":"arrival"}`.

### RF-59.2: Ventana de USO (estancia, multi-uso)
- **RF-59.2.1**: En el primer escaneo válido el QR pasa a estado **EN USO** (`first_used_at` queda
  fijado) y es válido hasta `first_used_at + stays.duracion_minutos`.
- **RF-59.2.2**: Durante esa ventana el QR permite **reentradas** (mismo stay), sin exigir que el
  stay siga `OCCUPIED` por la marca de uso; el estado del stay sigue validándose
  (`RESERVED | OCCUPIED`).
- **RF-59.2.3**: Agotada la ventana de uso, la validación responde **403 `qr_expired`** con
  detalle `{"window":"usage"}`.
- **RF-59.2.4**: El primer uso se reclama de forma **atómica** (`UPDATE ... WHERE consumed_at IS
  NULL`): solo un llamador concurrente gana y fija `valid_until`.

### RF-59.3: Sello del token HMAC
- **RF-59.3.1**: Como el token no se puede re-firmar, al emitir se sella
  `exp = emisión + (QR_ARRIVAL_WINDOW_MINUTES + duracion_minutos)`, cubriendo ambas ventanas.
- **RF-59.3.2**: `room_type.qr_usage_window_minutes` queda **deprecado** para el QR de huésped:
  no interviene en el sello ni en la validación.

### RF-59.4: Compatibilidad y auditoría
- **RF-59.4.1**: `consumed_at` se conserva como marca del **primer uso** (compatibilidad y
  auditoría), sincronizada con `first_used_at`.
- **RF-59.4.2**: `qr_credentials` incorpora `first_used_at DATETIME(3) NULL` y
  `valid_until DATETIME(3) NULL` (migración `0114_qr_arrival_window.sql`, con backfill idempotente
  desde `consumed_at` y `stays.duracion_minutos`).
- **RF-59.4.3**: El código de error `qr_expired` se mantiene estable; `qr_already_used` deja de
  emitirse en el flujo de huésped.

### RF-59.5: Panel (`qr_status`)
- **RF-59.5.1**: `expired` se recalcula según la ventana vigente (llegada si no hay uso; uso si
  ya se usó).
- **RF-59.5.2**: `qr_status` expone de forma **aditiva** `first_used_at`, `valid_until`,
  `arrival_deadline` e `in_use`, manteniendo `consumed` por compatibilidad.

---

# Fase 52: Cola muerta del outbox (N6)

**Motivo**: los mensajes veneno del `outbox_vb6` (4xx del bridge WS-VB6, p. ej.
`ApiException(client_error) ... HTTP 422`) acababan en `status='FAILED'` con `attempts>=20`.
`GET /health/deep` los contaba como `outbox_failed` y el sistema quedaba **`degraded` para
siempre**, aunque esos mensajes nunca serán aceptados. La cola muerta los hace visibles sin
degradar permanentemente el servicio.

## RF-60: Cola muerta (dead-letter) del outbox WS-VB6

### RF-60.1: Estado terminal `DEAD`
- **RF-60.1.1**: El enum `outbox_vb6.status` incorpora el valor `DEAD`
  (`ENUM('PENDING','SENDING','SENT','FAILED','DEAD')`, migración `0115_outbox_dead_letter.sql`).
- **RF-60.1.2**: `markPermanentlyFailed()` (4xx del bridge) mueve el item a `'DEAD'`.
- **RF-60.1.3**: `markFailed()` mueve a `'DEAD'` cuando `nextAttempts >= 20`; por debajo de ese
  techo sigue reintentando con `status='PENDING'`.
- **RF-60.1.4**: Los items `DEAD` **no** se reintentan automáticamente (`fetchDue` solo procesa
  `PENDING`).

### RF-60.2: Reclasificación idempotente de venenos
- **RF-60.2.1**: La migración `0115` reclasifica a `DEAD` los items existentes con
  `status='FAILED' AND attempts >= 20 AND last_error LIKE '%client_error%'`.
- **RF-60.2.2**: Tanto el `MODIFY` del enum como el `UPDATE` son idempotentes/repetibles.

### RF-60.3: Reintento manual
- **RF-60.3.1**: `POST /admin/outbox/{id}/retry` acepta cualquier estado (`PENDING`, `FAILED` o
  `DEAD`) y reinicia `status='PENDING'`, `attempts=0`, `last_error=NULL`.
- **RF-60.3.2**: `scheduleRetry($idempotencyKey)` permite reencolar también `DEAD`
  (`status IN ('PENDING','FAILED','DEAD')`).

### RF-60.4: Observabilidad sin degradar
- **RF-60.4.1**: `GET /health/deep` mantiene `outbox_failed` como COUNT de `FAILED` con
  `updated_at < NOW() - INTERVAL 1 HOUR` (reintentables) y **degrada** si `> 0`.
- **RF-60.4.2**: `GET /health/deep` añade `outbox_dead` con `count` de `DEAD` y
  `status='ok'` si `0` / `'warning'` si `> 0`, sin alterar `allOk` (informativo, **no** degrada).
- **RF-60.4.3**: El contrato de `/health/deep` es aditivo: no se rompe la semántica previa.
- **RF-60.4.4**: El panel de administración puede listar/reintentar los items `DEAD`
  (resumen de estados incluye `dead`).

---

# Fase 54: Batería de aceptación E2E (BLOCK 42)

**Motivo**: la suite cubre cada pieza por separado (unitarias y bloques por fase), pero no existía
una prueba que recorriera el **ciclo de vida completo de un huésped** encadenando los endpoints
reales con los simulados `/sim/*`. Una regresión de integración (p. ej. que la salida F49 no
dispare tras una entrada F42, o que el QR de F51 no transicione RESERVED→OCCUPIED antes de la
coreografía) podía pasar desapercibida aunque cada bloque aislado siguiera en verde.

**Sala de banco**: PROTO2 (`rooms.id=12`, `code='PROTO2'`, pack `305`, RPI `a0e549858428`,
`room_type` STANDARD con franja RENTABLE 24/7).

## RF-61: Batería de aceptación end-to-end determinista (BLOCK 42)

### RF-61.1: Objetivo y alcance
- **RF-61.1.1**: debe existir un único bloque secuencial de aceptación (`BLOCK 42` en
  `api/bin/run-tests.sh`) que recorra el ciclo completo de un huésped sobre PROTO2, compartiendo
  el estado (`stay_id`, `jti`, `qr_text`) entre pasos.
- **RF-61.1.2**: el ciclo mínimo es: emisión de QR (crea stay `RESERVED`) → validación de QR +
  apertura → entrada simulada → consolidación de `entry_confirmed_at` → salida simulada →
  `exit_deadline` → confirmación de salida por el worker `exit-scan` → cierre de la estancia.
- **RF-61.1.3**: cada paso asertará tanto la respuesta HTTP como el estado observable en
  `GET /api/v1/rooms/12/live` y/o la BD (`stays`, `qr_credentials`, `iot_sessions`,
  `access_events`).
- **RF-61.1.4**: el bloque es el último de la suite (tras `BLOCK 41`) y no altera la semántica de
  los bloques 1–41.

### RF-61.2: Determinismo, sin hardware y sin cuota
- **RF-61.2.1**: el bloque no depende de hardware físico: la puerta y la presencia se inyectan con
  `POST /sim/rooms/12/door` y `POST /sim/rooms/12/presence` (`provider=SIMULATED`).
- **RF-61.2.2**: el bloque no consume cuota Tuya/IoT Core: con `rooms.simulated_override=1`,
  `LockGatewayFactory` resuelve `SimulatedLockGateway` (no acciona el relé real) y
  `SensorIngressFactory` resuelve el ingress simulado; no se invoca la nube ni el poller.
- **RF-61.2.3**: las esperas son acotadas y con sondeo (poll con timeout), no `sleep` fijos
  arbitrarios; el bloque no queda colgado si una precondición no se cumple.

### RF-61.3: Precondiciones y SKIP explicativo
- **RF-61.3.1**: si falta el servidor HTTP, alguna de las claves `SIM-CLIENT`, `VB6-MAIN`,
  `RPI-DEV` o `ADMIN-CLI`, o el acceso a BD, el bloque completo se marca **SKIP** con motivo
  explícito (nunca FAIL).
- **RF-61.3.2**: si PROTO2 no tiene un **pack con dispositivo `RPI` resoluble**, se hace SKIP del
  bloque con mensaje.
- **RF-61.3.3**: si `POST /api/v1/qr` no devuelve `201` (p. ej. `409 room_busy` o
  `422 slot_not_rentable`), se hace SKIP del flujo completo, no FAIL.
- **RF-61.3.4**: si no hay ningún worker `exit-scan` en ejecución, el bloque arranca uno propio y
  lo detiene en el cleanup.

### RF-61.4: Idempotencia y limpieza
- **RF-61.4.1**: el bloque es repetible: al inicio normaliza PROTO2 (cierra estancias activas,
  limpia `iot_sessions`/`presence_events`, fija `simulated_override=1` y `presence_check_seconds=5`)
  y usa `POST /dashboard-api/rooms/reset` como reset determinista.
- **RF-61.4.2**: al terminar (éxito o fallo) restaura `simulated_override` y
  `presence_check_seconds` al valor previo, cierra su estancia, borra su `iot_sessions`/
  `presence_events`, deja la sala en `FREE` sin `cooldown_until` y mata solo el `exit-scan` que él
  haya arrancado.
- **RF-61.4.3**: las claves de idempotencia se generan por ejecución (`e2e-f54-qr-…-$(date +%s)`,
  `e2e-f54-close-…-$(date +%s)`) para permitir repetición sin colisiones.
- **RF-61.4.4**: se preservan `access_events` y `qr_credentials` como auditoría (patrón `BLOCK 22`).

### RF-61.5: Trazabilidad
- **RF-61.5.1**: el bloque se documenta en `AGENTS.md` (tabla de fases → runner) como
  `F54 / BLOCK 42`.
- **RF-61.5.2**: cada aserción indica el requisito que cubre (F51 para el ciclo de QR, F42 para la
  ventana de entrada, F49/RF-47 para la salida, F41 para la atomicidad/dedup).
- **RF-61.5.3**: el bloque no introduce cambios de contrato de API (ver `contracts.md`, Fase 54).

### RF-61.6: No regresión
- **RF-61.6.1**: `bash bin/run-tests.sh` termina con **0 failures**; el nuevo bloque solo añade
  PASS o SKIP.
- **RF-61.6.2**: el bloque no degrada `health/deep` por su cuenta más allá del efecto real de
  `POST /stays/{id}/close` (encola `stay.closed` en `outbox_vb6`).

---

# Fase 55: Panel de aceptación manual `/pruebas` (dev tool)

**Motivo**: la batería E2E (F54/BLOCK 42) es automática y determinista, pero las pruebas que
requieren hardware real (escaneo físico del QR, apertura del relé, sensor de puerta, presencia
24G, switch) deben ejecutarse a mano. Faltaba una herramienta de campo para recorrerlas, anotar el
resultado de cada una y guardar corridas comparables hasta que todo quede en verde.

## RF-62: Panel de aceptación manual

### RF-62.1: Página y catálogo
- **RF-62.1.1**: debe existir una página pública (`GET /pruebas`, sin auth, coherente con
  `/dashboard` y `/simula`) que liste las **53 pruebas** del protocolo manual de PROTO2.
- **RF-62.1.2**: el catálogo vive versionado en `api/public/assets/acceptance-tests.json` con
  `blocks` y `tests` (campos `id`, `block`, `type`, `title`, `action`, `expected`, `evidence`);
  la página lo carga con `fetch` y muestra un estado de error si falta o está malformado.
- **RF-62.1.3**: cada prueba es marcable como **PASS / FAIL / N/A / Pendiente** con notas libres;
  `N/A` exige nota por defecto.

### RF-62.2: Progreso y navegación
- **RF-62.2.1**: la UI muestra el progreso global (contadores por estado y porcentaje), la tira de
  celdas por prueba, el bloque actual y la posición (`N/53`).
- **RF-62.2.2**: existen "siguiente pendiente", navegación anterior/siguiente, índice por bloques
  y salto directo a una prueba.
- **RF-62.2.3**: el estado se distingue **nunca solo por color** (icono + etiqueta + forma/patrón).
- **RF-62.2.4**: la página es usable en móvil (objetivos táctiles grandes, barra de veredictos fija)
  y en escritorio (índice lateral + detalle).

### RF-62.3: Captura de estado y criterio de cierre
- **RF-62.3.1**: cada prueba ofrece **📸 Capturar estado**, que adjunta a esa prueba un snapshot de
  `GET /api/v1/rooms/<room>/live` y `GET /api/v1/health/deep` (con `captured_at` y errores si son
  parciales).
- **RF-62.3.2**: el banner **TODO EN VERDE** aparece solo cuando `pending=0` y `fail=0`; por defecto
  `N/A` cuenta como verde (`config.naCountsAsGreen=true`), con modo estricto alternativo.

### RF-62.4: Persistencia y corridas
- **RF-62.4.1**: las corridas se guardan en `api/run/acceptance/<run-id>.json` (fuera de git) a
  través de `POST /dashboard-api/acceptance/save`; `run_id` saneado por whitelist
  `^[A-Za-z0-9_-]{1,64}$` y escritura atómica.
- **RF-62.4.2**: `GET /dashboard-api/acceptance/list` lista las corridas (metadatos y resumen) y
  `GET /dashboard-api/acceptance/get?id=` devuelve una corrida completa.
- **RF-62.4.3**: `DELETE /dashboard-api/acceptance/delete?id=` borra una corrida.
- **RF-62.4.4**: la UI autoguarda (debounce + indicador), permite reanudar una corrida en curso,
  cargar una anterior, exportar JSON/Markdown e imprimir.

### RF-62.5: No regresión
- **RF-62.5.1**: los endpoints existentes no cambian de contrato; las rutas nuevas son aditivas.
- **RF-62.5.2**: `bash bin/run-tests.sh` termina con **0 failures** con el nuevo `BLOCK 43`.
- **RF-62.5.3**: la lógica pura se cubre con `tests/Unit/acceptance-logic.test.js` (sin DOM/red/BD).

# Fase 56: La puerta del croquis sigue al sensor físico (Bug del panel)

**Motivo**: al escanear un QR válido, el panel abría la puerta del croquis en el mismo instante
del comando al relé (`access_events` `OPEN` OK), 5–7 s antes de que la puerta se abriera de
verdad (magneto `PROXIMITY OPEN`). El comando del relé no es apertura física: solo libera el
pestillo. Esto revoca la decisión de RF-57.5.1 (F48/TSK-F48-05).

## RF-63: Puerta visual = evidencia física

### RF-63.1: Al escanear el QR solo cambia el pestillo
- **RF-63.1.1**: al validar un QR, el croquis debe mantener la puerta **cerrada**; el único
  cambio visual de acceso es el **pestillo en verde** (y el toast de acceso concedido).
- **RF-63.1.2**: el comando de apertura (`access_events` `OPEN` OK) **no** debe alterar el
  estado visual de la puerta (arco/hoja) ni encender la bombilla por sí mismo.

### RF-63.2: La puerta se abre con el sensor de puerta
- **RF-63.2.1**: la puerta del croquis se abre **únicamente** con evidencia física:
  `iot_session.door_state = OPEN` (evento `PROXIMITY OPEN` aplicado) o el pulso anti-colapso
  derivado de un `PROXIMITY OPEN` real reciente (`DOOR_PULSE_HOLD_MS = 1200 ms`), que cubre
  `OPEN`+`CLOSED` colapsados en el mismo ciclo SSE.
- **RF-63.2.2**: la puerta vuelve a cerrada con `PROXIMITY CLOSED` (o al expirar el pulso si
  no llega el `CLOSED`).

### RF-63.3: Sin regresiones ni cuota
- **RF-63.3.1**: no cambian contratos de API (`/live`, SSE, `recent_events`, `recent_presence`),
  ni la coreografía del monigote, ni la regla de salida, ni las anomalías.
- **RF-63.3.2**: la decisión visual es una **función pura** testeable sin DOM/red/BD.
- **RF-63.3.3**: no consume cuota Tuya (opera sobre el push y el SSE existentes).
- **RF-63.3.4**: la regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

# Fase 57: Verificación de salida visible y coherente (Bug del panel)

**Motivo**: con el huésped dentro, al abrir y cerrar la puerta el panel se quedaba 4–5 s sin
reaccionar (sin timer) y después saltaba de dentro a verificando/fuera. Causas: el conteo de
salida solo existía si ya había `exit_deadline` (es decir, `presence = ABSENT`), y la ventana
interna esperaba un `PRESENT` fresco con un hold corto (6 s) que el radar (4–8 s entre eventos,
13–40 s para reportar ausencia) no cubría.

## RF-64: Ventana de verificación de salida visible

### RF-64.1: La verificación arranca al cerrar
- **RF-64.1.1**: tras un cierre de puerta con ciclo de salida acreditado (apertura posterior a
  `entry_confirmed_at`), el monigote debe pasar **inmediatamente** al umbral con `?`.
- **RF-64.1.2**: durante toda la ventana debe verse un **timer encima de la cabeza** del
  monigote, con independencia de que `presence_state` sea `PRESENT`, `ABSENT` o `UNKNOWN`.

### RF-64.2: Ventana prudencial
- **RF-64.2.1**: la ventana dura **20 s** por defecto, anclada en `last_close_at`
  (`DEFAULT_EXIT_VERIFY_SECONDS` en `assets/choreography.js`), nunca menos que
  `exit_guard_seconds + 3` para no contradecir guardas mayores por sala.
- **RF-64.2.2**: si durante la ventana llega un `PRESENT` nuevo tras el cierre, el `?` se
  mantiene hasta agotar la ventana (espera prudencial completa) y solo entonces el monigote
  vuelve dentro.
- **RF-64.2.3**: si la ventana se agota sin ausencia confirmada (presencia o desconocido), la
  verificación se cancela y el monigote vuelve dentro (`DENTRO`), sin residuos de episodio.

### RF-64.3: La ausencia corta la verificación
- **RF-64.3.1**: cuando el backend emite `exit_deadline` (`last_absent_since + exit_guard_seconds`),
  el timer pasa a ese deadline (manda sobre la ventana local).
- **RF-64.3.2**: al confirmar el dominio la salida (`stay.status = EXITED`), el timer se corta y
  el monigote sale fuera (`SALIDA_CONFIRMADA`); no se inventa la confirmación en el cliente.

### RF-64.4: Sin regresiones ni cuota
- **RF-64.4.1**: la verificación de **entrada** (`VERIFICANDO_ENTRADA`, RF-46.4) no cambia;
  tampoco la puerta/pestillo (RF-63), la luz, las anomalías ni la regla de salida del backend.
- **RF-64.4.2**: no cambian contratos de API; la lógica nueva es **pura y testeable** sin
  DOM/red/BD; no consume cuota Tuya.
- **RF-64.4.3**: la regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

# Fase 58: Orden por milisegundos de los eventos de sensor (Bug del panel)

**Motivo**: con el huésped dentro, al abrir y cerrar la puerta, el croquis mostraba a veces el
cierre 4–5 s tarde. El pipeline es rápido (0,1–1,3 s) y el panel pinta de `door_state`; la causa
es que Tuya entrega el sello del dispositivo en milisegundos (`status[].t`) pero el pipeline lo
**truncaba a segundos** y comparaba a segundos, por lo que OPEN+CLOSED del mismo segundo se
ordenaban por llegada/lock (no por ocurrencia) y el OPEN podía aplicarse **después** del CLOSED,
dejando `door_state=OPEN` tras un cierre físico hasta el siguiente evento (3–5 s).

## RF-65: Orden por ocurrencia con precisión de milisegundos

### RF-65.1: Conservación del sello del dispositivo
- **RF-65.1.1**: `occurred_at` de un evento real de Tuya debe conservar los milisegundos del
  sello `status[].t` (13 dígitos); un sello en segundos (10 dígitos) se acepta como fallback.
- **RF-65.1.2**: `presence_events.occurred_at` e `iot_sessions.last_door_event_at` /
  `last_presence_event_at` (ya `DATETIME(3)`) deben almacenar la fracción; sin migración.

### RF-65.2: Decisión por ms
- **RF-65.2.1**: `SensorEventDecision::decide()` debe comparar `occurred_at` en **milisegundos**:
  un evento con ms anterior al último aplicado del mismo sensor es `stale` aunque esté en el
  mismo segundo (p. ej. OPEN llegado tarde tras CLOSED).
- **RF-65.2.2**: El `fingerprint` lógico (`sha1(room|sensor|value|segundo)`) se mantiene a
  segundos para conservar la idempotencia de reenvíos; la igualdad de ms + mismo valor sigue
  siendo `duplicate`.
- **RF-65.2.3**: Sellos convertidos a MySQL (auditoría y estado de sesión) deben preservar la
  fracción; los parsers aceptan ISO-8601 con `.sss`.

### RF-65.3: No regresión
- **RF-65.3.1**: No cambian contratos de forma, rutas, códigos ni la lógica de puerta/presencia,
  la coreografía del panel (F56/F57), la regla de salida, la luz ni las anomalías.
- **RF-65.3.2**: Los eventos simulados (`/sim/*`, `provider=SIMULATED`) y las estancias no se
  ven afectados; la lógica es **pura y testeable**.
- **RF-65.3.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**,
  con un caso nuevo que reproduce la llegada invertida del mismo segundo.

# Fase 59: Un QR nuevo limpia el ciclo anterior (Bug del panel)

**Motivo**: tras una prueba completa (salida confirmada, monigote fuera), al generar un nuevo QR
el monigote saltaba dentro. La salida deja `rooms.cooldown_until = +20 s` (anti-reentrada) y
marcas IoT del ciclo anterior; la creación de QR (`/dashboard-api/qr-test/create` y la emisión
real `POST /api/v1/qr`) **no limpiaba** ni el cooldown ni el estado IoT. La coreografía evalúa
`cooldown && (OCCUPIED || RESERVED)` antes del grupo QR → `ANTI_REENTRADA` (monigote `INSIDE`).
Además, tras una salida el panel no muestra QR activo (`qr_status` solo considera estancias
RESERVED/OCCUPIED), por lo que el único botón visible es "➕ Crear QR": la UI empujaba a la ruta
sin reset.

## RF-66: La emisión de un QR nuevo parte de un ciclo limpio

### RF-66.1: Limpieza al crear/emitir
- **RF-66.1.1**: Al crear un QR nuevo (panel de pruebas `POST /dashboard-api/qr-test/create` y
  emisión real `POST /api/v1/qr`), la habitación debe quedar sin cooldown heredado
  (`rooms.cooldown_until = NULL`).
- **RF-66.1.2**: El estado IoT heredado del ciclo anterior debe quedar neutro:
  `door_state`/`presence_state = UNKNOWN` y `last_open_at`, `last_close_at`,
  `last_absent_since`, `last_door_event_at`, `last_presence_event_at`, `last_door_value` y
  `last_presence_value` a `NULL`. La limpieza es **idempotente** y compartida por ambos flujos.
- **RF-66.1.3**: No se crean/alteran estancias, deudas ni credenciales por la limpieza; cada
  flujo conserva sus guardas (`404`/`409`/`422` en el panel de pruebas, `room_busy` en la
  emisión real) y su respuesta sin cambios de forma.

### RF-66.2: Efecto en panel y validación
- **RF-66.2.1**: Tras generar un QR nuevo no debe mostrarse `ANTI_REENTRADA` por el ciclo
  anterior; el panel debe representar el estado del QR nuevo (p. ej. `QR_DISPONIBLE`, fuera).
- **RF-66.2.2**: El QR nuevo debe poder escanearse sin el rechazo `room_cooldown` provocado por
  el ciclo anterior.

### RF-66.3: No regresión
- **RF-66.3.1**: No se altera la semántica de `ANTI_REENTRADA` en la coreografía, ni F56/F57/F58,
  ni la regla de salida, la luz, las anomalías o el resto de endpoints.
- **RF-66.3.2**: La limpieza es una pieza **única y compartida** (interfaz + implementación PDO)
  usada por el panel de pruebas (crear/reset) y por la emisión real; sin SQL duplicado divergente.
- **RF-66.3.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**, con
  un caso que ensucia cooldown + IoT y verifica la limpieza al crear el QR (panel y real).

# Fase 60–F66: Almacén de bebidas — tipo `AlmacenBebidas`, cámaras IP y panel `/almacen`

**Motivo**: se quiere controlar un almacén de bebidas con acceso por QR de empleado y evidencia
en vídeo de cada entrada/salida. El sistema ya modela habitaciones, packs de dispositivos,
empleados con QR propio, permisos rol→tipo de habitación, sensores de puerta/presencia y un
pipeline IoT. Falta: un tipo de habitación de almacén, un dispositivo **cámara IP con subtipo**
(EXTERIOR/INTERIOR), **permisos por empleado**, el **registro de visitas con sus vídeos** y un
panel único en `/almacen`.

**Decisiones aprobadas** (2026-09-30): cámaras IP estilo `reconocimientoFacial` (RTSP); directo
con **go2rtc + WebRTC**; retención por defecto **1 día** (pruebas) / sin borrado en real;
permisos **rol + excepción por empleado (la excepción manda)**; panel **público en LAN**;
entrega de esta fase = **especificaciones**.

## RF-67: Tipo de habitación AlmacenBebidas y pack
- **RF-67.1**: Debe existir un tipo de habitación `ALMACEN_BEBIDAS` (código único) con nombre
  "Almacén de bebidas", reutilizando `room_types` (misma validación de código/ventanas).
- **RF-67.2**: El tipo define dos ventanas nuevas: `warehouse_confirm_seconds` (X, por defecto
  **40**) y `warehouse_exterior_margin_seconds` (M, por defecto **5**), validadas de forma pura
  (X ≥ 10 y ≤ 600; M ≥ 0 y ≤ 60).
- **RF-67.3**: Una habitación de tipo AlmacenBebidas es una `rooms` normal (estado, `pack_id`,
  cooldown, QR de huésped/empleado) y recibe un pack de dispositivos, sin campos especiales.
- **RF-67.4**: Debe poder crearse un pack de almacén con `RPI`, `LOCK`, `PROXIMITY`, `PRESENCE`,
  `SWITCH` y **2× `CAMERA`** (una EXTERIOR y una INTERIOR).

## RF-68: Dispositivo cámara IP y subtipo
- **RF-68.1**: `devices.kind` admite `CAMERA`; `Device::KIND_CAMERA` y `Device::allKinds()` lo
  incluyen y `DeviceService::validateKind()` lo acepta.
- **RF-68.2**: La cámara tiene **subtipo de posición** `EXTERIOR` o `INTERIOR`
  (`devices.subtype`), que determina **en qué momento se activa**; un valor distinto se rechaza.
- **RF-68.3**: La conexión RTSP (`rtsp://…`) y flags (`enabled`, `record_enabled`) se guardan en
  `devices.meta_json`, editables desde el panel; **nunca en git** (las URLs contienen credenciales).
- **RF-68.4**: Un pack puede tener más de una cámara
  (`uniq_devices_external(kind, external_id)` lo permite).
- **RF-68.5**: Las cámaras **no** consumen cuota Tuya ni entran en el pipeline ESP32/Tuya: no se
  añaden a `DEVICE_KIND_ESP32`/`DEVICE_KIND_TUYA`, a los pull-kinds, a `TRACKED_KINDS`/
  `RESYNC_KINDS` del consumer Pulsar ni al heartbeat.

## RF-69: Permisos de acceso (rol + excepción por empleado)
- **RF-69.1**: Sin excepción, la decisión es la existente `worker_role_room_types`
  (rol→tipo de habitación: concedido / denegado).
- **RF-69.2**: Se puede registrar una **excepción por empleado** (`worker_room_overrides`) con
  efecto `ALLOW` o `DENY` sobre un tipo de habitación; `UNIQUE(worker_id, room_type_id)`.
- **RF-69.3**: **La excepción del empleado manda sobre su rol**: `ALLOW` añade acceso aunque el
  rol no lo conceda; `DENY` lo quita aunque el rol sí lo conceda.
- **RF-69.4**: La política se aplica en la validación del QR de empleado (`WorkerQrService`)
  **antes** de abrir la puerta; el rechazo conserva el código/motivo existente `access_denied`.
- **RF-69.5**: El panel `/almacen` permite consultar y editar permisos de rol y de empleado.
- **RF-69.6**: La política es pura y testeable (`WarehouseAccessPolicy`); sin excepción el
  comportamiento es idéntico al actual (retrocompatible).

## RF-70: Visitas al almacén
- **RF-70.1**: Cada ciclo de acceso genera una `warehouse_visit` documentada con: empleado (si
  hubo QR), disparador (`QR`/`DOOR`/`PRESENCE`), hora de QR, entrada confirmada, salida y
  resultado (`ENTERED`/`NO_SHOW`/`ANONYMOUS`/`DENIED`).
- **RF-70.2**: La visita agrupa sus grabaciones por cámara y por episodio
  (`ENTRY`/`EXIT`/`PRESENCE`).
- **RF-70.3**: Las visitas son consultables y filtrables por empleado, fecha y resultado.
- **RF-70.4**: Un acceso denegado por permisos se registra como intento `DENIED` con motivo,
  **sin** abrir puerta ni iniciar grabación.
- **RF-70.5**: Una visita `NO_SHOW` (QR/door sin presencia en X) queda documentada con la
  evidencia exterior (caso QR) o sin vídeo (caso door), según RF-71.

## RF-71: Motor de grabación (casos de uso)
**Señales**: `QR_OK`, `DOOR_OPEN`, `DOOR_CLOSE`, `PRESENT`, `ABSENT`. **Ventanas**: X =
`warehouse_confirm_seconds` (40 s), M = `warehouse_exterior_margin_seconds` (5 s).
- **RF-71.1**: QR válido → se inician **ambas** cámaras (episodio `ENTRY`) y arranca la ventana X
  (sin presencia todavía).
- **RF-71.2**: Si en X **no** hay presencia interior → se para y **descarta** la grabación
  INTERIOR; la EXTERIOR **se conserva** (hasta cierre de puerta + M) como evidencia del intento.
  Resultado `NO_SHOW`.
- **RF-71.3**: Si en X **hay** presencia → la entrada se consolida (`ENTERED`) y se sigue grabando
  hasta la salida.
- **RF-71.4**: La puerta abre **sin** QR → se inician ambas; si en X no hay presencia se paran y
  **descartan las dos**. Se refleja como visita (y anomalía `DoorOpenWithoutQr` ya existente).
- **RF-71.5**: Se detecta **presencia sin grabación activa** (p. ej. puerta que quedó abierta de un
  ciclo anterior) → se inician ambas (episodio `PRESENCE`).
- **RF-71.6**: Tras haber habido presencia, al perderse (`ABSENT`): **INTERIOR para ya**;
  **EXTERIOR para M segundos después**; se cierra la visita (`exited_at`).
- **RF-71.7**: Orden por **milisegundos** (F58) y deduplicación de señales (fingerprint);
  los eventos simulados (`/sim`, `provider=SIMULATED`) son soportados.
- **RF-71.8**: La decisión es **pura y testeable** (`WarehouseRecordingDecision`); el servicio
  **ignora** habitaciones cuyo tipo no sea `ALMACEN_BEBIDAS` (no afecta al flujo de huésped).

## RF-72: Directo con go2rtc
- **RF-72.1**: go2rtc se instala como servicio `systemd` y mantiene un stream por cámara a partir
  de su `meta_json.rtsp_url`.
- **RF-72.2**: El panel muestra el directo de ambas cámaras (EXTERIOR/INTERIOR) con indicador de
  grabación por cámara.
- **RF-72.3**: La sincronización de streams con go2rtc ocurre al crear/editar/borrar cámaras y en
  el arranque; **las URLs RTSP no se escriben en logs**.
- **RF-72.4**: El directo es **bajo demanda** (solo mientras hay panel abierto); sin espectadores
  no se decodifica vídeo.

## RF-73: Recorder y retención
- **RF-73.1**: Un daemon `systemd` (`warehouse-recorder`) arranca/para `ffmpeg` por cámara según el
  motor; graba MP4/H.264 en `.tmp` y **renombra al cerrar limpio** (patrón `reconocimientoFacial`).
- **RF-73.2**: El descarte borra el parcial/fichero y marca `DISCARDED`; un error marca `FAILED`
  con motivo; nunca se deja un `.tmp` huérfano.
- **RF-73.3**: Retención configurable en `system_settings` (`warehouse.retention_days`, por defecto
  **1** en pruebas; `0`/negativo = **sin borrado automático**, entorno real).
- **RF-73.4**: Los clips se sirven con soporte **HTTP Range** (seek) y **miniatura** (poster).
- **RF-73.5**: Todo es local; **cero cuota Tuya** y sin dependencia de la nube para grabar.

## RF-74: Panel `/almacen`
- **RF-74.1**: `GET /almacen` sirve una **página única** (una sola vista, sin secciones),
  pública en LAN, servida por el mismo PHP (patrón de `/dashboard`).
- **RF-74.2**: La página muestra: estado del almacén (libre/ocupado), visita activa (empleado y
  tiempo dentro), directo de las 2 cámaras, visitas con sus vídeos de entrada/salida, permisos y
  controles.
- **RF-74.3**: Estado en vivo por **SSE propio** (`/almacen-api/event-stream`) con reconexión y
  fallback a polling; nunca queda en polling permanente.
- **RF-74.4**: Interfaz **sencilla y responsiva**; en MVP LAN **sin login**.
- **RF-74.5**: Endpoints `/almacen-api/*` públicos con forma estable: `state`, `visits`,
  `visits/{id}`, `recordings/{id}/video|poster`, `cameras` (CRUD), `access`, `door/open`,
  `event-stream`.
- **RF-74.6**: Los vídeos de una visita se ven **juntos** (entrada y salida) desde el mismo panel.

## RF-75: Brainstorm — qué más ver/controlar (deseable, no bloqueante)
Requisitos **deseables/futuros** para el mismo panel (lista ampliable):
- **RF-75.1**: Ocupación en vivo, tiempo dentro, última entrada/salida, aforo.
- **RF-75.2**: Métricas: visitas/día, duración media, horas punta, empleado más frecuente.
- **RF-75.3**: Alertas: puerta abierta demasiado, presencia sin QR, cámara offline, grabación
  fallida, retención/espacio en disco.
- **RF-75.4**: Buscar/filtrar visitas (empleado, fecha, resultado) y exportar CSV.
- **RF-75.5**: Miniatura (snapshot) por visita y descarga de clips.
- **RF-75.6**: Historial de accesos denegados con motivo.
- **RF-75.7**: Matriz de permisos rol × empleado editable.
- **RF-75.8**: Salud de cámaras/go2rtc/recorder y uso de disco.
- **RF-75.9**: Abrir puerta, forzar grabación y marcar incidencia.
- **RF-75.10**: Selector de varios almacenes si hubiera más habitaciones del tipo.
- **RF-75.11**: (Futuro) inventario de bebidas, temperatura, audio bidireccional si la cámara lo
  permite.

## RF-76: No regresión y pruebas
- **RF-76.1**: No se alteran rutas, códigos ni campos existentes; el tipo y los permisos nuevos
  son **retrocompatibles** (sin excepción = comportamiento actual).
- **RF-76.2**: Tests unitarios puros (decisión de grabación, política de acceso, validación de
  subtipo) + **BLOCK 44** del runner (HTTP/BD).
- **RF-76.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

---

# Fase 67: Croquis en vivo del almacén en `/almacen` (RF-77)

**Motivo**: el panel `/almacen` muestra el directo de las cámaras, las visitas y los permisos,
pero no hay una representación visual inmediata del estado físico de la sala. Se quiere un
**croquis compacto y simple** (no el plano detallado del `/dashboard`) que permita ver de un
vistazo si la puerta está abierta, si hay alguien dentro, la luz y las cámaras. Debe integrarse
en el panel existente **sin añadir secciones nuevas**.

## RF-77: Croquis en vivo del almacén
- **RF-77.1**: El panel `/almacen` muestra un **croquis compacto en vivo**, integrado dentro de la
  sección existente **"Directo"** (junto a las cámaras), **sin crear secciones nuevas**. El croquis
  representa: puerta abierta/cerrada, persona dentro/fuera, luz (switch) y cámaras
  (EXTERIOR/INTERIOR, con indicador de grabación).
- **RF-77.2**: El croquis incluye **etiquetas de texto** (p. ej. `PUERTA ABIERTA`, `PRESENTE`,
  `VACÍO`, `LUZ ON/OFF`) y la **última entrada/salida** (`last_open_at`/`last_close_at`), de modo
  que el estado no dependa solo del color.
- **RF-77.3**: `GET /almacen-api/state` expone un bloque **aditivo** `live` con
  `door_state`, `presence_state`, `switch_state`, `last_open_at`, `last_close_at` y
  `last_absent_since` de la sala `ALMACEN_BEBIDAS`, leídos de `iot_sessions` y del
  `devices.meta_json.switch_state` del `SWITCH`. **No se altera ningún campo existente.**
- **RF-77.4**: El SSE `/almacen-api/event-stream` incluye el bloque `live` en su fingerprint, de
  modo que un cambio de puerta/presencia/luz se empuja sin recargar la página.
- **RF-77.5**: La puerta del croquis sigue la **regla F56** (`Choreography.resolveDoorOpen`): se
  abre **solo** con el sensor físico `PROXIMITY` (más pulso anti-colapso derivado de
  `last_open_at`); el comando del relé **no** la abre.
- **RF-77.6**: El croquis es **responsivo** (columna en móvil, lado a lado en escritorio) y
  **accesible**: texto además de color, `role="img"` con `<title>/<desc>`, y respeta
  `prefers-reduced-motion`.
- **RF-77.7**: **No regresión**: no se alteran rutas, códigos ni campos existentes de
  `/almacen-api/*` ni `/api/v1/*`; la regresión completa (`bash bin/run-tests.sh`) termina con
  **0 failures** y un **BLOCK 45** nuevo.

---

# Fase 68: Reproducción de visitas en `/almacen` (RF-78)

**Motivo**: el panel permite ver los clips de una visita, pero no **reconstruir visualmente** lo
que ocurrió. Se quiere poder pulsar **"Reproducir visita"** y ver, sincronizado, al monigote
del croquis escaneando el QR, cruzando la puerta, permaneciendo dentro (con el tiempo dentro
avanzando) y saliendo, mientras el reloj de la visita avanza y las cámaras reproducen sus
grabaciones. Debe ser lo más visual y entendible posible y **no crear secciones nuevas**.

## RF-78: Reproducción de una visita
- **RF-78.1**: Cada visita del listado ofrece una acción **"Reproducir visita"** que activa el
  **modo reproducción** en la sección existente **"Directo"** (croquis + cámaras), sin secciones
  nuevas.
- **RF-78.2**: En modo reproducción, el croquis **anima al monigote** según los hitos de la
  visita: acercamiento al lector, **escaneo del QR**, cruce de la puerta (puerta abierta),
  **estancia dentro** (halo y luz) y salida. El croquis incorpora un **lector QR** junto a la
  puerta.
- **RF-78.3**: Entre el croquis y las cámaras se muestra una **banda de tiempo** con: reloj de la
  **hora real** de la visita (`HH:MM:SS`), hora de **entrada** y **salida**, **contador de tiempo
  dentro** y una **barra con marcadores** (QR · Entrada · Salida) navegable.
- **RF-78.4**: Las **cámaras** (EXTERIOR/INTERIOR) reproducen en modo reproducción los clips
  guardados de la visita, **sincronizados** con el reloj maestra. Sin grabación en un tramo se
  muestra un aviso ("sin grabación").
- **RF-78.5**: Controles: **play/pausa**, **búsqueda** (scrub) y **velocidades 1×/2×/4×/8×**; botón
  **"Volver en vivo"** que restaura el panel en directo.
- **RF-78.6**: Visitas **sin grabaciones** (p. ej. `NO_SHOW` o cámaras desactivadas) se reproducen
  igualmente con croquis + reloj; las cámaras muestran "sin grabación".
- **RF-78.7**: `GET /almacen-api/visits/{id}` añade **aditivamente** `requested_at` a cada
  `recording` (origen de sincronización). No cambia ningún campo ni ruta existente.
- **RF-78.8**: La lógica de reconstrucción es **pura y testeable** (`visit-playback.js`): construye
  la línea de tiempo y resuelve el fotograma por instante sin DOM ni red.
- **RF-78.9**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 46** nuevo.

---

# Fase 69: Vista en directo y encendido de cámaras en `/almacen` (RF-79)

**Motivo**: al reproducir una visita o si las cámaras están apagadas, no hay una forma directa y
visible de volver al **estado actual** de la sala. Se quiere un botón superior **"Ver en directo"**
que muestre el croquis con el estado real de los sensores (presencia, puerta, posición del
monigote) y las cámaras en directo, **encendiendo las cámaras** si están apagadas.

## RF-79: Vista en directo y encendido de cámaras
- **RF-79.1**: La cabecera del panel `/almacen` ofrece un botón **"Ver en directo"**.
- **RF-79.2**: Al pulsarlo, si había una **reproducción** activa se cierra y se muestra la vista
  en vivo: el croquis con el **estado actual** (presencia, puerta abierta/cerrada y **posición del
  monigote según los sensores**) y las cámaras en directo.
- **RF-79.3**: Si alguna cámara está **apagada** (`devices.meta_json.enabled = false`), el botón
  la **enciende** (`enabled=true`) y **sincroniza go2rtc** para que el directo funcione. Reutiliza
  `PATCH /almacen-api/cameras/{id}` y `POST /almacen-api/cameras/sync` (sin rutas nuevas).
- **RF-79.4**: El botón refleja su estado (**en directo** / **cámaras apagadas**); si hay cámaras
  apagadas, la sección "Directo" muestra un aviso con la acción de encender.
- **RF-79.5**: El botón **no** altera `record_enabled` (encender el directo no cambia la política
  de grabación).
- **RF-79.6**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 47** nuevo.

---

# Fase 70: Directo de cámaras por MJPEG en `/almacen` (RF-80)

**Motivo**: el iframe de go2rtc (`http://…:1984/stream.html`) se ve **negro** porque el puerto
1984 **no está abierto en el firewall** (ufw) y WebRTC/MSE no es fiable. El proyecto de
**reconocimiento facial** ya resuelve esto con un servidor **MJPEG** propio (un `ffmpeg` por
cámara, `multipart/x-mixed-replace`) mostrado en el navegador con un simple `<img>`. Se replica
ese enfoque en el panel `/almacen`.

## RF-80: Directo de cámaras por MJPEG
- **RF-80.1**: Un **servidor MJPEG** propio (`api/bin/cameras-live.js`) sirve cada cámara del
  almacén como `multipart/x-mixed-replace` a partir de su RTSP, con **un único `ffmpeg` por
  cámara compartido** entre espectadores y parada en reposo (idle).
- **RF-80.2**: El servidor escucha en **loopback** (`127.0.0.1`, puerto configurable, por defecto
  `8086`) y se expone al navegador por **proxy Apache** (`/almacen-live`), usando un puerto ya
  abierto (443/80). **No** se abre ningún puerto nuevo en el firewall.
- **RF-80.3**: El servidor se supervisa con **systemd** (`cerraduras-cameras-live.service`,
  `Restart=always`) e integra en `start-all.sh`/`stop-all.sh`.
- **RF-80.4**: `GET /almacen-api/state` (y `/almacen-api/cameras`) exponen **aditivamente**
  `mjpeg_url` por cámara, construido desde `CAMERAS_LIVE_BASE_URL`.
- **RF-80.5**: El panel `/almacen` muestra el directo con un **`<img>`** apuntando a `mjpeg_url`;
  si una cámara no responde, muestra **"sin señal"** sin romper el resto. Si `mjpeg_url` no está
  configurado, se conserva el iframe de go2rtc como **fallback**.
- **RF-80.6**: La lista de cámaras del servidor MJPEG se refresca periódicamente desde la API
  local (`/almacen-api/state` + `/almacen-api/cameras`), solo cámaras **habilitadas**; no se
  registran credenciales RTSP en logs.
- **RF-80.7**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 48** nuevo.

---

# Fase 71: Presencia real del almacén y frescura de señal (RF-81 / RF-82)

**Motivo**: en la sala `ALMACEN_BEBIDAS` (PROTO2) el croquis del panel `/almacen` no muestra al
monigote dentro aunque el sensor de presencia 24G sí detecta gente. Los eventos `PRESENT` llegan
por push, pero la credibilidad F48 (`no_context`) los descarta porque la sala no tiene `stays`/QR;
`iot_sessions.presence_state` queda en `ABSENT`. Además, cuando el sensor de puerta deja de
empujar, el croquis afirma `PUERTA CERRADA` con datos antiguos en lugar de indicar "sin datos".
La puerta física reporta CERRADA en Tuya (incidencia de montaje/sensor, fuera de alcance del
software): el panel debe reflejarlo con honestidad y marcar la señal como no fresca.

## RF-81: Presencia real del almacén
- **RF-81.1**: Los eventos `PRESENT` del sensor `PRESENCE` (provider TUYA) en salas
  `ALMACEN_BEBIDAS` son **siempre creíbles**: no se les aplica el filtro de contexto F48
  (`entryWindowActive`/`insideNoExitCycle`) pensado para habitaciones con estancia.
- **RF-81.2**: El croquis muestra al **monigote dentro** cuando `presence_state = PRESENT`, aunque
  no exista una visita de almacén (QR/puerta) activa.
- **RF-81.3**: Los eventos de presencia se propagan al motor de grabación
  (`WarehouseRecordingDecision`: `EV_PRESENT`/`EV_ABSENT`), de modo que un ciclo iniciado por
  presencia es posible.
- **RF-81.4**: En salas `ALMACEN_BEBIDAS` **no** se generan anomalías de huésped (p. ej. A2
  `presence_without_stay`) por la presencia normal del almacén.
- **RF-81.5**: El comportamiento F48 de las habitaciones de huésped **no cambia**.

## RF-82: Frescura de la señal en el croquis
- **RF-82.1**: `GET /almacen-api/state` expone **aditivamente** en `live`
  `door_age_seconds` y `presence_age_seconds`, calculados desde el último evento **recibido** por
  sensor (`presence_events.received_at`); `null` si no hay evento previo.
- **RF-82.2**: El croquis trata la puerta como **"sin datos"** (no como `CERRADA`) cuando la edad
  de la señal supera un umbral de frescura (`DOOR_STALE_SECONDS`). *(Derogado por RF-83.2, F72.)*
- **RF-82.3**: El SSE `/almacen-api/event-stream` incluye los nuevos campos en su fingerprint.
- **RF-82.4**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 49** nuevo.

---

# Fase 72: Estado persistente de la puerta y resync periódico (RF-83 / RF-84)

**Motivo**: el sensor de puerta MC400D es **edge-triggered**: solo emite al abrir/cerrar. Por eso
un estado `OPEN` (o `CLOSED`) es la **última verdad conocida** y debe permanecer hasta que llegue el
evento contrario; no debe caducar a "sin datos" por el mero paso del tiempo (RF-82.2 resultó
incorrecto). Como contrapartida, si un push se pierde (hueco real observado 09:19–10:20), el estado
se queda congelado en el valor anterior; se añade un **resync REST periódico** del sensor de puerta
para recuperar transiciones perdidas.

## RF-83: El croquis conserva el último estado de puerta conocido
- **RF-83.1**: El chip/estado de puerta del croquis se decide **solo** por el último estado de
  dominio: `OPEN` → `PUERTA ABIERTA` (regla F56), `CLOSED` → `PUERTA CERRADA`.
- **RF-83.2**: El croquis muestra `PUERTA SIN DATOS` **únicamente** cuando nunca hubo estado
  (`door_state` ausente/`UNKNOWN`). La antigüedad de la señal (`door_age_seconds`) **no** degrada
  el chip; queda como dato de diagnóstico.
- **RF-83.3**: El croquis de presencia no cambia: `PRESENT` pinta al monigote dentro.

## RF-84: Resync REST periódico del sensor de puerta  *(DEROGADO por RF-87, F74)*
- **RF-84.1**: El consumer Pulsar sondea por REST (`GET /devices/{id}/status`) solo el sensor
  **PROXIMITY** del almacén cada `CONSUMER_DOOR_RESYNC_MS` (por defecto `600000` ms = 10 min),
  además del resync puntual al (re)conectar el WS.
- **RF-84.2**: El contador de rate-limit del resync periódico es **independiente** del de
  `ws-open`, para no suprimir el resync tras una reconexión.
- **RF-84.3**: El sondeo periódico respeta el **presupuesto de cuota** compartido
  (`api/run/tuya-quota.json`): si el presupuesto horario/diario está agotado, no sondea.
- **RF-84.4**: El resync reenvía el estado por el webhook, de modo que un `OPEN`/`CLOSED` perdido
  se recupera y `door_age_seconds` se refresca. Sin rutas nuevas ni llamadas a Tuya desde el panel.
- **RF-84.5**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 50** nuevo.

---

# Fase 73: Tope de duración de grabaciones en pruebas y purga del almacén (RF-85 / RF-86)

**Motivo**: en pruebas (`cerraduras.duckdns.org`) las grabaciones de `/almacen` pueden durar toda
la estancia: el motor solo detiene al cambiar de estado y una presencia ruidosa prolonga el clip.
Observado: 22 clips = 912 MB y subiendo. Hasta pasar a producción se limita cada grabación a 1
minuto y se añade una purga total de la sala.

## RF-85: Tope configurable de duración de grabación
- **RF-85.1**: El recorder detiene y **finaliza como `SAVED`** toda grabación en estado
  `RECORDING` cuya `started_at` supere `WAREHOUSE_MAX_RECORDING_SECONDS`.
- **RF-85.2**: El tope aplica por igual a `EXTERIOR` e `INTERIOR`; cada episodio produce como
  máximo un clip acotado (no se encadena hasta que el motor cambie de estado).
- **RF-85.3**: `WAREHOUSE_MAX_RECORDING_SECONDS=0` o ausente = **sin límite** (valor de
  producción). Se lee de `.env`; por defecto `0`.
- **RF-85.4**: La finalización reutiliza el camino existente (`stop_requested` → renombrado,
  póster y `duration_s`); los clips acotados no se marcan como `FAILED`.

## RF-86: Purga total de grabaciones y visitas del almacén
- **RF-86.1**: Existe una herramienta de mantenimiento que elimina, para una sala
  `ALMACEN_BEBIDAS` (o todas), las filas de `camera_recordings`, `warehouse_visits` y
  `warehouse_state`, y los ficheros bajo `data/cameras/<room_id>/`.
- **RF-86.2**: La herramienta solo borra ficheros dentro de `data/cameras/` (anti path-traversal)
  y detiene antes las grabaciones activas para no dejar procesos ffmpeg huérfanos.
- **RF-86.3**: **No regresión**: no se alteran rutas, códigos ni campos de la API existente; la
  regresión completa termina con **0 failures** y un **BLOCK 51** nuevo.
---

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

**Motivo**: la cuenta de Tuya se factura por llamadas a la API. Cualquier sondeo REST **periódico**
(el resync de puerta de RF-84) gasta créditos de forma continua sin que el usuario lo controle. La
recepción de sensores debe depender **solo de los push del Message Service de Tuya** (sin cuota);
las consultas REST quedan reservadas a acciones explícitas del operador (cargar el panel, pulsar
"Comprobar dispositivos", calibración) y, como máximo, al resync puntual que ya existía al
(re)conectar el WS. Se elimina el resync periódico introducido en F72.

## RF-87: Sin polling periódico de cuota Tuya
- **RF-87.1**: Ningún proceso consulta la API REST de Tuya mediante un temporizador (`setInterval`)
  que consuma cuota. Se elimina el resync periódico del sensor de puerta.
- **RF-87.2**: El estado de puerta y presencia llega por **push** (consumer Pulsar → webhook) y se
  conserva como último estado conocido (RF-83). No se refresca por sondeo temporal.
- **RF-87.3**: Se mantiene **solo** el resync puntual al (re)conectar el WS (comportamiento previo
  a F72), que no es periódico.
- **RF-87.4**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y el **BLOCK 50** actualizado.

---

# Fase 75: Refresco de sensores del almacén bajo demanda (RF-88 / RF-89 / RF-90)

**Motivo**: la puerta del almacén aparecía "cerrada/sin datos" estando físicamente abierta porque la
batería E2E (`run-tests.sh`, BLOCK 42) borra `iot_sessions` y `presence_events` de PROTO2 (la sala
del almacén), y el sensor MC400D es edge-triggered: al seguir abierta no reemite, así que el sistema
no puede re-aprender el estado sin una relectura. Además, la presencia del 24G se mostraba con
`move` (movimiento del pasillo), generando monigote dentro sin nadie. Se resuelve sin ningún sondeo
periódico: una lectura puntual al abrir el panel (con cooldown) y un botón manual, y presencia
estricta.

## RF-88: Refresco de sensores bajo demanda (sin cuota periódica)
- **RF-88.1**: `POST /almacen-api/sensors/refresh` (público LAN, como el resto de `/almacen-api`)
  realiza **una** lectura REST del sensor de puerta (`PROXIMITY`) de la sala y la aplica al estado
  de dominio por la ingesta existente (`TuyaSensorIngress` + `IotSessionService`).
- **RF-88.2**: La lectura respeta el **presupuesto/backoff** compartido de Tuya
  (`api/run/tuya-quota.json`) y **nunca** se ejecuta por temporizador; solo por petición del panel.
- **RF-88.3**: Existe un **cooldown** en servidor (`ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS`, por
  defecto `1800`) por dispositivo de puerta, persistido en `devices.meta_json.status_probed_at`. Si
  está vigente, responde `throttled` sin gastar crédito.
- **RF-88.4**: El panel `/almacen` realiza **una** lectura al abrirse (tras conectar el SSE) y
  ofrece un botón **"Actualizar estado"** que fuerza la lectura. La respuesta se aplica al croquis.
- **RF-88.5**: La ruta es **aditiva**; no se alteran rutas, códigos ni campos existentes.

## RF-89: Presencia estricta del almacén (solo `presence`, no `move`)
- **RF-89.1**: En salas `ALMACEN_BEBIDAS`, un evento `PRESENT` de presencia solo es creíble si
  `tuya_raw_val === 'presence'`; los `move` se auditan como `no_context` y **no** cambian el estado.
- **RF-89.2**: `ABSENT` (`none`) se sigue aplicando siempre.
- **RF-89.3**: Se mantiene el resto del comportamiento de F48 para habitaciones de huésped.

## RF-90: La regresión no borra el estado del almacén
- **RF-90.1**: `run-tests.sh` (BLOCK 42, E2E PROTO2) **no** borra `presence_events` ni
  `iot_sessions` de una sala `ALMACEN_BEBIDAS`: guarda y restaura la fila `iot_sessions` y conserva
  el historial de eventos.
- **RF-90.2**: **No regresión**: la regresión completa termina con **0 failures** y un **BLOCK 52**
  nuevo.

---

# Fase 76: Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

**Motivo**: el sensor 24G reporta `presence` (no solo `move`) con el almacén vacío, y como F71/F75
la hacían siempre creíble, creaba visitas falsas (`entry_trigger=PRESENCE`) que a su vez
"justificaban" la presencia. Con la puerta abierta el sensor ve el pasillo por el hueco. Se ancla la
presencia al ciclo de puerta (F48 aplicado al almacén) y se impide que la propia presencia ancle la
estancia, **sin ningún sondeo periódico**.

## RF-91: Contexto de puerta para la presencia del almacén
- **RF-91.1**: En `ALMACEN_BEBIDAS`, un `PRESENT` (con `tuya_raw_val="presence"`) solo es creíble si
  hay contexto de ciclo de puerta: apertura/cierre reciente dentro de `presence_entry_window_seconds`
  (entrada en curso) **o** una visita ENTRADA con trigger `DOOR`/`QR` y sin apertura posterior
  (huésped dentro).
- **RF-91.2**: Con `door_state = OPEN`, la presencia **no** es creíble (el 24G puede ver el pasillo a
  través del hueco), evitando el fantasma mientras la puerta está abierta.
- **RF-91.3**: El flujo F48 de habitaciones de huésped no cambia.

## RF-92: La presencia no ancla la estancia
- **RF-92.1**: Para el contexto "huésped dentro" solo cuentan las visitas de almacén con
  `entry_trigger IN ('DOOR','QR')`; una visita creada solo por presencia (`PRESENCE`) **no** ancla la
  credibilidad (rompe la auto-justificación).
- **RF-92.2**: **No regresión**: la regresión completa termina con **0 failures**; el **BLOCK 52**
  se amplía con los marcadores F76.

## RF-93 (F77.1): Los clips del almacén se sirven de verdad
- **RF-93.1**: `GET /almacen-api/recordings/{id}/video|poster` resuelve la ruta relativa desde la raíz
  `api/` (no `api/src/`), de modo que un clip `SAVED` con fichero existente responde 200 (antes siempre 404).
- **RF-93.2**: Se mantiene el bloqueo de path traversal (nada fuera de `data/cameras/`).

## RF-94 (F77.5): Estado de puerta robusto
- **RF-94.1**: `door_age_seconds`/`presence_age_seconds` se calculan desde el último evento **aplicado**
  (`iot_sessions.last_door_event_at`/`last_presence_event_at`), no desde `MAX(received_at)`.
- **RF-94.2**: `GET /almacen-api/state` expone `door_stale` y `door_stale_seconds`; un `OPEN` viejo se
  pinta como `PUERTA SIN DATOS` en el croquis.
- **RF-94.3**: Con sensor de puerta mudo (`> DOOR_STALE_SECONDS`, default 300 s) la presencia **no** se
  veta (se recupera F71). Con sensor fresco y puerta `OPEN` se mantiene la supresión de fantasmas (F76).

## RF-95 (F77.2): Reproducción coherente con el tope de grabación
- **RF-95.1**: El inicio de la fase de salida se ancla a `exited_at` (un clip EXIT explícito manda), no al
  fin del clip INTERIOR; con clips más cortos que la estancia el monigote permanece DENTRO.

## RF-96 (F77.3): Directo estable
- **RF-96.1**: El fingerprint SSE excluye las edades de señal (diagnóstico) y el panel no recrea el DOM de
  cámaras si no cambia nada relevante, evitando reiniciar el MJPEG en cada push.

## RF-97 (F77.4): Sin poll periódico a Tuya
- **RF-97.1**: El watchdog de silencio considera el PONG del ping proactivo como señal de vida; un socket
  sano en reposo no se reconecta (antes cada 15 min → resync REST ~192 llamadas/día).
- **RF-97.2**: El resync puntual REST respeta y contabiliza el presupuesto compartido
  (`api/run/tuya-quota.json`, `TUYA_HOURLY_BUDGET`/`TUYA_DAILY_BUDGET`, `backoffUntil`).

## RF-98 (F77.6): Purga sin ffmpeg huérfanos
- **RF-98.1**: El recorder aborta los ffmpeg gestionados cuyo registro ya no existe en `camera_recordings`.

## RF-99 (F77.7): Estado de luz honesto
- **RF-99.1**: Sin push del SWITCH, `/state` expone `switch_state_inferred` (último comando); el croquis lo
  muestra como estimación (`LUZ ON?`) sin encender el foco.

## RF-100 (F77.8): Detalle de visita persistente
- **RF-100.1**: El refresco periódico de la lista no cierra el detalle de la visita seleccionada.

## RF-101 (F78): Prohibido el sondeo continuo de la API Tuya
- **RF-101.1**: El sistema NO debe mantener ningún proceso que sondee en bucle la API REST de Tuya
  (ni en `start-all.sh`, ni en systemd, ni en cron, ni en workers). El poller de presencia de
  F44/F46 (`presence-poller-manager.sh`, `tuya-presence-poller.js`) queda eliminado por completo.
- **RF-101.2**: El estado de presencia/puerta llega **solo** por push del Message Service (consumer
  `tuya-pulsar-consumer`) o por **sondas REST bajo demanda** (acción explícita del usuario) sujetas
  al presupuesto compartido `api/run/tuya-quota.json`.
- **RF-101.3**: `GET /dashboard-api/system-status` expone **5** workers (sin
  `presence-poller-manager`) y `HealthController` no comprueba ningún poller.
- **RF-101.4**: El runner (`api/bin/run-tests.sh`, BLOCK 35) y `start-all.sh` incluyen una guardia
  que falla/remedia si reaparecen los scripts, un proceso `tuya-presence-poller.js` o el unit
  legacy `cerraduras-presence-poller` habilitado.
- **RF-101.5**: Si un sensor no entrega por push, la solución documentada es ampliar la regla de
  mensajes de Tuya (`design.md` §13.9), nunca reintroducir un poller.

---

# Fase 79: Visitas fantasma del almacén (RF-102)

## RF-102 (F79): Visitas fantasma del almacén
- **RF-102.1**: El motor de grabación del almacén (`WarehouseRecordingService::onSignal`) **NO**
  crea ni modifica visitas ni grabaciones a partir de señales que no sean un ciclo real:
  - eventos con `provider=SIMULATED` (inyecciones `/sim/*` y panel de pruebas), y
  - eventos reenviados por el **resync REST** del consumer Pulsar al (re)conectar
    (`meta.source='resync'`).
  El estado IoT (`iot_sessions`) sí se sigue actualizando; solo se evita el efecto sobre
  `warehouse_visits`/`camera_recordings`/`warehouse_state`.
- **RF-102.2**: El resync del consumer marca los payloads reenviados con `_source='resync'`; el
  ingress Tuya lo propaga a `meta.source` y `IotSessionService` lo entrega al motor del almacén.
- **RF-102.3**: `GET /almacen-api/visits` **oculta por defecto** los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`), que no tienen vídeo (RF-70.5/71.4). Se pueden
  listar con `include_no_show=1` o filtrando `outcome=NO_SHOW`. Los `NO_SHOW` con `QR`
  (con evidencia exterior) se mantienen visibles.
- **RF-102.4**: El runner de tests (`api/bin/run-tests.sh`) **no contamina** la sala/dispositivo
  de producción:
  - BLOCK 17 usa un device **sintético** para el webhook (nunca `bf4c7e7d2cef28cea2nkwk`).
  - BLOCK 42 (F54) hace snapshot/restore de `warehouse_visits`, `camera_recordings` y
    `warehouse_state` de la sala del almacén y purga los clips generados; si la suite deja
    visitas nuevas, el runner falla.
- **RF-102.5**: Se purgan las visitas fantasma existentes (78/79/81) y sus clips, dejando solo
  las visitas reales.

---

# Fase 80: Presencia del almacén en tiempo real (RF-103)

**Motivo**: el croquis de `/almacen` no refleja la presencia al instante. El motor de grabación ya
acepta QR, puerta o **presencia** como disparadores de visita (RF-71), pero F75/F76 descartan el
`PRESENT` del 24G antes de llegar al motor (con la puerta abierta o sin ciclo de puerta previo) y el
croquis solo pinta el estado final. Requisito del panel: una visita puede empezar al escanear QR, al
abrir la puerta (pueden entrar sin escanear) **o directamente al detectar presencia**, y la puerta
puede quedar abierta a propósito (salir y volver). Se restaura la inmediatez de F71 y se representa el
monigote por fases, tomando como muestra el dashboard operativo (`/dashboard`, sin modificarlo).

## RF-103: Presencia del almacén en tiempo real
- **RF-103.1**: En `ALMACEN_BEBIDAS`, todo `PRESENT` del sensor `PRESENCE` (provider TUYA, valores
  crudos `presence` **o** `move`) es **creíble al instante**: no se aplica el filtro de contexto F48 ni
  el veto de puerta de F76. `ABSENT` (`none`) se aplica siempre (limpia el estado).
- **RF-103.2**: Un `PRESENT` sin ciclo de puerta inicia una visita de almacén
  (`entry_trigger=PRESENCE`, `outcome=ENTERED`) y arranca ambas cámaras
  (`WarehouseRecordingDecision`), también con la puerta abierta (RF-71.5).
- **RF-103.3**: `GET /almacen-api/state` expone **aditivamente** en `live.recent_presence` los últimos
  eventos de presencia **aplicados** (`sensor`, `value`, `occurred_at`); el SSE lo incluye en su
  fingerprint.
- **RF-103.4**: El croquis de `/almacen` refleja la presencia al instante y anima el monigote por
  fases en vivo (`near`, `qr`, `crossing`, `inside`, `outside`), usando `live` + `recent_presence` y
  reutilizando `Choreography.resolveDoorOpen`. La lógica de fases es pura y testeable.
- **RF-103.5**: La representación del dashboard operativo (`/dashboard`) **no se modifica**.
- **RF-103.6**: **No regresión / sin cuota**: no se introduce ningún sondeo periódico de Tuya (RF-101);
  la regresión completa termina con **0 failures** y un **BLOCK 53** nuevo.
- **RF-103.7**: Se **derogan** RF-91.2 (veto de presencia con puerta `OPEN`) y RF-92.1 (la presencia no
  ancla la estancia); RF-91.1/RF-91.3, RF-88 (refresco bajo demanda) y RF-101 quedan vigentes.

---

# Fase 81: Cierre de visita del almacén (RF-104)

**Motivo**: con la puerta abierta y el radar marcando presencia interior, al salir la visita y la
grabación no terminaban hasta que se cerraba la puerta. El operador puede salir y dejar la puerta
abierta a propósito; la salida debe finalizar la visita cuando el radar deja de detectar presencia,
y el cierre de puerta sin presencia debe iniciar la verificación de salida (`EXIT_PENDING`) sin
esperar. El cierre con presencia interior no debe cortar la grabación.

## RF-104: Cierre de visita del almacén
- **RF-104.1**: El **inicio** de visita del almacén funciona con **cualquiera de los 3 disparadores**:
  lectura de QR (`QR_OK`), apertura de puerta (`DOOR_OPEN`) o detección de presencia (`PRESENT`), con
  el comportamiento actual del motor (`QR_PENDING` para QR/puerta; `RECORDING_INSIDE` para presencia).
- **RF-104.2**: En `RECORDING_INSIDE`, la **ausencia del radar** (`ABSENT`) termina la fase interior
  **aunque la puerta siga abierta**: para la cámara interior (`STOP_INT`), marca la salida
  (`MARK_EXIT`) y fija el margen exterior (`SET_DEADLINE_M`) → `EXIT_PENDING`.
- **RF-104.3**: En `RECORDING_INSIDE`, el **cierre de puerta sin presencia interior**
  (`presence_state ≠ PRESENT`) inicia la verificación de salida exactamente igual que `ABSENT`
  (`STOP_INT`, `MARK_EXIT`, `SET_DEADLINE_M`) → `EXIT_PENDING`; el clip exterior continúa hasta agotar
  su margen `M`.
- **RF-104.4**: El **cierre de puerta con presencia interior** (`presence_state = PRESENT`) **no**
  termina la visita ni la grabación: es un no-op y la visita permanece en `RECORDING_INSIDE`.
- **RF-104.5**: El croquis sitúa al **monigote dentro de la habitación** en cuanto se detecta presencia
  (`presence_state=PRESENT`/`occupied`), con la puerta abierta o cerrada; la puerta abierta sin
  presencia se representa como `near`, no como "medio afuera". Deroga **parcialmente RF-103.4**: la
  fase `crossing` deja de usarse en vivo (se conserva solo en la reproducción de visitas, F68).
- **RF-104.6**: **Sin cuota Tuya**: el cierre de visita se decide con el estado de la sesión IoT ya
  mutada por push; no se introduce ningún sondeo periódico ni llamada bajo demanda (hereda RF-101).
- **RF-104.7**: **Alcance**: `QR_PENDING` no cambia (la ventana de llegada X sigue igual; un cierre
  sin presencia en `QR_PENDING` sigue esperando X). Solo cambia `RECORDING_INSIDE`.
- **RF-104.8**: **No regresión**: la regresión completa termina con **0 failures** y el runner
  incorpora los marcadores F81.

---

# Fase 82: Listado de visitas del almacén con presencia (RF-105)

**Motivo**: F80/RF-103 convirtió la detección de presencia en un disparador válido de visita del
almacén (`entry_trigger='PRESENCE'`, con inicio y fin reales según F81/RF-104), pero el listado de
`/almacen` seguía ocultándolas por defecto (F79/RF-102.3). El listado debe reflejar la realidad del
almacén y mostrar esas visitas sin parámetros. Se mantiene la ocultación de los intentos sin entrada.

## RF-105: Listado de visitas del almacén
- **RF-105.1**: `GET /almacen-api/visits` **muestra por defecto** las visitas con
  `entry_trigger='PRESENCE'` (creadas por detección de presencia), sin necesidad de parámetros.
- **RF-105.2**: se **mantiene** la ocultación por defecto de los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`), visibles con `include_no_show=1`.
- **RF-105.3**: **sin cambio de forma** del contrato (mismos endpoints, campos y tipos); solo cambia
  el conjunto devuelto por defecto.
- **RF-105.4**: **sin cuota Tuya** (RF-101 intacto) y **no regresión** (runner con 0 failures y
  marcadores F82).
- **Nota**: **revisa parcialmente RF-102.3**, que ocultaba por defecto las visitas disparadas solo por
  `PRESENCE`.

---

# Fase 83: Presencia fiel en el panel del almacén (RF-106)

**Motivo**: en `/almacen` el croquis mostraba `PRESENTE` mientras existía una visita enlazada, aunque
el radar ya hubiera reportado `ABSENT`. Evidencia (visita 94, 2026-10-05): `ABSENT` aplicado
14:14:16.247 con la puerta abierta; la visita registró salida 14:14:16.596 y paró la cámara INTERIOR
14:14:17.289; la puerta cerró 14:14:18.942; la cámara EXTERIOR paró 14:14:22.723 (margen). El backend
actuó bien; el defecto era la **representación del panel**: `warehouse.occupied` significaba "visita
activa", no "presencia real", y el croquis dejaba que `occupied`/`recent_presence` taparan un `ABSENT`
confirmado. Revisa parcialmente RF-103.4 y RF-104.5.

## RF-106: Presencia fiel en el panel del almacén
- **RF-106.1**: `ABSENT` manda sobre la visita histórica, sobre `occupied` y sobre cualquier evento
  `PRESENT` anterior. Con `presence_state=ABSENT` el croquis representa al monigote **fuera**, aunque
  exista una visita activa/enlazada o la puerta siga abierta.
- **RF-106.2**: Fidelidad al radar: `PRESENT` → dentro; `ABSENT` → fuera; `UNKNOWN` → chip
  **"SIN DATOS"** y nunca se afirma presencia. Con `UNKNOWN` **y** una visita activa confirmada sin
  salida se permite, como **fallback**, mostrar el muñeco dentro **atenuado** (indicador "SIN DATOS"),
  sin afirmar PRESENCIA. `UNKNOWN` no es del radar: es "sin datos" (nunca llegó evento o se limpió); no
  significa ausencia.
- **RF-106.3**: `ABSENT` cierra la visita, para la cámara INTERIOR al instante y programa la parada de
  la EXTERIOR tras el margen `M` (**10 s** en `ALMACEN_BEBIDAS`) para registrar cómo se va el individuo.
- **RF-106.4**: el cierre de puerta con presencia interior **no** termina la visita (se mantiene
  F81/RF-104.4).
- **RF-106.5**: `warehouse.occupied` pasa a significar **presencia real** (`PRESENT`→`true` /
  `ABSENT`→`false` / `UNKNOWN`→visita activa sin salida). Es un **cambio de semántica de contrato**; el
  único consumidor es el panel `/almacen`.
- **RF-106.6**: **sin cuota Tuya** (RF-101 intacto) y **no regresión**: la regresión completa termina
  con **0 failures** y marcadores F83 (**BLOCK 56**).
- **Nota**: revisa parcialmente **RF-103.4** (la fase ya no se recoloca a `inside` por un `PRESENT`
  anterior) y **RF-104.5** (el fallback `UNKNOWN`+visita activa se muestra atenuado, nunca como
  presencia afirmada).

---

# Fase 84: Antiruido del radar del almacén y reproducción fiel de la puerta (RF-107 / RF-108)

**Motivo**: la madrugada del 2026-10-06 el radar del almacén (24G V3, room 12) emitió 73 secuencias
`move`→`presence`→`none` con la sala vacía; F80 las acepta al instante (con o sin contexto) y cada
una creó una visita `entry_trigger=PRESENCE` y grabó clips (~1,1 GB). El dato crudo de un falso
positivo es **indistinguible** del de una entrada real (mismo DP `presence_state`), y F80 se mantiene
por requisito del operador (la presencia debe crear/grabar con o sin contexto, p. ej. volver a entrar
con la puerta abierta). La separación se hace con **evidencia del propio radar**: una persona en
movimiento reemite transiciones (`move`/`presence`) mientras que el fantasma es un parpadeo único
(1 `move` + 1 `presence`). Además, la reproducción de visitas pintaba la puerta de forma sintética
(`phase=enter/exit`) aunque el sensor MC400D no la hubiese abierto.

## RF-107: Antiruido del radar del almacén (visita provisional + evidencia)
- **RF-107.1**: F80 se mantiene intacto: en `ALMACEN_BEBIDAS` todo `PRESENT` del radar (provider TUYA,
  `presence` **o** `move`) es creíble al instante, con o sin contexto; crea la visita
  (`entry_trigger=PRESENCE`) y arranca ambas cámaras desde el primer segundo. Volver a detectar
  presencia (p. ej. tras dejar la puerta abierta) vuelve a crear visita y grabar.
- **RF-107.2**: Al terminar un episodio de una visita iniciada **solo por presencia**
  (`entry_trigger='PRESENCE'`), el motor clasifica el episodio como **real** si se cumple al menos una
  condición de evidencia:
  - `moves` (eventos `move` distintos) ≥ `warehouse_presence_min_moves` (def. **2**), **o**
  - eventos `PRESENT` distintos (move+presence, incluidos los auditados como `noop`) ≥
    `warehouse_presence_min_events` (def. **3**), **o**
  - duración del episodio ≥ `warehouse_presence_static_seconds` (def. **300 s**), **o**
  - un evento `PROXIMITY` aplicado dentro del episodio (evidencia adicional; **no** es un requisito
    de contexto ni un veto).
- **RF-107.3**: Si el episodio **no** tiene evidencia, la visita pasa a `outcome='NOISE'`, se solicita
  el descarte de sus clips (`discard_requested=1`, el recorder borra los ficheros) y queda **oculta
  por defecto** en `GET /almacen-api/visits` (visible con `include_noise=1` o `outcome=NOISE`). No
  genera basura visible ni conserva vídeo del falso positivo.
- **RF-107.4**: Con evidencia, el comportamiento es el actual: `outcome='ENTERED'`, clips
  conservados, `ABSENT`/`DOOR_CLOSE_ABSENT` → `EXIT_PENDING` con margen `M` (F81/F83).
- **RF-107.5**: Los umbrales son configurables por tipo de sala
  (`room_types.warehouse_presence_min_moves|min_events|static_seconds`, migración `0122`), con los
  valores por defecto anteriores. Ajustarlos no requiere desplegar.
- **RF-107.6**: **Sin tocar el detector** (ni `far_detection`, ni `sensitivity`, ni orientación) y
  **sin cuota Tuya**: la evidencia sale de `presence_events` (push ya persistido) y de la BD.
- **RF-107.7**: Las visitas `NOISE` se conservan como auditoría (no se borran filas); la consulta por
  id sigue disponible.
- **RF-107.8**: **No regresión**: la regresión completa termina con **0 failures**; los tests F80
  existentes permanecen válidos (la credibilidad del radar no cambia) y se añade **BLOCK 57**.

## RF-108: Reproducción fiel de la puerta en las visitas (RF-108)
- **RF-108.1**: `GET /almacen-api/visits/{id}` expone **aditivamente** `visit.door`
  (`{ state_at_start, events[] }`): `state_at_start` es el último valor aplicado de `PROXIMITY`
  anterior al inicio de la visita (`OPEN`/`CLOSED`/`null`) y `events` la lista de eventos
  `PROXIMITY` aplicados (`OPEN`/`CLOSED` + `occurred_at`) que caen en la ventana de la visita.
- **RF-108.2**: `visit-playback.js` deriva `doorOpen` de esos intervalos reales OPEN→CLOSED. **Nunca**
  inventa una apertura: sin eventos de puerta en la visita, la puerta se muestra cerrada. La fase y el
  movimiento del monigote no cambian.
- **RF-108.3**: Compatibilidad: si la respuesta no trae `door` (cliente antiguo), se conserva el
  comportamiento sintético previo como fallback.
- **RF-108.4**: Sin cuota Tuya y sin cambios en el motor ni en el resto de contratos.

---

# Fase 85: Modelo de detección del pack almacén, puerta fiel y re-entradas (RF-109…RF-114)

**Motivo**: el 2026-10-06 (13:34–13:43, sala 12) se detectaron dos fallos:

1. La secuencia *entrar → `ABSENT` → re-entrar a los ~6 s* se fusionó en **una** visita: el motor
   reabría la misma visita en `EXIT_PENDING + PRESENT` (`WarehouseRecordingDecision`), de modo que la
   re-entrada no quedó como visita propia.
2. El push `CLOSED` de la puerta (MC400D, edge-triggered) no llegó por Tuya. Sin el resync periódico
   (derogado en F74) y con la relectura F75 solo al abrir el panel con cooldown de 30 min,
   `iot_sessions.door_state` quedó `OPEN` y el croquis no marcó la puerta como cerrada.

Además, el operador fija el **modelo de detección del pack almacén**, que es **distinto** del
`/dashboard` de habitaciones de hotel y que se documenta aquí como contrato de comportamiento. El
`/dashboard` **no se modifica**.

## RF-109: Modelo de entrada/salida del pack almacén

- **RF-109.1**: En un pack `ALMACEN_BEBIDAS`, la **entrada** se detecta por el **primer** disparador
  de: `QR_OK`, `DOOR_OPEN` (sensor físico de puerta) o `PRESENCE`. Ese primero define
  `warehouse_visits.entry_trigger` (`QR`/`DOOR`/`PRESENCE`).
- **RF-109.2**: Dentro del **mismo ciclo**, un disparador posterior **no** crea otra visita ni cambia
  el `entry_trigger` (p. ej. QR + apertura + presencia = 1 visita con trigger `QR`). La deduplicación
  usa el estado de `warehouse_state.state`.
- **RF-109.3**: La **salida** se determina al **dejar de haber presencia** (`PRESENT`→`ABSENT`, o
  `DOOR_CLOSE_ABSENT` con ausencia). Se fija `exited_at`.
- **RF-109.4**: Una **re-entrada** tras una salida acreditada (`ABSENT`) crea **siempre una visita
  nueva**, aunque la puerta siga abierta y aunque el margen exterior `M` de la visita anterior no
  haya expirado. La visita anterior se cierra en su `exited_at`; su clip EXTERIOR puede terminar con
  el margen `M` (o al reanudar la grabación de la nueva visita).
- **RF-109.5**: Este modelo es exclusivo de packs `ALMACEN_BEBIDAS`; el flujo de habitaciones de hotel
  del `/dashboard` no cambia.

## RF-110: Fallbacks por disparador (casos de error de entrada)

- **RF-110.1**: `QR_OK` sin apertura de puerta y sin presencia dentro de `X`
  (`warehouse_confirm_seconds`): no hubo entrada. Se descartan **todas** las grabaciones de la
  tentativa (INTERIOR y EXTERIOR) y la visita queda `NO_SHOW` (oculta por defecto, RF-102.3). Revisa
  el comportamiento previo de `EXTERIOR_ONLY` (que conservaba el clip exterior).
- **RF-110.2**: `DOOR_OPEN` sin presencia dentro de `X`: no hubo entrada; se descartan ambas
  grabaciones y la visita queda `NO_SHOW`.
- **RF-110.3**: `QR_OK` + apertura de puerta pero sin presencia dentro de `X`: se trata como
  RF-110.1 (descartar todo).
- **RF-110.4**: `PRESENCE` sin `QR_OK` ni apertura: es una entrada válida
  (`entry_trigger='PRESENCE'`, RF-103). Aplica la evidencia de RF-112.
- **RF-110.5**: Un disparador ya usado en la tentativa no vuelve a disparar por sí solo (un segundo
  `DOOR_OPEN` en `QR_PENDING`/`RECORDING_INSIDE`/`EXIT_PENDING` no crea visita; la re-entrada la
  produce el `PRESENT` tras el `ABSENT`, RF-109.4).
- **RF-110.6**: El descarte usa el camino existente (`discard_requested=1`); el recorder borra los
  ficheros (F64/F73) y no se conserva vídeo de la tentativa.
- **RF-110.7**: Un fallo de sensor (push perdido) **no** se resuelve sondeando en bucle: aplica
  RF-111 (sonda acotada) y RF-101 (sin poller).

## RF-111: Estado de puerta fiel y recuperación acotada (sin poller)

- **RF-111.1**: Se mantiene el último estado de puerta conocido (RF-83) y el marcado `door_stale`
  (RF-94); un `OPEN` viejo se pinta `PUERTA SIN DATOS`.
- **RF-111.2**: `POST /almacen-api/sensors/refresh` permite **una** lectura REST del sensor de
  puerta **aunque el cooldown esté vigente** cuando `live.door_stale === true` **y** existe un evento
  `PROXIMITY` aplicado posterior a `devices.meta_json.status_probed_at` (transición sin resolver). En
  cualquier otro caso se mantiene el cooldown (`throttled`, sin gastar crédito).
- **RF-111.3**: El panel `/almacen` ejecuta esa lectura **una sola vez** al abrirse y cuando observa
  `door_stale` en el SSE; **nunca** por temporizador periódico (RF-88/RF-101 intactos). El botón
  "Actualizar estado" sigue forzando la lectura.
- **RF-111.4**: La apertura manual del panel (`POST /almacen-api/door/open`) emite al motor del
  almacén `EV_DOOR_OPEN` con fuente `panel` (no `SIMULATED`), para no depender solo del push del
  sensor. No altera la semántica del relé ni el resto de contratos.
- **RF-111.5**: Sin cuota extra: la sonda respeta y contabiliza el presupuesto compartido
  (`api/run/tuya-quota.json`); no se introduce ningún proceso de sondeo continuo.

## RF-112: Evidencia de re-entradas tras un ciclo real (revisa RF-107.2)

- **RF-112.1**: Una visita iniciada por `PRESENCE` que ocurre **inmediatamente después** de una
  visita real (`entry_trigger IN ('DOOR','QR')`, `outcome='ENTERED'`) **cerrada** en la misma sala
  dentro de la ventana `warehouse_reentry_context_seconds` (def. **300 s**) se considera **real**
  (no `NOISE`), aunque su episodio de radar tenga un solo `move`.
- **RF-112.2**: Los falsos positivos **sin** ciclo real reciente siguen clasificándose `NOISE`
  (RF-107.3); no se relaja el umbral global `min_moves`/`min_events`.
- **RF-112.3**: El umbral de contexto es configurable por tipo de sala
  (`room_types.warehouse_reentry_context_seconds`), sin desplegar.

## RF-113: Visibilidad y auditoría en el panel

- **RF-113.1**: El filtro de visitas de `/almacen` incluye la opción `NOISE` (falsos positivos) y un
  control para mostrar `NO_SHOW` y `NOISE`; por defecto se mantiene el comportamiento F79/F84
  (ocultos).
- **RF-113.2**: La UI no introduce rutas nuevas: usa `outcome=NOISE` / `include_noise=1` /
  `include_no_show=1` ya existentes.

## RF-114: No regresión

- **RF-114.1**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**.
- **RF-114.2**: Los tests del `/dashboard` de habitaciones permanecen verdes; este modelo no los toca.
- **RF-114.3**: Se añade un bloque nuevo al runner (**BLOCK 58**) con marcadores F85 y units
  (`WarehouseRecordingDecisionTest`, `WarehouseReentryTest`, `PresenceEvidenceTest`,
  `croquis-logic.test.js`).

---

# Fase 86: Puerta fiel ante reportes repetidos y re-entrada con contexto (RF-115)

**Motivo**: el 2026-10-06, con la puerta atascada en `OPEN` por un `CLOSED` perdido, una apertura
real (14:36:46) llegó como `PROXIMITY=OPEN` con el **mismo valor** y se descartó como `noop`: no
refrescó `last_open_at`/`last_door_event_at`, no reseteó `door_stale`, no empujó al panel (SSE) y no
avisó al motor (la visita salió `PRESENCE` en vez de `DOOR`). Además, la evidencia de re-entrada de
F85/RF-112 podía confirmar fantasmas del radar con la puerta cerrada.

## RF-115: Frescura de puerta y re-entrada con contexto

- **RF-115.1**: Un `PROXIMITY` real (provider TUYA, `meta.source != 'resync'`) con el **mismo valor**
  que el último aplicado y un **instante nuevo** se clasifica `refresh`: **no** cambia
  `door_state`, pero actualiza `last_door_event_at` y `last_open_at`/`last_close_at`.
- **RF-115.2**: El `refresh` de puerta dispara los **mismos efectos post-commit** que un APPLY de
  puerta: luz (F28) y motor del almacén (`EV_DOOR_OPEN`/`EV_DOOR_CLOSE`); un `OPEN` refrescado en
  `IDLE` crea visita `DOOR`.
- **RF-115.3**: El resync REST (`meta.source='resync'`) sigue en `noop` (mantiene F77.5). El sondeo
  bajo demanda `POST /almacen-api/sensors/refresh` **sí** refresca (acción explícita del usuario).
- **RF-115.4**: La confirmación de re-entrada (RF-112) exige además **contexto de puerta**
  (`iot_sessions.door_state='OPEN'`); un episodio de radar con la puerta cerrada no se confirma por
  el mero hecho de haber una visita real reciente.
- **RF-115.5**: `presence_events.discard_reason` admite el valor **aditivo** `refresh`
  (`VARCHAR(16)`, sin migración).
- **RF-115.6**: **No regresión**: la regresión completa termina con **0 failures**; **BLOCK 59**
  nuevo con marcadores F86. Sin cambios de UI (decisión del operador: el sensor manda).

---

# Fase 87: Veracidad de presencia y limpieza de grabaciones del almacén (RF-116…RF-121)

**Motivo** (2026-10-08): el panel `/almacen` muestra el monigote "dentro" con la sala vacía, las
visitas fantasma se confirman como reales y los clips NOISE no se borran. Evidencia en vivo:
`iot_sessions.presence_state=PRESENT` durante **9 min** con el almacén vacío (08:40:47→08:50:04) →
`warehouse_state=RECORDING_INSIDE` y visita 896 `ENTERED` con **557 s**; **410 grabaciones NOISE en
`SAVED` = 4,7 GB** (el tope F73 de 60 s las finaliza antes de que llegue el descarte); ~25–30 visitas
NOISE/hora; `warehouse-retention.php` no se ejecuta desde ningún timer/cron.

## RF-116: Frescura y credibilidad de la presencia del almacén

- **RF-116.1**: `GET /almacen-api/state` añade de forma **aditiva** `live.presence_stale` (bool),
  calculado desde `iot_sessions.last_presence_event_at` con umbral `PRESENCE_STALE_SECONDS`
  (configurable; por defecto **180 s**). `presence_age_seconds` se conserva como diagnóstico.
- **RF-116.2**: Cuando `presence_stale=true`, el panel **no afirma** presencia: el chip pasa a
  "SIN DATOS" y `warehouse.occupied=false`; el monigote no se pinta dentro. **La visita del motor
  no se cierra** por antigüedad de señal (decisión del operador: no cortar una estancia real
  silenciosa).
- **RF-116.3**: La frescura se difunde por SSE (entra en el fingerprint) sin campos que cambien
  cada segundo. Sin rutas nuevas y sin sondeo a Tuya.

## RF-117: Evidencia reforzada de las visitas disparadas por presencia

- **RF-117.1**: `PresenceEvidence::isConfirmed` confirma una visita iniciada **solo** por presencia
  únicamente si se cumple alguna de estas condiciones:
  - `moves >= min_moves` (eventos `move` distintos; defecto 2), **o**
  - hubo un evento de puerta `PROXIMITY` aplicado dentro del episodio, **o**
  - duración `>= static_seconds` (configurable; defecto **1800 s**).
- **RF-117.2**: Se **elimina** el criterio `events >= min_events` (contaba `presence` no-op y
  confirmaba parpadeos `m1 p2`). La columna `warehouse_presence_min_events` se conserva por
  compatibilidad, sin efecto en la decisión.
- **RF-117.3**: Migración `0124`: `warehouse_presence_static_seconds` pasa a `1800` (default y valor
  de `ALMACEN_BEBIDAS`), idempotente.
- **RF-117.4**: Se mantienen sin cambios el contexto de re-entrada F85 (`warehouse_reentry_context_seconds`)
  y el requisito de puerta abierta F86/RF-115.4.

## RF-118: Grabación fiel al ciclo de puerta

- **RF-118.1**: En `STATE_RECORDING_INSIDE`, un `EV_DOOR_OPEN` real (no-op actual) devuelve la acción
  `A_ENSURE_RECORDING`.
- **RF-118.2**: `WarehouseRecordingService` ejecuta `A_ENSURE_RECORDING`: si la visita no tiene
  ninguna grabación `PENDING`/`RECORDING`, arranca EXT+INT del episodio actual; si ya hay una
  activa, no hace nada. No se encadenan clips por tiempo (el tope F73 de 60 s se mantiene).
- **RF-118.3**: Una apertura real de puerta nunca deja la visita sin grabación por venir de un
  estado heredado de un fantasma de radar.

## RF-119: Descarte efectivo de clips (incluidos los finalizados por el tope)

- **RF-119.1**: `requestDiscard` marca `discard_requested=1, stop_requested=1` en **todas** las
  filas de la visita/posición con `status <> 'DISCARDED'` (incluye `SAVED`, `PENDING`, `RECORDING`,
  `FAILED`), no solo `PENDING`/`RECORDING`.
- **RF-119.2**: El recorder procesa las filas `SAVED`/`PENDING`/`FAILED` con `discard_requested=1`:
  borra el fichero y el póster (si los hay) y las pasa a `DISCARDED` con `stopped_at`.
- **RF-119.3**: Limpieza puntual de los clips NOISE históricos (`status='SAVED'` con visita
  `outcome='NOISE'`) mediante `warehouse-purge`/retención.

## RF-120: Retención automática del almacén

- **RF-120.1**: Nuevo par systemd `cerraduras-warehouse-retention.service` + `.timer` (diario) que
  ejecuta `bin/warehouse-retention.php`.
- **RF-120.2**: `start-all.sh` habilita/arranca el timer si el unit está instalado (sin duplicar);
  `stop-all.sh` lo detiene.
- **RF-120.3**: `system_settings.warehouse.retention_days` queda declarado (migración `0124`);
  `1` en pruebas, `0` desactiva el borrado.

## RF-121: Sin cuota Tuya / no regresión

- **RF-121.1**: Ningún cambio añade llamadas a la API REST de Tuya ni temporizadores de sondeo
  (F74/RF-87 y F78/RF-101 intactos).
- **RF-121.2**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**.
- **RF-121.3**: Se añade **BLOCK 60** al runner con marcadores F87 y se actualizan los units
  `PresenceEvidenceTest`, `WarehouseRecordingDecisionTest` y `croquis-logic.test.js`.
- **RF-121.4**: La UI del `/dashboard` de habitaciones no se toca.

---

# Fase 88: Presencia robusta del almacén por fusión de sensores (RF-122…RF-126)

**Motivo** (2026-10-08): el radar 24G emite con la sala vacía un ciclo `move` → `presence` → `none`
cada 1–3 min (`source=real`). F80 acepta el primer `PRESENT` al instante → visita + grabación; el
tope F73 corta a 60 s y F87 lo marca `NOISE`, pero **el ciclo se repite continuamente** (visitas
920–931 seguidas). El radar es la única señal y no es fiable. Se introduce un sistema de presencia
por **fusión de sensores**: la presencia se confirma con **evidencia física** (movimiento de cámara
o ciclo de puerta); el radar solo **mantiene** la ocupación.

## RF-122: Worker de movimiento de cámaras (nuevo, local, sin cuota Tuya)

- **RF-122.1**: `bin/camera-motion-worker.js` (Node) mantiene un `ffmpeg` por cámara habilitada del
  almacén, leyendo el **restream RTSP de go2rtc** (`rtsp://127.0.0.1:8554/<stream>`) para compartir
  la conexión con las cámaras, a baja resolución y en escala de grises.
- **RF-122.2**: Detecta movimiento por diferencia de frames (umbral de píxel + % mínimo de píxeles
  cambiados) con **histéresis** (K de N frames) y anti-rebote, y publica
  `POST /almacen-api/motion {device_id}` al iniciar un episodio de movimiento.
- **RF-122.3**: Se reconecta si `ffmpeg` muere; **nunca** registra la URL RTSP. Sin llamadas a Tuya.
  Gestionado por systemd (`cerraduras-camera-motion.service`, `Restart=always`) y por
  `start-all.sh`/`stop-all.sh`.
- **RF-122.4**: Parámetros por `.env`: `CAMERA_MOTION_FPS`, `CAMERA_MOTION_SCALE`,
  `CAMERA_MOTION_THRESHOLD`, `CAMERA_MOTION_MIN_PCT`, `CAMERA_MOTION_MIN_FRAMES`.

## RF-123: Fusión de presencia (cámara + puerta + radar)

- **RF-123.1**: Migración `0125`: `devices.last_motion_at DATETIME(3) NULL`.
- **RF-123.2**: `POST /almacen-api/motion` valida un dispositivo `CAMERA` del almacén y actualiza
  `last_motion_at`; `/almacen-api/cameras` y el bloque `live` lo exponen de forma **aditiva**.
- **RF-123.3**: Un `PRESENT` de radar (`provider=TUYA`) en una sala `ALMACEN_BEBIDAS` solo se
  **aplica** si hay evidencia física: movimiento de la cámara **INTERIOR** dentro de
  `FUSION_MOTION_WINDOW_SECONDS` (def. **20**) **o** un evento de puerta dentro de
  `FUSION_DOOR_WINDOW_SECONDS` (def. **90**). Si no, se audita con `discard_reason='uncorroborated'`
  y **no** se aplica: no se crea visita ni grabación.
- **RF-123.4**: `FUSION_INCLUDE_EXTERIOR` (def. `false`) permite que el movimiento de la cámara
  EXTERIOR también corrobore. Si la sala no tiene cámara INTERIOR, solo la puerta corrobora (modo
  degradado).
- **RF-123.5**: `ABSENT` (`none`) siempre se aplica. Los eventos de puerta siguen alimentando al
  motor de grabación como hasta ahora (F85/F86).
- **RF-123.6**: **Fail-safe**: si no hay `last_motion_at` (worker caído), el radar aislado se
  rechaza; un ciclo de puerta sigue confirmando (no se pierde una entrada real).

## RF-124: Panel y observabilidad

- **RF-124.1**: El croquis y `warehouse.occupied` reflejan la presencia fusionada; se mantiene
  `presence_stale` (F87). Se expone `live.motion_active` (aditivo).
- **RF-124.2**: `/almacen-api/cameras` incluye `last_motion_at` y `motion_active` por cámara.

## RF-125: Diagnóstico y hardware

- **RF-125.1**: `bin/presence-fusion-report.php` cruza `presence_events` con `last_motion_at` de un
  periodo (solo lectura, sin cuota) para cuantificar fantasmas y validar umbrales.
- **RF-125.2**: Documentar la revisión del **MC400D** (se atasca en `OPEN`; `door_stale`) y la
  **recalibración del 24G** (`far_detection`/`sensitivity`/orientación).

## RF-126: Sin cuota / no regresión

- **RF-126.1**: Ningún cambio añade llamadas a la API REST de Tuya ni temporizadores de sondeo
  (F74/RF-87 y F78/RF-101 intactos).
- **RF-126.2**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**;
  **BLOCK 61** nuevo con marcadores F88 y units (`SensorEventDecisionTest`, `IotSessionServiceTest`,
  `camera-motion-worker.test.js`).
- **RF-126.3**: La UI del `/dashboard` de habitaciones no se toca.

---

# Fase 89: Firmware productivo para la base nueva R35D-B (RF-127…RF-132)

**Motivo** (2026-10-19): la base definitiva ya está validada a nivel de hardware
(`r35d-basic-test.ino`), pero el firmware productivo sigue siendo el del prototipo
(GM65 por USB Host, relé GPIO16 activo-bajo, pulsador GPIO4). Se crea el sketch
definitivo partiendo del productivo y cambiando **solo** el hardware.

## RF-127: Base y continuidad productiva

- **RF-127.1**: El sketch nuevo se crea en
  `docs/esp32-qr-reader/scanner-relay-prod-r35d.ino` partiendo de
  `scanner-relay-prod-12v-robusto-lowpower.ino`; no es una reescritura desde cero.
- **RF-127.2**: Conserva WiFiManager/NVS, wipe de WiFi por build nuevo, credencial
  individual `device-cred`, TLS con CA embebida, NTP, `/api/v1/qr/validate`,
  health, heartbeat, command-queue (`check`), identify, announce de fábrica,
  watchdog de 60 s, mitigaciones de brownout, prioridad del QR y keep-alive.
- **RF-127.3**: No cambia ningún contrato HTTP ni endpoint existente.

## RF-128: Adaptación al hardware nuevo

- **RF-128.1**: Elimina el host USB y sus callbacks. No incluye ni inicializa la
  librería del host USB.
- **RF-128.2**: Lee el R35D-B por UART1 a **9600 8N1**, RX=GPIO18, TX=GPIO17,
  DIR=GPIO7 (LOW=lectura, HIGH=escritura), texto ASCII plano + CRLF. Inicializa
  `Serial1` en `setup()`, después de `initVariant()`, y amplía el buffer RX para
  un JWT de ~200 bytes.
- **RF-128.3**: La cerradura usa GPIO15 **activo-alto** y la secuencia validada
  del proveedor: 250 ms HIGH + 125×(1 ms ON / 1 ms OFF) + 30×(5 ms ON / 5 ms OFF)
  + LOW final. No reutiliza `relayOn`/`relayOff` ni el reposo tri-state.
- **RF-128.4**: La secuencia no bloquea `loop()`/TLS: corre en una tarea FreeRTOS
  dedicada, replica los tiempos y termina siempre en LOW.
- **RF-128.5**: LEDs externos rojo GPIO1 y verde GPIO2. Por defecto rojo ON,
  verde OFF; al abrir, verde ON y rojo OFF durante 3 s y después vuelve al estado
  cerrado. El LED verde integrado (GPIO15) no se usa como indicador.
- **RF-128.6**: El pulsador de identify y el reset de provisioning pasan a GPIO9
  (`INPUT_PULLUP`, LOW = pulsado). Mantenerlo al arrancar borra solo las
  credenciales WiFi y reabre el portal, como GPIO4 en el prototipo.
- **RF-128.7**: Los códigos de diagnóstico de arranque (1 normal, 2 cuelgue SW,
  3 brownout) usan el LED rojo externo y vuelven a rojo fijo; no usan el verde.

## RF-129: Lectura QR, autoridad de la API y antirrebote

- **RF-129.1**: El pre-filtro del R35D-B descarta vacío, no imprimible y longitud
  mínima, pero **no** exige dos puntos ni un formato JWT concreto. El texto puede
  ser un JWT de ~200 bytes.
- **RF-129.2**: No se hardcodea ningún token de prueba. Todo texto válido se envía
  a `/api/v1/qr/validate` y la cerradura solo se acciona con **HTTP 200**.
- **RF-129.3**: Se mantiene un cooldown/debounce de 2 s para el mismo token.
- **RF-129.4**: Las lecturas descartadas se reportan de forma diferida a
  `/api/v1/devices/qr-rejected` con `len`/`dots`/hex y `fw="r35d-prod"`.

## RF-130: Operación segura y no regresión

- **RF-130.1**: La red no se usa con la cerradura activa: heartbeat periódico,
  SCANNER, announce e identify se difieren mientras `relayPulsing`.
- **RF-130.2**: El firmware no introduce polling ni llamadas a la API REST de
  Tuya (F74/RF-87 y F78/RF-101 intactos).
- **RF-130.3**: El sketch del prototipo no se modifica ni se flashea en la base
  nueva; el sketch nuevo no se flashea en la base antigua.

## RF-131: Verificación

- **RF-131.1**: Compila para `esp32:esp32:esp32s3usbotg` sin errores.
- **RF-131.2**: Unit estático `R35dProductionSketchTest.php` que verifica pines,
  protocolo, secuencia, LEDs, botón, endpoints, ausencia de USB Host, ausencia
  del token local y ausencia de polling Tuya.
- **RF-131.3**: Regresión completa `bash api/bin/run-tests.sh` con 0 failures.
- **RF-131.4**: Validación física en la placa nueva: QR válido abre, QR inválido
  no abre, LEDs correctos, identify GPIO9, heartbeat/command-queue, WiFi/TLS.


# Fase 93: Calibración, filtrado y veracidad de sensores (puerta y presencia)

**Motivo**: el sistema ya recibe puerta y presencia por push (Tuya/Zigbee) y tiene un
filtro radar (`RadarPresenceDecision`), pero faltaba un procedimiento medible de
calibración y varios bordes podían producir efectos falsos: una **ausencia candidata
cerraba la presencia** (`apply=true` sin evidencia suficiente), el **contacto cacheado**
podía refrescar la puerta Zigbee, la decisión radar no estaba serializada con la sesión,
el histórico usaba un `LIMIT` fijo y el calibrador solo atendía Tuya. Esta fase cierra
esos bordes y añade la instrumentación necesaria para calibrar con datos reales.

## RF-154: Presencia con evidencia temporal e histéresis

- **RF-154.1**: El modo radar se resuelve por sala. En el almacén se hereda
  `room_types.presence_mode`; en una sala normal solo se activa con
  `rooms.presence_mode_override` explícito. Sin override, el flujo de estancia/F48 no
  cambia.
- **RF-154.2**: Ni un `PRESENT` ni un `ABSENT` **candidato** alteran la ocupación
  efectiva: se auditan con `discard_reason` (`candidate`/`uncorroborated`/
  `candidate_absent`) y no crean visitas, grabaciones, luces ni salidas. Solo una
  decisión confirmada se aplica.
- **RF-154.3**: La decisión radar se calcula dentro de la transacción y con la sesión
  bloqueada. El histórico se acota por **tiempo** (todas las ventanas configuradas,
  con margen), nunca por un número arbitrario de filas.
- **RF-154.4**: La frescura (`stale`) sigue siendo una marca de comunicación: un sensor
  mudo no equivale a ausencia ni cierra la ocupación.
- **RF-154.5**: Se mantiene la prohibición de pollers y de llamadas periódicas a Tuya.

## RF-155: Puerta fiel por transporte

- **RF-155.1**: La puerta mostrada y aplicada sigue al contacto físico; el comando del
  relé no la abre.
- **RF-155.2**: En Zigbee, solo un evento cuyo `meta.entity = contact` es un reporte
  real de la puerta. Los campos `contact` cacheados que viajan en payloads de presencia,
  batería o iluminancia **no** refrescan la frescura ni crean transiciones.
- **RF-155.3**: Un reporte real de puerta con el mismo valor y un instante nuevo
  refresca la frescura sin cambiar el estado (F86/RF-115), también en Zigbee.
- **RF-155.4**: El arranque (`bootstrap`) siembra estado sin tratarse como transición.

## RF-156: Calibración del radar Zigbee sin cuota

- **RF-156.1**: `GET /dashboard-api/presence-calibrate/status?room_id=N` atiende ambos
  transportes. Para Zigbee devuelve `transport: ZIGBEE2MQTT`, `dp_caps`, los valores
  reales recibidos por push y `settings_age_seconds`.
- **RF-156.2**: Zigbee2MQTT publica la configuración del radar en cada reporte de
  presencia; el mapper guarda un snapshot acotado (`meta.settings`) con
  `radar_sensitivity`, `minimum_range`, `maximum_range`, `detection_delay`,
  `fading_time`, `target_distance` e `illuminance`. No se guarda el payload completo.
- **RF-156.3**: `POST /dashboard-api/presence-calibrate/set` publica en `<topic>/set`
  (QoS 1) solo parámetros del radar. Un PUBACK no basta: `applied=true` exige un evento
  **nuevo** cuyo snapshot coincida con lo pedido. Sin confirmación no se guarda.
- **RF-156.4**: La calibración Zigbee no admite `/get` ni sonda REST: no consume cuota
  Tuya ni crea procesos de fondo.
- **RF-156.5**: El panel adapta el modal al transporte y muestra ajustes avanzados solo
  para Zigbee; el guardado conserva un snapshot por dispositivo.

## RF-157: Representación honesta en ambos paneles

- **RF-157.1**: `GET /api/v1/rooms/{id}/live` expone aditivamente `presence_decision`
  (última decisión radar auditada). `/dashboard` distingue `PRESENT?`/`PRESENT` y
  `ABSENT?`/`ABSENT`, con el motivo en el `title`.
- **RF-157.2**: `/almacen` mantiene su croquis; una ausencia candidata muestra
  “AUSENCIA NO CONFIRMADA” y no pinta a la persona fuera mientras la ocupación siga
  vigente.
- **RF-157.3**: Ningún panel presenta una señal atrasada o un candidato como un hecho.

## RF-158: Captura reproducible y criterios de aceptación

- **RF-158.1**: `bin/sensor-capture.php --room=N` registra en JSONL los eventos ya
  persistidos (señal, `applied`, `discard_reason`, decisión radar y `settings`) junto
  con marcas físicas (`--mark=ETIQUETA`). Solo lee la BD local; no sondea Tuya.
- **RF-158.2**: `--analyze=archivo` recalcula la decisión sobre la captura sin efectos y
  resume confirmaciones, candidatos y transiciones.
- **RF-158.3**: La aceptación exige: 10 transiciones normales de puerta correctas,
  ninguna entrada real perdida, ningún efecto falso en sala vacía durante la ventana
  acordada, coherencia panel-servidor y regresión con 0 fallos.
- **RF-158.4**: Los valores finales de calibración y de ventanas se eligen con las
  medidas; el repositorio aporta el procedimiento y la configuración inicial.


# Fase 94: Asistente de verificación física de sensores

**Motivo**: las comprobaciones físicas de F93 necesitaban una herramienta que guiara al
operador paso a paso, validara cada acción en el momento y dejara un registro analizable,
sin depender de una sesión de asistencia y sin procesos de fondo.

## RF-159: Asistente guiado con validación en servidor

- **RF-159.1**: `GET /sensores` sirve una página sin frameworks con pasos ordenados por
  bloques (puerta, radar, calibración, paneles y cierre).
- **RF-159.2**: Cada paso declara acción, resultado esperado y una regla del catálogo
  `assets/sensor-tests.json`; la validación se ejecuta **en el servidor** y no confía en
  reglas enviadas por el cliente.
- **RF-159.3**: Al pulsar `Hecho, validar` se evalúa la ventana desde el inicio del paso y
  se devuelve PASS/FAIL/SKIP con motivo y detalles; el operador puede forzar FAIL o SKIP.
- **RF-159.4**: Los pasos largos (sala vacía, persona inmóvil) indican una duración mínima;
  si no se cumple, el resultado es SKIP con el tiempo medido, no FAIL.
- **RF-159.5**: La UI muestra en vivo el estado de puerta/presencia y los últimos eventos
  (aplicado/descartado y motivo). El refresco es una lectura local a la BD y solo ocurre
  con la pestaña visible.

## RF-160: Corridas persistentes y análisis

- **RF-160.1**: Cada corrida se guarda en `api/run/sensores/<run_id>.json` (estado,
  pasos, evidencias y resumen) y `<run_id>.jsonl` (log append-only de inicio de paso,
  validaciones y ventana de eventos).
- **RF-160.2**: Se pueden listar, abrir, exportar (JSON/Markdown) y finalizar corridas.
  El informe incluye PASS/FAIL/SKIP por paso, motivos, efectos observados y la
  configuración inicial del radar.
- **RF-160.3**: El asistente incluye la calibración del radar Zigbee (mismos endpoints de
  F93) y registra los valores iniciales para poder verificar su restauración.
- **RF-160.4**: Sin pollers ni llamadas a Tuya: solo BD local y MQTT cuando el paso lo
  requiere.


## RF-161: Frescura por último reporte del sensor

- **RF-161.1**: `presence_stale` se calcula desde el último **reporte** de presencia
  (aplicado o descartado), no desde la última transición aplicada. Un radar que repite
  `PRESENT` mantiene la señal fresca aunque no cambie el estado.
- **RF-161.2**: Un evento `stale` (atrasado) no refresca la frescura ni retrocede las
  marcas de orden.
- **RF-161.3**: El estado (`presence_state`) solo cambia con decisiones aplicadas; la
  frescura no altera la ocupación, solo su validez.


# Fase 95: Flujo universal de verificación Zigbee

**Alcance**: los tres dispositivos Zigbee definitivos de `almacenZigbee`:
puerta SONOFF SNZB-04P, radar Tuya ZY-M100-S_2 y luz SONOFF ZBMINIL2.
Sin Tuya cloud, sin cuota y sin pollers. Un único flujo, sin modo experto.

## RF-162: Polaridad automática por dispositivo

- **RF-162.1**: el contacto puede montarse invertido. La app lo detecta con la
  puerta cerrada y lo corrige **solo en ese dispositivo** mediante
  `devices.meta_json.door_polarity` (`normal`|`inverted`).
- **RF-162.2**: la inversión se aplica en el ingress Zigbee antes del dominio, de
  modo que paneles, ventanas y reglas de salida ven la semántica canónica.
- **RF-162.3**: la corrección exige un evento `contact` fresco (≤90 s) y la
  confirmación humana de que la puerta está cerrada; se audita y se puede deshacer.
- **RF-162.4**: al corregir la polaridad se actualiza el estado de sesión a
  `CLOSED` para que el primer ciclo posterior se aplique correctamente.
- **RF-162.5**: la tarjeta de puerta valida 3 ciclos (normal, lento y rápido) con
  secuencia exacta y final cerrado; tolera un ciclo extra, no flapping.

## RF-163: Preflight y dispositivos

- **RF-163.1**: antes de empezar se detectan los 3 dispositivos, transporte,
  última señal, batería, LQI y configuración del radar.
- **RF-163.2**: la tira de dispositivos muestra verde si están reconocidos y con
  señal reciente, rojo si no hay acceso/estado, ámbar si no hay datos.
- **RF-163.3**: puerta y radar son obligatorios; la luz es opcional
  (`NO INSTALADO`) y no bloquea el veredicto.
- **RF-163.4**: la salud distingue dispositivos periódicos y de evento. El radar
  (Router) sin push reciente es `SIN DATOS`; la puerta (SNZB-04P) y la luz
  (ZBMINIL2), que solo emiten al cambiar, muestran `RECONOCIDO` con “sin actividad
  hace X” en verde, nunca `SIN DATOS` ni rojo por silencio.

## RF-164: Ventanas e intentos

- **RF-164.1**: la ventana de un paso empieza al pulsar `Empezar prueba`
  (`attempt/start`), nunca al abrir la tarjeta.
- **RF-164.2**: solo puede haber un intento activo por sala; una segunda petición
  devuelve `409`.
- **RF-164.3**: los intentos son inmutables; repetir un paso crea uno nuevo y el
  anterior queda auditado.
- **RF-164.4**: `stale`/sin señal se trata como `UNVERIFIED`, nunca PASS.
- **RF-164.5**: `SKIP` no cuenta como PASS.

## RF-165: Radar dentro

- **RF-165.1**: detecta presencia **real** (incluye descartes por `no_context`),
  no solo la decisión de dominio.
- **RF-165.2**: exige 30 s de presencia continua; si no detecta en 20 s, la app
  puede subir sensibilidad (+2) y luego alcance (+0,75 m), con confirmación por
  push y máximo 2 escalados.
- **RF-165.3**: si el sensor está stale, el resultado es `UNVERIFIED`.

## RF-166: Radar fuera

- **RF-166.1**: exige 50–60 s de ventana, sin `PRESENT` real tras un margen de
  fading de 20 s, y ausencia final confirmada.
- **RF-166.2**: si detecta de más, baja alcance (−0,75 m) o sensibilidad (−1),
  máximo 2 ajustes, y repite.
- **RF-166.3**: no debe crear visitas, grabaciones ni estancias (`effects_delta`).

## RF-167: Luz y veredicto

- **RF-167.1**: la app envía ON/OFF al gateway Zigbee y espera el estado reportado
  ≤10 s; el técnico confirma físicamente encendido y apagado.
- **RF-167.2**: discrepancia entre telemetría y confirmación humana → FAIL.
- **RF-167.3**: veredicto por dispositivo y global: `CORRECT`, `WITH_RESERVES`,
  `REVIEW`, `INCOMPLETE`, `NOT_EVALUABLE`. Un `FAIL` instalado bloquea el verde.
- **RF-167.4**: el veredicto se da al terminar; el “reposo” de 30 min se comprueba
  después, al reabrir la sala o pulsar `Comprobar reposo`, sin proceso de fondo.

## RF-168: Fichas NFC

- **RF-168.1**: cada ficha tiene un número único y un código único; el código se
  guarda protegido (hash) y solo se muestran los últimos 4 caracteres.
- **RF-168.2**: una ficha puede estar `AVAILABLE`, `ASSIGNED` o `DISABLED`.
- **RF-168.3**: una ficha asignada no puede asignarse a otra llave vigente; al
  revocar la llave vuelve a estar disponible.
- **RF-168.4**: la integración con lectores NFC no forma parte de esta fase.

## RF-169: Roles operativos

- **RF-169.1**: se añaden los roles Encargado, Camarero y Dirección; Limpieza ya
  existía. Los roles determinan los permisos por tipo de sala.
- **RF-169.2**: el trabajador conserva un único rol. Los permisos de una llave
  individual se copian del rol al crearla y luego pueden personalizarse.

## RF-170: Llaves

- **RF-170.1**: una llave tiene etiqueta, titular (`WORKER` o `ROLE`), tipo
  (`QR` o `NFC`), fin de validez y permisos por tipo de sala o “todos”.
- **RF-170.2**: la llave de trabajador identifica al trabajador y abre sesión.
- **RF-170.3**: la llave de rol es compartida y anónima: no identifica a una
  persona ni crea sesión individual.
- **RF-170.4**: una llave caducada o revocada no ordena abrir la cerradura.
- **RF-170.5**: el QR se genera una vez, puede regenerarse y se descarga como
  imagen PNG desde el panel.
- **RF-170.6**: una llave NFC exige una ficha disponible en el momento de crearse.

## RF-171: Validación desde cualquier lector QR

- **RF-171.1**: `/api/v1/qr/validate`, `/api/v1/workers/qr/validate` y
  `/api/v1/keys/validate` aceptan QR de llave.
- **RF-171.2**: el permiso se evalúa contra el tipo de sala del lector/sala
  indicada; “todos los tipos” incluye tipos creados después.
- **RF-171.3**: toda decisión, concedida o denegada, queda auditada con llave,
  sala, lector, resultado y motivo.

## RF-172: Historial

- **RF-172.1**: se consulta por trabajador, por llave y globalmente, con filtros
  por fecha, sala y resultado.
- **RF-172.2**: las llaves de rol muestran “compartida” y nunca un trabajador
  inventado.

## RF-173: Verificación física del lector RFID del R35D-B

- **RF-173.1**: el diagnóstico debe leer el R35D-B por UART1 9600 8N1
  (RX=18, TX=17, DIR=7 en LOW), sin WiFi, sin API, sin NVS y con GPIO15 en LOW.
- **RF-173.2**: debe volcar cada trama cruda (longitud, terminador, HEX y ASCII)
  y emitir una señal `ALIVE` periódica para distinguir silencio de un monitor
  desconectado.
- **RF-173.3**: antes de flashear el diagnóstico se debe respaldar la flash
  completa; la restauración preferente es escribir ese mismo respaldo.
- **RF-173.4**: la prueba se considera correcta si un QR de control produce una
  trama y el mismo llavero produce el mismo identificador en lecturas repetidas.
- **RF-173.5**: el diagnóstico no introduce polling ni consumo de cuota Tuya.

---

## RF-174: Dos variantes de ESP (cerradura e imán)

- **RF-174.1**: los ESP siguen siendo `kind=RPI`; `subtype` declara el actuador:
  `CERRADURA` (ESP-cerradura) o `IMAN` (ESP-imán).
- **RF-174.2**: un alta o reclamación sin subtipo se interpreta como
  `CERRADURA` para no romper clientes existentes. Los RPI históricos se
  migran a `CERRADURA`.
- **RF-174.3**: el panel permite elegir la variante al crear o reclamar un
  ESP y no permite cambiarla después desde la edición ordinaria.
- **RF-174.4**: el subtipo no cambia el hardware: solo identifica qué sketch
  debe cargarse. La variante declarada por el firmware se registra aparte.

## RF-175: Telemetría de variante y versión del firmware

- **RF-175.1**: el heartbeat del ESP envía `firmware_variant` y
  `firmware_version`; se persisten sin alterar el subtipo configurado.
- **RF-175.2**: si la variante del sketch no coincide con el subtipo del
  panel, el heartbeat responde `variant_mismatch=true` y el desajuste queda
  visible en la respuesta/log del dispositivo.

## RF-176: Canal push de puerta Zigbee para ESP-imán

- **RF-176.1**: el ESP-imán conoce el estado de puerta por el sensor
  `PROXIMITY` con `transport=ZIGBEE2MQTT` de su mismo pack. No se consulta
  Tuya ni se hace `/get` al sensor.
- **RF-176.2**: el canal es `GET /dashboard-api/door-events`, autenticado con
  la credencial individual del ESP; solo puede escuchar la puerta de su pack.
- **RF-176.3**: el snapshot incluye `door_state`, `last_event_id` y
  `contiguous`. `contiguous=true` solo si no se ha perdido ningún evento
  aplicado desde el `since_id` presentado por el ESP.
- **RF-176.4**: si el hueco no es demostrable, el firmware no rearma el imán
  con el estado cacheado: exige una transición nueva del contacto.
- **RF-176.5**: los eventos de puerta se entregan ordenados por id, sin
  replay de eventos antiguos y sin interpretar batería/availability como
  transición.
- **RF-176.6**: sin sondeo periódico a Tuya; el canal usa push MQTT ya
  persistido y una conexión SSE de vida acotada.

## RF-177: Control seguro del imán

- **RF-177.1**: en reposo y con la puerta cerrada, la salida se mantiene con
  alimentación de mantenimiento configurable (ensayo F97.2b: 10 ms ON / 5 ms OFF; continuo y 950/50 conservados para revertir) para no
  sobrecalentar la fuente.
- **RF-177.2**: un QR autorizado corta la corriente de inmediato y espera
  hasta 4 s la apertura física.
- **RF-177.3**: si la puerta no se abre en la ventana, se rearma solo si el
  estado sigue siendo cerrado y el canal es fiable.
- **RF-177.4**: si la puerta se abre, el imán queda sin corriente de forma
  indefinida; ningún temporizador lo rearma.
- **RF-177.5**: al confirmarse el cierre estable (300 ms) se rearma; una
  reapertura durante la confirmación cancela el rearme.
- **RF-177.6**: un arranque o una pérdida de canal se resuelven en OFF hasta
  disponer de snapshot contiguo o de una transición nueva.
- **RF-177.7**: el diagnóstico de dispositivos y el comando `check` nunca
  pulsan el imán. Un único controlador escribe GPIO15.


## RF-168: Evidencia visible de la ventana del intento

- **RF-168.1**: la UI de la puerta solo muestra y cuenta los pares `OPEN → CLOSED`
  de la ventana del intento (`attempt_id`), nunca eventos anteriores.
- **RF-168.2**: el contador es `0/3` al empezar, avanza por pares válidos y habilita
  la validación al llegar a 3. Los eventos de la sala quedan separados como
  diagnóstico y no se suman.
- **RF-168.3**: `GET .../v2/attempt/events` devuelve ciclos, último valor de puerta
  y presencia real (span, continuidad) de la ventana activa.
- **RF-168.4**: los temporizadores de radar (30 s dentro, 60 s fuera) se calculan
  desde la hora del servidor y bloquean validar/ajustar durante la espera; cancelar
  sigue disponible. La validación no se habilita hasta cumplir la evidencia mínima.

## RF-169: Preparación y telemetría de luz

- **RF-169.1**: al empezar la prueba de luz se envía una orden de apagado y se pide
  confirmación humana de que la lámpara está apagada.
- **RF-169.2**: solo aparece la confirmación correspondiente a la última orden.
- **RF-169.3**: la telemetría solo cuenta si procede de un reporte **posterior** a la
  orden; un estado antiguo no se convierte en contradicción. Sin reporte fresco, la
  telemetría queda desconocida y manda la observación humana.
- **RF-169.4**: un fallo de envío o un timeout no se presentan como fallo físico
  demostrado; se ofrece reintentar o cancelar.

# Fase 98: Panel de gestión de llaves (/llaves)

**Motivo**: el encargado del hotel necesita gestionar empleados y llaves de
acceso sin entrar en el panel técnico ni en la administración de fichas NFC. La
herramienta debe ser independiente, muy simple y usable por personas con bajas
capacidades.

**Nota de numeración**: RF-177 ya está asignado en F97 (control seguro del
imán). Para no duplicar identificadores, F98 usa RF-178…RF-184 conservando la
correspondencia funcional 1:1 con la numeración solicitada:

| Solicitado | Documentado | Tema |
|---|---|---|
| RF-177 | RF-178 | Acceso al panel de llaves |
| RF-178 | RF-179 | Permisos del rol `key_manager` |
| RF-179 | RF-180 | Gestión de empleados |
| RF-180 | RF-181 | Gestión y listado de llaves |
| RF-181 | RF-182 | Asistente de creación |
| RF-182 | RF-183 | QR y ficha NFC |
| RF-183 | RF-184 | Edición y desactivación |

## RF-178: Acceso al panel de llaves

- **RF-178.1**: existe una UI independiente servida en `/llaves`
  (`https://cerraduras.duckdns.org/llaves`) con login simple de usuario y
  contraseña. No reutiliza la interfaz de `/panel`.
- **RF-178.2**: se añade el rol CRM `key_manager`. El login reutiliza
  `crm_users`, `crm_sessions`, la cookie `crm_session` y los endpoints
  `POST /api/v1/crm/login`, `POST /api/v1/crm/logout` y `GET /api/v1/crm/me`.
- **RF-178.3**: `/llaves/login` es público. `/llaves` y `/llaves/*` exigen
  sesión con rol `key_manager` o `admin`; sin sesión se redirige a
  `/llaves/login`.
- **RF-178.4**: `key_manager` no puede acceder a `/panel`, a la gestión de
  usuarios CRM ni a la gestión de fichas NFC. Recibe `403` en API y
  redirección a `/llaves` en páginas.
- **RF-178.5**: `admin`, `operator` y `viewer` conservan el acceso actual a
  `/panel`; `key_manager` no altera ese comportamiento.

## RF-179: Permisos del rol key_manager

- **RF-179.1**: el rol `key_manager` recibe exactamente los scopes
  `workers:read`, `workers:write`, `worker-roles:read`, `rooms:read` (solo para
  listar tipos de sala y defaults), `keys:read` y `keys:write`.
- **RF-179.2**: no recibe `nfc-cards:write`, `audit:read`, `rooms:write`,
  `qr:*` ni `locks:*`.
- **RF-179.3**: los permisos se aplican en el servidor al construir el cliente
  sintético de la sesión CRM; la UI solo oculta lo que el servidor ya deniega.
- **RF-179.4**: las rutas `/api/v1/keys/*` pasan a exigir `keys:read` o
  `keys:write` en lugar de `rooms:read`/`rooms:write`.

## RF-180: Gestión de empleados

- **RF-180.1**: la sección Empleados lista trabajadores con búsqueda por
  nombre.
- **RF-180.2**: el alta pide nombre, rol existente y notas opcionales. El rol
  se elige de `GET /api/v1/worker-roles`.
- **RF-180.3**: se puede editar el empleado y darlo de baja lógica. La baja no
  borra su historial ni sus llaves.
- **RF-180.4**: tras crear un empleado se ofrece crear su llave.
- **RF-180.5**: una llave personal de un empleado inactivo no abre; la
  validación existente de `AccessKeyService` sigue siendo la autoridad.

## RF-181: Gestión y listado de llaves

- **RF-181.1**: la sección Llaves lista etiqueta, titular, tipo (`QR`/`Ficha`
  o `NFC`), número de ficha, caducidad y estado (`Activa`, `Caducada`,
  `Desactivada`).
- **RF-181.2**: se puede filtrar por búsqueda, estado y tipo.
- **RF-181.3**: la UI no muestra códigos de ficha ni tokens QR; solo el número
  de ficha y los datos de la llave.

## RF-182: Asistente de creación de llaves

- **RF-182.1**: la creación es un asistente de cuatro pasos:
  1. titular: empleado activo o rol compartido, explicando que la llave
     compartida no identifica a una persona;
  2. tipo `QR` o `Ficha`; para ficha solo se ofrecen las fichas `AVAILABLE`
     mediante el endpoint acotado que devuelve `id` y `number`;
  3. permisos precargados del rol, editables, y caducidad introducida en la
     hora local del hotel y convertida a UTC;
  4. resumen y confirmación de creación.
- **RF-182.2**: si la ficha deja de estar disponible antes de confirmar, la API
  responde `409` con un mensaje claro y la UI recarga las fichas disponibles.
- **RF-182.3**: el titular y el tipo no se pueden cambiar después; para
  corregirlos se crea otra llave.

## RF-183: QR y ficha NFC

- **RF-183.1**: el QR se muestra y se descarga al crear la llave o al
  regenerarlo; después no se puede recuperar.
- **RF-183.2**: regenerar advierte de forma explícita que el QR anterior deja
  de funcionar.
- **RF-183.3**: en una llave de ficha, la UI indica qué ficha física se debe
  entregar, sin exponer su código.

## RF-184: Edición y desactivación

- **RF-184.1**: se puede editar la etiqueta, la caducidad, los permisos y, solo
  si es NFC, la ficha asignada.
- **RF-184.2**: la revocación exige confirmación y desactiva la llave; el
  historial se conserva.
- **RF-184.3**: el titular y el tipo no son editables.

## Requisitos no funcionales de F98

- **NFR-F98.1**: la UI es extremadamente simple, visual y accesible: botones
  grandes con icono y texto, alto contraste, formularios por pasos, mensajes
  claros, sin tablas densas, responsive, navegable por teclado y con foco
  visible.
- **NFR-F98.2**: no se añaden llamadas a Tuya, pollers ni cambios en el
  pipeline de sensores.
- **NFR-F98.3**: `/panel` y sus funcionalidades existentes siguen funcionando
  igual para sus roles actuales.
- **NFR-F98.4**: la UI de `/llaves` no expone códigos de ficha ni tokens.

## RF-185: Identidad corporativa del Hotel Vía Valentia

- **RF-185.1**: `/llaves/login` y `/llaves` muestran el logotipo oficial del
  Hotel Vía Valentia servido desde el propio dominio, sin depender de la web
  externa del hotel.
- **RF-185.2**: la paleta usa el azul `#0c4b7f` y el oro `#dea139` del
  logotipo, sobre fondos claros y cálidos coherentes con la web corporativa.
- **RF-185.3**: los estados conservan su semántica y no dependen solo del
  color: activa, caducada, desactivada y error mantienen texto e indicadores.
- **RF-185.4**: se mantienen contraste, foco visible, tamaños de objetivo y
  navegación por teclado; el oro no se usa como color de texto pequeño.
- **RF-185.5**: no se alteran flujos, permisos, endpoints ni datos de F98.
- **NFR-F98.5**: los tokens de marca se definen una sola vez en
  `brand-tokens.css` y los consumen login y panel.
- **NFR-F98.6**: el cambio no añade dependencias, CDNs ni llamadas externas.
# Requirements — Cerraduras Hotel

> **Última revisión de F92**: 2026-10-27 · **Estado**: aprobada; implementación en curso.
> **Última revisión de F91**: 2026-10-27 · **Estado**: especificación aprobada para integrar los
> tres dispositivos Zigbee en un pack y una sala de almacén aislados. Implementación pendiente.
> **Última revisión de F90**: 2026-10-26 · **Estado**: tres dispositivos emparejados en banco;
> caracterización funcional e integración pendientes. **Cadencia**: antes de cada paso de
> migración.

---

# Fase 92: Estado de conectividad por transporte (Zigbee y cámaras)

## Contexto

El panel `/dashboard` mostraba `sin verificar` los tres dispositivos Zigbee y las dos cámaras del
pack `PACK_ZIGBEE` aunque estaban encendidos. La liveness se decidía por `kind` (los Zigbee caían
en la rama Tuya cloud) y las cámaras no tenían sonda. Además, `ping-all-devices` podía sondear
Tuya con los IEEE Zigbee y con los `external_id` de cámara, gastando cuota y falseando el estado.

## RF-152: Liveness determinada por el transporte declarado

- **RF-152.1**: Si `devices.transport` está declarado, la liveness se decide por ese valor; no se
  infiere Tuya desde `kind`, `external_id`, etiqueta ni pack.
- **RF-152.2**: `ZIGBEE2MQTT`, `LOCAL` y `SIMULATED` nunca realizan llamadas a la API REST de Tuya.
- **RF-152.3**: Las filas con `transport=NULL` conservan el comportamiento legacy por `kind` para
  no romper salas existentes; la API sigue presentándolas como `UNKNOWN`.
- **RF-152.4**: `tuya_cloud` solo es `true` para `transport=TUYA` o para filas legacy NULL con
  `kind` Tuya (`PRESENCE`, `PROXIMITY`, `SWITCH`).
- **RF-152.5**: `probeTuyaOnlineOnce()` y las rutas de diagnóstico (`tuya-quota`, reset/apply-pack,
  calibración de presencia) rechazan dispositivos con transporte distinto de Tuya o legacy NULL.

## RF-153: Liveness Zigbee por push y availability

- **RF-153.1**: Zigbee `operational` se muestra `online`; `degraded` (presencia sin reportes)
  se muestra `unknown` con motivo `stale`; `waiting_signal`, `pending_mapping`, `attention` y
  `draft` se muestran `unknown` con su motivo.
- **RF-153.2**: Los dispositivos Zigbee edge-triggered (`PROXIMITY`, `SWITCH`) no se degradan por
  antigüedad de `last_seen_at`; una puerta o luz silenciosa puede seguir operativa.
- **RF-153.3**: Si llega `<topic>/availability` (`online|offline`), se persiste como verificación
  de conectividad en `devices.online_state` + `devices.online_probed_at` y prevalece sobre la
  inferencia por integración mientras esté fresca.
- **RF-153.4**: La availability nunca modifica `door_state`, `presence_state`, visitas ni genera
  `ABSENT`; es solo conectividad.

## RF-154: Sonda de cámaras bajo demanda

- **RF-154.1**: `CAMERA` se clasifica por categoría propia y no usa `last_seen_at`.
- **RF-154.2**: La sonda valida alcance del stream RTSP (ffprobe con timeout acotado; fallback TCP
  al puerto) y persiste `online_state`/`online_probed_at`.
- **RF-154.3**: La sonda se ejecuta solo al cargar el panel o pulsar «Comprobar dispositivos»,
  nunca en el poll periódico.
- **RF-154.4**: Sin sonda fresca el estado es `unknown`; una cámara deshabilitada o sin
  `rtsp_url` se reporta `unknown` con motivo y no se sondea.
- **RF-154.5**: Las credenciales RTSP nunca se escriben en logs ni en la respuesta HTTP.

## RF-155: Contrato del panel de dispositivos

- **RF-155.1**: `GET /dashboard-api/device-status` mantiene la forma y añade
  `liveness_source` y `liveness_reason` por dispositivo.
- **RF-155.2**: `POST /dashboard-api/ping-all-devices` acepta `verify_cameras` (default `false`).
- **RF-155.3**: Zigbee devuelve `checked_via="ZIGBEE"` sin sonda Tuya; cámara devuelve
  `checked_via="CAMERA"`; cámara nunca se reporta como `HEARTBEAT`.
- **RF-155.4**: Los contadores `online/offline/unknown` del pack siguen sumando `total`.

## RF-156: Presentación en `/dashboard`

- **RF-156.1**: Zigbee se etiqueta «vía Zigbee2MQTT»; cámara «vía sonda»; nunca Zigbee «vía Tuya».
- **RF-156.2**: Los estados `unknown` muestran el motivo (`sin señal reciente`, `sin verificar`,
  `esperando primera señal`, etc.) en lugar de un texto genérico.
- **RF-156.3**: `autoPingDevicesIfRoomHasPack()` y «Comprobar dispositivos» solicitan
  `verify_tuya` y `verify_cameras` solo para los transportes que correspondan.

## RF-157: Verificación

- **RF-157.1**: Unit de la política de liveness (Zigbee, cámara, legacy, `tuya_cloud`) y del
  parseo RTSP.
- **RF-157.2**: Bloque de runner F92 que comprueba sala 14, ausencia de sonda Tuya para Zigbee,
  rama de cámara y coherencia de contadores.
- **RF-157.3**: Regresión completa `bash api/bin/run-tests.sh` con 0 failures.
- **RF-157.4**: Verificación manual en `/dashboard`: pack `Pack Zigbee` en verde con los 9
  dispositivos cuando las cámaras respondan.

---

# Fase 91: Integración Zigbee aislada en `almacenZigbee`

## Contexto y decisiones aprobadas

Los tres dispositivos validados en el banco se integrarán en una topología nueva y aislada, sin
modificar el almacén de bebidas existente ni reactivar ningún poller o lectura periódica de Tuya.
La fuente de señal es exclusivamente MQTT push local (Zigbee2MQTT → Mosquitto).

Decisiones del operador que esta fase debe cumplir:

- Pack nuevo `Pack Zigbee` (`PACK_ZIGBEE`) y sala nueva `almacenZigbee` de tipo
  `ALMACEN_BEBIDAS`, independientes del almacén actual.
- El relé será **luz operativa**, controlable por la coreografía y manualmente desde el panel.
- Se intentará un algoritmo de presencia basado solo en el radar; el algoritmo de fusión con
  cámara **no se elimina** y queda seleccionable como salvaguarda.
- Los nombres MQTT `*-oficina` no se usarán en producción; se sustituyen por nombres definitivos.
- Objetivo de aceptación: **cero efectos falsos** (visitas, grabaciones, aperturas o luces
  provocadas por presencia no confirmada). No se promete que el radar físico nunca emita una
  señal errónea; se exige que el sistema no actúe sobre ella.
- La detección no puede depender de que la sala esté vacía un tiempo mínimo ni de que exista una
  ventana sin ocupación: debe soportar ocupación continua de 24 h o más.
- Ninguna decisión de esta fase puede introducir polling Tuya. F74/RF-87 y F78/RF-101 siguen
  vigentes sin excepción.

### Identidad de la provisión

| Elemento | Valor obligatorio |
|---|---|
| Tipo de sala | `ALMACEN_BEBIDAS` existente (no se crea otro tipo) |
| Código de sala | `almacenZigbee` |
| Nombre del pack | `Pack Zigbee` |
| Código del pack | `PACK_ZIGBEE` |
| Puerta | `PROXIMITY`, IEEE `0xc09b9efffef431fb`, etiqueta `Zigbee · Puerta · almacenZigbee` |
| Presencia | `PRESENCE`, IEEE `0xa4c138b2a3c49dbe`, etiqueta `Zigbee · Presencia · almacenZigbee` |
| Luz | `SWITCH`, IEEE `0xf044d3fffecd9e8e`, etiqueta `Zigbee · Luz · almacenZigbee` |
| Nombres MQTT | `almacen-zb-puerta`, `almacen-zb-presencia`, `almacen-zb-luz` |

## RF-143: Provisión aislada de pack, sala y dispositivos

- **RF-143.1**: Debe existir una sala nueva con código exacto `almacenZigbee` y tipo
  `ALMACEN_BEBIDAS`. No se reutiliza ni se renombra la sala del almacén actual.
- **RF-143.2**: Debe existir un pack nuevo `Pack Zigbee` con código `PACK_ZIGBEE`, asociado
  exclusivamente a `almacenZigbee`.
- **RF-143.3**: La sala se vincula al pack mediante el flujo canónico
  `device → pack → room`; no se crea una relación directa dispositivo-habitación.
- **RF-143.4**: Se registran exactamente los tres dispositivos de la tabla de identidad, con
  `external_id` igual al IEEE estable y sin duplicar los dispositivos del banco.
- **RF-143.5**: El provisioning es idempotente y falla cerrado ante colisiones de código, pack o
  `(kind, external_id)`; no modifica otras salas, packs ni dispositivos.
- **RF-143.6**: La provisión no habilita MQTT, no arranca workers, no instala systemd y no
  contacta con Tuya ni con el broker.
- **RF-143.7**: `almacenZigbee` debe funcionar sin cámaras. La ausencia de cámara es un estado
  válido y visible, no un error de configuración.

## RF-144: Alta y distinción de dispositivos en `/panel`

- **RF-144.1**: El panel debe permitir crear y editar habitaciones con código, tipo, notas y pack
  asignado; la asignación de pack usa el endpoint canónico `apply-pack`.
- **RF-144.2**: El panel debe permitir crear el pack, editarlo y añadir dispositivos dentro de él.
- **RF-144.3**: El alta de un dispositivo exige un pack seleccionado; no se ofrece un guardado que
  el contrato vaya a rechazar. “Sin pack” solo puede existir en inventario importado o edición
  explícita.
- **RF-144.4**: Cada dispositivo debe declarar un atributo explícito `transport` con valores
  `TUYA`, `ZIGBEE2MQTT`, `LOCAL`, `SIMULATED` o `UNKNOWN`. Los dispositivos se distinguen por
  `kind` (función) y `transport` (origen), no por el nombre del pack ni por heurísticas.
- **RF-144.5**: `transport` se expone de forma aditiva en las respuestas de dispositivos, pack y
  detalle de sala. Las filas existentes sin clasificar se muestran como `UNKNOWN` (“origen sin
  declarar”); no se infiere Tuya ni Zigbee a partir de `kind`, `external_id` o metadatos.
- **RF-144.6**: El panel muestra una insignia visible de transporte y una etiqueta de estado de
  provisión: borrador, asociado, pendiente de mapping, esperando primera señal, operativo,
  degradado o atención.
- **RF-144.7**: La sala `almacenZigbee` se presenta como piloto Zigbee independiente y no se
  confunde visualmente con el almacén existente.
- **RF-144.8**: Los formularios nuevos deben ser operables por teclado, con diálogo accesible,
  foco gestionado y anuncios `aria-live` para asociaciones y errores.

## RF-145: Ingesta MQTT definitiva de puerta y presencia

- **RF-145.1**: Los topics definitivos son `zigbee2mqtt/almacen-zb-puerta`,
  `zigbee2mqtt/almacen-zb-presencia` y `zigbee2mqtt/almacen-zb-luz`. El mapa productivo no puede
  contener nombres `*-oficina`.
- **RF-145.2**: La puerta mapea `contact=true → OPEN` y `contact=false → CLOSED`. Esta semántica
  debe probarse explícitamente para evitar una inversión que afecte a coreografía, luz y salidas.
- **RF-145.3**: La presencia mapea `presence=true → PRESENT` y `presence=false → ABSENT`.
  `illuminance`, `target_distance`, `linkquality`, ajustes de radar, `update` y metadatos OTA no
  generan eventos de dominio.
- **RF-145.4**: `availability` es solo telemetría de disponibilidad. `offline` no equivale a
  ausencia, no cierra estancia, no apaga la luz y no crea un evento de salida.
- **RF-145.5**: Todo evento se audita con `provider=ZIGBEE2MQTT`, topic, entidad, valor,
  `received_at` UTC con milisegundos y motivo de aplicación o descarte. No se guarda el payload
  completo si contiene datos innecesarios.
- **RF-145.6**: El orden y la deduplicación siguen siendo responsabilidad del dominio. Una
  reentrega MQTT no puede producir una segunda transición; una transición real posterior con el
  mismo valor sí debe aplicarse.
- **RF-145.7**: El arranque tardío del consumidor no puede convertir un estado retenido o cacheado
  en una transición nueva. Los estados de arranque se etiquetan como `bootstrap`, con edad, y solo
  actualizan el último valor conocido.
- **RF-145.8**: La configuración MQTT recomendada es QoS 1 para puerta y relé, QoS 0 para el
  radar, `retain=true` solo para puerta y relé, y filtrado de atributos del radar no usados. Cualquier
  cambio debe quedar documentado por dispositivo.
- **RF-145.9**: El consumidor no ejecuta `/get`, interview remoto ni ninguna lectura bajo demanda
  sobre `contact` o `presence`; ambos son push-only.
- **RF-145.10**: El flujo Zigbee no importa, instancia ni invoca clientes, credenciales, URLs o
  temporizadores de Tuya. Una guardia automática debe impedirlo.

## RF-146: Buffer de entrada duradero con ACK posterior a persistencia

- **RF-146.1**: Se sustituye el consumo directo con `mosquitto_sub` por un ingreso MQTT que
  confirma QoS 1 **solo después** de persistir el mensaje en un spool local duradero. No se
  confirma al broker un evento que todavía no está en disco.
- **RF-146.2**: Cada registro del spool contiene versión de esquema, topic, payload, hash,
  `received_at`, QoS, flag de duplicado y estado de procesamiento. La escritura usa fichero
  temporal, `fsync` del fichero y del directorio, y `rename` atómico.
- **RF-146.3**: Un consumidor de dominio separado procesa el spool en orden, normaliza y entrega a
  `IotSessionService`. No se elimina ni marca como completado un registro antes de confirmar el
  procesamiento del dominio.
- **RF-146.4**: La garantía contratada es **at-least-once desde el broker hasta el spool** más
  idempotencia de dominio. No se declara exactly-once ni atomicidad entre broker y base de datos.
- **RF-146.5**: Ante fallo de dominio se aplica reintento con backoff acotado y, tras el límite,
  cuarentena con diagnóstico. Un registro corrupto no bloquea el resto.
- **RF-146.6**: El spool tiene límites de antigüedad, número y tamaño. Al alcanzarlos se aplica
  backpressure o se detiene el ACK; nunca se descartan silenciosamente eventos para “seguir
  consumiendo”.
- **RF-146.7**: Existe una herramienta de inspección y replay manual del spool. El replay no
  consulta sensores, no usa Tuya y no duplica efectos gracias a la deduplicación de dominio.
- **RF-146.8**: Se exponen métricas operativas: pendientes, procesados, cuarentena, antigüedad del
  más antiguo, última recepción y última entrega al dominio.
- **RF-146.9**: El spool vive fuera de Git, con permisos restrictivos, y no contiene credenciales
  MQTT ni datos de Tuya.

## RF-147: Luz Zigbee operativa y control manual

- **RF-147.1**: El ZBMINIL2 se integra como `SWITCH` operativo, no como mera telemetría. La
  coreografía existente puede encenderlo y apagarlo.
- **RF-147.2**: Las órdenes se publican en `zigbee2mqtt/almacen-zb-luz/set` con
  `{"state":"ON"}` o `{"state":"OFF"}` y QoS 1. No se usa `TOGGLE` ni se hacen lecturas repetidas.
- **RF-147.3**: Una orden solo se considera aplicada cuando llega un reporte de estado MQTT con el
  valor solicitado. El PUBACK del broker solo prueba entrega al broker, no cambio físico.
- **RF-147.4**: Si no llega confirmación dentro de un timeout configurable, el estado queda
  `unconfirmed` con auditoría y el panel lo muestra. No hay reintentos infinitos ni polling.
- **RF-147.5**: Zigbee2MQTT debe configurarse con `optimistic:false` y `power_on_behavior:off`
  para este dispositivo. Los 2–3 reportes por orden se deduplican.
- **RF-147.6**: El panel permite control manual `ON`/`OFF` con la misma autorización que las
  acciones del almacén. La acción manual queda auditada con usuario, hora y resultado.
- **RF-147.7**: Un cambio manual físico del interruptor actualiza el panel por push, sin sondeo.
- **RF-147.8**: La instalación eléctrica del relé la realiza únicamente un electricista autorizado,
  con circuito desenergizado y comprobación final. El software no sustituye ninguna medida de
  seguridad eléctrica.

## RF-148: Algoritmo de presencia por radar con cámara conservada como respaldo

- **RF-148.1**: Deben existir modos de decisión por sala configurables:
  `camera_fusion` (comportamiento F88 actual), `radar_door` (radar con corroboración de puerta, sin
  cámara), `radar_only_shadow` (calcula radar-only pero no actúa), `radar_only` (radar como
  decisión principal, sin cámara ni requisito de puerta) y `mixed` (puerta cerrada → `radar_door`;
  puerta abierta → `radar_only`, para salidas con la puerta abierta).
- **RF-148.2**: El modo por defecto de `almacenZigbee` será `mixed` hasta completar la aceptación;
  `radar_only` solo se activa tras aprobación explícita. El modo `camera_fusion` se
  conserva intacto para las salas actuales y como rollback.
- **RF-148.3**: El algoritmo parte de los eventos push recibidos, no de lecturas adicionales. Cada
  episodio de presencia se evalúa con evidencia temporal: número de reportes, separación entre
  ellos, duración del episodio, transición de subida, huecos y corroboración de puerta si el modo
  la admite.
- **RF-148.4**: La presencia candidata se confirma al alcanzar el umbral configurado. La
  configuración mínima por tipo de sala incluye: reportes de confirmación, ventana de confirmación,
  duración mínima del episodio, tiempo de sostenimiento ante huecos, reportes de ausencia, ventana
  de ausencia, ventana de puerta y antigüedad máxima.
- **RF-148.5**: `ABSENT` explícito se aplica siempre y no puede quedar bloqueado por un filtro de
  ruido. La ausencia se confirma con los reportes configurados o con la combinación equivalente que
  se apruebe en diseño; la falta de reportes por sí sola **no** confirma ausencia.
- **RF-148.6**: Un sensor que deja de reportar se marca `stale`/`sin datos`, conserva el último
  estado confirmado y no simula una salida. La interfaz no pinta ocupación confirmada con datos
  vencidos.
- **RF-148.7**: La confirmación de presencia nunca se basa en `target_distance`, iluminancia ni
  LQI. `target_distance` puede mostrarse como diagnóstico.
- **RF-148.8**: El algoritmo debe soportar ocupación continua de 24 h o más sin exigir una sala
  vacía previa, sin cierres automáticos por tiempo y sin degradar una presencia sostenida.
- **RF-148.9**: Un `PRESENT` que no alcanza evidencia suficiente se audita como
  `uncorroborated`/`candidate` y no crea visita, grabación, apertura ni luz. El objetivo de
  aceptación es cero efectos falsos, aunque el sensor emita señales erróneas.
- **RF-148.10**: En `radar_only_shadow` se registran en paralelo la decisión radar y la decisión de
  referencia (cámara o puerta) para medir discrepancias, sin cambiar el comportamiento operativo.
- **RF-148.11**: El algoritmo de cámara de F88 no se elimina ni se desactiva globalmente. Sigue
  disponible por configuración y se usa como referencia/rollback.
- **RF-148.12**: La decisión final, el modo, la evidencia, el motivo de descarte y las marcas de
  frescura se exponen de forma aditiva al panel y a la auditoría.

## RF-149: Panel del almacén Zigbee

- **RF-149.1**: `/almacen` debe poder operar la sala `almacenZigbee` sin mezclarla con el almacén
  actual; la selección de sala y el título deben identificar el piloto Zigbee.
- **RF-149.2**: El panel muestra para cada sensor: transporte, valor confirmado, edad del último
  evento, estado `stale`, modo de presencia y motivo de descarte cuando aplique.
- **RF-149.3**: Se distingue visualmente presencia confirmada, presencia candidata/no corroborada y
  ausencia confirmada. No se usa el mismo indicador para las tres.
- **RF-149.4**: Se muestra la salud del buffer: pendientes, cuarentena, antigüedad y última entrega.
- **RF-149.5**: El panel permite controlar la luz Zigbee y muestra el resultado confirmado, la orden
  pendiente o el fallo, sin polling.
- **RF-149.6**: El panel no ofrece “refrescar sensores” ni ninguna acción que pueda derivar en una
  lectura Tuya para los dispositivos Zigbee.
- **RF-149.7**: Los estados de transporte, provisión y frescura se comunican con texto además de
  color y son accesibles por teclado y lector de pantalla.

## RF-150: Aceptación, despliegue gradual y rollback

- **RF-150.1**: Antes de activar producción deben pasar las pruebas unitarias, de integración y la
  regresión completa `bash api/bin/run-tests.sh` con 0 fallos.
- **RF-150.2**: La aceptación física incluye: 10 ciclos de puerta con orden y deduplicación;
  entrada, permanencia y salida real; ocupación continua prolongada; periodos de sala vacía sin
  efectos falsos; ciclos de luz con confirmación; reinicio de worker, broker y base de datos; y
  recuperación del spool.
- **RF-150.3**: La aceptación de presencia exige cero visitas, grabaciones, luces o aperturas
  provocadas por presencia no confirmada, y cero entradas reales perdidas en el guion de pruebas.
  Los falsos `PRESENT` crudos se documentan y deben quedar descartados por el algoritmo.
- **RF-150.4**: La validación debe cubrir tanto actividad como ocupación continua de al menos 24 h;
  no se exige que la sala esté vacía durante un tiempo predeterminado.
- **RF-150.5**: La migración es por dispositivo: puerta, presencia y luz. Cada una tiene criterio de
  aceptación, ventana, responsable y rollback individual.
- **RF-150.6**: El rollback desactiva solo la fuente Zigbee del dispositivo afectado, restaura la
  fuente anterior si existe y conserva auditoría, spool y topología. No borra datos.
- **RF-150.7**: Las guardias F74/F78 deben demostrar que no aparece ningún poller, temporizador,
  REST Tuya ni servicio eliminado. BLOCK 35 y las guardias F90 siguen en verde.
- **RF-150.8**: El cierre de cada fase debe informar cambios, verificación y siguiente fase, y
  actualizar los cuatro documentos SDD con los resultados reales.

## RF-151: Endurecimiento del canal local

- **RF-151.1**: El broker MQTT y la UI de Zigbee2MQTT permanecen en loopback o red de confianza,
  con autenticación y ACL aprobadas antes de exponerse fuera de ese límite.
- **RF-151.2**: Las credenciales MQTT no se pasan como argumentos de proceso ni se escriben en
  logs, mapas o spool. El ingreso las lee de entorno o fichero restringido.
- **RF-151.3**: `POST /almacen-api/motion` se restringe a loopback, worker autenticado o proxy de
  confianza; no puede aceptar movimiento arbitrario desde la LAN sin control.
- **RF-151.4**: Las herramientas de replay e inspección del spool son de solo lectura por defecto;
  el replay requiere confirmación explícita y deja auditoría.
- **RF-151.5**: Los backups de Zigbee2MQTT y del spool no se versionan y conservan permisos
  restrictivos.

# Fase 90: Integración de software Zigbee local — software, banco y dispositivos

## Contexto y alcance

Esta entrega implementa únicamente el software host-agnóstico previo a hardware; no instala,
configura ni despliega el broker, Zigbee2MQTT o hardware. La validación de modelos y la migración
física quedan para una fase posterior. Parte del antecedente
`.specs/specs/plan-control-local.md`: la PoC previa de control local Tuya no migra producción
y sus hallazgos no prueban capacidades de los equipos Zigbee nuevos.

El orden aprobado es: banco de pruebas en la oficina; tras su aceptación, los mismos equipos
se instalarán en el almacén de bebidas del hotel. La coexistencia con Tuya será temporal y la
migración será de un dispositivo cada vez, con rollback por dispositivo.

Hardware confirmado para recepción, no para capacidades aún verificadas:

| Rol previsto | Equipo |
|---|---|
| Coordinador | SONOFF Dongle-M EFR32MG24 con PoE y Ethernet |
| Puerta | SONOFF SNZB-04P |
| Presencia | SONOFF SNZB-06P |
| Relé | SONOFF ZBMINIL2 sin neutro |

## RF-133: Arquitectura local y continuidad del dominio

- **RF-133.1**: La integración prevista usa Zigbee2MQTT y Mosquitto locales, seguidos por un
  adaptador MQTT hacia el `IotSessionService` existente.
- **RF-133.2**: El adaptador conservará el modelo canónico `device → pack → room`; no creará
  una asociación paralela directa de dispositivo a habitación.
- **RF-133.3**: Los cambios de puerta y presencia entrarán como eventos push. Se conservarán
  orden por `occurred_at`, deduplicación y auditoría de eventos recibidos/aplicados/descartados.
- **RF-133.4**: No se introducirá polling continuo de Tuya ni se reactivará ningún poller
  eliminado. Tuya queda solo como coexistencia temporal del dispositivo aún no migrado.

## RF-134: Descubrimiento y banco de pruebas

- **RF-134.1**: Antes de diseñar mapeos definitivos, se descubrirán en Zigbee2MQTT las
  exposiciones, valores, disponibilidad de batería y comportamiento de cada equipo recibido.
  Ninguna capacidad no observada se da por garantizada en esta especificación.
- **RF-134.2**: El banco de oficina verificará recepción MQTT, reinicio/reconexión, eventos de
  puerta, eventos de presencia y el control previsto del relé, con evidencia fechada por equipo.
- **RF-134.3**: No se autoriza el traslado al almacén hasta aprobar los documentos actualizados
  de requisitos, diseño, contratos y tareas con los hallazgos reales del banco.

## RF-135: Migración, seguridad y rollback

- **RF-135.1**: En el almacén se migrará un único dispositivo por vez; el dispositivo Tuya
  equivalente no se retirará hasta que se acepte la recepción del sustituto.
- **RF-135.2**: Cada corte tendrá criterios de aceptación, ventana, responsable y rollback al
  dispositivo Tuya anterior sin modificar el modelo de dominio.
- **RF-135.3**: El ZBMINIL2 es trabajo eléctrico obligatorio: solo un electricista disponible y
  autorizado podrá instalarlo, con circuito desenergizado, verificación de ausencia de tensión y
  comprobación final conforme a normativa local. No se permiten pruebas, cableado ni cambios en
  tensión por personal no cualificado.

## RF-136: Consumidor MQTT local, apagado por defecto

- **RF-136.1**: Implementar un worker PHP independiente del host, configurable por variables de
  entorno para activar/desactivar, host/puerto del broker, prefijo de topic y archivo JSON de mapa.
  El default es `ZIGBEE_MQTT_ENABLED=false`; no se inicia desde `start-all.sh`, systemd ni cron en
  esta entrega. Si se habilita, un mapa ausente o sin dispositivos debe hacer fallar el arranque.
- **RF-136.2**: El transporte usa `mosquitto_sub` (cliente oficial Mosquitto, MQTT 3.1.1 o posterior)
  con argumentos sin shell. Se elige el binario ya asociado al broker planificado en vez de añadir
  un paquete PHP/Node o implementar el protocolo MQTT propio. La presencia del binario se valida
  solamente al activar el worker; no se instala en este cambio.
- **RF-136.3**: El mapa configurable relaciona topic Zigbee2MQTT con `device.external_id` y define
  explícitamente para cada entidad estándar `contact`, `occupancy` o `state` el sensor canónico y
  los valores admitidos. No habrá conversiones implícitas ni mappings específicos de SNZB. Los
  mensajes `availability` solo son telemetría de disponibilidad y nunca se convierten en ABSENT.
- **RF-136.4**: El worker resuelve el dispositivo por `external_id`, luego la habitación por el pack
  (`device → pack → room`) y entrega cada señal válida a `IotSessionService::processEvent()`. No
  escribe `iot_sessions`, `presence_events` ni otro estado de dominio directamente. Los eventos
  guardan proveedor `ZIGBEE2MQTT`, hora de recepción UTC, metadatos acotados y un identificador
  determinista por topic/mensaje/entidad/segundo de recepción para soportar reentrega QoS y
  deduplicación existente sin colapsar transiciones posteriores al mismo valor.
- **RF-136.5**: Mensajes malformados, topic/dispositivo desconocido, entidad sin mapping y valor no
  permitido se descartan con diagnóstico sin mutar estado. Una desconexión/fin del cliente MQTT se
  reintenta con backoff exponencial acotado. El worker no invoca APIs Tuya, no lee credenciales de
  Tuya y no añade temporizadores, pollers ni lógica de sondeo cloud.
- **RF-136.6**: Se provee modo de entrada simulada por stdin/dry-run y tests unitarios sin broker,
  hardware, red ni base de datos para mapping, validación, deduplicación e incremento de backoff.
  La guardia de regresión debe comprobar que el worker permanece deshabilitado por defecto y no
  contiene una ruta de acceso a Tuya.
- **RF-136.7**: Se amplía la enumeración de `presence_events.provider` para auditar la nueva fuente.
  No se añaden rutas HTTP ni se cambia la forma de contratos existentes.
- **RF-136.8**: Esta entrega no provisiona devices/packs, no decide host definitivo, autenticación,
  TLS ni ACL del broker, no instala/configura Zigbee2MQTT/Mosquitto y no habilita servicios.
  Esas decisiones y la comprobación de payloads reales siguen bloqueadas hasta recibir hardware.
- **RF-136.9**: La suscripción usará QoS 1 y client id persistente configurable para permitir cola
  MQTT durante desconexión. Es entrega al menos una vez, no exactly-once: un fallo de base de datos
  tras la recepción puede requerir reconciliación; no se afirmará garantía superior a la del broker.
- **RF-136.10**: El worker construirá el mismo grafo de dominio que el API mediante una fábrica
  compartida; no duplicará reglas ni efectos post-commit. El consumidor no incorporará cliente ni
  llamadas REST Tuya, sondeos o temporizadores. Los efectos de actuador ya existentes en
  `IotSessionService` conservan su provider configurado para dispositivos aún no migrados.

## RF-137: Paquete de despliegue reproducible y aislado

- **RF-137.1**: Se entrega `deploy/zigbee/` como proyecto Compose propio con nombre de proyecto,
  red, puertos, volúmenes y directorios de datos exclusivos. No forma parte del despliegue de la
  aplicación hotelera ni se enlaza desde sus scripts de arranque.
- **RF-137.2**: El paquete es host-agnóstico: no contiene IPs de `oficina`, rutas absolutas de
  `oficina`, nombres de usuario del host ni referencias al árbol de trabajo local. Todo lo
  dependiente del host se declara en `.env`, con `.env.example` sin secretos.
- **RF-137.3**: Las imágenes de Mosquitto y Zigbee2MQTT se fijan obligatoriamente por variables
  (`MOSQUITTO_IMAGE`, `Z2M_IMAGE`). El despliegue falla cerrado si no están definidas o si usan
  `latest`; no se inventan versiones no verificables.
- **RF-137.4**: Por defecto los puertos publicados se ligan a `127.0.0.1` (broker MQTT y UI de
  Zigbee2MQTT), sin exposición a Internet. El cambio de bind requiere edición explícita y
  revisión de firewall por el operador del host definitivo.
- **RF-137.5**: El paquete no usa `privileged`, `network_mode: host`, namespaces PID/red del
  host ni montajes de `/`, `/dev`, del socket de Docker o del home completo. Aplica
  `cap_drop: [ALL]`, solo las capabilities imprescindibles, `no-new-privileges`, límites de
  CPU/memoria/PIDs, `read_only` donde sea viable, `tmpfs` mínimos y logs acotados.
- **RF-137.6**: Zigbee2MQTT se configura para adaptador TCP (`ZIGBEE_ADAPTER_HOST`,
  `ZIGBEE_ADAPTER_PORT=6638`), `adapter: ember`, `baudrate: 115200` y `rtscts: false` como
  valores iniciales a validar en banco. `permit_join: false` es el default. No se asumen
  modelos, entidades ni topics SNZB.
- **RF-137.7**: Los contenedores corren con `user:` no-root configurable
  (`MOSQUITTO_UID/GID`, `Z2M_UID/GID`), valores numéricos distintos de `0`. Los bind mounts de
  datos y el fichero de contraseñas pertenecen a esos UID/GID; los valores `1883`/`1000` son
  iniciales y deben confirmarse con las imágenes fijadas en el host real.

## RF-138: Preflight de solo lectura y despliegue idempotente

- **RF-138.1**: `preflight.sh` es estrictamente de solo lectura: comprueba Docker y Docker
  Compose, espacio libre mínimo, puertos libres, alcanzabilidad TCP del dongle y ausencia de
  otro proyecto Compose con el mismo nombre. No instala, reinicia, crea contenedores ni modifica
  el sistema; falla cerrado con diagnóstico claro.
- **RF-138.2**: `deploy.sh` valida `.env`, plantillas, UID/GID numéricos no-root y preflight
  antes de actuar. Como root crea/ajusta solo los directorios de datos del proyecto con modo
  `0700` y propietario configurado, y deja `passwd` en `0400`; sin root exige que esos
  propietarios ya sean correctos y aborta con instrucciones, sin elevar privilegios ni hacer
  `chown` silencioso. No sobrescribe secretos ni configuración existente, no imprime secretos y
  levanta únicamente su proyecto Compose.
- **RF-138.3**: Los secretos (credenciales MQTT, `secret.yaml`, `database.db` y backups) se
  provisionan fuera de Git. El repositorio solo contiene plantillas con placeholders inválidos
  evidentes y documentados.
- **RF-138.4**: Un fallo de validación, preflight o provisión deja el host sin contenedores
  nuevos del proyecto y sin cambios en servicios existentes.

## RF-139: Verificación, backup, restore y rollback

- **RF-139.1**: `verify.sh` comprueba estado y salud de los contenedores del proyecto, que los
  listeners estén ligados a loopback por defecto, una prueba MQTT controlada con el topic de
  verificación y que los logs recientes no contengan secretos. No modifica servicios del sistema.
- **RF-139.2**: `backup.sh` genera un `tar.gz` con configuración y datos de Zigbee2MQTT
  (incluyendo `database.db`, `configuration.yaml`, `secret.yaml` y `coordinator_backup.json`
  cuando exista) y su `sha256`, sin imprimir contenido. Los backups son locales, restrictivos y
  quedan fuera de Git.
- **RF-139.3**: `restore.sh` exige confirmación explícita, verifica el archivo y restaura en un
  destino nuevo; no sobrescribe datos vivos. Advierte de que, antes de promover, el
  administrador debe ajustar manualmente los propietarios de `data/` a los UID/GID configurados
  (no ejecuta `chown`). La promoción a producción es un paso manual del operador tras parar el
  proyecto.
- **RF-139.4**: `rollback.sh` ejecuta únicamente el `down` del proyecto Compose y conserva
  volúmenes y datos. La eliminación de datos nunca es la acción por defecto.

## RF-140: No interferencia con el host de banco

- **RF-140.1**: El paquete no modifica red, Docker preexistente, firewall, systemd, servicios del
  sistema, escritorio ni agentes de cámara. No se añaden unidades, cron ni wiring en
  `start-all.sh`/`stop-all.sh`.
- **RF-140.2**: `oficina` se considera banco de pruebas y ordenador de trabajo: no se ejecuta el
  despliegue ni se toca su Docker, red o servicios como parte de esta entrega.
- **RF-140.3**: La verificación de no interferencia se realiza con tests estáticos: no se
  requieren Docker, red, broker ni hardware para aprobar la entrega.

## RF-141: Pruebas y entrega pre-host

- **RF-141.1**: Se añade `api/tests/Unit/ZigbeeDeployPackageTest.php` auto-descubierto con
  comprobaciones de archivos, prohibiciones de seguridad, binds loopback, `permit_join: false`,
  imágenes sin `latest`, ausencia de secretos/IPs/rutas de `oficina`, `set -eu` en scripts y
  ausencia de wiring en arranque/systemd.
- **RF-141.2**: Se añade BLOCK 63 al runner con marcadores F90 y guardias de no interferencia,
  sin Docker, red ni hardware.
- **RF-141.3**: La validación incluye `bash -n` de todos los scripts, parseo YAML con Python y
  `shellcheck` cuando esté disponible. El README declara requisitos, provisión de secretos,
  banco, traslado al host definitivo, backup/restore de la red Zigbee y rollback.
- **RF-141.4**: La entrega no afirma haber desplegado ni validado hardware; deja explícito qué
  falta cuando exista el host definitivo.

## RF-142: Inventario de los tres dispositivos validados en banco (2026-10-26)

- **RF-142.1**: Se documentan como emparejados y operativos en el banco `oficina`:
  `puerta-oficina` (SONOFF SNZB-04P, EndDevice, IEEE `0xc09b9efffef431fb`),
  `presencia-oficina` (Tuya ZY-M100-S_2, Router, IEEE `0xa4c138b2a3c49dbe`) y
  `luz-oficina` (SONOFF ZBMINIL2, EndDevice, IEEE `0xf044d3fffecd9e8e`).
- **RF-142.2**: Las capacidades documentadas deben ser observadas en Zigbee2MQTT; no se
  presuponen funciones por el nombre comercial ni por el manual del fabricante.
- **RF-142.3**: El SNZB-04P queda validado en banco para `contact` (cerrado/abierto), `tamper`,
  batería y persistencia tras reinicio. Su alcance/ubicación real sigue pendiente.
- **RF-142.4**: El ZY-M100-S_2 queda emparejado y publica `presence`, `illuminance` y parámetros
  de radar. Su retorno a `false`, falsos positivos, latencia, fiabilidad de `target_distance` y
  volumen de mensajes quedan pendientes de caracterización.
- **RF-142.5**: El ZBMINIL2 queda validado con lámpara en 3 ciclos ON/OFF, con confirmación de
  estado por MQTT y respuesta física. No es router Zigbee; `S1`/`S2` quedan sin conectar en la
  prueba. Botón físico, interruptor externo y comportamiento tras corte siguen pendientes.
- **RF-142.6**: La documentación de banco no contiene contraseñas, claves de red ni contenido de
  `.env`; los backups con secretos permanecen fuera de Git.

# Fase 1: Robustez firmware ESP32 QR Reader

## RF-1: Watchdog Timer
- **RF-1.1**: El ESP32 debe configurar un watchdog hardware (`esp_task_wdt_init`) con timeout de 60 segundos. (Nota de implementación: en Arduino-ESP32 core 3.x / IDF 5.x la llamada usa `esp_task_wdt_config_t{timeout_ms=60000, idle_core_mask=0, trigger_panic=true}`; en core 2.x legado `esp_task_wdt_init(60, true)`.)
- **RF-1.2**: El `loop()` principal debe resetear el watchdog (`esp_task_wdt_reset`) en cada iteración.
- **RF-1.3**: Si el código se bloquea >60s (delay infinito, deadlock, crash lógico), el watchdog debe forzar un reinicio automático del ESP32.

## RF-2: Eliminar delays bloqueantes del loop()
- **RF-2.1**: El `delay(1)` al final del loop (L639) se elimina → reemplazar por `yield()` o `vTaskDelay(1)`.
- **RF-2.2**: El `delay(1000)` en la ruta `hasPending && !ensureWiFi()` (L464) se reemplaza por una máquina de estados no bloqueante basada en `millis()`.
- **RF-2.3**: El `delay(3000)` en `relayPulse()` (L143) se reemplaza por un timer no bloqueante: `relayOn()` inmediato, `relayOff()` programado a `millis() + OPEN_DURATION_MS`.
- **RF-2.4**: El `delay(4500)` en `wifiConnectedFeedback()` (L102) se reemplaza por un timer no bloqueante: LED ON inmediato, LED OFF programado a `millis() + LED_ON_MS`.
- **RF-2.5**: Los `delay(500)` en `connectWithNvs()` (L181) y `delay(500)` en `ensureWiFi()` (L239) se mantienen en `setup()` (fuera del loop, no críticos).

## RF-3: Prevenir fragmentación de heap en construcción de JSON
- **RF-3.1**: Cada `String` usado para construir cuerpos JSON debe llamar a `.reserve(N)` antes de las concatenaciones, con N ≥ tamaño máximo esperado del cuerpo.
- **RF-3.2**: El `String body` en el POST de validación QR (L483) debe reservar 600 bytes.
- **RF-3.3**: El `String body` en `sendIdentify()` (L251) debe reservar 200 bytes.
- **RF-3.4**: El `String` del heartbeat batch (L534) debe reservar 250 bytes.
- **RF-3.5**: El `String` de command-result (L588-594) debe reservar 350 bytes.

## RF-4: Auto-reinicio si WiFi caído > 2 minutos
- **RF-4.1**: El ESP32 debe llevar un contador de tiempo sin WiFi (`wifiDownSince`).
- **RF-4.2**: En cada iteración del loop, si WiFi está desconectado y `wifiDownSince == 0`, registrar `millis()` actual.
- **RF-4.3**: Si WiFi sigue desconectado y han pasado >120 segundos desde `wifiDownSince`, ejecutar `ESP.restart()`.
- **RF-4.4**: Si WiFi se reconecta, reiniciar `wifiDownSince = 0`.

## RF-5: Regresión — mantener funcionalidad existente
- **RF-5.1**: El flujo de validación QR (POST /api/v1/qr/validate) debe seguir funcionando exactamente igual.
- **RF-5.2**: El relay debe activarse durante `OPEN_DURATION_MS` (3s) al recibir HTTP 200.
- **RF-5.3**: El heartbeat cada 30s debe seguir funcionando.
- **RF-5.4**: El botón identify (GPIO4) debe seguir funcionando.
- **RF-5.5**: El comando F33 (check SCANNER/LOCK) debe seguir funcionando.
- **RF-5.6**: La conexión WiFi vía NVS + WiFiManager debe seguir funcionando.
- **RF-5.7**: El LED de feedback (GPIO2) debe encenderse `LED_ON_MS` (4500ms) al conectar WiFi por primera vez.

## RF-6: Diagnóstico — log de heap
- **RF-6.1**: En cada heartbeat (cada 30s), incluir `ESP.getFreeHeap()` en el log Serial.
- **RF-6.2**: Si el heap libre baja de 20KB, loguear un warning.

---

# Fase 35: Detección de anomalías en el flujo de sensores

## Contexto

El sistema Cerraduras gobierna el ciclo de vida de una estancia hotelera mediante 4 máquinas de estado acopladas: **Stay** (RESERVED → OCCUPIED → EXITED → CLOSED), **Room** (FREE → RESERVED → OCCUPIED → FREE), **IoT Session** (door_state × presence_state), y **QR Credential** (issued → consumed → expired).

El flujo correcto de entrada y salida está gobernado por dos tipos de sensores físicos:
- **PROXIMITY** (contacto magnético en la puerta): valores `OPEN` / `CLOSED`
- **PRESENCE** (radar mmWave en la habitación): valores `PRESENT` / `ABSENT`

Una **anomalía** es cualquier secuencia de eventos de sensores que viola el flujo físico esperado dado el estado actual del sistema. No son bugs del software, sino señales de que algo inesperado está ocurriendo en el mundo físico (fallo de sensor, intrusión, fraude, olvido).

## Catálogo de anomalías (A1–A8)

### A1 — Presencia detectada sin apertura de puerta previa
- **RF-35.A1.1**: El sistema debe detectar cuando `presence_state` transita a `PRESENT` sin que exista un evento `PROXIMITY=OPEN` en la sesión IoT actual.
- **RF-35.A1.2**: La ventana de búsqueda hacia atrás para el evento de apertura debe ser desde `first_entry_at` del stay activo (si existe) o desde la última transición a `FREE` de la room.
- **RF-35.A1.3**: Severidad: **ALTA**.

### A2 — Presencia detectada en habitación sin stay activo
- **RF-35.A2.1**: El sistema debe detectar cuando `presence_state = PRESENT` y la room **no** tiene un stay en estado `OCCUPIED` ni `EXITED` (room efectivamente `FREE`).
- **RF-35.A2.2**: Esta anomalía cubre tanto la presencia inicial sin stay como la persistencia de presencia tras un checkout.
- **RF-35.A2.3**: Severidad: **ALTA**.

### A3 — Apertura de puerta sin QR validado y sin stay activo
- **RF-35.A3.1**: El sistema debe detectar cuando `door_state` transita a `OPEN` en una room cuyo stay más reciente no es `OCCUPIED` ni tiene un QR validado en los últimos N segundos (N = 30s por defecto, configurable).
- **RF-35.A3.2**: Quedan excluidas las aperturas por comando de administración (`LOCK_OPEN` vía dashboard).
- **RF-35.A3.3**: Severidad: **CRÍTICA**.

### A4 — Presencia persistente sin actividad de puerta durante tiempo prolongado
- **RF-35.A4.1**: El sistema debe detectar cuando `presence_state = PRESENT` de forma ininterrumpida durante más de `duracion_minutos + umbral_horas` (umbral por defecto: 2h) sin ningún evento `PROXIMITY` (ni OPEN ni CLOSED) en ese intervalo.
- **RF-35.A4.2**: Debe distinguirse del overstay normal (que también implica exceso de tiempo pero con actividad de puerta normal).
- **RF-35.A4.3**: Severidad: **ALTA** (posible huésped incapacitado o sensor atascado).

### A5 — Salida detectada (stay → EXITED) sin apertura de puerta de salida reciente
- **RF-35.A5.1**: El sistema debe detectar cuando la regla de salida dispara (`stay.status → EXITED`) pero el último `PROXIMITY=OPEN` ocurrió hace más de 2 horas (o nunca ocurrió tras el `first_entry_at`).
- **RF-35.A5.2**: Indica que el sensor de puerta falló en detectar la apertura de salida, o que la regla de salida se disparó incorrectamente por un falso ABSENT del radar.
- **RF-35.A5.3**: Severidad: **MEDIA**.

### A6 — Presencia detectada tras salida (re-entrada no autorizada)
- **RF-35.A6.1**: El sistema debe detectar cuando, tras un `EXITED` confirmado, se recibe un evento `PRESENCE=PRESENT` sin que exista un QR validado que justifique una nueva entrada.
- **RF-35.A6.2**: El periodo de vigilancia post-exit debe ser al menos hasta que la room sea asignada a un nuevo stay (o indefinidamente si la room queda FREE).
- **RF-35.A6.3**: Severidad: **ALTA**.

### A7 — Puerta abierta con ausencia prolongada (habitación desatendida)
- **RF-35.A7.1**: El sistema debe detectar cuando `door_state = OPEN` y `presence_state = ABSENT` de forma simultánea durante más de `max_open_absent_seconds` (por defecto: 120s).
- **RF-35.A7.2**: No debe activarse durante la salida normal (donde OPEN+ABSENT es transitorio hasta que la puerta se cierra).
- **RF-35.A7.3**: Severidad: **MEDIA**.

### A8 — Flapping de sensor (oscilación rápida de estado)
- **RF-35.A8.1**: El sistema debe detectar cuando un mismo sensor (PROXIMITY o PRESENCE) cambia de estado más de `flapping_threshold` veces dentro de una ventana de `flapping_window_seconds`.
- **RF-35.A8.2**: Umbrales por defecto: 5 transiciones en 30 segundos.
- **RF-35.A8.3**: Severidad: **BAJA** (hardware defectuoso, no evento de negocio).

## Requisitos funcionales del sistema de anomalías

### RF-35.1: Catálogo de anomalías
- **RF-35.1.1**: El sistema debe reconocer los 8 tipos de anomalía (A1–A8) definidos en el catálogo.
- **RF-35.1.2**: Cada tipo de anomalía tiene un código único, nombre, severidad, y descripción.
- **RF-35.1.3**: La severidad sigue la escala: `LOW`, `MEDIUM`, `HIGH`, `CRITICAL`.

### RF-35.2: Detección en tiempo real
- **RF-35.2.1**: La detección de anomalías debe ejecutarse como paso adicional en el pipeline de procesamiento de eventos de sensor (`IotSessionService::processEvent()`), después de actualizar el estado IoT y antes de evaluar la regla de salida.
- **RF-35.2.2**: Las anomalías A4 (presencia sin actividad de puerta), A7 (puerta abierta sin presencia) y A8 (flapping) requieren evaluación periódica además de por evento, ya que dependen de ventanas temporales.
- **RF-35.2.3**: Las anomalías deben detectarse en ambos modos: producción (Tuya/Pulsar) y simulación (`/sim/*`).

### RF-35.3: Estado y ciclo de vida
- **RF-35.3.1**: Cada anomalía detectada debe persistirse con estado: `OPEN`, `ACKNOWLEDGED`, `DISMISSED`.
- **RF-35.3.2**: Una anomalía `OPEN` no debe volver a generarse para la misma room y mismo tipo mientras la anterior no haya sido reconocida (deduplicación por room + tipo + estado OPEN).
- **RF-35.3.3**: Una anomalía `OPEN` debe transitar automáticamente a `DISMISSED` si la condición que la originó deja de cumplirse (ej. A7: se cierra la puerta).

### RF-35.4: Exposición en API
- **RF-35.4.1**: El endpoint `GET /api/v1/rooms/{id}/live` debe incluir las anomalías activas (`OPEN`) para esa room.
- **RF-35.4.2**: Debe existir un endpoint `GET /api/v1/anomalies` con filtros por room, severidad, tipo y estado.
- **RF-35.4.3**: Debe existir un endpoint `POST /api/v1/anomalies/{id}/acknowledge` para marcar una anomalía como revisada.

### RF-35.5: Trazabilidad y auditoría
- **RF-35.5.1**: Cada anomalía debe registrar `detected_at`, `room_id`, `stay_id` (si aplica), `anomaly_type`, y los `context_data` (snapshot del estado IoT en el momento de detección).
- **RF-35.5.2**: Los cambios de estado (`ACKNOWLEDGED`, `DISMISSED`) deben auditarse con `acted_by`.
- **RF-35.5.3**: Las anomalías no bloquean el flujo normal de negocio (QR, exit, lock). Son puramente informativas y de auditoría.

### RF-35.6: Dashboard
- **RF-35.6.1**: El panel debe mostrar un indicador visual de anomalías activas por room (badge/icono en la vista de rooms).
- **RF-35.6.2**: El panel debe tener una vista de lista de anomalías con filtros y capacidad de acknowledge.
- **RF-35.6.3**: Las anomalías de severidad `HIGH` o `CRITICAL` deben destacarse visualmente (color rojo/naranja) respecto a `MEDIUM` (amarillo) y `LOW` (gris).

---

# Fase 36: Monitoreo de batería del sensor de puerta MC400D

## Contexto

El sensor magnético de puerta MC400D (PROXIMITY) es el único dispositivo del sistema que funciona con pilas. La API de Tuya reporta el nivel de batería a través de los siguientes Data Points (DPs):

| DP Code | Descripción |
|----------|-------------|
| `battery_percentage` | Porcentaje de batería (0-100) |
| `battery_state` | Estado cualitativo (low/medium/high) |
| `battery_value` | Voltaje mV de la batería |

Estos DPs llegan en cada push webhook de Tuya (junto con `doorcontact_state` en cada evento de apertura/cierre) y también son consultables vía la API de Tuya `/v1.0/iot-03/devices/{id}/status`.

Actualmente el sistema recibe estos DPs pero los descarta sin persistirlos (clasificados como `INFO_DPS` en `TuyaSensorIngress`).

## Requisitos funcionales

### RF-36.1: Persistencia de batería desde push webhook
- **RF-36.1.1**: Cuando el webhook de Tuya notifica un evento del sensor MC400D que incluya el DP `battery_percentage`, el sistema debe persistir su valor en el campo `battery_pct` del dispositivo correspondiente en la tabla `devices`.
- **RF-36.1.2**: La persistencia debe ocurrir incluso si el resto de DPs del push son solo informativos (sin cambios en `doorcontact_state`).
- **RF-36.1.3**: El valor debe redondearse a entero (0-100).

### RF-36.2: Consulta de batería bajo demanda
- **RF-36.2.1**: Debe existir un endpoint que, dado un `device_id`, consulte la API de Tuya (`GET /v1.0/iot-03/devices/{id}/status`) y devuelva el valor actual de `battery_percentage`.
- **RF-36.2.2**: El valor consultado debe persistirse en `devices.battery_pct` tras cada consulta exitosa.
- **RF-36.2.3**: El endpoint debe funcionar tanto para dispositivos PROXIMITY como PRESENCE (si aplicara en el futuro).

### RF-36.3: Exposición de batería en API de dashboard
- **RF-36.3.1**: El endpoint `GET /dashboard-api/device-status?room_id=N` debe incluir el campo `battery_pct` para cada dispositivo.
- **RF-36.3.2**: El endpoint `GET /dashboard-api/pack-detail?pack_id=N` debe incluir el campo `battery_pct` para cada dispositivo.
- **RF-36.3.3**: El endpoint `GET /api/v1/rooms/{id}/live` debe incluir un campo `battery` con `{device_id, kind, label, pct, state}` para el dispositivo PROXIMITY de la habitación.

### RF-36.4: Umbrales de batería
- **RF-36.4.1**: El sistema debe clasificar el nivel de batería en 4 estados:
  - `"normal"`: `battery_pct > 20`
  - `"low"`: `10 < battery_pct <= 20`
  - `"critical"`: `battery_pct <= 10`
  - `"unknown"`: `battery_pct` es null
- **RF-36.4.2**: Esta clasificación debe aplicarse en todos los endpoints que exponen batería.

### RF-36.5: Panel de control
- **RF-36.5.1**: El CRM Panel debe mostrar, en el modal de detalle de habitación, el nivel de batería del sensor PROXIMITY (si existe en el pack).
- **RF-36.5.2**: El CRM Panel debe ofrecer un botón "Refrescar batería" que llame al endpoint on-demand y actualice el valor mostrado.
- **RF-36.5.3**: El dashboard de habitación (`dashboard.html`) debe mostrar el nivel de batería en el panel de dispositivos o sensores.

---

# Fase 37: Vista de anomalías con filtro de estado

## Contexto

F35 implementó la detección y listado de anomalías, pero la vista del panel solo mostraba anomalías `OPEN`. Al pulsar "Reconocer", la anomalía pasaba a `ACKNOWLEDGED` y desaparecía de la vista sin que el usuario pudiera consultarla después. Además, el worker `anomaly-scanner.php` solo auto-resolvía anomalías `OPEN`, dejando las `ACKNOWLEDGED` en un limbo perpetuo.

## Requisitos funcionales

### RF-37.1: Filtro de estado en el panel
- **RF-37.1.1**: El panel de anomalías debe incluir un filtro desplegable de estado con opciones: Pendientes (OPEN), Reconocidas (ACKNOWLEDGED), Histórico (DISMISSED), Todas (ALL).
- **RF-37.1.2**: El filtro por defecto debe ser OPEN (Pendientes), preservando el comportamiento actual.
- **RF-37.1.3**: Los demás filtros (habitación, tipo, severidad) deben combinarse con el filtro de estado.

### RF-37.2: Visualización adaptativa por estado
- **RF-37.2.1**: Cada fila de la tabla debe mostrar una columna "Estado" con badge de color (rojo=OPEN, naranja=ACKNOWLEDGED, verde=DISMISSED).
- **RF-37.2.2**: Solo las anomalías OPEN deben mostrar el botón "✓ Reconocer". Las ACKNOWLEDGED y DISMISSED deben mostrar quién actuó y cuándo.
- **RF-37.2.3**: El encabezado de la sección debe reflejar el filtro activo ("Anomalías — Pendientes", "Anomalías — Histórico", etc.).
- **RF-37.2.4**: El mensaje de lista vacía debe ser contextual ("Sin anomalías pendientes", "Sin anomalías reconocidas", etc.).

### RF-37.3: Auto-resolución de anomalías ACKNOWLEDGED
- **RF-37.3.1**: El worker `anomaly-scanner.php` debe evaluar tanto anomalías OPEN como ACKNOWLEDGED para auto-dismiss.
- **RF-37.3.2**: Cuando la condición desaparezca, una anomalía ACKNOWLEDGED debe transitar automáticamente a DISMISSED (igual que OPEN).

### RF-37.4: API — filtro "todas"
- **RF-37.4.1**: El endpoint `GET /api/v1/anomalies` debe soportar `status=ALL` para devolver anomalías de todos los estados.
- **RF-37.4.2**: Si no se especifica `status`, el comportamiento por defecto sigue siendo `OPEN` (retrocompatibilidad).

---
# Fase 38: Workers — Trabajadores del hotel con QR maestro

## Contexto

Actualmente el sistema solo gestiona QRs de huésped vinculados a estancias (`stays`). Los trabajadores del hotel (limpieza, mantenimiento, recepción, etc.) necesitan acceder a las habitaciones con un QR maestro permanente, sin estar sujetos a las reglas de estancia (cooldown, stay activo, time slots).

Cada trabajador tiene un QR fijo que actúa como llave universal. El sistema debe registrar cada entrada y salida, mostrar ocupación en tiempo real, y ofrecer métricas y alertas desde el panel CRM.

## RF-W1: CRUD de trabajadores

- **RF-W1.1**: El sistema debe permitir crear trabajadores con: nombre, rol, notas. El QR maestro se genera automáticamente al crear.
- **RF-W1.2**: El token QR se devuelve **una sola vez** en la respuesta de creación (mismo patrón que guest QR). Solo se persiste el hash SHA-256.
- **RF-W1.3**: El sistema debe permitir listar, ver detalle, editar y desactivar (soft delete) trabajadores.
- **RF-W1.4**: Al desactivar un trabajador (`active=false`), su QR debe quedar revocado inmediatamente.

## RF-W2: CRUD de roles de trabajador

- **RF-W2.1**: El sistema debe permitir crear, listar, editar y eliminar roles de trabajador.
- **RF-W2.2**: Cada rol define a qué `room_types` tiene acceso el trabajador (tabla pivote `worker_role_room_types`).
- **RF-W2.3**: No se puede eliminar un rol que tenga trabajadores asignados.

## RF-W3: Validación de QR maestro

- **RF-W3.1**: Endpoint `POST /api/v1/workers/qr/validate` que acepta `{token, room_id, device_id}`.
- **RF-W3.2**: El QR maestro **no** está sujeto a: cooldown de habitación, presencia de stay activo, time slots, ni límite de usos.
- **RF-W3.3**: El QR maestro **sí** verifica: firma HMAC, worker existe + activo, rol permite el room_type de la habitación.
- **RF-W3.4**: La validación exitosa abre la puerta y crea una `worker_session` (entrada).
- **RF-W3.5**: Si el worker ya tiene una sesión activa (no cerrada) en la misma habitación, se rechaza (no puede entrar dos veces sin haber salido).

## RF-W4: QR token del trabajador

- **RF-W4.1**: El token usa el mismo formato JWT que el guest QR, con discriminador `sub: "worker"` y claims: `wid` (worker_id), `jti`, `iat`, `exp`.
- **RF-W4.2**: La expiración del token es de ~10 años (QR fijo, no temporal).
- **RF-W4.3**: El endpoint `POST /api/v1/workers/{id}/qr` regenera el QR (revoca el anterior) y devuelve el nuevo token una sola vez.
- **RF-W4.4**: Al regenerar, se actualiza `workers.qr_jti` y `workers.qr_token_hash`. El token anterior deja de ser válido.

## RF-W5: Sesiones de trabajador (worker_sessions)

- **RF-W5.1**: Cada entrada de un trabajador a una habitación crea una `worker_session` con `entered_at`.
- **RF-W5.2**: La salida se detecta por sensores (no por QR). Cuando se detecta salida, se establece `exited_at` y `exit_kind` (EXIT_RULE o DOOR_EVENT).
- **RF-W5.3**: El sistema debe permitir consultar el histórico de sesiones de un trabajador y de una habitación.

## RF-W6: Regla de salida con trabajadores

- **RF-W6.1**: Escenario A — salida total (door CLOSED + absence sostenida): se cierran todas las `worker_sessions` activas en la habitación (`exit_kind=EXIT_RULE`), y luego se procesa el stay del huésped con el comportamiento actual.
- **RF-W6.2**: Escenario B — solo sale el worker (door CLOSED + presence PRESENT): al detectarse el cierre de puerta, si hay `worker_sessions` activas y presencia sigue detectada, se cierra la sesión más reciente del worker (`exit_kind=DOOR_EVENT`). El huésped se asume que permanece dentro.
- **RF-W6.3**: Se escribe un `access_event` con kind `WORKER_EXIT` por cada worker_session cerrada.

## RF-W7: Ocupación en tiempo real

- **RF-W7.1**: Endpoint `GET /api/v1/rooms/{id}/occupants` devuelve quién está dentro ahora: guests (stay activo) + workers (worker_sessions sin exited_at).
- **RF-W7.2**: Endpoint `GET /api/v1/workers/inside` devuelve todos los workers actualmente dentro de alguna habitación.

## RF-W8: Panel CRM — trabajadores y roles

- **RF-W8.1**: Vista de listado de trabajadores con filtro por rol y estado (activo/inactivo).
- **RF-W8.2**: Formulario de creación/edición con generación de QR (mostrado una sola vez).
- **RF-W8.3**: Vista de gestión de roles con asignación de room_types.
- **RF-W8.4**: Vista de detalle de trabajador con: historial de sesiones (habitación, entrada, salida, duración), contador de habitaciones visitadas hoy, ubicación actual, último acceso, tiempo medio por tipo de habitación.
- **RF-W8.5**: Vista de detalle de habitación enriquecida con: trabajadores que han entrado hoy, tiempo acumulado de servicio, último servicio.

## RF-W9: Alertas de trabajadores

- **RF-W9.1**: Alerta por tiempo excesivo: si un worker lleva más de X minutos (configurable, default 120) en una habitación, se genera una alerta visible en el panel.
- **RF-W9.2**: Alerta por hora extraña: si un worker entra a una habitación fuera del horario laboral configurable (default: 22:00–07:00), se genera una alerta.
- **RF-W9.3**: Las alertas deben ser visibles en el panel y registrarse en el sistema (audit_log o tabla específica).

---

# Fase 39: Identificación de fábrica integrada en ESP32 productivo

## Contexto

La identificación de fábrica se incorpora al sketch productivo existente
`docs/esp32-qr-reader/scanner-relay-prod.ino`; no existe ni se distribuirá un
firmware/sketch aislado para fábrica. Tras obtener WiFi mediante el flujo actual
(NVS + WiFiManager), la placa se anuncia automáticamente al backend para poder
ser identificada antes o después del montaje, sin asociarse automáticamente a
una habitación o pack.

El anuncio es trabajo auxiliar en segundo plano: mientras el backend responda
`PENDING`, se reintenta periódicamente y nunca bloquea QR, USB Host, relé,
GPIO4, watchdog, heartbeats ni command queue. `CLAIMED` detiene los anuncios
solo durante el arranque actual. El backend, no NVS ni el firmware, conserva el
estado autoritativo tras reflasheos, reinicios o borrados de NVS.

## RF-39.1: Identificador físico estable

- **RF-39.1.1**: El sketch productivo debe obtener `chip_id` exclusivamente de `ESP.getEfuseMac()`.
- **RF-39.1.2**: El `chip_id` debe serializarse en formato hexadecimal determinista, lowercase, sin separadores, y ser igual en cada arranque de la misma placa.
- **RF-39.1.3**: SSID, IP, MAC de interfaz WiFi y valores aleatorios no pueden ser la identidad principal.

## RF-39.2: Activación automática integrada

- **RF-39.2.1**: Se reutiliza el provisioning WiFi existente del sketch productivo (credenciales NVS + WiFiManager/AP cuando corresponda); F39 no introduce un modo WiFi ni AP de fábrica separado.
- **RF-39.2.2**: Cuando WiFi esté conectado, el sketch debe programar automáticamente el primer anuncio sin requerir GPIO4, un QR, una habitación o intervención del operador.
- **RF-39.2.3**: El anuncio debe ejecutarse como una máquina de estados temporizada y no bloqueante; conexiones, timeouts y reintentos no pueden usar esperas que impidan el loop operativo.

## RF-39.3: Anuncio idempotente y ciclo `PENDING`

- **RF-39.3.1**: El sketch debe enviar `chip_id` a `POST /api/v1/factory-devices/announce` y tratar cada envío como parte de una única alta lógica idempotente por `chip_id`.
- **RF-39.3.2**: El primer anuncio crea o mantiene un registro `PENDING`; timeout, pérdida de red, reinicio o reintento no crean duplicados.
- **RF-39.3.3**: Mientras una respuesta válida del backend indique `PENDING`, el sketch debe seguir programando anuncios periódicos durante ese arranque.
- **RF-39.3.4**: Los fallos transportables o respuestas no concluyentes deben registrar diagnóstico y reintentarse con intervalo acotado, sin alterar el flujo operativo.
- **RF-39.3.5**: El backend debe registrar como mínimo `chip_id`, `first_announced_at`, `last_announced_at` y `status`; anuncios repetidos preservan los datos de claim.

## RF-39.4: `CLAIMED`, fuente autoritativa y claim manual

- **RF-39.4.1**: Una respuesta válida `CLAIMED` debe detener los anuncios de F39 únicamente hasta que termine el arranque actual, sin detener ninguna capacidad productiva.
- **RF-39.4.2**: El sketch no debe persistir `CLAIMED` como verdad de negocio ni usar NVS para omitir el anuncio de futuros arranques.
- **RF-39.4.3**: Tras reflashear, borrar NVS o reiniciar, la placa debe volver a anunciar su mismo `chip_id`; el backend devuelve el estado persistente y sigue siendo la fuente autoritativa.
- **RF-39.4.4**: El panel CRM debe listar registros `PENDING` por `chip_id` y permitir un claim manual y explícito.
- **RF-39.4.5**: El claim cambia atómicamente `PENDING → CLAIMED`, registra actor y fecha, y crea o vincula un `devices.kind=RPI` con `external_id=chip_id`, sin pack ni habitación.
- **RF-39.4.6**: Un anuncio posterior nunca rebaja `CLAIMED`; repetir el claim devuelve el estado existente sin modificar `claimed_at` ni `claimed_by`.

## RF-39.5: No regresión del sketch productivo

- **RF-39.5.1**: F39 no debe bloquear, desactivar ni cambiar el flujo de QR ni los callbacks USB.
- **RF-39.5.2**: F39 no debe bloquear, desactivar ni cambiar relé, GPIO4/identify, watchdog, heartbeats o command queue.
- **RF-39.5.3**: F39 no debe requerir, asignar ni inferir una habitación o pack desde el anuncio; el claim tampoco asigna pack ni habitación.
- **RF-39.5.4**: El estado de fábrica es observacional y de inventario; no condiciona validación QR, apertura, sensores, sesiones, estancias ni comandos operativos.

## RF-39.6: Persistencia, seguridad y trazabilidad

- **RF-39.6.1**: `PENDING` y `CLAIMED` persisten exclusivamente en backend y sobreviven reinicios de servicio, reflasheos y NVS wipes de la placa.
- **RF-39.6.2**: El registro conserva `chip_id`, `status`, `first_announced_at`, `last_announced_at`, `claimed_at`, `claimed_by` y el `device_id` RPI creado/vinculado por claim.
- **RF-39.6.3**: El anuncio y claim reutilizan autenticación/autorización API existentes, sin incorporar secretos nuevos al sketch ni a estos documentos.
- **RF-39.6.4**: El claim manual queda auditado con `chip_id`, estado anterior/posterior, actor y timestamp.

---

# Fase 40: Credenciales individuales de dispositivos ESP32

## RF-40.1: Enrollment seguro

- **RF-40.1.1**: Cada ESP32 genera una `factory_key` aleatoria una sola vez y la conserva en un namespace NVS separado del namespace de WiFi.
- **RF-40.1.2**: `POST /api/v1/factory-devices/announce` requiere HTTPS y recibe `chip_id` + `factory_key`; no usa una API key compartida.
- **RF-40.1.3**: El backend solo almacena el hash de `factory_key`; nunca persiste ni devuelve la clave plana.
- **RF-40.1.4**: El anuncio es idempotente por `chip_id` y no modifica datos de claim existentes.

## RF-40.2: Claim directo administrativo

- **RF-40.2.1**: El claim requiere únicamente autorización administrativa/sesión y el id del registro; acepta `label` y `pack_id` opcionales.
- **RF-40.2.2**: Usa el `enrollment_key_hash` almacenado por el anuncio; el cliente nunca envía ni recibe `factory_key`.
- **RF-40.2.3**: En una transacción se crea o reutiliza un `api_client` individual y se vincula `devices.api_client_id`; cada cliente solo puede vincularse a un device.
- **RF-40.2.4**: El claim es idempotente; un registro sin hash o un binding incompatible se rechaza con conflicto.
- **RF-40.2.5**: La respuesta y el panel nunca muestran `factory_key` después del claim.

## RF-40.3: Operación y compatibilidad

- **RF-40.3.1**: El firmware usa la clave individual en anuncio y llamadas operativas, sin modificar QR, USB, relé, GPIO4, watchdog, heartbeat ni command queue.
- **RF-40.3.2**: Las rutas que conocen el dispositivo devuelven `device_mismatch` cuando el binding no coincide; clientes legacy sin binding siguen funcionando.
- **RF-40.3.3**: `clearNvsIfNewFirmware()` no borra el namespace de credenciales.
- **RF-40.3.4**: La credencial individual se conserva en NVS para anuncio y operación, pero nunca se muestra por Serial ni WiFiManager; `chip_id` permanece visible.
- **RF-40.3.5**: TLS directo se determina por el runtime; `X-Forwarded-Proto` solo es válido desde `TRUSTED_PROXY_IPS` explícitamente configurados.
- **RF-40.3.6**: El namespace NVS de credenciales no se borra al cambiar firmware; el portal solo se reabre mediante reset de fábrica explícito.

## RF-40.4: Finalización del claim y anuncios posteriores
- **RF-40.4.1**: Un claim válido crea o vincula el RPI y su cliente API, registra auditoría y elimina la fila operativa de `factory_devices` dentro de la misma transacción.
- **RF-40.4.2**: El claim no deja clientes API huérfanos; cada cliente creado queda vinculado a un único RPI o la transacción revierte completamente.
- **RF-40.4.3**: No puede existir más de un RPI para el mismo `ESP.getEfuseMac()` ni más de un cliente vinculado al mismo dispositivo.
- **RF-40.4.4**: Tras consumir la fila, un anuncio con credencial válida devuelve lógicamente `CLAIMED` sin recrear `PENDING`; una credencial inválida no tiene efectos laterales.
- **RF-40.4.5**: Cada sketch nuevo borra únicamente `ssid`, `pass`, `last_ssid` y el marcador de build de `Preferences("cerraduras")`; conserva `device-cred`, `factory_key`, la identidad eFuse y otras claves.
- **RF-40.4.6**: El marcador cambia automáticamente mediante digest del sketch y `__DATE__`/`__TIME__`; compilar y cargar el sketch real es el único requisito, sin editar constantes.
- **RF-40.4.2**: El borrado no elimina ni modifica `audit_log`, el RPI ni su cliente API.
- **RF-40.4.3**: Un anuncio posterior para un `chip_id` vinculado a un RPI devuelve metadatos lógicos `CLAIMED` y no crea `PENDING`.
- **RF-40.4.4**: Una credencial distinta se rechaza sin efectos laterales.
- **RF-40.4.5**: Se preservan compatibilidad, autenticación, auditoría y no regresión.

## Panel /dashboard — Calibración de sensor de presencia (RF-41)

- **RF-41.1**: El panel `/dashboard` debe permitir calibrar, por habitación seleccionada, el **radio de detección** (`far_detection`, en cm) y la **sensibilidad** (`sensitivity`, 0–9) del sensor de presencia Tuya ZY-M100-5 asignado a esa habitación (canonical room→pack→device).
- **RF-41.2**: Cada sensor se asigna a una habitación distinta; la configuración calibrada debe **persistirse por habitación/dispositivo** (`devices.meta_json.calibration`) y recuperarse al reabrir el panel.
- **RF-41.3**: El panel debe mostrar una **insignia en vivo** verde/roja de presencia basada en la **lectura directa al sensor** (polling ~2 s solo mientras el modal está abierto), no en el estado de dominio (que llega vía webhook y puede ir con retardo).
- **RF-41.4**: Semántica OFF: cuando el radio `far_detection ≤ 1` el sensor se considera apagado → presencia efectiva `ABSENT` y la insignia muestra estado `RADIO APAGADO`.
- **RF-41.5**: La calibración **no inyecta** eventos de presencia en `iot_session` ni en el dominio, para no ensuciar anomalías mientras el técnico entra/sale.
- **RF-41.6**: La calibración respeta la **cuota de la API Tuya**: no más de ~1 llamada cada 2 s (poll + escrituras), con backoff y mensaje de espera cuando se agota la cuota.
- **RF-41.7**: Guardas: habitación sin sensor de presencia → aviso y controles deshabilitados; sensor offline → modal de solo lectura con reintento hasta primera lectura OK.

## Panel /dashboard — Estado verídico de dispositivos (RF-42)

- **RF-42.1**: El punto de cada dispositivo en el panel "Dispositivos" (y el indicador del pack) debe reflejar su **estado real de conectividad**, nunca un estado "online" reactivo derivado de un evento/comando cloud aceptado.
- **RF-42.2**: Los dispositivos **ESP32/local** (`RPI`, `SCANNER`, `LOCK`) se verifican de forma **gratuita y periódica** vía heartbeat (`device-heartbeat`) y command-queue `check`; su estado se deriva de `last_seen_at`/check fresco.
- **RF-42.3**: Los dispositivos **Tuya cloud** (`PRESENCE`, `PROXIMITY`, `SWITCH`) consumen **cuota** de la API Tuya; solo se verifican con una **sonda real** (`GET /devices/{id}` → `result.online`) **al cargar el panel y al pulsar "Comprobar dispositivos"**. **NUNCA** en un poll periódico.
- **RF-42.4**: Un dispositivo Tuya **sin sonda fresca** se muestra como **`unknown` ("sin verificar", ámbar)**, no como verde. Solo una sonda real que devuelva `online=true` pinta verde; `online=false` pinta rojo.
- **RF-42.5**: `POST /dashboard-api/ping-all-devices` sondea Tuya solo cuando el cliente envía `verify_tuya:true` (carga/manual). Sin la flag, los Tuya cloud se devuelven como `unknown` **sin consumir cuota** y sin marcarlos online.
- **RF-42.6**: Un comando Tuya "aceptado" por el cloud (que puede encolarlo aunque el dispositivo físico esté apagado) **no** debe marcar el dispositivo como online (`SwitchService` no refresca `last_seen` por ello).
- **RF-42.7**: El auto-recheck periódico del panel (10 s) solo re-comprueba sub-dispositivos ESP32 (`SCANNER`/`LOCK`); nunca dispositivos Tuya cloud.

---

# Fase 41: Robustez del pipeline de sensores y coreografía del panel

## Contexto

Auditoría en producción realizada el 16-sep-2026 sobre la puerta real de la habitación 12
(«PROTO2», pack 305). El flujo físico de entrada/salida y la representación del mismo en el
panel dejan de ser fiables en varios escenarios encadenados.

**Fallos observados por el usuario:**

1. Tras escanear QR → acceso concedido → apertura de puerta → presencia, el monigote debería
   avanzar hasta la altura de la puerta (umbral) y no lo hace de forma fiable.
2. En el escenario anterior, al cerrar la puerta manteniendo presencia, el monigote debería
   quedar dentro de la habitación.
3. Con el monigote ya dentro, al abrir y cerrar la puerta el sensor de puerta no marca
   apertura/cierre hasta resetear la habitación.
4. El poller de presencia no se desactiva en los momentos oportunos: (a) cuando el monigote ya
   está completamente dentro y (b) cuando la habitación queda 100 % vacía.
5. Al abandonar la habitación: con el monigote dentro se abre la puerta → se cierra → empieza
   un temporizador de verificación y el monigote se queda en el umbral; cuando el radar ya no
   detecta presencia, el conteo debe terminar/detenerse, el monigote debe salir fuera y la luz
   debe apagarse.

**Causas raíz confirmadas (evidencia en BD y logs):**

- **RC-1**: actualización no atómica del estado IoT por habitación. Con varios workers PHP
  concurrentes (webhook Tuya de puerta + presencia) y varios procesos de escaneo de salida
  duplicados, la última escritura gana: una escritura de presencia puede arrastrar un estado de
  puerta obsoleto y pisar un cierre recién confirmado.
- **RC-2**: no existe orden temporal ni idempotencia real por evento. Los eventos se aplican en
  orden de llegada, no por su marca de ocurrencia; los reenvíos/duplicados del mensajero se
  procesan como hechos nuevos y pueden llegar en desorden.
- **RC-3 (frontend)**: el cruce por la puerta solo se representa si el estado de puerta está
  abierto; si el evento de apertura se pierde, el avatar salta de «acceso concedido» a «dentro»
  sin pasar por el umbral. Además, la ventana de reciente validación de QR y el instante de
  primera entrada (fijado al validar el QR, antes de entrar) hacen que una apertura tardía se
  confunda con una posible salida, y una bandera de presencia vista durante la apertura queda
  adherida y hace que la verificación de salida se salte.
- **RC-4 (infra)**: procesos de escaneo de salida huérfanos (el arranque no termina los
  wrappers previos), y workers de escaneo de anomalías/overstay que no están corriendo.
- **RC-5 (poller)**: la decisión de capturar depende del estado de puerta; con la puerta
  atascada en abierto el poller captura indefinidamente. La parada «al estar dentro» depende de
  una bandera frágil; no hay condición ligada al estado de dominio (estancia activa/presencia)
  ni al vacío total.
- **RC-6 (salida)**: la evaluación de la regla de salida exige puerta cerrada; con la puerta
  mal el cierre de estancia no dispara y quedan estancia ocupada, luz encendida y monigote en el
  umbral. El reset de habitación tampoco limpia la marca temporal de último cierre.

**Decisiones aprobadas por el usuario:**

- Alcance del cambio: backend + poller de presencia + panel/frontend + infraestructura de workers.
- La habitación se confirma vacía cuando (precondición) hubo presencia y la puerta se abrió y se
  cerró, y después el radar reporta ausencia; entonces se espera un intervalo prudencial
  («unos segundos», configurable, por defecto el `exit_presence_gap_seconds` de la
  habitación/tipo, 15 s) y solo entonces se cierra la estancia, se saca al monigote fuera y se
  apaga la luz. Si la presencia reaparece antes, se cancela y la habitación vuelve a ocupada.
- Coreografía de entrada: el monigote permanece en el umbral (a la altura de la puerta) mientras
  la puerta está abierta, y avanza a dentro cuando la puerta se cierra (con presencia confirmada
  o presencia vista durante la apertura).
- Se autoriza reiniciar workers y limpiar procesos huérfanos.

## RF-43: Consistencia atómica del estado IoT por habitación

### RF-43.1: Serialización y atomicidad por habitación
- **RF-43.1.1**: Todo evento de sensor (puerta o presencia) de una misma habitación debe aplicarse de forma serializada y atómica sobre el estado IoT de esa habitación; dos eventos concurrentes de la misma habitación no pueden intercalar su ciclo de lectura-modificación-escritura.
- **RF-43.1.2**: Toda actualización debe afectar únicamente al estado derivado del evento recibido; no puede reescribir ni sobrescribir estados derivados de otros sensores con una copia obsoleta.
- **RF-43.1.3**: Una escritura originada por un evento antiguo no puede revertir una transición más reciente ya aplicada (por ejemplo, una lectura de presencia no puede volver a marcar la puerta en un estado anterior al último cierre confirmado).
- **RF-43.1.4**: La aplicación de un evento es todo-o-nada: si no puede aplicarse de forma consistente, no debe dejar el estado parcialmente modificado.
- **RF-43.1.5**: El sistema debe garantizar estas propiedades con el número real de productores concurrentes en operación (webhook de puerta, webhook/poll de presencia y procesos de escaneo de salida).

### RF-43.2: Fuente única de verdad y concurrencia entre productores
- **RF-43.2.1**: El estado IoT por habitación debe tener un único punto de escritura autoritativo; ni los webhooks de sensores ni los workers de escaneo pueden escribirlo por caminos independientes que compitan entre sí.
- **RF-43.2.2**: Todos los productores deben aplicar sus eventos a través de ese punto único.
- **RF-43.2.3**: Toda decisión de dominio (regla de salida, coreografía, poller) debe basarse en el estado más reciente confirmado; no se admiten decisiones tomadas sobre copias desactualizadas.

### RF-43.3: Verificación de no regresión
- **RF-43.3.1**: Sometido a ráfagas de eventos de puerta y presencia concurrentes, el estado final debe corresponder a la secuencia temporal real de los hechos y no a la del último escritor.
- **RF-43.3.2**: No debe observarse ningún caso en que un cierre de puerta confirmado quede sobrescrito por una escritura posterior que no aporte un hecho de puerta más nuevo.

## RF-44: Orden temporal e idempotencia de eventos de sensor

### RF-44.1: Orden por marca temporal de ocurrencia
- **RF-44.1.1**: Los eventos de sensor deben aplicarse según su marca temporal de ocurrencia (`occurred_at`), no según el orden de llegada al backend.
- **RF-44.1.2**: Un evento cuya marca temporal sea anterior a la última transición aplicada para ese mismo sensor debe considerarse atrasado y no puede modificar el estado actual.
- **RF-44.1.3**: Cuando el orden relativo entre sensores distintos sea determinante para la coreografía de una misma habitación, la aplicación debe respetar dicho orden temporal.
- **RF-44.1.4** *(F58/RF-65)*: La marca temporal debe conservar la **precisión de milisegundos** que entrega Tuya (`status[].t`); comparar a segundos hacía que dos eventos del mismo segundo (p. ej. OPEN+CLOSED de una puerta) se ordenaran por llegada/lock, revirtiendo el cierre. Los eventos con la misma marca de ms se resuelven por llegada.

### RF-44.2: Idempotencia y descarte de duplicados
- **RF-44.2.1**: Cada evento de sensor debe tener una identidad lógica que permita reconocer reenvíos o duplicados del mismo hecho físico, aunque cambie la marca temporal del mensajero.
- **RF-44.2.2**: Procesar dos veces el mismo hecho físico no puede producir una segunda transición de estado ni duplicar efectos de dominio.
- **RF-44.2.3**: Los duplicados y los eventos atrasados deben descartarse de la aplicación sin corromper el estado ni bloquear el resto del pipeline.

### RF-44.3: Registro íntegro del evento bruto
- **RF-44.3.1**: Todo evento de sensor recibido (incluidos duplicados, atrasados o descartados) debe registrarse de forma íntegra como evidencia bruta de auditoría.
- **RF-44.3.2**: Para cada evento debe poder distinguirse si fue aplicado o descartado y el motivo (duplicado, atrasado, inconsistente).
- **RF-44.3.3**: La recepción y el registro del evento bruto no deben depender de que su aplicación al estado tenga éxito.

## RF-45: Desactivación del poller de presencia basada en estado de dominio

### RF-45.1: Condiciones de parada
- **RF-45.1.1**: El poller de presencia debe detener sus llamadas al sensor (y por tanto no consumir cuota) cuando la habitación tenga estancia activa ocupada, presencia confirmada y puerta cerrada (huésped dentro).
- **RF-45.1.2**: El poller debe detenerse cuando no exista estancia activa, la presencia esté ausente y la habitación esté fuera de toda ventana de verificación (habitación 100 % vacía).
- **RF-45.1.3**: El poller solo puede permanecer activo mientras exista una condición de dominio que lo justifique (por ejemplo, entrada en curso o verificación de salida pendiente).

### RF-45.2: Independencia de banderas frágiles
- **RF-45.2.1**: La decisión de capturar debe basarse en el estado de dominio (estancia, presencia, puerta) y no en banderas efímeras que puedan quedar adheridas entre ciclos.
- **RF-45.2.2**: Un cambio de estado de dominio debe reevaluar la captura aunque no haya llegado un nuevo evento de sensor.

### RF-45.3: Watchdog de captura máxima
- **RF-45.3.1**: Debe existir un tiempo máximo de captura continua; al superarse, el poller debe detenerse aunque la condición de dominio aparente justificarlo.
- **RF-45.3.2**: Protege contra puerta atascada o estado inconsistente, impidiendo bucles de captura infinitos.
- **RF-45.3.3**: La superación del máximo debe quedar registrada como señal de diagnóstico.
- **RF-45.3.4**: El watchdog no debe impedir una nueva ventana de captura legítima posterior.

## RF-46: Coreografía de entrada del panel

### RF-46.1: Avance al umbral
- **RF-46.1.1**: Tras un QR validado y la concesión de acceso, el avatar debe avanzar hasta el umbral (altura de la puerta) y permanecer allí mientras la puerta esté abierta.
- **RF-46.1.2**: El avance al umbral debe ocurrir de forma fiable aunque el evento de apertura llegue tarde, se pierda o llegue antes que la validación del QR.
- **RF-46.1.3**: Mientras la puerta esté abierta y exista presencia confirmada o presencia vista durante la apertura, el avatar no debe entrar en la habitación; espera en el umbral.

### RF-46.2: Paso al interior
- **RF-46.2.1**: El paso al interior debe ocurrir cuando la puerta se cierre con presencia confirmada o con presencia vista durante la apertura.
- **RF-46.2.2**: El tránsito por el umbral no debe interpretarse como salida ni disparar la verificación de salida.
- **RF-46.2.3**: Si la puerta no se cierra, el avatar permanece en el umbral; la coreografía no puede saltar directamente de acceso concedido a interior sin transitar el umbral.
- **RF-46.2.4**: Una apertura tardía tras la validación del QR no puede confundirse con una apertura de salida.

### RF-46.3: Consistencia con el estado real
- **RF-46.3.1**: La posición del avatar debe reconciliarse con el estado de dominio real (estancia, puerta, presencia), no solo con eventos sueltos.
- **RF-46.3.2**: Al recargar o resincronizar el panel, la posición debe reflejar el estado real y no una secuencia parcial de eventos.

### RF-46.4: Ventana de verificación de entrada (F42)
- **RF-46.4.1**: Tras un QR validado, una apertura acreditada y el cierre de la puerta, si aún no se ha detectado presencia, el avatar debe permanecer en el umbral (no volver fuera), con la puerta cerrada, símbolo de interrogación y un conteo de espera visible durante `entry_window_seconds` (`room_types.presence_entry_window_seconds`, por defecto 90 s).
- **RF-46.4.2**: Si la presencia se detecta dentro de la ventana, el avatar debe avanzar al interior y la entrada debe consolidarse (aunque el radar confirme después del cierre).
- **RF-46.4.3**: Si la ventana se agota sin presencia, se asume que no entró nadie: el avatar vuelve fuera, la entrada queda sin consolidar y se exige una nueva apertura acreditada para reintentar la entrada.
- **RF-46.4.4**: Mientras la puerta esté abierta con presencia detectada, el avatar espera en el umbral sin contar; al cerrarse la puerta, avanza al interior.
- **RF-46.4.5**: Una entrada sin consolidar no debe mostrar el conteo de salida ni emitir `exit_deadline`.

## RF-47: Verificación y confirmación de salida

### RF-47.1: Precondición de la verificación
- **RF-47.1.1**: La verificación de salida solo puede iniciarse cuando se cumplan como precondición: hubo presencia, la puerta se abrió y después se cerró.
- **RF-47.1.2**: Sin esa secuencia acreditada, la ausencia del radar no debe cerrar la estancia.

### RF-47.2: Espera prudencial tras la ausencia
- **RF-47.2.1**: Detectado el cierre de puerta, si el radar deja de detectar presencia, el sistema debe iniciar un conteo de espera de unos segundos antes de confirmar el vacío.
- **RF-47.2.2**: La duración de la espera debe ser configurable por habitación/tipo, con valor por defecto de 15 segundos (`exit_presence_gap_seconds`, expuesto como `gap_seconds`). **Legacy**: este valor ya **no** gobierna ni la consolidación de entrada ni la guarda de salida; se mantiene por compatibilidad de contrato.
- **RF-47.2.3**: El conteo debe terminar o detenerse en cuanto el radar vuelva a detectar presencia.
- **RF-47.2.4**: La guarda de ausencia sostenida que confirma la salida (`exit_guard_seconds`) debe ser configurable: global mediante `EXIT_ABSENCE_GUARD_SECONDS` (valor por defecto **3 s**) y sobrescribible por habitación mediante `rooms.presence_check_seconds`. La resolución es: override de sala (> 0) → global (> 0) → 3 s.
- **RF-47.2.5**: La guarda de salida (`exit_guard_seconds`, default 3 s) es **independiente** de la ventana de consolidación de entrada (`entry_window_seconds`, `room_types.presence_entry_window_seconds`, default 90 s). `gap_seconds` queda como campo legacy de compatibilidad y no gobierna ninguna de las dos.

### RF-47.3: Cancelación por reaparición de presencia
- **RF-47.3.1**: Si la presencia reaparece antes de agotarse la espera, la verificación debe cancelarse y la habitación debe volver a considerarse ocupada.
- **RF-47.3.2**: La cancelación no debe dejar residuos de estado que impidan una nueva verificación futura.

### RF-47.4: Efectos finales de la salida confirmada
- **RF-47.4.1**: Confirmado el vacío tras la espera, deben ejecutarse los tres efectos: cierre de la estancia, salida del avatar fuera de la habitación y apagado de la luz.
- **RF-47.4.2**: Los efectos deben ser consistentes a nivel de dominio: no puede quedar estancia cerrada con luz encendida ni avatar dentro.
- **RF-47.4.3**: La confirmación de salida no debe depender de que la puerta permanezca en un estado concreto si la secuencia de apertura y cierre ya quedó acreditada.

### RF-47.5: Reset de habitación
- **RF-47.5.1**: La operación de reset de habitación debe limpiar todas las marcas temporales de actividad de puerta y presencia, dejando la habitación lista para una nueva secuencia.
- **RF-47.5.2**: Tras un reset no deben quedar condiciones heredadas que bloqueen la detección de nuevas aperturas y cierres.

## RF-48: Operación de workers

### RF-48.1: Instancia única
- **RF-48.1.1**: Cada worker (exit-scan, overstay-scan, outbox, anomaly-scanner) debe ejecutarse como máximo en una instancia a la vez.
- **RF-48.1.2**: El arranque o reinicio debe terminar los procesos previos, incluidos sus wrappers, antes de lanzar la nueva instancia, sin dejar huérfanos.
- **RF-48.1.3**: anomaly-scanner y overstay-scan deben quedar operativos como parte del arranque normal; su ausencia no puede pasar desapercibida.

### RF-48.2: Visibilidad del estado de los workers
- **RF-48.2.1**: El estado del sistema debe exponer qué workers están corriendo y cuántas instancias de cada uno, de forma consultable.
- **RF-48.2.2**: Una instancia duplicada o ausente debe ser detectable como condición anómala de operación.

### RF-48.3: Separación de responsabilidades de escritura
- **RF-48.3.1**: exit-scan no debe competir en la escritura del estado IoT con el webhook de puerta; su función se limita a disparar o delegar la evaluación, nunca a reescribir el estado de sensores.

### RF-48.4: Idempotencia del reinicio
- **RF-48.4.1**: Reiniciar los workers repetidamente debe converger siempre al mismo estado (una instancia por worker) sin acumular procesos ni efectos duplicados.

## RF-49: Observabilidad y auto-recuperación del panel

### RF-49.1: Resincronización tras pérdida del stream
- **RF-49.1.1**: Si el canal de tiempo real deja de emitir, el panel debe detectar la pérdida y resincronizar el estado real en un tiempo acotado.
- **RF-49.1.2**: La resincronización no debe requerir intervención manual ni recargar la página.
- **RF-49.1.3**: Tras resincronizar, la posición del avatar, la estancia y el estado de sensores mostrados deben corresponder al estado real del backend.

### RF-49.2: Conteo de verificación visible
- **RF-49.2.1**: Mientras exista una verificación activa (de salida o de entrada, RF-46.4), el panel debe mostrar de forma fiable el conteo restante.
- **RF-49.2.2**: El conteo debe reflejar el estado real (inicio, cancelación por reaparición de presencia, confirmación) y no quedar congelado ni mostrarse cuando ya no hay verificación.
- **RF-49.2.3**: El conteo de entrada se ancla al cierre de puerta (`last_close_at`) y usa `entry_window_seconds`; el de salida arranca en el cierre acreditado con la ventana prudencial de RF-64 (20 s) y **se apoya en `exit_deadline`** (`last_absent_since + exit_guard_seconds`) en cuanto el backend lo emite. *(Extendido por RF-64.)*

### RF-49.3: Trazabilidad de la coreografía
- **RF-49.3.1**: Las transiciones de coreografía (umbral, interior, verificación de salida, salida confirmada) deben ser observables y diagnosticables a partir de logs o estado consultable.

### RF-49.4: Convivencia con anomalías informativas
- **RF-49.4.1**: Las anomalías A1–A8 siguen siendo informativas y no pueden bloquear ni alterar la coreografía de entrada/salida, la desactivación del poller ni el cierre de estancia.
- **RF-49.4.2**: Ninguna anomalía puede enmascarar la coreografía ni impedir la confirmación de salida cuando se cumplan las precondiciones de RF-47.1.

## RF-50: Frescura y fiabilidad de la puerta (push Pulsar)

### RF-50.1: Sin listas hardcodeadas
- **RF-50.1.1**: El consumer Pulsar debe resolver los dispositivos que reenvía desde la fuente canónica (`devices` → `pack` → `room`), nunca desde una lista de `external_id` hardcodeada.
- **RF-50.1.2**: Cualquier sensor de cualquier pack asignado (p.ej. PROTO2) debe entrar automáticamente en la ruta de tiempo real al reconciliarse la lista.
- **RF-50.1.3**: La reconciliación de la lista debe ser periódica y no bloquear el bucle de mensajes.

### RF-50.2: Instancia única del consumer
- **RF-50.2.1**: El consumer Pulsar debe tener un único dueño (el unit systemd `cerraduras-pulsar-consumer.service`).
- **RF-50.2.2**: El arranque (`start-all.sh`) no debe lanzar un segundo consumer; debe reiniciar el servicio existente.
- **RF-50.2.3**: La parada (`stop-all.sh`) no debe matar por patrón el proceso gestionado por systemd; debe detenerlo por servicio.
- **RF-50.2.4**: `system-status` debe exponer `instances` real y `healthy` del worker `pulsar-consumer`.

### RF-50.3: Recuperación de eventos tras reconexión
- **RF-50.3.1**: El Reader `messageId=latest` pierde mensajes durante el hueco de reconexión; al (re)conectar debe ejecutarse una resincronización puntual del estado de los sensores rastreados.
- **RF-50.3.2**: La resincronización debe estar limitada en frecuencia (rate-limited) para no consumir cuota ante reconexiones frecuentes.
- **RF-50.3.3**: La resincronización debe reenviar el estado por el mismo pipeline de ingesta (deduplicación incluida).

### RF-50.4: Panel sin degradación permanente
- **RF-50.4.1**: Si el stream SSE se cierra por parte del servidor (p.ej. `max_lifetime` de 30 min), el panel debe reconectar SSE automáticamente con backoff.
- **RF-50.4.2**: El panel no puede quedar en modo polling permanente tras un cierre del servidor.

## RF-51: Poller de presencia bajo demanda (ventanas acotadas)

### RF-51.1: Muestreo solo en ventanas justificadas
- **RF-51.1.1**: El poller de presencia solo consulta Tuya dentro de ventanas con justificación de dominio; en reposo (huésped dentro o habitación vacía) no realiza ninguna llamada.
- **RF-51.1.2**: Al **abrirse la puerta** se inicia la ventana de entrada y debe hacerse un muestreo inmediato, sin esperar al throttle.
- **RF-51.1.3**: La ventana de entrada se mantiene hasta detectar presencia o agotar `entry_window_seconds` (configurable, por defecto 90 s).
- **RF-51.1.4**: Al **cerrarse la puerta con presencia confirmada** (huésped dentro) se detiene el muestreo y se asume presencia hasta la siguiente apertura.
- **RF-51.1.5**: Al **cerrarse la puerta sin presencia** se mantiene el muestreo hasta `exit_check_seconds` (configurable; por defecto `gap_seconds + 10 s`) para decidir si la persona salió o solo se abrió y cerró la puerta.
- **RF-51.1.6**: Al cerrarse la puerta tras un **ciclo de salida acreditado** (una apertura posterior a `entry_confirmed_at`, seguida de cierre) el muestreo **no se detiene** aunque `presence_state` sea `PRESENT`: se mantiene hasta observar `ABSENT` o agotar `exit_check_seconds`. Evita perder el `none` real por una lectura `PRESENT` obsoleta o de un objetivo fuera del radio útil (F44+).

### RF-51.2: Frescura dentro de la ventana
- **RF-51.2.1**: Dentro de una ventana activa, el intervalo entre llamadas a Tuya debe ser el mínimo viable sin saturar cuota (objetivo 2 s), nunca el intervalo lento histórico de 5 s.
- **RF-51.2.2**: La ventana debe respetar el watchdog de captura máxima y el cooldown vigentes (RF-45.3).

### RF-51.3: Configurabilidad
- **RF-51.3.1**: `entry_window_seconds` debe ser configurable por tipo de habitación y exponerse en `/live`.
- **RF-51.3.2**: `exit_check_seconds` debe derivarse de la configuración existente del gap de salida y exponerse en `/live`.

## RF-52: Semántica de calibración y detección de presencia

### RF-52.1: `far_detection` es configuración, no señal
- **RF-52.1.1**: `far_detection` (radio de detección, cm) no puede traducirse por sí mismo en `ABSENT`; la regla heredada `far_detection ≤ 1 → ABSENT` queda eliminada del pipeline de producción.
- **RF-52.1.2**: Un payload que solo contenga `far_detection` no debe generar un evento de presencia; se considera no-op.

### RF-52.2: Presencia decidida por `presence_state`
- **RF-52.2.1**: La presencia efectiva se decide exclusivamente por `presence_state`: `presence` o `move` → `PRESENT`; `none` → `ABSENT` (RF-43, 24G V3 incluido).

### RF-52.3: Calibración de rango corto
- **RF-52.3.1**: El panel debe permitir fijar radio (`far_detection`, respetando `dp_caps`) y sensibilidad (`sensitivity`), persistiéndolo por dispositivo/habitación.
- **RF-52.3.2**: Para detección ágil en rango corto (~1 m) con corte eficaz al salir del rango, se usará el menor radio del rango del dispositivo (paso 75 cm en 24G V3) y sensibilidad máxima.
- **RF-52.3.3**: Si el firmware del dispositivo impone un radio mínimo superior (p.ej. el 24G V3 rechaza 75 cm y su mínimo efectivo es 150 cm), se usará ese mínimo con sensibilidad máxima y se documentará la limitación.

### RF-52.4: Prueba de paseo y DP de distancia no fiable
- **RF-52.4.1**: El panel debe ofrecer un modo **prueba de paseo** guiado que muestre en vivo `presence_state` mientras el técnico se coloca en el límite deseado y luego se aleja, para elegir empíricamente `far_detection` (respetando `dp_caps`; mínimo efectivo 150 cm en 24G V3) y `sensitivity`.
- **RF-52.4.2**: El modo prueba de paseo aplica los cambios en vivo (`persist:false`) y solo persiste el snapshot con la acción explícita de guardar; debe respetar el cooldown de cuota de la calibración.
- **RF-52.4.3**: El 24G V3 declara `target_dis_closest` pero **no reporta distancia utilizable** (siempre 0). Ninguna decisión de presencia puede basarse en ese DP ni prometerse umbrales métricos por distancia con este modelo.

# Fase 47: Diagnóstico de latencia end-to-end, robustez de recepción Tuya y arranque consistente

## RF-53: Medición de latencia end-to-end sin consumo de cuota

### RF-53.1: Sonda de latencia medible
- **RF-53.1.1**: Debe existir una sonda que, para cada cambio observable de estado de sensor (`presence_events` y `access_events`), registre: el sello del dispositivo (`tuya_t`), `occurred_at`, `received_at`, el `server_ts` del evento SSE y el instante físico marcado por el operador.
- **RF-53.1.2**: La sonda debe poder marcar eventos físicos (p. ej. `PUERTA_ABRE`, `DELANTE_SENSOR`, `ALEJO`) para comparar el instante real con el de llegada.
- **RF-53.1.3**: La salida debe permitir calcular, por evento, los tramos `físico→dispositivo`, `dispositivo→BD`, `BD→SSE` y total.

### RF-53.2: Sin consumo de cuota IoT Core
- **RF-53.2.1**: La sonda no debe realizar ninguna llamada a la API de Tuya (IoT Core); solo lee SSE y base de datos.
- **RF-53.2.2**: La atribución sensor vs. Tuya vs. panel no puede depender de sondeos REST a Tuya.

### RF-53.3: Grupo de control con el sensor de puerta
- **RF-53.3.1**: El sensor de puerta (`PROXIMITY`) actúa como grupo de control al compartir el mismo camino Tuya (Message Service → consumer → webhook → BD → SSE) y tener un instante físico observable.
- **RF-53.3.2**: Si la puerta reporta en ~segundos y la presencia tarda un orden de magnitud más, el retardo se atribuye al sensor de presencia; si ambos tardan igual, la causa está en Tuya o en el panel.

## RF-54: Salud y auto-recuperación del consumer Pulsar

### RF-54.1: Reconexión rápida acotada
- **RF-54.1.1**: La reconexión base del consumer debe ser ≤1 s, conservando el backoff exponencial hasta 60 s ante fallos persistentes.
- **RF-54.1.2**: El `jitter` debe mantenerse para no sincronizar reintentos.

### RF-54.2: Resync según hueco real
- **RF-54.2.1**: El resync al (re)conectar debe ejecutarse cuando el hueco de conexión haya sido real (duración registrada), no cuando es un parpadeo, sin el bloqueo ciego de 20 s.
- **RF-54.2.2**: El resync sigue reenviando por el pipeline de ingesta (deduplicación incluida).

### RF-54.3: Watchdog de silencio del consumer
- **RF-54.3.1**: Si existen devices rastreados y no se recibe ningún mensaje del WS durante un umbral configurable, el consumer debe forzar la reconexión.
- **RF-54.3.2**: El watchdog no debe dispararse cuando no hay devices rastreados.

### RF-54.4: Observabilidad
- **RF-54.4.1**: El consumer debe registrar la latencia de recepción (`recv - tuya_t`) en milisegundos.
- **RF-54.4.2**: El consumer debe exponer su salud (`connected`, `last_msg_at`) en un fichero de estado legible sin endpoint nuevo.

### RF-54.5: Sin cuota
- **RF-54.5.1**: Ninguna de estas mejoras puede consumir cuota de IoT Core (el Message Service es un canal distinto).

## RF-55: Arranque consistente (sin divergencia de workers)

### RF-55.1: Fuente única del número de workers
- **RF-55.1.1**: El número de workers del API (16) no puede divergir entre `start-all.sh` y `cerraduras-api.service`.
- **RF-55.1.2**: El fallback manual de `start-all.sh` debe usar exactamente los mismos valores que los units systemd.

### RF-55.2: Verificación post-arranque
- **RF-55.2.1**: `start-all.sh` debe comprobar tras el arranque que el pool del API coincide con el esperado y avisar (sin abortar) si no.
- **RF-55.3.1**: El cambio no debe reintroducir la degradación del SSE de F46 (pool agotado por SSE zombie).

## RF-56: Latencia del mecanismo de puerta (sin reuso de TLS)

### RF-56.1: Medición en firmware
- **RF-56.1.1**: El firmware debe registrar el tiempo desde el encolado del QR (callback USB) hasta el inicio del POST (`scan→post`) y el tiempo del POST (`postMs`), para separar espera de bucle de handshake.
- **RF-56.1.2**: La medición debe ser observable por el monitor serie.

### RF-56.2: Prioridad del QR
- **RF-56.2.1**: Con un QR pendiente, el bucle no debe iniciar tareas TLS de mantenimiento (health/heartbeat/announce) que retrasen la validación.
- **RF-56.2.2**: El fix debe ser lógica de bucle, sin cambios en la configuración TLS.

### RF-56.3: No reintroducir reuso de TLS
- **RF-56.3.1**: No se debe habilitar `setReuse(true)` sobre el cliente TLS compartido si puede reintroducir cuelgues.
- **RF-56.3.2**: Si tras medir el handshake sigue siendo dominante, cualquier alternativa se decide con el operador y sin reuso de TLS.

### RF-56.4: Keep-alive TLS con salvaguardas
- **RF-56.4.1**: El firmware puede reutilizar la conexión TLS (keep-alive) para evitar el handshake por petición, **con estas salvaguardas obligatorias**: timeout de socket corto (≤4 s), cierre de la conexión si el hueco entre peticiones supera el umbral (≤60 s), y reintento único con conexión nueva en el path de QR.
- **RF-56.4.2**: Si se acumulan fallos consecutivos con la conexión reutilizada (≥3), el firmware debe desactivar el keep-alive en caliente y volver al modo de conexión nueva.
- **RF-56.4.3**: El servidor debe mantener la conexión el tiempo suficiente para cubrir el intervalo de heartbeat del dispositivo (Apache `KeepAliveTimeout` > intervalo de heartbeat).
- **RF-56.4.4**: El cambio no debe exponer el tráfico en claro: se mantiene HTTPS.

## RF-57: Credibilidad de presencia por contexto

### RF-57.1: Presencia con contexto (v2)
- **RF-57.1.1**: El valor crudo `move` de `presence_state` **no** debe contar como `PRESENT` por sí solo: en los sensores 24G su alcance no respeta `far_detection` y dispara desde el pasillo/exterior.
- **RF-57.1.2 (entrada en curso)**: una transición a `PRESENT` (`presence` o `move`) es creíble si hay una **apertura reciente** y la entrada **aún no está confirmada** (`entry_confirmed_at IS NULL`), dentro de `presence_entry_window_seconds`.
- **RF-57.1.3 (huésped dentro)**: también es creíble si hay **estancia confirmada** y **ninguna apertura posterior** a la confirmación (`last_open_at < entry_confirmed_at`). Una apertura posterior (ciclo de salida) **invalida** el contexto: la presencia de pasillo no re-afirma el estado.
- **RF-57.1.4**: `presence` y `move` comparten la misma regla de credibilidad; `ABSENT` (`none`) siempre se aplica.

### RF-57.2: Contención por contexto
- **RF-57.2.1**: En una habitación sin estancia activa y sin ventana de entrada (FREE), ninguna transición a `PRESENT` debe alterar el estado IoT ni el panel; se audita como `no_context`.
- **RF-57.2.2**: Ningún evento de presencia **descartado** (`applied = 0`) debe llegar a la coreografía del panel: `/live` y el stream SSE solo exponen eventos aplicados en `recent_presence`.

### RF-57.3: Trazabilidad
- **RF-57.3.1**: Los descartes por contexto deben quedar auditados en `presence_events.discard_reason = 'no_context'` (misma transacción, sin pérdida de evidencia).
- **RF-57.3.2**: La decisión debe ser lógica pura y testeable sin hardware ni cuota Tuya.

### RF-57.4: No regresión de entrada/salida
- **RF-57.4.1**: La entrada (QR + apertura + presencia) debe seguir consolidándose de forma ágil dentro de la ventana.
- **RF-57.4.2**: La salida (`none` + ciclo acreditado + CLOSED) no debe verse afectada por `move` de pasillo.
- **RF-57.4.3**: El cambio no debe consumir cuota Tuya (opera sobre el push).

### RF-57.5: Latencia percibida de la puerta (panel)
- **RF-57.5.1**: ~~El panel debe mostrar la puerta como abierta desde el **evento de apertura del relé** (`access_events` `OPEN` OK, ~instantáneo) hasta que el magneto Tuya confirme un `CLOSED` posterior, con timeout de seguridad (12 s).~~ **SUPERSEDED por RF-63.1** (F56): el comando del relé no debe abrir la puerta del croquis; ver Fase 56.
- **RF-57.5.2**: La animación no debe contradecir el estado real: si llega el `CLOSED` del magneto, la puerta vuelve a cerrada. (Reforzado por RF-63.)

# Fase 50: Estado real del SWITCH por push y robustez del consumer Pulsar

## RF-58: Rastreo push del SWITCH sin cuota

### RF-58.1: El SWITCH se rastrea por push
- **RF-58.1.1**: El consumer Pulsar debe rastrear también los devices `kind = SWITCH` (`TRACKED_KINDS` los incluye) y reenviar su push crudo al webhook, para conocer el estado real de la luz (Bug 2) sin depender de comandos.
- **RF-58.1.2**: El resync REST (`GET /devices/{id}/status`) **no** debe sondear el SWITCH (`RESYNC_KINDS = PROXIMITY, PRESENCE`): el estado llega por push y no debe consumir cuota IoT Core.
- **RF-58.1.3**: El `TuyaSensorIngress` debe extraer el DP `switch` o `switch_1` (case-insensitive) y persistir `switch_state` (`ON`/`OFF`) y `switch_state_at` en `devices.meta_json`, devolviendo un no-op auditable para no alterar el pipeline de puerta/presencia.
- **RF-58.1.4**: `/live` y el SSE deben exponer el estado real en `switch_state.state` (`UNKNOWN` si aún no hay push) y `switch_state.state_at`, de forma aditiva.

### RF-58.2: Robustez de recepción del consumer
- **RF-58.2.1**: El watchdog de silencio debe ser un backstop largo (default 15 min, `CONSUMER_SILENCE_MS` configurable): el ping proactivo de 30 s detecta sockets muertos y el silencio en reposo (packs solo-puerta) es legítimo. Un umbral corto provocaba churn de reconexión y huecos donde se perdían eventos de puerta (Bug 5).
- **RF-58.2.2**: Un `error` del WS (p. ej. DNS `getaddrinfo EAI_AGAIN`) debe reprogramar la reconexión aunque no llegue `close`, con guarda anti-dobles-timers y manteniendo el backoff exponencial base 1 s.
- **RF-58.2.3**: El fichero de estado del consumer debe exponer `last_pong_at` (aditivo) como observabilidad; el `pong` **no** debe forzar reconexión.

### RF-58.3: No pérdida de push sin sala (N10)
- **RF-58.3.1**: Si un device Tuya no resuelve a sala, el ingress debe devolver un no-op con `discard_reason='room_not_found'` (logueando `dev`/`kind`) en vez de dejar fluir `room_id = null`; el webhook debe responder **202** y no 500.
- **RF-58.3.2**: Una `NotFoundException` en `processEvent` (p. ej. sala inexistente) debe responder 202 `{accepted:false, discard_reason:'room_not_found'}`. El 500 se reserva para errores inesperados.

---

# Fase 51: Ciclo de vida del QR de huésped — llegada + estancia (Bug 4)

**Motivo**: el QR de huésped se sellaba con `room_type.qr_usage_window_minutes` (p. ej. 30 min)
contado desde la emisión. Un huésped que tardaba en llegar más de esa ventana no podía entrar, y
como el token HMAC no se puede re-firmar, no había forma de alargarlo sin reimprimir. Se define un
ciclo de vida en DOS ventanas consecutivas.

## RF-59: Doble ventana de validez del QR de huésped

### RF-59.1: Ventana de LLEGADA
- **RF-59.1.1**: El QR de huésped es válido desde su emisión hasta el **primer escaneo**, durante
  una ventana global `QR_ARRIVAL_WINDOW_MINUTES` (default **15** min), común a todas las
  habitaciones (no depende del `room_type`).
- **RF-59.1.2**: Si el primer escaneo llega con la ventana de llegada agotada, la validación
  responde **403 `qr_expired`** con detalle `{"window":"arrival"}`.

### RF-59.2: Ventana de USO (estancia, multi-uso)
- **RF-59.2.1**: En el primer escaneo válido el QR pasa a estado **EN USO** (`first_used_at` queda
  fijado) y es válido hasta `first_used_at + stays.duracion_minutos`.
- **RF-59.2.2**: Durante esa ventana el QR permite **reentradas** (mismo stay), sin exigir que el
  stay siga `OCCUPIED` por la marca de uso; el estado del stay sigue validándose
  (`RESERVED | OCCUPIED`).
- **RF-59.2.3**: Agotada la ventana de uso, la validación responde **403 `qr_expired`** con
  detalle `{"window":"usage"}`.
- **RF-59.2.4**: El primer uso se reclama de forma **atómica** (`UPDATE ... WHERE consumed_at IS
  NULL`): solo un llamador concurrente gana y fija `valid_until`.

### RF-59.3: Sello del token HMAC
- **RF-59.3.1**: Como el token no se puede re-firmar, al emitir se sella
  `exp = emisión + (QR_ARRIVAL_WINDOW_MINUTES + duracion_minutos)`, cubriendo ambas ventanas.
- **RF-59.3.2**: `room_type.qr_usage_window_minutes` queda **deprecado** para el QR de huésped:
  no interviene en el sello ni en la validación.

### RF-59.4: Compatibilidad y auditoría
- **RF-59.4.1**: `consumed_at` se conserva como marca del **primer uso** (compatibilidad y
  auditoría), sincronizada con `first_used_at`.
- **RF-59.4.2**: `qr_credentials` incorpora `first_used_at DATETIME(3) NULL` y
  `valid_until DATETIME(3) NULL` (migración `0114_qr_arrival_window.sql`, con backfill idempotente
  desde `consumed_at` y `stays.duracion_minutos`).
- **RF-59.4.3**: El código de error `qr_expired` se mantiene estable; `qr_already_used` deja de
  emitirse en el flujo de huésped.

### RF-59.5: Panel (`qr_status`)
- **RF-59.5.1**: `expired` se recalcula según la ventana vigente (llegada si no hay uso; uso si
  ya se usó).
- **RF-59.5.2**: `qr_status` expone de forma **aditiva** `first_used_at`, `valid_until`,
  `arrival_deadline` e `in_use`, manteniendo `consumed` por compatibilidad.

---

# Fase 52: Cola muerta del outbox (N6)

**Motivo**: los mensajes veneno del `outbox_vb6` (4xx del bridge WS-VB6, p. ej.
`ApiException(client_error) ... HTTP 422`) acababan en `status='FAILED'` con `attempts>=20`.
`GET /health/deep` los contaba como `outbox_failed` y el sistema quedaba **`degraded` para
siempre**, aunque esos mensajes nunca serán aceptados. La cola muerta los hace visibles sin
degradar permanentemente el servicio.

## RF-60: Cola muerta (dead-letter) del outbox WS-VB6

### RF-60.1: Estado terminal `DEAD`
- **RF-60.1.1**: El enum `outbox_vb6.status` incorpora el valor `DEAD`
  (`ENUM('PENDING','SENDING','SENT','FAILED','DEAD')`, migración `0115_outbox_dead_letter.sql`).
- **RF-60.1.2**: `markPermanentlyFailed()` (4xx del bridge) mueve el item a `'DEAD'`.
- **RF-60.1.3**: `markFailed()` mueve a `'DEAD'` cuando `nextAttempts >= 20`; por debajo de ese
  techo sigue reintentando con `status='PENDING'`.
- **RF-60.1.4**: Los items `DEAD` **no** se reintentan automáticamente (`fetchDue` solo procesa
  `PENDING`).

### RF-60.2: Reclasificación idempotente de venenos
- **RF-60.2.1**: La migración `0115` reclasifica a `DEAD` los items existentes con
  `status='FAILED' AND attempts >= 20 AND last_error LIKE '%client_error%'`.
- **RF-60.2.2**: Tanto el `MODIFY` del enum como el `UPDATE` son idempotentes/repetibles.

### RF-60.3: Reintento manual
- **RF-60.3.1**: `POST /admin/outbox/{id}/retry` acepta cualquier estado (`PENDING`, `FAILED` o
  `DEAD`) y reinicia `status='PENDING'`, `attempts=0`, `last_error=NULL`.
- **RF-60.3.2**: `scheduleRetry($idempotencyKey)` permite reencolar también `DEAD`
  (`status IN ('PENDING','FAILED','DEAD')`).

### RF-60.4: Observabilidad sin degradar
- **RF-60.4.1**: `GET /health/deep` mantiene `outbox_failed` como COUNT de `FAILED` con
  `updated_at < NOW() - INTERVAL 1 HOUR` (reintentables) y **degrada** si `> 0`.
- **RF-60.4.2**: `GET /health/deep` añade `outbox_dead` con `count` de `DEAD` y
  `status='ok'` si `0` / `'warning'` si `> 0`, sin alterar `allOk` (informativo, **no** degrada).
- **RF-60.4.3**: El contrato de `/health/deep` es aditivo: no se rompe la semántica previa.
- **RF-60.4.4**: El panel de administración puede listar/reintentar los items `DEAD`
  (resumen de estados incluye `dead`).

---

# Fase 54: Batería de aceptación E2E (BLOCK 42)

**Motivo**: la suite cubre cada pieza por separado (unitarias y bloques por fase), pero no existía
una prueba que recorriera el **ciclo de vida completo de un huésped** encadenando los endpoints
reales con los simulados `/sim/*`. Una regresión de integración (p. ej. que la salida F49 no
dispare tras una entrada F42, o que el QR de F51 no transicione RESERVED→OCCUPIED antes de la
coreografía) podía pasar desapercibida aunque cada bloque aislado siguiera en verde.

**Sala de banco**: PROTO2 (`rooms.id=12`, `code='PROTO2'`, pack `305`, RPI `a0e549858428`,
`room_type` STANDARD con franja RENTABLE 24/7).

## RF-61: Batería de aceptación end-to-end determinista (BLOCK 42)

### RF-61.1: Objetivo y alcance
- **RF-61.1.1**: debe existir un único bloque secuencial de aceptación (`BLOCK 42` en
  `api/bin/run-tests.sh`) que recorra el ciclo completo de un huésped sobre PROTO2, compartiendo
  el estado (`stay_id`, `jti`, `qr_text`) entre pasos.
- **RF-61.1.2**: el ciclo mínimo es: emisión de QR (crea stay `RESERVED`) → validación de QR +
  apertura → entrada simulada → consolidación de `entry_confirmed_at` → salida simulada →
  `exit_deadline` → confirmación de salida por el worker `exit-scan` → cierre de la estancia.
- **RF-61.1.3**: cada paso asertará tanto la respuesta HTTP como el estado observable en
  `GET /api/v1/rooms/12/live` y/o la BD (`stays`, `qr_credentials`, `iot_sessions`,
  `access_events`).
- **RF-61.1.4**: el bloque es el último de la suite (tras `BLOCK 41`) y no altera la semántica de
  los bloques 1–41.

### RF-61.2: Determinismo, sin hardware y sin cuota
- **RF-61.2.1**: el bloque no depende de hardware físico: la puerta y la presencia se inyectan con
  `POST /sim/rooms/12/door` y `POST /sim/rooms/12/presence` (`provider=SIMULATED`).
- **RF-61.2.2**: el bloque no consume cuota Tuya/IoT Core: con `rooms.simulated_override=1`,
  `LockGatewayFactory` resuelve `SimulatedLockGateway` (no acciona el relé real) y
  `SensorIngressFactory` resuelve el ingress simulado; no se invoca la nube ni el poller.
- **RF-61.2.3**: las esperas son acotadas y con sondeo (poll con timeout), no `sleep` fijos
  arbitrarios; el bloque no queda colgado si una precondición no se cumple.

### RF-61.3: Precondiciones y SKIP explicativo
- **RF-61.3.1**: si falta el servidor HTTP, alguna de las claves `SIM-CLIENT`, `VB6-MAIN`,
  `RPI-DEV` o `ADMIN-CLI`, o el acceso a BD, el bloque completo se marca **SKIP** con motivo
  explícito (nunca FAIL).
- **RF-61.3.2**: si PROTO2 no tiene un **pack con dispositivo `RPI` resoluble**, se hace SKIP del
  bloque con mensaje.
- **RF-61.3.3**: si `POST /api/v1/qr` no devuelve `201` (p. ej. `409 room_busy` o
  `422 slot_not_rentable`), se hace SKIP del flujo completo, no FAIL.
- **RF-61.3.4**: si no hay ningún worker `exit-scan` en ejecución, el bloque arranca uno propio y
  lo detiene en el cleanup.

### RF-61.4: Idempotencia y limpieza
- **RF-61.4.1**: el bloque es repetible: al inicio normaliza PROTO2 (cierra estancias activas,
  limpia `iot_sessions`/`presence_events`, fija `simulated_override=1` y `presence_check_seconds=5`)
  y usa `POST /dashboard-api/rooms/reset` como reset determinista.
- **RF-61.4.2**: al terminar (éxito o fallo) restaura `simulated_override` y
  `presence_check_seconds` al valor previo, cierra su estancia, borra su `iot_sessions`/
  `presence_events`, deja la sala en `FREE` sin `cooldown_until` y mata solo el `exit-scan` que él
  haya arrancado.
- **RF-61.4.3**: las claves de idempotencia se generan por ejecución (`e2e-f54-qr-…-$(date +%s)`,
  `e2e-f54-close-…-$(date +%s)`) para permitir repetición sin colisiones.
- **RF-61.4.4**: se preservan `access_events` y `qr_credentials` como auditoría (patrón `BLOCK 22`).

### RF-61.5: Trazabilidad
- **RF-61.5.1**: el bloque se documenta en `AGENTS.md` (tabla de fases → runner) como
  `F54 / BLOCK 42`.
- **RF-61.5.2**: cada aserción indica el requisito que cubre (F51 para el ciclo de QR, F42 para la
  ventana de entrada, F49/RF-47 para la salida, F41 para la atomicidad/dedup).
- **RF-61.5.3**: el bloque no introduce cambios de contrato de API (ver `contracts.md`, Fase 54).

### RF-61.6: No regresión
- **RF-61.6.1**: `bash bin/run-tests.sh` termina con **0 failures**; el nuevo bloque solo añade
  PASS o SKIP.
- **RF-61.6.2**: el bloque no degrada `health/deep` por su cuenta más allá del efecto real de
  `POST /stays/{id}/close` (encola `stay.closed` en `outbox_vb6`).

---

# Fase 55: Panel de aceptación manual `/pruebas` (dev tool)

**Motivo**: la batería E2E (F54/BLOCK 42) es automática y determinista, pero las pruebas que
requieren hardware real (escaneo físico del QR, apertura del relé, sensor de puerta, presencia
24G, switch) deben ejecutarse a mano. Faltaba una herramienta de campo para recorrerlas, anotar el
resultado de cada una y guardar corridas comparables hasta que todo quede en verde.

## RF-62: Panel de aceptación manual

### RF-62.1: Página y catálogo
- **RF-62.1.1**: debe existir una página pública (`GET /pruebas`, sin auth, coherente con
  `/dashboard` y `/simula`) que liste las **53 pruebas** del protocolo manual de PROTO2.
- **RF-62.1.2**: el catálogo vive versionado en `api/public/assets/acceptance-tests.json` con
  `blocks` y `tests` (campos `id`, `block`, `type`, `title`, `action`, `expected`, `evidence`);
  la página lo carga con `fetch` y muestra un estado de error si falta o está malformado.
- **RF-62.1.3**: cada prueba es marcable como **PASS / FAIL / N/A / Pendiente** con notas libres;
  `N/A` exige nota por defecto.

### RF-62.2: Progreso y navegación
- **RF-62.2.1**: la UI muestra el progreso global (contadores por estado y porcentaje), la tira de
  celdas por prueba, el bloque actual y la posición (`N/53`).
- **RF-62.2.2**: existen "siguiente pendiente", navegación anterior/siguiente, índice por bloques
  y salto directo a una prueba.
- **RF-62.2.3**: el estado se distingue **nunca solo por color** (icono + etiqueta + forma/patrón).
- **RF-62.2.4**: la página es usable en móvil (objetivos táctiles grandes, barra de veredictos fija)
  y en escritorio (índice lateral + detalle).

### RF-62.3: Captura de estado y criterio de cierre
- **RF-62.3.1**: cada prueba ofrece **📸 Capturar estado**, que adjunta a esa prueba un snapshot de
  `GET /api/v1/rooms/<room>/live` y `GET /api/v1/health/deep` (con `captured_at` y errores si son
  parciales).
- **RF-62.3.2**: el banner **TODO EN VERDE** aparece solo cuando `pending=0` y `fail=0`; por defecto
  `N/A` cuenta como verde (`config.naCountsAsGreen=true`), con modo estricto alternativo.

### RF-62.4: Persistencia y corridas
- **RF-62.4.1**: las corridas se guardan en `api/run/acceptance/<run-id>.json` (fuera de git) a
  través de `POST /dashboard-api/acceptance/save`; `run_id` saneado por whitelist
  `^[A-Za-z0-9_-]{1,64}$` y escritura atómica.
- **RF-62.4.2**: `GET /dashboard-api/acceptance/list` lista las corridas (metadatos y resumen) y
  `GET /dashboard-api/acceptance/get?id=` devuelve una corrida completa.
- **RF-62.4.3**: `DELETE /dashboard-api/acceptance/delete?id=` borra una corrida.
- **RF-62.4.4**: la UI autoguarda (debounce + indicador), permite reanudar una corrida en curso,
  cargar una anterior, exportar JSON/Markdown e imprimir.

### RF-62.5: No regresión
- **RF-62.5.1**: los endpoints existentes no cambian de contrato; las rutas nuevas son aditivas.
- **RF-62.5.2**: `bash bin/run-tests.sh` termina con **0 failures** con el nuevo `BLOCK 43`.
- **RF-62.5.3**: la lógica pura se cubre con `tests/Unit/acceptance-logic.test.js` (sin DOM/red/BD).

# Fase 56: La puerta del croquis sigue al sensor físico (Bug del panel)

**Motivo**: al escanear un QR válido, el panel abría la puerta del croquis en el mismo instante
del comando al relé (`access_events` `OPEN` OK), 5–7 s antes de que la puerta se abriera de
verdad (magneto `PROXIMITY OPEN`). El comando del relé no es apertura física: solo libera el
pestillo. Esto revoca la decisión de RF-57.5.1 (F48/TSK-F48-05).

## RF-63: Puerta visual = evidencia física

### RF-63.1: Al escanear el QR solo cambia el pestillo
- **RF-63.1.1**: al validar un QR, el croquis debe mantener la puerta **cerrada**; el único
  cambio visual de acceso es el **pestillo en verde** (y el toast de acceso concedido).
- **RF-63.1.2**: el comando de apertura (`access_events` `OPEN` OK) **no** debe alterar el
  estado visual de la puerta (arco/hoja) ni encender la bombilla por sí mismo.

### RF-63.2: La puerta se abre con el sensor de puerta
- **RF-63.2.1**: la puerta del croquis se abre **únicamente** con evidencia física:
  `iot_session.door_state = OPEN` (evento `PROXIMITY OPEN` aplicado) o el pulso anti-colapso
  derivado de un `PROXIMITY OPEN` real reciente (`DOOR_PULSE_HOLD_MS = 1200 ms`), que cubre
  `OPEN`+`CLOSED` colapsados en el mismo ciclo SSE.
- **RF-63.2.2**: la puerta vuelve a cerrada con `PROXIMITY CLOSED` (o al expirar el pulso si
  no llega el `CLOSED`).

### RF-63.3: Sin regresiones ni cuota
- **RF-63.3.1**: no cambian contratos de API (`/live`, SSE, `recent_events`, `recent_presence`),
  ni la coreografía del monigote, ni la regla de salida, ni las anomalías.
- **RF-63.3.2**: la decisión visual es una **función pura** testeable sin DOM/red/BD.
- **RF-63.3.3**: no consume cuota Tuya (opera sobre el push y el SSE existentes).
- **RF-63.3.4**: la regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

# Fase 57: Verificación de salida visible y coherente (Bug del panel)

**Motivo**: con el huésped dentro, al abrir y cerrar la puerta el panel se quedaba 4–5 s sin
reaccionar (sin timer) y después saltaba de dentro a verificando/fuera. Causas: el conteo de
salida solo existía si ya había `exit_deadline` (es decir, `presence = ABSENT`), y la ventana
interna esperaba un `PRESENT` fresco con un hold corto (6 s) que el radar (4–8 s entre eventos,
13–40 s para reportar ausencia) no cubría.

## RF-64: Ventana de verificación de salida visible

### RF-64.1: La verificación arranca al cerrar
- **RF-64.1.1**: tras un cierre de puerta con ciclo de salida acreditado (apertura posterior a
  `entry_confirmed_at`), el monigote debe pasar **inmediatamente** al umbral con `?`.
- **RF-64.1.2**: durante toda la ventana debe verse un **timer encima de la cabeza** del
  monigote, con independencia de que `presence_state` sea `PRESENT`, `ABSENT` o `UNKNOWN`.

### RF-64.2: Ventana prudencial
- **RF-64.2.1**: la ventana dura **20 s** por defecto, anclada en `last_close_at`
  (`DEFAULT_EXIT_VERIFY_SECONDS` en `assets/choreography.js`), nunca menos que
  `exit_guard_seconds + 3` para no contradecir guardas mayores por sala.
- **RF-64.2.2**: si durante la ventana llega un `PRESENT` nuevo tras el cierre, el `?` se
  mantiene hasta agotar la ventana (espera prudencial completa) y solo entonces el monigote
  vuelve dentro.
- **RF-64.2.3**: si la ventana se agota sin ausencia confirmada (presencia o desconocido), la
  verificación se cancela y el monigote vuelve dentro (`DENTRO`), sin residuos de episodio.

### RF-64.3: La ausencia corta la verificación
- **RF-64.3.1**: cuando el backend emite `exit_deadline` (`last_absent_since + exit_guard_seconds`),
  el timer pasa a ese deadline (manda sobre la ventana local).
- **RF-64.3.2**: al confirmar el dominio la salida (`stay.status = EXITED`), el timer se corta y
  el monigote sale fuera (`SALIDA_CONFIRMADA`); no se inventa la confirmación en el cliente.

### RF-64.4: Sin regresiones ni cuota
- **RF-64.4.1**: la verificación de **entrada** (`VERIFICANDO_ENTRADA`, RF-46.4) no cambia;
  tampoco la puerta/pestillo (RF-63), la luz, las anomalías ni la regla de salida del backend.
- **RF-64.4.2**: no cambian contratos de API; la lógica nueva es **pura y testeable** sin
  DOM/red/BD; no consume cuota Tuya.
- **RF-64.4.3**: la regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

# Fase 58: Orden por milisegundos de los eventos de sensor (Bug del panel)

**Motivo**: con el huésped dentro, al abrir y cerrar la puerta, el croquis mostraba a veces el
cierre 4–5 s tarde. El pipeline es rápido (0,1–1,3 s) y el panel pinta de `door_state`; la causa
es que Tuya entrega el sello del dispositivo en milisegundos (`status[].t`) pero el pipeline lo
**truncaba a segundos** y comparaba a segundos, por lo que OPEN+CLOSED del mismo segundo se
ordenaban por llegada/lock (no por ocurrencia) y el OPEN podía aplicarse **después** del CLOSED,
dejando `door_state=OPEN` tras un cierre físico hasta el siguiente evento (3–5 s).

## RF-65: Orden por ocurrencia con precisión de milisegundos

### RF-65.1: Conservación del sello del dispositivo
- **RF-65.1.1**: `occurred_at` de un evento real de Tuya debe conservar los milisegundos del
  sello `status[].t` (13 dígitos); un sello en segundos (10 dígitos) se acepta como fallback.
- **RF-65.1.2**: `presence_events.occurred_at` e `iot_sessions.last_door_event_at` /
  `last_presence_event_at` (ya `DATETIME(3)`) deben almacenar la fracción; sin migración.

### RF-65.2: Decisión por ms
- **RF-65.2.1**: `SensorEventDecision::decide()` debe comparar `occurred_at` en **milisegundos**:
  un evento con ms anterior al último aplicado del mismo sensor es `stale` aunque esté en el
  mismo segundo (p. ej. OPEN llegado tarde tras CLOSED).
- **RF-65.2.2**: El `fingerprint` lógico (`sha1(room|sensor|value|segundo)`) se mantiene a
  segundos para conservar la idempotencia de reenvíos; la igualdad de ms + mismo valor sigue
  siendo `duplicate`.
- **RF-65.2.3**: Sellos convertidos a MySQL (auditoría y estado de sesión) deben preservar la
  fracción; los parsers aceptan ISO-8601 con `.sss`.

### RF-65.3: No regresión
- **RF-65.3.1**: No cambian contratos de forma, rutas, códigos ni la lógica de puerta/presencia,
  la coreografía del panel (F56/F57), la regla de salida, la luz ni las anomalías.
- **RF-65.3.2**: Los eventos simulados (`/sim/*`, `provider=SIMULATED`) y las estancias no se
  ven afectados; la lógica es **pura y testeable**.
- **RF-65.3.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**,
  con un caso nuevo que reproduce la llegada invertida del mismo segundo.

# Fase 59: Un QR nuevo limpia el ciclo anterior (Bug del panel)

**Motivo**: tras una prueba completa (salida confirmada, monigote fuera), al generar un nuevo QR
el monigote saltaba dentro. La salida deja `rooms.cooldown_until = +20 s` (anti-reentrada) y
marcas IoT del ciclo anterior; la creación de QR (`/dashboard-api/qr-test/create` y la emisión
real `POST /api/v1/qr`) **no limpiaba** ni el cooldown ni el estado IoT. La coreografía evalúa
`cooldown && (OCCUPIED || RESERVED)` antes del grupo QR → `ANTI_REENTRADA` (monigote `INSIDE`).
Además, tras una salida el panel no muestra QR activo (`qr_status` solo considera estancias
RESERVED/OCCUPIED), por lo que el único botón visible es "➕ Crear QR": la UI empujaba a la ruta
sin reset.

## RF-66: La emisión de un QR nuevo parte de un ciclo limpio

### RF-66.1: Limpieza al crear/emitir
- **RF-66.1.1**: Al crear un QR nuevo (panel de pruebas `POST /dashboard-api/qr-test/create` y
  emisión real `POST /api/v1/qr`), la habitación debe quedar sin cooldown heredado
  (`rooms.cooldown_until = NULL`).
- **RF-66.1.2**: El estado IoT heredado del ciclo anterior debe quedar neutro:
  `door_state`/`presence_state = UNKNOWN` y `last_open_at`, `last_close_at`,
  `last_absent_since`, `last_door_event_at`, `last_presence_event_at`, `last_door_value` y
  `last_presence_value` a `NULL`. La limpieza es **idempotente** y compartida por ambos flujos.
- **RF-66.1.3**: No se crean/alteran estancias, deudas ni credenciales por la limpieza; cada
  flujo conserva sus guardas (`404`/`409`/`422` en el panel de pruebas, `room_busy` en la
  emisión real) y su respuesta sin cambios de forma.

### RF-66.2: Efecto en panel y validación
- **RF-66.2.1**: Tras generar un QR nuevo no debe mostrarse `ANTI_REENTRADA` por el ciclo
  anterior; el panel debe representar el estado del QR nuevo (p. ej. `QR_DISPONIBLE`, fuera).
- **RF-66.2.2**: El QR nuevo debe poder escanearse sin el rechazo `room_cooldown` provocado por
  el ciclo anterior.

### RF-66.3: No regresión
- **RF-66.3.1**: No se altera la semántica de `ANTI_REENTRADA` en la coreografía, ni F56/F57/F58,
  ni la regla de salida, la luz, las anomalías o el resto de endpoints.
- **RF-66.3.2**: La limpieza es una pieza **única y compartida** (interfaz + implementación PDO)
  usada por el panel de pruebas (crear/reset) y por la emisión real; sin SQL duplicado divergente.
- **RF-66.3.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**, con
  un caso que ensucia cooldown + IoT y verifica la limpieza al crear el QR (panel y real).

# Fase 60–F66: Almacén de bebidas — tipo `AlmacenBebidas`, cámaras IP y panel `/almacen`

**Motivo**: se quiere controlar un almacén de bebidas con acceso por QR de empleado y evidencia
en vídeo de cada entrada/salida. El sistema ya modela habitaciones, packs de dispositivos,
empleados con QR propio, permisos rol→tipo de habitación, sensores de puerta/presencia y un
pipeline IoT. Falta: un tipo de habitación de almacén, un dispositivo **cámara IP con subtipo**
(EXTERIOR/INTERIOR), **permisos por empleado**, el **registro de visitas con sus vídeos** y un
panel único en `/almacen`.

**Decisiones aprobadas** (2026-09-30): cámaras IP estilo `reconocimientoFacial` (RTSP); directo
con **go2rtc + WebRTC**; retención por defecto **1 día** (pruebas) / sin borrado en real;
permisos **rol + excepción por empleado (la excepción manda)**; panel **público en LAN**;
entrega de esta fase = **especificaciones**.

## RF-67: Tipo de habitación AlmacenBebidas y pack
- **RF-67.1**: Debe existir un tipo de habitación `ALMACEN_BEBIDAS` (código único) con nombre
  "Almacén de bebidas", reutilizando `room_types` (misma validación de código/ventanas).
- **RF-67.2**: El tipo define dos ventanas nuevas: `warehouse_confirm_seconds` (X, por defecto
  **40**) y `warehouse_exterior_margin_seconds` (M, por defecto **5**), validadas de forma pura
  (X ≥ 10 y ≤ 600; M ≥ 0 y ≤ 60).
- **RF-67.3**: Una habitación de tipo AlmacenBebidas es una `rooms` normal (estado, `pack_id`,
  cooldown, QR de huésped/empleado) y recibe un pack de dispositivos, sin campos especiales.
- **RF-67.4**: Debe poder crearse un pack de almacén con `RPI`, `LOCK`, `PROXIMITY`, `PRESENCE`,
  `SWITCH` y **2× `CAMERA`** (una EXTERIOR y una INTERIOR).

## RF-68: Dispositivo cámara IP y subtipo
- **RF-68.1**: `devices.kind` admite `CAMERA`; `Device::KIND_CAMERA` y `Device::allKinds()` lo
  incluyen y `DeviceService::validateKind()` lo acepta.
- **RF-68.2**: La cámara tiene **subtipo de posición** `EXTERIOR` o `INTERIOR`
  (`devices.subtype`), que determina **en qué momento se activa**; un valor distinto se rechaza.
- **RF-68.3**: La conexión RTSP (`rtsp://…`) y flags (`enabled`, `record_enabled`) se guardan en
  `devices.meta_json`, editables desde el panel; **nunca en git** (las URLs contienen credenciales).
- **RF-68.4**: Un pack puede tener más de una cámara
  (`uniq_devices_external(kind, external_id)` lo permite).
- **RF-68.5**: Las cámaras **no** consumen cuota Tuya ni entran en el pipeline ESP32/Tuya: no se
  añaden a `DEVICE_KIND_ESP32`/`DEVICE_KIND_TUYA`, a los pull-kinds, a `TRACKED_KINDS`/
  `RESYNC_KINDS` del consumer Pulsar ni al heartbeat.

## RF-69: Permisos de acceso (rol + excepción por empleado)
- **RF-69.1**: Sin excepción, la decisión es la existente `worker_role_room_types`
  (rol→tipo de habitación: concedido / denegado).
- **RF-69.2**: Se puede registrar una **excepción por empleado** (`worker_room_overrides`) con
  efecto `ALLOW` o `DENY` sobre un tipo de habitación; `UNIQUE(worker_id, room_type_id)`.
- **RF-69.3**: **La excepción del empleado manda sobre su rol**: `ALLOW` añade acceso aunque el
  rol no lo conceda; `DENY` lo quita aunque el rol sí lo conceda.
- **RF-69.4**: La política se aplica en la validación del QR de empleado (`WorkerQrService`)
  **antes** de abrir la puerta; el rechazo conserva el código/motivo existente `access_denied`.
- **RF-69.5**: El panel `/almacen` permite consultar y editar permisos de rol y de empleado.
- **RF-69.6**: La política es pura y testeable (`WarehouseAccessPolicy`); sin excepción el
  comportamiento es idéntico al actual (retrocompatible).

## RF-70: Visitas al almacén
- **RF-70.1**: Cada ciclo de acceso genera una `warehouse_visit` documentada con: empleado (si
  hubo QR), disparador (`QR`/`DOOR`/`PRESENCE`), hora de QR, entrada confirmada, salida y
  resultado (`ENTERED`/`NO_SHOW`/`ANONYMOUS`/`DENIED`).
- **RF-70.2**: La visita agrupa sus grabaciones por cámara y por episodio
  (`ENTRY`/`EXIT`/`PRESENCE`).
- **RF-70.3**: Las visitas son consultables y filtrables por empleado, fecha y resultado.
- **RF-70.4**: Un acceso denegado por permisos se registra como intento `DENIED` con motivo,
  **sin** abrir puerta ni iniciar grabación.
- **RF-70.5**: Una visita `NO_SHOW` (QR/door sin presencia en X) queda documentada con la
  evidencia exterior (caso QR) o sin vídeo (caso door), según RF-71.

## RF-71: Motor de grabación (casos de uso)
**Señales**: `QR_OK`, `DOOR_OPEN`, `DOOR_CLOSE`, `PRESENT`, `ABSENT`. **Ventanas**: X =
`warehouse_confirm_seconds` (40 s), M = `warehouse_exterior_margin_seconds` (5 s).
- **RF-71.1**: QR válido → se inician **ambas** cámaras (episodio `ENTRY`) y arranca la ventana X
  (sin presencia todavía).
- **RF-71.2**: Si en X **no** hay presencia interior → se para y **descarta** la grabación
  INTERIOR; la EXTERIOR **se conserva** (hasta cierre de puerta + M) como evidencia del intento.
  Resultado `NO_SHOW`.
- **RF-71.3**: Si en X **hay** presencia → la entrada se consolida (`ENTERED`) y se sigue grabando
  hasta la salida.
- **RF-71.4**: La puerta abre **sin** QR → se inician ambas; si en X no hay presencia se paran y
  **descartan las dos**. Se refleja como visita (y anomalía `DoorOpenWithoutQr` ya existente).
- **RF-71.5**: Se detecta **presencia sin grabación activa** (p. ej. puerta que quedó abierta de un
  ciclo anterior) → se inician ambas (episodio `PRESENCE`).
- **RF-71.6**: Tras haber habido presencia, al perderse (`ABSENT`): **INTERIOR para ya**;
  **EXTERIOR para M segundos después**; se cierra la visita (`exited_at`).
- **RF-71.7**: Orden por **milisegundos** (F58) y deduplicación de señales (fingerprint);
  los eventos simulados (`/sim`, `provider=SIMULATED`) son soportados.
- **RF-71.8**: La decisión es **pura y testeable** (`WarehouseRecordingDecision`); el servicio
  **ignora** habitaciones cuyo tipo no sea `ALMACEN_BEBIDAS` (no afecta al flujo de huésped).

## RF-72: Directo con go2rtc
- **RF-72.1**: go2rtc se instala como servicio `systemd` y mantiene un stream por cámara a partir
  de su `meta_json.rtsp_url`.
- **RF-72.2**: El panel muestra el directo de ambas cámaras (EXTERIOR/INTERIOR) con indicador de
  grabación por cámara.
- **RF-72.3**: La sincronización de streams con go2rtc ocurre al crear/editar/borrar cámaras y en
  el arranque; **las URLs RTSP no se escriben en logs**.
- **RF-72.4**: El directo es **bajo demanda** (solo mientras hay panel abierto); sin espectadores
  no se decodifica vídeo.

## RF-73: Recorder y retención
- **RF-73.1**: Un daemon `systemd` (`warehouse-recorder`) arranca/para `ffmpeg` por cámara según el
  motor; graba MP4/H.264 en `.tmp` y **renombra al cerrar limpio** (patrón `reconocimientoFacial`).
- **RF-73.2**: El descarte borra el parcial/fichero y marca `DISCARDED`; un error marca `FAILED`
  con motivo; nunca se deja un `.tmp` huérfano.
- **RF-73.3**: Retención configurable en `system_settings` (`warehouse.retention_days`, por defecto
  **1** en pruebas; `0`/negativo = **sin borrado automático**, entorno real).
- **RF-73.4**: Los clips se sirven con soporte **HTTP Range** (seek) y **miniatura** (poster).
- **RF-73.5**: Todo es local; **cero cuota Tuya** y sin dependencia de la nube para grabar.

## RF-74: Panel `/almacen`
- **RF-74.1**: `GET /almacen` sirve una **página única** (una sola vista, sin secciones),
  pública en LAN, servida por el mismo PHP (patrón de `/dashboard`).
- **RF-74.2**: La página muestra: estado del almacén (libre/ocupado), visita activa (empleado y
  tiempo dentro), directo de las 2 cámaras, visitas con sus vídeos de entrada/salida, permisos y
  controles.
- **RF-74.3**: Estado en vivo por **SSE propio** (`/almacen-api/event-stream`) con reconexión y
  fallback a polling; nunca queda en polling permanente.
- **RF-74.4**: Interfaz **sencilla y responsiva**; en MVP LAN **sin login**.
- **RF-74.5**: Endpoints `/almacen-api/*` públicos con forma estable: `state`, `visits`,
  `visits/{id}`, `recordings/{id}/video|poster`, `cameras` (CRUD), `access`, `door/open`,
  `event-stream`.
- **RF-74.6**: Los vídeos de una visita se ven **juntos** (entrada y salida) desde el mismo panel.

## RF-75: Brainstorm — qué más ver/controlar (deseable, no bloqueante)
Requisitos **deseables/futuros** para el mismo panel (lista ampliable):
- **RF-75.1**: Ocupación en vivo, tiempo dentro, última entrada/salida, aforo.
- **RF-75.2**: Métricas: visitas/día, duración media, horas punta, empleado más frecuente.
- **RF-75.3**: Alertas: puerta abierta demasiado, presencia sin QR, cámara offline, grabación
  fallida, retención/espacio en disco.
- **RF-75.4**: Buscar/filtrar visitas (empleado, fecha, resultado) y exportar CSV.
- **RF-75.5**: Miniatura (snapshot) por visita y descarga de clips.
- **RF-75.6**: Historial de accesos denegados con motivo.
- **RF-75.7**: Matriz de permisos rol × empleado editable.
- **RF-75.8**: Salud de cámaras/go2rtc/recorder y uso de disco.
- **RF-75.9**: Abrir puerta, forzar grabación y marcar incidencia.
- **RF-75.10**: Selector de varios almacenes si hubiera más habitaciones del tipo.
- **RF-75.11**: (Futuro) inventario de bebidas, temperatura, audio bidireccional si la cámara lo
  permite.

## RF-76: No regresión y pruebas
- **RF-76.1**: No se alteran rutas, códigos ni campos existentes; el tipo y los permisos nuevos
  son **retrocompatibles** (sin excepción = comportamiento actual).
- **RF-76.2**: Tests unitarios puros (decisión de grabación, política de acceso, validación de
  subtipo) + **BLOCK 44** del runner (HTTP/BD).
- **RF-76.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

---

# Fase 67: Croquis en vivo del almacén en `/almacen` (RF-77)

**Motivo**: el panel `/almacen` muestra el directo de las cámaras, las visitas y los permisos,
pero no hay una representación visual inmediata del estado físico de la sala. Se quiere un
**croquis compacto y simple** (no el plano detallado del `/dashboard`) que permita ver de un
vistazo si la puerta está abierta, si hay alguien dentro, la luz y las cámaras. Debe integrarse
en el panel existente **sin añadir secciones nuevas**.

## RF-77: Croquis en vivo del almacén
- **RF-77.1**: El panel `/almacen` muestra un **croquis compacto en vivo**, integrado dentro de la
  sección existente **"Directo"** (junto a las cámaras), **sin crear secciones nuevas**. El croquis
  representa: puerta abierta/cerrada, persona dentro/fuera, luz (switch) y cámaras
  (EXTERIOR/INTERIOR, con indicador de grabación).
- **RF-77.2**: El croquis incluye **etiquetas de texto** (p. ej. `PUERTA ABIERTA`, `PRESENTE`,
  `VACÍO`, `LUZ ON/OFF`) y la **última entrada/salida** (`last_open_at`/`last_close_at`), de modo
  que el estado no dependa solo del color.
- **RF-77.3**: `GET /almacen-api/state` expone un bloque **aditivo** `live` con
  `door_state`, `presence_state`, `switch_state`, `last_open_at`, `last_close_at` y
  `last_absent_since` de la sala `ALMACEN_BEBIDAS`, leídos de `iot_sessions` y del
  `devices.meta_json.switch_state` del `SWITCH`. **No se altera ningún campo existente.**
- **RF-77.4**: El SSE `/almacen-api/event-stream` incluye el bloque `live` en su fingerprint, de
  modo que un cambio de puerta/presencia/luz se empuja sin recargar la página.
- **RF-77.5**: La puerta del croquis sigue la **regla F56** (`Choreography.resolveDoorOpen`): se
  abre **solo** con el sensor físico `PROXIMITY` (más pulso anti-colapso derivado de
  `last_open_at`); el comando del relé **no** la abre.
- **RF-77.6**: El croquis es **responsivo** (columna en móvil, lado a lado en escritorio) y
  **accesible**: texto además de color, `role="img"` con `<title>/<desc>`, y respeta
  `prefers-reduced-motion`.
- **RF-77.7**: **No regresión**: no se alteran rutas, códigos ni campos existentes de
  `/almacen-api/*` ni `/api/v1/*`; la regresión completa (`bash bin/run-tests.sh`) termina con
  **0 failures** y un **BLOCK 45** nuevo.

---

# Fase 68: Reproducción de visitas en `/almacen` (RF-78)

**Motivo**: el panel permite ver los clips de una visita, pero no **reconstruir visualmente** lo
que ocurrió. Se quiere poder pulsar **"Reproducir visita"** y ver, sincronizado, al monigote
del croquis escaneando el QR, cruzando la puerta, permaneciendo dentro (con el tiempo dentro
avanzando) y saliendo, mientras el reloj de la visita avanza y las cámaras reproducen sus
grabaciones. Debe ser lo más visual y entendible posible y **no crear secciones nuevas**.

## RF-78: Reproducción de una visita
- **RF-78.1**: Cada visita del listado ofrece una acción **"Reproducir visita"** que activa el
  **modo reproducción** en la sección existente **"Directo"** (croquis + cámaras), sin secciones
  nuevas.
- **RF-78.2**: En modo reproducción, el croquis **anima al monigote** según los hitos de la
  visita: acercamiento al lector, **escaneo del QR**, cruce de la puerta (puerta abierta),
  **estancia dentro** (halo y luz) y salida. El croquis incorpora un **lector QR** junto a la
  puerta.
- **RF-78.3**: Entre el croquis y las cámaras se muestra una **banda de tiempo** con: reloj de la
  **hora real** de la visita (`HH:MM:SS`), hora de **entrada** y **salida**, **contador de tiempo
  dentro** y una **barra con marcadores** (QR · Entrada · Salida) navegable.
- **RF-78.4**: Las **cámaras** (EXTERIOR/INTERIOR) reproducen en modo reproducción los clips
  guardados de la visita, **sincronizados** con el reloj maestra. Sin grabación en un tramo se
  muestra un aviso ("sin grabación").
- **RF-78.5**: Controles: **play/pausa**, **búsqueda** (scrub) y **velocidades 1×/2×/4×/8×**; botón
  **"Volver en vivo"** que restaura el panel en directo.
- **RF-78.6**: Visitas **sin grabaciones** (p. ej. `NO_SHOW` o cámaras desactivadas) se reproducen
  igualmente con croquis + reloj; las cámaras muestran "sin grabación".
- **RF-78.7**: `GET /almacen-api/visits/{id}` añade **aditivamente** `requested_at` a cada
  `recording` (origen de sincronización). No cambia ningún campo ni ruta existente.
- **RF-78.8**: La lógica de reconstrucción es **pura y testeable** (`visit-playback.js`): construye
  la línea de tiempo y resuelve el fotograma por instante sin DOM ni red.
- **RF-78.9**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 46** nuevo.

---

# Fase 69: Vista en directo y encendido de cámaras en `/almacen` (RF-79)

**Motivo**: al reproducir una visita o si las cámaras están apagadas, no hay una forma directa y
visible de volver al **estado actual** de la sala. Se quiere un botón superior **"Ver en directo"**
que muestre el croquis con el estado real de los sensores (presencia, puerta, posición del
monigote) y las cámaras en directo, **encendiendo las cámaras** si están apagadas.

## RF-79: Vista en directo y encendido de cámaras
- **RF-79.1**: La cabecera del panel `/almacen` ofrece un botón **"Ver en directo"**.
- **RF-79.2**: Al pulsarlo, si había una **reproducción** activa se cierra y se muestra la vista
  en vivo: el croquis con el **estado actual** (presencia, puerta abierta/cerrada y **posición del
  monigote según los sensores**) y las cámaras en directo.
- **RF-79.3**: Si alguna cámara está **apagada** (`devices.meta_json.enabled = false`), el botón
  la **enciende** (`enabled=true`) y **sincroniza go2rtc** para que el directo funcione. Reutiliza
  `PATCH /almacen-api/cameras/{id}` y `POST /almacen-api/cameras/sync` (sin rutas nuevas).
- **RF-79.4**: El botón refleja su estado (**en directo** / **cámaras apagadas**); si hay cámaras
  apagadas, la sección "Directo" muestra un aviso con la acción de encender.
- **RF-79.5**: El botón **no** altera `record_enabled` (encender el directo no cambia la política
  de grabación).
- **RF-79.6**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 47** nuevo.

---

# Fase 70: Directo de cámaras por MJPEG en `/almacen` (RF-80)

**Motivo**: el iframe de go2rtc (`http://…:1984/stream.html`) se ve **negro** porque el puerto
1984 **no está abierto en el firewall** (ufw) y WebRTC/MSE no es fiable. El proyecto de
**reconocimiento facial** ya resuelve esto con un servidor **MJPEG** propio (un `ffmpeg` por
cámara, `multipart/x-mixed-replace`) mostrado en el navegador con un simple `<img>`. Se replica
ese enfoque en el panel `/almacen`.

## RF-80: Directo de cámaras por MJPEG
- **RF-80.1**: Un **servidor MJPEG** propio (`api/bin/cameras-live.js`) sirve cada cámara del
  almacén como `multipart/x-mixed-replace` a partir de su RTSP, con **un único `ffmpeg` por
  cámara compartido** entre espectadores y parada en reposo (idle).
- **RF-80.2**: El servidor escucha en **loopback** (`127.0.0.1`, puerto configurable, por defecto
  `8086`) y se expone al navegador por **proxy Apache** (`/almacen-live`), usando un puerto ya
  abierto (443/80). **No** se abre ningún puerto nuevo en el firewall.
- **RF-80.3**: El servidor se supervisa con **systemd** (`cerraduras-cameras-live.service`,
  `Restart=always`) e integra en `start-all.sh`/`stop-all.sh`.
- **RF-80.4**: `GET /almacen-api/state` (y `/almacen-api/cameras`) exponen **aditivamente**
  `mjpeg_url` por cámara, construido desde `CAMERAS_LIVE_BASE_URL`.
- **RF-80.5**: El panel `/almacen` muestra el directo con un **`<img>`** apuntando a `mjpeg_url`;
  si una cámara no responde, muestra **"sin señal"** sin romper el resto. Si `mjpeg_url` no está
  configurado, se conserva el iframe de go2rtc como **fallback**.
- **RF-80.6**: La lista de cámaras del servidor MJPEG se refresca periódicamente desde la API
  local (`/almacen-api/state` + `/almacen-api/cameras`), solo cámaras **habilitadas**; no se
  registran credenciales RTSP en logs.
- **RF-80.7**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 48** nuevo.

---

# Fase 71: Presencia real del almacén y frescura de señal (RF-81 / RF-82)

**Motivo**: en la sala `ALMACEN_BEBIDAS` (PROTO2) el croquis del panel `/almacen` no muestra al
monigote dentro aunque el sensor de presencia 24G sí detecta gente. Los eventos `PRESENT` llegan
por push, pero la credibilidad F48 (`no_context`) los descarta porque la sala no tiene `stays`/QR;
`iot_sessions.presence_state` queda en `ABSENT`. Además, cuando el sensor de puerta deja de
empujar, el croquis afirma `PUERTA CERRADA` con datos antiguos en lugar de indicar "sin datos".
La puerta física reporta CERRADA en Tuya (incidencia de montaje/sensor, fuera de alcance del
software): el panel debe reflejarlo con honestidad y marcar la señal como no fresca.

## RF-81: Presencia real del almacén
- **RF-81.1**: Los eventos `PRESENT` del sensor `PRESENCE` (provider TUYA) en salas
  `ALMACEN_BEBIDAS` son **siempre creíbles**: no se les aplica el filtro de contexto F48
  (`entryWindowActive`/`insideNoExitCycle`) pensado para habitaciones con estancia.
- **RF-81.2**: El croquis muestra al **monigote dentro** cuando `presence_state = PRESENT`, aunque
  no exista una visita de almacén (QR/puerta) activa.
- **RF-81.3**: Los eventos de presencia se propagan al motor de grabación
  (`WarehouseRecordingDecision`: `EV_PRESENT`/`EV_ABSENT`), de modo que un ciclo iniciado por
  presencia es posible.
- **RF-81.4**: En salas `ALMACEN_BEBIDAS` **no** se generan anomalías de huésped (p. ej. A2
  `presence_without_stay`) por la presencia normal del almacén.
- **RF-81.5**: El comportamiento F48 de las habitaciones de huésped **no cambia**.

## RF-82: Frescura de la señal en el croquis
- **RF-82.1**: `GET /almacen-api/state` expone **aditivamente** en `live`
  `door_age_seconds` y `presence_age_seconds`, calculados desde el último evento **recibido** por
  sensor (`presence_events.received_at`); `null` si no hay evento previo.
- **RF-82.2**: El croquis trata la puerta como **"sin datos"** (no como `CERRADA`) cuando la edad
  de la señal supera un umbral de frescura (`DOOR_STALE_SECONDS`). *(Derogado por RF-83.2, F72.)*
- **RF-82.3**: El SSE `/almacen-api/event-stream` incluye los nuevos campos en su fingerprint.
- **RF-82.4**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 49** nuevo.

---

# Fase 72: Estado persistente de la puerta y resync periódico (RF-83 / RF-84)

**Motivo**: el sensor de puerta MC400D es **edge-triggered**: solo emite al abrir/cerrar. Por eso
un estado `OPEN` (o `CLOSED`) es la **última verdad conocida** y debe permanecer hasta que llegue el
evento contrario; no debe caducar a "sin datos" por el mero paso del tiempo (RF-82.2 resultó
incorrecto). Como contrapartida, si un push se pierde (hueco real observado 09:19–10:20), el estado
se queda congelado en el valor anterior; se añade un **resync REST periódico** del sensor de puerta
para recuperar transiciones perdidas.

## RF-83: El croquis conserva el último estado de puerta conocido
- **RF-83.1**: El chip/estado de puerta del croquis se decide **solo** por el último estado de
  dominio: `OPEN` → `PUERTA ABIERTA` (regla F56), `CLOSED` → `PUERTA CERRADA`.
- **RF-83.2**: El croquis muestra `PUERTA SIN DATOS` **únicamente** cuando nunca hubo estado
  (`door_state` ausente/`UNKNOWN`). La antigüedad de la señal (`door_age_seconds`) **no** degrada
  el chip; queda como dato de diagnóstico.
- **RF-83.3**: El croquis de presencia no cambia: `PRESENT` pinta al monigote dentro.

## RF-84: Resync REST periódico del sensor de puerta  *(DEROGADO por RF-87, F74)*
- **RF-84.1**: El consumer Pulsar sondea por REST (`GET /devices/{id}/status`) solo el sensor
  **PROXIMITY** del almacén cada `CONSUMER_DOOR_RESYNC_MS` (por defecto `600000` ms = 10 min),
  además del resync puntual al (re)conectar el WS.
- **RF-84.2**: El contador de rate-limit del resync periódico es **independiente** del de
  `ws-open`, para no suprimir el resync tras una reconexión.
- **RF-84.3**: El sondeo periódico respeta el **presupuesto de cuota** compartido
  (`api/run/tuya-quota.json`): si el presupuesto horario/diario está agotado, no sondea.
- **RF-84.4**: El resync reenvía el estado por el webhook, de modo que un `OPEN`/`CLOSED` perdido
  se recupera y `door_age_seconds` se refresca. Sin rutas nuevas ni llamadas a Tuya desde el panel.
- **RF-84.5**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 50** nuevo.

---

# Fase 73: Tope de duración de grabaciones en pruebas y purga del almacén (RF-85 / RF-86)

**Motivo**: en pruebas (`cerraduras.duckdns.org`) las grabaciones de `/almacen` pueden durar toda
la estancia: el motor solo detiene al cambiar de estado y una presencia ruidosa prolonga el clip.
Observado: 22 clips = 912 MB y subiendo. Hasta pasar a producción se limita cada grabación a 1
minuto y se añade una purga total de la sala.

## RF-85: Tope configurable de duración de grabación
- **RF-85.1**: El recorder detiene y **finaliza como `SAVED`** toda grabación en estado
  `RECORDING` cuya `started_at` supere `WAREHOUSE_MAX_RECORDING_SECONDS`.
- **RF-85.2**: El tope aplica por igual a `EXTERIOR` e `INTERIOR`; cada episodio produce como
  máximo un clip acotado (no se encadena hasta que el motor cambie de estado).
- **RF-85.3**: `WAREHOUSE_MAX_RECORDING_SECONDS=0` o ausente = **sin límite** (valor de
  producción). Se lee de `.env`; por defecto `0`.
- **RF-85.4**: La finalización reutiliza el camino existente (`stop_requested` → renombrado,
  póster y `duration_s`); los clips acotados no se marcan como `FAILED`.

## RF-86: Purga total de grabaciones y visitas del almacén
- **RF-86.1**: Existe una herramienta de mantenimiento que elimina, para una sala
  `ALMACEN_BEBIDAS` (o todas), las filas de `camera_recordings`, `warehouse_visits` y
  `warehouse_state`, y los ficheros bajo `data/cameras/<room_id>/`.
- **RF-86.2**: La herramienta solo borra ficheros dentro de `data/cameras/` (anti path-traversal)
  y detiene antes las grabaciones activas para no dejar procesos ffmpeg huérfanos.
- **RF-86.3**: **No regresión**: no se alteran rutas, códigos ni campos de la API existente; la
  regresión completa termina con **0 failures** y un **BLOCK 51** nuevo.
---

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

**Motivo**: la cuenta de Tuya se factura por llamadas a la API. Cualquier sondeo REST **periódico**
(el resync de puerta de RF-84) gasta créditos de forma continua sin que el usuario lo controle. La
recepción de sensores debe depender **solo de los push del Message Service de Tuya** (sin cuota);
las consultas REST quedan reservadas a acciones explícitas del operador (cargar el panel, pulsar
"Comprobar dispositivos", calibración) y, como máximo, al resync puntual que ya existía al
(re)conectar el WS. Se elimina el resync periódico introducido en F72.

## RF-87: Sin polling periódico de cuota Tuya
- **RF-87.1**: Ningún proceso consulta la API REST de Tuya mediante un temporizador (`setInterval`)
  que consuma cuota. Se elimina el resync periódico del sensor de puerta.
- **RF-87.2**: El estado de puerta y presencia llega por **push** (consumer Pulsar → webhook) y se
  conserva como último estado conocido (RF-83). No se refresca por sondeo temporal.
- **RF-87.3**: Se mantiene **solo** el resync puntual al (re)conectar el WS (comportamiento previo
  a F72), que no es periódico.
- **RF-87.4**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y el **BLOCK 50** actualizado.

---

# Fase 75: Refresco de sensores del almacén bajo demanda (RF-88 / RF-89 / RF-90)

**Motivo**: la puerta del almacén aparecía "cerrada/sin datos" estando físicamente abierta porque la
batería E2E (`run-tests.sh`, BLOCK 42) borra `iot_sessions` y `presence_events` de PROTO2 (la sala
del almacén), y el sensor MC400D es edge-triggered: al seguir abierta no reemite, así que el sistema
no puede re-aprender el estado sin una relectura. Además, la presencia del 24G se mostraba con
`move` (movimiento del pasillo), generando monigote dentro sin nadie. Se resuelve sin ningún sondeo
periódico: una lectura puntual al abrir el panel (con cooldown) y un botón manual, y presencia
estricta.

## RF-88: Refresco de sensores bajo demanda (sin cuota periódica)
- **RF-88.1**: `POST /almacen-api/sensors/refresh` (público LAN, como el resto de `/almacen-api`)
  realiza **una** lectura REST del sensor de puerta (`PROXIMITY`) de la sala y la aplica al estado
  de dominio por la ingesta existente (`TuyaSensorIngress` + `IotSessionService`).
- **RF-88.2**: La lectura respeta el **presupuesto/backoff** compartido de Tuya
  (`api/run/tuya-quota.json`) y **nunca** se ejecuta por temporizador; solo por petición del panel.
- **RF-88.3**: Existe un **cooldown** en servidor (`ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS`, por
  defecto `1800`) por dispositivo de puerta, persistido en `devices.meta_json.status_probed_at`. Si
  está vigente, responde `throttled` sin gastar crédito.
- **RF-88.4**: El panel `/almacen` realiza **una** lectura al abrirse (tras conectar el SSE) y
  ofrece un botón **"Actualizar estado"** que fuerza la lectura. La respuesta se aplica al croquis.
- **RF-88.5**: La ruta es **aditiva**; no se alteran rutas, códigos ni campos existentes.

## RF-89: Presencia estricta del almacén (solo `presence`, no `move`)
- **RF-89.1**: En salas `ALMACEN_BEBIDAS`, un evento `PRESENT` de presencia solo es creíble si
  `tuya_raw_val === 'presence'`; los `move` se auditan como `no_context` y **no** cambian el estado.
- **RF-89.2**: `ABSENT` (`none`) se sigue aplicando siempre.
- **RF-89.3**: Se mantiene el resto del comportamiento de F48 para habitaciones de huésped.

## RF-90: La regresión no borra el estado del almacén
- **RF-90.1**: `run-tests.sh` (BLOCK 42, E2E PROTO2) **no** borra `presence_events` ni
  `iot_sessions` de una sala `ALMACEN_BEBIDAS`: guarda y restaura la fila `iot_sessions` y conserva
  el historial de eventos.
- **RF-90.2**: **No regresión**: la regresión completa termina con **0 failures** y un **BLOCK 52**
  nuevo.

---

# Fase 76: Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

**Motivo**: el sensor 24G reporta `presence` (no solo `move`) con el almacén vacío, y como F71/F75
la hacían siempre creíble, creaba visitas falsas (`entry_trigger=PRESENCE`) que a su vez
"justificaban" la presencia. Con la puerta abierta el sensor ve el pasillo por el hueco. Se ancla la
presencia al ciclo de puerta (F48 aplicado al almacén) y se impide que la propia presencia ancle la
estancia, **sin ningún sondeo periódico**.

## RF-91: Contexto de puerta para la presencia del almacén
- **RF-91.1**: En `ALMACEN_BEBIDAS`, un `PRESENT` (con `tuya_raw_val="presence"`) solo es creíble si
  hay contexto de ciclo de puerta: apertura/cierre reciente dentro de `presence_entry_window_seconds`
  (entrada en curso) **o** una visita ENTRADA con trigger `DOOR`/`QR` y sin apertura posterior
  (huésped dentro).
- **RF-91.2**: Con `door_state = OPEN`, la presencia **no** es creíble (el 24G puede ver el pasillo a
  través del hueco), evitando el fantasma mientras la puerta está abierta.
- **RF-91.3**: El flujo F48 de habitaciones de huésped no cambia.

## RF-92: La presencia no ancla la estancia
- **RF-92.1**: Para el contexto "huésped dentro" solo cuentan las visitas de almacén con
  `entry_trigger IN ('DOOR','QR')`; una visita creada solo por presencia (`PRESENCE`) **no** ancla la
  credibilidad (rompe la auto-justificación).
- **RF-92.2**: **No regresión**: la regresión completa termina con **0 failures**; el **BLOCK 52**
  se amplía con los marcadores F76.

## RF-93 (F77.1): Los clips del almacén se sirven de verdad
- **RF-93.1**: `GET /almacen-api/recordings/{id}/video|poster` resuelve la ruta relativa desde la raíz
  `api/` (no `api/src/`), de modo que un clip `SAVED` con fichero existente responde 200 (antes siempre 404).
- **RF-93.2**: Se mantiene el bloqueo de path traversal (nada fuera de `data/cameras/`).

## RF-94 (F77.5): Estado de puerta robusto
- **RF-94.1**: `door_age_seconds`/`presence_age_seconds` se calculan desde el último evento **aplicado**
  (`iot_sessions.last_door_event_at`/`last_presence_event_at`), no desde `MAX(received_at)`.
- **RF-94.2**: `GET /almacen-api/state` expone `door_stale` y `door_stale_seconds`; un `OPEN` viejo se
  pinta como `PUERTA SIN DATOS` en el croquis.
- **RF-94.3**: Con sensor de puerta mudo (`> DOOR_STALE_SECONDS`, default 300 s) la presencia **no** se
  veta (se recupera F71). Con sensor fresco y puerta `OPEN` se mantiene la supresión de fantasmas (F76).

## RF-95 (F77.2): Reproducción coherente con el tope de grabación
- **RF-95.1**: El inicio de la fase de salida se ancla a `exited_at` (un clip EXIT explícito manda), no al
  fin del clip INTERIOR; con clips más cortos que la estancia el monigote permanece DENTRO.

## RF-96 (F77.3): Directo estable
- **RF-96.1**: El fingerprint SSE excluye las edades de señal (diagnóstico) y el panel no recrea el DOM de
  cámaras si no cambia nada relevante, evitando reiniciar el MJPEG en cada push.

## RF-97 (F77.4): Sin poll periódico a Tuya
- **RF-97.1**: El watchdog de silencio considera el PONG del ping proactivo como señal de vida; un socket
  sano en reposo no se reconecta (antes cada 15 min → resync REST ~192 llamadas/día).
- **RF-97.2**: El resync puntual REST respeta y contabiliza el presupuesto compartido
  (`api/run/tuya-quota.json`, `TUYA_HOURLY_BUDGET`/`TUYA_DAILY_BUDGET`, `backoffUntil`).

## RF-98 (F77.6): Purga sin ffmpeg huérfanos
- **RF-98.1**: El recorder aborta los ffmpeg gestionados cuyo registro ya no existe en `camera_recordings`.

## RF-99 (F77.7): Estado de luz honesto
- **RF-99.1**: Sin push del SWITCH, `/state` expone `switch_state_inferred` (último comando); el croquis lo
  muestra como estimación (`LUZ ON?`) sin encender el foco.

## RF-100 (F77.8): Detalle de visita persistente
- **RF-100.1**: El refresco periódico de la lista no cierra el detalle de la visita seleccionada.

## RF-101 (F78): Prohibido el sondeo continuo de la API Tuya
- **RF-101.1**: El sistema NO debe mantener ningún proceso que sondee en bucle la API REST de Tuya
  (ni en `start-all.sh`, ni en systemd, ni en cron, ni en workers). El poller de presencia de
  F44/F46 (`presence-poller-manager.sh`, `tuya-presence-poller.js`) queda eliminado por completo.
- **RF-101.2**: El estado de presencia/puerta llega **solo** por push del Message Service (consumer
  `tuya-pulsar-consumer`) o por **sondas REST bajo demanda** (acción explícita del usuario) sujetas
  al presupuesto compartido `api/run/tuya-quota.json`.
- **RF-101.3**: `GET /dashboard-api/system-status` expone **5** workers (sin
  `presence-poller-manager`) y `HealthController` no comprueba ningún poller.
- **RF-101.4**: El runner (`api/bin/run-tests.sh`, BLOCK 35) y `start-all.sh` incluyen una guardia
  que falla/remedia si reaparecen los scripts, un proceso `tuya-presence-poller.js` o el unit
  legacy `cerraduras-presence-poller` habilitado.
- **RF-101.5**: Si un sensor no entrega por push, la solución documentada es ampliar la regla de
  mensajes de Tuya (`design.md` §13.9), nunca reintroducir un poller.

---

# Fase 79: Visitas fantasma del almacén (RF-102)

## RF-102 (F79): Visitas fantasma del almacén
- **RF-102.1**: El motor de grabación del almacén (`WarehouseRecordingService::onSignal`) **NO**
  crea ni modifica visitas ni grabaciones a partir de señales que no sean un ciclo real:
  - eventos con `provider=SIMULATED` (inyecciones `/sim/*` y panel de pruebas), y
  - eventos reenviados por el **resync REST** del consumer Pulsar al (re)conectar
    (`meta.source='resync'`).
  El estado IoT (`iot_sessions`) sí se sigue actualizando; solo se evita el efecto sobre
  `warehouse_visits`/`camera_recordings`/`warehouse_state`.
- **RF-102.2**: El resync del consumer marca los payloads reenviados con `_source='resync'`; el
  ingress Tuya lo propaga a `meta.source` y `IotSessionService` lo entrega al motor del almacén.
- **RF-102.3**: `GET /almacen-api/visits` **oculta por defecto** los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`), que no tienen vídeo (RF-70.5/71.4). Se pueden
  listar con `include_no_show=1` o filtrando `outcome=NO_SHOW`. Los `NO_SHOW` con `QR`
  (con evidencia exterior) se mantienen visibles.
- **RF-102.4**: El runner de tests (`api/bin/run-tests.sh`) **no contamina** la sala/dispositivo
  de producción:
  - BLOCK 17 usa un device **sintético** para el webhook (nunca `bf4c7e7d2cef28cea2nkwk`).
  - BLOCK 42 (F54) hace snapshot/restore de `warehouse_visits`, `camera_recordings` y
    `warehouse_state` de la sala del almacén y purga los clips generados; si la suite deja
    visitas nuevas, el runner falla.
- **RF-102.5**: Se purgan las visitas fantasma existentes (78/79/81) y sus clips, dejando solo
  las visitas reales.

---

# Fase 80: Presencia del almacén en tiempo real (RF-103)

**Motivo**: el croquis de `/almacen` no refleja la presencia al instante. El motor de grabación ya
acepta QR, puerta o **presencia** como disparadores de visita (RF-71), pero F75/F76 descartan el
`PRESENT` del 24G antes de llegar al motor (con la puerta abierta o sin ciclo de puerta previo) y el
croquis solo pinta el estado final. Requisito del panel: una visita puede empezar al escanear QR, al
abrir la puerta (pueden entrar sin escanear) **o directamente al detectar presencia**, y la puerta
puede quedar abierta a propósito (salir y volver). Se restaura la inmediatez de F71 y se representa el
monigote por fases, tomando como muestra el dashboard operativo (`/dashboard`, sin modificarlo).

## RF-103: Presencia del almacén en tiempo real
- **RF-103.1**: En `ALMACEN_BEBIDAS`, todo `PRESENT` del sensor `PRESENCE` (provider TUYA, valores
  crudos `presence` **o** `move`) es **creíble al instante**: no se aplica el filtro de contexto F48 ni
  el veto de puerta de F76. `ABSENT` (`none`) se aplica siempre (limpia el estado).
- **RF-103.2**: Un `PRESENT` sin ciclo de puerta inicia una visita de almacén
  (`entry_trigger=PRESENCE`, `outcome=ENTERED`) y arranca ambas cámaras
  (`WarehouseRecordingDecision`), también con la puerta abierta (RF-71.5).
- **RF-103.3**: `GET /almacen-api/state` expone **aditivamente** en `live.recent_presence` los últimos
  eventos de presencia **aplicados** (`sensor`, `value`, `occurred_at`); el SSE lo incluye en su
  fingerprint.
- **RF-103.4**: El croquis de `/almacen` refleja la presencia al instante y anima el monigote por
  fases en vivo (`near`, `qr`, `crossing`, `inside`, `outside`), usando `live` + `recent_presence` y
  reutilizando `Choreography.resolveDoorOpen`. La lógica de fases es pura y testeable.
- **RF-103.5**: La representación del dashboard operativo (`/dashboard`) **no se modifica**.
- **RF-103.6**: **No regresión / sin cuota**: no se introduce ningún sondeo periódico de Tuya (RF-101);
  la regresión completa termina con **0 failures** y un **BLOCK 53** nuevo.
- **RF-103.7**: Se **derogan** RF-91.2 (veto de presencia con puerta `OPEN`) y RF-92.1 (la presencia no
  ancla la estancia); RF-91.1/RF-91.3, RF-88 (refresco bajo demanda) y RF-101 quedan vigentes.

---

# Fase 81: Cierre de visita del almacén (RF-104)

**Motivo**: con la puerta abierta y el radar marcando presencia interior, al salir la visita y la
grabación no terminaban hasta que se cerraba la puerta. El operador puede salir y dejar la puerta
abierta a propósito; la salida debe finalizar la visita cuando el radar deja de detectar presencia,
y el cierre de puerta sin presencia debe iniciar la verificación de salida (`EXIT_PENDING`) sin
esperar. El cierre con presencia interior no debe cortar la grabación.

## RF-104: Cierre de visita del almacén
- **RF-104.1**: El **inicio** de visita del almacén funciona con **cualquiera de los 3 disparadores**:
  lectura de QR (`QR_OK`), apertura de puerta (`DOOR_OPEN`) o detección de presencia (`PRESENT`), con
  el comportamiento actual del motor (`QR_PENDING` para QR/puerta; `RECORDING_INSIDE` para presencia).
- **RF-104.2**: En `RECORDING_INSIDE`, la **ausencia del radar** (`ABSENT`) termina la fase interior
  **aunque la puerta siga abierta**: para la cámara interior (`STOP_INT`), marca la salida
  (`MARK_EXIT`) y fija el margen exterior (`SET_DEADLINE_M`) → `EXIT_PENDING`.
- **RF-104.3**: En `RECORDING_INSIDE`, el **cierre de puerta sin presencia interior**
  (`presence_state ≠ PRESENT`) inicia la verificación de salida exactamente igual que `ABSENT`
  (`STOP_INT`, `MARK_EXIT`, `SET_DEADLINE_M`) → `EXIT_PENDING`; el clip exterior continúa hasta agotar
  su margen `M`.
- **RF-104.4**: El **cierre de puerta con presencia interior** (`presence_state = PRESENT`) **no**
  termina la visita ni la grabación: es un no-op y la visita permanece en `RECORDING_INSIDE`.
- **RF-104.5**: El croquis sitúa al **monigote dentro de la habitación** en cuanto se detecta presencia
  (`presence_state=PRESENT`/`occupied`), con la puerta abierta o cerrada; la puerta abierta sin
  presencia se representa como `near`, no como "medio afuera". Deroga **parcialmente RF-103.4**: la
  fase `crossing` deja de usarse en vivo (se conserva solo en la reproducción de visitas, F68).
- **RF-104.6**: **Sin cuota Tuya**: el cierre de visita se decide con el estado de la sesión IoT ya
  mutada por push; no se introduce ningún sondeo periódico ni llamada bajo demanda (hereda RF-101).
- **RF-104.7**: **Alcance**: `QR_PENDING` no cambia (la ventana de llegada X sigue igual; un cierre
  sin presencia en `QR_PENDING` sigue esperando X). Solo cambia `RECORDING_INSIDE`.
- **RF-104.8**: **No regresión**: la regresión completa termina con **0 failures** y el runner
  incorpora los marcadores F81.

---

# Fase 82: Listado de visitas del almacén con presencia (RF-105)

**Motivo**: F80/RF-103 convirtió la detección de presencia en un disparador válido de visita del
almacén (`entry_trigger='PRESENCE'`, con inicio y fin reales según F81/RF-104), pero el listado de
`/almacen` seguía ocultándolas por defecto (F79/RF-102.3). El listado debe reflejar la realidad del
almacén y mostrar esas visitas sin parámetros. Se mantiene la ocultación de los intentos sin entrada.

## RF-105: Listado de visitas del almacén
- **RF-105.1**: `GET /almacen-api/visits` **muestra por defecto** las visitas con
  `entry_trigger='PRESENCE'` (creadas por detección de presencia), sin necesidad de parámetros.
- **RF-105.2**: se **mantiene** la ocultación por defecto de los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`), visibles con `include_no_show=1`.
- **RF-105.3**: **sin cambio de forma** del contrato (mismos endpoints, campos y tipos); solo cambia
  el conjunto devuelto por defecto.
- **RF-105.4**: **sin cuota Tuya** (RF-101 intacto) y **no regresión** (runner con 0 failures y
  marcadores F82).
- **Nota**: **revisa parcialmente RF-102.3**, que ocultaba por defecto las visitas disparadas solo por
  `PRESENCE`.

---

# Fase 83: Presencia fiel en el panel del almacén (RF-106)

**Motivo**: en `/almacen` el croquis mostraba `PRESENTE` mientras existía una visita enlazada, aunque
el radar ya hubiera reportado `ABSENT`. Evidencia (visita 94, 2026-10-05): `ABSENT` aplicado
14:14:16.247 con la puerta abierta; la visita registró salida 14:14:16.596 y paró la cámara INTERIOR
14:14:17.289; la puerta cerró 14:14:18.942; la cámara EXTERIOR paró 14:14:22.723 (margen). El backend
actuó bien; el defecto era la **representación del panel**: `warehouse.occupied` significaba "visita
activa", no "presencia real", y el croquis dejaba que `occupied`/`recent_presence` taparan un `ABSENT`
confirmado. Revisa parcialmente RF-103.4 y RF-104.5.

## RF-106: Presencia fiel en el panel del almacén
- **RF-106.1**: `ABSENT` manda sobre la visita histórica, sobre `occupied` y sobre cualquier evento
  `PRESENT` anterior. Con `presence_state=ABSENT` el croquis representa al monigote **fuera**, aunque
  exista una visita activa/enlazada o la puerta siga abierta.
- **RF-106.2**: Fidelidad al radar: `PRESENT` → dentro; `ABSENT` → fuera; `UNKNOWN` → chip
  **"SIN DATOS"** y nunca se afirma presencia. Con `UNKNOWN` **y** una visita activa confirmada sin
  salida se permite, como **fallback**, mostrar el muñeco dentro **atenuado** (indicador "SIN DATOS"),
  sin afirmar PRESENCIA. `UNKNOWN` no es del radar: es "sin datos" (nunca llegó evento o se limpió); no
  significa ausencia.
- **RF-106.3**: `ABSENT` cierra la visita, para la cámara INTERIOR al instante y programa la parada de
  la EXTERIOR tras el margen `M` (**10 s** en `ALMACEN_BEBIDAS`) para registrar cómo se va el individuo.
- **RF-106.4**: el cierre de puerta con presencia interior **no** termina la visita (se mantiene
  F81/RF-104.4).
- **RF-106.5**: `warehouse.occupied` pasa a significar **presencia real** (`PRESENT`→`true` /
  `ABSENT`→`false` / `UNKNOWN`→visita activa sin salida). Es un **cambio de semántica de contrato**; el
  único consumidor es el panel `/almacen`.
- **RF-106.6**: **sin cuota Tuya** (RF-101 intacto) y **no regresión**: la regresión completa termina
  con **0 failures** y marcadores F83 (**BLOCK 56**).
- **Nota**: revisa parcialmente **RF-103.4** (la fase ya no se recoloca a `inside` por un `PRESENT`
  anterior) y **RF-104.5** (el fallback `UNKNOWN`+visita activa se muestra atenuado, nunca como
  presencia afirmada).

---

# Fase 84: Antiruido del radar del almacén y reproducción fiel de la puerta (RF-107 / RF-108)

**Motivo**: la madrugada del 2026-10-06 el radar del almacén (24G V3, room 12) emitió 73 secuencias
`move`→`presence`→`none` con la sala vacía; F80 las acepta al instante (con o sin contexto) y cada
una creó una visita `entry_trigger=PRESENCE` y grabó clips (~1,1 GB). El dato crudo de un falso
positivo es **indistinguible** del de una entrada real (mismo DP `presence_state`), y F80 se mantiene
por requisito del operador (la presencia debe crear/grabar con o sin contexto, p. ej. volver a entrar
con la puerta abierta). La separación se hace con **evidencia del propio radar**: una persona en
movimiento reemite transiciones (`move`/`presence`) mientras que el fantasma es un parpadeo único
(1 `move` + 1 `presence`). Además, la reproducción de visitas pintaba la puerta de forma sintética
(`phase=enter/exit`) aunque el sensor MC400D no la hubiese abierto.

## RF-107: Antiruido del radar del almacén (visita provisional + evidencia)
- **RF-107.1**: F80 se mantiene intacto: en `ALMACEN_BEBIDAS` todo `PRESENT` del radar (provider TUYA,
  `presence` **o** `move`) es creíble al instante, con o sin contexto; crea la visita
  (`entry_trigger=PRESENCE`) y arranca ambas cámaras desde el primer segundo. Volver a detectar
  presencia (p. ej. tras dejar la puerta abierta) vuelve a crear visita y grabar.
- **RF-107.2**: Al terminar un episodio de una visita iniciada **solo por presencia**
  (`entry_trigger='PRESENCE'`), el motor clasifica el episodio como **real** si se cumple al menos una
  condición de evidencia:
  - `moves` (eventos `move` distintos) ≥ `warehouse_presence_min_moves` (def. **2**), **o**
  - eventos `PRESENT` distintos (move+presence, incluidos los auditados como `noop`) ≥
    `warehouse_presence_min_events` (def. **3**), **o**
  - duración del episodio ≥ `warehouse_presence_static_seconds` (def. **300 s**), **o**
  - un evento `PROXIMITY` aplicado dentro del episodio (evidencia adicional; **no** es un requisito
    de contexto ni un veto).
- **RF-107.3**: Si el episodio **no** tiene evidencia, la visita pasa a `outcome='NOISE'`, se solicita
  el descarte de sus clips (`discard_requested=1`, el recorder borra los ficheros) y queda **oculta
  por defecto** en `GET /almacen-api/visits` (visible con `include_noise=1` o `outcome=NOISE`). No
  genera basura visible ni conserva vídeo del falso positivo.
- **RF-107.4**: Con evidencia, el comportamiento es el actual: `outcome='ENTERED'`, clips
  conservados, `ABSENT`/`DOOR_CLOSE_ABSENT` → `EXIT_PENDING` con margen `M` (F81/F83).
- **RF-107.5**: Los umbrales son configurables por tipo de sala
  (`room_types.warehouse_presence_min_moves|min_events|static_seconds`, migración `0122`), con los
  valores por defecto anteriores. Ajustarlos no requiere desplegar.
- **RF-107.6**: **Sin tocar el detector** (ni `far_detection`, ni `sensitivity`, ni orientación) y
  **sin cuota Tuya**: la evidencia sale de `presence_events` (push ya persistido) y de la BD.
- **RF-107.7**: Las visitas `NOISE` se conservan como auditoría (no se borran filas); la consulta por
  id sigue disponible.
- **RF-107.8**: **No regresión**: la regresión completa termina con **0 failures**; los tests F80
  existentes permanecen válidos (la credibilidad del radar no cambia) y se añade **BLOCK 57**.

## RF-108: Reproducción fiel de la puerta en las visitas (RF-108)
- **RF-108.1**: `GET /almacen-api/visits/{id}` expone **aditivamente** `visit.door`
  (`{ state_at_start, events[] }`): `state_at_start` es el último valor aplicado de `PROXIMITY`
  anterior al inicio de la visita (`OPEN`/`CLOSED`/`null`) y `events` la lista de eventos
  `PROXIMITY` aplicados (`OPEN`/`CLOSED` + `occurred_at`) que caen en la ventana de la visita.
- **RF-108.2**: `visit-playback.js` deriva `doorOpen` de esos intervalos reales OPEN→CLOSED. **Nunca**
  inventa una apertura: sin eventos de puerta en la visita, la puerta se muestra cerrada. La fase y el
  movimiento del monigote no cambian.
- **RF-108.3**: Compatibilidad: si la respuesta no trae `door` (cliente antiguo), se conserva el
  comportamiento sintético previo como fallback.
- **RF-108.4**: Sin cuota Tuya y sin cambios en el motor ni en el resto de contratos.

---

# Fase 85: Modelo de detección del pack almacén, puerta fiel y re-entradas (RF-109…RF-114)

**Motivo**: el 2026-10-06 (13:34–13:43, sala 12) se detectaron dos fallos:

1. La secuencia *entrar → `ABSENT` → re-entrar a los ~6 s* se fusionó en **una** visita: el motor
   reabría la misma visita en `EXIT_PENDING + PRESENT` (`WarehouseRecordingDecision`), de modo que la
   re-entrada no quedó como visita propia.
2. El push `CLOSED` de la puerta (MC400D, edge-triggered) no llegó por Tuya. Sin el resync periódico
   (derogado en F74) y con la relectura F75 solo al abrir el panel con cooldown de 30 min,
   `iot_sessions.door_state` quedó `OPEN` y el croquis no marcó la puerta como cerrada.

Además, el operador fija el **modelo de detección del pack almacén**, que es **distinto** del
`/dashboard` de habitaciones de hotel y que se documenta aquí como contrato de comportamiento. El
`/dashboard` **no se modifica**.

## RF-109: Modelo de entrada/salida del pack almacén

- **RF-109.1**: En un pack `ALMACEN_BEBIDAS`, la **entrada** se detecta por el **primer** disparador
  de: `QR_OK`, `DOOR_OPEN` (sensor físico de puerta) o `PRESENCE`. Ese primero define
  `warehouse_visits.entry_trigger` (`QR`/`DOOR`/`PRESENCE`).
- **RF-109.2**: Dentro del **mismo ciclo**, un disparador posterior **no** crea otra visita ni cambia
  el `entry_trigger` (p. ej. QR + apertura + presencia = 1 visita con trigger `QR`). La deduplicación
  usa el estado de `warehouse_state.state`.
- **RF-109.3**: La **salida** se determina al **dejar de haber presencia** (`PRESENT`→`ABSENT`, o
  `DOOR_CLOSE_ABSENT` con ausencia). Se fija `exited_at`.
- **RF-109.4**: Una **re-entrada** tras una salida acreditada (`ABSENT`) crea **siempre una visita
  nueva**, aunque la puerta siga abierta y aunque el margen exterior `M` de la visita anterior no
  haya expirado. La visita anterior se cierra en su `exited_at`; su clip EXTERIOR puede terminar con
  el margen `M` (o al reanudar la grabación de la nueva visita).
- **RF-109.5**: Este modelo es exclusivo de packs `ALMACEN_BEBIDAS`; el flujo de habitaciones de hotel
  del `/dashboard` no cambia.

## RF-110: Fallbacks por disparador (casos de error de entrada)

- **RF-110.1**: `QR_OK` sin apertura de puerta y sin presencia dentro de `X`
  (`warehouse_confirm_seconds`): no hubo entrada. Se descartan **todas** las grabaciones de la
  tentativa (INTERIOR y EXTERIOR) y la visita queda `NO_SHOW` (oculta por defecto, RF-102.3). Revisa
  el comportamiento previo de `EXTERIOR_ONLY` (que conservaba el clip exterior).
- **RF-110.2**: `DOOR_OPEN` sin presencia dentro de `X`: no hubo entrada; se descartan ambas
  grabaciones y la visita queda `NO_SHOW`.
- **RF-110.3**: `QR_OK` + apertura de puerta pero sin presencia dentro de `X`: se trata como
  RF-110.1 (descartar todo).
- **RF-110.4**: `PRESENCE` sin `QR_OK` ni apertura: es una entrada válida
  (`entry_trigger='PRESENCE'`, RF-103). Aplica la evidencia de RF-112.
- **RF-110.5**: Un disparador ya usado en la tentativa no vuelve a disparar por sí solo (un segundo
  `DOOR_OPEN` en `QR_PENDING`/`RECORDING_INSIDE`/`EXIT_PENDING` no crea visita; la re-entrada la
  produce el `PRESENT` tras el `ABSENT`, RF-109.4).
- **RF-110.6**: El descarte usa el camino existente (`discard_requested=1`); el recorder borra los
  ficheros (F64/F73) y no se conserva vídeo de la tentativa.
- **RF-110.7**: Un fallo de sensor (push perdido) **no** se resuelve sondeando en bucle: aplica
  RF-111 (sonda acotada) y RF-101 (sin poller).

## RF-111: Estado de puerta fiel y recuperación acotada (sin poller)

- **RF-111.1**: Se mantiene el último estado de puerta conocido (RF-83) y el marcado `door_stale`
  (RF-94); un `OPEN` viejo se pinta `PUERTA SIN DATOS`.
- **RF-111.2**: `POST /almacen-api/sensors/refresh` permite **una** lectura REST del sensor de
  puerta **aunque el cooldown esté vigente** cuando `live.door_stale === true` **y** existe un evento
  `PROXIMITY` aplicado posterior a `devices.meta_json.status_probed_at` (transición sin resolver). En
  cualquier otro caso se mantiene el cooldown (`throttled`, sin gastar crédito).
- **RF-111.3**: El panel `/almacen` ejecuta esa lectura **una sola vez** al abrirse y cuando observa
  `door_stale` en el SSE; **nunca** por temporizador periódico (RF-88/RF-101 intactos). El botón
  "Actualizar estado" sigue forzando la lectura.
- **RF-111.4**: La apertura manual del panel (`POST /almacen-api/door/open`) emite al motor del
  almacén `EV_DOOR_OPEN` con fuente `panel` (no `SIMULATED`), para no depender solo del push del
  sensor. No altera la semántica del relé ni el resto de contratos.
- **RF-111.5**: Sin cuota extra: la sonda respeta y contabiliza el presupuesto compartido
  (`api/run/tuya-quota.json`); no se introduce ningún proceso de sondeo continuo.

## RF-112: Evidencia de re-entradas tras un ciclo real (revisa RF-107.2)

- **RF-112.1**: Una visita iniciada por `PRESENCE` que ocurre **inmediatamente después** de una
  visita real (`entry_trigger IN ('DOOR','QR')`, `outcome='ENTERED'`) **cerrada** en la misma sala
  dentro de la ventana `warehouse_reentry_context_seconds` (def. **300 s**) se considera **real**
  (no `NOISE`), aunque su episodio de radar tenga un solo `move`.
- **RF-112.2**: Los falsos positivos **sin** ciclo real reciente siguen clasificándose `NOISE`
  (RF-107.3); no se relaja el umbral global `min_moves`/`min_events`.
- **RF-112.3**: El umbral de contexto es configurable por tipo de sala
  (`room_types.warehouse_reentry_context_seconds`), sin desplegar.

## RF-113: Visibilidad y auditoría en el panel

- **RF-113.1**: El filtro de visitas de `/almacen` incluye la opción `NOISE` (falsos positivos) y un
  control para mostrar `NO_SHOW` y `NOISE`; por defecto se mantiene el comportamiento F79/F84
  (ocultos).
- **RF-113.2**: La UI no introduce rutas nuevas: usa `outcome=NOISE` / `include_noise=1` /
  `include_no_show=1` ya existentes.

## RF-114: No regresión

- **RF-114.1**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**.
- **RF-114.2**: Los tests del `/dashboard` de habitaciones permanecen verdes; este modelo no los toca.
- **RF-114.3**: Se añade un bloque nuevo al runner (**BLOCK 58**) con marcadores F85 y units
  (`WarehouseRecordingDecisionTest`, `WarehouseReentryTest`, `PresenceEvidenceTest`,
  `croquis-logic.test.js`).

---

# Fase 86: Puerta fiel ante reportes repetidos y re-entrada con contexto (RF-115)

**Motivo**: el 2026-10-06, con la puerta atascada en `OPEN` por un `CLOSED` perdido, una apertura
real (14:36:46) llegó como `PROXIMITY=OPEN` con el **mismo valor** y se descartó como `noop`: no
refrescó `last_open_at`/`last_door_event_at`, no reseteó `door_stale`, no empujó al panel (SSE) y no
avisó al motor (la visita salió `PRESENCE` en vez de `DOOR`). Además, la evidencia de re-entrada de
F85/RF-112 podía confirmar fantasmas del radar con la puerta cerrada.

## RF-115: Frescura de puerta y re-entrada con contexto

- **RF-115.1**: Un `PROXIMITY` real (provider TUYA, `meta.source != 'resync'`) con el **mismo valor**
  que el último aplicado y un **instante nuevo** se clasifica `refresh`: **no** cambia
  `door_state`, pero actualiza `last_door_event_at` y `last_open_at`/`last_close_at`.
- **RF-115.2**: El `refresh` de puerta dispara los **mismos efectos post-commit** que un APPLY de
  puerta: luz (F28) y motor del almacén (`EV_DOOR_OPEN`/`EV_DOOR_CLOSE`); un `OPEN` refrescado en
  `IDLE` crea visita `DOOR`.
- **RF-115.3**: El resync REST (`meta.source='resync'`) sigue en `noop` (mantiene F77.5). El sondeo
  bajo demanda `POST /almacen-api/sensors/refresh` **sí** refresca (acción explícita del usuario).
- **RF-115.4**: La confirmación de re-entrada (RF-112) exige además **contexto de puerta**
  (`iot_sessions.door_state='OPEN'`); un episodio de radar con la puerta cerrada no se confirma por
  el mero hecho de haber una visita real reciente.
- **RF-115.5**: `presence_events.discard_reason` admite el valor **aditivo** `refresh`
  (`VARCHAR(16)`, sin migración).
- **RF-115.6**: **No regresión**: la regresión completa termina con **0 failures**; **BLOCK 59**
  nuevo con marcadores F86. Sin cambios de UI (decisión del operador: el sensor manda).

---

# Fase 87: Veracidad de presencia y limpieza de grabaciones del almacén (RF-116…RF-121)

**Motivo** (2026-10-08): el panel `/almacen` muestra el monigote "dentro" con la sala vacía, las
visitas fantasma se confirman como reales y los clips NOISE no se borran. Evidencia en vivo:
`iot_sessions.presence_state=PRESENT` durante **9 min** con el almacén vacío (08:40:47→08:50:04) →
`warehouse_state=RECORDING_INSIDE` y visita 896 `ENTERED` con **557 s**; **410 grabaciones NOISE en
`SAVED` = 4,7 GB** (el tope F73 de 60 s las finaliza antes de que llegue el descarte); ~25–30 visitas
NOISE/hora; `warehouse-retention.php` no se ejecuta desde ningún timer/cron.

## RF-116: Frescura y credibilidad de la presencia del almacén

- **RF-116.1**: `GET /almacen-api/state` añade de forma **aditiva** `live.presence_stale` (bool),
  calculado desde `iot_sessions.last_presence_event_at` con umbral `PRESENCE_STALE_SECONDS`
  (configurable; por defecto **180 s**). `presence_age_seconds` se conserva como diagnóstico.
- **RF-116.2**: Cuando `presence_stale=true`, el panel **no afirma** presencia: el chip pasa a
  "SIN DATOS" y `warehouse.occupied=false`; el monigote no se pinta dentro. **La visita del motor
  no se cierra** por antigüedad de señal (decisión del operador: no cortar una estancia real
  silenciosa).
- **RF-116.3**: La frescura se difunde por SSE (entra en el fingerprint) sin campos que cambien
  cada segundo. Sin rutas nuevas y sin sondeo a Tuya.

## RF-117: Evidencia reforzada de las visitas disparadas por presencia

- **RF-117.1**: `PresenceEvidence::isConfirmed` confirma una visita iniciada **solo** por presencia
  únicamente si se cumple alguna de estas condiciones:
  - `moves >= min_moves` (eventos `move` distintos; defecto 2), **o**
  - hubo un evento de puerta `PROXIMITY` aplicado dentro del episodio, **o**
  - duración `>= static_seconds` (configurable; defecto **1800 s**).
- **RF-117.2**: Se **elimina** el criterio `events >= min_events` (contaba `presence` no-op y
  confirmaba parpadeos `m1 p2`). La columna `warehouse_presence_min_events` se conserva por
  compatibilidad, sin efecto en la decisión.
- **RF-117.3**: Migración `0124`: `warehouse_presence_static_seconds` pasa a `1800` (default y valor
  de `ALMACEN_BEBIDAS`), idempotente.
- **RF-117.4**: Se mantienen sin cambios el contexto de re-entrada F85 (`warehouse_reentry_context_seconds`)
  y el requisito de puerta abierta F86/RF-115.4.

## RF-118: Grabación fiel al ciclo de puerta

- **RF-118.1**: En `STATE_RECORDING_INSIDE`, un `EV_DOOR_OPEN` real (no-op actual) devuelve la acción
  `A_ENSURE_RECORDING`.
- **RF-118.2**: `WarehouseRecordingService` ejecuta `A_ENSURE_RECORDING`: si la visita no tiene
  ninguna grabación `PENDING`/`RECORDING`, arranca EXT+INT del episodio actual; si ya hay una
  activa, no hace nada. No se encadenan clips por tiempo (el tope F73 de 60 s se mantiene).
- **RF-118.3**: Una apertura real de puerta nunca deja la visita sin grabación por venir de un
  estado heredado de un fantasma de radar.

## RF-119: Descarte efectivo de clips (incluidos los finalizados por el tope)

- **RF-119.1**: `requestDiscard` marca `discard_requested=1, stop_requested=1` en **todas** las
  filas de la visita/posición con `status <> 'DISCARDED'` (incluye `SAVED`, `PENDING`, `RECORDING`,
  `FAILED`), no solo `PENDING`/`RECORDING`.
- **RF-119.2**: El recorder procesa las filas `SAVED`/`PENDING`/`FAILED` con `discard_requested=1`:
  borra el fichero y el póster (si los hay) y las pasa a `DISCARDED` con `stopped_at`.
- **RF-119.3**: Limpieza puntual de los clips NOISE históricos (`status='SAVED'` con visita
  `outcome='NOISE'`) mediante `warehouse-purge`/retención.

## RF-120: Retención automática del almacén

- **RF-120.1**: Nuevo par systemd `cerraduras-warehouse-retention.service` + `.timer` (diario) que
  ejecuta `bin/warehouse-retention.php`.
- **RF-120.2**: `start-all.sh` habilita/arranca el timer si el unit está instalado (sin duplicar);
  `stop-all.sh` lo detiene.
- **RF-120.3**: `system_settings.warehouse.retention_days` queda declarado (migración `0124`);
  `1` en pruebas, `0` desactiva el borrado.

## RF-121: Sin cuota Tuya / no regresión

- **RF-121.1**: Ningún cambio añade llamadas a la API REST de Tuya ni temporizadores de sondeo
  (F74/RF-87 y F78/RF-101 intactos).
- **RF-121.2**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**.
- **RF-121.3**: Se añade **BLOCK 60** al runner con marcadores F87 y se actualizan los units
  `PresenceEvidenceTest`, `WarehouseRecordingDecisionTest` y `croquis-logic.test.js`.
- **RF-121.4**: La UI del `/dashboard` de habitaciones no se toca.

---

# Fase 88: Presencia robusta del almacén por fusión de sensores (RF-122…RF-126)

**Motivo** (2026-10-08): el radar 24G emite con la sala vacía un ciclo `move` → `presence` → `none`
cada 1–3 min (`source=real`). F80 acepta el primer `PRESENT` al instante → visita + grabación; el
tope F73 corta a 60 s y F87 lo marca `NOISE`, pero **el ciclo se repite continuamente** (visitas
920–931 seguidas). El radar es la única señal y no es fiable. Se introduce un sistema de presencia
por **fusión de sensores**: la presencia se confirma con **evidencia física** (movimiento de cámara
o ciclo de puerta); el radar solo **mantiene** la ocupación.

## RF-122: Worker de movimiento de cámaras (nuevo, local, sin cuota Tuya)

- **RF-122.1**: `bin/camera-motion-worker.js` (Node) mantiene un `ffmpeg` por cámara habilitada del
  almacén, leyendo el **restream RTSP de go2rtc** (`rtsp://127.0.0.1:8554/<stream>`) para compartir
  la conexión con las cámaras, a baja resolución y en escala de grises.
- **RF-122.2**: Detecta movimiento por diferencia de frames (umbral de píxel + % mínimo de píxeles
  cambiados) con **histéresis** (K de N frames) y anti-rebote, y publica
  `POST /almacen-api/motion {device_id}` al iniciar un episodio de movimiento.
- **RF-122.3**: Se reconecta si `ffmpeg` muere; **nunca** registra la URL RTSP. Sin llamadas a Tuya.
  Gestionado por systemd (`cerraduras-camera-motion.service`, `Restart=always`) y por
  `start-all.sh`/`stop-all.sh`.
- **RF-122.4**: Parámetros por `.env`: `CAMERA_MOTION_FPS`, `CAMERA_MOTION_SCALE`,
  `CAMERA_MOTION_THRESHOLD`, `CAMERA_MOTION_MIN_PCT`, `CAMERA_MOTION_MIN_FRAMES`.

## RF-123: Fusión de presencia (cámara + puerta + radar)

- **RF-123.1**: Migración `0125`: `devices.last_motion_at DATETIME(3) NULL`.
- **RF-123.2**: `POST /almacen-api/motion` valida un dispositivo `CAMERA` del almacén y actualiza
  `last_motion_at`; `/almacen-api/cameras` y el bloque `live` lo exponen de forma **aditiva**.
- **RF-123.3**: Un `PRESENT` de radar (`provider=TUYA`) en una sala `ALMACEN_BEBIDAS` solo se
  **aplica** si hay evidencia física: movimiento de la cámara **INTERIOR** dentro de
  `FUSION_MOTION_WINDOW_SECONDS` (def. **20**) **o** un evento de puerta dentro de
  `FUSION_DOOR_WINDOW_SECONDS` (def. **90**). Si no, se audita con `discard_reason='uncorroborated'`
  y **no** se aplica: no se crea visita ni grabación.
- **RF-123.4**: `FUSION_INCLUDE_EXTERIOR` (def. `false`) permite que el movimiento de la cámara
  EXTERIOR también corrobore. Si la sala no tiene cámara INTERIOR, solo la puerta corrobora (modo
  degradado).
- **RF-123.5**: `ABSENT` (`none`) siempre se aplica. Los eventos de puerta siguen alimentando al
  motor de grabación como hasta ahora (F85/F86).
- **RF-123.6**: **Fail-safe**: si no hay `last_motion_at` (worker caído), el radar aislado se
  rechaza; un ciclo de puerta sigue confirmando (no se pierde una entrada real).

## RF-124: Panel y observabilidad

- **RF-124.1**: El croquis y `warehouse.occupied` reflejan la presencia fusionada; se mantiene
  `presence_stale` (F87). Se expone `live.motion_active` (aditivo).
- **RF-124.2**: `/almacen-api/cameras` incluye `last_motion_at` y `motion_active` por cámara.

## RF-125: Diagnóstico y hardware

- **RF-125.1**: `bin/presence-fusion-report.php` cruza `presence_events` con `last_motion_at` de un
  periodo (solo lectura, sin cuota) para cuantificar fantasmas y validar umbrales.
- **RF-125.2**: Documentar la revisión del **MC400D** (se atasca en `OPEN`; `door_stale`) y la
  **recalibración del 24G** (`far_detection`/`sensitivity`/orientación).

## RF-126: Sin cuota / no regresión

- **RF-126.1**: Ningún cambio añade llamadas a la API REST de Tuya ni temporizadores de sondeo
  (F74/RF-87 y F78/RF-101 intactos).
- **RF-126.2**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**;
  **BLOCK 61** nuevo con marcadores F88 y units (`SensorEventDecisionTest`, `IotSessionServiceTest`,
  `camera-motion-worker.test.js`).
- **RF-126.3**: La UI del `/dashboard` de habitaciones no se toca.

---

# Fase 89: Firmware productivo para la base nueva R35D-B (RF-127…RF-132)

**Motivo** (2026-10-19): la base definitiva ya está validada a nivel de hardware
(`r35d-basic-test.ino`), pero el firmware productivo sigue siendo el del prototipo
(GM65 por USB Host, relé GPIO16 activo-bajo, pulsador GPIO4). Se crea el sketch
definitivo partiendo del productivo y cambiando **solo** el hardware.

## RF-127: Base y continuidad productiva

- **RF-127.1**: El sketch nuevo se crea en
  `docs/esp32-qr-reader/scanner-relay-prod-r35d.ino` partiendo de
  `scanner-relay-prod-12v-robusto-lowpower.ino`; no es una reescritura desde cero.
- **RF-127.2**: Conserva WiFiManager/NVS, wipe de WiFi por build nuevo, credencial
  individual `device-cred`, TLS con CA embebida, NTP, `/api/v1/qr/validate`,
  health, heartbeat, command-queue (`check`), identify, announce de fábrica,
  watchdog de 60 s, mitigaciones de brownout, prioridad del QR y keep-alive.
- **RF-127.3**: No cambia ningún contrato HTTP ni endpoint existente.

## RF-128: Adaptación al hardware nuevo

- **RF-128.1**: Elimina el host USB y sus callbacks. No incluye ni inicializa la
  librería del host USB.
- **RF-128.2**: Lee el R35D-B por UART1 a **9600 8N1**, RX=GPIO18, TX=GPIO17,
  DIR=GPIO7 (LOW=lectura, HIGH=escritura), texto ASCII plano + CRLF. Inicializa
  `Serial1` en `setup()`, después de `initVariant()`, y amplía el buffer RX para
  un JWT de ~200 bytes.
- **RF-128.3**: La cerradura usa GPIO15 **activo-alto** y la secuencia validada
  del proveedor: 250 ms HIGH + 125×(1 ms ON / 1 ms OFF) + 30×(5 ms ON / 5 ms OFF)
  + LOW final. No reutiliza `relayOn`/`relayOff` ni el reposo tri-state.
- **RF-128.4**: La secuencia no bloquea `loop()`/TLS: corre en una tarea FreeRTOS
  dedicada, replica los tiempos y termina siempre en LOW.
- **RF-128.5**: LEDs externos rojo GPIO1 y verde GPIO2. Por defecto rojo ON,
  verde OFF; al abrir, verde ON y rojo OFF durante 3 s y después vuelve al estado
  cerrado. El LED verde integrado (GPIO15) no se usa como indicador.
- **RF-128.6**: El pulsador de identify y el reset de provisioning pasan a GPIO9
  (`INPUT_PULLUP`, LOW = pulsado). Mantenerlo al arrancar borra solo las
  credenciales WiFi y reabre el portal, como GPIO4 en el prototipo.
- **RF-128.7**: Los códigos de diagnóstico de arranque (1 normal, 2 cuelgue SW,
  3 brownout) usan el LED rojo externo y vuelven a rojo fijo; no usan el verde.

## RF-129: Lectura QR, autoridad de la API y antirrebote

- **RF-129.1**: El pre-filtro del R35D-B descarta vacío, no imprimible y longitud
  mínima, pero **no** exige dos puntos ni un formato JWT concreto. El texto puede
  ser un JWT de ~200 bytes.
- **RF-129.2**: No se hardcodea ningún token de prueba. Todo texto válido se envía
  a `/api/v1/qr/validate` y la cerradura solo se acciona con **HTTP 200**.
- **RF-129.3**: Se mantiene un cooldown/debounce de 2 s para el mismo token.
- **RF-129.4**: Las lecturas descartadas se reportan de forma diferida a
  `/api/v1/devices/qr-rejected` con `len`/`dots`/hex y `fw="r35d-prod"`.

## RF-130: Operación segura y no regresión

- **RF-130.1**: La red no se usa con la cerradura activa: heartbeat periódico,
  SCANNER, announce e identify se difieren mientras `relayPulsing`.
- **RF-130.2**: El firmware no introduce polling ni llamadas a la API REST de
  Tuya (F74/RF-87 y F78/RF-101 intactos).
- **RF-130.3**: El sketch del prototipo no se modifica ni se flashea en la base
  nueva; el sketch nuevo no se flashea en la base antigua.

## RF-131: Verificación

- **RF-131.1**: Compila para `esp32:esp32:esp32s3usbotg` sin errores.
- **RF-131.2**: Unit estático `R35dProductionSketchTest.php` que verifica pines,
  protocolo, secuencia, LEDs, botón, endpoints, ausencia de USB Host, ausencia
  del token local y ausencia de polling Tuya.
- **RF-131.3**: Regresión completa `bash api/bin/run-tests.sh` con 0 failures.
- **RF-131.4**: Validación física en la placa nueva: QR válido abre, QR inválido
  no abre, LEDs correctos, identify GPIO9, heartbeat/command-queue, WiFi/TLS.


# Fase 93: Calibración, filtrado y veracidad de sensores (puerta y presencia)

**Motivo**: el sistema ya recibe puerta y presencia por push (Tuya/Zigbee) y tiene un
filtro radar (`RadarPresenceDecision`), pero faltaba un procedimiento medible de
calibración y varios bordes podían producir efectos falsos: una **ausencia candidata
cerraba la presencia** (`apply=true` sin evidencia suficiente), el **contacto cacheado**
podía refrescar la puerta Zigbee, la decisión radar no estaba serializada con la sesión,
el histórico usaba un `LIMIT` fijo y el calibrador solo atendía Tuya. Esta fase cierra
esos bordes y añade la instrumentación necesaria para calibrar con datos reales.

## RF-154: Presencia con evidencia temporal e histéresis

- **RF-154.1**: El modo radar se resuelve por sala. En el almacén se hereda
  `room_types.presence_mode`; en una sala normal solo se activa con
  `rooms.presence_mode_override` explícito. Sin override, el flujo de estancia/F48 no
  cambia.
- **RF-154.2**: Ni un `PRESENT` ni un `ABSENT` **candidato** alteran la ocupación
  efectiva: se auditan con `discard_reason` (`candidate`/`uncorroborated`/
  `candidate_absent`) y no crean visitas, grabaciones, luces ni salidas. Solo una
  decisión confirmada se aplica.
- **RF-154.3**: La decisión radar se calcula dentro de la transacción y con la sesión
  bloqueada. El histórico se acota por **tiempo** (todas las ventanas configuradas,
  con margen), nunca por un número arbitrario de filas.
- **RF-154.4**: La frescura (`stale`) sigue siendo una marca de comunicación: un sensor
  mudo no equivale a ausencia ni cierra la ocupación.
- **RF-154.5**: Se mantiene la prohibición de pollers y de llamadas periódicas a Tuya.

## RF-155: Puerta fiel por transporte

- **RF-155.1**: La puerta mostrada y aplicada sigue al contacto físico; el comando del
  relé no la abre.
- **RF-155.2**: En Zigbee, solo un evento cuyo `meta.entity = contact` es un reporte
  real de la puerta. Los campos `contact` cacheados que viajan en payloads de presencia,
  batería o iluminancia **no** refrescan la frescura ni crean transiciones.
- **RF-155.3**: Un reporte real de puerta con el mismo valor y un instante nuevo
  refresca la frescura sin cambiar el estado (F86/RF-115), también en Zigbee.
- **RF-155.4**: El arranque (`bootstrap`) siembra estado sin tratarse como transición.

## RF-156: Calibración del radar Zigbee sin cuota

- **RF-156.1**: `GET /dashboard-api/presence-calibrate/status?room_id=N` atiende ambos
  transportes. Para Zigbee devuelve `transport: ZIGBEE2MQTT`, `dp_caps`, los valores
  reales recibidos por push y `settings_age_seconds`.
- **RF-156.2**: Zigbee2MQTT publica la configuración del radar en cada reporte de
  presencia; el mapper guarda un snapshot acotado (`meta.settings`) con
  `radar_sensitivity`, `minimum_range`, `maximum_range`, `detection_delay`,
  `fading_time`, `target_distance` e `illuminance`. No se guarda el payload completo.
- **RF-156.3**: `POST /dashboard-api/presence-calibrate/set` publica en `<topic>/set`
  (QoS 1) solo parámetros del radar. Un PUBACK no basta: `applied=true` exige un evento
  **nuevo** cuyo snapshot coincida con lo pedido. Sin confirmación no se guarda.
- **RF-156.4**: La calibración Zigbee no admite `/get` ni sonda REST: no consume cuota
  Tuya ni crea procesos de fondo.
- **RF-156.5**: El panel adapta el modal al transporte y muestra ajustes avanzados solo
  para Zigbee; el guardado conserva un snapshot por dispositivo.

## RF-157: Representación honesta en ambos paneles

- **RF-157.1**: `GET /api/v1/rooms/{id}/live` expone aditivamente `presence_decision`
  (última decisión radar auditada). `/dashboard` distingue `PRESENT?`/`PRESENT` y
  `ABSENT?`/`ABSENT`, con el motivo en el `title`.
- **RF-157.2**: `/almacen` mantiene su croquis; una ausencia candidata muestra
  “AUSENCIA NO CONFIRMADA” y no pinta a la persona fuera mientras la ocupación siga
  vigente.
- **RF-157.3**: Ningún panel presenta una señal atrasada o un candidato como un hecho.

## RF-158: Captura reproducible y criterios de aceptación

- **RF-158.1**: `bin/sensor-capture.php --room=N` registra en JSONL los eventos ya
  persistidos (señal, `applied`, `discard_reason`, decisión radar y `settings`) junto
  con marcas físicas (`--mark=ETIQUETA`). Solo lee la BD local; no sondea Tuya.
- **RF-158.2**: `--analyze=archivo` recalcula la decisión sobre la captura sin efectos y
  resume confirmaciones, candidatos y transiciones.
- **RF-158.3**: La aceptación exige: 10 transiciones normales de puerta correctas,
  ninguna entrada real perdida, ningún efecto falso en sala vacía durante la ventana
  acordada, coherencia panel-servidor y regresión con 0 fallos.
- **RF-158.4**: Los valores finales de calibración y de ventanas se eligen con las
  medidas; el repositorio aporta el procedimiento y la configuración inicial.


# Fase 94: Asistente de verificación física de sensores

**Motivo**: las comprobaciones físicas de F93 necesitaban una herramienta que guiara al
operador paso a paso, validara cada acción en el momento y dejara un registro analizable,
sin depender de una sesión de asistencia y sin procesos de fondo.

## RF-159: Asistente guiado con validación en servidor

- **RF-159.1**: `GET /sensores` sirve una página sin frameworks con pasos ordenados por
  bloques (puerta, radar, calibración, paneles y cierre).
- **RF-159.2**: Cada paso declara acción, resultado esperado y una regla del catálogo
  `assets/sensor-tests.json`; la validación se ejecuta **en el servidor** y no confía en
  reglas enviadas por el cliente.
- **RF-159.3**: Al pulsar `Hecho, validar` se evalúa la ventana desde el inicio del paso y
  se devuelve PASS/FAIL/SKIP con motivo y detalles; el operador puede forzar FAIL o SKIP.
- **RF-159.4**: Los pasos largos (sala vacía, persona inmóvil) indican una duración mínima;
  si no se cumple, el resultado es SKIP con el tiempo medido, no FAIL.
- **RF-159.5**: La UI muestra en vivo el estado de puerta/presencia y los últimos eventos
  (aplicado/descartado y motivo). El refresco es una lectura local a la BD y solo ocurre
  con la pestaña visible.

## RF-160: Corridas persistentes y análisis

- **RF-160.1**: Cada corrida se guarda en `api/run/sensores/<run_id>.json` (estado,
  pasos, evidencias y resumen) y `<run_id>.jsonl` (log append-only de inicio de paso,
  validaciones y ventana de eventos).
- **RF-160.2**: Se pueden listar, abrir, exportar (JSON/Markdown) y finalizar corridas.
  El informe incluye PASS/FAIL/SKIP por paso, motivos, efectos observados y la
  configuración inicial del radar.
- **RF-160.3**: El asistente incluye la calibración del radar Zigbee (mismos endpoints de
  F93) y registra los valores iniciales para poder verificar su restauración.
- **RF-160.4**: Sin pollers ni llamadas a Tuya: solo BD local y MQTT cuando el paso lo
  requiere.


## RF-161: Frescura por último reporte del sensor

- **RF-161.1**: `presence_stale` se calcula desde el último **reporte** de presencia
  (aplicado o descartado), no desde la última transición aplicada. Un radar que repite
  `PRESENT` mantiene la señal fresca aunque no cambie el estado.
- **RF-161.2**: Un evento `stale` (atrasado) no refresca la frescura ni retrocede las
  marcas de orden.
- **RF-161.3**: El estado (`presence_state`) solo cambia con decisiones aplicadas; la
  frescura no altera la ocupación, solo su validez.


# Fase 95: Flujo universal de verificación Zigbee

**Alcance**: los tres dispositivos Zigbee definitivos de `almacenZigbee`:
puerta SONOFF SNZB-04P, radar Tuya ZY-M100-S_2 y luz SONOFF ZBMINIL2.
Sin Tuya cloud, sin cuota y sin pollers. Un único flujo, sin modo experto.

## RF-162: Polaridad automática por dispositivo

- **RF-162.1**: el contacto puede montarse invertido. La app lo detecta con la
  puerta cerrada y lo corrige **solo en ese dispositivo** mediante
  `devices.meta_json.door_polarity` (`normal`|`inverted`).
- **RF-162.2**: la inversión se aplica en el ingress Zigbee antes del dominio, de
  modo que paneles, ventanas y reglas de salida ven la semántica canónica.
- **RF-162.3**: la corrección exige un evento `contact` fresco (≤90 s) y la
  confirmación humana de que la puerta está cerrada; se audita y se puede deshacer.
- **RF-162.4**: al corregir la polaridad se actualiza el estado de sesión a
  `CLOSED` para que el primer ciclo posterior se aplique correctamente.
- **RF-162.5**: la tarjeta de puerta valida 3 ciclos (normal, lento y rápido) con
  secuencia exacta y final cerrado; tolera un ciclo extra, no flapping.

## RF-163: Preflight y dispositivos

- **RF-163.1**: antes de empezar se detectan los 3 dispositivos, transporte,
  última señal, batería, LQI y configuración del radar.
- **RF-163.2**: la tira de dispositivos muestra verde si están reconocidos y con
  señal reciente, rojo si no hay acceso/estado, ámbar si no hay datos.
- **RF-163.3**: puerta y radar son obligatorios; la luz es opcional
  (`NO INSTALADO`) y no bloquea el veredicto.
- **RF-163.4**: la salud distingue dispositivos periódicos y de evento. El radar
  (Router) sin push reciente es `SIN DATOS`; la puerta (SNZB-04P) y la luz
  (ZBMINIL2), que solo emiten al cambiar, muestran `RECONOCIDO` con “sin actividad
  hace X” en verde, nunca `SIN DATOS` ni rojo por silencio.

## RF-164: Ventanas e intentos

- **RF-164.1**: la ventana de un paso empieza al pulsar `Empezar prueba`
  (`attempt/start`), nunca al abrir la tarjeta.
- **RF-164.2**: solo puede haber un intento activo por sala; una segunda petición
  devuelve `409`.
- **RF-164.3**: los intentos son inmutables; repetir un paso crea uno nuevo y el
  anterior queda auditado.
- **RF-164.4**: `stale`/sin señal se trata como `UNVERIFIED`, nunca PASS.
- **RF-164.5**: `SKIP` no cuenta como PASS.

## RF-165: Radar dentro

- **RF-165.1**: detecta presencia **real** (incluye descartes por `no_context`),
  no solo la decisión de dominio.
- **RF-165.2**: exige 30 s de presencia continua; si no detecta en 20 s, la app
  puede subir sensibilidad (+2) y luego alcance (+0,75 m), con confirmación por
  push y máximo 2 escalados.
- **RF-165.3**: si el sensor está stale, el resultado es `UNVERIFIED`.

## RF-166: Radar fuera

- **RF-166.1**: exige 50–60 s de ventana, sin `PRESENT` real tras un margen de
  fading de 20 s, y ausencia final confirmada.
- **RF-166.2**: si detecta de más, baja alcance (−0,75 m) o sensibilidad (−1),
  máximo 2 ajustes, y repite.
- **RF-166.3**: no debe crear visitas, grabaciones ni estancias (`effects_delta`).

## RF-167: Luz y veredicto

- **RF-167.1**: la app envía ON/OFF al gateway Zigbee y espera el estado reportado
  ≤10 s; el técnico confirma físicamente encendido y apagado.
- **RF-167.2**: discrepancia entre telemetría y confirmación humana → FAIL.
- **RF-167.3**: veredicto por dispositivo y global: `CORRECT`, `WITH_RESERVES`,
  `REVIEW`, `INCOMPLETE`, `NOT_EVALUABLE`. Un `FAIL` instalado bloquea el verde.
- **RF-167.4**: el veredicto se da al terminar; el “reposo” de 30 min se comprueba
  después, al reabrir la sala o pulsar `Comprobar reposo`, sin proceso de fondo.

## RF-168: Fichas NFC

- **RF-168.1**: cada ficha tiene un número único y un código único; el código se
  guarda protegido (hash) y solo se muestran los últimos 4 caracteres.
- **RF-168.2**: una ficha puede estar `AVAILABLE`, `ASSIGNED` o `DISABLED`.
- **RF-168.3**: una ficha asignada no puede asignarse a otra llave vigente; al
  revocar la llave vuelve a estar disponible.
- **RF-168.4**: la integración con lectores NFC no forma parte de esta fase.

## RF-169: Roles operativos

- **RF-169.1**: se añaden los roles Encargado, Camarero y Dirección; Limpieza ya
  existía. Los roles determinan los permisos por tipo de sala.
- **RF-169.2**: el trabajador conserva un único rol. Los permisos de una llave
  individual se copian del rol al crearla y luego pueden personalizarse.

## RF-170: Llaves

- **RF-170.1**: una llave tiene etiqueta, titular (`WORKER` o `ROLE`), tipo
  (`QR` o `NFC`), fin de validez y permisos por tipo de sala o “todos”.
- **RF-170.2**: la llave de trabajador identifica al trabajador y abre sesión.
- **RF-170.3**: la llave de rol es compartida y anónima: no identifica a una
  persona ni crea sesión individual.
- **RF-170.4**: una llave caducada o revocada no ordena abrir la cerradura.
- **RF-170.5**: el QR se genera una vez, puede regenerarse y se descarga como
  imagen PNG desde el panel.
- **RF-170.6**: una llave NFC exige una ficha disponible en el momento de crearse.

## RF-171: Validación desde cualquier lector QR

- **RF-171.1**: `/api/v1/qr/validate`, `/api/v1/workers/qr/validate` y
  `/api/v1/keys/validate` aceptan QR de llave.
- **RF-171.2**: el permiso se evalúa contra el tipo de sala del lector/sala
  indicada; “todos los tipos” incluye tipos creados después.
- **RF-171.3**: toda decisión, concedida o denegada, queda auditada con llave,
  sala, lector, resultado y motivo.

## RF-172: Historial

- **RF-172.1**: se consulta por trabajador, por llave y globalmente, con filtros
  por fecha, sala y resultado.
- **RF-172.2**: las llaves de rol muestran “compartida” y nunca un trabajador
  inventado.

## RF-173: Verificación física del lector RFID del R35D-B

- **RF-173.1**: el diagnóstico debe leer el R35D-B por UART1 9600 8N1
  (RX=18, TX=17, DIR=7 en LOW), sin WiFi, sin API, sin NVS y con GPIO15 en LOW.
- **RF-173.2**: debe volcar cada trama cruda (longitud, terminador, HEX y ASCII)
  y emitir una señal `ALIVE` periódica para distinguir silencio de un monitor
  desconectado.
- **RF-173.3**: antes de flashear el diagnóstico se debe respaldar la flash
  completa; la restauración preferente es escribir ese mismo respaldo.
- **RF-173.4**: la prueba se considera correcta si un QR de control produce una
  trama y el mismo llavero produce el mismo identificador en lecturas repetidas.
- **RF-173.5**: el diagnóstico no introduce polling ni consumo de cuota Tuya.

---

## RF-174: Dos variantes de ESP (cerradura e imán)

- **RF-174.1**: los ESP siguen siendo `kind=RPI`; `subtype` declara el actuador:
  `CERRADURA` (ESP-cerradura) o `IMAN` (ESP-imán).
- **RF-174.2**: un alta o reclamación sin subtipo se interpreta como
  `CERRADURA` para no romper clientes existentes. Los RPI históricos se
  migran a `CERRADURA`.
- **RF-174.3**: el panel permite elegir la variante al crear o reclamar un
  ESP y no permite cambiarla después desde la edición ordinaria.
- **RF-174.4**: el subtipo no cambia el hardware: solo identifica qué sketch
  debe cargarse. La variante declarada por el firmware se registra aparte.

## RF-175: Telemetría de variante y versión del firmware

- **RF-175.1**: el heartbeat del ESP envía `firmware_variant` y
  `firmware_version`; se persisten sin alterar el subtipo configurado.
- **RF-175.2**: si la variante del sketch no coincide con el subtipo del
  panel, el heartbeat responde `variant_mismatch=true` y el desajuste queda
  visible en la respuesta/log del dispositivo.

## RF-176: Canal push de puerta Zigbee para ESP-imán

- **RF-176.1**: el ESP-imán conoce el estado de puerta por el sensor
  `PROXIMITY` con `transport=ZIGBEE2MQTT` de su mismo pack. No se consulta
  Tuya ni se hace `/get` al sensor.
- **RF-176.2**: el canal es `GET /dashboard-api/door-events`, autenticado con
  la credencial individual del ESP; solo puede escuchar la puerta de su pack.
- **RF-176.3**: el snapshot incluye `door_state`, `last_event_id` y
  `contiguous`. `contiguous=true` solo si no se ha perdido ningún evento
  aplicado desde el `since_id` presentado por el ESP.
- **RF-176.4**: si el hueco no es demostrable, el firmware no rearma el imán
  con el estado cacheado: exige una transición nueva del contacto.
- **RF-176.5**: los eventos de puerta se entregan ordenados por id, sin
  replay de eventos antiguos y sin interpretar batería/availability como
  transición.
- **RF-176.6**: sin sondeo periódico a Tuya; el canal usa push MQTT ya
  persistido y una conexión SSE de vida acotada.

## RF-177: Control seguro del imán

- **RF-177.1**: en reposo y con la puerta cerrada, la salida se mantiene con
  alimentación de mantenimiento configurable (ensayo F97.2b: 10 ms ON / 5 ms OFF; continuo y 950/50 conservados para revertir) para no
  sobrecalentar la fuente.
- **RF-177.2**: un QR autorizado corta la corriente de inmediato y espera
  hasta 4 s la apertura física.
- **RF-177.3**: si la puerta no se abre en la ventana, se rearma solo si el
  estado sigue siendo cerrado y el canal es fiable.
- **RF-177.4**: si la puerta se abre, el imán queda sin corriente de forma
  indefinida; ningún temporizador lo rearma.
- **RF-177.5**: al confirmarse el cierre estable (300 ms) se rearma; una
  reapertura durante la confirmación cancela el rearme.
- **RF-177.6**: un arranque o una pérdida de canal se resuelven en OFF hasta
  disponer de snapshot contiguo o de una transición nueva.
- **RF-177.7**: el diagnóstico de dispositivos y el comando `check` nunca
  pulsan el imán. Un único controlador escribe GPIO15.
# Requirements — Cerraduras Hotel

> **Última revisión de F92**: 2026-10-27 · **Estado**: aprobada; implementación en curso.
> **Última revisión de F91**: 2026-10-27 · **Estado**: especificación aprobada para integrar los
> tres dispositivos Zigbee en un pack y una sala de almacén aislados. Implementación pendiente.
> **Última revisión de F90**: 2026-10-26 · **Estado**: tres dispositivos emparejados en banco;
> caracterización funcional e integración pendientes. **Cadencia**: antes de cada paso de
> migración.

---

# Fase 92: Estado de conectividad por transporte (Zigbee y cámaras)

## Contexto

El panel `/dashboard` mostraba `sin verificar` los tres dispositivos Zigbee y las dos cámaras del
pack `PACK_ZIGBEE` aunque estaban encendidos. La liveness se decidía por `kind` (los Zigbee caían
en la rama Tuya cloud) y las cámaras no tenían sonda. Además, `ping-all-devices` podía sondear
Tuya con los IEEE Zigbee y con los `external_id` de cámara, gastando cuota y falseando el estado.

## RF-152: Liveness determinada por el transporte declarado

- **RF-152.1**: Si `devices.transport` está declarado, la liveness se decide por ese valor; no se
  infiere Tuya desde `kind`, `external_id`, etiqueta ni pack.
- **RF-152.2**: `ZIGBEE2MQTT`, `LOCAL` y `SIMULATED` nunca realizan llamadas a la API REST de Tuya.
- **RF-152.3**: Las filas con `transport=NULL` conservan el comportamiento legacy por `kind` para
  no romper salas existentes; la API sigue presentándolas como `UNKNOWN`.
- **RF-152.4**: `tuya_cloud` solo es `true` para `transport=TUYA` o para filas legacy NULL con
  `kind` Tuya (`PRESENCE`, `PROXIMITY`, `SWITCH`).
- **RF-152.5**: `probeTuyaOnlineOnce()` y las rutas de diagnóstico (`tuya-quota`, reset/apply-pack,
  calibración de presencia) rechazan dispositivos con transporte distinto de Tuya o legacy NULL.

## RF-153: Liveness Zigbee por push y availability

- **RF-153.1**: Zigbee `operational` se muestra `online`; `degraded` (presencia sin reportes)
  se muestra `unknown` con motivo `stale`; `waiting_signal`, `pending_mapping`, `attention` y
  `draft` se muestran `unknown` con su motivo.
- **RF-153.2**: Los dispositivos Zigbee edge-triggered (`PROXIMITY`, `SWITCH`) no se degradan por
  antigüedad de `last_seen_at`; una puerta o luz silenciosa puede seguir operativa.
- **RF-153.3**: Si llega `<topic>/availability` (`online|offline`), se persiste como verificación
  de conectividad en `devices.online_state` + `devices.online_probed_at` y prevalece sobre la
  inferencia por integración mientras esté fresca.
- **RF-153.4**: La availability nunca modifica `door_state`, `presence_state`, visitas ni genera
  `ABSENT`; es solo conectividad.

## RF-154: Sonda de cámaras bajo demanda

- **RF-154.1**: `CAMERA` se clasifica por categoría propia y no usa `last_seen_at`.
- **RF-154.2**: La sonda valida alcance del stream RTSP (ffprobe con timeout acotado; fallback TCP
  al puerto) y persiste `online_state`/`online_probed_at`.
- **RF-154.3**: La sonda se ejecuta solo al cargar el panel o pulsar «Comprobar dispositivos»,
  nunca en el poll periódico.
- **RF-154.4**: Sin sonda fresca el estado es `unknown`; una cámara deshabilitada o sin
  `rtsp_url` se reporta `unknown` con motivo y no se sondea.
- **RF-154.5**: Las credenciales RTSP nunca se escriben en logs ni en la respuesta HTTP.

## RF-155: Contrato del panel de dispositivos

- **RF-155.1**: `GET /dashboard-api/device-status` mantiene la forma y añade
  `liveness_source` y `liveness_reason` por dispositivo.
- **RF-155.2**: `POST /dashboard-api/ping-all-devices` acepta `verify_cameras` (default `false`).
- **RF-155.3**: Zigbee devuelve `checked_via="ZIGBEE"` sin sonda Tuya; cámara devuelve
  `checked_via="CAMERA"`; cámara nunca se reporta como `HEARTBEAT`.
- **RF-155.4**: Los contadores `online/offline/unknown` del pack siguen sumando `total`.

## RF-156: Presentación en `/dashboard`

- **RF-156.1**: Zigbee se etiqueta «vía Zigbee2MQTT»; cámara «vía sonda»; nunca Zigbee «vía Tuya».
- **RF-156.2**: Los estados `unknown` muestran el motivo (`sin señal reciente`, `sin verificar`,
  `esperando primera señal`, etc.) en lugar de un texto genérico.
- **RF-156.3**: `autoPingDevicesIfRoomHasPack()` y «Comprobar dispositivos» solicitan
  `verify_tuya` y `verify_cameras` solo para los transportes que correspondan.

## RF-157: Verificación

- **RF-157.1**: Unit de la política de liveness (Zigbee, cámara, legacy, `tuya_cloud`) y del
  parseo RTSP.
- **RF-157.2**: Bloque de runner F92 que comprueba sala 14, ausencia de sonda Tuya para Zigbee,
  rama de cámara y coherencia de contadores.
- **RF-157.3**: Regresión completa `bash api/bin/run-tests.sh` con 0 failures.
- **RF-157.4**: Verificación manual en `/dashboard`: pack `Pack Zigbee` en verde con los 9
  dispositivos cuando las cámaras respondan.

---

# Fase 91: Integración Zigbee aislada en `almacenZigbee`

## Contexto y decisiones aprobadas

Los tres dispositivos validados en el banco se integrarán en una topología nueva y aislada, sin
modificar el almacén de bebidas existente ni reactivar ningún poller o lectura periódica de Tuya.
La fuente de señal es exclusivamente MQTT push local (Zigbee2MQTT → Mosquitto).

Decisiones del operador que esta fase debe cumplir:

- Pack nuevo `Pack Zigbee` (`PACK_ZIGBEE`) y sala nueva `almacenZigbee` de tipo
  `ALMACEN_BEBIDAS`, independientes del almacén actual.
- El relé será **luz operativa**, controlable por la coreografía y manualmente desde el panel.
- Se intentará un algoritmo de presencia basado solo en el radar; el algoritmo de fusión con
  cámara **no se elimina** y queda seleccionable como salvaguarda.
- Los nombres MQTT `*-oficina` no se usarán en producción; se sustituyen por nombres definitivos.
- Objetivo de aceptación: **cero efectos falsos** (visitas, grabaciones, aperturas o luces
  provocadas por presencia no confirmada). No se promete que el radar físico nunca emita una
  señal errónea; se exige que el sistema no actúe sobre ella.
- La detección no puede depender de que la sala esté vacía un tiempo mínimo ni de que exista una
  ventana sin ocupación: debe soportar ocupación continua de 24 h o más.
- Ninguna decisión de esta fase puede introducir polling Tuya. F74/RF-87 y F78/RF-101 siguen
  vigentes sin excepción.

### Identidad de la provisión

| Elemento | Valor obligatorio |
|---|---|
| Tipo de sala | `ALMACEN_BEBIDAS` existente (no se crea otro tipo) |
| Código de sala | `almacenZigbee` |
| Nombre del pack | `Pack Zigbee` |
| Código del pack | `PACK_ZIGBEE` |
| Puerta | `PROXIMITY`, IEEE `0xc09b9efffef431fb`, etiqueta `Zigbee · Puerta · almacenZigbee` |
| Presencia | `PRESENCE`, IEEE `0xa4c138b2a3c49dbe`, etiqueta `Zigbee · Presencia · almacenZigbee` |
| Luz | `SWITCH`, IEEE `0xf044d3fffecd9e8e`, etiqueta `Zigbee · Luz · almacenZigbee` |
| Nombres MQTT | `almacen-zb-puerta`, `almacen-zb-presencia`, `almacen-zb-luz` |

## RF-143: Provisión aislada de pack, sala y dispositivos

- **RF-143.1**: Debe existir una sala nueva con código exacto `almacenZigbee` y tipo
  `ALMACEN_BEBIDAS`. No se reutiliza ni se renombra la sala del almacén actual.
- **RF-143.2**: Debe existir un pack nuevo `Pack Zigbee` con código `PACK_ZIGBEE`, asociado
  exclusivamente a `almacenZigbee`.
- **RF-143.3**: La sala se vincula al pack mediante el flujo canónico
  `device → pack → room`; no se crea una relación directa dispositivo-habitación.
- **RF-143.4**: Se registran exactamente los tres dispositivos de la tabla de identidad, con
  `external_id` igual al IEEE estable y sin duplicar los dispositivos del banco.
- **RF-143.5**: El provisioning es idempotente y falla cerrado ante colisiones de código, pack o
  `(kind, external_id)`; no modifica otras salas, packs ni dispositivos.
- **RF-143.6**: La provisión no habilita MQTT, no arranca workers, no instala systemd y no
  contacta con Tuya ni con el broker.
- **RF-143.7**: `almacenZigbee` debe funcionar sin cámaras. La ausencia de cámara es un estado
  válido y visible, no un error de configuración.

## RF-144: Alta y distinción de dispositivos en `/panel`

- **RF-144.1**: El panel debe permitir crear y editar habitaciones con código, tipo, notas y pack
  asignado; la asignación de pack usa el endpoint canónico `apply-pack`.
- **RF-144.2**: El panel debe permitir crear el pack, editarlo y añadir dispositivos dentro de él.
- **RF-144.3**: El alta de un dispositivo exige un pack seleccionado; no se ofrece un guardado que
  el contrato vaya a rechazar. “Sin pack” solo puede existir en inventario importado o edición
  explícita.
- **RF-144.4**: Cada dispositivo debe declarar un atributo explícito `transport` con valores
  `TUYA`, `ZIGBEE2MQTT`, `LOCAL`, `SIMULATED` o `UNKNOWN`. Los dispositivos se distinguen por
  `kind` (función) y `transport` (origen), no por el nombre del pack ni por heurísticas.
- **RF-144.5**: `transport` se expone de forma aditiva en las respuestas de dispositivos, pack y
  detalle de sala. Las filas existentes sin clasificar se muestran como `UNKNOWN` (“origen sin
  declarar”); no se infiere Tuya ni Zigbee a partir de `kind`, `external_id` o metadatos.
- **RF-144.6**: El panel muestra una insignia visible de transporte y una etiqueta de estado de
  provisión: borrador, asociado, pendiente de mapping, esperando primera señal, operativo,
  degradado o atención.
- **RF-144.7**: La sala `almacenZigbee` se presenta como piloto Zigbee independiente y no se
  confunde visualmente con el almacén existente.
- **RF-144.8**: Los formularios nuevos deben ser operables por teclado, con diálogo accesible,
  foco gestionado y anuncios `aria-live` para asociaciones y errores.

## RF-145: Ingesta MQTT definitiva de puerta y presencia

- **RF-145.1**: Los topics definitivos son `zigbee2mqtt/almacen-zb-puerta`,
  `zigbee2mqtt/almacen-zb-presencia` y `zigbee2mqtt/almacen-zb-luz`. El mapa productivo no puede
  contener nombres `*-oficina`.
- **RF-145.2**: La puerta mapea `contact=true → OPEN` y `contact=false → CLOSED`. Esta semántica
  debe probarse explícitamente para evitar una inversión que afecte a coreografía, luz y salidas.
- **RF-145.3**: La presencia mapea `presence=true → PRESENT` y `presence=false → ABSENT`.
  `illuminance`, `target_distance`, `linkquality`, ajustes de radar, `update` y metadatos OTA no
  generan eventos de dominio.
- **RF-145.4**: `availability` es solo telemetría de disponibilidad. `offline` no equivale a
  ausencia, no cierra estancia, no apaga la luz y no crea un evento de salida.
- **RF-145.5**: Todo evento se audita con `provider=ZIGBEE2MQTT`, topic, entidad, valor,
  `received_at` UTC con milisegundos y motivo de aplicación o descarte. No se guarda el payload
  completo si contiene datos innecesarios.
- **RF-145.6**: El orden y la deduplicación siguen siendo responsabilidad del dominio. Una
  reentrega MQTT no puede producir una segunda transición; una transición real posterior con el
  mismo valor sí debe aplicarse.
- **RF-145.7**: El arranque tardío del consumidor no puede convertir un estado retenido o cacheado
  en una transición nueva. Los estados de arranque se etiquetan como `bootstrap`, con edad, y solo
  actualizan el último valor conocido.
- **RF-145.8**: La configuración MQTT recomendada es QoS 1 para puerta y relé, QoS 0 para el
  radar, `retain=true` solo para puerta y relé, y filtrado de atributos del radar no usados. Cualquier
  cambio debe quedar documentado por dispositivo.
- **RF-145.9**: El consumidor no ejecuta `/get`, interview remoto ni ninguna lectura bajo demanda
  sobre `contact` o `presence`; ambos son push-only.
- **RF-145.10**: El flujo Zigbee no importa, instancia ni invoca clientes, credenciales, URLs o
  temporizadores de Tuya. Una guardia automática debe impedirlo.

## RF-146: Buffer de entrada duradero con ACK posterior a persistencia

- **RF-146.1**: Se sustituye el consumo directo con `mosquitto_sub` por un ingreso MQTT que
  confirma QoS 1 **solo después** de persistir el mensaje en un spool local duradero. No se
  confirma al broker un evento que todavía no está en disco.
- **RF-146.2**: Cada registro del spool contiene versión de esquema, topic, payload, hash,
  `received_at`, QoS, flag de duplicado y estado de procesamiento. La escritura usa fichero
  temporal, `fsync` del fichero y del directorio, y `rename` atómico.
- **RF-146.3**: Un consumidor de dominio separado procesa el spool en orden, normaliza y entrega a
  `IotSessionService`. No se elimina ni marca como completado un registro antes de confirmar el
  procesamiento del dominio.
- **RF-146.4**: La garantía contratada es **at-least-once desde el broker hasta el spool** más
  idempotencia de dominio. No se declara exactly-once ni atomicidad entre broker y base de datos.
- **RF-146.5**: Ante fallo de dominio se aplica reintento con backoff acotado y, tras el límite,
  cuarentena con diagnóstico. Un registro corrupto no bloquea el resto.
- **RF-146.6**: El spool tiene límites de antigüedad, número y tamaño. Al alcanzarlos se aplica
  backpressure o se detiene el ACK; nunca se descartan silenciosamente eventos para “seguir
  consumiendo”.
- **RF-146.7**: Existe una herramienta de inspección y replay manual del spool. El replay no
  consulta sensores, no usa Tuya y no duplica efectos gracias a la deduplicación de dominio.
- **RF-146.8**: Se exponen métricas operativas: pendientes, procesados, cuarentena, antigüedad del
  más antiguo, última recepción y última entrega al dominio.
- **RF-146.9**: El spool vive fuera de Git, con permisos restrictivos, y no contiene credenciales
  MQTT ni datos de Tuya.

## RF-147: Luz Zigbee operativa y control manual

- **RF-147.1**: El ZBMINIL2 se integra como `SWITCH` operativo, no como mera telemetría. La
  coreografía existente puede encenderlo y apagarlo.
- **RF-147.2**: Las órdenes se publican en `zigbee2mqtt/almacen-zb-luz/set` con
  `{"state":"ON"}` o `{"state":"OFF"}` y QoS 1. No se usa `TOGGLE` ni se hacen lecturas repetidas.
- **RF-147.3**: Una orden solo se considera aplicada cuando llega un reporte de estado MQTT con el
  valor solicitado. El PUBACK del broker solo prueba entrega al broker, no cambio físico.
- **RF-147.4**: Si no llega confirmación dentro de un timeout configurable, el estado queda
  `unconfirmed` con auditoría y el panel lo muestra. No hay reintentos infinitos ni polling.
- **RF-147.5**: Zigbee2MQTT debe configurarse con `optimistic:false` y `power_on_behavior:off`
  para este dispositivo. Los 2–3 reportes por orden se deduplican.
- **RF-147.6**: El panel permite control manual `ON`/`OFF` con la misma autorización que las
  acciones del almacén. La acción manual queda auditada con usuario, hora y resultado.
- **RF-147.7**: Un cambio manual físico del interruptor actualiza el panel por push, sin sondeo.
- **RF-147.8**: La instalación eléctrica del relé la realiza únicamente un electricista autorizado,
  con circuito desenergizado y comprobación final. El software no sustituye ninguna medida de
  seguridad eléctrica.

## RF-148: Algoritmo de presencia por radar con cámara conservada como respaldo

- **RF-148.1**: Deben existir modos de decisión por sala configurables:
  `camera_fusion` (comportamiento F88 actual), `radar_door` (radar con corroboración de puerta, sin
  cámara), `radar_only_shadow` (calcula radar-only pero no actúa), `radar_only` (radar como
  decisión principal, sin cámara ni requisito de puerta) y `mixed` (puerta cerrada → `radar_door`;
  puerta abierta → `radar_only`, para salidas con la puerta abierta).
- **RF-148.2**: El modo por defecto de `almacenZigbee` será `mixed` hasta completar la aceptación;
  `radar_only` solo se activa tras aprobación explícita. El modo `camera_fusion` se
  conserva intacto para las salas actuales y como rollback.
- **RF-148.3**: El algoritmo parte de los eventos push recibidos, no de lecturas adicionales. Cada
  episodio de presencia se evalúa con evidencia temporal: número de reportes, separación entre
  ellos, duración del episodio, transición de subida, huecos y corroboración de puerta si el modo
  la admite.
- **RF-148.4**: La presencia candidata se confirma al alcanzar el umbral configurado. La
  configuración mínima por tipo de sala incluye: reportes de confirmación, ventana de confirmación,
  duración mínima del episodio, tiempo de sostenimiento ante huecos, reportes de ausencia, ventana
  de ausencia, ventana de puerta y antigüedad máxima.
- **RF-148.5**: `ABSENT` explícito se aplica siempre y no puede quedar bloqueado por un filtro de
  ruido. La ausencia se confirma con los reportes configurados o con la combinación equivalente que
  se apruebe en diseño; la falta de reportes por sí sola **no** confirma ausencia.
- **RF-148.6**: Un sensor que deja de reportar se marca `stale`/`sin datos`, conserva el último
  estado confirmado y no simula una salida. La interfaz no pinta ocupación confirmada con datos
  vencidos.
- **RF-148.7**: La confirmación de presencia nunca se basa en `target_distance`, iluminancia ni
  LQI. `target_distance` puede mostrarse como diagnóstico.
- **RF-148.8**: El algoritmo debe soportar ocupación continua de 24 h o más sin exigir una sala
  vacía previa, sin cierres automáticos por tiempo y sin degradar una presencia sostenida.
- **RF-148.9**: Un `PRESENT` que no alcanza evidencia suficiente se audita como
  `uncorroborated`/`candidate` y no crea visita, grabación, apertura ni luz. El objetivo de
  aceptación es cero efectos falsos, aunque el sensor emita señales erróneas.
- **RF-148.10**: En `radar_only_shadow` se registran en paralelo la decisión radar y la decisión de
  referencia (cámara o puerta) para medir discrepancias, sin cambiar el comportamiento operativo.
- **RF-148.11**: El algoritmo de cámara de F88 no se elimina ni se desactiva globalmente. Sigue
  disponible por configuración y se usa como referencia/rollback.
- **RF-148.12**: La decisión final, el modo, la evidencia, el motivo de descarte y las marcas de
  frescura se exponen de forma aditiva al panel y a la auditoría.

## RF-149: Panel del almacén Zigbee

- **RF-149.1**: `/almacen` debe poder operar la sala `almacenZigbee` sin mezclarla con el almacén
  actual; la selección de sala y el título deben identificar el piloto Zigbee.
- **RF-149.2**: El panel muestra para cada sensor: transporte, valor confirmado, edad del último
  evento, estado `stale`, modo de presencia y motivo de descarte cuando aplique.
- **RF-149.3**: Se distingue visualmente presencia confirmada, presencia candidata/no corroborada y
  ausencia confirmada. No se usa el mismo indicador para las tres.
- **RF-149.4**: Se muestra la salud del buffer: pendientes, cuarentena, antigüedad y última entrega.
- **RF-149.5**: El panel permite controlar la luz Zigbee y muestra el resultado confirmado, la orden
  pendiente o el fallo, sin polling.
- **RF-149.6**: El panel no ofrece “refrescar sensores” ni ninguna acción que pueda derivar en una
  lectura Tuya para los dispositivos Zigbee.
- **RF-149.7**: Los estados de transporte, provisión y frescura se comunican con texto además de
  color y son accesibles por teclado y lector de pantalla.

## RF-150: Aceptación, despliegue gradual y rollback

- **RF-150.1**: Antes de activar producción deben pasar las pruebas unitarias, de integración y la
  regresión completa `bash api/bin/run-tests.sh` con 0 fallos.
- **RF-150.2**: La aceptación física incluye: 10 ciclos de puerta con orden y deduplicación;
  entrada, permanencia y salida real; ocupación continua prolongada; periodos de sala vacía sin
  efectos falsos; ciclos de luz con confirmación; reinicio de worker, broker y base de datos; y
  recuperación del spool.
- **RF-150.3**: La aceptación de presencia exige cero visitas, grabaciones, luces o aperturas
  provocadas por presencia no confirmada, y cero entradas reales perdidas en el guion de pruebas.
  Los falsos `PRESENT` crudos se documentan y deben quedar descartados por el algoritmo.
- **RF-150.4**: La validación debe cubrir tanto actividad como ocupación continua de al menos 24 h;
  no se exige que la sala esté vacía durante un tiempo predeterminado.
- **RF-150.5**: La migración es por dispositivo: puerta, presencia y luz. Cada una tiene criterio de
  aceptación, ventana, responsable y rollback individual.
- **RF-150.6**: El rollback desactiva solo la fuente Zigbee del dispositivo afectado, restaura la
  fuente anterior si existe y conserva auditoría, spool y topología. No borra datos.
- **RF-150.7**: Las guardias F74/F78 deben demostrar que no aparece ningún poller, temporizador,
  REST Tuya ni servicio eliminado. BLOCK 35 y las guardias F90 siguen en verde.
- **RF-150.8**: El cierre de cada fase debe informar cambios, verificación y siguiente fase, y
  actualizar los cuatro documentos SDD con los resultados reales.

## RF-151: Endurecimiento del canal local

- **RF-151.1**: El broker MQTT y la UI de Zigbee2MQTT permanecen en loopback o red de confianza,
  con autenticación y ACL aprobadas antes de exponerse fuera de ese límite.
- **RF-151.2**: Las credenciales MQTT no se pasan como argumentos de proceso ni se escriben en
  logs, mapas o spool. El ingreso las lee de entorno o fichero restringido.
- **RF-151.3**: `POST /almacen-api/motion` se restringe a loopback, worker autenticado o proxy de
  confianza; no puede aceptar movimiento arbitrario desde la LAN sin control.
- **RF-151.4**: Las herramientas de replay e inspección del spool son de solo lectura por defecto;
  el replay requiere confirmación explícita y deja auditoría.
- **RF-151.5**: Los backups de Zigbee2MQTT y del spool no se versionan y conservan permisos
  restrictivos.

# Fase 90: Integración de software Zigbee local — software, banco y dispositivos

## Contexto y alcance

Esta entrega implementa únicamente el software host-agnóstico previo a hardware; no instala,
configura ni despliega el broker, Zigbee2MQTT o hardware. La validación de modelos y la migración
física quedan para una fase posterior. Parte del antecedente
`.specs/specs/plan-control-local.md`: la PoC previa de control local Tuya no migra producción
y sus hallazgos no prueban capacidades de los equipos Zigbee nuevos.

El orden aprobado es: banco de pruebas en la oficina; tras su aceptación, los mismos equipos
se instalarán en el almacén de bebidas del hotel. La coexistencia con Tuya será temporal y la
migración será de un dispositivo cada vez, con rollback por dispositivo.

Hardware confirmado para recepción, no para capacidades aún verificadas:

| Rol previsto | Equipo |
|---|---|
| Coordinador | SONOFF Dongle-M EFR32MG24 con PoE y Ethernet |
| Puerta | SONOFF SNZB-04P |
| Presencia | SONOFF SNZB-06P |
| Relé | SONOFF ZBMINIL2 sin neutro |

## RF-133: Arquitectura local y continuidad del dominio

- **RF-133.1**: La integración prevista usa Zigbee2MQTT y Mosquitto locales, seguidos por un
  adaptador MQTT hacia el `IotSessionService` existente.
- **RF-133.2**: El adaptador conservará el modelo canónico `device → pack → room`; no creará
  una asociación paralela directa de dispositivo a habitación.
- **RF-133.3**: Los cambios de puerta y presencia entrarán como eventos push. Se conservarán
  orden por `occurred_at`, deduplicación y auditoría de eventos recibidos/aplicados/descartados.
- **RF-133.4**: No se introducirá polling continuo de Tuya ni se reactivará ningún poller
  eliminado. Tuya queda solo como coexistencia temporal del dispositivo aún no migrado.

## RF-134: Descubrimiento y banco de pruebas

- **RF-134.1**: Antes de diseñar mapeos definitivos, se descubrirán en Zigbee2MQTT las
  exposiciones, valores, disponibilidad de batería y comportamiento de cada equipo recibido.
  Ninguna capacidad no observada se da por garantizada en esta especificación.
- **RF-134.2**: El banco de oficina verificará recepción MQTT, reinicio/reconexión, eventos de
  puerta, eventos de presencia y el control previsto del relé, con evidencia fechada por equipo.
- **RF-134.3**: No se autoriza el traslado al almacén hasta aprobar los documentos actualizados
  de requisitos, diseño, contratos y tareas con los hallazgos reales del banco.

## RF-135: Migración, seguridad y rollback

- **RF-135.1**: En el almacén se migrará un único dispositivo por vez; el dispositivo Tuya
  equivalente no se retirará hasta que se acepte la recepción del sustituto.
- **RF-135.2**: Cada corte tendrá criterios de aceptación, ventana, responsable y rollback al
  dispositivo Tuya anterior sin modificar el modelo de dominio.
- **RF-135.3**: El ZBMINIL2 es trabajo eléctrico obligatorio: solo un electricista disponible y
  autorizado podrá instalarlo, con circuito desenergizado, verificación de ausencia de tensión y
  comprobación final conforme a normativa local. No se permiten pruebas, cableado ni cambios en
  tensión por personal no cualificado.

## RF-136: Consumidor MQTT local, apagado por defecto

- **RF-136.1**: Implementar un worker PHP independiente del host, configurable por variables de
  entorno para activar/desactivar, host/puerto del broker, prefijo de topic y archivo JSON de mapa.
  El default es `ZIGBEE_MQTT_ENABLED=false`; no se inicia desde `start-all.sh`, systemd ni cron en
  esta entrega. Si se habilita, un mapa ausente o sin dispositivos debe hacer fallar el arranque.
- **RF-136.2**: El transporte usa `mosquitto_sub` (cliente oficial Mosquitto, MQTT 3.1.1 o posterior)
  con argumentos sin shell. Se elige el binario ya asociado al broker planificado en vez de añadir
  un paquete PHP/Node o implementar el protocolo MQTT propio. La presencia del binario se valida
  solamente al activar el worker; no se instala en este cambio.
- **RF-136.3**: El mapa configurable relaciona topic Zigbee2MQTT con `device.external_id` y define
  explícitamente para cada entidad estándar `contact`, `occupancy` o `state` el sensor canónico y
  los valores admitidos. No habrá conversiones implícitas ni mappings específicos de SNZB. Los
  mensajes `availability` solo son telemetría de disponibilidad y nunca se convierten en ABSENT.
- **RF-136.4**: El worker resuelve el dispositivo por `external_id`, luego la habitación por el pack
  (`device → pack → room`) y entrega cada señal válida a `IotSessionService::processEvent()`. No
  escribe `iot_sessions`, `presence_events` ni otro estado de dominio directamente. Los eventos
  guardan proveedor `ZIGBEE2MQTT`, hora de recepción UTC, metadatos acotados y un identificador
  determinista por topic/mensaje/entidad/segundo de recepción para soportar reentrega QoS y
  deduplicación existente sin colapsar transiciones posteriores al mismo valor.
- **RF-136.5**: Mensajes malformados, topic/dispositivo desconocido, entidad sin mapping y valor no
  permitido se descartan con diagnóstico sin mutar estado. Una desconexión/fin del cliente MQTT se
  reintenta con backoff exponencial acotado. El worker no invoca APIs Tuya, no lee credenciales de
  Tuya y no añade temporizadores, pollers ni lógica de sondeo cloud.
- **RF-136.6**: Se provee modo de entrada simulada por stdin/dry-run y tests unitarios sin broker,
  hardware, red ni base de datos para mapping, validación, deduplicación e incremento de backoff.
  La guardia de regresión debe comprobar que el worker permanece deshabilitado por defecto y no
  contiene una ruta de acceso a Tuya.
- **RF-136.7**: Se amplía la enumeración de `presence_events.provider` para auditar la nueva fuente.
  No se añaden rutas HTTP ni se cambia la forma de contratos existentes.
- **RF-136.8**: Esta entrega no provisiona devices/packs, no decide host definitivo, autenticación,
  TLS ni ACL del broker, no instala/configura Zigbee2MQTT/Mosquitto y no habilita servicios.
  Esas decisiones y la comprobación de payloads reales siguen bloqueadas hasta recibir hardware.
- **RF-136.9**: La suscripción usará QoS 1 y client id persistente configurable para permitir cola
  MQTT durante desconexión. Es entrega al menos una vez, no exactly-once: un fallo de base de datos
  tras la recepción puede requerir reconciliación; no se afirmará garantía superior a la del broker.
- **RF-136.10**: El worker construirá el mismo grafo de dominio que el API mediante una fábrica
  compartida; no duplicará reglas ni efectos post-commit. El consumidor no incorporará cliente ni
  llamadas REST Tuya, sondeos o temporizadores. Los efectos de actuador ya existentes en
  `IotSessionService` conservan su provider configurado para dispositivos aún no migrados.

## RF-137: Paquete de despliegue reproducible y aislado

- **RF-137.1**: Se entrega `deploy/zigbee/` como proyecto Compose propio con nombre de proyecto,
  red, puertos, volúmenes y directorios de datos exclusivos. No forma parte del despliegue de la
  aplicación hotelera ni se enlaza desde sus scripts de arranque.
- **RF-137.2**: El paquete es host-agnóstico: no contiene IPs de `oficina`, rutas absolutas de
  `oficina`, nombres de usuario del host ni referencias al árbol de trabajo local. Todo lo
  dependiente del host se declara en `.env`, con `.env.example` sin secretos.
- **RF-137.3**: Las imágenes de Mosquitto y Zigbee2MQTT se fijan obligatoriamente por variables
  (`MOSQUITTO_IMAGE`, `Z2M_IMAGE`). El despliegue falla cerrado si no están definidas o si usan
  `latest`; no se inventan versiones no verificables.
- **RF-137.4**: Por defecto los puertos publicados se ligan a `127.0.0.1` (broker MQTT y UI de
  Zigbee2MQTT), sin exposición a Internet. El cambio de bind requiere edición explícita y
  revisión de firewall por el operador del host definitivo.
- **RF-137.5**: El paquete no usa `privileged`, `network_mode: host`, namespaces PID/red del
  host ni montajes de `/`, `/dev`, del socket de Docker o del home completo. Aplica
  `cap_drop: [ALL]`, solo las capabilities imprescindibles, `no-new-privileges`, límites de
  CPU/memoria/PIDs, `read_only` donde sea viable, `tmpfs` mínimos y logs acotados.
- **RF-137.6**: Zigbee2MQTT se configura para adaptador TCP (`ZIGBEE_ADAPTER_HOST`,
  `ZIGBEE_ADAPTER_PORT=6638`), `adapter: ember`, `baudrate: 115200` y `rtscts: false` como
  valores iniciales a validar en banco. `permit_join: false` es el default. No se asumen
  modelos, entidades ni topics SNZB.
- **RF-137.7**: Los contenedores corren con `user:` no-root configurable
  (`MOSQUITTO_UID/GID`, `Z2M_UID/GID`), valores numéricos distintos de `0`. Los bind mounts de
  datos y el fichero de contraseñas pertenecen a esos UID/GID; los valores `1883`/`1000` son
  iniciales y deben confirmarse con las imágenes fijadas en el host real.

## RF-138: Preflight de solo lectura y despliegue idempotente

- **RF-138.1**: `preflight.sh` es estrictamente de solo lectura: comprueba Docker y Docker
  Compose, espacio libre mínimo, puertos libres, alcanzabilidad TCP del dongle y ausencia de
  otro proyecto Compose con el mismo nombre. No instala, reinicia, crea contenedores ni modifica
  el sistema; falla cerrado con diagnóstico claro.
- **RF-138.2**: `deploy.sh` valida `.env`, plantillas, UID/GID numéricos no-root y preflight
  antes de actuar. Como root crea/ajusta solo los directorios de datos del proyecto con modo
  `0700` y propietario configurado, y deja `passwd` en `0400`; sin root exige que esos
  propietarios ya sean correctos y aborta con instrucciones, sin elevar privilegios ni hacer
  `chown` silencioso. No sobrescribe secretos ni configuración existente, no imprime secretos y
  levanta únicamente su proyecto Compose.
- **RF-138.3**: Los secretos (credenciales MQTT, `secret.yaml`, `database.db` y backups) se
  provisionan fuera de Git. El repositorio solo contiene plantillas con placeholders inválidos
  evidentes y documentados.
- **RF-138.4**: Un fallo de validación, preflight o provisión deja el host sin contenedores
  nuevos del proyecto y sin cambios en servicios existentes.

## RF-139: Verificación, backup, restore y rollback

- **RF-139.1**: `verify.sh` comprueba estado y salud de los contenedores del proyecto, que los
  listeners estén ligados a loopback por defecto, una prueba MQTT controlada con el topic de
  verificación y que los logs recientes no contengan secretos. No modifica servicios del sistema.
- **RF-139.2**: `backup.sh` genera un `tar.gz` con configuración y datos de Zigbee2MQTT
  (incluyendo `database.db`, `configuration.yaml`, `secret.yaml` y `coordinator_backup.json`
  cuando exista) y su `sha256`, sin imprimir contenido. Los backups son locales, restrictivos y
  quedan fuera de Git.
- **RF-139.3**: `restore.sh` exige confirmación explícita, verifica el archivo y restaura en un
  destino nuevo; no sobrescribe datos vivos. Advierte de que, antes de promover, el
  administrador debe ajustar manualmente los propietarios de `data/` a los UID/GID configurados
  (no ejecuta `chown`). La promoción a producción es un paso manual del operador tras parar el
  proyecto.
- **RF-139.4**: `rollback.sh` ejecuta únicamente el `down` del proyecto Compose y conserva
  volúmenes y datos. La eliminación de datos nunca es la acción por defecto.

## RF-140: No interferencia con el host de banco

- **RF-140.1**: El paquete no modifica red, Docker preexistente, firewall, systemd, servicios del
  sistema, escritorio ni agentes de cámara. No se añaden unidades, cron ni wiring en
  `start-all.sh`/`stop-all.sh`.
- **RF-140.2**: `oficina` se considera banco de pruebas y ordenador de trabajo: no se ejecuta el
  despliegue ni se toca su Docker, red o servicios como parte de esta entrega.
- **RF-140.3**: La verificación de no interferencia se realiza con tests estáticos: no se
  requieren Docker, red, broker ni hardware para aprobar la entrega.

## RF-141: Pruebas y entrega pre-host

- **RF-141.1**: Se añade `api/tests/Unit/ZigbeeDeployPackageTest.php` auto-descubierto con
  comprobaciones de archivos, prohibiciones de seguridad, binds loopback, `permit_join: false`,
  imágenes sin `latest`, ausencia de secretos/IPs/rutas de `oficina`, `set -eu` en scripts y
  ausencia de wiring en arranque/systemd.
- **RF-141.2**: Se añade BLOCK 63 al runner con marcadores F90 y guardias de no interferencia,
  sin Docker, red ni hardware.
- **RF-141.3**: La validación incluye `bash -n` de todos los scripts, parseo YAML con Python y
  `shellcheck` cuando esté disponible. El README declara requisitos, provisión de secretos,
  banco, traslado al host definitivo, backup/restore de la red Zigbee y rollback.
- **RF-141.4**: La entrega no afirma haber desplegado ni validado hardware; deja explícito qué
  falta cuando exista el host definitivo.

## RF-142: Inventario de los tres dispositivos validados en banco (2026-10-26)

- **RF-142.1**: Se documentan como emparejados y operativos en el banco `oficina`:
  `puerta-oficina` (SONOFF SNZB-04P, EndDevice, IEEE `0xc09b9efffef431fb`),
  `presencia-oficina` (Tuya ZY-M100-S_2, Router, IEEE `0xa4c138b2a3c49dbe`) y
  `luz-oficina` (SONOFF ZBMINIL2, EndDevice, IEEE `0xf044d3fffecd9e8e`).
- **RF-142.2**: Las capacidades documentadas deben ser observadas en Zigbee2MQTT; no se
  presuponen funciones por el nombre comercial ni por el manual del fabricante.
- **RF-142.3**: El SNZB-04P queda validado en banco para `contact` (cerrado/abierto), `tamper`,
  batería y persistencia tras reinicio. Su alcance/ubicación real sigue pendiente.
- **RF-142.4**: El ZY-M100-S_2 queda emparejado y publica `presence`, `illuminance` y parámetros
  de radar. Su retorno a `false`, falsos positivos, latencia, fiabilidad de `target_distance` y
  volumen de mensajes quedan pendientes de caracterización.
- **RF-142.5**: El ZBMINIL2 queda validado con lámpara en 3 ciclos ON/OFF, con confirmación de
  estado por MQTT y respuesta física. No es router Zigbee; `S1`/`S2` quedan sin conectar en la
  prueba. Botón físico, interruptor externo y comportamiento tras corte siguen pendientes.
- **RF-142.6**: La documentación de banco no contiene contraseñas, claves de red ni contenido de
  `.env`; los backups con secretos permanecen fuera de Git.

# Fase 1: Robustez firmware ESP32 QR Reader

## RF-1: Watchdog Timer
- **RF-1.1**: El ESP32 debe configurar un watchdog hardware (`esp_task_wdt_init`) con timeout de 60 segundos. (Nota de implementación: en Arduino-ESP32 core 3.x / IDF 5.x la llamada usa `esp_task_wdt_config_t{timeout_ms=60000, idle_core_mask=0, trigger_panic=true}`; en core 2.x legado `esp_task_wdt_init(60, true)`.)
- **RF-1.2**: El `loop()` principal debe resetear el watchdog (`esp_task_wdt_reset`) en cada iteración.
- **RF-1.3**: Si el código se bloquea >60s (delay infinito, deadlock, crash lógico), el watchdog debe forzar un reinicio automático del ESP32.

## RF-2: Eliminar delays bloqueantes del loop()
- **RF-2.1**: El `delay(1)` al final del loop (L639) se elimina → reemplazar por `yield()` o `vTaskDelay(1)`.
- **RF-2.2**: El `delay(1000)` en la ruta `hasPending && !ensureWiFi()` (L464) se reemplaza por una máquina de estados no bloqueante basada en `millis()`.
- **RF-2.3**: El `delay(3000)` en `relayPulse()` (L143) se reemplaza por un timer no bloqueante: `relayOn()` inmediato, `relayOff()` programado a `millis() + OPEN_DURATION_MS`.
- **RF-2.4**: El `delay(4500)` en `wifiConnectedFeedback()` (L102) se reemplaza por un timer no bloqueante: LED ON inmediato, LED OFF programado a `millis() + LED_ON_MS`.
- **RF-2.5**: Los `delay(500)` en `connectWithNvs()` (L181) y `delay(500)` en `ensureWiFi()` (L239) se mantienen en `setup()` (fuera del loop, no críticos).

## RF-3: Prevenir fragmentación de heap en construcción de JSON
- **RF-3.1**: Cada `String` usado para construir cuerpos JSON debe llamar a `.reserve(N)` antes de las concatenaciones, con N ≥ tamaño máximo esperado del cuerpo.
- **RF-3.2**: El `String body` en el POST de validación QR (L483) debe reservar 600 bytes.
- **RF-3.3**: El `String body` en `sendIdentify()` (L251) debe reservar 200 bytes.
- **RF-3.4**: El `String` del heartbeat batch (L534) debe reservar 250 bytes.
- **RF-3.5**: El `String` de command-result (L588-594) debe reservar 350 bytes.

## RF-4: Auto-reinicio si WiFi caído > 2 minutos
- **RF-4.1**: El ESP32 debe llevar un contador de tiempo sin WiFi (`wifiDownSince`).
- **RF-4.2**: En cada iteración del loop, si WiFi está desconectado y `wifiDownSince == 0`, registrar `millis()` actual.
- **RF-4.3**: Si WiFi sigue desconectado y han pasado >120 segundos desde `wifiDownSince`, ejecutar `ESP.restart()`.
- **RF-4.4**: Si WiFi se reconecta, reiniciar `wifiDownSince = 0`.

## RF-5: Regresión — mantener funcionalidad existente
- **RF-5.1**: El flujo de validación QR (POST /api/v1/qr/validate) debe seguir funcionando exactamente igual.
- **RF-5.2**: El relay debe activarse durante `OPEN_DURATION_MS` (3s) al recibir HTTP 200.
- **RF-5.3**: El heartbeat cada 30s debe seguir funcionando.
- **RF-5.4**: El botón identify (GPIO4) debe seguir funcionando.
- **RF-5.5**: El comando F33 (check SCANNER/LOCK) debe seguir funcionando.
- **RF-5.6**: La conexión WiFi vía NVS + WiFiManager debe seguir funcionando.
- **RF-5.7**: El LED de feedback (GPIO2) debe encenderse `LED_ON_MS` (4500ms) al conectar WiFi por primera vez.

## RF-6: Diagnóstico — log de heap
- **RF-6.1**: En cada heartbeat (cada 30s), incluir `ESP.getFreeHeap()` en el log Serial.
- **RF-6.2**: Si el heap libre baja de 20KB, loguear un warning.

---

# Fase 35: Detección de anomalías en el flujo de sensores

## Contexto

El sistema Cerraduras gobierna el ciclo de vida de una estancia hotelera mediante 4 máquinas de estado acopladas: **Stay** (RESERVED → OCCUPIED → EXITED → CLOSED), **Room** (FREE → RESERVED → OCCUPIED → FREE), **IoT Session** (door_state × presence_state), y **QR Credential** (issued → consumed → expired).

El flujo correcto de entrada y salida está gobernado por dos tipos de sensores físicos:
- **PROXIMITY** (contacto magnético en la puerta): valores `OPEN` / `CLOSED`
- **PRESENCE** (radar mmWave en la habitación): valores `PRESENT` / `ABSENT`

Una **anomalía** es cualquier secuencia de eventos de sensores que viola el flujo físico esperado dado el estado actual del sistema. No son bugs del software, sino señales de que algo inesperado está ocurriendo en el mundo físico (fallo de sensor, intrusión, fraude, olvido).

## Catálogo de anomalías (A1–A8)

### A1 — Presencia detectada sin apertura de puerta previa
- **RF-35.A1.1**: El sistema debe detectar cuando `presence_state` transita a `PRESENT` sin que exista un evento `PROXIMITY=OPEN` en la sesión IoT actual.
- **RF-35.A1.2**: La ventana de búsqueda hacia atrás para el evento de apertura debe ser desde `first_entry_at` del stay activo (si existe) o desde la última transición a `FREE` de la room.
- **RF-35.A1.3**: Severidad: **ALTA**.

### A2 — Presencia detectada en habitación sin stay activo
- **RF-35.A2.1**: El sistema debe detectar cuando `presence_state = PRESENT` y la room **no** tiene un stay en estado `OCCUPIED` ni `EXITED` (room efectivamente `FREE`).
- **RF-35.A2.2**: Esta anomalía cubre tanto la presencia inicial sin stay como la persistencia de presencia tras un checkout.
- **RF-35.A2.3**: Severidad: **ALTA**.

### A3 — Apertura de puerta sin QR validado y sin stay activo
- **RF-35.A3.1**: El sistema debe detectar cuando `door_state` transita a `OPEN` en una room cuyo stay más reciente no es `OCCUPIED` ni tiene un QR validado en los últimos N segundos (N = 30s por defecto, configurable).
- **RF-35.A3.2**: Quedan excluidas las aperturas por comando de administración (`LOCK_OPEN` vía dashboard).
- **RF-35.A3.3**: Severidad: **CRÍTICA**.

### A4 — Presencia persistente sin actividad de puerta durante tiempo prolongado
- **RF-35.A4.1**: El sistema debe detectar cuando `presence_state = PRESENT` de forma ininterrumpida durante más de `duracion_minutos + umbral_horas` (umbral por defecto: 2h) sin ningún evento `PROXIMITY` (ni OPEN ni CLOSED) en ese intervalo.
- **RF-35.A4.2**: Debe distinguirse del overstay normal (que también implica exceso de tiempo pero con actividad de puerta normal).
- **RF-35.A4.3**: Severidad: **ALTA** (posible huésped incapacitado o sensor atascado).

### A5 — Salida detectada (stay → EXITED) sin apertura de puerta de salida reciente
- **RF-35.A5.1**: El sistema debe detectar cuando la regla de salida dispara (`stay.status → EXITED`) pero el último `PROXIMITY=OPEN` ocurrió hace más de 2 horas (o nunca ocurrió tras el `first_entry_at`).
- **RF-35.A5.2**: Indica que el sensor de puerta falló en detectar la apertura de salida, o que la regla de salida se disparó incorrectamente por un falso ABSENT del radar.
- **RF-35.A5.3**: Severidad: **MEDIA**.

### A6 — Presencia detectada tras salida (re-entrada no autorizada)
- **RF-35.A6.1**: El sistema debe detectar cuando, tras un `EXITED` confirmado, se recibe un evento `PRESENCE=PRESENT` sin que exista un QR validado que justifique una nueva entrada.
- **RF-35.A6.2**: El periodo de vigilancia post-exit debe ser al menos hasta que la room sea asignada a un nuevo stay (o indefinidamente si la room queda FREE).
- **RF-35.A6.3**: Severidad: **ALTA**.

### A7 — Puerta abierta con ausencia prolongada (habitación desatendida)
- **RF-35.A7.1**: El sistema debe detectar cuando `door_state = OPEN` y `presence_state = ABSENT` de forma simultánea durante más de `max_open_absent_seconds` (por defecto: 120s).
- **RF-35.A7.2**: No debe activarse durante la salida normal (donde OPEN+ABSENT es transitorio hasta que la puerta se cierra).
- **RF-35.A7.3**: Severidad: **MEDIA**.

### A8 — Flapping de sensor (oscilación rápida de estado)
- **RF-35.A8.1**: El sistema debe detectar cuando un mismo sensor (PROXIMITY o PRESENCE) cambia de estado más de `flapping_threshold` veces dentro de una ventana de `flapping_window_seconds`.
- **RF-35.A8.2**: Umbrales por defecto: 5 transiciones en 30 segundos.
- **RF-35.A8.3**: Severidad: **BAJA** (hardware defectuoso, no evento de negocio).

## Requisitos funcionales del sistema de anomalías

### RF-35.1: Catálogo de anomalías
- **RF-35.1.1**: El sistema debe reconocer los 8 tipos de anomalía (A1–A8) definidos en el catálogo.
- **RF-35.1.2**: Cada tipo de anomalía tiene un código único, nombre, severidad, y descripción.
- **RF-35.1.3**: La severidad sigue la escala: `LOW`, `MEDIUM`, `HIGH`, `CRITICAL`.

### RF-35.2: Detección en tiempo real
- **RF-35.2.1**: La detección de anomalías debe ejecutarse como paso adicional en el pipeline de procesamiento de eventos de sensor (`IotSessionService::processEvent()`), después de actualizar el estado IoT y antes de evaluar la regla de salida.
- **RF-35.2.2**: Las anomalías A4 (presencia sin actividad de puerta), A7 (puerta abierta sin presencia) y A8 (flapping) requieren evaluación periódica además de por evento, ya que dependen de ventanas temporales.
- **RF-35.2.3**: Las anomalías deben detectarse en ambos modos: producción (Tuya/Pulsar) y simulación (`/sim/*`).

### RF-35.3: Estado y ciclo de vida
- **RF-35.3.1**: Cada anomalía detectada debe persistirse con estado: `OPEN`, `ACKNOWLEDGED`, `DISMISSED`.
- **RF-35.3.2**: Una anomalía `OPEN` no debe volver a generarse para la misma room y mismo tipo mientras la anterior no haya sido reconocida (deduplicación por room + tipo + estado OPEN).
- **RF-35.3.3**: Una anomalía `OPEN` debe transitar automáticamente a `DISMISSED` si la condición que la originó deja de cumplirse (ej. A7: se cierra la puerta).

### RF-35.4: Exposición en API
- **RF-35.4.1**: El endpoint `GET /api/v1/rooms/{id}/live` debe incluir las anomalías activas (`OPEN`) para esa room.
- **RF-35.4.2**: Debe existir un endpoint `GET /api/v1/anomalies` con filtros por room, severidad, tipo y estado.
- **RF-35.4.3**: Debe existir un endpoint `POST /api/v1/anomalies/{id}/acknowledge` para marcar una anomalía como revisada.

### RF-35.5: Trazabilidad y auditoría
- **RF-35.5.1**: Cada anomalía debe registrar `detected_at`, `room_id`, `stay_id` (si aplica), `anomaly_type`, y los `context_data` (snapshot del estado IoT en el momento de detección).
- **RF-35.5.2**: Los cambios de estado (`ACKNOWLEDGED`, `DISMISSED`) deben auditarse con `acted_by`.
- **RF-35.5.3**: Las anomalías no bloquean el flujo normal de negocio (QR, exit, lock). Son puramente informativas y de auditoría.

### RF-35.6: Dashboard
- **RF-35.6.1**: El panel debe mostrar un indicador visual de anomalías activas por room (badge/icono en la vista de rooms).
- **RF-35.6.2**: El panel debe tener una vista de lista de anomalías con filtros y capacidad de acknowledge.
- **RF-35.6.3**: Las anomalías de severidad `HIGH` o `CRITICAL` deben destacarse visualmente (color rojo/naranja) respecto a `MEDIUM` (amarillo) y `LOW` (gris).

---

# Fase 36: Monitoreo de batería del sensor de puerta MC400D

## Contexto

El sensor magnético de puerta MC400D (PROXIMITY) es el único dispositivo del sistema que funciona con pilas. La API de Tuya reporta el nivel de batería a través de los siguientes Data Points (DPs):

| DP Code | Descripción |
|----------|-------------|
| `battery_percentage` | Porcentaje de batería (0-100) |
| `battery_state` | Estado cualitativo (low/medium/high) |
| `battery_value` | Voltaje mV de la batería |

Estos DPs llegan en cada push webhook de Tuya (junto con `doorcontact_state` en cada evento de apertura/cierre) y también son consultables vía la API de Tuya `/v1.0/iot-03/devices/{id}/status`.

Actualmente el sistema recibe estos DPs pero los descarta sin persistirlos (clasificados como `INFO_DPS` en `TuyaSensorIngress`).

## Requisitos funcionales

### RF-36.1: Persistencia de batería desde push webhook
- **RF-36.1.1**: Cuando el webhook de Tuya notifica un evento del sensor MC400D que incluya el DP `battery_percentage`, el sistema debe persistir su valor en el campo `battery_pct` del dispositivo correspondiente en la tabla `devices`.
- **RF-36.1.2**: La persistencia debe ocurrir incluso si el resto de DPs del push son solo informativos (sin cambios en `doorcontact_state`).
- **RF-36.1.3**: El valor debe redondearse a entero (0-100).

### RF-36.2: Consulta de batería bajo demanda
- **RF-36.2.1**: Debe existir un endpoint que, dado un `device_id`, consulte la API de Tuya (`GET /v1.0/iot-03/devices/{id}/status`) y devuelva el valor actual de `battery_percentage`.
- **RF-36.2.2**: El valor consultado debe persistirse en `devices.battery_pct` tras cada consulta exitosa.
- **RF-36.2.3**: El endpoint debe funcionar tanto para dispositivos PROXIMITY como PRESENCE (si aplicara en el futuro).

### RF-36.3: Exposición de batería en API de dashboard
- **RF-36.3.1**: El endpoint `GET /dashboard-api/device-status?room_id=N` debe incluir el campo `battery_pct` para cada dispositivo.
- **RF-36.3.2**: El endpoint `GET /dashboard-api/pack-detail?pack_id=N` debe incluir el campo `battery_pct` para cada dispositivo.
- **RF-36.3.3**: El endpoint `GET /api/v1/rooms/{id}/live` debe incluir un campo `battery` con `{device_id, kind, label, pct, state}` para el dispositivo PROXIMITY de la habitación.

### RF-36.4: Umbrales de batería
- **RF-36.4.1**: El sistema debe clasificar el nivel de batería en 4 estados:
  - `"normal"`: `battery_pct > 20`
  - `"low"`: `10 < battery_pct <= 20`
  - `"critical"`: `battery_pct <= 10`
  - `"unknown"`: `battery_pct` es null
- **RF-36.4.2**: Esta clasificación debe aplicarse en todos los endpoints que exponen batería.

### RF-36.5: Panel de control
- **RF-36.5.1**: El CRM Panel debe mostrar, en el modal de detalle de habitación, el nivel de batería del sensor PROXIMITY (si existe en el pack).
- **RF-36.5.2**: El CRM Panel debe ofrecer un botón "Refrescar batería" que llame al endpoint on-demand y actualice el valor mostrado.
- **RF-36.5.3**: El dashboard de habitación (`dashboard.html`) debe mostrar el nivel de batería en el panel de dispositivos o sensores.

---

# Fase 37: Vista de anomalías con filtro de estado

## Contexto

F35 implementó la detección y listado de anomalías, pero la vista del panel solo mostraba anomalías `OPEN`. Al pulsar "Reconocer", la anomalía pasaba a `ACKNOWLEDGED` y desaparecía de la vista sin que el usuario pudiera consultarla después. Además, el worker `anomaly-scanner.php` solo auto-resolvía anomalías `OPEN`, dejando las `ACKNOWLEDGED` en un limbo perpetuo.

## Requisitos funcionales

### RF-37.1: Filtro de estado en el panel
- **RF-37.1.1**: El panel de anomalías debe incluir un filtro desplegable de estado con opciones: Pendientes (OPEN), Reconocidas (ACKNOWLEDGED), Histórico (DISMISSED), Todas (ALL).
- **RF-37.1.2**: El filtro por defecto debe ser OPEN (Pendientes), preservando el comportamiento actual.
- **RF-37.1.3**: Los demás filtros (habitación, tipo, severidad) deben combinarse con el filtro de estado.

### RF-37.2: Visualización adaptativa por estado
- **RF-37.2.1**: Cada fila de la tabla debe mostrar una columna "Estado" con badge de color (rojo=OPEN, naranja=ACKNOWLEDGED, verde=DISMISSED).
- **RF-37.2.2**: Solo las anomalías OPEN deben mostrar el botón "✓ Reconocer". Las ACKNOWLEDGED y DISMISSED deben mostrar quién actuó y cuándo.
- **RF-37.2.3**: El encabezado de la sección debe reflejar el filtro activo ("Anomalías — Pendientes", "Anomalías — Histórico", etc.).
- **RF-37.2.4**: El mensaje de lista vacía debe ser contextual ("Sin anomalías pendientes", "Sin anomalías reconocidas", etc.).

### RF-37.3: Auto-resolución de anomalías ACKNOWLEDGED
- **RF-37.3.1**: El worker `anomaly-scanner.php` debe evaluar tanto anomalías OPEN como ACKNOWLEDGED para auto-dismiss.
- **RF-37.3.2**: Cuando la condición desaparezca, una anomalía ACKNOWLEDGED debe transitar automáticamente a DISMISSED (igual que OPEN).

### RF-37.4: API — filtro "todas"
- **RF-37.4.1**: El endpoint `GET /api/v1/anomalies` debe soportar `status=ALL` para devolver anomalías de todos los estados.
- **RF-37.4.2**: Si no se especifica `status`, el comportamiento por defecto sigue siendo `OPEN` (retrocompatibilidad).

---
# Fase 38: Workers — Trabajadores del hotel con QR maestro

## Contexto

Actualmente el sistema solo gestiona QRs de huésped vinculados a estancias (`stays`). Los trabajadores del hotel (limpieza, mantenimiento, recepción, etc.) necesitan acceder a las habitaciones con un QR maestro permanente, sin estar sujetos a las reglas de estancia (cooldown, stay activo, time slots).

Cada trabajador tiene un QR fijo que actúa como llave universal. El sistema debe registrar cada entrada y salida, mostrar ocupación en tiempo real, y ofrecer métricas y alertas desde el panel CRM.

## RF-W1: CRUD de trabajadores

- **RF-W1.1**: El sistema debe permitir crear trabajadores con: nombre, rol, notas. El QR maestro se genera automáticamente al crear.
- **RF-W1.2**: El token QR se devuelve **una sola vez** en la respuesta de creación (mismo patrón que guest QR). Solo se persiste el hash SHA-256.
- **RF-W1.3**: El sistema debe permitir listar, ver detalle, editar y desactivar (soft delete) trabajadores.
- **RF-W1.4**: Al desactivar un trabajador (`active=false`), su QR debe quedar revocado inmediatamente.

## RF-W2: CRUD de roles de trabajador

- **RF-W2.1**: El sistema debe permitir crear, listar, editar y eliminar roles de trabajador.
- **RF-W2.2**: Cada rol define a qué `room_types` tiene acceso el trabajador (tabla pivote `worker_role_room_types`).
- **RF-W2.3**: No se puede eliminar un rol que tenga trabajadores asignados.

## RF-W3: Validación de QR maestro

- **RF-W3.1**: Endpoint `POST /api/v1/workers/qr/validate` que acepta `{token, room_id, device_id}`.
- **RF-W3.2**: El QR maestro **no** está sujeto a: cooldown de habitación, presencia de stay activo, time slots, ni límite de usos.
- **RF-W3.3**: El QR maestro **sí** verifica: firma HMAC, worker existe + activo, rol permite el room_type de la habitación.
- **RF-W3.4**: La validación exitosa abre la puerta y crea una `worker_session` (entrada).
- **RF-W3.5**: Si el worker ya tiene una sesión activa (no cerrada) en la misma habitación, se rechaza (no puede entrar dos veces sin haber salido).

## RF-W4: QR token del trabajador

- **RF-W4.1**: El token usa el mismo formato JWT que el guest QR, con discriminador `sub: "worker"` y claims: `wid` (worker_id), `jti`, `iat`, `exp`.
- **RF-W4.2**: La expiración del token es de ~10 años (QR fijo, no temporal).
- **RF-W4.3**: El endpoint `POST /api/v1/workers/{id}/qr` regenera el QR (revoca el anterior) y devuelve el nuevo token una sola vez.
- **RF-W4.4**: Al regenerar, se actualiza `workers.qr_jti` y `workers.qr_token_hash`. El token anterior deja de ser válido.

## RF-W5: Sesiones de trabajador (worker_sessions)

- **RF-W5.1**: Cada entrada de un trabajador a una habitación crea una `worker_session` con `entered_at`.
- **RF-W5.2**: La salida se detecta por sensores (no por QR). Cuando se detecta salida, se establece `exited_at` y `exit_kind` (EXIT_RULE o DOOR_EVENT).
- **RF-W5.3**: El sistema debe permitir consultar el histórico de sesiones de un trabajador y de una habitación.

## RF-W6: Regla de salida con trabajadores

- **RF-W6.1**: Escenario A — salida total (door CLOSED + absence sostenida): se cierran todas las `worker_sessions` activas en la habitación (`exit_kind=EXIT_RULE`), y luego se procesa el stay del huésped con el comportamiento actual.
- **RF-W6.2**: Escenario B — solo sale el worker (door CLOSED + presence PRESENT): al detectarse el cierre de puerta, si hay `worker_sessions` activas y presencia sigue detectada, se cierra la sesión más reciente del worker (`exit_kind=DOOR_EVENT`). El huésped se asume que permanece dentro.
- **RF-W6.3**: Se escribe un `access_event` con kind `WORKER_EXIT` por cada worker_session cerrada.

## RF-W7: Ocupación en tiempo real

- **RF-W7.1**: Endpoint `GET /api/v1/rooms/{id}/occupants` devuelve quién está dentro ahora: guests (stay activo) + workers (worker_sessions sin exited_at).
- **RF-W7.2**: Endpoint `GET /api/v1/workers/inside` devuelve todos los workers actualmente dentro de alguna habitación.

## RF-W8: Panel CRM — trabajadores y roles

- **RF-W8.1**: Vista de listado de trabajadores con filtro por rol y estado (activo/inactivo).
- **RF-W8.2**: Formulario de creación/edición con generación de QR (mostrado una sola vez).
- **RF-W8.3**: Vista de gestión de roles con asignación de room_types.
- **RF-W8.4**: Vista de detalle de trabajador con: historial de sesiones (habitación, entrada, salida, duración), contador de habitaciones visitadas hoy, ubicación actual, último acceso, tiempo medio por tipo de habitación.
- **RF-W8.5**: Vista de detalle de habitación enriquecida con: trabajadores que han entrado hoy, tiempo acumulado de servicio, último servicio.

## RF-W9: Alertas de trabajadores

- **RF-W9.1**: Alerta por tiempo excesivo: si un worker lleva más de X minutos (configurable, default 120) en una habitación, se genera una alerta visible en el panel.
- **RF-W9.2**: Alerta por hora extraña: si un worker entra a una habitación fuera del horario laboral configurable (default: 22:00–07:00), se genera una alerta.
- **RF-W9.3**: Las alertas deben ser visibles en el panel y registrarse en el sistema (audit_log o tabla específica).

---

# Fase 39: Identificación de fábrica integrada en ESP32 productivo

## Contexto

La identificación de fábrica se incorpora al sketch productivo existente
`docs/esp32-qr-reader/scanner-relay-prod.ino`; no existe ni se distribuirá un
firmware/sketch aislado para fábrica. Tras obtener WiFi mediante el flujo actual
(NVS + WiFiManager), la placa se anuncia automáticamente al backend para poder
ser identificada antes o después del montaje, sin asociarse automáticamente a
una habitación o pack.

El anuncio es trabajo auxiliar en segundo plano: mientras el backend responda
`PENDING`, se reintenta periódicamente y nunca bloquea QR, USB Host, relé,
GPIO4, watchdog, heartbeats ni command queue. `CLAIMED` detiene los anuncios
solo durante el arranque actual. El backend, no NVS ni el firmware, conserva el
estado autoritativo tras reflasheos, reinicios o borrados de NVS.

## RF-39.1: Identificador físico estable

- **RF-39.1.1**: El sketch productivo debe obtener `chip_id` exclusivamente de `ESP.getEfuseMac()`.
- **RF-39.1.2**: El `chip_id` debe serializarse en formato hexadecimal determinista, lowercase, sin separadores, y ser igual en cada arranque de la misma placa.
- **RF-39.1.3**: SSID, IP, MAC de interfaz WiFi y valores aleatorios no pueden ser la identidad principal.

## RF-39.2: Activación automática integrada

- **RF-39.2.1**: Se reutiliza el provisioning WiFi existente del sketch productivo (credenciales NVS + WiFiManager/AP cuando corresponda); F39 no introduce un modo WiFi ni AP de fábrica separado.
- **RF-39.2.2**: Cuando WiFi esté conectado, el sketch debe programar automáticamente el primer anuncio sin requerir GPIO4, un QR, una habitación o intervención del operador.
- **RF-39.2.3**: El anuncio debe ejecutarse como una máquina de estados temporizada y no bloqueante; conexiones, timeouts y reintentos no pueden usar esperas que impidan el loop operativo.

## RF-39.3: Anuncio idempotente y ciclo `PENDING`

- **RF-39.3.1**: El sketch debe enviar `chip_id` a `POST /api/v1/factory-devices/announce` y tratar cada envío como parte de una única alta lógica idempotente por `chip_id`.
- **RF-39.3.2**: El primer anuncio crea o mantiene un registro `PENDING`; timeout, pérdida de red, reinicio o reintento no crean duplicados.
- **RF-39.3.3**: Mientras una respuesta válida del backend indique `PENDING`, el sketch debe seguir programando anuncios periódicos durante ese arranque.
- **RF-39.3.4**: Los fallos transportables o respuestas no concluyentes deben registrar diagnóstico y reintentarse con intervalo acotado, sin alterar el flujo operativo.
- **RF-39.3.5**: El backend debe registrar como mínimo `chip_id`, `first_announced_at`, `last_announced_at` y `status`; anuncios repetidos preservan los datos de claim.

## RF-39.4: `CLAIMED`, fuente autoritativa y claim manual

- **RF-39.4.1**: Una respuesta válida `CLAIMED` debe detener los anuncios de F39 únicamente hasta que termine el arranque actual, sin detener ninguna capacidad productiva.
- **RF-39.4.2**: El sketch no debe persistir `CLAIMED` como verdad de negocio ni usar NVS para omitir el anuncio de futuros arranques.
- **RF-39.4.3**: Tras reflashear, borrar NVS o reiniciar, la placa debe volver a anunciar su mismo `chip_id`; el backend devuelve el estado persistente y sigue siendo la fuente autoritativa.
- **RF-39.4.4**: El panel CRM debe listar registros `PENDING` por `chip_id` y permitir un claim manual y explícito.
- **RF-39.4.5**: El claim cambia atómicamente `PENDING → CLAIMED`, registra actor y fecha, y crea o vincula un `devices.kind=RPI` con `external_id=chip_id`, sin pack ni habitación.
- **RF-39.4.6**: Un anuncio posterior nunca rebaja `CLAIMED`; repetir el claim devuelve el estado existente sin modificar `claimed_at` ni `claimed_by`.

## RF-39.5: No regresión del sketch productivo

- **RF-39.5.1**: F39 no debe bloquear, desactivar ni cambiar el flujo de QR ni los callbacks USB.
- **RF-39.5.2**: F39 no debe bloquear, desactivar ni cambiar relé, GPIO4/identify, watchdog, heartbeats o command queue.
- **RF-39.5.3**: F39 no debe requerir, asignar ni inferir una habitación o pack desde el anuncio; el claim tampoco asigna pack ni habitación.
- **RF-39.5.4**: El estado de fábrica es observacional y de inventario; no condiciona validación QR, apertura, sensores, sesiones, estancias ni comandos operativos.

## RF-39.6: Persistencia, seguridad y trazabilidad

- **RF-39.6.1**: `PENDING` y `CLAIMED` persisten exclusivamente en backend y sobreviven reinicios de servicio, reflasheos y NVS wipes de la placa.
- **RF-39.6.2**: El registro conserva `chip_id`, `status`, `first_announced_at`, `last_announced_at`, `claimed_at`, `claimed_by` y el `device_id` RPI creado/vinculado por claim.
- **RF-39.6.3**: El anuncio y claim reutilizan autenticación/autorización API existentes, sin incorporar secretos nuevos al sketch ni a estos documentos.
- **RF-39.6.4**: El claim manual queda auditado con `chip_id`, estado anterior/posterior, actor y timestamp.

---

# Fase 40: Credenciales individuales de dispositivos ESP32

## RF-40.1: Enrollment seguro

- **RF-40.1.1**: Cada ESP32 genera una `factory_key` aleatoria una sola vez y la conserva en un namespace NVS separado del namespace de WiFi.
- **RF-40.1.2**: `POST /api/v1/factory-devices/announce` requiere HTTPS y recibe `chip_id` + `factory_key`; no usa una API key compartida.
- **RF-40.1.3**: El backend solo almacena el hash de `factory_key`; nunca persiste ni devuelve la clave plana.
- **RF-40.1.4**: El anuncio es idempotente por `chip_id` y no modifica datos de claim existentes.

## RF-40.2: Claim directo administrativo

- **RF-40.2.1**: El claim requiere únicamente autorización administrativa/sesión y el id del registro; acepta `label` y `pack_id` opcionales.
- **RF-40.2.2**: Usa el `enrollment_key_hash` almacenado por el anuncio; el cliente nunca envía ni recibe `factory_key`.
- **RF-40.2.3**: En una transacción se crea o reutiliza un `api_client` individual y se vincula `devices.api_client_id`; cada cliente solo puede vincularse a un device.
- **RF-40.2.4**: El claim es idempotente; un registro sin hash o un binding incompatible se rechaza con conflicto.
- **RF-40.2.5**: La respuesta y el panel nunca muestran `factory_key` después del claim.

## RF-40.3: Operación y compatibilidad

- **RF-40.3.1**: El firmware usa la clave individual en anuncio y llamadas operativas, sin modificar QR, USB, relé, GPIO4, watchdog, heartbeat ni command queue.
- **RF-40.3.2**: Las rutas que conocen el dispositivo devuelven `device_mismatch` cuando el binding no coincide; clientes legacy sin binding siguen funcionando.
- **RF-40.3.3**: `clearNvsIfNewFirmware()` no borra el namespace de credenciales.
- **RF-40.3.4**: La credencial individual se conserva en NVS para anuncio y operación, pero nunca se muestra por Serial ni WiFiManager; `chip_id` permanece visible.
- **RF-40.3.5**: TLS directo se determina por el runtime; `X-Forwarded-Proto` solo es válido desde `TRUSTED_PROXY_IPS` explícitamente configurados.
- **RF-40.3.6**: El namespace NVS de credenciales no se borra al cambiar firmware; el portal solo se reabre mediante reset de fábrica explícito.

## RF-40.4: Finalización del claim y anuncios posteriores
- **RF-40.4.1**: Un claim válido crea o vincula el RPI y su cliente API, registra auditoría y elimina la fila operativa de `factory_devices` dentro de la misma transacción.
- **RF-40.4.2**: El claim no deja clientes API huérfanos; cada cliente creado queda vinculado a un único RPI o la transacción revierte completamente.
- **RF-40.4.3**: No puede existir más de un RPI para el mismo `ESP.getEfuseMac()` ni más de un cliente vinculado al mismo dispositivo.
- **RF-40.4.4**: Tras consumir la fila, un anuncio con credencial válida devuelve lógicamente `CLAIMED` sin recrear `PENDING`; una credencial inválida no tiene efectos laterales.
- **RF-40.4.5**: Cada sketch nuevo borra únicamente `ssid`, `pass`, `last_ssid` y el marcador de build de `Preferences("cerraduras")`; conserva `device-cred`, `factory_key`, la identidad eFuse y otras claves.
- **RF-40.4.6**: El marcador cambia automáticamente mediante digest del sketch y `__DATE__`/`__TIME__`; compilar y cargar el sketch real es el único requisito, sin editar constantes.
- **RF-40.4.2**: El borrado no elimina ni modifica `audit_log`, el RPI ni su cliente API.
- **RF-40.4.3**: Un anuncio posterior para un `chip_id` vinculado a un RPI devuelve metadatos lógicos `CLAIMED` y no crea `PENDING`.
- **RF-40.4.4**: Una credencial distinta se rechaza sin efectos laterales.
- **RF-40.4.5**: Se preservan compatibilidad, autenticación, auditoría y no regresión.

## Panel /dashboard — Calibración de sensor de presencia (RF-41)

- **RF-41.1**: El panel `/dashboard` debe permitir calibrar, por habitación seleccionada, el **radio de detección** (`far_detection`, en cm) y la **sensibilidad** (`sensitivity`, 0–9) del sensor de presencia Tuya ZY-M100-5 asignado a esa habitación (canonical room→pack→device).
- **RF-41.2**: Cada sensor se asigna a una habitación distinta; la configuración calibrada debe **persistirse por habitación/dispositivo** (`devices.meta_json.calibration`) y recuperarse al reabrir el panel.
- **RF-41.3**: El panel debe mostrar una **insignia en vivo** verde/roja de presencia basada en la **lectura directa al sensor** (polling ~2 s solo mientras el modal está abierto), no en el estado de dominio (que llega vía webhook y puede ir con retardo).
- **RF-41.4**: Semántica OFF: cuando el radio `far_detection ≤ 1` el sensor se considera apagado → presencia efectiva `ABSENT` y la insignia muestra estado `RADIO APAGADO`.
- **RF-41.5**: La calibración **no inyecta** eventos de presencia en `iot_session` ni en el dominio, para no ensuciar anomalías mientras el técnico entra/sale.
- **RF-41.6**: La calibración respeta la **cuota de la API Tuya**: no más de ~1 llamada cada 2 s (poll + escrituras), con backoff y mensaje de espera cuando se agota la cuota.
- **RF-41.7**: Guardas: habitación sin sensor de presencia → aviso y controles deshabilitados; sensor offline → modal de solo lectura con reintento hasta primera lectura OK.

## Panel /dashboard — Estado verídico de dispositivos (RF-42)

- **RF-42.1**: El punto de cada dispositivo en el panel "Dispositivos" (y el indicador del pack) debe reflejar su **estado real de conectividad**, nunca un estado "online" reactivo derivado de un evento/comando cloud aceptado.
- **RF-42.2**: Los dispositivos **ESP32/local** (`RPI`, `SCANNER`, `LOCK`) se verifican de forma **gratuita y periódica** vía heartbeat (`device-heartbeat`) y command-queue `check`; su estado se deriva de `last_seen_at`/check fresco.
- **RF-42.3**: Los dispositivos **Tuya cloud** (`PRESENCE`, `PROXIMITY`, `SWITCH`) consumen **cuota** de la API Tuya; solo se verifican con una **sonda real** (`GET /devices/{id}` → `result.online`) **al cargar el panel y al pulsar "Comprobar dispositivos"**. **NUNCA** en un poll periódico.
- **RF-42.4**: Un dispositivo Tuya **sin sonda fresca** se muestra como **`unknown` ("sin verificar", ámbar)**, no como verde. Solo una sonda real que devuelva `online=true` pinta verde; `online=false` pinta rojo.
- **RF-42.5**: `POST /dashboard-api/ping-all-devices` sondea Tuya solo cuando el cliente envía `verify_tuya:true` (carga/manual). Sin la flag, los Tuya cloud se devuelven como `unknown` **sin consumir cuota** y sin marcarlos online.
- **RF-42.6**: Un comando Tuya "aceptado" por el cloud (que puede encolarlo aunque el dispositivo físico esté apagado) **no** debe marcar el dispositivo como online (`SwitchService` no refresca `last_seen` por ello).
- **RF-42.7**: El auto-recheck periódico del panel (10 s) solo re-comprueba sub-dispositivos ESP32 (`SCANNER`/`LOCK`); nunca dispositivos Tuya cloud.

---

# Fase 41: Robustez del pipeline de sensores y coreografía del panel

## Contexto

Auditoría en producción realizada el 16-sep-2026 sobre la puerta real de la habitación 12
(«PROTO2», pack 305). El flujo físico de entrada/salida y la representación del mismo en el
panel dejan de ser fiables en varios escenarios encadenados.

**Fallos observados por el usuario:**

1. Tras escanear QR → acceso concedido → apertura de puerta → presencia, el monigote debería
   avanzar hasta la altura de la puerta (umbral) y no lo hace de forma fiable.
2. En el escenario anterior, al cerrar la puerta manteniendo presencia, el monigote debería
   quedar dentro de la habitación.
3. Con el monigote ya dentro, al abrir y cerrar la puerta el sensor de puerta no marca
   apertura/cierre hasta resetear la habitación.
4. El poller de presencia no se desactiva en los momentos oportunos: (a) cuando el monigote ya
   está completamente dentro y (b) cuando la habitación queda 100 % vacía.
5. Al abandonar la habitación: con el monigote dentro se abre la puerta → se cierra → empieza
   un temporizador de verificación y el monigote se queda en el umbral; cuando el radar ya no
   detecta presencia, el conteo debe terminar/detenerse, el monigote debe salir fuera y la luz
   debe apagarse.

**Causas raíz confirmadas (evidencia en BD y logs):**

- **RC-1**: actualización no atómica del estado IoT por habitación. Con varios workers PHP
  concurrentes (webhook Tuya de puerta + presencia) y varios procesos de escaneo de salida
  duplicados, la última escritura gana: una escritura de presencia puede arrastrar un estado de
  puerta obsoleto y pisar un cierre recién confirmado.
- **RC-2**: no existe orden temporal ni idempotencia real por evento. Los eventos se aplican en
  orden de llegada, no por su marca de ocurrencia; los reenvíos/duplicados del mensajero se
  procesan como hechos nuevos y pueden llegar en desorden.
- **RC-3 (frontend)**: el cruce por la puerta solo se representa si el estado de puerta está
  abierto; si el evento de apertura se pierde, el avatar salta de «acceso concedido» a «dentro»
  sin pasar por el umbral. Además, la ventana de reciente validación de QR y el instante de
  primera entrada (fijado al validar el QR, antes de entrar) hacen que una apertura tardía se
  confunda con una posible salida, y una bandera de presencia vista durante la apertura queda
  adherida y hace que la verificación de salida se salte.
- **RC-4 (infra)**: procesos de escaneo de salida huérfanos (el arranque no termina los
  wrappers previos), y workers de escaneo de anomalías/overstay que no están corriendo.
- **RC-5 (poller)**: la decisión de capturar depende del estado de puerta; con la puerta
  atascada en abierto el poller captura indefinidamente. La parada «al estar dentro» depende de
  una bandera frágil; no hay condición ligada al estado de dominio (estancia activa/presencia)
  ni al vacío total.
- **RC-6 (salida)**: la evaluación de la regla de salida exige puerta cerrada; con la puerta
  mal el cierre de estancia no dispara y quedan estancia ocupada, luz encendida y monigote en el
  umbral. El reset de habitación tampoco limpia la marca temporal de último cierre.

**Decisiones aprobadas por el usuario:**

- Alcance del cambio: backend + poller de presencia + panel/frontend + infraestructura de workers.
- La habitación se confirma vacía cuando (precondición) hubo presencia y la puerta se abrió y se
  cerró, y después el radar reporta ausencia; entonces se espera un intervalo prudencial
  («unos segundos», configurable, por defecto el `exit_presence_gap_seconds` de la
  habitación/tipo, 15 s) y solo entonces se cierra la estancia, se saca al monigote fuera y se
  apaga la luz. Si la presencia reaparece antes, se cancela y la habitación vuelve a ocupada.
- Coreografía de entrada: el monigote permanece en el umbral (a la altura de la puerta) mientras
  la puerta está abierta, y avanza a dentro cuando la puerta se cierra (con presencia confirmada
  o presencia vista durante la apertura).
- Se autoriza reiniciar workers y limpiar procesos huérfanos.

## RF-43: Consistencia atómica del estado IoT por habitación

### RF-43.1: Serialización y atomicidad por habitación
- **RF-43.1.1**: Todo evento de sensor (puerta o presencia) de una misma habitación debe aplicarse de forma serializada y atómica sobre el estado IoT de esa habitación; dos eventos concurrentes de la misma habitación no pueden intercalar su ciclo de lectura-modificación-escritura.
- **RF-43.1.2**: Toda actualización debe afectar únicamente al estado derivado del evento recibido; no puede reescribir ni sobrescribir estados derivados de otros sensores con una copia obsoleta.
- **RF-43.1.3**: Una escritura originada por un evento antiguo no puede revertir una transición más reciente ya aplicada (por ejemplo, una lectura de presencia no puede volver a marcar la puerta en un estado anterior al último cierre confirmado).
- **RF-43.1.4**: La aplicación de un evento es todo-o-nada: si no puede aplicarse de forma consistente, no debe dejar el estado parcialmente modificado.
- **RF-43.1.5**: El sistema debe garantizar estas propiedades con el número real de productores concurrentes en operación (webhook de puerta, webhook/poll de presencia y procesos de escaneo de salida).

### RF-43.2: Fuente única de verdad y concurrencia entre productores
- **RF-43.2.1**: El estado IoT por habitación debe tener un único punto de escritura autoritativo; ni los webhooks de sensores ni los workers de escaneo pueden escribirlo por caminos independientes que compitan entre sí.
- **RF-43.2.2**: Todos los productores deben aplicar sus eventos a través de ese punto único.
- **RF-43.2.3**: Toda decisión de dominio (regla de salida, coreografía, poller) debe basarse en el estado más reciente confirmado; no se admiten decisiones tomadas sobre copias desactualizadas.

### RF-43.3: Verificación de no regresión
- **RF-43.3.1**: Sometido a ráfagas de eventos de puerta y presencia concurrentes, el estado final debe corresponder a la secuencia temporal real de los hechos y no a la del último escritor.
- **RF-43.3.2**: No debe observarse ningún caso en que un cierre de puerta confirmado quede sobrescrito por una escritura posterior que no aporte un hecho de puerta más nuevo.

## RF-44: Orden temporal e idempotencia de eventos de sensor

### RF-44.1: Orden por marca temporal de ocurrencia
- **RF-44.1.1**: Los eventos de sensor deben aplicarse según su marca temporal de ocurrencia (`occurred_at`), no según el orden de llegada al backend.
- **RF-44.1.2**: Un evento cuya marca temporal sea anterior a la última transición aplicada para ese mismo sensor debe considerarse atrasado y no puede modificar el estado actual.
- **RF-44.1.3**: Cuando el orden relativo entre sensores distintos sea determinante para la coreografía de una misma habitación, la aplicación debe respetar dicho orden temporal.
- **RF-44.1.4** *(F58/RF-65)*: La marca temporal debe conservar la **precisión de milisegundos** que entrega Tuya (`status[].t`); comparar a segundos hacía que dos eventos del mismo segundo (p. ej. OPEN+CLOSED de una puerta) se ordenaran por llegada/lock, revirtiendo el cierre. Los eventos con la misma marca de ms se resuelven por llegada.

### RF-44.2: Idempotencia y descarte de duplicados
- **RF-44.2.1**: Cada evento de sensor debe tener una identidad lógica que permita reconocer reenvíos o duplicados del mismo hecho físico, aunque cambie la marca temporal del mensajero.
- **RF-44.2.2**: Procesar dos veces el mismo hecho físico no puede producir una segunda transición de estado ni duplicar efectos de dominio.
- **RF-44.2.3**: Los duplicados y los eventos atrasados deben descartarse de la aplicación sin corromper el estado ni bloquear el resto del pipeline.

### RF-44.3: Registro íntegro del evento bruto
- **RF-44.3.1**: Todo evento de sensor recibido (incluidos duplicados, atrasados o descartados) debe registrarse de forma íntegra como evidencia bruta de auditoría.
- **RF-44.3.2**: Para cada evento debe poder distinguirse si fue aplicado o descartado y el motivo (duplicado, atrasado, inconsistente).
- **RF-44.3.3**: La recepción y el registro del evento bruto no deben depender de que su aplicación al estado tenga éxito.

## RF-45: Desactivación del poller de presencia basada en estado de dominio

### RF-45.1: Condiciones de parada
- **RF-45.1.1**: El poller de presencia debe detener sus llamadas al sensor (y por tanto no consumir cuota) cuando la habitación tenga estancia activa ocupada, presencia confirmada y puerta cerrada (huésped dentro).
- **RF-45.1.2**: El poller debe detenerse cuando no exista estancia activa, la presencia esté ausente y la habitación esté fuera de toda ventana de verificación (habitación 100 % vacía).
- **RF-45.1.3**: El poller solo puede permanecer activo mientras exista una condición de dominio que lo justifique (por ejemplo, entrada en curso o verificación de salida pendiente).

### RF-45.2: Independencia de banderas frágiles
- **RF-45.2.1**: La decisión de capturar debe basarse en el estado de dominio (estancia, presencia, puerta) y no en banderas efímeras que puedan quedar adheridas entre ciclos.
- **RF-45.2.2**: Un cambio de estado de dominio debe reevaluar la captura aunque no haya llegado un nuevo evento de sensor.

### RF-45.3: Watchdog de captura máxima
- **RF-45.3.1**: Debe existir un tiempo máximo de captura continua; al superarse, el poller debe detenerse aunque la condición de dominio aparente justificarlo.
- **RF-45.3.2**: Protege contra puerta atascada o estado inconsistente, impidiendo bucles de captura infinitos.
- **RF-45.3.3**: La superación del máximo debe quedar registrada como señal de diagnóstico.
- **RF-45.3.4**: El watchdog no debe impedir una nueva ventana de captura legítima posterior.

## RF-46: Coreografía de entrada del panel

### RF-46.1: Avance al umbral
- **RF-46.1.1**: Tras un QR validado y la concesión de acceso, el avatar debe avanzar hasta el umbral (altura de la puerta) y permanecer allí mientras la puerta esté abierta.
- **RF-46.1.2**: El avance al umbral debe ocurrir de forma fiable aunque el evento de apertura llegue tarde, se pierda o llegue antes que la validación del QR.
- **RF-46.1.3**: Mientras la puerta esté abierta y exista presencia confirmada o presencia vista durante la apertura, el avatar no debe entrar en la habitación; espera en el umbral.

### RF-46.2: Paso al interior
- **RF-46.2.1**: El paso al interior debe ocurrir cuando la puerta se cierre con presencia confirmada o con presencia vista durante la apertura.
- **RF-46.2.2**: El tránsito por el umbral no debe interpretarse como salida ni disparar la verificación de salida.
- **RF-46.2.3**: Si la puerta no se cierra, el avatar permanece en el umbral; la coreografía no puede saltar directamente de acceso concedido a interior sin transitar el umbral.
- **RF-46.2.4**: Una apertura tardía tras la validación del QR no puede confundirse con una apertura de salida.

### RF-46.3: Consistencia con el estado real
- **RF-46.3.1**: La posición del avatar debe reconciliarse con el estado de dominio real (estancia, puerta, presencia), no solo con eventos sueltos.
- **RF-46.3.2**: Al recargar o resincronizar el panel, la posición debe reflejar el estado real y no una secuencia parcial de eventos.

### RF-46.4: Ventana de verificación de entrada (F42)
- **RF-46.4.1**: Tras un QR validado, una apertura acreditada y el cierre de la puerta, si aún no se ha detectado presencia, el avatar debe permanecer en el umbral (no volver fuera), con la puerta cerrada, símbolo de interrogación y un conteo de espera visible durante `entry_window_seconds` (`room_types.presence_entry_window_seconds`, por defecto 90 s).
- **RF-46.4.2**: Si la presencia se detecta dentro de la ventana, el avatar debe avanzar al interior y la entrada debe consolidarse (aunque el radar confirme después del cierre).
- **RF-46.4.3**: Si la ventana se agota sin presencia, se asume que no entró nadie: el avatar vuelve fuera, la entrada queda sin consolidar y se exige una nueva apertura acreditada para reintentar la entrada.
- **RF-46.4.4**: Mientras la puerta esté abierta con presencia detectada, el avatar espera en el umbral sin contar; al cerrarse la puerta, avanza al interior.
- **RF-46.4.5**: Una entrada sin consolidar no debe mostrar el conteo de salida ni emitir `exit_deadline`.

## RF-47: Verificación y confirmación de salida

### RF-47.1: Precondición de la verificación
- **RF-47.1.1**: La verificación de salida solo puede iniciarse cuando se cumplan como precondición: hubo presencia, la puerta se abrió y después se cerró.
- **RF-47.1.2**: Sin esa secuencia acreditada, la ausencia del radar no debe cerrar la estancia.

### RF-47.2: Espera prudencial tras la ausencia
- **RF-47.2.1**: Detectado el cierre de puerta, si el radar deja de detectar presencia, el sistema debe iniciar un conteo de espera de unos segundos antes de confirmar el vacío.
- **RF-47.2.2**: La duración de la espera debe ser configurable por habitación/tipo, con valor por defecto de 15 segundos (`exit_presence_gap_seconds`, expuesto como `gap_seconds`). **Legacy**: este valor ya **no** gobierna ni la consolidación de entrada ni la guarda de salida; se mantiene por compatibilidad de contrato.
- **RF-47.2.3**: El conteo debe terminar o detenerse en cuanto el radar vuelva a detectar presencia.
- **RF-47.2.4**: La guarda de ausencia sostenida que confirma la salida (`exit_guard_seconds`) debe ser configurable: global mediante `EXIT_ABSENCE_GUARD_SECONDS` (valor por defecto **3 s**) y sobrescribible por habitación mediante `rooms.presence_check_seconds`. La resolución es: override de sala (> 0) → global (> 0) → 3 s.
- **RF-47.2.5**: La guarda de salida (`exit_guard_seconds`, default 3 s) es **independiente** de la ventana de consolidación de entrada (`entry_window_seconds`, `room_types.presence_entry_window_seconds`, default 90 s). `gap_seconds` queda como campo legacy de compatibilidad y no gobierna ninguna de las dos.

### RF-47.3: Cancelación por reaparición de presencia
- **RF-47.3.1**: Si la presencia reaparece antes de agotarse la espera, la verificación debe cancelarse y la habitación debe volver a considerarse ocupada.
- **RF-47.3.2**: La cancelación no debe dejar residuos de estado que impidan una nueva verificación futura.

### RF-47.4: Efectos finales de la salida confirmada
- **RF-47.4.1**: Confirmado el vacío tras la espera, deben ejecutarse los tres efectos: cierre de la estancia, salida del avatar fuera de la habitación y apagado de la luz.
- **RF-47.4.2**: Los efectos deben ser consistentes a nivel de dominio: no puede quedar estancia cerrada con luz encendida ni avatar dentro.
- **RF-47.4.3**: La confirmación de salida no debe depender de que la puerta permanezca en un estado concreto si la secuencia de apertura y cierre ya quedó acreditada.

### RF-47.5: Reset de habitación
- **RF-47.5.1**: La operación de reset de habitación debe limpiar todas las marcas temporales de actividad de puerta y presencia, dejando la habitación lista para una nueva secuencia.
- **RF-47.5.2**: Tras un reset no deben quedar condiciones heredadas que bloqueen la detección de nuevas aperturas y cierres.

## RF-48: Operación de workers

### RF-48.1: Instancia única
- **RF-48.1.1**: Cada worker (exit-scan, overstay-scan, outbox, anomaly-scanner) debe ejecutarse como máximo en una instancia a la vez.
- **RF-48.1.2**: El arranque o reinicio debe terminar los procesos previos, incluidos sus wrappers, antes de lanzar la nueva instancia, sin dejar huérfanos.
- **RF-48.1.3**: anomaly-scanner y overstay-scan deben quedar operativos como parte del arranque normal; su ausencia no puede pasar desapercibida.

### RF-48.2: Visibilidad del estado de los workers
- **RF-48.2.1**: El estado del sistema debe exponer qué workers están corriendo y cuántas instancias de cada uno, de forma consultable.
- **RF-48.2.2**: Una instancia duplicada o ausente debe ser detectable como condición anómala de operación.

### RF-48.3: Separación de responsabilidades de escritura
- **RF-48.3.1**: exit-scan no debe competir en la escritura del estado IoT con el webhook de puerta; su función se limita a disparar o delegar la evaluación, nunca a reescribir el estado de sensores.

### RF-48.4: Idempotencia del reinicio
- **RF-48.4.1**: Reiniciar los workers repetidamente debe converger siempre al mismo estado (una instancia por worker) sin acumular procesos ni efectos duplicados.

## RF-49: Observabilidad y auto-recuperación del panel

### RF-49.1: Resincronización tras pérdida del stream
- **RF-49.1.1**: Si el canal de tiempo real deja de emitir, el panel debe detectar la pérdida y resincronizar el estado real en un tiempo acotado.
- **RF-49.1.2**: La resincronización no debe requerir intervención manual ni recargar la página.
- **RF-49.1.3**: Tras resincronizar, la posición del avatar, la estancia y el estado de sensores mostrados deben corresponder al estado real del backend.

### RF-49.2: Conteo de verificación visible
- **RF-49.2.1**: Mientras exista una verificación activa (de salida o de entrada, RF-46.4), el panel debe mostrar de forma fiable el conteo restante.
- **RF-49.2.2**: El conteo debe reflejar el estado real (inicio, cancelación por reaparición de presencia, confirmación) y no quedar congelado ni mostrarse cuando ya no hay verificación.
- **RF-49.2.3**: El conteo de entrada se ancla al cierre de puerta (`last_close_at`) y usa `entry_window_seconds`; el de salida arranca en el cierre acreditado con la ventana prudencial de RF-64 (20 s) y **se apoya en `exit_deadline`** (`last_absent_since + exit_guard_seconds`) en cuanto el backend lo emite. *(Extendido por RF-64.)*

### RF-49.3: Trazabilidad de la coreografía
- **RF-49.3.1**: Las transiciones de coreografía (umbral, interior, verificación de salida, salida confirmada) deben ser observables y diagnosticables a partir de logs o estado consultable.

### RF-49.4: Convivencia con anomalías informativas
- **RF-49.4.1**: Las anomalías A1–A8 siguen siendo informativas y no pueden bloquear ni alterar la coreografía de entrada/salida, la desactivación del poller ni el cierre de estancia.
- **RF-49.4.2**: Ninguna anomalía puede enmascarar la coreografía ni impedir la confirmación de salida cuando se cumplan las precondiciones de RF-47.1.

## RF-50: Frescura y fiabilidad de la puerta (push Pulsar)

### RF-50.1: Sin listas hardcodeadas
- **RF-50.1.1**: El consumer Pulsar debe resolver los dispositivos que reenvía desde la fuente canónica (`devices` → `pack` → `room`), nunca desde una lista de `external_id` hardcodeada.
- **RF-50.1.2**: Cualquier sensor de cualquier pack asignado (p.ej. PROTO2) debe entrar automáticamente en la ruta de tiempo real al reconciliarse la lista.
- **RF-50.1.3**: La reconciliación de la lista debe ser periódica y no bloquear el bucle de mensajes.

### RF-50.2: Instancia única del consumer
- **RF-50.2.1**: El consumer Pulsar debe tener un único dueño (el unit systemd `cerraduras-pulsar-consumer.service`).
- **RF-50.2.2**: El arranque (`start-all.sh`) no debe lanzar un segundo consumer; debe reiniciar el servicio existente.
- **RF-50.2.3**: La parada (`stop-all.sh`) no debe matar por patrón el proceso gestionado por systemd; debe detenerlo por servicio.
- **RF-50.2.4**: `system-status` debe exponer `instances` real y `healthy` del worker `pulsar-consumer`.

### RF-50.3: Recuperación de eventos tras reconexión
- **RF-50.3.1**: El Reader `messageId=latest` pierde mensajes durante el hueco de reconexión; al (re)conectar debe ejecutarse una resincronización puntual del estado de los sensores rastreados.
- **RF-50.3.2**: La resincronización debe estar limitada en frecuencia (rate-limited) para no consumir cuota ante reconexiones frecuentes.
- **RF-50.3.3**: La resincronización debe reenviar el estado por el mismo pipeline de ingesta (deduplicación incluida).

### RF-50.4: Panel sin degradación permanente
- **RF-50.4.1**: Si el stream SSE se cierra por parte del servidor (p.ej. `max_lifetime` de 30 min), el panel debe reconectar SSE automáticamente con backoff.
- **RF-50.4.2**: El panel no puede quedar en modo polling permanente tras un cierre del servidor.

## RF-51: Poller de presencia bajo demanda (ventanas acotadas)

### RF-51.1: Muestreo solo en ventanas justificadas
- **RF-51.1.1**: El poller de presencia solo consulta Tuya dentro de ventanas con justificación de dominio; en reposo (huésped dentro o habitación vacía) no realiza ninguna llamada.
- **RF-51.1.2**: Al **abrirse la puerta** se inicia la ventana de entrada y debe hacerse un muestreo inmediato, sin esperar al throttle.
- **RF-51.1.3**: La ventana de entrada se mantiene hasta detectar presencia o agotar `entry_window_seconds` (configurable, por defecto 90 s).
- **RF-51.1.4**: Al **cerrarse la puerta con presencia confirmada** (huésped dentro) se detiene el muestreo y se asume presencia hasta la siguiente apertura.
- **RF-51.1.5**: Al **cerrarse la puerta sin presencia** se mantiene el muestreo hasta `exit_check_seconds` (configurable; por defecto `gap_seconds + 10 s`) para decidir si la persona salió o solo se abrió y cerró la puerta.
- **RF-51.1.6**: Al cerrarse la puerta tras un **ciclo de salida acreditado** (una apertura posterior a `entry_confirmed_at`, seguida de cierre) el muestreo **no se detiene** aunque `presence_state` sea `PRESENT`: se mantiene hasta observar `ABSENT` o agotar `exit_check_seconds`. Evita perder el `none` real por una lectura `PRESENT` obsoleta o de un objetivo fuera del radio útil (F44+).

### RF-51.2: Frescura dentro de la ventana
- **RF-51.2.1**: Dentro de una ventana activa, el intervalo entre llamadas a Tuya debe ser el mínimo viable sin saturar cuota (objetivo 2 s), nunca el intervalo lento histórico de 5 s.
- **RF-51.2.2**: La ventana debe respetar el watchdog de captura máxima y el cooldown vigentes (RF-45.3).

### RF-51.3: Configurabilidad
- **RF-51.3.1**: `entry_window_seconds` debe ser configurable por tipo de habitación y exponerse en `/live`.
- **RF-51.3.2**: `exit_check_seconds` debe derivarse de la configuración existente del gap de salida y exponerse en `/live`.

## RF-52: Semántica de calibración y detección de presencia

### RF-52.1: `far_detection` es configuración, no señal
- **RF-52.1.1**: `far_detection` (radio de detección, cm) no puede traducirse por sí mismo en `ABSENT`; la regla heredada `far_detection ≤ 1 → ABSENT` queda eliminada del pipeline de producción.
- **RF-52.1.2**: Un payload que solo contenga `far_detection` no debe generar un evento de presencia; se considera no-op.

### RF-52.2: Presencia decidida por `presence_state`
- **RF-52.2.1**: La presencia efectiva se decide exclusivamente por `presence_state`: `presence` o `move` → `PRESENT`; `none` → `ABSENT` (RF-43, 24G V3 incluido).

### RF-52.3: Calibración de rango corto
- **RF-52.3.1**: El panel debe permitir fijar radio (`far_detection`, respetando `dp_caps`) y sensibilidad (`sensitivity`), persistiéndolo por dispositivo/habitación.
- **RF-52.3.2**: Para detección ágil en rango corto (~1 m) con corte eficaz al salir del rango, se usará el menor radio del rango del dispositivo (paso 75 cm en 24G V3) y sensibilidad máxima.
- **RF-52.3.3**: Si el firmware del dispositivo impone un radio mínimo superior (p.ej. el 24G V3 rechaza 75 cm y su mínimo efectivo es 150 cm), se usará ese mínimo con sensibilidad máxima y se documentará la limitación.

### RF-52.4: Prueba de paseo y DP de distancia no fiable
- **RF-52.4.1**: El panel debe ofrecer un modo **prueba de paseo** guiado que muestre en vivo `presence_state` mientras el técnico se coloca en el límite deseado y luego se aleja, para elegir empíricamente `far_detection` (respetando `dp_caps`; mínimo efectivo 150 cm en 24G V3) y `sensitivity`.
- **RF-52.4.2**: El modo prueba de paseo aplica los cambios en vivo (`persist:false`) y solo persiste el snapshot con la acción explícita de guardar; debe respetar el cooldown de cuota de la calibración.
- **RF-52.4.3**: El 24G V3 declara `target_dis_closest` pero **no reporta distancia utilizable** (siempre 0). Ninguna decisión de presencia puede basarse en ese DP ni prometerse umbrales métricos por distancia con este modelo.

# Fase 47: Diagnóstico de latencia end-to-end, robustez de recepción Tuya y arranque consistente

## RF-53: Medición de latencia end-to-end sin consumo de cuota

### RF-53.1: Sonda de latencia medible
- **RF-53.1.1**: Debe existir una sonda que, para cada cambio observable de estado de sensor (`presence_events` y `access_events`), registre: el sello del dispositivo (`tuya_t`), `occurred_at`, `received_at`, el `server_ts` del evento SSE y el instante físico marcado por el operador.
- **RF-53.1.2**: La sonda debe poder marcar eventos físicos (p. ej. `PUERTA_ABRE`, `DELANTE_SENSOR`, `ALEJO`) para comparar el instante real con el de llegada.
- **RF-53.1.3**: La salida debe permitir calcular, por evento, los tramos `físico→dispositivo`, `dispositivo→BD`, `BD→SSE` y total.

### RF-53.2: Sin consumo de cuota IoT Core
- **RF-53.2.1**: La sonda no debe realizar ninguna llamada a la API de Tuya (IoT Core); solo lee SSE y base de datos.
- **RF-53.2.2**: La atribución sensor vs. Tuya vs. panel no puede depender de sondeos REST a Tuya.

### RF-53.3: Grupo de control con el sensor de puerta
- **RF-53.3.1**: El sensor de puerta (`PROXIMITY`) actúa como grupo de control al compartir el mismo camino Tuya (Message Service → consumer → webhook → BD → SSE) y tener un instante físico observable.
- **RF-53.3.2**: Si la puerta reporta en ~segundos y la presencia tarda un orden de magnitud más, el retardo se atribuye al sensor de presencia; si ambos tardan igual, la causa está en Tuya o en el panel.

## RF-54: Salud y auto-recuperación del consumer Pulsar

### RF-54.1: Reconexión rápida acotada
- **RF-54.1.1**: La reconexión base del consumer debe ser ≤1 s, conservando el backoff exponencial hasta 60 s ante fallos persistentes.
- **RF-54.1.2**: El `jitter` debe mantenerse para no sincronizar reintentos.

### RF-54.2: Resync según hueco real
- **RF-54.2.1**: El resync al (re)conectar debe ejecutarse cuando el hueco de conexión haya sido real (duración registrada), no cuando es un parpadeo, sin el bloqueo ciego de 20 s.
- **RF-54.2.2**: El resync sigue reenviando por el pipeline de ingesta (deduplicación incluida).

### RF-54.3: Watchdog de silencio del consumer
- **RF-54.3.1**: Si existen devices rastreados y no se recibe ningún mensaje del WS durante un umbral configurable, el consumer debe forzar la reconexión.
- **RF-54.3.2**: El watchdog no debe dispararse cuando no hay devices rastreados.

### RF-54.4: Observabilidad
- **RF-54.4.1**: El consumer debe registrar la latencia de recepción (`recv - tuya_t`) en milisegundos.
- **RF-54.4.2**: El consumer debe exponer su salud (`connected`, `last_msg_at`) en un fichero de estado legible sin endpoint nuevo.

### RF-54.5: Sin cuota
- **RF-54.5.1**: Ninguna de estas mejoras puede consumir cuota de IoT Core (el Message Service es un canal distinto).

## RF-55: Arranque consistente (sin divergencia de workers)

### RF-55.1: Fuente única del número de workers
- **RF-55.1.1**: El número de workers del API (16) no puede divergir entre `start-all.sh` y `cerraduras-api.service`.
- **RF-55.1.2**: El fallback manual de `start-all.sh` debe usar exactamente los mismos valores que los units systemd.

### RF-55.2: Verificación post-arranque
- **RF-55.2.1**: `start-all.sh` debe comprobar tras el arranque que el pool del API coincide con el esperado y avisar (sin abortar) si no.
- **RF-55.3.1**: El cambio no debe reintroducir la degradación del SSE de F46 (pool agotado por SSE zombie).

## RF-56: Latencia del mecanismo de puerta (sin reuso de TLS)

### RF-56.1: Medición en firmware
- **RF-56.1.1**: El firmware debe registrar el tiempo desde el encolado del QR (callback USB) hasta el inicio del POST (`scan→post`) y el tiempo del POST (`postMs`), para separar espera de bucle de handshake.
- **RF-56.1.2**: La medición debe ser observable por el monitor serie.

### RF-56.2: Prioridad del QR
- **RF-56.2.1**: Con un QR pendiente, el bucle no debe iniciar tareas TLS de mantenimiento (health/heartbeat/announce) que retrasen la validación.
- **RF-56.2.2**: El fix debe ser lógica de bucle, sin cambios en la configuración TLS.

### RF-56.3: No reintroducir reuso de TLS
- **RF-56.3.1**: No se debe habilitar `setReuse(true)` sobre el cliente TLS compartido si puede reintroducir cuelgues.
- **RF-56.3.2**: Si tras medir el handshake sigue siendo dominante, cualquier alternativa se decide con el operador y sin reuso de TLS.

### RF-56.4: Keep-alive TLS con salvaguardas
- **RF-56.4.1**: El firmware puede reutilizar la conexión TLS (keep-alive) para evitar el handshake por petición, **con estas salvaguardas obligatorias**: timeout de socket corto (≤4 s), cierre de la conexión si el hueco entre peticiones supera el umbral (≤60 s), y reintento único con conexión nueva en el path de QR.
- **RF-56.4.2**: Si se acumulan fallos consecutivos con la conexión reutilizada (≥3), el firmware debe desactivar el keep-alive en caliente y volver al modo de conexión nueva.
- **RF-56.4.3**: El servidor debe mantener la conexión el tiempo suficiente para cubrir el intervalo de heartbeat del dispositivo (Apache `KeepAliveTimeout` > intervalo de heartbeat).
- **RF-56.4.4**: El cambio no debe exponer el tráfico en claro: se mantiene HTTPS.

## RF-57: Credibilidad de presencia por contexto

### RF-57.1: Presencia con contexto (v2)
- **RF-57.1.1**: El valor crudo `move` de `presence_state` **no** debe contar como `PRESENT` por sí solo: en los sensores 24G su alcance no respeta `far_detection` y dispara desde el pasillo/exterior.
- **RF-57.1.2 (entrada en curso)**: una transición a `PRESENT` (`presence` o `move`) es creíble si hay una **apertura reciente** y la entrada **aún no está confirmada** (`entry_confirmed_at IS NULL`), dentro de `presence_entry_window_seconds`.
- **RF-57.1.3 (huésped dentro)**: también es creíble si hay **estancia confirmada** y **ninguna apertura posterior** a la confirmación (`last_open_at < entry_confirmed_at`). Una apertura posterior (ciclo de salida) **invalida** el contexto: la presencia de pasillo no re-afirma el estado.
- **RF-57.1.4**: `presence` y `move` comparten la misma regla de credibilidad; `ABSENT` (`none`) siempre se aplica.

### RF-57.2: Contención por contexto
- **RF-57.2.1**: En una habitación sin estancia activa y sin ventana de entrada (FREE), ninguna transición a `PRESENT` debe alterar el estado IoT ni el panel; se audita como `no_context`.
- **RF-57.2.2**: Ningún evento de presencia **descartado** (`applied = 0`) debe llegar a la coreografía del panel: `/live` y el stream SSE solo exponen eventos aplicados en `recent_presence`.

### RF-57.3: Trazabilidad
- **RF-57.3.1**: Los descartes por contexto deben quedar auditados en `presence_events.discard_reason = 'no_context'` (misma transacción, sin pérdida de evidencia).
- **RF-57.3.2**: La decisión debe ser lógica pura y testeable sin hardware ni cuota Tuya.

### RF-57.4: No regresión de entrada/salida
- **RF-57.4.1**: La entrada (QR + apertura + presencia) debe seguir consolidándose de forma ágil dentro de la ventana.
- **RF-57.4.2**: La salida (`none` + ciclo acreditado + CLOSED) no debe verse afectada por `move` de pasillo.
- **RF-57.4.3**: El cambio no debe consumir cuota Tuya (opera sobre el push).

### RF-57.5: Latencia percibida de la puerta (panel)
- **RF-57.5.1**: ~~El panel debe mostrar la puerta como abierta desde el **evento de apertura del relé** (`access_events` `OPEN` OK, ~instantáneo) hasta que el magneto Tuya confirme un `CLOSED` posterior, con timeout de seguridad (12 s).~~ **SUPERSEDED por RF-63.1** (F56): el comando del relé no debe abrir la puerta del croquis; ver Fase 56.
- **RF-57.5.2**: La animación no debe contradecir el estado real: si llega el `CLOSED` del magneto, la puerta vuelve a cerrada. (Reforzado por RF-63.)

# Fase 50: Estado real del SWITCH por push y robustez del consumer Pulsar

## RF-58: Rastreo push del SWITCH sin cuota

### RF-58.1: El SWITCH se rastrea por push
- **RF-58.1.1**: El consumer Pulsar debe rastrear también los devices `kind = SWITCH` (`TRACKED_KINDS` los incluye) y reenviar su push crudo al webhook, para conocer el estado real de la luz (Bug 2) sin depender de comandos.
- **RF-58.1.2**: El resync REST (`GET /devices/{id}/status`) **no** debe sondear el SWITCH (`RESYNC_KINDS = PROXIMITY, PRESENCE`): el estado llega por push y no debe consumir cuota IoT Core.
- **RF-58.1.3**: El `TuyaSensorIngress` debe extraer el DP `switch` o `switch_1` (case-insensitive) y persistir `switch_state` (`ON`/`OFF`) y `switch_state_at` en `devices.meta_json`, devolviendo un no-op auditable para no alterar el pipeline de puerta/presencia.
- **RF-58.1.4**: `/live` y el SSE deben exponer el estado real en `switch_state.state` (`UNKNOWN` si aún no hay push) y `switch_state.state_at`, de forma aditiva.

### RF-58.2: Robustez de recepción del consumer
- **RF-58.2.1**: El watchdog de silencio debe ser un backstop largo (default 15 min, `CONSUMER_SILENCE_MS` configurable): el ping proactivo de 30 s detecta sockets muertos y el silencio en reposo (packs solo-puerta) es legítimo. Un umbral corto provocaba churn de reconexión y huecos donde se perdían eventos de puerta (Bug 5).
- **RF-58.2.2**: Un `error` del WS (p. ej. DNS `getaddrinfo EAI_AGAIN`) debe reprogramar la reconexión aunque no llegue `close`, con guarda anti-dobles-timers y manteniendo el backoff exponencial base 1 s.
- **RF-58.2.3**: El fichero de estado del consumer debe exponer `last_pong_at` (aditivo) como observabilidad; el `pong` **no** debe forzar reconexión.

### RF-58.3: No pérdida de push sin sala (N10)
- **RF-58.3.1**: Si un device Tuya no resuelve a sala, el ingress debe devolver un no-op con `discard_reason='room_not_found'` (logueando `dev`/`kind`) en vez de dejar fluir `room_id = null`; el webhook debe responder **202** y no 500.
- **RF-58.3.2**: Una `NotFoundException` en `processEvent` (p. ej. sala inexistente) debe responder 202 `{accepted:false, discard_reason:'room_not_found'}`. El 500 se reserva para errores inesperados.

---

# Fase 51: Ciclo de vida del QR de huésped — llegada + estancia (Bug 4)

**Motivo**: el QR de huésped se sellaba con `room_type.qr_usage_window_minutes` (p. ej. 30 min)
contado desde la emisión. Un huésped que tardaba en llegar más de esa ventana no podía entrar, y
como el token HMAC no se puede re-firmar, no había forma de alargarlo sin reimprimir. Se define un
ciclo de vida en DOS ventanas consecutivas.

## RF-59: Doble ventana de validez del QR de huésped

### RF-59.1: Ventana de LLEGADA
- **RF-59.1.1**: El QR de huésped es válido desde su emisión hasta el **primer escaneo**, durante
  una ventana global `QR_ARRIVAL_WINDOW_MINUTES` (default **15** min), común a todas las
  habitaciones (no depende del `room_type`).
- **RF-59.1.2**: Si el primer escaneo llega con la ventana de llegada agotada, la validación
  responde **403 `qr_expired`** con detalle `{"window":"arrival"}`.

### RF-59.2: Ventana de USO (estancia, multi-uso)
- **RF-59.2.1**: En el primer escaneo válido el QR pasa a estado **EN USO** (`first_used_at` queda
  fijado) y es válido hasta `first_used_at + stays.duracion_minutos`.
- **RF-59.2.2**: Durante esa ventana el QR permite **reentradas** (mismo stay), sin exigir que el
  stay siga `OCCUPIED` por la marca de uso; el estado del stay sigue validándose
  (`RESERVED | OCCUPIED`).
- **RF-59.2.3**: Agotada la ventana de uso, la validación responde **403 `qr_expired`** con
  detalle `{"window":"usage"}`.
- **RF-59.2.4**: El primer uso se reclama de forma **atómica** (`UPDATE ... WHERE consumed_at IS
  NULL`): solo un llamador concurrente gana y fija `valid_until`.

### RF-59.3: Sello del token HMAC
- **RF-59.3.1**: Como el token no se puede re-firmar, al emitir se sella
  `exp = emisión + (QR_ARRIVAL_WINDOW_MINUTES + duracion_minutos)`, cubriendo ambas ventanas.
- **RF-59.3.2**: `room_type.qr_usage_window_minutes` queda **deprecado** para el QR de huésped:
  no interviene en el sello ni en la validación.

### RF-59.4: Compatibilidad y auditoría
- **RF-59.4.1**: `consumed_at` se conserva como marca del **primer uso** (compatibilidad y
  auditoría), sincronizada con `first_used_at`.
- **RF-59.4.2**: `qr_credentials` incorpora `first_used_at DATETIME(3) NULL` y
  `valid_until DATETIME(3) NULL` (migración `0114_qr_arrival_window.sql`, con backfill idempotente
  desde `consumed_at` y `stays.duracion_minutos`).
- **RF-59.4.3**: El código de error `qr_expired` se mantiene estable; `qr_already_used` deja de
  emitirse en el flujo de huésped.

### RF-59.5: Panel (`qr_status`)
- **RF-59.5.1**: `expired` se recalcula según la ventana vigente (llegada si no hay uso; uso si
  ya se usó).
- **RF-59.5.2**: `qr_status` expone de forma **aditiva** `first_used_at`, `valid_until`,
  `arrival_deadline` e `in_use`, manteniendo `consumed` por compatibilidad.

---

# Fase 52: Cola muerta del outbox (N6)

**Motivo**: los mensajes veneno del `outbox_vb6` (4xx del bridge WS-VB6, p. ej.
`ApiException(client_error) ... HTTP 422`) acababan en `status='FAILED'` con `attempts>=20`.
`GET /health/deep` los contaba como `outbox_failed` y el sistema quedaba **`degraded` para
siempre**, aunque esos mensajes nunca serán aceptados. La cola muerta los hace visibles sin
degradar permanentemente el servicio.

## RF-60: Cola muerta (dead-letter) del outbox WS-VB6

### RF-60.1: Estado terminal `DEAD`
- **RF-60.1.1**: El enum `outbox_vb6.status` incorpora el valor `DEAD`
  (`ENUM('PENDING','SENDING','SENT','FAILED','DEAD')`, migración `0115_outbox_dead_letter.sql`).
- **RF-60.1.2**: `markPermanentlyFailed()` (4xx del bridge) mueve el item a `'DEAD'`.
- **RF-60.1.3**: `markFailed()` mueve a `'DEAD'` cuando `nextAttempts >= 20`; por debajo de ese
  techo sigue reintentando con `status='PENDING'`.
- **RF-60.1.4**: Los items `DEAD` **no** se reintentan automáticamente (`fetchDue` solo procesa
  `PENDING`).

### RF-60.2: Reclasificación idempotente de venenos
- **RF-60.2.1**: La migración `0115` reclasifica a `DEAD` los items existentes con
  `status='FAILED' AND attempts >= 20 AND last_error LIKE '%client_error%'`.
- **RF-60.2.2**: Tanto el `MODIFY` del enum como el `UPDATE` son idempotentes/repetibles.

### RF-60.3: Reintento manual
- **RF-60.3.1**: `POST /admin/outbox/{id}/retry` acepta cualquier estado (`PENDING`, `FAILED` o
  `DEAD`) y reinicia `status='PENDING'`, `attempts=0`, `last_error=NULL`.
- **RF-60.3.2**: `scheduleRetry($idempotencyKey)` permite reencolar también `DEAD`
  (`status IN ('PENDING','FAILED','DEAD')`).

### RF-60.4: Observabilidad sin degradar
- **RF-60.4.1**: `GET /health/deep` mantiene `outbox_failed` como COUNT de `FAILED` con
  `updated_at < NOW() - INTERVAL 1 HOUR` (reintentables) y **degrada** si `> 0`.
- **RF-60.4.2**: `GET /health/deep` añade `outbox_dead` con `count` de `DEAD` y
  `status='ok'` si `0` / `'warning'` si `> 0`, sin alterar `allOk` (informativo, **no** degrada).
- **RF-60.4.3**: El contrato de `/health/deep` es aditivo: no se rompe la semántica previa.
- **RF-60.4.4**: El panel de administración puede listar/reintentar los items `DEAD`
  (resumen de estados incluye `dead`).

---

# Fase 54: Batería de aceptación E2E (BLOCK 42)

**Motivo**: la suite cubre cada pieza por separado (unitarias y bloques por fase), pero no existía
una prueba que recorriera el **ciclo de vida completo de un huésped** encadenando los endpoints
reales con los simulados `/sim/*`. Una regresión de integración (p. ej. que la salida F49 no
dispare tras una entrada F42, o que el QR de F51 no transicione RESERVED→OCCUPIED antes de la
coreografía) podía pasar desapercibida aunque cada bloque aislado siguiera en verde.

**Sala de banco**: PROTO2 (`rooms.id=12`, `code='PROTO2'`, pack `305`, RPI `a0e549858428`,
`room_type` STANDARD con franja RENTABLE 24/7).

## RF-61: Batería de aceptación end-to-end determinista (BLOCK 42)

### RF-61.1: Objetivo y alcance
- **RF-61.1.1**: debe existir un único bloque secuencial de aceptación (`BLOCK 42` en
  `api/bin/run-tests.sh`) que recorra el ciclo completo de un huésped sobre PROTO2, compartiendo
  el estado (`stay_id`, `jti`, `qr_text`) entre pasos.
- **RF-61.1.2**: el ciclo mínimo es: emisión de QR (crea stay `RESERVED`) → validación de QR +
  apertura → entrada simulada → consolidación de `entry_confirmed_at` → salida simulada →
  `exit_deadline` → confirmación de salida por el worker `exit-scan` → cierre de la estancia.
- **RF-61.1.3**: cada paso asertará tanto la respuesta HTTP como el estado observable en
  `GET /api/v1/rooms/12/live` y/o la BD (`stays`, `qr_credentials`, `iot_sessions`,
  `access_events`).
- **RF-61.1.4**: el bloque es el último de la suite (tras `BLOCK 41`) y no altera la semántica de
  los bloques 1–41.

### RF-61.2: Determinismo, sin hardware y sin cuota
- **RF-61.2.1**: el bloque no depende de hardware físico: la puerta y la presencia se inyectan con
  `POST /sim/rooms/12/door` y `POST /sim/rooms/12/presence` (`provider=SIMULATED`).
- **RF-61.2.2**: el bloque no consume cuota Tuya/IoT Core: con `rooms.simulated_override=1`,
  `LockGatewayFactory` resuelve `SimulatedLockGateway` (no acciona el relé real) y
  `SensorIngressFactory` resuelve el ingress simulado; no se invoca la nube ni el poller.
- **RF-61.2.3**: las esperas son acotadas y con sondeo (poll con timeout), no `sleep` fijos
  arbitrarios; el bloque no queda colgado si una precondición no se cumple.

### RF-61.3: Precondiciones y SKIP explicativo
- **RF-61.3.1**: si falta el servidor HTTP, alguna de las claves `SIM-CLIENT`, `VB6-MAIN`,
  `RPI-DEV` o `ADMIN-CLI`, o el acceso a BD, el bloque completo se marca **SKIP** con motivo
  explícito (nunca FAIL).
- **RF-61.3.2**: si PROTO2 no tiene un **pack con dispositivo `RPI` resoluble**, se hace SKIP del
  bloque con mensaje.
- **RF-61.3.3**: si `POST /api/v1/qr` no devuelve `201` (p. ej. `409 room_busy` o
  `422 slot_not_rentable`), se hace SKIP del flujo completo, no FAIL.
- **RF-61.3.4**: si no hay ningún worker `exit-scan` en ejecución, el bloque arranca uno propio y
  lo detiene en el cleanup.

### RF-61.4: Idempotencia y limpieza
- **RF-61.4.1**: el bloque es repetible: al inicio normaliza PROTO2 (cierra estancias activas,
  limpia `iot_sessions`/`presence_events`, fija `simulated_override=1` y `presence_check_seconds=5`)
  y usa `POST /dashboard-api/rooms/reset` como reset determinista.
- **RF-61.4.2**: al terminar (éxito o fallo) restaura `simulated_override` y
  `presence_check_seconds` al valor previo, cierra su estancia, borra su `iot_sessions`/
  `presence_events`, deja la sala en `FREE` sin `cooldown_until` y mata solo el `exit-scan` que él
  haya arrancado.
- **RF-61.4.3**: las claves de idempotencia se generan por ejecución (`e2e-f54-qr-…-$(date +%s)`,
  `e2e-f54-close-…-$(date +%s)`) para permitir repetición sin colisiones.
- **RF-61.4.4**: se preservan `access_events` y `qr_credentials` como auditoría (patrón `BLOCK 22`).

### RF-61.5: Trazabilidad
- **RF-61.5.1**: el bloque se documenta en `AGENTS.md` (tabla de fases → runner) como
  `F54 / BLOCK 42`.
- **RF-61.5.2**: cada aserción indica el requisito que cubre (F51 para el ciclo de QR, F42 para la
  ventana de entrada, F49/RF-47 para la salida, F41 para la atomicidad/dedup).
- **RF-61.5.3**: el bloque no introduce cambios de contrato de API (ver `contracts.md`, Fase 54).

### RF-61.6: No regresión
- **RF-61.6.1**: `bash bin/run-tests.sh` termina con **0 failures**; el nuevo bloque solo añade
  PASS o SKIP.
- **RF-61.6.2**: el bloque no degrada `health/deep` por su cuenta más allá del efecto real de
  `POST /stays/{id}/close` (encola `stay.closed` en `outbox_vb6`).

---

# Fase 55: Panel de aceptación manual `/pruebas` (dev tool)

**Motivo**: la batería E2E (F54/BLOCK 42) es automática y determinista, pero las pruebas que
requieren hardware real (escaneo físico del QR, apertura del relé, sensor de puerta, presencia
24G, switch) deben ejecutarse a mano. Faltaba una herramienta de campo para recorrerlas, anotar el
resultado de cada una y guardar corridas comparables hasta que todo quede en verde.

## RF-62: Panel de aceptación manual

### RF-62.1: Página y catálogo
- **RF-62.1.1**: debe existir una página pública (`GET /pruebas`, sin auth, coherente con
  `/dashboard` y `/simula`) que liste las **53 pruebas** del protocolo manual de PROTO2.
- **RF-62.1.2**: el catálogo vive versionado en `api/public/assets/acceptance-tests.json` con
  `blocks` y `tests` (campos `id`, `block`, `type`, `title`, `action`, `expected`, `evidence`);
  la página lo carga con `fetch` y muestra un estado de error si falta o está malformado.
- **RF-62.1.3**: cada prueba es marcable como **PASS / FAIL / N/A / Pendiente** con notas libres;
  `N/A` exige nota por defecto.

### RF-62.2: Progreso y navegación
- **RF-62.2.1**: la UI muestra el progreso global (contadores por estado y porcentaje), la tira de
  celdas por prueba, el bloque actual y la posición (`N/53`).
- **RF-62.2.2**: existen "siguiente pendiente", navegación anterior/siguiente, índice por bloques
  y salto directo a una prueba.
- **RF-62.2.3**: el estado se distingue **nunca solo por color** (icono + etiqueta + forma/patrón).
- **RF-62.2.4**: la página es usable en móvil (objetivos táctiles grandes, barra de veredictos fija)
  y en escritorio (índice lateral + detalle).

### RF-62.3: Captura de estado y criterio de cierre
- **RF-62.3.1**: cada prueba ofrece **📸 Capturar estado**, que adjunta a esa prueba un snapshot de
  `GET /api/v1/rooms/<room>/live` y `GET /api/v1/health/deep` (con `captured_at` y errores si son
  parciales).
- **RF-62.3.2**: el banner **TODO EN VERDE** aparece solo cuando `pending=0` y `fail=0`; por defecto
  `N/A` cuenta como verde (`config.naCountsAsGreen=true`), con modo estricto alternativo.

### RF-62.4: Persistencia y corridas
- **RF-62.4.1**: las corridas se guardan en `api/run/acceptance/<run-id>.json` (fuera de git) a
  través de `POST /dashboard-api/acceptance/save`; `run_id` saneado por whitelist
  `^[A-Za-z0-9_-]{1,64}$` y escritura atómica.
- **RF-62.4.2**: `GET /dashboard-api/acceptance/list` lista las corridas (metadatos y resumen) y
  `GET /dashboard-api/acceptance/get?id=` devuelve una corrida completa.
- **RF-62.4.3**: `DELETE /dashboard-api/acceptance/delete?id=` borra una corrida.
- **RF-62.4.4**: la UI autoguarda (debounce + indicador), permite reanudar una corrida en curso,
  cargar una anterior, exportar JSON/Markdown e imprimir.

### RF-62.5: No regresión
- **RF-62.5.1**: los endpoints existentes no cambian de contrato; las rutas nuevas son aditivas.
- **RF-62.5.2**: `bash bin/run-tests.sh` termina con **0 failures** con el nuevo `BLOCK 43`.
- **RF-62.5.3**: la lógica pura se cubre con `tests/Unit/acceptance-logic.test.js` (sin DOM/red/BD).

# Fase 56: La puerta del croquis sigue al sensor físico (Bug del panel)

**Motivo**: al escanear un QR válido, el panel abría la puerta del croquis en el mismo instante
del comando al relé (`access_events` `OPEN` OK), 5–7 s antes de que la puerta se abriera de
verdad (magneto `PROXIMITY OPEN`). El comando del relé no es apertura física: solo libera el
pestillo. Esto revoca la decisión de RF-57.5.1 (F48/TSK-F48-05).

## RF-63: Puerta visual = evidencia física

### RF-63.1: Al escanear el QR solo cambia el pestillo
- **RF-63.1.1**: al validar un QR, el croquis debe mantener la puerta **cerrada**; el único
  cambio visual de acceso es el **pestillo en verde** (y el toast de acceso concedido).
- **RF-63.1.2**: el comando de apertura (`access_events` `OPEN` OK) **no** debe alterar el
  estado visual de la puerta (arco/hoja) ni encender la bombilla por sí mismo.

### RF-63.2: La puerta se abre con el sensor de puerta
- **RF-63.2.1**: la puerta del croquis se abre **únicamente** con evidencia física:
  `iot_session.door_state = OPEN` (evento `PROXIMITY OPEN` aplicado) o el pulso anti-colapso
  derivado de un `PROXIMITY OPEN` real reciente (`DOOR_PULSE_HOLD_MS = 1200 ms`), que cubre
  `OPEN`+`CLOSED` colapsados en el mismo ciclo SSE.
- **RF-63.2.2**: la puerta vuelve a cerrada con `PROXIMITY CLOSED` (o al expirar el pulso si
  no llega el `CLOSED`).

### RF-63.3: Sin regresiones ni cuota
- **RF-63.3.1**: no cambian contratos de API (`/live`, SSE, `recent_events`, `recent_presence`),
  ni la coreografía del monigote, ni la regla de salida, ni las anomalías.
- **RF-63.3.2**: la decisión visual es una **función pura** testeable sin DOM/red/BD.
- **RF-63.3.3**: no consume cuota Tuya (opera sobre el push y el SSE existentes).
- **RF-63.3.4**: la regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

# Fase 57: Verificación de salida visible y coherente (Bug del panel)

**Motivo**: con el huésped dentro, al abrir y cerrar la puerta el panel se quedaba 4–5 s sin
reaccionar (sin timer) y después saltaba de dentro a verificando/fuera. Causas: el conteo de
salida solo existía si ya había `exit_deadline` (es decir, `presence = ABSENT`), y la ventana
interna esperaba un `PRESENT` fresco con un hold corto (6 s) que el radar (4–8 s entre eventos,
13–40 s para reportar ausencia) no cubría.

## RF-64: Ventana de verificación de salida visible

### RF-64.1: La verificación arranca al cerrar
- **RF-64.1.1**: tras un cierre de puerta con ciclo de salida acreditado (apertura posterior a
  `entry_confirmed_at`), el monigote debe pasar **inmediatamente** al umbral con `?`.
- **RF-64.1.2**: durante toda la ventana debe verse un **timer encima de la cabeza** del
  monigote, con independencia de que `presence_state` sea `PRESENT`, `ABSENT` o `UNKNOWN`.

### RF-64.2: Ventana prudencial
- **RF-64.2.1**: la ventana dura **20 s** por defecto, anclada en `last_close_at`
  (`DEFAULT_EXIT_VERIFY_SECONDS` en `assets/choreography.js`), nunca menos que
  `exit_guard_seconds + 3` para no contradecir guardas mayores por sala.
- **RF-64.2.2**: si durante la ventana llega un `PRESENT` nuevo tras el cierre, el `?` se
  mantiene hasta agotar la ventana (espera prudencial completa) y solo entonces el monigote
  vuelve dentro.
- **RF-64.2.3**: si la ventana se agota sin ausencia confirmada (presencia o desconocido), la
  verificación se cancela y el monigote vuelve dentro (`DENTRO`), sin residuos de episodio.

### RF-64.3: La ausencia corta la verificación
- **RF-64.3.1**: cuando el backend emite `exit_deadline` (`last_absent_since + exit_guard_seconds`),
  el timer pasa a ese deadline (manda sobre la ventana local).
- **RF-64.3.2**: al confirmar el dominio la salida (`stay.status = EXITED`), el timer se corta y
  el monigote sale fuera (`SALIDA_CONFIRMADA`); no se inventa la confirmación en el cliente.

### RF-64.4: Sin regresiones ni cuota
- **RF-64.4.1**: la verificación de **entrada** (`VERIFICANDO_ENTRADA`, RF-46.4) no cambia;
  tampoco la puerta/pestillo (RF-63), la luz, las anomalías ni la regla de salida del backend.
- **RF-64.4.2**: no cambian contratos de API; la lógica nueva es **pura y testeable** sin
  DOM/red/BD; no consume cuota Tuya.
- **RF-64.4.3**: la regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

# Fase 58: Orden por milisegundos de los eventos de sensor (Bug del panel)

**Motivo**: con el huésped dentro, al abrir y cerrar la puerta, el croquis mostraba a veces el
cierre 4–5 s tarde. El pipeline es rápido (0,1–1,3 s) y el panel pinta de `door_state`; la causa
es que Tuya entrega el sello del dispositivo en milisegundos (`status[].t`) pero el pipeline lo
**truncaba a segundos** y comparaba a segundos, por lo que OPEN+CLOSED del mismo segundo se
ordenaban por llegada/lock (no por ocurrencia) y el OPEN podía aplicarse **después** del CLOSED,
dejando `door_state=OPEN` tras un cierre físico hasta el siguiente evento (3–5 s).

## RF-65: Orden por ocurrencia con precisión de milisegundos

### RF-65.1: Conservación del sello del dispositivo
- **RF-65.1.1**: `occurred_at` de un evento real de Tuya debe conservar los milisegundos del
  sello `status[].t` (13 dígitos); un sello en segundos (10 dígitos) se acepta como fallback.
- **RF-65.1.2**: `presence_events.occurred_at` e `iot_sessions.last_door_event_at` /
  `last_presence_event_at` (ya `DATETIME(3)`) deben almacenar la fracción; sin migración.

### RF-65.2: Decisión por ms
- **RF-65.2.1**: `SensorEventDecision::decide()` debe comparar `occurred_at` en **milisegundos**:
  un evento con ms anterior al último aplicado del mismo sensor es `stale` aunque esté en el
  mismo segundo (p. ej. OPEN llegado tarde tras CLOSED).
- **RF-65.2.2**: El `fingerprint` lógico (`sha1(room|sensor|value|segundo)`) se mantiene a
  segundos para conservar la idempotencia de reenvíos; la igualdad de ms + mismo valor sigue
  siendo `duplicate`.
- **RF-65.2.3**: Sellos convertidos a MySQL (auditoría y estado de sesión) deben preservar la
  fracción; los parsers aceptan ISO-8601 con `.sss`.

### RF-65.3: No regresión
- **RF-65.3.1**: No cambian contratos de forma, rutas, códigos ni la lógica de puerta/presencia,
  la coreografía del panel (F56/F57), la regla de salida, la luz ni las anomalías.
- **RF-65.3.2**: Los eventos simulados (`/sim/*`, `provider=SIMULATED`) y las estancias no se
  ven afectados; la lógica es **pura y testeable**.
- **RF-65.3.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**,
  con un caso nuevo que reproduce la llegada invertida del mismo segundo.

# Fase 59: Un QR nuevo limpia el ciclo anterior (Bug del panel)

**Motivo**: tras una prueba completa (salida confirmada, monigote fuera), al generar un nuevo QR
el monigote saltaba dentro. La salida deja `rooms.cooldown_until = +20 s` (anti-reentrada) y
marcas IoT del ciclo anterior; la creación de QR (`/dashboard-api/qr-test/create` y la emisión
real `POST /api/v1/qr`) **no limpiaba** ni el cooldown ni el estado IoT. La coreografía evalúa
`cooldown && (OCCUPIED || RESERVED)` antes del grupo QR → `ANTI_REENTRADA` (monigote `INSIDE`).
Además, tras una salida el panel no muestra QR activo (`qr_status` solo considera estancias
RESERVED/OCCUPIED), por lo que el único botón visible es "➕ Crear QR": la UI empujaba a la ruta
sin reset.

## RF-66: La emisión de un QR nuevo parte de un ciclo limpio

### RF-66.1: Limpieza al crear/emitir
- **RF-66.1.1**: Al crear un QR nuevo (panel de pruebas `POST /dashboard-api/qr-test/create` y
  emisión real `POST /api/v1/qr`), la habitación debe quedar sin cooldown heredado
  (`rooms.cooldown_until = NULL`).
- **RF-66.1.2**: El estado IoT heredado del ciclo anterior debe quedar neutro:
  `door_state`/`presence_state = UNKNOWN` y `last_open_at`, `last_close_at`,
  `last_absent_since`, `last_door_event_at`, `last_presence_event_at`, `last_door_value` y
  `last_presence_value` a `NULL`. La limpieza es **idempotente** y compartida por ambos flujos.
- **RF-66.1.3**: No se crean/alteran estancias, deudas ni credenciales por la limpieza; cada
  flujo conserva sus guardas (`404`/`409`/`422` en el panel de pruebas, `room_busy` en la
  emisión real) y su respuesta sin cambios de forma.

### RF-66.2: Efecto en panel y validación
- **RF-66.2.1**: Tras generar un QR nuevo no debe mostrarse `ANTI_REENTRADA` por el ciclo
  anterior; el panel debe representar el estado del QR nuevo (p. ej. `QR_DISPONIBLE`, fuera).
- **RF-66.2.2**: El QR nuevo debe poder escanearse sin el rechazo `room_cooldown` provocado por
  el ciclo anterior.

### RF-66.3: No regresión
- **RF-66.3.1**: No se altera la semántica de `ANTI_REENTRADA` en la coreografía, ni F56/F57/F58,
  ni la regla de salida, la luz, las anomalías o el resto de endpoints.
- **RF-66.3.2**: La limpieza es una pieza **única y compartida** (interfaz + implementación PDO)
  usada por el panel de pruebas (crear/reset) y por la emisión real; sin SQL duplicado divergente.
- **RF-66.3.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**, con
  un caso que ensucia cooldown + IoT y verifica la limpieza al crear el QR (panel y real).

# Fase 60–F66: Almacén de bebidas — tipo `AlmacenBebidas`, cámaras IP y panel `/almacen`

**Motivo**: se quiere controlar un almacén de bebidas con acceso por QR de empleado y evidencia
en vídeo de cada entrada/salida. El sistema ya modela habitaciones, packs de dispositivos,
empleados con QR propio, permisos rol→tipo de habitación, sensores de puerta/presencia y un
pipeline IoT. Falta: un tipo de habitación de almacén, un dispositivo **cámara IP con subtipo**
(EXTERIOR/INTERIOR), **permisos por empleado**, el **registro de visitas con sus vídeos** y un
panel único en `/almacen`.

**Decisiones aprobadas** (2026-09-30): cámaras IP estilo `reconocimientoFacial` (RTSP); directo
con **go2rtc + WebRTC**; retención por defecto **1 día** (pruebas) / sin borrado en real;
permisos **rol + excepción por empleado (la excepción manda)**; panel **público en LAN**;
entrega de esta fase = **especificaciones**.

## RF-67: Tipo de habitación AlmacenBebidas y pack
- **RF-67.1**: Debe existir un tipo de habitación `ALMACEN_BEBIDAS` (código único) con nombre
  "Almacén de bebidas", reutilizando `room_types` (misma validación de código/ventanas).
- **RF-67.2**: El tipo define dos ventanas nuevas: `warehouse_confirm_seconds` (X, por defecto
  **40**) y `warehouse_exterior_margin_seconds` (M, por defecto **5**), validadas de forma pura
  (X ≥ 10 y ≤ 600; M ≥ 0 y ≤ 60).
- **RF-67.3**: Una habitación de tipo AlmacenBebidas es una `rooms` normal (estado, `pack_id`,
  cooldown, QR de huésped/empleado) y recibe un pack de dispositivos, sin campos especiales.
- **RF-67.4**: Debe poder crearse un pack de almacén con `RPI`, `LOCK`, `PROXIMITY`, `PRESENCE`,
  `SWITCH` y **2× `CAMERA`** (una EXTERIOR y una INTERIOR).

## RF-68: Dispositivo cámara IP y subtipo
- **RF-68.1**: `devices.kind` admite `CAMERA`; `Device::KIND_CAMERA` y `Device::allKinds()` lo
  incluyen y `DeviceService::validateKind()` lo acepta.
- **RF-68.2**: La cámara tiene **subtipo de posición** `EXTERIOR` o `INTERIOR`
  (`devices.subtype`), que determina **en qué momento se activa**; un valor distinto se rechaza.
- **RF-68.3**: La conexión RTSP (`rtsp://…`) y flags (`enabled`, `record_enabled`) se guardan en
  `devices.meta_json`, editables desde el panel; **nunca en git** (las URLs contienen credenciales).
- **RF-68.4**: Un pack puede tener más de una cámara
  (`uniq_devices_external(kind, external_id)` lo permite).
- **RF-68.5**: Las cámaras **no** consumen cuota Tuya ni entran en el pipeline ESP32/Tuya: no se
  añaden a `DEVICE_KIND_ESP32`/`DEVICE_KIND_TUYA`, a los pull-kinds, a `TRACKED_KINDS`/
  `RESYNC_KINDS` del consumer Pulsar ni al heartbeat.

## RF-69: Permisos de acceso (rol + excepción por empleado)
- **RF-69.1**: Sin excepción, la decisión es la existente `worker_role_room_types`
  (rol→tipo de habitación: concedido / denegado).
- **RF-69.2**: Se puede registrar una **excepción por empleado** (`worker_room_overrides`) con
  efecto `ALLOW` o `DENY` sobre un tipo de habitación; `UNIQUE(worker_id, room_type_id)`.
- **RF-69.3**: **La excepción del empleado manda sobre su rol**: `ALLOW` añade acceso aunque el
  rol no lo conceda; `DENY` lo quita aunque el rol sí lo conceda.
- **RF-69.4**: La política se aplica en la validación del QR de empleado (`WorkerQrService`)
  **antes** de abrir la puerta; el rechazo conserva el código/motivo existente `access_denied`.
- **RF-69.5**: El panel `/almacen` permite consultar y editar permisos de rol y de empleado.
- **RF-69.6**: La política es pura y testeable (`WarehouseAccessPolicy`); sin excepción el
  comportamiento es idéntico al actual (retrocompatible).

## RF-70: Visitas al almacén
- **RF-70.1**: Cada ciclo de acceso genera una `warehouse_visit` documentada con: empleado (si
  hubo QR), disparador (`QR`/`DOOR`/`PRESENCE`), hora de QR, entrada confirmada, salida y
  resultado (`ENTERED`/`NO_SHOW`/`ANONYMOUS`/`DENIED`).
- **RF-70.2**: La visita agrupa sus grabaciones por cámara y por episodio
  (`ENTRY`/`EXIT`/`PRESENCE`).
- **RF-70.3**: Las visitas son consultables y filtrables por empleado, fecha y resultado.
- **RF-70.4**: Un acceso denegado por permisos se registra como intento `DENIED` con motivo,
  **sin** abrir puerta ni iniciar grabación.
- **RF-70.5**: Una visita `NO_SHOW` (QR/door sin presencia en X) queda documentada con la
  evidencia exterior (caso QR) o sin vídeo (caso door), según RF-71.

## RF-71: Motor de grabación (casos de uso)
**Señales**: `QR_OK`, `DOOR_OPEN`, `DOOR_CLOSE`, `PRESENT`, `ABSENT`. **Ventanas**: X =
`warehouse_confirm_seconds` (40 s), M = `warehouse_exterior_margin_seconds` (5 s).
- **RF-71.1**: QR válido → se inician **ambas** cámaras (episodio `ENTRY`) y arranca la ventana X
  (sin presencia todavía).
- **RF-71.2**: Si en X **no** hay presencia interior → se para y **descarta** la grabación
  INTERIOR; la EXTERIOR **se conserva** (hasta cierre de puerta + M) como evidencia del intento.
  Resultado `NO_SHOW`.
- **RF-71.3**: Si en X **hay** presencia → la entrada se consolida (`ENTERED`) y se sigue grabando
  hasta la salida.
- **RF-71.4**: La puerta abre **sin** QR → se inician ambas; si en X no hay presencia se paran y
  **descartan las dos**. Se refleja como visita (y anomalía `DoorOpenWithoutQr` ya existente).
- **RF-71.5**: Se detecta **presencia sin grabación activa** (p. ej. puerta que quedó abierta de un
  ciclo anterior) → se inician ambas (episodio `PRESENCE`).
- **RF-71.6**: Tras haber habido presencia, al perderse (`ABSENT`): **INTERIOR para ya**;
  **EXTERIOR para M segundos después**; se cierra la visita (`exited_at`).
- **RF-71.7**: Orden por **milisegundos** (F58) y deduplicación de señales (fingerprint);
  los eventos simulados (`/sim`, `provider=SIMULATED`) son soportados.
- **RF-71.8**: La decisión es **pura y testeable** (`WarehouseRecordingDecision`); el servicio
  **ignora** habitaciones cuyo tipo no sea `ALMACEN_BEBIDAS` (no afecta al flujo de huésped).

## RF-72: Directo con go2rtc
- **RF-72.1**: go2rtc se instala como servicio `systemd` y mantiene un stream por cámara a partir
  de su `meta_json.rtsp_url`.
- **RF-72.2**: El panel muestra el directo de ambas cámaras (EXTERIOR/INTERIOR) con indicador de
  grabación por cámara.
- **RF-72.3**: La sincronización de streams con go2rtc ocurre al crear/editar/borrar cámaras y en
  el arranque; **las URLs RTSP no se escriben en logs**.
- **RF-72.4**: El directo es **bajo demanda** (solo mientras hay panel abierto); sin espectadores
  no se decodifica vídeo.

## RF-73: Recorder y retención
- **RF-73.1**: Un daemon `systemd` (`warehouse-recorder`) arranca/para `ffmpeg` por cámara según el
  motor; graba MP4/H.264 en `.tmp` y **renombra al cerrar limpio** (patrón `reconocimientoFacial`).
- **RF-73.2**: El descarte borra el parcial/fichero y marca `DISCARDED`; un error marca `FAILED`
  con motivo; nunca se deja un `.tmp` huérfano.
- **RF-73.3**: Retención configurable en `system_settings` (`warehouse.retention_days`, por defecto
  **1** en pruebas; `0`/negativo = **sin borrado automático**, entorno real).
- **RF-73.4**: Los clips se sirven con soporte **HTTP Range** (seek) y **miniatura** (poster).
- **RF-73.5**: Todo es local; **cero cuota Tuya** y sin dependencia de la nube para grabar.

## RF-74: Panel `/almacen`
- **RF-74.1**: `GET /almacen` sirve una **página única** (una sola vista, sin secciones),
  pública en LAN, servida por el mismo PHP (patrón de `/dashboard`).
- **RF-74.2**: La página muestra: estado del almacén (libre/ocupado), visita activa (empleado y
  tiempo dentro), directo de las 2 cámaras, visitas con sus vídeos de entrada/salida, permisos y
  controles.
- **RF-74.3**: Estado en vivo por **SSE propio** (`/almacen-api/event-stream`) con reconexión y
  fallback a polling; nunca queda en polling permanente.
- **RF-74.4**: Interfaz **sencilla y responsiva**; en MVP LAN **sin login**.
- **RF-74.5**: Endpoints `/almacen-api/*` públicos con forma estable: `state`, `visits`,
  `visits/{id}`, `recordings/{id}/video|poster`, `cameras` (CRUD), `access`, `door/open`,
  `event-stream`.
- **RF-74.6**: Los vídeos de una visita se ven **juntos** (entrada y salida) desde el mismo panel.

## RF-75: Brainstorm — qué más ver/controlar (deseable, no bloqueante)
Requisitos **deseables/futuros** para el mismo panel (lista ampliable):
- **RF-75.1**: Ocupación en vivo, tiempo dentro, última entrada/salida, aforo.
- **RF-75.2**: Métricas: visitas/día, duración media, horas punta, empleado más frecuente.
- **RF-75.3**: Alertas: puerta abierta demasiado, presencia sin QR, cámara offline, grabación
  fallida, retención/espacio en disco.
- **RF-75.4**: Buscar/filtrar visitas (empleado, fecha, resultado) y exportar CSV.
- **RF-75.5**: Miniatura (snapshot) por visita y descarga de clips.
- **RF-75.6**: Historial de accesos denegados con motivo.
- **RF-75.7**: Matriz de permisos rol × empleado editable.
- **RF-75.8**: Salud de cámaras/go2rtc/recorder y uso de disco.
- **RF-75.9**: Abrir puerta, forzar grabación y marcar incidencia.
- **RF-75.10**: Selector de varios almacenes si hubiera más habitaciones del tipo.
- **RF-75.11**: (Futuro) inventario de bebidas, temperatura, audio bidireccional si la cámara lo
  permite.

## RF-76: No regresión y pruebas
- **RF-76.1**: No se alteran rutas, códigos ni campos existentes; el tipo y los permisos nuevos
  son **retrocompatibles** (sin excepción = comportamiento actual).
- **RF-76.2**: Tests unitarios puros (decisión de grabación, política de acceso, validación de
  subtipo) + **BLOCK 44** del runner (HTTP/BD).
- **RF-76.3**: La regresión completa (`bash bin/run-tests.sh`) termina con **0 failures**.

---

# Fase 67: Croquis en vivo del almacén en `/almacen` (RF-77)

**Motivo**: el panel `/almacen` muestra el directo de las cámaras, las visitas y los permisos,
pero no hay una representación visual inmediata del estado físico de la sala. Se quiere un
**croquis compacto y simple** (no el plano detallado del `/dashboard`) que permita ver de un
vistazo si la puerta está abierta, si hay alguien dentro, la luz y las cámaras. Debe integrarse
en el panel existente **sin añadir secciones nuevas**.

## RF-77: Croquis en vivo del almacén
- **RF-77.1**: El panel `/almacen` muestra un **croquis compacto en vivo**, integrado dentro de la
  sección existente **"Directo"** (junto a las cámaras), **sin crear secciones nuevas**. El croquis
  representa: puerta abierta/cerrada, persona dentro/fuera, luz (switch) y cámaras
  (EXTERIOR/INTERIOR, con indicador de grabación).
- **RF-77.2**: El croquis incluye **etiquetas de texto** (p. ej. `PUERTA ABIERTA`, `PRESENTE`,
  `VACÍO`, `LUZ ON/OFF`) y la **última entrada/salida** (`last_open_at`/`last_close_at`), de modo
  que el estado no dependa solo del color.
- **RF-77.3**: `GET /almacen-api/state` expone un bloque **aditivo** `live` con
  `door_state`, `presence_state`, `switch_state`, `last_open_at`, `last_close_at` y
  `last_absent_since` de la sala `ALMACEN_BEBIDAS`, leídos de `iot_sessions` y del
  `devices.meta_json.switch_state` del `SWITCH`. **No se altera ningún campo existente.**
- **RF-77.4**: El SSE `/almacen-api/event-stream` incluye el bloque `live` en su fingerprint, de
  modo que un cambio de puerta/presencia/luz se empuja sin recargar la página.
- **RF-77.5**: La puerta del croquis sigue la **regla F56** (`Choreography.resolveDoorOpen`): se
  abre **solo** con el sensor físico `PROXIMITY` (más pulso anti-colapso derivado de
  `last_open_at`); el comando del relé **no** la abre.
- **RF-77.6**: El croquis es **responsivo** (columna en móvil, lado a lado en escritorio) y
  **accesible**: texto además de color, `role="img"` con `<title>/<desc>`, y respeta
  `prefers-reduced-motion`.
- **RF-77.7**: **No regresión**: no se alteran rutas, códigos ni campos existentes de
  `/almacen-api/*` ni `/api/v1/*`; la regresión completa (`bash bin/run-tests.sh`) termina con
  **0 failures** y un **BLOCK 45** nuevo.

---

# Fase 68: Reproducción de visitas en `/almacen` (RF-78)

**Motivo**: el panel permite ver los clips de una visita, pero no **reconstruir visualmente** lo
que ocurrió. Se quiere poder pulsar **"Reproducir visita"** y ver, sincronizado, al monigote
del croquis escaneando el QR, cruzando la puerta, permaneciendo dentro (con el tiempo dentro
avanzando) y saliendo, mientras el reloj de la visita avanza y las cámaras reproducen sus
grabaciones. Debe ser lo más visual y entendible posible y **no crear secciones nuevas**.

## RF-78: Reproducción de una visita
- **RF-78.1**: Cada visita del listado ofrece una acción **"Reproducir visita"** que activa el
  **modo reproducción** en la sección existente **"Directo"** (croquis + cámaras), sin secciones
  nuevas.
- **RF-78.2**: En modo reproducción, el croquis **anima al monigote** según los hitos de la
  visita: acercamiento al lector, **escaneo del QR**, cruce de la puerta (puerta abierta),
  **estancia dentro** (halo y luz) y salida. El croquis incorpora un **lector QR** junto a la
  puerta.
- **RF-78.3**: Entre el croquis y las cámaras se muestra una **banda de tiempo** con: reloj de la
  **hora real** de la visita (`HH:MM:SS`), hora de **entrada** y **salida**, **contador de tiempo
  dentro** y una **barra con marcadores** (QR · Entrada · Salida) navegable.
- **RF-78.4**: Las **cámaras** (EXTERIOR/INTERIOR) reproducen en modo reproducción los clips
  guardados de la visita, **sincronizados** con el reloj maestra. Sin grabación en un tramo se
  muestra un aviso ("sin grabación").
- **RF-78.5**: Controles: **play/pausa**, **búsqueda** (scrub) y **velocidades 1×/2×/4×/8×**; botón
  **"Volver en vivo"** que restaura el panel en directo.
- **RF-78.6**: Visitas **sin grabaciones** (p. ej. `NO_SHOW` o cámaras desactivadas) se reproducen
  igualmente con croquis + reloj; las cámaras muestran "sin grabación".
- **RF-78.7**: `GET /almacen-api/visits/{id}` añade **aditivamente** `requested_at` a cada
  `recording` (origen de sincronización). No cambia ningún campo ni ruta existente.
- **RF-78.8**: La lógica de reconstrucción es **pura y testeable** (`visit-playback.js`): construye
  la línea de tiempo y resuelve el fotograma por instante sin DOM ni red.
- **RF-78.9**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 46** nuevo.

---

# Fase 69: Vista en directo y encendido de cámaras en `/almacen` (RF-79)

**Motivo**: al reproducir una visita o si las cámaras están apagadas, no hay una forma directa y
visible de volver al **estado actual** de la sala. Se quiere un botón superior **"Ver en directo"**
que muestre el croquis con el estado real de los sensores (presencia, puerta, posición del
monigote) y las cámaras en directo, **encendiendo las cámaras** si están apagadas.

## RF-79: Vista en directo y encendido de cámaras
- **RF-79.1**: La cabecera del panel `/almacen` ofrece un botón **"Ver en directo"**.
- **RF-79.2**: Al pulsarlo, si había una **reproducción** activa se cierra y se muestra la vista
  en vivo: el croquis con el **estado actual** (presencia, puerta abierta/cerrada y **posición del
  monigote según los sensores**) y las cámaras en directo.
- **RF-79.3**: Si alguna cámara está **apagada** (`devices.meta_json.enabled = false`), el botón
  la **enciende** (`enabled=true`) y **sincroniza go2rtc** para que el directo funcione. Reutiliza
  `PATCH /almacen-api/cameras/{id}` y `POST /almacen-api/cameras/sync` (sin rutas nuevas).
- **RF-79.4**: El botón refleja su estado (**en directo** / **cámaras apagadas**); si hay cámaras
  apagadas, la sección "Directo" muestra un aviso con la acción de encender.
- **RF-79.5**: El botón **no** altera `record_enabled` (encender el directo no cambia la política
  de grabación).
- **RF-79.6**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 47** nuevo.

---

# Fase 70: Directo de cámaras por MJPEG en `/almacen` (RF-80)

**Motivo**: el iframe de go2rtc (`http://…:1984/stream.html`) se ve **negro** porque el puerto
1984 **no está abierto en el firewall** (ufw) y WebRTC/MSE no es fiable. El proyecto de
**reconocimiento facial** ya resuelve esto con un servidor **MJPEG** propio (un `ffmpeg` por
cámara, `multipart/x-mixed-replace`) mostrado en el navegador con un simple `<img>`. Se replica
ese enfoque en el panel `/almacen`.

## RF-80: Directo de cámaras por MJPEG
- **RF-80.1**: Un **servidor MJPEG** propio (`api/bin/cameras-live.js`) sirve cada cámara del
  almacén como `multipart/x-mixed-replace` a partir de su RTSP, con **un único `ffmpeg` por
  cámara compartido** entre espectadores y parada en reposo (idle).
- **RF-80.2**: El servidor escucha en **loopback** (`127.0.0.1`, puerto configurable, por defecto
  `8086`) y se expone al navegador por **proxy Apache** (`/almacen-live`), usando un puerto ya
  abierto (443/80). **No** se abre ningún puerto nuevo en el firewall.
- **RF-80.3**: El servidor se supervisa con **systemd** (`cerraduras-cameras-live.service`,
  `Restart=always`) e integra en `start-all.sh`/`stop-all.sh`.
- **RF-80.4**: `GET /almacen-api/state` (y `/almacen-api/cameras`) exponen **aditivamente**
  `mjpeg_url` por cámara, construido desde `CAMERAS_LIVE_BASE_URL`.
- **RF-80.5**: El panel `/almacen` muestra el directo con un **`<img>`** apuntando a `mjpeg_url`;
  si una cámara no responde, muestra **"sin señal"** sin romper el resto. Si `mjpeg_url` no está
  configurado, se conserva el iframe de go2rtc como **fallback**.
- **RF-80.6**: La lista de cámaras del servidor MJPEG se refresca periódicamente desde la API
  local (`/almacen-api/state` + `/almacen-api/cameras`), solo cámaras **habilitadas**; no se
  registran credenciales RTSP en logs.
- **RF-80.7**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 48** nuevo.

---

# Fase 71: Presencia real del almacén y frescura de señal (RF-81 / RF-82)

**Motivo**: en la sala `ALMACEN_BEBIDAS` (PROTO2) el croquis del panel `/almacen` no muestra al
monigote dentro aunque el sensor de presencia 24G sí detecta gente. Los eventos `PRESENT` llegan
por push, pero la credibilidad F48 (`no_context`) los descarta porque la sala no tiene `stays`/QR;
`iot_sessions.presence_state` queda en `ABSENT`. Además, cuando el sensor de puerta deja de
empujar, el croquis afirma `PUERTA CERRADA` con datos antiguos en lugar de indicar "sin datos".
La puerta física reporta CERRADA en Tuya (incidencia de montaje/sensor, fuera de alcance del
software): el panel debe reflejarlo con honestidad y marcar la señal como no fresca.

## RF-81: Presencia real del almacén
- **RF-81.1**: Los eventos `PRESENT` del sensor `PRESENCE` (provider TUYA) en salas
  `ALMACEN_BEBIDAS` son **siempre creíbles**: no se les aplica el filtro de contexto F48
  (`entryWindowActive`/`insideNoExitCycle`) pensado para habitaciones con estancia.
- **RF-81.2**: El croquis muestra al **monigote dentro** cuando `presence_state = PRESENT`, aunque
  no exista una visita de almacén (QR/puerta) activa.
- **RF-81.3**: Los eventos de presencia se propagan al motor de grabación
  (`WarehouseRecordingDecision`: `EV_PRESENT`/`EV_ABSENT`), de modo que un ciclo iniciado por
  presencia es posible.
- **RF-81.4**: En salas `ALMACEN_BEBIDAS` **no** se generan anomalías de huésped (p. ej. A2
  `presence_without_stay`) por la presencia normal del almacén.
- **RF-81.5**: El comportamiento F48 de las habitaciones de huésped **no cambia**.

## RF-82: Frescura de la señal en el croquis
- **RF-82.1**: `GET /almacen-api/state` expone **aditivamente** en `live`
  `door_age_seconds` y `presence_age_seconds`, calculados desde el último evento **recibido** por
  sensor (`presence_events.received_at`); `null` si no hay evento previo.
- **RF-82.2**: El croquis trata la puerta como **"sin datos"** (no como `CERRADA`) cuando la edad
  de la señal supera un umbral de frescura (`DOOR_STALE_SECONDS`). *(Derogado por RF-83.2, F72.)*
- **RF-82.3**: El SSE `/almacen-api/event-stream` incluye los nuevos campos en su fingerprint.
- **RF-82.4**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 49** nuevo.

---

# Fase 72: Estado persistente de la puerta y resync periódico (RF-83 / RF-84)

**Motivo**: el sensor de puerta MC400D es **edge-triggered**: solo emite al abrir/cerrar. Por eso
un estado `OPEN` (o `CLOSED`) es la **última verdad conocida** y debe permanecer hasta que llegue el
evento contrario; no debe caducar a "sin datos" por el mero paso del tiempo (RF-82.2 resultó
incorrecto). Como contrapartida, si un push se pierde (hueco real observado 09:19–10:20), el estado
se queda congelado en el valor anterior; se añade un **resync REST periódico** del sensor de puerta
para recuperar transiciones perdidas.

## RF-83: El croquis conserva el último estado de puerta conocido
- **RF-83.1**: El chip/estado de puerta del croquis se decide **solo** por el último estado de
  dominio: `OPEN` → `PUERTA ABIERTA` (regla F56), `CLOSED` → `PUERTA CERRADA`.
- **RF-83.2**: El croquis muestra `PUERTA SIN DATOS` **únicamente** cuando nunca hubo estado
  (`door_state` ausente/`UNKNOWN`). La antigüedad de la señal (`door_age_seconds`) **no** degrada
  el chip; queda como dato de diagnóstico.
- **RF-83.3**: El croquis de presencia no cambia: `PRESENT` pinta al monigote dentro.

## RF-84: Resync REST periódico del sensor de puerta  *(DEROGADO por RF-87, F74)*
- **RF-84.1**: El consumer Pulsar sondea por REST (`GET /devices/{id}/status`) solo el sensor
  **PROXIMITY** del almacén cada `CONSUMER_DOOR_RESYNC_MS` (por defecto `600000` ms = 10 min),
  además del resync puntual al (re)conectar el WS.
- **RF-84.2**: El contador de rate-limit del resync periódico es **independiente** del de
  `ws-open`, para no suprimir el resync tras una reconexión.
- **RF-84.3**: El sondeo periódico respeta el **presupuesto de cuota** compartido
  (`api/run/tuya-quota.json`): si el presupuesto horario/diario está agotado, no sondea.
- **RF-84.4**: El resync reenvía el estado por el webhook, de modo que un `OPEN`/`CLOSED` perdido
  se recupera y `door_age_seconds` se refresca. Sin rutas nuevas ni llamadas a Tuya desde el panel.
- **RF-84.5**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y un **BLOCK 50** nuevo.

---

# Fase 73: Tope de duración de grabaciones en pruebas y purga del almacén (RF-85 / RF-86)

**Motivo**: en pruebas (`cerraduras.duckdns.org`) las grabaciones de `/almacen` pueden durar toda
la estancia: el motor solo detiene al cambiar de estado y una presencia ruidosa prolonga el clip.
Observado: 22 clips = 912 MB y subiendo. Hasta pasar a producción se limita cada grabación a 1
minuto y se añade una purga total de la sala.

## RF-85: Tope configurable de duración de grabación
- **RF-85.1**: El recorder detiene y **finaliza como `SAVED`** toda grabación en estado
  `RECORDING` cuya `started_at` supere `WAREHOUSE_MAX_RECORDING_SECONDS`.
- **RF-85.2**: El tope aplica por igual a `EXTERIOR` e `INTERIOR`; cada episodio produce como
  máximo un clip acotado (no se encadena hasta que el motor cambie de estado).
- **RF-85.3**: `WAREHOUSE_MAX_RECORDING_SECONDS=0` o ausente = **sin límite** (valor de
  producción). Se lee de `.env`; por defecto `0`.
- **RF-85.4**: La finalización reutiliza el camino existente (`stop_requested` → renombrado,
  póster y `duration_s`); los clips acotados no se marcan como `FAILED`.

## RF-86: Purga total de grabaciones y visitas del almacén
- **RF-86.1**: Existe una herramienta de mantenimiento que elimina, para una sala
  `ALMACEN_BEBIDAS` (o todas), las filas de `camera_recordings`, `warehouse_visits` y
  `warehouse_state`, y los ficheros bajo `data/cameras/<room_id>/`.
- **RF-86.2**: La herramienta solo borra ficheros dentro de `data/cameras/` (anti path-traversal)
  y detiene antes las grabaciones activas para no dejar procesos ffmpeg huérfanos.
- **RF-86.3**: **No regresión**: no se alteran rutas, códigos ni campos de la API existente; la
  regresión completa termina con **0 failures** y un **BLOCK 51** nuevo.
---

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

**Motivo**: la cuenta de Tuya se factura por llamadas a la API. Cualquier sondeo REST **periódico**
(el resync de puerta de RF-84) gasta créditos de forma continua sin que el usuario lo controle. La
recepción de sensores debe depender **solo de los push del Message Service de Tuya** (sin cuota);
las consultas REST quedan reservadas a acciones explícitas del operador (cargar el panel, pulsar
"Comprobar dispositivos", calibración) y, como máximo, al resync puntual que ya existía al
(re)conectar el WS. Se elimina el resync periódico introducido en F72.

## RF-87: Sin polling periódico de cuota Tuya
- **RF-87.1**: Ningún proceso consulta la API REST de Tuya mediante un temporizador (`setInterval`)
  que consuma cuota. Se elimina el resync periódico del sensor de puerta.
- **RF-87.2**: El estado de puerta y presencia llega por **push** (consumer Pulsar → webhook) y se
  conserva como último estado conocido (RF-83). No se refresca por sondeo temporal.
- **RF-87.3**: Se mantiene **solo** el resync puntual al (re)conectar el WS (comportamiento previo
  a F72), que no es periódico.
- **RF-87.4**: **No regresión**: no se alteran rutas, códigos ni campos existentes; la regresión
  completa termina con **0 failures** y el **BLOCK 50** actualizado.

---

# Fase 75: Refresco de sensores del almacén bajo demanda (RF-88 / RF-89 / RF-90)

**Motivo**: la puerta del almacén aparecía "cerrada/sin datos" estando físicamente abierta porque la
batería E2E (`run-tests.sh`, BLOCK 42) borra `iot_sessions` y `presence_events` de PROTO2 (la sala
del almacén), y el sensor MC400D es edge-triggered: al seguir abierta no reemite, así que el sistema
no puede re-aprender el estado sin una relectura. Además, la presencia del 24G se mostraba con
`move` (movimiento del pasillo), generando monigote dentro sin nadie. Se resuelve sin ningún sondeo
periódico: una lectura puntual al abrir el panel (con cooldown) y un botón manual, y presencia
estricta.

## RF-88: Refresco de sensores bajo demanda (sin cuota periódica)
- **RF-88.1**: `POST /almacen-api/sensors/refresh` (público LAN, como el resto de `/almacen-api`)
  realiza **una** lectura REST del sensor de puerta (`PROXIMITY`) de la sala y la aplica al estado
  de dominio por la ingesta existente (`TuyaSensorIngress` + `IotSessionService`).
- **RF-88.2**: La lectura respeta el **presupuesto/backoff** compartido de Tuya
  (`api/run/tuya-quota.json`) y **nunca** se ejecuta por temporizador; solo por petición del panel.
- **RF-88.3**: Existe un **cooldown** en servidor (`ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS`, por
  defecto `1800`) por dispositivo de puerta, persistido en `devices.meta_json.status_probed_at`. Si
  está vigente, responde `throttled` sin gastar crédito.
- **RF-88.4**: El panel `/almacen` realiza **una** lectura al abrirse (tras conectar el SSE) y
  ofrece un botón **"Actualizar estado"** que fuerza la lectura. La respuesta se aplica al croquis.
- **RF-88.5**: La ruta es **aditiva**; no se alteran rutas, códigos ni campos existentes.

## RF-89: Presencia estricta del almacén (solo `presence`, no `move`)
- **RF-89.1**: En salas `ALMACEN_BEBIDAS`, un evento `PRESENT` de presencia solo es creíble si
  `tuya_raw_val === 'presence'`; los `move` se auditan como `no_context` y **no** cambian el estado.
- **RF-89.2**: `ABSENT` (`none`) se sigue aplicando siempre.
- **RF-89.3**: Se mantiene el resto del comportamiento de F48 para habitaciones de huésped.

## RF-90: La regresión no borra el estado del almacén
- **RF-90.1**: `run-tests.sh` (BLOCK 42, E2E PROTO2) **no** borra `presence_events` ni
  `iot_sessions` de una sala `ALMACEN_BEBIDAS`: guarda y restaura la fila `iot_sessions` y conserva
  el historial de eventos.
- **RF-90.2**: **No regresión**: la regresión completa termina con **0 failures** y un **BLOCK 52**
  nuevo.

---

# Fase 76: Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

**Motivo**: el sensor 24G reporta `presence` (no solo `move`) con el almacén vacío, y como F71/F75
la hacían siempre creíble, creaba visitas falsas (`entry_trigger=PRESENCE`) que a su vez
"justificaban" la presencia. Con la puerta abierta el sensor ve el pasillo por el hueco. Se ancla la
presencia al ciclo de puerta (F48 aplicado al almacén) y se impide que la propia presencia ancle la
estancia, **sin ningún sondeo periódico**.

## RF-91: Contexto de puerta para la presencia del almacén
- **RF-91.1**: En `ALMACEN_BEBIDAS`, un `PRESENT` (con `tuya_raw_val="presence"`) solo es creíble si
  hay contexto de ciclo de puerta: apertura/cierre reciente dentro de `presence_entry_window_seconds`
  (entrada en curso) **o** una visita ENTRADA con trigger `DOOR`/`QR` y sin apertura posterior
  (huésped dentro).
- **RF-91.2**: Con `door_state = OPEN`, la presencia **no** es creíble (el 24G puede ver el pasillo a
  través del hueco), evitando el fantasma mientras la puerta está abierta.
- **RF-91.3**: El flujo F48 de habitaciones de huésped no cambia.

## RF-92: La presencia no ancla la estancia
- **RF-92.1**: Para el contexto "huésped dentro" solo cuentan las visitas de almacén con
  `entry_trigger IN ('DOOR','QR')`; una visita creada solo por presencia (`PRESENCE`) **no** ancla la
  credibilidad (rompe la auto-justificación).
- **RF-92.2**: **No regresión**: la regresión completa termina con **0 failures**; el **BLOCK 52**
  se amplía con los marcadores F76.

## RF-93 (F77.1): Los clips del almacén se sirven de verdad
- **RF-93.1**: `GET /almacen-api/recordings/{id}/video|poster` resuelve la ruta relativa desde la raíz
  `api/` (no `api/src/`), de modo que un clip `SAVED` con fichero existente responde 200 (antes siempre 404).
- **RF-93.2**: Se mantiene el bloqueo de path traversal (nada fuera de `data/cameras/`).

## RF-94 (F77.5): Estado de puerta robusto
- **RF-94.1**: `door_age_seconds`/`presence_age_seconds` se calculan desde el último evento **aplicado**
  (`iot_sessions.last_door_event_at`/`last_presence_event_at`), no desde `MAX(received_at)`.
- **RF-94.2**: `GET /almacen-api/state` expone `door_stale` y `door_stale_seconds`; un `OPEN` viejo se
  pinta como `PUERTA SIN DATOS` en el croquis.
- **RF-94.3**: Con sensor de puerta mudo (`> DOOR_STALE_SECONDS`, default 300 s) la presencia **no** se
  veta (se recupera F71). Con sensor fresco y puerta `OPEN` se mantiene la supresión de fantasmas (F76).

## RF-95 (F77.2): Reproducción coherente con el tope de grabación
- **RF-95.1**: El inicio de la fase de salida se ancla a `exited_at` (un clip EXIT explícito manda), no al
  fin del clip INTERIOR; con clips más cortos que la estancia el monigote permanece DENTRO.

## RF-96 (F77.3): Directo estable
- **RF-96.1**: El fingerprint SSE excluye las edades de señal (diagnóstico) y el panel no recrea el DOM de
  cámaras si no cambia nada relevante, evitando reiniciar el MJPEG en cada push.

## RF-97 (F77.4): Sin poll periódico a Tuya
- **RF-97.1**: El watchdog de silencio considera el PONG del ping proactivo como señal de vida; un socket
  sano en reposo no se reconecta (antes cada 15 min → resync REST ~192 llamadas/día).
- **RF-97.2**: El resync puntual REST respeta y contabiliza el presupuesto compartido
  (`api/run/tuya-quota.json`, `TUYA_HOURLY_BUDGET`/`TUYA_DAILY_BUDGET`, `backoffUntil`).

## RF-98 (F77.6): Purga sin ffmpeg huérfanos
- **RF-98.1**: El recorder aborta los ffmpeg gestionados cuyo registro ya no existe en `camera_recordings`.

## RF-99 (F77.7): Estado de luz honesto
- **RF-99.1**: Sin push del SWITCH, `/state` expone `switch_state_inferred` (último comando); el croquis lo
  muestra como estimación (`LUZ ON?`) sin encender el foco.

## RF-100 (F77.8): Detalle de visita persistente
- **RF-100.1**: El refresco periódico de la lista no cierra el detalle de la visita seleccionada.

## RF-101 (F78): Prohibido el sondeo continuo de la API Tuya
- **RF-101.1**: El sistema NO debe mantener ningún proceso que sondee en bucle la API REST de Tuya
  (ni en `start-all.sh`, ni en systemd, ni en cron, ni en workers). El poller de presencia de
  F44/F46 (`presence-poller-manager.sh`, `tuya-presence-poller.js`) queda eliminado por completo.
- **RF-101.2**: El estado de presencia/puerta llega **solo** por push del Message Service (consumer
  `tuya-pulsar-consumer`) o por **sondas REST bajo demanda** (acción explícita del usuario) sujetas
  al presupuesto compartido `api/run/tuya-quota.json`.
- **RF-101.3**: `GET /dashboard-api/system-status` expone **5** workers (sin
  `presence-poller-manager`) y `HealthController` no comprueba ningún poller.
- **RF-101.4**: El runner (`api/bin/run-tests.sh`, BLOCK 35) y `start-all.sh` incluyen una guardia
  que falla/remedia si reaparecen los scripts, un proceso `tuya-presence-poller.js` o el unit
  legacy `cerraduras-presence-poller` habilitado.
- **RF-101.5**: Si un sensor no entrega por push, la solución documentada es ampliar la regla de
  mensajes de Tuya (`design.md` §13.9), nunca reintroducir un poller.

---

# Fase 79: Visitas fantasma del almacén (RF-102)

## RF-102 (F79): Visitas fantasma del almacén
- **RF-102.1**: El motor de grabación del almacén (`WarehouseRecordingService::onSignal`) **NO**
  crea ni modifica visitas ni grabaciones a partir de señales que no sean un ciclo real:
  - eventos con `provider=SIMULATED` (inyecciones `/sim/*` y panel de pruebas), y
  - eventos reenviados por el **resync REST** del consumer Pulsar al (re)conectar
    (`meta.source='resync'`).
  El estado IoT (`iot_sessions`) sí se sigue actualizando; solo se evita el efecto sobre
  `warehouse_visits`/`camera_recordings`/`warehouse_state`.
- **RF-102.2**: El resync del consumer marca los payloads reenviados con `_source='resync'`; el
  ingress Tuya lo propaga a `meta.source` y `IotSessionService` lo entrega al motor del almacén.
- **RF-102.3**: `GET /almacen-api/visits` **oculta por defecto** los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`), que no tienen vídeo (RF-70.5/71.4). Se pueden
  listar con `include_no_show=1` o filtrando `outcome=NO_SHOW`. Los `NO_SHOW` con `QR`
  (con evidencia exterior) se mantienen visibles.
- **RF-102.4**: El runner de tests (`api/bin/run-tests.sh`) **no contamina** la sala/dispositivo
  de producción:
  - BLOCK 17 usa un device **sintético** para el webhook (nunca `bf4c7e7d2cef28cea2nkwk`).
  - BLOCK 42 (F54) hace snapshot/restore de `warehouse_visits`, `camera_recordings` y
    `warehouse_state` de la sala del almacén y purga los clips generados; si la suite deja
    visitas nuevas, el runner falla.
- **RF-102.5**: Se purgan las visitas fantasma existentes (78/79/81) y sus clips, dejando solo
  las visitas reales.

---

# Fase 80: Presencia del almacén en tiempo real (RF-103)

**Motivo**: el croquis de `/almacen` no refleja la presencia al instante. El motor de grabación ya
acepta QR, puerta o **presencia** como disparadores de visita (RF-71), pero F75/F76 descartan el
`PRESENT` del 24G antes de llegar al motor (con la puerta abierta o sin ciclo de puerta previo) y el
croquis solo pinta el estado final. Requisito del panel: una visita puede empezar al escanear QR, al
abrir la puerta (pueden entrar sin escanear) **o directamente al detectar presencia**, y la puerta
puede quedar abierta a propósito (salir y volver). Se restaura la inmediatez de F71 y se representa el
monigote por fases, tomando como muestra el dashboard operativo (`/dashboard`, sin modificarlo).

## RF-103: Presencia del almacén en tiempo real
- **RF-103.1**: En `ALMACEN_BEBIDAS`, todo `PRESENT` del sensor `PRESENCE` (provider TUYA, valores
  crudos `presence` **o** `move`) es **creíble al instante**: no se aplica el filtro de contexto F48 ni
  el veto de puerta de F76. `ABSENT` (`none`) se aplica siempre (limpia el estado).
- **RF-103.2**: Un `PRESENT` sin ciclo de puerta inicia una visita de almacén
  (`entry_trigger=PRESENCE`, `outcome=ENTERED`) y arranca ambas cámaras
  (`WarehouseRecordingDecision`), también con la puerta abierta (RF-71.5).
- **RF-103.3**: `GET /almacen-api/state` expone **aditivamente** en `live.recent_presence` los últimos
  eventos de presencia **aplicados** (`sensor`, `value`, `occurred_at`); el SSE lo incluye en su
  fingerprint.
- **RF-103.4**: El croquis de `/almacen` refleja la presencia al instante y anima el monigote por
  fases en vivo (`near`, `qr`, `crossing`, `inside`, `outside`), usando `live` + `recent_presence` y
  reutilizando `Choreography.resolveDoorOpen`. La lógica de fases es pura y testeable.
- **RF-103.5**: La representación del dashboard operativo (`/dashboard`) **no se modifica**.
- **RF-103.6**: **No regresión / sin cuota**: no se introduce ningún sondeo periódico de Tuya (RF-101);
  la regresión completa termina con **0 failures** y un **BLOCK 53** nuevo.
- **RF-103.7**: Se **derogan** RF-91.2 (veto de presencia con puerta `OPEN`) y RF-92.1 (la presencia no
  ancla la estancia); RF-91.1/RF-91.3, RF-88 (refresco bajo demanda) y RF-101 quedan vigentes.

---

# Fase 81: Cierre de visita del almacén (RF-104)

**Motivo**: con la puerta abierta y el radar marcando presencia interior, al salir la visita y la
grabación no terminaban hasta que se cerraba la puerta. El operador puede salir y dejar la puerta
abierta a propósito; la salida debe finalizar la visita cuando el radar deja de detectar presencia,
y el cierre de puerta sin presencia debe iniciar la verificación de salida (`EXIT_PENDING`) sin
esperar. El cierre con presencia interior no debe cortar la grabación.

## RF-104: Cierre de visita del almacén
- **RF-104.1**: El **inicio** de visita del almacén funciona con **cualquiera de los 3 disparadores**:
  lectura de QR (`QR_OK`), apertura de puerta (`DOOR_OPEN`) o detección de presencia (`PRESENT`), con
  el comportamiento actual del motor (`QR_PENDING` para QR/puerta; `RECORDING_INSIDE` para presencia).
- **RF-104.2**: En `RECORDING_INSIDE`, la **ausencia del radar** (`ABSENT`) termina la fase interior
  **aunque la puerta siga abierta**: para la cámara interior (`STOP_INT`), marca la salida
  (`MARK_EXIT`) y fija el margen exterior (`SET_DEADLINE_M`) → `EXIT_PENDING`.
- **RF-104.3**: En `RECORDING_INSIDE`, el **cierre de puerta sin presencia interior**
  (`presence_state ≠ PRESENT`) inicia la verificación de salida exactamente igual que `ABSENT`
  (`STOP_INT`, `MARK_EXIT`, `SET_DEADLINE_M`) → `EXIT_PENDING`; el clip exterior continúa hasta agotar
  su margen `M`.
- **RF-104.4**: El **cierre de puerta con presencia interior** (`presence_state = PRESENT`) **no**
  termina la visita ni la grabación: es un no-op y la visita permanece en `RECORDING_INSIDE`.
- **RF-104.5**: El croquis sitúa al **monigote dentro de la habitación** en cuanto se detecta presencia
  (`presence_state=PRESENT`/`occupied`), con la puerta abierta o cerrada; la puerta abierta sin
  presencia se representa como `near`, no como "medio afuera". Deroga **parcialmente RF-103.4**: la
  fase `crossing` deja de usarse en vivo (se conserva solo en la reproducción de visitas, F68).
- **RF-104.6**: **Sin cuota Tuya**: el cierre de visita se decide con el estado de la sesión IoT ya
  mutada por push; no se introduce ningún sondeo periódico ni llamada bajo demanda (hereda RF-101).
- **RF-104.7**: **Alcance**: `QR_PENDING` no cambia (la ventana de llegada X sigue igual; un cierre
  sin presencia en `QR_PENDING` sigue esperando X). Solo cambia `RECORDING_INSIDE`.
- **RF-104.8**: **No regresión**: la regresión completa termina con **0 failures** y el runner
  incorpora los marcadores F81.

---

# Fase 82: Listado de visitas del almacén con presencia (RF-105)

**Motivo**: F80/RF-103 convirtió la detección de presencia en un disparador válido de visita del
almacén (`entry_trigger='PRESENCE'`, con inicio y fin reales según F81/RF-104), pero el listado de
`/almacen` seguía ocultándolas por defecto (F79/RF-102.3). El listado debe reflejar la realidad del
almacén y mostrar esas visitas sin parámetros. Se mantiene la ocultación de los intentos sin entrada.

## RF-105: Listado de visitas del almacén
- **RF-105.1**: `GET /almacen-api/visits` **muestra por defecto** las visitas con
  `entry_trigger='PRESENCE'` (creadas por detección de presencia), sin necesidad de parámetros.
- **RF-105.2**: se **mantiene** la ocultación por defecto de los intentos sin entrada
  (`outcome='NO_SHOW' AND entry_trigger='DOOR'`), visibles con `include_no_show=1`.
- **RF-105.3**: **sin cambio de forma** del contrato (mismos endpoints, campos y tipos); solo cambia
  el conjunto devuelto por defecto.
- **RF-105.4**: **sin cuota Tuya** (RF-101 intacto) y **no regresión** (runner con 0 failures y
  marcadores F82).
- **Nota**: **revisa parcialmente RF-102.3**, que ocultaba por defecto las visitas disparadas solo por
  `PRESENCE`.

---

# Fase 83: Presencia fiel en el panel del almacén (RF-106)

**Motivo**: en `/almacen` el croquis mostraba `PRESENTE` mientras existía una visita enlazada, aunque
el radar ya hubiera reportado `ABSENT`. Evidencia (visita 94, 2026-10-05): `ABSENT` aplicado
14:14:16.247 con la puerta abierta; la visita registró salida 14:14:16.596 y paró la cámara INTERIOR
14:14:17.289; la puerta cerró 14:14:18.942; la cámara EXTERIOR paró 14:14:22.723 (margen). El backend
actuó bien; el defecto era la **representación del panel**: `warehouse.occupied` significaba "visita
activa", no "presencia real", y el croquis dejaba que `occupied`/`recent_presence` taparan un `ABSENT`
confirmado. Revisa parcialmente RF-103.4 y RF-104.5.

## RF-106: Presencia fiel en el panel del almacén
- **RF-106.1**: `ABSENT` manda sobre la visita histórica, sobre `occupied` y sobre cualquier evento
  `PRESENT` anterior. Con `presence_state=ABSENT` el croquis representa al monigote **fuera**, aunque
  exista una visita activa/enlazada o la puerta siga abierta.
- **RF-106.2**: Fidelidad al radar: `PRESENT` → dentro; `ABSENT` → fuera; `UNKNOWN` → chip
  **"SIN DATOS"** y nunca se afirma presencia. Con `UNKNOWN` **y** una visita activa confirmada sin
  salida se permite, como **fallback**, mostrar el muñeco dentro **atenuado** (indicador "SIN DATOS"),
  sin afirmar PRESENCIA. `UNKNOWN` no es del radar: es "sin datos" (nunca llegó evento o se limpió); no
  significa ausencia.
- **RF-106.3**: `ABSENT` cierra la visita, para la cámara INTERIOR al instante y programa la parada de
  la EXTERIOR tras el margen `M` (**10 s** en `ALMACEN_BEBIDAS`) para registrar cómo se va el individuo.
- **RF-106.4**: el cierre de puerta con presencia interior **no** termina la visita (se mantiene
  F81/RF-104.4).
- **RF-106.5**: `warehouse.occupied` pasa a significar **presencia real** (`PRESENT`→`true` /
  `ABSENT`→`false` / `UNKNOWN`→visita activa sin salida). Es un **cambio de semántica de contrato**; el
  único consumidor es el panel `/almacen`.
- **RF-106.6**: **sin cuota Tuya** (RF-101 intacto) y **no regresión**: la regresión completa termina
  con **0 failures** y marcadores F83 (**BLOCK 56**).
- **Nota**: revisa parcialmente **RF-103.4** (la fase ya no se recoloca a `inside` por un `PRESENT`
  anterior) y **RF-104.5** (el fallback `UNKNOWN`+visita activa se muestra atenuado, nunca como
  presencia afirmada).

---

# Fase 84: Antiruido del radar del almacén y reproducción fiel de la puerta (RF-107 / RF-108)

**Motivo**: la madrugada del 2026-10-06 el radar del almacén (24G V3, room 12) emitió 73 secuencias
`move`→`presence`→`none` con la sala vacía; F80 las acepta al instante (con o sin contexto) y cada
una creó una visita `entry_trigger=PRESENCE` y grabó clips (~1,1 GB). El dato crudo de un falso
positivo es **indistinguible** del de una entrada real (mismo DP `presence_state`), y F80 se mantiene
por requisito del operador (la presencia debe crear/grabar con o sin contexto, p. ej. volver a entrar
con la puerta abierta). La separación se hace con **evidencia del propio radar**: una persona en
movimiento reemite transiciones (`move`/`presence`) mientras que el fantasma es un parpadeo único
(1 `move` + 1 `presence`). Además, la reproducción de visitas pintaba la puerta de forma sintética
(`phase=enter/exit`) aunque el sensor MC400D no la hubiese abierto.

## RF-107: Antiruido del radar del almacén (visita provisional + evidencia)
- **RF-107.1**: F80 se mantiene intacto: en `ALMACEN_BEBIDAS` todo `PRESENT` del radar (provider TUYA,
  `presence` **o** `move`) es creíble al instante, con o sin contexto; crea la visita
  (`entry_trigger=PRESENCE`) y arranca ambas cámaras desde el primer segundo. Volver a detectar
  presencia (p. ej. tras dejar la puerta abierta) vuelve a crear visita y grabar.
- **RF-107.2**: Al terminar un episodio de una visita iniciada **solo por presencia**
  (`entry_trigger='PRESENCE'`), el motor clasifica el episodio como **real** si se cumple al menos una
  condición de evidencia:
  - `moves` (eventos `move` distintos) ≥ `warehouse_presence_min_moves` (def. **2**), **o**
  - eventos `PRESENT` distintos (move+presence, incluidos los auditados como `noop`) ≥
    `warehouse_presence_min_events` (def. **3**), **o**
  - duración del episodio ≥ `warehouse_presence_static_seconds` (def. **300 s**), **o**
  - un evento `PROXIMITY` aplicado dentro del episodio (evidencia adicional; **no** es un requisito
    de contexto ni un veto).
- **RF-107.3**: Si el episodio **no** tiene evidencia, la visita pasa a `outcome='NOISE'`, se solicita
  el descarte de sus clips (`discard_requested=1`, el recorder borra los ficheros) y queda **oculta
  por defecto** en `GET /almacen-api/visits` (visible con `include_noise=1` o `outcome=NOISE`). No
  genera basura visible ni conserva vídeo del falso positivo.
- **RF-107.4**: Con evidencia, el comportamiento es el actual: `outcome='ENTERED'`, clips
  conservados, `ABSENT`/`DOOR_CLOSE_ABSENT` → `EXIT_PENDING` con margen `M` (F81/F83).
- **RF-107.5**: Los umbrales son configurables por tipo de sala
  (`room_types.warehouse_presence_min_moves|min_events|static_seconds`, migración `0122`), con los
  valores por defecto anteriores. Ajustarlos no requiere desplegar.
- **RF-107.6**: **Sin tocar el detector** (ni `far_detection`, ni `sensitivity`, ni orientación) y
  **sin cuota Tuya**: la evidencia sale de `presence_events` (push ya persistido) y de la BD.
- **RF-107.7**: Las visitas `NOISE` se conservan como auditoría (no se borran filas); la consulta por
  id sigue disponible.
- **RF-107.8**: **No regresión**: la regresión completa termina con **0 failures**; los tests F80
  existentes permanecen válidos (la credibilidad del radar no cambia) y se añade **BLOCK 57**.

## RF-108: Reproducción fiel de la puerta en las visitas (RF-108)
- **RF-108.1**: `GET /almacen-api/visits/{id}` expone **aditivamente** `visit.door`
  (`{ state_at_start, events[] }`): `state_at_start` es el último valor aplicado de `PROXIMITY`
  anterior al inicio de la visita (`OPEN`/`CLOSED`/`null`) y `events` la lista de eventos
  `PROXIMITY` aplicados (`OPEN`/`CLOSED` + `occurred_at`) que caen en la ventana de la visita.
- **RF-108.2**: `visit-playback.js` deriva `doorOpen` de esos intervalos reales OPEN→CLOSED. **Nunca**
  inventa una apertura: sin eventos de puerta en la visita, la puerta se muestra cerrada. La fase y el
  movimiento del monigote no cambian.
- **RF-108.3**: Compatibilidad: si la respuesta no trae `door` (cliente antiguo), se conserva el
  comportamiento sintético previo como fallback.
- **RF-108.4**: Sin cuota Tuya y sin cambios en el motor ni en el resto de contratos.

---

# Fase 85: Modelo de detección del pack almacén, puerta fiel y re-entradas (RF-109…RF-114)

**Motivo**: el 2026-10-06 (13:34–13:43, sala 12) se detectaron dos fallos:

1. La secuencia *entrar → `ABSENT` → re-entrar a los ~6 s* se fusionó en **una** visita: el motor
   reabría la misma visita en `EXIT_PENDING + PRESENT` (`WarehouseRecordingDecision`), de modo que la
   re-entrada no quedó como visita propia.
2. El push `CLOSED` de la puerta (MC400D, edge-triggered) no llegó por Tuya. Sin el resync periódico
   (derogado en F74) y con la relectura F75 solo al abrir el panel con cooldown de 30 min,
   `iot_sessions.door_state` quedó `OPEN` y el croquis no marcó la puerta como cerrada.

Además, el operador fija el **modelo de detección del pack almacén**, que es **distinto** del
`/dashboard` de habitaciones de hotel y que se documenta aquí como contrato de comportamiento. El
`/dashboard` **no se modifica**.

## RF-109: Modelo de entrada/salida del pack almacén

- **RF-109.1**: En un pack `ALMACEN_BEBIDAS`, la **entrada** se detecta por el **primer** disparador
  de: `QR_OK`, `DOOR_OPEN` (sensor físico de puerta) o `PRESENCE`. Ese primero define
  `warehouse_visits.entry_trigger` (`QR`/`DOOR`/`PRESENCE`).
- **RF-109.2**: Dentro del **mismo ciclo**, un disparador posterior **no** crea otra visita ni cambia
  el `entry_trigger` (p. ej. QR + apertura + presencia = 1 visita con trigger `QR`). La deduplicación
  usa el estado de `warehouse_state.state`.
- **RF-109.3**: La **salida** se determina al **dejar de haber presencia** (`PRESENT`→`ABSENT`, o
  `DOOR_CLOSE_ABSENT` con ausencia). Se fija `exited_at`.
- **RF-109.4**: Una **re-entrada** tras una salida acreditada (`ABSENT`) crea **siempre una visita
  nueva**, aunque la puerta siga abierta y aunque el margen exterior `M` de la visita anterior no
  haya expirado. La visita anterior se cierra en su `exited_at`; su clip EXTERIOR puede terminar con
  el margen `M` (o al reanudar la grabación de la nueva visita).
- **RF-109.5**: Este modelo es exclusivo de packs `ALMACEN_BEBIDAS`; el flujo de habitaciones de hotel
  del `/dashboard` no cambia.

## RF-110: Fallbacks por disparador (casos de error de entrada)

- **RF-110.1**: `QR_OK` sin apertura de puerta y sin presencia dentro de `X`
  (`warehouse_confirm_seconds`): no hubo entrada. Se descartan **todas** las grabaciones de la
  tentativa (INTERIOR y EXTERIOR) y la visita queda `NO_SHOW` (oculta por defecto, RF-102.3). Revisa
  el comportamiento previo de `EXTERIOR_ONLY` (que conservaba el clip exterior).
- **RF-110.2**: `DOOR_OPEN` sin presencia dentro de `X`: no hubo entrada; se descartan ambas
  grabaciones y la visita queda `NO_SHOW`.
- **RF-110.3**: `QR_OK` + apertura de puerta pero sin presencia dentro de `X`: se trata como
  RF-110.1 (descartar todo).
- **RF-110.4**: `PRESENCE` sin `QR_OK` ni apertura: es una entrada válida
  (`entry_trigger='PRESENCE'`, RF-103). Aplica la evidencia de RF-112.
- **RF-110.5**: Un disparador ya usado en la tentativa no vuelve a disparar por sí solo (un segundo
  `DOOR_OPEN` en `QR_PENDING`/`RECORDING_INSIDE`/`EXIT_PENDING` no crea visita; la re-entrada la
  produce el `PRESENT` tras el `ABSENT`, RF-109.4).
- **RF-110.6**: El descarte usa el camino existente (`discard_requested=1`); el recorder borra los
  ficheros (F64/F73) y no se conserva vídeo de la tentativa.
- **RF-110.7**: Un fallo de sensor (push perdido) **no** se resuelve sondeando en bucle: aplica
  RF-111 (sonda acotada) y RF-101 (sin poller).

## RF-111: Estado de puerta fiel y recuperación acotada (sin poller)

- **RF-111.1**: Se mantiene el último estado de puerta conocido (RF-83) y el marcado `door_stale`
  (RF-94); un `OPEN` viejo se pinta `PUERTA SIN DATOS`.
- **RF-111.2**: `POST /almacen-api/sensors/refresh` permite **una** lectura REST del sensor de
  puerta **aunque el cooldown esté vigente** cuando `live.door_stale === true` **y** existe un evento
  `PROXIMITY` aplicado posterior a `devices.meta_json.status_probed_at` (transición sin resolver). En
  cualquier otro caso se mantiene el cooldown (`throttled`, sin gastar crédito).
- **RF-111.3**: El panel `/almacen` ejecuta esa lectura **una sola vez** al abrirse y cuando observa
  `door_stale` en el SSE; **nunca** por temporizador periódico (RF-88/RF-101 intactos). El botón
  "Actualizar estado" sigue forzando la lectura.
- **RF-111.4**: La apertura manual del panel (`POST /almacen-api/door/open`) emite al motor del
  almacén `EV_DOOR_OPEN` con fuente `panel` (no `SIMULATED`), para no depender solo del push del
  sensor. No altera la semántica del relé ni el resto de contratos.
- **RF-111.5**: Sin cuota extra: la sonda respeta y contabiliza el presupuesto compartido
  (`api/run/tuya-quota.json`); no se introduce ningún proceso de sondeo continuo.

## RF-112: Evidencia de re-entradas tras un ciclo real (revisa RF-107.2)

- **RF-112.1**: Una visita iniciada por `PRESENCE` que ocurre **inmediatamente después** de una
  visita real (`entry_trigger IN ('DOOR','QR')`, `outcome='ENTERED'`) **cerrada** en la misma sala
  dentro de la ventana `warehouse_reentry_context_seconds` (def. **300 s**) se considera **real**
  (no `NOISE`), aunque su episodio de radar tenga un solo `move`.
- **RF-112.2**: Los falsos positivos **sin** ciclo real reciente siguen clasificándose `NOISE`
  (RF-107.3); no se relaja el umbral global `min_moves`/`min_events`.
- **RF-112.3**: El umbral de contexto es configurable por tipo de sala
  (`room_types.warehouse_reentry_context_seconds`), sin desplegar.

## RF-113: Visibilidad y auditoría en el panel

- **RF-113.1**: El filtro de visitas de `/almacen` incluye la opción `NOISE` (falsos positivos) y un
  control para mostrar `NO_SHOW` y `NOISE`; por defecto se mantiene el comportamiento F79/F84
  (ocultos).
- **RF-113.2**: La UI no introduce rutas nuevas: usa `outcome=NOISE` / `include_noise=1` /
  `include_no_show=1` ya existentes.

## RF-114: No regresión

- **RF-114.1**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**.
- **RF-114.2**: Los tests del `/dashboard` de habitaciones permanecen verdes; este modelo no los toca.
- **RF-114.3**: Se añade un bloque nuevo al runner (**BLOCK 58**) con marcadores F85 y units
  (`WarehouseRecordingDecisionTest`, `WarehouseReentryTest`, `PresenceEvidenceTest`,
  `croquis-logic.test.js`).

---

# Fase 86: Puerta fiel ante reportes repetidos y re-entrada con contexto (RF-115)

**Motivo**: el 2026-10-06, con la puerta atascada en `OPEN` por un `CLOSED` perdido, una apertura
real (14:36:46) llegó como `PROXIMITY=OPEN` con el **mismo valor** y se descartó como `noop`: no
refrescó `last_open_at`/`last_door_event_at`, no reseteó `door_stale`, no empujó al panel (SSE) y no
avisó al motor (la visita salió `PRESENCE` en vez de `DOOR`). Además, la evidencia de re-entrada de
F85/RF-112 podía confirmar fantasmas del radar con la puerta cerrada.

## RF-115: Frescura de puerta y re-entrada con contexto

- **RF-115.1**: Un `PROXIMITY` real (provider TUYA, `meta.source != 'resync'`) con el **mismo valor**
  que el último aplicado y un **instante nuevo** se clasifica `refresh`: **no** cambia
  `door_state`, pero actualiza `last_door_event_at` y `last_open_at`/`last_close_at`.
- **RF-115.2**: El `refresh` de puerta dispara los **mismos efectos post-commit** que un APPLY de
  puerta: luz (F28) y motor del almacén (`EV_DOOR_OPEN`/`EV_DOOR_CLOSE`); un `OPEN` refrescado en
  `IDLE` crea visita `DOOR`.
- **RF-115.3**: El resync REST (`meta.source='resync'`) sigue en `noop` (mantiene F77.5). El sondeo
  bajo demanda `POST /almacen-api/sensors/refresh` **sí** refresca (acción explícita del usuario).
- **RF-115.4**: La confirmación de re-entrada (RF-112) exige además **contexto de puerta**
  (`iot_sessions.door_state='OPEN'`); un episodio de radar con la puerta cerrada no se confirma por
  el mero hecho de haber una visita real reciente.
- **RF-115.5**: `presence_events.discard_reason` admite el valor **aditivo** `refresh`
  (`VARCHAR(16)`, sin migración).
- **RF-115.6**: **No regresión**: la regresión completa termina con **0 failures**; **BLOCK 59**
  nuevo con marcadores F86. Sin cambios de UI (decisión del operador: el sensor manda).

---

# Fase 87: Veracidad de presencia y limpieza de grabaciones del almacén (RF-116…RF-121)

**Motivo** (2026-10-08): el panel `/almacen` muestra el monigote "dentro" con la sala vacía, las
visitas fantasma se confirman como reales y los clips NOISE no se borran. Evidencia en vivo:
`iot_sessions.presence_state=PRESENT` durante **9 min** con el almacén vacío (08:40:47→08:50:04) →
`warehouse_state=RECORDING_INSIDE` y visita 896 `ENTERED` con **557 s**; **410 grabaciones NOISE en
`SAVED` = 4,7 GB** (el tope F73 de 60 s las finaliza antes de que llegue el descarte); ~25–30 visitas
NOISE/hora; `warehouse-retention.php` no se ejecuta desde ningún timer/cron.

## RF-116: Frescura y credibilidad de la presencia del almacén

- **RF-116.1**: `GET /almacen-api/state` añade de forma **aditiva** `live.presence_stale` (bool),
  calculado desde `iot_sessions.last_presence_event_at` con umbral `PRESENCE_STALE_SECONDS`
  (configurable; por defecto **180 s**). `presence_age_seconds` se conserva como diagnóstico.
- **RF-116.2**: Cuando `presence_stale=true`, el panel **no afirma** presencia: el chip pasa a
  "SIN DATOS" y `warehouse.occupied=false`; el monigote no se pinta dentro. **La visita del motor
  no se cierra** por antigüedad de señal (decisión del operador: no cortar una estancia real
  silenciosa).
- **RF-116.3**: La frescura se difunde por SSE (entra en el fingerprint) sin campos que cambien
  cada segundo. Sin rutas nuevas y sin sondeo a Tuya.

## RF-117: Evidencia reforzada de las visitas disparadas por presencia

- **RF-117.1**: `PresenceEvidence::isConfirmed` confirma una visita iniciada **solo** por presencia
  únicamente si se cumple alguna de estas condiciones:
  - `moves >= min_moves` (eventos `move` distintos; defecto 2), **o**
  - hubo un evento de puerta `PROXIMITY` aplicado dentro del episodio, **o**
  - duración `>= static_seconds` (configurable; defecto **1800 s**).
- **RF-117.2**: Se **elimina** el criterio `events >= min_events` (contaba `presence` no-op y
  confirmaba parpadeos `m1 p2`). La columna `warehouse_presence_min_events` se conserva por
  compatibilidad, sin efecto en la decisión.
- **RF-117.3**: Migración `0124`: `warehouse_presence_static_seconds` pasa a `1800` (default y valor
  de `ALMACEN_BEBIDAS`), idempotente.
- **RF-117.4**: Se mantienen sin cambios el contexto de re-entrada F85 (`warehouse_reentry_context_seconds`)
  y el requisito de puerta abierta F86/RF-115.4.

## RF-118: Grabación fiel al ciclo de puerta

- **RF-118.1**: En `STATE_RECORDING_INSIDE`, un `EV_DOOR_OPEN` real (no-op actual) devuelve la acción
  `A_ENSURE_RECORDING`.
- **RF-118.2**: `WarehouseRecordingService` ejecuta `A_ENSURE_RECORDING`: si la visita no tiene
  ninguna grabación `PENDING`/`RECORDING`, arranca EXT+INT del episodio actual; si ya hay una
  activa, no hace nada. No se encadenan clips por tiempo (el tope F73 de 60 s se mantiene).
- **RF-118.3**: Una apertura real de puerta nunca deja la visita sin grabación por venir de un
  estado heredado de un fantasma de radar.

## RF-119: Descarte efectivo de clips (incluidos los finalizados por el tope)

- **RF-119.1**: `requestDiscard` marca `discard_requested=1, stop_requested=1` en **todas** las
  filas de la visita/posición con `status <> 'DISCARDED'` (incluye `SAVED`, `PENDING`, `RECORDING`,
  `FAILED`), no solo `PENDING`/`RECORDING`.
- **RF-119.2**: El recorder procesa las filas `SAVED`/`PENDING`/`FAILED` con `discard_requested=1`:
  borra el fichero y el póster (si los hay) y las pasa a `DISCARDED` con `stopped_at`.
- **RF-119.3**: Limpieza puntual de los clips NOISE históricos (`status='SAVED'` con visita
  `outcome='NOISE'`) mediante `warehouse-purge`/retención.

## RF-120: Retención automática del almacén

- **RF-120.1**: Nuevo par systemd `cerraduras-warehouse-retention.service` + `.timer` (diario) que
  ejecuta `bin/warehouse-retention.php`.
- **RF-120.2**: `start-all.sh` habilita/arranca el timer si el unit está instalado (sin duplicar);
  `stop-all.sh` lo detiene.
- **RF-120.3**: `system_settings.warehouse.retention_days` queda declarado (migración `0124`);
  `1` en pruebas, `0` desactiva el borrado.

## RF-121: Sin cuota Tuya / no regresión

- **RF-121.1**: Ningún cambio añade llamadas a la API REST de Tuya ni temporizadores de sondeo
  (F74/RF-87 y F78/RF-101 intactos).
- **RF-121.2**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**.
- **RF-121.3**: Se añade **BLOCK 60** al runner con marcadores F87 y se actualizan los units
  `PresenceEvidenceTest`, `WarehouseRecordingDecisionTest` y `croquis-logic.test.js`.
- **RF-121.4**: La UI del `/dashboard` de habitaciones no se toca.

---

# Fase 88: Presencia robusta del almacén por fusión de sensores (RF-122…RF-126)

**Motivo** (2026-10-08): el radar 24G emite con la sala vacía un ciclo `move` → `presence` → `none`
cada 1–3 min (`source=real`). F80 acepta el primer `PRESENT` al instante → visita + grabación; el
tope F73 corta a 60 s y F87 lo marca `NOISE`, pero **el ciclo se repite continuamente** (visitas
920–931 seguidas). El radar es la única señal y no es fiable. Se introduce un sistema de presencia
por **fusión de sensores**: la presencia se confirma con **evidencia física** (movimiento de cámara
o ciclo de puerta); el radar solo **mantiene** la ocupación.

## RF-122: Worker de movimiento de cámaras (nuevo, local, sin cuota Tuya)

- **RF-122.1**: `bin/camera-motion-worker.js` (Node) mantiene un `ffmpeg` por cámara habilitada del
  almacén, leyendo el **restream RTSP de go2rtc** (`rtsp://127.0.0.1:8554/<stream>`) para compartir
  la conexión con las cámaras, a baja resolución y en escala de grises.
- **RF-122.2**: Detecta movimiento por diferencia de frames (umbral de píxel + % mínimo de píxeles
  cambiados) con **histéresis** (K de N frames) y anti-rebote, y publica
  `POST /almacen-api/motion {device_id}` al iniciar un episodio de movimiento.
- **RF-122.3**: Se reconecta si `ffmpeg` muere; **nunca** registra la URL RTSP. Sin llamadas a Tuya.
  Gestionado por systemd (`cerraduras-camera-motion.service`, `Restart=always`) y por
  `start-all.sh`/`stop-all.sh`.
- **RF-122.4**: Parámetros por `.env`: `CAMERA_MOTION_FPS`, `CAMERA_MOTION_SCALE`,
  `CAMERA_MOTION_THRESHOLD`, `CAMERA_MOTION_MIN_PCT`, `CAMERA_MOTION_MIN_FRAMES`.

## RF-123: Fusión de presencia (cámara + puerta + radar)

- **RF-123.1**: Migración `0125`: `devices.last_motion_at DATETIME(3) NULL`.
- **RF-123.2**: `POST /almacen-api/motion` valida un dispositivo `CAMERA` del almacén y actualiza
  `last_motion_at`; `/almacen-api/cameras` y el bloque `live` lo exponen de forma **aditiva**.
- **RF-123.3**: Un `PRESENT` de radar (`provider=TUYA`) en una sala `ALMACEN_BEBIDAS` solo se
  **aplica** si hay evidencia física: movimiento de la cámara **INTERIOR** dentro de
  `FUSION_MOTION_WINDOW_SECONDS` (def. **20**) **o** un evento de puerta dentro de
  `FUSION_DOOR_WINDOW_SECONDS` (def. **90**). Si no, se audita con `discard_reason='uncorroborated'`
  y **no** se aplica: no se crea visita ni grabación.
- **RF-123.4**: `FUSION_INCLUDE_EXTERIOR` (def. `false`) permite que el movimiento de la cámara
  EXTERIOR también corrobore. Si la sala no tiene cámara INTERIOR, solo la puerta corrobora (modo
  degradado).
- **RF-123.5**: `ABSENT` (`none`) siempre se aplica. Los eventos de puerta siguen alimentando al
  motor de grabación como hasta ahora (F85/F86).
- **RF-123.6**: **Fail-safe**: si no hay `last_motion_at` (worker caído), el radar aislado se
  rechaza; un ciclo de puerta sigue confirmando (no se pierde una entrada real).

## RF-124: Panel y observabilidad

- **RF-124.1**: El croquis y `warehouse.occupied` reflejan la presencia fusionada; se mantiene
  `presence_stale` (F87). Se expone `live.motion_active` (aditivo).
- **RF-124.2**: `/almacen-api/cameras` incluye `last_motion_at` y `motion_active` por cámara.

## RF-125: Diagnóstico y hardware

- **RF-125.1**: `bin/presence-fusion-report.php` cruza `presence_events` con `last_motion_at` de un
  periodo (solo lectura, sin cuota) para cuantificar fantasmas y validar umbrales.
- **RF-125.2**: Documentar la revisión del **MC400D** (se atasca en `OPEN`; `door_stale`) y la
  **recalibración del 24G** (`far_detection`/`sensitivity`/orientación).

## RF-126: Sin cuota / no regresión

- **RF-126.1**: Ningún cambio añade llamadas a la API REST de Tuya ni temporizadores de sondeo
  (F74/RF-87 y F78/RF-101 intactos).
- **RF-126.2**: La regresión completa (`bash api/bin/run-tests.sh`) termina con **0 failures**;
  **BLOCK 61** nuevo con marcadores F88 y units (`SensorEventDecisionTest`, `IotSessionServiceTest`,
  `camera-motion-worker.test.js`).
- **RF-126.3**: La UI del `/dashboard` de habitaciones no se toca.

---

# Fase 89: Firmware productivo para la base nueva R35D-B (RF-127…RF-132)

**Motivo** (2026-10-19): la base definitiva ya está validada a nivel de hardware
(`r35d-basic-test.ino`), pero el firmware productivo sigue siendo el del prototipo
(GM65 por USB Host, relé GPIO16 activo-bajo, pulsador GPIO4). Se crea el sketch
definitivo partiendo del productivo y cambiando **solo** el hardware.

## RF-127: Base y continuidad productiva

- **RF-127.1**: El sketch nuevo se crea en
  `docs/esp32-qr-reader/scanner-relay-prod-r35d.ino` partiendo de
  `scanner-relay-prod-12v-robusto-lowpower.ino`; no es una reescritura desde cero.
- **RF-127.2**: Conserva WiFiManager/NVS, wipe de WiFi por build nuevo, credencial
  individual `device-cred`, TLS con CA embebida, NTP, `/api/v1/qr/validate`,
  health, heartbeat, command-queue (`check`), identify, announce de fábrica,
  watchdog de 60 s, mitigaciones de brownout, prioridad del QR y keep-alive.
- **RF-127.3**: No cambia ningún contrato HTTP ni endpoint existente.

## RF-128: Adaptación al hardware nuevo

- **RF-128.1**: Elimina el host USB y sus callbacks. No incluye ni inicializa la
  librería del host USB.
- **RF-128.2**: Lee el R35D-B por UART1 a **9600 8N1**, RX=GPIO18, TX=GPIO17,
  DIR=GPIO7 (LOW=lectura, HIGH=escritura), texto ASCII plano + CRLF. Inicializa
  `Serial1` en `setup()`, después de `initVariant()`, y amplía el buffer RX para
  un JWT de ~200 bytes.
- **RF-128.3**: La cerradura usa GPIO15 **activo-alto** y la secuencia validada
  del proveedor: 250 ms HIGH + 125×(1 ms ON / 1 ms OFF) + 30×(5 ms ON / 5 ms OFF)
  + LOW final. No reutiliza `relayOn`/`relayOff` ni el reposo tri-state.
- **RF-128.4**: La secuencia no bloquea `loop()`/TLS: corre en una tarea FreeRTOS
  dedicada, replica los tiempos y termina siempre en LOW.
- **RF-128.5**: LEDs externos rojo GPIO1 y verde GPIO2. Por defecto rojo ON,
  verde OFF; al abrir, verde ON y rojo OFF durante 3 s y después vuelve al estado
  cerrado. El LED verde integrado (GPIO15) no se usa como indicador.
- **RF-128.6**: El pulsador de identify y el reset de provisioning pasan a GPIO9
  (`INPUT_PULLUP`, LOW = pulsado). Mantenerlo al arrancar borra solo las
  credenciales WiFi y reabre el portal, como GPIO4 en el prototipo.
- **RF-128.7**: Los códigos de diagnóstico de arranque (1 normal, 2 cuelgue SW,
  3 brownout) usan el LED rojo externo y vuelven a rojo fijo; no usan el verde.

## RF-129: Lectura QR, autoridad de la API y antirrebote

- **RF-129.1**: El pre-filtro del R35D-B descarta vacío, no imprimible y longitud
  mínima, pero **no** exige dos puntos ni un formato JWT concreto. El texto puede
  ser un JWT de ~200 bytes.
- **RF-129.2**: No se hardcodea ningún token de prueba. Todo texto válido se envía
  a `/api/v1/qr/validate` y la cerradura solo se acciona con **HTTP 200**.
- **RF-129.3**: Se mantiene un cooldown/debounce de 2 s para el mismo token.
- **RF-129.4**: Las lecturas descartadas se reportan de forma diferida a
  `/api/v1/devices/qr-rejected` con `len`/`dots`/hex y `fw="r35d-prod"`.

## RF-130: Operación segura y no regresión

- **RF-130.1**: La red no se usa con la cerradura activa: heartbeat periódico,
  SCANNER, announce e identify se difieren mientras `relayPulsing`.
- **RF-130.2**: El firmware no introduce polling ni llamadas a la API REST de
  Tuya (F74/RF-87 y F78/RF-101 intactos).
- **RF-130.3**: El sketch del prototipo no se modifica ni se flashea en la base
  nueva; el sketch nuevo no se flashea en la base antigua.

## RF-131: Verificación

- **RF-131.1**: Compila para `esp32:esp32:esp32s3usbotg` sin errores.
- **RF-131.2**: Unit estático `R35dProductionSketchTest.php` que verifica pines,
  protocolo, secuencia, LEDs, botón, endpoints, ausencia de USB Host, ausencia
  del token local y ausencia de polling Tuya.
- **RF-131.3**: Regresión completa `bash api/bin/run-tests.sh` con 0 failures.
- **RF-131.4**: Validación física en la placa nueva: QR válido abre, QR inválido
  no abre, LEDs correctos, identify GPIO9, heartbeat/command-queue, WiFi/TLS.


# Fase 93: Calibración, filtrado y veracidad de sensores (puerta y presencia)

**Motivo**: el sistema ya recibe puerta y presencia por push (Tuya/Zigbee) y tiene un
filtro radar (`RadarPresenceDecision`), pero faltaba un procedimiento medible de
calibración y varios bordes podían producir efectos falsos: una **ausencia candidata
cerraba la presencia** (`apply=true` sin evidencia suficiente), el **contacto cacheado**
podía refrescar la puerta Zigbee, la decisión radar no estaba serializada con la sesión,
el histórico usaba un `LIMIT` fijo y el calibrador solo atendía Tuya. Esta fase cierra
esos bordes y añade la instrumentación necesaria para calibrar con datos reales.

## RF-154: Presencia con evidencia temporal e histéresis

- **RF-154.1**: El modo radar se resuelve por sala. En el almacén se hereda
  `room_types.presence_mode`; en una sala normal solo se activa con
  `rooms.presence_mode_override` explícito. Sin override, el flujo de estancia/F48 no
  cambia.
- **RF-154.2**: Ni un `PRESENT` ni un `ABSENT` **candidato** alteran la ocupación
  efectiva: se auditan con `discard_reason` (`candidate`/`uncorroborated`/
  `candidate_absent`) y no crean visitas, grabaciones, luces ni salidas. Solo una
  decisión confirmada se aplica.
- **RF-154.3**: La decisión radar se calcula dentro de la transacción y con la sesión
  bloqueada. El histórico se acota por **tiempo** (todas las ventanas configuradas,
  con margen), nunca por un número arbitrario de filas.
- **RF-154.4**: La frescura (`stale`) sigue siendo una marca de comunicación: un sensor
  mudo no equivale a ausencia ni cierra la ocupación.
- **RF-154.5**: Se mantiene la prohibición de pollers y de llamadas periódicas a Tuya.

## RF-155: Puerta fiel por transporte

- **RF-155.1**: La puerta mostrada y aplicada sigue al contacto físico; el comando del
  relé no la abre.
- **RF-155.2**: En Zigbee, solo un evento cuyo `meta.entity = contact` es un reporte
  real de la puerta. Los campos `contact` cacheados que viajan en payloads de presencia,
  batería o iluminancia **no** refrescan la frescura ni crean transiciones.
- **RF-155.3**: Un reporte real de puerta con el mismo valor y un instante nuevo
  refresca la frescura sin cambiar el estado (F86/RF-115), también en Zigbee.
- **RF-155.4**: El arranque (`bootstrap`) siembra estado sin tratarse como transición.

## RF-156: Calibración del radar Zigbee sin cuota

- **RF-156.1**: `GET /dashboard-api/presence-calibrate/status?room_id=N` atiende ambos
  transportes. Para Zigbee devuelve `transport: ZIGBEE2MQTT`, `dp_caps`, los valores
  reales recibidos por push y `settings_age_seconds`.
- **RF-156.2**: Zigbee2MQTT publica la configuración del radar en cada reporte de
  presencia; el mapper guarda un snapshot acotado (`meta.settings`) con
  `radar_sensitivity`, `minimum_range`, `maximum_range`, `detection_delay`,
  `fading_time`, `target_distance` e `illuminance`. No se guarda el payload completo.
- **RF-156.3**: `POST /dashboard-api/presence-calibrate/set` publica en `<topic>/set`
  (QoS 1) solo parámetros del radar. Un PUBACK no basta: `applied=true` exige un evento
  **nuevo** cuyo snapshot coincida con lo pedido. Sin confirmación no se guarda.
- **RF-156.4**: La calibración Zigbee no admite `/get` ni sonda REST: no consume cuota
  Tuya ni crea procesos de fondo.
- **RF-156.5**: El panel adapta el modal al transporte y muestra ajustes avanzados solo
  para Zigbee; el guardado conserva un snapshot por dispositivo.

## RF-157: Representación honesta en ambos paneles

- **RF-157.1**: `GET /api/v1/rooms/{id}/live` expone aditivamente `presence_decision`
  (última decisión radar auditada). `/dashboard` distingue `PRESENT?`/`PRESENT` y
  `ABSENT?`/`ABSENT`, con el motivo en el `title`.
- **RF-157.2**: `/almacen` mantiene su croquis; una ausencia candidata muestra
  “AUSENCIA NO CONFIRMADA” y no pinta a la persona fuera mientras la ocupación siga
  vigente.
- **RF-157.3**: Ningún panel presenta una señal atrasada o un candidato como un hecho.

## RF-158: Captura reproducible y criterios de aceptación

- **RF-158.1**: `bin/sensor-capture.php --room=N` registra en JSONL los eventos ya
  persistidos (señal, `applied`, `discard_reason`, decisión radar y `settings`) junto
  con marcas físicas (`--mark=ETIQUETA`). Solo lee la BD local; no sondea Tuya.
- **RF-158.2**: `--analyze=archivo` recalcula la decisión sobre la captura sin efectos y
  resume confirmaciones, candidatos y transiciones.
- **RF-158.3**: La aceptación exige: 10 transiciones normales de puerta correctas,
  ninguna entrada real perdida, ningún efecto falso en sala vacía durante la ventana
  acordada, coherencia panel-servidor y regresión con 0 fallos.
- **RF-158.4**: Los valores finales de calibración y de ventanas se eligen con las
  medidas; el repositorio aporta el procedimiento y la configuración inicial.


# Fase 94: Asistente de verificación física de sensores

**Motivo**: las comprobaciones físicas de F93 necesitaban una herramienta que guiara al
operador paso a paso, validara cada acción en el momento y dejara un registro analizable,
sin depender de una sesión de asistencia y sin procesos de fondo.

## RF-159: Asistente guiado con validación en servidor

- **RF-159.1**: `GET /sensores` sirve una página sin frameworks con pasos ordenados por
  bloques (puerta, radar, calibración, paneles y cierre).
- **RF-159.2**: Cada paso declara acción, resultado esperado y una regla del catálogo
  `assets/sensor-tests.json`; la validación se ejecuta **en el servidor** y no confía en
  reglas enviadas por el cliente.
- **RF-159.3**: Al pulsar `Hecho, validar` se evalúa la ventana desde el inicio del paso y
  se devuelve PASS/FAIL/SKIP con motivo y detalles; el operador puede forzar FAIL o SKIP.
- **RF-159.4**: Los pasos largos (sala vacía, persona inmóvil) indican una duración mínima;
  si no se cumple, el resultado es SKIP con el tiempo medido, no FAIL.
- **RF-159.5**: La UI muestra en vivo el estado de puerta/presencia y los últimos eventos
  (aplicado/descartado y motivo). El refresco es una lectura local a la BD y solo ocurre
  con la pestaña visible.

## RF-160: Corridas persistentes y análisis

- **RF-160.1**: Cada corrida se guarda en `api/run/sensores/<run_id>.json` (estado,
  pasos, evidencias y resumen) y `<run_id>.jsonl` (log append-only de inicio de paso,
  validaciones y ventana de eventos).
- **RF-160.2**: Se pueden listar, abrir, exportar (JSON/Markdown) y finalizar corridas.
  El informe incluye PASS/FAIL/SKIP por paso, motivos, efectos observados y la
  configuración inicial del radar.
- **RF-160.3**: El asistente incluye la calibración del radar Zigbee (mismos endpoints de
  F93) y registra los valores iniciales para poder verificar su restauración.
- **RF-160.4**: Sin pollers ni llamadas a Tuya: solo BD local y MQTT cuando el paso lo
  requiere.


## RF-161: Frescura por último reporte del sensor

- **RF-161.1**: `presence_stale` se calcula desde el último **reporte** de presencia
  (aplicado o descartado), no desde la última transición aplicada. Un radar que repite
  `PRESENT` mantiene la señal fresca aunque no cambie el estado.
- **RF-161.2**: Un evento `stale` (atrasado) no refresca la frescura ni retrocede las
  marcas de orden.
- **RF-161.3**: El estado (`presence_state`) solo cambia con decisiones aplicadas; la
  frescura no altera la ocupación, solo su validez.


# Fase 95: Flujo universal de verificación Zigbee

**Alcance**: los tres dispositivos Zigbee definitivos de `almacenZigbee`:
puerta SONOFF SNZB-04P, radar Tuya ZY-M100-S_2 y luz SONOFF ZBMINIL2.
Sin Tuya cloud, sin cuota y sin pollers. Un único flujo, sin modo experto.

## RF-162: Polaridad automática por dispositivo

- **RF-162.1**: el contacto puede montarse invertido. La app lo detecta con la
  puerta cerrada y lo corrige **solo en ese dispositivo** mediante
  `devices.meta_json.door_polarity` (`normal`|`inverted`).
- **RF-162.2**: la inversión se aplica en el ingress Zigbee antes del dominio, de
  modo que paneles, ventanas y reglas de salida ven la semántica canónica.
- **RF-162.3**: la corrección exige un evento `contact` fresco (≤90 s) y la
  confirmación humana de que la puerta está cerrada; se audita y se puede deshacer.
- **RF-162.4**: al corregir la polaridad se actualiza el estado de sesión a
  `CLOSED` para que el primer ciclo posterior se aplique correctamente.
- **RF-162.5**: la tarjeta de puerta valida 3 ciclos (normal, lento y rápido) con
  secuencia exacta y final cerrado; tolera un ciclo extra, no flapping.

## RF-163: Preflight y dispositivos

- **RF-163.1**: antes de empezar se detectan los 3 dispositivos, transporte,
  última señal, batería, LQI y configuración del radar.
- **RF-163.2**: la tira de dispositivos muestra verde si están reconocidos y con
  señal reciente, rojo si no hay acceso/estado, ámbar si no hay datos.
- **RF-163.3**: puerta y radar son obligatorios; la luz es opcional
  (`NO INSTALADO`) y no bloquea el veredicto.
- **RF-163.4**: la salud distingue dispositivos periódicos y de evento. El radar
  (Router) sin push reciente es `SIN DATOS`; la puerta (SNZB-04P) y la luz
  (ZBMINIL2), que solo emiten al cambiar, muestran `RECONOCIDO` con “sin actividad
  hace X” en verde, nunca `SIN DATOS` ni rojo por silencio.

## RF-164: Ventanas e intentos

- **RF-164.1**: la ventana de un paso empieza al pulsar `Empezar prueba`
  (`attempt/start`), nunca al abrir la tarjeta.
- **RF-164.2**: solo puede haber un intento activo por sala; una segunda petición
  devuelve `409`.
- **RF-164.3**: los intentos son inmutables; repetir un paso crea uno nuevo y el
  anterior queda auditado.
- **RF-164.4**: `stale`/sin señal se trata como `UNVERIFIED`, nunca PASS.
- **RF-164.5**: `SKIP` no cuenta como PASS.

## RF-165: Radar dentro

- **RF-165.1**: detecta presencia **real** (incluye descartes por `no_context`),
  no solo la decisión de dominio.
- **RF-165.2**: exige 30 s de presencia continua; si no detecta en 20 s, la app
  puede subir sensibilidad (+2) y luego alcance (+0,75 m), con confirmación por
  push y máximo 2 escalados.
- **RF-165.3**: si el sensor está stale, el resultado es `UNVERIFIED`.

## RF-166: Radar fuera

- **RF-166.1**: exige 50–60 s de ventana, sin `PRESENT` real tras un margen de
  fading de 20 s, y ausencia final confirmada.
- **RF-166.2**: si detecta de más, baja alcance (−0,75 m) o sensibilidad (−1),
  máximo 2 ajustes, y repite.
- **RF-166.3**: no debe crear visitas, grabaciones ni estancias (`effects_delta`).

## RF-167: Luz y veredicto

- **RF-167.1**: la app envía ON/OFF al gateway Zigbee y espera el estado reportado
  ≤10 s; el técnico confirma físicamente encendido y apagado.
- **RF-167.2**: discrepancia entre telemetría y confirmación humana → FAIL.
- **RF-167.3**: veredicto por dispositivo y global: `CORRECT`, `WITH_RESERVES`,
  `REVIEW`, `INCOMPLETE`, `NOT_EVALUABLE`. Un `FAIL` instalado bloquea el verde.
- **RF-167.4**: el veredicto se da al terminar; el “reposo” de 30 min se comprueba
  después, al reabrir la sala o pulsar `Comprobar reposo`, sin proceso de fondo.

## RF-168: Fichas NFC

- **RF-168.1**: cada ficha tiene un número único y un código único; el código se
  guarda protegido (hash) y solo se muestran los últimos 4 caracteres.
- **RF-168.2**: una ficha puede estar `AVAILABLE`, `ASSIGNED` o `DISABLED`.
- **RF-168.3**: una ficha asignada no puede asignarse a otra llave vigente; al
  revocar la llave vuelve a estar disponible.
- **RF-168.4**: la integración con lectores NFC no forma parte de esta fase.

## RF-169: Roles operativos

- **RF-169.1**: se añaden los roles Encargado, Camarero y Dirección; Limpieza ya
  existía. Los roles determinan los permisos por tipo de sala.
- **RF-169.2**: el trabajador conserva un único rol. Los permisos de una llave
  individual se copian del rol al crearla y luego pueden personalizarse.

## RF-170: Llaves

- **RF-170.1**: una llave tiene etiqueta, titular (`WORKER` o `ROLE`), tipo
  (`QR` o `NFC`), fin de validez y permisos por tipo de sala o “todos”.
- **RF-170.2**: la llave de trabajador identifica al trabajador y abre sesión.
- **RF-170.3**: la llave de rol es compartida y anónima: no identifica a una
  persona ni crea sesión individual.
- **RF-170.4**: una llave caducada o revocada no ordena abrir la cerradura.
- **RF-170.5**: el QR se genera una vez, puede regenerarse y se descarga como
  imagen PNG desde el panel.
- **RF-170.6**: una llave NFC exige una ficha disponible en el momento de crearse.

## RF-171: Validación desde cualquier lector QR

- **RF-171.1**: `/api/v1/qr/validate`, `/api/v1/workers/qr/validate` y
  `/api/v1/keys/validate` aceptan QR de llave.
- **RF-171.2**: el permiso se evalúa contra el tipo de sala del lector/sala
  indicada; “todos los tipos” incluye tipos creados después.
- **RF-171.3**: toda decisión, concedida o denegada, queda auditada con llave,
  sala, lector, resultado y motivo.

## RF-172: Historial

- **RF-172.1**: se consulta por trabajador, por llave y globalmente, con filtros
  por fecha, sala y resultado.
- **RF-172.2**: las llaves de rol muestran “compartida” y nunca un trabajador
  inventado.

## RF-173: Verificación física del lector RFID del R35D-B

- **RF-173.1**: el diagnóstico debe leer el R35D-B por UART1 9600 8N1
  (RX=18, TX=17, DIR=7 en LOW), sin WiFi, sin API, sin NVS y con GPIO15 en LOW.
- **RF-173.2**: debe volcar cada trama cruda (longitud, terminador, HEX y ASCII)
  y emitir una señal `ALIVE` periódica para distinguir silencio de un monitor
  desconectado.
- **RF-173.3**: antes de flashear el diagnóstico se debe respaldar la flash
  completa; la restauración preferente es escribir ese mismo respaldo.
- **RF-173.4**: la prueba se considera correcta si un QR de control produce una
  trama y el mismo llavero produce el mismo identificador en lecturas repetidas.
- **RF-173.5**: el diagnóstico no introduce polling ni consumo de cuota Tuya.

---

## RF-174: Dos variantes de ESP (cerradura e imán)

- **RF-174.1**: los ESP siguen siendo `kind=RPI`; `subtype` declara el actuador:
  `CERRADURA` (ESP-cerradura) o `IMAN` (ESP-imán).
- **RF-174.2**: un alta o reclamación sin subtipo se interpreta como
  `CERRADURA` para no romper clientes existentes. Los RPI históricos se
  migran a `CERRADURA`.
- **RF-174.3**: el panel permite elegir la variante al crear o reclamar un
  ESP y no permite cambiarla después desde la edición ordinaria.
- **RF-174.4**: el subtipo no cambia el hardware: solo identifica qué sketch
  debe cargarse. La variante declarada por el firmware se registra aparte.

## RF-175: Telemetría de variante y versión del firmware

- **RF-175.1**: el heartbeat del ESP envía `firmware_variant` y
  `firmware_version`; se persisten sin alterar el subtipo configurado.
- **RF-175.2**: si la variante del sketch no coincide con el subtipo del
  panel, el heartbeat responde `variant_mismatch=true` y el desajuste queda
  visible en la respuesta/log del dispositivo.

## RF-176: Canal push de puerta Zigbee para ESP-imán

- **RF-176.1**: el ESP-imán conoce el estado de puerta por el sensor
  `PROXIMITY` con `transport=ZIGBEE2MQTT` de su mismo pack. No se consulta
  Tuya ni se hace `/get` al sensor.
- **RF-176.2**: el canal es `GET /dashboard-api/door-events`, autenticado con
  la credencial individual del ESP; solo puede escuchar la puerta de su pack.
- **RF-176.3**: el snapshot incluye `door_state`, `last_event_id` y
  `contiguous`. `contiguous=true` solo si no se ha perdido ningún evento
  aplicado desde el `since_id` presentado por el ESP.
- **RF-176.4**: si el hueco no es demostrable, el firmware no rearma el imán
  con el estado cacheado: exige una transición nueva del contacto.
- **RF-176.5**: los eventos de puerta se entregan ordenados por id, sin
  replay de eventos antiguos y sin interpretar batería/availability como
  transición.
- **RF-176.6**: sin sondeo periódico a Tuya; el canal usa push MQTT ya
  persistido y una conexión SSE de vida acotada.

## RF-177: Control seguro del imán

- **RF-177.1**: en reposo y con la puerta cerrada, la salida se mantiene con
  alimentación de mantenimiento configurable (ensayo F97.2b: 10 ms ON / 5 ms OFF; continuo y 950/50 conservados para revertir) para no
  sobrecalentar la fuente.
- **RF-177.2**: un QR autorizado corta la corriente de inmediato y espera
  hasta 4 s la apertura física.
- **RF-177.3**: si la puerta no se abre en la ventana, se rearma solo si el
  estado sigue siendo cerrado y el canal es fiable.
- **RF-177.4**: si la puerta se abre, el imán queda sin corriente de forma
  indefinida; ningún temporizador lo rearma.
- **RF-177.5**: al confirmarse el cierre estable (300 ms) se rearma; una
  reapertura durante la confirmación cancela el rearme.
- **RF-177.6**: un arranque o una pérdida de canal se resuelven en OFF hasta
  disponer de snapshot contiguo o de una transición nueva.
- **RF-177.7**: el diagnóstico de dispositivos y el comando `check` nunca
  pulsan el imán. Un único controlador escribe GPIO15.


## RF-168: Evidencia visible de la ventana del intento

- **RF-168.1**: la UI de la puerta solo muestra y cuenta los pares `OPEN → CLOSED`
  de la ventana del intento (`attempt_id`), nunca eventos anteriores.
- **RF-168.2**: el contador es `0/3` al empezar, avanza por pares válidos y habilita
  la validación al llegar a 3. Los eventos de la sala quedan separados como
  diagnóstico y no se suman.
- **RF-168.3**: `GET .../v2/attempt/events` devuelve ciclos, último valor de puerta
  y presencia real (span, continuidad) de la ventana activa.
- **RF-168.4**: los temporizadores de radar (30 s dentro, 60 s fuera) se calculan
  desde la hora del servidor y bloquean validar/ajustar durante la espera; cancelar
  sigue disponible. La validación no se habilita hasta cumplir la evidencia mínima.

## RF-169: Preparación y telemetría de luz

- **RF-169.1**: al empezar la prueba de luz se envía una orden de apagado y se pide
  confirmación humana de que la lámpara está apagada.
- **RF-169.2**: solo aparece la confirmación correspondiente a la última orden.
- **RF-169.3**: la telemetría solo cuenta si procede de un reporte **posterior** a la
  orden; un estado antiguo no se convierte en contradicción. Sin reporte fresco, la
  telemetría queda desconocida y manda la observación humana.
- **RF-169.4**: un fallo de envío o un timeout no se presentan como fallo físico
  demostrado; se ofrece reintentar o cancelar.

# Fase 98: Panel de gestión de llaves (/llaves)

**Motivo**: el encargado del hotel necesita gestionar empleados y llaves de
acceso sin entrar en el panel técnico ni en la administración de fichas NFC. La
herramienta debe ser independiente, muy simple y usable por personas con bajas
capacidades.

**Nota de numeración**: RF-177 ya está asignado en F97 (control seguro del
imán). Para no duplicar identificadores, F98 usa RF-178…RF-184 conservando la
correspondencia funcional 1:1 con la numeración solicitada:

| Solicitado | Documentado | Tema |
|---|---|---|
| RF-177 | RF-178 | Acceso al panel de llaves |
| RF-178 | RF-179 | Permisos del rol `key_manager` |
| RF-179 | RF-180 | Gestión de empleados |
| RF-180 | RF-181 | Gestión y listado de llaves |
| RF-181 | RF-182 | Asistente de creación |
| RF-182 | RF-183 | QR y ficha NFC |
| RF-183 | RF-184 | Edición y desactivación |

## RF-178: Acceso al panel de llaves

- **RF-178.1**: existe una UI independiente servida en `/llaves`
  (`https://cerraduras.duckdns.org/llaves`) con login simple de usuario y
  contraseña. No reutiliza la interfaz de `/panel`.
- **RF-178.2**: se añade el rol CRM `key_manager`. El login reutiliza
  `crm_users`, `crm_sessions`, la cookie `crm_session` y los endpoints
  `POST /api/v1/crm/login`, `POST /api/v1/crm/logout` y `GET /api/v1/crm/me`.
- **RF-178.3**: `/llaves/login` es público. `/llaves` y `/llaves/*` exigen
  sesión con rol `key_manager` o `admin`; sin sesión se redirige a
  `/llaves/login`.
- **RF-178.4**: `key_manager` no puede acceder a `/panel`, a la gestión de
  usuarios CRM ni a la gestión de fichas NFC. Recibe `403` en API y
  redirección a `/llaves` en páginas.
- **RF-178.5**: `admin`, `operator` y `viewer` conservan el acceso actual a
  `/panel`; `key_manager` no altera ese comportamiento.

## RF-179: Permisos del rol key_manager

- **RF-179.1**: el rol `key_manager` recibe exactamente los scopes
  `workers:read`, `workers:write`, `worker-roles:read`, `rooms:read` (solo para
  listar tipos de sala y defaults), `keys:read` y `keys:write`.
- **RF-179.2**: no recibe `nfc-cards:write`, `audit:read`, `rooms:write`,
  `qr:*` ni `locks:*`.
- **RF-179.3**: los permisos se aplican en el servidor al construir el cliente
  sintético de la sesión CRM; la UI solo oculta lo que el servidor ya deniega.
- **RF-179.4**: las rutas `/api/v1/keys/*` pasan a exigir `keys:read` o
  `keys:write` en lugar de `rooms:read`/`rooms:write`.

## RF-180: Gestión de empleados

- **RF-180.1**: la sección Empleados lista trabajadores con búsqueda por
  nombre.
- **RF-180.2**: el alta pide nombre, rol existente y notas opcionales. El rol
  se elige de `GET /api/v1/worker-roles`.
- **RF-180.3**: se puede editar el empleado y darlo de baja lógica. La baja no
  borra su historial ni sus llaves.
- **RF-180.4**: tras crear un empleado se ofrece crear su llave.
- **RF-180.5**: una llave personal de un empleado inactivo no abre; la
  validación existente de `AccessKeyService` sigue siendo la autoridad.

## RF-181: Gestión y listado de llaves

- **RF-181.1**: la sección Llaves lista etiqueta, titular, tipo (`QR`/`Ficha`
  o `NFC`), número de ficha, caducidad y estado (`Activa`, `Caducada`,
  `Desactivada`).
- **RF-181.2**: se puede filtrar por búsqueda, estado y tipo.
- **RF-181.3**: la UI no muestra códigos de ficha ni tokens QR; solo el número
  de ficha y los datos de la llave.

## RF-182: Asistente de creación de llaves

- **RF-182.1**: la creación es un asistente de cuatro pasos:
  1. titular: empleado activo o rol compartido, explicando que la llave
     compartida no identifica a una persona;
  2. tipo `QR` o `Ficha`; para ficha solo se ofrecen las fichas `AVAILABLE`
     mediante el endpoint acotado que devuelve `id` y `number`;
  3. permisos precargados del rol, editables, y caducidad introducida en la
     hora local del hotel y convertida a UTC;
  4. resumen y confirmación de creación.
- **RF-182.2**: si la ficha deja de estar disponible antes de confirmar, la API
  responde `409` con un mensaje claro y la UI recarga las fichas disponibles.
- **RF-182.3**: el titular y el tipo no se pueden cambiar después; para
  corregirlos se crea otra llave.

## RF-183: QR y ficha NFC

- **RF-183.1**: el QR se muestra y se descarga al crear la llave o al
  regenerarlo; después no se puede recuperar.
- **RF-183.2**: regenerar advierte de forma explícita que el QR anterior deja
  de funcionar.
- **RF-183.3**: en una llave de ficha, la UI indica qué ficha física se debe
  entregar, sin exponer su código.

## RF-184: Edición y desactivación

- **RF-184.1**: se puede editar la etiqueta, la caducidad, los permisos y, solo
  si es NFC, la ficha asignada.
- **RF-184.2**: la revocación exige confirmación y desactiva la llave; el
  historial se conserva.
- **RF-184.3**: el titular y el tipo no son editables.

## Requisitos no funcionales de F98

- **NFR-F98.1**: la UI es extremadamente simple, visual y accesible: botones
  grandes con icono y texto, alto contraste, formularios por pasos, mensajes
  claros, sin tablas densas, responsive, navegable por teclado y con foco
  visible.
- **NFR-F98.2**: no se añaden llamadas a Tuya, pollers ni cambios en el
  pipeline de sensores.
- **NFR-F98.3**: `/panel` y sus funcionalidades existentes siguen funcionando
  igual para sus roles actuales.
- **NFR-F98.4**: la UI de `/llaves` no expone códigos de ficha ni tokens.

## RF-185: Identidad corporativa del Hotel Vía Valentia

- **RF-185.1**: `/llaves/login` y `/llaves` muestran el logotipo oficial del
  Hotel Vía Valentia servido desde el propio dominio, sin depender de la web
  externa del hotel.
- **RF-185.2**: la paleta usa el azul `#0c4b7f` y el oro `#dea139` del
  logotipo, sobre fondos claros y cálidos coherentes con la web corporativa.
- **RF-185.3**: los estados conservan su semántica y no dependen solo del
  color: activa, caducada, desactivada y error mantienen texto e indicadores.
- **RF-185.4**: se mantienen contraste, foco visible, tamaños de objetivo y
  navegación por teclado; el oro no se usa como color de texto pequeño.
- **RF-185.5**: no se alteran flujos, permisos, endpoints ni datos de F98.
- **NFR-F98.5**: los tokens de marca se definen una sola vez en
  `brand-tokens.css` y los consumen login y panel.
- **NFR-F98.6**: el cambio no añade dependencias, CDNs ni llamadas externas.


# Fase 96: Calibración guiada del radar

## RF-170: Calidad de la distancia

- **RF-170.1**: `target_distance` se evalúa por ventana (muestras, ceros,
  dispersión); no se usa como verdad absoluta.
- **RF-170.2**: la calidad se clasifica en `good`/`fair`/`poor` con motivo;
  solo `good`/`fair` pueden proponer un alcance por separación de distancias.
- **RF-170.3**: valores 0 no se usan para la mediana pero sí para medir la
  proporción de lecturas vacías.
- **RF-170.4**: cada payload nuevo no se interpreta automáticamente como una
  medición independiente si el campo puede venir cacheado.

## RF-171: Planificador de ajuste

- **RF-171.1**: con medidas interior/exterior utilizables y separación ≥0,3 m,
  propone un `maximum_range` entre ambas, ajustado a la rejilla y con margen
  para cubrir el interior.
- **RF-171.2**: si la distancia no es utilizable, ajusta por comportamiento:
  baja alcance/sensibilidad si detecta fuera; sube sensibilidad/alcance si no
  detecta dentro. Un cambio cada vez.
- **RF-171.3**: respeta mínimos, máximos y pasos; si no quedan ajustes, indica
  recolocar/revisar el montaje.
- **RF-171.4**: no declara calibración correcta solo porque el dispositivo acepte
  la orden.

## RF-172: Sesión de calibración y verificación cruzada

- **RF-172.1**: se guardan medidas interiores y exteriores, con presencia,
  distancia, calidad, configuración y ventana.
- **RF-172.2**: tras un ajuste, la evidencia se reinicia desde el instante de
  aplicación; los reportes anteriores no condenan el candidato nuevo.
- **RF-172.3**: si se aplicó un candidato, se exige una reentrada detectada
  antes de aprobar el exterior.
- **RF-172.4**: se guardan ajustes iniciales y se ofrece restauración verificable
  por reporte nuevo.
- **RF-172.5**: una sola calibración activa por sala; recuperación tras recarga y
  cancelación sin efectos silenciosos.

## RF-173: Panel

- **RF-173.1**: las tarjetas de radar muestran distancia orientativa, calidad,
  número de muestras, presencia y configuración.
- **RF-173.2**: el flujo normal no exige escribir parámetros: botones de medir,
  ajustar, comprobar reentrada, validar y restaurar.
- **RF-173.3**: se distingue “detectado”, “sin datos” y “no verificado”; la
  distancia no fiable se muestra como tal.
- **RF-173.4**: el informe incluye medidas, calidad, ajustes y resultado final.

## RF-186: Acceso al panel de llaves

- **RF-186.1**: existe una UI independiente servida en `/llaves`
  (`https://cerraduras.duckdns.org/llaves`) con login simple de usuario y
  contraseña. No reutiliza la interfaz de `/panel`.
- **RF-186.2**: se añade el rol CRM `key_manager`. El login reutiliza
  `crm_users`, `crm_sessions`, la cookie `crm_session` y los endpoints
  `POST /api/v1/crm/login`, `POST /api/v1/crm/logout` y `GET /api/v1/crm/me`.
- **RF-186.3**: `/llaves/login` es público. `/llaves` y `/llaves/*` exigen
  sesión con rol `key_manager` o `admin`; sin sesión se redirige a
  `/llaves/login`.
- **RF-186.4**: `key_manager` no puede acceder a `/panel`, a la gestión de
  usuarios CRM ni a la gestión de fichas NFC. Recibe `403` en API y
  redirección a `/llaves` en páginas.
- **RF-186.5**: `admin`, `operator` y `viewer` conservan el acceso actual a
  `/panel`; `key_manager` no altera ese comportamiento.

## RF-179: Permisos del rol key_manager

- **RF-179.1**: el rol `key_manager` recibe exactamente los scopes
  `workers:read`, `workers:write`, `worker-roles:read`, `rooms:read` (solo para
  listar tipos de sala y defaults), `keys:read` y `keys:write`.
- **RF-179.2**: no recibe `nfc-cards:write`, `audit:read`, `rooms:write`,
  `qr:*` ni `locks:*`.
- **RF-179.3**: los permisos se aplican en el servidor al construir el cliente
  sintético de la sesión CRM; la UI solo oculta lo que el servidor ya deniega.
- **RF-179.4**: las rutas `/api/v1/keys/*` pasan a exigir `keys:read` o
  `keys:write` en lugar de `rooms:read`/`rooms:write`.

## RF-180: Gestión de empleados

- **RF-180.1**: la sección Empleados lista trabajadores con búsqueda por
  nombre.
- **RF-180.2**: el alta pide nombre, rol existente y notas opcionales. El rol
  se elige de `GET /api/v1/worker-roles`.
- **RF-180.3**: se puede editar el empleado y darlo de baja lógica. La baja no
  borra su historial ni sus llaves.
- **RF-180.4**: tras crear un empleado se ofrece crear su llave.
- **RF-180.5**: una llave personal de un empleado inactivo no abre; la
  validación existente de `AccessKeyService` sigue siendo la autoridad.

## RF-181: Gestión y listado de llaves

- **RF-181.1**: la sección Llaves lista etiqueta, titular, tipo (`QR`/`Ficha`
  o `NFC`), número de ficha, caducidad y estado (`Activa`, `Caducada`,
  `Desactivada`).
- **RF-181.2**: se puede filtrar por búsqueda, estado y tipo.
- **RF-181.3**: la UI no muestra códigos de ficha ni tokens QR; solo el número
  de ficha y los datos de la llave.

## RF-182: Asistente de creación de llaves

- **RF-182.1**: la creación es un asistente de cuatro pasos:
  1. titular: empleado activo o rol compartido, explicando que la llave
     compartida no identifica a una persona;
  2. tipo `QR` o `Ficha`; para ficha solo se ofrecen las fichas `AVAILABLE`
     mediante el endpoint acotado que devuelve `id` y `number`;
  3. permisos precargados del rol, editables, y caducidad introducida en la
     hora local del hotel y convertida a UTC;
  4. resumen y confirmación de creación.
- **RF-182.2**: si la ficha deja de estar disponible antes de confirmar, la API
  responde `409` con un mensaje claro y la UI recarga las fichas disponibles.
- **RF-182.3**: el titular y el tipo no se pueden cambiar después; para
  corregirlos se crea otra llave.

## RF-183: QR y ficha NFC

- **RF-183.1**: el QR se muestra y se descarga al crear la llave o al
  regenerarlo; después no se puede recuperar.
- **RF-183.2**: regenerar advierte de forma explícita que el QR anterior deja
  de funcionar.
- **RF-183.3**: en una llave de ficha, la UI indica qué ficha física se debe
  entregar, sin exponer su código.

## RF-184: Edición y desactivación

- **RF-184.1**: se puede editar la etiqueta, la caducidad, los permisos y, solo
  si es NFC, la ficha asignada.
- **RF-184.2**: la revocación exige confirmación y desactiva la llave; el
  historial se conserva.
- **RF-184.3**: el titular y el tipo no son editables.

## Requisitos no funcionales de F98

- **NFR-F98.1**: la UI es extremadamente simple, visual y accesible: botones
  grandes con icono y texto, alto contraste, formularios por pasos, mensajes
  claros, sin tablas densas, responsive, navegable por teclado y con foco
  visible.
- **NFR-F98.2**: no se añaden llamadas a Tuya, pollers ni cambios en el
  pipeline de sensores.
- **NFR-F98.3**: `/panel` y sus funcionalidades existentes siguen funcionando
  igual para sus roles actuales.
- **NFR-F98.4**: la UI de `/llaves` no expone códigos de ficha ni tokens.

## RF-185: Identidad corporativa del Hotel Vía Valentia

- **RF-185.1**: `/llaves/login` y `/llaves` muestran el logotipo oficial del
  Hotel Vía Valentia servido desde el propio dominio, sin depender de la web
  externa del hotel.
- **RF-185.2**: la paleta usa el azul `#0c4b7f` y el oro `#dea139` del
  logotipo, sobre fondos claros y cálidos coherentes con la web corporativa.
- **RF-185.3**: los estados conservan su semántica y no dependen solo del
  color: activa, caducada, desactivada y error mantienen texto e indicadores.
- **RF-185.4**: se mantienen contraste, foco visible, tamaños de objetivo y
  navegación por teclado; el oro no se usa como color de texto pequeño.
- **RF-185.5**: no se alteran flujos, permisos, endpoints ni datos de F98.
- **NFR-F98.5**: los tokens de marca se definen una sola vez en
  `brand-tokens.css` y los consumen login y panel.
- **NFR-F98.6**: el cambio no añade dependencias, CDNs ni llamadas externas.

## RF-186: Estado físico del contacto independiente del ciclo

- **RF-186.1**: la última lectura física aplicada de un `PROXIMITY` se guarda
  por sala, sensor y transporte en `room_sensor_state`, fuera de `iot_sessions`.
- **RF-186.2**: crear o reiniciar un QR/estancia no borra esa lectura ni apaga
  el imán. El reset sigue limpiando el ciclo en `iot_sessions`.
- **RF-186.3**: un cambio de polaridad o de sensor invalida la proyección con
  una barrera de eventos; no se restaura un estado antiguo a ciegas.
- **RF-186.4**: el operador puede confirmar manualmente `OPEN`/`CLOSED` con
  `confirm=true`; la confirmación fija la posición y una barrera.
- **RF-186.5**: el SSE del imán usa `room_sensor_state` (provider
  `ZIGBEE2MQTT`), no `iot_sessions.door_state`.
- **RF-186.6**: el snapshot incluye `state_source` y `state_updated_at`; una
  confirmación manual es adoptable aunque el hueco no sea contiguo.
- **RF-186.7**: un cierre ordenado del SSE se reconecta de inmediato y no
  corta la salida dentro de la ventana de gracia; una respuesta HTTP distinta
  de 200 no se marca como canal sano.
- **RF-186.8**: el heartbeat publica `actuator_state`, `actuator_reason`,
  `output_on`, `door_link` y `door_state`; el panel los muestra junto al
  subtipo y la versión del firmware.
- **RF-186.9**: tras un hueco de reconexión con estado procedente de eventos,
  el SSE reproduce los eventos aplicados perdidos en orden, para no dejar el
  imán apagado tras un OPEN/CLOSED ocurrido durante el hueco.

---

## F100 — Actualización remota de firmware (OTA) y cambio de variante desde el panel

**Trazabilidad:** RF-190..RF-200 · `design.md §F100` · `contracts.md §F100`

### Objetivo
Actualizar por WiFi el firmware de los ESP32 (ESP-cerradura / ESP-imán) sin acceso
físico, y permitir que el panel cambie la variante de un RPI lanzando la operación
al guardar. La confirmación de éxito solo es válida tras reiniciar con la imagen
esperada.

### Requisitos

- **RF-190 — Catálogo inmutable.** Cada binario publicado declara variante, versión,
  placa, esquema de particiones, protocolo, SHA-256 y tamaño. Publicar una versión
  nueva no actualiza dispositivos por sí solo.
- **RF-191 — Operación fijada.** Al crear una operación se fija el `release_id`
  exacto. Publicar otra versión mientras el equipo está desconectado no cambia el
  destino de la operación existente.
- **RF-192 — Cambio al guardar.** Si el panel guarda un RPI con una variante distinta
  de la efectiva, el backend crea la operación OTA automáticamente. Guardar sin
  cambiar la variante no crea operación.
- **RF-193 — Actualización de la misma variante.** El panel ofrece una acción
  explícita «Actualizar firmware» que selecciona la última versión publicada de la
  variante efectiva.
- **RF-194 — Variante efectiva vs solicitada.** `devices.subtype` es la variante
  efectiva confirmada. La variante solicitada vive en la operación y solo se
  consolida con la confirmación posterior al reinicio.
- **RF-195 — Estados observables.** El panel muestra: esperando, preparando,
  descargando/instalando, verificando, reiniciando, comprobando funcionamiento,
  completado, fallido, revertido, sin confirmación, cancelado y caducado.
- **RF-196 — Persistencia y seguimiento.** Cerrar el panel o recargar la página no
  interrumpe ni pierde la operación. El estado se consulta al servidor mientras la
  operación siga activa.
- **RF-197 — Concurrencia e idempotencia.** Solo puede existir una operación activa
  por dispositivo. Reintentos o mensajes duplicados no crean operaciones ni efectos
  adicionales.
- **RF-198 — Seguridad.** Las rutas del dispositivo exigen credencial vinculada e
  identidad coincidente. Conocer un `external_id` no permite descargar ni confirmar
  una operación ajena. El binario servido se re-verifica contra su SHA-256.
- **RF-199 — Recuperación.** Si la descarga o escritura falla, el firmware anterior
  sigue operativo. El rollback debe configurarse y probarse; una pérdida de
  comunicación se muestra como «Sin confirmación», nunca como completada.
- **RF-200 — Compatibilidad y no regresión.** Los equipos sin OTA se identifican como
  tales y requieren una carga inicial por cable. WiFi/credenciales sobreviven a la
  actualización y al rollback. Se preservan QR, secuencias eléctricas, SSE, LEDs,
  watchdog y heartbeat. No se introduce ningún sondeo periódico a Tuya.

## F101 — Edición fiable de dispositivos en el panel

**Trazabilidad:** RF-201..RF-206 · `design.md §F101` · `contracts.md §F101`

### Objetivo
Corregir el formulario de edición de dispositivos del panel (`/panel` → Dispositivos)
para que cualquier campo pueda editarse y guardarse de forma verificable. El síntoma
reportado fue que, al editar un dispositivo RPI, pulsar la otra variante del ESP no
cambiaba la selección visible.

### Causa raíz
La clase `act` de los segmentos de tipo y variante se concatenaba al construir el HTML
del modal, una sola vez al abrirlo. El `@click` sí actualizaba `devForm.subtype`, pero
el botón no tenía ningún binding reactivo: la interfaz seguía mostrando la variante
anterior. Además, el guardado aplicaba el `PATCH` de los demás campos antes de solicitar
la operación OTA, de modo que un fallo de OTA dejaba un guardado parcial y silencioso.

### Requisitos

- **RF-201 — Selección reactiva.** Los segmentos de tipo de dispositivo y variante del
  ESP reflejan el valor actual de `devForm` mediante `:class`/`:aria-checked`; el cambio
  es inmediato con ratón y teclado, sin recargar el panel.
- **RF-202 — Todos los campos editables.** ID externo, etiqueta, origen/transporte,
  pack y ficha técnica del tipo se guardan y se pueden volver a editar. La ficha
  reemplaza solo sus claves declaradas y conserva los metadatos de runtime
  (`ota_capable`, telemetría del actuador, etc.).
- **RF-203 — Guardado atómico de la variante.** Si la variante elegida difiere de la
  efectiva, la operación OTA se solicita antes del `PATCH`. Si la operación falla, no se
  aplica ningún otro cambio. Si el `PATCH` falla después de crear la operación, esta se
  cancela para no dejar un cambio a medias.
- **RF-204 — Efectiva vs solicitada.** El formulario muestra la variante efectiva
  confirmada, la variante ya solicitada y su estado. Volver a guardar la misma variante
  solicitada no crea otra operación. Una operación `WAITING` puede cancelarse desde la
  tarjeta del dispositivo.
- **RF-205 — Mensajes de error.** La API del panel conserva `error.code` y el guardado
  traduce los errores de dominio: sin OTA, sin firmware publicado, operación activa,
  ID externo duplicado, transporte o variante inválidos.
- **RF-206 — Compatibilidad.** Sin cambios de contrato HTTP, sin nuevas rutas, sin
  polling a Tuya y sin afectar a la tarjeta del dispositivo ni a la regresión F96–F100.


# Fase 102: Motor de calibración por operaciones del radar

## RF-174: Operación única

- Una sola operación activa por sala: `MEASURE`, `ADJUST`, `REENTRY` o `RESTORE`.
- No se puede publicar un ajuste con otra operación pendiente (`409`).
- No se puede medir durante `STABILIZING`.
- Cada operación conserva ventana, configuración, solicitado, antes, confirmado y resultado.

## RF-175: Publicar y confirmar por separado

- `publish()` no bloquea esperando confirmación; devuelve `before_event_id` y `published_at`.
- `confirm()` reconcilia el último reporte; estados `pending|confirmed|mismatch|invalid`.
- Un timeout es `INDETERMINATE`, no un fallo definitivo.
- Una confirmación tardía actualiza la misma operación y no crea otra orden.
- Solo `CONFIRMED` incrementa `config_version` y actualiza la configuración actual.

## RF-176: Mediciones por configuración

- Cada medición tiene ventana `[start,end]`, `config_version`, reportes, ceros,
  presencia, distancia y calidad.
- Una ventana contaminada por cambio de configuración no es suficiente.
- Mínimo 8 reportes y 10 s como modo de respaldo; el interior y el exterior
  usan ventanas separadas. **Derogado como criterio principal por F103/RF-208**
  (evidencia `state_hold` con señal cruda fresca).
- La pasada por el pasillo es una ventana independiente.

## RF-177: Protección del interior y reentrada

- El planificador no baja del límite interior conocido (`would_break_inside`).
- No repite candidatos ya probados.
- Una reentrada fallida rechaza el candidato y prioriza recuperar detección.
- Si no hay separación, el resultado es `NO_SEPARATION`/`STOPPED`, no un verde.

## RF-178: UI estable

- `/v2/radar/state` es la fuente única de fase, estado, acciones y cuenta atrás.
- La UI no reconstruye la tarjeta durante las esperas; actualiza nodos.
- Cada fase muestra una sola instrucción y una sola acción primaria.
- Los contadores de distancia son diagnóstico, no progreso.

# Fase 103: Evidencia event-driven del calibrador de radar

**Trazabilidad:** RF-207..RF-212 · `design.md §103` · `contracts.md §F103` · `tasks.md F103`

## RF-207: Señal cruda del radar

- La calibración usa el último reporte CRUDO de `presence_events` del radar
  (`value`, `occurred_at`, `settings`), no la presencia fusionada de `iot_sessions`.
- Un `PRESENT` descartado por fusión (`uncorroborated`/candidato) sigue siendo
  evidencia válida para calibrar el sensor y refresca la frescura del dominio.
- La reentrada se bloquea si el radar crudo todavía marca `PRESENT`.

## RF-208: Suficiencia event-driven

- Con un estado crudo fresco (`presence_stale_seconds`, por defecto 180 s) y una
  ventana >= 10 s, la medición es suficiente (`state_hold`) aunque no haya
  reportes nuevos: el radar solo publica cambios y un `ABSENT` sí se publicaría.
- Sin estado fresco se conserva el modo de respaldo de 8 reportes y 10 s.
- Una reentrada exige al menos un `PRESENT` real dentro de la ventana.
- Un cambio de configuración durante la ventana la invalida.

## RF-209: Resultado por fase

- Dentro: presencia continua; cualquier `ABSENT` tras el primer `PRESENT` falla.
- Fuera fijo/pasillo: cualquier `PRESENT` (incluido un seed `PRESENT` que no se
  apague en la ventana) cuenta como detección exterior.
- Reentrada: `PRESENT` real y último estado `PRESENT`.

## RF-210: Validador v2

- Con `calibration_session.version = 2`, `radar_inside` y `radar_outside` usan
  `inside_valid`, `outside_valid`, `outside_pass` y `reentry` como autoridad.
- No se vuelven a exigir 30/50 s de reportes crudos ni la frescura fusionada.
- La fase debe estar `DONE` y `result=PASS`; exterior y pasillo deben ser de la
  configuración actual.
- Los efectos posteriores al clic de reentrada son esperados; solo se juzga el
  tramo anterior.

## RF-211: Flujo de reentrada y ajustes

- Un ajuste en `REENTRY` vuelve a `OUTSIDE_FIXED` para re-verificar el exterior
  con la nueva configuración.
- Las instrucciones respetan el orden: pulsar antes de entrar/pasar y esperar
  `ABSENT` antes de medir fuera o reentrar.
- Una reentrada insuficiente ofrece `start_reentry`, no una medición genérica.

## RF-212: UI y operación

- `/radar/state` expone `presence_state`, `presence_stale_seconds` y
  `raw_presence_state/raw_presence_at/raw_presence_age_seconds/raw_presence_stale`.
- La UI muestra el estado crudo, explica que el radar solo envía cambios y
  distingue "sin reportes nuevos" de "sensor sin datos".
- Ventana de medición: 30 s (`max(30, fading_time + 5)`, máx. 60).
- Sin migración, sin nuevas rutas y sin polling a Tuya.

# Fase 104 — Autocalibración del radar por frontera (RF-213..RF-218)

## RF-213: Medición del punto exterior
- Tras la medición interior, la app pide colocarse en el punto donde NO debe
  detectarse (por ejemplo, justo al otro lado de la puerta) y abre una ventana
  estática de 20-30 s.
- La app mide la distancia `P` en ese punto mientras el radar aún detecta. No se
  camina hasta que el radar pierda la presencia.
- Si el radar ya no detecta en ese punto, no hay distancia que promediar: se
  mantiene el alcance actual y se continúa con la verificación/pasada.

## RF-214: Punto medio y márgenes
- `I` es la referencia interior (máximo de las muestras de `target_distance`
  de la medición interior; si no hay muestras, la última distancia conocida).
- `P` es la distancia medida en el punto exterior elegido.
- Si `P - I >= 0.45 m`, el candidato es `R = (I + P) / 2`, ajustado a la rejilla
  de 0,15 m y acotado a `[I + 0.15, P - 0.15]`.
- Si no existe separación por distancia (`P <= I`), la app **no** cambia el
  alcance ni baja la sensibilidad a ciegas: detiene la prueba y lo notifica.

## RF-215: Aplicación automática
- El candidato se publica por MQTT (`<topic>/set`), se confirma con un reporte
  nuevo del radar y se estabiliza. No hay botón de «Aplicar» ni de
  «Ajustar y volver a medir» en el flujo principal.
- La calibración confirmada se persiste en `devices.meta_json.calibration` sin
  escribir de nuevo en el dispositivo.

## RF-216: Verificación y sensibilidad
- Tras aplicar, se verifica el mismo punto exterior (20-30 s). Si sigue
  detectando y hay separación válida, se baja la sensibilidad un paso y se
  repite, con un máximo de 3 intentos.
- La reentrada debe detectar `PRESENT`. Si falla, se sube sensibilidad o alcance
  un paso y se reintenta; si se agota, se detiene y se ofrece restaurar.
- La pasada de tres veces por delante de la puerta se mantiene.

## RF-217: Estados, UI y trazabilidad
- Sesión de calibración v3 (`model=outside_point_v1`), fases `OUTSIDE_MEASURE` y
  `OUTSIDE_VERIFY`.
- `/radar/state` expone `outside_measure` y `calibration`; la medición exterior
  usa `start_measure`/`finish_measure` y la verificación `start_verify`/`finish_verify`.
- La UI muestra `I`, `B`, `R`, sensibilidad e intentos. El cierre del barrido y
  de la verificación se dispara al detectar la transición/ventana.
- Sin migración de BD, sin pollers y sin llamadas a Tuya.

## RF-218: Restauración y compatibilidad
- `restore` publica el baseline; al confirmarse, vuelve al inicio del paso
  (interior o barrido) y limpia la evidencia de la calibración fallida.
- Las corridas v2 siguen funcionando con el motor anterior; las nuevas usan v3.

## RF-219: Polaridad de puerta estable
- `door/polarity` no infiere la polaridad del último evento sin más: usa la
  última evidencia de puerta **cerrada** bajo la polaridad vigente.
- Se ignoran `bootstrap`, `resync` y eventos canonizados con otra polaridad.
- Si el último evento es una apertura, no cambia la polaridad.
- Si no hay ningún evento de cerrada, mantiene la polaridad actual y continúa
  (`assumed_current`); no se muestra el aviso de «abre y cierra».
- Se mantiene la confirmación manual del operador: la puerta se asume cerrada y
  se fija el estado de sesión en `CLOSED`.

## RF-220: Arranque y validación de los ciclos de puerta
- Al pulsar **Empezar ciclos**, el servidor confirma manualmente `CLOSED` y pone
  una barrera: un `OPEN` atrasado anterior al inicio no puede arrancar el
  intento en abierto.
- El intento guarda `initial_live.door_state=CLOSED` y
  `door_closed_confirmed_at`.
- La UI no permite **Validar puerta** mientras `waiting_for='close'`; exige que
  el último evento sea un cierre.
- Si la secuencia empieza por `CLOSED` (polaridad sospechosa), se muestra
  **Invertir polaridad y repetir**; no se invierte automáticamente a mitad de
  prueba.

# F105 — Medición fiable por punto (RF-221…RF-226)

## RF-221: Lecturas nuevas por punto
- Cada medición interior o exterior exige al menos **2 lecturas nuevas** de
  `target_distance`.
- Una lectura nueva es la primera distancia positiva de la ventana, una
  distancia distinta de la positiva anterior o una positiva posterior a un
  cero/ausencia.
- Un valor positivo repetido en mensajes consecutivos se conserva como
  evidencia (`repeated_value`) pero **no cuenta** como lectura nueva.
- Los valores `0`, los duplicados exactos, `resync` y los cambios de
  configuración no cuentan.

## RF-222: Coherencia y media
- Las lecturas nuevas deben formar un conjunto cuya diferencia máxima no supere
  una tolerancia inicial de **0,30 m** (`RADAR_POINT_TOLERANCE_M`).
- Se elige el mayor conjunto coherente de forma determinista; las lecturas
  excluidas se muestran.
- La referencia del punto es la **media** del conjunto, no el máximo interior ni
  el mínimo exterior.

## RF-223: Intentos y ayuda
- Si faltan lecturas, la UI sugiere mover los brazos 5 segundos sin mover los
  pies y permite repetir hasta **3 intentos** por punto
  (`RADAR_POINT_MAX_ATTEMPTS`).
- Si tras los intentos no hay evidencia, se detiene sin aplicar ajustes y se
  explican los datos observados.
- Tras un cambio de configuración o lecturas incoherentes reiteradas se indica
  que el resultado no es concluyente.

## RF-224: Cálculo
- Solo se calcula si la media exterior es mayor que la interior y su separación
  supera la tolerancia del punto.
- Si las medias se invierten o están demasiado próximas, no se aplica nada y se
  pide repetir (`outside_not_farther`, `points_too_close`).
- El candidato es el punto medio de las medias, ajustado a la rejilla soportada.

## RF-225: UI y contrato
- `/radar/state` expone de forma aditiva `point`, `point_tolerance`,
  `point_min_samples`, `point_max_attempts`, `point_attempts`, `inside_point` y
  `outside_point`.
- La UI muestra lecturas, media, dispersión, excluidas y motivo.
- El servidor sigue siendo la autoridad; la UI solo presenta.

## RF-226: Límites
- La tolerancia es un criterio de coherencia, no una precisión garantizada del
  radar.
- La verificación física del ajuste queda fuera de esta fase.
- Sin migración, sin pollers y sin llamadas a Tuya.

# F106 — Diagnóstico de captura del radar (RF-227…RF-229)

## RF-227: Distinguir silencio de datos insuficientes
- Durante una medición por punto, el sistema debe informar cuántos mensajes del
  radar llegaron en la ventana, la hora del último y la última distancia
  observada.
- La ausencia de mensajes (`no_reports`) se presenta como **el radar no envió
  datos**, distinta de recibir mensajes sin presencia (`not_present`) o de
  recibir presencia sin distancias nuevas (`not_enough_fresh_readings`).
- Nunca se presenta un valor cacheado o repetido como si fuera una medición
  nueva.

## RF-228: Instrucciones basadas en el comportamiento real
- El radar solo publica cuando cambia lo que detecta; mover solo los brazos
  puede no cambiar `target_distance`.
- La ayuda pide mover brazos y cuerpo, o dar un paso corto y volver al punto,
  manteniendo la medición exclusivamente con distancias del sensor.
- El panel muestra un aviso visible cuando la ventana termina con cero
  mensajes.

## RF-229: Límites
- No se introducen distancias manuales, medidas físicas ni valores estimados.
- Sin migración, sin pollers, sin `/get` no soportado y sin llamadas a Tuya.
- El diagnóstico es aditivo en `/dashboard-api/sensores/v2/radar/state`.

# F107 — Evidencia de distancia del radar (RF-230…RF-234)

## RF-230: Evidencia por atributo
- El conversor externo del ZY-M100-S_2 publica una marca solo cuando la trama
  Zigbee contiene el DP 9 (`target_distance`).
- La marca es la identidad del reporte: cambia con cada trama y se mantiene
  igual si Zigbee2MQTT republica el estado cacheado por otro atributo.
- Dos reportes con la misma distancia son dos muestras si sus marcas difieren.
- Una retransmisión de la misma trama no crea una muestra nueva.

## RF-231: Persistencia separada
- Los reportes DP 9 se guardan en `radar_distance_reports`, separados de
  `presence_events`.
- Recibir distancia no crea visitas, no cambia presencia, no enciende luces y
  no genera anomalías.
- La clave única es `(device_id, marker)`; duplicados se ignoran.

## RF-232: Consulta bajo demanda
- El conversor expone `distance_query` para solicitar una lectura DP 9.
- `dataQuery` nunca se envía desde `configure`, `onEvent` de `lastSeen` ni un
  temporizador periódico.
- Cada consulta es explícita y acotada; el sistema no sondea en bucle.
- La consulta es local (Zigbee/MQTT); no consume cuota de Tuya.

## RF-233: Integración y validación
- El mapper adjunta la evidencia a `meta.distance_report` solo en eventos
  PRESENCE y con marca válida.
- Marcas malformadas, valores negativos, orígenes desconocidos o instantes
  vacíos se descartan.
- Un mensaje sin marca sigue siendo diagnóstico, no evidencia nueva.
- No se modifica el contrato público de `/radar/state` en esta fase; el consumo
  se integra en F108.

## RF-234: Límites
- Sin distancias manuales, sin pollers y sin llamadas a Tuya.
- Migración aditiva; rollback = retirar conversor y dejar de escribir la tabla.
- El firmware debe confirmarse con presencia real en la fase de validación.

## RF-235: Algoritmo por reportes DP 9
- La muestra es el reporte, no el valor: dos marcas distintas con la misma
  distancia son dos muestras; la misma marca es una sola.
- Se exige un mínimo de 2 muestras positivas y una cobertura temporal mínima
  de 5 s.
- Las muestras deben formar un conjunto con dispersión <= 0,30 m y representar
  al menos el 80 % de las positivas.
- Un cero no es una distancia, pero no invalida las positivas.
- Estados: `accepted`, `insufficient`, `short_window`, `unstable`,
  `no_distance`, `no_reports`.
- La referencia es la media del conjunto coherente; nunca el máximo interior ni
  el mínimo exterior.

## RF-236: Límites del algoritmo
- Es puro: no lee presencia, semillas, MQTT ni base de datos.
- No cambia el flujo de `/sensores` ni `/radar/state`; el consumo se integra en
  F108.
- No relaja la coherencia por comodidad: una serie inestable sigue siendo
  inestable.

## RF-237: Integración en modo sombra
- `RADAR_DISTANCE_EVIDENCE_MODE=off|shadow|active` (por defecto `off`).
- En `shadow`, `/radar/state` expone de forma aditiva `distance_mode`,
  `distance_point` y `distance_query`.
- El resultado nuevo **no altera** `point`, `sufficient`, los intentos ni las
  decisiones de calibración.
- La UI lo muestra como **provisional**.

## RF-238: Consulta al iniciar la medición
- Si `RADAR_DISTANCE_QUERY_ENABLED=true` y el modo no es `off`, al iniciar una
  medición `INSIDE`/`OUTSIDE_MEASURE` se envía **una** `distance_query`.
- El resultado de la publicación se guarda en la operación
  (`distance_query_at`, `distance_query_ok`, `distance_query_error`).
- No se consulta en `finish_measure`, ni por temporizador, ni desde `configure`.
- Un fallo de consulta no bloquea la medición; solo se informa.

# F108 — Calibración fiable del radar (RF-239…RF-246)

## RF-239: Ingesta MQTT sostenible
- El procesamiento de un mensaje no recorrerá el histórico completo de ficheros
  procesados para calcular capacidad.
- Se conservarán persistencia durable, backpressure, recuperación tras reinicio
  y semántica de duplicados.
- Los topics de diagnóstico no necesarios no se persistirán en el spool.
- La latencia se medirá por etapas: Zigbee2MQTT → MQTT → servidor → spool →
  procesamiento → evidencia disponible.

## RF-240: Consulta directa verificable
- Una petición publicada no se considerará respuesta del dispositivo.
- Se distinguirán: `requested`, `broker_accepted`, `command_executed`,
  `device_response`, `distance_reported`, `timeout`, `error` y
  `unattributed`.
- Cada intento de consulta tendrá identificador y registro propio.
- Si no puede demostrarse la correlación, el DP 9 se marcará como
  `unattributed`; no se afirmará que responde a la consulta.
- Si el firmware no responde de forma útil, el flujo no prometerá consulta en
  tiempo real.

## RF-241: Evidencia de distancia verificable
- Solo cuenta como muestra el DP 9 presente en una trama del radar.
- La identidad incluye dispositivo, sesión del puente y secuencias disponibles.
- Dos reportes independientes con la misma distancia son dos muestras.
- Una retransmisión no crea una muestra nueva.
- Un mensaje de otro atributo con distancia cacheada no crea muestra.
- La evidencia conserva origen, tiempos, configuración y relación con consulta
  cuando exista.
- La distancia no altera presencia, visitas, luces, grabaciones ni anomalías.

## RF-242: Algoritmo de punto
- La cobertura temporal se calcula sobre las muestras positivas utilizadas, no
  sobre ceros ni eventos de otras propiedades.
- El resultado se congela al cerrar la ventana; una respuesta posterior no
  cambia la media.
- Se filtran radar, ventana, configuración e identidad.
- Suficiencia y estabilidad se evalúan por separado.
- Los parámetros iniciales (2 muestras, 5 s, 0,30 m, 80 %) se validan con datos
  reales antes de activarse como criterio definitivo.

## RF-243: Autoridad única de calibración
- Las corridas nuevas usan una versión de sesión coherente con la nueva
  evidencia.
- El resultado mostrado como autoridad es el que controla el avance.
- Mientras exista modo sombra, el panel lo etiqueta y no permite que el
  algoritmo antiguo apruebe en silencio un punto que el nuevo rechaza.
- Las corridas antiguas conservan su histórico y no se reinterpretan.

## RF-244: Punto exterior
- La falta de mensajes no equivale a `ABSENT`.
- La falta de DP 9 no equivale a ausencia de persona.
- «Exterior sin detección» exige evidencia de ausencia suficiente y
  comunicación verificada.
- Estado desconocido o inconcluso no permite aplicar un alcance.

## RF-245: Panel honesto
- No se pedirá mover brazos ni dar pasos durante la medición de un punto.
- Se mostrarán por separado presencia, distancia, consulta y comunicación.
- Un timeout, una petición publicada y una respuesta recibida tendrán textos
  distintos.
- El resultado final permanecerá congelado y visible.

## RF-246: Aceptación final
- La prueba física interior/exterior/reentrada debe completarse con evidencia
  del radar, sin medidas manuales ni movimientos para forzar cambios.
- Solo se aplica un ajuste si hay separación válida y confirmación del
  dispositivo.
- Regresión completa con 0 fallos.
- Sin sondeo continuo a Tuya ni procesos de diagnóstico abandonados.

## RF-247: Resultado de la consulta directa (Fase 2)
- Se probó una única orden `distance_query` con captura de Zigbee2MQTT.
- La orden llegó al broker y al conversor, pero el envío Zigbee terminó en
  `ZIGBEE_DELIVERY_FAILED`.
- No se demostró respuesta del dispositivo; los DP 9 posteriores fueron
  reportes espontáneos.
- Queda prohibido presentar una petición publicada como consulta confirmada.
- `RADAR_DISTANCE_QUERY_ENABLED` permanece en `false`.
- La calibración no dependerá de consultas directas.
- Cualquier `origin=query` basado solo en proximidad temporal se tratará como
  no atribuido.

## RF-248: Suficiencia con una lectura fresca (F108)
- La identidad del reporte DP 9 demuestra que la distancia no es un valor
  cacheado.
- Una única muestra positiva del radar correcto, dentro de la ventana y con la
  configuración vigente, es suficiente para aceptar el punto.
- Si hay varias muestras, se mantiene la coherencia, la tolerancia y la mayoría.
- Un cero no es una muestra de distancia.
- La huella de configuración se guarda como SHA-256 de 64 caracteres.
- El algoritmo F105 anterior conserva su mínimo de dos muestras.

# F109 — Pausa manual de automatizaciones y luz alcanzable (RF-249…RF-250)

## RF-249: Pausa manual e indefinida
- En `/sensores` existen **Pausar automatizaciones** y **Reanudar automatizaciones**.
- La pausa es por sala y permanece activa **sin caducidad** hasta que el operador
  pulse Reanudar.
- No se reanuda automáticamente al terminar la corrida, resetear, recargar o
  reiniciar servicios.
- Mientras está pausada:
  - no se crean visitas del almacén;
  - no se crean grabaciones;
  - el recorder no inicia nuevos `ffmpeg` y marca para parar los activos de la sala;
  - no se crean anomalías;
  - no se ejecutan automatismos de luz por puerta/presencia.
- Siguen funcionando sensores, puerta, presencia, distancia DP 9, MQTT y los
  comandos manuales de la prueba de luz.
- El estado se persiste y se muestra en la cabecera.

## RF-250: Luz alcanzable
- Antes de iniciar la prueba de luz se envía una lectura `/get state`.
- La prueba no se inicia si no llega telemetría fresca: `switch_unreachable`.
- El PUBACK del broker no es confirmación del dispositivo.
- El panel muestra un error claro y no ofrece reintentos ciegos.


# F110 — Base sin calibrar y calibración solo interior (RF-251…RF-254)

## RF-251: Base de cada corrida
- Al iniciar o reiniciar una corrida de sensores se restaura el radar a una base
  sin calibrar: `maximum_range=6.0`, `minimum_range=0.6`,
  `radar_sensitivity=7`, `detection_delay=0.1`, `fading_time=15.5`.
- La calibración de una corrida anterior no condiciona la nueva.
- La base se confirma por push antes de continuar; si no se confirma, la
  corrida no arranca y se informa del error.
- La calibración anterior queda archivada como histórico, no como punto de
  partida.

## RF-252: Captura interior con movimiento lateral
- El punto interior se mide en el punto más alejado donde SÍ debe detectarse.
- El operador da pasos laterales cortos de 20–30 cm y vuelve al centro durante
  la ventana.
- La referencia interior es la mediana de las distancias DP 9 válidas; la
dispersión producida por los pasos laterales no invalida la medición.
- La ventana interior es de 60 s.
- Si no llega DP9 nuevo, se puede usar la distancia PRESENT capturada en la
  primera subfase si tiene <=60 s (`seed_distance_hold`).
- Una única lectura fresca sigue siendo suficiente (F108).

## RF-253: Alcance y verificación exterior
- El alcance candidato es `referencia_interior + 0.10 m`, ajustado a la rejilla
  de 0.15 m; nunca inferior a la referencia interior.
- No se mide distancia en el exterior: se verifica solo por presencia. La
  ausencia explícita (>=2 ABSENT y último ABSENT) es evidencia suficiente y no
  exige DP9 exterior.
- Si el radar sigue detectando presencia en el punto exterior, se baja el
  alcance un paso de 0.15 m manteniendo el margen interior.
- Si ya no queda margen sin romper la detección interior, se detiene con
  `inside_only_no_separation` y no se baja la sensibilidad a ciegas.
- La reentrada sigue siendo obligatoria para confirmar que el interior se
  detecta con el alcance aplicado.

## RF-254: Panel y cierre
- El panel explica los pasos laterales y que el exterior se verifica por
  presencia.
- Se muestran por separado presencia, DP 9 y comunicación.
- `switch/test` distingue `reachable` (conexión) de `fresh` (telemetría nueva):
  un comando redundante no convierte una luz conectada en “sin conexión”.
- La corrida termina con la reentrada detectada y sin efectos falsos.
- Sin polling a Tuya ni consultas periódicas.


# F111 — Calibración interior mínima y verificación exterior fiable (RF-255…RF-260)

## RF-255: Alcance interior sin margen fijo
- El candidato es el **menor escalón configurable** que cubre la mediana interior.
- No se añade un margen fijo de 0,10 m.
- Si la mediana cae exactamente en la rejilla, no se sube otro escalón.
- Si la referencia supera el mayor escalón disponible, no hay candidato.
- Al reducir alcance, el nuevo valor nunca queda por debajo de la referencia
  interior y debe ser estrictamente menor que el actual.
- La validación física sigue siendo obligatoria: el candidato no garantiza
  detección.

## RF-256: Identidad real de la presencia (DP 1)
- El conversor externo emite `f107_presence_report` **solo** cuando la trama
  Zigbee contiene el DP 1.
- El marcador se repite idéntico si Zigbee2MQTT republica el estado cacheado
  por otro atributo (iluminancia, LQI, distancia).
- Un marcador nuevo es un reporte real, aunque el valor sea el mismo.
- Una longitud de DP no reconocible no genera marcador.

## RF-257: Persistencia y separación de fuentes
- `radar_presence_reports` guarda solo reportes DP 1 identificados, con su
  `marker`, `session_id`, `report_counter`, `value`, `config_key` y
  `received_at`.
- La calibración usa la evidencia cruda del sensor; nunca el estado fusionado
  de `iot_sessions` ni el campo `presence` del payload combinado.
- Se distinguen tres fuentes: configuración conocida, último reporte real y
  actividad de comunicación.
- Reprocesar una trama no crea evidencia duplicada.

## RF-258: Verificación exterior por presencia
- La fase exterior no exige distancia ni DP 9.
- Una transición `ABSENT` real del tramo actual, mantenida con la puerta
  cerrada, es evidencia suficiente.
- Un `PRESENT` real durante la observación indica detección exterior.
- Sin evidencia fiable, el resultado es **inconcluso**, nunca aprobado.
- El silencio no se interpreta como ausencia si no hay reporte previo válido.

## RF-259: Reentrada y confirmación del punto interior
- La reentrada exige un `PRESENT` con marcador nuevo posterior al inicio.
- Después se confirma la posición y se observa la detección en el punto
  interior de referencia.
- Detectar solo al cruzar el umbral no completa la calibración.

## RF-260: Configuración y trazabilidad
- Un cambio confirmado de configuración invalida exterior, reentrada y
  confirmación interior anteriores.
- Los resultados invalidados se conservan como histórico.
- El panel explica mediana, rejilla, candidato, motivo del resultado y acción.

**Estado F111 implementación:** RF-255…RF-260 cubiertos por TSK-F111-01…11.
La prueba física y la aceptación de campo (TSK-F111-12) permanecen pendientes.

# F112 — Diagnóstico de luz Zigbee y prueba de luz reanudable (RF-261…RF-269)

## Contexto
La luz `ZBMINIL2` (`almacen-zb-luz`) ha dejado de responder a órdenes Zigbee en
dos ocasiones y se recuperó tras un ciclo de alimentación. La prueba de luz del
calibrador confundía al operador («Empezar prueba» enviaba un apagado) y sus
confirmaciones vivían solo en el navegador. Sin evidencia persistente, una
sesión futura no puede analizar un fallo equivalente.

## RF-261: Registro persistente de órdenes de luz
- Toda orden enviada a un `SWITCH` Zigbee registra un identificador único,
  sala, dispositivo, acción, origen, instante y actor.
- El registro distingue, como mínimo: intención, publicación aceptada, fallo de
  publicación, telemetría posterior y observación humana.
- Un fallo al escribir el registro no provoca una segunda orden ni se presenta
  como éxito.
- El registro sobrevive a recargas del panel y a reinicios de la aplicación.

## RF-262: Veredicto explícito de la orden
- Cada operación termina en `confirmed`, `unconfirmed`, `discrepant`,
  `publish_failed` o `indeterminate`.
- «Publicada» no se muestra nunca como «confirmada».
- Un estado anterior a la orden no confirma esa orden.
- Una telemetría fresca contraria se conserva como discrepancia, no se descarta.

## RF-263: Contexto de infraestructura
- El diagnóstico conserva el contexto disponible del momento: último estado
  reportado y su antigüedad, anuncios o reinicios del dispositivo y salud de
  túnel, ingreso y spool.
- Un error de Zigbee2MQTT solo se atribuye a una orden cuando la correlación es
  fiable; si no, se presenta como evento cercano.
- Las fuentes que no puedan obtenerse se declaran `unavailable` con su motivo;
  no se inventan ni se rellenan con supuestos.
- La captura no introduce sondeos REST ni consultas Zigbee en bucle.

## RF-264: Consulta y exportación
- Debe poder consultarse la evidencia por sala y ventana temporal.
- El resumen muestra la última orden, su veredicto, el último estado reportado
  con edad, la discrepancia con la observación humana y las fuentes ausentes.
- Debe poder exportarse en un formato legible para análisis y en JSON técnico.
- La exportación no incluye credenciales, claves de red ni secretos.

## RF-265: Retención y protección
- La evidencia tiene retención configurable y purga periódica; `0` significa
  conservar.
- Los registros se limitan en tamaño y no almacenan payloads indiscriminados.
- El acceso sigue los mecanismos de autorización existentes del panel.

## RF-266: Documentación para futuras sesiones
- Debe existir un runbook operativo que explique qué detecta el mecanismo, qué
  no puede demostrar, cómo consultar el último incidente y qué evidencia
  recoger antes de reiniciar o cortar alimentación.
- `AGENTS.md` debe referenciar ese runbook para que una sesión futura lo
  encuentre al abordar un fallo de la luz Zigbee.
- Los incidentes conocidos se documentan como antecedente, separando hechos de
  hipótesis.

## RF-267: Flujo de prueba de luz comprensible
- Antes de empezar se indica que la luz debe estar apagada y se permite
  dejarla apagada bajo demanda.
- El operador confirma visualmente el apagado inicial.
- El panel explica que **«Empezar prueba» encenderá la luz automáticamente**.
- Solo la acción explícita del operador envía `ON`; después se pregunta si se
  encendió.
- El apagado se solicita en su propio paso y se pregunta si se apagó.
- La telemetría y la observación humana se muestran por separado.

## RF-268: Reanudación sin duplicar órdenes
- Las fases y confirmaciones de la prueba de luz se persisten en el servidor.
- Recargar o cerrar la pestaña reconstruye el estado sin reenviar órdenes.
- Repetir una petición con el mismo identificador devuelve el resultado
  conocido sin actuar de nuevo.
- Un resultado desconocido se presenta como indeterminado, nunca como éxito.
- Dos pestañas no pueden ejecutar la misma transición dos veces.

## RF-269: Invariantes de no regresión
- No se modifica la lógica de puerta, radar interior, radar exterior, reentrada
  ni la base F110.
- Los contratos existentes solo cambian de forma aditiva.
- No se introduce ningún sondeo periódico a la API REST de Tuya; el estado
  sigue llegando por push.

## RF-270: Ningún fallo oculta la evidencia
- Si la ejecución de una orden falla, la evidencia se cierra igualmente con un
  veredicto honesto y el detalle técnico se registra en el log y en la corrida.
- El navegador recibe un código estable y reintentable; nunca el mensaje interno.
- Un reintento del mismo `operation_id` no republica la orden.

## RF-271: Reconciliación de operaciones pendientes
- Una operación publicada pero sin cerrar se completa con el estado actual antes
  de responder, sin enviar una segunda orden.
- Si no hay telemetría suficiente, el veredicto es `unconfirmed`, nunca `confirmed`.

## RF-272: Apagado explícito y sin sorpresas
- Confirmar el encendido no envía ninguna orden.
- El apagado exige la acción explícita `turn_off`.
- Un doble clic o un clic durante el cambio de pantalla no puede confirmar ni
  apagar por accidente.

## RF-273: Esperas acotadas y visibles
- Las esperas de telemetría/alcance están acotadas y son configurables.
- El panel indica que está enviando y permite cancelar sin romper la fase.
- Ninguna espera se convierte en polling ni en sondeo periódico.

## RF-277: Reducción progresiva del alcance desde el exterior
- La medición interior fija el **alcance inicial**, no un suelo que impida
  seguir probando.
- Si una ronda exterior detecta presencia real, se reduce **un escalón
  admitido por el dispositivo**, se confirma el nuevo valor y se repite la ronda.
- Se permiten como máximo **4 reducciones** y nunca más de **1,00 m** por debajo
  del alcance inicial.
- Si se agotan las rondas o el suelo con detección exterior, se detiene con un
  motivo explícito; no se declara éxito.
- El escalón lo determina la capacidad confirmada del dispositivo; no se envían
  valores fuera de rejilla sin confirmación.

## RF-278: Evidencia por ronda
- Cada ronda exterior queda asociada al alcance **confirmado por push** en ese
  momento y a su ventana temporal.
- Los reportes DP1 reales de la ventana refuerzan la detección; nunca se usan
  para declarar ausencia.
- Un cambio de configuración invalida la ronda en curso.

## RF-279: Aprobación solo con reentrada
- Un exterior despejado no basta: se exige reentrada y detección real en el
  punto interior con el mismo alcance confirmado.
- Si fuera queda despejado pero dentro no detecta, se informa del conflicto y
  se ofrece repetir o restaurar.

**Estado F112:** bloques 1–4 completados (evidencia, consulta, fases de luz y runbook `docs/ops/diagnostico-luz-zigbee.md`). Regresión y prueba física completa pendientes (bloques 5–6); ver `tasks.md`.

---

# Fase 113 — Fichas NFC por texto plano en el lector R35D-B (RF-270…RF-275)

## RF-270: Lectura y clasificación de credenciales
- **RF-270.1**: el lector R35D-B entrega por UART1 tanto tokens QR como el
  identificador de una ficha como texto ASCII plano + CRLF.
- **RF-270.2**: `/api/v1/qr/validate` acepta ese texto sin cambios en el
  firmware: si es un token firmado conserva su flujo; si no lo es, se valida
  como ficha NFC.
- **RF-270.3**: un texto se considera ficha cuando no es un token firmado, no
  contiene `.`, es imprimible y mide entre 4 y 64 caracteres.
- **RF-270.4**: un token firmado corrupto que contiene `.` no se interpreta
  como ficha y conserva el error de token.
- **RF-270.5**: no se modifica el sketch productivo ni se añade una segunda
  ruta de validación en el ESP.

## RF-271: Normalización del identificador
- **RF-271.1**: un identificador hexadecimal de 8 o 10 caracteres se normaliza
  a mayúsculas al crear la ficha y al validarla.
- **RF-271.2**: la comparación de la ficha se hace por hash del texto
  normalizado; nunca se compara el texto en claro.
- **RF-271.3**: el texto original no se devuelve en ninguna respuesta.

## RF-272: Autorización de la ficha
- **RF-272.1**: la ficha debe existir y estar `ASSIGNED` a una llave `NFC`.
- **RF-272.2**: se aplican las mismas reglas que a la llave QR: estado
  `ACTIVE`, vigencia, trabajador activo, permiso por tipo de sala y sala
  resuelta desde el lector.
- **RF-272.3**: solo se ordena abrir la cerradura si todas las comprobaciones
  pasan; el cierre sigue siendo automático por sensor/regla de salida.
- **RF-272.4**: una ficha sin llave, una llave revocada o caducada y una sala
  sin permiso se deniegan y se auditan.

## RF-273: Auditoría
- **RF-273.1**: toda decisión se registra en `key_access_events` con
  `credential_type='NFC'`, resultado, motivo, lector y sala.
- **RF-273.2**: una apertura concedida registra además `QR_VALIDATE` y `OPEN`
  en `access_events`, igual que una llave QR.
- **RF-273.3**: los motivos usados son `ficha_invalid`, `ficha_unassigned`,
  `key_expired`, `key_revoked`, `worker_inactive`, `room_unresolved` y
  `key_room_denied`.

## RF-274: Sin cambios de firmware ni cuota
- **RF-274.1**: el sketch `CERRADURA`/`IMAN` sigue enviando `qr_text` a
  `/api/v1/qr/validate`; no requiere reflasheo para esta fase.
- **RF-274.2**: no se introduce polling a Tuya ni a ningún sensor.

## RF-275: Verificación y restauración
- **RF-275.1**: se crea una ficha de prueba con el identificador leído
  (`00EFA5BB`) y una llave NFC del trabajador Josue.
- **RF-275.2**: se verifican por HTTP los casos válido, desconocido, sin llave,
  revocado, caducado y sin permiso, sin romper el QR de estancia.
- **RF-275.3**: se realiza una prueba física con el llavero real y se guarda la
  evidencia.
- **RF-275.4**: al terminar se verifica que el ESP conserva la variante
  productiva original `CERRADURA 2.6-ota` y, si no, se restaura con el binario
  guardado.
- **RF-275.5**: se ejecuta la regresión completa con 0 fallos.

**Estado F113:** planificado. Implementación por fases; ver `tasks.md`.

---

# Fase 114 — Salida con puerta abierta y reentrada por radar en el almacén (RF-280…RF-285)

## RF-280: Autoridad de presencia con la puerta abierta
- **RF-280.1**: la sala `almacenZigbee` (14) usa
  `rooms.presence_mode_override='mixed'`; el resto de salas no cambia.
- **RF-280.2**: con `door_state=OPEN`, el modo operativo es `radar_only`: el
  radar decide presencia sin exigir cámara ni evento de puerta nuevo.
- **RF-280.3**: con `door_state=CLOSED`, el modo operativo es `radar_door`
  (comportamiento actual de puerta cerrada).

## RF-281: Salida con la puerta abierta
- **RF-281.1**: si el radar confirma ausencia (`ABSENT_CONFIRMED`) mientras la
  puerta sigue abierta, la sesión pasa a `presence_state=ABSENT` y la visita
  del almacén se cierra con `exited_at`, sin requerir `CLOSED`.
- **RF-281.2**: la ausencia confirmada se aplica con
  `presence_absent_reports` reportes distintos dentro de
  `presence_absent_window_seconds`; no se exige evidencia de cámara.
- **RF-281.3**: un silencio del radar (`stale`) no cierra la visita por sí
  solo; solo la ausencia confirmada lo hace.

## RF-282: Reentrada con la puerta preabierta
- **RF-282.1**: tras una salida confirmada, un `PRESENT_CONFIRMED` del radar
  estando en `IDLE` crea una visita nueva con `entry_trigger='PRESENCE'`.
- **RF-282.2**: la reentrada no exige un evento `OPEN` nuevo, movimiento de
  cámara ni QR, porque la puerta ya estaba abierta.
- **RF-282.3**: si la visita anterior seguía abierta, el sistema no duplica la
  visita; primero debe confirmarse la salida (RF-281).

## RF-283: Croquis honesto con la puerta abierta
- **RF-283.1**: con `ABSENT_CONFIRMED`, `presence_state=ABSENT` o
  `presence_stale`, la fase del monigote es `outside` aunque la puerta esté
  `OPEN`.
- **RF-283.2**: `near` se reserva para una aproximación real: puerta recién
  abierta o presencia candidata (`CANDIDATE_PRESENT`).
- **RF-283.3**: con presencia confirmada, la fase sigue siendo `inside`.

## RF-284: Sin tocar el radar ni añadir polling
- **RF-284.1**: no se modifican `maximum_range`, `minimum_range`,
  `radar_sensitivity`, `detection_delay` ni `fading_time`.
- **RF-284.2**: no se introduce polling a Tuya, al radar ni a sensores; todo
  sigue por push y por lectura local de BD.
- **RF-284.3**: no se añaden rutas ni campos obligatorios a los contratos
  existentes.

## RF-285: Verificación, aceptación y rollback
- **RF-285.1**: tests unitarios de `RadarPresenceDecision` (salida y reentrada
  con puerta abierta) y de `croquis-logic` (fases).
- **RF-285.2**: regresión completa con 0 fallos.
- **RF-285.3**: prueba física: (A) entrar, salir dejando la puerta abierta →
  visita cerrada y monigote fuera; (B) volver con la puerta ya abierta →
  visita `PRESENCE` nueva.
- **RF-285.4**: rollback inmediato dejando `presence_mode_override=NULL`
  (vuelve a `camera_fusion`) sin tocar el radar.

**Estado F114:** implementado; prueba física pendiente.

## F115 — Video portero del almacén (`/timbre`)

### RF-286 — Ruta y alcance
- **RF-286.1**: `GET /timbre` sirve una página pública (LAN, sin login en
  `cerraduras.duckdns.org`) con apariencia de video portero.
- **RF-286.2**: la vista solo aplica a salas con `room_types.code =
  ALMACEN_BEBIDAS`. Si no hay ninguna, muestra “Timbre no asignado” y no
  permite abrir.

### RF-287 — Selección de almacén
- **RF-287.1**: desplegable con todas las salas `ALMACEN_BEBIDAS` del proyecto.
- **RF-287.2**: por defecto `almacenZigbee`; `?room=N` tiene prioridad y se
  actualiza la URL al cambiar.
- **RF-287.3**: si el snapshot no corresponde a la sala pedida, no se pinta
  otra sala: se muestra “Sala no disponible”.

### RF-288 — Cámara interior
- **RF-288.1**: se muestra en grande la cámara `subtype=INTERIOR` mediante el
  MJPEG existente (`/almacen-live?id=<device_id>`).
- **RF-288.2**: estados honestos: sin cámara, apagada, sin URL, sin señal.
  La cámara apagada se enciende solo con un botón explícito (PATCH existente),
  nunca al cargar la página.
- **RF-288.3**: el `<img>` MJPEG no se recrea con cada push SSE; solo cambia
  si cambia cámara/estado/URL o tras un reintento manual.

### RF-289 — Presencia en el marco
- **RF-289.1**: el marco de la cámara se pinta verde **solo** con
  `live.presence_state = PRESENT` y `live.presence_stale = false`.
- **RF-289.2**: `PRESENT` stale o candidato (`CANDIDATE_PRESENT`) se muestra
  ámbar; ausente/sin datos, pizarra. Nunca verde por `warehouse.occupied`.
- **RF-289.3**: el estado se acompaña de texto (`PRESENCIA`, `EN ESPERA`,
  `SIN DATOS · RADAR`) para no depender solo del color.

### RF-290 — Pulsador de apertura
- **RF-290.1**: pulsación simple sobre un botón grande llama a
  `POST /almacen-api/door/open` con el `room_id` visible.
- **RF-290.2**: cooldown cliente de 3 s y bloqueo mientras hay petición.
- **RF-290.3**: un HTTP 200 no basta: se exige `result = ok`. La confirmación
  visual “Puerta abierta” llega por SSE (`door_state = OPEN`); sin confirmación
  en 8 s se informa “sin confirmación del sensor” en ámbar.

### RF-291 — Estado visual de la puerta
- **RF-291.1**: una puerta SVG muestra el estado: hoja girada y hueco iluminado
  para `ABIERTA`; hoja encajada para `CERRADA`; trazo discontinuo y atenuado
  para `SIN DATOS`.
- **RF-291.2**: se reutiliza la fidelidad F56/F72/F77.5: un `OPEN` stale no se
  pinta como abierto; `CLOSED` sigue siendo válido; pulso anti-colapso 1,2 s.
- **RF-291.3**: el estado también se anuncia en texto y `aria-live`.

### RF-292 — Conexión, cuota y pruebas
- **RF-292.1**: snapshot inicial + SSE con watchdog y polling de respaldo; sin
  llamadas a Tuya ni pollers nuevos.
- **RF-292.2**: unit JS `timbre-logic.test.js`, BLOCK 85 del runner y regresión
  completa en verde.
- **RF-292.3**: prueba manual en tablet y móvil de cámara, presencia, puerta y
  apertura.

**Estado F115:** implementado; prueba manual en dispositivo pendiente.

---

## F117 — Oficina TIMBRADO: aperturas, vídeo y llaves QR

> **Revisa F115.** `/timbre` deja de usar salas `ALMACEN_BEBIDAS` y pasa a
> trabajar con salas `TIMBRADO`.

### RF-297 — Tipo TIMBRADO y sala de oficina
- **RF-297.1**: existe `room_types.code = TIMBRADO` con `presence_mode =
  radar_only` y ventanas propias.
- **RF-297.2**: la sala `oficina` recibe el pack `PACK_ZIGBEE`; la sala
  `almacenZigbee` queda sin pack. No se borran dispositivos ni cámaras.
- **RF-297.3**: `/timbre` filtra solo salas `TIMBRADO`; por defecto `oficina`.
- **RF-297.4**: el montaje es idempotente con
  `bin/setup-timbrado-oficina.php --apply`.

### RF-298 — Una sola cámara
- **RF-298.1**: el panel solo muestra la cámara `INTERIOR`.
- **RF-298.2**: la cámara visible se llama “Cámara”; no se etiqueta como
  “Interior”.
- **RF-298.3**: la cámara `EXTERIOR` permanece en el pack pero no se muestra ni
  se graba desde este panel.

### RF-299 — Movimientos y grabación
- **RF-299.1**: se graba desde un escaneo de llave o desde una apertura
  directa de puerta.
- **RF-299.2**: la dirección se decide por la presencia del radar en los
  `timbre_pre_open_presence_seconds` previos a la apertura: con presencia →
  `EXIT`; sin presencia → `ENTRY`.
- **RF-299.3**: puerta ya abierta + radar sin movimiento previo → `CROSSING`
  (entrada/salida desconocida).
- **RF-299.4**: un escaneo sin apertura en `timbre_scan_open_timeout_seconds`
  termina como `NO_DOOR`, conservando el vídeo y con fila visible.
- **RF-299.5**: `ENTRY` para `timbre_presence_end_grace_seconds` después de
  que desaparezca la presencia.
- **RF-299.6**: `EXIT` para `timbre_door_close_grace_seconds` después de
  cerrar la puerta. Si no cierra, tope `timbre_door_open_max_seconds`.
- **RF-299.7**: tope general `timbre_max_recording_seconds` (def. 120 s).
- **RF-299.8**: si la puerta queda abierta al terminar, se marca
  `door_left_open` y se calcula `door_open_seconds`.
- **RF-299.9**: `ENTRY`/presencia encienden la luz; la ausencia sostenida la
  apaga. Todo local, sin Tuya.

### RF-300 — Listado de aperturas
- **RF-300.1**: panel derecho con las últimas aperturas.
- **RF-300.2**: cada fila muestra hora, tipo (`sinllave`/`qr`/`ficha`),
  titular, dirección y estado.
- **RF-300.3**: se muestran avisos de “Sin apertura”, “Sin presencia”,
  “Puerta abierta N s” y “Tope alcanzado”.
- **RF-300.4**: cada fila con vídeo guardado ofrece **Ver vídeo** en modal.
- **RF-300.5**: el listado se refresca al abrir, al cambiar de sala, tras una
  apertura, por SSE y con respaldo periódico.

### RF-301 — Llaves QR desde el panel
- **RF-301.1**: botón **Crear llave QR** con modal.
- **RF-301.2**: titular empleado, rol o nombre libre.
- **RF-301.3**: caducidad elegible; solo llaves QR y solo para `TIMBRADO`.
- **RF-301.4**: el QR se muestra una vez y se puede descargar en PNG.
- **RF-301.5**: endpoint público LAN `/timbre-api/keys`, sin `token_hash` en la
  respuesta.

### RF-302 — Operación, pruebas y cuota
- **RF-302.1**: sin polling a Tuya; solo push, BD local y grabación local.
- **RF-302.2**: units `TimbreMovementRulesTest`, `timbre-logic.test.js`,
  BLOCK 87 del runner y regresión completa.
- **RF-302.3**: la retención de vídeos del timbrado se configura con
  `timbre.retention_days` (def. 30).

**Estado F117:** implementado; migración y montaje aplicados; prueba física pendiente.
## F116 — Apertura remota real desde `/timbre`

### RF-293 — Capacidad y compatibilidad
- **RF-293.1**: la variante `CERRADURA` anuncia `remote_open_capable:true` en su
  heartbeat solo a partir de la versión `2.7-ota`.
- **RF-293.2**: la API solo encola `open` si el RPI del pack está en una versión
  compatible (`>= 2.7`) y `devices.meta_json.remote_open_capable = true`.
- **RF-293.3**: sin capacidad, `POST /almacen-api/door/open` responde
  `409 remote_open_unavailable` y no encola nada. Un firmware `2.6-ota` o un
  rollback no recibe comandos que no entiende.

### RF-294 — Comando remoto `open`
- **RF-294.1**: `POST /almacen-api/door/open` encola un comando `open` en
  `device_commands` para el RPI propietario del pack, con payload
  `{room_id, requested_by, requested_at, source:"timbre", protocol:"remote-open-v1"}`.
- **RF-294.2**: el ESP32 consulta la cola local cada ~2 s (con backoff ante
  fallos) y ejecuta `startLockSequence()`; el QR mantiene prioridad absoluta.
- **RF-294.3**: el resultado del comando se reporta a `command-result` cuando el
  relé vuelve a reposo, no durante la secuencia eléctrica.
- **RF-294.4**: una apertura duplicada en una ventana de 5 s reutiliza el
  comando pendiente y no genera una segunda orden.

### RF-295 — Veracidad del evento y visitas
- **RF-295.1**: la solicitud remota ya **no** emite `EV_DOOR_OPEN` al motor de
  grabación. La visita la crea el push físico `PROXIMITY OPEN` del SNZB-04P.
- **RF-295.2**: si el comando no llega o el relé falla, no se crea una visita
  `NO_SHOW` fantasma.
- **RF-295.3**: si la puerta ya está `OPEN`, la API responde `already_open` sin
  encolar un nuevo comando.

### RF-296 — Operación, cuota y pruebas
- **RF-296.1**: no se consulta Tuya ni se añaden pollers de nube. El poll de
  comandos es local, autenticado con la credencial del dispositivo y con backoff
  (2 s → 10 s → 30 s) ante errores.
- **RF-296.2**: la ventana del timbre se mantiene en 8 s; la confirmación visual
  sigue llegando por SSE (`door_state = OPEN`).
- **RF-296.3**: unit de política, test estático de contrato, BLOCK 86 del runner
  y regresión completa en verde.
- **RF-296.4**: el despliegue requiere publicar `CERRADURA 2.7-ota` y aplicar la
  OTA al ESP32 del pack; la API es segura antes del OTA porque la capacidad no
  está anunciada.

**Estado F116:** implementación de código completada; OTA y prueba física
pendientes.

### RF-297 — Monigote del dashboard en tiempo real por sensores y ficha
- **RF-297.1**: la posición del monigote de `/dashboard` se deriva de los
  sensores vivos (`door_state`, `presence_state`, `last_*`) y no del badge de
  acceso. `PRESENT` → dentro; `ABSENT`/stale → fuera; apertura reciente sin
  presencia → umbral.
- **RF-297.2**: un acceso válido con ficha/NFC (`QR_VALIDATE`/`OPEN` OK con
  `meta.key_id`) inicia la secuencia visual (`AT_QR` → `CROSSING` → `INSIDE`)
  aunque no exista estancia de huésped. Una ficha denegada no mueve el monigote.
- **RF-297.3**: la máquina de estados de acceso (`deriveChoreography`), las
  reglas de entrada/salida (F42/F57), los badges y las anomalías no cambian.
- **RF-297.4**: `/live` y el SSE exponen de forma aditiva la frescura de los
  sensores (`door_stale`, `presence_stale`, edades y umbrales) para que el panel
  no afirme “dentro” con un `PRESENT` viejo.
- **RF-297.5**: sin polling a Tuya ni llamadas de nube; todo sale de la BD
  local, el push de sensores y el SSE.

**Estado F118:** implementado; pendiente prueba física con QR y ficha.

### RF-298 — La regresión no debe borrar la calibración del radar
- **RF-298.1**: antes de los bloques del asistente de sensores, `run-tests.sh`
  guarda el perfil del radar (`devices.meta_json.calibration` o
  `calibration_previous`) en un fichero temporal.
- **RF-298.2**: al terminar (incluido un fallo o interrupción), el runner
  reaplica ese perfil por MQTT y persiste la calibración; nunca deja el radar
  en la base F110 de 6 m como efecto colateral.
- **RF-298.3**: el runner verifica al final que `maximum_range` coincide con el
  perfil guardado. El comando manual `radar-apply-profile.php --room=<id>`
  sigue disponible para restaurar una calibración archivada.
- **RF-298.4**: `radar-apply-profile.php` acepta `--profile-file` para aplicar
  un snapshot sin depender del meta actual.

**Estado F118.1:** implementado; pendiente prueba física con el perfil de 3 m.

### RF-299 — Salida en tiempo real con radar que sigue viendo el pasillo
- **RF-299.1**: en un ciclo de salida acreditado (apertura posterior a la
  entrada confirmada + cierre), si no llega ningún reporte de presencia
  posterior al cierre en `EXIT_NO_PRESENCE_AFTER_CLOSE_SECONDS` (3 s), la
  estancia se confirma como salida aunque `presence_state` siga en `PRESENT`.
  Esto evita esperar a que el radar pierda un objetivo del pasillo dentro de su
  alcance.
- **RF-299.2**: un `PRESENT` posterior al cierre cancela el heurístico y
  mantiene la estancia dentro (el huésped cerró desde dentro o volvió).
- **RF-299.3**: el monigote aplica la misma regla (hold visual de 3 s), por lo
  que pasa a `OUTSIDE` al mismo tiempo que el backend confirma la salida.
- **RF-299.4**: la guarda de ausencia sostenida baja de 3 s a 1 s
  (`EXIT_ABSENCE_GUARD_SECONDS`, default 1).
- **RF-299.5**: `EXIT_NO_PRESENCE_AFTER_CLOSE_SECONDS=0` desactiva el
  heurístico y vuelve al comportamiento solo-ABSENT.

**Estado F118.2:** implementado; pendiente prueba física de salida.

### RF-300 — Estabilidad del monigote en entrada, salida y ficha sin estancia
- **RF-300.1**: con la puerta abierta, el monigote de `/dashboard` no debe
  mostrar `OUTSIDE` para estados físicos: permanece en el umbral o pasa a
  `INSIDE` solo con presencia posterior a la apertura.
- **RF-300.2**: al abrir la puerta en una salida, el monigote pasa al umbral con
  `?`; `entry_confirmed_at` no se usa como evidencia de “dentro” en ese ciclo.
- **RF-300.3**: una habitación FREE sin estancia ni ficha no muestra `INSIDE`
  por presencia sola.
- **RF-300.4**: una ficha/NFC sin estancia se representa igual que una estancia,
  sin caducidad temporal: episodio `key_episode` persistente
  (`pending`/`inside`/`exit`) que solo termina por ausencia o salida.
- **RF-300.5**: la verificación de salida tiene un máximo de **15 s**
  (`EXIT_MAX_VERIFY_SECONDS`). Al agotarse, la estancia/el monigote pasan a
  fuera aunque el radar siga en `PRESENT`.
- **RF-300.6**: la guarda de ausencia sigue en 1 s y el heurístico rápido de 3 s
  sin presencia posterior al cierre se mantiene.

**Estado F118.3:** implementado (código); pendiente prueba física y reinicio API.

### RF-301 — Sincronización total y decisión tras cierre
- **RF-301.1**: tras un `PROXIMITY CLOSED`, el monigote permanece en el umbral
  **2,3 s** (`CLOSE_DECISION_MS`) antes de decidir dentro/fuera. En una entrada
  sin presencia a los 2,3 s se mantiene en el umbral hasta la ventana de
  entrada/confirmación (opción conservadora), evitando el salto fuera→dentro.
- **RF-301.2**: todos los holds/ventanas usan la hora del servidor
  (`server_ts` con ms) para que dos dispositivos coincidan aunque sus relojes
  difieran.
- **RF-301.3**: la fase de ficha (`key_episode.phase`) se calcula en el servidor
  (`KeyEpisodePolicy`) y todos los dispositivos la consumen; no hay
  `localStorage` ni fase local que pueda divergir.
- **RF-301.4**: el badge de acceso también se deriva de un snapshot
  determinista del servidor (`deriveEpisodesFromSnapshot`), sin acumular
  episodios locales. Dos dispositivos con el mismo snapshot/hora muestran el
  mismo estado y monigote.
- **RF-301.5**: `server_ts` es aditivo en `/live` y SSE; sin migración.

**Estado F118.4:** implementado (código); pendiente prueba física con dos dispositivos.

## F119 — Panel CRM v2 y analítica de uso (RF-302…RF-310)

**Objetivo:** rediseñar `/panel` para que sea claro, visual y usable, sin perder
ninguna función existente, y añadir un explorador de analítica de uso calculado
solo con datos locales.

- **RF-302 (UI):** tema claro moderno, sidebar agrupado (Operación, Personas,
  Análisis, Sistema), topbar con búsqueda global, rango de fechas, indicador de
  actualización y drawer de detalle. Responsive en móvil con menú deslizante y
  backdrop.
- **RF-303 (Dashboard):** KPIs de ocupación, personas dentro, accesos, escaneos,
  anomalías, estancia media, visitas de almacén y dispositivos; donut de estados,
  tendencia de ocupación, actividad por periodo, mapa de habitaciones, “ahora
  mismo”, rankings, accesos, anomalías, almacén y acciones rápidas.
- **RF-304 (Analítica):** endpoints de solo lectura `GET /api/v1/analytics/*`
  con rango `days=1..366`; overview, live, workers, rooms, accesses, keys,
  devices, anomalies, warehouse y search. Todos leen la BD local; **cero llamadas
  a Tuya**.
- **RF-305 (Personas):** por trabajador, sesiones, tiempo, salas distintas,
  llaves, denegaciones, timeline, actividad diaria, mapa de calor día×hora,
  últimas sesiones y accesos con llave.
- **RF-306 (Habitaciones):** estado en vivo, mapa de salas, sesiones, accesos,
  denegaciones, anomalías, visitas de almacén, estancias, dispositivos y detalle
  por drawer.
- **RF-307 (Accesos y otros):** series y resúmenes de accesos, uso de llaves/NFC,
  salud/batería/firmware de dispositivos, tendencias de anomalías y métricas de
  almacén (visitas, resultados, grabaciones y disco).
- **RF-308 (UX):** búsqueda global, enlaces profundos por hash (`#w`, `#ro`,
  `#ana`…), actualización local cada 20 s solo con pestaña visible, estados de
  carga/vacío/error, tablas responsive y exportación visual.
- **RF-309 (Compatibilidad):** se conservan todos los endpoints y acciones
  existentes; `/dashboard`, `/almacen`, `/llaves` y `/timbre` no se modifican.
- **RF-310 (Datos):** ocupación histórica aproximada con `stays`; no se añade
  histórico de estados. Migración `0144` solo añade índices de rango.

**Estado F119:** implementado (código); regresión **1129 passed, 0 failed,
16 skipped**; validación visual desktop/móvil con Playwright.

## F120 — Panel CRM v2.1: operación vinculada y calidad (RF-311…RF-330)

**Objetivo:** convertir los listados del panel en una cadena operativa navegable
(espacio → ocupación → QR → acceso → deuda → anomalía; almacén → visita →
grabación), corregir filtros y formularios engañosos y elevar la accesibilidad y
la legibilidad sin cambiar el lenguaje visual de F119. Sin pollers ni llamadas
periódicas a Tuya.

- **RF-311 (Anomalías legibles):** todo listado, tarjeta, drawer, búsqueda,
  análisis y exportación muestra el **título** de la anomalía como contenido
  principal y el código A1–A8 como dato secundario. La descripción y la acción
  recomendada están disponibles con ratón, foco de teclado y toque; nunca solo
  con `title`.
- **RF-312 (Reapertura con auditoría):** `POST /api/v1/anomalies/{id}/reopen`
  permite reabrir una anomalía `DISMISSED` con motivo obligatorio, actor y
  fecha; conserva el reconocimiento y el descarte previos en campos de
  auditoría separados. Solo se permite sobre anomalías descartadas manualmente
  (`dismissed_by <> 'system'`).
- **RF-313 (Reapertura inicial F120):** una operación única e idempotente reabre
  las anomalías descartadas manualmente con motivo
  `Reapertura inicial para revisión F120`. Las resueltas por `system` no se
  tocan.
- **RF-314 (Tipo Normal → Standard):** todas las salas `TIPO_NORMAL` pasan a
  `STANDARD`; se migran `worker_role_room_types`, `worker_room_overrides`,
  `access_key_room_types`, `time_slots` y `key_access_events` cuando
  corresponda; se elimina el tipo `TIPO_NORMAL`. `STANDARD`, `ALMACEN_BEBIDAS`
  y `TIMBRADO` conservan su comportamiento.
- **RF-315 (Acciones por espacio):** cada fila de Habitaciones ofrece **Ver
  panel** (`/dashboard?room=ID`, `/almacen?room=ID` o `/timbre?room=ID` según
  tipo), **Calibrar** (`/sensores?room=ID`) y **Ver detalle**. `/sensores`
  respeta `?room=` antes que `localStorage`.
- **RF-316 (Ocupaciones unificadas):** la sección Estancias muestra estancias de
  huéspedes (`stays`) y sesiones de empleados (`worker_sessions`) en una sola
  vista con filtros por tipo, sala, estado, periodo y medio de acceso.
- **RF-317 (Duración reservada vs real):** para huéspedes, la duración real se
  calcula desde `first_entry_at` hasta la salida/cierre, o hasta ahora si sigue
  dentro. La reservada se muestra por separado. Para empleados, la reservada es
  “No aplica” y la real sale de `worker_sessions`.
- **RF-318 (Medio de acceso):** cada ocupación indica QR de estancia, QR de
  llave, ficha NFC, QR maestro de trabajador o acceso no identificado, sin
  inferir vínculos por cercanía temporal.
- **RF-319 (Vinculación):** los registros relacionados son enlazables: sala,
  estancia, QR, deuda, acceso, anomalía, trabajador, visita y grabación. Cuando
  no exista clave durable se muestra “Sin vínculo registrado”.
- **RF-320 (Expediente lateral):** estancia, trabajador, anomalía y visita de
  almacén disponen de drawer con cronología/resumen, relaciones y acciones
  contextuales. La navegación profunda (`#st?stay=`, `#an?anomaly=`,
  `#ro?room=`) abre el registro concreto.
- **RF-321 (QR):** el estado no confunde `consumed_at` con cierre definitivo;
  se distinguen emitido, en uso, caducado para llegada, caducado, revocado y
  estancia cerrada. No se ofrece copiar el JTI como si fuese un QR utilizable.
- **RF-322 (Deudas):** los KPIs y etiquetas usan los estados canónicos
  `PENDING_SYNC`, `SYNCING`, `SYNCED`, `FAILED`; “Reintentar” solo aparece
  cuando es accionable.
- **RF-323 (Accesos):** los filtros de trabajador, llave, resultado y fechas
  alteran realmente la tabla visible; las etiquetas de credencial son legibles
  y cada evento enlaza a sus entidades relacionadas.
- **RF-324 (Estancias correctas):** el filtro de estado filtra; el cierre envía
  `Idempotency-Key`; la confirmación identifica sala y estancia.
- **RF-325 (Analítica de almacén):** selector de almacén cuando hay más de uno;
  cámaras configuradas/online/offline/sin verificar; visitas reales, ruido y
  no-show separados; disparadores, duración, grabaciones por estado, duración y
  tamaño del periodo; visitas enlazables a su detalle.
- **RF-326 (Logs del almacén):** listado filtrable por almacén, periodo, tipo y
  estado con eventos físicos y decisiones (puerta, presencia, movimiento, luz,
  aplicado/descartado y motivo). Sin payloads completos por defecto.
- **RF-327 (F38 Trabajadores):** el módulo carga roles antes de abrir el alta y
  el drawer enlaza sesiones, llaves, accesos y visitas. Las acciones tienen
  texto o nombre accesible.
- **RF-328 (Formularios):** todos los formularios de alta/edición cargan sus
  dependencias antes de abrir, usan una sola fuente de verdad por campo,
  normalizan IDs numéricos, muestran errores inline y bloquean el guardado
  durante el envío.
- **RF-329 (Datos demo):** un script idempotente crea una sala demo de cada tipo
  (`DEMO-STANDARD`, `DEMO-ALMACEN`, `DEMO-TIMBRADO`) y registros de muestra
  identificables, sin packs ni automatizaciones físicas. Otro comando los
  elimina sin tocar datos reales.
- **RF-330 (Calidad):** contraste AA en texto funcional; objetivos táctiles de
  44×44 px; tooltips accesibles; búsqueda disponible en móvil; foco atrapado y
  restaurado en drawers/modales; estados explícitos de carga, vacío y error;
  cifras tabulares y menor repetición de tarjetas KPI.

**Fuera de alcance:** predicción de anomalías, decisiones financieras
automáticas, reapertura masiva de anomalías auto-resueltas, creación de vídeo
ficticio y cualquier sondeo periódico a Tuya.

## F121 — Filtros de listados del panel CRM (RF-331…RF-338)

- **RF-331 (Accesos por sala y tipo):** la sección Accesos permite combinar
  filtros de sala, tipo, trabajador, resultado y fechas. Todos los filtros son
  acumulativos (AND) y «Limpiar» restaura el listado completo.
- **RF-332 (Tipo unificado):** el filtro de tipo abarca tanto credenciales
  (`QR`, `NFC`) como eventos de puerta (`QR_VALIDATE`, `OPEN`, `AUTO_LOCK`,
  `MANUAL_LOCK`, `DENIED`, `WORKER_EXIT`). La etiqueta visible es legible para
  el operador.
- **RF-333 (Tabla unificada al filtrar):** al aplicar cualquier filtro, la tabla
  sigue mostrando la unión de `access_events` y `key_access_events`; no se
  pierden los eventos de puerta ni los accesos con llave.
- **RF-334 (QRs):** el listado de QRs permite filtrar por sala, estado real
  (`active`, `consumed`, `revoked`, `expired`) y buscar por JTI. El resultado
  visible se amplía a 200 registros.
- **RF-335 (Deudas):** el listado de deudas permite filtrar por sala, estado
  canónico y rango de fechas. El resultado visible se amplía a 200 registros.
- **RF-336 (Fichas NFC):** el listado permite filtrar por estado y buscar por
  número, código enmascarado, llave o notas.
- **RF-337 (Llaves):** el listado permite filtrar por tipo (`QR`/`NFC`) y
  trabajador, además de búsqueda y estado.
- **RF-338 (Monitor):** el listado de eventos recientes permite filtrar por
  sala, tipo de evento y resultado. No se añade ningún sondeo ni llamada a
  Tuya; todo sale de la base local.

**Fuera de alcance:** nuevas migraciones, cambios en el modelo de datos y
cualquier automatización que consulte Tuya.

## F123 — Llaves de acceso sin bloqueo + sesiones autocurables (RF-339…RF-343)

**Motivo:** una ficha NFC o un QR de llave de `WORKER` devolvía
`409 already_inside` cuando el trabajador ya tenía una sesión abierta en la
sala. Si el sensor no cerraba la sesión (por ejemplo, en una sala sin estancia
de huésped y con presencia Zigbee descartada por F48), la llave quedaba
bloqueada indefinidamente. El QR del dashboard sí abría porque usa el flujo de
huésped.

- **RF-339 (llaves siempre abren):** `/api/v1/qr/validate` y
  `/api/v1/keys/validate` con una llave de titular `WORKER` **nunca** devuelven
  `already_inside`. Si existe una sesión activa del trabajador en la sala, se
  reutiliza (`session_reused=true`) y se abre la puerta. No se duplica la
  sesión. La respuesta es aditiva; el resto de campos no cambia.
- **RF-340 (sesión caducada):** una sesión activa con antigüedad mayor o igual
  que `WORKER_SESSION_STALE_SECONDS` (def. 43200 s = 12 h) se cierra como
  `exit_kind=AUTO` con un evento `WORKER_EXIT` (motivo `stale`) antes de crear
  una sesión nueva. `0` desactiva el autocierre.
- **RF-341 (QR maestro):** `/api/v1/workers/qr/validate` conserva el
  `409 already_inside` (RF-W3.5) y ahora escribe un `access_events` `DENIED`
  con motivo `already_inside` y `worker_session_id` (RF-171.3).
- **RF-342 (cierre manual):** `POST /api/v1/workers/sessions/{id}/close`
  (scope `workers:write`) cierra una sesión activa como `AUTO`, con motivo
  opcional, evento `WORKER_EXIT` y comportamiento idempotente si ya estaba
  cerrada. No requiere migración.
- **RF-343 (panel):** `/panel` muestra las sesiones abiertas con un botón
  **Cerrar sesión**. `GET /api/v1/workers/inside` y
  `GET /api/v1/workers/{id}` exponen `session_id` de forma aditiva.

**Fuera de alcance:** cambiar la detección de salida por sensores, alterar F48
o F114, reintroducir Tuya o añadir polling.

**Trazabilidad:** `WorkerSessionReusePolicy`, `AccessKeyService`,
`WorkerQrService`, `WorkerService`, `WorkerController`, `panel/index.html`,
`WorkerSessionReusePolicyTest`, BLOCK 69 del runner (ampliado).

## F124 — Luz al abrir por credencial (RF-344…RF-348)

**Motivo:** en las habitaciones normales la luz se enciende al llegar
`PROXIMITY=OPEN` (F28). Si el sensor de puerta se rompe, la puerta se abre pero
la luz no se enciende. Se añade el encendido por credencial como plan B.

- **RF-344 (encendido por credencial):** al validar correctamente una
  credencial y abrir el cerrojo (`open.ok=true`), se enciende la luz de la
  habitación. Cubre el QR de huésped (`/api/v1/qr/validate`), el QR de llave y
  la ficha NFC (`/api/v1/keys/validate`, también vía `/qr/validate`) y el QR
  maestro (`/api/v1/workers/qr/validate`). El encendido por apertura física de
  puerta se mantiene.
- **RF-345 (independiente del sensor):** el encendido por credencial no
  depende de ningún evento del sensor de puerta; funciona con el sensor roto o
  sin señal.
- **RF-346 (ámbito y condición):** solo se enciende si el cerrojo abre
  (`gateway.open()` devuelve `ok`). Se excluyen `ALMACEN_BEBIDAS` y `TIMBRADO`,
  que conservan su automatización propia; el resto de tipos (incluido
  `STANDARD`) encienden.
- **RF-347 (best-effort):** un fallo del switch no bloquea la validación ni la
  apertura; se registra y se ignora.
- **RF-348 (verificación):** unit test del encendido por credencial (éxito,
  fallo de cerrojo y tipos excluidos) y BLOCK 92 del runner. Sin migración y
  sin cambios de forma en los contratos.

**Fuera de alcance:** apertura remota del timbre, apertura manual de admin
(`/api/v1/locks/{id}/open`), cambio del apagado automático de la estancia y
reintroducir Tuya o polling.

**Trazabilidad:** `SwitchService::turnOnForCredentialOpen`, `QrValidateService`,
`AccessKeyService`, `WorkerQrService`, `index.php`, `QrValidateServiceTest`
(sección F124) y BLOCK 92.
## F125 — Radar Studio: calibración visual y autoajuste del radar Zigbee (RF-350…RF-355)

**Motivo:** la calibración del radar de presencia (`ZY-M100-S_2`) es difícil de
entender y de repetir: depende de distancias DP 9 ruidosas, fases y ventanas
que el operario no puede interpretar. Además, la presencia operativa puede
descartar un `PRESENT` real como `uncorroborated`, y el `maximum_range` no es
el borde físico de detección. Se necesita una vista visual honesta y asistentes
que midan con el propio radar, sin cinta métrica.

- **RF-350 (vista viva):** `/sensores` ofrece una pestaña **Radar Studio** con
  ejes X/Y en metros, círculo de alcance configurado, hueco de `minimum_range`,
  densidad radial de ecos DP 9, presencia DP 1 en verde y movimiento sin
  presencia en ámbar. El radar no informa ángulo; la UI no debe inventarlo.
- **RF-351 (perfil con confirmación):** sliders de sensibilidad y alcance con
  preview local inmediato; el cambio solo se considera aplicado cuando llega un
  push nuevo del radar que lo confirma. Si no confirma, no se persiste ni se
  pinta como aplicado.
- **RF-352 (auto-alcance sin cinta):** con el radar temporalmente a 9,5 m, el
  operario camina hacia atrás hasta perder la presencia; el servidor estima el
  borde con el último `PRESENT`, la mediana robusta de ecos previos al `ABSENT`
  y aplica `maximum_range = borde − margen`, con confirmación por push.
- **RF-353 (auto-sensibilidad):** con una ventana de movimiento real, el
  servidor mide ecos DP 9, transiciones DP 1 y presencia, y recomienda el valor
  más bajo que detecte de forma fiable. No sube la sensibilidad a ciegas.
- **RF-354 (reposo exterior):** con el operario fuera y el radar en `ABSENT`, un
  reposo de 60 s sin `PRESENT` nuevos confirma el exterior. Si aparece un
  `PRESENT`, el sistema reduce el alcance por pasos (0,30 m, máx. 6) y vuelve a
  comprobar, con motivos de parada explícitos.
- **RF-355 (reentrada y diagnóstico):** la reentrada exige un `PRESENT` con
  marcador nuevo; el diagnóstico explica por qué no detecta (antigüedad, LQI,
  configuración inválida, `minimum_range`, `fading_time`, puerta abierta, modo
  de presencia de la sala y descartes `uncorroborated`).

**Fuera de alcance:** Tuya, pollers nuevos, cambios en la fusión de presencia,
migraciones de datos y modificaciones del wizard de verificación existente.

**Trazabilidad:** `RadarStudioController`, `RadarScope`, `RadarAutoTune`,
`RadarStudioStore`, `radar-scope.js`, `radar-studio.js`, `sensores.html`,
`RadarAutoTuneTest`, `RadarScopeTest`, `RadarStudioStoreTest`,
`radar-scope.test.js`, BLOCK 93 del runner.
## F126 — Control remoto de habitaciones (RF-360…RF-372)

**Motivo:** el panel lista las habitaciones pero no permite operar la luz, la
cerradura ni liberar el ciclo desde el propio listado. El dashboard solo ofrece
el reset. Se necesita una vista remota única, por sala, con estado verídico y
acciones auditables, sin reintroducir Tuya ni añadir pollers.

- **RF-360 (estado de sala):** una llamada devuelve sala, reserva, inicio
  real, tiempo restante/exceso, presencia, trabajadores dentro, puerta, luz,
  cerradura, QR, dispositivos, firmware, anomalías y deuda. Incluye
  `capabilities` para que la UI deshabilite acciones no disponibles.
- **RF-361 (listado masivo):** el panel obtiene un resumen por sala en una sola
  llamada para pintar estado y botones sin N+1.
- **RF-362 (luz):** estado real por push (`switch_state`), última orden,
  pendiente de confirmación y error. Encender y apagar usan el transporte
  Zigbee existente; sin dispositivo, `installed=false`.
- **RF-363 (abrir cerradura):** la acción unificada usa `LockService` en salas
  normales y `WarehouseDoorOpenService` en `ALMACEN_BEBIDAS`/`TIMBRADO`.
  Respeta el cooldown; solo `locks:override` puede forzarlo. En el dashboard no
  se expone el forzado.
- **RF-364 (reset):** misma semántica que el reset actual: revoca QR, cierra
  estancias, elimina deudas y outbox asociado, limpia IoT/cooldown y apaga la
  luz. No crea QR nuevo. Devuelve contadores de lo realizado.
- **RF-365 (panel):** el listado muestra estado de reserva, ocupación, puerta,
  luz y anomalías, con acciones por fila y en el drawer. Toda acción destructiva
  pide confirmación y refresca el estado.
- **RF-366 (dashboard):** barra de control con luz, apertura y reset, además del
  estado ampliado. Mantiene el acceso LAN sin sesión CRM.
- **RF-367 (operativas seguras):** desde el panel se puede cerrar la estancia,
  revocar el QR, cambiar el estado de la sala, comprobar dispositivos,
  identificar y pausar automatizaciones reutilizando endpoints existentes.
- **RF-368 (almacén):** el estado incluye cámaras, grabación, visitas recientes
  y movimiento. El panel permite encender/apagar cámaras, activar/desactivar
  grabación, sincronizar go2rtc y abrir la puerta remota.
- **RF-369 (firmware):** el panel muestra variante, versión, capacidad OTA,
  releases y operación activa por dispositivo RPI de la sala; permite actualizar,
  cambiar variante y cancelar reutilizando los endpoints F100.
- **RF-370 (seguridad):** las rutas canónicas usan los scopes existentes
  (`rooms:read`, `switches:write`, `locks:open`, `rooms:state`). La fachada
  `/dashboard-api` mantiene la política LAN del dashboard y no permite forzar
  cooldown.
- **RF-371 (compatibilidad):** las rutas previas (`/switches`, `/locks`,
  `/dashboard-api/rooms/reset`) siguen funcionando y delegan en la misma lógica.
- **RF-372 (sin cuota):** sin Tuya, sin polling periódico nuevo y sin
  migraciones. La confirmación física de luz y puerta sigue llegando por push.

**Fuera de alcance:** automatizaciones programadas, cambios de calibración,
borrado de historial y control de dispositivos no presentes en el pack.

**Trazabilidad:** `RoomControlStatusService`, `RoomRemoteUnlockService`,
`RoomResetService`, `RoomControlController`, `panel-v2.js`, `dashboard.html`,
`RoomControlStatusTest`, `RoomResetServiceTest`, `RoomControlUiTest`,
`RoomControlTest`, `ResetCleanupTest`, BLOCK 94 del runner.

## F127 — API unificada y códigos reales de habitación (RF-373…RF-380)

**Motivo:** el dashboard usaba `/dashboard-api/rooms/...` para evitar el login,
mientras la API canónica vivía en `/api/v1`; además, la emisión de QR exigía el
`room_id` interno aunque el TPV/VB6 conoce el código real (`codhab`).

- **RF-373 (rutas unificadas):** el dashboard usa las rutas canónicas
  `/api/v1/rooms/...`; `/dashboard-api/rooms/...` queda como alias deprecado.
- **RF-374 (sesión LAN):** `GET /dashboard` emite una cookie firmada
  `dashboard_session` con TTL configurable. El middleware la acepta como
  cliente `DASHBOARD-LAN` con scopes limitados.
- **RF-375 (scopes de dashboard):** `rooms:read`, `switches:write`,
  `locks:open` y `rooms:state`. No incluye `locks:override`.
- **RF-376 (luz canónica):** `POST /api/v1/rooms/{id}/light` acepta
  `{state:"ON|OFF"}`; `/light/on` y `/light/off` se mantienen como alias.
- **RF-377 (código real):** `GET /api/v1/rooms/by-code/{code}` resuelve la sala
  por `rooms.code`, que coincide con el `codhab` del TPV/VB6.
- **RF-378 (QR por código):** `POST /api/v1/qr` acepta exactamente uno de
  `room_id` o `room_code`. Ambos o ninguno → `422`; `codhab` incoherente →
  `409 room_code_mismatch`.
- **RF-379 (compatibilidad):** `room_id` sigue funcionando. Las respuestas de
  emisión añaden `room_code` y `room`.
- **RF-380 (seguridad de herramientas):** se eliminan claves y contraseñas
  hardcodeadas de la guía VB6 y de `make-reservation-qr`; se usan variables de
  entorno.

**Fuera de alcance:** mapping multi-fuente (VB6/TPV/PMS), migraciones de datos,
cambio de la autenticación CRM y eliminación inmediata de los alias.

**Trazabilidad:** `DashboardSessionService`, `AuthApiKeyMiddleware`,
`RoomControlController`, `QrIssueService`, `QrController`, `RoomController`,
`dashboard.html`, `make-reservation-qr`, `DashboardSessionTest`,
`F127ApiUnificationTest`, BLOCK 95.

## F128 — Control de sala por código real (RF-381…RF-385)

**Motivo:** las rutas de control usaban solo `{id}` interno; el TPV/VB6 conoce
el código real (`codhab == rooms.code`).

- **RF-381 (rutas por código):** se añaden `/api/v1/rooms/by-code/{code}/...`
  para estado, luz, apertura y reset.
- **RF-382 (sin duplicar lógica):** todas las acciones resuelven la sala con un
  único `resolveRoomId()`; comparten controlador, servicios, scopes e
  idempotencia con las rutas por `{id}`.
- **RF-383 (compatibilidad):** las rutas `/api/v1/rooms/{id}/...` no cambian.
- **RF-384 (scopes):** los mismos scopes que sus equivalentes por ID.
- **RF-385 (errores):** código inexistente → `404 not_found`.

**Trazabilidad:** `RoomControlController`, `index.php`,
`F128ByCodeRoutesTest`, BLOCK 96.

## F125.1 — Calibración guiada del radar (RF-356…RF-361)

**Motivo:** el Radar Studio base permite ajustar y probar, pero el operador
necesita un flujo lineal que le diga qué hacer en cada momento y que impida
avanzar sin superar el paso anterior.

- **RF-356 (wizard lineal con bloqueo):** `/sensores` muestra un stepper con
  pasos `Ajuste manual → ¿El radar te ve? → Paseo → Sensibilidad → Fuera →
  Dentro → Fuera final → Calibrado`. Solo el paso actual tiene botones
  habilitados; los futuros quedan bloqueados y los superados en verde.
- **RF-357 (ajuste manual):** el paso 1 permite ajustar sensibilidad, alcance
  máximo, mínimo (0 permitido) y retardo. El perfil se aplica con confirmación
  por push. Aplicar un perfil nuevo reinicia las pruebas para no validar una
  configuración distinta.
- **RF-358 (¿te ve? y paseo manual):** el paso 2 comprueba 10 s de presencia.
  El paso 3 es manual: el operador empieza en la distancia mínima, camina hacia
  atrás y pulsa «Prueba buena» cuando lo considera; el sistema no juzga la
  distancia de pérdida ni avanza sin esa confirmación.
- **RF-359 (sensibilidad):** el paso 4 mide 15 s y recomienda una sensibilidad.
  Si recomienda un valor distinto, el operador acepta o mantiene la actual; si
  no hay cambio, avanza automáticamente.
- **RF-360 (fuera/dentro/fuera automáticos):** pasos 5, 6 y 7 de 30 s. Fuera
  exige ausencia sin `PRESENT`; dentro exige detección estable. Si falla, el
  paso se marca en rojo y el operador puede reintentar o volver a ajustar. No
  se reduce el alcance automáticamente.
- **RF-361 (estado y resumen):** el wizard se persiste por sala (sobrevive a
  recargas), detecta cambios de configuración y, al terminar, guarda el perfil
  en `devices.meta_json.calibration` con `source=radar-studio-guided-v1` y un
  resumen de pruebas.

**Fuera de alcance:** Tuya, pollers nuevos, migraciones y cambios en las rutas
antiguas de autoajuste (se conservan en «Avanzado»).

**Trazabilidad:** `RadarGuidedCalibration`, `RadarStudioController`,
`RadarStudioStore`, `radar-wizard.js`, `radar-studio.js`, `sensores.html`,
`RadarGuidedCalibrationTest`, `radar-wizard.test.js` y BLOCK 97.

### F125.1.1 — Corrección de `persistCalibration` con `$extra`

- **RF-361.1:** `persistCalibration()` declara `array $extra = []` y fusiona el
  resumen del wizard en la calibración persistida sin perder los valores
  numéricos. Sin `$extra`, el comportamiento es el anterior.
- Afecta a la ruta idempotente de `/radar/profile`, a la sensibilidad ya
  aplicada, al cierre del reposo exterior y al guardado final del wizard.
- **Trazabilidad:** `ZigbeeRadarCalibrationPersistTest` y BLOCK 97.

## F125.1.2 — Perfil MQTT por dispositivo (RF-362…RF-365)

**Motivo:** la API publica todas las órdenes Zigbee con el `.env` de producción
(1884). El radar de DEVELOPMENTROOM está en el broker de desarrollo (1886), por
lo que sus cambios nunca se confirman y la UI devuelve `not_confirmed`.

- **RF-362 (perfil por dispositivo):** cada dispositivo puede declarar
  `meta.mqtt_profile`. Sin perfil se usa el `.env` actual (producción).
- **RF-363 (perfiles seguros):** el fichero
  `config/zigbee-mqtt-profiles.json` no contiene contraseñas; solo puerto,
  usuario y ruta al fichero de credenciales. El perfil desconocido o inválido
  falla cerrado y no publica.
- **RF-364 (publicadores):** el radar (`ZigbeeRadarCalibrationService`) y la
  luz (`ZigbeeSwitchGateway`) aplican el perfil al proceso hijo de
  `publish-json.js`/`publish.js`/`read-state.js` sin tocar `.env`.
- **RF-365 (operación):** `bin/zigbee-mqtt-profile.php` diagnostica y asigna el
  perfil, con backup del meta y confirmación explícita. Solo el dispositivo dev
  se configura; los dispositivos de producción siguen en 1884.

**Fuera de alcance:** cambiar el `.env`, añadir un drop-in global de systemd o
mover dispositivos entre brokers.

**Trazabilidad:** `ZigbeeMqttProfile`, `ZigbeeRadarCalibrationService`,
`ZigbeeSwitchGateway`, `bin/zigbee-mqtt-profile.php`,
`ZigbeeMqttProfileTest`, `ZigbeeRadarCalibrationProfileTest`, BLOCK 98.

## F125.1.3 — Indicador visual de detección (RF-366…RF-368)

**Motivo:** en Radar Studio la presencia se veía solo en un pill pequeño y en
el brillo del croquis; el operador necesitaba mirar con atención para saber si
el radar le estaba detectando.

- **RF-366 (banner grande):** encima del croquis se muestra un banner a todo el
  ancho con icono, título, subtítulo y edad del último reporte.
- **RF-367 (estados):** verde **TE DETECTA** con `PRESENT`; ámbar
  **MOVIMIENTO SIN PRESENCIA** con ecos DP9 sin `PRESENT`; rojo **NO TE
  DETECTA** con `ABSENT` sin movimiento; gris **SIN DATOS** con `stale` o sin
  reportes. El color no es la única señal (icono + texto).
- **RF-368 (croquis):** el croquis mantiene el glow verde y el anillo ámbar, y
  añade un anillo/halo rojo tenue cuando no detecta y gris cuando no hay datos.

**Fuera de alcance:** cambios de backend, migraciones, Tuya o polling nuevo.

**Trazabilidad:** `detectionModel`/`buildSvg` en `radar-scope.js`,
`renderDetection` en `radar-studio.js`, `#radarDetection` en `sensores.html`,
`radar-scope.test.js` y BLOCK 97.

## F125.1.4 — Frescura real del radar (RF-369…RF-371)

**Motivo:** el radar publica cada ~1,5 s, pero el panel lo daba por online hasta
300 s y seguía mostrando una decisión `PRESENT_CONFIRMED` vieja.

- **RF-369 (umbral de radar):** `RADAR_PRESENCE_STALE_SECONDS` (def. 30 s) se
  aplica al health del dispositivo de presencia, al estado del radar, al banner
  y a la liveness/integración Zigbee. La ocupación de negocio conserva su
  umbral de 180 s.
- **RF-370 (decisión stale):** `presence_decision` expone `age_seconds` y
  `stale` recalculados; el dashboard muestra **SIN DATOS** en vez de `PRESENT`
  cuando la decisión está vieja.
- **RF-371 (coherencia):** `RoomLiveController`/`EventStreamController` marcan
  `presence_stale` por edad y añaden `radar_stale`; el SSE del dashboard
  reenvía el cambio al cruzar el umbral.

## F125.1.5 — Radar Studio en vivo (RF-372…RF-375)

- **RF-372 (canal en vivo):** `GET /radar/live` y `GET /radar/event-stream`
  (SSE) entregan presencia, salud, ajustes, movimiento/último eco y puerta con
  latencia de ~0,5 s.
- **RF-373 (fallback):** si SSE falla, el cliente consulta `/radar/live` cada
  1 s; al recuperar SSE, deja de hacer polling.
- **RF-374 (sin recargar):** el banner, los chips y el último eco se actualizan
  en vivo; el SVG/diagnóstico van a 1,5 s (cadencia del radar) y el wizard a
  1,5 s.
- **RF-375 (sin parpadeos):** render incremental, secuencias/abort de
  peticiones, tick local de edad/stale y refresco inmediato al volver a la
  pestaña. El roster del header se refresca cada 5 s.

**Fuera de alcance:** habilitar `availability` en Zigbee2MQTT (opción de
operación posterior), Tuya, migraciones o cambiar la ocupación de negocio.

**Trazabilidad:** `RadarFreshness`, `RadarLiveService`,
`RadarEventStreamController`, `radar-studio.js`, `sensor-wizard-v2.js`,
`dashboard.html`, `RadarFreshnessTest`, `radar-scope.test.js`, BLOCK 99.

## F125.1.6 — Distancia actual en el banner de detección (RF-386…RF-389)

**Motivo:** el banner mostraba `TE DETECTA`, pero el radar suele publicar
`target_distance = 0` entre lecturas DP9. El operador no sabía a qué distancia
estaba siendo detectado aunque el radar sí tuviera una lectura positiva
reciente.

- **RF-386 (distancia en el banner):** con `PRESENT`, el banner muestra la
  distancia positiva actual en metros.
- **RF-387 (solo actual):** se considera actual una lectura DP9 positiva con
  antigüedad ≤ umbral de frescura del radar (`RADAR_PRESENCE_STALE_SECONDS`,
  30 s por defecto). No se muestran distancias de episodios anteriores.
- **RF-388 (sin lectura fresca):** si no hay `target_distance` positivo ni DP9
  positiva fresca, el banner muestra `Presencia confirmada · distancia no
  disponible`.
- **RF-389 (contrato aditivo):** `GET /radar/live` añade `last_distance`,
  `last_distance_at`, `last_distance_age_s` y `last_distance_source` sin
  cambiar los campos existentes.

**Fuera de alcance:** ocupación de negocio, calibración del radar, migraciones,
Tuya o polling periódico.

**Trazabilidad:** `RadarLiveDistance`, `RadarDistanceReportRepository`,
`RadarLiveService`, `radar-scope.js`, `RadarLiveDistanceTest`,
`RadarDistanceReportRepositoryTest`, `radar-scope.test.js` y BLOCK 99.

## F125.3 — Aplicar/re aplicar radar: reportes inválidos y estado de UI (RF-390…RF-393)

**Motivo:** en `DEVELOPMENTROOM` (sala 201, device 1339) el broker dev publica
`maximum_range=-334889.04` intercalado con valores válidos. El panel lo
interpretaba como deriva, republicaba la calibración cada 3 s y cada
`Aplicar`/`Reaplicar` esperaba hasta 15 intentos (~10,5 s) para terminar en
`409`. Además, `Reaplicando calibración guardada…` quedaba visible para siempre
porque el éxito se escribía en otro nodo de la UI.

- **RF-390 (reporte inválido no es deriva):** un push con
  `settingsInvalidReason()!=null` (p. ej. `maximum_range` fuera de `[0.15,9.5]`)
  no se compara como deriva, no publica MQTT, no incrementa intentos y no pisa
  `devices.meta_json.calibration`.
- **RF-391 (estado explícito):** `/dashboard-api/sensores/v2/radar/{live,scope,direct}`
  exponen `calibration.status='invalid_reported'` con `invalid_reason` y el
  `reported` exacto. El panel muestra **REPORTE INVÁLIDO** y recomienda revisar
  el broker/converter Zigbee2MQTT; no muestra “Convergiendo”.
- **RF-392 (apply acotado):** la confirmación de `Aplicar`/`Reaplicar` ignora
  snapshots inválidos y corta tras 3 reportes inválidos consecutivos, sin
  esperar los 15 intentos. Respuesta `409 reported_settings_invalid` con
  `result.settings_invalid_reason` e `invalid_reports`.
- **RF-393 (UI sin mensaje pegado):** al terminar `Reaplicar`, `#applyStatus`
  muestra el resultado final (éxito o error), no el texto de progreso; mientras
  dura la acción se muestra el tiempo transcurrido.

**Fuera de alcance:** corregir el converter/versión de Zigbee2MQTT del broker
dev, cambiar la calibración guardada, Tuya, migraciones o polling periódico.

**Trazabilidad:** `RadarCalibrationConvergence`, `ZigbeeRadarCalibrationService`,
`RadarStudioController`, `radar-studio.js`, `RadarApplyInvalidReportTest`,
`RadarCalibrationConvergenceTest`, BLOCK 93B.

## F125.4 — Spool Zigbee sin atraso, confirmación directa y panel estable (RF-394…RF-401)

**Motivo:** el spool acumulaba cientos de miles de ficheros en `processed` y
`counts()` hacía `glob()` sobre ellos en cada mensaje. El worker no seguía el
ritmo del ingress: el radar llegaba a la BD con ~13 min de retraso y el panel
`/sensores` alternaba entre `SIN DATOS`, `REPORTE INVÁLIDO` y
`CONVERGIENDO`. `run/start` esperaba un push fresco y caducaba, haciendo
fallar F95/F102 de forma intermitente.

- **RF-394 (estado del spool barato):** el worker no escanea `processed` por
  mensaje; usa conteos ligeros y un total persistido. El estado se escribe como
  máximo una vez por segundo o al cerrar el lote.
- **RF-395 (retención):** `processed` y `quarantine` se purgan por antigüedad
  (`ZIGBEE_SPOOL_PROCESSED_RETENTION_DAYS` def. 2,
  `ZIGBEE_SPOOL_QUARANTINE_RETENTION_DAYS` def. 14). La purga nunca toca
  `incoming` ni `processing`.
- **RF-396 (purga manual):** `bin/zigbee-spool-prune.php` permite dry-run y
  `--apply`, por directorio y con días configurables.
- **RF-397 (confirmación directa):** `apply()` y `resetToBaseline()` confirman
  por lectura directa del topic de estado MQTT; si el broker no responde,
  caen al read-back por BD. No dependen del backlog del spool.
- **RF-398 (estado estable):** si el último push es inválido pero hay una
  lectura válida dentro de la ventana de frescura, `status()` usa la válida y
  expone `reported_invalid`/`reported_invalid_reason` como aviso secundario.
- **RF-399 (sin válido reciente):** se mantiene `invalid_reported` de forma
  estable; no se alterna con `mismatch`/`converging`.
- **RF-400 (UI):** el panel muestra una sola calibración principal (OK,
  convergiendo, inválido o sin datos) y, si aplica, el aviso de reporte
  inválido aislado.
- **RF-401 (runner):** F95/F102 hacen SKIP si el spool supera 60 s de retraso,
  en lugar de FAIL ambiental.

**Fuera de alcance:** corregir el converter/versión de Zigbee2MQTT del broker
dev, Tuya, migraciones o polling periódico.

**Trazabilidad:** `ZigbeeSpoolQueue`, `zigbee-spool-worker.php`,
`zigbee-spool-prune.php`, `ZigbeeRadarCalibrationService`, `RadarLiveService`,
`RadarStudioController`, `radar-studio.js`, `ZigbeeSpoolQueueTest`,
`ZigbeeSpoolWorkerTest`, `RadarDirectConfirmationTest`,
`RadarStatusStabilityTest`, BLOCK 93B/101.

### F125.4.1 — Inestabilidad del radar y fin del ping-pong (RF-402…RF-403)

- **RF-402 (estado inestable):** si dentro de `RADAR_UNSTABLE_WINDOW_SECONDS`
  (def. 10) hay dos o más configuraciones válidas distintas, el panel muestra un
  único estado **REPORTE INESTABLE** con las variantes; no alterna entre
  `applied` y `mismatch`.
- **RF-403 (racha estable):** tras publicar, un solo reporte aplicado no resetea
  `attempts`; se exige `RADAR_RECONCILE_SETTLE_REPORTS` (def. 5) reportes
  aplicados consecutivos. Si el radar alterna, la convergencia llega al máximo de
  intentos y deja de publicar.

**Trazabilidad:** `RadarCalibrationConvergence`, `ZigbeeRadarCalibrationService`,
`radar-studio.js`, `RadarConvergenceStabilityTest`, `RadarStatusStabilityTest`.

### F130 — Alcance operativo estricto del radar (RF-404…RF-408)

- **RF-404 (límite operativo):** `maximum_range` es el límite máximo de
  detección acreditable. Un `PRESENT` cuya DP9 nueva, marcada y correlacionada
  supere ese máximo **no** puede mantener ni crear presencia operativa; se
  convierte en `ABSENT` efectivo siguiendo las guardas normales de salida.
- **RF-405 (comparación):** la distancia se compara con el máximo en
  centímetros enteros, sin margen oculto. El valor igual al máximo se admite;
  un centímetro por encima se descarta. La DP9 bruta se conserva siempre como
  evidencia y para diagnóstico/calibración.
- **RF-406 (sin DP9):** un `PRESENT` sin una DP9 nueva y correlacionada con la
  misma `config_key` no acredita presencia (`range_unverified`). No actualiza la
  frescura operativa, no confirma entrada, no crea visitas ni dispara luz,
  grabaciones o salidas. `target_distance` cacheado sin marcador no es autoridad.
- **RF-407 (correlación):** solo cuenta el `distance_report` de la propia trama.
  Nunca se usa la última distancia de la sala, la serie de 60 s ni una lectura
  con otra configuración para decidir sobre un `PRESENT`.
- **RF-408 (compatibilidad):** un dispositivo de presencia Zigbee sin
  configuración de radar (`maximum_range`/DP9) conserva su comportamiento
  anterior. `ABSENT` nunca se bloquea por distancia. No hay migración, Tuya,
  sondeos ni pollers nuevos.

**Fuera de alcance:** alterar el conversor de Zigbee2MQTT, el calibrador o la
semántica física del firmware. El calibrador y las pruebas físicas siguen
leyendo DP1/DP9 brutos.

**Trazabilidad:** `RadarOperationalRangeDecision`, `IotSessionService`,
`RadarLiveService`, `RadarScope`, `radar-scope.js`, `radar-studio.js`,
`RadarOperationalRangeDecisionTest`, `radar-scope.test.js`, BLOCK 102.

### F132 — Presencia radar veraz y transiciones estables (RF-409…RF-414)

- **RF-409 (política única):** cuando una sala tiene una política radar explícita
  (`rooms.presence_mode_override`), esa política es la única autoridad de
  admisibilidad. El filtro hotelero de F48 no puede volver a descartar como
  `no_context` una presencia que la decisión radar ya confirmó. Sin override se
  conserva el comportamiento hotelero actual.
- **RF-410 (resultado final):** todo evento de presencia publica un resultado
  operativo final con su motivo, modo efectivo y estado de presencia resultante.
  Una decisión intermedia confirmada que después no se aplica debe reportarse
  como bloqueada, nunca como aplicada.
- **RF-411 (transición pendiente):** en una sala normal con override explícito,
  una detección admisible se mantiene `RADAR_PRESENT_ENTRY_HOLD_SECONDS`
  (def. 1,5 s) antes de publicarse. Una ausencia auténtica se sostiene
  `RADAR_ABSENT_EDGE_GRACE_SECONDS` (def. 4 s en sala normal; 0 en almacén y
  TIMBRADO) antes de cerrar la presencia. Una evidencia contraria cancela la
  transición.
- **RF-412 (resolución sin mensajes):** una transición pendiente vence aunque el
  sensor no vuelva a publicar. El worker local `exit-scan` revalida la evidencia
  persistida y aplica el estado con el mismo bloqueo e idempotencia que la
  ingesta; no consulta el dispositivo ni crea pollers.
- **RF-413 (panel):** el panel distingue presencia aplicada, entrada pendiente,
  ausencia pendiente (manteniendo la presencia anterior) y detección bloqueada.
  `candidate_absent` nunca se presenta como «el radar te ve». El código técnico
  queda en el diagnóstico, no en el mensaje principal.
- **RF-414 (compatibilidad):** se conservan F130 (alcance operativo estricto),
  los contratos existentes y el comportamiento de almacén/TIMBRADO. Las columnas
  y campos nuevos son aditivos; un payload antiguo sin `outcome` sigue
  interpretándose por `apply` + `discard_reason`. Sin Tuya ni polling nuevo.

**Trazabilidad:** `PresenceTransitionPolicy`, `IotSessionService`,
`RadarLiveService`, `SensorContextBuilder`, `RadarStudioController`,
`radar-scope.js`, `bin/exit-scan.php`, migración `0150`,
`PresenceTransitionPolicyTest`, `IotSessionServiceTest`, `radar-scope.test.js`,
BLOCK 103.


### F133 — Evidencia DP1/DP9 correlacionada por episodio (RF-415…RF-420)

- **RF-415 (episodio):** un `PRESENT` auténtico abre un episodio identificado por
  su marcador DP1, sesión e instante. Un marcador nuevo abre un episodio nuevo y
  descarta la DP9 usada por el anterior. Un `ABSENT` auténtico lo cierra.
- **RF-416 (correlación):** una DP9 positiva puede acreditar el `PRESENT` del
  mismo episodio aunque llegue en otra trama, siempre que sea del mismo
  dispositivo, sala y configuración, no anterior al episodio, esté dentro de
  `RADAR_EPISODE_EVIDENCE_WINDOW_SECONDS`/`..._MAX_AGE_SECONDS` y no haya sido
  usada ya para ese episodio. Se prohíbe mezclar dispositivos, configuraciones o
  episodios distintos.
- **RF-417 (configuración original):** cuando una trama combinada reutiliza un
  marcador DP9, prevalece la fila persistida con su configuración original. Una
  distancia de otro perfil no acredita ni convierte la presencia.
- **RF-418 (límite operativo):** se mantiene F130: comparación en centímetros,
  igual al máximo admite, un centímetro por encima no acredita presencia y una
  DP9 del episodio fuera de alcance produce ausencia efectiva. `ABSENT` auténtico
  nunca se bloquea por falta de distancia.
- **RF-419 (pendientes):** una transición pendiente solo se aplica si el último
  DP1 sigue siendo del mismo signo y configuración y, para una entrada, existe
  una DP9 positiva del episodio. El vencimiento usa milisegundos y la frescura
  no puede retroceder. Sin evidencia válida se invalida y se audita el motivo.
- **RF-420 (veracidad y latencia percibida):** el panel muestra de inmediato
  «EL RADAR DETECTA · comprobando alcance» cuando hay DP1 fresco pero la DP9 aún
  no acredita el episodio, sin presentarlo como ocupación confirmada. Los
  defaults de entrada y ausencia para salas con override pasan a 0,5 s y 2 s,
  configurables. Sin Tuya, sin polling y sin cambios en almacén/TIMBRADO.

**Trazabilidad:** `RadarEvidenceCorrelation`, `IotSessionService`,
`RadarDistanceReportRepository`, `IotSession`, migración `0151`,
`RadarLiveService`, `radar-scope.js`, `exit-scan.php`, `RadarEvidenceCorrelationTest`,
`PresenceTransitionPolicyTest`, `IotSessionServiceTest`, `radar-scope.test.js`,
BLOCK 104.

#### F133.1 — Respaldo acotado por DP1 sin distancia (RF-421)

- **RF-421:** cuando un radar configurado informa `PRESENT` de forma continua
  pero no publica una DP9 positiva (valor 0 o ausente), una sala **normal con
  política radar explícita** puede acreditar presencia por DP1 si:
  - el alcance máximo configurado es **≤ 3 m** (`RADAR_DP1_ONLY_MAX_RANGE_M`);
  - el mismo episodio DP1 se mantiene al menos `RADAR_DP1_ONLY_GRACE_SECONDS`
    (def. 2 s);
  - no existe una DP9 del episodio fuera de alcance (esa tiene prioridad y
    convierte a ausencia efectiva).
  Almacén y TIMBRADO quedan excluidos; conservan su corroboración específica.
  El resultado se audita con `evidence_source=dp1_only` y el panel indica
  «Presencia confirmada por DP1 · distancia no disponible». Sin Tuya ni polling.

### F136 — Presencia radar única para todos los paneles (RF-422…RF-426)

- **RF-422 (reset limpio):** el reset de ciclo (QR nuevo, reset de sala) limpiará
  también `presence_pending_*`, `presence_outcome_json` y `presence_episode_*`
  de `iot_sessions`. El primer `PRESENT` del ciclo nuevo no podrá reutilizar la
  DP9 del ciclo anterior ni caer en `marker_already_used`.
- **RF-423 (vista única):** `/dashboard` y Radar Studio consumirán la misma vista
  de presencia: `raw` DP1 + frescura radar (30 s), `presence_outcome`
  autoritativo de la sesión, `pending`, `episode` y `range_gate`. `/live`, el
  SSE y `/radar/*` expondrán los mismos campos de forma aditiva.
- **RF-424 (detección inmediata):** en salas con `rooms.presence_mode_override`
  explícito, el dashboard mostrará un indicador de detección (`DETECTA`,
  `DETECTA · COMPROBANDO`, `NO DETECTA`, `SIN DATOS`) al mismo ritmo que
  `/sensores`, sin esperar a que la política aplique la presencia.
- **RF-425 (ocupación por política):** la ocupación y el monigote seguirán el
  resultado aplicado (`presence_state`/`presence_outcome`). La detección cruda
  nunca se presentará como ocupación confirmada.
- **RF-426 (sin regresión hotelera):** fuera de salas con override explícito se
  conserva el flujo F48 y sus umbrales. Sin Tuya, sin polling nuevo y sin
  migración destructiva.

### F137 — Apagado de luz en salas con política radar (RF-427…RF-432)

**Motivo**: una sala `STANDARD` con política radar explícita (p. ej. PROTO2 con
`presence_mode_override='radar_door'`) no tiene estancia hotelera cuando se
entra con ficha/llave. La luz se enciende por apertura o credencial (F124), pero
ninguna ruta la apagaba: `ExitActionService` exige estancia y la automatización
del almacén solo aplica a `ALMACEN_BEBIDAS`.

- **RF-427 (ámbito):** la automatización aplica a salas con
  `rooms.presence_mode_override` no vacío y tipo distinto de `ALMACEN_BEBIDAS` y
  `TIMBRADO`. No cambia el flujo hotelero con estancia ni el almacén.
- **RF-428 (disparo):** se programa el OFF cuando la sala queda vacía después de
  un ciclo de puerta completado (`last_open_at` y `last_close_at`, con
  `last_close_at >= last_open_at`) y:
  - una presencia `ABSENT` aplicada, o
  - un `PROXIMITY CLOSED` aplicado con la sesión en `ABSENT`.
- **RF-429 (cancelación):** un `PROXIMITY OPEN` o una presencia `PRESENT`
  aplicados cancelan el OFF pendiente. El retardo es configurable
  (`RADAR_ROOM_LIGHT_OFF_DELAY_SECONDS`, def. 1 s, 0–10 s) para no parpadear.
- **RF-430 (persistencia):** el plazo se guarda en `iot_sessions.light_off_at`
  (migración aditiva `0152`) dentro de la misma transacción que el estado de la
  sesión. `exit-scan` ejecuta el OFF si la sesión sigue `ABSENT` y limpia el
  plazo; si llegó presencia, solo lo cancela. Sin polling ni llamadas a Tuya.
- **RF-431 (seguridad y alcance):** la automatización es best-effort y
  configurable (`RADAR_ROOM_LIGHT_AUTOMATION`, def. true). Un fallo del switch
  no bloquea el pipeline de sensores. Almacén y TIMBRADO conservan su flujo.
- **RF-432 (verificación):** unit `RadarRoomLightPolicyTest` e
  `IotSessionServiceTest`, comprobación de migración/cableado en el runner
  (BLOCK 105) y prueba física en una sala radar estándar.

**Trazabilidad:** `RadarRoomLightPolicy`, `IotSessionService`, `IotSession`,
`IotSessionRepository`, `exit-scan.php`, migración `0152`,
`RadarRoomLightPolicyTest`, `IotSessionServiceTest`, BLOCK 105.

### F138 — Ocupación única STANDARD, DP1 y luz fiel (RF-433…RF-440)

- **RF-433 (motor único):** todas las `STANDARD` usan `StandardOccupancyPolicy`.
  No hay una rama “hotelera” separada. `ALMACEN_BEBIDAS` y `TIMBRADO` no cambian.
- **RF-434 (DP1 principal):** DP1 `PRESENT` es presencia plausible inmediata;
  no exige DP9. Un heartbeat con el mismo valor no reinicia episodios ni plazos.
- **RF-435 (DP9 auxiliar):** DP9 cero/ausente no crea ausencia; DP9 exterior se
  registra como `RANGE_CHALLENGED` y no vacía una sala ocupada.
- **RF-436 (puerta):** puerta abierta = `DOOR_OPEN` y monigote en el umbral.
  Cierre con presencia = `OCCUPIED`; cierre sin presencia = `ENTRY_VERIFY`.
- **RF-437 (ausencia segura):** ausencia sin ciclo de salida = incertidumbre y
  luz protegida. Vacío solo con DP1 ABSENT auténtico, continuidad, ciclo y
  guarda (`STANDARD_VACANCY_GUARD_SECONDS`, def. 10 s).
- **RF-438 (luz):** `light_desired` persistido; OFF solo desde
  `VACANT_CONFIRMED`; un fallo no borra la intención y se reintenta con límite.
  `confirmed_off` exige telemetría posterior a la orden; un PUBACK es
  `published_off_unconfirmed`. La bombilla usa `switch_state` y, si falta o está
  obsoleta, `last_command` con `?`.
- **RF-439 (UI observadora):** `/live` y SSE exponen `occupancy` y `light`; el
  monigote usa el estado del servidor. El GET de `/radar/wizard` no escribe; la
  evaluación va por POST. Se corrige el signo de `server_skew`.
- **RF-440 (verificación):** migraciones `0153`–`0155`,
  `StandardOccupancyPolicyTest`, `StandardOccupancyEngineTest`,
  `croquis-logic.test.js` y BLOCK 106 del runner.

### F139.1 — Radar autoritativo y ocupación autónoma (RF-449…RF-462)

Corrección integral de F139. El módulo del radar existe, pero todavía no gobierna
la ocupación, la salud está dividida y varios estados temporales no se resuelven
solos. F139.1 fija una autoridad única y cierra esos huecos **solo** para la sala
201 (`DEVELOPMENTROOM`) hasta nueva aprobación.

- **RF-449 (autoridad única).** Para una sala F139.1, toda decisión de señal y
  salud procede del mismo snapshot versionado de `RadarStateStore`. Ningún
  consumidor recalcula presencia o frescura desde `presence_events`,
  `iot_sessions.last_presence_event_at` ni `devices.last_seen_at`.
- **RF-450 (DP9 no crea ausencia).** Una DP9 exterior, cero, antigua o de otro
  perfil nunca convierte un DP1 `PRESENT` en `ABSENT`. Solo puede restar
  refuerzo de zona (`zone=outside`, motivo `distance_outside`).
- **RF-451 (orden, idempotencia y concurrencia).** El store aplica cada trama
  como actualización leer-modificar-escribir bajo un lock estable por
  dispositivo, rechaza frames anteriores al último evento y no pierde
  actualizaciones concurrentes.
- **RF-452 (continuidad entre perfiles).** Un cambio de `config_key` invalida
  las distancias y zonas del perfil anterior, pero conserva el episodio DP1
  abierto, la salud y el último frame recibido. Un cambio de alcance no puede
  mostrar `none` mientras DP1 siga activo.
- **RF-453 (salud unificada).** Motor, `exit-scan`, `/radar/live`,
  `/api/v1/rooms/{id}/live`, SSE y `health/deep` usan `last_received_at_ms` y
  `health` del store. La frescura por BD deja de ser autoridad en F139.1.
- **RF-454 (escrituras acotadas).** Una república cacheada refresca la salud
  local sin insertar en `presence_events`, sin modificar `iot_sessions` y sin
  ejecutar `UPDATE devices.last_seen_at`.
- **RF-455 (acceso pendiente inmediato).** Una credencial aceptada (QR de
  huésped, llave, ficha o QR maestro) mueve atómicamente una sala F139.1 vacía
  a `ACCESS_PENDING`, sin esperar a la puerta ni al radar. No confirma entrada.
- **RF-456 (acceso pendiente autónomo).** `ACCESS_PENDING` expira por
  `exit-scan` al vencer su plazo aunque no llegue ningún evento posterior:
  `VACANT_CONFIRMED` con radar sano y sin apertura, `OCCUPANCY_UNCERTAIN` si la
  salud no es fiable.
- **RF-457 (cronología de puerta).** El `CLOSED` corriente usa su propio
  `event_at_ms` como cierre del ciclo. Los deadlines de entrada, salida y
  revisión se calculan desde ese instante, nunca desde el cierre anterior.
- **RF-458 (salida posterior a M).** Alcanzar M deja `OCCUPIED` con
  `exit_phase=unconfirmed` y luz encendida; no vacía. Si después llega ausencia
  válida, la sala vuelve a `EXIT_VERIFY/quiet` y puede confirmar el vacío al
  vencer Q. Nunca queda atrapada en `OCCUPANCY_UNCERTAIN`.
- **RF-459 (puerta abierta prolongada).** Al abrir se programa una revisión en
  `open_at + STANDARD_V2_DOOR_OPEN_SUSPECT_SECONDS`. Al vencer sin cierre, la
  sala pasa a `OCCUPANCY_UNCERTAIN` con la luz protegida, sin inventar un
  `CLOSED` ni requerir otro evento.
- **RF-460 (contrato coherente).** `/live`, el evento SSE `state` y
  `/radar/live` exponen el mismo bloque `radar` para la misma revisión:
  `source`, `revision`, `level`, `health`, `stale`, `zone`, edad y assessment.
  `stale` es exactamente `health !== "ok"`.
- **RF-461 (calidad y compatibilidad).** Cero warnings PHP en los tests (se
  convierten en excepciones). V1 y las salas fuera de F139.1 conservan su
  semántica; `ALMACEN_BEBIDAS` y `TIMBRADO` no cambian.
- **RF-462 (despliegue acotado, sin Tuya).** La autoridad F139.1 se activa con
  `F139_RADAR_AUTHORITY_ROOMS` (inicialmente `201`) y modos `off|shadow|enforce`.
  La fuente es exclusivamente Zigbee2MQTT local: sin Tuya, sin REST cloud y sin
  polling del dispositivo.

**Criterios de aceptación.** `RadarStateConcurrencyTest`,
`RadarOccupancySignalTest`, `RadarAuthorityWiringTest`,
`RadarLiveConsistencyTest`, `AccessContextServiceTest`, ampliaciones de
`RadarModuleTest`/`StandardOccupancyV2Test`, replay con cadena real, BLOCK 107
ampliado y regresión completa con 0 fallos. Prueba física en oficina antes de
ampliar a más salas.

## F140 — Retroalimentación del buffer de detección en Radar Studio

**RF-463 (tira del buffer).** Radar Studio muestra los últimos
`RADAR_WINDOW_SECONDS` (5 s por defecto) del buffer real del algoritmo:
verde mientras el radar estaba en `PRESENT`, rojo cuando estaba en `ABSENT` y
gris cuando no hay datos (antes de la primera evidencia o tras superar
`RADAR_FRAME_STALE_SECONDS`). La tira se desliza en el cliente con su propio
reloj corregido por `server_ts`; no requiere peticiones nuevas.

**RF-464 (% de presencia).** Se muestra el porcentaje de tiempo de la ventana
en que el radar detectó presencia, calculado con la misma fracción que usa
`RadarPresenceAssessor` (`presenceFraction`). La barra marca los umbrales de
`RADAR_PROBABLE_FRACTION`, `RADAR_STRONG_FRACTION` y el 5 % del ciclo de
puerta. El valor no puede contradecir la decisión del motor: los umbrales se
leen de `RadarConfig` en el servidor y viajan en el contrato.

**RF-465 (nivel y motivos).** Junto al porcentaje se muestra el nivel
(`confirmed`, `probable`, `weak`, `none`, `unknown`) y los motivos del
assessor traducidos a texto legible. Los motivos son los mismos códigos que
produce el dominio; el cliente solo los presenta.

**RF-466 (ecos fuera del alcance).** Si el buffer tiene una DP9 positiva de la
configuración vigente, con antigüedad menor o igual a
`RADAR_DISTANCE_MAX_AGE_SECONDS`, cuya zona es `border` u `outside`, Radar
Studio muestra la distancia, cuántos metros excede el alcance y su antigüedad,
y dibuja un anillo discontinuo en el croquis. Un eco fuera de alcance es
diagnóstico: no crea presencia ni ausencia.

**RF-467 (coherencia y solo lectura).** El bloque `buffer` es aditivo, se
calcula desde `RadarStateStore`/`RadarEvidenceBuffer` sin escribir BD, estado
ni MQTT, y sus segmentos viajan en marcas de tiempo absolutas. La parte
dependiente del reloj (`buffer.now`, la edad del eco) queda fuera del
fingerprint SSE para no emitir un evento cada 500 ms. Las DP9 de `0.000` son
latidos y nunca se muestran (F110).

**RF-468 (despliegue acotado, sin Tuya).** Sin migración, sin endpoint nuevo
y sin polling adicional. La vista es solo lectura del estado local Zigbee:
cero llamadas a Tuya. Un estado ausente o ilegible oculta la tarjeta sin
romper el resto de Radar Studio.

**Criterios de aceptación.** `RadarEvidenceBufferTimelineTest`,
`RadarBufferViewTest`, ampliaciones de `radar-scope.test.js`, BLOCK 108 y la
regresión completa con 0 fallos. Validación visual en `/sensores`: la tira se
pone verde al detectar y roja al salir, el porcentaje baja al deslizarse la
ventana y el aviso aparece al situarse más allá del alcance.

## F142 — Varios modelos de radar con un único algoritmo (RF-469…RF-480)

**Motivo.** En el sistema conviven tres radares de presencia con
peculiaridades distintas: el ZY-M100-S_2 de producción (PROTO2), el ZY-M100-S_2
del banco de desarrollo y el WZ-M100 (Wenzhi) recién instalado. El ZY publica
`radar_sensitivity` y sus marcadores llegan por un conversor externo; el WZ
publica `sensitivity`, usa otros datapoints para retardo y fading y no tiene
conversor. Hasta ahora el código asumía un único modelo.

**RF-469 (algoritmo único).** El algoritmo de detección (buffer, transiciones,
ocupación, luz, calibración) es el mismo para todos los modelos. Solo cambian
los adaptadores de entrada/salida y los parámetros del hardware.

**RF-470 (catálogo de modelos).** Los modelos se declaran en
`api/config/radar-models.json`: identidad Zigbee, traducción de nombres,
límites y rejilla, base sin calibrar, ajustes propios, fiabilidad de la
distancia, cadencia y peculiaridades. Añadir un modelo es añadir datos, no
código.

**RF-471 (identificación automática en la primera conexión).** Al recibir la
primera trama de un radar, el sistema identifica el modelo por fabricante y
`model_id` del `bridge/devices` de Zigbee2MQTT. Si la identidad señala un único
modelo, el perfil queda `identified`. Si varias variantes comparten identidad,
se trabaja con la más conservadora (la que menos confía en la distancia) y el
perfil queda `provisional`. Si el modelo no está en el catálogo, se usa el
perfil `generic-dp1` (solo DP1) y el perfil queda `unsupported`.

**RF-472 (sin bloqueo).** La identificación nunca bloquea la ingesta: si falla,
el dispositivo sigue con su perfil anterior o con el por defecto.

**RF-473 (caracterización).** Un perfil `provisional` se afina con evidencia
real: cuando hay al menos 20 episodios DP1, la fracción de episodios con DP9
positiva decide entre las variantes (fiable ≥ 80 %, ninguna ≤ 5 %, dispersa en
medio). Queda `identified` y `resolved_by=characterization`.

**RF-474 (reconciliación).** Si la identidad publicada cambia (reemparejado,
firmware distinto), el perfil se vuelve a resolver. Un perfil forzado por el
operador (`explicit`) no se sobrescribe.

**RF-475 (entrada).** El mapper traduce los nombres del fabricante al
vocabulario del sistema con el perfil del dispositivo. Los ajustes propios del
modelo (`interval_time`) se guardan aparte y no entran en la huella de
configuración.

**RF-476 (salida).** La calibración valida y ajusta los valores a la rejilla
del modelo y publica los nombres del fabricante. La lista de claves publicables
sale del catálogo, no de una constante.

**RF-477 (compatibilidad ZY).** El ZY-M100-S_2 conserva exactamente sus
límites, su rejilla, su base, su conversor y su comportamiento. Los tests
existentes deben pasar sin modificarse.

**RF-478 (contrato aditivo).** `/radar/status`, `/radar/live` y el wizard
exponen `profile` (id, etiqueta, rasgos) y `dp_caps` con los límites del
modelo. Los sliders del panel se ajustan con esos límites.

**RF-479 (rasgos, no modelos).** El dominio no conoce nombres de modelo,
fabricante ni datapoints. Consume `RadarTraits` (fiabilidad de la distancia,
tolerancia, cadencia, respaldo DP1, peculiaridades).

**RF-480 (conversores comunes).** Cada modelo tiene su conversor externo, pero
los dos producen marcadores `p1`/`v1` idénticos. Un test de paridad lo exige.

**Criterios de aceptación.** `RadarModelCatalogTest`,
`RadarModelMapperTest`, `RadarModelAgnosticDomainTest`,
`radar-converters-parity.test.js`, ampliaciones de la calibración, BLOCK de
regresión y regresión completa con 0 fallos. Prueba en la oficina con el
WZ-M100.

## F142.1 — Huella canónica y consistencia DP1/DP9 (RF-501…RF-510)

**Motivo.** Radar Studio mostraba el radar como presente mientras las DP9
superaban el alcance configurado, y el buffer ocultaba esos ecos. La causa
inmediata era que convivían dos huellas de configuración incompatibles: SHA-1
de 32 caracteres en `RadarProfile` y SHA-256 de 64 en `RadarDistanceReport`.
El buffer comparaba ambas, así que toda muestra DP9 se descartaba como "otra
configuración". Además, el intérprete procesaba la distancia antes del cambio
de configuración, de modo que la primera DP9 de un perfil nuevo se perdía.

**RF-501 (huella única).** Toda configuración de radar usa una única huella:
SHA-256 hexadecimal de 64 caracteres sobre los cinco campos canónicos
(`maximum_range`, `minimum_range`, `radar_sensitivity`, `fading_time`,
`detection_delay`), normalizados a tres decimales y en orden fijo. La calcula
`RadarConfigurationFingerprint`; ningún otro módulo implementa su propio hash.

**RF-502 (esquemas).** Una clave de 64 caracteres hexadecimales es
`sha256-v1`; una de 32 es `legacy_sha1`; el resto, `unknown`. Solo una clave
canónica puede filtrar evidencia o gobernar una decisión.

**RF-503 (migración sin pérdida).** Un snapshot con clave legada conserva
presencia DP1, salud, revisión, marcadores e intervalos; archiva la clave en
`diagnostics.legacy_config_key`, marca
`config_key_migration=awaiting_fresh_settings` e invalida únicamente las
distancias. La primera trama con ajustes adopta la huella canónica y deja
`migrated_on_fresh_frame`. La lectura pura no reescribe el snapshot.

**RF-504 (orden de la trama).** El evento de configuración se aplica antes que
los de DP1/DP9 de la misma trama. Cambiar de perfil invalida solo distancias; la
primera medición de la configuración nueva no se pierde.

**RF-505 (contradicción sostenida).** Una contradicción exige: salud `ok`, DP1
en `PRESENT`, DP9 positivas de la misma configuración canónica, al menos
`min_samples` muestras repartidas en `min_span_s`, y una fracción exterior
`>= outside_fraction` sobre `maximum_range + tolerance`. Una lectura interior
dentro de `inside_grace_s` desmiente la contradicción.

**RF-506 (degradación segura).** Una contradicción aplicada produce `UNKNOWN`,
nunca `ABSENT`: no crea ocupación en una sala vacía, no confirma salida ni
autoriza apagar la luz en una sala ocupada.

**RF-507 (rasgos, no modelos).** Los umbrales viven en
`RadarTraits.distance_consistency` y en el catálogo. El dominio no contiene
nombres de modelo, fabricante ni datapoints.

**RF-508 (activación gradual).** `off` desactiva; `shadow` evalúa y publica el
diagnóstico sin cambiar la señal; `enforce` gobierna solo en salas de la
allowlist y con la autoridad F139.1 en `enforce`. Un `enforce` sin allowlist
degrada a `shadow`.

**RF-509 (observabilidad).** `/radar/live`, el SSE, `buffer.consistency`,
`health/deep` y Radar Studio muestran estado, modo solicitado y efectivo,
muestras interiores/exteriores, fracción, ventana y señal efectiva. La UI
explica la diferencia entre observar y aplicar.

**RF-510 (compatibilidad).** ZY-M100 y `generic-dp1` declaran la política
deshabilitada y conservan su comportamiento exacto. Sin migración de BD, sin
polling y sin integraciones externas.

**Criterios de aceptación.** `RadarConfigurationFingerprintTest`,
`RadarStateMigrationTest`, `RadarDistanceConsistencyPolicyTest`,
`RadarDistanceConsistencyControlTest`, `RadarDistanceConsistencyContractTest`,
ampliaciones de `RadarOccupancySignalTest` y `radar-scope.test.js`, bloque
F142.1 del runner y regresión completa con 0 fallos. Batería física con el
radar de la sala 201 y smoke de PROTO2.

## F143 — Ocupaciones físicas por habitación (RF-481…RF-500)

**Objetivo.** Mostrar en `/panel` las ocupaciones físicas de cada habitación,
entendidas como episodios continuos desde que una sala vacía pasa a ocupada
hasta que vuelve a quedar completamente vacía.

- RF-481. Una ocupación es un episodio físico; una estancia contractual puede
  contener varias ocupaciones.
- RF-482. Una ocupación puede tener varios participantes: huésped, uno o varios
  trabajadores, llaves de rol, QR maestro o actores no identificados.
- RF-483. Una ocupación puede contener varias entradas y salidas conocidas y
  varios movimientos intermedios.
- RF-484. Una apertura intermedia sin evidencia direccional se registra como
  `DOOR_MOVEMENT/UNKNOWN`; nunca se inventa entrada o salida.
- RF-485. Una credencial aceptada (QR de estancia, QR de llave, ficha NFC o QR
  maestro) inicia ocupación aunque no se confirme presencia.
- RF-486. Si la ventana de entrada vence sin presencia, la ocupación termina
  como `ENTRY_NOT_CONFIRMED` conservando eventos y vídeos.
- RF-487. La ocupación solo termina como `COMPLETED` con vacío confirmado por
  el motor. Un reset la cierra como `MANUALLY_CLOSED`.
- RF-488. Tras un cierre, una nueva entrada crea otra ocupación, aunque use el
  mismo QR o pertenezca a la misma estancia.
- RF-489. La UI ofrece abiertas primero y las cerradas del día; filtros de 7
  días, 30 días e intervalo personalizado.
- RF-490. Cada ocupación se expande inline y muestra su cronología y todos sus
  vídeos.
- RF-491. La correlación ocupación ↔ evento ↔ vídeo es explícita y persistida.
- RF-492. El histórico anterior a F143 se muestra como “eventos sin agrupar”;
  no se reconstruye inventando correlaciones.
- RF-493. Como máximo existe una ocupación activa por sala, garantizado en BD.
- RF-494. Los reintentos y eventos duplicados no crean ocupaciones ni eventos
  duplicados.
- RF-495. Un fallo del registro de ocupaciones no bloquea credenciales,
  cerraduras, sensores ni grabación.
- RF-496. Se incluyen QR maestro, llaves de rol y episodios solo por sensores.
- RF-497. El listado y el detalle requieren `rooms:read`; los vídeos conservan
  `audit:read`.
- RF-498. No se introduce Tuya ni polling nuevo.
- RF-499. La migración es aditiva y conserva los eventos F141 históricos.
- RF-500. La regresión completa debe terminar con 0 fallos de código.

**Criterios de aceptación.** Units `RoomOccupationStatusTest`,
`OccupationParticipantResolverTest`, `RoomOccupationContractTest`, BLOCK 110 y
smoke funcional con credencial, participantes, movimiento, vacío y reentrada.

## F143.1 — Ocupaciones en emergente a pantalla completa (RF-511)

- RF-511. La subsección de ocupaciones se abre en una **emergente a pantalla
  completa**, no en la capa lateral, para que la tabla y los reproductores usen
  todo el ancho disponible sin scroll horizontal incómodo.
- RF-511.1. La emergente conserva la página de Habitaciones detrás, se cierra
  con el botón ✕ o `Esc`, bloquea el scroll del fondo y mantiene el deep link
  `#ro?room=X&occ=1`.
- RF-511.2. En móvil la tabla se presenta como tarjetas apiladas con etiquetas
  de columna.
- RF-511.3. Sin cambios de contrato, datos ni backend.

## F143.2 — Aislamiento de la regresión frente a ocupaciones (RF-517)

- RF-517. Ningún bloque de pruebas puede abrir una ocupación física ni grabar
  vídeo sobre una habitación real.
- RF-517.1. Los bloques que validan credenciales (F38, F96, F113, F123, F131 y
  F99) usan un pack, una sala y un RPI **sintéticos** creados por el propio
  bloque.
- RF-517.2. Al terminar, el bloque purga la sala sintética con todas sus
  dependencias (ocupaciones, participantes, eventos, accesos, sesiones de
  trabajador, eventos de cámara y clips) y falla si queda algún resto.
- RF-517.3. Sin cambios de contrato, migraciones ni comportamiento de negocio.
