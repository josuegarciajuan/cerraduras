# Tasks — Cerraduras Hotel

## F142.4 — Veredicto único de zona calibrada

| Tarea | Contenido | Estado |
|---|---|---|
| TSK-142.4.1 | Documentar invariante visual y mediana fresca autoritativa | Completada |
| TSK-142.4.2 | Unificar decisión backend con 3 DP9 frescas y gracia interior | Completada |
| TSK-142.4.3 | Impedir `TE DETECTA` con distancia visible exterior o zona `border` | Completada |
| TSK-142.4.4 | Añadir tests de exterior rápido, interior reciente, caducidad y banner | Completada |
| TSK-142.4.5 | Ejecutar regresión, desplegar y verificar sala 201 | Pendiente |

> **F92 — Última revisión**: 2026-10-27 · **Estado**: en ejecución.
> **F91 — Última revisión**: 2026-10-27 · **Estado**: TSK-91.00 completada; resto pendiente.
> **F90 — Última revisión**: 2026-10-26 · **Estado**: banco de oficina y tres dispositivos
> emparejados; caracterización funcional, integración y host definitivo pendientes.

---

# Fase 141: Cámaras del hotel

**Trazabilidad**: RF-469..RF-477 · `design.md` (F141) · `contracts.md` (F141)

| Tarea | Contenido | Verificación |
|-------|-----------|--------------|
| F141-01 | Migración `0158` (5 tablas) | BLOCK 109 |
| F141-02 | `CameraConnectionUrl` + `CameraConnectionCipher` | unit |
| F141-03 | Repositorio, asignación y servicio de eventos | unit + BLOCK 109 |
| F141-04 | Hooks de entrada (QR, llaves, NFC, maestro) | unit contrato |
| F141-05 | Hooks de salida (`EXIT_VERIFY`, sensores y `exit-scan`) | unit transición |
| F141-06 | Worker de grabación (coalescencia, audio, recuperación) | BLOCK 109 |
| F141-07 | Controladores y rutas (`rooms:*`, `audit:read`) | BLOCK 109 |
| F141-08 | Panel: inventario, tarjeta de habitación, reproductor | BLOCK 109 |
| F141-09 | systemd, arranque/parada y salud | BLOCK 109 |
| F141-10 | Provisionado de 2 cámaras en PROTO2 sin secretos | manual |
| F141-11 | Regresión completa | `bash bin/run-tests.sh` |

**Estado**: implementado en código; prueba física de grabación pendiente.

---

# Fase 131: Fichas EM con número decimal impreso

## TSK-131.00: Especificación

**Trazabilidad**: RF-401..RF-405

- [x] Documentar requisitos, diseño, contratos y tareas.
- [x] Confirmar el formato canónico decimal de 10 dígitos.

## TSK-131.01: Conversión pura

**Trazabilidad**: RF-402, RF-403

- [x] Extender `CredentialFormat` con canónico decimal, candidatos
  hexadecimales y validación de rango de 32 bits.
- [x] Mantener la normalización legada para textos no EM.

**Verificación**: `php tests/Unit/CredentialFormatTest.php`.

## TSK-131.02: Alta y validación

**Trazabilidad**: RF-401, RF-402, RF-403

- [x] Ajustar `NfcCardService::create()` para usar el código canónico.
- [x] Ajustar `AccessKeyService::validateFicha()` con fallback al hash legado.
- [x] Comprobar duplicados entre representaciones equivalentes.
- [x] Mantener sin cambios la ficha `EM-00EFA5BB`.

**Verificación**: unit y BLOCK 69.

## TSK-131.03: Panel

**Trazabilidad**: RF-401.2

- [x] Un único campo «Número impreso de la ficha» con 10 dígitos.
- [x] Enviar el mismo valor como `number` y `code`.
- [x] Mantener la edición sin cambiar el código.

**Verificación**: `node --check` o revisión del HTML.

## TSK-131.04: Pruebas y regresión

**Trazabilidad**: RF-405

- [x] Ampliar `CredentialFormatTest`.
- [x] Añadir casos al `BLOCK 69` del runner.
- [x] Ejecutar la regresión completa (1458 passed, 0 failed, 14 skipped).

**Verificación**: 0 fallos y limpieza de datos de prueba.

---

# Fase 122: Retirada completa de Tuya

## TSK-122.00: Especificación

**Trazabilidad**: RF-331..RF-337

- [x] Documentar requisitos, diseño, contratos y tareas.

## TSK-122.01: Baja lógica

**Trazabilidad**: RF-333

- [x] Migración `0147_retire_tuya_devices.sql`.
- [x] `Device::isRetired()` + `isTuyaTransport()`.

## TSK-122.02: Ingesta

**Trazabilidad**: RF-332

- [x] Eliminar webhook, ingress Tuya y consumer Pulsar.
- [x] Eliminar scripts `bin/tuya-*`.

## TSK-122.03: Actuadores

**Trazabilidad**: RF-331

- [x] Eliminar `TuyaSwitchGateway` y `TuyaLockGateway`.
- [x] Fallback fail-closed `UnsupportedSwitchGateway`.

## TSK-122.04: API y UI

**Trazabilidad**: RF-334, RF-336

- [x] Retirar helpers y rutas de nube.
- [x] Retirar etiquetas/cuotas/botones Tuya.

## TSK-122.05: Verificación

**Trazabilidad**: RF-337

- [x] Unit de retirada y `BLOCK 90`.
- [ ] Regresión completa en el cierre de la fase.

---

# Fase 99: Reactivar llaves desactivadas

## TSK-99.00: Especificación

**Trazabilidad**: RF-186..RF-189

- [x] Documentar requisitos, diseño, contrato y tareas de la reactivación.
- [x] Definir que la credencial existente se conserva.

**Verificación**: coherencia entre los cuatro documentos SDD.

## TSK-99.01: Política y persistencia

**Trazabilidad**: RF-187, RF-188

- [x] Crear `AccessKeyReactivationPolicy` (regla pura).
- [x] Añadir `AccessKeyRepository::reactivate()` con transición atómica.
- [x] Añadir `AccessKeyService::reactivate()` con validaciones y reasignación
  de ficha dentro de la transacción.
- [x] Unit `AccessKeyReactivationTest.php` (10 casos).

**Verificación**: `php tests/Unit/AccessKeyReactivationTest.php` → 10/10.

## TSK-99.02: API

**Trazabilidad**: RF-188

- [x] `AccessKeyController::reactivate()`.
- [x] Ruta `POST /api/v1/keys/{id}/reactivate` con `keys:write`.
- [x] Errores 404/422/409 según contrato.

**Verificación**: `php -l` y pruebas HTTP del runner.

## TSK-99.03: Panel `/llaves`

**Trazabilidad**: RF-186

- [x] Botón «Reactivar» en tarjeta y detalle de llaves desactivadas no caducadas.
- [x] Confirmación, recarga y aviso de resultado.
- [x] Errores accesibles sin perder los filtros.

**Verificación**: `node --check` y revisión manual del flujo.

## TSK-99.04: Pruebas y regresión

**Trazabilidad**: RF-189

- [x] BLOCK 71 del runner (QR conservado, doble reactivación, caducidad,
  titular de baja y ficha NFC).
- [ ] Ejecutar `bash api/bin/run-tests.sh` completo en un entorno seguro.

**Verificación**: 0 fallos y limpieza de datos de prueba.

---

# Fase 92: Estado de conectividad por transporte

## TSK-92.00: Especificación de la liveness por transporte

**Trazabilidad**: RF-152..RF-157

- [x] Actualizar `requirements.md`, `design.md`, `contracts.md` y `tasks.md` con la decisión.
- [x] Documentar la semántica de `tuya_cloud`, `state` y `online_probed_at`.
- [x] Documentar el límite de availability en dispositivos de batería.

**Verificación**: revisión de los cuatro documentos y coherencia entre ellos.

## TSK-92.01: Política pura de liveness

**Trazabilidad**: RF-152, RF-153, RF-154

- [x] Crear `api/src/Domain/Devices/DeviceLivenessService.php` con categorías
  `camera|zigbee|tuya|local|other` y resolución por transporte.
- [x] Mantener compatibilidad legacy para `transport=NULL`.
- [x] Exponer `source` y `reason` para el panel.
- [x] Unit `DeviceLivenessServiceTest.php`.

**Verificación**: unit sin red; casos Zigbee operational/degraded, cámara, Tuya y legacy.

## TSK-92.02: Sonda de cámara

**Trazabilidad**: RF-154

- [x] Crear `api/src/Domain/Devices/CameraReachabilityProbe.php`.
- [x] Parseo RTSP sin credenciales y sonda ffprobe/TCP con timeout.
- [x] Persistir `online_state`/`online_probed_at` solo bajo demanda.
- [x] Unit de parseo y fallback sin red.

**Verificación**: unit; sonda manual con las cámaras de la sala 14.

## TSK-92.03: Endpoints y rutas laterales

**Trazabilidad**: RF-152, RF-155

- [x] `device-status` usa la política nueva y añade `liveness_source`/`liveness_reason`.
- [x] `ping-all-devices` añade `verify_cameras` y ramas Zigbee/CAMERA.
- [x] `probeTuyaOnlineOnce` y `tuya-quota` respetan el transporte.
- [x] Reset/apply-pack y `resolvePresenceDeviceForRoom` excluyen Zigbee.
- [x] `tuya_cloud` se calcula por categoría.

**Verificación**: HTTP contra sala 14; sin llamadas Tuya para Zigbee.

## TSK-92.04: Availability Zigbee

**Trazabilidad**: RF-153.3, RF-153.4

- [x] Añadir `device_external_id` al diagnóstico de availability.
- [x] Persistir availability en `online_state`/`online_probed_at`.
- [x] No tocar el pipeline de presencia ni crear eventos de dominio.
- [x] Tests de mapper/processor.

**Verificación**: unit del mapper y del processor; sin broker real.

## TSK-92.05: Panel `/dashboard`

**Trazabilidad**: RF-156

- [x] `devIsTuyaCloud` basado en `d.tuya_cloud`/transporte.
- [x] Etiquetas Zigbee/Cámara y motivos de `unknown`.
- [x] `verify_cameras` en autoPing y botón «Comprobar».
- [x] Título del botón sin referencia exclusiva a Tuya.

**Verificación**: revisión estática y manual en navegador.

## TSK-92.06: Pruebas y regresión

**Trazabilidad**: RF-157

- [x] Actualizar BLOCK 30 para no asumir Tuya por `kind`.
- [x] Añadir BLOCK F92 con sala 14 y guardias de cuota.
- [x] Ejecutar `bash api/bin/run-tests.sh`.
- [x] Verificación manual del pack `Pack Zigbee` en verde.

**Verificación**: 0 failures y captura/JSON de sala 14.

## Estado de ejecución (F92)

- [x] TSK-92.00 especificación
- [x] TSK-92.01 política
- [x] TSK-92.02 cámara
- [x] TSK-92.03 endpoints
- [x] TSK-92.04 availability
- [x] TSK-92.05 panel
- [x] TSK-92.06 pruebas

**Verificación**: regresión 2026-10-27 → **701 passed, 0 failed, 12 skipped**. Sala 14:
**9/9 online** (`zigbee_push` ×3, `camera_probe` ×2, `esp32_heartbeat` ×4). Ping Zigbee con
`verify_tuya=true` no incrementó `run/tuya-quota.json`.

---

# Fase 91: Integración Zigbee aislada en `almacenZigbee`

## TSK-91.00: Especificación y diseño de la fase

**Trazabilidad**: RF-143..RF-151

- [x] Actualizar `requirements.md` con la provisión aislada, distinción de transporte en el panel,
  ingesta MQTT, buffer con ACK posterior a persistencia, luz operativa, algoritmo de presencia,
  panel del almacén, aceptación y endurecimiento.
- [x] Actualizar `design.md` con arquitectura, modelo de datos, spool, mapa v2, máquina de estados
  de presencia, modos y conservación del algoritmo de cámara.
- [x] Actualizar `contracts.md` con variables, mapa v2, registro de spool, evento canónico,
  decisión de presencia, campos aditivos, endpoint de luz y errores.
- [x] Actualizar `tasks.md` con el desglose por fases y criterios de verificación.
- [x] Mantener implementación, migraciones, provisioning y hardware fuera de esta tarea.

**Verificación**: revisión de los cuatro documentos y coherencia entre RF, diseño, contratos y
tareas. Sin cambios de código.

## TSK-91.01: Esquema de transporte y configuración de presencia

**Trazabilidad**: RF-143.1..RF-143.7, RF-144.4, RF-144.5, RF-148.4

- [x] Añadir migración aditiva `devices.transport` (`VARCHAR(16) NULL`) y su presentación
  `UNKNOWN`; sin backfill heurístico.
- [x] Añadir migración aditiva de columnas de presencia a `room_types` con los defaults del
  contrato y validación de rangos.
- [x] Actualizar `Device`, `DeviceRepository`, `DeviceService` y `RoomType` para leer/escribir los
  nuevos campos sin romper payloads existentes.
- [x] Tests unitarios de valores admitidos, defaults, rangos y ausencia de inferencia.

**Verificación**: `php -l`, tests unitarios y migración aplicada en base descartable.

## TSK-91.02: API de transporte y estado de provisión

**Trazabilidad**: RF-144.3..RF-144.7

- [x] Exponer `transport` e `integration_status` de forma aditiva en dispositivos, packs y detalle
  de sala.
- [x] Aceptar `transport` en alta y edición de dispositivos; default `UNKNOWN`.
- [x] Calcular `integration_status` sin sondeo: mapa, último evento, frescura y salud del spool.
- [x] Tests HTTP de compatibilidad: clientes antiguos siguen funcionando; campos nuevos correctos.

**Verificación**: tests unitarios/HTTP y regresión de contratos existentes.

## TSK-91.03: Flujo de alta en `/panel`

**Trazabilidad**: RF-144.1, RF-144.2, RF-144.6..RF-144.8

- [x] Añadir alta/edición de habitaciones con código, tipo, notas y pack.
- [x] Añadir acción “Asignar pack” usando `POST /api/v1/rooms/{id}/apply-pack/{pack_id}`.
- [x] Añadir insignia de transporte y estado de provisión en dispositivos y packs.
- [x] Exigir pack en el alta de dispositivo y evitar el estado “Sin pack” inválido.
- [x] Etiquetar `almacenZigbee` como piloto Zigbee y no confundirlo con el almacén actual.
- [x] Accesibilidad: diálogo semántico, foco, Escape, teclado y `aria-live`.

**Verificación**: prueba manual en `/panel` y tests de lógica de estados.

## TSK-91.04: Provisión idempotente de pack, sala y dispositivos

**Trazabilidad**: RF-143.1..RF-143.7

- [x] Crear `api/bin/provision-zigbee-almacen.php` con `--dry-run` y `--apply`.
- [x] Verificar `ALMACEN_BEBIDAS`; crear `PACK_ZIGBEE`, `almacenZigbee` y los tres dispositivos
  con IEEE, etiquetas y `transport=ZIGBEE2MQTT`.
- [x] Rechazar colisiones y no modificar otras salas; no habilitar MQTT ni servicios.
- [x] Test de idempotencia y de aislamiento del almacén existente.

**Verificación**: `--dry-run` sobre base descartable, `--apply`, segunda ejecución sin cambios,
consulta de topología.

## TSK-91.05: Ingreso MQTT con ACK posterior a persistencia

**Trazabilidad**: RF-145.1..RF-145.10, RF-146.1..RF-146.9

- [x] Crear `api/bin/zigbee-ingress/` con cliente MQTT 5, `customHandleAcks`, QoS y sesión persistente.
- [x] Persistir el sobre en spool con `fsync` y `rename` atómico antes de confirmar.
- [x] Aplicar backpressure y no confirmar si el spool falla o está lleno.
- [x] Estado operativo en `api/run/zigbee-ingress-status.json` sin secretos.
- [x] Tests: ACK después de persistir, fallo de disco sin ACK, reconexión, límites y credenciales
  fuera de `argv`.

**Verificación**: tests Node sin broker (spool temporal y handler inyectable); el arranque real requiere `npm install` en `api/bin/zigbee-ingress`.

## TSK-91.06: Consumidor de spool, mapa v2 y entrega al dominio

**Trazabilidad**: RF-145.2..RF-145.9, RF-146.3..RF-146.7

- [x] Implementar `api/bin/zigbee-spool-worker.php` con orden, reintento, cuarentena, métricas y
  replay manual auditado.
- [x] Implementar mapa v2: `contact`, `presence` y `state` con sensores `PROXIMITY`, `PRESENCE` y
  `SWITCH`; rechazar topics `*-oficina` en producción.
- [x] Marcar `bootstrap` sin transición; ignorar `availability` como ausencia.
- [x] Entregar puerta/presencia a `IotSessionService` y luz al manejador de switch.
- [x] Tests de mapping, inversión de contacto, duplicados, eventos parciales, bootstrap,
  cuarentena y replay sin doble efecto.

**Verificación**: tests unitarios/integración y dry-run con payloads reales del banco.

## TSK-91.07: Algoritmo de presencia por radar y conservación de cámara

**Trazabilidad**: RF-148.1..RF-148.12, RF-149.2..RF-149.4

- [x] Implementar `RadarPresenceDecision` con modos `camera_fusion`, `radar_door`,
  `radar_only_shadow`, `radar_only` y `mixed`.
- [x] Implementar máquina de estados, evidencia temporal, histéresis, frescura y ausencia.
- [x] Integrar solo `PRESENT_CONFIRMED` con el motor; candidatos y stale no producen efectos.
- [x] Conservar `PresenceEvidence`/cámara sin cambios y usarlos como referencia/rollback.
- [x] Tests de entrada, permanencia, salida, huecos, duplicados, 24 h simuladas, sala vacía,
  sensor stale y discrepancia shadow.

**Verificación**: tests unitarios deterministas y simulación temporal; sin hardware.

## TSK-91.08: Luz Zigbee operativa y control manual

**Trazabilidad**: RF-147.1..RF-147.8, RF-149.5

- [x] Implementar `ZigbeeSwitchGateway` y seleccionarlo por `transport=ZIGBEE2MQTT`.
- [x] Publicar `ON`/`OFF` QoS 1, sin `TOGGLE`, con auditoría y timeout acotado.
- [x] Confirmar por estado push; deduplicar 2–3 reportes; marcar `unconfirmed` sin bucle.
- [x] Añadir `POST /almacen-api/switch` con autorización, errores 404/409/503 y auditoría.
- [x] Tests: confirmación, timeout, duplicados, cambio manual y transporte no soportado.

**Verificación**: tests unitarios/HTTP; la prueba física con lámpara queda para la aceptación F91.12.

## TSK-91.09: Panel `/almacen` para `almacenZigbee`

**Trazabilidad**: RF-149.1..RF-149.7

- [x] Distinguir la sala piloto del almacén actual en el selector y la cabecera.
- [x] Mostrar presencia confirmada/candidata/stale, puerta, luz y frescura con texto y color.
- [x] Mostrar evidencia, motivo de descarte y salud del buffer.
- [x] Añadir control manual de luz con estado confirmado/pendiente/error.
- [x] Ocultar acciones de refresco Tuya para dispositivos Zigbee.
- [x] Mantener SSE y accesibilidad; sin polling web nuevo.

**Verificación**: tests de lógica de presentación, contrato estático y endpoint real; revisión visual en navegador pendiente.

## TSK-91.10: Endurecimiento del canal local

**Trazabilidad**: RF-151.1..RF-151.5

- [x] Restringir `POST /almacen-api/motion` a loopback, worker autenticado o proxy de confianza.
- [x] Revisar credenciales MQTT fuera de `argv`, logs, mapas y spool.
- [x] Añadir permisos restrictivos y exclusión de Git para spool y backups.
- [x] Replay de spool con confirmación y auditoría.
- [x] Tests de acceso no autorizado y de ausencia de secretos en logs.

**Verificación**: tests HTTP/estáticos, permisos y auditoría de replay; sin broker real.

## TSK-91.11: Pruebas, regresión y guardias

**Trazabilidad**: RF-150.1, RF-150.7

- [x] Añadir tests unitarios, HTTP y Node de todas las piezas nuevas.
- [x] Añadir bloque de runner con marcadores F91 y guardias F74/F78/F90.
- [x] Verificar que no hay poller, `setInterval` de sondeo, REST Tuya ni servicios eliminados.
- [x] Ejecutar `bash api/bin/run-tests.sh` con 0 fallos en entorno seguro.
- [x] Documentar resultados y limitaciones.

**Verificación**: regresión completa 2026-10-27 → 726 passed, 0 failed, 5 skipped; BLOCK 64 y guardias F74/F78/F90 en verde.

## TSK-91.12: Aceptación física — DIFERIDA

**Trazabilidad**: RF-150.2..RF-150.4

> **DIFERIDA**: no se ejecuta hasta instalar los dispositivos en la sala. El software
> queda preparado y el banco se probará antes con los equipos sobre la mesa.

- [ ] Renombrar los dispositivos a los nombres definitivos y actualizar el mapa.
- [ ] Puerta: 10 ciclos OPEN/CLOSED, orden, deduplicación y semántica.
- [ ] Presencia: entrada, permanencia, salida, sala vacía y ocupación continua ≥24 h.
- [ ] Luz: ciclos ON/OFF, confirmación, cambio manual y reinicio.
- [ ] Caídas de ingreso, broker, consumidor y BD; recuperación del spool.
- [ ] Comparar `radar_only_shadow` con la referencia y registrar falsos positivos, entradas
  perdidas y efectos falsos.
- [ ] Decidir con evidencia si se promueve `radar_only` o se mantiene `mixed`/`radar_door`.

**Verificación**: informe fechado con evidencia y actualización de los cuatro documentos.

## TSK-91.13: Activación software, despliegue físico y rollback

**Trazabilidad**: RF-149.1..RF-151.5, RF-150.5/RF-150.6

### Software (completado)

- [x] Añadir `ZIGBEE_SPOOL_ENABLED` y guardia de arranque del consumidor.
- [x] Unidades `cerraduras-zigbee-tunnel`, `cerraduras-zigbee-ingress` y
  `cerraduras-zigbee-spool`.
- [x] Arranque/parada condicional en `start-all.sh`/`stop-all.sh`.
- [x] Bloque aditivo `zigbee` en `health/deep`.
- [x] `zigbee-readiness.php` y `zigbee-install-deps.sh`.
- [x] Modo `mixed`: puerta cerrada → `radar_door`; puerta abierta → `radar_only`.
- [x] Documentación operativa `docs/ops-zigbee.md` y guardias en BLOCK 64.

### Instalación física (pendiente)

- [ ] Instalar y aceptar puerta Zigbee; conservar rollback.
- [ ] Instalar y aceptar presencia con el modo aprobado; conservar cámara como referencia.
- [ ] Instalar la luz con electricista autorizado y aceptación.
- [ ] Probar rollback por dispositivo sin borrar auditoría, spool ni topología.
- [ ] Informar cambios, verificación y siguiente fase al cerrar cada paso.

**Verificación**: software con regresión completa; aceptación física y rollback pendientes de la
instalación en la sala.

### Estado de ejecución (F91)

- [x] TSK-91.00 especificación y diseño
- [x] TSK-91.01 esquema
- [x] TSK-91.02 API
- [x] TSK-91.03 panel de alta
- [x] TSK-91.04 provisión
- [x] TSK-91.05 ingreso MQTT
- [x] TSK-91.06 consumidor y mapa v2
- [x] TSK-91.07 presencia por radar
- [x] TSK-91.08 luz operativa
- [x] TSK-91.09 panel del almacén
- [x] TSK-91.10 endurecimiento
- [x] TSK-91.11 pruebas y regresión
- [ ] TSK-91.12 aceptación física (DIFERIDA)
- [x] TSK-91.13 software / [ ] instalación física

# Fase 90: Consumidor Zigbee MQTT pre-hardware y migración gradual

## TSK-90.00: Actualizar especificación del alcance pre-hardware

**Trazabilidad**: RF-133..RF-136

- [x] Actualizar `requirements.md → design.md → contracts.md → tasks.md` con el worker software,
  contrato de mapping, guardas de seguridad y límites pre-hardware, antes de escribir código.
- [x] Mantener host, instalación del broker/Zigbee2MQTT, hardware, configuración de red y pruebas
  físicas fuera de esta autorización.
- [x] Aprobación implícita por la autorización explícita del usuario para implementar este alcance.

## TSK-90.01: Parser Zigbee2MQTT y mapa de entidades

**Trazabilidad**: RF-136.3, RF-136.4, RF-136.6

- [x] Añadir el parser puro de topic/payload y configuración de dispositivos por topic.
- [x] Aceptar solo `contact`, `occupancy`, `state`; emitir únicamente los valores expresamente
  mapeados a `PROXIMITY` o `PRESENCE`.
- [x] Reconocer `availability` como diagnóstico sin mutación de estado; rechazar JSON inválido,
  payload >64 KiB, valor no escalar y mapeos inválidos.
- [x] Rechazar mapa vacío para que un worker habilitado falle cerrado antes de suscribirse.
- [x] Probar mappings, multi-entidad, valor/topic no mapeado y source_event_id determinista.

**Verificación**: `php tests/Unit/ZigbeeMqttMessageMapperTest.php` y auto-descubrimiento unitario.

## TSK-90.02: Worker de transporte opcional y entrega al dominio

**Trazabilidad**: RF-133.2, RF-133.3, RF-136.1, RF-136.2, RF-136.4, RF-136.5, RF-136.6

- [x] Implementar proceso configurable con `mosquitto_sub`, flag disabled por defecto y sin
  dependencia de shell; topic/payload simulados mediante `--stdin --dry-run`; suscripción QoS 1
  con sesión persistente y client id configurable.
- [x] Resolver device → pack → room y llamar `IotSessionService::processEvent()` como único
  escritor mediante una fábrica compartida por API/worker. Mantener los efectos post-commit que
  tiene el pipeline API; el consumer no agrega cliente REST Tuya ni temporizadores.
- [x] Reintentar desconexión/fin del cliente MQTT con backoff 1–30 s; un mensaje inválido no mata
  el proceso.
- [x] Documentar el límite de fiabilidad: el CLI puede ACKear antes del commit a BD, por lo que no
  se promete atomicidad entre Mosquitto y `IotSessionService`.
- [x] Añadir pruebas de modo dry-run, configuración deshabilitada y policy de reconexión.

**Verificación**: unit tests, `php -l` y `php bin/zigbee-mqtt-worker.php --help`; no conectar broker.

## TSK-90.03: Provider auditado y guardia de no-Tuya

**Trazabilidad**: RF-133.4, RF-136.5, RF-136.7

- [x] Añadir migración `0126` para admitir `ZIGBEE2MQTT` en
  `presence_events.provider`, y declarar provider canónico en el modelo.
- [x] Añadir test de guardia para default disabled y ausencia de dependencias/llamadas cloud Tuya
  en el worker, además del caso de mapper; BLOCK 62 queda añadido al runner (no ejecutado porque
  el runner completo no es seguro en este host).
- [x] No añadir endpoint HTTP, claves nuevas, configuración de Tuya, unit systemd, cron ni gestión
  desde `start-all.sh`/`stop-all.sh`.

**Verificación**: tests unitarios + BLOCK 62; no aplicar migración contra BD real.

## TSK-90.04: Configuración de ejemplo y regresión

**Trazabilidad**: RF-136.1..RF-136.8

- [x] Añadir `.env.example` sin credenciales ni datos sensibles y mapa JSON de ejemplo sin dispositivos
  registrados ni datos sensibles.
- [x] Ejecutar unit tests y evaluar si `bash bin/run-tests.sh` es seguro. Se ejecutaron las units;
  los tests F90 pasan; la suite de units dio 47 scripts OK y `WorkerSessionTest.php` falló antes de
  conectar por falta de `DB_NAME`. El runner completo se omitió porque hay servicios en 8080/3306,
  falta `.env` del worktree y no se puede demostrar que la BD sea descartable. No arrancar broker
  ni tocar infraestructura real.
- [x] Comprobar diff de configuración para confirmar ausencia de claves/valores sensibles y que no hay
  arranque automático.

## TSK-90.05: Recepción, banco e instalación — BLOQUEADAS

**Trazabilidad**: RF-134.1–RF-134.3, RF-135.1–RF-135.3, RF-136.8

**Bloqueada hasta**: recepción de hardware, mensajes reales observados, host elegido, seguridad del
broker aprobada, mapa por equipo revisado y aprobación de los cuatro documentos SDD actualizados.

- [ ] Registrar dongle/dispositivos, versiones, exposiciones y payloads reales; no usar catálogo
  como evidencia ni inventar capacidades.
- [ ] Instalar/configurar Zigbee2MQTT y Mosquitto en el host que el usuario decida y validar
  recepción/reconexión local. Ninguna acción de instalación forma parte de TSK-90.01..90.04.
- [ ] Probar hardware en banco de oficina y verificar eventos del dominio/auditoría.
- [ ] Migrar dispositivos del almacén uno por uno, conservar Tuya para los roles no migrados y
  preparar rollback individual.
- [ ] Para ZBMINIL2, intervención solo por electricista autorizado y circuito desenergizado.

> No ejecutar tareas de hardware hasta su recepción y autorización específica. Esta fase no inicia
> broker, no instala unidades ni modifica servicios reales.

## TSK-90.06: Especificar el paquete de despliegue aislado

**Trazabilidad**: RF-137..RF-141

- [x] Ampliar `requirements.md`, `design.md`, `contracts.md` y `tasks.md` con el paquete
  Compose aislado, contrato de scripts, variables, invariantes de seguridad y límites.
- [x] Dejar explícito que no se ejecuta en `oficina` ni se toca Docker/red/firewall/systemd del
  host de banco.
- [x] Mantener bloqueadas las tareas de hardware, host definitivo y validación física.

**Verificación**: revisión de los cuatro documentos y ausencia de secretos/IPs/rutas de oficina.

## TSK-90.07: Paquete Compose y plantillas

**Trazabilidad**: RF-137.1..RF-137.6, RF-139.2

- [x] Crear `deploy/zigbee/` con `docker-compose.yml`, `.env.example`, `.gitignore`,
  `mosquitto/mosquitto.conf.example` y `zigbee2mqtt/configuration.yaml.example`.
- [x] Fijar imágenes por variables obligatorias sin `latest`, puertos loopback por defecto,
  `restart: unless-stopped`, `read_only`, `tmpfs`, `cap_drop: [ALL]`, capabilities mínimas,
  `no-new-privileges`, límites y logs acotados.
- [x] Configurar adaptador TCP mediante variables, `adapter: ember`, `baudrate: 115200`,
  `rtscts: false` documentados como iniciales y `permit_join: false`.
- [x] Sin privileged, host network, namespaces del host, socket Docker ni montajes peligrosos.

**Verificación**: YAML parseable y revisión estática de invariantes.

## TSK-90.08: Scripts operativos

**Trazabilidad**: RF-138.1..RF-138.4, RF-139.1..RF-139.4, RF-140.1

- [x] `preflight.sh` de solo lectura con Docker/Compose, disco, puertos, TCP del dongle y
  colisión de proyecto; sin instalar ni reiniciar.
- [x] `deploy.sh` idempotente y fail-closed que valida `.env`, imágenes, placeholders, plantillas
  y contraseñas; crea solo directorios del proyecto y levanta solo su proyecto Compose.
- [x] `verify.sh` con estado, salud, listeners loopback, MQTT controlado y revisión de logs sin
  secretos.
- [x] `backup.sh` con tar+sha256, `restore.sh` con confirmación y destino nuevo, y
  `rollback.sh` con down del proyecto conservando datos.
- [x] README operativo con banco, secretos fuera de Git, traslado al host definitivo, backup,
  restore y rollback, dejando claro que no se desplegó ni tocó `oficina`.

**Verificación**: `bash -n` de todos los scripts; ninguna ejecución de deploy ni contacto con el dongle.

## TSK-90.09: Tests estáticos y guardia del runner

**Trazabilidad**: RF-141.1, RF-141.2

- [x] Añadir `api/tests/Unit/ZigbeeDeployPackageTest.php` con checks de archivos, prohibiciones,
  loopback, `permit_join`, imágenes, secretos/IPs/rutas, `set -eu` y falta de wiring.
- [x] Añadir BLOCK 63 al runner con marcadores F90 y guardias de no interferencia, sin requerir
  Docker, red ni hardware.

**Verificación**: `php tests/Unit/ZigbeeDeployPackageTest.php` y ejecución aislada del bloque.

## TSK-90.10: Verificación final y entrega pre-host

**Trazabilidad**: RF-141.3, RF-141.4

- [x] Ejecutar `bash -n` de scripts, parseo YAML con Python y `shellcheck` si está disponible.
- [x] Ejecutar tests nuevos y guardias; registrar resultados.
- [x] Confirmar ausencia de wiring en `start-all.sh`/`stop-all.sh`/systemd y de cambios de host.
- [x] Informar archivos, decisiones, no interferencia, commits/merge y pendientes de host definitivo.

**Verificación**: informe final; no se ejecuta `deploy.sh` ni comandos contra `oficina`.

## TSK-90.11: Corregir propietarios para contenedores no-root

**Trazabilidad**: RF-137.7, RF-138.2, RF-139.3, RF-141.1, RF-141.2

- [x] Fijar `user:` no-root configurable en Compose y documentar `MOSQUITTO_UID/GID` y
  `Z2M_UID/GID` en `.env.example` (valores iniciales a confirmar con las imágenes).
- [x] `deploy.sh` valida UID/GID numéricos no `0`; como root crea/ajusta directorios `0700`,
  `passwd` `0400` y `configuration.yaml` de Zigbee2MQTT `0600`; sin root valida o aborta sin
  elevar privilegios.
- [x] `preflight.sh` comprueba UID/GID y propietarios existentes sin modificar nada.
- [x] `restore.sh` advierte del reajuste manual de propietarios; no ejecuta `chown`.
- [x] README documenta ejecución como root, precreación de directorios y verificación de UIDs
  reales de las imágenes.
- [x] Ampliar test estático y BLOCK 63 (user no-root, UID/GID ≠ 0, propietarios, sin `sudo`,
  sin `chmod 777`, sin referencias de ejecución a `oficina`).

**Verificación**: `bash -n`, test PHP, YAML parseable y `docker compose config --quiet` con
entorno temporal en `/tmp`; sin ejecutar deploy/preflight real ni contactar `oficina`.

## TSK-90.12: Desplegar el banco Zigbee en oficina

**Trazabilidad**: RF-133.1, RF-134.2, RF-137.1, RF-138.1, RF-139.1, RF-140.1

- [x] Copiar el paquete a `/opt/cerraduras-zigbee` y crear `.env` local con secretos fuera de Git.
- [x] Crear el fichero de contraseñas de Mosquitto; validar propietarios no-root.
- [x] Ejecutar `preflight.sh`, `deploy.sh` y `verify.sh` en `oficina`; resultado 10 OK / 0 fallos.
- [x] Confirmar conexión de Zigbee2MQTT al Dongle-M, formación de red y reconexión tras reinicio
  (`Adapter network matches config`).
- [x] Probar ciclo `rollback` → `backup` → `deploy` → `verify`, conservando datos.
- [x] Registrar versión, imágenes, rutas, puertos y resultados en
  `docs/hardware/zigbee-bench-oficina.md`, sin secretos.
- [x] Confirmar que no se tocaron systemd, red, firewall ni otros contenedores.

**Verificación**: `verify.sh` 10 OK; logs de Zigbee2MQTT con 0 dispositivos y red recuperada.
Pendiente: sensores y migración al almacén.

## TSK-90.13: Emparejar y validar SNZB-04P en banco

**Trazabilidad**: RF-134.1, RF-134.2, RF-136.3

- [x] Emparejar `puerta-oficina` (`0xc09b9efffef431fb`) con `permit_join` temporal y
  `permit_join` desactivado al terminar.
- [x] Documentar entidades reales (`contact`, `battery`, `battery_low`, `tamper`, `voltage`,
  `linkquality`, `update`), firmware y botones correctos.
- [x] Verificar 5 aperturas/cierres = 10 transiciones sin duplicados; `contact:false` cerrado y
  `contact:true` abierto; `tamper:false` con tapa colocada.
- [x] Comprobar persistencia tras reinicio (`1 device joined`, red recuperada).
- [x] Crear backup con el dispositivo emparejado
  (`zigbee-backup-20261026T134153Z.tar.gz`).
- [ ] Medir alcance/ubicación real y latencia con marcas temporales (pendiente).
- [ ] Definir el mapping del worker y probar el flujo de dominio (pendiente).

**Verificación**: logs de Zigbee2MQTT y `docs/hardware/zigbee-bench-oficina.md`.

## TSK-90.14: Emparejar y probar ZY-M100-S_2 y ZBMINIL2 en banco

**Trazabilidad**: RF-134.1, RF-134.2, RF-142.1–RF-142.5

- [x] Emparejar `presencia-oficina` (`0xa4c138b2a3c49dbe`) como `ZY-M100-S_2`, renombrar y
  desactivar `permit_join`.
- [x] Documentar entidades, configuración inicial, LQI, `target_distance=0` y el volumen de
  mensajes observado (~75/2 min en reposo).
- [x] Emparejar `luz-oficina` (`0xf044d3fffecd9e8e`) como `ZBMINIL2`, renombrar y desactivar
  `permit_join`.
- [x] Probar 3 ciclos ON/OFF con confirmación de estado MQTT y respuesta física de la lámpara;
  dejar el relé en OFF.
- [x] Documentar que el ZBMINIL2 es EndDevice (no router), `S1`/`S2` libres y
  `power_on_behavior=off`.
- [x] Backup con los tres dispositivos y verificación de persistencia (`3 devices joined`).

**Verificación**: `verify.sh` 10 OK; logs de Z2M; `docs/hardware/zigbee-bench-oficina.md`.

## TSK-90.15: Caracterización funcional completa — PENDIENTE

**Trazabilidad**: RF-142.2, RF-142.4, RF-142.5

- [ ] Ejecutar el brief `docs/hardware/zigbee-capabilities-brief.md` en una sesión nueva.
- [ ] Medir push/consulta, topics, comandos, latencias con marcas temporales, frecuencia en
  reposo/actividad y límites reales de cada dispositivo.
- [ ] Confirmar retorno a `false` del ZY-M100-S_2, falsos positivos y fiabilidad de
  `target_distance`; probar botón físico e interruptor externo del ZBMINIL2.
- [ ] Actualizar `docs/hardware/zigbee-capabilities.md` y revisar si procede ajustar el mapping
  del worker antes de cualquier integración.

### Estado de ejecución (F90 — paquete de despliegue)

- [x] TSK-90.06 especificación
- [x] TSK-90.07 Compose y plantillas
- [x] TSK-90.08 scripts
- [x] TSK-90.09 tests/runner
- [x] TSK-90.10 verificación final
- [x] TSK-90.12 banco de oficina desplegado (`zigbee-local`)
- [x] TSK-90.13 SNZB-04P emparejado y validado en banco (`puerta-oficina`)
- [x] TSK-90.14 ZY-M100-S_2 y ZBMINIL2 emparejados y probados en banco
- [ ] TSK-90.15 caracterización funcional completa (pendiente)
- [ ] Mapa MQTT real y flujo de dominio (pendiente)
- [ ] Traslado y validación en host definitivo (bloqueado)

Verificación pre-host ejecutada (2026-10-26), sin Docker de proyecto, red ni hardware:

- `php api/tests/Unit/ZigbeeDeployPackageTest.php` → **264 passed, 0 failed**.
- BLOCK 63 ejecutado de forma aislada → **41 passed, 0 failed** (el runner completo no se
  ejecutó para no tocar la BD/servicios del entorno).
- `bash -n` de los 6 scripts → OK.
- YAML de Compose y Zigbee2MQTT parseado con Python → OK.
- `docker compose config --quiet` con un `.env` temporal en `/tmp` → OK (sin crear proyecto).
- `shellcheck` no está instalado; no se instaló nada y la comprobación se omitió.

# Fase 1: Robustez firmware ESP32 QR Reader

Archivo a modificar: `docs/esp32-qr-reader/scanner-relay-prod.ino` (640 líneas)

---

## TSK-01: Watchdog timer

**Trazabilidad**: RF-1.1, RF-1.2, RF-1.3
**Archivo**: `scanner-relay-prod.ino`

- [x] Añadir `#include "esp_task_wdt.h"` al principio del archivo (junto a los otros includes, línea ~44).
- [x] En `setup()`, antes del provisioning WiFi (línea ~479), fijar el timeout global del TWDT a 60s:
  ```cpp
  // API según core: core 3.x (IDF 5.x) usa config-struct; 2.x legado (60, true).
#if ESP_ARDUINO_VERSION_MAJOR >= 3
  esp_task_wdt_config_t wdt_cfg = {
      .timeout_ms     = 60000,   // RF-1.1: 60s
      .idle_core_mask = 0,
      .trigger_panic  = true,
  };
  esp_task_wdt_init(&wdt_cfg);
#else
  esp_task_wdt_init(60, true);   // RF-1.1: timeout 60s, panic on timeout (core 2.x)
#endif
  ```
  NOTA (diverge de TSK-01 original): `esp_task_wdt_add(NULL)` NO se hace en `setup()`.
  `loopTask` solo se suscribe en la 1ª iteración de `loop()`, de modo que el
  provisioning largo (WiFiManager, hasta 5 min) nunca queda vigilado con timeout
  corto. No usar `esp_task_wdt_delete(NULL)` en `setup()`: antes de la 1ª iteración
  de `loop()` loopTask aún no está suscrito y esa llamada genera un
  `task_wdt: delete_entry: task not found` benigno en cada arranque.
  NOTA (adaptación core 3.x): `esp_task_wdt_init()` cambió de firma en Arduino-ESP32
  core 3.x (IDF 5.x) a `esp_task_wdt_init(const esp_task_wdt_config_t*)`. La
  configuración de arriba con `#if ESP_ARDUINO_VERSION_MAJOR >= 3` mantiene el
  sketch compilable también en core 2.x.
- [x] En `loop()` (1ª iteración), suscribir `loopTask` y feedear al inicio:
  ```cpp
  esp_task_wdt_add(NULL);   // 1ª iteración únicamente
  esp_task_wdt_reset();     // primera línea de cada iteración
  ```
- [x] Feed de defensa en profundidad: `esp_task_wdt_reset()` + `yield()` antes y
  después de cada grupo HTTP bloqueante del `loop()` (QR-POST, heartbeat + F33,
  announce), ya que cada HTTP puede tardar varios segundos (TLS handshake,
  `getString()` de respuestas grandes) y el timeout global es 60s.

**Verificación**: Compilar y flashear. El ESP32 debe arrancar sin errores (sin
`task_wdt: delete_entry` en el log). Si se introduce un `while(true){}` de prueba,
el ESP32 debe reiniciarse solo a los 60s.

---

## TSK-02: Relé no bloqueante

**Trazabilidad**: RF-2.3
**Archivo**: `scanner-relay-prod.ino`

- [ ] Añadir variables globales (junto a las otras globales, ~línea 69):
  ```cpp
  unsigned long relayOffAt = 0;
  bool          relayPulsing = false;
  ```
- [ ] Modificar `relayPulse()` (líneas 140-146): eliminar `delay(OPEN_DURATION_MS)` y `relayOff()`. Dejar solo:
  ```cpp
  void relayPulse() {
    Serial.println("[RELAY] → ON (abriendo pestillo)");
    relayOn();
    relayOffAt = millis() + OPEN_DURATION_MS;
    relayPulsing = true;
  }
  ```
- [ ] En `loop()`, antes de `yield()` (última línea), añadir:
  ```cpp
  if (relayPulsing && millis() > relayOffAt) {
    relayOff();
    relayPulsing = false;
    Serial.println("[RELAY] → OFF (pestillo cerrado)");
  }
  ```

**Verificación**: Validar un QR. El relé debe activarse y desactivarse exactamente 3s después. El loop no debe bloquearse durante esos 3s (el heartbeat debe seguir funcionando).

---

## TSK-03: LED feedback no bloqueante

**Trazabilidad**: RF-2.4
**Archivo**: `scanner-relay-prod.ino`

- [ ] Añadir variable global:
  ```cpp
  unsigned long ledOffAt = 0;
  ```
- [ ] Modificar `wifiConnectedFeedback()` (líneas 96-105): eliminar `delay(LED_ON_MS)` y `digitalWrite(LED_PIN, LOW)`. Dejar:
  ```cpp
  void wifiConnectedFeedback() {
    Serial.println("[OK] ¡WiFi conectado! IP: " + WiFi.localIP().toString());
    pinMode(LED_PIN, OUTPUT);
    digitalWrite(LED_PIN, HIGH);
    relayClick();
    ledOffAt = millis() + LED_ON_MS - RELAY_CLICK_MS;
    Serial.printf("[OK] LED se apagara en %d ms\n", LED_ON_MS);
  }
  ```
- [ ] En `loop()`, junto al bloque del relé no bloqueante, añadir:
  ```cpp
  if (ledOffAt && millis() > ledOffAt) {
    digitalWrite(LED_PIN, LOW);
    ledOffAt = 0;
    Serial.printf("[OK] LED apagado\n");
  }
  ```

**Verificación**: Al conectar WiFi por primera vez, el LED debe encenderse ~4.5s y apagarse solo. El loop no debe bloquearse.

---

## TSK-04: QR pendiente sin WiFi — no bloqueante

**Trazabilidad**: RF-2.2
**Archivo**: `scanner-relay-prod.ino`

- [ ] En `loop()`, dentro del bloque `if (hasPending)` (líneas 461-518), modificar la rama `!ensureWiFi()` (líneas 462-465):
  ```cpp
  if (!ensureWiFi()) {
    static unsigned long lastWifiWarn = 0;
    if (millis() - lastWifiWarn > 5000) {
      Serial.println("[QR] Pendiente pero sin WiFi — esperando reconexion...");
      lastWifiWarn = millis();
    }
    hasPending = true;  // reencolar para siguiente iteración
    return;
  }
  ```

**Verificación**: Desconectar WiFi, escanear un QR. El ESP32 debe loguear el warning cada 5s sin bloquearse.

---

## TSK-05: Eliminar `delay(1)` del final del loop

**Trazabilidad**: RF-2.1
**Archivo**: `scanner-relay-prod.ino`

- [ ] Reemplazar `delay(1)` (línea 639) por `yield()`.

**Verificación**: Comportamiento idéntico, sin bloqueo de 1ms.

---

## TSK-06: String::reserve en construcción de JSON

**Trazabilidad**: RF-3.1, RF-3.2, RF-3.3, RF-3.4, RF-3.5
**Archivo**: `scanner-relay-prod.ino`

- [ ] En el POST QR validate (línea ~483): añadir `body.reserve(600);` antes de la concatenación.
  ```cpp
  String body;
  body.reserve(600);
  body = "{\"qr_text\":\"" + qrEscaped + "\",\"device_id\":\"" + id + "\"}";
  ```
- [ ] En `sendIdentify()` (línea ~251): añadir `body.reserve(200);`.
- [ ] En el heartbeat batch (línea ~534): añadir `hbBody.reserve(250);`.
- [ ] En command-result (línea ~588): añadir `resultBody.reserve(350);`.

**Verificación**: Compilar. Sin cambios funcionales. Para verificar la ausencia de fragmentación, monitorizar el heap en Serial durante varias horas de uso.

---

## TSK-07: WiFi watchdog — auto-reinicio tras 2 min sin conexión

**Trazabilidad**: RF-4.1, RF-4.2, RF-4.3, RF-4.4
**Archivo**: `scanner-relay-prod.ino`

- [ ] Añadir variable global:
  ```cpp
  unsigned long wifiDownSince = 0;
  ```
- [ ] En `loop()`, después del bloque de heartbeat y antes del bloque de identify, añadir:
  ```cpp
  if (WiFi.status() != WL_CONNECTED) {
    if (wifiDownSince == 0) {
      wifiDownSince = millis();
      Serial.println("[WIFI] Conexion perdida — contador 120s para reinicio");
    } else if (millis() - wifiDownSince > 120000) {
      Serial.println("[WIFI] 120s sin conexion — ESP.restart()");
      delay(500);
      ESP.restart();
    }
  } else {
    wifiDownSince = 0;
  }
  ```

**Verificación**: Desconectar el router WiFi. El ESP32 debe loguear "Conexion perdida" y, tras exactamente 120s, reiniciarse solo.

---

## TSK-08: Log de heap en heartbeat

**Trazabilidad**: RF-6.1, RF-6.2
**Archivo**: `scanner-relay-prod.ino`

- [ ] En el bloque de heartbeat (línea ~521), justo después de `lastBeat = now;`, añadir:
  ```cpp
  unsigned long heap = ESP.getFreeHeap();
  Serial.printf("[HB] Free heap: %lu bytes\n", heap);
  if (heap < 20480) {
    Serial.printf("[HB] ⚠️ ADVERTENCIA: heap bajo (%lu bytes)\n", heap);
  }
  ```

**Verificación**: El Serial debe mostrar `[HB] Free heap: XXXXX bytes` cada 30s. El heap no debe decrecer de forma continua (indicaría fuga de memoria).

---

## TSK-09: Compilación, flasheo y smoke test

**Trazabilidad**: RF-5
**Archivo**: `scanner-relay-prod.ino`

- [ ] Compilar el sketch con PlatformIO/Arduino IDE para placa `ESP32-S3-USB-OTG`.
- [ ] Verificar que compila sin errores ni warnings.
- [ ] Flashear al ESP32 físico.
- [ ] Smoke test: arrancar, conectar WiFi, escanear QR válido → relé se activa 3s, heartbeat 30s OK.
- [ ] Test watchdog: introducir `while(true){}` en loop, verificar reinicio a los 60s.
- [ ] Test WiFi guard: desconectar WiFi 2 min, verificar reinicio automático.

---

## Resumen de tareas

| TSK | Descripción | Líneas afectadas | Variables nuevas |
|-----|-------------|-----------------|------------------|
| 01 | Watchdog timer | +1 include, +2 setup, +1 loop | 0 |
| 02 | Relé no bloqueante | ~6 cambios en relayPulse + loop | `relayOffAt`, `relayPulsing` |
| 03 | LED no bloqueante | ~5 cambios en wifiConnectedFeedback + loop | `ledOffAt` |
| 04 | QR sin WiFi no bloqueante | ~5 cambios en loop | 0 |
| 05 | delay(1) → yield() | 1 cambio en loop | 0 |
| 06 | String::reserve JSON | 4 inserciones de `.reserve(N)` | 0 |
| 07 | WiFi watchdog 2 min | ~12 líneas en loop | `wifiDownSince` |
| 08 | Log heap heartbeat | ~5 líneas en heartbeat | 0 |
| 09 | Compilar, flashear, test | — | — |

---

# Fase 35: Detección de anomalías en el flujo de sensores

## TSK-35.01: Migración — tabla `anomalies`

**Trazabilidad**: RF-35.1.1, RF-35.3.1, RF-35.5.1
**Archivos**: `api/bin/migrate.php` (nueva migración)

- [ ] Crear migración SQL para la tabla `anomalies` según el schema definido en design §1.1.
- [ ] Ejecutar migración y verificar que la tabla se crea correctamente.

---

## TSK-35.02: Modelo `Anomaly`

**Trazabilidad**: RF-35.1.1, RF-35.5.1
**Archivo**: `api/src/Domain/Anomalies/Anomaly.php`

- [ ] Crear clase `Anomaly` con propiedades: `id`, `roomId`, `stayId`, `anomalyType`, `severity`, `status`, `contextData`, `detectedAt`, `acknowledgedAt`, `acknowledgedBy`, `dismissedAt`, `dismissedBy`.
- [ ] Métodos `acknowledge(string $actor)` y `dismiss(string $actor)` con guardas de estado.
- [ ] Método `toArray(): array` para serialización JSON.

---

## TSK-35.03: Interfaz `AnomalyDetector` + DTO `AnomalyResult`

**Trazabilidad**: RF-35.2.1
**Archivos**: `api/src/Domain/Anomalies/AnomalyDetector.php`, `api/src/Domain/Anomalies/AnomalyResult.php`

- [ ] Definir interfaz `AnomalyDetector` con método `detect(IotSession, PresenceEvent, ?Stay): ?AnomalyResult`.
- [ ] Definir DTO `AnomalyResult` con `type`, `severity`, `contextData`.

---

## TSK-35.04: Repositorio `AnomalyRepository`

**Trazabilidad**: RF-35.3.2, RF-35.4.2
**Archivos**: `api/src/Domain/Anomalies/AnomalyRepositoryInterface.php`, `api/src/Infrastructure/Persistence/AnomalyRepository.php`

- [ ] Interfaz: `save(Anomaly)`, `findOpenByRoomAndType(int roomId, string type): ?Anomaly`, `findByRoom(int roomId, ?string status): array`, `findAll(array filters): array`.
- [ ] Implementación PDO con `INSERT`, `SELECT` con filtros, `UPDATE` para acknowledge/dismiss.

---

## TSK-35.05: Detectores A1–A8

**Trazabilidad**: RF-35.A1.1–RF-35.A8.3
**Archivos**: `api/src/Domain/Anomalies/Detectors/A1_PresenceWithoutDoorOpen.php` a `A8_SensorFlapping.php`

- [ ] **A1**: `PresenceWithoutDoorOpen` — PRESENCE=PRESENT sin `PROXIMITY=OPEN` desde `first_entry_at`.
- [ ] **A2**: `PresenceWithoutStay` — PRESENCE=PRESENT sin stay OCCUPIED/EXITED.
- [ ] **A3**: `DoorOpenWithoutQr` — PROXIMITY=OPEN sin QR_VALIDATE en ventana 30s y sin stay OCCUPIED.
- [ ] **A4**: `PresenceWithoutDoorActivity` — presencia ininterrumpida > (duración + 2h) sin eventos PROXIMITY.
- [ ] **A5**: `ExitedWithoutDoorOpen` — EXITED sin `PROXIMITY=OPEN` de salida (<2h del exit).
- [ ] **A6**: `PresenceAfterExit` — PRESENCE=PRESENT tras stay EXITED.
- [ ] **A7**: `DoorOpenWithoutPresence` — door OPEN + absence >120s.
- [ ] **A8**: `SensorFlapping` — ≥5 transiciones mismo sensor en 30s.

---

## TSK-35.06: `AnomalyPipeline` — orquestador

**Trazabilidad**: RF-35.2.1
**Archivo**: `api/src/Domain/Anomalies/AnomalyPipeline.php`

- [ ] Registrar los 8 detectores en orden.
- [ ] `evaluate()` itera detectores, captura excepciones individuales (non-blocking), retorna `AnomalyResult[]`.

---

## TSK-35.07: `AnomalyService`

**Trazabilidad**: RF-35.2.1, RF-35.3.2, RF-35.3.3
**Archivo**: `api/src/Domain/Anomalies/AnomalyService.php`

- [ ] `detectAndPersist()`: ejecuta pipeline → deduplica (room+type+OPEN) → persiste nuevas.
- [ ] `acknowledge()`: valida status OPEN → transiciona a ACKNOWLEDGED.
- [ ] `autoResolve()`: para cada anomalía OPEN en una room, re-evalúa la condición; si ya no se cumple → DISMISSED.

---

## TSK-35.08: Integración en `IotSessionService`

**Trazabilidad**: RF-35.2.1
**Archivo**: `api/src/Domain/Presence/IotSessionService.php`

- [ ] Tras persistir `iot_session` actualizado (después de §4 de `processEvent`), inyectar `AnomalyService::detectAndPersist(session, trigger, activeStay)`.
- [ ] Asegurar que las excepciones del pipeline de anomalías no interrumpen el flujo normal.

---

## TSK-35.09: Integración A5 en `ExitActionService`

**Trazabilidad**: RF-35.A5.1
**Archivo**: `api/src/Domain/Presence/ExitActionService.php`

- [ ] Al final de `execute()`, evaluar A5: si `last_open_at` es null o >2h antes de `exit_detected_at`, crear anomalía A5 vía `AnomalyService`.

---

## TSK-35.10: Worker `anomaly-scanner.php`

**Trazabilidad**: RF-35.2.2
**Archivo**: `api/bin/anomaly-scanner.php`

- [ ] Script PHP standalone que itera rooms con `iot_session` activo.
- [ ] Evalúa A4 (presencia sin actividad puerta) y A7 (puerta abierta sin presencia).
- [ ] Ejecuta `autoResolve()` para cerrar anomalías cuya condición desapareció.
- [ ] Se ejecuta cada 15s desde `start-all.sh`.

---

## TSK-35.11: Controller `AnomalyController`

**Trazabilidad**: RF-35.4.2, RF-35.4.3
**Archivo**: `api/src/Http/Controllers/AnomalyController.php`

- [ ] `index()` — `GET /api/v1/anomalies` con filtros y paginación.
- [ ] `acknowledge()` — `POST /api/v1/anomalies/{id}/acknowledge`.

---

## TSK-35.12: Rutas en `index.php`

**Trazabilidad**: RF-35.4.2, RF-35.4.3
**Archivo**: `api/public/index.php`

- [ ] `GET /api/v1/anomalies` → `AnomalyController::index`
- [ ] `POST /api/v1/anomalies/{id}/acknowledge` → `AnomalyController::acknowledge`

---

## TSK-35.13: Extender `RoomLiveController`

**Trazabilidad**: RF-35.4.1
**Archivo**: `api/src/Http/Controllers/RoomLiveController.php`

- [ ] Añadir campo `anomalies` al response con anomalías `OPEN` de la room.

---

## TSK-35.14: Worker en `start-all.sh`

**Trazabilidad**: RF-35.2.2
**Archivo**: `start-all.sh`

- [ ] Añadir entrada para `anomaly-scanner.php` en bucle infinito con sleep 15s.

---

## TSK-35.15: Tests

**Trazabilidad**: RF-35.2.3
**Archivos**: `api/tests/Unit/AnomalyTest.php`, `api/bin/run-tests.sh` (BLOCK 25)

- [ ] Tests unitarios: cada detector con casos positivo y negativo.
- [ ] Tests HTTP: escenarios simulados que disparan anomalías y verifican respuesta en `/live` y `/anomalies`.
- [ ] Test de deduplicación: mismo evento no genera duplicados.
- [ ] Test de auto-dismiss: worker cierra anomalía cuando condición se resuelve.

---

## Resumen de tareas

| TSK | Descripción | Archivos nuevos | Archivos modificados |
|-----|-------------|-----------------|---------------------|
| 35.01 | Migración tabla anomalies | — | `migrate.php` |
| 35.02 | Modelo Anomaly | `Anomaly.php` | — |
| 35.03 | Interfaz + DTO | `AnomalyDetector.php`, `AnomalyResult.php` | — |
| 35.04 | Repositorio | `AnomalyRepositoryInterface.php`, `AnomalyRepository.php` | — |
| 35.05 | 8 detectores A1–A8 | 8 archivos en `Detectors/` | — |
| 35.06 | Pipeline | `AnomalyPipeline.php` | — |
| 35.07 | Servicio | `AnomalyService.php` | — |
| 35.08 | Inyección en IotSessionService | — | `IotSessionService.php` |
| 35.09 | Detección A5 en ExitAction | — | `ExitActionService.php` |
| 35.10 | Worker periódico | `anomaly-scanner.php` | — |
| 35.11 | Controller | `AnomalyController.php` | — |
| 35.12 | Rutas API | — | `index.php` |
| 35.13 | RoomLive extendido | — | `RoomLiveController.php` |
| 35.14 | Arranque worker | — | `start-all.sh` |
| 35.15 | Tests + runner | `AnomalyTest.php` | `run-tests.sh` (BLOCK 25) |

> **Nota**: Las tareas de UI/dashboard (RF-35.6) se documentarán en una fase posterior cuando se aborde la representación visual.

---

# Fase 36: Monitoreo de batería del sensor de puerta MC400D

---

## TSK-36.1: Migración — columna battery_pct

**Trazabilidad**: RF-36.1.1
**Archivo**: `api/migrations/0043_battery_pct.sql`

- [ ] Crear archivo `0043_battery_pct.sql`
- [ ] `ALTER TABLE devices ADD COLUMN IF NOT EXISTS battery_pct TINYINT UNSIGNED NULL;`
- [ ] Registrar en `api/bin/migrate.php`

**Verificación**: Ejecutar migración. `DESCRIBE devices` debe mostrar la columna `battery_pct`.

---

## TSK-36.2: Modelo Device — propiedad batteryPct

**Trazabilidad**: RF-36.1.1
**Archivo**: `api/src/Domain/Devices/Device.php`

- [ ] Añadir propiedad pública `?int $batteryPct = null`
- [ ] Añadir al constructor (parámetro opcional con default null)
- [ ] `toArray()` incluye `'battery_pct' => $this->batteryPct`

**Verificación**: Instanciar Device con y sin battery_pct. `toArray()` debe incluir el campo.

---

## TSK-36.3: DeviceRepository — hydratación + updateBattery

**Trazabilidad**: RF-36.1.1, RF-36.1.2
**Archivos**: `api/src/Domain/Devices/DeviceRepository.php`, `api/src/Domain/Devices/DeviceRepositoryInterface.php`

- [ ] `hydrate()`: leer `$row['battery_pct']` (puede ser null)
- [ ] Nuevo método `updateBattery(int $deviceId, ?int $pct): void`
- [ ] Añadir a la interfaz `DeviceRepositoryInterface`
- [ ] Todos los SELECT en el repositorio ya incluyen `battery_pct` (en los usados por `hydrate()`)

**Verificación**: `updateBattery(3, 87)` + `findById(3)` → el objeto tiene `batteryPct = 87`.

---

## TSK-36.4: TuyaSensorIngress — persistir batería en push webhook

**Trazabilidad**: RF-36.1.1, RF-36.1.2
**Archivo**: `api/src/Infrastructure/Gateways/Sensor/TuyaSensorIngress.php`

- [ ] En `normalize()`, tras identificar el device y antes de iterar DPs:
  - Buscar entre todos los DPs (incluyendo INFO_DPS) el valor de `battery_percentage`
  - Si se encuentra, llamar a `$this->deviceRepo->updateBattery($device->id, (int)$pct)`
- [ ] La iteración actual sobre DPs solo procesa los no-info para el evento canónico — la extracción de batería debe hacerse antes/paralela, no dentro del mismo loop que solo mira DPs accionables.
- [ ] Manejar caso edge: payload sin DPs (heartbeat puro). No hacer nada.

**Verificación**: Enviar un push simulado con `battery_percentage: 85` al webhook. Verificar en BD que `devices.battery_pct = 85`.

---

## TSK-36.5: Nuevo endpoint POST /dashboard-api/battery-refresh

**Trazabilidad**: RF-36.2.1, RF-36.2.2, RF-36.2.3
**Archivo**: `api/public/index.php`

- [ ] Añadir ruta `POST /dashboard-api/battery-refresh` (sin auth, LAN/MVP)
- [ ] Body: `{"device_id": N}`
- [ ] Buscar dispositivo en BD por ID
- [ ] Llamar a `tuyaPresenceApi('GET', "/v1.0/iot-03/devices/{external_id}/status")`
- [ ] Extraer DP `battery_percentage` de `$apiResult['data']['result']` (array de DPs)
- [ ] Persistir vía `UPDATE devices SET battery_pct = ? WHERE id = ?`
- [ ] Calcular `state` según umbrales (normal/low/critical/unknown)
- [ ] Devolver JSON con `ok, device_id, kind, battery_pct, state`

**Verificación**: `POST /dashboard-api/battery-refresh {"device_id": <id del MC400D>}` → respuesta 200 con battery_pct.

---

## TSK-36.6: Exponer batería en dashboard API endpoints

**Trazabilidad**: RF-36.3.1, RF-36.3.2, RF-36.3.3
**Archivos**: `api/public/index.php`, `api/src/Http/Controllers/RoomLiveController.php`

- [ ] `GET /dashboard-api/device-status`: añadir `d.battery_pct` al SELECT, incluir en respuesta
- [ ] `GET /dashboard-api/pack-detail`: ídem, añadir `battery_pct` al SELECT y respuesta
- [ ] `RoomLiveController::show()`: buscar dispositivo PROXIMITY de la room. Si existe, leer `battery_pct` y añadir campo `battery` a la respuesta con `{device_id, kind, label, pct, state}`. State se calcula con la función de umbrales.

**Verificación**: `GET /dashboard-api/device-status?room_id=1` debe mostrar `battery_pct`. `GET /api/v1/rooms/1/live` debe incluir campo `battery`.

---

## TSK-36.7: Panel UI — indicador de batería + botón refresh

**Trazabilidad**: RF-36.5.1, RF-36.5.2, RF-36.5.3
**Archivos**: `api/public/panel/index.html`, `api/public/dashboard.html`

### 7.1 CRM Panel

- [ ] En `openRoomDetail()`, para cada dispositivo `PROXIMITY`, añadir:
  ```html
  <div style="padding:4px 0;font-size:13px">
    🚪 Sensor Puerta: ext_id
    <span class="battery-indicator" id="batt-${d.id}">
      🔋 --% <button class="btn btn-o btn-xs" onclick="refreshBattery(${d.id})">🔄</button>
    </span>
  </div>
  ```
- [ ] Función global `refreshBattery(deviceId)`:
  - Muestra spinner en el botón
  - `fetch('/dashboard-api/battery-refresh', {method:'POST', body: JSON.stringify({device_id})})`
  - Actualiza el span con el porcentaje + color según umbral
- [ ] CSS: colores por estado (green/yellow/red/gray)

### 7.2 Dashboard

- [ ] En `renderDeviceList()` o equivalente, para PROXIMITY: mostrar `🔋 pct%`
- [ ] Color según umbral
- [ ] Botón refresh que llama al mismo endpoint

**Verificación**: Abrir panel, ver detalle de habitación con sensor puerta, pulsar refresh → aparece porcentaje.

---

## TSK-36.8: Tests

**Trazabilidad**: RF-36.1, RF-36.2, RF-36.3
**Archivos**: `api/tests/Unit/ChipBatteryTest.php`, `api/bin/run-tests.sh`

### 8.1 Unit test

- [ ] `ChipBatteryTest.php`: verifica lógica de umbrales (`batteryState()` retorna correcto)
- [ ] Verifica que `updateBattery` persiste correctamente
- [ ] Verifica que `hydrate` lee `battery_pct` de fila SQL

### 8.2 HTTP tests — BLOCK 26

- [ ] GET device-status incluye battery_pct
- [ ] POST battery-refresh con device_id válido → 200
- [ ] POST battery-refresh con device_id inválido → 400/404
- [ ] GET rooms/{id}/live incluye campo battery
- [ ] POST tuya/webhook con battery_percentage persiste el valor

**Verificación**: `bash bin/run-tests.sh` → BLOCK 26 pasa con 0 failures.

---

## Tabla resumen de tareas

| TSK | Descripción | Archivos nuevos | Archivos modificados |
|-----|-------------|-----------------|---------------------|
| 36.01 | Migración battery_pct | `0043_battery_pct.sql` | `migrate.php` |
| 36.02 | Modelo Device + batteryPct | — | `Device.php` |
| 36.03 | Repositorio updateBattery + hydrate | — | `DeviceRepository.php`, `DeviceRepositoryInterface.php` |
| 36.04 | TuyaSensorIngress persistir batería | — | `TuyaSensorIngress.php` |
| 36.05 | Endpoint battery-refresh | — | `index.php` |
| 36.06 | Exponer batería en API endpoints | — | `index.php`, `RoomLiveController.php` |
| 36.07 | Panel UI indicador + botón | — | `panel/index.html`, `dashboard.html` |
| 36.08 | Tests unit + HTTP | `ChipBatteryTest.php` | `run-tests.sh` |

---

# Fase 37: Vista de anomalías con filtro de estado

---

## TSK-37.1: `findResolvableForRoom()` — repositorio

**Trazabilidad**: RF-37.3.1
**Archivos**: `AnomalyRepositoryInterface.php`, `AnomalyRepository.php`

- [x] Añadir método `findResolvableForRoom(int $roomId): array` a la interfaz.
- [x] Implementar con SQL: `WHERE room_id = :rid AND status IN ('OPEN','ACKNOWLEDGED')`.
- [x] Reutiliza `hydrate()` existente para mapear filas a objetos `Anomaly`.

**Verificación**: Sintaxis PHP pasa. El método devuelve anomalías OPEN y ACKNOWLEDGED de una room.

---

## TSK-37.2: `autoResolveForRoom()` — usar `findResolvableForRoom`

**Trazabilidad**: RF-37.3.1, RF-37.3.2
**Archivo**: `AnomalyService.php`

- [x] Cambiar `$this->repo->findOpenForRoom($roomId)` → `$this->repo->findResolvableForRoom($roomId)`.
- [x] El resto del método no cambia: itera, evalúa `isConditionResolved()`, auto-dismiss.

**Verificación**: Las anomalías ACKNOWLEDGED ahora son evaluadas y auto-descartadas cuando la condición desaparece.

---

## TSK-37.3: Controller — soporte `status=ALL`

**Trazabilidad**: RF-37.4.1, RF-37.4.2
**Archivo**: `AnomalyController.php`

- [x] Modificar `index()`: si `status` es vacío o `'ALL'`, no añadir filtro de estado.
- [x] Si `status` no se envía, default sigue siendo `'OPEN'` (retrocompatibilidad).

**Verificación**: `GET /api/v1/anomalies?status=ALL` devuelve anomalías de todos los estados. `GET /api/v1/anomalies` (sin param) devuelve solo OPEN.

---

## TSK-37.4: Frontend — dropdown de estado

**Trazabilidad**: RF-37.1.1, RF-37.1.2, RF-37.1.3
**Archivo**: `api/public/panel/index.html`

- [x] Añadir 4º `<select>` en `filterRow` con opciones: OPEN, ACKNOWLEDGED, DISMISSED, ALL.
- [x] Actualizar los `onchange` de los otros 3 dropdowns para preservar `status` al cambiar filtros.
- [x] `loadAnomalies()`: usar `this.anomalyFilters.status` (default `'OPEN'`), omitir param si `ALL`.

**Verificación**: El dropdown aparece en la barra de filtros. Cambiar estado recarga la lista correctamente.

---

## TSK-37.5: Frontend — renderizado condicional por estado

**Trazabilidad**: RF-37.2.1, RF-37.2.2, RF-37.2.3, RF-37.2.4
**Archivo**: `api/public/panel/index.html`

- [x] Añadir columna "Estado" con badge de color (`status-open` rojo, `status-acked` naranja, `status-dismissed` verde).
- [x] Columna acción: botón "✓ Reconocer" solo si `status==='OPEN'`. Si no, mostrar "por X · fecha".
- [x] Encabezado dinámico: "Anomalías — Pendientes" / "Reconocidas" / "Histórico" / "Todas".
- [x] Mensaje vacío contextual: "Sin anomalías pendientes", etc.
- [x] CSS: clases `.status-open`, `.status-acked`, `.status-dismissed`.

**Verificación**: La tabla muestra badges de estado. El botón Reconocer solo aparece en OPEN.

---

## TSK-37.6: Tests

**Trazabilidad**: RF-37.3, RF-37.4
**Archivos**: `api/bin/run-tests.sh` (BLOCK 27)

- [ ] Añadir BLOCK 27 al runner con tests HTTP:
  - GET anomalías sin status → solo OPEN (retrocompatibilidad)
  - GET anomalías con status=ACKNOWLEDGED → solo reconocidas
  - GET anomalías con status=DISMISSED → solo descartadas
  - GET anomalías con status=ALL → todas
  - Verificar que auto-resolve procesa ACKNOWLEDGED

**Verificación**: `bash bin/run-tests.sh` → BLOCK 27 pasa con 0 failures.

---

## Tabla resumen de tareas

| TSK | Descripción | Archivos modificados |
|-----|-------------|---------------------|
| 37.01 | `findResolvableForRoom()` | `AnomalyRepositoryInterface.php`, `AnomalyRepository.php` |
| 37.02 | `autoResolveForRoom()` usa nuevo método | `AnomalyService.php` |
| 37.03 | Controller soporta status=ALL | `AnomalyController.php` |
| 37.04 | Dropdown de estado | `panel/index.html` |
| 37.05 | Renderizado condicional + badges + CSS | `panel/index.html` |
| 37.06 | Tests HTTP BLOCK 27 | `run-tests.sh` |


---
# Fase 38: Workers — Trabajadores del hotel con QR maestro

## F37a: Migración + modelos + repositorios

### TSK-W01: Migración de base de datos

**Trazabilidad**: RF-W1, RF-W2, RF-W5
**Archivos**: `api/migrations/0044_workers.sql`

- [ ] Crear archivo de migración `0044_workers.sql`
- [ ] Incluir `CREATE TABLE worker_roles` con campos id, name, description, created_at, updated_at
- [ ] Incluir `CREATE TABLE worker_role_room_types` con FK a worker_roles y room_types, UNIQUE (role_id, room_type_id)
- [ ] Incluir `CREATE TABLE workers` con FK a worker_roles, qr_token_hash, qr_jti UNIQUE, active, notes
- [ ] Incluir `CREATE TABLE worker_sessions` con FK a workers y rooms, entered_at, exited_at NULLABLE, exit_kind, correlation_id
- [ ] Incluir `ALTER TABLE access_events ADD COLUMN worker_session_id INT NULL AFTER stay_id`
- [ ] Insertar roles por defecto: "Limpieza", "Mantenimiento", "Recepción" con acceso a todos los room_types existentes

**Verificación**: Ejecutar migración → tablas creadas, seed insertado.

---

### TSK-W02: Entidades de dominio

**Trazabilidad**: RF-W1, RF-W2, RF-W5
**Archivos**: `api/src/Domain/Workers/Worker.php`, `WorkerRole.php`, `WorkerSession.php`

- [ ] Crear `Worker.php`: id, name, roleId, qrTokenHash, qrJti, active, notes, createdAt, updatedAt. Métodos: `deactivate()`, `revokeQr(string $newJti, string $newHash)`, `isActive(): bool`
- [ ] Crear `WorkerRole.php`: id, name, description, roomTypeIds, createdAt, updatedAt
- [ ] Crear `WorkerSession.php`: id, workerId, roomId, enteredAt, exitedAt, exitKind, correlationId, createdAt, updatedAt. Métodos: `close(string $exitKind, \DateTimeImmutable $exitedAt)`, `isActive(): bool`

**Verificación**: Sintaxis PHP válida, tipado estricto.

---

### TSK-W03: Interfaces de repositorios

**Trazabilidad**: RF-W1, RF-W2, RF-W5
**Archivos**: `api/src/Domain/Workers/WorkerRepositoryInterface.php`, `WorkerRoleRepositoryInterface.php`, `WorkerSessionRepositoryInterface.php`

- [ ] `WorkerRepositoryInterface`: findById, findByJti, findAll, insert, update, softDelete
- [ ] `WorkerRoleRepositoryInterface`: findById, findAll, insert, update, delete, assignRoomTypes, getRoomTypesForRole
- [ ] `WorkerSessionRepositoryInterface`: findById, findActiveForRoom, findActiveForWorker, findForWorker (con filtros), findForRoom, insert, close, countActiveForRoom

**Verificación**: Interfaces definidas con PHPDoc completo.

---

### TSK-W04: Implementaciones de repositorios (PDO)

**Trazabilidad**: RF-W1, RF-W2, RF-W5
**Archivos**: `api/src/Domain/Workers/WorkerRepository.php`, `WorkerRoleRepository.php`, `WorkerSessionRepository.php`

- [ ] `WorkerRepository` extiende `BaseRepository`: hydrate, insert, update, findByJti (busca por qr_jti + hash), softDelete
- [ ] `WorkerRoleRepository`: hydrate con roomTypeIds desde join/pivot, insert + asignar room_types, update con sync de room_types
- [ ] `WorkerSessionRepository`: findActiveForRoom (exited_at IS NULL), findActiveForWorker, close (UPDATE exited_at + exit_kind), insert, queries con filtros de fecha y room

**Verificación**: Test unitario con SQLite in-memory o mock.

---

## F37b: WorkerRole CRUD API

### TSK-W05: WorkerRoleService

**Trazabilidad**: RF-W2
**Archivos**: `api/src/Domain/Workers/WorkerRoleService.php`

- [ ] `create(data)`: validar nombre único, crear rol, asignar room_types vía pivote
- [ ] `update(id, data)`: actualizar nombre/descripción, sync room_types (borrar y reinsertar)
- [ ] `delete(id)`: verificar que no hay workers con este rol (409 si los hay)
- [ ] `list()`: devolver roles con room_types anidados y contador de workers

**Verificación**: Tests unitarios con repos mock.

---

### TSK-W06: WorkerRoleController + rutas

**Trazabilidad**: RF-W2
**Archivos**: `api/src/Http/Controllers/WorkerRoleController.php`, `api/public/index.php`

- [ ] Crear `WorkerRoleController` con métodos: list, create, show, update, delete
- [ ] Validación de entrada (name requerido, room_type_ids array de ints)
- [ ] Registrar rutas en index.php: GET/POST `/api/v1/worker-roles`, GET/PATCH/DELETE `/api/v1/worker-roles/{id}`
- [ ] Scope: ADMIN o PANEL

**Verificación**: HTTP test → crear rol, listar, editar, borrar, comprobar 409 al borrar con workers.

---

## F37c: Worker CRUD API + QR token

### TSK-W07: WorkerService

**Trazabilidad**: RF-W1, RF-W4
**Archivos**: `api/src/Domain/Workers/WorkerService.php`

- [ ] `create(data)`: validar rol existe, generar JTI (uuid), firmar token (`QrTokenizer::sign()` con sub=worker), guardar worker + hash
- [ ] `update(id, data)`: actualizar nombre, rol, notes
- [ ] `deactivate(id)`: soft delete (active=false, qr_token_hash='')
- [ ] `regenerateQr(id)`: generar nuevo JTI y hash, revocar anterior, devolver token
- [ ] `canAccessRoomType(roleId, roomTypeId)`: verificar pivote
- [ ] `getCurrentRoom(workerId)`: worker_session activa → room info
- [ ] `getSessions(workerId, filters)`: sesiones paginadas con filtros fecha/room
- [ ] `getWorkersInside()`: todos los workers con sesión activa + room info
- [ ] `getStats(workerId)`: contador hoy, tiempo medio por room_type

**Verificación**: Tests unitarios con repos mock.

---

### TSK-W08: WorkerController + rutas

**Trazabilidad**: RF-W1, RF-W4, RF-W7, RF-W8
**Archivos**: `api/src/Http/Controllers/WorkerController.php`, `api/public/index.php`

- [ ] Crear `WorkerController`: list, create, show, update, deactivate, regenerateQr, sessions, inside
- [ ] Validación de entrada (name requerido, role_id int)
- [ ] Registrar rutas en index.php (8 endpoints)
- [ ] `POST /workers` devuelve qr_token en respuesta (solo aquí)
- [ ] `GET /workers/{id}/sessions` con query params: from, to, room_id, limit
- [ ] `GET /workers/inside` devuelve workers activos

**Verificación**: HTTP test → crear worker (verificar token en respuesta), listar, editar, ver detalle, ver sesiones (vacío inicialmente).

---

### TSK-W09: QrTokenizer — soporte sub discriminator

**Trazabilidad**: RF-W4
**Archivos**: `api/src/Domain/Qr/QrTokenizer.php`

- [ ] Añadir soporte para claim `sub` en `sign()`: aceptar 'guest' o 'worker'
- [ ] En `verify()`, validar HMAC + expiración, devolver claims incluyendo `sub` y `wid`
- [ ] Sin cambios en el comportamiento guest (retrocompatibilidad)

**Verificación**: Test unitario → firmar token worker, verificar, comprobar claims.

---

## F37d: QR worker validate + sesiones

### TSK-W10: WorkerQrService

**Trazabilidad**: RF-W3, RF-W5
**Archivos**: `api/src/Domain/Workers/WorkerQrService.php`

- [ ] `validate(token, roomId, deviceId, provider)`: 
  1. Verificar token → obtener claims
  2. Comprobar sub=worker, wid, jti
  3. Buscar worker por jti, verificar active
  4. Resolver device → room (misma lógica que guest QR)
  5. Verificar worker_role_room_types → room_type de la habitación
  6. Verificar que no tenga ya sesión activa en esta habitación (409 already_inside)
  7. Llamar a LockGateway → open
  8. Crear worker_session (entered_at=now)
  9. Escribir access_event (QR_VALIDATE OK, con worker_session_id)

**Verificación**: Tests unitarios con LockGateway mock.

---

### TSK-W11: WorkerQrController + ruta

**Trazabilidad**: RF-W3
**Archivos**: `api/src/Http/Controllers/WorkerQrController.php`, `api/public/index.php`

- [ ] Crear `WorkerQrController::validate()` con el endpoint `POST /api/v1/workers/qr/validate`
- [ ] Scope: RPI o SCANNER (misma auth que guest QR validate)
- [ ] Devolver: ok, worker info, worker_session_id, action=open

**Verificación**: HTTP test → validar QR worker, verificar worker_session creada, verificar access_event.

---

### TSK-W12: AccessEvent — nuevo kind WORKER_EXIT

**Trazabilidad**: RF-W6
**Archivos**: `api/src/Domain/Locks/AccessEvent.php`

- [ ] Añadir constante `KIND_WORKER_EXIT = 'WORKER_EXIT'`
- [ ] Añadir propiedad `workerSessionId` (nullable, ya que el campo existe en la tabla)

**Verificación**: Sintaxis válida.

---

## F37e: Regla de salida con workers

### TSK-W13: ExitActionService — cerrar worker sessions

**Trazabilidad**: RF-W6.1
**Archivos**: `api/src/Domain/Presence/ExitActionService.php`

- [ ] Añadir dependencia opcional `WorkerSessionRepositoryInterface` al constructor
- [ ] En `execute()`, antes de procesar el stay: buscar worker_sessions activas para la room, cerrarlas con `EXIT_RULE`, escribir access_events WORKER_EXIT
- [ ] Si no hay stay activo pero sí worker sessions: ejecutar lock + switch off + cooldown (misma coreografía sin stay)

**Verificación**: Test unitario → simular exit rule con workers dentro, verificar sesiones cerradas.

---

### TSK-W14: IotSessionService — worker exit por door event

**Trazabilidad**: RF-W6.2
**Archivos**: `api/src/Domain/Presence/IotSessionService.php`

- [ ] Añadir dependencia opcional `WorkerSessionRepositoryInterface` al constructor
- [ ] En el case `PROXIMITY CLOSED`, después de actualizar doorState y persistir:
  - Si presence_state = PRESENT: buscar worker_sessions activas, cerrar la más reciente con `DOOR_EVENT`, escribir access_event WORKER_EXIT
- [ ] En el bloque de exit rule (paso 6), antes de handleAutoExit/ExitActionService:
  - Cerrar TODAS las worker_sessions activas con `EXIT_RULE`
  - Escribir access_events WORKER_EXIT por cada una

**Verificación**: Tests unitarios con IotSession mock → simular door close con presencia, verificar sesión worker cerrada. Simular exit rule con workers + guest, verificar todas las sesiones cerradas + stay procesado.

---

## F37f: Panel CRM

### TSK-W15: Panel — Workers listado + formulario

**Trazabilidad**: RF-W8.1, RF-W8.2
**Archivos**: `api/public/panel/index.html`

- [ ] Sección "Trabajadores" en sidebar/nav
- [ ] Vista listado: tabla con nombre, rol, activo/inactivo, ubicación, último acceso, acciones
- [ ] Formulario crear: nombre, rol (dropdown), notas. Al submit → POST /api/v1/workers → mostrar QR token en modal con botón copiar
- [ ] Formulario editar: precargar datos, PATCH
- [ ] Botón desactivar: confirm dialog → DELETE
- [ ] Botón regenerar QR: confirm dialog → POST /workers/{id}/qr → mostrar nuevo token

**Verificación**: Crear worker desde panel, ver token, cerrar modal (token no se vuelve a mostrar).

---

### TSK-W16: Panel — Worker detalle + métricas

**Trazabilidad**: RF-W8.4
**Archivos**: `api/public/panel/index.html`

- [ ] Vista detalle con tabs: Historial | Métricas | Alertas
- [ ] Tab Historial: tabla con room, entered_at, exited_at, duración, exit_kind, paginada
- [ ] Tab Métricas: habitaciones visitadas hoy, tiempo total hoy, tiempo medio por tipo de habitación, ubicación actual
- [ ] Estilo consistente con el resto del panel

**Verificación**: Navegar a detalle de worker, ver sesiones (requiere datos de test previos).

---

### TSK-W17: Panel — Roles CRUD

**Trazabilidad**: RF-W8.3
**Archivos**: `api/public/panel/index.html`

- [ ] Sección "Roles" en sidebar
- [ ] Vista listado: tabla con nombre, descripción, room_types, N workers, acciones
- [ ] Formulario crear/editar: nombre, descripción, checkboxes de room_types disponibles
- [ ] Confirmación al eliminar (solo si workers_count = 0)

**Verificación**: Crear rol, asignar room_types, editar, verificar en listado.

---

### TSK-W18: Panel — Room detail extensión

**Trazabilidad**: RF-W8.5
**Archivos**: `api/public/panel/index.html`, `api/public/dashboard.html`

- [ ] En room detail, nueva pestaña/sección "Servicio":
  - Trabajadores que han entrado hoy (lista con entrada/salida/duración)
  - Tiempo acumulado de servicio hoy
  - Último servicio (fecha + quién)
- [ ] En dashboard, mini-sección "Workers activos ahora" con lista de worker → room

**Verificación**: Abrir room con workers activos, ver sección.

---

### TSK-W19: Panel — Alertas

**Trazabilidad**: RF-W9
**Archivos**: `api/public/panel/index.html`

- [ ] Badge en navbar con contador de alertas activas
- [ ] Dropdown al hacer clic: lista de alertas con tipo, worker, room, timestamp
- [ ] Alerta "Tiempo excesivo": worker X lleva > 120 min en Hab Y
- [ ] Alerta "Hora extraña": worker X entró a Hab Y a las 03:15
- [ ] Las alertas se calculan en frontend desde `GET /workers/inside` + `GET /workers/{id}/sessions`
- [ ] Umbral de tiempo excesivo y rango horario extraño configurable desde panel (guardar en system_settings o worker config)

**Verificación**: Simular worker con sesión larga (>120min) → alerta visible.

---

## F37g: Tests

### TSK-W20: Tests unitarios

**Trazabilidad**: RF-W1–RF-W9
**Archivos**: `api/tests/Unit/WorkerTest.php`, `api/tests/Unit/WorkerSessionTest.php`

- [ ] `WorkerTest.php`: crear worker, QR token firmado, revocar, regenerar, validar acceso por rol
- [ ] `WorkerSessionTest.php`: crear sesión, cerrar, findActiveForRoom, exit rule cierra sesiones
- [ ] Patrón `pass()`/`fail()` sin PHPUnit (como tests existentes)

**Verificación**: `php tests/Unit/WorkerTest.php` → 0 failures.

---

### TSK-W21: Tests HTTP — BLOCK 29

**Trazabilidad**: RF-W1–RF-W9
**Archivos**: `api/bin/run-tests.sh`

- [ ] Reemplazar placeholder `# (PLACEHOLDER) BLOCK 29 — F37 Workers` con tests HTTP:
  - Crear worker con QR token (POST /workers → 201, verificar token)
  - Listar workers (GET /workers → 200)
  - Ver worker (GET /workers/{id} → 200)
  - Editar worker (PATCH /workers/{id} → 200)
  - Regenerar QR (POST /workers/{id}/qr → 200, verificar nuevo token)
  - CRUD roles (POST, GET, PATCH, DELETE)
  - Validar QR worker (POST /workers/qr/validate → 200, verificar worker_session)
  - Validar QR worker revocado (→ 403)
  - Validar QR worker en room_type no permitido (→ 403)
  - Validar QR worker ya dentro de la misma room (→ 409)
  - GET /rooms/{id}/occupants → ver workers activos
  - GET /workers/inside → ver workers dentro
  - GET /workers/{id}/sessions → ver sesiones
  - Desactivar worker (DELETE /workers/{id} → 200)
  - Validar QR worker desactivado (→ 403)

**Verificación**: `bash bin/run-tests.sh` → BLOCK 29 pasa con 0 failures.

---

## Tabla resumen de tareas F37

| TSK | Descripción | Archivos |
|-----|-------------|----------|
| W01 | Migración SQL | `0044_workers.sql` |
| W02 | Entidades Worker/WorkerRole/WorkerSession | `Domain/Workers/*.php` |
| W03 | Interfaces repositorios | `Worker*RepositoryInterface.php` |
| W04 | Implementaciones repos PDO | `Worker*Repository.php` |
| W05 | WorkerRoleService | `WorkerRoleService.php` |
| W06 | WorkerRoleController + rutas | `WorkerRoleController.php`, `index.php` |
| W07 | WorkerService | `WorkerService.php` |
| W08 | WorkerController + rutas | `WorkerController.php`, `index.php` |
| W09 | QrTokenizer sub discriminator | `QrTokenizer.php` |
| W10 | WorkerQrService | `WorkerQrService.php` |
| W11 | WorkerQrController + ruta | `WorkerQrController.php`, `index.php` |
| W12 | AccessEvent KIND_WORKER_EXIT | `AccessEvent.php` |
| W13 | ExitActionService cierra worker sessions | `ExitActionService.php` |
| W14 | IotSessionService worker exit (door + exit rule) | `IotSessionService.php` |
| W15 | Panel workers listado + formulario | `panel/index.html` |
| W16 | Panel worker detalle + métricas | `panel/index.html` |
| W17 | Panel roles CRUD | `panel/index.html` |
| W18 | Panel room detail extensión + dashboard | `panel/index.html`, `dashboard.html` |
| W19 | Panel alertas workers | `panel/index.html` |
| W20 | Tests unitarios | `tests/Unit/Worker*Test.php` |
| W21 | Tests HTTP BLOCK 27 | `run-tests.sh` |

---

# Fase 39: Identificación de fábrica integrada en ESP32 productivo

La Fase 38 de Workers conserva su numeración. F39 no crea ni modifica un
firmware/sketch aislado: toda la lógica de placa se integra en
`docs/esp32-qr-reader/scanner-relay-prod.ino` y debe preservar su operación.

## TSK-39.01: Migración del registro de fábrica

**Trazabilidad**: RF-39.3.5, RF-39.4.5, RF-39.6.1, RF-39.6.2
**Archivos**: `api/migrations/0046_factory_devices.sql`, `api/bin/migrate.php`

- [ ] Crear la tabla `factory_devices` con `chip_id` único y no nulo.
- [ ] Añadir `status` restringido a `PENDING` o `CLAIMED`.
- [ ] Añadir `first_announced_at`, `last_announced_at`, `claimed_at`, `claimed_by`, `device_id`, `created_at` y `updated_at`.
- [ ] Registrar la migración siguiendo el mecanismo existente, sin modificar tablas de Workers.

**Verificación**: Ejecutar la migración y comprobar la restricción única y la persistencia de todos los campos del claim.

## TSK-39.02: Identificador eFuse y scheduler integrado

**Trazabilidad**: RF-39.1.1, RF-39.1.2, RF-39.1.3, RF-39.5.1–RF-39.5.4
**Archivo**: `docs/esp32-qr-reader/scanner-relay-prod.ino`

- [ ] Obtener `chip_id` mediante `ESP.getEfuseMac()` y serializarlo lowercase, sin separadores y de forma determinista.
- [ ] Añadir estado efímero en RAM para habilitación, intento en curso y próximo intento; inicializarlo en cada boot sin leer/escribir una bandera de claim en NVS.
- [ ] Integrar el scheduler en el `loop()` productivo, sin retornos o esperas que priven de servicio a QR, USB, relé, GPIO4, watchdog, heartbeats o command queue.
- [ ] No añadir credenciales ni identificadores alternativos como identidad del equipo.

**Verificación**: Revisar `setup()`/`loop()` y probar dos reinicios: `chip_id` coincide, todas las funciones productivas siguen inicializadas y no existe `factory_claimed` persistido en NVS.

## TSK-39.03: Anuncio automático no bloqueante tras WiFi

**Trazabilidad**: RF-39.2.1–RF-39.2.3
**Archivo**: `docs/esp32-qr-reader/scanner-relay-prod.ino`

- [ ] Reutilizar el flujo NVS + WiFiManager existente; no crear AP ni modo WiFi específico de fábrica.
- [ ] Tras detectar WiFi conectado, programar el anuncio automáticamente, sin depender de GPIO4, QR, habitación o pack.
- [ ] Con `PENDING`, reintentar con intervalo acotado; con fallo de red/timeout, registrar y reprogramar sin bloquear.
- [ ] Con `CLAIMED`, detener anuncios únicamente hasta el siguiente reinicio; no persistir ese resultado en NVS.

**Verificación**: Conectar WiFi y comprobar anuncio automático. Durante PENDING, escanear QR, accionar identify y procesar heartbeat/command queue sin retrasos atribuibles a F39; reiniciar o borrar NVS y comprobar que se anuncia otra vez.

## TSK-39.04: Endpoint de anuncio idempotente

**Trazabilidad**: RF-39.3.1–RF-39.3.4, RF-39.6.3
**Archivos**: `api/src/Domain/FactoryDevices/*`, `api/src/Http/Controllers/FactoryDeviceController.php`, `api/public/index.php`

- [ ] Implementar `POST /api/v1/factory-devices/announce` validando `chip_id` hexadecimal.
- [ ] Crear `PENDING` en el primer anuncio.
- [ ] Hacer upsert transaccional por `chip_id` y actualizar únicamente `last_announced_at` en anuncios posteriores.
- [ ] Conservar estado y campos del claim cuando el registro ya esté `CLAIMED`.

**Verificación**: Enviar dos anuncios con el mismo `chip_id` y comprobar que existe un solo registro, con `created=true` solo en el primero.

## TSK-39.05: Listado y claim manual desde panel

**Trazabilidad**: RF-39.4.1–RF-39.4.6, RF-39.6.4
**Archivos**: `api/src/Http/Controllers/FactoryDeviceController.php`, `api/public/index.php`, `api/public/panel/index.html`

- [ ] Implementar `GET /api/v1/factory-devices?status=...` para el panel.
- [ ] Implementar `POST /api/v1/factory-devices/{id}/claim` con autorización de administración.
- [ ] Cambiar `PENDING` a `CLAIMED` atómicamente y registrar actor y fecha.
- [ ] Hacer idempotente la repetición del claim sin cambiar `claimed_by` ni `claimed_at`.
- [ ] Añadir al panel la cola de pendientes, el `chip_id` y una acción explícita de claim.
- [ ] En el claim, crear o vincular un `devices.kind=RPI` con `external_id=chip_id`, `pack_id=null` y `room_id=null`; no asignar habitación, pack ni montaje.

**Verificación**: Reclamar desde el panel, recargar la página y comprobar `CLAIMED` persistente; repetir la acción y comprobar que no cambia la auditoría.

## TSK-39.06: Auditoría, autoridad backend y no regresión

**Trazabilidad**: RF-39.4.1–RF-39.4.6, RF-39.5.1–RF-39.5.4, RF-39.6.1–RF-39.6.4
**Archivos**: `api/src/Domain/FactoryDevices/*`, `api/src/Http/Controllers/FactoryDeviceController.php`, `docs/esp32-qr-reader/scanner-relay-prod.ino`

- [ ] Registrar el claim con `chip_id`, estado anterior, estado nuevo, actor y timestamp.
- [ ] Garantizar que el backend conserva `CLAIMED` tras anuncios posteriores, reflasheos y NVS wipes; el firmware nunca lo usa como estado persistente autoritativo.
- [ ] Mantener el anuncio sin efectos sobre Workers, QR guest, QR worker, relé, GPIO4, habitaciones o estancias.
- [ ] Documentar errores de autenticación, validación, recurso inexistente y conflictos sin filtrar datos sensibles.

**Verificación**: Revisión de dependencias, rutas y loop para confirmar que F39 no cambia contratos de F38 ni bloquea el flujo productivo.

## TSK-39.07: Tests de F39

**Trazabilidad**: RF-39.1–RF-39.6
**Archivos**: `api/tests/Unit/FactoryDeviceTest.php`, `api/bin/run-tests.sh`

- [ ] Añadir tests unitarios para formato estable de `chip_id`, transición de estados, idempotencia, preservación de claim y creación/vínculo de RPI sin pack/habitación.
- [ ] Añadir tests de contrato del sketch productivo: usa eFuse, no referencia `factory-identification.ino` ni persiste `factory_claimed`, y conserva los puntos de integración QR/USB/relé/GPIO4/watchdog/heartbeat/command queue.
- [ ] Añadir tests HTTP para anuncio inicial PENDING, anuncio repetido, listado PENDING, claim manual, claim repetido, anuncio posterior CLAIMED y preservación del RPI sin pack/habitación.
- [ ] Reemplazar el placeholder `# (PLACEHOLDER) BLOCK 30 — F39` con esos escenarios. Los tests stateful deben obtener claves desde `seeds/dev_api_keys.txt`, usar un `chip_id` único por ejecución y hacer SKIP explícito si falta el estado requerido.

**Verificación**: Ejecutar `cd /root/cerraduras/api && bash bin/run-tests.sh` después de implementar esta tarea; debe finalizar con 0 failures.

## Resumen de tareas F39

| TSK | Descripción | Archivos principales |
|-----|-------------|----------------------|
| 39.01 | Migración y modelo persistente | `migrations/*factory_devices*`, `Domain/FactoryDevices/*` |
| 39.02 | Identidad eFuse y scheduler integrado | `docs/esp32-qr-reader/scanner-relay-prod.ino` |
| 39.03 | Anuncio automático no bloqueante tras WiFi | `scanner-relay-prod.ino` |
| 39.04 | Anuncio idempotente | `FactoryDeviceController.php`, `index.php` |
| 39.05 | Listado y claim manual | `FactoryDeviceController.php`, `panel/index.html` |
| 39.06 | Auditoría y límites | `Domain/FactoryDevices/*`, controller |
| 39.07 | Tests unitarios e HTTP | `FactoryDeviceTest.php`, `run-tests.sh` |

---

# Fase 40: Credenciales individuales ESP32

## TSK-40.08: Provisioning fresco sin destruir credenciales

- [x] Borrar individualmente `ssid`, `pass`, `last_ssid` y `build_marker` en `cerraduras`, sin `prefs.clear()` ni acceso destructivo a `device-cred`.
- [x] Documentar compilación/upload real para activar el marcador automático basado en digest/fecha/hora.
- **Verificación**: test de contrato del sketch y revisión de NVS.

## TSK-40.09: Unicidad y claim sin huérfanos

- [x] Garantizar un RPI por eFuse y un cliente por dispositivo; cualquier conflicto revierte la transacción.
- [x] Confirmar claim repetido desde RPI/auditoría sin filas ni clientes adicionales.
- **Verificación**: tests unitarios/HTTP de unicidad, binding, rollback y `CLAIMED` posterior.

## TSK-40.10: Cleanup y regresión BLOCK 31

- [x] Limpiar automáticamente la fila factory aleatoria y los recursos RPI/cliente creados por el bloque, sin imprimir valores sensibles.
- [x] Añadir regresiones de cleanup y ejecutar la suite completa, separando baseline de regresiones.
- [x] Limpiar solo IDs vivos 8/9 y sus recursos test-owned enlazados, preservando auditoría.
- **Verificación**: PHP lint, `bash -n`, `git diff --check` y `cd api && bash bin/run-tests.sh`.

## TSK-40.01: Migración y binding

- [ ] Añadir hash de enrollment a `factory_devices`.
- [ ] Añadir `api_clients.device_id` único nullable y conservar legacy.
- [ ] Hacer transaccional la creación/reutilización del único RPI y el cliente.

## TSK-40.02: Anuncio y claim directo

- [x] Exigir HTTPS y recibir `chip_id` + `factory_key` en anuncio.
- [x] Reclamar por id administrativo usando el hash registrado, con label/pack opcionales y sin recibir ni devolver la clave.
- [x] Aplicar rate/error handling genérico y auditoría sin datos sensibles.

## TSK-40.03: Firmware productivo

Archivo único: `docs/esp32-qr-reader/scanner-relay-prod.ino`.

- [x] Eliminar API key compartida y generar/guardar una clave por placa en NVS separado.
- [x] Conservarla en NVS y usarla en anuncio y operación, sin mostrarla por Serial/portal.
- [x] Mantener QR, USB, relé, GPIO4, watchdog, heartbeat y command queue.

## TSK-40.04: Panel y compatibilidad

- [x] Formulario Fábrica con chip informativo, etiqueta y pack opcional; enviar claim directo por id.
- [x] No mostrar clave después del claim.
- [ ] Validar `device_mismatch` donde exista binding sin romper legacy.

## TSK-40.05: Tests y regresión

- [x] Tests unitarios RED/GREEN por tarea pequeña y BLOCK 31 HTTP con claves dinámicas.
- [ ] Ejecutar runner completo, PHP lint, `bash -n` y `git diff --check`.

## TSK-40.06: Consumir el registro de fábrica al reclamar
**Trazabilidad**: RF-40.4.1, RF-40.4.2
**Archivos**: `api/src/Infrastructure/Persistence/FactoryDeviceRepository.php`
- [x] En una transacción crear/vincular RPI y cliente, auditar y borrar al final `factory_devices`.
- [x] Mantener audit log, RPI y cliente; cualquier conflicto hace rollback.
**Verificación**: BD confirma ausencia de fila y permanencia de RPI, cliente y auditoría.

## TSK-40.07: Anuncio lógico CLAIMED tras consumo
**Trazabilidad**: RF-40.4.3–RF-40.4.5
**Archivos**: `api/src/Infrastructure/Persistence/FactoryDeviceRepository.php`, `api/tests/Unit/FactoryDeviceTest.php`, `api/bin/run-tests.sh`
- [x] Resolver RPI existente antes de crear `PENDING` y devolver metadatos efímeros `CLAIMED`.
- [x] Rechazar credencial incompatible sin efectos laterales.
- [x] Añadir regresiones unitarias y HTTP para repetición posterior y ausencia de fila.
**Verificación**: `cd /root/cerraduras/api && bash bin/run-tests.sh` termina con 0 failures.

## TSK-40.08: Anuncio terminal ante credencial rechazada y recovery
**Trazabilidad**: RF-40.4.4, RF-40.4.5
**Archivos**: `docs/esp32-qr-reader/scanner-relay-prod*.ino`, `api/tests/Unit/FactoryDeviceTest.php`, `docs/ops.md`
- [x] Detener el anuncio ante un 4xx terminal (salvo 429) en vez de reintentar cada 30 s.
- [x] Cubrir en tests unitarios la existencia de la rama terminal en el firmware canónico.
- [x] Documentar el procedimiento manual de re-enrolado (liberar binding, borrar NVS, reprovisionar, reclamar).
**Verificación**: `bash bin/run-tests.sh` con 0 failures y `docs/ops.md` con el procedimiento.

## TSK-40.10: Sketch de diagnóstico del relé (barrido de excitación)
**Trazabilidad**: hardware/relé 12 V (docs/hardware/esp32-relay-wiring.md)
**Archivos**: `docs/esp32-qr-reader/test-relay-sweep.ino`
- [x] Barrido automático LOW/HIGH/FLOAT en GPIO16 (3 s por estado) para ver si el relé conmuta.
- [x] Instrucciones y checklist (12 V, GND común, jumper) impresas por Serial.
**Verificación**: manual en placa; no entra en `api/bin/run-tests.sh` (sketch de diagnóstico).

## TSK-40.12: Verificación del relé recuperado (apertura cada 5 s)
**Trazabilidad**: hardware/relé 12 V (docs/hardware/esp32-relay-wiring.md)
**Archivos**: `docs/esp32-qr-reader/test-relay-open-5s.ino`
- [x] Pulso de apertura LOW (2 s) cada 5 s, reposo FLOAT (ACTIVE-LOW tri-state).
- [x] Esperado: clic firme al abrir/cerrar sin zumbido.
**Verificación**: manual en placa; no entra en `api/bin/run-tests.sh` (sketch de diagnóstico).

## TSK-40.11: Adaptar el robusto al relé recuperado (ACTIVE-LOW tri-state)
**Trazabilidad**: hardware/relé 12 V (docs/hardware/esp32-relay-wiring.md)
**Archivos**: `docs/esp32-qr-reader/scanner-relay-prod-12v-robusto.ino`, `api/tests/Unit/FactoryDeviceTest.php`
- [x] `#define RELAY_ACTIVE_LOW 1`: `relayOn()=OUTPUT+LOW`, `relayOff()=INPUT` (FLOAT).
- [x] `checkLock()` con polaridad correcta y vuelta a FLOAT.
- [x] `#else` conserva el módulo ACTIVE-HIGH original (idle LOW).
- [x] Aserción unitaria sobre la polaridad del robusto.
**Verificación**: `bash bin/run-tests.sh` con 0 failures nuevos; clic firme en QR válido y sin zumbido.

## TSK — Calibración de sensor de presencia (RF-41)

**Trazabilidad**: RF-41.1–RF-41.7 · CR-presence-calibrate
**Archivos**: `api/public/index.php`, `api/public/dashboard.html`, `.specs/specs/*.md`
- [x] Helper `resolvePresenceDeviceForRoom()`: resuelve el dispositivo `PRESENCE` de la habitación vía pack.
- [x] Helper `persistPresenceCalibration()`: guarda snapshot en `devices.meta_json.calibration` fusionando el meta.
- [x] `GET /dashboard-api/presence-calibrate/status` (RF-41.3/RF-41.4): lee DP, modo OFF y presencia efectiva.
- [x] `POST /dashboard-api/presence-calibrate/set` (RF-41.1/RF-41.2/RF-41.5): escribe DP y persiste por habitación; sin inyección en dominio.
- [x] Frontend `dashboard.html`: entrada clicable sobre el sensor del croquis SVG + modal `#cal-modal` con slider de radio y sensibilidad, insignia en vivo verde/roja, estados offline/OFF/error, cooldown de cuota Tuya (RF-41.6) y guardas (RF-41.7).
**Verificación**: `php -l` y `node --check` del JS del panel; manual contra `/dashboard?room=<con sensor>` (validar badge al entrar/salir y persistencia al reabrir).

---

# Fase 30: Refactor canónico pack (F30) — eliminar `devices.room_id`

**Objetivo**: dejar SOLO el modelo `device → pack → room`. Un dispositivo pertenece a
un pack (`devices.pack_id`) y la habitación se resuelve SIEMPRE vía `rooms.pack_id`;
se elimina la asociación directa dispositivo→habitación (columna `devices.room_id` y
`Device::$roomId`), que era un residuo legacy que generaba ambigüedad y conflictos.

**Trazabilidad**: RF-16/RF-39 (packs) · corrección de incoherencias del modelo
**Estado**: completada

- [x] Migración `api/migrations/0102_remove_devices_room_id.sql`: sanea `room_id` legacy,
      `DROP FOREIGN KEY fk_devices_room`, `DROP INDEX uniq_devices_room_kind`, `DROP COLUMN room_id`.
- [x] `Device.php`: eliminar propiedad/campo `$roomId`, parámetro constructor y clave `room_id` de `toArray()`.
- [x] `DeviceRepository.php`: quitar `room_id` de todos los `SELECT` y de `hydrate()`; `findIdentified()` resuelve la room vía pack; doc canónica.
- [x] `DeviceRepositoryInterface.php`: doc `resolveRoomId` canónica (device→pack→room).
- [x] Fallbacks legacy eliminados (resolución de room SOLO por pack):
      `DeviceService::findRoomIdForRpiExternalId`, `DeviceService::identify`,
      `QrValidateService::verifyDevice`, `TuyaSensorIngress::normalize`,
      `SwitchService::turnByPack` (ahora usa `rooms->findByPackId`).
- [x] `HealthController` (deep health batería): JOIN por `pack_id` en vez de `d.room_id`.
- [x] `DeviceController::register`: registro canónico por `pack_id` (se retira el fallback `room_id`).
- [x] `DeviceController::create` (`POST /rooms/{id}/devices`): crea el device en el **pack** de la room (nuevo `DeviceService::createInRoom`); si la room no tiene pack → 422 `room_has_no_pack`.
- [x] `FactoryDeviceRepository.php`: el INSERT de claim crea el RPI con `pack_id` (sin `room_id`).
- [x] `index.php` `GET /dashboard-api/pack-detail`: corregido el bloque con `$rows`/`$roomId` indefinidos (consulta por `pack_id`).
- [x] Frontend `panel/index.html`: `loadDevices()` no depende de `device.room_id` (unassigned → room null).
- [x] `bin/register-devices.php`: CSV `external_id,pack_code`; registra con `pack_id` resolviendo `/api/v1/device-packs`.
- [x] Tests unitarios adaptados al modelo canónico (fakes re-keyeados por pack): `SwitchServiceTest`, `DeviceIdentifyTest`, `QrValidateServiceTest`, `ChipBatteryTest`, `FactoryDeviceTest`.
- [x] Regresión unitaria: todos los `api/tests/Unit/*.php` en verde (excepto `WorkerSessionTest` que requiere `.env`/BD en el worktree).

**Nota operacional**: bajo el modelo canónico "mover un dispositivo de habitación" ya no
existe como concepto: se mueve de pack (`PATCH /api/v1/devices/{id}` con `pack_id`), y es el
pack quien determina la habitación. Esto evita estados incoherentes (device con `room_id`
pero `rooms.pack_id` distinto) y es la base para eliminar el fallback legacy en F30.

## F39 — Estado verídico de dispositivos (RF-42)

- [x] Migración `0103_online_probe_columns.sql`: `devices.online_state` + `devices.online_probed_at`.
- [x] Helpers backend en `index.php`: clasificación ESP32 vs Tuya cloud, `probeTuyaOnlineOnce` (sonda real y persistencia), `resolveDeviceOnlineState`.
- [x] `GET /dashboard-api/device-status`: estado de 3 valores (online/offline/unknown) por origen; nunca online sin señal real; expone `state`, `tuya_cloud`, sonda y conteos.
- [x] `POST /dashboard-api/ping-all-devices`: sonda Tuya real solo con `verify_tuya:true`; sin flag Tuya = `unknown` sin cuota; SCANNER/LOCK = pull; RPI = heartbeat. Ya no devuelve `online:true` ciego.
- [x] `assign-and-reset`: reutiliza la sonda real (persiste online_state).
- [x] `SwitchService`: elimina el refresco de `last_seen` por comando cloud "aceptado" (falso online).
- [x] Frontend `/dashboard`: auto-recheck 10 s excluye Tuya cloud; carga + botón "Comprobar" envían `verify_tuya:true`; render 3 estados; indicador pack con "sin verificar".
- [x] CRM `/panel`: detalle de habitación muestra estado real de dispositivos del pack.
- [x] Tests: BLOCK 30 en `run-tests.sh` (contrato device-status + ping sin cuota). Trazabilidad RF-42.
- [x] Docs: requisitos (RF-42), diseño, AGENTS.md (F39).

---

# Fase 41 — Tareas: Robustez del pipeline de sensores y coreografía

**Objetivo**: eliminar la pérdida de escrituras del estado IoT por habitación (RC-1), fijar el
orden temporal e idempotencia real de eventos (RC-2), corregir la coreografía de entrada/salida
del panel (RC-3/RC-6), desactivar el poller por estado de dominio (RC-5) y dejar la infra de
workers en instancia única y observable (RC-4).

**Trazabilidad global**: RF-43…RF-49 · `requirements.md` §Fase 41 · `design.md` §1–§12 ·
`contracts.md` §1–§9.

**Regla de cierre AGENTS.md**: la fase NO se cierra hasta que
`cd /root/cerraduras/api && bash bin/run-tests.sh` termine con **0 failures**.

## Convenciones

- IDs `TSK-F41-<n>`.
- **Tests unitarios PHP**: `api/tests/Unit/<Nombre>Test.php`, script plano con `pass()`/`fail()`
  (se autodescubren en **BLOCK 1**).
- **Tests unitarios JS**: `api/tests/Unit/<nombre>.test.js`, Node plano (sin framework),
  exit code `0` = OK. No hay runner JS: se invocan explícitamente desde `run-tests.sh`.
- **Tests HTTP**: nuevo **BLOCK 33** en `api/bin/run-tests.sh` (último bloque existente:
  BLOCK 32 — F43 Sensor 24G V3). No quedan placeholders, el bloque se inserta antes del
  `RESUMEN`, al final del fichero.
- **Claves API**: siempre desde `api/seeds/dev_api_keys.txt` (`ADMIN-CLI`, `SIM-CLIENT`,
  `RPI-DEV`, `VB6-MAIN`, `TUYA-BRIDGE`); nunca hardcodear. Usar `--idem "f41-<caso>-$RANDOM"`
  en los POST que lo requieran.
- Tests stateful: comprobar estado de BD y `skip` con mensaje explicativo si no se cumple.

## Orden de ejecución y dependencias

```
F41a (tests RED) → F41b (migración/modelos) → F41c (atomicidad) → F41d (orden/dedup)
   → F41e (regla de salida + reset + /live) → F41f (poller) → F41g (panel)
   → F41h (infra) → F41i (HTTP/regresión) → F41j (cierre)
```

---

## F41a: Especificación / tests primero (TDD puro)

> Se escribe el test y se observa fallar (RED) **antes** de tocar dominio. Los tests de esta
> subsección quedan en rojo hasta que las implementaciones de F41b–F41e los pongan en verde;
> es el estado esperado mientras la fase está abierta.

### TSK-F41-01: Test unitario de orden y deduplicación (`decide()`)

**Objetivo**: fijar por contrato el comportamiento de la decisión de aplicación de eventos
(duplicado / atrasado / noop / aplicar) y de la identidad lógica (fingerprint).
**Trazabilidad**: RF-44.1, RF-44.2, RF-44.3 · `contracts.md` §2.
**Archivos**:
- `api/tests/Unit/SensorEventDecisionTest.php` (nuevo).

**Dependencias**: ninguna (es el primer test de la fase).
**Contenido del test**:
- [ ] Fingerprint = `sha1(room_id|sensor|value|segundo)`; mismo hecho con `t` distinto en el
      mismo segundo ⇒ `duplicate`; `OPEN` vs `CLOSED` en el mismo segundo ⇒ no colisionan.
- [ ] `occurred_at` anterior al último aplicado del mismo sensor ⇒ `stale`.
- [ ] Mismo instante y mismo valor ⇒ `duplicate`.
- [ ] Mismo valor vigente ⇒ `noop`.
- [ ] Caso nuevo ⇒ `apply`.
- [ ] El evento bruto se devuelve/registra siempre (aplicado o descartado).

**Criterio de aceptación**: el test existe, **falla** por método/clase aún inexistente (RED) y
cubre los 5 casos; al implementarse TSK-F41-07 pasa a verde sin modificar el test.
**Test propio**: unitario PHP (RED) — autodescubierto en BLOCK 1.

---

### TSK-F41-02: Test unitario de la regla de salida con ciclo acreditado

**Objetivo**: fijar la nueva semántica de `ExitRuleEvaluator` (precondición de ciclo de puerta
acreditado + `entry_confirmed_at` + gap) y **actualizar los tests existentes** que fijan la
semántica antigua.
**Trazabilidad**: RF-47.1, RF-47.2, RF-47.3, RF-47.4 · `contracts.md` §1, §3.
**Archivos**:
- `api/tests/Unit/ExitRuleEvaluatorTest.php` (modificar/extender).

**Dependencias**: TSK-F41-01 (convenciones de helpers de test).
**Contenido del test**:
- [ ] OpenSinClose (hay `last_open_at`, no `last_close_at`) ⇒ no dispara.
- [ ] Close sin ciclo (`last_close_at < last_open_at`) ⇒ no dispara.
- [ ] Sin `entry_confirmed_at` (stay null o fecha null) ⇒ no dispara.
- [ ] `last_open_at <= entry_confirmed_at` (sin nueva apertura desde dentro) ⇒ no dispara.
- [ ] Ciclo completo + ABSENT + gap cumplido ⇒ dispara.
- [ ] Ciclo completo + ABSENT + gap **no** cumplido ⇒ no dispara.
- [ ] `door_state=OPEN` con ciclo acreditado ⇒ **dispara** (ya no depende del estado actual).
- [ ] Cierre con antigüedad > `DOOR_CYCLE_MAX_S` (300 s) ⇒ no dispara.
- [ ] Reapertura / reaparece `PRESENT` ⇒ cancela (`last_absent_since = null`) ⇒ no dispara.
- [ ] Actualizar los casos existentes que asumían `DOOR_CLOSE_WINDOW_S=60` y «door OPEN ⇒ no
      fire» (T1b, T2, T3, T5, T6) a la nueva semántica, dejando traza en el propio test.

**Criterio de aceptación**: el test fija los 9 comportamientos y **falla** con la implementación
actual (RED); al implementarse TSK-F41-08 pasa a verde.
**Test propio**: unitario PHP (RED) — BLOCK 1.

---

## F41b: Migración y modelos

### TSK-F41-03: Migración `0108` + hidratación de modelos

**Objetivo**: crear el esquema de orden/dedup y consolidación de entrada, y exponerlo en los
modelos/repositorios.
**Trazabilidad**: RF-43, RF-44, RF-46, RF-47 · `contracts.md` §1.
**Archivos**:
- `api/migrations/0108_sensor_event_ordering.sql` (nuevo)
- `api/src/Domain/Presence/IotSession.php`
- `api/src/Domain/Presence/PresenceEvent.php`
- `api/src/Domain/Stays/Stay.php`
- `api/src/Domain/Presence/IotSessionRepository.php`
- `api/src/Domain/Presence/PresenceEventRepository.php`
- `api/src/Domain/Stays/StayRepository.php`

**Dependencias**: TSK-F41-02.
**Contenido**:
- [ ] Aplicar el DDL exacto de `contracts.md` §1.1 (4 columnas en `iot_sessions`, 3 + `UNIQUE`
      + índice en `presence_events`, 1 en `stays`), aditivo y nullable.
- [ ] Añadir los campos a `IotSession` (constructor + `toArray()`), `PresenceEvent`
      (`fingerprint`, `applied`, `discardReason`) y `Stay` (`entryConfirmedAt`).
- [ ] Hidratar las columnas nuevas en los `SELECT` y en `hydrate()` correspondientes.
- [ ] `php bin/migrate.php` marca `0108` como aplicada (idempotente en re-ejecución).

**Criterio de aceptación**: `php bin/db-check.php` conecta; `DESCRIBE` de las 3 tablas muestra
las columnas con tipos/nullables correctos; un `fetch` de una fila de prueba devuelve los campos
nuevos (o `null`) sin errores.
**Test propio**: verificación de migración vía BLOCK 2 (schema) + caso en TSK-F41-18.

---

## F41c: Atomicidad (RF-43)

### TSK-F41-04: Repositorio con lock de fila y escrituras por columna

**Objetivo**: dotar al repositorio de las primitivas de escritura atómica.
**Trazabilidad**: RF-43.1, RF-43.2 · `contracts.md` §7 · `design.md` §1.2.
**Archivos**:
- `api/src/Domain/Presence/IotSessionRepositoryInterface.php`
- `api/src/Domain/Presence/IotSessionRepository.php`
- `api/tests/Unit/AbsenceTimerTest.php` (fakes)
- `api/tests/Unit/IotSessionServiceTest.php` (fakes)
- `api/tests/Unit/ExitRuleEvaluatorTest.php` (fakes)

**Dependencias**: TSK-F41-03.
**Contenido**:
- [ ] `lockByRoomId()`: `INSERT … ON DUPLICATE KEY UPDATE id=id` + `SELECT … FOR UPDATE` dentro
      de la transacción abierta.
- [ ] `updateState()`: `UPDATE` solo de las columnas de estado por `id`.
- [ ] `markExitEvaluated()`: update condicional que devuelve `false` si ya estaba marcado.
- [ ] Actualizar **todos** los fakes de test que implementan la interfaz (romperá BLOCK 1 si no).

**Criterio de aceptación**: BLOCK 1 en verde tras adaptar los fakes; `lockByRoomId()` lanza si
no hay transacción activa (guard); `markExitEvaluated()` es idempotente.
**Test propio**: unitario PHP (fakes) + concurrencia real en TSK-F41-18.

---

### TSK-F41-05: `processEvent()` atómico con transacción y efectos post-commit

**Objetivo**: convertir el ciclo leer-modificar-escribir en atómico, sin I/O externo bajo lock.
**Trazabilidad**: RF-43.1, RF-43.2, RF-43.3 · `design.md` §1.3, §1.4.
**Archivos**:
- `api/src/Domain/Presence/IotSessionService.php`

**Dependencias**: TSK-F41-04.
**Contenido**:
- [ ] Estructura `audit (fuera de tx) → beginTransaction → lockByRoomId → mutate → updateState
      → commit → efectos post-commit`.
- [ ] Reintentos acotados (3) con backoff + jitter ante deadlock (`1213`) o lock wait timeout
      (`1205`); rollback antes de reintentar.
- [ ] Mover `switchService->turnOn/Off`, gateway `lock` y detección de anomalías **fuera** del
      lock (post-commit).
- [ ] Conservar la firma pública `processEvent(array $event, string $correlationId): array` y su
      retorno `{accepted, derived_state}` (contrato interno, `contracts.md` §7).

**Criterio de aceptación**: BLOCK 1 en verde; dos `processEvent()` concurrentes de la misma
habitación no se pisan (cubierto en TSK-F41-18); no hay llamadas a Tuya/gateway con la fila
bloqueada (revisión de código + trazas).
**Test propio**: unitario existente (`IotSessionServiceTest`) adaptado + HTTP concurrencia.

---

### TSK-F41-06: `exit-scan` usa el camino idempotente sin reescribir sensores

**Objetivo**: que el worker de salida no compita en escritura con el webhook de puerta.
**Trazabilidad**: RF-48.3, RF-43.2, RF-47.4 · `design.md` §3.3, §7.1.
**Archivos**:
- `api/src/Domain/Presence/ExitActionService.php` (`executeIfPending()`)
- `api/bin/exit-scan.php`

**Dependencias**: TSK-F41-04, TSK-F41-08.
**Contenido**:
- [ ] `executeIfPending(roomId, correlationId)`: nueva transacción, re-lock de sesión + stay,
      re-validación de la regla, `markExitEvaluated()` condicional y solo entonces efectos.
- [ ] `exit-scan.php` llama a `executeIfPending()`; **elimina** cualquier llamada a
      `upsert()`/`updateState()` de estado de sensores.
- [ ] Conservar `tick=5s`, `SIGTERM`/`SIGINT` y `PdoFactory::ping()`.

**Criterio de aceptación**: `exit-scan.php` no contiene llamadas que escriban
`door_state`/`presence_state`; dos ejecuciones concurrentes producen un único cierre de estancia
y una única transición de `stay`.
**Test propio**: cubierto por TSK-F41-18 (idempotencia de salida).

---

## F41d: Orden temporal e idempotencia (RF-44)

### TSK-F41-07: Fingerprint, auditoría de aplicación y `decide()`

**Objetivo**: aplicar eventos por orden temporal, descartar duplicados/atrasados/noop y auditar
siempre el evento bruto.
**Trazabilidad**: RF-44.1, RF-44.2, RF-44.3 · `contracts.md` §1, §2.
**Archivos**:
- `api/src/Domain/Presence/PresenceEventRepositoryInterface.php`
- `api/src/Domain/Presence/PresenceEventRepository.php`
- `api/src/Domain/Presence/IotSessionService.php`
- `api/src/Infrastructure/Gateways/Sensor/TuyaSensorIngress.php`
- `api/tests/Unit/SensorEventDecisionTest.php` (lo pone en verde)

**Dependencias**: TSK-F41-01 (test RED), TSK-F41-03, TSK-F41-05.
**Contenido**:
- [ ] `insertOrGet()`: calcula `event_fingerprint` y devuelve el evento existente ante `1062`
      (por fingerprint o `source_event_id`).
- [ ] `markAudit(id, applied, reason)`: rellena `applied`/`discard_reason`.
- [ ] Implementar `decide()` y `mutate()` según `design.md` §2.4, actualizando
      `last_<sensor>_event_at` y `last_<sensor>_value`.
- [ ] `TuyaSensorIngress`: conservar `source_event_id`, guardar `t` crudo en `meta_json.tuya_t`
      y calcular `occurred_at` truncado a segundo para el fingerprint.
- [ ] Garantizar que un descarte no muta estado y que el evento bruto queda persistido.

**Criterio de aceptación**: `php tests/Unit/SensorEventDecisionTest.php` → 0 failures; BLOCK 1 en
verde; un evento viejo no revierte un `CLOSED` nuevo (caso unitario).
**Test propio**: unitario PHP (TSK-F41-01 en verde).

---

## F41e: Regla de salida, reset y exposición (RF-47)

### TSK-F41-08: `entry_confirmed_at` y regla de salida con ciclo acreditado

**Objetivo**: implementar la precondición de entrada confirmada y la regla sin depender del
estado actual de puerta, con cota y cancelación.
**Trazabilidad**: RF-47.1…RF-47.4 · `contracts.md` §1, §3.
**Archivos**:
- `api/src/Domain/Presence/ExitRuleEvaluator.php`
- `api/src/Domain/Presence/IotSessionService.php` (consolidación al `CLOSED`)
- `api/src/Domain/Stays/StayRepository.php` (`lockActiveForRoom`)
- `api/tests/Unit/ExitRuleEvaluatorTest.php` (lo pone en verde)

**Dependencias**: TSK-F41-02, TSK-F41-03, TSK-F41-05.
**Contenido**:
- [ ] Constante `DOOR_CYCLE_MAX_S = 300` (dominio, sin config externa).
- [ ] `evaluate()`: exige `entry_confirmed_at`, `last_open_at > entry_confirmed_at`, ciclo
      `last_close_at >= last_open_at`, cota `now - last_close_at <= 300`, `ABSENT` + gap.
- [ ] En `mutate()` de `CLOSED`: fijar `stays.entry_confirmed_at` si hay presencia vista
      durante la apertura (`presence_state=PRESENT` o `last_presence_value=PRESENT` con
      `last_presence_event_at >= last_open_at`).
- [ ] Cancelación: `PRESENT` limpia `last_absent_since` (ya en `mutate()`).

**Criterio de aceptación**: `php tests/Unit/ExitRuleEvaluatorTest.php` → 0 failures; BLOCK 1 en
verde.
**Test propio**: unitario PHP (TSK-F41-02 en verde).

---

### TSK-F41-09: Reset de habitación limpia todas las marcas

**Objetivo**: que un reset deje la habitación lista para una secuencia nueva.
**Trazabilidad**: RF-47.5 · `contracts.md` §6.
**Archivos**:
- `api/src/Http/Controllers/QrTestController.php`

**Dependencias**: TSK-F41-03.
**Contenido**:
- [ ] En `roomsReset()`, añadir `last_close_at`, `last_door_event_at`,
      `last_presence_event_at`, `last_door_value`, `last_presence_value` al `ON DUPLICATE KEY
      UPDATE` (además de los ya limpiados).
- [ ] No borrar `presence_events` (auditoría inmutable); no cambiar la forma de la respuesta.

**Criterio de aceptación**: tras reset, `SELECT` de la sesión devuelve todas las marcas en
`NULL` salvo `door_state='CLOSED'`/`presence_state='ABSENT'`; una apertura+cierre posterior se
registra y acredita un ciclo nuevo.
**Test propio**: HTTP en TSK-F41-18.

---

### TSK-F41-10: `/live` y SSE `state` con campos nuevos y `exit_deadline` coherente

**Objetivo**: exponer los campos nuevos y la semántica de `exit_deadline` formalizada.
**Trazabilidad**: RF-46, RF-47 · `contracts.md` §3.
**Archivos**:
- `api/src/Http/Controllers/RoomLiveController.php`
- `api/src/Http/Controllers/EventStreamController.php`

**Dependencias**: TSK-F41-03, TSK-F41-08.
**Contenido**:
- [ ] `iot_session`: `last_door_event_at`, `last_presence_event_at`, `last_door_value`,
      `last_presence_value`.
- [ ] `active_stay`: `entry_confirmed_at`.
- [ ] `exit_deadline`: emitir solo con `presence_state=ABSENT` + ciclo acreditado + `door_state=CLOSED`;
      `null` si la puerta se reabre o reaparece presencia.
- [ ] Mantener intactos el resto de campos y `gap_seconds`.

**Criterio de aceptación**: `GET /api/v1/rooms/1/live` incluye los 5 campos nuevos (JSON válido);
`fetchFullState()` de SSE devuelve el mismo payload; `exit_deadline` es `null` con puerta abierta
o presencia.
**Test propio**: HTTP en TSK-F41-18.

---

## F41f: Poller de presencia (RF-45)

### TSK-F41-11: `isCaptureWindow()` por estado de dominio

**Objetivo**: decidir la captura con el estado de dominio del snapshot, sin banderas pegajosas.
**Trazabilidad**: RF-45.1, RF-45.2 · `contracts.md` §7 · `design.md` §4.
**Archivos**:
- `api/bin/tuya-presence-poller.js`

**Dependencias**: TSK-F41-10.
**Contenido**:
- [ ] Paradas: `inside` (OCCUPIED + PRESENT + CLOSED + `entry_confirmed_at`) y `empty`
      (sin stay + ABSENT + sin deadline).
- [ ] Capturas: `door=OPEN`, `exit_deadline` activo, `entryInProgress` (derivada de
      `qr_status` + `active_stay` + `iot_session`, `ENTRY_WINDOW_MS=90s` interno) y
      `verificationWindow` (`last_close_at` dentro de `gap+10s`).
- [ ] Eliminar `presenceConfirmed` u otras banderas pegajosas; usar solo el snapshot.
- [ ] Conservar throttle (5 s / 2 s con deadline) y backoff de cuota (10 min).

**Criterio de aceptación**: el log deja de llamar a Tuya con el huésped dentro o con la
habitación vacía; `node --check api/bin/tuya-presence-poller.js` OK.
**Test propio**: unitario JS en TSK-F41-12.

---

### TSK-F41-12: Watchdog de captura máxima + tests unitarios JS

**Objetivo**: evitar bucles infinitos de captura y fijar el gate con tests.
**Trazabilidad**: RF-45.3 · `design.md` §4.3, §4.4.
**Archivos**:
- `api/bin/tuya-presence-poller.js`
- `api/tests/Unit/presence-gate.test.js` (nuevo)

**Dependencias**: TSK-F41-11.
**Contenido**:
- [ ] `CAPTURE_MAX_MS=120000`, `CAPTURE_COOLDOWN_MS=30000`; al superar el máximo: log de
      diagnóstico, parar y cooldown. Un cambio de `door` rearma.
- [ ] Exportar `isCaptureWindow()`/`nextCaptureState()` para test (módulo Node).
- [ ] Test JS: `inside`, `empty`, `OPEN`, `deadline`, `entryInProgress`,
      `verificationWindow`, watchdog dispara a los 120 s, cooldown, rearme por cambio de puerta.
- [ ] Invocar `node api/tests/Unit/presence-gate.test.js` desde `run-tests.sh` (BLOCK 33),
      mapeando su exit code a `pass`/`fail`.

**Criterio de aceptación**: `node tests/Unit/presence-gate.test.js` exit `0`; el runner lo
reporta como un PASS más.
**Test propio**: unitario JS (nuevo).

---

## F41g: Máquina de estados del panel (RF-46 / RF-49)

### TSK-F41-13: `deriveChoreography()` pura por episodios (T1–T18)

**Objetivo**: reemplazar la derivación acoplada por una función pura de episodios, sin bandera
pegajosa.
**Trazabilidad**: RF-46.1, RF-46.2, RF-46.3, RF-47.3 · `design.md` §5.
**Archivos**:
- `api/public/dashboard.html`
- `api/tests/Unit/choreography.test.js` (nuevo, recomendado)

**Dependencias**: TSK-F41-10.
**Contenido**:
- [ ] Implementar `deriveChoreography(snapshot, episodes, now)` pura (sin `Date.now()` ni DOM).
- [ ] Estados lógicos y mapeo a claves UI existentes; tiempo de umbral (`EN_UMBRAL`) con puerta
      abierta y consolidación `DENTRO` al cerrar con `entry_confirmed_at`/presencia vista.
- [ ] Sustituir `_presenceDetectedDuringOpen` por `entryEpisode.presenceSeenWhileOpen`
      (reiniciado al consolidar y al cambiar de `stayId`).
- [ ] Distinguir entrada/salida con `entry_confirmed_at` + `last_open_at > entry_confirmed_at`,
      no con la ventana QR de 120 s.
- [ ] `processLiveData()` solo invoca la función y aplica `episodeUpdates`.
- [ ] Cubrir T1–T18 de `design.md` §5.3 con tests de la función pura.

**Criterio de aceptación**: test JS de coreografía exit `0`; en el panel, tras QR + OPEN el
avatar queda en umbral y al cerrar pasa a dentro; una apertura tras entrada confirmada muestra
`POSIBLE_SALIDA` y nunca un salto directo QR→dentro.
**Test propio**: unitario JS (función pura).

---

### TSK-F41-14: Watchdog SSE y conteo por temporizador local

**Objetivo**: detectar silencio del stream y resincronizar; mostrar el conteo de forma fiable.
**Trazabilidad**: RF-49.1, RF-49.2, RF-49.3 · `contracts.md` §4 · `design.md` §6.
**Archivos**:
- `api/public/dashboard.html`

**Dependencias**: TSK-F41-13, TSK-F41-15.
**Contenido**:
- [ ] `_lastSseEventAt` actualizado en `connected`, `state` y `ping`; watchdog (1 s) que
      resincroniza `/live` tras >5 s de silencio (pestaña visible) y fuerza `connectSSE()` a
      los >15 s; throttle para no repetir fetch.
- [ ] `updateCountdown()` en `setInterval(250 ms)` mientras haya `exit_deadline`; ocultar si no
      hay deadline / presencia / `door=CLOSED` / estancia `OCCUPIED`; a 0 → `resyncLive()`.
- [ ] Trazabilidad de transiciones de coreografía bajo flag `DEBUG_CHOREO`.

**Criterio de aceptación**: con el stream vivo pero sin `state`, el panel se resincroniza en
≤ ~6 s; el conteo avanza en cliente aunque no lleguen eventos y desaparece al cancelarse.
**Test propio**: manual (worktree/webapp) + cobertura parcial del test puro de coreografía.

---

### TSK-F41-15: Evento SSE `ping` en backend

**Objetivo**: emitir una señal de vida nombrada cada ~5 s.
**Trazabilidad**: RF-49.1 · `contracts.md` §4.
**Archivos**:
- `api/src/Http/Controllers/EventStreamController.php`

**Dependencias**: ninguna adicional.
**Contenido**:
- [ ] Emitir `event: ping` con `data: {"room_id":N,"ts":"<ISO-8601Z>"}` cada ~5 s.
- [ ] Conservar el comentario `keepalive` cada 15 s y los eventos `connected`/`state`/`close`.

**Criterio de aceptación**: `curl -N` al stream muestra `event: ping` con el payload esperado y
sin alterar `state`.
**Test propio**: HTTP/SSE en TSK-F41-18.

---

## F41h: Infraestructura de workers (RF-48)

### TSK-F41-16: `stop-all.sh`/`start-all.sh` deterministas e instancia única

**Objetivo**: eliminar wrappers huérfanos y garantizar una instancia por worker.
**Trazabilidad**: RF-48.1, RF-48.4 · `design.md` §7.1.
**Archivos**:
- `stop-all.sh` (nuevo)
- `start-all.sh`

**Dependencias**: TSK-F41-06.
**Contenido**:
- [ ] `stop-all.sh`: matar primero los wrappers (`bash -c … bin/<worker>`), después los hijos
      (`php bin/<worker>.php`, `node …`), espera acotada y escalado `TERM → KILL`.
- [ ] `start-all.sh` invoca `stop-all.sh` al inicio; lanza cada worker con `setsid` y PID file
      en `api/run/<worker>.pid`; si el PID vive, no relanza.
- [ ] Incluir `exit-scan`, `overstay-scan`, `outbox-worker`, `anomaly-scanner`,
      `presence-poller-manager` y `pulsar-consumer`.
- [ ] Documentar en el propio script el patrón de parada (sin `reset --hard` ni comandos
      destructivos de git).

**Criterio de aceptación**: dos ejecuciones seguidas de `start-all.sh` dejan exactamente una
instancia por worker (`pgrep -fc`); tras `stop-all.sh` no quedan procesos.
**Test propio**: verificación manual + `instances` en TSK-F41-18.

---

### TSK-F41-17: `system-status` ampliado (6 workers, `instances`/`healthy`/`degraded`)

**Objetivo**: exponer instancias y salud de los workers.
**Trazabilidad**: RF-48.2 · `contracts.md` §5.
**Archivos**:
- `api/public/index.php`

**Dependencias**: TSK-F41-16.
**Contenido**:
- [ ] Ampliar a las 6 claves: `exit-scan`, `overstay-scan`, `outbox-worker`,
      `anomaly-scanner`, `presence-poller-manager`, `pulsar-consumer`.
- [ ] Campos: `label`, `online`, `pid`, `expected=1`, `instances`, `pids` (`[]` si no hay),
      `healthy = instances === expected`, `degraded = instances > expected`.
- [ ] Conservar el frontend existente: `renderSystemStatus()` usa `label`/`online` (sigue
      funcionando).

**Criterio de aceptación**: la respuesta JSON contiene las 6 claves y los 8 campos; con 0
instancias `pids=[]`, `online=false`, `healthy=false`; con 1, `healthy=true`.
**Test propio**: HTTP en TSK-F41-18.

---

## F41i: Tests HTTP / regresión

### TSK-F41-18: BLOCK 33 — escenarios de coreografía, concurrencia y contratos

**Objetivo**: cubrir de extremo a extremo la fase en el runner acumulativo.
**Trazabilidad**: RF-43…RF-49 · `contracts.md` §3, §4, §5, §6.
**Archivos**:
- `api/bin/run-tests.sh` (nuevo BLOCK 33, antes del `RESUMEN`)

**Dependencias**: TSK-F41-12, TSK-F41-17 (y por transitividad todas las anteriores).
**Contenido** (usar `/sim/rooms/1/{door,presence}` con `SIM-CLIENT`, `ADMIN-CLI` para panel,
claves de `seeds/dev_api_keys.txt` y `--idem`):
- [ ] Invocación JS: `node tests/Unit/presence-gate.test.js` mapeada a `pass`/`fail`.
- [ ] **Entrada umbral→dentro**: reset → QR/pack → `door OPEN` → `presence PRESENT` →
      `GET /live` (avatar/estado `EN_UMBRAL`, `last_open_at`/`last_presence_event_at`) →
      `door CLOSED` → `GET /live` (`entry_confirmed_at` no nulo, estado dentro).
- [ ] **Apertura+cierre con presencia**: dentro con PRESENT y `door CLOSED` ⇒ `exit_deadline=null`.
- [ ] **Sensores dentro**: con el huésped dentro, `door OPEN` y `door CLOSED` se registran
      (`last_door_event_at` cambia y `last_door_value` = valor enviado) — antes no ocurría.
- [ ] **Salida con conteo**: `door OPEN` → `door CLOSED` → `presence ABSENT` ⇒ `exit_deadline`
      no nulo; esperar el gap ⇒ estancia `EXITED`, `room FREE`, (luz off best-effort).
- [ ] **Reaparición cancela**: misma secuencia pero `presence PRESENT` antes del gap ⇒
      `exit_deadline=null` y estancia `OCCUPIED`.
- [ ] **Concurrencia (RC-1)**: dos `POST /sim/rooms/1/door` **simultáneos** (OPEN y CLOSED,
      lanzados en background con `curl … &` + `wait`) ⇒ `GET /live` final con
      `last_door_value=CLOSED` y `door_state=CLOSED` (no debe quedar OPEN).
- [ ] **Idempotencia de salida**: dos evaluaciones concurrentes ⇒ un solo cierre (un solo
      `exit_detected_at`/transición).
- [ ] **`/live` campos nuevos**: presencia de los 5 campos y tipo correcto.
- [ ] **`system-status`**: 6 claves, `expected=1`, `pids` array, `healthy`/`degraded` coherentes.
- [ ] **Reset limpia marcas**: tras reset, `last_close_at`, `last_door_event_at`,
      `last_presence_event_at`, `last_door_value`, `last_presence_value` a `null`.
- [ ] **SSE `ping`**: lectura con `curl -N --max-time 6` del stream contiene `event: ping`.
- [ ] Marcar `skip` con mensaje si la BD/estado no permite un caso stateful.

**Criterio de aceptación**: `bash bin/run-tests.sh` incluye BLOCK 33 y todos sus casos pasan
(0 failures) en una BD en el estado esperado.
**Test propio**: HTTP/integración (nuevo bloque).

---

## F41j: Cierre de fase

### TSK-F41-19: Regresión completa, documentación y log

**Objetivo**: cerrar la fase con evidencia.
**Trazabilidad**: AGENTS.md (tabla de fases y testing obligatorio).
**Archivos**:
- `AGENTS.md`
- `api/logs/test-results.log` (generado por el runner)
- `.specs/specs/tasks.md` (marcar las casillas de esta fase)

**Dependencias**: TSK-F41-18.
**Contenido**:
- [ ] Ejecutar `cd /root/cerraduras/api && bash bin/run-tests.sh` → **0 failures**.
- [ ] Actualizar la tabla de fases de `AGENTS.md`: añadir
      `| **F41 Robustez sensores + coreografía** | **BLOCK 33** | **Completado** |`.
- [ ] Confirmar que el bloque del runner (tabla de fases) refleja BLOCK 33.
- [ ] Registrar el resultado en `api/logs/test-results.log` (lo escribe el runner; verificar).
- [ ] Marcar `- [x]` en todas las tareas F41 al completarlas.

**Criterio de aceptación**: runner con `0 failures`; AGENTS.md y tasks.md actualizados; log con
la ejecución final.
**Test propio**: ejecución de regresión completa.

---

## Tabla resumen de tareas F41

| TSK | Título | RF | Archivos principales | Test |
|-----|--------|----|----------------------|------|
| F41-01 | Test orden/dedup `decide()` (RED) | RF-44 | `tests/Unit/SensorEventDecisionTest.php` | unit PHP |
| F41-02 | Test regla de salida + migrar tests viejos (RED) | RF-47 | `tests/Unit/ExitRuleEvaluatorTest.php` | unit PHP |
| F41-03 | Migración 0108 + hidratación | RF-43/44/46/47 | `migrations/0108_*`, `IotSession`, `PresenceEvent`, `Stay` + repos | BLOCK 2 |
| F41-04 | `lockByRoomId`/`updateState`/`markExitEvaluated` | RF-43 | `IotSessionRepository*` + fakes de test | unit PHP |
| F41-05 | `processEvent()` atómico + post-commit | RF-43 | `IotSessionService.php` | unit + HTTP |
| F41-06 | `exit-scan` idempotente sin escribir sensores | RF-43/47/48 | `ExitActionService.php`, `bin/exit-scan.php` | HTTP |
| F41-07 | Fingerprint + `decide()` + auditoría | RF-44 | `PresenceEventRepository*`, `TuyaSensorIngress.php` | unit PHP |
| F41-08 | `entry_confirmed_at` + ciclo acreditado | RF-47 | `ExitRuleEvaluator.php`, `StayRepository.php` | unit PHP |
| F41-09 | Reset limpia marcas | RF-47.5 | `QrTestController.php` | HTTP |
| F41-10 | `/live` + SSE campos nuevos y deadline | RF-46/47 | `RoomLiveController.php`, `EventStreamController.php` | HTTP |
| F41-11 | Gate del poller por dominio | RF-45 | `bin/tuya-presence-poller.js` | unit JS |
| F41-12 | Watchdog 120 s/30 s + tests JS | RF-45.3 | `tuya-presence-poller.js`, `tests/Unit/presence-gate.test.js` | unit JS |
| F41-13 | `deriveChoreography()` pura T1–T18 | RF-46/47 | `dashboard.html`, `tests/Unit/choreography.test.js` | unit JS |
| F41-14 | Watchdog SSE + conteo local | RF-49 | `dashboard.html` | manual |
| F41-15 | Evento SSE `ping` | RF-49 | `EventStreamController.php` | HTTP/SSE |
| F41-16 | `stop-all.sh`/`start-all.sh` + PID files | RF-48 | `start-all.sh`, `stop-all.sh` | manual |
| F41-17 | `system-status` ampliado | RF-48.2 | `public/index.php` | HTTP |
| F41-18 | BLOCK 33: coreografía, concurrencia, contratos | RF-43…49 | `bin/run-tests.sh` | HTTP |
| F41-19 | Cierre: regresión + docs + log | — | `AGENTS.md`, `logs/test-results.log` | regresión |

**Número de BLOCK elegido**: **BLOCK 33** (último existente: BLOCK 32 — F43 Sensor 24G V3; sin
placeholders pendientes; se inserta antes del `RESUMEN`).

---

## F42: Ventana de verificación de entrada (RF-46.4)

**Contexto**: al escanear un QR, abrir y cerrar la puerta sin que el radar haya detectado aún
presencia, el monigote volvía fuera (lector QR) y no había ventana de espera. Además,
`exit_deadline` se emitía sin `entry_confirmed_at`, mostrando un conteo de salida durante la
entrada.

### TSK-F42-01: `deriveChoreography()` — estado `VERIFICANDO_ENTRADA`

**Objetivo**: función pura con la ventana de entrada y `entryTimedOut`.
**Trazabilidad**: RF-46.4.1–46.4.5 · `design.md` §5.
**Archivos**: `api/public/assets/choreography.js`
**Contenido**:
- [x] `emptyEpisodes().entryTimedOut`; reset en `startEntry()`/`consolidateEntry()` y en OPEN.
- [x] Bloque `door == CLOSED` de entrada: ciclo acreditado + sin PRESENT + `now - last_close_at < gap`
      ⇒ `VERIFICANDO_ENTRADA`; al agotar ⇒ `entryTimedOut = true` ⇒ `ESPERANDO_APERTURA`.
- [x] T8 no consolida si `entryTimedOut` (la presencia tardía exige nueva apertura).
- [x] `LOGICAL_TO_UI.VERIFICANDO_ENTRADA`.

**Criterio de aceptación**: test JS de coreografía en verde (casos T-w1…T-w7).
**Test propio**: unitario JS.

### TSK-F42-02: Panel — umbral, `?` y conteo de entrada

**Objetivo**: render del nuevo estado y conteo anclado a `last_close_at`.
**Trazabilidad**: RF-46.4.1, RF-49.2.1/49.2.3 · `design.md` §5.
**Archivos**: `api/public/dashboard.html`
**Contenido**:
- [x] `STATES.VERIFICANDO_ENTRADA` (moni `WAITING`, `door:'closed'`, icono `❓`).
- [x] `applyState()`: `verifyingEntry` pinta el `?`.
- [x] `updateCountdown()`: modo entrada (`currentState === 'VERIFICANDO_ENTRADA'` + `CLOSED` +
      `OCCUPIED`), ancla `last_close_at + gap_seconds`, etiqueta "ventana entrada".
- [x] `updatePollingFrequency()`: `VERIFICANDO_ENTRADA` → 4 (captura rápida).
- [x] `updateSensorPanel()`: indicador "❓ entrada (Ns)".

**Criterio de aceptación**: el conteo avanza en cliente y desaparece al consolidar/expirar.
**Test propio**: manual (webapp) + cobertura de la función pura.

### TSK-F42-03: Backend — consolidación de entrada por presencia tardía

**Objetivo**: fijar `entry_confirmed_at` si el PRESENT llega tras el cierre dentro del gap.
**Trazabilidad**: RF-46.4.2 · `contracts.md` §1.2/§3.
**Archivos**: `api/src/Domain/Presence/IotSessionService.php`
**Contenido**:
- [x] En `SENSOR_PRESENCE`/`PRESENT`, con `door_state == CLOSED`, invocar
      `consolidateEntry(..., requireRecentClose: true)`.
- [x] `consolidateEntry()`: parámetros `?Room $room`, `bool $requireRecentClose`; exige cierre
      dentro de `resolveGapSeconds($room)`.
- [x] Con la puerta abierta NO consolida (el avatar espera en el umbral, RF-46.1.3).

**Criterio de aceptación**: unit tests PHP F42 en verde.
**Test propio**: unitario PHP (`IotSessionServiceTest.php`).

### TSK-F42-04: Backend — `exit_deadline` exige `entry_confirmed_at`

**Objetivo**: no emitir el conteo de salida en una entrada sin consolidar.
**Trazabilidad**: RF-46.4.5 · `contracts.md` §3.3.
**Archivos**: `api/src/Http/Controllers/RoomLiveController.php`,
`api/src/Http/Controllers/EventStreamController.php`
**Contenido**:
- [x] Añadir a la guarda de `exit_deadline`: `active_stay.entry_confirmed_at` no nulo.
- [x] Documentar la precondición en `contracts.md` §3.3.

**Criterio de aceptación**: `/live` devuelve `exit_deadline=null` con entrada sin confirmar;
activo tras consolidar + ABSENT.
**Test propio**: HTTP (BLOCK 34).

### TSK-F42-05: Tests JS/PHP y BLOCK 34

**Objetivo**: cobertura acumulada de la fase.
**Trazabilidad**: RF-46.4 · `design.md` §5.
**Archivos**: `api/tests/Unit/choreography.test.js`, `api/tests/Unit/IotSessionServiceTest.php`,
`api/bin/run-tests.sh`
**Contenido**:
- [x] T-w1…T-w7 en `choreography.test.js` (ventana, expiración, rearme, presencia tardía).
- [x] Casos F42 en `IotSessionServiceTest.php` (dentro/fuera de gap, puerta abierta).
- [x] BLOCK 34 en el runner: `exit_deadline` nulo sin confirmar, consolidación por PRESENT
      tardío, `exit_deadline` activo tras confirmar.

**Criterio de aceptación**: BLOCK 1 y BLOCK 34 en verde.
**Test propio**: unitario + HTTP.

### TSK-F42-06: Specs y regresión

**Objetivo**: cerrar la fase con documentación y regresión completa.
**Trazabilidad**: AGENTS.md.
**Archivos**: `.specs/specs/{requirements,design,contracts,tasks}.md`, `AGENTS.md`,
`api/logs/test-results.log`.
**Contenido**:
- [x] RF-46.4 y RF-49.2.3; `design.md` §5; `contracts.md` §3.3; esta sección.
- [x] `bash bin/run-tests.sh` → 0 failures y log actualizado (247 passed, 0 failed, 7 skipped).
- [x] Añadir la fila F42/BLOCK 34 a la tabla de fases de `AGENTS.md`.

**Criterio de aceptación**: runner con 0 failures; AGENTS.md y log actualizados.
**Test propio**: regresión completa.

### Tabla resumen de tareas F42

| TSK | Título | RF | Archivos principales | Test |
|-----|--------|----|----------------------|------|
| F42-01 | `deriveChoreography()` `VERIFICANDO_ENTRADA` | RF-46.4 | `choreography.js` | unit JS |
| F42-02 | Panel: umbral + `?` + conteo | RF-46.4/49.2 | `dashboard.html` | manual |
| F42-03 | Consolidación por presencia tardía | RF-46.4.2 | `IotSessionService.php` | unit PHP |
| F42-04 | `exit_deadline` exige `entry_confirmed_at` | RF-46.4.5 | `RoomLiveController.php`, `EventStreamController.php` | HTTP |
| F42-05 | Tests + BLOCK 34 | RF-46.4 | `choreography.test.js`, `IotSessionServiceTest.php`, `run-tests.sh` | unit + HTTP |
| F42-06 | Specs + regresión | — | `.specs/`, `AGENTS.md`, log | regresión |

**Número de BLOCK elegido**: **BLOCK 34** (último existente: BLOCK 33 — F41; se inserta antes del
`RESUMEN`).

---

## Riesgos de secuenciación detectados

1. **Tests existentes que fijan la semántica antigua** — `api/tests/Unit/ExitRuleEvaluatorTest.php`
   (T1b «door OPEN ⇒ no fire», T2/T3/T5, T6 dependiente de `DOOR_CLOSE_WINDOW_S=60`) quedará en
   rojo al cambiar `evaluate()`. Se resuelve en **TSK-F41-02** actualizando esos casos a la nueva
   semántica; hasta TSK-F41-08 BLOCK 1 tendrá fallos conocidos y acotados a ese fichero.
2. **Cambio de interfaz rompe fakes** — añadir métodos a `IotSessionRepositoryInterface` rompe
   los fakes de `AbsenceTimerTest.php`, `IotSessionServiceTest.php` y `ExitRuleEvaluatorTest.php`;
   añadir `lockActiveForRoom` a `StayRepositoryInterface` afecta además a
   `QrValidateServiceTest.php`, `DebtsServiceTest.php`, `StayStateMachineTest.php`,
   `QrIssueServiceTest.php`. **TSK-F41-04 debe actualizar todos los fakes en el mismo paso**;
   de lo contrario BLOCK 1 cae entero.
3. **Ventana RED entre F41a y F41d/F41e** — los tests de F41a quedan en rojo hasta sus
   implementaciones (F41-07/F41-08). Es el estado esperado en una fase abierta; no cerrar la fase
   (TSK-F41-19) hasta que BLOCK 1 esté 100 % verde.
4. **Dependencia F41-06 → F41-08** — `executeIfPending()` necesita la regla revisada; no se
   puede adelantar el worker sin la nueva semántica.
5. **Sin runner JS** — el poller y `deriveChoreography()` no se autodescubren; hay que añadir la
   invocación `node` explícita en BLOCK 33 (TSK-F41-12) o los tests JS no se ejecutarán.
6. **Datos vivos fuera de git** — `api/seeds/dev_api_keys.txt` no existe en el worktree
   (gitignored); los tests HTTP deben hacer `skip` explicativo si falta, y las claves se leen
   siempre del fichero (nunca hardcodeadas).
7. **Instancia única vs. entorno de desarrollo** — `stop-all.sh` mata procesos por patrón; debe
   acotarse a `bin/` y no tocar el servidor PHP (`php -S`) ni los tests.
8. **`FOR UPDATE` y `exit-scan`** — si TSK-F41-06 no elimina la escritura de sensores del worker,
   la concurrencia seguirá produciendo lost updates aunque F41-05 esté correcto.

---

# F44 — Tiempo real de sensores y presencia bajo demanda

**Trazabilidad**: RF-50, RF-51, RF-52 · design.md §13 · contracts.md Anexo F44
**Bloque runner**: BLOCK 35

## F44a: Consumer Pulsar (RF-50)

### TSK-F44-01: Instancia única (systemd dueño)
- **Cambio**: `start-all.sh` reinicia `cerraduras-pulsar-consumer` en vez de lanzar wrapper;
  `stop-all.sh` lo detiene con `systemctl stop` y no lo mata por patrón/cwd.
- **Test propio**: `systemctl is-active` + `system-status.pulsar-consumer.instances == 1`.

### TSK-F44-02: Devices dinámicos + resync
- **Cambio**: `api/bin/tuya-pulsar-consumer/index.js` — `parseDeviceIds()`, `loadKnownDevices()`,
  `isKnownDevice()`, `buildStatusPayload()`, `resyncKnownDevices()`; `require.main` guard y exports.
- **Test propio**: `tests/Unit/tuya-pulsar-consumer.test.js`.

## F44b: Poller de presencia (RF-51)

### TSK-F44-03: Ventanas configurables y muestreo inmediato
- **Cambio**: `api/bin/tuya-presence-poller.js` — `resolveEntryWindowMs()`, `resolveExitCheckMs()`,
  throttle 2 s, `lastTuyaCallAt=0` al abrir ventana.
- **Test propio**: `tests/Unit/presence-poller-gate.test.js` (casos F44).

### TSK-F44-04: Migración y `/live`
- **Cambio**: `migrations/0109_presence_entry_window.sql`; `RoomLiveController` expone
  `entry_window_seconds` y `exit_check_seconds`.
- **Test propio**: BLOCK 35 (`/live` campos nuevos).

## F44c: Semántica de presencia (RF-52)

### TSK-F44-05: Eliminar `far_detection ≤ 1 → ABSENT`
- **Cambio**: `tuya-presence-poller.js` (efectivo por `presence_state`), comentario en
  `TuyaSensorIngress.php`.
- **Test propio**: `tests/Unit/TuyaPresenceMoveTest.php` (T6a/T6b).

## F44d: Panel SSE (RF-50.4)

### TSK-F44-06: Reconexión tras cierre
- **Cambio**: `dashboard.html` — `scheduleSseReconnect()` con backoff; reset en `connected`.
- **Test propio**: BLOCK 35 (SSE `connected` + `ping`).

## F44e: Calibración (RF-52.3)

### TSK-F44-07: Calibrar PROTO2 a rango corto
- **Cambio**: `POST /dashboard-api/presence-calibrate/set {room_id:12, far_detection:150, sensitivity:10}`
  (el 24G V3 rechaza 75 cm; mínimo efectivo 150 cm, RF-52.3.3).
- **Test propio**: BLOCK 35 (read-back `GET status`).

## F44g: Salida fiable y prueba de paseo (RF-51.1.6 / RF-52.4)

### TSK-F44-09: Ciclo de salida no detiene el muestreo
- **Cambio**: `api/bin/tuya-presence-poller.js` — nueva función pura `pendingExitVerification(live, now)`
  (ciclo acreditado `last_open_at >= entry_confirmed_at` + `last_close_at >= last_open_at` dentro de
  `exit_check_seconds`); se excluye del stop `inside` de `shouldCapture()`; se exporta para tests.
- **Test propio**: `tests/Unit/presence-poller-gate.test.js` (BLOCK 33) — regresión del caso
  "ciclo de salida + PRESENT + CLOSED → capture".

### TSK-F44-10: Modo prueba de paseo
- **Cambio**: `api/public/dashboard.html` — bloque guiado en `#cal-modal` (límite → alejamiento →
  recomendación) y función pura `suggestFarAction(readings, caps)`; reutiliza
  `presence-calibrate/status|set` con `persist:false` y respeta el cooldown de cuota.
- **Test propio**: `tests/Unit/cal-walktest.test.js` (recomendación) + BLOCK 35.

## F44f: Cierre

### TSK-F44-08: BLOCK 35 y regresión
- **Cambio**: `bin/run-tests.sh` (BLOCK 35), `AGENTS.md` (tabla + sección F44).
- **Test propio**: `bash bin/run-tests.sh` con 0 failures.

## Tabla resumen

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F44-01 | Instancia única consumer | RF-50.2 | `start-all.sh`, `stop-all.sh` | system-status |
| F44-02 | Consumer dinámico + resync | RF-50.1/50.3 | `bin/tuya-pulsar-consumer/index.js` | unit JS |
| F44-03 | Ventanas + muestreo inmediato | RF-51.1/51.2 | `bin/tuya-presence-poller.js` | unit JS |
| F44-04 | Migración 0109 + `/live` | RF-51.3 | `migrations/0109_*`, `RoomLiveController.php` | BLOCK 35 |
| F44-05 | Semántica presencia | RF-52.1/52.2 | poller, ingress | unit PHP |
| F44-06 | SSE reconnect | RF-50.4 | `public/dashboard.html` | BLOCK 35 |
| F44-07 | Calibrar PROTO2 | RF-52.3 | datos/dispositivo | BLOCK 35 |
| F44-08 | BLOCK 35 + regresión | — | `bin/run-tests.sh`, `AGENTS.md` | regresión |
| F44-09 | Ciclo de salida no detiene muestreo | RF-51.1.6 | `bin/tuya-presence-poller.js` | unit JS (BLOCK 33) |
| F44-10 | Modo prueba de paseo | RF-52.4 | `public/dashboard.html` | unit JS + BLOCK 35 |

---

# Fase 47 — Diagnóstico de latencia, robustez de recepción Tuya y arranque consistente

## F47a: Arranque consistente (RF-55)

### TSK-F47-01: Alinear pool de workers y verificar
- **Cambio**: `start-all.sh` — fallback manual del API a `PHP_CLI_SERVER_WORKERS=16` (mismo
  valor que `cerraduras-api.service`), comentario de acoplamiento con F46 y comprobación
  post-arranque del número de procesos `php -S 0.0.0.0:8080` (avisa, no aborta).
- **Test propio**: arranque manual + `pgrep -fc "php -S 0.0.0.0:8080"` == 16.

## F47b: Sonda de latencia sin cuota (RF-53)

### TSK-F47-02: `bin/presence-latency-probe.js`
- **Cambio**: nuevo script Node (sin deps nuevas) que cruza SSE, `presence_events`/
  `access_events` y marcas físicas; exporta funciones puras (`parseMarker`, `formatDelta`)
  para tests. No realiza llamadas a Tuya.
- **Test propio**: `tests/Unit/latency-probe.test.js` (parseo de marcas y deltas).

### TSK-F47-03: Runbook de prueba presencial
- **Cambio**: `docs/ops.md` — protocolo de marcas (`PUERTA_ABRE`, `DELANTE_SENSOR`,
  `QUIETO`, `ALEJO`), uso de la sonda y del sensor de puerta como control.
- **Test propio**: ejecución real durante la prueba (evidencia en informe).

## F47c: Robustez del consumer (RF-54)

### TSK-F47-04: Reconexión, resync por hueco y watchdog
- **Cambio**: `bin/tuya-pulsar-consumer/index.js` — base de reconexión 1 s; `disconnectedAt`
  y resync por hueco real; watchdog de silencio con devices rastreados; log de latencia
  `recv - tuya_t`; fichero `run/pulsar-consumer-status.json`. Funciones puras exportadas
  (`shouldResync`, `silenceExceeded`).
- **Test propio**: ampliar `tests/Unit/tuya-pulsar-consumer.test.js`.

### TSK-F47-05: Estado del consumer en `system-status`
- **Cambio**: `public/index.php` — campos **aditivos** en `pulsar-consumer`
  (`ws_connected`, `ws_silent`, `status_reason`) a partir del fichero de estado.
  **No** se alteran `healthy`/`degraded` (contrato F41 §5: `healthy === (instances === expected)`).
- **Test propio**: BLOCK 36 del runner (`system-status` con `healthy`).

## F47d: Latencia de puerta (RF-56)

### TSK-F47-06: Instrumentar `scan→post` en firmware
- **Cambio**: `docs/esp32-qr-reader/scanner-relay-prod-12v-robusto-lowpower.ino` — registrar
  el instante de encolado del QR y log `[QR] Encolado→POST: %lu ms`; conservar el log de
  validación. Sin cambios de TLS.
- **Test propio**: medición manual con monitor serie (antes/después).

### TSK-F47-07: Prioridad de QR en el bucle
- **Cambio**: mismo sketch — si `hasPending`, procesar el QR antes de iniciar
  health/heartbeat/announce (reordenación del `loop()`), sin reuso de TLS.
- **Test propio**: medición manual de `scan→post` y `postMs` con QR durante heartbeat.

## F47e: Cierre

### TSK-F47-08: Runner y regresión
- **Cambio**: `bin/run-tests.sh` (BLOCK 36), `AGENTS.md` (tabla + sección F47).
- **Test propio**: `bash bin/run-tests.sh` con 0 failures.

### TSK-F47-10: Keep-alive TLS en el firmware (RF-56.4)
- **Motivo**: el handshake TLS por petición costaba ~1,8 s (medido 2026-09-17,
  `Validación HTTP 2133 ms`; Apache `KeepAliveTimeout 5` forzaba conexión nueva).
- **Cambio**: `docs/esp32-qr-reader/scanner-relay-prod-12v-robusto-lowpower.ino` —
  `http.setReuse(httpReuseEnabled)` (ON) con salvaguardas: timeout de socket 4 s,
  reset de socket si hueco > 60 s, reintento único en el QR con conexión nueva,
  log `reuse=0/1`, y `noteHttpResult()` que desactiva el reuse tras 3 fallos.
- **Corrección clave**: `~HTTPClient()` llama `_client->stop()`; con objetos locales
  destruía el socket compartido tras cada petición (por eso `reuse=0`). Se usa una
  **sesión persistente** `apiHttpSession()` (static) referenciada por todos los
  call sites, de modo que el destructor no corre en runtime.
- **Servidor**: `KeepAliveTimeout 75` + `MaxKeepAliveRequests 1000` en el vhost
  `cerraduras.josue.ink-le-ssl.conf` (Apache, fuera del repo).
- **Test propio**: BLOCK 36.3 (grep de `noteHttpResult` y `setReuse(httpReuseEnabled)`)
  + medición en serie del `Validación HTTP (ms)` (objetivo ~100-250 ms).
- **Rollback**: reflashear el binario previo; revertir la línea de Apache.

### TSK-F47-09 (TEMP): Botonera de marcas en el panel
- **Motivo**: facilitar la prueba física sin SSH. **Herramienta temporal**.
- **Cambio**: `public/dashboard.html` — barra `#latency-marker-bar` bajo el croquis,
  visible solo con `?debug=1`, con botones `PUERTA_ABRE`, `DELANTE_SENSOR`, `QUIETO`,
  `ALEJO` y función `latencyMark()`; `public/index.php` — ruta temporal
  `POST /dashboard-api/latency-mark` (whitelist, append a `api/run/latency-marker`);
  el reset de habitación (`/dashboard-api/rooms/reset`) vacía el fichero.
- **Test propio**: BLOCK 36.4 (presencia + whitelist 200/400).
- **Reversión**: al terminar las pruebas, quitar la barra + JS + ruta temporal y el
  vaciado en `rooms/reset`. BLOCK 36.4 pasa a SKIP.

## Tabla resumen F47

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F47-01 | Alinear pool de workers + verificación | RF-55 | `start-all.sh` | arranque + pgrep |
| F47-02 | Sonda de latencia sin cuota | RF-53 | `bin/presence-latency-probe.js` | unit JS |
| F47-03 | Runbook prueba presencial | RF-53 | `docs/ops.md` | prueba real |
| F47-04 | Reconexión/resync/watchdog consumer | RF-54 | `bin/tuya-pulsar-consumer/index.js` | unit JS |
| F47-05 | Estado consumer en `system-status` | RF-54.4 | `public/index.php` | BLOCK 36 |
| F47-06 | Instrumentar `scan→post` firmware | RF-56.1 | sketch ESP32 | serie (manual) |
| F47-07 | Prioridad de QR en bucle | RF-56.2 | sketch ESP32 | serie (manual) |
| F47-08 | BLOCK 36 + regresión | — | `bin/run-tests.sh`, `AGENTS.md` | regresión |
| F47-09 (TEMP) | Botonera de marcas en el panel | RF-53.1.2 | `public/dashboard.html`, `public/index.php` | BLOCK 36.4 |
| F47-10 | Keep-alive TLS en firmware + Apache | RF-56.4 | sketch ESP32, vhost Apache | BLOCK 36.3 + serie |

---

# Fase 48 — Credibilidad de presencia por contexto (RF-57)

### TSK-F48-01: Decisión pura con contexto
- **Cambio**: `src/Domain/Presence/SensorEventDecision.php` — nuevo `NO_CONTEXT`,
  `presenceCredible()`, y `decide(..., $entryWindowActive, $stayActive)`.
- **Test propio**: `tests/Unit/SensorEventDecisionTest.php` (casos F48).

### TSK-F48-02: Contexto en el servicio (único escritor)
- **Cambio**: `src/Domain/Presence/IotSessionService.php` — `isEntryWindowActive()`,
  `resolveEntryWindowSeconds()`, `hasActiveStay()`; se pasan a `decide()`.
- **Test propio**: unit JS/PHP puros + regresión BLOCK 1.

### TSK-F48-04: `recent_presence` solo aplicados (bug)
- **Cambio**: `PresenceEventRepositoryInterface::listForRoom(..., bool $appliedOnly=false)`,
  `PresenceEventRepository` (`AND applied = 1`), `RoomLiveController` (true) y
  `EventStreamController::fetchRecentPresence` (`AND applied = 1`).
- **Test propio**: unit `IotSessionServiceTest`/`AbsenceTimerTest` (fakes compatibles) + regresión.

### TSK-F48-05: Apertura optimista en el panel (latencia percibida)
- **Cambio**: `public/dashboard.html` — `renderSensorSvg()` mantiene la puerta abierta
  desde el `OPEN` de acceso (`recent_events`) hasta el `CLOSED` del magneto o 12 s.
- **Test propio**: verificación manual + regresión.

### TSK-F48-03: Contrato y docs
- **Cambio**: `contracts.md` (`no_context` en `applied`/`discard_reason`),
  `requirements.md` (RF-57), `design.md` (§14.6), `docs/ops.md`.
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

## Tabla resumen F48

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F48-01 | Decisión pura de credibilidad | RF-57.1/57.2 | `SensorEventDecision.php` | unit PHP |
| F48-02 | Contexto en `IotSessionService` | RF-57.2/57.3 | `IotSessionService.php` | unit + regresión |
| F48-03 | Contrato y documentación | RF-57.3 | `contracts.md`, `design.md`, `ops.md` | regresión |
| F48-04 | `recent_presence` solo aplicados | RF-57.2.2 | `PresenceEventRepository.php`, `RoomLiveController.php`, `EventStreamController.php` | unit + regresión |
| F48-05 | Apertura optimista del panel | RF-57.5 | `public/dashboard.html` | manual + regresión |

---

# Fase 49 — Guarda de salida corta y desacople entrada/salida (Bug 1, RF-47.2.4/47.2.5)

**Motivo**: `gap_seconds` (override de sala) gobernaba a la vez la ventana de consolidación de
ENTRADA y la guarda de SALIDA; un override legacy de ~15 s retrasaba ~30 s la confirmación de
salida. Se desacoplan: ENTRADA = `entry_window_seconds` (90 s), SALIDA =
`exit_guard_seconds` (default 3 s).

### TSK-F49-01: Resolución pura de la guarda de salida
- **Cambio**: `src/Domain/Presence/ExitRuleEvaluator.php` — `DEFAULT_GUARD_SECONDS=3`,
  `resolveGuardSeconds(?int $roomOverride, ?int $globalOverride): int` (estática y pura);
  `resolveGapSeconds(Room)` se conserva por wiring pero devuelve la guarda de salida.
- **Test propio**: casos T16–T19 en `tests/Unit/ExitRuleEvaluatorTest.php`.

### TSK-F49-02: Ventana de entrada desacoplada
- **Cambio**: `src/Domain/Presence/IotSessionService.php` — `consolidateEntry(requireRecentClose)`
  usa `resolveEntryWindowSeconds($room)` (default 90 s), no la guarda de salida (evita la
  regresión de F42).
- **Test propio**: sección F42 en `tests/Unit/IotSessionServiceTest.php` (caso "fuera de ventana"
  avanzado a > 90 s).

### TSK-F49-03: Exponer `exit_guard_seconds` y usarlo en `exit_deadline`
- **Cambio**: `RoomLiveController.php` y `EventStreamController.php` — `exit_deadline` usa la
  guarda; campo aditivo `exit_guard_seconds`; `gap_seconds` y `entry_window_seconds` intactos.
- **Test propio**: regresión HTTP BLOCK (pendiente de bloque de fase).

### TSK-F49-04: Migración de overrides legacy
- **Cambio**: `migrations/0113_exit_absence_guard.sql` — limpia
  `rooms.presence_check_seconds >= 10` para no conservar la tolerancia antigua.
- **Test propio**: `bash bin/run-tests.sh` (pendiente de bloque de fase).

### TSK-F49-05: Configuración, contrato y documentación
- **Cambio**: `.env.example` (`EXIT_ABSENCE_GUARD_SECONDS=3`); `requirements.md` (RF-47.2.4/47.2.5,
  RF-46.4.1, RF-49.2.3); `design.md` (§3.1/§3.4/§4/§8.1); `contracts.md` (§3.3, anexo F44);
  `tasks.md`.
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

## Tabla resumen F49

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F49-01 | Resolución pura de la guarda | RF-47.2.4 | `ExitRuleEvaluator.php` | unit PHP |
| F49-02 | Ventana de entrada desacoplada | RF-47.2.5 | `IotSessionService.php` | unit PHP |
| F49-03 | Exponer `exit_guard_seconds` | RF-47.2.4 | `RoomLiveController.php`, `EventStreamController.php` | regresión |
| F49-04 | Migración de overrides legacy | RF-47.2.4 | `migrations/0113_exit_absence_guard.sql` | regresión |
| F49-05 | Config + contrato/docs | RF-47.2.4/47.2.5 | `.env.example`, specs | regresión |

---

# Fase 50 — Estado real del SWITCH por push y robustez del consumer Pulsar (RF-58)

**Motivo**: el panel no conocía el estado real de la luz (Bug 2) y el consumer reconectaba en
reposo por un watchdog demasiado corto (churn, Bug 5); además un push sin sala se perdía con
500 (N10). Se rastrea el SWITCH por push (sin cuota) y se endurece el consumer.

### TSK-F50-01: Consumer rastrea SWITCH sin cuota
- **Cambio**: `api/bin/tuya-pulsar-consumer/index.js` — `TRACKED_KINDS` incluye `SWITCH`;
  nuevo `RESYNC_KINDS` + `loadResyncDevices()`; `resyncKnownDevices()` itera solo
  `resyncDeviceIds`; reconciliación de ambas listas.
- **Test propio**: `tests/Unit/tuya-pulsar-consumer.test.js` (kinds).

### TSK-F50-02: Watchdog largo, pong y reintento DNS
- **Cambio**: mismo archivo — `CONSUMER_SILENCE_MS` default `900000`; `lastPongAt` +
  `pongAgeMs` + `last_pong_at` en el status; `scheduleReconnect()` compartido por `close` y
  `error` (guarda anti-dobles-timers), base 1 s / backoff actual.
- **Test propio**: `pongAgeMs` y backstop en el unit JS.

### TSK-F50-03: Ingress SWITCH + room_not_found
- **Cambio**: `api/src/Infrastructure/Gateways/Sensor/TuyaSensorIngress.php` —
  `extractSwitchState()`/`persistSwitchState()` (`switch`/`switch_1` case-insensitive →
  `meta_json.switch_state`/`switch_state_at`); no-op `room_not_found` cuando no hay sala.
- **Test propio**: `tests/Unit/TuyaSwitchIngressTest.php` (fake repo).

### TSK-F50-04: Webhook 202 ante sala ausente
- **Cambio**: `api/src/Http/Controllers/TuyaWebhookController.php` — `discard_reason` aditivo
  en el 202 de no-op; captura `NotFoundException` de `processEvent` → 202
  `{accepted:false, discard_reason:'room_not_found'}`; 500 solo para errores inesperados.
- **Test propio**: cubierto por el unit del ingress + regresión HTTP de la fase.

### TSK-F50-05: Exponer `state`/`state_at`
- **Cambio**: `RoomLiveController.php` y `EventStreamController::fetchSwitchState()` —
  campos aditivos `state` (`meta.switch_state ?? 'UNKNOWN'`) y `state_at`.
- **Test propio**: regresión `/live` (BLOCK de la fase).

### TSK-F50-06: Contratos y documentación
- **Cambio**: `contracts.md` (§3.5 `state`/`state_at`, §3.6 descartes no-op/202, §2 consumer,
  status `last_pong_at`); `requirements.md` (RF-58); `design.md` (§15).
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

## Tabla resumen F50

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F50-01 | Consumer rastrea SWITCH (sin cuota) | RF-58.1.1/58.1.2 | `bin/tuya-pulsar-consumer/index.js` | unit JS |
| F50-02 | Watchdog 15 min + pong + reintento DNS | RF-58.2 | `bin/tuya-pulsar-consumer/index.js` | unit JS |
| F50-03 | Ingress SWITCH + room_not_found | RF-58.1.3/58.3.1 | `TuyaSensorIngress.php` | unit PHP |
| F50-04 | Webhook 202 ante sala ausente | RF-58.3.2 | `TuyaWebhookController.php` | regresión |
| F50-05 | Exponer `state`/`state_at` | RF-58.1.4 | `RoomLiveController.php`, `EventStreamController.php` | regresión |
| F50-06 | Contrato, requisitos y diseño | RF-58 | `contracts.md`, `requirements.md`, `design.md` | regresión |

---

# Fase 51 — Ciclo de vida del QR de huésped: llegada + estancia (Bug 4, RF-59)

**Motivo**: el QR se sellaba con `room_type.qr_usage_window_minutes` desde la emisión; quien
llegaba tarde no podía entrar y el token HMAC no se puede re-firmar. Se definen dos ventanas:
llegada (global) y uso (duración de la estancia, multi-uso).

### TSK-F51-01: Migración `0114_qr_arrival_window.sql`
- **Cambio**: `qr_credentials` += `first_used_at DATETIME(3) NULL`, `valid_until DATETIME(3) NULL`
  (`ADD COLUMN IF NOT EXISTS`); backfill idempotente `first_used_at=consumed_at`,
  `valid_until=consumed_at + INTERVAL stays.duracion_minutos MINUTE`.
- **Test propio**: regresión (BLOCK de la fase) + `php -l` no aplica (SQL).

### TSK-F51-02: Lógica pura `QrWindows`
- **Cambio**: nuevo `api/src/Domain/Qr/QrWindows.php` (`evaluate`, `arrivalDeadline`,
  `usageDeadline`).
- **Test propio**: `tests/Unit/QrArrivalWindowTest.php`.

### TSK-F51-03: Modelo + repositorio
- **Cambio**: `QrCredential` (`firstUsedAt`, `validUntil`);
  `QrCredentialRepositoryInterface::markFirstUse()`; `QrCredentialRepository::markFirstUse()` +
  hidratación de `first_used_at`/`valid_until`.
- **Test propio**: `tests/Unit/QrValidateServiceTest.php` (fake con `markFirstUse`).

### TSK-F51-04: Emisión unificada
- **Cambio**: `QrIssueService` y `QrTestController::create/doCreate` sellan `exp`:
  F205 — con `QR_ARRIVAL_WINDOW_MINUTES <= 0` (default 0, llegada ilimitada) usan
  `iat + QrWindows::TOKEN_EXP_FALLBACK_SECONDS` (10 años) y persisten `expires_at = NULL` y la
  respuesta devuelve `expires_at: null`; con ventana finita mantienen
  `exp = iat + (QR_ARRIVAL_WINDOW_MINUTES + duracion) * 60`. `RoomType::qrUsageWindowMinutes`
  documentado como deprecado; `api/.env.example` += `QR_ARRIVAL_WINDOW_MINUTES=0`.
  (`api/bin/make-reservation-qr` emite vía `POST /api/v1/qr`: sin cálculo local que cambiar.)
- **Test propio**: `tests/Unit/QrIssueServiceTest.php` (`exp - iat == 4500`).

### TSK-F51-05: Validación por ventanas
- **Cambio**: `QrValidateService` — carga el `Stay` en el paso 4, sustituye el bloque
  consumed/S11 por `QrWindows::evaluate`; `qr_expired {window:arrival|usage}`; reclamo atómico
  `markFirstUse` al final; reentrada sin exigir `OCCUPIED` por la marca de uso.
- **Test propio**: `tests/Unit/QrValidateServiceTest.php` (4 casos + primer uso + reentrada).

### TSK-F51-06: Panel (`qr_status`)
- **Cambio**: `RoomLiveController::fetchQrStatus` y `EventStreamController::fetchQrStatus` —
  `expired` por ventanas; campos aditivos `first_used_at`, `valid_until`, `arrival_deadline`,
  `in_use`.
- **Test propio**: regresión `/live` + SSE (BLOCK de la fase).

### TSK-F51-07: Specs y contrato
- **Cambio**: `requirements.md` (RF-59), `design.md` (§16), `contracts.md` (§F51),
  `tasks.md`.
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

### F205 — QR de huésped con llegada infinita (extensión de F51)
- `QR_ARRIVAL_WINDOW_MINUTES <= 0` (default 0) = llegada ilimitada; `QrWindows::arrivalDeadline`
  devuelve `null`, `evaluate()` devuelve `STATE_OK_UNUSED` sin consumir; `QrValidateService` no
  aplica el chequeo del `exp` centinela ni el de `expires_at` cuando es `NULL`; la ventana de uso
  sigue siendo `first_used_at + duracion_minutos`.
- Migración `0175_qr_expires_at_nullable.sql` (`qr_credentials.expires_at NULL`); panel muestra
  «Sin caducidad»; `qr_status.arrival_deadline = null`; `qr_text` reconstruido con `exp`
  centinela; tests unitarios F205 + BLOCK 126; specs y `AGENTS.md`.

## Tabla resumen F51

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F51-01 | Migración columnas + backfill | RF-59.4.2 | `migrations/0114_qr_arrival_window.sql` | regresión |
| F51-02 | Lógica pura de ventanas | RF-59.1/59.2 | `QrWindows.php` | unit PHP |
| F51-03 | Modelo + `markFirstUse` atómico | RF-59.2.4/59.4.1 | `QrCredential.php`, `QrCredentialRepository*.php` | unit PHP |
| F51-04 | Sello `exp` unificado | RF-59.3 | `QrIssueService.php`, `QrTestController.php`, `RoomType.php`, `.env.example` | unit PHP |
| F51-05 | Validación por ventanas | RF-59.1.2/59.2 | `QrValidateService.php` | unit PHP |
| F51-06 | `qr_status` aditivo | RF-59.5 | `RoomLiveController.php`, `EventStreamController.php` | regresión |
| F51-07 | Specs y contrato | RF-59 | `requirements/design/contracts/tasks.md` | regresión |

---

# Fase 52 — Cola muerta del outbox (N6, RF-60)

**Motivo**: los mensajes veneno (4xx de WS-VB6) quedaban `FAILED` para siempre y `health/deep`
los contaba en `outbox_failed`, dejando el sistema `degraded` de forma indefinida.

### TSK-F52-01: Migración del enum + reclasificación
- **Cambio**: `migrations/0115_outbox_dead_letter.sql` — `MODIFY status ENUM(...,'DEAD')` y
  `UPDATE ... SET status='DEAD' WHERE status='FAILED' AND attempts>=20 AND last_error LIKE
  '%client_error%'` (idempotente).
- **RF**: RF-60.1.1, RF-60.2.1, RF-60.2.2.
- **Test propio**: guarda de fuente en `tests/Unit/OutboxDeadLetterTest.php`.

### TSK-F52-02: Estados terminales en el repositorio
- **Cambio**: `OutboxVb6Repository::markPermanentlyFailed()` → `'DEAD'`;
  `markFailed()` → `nextAttempts >= 20 ? 'DEAD' : 'PENDING'`;
  `scheduleRetry()` → `status IN ('PENDING','FAILED','DEAD')`; docblocks.
- **RF**: RF-60.1.2, RF-60.1.3, RF-60.1.4, RF-60.3.2.
- **Test propio**: `tests/Unit/OutboxDeadLetterTest.php`.

### TSK-F52-03: Health diferenciado (`outbox_dead`)
- **Cambio**: `HealthController::deep` mantiene `outbox_failed` (degrada) y añade `outbox_dead`
  [`status`, `count`, `note`] sin tocar `$allOk`.
- **RF**: RF-60.4.1, RF-60.4.2, RF-60.4.3.
- **Test propio**: `tests/Unit/OutboxDeadLetterTest.php` (guarda de fuente).

### TSK-F52-04: Reintento manual y visibilidad
- **Cambio**: `AdminController::retryOutbox` documenta y confirma reencolado de cualquier estado
  (incluido `DEAD`); `listOutbox` añade `dead` al `summary`.
- **RF**: RF-60.3.1, RF-60.4.4.
- **Test propio**: regresión del contrato de admin (sin cambio de forma).

### TSK-F52-05: Specs y contrato
- **Cambio**: `requirements.md` (RF-60), `design.md` (§17), `contracts.md` (§2.1/§2.2), `tasks.md`.
- **RF**: RF-60.
- **Test propio**: `php api/tests/Unit/OutboxDeadLetterTest.php`.

## Tabla resumen F52

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F52-01 | Migración enum + reclasificación | RF-60.1.1/60.2 | `migrations/0115_outbox_dead_letter.sql` | unit PHP (guarda) |
| F52-02 | Estados terminales DEAD | RF-60.1.2/60.1.3/60.3.2 | `OutboxVb6Repository.php` | unit PHP (guarda) |
| F52-03 | `outbox_dead` en health | RF-60.4.1/60.4.2 | `HealthController.php` | unit PHP (guarda) |
| F52-04 | Reintento manual + summary | RF-60.3.1/60.4.4 | `AdminController.php` | unit PHP (guarda) |
| F52-05 | Specs y contrato | RF-60 | `requirements/design/contracts/tasks.md` | unit PHP |

---

# F53 — Panel: selector de habitación robusto (bugfix UX)

**Motivo**: en el panel (`/dashboard`) el desplegable de habitación no se abría
(Firefox/Safari escritorio). Diagnóstico: `fetchRooms()` corría cada 5 s y reconstruía los
`<option>` con `innerHTML=''`; la guarda de foco sólo se comprobaba **antes** del `await`, así
que una respuesta en vuelo cerraba/impedía el picker nativo. En algunos navegadores el click
enfoca el `<select>` pero no abre la lista (`showPicker()` sí). Los logs de `api.log` muestran
que el poll de `/dashboard-api/rooms` se detenía en seco al enfocar el selector mientras el
resto de polls seguían, confirmando el foco sobre el `<select>`.

### TSK-F53-01: Decisión pura + hardening de `fetchRooms`
- **Cambio**: nuevo `api/public/assets/room-selector.js` (UMD) con
  `shouldRebuildRoomOptions(...)`; `dashboard.html::fetchRooms` la usa y **re-comprueba tras el
  `await`** (foco o ventana `_roomPickerBusyUntil`); actualiza etiquetas **en sitio** cuando no
  cambian los ids; `_roomsSignature` sólo se fija tras un rebuild efectivo; el interval de 5 s
  también respeta la ventana de interacción.
- **Test propio**: `tests/Unit/room-selector.test.js` (16 casos).

### TSK-F53-02: Fallback del picker nativo (`showPicker`)
- **Cambio**: `wireRoomPicker()` en `dashboard.html` — en `#room-selector` y
  `#modal-room-select`, listeners `focusin/pointerdown/mousedown/touchstart` marcan la ventana
  de interacción; el listener `click` llama a `showPicker()` sólo si la lista no está ya
  abierta (`:open`), con try/catch para navegadores sin soporte `:open`.
- **Test propio**: verificación manual en Chromium/Firefox; cubierto también por la decisión
  pura de TSK-F53-01.

### TSK-F53-03: Runner y specs
- **Cambio**: `bin/run-tests.sh` añade el bloque JS `room-selector.test.js`; `tasks.md` (F53).
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

## Tabla resumen F53

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F53-01 | Decisión pura + hardening `fetchRooms` | UX panel | `assets/room-selector.js`, `dashboard.html` | unit JS |
| F53-02 | Fallback `showPicker` | UX panel | `dashboard.html` | manual + unit JS |
| F53-03 | Runner y specs | UX panel | `bin/run-tests.sh`, `tasks.md` | regresión |

---

# Fase 54 — Batería de aceptación E2E (BLOCK 42, RF-61)

**Motivo**: no existe una prueba integrada del ciclo de vida completo del huésped; los bloques
aislados pueden pasar con la integración rota.

**Sala de banco**: PROTO2 (`rooms.id=12`, pack `305`, RPI `a0e549858428`); `SIMULATED_MODE=false`
exige `simulated_override=1` para `/sim/*` y el lock simulado.

### TSK-F54-01: Specs y contrato
- **Cambio**: `requirements.md` (RF-61), `design.md` (§18), `contracts.md` (Fase 54), `tasks.md`.
- **RF**: RF-61.1, RF-61.5.
- **Test propio**: revisión de que no hay cambios de contrato de API (solo test).

### TSK-F54-02: Preflight, normalización y restauración de PROTO2
- **Cambio**: en `bin/run-tests.sh`, cabecera de `BLOCK 42`: gating de SERVER_UP/claves/BD/RPI;
  guardado `E2E_SAVE_*`; `_e2e_normalize` (cierre de stays, limpieza IoT/presence,
  `simulated_override=1`, `presence_check_seconds=5`, `FREE`); `POST /dashboard-api/rooms/reset`;
  `_e2e_cleanup`.
- **RF**: RF-61.3.1, RF-61.3.2, RF-61.4.1, RF-61.4.2.
- **Test propio**: el propio bloque (SKIP en precondición insuficiente).

### TSK-F54-03: Emisión y validación de QR (S1–S4)
- **Cambio**: `POST /api/v1/qr` (captura `stay_id`/`jti`/`qr_text`), aserciones `/live` RESERVED,
  `POST /api/v1/qr/validate` (device_id del RPI del pack), aserciones `/live` OCCUPIED y BD
  (`first_used_at`).
- **RF**: RF-61.1.2, RF-61.1.3, RF-61.3.3, RF-61.2.2.
- **Test propio**: pasos S1–S4 de BLOCK 42.

### TSK-F54-04: Entrada, salida y confirmación (S5–S9)
- **Cambio**: ciclo `/sim/*` de entrada (PRESENT/OPEN/CLOSED) y de salida (OPEN/CLOSED/ABSENT);
  aserciones de `entry_confirmed_at` y `exit_deadline`; reutilización/arranque de `exit-scan` y
  sondeo de `EXITED`/sala `FREE`/`AUTO_LOCK`.
- **RF**: RF-61.1.2, RF-61.2.1, RF-61.2.3, RF-61.3.4.
- **Test propio**: pasos S5–S9 de BLOCK 42.

### TSK-F54-05: Cierre de estancia, overstay y cleanup (S10–S12)
- **Cambio**: `POST /stays/{id}/close` (`stay.closed`), `GET /stays/{id}/overstay` (lectura),
  `_e2e_cleanup` + verificación de PROTO2 en `FREE`.
- **RF**: RF-61.1.2, RF-61.4.2, RF-61.4.4, RF-61.6.2.
- **Test propio**: pasos S10–S12 de BLOCK 42.

### TSK-F54-06: Registro en AGENTS.md
- **Cambio**: fila `F54 — Batería de aceptación E2E | BLOCK 42` en la tabla de fases del runner.
- **RF**: RF-61.5.1.
- **Test propio**: —

## Tabla resumen F54

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F54-01 | Specs y contrato | RF-61.1/61.5 | `requirements/design/contracts/tasks.md` | revisión (sin cambio de API) |
| F54-02 | Preflight + normalize/restore PROTO2 | RF-61.3/61.4 | `api/bin/run-tests.sh` | BLOCK 42 (SKIP si falta precondición) |
| F54-03 | QR: emisión + validación (S1–S4) | RF-61.1/61.2/61.3 | `api/bin/run-tests.sh` | BLOCK 42 |
| F54-04 | Entrada/salida/confirmación (S5–S9) | RF-61.1/61.2/61.3 | `api/bin/run-tests.sh` | BLOCK 42 |
| F54-05 | Cierre, overstay y cleanup (S10–S12) | RF-61.1/61.4 | `api/bin/run-tests.sh` | BLOCK 42 |
| F54-06 | Registro en tabla de fases | RF-61.5 | `AGENTS.md` | — |

---

# Fase 55 — Panel de aceptación manual `/pruebas` (RF-62)

**Motivo**: las pruebas con hardware real deben ejecutarse a mano y dejar traza comparable hasta
que todo quede en verde.

### TSK-F55-01: Specs y contrato
- **Cambio**: `requirements.md` (RF-62), `design.md` (§19), `contracts.md` (F55), `tasks.md`, `AGENTS.md`.
- **RF**: RF-62.1, RF-62.5.
- **Test propio**: revisión de rutas aditivas.

### TSK-F55-02: Catálogo + lógica pura
- **Cambio**: `public/assets/acceptance-tests.json` (53 pruebas), `public/assets/acceptance-logic.js` (UMD),
  `tests/Unit/acceptance-logic.test.js`.
- **RF**: RF-62.1.2, RF-62.2.1, RF-62.3.2, RF-62.5.3.
- **Test propio**: `node tests/Unit/acceptance-logic.test.js` (BLOCK 1/43).

### TSK-F55-03: Página y controlador
- **Cambio**: `public/pruebas.html`, `public/assets/acceptance-app.js` (marcado, navegación,
  captura, autosave, corridas, export, banner verde).
- **RF**: RF-62.2, RF-62.3, RF-62.4.4.
- **Test propio**: `GET /pruebas` 200 + prueba manual.

### TSK-F55-04: Rutas y persistencia
- **Cambio**: `public/index.php` — `GET /pruebas` y `dashboard-api/acceptance/{save,list,get,delete}`
  con whitelist de `run_id` y escritura atómica en `api/run/acceptance/`.
- **RF**: RF-62.1.1, RF-62.4.1, RF-62.4.2, RF-62.4.3.
- **Test propio**: `BLOCK 43`.

### TSK-F55-05: Runner
- **Cambio**: `bin/run-tests.sh` — `BLOCK 43` (lógica JS, catálogo, endpoints save/get/list/delete,
  run_id inseguro → 400, 404).
- **RF**: RF-62.5.2.
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

### TSK-F55-06: Registro en AGENTS.md
- **Cambio**: fila `F55 — Panel de aceptación manual | BLOCK 43`.
- **RF**: RF-62.1.
- **Test propio**: —

## Tabla resumen F55

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F55-01 | Specs y contrato | RF-62.1/62.5 | `requirements/design/contracts/tasks.md`, `AGENTS.md` | revisión |
| F55-02 | Catálogo + lógica pura | RF-62.1.2/62.2.1/62.3.2 | `assets/acceptance-tests.json`, `assets/acceptance-logic.js`, `tests/Unit/acceptance-logic.test.js` | unit JS |
| F55-03 | Página + controlador | RF-62.2/62.3/62.4.4 | `public/pruebas.html`, `assets/acceptance-app.js` | `GET /pruebas` + manual |
| F55-04 | Rutas + persistencia | RF-62.1.1/62.4 | `public/index.php` | BLOCK 43 |
| F55-05 | Runner | RF-62.5.2 | `bin/run-tests.sh` | regresión |
| F55-06 | Registro AGENTS.md | RF-62.1 | `AGENTS.md` | — |

---

# Fase 56 — La puerta del croquis sigue al sensor físico (RF-63)

**Motivo**: al escanear el QR, el panel abría la puerta del croquis con el comando al relé
(`access_events` `OPEN` OK), 5–7 s antes de la apertura física. F48-05 (RF-57.5) queda revocado.

### TSK-F56-01: Specs y trazabilidad
- **Cambio**: `requirements.md` (RF-63, RF-57.5.1 superseded), `design.md` §20,
  `contracts.md` (sin cambios de contrato), `tasks.md`, `AGENTS.md`.
- **RF**: RF-63.1/63.2/63.3.
- **Test propio**: revisión + regresión.

### TSK-F56-02: Regla pura de puerta visual
- **Cambio**: `public/assets/choreography.js` — `resolveDoorOpen(doorState, pulseUntilMs, nowMs)`
  (aditiva; el comando del relé no es entrada de la función).
- **RF**: RF-63.2.1, RF-63.3.2.
- **Test propio**: casos F56 en `tests/Unit/choreography.test.js`.

### TSK-F56-03: Panel sin apertura optimista
- **Cambio**: `public/dashboard.html` — `renderSensorSvg()` elimina `optimisticOpen`
  (`latestAccessOpenMs`/`latestDoorClosedMs`) y calcula la puerta con `resolveDoorOpen`
  (fallback inline si el asset está cacheado); se conserva el pulso `PROXIMITY` y el pestillo
  verde de `QR_OK`; texto de fase de `QR_OK` ajustado.
- **RF**: RF-63.1.1, RF-63.1.2, RF-63.2.2.
- **Test propio**: unit JS (BLOCK 33) + verificación manual en `/dashboard`.

### TSK-F56-04: Criterio de aceptación manual
- **Cambio**: `public/assets/acceptance-tests.json` — P20 actualizada: pestillo verde y puerta
  cerrada hasta la apertura física; la puerta del croquis abre al abrirla de verdad.
- **RF**: RF-63.1.1, RF-63.2.1.
- **Test propio**: verificación manual (P19–P23) + regresión.

## Tabla resumen F56

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F56-01 | Specs y trazabilidad | RF-63.1/63.2/63.3 | `requirements/design/contracts/tasks.md`, `AGENTS.md` | revisión |
| F56-02 | Regla pura `resolveDoorOpen` | RF-63.2.1/63.3.2 | `assets/choreography.js` | unit JS |
| F56-03 | Panel sin apertura optimista | RF-63.1/63.2 | `public/dashboard.html` | unit JS + manual |
| F56-04 | Criterio de aceptación manual | RF-63.1/63.2 | `assets/acceptance-tests.json` | manual + regresión |

---

# Fase 57 — Verificación de salida visible y coherente (RF-64)

**Motivo**: al cerrar la puerta tras una salida, el panel se quedaba 4–5 s sin timer y saltaba
de dentro a verificando/fuera. El conteo de salida exigía `exit_deadline` (solo con `ABSENT`) y
la ventana interna (6 s) no cubría la cadencia del radar (4–8 s) ni su ausencia (13–40 s).

### TSK-F57-01: Specs y trazabilidad
- **Cambio**: `requirements.md` (RF-64; RF-49.2.3 extendido), `design.md` (§5.2, §5.3, §6.2,
  §21), `contracts.md` (sin cambios de API), `tasks.md`, `AGENTS.md`.
- **RF**: RF-64.1–64.4.
- **Test propio**: revisión + regresión.

### TSK-F57-02: Ventana de verificación de salida (pura)
- **Cambio**: `public/assets/choreography.js` — `DEFAULT_EXIT_VERIFY_SECONDS = 20`,
  `max(20, exit_guard + 3)`; episodio `exitVerifyUntil`; T11 siempre `VERIFICANDO`; T13 espera
  la ventana completa; T13b al agotar → `DENTRO`; T14 deadline del backend manda; reapertura
  re-arma la ventana.
- **RF**: RF-64.1, RF-64.2, RF-64.3.1.
- **Test propio**: casos F57 en `tests/Unit/choreography.test.js` (BLOCK 33).

### TSK-F57-03: Timer visible en el panel
- **Cambio**: `public/dashboard.html` — `updateCountdown()` pinta el timer en
  `VERIFICANDO_PRESENCIA` con cualquier `presence_state`, anclado a `exitVerifyUntil`; con
  `exit_deadline` usa el deadline; arco con la ventana real; etiqueta `ventana salida`; al
  llegar a 0 → `resyncLive()`. La rama de entrada no se toca.
- **RF**: RF-64.1.2, RF-64.2, RF-64.3.2.
- **Test propio**: unit JS (BLOCK 33) + verificación manual en `/dashboard`.

### TSK-F57-04: Criterio de aceptación manual
- **Cambio**: `public/assets/acceptance-tests.json` — P35 actualizada: `?` + timer visible
  durante la verificación de salida (20 s / deadline real).
- **RF**: RF-64.1.2, RF-64.3.
- **Test propio**: verificación manual (P34–P37) + regresión.

### TSK-F57-05: Diagnóstico de latencia de la puerta (si procede)
- **Cambio**: ninguno (protocolo en `design.md` §21.4). Medir con `?debug=1` el `door age` al
  cerrar; cruzar con `presence_events.received_at − occurred_at` y `[LAT] recv-tuya_t`. Si el
  retardo es de Tuya (físico→cloud), documentar y decidir fase aparte.
- **RF**: RF-64.4.1.
- **Test propio**: evidencia en la corrida de aceptación.

## Tabla resumen F57

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F57-01 | Specs y trazabilidad | RF-64.1/64.2/64.3/64.4 | `requirements/design/contracts/tasks.md`, `AGENTS.md` | revisión |
| F57-02 | Ventana de salida pura | RF-64.1/64.2/64.3.1 | `assets/choreography.js` | unit JS |
| F57-03 | Timer visible en el panel | RF-64.1.2/64.2/64.3.2 | `public/dashboard.html` | unit JS + manual |
| F57-04 | Criterio de aceptación manual | RF-64.1.2/64.3 | `assets/acceptance-tests.json` | manual + regresión |
| F57-05 | Diagnóstico latencia puerta | RF-64.4.1 | `design.md` §21.4 | evidencia manual |

---

# Fase 58 — Orden por milisegundos de los eventos de sensor (RF-65)

**Motivo**: OPEN+CLOSED del mismo segundo podían aplicarse invertidos (el sello de Tuya se
truncaba a segundos y la decisión comparaba a segundos), dejando la puerta abierta en el croquis
3–5 s tras un cierre físico. Evidencia: 18 casos históricos `last_close_at == last_open_at` en
un OPEN aplicado tras un CLOSED del mismo segundo.

### TSK-F58-01: Specs y trazabilidad
- **Cambio**: `requirements.md` (RF-65, RF-44.1.4), `design.md` (§2.1, §2.4, §22),
  `contracts.md` (precisión de `occurred_at`), `tasks.md`, `AGENTS.md`.
- **RF**: RF-65.1/65.2/65.3.
- **Test propio**: revisión + regresión.

### TSK-F58-02: Sello del dispositivo con ms
- **Cambio**: `src/Infrastructure/Gateways/Sensor/TuyaSensorIngress.php` — `tsToIso()` conserva
  ms (`Y-m-d\TH:i:s.v\Z`) con fallback a segundos (10 dígitos).
- **RF**: RF-65.1.1.
- **Test propio**: `tests/Unit/TuyaSensorIngressTest.php` (nuevo).

### TSK-F58-03: Decisión y parsers en ms
- **Cambio**: `src/Domain/Presence/SensorEventDecision.php` (`toEpoch` en ms; `fingerprint`
  floors a segundo), `IotSessionService::isoToMysqlUtc()`,
  `PresenceEventRepository::toMysqlUtc()` (aceptan fracción).
- **RF**: RF-65.2.1/65.2.2/65.2.3.
- **Test propio**: casos F58 en `tests/Unit/SensorEventDecisionTest.php` (BLOCK 1) +
  `IotSessionServiceTest.php`.

### TSK-F58-04: Regresión de llegada invertida
- **Cambio**: `bin/run-tests.sh` — caso en `BLOCK 33`: CLOSED `.900` antes de OPEN `.100` del
  mismo segundo → gana CLOSED y el OPEN queda `applied=0/stale`; y el caso ascendente legítimo.
- **RF**: RF-65.3.3.
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

### TSK-F58-05: Verificación de campo
- **Cambio**: ninguno (protocolo en `design.md` §22.5): repetir apertura/cierre rápido y, si
  tardase, revisar `applied`/`discard_reason`/`meta.tuya_t`.
- **RF**: RF-65.3.1.
- **Test propio**: evidencia manual en la corrida de aceptación.

## Tabla resumen F58

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F58-01 | Specs y trazabilidad | RF-65.1/65.2/65.3 | `requirements/design/contracts/tasks.md`, `AGENTS.md` | revisión |
| F58-02 | Sello del dispositivo con ms | RF-65.1.1 | `TuyaSensorIngress.php` | unit PHP |
| F58-03 | Decisión y parsers en ms | RF-65.2 | `SensorEventDecision.php`, `IotSessionService.php`, `PresenceEventRepository.php` | unit PHP |
| F58-04 | Regresión de llegada invertida | RF-65.3.3 | `bin/run-tests.sh` (BLOCK 33) | regresión |
| F58-05 | Verificación de campo | RF-65.3.1 | `design.md` §22.5 | manual |

---

# Fase 59 — Un QR nuevo limpia el ciclo anterior (RF-66)

**Motivo**: tras una salida confirmada queda `cooldown_until` (+20 s) y estado IoT del ciclo
anterior; crear un QR nuevo (panel o real) sin resetear hacía que la coreografía mostrara
`ANTI_REENTRADA` (monigote dentro). Evidencia: `qr-test/create` a las 09:13:58 con cooldown
activo hasta 09:14:08; reproducción pura `cooldown=true → ANTI_REENTRADA (INSIDE)`.

### TSK-F59-01: Specs y trazabilidad
- **Cambio**: `requirements.md` (RF-66), `design.md` §23, `contracts.md` (semántica de
  creación/emisión), `tasks.md`, `AGENTS.md`.
- **RF**: RF-66.1/66.2/66.3.
- **Test propio**: revisión + regresión.

### TSK-F59-02: Limpieza compartida
- **Cambio**: `src/Domain/Rooms/RoomCycleResetterInterface.php` +
  `src/Domain/Rooms/RoomCycleResetter.php` (PDO): cooldown NULL + `iot_sessions` a UNKNOWN/null.
- **RF**: RF-66.1.1, RF-66.1.2, RF-66.3.2.
- **Test propio**: cobertura vía runner (BLOCK 19) + unit del servicio real.

### TSK-F59-03: Panel de pruebas
- **Cambio**: `QrTestController` — `doCreate()` limpia con el resetter; `create()` delega en
  `doCreate()` tras sus guardas; `reset()`/`roomsReset()` reutilizan el resetter.
- **RF**: RF-66.1.3.
- **Test propio**: `BLOCK 19` (create sucio → limpio) + regresión.

### TSK-F59-04: Emisión real
- **Cambio**: `QrIssueService::issue()` limpia antes de `insertReserved` (respetando
  `room_busy`); wiring en `public/index.php`.
- **RF**: RF-66.1.1/66.1.2.
- **Test propio**: `QrIssueServiceTest` (espía del resetter) + bloque de emisión del runner.

### TSK-F59-05: Panel UI
- **Cambio**: `public/dashboard.html` — `createTestQr()` usa `/dashboard-api/qr-test/reset`
  (reset+create) para que ambos botones garanticen el ciclo limpio.
- **RF**: RF-66.2.1.
- **Test propio**: verificación manual + regresión.

## Tabla resumen F59

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F59-01 | Specs y trazabilidad | RF-66.1/66.2/66.3 | `requirements/design/contracts/tasks.md`, `AGENTS.md` | revisión |
| F59-02 | Limpieza compartida | RF-66.1/66.3.2 | `Domain/Rooms/RoomCycleResetter*.php` | runner + unit |
| F59-03 | Panel de pruebas | RF-66.1.3 | `QrTestController.php` | BLOCK 19 |
| F59-04 | Emisión real | RF-66.1 | `QrIssueService.php`, `index.php` | unit + runner |
| F59-05 | Panel UI | RF-66.2.1 | `public/dashboard.html` | manual |

---

# Fase 60 — Tipo AlmacenBebidas, dispositivo CAMERA y pack (RF-67/68)

**Motivo**: base del almacén: tipo de habitación propio, kind `CAMERA` con subtipo de posición
(EXTERIOR/INTERIOR) y ventanas X/M del tipo.

### TSK-F60-01: Specs y trazabilidad
- **Cambio**: `requirements.md` (RF-67/68), `design.md` §24, `contracts.md` Fase 60, `tasks.md`.
- **RF**: RF-67, RF-68.
- **Test propio**: revisión.

### TSK-F60-02: Migración `0116_camera_device_kind.sql`
- **Cambio**: `devices.kind` ENUM + `CAMERA`; `devices.subtype VARCHAR(32) NULL AFTER kind`; índice
  `(kind, subtype)`.
- **RF**: RF-68.1, RF-68.2, RF-68.4.
- **Test propio**: consulta INFORMATION_SCHEMA / runner (BLOCK 44).

### TSK-F60-03: Migración `0117_roomtype_warehouse_windows.sql`
- **Cambio**: `room_types.warehouse_confirm_seconds` (40) y `warehouse_exterior_margin_seconds` (5).
- **RF**: RF-67.2.
- **Test propio**: validación de rangos (unit del RoomTypeService).

### TSK-F60-04: Dominio kind/subtype
- **Cambio**: `Device.php` (`KIND_CAMERA`, `allKinds`), `DeviceService::validateKind`/
  `validateSubtype`, whitelists de `subtype` en `DeviceRepository`/`DeviceService`/`DeviceController`.
- **RF**: RF-68.1/68.2/68.3.
- **Test propio**: `tests/Unit/DeviceCameraSubtypeTest.php`.

### TSK-F60-05: Migración `0120_warehouse_seed.sql`
- **Cambio**: seed tipo `ALMACEN_BEBIDAS` + pack `ALMACEN_BEBIDAS`; helper documentado (opcional)
  para crear la habitación y asignar el pack. Sin RTSP ni secretos.
- **RF**: RF-67.1/67.3/67.4.
- **Test propio**: runner (tipo y pack existen).

## Tabla resumen F60

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F60-01 | Specs y trazabilidad | RF-67/68 | `*.md` | revisión |
| F60-02 | Migración kind+subtype | RF-68.1/68.2/68.4 | `migrations/0116_*.sql` | BLOCK 44 |
| F60-03 | Migración ventanas de tipo | RF-67.2 | `migrations/0117_*.sql` | unit |
| F60-04 | Dominio kind/subtype | RF-68 | `Device.php`, `DeviceService.php`, `DeviceRepository.php` | unit |
| F60-05 | Seed tipo+pack | RF-67 | `migrations/0120_*.sql` | BLOCK 44 |

---

# Fase 61 — Gestión de cámaras y directo con go2rtc (RF-68/72)

**Motivo**: poder dar de alta cámaras (RTSP) y verlas en directo.

### TSK-F61-01: Instalación go2rtc + systemd
- **Cambio**: `bin/install-go2rtc.sh`, `/etc/go2rtc/go2rtc.yaml`,
  `deploy/systemd/cerraduras-go2rtc.service`; `GO2RTC_BASE_URL` en `.env.example`; arranque en
  `start-all.sh`.
- **RF**: RF-72.1.
- **Test propio**: `systemctl is-active cerraduras-go2rtc` + `GET :1984/api`.

### TSK-F61-02: Sincronización de streams
- **Cambio**: `bin/go2rtc-sync.php` (`PUT`/`DELETE /api/streams`), nombres
  `almacen_<room>_<position>`; sin log de URLs RTSP.
- **RF**: RF-72.3.
- **Test propio**: unit (construcción de nombre/opciones) + manual.

### TSK-F61-03: CRUD de cámaras `/almacen-api/cameras`
- **Cambio**: `WarehouseCameraController` (list/create/patch/delete/sync) + rutas en
  `public/index.php`; enmascarado de `rtsp_url` en listados públicos.
- **RF**: RF-68.3, RF-72.2, RF-74.5.
- **Test propio**: BLOCK 44 (crear/listar/editar/borrar).

### TSK-F61-04: Directo en el panel
- **Cambio**: mosaicos EXTERIOR/INTERIOR con `live_url` (go2rtc), carga bajo demanda y destrucción
  al cerrar; indicador de grabación.
- **RF**: RF-72.2/72.4.
- **Test propio**: verificación manual (aceptación).

## Tabla resumen F61

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F61-01 | go2rtc + systemd | RF-72.1 | `bin/install-go2rtc.sh`, unit systemd | manual |
| F61-02 | Sync de streams | RF-72.3 | `bin/go2rtc-sync.php` | unit + manual |
| F61-03 | CRUD cámaras | RF-72.2 | `WarehouseCameraController.php`, `index.php` | BLOCK 44 |
| F61-04 | Directo en panel | RF-72.2/72.4 | `public/almacen.html`, `assets/almacen.js` | manual |

---

# Fase 62 — Permisos rol + excepción por empleado (RF-69)

**Motivo**: conceder/denegar acceso al almacén a un rol o a un empleado concreto.

### TSK-F62-01: Migración `0118_worker_room_overrides.sql`
- **Cambio**: tabla de excepciones con UNIQUE(worker_id, room_type_id).
- **RF**: RF-69.2.
- **Test propio**: BLOCK 44.

### TSK-F62-02: `WarehouseAccessPolicy` (pura) + tests
- **Cambio**: `src/Domain/Workers/WarehouseAccessPolicy.php`; repositorio de overrides.
- **RF**: RF-69.1/69.3/69.6.
- **Test propio**: `tests/Unit/WarehouseAccessPolicyTest.php`.

### TSK-F62-03: Enforcement en la validación de QR
- **Cambio**: `WorkerQrService::validate()` usa la política antes de abrir; `WorkerService`
  delega; registro de visita `DENIED` (engancha con F63).
- **RF**: RF-69.4, RF-70.4.
- **Test propio**: `WorkerTest`/BLOCK 44 (rol allow + override DENY → 403).

### TSK-F62-04: Endpoints y UI de permisos
- **Cambio**: `/almacen-api/access` (GET) + `PUT .../role` + `PUT .../worker`; tabla/buscador en
  `almacen.html`.
- **RF**: RF-69.5, RF-74.5.
- **Test propio**: BLOCK 44 + manual.

## Tabla resumen F62

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F62-01 | Migración overrides | RF-69.2 | `migrations/0118_*.sql` | BLOCK 44 |
| F62-02 | Política pura | RF-69.1/69.3 | `Domain/Workers/WarehouseAccessPolicy.php` | unit |
| F62-03 | Enforcement QR | RF-69.4 | `WorkerQrService.php`, `WorkerService.php` | BLOCK 44 |
| F62-04 | API+UI permisos | RF-69.5 | `WarehouseAccessController.php`, panel | BLOCK 44 |

---

# Fase 63 — Visitas y motor de grabación (RF-70/71)

**Motivo**: decidir cuándo grabar cada cámara y documentar cada visita.

### TSK-F63-01: Migración `0119_warehouse_visits_recordings.sql`
- **Cambio**: `warehouse_visits`, `camera_recordings`, `warehouse_state` (+ índices).
- **RF**: RF-70.1/70.2, RF-73.1 (soporte).
- **Test propio**: BLOCK 44.

### TSK-F63-02: `WarehouseRecordingDecision` (pura) + tests
- **Cambio**: clase de decisión con la tabla de §27.2; acciones tipadas.
- **RF**: RF-71.1–71.8.
- **Test propio**: `tests/Unit/WarehouseRecordingDecisionTest.php` (casos A–D + límites).

### TSK-F63-03: `WarehouseRecordingService` + enganches
- **Cambio**: servicio transaccional (`FOR UPDATE` sobre `warehouse_state`); enganches en
  `WorkerQrService` (`QR_OK`) e `IotSessionService` post-commit (door/presence); filtra por tipo
  `ALMACEN_BEBIDAS`.
- **RF**: RF-70.4/70.5, RF-71.1–71.8.
- **Test propio**: `IotSessionServiceTest` (no-almacén intacto) + BLOCK 44 (NO_SHOW).

### TSK-F63-04: Endpoints de visitas
- **Cambio**: `/almacen-api/visits` y `/visits/{id}` con filtros y grabaciones.
- **RF**: RF-70.3, RF-74.5/74.6.
- **Test propio**: BLOCK 44.

## Tabla resumen F63

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F63-01 | Migración visits/recordings/state | RF-70.1/70.2 | `migrations/0119_*.sql` | BLOCK 44 |
| F63-02 | Motor puro | RF-71 | `Domain/Warehouse/WarehouseRecordingDecision.php` | unit |
| F63-03 | Servicio + hooks | RF-70/71 | `WarehouseRecordingService.php`, `WorkerQrService.php`, `IotSessionService.php` | unit + BLOCK 44 |
| F63-04 | Endpoints visitas | RF-70.3 | `WarehouseVisitController.php` | BLOCK 44 |

---

# Fase 64 — Recorder daemon y retención (RF-73)

**Motivo**: materializar el vídeo con ffmpeg y no llenar el disco en pruebas.

### TSK-F64-01: Daemon `warehouse-recorder`
- **Cambio**: `bin/warehouse-recorder.php` + `deploy/systemd/cerraduras-warehouse-recorder.service`;
  gestión en `start-all.sh`/`stop-all.sh`; reconciliación al arranque.
- **RF**: RF-73.1/73.2.
- **Test propio**: manual + `system-status` incluye el servicio.

### TSK-F64-02: Ciclo ffmpeg
- **Cambio**: `PENDING→RECORDING→SAVED|DISCARDED|FAILED`, `.tmp`+rename, poster JPEG, señales de
  parada/descarte.
- **RF**: RF-73.1/73.2.
- **Test propio**: con fichero/stream de prueba local (sin cámara real) en BLOCK 44.

### TSK-F64-03: Retención configurable
- **Cambio**: `bin/warehouse-retention.php`; `system_settings.warehouse.retention_days` (1 pruebas;
  0 = sin borrado).
- **RF**: RF-73.3.
- **Test propio**: unit/runner con ficheros viejos simulados.

### TSK-F64-04: Servido de clips
- **Cambio**: `/almacen-api/recordings/{id}/video|poster` con `Range`/`ETag`/anti-traversal.
- **RF**: RF-73.4.
- **Test propio**: BLOCK 44 (Range sobre MP4 de prueba).

## Tabla resumen F64

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F64-01 | Daemon recorder | RF-73.1/73.2 | `bin/warehouse-recorder.php`, unit systemd | manual |
| F64-02 | Ciclo ffmpeg | RF-73.1/73.2 | `bin/warehouse-recorder.php` | BLOCK 44 |
| F64-03 | Retención | RF-73.3 | `bin/warehouse-retention.php` | unit |
| F64-04 | Servido clips | RF-73.4 | `WarehouseRecordingController.php` | BLOCK 44 |

---

# Fase 65 — Panel `/almacen` (RF-74/75)

**Motivo**: una sola vista para ver y controlar el almacén.

### TSK-F65-01: Ruta + página + assets
- **Cambio**: `GET /almacen`, `public/almacen.html`, `public/assets/almacen.js` (una vista,
  responsiva, CSS embebido).
- **RF**: RF-74.1/74.4.
- **Test propio**: BLOCK 44 (`GET /almacen` 200 text/html).

### TSK-F65-02: Estado + SSE
- **Cambio**: `/almacen-api/state` + `AlmacenEventStreamController` (bypass middleware, ping 5 s,
  `max_lifetime` 60 s); reconexión/fallback en el cliente.
- **RF**: RF-74.2/74.3.
- **Test propio**: manual (SSE) + BLOCK 44 (`state`).

### TSK-F65-03: Visitas y reproducción
- **Cambio**: listado con filtros y reproducción conjunta entrada/salida (2×2) con `<video>`,
  poster y descarga.
- **RF**: RF-70.3, RF-74.6.
- **Test propio**: manual.

### TSK-F65-04: Permisos y controles
- **Cambio**: UI de permisos (rol/empleado) + abrir puerta + sincronizar cámaras + salud.
- **RF**: RF-69.5, RF-74.5, RF-75.3/75.8/75.9.
- **Test propio**: manual + BLOCK 44 (endpoints).

### TSK-F65-05: Backlog RF-75 (deseables)
- **Cambio**: registrar como backlog las mejoras (métricas, export CSV, snapshots, multi-almacén,
  inventario/temperatura/audio). Endpoints concretos se congelarán al implementarlas.
- **RF**: RF-75.
- **Test propio**: n/a (documentado).

## Tabla resumen F65

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F65-01 | Página /almacen | RF-74.1/74.4 | `public/almacen.html`, `assets/almacen.js`, `index.php` | BLOCK 44 |
| F65-02 | Estado + SSE | RF-74.2/74.3 | `AlmacenEventStreamController.php` | BLOCK 44 + manual |
| F65-03 | Visitas UI | RF-70.3/74.6 | `assets/almacen.js` | manual |
| F65-04 | Permisos/controles UI | RF-69.5 | `assets/almacen.js`, `Warehouse*Controller.php` | BLOCK 44 |
| F65-05 | Backlog RF-75 | RF-75 | `docs`/`tasks.md` | n/a |

---

# Fase 66 — Pruebas, trazabilidad y cierre (RF-76)

**Motivo**: verificación acumulada y no regresión.

### TSK-F66-01: Unit tests puros
- **Cambio**: `WarehouseRecordingDecisionTest.php`, `WarehouseAccessPolicyTest.php`,
  `DeviceCameraSubtypeTest.php`.
- **RF**: RF-76.2.
- **Test propio**: BLOQUE 1 del runner (autodescubierto).

### TSK-F66-02: BLOCK 44 del runner
- **Cambio**: `api/bin/run-tests.sh` nuevo bloque F60–F66 (tipo, cámaras, permisos, visita NO_SHOW,
  `/almacen` 200, `state`, `visits`, `Range`).
- **RF**: RF-76.2.
- **Test propio**: el propio bloque.

### TSK-F66-03: AGENTS.md, arranque y regresión
- **Cambio**: `AGENTS.md` (tabla de fases + F60–F66), `start-all.sh` (go2rtc + recorder),
  `stop-all.sh`; ejecutar regresión completa.
- **RF**: RF-76.3.
- **Test propio**: `bash bin/run-tests.sh` → 0 failures.

## Tabla resumen F66

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F66-01 | Unit tests | RF-76.2 | `tests/Unit/*` | BLOQUE 1 |
| F66-02 | BLOCK 44 | RF-76.2 | `bin/run-tests.sh` | runner |
| F66-03 | Docs + arranque + regresión | RF-76.3 | `AGENTS.md`, `start-all.sh`, `stop-all.sh` | regresión |

---

## Orden de ejecución y dependencias (F60–F66)

```
F60 (tipo+cámara+pack)
  └─> F61 (cámaras + go2rtc)
  └─> F62 (permisos)  ─────────────┐
  └─> F63 (visitas + motor) ───────┤
  └─> F64 (recorder + retención) ──┴─> F65 (panel /almacen) ─> F66 (tests + cierre)
```
- F60 es prerequisito de todas.
- F62 y F63 pueden solaparse; F64 depende de F63 (necesita `camera_recordings`).
- F65 consume todo lo anterior; F66 cierra con la regresión completa.
- **Aceptación manual** (no en runner): directo go2rtc con cámara real, grabación real por los
  casos A–D, retención de 1 día y reproducción con seek.

---

# Fase 67 — Croquis en vivo del almacén (RF-77)

**Dependencias**: F65 (panel `/almacen`, `/almacen-api/state` y SSE) y F56 (`Choreography.resolveDoorOpen`).

## TSK-F67-01: Specs Fase 67
- **Cambio**: `requirements.md` (RF-77), `design.md` (§31), `contracts.md` (Fase 67),
  `tasks.md` (esta fase).
- **RF**: RF-77.
- **Test propio**: revisión de trazabilidad (sin ejecución).

## TSK-F67-02: Bloque `live` en el backend
- **Cambio**: `api/src/Http/Controllers/WarehouseStateController.php` — añadir `live` (lectura de
  `iot_sessions` + `devices.meta_json.switch_state`); `api/src/Http/Controllers/AlmacenEventStreamController.php`
  — incluir `live` en el fingerprint.
- **RF**: RF-77.3, RF-77.4.
- **Test propio**: BLOCK 45 (`/almacen-api/state` contiene `"live"`).

## TSK-F67-03: Lógica pura del croquis
- **Cambio**: nuevo `api/public/assets/croquis-logic.js` (UMD, `deriveCroquis`) reutilizando
  `Choreography.resolveDoorOpen`.
- **RF**: RF-77.1, RF-77.2, RF-77.5.
- **Test propio**: `api/tests/Unit/croquis-logic.test.js` (Node) → `0 failed`.

## TSK-F67-04: Markup + CSS del croquis
- **Cambio**: `api/public/almacen.html` — `.directo-wrap`, `.cam.croquis-card`, SVG, chips,
  `#croquis-meta`, CSS nuevo y `<script src="/assets/croquis-logic.js">`.
- **RF**: RF-77.1, RF-77.2, RF-77.6.
- **Test propio**: BLOCK 45 (HTML contiene `croquis-svg`).

## TSK-F67-05: Render en vivo
- **Cambio**: `api/public/assets/almacen.js` — `renderCroquis()`, `renderCroquisMeta()`, helpers,
  enganche en `applyState()` y segundero de `#croquis-meta`.
- **RF**: RF-77.1, RF-77.2, RF-77.4.
- **Test propio**: `croquis-logic.test.js` + verificación manual del panel.

## TSK-F67-06: Runner, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (BLOCK 45), `AGENTS.md` (fila F67);
  ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-77.7.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F67

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F67-01 | Specs | RF-77 | `.specs/specs/*` | revisión |
| F67-02 | Bloque `live` backend | RF-77.3/4 | `WarehouseStateController.php`, `AlmacenEventStreamController.php` | BLOCK 45 |
| F67-03 | Lógica pura | RF-77.1/2/5 | `assets/croquis-logic.js` | unit Node |
| F67-04 | Markup + CSS | RF-77.1/2/6 | `almacen.html` | BLOCK 45 |
| F67-05 | Render en vivo | RF-77.1/2/4 | `assets/almacen.js` | unit + manual |
| F67-06 | Runner + docs + regresión | RF-77.7 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución y dependencias (F67)

```
F67-01 (specs)
  └─> F67-02 (backend live)
  └─> F67-03 (lógica pura)
        └─> F67-04 (markup/CSS) ─> F67-05 (render) ─> F67-06 (runner + regresión)
```

---

# Fase 68 — Reproducción de visitas (RF-78)

**Dependencias**: F63 (visitas + grabaciones), F64 (vídeo/retención), F65 (panel/`visits/{id}`) y
F67 (croquis).

## TSK-F68-01: Specs Fase 68
- **Cambio**: `requirements.md` (RF-78), `design.md` (§32), `contracts.md` (Fase 68),
  `tasks.md` (esta fase).
- **RF**: RF-78.
- **Test propio**: revisión de trazabilidad.

## TSK-F68-02: `requested_at` en el contrato de visitas
- **Cambio**: `api/src/Http/Controllers/WarehouseVisitController.php` — seleccionar y exponer
  `requested_at` en `recordings[]` (aditivo).
- **RF**: RF-78.7.
- **Test propio**: BLOCK 46 (`GET /almacen-api/visits/{id}` incluye `requested_at`).

## TSK-F68-03: Lógica pura de la línea de tiempo
- **Cambio**: nuevo `api/public/assets/visit-playback.js` (`buildVisitTimeline`, `frameAt`).
- **RF**: RF-78.2, RF-78.3, RF-78.6, RF-78.8.
- **Test propio**: `api/tests/Unit/visit-playback.test.js` (Node) → `0 failed`.

## TSK-F68-04: Banda de tiempo, lector QR y CSS
- **Cambio**: `api/public/almacen.html` — `.directo-right`, banda `#play-timeline`, marcadores,
  lector QR en el SVG, clases de fase del monigote y CSS; carga `visit-playback.js`.
- **RF**: RF-78.2, RF-78.3.
- **Test propio**: BLOCK 46 (estáticos de markup).

## TSK-F68-05: Controlador de reproducción y sincronía
- **Cambio**: `api/public/assets/almacen.js` — `applyCroquisView`, `playVisit`, `togglePlay`,
  `seek`, `setSpeed`, `exitPlayback`, `renderCamerasReplay`, botón ▶ por visita.
- **RF**: RF-78.1, RF-78.4, RF-78.5, RF-78.6.
- **Test propio**: `visit-playback.test.js` + verificación manual.

## TSK-F68-06: Runner, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (BLOCK 46) + `AGENTS.md`; ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-78.9.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F68

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F68-01 | Specs | RF-78 | `.specs/specs/*` | revisión |
| F68-02 | `requested_at` | RF-78.7 | `WarehouseVisitController.php` | BLOCK 46 |
| F68-03 | Lógica pura | RF-78.2/3/6/8 | `assets/visit-playback.js` | unit Node |
| F68-04 | Banda + QR + CSS | RF-78.2/3 | `almacen.html` | BLOCK 46 |
| F68-05 | Reproducción + sync | RF-78.1/4/5/6 | `assets/almacen.js` | unit + manual |
| F68-06 | Runner + docs + regresión | RF-78.9 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución y dependencias (F68)

```
F68-01 (specs)
  └─> F68-02 (requested_at)
  └─> F68-03 (lógica pura)
        └─> F68-04 (banda/CSS) ─> F68-05 (reproducción) ─> F68-06 (runner + regresión)
```

---

# Fase 69 — Vista en directo y encendido de cámaras (RF-79)

**Dependencias**: F61 (gestión de cámaras/go2rtc), F67 (croquis en vivo) y F68 (reproducción).

## TSK-F69-01: Specs Fase 69
- **Cambio**: `requirements.md` (RF-79), `design.md` (§33), `contracts.md`, `tasks.md`.
- **RF**: RF-79.
- **Test propio**: revisión de trazabilidad.

## TSK-F69-02: Botón "Ver en directo"
- **Cambio**: `api/public/almacen.html` — `#btn-live` en la cabecera con punto de estado y estilos.
- **RF**: RF-79.1, RF-79.4.
- **Test propio**: BLOCK 47 (estáticos).

## TSK-F69-03: `goLive` + `ensureCamerasLive`
- **Cambio**: `api/public/assets/almacen.js` — `goLive()` (cierra reproducción, enciende cámaras
  apagadas, sincroniza, re-renderiza) y enganche con "Volver en vivo".
- **RF**: RF-79.2, RF-79.3, RF-79.5.
- **Test propio**: BLOCK 47 + verificación manual.

## TSK-F69-04: Encender cámaras reales
- **Cambio**: operación de datos (`enabled=true` + `sync`) sobre las cámaras del almacén.
- **RF**: RF-79.3.
- **Test propio**: `GET /almacen-api/state` con `enabled=true` y `live_url`.

## TSK-F69-05: Runner, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (BLOCK 47) + `AGENTS.md`; ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-79.6.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F69

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F69-01 | Specs | RF-79 | `.specs/specs/*` | revisión |
| F69-02 | Botón cabecera | RF-79.1/4 | `almacen.html` | BLOCK 47 |
| F69-03 | `goLive`/encendido | RF-79.2/3/5 | `assets/almacen.js` | BLOCK 47 |
| F69-04 | Encender cámaras | RF-79.3 | datos runtime | `state` |
| F69-05 | Runner + docs + regresión | RF-79.6 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución (F69)

```
F69-01 (specs) ─> F69-02 (botón) ─> F69-03 (goLive) ─> F69-04 (encender) ─> F69-05 (runner + regresión)
```

---

# Fase 70 — Directo de cámaras por MJPEG (RF-80)

**Dependencias**: F61 (cámaras/go2rtc), F69 (encendido de cámaras). Referencia:
`reconocimientoFacial/live/mjpeg-stream.js` + Apache `ProxyPass`.

## TSK-F70-01: Specs Fase 70
- **Cambio**: `requirements.md` (RF-80), `design.md` (§34), `contracts.md`, `tasks.md`.
- **RF**: RF-80.
- **Test propio**: revisión de trazabilidad.

## TSK-F70-02: Servidor MJPEG
- **Cambio**: nuevo `api/bin/cameras-live.js` (ffmpeg por cámara, fan-out, `/live`, `/status`,
  parser puro `extractJpegFrames`).
- **RF**: RF-80.1, RF-80.6.
- **Test propio**: `api/tests/Unit/cameras-live.test.js` (Node) → 0 failed.

## TSK-F70-03: systemd + arranque
- **Cambio**: `docs/systemd/cerraduras-cameras-live.service`; `start-all.sh`/`stop-all.sh`;
  `.env.example` (variables `CAMERAS_LIVE_*`).
- **RF**: RF-80.3.
- **Test propio**: BLOCK 48 (unit/systemd estáticos).

## TSK-F70-04: `mjpeg_url` en la API
- **Cambio**: `WarehouseStateController` y `WarehouseCameraController` (aditivo).
- **RF**: RF-80.4.
- **Test propio**: BLOCK 48 (HTTP `state.cameras[].mjpeg_url`).

## TSK-F70-05: Panel con `<img>`
- **Cambio**: `api/public/assets/almacen.js` y `almacen.html` (CSS `.mjpeg`, "sin señal",
  fallback iframe).
- **RF**: RF-80.5.
- **Test propio**: BLOCK 48 (estáticos) + verificación manual.

## TSK-F70-06: Apache proxy
- **Cambio**: vhost `cerraduras.josue.ink` (443): `ProxyPass /almacen-live → 127.0.0.1:8086/live`.
- **RF**: RF-80.2.
- **Test propio**: `curl -I https://cerraduras.josue.ink/almacen-live` sensible a
  `multipart/x-mixed-replace` (SKIP si no responde).

## TSK-F70-07: Runner, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (BLOCK 48) + `AGENTS.md`; ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-80.7.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F70

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F70-01 | Specs | RF-80 | `.specs/specs/*` | revisión |
| F70-02 | Servidor MJPEG | RF-80.1/6 | `bin/cameras-live.js` | unit Node |
| F70-03 | systemd + arranque | RF-80.3 | `docs/systemd/*`, `start-all.sh`, `stop-all.sh`, `.env.example` | BLOCK 48 |
| F70-04 | `mjpeg_url` | RF-80.4 | `WarehouseStateController.php`, `WarehouseCameraController.php` | BLOCK 48 |
| F70-05 | Panel `<img>` | RF-80.5 | `almacen.html`, `assets/almacen.js` | BLOCK 48 |
| F70-06 | Apache proxy | RF-80.2 | vhost Apache | curl |
| F70-07 | Runner + docs + regresión | RF-80.7 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución (F70)

```
F70-01 (specs) ─> F70-02 (servidor MJPEG) ─> F70-03 (systemd) ─> F70-04 (mjpeg_url)
   ─> F70-05 (panel) ─> F70-06 (Apache) ─> F70-07 (runner + regresión)
```

---

# Fase 71: Presencia real del almacén y frescura de señal (RF-81 / RF-82)

## TSK-F71-01: Specs
- **Cambio**: `requirements.md` (RF-81/82), `design.md` (§35), `contracts.md` (Fase 71),
  `tasks.md`; fila en `AGENTS.md`.
- **RF**: RF-81, RF-82.
- **Test propio**: revisión de trazabilidad.

## TSK-F71-02: Credibilidad de presencia del almacén
- **Cambio**: `api/src/Domain/Presence/IotSessionService.php` — `presenceContext()` con
  cortocircuito `isWarehouseRoom()`; omitir `anomalyService` en salas de almacén.
- **RF**: RF-81.1, RF-81.2, RF-81.3, RF-81.4, RF-81.5.
- **Test propio**: casos F71 en `IotSessionServiceTest.php`.

## TSK-F71-03: Visita por presencia confirmada
- **Cambio**: `api/src/Domain/Warehouse/WarehouseRecordingDecision.php` — `IDLE + EV_PRESENT`
  añade `A_CONFIRM_ENTRY`.
- **RF**: RF-81.3.
- **Test propio**: `WarehouseRecordingDecisionTest.php` (test C).

## TSK-F71-04: Frescura en `live`
- **Cambio**: `api/src/Http/Controllers/WarehouseStateController.php` —
  `door_age_seconds`/`presence_age_seconds` aditivos.
- **RF**: RF-82.1, RF-82.3.
- **Test propio**: BLOCK 49 (HTTP `state.live.*_age_seconds`).

## TSK-F71-05: Croquis con "sin datos"
- **Cambio**: `api/public/assets/croquis-logic.js` (`DOOR_STALE_SECONDS`, chip "PUERTA SIN
  DATOS"); `api/public/assets/almacen.js` si procede.
- **RF**: RF-82.2.
- **Test propio**: `croquis-logic.test.js`.

## TSK-F71-06: Runner, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (BLOCK 49) + `AGENTS.md`; ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-82.4.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F71

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F71-01 | Specs | RF-81/82 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F71-02 | Presencia almacén | RF-81 | `IotSessionService.php` | unit PHP |
| F71-03 | Visita por presencia | RF-81.3 | `WarehouseRecordingDecision.php` | unit PHP |
| F71-04 | Frescura `live` | RF-82.1/3 | `WarehouseStateController.php` | BLOCK 49 |
| F71-05 | Croquis sin datos | RF-82.2 | `croquis-logic.js`, `almacen.js` | unit Node |
| F71-06 | Runner + regresión | RF-82.4 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución (F71)

```
F71-01 (specs) ─> F71-02 (presencia almacén) ─> F71-03 (visita) ─> F71-04 (frescura)
   ─> F71-05 (croquis) ─> F71-06 (runner + regresión)
```

---

# Fase 72: Estado persistente de la puerta y resync periódico (RF-83 / RF-84)

## TSK-F72-01: Specs
- **Cambio**: `requirements.md` (RF-83/84, deroga RF-82.2), `design.md` (§36), `contracts.md`,
  `tasks.md`; fila en `AGENTS.md`.
- **RF**: RF-83, RF-84.
- **Test propio**: revisión de trazabilidad.

## TSK-F72-02: Croquis con estado persistente
- **Cambio**: `api/public/assets/croquis-logic.js` — quitar `DOOR_STALE_SECONDS`/`doorStale` del
  chip y la descripción; la puerta muestra el último estado conocido.
- **RF**: RF-83.1, RF-83.2, RF-83.3.
- **Test propio**: `tests/Unit/croquis-logic.test.js` (casos F72).

## TSK-F72-03: Ajuste de tests F71
- **Cambio**: `tests/Unit/croquis-logic.test.js` — los casos de "puerta vieja" pasan a exigir
  `PUERTA CERRADA`/`PUERTA ABIERTA`; solo sin estado → `PUERTA SIN DATOS`.
- **RF**: RF-83.
- **Test propio**: mismo archivo.

## TSK-F72-04: Resync periódico del sensor de puerta
- **Cambio**: `api/bin/tuya-pulsar-consumer/index.js` — `DOOR_RESYNC_MS`,
  `periodicDoorResyncDue()`, `lastDoorResyncAt`, `resyncKnownDevices(reason, kinds)`, chequeo de
  presupuesto y timer en `start()`.
- **RF**: RF-84.1, RF-84.2, RF-84.3, RF-84.4.
- **Test propio**: `tests/Unit/tuya-pulsar-consumer.test.js`.

## TSK-F72-05: Runner, `.env.example`, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (**BLOCK 50**; ajustar **BLOCK 49**), `.env.example`
  (`CONSUMER_DOOR_RESYNC_MS`), `AGENTS.md`.
- **RF**: RF-84.5.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F72

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F72-01 | Specs | RF-83/84 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F72-02 | Croquis persistente | RF-83 | `croquis-logic.js` | unit Node |
| F72-03 | Ajuste tests F71 | RF-83 | `croquis-logic.test.js` | unit Node |
| F72-04 | Resync periódico | RF-84 | `tuya-pulsar-consumer/index.js` | unit Node |
| F72-05 | Runner + env + regresión | RF-84.5 | `bin/run-tests.sh`, `.env.example`, `AGENTS.md` | regresión |

## Orden de ejecución (F72)

```
F72-01 (specs) ─> F72-02 (croquis) ─> F72-03 (tests) ─> F72-04 (resync)
   ─> F72-05 (runner + env + regresión)
```

---

# Fase 73: Tope de grabación en pruebas y purga del almacén (RF-85 / RF-86)

## TSK-F73-01: Specs
- **Cambio**: `requirements.md` (RF-85/86), `design.md` (§37), `contracts.md`, `tasks.md`,
  `AGENTS.md`.
- **RF**: RF-85, RF-86.
- **Test propio**: revisión.

## TSK-F73-02: Tope de duración en el servicio y el recorder
- **Cambio**: `api/src/Domain/Warehouse/WarehouseRecordingService.php` —
  `enforceRecordingCap(int $maxSeconds): int`; `api/bin/warehouse-recorder.php` — leer
  `WAREHOUSE_MAX_RECORDING_SECONDS` y llamar al tope en cada tick.
- **RF**: RF-85.1, RF-85.2, RF-85.3, RF-85.4.
- **Test propio**: `tests/Unit/WarehouseRecordingCapTest.php`.

## TSK-F73-03: Herramienta de purga
- **Cambio**: `api/bin/warehouse-purge.php` (nuevo).
- **RF**: RF-86.1, RF-86.2.
- **Test propio**: BLOCK 51 (purga de sala de prueba y restauración).

## TSK-F73-04: Runner, `.env.example` y regresión
- **Cambio**: `api/bin/run-tests.sh` (**BLOCK 51**), `api/.env.example`
  (`WAREHOUSE_MAX_RECORDING_SECONDS`), `docs/ops.md`.
- **RF**: RF-85.3, RF-86.3.
- **Test propio**: regresión completa → `0 failures`.

---

## Tabla resumen F73

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F73-01 | Specs | RF-85/86 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F73-02 | Tope de duración | RF-85 | `WarehouseRecordingService.php`, `warehouse-recorder.php` | unit PHP |
| F73-03 | Purga total | RF-86 | `warehouse-purge.php` | BLOCK 51 |
| F73-04 | Runner + env + docs | RF-85.3, RF-86.3 | `run-tests.sh`, `.env.example`, `docs/ops.md` | regresión |

## Orden de ejecución (F73)

```
F73-01 (specs) ─> F73-02 (tope) ─> F73-03 (purga) ─> F73-04 (runner + env + regresión)
```

---

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

> **Nota**: F72-04 (resync periódico) queda **derogado** por RF-87 (F74). El croquis persistente
> (F72-02/F72-03) se mantiene.

## TSK-F74-01: Specs
- **Cambio**: `requirements.md` (RF-87; RF-84 derogado), `design.md` (§38), `contracts.md`,
  `tasks.md`; `AGENTS.md`.
- **RF**: RF-87.
- **Test propio**: revisión de trazabilidad.

## TSK-F74-02: Eliminar el resync periódico del consumer
- **Cambio**: `api/bin/tuya-pulsar-consumer/index.js` — revertir a su forma pre-F72 (sin
  `DOOR_RESYNC_MS`, sin helpers de cuota, sin `loadDoorResyncDevices`, sin `resyncDoorPeriodic`,
  sin `setInterval` de sondeo). Se mantiene el resync puntual `ws-open`.
- **RF**: RF-87.1, RF-87.2, RF-87.3.
- **Test propio**: `tests/Unit/tuya-pulsar-consumer.test.js` (ausencia de helpers periódicos).

## TSK-F74-03: Limpiar `.env.example` y tests
- **Cambio**: `api/.env.example` (sin `CONSUMER_DOOR_RESYNC_MS`),
  `tests/Unit/tuya-pulsar-consumer.test.js` (quitar casos F72 de periodicidad).
- **RF**: RF-87.1.
- **Test propio**: unit Node.

## TSK-F74-04: Runner y regresión
- **Cambio**: `api/bin/run-tests.sh` (**BLOCK 50** verifica la ausencia de resync periódico) +
  `AGENTS.md`; ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-87.4.
- **Test propio**: regresión completa → `0 failures`.

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

## Tabla resumen F74

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F74-01 | Specs | RF-87 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F74-02 | Quitar resync periódico | RF-87.1/2/3 | `tuya-pulsar-consumer/index.js` | unit Node |
| F74-03 | Limpiar env y tests | RF-87.1 | `.env.example`, `tuya-pulsar-consumer.test.js` | unit Node |
| F74-04 | Runner + regresión | RF-87.4 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución (F74)

```
F74-01 (specs) ─> F74-02 (consumer) ─> F74-03 (env/tests) ─> F74-04 (runner + regresión)
```

---

# Fase 75: Refresco de sensores del almacén bajo demanda (RF-88/89/90)

## TSK-F75-01: Specs
- **Cambio**: `requirements.md` (RF-88/89/90), `design.md` (§39), `contracts.md`, `tasks.md`,
  `AGENTS.md`.
- **RF**: RF-88, RF-89, RF-90.
- **Test propio**: revisión de trazabilidad.

## TSK-F75-02: Presencia estricta del almacén
- **Cambio**: `api/src/Domain/Presence/SensorEventDecision.php` (flag `warehousePresence`),
  `api/src/Domain/Presence/IotSessionService.php` (pasar el flag).
- **RF**: RF-89.
- **Test propio**: `SensorEventDecisionTest.php`, `IotSessionServiceTest.php`.

## TSK-F75-03: Endpoint + panel de refresco
- **Cambio**: `api/public/index.php` (ruta `POST /almacen-api/sensors/refresh` con cooldown),
  `api/public/assets/almacen.js` (una lectura al abrir + botón), `api/public/almacen.html` (botón),
  `api/.env.example` (`ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS`).
- **RF**: RF-88.
- **Test propio**: BLOCK 52 (estáticos + HTTP guardado).

## TSK-F75-04: La regresión no borra el estado del almacén
- **Cambio**: `api/bin/run-tests.sh` `_e2e_normalize`/`_e2e_cleanup` (snapshot/restore de
  `iot_sessions`, no borrar `presence_events` en salas de almacén) + **BLOCK 52**.
- **RF**: RF-90.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F75

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F75-01 | Specs | RF-88/89/90 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F75-02 | Presencia estricta | RF-89 | `SensorEventDecision.php`, `IotSessionService.php` | unit PHP |
| F75-03 | Refresh + panel | RF-88 | `index.php`, `almacen.js`, `almacen.html`, `.env.example` | BLOCK 52 |
| F75-04 | Runner sin wipe | RF-90 | `run-tests.sh` | regresión |

## Orden de ejecución (F75)

```
F75-01 (specs) ─> F75-02 (presencia) ─> F75-03 (refresh+panel) ─> F75-04 (runner + regresión)
```

---

# Fase 76: Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

## TSK-F76-01: Specs
- **Cambio**: `requirements.md` (RF-91/92), `design.md` (§40), `contracts.md`, `tasks.md`,
  `AGENTS.md`.
- **RF**: RF-91, RF-92.
- **Test propio**: revisión.

## TSK-F76-02: Contexto de puerta en la presencia del almacén
- **Cambio**: `api/src/Domain/Presence/IotSessionService.php`
  (`warehousePresenceContext()`, retirar cortocircuito F71); `SensorEventDecision.php` (exigir
  contexto en la rama `warehousePresence`).
- **RF**: RF-91.
- **Test propio**: `SensorEventDecisionTest.php`, `IotSessionServiceTest.php`.

## TSK-F76-03: Ancla sin auto-justificación
- **Cambio**: `WarehouseRecordingServiceInterface::activeEnteredVisitAt()` +
  `WarehouseRecordingService` (solo `DOOR`/`QR`).
- **RF**: RF-92.
- **Test propio**: casos F76 (no requiere fakes nuevos; se cubre con el flujo de puerta).

## TSK-F76-04: Runner y regresión
- **Cambio**: `api/bin/run-tests.sh` (**BLOCK 52** con marcadores F76) + `AGENTS.md`; ejecutar
  `bash bin/run-tests.sh`.
- **RF**: RF-92.2.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F76

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F76-01 | Specs | RF-91/92 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F76-02 | Contexto de puerta | RF-91 | `IotSessionService.php`, `SensorEventDecision.php` | unit PHP |
| F76-03 | Ancla sin auto-justificación | RF-92 | `WarehouseRecordingService*.php` | unit PHP |
| F76-04 | Runner + regresión | RF-92.2 | `run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución (F76)

```
F76-01 (specs) ─> F76-02 (contexto) ─> F76-03 (ancla) ─> F76-04 (runner + regresión)
```

---

# Fase 77 — Correcciones del panel /almacen (RF-93..RF-100)

| Tarea | Descripción | RF | Archivos | Verificación |
|-------|-------------|----|----------|--------------|
| F77-00 | Specs F77 | RF-93..100 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F77-01 | Servido de clips (base `api/`) | RF-93 | `WarehouseRecordingController.php`, `WarehouseStateController.php`, `WarehouseClipPathTest.php` | unit PHP |
| F77-02 | Estado de puerta robusto (frescura real + STALE) | RF-94 | `WarehouseStateController.php`, `IotSessionService.php`, `croquis-logic.js` | unit PHP/JS |
| F77-03 | Replay coherente con tope | RF-95 | `visit-playback.js` | unit JS |
| F77-04 | Directo estable | RF-96 | `almacen.js`, `AlmacenEventStreamController.php` | unit + estático |
| F77-05 | Consumer: pong + presupuesto compartido | RF-97 | `tuya-pulsar-consumer/index.js` | unit JS |
| F77-06 | Purga sin huérfanos | RF-98 | `warehouse-recorder.php`, `warehouse-purge.php` | estático + manual |
| F77-07 | Luz inferida + detalle persistente + menores | RF-99/100 | `WarehouseStateController.php`, `croquis-logic.js`, `almacen.js` | unit JS + estático |
| F77-08 | Runner + regresión completa | RF-93..100 | `run-tests.sh`, `AGENTS.md` | `bash bin/run-tests.sh` |

## Orden de ejecución (F77)

```
F77-00 (specs) ─> F77-05 (consumer) ─> F77-01 (clips) ─> F77-02 (puerta)
              ─> F77-03 (replay) ─> F77-04 (directo) ─> F77-06 (purga)
              ─> F77-07 (luz/detalle) ─> F77-08 (runner + regresión)
```

## Estado de ejecución (F77)

- [x] F77-01 clips servidos + `WarehouseClipPathTest` (4/4)
- [x] F77-02 puerta robusta + `IotSessionServiceTest` (26/26) + `croquis-logic` (42/42)
- [x] F77-03 replay + `visit-playback` (63/63)
- [x] F77-04 directo estable (diff DOM + fingerprint)
- [x] F77-05 consumer pong/budget + `tuya-pulsar-consumer` (37/37)
- [x] F77-06 recorder aborta huérfanos
- [x] F77-07 luz inferida + detalle persistente
- [ ] F77-08 regresión completa (`run-tests.sh`)

---

## Fase 78 — Eliminación total del poller de presencia (RF-101)

**Objetivo**: garantizar que **no existe ningún poller** que sondee la API REST de Tuya en
continuo. La presencia es solo push (Pulsar) + sondas bajo demanda. Deroga el poller de F44/F46.

| Tarea | Descripción | RF | Archivos | Verificación |
|-------|-------------|----|----------|--------------|
| F78-00 | Specs F78 + regla inquebrantable | RF-101 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F78-01 | Borrar poller + manager + wrapper + diagnósticos continuos | RF-101 | `api/bin/{tuya-presence-poller.js,presence-poller-manager.sh,wrapper-poller.sh,tuya-presence-listen.js,tuya-presence-sensor-read.php}` | ausencia de ficheros |
| F78-02 | Borrar tests JS del poller | RF-101 | `api/tests/Unit/presence-poller-*.test.js` | `run-tests.sh` |
| F78-03 | Arranque/parada sin poller + guardia | RF-101 | `start-all.sh`, `stop-all.sh`, `smoke-test.sh`, `watchdog.sh`, `worker-loop.sh`, `docs/systemd/cerraduras-workers.service` | `bash -n` |
| F78-04 | Contrato `system-status` con 5 workers | RF-101 | `api/public/index.php`, `HealthController.php`, `contracts.md` | BLOCK 33 |
| F78-05 | Guardia anti-regresión en el runner | RF-101 | `run-tests.sh` (BLOCK 35) | marcadores F78 |
| F78-06 | Docs/runbooks sin referencias al poller | RF-101 | `docs/ops.md`, `docs/runbook.md`, `docs/tuya-account-migration.md`, `design.md` | revisión |

## Orden de ejecución (F78)

```
F78-00 (specs) ─> F78-01/02 (borrado) ─> F78-03 (arranque) ─> F78-04 (contrato)
              ─> F78-05 (runner) ─> F78-06 (docs) ─> regresión completa
```

## Estado de ejecución (F78)

- [ ] F78-00 specs
- [ ] F78-01 borrado scripts
- [ ] F78-02 borrado tests
- [ ] F78-03 arranque/parada/guardia
- [ ] F78-04 contrato 5 workers
- [ ] F78-05 runner (BLOCK 35)
- [ ] F78-06 docs/runbooks

---

## Fase 79 — Visitas fantasma del almacén (RF-102)

**Objetivo**: que el listado de `/almacen` solo contenga visitas reales. El motor no crea
visitas desde señales simuladas ni desde reenvíos de estado (resync); el runner no contamina
la sala/dispositivo de producción; el panel oculta los intentos sin entrada.

| Tarea | Descripción | RF | Archivos | Verificación |
|-------|-------------|----|----------|--------------|
| F79-00 | Specs F79 | RF-102 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F79-01 | Runner sin contaminar producción | RF-102.4 | `api/bin/run-tests.sh` (BLOCK 17, BLOCK 42) | BLOCK 42 S12 |
| F79-02 | Motor ignora SIMULATED/resync | RF-102.1/102.2 | `WarehouseRecordingService.php`, `IotSessionService.php`, `TuyaSensorIngress.php`, `tuya-pulsar-consumer/index.js` | unit PHP + JS |
| F79-03 | Visits oculta NO_SHOW DOOR por defecto | RF-102.3 | `WarehouseVisitController.php` | BLOCK 44 |
| F79-04 | Purga de fantasmas 78/79/81 | RF-102.5 | datos (`warehouse-purge`) | listado `/almacen` |

## Orden de ejecución (F79)

```
F79-00 (specs) ─> F79-01 (runner) ─> F79-02 (motor) ─> F79-03 (panel) ─> F79-04 (purga)
              ─> regresión completa
```

## Estado de ejecución (F79)

- [ ] F79-00 specs
- [ ] F79-01 runner
- [ ] F79-02 motor
- [ ] F79-03 panel
- [ ] F79-04 purga

---

# Fase 80 — Presencia del almacén en tiempo real (RF-103)

## Tareas

| ID | Descripción | RF | Archivos | Verificación |
|----|-------------|----|----------|--------------|
| F80-00 | Specs F80 (requirements/design/contracts/tasks) | RF-103 | `.specs/specs/*` | revisión |
| F80-01 | Presencia del almacén siempre creíble (`presence`+`move`), sin veto de puerta | RF-103.1 | `src/Domain/Presence/SensorEventDecision.php`, `src/Domain/Presence/IotSessionService.php` | BLOCK 1 |
| F80-02 | Ancla de visita por presencia + visita/disparo sin ciclo de puerta | RF-103.2 | `src/Domain/Warehouse/WarehouseRecordingService.php` | BLOCK 1 |
| F80-03 | `live.recent_presence` aditivo en `/almacen-api/state` + SSE | RF-103.3 | `src/Http/Controllers/WarehouseStateController.php` | BLOCK 53 |
| F80-04 | Fases en vivo del croquis (`near`/`crossing`/`inside`/`outside`) | RF-103.4 | `public/assets/croquis-logic.js`, `public/assets/almacen.js` | `croquis-logic.test.js` |
| F80-05 | Tests F80 + BLOCK 53 + regresión | RF-103.6 | `tests/Unit/*`, `bin/run-tests.sh`, `AGENTS.md` | `bash bin/run-tests.sh` |

## Orden de ejecución (F80)

```
F80-00 (specs) ─> F80-01/02 (backend presencia) ─> F80-03 (contrato live)
              ─> F80-04 (croquis) ─> F80-05 (tests + BLOCK 53) ─> regresión completa
```

## Estado de ejecución (F80)

- [ ] F80-00 specs
- [ ] F80-01 presencia siempre creíble
- [ ] F80-02 ancla por presencia
- [ ] F80-03 `live.recent_presence`
- [ ] F80-04 fases del croquis
- [ ] F80-05 tests + BLOCK 53

---

# Fase 81: Cierre de visita del almacén (RF-104)

## TSK-F81-01: Evento interno `DOOR_CLOSE_ABSENT` en el motor
- **Trazabilidad**: RF-104.2, RF-104.3, RF-104.4.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingDecision.php`,
  `api/tests/Unit/WarehouseRecordingDecisionTest.php`.
- **Pasos**:
  - [ ] Añadir la constante `EV_DOOR_CLOSE_ABSENT = 'DOOR_CLOSE_ABSENT'`.
  - [ ] En `STATE_RECORDING_INSIDE`, tratar `EV_DOOR_CLOSE_ABSENT` igual que `EV_ABSENT`:
        acciones `STOP_INT`, `MARK_EXIT`, `SET_DEADLINE_M` → `EXIT_PENDING`.
  - [ ] Mantener `EV_DOOR_CLOSE` como no-op en `RECORDING_INSIDE` (presencia interior).
  - [ ] Tests: `DOOR_CLOSE_ABSENT` en `RECORDING_INSIDE` → `EXIT_PENDING`; `DOOR_CLOSE` sigue
        no-op; `QR_PENDING + DOOR_CLOSE` sigue esperando X.
- **Verificación**: `api/tests/Unit/WarehouseRecordingDecisionTest.php` y
  `cd /root/cerraduras/api && bash bin/run-tests.sh`.

## TSK-F81-02: Elegir el evento según `presence_state` post-commit
- **Trazabilidad**: RF-104.1, RF-104.2, RF-104.3, RF-104.6.
- **Archivo(s)**: `api/src/Domain/Presence/IotSessionService.php`,
  `api/tests/Unit/IotSessionServiceTest.php`.
- **Pasos**:
  - [ ] En el bloque post-commit del motor del almacén, al procesar `PROXIMITY=CLOSED`, leer el
        `presence_state` de la sesión IoT ya mutada.
  - [ ] Entregar `EV_DOOR_CLOSE_ABSENT` si `presence_state=ABSENT`; `EV_DOOR_CLOSE` en caso
        contrario (incluye `PRESENT`).
  - [ ] Mantener los filtros F79 (provider `SIMULATED`, `source` `resync`/`sim`).
  - [ ] Tests: cierre sin presencia → `EXIT_PENDING`; cierre con presencia → `RECORDING_INSIDE`.
- **Verificación**: `api/tests/Unit/IotSessionServiceTest.php` y
  `cd /root/cerraduras/api && bash bin/run-tests.sh`.

## TSK-F81-03: Croquis `inside` al detectar presencia
- **Trazabilidad**: RF-104.5.
- **Archivo(s)**: `api/public/assets/croquis-logic.js`, `api/public/almacen.html`,
  `api/tests/Unit/croquis-logic.test.js`.
- **Pasos**:
  - [ ] `deriveCroquis`: si hay presencia (`PRESENT`/`occupied`) la fase es `inside` aunque la
        puerta esté abierta; puerta abierta sin presencia → `near`; sin nada → `outside`.
  - [ ] Posición de `inside` más al interior en el CSS de `almacen.html`.
  - [ ] Tests: `inside` con puerta abierta + presencia; `near` con puerta abierta sin presencia.
- **Verificación**: `api/tests/Unit/croquis-logic.test.js` y
  `cd /root/cerraduras/api && bash bin/run-tests.sh`.

## TSK-F81-04: Regresión del runner con marcadores F81
- **Trazabilidad**: RF-104.6, RF-104.7, RF-104.8.
- **Archivo(s)**: `api/bin/run-tests.sh`.
- **Pasos**:
  - [ ] Ampliar el BLOCK vigente con casos F81 (inicio por los 3 disparadores; fin por `ABSENT` con
        puerta abierta; fin por cierre sin presencia; cierre con presencia no termina).
  - [ ] Verificar que no se introduce ningún sondeo/cuota Tuya (hereda RF-101).
  - [x] Ejecutar la regresión completa (1458 passed, 0 failed, 14 skipped).
- **Verificación**: `cd /root/cerraduras/api && bash bin/run-tests.sh` con **0 failures**.

## Orden de ejecución (F81)

```
F81-01 (motor) ─> F81-02 (enganche) ─> F81-03 (croquis) ─> F81-04 (runner + regresión)
```

## Estado de ejecución (F81)

- [ ] F81-01 evento `DOOR_CLOSE_ABSENT`
- [ ] F81-02 elección según `presence_state`
- [ ] F81-03 croquis `inside`
- [ ] F81-04 BLOCK del runner + regresión

---

# Fase 82: Listado de visitas del almacén con presencia (RF-105)

## TSK-F82-01: Mostrar por defecto las visitas disparadas por presencia
- **Trazabilidad**: RF-105.1, RF-105.2, RF-105.3.
- **Archivo(s)**: `api/src/Http/Controllers/WarehouseVisitController.php`.
- **Pasos**:
  - [ ] En `index()`, eliminar la exclusión por defecto de `entry_trigger='PRESENCE'` del filtro
        (la consulta por defecto queda como `NOT (outcome='NO_SHOW' AND entry_trigger='DOOR')`).
  - [ ] Mantener `include_no_show=1` y el filtro explícito `outcome=…` con su comportamiento actual
        (los `NO_SHOW` con `DOOR` siguen ocultos por defecto).
  - [ ] No alterar la forma del JSON (`visits[]` con los mismos campos y tipos).
- **Verificación**: `php -l api/src/Http/Controllers/WarehouseVisitController.php` y BLOCK del
  runner con marcadores F82.

## TSK-F82-02: Regresión del runner con marcadores F82
- **Trazabilidad**: RF-105.4.
- **Archivo(s)**: `api/bin/run-tests.sh`.
- **Pasos**:
  - [ ] Ampliar BLOCK(s) del runner con casos F82: una visita `entry_trigger='PRESENCE'` aparece en
        `GET /almacen-api/visits` sin parámetros; un `NO_SHOW` con `DOOR` sigue oculto por defecto y
        visible con `include_no_show=1`.
  - [ ] Verificar que no se introduce ningún sondeo/cuota Tuya (hereda RF-101).
  - [x] Ejecutar la regresión completa (1458 passed, 0 failed, 14 skipped).
- **Verificación**: `cd /root/cerraduras/api && bash bin/run-tests.sh` con **0 failures**.

## Orden de ejecución (F82)

```
F82-01 (filtro del listado) ─> F82-02 (BLOCK del runner + regresión)
```

## Estado de ejecución (F82)

- [ ] F82-01 eliminar exclusión por defecto de PRESENCE en el listado
- [ ] F82-02 BLOCK del runner con marcadores F82 + regresión

---

# Fase 83: Presencia fiel en el panel del almacén (RF-106)

## TSK-F83-01: API `WarehouseStateController` (presencia fiel + `exited_at`)
- **Trazabilidad**: RF-106.1, RF-106.2, RF-106.5.
- **Archivo(s)**: `api/src/Http/Controllers/WarehouseStateController.php`.
- **Pasos**:
  - [ ] En `stateArray()`, calcular `presenceKnown` (`presence_state` ∈ `PRESENT`/`ABSENT`) y
        `presenceActive` (`PRESENT`); publicar `live.presence_active` y `live.presence_known` (aditivos).
  - [ ] Añadir `exited_at` al `SELECT` de la visita y exponer `current_visit.exited_at`.
  - [ ] Calcular `activeVisit` (`outcome='ENTERED'` y `exited_at IS NULL`) y redefinir
        `warehouse.occupied = presence_known ? presence_active : activeVisit`.
  - [ ] Calcular `warehouse.exiting` (`warehouse_state.state='EXIT_PENDING'` o `exited_at` no nulo).
  - [ ] No añadir rutas ni llamadas a Tuya (solo BD).
- **Verificación**: `php -l api/src/Http/Controllers/WarehouseStateController.php` y **BLOCK 56** con
  marcadores F83.

## TSK-F83-02: Croquis `croquis-logic.js` (el radar manda)
- **Trazabilidad**: RF-106.1, RF-106.2.
- **Archivo(s)**: `api/public/assets/croquis-logic.js`, `api/tests/Unit/croquis-logic.test.js`.
- **Pasos**:
  - [ ] `personInside = presenceKnown ? (presence === 'PRESENT') : occupied`; `ABSENT` con visita,
        `occupied` o `PRESENT` anterior → **fuera**.
  - [ ] Eliminar la rama `recentPresent → 'inside'`: la fase usa `personInside` y, en su defecto, la
        puerta (`recentPresent` queda solo como diagnóstico).
  - [ ] Chip de presencia sin forzar `PRESENTE` por `occupied`: `PRESENT`→`PRESENCIA`,
        `ABSENT`→`VACÍO`, `UNKNOWN`→`SIN DATOS` (dim). Fallback `UNKNOWN`+visita activa: muñeco dentro
        pero **atenuado**.
  - [ ] Añadir los casos unit en `croquis-logic.test.js`.
- **Verificación**: `node api/tests/Unit/croquis-logic.test.js` y
  `cd /root/cerraduras/api && bash bin/run-tests.sh`.

## TSK-F83-03: Panel `almacen.js` (encabezado y meta)
- **Trazabilidad**: RF-106.2, RF-106.5.
- **Archivo(s)**: `api/public/assets/almacen.js`.
- **Pasos**:
  - [ ] `renderHeader()`: `warehouse.exiting` → `SALIENDO`; si no `occupied` → `OCUPADO`; si no
        `warehouse.state !== 'IDLE'` → estado; si no → `LIBRE`.
  - [ ] `renderCroquisMeta()`: "Dentro: …" solo con `live.presence_state === 'PRESENT'`
        (`live.presence_active`); con `UNKNOWN`+visita activa, texto atenuado "presencia sin confirmar"
        (nunca "Dentro").
  - [ ] Mantener el caso de "última salida / sin actividad".
- **Verificación**: revisión del panel `/almacen` y **BLOCK 56** (marcadores F83).

## TSK-F83-04: Margen exterior 10 s (migración `0121`)
- **Trazabilidad**: RF-106.3.
- **Archivo(s)**: `api/migrations/0121_warehouse_exterior_margin_10.sql`.
- **Pasos**:
  - [ ] `UPDATE room_types SET warehouse_exterior_margin_seconds=10 WHERE code='ALMACEN_BEBIDAS'`
        (idempotente).
  - [ ] No cambiar `WarehouseRecordingDecision`: el motor ya consume `M` vía `roomConfig()`.
- **Verificación**: aplicar la migración y comprobar
  `room_types.warehouse_exterior_margin_seconds=10`.

## TSK-F83-05: Tests (unit JS + BLOCK 56) y regresión
- **Trazabilidad**: RF-106.1–RF-106.6.
- **Archivo(s)**: `api/tests/Unit/croquis-logic.test.js`, `api/bin/run-tests.sh`.
- **Pasos**:
  - [ ] Casos unit: `ABSENT`+`occupied`+`PRESENT` anterior → `personInside=false`/`phase='outside'` y
        chip `VACÍO`; `PRESENT` → dentro; `UNKNOWN`+visita activa → `personInside=true` con chip
        `SIN DATOS` (nunca `PRESENTE`/`PRESENCIA`).
  - [ ] Añadir **BLOCK 56** al runner con marcadores F83: `state` publica `live.presence_active`,
        `live.presence_known`, `warehouse.exiting` y `current_visit.exited_at`; `warehouse.occupied`
        refleja `ABSENT` aunque haya visita; sin rutas nuevas ni cuota Tuya.
  - [x] Ejecutar la regresión completa (1458 passed, 0 failed, 14 skipped).
- **Verificación**: `cd /root/cerraduras/api && bash bin/run-tests.sh` con **0 failures**.

## Orden de ejecución (F83)

```
F83-01 (API) ─┬─> F83-02 (croquis) ─> F83-03 (panel) ─┐
             └─> F83-04 (migración margen) ───────────┴─> F83-05 (tests + BLOCK 56) ─> regresión
```

## Estado de ejecución (F83)

- [ ] TSK-F83-01 API `WarehouseStateController`
- [ ] TSK-F83-02 croquis `croquis-logic.js`
- [ ] TSK-F83-03 panel `almacen.js`
- [ ] TSK-F83-04 migración `0121_warehouse_exterior_margin_10.sql`
- [ ] TSK-F83-05 tests + BLOCK 56 + regresión

---

# Fase 84: Antiruido del radar y reproducción fiel de la puerta (RF-107 / RF-108)

## TSK-F84-01: Migración `0122` (enum `NOISE` + umbrales)
- **Trazabilidad**: RF-107.5.
- **Archivo(s)**: `api/migrations/0122_warehouse_presence_noise.sql`.
- **Pasos**:
  - [ ] `ALTER TABLE warehouse_visits MODIFY outcome ENUM(...,'NOISE')`.
  - [ ] `ADD COLUMN IF NOT EXISTS` de `warehouse_presence_min_moves` (2), `warehouse_presence_min_events` (3),
        `warehouse_presence_static_seconds` (300) en `room_types`.
  - [ ] `UPDATE room_types` de `ALMACEN_BEBIDAS` con los valores por defecto.
- **Verificación**: aplicar migración y comprobar columnas/enum.

## TSK-F84-02: Clasificador puro `PresenceEvidence`
- **Trazabilidad**: RF-107.2.
- **Archivo(s)**: `api/src/Domain/Warehouse/PresenceEvidence.php`, `api/tests/Unit/PresenceEvidenceTest.php`.
- **Pasos**:
  - [ ] `isConfirmed(moves, events, seconds, doorEvent, config)` con la regla del diseño §48.2.
  - [ ] Tests unit: fantasma `m1 p1` 25 s → false; `m2 p1` → true; `m1 p1` 400 s → true; `m1 p1` + puerta → true;
        umbrales configurados a medida.
- **Verificación**: `php -l` + autodescubierto en BLOCK 1.

## TSK-F84-03: Motor: evaluar evidencia y descartar ruido
- **Trazabilidad**: RF-107.2/107.3/107.4/107.7.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/src/Domain/Warehouse/WarehouseRecordingDecision.php`, `api/tests/Unit/WarehouseRecordingDecisionTest.php`.
- **Pasos**:
  - [ ] `WarehouseRecordingDecision::decide()` acepta contexto `presence_confirmed`; en
        `RECORDING_INSIDE + (ABSENT|DOOR_CLOSE_ABSENT)` con `entry_trigger=PRESENCE` y
        `presence_confirmed=false` → acciones de descarte + `A_MARK_NOISE` + `IDLE`.
  - [ ] `A_MARK_NOISE`: `UPDATE warehouse_visits SET outcome='NOISE'`.
  - [ ] `WarehouseRecordingService::onSignal()`: en el fin de episodio calcula la evidencia (SQL local
        sobre `presence_events` + duración + puerta) y la pasa al decisor; lee umbrales de `room_types`.
  - [ ] Respeta F79 (provider `SIMULATED` / `source` `resync` siguen ignorados).
- **Verificación**: `php -l` + tests unit + BLOCK 57.

## TSK-F84-04: Listado y `door` en el detalle
- **Trazabilidad**: RF-107.3, RF-108.1.
- **Archivo(s)**: `api/src/Http/Controllers/WarehouseVisitController.php`.
- **Pasos**:
  - [ ] `index()`: oculta `outcome='NOISE'` por defecto; `include_noise=1` o `outcome=NOISE` los muestran.
  - [ ] `show()`: adjunta `visit.door` (`state_at_start` + `events[]`) desde `presence_events`.
  - [ ] Sin rutas nuevas ni llamadas a Tuya.
- **Verificación**: `php -l` + BLOCK 57 HTTP.

## TSK-F84-05: Reproducción fiel de la puerta
- **Trazabilidad**: RF-108.2/108.3.
- **Archivo(s)**: `api/public/assets/visit-playback.js`, `api/tests/Unit/visit-playback.test.js`.
- **Pasos**:
  - [ ] `buildVisitTimeline`: integra `visit.door` en intervalos OPEN→CLOSED (`state_at_start`).
  - [ ] `frameAt`: `doorOpen`/chip/descripción desde los intervalos reales; sin eventos → cerrada.
  - [ ] Fallback sintético si `door` no viene (compatibilidad).
  - [ ] Tests unit: visita PRESENCE sin puerta → nunca abierta; visita DOOR con intervalos reales; `state_at_start=OPEN`;
        visitas sin `door` → fallback previo.
- **Verificación**: `node api/tests/Unit/visit-playback.test.js` + BLOCK 46/57.

## TSK-F84-06: Runner BLOCK 57 + AGENTS + regresión
- **Trazabilidad**: RF-107.8, RF-108.4.
- **Archivo(s)**: `api/bin/run-tests.sh`, `AGENTS.md`.
- **Pasos**:
  - [ ] **BLOCK 57** con marcadores F84: `PresenceEvidence`, `A_MARK_NOISE`, filtro `NOISE`, `visit.door`,
        `visit-playback.js` puerta fiel, sin cuota/ruido.
  - [ ] HTTP: `visits` oculta NOISE; `visits/{id}` expone `door`; detalle de visita de prueba.
  - [ ] AGENTS.md: fila F84 + sección.
  - [ ] Regresión completa 0 failures.
- **Verificación**: `cd api && bash bin/run-tests.sh`.

## TSK-F84-07: Purga sala 12 y verificación en vivo
- **Trazabilidad**: RF-107.3.
- **Pasos**:
  - [ ] `systemctl stop cerraduras-warehouse-recorder` → `php bin/warehouse-purge.php --room=12` →
        `systemctl start cerraduras-warehouse-recorder`.
  - [ ] Verificar: sala vacía no aparecen visitas nuevas; una detección fantasma acaba en `NOISE`
        (oculta); una entrada real (movimiento) se conserva; replay de visita DOOR coincide con el vídeo.
- **Verificación**: consultas a BD + panel `/almacen`.

## Orden de ejecución (F84)

```
F84-01 (migración) ─> F84-02 (clasificador) ─> F84-03 (motor) ─┬─> F84-04 (controladores) ─> F84-05 (replay)
                                                                └─> F84-06 (runner/AGENTS) ─> F84-07 (purga)
```

## Estado de ejecución (F84)

- [ ] TSK-F84-01 migración `0122`
- [ ] TSK-F84-02 clasificador `PresenceEvidence`
- [ ] TSK-F84-03 motor (evidencia + NOISE)
- [ ] TSK-F84-04 controladores (filtro + door)
- [ ] TSK-F84-05 `visit-playback.js`
- [ ] TSK-F84-06 runner BLOCK 57 + AGENTS + regresión
- [ ] TSK-F84-07 purga sala 12 + verificación en vivo

---

# Fase 85: Modelo de detección del pack almacén (RF-109…RF-114)

## TSK-F85-01: Migración `0123` — contexto de re-entrada
- **Trazabilidad**: RF-112.3.
- **Archivo(s)**: `api/migrations/0123_warehouse_reentry_context.sql`.
- **Pasos**:
  - [ ] `ALTER TABLE room_types ADD COLUMN IF NOT EXISTS warehouse_reentry_context_seconds INT UNSIGNED NOT NULL DEFAULT 300`.
  - [ ] `UPDATE room_types SET warehouse_reentry_context_seconds=300 WHERE code='ALMACEN_BEBIDAS'`.
  - [ ] Idempotente; sin tocar `warehouse_visits.outcome` (ya admite `NOISE`, `0122`).
- **Verificación**: `php api/bin/migrate.php` + `DESCRIBE room_types`.

## TSK-F85-02: Motor `WarehouseRecordingDecision` (modelo y fallbacks)
- **Trazabilidad**: RF-109.1–109.4, RF-110.1–110.5.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingDecision.php`,
  `api/tests/Unit/WarehouseRecordingDecisionTest.php`.
- **Pasos**:
  - [ ] `IDLE` sigue siendo el único que crea visita con los 3 disparadores (dedupe).
  - [ ] `QR_PENDING + X_EXPIRED` → `IDLE` con `STOP+DISCARD EXT+INT`, `VISIT_NO_SHOW`, `CLOSE_VISIT`
    (antes `EXTERIOR_ONLY` para trigger `QR`); marcar `EXTERIOR_ONLY`/`A_DISCARD_EXT` como deprecados.
  - [ ] `EXIT_PENDING + PRESENT` → `MARK_EXIT`(prev) + `STOP_EXT`(prev) + `CREATE_VISIT`(PRESENCE) +
    `CONFIRM_ENTRY` + `START_EXT`/`START_INT` + `CLEAR_DEADLINES` → `RECORDING_INSIDE` (visita nueva).
  - [ ] Mantener `DOOR_OPEN`/`DOOR_CLOSE` no-op en `QR_PENDING`/`RECORDING_INSIDE`.
  - [ ] Tests unit: QR+apertura+presencia=1 visita QR; QR sin entrada descarta todo; DOOR sin
    presencia descarta; re-entrada tras ABSENT = 2 visitas; segundo `DOOR_OPEN` no duplica.
- **Verificación**: `php api/tests/Unit/WarehouseRecordingDecisionTest.php` + BLOCK 58.

## TSK-F85-03: Servicio `WarehouseRecordingService` (re-entrada y evidencia)
- **Trazabilidad**: RF-109.4, RF-112.1.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/tests/Unit/WarehouseReentryTest.php`.
- **Pasos**:
  - [ ] Procesar en orden `A_STOP_EXT`(prev) → `A_CREATE_VISIT`(nueva) → `A_START_*`(nueva) para no
    mezclar `visit_id`.
  - [ ] `presenceEvidenceConfirmed()`: añadir contexto de re-entrada (`entry_trigger IN ('DOOR','QR')`,
    `outcome='ENTERED'`, `exited_at >= now - warehouse_reentry_context_seconds`, `id <> visita actual`)
    → real aunque el episodio tenga 1 `move`.
  - [ ] No usar contexto para los fantasmas sin ciclo real (siguen `NOISE`).
- **Verificación**: `php api/tests/Unit/WarehouseReentryTest.php` + BLOCK 58.

## TSK-F85-04: Guarda del recorder (evitar doble ffmpeg)
- **Trazabilidad**: RF-109.4.
- **Archivo(s)**: `api/bin/warehouse-recorder.php`.
- **Pasos**:
  - [ ] No arrancar un `PENDING` si el mismo `device_id` ya tiene una fila `RECORDING`.
  - [ ] El EXTERIOR anterior (stop solicitado) se para en el tick y el nuevo arranca en el siguiente
    (~1 s).
  - [ ] Test/verificación manual: en la re-entrada no quedan dos ffmpeg del mismo `device_id`.
- **Verificación**: `php -l api/bin/warehouse-recorder.php` + inspección `ps`/BD.

## TSK-F85-05: API — recuperación acotada y apertura manual
- **Trazabilidad**: RF-111.2–111.4.
- **Archivo(s)**: `api/public/index.php` (rutas `sensors/refresh`, `door/open`).
- **Pasos**:
  - [ ] `sensors/refresh`: permitir la sonda con `door_stale && last_door_event_at > status_probed_at`
    aunque el cooldown esté vigente; `reason:'unresolved_transition'` (aditivo).
  - [ ] `door/open`: emitir `EV_DOOR_OPEN` (`source='panel'`) tras abrir; respuesta aditiva
    `visit_started`.
  - [ ] Mantener presupuesto/backoff compartido; sin temporizadores.
- **Verificación**: BLOCK 58 HTTP.

## TSK-F85-06: Panel `/almacen` (visibilidad y auto-recuperación)
- **Trazabilidad**: RF-113, RF-111.3.
- **Archivo(s)**: `api/public/almacen.html`, `api/public/assets/almacen.js`.
- **Pasos**:
  - [ ] Filtro de resultados con opción `NOISE` + checkbox "mostrar descartes"
    (`include_noise=1`/`include_no_show=1`).
  - [ ] Disparar **una** `refreshSensors` al observar `live.door_stale===true` (una vez por
    transición), sin temporizador; mantener la del arranque.
  - [ ] Reverificar croquis/replay (sin regresiones de F67/F68/F84).
- **Verificación**: BLOCK 58 (estáticos) + prueba manual en `/almacen`.

## TSK-F85-07: Runner BLOCK 58 + AGENTS + regresión
- **Trazabilidad**: RF-114.
- **Archivo(s)**: `api/bin/run-tests.sh`, `AGENTS.md`.
- **Pasos**:
  - [ ] **BLOCK 58** con marcadores F85: re-entrada = 2 visitas; QR sin entrada descarta todo;
    `reason:"unresolved_transition"`; `door/open` dispara el motor; filtro `NOISE` en UI; guarda del
    recorder.
  - [ ] AGENTS.md: fila F85 + sección de resumen.
  - [ ] Regresión completa 0 failures.
- **Verificación**: `cd api && bash bin/run-tests.sh`.

## TSK-F85-08: Verificación en vivo (sala 12)
- **Trazabilidad**: RF-109, RF-111.
- **Pasos**:
  - [ ] Abrir panel → `Actualizar estado` recupera el `CLOSED` real si la puerta está cerrada.
  - [ ] Ciclo: entrar (apertura) → salir (`ABSENT`) → re-entrar ≤ M → **2 visitas** en el listado.
  - [ ] Cerrar puerta: el croquis pasa a `PUERTA CERRADA` (o se recupera con la sonda acotada).
- **Verificación**: consultas a BD + panel `/almacen`.

## Orden de ejecución (F85)

```
F85-01 (migración) ─> F85-02 (motor) ─┬─> F85-03 (servicio/evidencia) ─> F85-04 (recorder)
                                       ├─> F85-05 (API refresh/door) ─> F85-06 (panel)
                                       └─> F85-07 (runner/AGENTS) ─> F85-08 (verificación en vivo)
```

## Estado de ejecución (F85)

- [x] TSK-F85-01 migración `0123`
- [x] TSK-F85-02 motor `WarehouseRecordingDecision`
- [x] TSK-F85-03 servicio/evidencia
- [x] TSK-F85-04 guarda del recorder
- [x] TSK-F85-05 API refresh/door
- [x] TSK-F85-06 panel `/almacen`
- [x] TSK-F85-07 runner BLOCK 58 + AGENTS + regresión (**512 passed, 0 failed, 2 skipped**)
- [x] TSK-F85-08 verificación en vivo (sonda real `reason:"ok"`; la re-entrada física queda pendiente de prueba del operador)

---

# Fase 86: Puerta fiel ante reportes repetidos (RF-115)

## TSK-F86-01: Decisión `refresh` + efectos en `IotSessionService`
- **Trazabilidad**: RF-115.1–115.3, RF-115.5.
- **Archivo(s)**: `api/src/Domain/Presence/SensorEventDecision.php`,
  `api/src/Domain/Presence/IotSessionService.php`.
- **Pasos**:
  - [x] `SensorEventDecision::REFRESH`: PROXIMITY TUYA con mismo valor e instante nuevo y
    `meta.source !== 'resync'`.
  - [x] `IotSessionService`: refresca `last_door_event_at` y `last_open_at`/`last_close_at` sin
    cambiar `door_state`; audita `discard_reason='refresh'`; dispara post-commit (luz + motor).
- **Verificación**: units + BLOCK 59.

## TSK-F86-02: Re-entrada con contexto de puerta
- **Trazabilidad**: RF-115.4.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingService.php`.
- **Pasos**:
  - [x] `presenceEvidenceConfirmed()`: exigir `iot_sessions.door_state='OPEN'` para el atajo de
    re-entrada de RF-112; sin puerta abierta se aplica F84 sin cambios.
- **Verificación**: BLOCK 59 + prueba en vivo.

## TSK-F86-03: Tests
- **Trazabilidad**: RF-115.1–115.5.
- **Archivo(s)**: `api/tests/Unit/SensorEventDecisionTest.php`,
  `api/tests/Unit/IotSessionServiceTest.php`.
- **Pasos**:
  - [x] `refresh` real; `noop` para resync/simulado; presencia mismo valor sigue `noop`.
  - [x] `IotSessionService`: refresh no cambia `door_state`, actualiza frescura y alimenta al motor;
    resync no refresca ni alimenta.
- **Verificación**: `php tests/Unit/SensorEventDecisionTest.php` +
  `php tests/Unit/IotSessionServiceTest.php`.

## TSK-F86-04: Runner BLOCK 59 + AGENTS + regresión
- **Trazabilidad**: RF-115.6.
- **Archivo(s)**: `api/bin/run-tests.sh`, `AGENTS.md`.
- **Pasos**:
  - [x] **BLOCK 59** con marcadores F86 (decisión `REFRESH`, `doorRefreshed`, contexto de puerta en
    la evidencia) + units.
  - [x] AGENTS.md: fila F86 + sección.
  - [x] Regresión completa 0 failures (**519 passed, 0 failed, 2 skipped**).
  - [x] Verificación en vivo: un `CLOSED` real repetido limpia `door_stale` (`discard_reason='refresh'`);
    un `OPEN` real en reposo crea visita `DOOR` (cubierto por unit `IotSessionServiceTest` T5b).
- **Verificación**: `cd api && bash bin/run-tests.sh`.

## Estado de ejecución (F86)

- [x] TSK-F86-01 decisión `refresh` + efectos
- [x] TSK-F86-02 re-entrada con contexto de puerta
- [x] TSK-F86-03 tests unit
- [x] TSK-F86-04 runner BLOCK 59 + AGENTS + regresión + verificación en vivo

---

# Fase 87: Veracidad de presencia y limpieza de grabaciones (RF-116…RF-121)

## TSK-F87-01: `presence_stale` en el estado y el croquis
- **Trazabilidad**: RF-116.1–116.3.
- **Archivo(s)**: `api/src/Http/Controllers/WarehouseStateController.php`,
  `api/public/assets/croquis-logic.js`.
- **Pasos**:
  - [ ] `presenceStaleSeconds()` (def. 180) + `live.presence_stale`; `occupied` falso si stale.
  - [ ] `croquis-logic.js`: `presence_stale` → chip "SIN DATOS" y `personInside=false`.
- **Verificación**: `node tests/Unit/croquis-logic.test.js`.

## TSK-F87-02: Evidencia reforzada
- **Trazabilidad**: RF-117.1–117.4.
- **Archivo(s)**: `api/src/Domain/Warehouse/PresenceEvidence.php`,
  `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/migrations/0124_warehouse_evidence_retention.sql`,
  `api/tests/Unit/PresenceEvidenceTest.php`.
- **Pasos**:
  - [ ] `isConfirmed` sin `min_events`; `static_seconds` def. 1800.
  - [ ] Migración `0124` (static 1800 + retention_days 1), idempotente.
  - [ ] Consulta de evidencia: mantiene `moves`/`doorEvent`; `events` pasa sin efecto.
- **Verificación**: `php tests/Unit/PresenceEvidenceTest.php`.

## TSK-F87-03: Grabación fiel al ciclo de puerta
- **Trazabilidad**: RF-118.1–118.3.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingDecision.php`,
  `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/tests/Unit/WarehouseRecordingDecisionTest.php`.
- **Pasos**:
  - [ ] `A_ENSURE_RECORDING` en `RECORDING_INSIDE + DOOR_OPEN`.
  - [ ] Servicio: arranca EXT+INT solo si no hay PENDING/RECORDING de la visita.
- **Verificación**: `php tests/Unit/WarehouseRecordingDecisionTest.php`.

## TSK-F87-04: Descarte robusto y limpieza
- **Trazabilidad**: RF-119.1–119.3.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/bin/warehouse-recorder.php`.
- **Pasos**:
  - [ ] `requestDiscard` sobre todo estado `<> 'DISCARDED'`.
  - [ ] Recorder: fase de descarte de `SAVED`/`PENDING`/`FAILED` (borra fichero + póster).
  - [ ] Fix `started_at` (B6) y finalización de `PENDING` descartados (B7).
  - [ ] Limpieza puntual de los 410 clips NOISE `SAVED`.
- **Verificación**: `php` + `node`; BLOCK 60.

## TSK-F87-05: Retención automática
- **Trazabilidad**: RF-120.1–120.3.
- **Archivo(s)**: `docs/systemd/cerraduras-warehouse-retention.{service,timer}`,
  `start-all.sh`, `stop-all.sh`.
- **Pasos**:
  - [ ] Service (oneshot) + timer (diario 04:00).
  - [ ] `start-all.sh` enable --now con guarda; `stop-all.sh` stop del timer.
- **Verificación**: `systemd-analyze verify` si disponible; BLOCK 60 estático.

## TSK-F87-06: Runner BLOCK 60 + AGENTS + regresión
- **Trazabilidad**: RF-121.1–121.4.
- **Archivo(s)**: `api/bin/run-tests.sh`, `AGENTS.md`.
- **Pasos**:
  - [ ] **BLOCK 60** con marcadores F87 + units.
  - [ ] AGENTS.md: fila F87 + sección.
  - [ ] Regresión completa 0 failures + verificación en vivo.
- **Verificación**: `cd api && bash bin/run-tests.sh`.

## Estado de ejecución (F87)

- [x] TSK-F87-01 `presence_stale` estado + croquis
- [x] TSK-F87-02 evidencia reforzada + migración 0124
- [x] TSK-F87-03 grabación en door open
- [x] TSK-F87-04 descarte robusto + limpieza
- [x] TSK-F87-05 retención automática
- [x] TSK-F87-06 runner BLOCK 60 + AGENTS + regresión + verificación en vivo

---

# Fase 88: Presencia robusta por fusión de sensores (RF-122…RF-126)

## TSK-F88-01: Worker de movimiento de cámaras
- **Trazabilidad**: RF-122.
- **Archivo(s)**: `api/bin/camera-motion-worker.js`,
  `docs/systemd/cerraduras-camera-motion.service`, `start-all.sh`, `stop-all.sh`.
- **Pasos**:
  - [ ] Worker Node (ffmpeg por cámara vía go2rtc, diff de frames, histéresis, reconexión).
  - [ ] Unit systemd + alta en arranque/parada.
- **Verificación**: `node tests/Unit/camera-motion-worker.test.js`.

## TSK-F88-02: Endpoint `/almacen-api/motion` + migración 0125
- **Trazabilidad**: RF-123.1/123.2, RF-124.
- **Archivo(s)**: `api/migrations/0125_device_last_motion.sql`, `api/public/index.php`,
  `api/src/Http/Controllers/WarehouseCameraController.php`,
  `api/src/Http/Controllers/WarehouseStateController.php`.
- **Pasos**:
  - [ ] Migración `0125` (`devices.last_motion_at`).
  - [ ] Ruta `POST /almacen-api/motion` (valida CAMERA de almacén y actualiza).
  - [ ] Exponer `last_motion_at`/`motion_active` en cámaras y `live`.
- **Verificación**: BLOCK 61 (HTTP/BD).

## TSK-F88-03: Fusión en el pipeline IoT
- **Trazabilidad**: RF-123.3–123.6.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingServiceInterface.php`,
  `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/src/Domain/Presence/SensorEventDecision.php`,
  `api/src/Domain/Presence/IotSessionService.php`.
- **Pasos**:
  - [ ] `latestMotionAt(roomId, position)`.
  - [ ] `UNCORROBORATED` + parámetro `physicalEvidence` en `decide()`.
  - [ ] `IotSessionService` calcula evidencia (cámara interior / puerta) y la pasa.
- **Verificación**: `php tests/Unit/SensorEventDecisionTest.php`,
  `php tests/Unit/IotSessionServiceTest.php`.

## TSK-F88-04: Diagnóstico de fusión
- **Trazabilidad**: RF-125.1.
- **Archivo(s)**: `api/bin/presence-fusion-report.php`.
- **Pasos**:
  - [ ] Informe de solo lectura (eventos vs `last_motion_at`, conteo `applied`/`uncorroborated`).
- **Verificación**: ejecución manual `php bin/presence-fusion-report.php`.

## TSK-F88-05: Documentar hardware (MC400D + 24G)
- **Trazabilidad**: RF-125.2.
- **Archivo(s)**: `design.md §52.6`, `docs/ops.md` (si procede).
- **Pasos**:
  - [ ] Procedimiento de revisión del contacto de puerta y recalibración del 24G.
- **Verificación**: revisión documental.

## TSK-F88-06: Runner BLOCK 61 + AGENTS + regresión
- **Trazabilidad**: RF-126.
- **Archivo(s)**: `api/bin/run-tests.sh`, `api/tests/Unit/*`, `AGENTS.md`.
- **Pasos**:
  - [ ] BLOCK 61 (marcadores F88) + units.
  - [ ] AGENTS.md: fila F88 + sección.
  - [ ] Regresión 0 failures + verificación en vivo (sala vacía sin visitas/grabaciones).
- **Verificación**: `cd api && bash bin/run-tests.sh`.

## Estado de ejecución (F88)

- [x] TSK-F88-01 worker de movimiento + systemd
- [x] TSK-F88-02 endpoint + migración 0125 + exposición
- [x] TSK-F88-03 fusión IoT
- [x] TSK-F88-04 diagnóstico
- [x] TSK-F88-05 hardware
- [x] TSK-F88-06 runner BLOCK 61 + AGENTS + regresión + verificación en vivo

---

# Fase 89 — Firmware productivo R35D-B (RF-127…RF-131)

## TSK-F89-01: Crear el sketch productivo desde el base
- **Trazabilidad**: RF-127.
- **Archivo(s)**: `docs/esp32-qr-reader/scanner-relay-prod-r35d.ino`.
- **Pasos**:
  - [x] Copiar `scanner-relay-prod-12v-robusto-lowpower.ino` como base.
  - [x] Conservar WiFiManager/NVS, `device-cred`, TLS/CA, NTP, health, heartbeat,
        command-queue, identify, announce, watchdog, brownout, prioridad QR y
        keep-alive.
  - [x] No cambiar endpoints ni contratos HTTP.

## TSK-F89-02: Sustituir el lector USB por el R35D-B
- **Trazabilidad**: RF-128.1, RF-128.2, RF-129.
- **Archivo(s)**: `scanner-relay-prod-r35d.ino`.
- **Pasos**:
  - [x] Eliminar el host USB y sus callbacks.
  - [x] `Serial1.begin(9600, SERIAL_8N1, 18, 17)` en `setup()`, DIR=16 LOW,
        `setRxBufferSize(1024)`.
  - [x] Parser ASCII + CRLF, sin filtro de puntos, `QR_MIN_LEN=8`,
        cooldown de 2 s del mismo token.
  - [x] Enviar a `/api/v1/qr/validate`; abrir solo con HTTP 200.
  - [x] Sin token hardcodeado; telemetría a `/api/v1/devices/qr-rejected`.

## TSK-F89-03: Cerradura GPIO15 activo-alto no bloqueante
- **Trazabilidad**: RF-128.3, RF-128.4.
- **Archivo(s)**: `scanner-relay-prod-r35d.ino`.
- **Pasos**:
  - [x] Reposo LOW desde la primera línea de `setup()`.
  - [x] Secuencia del proveedor en tarea FreeRTOS dedicada.
  - [x] `checkLock` de 5 ms sin solaparse con la apertura.
  - [x] Serializar red mientras `relayPulsing`.

## TSK-F89-04: LEDs externos y pulsador GPIO21
- **Trazabilidad**: RF-128.5…RF-128.7.
- **Archivo(s)**: `scanner-relay-prod-r35d.ino`.
- **Pasos**:
  - [x] Rojo GPIO1 / verde GPIO2; reposo rojo ON, apertura verde 3 s.
  - [x] Diagnóstico de arranque por LED rojo, sin usar el verde.
  - [x] Identify + factory reset de WiFi en GPIO21 (`INPUT_PULLUP`).

## TSK-F89-05: Tests y documentación
- **Trazabilidad**: RF-131.
- **Archivo(s)**: `api/tests/Unit/R35dProductionSketchTest.php`,
  `docs/hardware/esp32-s3-r35d-pinmap.md`,
  `docs/esp32-qr-reader/r35d-basic-test.md`,
  `.specs/specs/{requirements,design,contracts}.md`.
- **Pasos**:
  - [x] Unit estático del sketch.
  - [x] Actualizar pinmap, informe de pruebas y specs.
  - [x] Compilar `esp32:esp32:esp32s3usbotg`.
  - [ ] Regresión completa `bash api/bin/run-tests.sh` (entorno local).
  - [ ] Validación física en la placa nueva (operador).

## Estado de ejecución (F89)

- [x] TSK-F89-01 sketch base + producción conservada
- [x] TSK-F89-02 R35D-B UART1
- [x] TSK-F89-03 cerradura GPIO15
- [x] TSK-F89-04 LEDs + GPIO21
- [x] TSK-F89-05 unit estático + docs + compilación
- [ ] Regresión completa y prueba física en la placa


# Fase 93 — Tareas

## TSK-F93-01: Presencia confirmada vs candidata
- **Trazabilidad**: RF-154.1/154.2.
- **Archivos**: `api/src/Domain/Presence/RadarPresenceDecision.php`,
  `api/src/Domain/Presence/IotSessionService.php`.
- [x] `apply` solo con confirmación (PRESENT y ABSENT).
- [x] Candidatos auditados sin mutar la sesión.
- [x] Modo por override en salas normales.

## TSK-F93-02: Consistencia y horizonte temporal
- **Trazabilidad**: RF-154.3/154.4.
- **Archivos**: `IotSessionService.php`, `PresenceEventRepository.php`,
  `PresenceEventRepositoryInterface.php`, fakes de test.
- [x] Decisión bajo `lockByRoomId()`.
- [x] `listForRoomSince()` con horizonte calculado.
- [x] `updateMetaJson()` para adjuntar la decisión.

## TSK-F93-03: Puerta Zigbee fiel
- **Trazabilidad**: RF-155.
- **Archivos**: `SensorEventDecision.php`.
- [x] REFRESH solo con `meta.entity=contact` en Zigbee.
- [x] `contact` cacheado en otros payloads ⇒ noop.

## TSK-F93-04: Snapshot de configuración del radar
- **Trazabilidad**: RF-156.2.
- **Archivos**: `ZigbeeMqttMessageMapper.php`.
- [x] `meta.settings` acotado (7 claves), sin payload completo.

## TSK-F93-05: Calibración Zigbee
- **Trazabilidad**: RF-156.1/156.3/156.4/156.5.
- **Archivos**: `ZigbeeRadarCalibrationService.php`, `bin/zigbee-ingress/publish-json.js`,
  `public/index.php`.
- [x] Status/set por transporte.
- [x] Publicación con allowlist + read-back por push.
- [x] Persistencia solo con confirmación.

## TSK-F93-06: Paneles
- **Trazabilidad**: RF-157.
- **Archivos**: `RoomLiveController.php`, `public/dashboard.html`,
  `public/assets/croquis-logic.js`.
- [x] `/live` aditivo `presence_decision`.
- [x] Etiquetas honestas en `/dashboard`.
- [x] Croquis prioriza `CANDIDATE_ABSENT`.
- [x] Modal Zigbee (avanzados) y ocultación de la prueba de paseo Tuya.

## TSK-F93-07: Captura/replay
- **Trazabilidad**: RF-158.1/158.2.
- **Archivos**: `bin/sensor-capture.php`.
- [x] Captura JSONL con eventos, settings, decisión y marcas.
- [x] `--analyze` sin efectos.

## TSK-F93-08: Tests y regresión
- **Trazabilidad**: RF-158.3.
- **Archivos**: `tests/Unit/{RadarPresenceDecisionTest,SensorEventDecisionTest,
  ZigbeeMqttMessageMapperTest,ZigbeeRadarCalibrationTest,croquis-logic.test.js}`,
  `bin/run-tests.sh` (BLOCK 66).
- [x] Regresión: **706 passed, 0 failed, 16 skipped** (API sin desplegar F93).
- [ ] Repetir tras el despliegue para ejecutar el bloque HTTP condicional.

## TSK-F93-09: Documentación y calibración física
- **Trazabilidad**: RF-156.5/RF-158.4.
- **Archivos**: `docs/ops-sensores.md`, `docs/ops.md`, `AGENTS.md`.
- [x] Procedimiento de captura y matriz de pruebas.
- [ ] Ejecutar la matriz en la sala real y registrar los valores elegidos.

## Estado de ejecución (F93)

- [x] TSK-F93-01 … TSK-F93-07 implementadas.
- [x] TSK-F93-08 regresión local en verde.
- [ ] TSK-F93-08 verificación HTTP tras despliegue.
- [ ] TSK-F93-09 pruebas físicas y elección de parámetros finales.


# Fase 94 — Tareas

## TSK-F94-01: Validador y catálogo
- **Trazabilidad**: RF-159.2/159.4.
- **Archivos**: `api/src/Domain/Sensors/SensorCalibrationValidator.php`,
  `api/public/assets/sensor-tests.json`,
  `api/tests/Unit/SensorCalibrationValidatorTest.php`.
- [x] 11 reglas puras + validación del catálogo.
- [x] Test unitario (43 checks).

## TSK-F94-02: Corridas y contexto
- **Trazabilidad**: RF-160.1/160.3.
- **Archivos**: `SensorRunStore.php`, `SensorContextBuilder.php`,
  `api/tests/Unit/SensorRunStoreTest.php`.
- [x] JSON + JSONL atómicos, 0600, whitelist de id.
- [x] Contexto: dispositivos, estado vivo, eventos, settings y efectos.
- [x] Test unitario (17 checks).

## TSK-F94-03: Endpoints
- **Trazabilidad**: RF-159.1/159.3, RF-160.2.
- **Archivos**: `api/public/index.php`.
- [x] `/sensores` + `context`, `events`, `run/*`, `step/*`, `runs`, `get`, `export`.
- [x] Validación server-side con el catálogo del repositorio.

## TSK-F94-04: UI
- **Trazabilidad**: RF-159.1/159.5, RF-160.2/160.3.
- **Archivos**: `api/public/sensores.html`, `api/public/assets/sensor-wizard.js`.
- [x] Wizard por pasos, notas, PASS/FAIL/SKIP, progreso.
- [x] Calibración Zigbee embebida.
- [x] Eventos en vivo (BD, solo pestaña visible).
- [x] Listado, apertura y exportación de corridas.

## TSK-F94-05: Verificación
- **Trazabilidad**: RF-159/160.
- **Archivos**: `api/bin/run-tests.sh` (BLOCK 67), specs y docs.
- [x] BLOCK 67 estático + HTTP condicional.
- [x] Regresión completa tras el despliegue (**727 passed, 0 failed, 13 skipped**).
- [ ] Ejecución física de la matriz con el operador.

## Estado de ejecución (F94)

- [x] TSK-F94-01 … TSK-F94-04 implementadas.
- [x] Prueba de humo local del flujo completo (run → step → check → finish).
- [x] Regresión en producción (**727 passed, 0 failed**).
- [ ] Uso en campo con el operador.


# Fase 95 — Tareas

## TSK-F95-01: Polaridad automática
- **Trazabilidad**: RF-162.
- **Archivos**: `DoorPolarity.php`, `ZigbeeMqttEventProcessor.php`,
  `SensorWizardController::polarity`, `DeviceRepository::updateMeta`.
- [x] Inversión por dispositivo en el ingress.
- [x] Endpoint y corrección del estado de sesión.
- [x] Tests unitarios de polaridad.

## TSK-F95-02: Preflight e intentos
- **Trazabilidad**: RF-163/164.
- **Archivos**: `SensorContextBuilder::preflight`, `SensorRunStore` (lock,
  active attempt), `SensorWizardController`.
- [x] Detección de dispositivos y plan.
- [x] Ventana explícita, intento inmutable, 409 por sala.
- [x] Reinicio global: archiva, cancela intento y crea corrida desde Puerta.
  Endpoint `v2/run/reset`, botón en cabecera/preflight; regresión 854/0/13.

## TSK-F95-03: Radar y luz
- **Trazabilidad**: RF-165/166/167.
- **Archivos**: `SensorCalibrationValidator` (`radar_inside`, `radar_outside`,
  `light_test`), `SensorWizardController::tune`, `switchTest`.
- [x] Detección física real y margen de fading.
- [x] Ajuste por push y verificación de efectos.
- [x] Luz con telemetría + confirmación humana.

## TSK-F95-04: Veredicto y reposo
- **Trazabilidad**: RF-167.
- **Archivos**: `SensorVerdict.php`, `SensorWizardController::finish/soak`.
- [x] Matriz por dispositivo.
- [x] `SKIP`/`UNVERIFIED` no verdes.
- [x] Reposo diferido sin proceso de fondo.

## TSK-F95-05: UI universal
- **Trazabilidad**: RF-162…RF-167.
- **Archivos**: `sensores.html`, `sensor-wizard-v2.js`, `sensor-tests-v2.json`.
- [x] Tira de 3 dispositivos, preflight, 5 tarjetas, veredicto.
- [x] Sin modo experto; panel técnico plegado; accesibilidad.

## TSK-F95-06: Verificación
- **Trazabilidad**: RF-162…RF-167.
- **Archivos**: `bin/run-tests.sh` BLOCK 68, specs, docs.
- [x] Unitarios y flujo HTTP con datos reales/sin hardware.
- [x] Regresión en producción (**791 passed, 0 failed, 13 skipped**).
- [x] Evidencia por intento, temporizadores y luz con telemetría fresca.
- [ ] Prueba física en `almacenZigbee`.

## TSK-F96-01: Modelo y migración
- **Trazabilidad**: RF-168…RF-172.
- **Archivos**: `migrations/0130_access_keys_nfc.sql`.
- [x] Tablas, índices y roles operativos.
- [x] Migración aplicada sin tocar tablas previas.

## TSK-F96-02: Dominio y API
- **Trazabilidad**: RF-168…RF-172.
- **Archivos**: `Domain/AccessKeys/*`, `AccessKeyController`, `NfcCardController`,
  `QrController`, `WorkerQrController`, `public/index.php`.
- [x] CRUD de fichas y llaves; validez y permisos.
- [x] Validación QR/NFC y auditoría.
- [x] Compatibilidad con endpoints de lector existentes.

## TSK-F96-03: Panel
- **Trazabilidad**: RF-168…RF-172.
- **Archivos**: `public/panel/index.html`.
- [x] Llaves, Fichas NFC y Accesos; descarga de QR; enlace desde trabajador.

## TSK-F96-04: Verificación
- **Trazabilidad**: RF-168…RF-172.
- **Archivos**: `tests/Unit/AccessKeyTokenTest.php`, `bin/run-tests.sh` BLOCK 69.
- [x] Unitarios de token.
- [x] Regresión completa: **773 passed, 0 failed, 15 skipped**.

## TSK-F96-05: Diagnóstico físico del R35D-B
- **Trazabilidad**: RF-173.
- **Archivos**: `docs/esp32-qr-reader/r35d-tag-probe.ino`,
  `firmware/r35d-tag-probe/`, `docs/esp32-qr-reader/r35d-tag-probe.md`,
  `docs/esp32-qr-reader/r35d-serial-observe.py`,
  `tests/Unit/R35dTagProbeSketchTest.php`.
- [x] Sketch de solo lectura, sin WiFi/API/NVS y con GPIO15 en LOW.
- [x] Volcado HEX/ASCII y `ALIVE`; runbook con respaldo/restauración.
- [x] Compilación `esp32:esp32:esp32s3usbotg`.
- [x] Unit estático: 14 checks.
- [x] Salvaguarda documentada de los binarios exactos `CERRADURA` e `IMAN` y
  restauración posterior a la prueba.
- [ ] Prueba física pendiente: QR de control + llavero EM (dispositivo apagado).

---

# Fase 97: ESP-cerradura y ESP-imán

## TSK-F97-01: Especificación y modelo

**Trazabilidad**: RF-174, RF-175

- [x] Documentar variantes, canal de puerta y máquina de estados.
- [x] Migración 0131: backfill `CERRADURA` y columnas de firmware.
- [x] Validación `CERRADURA|IMAN` en `Device`/`DeviceService`.
- [x] Alta manual, reclamación de fábrica y panel con selector de variante.
- [x] Test unitario `EspVariantTest.php`.

**Verificación**: `php tests/Unit/EspVariantTest.php`.

## TSK-F97-02: Telemetría de firmware

**Trazabilidad**: RF-175

- [x] Heartbeat acepta y persiste variante/versión.
- [x] Respuesta `variant_mismatch` sin alterar el subtipo.
- [x] El sketch ESP-imán declara `IMAN`/`2.4-iman-pulse10`.

**Verificación**: heartbeat con variante distinta devuelve true.

## TSK-F97-03: Canal SSE de puerta

**Trazabilidad**: RF-176

- [x] `ImanEventStreamController` con autenticación individual.
- [x] Resolución del sensor Zigbee del pack y snapshot contiguo.
- [x] Eventos ordenados, sin replay y sin polling a Tuya.
- [x] Ruta bypass `/dashboard-api/door-events`.

**Verificación**: 401/403/409 y snapshot con credencial válida.

## TSK-F97-04: Firmware ESP-cerradura

**Trazabilidad**: RF-174

- [x] Copia exacta del sketch productivo en `docs` y `firmware/esp-cerradura`.

**Verificación**: hash idéntico al sketch anterior.

## TSK-F97-05: Firmware ESP-imán

**Trazabilidad**: RF-174, RF-177

- [x] Controlador de salida con perfil de ensayo continuo en tarea dedicada (950/50 conservado para revertir).
- [x] Máquina `UNSYNCED/HOLDING/WAIT_OPEN/OPEN/CLOSING`.
- [x] Cliente SSE dedicado con `since_id`, `contiguous` y gracia de enlace.
- [x] Diagnóstico sin pulso; QR autorizado libera.
- [x] Conservación de WiFi/NVS al flashear.

**Verificación**: compilación `esp32:esp32:esp32s3usbotg` y pruebas de banco.

## TSK-F97-06: Regresión y pruebas HTTP

- [x] BLOCK 70 del runner: alta con/sin subtipo, reclamación IMAN,
  heartbeat y autenticación del SSE.

**Verificación**: `bash bin/run-tests.sh` con 0 fallos.

## TSK-F97-07: Publicación y carga física

- [x] Integrar en producción y aplicar migración.
- [x] Respaldar flash del ESP del proyecto en `oficina`
  (`/home/oficina/esp-backups/r35d-pre-f97-20261029-131734.bin`, 16 MB).
- [x] Compilar y cargar `firmware/esp-iman` (app en 0x10000, 115200 baudios).
- [x] Verificar arranque, credencial, pack (`PACK_ZIGBEE`), variante IMAN,
  heartbeat y snapshot SSE `contiguous=true` con estado `CLOSED` → `HOLDING`.
- [ ] Prueba física de retención, apertura, cierre y temperatura.

---

# Fase 98: Panel de gestión de llaves (/llaves)

## TSK-F98-01: Rol key_manager, scopes y guardas de sesión

**Trazabilidad**: RF-178, RF-179

- [ ] Añadir `key_manager` a `CrmUser::ROLES`.
- [ ] Mapear en `AuthApiKeyMiddleware::scopesForRole()` exactamente
  `workers:read`, `workers:write`, `worker-roles:read`, `rooms:read`,
  `keys:read`, `keys:write`.
- [ ] Denegar `nfc-cards:write`, `audit:read`, `rooms:write`, `qr:*` y
  `locks:*` a `key_manager`.
- [ ] Hacer `CrmSessionMiddleware` consciente del rol: `/llaves*` admite
  `key_manager|admin`; `/panel*` admite `admin|operator|viewer`.
- [ ] Redirección a `/llaves/login` sin sesión y a `/llaves` para
  `key_manager` que intente `/panel`.

**Archivos**: `api/src/Domain/Crm/CrmUser.php`,
`api/src/Http/Middlewares/AuthApiKeyMiddleware.php`,
`api/src/Http/Middlewares/CrmSessionMiddleware.php`,
`api/public/index.php`.

**Verificación**: unit de `scopesForRole`; `GET /panel` con cookie
`key_manager` no devuelve el panel; `/llaves` sin sesión redirige.

## TSK-F98-02: Migración 0132, scopes de llaves y endpoint de fichas

**Trazabilidad**: RF-179, RF-182

- [ ] Migración `0132` idempotente: documentar `key_manager` y ampliar scopes
  de `api_clients` con `rooms:write`.
- [ ] Cambiar `/api/v1/keys/*` de `rooms:read`/`rooms:write` a
  `keys:read`/`keys:write`.
- [x] Añadir `GET /api/v1/llaves/nfc-available` (`keys:read`) que devuelve solo
  `{id, number}` de fichas `AVAILABLE`.
- [ ] Mantener `admin`/`operator` sin cambios funcionales.

**Archivos**: `api/migrations/0132_key_manager_panel.sql`,
`api/migrations/0133_crm_user_role_key_manager.sql`,
`api/public/index.php`, `api/src/Http/Controllers/AccessKeyController.php`
(o controlador específico de fichas disponibles).

**Verificación**: unit del endpoint (solo `AVAILABLE`, sin códigos) y HTTP con
`key_manager` (200) y sin sesión (401).

## TSK-F98-03: Rutas y estructura de la UI /llaves

**Trazabilidad**: RF-178, NFR-F98.1

- [ ] Servir `public/llaves/index.html` en `GET /llaves`.
- [ ] Servir `public/llaves/login.html` en `GET /llaves/login`.
- [ ] Servir assets de `public/llaves/` en `GET /llaves/{path}` sin salir del
  directorio.
- [ ] Shell accesible: dos apartados grandes, cabecera con usuario y salir,
  mensajes claros, responsive, foco visible y targets grandes.

**Archivos**: `api/public/index.php`, `api/src/Http/Controllers/CrmController.php`
(o controlador de páginas de llaves), `api/public/llaves/index.html`,
`api/public/llaves/login.html`, `api/public/llaves/assets/*`.

**Verificación**: carga de las tres rutas, login/logout y redirección sin
sesión; revisión de teclado y contraste.

## TSK-F98-04: Empleados

**Trazabilidad**: RF-180

- [ ] Listado con búsqueda por nombre y tarjetas legibles.
- [ ] Alta por pasos: nombre, rol existente y notas.
- [ ] Edición y baja lógica con confirmación.
- [ ] Tras crear, ofrecer crear llave con el empleado preseleccionado.
- [ ] No borrar historial ni llaves al dar de baja.

**Archivos**: `api/public/llaves/index.html`,
`api/public/llaves/assets/llaves.js`, `api/public/llaves/assets/llaves.css`.

**Verificación**: flujo HTTP de alta/edición/baja con `key_manager`; la llave
de un empleado inactivo sigue denegando la apertura.

## TSK-F98-05: Listado y filtros de llaves

**Trazabilidad**: RF-181

- [ ] Listar etiqueta, titular, tipo, número de ficha, caducidad y estado.
- [ ] Filtros de búsqueda, estado y tipo.
- [ ] Mostrar “compartida” para titular `ROLE`, sin inventar trabajador.
- [ ] No renderizar códigos de ficha ni tokens.

**Archivos**: `api/public/llaves/assets/llaves.js`,
`api/public/llaves/assets/llaves.css`.

**Verificación**: filtros combinados y revisión de que el DOM no contiene
tokens ni códigos.

## TSK-F98-06: Asistente de creación

**Trazabilidad**: RF-182

- [ ] Paso 1: empleado activo o rol compartido, con aviso de llave compartida.
- [ ] Paso 2: QR o ficha; fichas desde `/api/v1/llaves/nfc-available`.
- [ ] Paso 3: permisos precargados desde `/api/v1/keys/defaults`, editables;
  caducidad local del hotel convertida a UTC.
- [ ] Paso 4: resumen y `POST /api/v1/keys`.
- [ ] Ante `409` de ficha no disponible: mensaje claro y recarga de fichas sin
  perder el formulario.

**Archivos**: `api/public/llaves/assets/llaves.js`,
`api/public/llaves/assets/llaves.css`, `api/public/llaves/index.html`.

**Verificación**: flujo HTTP de llave QR y llave ficha; simulación de ficha
ocupada entre pasos → `409` y recarga.

## TSK-F98-07: QR, ficha, edición y revocación

**Trazabilidad**: RF-183, RF-184

- [ ] Mostrar y descargar el QR solo al crear o regenerar; no recuperarlo
  después.
- [ ] Regenerar con advertencia de que el QR anterior deja de funcionar.
- [ ] Indicar el número de ficha física a entregar, sin su código.
- [ ] Editar etiqueta, caducidad, permisos y ficha (solo NFC).
- [ ] Revocar con confirmación; titular y tipo no editables.

**Archivos**: `api/public/llaves/assets/llaves.js`,
`api/public/llaves/assets/llaves.css`, `api/public/llaves/index.html`.

**Verificación**: descarga PNG, regeneración invalidando el token anterior,
edición y revocación; intento de cambiar titular/tipo no disponible en UI.

## TSK-F98-08: Tests y regresión

**Trazabilidad**: RF-178…RF-184, NFR-F98.1…NFR-F98.4

- [ ] Unit de roles/permisos: `key_manager` exacto y `admin|operator|viewer`
  con `/panel`.
- [ ] Unit del endpoint `nfc-available`: solo `AVAILABLE`, solo `id`/`number`.
- [ ] BLOCK HTTP F98: login `key_manager`, CRUD empleado, llave QR, ficha
  disponible, `409` de ficha no disponible, denegación de `/panel`,
  denegación de `POST /api/v1/nfc-cards`, `403` sin sesión y regeneración.
- [ ] Regresión completa con `bash bin/run-tests.sh` en verde.
- [ ] Comprobar que no hay llamadas Tuya, pollers ni cambios en sensores.

**Archivos**: `api/tests/Unit/KeyManagerRoleTest.php`,
`api/tests/Unit/NfcAvailableTest.php`, `api/bin/run-tests.sh` (BLOCK 71).

**Verificación**: `bash bin/run-tests.sh` con 0 fallos y revisión de
trazabilidad RF/TSK.

## TSK-F98-09: Identidad corporativa Vía Valentia

**Trazabilidad**: RF-185, NFR-F98.5, NFR-F98.6

- [x] Añadir `assets/via-valentia-logo.png` (181×56, PNG transparente).
- [x] Crear `assets/brand-tokens.css` con azul `#0c4b7f`, oro `#dea139` y
  neutros cálidos.
- [x] Cargar tokens en `index.html` y `login.html`; mapearlos en `llaves.css`
  y en el CSS inline del login con valores de respaldo.
- [x] Sustituir el icono genérico por el logo corporativo en login y cabecera.
- [x] Mantener semántica de estados, contraste, foco y tamaños accesibles.
- [x] Ampliar BLOCK 71: assets, enlaces, PNG local, ausencia de dependencia
  externa y HTTP 200 de los nuevos estáticos.

**Archivos**: `api/public/llaves/{login,index}.html`,
`api/public/llaves/assets/{brand-tokens.css,llaves.css,via-valentia-logo.png}`,
`api/bin/run-tests.sh`.

**Verificación**: `node --check` del JS, `bash -n` del runner, `php
tests/Unit/KeyDeskAccessTest.php` y regresión completa con 0 fallos.
# Tasks — Cerraduras Hotel

> **F92 — Última revisión**: 2026-10-27 · **Estado**: en ejecución.
> **F91 — Última revisión**: 2026-10-27 · **Estado**: TSK-91.00 completada; resto pendiente.
> **F90 — Última revisión**: 2026-10-26 · **Estado**: banco de oficina y tres dispositivos
> emparejados; caracterización funcional, integración y host definitivo pendientes.

---

# Fase 92: Estado de conectividad por transporte

## TSK-92.00: Especificación de la liveness por transporte

**Trazabilidad**: RF-152..RF-157

- [x] Actualizar `requirements.md`, `design.md`, `contracts.md` y `tasks.md` con la decisión.
- [x] Documentar la semántica de `tuya_cloud`, `state` y `online_probed_at`.
- [x] Documentar el límite de availability en dispositivos de batería.

**Verificación**: revisión de los cuatro documentos y coherencia entre ellos.

## TSK-92.01: Política pura de liveness

**Trazabilidad**: RF-152, RF-153, RF-154

- [x] Crear `api/src/Domain/Devices/DeviceLivenessService.php` con categorías
  `camera|zigbee|tuya|local|other` y resolución por transporte.
- [x] Mantener compatibilidad legacy para `transport=NULL`.
- [x] Exponer `source` y `reason` para el panel.
- [x] Unit `DeviceLivenessServiceTest.php`.

**Verificación**: unit sin red; casos Zigbee operational/degraded, cámara, Tuya y legacy.

## TSK-92.02: Sonda de cámara

**Trazabilidad**: RF-154

- [x] Crear `api/src/Domain/Devices/CameraReachabilityProbe.php`.
- [x] Parseo RTSP sin credenciales y sonda ffprobe/TCP con timeout.
- [x] Persistir `online_state`/`online_probed_at` solo bajo demanda.
- [x] Unit de parseo y fallback sin red.

**Verificación**: unit; sonda manual con las cámaras de la sala 14.

## TSK-92.03: Endpoints y rutas laterales

**Trazabilidad**: RF-152, RF-155

- [x] `device-status` usa la política nueva y añade `liveness_source`/`liveness_reason`.
- [x] `ping-all-devices` añade `verify_cameras` y ramas Zigbee/CAMERA.
- [x] `probeTuyaOnlineOnce` y `tuya-quota` respetan el transporte.
- [x] Reset/apply-pack y `resolvePresenceDeviceForRoom` excluyen Zigbee.
- [x] `tuya_cloud` se calcula por categoría.

**Verificación**: HTTP contra sala 14; sin llamadas Tuya para Zigbee.

## TSK-92.04: Availability Zigbee

**Trazabilidad**: RF-153.3, RF-153.4

- [x] Añadir `device_external_id` al diagnóstico de availability.
- [x] Persistir availability en `online_state`/`online_probed_at`.
- [x] No tocar el pipeline de presencia ni crear eventos de dominio.
- [x] Tests de mapper/processor.

**Verificación**: unit del mapper y del processor; sin broker real.

## TSK-92.05: Panel `/dashboard`

**Trazabilidad**: RF-156

- [x] `devIsTuyaCloud` basado en `d.tuya_cloud`/transporte.
- [x] Etiquetas Zigbee/Cámara y motivos de `unknown`.
- [x] `verify_cameras` en autoPing y botón «Comprobar».
- [x] Título del botón sin referencia exclusiva a Tuya.

**Verificación**: revisión estática y manual en navegador.

## TSK-92.06: Pruebas y regresión

**Trazabilidad**: RF-157

- [x] Actualizar BLOCK 30 para no asumir Tuya por `kind`.
- [x] Añadir BLOCK F92 con sala 14 y guardias de cuota.
- [x] Ejecutar `bash api/bin/run-tests.sh`.
- [x] Verificación manual del pack `Pack Zigbee` en verde.

**Verificación**: 0 failures y captura/JSON de sala 14.

## Estado de ejecución (F92)

- [x] TSK-92.00 especificación
- [x] TSK-92.01 política
- [x] TSK-92.02 cámara
- [x] TSK-92.03 endpoints
- [x] TSK-92.04 availability
- [x] TSK-92.05 panel
- [x] TSK-92.06 pruebas

**Verificación**: regresión 2026-10-27 → **701 passed, 0 failed, 12 skipped**. Sala 14:
**9/9 online** (`zigbee_push` ×3, `camera_probe` ×2, `esp32_heartbeat` ×4). Ping Zigbee con
`verify_tuya=true` no incrementó `run/tuya-quota.json`.

---

# Fase 91: Integración Zigbee aislada en `almacenZigbee`

## TSK-91.00: Especificación y diseño de la fase

**Trazabilidad**: RF-143..RF-151

- [x] Actualizar `requirements.md` con la provisión aislada, distinción de transporte en el panel,
  ingesta MQTT, buffer con ACK posterior a persistencia, luz operativa, algoritmo de presencia,
  panel del almacén, aceptación y endurecimiento.
- [x] Actualizar `design.md` con arquitectura, modelo de datos, spool, mapa v2, máquina de estados
  de presencia, modos y conservación del algoritmo de cámara.
- [x] Actualizar `contracts.md` con variables, mapa v2, registro de spool, evento canónico,
  decisión de presencia, campos aditivos, endpoint de luz y errores.
- [x] Actualizar `tasks.md` con el desglose por fases y criterios de verificación.
- [x] Mantener implementación, migraciones, provisioning y hardware fuera de esta tarea.

**Verificación**: revisión de los cuatro documentos y coherencia entre RF, diseño, contratos y
tareas. Sin cambios de código.

## TSK-91.01: Esquema de transporte y configuración de presencia

**Trazabilidad**: RF-143.1..RF-143.7, RF-144.4, RF-144.5, RF-148.4

- [x] Añadir migración aditiva `devices.transport` (`VARCHAR(16) NULL`) y su presentación
  `UNKNOWN`; sin backfill heurístico.
- [x] Añadir migración aditiva de columnas de presencia a `room_types` con los defaults del
  contrato y validación de rangos.
- [x] Actualizar `Device`, `DeviceRepository`, `DeviceService` y `RoomType` para leer/escribir los
  nuevos campos sin romper payloads existentes.
- [x] Tests unitarios de valores admitidos, defaults, rangos y ausencia de inferencia.

**Verificación**: `php -l`, tests unitarios y migración aplicada en base descartable.

## TSK-91.02: API de transporte y estado de provisión

**Trazabilidad**: RF-144.3..RF-144.7

- [x] Exponer `transport` e `integration_status` de forma aditiva en dispositivos, packs y detalle
  de sala.
- [x] Aceptar `transport` en alta y edición de dispositivos; default `UNKNOWN`.
- [x] Calcular `integration_status` sin sondeo: mapa, último evento, frescura y salud del spool.
- [x] Tests HTTP de compatibilidad: clientes antiguos siguen funcionando; campos nuevos correctos.

**Verificación**: tests unitarios/HTTP y regresión de contratos existentes.

## TSK-91.03: Flujo de alta en `/panel`

**Trazabilidad**: RF-144.1, RF-144.2, RF-144.6..RF-144.8

- [x] Añadir alta/edición de habitaciones con código, tipo, notas y pack.
- [x] Añadir acción “Asignar pack” usando `POST /api/v1/rooms/{id}/apply-pack/{pack_id}`.
- [x] Añadir insignia de transporte y estado de provisión en dispositivos y packs.
- [x] Exigir pack en el alta de dispositivo y evitar el estado “Sin pack” inválido.
- [x] Etiquetar `almacenZigbee` como piloto Zigbee y no confundirlo con el almacén actual.
- [x] Accesibilidad: diálogo semántico, foco, Escape, teclado y `aria-live`.

**Verificación**: prueba manual en `/panel` y tests de lógica de estados.

## TSK-91.04: Provisión idempotente de pack, sala y dispositivos

**Trazabilidad**: RF-143.1..RF-143.7

- [x] Crear `api/bin/provision-zigbee-almacen.php` con `--dry-run` y `--apply`.
- [x] Verificar `ALMACEN_BEBIDAS`; crear `PACK_ZIGBEE`, `almacenZigbee` y los tres dispositivos
  con IEEE, etiquetas y `transport=ZIGBEE2MQTT`.
- [x] Rechazar colisiones y no modificar otras salas; no habilitar MQTT ni servicios.
- [x] Test de idempotencia y de aislamiento del almacén existente.

**Verificación**: `--dry-run` sobre base descartable, `--apply`, segunda ejecución sin cambios,
consulta de topología.

## TSK-91.05: Ingreso MQTT con ACK posterior a persistencia

**Trazabilidad**: RF-145.1..RF-145.10, RF-146.1..RF-146.9

- [x] Crear `api/bin/zigbee-ingress/` con cliente MQTT 5, `customHandleAcks`, QoS y sesión persistente.
- [x] Persistir el sobre en spool con `fsync` y `rename` atómico antes de confirmar.
- [x] Aplicar backpressure y no confirmar si el spool falla o está lleno.
- [x] Estado operativo en `api/run/zigbee-ingress-status.json` sin secretos.
- [x] Tests: ACK después de persistir, fallo de disco sin ACK, reconexión, límites y credenciales
  fuera de `argv`.

**Verificación**: tests Node sin broker (spool temporal y handler inyectable); el arranque real requiere `npm install` en `api/bin/zigbee-ingress`.

## TSK-91.06: Consumidor de spool, mapa v2 y entrega al dominio

**Trazabilidad**: RF-145.2..RF-145.9, RF-146.3..RF-146.7

- [x] Implementar `api/bin/zigbee-spool-worker.php` con orden, reintento, cuarentena, métricas y
  replay manual auditado.
- [x] Implementar mapa v2: `contact`, `presence` y `state` con sensores `PROXIMITY`, `PRESENCE` y
  `SWITCH`; rechazar topics `*-oficina` en producción.
- [x] Marcar `bootstrap` sin transición; ignorar `availability` como ausencia.
- [x] Entregar puerta/presencia a `IotSessionService` y luz al manejador de switch.
- [x] Tests de mapping, inversión de contacto, duplicados, eventos parciales, bootstrap,
  cuarentena y replay sin doble efecto.

**Verificación**: tests unitarios/integración y dry-run con payloads reales del banco.

## TSK-91.07: Algoritmo de presencia por radar y conservación de cámara

**Trazabilidad**: RF-148.1..RF-148.12, RF-149.2..RF-149.4

- [x] Implementar `RadarPresenceDecision` con modos `camera_fusion`, `radar_door`,
  `radar_only_shadow`, `radar_only` y `mixed`.
- [x] Implementar máquina de estados, evidencia temporal, histéresis, frescura y ausencia.
- [x] Integrar solo `PRESENT_CONFIRMED` con el motor; candidatos y stale no producen efectos.
- [x] Conservar `PresenceEvidence`/cámara sin cambios y usarlos como referencia/rollback.
- [x] Tests de entrada, permanencia, salida, huecos, duplicados, 24 h simuladas, sala vacía,
  sensor stale y discrepancia shadow.

**Verificación**: tests unitarios deterministas y simulación temporal; sin hardware.

## TSK-91.08: Luz Zigbee operativa y control manual

**Trazabilidad**: RF-147.1..RF-147.8, RF-149.5

- [x] Implementar `ZigbeeSwitchGateway` y seleccionarlo por `transport=ZIGBEE2MQTT`.
- [x] Publicar `ON`/`OFF` QoS 1, sin `TOGGLE`, con auditoría y timeout acotado.
- [x] Confirmar por estado push; deduplicar 2–3 reportes; marcar `unconfirmed` sin bucle.
- [x] Añadir `POST /almacen-api/switch` con autorización, errores 404/409/503 y auditoría.
- [x] Tests: confirmación, timeout, duplicados, cambio manual y transporte no soportado.

**Verificación**: tests unitarios/HTTP; la prueba física con lámpara queda para la aceptación F91.12.

## TSK-91.09: Panel `/almacen` para `almacenZigbee`

**Trazabilidad**: RF-149.1..RF-149.7

- [x] Distinguir la sala piloto del almacén actual en el selector y la cabecera.
- [x] Mostrar presencia confirmada/candidata/stale, puerta, luz y frescura con texto y color.
- [x] Mostrar evidencia, motivo de descarte y salud del buffer.
- [x] Añadir control manual de luz con estado confirmado/pendiente/error.
- [x] Ocultar acciones de refresco Tuya para dispositivos Zigbee.
- [x] Mantener SSE y accesibilidad; sin polling web nuevo.

**Verificación**: tests de lógica de presentación, contrato estático y endpoint real; revisión visual en navegador pendiente.

## TSK-91.10: Endurecimiento del canal local

**Trazabilidad**: RF-151.1..RF-151.5

- [x] Restringir `POST /almacen-api/motion` a loopback, worker autenticado o proxy de confianza.
- [x] Revisar credenciales MQTT fuera de `argv`, logs, mapas y spool.
- [x] Añadir permisos restrictivos y exclusión de Git para spool y backups.
- [x] Replay de spool con confirmación y auditoría.
- [x] Tests de acceso no autorizado y de ausencia de secretos en logs.

**Verificación**: tests HTTP/estáticos, permisos y auditoría de replay; sin broker real.

## TSK-91.11: Pruebas, regresión y guardias

**Trazabilidad**: RF-150.1, RF-150.7

- [x] Añadir tests unitarios, HTTP y Node de todas las piezas nuevas.
- [x] Añadir bloque de runner con marcadores F91 y guardias F74/F78/F90.
- [x] Verificar que no hay poller, `setInterval` de sondeo, REST Tuya ni servicios eliminados.
- [x] Ejecutar `bash api/bin/run-tests.sh` con 0 fallos en entorno seguro.
- [x] Documentar resultados y limitaciones.

**Verificación**: regresión completa 2026-10-27 → 726 passed, 0 failed, 5 skipped; BLOCK 64 y guardias F74/F78/F90 en verde.

## TSK-91.12: Aceptación física — DIFERIDA

**Trazabilidad**: RF-150.2..RF-150.4

> **DIFERIDA**: no se ejecuta hasta instalar los dispositivos en la sala. El software
> queda preparado y el banco se probará antes con los equipos sobre la mesa.

- [ ] Renombrar los dispositivos a los nombres definitivos y actualizar el mapa.
- [ ] Puerta: 10 ciclos OPEN/CLOSED, orden, deduplicación y semántica.
- [ ] Presencia: entrada, permanencia, salida, sala vacía y ocupación continua ≥24 h.
- [ ] Luz: ciclos ON/OFF, confirmación, cambio manual y reinicio.
- [ ] Caídas de ingreso, broker, consumidor y BD; recuperación del spool.
- [ ] Comparar `radar_only_shadow` con la referencia y registrar falsos positivos, entradas
  perdidas y efectos falsos.
- [ ] Decidir con evidencia si se promueve `radar_only` o se mantiene `mixed`/`radar_door`.

**Verificación**: informe fechado con evidencia y actualización de los cuatro documentos.

## TSK-91.13: Activación software, despliegue físico y rollback

**Trazabilidad**: RF-149.1..RF-151.5, RF-150.5/RF-150.6

### Software (completado)

- [x] Añadir `ZIGBEE_SPOOL_ENABLED` y guardia de arranque del consumidor.
- [x] Unidades `cerraduras-zigbee-tunnel`, `cerraduras-zigbee-ingress` y
  `cerraduras-zigbee-spool`.
- [x] Arranque/parada condicional en `start-all.sh`/`stop-all.sh`.
- [x] Bloque aditivo `zigbee` en `health/deep`.
- [x] `zigbee-readiness.php` y `zigbee-install-deps.sh`.
- [x] Modo `mixed`: puerta cerrada → `radar_door`; puerta abierta → `radar_only`.
- [x] Documentación operativa `docs/ops-zigbee.md` y guardias en BLOCK 64.

### Instalación física (pendiente)

- [ ] Instalar y aceptar puerta Zigbee; conservar rollback.
- [ ] Instalar y aceptar presencia con el modo aprobado; conservar cámara como referencia.
- [ ] Instalar la luz con electricista autorizado y aceptación.
- [ ] Probar rollback por dispositivo sin borrar auditoría, spool ni topología.
- [ ] Informar cambios, verificación y siguiente fase al cerrar cada paso.

**Verificación**: software con regresión completa; aceptación física y rollback pendientes de la
instalación en la sala.

### Estado de ejecución (F91)

- [x] TSK-91.00 especificación y diseño
- [x] TSK-91.01 esquema
- [x] TSK-91.02 API
- [x] TSK-91.03 panel de alta
- [x] TSK-91.04 provisión
- [x] TSK-91.05 ingreso MQTT
- [x] TSK-91.06 consumidor y mapa v2
- [x] TSK-91.07 presencia por radar
- [x] TSK-91.08 luz operativa
- [x] TSK-91.09 panel del almacén
- [x] TSK-91.10 endurecimiento
- [x] TSK-91.11 pruebas y regresión
- [ ] TSK-91.12 aceptación física (DIFERIDA)
- [x] TSK-91.13 software / [ ] instalación física

# Fase 90: Consumidor Zigbee MQTT pre-hardware y migración gradual

## TSK-90.00: Actualizar especificación del alcance pre-hardware

**Trazabilidad**: RF-133..RF-136

- [x] Actualizar `requirements.md → design.md → contracts.md → tasks.md` con el worker software,
  contrato de mapping, guardas de seguridad y límites pre-hardware, antes de escribir código.
- [x] Mantener host, instalación del broker/Zigbee2MQTT, hardware, configuración de red y pruebas
  físicas fuera de esta autorización.
- [x] Aprobación implícita por la autorización explícita del usuario para implementar este alcance.

## TSK-90.01: Parser Zigbee2MQTT y mapa de entidades

**Trazabilidad**: RF-136.3, RF-136.4, RF-136.6

- [x] Añadir el parser puro de topic/payload y configuración de dispositivos por topic.
- [x] Aceptar solo `contact`, `occupancy`, `state`; emitir únicamente los valores expresamente
  mapeados a `PROXIMITY` o `PRESENCE`.
- [x] Reconocer `availability` como diagnóstico sin mutación de estado; rechazar JSON inválido,
  payload >64 KiB, valor no escalar y mapeos inválidos.
- [x] Rechazar mapa vacío para que un worker habilitado falle cerrado antes de suscribirse.
- [x] Probar mappings, multi-entidad, valor/topic no mapeado y source_event_id determinista.

**Verificación**: `php tests/Unit/ZigbeeMqttMessageMapperTest.php` y auto-descubrimiento unitario.

## TSK-90.02: Worker de transporte opcional y entrega al dominio

**Trazabilidad**: RF-133.2, RF-133.3, RF-136.1, RF-136.2, RF-136.4, RF-136.5, RF-136.6

- [x] Implementar proceso configurable con `mosquitto_sub`, flag disabled por defecto y sin
  dependencia de shell; topic/payload simulados mediante `--stdin --dry-run`; suscripción QoS 1
  con sesión persistente y client id configurable.
- [x] Resolver device → pack → room y llamar `IotSessionService::processEvent()` como único
  escritor mediante una fábrica compartida por API/worker. Mantener los efectos post-commit que
  tiene el pipeline API; el consumer no agrega cliente REST Tuya ni temporizadores.
- [x] Reintentar desconexión/fin del cliente MQTT con backoff 1–30 s; un mensaje inválido no mata
  el proceso.
- [x] Documentar el límite de fiabilidad: el CLI puede ACKear antes del commit a BD, por lo que no
  se promete atomicidad entre Mosquitto y `IotSessionService`.
- [x] Añadir pruebas de modo dry-run, configuración deshabilitada y policy de reconexión.

**Verificación**: unit tests, `php -l` y `php bin/zigbee-mqtt-worker.php --help`; no conectar broker.

## TSK-90.03: Provider auditado y guardia de no-Tuya

**Trazabilidad**: RF-133.4, RF-136.5, RF-136.7

- [x] Añadir migración `0126` para admitir `ZIGBEE2MQTT` en
  `presence_events.provider`, y declarar provider canónico en el modelo.
- [x] Añadir test de guardia para default disabled y ausencia de dependencias/llamadas cloud Tuya
  en el worker, además del caso de mapper; BLOCK 62 queda añadido al runner (no ejecutado porque
  el runner completo no es seguro en este host).
- [x] No añadir endpoint HTTP, claves nuevas, configuración de Tuya, unit systemd, cron ni gestión
  desde `start-all.sh`/`stop-all.sh`.

**Verificación**: tests unitarios + BLOCK 62; no aplicar migración contra BD real.

## TSK-90.04: Configuración de ejemplo y regresión

**Trazabilidad**: RF-136.1..RF-136.8

- [x] Añadir `.env.example` sin credenciales ni datos sensibles y mapa JSON de ejemplo sin dispositivos
  registrados ni datos sensibles.
- [x] Ejecutar unit tests y evaluar si `bash bin/run-tests.sh` es seguro. Se ejecutaron las units;
  los tests F90 pasan; la suite de units dio 47 scripts OK y `WorkerSessionTest.php` falló antes de
  conectar por falta de `DB_NAME`. El runner completo se omitió porque hay servicios en 8080/3306,
  falta `.env` del worktree y no se puede demostrar que la BD sea descartable. No arrancar broker
  ni tocar infraestructura real.
- [x] Comprobar diff de configuración para confirmar ausencia de claves/valores sensibles y que no hay
  arranque automático.

## TSK-90.05: Recepción, banco e instalación — BLOQUEADAS

**Trazabilidad**: RF-134.1–RF-134.3, RF-135.1–RF-135.3, RF-136.8

**Bloqueada hasta**: recepción de hardware, mensajes reales observados, host elegido, seguridad del
broker aprobada, mapa por equipo revisado y aprobación de los cuatro documentos SDD actualizados.

- [ ] Registrar dongle/dispositivos, versiones, exposiciones y payloads reales; no usar catálogo
  como evidencia ni inventar capacidades.
- [ ] Instalar/configurar Zigbee2MQTT y Mosquitto en el host que el usuario decida y validar
  recepción/reconexión local. Ninguna acción de instalación forma parte de TSK-90.01..90.04.
- [ ] Probar hardware en banco de oficina y verificar eventos del dominio/auditoría.
- [ ] Migrar dispositivos del almacén uno por uno, conservar Tuya para los roles no migrados y
  preparar rollback individual.
- [ ] Para ZBMINIL2, intervención solo por electricista autorizado y circuito desenergizado.

> No ejecutar tareas de hardware hasta su recepción y autorización específica. Esta fase no inicia
> broker, no instala unidades ni modifica servicios reales.

## TSK-90.06: Especificar el paquete de despliegue aislado

**Trazabilidad**: RF-137..RF-141

- [x] Ampliar `requirements.md`, `design.md`, `contracts.md` y `tasks.md` con el paquete
  Compose aislado, contrato de scripts, variables, invariantes de seguridad y límites.
- [x] Dejar explícito que no se ejecuta en `oficina` ni se toca Docker/red/firewall/systemd del
  host de banco.
- [x] Mantener bloqueadas las tareas de hardware, host definitivo y validación física.

**Verificación**: revisión de los cuatro documentos y ausencia de secretos/IPs/rutas de oficina.

## TSK-90.07: Paquete Compose y plantillas

**Trazabilidad**: RF-137.1..RF-137.6, RF-139.2

- [x] Crear `deploy/zigbee/` con `docker-compose.yml`, `.env.example`, `.gitignore`,
  `mosquitto/mosquitto.conf.example` y `zigbee2mqtt/configuration.yaml.example`.
- [x] Fijar imágenes por variables obligatorias sin `latest`, puertos loopback por defecto,
  `restart: unless-stopped`, `read_only`, `tmpfs`, `cap_drop: [ALL]`, capabilities mínimas,
  `no-new-privileges`, límites y logs acotados.
- [x] Configurar adaptador TCP mediante variables, `adapter: ember`, `baudrate: 115200`,
  `rtscts: false` documentados como iniciales y `permit_join: false`.
- [x] Sin privileged, host network, namespaces del host, socket Docker ni montajes peligrosos.

**Verificación**: YAML parseable y revisión estática de invariantes.

## TSK-90.08: Scripts operativos

**Trazabilidad**: RF-138.1..RF-138.4, RF-139.1..RF-139.4, RF-140.1

- [x] `preflight.sh` de solo lectura con Docker/Compose, disco, puertos, TCP del dongle y
  colisión de proyecto; sin instalar ni reiniciar.
- [x] `deploy.sh` idempotente y fail-closed que valida `.env`, imágenes, placeholders, plantillas
  y contraseñas; crea solo directorios del proyecto y levanta solo su proyecto Compose.
- [x] `verify.sh` con estado, salud, listeners loopback, MQTT controlado y revisión de logs sin
  secretos.
- [x] `backup.sh` con tar+sha256, `restore.sh` con confirmación y destino nuevo, y
  `rollback.sh` con down del proyecto conservando datos.
- [x] README operativo con banco, secretos fuera de Git, traslado al host definitivo, backup,
  restore y rollback, dejando claro que no se desplegó ni tocó `oficina`.

**Verificación**: `bash -n` de todos los scripts; ninguna ejecución de deploy ni contacto con el dongle.

## TSK-90.09: Tests estáticos y guardia del runner

**Trazabilidad**: RF-141.1, RF-141.2

- [x] Añadir `api/tests/Unit/ZigbeeDeployPackageTest.php` con checks de archivos, prohibiciones,
  loopback, `permit_join`, imágenes, secretos/IPs/rutas, `set -eu` y falta de wiring.
- [x] Añadir BLOCK 63 al runner con marcadores F90 y guardias de no interferencia, sin requerir
  Docker, red ni hardware.

**Verificación**: `php tests/Unit/ZigbeeDeployPackageTest.php` y ejecución aislada del bloque.

## TSK-90.10: Verificación final y entrega pre-host

**Trazabilidad**: RF-141.3, RF-141.4

- [x] Ejecutar `bash -n` de scripts, parseo YAML con Python y `shellcheck` si está disponible.
- [x] Ejecutar tests nuevos y guardias; registrar resultados.
- [x] Confirmar ausencia de wiring en `start-all.sh`/`stop-all.sh`/systemd y de cambios de host.
- [x] Informar archivos, decisiones, no interferencia, commits/merge y pendientes de host definitivo.

**Verificación**: informe final; no se ejecuta `deploy.sh` ni comandos contra `oficina`.

## TSK-90.11: Corregir propietarios para contenedores no-root

**Trazabilidad**: RF-137.7, RF-138.2, RF-139.3, RF-141.1, RF-141.2

- [x] Fijar `user:` no-root configurable en Compose y documentar `MOSQUITTO_UID/GID` y
  `Z2M_UID/GID` en `.env.example` (valores iniciales a confirmar con las imágenes).
- [x] `deploy.sh` valida UID/GID numéricos no `0`; como root crea/ajusta directorios `0700`,
  `passwd` `0400` y `configuration.yaml` de Zigbee2MQTT `0600`; sin root valida o aborta sin
  elevar privilegios.
- [x] `preflight.sh` comprueba UID/GID y propietarios existentes sin modificar nada.
- [x] `restore.sh` advierte del reajuste manual de propietarios; no ejecuta `chown`.
- [x] README documenta ejecución como root, precreación de directorios y verificación de UIDs
  reales de las imágenes.
- [x] Ampliar test estático y BLOCK 63 (user no-root, UID/GID ≠ 0, propietarios, sin `sudo`,
  sin `chmod 777`, sin referencias de ejecución a `oficina`).

**Verificación**: `bash -n`, test PHP, YAML parseable y `docker compose config --quiet` con
entorno temporal en `/tmp`; sin ejecutar deploy/preflight real ni contactar `oficina`.

## TSK-90.12: Desplegar el banco Zigbee en oficina

**Trazabilidad**: RF-133.1, RF-134.2, RF-137.1, RF-138.1, RF-139.1, RF-140.1

- [x] Copiar el paquete a `/opt/cerraduras-zigbee` y crear `.env` local con secretos fuera de Git.
- [x] Crear el fichero de contraseñas de Mosquitto; validar propietarios no-root.
- [x] Ejecutar `preflight.sh`, `deploy.sh` y `verify.sh` en `oficina`; resultado 10 OK / 0 fallos.
- [x] Confirmar conexión de Zigbee2MQTT al Dongle-M, formación de red y reconexión tras reinicio
  (`Adapter network matches config`).
- [x] Probar ciclo `rollback` → `backup` → `deploy` → `verify`, conservando datos.
- [x] Registrar versión, imágenes, rutas, puertos y resultados en
  `docs/hardware/zigbee-bench-oficina.md`, sin secretos.
- [x] Confirmar que no se tocaron systemd, red, firewall ni otros contenedores.

**Verificación**: `verify.sh` 10 OK; logs de Zigbee2MQTT con 0 dispositivos y red recuperada.
Pendiente: sensores y migración al almacén.

## TSK-90.13: Emparejar y validar SNZB-04P en banco

**Trazabilidad**: RF-134.1, RF-134.2, RF-136.3

- [x] Emparejar `puerta-oficina` (`0xc09b9efffef431fb`) con `permit_join` temporal y
  `permit_join` desactivado al terminar.
- [x] Documentar entidades reales (`contact`, `battery`, `battery_low`, `tamper`, `voltage`,
  `linkquality`, `update`), firmware y botones correctos.
- [x] Verificar 5 aperturas/cierres = 10 transiciones sin duplicados; `contact:false` cerrado y
  `contact:true` abierto; `tamper:false` con tapa colocada.
- [x] Comprobar persistencia tras reinicio (`1 device joined`, red recuperada).
- [x] Crear backup con el dispositivo emparejado
  (`zigbee-backup-20261026T134153Z.tar.gz`).
- [ ] Medir alcance/ubicación real y latencia con marcas temporales (pendiente).
- [ ] Definir el mapping del worker y probar el flujo de dominio (pendiente).

**Verificación**: logs de Zigbee2MQTT y `docs/hardware/zigbee-bench-oficina.md`.

## TSK-90.14: Emparejar y probar ZY-M100-S_2 y ZBMINIL2 en banco

**Trazabilidad**: RF-134.1, RF-134.2, RF-142.1–RF-142.5

- [x] Emparejar `presencia-oficina` (`0xa4c138b2a3c49dbe`) como `ZY-M100-S_2`, renombrar y
  desactivar `permit_join`.
- [x] Documentar entidades, configuración inicial, LQI, `target_distance=0` y el volumen de
  mensajes observado (~75/2 min en reposo).
- [x] Emparejar `luz-oficina` (`0xf044d3fffecd9e8e`) como `ZBMINIL2`, renombrar y desactivar
  `permit_join`.
- [x] Probar 3 ciclos ON/OFF con confirmación de estado MQTT y respuesta física de la lámpara;
  dejar el relé en OFF.
- [x] Documentar que el ZBMINIL2 es EndDevice (no router), `S1`/`S2` libres y
  `power_on_behavior=off`.
- [x] Backup con los tres dispositivos y verificación de persistencia (`3 devices joined`).

**Verificación**: `verify.sh` 10 OK; logs de Z2M; `docs/hardware/zigbee-bench-oficina.md`.

## TSK-90.15: Caracterización funcional completa — PENDIENTE

**Trazabilidad**: RF-142.2, RF-142.4, RF-142.5

- [ ] Ejecutar el brief `docs/hardware/zigbee-capabilities-brief.md` en una sesión nueva.
- [ ] Medir push/consulta, topics, comandos, latencias con marcas temporales, frecuencia en
  reposo/actividad y límites reales de cada dispositivo.
- [ ] Confirmar retorno a `false` del ZY-M100-S_2, falsos positivos y fiabilidad de
  `target_distance`; probar botón físico e interruptor externo del ZBMINIL2.
- [ ] Actualizar `docs/hardware/zigbee-capabilities.md` y revisar si procede ajustar el mapping
  del worker antes de cualquier integración.

### Estado de ejecución (F90 — paquete de despliegue)

- [x] TSK-90.06 especificación
- [x] TSK-90.07 Compose y plantillas
- [x] TSK-90.08 scripts
- [x] TSK-90.09 tests/runner
- [x] TSK-90.10 verificación final
- [x] TSK-90.12 banco de oficina desplegado (`zigbee-local`)
- [x] TSK-90.13 SNZB-04P emparejado y validado en banco (`puerta-oficina`)
- [x] TSK-90.14 ZY-M100-S_2 y ZBMINIL2 emparejados y probados en banco
- [ ] TSK-90.15 caracterización funcional completa (pendiente)
- [ ] Mapa MQTT real y flujo de dominio (pendiente)
- [ ] Traslado y validación en host definitivo (bloqueado)

Verificación pre-host ejecutada (2026-10-26), sin Docker de proyecto, red ni hardware:

- `php api/tests/Unit/ZigbeeDeployPackageTest.php` → **264 passed, 0 failed**.
- BLOCK 63 ejecutado de forma aislada → **41 passed, 0 failed** (el runner completo no se
  ejecutó para no tocar la BD/servicios del entorno).
- `bash -n` de los 6 scripts → OK.
- YAML de Compose y Zigbee2MQTT parseado con Python → OK.
- `docker compose config --quiet` con un `.env` temporal en `/tmp` → OK (sin crear proyecto).
- `shellcheck` no está instalado; no se instaló nada y la comprobación se omitió.

# Fase 1: Robustez firmware ESP32 QR Reader

Archivo a modificar: `docs/esp32-qr-reader/scanner-relay-prod.ino` (640 líneas)

---

## TSK-01: Watchdog timer

**Trazabilidad**: RF-1.1, RF-1.2, RF-1.3
**Archivo**: `scanner-relay-prod.ino`

- [x] Añadir `#include "esp_task_wdt.h"` al principio del archivo (junto a los otros includes, línea ~44).
- [x] En `setup()`, antes del provisioning WiFi (línea ~479), fijar el timeout global del TWDT a 60s:
  ```cpp
  // API según core: core 3.x (IDF 5.x) usa config-struct; 2.x legado (60, true).
#if ESP_ARDUINO_VERSION_MAJOR >= 3
  esp_task_wdt_config_t wdt_cfg = {
      .timeout_ms     = 60000,   // RF-1.1: 60s
      .idle_core_mask = 0,
      .trigger_panic  = true,
  };
  esp_task_wdt_init(&wdt_cfg);
#else
  esp_task_wdt_init(60, true);   // RF-1.1: timeout 60s, panic on timeout (core 2.x)
#endif
  ```
  NOTA (diverge de TSK-01 original): `esp_task_wdt_add(NULL)` NO se hace en `setup()`.
  `loopTask` solo se suscribe en la 1ª iteración de `loop()`, de modo que el
  provisioning largo (WiFiManager, hasta 5 min) nunca queda vigilado con timeout
  corto. No usar `esp_task_wdt_delete(NULL)` en `setup()`: antes de la 1ª iteración
  de `loop()` loopTask aún no está suscrito y esa llamada genera un
  `task_wdt: delete_entry: task not found` benigno en cada arranque.
  NOTA (adaptación core 3.x): `esp_task_wdt_init()` cambió de firma en Arduino-ESP32
  core 3.x (IDF 5.x) a `esp_task_wdt_init(const esp_task_wdt_config_t*)`. La
  configuración de arriba con `#if ESP_ARDUINO_VERSION_MAJOR >= 3` mantiene el
  sketch compilable también en core 2.x.
- [x] En `loop()` (1ª iteración), suscribir `loopTask` y feedear al inicio:
  ```cpp
  esp_task_wdt_add(NULL);   // 1ª iteración únicamente
  esp_task_wdt_reset();     // primera línea de cada iteración
  ```
- [x] Feed de defensa en profundidad: `esp_task_wdt_reset()` + `yield()` antes y
  después de cada grupo HTTP bloqueante del `loop()` (QR-POST, heartbeat + F33,
  announce), ya que cada HTTP puede tardar varios segundos (TLS handshake,
  `getString()` de respuestas grandes) y el timeout global es 60s.

**Verificación**: Compilar y flashear. El ESP32 debe arrancar sin errores (sin
`task_wdt: delete_entry` en el log). Si se introduce un `while(true){}` de prueba,
el ESP32 debe reiniciarse solo a los 60s.

---

## TSK-02: Relé no bloqueante

**Trazabilidad**: RF-2.3
**Archivo**: `scanner-relay-prod.ino`

- [ ] Añadir variables globales (junto a las otras globales, ~línea 69):
  ```cpp
  unsigned long relayOffAt = 0;
  bool          relayPulsing = false;
  ```
- [ ] Modificar `relayPulse()` (líneas 140-146): eliminar `delay(OPEN_DURATION_MS)` y `relayOff()`. Dejar solo:
  ```cpp
  void relayPulse() {
    Serial.println("[RELAY] → ON (abriendo pestillo)");
    relayOn();
    relayOffAt = millis() + OPEN_DURATION_MS;
    relayPulsing = true;
  }
  ```
- [ ] En `loop()`, antes de `yield()` (última línea), añadir:
  ```cpp
  if (relayPulsing && millis() > relayOffAt) {
    relayOff();
    relayPulsing = false;
    Serial.println("[RELAY] → OFF (pestillo cerrado)");
  }
  ```

**Verificación**: Validar un QR. El relé debe activarse y desactivarse exactamente 3s después. El loop no debe bloquearse durante esos 3s (el heartbeat debe seguir funcionando).

---

## TSK-03: LED feedback no bloqueante

**Trazabilidad**: RF-2.4
**Archivo**: `scanner-relay-prod.ino`

- [ ] Añadir variable global:
  ```cpp
  unsigned long ledOffAt = 0;
  ```
- [ ] Modificar `wifiConnectedFeedback()` (líneas 96-105): eliminar `delay(LED_ON_MS)` y `digitalWrite(LED_PIN, LOW)`. Dejar:
  ```cpp
  void wifiConnectedFeedback() {
    Serial.println("[OK] ¡WiFi conectado! IP: " + WiFi.localIP().toString());
    pinMode(LED_PIN, OUTPUT);
    digitalWrite(LED_PIN, HIGH);
    relayClick();
    ledOffAt = millis() + LED_ON_MS - RELAY_CLICK_MS;
    Serial.printf("[OK] LED se apagara en %d ms\n", LED_ON_MS);
  }
  ```
- [ ] En `loop()`, junto al bloque del relé no bloqueante, añadir:
  ```cpp
  if (ledOffAt && millis() > ledOffAt) {
    digitalWrite(LED_PIN, LOW);
    ledOffAt = 0;
    Serial.printf("[OK] LED apagado\n");
  }
  ```

**Verificación**: Al conectar WiFi por primera vez, el LED debe encenderse ~4.5s y apagarse solo. El loop no debe bloquearse.

---

## TSK-04: QR pendiente sin WiFi — no bloqueante

**Trazabilidad**: RF-2.2
**Archivo**: `scanner-relay-prod.ino`

- [ ] En `loop()`, dentro del bloque `if (hasPending)` (líneas 461-518), modificar la rama `!ensureWiFi()` (líneas 462-465):
  ```cpp
  if (!ensureWiFi()) {
    static unsigned long lastWifiWarn = 0;
    if (millis() - lastWifiWarn > 5000) {
      Serial.println("[QR] Pendiente pero sin WiFi — esperando reconexion...");
      lastWifiWarn = millis();
    }
    hasPending = true;  // reencolar para siguiente iteración
    return;
  }
  ```

**Verificación**: Desconectar WiFi, escanear un QR. El ESP32 debe loguear el warning cada 5s sin bloquearse.

---

## TSK-05: Eliminar `delay(1)` del final del loop

**Trazabilidad**: RF-2.1
**Archivo**: `scanner-relay-prod.ino`

- [ ] Reemplazar `delay(1)` (línea 639) por `yield()`.

**Verificación**: Comportamiento idéntico, sin bloqueo de 1ms.

---

## TSK-06: String::reserve en construcción de JSON

**Trazabilidad**: RF-3.1, RF-3.2, RF-3.3, RF-3.4, RF-3.5
**Archivo**: `scanner-relay-prod.ino`

- [ ] En el POST QR validate (línea ~483): añadir `body.reserve(600);` antes de la concatenación.
  ```cpp
  String body;
  body.reserve(600);
  body = "{\"qr_text\":\"" + qrEscaped + "\",\"device_id\":\"" + id + "\"}";
  ```
- [ ] En `sendIdentify()` (línea ~251): añadir `body.reserve(200);`.
- [ ] En el heartbeat batch (línea ~534): añadir `hbBody.reserve(250);`.
- [ ] En command-result (línea ~588): añadir `resultBody.reserve(350);`.

**Verificación**: Compilar. Sin cambios funcionales. Para verificar la ausencia de fragmentación, monitorizar el heap en Serial durante varias horas de uso.

---

## TSK-07: WiFi watchdog — auto-reinicio tras 2 min sin conexión

**Trazabilidad**: RF-4.1, RF-4.2, RF-4.3, RF-4.4
**Archivo**: `scanner-relay-prod.ino`

- [ ] Añadir variable global:
  ```cpp
  unsigned long wifiDownSince = 0;
  ```
- [ ] En `loop()`, después del bloque de heartbeat y antes del bloque de identify, añadir:
  ```cpp
  if (WiFi.status() != WL_CONNECTED) {
    if (wifiDownSince == 0) {
      wifiDownSince = millis();
      Serial.println("[WIFI] Conexion perdida — contador 120s para reinicio");
    } else if (millis() - wifiDownSince > 120000) {
      Serial.println("[WIFI] 120s sin conexion — ESP.restart()");
      delay(500);
      ESP.restart();
    }
  } else {
    wifiDownSince = 0;
  }
  ```

**Verificación**: Desconectar el router WiFi. El ESP32 debe loguear "Conexion perdida" y, tras exactamente 120s, reiniciarse solo.

---

## TSK-08: Log de heap en heartbeat

**Trazabilidad**: RF-6.1, RF-6.2
**Archivo**: `scanner-relay-prod.ino`

- [ ] En el bloque de heartbeat (línea ~521), justo después de `lastBeat = now;`, añadir:
  ```cpp
  unsigned long heap = ESP.getFreeHeap();
  Serial.printf("[HB] Free heap: %lu bytes\n", heap);
  if (heap < 20480) {
    Serial.printf("[HB] ⚠️ ADVERTENCIA: heap bajo (%lu bytes)\n", heap);
  }
  ```

**Verificación**: El Serial debe mostrar `[HB] Free heap: XXXXX bytes` cada 30s. El heap no debe decrecer de forma continua (indicaría fuga de memoria).

---

## TSK-09: Compilación, flasheo y smoke test

**Trazabilidad**: RF-5
**Archivo**: `scanner-relay-prod.ino`

- [ ] Compilar el sketch con PlatformIO/Arduino IDE para placa `ESP32-S3-USB-OTG`.
- [ ] Verificar que compila sin errores ni warnings.
- [ ] Flashear al ESP32 físico.
- [ ] Smoke test: arrancar, conectar WiFi, escanear QR válido → relé se activa 3s, heartbeat 30s OK.
- [ ] Test watchdog: introducir `while(true){}` en loop, verificar reinicio a los 60s.
- [ ] Test WiFi guard: desconectar WiFi 2 min, verificar reinicio automático.

---

## Resumen de tareas

| TSK | Descripción | Líneas afectadas | Variables nuevas |
|-----|-------------|-----------------|------------------|
| 01 | Watchdog timer | +1 include, +2 setup, +1 loop | 0 |
| 02 | Relé no bloqueante | ~6 cambios en relayPulse + loop | `relayOffAt`, `relayPulsing` |
| 03 | LED no bloqueante | ~5 cambios en wifiConnectedFeedback + loop | `ledOffAt` |
| 04 | QR sin WiFi no bloqueante | ~5 cambios en loop | 0 |
| 05 | delay(1) → yield() | 1 cambio en loop | 0 |
| 06 | String::reserve JSON | 4 inserciones de `.reserve(N)` | 0 |
| 07 | WiFi watchdog 2 min | ~12 líneas en loop | `wifiDownSince` |
| 08 | Log heap heartbeat | ~5 líneas en heartbeat | 0 |
| 09 | Compilar, flashear, test | — | — |

---

# Fase 35: Detección de anomalías en el flujo de sensores

## TSK-35.01: Migración — tabla `anomalies`

**Trazabilidad**: RF-35.1.1, RF-35.3.1, RF-35.5.1
**Archivos**: `api/bin/migrate.php` (nueva migración)

- [ ] Crear migración SQL para la tabla `anomalies` según el schema definido en design §1.1.
- [ ] Ejecutar migración y verificar que la tabla se crea correctamente.

---

## TSK-35.02: Modelo `Anomaly`

**Trazabilidad**: RF-35.1.1, RF-35.5.1
**Archivo**: `api/src/Domain/Anomalies/Anomaly.php`

- [ ] Crear clase `Anomaly` con propiedades: `id`, `roomId`, `stayId`, `anomalyType`, `severity`, `status`, `contextData`, `detectedAt`, `acknowledgedAt`, `acknowledgedBy`, `dismissedAt`, `dismissedBy`.
- [ ] Métodos `acknowledge(string $actor)` y `dismiss(string $actor)` con guardas de estado.
- [ ] Método `toArray(): array` para serialización JSON.

---

## TSK-35.03: Interfaz `AnomalyDetector` + DTO `AnomalyResult`

**Trazabilidad**: RF-35.2.1
**Archivos**: `api/src/Domain/Anomalies/AnomalyDetector.php`, `api/src/Domain/Anomalies/AnomalyResult.php`

- [ ] Definir interfaz `AnomalyDetector` con método `detect(IotSession, PresenceEvent, ?Stay): ?AnomalyResult`.
- [ ] Definir DTO `AnomalyResult` con `type`, `severity`, `contextData`.

---

## TSK-35.04: Repositorio `AnomalyRepository`

**Trazabilidad**: RF-35.3.2, RF-35.4.2
**Archivos**: `api/src/Domain/Anomalies/AnomalyRepositoryInterface.php`, `api/src/Infrastructure/Persistence/AnomalyRepository.php`

- [ ] Interfaz: `save(Anomaly)`, `findOpenByRoomAndType(int roomId, string type): ?Anomaly`, `findByRoom(int roomId, ?string status): array`, `findAll(array filters): array`.
- [ ] Implementación PDO con `INSERT`, `SELECT` con filtros, `UPDATE` para acknowledge/dismiss.

---

## TSK-35.05: Detectores A1–A8

**Trazabilidad**: RF-35.A1.1–RF-35.A8.3
**Archivos**: `api/src/Domain/Anomalies/Detectors/A1_PresenceWithoutDoorOpen.php` a `A8_SensorFlapping.php`

- [ ] **A1**: `PresenceWithoutDoorOpen` — PRESENCE=PRESENT sin `PROXIMITY=OPEN` desde `first_entry_at`.
- [ ] **A2**: `PresenceWithoutStay` — PRESENCE=PRESENT sin stay OCCUPIED/EXITED.
- [ ] **A3**: `DoorOpenWithoutQr` — PROXIMITY=OPEN sin QR_VALIDATE en ventana 30s y sin stay OCCUPIED.
- [ ] **A4**: `PresenceWithoutDoorActivity` — presencia ininterrumpida > (duración + 2h) sin eventos PROXIMITY.
- [ ] **A5**: `ExitedWithoutDoorOpen` — EXITED sin `PROXIMITY=OPEN` de salida (<2h del exit).
- [ ] **A6**: `PresenceAfterExit` — PRESENCE=PRESENT tras stay EXITED.
- [ ] **A7**: `DoorOpenWithoutPresence` — door OPEN + absence >120s.
- [ ] **A8**: `SensorFlapping` — ≥5 transiciones mismo sensor en 30s.

---

## TSK-35.06: `AnomalyPipeline` — orquestador

**Trazabilidad**: RF-35.2.1
**Archivo**: `api/src/Domain/Anomalies/AnomalyPipeline.php`

- [ ] Registrar los 8 detectores en orden.
- [ ] `evaluate()` itera detectores, captura excepciones individuales (non-blocking), retorna `AnomalyResult[]`.

---

## TSK-35.07: `AnomalyService`

**Trazabilidad**: RF-35.2.1, RF-35.3.2, RF-35.3.3
**Archivo**: `api/src/Domain/Anomalies/AnomalyService.php`

- [ ] `detectAndPersist()`: ejecuta pipeline → deduplica (room+type+OPEN) → persiste nuevas.
- [ ] `acknowledge()`: valida status OPEN → transiciona a ACKNOWLEDGED.
- [ ] `autoResolve()`: para cada anomalía OPEN en una room, re-evalúa la condición; si ya no se cumple → DISMISSED.

---

## TSK-35.08: Integración en `IotSessionService`

**Trazabilidad**: RF-35.2.1
**Archivo**: `api/src/Domain/Presence/IotSessionService.php`

- [ ] Tras persistir `iot_session` actualizado (después de §4 de `processEvent`), inyectar `AnomalyService::detectAndPersist(session, trigger, activeStay)`.
- [ ] Asegurar que las excepciones del pipeline de anomalías no interrumpen el flujo normal.

---

## TSK-35.09: Integración A5 en `ExitActionService`

**Trazabilidad**: RF-35.A5.1
**Archivo**: `api/src/Domain/Presence/ExitActionService.php`

- [ ] Al final de `execute()`, evaluar A5: si `last_open_at` es null o >2h antes de `exit_detected_at`, crear anomalía A5 vía `AnomalyService`.

---

## TSK-35.10: Worker `anomaly-scanner.php`

**Trazabilidad**: RF-35.2.2
**Archivo**: `api/bin/anomaly-scanner.php`

- [ ] Script PHP standalone que itera rooms con `iot_session` activo.
- [ ] Evalúa A4 (presencia sin actividad puerta) y A7 (puerta abierta sin presencia).
- [ ] Ejecuta `autoResolve()` para cerrar anomalías cuya condición desapareció.
- [ ] Se ejecuta cada 15s desde `start-all.sh`.

---

## TSK-35.11: Controller `AnomalyController`

**Trazabilidad**: RF-35.4.2, RF-35.4.3
**Archivo**: `api/src/Http/Controllers/AnomalyController.php`

- [ ] `index()` — `GET /api/v1/anomalies` con filtros y paginación.
- [ ] `acknowledge()` — `POST /api/v1/anomalies/{id}/acknowledge`.

---

## TSK-35.12: Rutas en `index.php`

**Trazabilidad**: RF-35.4.2, RF-35.4.3
**Archivo**: `api/public/index.php`

- [ ] `GET /api/v1/anomalies` → `AnomalyController::index`
- [ ] `POST /api/v1/anomalies/{id}/acknowledge` → `AnomalyController::acknowledge`

---

## TSK-35.13: Extender `RoomLiveController`

**Trazabilidad**: RF-35.4.1
**Archivo**: `api/src/Http/Controllers/RoomLiveController.php`

- [ ] Añadir campo `anomalies` al response con anomalías `OPEN` de la room.

---

## TSK-35.14: Worker en `start-all.sh`

**Trazabilidad**: RF-35.2.2
**Archivo**: `start-all.sh`

- [ ] Añadir entrada para `anomaly-scanner.php` en bucle infinito con sleep 15s.

---

## TSK-35.15: Tests

**Trazabilidad**: RF-35.2.3
**Archivos**: `api/tests/Unit/AnomalyTest.php`, `api/bin/run-tests.sh` (BLOCK 25)

- [ ] Tests unitarios: cada detector con casos positivo y negativo.
- [ ] Tests HTTP: escenarios simulados que disparan anomalías y verifican respuesta en `/live` y `/anomalies`.
- [ ] Test de deduplicación: mismo evento no genera duplicados.
- [ ] Test de auto-dismiss: worker cierra anomalía cuando condición se resuelve.

---

## Resumen de tareas

| TSK | Descripción | Archivos nuevos | Archivos modificados |
|-----|-------------|-----------------|---------------------|
| 35.01 | Migración tabla anomalies | — | `migrate.php` |
| 35.02 | Modelo Anomaly | `Anomaly.php` | — |
| 35.03 | Interfaz + DTO | `AnomalyDetector.php`, `AnomalyResult.php` | — |
| 35.04 | Repositorio | `AnomalyRepositoryInterface.php`, `AnomalyRepository.php` | — |
| 35.05 | 8 detectores A1–A8 | 8 archivos en `Detectors/` | — |
| 35.06 | Pipeline | `AnomalyPipeline.php` | — |
| 35.07 | Servicio | `AnomalyService.php` | — |
| 35.08 | Inyección en IotSessionService | — | `IotSessionService.php` |
| 35.09 | Detección A5 en ExitAction | — | `ExitActionService.php` |
| 35.10 | Worker periódico | `anomaly-scanner.php` | — |
| 35.11 | Controller | `AnomalyController.php` | — |
| 35.12 | Rutas API | — | `index.php` |
| 35.13 | RoomLive extendido | — | `RoomLiveController.php` |
| 35.14 | Arranque worker | — | `start-all.sh` |
| 35.15 | Tests + runner | `AnomalyTest.php` | `run-tests.sh` (BLOCK 25) |

> **Nota**: Las tareas de UI/dashboard (RF-35.6) se documentarán en una fase posterior cuando se aborde la representación visual.

---

# Fase 36: Monitoreo de batería del sensor de puerta MC400D

---

## TSK-36.1: Migración — columna battery_pct

**Trazabilidad**: RF-36.1.1
**Archivo**: `api/migrations/0043_battery_pct.sql`

- [ ] Crear archivo `0043_battery_pct.sql`
- [ ] `ALTER TABLE devices ADD COLUMN IF NOT EXISTS battery_pct TINYINT UNSIGNED NULL;`
- [ ] Registrar en `api/bin/migrate.php`

**Verificación**: Ejecutar migración. `DESCRIBE devices` debe mostrar la columna `battery_pct`.

---

## TSK-36.2: Modelo Device — propiedad batteryPct

**Trazabilidad**: RF-36.1.1
**Archivo**: `api/src/Domain/Devices/Device.php`

- [ ] Añadir propiedad pública `?int $batteryPct = null`
- [ ] Añadir al constructor (parámetro opcional con default null)
- [ ] `toArray()` incluye `'battery_pct' => $this->batteryPct`

**Verificación**: Instanciar Device con y sin battery_pct. `toArray()` debe incluir el campo.

---

## TSK-36.3: DeviceRepository — hydratación + updateBattery

**Trazabilidad**: RF-36.1.1, RF-36.1.2
**Archivos**: `api/src/Domain/Devices/DeviceRepository.php`, `api/src/Domain/Devices/DeviceRepositoryInterface.php`

- [ ] `hydrate()`: leer `$row['battery_pct']` (puede ser null)
- [ ] Nuevo método `updateBattery(int $deviceId, ?int $pct): void`
- [ ] Añadir a la interfaz `DeviceRepositoryInterface`
- [ ] Todos los SELECT en el repositorio ya incluyen `battery_pct` (en los usados por `hydrate()`)

**Verificación**: `updateBattery(3, 87)` + `findById(3)` → el objeto tiene `batteryPct = 87`.

---

## TSK-36.4: TuyaSensorIngress — persistir batería en push webhook

**Trazabilidad**: RF-36.1.1, RF-36.1.2
**Archivo**: `api/src/Infrastructure/Gateways/Sensor/TuyaSensorIngress.php`

- [ ] En `normalize()`, tras identificar el device y antes de iterar DPs:
  - Buscar entre todos los DPs (incluyendo INFO_DPS) el valor de `battery_percentage`
  - Si se encuentra, llamar a `$this->deviceRepo->updateBattery($device->id, (int)$pct)`
- [ ] La iteración actual sobre DPs solo procesa los no-info para el evento canónico — la extracción de batería debe hacerse antes/paralela, no dentro del mismo loop que solo mira DPs accionables.
- [ ] Manejar caso edge: payload sin DPs (heartbeat puro). No hacer nada.

**Verificación**: Enviar un push simulado con `battery_percentage: 85` al webhook. Verificar en BD que `devices.battery_pct = 85`.

---

## TSK-36.5: Nuevo endpoint POST /dashboard-api/battery-refresh

**Trazabilidad**: RF-36.2.1, RF-36.2.2, RF-36.2.3
**Archivo**: `api/public/index.php`

- [ ] Añadir ruta `POST /dashboard-api/battery-refresh` (sin auth, LAN/MVP)
- [ ] Body: `{"device_id": N}`
- [ ] Buscar dispositivo en BD por ID
- [ ] Llamar a `tuyaPresenceApi('GET', "/v1.0/iot-03/devices/{external_id}/status")`
- [ ] Extraer DP `battery_percentage` de `$apiResult['data']['result']` (array de DPs)
- [ ] Persistir vía `UPDATE devices SET battery_pct = ? WHERE id = ?`
- [ ] Calcular `state` según umbrales (normal/low/critical/unknown)
- [ ] Devolver JSON con `ok, device_id, kind, battery_pct, state`

**Verificación**: `POST /dashboard-api/battery-refresh {"device_id": <id del MC400D>}` → respuesta 200 con battery_pct.

---

## TSK-36.6: Exponer batería en dashboard API endpoints

**Trazabilidad**: RF-36.3.1, RF-36.3.2, RF-36.3.3
**Archivos**: `api/public/index.php`, `api/src/Http/Controllers/RoomLiveController.php`

- [ ] `GET /dashboard-api/device-status`: añadir `d.battery_pct` al SELECT, incluir en respuesta
- [ ] `GET /dashboard-api/pack-detail`: ídem, añadir `battery_pct` al SELECT y respuesta
- [ ] `RoomLiveController::show()`: buscar dispositivo PROXIMITY de la room. Si existe, leer `battery_pct` y añadir campo `battery` a la respuesta con `{device_id, kind, label, pct, state}`. State se calcula con la función de umbrales.

**Verificación**: `GET /dashboard-api/device-status?room_id=1` debe mostrar `battery_pct`. `GET /api/v1/rooms/1/live` debe incluir campo `battery`.

---

## TSK-36.7: Panel UI — indicador de batería + botón refresh

**Trazabilidad**: RF-36.5.1, RF-36.5.2, RF-36.5.3
**Archivos**: `api/public/panel/index.html`, `api/public/dashboard.html`

### 7.1 CRM Panel

- [ ] En `openRoomDetail()`, para cada dispositivo `PROXIMITY`, añadir:
  ```html
  <div style="padding:4px 0;font-size:13px">
    🚪 Sensor Puerta: ext_id
    <span class="battery-indicator" id="batt-${d.id}">
      🔋 --% <button class="btn btn-o btn-xs" onclick="refreshBattery(${d.id})">🔄</button>
    </span>
  </div>
  ```
- [ ] Función global `refreshBattery(deviceId)`:
  - Muestra spinner en el botón
  - `fetch('/dashboard-api/battery-refresh', {method:'POST', body: JSON.stringify({device_id})})`
  - Actualiza el span con el porcentaje + color según umbral
- [ ] CSS: colores por estado (green/yellow/red/gray)

### 7.2 Dashboard

- [ ] En `renderDeviceList()` o equivalente, para PROXIMITY: mostrar `🔋 pct%`
- [ ] Color según umbral
- [ ] Botón refresh que llama al mismo endpoint

**Verificación**: Abrir panel, ver detalle de habitación con sensor puerta, pulsar refresh → aparece porcentaje.

---

## TSK-36.8: Tests

**Trazabilidad**: RF-36.1, RF-36.2, RF-36.3
**Archivos**: `api/tests/Unit/ChipBatteryTest.php`, `api/bin/run-tests.sh`

### 8.1 Unit test

- [ ] `ChipBatteryTest.php`: verifica lógica de umbrales (`batteryState()` retorna correcto)
- [ ] Verifica que `updateBattery` persiste correctamente
- [ ] Verifica que `hydrate` lee `battery_pct` de fila SQL

### 8.2 HTTP tests — BLOCK 26

- [ ] GET device-status incluye battery_pct
- [ ] POST battery-refresh con device_id válido → 200
- [ ] POST battery-refresh con device_id inválido → 400/404
- [ ] GET rooms/{id}/live incluye campo battery
- [ ] POST tuya/webhook con battery_percentage persiste el valor

**Verificación**: `bash bin/run-tests.sh` → BLOCK 26 pasa con 0 failures.

---

## Tabla resumen de tareas

| TSK | Descripción | Archivos nuevos | Archivos modificados |
|-----|-------------|-----------------|---------------------|
| 36.01 | Migración battery_pct | `0043_battery_pct.sql` | `migrate.php` |
| 36.02 | Modelo Device + batteryPct | — | `Device.php` |
| 36.03 | Repositorio updateBattery + hydrate | — | `DeviceRepository.php`, `DeviceRepositoryInterface.php` |
| 36.04 | TuyaSensorIngress persistir batería | — | `TuyaSensorIngress.php` |
| 36.05 | Endpoint battery-refresh | — | `index.php` |
| 36.06 | Exponer batería en API endpoints | — | `index.php`, `RoomLiveController.php` |
| 36.07 | Panel UI indicador + botón | — | `panel/index.html`, `dashboard.html` |
| 36.08 | Tests unit + HTTP | `ChipBatteryTest.php` | `run-tests.sh` |

---

# Fase 37: Vista de anomalías con filtro de estado

---

## TSK-37.1: `findResolvableForRoom()` — repositorio

**Trazabilidad**: RF-37.3.1
**Archivos**: `AnomalyRepositoryInterface.php`, `AnomalyRepository.php`

- [x] Añadir método `findResolvableForRoom(int $roomId): array` a la interfaz.
- [x] Implementar con SQL: `WHERE room_id = :rid AND status IN ('OPEN','ACKNOWLEDGED')`.
- [x] Reutiliza `hydrate()` existente para mapear filas a objetos `Anomaly`.

**Verificación**: Sintaxis PHP pasa. El método devuelve anomalías OPEN y ACKNOWLEDGED de una room.

---

## TSK-37.2: `autoResolveForRoom()` — usar `findResolvableForRoom`

**Trazabilidad**: RF-37.3.1, RF-37.3.2
**Archivo**: `AnomalyService.php`

- [x] Cambiar `$this->repo->findOpenForRoom($roomId)` → `$this->repo->findResolvableForRoom($roomId)`.
- [x] El resto del método no cambia: itera, evalúa `isConditionResolved()`, auto-dismiss.

**Verificación**: Las anomalías ACKNOWLEDGED ahora son evaluadas y auto-descartadas cuando la condición desaparece.

---

## TSK-37.3: Controller — soporte `status=ALL`

**Trazabilidad**: RF-37.4.1, RF-37.4.2
**Archivo**: `AnomalyController.php`

- [x] Modificar `index()`: si `status` es vacío o `'ALL'`, no añadir filtro de estado.
- [x] Si `status` no se envía, default sigue siendo `'OPEN'` (retrocompatibilidad).

**Verificación**: `GET /api/v1/anomalies?status=ALL` devuelve anomalías de todos los estados. `GET /api/v1/anomalies` (sin param) devuelve solo OPEN.

---

## TSK-37.4: Frontend — dropdown de estado

**Trazabilidad**: RF-37.1.1, RF-37.1.2, RF-37.1.3
**Archivo**: `api/public/panel/index.html`

- [x] Añadir 4º `<select>` en `filterRow` con opciones: OPEN, ACKNOWLEDGED, DISMISSED, ALL.
- [x] Actualizar los `onchange` de los otros 3 dropdowns para preservar `status` al cambiar filtros.
- [x] `loadAnomalies()`: usar `this.anomalyFilters.status` (default `'OPEN'`), omitir param si `ALL`.

**Verificación**: El dropdown aparece en la barra de filtros. Cambiar estado recarga la lista correctamente.

---

## TSK-37.5: Frontend — renderizado condicional por estado

**Trazabilidad**: RF-37.2.1, RF-37.2.2, RF-37.2.3, RF-37.2.4
**Archivo**: `api/public/panel/index.html`

- [x] Añadir columna "Estado" con badge de color (`status-open` rojo, `status-acked` naranja, `status-dismissed` verde).
- [x] Columna acción: botón "✓ Reconocer" solo si `status==='OPEN'`. Si no, mostrar "por X · fecha".
- [x] Encabezado dinámico: "Anomalías — Pendientes" / "Reconocidas" / "Histórico" / "Todas".
- [x] Mensaje vacío contextual: "Sin anomalías pendientes", etc.
- [x] CSS: clases `.status-open`, `.status-acked`, `.status-dismissed`.

**Verificación**: La tabla muestra badges de estado. El botón Reconocer solo aparece en OPEN.

---

## TSK-37.6: Tests

**Trazabilidad**: RF-37.3, RF-37.4
**Archivos**: `api/bin/run-tests.sh` (BLOCK 27)

- [ ] Añadir BLOCK 27 al runner con tests HTTP:
  - GET anomalías sin status → solo OPEN (retrocompatibilidad)
  - GET anomalías con status=ACKNOWLEDGED → solo reconocidas
  - GET anomalías con status=DISMISSED → solo descartadas
  - GET anomalías con status=ALL → todas
  - Verificar que auto-resolve procesa ACKNOWLEDGED

**Verificación**: `bash bin/run-tests.sh` → BLOCK 27 pasa con 0 failures.

---

## Tabla resumen de tareas

| TSK | Descripción | Archivos modificados |
|-----|-------------|---------------------|
| 37.01 | `findResolvableForRoom()` | `AnomalyRepositoryInterface.php`, `AnomalyRepository.php` |
| 37.02 | `autoResolveForRoom()` usa nuevo método | `AnomalyService.php` |
| 37.03 | Controller soporta status=ALL | `AnomalyController.php` |
| 37.04 | Dropdown de estado | `panel/index.html` |
| 37.05 | Renderizado condicional + badges + CSS | `panel/index.html` |
| 37.06 | Tests HTTP BLOCK 27 | `run-tests.sh` |


---
# Fase 38: Workers — Trabajadores del hotel con QR maestro

## F37a: Migración + modelos + repositorios

### TSK-W01: Migración de base de datos

**Trazabilidad**: RF-W1, RF-W2, RF-W5
**Archivos**: `api/migrations/0044_workers.sql`

- [ ] Crear archivo de migración `0044_workers.sql`
- [ ] Incluir `CREATE TABLE worker_roles` con campos id, name, description, created_at, updated_at
- [ ] Incluir `CREATE TABLE worker_role_room_types` con FK a worker_roles y room_types, UNIQUE (role_id, room_type_id)
- [ ] Incluir `CREATE TABLE workers` con FK a worker_roles, qr_token_hash, qr_jti UNIQUE, active, notes
- [ ] Incluir `CREATE TABLE worker_sessions` con FK a workers y rooms, entered_at, exited_at NULLABLE, exit_kind, correlation_id
- [ ] Incluir `ALTER TABLE access_events ADD COLUMN worker_session_id INT NULL AFTER stay_id`
- [ ] Insertar roles por defecto: "Limpieza", "Mantenimiento", "Recepción" con acceso a todos los room_types existentes

**Verificación**: Ejecutar migración → tablas creadas, seed insertado.

---

### TSK-W02: Entidades de dominio

**Trazabilidad**: RF-W1, RF-W2, RF-W5
**Archivos**: `api/src/Domain/Workers/Worker.php`, `WorkerRole.php`, `WorkerSession.php`

- [ ] Crear `Worker.php`: id, name, roleId, qrTokenHash, qrJti, active, notes, createdAt, updatedAt. Métodos: `deactivate()`, `revokeQr(string $newJti, string $newHash)`, `isActive(): bool`
- [ ] Crear `WorkerRole.php`: id, name, description, roomTypeIds, createdAt, updatedAt
- [ ] Crear `WorkerSession.php`: id, workerId, roomId, enteredAt, exitedAt, exitKind, correlationId, createdAt, updatedAt. Métodos: `close(string $exitKind, \DateTimeImmutable $exitedAt)`, `isActive(): bool`

**Verificación**: Sintaxis PHP válida, tipado estricto.

---

### TSK-W03: Interfaces de repositorios

**Trazabilidad**: RF-W1, RF-W2, RF-W5
**Archivos**: `api/src/Domain/Workers/WorkerRepositoryInterface.php`, `WorkerRoleRepositoryInterface.php`, `WorkerSessionRepositoryInterface.php`

- [ ] `WorkerRepositoryInterface`: findById, findByJti, findAll, insert, update, softDelete
- [ ] `WorkerRoleRepositoryInterface`: findById, findAll, insert, update, delete, assignRoomTypes, getRoomTypesForRole
- [ ] `WorkerSessionRepositoryInterface`: findById, findActiveForRoom, findActiveForWorker, findForWorker (con filtros), findForRoom, insert, close, countActiveForRoom

**Verificación**: Interfaces definidas con PHPDoc completo.

---

### TSK-W04: Implementaciones de repositorios (PDO)

**Trazabilidad**: RF-W1, RF-W2, RF-W5
**Archivos**: `api/src/Domain/Workers/WorkerRepository.php`, `WorkerRoleRepository.php`, `WorkerSessionRepository.php`

- [ ] `WorkerRepository` extiende `BaseRepository`: hydrate, insert, update, findByJti (busca por qr_jti + hash), softDelete
- [ ] `WorkerRoleRepository`: hydrate con roomTypeIds desde join/pivot, insert + asignar room_types, update con sync de room_types
- [ ] `WorkerSessionRepository`: findActiveForRoom (exited_at IS NULL), findActiveForWorker, close (UPDATE exited_at + exit_kind), insert, queries con filtros de fecha y room

**Verificación**: Test unitario con SQLite in-memory o mock.

---

## F37b: WorkerRole CRUD API

### TSK-W05: WorkerRoleService

**Trazabilidad**: RF-W2
**Archivos**: `api/src/Domain/Workers/WorkerRoleService.php`

- [ ] `create(data)`: validar nombre único, crear rol, asignar room_types vía pivote
- [ ] `update(id, data)`: actualizar nombre/descripción, sync room_types (borrar y reinsertar)
- [ ] `delete(id)`: verificar que no hay workers con este rol (409 si los hay)
- [ ] `list()`: devolver roles con room_types anidados y contador de workers

**Verificación**: Tests unitarios con repos mock.

---

### TSK-W06: WorkerRoleController + rutas

**Trazabilidad**: RF-W2
**Archivos**: `api/src/Http/Controllers/WorkerRoleController.php`, `api/public/index.php`

- [ ] Crear `WorkerRoleController` con métodos: list, create, show, update, delete
- [ ] Validación de entrada (name requerido, room_type_ids array de ints)
- [ ] Registrar rutas en index.php: GET/POST `/api/v1/worker-roles`, GET/PATCH/DELETE `/api/v1/worker-roles/{id}`
- [ ] Scope: ADMIN o PANEL

**Verificación**: HTTP test → crear rol, listar, editar, borrar, comprobar 409 al borrar con workers.

---

## F37c: Worker CRUD API + QR token

### TSK-W07: WorkerService

**Trazabilidad**: RF-W1, RF-W4
**Archivos**: `api/src/Domain/Workers/WorkerService.php`

- [ ] `create(data)`: validar rol existe, generar JTI (uuid), firmar token (`QrTokenizer::sign()` con sub=worker), guardar worker + hash
- [ ] `update(id, data)`: actualizar nombre, rol, notes
- [ ] `deactivate(id)`: soft delete (active=false, qr_token_hash='')
- [ ] `regenerateQr(id)`: generar nuevo JTI y hash, revocar anterior, devolver token
- [ ] `canAccessRoomType(roleId, roomTypeId)`: verificar pivote
- [ ] `getCurrentRoom(workerId)`: worker_session activa → room info
- [ ] `getSessions(workerId, filters)`: sesiones paginadas con filtros fecha/room
- [ ] `getWorkersInside()`: todos los workers con sesión activa + room info
- [ ] `getStats(workerId)`: contador hoy, tiempo medio por room_type

**Verificación**: Tests unitarios con repos mock.

---

### TSK-W08: WorkerController + rutas

**Trazabilidad**: RF-W1, RF-W4, RF-W7, RF-W8
**Archivos**: `api/src/Http/Controllers/WorkerController.php`, `api/public/index.php`

- [ ] Crear `WorkerController`: list, create, show, update, deactivate, regenerateQr, sessions, inside
- [ ] Validación de entrada (name requerido, role_id int)
- [ ] Registrar rutas en index.php (8 endpoints)
- [ ] `POST /workers` devuelve qr_token en respuesta (solo aquí)
- [ ] `GET /workers/{id}/sessions` con query params: from, to, room_id, limit
- [ ] `GET /workers/inside` devuelve workers activos

**Verificación**: HTTP test → crear worker (verificar token en respuesta), listar, editar, ver detalle, ver sesiones (vacío inicialmente).

---

### TSK-W09: QrTokenizer — soporte sub discriminator

**Trazabilidad**: RF-W4
**Archivos**: `api/src/Domain/Qr/QrTokenizer.php`

- [ ] Añadir soporte para claim `sub` en `sign()`: aceptar 'guest' o 'worker'
- [ ] En `verify()`, validar HMAC + expiración, devolver claims incluyendo `sub` y `wid`
- [ ] Sin cambios en el comportamiento guest (retrocompatibilidad)

**Verificación**: Test unitario → firmar token worker, verificar, comprobar claims.

---

## F37d: QR worker validate + sesiones

### TSK-W10: WorkerQrService

**Trazabilidad**: RF-W3, RF-W5
**Archivos**: `api/src/Domain/Workers/WorkerQrService.php`

- [ ] `validate(token, roomId, deviceId, provider)`: 
  1. Verificar token → obtener claims
  2. Comprobar sub=worker, wid, jti
  3. Buscar worker por jti, verificar active
  4. Resolver device → room (misma lógica que guest QR)
  5. Verificar worker_role_room_types → room_type de la habitación
  6. Verificar que no tenga ya sesión activa en esta habitación (409 already_inside)
  7. Llamar a LockGateway → open
  8. Crear worker_session (entered_at=now)
  9. Escribir access_event (QR_VALIDATE OK, con worker_session_id)

**Verificación**: Tests unitarios con LockGateway mock.

---

### TSK-W11: WorkerQrController + ruta

**Trazabilidad**: RF-W3
**Archivos**: `api/src/Http/Controllers/WorkerQrController.php`, `api/public/index.php`

- [ ] Crear `WorkerQrController::validate()` con el endpoint `POST /api/v1/workers/qr/validate`
- [ ] Scope: RPI o SCANNER (misma auth que guest QR validate)
- [ ] Devolver: ok, worker info, worker_session_id, action=open

**Verificación**: HTTP test → validar QR worker, verificar worker_session creada, verificar access_event.

---

### TSK-W12: AccessEvent — nuevo kind WORKER_EXIT

**Trazabilidad**: RF-W6
**Archivos**: `api/src/Domain/Locks/AccessEvent.php`

- [ ] Añadir constante `KIND_WORKER_EXIT = 'WORKER_EXIT'`
- [ ] Añadir propiedad `workerSessionId` (nullable, ya que el campo existe en la tabla)

**Verificación**: Sintaxis válida.

---

## F37e: Regla de salida con workers

### TSK-W13: ExitActionService — cerrar worker sessions

**Trazabilidad**: RF-W6.1
**Archivos**: `api/src/Domain/Presence/ExitActionService.php`

- [ ] Añadir dependencia opcional `WorkerSessionRepositoryInterface` al constructor
- [ ] En `execute()`, antes de procesar el stay: buscar worker_sessions activas para la room, cerrarlas con `EXIT_RULE`, escribir access_events WORKER_EXIT
- [ ] Si no hay stay activo pero sí worker sessions: ejecutar lock + switch off + cooldown (misma coreografía sin stay)

**Verificación**: Test unitario → simular exit rule con workers dentro, verificar sesiones cerradas.

---

### TSK-W14: IotSessionService — worker exit por door event

**Trazabilidad**: RF-W6.2
**Archivos**: `api/src/Domain/Presence/IotSessionService.php`

- [ ] Añadir dependencia opcional `WorkerSessionRepositoryInterface` al constructor
- [ ] En el case `PROXIMITY CLOSED`, después de actualizar doorState y persistir:
  - Si presence_state = PRESENT: buscar worker_sessions activas, cerrar la más reciente con `DOOR_EVENT`, escribir access_event WORKER_EXIT
- [ ] En el bloque de exit rule (paso 6), antes de handleAutoExit/ExitActionService:
  - Cerrar TODAS las worker_sessions activas con `EXIT_RULE`
  - Escribir access_events WORKER_EXIT por cada una

**Verificación**: Tests unitarios con IotSession mock → simular door close con presencia, verificar sesión worker cerrada. Simular exit rule con workers + guest, verificar todas las sesiones cerradas + stay procesado.

---

## F37f: Panel CRM

### TSK-W15: Panel — Workers listado + formulario

**Trazabilidad**: RF-W8.1, RF-W8.2
**Archivos**: `api/public/panel/index.html`

- [ ] Sección "Trabajadores" en sidebar/nav
- [ ] Vista listado: tabla con nombre, rol, activo/inactivo, ubicación, último acceso, acciones
- [ ] Formulario crear: nombre, rol (dropdown), notas. Al submit → POST /api/v1/workers → mostrar QR token en modal con botón copiar
- [ ] Formulario editar: precargar datos, PATCH
- [ ] Botón desactivar: confirm dialog → DELETE
- [ ] Botón regenerar QR: confirm dialog → POST /workers/{id}/qr → mostrar nuevo token

**Verificación**: Crear worker desde panel, ver token, cerrar modal (token no se vuelve a mostrar).

---

### TSK-W16: Panel — Worker detalle + métricas

**Trazabilidad**: RF-W8.4
**Archivos**: `api/public/panel/index.html`

- [ ] Vista detalle con tabs: Historial | Métricas | Alertas
- [ ] Tab Historial: tabla con room, entered_at, exited_at, duración, exit_kind, paginada
- [ ] Tab Métricas: habitaciones visitadas hoy, tiempo total hoy, tiempo medio por tipo de habitación, ubicación actual
- [ ] Estilo consistente con el resto del panel

**Verificación**: Navegar a detalle de worker, ver sesiones (requiere datos de test previos).

---

### TSK-W17: Panel — Roles CRUD

**Trazabilidad**: RF-W8.3
**Archivos**: `api/public/panel/index.html`

- [ ] Sección "Roles" en sidebar
- [ ] Vista listado: tabla con nombre, descripción, room_types, N workers, acciones
- [ ] Formulario crear/editar: nombre, descripción, checkboxes de room_types disponibles
- [ ] Confirmación al eliminar (solo si workers_count = 0)

**Verificación**: Crear rol, asignar room_types, editar, verificar en listado.

---

### TSK-W18: Panel — Room detail extensión

**Trazabilidad**: RF-W8.5
**Archivos**: `api/public/panel/index.html`, `api/public/dashboard.html`

- [ ] En room detail, nueva pestaña/sección "Servicio":
  - Trabajadores que han entrado hoy (lista con entrada/salida/duración)
  - Tiempo acumulado de servicio hoy
  - Último servicio (fecha + quién)
- [ ] En dashboard, mini-sección "Workers activos ahora" con lista de worker → room

**Verificación**: Abrir room con workers activos, ver sección.

---

### TSK-W19: Panel — Alertas

**Trazabilidad**: RF-W9
**Archivos**: `api/public/panel/index.html`

- [ ] Badge en navbar con contador de alertas activas
- [ ] Dropdown al hacer clic: lista de alertas con tipo, worker, room, timestamp
- [ ] Alerta "Tiempo excesivo": worker X lleva > 120 min en Hab Y
- [ ] Alerta "Hora extraña": worker X entró a Hab Y a las 03:15
- [ ] Las alertas se calculan en frontend desde `GET /workers/inside` + `GET /workers/{id}/sessions`
- [ ] Umbral de tiempo excesivo y rango horario extraño configurable desde panel (guardar en system_settings o worker config)

**Verificación**: Simular worker con sesión larga (>120min) → alerta visible.

---

## F37g: Tests

### TSK-W20: Tests unitarios

**Trazabilidad**: RF-W1–RF-W9
**Archivos**: `api/tests/Unit/WorkerTest.php`, `api/tests/Unit/WorkerSessionTest.php`

- [ ] `WorkerTest.php`: crear worker, QR token firmado, revocar, regenerar, validar acceso por rol
- [ ] `WorkerSessionTest.php`: crear sesión, cerrar, findActiveForRoom, exit rule cierra sesiones
- [ ] Patrón `pass()`/`fail()` sin PHPUnit (como tests existentes)

**Verificación**: `php tests/Unit/WorkerTest.php` → 0 failures.

---

### TSK-W21: Tests HTTP — BLOCK 29

**Trazabilidad**: RF-W1–RF-W9
**Archivos**: `api/bin/run-tests.sh`

- [ ] Reemplazar placeholder `# (PLACEHOLDER) BLOCK 29 — F37 Workers` con tests HTTP:
  - Crear worker con QR token (POST /workers → 201, verificar token)
  - Listar workers (GET /workers → 200)
  - Ver worker (GET /workers/{id} → 200)
  - Editar worker (PATCH /workers/{id} → 200)
  - Regenerar QR (POST /workers/{id}/qr → 200, verificar nuevo token)
  - CRUD roles (POST, GET, PATCH, DELETE)
  - Validar QR worker (POST /workers/qr/validate → 200, verificar worker_session)
  - Validar QR worker revocado (→ 403)
  - Validar QR worker en room_type no permitido (→ 403)
  - Validar QR worker ya dentro de la misma room (→ 409)
  - GET /rooms/{id}/occupants → ver workers activos
  - GET /workers/inside → ver workers dentro
  - GET /workers/{id}/sessions → ver sesiones
  - Desactivar worker (DELETE /workers/{id} → 200)
  - Validar QR worker desactivado (→ 403)

**Verificación**: `bash bin/run-tests.sh` → BLOCK 29 pasa con 0 failures.

---

## Tabla resumen de tareas F37

| TSK | Descripción | Archivos |
|-----|-------------|----------|
| W01 | Migración SQL | `0044_workers.sql` |
| W02 | Entidades Worker/WorkerRole/WorkerSession | `Domain/Workers/*.php` |
| W03 | Interfaces repositorios | `Worker*RepositoryInterface.php` |
| W04 | Implementaciones repos PDO | `Worker*Repository.php` |
| W05 | WorkerRoleService | `WorkerRoleService.php` |
| W06 | WorkerRoleController + rutas | `WorkerRoleController.php`, `index.php` |
| W07 | WorkerService | `WorkerService.php` |
| W08 | WorkerController + rutas | `WorkerController.php`, `index.php` |
| W09 | QrTokenizer sub discriminator | `QrTokenizer.php` |
| W10 | WorkerQrService | `WorkerQrService.php` |
| W11 | WorkerQrController + ruta | `WorkerQrController.php`, `index.php` |
| W12 | AccessEvent KIND_WORKER_EXIT | `AccessEvent.php` |
| W13 | ExitActionService cierra worker sessions | `ExitActionService.php` |
| W14 | IotSessionService worker exit (door + exit rule) | `IotSessionService.php` |
| W15 | Panel workers listado + formulario | `panel/index.html` |
| W16 | Panel worker detalle + métricas | `panel/index.html` |
| W17 | Panel roles CRUD | `panel/index.html` |
| W18 | Panel room detail extensión + dashboard | `panel/index.html`, `dashboard.html` |
| W19 | Panel alertas workers | `panel/index.html` |
| W20 | Tests unitarios | `tests/Unit/Worker*Test.php` |
| W21 | Tests HTTP BLOCK 27 | `run-tests.sh` |

---

# Fase 39: Identificación de fábrica integrada en ESP32 productivo

La Fase 38 de Workers conserva su numeración. F39 no crea ni modifica un
firmware/sketch aislado: toda la lógica de placa se integra en
`docs/esp32-qr-reader/scanner-relay-prod.ino` y debe preservar su operación.

## TSK-39.01: Migración del registro de fábrica

**Trazabilidad**: RF-39.3.5, RF-39.4.5, RF-39.6.1, RF-39.6.2
**Archivos**: `api/migrations/0046_factory_devices.sql`, `api/bin/migrate.php`

- [ ] Crear la tabla `factory_devices` con `chip_id` único y no nulo.
- [ ] Añadir `status` restringido a `PENDING` o `CLAIMED`.
- [ ] Añadir `first_announced_at`, `last_announced_at`, `claimed_at`, `claimed_by`, `device_id`, `created_at` y `updated_at`.
- [ ] Registrar la migración siguiendo el mecanismo existente, sin modificar tablas de Workers.

**Verificación**: Ejecutar la migración y comprobar la restricción única y la persistencia de todos los campos del claim.

## TSK-39.02: Identificador eFuse y scheduler integrado

**Trazabilidad**: RF-39.1.1, RF-39.1.2, RF-39.1.3, RF-39.5.1–RF-39.5.4
**Archivo**: `docs/esp32-qr-reader/scanner-relay-prod.ino`

- [ ] Obtener `chip_id` mediante `ESP.getEfuseMac()` y serializarlo lowercase, sin separadores y de forma determinista.
- [ ] Añadir estado efímero en RAM para habilitación, intento en curso y próximo intento; inicializarlo en cada boot sin leer/escribir una bandera de claim en NVS.
- [ ] Integrar el scheduler en el `loop()` productivo, sin retornos o esperas que priven de servicio a QR, USB, relé, GPIO4, watchdog, heartbeats o command queue.
- [ ] No añadir credenciales ni identificadores alternativos como identidad del equipo.

**Verificación**: Revisar `setup()`/`loop()` y probar dos reinicios: `chip_id` coincide, todas las funciones productivas siguen inicializadas y no existe `factory_claimed` persistido en NVS.

## TSK-39.03: Anuncio automático no bloqueante tras WiFi

**Trazabilidad**: RF-39.2.1–RF-39.2.3
**Archivo**: `docs/esp32-qr-reader/scanner-relay-prod.ino`

- [ ] Reutilizar el flujo NVS + WiFiManager existente; no crear AP ni modo WiFi específico de fábrica.
- [ ] Tras detectar WiFi conectado, programar el anuncio automáticamente, sin depender de GPIO4, QR, habitación o pack.
- [ ] Con `PENDING`, reintentar con intervalo acotado; con fallo de red/timeout, registrar y reprogramar sin bloquear.
- [ ] Con `CLAIMED`, detener anuncios únicamente hasta el siguiente reinicio; no persistir ese resultado en NVS.

**Verificación**: Conectar WiFi y comprobar anuncio automático. Durante PENDING, escanear QR, accionar identify y procesar heartbeat/command queue sin retrasos atribuibles a F39; reiniciar o borrar NVS y comprobar que se anuncia otra vez.

## TSK-39.04: Endpoint de anuncio idempotente

**Trazabilidad**: RF-39.3.1–RF-39.3.4, RF-39.6.3
**Archivos**: `api/src/Domain/FactoryDevices/*`, `api/src/Http/Controllers/FactoryDeviceController.php`, `api/public/index.php`

- [ ] Implementar `POST /api/v1/factory-devices/announce` validando `chip_id` hexadecimal.
- [ ] Crear `PENDING` en el primer anuncio.
- [ ] Hacer upsert transaccional por `chip_id` y actualizar únicamente `last_announced_at` en anuncios posteriores.
- [ ] Conservar estado y campos del claim cuando el registro ya esté `CLAIMED`.

**Verificación**: Enviar dos anuncios con el mismo `chip_id` y comprobar que existe un solo registro, con `created=true` solo en el primero.

## TSK-39.05: Listado y claim manual desde panel

**Trazabilidad**: RF-39.4.1–RF-39.4.6, RF-39.6.4
**Archivos**: `api/src/Http/Controllers/FactoryDeviceController.php`, `api/public/index.php`, `api/public/panel/index.html`

- [ ] Implementar `GET /api/v1/factory-devices?status=...` para el panel.
- [ ] Implementar `POST /api/v1/factory-devices/{id}/claim` con autorización de administración.
- [ ] Cambiar `PENDING` a `CLAIMED` atómicamente y registrar actor y fecha.
- [ ] Hacer idempotente la repetición del claim sin cambiar `claimed_by` ni `claimed_at`.
- [ ] Añadir al panel la cola de pendientes, el `chip_id` y una acción explícita de claim.
- [ ] En el claim, crear o vincular un `devices.kind=RPI` con `external_id=chip_id`, `pack_id=null` y `room_id=null`; no asignar habitación, pack ni montaje.

**Verificación**: Reclamar desde el panel, recargar la página y comprobar `CLAIMED` persistente; repetir la acción y comprobar que no cambia la auditoría.

## TSK-39.06: Auditoría, autoridad backend y no regresión

**Trazabilidad**: RF-39.4.1–RF-39.4.6, RF-39.5.1–RF-39.5.4, RF-39.6.1–RF-39.6.4
**Archivos**: `api/src/Domain/FactoryDevices/*`, `api/src/Http/Controllers/FactoryDeviceController.php`, `docs/esp32-qr-reader/scanner-relay-prod.ino`

- [ ] Registrar el claim con `chip_id`, estado anterior, estado nuevo, actor y timestamp.
- [ ] Garantizar que el backend conserva `CLAIMED` tras anuncios posteriores, reflasheos y NVS wipes; el firmware nunca lo usa como estado persistente autoritativo.
- [ ] Mantener el anuncio sin efectos sobre Workers, QR guest, QR worker, relé, GPIO4, habitaciones o estancias.
- [ ] Documentar errores de autenticación, validación, recurso inexistente y conflictos sin filtrar datos sensibles.

**Verificación**: Revisión de dependencias, rutas y loop para confirmar que F39 no cambia contratos de F38 ni bloquea el flujo productivo.

## TSK-39.07: Tests de F39

**Trazabilidad**: RF-39.1–RF-39.6
**Archivos**: `api/tests/Unit/FactoryDeviceTest.php`, `api/bin/run-tests.sh`

- [ ] Añadir tests unitarios para formato estable de `chip_id`, transición de estados, idempotencia, preservación de claim y creación/vínculo de RPI sin pack/habitación.
- [ ] Añadir tests de contrato del sketch productivo: usa eFuse, no referencia `factory-identification.ino` ni persiste `factory_claimed`, y conserva los puntos de integración QR/USB/relé/GPIO4/watchdog/heartbeat/command queue.
- [ ] Añadir tests HTTP para anuncio inicial PENDING, anuncio repetido, listado PENDING, claim manual, claim repetido, anuncio posterior CLAIMED y preservación del RPI sin pack/habitación.
- [ ] Reemplazar el placeholder `# (PLACEHOLDER) BLOCK 30 — F39` con esos escenarios. Los tests stateful deben obtener claves desde `seeds/dev_api_keys.txt`, usar un `chip_id` único por ejecución y hacer SKIP explícito si falta el estado requerido.

**Verificación**: Ejecutar `cd /root/cerraduras/api && bash bin/run-tests.sh` después de implementar esta tarea; debe finalizar con 0 failures.

## Resumen de tareas F39

| TSK | Descripción | Archivos principales |
|-----|-------------|----------------------|
| 39.01 | Migración y modelo persistente | `migrations/*factory_devices*`, `Domain/FactoryDevices/*` |
| 39.02 | Identidad eFuse y scheduler integrado | `docs/esp32-qr-reader/scanner-relay-prod.ino` |
| 39.03 | Anuncio automático no bloqueante tras WiFi | `scanner-relay-prod.ino` |
| 39.04 | Anuncio idempotente | `FactoryDeviceController.php`, `index.php` |
| 39.05 | Listado y claim manual | `FactoryDeviceController.php`, `panel/index.html` |
| 39.06 | Auditoría y límites | `Domain/FactoryDevices/*`, controller |
| 39.07 | Tests unitarios e HTTP | `FactoryDeviceTest.php`, `run-tests.sh` |

---

# Fase 40: Credenciales individuales ESP32

## TSK-40.08: Provisioning fresco sin destruir credenciales

- [x] Borrar individualmente `ssid`, `pass`, `last_ssid` y `build_marker` en `cerraduras`, sin `prefs.clear()` ni acceso destructivo a `device-cred`.
- [x] Documentar compilación/upload real para activar el marcador automático basado en digest/fecha/hora.
- **Verificación**: test de contrato del sketch y revisión de NVS.

## TSK-40.09: Unicidad y claim sin huérfanos

- [x] Garantizar un RPI por eFuse y un cliente por dispositivo; cualquier conflicto revierte la transacción.
- [x] Confirmar claim repetido desde RPI/auditoría sin filas ni clientes adicionales.
- **Verificación**: tests unitarios/HTTP de unicidad, binding, rollback y `CLAIMED` posterior.

## TSK-40.10: Cleanup y regresión BLOCK 31

- [x] Limpiar automáticamente la fila factory aleatoria y los recursos RPI/cliente creados por el bloque, sin imprimir valores sensibles.
- [x] Añadir regresiones de cleanup y ejecutar la suite completa, separando baseline de regresiones.
- [x] Limpiar solo IDs vivos 8/9 y sus recursos test-owned enlazados, preservando auditoría.
- **Verificación**: PHP lint, `bash -n`, `git diff --check` y `cd api && bash bin/run-tests.sh`.

## TSK-40.01: Migración y binding

- [ ] Añadir hash de enrollment a `factory_devices`.
- [ ] Añadir `api_clients.device_id` único nullable y conservar legacy.
- [ ] Hacer transaccional la creación/reutilización del único RPI y el cliente.

## TSK-40.02: Anuncio y claim directo

- [x] Exigir HTTPS y recibir `chip_id` + `factory_key` en anuncio.
- [x] Reclamar por id administrativo usando el hash registrado, con label/pack opcionales y sin recibir ni devolver la clave.
- [x] Aplicar rate/error handling genérico y auditoría sin datos sensibles.

## TSK-40.03: Firmware productivo

Archivo único: `docs/esp32-qr-reader/scanner-relay-prod.ino`.

- [x] Eliminar API key compartida y generar/guardar una clave por placa en NVS separado.
- [x] Conservarla en NVS y usarla en anuncio y operación, sin mostrarla por Serial/portal.
- [x] Mantener QR, USB, relé, GPIO4, watchdog, heartbeat y command queue.

## TSK-40.04: Panel y compatibilidad

- [x] Formulario Fábrica con chip informativo, etiqueta y pack opcional; enviar claim directo por id.
- [x] No mostrar clave después del claim.
- [ ] Validar `device_mismatch` donde exista binding sin romper legacy.

## TSK-40.05: Tests y regresión

- [x] Tests unitarios RED/GREEN por tarea pequeña y BLOCK 31 HTTP con claves dinámicas.
- [ ] Ejecutar runner completo, PHP lint, `bash -n` y `git diff --check`.

## TSK-40.06: Consumir el registro de fábrica al reclamar
**Trazabilidad**: RF-40.4.1, RF-40.4.2
**Archivos**: `api/src/Infrastructure/Persistence/FactoryDeviceRepository.php`
- [x] En una transacción crear/vincular RPI y cliente, auditar y borrar al final `factory_devices`.
- [x] Mantener audit log, RPI y cliente; cualquier conflicto hace rollback.
**Verificación**: BD confirma ausencia de fila y permanencia de RPI, cliente y auditoría.

## TSK-40.07: Anuncio lógico CLAIMED tras consumo
**Trazabilidad**: RF-40.4.3–RF-40.4.5
**Archivos**: `api/src/Infrastructure/Persistence/FactoryDeviceRepository.php`, `api/tests/Unit/FactoryDeviceTest.php`, `api/bin/run-tests.sh`
- [x] Resolver RPI existente antes de crear `PENDING` y devolver metadatos efímeros `CLAIMED`.
- [x] Rechazar credencial incompatible sin efectos laterales.
- [x] Añadir regresiones unitarias y HTTP para repetición posterior y ausencia de fila.
**Verificación**: `cd /root/cerraduras/api && bash bin/run-tests.sh` termina con 0 failures.

## TSK-40.08: Anuncio terminal ante credencial rechazada y recovery
**Trazabilidad**: RF-40.4.4, RF-40.4.5
**Archivos**: `docs/esp32-qr-reader/scanner-relay-prod*.ino`, `api/tests/Unit/FactoryDeviceTest.php`, `docs/ops.md`
- [x] Detener el anuncio ante un 4xx terminal (salvo 429) en vez de reintentar cada 30 s.
- [x] Cubrir en tests unitarios la existencia de la rama terminal en el firmware canónico.
- [x] Documentar el procedimiento manual de re-enrolado (liberar binding, borrar NVS, reprovisionar, reclamar).
**Verificación**: `bash bin/run-tests.sh` con 0 failures y `docs/ops.md` con el procedimiento.

## TSK-40.10: Sketch de diagnóstico del relé (barrido de excitación)
**Trazabilidad**: hardware/relé 12 V (docs/hardware/esp32-relay-wiring.md)
**Archivos**: `docs/esp32-qr-reader/test-relay-sweep.ino`
- [x] Barrido automático LOW/HIGH/FLOAT en GPIO16 (3 s por estado) para ver si el relé conmuta.
- [x] Instrucciones y checklist (12 V, GND común, jumper) impresas por Serial.
**Verificación**: manual en placa; no entra en `api/bin/run-tests.sh` (sketch de diagnóstico).

## TSK-40.12: Verificación del relé recuperado (apertura cada 5 s)
**Trazabilidad**: hardware/relé 12 V (docs/hardware/esp32-relay-wiring.md)
**Archivos**: `docs/esp32-qr-reader/test-relay-open-5s.ino`
- [x] Pulso de apertura LOW (2 s) cada 5 s, reposo FLOAT (ACTIVE-LOW tri-state).
- [x] Esperado: clic firme al abrir/cerrar sin zumbido.
**Verificación**: manual en placa; no entra en `api/bin/run-tests.sh` (sketch de diagnóstico).

## TSK-40.11: Adaptar el robusto al relé recuperado (ACTIVE-LOW tri-state)
**Trazabilidad**: hardware/relé 12 V (docs/hardware/esp32-relay-wiring.md)
**Archivos**: `docs/esp32-qr-reader/scanner-relay-prod-12v-robusto.ino`, `api/tests/Unit/FactoryDeviceTest.php`
- [x] `#define RELAY_ACTIVE_LOW 1`: `relayOn()=OUTPUT+LOW`, `relayOff()=INPUT` (FLOAT).
- [x] `checkLock()` con polaridad correcta y vuelta a FLOAT.
- [x] `#else` conserva el módulo ACTIVE-HIGH original (idle LOW).
- [x] Aserción unitaria sobre la polaridad del robusto.
**Verificación**: `bash bin/run-tests.sh` con 0 failures nuevos; clic firme en QR válido y sin zumbido.

## TSK — Calibración de sensor de presencia (RF-41)

**Trazabilidad**: RF-41.1–RF-41.7 · CR-presence-calibrate
**Archivos**: `api/public/index.php`, `api/public/dashboard.html`, `.specs/specs/*.md`
- [x] Helper `resolvePresenceDeviceForRoom()`: resuelve el dispositivo `PRESENCE` de la habitación vía pack.
- [x] Helper `persistPresenceCalibration()`: guarda snapshot en `devices.meta_json.calibration` fusionando el meta.
- [x] `GET /dashboard-api/presence-calibrate/status` (RF-41.3/RF-41.4): lee DP, modo OFF y presencia efectiva.
- [x] `POST /dashboard-api/presence-calibrate/set` (RF-41.1/RF-41.2/RF-41.5): escribe DP y persiste por habitación; sin inyección en dominio.
- [x] Frontend `dashboard.html`: entrada clicable sobre el sensor del croquis SVG + modal `#cal-modal` con slider de radio y sensibilidad, insignia en vivo verde/roja, estados offline/OFF/error, cooldown de cuota Tuya (RF-41.6) y guardas (RF-41.7).
**Verificación**: `php -l` y `node --check` del JS del panel; manual contra `/dashboard?room=<con sensor>` (validar badge al entrar/salir y persistencia al reabrir).

---

# Fase 30: Refactor canónico pack (F30) — eliminar `devices.room_id`

**Objetivo**: dejar SOLO el modelo `device → pack → room`. Un dispositivo pertenece a
un pack (`devices.pack_id`) y la habitación se resuelve SIEMPRE vía `rooms.pack_id`;
se elimina la asociación directa dispositivo→habitación (columna `devices.room_id` y
`Device::$roomId`), que era un residuo legacy que generaba ambigüedad y conflictos.

**Trazabilidad**: RF-16/RF-39 (packs) · corrección de incoherencias del modelo
**Estado**: completada

- [x] Migración `api/migrations/0102_remove_devices_room_id.sql`: sanea `room_id` legacy,
      `DROP FOREIGN KEY fk_devices_room`, `DROP INDEX uniq_devices_room_kind`, `DROP COLUMN room_id`.
- [x] `Device.php`: eliminar propiedad/campo `$roomId`, parámetro constructor y clave `room_id` de `toArray()`.
- [x] `DeviceRepository.php`: quitar `room_id` de todos los `SELECT` y de `hydrate()`; `findIdentified()` resuelve la room vía pack; doc canónica.
- [x] `DeviceRepositoryInterface.php`: doc `resolveRoomId` canónica (device→pack→room).
- [x] Fallbacks legacy eliminados (resolución de room SOLO por pack):
      `DeviceService::findRoomIdForRpiExternalId`, `DeviceService::identify`,
      `QrValidateService::verifyDevice`, `TuyaSensorIngress::normalize`,
      `SwitchService::turnByPack` (ahora usa `rooms->findByPackId`).
- [x] `HealthController` (deep health batería): JOIN por `pack_id` en vez de `d.room_id`.
- [x] `DeviceController::register`: registro canónico por `pack_id` (se retira el fallback `room_id`).
- [x] `DeviceController::create` (`POST /rooms/{id}/devices`): crea el device en el **pack** de la room (nuevo `DeviceService::createInRoom`); si la room no tiene pack → 422 `room_has_no_pack`.
- [x] `FactoryDeviceRepository.php`: el INSERT de claim crea el RPI con `pack_id` (sin `room_id`).
- [x] `index.php` `GET /dashboard-api/pack-detail`: corregido el bloque con `$rows`/`$roomId` indefinidos (consulta por `pack_id`).
- [x] Frontend `panel/index.html`: `loadDevices()` no depende de `device.room_id` (unassigned → room null).
- [x] `bin/register-devices.php`: CSV `external_id,pack_code`; registra con `pack_id` resolviendo `/api/v1/device-packs`.
- [x] Tests unitarios adaptados al modelo canónico (fakes re-keyeados por pack): `SwitchServiceTest`, `DeviceIdentifyTest`, `QrValidateServiceTest`, `ChipBatteryTest`, `FactoryDeviceTest`.
- [x] Regresión unitaria: todos los `api/tests/Unit/*.php` en verde (excepto `WorkerSessionTest` que requiere `.env`/BD en el worktree).

**Nota operacional**: bajo el modelo canónico "mover un dispositivo de habitación" ya no
existe como concepto: se mueve de pack (`PATCH /api/v1/devices/{id}` con `pack_id`), y es el
pack quien determina la habitación. Esto evita estados incoherentes (device con `room_id`
pero `rooms.pack_id` distinto) y es la base para eliminar el fallback legacy en F30.

## F39 — Estado verídico de dispositivos (RF-42)

- [x] Migración `0103_online_probe_columns.sql`: `devices.online_state` + `devices.online_probed_at`.
- [x] Helpers backend en `index.php`: clasificación ESP32 vs Tuya cloud, `probeTuyaOnlineOnce` (sonda real y persistencia), `resolveDeviceOnlineState`.
- [x] `GET /dashboard-api/device-status`: estado de 3 valores (online/offline/unknown) por origen; nunca online sin señal real; expone `state`, `tuya_cloud`, sonda y conteos.
- [x] `POST /dashboard-api/ping-all-devices`: sonda Tuya real solo con `verify_tuya:true`; sin flag Tuya = `unknown` sin cuota; SCANNER/LOCK = pull; RPI = heartbeat. Ya no devuelve `online:true` ciego.
- [x] `assign-and-reset`: reutiliza la sonda real (persiste online_state).
- [x] `SwitchService`: elimina el refresco de `last_seen` por comando cloud "aceptado" (falso online).
- [x] Frontend `/dashboard`: auto-recheck 10 s excluye Tuya cloud; carga + botón "Comprobar" envían `verify_tuya:true`; render 3 estados; indicador pack con "sin verificar".
- [x] CRM `/panel`: detalle de habitación muestra estado real de dispositivos del pack.
- [x] Tests: BLOCK 30 en `run-tests.sh` (contrato device-status + ping sin cuota). Trazabilidad RF-42.
- [x] Docs: requisitos (RF-42), diseño, AGENTS.md (F39).

---

# Fase 41 — Tareas: Robustez del pipeline de sensores y coreografía

**Objetivo**: eliminar la pérdida de escrituras del estado IoT por habitación (RC-1), fijar el
orden temporal e idempotencia real de eventos (RC-2), corregir la coreografía de entrada/salida
del panel (RC-3/RC-6), desactivar el poller por estado de dominio (RC-5) y dejar la infra de
workers en instancia única y observable (RC-4).

**Trazabilidad global**: RF-43…RF-49 · `requirements.md` §Fase 41 · `design.md` §1–§12 ·
`contracts.md` §1–§9.

**Regla de cierre AGENTS.md**: la fase NO se cierra hasta que
`cd /root/cerraduras/api && bash bin/run-tests.sh` termine con **0 failures**.

## Convenciones

- IDs `TSK-F41-<n>`.
- **Tests unitarios PHP**: `api/tests/Unit/<Nombre>Test.php`, script plano con `pass()`/`fail()`
  (se autodescubren en **BLOCK 1**).
- **Tests unitarios JS**: `api/tests/Unit/<nombre>.test.js`, Node plano (sin framework),
  exit code `0` = OK. No hay runner JS: se invocan explícitamente desde `run-tests.sh`.
- **Tests HTTP**: nuevo **BLOCK 33** en `api/bin/run-tests.sh` (último bloque existente:
  BLOCK 32 — F43 Sensor 24G V3). No quedan placeholders, el bloque se inserta antes del
  `RESUMEN`, al final del fichero.
- **Claves API**: siempre desde `api/seeds/dev_api_keys.txt` (`ADMIN-CLI`, `SIM-CLIENT`,
  `RPI-DEV`, `VB6-MAIN`, `TUYA-BRIDGE`); nunca hardcodear. Usar `--idem "f41-<caso>-$RANDOM"`
  en los POST que lo requieran.
- Tests stateful: comprobar estado de BD y `skip` con mensaje explicativo si no se cumple.

## Orden de ejecución y dependencias

```
F41a (tests RED) → F41b (migración/modelos) → F41c (atomicidad) → F41d (orden/dedup)
   → F41e (regla de salida + reset + /live) → F41f (poller) → F41g (panel)
   → F41h (infra) → F41i (HTTP/regresión) → F41j (cierre)
```

---

## F41a: Especificación / tests primero (TDD puro)

> Se escribe el test y se observa fallar (RED) **antes** de tocar dominio. Los tests de esta
> subsección quedan en rojo hasta que las implementaciones de F41b–F41e los pongan en verde;
> es el estado esperado mientras la fase está abierta.

### TSK-F41-01: Test unitario de orden y deduplicación (`decide()`)

**Objetivo**: fijar por contrato el comportamiento de la decisión de aplicación de eventos
(duplicado / atrasado / noop / aplicar) y de la identidad lógica (fingerprint).
**Trazabilidad**: RF-44.1, RF-44.2, RF-44.3 · `contracts.md` §2.
**Archivos**:
- `api/tests/Unit/SensorEventDecisionTest.php` (nuevo).

**Dependencias**: ninguna (es el primer test de la fase).
**Contenido del test**:
- [ ] Fingerprint = `sha1(room_id|sensor|value|segundo)`; mismo hecho con `t` distinto en el
      mismo segundo ⇒ `duplicate`; `OPEN` vs `CLOSED` en el mismo segundo ⇒ no colisionan.
- [ ] `occurred_at` anterior al último aplicado del mismo sensor ⇒ `stale`.
- [ ] Mismo instante y mismo valor ⇒ `duplicate`.
- [ ] Mismo valor vigente ⇒ `noop`.
- [ ] Caso nuevo ⇒ `apply`.
- [ ] El evento bruto se devuelve/registra siempre (aplicado o descartado).

**Criterio de aceptación**: el test existe, **falla** por método/clase aún inexistente (RED) y
cubre los 5 casos; al implementarse TSK-F41-07 pasa a verde sin modificar el test.
**Test propio**: unitario PHP (RED) — autodescubierto en BLOCK 1.

---

### TSK-F41-02: Test unitario de la regla de salida con ciclo acreditado

**Objetivo**: fijar la nueva semántica de `ExitRuleEvaluator` (precondición de ciclo de puerta
acreditado + `entry_confirmed_at` + gap) y **actualizar los tests existentes** que fijan la
semántica antigua.
**Trazabilidad**: RF-47.1, RF-47.2, RF-47.3, RF-47.4 · `contracts.md` §1, §3.
**Archivos**:
- `api/tests/Unit/ExitRuleEvaluatorTest.php` (modificar/extender).

**Dependencias**: TSK-F41-01 (convenciones de helpers de test).
**Contenido del test**:
- [ ] OpenSinClose (hay `last_open_at`, no `last_close_at`) ⇒ no dispara.
- [ ] Close sin ciclo (`last_close_at < last_open_at`) ⇒ no dispara.
- [ ] Sin `entry_confirmed_at` (stay null o fecha null) ⇒ no dispara.
- [ ] `last_open_at <= entry_confirmed_at` (sin nueva apertura desde dentro) ⇒ no dispara.
- [ ] Ciclo completo + ABSENT + gap cumplido ⇒ dispara.
- [ ] Ciclo completo + ABSENT + gap **no** cumplido ⇒ no dispara.
- [ ] `door_state=OPEN` con ciclo acreditado ⇒ **dispara** (ya no depende del estado actual).
- [ ] Cierre con antigüedad > `DOOR_CYCLE_MAX_S` (300 s) ⇒ no dispara.
- [ ] Reapertura / reaparece `PRESENT` ⇒ cancela (`last_absent_since = null`) ⇒ no dispara.
- [ ] Actualizar los casos existentes que asumían `DOOR_CLOSE_WINDOW_S=60` y «door OPEN ⇒ no
      fire» (T1b, T2, T3, T5, T6) a la nueva semántica, dejando traza en el propio test.

**Criterio de aceptación**: el test fija los 9 comportamientos y **falla** con la implementación
actual (RED); al implementarse TSK-F41-08 pasa a verde.
**Test propio**: unitario PHP (RED) — BLOCK 1.

---

## F41b: Migración y modelos

### TSK-F41-03: Migración `0108` + hidratación de modelos

**Objetivo**: crear el esquema de orden/dedup y consolidación de entrada, y exponerlo en los
modelos/repositorios.
**Trazabilidad**: RF-43, RF-44, RF-46, RF-47 · `contracts.md` §1.
**Archivos**:
- `api/migrations/0108_sensor_event_ordering.sql` (nuevo)
- `api/src/Domain/Presence/IotSession.php`
- `api/src/Domain/Presence/PresenceEvent.php`
- `api/src/Domain/Stays/Stay.php`
- `api/src/Domain/Presence/IotSessionRepository.php`
- `api/src/Domain/Presence/PresenceEventRepository.php`
- `api/src/Domain/Stays/StayRepository.php`

**Dependencias**: TSK-F41-02.
**Contenido**:
- [ ] Aplicar el DDL exacto de `contracts.md` §1.1 (4 columnas en `iot_sessions`, 3 + `UNIQUE`
      + índice en `presence_events`, 1 en `stays`), aditivo y nullable.
- [ ] Añadir los campos a `IotSession` (constructor + `toArray()`), `PresenceEvent`
      (`fingerprint`, `applied`, `discardReason`) y `Stay` (`entryConfirmedAt`).
- [ ] Hidratar las columnas nuevas en los `SELECT` y en `hydrate()` correspondientes.
- [ ] `php bin/migrate.php` marca `0108` como aplicada (idempotente en re-ejecución).

**Criterio de aceptación**: `php bin/db-check.php` conecta; `DESCRIBE` de las 3 tablas muestra
las columnas con tipos/nullables correctos; un `fetch` de una fila de prueba devuelve los campos
nuevos (o `null`) sin errores.
**Test propio**: verificación de migración vía BLOCK 2 (schema) + caso en TSK-F41-18.

---

## F41c: Atomicidad (RF-43)

### TSK-F41-04: Repositorio con lock de fila y escrituras por columna

**Objetivo**: dotar al repositorio de las primitivas de escritura atómica.
**Trazabilidad**: RF-43.1, RF-43.2 · `contracts.md` §7 · `design.md` §1.2.
**Archivos**:
- `api/src/Domain/Presence/IotSessionRepositoryInterface.php`
- `api/src/Domain/Presence/IotSessionRepository.php`
- `api/tests/Unit/AbsenceTimerTest.php` (fakes)
- `api/tests/Unit/IotSessionServiceTest.php` (fakes)
- `api/tests/Unit/ExitRuleEvaluatorTest.php` (fakes)

**Dependencias**: TSK-F41-03.
**Contenido**:
- [ ] `lockByRoomId()`: `INSERT … ON DUPLICATE KEY UPDATE id=id` + `SELECT … FOR UPDATE` dentro
      de la transacción abierta.
- [ ] `updateState()`: `UPDATE` solo de las columnas de estado por `id`.
- [ ] `markExitEvaluated()`: update condicional que devuelve `false` si ya estaba marcado.
- [ ] Actualizar **todos** los fakes de test que implementan la interfaz (romperá BLOCK 1 si no).

**Criterio de aceptación**: BLOCK 1 en verde tras adaptar los fakes; `lockByRoomId()` lanza si
no hay transacción activa (guard); `markExitEvaluated()` es idempotente.
**Test propio**: unitario PHP (fakes) + concurrencia real en TSK-F41-18.

---

### TSK-F41-05: `processEvent()` atómico con transacción y efectos post-commit

**Objetivo**: convertir el ciclo leer-modificar-escribir en atómico, sin I/O externo bajo lock.
**Trazabilidad**: RF-43.1, RF-43.2, RF-43.3 · `design.md` §1.3, §1.4.
**Archivos**:
- `api/src/Domain/Presence/IotSessionService.php`

**Dependencias**: TSK-F41-04.
**Contenido**:
- [ ] Estructura `audit (fuera de tx) → beginTransaction → lockByRoomId → mutate → updateState
      → commit → efectos post-commit`.
- [ ] Reintentos acotados (3) con backoff + jitter ante deadlock (`1213`) o lock wait timeout
      (`1205`); rollback antes de reintentar.
- [ ] Mover `switchService->turnOn/Off`, gateway `lock` y detección de anomalías **fuera** del
      lock (post-commit).
- [ ] Conservar la firma pública `processEvent(array $event, string $correlationId): array` y su
      retorno `{accepted, derived_state}` (contrato interno, `contracts.md` §7).

**Criterio de aceptación**: BLOCK 1 en verde; dos `processEvent()` concurrentes de la misma
habitación no se pisan (cubierto en TSK-F41-18); no hay llamadas a Tuya/gateway con la fila
bloqueada (revisión de código + trazas).
**Test propio**: unitario existente (`IotSessionServiceTest`) adaptado + HTTP concurrencia.

---

### TSK-F41-06: `exit-scan` usa el camino idempotente sin reescribir sensores

**Objetivo**: que el worker de salida no compita en escritura con el webhook de puerta.
**Trazabilidad**: RF-48.3, RF-43.2, RF-47.4 · `design.md` §3.3, §7.1.
**Archivos**:
- `api/src/Domain/Presence/ExitActionService.php` (`executeIfPending()`)
- `api/bin/exit-scan.php`

**Dependencias**: TSK-F41-04, TSK-F41-08.
**Contenido**:
- [ ] `executeIfPending(roomId, correlationId)`: nueva transacción, re-lock de sesión + stay,
      re-validación de la regla, `markExitEvaluated()` condicional y solo entonces efectos.
- [ ] `exit-scan.php` llama a `executeIfPending()`; **elimina** cualquier llamada a
      `upsert()`/`updateState()` de estado de sensores.
- [ ] Conservar `tick=5s`, `SIGTERM`/`SIGINT` y `PdoFactory::ping()`.

**Criterio de aceptación**: `exit-scan.php` no contiene llamadas que escriban
`door_state`/`presence_state`; dos ejecuciones concurrentes producen un único cierre de estancia
y una única transición de `stay`.
**Test propio**: cubierto por TSK-F41-18 (idempotencia de salida).

---

## F41d: Orden temporal e idempotencia (RF-44)

### TSK-F41-07: Fingerprint, auditoría de aplicación y `decide()`

**Objetivo**: aplicar eventos por orden temporal, descartar duplicados/atrasados/noop y auditar
siempre el evento bruto.
**Trazabilidad**: RF-44.1, RF-44.2, RF-44.3 · `contracts.md` §1, §2.
**Archivos**:
- `api/src/Domain/Presence/PresenceEventRepositoryInterface.php`
- `api/src/Domain/Presence/PresenceEventRepository.php`
- `api/src/Domain/Presence/IotSessionService.php`
- `api/src/Infrastructure/Gateways/Sensor/TuyaSensorIngress.php`
- `api/tests/Unit/SensorEventDecisionTest.php` (lo pone en verde)

**Dependencias**: TSK-F41-01 (test RED), TSK-F41-03, TSK-F41-05.
**Contenido**:
- [ ] `insertOrGet()`: calcula `event_fingerprint` y devuelve el evento existente ante `1062`
      (por fingerprint o `source_event_id`).
- [ ] `markAudit(id, applied, reason)`: rellena `applied`/`discard_reason`.
- [ ] Implementar `decide()` y `mutate()` según `design.md` §2.4, actualizando
      `last_<sensor>_event_at` y `last_<sensor>_value`.
- [ ] `TuyaSensorIngress`: conservar `source_event_id`, guardar `t` crudo en `meta_json.tuya_t`
      y calcular `occurred_at` truncado a segundo para el fingerprint.
- [ ] Garantizar que un descarte no muta estado y que el evento bruto queda persistido.

**Criterio de aceptación**: `php tests/Unit/SensorEventDecisionTest.php` → 0 failures; BLOCK 1 en
verde; un evento viejo no revierte un `CLOSED` nuevo (caso unitario).
**Test propio**: unitario PHP (TSK-F41-01 en verde).

---

## F41e: Regla de salida, reset y exposición (RF-47)

### TSK-F41-08: `entry_confirmed_at` y regla de salida con ciclo acreditado

**Objetivo**: implementar la precondición de entrada confirmada y la regla sin depender del
estado actual de puerta, con cota y cancelación.
**Trazabilidad**: RF-47.1…RF-47.4 · `contracts.md` §1, §3.
**Archivos**:
- `api/src/Domain/Presence/ExitRuleEvaluator.php`
- `api/src/Domain/Presence/IotSessionService.php` (consolidación al `CLOSED`)
- `api/src/Domain/Stays/StayRepository.php` (`lockActiveForRoom`)
- `api/tests/Unit/ExitRuleEvaluatorTest.php` (lo pone en verde)

**Dependencias**: TSK-F41-02, TSK-F41-03, TSK-F41-05.
**Contenido**:
- [ ] Constante `DOOR_CYCLE_MAX_S = 300` (dominio, sin config externa).
- [ ] `evaluate()`: exige `entry_confirmed_at`, `last_open_at > entry_confirmed_at`, ciclo
      `last_close_at >= last_open_at`, cota `now - last_close_at <= 300`, `ABSENT` + gap.
- [ ] En `mutate()` de `CLOSED`: fijar `stays.entry_confirmed_at` si hay presencia vista
      durante la apertura (`presence_state=PRESENT` o `last_presence_value=PRESENT` con
      `last_presence_event_at >= last_open_at`).
- [ ] Cancelación: `PRESENT` limpia `last_absent_since` (ya en `mutate()`).

**Criterio de aceptación**: `php tests/Unit/ExitRuleEvaluatorTest.php` → 0 failures; BLOCK 1 en
verde.
**Test propio**: unitario PHP (TSK-F41-02 en verde).

---

### TSK-F41-09: Reset de habitación limpia todas las marcas

**Objetivo**: que un reset deje la habitación lista para una secuencia nueva.
**Trazabilidad**: RF-47.5 · `contracts.md` §6.
**Archivos**:
- `api/src/Http/Controllers/QrTestController.php`

**Dependencias**: TSK-F41-03.
**Contenido**:
- [ ] En `roomsReset()`, añadir `last_close_at`, `last_door_event_at`,
      `last_presence_event_at`, `last_door_value`, `last_presence_value` al `ON DUPLICATE KEY
      UPDATE` (además de los ya limpiados).
- [ ] No borrar `presence_events` (auditoría inmutable); no cambiar la forma de la respuesta.

**Criterio de aceptación**: tras reset, `SELECT` de la sesión devuelve todas las marcas en
`NULL` salvo `door_state='CLOSED'`/`presence_state='ABSENT'`; una apertura+cierre posterior se
registra y acredita un ciclo nuevo.
**Test propio**: HTTP en TSK-F41-18.

---

### TSK-F41-10: `/live` y SSE `state` con campos nuevos y `exit_deadline` coherente

**Objetivo**: exponer los campos nuevos y la semántica de `exit_deadline` formalizada.
**Trazabilidad**: RF-46, RF-47 · `contracts.md` §3.
**Archivos**:
- `api/src/Http/Controllers/RoomLiveController.php`
- `api/src/Http/Controllers/EventStreamController.php`

**Dependencias**: TSK-F41-03, TSK-F41-08.
**Contenido**:
- [ ] `iot_session`: `last_door_event_at`, `last_presence_event_at`, `last_door_value`,
      `last_presence_value`.
- [ ] `active_stay`: `entry_confirmed_at`.
- [ ] `exit_deadline`: emitir solo con `presence_state=ABSENT` + ciclo acreditado + `door_state=CLOSED`;
      `null` si la puerta se reabre o reaparece presencia.
- [ ] Mantener intactos el resto de campos y `gap_seconds`.

**Criterio de aceptación**: `GET /api/v1/rooms/1/live` incluye los 5 campos nuevos (JSON válido);
`fetchFullState()` de SSE devuelve el mismo payload; `exit_deadline` es `null` con puerta abierta
o presencia.
**Test propio**: HTTP en TSK-F41-18.

---

## F41f: Poller de presencia (RF-45)

### TSK-F41-11: `isCaptureWindow()` por estado de dominio

**Objetivo**: decidir la captura con el estado de dominio del snapshot, sin banderas pegajosas.
**Trazabilidad**: RF-45.1, RF-45.2 · `contracts.md` §7 · `design.md` §4.
**Archivos**:
- `api/bin/tuya-presence-poller.js`

**Dependencias**: TSK-F41-10.
**Contenido**:
- [ ] Paradas: `inside` (OCCUPIED + PRESENT + CLOSED + `entry_confirmed_at`) y `empty`
      (sin stay + ABSENT + sin deadline).
- [ ] Capturas: `door=OPEN`, `exit_deadline` activo, `entryInProgress` (derivada de
      `qr_status` + `active_stay` + `iot_session`, `ENTRY_WINDOW_MS=90s` interno) y
      `verificationWindow` (`last_close_at` dentro de `gap+10s`).
- [ ] Eliminar `presenceConfirmed` u otras banderas pegajosas; usar solo el snapshot.
- [ ] Conservar throttle (5 s / 2 s con deadline) y backoff de cuota (10 min).

**Criterio de aceptación**: el log deja de llamar a Tuya con el huésped dentro o con la
habitación vacía; `node --check api/bin/tuya-presence-poller.js` OK.
**Test propio**: unitario JS en TSK-F41-12.

---

### TSK-F41-12: Watchdog de captura máxima + tests unitarios JS

**Objetivo**: evitar bucles infinitos de captura y fijar el gate con tests.
**Trazabilidad**: RF-45.3 · `design.md` §4.3, §4.4.
**Archivos**:
- `api/bin/tuya-presence-poller.js`
- `api/tests/Unit/presence-gate.test.js` (nuevo)

**Dependencias**: TSK-F41-11.
**Contenido**:
- [ ] `CAPTURE_MAX_MS=120000`, `CAPTURE_COOLDOWN_MS=30000`; al superar el máximo: log de
      diagnóstico, parar y cooldown. Un cambio de `door` rearma.
- [ ] Exportar `isCaptureWindow()`/`nextCaptureState()` para test (módulo Node).
- [ ] Test JS: `inside`, `empty`, `OPEN`, `deadline`, `entryInProgress`,
      `verificationWindow`, watchdog dispara a los 120 s, cooldown, rearme por cambio de puerta.
- [ ] Invocar `node api/tests/Unit/presence-gate.test.js` desde `run-tests.sh` (BLOCK 33),
      mapeando su exit code a `pass`/`fail`.

**Criterio de aceptación**: `node tests/Unit/presence-gate.test.js` exit `0`; el runner lo
reporta como un PASS más.
**Test propio**: unitario JS (nuevo).

---

## F41g: Máquina de estados del panel (RF-46 / RF-49)

### TSK-F41-13: `deriveChoreography()` pura por episodios (T1–T18)

**Objetivo**: reemplazar la derivación acoplada por una función pura de episodios, sin bandera
pegajosa.
**Trazabilidad**: RF-46.1, RF-46.2, RF-46.3, RF-47.3 · `design.md` §5.
**Archivos**:
- `api/public/dashboard.html`
- `api/tests/Unit/choreography.test.js` (nuevo, recomendado)

**Dependencias**: TSK-F41-10.
**Contenido**:
- [ ] Implementar `deriveChoreography(snapshot, episodes, now)` pura (sin `Date.now()` ni DOM).
- [ ] Estados lógicos y mapeo a claves UI existentes; tiempo de umbral (`EN_UMBRAL`) con puerta
      abierta y consolidación `DENTRO` al cerrar con `entry_confirmed_at`/presencia vista.
- [ ] Sustituir `_presenceDetectedDuringOpen` por `entryEpisode.presenceSeenWhileOpen`
      (reiniciado al consolidar y al cambiar de `stayId`).
- [ ] Distinguir entrada/salida con `entry_confirmed_at` + `last_open_at > entry_confirmed_at`,
      no con la ventana QR de 120 s.
- [ ] `processLiveData()` solo invoca la función y aplica `episodeUpdates`.
- [ ] Cubrir T1–T18 de `design.md` §5.3 con tests de la función pura.

**Criterio de aceptación**: test JS de coreografía exit `0`; en el panel, tras QR + OPEN el
avatar queda en umbral y al cerrar pasa a dentro; una apertura tras entrada confirmada muestra
`POSIBLE_SALIDA` y nunca un salto directo QR→dentro.
**Test propio**: unitario JS (función pura).

---

### TSK-F41-14: Watchdog SSE y conteo por temporizador local

**Objetivo**: detectar silencio del stream y resincronizar; mostrar el conteo de forma fiable.
**Trazabilidad**: RF-49.1, RF-49.2, RF-49.3 · `contracts.md` §4 · `design.md` §6.
**Archivos**:
- `api/public/dashboard.html`

**Dependencias**: TSK-F41-13, TSK-F41-15.
**Contenido**:
- [ ] `_lastSseEventAt` actualizado en `connected`, `state` y `ping`; watchdog (1 s) que
      resincroniza `/live` tras >5 s de silencio (pestaña visible) y fuerza `connectSSE()` a
      los >15 s; throttle para no repetir fetch.
- [ ] `updateCountdown()` en `setInterval(250 ms)` mientras haya `exit_deadline`; ocultar si no
      hay deadline / presencia / `door=CLOSED` / estancia `OCCUPIED`; a 0 → `resyncLive()`.
- [ ] Trazabilidad de transiciones de coreografía bajo flag `DEBUG_CHOREO`.

**Criterio de aceptación**: con el stream vivo pero sin `state`, el panel se resincroniza en
≤ ~6 s; el conteo avanza en cliente aunque no lleguen eventos y desaparece al cancelarse.
**Test propio**: manual (worktree/webapp) + cobertura parcial del test puro de coreografía.

---

### TSK-F41-15: Evento SSE `ping` en backend

**Objetivo**: emitir una señal de vida nombrada cada ~5 s.
**Trazabilidad**: RF-49.1 · `contracts.md` §4.
**Archivos**:
- `api/src/Http/Controllers/EventStreamController.php`

**Dependencias**: ninguna adicional.
**Contenido**:
- [ ] Emitir `event: ping` con `data: {"room_id":N,"ts":"<ISO-8601Z>"}` cada ~5 s.
- [ ] Conservar el comentario `keepalive` cada 15 s y los eventos `connected`/`state`/`close`.

**Criterio de aceptación**: `curl -N` al stream muestra `event: ping` con el payload esperado y
sin alterar `state`.
**Test propio**: HTTP/SSE en TSK-F41-18.

---

## F41h: Infraestructura de workers (RF-48)

### TSK-F41-16: `stop-all.sh`/`start-all.sh` deterministas e instancia única

**Objetivo**: eliminar wrappers huérfanos y garantizar una instancia por worker.
**Trazabilidad**: RF-48.1, RF-48.4 · `design.md` §7.1.
**Archivos**:
- `stop-all.sh` (nuevo)
- `start-all.sh`

**Dependencias**: TSK-F41-06.
**Contenido**:
- [ ] `stop-all.sh`: matar primero los wrappers (`bash -c … bin/<worker>`), después los hijos
      (`php bin/<worker>.php`, `node …`), espera acotada y escalado `TERM → KILL`.
- [ ] `start-all.sh` invoca `stop-all.sh` al inicio; lanza cada worker con `setsid` y PID file
      en `api/run/<worker>.pid`; si el PID vive, no relanza.
- [ ] Incluir `exit-scan`, `overstay-scan`, `outbox-worker`, `anomaly-scanner`,
      `presence-poller-manager` y `pulsar-consumer`.
- [ ] Documentar en el propio script el patrón de parada (sin `reset --hard` ni comandos
      destructivos de git).

**Criterio de aceptación**: dos ejecuciones seguidas de `start-all.sh` dejan exactamente una
instancia por worker (`pgrep -fc`); tras `stop-all.sh` no quedan procesos.
**Test propio**: verificación manual + `instances` en TSK-F41-18.

---

### TSK-F41-17: `system-status` ampliado (6 workers, `instances`/`healthy`/`degraded`)

**Objetivo**: exponer instancias y salud de los workers.
**Trazabilidad**: RF-48.2 · `contracts.md` §5.
**Archivos**:
- `api/public/index.php`

**Dependencias**: TSK-F41-16.
**Contenido**:
- [ ] Ampliar a las 6 claves: `exit-scan`, `overstay-scan`, `outbox-worker`,
      `anomaly-scanner`, `presence-poller-manager`, `pulsar-consumer`.
- [ ] Campos: `label`, `online`, `pid`, `expected=1`, `instances`, `pids` (`[]` si no hay),
      `healthy = instances === expected`, `degraded = instances > expected`.
- [ ] Conservar el frontend existente: `renderSystemStatus()` usa `label`/`online` (sigue
      funcionando).

**Criterio de aceptación**: la respuesta JSON contiene las 6 claves y los 8 campos; con 0
instancias `pids=[]`, `online=false`, `healthy=false`; con 1, `healthy=true`.
**Test propio**: HTTP en TSK-F41-18.

---

## F41i: Tests HTTP / regresión

### TSK-F41-18: BLOCK 33 — escenarios de coreografía, concurrencia y contratos

**Objetivo**: cubrir de extremo a extremo la fase en el runner acumulativo.
**Trazabilidad**: RF-43…RF-49 · `contracts.md` §3, §4, §5, §6.
**Archivos**:
- `api/bin/run-tests.sh` (nuevo BLOCK 33, antes del `RESUMEN`)

**Dependencias**: TSK-F41-12, TSK-F41-17 (y por transitividad todas las anteriores).
**Contenido** (usar `/sim/rooms/1/{door,presence}` con `SIM-CLIENT`, `ADMIN-CLI` para panel,
claves de `seeds/dev_api_keys.txt` y `--idem`):
- [ ] Invocación JS: `node tests/Unit/presence-gate.test.js` mapeada a `pass`/`fail`.
- [ ] **Entrada umbral→dentro**: reset → QR/pack → `door OPEN` → `presence PRESENT` →
      `GET /live` (avatar/estado `EN_UMBRAL`, `last_open_at`/`last_presence_event_at`) →
      `door CLOSED` → `GET /live` (`entry_confirmed_at` no nulo, estado dentro).
- [ ] **Apertura+cierre con presencia**: dentro con PRESENT y `door CLOSED` ⇒ `exit_deadline=null`.
- [ ] **Sensores dentro**: con el huésped dentro, `door OPEN` y `door CLOSED` se registran
      (`last_door_event_at` cambia y `last_door_value` = valor enviado) — antes no ocurría.
- [ ] **Salida con conteo**: `door OPEN` → `door CLOSED` → `presence ABSENT` ⇒ `exit_deadline`
      no nulo; esperar el gap ⇒ estancia `EXITED`, `room FREE`, (luz off best-effort).
- [ ] **Reaparición cancela**: misma secuencia pero `presence PRESENT` antes del gap ⇒
      `exit_deadline=null` y estancia `OCCUPIED`.
- [ ] **Concurrencia (RC-1)**: dos `POST /sim/rooms/1/door` **simultáneos** (OPEN y CLOSED,
      lanzados en background con `curl … &` + `wait`) ⇒ `GET /live` final con
      `last_door_value=CLOSED` y `door_state=CLOSED` (no debe quedar OPEN).
- [ ] **Idempotencia de salida**: dos evaluaciones concurrentes ⇒ un solo cierre (un solo
      `exit_detected_at`/transición).
- [ ] **`/live` campos nuevos**: presencia de los 5 campos y tipo correcto.
- [ ] **`system-status`**: 6 claves, `expected=1`, `pids` array, `healthy`/`degraded` coherentes.
- [ ] **Reset limpia marcas**: tras reset, `last_close_at`, `last_door_event_at`,
      `last_presence_event_at`, `last_door_value`, `last_presence_value` a `null`.
- [ ] **SSE `ping`**: lectura con `curl -N --max-time 6` del stream contiene `event: ping`.
- [ ] Marcar `skip` con mensaje si la BD/estado no permite un caso stateful.

**Criterio de aceptación**: `bash bin/run-tests.sh` incluye BLOCK 33 y todos sus casos pasan
(0 failures) en una BD en el estado esperado.
**Test propio**: HTTP/integración (nuevo bloque).

---

## F41j: Cierre de fase

### TSK-F41-19: Regresión completa, documentación y log

**Objetivo**: cerrar la fase con evidencia.
**Trazabilidad**: AGENTS.md (tabla de fases y testing obligatorio).
**Archivos**:
- `AGENTS.md`
- `api/logs/test-results.log` (generado por el runner)
- `.specs/specs/tasks.md` (marcar las casillas de esta fase)

**Dependencias**: TSK-F41-18.
**Contenido**:
- [ ] Ejecutar `cd /root/cerraduras/api && bash bin/run-tests.sh` → **0 failures**.
- [ ] Actualizar la tabla de fases de `AGENTS.md`: añadir
      `| **F41 Robustez sensores + coreografía** | **BLOCK 33** | **Completado** |`.
- [ ] Confirmar que el bloque del runner (tabla de fases) refleja BLOCK 33.
- [ ] Registrar el resultado en `api/logs/test-results.log` (lo escribe el runner; verificar).
- [ ] Marcar `- [x]` en todas las tareas F41 al completarlas.

**Criterio de aceptación**: runner con `0 failures`; AGENTS.md y tasks.md actualizados; log con
la ejecución final.
**Test propio**: ejecución de regresión completa.

---

## Tabla resumen de tareas F41

| TSK | Título | RF | Archivos principales | Test |
|-----|--------|----|----------------------|------|
| F41-01 | Test orden/dedup `decide()` (RED) | RF-44 | `tests/Unit/SensorEventDecisionTest.php` | unit PHP |
| F41-02 | Test regla de salida + migrar tests viejos (RED) | RF-47 | `tests/Unit/ExitRuleEvaluatorTest.php` | unit PHP |
| F41-03 | Migración 0108 + hidratación | RF-43/44/46/47 | `migrations/0108_*`, `IotSession`, `PresenceEvent`, `Stay` + repos | BLOCK 2 |
| F41-04 | `lockByRoomId`/`updateState`/`markExitEvaluated` | RF-43 | `IotSessionRepository*` + fakes de test | unit PHP |
| F41-05 | `processEvent()` atómico + post-commit | RF-43 | `IotSessionService.php` | unit + HTTP |
| F41-06 | `exit-scan` idempotente sin escribir sensores | RF-43/47/48 | `ExitActionService.php`, `bin/exit-scan.php` | HTTP |
| F41-07 | Fingerprint + `decide()` + auditoría | RF-44 | `PresenceEventRepository*`, `TuyaSensorIngress.php` | unit PHP |
| F41-08 | `entry_confirmed_at` + ciclo acreditado | RF-47 | `ExitRuleEvaluator.php`, `StayRepository.php` | unit PHP |
| F41-09 | Reset limpia marcas | RF-47.5 | `QrTestController.php` | HTTP |
| F41-10 | `/live` + SSE campos nuevos y deadline | RF-46/47 | `RoomLiveController.php`, `EventStreamController.php` | HTTP |
| F41-11 | Gate del poller por dominio | RF-45 | `bin/tuya-presence-poller.js` | unit JS |
| F41-12 | Watchdog 120 s/30 s + tests JS | RF-45.3 | `tuya-presence-poller.js`, `tests/Unit/presence-gate.test.js` | unit JS |
| F41-13 | `deriveChoreography()` pura T1–T18 | RF-46/47 | `dashboard.html`, `tests/Unit/choreography.test.js` | unit JS |
| F41-14 | Watchdog SSE + conteo local | RF-49 | `dashboard.html` | manual |
| F41-15 | Evento SSE `ping` | RF-49 | `EventStreamController.php` | HTTP/SSE |
| F41-16 | `stop-all.sh`/`start-all.sh` + PID files | RF-48 | `start-all.sh`, `stop-all.sh` | manual |
| F41-17 | `system-status` ampliado | RF-48.2 | `public/index.php` | HTTP |
| F41-18 | BLOCK 33: coreografía, concurrencia, contratos | RF-43…49 | `bin/run-tests.sh` | HTTP |
| F41-19 | Cierre: regresión + docs + log | — | `AGENTS.md`, `logs/test-results.log` | regresión |

**Número de BLOCK elegido**: **BLOCK 33** (último existente: BLOCK 32 — F43 Sensor 24G V3; sin
placeholders pendientes; se inserta antes del `RESUMEN`).

---

## F42: Ventana de verificación de entrada (RF-46.4)

**Contexto**: al escanear un QR, abrir y cerrar la puerta sin que el radar haya detectado aún
presencia, el monigote volvía fuera (lector QR) y no había ventana de espera. Además,
`exit_deadline` se emitía sin `entry_confirmed_at`, mostrando un conteo de salida durante la
entrada.

### TSK-F42-01: `deriveChoreography()` — estado `VERIFICANDO_ENTRADA`

**Objetivo**: función pura con la ventana de entrada y `entryTimedOut`.
**Trazabilidad**: RF-46.4.1–46.4.5 · `design.md` §5.
**Archivos**: `api/public/assets/choreography.js`
**Contenido**:
- [x] `emptyEpisodes().entryTimedOut`; reset en `startEntry()`/`consolidateEntry()` y en OPEN.
- [x] Bloque `door == CLOSED` de entrada: ciclo acreditado + sin PRESENT + `now - last_close_at < gap`
      ⇒ `VERIFICANDO_ENTRADA`; al agotar ⇒ `entryTimedOut = true` ⇒ `ESPERANDO_APERTURA`.
- [x] T8 no consolida si `entryTimedOut` (la presencia tardía exige nueva apertura).
- [x] `LOGICAL_TO_UI.VERIFICANDO_ENTRADA`.

**Criterio de aceptación**: test JS de coreografía en verde (casos T-w1…T-w7).
**Test propio**: unitario JS.

### TSK-F42-02: Panel — umbral, `?` y conteo de entrada

**Objetivo**: render del nuevo estado y conteo anclado a `last_close_at`.
**Trazabilidad**: RF-46.4.1, RF-49.2.1/49.2.3 · `design.md` §5.
**Archivos**: `api/public/dashboard.html`
**Contenido**:
- [x] `STATES.VERIFICANDO_ENTRADA` (moni `WAITING`, `door:'closed'`, icono `❓`).
- [x] `applyState()`: `verifyingEntry` pinta el `?`.
- [x] `updateCountdown()`: modo entrada (`currentState === 'VERIFICANDO_ENTRADA'` + `CLOSED` +
      `OCCUPIED`), ancla `last_close_at + gap_seconds`, etiqueta "ventana entrada".
- [x] `updatePollingFrequency()`: `VERIFICANDO_ENTRADA` → 4 (captura rápida).
- [x] `updateSensorPanel()`: indicador "❓ entrada (Ns)".

**Criterio de aceptación**: el conteo avanza en cliente y desaparece al consolidar/expirar.
**Test propio**: manual (webapp) + cobertura de la función pura.

### TSK-F42-03: Backend — consolidación de entrada por presencia tardía

**Objetivo**: fijar `entry_confirmed_at` si el PRESENT llega tras el cierre dentro del gap.
**Trazabilidad**: RF-46.4.2 · `contracts.md` §1.2/§3.
**Archivos**: `api/src/Domain/Presence/IotSessionService.php`
**Contenido**:
- [x] En `SENSOR_PRESENCE`/`PRESENT`, con `door_state == CLOSED`, invocar
      `consolidateEntry(..., requireRecentClose: true)`.
- [x] `consolidateEntry()`: parámetros `?Room $room`, `bool $requireRecentClose`; exige cierre
      dentro de `resolveGapSeconds($room)`.
- [x] Con la puerta abierta NO consolida (el avatar espera en el umbral, RF-46.1.3).

**Criterio de aceptación**: unit tests PHP F42 en verde.
**Test propio**: unitario PHP (`IotSessionServiceTest.php`).

### TSK-F42-04: Backend — `exit_deadline` exige `entry_confirmed_at`

**Objetivo**: no emitir el conteo de salida en una entrada sin consolidar.
**Trazabilidad**: RF-46.4.5 · `contracts.md` §3.3.
**Archivos**: `api/src/Http/Controllers/RoomLiveController.php`,
`api/src/Http/Controllers/EventStreamController.php`
**Contenido**:
- [x] Añadir a la guarda de `exit_deadline`: `active_stay.entry_confirmed_at` no nulo.
- [x] Documentar la precondición en `contracts.md` §3.3.

**Criterio de aceptación**: `/live` devuelve `exit_deadline=null` con entrada sin confirmar;
activo tras consolidar + ABSENT.
**Test propio**: HTTP (BLOCK 34).

### TSK-F42-05: Tests JS/PHP y BLOCK 34

**Objetivo**: cobertura acumulada de la fase.
**Trazabilidad**: RF-46.4 · `design.md` §5.
**Archivos**: `api/tests/Unit/choreography.test.js`, `api/tests/Unit/IotSessionServiceTest.php`,
`api/bin/run-tests.sh`
**Contenido**:
- [x] T-w1…T-w7 en `choreography.test.js` (ventana, expiración, rearme, presencia tardía).
- [x] Casos F42 en `IotSessionServiceTest.php` (dentro/fuera de gap, puerta abierta).
- [x] BLOCK 34 en el runner: `exit_deadline` nulo sin confirmar, consolidación por PRESENT
      tardío, `exit_deadline` activo tras confirmar.

**Criterio de aceptación**: BLOCK 1 y BLOCK 34 en verde.
**Test propio**: unitario + HTTP.

### TSK-F42-06: Specs y regresión

**Objetivo**: cerrar la fase con documentación y regresión completa.
**Trazabilidad**: AGENTS.md.
**Archivos**: `.specs/specs/{requirements,design,contracts,tasks}.md`, `AGENTS.md`,
`api/logs/test-results.log`.
**Contenido**:
- [x] RF-46.4 y RF-49.2.3; `design.md` §5; `contracts.md` §3.3; esta sección.
- [x] `bash bin/run-tests.sh` → 0 failures y log actualizado (247 passed, 0 failed, 7 skipped).
- [x] Añadir la fila F42/BLOCK 34 a la tabla de fases de `AGENTS.md`.

**Criterio de aceptación**: runner con 0 failures; AGENTS.md y log actualizados.
**Test propio**: regresión completa.

### Tabla resumen de tareas F42

| TSK | Título | RF | Archivos principales | Test |
|-----|--------|----|----------------------|------|
| F42-01 | `deriveChoreography()` `VERIFICANDO_ENTRADA` | RF-46.4 | `choreography.js` | unit JS |
| F42-02 | Panel: umbral + `?` + conteo | RF-46.4/49.2 | `dashboard.html` | manual |
| F42-03 | Consolidación por presencia tardía | RF-46.4.2 | `IotSessionService.php` | unit PHP |
| F42-04 | `exit_deadline` exige `entry_confirmed_at` | RF-46.4.5 | `RoomLiveController.php`, `EventStreamController.php` | HTTP |
| F42-05 | Tests + BLOCK 34 | RF-46.4 | `choreography.test.js`, `IotSessionServiceTest.php`, `run-tests.sh` | unit + HTTP |
| F42-06 | Specs + regresión | — | `.specs/`, `AGENTS.md`, log | regresión |

**Número de BLOCK elegido**: **BLOCK 34** (último existente: BLOCK 33 — F41; se inserta antes del
`RESUMEN`).

---

## Riesgos de secuenciación detectados

1. **Tests existentes que fijan la semántica antigua** — `api/tests/Unit/ExitRuleEvaluatorTest.php`
   (T1b «door OPEN ⇒ no fire», T2/T3/T5, T6 dependiente de `DOOR_CLOSE_WINDOW_S=60`) quedará en
   rojo al cambiar `evaluate()`. Se resuelve en **TSK-F41-02** actualizando esos casos a la nueva
   semántica; hasta TSK-F41-08 BLOCK 1 tendrá fallos conocidos y acotados a ese fichero.
2. **Cambio de interfaz rompe fakes** — añadir métodos a `IotSessionRepositoryInterface` rompe
   los fakes de `AbsenceTimerTest.php`, `IotSessionServiceTest.php` y `ExitRuleEvaluatorTest.php`;
   añadir `lockActiveForRoom` a `StayRepositoryInterface` afecta además a
   `QrValidateServiceTest.php`, `DebtsServiceTest.php`, `StayStateMachineTest.php`,
   `QrIssueServiceTest.php`. **TSK-F41-04 debe actualizar todos los fakes en el mismo paso**;
   de lo contrario BLOCK 1 cae entero.
3. **Ventana RED entre F41a y F41d/F41e** — los tests de F41a quedan en rojo hasta sus
   implementaciones (F41-07/F41-08). Es el estado esperado en una fase abierta; no cerrar la fase
   (TSK-F41-19) hasta que BLOCK 1 esté 100 % verde.
4. **Dependencia F41-06 → F41-08** — `executeIfPending()` necesita la regla revisada; no se
   puede adelantar el worker sin la nueva semántica.
5. **Sin runner JS** — el poller y `deriveChoreography()` no se autodescubren; hay que añadir la
   invocación `node` explícita en BLOCK 33 (TSK-F41-12) o los tests JS no se ejecutarán.
6. **Datos vivos fuera de git** — `api/seeds/dev_api_keys.txt` no existe en el worktree
   (gitignored); los tests HTTP deben hacer `skip` explicativo si falta, y las claves se leen
   siempre del fichero (nunca hardcodeadas).
7. **Instancia única vs. entorno de desarrollo** — `stop-all.sh` mata procesos por patrón; debe
   acotarse a `bin/` y no tocar el servidor PHP (`php -S`) ni los tests.
8. **`FOR UPDATE` y `exit-scan`** — si TSK-F41-06 no elimina la escritura de sensores del worker,
   la concurrencia seguirá produciendo lost updates aunque F41-05 esté correcto.

---

# F44 — Tiempo real de sensores y presencia bajo demanda

**Trazabilidad**: RF-50, RF-51, RF-52 · design.md §13 · contracts.md Anexo F44
**Bloque runner**: BLOCK 35

## F44a: Consumer Pulsar (RF-50)

### TSK-F44-01: Instancia única (systemd dueño)
- **Cambio**: `start-all.sh` reinicia `cerraduras-pulsar-consumer` en vez de lanzar wrapper;
  `stop-all.sh` lo detiene con `systemctl stop` y no lo mata por patrón/cwd.
- **Test propio**: `systemctl is-active` + `system-status.pulsar-consumer.instances == 1`.

### TSK-F44-02: Devices dinámicos + resync
- **Cambio**: `api/bin/tuya-pulsar-consumer/index.js` — `parseDeviceIds()`, `loadKnownDevices()`,
  `isKnownDevice()`, `buildStatusPayload()`, `resyncKnownDevices()`; `require.main` guard y exports.
- **Test propio**: `tests/Unit/tuya-pulsar-consumer.test.js`.

## F44b: Poller de presencia (RF-51)

### TSK-F44-03: Ventanas configurables y muestreo inmediato
- **Cambio**: `api/bin/tuya-presence-poller.js` — `resolveEntryWindowMs()`, `resolveExitCheckMs()`,
  throttle 2 s, `lastTuyaCallAt=0` al abrir ventana.
- **Test propio**: `tests/Unit/presence-poller-gate.test.js` (casos F44).

### TSK-F44-04: Migración y `/live`
- **Cambio**: `migrations/0109_presence_entry_window.sql`; `RoomLiveController` expone
  `entry_window_seconds` y `exit_check_seconds`.
- **Test propio**: BLOCK 35 (`/live` campos nuevos).

## F44c: Semántica de presencia (RF-52)

### TSK-F44-05: Eliminar `far_detection ≤ 1 → ABSENT`
- **Cambio**: `tuya-presence-poller.js` (efectivo por `presence_state`), comentario en
  `TuyaSensorIngress.php`.
- **Test propio**: `tests/Unit/TuyaPresenceMoveTest.php` (T6a/T6b).

## F44d: Panel SSE (RF-50.4)

### TSK-F44-06: Reconexión tras cierre
- **Cambio**: `dashboard.html` — `scheduleSseReconnect()` con backoff; reset en `connected`.
- **Test propio**: BLOCK 35 (SSE `connected` + `ping`).

## F44e: Calibración (RF-52.3)

### TSK-F44-07: Calibrar PROTO2 a rango corto
- **Cambio**: `POST /dashboard-api/presence-calibrate/set {room_id:12, far_detection:150, sensitivity:10}`
  (el 24G V3 rechaza 75 cm; mínimo efectivo 150 cm, RF-52.3.3).
- **Test propio**: BLOCK 35 (read-back `GET status`).

## F44g: Salida fiable y prueba de paseo (RF-51.1.6 / RF-52.4)

### TSK-F44-09: Ciclo de salida no detiene el muestreo
- **Cambio**: `api/bin/tuya-presence-poller.js` — nueva función pura `pendingExitVerification(live, now)`
  (ciclo acreditado `last_open_at >= entry_confirmed_at` + `last_close_at >= last_open_at` dentro de
  `exit_check_seconds`); se excluye del stop `inside` de `shouldCapture()`; se exporta para tests.
- **Test propio**: `tests/Unit/presence-poller-gate.test.js` (BLOCK 33) — regresión del caso
  "ciclo de salida + PRESENT + CLOSED → capture".

### TSK-F44-10: Modo prueba de paseo
- **Cambio**: `api/public/dashboard.html` — bloque guiado en `#cal-modal` (límite → alejamiento →
  recomendación) y función pura `suggestFarAction(readings, caps)`; reutiliza
  `presence-calibrate/status|set` con `persist:false` y respeta el cooldown de cuota.
- **Test propio**: `tests/Unit/cal-walktest.test.js` (recomendación) + BLOCK 35.

## F44f: Cierre

### TSK-F44-08: BLOCK 35 y regresión
- **Cambio**: `bin/run-tests.sh` (BLOCK 35), `AGENTS.md` (tabla + sección F44).
- **Test propio**: `bash bin/run-tests.sh` con 0 failures.

## Tabla resumen

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F44-01 | Instancia única consumer | RF-50.2 | `start-all.sh`, `stop-all.sh` | system-status |
| F44-02 | Consumer dinámico + resync | RF-50.1/50.3 | `bin/tuya-pulsar-consumer/index.js` | unit JS |
| F44-03 | Ventanas + muestreo inmediato | RF-51.1/51.2 | `bin/tuya-presence-poller.js` | unit JS |
| F44-04 | Migración 0109 + `/live` | RF-51.3 | `migrations/0109_*`, `RoomLiveController.php` | BLOCK 35 |
| F44-05 | Semántica presencia | RF-52.1/52.2 | poller, ingress | unit PHP |
| F44-06 | SSE reconnect | RF-50.4 | `public/dashboard.html` | BLOCK 35 |
| F44-07 | Calibrar PROTO2 | RF-52.3 | datos/dispositivo | BLOCK 35 |
| F44-08 | BLOCK 35 + regresión | — | `bin/run-tests.sh`, `AGENTS.md` | regresión |
| F44-09 | Ciclo de salida no detiene muestreo | RF-51.1.6 | `bin/tuya-presence-poller.js` | unit JS (BLOCK 33) |
| F44-10 | Modo prueba de paseo | RF-52.4 | `public/dashboard.html` | unit JS + BLOCK 35 |

---

# Fase 47 — Diagnóstico de latencia, robustez de recepción Tuya y arranque consistente

## F47a: Arranque consistente (RF-55)

### TSK-F47-01: Alinear pool de workers y verificar
- **Cambio**: `start-all.sh` — fallback manual del API a `PHP_CLI_SERVER_WORKERS=16` (mismo
  valor que `cerraduras-api.service`), comentario de acoplamiento con F46 y comprobación
  post-arranque del número de procesos `php -S 0.0.0.0:8080` (avisa, no aborta).
- **Test propio**: arranque manual + `pgrep -fc "php -S 0.0.0.0:8080"` == 16.

## F47b: Sonda de latencia sin cuota (RF-53)

### TSK-F47-02: `bin/presence-latency-probe.js`
- **Cambio**: nuevo script Node (sin deps nuevas) que cruza SSE, `presence_events`/
  `access_events` y marcas físicas; exporta funciones puras (`parseMarker`, `formatDelta`)
  para tests. No realiza llamadas a Tuya.
- **Test propio**: `tests/Unit/latency-probe.test.js` (parseo de marcas y deltas).

### TSK-F47-03: Runbook de prueba presencial
- **Cambio**: `docs/ops.md` — protocolo de marcas (`PUERTA_ABRE`, `DELANTE_SENSOR`,
  `QUIETO`, `ALEJO`), uso de la sonda y del sensor de puerta como control.
- **Test propio**: ejecución real durante la prueba (evidencia en informe).

## F47c: Robustez del consumer (RF-54)

### TSK-F47-04: Reconexión, resync por hueco y watchdog
- **Cambio**: `bin/tuya-pulsar-consumer/index.js` — base de reconexión 1 s; `disconnectedAt`
  y resync por hueco real; watchdog de silencio con devices rastreados; log de latencia
  `recv - tuya_t`; fichero `run/pulsar-consumer-status.json`. Funciones puras exportadas
  (`shouldResync`, `silenceExceeded`).
- **Test propio**: ampliar `tests/Unit/tuya-pulsar-consumer.test.js`.

### TSK-F47-05: Estado del consumer en `system-status`
- **Cambio**: `public/index.php` — campos **aditivos** en `pulsar-consumer`
  (`ws_connected`, `ws_silent`, `status_reason`) a partir del fichero de estado.
  **No** se alteran `healthy`/`degraded` (contrato F41 §5: `healthy === (instances === expected)`).
- **Test propio**: BLOCK 36 del runner (`system-status` con `healthy`).

## F47d: Latencia de puerta (RF-56)

### TSK-F47-06: Instrumentar `scan→post` en firmware
- **Cambio**: `docs/esp32-qr-reader/scanner-relay-prod-12v-robusto-lowpower.ino` — registrar
  el instante de encolado del QR y log `[QR] Encolado→POST: %lu ms`; conservar el log de
  validación. Sin cambios de TLS.
- **Test propio**: medición manual con monitor serie (antes/después).

### TSK-F47-07: Prioridad de QR en el bucle
- **Cambio**: mismo sketch — si `hasPending`, procesar el QR antes de iniciar
  health/heartbeat/announce (reordenación del `loop()`), sin reuso de TLS.
- **Test propio**: medición manual de `scan→post` y `postMs` con QR durante heartbeat.

## F47e: Cierre

### TSK-F47-08: Runner y regresión
- **Cambio**: `bin/run-tests.sh` (BLOCK 36), `AGENTS.md` (tabla + sección F47).
- **Test propio**: `bash bin/run-tests.sh` con 0 failures.

### TSK-F47-10: Keep-alive TLS en el firmware (RF-56.4)
- **Motivo**: el handshake TLS por petición costaba ~1,8 s (medido 2026-09-17,
  `Validación HTTP 2133 ms`; Apache `KeepAliveTimeout 5` forzaba conexión nueva).
- **Cambio**: `docs/esp32-qr-reader/scanner-relay-prod-12v-robusto-lowpower.ino` —
  `http.setReuse(httpReuseEnabled)` (ON) con salvaguardas: timeout de socket 4 s,
  reset de socket si hueco > 60 s, reintento único en el QR con conexión nueva,
  log `reuse=0/1`, y `noteHttpResult()` que desactiva el reuse tras 3 fallos.
- **Corrección clave**: `~HTTPClient()` llama `_client->stop()`; con objetos locales
  destruía el socket compartido tras cada petición (por eso `reuse=0`). Se usa una
  **sesión persistente** `apiHttpSession()` (static) referenciada por todos los
  call sites, de modo que el destructor no corre en runtime.
- **Servidor**: `KeepAliveTimeout 75` + `MaxKeepAliveRequests 1000` en el vhost
  `cerraduras.josue.ink-le-ssl.conf` (Apache, fuera del repo).
- **Test propio**: BLOCK 36.3 (grep de `noteHttpResult` y `setReuse(httpReuseEnabled)`)
  + medición en serie del `Validación HTTP (ms)` (objetivo ~100-250 ms).
- **Rollback**: reflashear el binario previo; revertir la línea de Apache.

### TSK-F47-09 (TEMP): Botonera de marcas en el panel
- **Motivo**: facilitar la prueba física sin SSH. **Herramienta temporal**.
- **Cambio**: `public/dashboard.html` — barra `#latency-marker-bar` bajo el croquis,
  visible solo con `?debug=1`, con botones `PUERTA_ABRE`, `DELANTE_SENSOR`, `QUIETO`,
  `ALEJO` y función `latencyMark()`; `public/index.php` — ruta temporal
  `POST /dashboard-api/latency-mark` (whitelist, append a `api/run/latency-marker`);
  el reset de habitación (`/dashboard-api/rooms/reset`) vacía el fichero.
- **Test propio**: BLOCK 36.4 (presencia + whitelist 200/400).
- **Reversión**: al terminar las pruebas, quitar la barra + JS + ruta temporal y el
  vaciado en `rooms/reset`. BLOCK 36.4 pasa a SKIP.

## Tabla resumen F47

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F47-01 | Alinear pool de workers + verificación | RF-55 | `start-all.sh` | arranque + pgrep |
| F47-02 | Sonda de latencia sin cuota | RF-53 | `bin/presence-latency-probe.js` | unit JS |
| F47-03 | Runbook prueba presencial | RF-53 | `docs/ops.md` | prueba real |
| F47-04 | Reconexión/resync/watchdog consumer | RF-54 | `bin/tuya-pulsar-consumer/index.js` | unit JS |
| F47-05 | Estado consumer en `system-status` | RF-54.4 | `public/index.php` | BLOCK 36 |
| F47-06 | Instrumentar `scan→post` firmware | RF-56.1 | sketch ESP32 | serie (manual) |
| F47-07 | Prioridad de QR en bucle | RF-56.2 | sketch ESP32 | serie (manual) |
| F47-08 | BLOCK 36 + regresión | — | `bin/run-tests.sh`, `AGENTS.md` | regresión |
| F47-09 (TEMP) | Botonera de marcas en el panel | RF-53.1.2 | `public/dashboard.html`, `public/index.php` | BLOCK 36.4 |
| F47-10 | Keep-alive TLS en firmware + Apache | RF-56.4 | sketch ESP32, vhost Apache | BLOCK 36.3 + serie |

---

# Fase 48 — Credibilidad de presencia por contexto (RF-57)

### TSK-F48-01: Decisión pura con contexto
- **Cambio**: `src/Domain/Presence/SensorEventDecision.php` — nuevo `NO_CONTEXT`,
  `presenceCredible()`, y `decide(..., $entryWindowActive, $stayActive)`.
- **Test propio**: `tests/Unit/SensorEventDecisionTest.php` (casos F48).

### TSK-F48-02: Contexto en el servicio (único escritor)
- **Cambio**: `src/Domain/Presence/IotSessionService.php` — `isEntryWindowActive()`,
  `resolveEntryWindowSeconds()`, `hasActiveStay()`; se pasan a `decide()`.
- **Test propio**: unit JS/PHP puros + regresión BLOCK 1.

### TSK-F48-04: `recent_presence` solo aplicados (bug)
- **Cambio**: `PresenceEventRepositoryInterface::listForRoom(..., bool $appliedOnly=false)`,
  `PresenceEventRepository` (`AND applied = 1`), `RoomLiveController` (true) y
  `EventStreamController::fetchRecentPresence` (`AND applied = 1`).
- **Test propio**: unit `IotSessionServiceTest`/`AbsenceTimerTest` (fakes compatibles) + regresión.

### TSK-F48-05: Apertura optimista en el panel (latencia percibida)
- **Cambio**: `public/dashboard.html` — `renderSensorSvg()` mantiene la puerta abierta
  desde el `OPEN` de acceso (`recent_events`) hasta el `CLOSED` del magneto o 12 s.
- **Test propio**: verificación manual + regresión.

### TSK-F48-03: Contrato y docs
- **Cambio**: `contracts.md` (`no_context` en `applied`/`discard_reason`),
  `requirements.md` (RF-57), `design.md` (§14.6), `docs/ops.md`.
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

## Tabla resumen F48

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F48-01 | Decisión pura de credibilidad | RF-57.1/57.2 | `SensorEventDecision.php` | unit PHP |
| F48-02 | Contexto en `IotSessionService` | RF-57.2/57.3 | `IotSessionService.php` | unit + regresión |
| F48-03 | Contrato y documentación | RF-57.3 | `contracts.md`, `design.md`, `ops.md` | regresión |
| F48-04 | `recent_presence` solo aplicados | RF-57.2.2 | `PresenceEventRepository.php`, `RoomLiveController.php`, `EventStreamController.php` | unit + regresión |
| F48-05 | Apertura optimista del panel | RF-57.5 | `public/dashboard.html` | manual + regresión |

---

# Fase 49 — Guarda de salida corta y desacople entrada/salida (Bug 1, RF-47.2.4/47.2.5)

**Motivo**: `gap_seconds` (override de sala) gobernaba a la vez la ventana de consolidación de
ENTRADA y la guarda de SALIDA; un override legacy de ~15 s retrasaba ~30 s la confirmación de
salida. Se desacoplan: ENTRADA = `entry_window_seconds` (90 s), SALIDA =
`exit_guard_seconds` (default 3 s).

### TSK-F49-01: Resolución pura de la guarda de salida
- **Cambio**: `src/Domain/Presence/ExitRuleEvaluator.php` — `DEFAULT_GUARD_SECONDS=3`,
  `resolveGuardSeconds(?int $roomOverride, ?int $globalOverride): int` (estática y pura);
  `resolveGapSeconds(Room)` se conserva por wiring pero devuelve la guarda de salida.
- **Test propio**: casos T16–T19 en `tests/Unit/ExitRuleEvaluatorTest.php`.

### TSK-F49-02: Ventana de entrada desacoplada
- **Cambio**: `src/Domain/Presence/IotSessionService.php` — `consolidateEntry(requireRecentClose)`
  usa `resolveEntryWindowSeconds($room)` (default 90 s), no la guarda de salida (evita la
  regresión de F42).
- **Test propio**: sección F42 en `tests/Unit/IotSessionServiceTest.php` (caso "fuera de ventana"
  avanzado a > 90 s).

### TSK-F49-03: Exponer `exit_guard_seconds` y usarlo en `exit_deadline`
- **Cambio**: `RoomLiveController.php` y `EventStreamController.php` — `exit_deadline` usa la
  guarda; campo aditivo `exit_guard_seconds`; `gap_seconds` y `entry_window_seconds` intactos.
- **Test propio**: regresión HTTP BLOCK (pendiente de bloque de fase).

### TSK-F49-04: Migración de overrides legacy
- **Cambio**: `migrations/0113_exit_absence_guard.sql` — limpia
  `rooms.presence_check_seconds >= 10` para no conservar la tolerancia antigua.
- **Test propio**: `bash bin/run-tests.sh` (pendiente de bloque de fase).

### TSK-F49-05: Configuración, contrato y documentación
- **Cambio**: `.env.example` (`EXIT_ABSENCE_GUARD_SECONDS=3`); `requirements.md` (RF-47.2.4/47.2.5,
  RF-46.4.1, RF-49.2.3); `design.md` (§3.1/§3.4/§4/§8.1); `contracts.md` (§3.3, anexo F44);
  `tasks.md`.
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

## Tabla resumen F49

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F49-01 | Resolución pura de la guarda | RF-47.2.4 | `ExitRuleEvaluator.php` | unit PHP |
| F49-02 | Ventana de entrada desacoplada | RF-47.2.5 | `IotSessionService.php` | unit PHP |
| F49-03 | Exponer `exit_guard_seconds` | RF-47.2.4 | `RoomLiveController.php`, `EventStreamController.php` | regresión |
| F49-04 | Migración de overrides legacy | RF-47.2.4 | `migrations/0113_exit_absence_guard.sql` | regresión |
| F49-05 | Config + contrato/docs | RF-47.2.4/47.2.5 | `.env.example`, specs | regresión |

---

# Fase 50 — Estado real del SWITCH por push y robustez del consumer Pulsar (RF-58)

**Motivo**: el panel no conocía el estado real de la luz (Bug 2) y el consumer reconectaba en
reposo por un watchdog demasiado corto (churn, Bug 5); además un push sin sala se perdía con
500 (N10). Se rastrea el SWITCH por push (sin cuota) y se endurece el consumer.

### TSK-F50-01: Consumer rastrea SWITCH sin cuota
- **Cambio**: `api/bin/tuya-pulsar-consumer/index.js` — `TRACKED_KINDS` incluye `SWITCH`;
  nuevo `RESYNC_KINDS` + `loadResyncDevices()`; `resyncKnownDevices()` itera solo
  `resyncDeviceIds`; reconciliación de ambas listas.
- **Test propio**: `tests/Unit/tuya-pulsar-consumer.test.js` (kinds).

### TSK-F50-02: Watchdog largo, pong y reintento DNS
- **Cambio**: mismo archivo — `CONSUMER_SILENCE_MS` default `900000`; `lastPongAt` +
  `pongAgeMs` + `last_pong_at` en el status; `scheduleReconnect()` compartido por `close` y
  `error` (guarda anti-dobles-timers), base 1 s / backoff actual.
- **Test propio**: `pongAgeMs` y backstop en el unit JS.

### TSK-F50-03: Ingress SWITCH + room_not_found
- **Cambio**: `api/src/Infrastructure/Gateways/Sensor/TuyaSensorIngress.php` —
  `extractSwitchState()`/`persistSwitchState()` (`switch`/`switch_1` case-insensitive →
  `meta_json.switch_state`/`switch_state_at`); no-op `room_not_found` cuando no hay sala.
- **Test propio**: `tests/Unit/TuyaSwitchIngressTest.php` (fake repo).

### TSK-F50-04: Webhook 202 ante sala ausente
- **Cambio**: `api/src/Http/Controllers/TuyaWebhookController.php` — `discard_reason` aditivo
  en el 202 de no-op; captura `NotFoundException` de `processEvent` → 202
  `{accepted:false, discard_reason:'room_not_found'}`; 500 solo para errores inesperados.
- **Test propio**: cubierto por el unit del ingress + regresión HTTP de la fase.

### TSK-F50-05: Exponer `state`/`state_at`
- **Cambio**: `RoomLiveController.php` y `EventStreamController::fetchSwitchState()` —
  campos aditivos `state` (`meta.switch_state ?? 'UNKNOWN'`) y `state_at`.
- **Test propio**: regresión `/live` (BLOCK de la fase).

### TSK-F50-06: Contratos y documentación
- **Cambio**: `contracts.md` (§3.5 `state`/`state_at`, §3.6 descartes no-op/202, §2 consumer,
  status `last_pong_at`); `requirements.md` (RF-58); `design.md` (§15).
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

## Tabla resumen F50

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F50-01 | Consumer rastrea SWITCH (sin cuota) | RF-58.1.1/58.1.2 | `bin/tuya-pulsar-consumer/index.js` | unit JS |
| F50-02 | Watchdog 15 min + pong + reintento DNS | RF-58.2 | `bin/tuya-pulsar-consumer/index.js` | unit JS |
| F50-03 | Ingress SWITCH + room_not_found | RF-58.1.3/58.3.1 | `TuyaSensorIngress.php` | unit PHP |
| F50-04 | Webhook 202 ante sala ausente | RF-58.3.2 | `TuyaWebhookController.php` | regresión |
| F50-05 | Exponer `state`/`state_at` | RF-58.1.4 | `RoomLiveController.php`, `EventStreamController.php` | regresión |
| F50-06 | Contrato, requisitos y diseño | RF-58 | `contracts.md`, `requirements.md`, `design.md` | regresión |

---

# Fase 51 — Ciclo de vida del QR de huésped: llegada + estancia (Bug 4, RF-59)

**Motivo**: el QR se sellaba con `room_type.qr_usage_window_minutes` desde la emisión; quien
llegaba tarde no podía entrar y el token HMAC no se puede re-firmar. Se definen dos ventanas:
llegada (global) y uso (duración de la estancia, multi-uso).

### TSK-F51-01: Migración `0114_qr_arrival_window.sql`
- **Cambio**: `qr_credentials` += `first_used_at DATETIME(3) NULL`, `valid_until DATETIME(3) NULL`
  (`ADD COLUMN IF NOT EXISTS`); backfill idempotente `first_used_at=consumed_at`,
  `valid_until=consumed_at + INTERVAL stays.duracion_minutos MINUTE`.
- **Test propio**: regresión (BLOCK de la fase) + `php -l` no aplica (SQL).

### TSK-F51-02: Lógica pura `QrWindows`
- **Cambio**: nuevo `api/src/Domain/Qr/QrWindows.php` (`evaluate`, `arrivalDeadline`,
  `usageDeadline`).
- **Test propio**: `tests/Unit/QrArrivalWindowTest.php`.

### TSK-F51-03: Modelo + repositorio
- **Cambio**: `QrCredential` (`firstUsedAt`, `validUntil`);
  `QrCredentialRepositoryInterface::markFirstUse()`; `QrCredentialRepository::markFirstUse()` +
  hidratación de `first_used_at`/`valid_until`.
- **Test propio**: `tests/Unit/QrValidateServiceTest.php` (fake con `markFirstUse`).

### TSK-F51-04: Emisión unificada
- **Cambio**: `QrIssueService` y `QrTestController::create/doCreate` sellan `exp`:
  F205 — con `QR_ARRIVAL_WINDOW_MINUTES <= 0` (default 0, llegada ilimitada) usan
  `iat + QrWindows::TOKEN_EXP_FALLBACK_SECONDS` (10 años) y persisten `expires_at = NULL` y la
  respuesta devuelve `expires_at: null`; con ventana finita mantienen
  `exp = iat + (QR_ARRIVAL_WINDOW_MINUTES + duracion) * 60`. `RoomType::qrUsageWindowMinutes`
  documentado como deprecado; `api/.env.example` += `QR_ARRIVAL_WINDOW_MINUTES=0`.
  (`api/bin/make-reservation-qr` emite vía `POST /api/v1/qr`: sin cálculo local que cambiar.)
- **Test propio**: `tests/Unit/QrIssueServiceTest.php` (`exp - iat == 4500`).

### TSK-F51-05: Validación por ventanas
- **Cambio**: `QrValidateService` — carga el `Stay` en el paso 4, sustituye el bloque
  consumed/S11 por `QrWindows::evaluate`; `qr_expired {window:arrival|usage}`; reclamo atómico
  `markFirstUse` al final; reentrada sin exigir `OCCUPIED` por la marca de uso.
- **Test propio**: `tests/Unit/QrValidateServiceTest.php` (4 casos + primer uso + reentrada).

### TSK-F51-06: Panel (`qr_status`)
- **Cambio**: `RoomLiveController::fetchQrStatus` y `EventStreamController::fetchQrStatus` —
  `expired` por ventanas; campos aditivos `first_used_at`, `valid_until`, `arrival_deadline`,
  `in_use`.
- **Test propio**: regresión `/live` + SSE (BLOCK de la fase).

### TSK-F51-07: Specs y contrato
- **Cambio**: `requirements.md` (RF-59), `design.md` (§16), `contracts.md` (§F51),
  `tasks.md`.
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

### F205 — QR de huésped con llegada infinita (extensión de F51)
- `QR_ARRIVAL_WINDOW_MINUTES <= 0` (default 0) = llegada ilimitada; `QrWindows::arrivalDeadline`
  devuelve `null`, `evaluate()` devuelve `STATE_OK_UNUSED` sin consumir; `QrValidateService` no
  aplica el chequeo del `exp` centinela ni el de `expires_at` cuando es `NULL`; la ventana de uso
  sigue siendo `first_used_at + duracion_minutos`.
- Migración `0175_qr_expires_at_nullable.sql` (`qr_credentials.expires_at NULL`); panel muestra
  «Sin caducidad»; `qr_status.arrival_deadline = null`; `qr_text` reconstruido con `exp`
  centinela; tests unitarios F205 + BLOCK 126; specs y `AGENTS.md`.

## Tabla resumen F51

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F51-01 | Migración columnas + backfill | RF-59.4.2 | `migrations/0114_qr_arrival_window.sql` | regresión |
| F51-02 | Lógica pura de ventanas | RF-59.1/59.2 | `QrWindows.php` | unit PHP |
| F51-03 | Modelo + `markFirstUse` atómico | RF-59.2.4/59.4.1 | `QrCredential.php`, `QrCredentialRepository*.php` | unit PHP |
| F51-04 | Sello `exp` unificado | RF-59.3 | `QrIssueService.php`, `QrTestController.php`, `RoomType.php`, `.env.example` | unit PHP |
| F51-05 | Validación por ventanas | RF-59.1.2/59.2 | `QrValidateService.php` | unit PHP |
| F51-06 | `qr_status` aditivo | RF-59.5 | `RoomLiveController.php`, `EventStreamController.php` | regresión |
| F51-07 | Specs y contrato | RF-59 | `requirements/design/contracts/tasks.md` | regresión |

---

# Fase 52 — Cola muerta del outbox (N6, RF-60)

**Motivo**: los mensajes veneno (4xx de WS-VB6) quedaban `FAILED` para siempre y `health/deep`
los contaba en `outbox_failed`, dejando el sistema `degraded` de forma indefinida.

### TSK-F52-01: Migración del enum + reclasificación
- **Cambio**: `migrations/0115_outbox_dead_letter.sql` — `MODIFY status ENUM(...,'DEAD')` y
  `UPDATE ... SET status='DEAD' WHERE status='FAILED' AND attempts>=20 AND last_error LIKE
  '%client_error%'` (idempotente).
- **RF**: RF-60.1.1, RF-60.2.1, RF-60.2.2.
- **Test propio**: guarda de fuente en `tests/Unit/OutboxDeadLetterTest.php`.

### TSK-F52-02: Estados terminales en el repositorio
- **Cambio**: `OutboxVb6Repository::markPermanentlyFailed()` → `'DEAD'`;
  `markFailed()` → `nextAttempts >= 20 ? 'DEAD' : 'PENDING'`;
  `scheduleRetry()` → `status IN ('PENDING','FAILED','DEAD')`; docblocks.
- **RF**: RF-60.1.2, RF-60.1.3, RF-60.1.4, RF-60.3.2.
- **Test propio**: `tests/Unit/OutboxDeadLetterTest.php`.

### TSK-F52-03: Health diferenciado (`outbox_dead`)
- **Cambio**: `HealthController::deep` mantiene `outbox_failed` (degrada) y añade `outbox_dead`
  [`status`, `count`, `note`] sin tocar `$allOk`.
- **RF**: RF-60.4.1, RF-60.4.2, RF-60.4.3.
- **Test propio**: `tests/Unit/OutboxDeadLetterTest.php` (guarda de fuente).

### TSK-F52-04: Reintento manual y visibilidad
- **Cambio**: `AdminController::retryOutbox` documenta y confirma reencolado de cualquier estado
  (incluido `DEAD`); `listOutbox` añade `dead` al `summary`.
- **RF**: RF-60.3.1, RF-60.4.4.
- **Test propio**: regresión del contrato de admin (sin cambio de forma).

### TSK-F52-05: Specs y contrato
- **Cambio**: `requirements.md` (RF-60), `design.md` (§17), `contracts.md` (§2.1/§2.2), `tasks.md`.
- **RF**: RF-60.
- **Test propio**: `php api/tests/Unit/OutboxDeadLetterTest.php`.

## Tabla resumen F52

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F52-01 | Migración enum + reclasificación | RF-60.1.1/60.2 | `migrations/0115_outbox_dead_letter.sql` | unit PHP (guarda) |
| F52-02 | Estados terminales DEAD | RF-60.1.2/60.1.3/60.3.2 | `OutboxVb6Repository.php` | unit PHP (guarda) |
| F52-03 | `outbox_dead` en health | RF-60.4.1/60.4.2 | `HealthController.php` | unit PHP (guarda) |
| F52-04 | Reintento manual + summary | RF-60.3.1/60.4.4 | `AdminController.php` | unit PHP (guarda) |
| F52-05 | Specs y contrato | RF-60 | `requirements/design/contracts/tasks.md` | unit PHP |

---

# F53 — Panel: selector de habitación robusto (bugfix UX)

**Motivo**: en el panel (`/dashboard`) el desplegable de habitación no se abría
(Firefox/Safari escritorio). Diagnóstico: `fetchRooms()` corría cada 5 s y reconstruía los
`<option>` con `innerHTML=''`; la guarda de foco sólo se comprobaba **antes** del `await`, así
que una respuesta en vuelo cerraba/impedía el picker nativo. En algunos navegadores el click
enfoca el `<select>` pero no abre la lista (`showPicker()` sí). Los logs de `api.log` muestran
que el poll de `/dashboard-api/rooms` se detenía en seco al enfocar el selector mientras el
resto de polls seguían, confirmando el foco sobre el `<select>`.

### TSK-F53-01: Decisión pura + hardening de `fetchRooms`
- **Cambio**: nuevo `api/public/assets/room-selector.js` (UMD) con
  `shouldRebuildRoomOptions(...)`; `dashboard.html::fetchRooms` la usa y **re-comprueba tras el
  `await`** (foco o ventana `_roomPickerBusyUntil`); actualiza etiquetas **en sitio** cuando no
  cambian los ids; `_roomsSignature` sólo se fija tras un rebuild efectivo; el interval de 5 s
  también respeta la ventana de interacción.
- **Test propio**: `tests/Unit/room-selector.test.js` (16 casos).

### TSK-F53-02: Fallback del picker nativo (`showPicker`)
- **Cambio**: `wireRoomPicker()` en `dashboard.html` — en `#room-selector` y
  `#modal-room-select`, listeners `focusin/pointerdown/mousedown/touchstart` marcan la ventana
  de interacción; el listener `click` llama a `showPicker()` sólo si la lista no está ya
  abierta (`:open`), con try/catch para navegadores sin soporte `:open`.
- **Test propio**: verificación manual en Chromium/Firefox; cubierto también por la decisión
  pura de TSK-F53-01.

### TSK-F53-03: Runner y specs
- **Cambio**: `bin/run-tests.sh` añade el bloque JS `room-selector.test.js`; `tasks.md` (F53).
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

## Tabla resumen F53

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F53-01 | Decisión pura + hardening `fetchRooms` | UX panel | `assets/room-selector.js`, `dashboard.html` | unit JS |
| F53-02 | Fallback `showPicker` | UX panel | `dashboard.html` | manual + unit JS |
| F53-03 | Runner y specs | UX panel | `bin/run-tests.sh`, `tasks.md` | regresión |

---

# Fase 54 — Batería de aceptación E2E (BLOCK 42, RF-61)

**Motivo**: no existe una prueba integrada del ciclo de vida completo del huésped; los bloques
aislados pueden pasar con la integración rota.

**Sala de banco**: PROTO2 (`rooms.id=12`, pack `305`, RPI `a0e549858428`); `SIMULATED_MODE=false`
exige `simulated_override=1` para `/sim/*` y el lock simulado.

### TSK-F54-01: Specs y contrato
- **Cambio**: `requirements.md` (RF-61), `design.md` (§18), `contracts.md` (Fase 54), `tasks.md`.
- **RF**: RF-61.1, RF-61.5.
- **Test propio**: revisión de que no hay cambios de contrato de API (solo test).

### TSK-F54-02: Preflight, normalización y restauración de PROTO2
- **Cambio**: en `bin/run-tests.sh`, cabecera de `BLOCK 42`: gating de SERVER_UP/claves/BD/RPI;
  guardado `E2E_SAVE_*`; `_e2e_normalize` (cierre de stays, limpieza IoT/presence,
  `simulated_override=1`, `presence_check_seconds=5`, `FREE`); `POST /dashboard-api/rooms/reset`;
  `_e2e_cleanup`.
- **RF**: RF-61.3.1, RF-61.3.2, RF-61.4.1, RF-61.4.2.
- **Test propio**: el propio bloque (SKIP en precondición insuficiente).

### TSK-F54-03: Emisión y validación de QR (S1–S4)
- **Cambio**: `POST /api/v1/qr` (captura `stay_id`/`jti`/`qr_text`), aserciones `/live` RESERVED,
  `POST /api/v1/qr/validate` (device_id del RPI del pack), aserciones `/live` OCCUPIED y BD
  (`first_used_at`).
- **RF**: RF-61.1.2, RF-61.1.3, RF-61.3.3, RF-61.2.2.
- **Test propio**: pasos S1–S4 de BLOCK 42.

### TSK-F54-04: Entrada, salida y confirmación (S5–S9)
- **Cambio**: ciclo `/sim/*` de entrada (PRESENT/OPEN/CLOSED) y de salida (OPEN/CLOSED/ABSENT);
  aserciones de `entry_confirmed_at` y `exit_deadline`; reutilización/arranque de `exit-scan` y
  sondeo de `EXITED`/sala `FREE`/`AUTO_LOCK`.
- **RF**: RF-61.1.2, RF-61.2.1, RF-61.2.3, RF-61.3.4.
- **Test propio**: pasos S5–S9 de BLOCK 42.

### TSK-F54-05: Cierre de estancia, overstay y cleanup (S10–S12)
- **Cambio**: `POST /stays/{id}/close` (`stay.closed`), `GET /stays/{id}/overstay` (lectura),
  `_e2e_cleanup` + verificación de PROTO2 en `FREE`.
- **RF**: RF-61.1.2, RF-61.4.2, RF-61.4.4, RF-61.6.2.
- **Test propio**: pasos S10–S12 de BLOCK 42.

### TSK-F54-06: Registro en AGENTS.md
- **Cambio**: fila `F54 — Batería de aceptación E2E | BLOCK 42` en la tabla de fases del runner.
- **RF**: RF-61.5.1.
- **Test propio**: —

## Tabla resumen F54

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F54-01 | Specs y contrato | RF-61.1/61.5 | `requirements/design/contracts/tasks.md` | revisión (sin cambio de API) |
| F54-02 | Preflight + normalize/restore PROTO2 | RF-61.3/61.4 | `api/bin/run-tests.sh` | BLOCK 42 (SKIP si falta precondición) |
| F54-03 | QR: emisión + validación (S1–S4) | RF-61.1/61.2/61.3 | `api/bin/run-tests.sh` | BLOCK 42 |
| F54-04 | Entrada/salida/confirmación (S5–S9) | RF-61.1/61.2/61.3 | `api/bin/run-tests.sh` | BLOCK 42 |
| F54-05 | Cierre, overstay y cleanup (S10–S12) | RF-61.1/61.4 | `api/bin/run-tests.sh` | BLOCK 42 |
| F54-06 | Registro en tabla de fases | RF-61.5 | `AGENTS.md` | — |

---

# Fase 55 — Panel de aceptación manual `/pruebas` (RF-62)

**Motivo**: las pruebas con hardware real deben ejecutarse a mano y dejar traza comparable hasta
que todo quede en verde.

### TSK-F55-01: Specs y contrato
- **Cambio**: `requirements.md` (RF-62), `design.md` (§19), `contracts.md` (F55), `tasks.md`, `AGENTS.md`.
- **RF**: RF-62.1, RF-62.5.
- **Test propio**: revisión de rutas aditivas.

### TSK-F55-02: Catálogo + lógica pura
- **Cambio**: `public/assets/acceptance-tests.json` (53 pruebas), `public/assets/acceptance-logic.js` (UMD),
  `tests/Unit/acceptance-logic.test.js`.
- **RF**: RF-62.1.2, RF-62.2.1, RF-62.3.2, RF-62.5.3.
- **Test propio**: `node tests/Unit/acceptance-logic.test.js` (BLOCK 1/43).

### TSK-F55-03: Página y controlador
- **Cambio**: `public/pruebas.html`, `public/assets/acceptance-app.js` (marcado, navegación,
  captura, autosave, corridas, export, banner verde).
- **RF**: RF-62.2, RF-62.3, RF-62.4.4.
- **Test propio**: `GET /pruebas` 200 + prueba manual.

### TSK-F55-04: Rutas y persistencia
- **Cambio**: `public/index.php` — `GET /pruebas` y `dashboard-api/acceptance/{save,list,get,delete}`
  con whitelist de `run_id` y escritura atómica en `api/run/acceptance/`.
- **RF**: RF-62.1.1, RF-62.4.1, RF-62.4.2, RF-62.4.3.
- **Test propio**: `BLOCK 43`.

### TSK-F55-05: Runner
- **Cambio**: `bin/run-tests.sh` — `BLOCK 43` (lógica JS, catálogo, endpoints save/get/list/delete,
  run_id inseguro → 400, 404).
- **RF**: RF-62.5.2.
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

### TSK-F55-06: Registro en AGENTS.md
- **Cambio**: fila `F55 — Panel de aceptación manual | BLOCK 43`.
- **RF**: RF-62.1.
- **Test propio**: —

## Tabla resumen F55

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F55-01 | Specs y contrato | RF-62.1/62.5 | `requirements/design/contracts/tasks.md`, `AGENTS.md` | revisión |
| F55-02 | Catálogo + lógica pura | RF-62.1.2/62.2.1/62.3.2 | `assets/acceptance-tests.json`, `assets/acceptance-logic.js`, `tests/Unit/acceptance-logic.test.js` | unit JS |
| F55-03 | Página + controlador | RF-62.2/62.3/62.4.4 | `public/pruebas.html`, `assets/acceptance-app.js` | `GET /pruebas` + manual |
| F55-04 | Rutas + persistencia | RF-62.1.1/62.4 | `public/index.php` | BLOCK 43 |
| F55-05 | Runner | RF-62.5.2 | `bin/run-tests.sh` | regresión |
| F55-06 | Registro AGENTS.md | RF-62.1 | `AGENTS.md` | — |

---

# Fase 56 — La puerta del croquis sigue al sensor físico (RF-63)

**Motivo**: al escanear el QR, el panel abría la puerta del croquis con el comando al relé
(`access_events` `OPEN` OK), 5–7 s antes de la apertura física. F48-05 (RF-57.5) queda revocado.

### TSK-F56-01: Specs y trazabilidad
- **Cambio**: `requirements.md` (RF-63, RF-57.5.1 superseded), `design.md` §20,
  `contracts.md` (sin cambios de contrato), `tasks.md`, `AGENTS.md`.
- **RF**: RF-63.1/63.2/63.3.
- **Test propio**: revisión + regresión.

### TSK-F56-02: Regla pura de puerta visual
- **Cambio**: `public/assets/choreography.js` — `resolveDoorOpen(doorState, pulseUntilMs, nowMs)`
  (aditiva; el comando del relé no es entrada de la función).
- **RF**: RF-63.2.1, RF-63.3.2.
- **Test propio**: casos F56 en `tests/Unit/choreography.test.js`.

### TSK-F56-03: Panel sin apertura optimista
- **Cambio**: `public/dashboard.html` — `renderSensorSvg()` elimina `optimisticOpen`
  (`latestAccessOpenMs`/`latestDoorClosedMs`) y calcula la puerta con `resolveDoorOpen`
  (fallback inline si el asset está cacheado); se conserva el pulso `PROXIMITY` y el pestillo
  verde de `QR_OK`; texto de fase de `QR_OK` ajustado.
- **RF**: RF-63.1.1, RF-63.1.2, RF-63.2.2.
- **Test propio**: unit JS (BLOCK 33) + verificación manual en `/dashboard`.

### TSK-F56-04: Criterio de aceptación manual
- **Cambio**: `public/assets/acceptance-tests.json` — P20 actualizada: pestillo verde y puerta
  cerrada hasta la apertura física; la puerta del croquis abre al abrirla de verdad.
- **RF**: RF-63.1.1, RF-63.2.1.
- **Test propio**: verificación manual (P19–P23) + regresión.

## Tabla resumen F56

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F56-01 | Specs y trazabilidad | RF-63.1/63.2/63.3 | `requirements/design/contracts/tasks.md`, `AGENTS.md` | revisión |
| F56-02 | Regla pura `resolveDoorOpen` | RF-63.2.1/63.3.2 | `assets/choreography.js` | unit JS |
| F56-03 | Panel sin apertura optimista | RF-63.1/63.2 | `public/dashboard.html` | unit JS + manual |
| F56-04 | Criterio de aceptación manual | RF-63.1/63.2 | `assets/acceptance-tests.json` | manual + regresión |

---

# Fase 57 — Verificación de salida visible y coherente (RF-64)

**Motivo**: al cerrar la puerta tras una salida, el panel se quedaba 4–5 s sin timer y saltaba
de dentro a verificando/fuera. El conteo de salida exigía `exit_deadline` (solo con `ABSENT`) y
la ventana interna (6 s) no cubría la cadencia del radar (4–8 s) ni su ausencia (13–40 s).

### TSK-F57-01: Specs y trazabilidad
- **Cambio**: `requirements.md` (RF-64; RF-49.2.3 extendido), `design.md` (§5.2, §5.3, §6.2,
  §21), `contracts.md` (sin cambios de API), `tasks.md`, `AGENTS.md`.
- **RF**: RF-64.1–64.4.
- **Test propio**: revisión + regresión.

### TSK-F57-02: Ventana de verificación de salida (pura)
- **Cambio**: `public/assets/choreography.js` — `DEFAULT_EXIT_VERIFY_SECONDS = 20`,
  `max(20, exit_guard + 3)`; episodio `exitVerifyUntil`; T11 siempre `VERIFICANDO`; T13 espera
  la ventana completa; T13b al agotar → `DENTRO`; T14 deadline del backend manda; reapertura
  re-arma la ventana.
- **RF**: RF-64.1, RF-64.2, RF-64.3.1.
- **Test propio**: casos F57 en `tests/Unit/choreography.test.js` (BLOCK 33).

### TSK-F57-03: Timer visible en el panel
- **Cambio**: `public/dashboard.html` — `updateCountdown()` pinta el timer en
  `VERIFICANDO_PRESENCIA` con cualquier `presence_state`, anclado a `exitVerifyUntil`; con
  `exit_deadline` usa el deadline; arco con la ventana real; etiqueta `ventana salida`; al
  llegar a 0 → `resyncLive()`. La rama de entrada no se toca.
- **RF**: RF-64.1.2, RF-64.2, RF-64.3.2.
- **Test propio**: unit JS (BLOCK 33) + verificación manual en `/dashboard`.

### TSK-F57-04: Criterio de aceptación manual
- **Cambio**: `public/assets/acceptance-tests.json` — P35 actualizada: `?` + timer visible
  durante la verificación de salida (20 s / deadline real).
- **RF**: RF-64.1.2, RF-64.3.
- **Test propio**: verificación manual (P34–P37) + regresión.

### TSK-F57-05: Diagnóstico de latencia de la puerta (si procede)
- **Cambio**: ninguno (protocolo en `design.md` §21.4). Medir con `?debug=1` el `door age` al
  cerrar; cruzar con `presence_events.received_at − occurred_at` y `[LAT] recv-tuya_t`. Si el
  retardo es de Tuya (físico→cloud), documentar y decidir fase aparte.
- **RF**: RF-64.4.1.
- **Test propio**: evidencia en la corrida de aceptación.

## Tabla resumen F57

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F57-01 | Specs y trazabilidad | RF-64.1/64.2/64.3/64.4 | `requirements/design/contracts/tasks.md`, `AGENTS.md` | revisión |
| F57-02 | Ventana de salida pura | RF-64.1/64.2/64.3.1 | `assets/choreography.js` | unit JS |
| F57-03 | Timer visible en el panel | RF-64.1.2/64.2/64.3.2 | `public/dashboard.html` | unit JS + manual |
| F57-04 | Criterio de aceptación manual | RF-64.1.2/64.3 | `assets/acceptance-tests.json` | manual + regresión |
| F57-05 | Diagnóstico latencia puerta | RF-64.4.1 | `design.md` §21.4 | evidencia manual |

---

# Fase 58 — Orden por milisegundos de los eventos de sensor (RF-65)

**Motivo**: OPEN+CLOSED del mismo segundo podían aplicarse invertidos (el sello de Tuya se
truncaba a segundos y la decisión comparaba a segundos), dejando la puerta abierta en el croquis
3–5 s tras un cierre físico. Evidencia: 18 casos históricos `last_close_at == last_open_at` en
un OPEN aplicado tras un CLOSED del mismo segundo.

### TSK-F58-01: Specs y trazabilidad
- **Cambio**: `requirements.md` (RF-65, RF-44.1.4), `design.md` (§2.1, §2.4, §22),
  `contracts.md` (precisión de `occurred_at`), `tasks.md`, `AGENTS.md`.
- **RF**: RF-65.1/65.2/65.3.
- **Test propio**: revisión + regresión.

### TSK-F58-02: Sello del dispositivo con ms
- **Cambio**: `src/Infrastructure/Gateways/Sensor/TuyaSensorIngress.php` — `tsToIso()` conserva
  ms (`Y-m-d\TH:i:s.v\Z`) con fallback a segundos (10 dígitos).
- **RF**: RF-65.1.1.
- **Test propio**: `tests/Unit/TuyaSensorIngressTest.php` (nuevo).

### TSK-F58-03: Decisión y parsers en ms
- **Cambio**: `src/Domain/Presence/SensorEventDecision.php` (`toEpoch` en ms; `fingerprint`
  floors a segundo), `IotSessionService::isoToMysqlUtc()`,
  `PresenceEventRepository::toMysqlUtc()` (aceptan fracción).
- **RF**: RF-65.2.1/65.2.2/65.2.3.
- **Test propio**: casos F58 en `tests/Unit/SensorEventDecisionTest.php` (BLOCK 1) +
  `IotSessionServiceTest.php`.

### TSK-F58-04: Regresión de llegada invertida
- **Cambio**: `bin/run-tests.sh` — caso en `BLOCK 33`: CLOSED `.900` antes de OPEN `.100` del
  mismo segundo → gana CLOSED y el OPEN queda `applied=0/stale`; y el caso ascendente legítimo.
- **RF**: RF-65.3.3.
- **Test propio**: `bash bin/run-tests.sh` 0 failures.

### TSK-F58-05: Verificación de campo
- **Cambio**: ninguno (protocolo en `design.md` §22.5): repetir apertura/cierre rápido y, si
  tardase, revisar `applied`/`discard_reason`/`meta.tuya_t`.
- **RF**: RF-65.3.1.
- **Test propio**: evidencia manual en la corrida de aceptación.

## Tabla resumen F58

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F58-01 | Specs y trazabilidad | RF-65.1/65.2/65.3 | `requirements/design/contracts/tasks.md`, `AGENTS.md` | revisión |
| F58-02 | Sello del dispositivo con ms | RF-65.1.1 | `TuyaSensorIngress.php` | unit PHP |
| F58-03 | Decisión y parsers en ms | RF-65.2 | `SensorEventDecision.php`, `IotSessionService.php`, `PresenceEventRepository.php` | unit PHP |
| F58-04 | Regresión de llegada invertida | RF-65.3.3 | `bin/run-tests.sh` (BLOCK 33) | regresión |
| F58-05 | Verificación de campo | RF-65.3.1 | `design.md` §22.5 | manual |

---

# Fase 59 — Un QR nuevo limpia el ciclo anterior (RF-66)

**Motivo**: tras una salida confirmada queda `cooldown_until` (+20 s) y estado IoT del ciclo
anterior; crear un QR nuevo (panel o real) sin resetear hacía que la coreografía mostrara
`ANTI_REENTRADA` (monigote dentro). Evidencia: `qr-test/create` a las 09:13:58 con cooldown
activo hasta 09:14:08; reproducción pura `cooldown=true → ANTI_REENTRADA (INSIDE)`.

### TSK-F59-01: Specs y trazabilidad
- **Cambio**: `requirements.md` (RF-66), `design.md` §23, `contracts.md` (semántica de
  creación/emisión), `tasks.md`, `AGENTS.md`.
- **RF**: RF-66.1/66.2/66.3.
- **Test propio**: revisión + regresión.

### TSK-F59-02: Limpieza compartida
- **Cambio**: `src/Domain/Rooms/RoomCycleResetterInterface.php` +
  `src/Domain/Rooms/RoomCycleResetter.php` (PDO): cooldown NULL + `iot_sessions` a UNKNOWN/null.
- **RF**: RF-66.1.1, RF-66.1.2, RF-66.3.2.
- **Test propio**: cobertura vía runner (BLOCK 19) + unit del servicio real.

### TSK-F59-03: Panel de pruebas
- **Cambio**: `QrTestController` — `doCreate()` limpia con el resetter; `create()` delega en
  `doCreate()` tras sus guardas; `reset()`/`roomsReset()` reutilizan el resetter.
- **RF**: RF-66.1.3.
- **Test propio**: `BLOCK 19` (create sucio → limpio) + regresión.

### TSK-F59-04: Emisión real
- **Cambio**: `QrIssueService::issue()` limpia antes de `insertReserved` (respetando
  `room_busy`); wiring en `public/index.php`.
- **RF**: RF-66.1.1/66.1.2.
- **Test propio**: `QrIssueServiceTest` (espía del resetter) + bloque de emisión del runner.

### TSK-F59-05: Panel UI
- **Cambio**: `public/dashboard.html` — `createTestQr()` usa `/dashboard-api/qr-test/reset`
  (reset+create) para que ambos botones garanticen el ciclo limpio.
- **RF**: RF-66.2.1.
- **Test propio**: verificación manual + regresión.

## Tabla resumen F59

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F59-01 | Specs y trazabilidad | RF-66.1/66.2/66.3 | `requirements/design/contracts/tasks.md`, `AGENTS.md` | revisión |
| F59-02 | Limpieza compartida | RF-66.1/66.3.2 | `Domain/Rooms/RoomCycleResetter*.php` | runner + unit |
| F59-03 | Panel de pruebas | RF-66.1.3 | `QrTestController.php` | BLOCK 19 |
| F59-04 | Emisión real | RF-66.1 | `QrIssueService.php`, `index.php` | unit + runner |
| F59-05 | Panel UI | RF-66.2.1 | `public/dashboard.html` | manual |

---

# Fase 60 — Tipo AlmacenBebidas, dispositivo CAMERA y pack (RF-67/68)

**Motivo**: base del almacén: tipo de habitación propio, kind `CAMERA` con subtipo de posición
(EXTERIOR/INTERIOR) y ventanas X/M del tipo.

### TSK-F60-01: Specs y trazabilidad
- **Cambio**: `requirements.md` (RF-67/68), `design.md` §24, `contracts.md` Fase 60, `tasks.md`.
- **RF**: RF-67, RF-68.
- **Test propio**: revisión.

### TSK-F60-02: Migración `0116_camera_device_kind.sql`
- **Cambio**: `devices.kind` ENUM + `CAMERA`; `devices.subtype VARCHAR(32) NULL AFTER kind`; índice
  `(kind, subtype)`.
- **RF**: RF-68.1, RF-68.2, RF-68.4.
- **Test propio**: consulta INFORMATION_SCHEMA / runner (BLOCK 44).

### TSK-F60-03: Migración `0117_roomtype_warehouse_windows.sql`
- **Cambio**: `room_types.warehouse_confirm_seconds` (40) y `warehouse_exterior_margin_seconds` (5).
- **RF**: RF-67.2.
- **Test propio**: validación de rangos (unit del RoomTypeService).

### TSK-F60-04: Dominio kind/subtype
- **Cambio**: `Device.php` (`KIND_CAMERA`, `allKinds`), `DeviceService::validateKind`/
  `validateSubtype`, whitelists de `subtype` en `DeviceRepository`/`DeviceService`/`DeviceController`.
- **RF**: RF-68.1/68.2/68.3.
- **Test propio**: `tests/Unit/DeviceCameraSubtypeTest.php`.

### TSK-F60-05: Migración `0120_warehouse_seed.sql`
- **Cambio**: seed tipo `ALMACEN_BEBIDAS` + pack `ALMACEN_BEBIDAS`; helper documentado (opcional)
  para crear la habitación y asignar el pack. Sin RTSP ni secretos.
- **RF**: RF-67.1/67.3/67.4.
- **Test propio**: runner (tipo y pack existen).

## Tabla resumen F60

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F60-01 | Specs y trazabilidad | RF-67/68 | `*.md` | revisión |
| F60-02 | Migración kind+subtype | RF-68.1/68.2/68.4 | `migrations/0116_*.sql` | BLOCK 44 |
| F60-03 | Migración ventanas de tipo | RF-67.2 | `migrations/0117_*.sql` | unit |
| F60-04 | Dominio kind/subtype | RF-68 | `Device.php`, `DeviceService.php`, `DeviceRepository.php` | unit |
| F60-05 | Seed tipo+pack | RF-67 | `migrations/0120_*.sql` | BLOCK 44 |

---

# Fase 61 — Gestión de cámaras y directo con go2rtc (RF-68/72)

**Motivo**: poder dar de alta cámaras (RTSP) y verlas en directo.

### TSK-F61-01: Instalación go2rtc + systemd
- **Cambio**: `bin/install-go2rtc.sh`, `/etc/go2rtc/go2rtc.yaml`,
  `deploy/systemd/cerraduras-go2rtc.service`; `GO2RTC_BASE_URL` en `.env.example`; arranque en
  `start-all.sh`.
- **RF**: RF-72.1.
- **Test propio**: `systemctl is-active cerraduras-go2rtc` + `GET :1984/api`.

### TSK-F61-02: Sincronización de streams
- **Cambio**: `bin/go2rtc-sync.php` (`PUT`/`DELETE /api/streams`), nombres
  `almacen_<room>_<position>`; sin log de URLs RTSP.
- **RF**: RF-72.3.
- **Test propio**: unit (construcción de nombre/opciones) + manual.

### TSK-F61-03: CRUD de cámaras `/almacen-api/cameras`
- **Cambio**: `WarehouseCameraController` (list/create/patch/delete/sync) + rutas en
  `public/index.php`; enmascarado de `rtsp_url` en listados públicos.
- **RF**: RF-68.3, RF-72.2, RF-74.5.
- **Test propio**: BLOCK 44 (crear/listar/editar/borrar).

### TSK-F61-04: Directo en el panel
- **Cambio**: mosaicos EXTERIOR/INTERIOR con `live_url` (go2rtc), carga bajo demanda y destrucción
  al cerrar; indicador de grabación.
- **RF**: RF-72.2/72.4.
- **Test propio**: verificación manual (aceptación).

## Tabla resumen F61

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F61-01 | go2rtc + systemd | RF-72.1 | `bin/install-go2rtc.sh`, unit systemd | manual |
| F61-02 | Sync de streams | RF-72.3 | `bin/go2rtc-sync.php` | unit + manual |
| F61-03 | CRUD cámaras | RF-72.2 | `WarehouseCameraController.php`, `index.php` | BLOCK 44 |
| F61-04 | Directo en panel | RF-72.2/72.4 | `public/almacen.html`, `assets/almacen.js` | manual |

---

# Fase 62 — Permisos rol + excepción por empleado (RF-69)

**Motivo**: conceder/denegar acceso al almacén a un rol o a un empleado concreto.

### TSK-F62-01: Migración `0118_worker_room_overrides.sql`
- **Cambio**: tabla de excepciones con UNIQUE(worker_id, room_type_id).
- **RF**: RF-69.2.
- **Test propio**: BLOCK 44.

### TSK-F62-02: `WarehouseAccessPolicy` (pura) + tests
- **Cambio**: `src/Domain/Workers/WarehouseAccessPolicy.php`; repositorio de overrides.
- **RF**: RF-69.1/69.3/69.6.
- **Test propio**: `tests/Unit/WarehouseAccessPolicyTest.php`.

### TSK-F62-03: Enforcement en la validación de QR
- **Cambio**: `WorkerQrService::validate()` usa la política antes de abrir; `WorkerService`
  delega; registro de visita `DENIED` (engancha con F63).
- **RF**: RF-69.4, RF-70.4.
- **Test propio**: `WorkerTest`/BLOCK 44 (rol allow + override DENY → 403).

### TSK-F62-04: Endpoints y UI de permisos
- **Cambio**: `/almacen-api/access` (GET) + `PUT .../role` + `PUT .../worker`; tabla/buscador en
  `almacen.html`.
- **RF**: RF-69.5, RF-74.5.
- **Test propio**: BLOCK 44 + manual.

## Tabla resumen F62

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F62-01 | Migración overrides | RF-69.2 | `migrations/0118_*.sql` | BLOCK 44 |
| F62-02 | Política pura | RF-69.1/69.3 | `Domain/Workers/WarehouseAccessPolicy.php` | unit |
| F62-03 | Enforcement QR | RF-69.4 | `WorkerQrService.php`, `WorkerService.php` | BLOCK 44 |
| F62-04 | API+UI permisos | RF-69.5 | `WarehouseAccessController.php`, panel | BLOCK 44 |

---

# Fase 63 — Visitas y motor de grabación (RF-70/71)

**Motivo**: decidir cuándo grabar cada cámara y documentar cada visita.

### TSK-F63-01: Migración `0119_warehouse_visits_recordings.sql`
- **Cambio**: `warehouse_visits`, `camera_recordings`, `warehouse_state` (+ índices).
- **RF**: RF-70.1/70.2, RF-73.1 (soporte).
- **Test propio**: BLOCK 44.

### TSK-F63-02: `WarehouseRecordingDecision` (pura) + tests
- **Cambio**: clase de decisión con la tabla de §27.2; acciones tipadas.
- **RF**: RF-71.1–71.8.
- **Test propio**: `tests/Unit/WarehouseRecordingDecisionTest.php` (casos A–D + límites).

### TSK-F63-03: `WarehouseRecordingService` + enganches
- **Cambio**: servicio transaccional (`FOR UPDATE` sobre `warehouse_state`); enganches en
  `WorkerQrService` (`QR_OK`) e `IotSessionService` post-commit (door/presence); filtra por tipo
  `ALMACEN_BEBIDAS`.
- **RF**: RF-70.4/70.5, RF-71.1–71.8.
- **Test propio**: `IotSessionServiceTest` (no-almacén intacto) + BLOCK 44 (NO_SHOW).

### TSK-F63-04: Endpoints de visitas
- **Cambio**: `/almacen-api/visits` y `/visits/{id}` con filtros y grabaciones.
- **RF**: RF-70.3, RF-74.5/74.6.
- **Test propio**: BLOCK 44.

## Tabla resumen F63

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F63-01 | Migración visits/recordings/state | RF-70.1/70.2 | `migrations/0119_*.sql` | BLOCK 44 |
| F63-02 | Motor puro | RF-71 | `Domain/Warehouse/WarehouseRecordingDecision.php` | unit |
| F63-03 | Servicio + hooks | RF-70/71 | `WarehouseRecordingService.php`, `WorkerQrService.php`, `IotSessionService.php` | unit + BLOCK 44 |
| F63-04 | Endpoints visitas | RF-70.3 | `WarehouseVisitController.php` | BLOCK 44 |

---

# Fase 64 — Recorder daemon y retención (RF-73)

**Motivo**: materializar el vídeo con ffmpeg y no llenar el disco en pruebas.

### TSK-F64-01: Daemon `warehouse-recorder`
- **Cambio**: `bin/warehouse-recorder.php` + `deploy/systemd/cerraduras-warehouse-recorder.service`;
  gestión en `start-all.sh`/`stop-all.sh`; reconciliación al arranque.
- **RF**: RF-73.1/73.2.
- **Test propio**: manual + `system-status` incluye el servicio.

### TSK-F64-02: Ciclo ffmpeg
- **Cambio**: `PENDING→RECORDING→SAVED|DISCARDED|FAILED`, `.tmp`+rename, poster JPEG, señales de
  parada/descarte.
- **RF**: RF-73.1/73.2.
- **Test propio**: con fichero/stream de prueba local (sin cámara real) en BLOCK 44.

### TSK-F64-03: Retención configurable
- **Cambio**: `bin/warehouse-retention.php`; `system_settings.warehouse.retention_days` (1 pruebas;
  0 = sin borrado).
- **RF**: RF-73.3.
- **Test propio**: unit/runner con ficheros viejos simulados.

### TSK-F64-04: Servido de clips
- **Cambio**: `/almacen-api/recordings/{id}/video|poster` con `Range`/`ETag`/anti-traversal.
- **RF**: RF-73.4.
- **Test propio**: BLOCK 44 (Range sobre MP4 de prueba).

## Tabla resumen F64

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F64-01 | Daemon recorder | RF-73.1/73.2 | `bin/warehouse-recorder.php`, unit systemd | manual |
| F64-02 | Ciclo ffmpeg | RF-73.1/73.2 | `bin/warehouse-recorder.php` | BLOCK 44 |
| F64-03 | Retención | RF-73.3 | `bin/warehouse-retention.php` | unit |
| F64-04 | Servido clips | RF-73.4 | `WarehouseRecordingController.php` | BLOCK 44 |

---

# Fase 65 — Panel `/almacen` (RF-74/75)

**Motivo**: una sola vista para ver y controlar el almacén.

### TSK-F65-01: Ruta + página + assets
- **Cambio**: `GET /almacen`, `public/almacen.html`, `public/assets/almacen.js` (una vista,
  responsiva, CSS embebido).
- **RF**: RF-74.1/74.4.
- **Test propio**: BLOCK 44 (`GET /almacen` 200 text/html).

### TSK-F65-02: Estado + SSE
- **Cambio**: `/almacen-api/state` + `AlmacenEventStreamController` (bypass middleware, ping 5 s,
  `max_lifetime` 60 s); reconexión/fallback en el cliente.
- **RF**: RF-74.2/74.3.
- **Test propio**: manual (SSE) + BLOCK 44 (`state`).

### TSK-F65-03: Visitas y reproducción
- **Cambio**: listado con filtros y reproducción conjunta entrada/salida (2×2) con `<video>`,
  poster y descarga.
- **RF**: RF-70.3, RF-74.6.
- **Test propio**: manual.

### TSK-F65-04: Permisos y controles
- **Cambio**: UI de permisos (rol/empleado) + abrir puerta + sincronizar cámaras + salud.
- **RF**: RF-69.5, RF-74.5, RF-75.3/75.8/75.9.
- **Test propio**: manual + BLOCK 44 (endpoints).

### TSK-F65-05: Backlog RF-75 (deseables)
- **Cambio**: registrar como backlog las mejoras (métricas, export CSV, snapshots, multi-almacén,
  inventario/temperatura/audio). Endpoints concretos se congelarán al implementarlas.
- **RF**: RF-75.
- **Test propio**: n/a (documentado).

## Tabla resumen F65

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F65-01 | Página /almacen | RF-74.1/74.4 | `public/almacen.html`, `assets/almacen.js`, `index.php` | BLOCK 44 |
| F65-02 | Estado + SSE | RF-74.2/74.3 | `AlmacenEventStreamController.php` | BLOCK 44 + manual |
| F65-03 | Visitas UI | RF-70.3/74.6 | `assets/almacen.js` | manual |
| F65-04 | Permisos/controles UI | RF-69.5 | `assets/almacen.js`, `Warehouse*Controller.php` | BLOCK 44 |
| F65-05 | Backlog RF-75 | RF-75 | `docs`/`tasks.md` | n/a |

---

# Fase 66 — Pruebas, trazabilidad y cierre (RF-76)

**Motivo**: verificación acumulada y no regresión.

### TSK-F66-01: Unit tests puros
- **Cambio**: `WarehouseRecordingDecisionTest.php`, `WarehouseAccessPolicyTest.php`,
  `DeviceCameraSubtypeTest.php`.
- **RF**: RF-76.2.
- **Test propio**: BLOQUE 1 del runner (autodescubierto).

### TSK-F66-02: BLOCK 44 del runner
- **Cambio**: `api/bin/run-tests.sh` nuevo bloque F60–F66 (tipo, cámaras, permisos, visita NO_SHOW,
  `/almacen` 200, `state`, `visits`, `Range`).
- **RF**: RF-76.2.
- **Test propio**: el propio bloque.

### TSK-F66-03: AGENTS.md, arranque y regresión
- **Cambio**: `AGENTS.md` (tabla de fases + F60–F66), `start-all.sh` (go2rtc + recorder),
  `stop-all.sh`; ejecutar regresión completa.
- **RF**: RF-76.3.
- **Test propio**: `bash bin/run-tests.sh` → 0 failures.

## Tabla resumen F66

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F66-01 | Unit tests | RF-76.2 | `tests/Unit/*` | BLOQUE 1 |
| F66-02 | BLOCK 44 | RF-76.2 | `bin/run-tests.sh` | runner |
| F66-03 | Docs + arranque + regresión | RF-76.3 | `AGENTS.md`, `start-all.sh`, `stop-all.sh` | regresión |

---

## Orden de ejecución y dependencias (F60–F66)

```
F60 (tipo+cámara+pack)
  └─> F61 (cámaras + go2rtc)
  └─> F62 (permisos)  ─────────────┐
  └─> F63 (visitas + motor) ───────┤
  └─> F64 (recorder + retención) ──┴─> F65 (panel /almacen) ─> F66 (tests + cierre)
```
- F60 es prerequisito de todas.
- F62 y F63 pueden solaparse; F64 depende de F63 (necesita `camera_recordings`).
- F65 consume todo lo anterior; F66 cierra con la regresión completa.
- **Aceptación manual** (no en runner): directo go2rtc con cámara real, grabación real por los
  casos A–D, retención de 1 día y reproducción con seek.

---

# Fase 67 — Croquis en vivo del almacén (RF-77)

**Dependencias**: F65 (panel `/almacen`, `/almacen-api/state` y SSE) y F56 (`Choreography.resolveDoorOpen`).

## TSK-F67-01: Specs Fase 67
- **Cambio**: `requirements.md` (RF-77), `design.md` (§31), `contracts.md` (Fase 67),
  `tasks.md` (esta fase).
- **RF**: RF-77.
- **Test propio**: revisión de trazabilidad (sin ejecución).

## TSK-F67-02: Bloque `live` en el backend
- **Cambio**: `api/src/Http/Controllers/WarehouseStateController.php` — añadir `live` (lectura de
  `iot_sessions` + `devices.meta_json.switch_state`); `api/src/Http/Controllers/AlmacenEventStreamController.php`
  — incluir `live` en el fingerprint.
- **RF**: RF-77.3, RF-77.4.
- **Test propio**: BLOCK 45 (`/almacen-api/state` contiene `"live"`).

## TSK-F67-03: Lógica pura del croquis
- **Cambio**: nuevo `api/public/assets/croquis-logic.js` (UMD, `deriveCroquis`) reutilizando
  `Choreography.resolveDoorOpen`.
- **RF**: RF-77.1, RF-77.2, RF-77.5.
- **Test propio**: `api/tests/Unit/croquis-logic.test.js` (Node) → `0 failed`.

## TSK-F67-04: Markup + CSS del croquis
- **Cambio**: `api/public/almacen.html` — `.directo-wrap`, `.cam.croquis-card`, SVG, chips,
  `#croquis-meta`, CSS nuevo y `<script src="/assets/croquis-logic.js">`.
- **RF**: RF-77.1, RF-77.2, RF-77.6.
- **Test propio**: BLOCK 45 (HTML contiene `croquis-svg`).

## TSK-F67-05: Render en vivo
- **Cambio**: `api/public/assets/almacen.js` — `renderCroquis()`, `renderCroquisMeta()`, helpers,
  enganche en `applyState()` y segundero de `#croquis-meta`.
- **RF**: RF-77.1, RF-77.2, RF-77.4.
- **Test propio**: `croquis-logic.test.js` + verificación manual del panel.

## TSK-F67-06: Runner, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (BLOCK 45), `AGENTS.md` (fila F67);
  ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-77.7.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F67

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F67-01 | Specs | RF-77 | `.specs/specs/*` | revisión |
| F67-02 | Bloque `live` backend | RF-77.3/4 | `WarehouseStateController.php`, `AlmacenEventStreamController.php` | BLOCK 45 |
| F67-03 | Lógica pura | RF-77.1/2/5 | `assets/croquis-logic.js` | unit Node |
| F67-04 | Markup + CSS | RF-77.1/2/6 | `almacen.html` | BLOCK 45 |
| F67-05 | Render en vivo | RF-77.1/2/4 | `assets/almacen.js` | unit + manual |
| F67-06 | Runner + docs + regresión | RF-77.7 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución y dependencias (F67)

```
F67-01 (specs)
  └─> F67-02 (backend live)
  └─> F67-03 (lógica pura)
        └─> F67-04 (markup/CSS) ─> F67-05 (render) ─> F67-06 (runner + regresión)
```

---

# Fase 68 — Reproducción de visitas (RF-78)

**Dependencias**: F63 (visitas + grabaciones), F64 (vídeo/retención), F65 (panel/`visits/{id}`) y
F67 (croquis).

## TSK-F68-01: Specs Fase 68
- **Cambio**: `requirements.md` (RF-78), `design.md` (§32), `contracts.md` (Fase 68),
  `tasks.md` (esta fase).
- **RF**: RF-78.
- **Test propio**: revisión de trazabilidad.

## TSK-F68-02: `requested_at` en el contrato de visitas
- **Cambio**: `api/src/Http/Controllers/WarehouseVisitController.php` — seleccionar y exponer
  `requested_at` en `recordings[]` (aditivo).
- **RF**: RF-78.7.
- **Test propio**: BLOCK 46 (`GET /almacen-api/visits/{id}` incluye `requested_at`).

## TSK-F68-03: Lógica pura de la línea de tiempo
- **Cambio**: nuevo `api/public/assets/visit-playback.js` (`buildVisitTimeline`, `frameAt`).
- **RF**: RF-78.2, RF-78.3, RF-78.6, RF-78.8.
- **Test propio**: `api/tests/Unit/visit-playback.test.js` (Node) → `0 failed`.

## TSK-F68-04: Banda de tiempo, lector QR y CSS
- **Cambio**: `api/public/almacen.html` — `.directo-right`, banda `#play-timeline`, marcadores,
  lector QR en el SVG, clases de fase del monigote y CSS; carga `visit-playback.js`.
- **RF**: RF-78.2, RF-78.3.
- **Test propio**: BLOCK 46 (estáticos de markup).

## TSK-F68-05: Controlador de reproducción y sincronía
- **Cambio**: `api/public/assets/almacen.js` — `applyCroquisView`, `playVisit`, `togglePlay`,
  `seek`, `setSpeed`, `exitPlayback`, `renderCamerasReplay`, botón ▶ por visita.
- **RF**: RF-78.1, RF-78.4, RF-78.5, RF-78.6.
- **Test propio**: `visit-playback.test.js` + verificación manual.

## TSK-F68-06: Runner, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (BLOCK 46) + `AGENTS.md`; ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-78.9.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F68

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F68-01 | Specs | RF-78 | `.specs/specs/*` | revisión |
| F68-02 | `requested_at` | RF-78.7 | `WarehouseVisitController.php` | BLOCK 46 |
| F68-03 | Lógica pura | RF-78.2/3/6/8 | `assets/visit-playback.js` | unit Node |
| F68-04 | Banda + QR + CSS | RF-78.2/3 | `almacen.html` | BLOCK 46 |
| F68-05 | Reproducción + sync | RF-78.1/4/5/6 | `assets/almacen.js` | unit + manual |
| F68-06 | Runner + docs + regresión | RF-78.9 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución y dependencias (F68)

```
F68-01 (specs)
  └─> F68-02 (requested_at)
  └─> F68-03 (lógica pura)
        └─> F68-04 (banda/CSS) ─> F68-05 (reproducción) ─> F68-06 (runner + regresión)
```

---

# Fase 69 — Vista en directo y encendido de cámaras (RF-79)

**Dependencias**: F61 (gestión de cámaras/go2rtc), F67 (croquis en vivo) y F68 (reproducción).

## TSK-F69-01: Specs Fase 69
- **Cambio**: `requirements.md` (RF-79), `design.md` (§33), `contracts.md`, `tasks.md`.
- **RF**: RF-79.
- **Test propio**: revisión de trazabilidad.

## TSK-F69-02: Botón "Ver en directo"
- **Cambio**: `api/public/almacen.html` — `#btn-live` en la cabecera con punto de estado y estilos.
- **RF**: RF-79.1, RF-79.4.
- **Test propio**: BLOCK 47 (estáticos).

## TSK-F69-03: `goLive` + `ensureCamerasLive`
- **Cambio**: `api/public/assets/almacen.js` — `goLive()` (cierra reproducción, enciende cámaras
  apagadas, sincroniza, re-renderiza) y enganche con "Volver en vivo".
- **RF**: RF-79.2, RF-79.3, RF-79.5.
- **Test propio**: BLOCK 47 + verificación manual.

## TSK-F69-04: Encender cámaras reales
- **Cambio**: operación de datos (`enabled=true` + `sync`) sobre las cámaras del almacén.
- **RF**: RF-79.3.
- **Test propio**: `GET /almacen-api/state` con `enabled=true` y `live_url`.

## TSK-F69-05: Runner, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (BLOCK 47) + `AGENTS.md`; ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-79.6.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F69

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F69-01 | Specs | RF-79 | `.specs/specs/*` | revisión |
| F69-02 | Botón cabecera | RF-79.1/4 | `almacen.html` | BLOCK 47 |
| F69-03 | `goLive`/encendido | RF-79.2/3/5 | `assets/almacen.js` | BLOCK 47 |
| F69-04 | Encender cámaras | RF-79.3 | datos runtime | `state` |
| F69-05 | Runner + docs + regresión | RF-79.6 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución (F69)

```
F69-01 (specs) ─> F69-02 (botón) ─> F69-03 (goLive) ─> F69-04 (encender) ─> F69-05 (runner + regresión)
```

---

# Fase 70 — Directo de cámaras por MJPEG (RF-80)

**Dependencias**: F61 (cámaras/go2rtc), F69 (encendido de cámaras). Referencia:
`reconocimientoFacial/live/mjpeg-stream.js` + Apache `ProxyPass`.

## TSK-F70-01: Specs Fase 70
- **Cambio**: `requirements.md` (RF-80), `design.md` (§34), `contracts.md`, `tasks.md`.
- **RF**: RF-80.
- **Test propio**: revisión de trazabilidad.

## TSK-F70-02: Servidor MJPEG
- **Cambio**: nuevo `api/bin/cameras-live.js` (ffmpeg por cámara, fan-out, `/live`, `/status`,
  parser puro `extractJpegFrames`).
- **RF**: RF-80.1, RF-80.6.
- **Test propio**: `api/tests/Unit/cameras-live.test.js` (Node) → 0 failed.

## TSK-F70-03: systemd + arranque
- **Cambio**: `docs/systemd/cerraduras-cameras-live.service`; `start-all.sh`/`stop-all.sh`;
  `.env.example` (variables `CAMERAS_LIVE_*`).
- **RF**: RF-80.3.
- **Test propio**: BLOCK 48 (unit/systemd estáticos).

## TSK-F70-04: `mjpeg_url` en la API
- **Cambio**: `WarehouseStateController` y `WarehouseCameraController` (aditivo).
- **RF**: RF-80.4.
- **Test propio**: BLOCK 48 (HTTP `state.cameras[].mjpeg_url`).

## TSK-F70-05: Panel con `<img>`
- **Cambio**: `api/public/assets/almacen.js` y `almacen.html` (CSS `.mjpeg`, "sin señal",
  fallback iframe).
- **RF**: RF-80.5.
- **Test propio**: BLOCK 48 (estáticos) + verificación manual.

## TSK-F70-06: Apache proxy
- **Cambio**: vhost `cerraduras.josue.ink` (443): `ProxyPass /almacen-live → 127.0.0.1:8086/live`.
- **RF**: RF-80.2.
- **Test propio**: `curl -I https://cerraduras.josue.ink/almacen-live` sensible a
  `multipart/x-mixed-replace` (SKIP si no responde).

## TSK-F70-07: Runner, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (BLOCK 48) + `AGENTS.md`; ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-80.7.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F70

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F70-01 | Specs | RF-80 | `.specs/specs/*` | revisión |
| F70-02 | Servidor MJPEG | RF-80.1/6 | `bin/cameras-live.js` | unit Node |
| F70-03 | systemd + arranque | RF-80.3 | `docs/systemd/*`, `start-all.sh`, `stop-all.sh`, `.env.example` | BLOCK 48 |
| F70-04 | `mjpeg_url` | RF-80.4 | `WarehouseStateController.php`, `WarehouseCameraController.php` | BLOCK 48 |
| F70-05 | Panel `<img>` | RF-80.5 | `almacen.html`, `assets/almacen.js` | BLOCK 48 |
| F70-06 | Apache proxy | RF-80.2 | vhost Apache | curl |
| F70-07 | Runner + docs + regresión | RF-80.7 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución (F70)

```
F70-01 (specs) ─> F70-02 (servidor MJPEG) ─> F70-03 (systemd) ─> F70-04 (mjpeg_url)
   ─> F70-05 (panel) ─> F70-06 (Apache) ─> F70-07 (runner + regresión)
```

---

# Fase 71: Presencia real del almacén y frescura de señal (RF-81 / RF-82)

## TSK-F71-01: Specs
- **Cambio**: `requirements.md` (RF-81/82), `design.md` (§35), `contracts.md` (Fase 71),
  `tasks.md`; fila en `AGENTS.md`.
- **RF**: RF-81, RF-82.
- **Test propio**: revisión de trazabilidad.

## TSK-F71-02: Credibilidad de presencia del almacén
- **Cambio**: `api/src/Domain/Presence/IotSessionService.php` — `presenceContext()` con
  cortocircuito `isWarehouseRoom()`; omitir `anomalyService` en salas de almacén.
- **RF**: RF-81.1, RF-81.2, RF-81.3, RF-81.4, RF-81.5.
- **Test propio**: casos F71 en `IotSessionServiceTest.php`.

## TSK-F71-03: Visita por presencia confirmada
- **Cambio**: `api/src/Domain/Warehouse/WarehouseRecordingDecision.php` — `IDLE + EV_PRESENT`
  añade `A_CONFIRM_ENTRY`.
- **RF**: RF-81.3.
- **Test propio**: `WarehouseRecordingDecisionTest.php` (test C).

## TSK-F71-04: Frescura en `live`
- **Cambio**: `api/src/Http/Controllers/WarehouseStateController.php` —
  `door_age_seconds`/`presence_age_seconds` aditivos.
- **RF**: RF-82.1, RF-82.3.
- **Test propio**: BLOCK 49 (HTTP `state.live.*_age_seconds`).

## TSK-F71-05: Croquis con "sin datos"
- **Cambio**: `api/public/assets/croquis-logic.js` (`DOOR_STALE_SECONDS`, chip "PUERTA SIN
  DATOS"); `api/public/assets/almacen.js` si procede.
- **RF**: RF-82.2.
- **Test propio**: `croquis-logic.test.js`.

## TSK-F71-06: Runner, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (BLOCK 49) + `AGENTS.md`; ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-82.4.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F71

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F71-01 | Specs | RF-81/82 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F71-02 | Presencia almacén | RF-81 | `IotSessionService.php` | unit PHP |
| F71-03 | Visita por presencia | RF-81.3 | `WarehouseRecordingDecision.php` | unit PHP |
| F71-04 | Frescura `live` | RF-82.1/3 | `WarehouseStateController.php` | BLOCK 49 |
| F71-05 | Croquis sin datos | RF-82.2 | `croquis-logic.js`, `almacen.js` | unit Node |
| F71-06 | Runner + regresión | RF-82.4 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución (F71)

```
F71-01 (specs) ─> F71-02 (presencia almacén) ─> F71-03 (visita) ─> F71-04 (frescura)
   ─> F71-05 (croquis) ─> F71-06 (runner + regresión)
```

---

# Fase 72: Estado persistente de la puerta y resync periódico (RF-83 / RF-84)

## TSK-F72-01: Specs
- **Cambio**: `requirements.md` (RF-83/84, deroga RF-82.2), `design.md` (§36), `contracts.md`,
  `tasks.md`; fila en `AGENTS.md`.
- **RF**: RF-83, RF-84.
- **Test propio**: revisión de trazabilidad.

## TSK-F72-02: Croquis con estado persistente
- **Cambio**: `api/public/assets/croquis-logic.js` — quitar `DOOR_STALE_SECONDS`/`doorStale` del
  chip y la descripción; la puerta muestra el último estado conocido.
- **RF**: RF-83.1, RF-83.2, RF-83.3.
- **Test propio**: `tests/Unit/croquis-logic.test.js` (casos F72).

## TSK-F72-03: Ajuste de tests F71
- **Cambio**: `tests/Unit/croquis-logic.test.js` — los casos de "puerta vieja" pasan a exigir
  `PUERTA CERRADA`/`PUERTA ABIERTA`; solo sin estado → `PUERTA SIN DATOS`.
- **RF**: RF-83.
- **Test propio**: mismo archivo.

## TSK-F72-04: Resync periódico del sensor de puerta
- **Cambio**: `api/bin/tuya-pulsar-consumer/index.js` — `DOOR_RESYNC_MS`,
  `periodicDoorResyncDue()`, `lastDoorResyncAt`, `resyncKnownDevices(reason, kinds)`, chequeo de
  presupuesto y timer en `start()`.
- **RF**: RF-84.1, RF-84.2, RF-84.3, RF-84.4.
- **Test propio**: `tests/Unit/tuya-pulsar-consumer.test.js`.

## TSK-F72-05: Runner, `.env.example`, AGENTS.md y regresión
- **Cambio**: `api/bin/run-tests.sh` (**BLOCK 50**; ajustar **BLOCK 49**), `.env.example`
  (`CONSUMER_DOOR_RESYNC_MS`), `AGENTS.md`.
- **RF**: RF-84.5.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F72

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F72-01 | Specs | RF-83/84 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F72-02 | Croquis persistente | RF-83 | `croquis-logic.js` | unit Node |
| F72-03 | Ajuste tests F71 | RF-83 | `croquis-logic.test.js` | unit Node |
| F72-04 | Resync periódico | RF-84 | `tuya-pulsar-consumer/index.js` | unit Node |
| F72-05 | Runner + env + regresión | RF-84.5 | `bin/run-tests.sh`, `.env.example`, `AGENTS.md` | regresión |

## Orden de ejecución (F72)

```
F72-01 (specs) ─> F72-02 (croquis) ─> F72-03 (tests) ─> F72-04 (resync)
   ─> F72-05 (runner + env + regresión)
```

---

# Fase 73: Tope de grabación en pruebas y purga del almacén (RF-85 / RF-86)

## TSK-F73-01: Specs
- **Cambio**: `requirements.md` (RF-85/86), `design.md` (§37), `contracts.md`, `tasks.md`,
  `AGENTS.md`.
- **RF**: RF-85, RF-86.
- **Test propio**: revisión.

## TSK-F73-02: Tope de duración en el servicio y el recorder
- **Cambio**: `api/src/Domain/Warehouse/WarehouseRecordingService.php` —
  `enforceRecordingCap(int $maxSeconds): int`; `api/bin/warehouse-recorder.php` — leer
  `WAREHOUSE_MAX_RECORDING_SECONDS` y llamar al tope en cada tick.
- **RF**: RF-85.1, RF-85.2, RF-85.3, RF-85.4.
- **Test propio**: `tests/Unit/WarehouseRecordingCapTest.php`.

## TSK-F73-03: Herramienta de purga
- **Cambio**: `api/bin/warehouse-purge.php` (nuevo).
- **RF**: RF-86.1, RF-86.2.
- **Test propio**: BLOCK 51 (purga de sala de prueba y restauración).

## TSK-F73-04: Runner, `.env.example` y regresión
- **Cambio**: `api/bin/run-tests.sh` (**BLOCK 51**), `api/.env.example`
  (`WAREHOUSE_MAX_RECORDING_SECONDS`), `docs/ops.md`.
- **RF**: RF-85.3, RF-86.3.
- **Test propio**: regresión completa → `0 failures`.

---

## Tabla resumen F73

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F73-01 | Specs | RF-85/86 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F73-02 | Tope de duración | RF-85 | `WarehouseRecordingService.php`, `warehouse-recorder.php` | unit PHP |
| F73-03 | Purga total | RF-86 | `warehouse-purge.php` | BLOCK 51 |
| F73-04 | Runner + env + docs | RF-85.3, RF-86.3 | `run-tests.sh`, `.env.example`, `docs/ops.md` | regresión |

## Orden de ejecución (F73)

```
F73-01 (specs) ─> F73-02 (tope) ─> F73-03 (purga) ─> F73-04 (runner + env + regresión)
```

---

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

> **Nota**: F72-04 (resync periódico) queda **derogado** por RF-87 (F74). El croquis persistente
> (F72-02/F72-03) se mantiene.

## TSK-F74-01: Specs
- **Cambio**: `requirements.md` (RF-87; RF-84 derogado), `design.md` (§38), `contracts.md`,
  `tasks.md`; `AGENTS.md`.
- **RF**: RF-87.
- **Test propio**: revisión de trazabilidad.

## TSK-F74-02: Eliminar el resync periódico del consumer
- **Cambio**: `api/bin/tuya-pulsar-consumer/index.js` — revertir a su forma pre-F72 (sin
  `DOOR_RESYNC_MS`, sin helpers de cuota, sin `loadDoorResyncDevices`, sin `resyncDoorPeriodic`,
  sin `setInterval` de sondeo). Se mantiene el resync puntual `ws-open`.
- **RF**: RF-87.1, RF-87.2, RF-87.3.
- **Test propio**: `tests/Unit/tuya-pulsar-consumer.test.js` (ausencia de helpers periódicos).

## TSK-F74-03: Limpiar `.env.example` y tests
- **Cambio**: `api/.env.example` (sin `CONSUMER_DOOR_RESYNC_MS`),
  `tests/Unit/tuya-pulsar-consumer.test.js` (quitar casos F72 de periodicidad).
- **RF**: RF-87.1.
- **Test propio**: unit Node.

## TSK-F74-04: Runner y regresión
- **Cambio**: `api/bin/run-tests.sh` (**BLOCK 50** verifica la ausencia de resync periódico) +
  `AGENTS.md`; ejecutar `bash bin/run-tests.sh`.
- **RF**: RF-87.4.
- **Test propio**: regresión completa → `0 failures`.

# Fase 74: Sin polling periódico que consuma cuota Tuya (RF-87)

## Tabla resumen F74

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F74-01 | Specs | RF-87 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F74-02 | Quitar resync periódico | RF-87.1/2/3 | `tuya-pulsar-consumer/index.js` | unit Node |
| F74-03 | Limpiar env y tests | RF-87.1 | `.env.example`, `tuya-pulsar-consumer.test.js` | unit Node |
| F74-04 | Runner + regresión | RF-87.4 | `bin/run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución (F74)

```
F74-01 (specs) ─> F74-02 (consumer) ─> F74-03 (env/tests) ─> F74-04 (runner + regresión)
```

---

# Fase 75: Refresco de sensores del almacén bajo demanda (RF-88/89/90)

## TSK-F75-01: Specs
- **Cambio**: `requirements.md` (RF-88/89/90), `design.md` (§39), `contracts.md`, `tasks.md`,
  `AGENTS.md`.
- **RF**: RF-88, RF-89, RF-90.
- **Test propio**: revisión de trazabilidad.

## TSK-F75-02: Presencia estricta del almacén
- **Cambio**: `api/src/Domain/Presence/SensorEventDecision.php` (flag `warehousePresence`),
  `api/src/Domain/Presence/IotSessionService.php` (pasar el flag).
- **RF**: RF-89.
- **Test propio**: `SensorEventDecisionTest.php`, `IotSessionServiceTest.php`.

## TSK-F75-03: Endpoint + panel de refresco
- **Cambio**: `api/public/index.php` (ruta `POST /almacen-api/sensors/refresh` con cooldown),
  `api/public/assets/almacen.js` (una lectura al abrir + botón), `api/public/almacen.html` (botón),
  `api/.env.example` (`ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS`).
- **RF**: RF-88.
- **Test propio**: BLOCK 52 (estáticos + HTTP guardado).

## TSK-F75-04: La regresión no borra el estado del almacén
- **Cambio**: `api/bin/run-tests.sh` `_e2e_normalize`/`_e2e_cleanup` (snapshot/restore de
  `iot_sessions`, no borrar `presence_events` en salas de almacén) + **BLOCK 52**.
- **RF**: RF-90.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F75

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F75-01 | Specs | RF-88/89/90 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F75-02 | Presencia estricta | RF-89 | `SensorEventDecision.php`, `IotSessionService.php` | unit PHP |
| F75-03 | Refresh + panel | RF-88 | `index.php`, `almacen.js`, `almacen.html`, `.env.example` | BLOCK 52 |
| F75-04 | Runner sin wipe | RF-90 | `run-tests.sh` | regresión |

## Orden de ejecución (F75)

```
F75-01 (specs) ─> F75-02 (presencia) ─> F75-03 (refresh+panel) ─> F75-04 (runner + regresión)
```

---

# Fase 76: Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

## TSK-F76-01: Specs
- **Cambio**: `requirements.md` (RF-91/92), `design.md` (§40), `contracts.md`, `tasks.md`,
  `AGENTS.md`.
- **RF**: RF-91, RF-92.
- **Test propio**: revisión.

## TSK-F76-02: Contexto de puerta en la presencia del almacén
- **Cambio**: `api/src/Domain/Presence/IotSessionService.php`
  (`warehousePresenceContext()`, retirar cortocircuito F71); `SensorEventDecision.php` (exigir
  contexto en la rama `warehousePresence`).
- **RF**: RF-91.
- **Test propio**: `SensorEventDecisionTest.php`, `IotSessionServiceTest.php`.

## TSK-F76-03: Ancla sin auto-justificación
- **Cambio**: `WarehouseRecordingServiceInterface::activeEnteredVisitAt()` +
  `WarehouseRecordingService` (solo `DOOR`/`QR`).
- **RF**: RF-92.
- **Test propio**: casos F76 (no requiere fakes nuevos; se cubre con el flujo de puerta).

## TSK-F76-04: Runner y regresión
- **Cambio**: `api/bin/run-tests.sh` (**BLOCK 52** con marcadores F76) + `AGENTS.md`; ejecutar
  `bash bin/run-tests.sh`.
- **RF**: RF-92.2.
- **Test propio**: regresión completa → `0 failures`.

## Tabla resumen F76

| Tarea | Descripción | RF | Archivos | Test |
|-------|-------------|----|----------|------|
| F76-01 | Specs | RF-91/92 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F76-02 | Contexto de puerta | RF-91 | `IotSessionService.php`, `SensorEventDecision.php` | unit PHP |
| F76-03 | Ancla sin auto-justificación | RF-92 | `WarehouseRecordingService*.php` | unit PHP |
| F76-04 | Runner + regresión | RF-92.2 | `run-tests.sh`, `AGENTS.md` | regresión |

## Orden de ejecución (F76)

```
F76-01 (specs) ─> F76-02 (contexto) ─> F76-03 (ancla) ─> F76-04 (runner + regresión)
```

---

# Fase 77 — Correcciones del panel /almacen (RF-93..RF-100)

| Tarea | Descripción | RF | Archivos | Verificación |
|-------|-------------|----|----------|--------------|
| F77-00 | Specs F77 | RF-93..100 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F77-01 | Servido de clips (base `api/`) | RF-93 | `WarehouseRecordingController.php`, `WarehouseStateController.php`, `WarehouseClipPathTest.php` | unit PHP |
| F77-02 | Estado de puerta robusto (frescura real + STALE) | RF-94 | `WarehouseStateController.php`, `IotSessionService.php`, `croquis-logic.js` | unit PHP/JS |
| F77-03 | Replay coherente con tope | RF-95 | `visit-playback.js` | unit JS |
| F77-04 | Directo estable | RF-96 | `almacen.js`, `AlmacenEventStreamController.php` | unit + estático |
| F77-05 | Consumer: pong + presupuesto compartido | RF-97 | `tuya-pulsar-consumer/index.js` | unit JS |
| F77-06 | Purga sin huérfanos | RF-98 | `warehouse-recorder.php`, `warehouse-purge.php` | estático + manual |
| F77-07 | Luz inferida + detalle persistente + menores | RF-99/100 | `WarehouseStateController.php`, `croquis-logic.js`, `almacen.js` | unit JS + estático |
| F77-08 | Runner + regresión completa | RF-93..100 | `run-tests.sh`, `AGENTS.md` | `bash bin/run-tests.sh` |

## Orden de ejecución (F77)

```
F77-00 (specs) ─> F77-05 (consumer) ─> F77-01 (clips) ─> F77-02 (puerta)
              ─> F77-03 (replay) ─> F77-04 (directo) ─> F77-06 (purga)
              ─> F77-07 (luz/detalle) ─> F77-08 (runner + regresión)
```

## Estado de ejecución (F77)

- [x] F77-01 clips servidos + `WarehouseClipPathTest` (4/4)
- [x] F77-02 puerta robusta + `IotSessionServiceTest` (26/26) + `croquis-logic` (42/42)
- [x] F77-03 replay + `visit-playback` (63/63)
- [x] F77-04 directo estable (diff DOM + fingerprint)
- [x] F77-05 consumer pong/budget + `tuya-pulsar-consumer` (37/37)
- [x] F77-06 recorder aborta huérfanos
- [x] F77-07 luz inferida + detalle persistente
- [ ] F77-08 regresión completa (`run-tests.sh`)

---

## Fase 78 — Eliminación total del poller de presencia (RF-101)

**Objetivo**: garantizar que **no existe ningún poller** que sondee la API REST de Tuya en
continuo. La presencia es solo push (Pulsar) + sondas bajo demanda. Deroga el poller de F44/F46.

| Tarea | Descripción | RF | Archivos | Verificación |
|-------|-------------|----|----------|--------------|
| F78-00 | Specs F78 + regla inquebrantable | RF-101 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F78-01 | Borrar poller + manager + wrapper + diagnósticos continuos | RF-101 | `api/bin/{tuya-presence-poller.js,presence-poller-manager.sh,wrapper-poller.sh,tuya-presence-listen.js,tuya-presence-sensor-read.php}` | ausencia de ficheros |
| F78-02 | Borrar tests JS del poller | RF-101 | `api/tests/Unit/presence-poller-*.test.js` | `run-tests.sh` |
| F78-03 | Arranque/parada sin poller + guardia | RF-101 | `start-all.sh`, `stop-all.sh`, `smoke-test.sh`, `watchdog.sh`, `worker-loop.sh`, `docs/systemd/cerraduras-workers.service` | `bash -n` |
| F78-04 | Contrato `system-status` con 5 workers | RF-101 | `api/public/index.php`, `HealthController.php`, `contracts.md` | BLOCK 33 |
| F78-05 | Guardia anti-regresión en el runner | RF-101 | `run-tests.sh` (BLOCK 35) | marcadores F78 |
| F78-06 | Docs/runbooks sin referencias al poller | RF-101 | `docs/ops.md`, `docs/runbook.md`, `docs/tuya-account-migration.md`, `design.md` | revisión |

## Orden de ejecución (F78)

```
F78-00 (specs) ─> F78-01/02 (borrado) ─> F78-03 (arranque) ─> F78-04 (contrato)
              ─> F78-05 (runner) ─> F78-06 (docs) ─> regresión completa
```

## Estado de ejecución (F78)

- [ ] F78-00 specs
- [ ] F78-01 borrado scripts
- [ ] F78-02 borrado tests
- [ ] F78-03 arranque/parada/guardia
- [ ] F78-04 contrato 5 workers
- [ ] F78-05 runner (BLOCK 35)
- [ ] F78-06 docs/runbooks

---

## Fase 79 — Visitas fantasma del almacén (RF-102)

**Objetivo**: que el listado de `/almacen` solo contenga visitas reales. El motor no crea
visitas desde señales simuladas ni desde reenvíos de estado (resync); el runner no contamina
la sala/dispositivo de producción; el panel oculta los intentos sin entrada.

| Tarea | Descripción | RF | Archivos | Verificación |
|-------|-------------|----|----------|--------------|
| F79-00 | Specs F79 | RF-102 | `.specs/specs/*`, `AGENTS.md` | revisión |
| F79-01 | Runner sin contaminar producción | RF-102.4 | `api/bin/run-tests.sh` (BLOCK 17, BLOCK 42) | BLOCK 42 S12 |
| F79-02 | Motor ignora SIMULATED/resync | RF-102.1/102.2 | `WarehouseRecordingService.php`, `IotSessionService.php`, `TuyaSensorIngress.php`, `tuya-pulsar-consumer/index.js` | unit PHP + JS |
| F79-03 | Visits oculta NO_SHOW DOOR por defecto | RF-102.3 | `WarehouseVisitController.php` | BLOCK 44 |
| F79-04 | Purga de fantasmas 78/79/81 | RF-102.5 | datos (`warehouse-purge`) | listado `/almacen` |

## Orden de ejecución (F79)

```
F79-00 (specs) ─> F79-01 (runner) ─> F79-02 (motor) ─> F79-03 (panel) ─> F79-04 (purga)
              ─> regresión completa
```

## Estado de ejecución (F79)

- [ ] F79-00 specs
- [ ] F79-01 runner
- [ ] F79-02 motor
- [ ] F79-03 panel
- [ ] F79-04 purga

---

# Fase 80 — Presencia del almacén en tiempo real (RF-103)

## Tareas

| ID | Descripción | RF | Archivos | Verificación |
|----|-------------|----|----------|--------------|
| F80-00 | Specs F80 (requirements/design/contracts/tasks) | RF-103 | `.specs/specs/*` | revisión |
| F80-01 | Presencia del almacén siempre creíble (`presence`+`move`), sin veto de puerta | RF-103.1 | `src/Domain/Presence/SensorEventDecision.php`, `src/Domain/Presence/IotSessionService.php` | BLOCK 1 |
| F80-02 | Ancla de visita por presencia + visita/disparo sin ciclo de puerta | RF-103.2 | `src/Domain/Warehouse/WarehouseRecordingService.php` | BLOCK 1 |
| F80-03 | `live.recent_presence` aditivo en `/almacen-api/state` + SSE | RF-103.3 | `src/Http/Controllers/WarehouseStateController.php` | BLOCK 53 |
| F80-04 | Fases en vivo del croquis (`near`/`crossing`/`inside`/`outside`) | RF-103.4 | `public/assets/croquis-logic.js`, `public/assets/almacen.js` | `croquis-logic.test.js` |
| F80-05 | Tests F80 + BLOCK 53 + regresión | RF-103.6 | `tests/Unit/*`, `bin/run-tests.sh`, `AGENTS.md` | `bash bin/run-tests.sh` |

## Orden de ejecución (F80)

```
F80-00 (specs) ─> F80-01/02 (backend presencia) ─> F80-03 (contrato live)
              ─> F80-04 (croquis) ─> F80-05 (tests + BLOCK 53) ─> regresión completa
```

## Estado de ejecución (F80)

- [ ] F80-00 specs
- [ ] F80-01 presencia siempre creíble
- [ ] F80-02 ancla por presencia
- [ ] F80-03 `live.recent_presence`
- [ ] F80-04 fases del croquis
- [ ] F80-05 tests + BLOCK 53

---

# Fase 81: Cierre de visita del almacén (RF-104)

## TSK-F81-01: Evento interno `DOOR_CLOSE_ABSENT` en el motor
- **Trazabilidad**: RF-104.2, RF-104.3, RF-104.4.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingDecision.php`,
  `api/tests/Unit/WarehouseRecordingDecisionTest.php`.
- **Pasos**:
  - [ ] Añadir la constante `EV_DOOR_CLOSE_ABSENT = 'DOOR_CLOSE_ABSENT'`.
  - [ ] En `STATE_RECORDING_INSIDE`, tratar `EV_DOOR_CLOSE_ABSENT` igual que `EV_ABSENT`:
        acciones `STOP_INT`, `MARK_EXIT`, `SET_DEADLINE_M` → `EXIT_PENDING`.
  - [ ] Mantener `EV_DOOR_CLOSE` como no-op en `RECORDING_INSIDE` (presencia interior).
  - [ ] Tests: `DOOR_CLOSE_ABSENT` en `RECORDING_INSIDE` → `EXIT_PENDING`; `DOOR_CLOSE` sigue
        no-op; `QR_PENDING + DOOR_CLOSE` sigue esperando X.
- **Verificación**: `api/tests/Unit/WarehouseRecordingDecisionTest.php` y
  `cd /root/cerraduras/api && bash bin/run-tests.sh`.

## TSK-F81-02: Elegir el evento según `presence_state` post-commit
- **Trazabilidad**: RF-104.1, RF-104.2, RF-104.3, RF-104.6.
- **Archivo(s)**: `api/src/Domain/Presence/IotSessionService.php`,
  `api/tests/Unit/IotSessionServiceTest.php`.
- **Pasos**:
  - [ ] En el bloque post-commit del motor del almacén, al procesar `PROXIMITY=CLOSED`, leer el
        `presence_state` de la sesión IoT ya mutada.
  - [ ] Entregar `EV_DOOR_CLOSE_ABSENT` si `presence_state=ABSENT`; `EV_DOOR_CLOSE` en caso
        contrario (incluye `PRESENT`).
  - [ ] Mantener los filtros F79 (provider `SIMULATED`, `source` `resync`/`sim`).
  - [ ] Tests: cierre sin presencia → `EXIT_PENDING`; cierre con presencia → `RECORDING_INSIDE`.
- **Verificación**: `api/tests/Unit/IotSessionServiceTest.php` y
  `cd /root/cerraduras/api && bash bin/run-tests.sh`.

## TSK-F81-03: Croquis `inside` al detectar presencia
- **Trazabilidad**: RF-104.5.
- **Archivo(s)**: `api/public/assets/croquis-logic.js`, `api/public/almacen.html`,
  `api/tests/Unit/croquis-logic.test.js`.
- **Pasos**:
  - [ ] `deriveCroquis`: si hay presencia (`PRESENT`/`occupied`) la fase es `inside` aunque la
        puerta esté abierta; puerta abierta sin presencia → `near`; sin nada → `outside`.
  - [ ] Posición de `inside` más al interior en el CSS de `almacen.html`.
  - [ ] Tests: `inside` con puerta abierta + presencia; `near` con puerta abierta sin presencia.
- **Verificación**: `api/tests/Unit/croquis-logic.test.js` y
  `cd /root/cerraduras/api && bash bin/run-tests.sh`.

## TSK-F81-04: Regresión del runner con marcadores F81
- **Trazabilidad**: RF-104.6, RF-104.7, RF-104.8.
- **Archivo(s)**: `api/bin/run-tests.sh`.
- **Pasos**:
  - [ ] Ampliar el BLOCK vigente con casos F81 (inicio por los 3 disparadores; fin por `ABSENT` con
        puerta abierta; fin por cierre sin presencia; cierre con presencia no termina).
  - [ ] Verificar que no se introduce ningún sondeo/cuota Tuya (hereda RF-101).
  - [x] Ejecutar la regresión completa (1458 passed, 0 failed, 14 skipped).
- **Verificación**: `cd /root/cerraduras/api && bash bin/run-tests.sh` con **0 failures**.

## Orden de ejecución (F81)

```
F81-01 (motor) ─> F81-02 (enganche) ─> F81-03 (croquis) ─> F81-04 (runner + regresión)
```

## Estado de ejecución (F81)

- [ ] F81-01 evento `DOOR_CLOSE_ABSENT`
- [ ] F81-02 elección según `presence_state`
- [ ] F81-03 croquis `inside`
- [ ] F81-04 BLOCK del runner + regresión

---

# Fase 82: Listado de visitas del almacén con presencia (RF-105)

## TSK-F82-01: Mostrar por defecto las visitas disparadas por presencia
- **Trazabilidad**: RF-105.1, RF-105.2, RF-105.3.
- **Archivo(s)**: `api/src/Http/Controllers/WarehouseVisitController.php`.
- **Pasos**:
  - [ ] En `index()`, eliminar la exclusión por defecto de `entry_trigger='PRESENCE'` del filtro
        (la consulta por defecto queda como `NOT (outcome='NO_SHOW' AND entry_trigger='DOOR')`).
  - [ ] Mantener `include_no_show=1` y el filtro explícito `outcome=…` con su comportamiento actual
        (los `NO_SHOW` con `DOOR` siguen ocultos por defecto).
  - [ ] No alterar la forma del JSON (`visits[]` con los mismos campos y tipos).
- **Verificación**: `php -l api/src/Http/Controllers/WarehouseVisitController.php` y BLOCK del
  runner con marcadores F82.

## TSK-F82-02: Regresión del runner con marcadores F82
- **Trazabilidad**: RF-105.4.
- **Archivo(s)**: `api/bin/run-tests.sh`.
- **Pasos**:
  - [ ] Ampliar BLOCK(s) del runner con casos F82: una visita `entry_trigger='PRESENCE'` aparece en
        `GET /almacen-api/visits` sin parámetros; un `NO_SHOW` con `DOOR` sigue oculto por defecto y
        visible con `include_no_show=1`.
  - [ ] Verificar que no se introduce ningún sondeo/cuota Tuya (hereda RF-101).
  - [x] Ejecutar la regresión completa (1458 passed, 0 failed, 14 skipped).
- **Verificación**: `cd /root/cerraduras/api && bash bin/run-tests.sh` con **0 failures**.

## Orden de ejecución (F82)

```
F82-01 (filtro del listado) ─> F82-02 (BLOCK del runner + regresión)
```

## Estado de ejecución (F82)

- [ ] F82-01 eliminar exclusión por defecto de PRESENCE en el listado
- [ ] F82-02 BLOCK del runner con marcadores F82 + regresión

---

# Fase 83: Presencia fiel en el panel del almacén (RF-106)

## TSK-F83-01: API `WarehouseStateController` (presencia fiel + `exited_at`)
- **Trazabilidad**: RF-106.1, RF-106.2, RF-106.5.
- **Archivo(s)**: `api/src/Http/Controllers/WarehouseStateController.php`.
- **Pasos**:
  - [ ] En `stateArray()`, calcular `presenceKnown` (`presence_state` ∈ `PRESENT`/`ABSENT`) y
        `presenceActive` (`PRESENT`); publicar `live.presence_active` y `live.presence_known` (aditivos).
  - [ ] Añadir `exited_at` al `SELECT` de la visita y exponer `current_visit.exited_at`.
  - [ ] Calcular `activeVisit` (`outcome='ENTERED'` y `exited_at IS NULL`) y redefinir
        `warehouse.occupied = presence_known ? presence_active : activeVisit`.
  - [ ] Calcular `warehouse.exiting` (`warehouse_state.state='EXIT_PENDING'` o `exited_at` no nulo).
  - [ ] No añadir rutas ni llamadas a Tuya (solo BD).
- **Verificación**: `php -l api/src/Http/Controllers/WarehouseStateController.php` y **BLOCK 56** con
  marcadores F83.

## TSK-F83-02: Croquis `croquis-logic.js` (el radar manda)
- **Trazabilidad**: RF-106.1, RF-106.2.
- **Archivo(s)**: `api/public/assets/croquis-logic.js`, `api/tests/Unit/croquis-logic.test.js`.
- **Pasos**:
  - [ ] `personInside = presenceKnown ? (presence === 'PRESENT') : occupied`; `ABSENT` con visita,
        `occupied` o `PRESENT` anterior → **fuera**.
  - [ ] Eliminar la rama `recentPresent → 'inside'`: la fase usa `personInside` y, en su defecto, la
        puerta (`recentPresent` queda solo como diagnóstico).
  - [ ] Chip de presencia sin forzar `PRESENTE` por `occupied`: `PRESENT`→`PRESENCIA`,
        `ABSENT`→`VACÍO`, `UNKNOWN`→`SIN DATOS` (dim). Fallback `UNKNOWN`+visita activa: muñeco dentro
        pero **atenuado**.
  - [ ] Añadir los casos unit en `croquis-logic.test.js`.
- **Verificación**: `node api/tests/Unit/croquis-logic.test.js` y
  `cd /root/cerraduras/api && bash bin/run-tests.sh`.

## TSK-F83-03: Panel `almacen.js` (encabezado y meta)
- **Trazabilidad**: RF-106.2, RF-106.5.
- **Archivo(s)**: `api/public/assets/almacen.js`.
- **Pasos**:
  - [ ] `renderHeader()`: `warehouse.exiting` → `SALIENDO`; si no `occupied` → `OCUPADO`; si no
        `warehouse.state !== 'IDLE'` → estado; si no → `LIBRE`.
  - [ ] `renderCroquisMeta()`: "Dentro: …" solo con `live.presence_state === 'PRESENT'`
        (`live.presence_active`); con `UNKNOWN`+visita activa, texto atenuado "presencia sin confirmar"
        (nunca "Dentro").
  - [ ] Mantener el caso de "última salida / sin actividad".
- **Verificación**: revisión del panel `/almacen` y **BLOCK 56** (marcadores F83).

## TSK-F83-04: Margen exterior 10 s (migración `0121`)
- **Trazabilidad**: RF-106.3.
- **Archivo(s)**: `api/migrations/0121_warehouse_exterior_margin_10.sql`.
- **Pasos**:
  - [ ] `UPDATE room_types SET warehouse_exterior_margin_seconds=10 WHERE code='ALMACEN_BEBIDAS'`
        (idempotente).
  - [ ] No cambiar `WarehouseRecordingDecision`: el motor ya consume `M` vía `roomConfig()`.
- **Verificación**: aplicar la migración y comprobar
  `room_types.warehouse_exterior_margin_seconds=10`.

## TSK-F83-05: Tests (unit JS + BLOCK 56) y regresión
- **Trazabilidad**: RF-106.1–RF-106.6.
- **Archivo(s)**: `api/tests/Unit/croquis-logic.test.js`, `api/bin/run-tests.sh`.
- **Pasos**:
  - [ ] Casos unit: `ABSENT`+`occupied`+`PRESENT` anterior → `personInside=false`/`phase='outside'` y
        chip `VACÍO`; `PRESENT` → dentro; `UNKNOWN`+visita activa → `personInside=true` con chip
        `SIN DATOS` (nunca `PRESENTE`/`PRESENCIA`).
  - [ ] Añadir **BLOCK 56** al runner con marcadores F83: `state` publica `live.presence_active`,
        `live.presence_known`, `warehouse.exiting` y `current_visit.exited_at`; `warehouse.occupied`
        refleja `ABSENT` aunque haya visita; sin rutas nuevas ni cuota Tuya.
  - [x] Ejecutar la regresión completa (1458 passed, 0 failed, 14 skipped).
- **Verificación**: `cd /root/cerraduras/api && bash bin/run-tests.sh` con **0 failures**.

## Orden de ejecución (F83)

```
F83-01 (API) ─┬─> F83-02 (croquis) ─> F83-03 (panel) ─┐
             └─> F83-04 (migración margen) ───────────┴─> F83-05 (tests + BLOCK 56) ─> regresión
```

## Estado de ejecución (F83)

- [ ] TSK-F83-01 API `WarehouseStateController`
- [ ] TSK-F83-02 croquis `croquis-logic.js`
- [ ] TSK-F83-03 panel `almacen.js`
- [ ] TSK-F83-04 migración `0121_warehouse_exterior_margin_10.sql`
- [ ] TSK-F83-05 tests + BLOCK 56 + regresión

---

# Fase 84: Antiruido del radar y reproducción fiel de la puerta (RF-107 / RF-108)

## TSK-F84-01: Migración `0122` (enum `NOISE` + umbrales)
- **Trazabilidad**: RF-107.5.
- **Archivo(s)**: `api/migrations/0122_warehouse_presence_noise.sql`.
- **Pasos**:
  - [ ] `ALTER TABLE warehouse_visits MODIFY outcome ENUM(...,'NOISE')`.
  - [ ] `ADD COLUMN IF NOT EXISTS` de `warehouse_presence_min_moves` (2), `warehouse_presence_min_events` (3),
        `warehouse_presence_static_seconds` (300) en `room_types`.
  - [ ] `UPDATE room_types` de `ALMACEN_BEBIDAS` con los valores por defecto.
- **Verificación**: aplicar migración y comprobar columnas/enum.

## TSK-F84-02: Clasificador puro `PresenceEvidence`
- **Trazabilidad**: RF-107.2.
- **Archivo(s)**: `api/src/Domain/Warehouse/PresenceEvidence.php`, `api/tests/Unit/PresenceEvidenceTest.php`.
- **Pasos**:
  - [ ] `isConfirmed(moves, events, seconds, doorEvent, config)` con la regla del diseño §48.2.
  - [ ] Tests unit: fantasma `m1 p1` 25 s → false; `m2 p1` → true; `m1 p1` 400 s → true; `m1 p1` + puerta → true;
        umbrales configurados a medida.
- **Verificación**: `php -l` + autodescubierto en BLOCK 1.

## TSK-F84-03: Motor: evaluar evidencia y descartar ruido
- **Trazabilidad**: RF-107.2/107.3/107.4/107.7.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/src/Domain/Warehouse/WarehouseRecordingDecision.php`, `api/tests/Unit/WarehouseRecordingDecisionTest.php`.
- **Pasos**:
  - [ ] `WarehouseRecordingDecision::decide()` acepta contexto `presence_confirmed`; en
        `RECORDING_INSIDE + (ABSENT|DOOR_CLOSE_ABSENT)` con `entry_trigger=PRESENCE` y
        `presence_confirmed=false` → acciones de descarte + `A_MARK_NOISE` + `IDLE`.
  - [ ] `A_MARK_NOISE`: `UPDATE warehouse_visits SET outcome='NOISE'`.
  - [ ] `WarehouseRecordingService::onSignal()`: en el fin de episodio calcula la evidencia (SQL local
        sobre `presence_events` + duración + puerta) y la pasa al decisor; lee umbrales de `room_types`.
  - [ ] Respeta F79 (provider `SIMULATED` / `source` `resync` siguen ignorados).
- **Verificación**: `php -l` + tests unit + BLOCK 57.

## TSK-F84-04: Listado y `door` en el detalle
- **Trazabilidad**: RF-107.3, RF-108.1.
- **Archivo(s)**: `api/src/Http/Controllers/WarehouseVisitController.php`.
- **Pasos**:
  - [ ] `index()`: oculta `outcome='NOISE'` por defecto; `include_noise=1` o `outcome=NOISE` los muestran.
  - [ ] `show()`: adjunta `visit.door` (`state_at_start` + `events[]`) desde `presence_events`.
  - [ ] Sin rutas nuevas ni llamadas a Tuya.
- **Verificación**: `php -l` + BLOCK 57 HTTP.

## TSK-F84-05: Reproducción fiel de la puerta
- **Trazabilidad**: RF-108.2/108.3.
- **Archivo(s)**: `api/public/assets/visit-playback.js`, `api/tests/Unit/visit-playback.test.js`.
- **Pasos**:
  - [ ] `buildVisitTimeline`: integra `visit.door` en intervalos OPEN→CLOSED (`state_at_start`).
  - [ ] `frameAt`: `doorOpen`/chip/descripción desde los intervalos reales; sin eventos → cerrada.
  - [ ] Fallback sintético si `door` no viene (compatibilidad).
  - [ ] Tests unit: visita PRESENCE sin puerta → nunca abierta; visita DOOR con intervalos reales; `state_at_start=OPEN`;
        visitas sin `door` → fallback previo.
- **Verificación**: `node api/tests/Unit/visit-playback.test.js` + BLOCK 46/57.

## TSK-F84-06: Runner BLOCK 57 + AGENTS + regresión
- **Trazabilidad**: RF-107.8, RF-108.4.
- **Archivo(s)**: `api/bin/run-tests.sh`, `AGENTS.md`.
- **Pasos**:
  - [ ] **BLOCK 57** con marcadores F84: `PresenceEvidence`, `A_MARK_NOISE`, filtro `NOISE`, `visit.door`,
        `visit-playback.js` puerta fiel, sin cuota/ruido.
  - [ ] HTTP: `visits` oculta NOISE; `visits/{id}` expone `door`; detalle de visita de prueba.
  - [ ] AGENTS.md: fila F84 + sección.
  - [ ] Regresión completa 0 failures.
- **Verificación**: `cd api && bash bin/run-tests.sh`.

## TSK-F84-07: Purga sala 12 y verificación en vivo
- **Trazabilidad**: RF-107.3.
- **Pasos**:
  - [ ] `systemctl stop cerraduras-warehouse-recorder` → `php bin/warehouse-purge.php --room=12` →
        `systemctl start cerraduras-warehouse-recorder`.
  - [ ] Verificar: sala vacía no aparecen visitas nuevas; una detección fantasma acaba en `NOISE`
        (oculta); una entrada real (movimiento) se conserva; replay de visita DOOR coincide con el vídeo.
- **Verificación**: consultas a BD + panel `/almacen`.

## Orden de ejecución (F84)

```
F84-01 (migración) ─> F84-02 (clasificador) ─> F84-03 (motor) ─┬─> F84-04 (controladores) ─> F84-05 (replay)
                                                                └─> F84-06 (runner/AGENTS) ─> F84-07 (purga)
```

## Estado de ejecución (F84)

- [ ] TSK-F84-01 migración `0122`
- [ ] TSK-F84-02 clasificador `PresenceEvidence`
- [ ] TSK-F84-03 motor (evidencia + NOISE)
- [ ] TSK-F84-04 controladores (filtro + door)
- [ ] TSK-F84-05 `visit-playback.js`
- [ ] TSK-F84-06 runner BLOCK 57 + AGENTS + regresión
- [ ] TSK-F84-07 purga sala 12 + verificación en vivo

---

# Fase 85: Modelo de detección del pack almacén (RF-109…RF-114)

## TSK-F85-01: Migración `0123` — contexto de re-entrada
- **Trazabilidad**: RF-112.3.
- **Archivo(s)**: `api/migrations/0123_warehouse_reentry_context.sql`.
- **Pasos**:
  - [ ] `ALTER TABLE room_types ADD COLUMN IF NOT EXISTS warehouse_reentry_context_seconds INT UNSIGNED NOT NULL DEFAULT 300`.
  - [ ] `UPDATE room_types SET warehouse_reentry_context_seconds=300 WHERE code='ALMACEN_BEBIDAS'`.
  - [ ] Idempotente; sin tocar `warehouse_visits.outcome` (ya admite `NOISE`, `0122`).
- **Verificación**: `php api/bin/migrate.php` + `DESCRIBE room_types`.

## TSK-F85-02: Motor `WarehouseRecordingDecision` (modelo y fallbacks)
- **Trazabilidad**: RF-109.1–109.4, RF-110.1–110.5.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingDecision.php`,
  `api/tests/Unit/WarehouseRecordingDecisionTest.php`.
- **Pasos**:
  - [ ] `IDLE` sigue siendo el único que crea visita con los 3 disparadores (dedupe).
  - [ ] `QR_PENDING + X_EXPIRED` → `IDLE` con `STOP+DISCARD EXT+INT`, `VISIT_NO_SHOW`, `CLOSE_VISIT`
    (antes `EXTERIOR_ONLY` para trigger `QR`); marcar `EXTERIOR_ONLY`/`A_DISCARD_EXT` como deprecados.
  - [ ] `EXIT_PENDING + PRESENT` → `MARK_EXIT`(prev) + `STOP_EXT`(prev) + `CREATE_VISIT`(PRESENCE) +
    `CONFIRM_ENTRY` + `START_EXT`/`START_INT` + `CLEAR_DEADLINES` → `RECORDING_INSIDE` (visita nueva).
  - [ ] Mantener `DOOR_OPEN`/`DOOR_CLOSE` no-op en `QR_PENDING`/`RECORDING_INSIDE`.
  - [ ] Tests unit: QR+apertura+presencia=1 visita QR; QR sin entrada descarta todo; DOOR sin
    presencia descarta; re-entrada tras ABSENT = 2 visitas; segundo `DOOR_OPEN` no duplica.
- **Verificación**: `php api/tests/Unit/WarehouseRecordingDecisionTest.php` + BLOCK 58.

## TSK-F85-03: Servicio `WarehouseRecordingService` (re-entrada y evidencia)
- **Trazabilidad**: RF-109.4, RF-112.1.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/tests/Unit/WarehouseReentryTest.php`.
- **Pasos**:
  - [ ] Procesar en orden `A_STOP_EXT`(prev) → `A_CREATE_VISIT`(nueva) → `A_START_*`(nueva) para no
    mezclar `visit_id`.
  - [ ] `presenceEvidenceConfirmed()`: añadir contexto de re-entrada (`entry_trigger IN ('DOOR','QR')`,
    `outcome='ENTERED'`, `exited_at >= now - warehouse_reentry_context_seconds`, `id <> visita actual`)
    → real aunque el episodio tenga 1 `move`.
  - [ ] No usar contexto para los fantasmas sin ciclo real (siguen `NOISE`).
- **Verificación**: `php api/tests/Unit/WarehouseReentryTest.php` + BLOCK 58.

## TSK-F85-04: Guarda del recorder (evitar doble ffmpeg)
- **Trazabilidad**: RF-109.4.
- **Archivo(s)**: `api/bin/warehouse-recorder.php`.
- **Pasos**:
  - [ ] No arrancar un `PENDING` si el mismo `device_id` ya tiene una fila `RECORDING`.
  - [ ] El EXTERIOR anterior (stop solicitado) se para en el tick y el nuevo arranca en el siguiente
    (~1 s).
  - [ ] Test/verificación manual: en la re-entrada no quedan dos ffmpeg del mismo `device_id`.
- **Verificación**: `php -l api/bin/warehouse-recorder.php` + inspección `ps`/BD.

## TSK-F85-05: API — recuperación acotada y apertura manual
- **Trazabilidad**: RF-111.2–111.4.
- **Archivo(s)**: `api/public/index.php` (rutas `sensors/refresh`, `door/open`).
- **Pasos**:
  - [ ] `sensors/refresh`: permitir la sonda con `door_stale && last_door_event_at > status_probed_at`
    aunque el cooldown esté vigente; `reason:'unresolved_transition'` (aditivo).
  - [ ] `door/open`: emitir `EV_DOOR_OPEN` (`source='panel'`) tras abrir; respuesta aditiva
    `visit_started`.
  - [ ] Mantener presupuesto/backoff compartido; sin temporizadores.
- **Verificación**: BLOCK 58 HTTP.

## TSK-F85-06: Panel `/almacen` (visibilidad y auto-recuperación)
- **Trazabilidad**: RF-113, RF-111.3.
- **Archivo(s)**: `api/public/almacen.html`, `api/public/assets/almacen.js`.
- **Pasos**:
  - [ ] Filtro de resultados con opción `NOISE` + checkbox "mostrar descartes"
    (`include_noise=1`/`include_no_show=1`).
  - [ ] Disparar **una** `refreshSensors` al observar `live.door_stale===true` (una vez por
    transición), sin temporizador; mantener la del arranque.
  - [ ] Reverificar croquis/replay (sin regresiones de F67/F68/F84).
- **Verificación**: BLOCK 58 (estáticos) + prueba manual en `/almacen`.

## TSK-F85-07: Runner BLOCK 58 + AGENTS + regresión
- **Trazabilidad**: RF-114.
- **Archivo(s)**: `api/bin/run-tests.sh`, `AGENTS.md`.
- **Pasos**:
  - [ ] **BLOCK 58** con marcadores F85: re-entrada = 2 visitas; QR sin entrada descarta todo;
    `reason:"unresolved_transition"`; `door/open` dispara el motor; filtro `NOISE` en UI; guarda del
    recorder.
  - [ ] AGENTS.md: fila F85 + sección de resumen.
  - [ ] Regresión completa 0 failures.
- **Verificación**: `cd api && bash bin/run-tests.sh`.

## TSK-F85-08: Verificación en vivo (sala 12)
- **Trazabilidad**: RF-109, RF-111.
- **Pasos**:
  - [ ] Abrir panel → `Actualizar estado` recupera el `CLOSED` real si la puerta está cerrada.
  - [ ] Ciclo: entrar (apertura) → salir (`ABSENT`) → re-entrar ≤ M → **2 visitas** en el listado.
  - [ ] Cerrar puerta: el croquis pasa a `PUERTA CERRADA` (o se recupera con la sonda acotada).
- **Verificación**: consultas a BD + panel `/almacen`.

## Orden de ejecución (F85)

```
F85-01 (migración) ─> F85-02 (motor) ─┬─> F85-03 (servicio/evidencia) ─> F85-04 (recorder)
                                       ├─> F85-05 (API refresh/door) ─> F85-06 (panel)
                                       └─> F85-07 (runner/AGENTS) ─> F85-08 (verificación en vivo)
```

## Estado de ejecución (F85)

- [x] TSK-F85-01 migración `0123`
- [x] TSK-F85-02 motor `WarehouseRecordingDecision`
- [x] TSK-F85-03 servicio/evidencia
- [x] TSK-F85-04 guarda del recorder
- [x] TSK-F85-05 API refresh/door
- [x] TSK-F85-06 panel `/almacen`
- [x] TSK-F85-07 runner BLOCK 58 + AGENTS + regresión (**512 passed, 0 failed, 2 skipped**)
- [x] TSK-F85-08 verificación en vivo (sonda real `reason:"ok"`; la re-entrada física queda pendiente de prueba del operador)

---

# Fase 86: Puerta fiel ante reportes repetidos (RF-115)

## TSK-F86-01: Decisión `refresh` + efectos en `IotSessionService`
- **Trazabilidad**: RF-115.1–115.3, RF-115.5.
- **Archivo(s)**: `api/src/Domain/Presence/SensorEventDecision.php`,
  `api/src/Domain/Presence/IotSessionService.php`.
- **Pasos**:
  - [x] `SensorEventDecision::REFRESH`: PROXIMITY TUYA con mismo valor e instante nuevo y
    `meta.source !== 'resync'`.
  - [x] `IotSessionService`: refresca `last_door_event_at` y `last_open_at`/`last_close_at` sin
    cambiar `door_state`; audita `discard_reason='refresh'`; dispara post-commit (luz + motor).
- **Verificación**: units + BLOCK 59.

## TSK-F86-02: Re-entrada con contexto de puerta
- **Trazabilidad**: RF-115.4.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingService.php`.
- **Pasos**:
  - [x] `presenceEvidenceConfirmed()`: exigir `iot_sessions.door_state='OPEN'` para el atajo de
    re-entrada de RF-112; sin puerta abierta se aplica F84 sin cambios.
- **Verificación**: BLOCK 59 + prueba en vivo.

## TSK-F86-03: Tests
- **Trazabilidad**: RF-115.1–115.5.
- **Archivo(s)**: `api/tests/Unit/SensorEventDecisionTest.php`,
  `api/tests/Unit/IotSessionServiceTest.php`.
- **Pasos**:
  - [x] `refresh` real; `noop` para resync/simulado; presencia mismo valor sigue `noop`.
  - [x] `IotSessionService`: refresh no cambia `door_state`, actualiza frescura y alimenta al motor;
    resync no refresca ni alimenta.
- **Verificación**: `php tests/Unit/SensorEventDecisionTest.php` +
  `php tests/Unit/IotSessionServiceTest.php`.

## TSK-F86-04: Runner BLOCK 59 + AGENTS + regresión
- **Trazabilidad**: RF-115.6.
- **Archivo(s)**: `api/bin/run-tests.sh`, `AGENTS.md`.
- **Pasos**:
  - [x] **BLOCK 59** con marcadores F86 (decisión `REFRESH`, `doorRefreshed`, contexto de puerta en
    la evidencia) + units.
  - [x] AGENTS.md: fila F86 + sección.
  - [x] Regresión completa 0 failures (**519 passed, 0 failed, 2 skipped**).
  - [x] Verificación en vivo: un `CLOSED` real repetido limpia `door_stale` (`discard_reason='refresh'`);
    un `OPEN` real en reposo crea visita `DOOR` (cubierto por unit `IotSessionServiceTest` T5b).
- **Verificación**: `cd api && bash bin/run-tests.sh`.

## Estado de ejecución (F86)

- [x] TSK-F86-01 decisión `refresh` + efectos
- [x] TSK-F86-02 re-entrada con contexto de puerta
- [x] TSK-F86-03 tests unit
- [x] TSK-F86-04 runner BLOCK 59 + AGENTS + regresión + verificación en vivo

---

# Fase 87: Veracidad de presencia y limpieza de grabaciones (RF-116…RF-121)

## TSK-F87-01: `presence_stale` en el estado y el croquis
- **Trazabilidad**: RF-116.1–116.3.
- **Archivo(s)**: `api/src/Http/Controllers/WarehouseStateController.php`,
  `api/public/assets/croquis-logic.js`.
- **Pasos**:
  - [ ] `presenceStaleSeconds()` (def. 180) + `live.presence_stale`; `occupied` falso si stale.
  - [ ] `croquis-logic.js`: `presence_stale` → chip "SIN DATOS" y `personInside=false`.
- **Verificación**: `node tests/Unit/croquis-logic.test.js`.

## TSK-F87-02: Evidencia reforzada
- **Trazabilidad**: RF-117.1–117.4.
- **Archivo(s)**: `api/src/Domain/Warehouse/PresenceEvidence.php`,
  `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/migrations/0124_warehouse_evidence_retention.sql`,
  `api/tests/Unit/PresenceEvidenceTest.php`.
- **Pasos**:
  - [ ] `isConfirmed` sin `min_events`; `static_seconds` def. 1800.
  - [ ] Migración `0124` (static 1800 + retention_days 1), idempotente.
  - [ ] Consulta de evidencia: mantiene `moves`/`doorEvent`; `events` pasa sin efecto.
- **Verificación**: `php tests/Unit/PresenceEvidenceTest.php`.

## TSK-F87-03: Grabación fiel al ciclo de puerta
- **Trazabilidad**: RF-118.1–118.3.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingDecision.php`,
  `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/tests/Unit/WarehouseRecordingDecisionTest.php`.
- **Pasos**:
  - [ ] `A_ENSURE_RECORDING` en `RECORDING_INSIDE + DOOR_OPEN`.
  - [ ] Servicio: arranca EXT+INT solo si no hay PENDING/RECORDING de la visita.
- **Verificación**: `php tests/Unit/WarehouseRecordingDecisionTest.php`.

## TSK-F87-04: Descarte robusto y limpieza
- **Trazabilidad**: RF-119.1–119.3.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/bin/warehouse-recorder.php`.
- **Pasos**:
  - [ ] `requestDiscard` sobre todo estado `<> 'DISCARDED'`.
  - [ ] Recorder: fase de descarte de `SAVED`/`PENDING`/`FAILED` (borra fichero + póster).
  - [ ] Fix `started_at` (B6) y finalización de `PENDING` descartados (B7).
  - [ ] Limpieza puntual de los 410 clips NOISE `SAVED`.
- **Verificación**: `php` + `node`; BLOCK 60.

## TSK-F87-05: Retención automática
- **Trazabilidad**: RF-120.1–120.3.
- **Archivo(s)**: `docs/systemd/cerraduras-warehouse-retention.{service,timer}`,
  `start-all.sh`, `stop-all.sh`.
- **Pasos**:
  - [ ] Service (oneshot) + timer (diario 04:00).
  - [ ] `start-all.sh` enable --now con guarda; `stop-all.sh` stop del timer.
- **Verificación**: `systemd-analyze verify` si disponible; BLOCK 60 estático.

## TSK-F87-06: Runner BLOCK 60 + AGENTS + regresión
- **Trazabilidad**: RF-121.1–121.4.
- **Archivo(s)**: `api/bin/run-tests.sh`, `AGENTS.md`.
- **Pasos**:
  - [ ] **BLOCK 60** con marcadores F87 + units.
  - [ ] AGENTS.md: fila F87 + sección.
  - [ ] Regresión completa 0 failures + verificación en vivo.
- **Verificación**: `cd api && bash bin/run-tests.sh`.

## Estado de ejecución (F87)

- [x] TSK-F87-01 `presence_stale` estado + croquis
- [x] TSK-F87-02 evidencia reforzada + migración 0124
- [x] TSK-F87-03 grabación en door open
- [x] TSK-F87-04 descarte robusto + limpieza
- [x] TSK-F87-05 retención automática
- [x] TSK-F87-06 runner BLOCK 60 + AGENTS + regresión + verificación en vivo

---

# Fase 88: Presencia robusta por fusión de sensores (RF-122…RF-126)

## TSK-F88-01: Worker de movimiento de cámaras
- **Trazabilidad**: RF-122.
- **Archivo(s)**: `api/bin/camera-motion-worker.js`,
  `docs/systemd/cerraduras-camera-motion.service`, `start-all.sh`, `stop-all.sh`.
- **Pasos**:
  - [ ] Worker Node (ffmpeg por cámara vía go2rtc, diff de frames, histéresis, reconexión).
  - [ ] Unit systemd + alta en arranque/parada.
- **Verificación**: `node tests/Unit/camera-motion-worker.test.js`.

## TSK-F88-02: Endpoint `/almacen-api/motion` + migración 0125
- **Trazabilidad**: RF-123.1/123.2, RF-124.
- **Archivo(s)**: `api/migrations/0125_device_last_motion.sql`, `api/public/index.php`,
  `api/src/Http/Controllers/WarehouseCameraController.php`,
  `api/src/Http/Controllers/WarehouseStateController.php`.
- **Pasos**:
  - [ ] Migración `0125` (`devices.last_motion_at`).
  - [ ] Ruta `POST /almacen-api/motion` (valida CAMERA de almacén y actualiza).
  - [ ] Exponer `last_motion_at`/`motion_active` en cámaras y `live`.
- **Verificación**: BLOCK 61 (HTTP/BD).

## TSK-F88-03: Fusión en el pipeline IoT
- **Trazabilidad**: RF-123.3–123.6.
- **Archivo(s)**: `api/src/Domain/Warehouse/WarehouseRecordingServiceInterface.php`,
  `api/src/Domain/Warehouse/WarehouseRecordingService.php`,
  `api/src/Domain/Presence/SensorEventDecision.php`,
  `api/src/Domain/Presence/IotSessionService.php`.
- **Pasos**:
  - [ ] `latestMotionAt(roomId, position)`.
  - [ ] `UNCORROBORATED` + parámetro `physicalEvidence` en `decide()`.
  - [ ] `IotSessionService` calcula evidencia (cámara interior / puerta) y la pasa.
- **Verificación**: `php tests/Unit/SensorEventDecisionTest.php`,
  `php tests/Unit/IotSessionServiceTest.php`.

## TSK-F88-04: Diagnóstico de fusión
- **Trazabilidad**: RF-125.1.
- **Archivo(s)**: `api/bin/presence-fusion-report.php`.
- **Pasos**:
  - [ ] Informe de solo lectura (eventos vs `last_motion_at`, conteo `applied`/`uncorroborated`).
- **Verificación**: ejecución manual `php bin/presence-fusion-report.php`.

## TSK-F88-05: Documentar hardware (MC400D + 24G)
- **Trazabilidad**: RF-125.2.
- **Archivo(s)**: `design.md §52.6`, `docs/ops.md` (si procede).
- **Pasos**:
  - [ ] Procedimiento de revisión del contacto de puerta y recalibración del 24G.
- **Verificación**: revisión documental.

## TSK-F88-06: Runner BLOCK 61 + AGENTS + regresión
- **Trazabilidad**: RF-126.
- **Archivo(s)**: `api/bin/run-tests.sh`, `api/tests/Unit/*`, `AGENTS.md`.
- **Pasos**:
  - [ ] BLOCK 61 (marcadores F88) + units.
  - [ ] AGENTS.md: fila F88 + sección.
  - [ ] Regresión 0 failures + verificación en vivo (sala vacía sin visitas/grabaciones).
- **Verificación**: `cd api && bash bin/run-tests.sh`.

## Estado de ejecución (F88)

- [x] TSK-F88-01 worker de movimiento + systemd
- [x] TSK-F88-02 endpoint + migración 0125 + exposición
- [x] TSK-F88-03 fusión IoT
- [x] TSK-F88-04 diagnóstico
- [x] TSK-F88-05 hardware
- [x] TSK-F88-06 runner BLOCK 61 + AGENTS + regresión + verificación en vivo

---

# Fase 89 — Firmware productivo R35D-B (RF-127…RF-131)

## TSK-F89-01: Crear el sketch productivo desde el base
- **Trazabilidad**: RF-127.
- **Archivo(s)**: `docs/esp32-qr-reader/scanner-relay-prod-r35d.ino`.
- **Pasos**:
  - [x] Copiar `scanner-relay-prod-12v-robusto-lowpower.ino` como base.
  - [x] Conservar WiFiManager/NVS, `device-cred`, TLS/CA, NTP, health, heartbeat,
        command-queue, identify, announce, watchdog, brownout, prioridad QR y
        keep-alive.
  - [x] No cambiar endpoints ni contratos HTTP.

## TSK-F89-02: Sustituir el lector USB por el R35D-B
- **Trazabilidad**: RF-128.1, RF-128.2, RF-129.
- **Archivo(s)**: `scanner-relay-prod-r35d.ino`.
- **Pasos**:
  - [x] Eliminar el host USB y sus callbacks.
  - [x] `Serial1.begin(9600, SERIAL_8N1, 18, 17)` en `setup()`, DIR=16 LOW,
        `setRxBufferSize(1024)`.
  - [x] Parser ASCII + CRLF, sin filtro de puntos, `QR_MIN_LEN=8`,
        cooldown de 2 s del mismo token.
  - [x] Enviar a `/api/v1/qr/validate`; abrir solo con HTTP 200.
  - [x] Sin token hardcodeado; telemetría a `/api/v1/devices/qr-rejected`.

## TSK-F89-03: Cerradura GPIO15 activo-alto no bloqueante
- **Trazabilidad**: RF-128.3, RF-128.4.
- **Archivo(s)**: `scanner-relay-prod-r35d.ino`.
- **Pasos**:
  - [x] Reposo LOW desde la primera línea de `setup()`.
  - [x] Secuencia del proveedor en tarea FreeRTOS dedicada.
  - [x] `checkLock` de 5 ms sin solaparse con la apertura.
  - [x] Serializar red mientras `relayPulsing`.

## TSK-F89-04: LEDs externos y pulsador GPIO21
- **Trazabilidad**: RF-128.5…RF-128.7.
- **Archivo(s)**: `scanner-relay-prod-r35d.ino`.
- **Pasos**:
  - [x] Rojo GPIO1 / verde GPIO2; reposo rojo ON, apertura verde 3 s.
  - [x] Diagnóstico de arranque por LED rojo, sin usar el verde.
  - [x] Identify + factory reset de WiFi en GPIO21 (`INPUT_PULLUP`).

## TSK-F89-05: Tests y documentación
- **Trazabilidad**: RF-131.
- **Archivo(s)**: `api/tests/Unit/R35dProductionSketchTest.php`,
  `docs/hardware/esp32-s3-r35d-pinmap.md`,
  `docs/esp32-qr-reader/r35d-basic-test.md`,
  `.specs/specs/{requirements,design,contracts}.md`.
- **Pasos**:
  - [x] Unit estático del sketch.
  - [x] Actualizar pinmap, informe de pruebas y specs.
  - [x] Compilar `esp32:esp32:esp32s3usbotg`.
  - [ ] Regresión completa `bash api/bin/run-tests.sh` (entorno local).
  - [ ] Validación física en la placa nueva (operador).

## Estado de ejecución (F89)

- [x] TSK-F89-01 sketch base + producción conservada
- [x] TSK-F89-02 R35D-B UART1
- [x] TSK-F89-03 cerradura GPIO15
- [x] TSK-F89-04 LEDs + GPIO21
- [x] TSK-F89-05 unit estático + docs + compilación
- [ ] Regresión completa y prueba física en la placa


# Fase 93 — Tareas

## TSK-F93-01: Presencia confirmada vs candidata
- **Trazabilidad**: RF-154.1/154.2.
- **Archivos**: `api/src/Domain/Presence/RadarPresenceDecision.php`,
  `api/src/Domain/Presence/IotSessionService.php`.
- [x] `apply` solo con confirmación (PRESENT y ABSENT).
- [x] Candidatos auditados sin mutar la sesión.
- [x] Modo por override en salas normales.

## TSK-F93-02: Consistencia y horizonte temporal
- **Trazabilidad**: RF-154.3/154.4.
- **Archivos**: `IotSessionService.php`, `PresenceEventRepository.php`,
  `PresenceEventRepositoryInterface.php`, fakes de test.
- [x] Decisión bajo `lockByRoomId()`.
- [x] `listForRoomSince()` con horizonte calculado.
- [x] `updateMetaJson()` para adjuntar la decisión.

## TSK-F93-03: Puerta Zigbee fiel
- **Trazabilidad**: RF-155.
- **Archivos**: `SensorEventDecision.php`.
- [x] REFRESH solo con `meta.entity=contact` en Zigbee.
- [x] `contact` cacheado en otros payloads ⇒ noop.

## TSK-F93-04: Snapshot de configuración del radar
- **Trazabilidad**: RF-156.2.
- **Archivos**: `ZigbeeMqttMessageMapper.php`.
- [x] `meta.settings` acotado (7 claves), sin payload completo.

## TSK-F93-05: Calibración Zigbee
- **Trazabilidad**: RF-156.1/156.3/156.4/156.5.
- **Archivos**: `ZigbeeRadarCalibrationService.php`, `bin/zigbee-ingress/publish-json.js`,
  `public/index.php`.
- [x] Status/set por transporte.
- [x] Publicación con allowlist + read-back por push.
- [x] Persistencia solo con confirmación.

## TSK-F93-06: Paneles
- **Trazabilidad**: RF-157.
- **Archivos**: `RoomLiveController.php`, `public/dashboard.html`,
  `public/assets/croquis-logic.js`.
- [x] `/live` aditivo `presence_decision`.
- [x] Etiquetas honestas en `/dashboard`.
- [x] Croquis prioriza `CANDIDATE_ABSENT`.
- [x] Modal Zigbee (avanzados) y ocultación de la prueba de paseo Tuya.

## TSK-F93-07: Captura/replay
- **Trazabilidad**: RF-158.1/158.2.
- **Archivos**: `bin/sensor-capture.php`.
- [x] Captura JSONL con eventos, settings, decisión y marcas.
- [x] `--analyze` sin efectos.

## TSK-F93-08: Tests y regresión
- **Trazabilidad**: RF-158.3.
- **Archivos**: `tests/Unit/{RadarPresenceDecisionTest,SensorEventDecisionTest,
  ZigbeeMqttMessageMapperTest,ZigbeeRadarCalibrationTest,croquis-logic.test.js}`,
  `bin/run-tests.sh` (BLOCK 66).
- [x] Regresión: **706 passed, 0 failed, 16 skipped** (API sin desplegar F93).
- [ ] Repetir tras el despliegue para ejecutar el bloque HTTP condicional.

## TSK-F93-09: Documentación y calibración física
- **Trazabilidad**: RF-156.5/RF-158.4.
- **Archivos**: `docs/ops-sensores.md`, `docs/ops.md`, `AGENTS.md`.
- [x] Procedimiento de captura y matriz de pruebas.
- [ ] Ejecutar la matriz en la sala real y registrar los valores elegidos.

## Estado de ejecución (F93)

- [x] TSK-F93-01 … TSK-F93-07 implementadas.
- [x] TSK-F93-08 regresión local en verde.
- [ ] TSK-F93-08 verificación HTTP tras despliegue.
- [ ] TSK-F93-09 pruebas físicas y elección de parámetros finales.


# Fase 94 — Tareas

## TSK-F94-01: Validador y catálogo
- **Trazabilidad**: RF-159.2/159.4.
- **Archivos**: `api/src/Domain/Sensors/SensorCalibrationValidator.php`,
  `api/public/assets/sensor-tests.json`,
  `api/tests/Unit/SensorCalibrationValidatorTest.php`.
- [x] 11 reglas puras + validación del catálogo.
- [x] Test unitario (43 checks).

## TSK-F94-02: Corridas y contexto
- **Trazabilidad**: RF-160.1/160.3.
- **Archivos**: `SensorRunStore.php`, `SensorContextBuilder.php`,
  `api/tests/Unit/SensorRunStoreTest.php`.
- [x] JSON + JSONL atómicos, 0600, whitelist de id.
- [x] Contexto: dispositivos, estado vivo, eventos, settings y efectos.
- [x] Test unitario (17 checks).

## TSK-F94-03: Endpoints
- **Trazabilidad**: RF-159.1/159.3, RF-160.2.
- **Archivos**: `api/public/index.php`.
- [x] `/sensores` + `context`, `events`, `run/*`, `step/*`, `runs`, `get`, `export`.
- [x] Validación server-side con el catálogo del repositorio.

## TSK-F94-04: UI
- **Trazabilidad**: RF-159.1/159.5, RF-160.2/160.3.
- **Archivos**: `api/public/sensores.html`, `api/public/assets/sensor-wizard.js`.
- [x] Wizard por pasos, notas, PASS/FAIL/SKIP, progreso.
- [x] Calibración Zigbee embebida.
- [x] Eventos en vivo (BD, solo pestaña visible).
- [x] Listado, apertura y exportación de corridas.

## TSK-F94-05: Verificación
- **Trazabilidad**: RF-159/160.
- **Archivos**: `api/bin/run-tests.sh` (BLOCK 67), specs y docs.
- [x] BLOCK 67 estático + HTTP condicional.
- [x] Regresión completa tras el despliegue (**727 passed, 0 failed, 13 skipped**).
- [ ] Ejecución física de la matriz con el operador.

## Estado de ejecución (F94)

- [x] TSK-F94-01 … TSK-F94-04 implementadas.
- [x] Prueba de humo local del flujo completo (run → step → check → finish).
- [x] Regresión en producción (**727 passed, 0 failed**).
- [ ] Uso en campo con el operador.


# Fase 95 — Tareas

## TSK-F95-01: Polaridad automática
- **Trazabilidad**: RF-162.
- **Archivos**: `DoorPolarity.php`, `ZigbeeMqttEventProcessor.php`,
  `SensorWizardController::polarity`, `DeviceRepository::updateMeta`.
- [x] Inversión por dispositivo en el ingress.
- [x] Endpoint y corrección del estado de sesión.
- [x] Tests unitarios de polaridad.

## TSK-F95-02: Preflight e intentos
- **Trazabilidad**: RF-163/164.
- **Archivos**: `SensorContextBuilder::preflight`, `SensorRunStore` (lock,
  active attempt), `SensorWizardController`.
- [x] Detección de dispositivos y plan.
- [x] Ventana explícita, intento inmutable, 409 por sala.

## TSK-F95-03: Radar y luz
- **Trazabilidad**: RF-165/166/167.
- **Archivos**: `SensorCalibrationValidator` (`radar_inside`, `radar_outside`,
  `light_test`), `SensorWizardController::tune`, `switchTest`.
- [x] Detección física real y margen de fading.
- [x] Ajuste por push y verificación de efectos.
- [x] Luz con telemetría + confirmación humana.

## TSK-F95-04: Veredicto y reposo
- **Trazabilidad**: RF-167.
- **Archivos**: `SensorVerdict.php`, `SensorWizardController::finish/soak`.
- [x] Matriz por dispositivo.
- [x] `SKIP`/`UNVERIFIED` no verdes.
- [x] Reposo diferido sin proceso de fondo.

## TSK-F95-05: UI universal
- **Trazabilidad**: RF-162…RF-167.
- **Archivos**: `sensores.html`, `sensor-wizard-v2.js`, `sensor-tests-v2.json`.
- [x] Tira de 3 dispositivos, preflight, 5 tarjetas, veredicto.
- [x] Sin modo experto; panel técnico plegado; accesibilidad.

## TSK-F95-06: Verificación
- **Trazabilidad**: RF-162…RF-167.
- **Archivos**: `bin/run-tests.sh` BLOCK 68, specs, docs.
- [x] Unitarios y flujo HTTP con datos reales/sin hardware.
- [x] Regresión en producción (**791 passed, 0 failed, 13 skipped**).
- [x] Evidencia por intento, temporizadores y luz con telemetría fresca.
- [ ] Prueba física en `almacenZigbee`.

## TSK-F96-01: Modelo y migración
- **Trazabilidad**: RF-168…RF-172.
- **Archivos**: `migrations/0130_access_keys_nfc.sql`.
- [x] Tablas, índices y roles operativos.
- [x] Migración aplicada sin tocar tablas previas.

## TSK-F96-02: Dominio y API
- **Trazabilidad**: RF-168…RF-172.
- **Archivos**: `Domain/AccessKeys/*`, `AccessKeyController`, `NfcCardController`,
  `QrController`, `WorkerQrController`, `public/index.php`.
- [x] CRUD de fichas y llaves; validez y permisos.
- [x] Validación QR/NFC y auditoría.
- [x] Compatibilidad con endpoints de lector existentes.

## TSK-F96-03: Panel
- **Trazabilidad**: RF-168…RF-172.
- **Archivos**: `public/panel/index.html`.
- [x] Llaves, Fichas NFC y Accesos; descarga de QR; enlace desde trabajador.

## TSK-F96-04: Verificación
- **Trazabilidad**: RF-168…RF-172.
- **Archivos**: `tests/Unit/AccessKeyTokenTest.php`, `bin/run-tests.sh` BLOCK 69.
- [x] Unitarios de token.
- [x] Regresión completa: **773 passed, 0 failed, 15 skipped**.

## TSK-F96-05: Diagnóstico físico del R35D-B
- **Trazabilidad**: RF-173.
- **Archivos**: `docs/esp32-qr-reader/r35d-tag-probe.ino`,
  `firmware/r35d-tag-probe/`, `docs/esp32-qr-reader/r35d-tag-probe.md`,
  `docs/esp32-qr-reader/r35d-serial-observe.py`,
  `tests/Unit/R35dTagProbeSketchTest.php`.
- [x] Sketch de solo lectura, sin WiFi/API/NVS y con GPIO15 en LOW.
- [x] Volcado HEX/ASCII y `ALIVE`; runbook con respaldo/restauración.
- [x] Compilación `esp32:esp32:esp32s3usbotg`.
- [x] Unit estático: 14 checks.
- [ ] Prueba física pendiente: QR de control + llavero EM (dispositivo apagado).

---

# Fase 97: ESP-cerradura y ESP-imán

## TSK-F97-01: Especificación y modelo

**Trazabilidad**: RF-174, RF-175

- [x] Documentar variantes, canal de puerta y máquina de estados.
- [x] Migración 0131: backfill `CERRADURA` y columnas de firmware.
- [x] Validación `CERRADURA|IMAN` en `Device`/`DeviceService`.
- [x] Alta manual, reclamación de fábrica y panel con selector de variante.
- [x] Test unitario `EspVariantTest.php`.

**Verificación**: `php tests/Unit/EspVariantTest.php`.

## TSK-F97-02: Telemetría de firmware

**Trazabilidad**: RF-175

- [x] Heartbeat acepta y persiste variante/versión.
- [x] Respuesta `variant_mismatch` sin alterar el subtipo.
- [x] El sketch ESP-imán declara `IMAN`/`2.4-iman-pulse10`.

**Verificación**: heartbeat con variante distinta devuelve true.

## TSK-F97-03: Canal SSE de puerta

**Trazabilidad**: RF-176

- [x] `ImanEventStreamController` con autenticación individual.
- [x] Resolución del sensor Zigbee del pack y snapshot contiguo.
- [x] Eventos ordenados, sin replay y sin polling a Tuya.
- [x] Ruta bypass `/dashboard-api/door-events`.

**Verificación**: 401/403/409 y snapshot con credencial válida.

## TSK-F97-04: Firmware ESP-cerradura

**Trazabilidad**: RF-174

- [x] Copia exacta del sketch productivo en `docs` y `firmware/esp-cerradura`.

**Verificación**: hash idéntico al sketch anterior.

## TSK-F97-05: Firmware ESP-imán

**Trazabilidad**: RF-174, RF-177

- [x] Controlador de salida con perfil de ensayo continuo en tarea dedicada (950/50 conservado para revertir).
- [x] Máquina `UNSYNCED/HOLDING/WAIT_OPEN/OPEN/CLOSING`.
- [x] Cliente SSE dedicado con `since_id`, `contiguous` y gracia de enlace.
- [x] Diagnóstico sin pulso; QR autorizado libera.
- [x] Conservación de WiFi/NVS al flashear.

**Verificación**: compilación `esp32:esp32:esp32s3usbotg` y pruebas de banco.

## TSK-F97-06: Regresión y pruebas HTTP

- [x] BLOCK 70 del runner: alta con/sin subtipo, reclamación IMAN,
  heartbeat y autenticación del SSE.

**Verificación**: `bash bin/run-tests.sh` con 0 fallos.

## TSK-F97-07: Publicación y carga física

- [x] Integrar en producción y aplicar migración.
- [x] Respaldar flash del ESP del proyecto en `oficina`
  (`/home/oficina/esp-backups/r35d-pre-f97-20261029-131734.bin`, 16 MB).
- [x] Compilar y cargar `firmware/esp-iman` (app en 0x10000, 115200 baudios).
- [x] Verificar arranque, credencial, pack (`PACK_ZIGBEE`), variante IMAN,
  heartbeat y snapshot SSE `contiguous=true` con estado `CLOSED` → `HOLDING`.
- [ ] Prueba física de retención, apertura, cierre y temperatura.

---

# Fase 98: Panel de gestión de llaves (/llaves)

## TSK-F98-01: Rol key_manager, scopes y guardas de sesión

**Trazabilidad**: RF-178, RF-179

- [ ] Añadir `key_manager` a `CrmUser::ROLES`.
- [ ] Mapear en `AuthApiKeyMiddleware::scopesForRole()` exactamente
  `workers:read`, `workers:write`, `worker-roles:read`, `rooms:read`,
  `keys:read`, `keys:write`.
- [ ] Denegar `nfc-cards:write`, `audit:read`, `rooms:write`, `qr:*` y
  `locks:*` a `key_manager`.
- [ ] Hacer `CrmSessionMiddleware` consciente del rol: `/llaves*` admite
  `key_manager|admin`; `/panel*` admite `admin|operator|viewer`.
- [ ] Redirección a `/llaves/login` sin sesión y a `/llaves` para
  `key_manager` que intente `/panel`.

**Archivos**: `api/src/Domain/Crm/CrmUser.php`,
`api/src/Http/Middlewares/AuthApiKeyMiddleware.php`,
`api/src/Http/Middlewares/CrmSessionMiddleware.php`,
`api/public/index.php`.

**Verificación**: unit de `scopesForRole`; `GET /panel` con cookie
`key_manager` no devuelve el panel; `/llaves` sin sesión redirige.

## TSK-F98-02: Migración 0132, scopes de llaves y endpoint de fichas

**Trazabilidad**: RF-179, RF-182

- [ ] Migración `0132` idempotente: documentar `key_manager` y ampliar scopes
  de `api_clients` con `rooms:write`.
- [ ] Cambiar `/api/v1/keys/*` de `rooms:read`/`rooms:write` a
  `keys:read`/`keys:write`.
- [x] Añadir `GET /api/v1/llaves/nfc-available` (`keys:read`) que devuelve solo
  `{id, number}` de fichas `AVAILABLE`.
- [ ] Mantener `admin`/`operator` sin cambios funcionales.

**Archivos**: `api/migrations/0132_key_manager_panel.sql`,
`api/migrations/0133_crm_user_role_key_manager.sql`,
`api/public/index.php`, `api/src/Http/Controllers/AccessKeyController.php`
(o controlador específico de fichas disponibles).

**Verificación**: unit del endpoint (solo `AVAILABLE`, sin códigos) y HTTP con
`key_manager` (200) y sin sesión (401).

## TSK-F98-03: Rutas y estructura de la UI /llaves

**Trazabilidad**: RF-178, NFR-F98.1

- [ ] Servir `public/llaves/index.html` en `GET /llaves`.
- [ ] Servir `public/llaves/login.html` en `GET /llaves/login`.
- [ ] Servir assets de `public/llaves/` en `GET /llaves/{path}` sin salir del
  directorio.
- [ ] Shell accesible: dos apartados grandes, cabecera con usuario y salir,
  mensajes claros, responsive, foco visible y targets grandes.

**Archivos**: `api/public/index.php`, `api/src/Http/Controllers/CrmController.php`
(o controlador de páginas de llaves), `api/public/llaves/index.html`,
`api/public/llaves/login.html`, `api/public/llaves/assets/*`.

**Verificación**: carga de las tres rutas, login/logout y redirección sin
sesión; revisión de teclado y contraste.

## TSK-F98-04: Empleados

**Trazabilidad**: RF-180

- [ ] Listado con búsqueda por nombre y tarjetas legibles.
- [ ] Alta por pasos: nombre, rol existente y notas.
- [ ] Edición y baja lógica con confirmación.
- [ ] Tras crear, ofrecer crear llave con el empleado preseleccionado.
- [ ] No borrar historial ni llaves al dar de baja.

**Archivos**: `api/public/llaves/index.html`,
`api/public/llaves/assets/llaves.js`, `api/public/llaves/assets/llaves.css`.

**Verificación**: flujo HTTP de alta/edición/baja con `key_manager`; la llave
de un empleado inactivo sigue denegando la apertura.

## TSK-F98-05: Listado y filtros de llaves

**Trazabilidad**: RF-181

- [ ] Listar etiqueta, titular, tipo, número de ficha, caducidad y estado.
- [ ] Filtros de búsqueda, estado y tipo.
- [ ] Mostrar “compartida” para titular `ROLE`, sin inventar trabajador.
- [ ] No renderizar códigos de ficha ni tokens.

**Archivos**: `api/public/llaves/assets/llaves.js`,
`api/public/llaves/assets/llaves.css`.

**Verificación**: filtros combinados y revisión de que el DOM no contiene
tokens ni códigos.

## TSK-F98-06: Asistente de creación

**Trazabilidad**: RF-182

- [ ] Paso 1: empleado activo o rol compartido, con aviso de llave compartida.
- [ ] Paso 2: QR o ficha; fichas desde `/api/v1/llaves/nfc-available`.
- [ ] Paso 3: permisos precargados desde `/api/v1/keys/defaults`, editables;
  caducidad local del hotel convertida a UTC.
- [ ] Paso 4: resumen y `POST /api/v1/keys`.
- [ ] Ante `409` de ficha no disponible: mensaje claro y recarga de fichas sin
  perder el formulario.

**Archivos**: `api/public/llaves/assets/llaves.js`,
`api/public/llaves/assets/llaves.css`, `api/public/llaves/index.html`.

**Verificación**: flujo HTTP de llave QR y llave ficha; simulación de ficha
ocupada entre pasos → `409` y recarga.

## TSK-F98-07: QR, ficha, edición y revocación

**Trazabilidad**: RF-183, RF-184

- [ ] Mostrar y descargar el QR solo al crear o regenerar; no recuperarlo
  después.
- [ ] Regenerar con advertencia de que el QR anterior deja de funcionar.
- [ ] Indicar el número de ficha física a entregar, sin su código.
- [ ] Editar etiqueta, caducidad, permisos y ficha (solo NFC).
- [ ] Revocar con confirmación; titular y tipo no editables.

**Archivos**: `api/public/llaves/assets/llaves.js`,
`api/public/llaves/assets/llaves.css`, `api/public/llaves/index.html`.

**Verificación**: descarga PNG, regeneración invalidando el token anterior,
edición y revocación; intento de cambiar titular/tipo no disponible en UI.

## TSK-F98-08: Tests y regresión

**Trazabilidad**: RF-178…RF-184, NFR-F98.1…NFR-F98.4

- [ ] Unit de roles/permisos: `key_manager` exacto y `admin|operator|viewer`
  con `/panel`.
- [ ] Unit del endpoint `nfc-available`: solo `AVAILABLE`, solo `id`/`number`.
- [ ] BLOCK HTTP F98: login `key_manager`, CRUD empleado, llave QR, ficha
  disponible, `409` de ficha no disponible, denegación de `/panel`,
  denegación de `POST /api/v1/nfc-cards`, `403` sin sesión y regeneración.
- [ ] Regresión completa con `bash bin/run-tests.sh` en verde.
- [ ] Comprobar que no hay llamadas Tuya, pollers ni cambios en sensores.

**Archivos**: `api/tests/Unit/KeyManagerRoleTest.php`,
`api/tests/Unit/NfcAvailableTest.php`, `api/bin/run-tests.sh` (BLOCK 71).

**Verificación**: `bash bin/run-tests.sh` con 0 fallos y revisión de
trazabilidad RF/TSK.

## TSK-F98-09: Identidad corporativa Vía Valentia

**Trazabilidad**: RF-185, NFR-F98.5, NFR-F98.6

- [x] Añadir `assets/via-valentia-logo.png` (181×56, PNG transparente).
- [x] Crear `assets/brand-tokens.css` con azul `#0c4b7f`, oro `#dea139` y
  neutros cálidos.
- [x] Cargar tokens en `index.html` y `login.html`; mapearlos en `llaves.css`
  y en el CSS inline del login con valores de respaldo.
- [x] Sustituir el icono genérico por el logo corporativo en login y cabecera.
- [x] Mantener semántica de estados, contraste, foco y tamaños accesibles.
- [x] Ampliar BLOCK 71: assets, enlaces, PNG local, ausencia de dependencia
  externa y HTTP 200 de los nuevos estáticos.

**Archivos**: `api/public/llaves/{login,index}.html`,
`api/public/llaves/assets/{brand-tokens.css,llaves.css,via-valentia-logo.png}`,
`api/bin/run-tests.sh`.

**Verificación**: `node --check` del JS, `bash -n` del runner, `php
tests/Unit/KeyDeskAccessTest.php` y regresión completa con 0 fallos.


# Fase 96 — Tareas

## TSK-F96-01: Calidad de distancia
- **Trazabilidad**: RF-170.
- **Archivos**: `RadarDistanceQuality.php`, `attempt/events`, tests.
- [x] Evaluación pura y exposición en la API.

## TSK-F96-02: Planificador
- **Trazabilidad**: RF-171.
- **Archivos**: `RadarCalibrationPlanner.php`, `SensorWizardController`.
- [x] Separación por distancia + comportamiento + límites.
- [x] Tests unitarios.

## TSK-F96-03: Sesión y verificación cruzada
- **Trazabilidad**: RF-172.
- **Archivos**: `SensorWizardController::radarCalibrate`, validador.
- [x] Medidas interior/exterior, ajuste, reentrada y restauración.
- [x] Ventana reiniciada tras ajuste y reentrada excluida del exterior.

## TSK-F96-04: UI
- **Trazabilidad**: RF-173.
- **Archivos**: `sensor-wizard-v2.js`, `sensor-tests-v2.json`.
- [x] Distancia/calidad visibles, botones medir/ajustar/reentrada/restaurar.

## TSK-F96-05: Verificación
- [x] Regresión en producción (**835 passed, 0 failed, 13 skipped**).
- [ ] Prueba física de calibración en `almacenZigbee`.

## TSK-F97-08: Estado físico independiente del ciclo

**Trazabilidad**: RF-186.1..RF-186.6

- [x] Migración `0134_room_sensor_state.sql` con backfill conservador.
- [x] `RoomSensorStateRepository` y escritura transaccional en `IotSessionService`.
- [x] SSE del imán lee la proyección física, no `iot_sessions`.
- [x] Confirmación manual con barrera y polaridad invalidante.
- [x] `RoomCycleResetter` intacto (no borra la proyección).

**Verificación**: `RoomSensorStateRepositoryTest` y regresión.

## TSK-F97-09: Ciclo de vida SSE y telemetría

**Trazabilidad**: RF-186.7..RF-186.8

- [x] Reconexión inmediata tras `close`.
- [x] Reproducción ordenada de eventos perdidos tras un hueco.
- [x] Validación del estado HTTP.
- [x] Gracia de enlace sin depender de `connected()`.
- [x] Heartbeat con estado del actuador y canal.
- [x] Panel identifica subtipo, firmware, imán y salida.

**Verificación**: unit estático y prueba de banco.

## TSK-F97-10: Diagnóstico eléctrico

- [ ] Medir tensión en bornes del imán con `output_on=true`.
- [ ] Contrastar GPIO15, etapa de salida y alimentación.
- [ ] Confirmar fuerza y ciclo apertura/cierre.

---

## F100 — Tareas de implementación OTA

- [x] **TSK-F100-01** Migración aditiva `0135_firmware_ota.sql` con catálogo y operaciones.
- [x] **TSK-F100-02** Máquina de estados pura `FirmwareOperationState`.
- [x] **TSK-F100-03** Repositorios de releases y operaciones; servicio de orquestación.
- [x] **TSK-F100-04** Endpoints de panel y de dispositivo con autenticación vinculada.
- [x] **TSK-F100-05** Publicación inmutable de binarios (`bin/firmware-publish.php`).
- [x] **TSK-F100-06** Panel: selector de variante habilitado, lanzamiento al guardar,
      acción «Actualizar firmware» y estado de operación.
- [x] **TSK-F100-07** Bloque OTA en ambos sketches + anuncio de capacidad en heartbeat.
- [x] **TSK-F100-08** Unit test `FirmwareOtaTest.php` y actualización de `EspVariantTest`.
- [ ] **TSK-F100-09** Verificar la tabla de particiones real (ota_0/ota_1/otadata) y
      compilar ambos sketches con `arduino-cli` (requiere toolchain/hardware).
- [ ] **TSK-F100-10** Pruebas físicas: upgrade de cada variante, conversión en ambos
      sentidos, corte de red/alimentación y rollback.

## F101 — Tareas de corrección del formulario de dispositivos

- [x] **TSK-F101-01** Segmentos de tipo y variante reactivos con `:class`/`:aria-checked`.
- [x] **TSK-F101-02** Aviso de variante efectiva, cambio solicitado y capacidad OTA.
- [x] **TSK-F101-03** Guardado atómico: OTA antes del PATCH y compensación con `cancel`.
- [x] **TSK-F101-04** Reutilizar una operación ya solicitada sin duplicarla.
- [x] **TSK-F101-05** Conservar `error.code` en `api()` y traducir errores de dispositivo.
- [x] **TSK-F101-06** Cancelación de operaciones `WAITING` desde la tarjeta.
- [x] **TSK-F101-07** Unit test `PanelDeviceEditTest.php` y regresión F96–F100.


# Fase 102 — Tareas

## TSK-F102-01: Medición y planificador
- [x] `RadarMeasurement` con ventana, configuración y suficiencia.
- [x] Planificador con protección del interior y reentrada fallida.
- [x] Tests unitarios.

## TSK-F102-02: Operaciones y servicio
- [x] `publish`/`confirm` separados.
- [x] `radar/state` y `radar/operation`.
- [x] Reconciliación de confirmación tardía y baseline restore.

## TSK-F102-03: UI
- [x] Fuente única `/radar/state`.
- [x] Acciones desde `next_actions`.
- [x] Refresco por nodos y versión de asset.

## TSK-F102-04: Verificación
- [x] Regresión **867/0/13** y BLOCK 68B.
- [ ] Prueba física completa.

# Fase 103 — Tareas

## TSK-F103-01: Especificación
- [x] RF-207..RF-212 y contratos aditivos.

## TSK-F103-02: Dominio
- [x] `RadarEvidencePolicy` (seed y guardas sobre señal cruda).
- [x] `RadarMeasurement` con `state_hold`, `transition` y `outcomeForPhase`.
- [x] Frescura de candidatos en `IotSessionService` (RF-161).

## TSK-F103-03: Controlador
- [x] Seed crudo, ventana de 30 s y guarda con `presence_stale_seconds`.
- [x] `reentry_not_clear`, snapshot de efectos y `start_measure` en reentrada.
- [x] `OUTSIDE_PASS` sin candidatos → `DONE/PASS`.
- [x] Ajuste de reentrada → `OUTSIDE_FIXED`.

## TSK-F103-04: Validador v2
- [x] Autoridad de la sesión F102 y efectos antes de reentrada.

## TSK-F103-05: UI
- [x] Estado crudo en vivo, textos de orden correcto y cache-bust.

## TSK-F103-06: Verificación
- [x] Units F103 + BLOCK 68B + regresión.
- [ ] Prueba física completa en `/sensores`.

# Fase 104 — Tareas

## TSK-F104-01: Especificación
- [x] RF-213..RF-218, diseño §104, contratos §F104.

## TSK-F104-02: Dominio
- [x] `RadarMeasurement` con respaldo de distancia del seed (`state_hold`).
- [x] `RadarCalibrationPlanner::planFromOutsidePoint()` (punto medio I/P,
      márgenes, `outside_already_clear`, parada segura, sensibilidad).
- [x] Units `RadarMeasurementTest`, `RadarCalibrationTest` y `RadarWizardV3Test`.

## TSK-F104-03: Controlador
- [x] Sesión v3 (`outside_point_v1`), fases `OUTSIDE_MEASURE`/`OUTSIDE_VERIFY`.
- [x] Acciones `start_measure`/`finish_measure` para el punto exterior.
- [x] `outside_already_clear`: si no detecta, mantiene el alcance.
- [x] Persistencia de la calibración confirmada y `config_version` condicional.
- [x] Restauración segura y migración de `OUTSIDE_SCAN`.

## TSK-F104-04: UI
- [x] Catálogo y textos del punto exterior; sin «camina hasta que te pierda».
- [x] Medición estática y lectura de `I/P/R`.
- [x] Mensajes de `outside_already_clear` y `no_distance_separation`.

## TSK-F104-05: Verificación
- [x] `RadarWizardV3Test` + `SensorCalibrationValidatorTest` v3.
- [x] BLOCK 68C y regresión completa.
- [ ] Prueba física en sala 14 (barrido real, verificación, reentrada, pasada).

# Fase 104.3 — Tareas

## TSK-F104.3-01: Polaridad estable
- [x] `DoorPolarityEvidence` puro y tests.
- [x] `polarity()` usa la última evidencia `CLOSED`, no el último evento.
- [x] `force` para inversión manual y respuesta con `basis/changed`.

## TSK-F104.3-02: Arranque de puerta
- [x] `confirmDoorClosedForAttempt()` con barrera.
- [x] `startAttempt('door')` captura `initial_live=CLOSED`.

## TSK-F104.3-03: UI
- [x] Validar solo con `waiting_for != 'close'`.
- [x] Botón **Invertir polaridad y repetir** en secuencia invertida.

## TSK-F104.3-04: Verificación
- [x] Units `DoorPolarityEvidenceTest`, `AttemptEvidenceTest`, regresión.
- [x] BLOCK 68D.
- [ ] Prueba física con puerta cerrada y repetición desde estado OPEN.

# Fase 104.3.1 — Detección real de la polaridad

## TSK-F104.3.1-01: Evidencia por valor crudo
- [x] `DoorPolarityEvidence::infer()` usa el valor crudo más reciente del
      dispositivo, sin filtrar por estado canónico ni por polaridad guardada.
- [x] Devuelve `verified`, `raw`, `event_id`, `occurred_at`, `age_seconds` y
      `device_external_id`.
- [x] Regresión del incidente HOTEL1 (crudo `true` con puerta cerrada y `CLOSED`
      histórico) en `DoorPolarityEvidenceTest`.

## TSK-F104.3.1-02: Controlador y contrato
- [x] `polarity()` pasa el IEEE del dispositivo y persiste la evidencia en la
      corrida.
- [x] `attempt/start` responde `409 polarity_unverified` si la comprobación no
      quedó verificada.
- [x] Respuesta aditiva `verified|age_seconds|device_external_id`.

## TSK-F104.3.1-03: UI
- [x] Muestra el valor crudo, su antigüedad y el estado verificado.
- [x] Sin verificar, no ofrece «Empezar ciclos» y pide un ciclo abrir/cerrar.

## TSK-F104.3.1-04: Verificación
- [x] `php api/tests/Unit/DoorPolarityEvidenceTest.php` (34 checks),
      `DoorPolarityTest`, `AttemptEvidenceTest`.
- [x] Prueba física en HOTEL1: puerta cerrada → «Comprobar polaridad» deduce
      `inverted`; abrir ⇒ `OPEN`, cerrar ⇒ `CLOSED`.
- [ ] Regresión `bash api/bin/run-tests.sh` en un entorno con `.env` y BD.

# Fase 104.3.2 — Validación coherente de los ciclos de puerta

## TSK-F104.3.2-01: Autoridad única de secuencia
- [x] `DoorCycleSequence` puro: filtra `PROXIMITY` aplicados, ordena por ms e
      ignora solo cierres anteriores al primer `OPEN`.
- [x] Alternancia estricta después del primer `OPEN`; detecta apertura
      pendiente.
- [x] Devuelve pares, secuencia cruda, secuencia evaluada y diagnóstico.

## TSK-F104.3.2-02: Integración con el contador del intento
- [x] `AttemptEvidence` delega en `DoorCycleSequence` y conserva su contrato.

## TSK-F104.3.2-03: Integración con el veredicto final
- [x] `SensorCalibrationValidator::doorFull()` usa el mismo análisis.
- [x] `sequence` sigue siendo la secuencia cruda; añade `evaluated_sequence` e
      `ignored_leading_closed`.

## TSK-F104.3.2-04: UI y cache busting
- [x] Se elimina el diagnóstico de polaridad basado en `sequence[0]`.
- [x] La versión del JS cambia en `sensores.html`.

## TSK-F104.3.2-05: Verificación
- [x] `DoorCycleSequenceTest`, ampliaciones de `AttemptEvidenceTest` y
      `SensorCalibrationValidatorTest` con la secuencia exacta de HOTEL1.
- [x] BLOCK 68D amplía las guardias.
- [ ] Regresión `bash api/bin/run-tests.sh`.
- [ ] Prueba física final en HOTEL1 con cierre inicial redundante.

# Fase 105 — Tareas

## TSK-F105-01: Dominio de medición por punto
- [x] `RadarPointMeasurement` con lecturas nuevas, deduplicación, conjunto
      coherente y media.
- [x] Unit `RadarPointMeasurementTest`.

## TSK-F105-02: Controlador
- [x] Medición interior/exterior con dos lecturas nuevas y tolerancia 0,30 m.
- [x] Intentos por punto y mensajes de ayuda.
- [x] `point` en `/radar/state` y media como referencia del planificador.
- [x] Restauración limpia los puntos y contadores.

## TSK-F105-03: Planificador
- [x] Medias en lugar de extremos; `outside_not_farther` y `points_too_close`.
- [x] `min_separation` alineado con la tolerancia del punto.

## TSK-F105-04: UI
- [x] Progreso de lecturas, media, dispersión y excluidas.
- [x] Instrucciones «mueve los brazos 5 s sin mover los pies».
- [x] Reintento y diagnóstico tras agotar intentos.

## TSK-F105-05: Verificación
- [x] Units de dominio y planificador.
- [ ] Regresión completa.
- [ ] Prueba física en sala 14.

# Fase 106 — Tareas

## TSK-F106-01: Diagnóstico de ventana
- [x] Añadir `has_reports`, `last_report_at`, `last_report_age_seconds`,
      `last_distance`, `repeated_values` y `window_seconds` a
      `RadarPointMeasurement`.
- [x] Motivos `no_reports` y `not_present`.

## TSK-F106-02: Mensajes del asistente
- [x] Distinguir «El radar no envió datos», «no detecta presencia» y
      «sin lecturas nuevas».
- [x] Instrucción de mover brazos y cuerpo o dar un paso corto.

## TSK-F106-03: UI
- [x] `pointText` muestra mensajes, último reporte, distancia y repetidos.
- [x] Aviso visible cuando la ventana termina con cero mensajes.

## TSK-F106-04: Verificación
- [x] Ampliar `RadarPointMeasurementTest` y `RadarWizardV3Test`.
- [x] BLOCK 68F del runner.
- [ ] Regresión completa.
- [ ] Repetir la prueba física en la sala 14.

# Fase 107 — Tareas

## TSK-F107-01: Conversor externo seguro
- [x] Definición equivalente del ZY-M100-S_2.
- [x] Marca DP 9 con deduplicación por transacción.
- [x] Orden `distance_query` bajo demanda, sin `configure`.
- [x] Backup, instalación y verificación de no-loop en el nodo oficina.

## TSK-F107-02: Evidencia en la ingesta
- [x] `RadarDistanceReport` valida y parsea la marca.
- [x] El mapper adjunta `meta.distance_report` solo a PRESENCE.
- [x] Tests de marcas válidas e inválidas.

## TSK-F107-03: Persistencia separada
- [x] Migración `0136_radar_distance_reports.sql`.
- [x] Repositorio de inserción idempotente y consulta por sala.
- [x] El procesador persiste antes de las decisiones de presencia.

## TSK-F107-04: Consulta bajo demanda
- [x] `distance_query` en la allowlist de publicación.
- [x] Prueba real: una consulta devuelve DP 9 y no deja bucle.

## TSK-F107-05: Verificación
- [x] Units `RadarDistanceReportTest` y ampliación del mapper.
- [x] BLOCK 68G del runner.
- [ ] Regresión completa.
- [ ] Consumo desde el calibrador (F108).

## TSK-F107-06: Algoritmo de punto
- [x] `RadarDistancePointMeasurement` puro.
- [x] Deduplicación por marca, ceros separados y cobertura temporal.
- [x] Media/mediana/dispersión y mayoría coherente.
- [x] Unit `RadarDistancePointMeasurementTest` (26 checks).
- [x] BLOCK 68H del runner.
- [ ] Integración en el flujo de calibración (F108).

## TSK-F107-07: Integración sombra
- [x] `RADAR_DISTANCE_EVIDENCE_MODE=off|shadow|active`.
- [x] `distance_mode`, `distance_point`, `distance_query` aditivos.
- [x] La UI muestra «Distancia del radar (provisional)».
- [x] El resultado no altera las decisiones actuales.

## TSK-F107-08: Consulta al iniciar medición
- [x] `requestRadarDistanceQuery` localiza el radar de la sala.
- [x] Una sola `distance_query` al iniciar `INSIDE`/`OUTSIDE_MEASURE`.
- [x] Resultado guardado en la operación; un fallo no bloquea.
- [x] BLOCK 68I del runner.
- [ ] Validación física con presencia real (F109).

# Fase 108 — Tareas

## TSK-F108-00: Especificación y preparación
- [x] Requisitos, diseño, contratos y tareas F108.
- [x] Registro de versiones y procedimiento de recuperación.
- [x] Worktree aislado.
- [ ] Revisión final antes de tocar producción.

## TSK-F108-01: Ingesta MQTT sostenible
- [x] `spool.pendingStats()` sin recorrer `processed` por mensaje.
- [x] Reconciliación completa solo al arrancar/reconectar.
- [x] Filtro `bridge/logging` y `bridge/health`, configurable.
- [x] `ZIGBEE_SPOOL_MIN_FREE_BYTES` y `maxBytes` sobre cola pendiente.
- [x] Latencia de persistencia expuesta.
- [x] Unit 41 checks y BLOCK 72.
- [x] Desplegado y verificado: pending 0,14–1,09 ms vs full ~836 ms.

## TSK-F108-02: Consulta demostrable
- [x] Definición externa y `toZigbee` verificados.
- [x] Una única consulta publicada con captura debug.
- [x] Resultado: `ZIGBEE_DELIVERY_FAILED`; sin respuesta atribuible.
- [x] `RADAR_DISTANCE_QUERY_ENABLED=false` en producción.
- [x] Documento `docs/hardware/radar-distance-query-f108.md`.
- [x] Conclusión: no usar consulta directa; solo push DP 9.

## TSK-F108-03: Evidencia DP 9
- [x] Conversor solo push, sin consulta ni atribución temporal.
- [x] Parser convierte `query` antiguo a `unattributed`.
- [x] Filas históricas `query` corregidas a `unattributed`.
- [x] `distance_query` retirado de publicador, controlador y servicio.
- [x] `state.json` limpio para no republicar la clave obsoleta.
- [x] Verificado payload real con `push` y sin `distance_query`.
- [x] Pruebas de marca válida, query antigua y mapper.
- [ ] Migración `0137` no necesaria: no hay consulta correlacionada.

## TSK-F108-04: Algoritmo
- [x] Cobertura sobre muestras positivas (`positive_span_seconds`).
- [x] Resultado congelado con `window_end` real y `frozen`.
- [x] Filtro por radar (`device_id`) y configuración (`config_key`).
- [x] Migración aditiva `0137` y persistencia de `config_key`.
- [x] Pruebas de iguales, inestable, cero inicial y filtros.
- [x] Verificado: nuevas filas con `config_key`, `frozen=true` en ventana cerrada y regresión 920/0.

## TSK-F108-05: Autoridad de sesión
- [x] Nueva versión 4 / modelo `distance_evidence_v1` en modo active.
- [x] El MEASURE usa DP 9 para distancia/suficiencia; presencia separada.
- [x] `distancePointAsPoint` adapta al contrato interno.
- [x] `/radar/state` expone `distance_authority`.
- [x] Corridas v3 conservan su comportamiento.
- [x] Unit de adaptación y BLOCK 76.
- [ ] Verificación con sesión v4 real en Fase 10.

## TSK-F108-06: Exterior y presencia
- [x] `outsideEvidenceState`: detección, claro o inconcluso.
- [x] Silencio y ausencia insuficiente no declaran el exterior correcto.
- [x] `outside_already_clear` exige 2 ABSENT explícitos y último ABSENT.
- [x] `VERIFY` exige evidencia de ausencia.
- [x] Presencia y distancia se mantienen separadas.
- [x] Units y BLOCK 77.

## TSK-F108-07: Panel
- [x] Sin instrucciones de movimiento en controlador, UI y catálogo.
- [x] Presencia, autoridad, distancia, comunicación y consulta separadas.
- [x] Consulta directa mostrada como no disponible.
- [x] Resultado congelado y descartes visibles.
- [x] Distancia antigua etiquetada como «por eventos».
- [x] Pruebas de sintaxis y textos.
- [x] BLOCK 78.

## TSK-F108-08: Consulta acotada en medición
- [x] No aplica: Fase 2 no acreditó consulta directa.
- [x] No se envían órdenes `distance_query` en el flujo normal.
- [x] La UI no promete respuesta en tiempo real.
- [x] Heurística `origin=query` eliminada en Fase 3.
- [x] BLOCK 79 de verificación de ausencia de consultas.

## TSK-F108-09: Pruebas y regresión
- [x] Units, integración, UI y latencia.
- [x] `bash bin/run-tests.sh` con 0 fallos (932/0/14).
- [x] SKIP revisados.

## TSK-F109-01: Pausa manual
- [x] Migración `0138` y repositorio.
- [x] API `automation/pause` y estado en preflight.
- [x] Botones en cabecera de `/sensores`.
- [x] Pausa en visitas, grabaciones, recorder, anomalías y luz automática.
- [x] Pruebas y BLOCK 81.

## TSK-F109-02: Luz alcanzable
- [x] Sonda `/get state` con `read-state.js`.
- [x] `startAttempt('light')` bloquea con `switch_unreachable`.
- [x] `switch/test` devuelve `reachable` y la UI no pregunta si no hay respuesta.
- [x] Sonda `/get state`: sin respuesta (`Delivery failed for 61600`).
- [x] Luz recuperada tras ciclo de alimentación; `switch/test` devuelve `reachable:true` y `OFF`.

## TSK-F108-11: Suficiencia de una lectura fresca
- [x] `min_samples=1` y `min_span_seconds=0` para evidencia DP 9.
- [x] Una muestra positiva fresca aceptada; varias exigen coherencia.
- [x] `configKey` SHA-256 de 64 caracteres.
- [x] Tests de una muestra, cero y longitud de huella.
- [x] Desplegado y verificado: huella de 64 caracteres coincide con los ajustes vigentes.

## TSK-F108-10: Despliegue y aceptación
- [x] Migraciones `0136`/`0137` aplicadas.
- [x] Conversor instalado con hash idéntico al repositorio.
- [x] Servicios sanos, sin bucles ni consultas.
- [x] Modo `active` activado; corrida antigua intacta.
- [x] Backup verificado para rollback.
- [ ] Prueba física interior/exterior/reentrada (Fase 10).
- [ ] Evidencia final y cierre.


## TSK-F110-01: Base sin calibrar
- [x] Constante `BASELINE` y `resetToBaseline()`.
- [x] `startRun`/`resetRun` restauran y archivan la calibración anterior.
- [x] Error `radar_baseline_failed` si no hay confirmación.
- [x] Unit de la base.

## TSK-F110-02: Modelo solo interior
- [x] Sesión v5 `distance_inside_only_v1`.
- [x] `insideOnlyCandidate()` con margen 0,10 y rejilla 0,15.
- [x] Mediana lateral: no rechaza la dispersión de los pasos de 20–30 cm.
- [x] `lowerCandidate()` con protección del margen interior.
- [x] Aplicación del candidato al aprobar el interior, también desde «Continuar».
- [x] Exterior solo por presencia y reducción paso a paso.
- [x] Motivos y textos del panel.
- [x] Catálogo con pasos laterales 20–30 cm.
- [x] BLOCK 82 y JS válido.
- [ ] Prueba física interior/exterior/reentrada.
- [x] Regresión completa local: 950 passed, 0 failed, 14 skipped.
- [ ] Despliegue y prueba física.

## TSK-F110-03: Preparación limpia y repetible
- [x] Script `api/bin/sensor-test-prepare.php` con backup, abandono de corridas,
  limpieza de calibraciones y reanudación de pausa.
- [x] Runbook en `docs/ops-sensores.md` §12.
- [x] Referencia obligatoria en `AGENTS.md`.
- [x] Runbook ejecutado: corrida `14-20261102T142312Z-bc03b9`, base 6,0 m, pausa off, luz OFF alcanzable.

## TSK-F110-04: Evidencia exterior solo presencia
- [x] Normalizar `outside_valid`/`outside_pass` con `presence_absent`.
- [x] Validador `radarOutsideV2` para `distance_inside_only_v1`.
- [x] Test de ausencia suficiente, detección y ausencia insuficiente.
- [ ] Verificación física.

## TSK-F110-05: Reentrada y luz
- [x] Textos de reentrada sin pedir salir ni esperar a perder presencia.
- [x] `switch/test` con fallback `probeSwitch` y `reachability_source`.
- [x] Test de validador y comprobaciones de runner.
- [ ] Verificación física de luz (corrida preparada `14-20261102T150939Z-ac8d02`).

## TSK-F110-06: Estabilidad final del radar
- [x] Semilla de la primera subfase y ventana de 60 s.
- [x] Referencia interior por mediana.
- [x] `OUTSIDE_PASS` avanza sin pasada extra.
- [x] Limpieza de evidencia al iniciar medición.
- [x] Persistencia completa del candidato.
- [x] Margen 0,10 con rejilla y mínimo 0,6.
- [x] DP9 solo positivos, solo push y configuración obligatoria.
- [x] Retención DP9 30 días.
- [x] Timeout de UI y reinicio de radar por corrida.
- [ ] Prueba física final.


## F111 — Calibración interior mínima y verificación exterior fiable

- [x] TSK-F111-01: sonda real y marcador DP 1 en el conversor.
  - Verificación: `p1|...|1|PRESENT` y `p1|...|2|ABSENT` estables; DP 9 intacto.
- [x] TSK-F111-02: candidato interior mínimo sin margen fijo.
  - Verificación: 3,39 → 3,45; 3,45 → 3,45; bajada 3,60 → 3,45.
- [x] TSK-F111-03: parser `RadarPresenceReport`.
  - Verificación: `RadarPresenceReportTest` 24 checks.
- [x] TSK-F111-04: persistencia `radar_presence_reports` (migración 0139).
  - Verificación: `php bin/migrate.php` + tabla e índices.
- [x] TSK-F111-05: mapper y processor registran `meta.presence_report`.
  - Verificación: `ZigbeeMqttMessageMapperTest` (DP1, DP1+DP9, inválido).
- [x] TSK-F111-06: separar configuración, presencia real y comunicación.
  - Verificación: `latestPresenceReport()` + `presence_report` en `/radar/state`.
- [x] TSK-F111-07: evaluador exterior con reloj inyectado.
- [x] TSK-F111-08: reentrada auténtica y confirmación del punto interior.
- [x] TSK-F111-09: ajustes acotados e invalidación por configuración.
- [x] TSK-F111-10: UI, validador final y textos.
- [x] TSK-F111-11: BLOCK 83 y regresión completa.
- [ ] TSK-F111-12: despliegue y prueba física de aceptación.

## F112 — Diagnóstico de luz Zigbee y prueba de luz reanudable

Trazabilidad: RF-261…RF-269. Sin polling Tuya. Sin cambios en puerta/radar.

### Bloque 1 — Base
- [x] TSK-F112-01: evidencia de la corrida de referencia y copia verificable.
  - Verificación: `docs/ops/f112-bloque1-base.md` + `SHA256SUMS`.
- [x] TSK-F112-02: congelar alcance y contratos en las specs.

### Bloque 2 — Evidencia persistente
- [x] TSK-F112-03: migración `0140_switch_command_evidence.sql`.
  - Verificación: tabla e índices en BD; migración idempotente.
- [x] TSK-F112-04: registro de operaciones en `switch/test` mediante
  `SwitchCommandEvidenceRepository`, con `operation_id` idempotente y veredicto.
  El gateway sigue sin persistir: solo publica y declara pendiente.
  - Verificación: `SwitchCommandEvidenceTest` (83 checks) + veredicto puro.
- [x] TSK-F112-05: contexto de infraestructura con fuentes `unavailable`.
- [x] TSK-F112-06: `switch/diagnostics` y `switch/diagnostics/export`.
- [x] TSK-F112-07: retención con script y timer.
  - Verificación: purga respeta días configurados y `0` conserva.

### Bloque 3 — Calibrador
- [x] TSK-F112-08: fases persistidas de `light` y transiciones validadas.
- [x] TSK-F112-09: panel `/sensores` con preparación, aviso de encendido
  automático, confirmaciones y reanudación.
- [x] TSK-F112-10: compatibilidad con intentos antiguos de luz.

### Bloque 4 — Documentación
- [x] TSK-F112-11: `docs/ops/diagnostico-luz-zigbee.md` y referencias en
  `AGENTS.md`, `docs/ops-sensores.md` y `docs/ops-zigbee.md`.

### Bloque 5 — Regresión
- [x] TSK-F112-14: base ya aplicada sin push (`confirmed_by=stored_state`).
  - Verificación: `RadarBaselineTrustTest` (21 checks); corridas encadenadas
    dejan de devolver `409 radar_baseline_failed`.
- [x] TSK-F112-12: volcado previo, BLOCK nuevo y regresión completa con 0
  fallos.
  - Verificación: BLOCK 84 (F112) + regresión completa; volcado en
    `/root/cerraduras-backups/db-f112-20261103T121705Z.sql.gz` (14 MB, 43 tablas).

### Bloque 7 — Reducción progresiva exterior
- [x] TSK-F112-20: `nextReduction` con 4 rondas, suelo 1,00 m y rejilla.
- [x] TSK-F112-21: controlador aplica y confirma cada ronda.
- [x] TSK-F112-22: evidencia DP1 refuerza la detección de la ventana.
- [x] TSK-F112-23: `inside_only` en `/radar/state` y panel.
- [ ] TSK-F112-24: prueba física de reducción progresiva.

### Bloque 6 — Cierre
- [x] TSK-F112-15: evidencia cerrada ante fallo y log `light_order_failed`.
- [x] TSK-F112-16: reconciliación idempotente sin republicar.
- [x] TSK-F112-17: fase `READY_TO_TURN_OFF` y acción `turn_off`.
- [x] TSK-F112-18: antiduplicado en panel y esperas acotadas.
- [x] TSK-F112-19: confirmación humana en `switch_command_evidence`.
- [ ] TSK-F112-13: publicación final y corrida completa del usuario.

---

# F113 — Fichas NFC por texto plano en el lector R35D-B

Trazabilidad: RF-270…RF-275. Sin cambios de firmware ni polling Tuya.

## Fase 0 — Especificación
- [x] TSK-F113-01: requisitos, diseño, contrato y tareas congelados.
  - Verificación: `requirements.md`, `design.md`, `contracts.md`, `tasks.md`.

## Fase 1 — Backend
- [x] TSK-F113-02: clasificación de credencial en `QrController`.
  - Verificación: `CredentialFormatTest` 21 checks; token con puntos y ficha no
    se confunden.
- [x] TSK-F113-03: normalización hex en `NfcCardService` y `validateFicha`.
  - Verificación: 8/10 hex se normalizan a mayúsculas; el resto solo se recorta.
- [x] TSK-F113-04: auditoría de ficha y motivos de denegación.
  - Verificación: `validateFicha` existente registra `credential_type='NFC'` y
    reutiliza los motivos de `authorise`/`deny`; unitarios 94/94 sin fallos.

## Fase 2 — Datos de prueba
- [x] TSK-F113-05: ficha `EM-00EFA5BB` y llave NFC de Josue (worker 172).
  - Verificación: ficha 209 `ASSIGNED` (`current_key_id=468`), llave 468
    `ACTIVE`, permiso `room_type_id=6` (`ALMACEN_BEBIDAS`); sin código en claro
    en BD.

## Fase 3 — Pruebas HTTP
- [x] TSK-F113-06: casos válido/desconocido/sin llave/revocado/caducado/sin
  permiso en BLOCK 69.
  - Verificación: 8 cheques F113 PASS (ficha normalizada, auditoría, errores y
    limpieza) en tres ejecuciones.
- [x] TSK-F113-07: regresión completa (`bash bin/run-tests.sh`) con 0 fallos.
  - Verificación: **995 passed, 0 failed, 12 skipped** sobre `d9c14a2`
    (incluye los 8 cheques F113). Se corrigieron dos comprobaciones F95
    obsoletas (`data.fresh` tras F112) y los timeouts de `run/start`/`run/reset`
    frente al baseline del radar.

## Fase 4 — Prueba física
- [x] TSK-F113-08: lectura del llavero real, apertura y evidencia en
  `docs/hardware/r35d-nfc-ficha-20261103.md`.
  - Verificación: apertura confirmada por el operador; `key_access_events`
    756 `NFC OK`, `access_events` 8094/8095, sesión 573.

## Fase 5 — Cierre
- [x] TSK-F113-09: verificar/restaurar `CERRADURA 2.6-ota` y documentar.
  - Verificación: device 23 declara `CERRADURA 2.6-ota`; respaldo completo y
    binarios con SHA-256 en el runbook de evidencia.
- [x] TSK-F113-10: actualizar la tabla de fases de `AGENTS.md`.

---

# F114 — Salida con puerta abierta y reentrada por radar

Trazabilidad: RF-280…RF-285. Sin cambios de calibración del radar ni polling.

## Fase 0 — Especificación
- [x] TSK-F114-01: requisitos, diseño, contratos y tareas congelados.
  - Verificación: `requirements.md`, `design.md`, `contracts.md`, `tasks.md`.

## Fase 1 — Modo de presencia
- [x] TSK-F114-02: `rooms.presence_mode_override='mixed'` en la sala 14.
  - Verificación: `/almacen-api/state?room_id=14` muestra
    `live.presence_mode=mixed`; con puerta cerrada
    `presence_decision.operational_mode=radar_door`.
- [ ] TSK-F114-03: comprobar rollback con `presence_mode_override=NULL`.
  - Verificación: vuelve a `camera_fusion` sin reiniciar workers.
  - Estado: documentado; se probará al cierre de la aceptación física.

## Fase 2 — Croquis
- [x] TSK-F114-04: prioridad `inside → outside (ausencia) → near` en
  `croquis-logic.js`.
  - Verificación: `node tests/Unit/croquis-logic.test.js` 73/73.
- [x] TSK-F114-05: conservar `near` para `CANDIDATE_PRESENT` y apertura reciente.
  - Verificación: casos F114 en el mismo test.

## Fase 3 — Tests
- [x] TSK-F114-06: salida y reentrada con puerta abierta en
  `RadarPresenceDecisionTest.php`.
  - Verificación: 48/48 checks.
- [x] TSK-F114-07: regresión completa (`bash bin/run-tests.sh`).
  - Verificación: **999 passed, 4 failed, 12 skipped**. Los 4 fallos son
    preexistentes al merge (`4d4cec2`) y ajenos a F114: `SwitchCommandEvidenceTest`
    espera `INSERT IGNORE`, F90 encuentra `/home/` en
    `deploy/zigbee/zigbee-reverse-tunnel.service.example` y F91 no encuentra
    `cerraduras-zigbee-tunnel` en `stop-all.sh`. Los units F114 pasan 73/73 y
    48/48.
- [x] TSK-F114-08: prueba HTTP de `/almacen-api/state` con la sala 14.
  - Verificación: `presence_mode=mixed`; con puerta cerrada
    `operational_mode=radar_door`; con puerta abierta el modo pasa a
    `radar_only` (lógica cubierta en `RadarPresenceDecisionTest`).

## Fase 4 — Aceptación física
- [ ] TSK-F114-09: caso A (entrar, salir dejando la puerta abierta) con visita
  cerrada y monigote fuera.
- [ ] TSK-F114-10: caso B (volver con la puerta ya abierta) con visita
  `PRESENCE` nueva.
- [ ] TSK-F114-11: verificar que la puerta cerrada conserva `radar_door`.

## Fase 5 — Cierre
- [x] TSK-F114-12: actualizar la tabla de fases de `AGENTS.md`.
- [ ] TSK-F114-13: desplegar, pushear y documentar la evidencia física.
  - Estado: merge y push hechos; prueba física A/B pendiente.

---

# F115 — Video portero del almacén (`/timbre`)

## Fase 0 — Especificación
- [x] TSK-F115-00: requisitos, diseño y contrato de `/timbre`.

## Fase 1 — Página y ruta
- [x] TSK-F115-01: registrar `GET /timbre` en `api/public/index.php`.
- [x] TSK-F115-02: crear `api/public/timbre.html` con el concepto «PULSADOR»
  (visera, junta de presencia, puerta SVG y pulsador).

## Fase 2 — Lógica y conexión
- [x] TSK-F115-03: `timbre-logic.js` puro (sala por defecto, cámara INTERIOR,
  firma MJPEG, presencia, puerta, cooldown y resultado de apertura).
- [x] TSK-F115-04: `timbre.js` con desplegable, SSE + watchdog + polling,
  cámara manual y pulsador de apertura.

## Fase 3 — Pruebas
- [x] TSK-F115-05: `api/tests/Unit/timbre-logic.test.js` (55 checks).
- [x] TSK-F115-06: BLOCK 85 del runner (assets, ruta, unit, HTTP y 400 seguro).
- [x] TSK-F115-07: `node --check`, `php -l` y `bash -n`.
- [ ] TSK-F115-08: regresión completa `bash bin/run-tests.sh`.
- [ ] TSK-F115-09: prueba manual en tablet/móvil (cámara apagada, sin señal,
  presencia real/stale, puerta abierta/cerrada, un toque y confirmación SSE).

## Fase 4 — Cierre
- [x] TSK-F115-10: actualizar la tabla de fases de `AGENTS.md`.
- [ ] TSK-F115-11: desplegar, pushear y registrar la prueba manual.

**Estado F115:** implementado; prueba manual en dispositivo pendiente.

---

# F117 — Oficina TIMBRADO (`/timbre`)

## Fase 0 — Especificación
- [x] TSK-F117-00: requisitos, diseño y contrato F117.

## Fase 1 — Datos
- [x] TSK-F117-01: migración `0143_timbrado.sql` (tipo, tablas, enlace, retención).
- [x] TSK-F117-02: `bin/setup-timbrado-oficina.php` (sala `oficina` + pack Zigbee).
- [x] TSK-F117-03: ejecutar migración y montaje en producción (sala `oficina`, id 107).

## Fase 2 — Motor
- [x] TSK-F117-04: `TimbreMovementRules`.
- [x] TSK-F117-05: `TimbreRecordingService` (movimientos, grabación, luz, deadlines).
- [x] TSK-F117-06: `RoomRecordingCoordinator` y coordinación con el almacén.
- [x] TSK-F117-07: `IotSessionService` en modo TIMBRADO (`radar_only`, DP1, sin hotelería).
- [x] TSK-F117-08: recorder, retención y descubrimiento de cámaras.

## Fase 3 — API y panel
- [x] TSK-F117-09: `/timbre-api/{state,event-stream,openings,door/open,keys}`.
- [x] TSK-F117-10: panel a dos columnas, una cámara, listado y vídeo.
- [x] TSK-F117-11: modal de creación de llave QR y descarga PNG.
- [x] TSK-F117-12: textos “Oficina” y retirada de “Almacén de bebidas”.

## Fase 4 — Pruebas
- [x] TSK-F117-13: units `TimbreMovementRulesTest` y `timbre-logic.test.js`.
- [x] TSK-F117-14: BLOCK 87 y resolución dinámica de la sala Zigbee.
- [x] TSK-F117-15: regresión completa (1056 passed, 0 failed, 18 skipped).
- [ ] TSK-F117-16: prueba física (entrada, salida, cruce, llave QR, vídeo, luz).

## Fase 5 — Cierre
- [ ] TSK-F117-17: desplegar código, instalar unit de cámaras y pushear.
- [ ] TSK-F117-18: actualizar `AGENTS.md` con el estado final.

**Estado F117:** implementado; migración y montaje aplicados; prueba física pendiente.
# F116 — Apertura remota real desde `/timbre`

## Fase 0 — Especificación
- [x] TSK-F116-00: requirements, design y contracts de F116.

## Fase 1 — Backend
- [x] TSK-F116-01: `RemoteDoorOpenPolicy` (capacidad, versión, payload).
- [x] TSK-F116-02: `CommandQueueRepository::enqueue(..., ?array $payload)` y
  `findRecent()`.
- [x] TSK-F116-03: `WarehouseDoorOpenService` (encolar, deduplicar, auditar sin
  `EV_DOOR_OPEN`).
- [x] TSK-F116-04: ruta `door/open` y heartbeat `remote_open_capable`.
- [x] TSK-F116-05: provider `ESP32` en `AccessEvent`.

## Fase 2 — Firmware
- [x] TSK-F116-06: comando `open` + resultado diferido en `esp-cerradura.ino`.
- [x] TSK-F116-07: poll de comandos cada 2 s con backoff y prioridad del QR.
- [x] TSK-F116-08: heartbeat `remote_open_capable` y versión `2.7-ota`.
- [x] TSK-F116-09: paridad en `scanner-relay-prod-r35d.ino` y copias canónicas.

## Fase 3 — Pruebas y documentación
- [x] TSK-F116-10: `RemoteDoorOpenPolicyTest` (9 checks).
- [x] TSK-F116-11: `F116RemoteOpenTest` (17 checks).
- [x] TSK-F116-12: BLOCK 86 del runner.
- [x] TSK-F116-13: `docs/ops.md` (apertura remota, versión y publicación).
- [ ] TSK-F116-14: regresión completa `bash bin/run-tests.sh`.
- [ ] TSK-F116-15: compilar `CERRADURA 2.7-ota`, publicar y aplicar OTA.
- [ ] TSK-F116-16: prueba física de apertura desde `/timbre`.

**Estado F116:** implementación de código completada; OTA y prueba física
pendientes.

# F118 — Monigote del dashboard en tiempo real por sensores y ficha

## Fase 1 — Lógica pura
- [x] TSK-F118-01: `recentKeyAccess()` en `croquis-logic.js`.
- [x] TSK-F118-02: `resolveDashboardMonigote()` con prioridad inside > ficha > fase > estado.

## Fase 2 — Dashboard
- [x] TSK-F118-03: cargar `croquis-logic.js` y actualizar el monigote en cada tick.
- [x] TSK-F118-04: ventana de ficha (15 s), idle por posición y refresco de 1 s.

## Fase 3 — Frescura
- [x] TSK-F118-05: campos `*_stale`/edades en `/live` y SSE (aditivos).
- [x] TSK-F118-06: fingerprint SSE con los booleanos de frescura.

## Fase 4 — Pruebas y aceptación
- [x] TSK-F118-07: tests de `recentKeyAccess` y `resolveDashboardMonigote`.
- [x] TSK-F118-08: checks estáticos en BLOCK 33.
- [ ] TSK-F118-09: regresión completa `bash bin/run-tests.sh`.
- [ ] TSK-F118-10: prueba física QR de huésped + ficha NFC en STANDARD.

**Estado F118:** implementación de código completada; prueba física pendiente.

## F118.1 — Corrección del salto prematuro y calibración
- [x] TSK-F118-11: holds de cruce/ausencia y prioridad de estados QR.
- [x] TSK-F118-12: overlays atados a la posición (😊/✓ solo INSIDE).
- [x] TSK-F118-13: Zigbee standard respeta F48 en `SensorEventDecision` y `IotSessionService`.
- [x] TSK-F118-14: `radar-apply-profile.php --profile-file`.
- [x] TSK-F118-15: snapshot/restore del perfil radar en `run-tests.sh` + trap.
- [x] TSK-F118-16: `RadarProfileRestoreTest` y tests de resolución.
- [ ] TSK-F118-17: restaurar el perfil de 3 m en PROTO2 y prueba física.
- [ ] TSK-F118-18: regresión completa sin perder la calibración.

## F118.2 — Salida en tiempo real
- [x] TSK-F118-19: heurístico sin presencia posterior al cierre (3 s).
- [x] TSK-F118-20: monigote con `lastCloseAt` y salida visual a 3 s.
- [x] TSK-F118-21: guarda de salida 3 s → 1 s.
- [x] TSK-F118-22: tests de `ExitRuleEvaluator` y `croquis-logic`.
- [ ] TSK-F118-23: prueba física de salida.
- [ ] TSK-F118-24: regresión completa.

## F118.3 — Entrada/salida estable y ficha sin caducidad
- [x] TSK-F118-25: puerta abierta nunca OUTSIDE; umbral estable.
- [x] TSK-F118-26: salida al abrir exige presencia posterior; no entryConfirmed.
- [x] TSK-F118-27: FREE sin estancia/ficha no pinta INSIDE por presencia.
- [x] TSK-F118-28: `key_episode` en /live y SSE + estado local persistente.
- [x] TSK-F118-29: máximo de salida 15 s en backend y monigote.
- [x] TSK-F118-30: tests de resolver, ExitRuleEvaluator y runner.
- [ ] TSK-F118-31: reiniciar API PHP y prueba física completa.

## F118.4 — Cierre a 2,3 s y sincronización total
- [x] TSK-F118-32: `CLOSE_DECISION_MS=2300` en el monigote; entrada conservadora.
- [x] TSK-F118-33: `server_ts` ms en /live y SSE + `serverNow`.
- [x] TSK-F118-34: `KeyEpisodePolicy` server-authoritative y eliminación de localStorage.
- [x] TSK-F118-35: `deriveEpisodesFromSnapshot` para badge determinista.
- [x] TSK-F118-36: tests de política, snapshot, hold y runner.
- [ ] TSK-F118-37: reiniciar API/worker y prueba física con dos dispositivos.

## F119 — Panel CRM v2 y analítica

- [x] TSK-F119-01: sistema de diseño claro, sidebar agrupado y topbar.
- [x] TSK-F119-02: charts.js SVG, format.js y componentes de render.
- [x] TSK-F119-03: dashboard con KPIs, ocupación, actividad, mapa, live y rankings.
- [x] TSK-F119-04: `AnalyticsController` + endpoints `/api/v1/analytics/*`.
- [x] TSK-F119-05: migración `0144_analytics_indexes.sql`.
- [x] TSK-F119-06: trabajadores con timeline, métricas, heatmap y llaves.
- [x] TSK-F119-07: habitaciones con mapa, detalle, sesiones, accesos y dispositivos.
- [x] TSK-F119-08: estancias, QRs, deudas, llaves, NFC, accesos, fábrica, roles,
      monitor, usuarios, API clients, anomalías, salud y configuración.
- [x] TSK-F119-09: búsqueda global, rango de fechas, hash routing y drawer.
- [x] TSK-F119-10: responsive móvil con backdrop y cierre de menú.
- [x] TSK-F119-11: `PanelV2UiTest` + BLOCK 88 del runner.
- [x] TSK-F119-12: regresión completa (1129/0/16) y validación Playwright.
- [ ] TSK-F119-13: prueba de aceptación visual con el operador.

## F120 — Panel CRM v2.1: operación vinculada y calidad

- [x] TSK-F120-01: migración `0145` de auditoría de reapertura.
- [x] TSK-F120-02: `Anomaly::reopen` + servicio + endpoint + tests.
- [x] TSK-F120-03: catálogo de anomalías y componente de información accesible.
- [x] TSK-F120-04: aplicar etiquetas/tooltips en todos los listados y drawers.
- [x] TSK-F120-05: migración `0146` TIPO_NORMAL → STANDARD y limpieza.
- [x] TSK-F120-06: acciones por espacio y `?room=` en `/sensores`.
- [x] TSK-F120-07: contrato de ocupaciones unificadas y tests.
- [x] TSK-F120-08: listado de ocupaciones con duración y medio de acceso.
- [x] TSK-F120-09: corregir QR, deudas, accesos y cierre de estancias.
- [x] TSK-F120-10: expediente de estancia y deep links.
- [x] TSK-F120-11: actualizar módulo F38 y drawer de trabajador.
- [x] TSK-F120-12: analítica de almacén con filtro, resumen y detalle de visita.
- [x] TSK-F120-13: logs de eventos físicos y decisiones del almacén.
- [x] TSK-F120-14: infraestructura común de formularios y selects.
- [x] TSK-F120-15: accesibilidad, móvil y refinamiento visual F119.
- [x] TSK-F120-16: fixture demo idempotente y purga.
- [x] TSK-F120-17: operación de reapertura inicial de anomalías manuales.
- [x] TSK-F120-18: `PanelV2UiTest` + BLOCK 89 + regresión completa.

## F121 — Filtros de listados del panel CRM

- [x] TSK-F121-01: contrato aditivo de filtros en `analytics/accesses` y `debts`.
- [x] TSK-F121-02: backend de filtros de accesos (sala, tipo, trabajador, resultado, fechas).
- [x] TSK-F121-03: `room_id` en el listado de deudas (controlador + repositorio + interfaz).
- [x] TSK-F121-04: frontend de Accesos con sala + tipo unificado y tabla única.
- [x] TSK-F121-05: filtros de QRs (sala, estado, JTI) con límite visible 200.
- [x] TSK-F121-06: filtros de deudas (sala, estado, fechas) con límite visible 200.
- [x] TSK-F121-07: filtros de fichas NFC y llaves (tipo/trabajador).
- [x] TSK-F121-08: filtros del monitor (sala, tipo de evento, resultado).
- [x] TSK-F121-09: `PanelFiltersTest` + extensión de tests existentes.
- [x] TSK-F121-10: BLOCK 90 del runner y regresión completa.

## F122.1 — Restaurar rutas no-Tuya del dashboard

- [x] TSK-F122.1-01: restaurar `GET /dashboard-api/rooms` (selector de habitaciones, almacén, timbre y cameras-live).
- [x] TSK-F122.1-02: restaurar `GET /dashboard-api/mirame`.
- [x] TSK-F122.1-03: guardia en `TuyaRetirementTest` y BLOCK 91 del runner.

## F123 — Llaves de acceso sin bloqueo + sesiones autocurables

- [x] TSK-F123-01: `WorkerSessionReusePolicy` (decide none/reuse/stale) + unit test.
- [x] TSK-F123-02: `AccessKeyService` reutiliza la sesión y responde `session_reused`; sin `already_inside`.
- [x] TSK-F123-03: autocierre por `WORKER_SESSION_STALE_SECONDS` con `WORKER_EXIT (AUTO, stale)`.
- [x] TSK-F123-04: `WorkerQrService` mantiene el 409 del QR maestro y lo audita.
- [x] TSK-F123-05: `WorkerService::closeSession` + `POST /workers/sessions/{id}/close` idempotente y auditado.
- [x] TSK-F123-06: `session_id` aditivo en `/workers/inside` y `current_room`.
- [x] TSK-F123-07: tabla de sesiones abiertas y botón «Cerrar sesión» en `/panel`.
- [x] TSK-F123-08: `.env.example`, `requirements/design/contracts` y AGENTS.
- [x] TSK-F123-09: BLOCK 69 del runner ampliado + regresión completa.

## F124 — Luz al abrir por credencial

- [x] TSK-F124-01: `SwitchService::turnOnForCredentialOpen` con exclusión de almacén/timbrado y best-effort.
- [x] TSK-F124-02: `QrValidateService` enciende tras `gatewayResult.ok` (tipo resuelto).
- [x] TSK-F124-03: `AccessKeyService` enciende tras `openResult.ok` (QR de llave y ficha NFC).
- [x] TSK-F124-04: `WorkerQrService` enciende tras `openResult.ok` (QR maestro).
- [x] TSK-F124-05: wiring de `RoomTypeRepository` y `SwitchService` en `index.php`.
- [x] TSK-F124-06: unit test en `QrValidateServiceTest` (éxito, cerrojo falla, tipos excluidos).
- [x] TSK-F124-07: BLOCK 92 del runner + requirements/design/contracts/AGENTS.
- [x] TSK-F124-08: regresión completa (1210 passed, 0 failed, 14 skipped).
- [ ] TSK-F124-09: prueba física con el sensor de puerta desconectado.

## F125 — Radar Studio (calibración visual y autoajuste)

- [x] TSK-F125-01: `RadarAutoTune` (snap, borde, sensibilidad, reposo, reentrada) + unit.
- [x] TSK-F125-02: `RadarScope` (estadísticas, sugerencias, diagnóstico) + unit.
- [x] TSK-F125-03: `RadarStudioStore` con flock y escritura atómica + unit.
- [x] TSK-F125-04: `RadarStudioController` (`scope`, `profile`, `autotune`).
- [x] TSK-F125-05: rutas aditivas en `index.php` y `apply(..., source)` en el servicio Zigbee.
- [x] TSK-F125-06: `radar-scope.js` (SVG puro y honesto) + unit JS.
- [x] TSK-F125-07: `radar-studio.js` (sliders, preview, aplicar/confirmar, asistentes).
- [x] TSK-F125-08: pestaña Radar Studio en `sensores.html` sin tocar el wizard F95.
- [x] TSK-F125-09: actualizar `requirements/design/contracts/tasks` y AGENTS.
- [x] TSK-F125-10: BLOCK 93 del runner (estático + unit + scope HTTP).
- [ ] TSK-F125-11: prueba física de paseo, reposo y reentrada en el radar real.
- [ ] TSK-F125-12: corrida de regresión completa y validación visual del operador.
## F126 — Control remoto de habitaciones

- [x] TSK-F126-01: `RoomResetService` extraído y `QrTestController` delegando.
- [x] TSK-F126-02: `RoomControlStatusService` (estado individual y resumen).
- [x] TSK-F126-03: `RoomRemoteUnlockService` (lock local vs puerta remota).
- [x] TSK-F126-04: `RoomControlController` + rutas v1 y fachada dashboard.
- [x] TSK-F126-05: panel con columnas de estado y acciones por fila.
- [x] TSK-F126-06: drawer de control remoto, operativas seguras y refresco.
- [x] TSK-F126-07: dashboard con barra de control y modal de estado.
- [x] TSK-F126-08: almacén en el drawer (cámaras, grabación, visitas y directo).
- [x] TSK-F126-09: OTA por sala (estado, actualizar, variante y cancelar).
- [x] TSK-F126-10: `RoomControlTest` + `ResetCleanupTest` (estado, reset, UI, almacén y OTA).
- [x] TSK-F126-11: BLOCK 94 del runner y regresión completa.

## F127 — API unificada y códigos reales de habitación

- [x] TSK-F127-01: `DashboardSessionService` firmado y cookie en `/dashboard`.
- [x] TSK-F127-02: middleware acepta `DASHBOARD-LAN` con scopes limitados.
- [x] TSK-F127-03: dashboard migrado a `/api/v1/rooms/...`.
- [x] TSK-F127-04: `POST /api/v1/rooms/{id}/light` y alias on/off.
- [x] TSK-F127-05: alias `/dashboard-api/rooms/...` con `Deprecation`.
- [x] TSK-F127-06: `GET /api/v1/rooms/by-code/{code}`.
- [x] TSK-F127-07: QR por `room_code`, selector único y `codhab` coherente.
- [x] TSK-F127-08: eliminar secretos hardcodeados de guía y herramienta.
- [x] TSK-F127-09: `DashboardSessionTest`, `F127ApiUnificationTest` y extensión de QR.
- [x] TSK-F127-10: BLOCK 95 del runner y regresión completa.

## F128 — Control de sala por código real

- [x] TSK-F128-01: resolver único `resolveRoomId()` en `RoomControlController`.
- [x] TSK-F128-02: rutas `/api/v1/rooms/by-code/{code}/...` para status/luz/unlock/reset.
- [x] TSK-F128-03: misma lógica, scopes e idempotencia que las rutas por `{id}`.
- [x] TSK-F128-04: `F128ByCodeRoutesTest` + BLOCK 96.
- [x] TSK-F128-05: documentación y compatibilidad.

## F125.1 — Calibración guiada del radar

- [x] TSK-F125.1-01: `RadarGuidedCalibration` (pasos, bloqueo, evaluación, resumen) + unit.
- [x] TSK-F125.1-02: persistencia `wizard-room-<id>.json` y lock en `RadarStudioStore`.
- [x] TSK-F125.1-03: endpoints `GET/POST /radar/wizard` y acciones del wizard.
- [x] TSK-F125.1-04: fallback de presencia cruda en la recomendación de sensibilidad.
- [x] TSK-F125.1-05: `radar-wizard.js` (acciones/estado puro) + unit JS.
- [x] TSK-F125.1-06: stepper, gating, resumen y «Volver a ajustar» en `sensores.html`/`radar-studio.js`.
- [x] TSK-F125.1-07: controles antiguos movidos a «Avanzado (diagnóstico)».
- [x] TSK-F125.1-08: persistencia final con `source=radar-studio-guided-v1`.
- [x] TSK-F125.1-09: BLOCK 97 del runner y documentación.
- [ ] TSK-F125.1-10: prueba física completa (a ojo, paseo, sensibilidad, fuera/dentro/fuera).

## F125.1.1 — Corrección de `persistCalibration` con `$extra`

- [x] TSK-F125.1.1-01: declarar `array $extra = []` en la firma de `persistCalibration()`.
- [x] TSK-F125.1.1-02: `ZigbeeRadarCalibrationPersistTest` (reflexión + PDO falso, sin driver SQLite).
- [x] TSK-F125.1.1-03: ampliar BLOCK 97 y verificar que no hay warning/TypeError.
- [x] TSK-F125.1.1-04: regresión completa y despliegue.

## F125.1.2 — Perfil MQTT por dispositivo

- [x] TSK-F125.1.2-01: `config/zigbee-mqtt-profiles.json` sin secretos.
- [x] TSK-F125.1.2-02: `ZigbeeMqttProfile` (perfil, validación, env, describe) + unit.
- [x] TSK-F125.1.2-03: integración del perfil en `ZigbeeRadarCalibrationService`.
- [x] TSK-F125.1.2-04: integración en `ZigbeeSwitchGateway` (publish y probe).
- [x] TSK-F125.1.2-05: `bin/zigbee-mqtt-profile.php` con backup y confirmación.
- [x] TSK-F125.1.2-06: tests de perfil, radar y switch; BLOCK 98.
- [x] TSK-F125.1.2-07: documentar perfiles y separación dev/producción.
- [x] TSK-F125.1.2-08: asignar `mqtt_profile=dev` al dispositivo 1339 y smoke.
- [x] TSK-F125.1.2-09: regresión completa (1315/0/14) y producción 1884 verificada.

## F125.1.3 — Indicador visual de detección

- [x] TSK-F125.1.3-01: `detectionModel` puro en `radar-scope.js`.
- [x] TSK-F125.1.3-02: banner `#radarDetection` + CSS de estados y pulso.
- [x] TSK-F125.1.3-03: `renderDetection` en `radar-studio.js` y retirada del pill duplicado.
- [x] TSK-F125.1.3-04: anillo/halo rojo tenue y gris en el SVG.
- [x] TSK-F125.1.3-05: tests JS, chequeo estático en BLOCK 97 y documentación.

## F125.1.4/1.5 — Frescura real y Radar Studio en vivo

- [x] TSK-F125.1.4-01: `RadarFreshness` + `RADAR_PRESENCE_STALE_SECONDS`.
- [x] TSK-F125.1.4-02: umbral 30 s en health, status, scope y liveness/integración.
- [x] TSK-F125.1.4-03: `presence_decision.age_seconds/stale` y `radar_stale` en RoomLive/SSE.
- [x] TSK-F125.1.4-04: dashboard muestra `SIN DATOS` con decisión/radar stale.
- [x] TSK-F125.1.5-01: `RadarLiveService` + `/radar/live`.
- [x] TSK-F125.1.5-02: `RadarEventStreamController` SSE + ruta sin Router.
- [x] TSK-F125.1.5-03: SSE/fallback, split scope/wizard, secuencias y render incremental.
- [x] TSK-F125.1.5-04: tick local de edad/stale y preflight del roster cada 5 s.
- [x] TSK-F125.1.5-05: tests, BLOCK 99 y documentación.

## F125.1.6 — Distancia actual en el banner de detección

- [x] TSK-F125.1.6-01: selector puro `RadarLiveDistance`.
- [x] TSK-F125.1.6-02: `latestPositiveForRoom` en `RadarDistanceReportRepository`.
- [x] TSK-F125.1.6-03: campos aditivos de distancia en `/radar/live`.
- [x] TSK-F125.1.6-04: `freshDistance` y textos del banner en `radar-scope.js`.
- [x] TSK-F125.1.6-05: tests PHP/JS, BLOCK 99 y documentación.

## F125.1.7 — Evidencia DP9 realmente fresca en Radar Studio

- [x] TSK-F125.1.7-01: `RadarLiveDistance::evidence()` puro con `marker`, `device_id`, `config_key` y `fresh`.
- [x] TSK-F125.1.7-02: `latestPositiveForDevice()` en `RadarDistanceReportRepository` (reutiliza `latestPositive`).
- [x] TSK-F125.1.7-03: `RadarLiveService` deja de usar `settings.target_distance` como evidencia y publica `distance_evidence`.
- [x] TSK-F125.1.7-04: `/radar/scope` comparte `PresenceView`, `authenticPresence` y publica `distance_evidence`.
- [x] TSK-F125.1.7-05: `RadarScope::diagnose` informa de la edad del último eco.
- [x] TSK-F125.1.7-06: `freshDistance` exige edad; banner `ECO RECIENTE SIN PRESENCIA`; `radar-studio.js` fusiona evidencia.
- [x] TSK-F125.1.7-07: rejilla del modelo en los sliders y texto «solicitado → aplicado».
- [x] TSK-F125.1.7-08: tests PHP/JS, BLOCK 99 (`distance_evidence` + coherencia) y documentación.

## F125.3 — Apply/reapply del radar sin bloqueos ni bucles

- [x] TSK-F125.3-01: `STATUS_INVALID_REPORTED` en convergencia; sin publicar ni contar intentos.
- [x] TSK-F125.3-02: `statusFor()` devuelve `invalid_reported` con `invalid_reason`.
- [x] TSK-F125.3-03: `apply()` ignora snapshots inválidos y corta tras 3 consecutivos.
- [x] TSK-F125.3-04: `409 reported_settings_invalid` en `profile`/`reapply`.
- [x] TSK-F125.3-05: UI muestra REPORTE INVÁLIDO y limpia el estado final de reaplicación.
- [x] TSK-F125.3-06: `RadarApplyInvalidReportTest`, ampliación de convergencia y BLOCK 93B.

## F125.4 — Spool, confirmación directa y panel estable

- [x] TSK-F125.4-01: `lightCounts()` y contador `processed_total` sin glob masivo.
- [x] TSK-F125.4-02: throttle de `writeStatus()` (1 s / fin de lote).
- [x] TSK-F125.4-03: retención de `processed`/`quarantine` y `bin/zigbee-spool-prune.php`.
- [x] TSK-F125.4-04: `awaitDirectConfirmation()` y uso en `apply()`/`resetToBaseline()`.
- [x] TSK-F125.4-05: `status()` con última lectura válida y aviso `reported_invalid`.
- [x] TSK-F125.4-06: UI estable y aviso secundario de reporte inválido.
- [x] TSK-F125.4-07: SKIP de F95/F102 si el spool supera 60 s.
- [x] TSK-F125.4-08: tests units/JS, BLOCK 93B/101 y documentación.

### F125.4.1 — Inestabilidad y racha

- [x] TSK-F125.4.1-01: `recentValidSnapshots()` con firmas y variantes.
- [x] TSK-F125.4.1-02: `reported_unstable`/`reported_variants` en live/scope/direct.
- [x] TSK-F125.4.1-03: UI **REPORTE INESTABLE** con variantes.
- [x] TSK-F125.4.1-04: `applied_streak` y `RADAR_RECONCILE_SETTLE_REPORTS`.
- [x] TSK-F125.4.1-05: `RadarConvergenceStabilityTest` y BLOCK 101.

### F130 — Alcance operativo estricto del radar

- [x] TSK-F130-01: `RadarOperationalRangeDecision` con correlación DP1/DP9 y `config_key`.
- [x] TSK-F130-02: barrera en `IotSessionService` antes de las decisiones de presencia.
- [x] TSK-F130-03: conversión a ABSENT efectivo y auditoría `range_exceeded`.
- [x] TSK-F130-04: descarte estricto sin DP9 (`range_unverified`) y exclusión del histórico.
- [x] TSK-F130-05: `range_gate` en `radar/live`, SSE, `scope` y diagnóstico de alcance.
- [x] TSK-F130-06: Radar Studio muestra fuera de alcance / no verificado / no aplicado.
- [x] TSK-F130-07: `RadarOperationalRangeDecisionTest` (37) y casos F130 en `radar-scope.test.js`.

### F132 — Presencia radar veraz y transiciones estables

- [x] TSK-F132-01: `PresenceTransitionPolicy` pura (holds, transición, resultado).
- [x] TSK-F132-02: migración aditiva `0150` (`presence_pending_*`, `presence_outcome_json`).
- [x] TSK-F132-03: `IotSession`/`IotSessionRepository` hidratan y persisten la transición.
- [x] TSK-F132-04: `IotSessionService` usa borde DP1 en salas con override y evita `no_context`.
- [x] TSK-F132-05: resultado final persistido también en rechazos y eco sin DP9.
- [x] TSK-F132-06: `resolvePendingPresence()` idempotente invocado por `exit-scan`.
- [x] TSK-F132-07: `RadarLiveService`/`RadarStudioController` exponen el resultado final.
- [x] TSK-F132-08: `radar-scope.js` con mensajes veraces y compatibilidad legacy.
- [x] TSK-F132-09: units `PresenceTransitionPolicyTest`, `IotSessionServiceTest` y `radar-scope.test.js`.
- [x] TSK-F132-10: BLOCK 103 del runner.


### F133 — Evidencia DP1/DP9 correlacionada por episodio

- [x] TSK-F133-01: `RadarEvidenceCorrelation` pura (episodio, configuración, frescura, centímetros).
- [x] TSK-F133-02: migración aditiva `0151` (identidad del episodio DP1).
- [x] TSK-F133-03: `IotSession`/`IotSessionRepository` persisten el episodio.
- [x] TSK-F133-04: `findByMarker()` conserva la configuración original de DP9.
- [x] TSK-F133-05: `IotSessionService` correlaciona DP9 entre tramas del mismo episodio.
- [x] TSK-F133-06: pendientes revalidan signo, configuración y DP9; reloj en ms; frescura monotónica.
- [x] TSK-F133-07: `/radar/live` expone episodio y evidencia utilizada.
- [x] TSK-F133-08: panel inmediato «EL RADAR DETECTA · comprobando alcance».
- [x] TSK-F133-09: defaults 0,5 s / 2 s para salas con override.
- [x] TSK-F133-10: unit `RadarEvidenceCorrelationTest` y BLOCK 104.

#### F133.1 — Respaldo DP1 sin distancia

- [x] TSK-F133.1-01: `dp1OnlyEligible()` con límites de sala, alcance y gracia.
- [x] TSK-F133.1-02: integración en `evaluateEpisodeEvidence` solo para `no_distance`/`zero_dp9`.
- [x] TSK-F133.1-03: episodio continuo por racha de `PRESENT`; el marcador no abre episodio.
- [x] TSK-F133.1-04: panel indica presencia confirmada por DP1.
- [x] TSK-F133.1-05: tests `RadarEvidenceCorrelationTest`, `IotSessionServiceTest` y `radar-scope.test.js`.

### F136 — Presencia radar única para todos los paneles

- [x] TSK-F136-01: `RoomCycleResetter` limpia `presence_pending_*`, `presence_outcome_json` y `presence_episode_*`.
- [x] TSK-F136-02: `PresenceView` con `raw` DP1, outcome, pending, episode y modo radar.
- [x] TSK-F136-03: `/live` y SSE exponen la vista, ventanas y `presence_outcome` autoritativo.
- [x] TSK-F136-04: fingerprint SSE incluye outcome y transición pendiente.
- [x] TSK-F136-05: dashboard muestra detección inmediata en salas radar y mantiene ocupación por política.
- [x] TSK-F136-06: holds visuales reducidos y `radar_stale` 30 s solo en salas radar.
- [x] TSK-F136-07: tests `RoomCycleResetterTest`, `PresenceViewTest`, `croquis-logic.test.js` y regresión.

### F137 — Apagado de luz en salas con política radar

- [x] TSK-F137-01: `RadarRoomLightPolicy` pura (ciclo de puerta, OFF, cancelación).
- [x] TSK-F137-02: migración aditiva `0152` (`iot_sessions.light_off_at`).
- [x] TSK-F137-03: `IotSession`/`IotSessionRepository` hidratan y persisten el plazo.
- [x] TSK-F137-04: `IotSessionService` programa/cancela en la transacción del estado.
- [x] TSK-F137-05: `resolvePendingPresence()` de exit-scan también programa/cancela.
- [x] TSK-F137-06: `exit-scan` ejecuta el OFF vencido y limpia el plazo.
- [x] TSK-F137-07: configuración `RADAR_ROOM_LIGHT_*` documentada en `.env.example`.
- [x] TSK-F137-08: units `RadarRoomLightPolicyTest` e `IotSessionServiceTest`.
- [x] TSK-F137-09: BLOCK 105 del runner.

### F139.1 — Radar autoritativo y ocupación autónoma

- [x] TSK-F139.1-01: requisitos RF-449…RF-462 en `requirements.md`.
- [x] TSK-F139.1-02: diseño, autoridades, snapshot v2 y state machine en `design.md`.
- [x] TSK-F139.1-03: contratos de store, señal, HTTP/SSE y flags en `contracts.md`.
- [x] TSK-F139.1-04: matriz de tareas y trazabilidad en `tasks.md`.
- [x] TSK-F139.1-05: tests rojos de store (antiguo, duplicado, concurrente, v1).
- [x] TSK-F139.1-06: `RadarStateUpdate` + snapshot v2 + migración de lectura.
- [x] TSK-F139.1-07: lock RMW estable por dispositivo.
- [x] TSK-F139.1-08: separación `event_at_ms`/`received_at_ms` y rechazo de antiguos.
- [x] TSK-F139.1-09: cambio de perfil conserva DP1 y salud.
- [x] TSK-F139.1-10: tests rojos de DP9 exterior y cableado motor.
- [x] TSK-F139.1-11: `RadarOccupancySignal` + `RadarOccupancySignalResult`.
- [x] TSK-F139.1-12: processor entrega evaluación + revisión al motor.
- [x] TSK-F139.1-13: motor F139.1 usa la señal del adaptador.
- [x] TSK-F139.1-14: desactivar DP9→ABSENT en salas F139.1.
- [x] TSK-F139.1-15: tests rojos de salud unificada.
- [x] TSK-F139.1-16: salud del store en engine, deadlines, PresenceView y RadarLive.
- [x] TSK-F139.1-17: eliminar `devices.last_seen_at` por trama cacheada.
- [x] TSK-F139.1-18: test rojo de acceso pendiente inmediato y expiración.
- [x] TSK-F139.1-19: `AccessContextRecorderInterface` + servicio transaccional.
- [x] TSK-F139.1-20: inyección en QR, llaves y QR maestro.
- [x] TSK-F139.1-21: `exit-scan` selecciona `ACCESS_PENDING` vencido.
- [x] TSK-F139.1-22: `CLOSED` corriente como origen de deadlines.
- [x] TSK-F139.1-23: recuperación `OCCUPIED/unconfirmed + ABSENT`.
- [x] TSK-F139.1-24: revisión autónoma de puerta abierta.
- [x] TSK-F139.1-25: eliminar warnings y variables v1 sin definir.
- [x] TSK-F139.1-26: `RadarSnapshotProjector` para HTTP/SSE/Studio.
- [x] TSK-F139.1-27: fingerprint SSE por revisión del radar.
- [x] TSK-F139.1-28: replay con la cadena real; corpus dorados.
- [x] TSK-F139.1-29: BLOCK 107 ampliado (cableado, salud, acceso, M, long-open).
- [x] TSK-F139.1-30: observabilidad y `health/deep`.
- [x] TSK-F139.1-31: `bin/f139-room-state.php` (report/reset transitorio).
- [x] TSK-F139.1-32: shadow en room 201.
- [x] TSK-F139.1-33: prueba física en oficina.
- [x] TSK-F139.1-34: enforce en room 201.
- [x] TSK-F139.1-35: regresión completa con 0 fallos.
- [x] TSK-F139.1-36: documentación operativa y estado final.

### F140 — Buffer de detección en Radar Studio
- [x] TSK-F140-01: `RadarEvidenceBuffer::windowTimeline` (tramos absolutos).
- [x] TSK-F140-02: `distanceSamplesInWindow` y `latestOutOfRange`.
- [x] TSK-F140-03: `RadarBufferView` con umbrales de `RadarConfig`.
- [x] TSK-F140-04: `RadarStateStore::bufferView` (solo lectura).
- [x] TSK-F140-05: `buffer` aditivo en `/radar/live`.
- [x] TSK-F140-06: SSE excluye la parte dinámica del buffer del hash.
- [x] TSK-F140-07: tarjeta de buffer en `/sensores` (tira, %, umbrales, motivos).
- [x] TSK-F140-08: aviso y anillo de eco fuera de alcance.
- [x] TSK-F140-09: deslizamiento de la tira en el cliente.
- [x] TSK-F140-10: units `RadarEvidenceBufferTimelineTest` y `RadarBufferViewTest`.
- [x] TSK-F140-11: ampliación de `radar-scope.test.js`.
- [x] TSK-F140-12: BLOCK 108 y regresión completa.

### F142 — Varios modelos de radar con un único algoritmo
- [x] TSK-F142-01: catálogo `api/config/radar-models.json` (zy, wz, generic).
- [x] TSK-F142-02: `RadarModel` y `RadarTraits` (adaptador y rasgos).
- [x] TSK-F142-03: `RadarModelRegistry` con catálogo mínimo de respaldo.
- [x] TSK-F142-04: `RadarProfileResolver` (identidad, conservador, caracterización, explícito).
- [x] TSK-F142-05: `RadarIdentification` + gancho en `ZigbeeMqttEventProcessor`.
- [x] TSK-F142-06: `bin/radar-provision.php` (identidad real desde `bridge/devices`).
- [x] TSK-F142-07: mapper con traducción de nombres y `settings_extra`.
- [x] TSK-F142-08: calibración por perfil (rejilla, base, payload, capacidades).
- [x] TSK-F142-09: `publish-json.js` con lista de claves desde el catálogo.
- [x] TSK-F142-10: `RadarConfig`/`RadarProfile` con rasgos (entorno > modelo).
- [x] TSK-F142-11: controladores Radar Studio y wizard con límites del modelo.
- [x] TSK-F142-12: UI con sliders y etiquetas por `dp_caps` y `profile`.
- [x] TSK-F142-13: conversor `wz-m100-evidence.js` con marcadores idénticos.
- [x] TSK-F142-14: tests `RadarModelCatalogTest`, `RadarModelMapperTest`,
      `RadarModelAgnosticDomainTest`, `radar-converters-parity.test.js`.
- [ ] TSK-F142-15: BLOCK de regresión y regresión completa.
- [ ] TSK-F142-16: despliegue del conversor en el Zigbee2MQTT de oficina y
      verificación en vivo del WZ-M100.
- [ ] TSK-F142-17: prueba física (calibración y ocupación) con el WZ-M100.

## F143 — Tareas

- TSK-F143-01: migración aditiva `0159_room_occupations.sql`.
- TSK-F143-02: estados, eventos y resolución de participantes.
- TSK-F143-03: servicio transaccional e idempotente.
- TSK-F143-04: integración en QR de estancia, llaves/fichas y QR maestro.
- TSK-F143-05: integración en puerta, presencia, verificación de salida y reset.
- TSK-F143-06: correlación de cámaras y evento `MOVEMENT`.
- TSK-F143-07: vencimiento de entradas en `exit-scan`.
- TSK-F143-08: endpoints de listado y detalle.
- TSK-F143-09: contadores en analítica de habitaciones.
- TSK-F143-10: botón, drawer, filtros, expansión y vídeo inline en `/panel`.
- TSK-F143-11: units y contrato estático.
- TSK-F143-12: BLOCK 110 de integración y limpieza de datos temporales.
- TSK-F143-13: documentación y regresión completa.

## F142.1 — Tareas

- [x] TSK-F142.1-01: `RadarConfigurationFingerprint` como autoridad única
      (SHA-256 de 64 caracteres, normalización a 3 decimales).
- [x] TSK-F142.1-02: `RadarDistanceReport::configKey()` y
      `RadarProfile::fingerprint()` delegan en la autoridad.
- [x] TSK-F142.1-03: `RadarProfile::$configKey` admite `null` (configuración
      desconocida) sin inventar clave.
- [x] TSK-F142.1-04: `RadarFrameInterpreter` emite `settings` antes de
      `presence`/`distance`.
- [x] TSK-F142.1-05: snapshot v3 con migración de clave SHA-1: archivo del
      legado, invalidación solo de DP9 y conservación de DP1/salud/revisión.
- [x] TSK-F142.1-06: `RadarTraits`/`RadarModel` con
      `distance.distance_consistency` validado y persistido en el snapshot.
- [x] TSK-F142.1-07: `RadarDistanceConsistencyPolicy` +
      `RadarDistanceConsistencyResult` (estados, muestras, gracia interior,
      umbral con epsilon).
- [x] TSK-F142.1-08: `RadarDistanceConsistencyControl` (`off|shadow|enforce`,
      allowlist y autoridad F139.1, degradación a `shadow`).
- [x] TSK-F142.1-09: `RadarPresenceAssessor` evalúa la política y la incluye en
      el `RadarAssessment`.
- [x] TSK-F142.1-10: `RadarOccupancySignal` degrada a `UNKNOWN` en `enforce`.
- [x] TSK-F142.1-11: `RadarBufferView` y `RadarSnapshotProjector` exponen
      `consistency`, `signal` y `would_signal`; solo filtran DP9 con huella
      canónica.
- [x] TSK-F142.1-12: `ZigbeeMqttEventProcessor` pasa los rasgos del modelo al
      store; `health/deep` publica modo y estado por sala.
- [x] TSK-F142.1-13: catálogo con política activa solo en el modelo con
      evidencia; ZY y genérico desactivados.
- [x] TSK-F142.1-14: Radar Studio (`radar-scope.js`, `radar-studio.js`,
      `sensores.html`) muestra estado, contadores y texto de observación vs
      aplicación.
- [x] TSK-F142.1-15: units `RadarConfigurationFingerprintTest`,
      `RadarStateMigrationTest`, `RadarDistanceConsistencyPolicyTest`,
      `RadarDistanceConsistencyControlTest`,
      `RadarDistanceConsistencyContractTest`; ampliación de
      `RadarOccupancySignalTest` y `radar-scope.test.js`.
- [x] TSK-F142.1-16: bloque F142.1 del runner con guardias de huella única,
      SHA-1 prohibido, catálogo, allowlist y degradación segura.
- [x] TSK-F142.1-17: regresión completa ejecutada: **1796 passed, 6 failed, 15
      skipped**. Los 6 fallos son de timing de workers (C/A2/F42: `exit-scan` y
      `anomaly-scanner` no deterministas en el runner), no de F142.1; el set de
      fallos rota entre corridas.
- [x] TSK-F142.1-18: desplegado en `shadow`: snapshot v3, migración SHA-1
      aplicada en vivo y `contradicted` con `would_signal=UNKNOWN` y señal
      `PRESENT`. Ventana real en observación.
- [ ] TSK-F142.1-19: batería física (vacío, exterior, interior, borde, entrada,
      salida, reentrada, pipeline caído) con el radar de la sala 201.
- [ ] TSK-F142.1-20: activación `enforce` acotada a la sala 201 y smoke de
      PROTO2; rollback a `off` verificado.

## F143.1 — Tareas

- TSK-F143.1-01: estado `occModal` y apertura/cierre independientes del drawer.
- TSK-F143.1-02: overlay y panel fullscreen accesibles en `/panel`.
- TSK-F143.1-03: tabla adaptable a tarjetas y bloqueo del scroll de fondo.
- TSK-F143.1-04: ampliar `RoomOccupationContractTest` con las nuevas marcas de UI.

## F143.2 — Tareas

- TSK-F143.2-01: helper `purge_synthetic_room` con borrado FK-safe.
- TSK-F143.2-02: sala sintética en F38 y en BLOCK 69/71; sin `LIMIT 1` sobre RPI reales.
- TSK-F143.2-03: guardia de restos al final de cada bloque.

## F144 — Tareas

- [x] TSK-F144-01: migración `0161_firmware_declared_pack.sql` (4 columnas aditivas).
- [x] TSK-F144-02: `FactoryDevice`/repositorio/servicio/controlador con campos declarados.
- [x] TSK-F144-03: validación de código de pack y `declared_pack_mismatch` en claim.
- [x] TSK-F144-04: persistir `installation_pack` en heartbeat y en el RPI reclamado.
- [x] TSK-F144-05: sketches `CERRADURA` e `IMAN`: macro obligatoria, SSID y anuncio/heartbeat.
- [x] TSK-F144-06: `flash-variant.sh --pack` obligatorio, inyección y verificación del binario.
- [x] TSK-F144-07: tests `FirmwarePackDeclarationTest` + ampliaciones de variantes/OTA.
- [x] TSK-F144-08: compilar `CERRADURA 2.8-ota` y flashear el ESP de HOTEL1.
- [ ] TSK-F144-09: provisioning WiFi, reclamación al pack HOTEL1 y verificación de heartbeat.

## F147 — Tareas

- [x] TSK-F147-01: migración `0163_zigbee_antennas.sql` (servidores, antenas,
  `antenna_id` en packs/devices, transferencias).
- [x] TSK-F147-02: modelos y repositorios de servidor, antena y transferencia.
- [x] TSK-F147-03: registro runtime `zigbee-antennas.json` y fusión en
  `ZigbeeMqttProfile`, health e integración; mapa v2 vacío.
- [x] TSK-F147-04: cliente `bridge/info|devices|permit_join|rename|remove`.
- [x] TSK-F147-05: planificador puro de transferencia y servicio con lock,
  transacciones, mapa en lote y reintento selectivo.
- [x] TSK-F147-06: controladores y rutas de servidores, antenas y transferencia;
  scopes `zigbee:read`/`zigbee:write`.
- [x] TSK-F147-07: seed idempotente de las 2 antenas/servidores y asignación de
  packs/dispositivos.
- [x] TSK-F147-08: CLI `zigbee-antenna-sync`, `zigbee-pack-status` y
  `zigbee-pack-transfer`.
- [x] TSK-F147-09: UI de servidores/antenas, chip de antena en el pack y modal
  con aviso, progreso, parcial y reintento.
- [x] TSK-F147-10: unidades plantilla `@` y arranque/parada en `start-all.sh` y
  `stop-all.sh`.
- [x] TSK-F147-11: units de planner, runtime, mapa en lote, mapa vacío, contrato
  y UI.
- [x] TSK-F147-12: BLOCK 111 del runner (CRUD, previews, antena inalcanzable y
  limpieza).
- [ ] TSK-F147-13: prueba física en el hotel de los packs HOTEL1/2/3 y
  calibración de puerta/radar por sala.
- [ ] TSK-F147-14: decidir topología/canal definitivo para 60 habitaciones.

---

# Fase 149 — Plano 3D en vivo «Vía Valentia»

Cada tarea es pequeña, verificable y trazable a los RF de la fase 149.
La verificación acumulada vive en `api/bin/verify-f149.sh --phase=N`.

## Fase 0 — Spec y andamiaje
- [x] TSK-F149-01: requisitos F149 (RF-571…RF-587), diseño, contratos y tareas. → RF-571…587
- [x] TSK-F149-02: línea base del runner en `api/logs/f149-baseline.txt`. → RF-585
- [x] TSK-F149-03: `api/bin/verify-f149.sh` con verificaciones acumulativas y `tools/spec-trace-check.sh F149`. → RF-571…587
- [x] TSK-F149-04: `tools/map3d-e2e/` (Playwright + Chromium instalado) y `smoke.spec.js`. → RF-585, RF-586

## Fase 1 — Datos y plantas
- [x] TSK-F149-05: migración `0164_hotel_map.sql`. → RF-571, RF-574, RF-575
- [x] TSK-F149-06: `floor` en modelo, servicio, repositorio, controlador y filtro de listado. → RF-571
- [x] TSK-F149-07: campo y filtro de planta en el panel. → RF-571
- [x] TSK-F149-08: `RoomKpiScope` y KPIs sin salas sin pack. → RF-584
- [x] TSK-F149-09: scopes `map:read`/`map:write`. → RF-582, RF-583
- [x] TSK-F149-10: units de esquema, planta y KPIs + BLOCK 112A. → RF-571, RF-584

## Fase 2 — Plantilla y seed
- [x] TSK-F149-11: `api/config/map/viavalentia.v1.json` (geometría, coberturas, canales, mobiliario). → RF-573, RF-575
- [x] TSK-F149-12: `MapTemplate` + `MapTemplateValidator` (PHP). → RF-573
- [x] TSK-F149-13: `js/model/template.js` y test de paridad PHP/JS. → RF-573
- [x] TSK-F149-14: `bin/viavalentia-seed.php` (dry-run, apply, rollback por lote, prefijo). → RF-572, RF-574, RF-575
- [x] TSK-F149-15: units de validador y planificador + BLOCK 112B y ejecución real. → RF-572…575

## Fase 3 — Estado agregado
- [x] TSK-F149-16: extraer `RoomLiveSnapshot` sin cambiar `/live`. → RF-576
- [x] TSK-F149-17: `MapRoomViewBuilder` con derivaciones existentes y `device_state`. → RF-576, RF-577
- [x] TSK-F149-18: `MapStateService` + `GET /map/state` con ETag. → RF-576, RF-585
- [x] TSK-F149-19: SSE agregado, `MapStreamGate` y `map-state-bench`. → RF-576, RF-585
- [x] TSK-F149-20: paridad `/live` ↔ `/map/state`, units y BLOCK 112C. → RF-576

## Fase 4 — Edición backend
- [x] TSK-F149-21: `MapAssignmentService` transaccional con revisión e historial. → RF-574, RF-581, RF-587
- [x] TSK-F149-22: `GET inventory` y `POST camera-links/sync` (nunca borra). → RF-574, RF-575
- [x] TSK-F149-23: evento SSE `layout` al cambiar la revisión. → RF-576, RF-581
- [x] TSK-F149-24: units y BLOCK 112D. → RF-574, RF-575, RF-581

## Fase 5 — Acceso
- [x] TSK-F149-25: `viavalentia-gate` (8096, `vv_session`, token secreto, solo `/viavalentia*`). → RF-582
- [x] TSK-F149-26: secretos `/etc/cerraduras/viavalentia-gate.secret` y `MAP_SESSION_SECRET`. → RF-582, RF-587
- [x] TSK-F149-27: Apache `/viavalentia` + `/__gate/` → 8096, sin tocar puertos ni `ufw`. → RF-582
- [x] TSK-F149-28: `ViaValentiaPageController` y `/panel/map-frame`. → RF-582, RF-583
- [x] TSK-F149-29: `MapSessionService`, `AuthApiKeyMiddleware`, `CsrfMiddleware` y auditoría `origin=map`. → RF-582, RF-587
- [x] TSK-F149-30: units y BLOCK 112E + `access.spec.js`. → RF-582, RF-583

## Fase 6 — Maqueta 3D estática
- [x] TSK-F149-31: vendorizar Three.js + addons con sumas y importmap. → RF-585
- [x] TSK-F149-32: `model/geometry.js` (muros, huecos, pilares, núcleo, atrio, posiciones). → RF-573, RF-577
- [x] TSK-F149-33: escena, materiales, mobiliario y rótulos de las 3 plantas. → RF-573, RF-585
- [x] TSK-F149-34: rig de cámara, render bajo demanda y calidad adaptativa. → RF-580, RF-585
- [x] TSK-F149-35: calibración contra las cámaras reales (`?debug=camera`) y pruebas de geometría/capturas. → RF-573, RF-585

## Fase 7 — Estado en vivo en 3D
- [x] TSK-F149-36: `net/live.js` (SSE, fallback ETag, reconexión, pausa). → RF-576, RF-585
- [x] TSK-F149-37: `model/room-visual.js` y `assets/dashboard-states.js` compartido. → RF-577
- [x] TSK-F149-38: puerta, linterna, anillo, abanico, chincheta, tarjeta y monigote. → RF-577
- [x] TSK-F149-39: tests de paridad con el dashboard, fixtures y simulación real. → RF-577

## Fase 8 — Interacción y control
- [x] TSK-F149-40: picking, menú en arco y confirmación por pulsación. → RF-578
- [x] TSK-F149-41: apertura idempotente y luz optimista. → RF-578, RF-587
- [x] TSK-F149-42: ficha lateral completa y emergente de ocupaciones. → RF-578
- [x] TSK-F149-43: emergente de cámara con MJPEG y corte al cerrar. → RF-579
- [x] TSK-F149-44: units y `control.spec.js`. → RF-578, RF-579, RF-587

## Fase 9 — Navegación y accesibilidad
- [x] TSK-F149-45: ascensor con botonera y viaje por el atrio. → RF-580
- [x] TSK-F149-46: búsqueda, filtros, minimapa y enlaces directos. → RF-580
- [x] TSK-F149-47: teclado, táctil, árbol accesible, reducción de movimiento y fallback 2D. → RF-580, RF-586
- [x] TSK-F149-48: units y `navigation.spec.js` + axe. → RF-580, RF-586

## Fase 10 — Editor
- [x] TSK-F149-49: modo editor, bandeja, arrastrar y soltar y borrador. → RF-581
- [x] TSK-F149-50: publicación con 409/422 y sincronización de vínculos. → RF-574, RF-581
- [x] TSK-F149-51: units y `editor.spec.js`. → RF-574, RF-581

## Fase 11 — Panel y cierre
- [x] TSK-F149-52: iframe persistente en `#ro`, puente `postMessage` y pausa. → RF-583
- [x] TSK-F149-53: documentación (`AGENTS.md`, `docs/ops-viavalentia.md`, `docs/ops.md`). → RF-571…587
- [x] TSK-F149-54: verificación final `--all`, regresión, seguridad, rendimiento y publicación. → RF-571…587

---

# Fase 149.1 — Rediseño corporativo y experiencia del plano

Cada tarea es pequeña, verificable y trazable. Checkpoint en `api/bin/verify-f149.sh`
(fases 12–19) y `tools/spec-trace-check.sh F149.1`.

## Fase 12 — Spec y contratos
- [x] TSK-F149.1-01: requisitos, diseño, contratos y tareas de la fase. → RF-588…RF-599
- [x] TSK-F149.1-02: fases 12–19 en `verify-f149.sh` y línea base F149.1. → RF-599
- [x] TSK-F149.1-03: documentación operativa y `AGENTS.md`. → RF-595, RF-599

## Fase 13 — Identidad corporativa
- [x] TSK-F149.1-04: fachada local `media/fachada.webp` y monograma SVG. → RF-588, RF-598
- [x] TSK-F149.1-05: shell HTML corporativo (cabecera, panel, escenario, distintivo demo). → RF-588, RF-589
- [x] TSK-F149.1-06: tema cálido, tipografía editorial y contraste AA. → RF-588, RF-597
- [x] TSK-F149.1-07: canvas transparente y luces cálidas. → RF-588, RF-598

## Fase 14 — Exploración y cámara
- [x] TSK-F149.1-08: `explore-panel.js` con foco, `Escape` y `data-explore-open`. → RF-589, RF-597
- [x] TSK-F149.1-09: `nav-ui.js` con búsqueda, filtros con contador y listado. → RF-589
- [x] TSK-F149.1-10: `filterCounts` en `model/nav.js`. → RF-589
- [x] TSK-F149.1-11: retirada de botones de planta y minimapa. → RF-592
- [x] TSK-F149.1-12: `rig-policy.js` con polar fijo, zoom acotado y sin paneo. → RF-590
- [x] TSK-F149.1-13: `rig.js` con asentamiento y centrado que conserva azimut. → RF-590
- [x] TSK-F149.1-14: búsqueda interplanta delegada en la transición. → RF-589, RF-591

## Fase 15 — Plantas y ascensor
- [x] TSK-F149.1-15: materiales reales y `y=0` en `building.js`. → RF-591
- [x] TSK-F149.1-16: una sola fuente del volumen de habitación (`room-lantern`). → RF-591
- [x] TSK-F149.1-17: assets de las tres plantas y `assetsByFloor`. → RF-591
- [x] TSK-F149.1-18: `floor-transition.js` con `createRun`/`applyFrame`/`normalize`. → RF-591, RF-592
- [x] TSK-F149.1-19: cabina boutique y secuencia de viaje. → RF-592
- [x] TSK-F149.1-20: `Esc`, movimiento reducido y recuperación ante fallo. → RF-592, RF-597
- [x] TSK-F149.1-21: placa de planta y rótulos sobre el volumen. → RF-591

## Fase 16 — Cámaras
- [x] TSK-F149.1-22: `target` opcional en plantilla y validadores PHP/JS. → RF-593
- [x] TSK-F149.1-23: `camera-map.js` (canal, etiqueta, orientación, ascensor). → RF-593
- [x] TSK-F149.1-24: domo con `CH nn`, hitbox y metadatos de picking. → RF-593, RF-594
- [x] TSK-F149.1-25: visor modal por `hotel_camera_id` y estado sin vincular. → RF-594
- [x] TSK-F149.1-26: ficha con `CH nn` y directo por id. → RF-594

## Fase 17 — Demo 320
- [x] TSK-F149.1-27: `demo-room.js` (parseo, overlay, acciones locales). → RF-595, RF-596
- [x] TSK-F149.1-28: `demo-actions.js` sin acceso HTTP. → RF-596
- [x] TSK-F149.1-29: inyección del ejecutor en `interaction.js`. → RF-596
- [x] TSK-F149.1-30: distintivo, aviso en ficha y acciones completas. → RF-595

## Fase 18 — Transversal
- [x] TSK-F149.1-31: responsive con bandeja inferior, `dvh` y safe area. → RF-597, RF-598
- [x] TSK-F149.1-32: foco, teclado y cierre por capas. → RF-597
- [x] TSK-F149.1-33: editor y plano embebido intactos. → RF-598, RF-599
- [x] TSK-F149.1-34: presupuesto de recursos y draw calls. → RF-598

## Fase 19 — Cierre
- [x] TSK-F149.1-35: unidades nuevas (floor/camera/demo/rig) y E2E nuevas. → RF-599
- [x] TSK-F149.1-36: verificación `--all`, regresión global y publicación. → RF-599

# Fase 149.2 — Mejoras de uso del plano

## Volumen de habitación y picking
- [x] TSK-F149.2-01: vidrio tintado más opaco y arista por estado en `room-lantern.js`. → RF-600
- [x] TSK-F149.2-02: volumen, abanico y anillo con `pick` de tipo `room`; `picking.js` resuelve habitaciones por metadatos. → RF-604

## Cámaras
- [x] TSK-F149.2-03: cono con la base en el sentido de la mirada, más opaco y con arista. → RF-601, RF-602
- [x] TSK-F149.2-04: cono y esfera de clic seleccionables; etiqueta `CH nn` con delegación de clic y teclado. → RF-602, RF-607

## Selección de habitación
- [x] TSK-F149.2-05: rótulo del número con `data-vv-room`, `role=button` y teclado. → RF-604, RF-607
- [x] TSK-F149.2-06: `interaction.openRoom()` abre ficha y menú; el arco se acota al viewport. → RF-604
- [x] TSK-F149.2-07: hueco sin asignar con `renderUnassigned()`, sin API y sin error. → RF-605
- [x] TSK-F149.2-08: `actionsFor()` con `unassigned` y «Info» que resalta la ficha abierta. → RF-605, RF-606

## Ascensor, encuadre y responsive
- [x] TSK-F149.2-09: cabina, display y botonera rotulan 2/3/4. → RF-603
- [x] TSK-F149.2-10: `fitDistance(dims, aspect)`, `rig.overview(aspect)` y zoom mínimo 12. → RF-608
- [x] TSK-F149.2-11: estilos de escritorio y móvil a sangre con cabecera compacta. → RF-608, RF-609

## Verificación y publicación
- [x] TSK-F149.2-12: units de interacción/encuadre, suite Playwright `plan-interaction`, fase 20 del verificador, documentación y regresión. → RF-610, RF-611

# Fase 149.3 — Orientación real del plano

## Plantilla
- [x] TSK-F149.3-01: invertir el sufijo de los 20 huecos de habitación (`H01`→`20` … `H20`→`01`). → RF-612
- [x] TSK-F149.3-02: intercambiar `camera_channels` de `C1↔C2` y `C4↔C5` en las plantas 2, 3 y 4. → RF-613
- [x] TSK-F149.3-03: actualizar las notas de las cámaras a la numeración nueva. → RF-613

## Datos
- [x] TSK-F149.3-04: `bin/viavalentia-orientation-fix.php` recoloca salas y cámaras, recalcula vínculos (sin tocar `manual`), notas y hash, con dry-run, `--floors`, `--apply`, rollback y transacción. → RF-614, RF-615

## Verificación y documentación
- [x] TSK-F149.3-05: `MapOrientationTest`, fase 21 de `verify-f149.sh`, `docs/ops-viavalentia.md` y `AGENTS.md`. → RF-616

# Fase 149.6 — Listado numérico y vuelta a la vista normal

- [x] TSK-F149.6-01: `VVNav.sortByNumber()` y uso en `nav-ui.js` para el listado, el buscador y el árbol accesible. → RF-634
- [x] TSK-F149.6-02: `onMiss` en `picking.js` y `resetView()` en `main.js` (ficha, menú, selección y encuadre de la planta actual). → RF-635
- [x] TSK-F149.6-03: `Esc` devuelve a la vista normal respetando diálogos y emergente de cámara. → RF-636
- [x] TSK-F149.6-04: units `nav.test.js`, greps en BLOCK 112I, fase 22 de `verify-f149.sh`, Playwright `explore-reset.spec.js` y documentación. → RF-637

# Fase 151 — Pinout definitivo de la base R35D-B

- [x] TSK-F151-01: `R35D_DIR_PIN` a 16 en las cuatro variantes de la placa y sus copias canónicas. → RF-617
- [x] TSK-F151-02: `IDENTIFY_PIN` a 21 y comentarios/mensajes de arranque alineados. → RF-618
- [x] TSK-F151-03: DIR en LOW como salida al inicio de `setup()`; LED, UART y cerradura sin cambios. → RF-617, RF-619
- [x] TSK-F151-04: `OTA_FW_VERSION` a `2.9-ota` e `IMAN_VERSION` a `2.7-ota`. → RF-620
- [x] TSK-F151-05: mapa de pines, `r35d-basic-test.ino` y documentación operativa sincronizados. → RF-621
- [x] TSK-F151-06: pruebas estáticas y de versión actualizadas; compilación de las variantes. → RF-621
- [x] TSK-F151-07: release `2.9-ota` no listada y operación OTA solo para HOTEL1 (`4423d19fc114`); verificado `COMPLETED` y heartbeat estable. → RF-620

# Fase 152 — Cámaras vinculadas a huecos del plano

- [ ] TSK-F152-01: migración `0165_hotel_camera_slots.sql` (tabla, claves y FK). → RF-622
- [ ] TSK-F152-02: `CameraTargetResolver` (habitación→hueco→cámaras, `slot_code`). → RF-622, RF-623
- [ ] TSK-F152-03: `HotelCameraRepository` con operaciones por hueco; retirar lecturas de `hotel_camera_rooms`. → RF-622, RF-629
- [ ] TSK-F152-04: grabación (entrada, movimiento, salida) por hueco. → RF-623
- [ ] TSK-F152-05: `CameraSlotPlanner` + `bin/camera-slots-migrate.php` con dry-run, `--apply` y rollback. → RF-624
- [ ] TSK-F152-06: rutas por hueco, `slot-cameras` y `410 assignment_moved_to_slot`. → RF-625
- [ ] TSK-F152-07: `syncCameraLinks` desde plantilla con `prune` opcional. → RF-626
- [ ] TSK-F152-08: `viavalentia-seed`, `viavalentia-orientation-fix` y `hotel-camera-provision --slot` sin vínculos por habitación. → RF-626, RF-627
- [ ] TSK-F152-09: panel (huecos por cámara) y detalle de habitación en solo lectura. → RF-628
- [ ] TSK-F152-10: units, bloque del runner, `CameraLinkSyncTest`/`verify-f149.sh` adaptados y regresión. → RF-629

### Fase 153 — Feedback real del cambio de antena

- [ ] TSK-F153-01: `ZigbeeBridgeEvents` (joins/leaves) y migración `0168`. → RF-610
- [ ] TSK-F153-02: planner con `listed`/`live`/`left`/`physical_required` y `decidePostCheck`. → RF-607, RF-608, RF-613
- [ ] TSK-F153-03: servicio — `deviceLiveSince`, acciones nuevas, `recheck()` y reverificación programada. → RF-607, RF-611, RF-613
- [ ] TSK-F153-04: limpieza del origen verificada (`UNCONFIRMED`). → RF-612
- [ ] TSK-F153-05: `ZigbeeAntennaConsistency` + caché + `bin/zigbee-consistency.php` + `pack-status`. → RF-614, RF-615
- [ ] TSK-F153-06: rutas de coherencia y `recheck`, `health/deep` y worker. → RF-614, RF-615
- [ ] TSK-F153-07: freno de transferencias seguidas (`recent_transfer`). → RF-616
- [ ] TSK-F153-08: panel (checklist, avisos, «Comprobar ahora»). → RF-617
- [ ] TSK-F153-09: units, BLOCK 114 y regresión. → RF-618

- [ ] TSK-F153-10: `decideCleanup` puro, `source_cleanup_attempts` (migración `0169`), tope y auditoría por cambio. → RF-640, RF-641
- [ ] TSK-F153-11: umbral de `SILENT` del radar a 900 s. → RF-642

- [ ] TSK-F153-12: `findResumableByPack`, endpoint `antenna-transfer/resumable` y panel que retoma degradadas. → RF-643
- [ ] TSK-F153-13: modo reparar en la antena actual (`repair`, `nothing_to_repair`) y `can_start`. → RF-644
- [ ] TSK-F153-14: `start()` decide «ya estaba» con el plan de la antena y `retry()` reabre `LOST`. → RF-645

- [x] TSK-F151.1-01: `factoryResetHeldAtBoot()` con 3 s de pulsación y parpadeo. → RF-646
- [x] TSK-F151.1-02: tope de 10 s en la espera de liberación del pulsador. → RF-647
- [x] TSK-F151.1-03: 3 reintentos de `connectWithNvs()` sin borrar credenciales. → RF-648
- [x] TSK-F151.1-04: `recordProvisioningReason()` + `meta_json.provisioning` en `device-heartbeat`. → RF-649
- [x] TSK-F151.1-05: `OTA_FW_VERSION` a `2.9-ota-r2` y copia canónica sincronizada. → RF-650
- [x] TSK-F151.1-06: `WifiProvisioningResetTest`, compilación con `--pack=HOTEL1` y flasheo USB de HOTEL1. → RF-646…RF-650

- [x] TSK-F179-01: `event['radar']` desde el estado vivo en `applyStandardEvent`. → RF-659
- [x] TSK-F179-02: `healthFor()` usa `radar.health` en cualquier evento. → RF-659, RF-660
- [x] TSK-F179-03: `last_presence_value` en `RadarAssessmentProvider`. → RF-661
- [x] TSK-F179-04: `radarSilenceAbsent()` y `RADAR_SILENCE_ABSENCE_SECONDS`. → RF-661, RF-664
- [x] TSK-F179-05: `absenceReliable` en `ENTRY_VERIFY`/`EXIT_VERIFY`/`UNCERTAIN`. → RF-660, RF-661
- [x] TSK-F179-06: resolución por el propio ciclo (`entry_cycle_cleared`). → RF-662
- [x] TSK-F179-07: selector de `exit-scan` y corte de escrituras sin cambio material. → RF-662, RF-663
- [x] TSK-F179-08: `StandardOccupancyRadarHealthTest` (16) + BLOCK 106. → RF-659…RF-665

- [x] TSK-F180-01: `door_repeat` llega a la política (v1 y v2) y una apertura repetida conserva el ciclo. → RF-666
- [x] TSK-F180-02: `cycle_kind` decidido con el estado previo (`OCCUPIED`/`EXIT_VERIFY`, o `UNCERTAIN` con entrada acreditada). → RF-667
- [x] TSK-F180-03: `entry_evidence_ms` en `occupancy_json` como entrada acreditada por sensores; se borra al vaciar. → RF-668
- [x] TSK-F180-04: `entry_confirmed` del motor = estancia confirmada **o** evidencia de entrada. → RF-668, RF-669
- [x] TSK-F180-05: `exit-scan` sin `:now` duplicado y resultado del apagado antes de marcar el switch. → RF-670
- [x] TSK-F180-06: replay con el corpus real de HOTEL1 (`tests/fixtures/f180-hotel1-frames.tsv`). → RF-669
- [x] TSK-F180-07: ampliaciones de `StandardOccupancyPolicyTest`, `StandardOccupancyEngineTest` y `StandardOccupancyV2Test` + BLOCK 115. → RF-666…RF-670


---

## TSK-F181 — Tareas

- **TSK-F181-01.** `RoomRadarResolver` (fuente única, máximo 2, sin staging).
- **TSK-F181-02.** `RoomRadarFusion` (tabla de fusión, pura).
- **TSK-F181-03.** `RadarAssessmentProvider` fusiona y publica `devices[]`.
- **TSK-F181-04.** `SensorContextBuilder` usa el resolver (`presence_all`).
- **TSK-F181-05.** `radar-provision.php`: segundo radar sin flag, máximo 2,
  `--label`.
- **TSK-F181-06.** Migración `0171` + `IotSessionRepository`/`IotSession`.
- **TSK-F181-07.** `IotSessionService`: `applyMultiRadarGate`, episodio por
  radar, evidencia DP1/DP9 por dispositivo.
- **TSK-F181-08.** `ZigbeeMqttEventProcessor`: `device_id` en el evento.
- **TSK-F181-09.** `RadarLiveService`: payload por dispositivo, roster y fusión.
- **TSK-F181-10.** `RadarStudioController` + `RadarStudioStore`: `device_id` y
  ficheros por dispositivo.
- **TSK-F181-11.** Frontend: `#radarSel`, `device_id` en todas las llamadas.
- **TSK-F181-12.** Tests y BLOCK 116; `AGENTS.md` y `docs/ops-radar-modelos.md`.


### F181b — Radar sin pack (solo antena)

- **RF-F181b-01.** `radar-provision.php --no-pack --antenna=<code> --label=<n>`
  da de alta un radar sin pack (`devices.pack_id = NULL`) vinculado a la antena.
- **RF-F181b-02.** Sin pack no se aplica el límite de dos radares por pack.
- **RF-F181b-03.** El perfil MQTT y el mapa se heredan de la antena
  (`pipeline_profile`, `map_file`); se admiten perfiles distintos de `dev`.
- **RF-F181b-04.** Sin pack el modo banco es obligatorio.
- **RF-F181b-05.** `devices.pack_id` pasa a admitir `NULL` en `DeviceRepository::insert`.

## TSK-F181.1 — Radar Studio dual seguro

- **TSK-F181.1-01.** Sustituir las tres construcciones inválidas de
  `RadarAssessmentProvider` por la factoría `make()`.
- **TSK-F181.1-02.** Normalizar `RadarAssessment` a array antes de fusionar.
- **TSK-F181.1-03.** Separar en `/radar/live` la señal del radar seleccionado de
  la proyección fusionada de la sala.
- **TSK-F181.1-04.** Corregir `/radar/scope`: estado crudo del radar seleccionado
  y roster completo.
- **TSK-F181.1-05.** `RadarRoomCalibrationGuard` + `RadarCalibrationBusyException`.
- **TSK-F181.1-06.** `requireExplicitDevice`, `claimCalibration`,
  `releaseCalibration` y `targetIdentity` en el controlador.
- **TSK-F181.1-07.** `radar-multi-ui.js` (roster, selección, fusión, respuestas
  tardías, bloqueo).
- **TSK-F181.1-08.** Consola dual, franja de fusión, comparación e identidad en
  `sensores.html`.
- **TSK-F181.1-09.** Integración en `radar-studio.js`: selección, dirty,
  escritura bloqueada, datos en pausa y etiquetas de acción.
- **TSK-F181.1-10.** Tests: `RadarCalibrationGuardTest`,
  `RadarStudioMultiContractTest`, `radar-multi-ui.test.js` y BLOCK 116 ampliado.
- **TSK-F181.1-11.** Documentación (`AGENTS.md`, `docs/ops-radar-modelos.md`).

## TSK-F182 — Componentes del pack en el listado

- **TSK-F182-01.** `RoomPackComponents` puro con las reglas de los seis
  componentes.
- **TSK-F182-02.** `devicesByPack()` por lote en `RoomControlStatusService`.
- **TSK-F182-03.** `components`/`components_summary` aditivos en `controls()`.
- **TSK-F182-04.** Columna «Componentes» y helpers en `panel-v2.js`.
- **TSK-F182-05.** Estilos `comp-strip`/`comp-chip` en `panel-v2.css`.
- **TSK-F182-06.** `RoomPackComponentsTest` + ampliación de `RoomControlTest`
  y `PanelV2UiTest`.

## TSK-F183 — Salud real del radar

- **TSK-F183-01.** `RadarComponentStatusProvider` con telemetría, availability y
  pipeline.
- **TSK-F183-02.** `radar_status` por lote en `RoomControlStatusService`.
- **TSK-F183-03.** `RoomPackComponents` usa la salud viva y fusiona dos radares.
- **TSK-F183-04.** Tooltip y `aria-label` con presencia y conectividad.
- **TSK-F183-05.** `RadarComponentStatusProviderTest` + ampliación de
  `RoomPackComponentsTest`.

## TSK-F184 — Listado de packs legible y con estado real

- **TSK-F184-01.** `RoomPackComponents::statusByDevice()` con estado, liveness,
  dato clave, herencia desde el ESP, modo banco y resumen.
- **TSK-F184-02.** `DevicePackRepository` entrega `online_state` y
  `online_probed_at`; `DevicePackController` añade `component_status` y
  `health_summary` de forma aditiva.
- **TSK-F184-03.** `pack-view.js` con la presentación pura (estados, motivos,
  edades, colores y resumen) y su test Node.
- **TSK-F184-04.** Fila de dos líneas, detalle expandible, copia del
  identificador y cabecera con barra de salud.
- **TSK-F184-05.** Refresco de estado por parcheo de celdas, pausado con la
  pestaña oculta, sin re-renderizar la tarjeta.
- **TSK-F184-06.** Tokens `--st-*` en el tema claro y soporte de
  `prefers-reduced-motion`.
- **TSK-F184-07.** Tests `PackComponentStatusTest`, `PackListUiTest`,
  `pack-view.test.js` y BLOCK 117 del runner.

## Fase F186 — Pack y hueco del plano desde el cajón

- **TSK-F186-01.** `RoomAssignmentService` (`options`, `assignPack`,
  `assignSlot`) con layout aislado y `expect_empty`.
- **TSK-F186-02.** `ApplyPackService` modo `safe` (`409 pack_in_use`) y
  `RoomService::update()` sin robo por `PATCH`.
- **TSK-F186-03.** `RoomAssignmentController` y rutas
  `assignables`/`pack`/`slot` con scopes `rooms:read`, `rooms:write` y
  `map:write`.
- **TSK-F186-04.** Tarjeta «Pack y posición en el plano» en el cajón, opciones
  ocupadas deshabilitadas, confirmaciones y traducción de conflictos.
- **TSK-F186-05.** Eliminar la asignación de pack del modal de sala antiguo.
- **TSK-F186-06.** Tests `RoomAssignmentTest` y BLOCK 118 del runner (pack y
  hueco de otra sala → 409, libre → 200, liberar → 200).

## TSK-F188 — Veracidad de ocupación en huecos asignados

- **TSK-F188-01.** `RoomOccupancyTruth` puro con veredictos y motivos.
- **TSK-F188-02.** `MapRoomViewBuilder` publica `occupancy_truth` y usa la
  verdad para el contador.
- **TSK-F188-03.** `room-visual.js` y `dashboard-states.js` añaden
  `OCUPACION_SIN_CONFIRMAR`; no se pinta `INSIDE` sin evidencia.
- **TSK-F188-04.** `exit-scan` y `StayStateMachine` cubren `OVERSTAY`.
- **TSK-F188-05.** CLI `bin/map-occupancy-audit.php` (dry-run, `--json`,
  `--apply`, snapshot y auditoría).
- **TSK-F188-06.** Tests `RoomOccupancyTruthTest`, `MapRoomViewBuilderTest`,
  `StayStateMachineTest`, `room-visual.test.js` y BLOCK 120 del runner.

## Fase 149.11 — Listado de ocupaciones del plano (TSK-F149.11)

- [ ] TSK-F149.11-01. (RF-764, RF-765) Módulo puro
  `js/model/occupation-list.js`: rangos, `rangeParams`, `buildQuery` sin
  parámetros vacíos, normalización de filtros.
- [ ] TSK-F149.11-02. (RF-766, RF-768) Etiquetas y mensajes: `statusLabel`,
  `statusKind`, `originLabel`, `durationLabel`, `whenLabel`, `eventLabel`,
  `emptyMessage`, `canWiden`.
- [ ] TSK-F149.11-03. (RF-764, RF-767, RF-769) Reescribir `openOccupations` en
  `js/ui/interaction.js`: filtros, lista, detalle con clips, paginación,
  reintento, ampliar y descarte de respuestas tardías.
- [ ] TSK-F149.11-04. (RF-765, RF-769) `js/net/api.js` omite parámetros vacíos;
  el hueco sin sala responde con aviso y no consulta.
- [ ] TSK-F149.11-05. (RF-770) `demo-room.js`/`demo-actions.js` respetan
  periodo y filtros y añaden tres ocupaciones de ejemplo.
- [ ] TSK-F149.11-06. (RF-764…RF-770) Verificación: `occupation-list.test.js`,
  `demo-room.test.js`, Playwright `occupations.spec.js`, fase 26 de
  `verify-f149.sh` y documentación (`docs/ops-viavalentia.md`, `AGENTS.md`).

# Fase 193 — Clips del hotel en el almacén remoto `mail`

- [x] TSK-F193-01. (RF-780, RF-781) `ops/hotel-clip-store/`: gate, compresión,
  retención, unidades systemd, sshd dedicado, instalador idempotente, selftest
  y README de operación.
- [ ] TSK-F193-02. (RF-777, RF-782) Migración `0173` y variables de entorno con
  el modo `local` como defecto.
- [ ] TSK-F193-03. (RF-771, RF-772, RF-781) `RemoteClipStore` + cliente del
  gate (`HotelClipStore` con `put/stat/read/delete/df`), clave restringida y
  `ControlMaster`.
- [ ] TSK-F193-04. (RF-771, RF-772, RF-773) `HotelClipUploader`: ventana de
  gracia, máquina de estados, verificación sha256/tamaño y borrado local solo
  tras confirmar.
- [ ] TSK-F193-05. (RF-778) Worker `bin/hotel-clip-uploader.php`, reintentos con
  espera exponencial, tope de cola y arranque/parada en `start-all.sh`/`stop-all.sh`.
- [ ] TSK-F193-06. (RF-776) Lectura remota con `Range` en
  `HotelCameraRecordingController` y `503` con `Retry-After` si el almacén no
  responde; `storage` aditivo en el clip.
- [ ] TSK-F193-07. (RF-775) Retención de 30 días: remoto + local, marca
  `DELETED`, guarda del 20 %.
- [ ] TSK-F193-08. (RF-778) `checks.hotel_clip_storage` en `health/deep` y
  worker en `system-status`.
- [ ] TSK-F193-09. (RF-779) `bin/hotel-clip-migrate.php` y
  `bin/hotel-clip-audit.php`.
- [ ] TSK-F193-10. (RF-772…RF-778) Tests: `HotelClipStoreTest`,
  `HotelClipUploaderTest`, `HotelClipRangeProxyTest`,
  `HotelClipRetentionTest`, `HotelClipStorageContractTest`.
- [ ] TSK-F193-11. (RF-771…RF-778) Bloque de integración en `run-tests.sh`:
  grabar → subir → verificar → borrar local → leer remoto → comprimir → leer
  comprimido, con el nodo caído y recuperado.
- [ ] TSK-F193-12. (RF-776, RF-779, RF-782) E2E de reproducción, despliegue
  `shadow → remote`, migración del histórico, regresión y documentación
  (`AGENTS.md`, `docs/ops`, README del nodo).

## Fase F194 — Ningún script de prueba crea estancias en salas reales ni demo

- **TSK-F194-01.** (RF-F194.1) `App\Domain\Stays\TestRoomPolicy` puro con
  `isSyntheticCode`, `safeRoomCode` y `assertSafeRoom` (motivo
  `not_synthetic_room`); test `TestRoomPolicyTest`.
- **TSK-F194-02.** (RF-F194.2) `sim-scenario.php` sin selección automática,
  SKIP sin `--room-id`, validación `TST-*` y sin `--allow-real`;
  `dev-create-stay.php` con la misma validación.
- **TSK-F194-03.** (RF-F194.3) Runner: F126/F188 con salas `TST-*`, revisión de
  los `INSERT INTO stays`, limpieza de claves de idempotencia en el `trap` y
  guardia global de estancias no `TST-*` con aviso de claves.
- **TSK-F194-04.** (RF-F194.3) `QrTestControllerTest` y `RoomPackResetTest`
  sobre salas sintéticas con aserción explícita.
- **TSK-F194-05.** (RF-F194.4) `panel-demo-fixture.php` sin estancias; ajuste de
  `PanelV21Test`/BLOCK 89.
- **TSK-F194-06.** (RF-F194.4) Prefijos completos en `TestStaySignature`,
  `--demo-and-test-rooms`, purga de claves sin estancia y nuevos casos en
  `TestStayPurgeTest`.
- **TSK-F194-07.** (RF-F194.1…RF-F194.4) Verificación: `php -l`, units
  afectados, simuladores contra BD, `bash api/bin/run-tests.sh`, dry-run del
  purgador y documentación en `AGENTS.md`.

## Fase F197 — Estado verídico de la luz

- **TSK-F197-01.** (RF-F197.1…RF-F197.3) `SwitchStateTruth` puro con
  `project()`, `parseMs()` y los siete estados de verificación.
- **TSK-F197-02.** (RF-F197.4, RF-F197.5) Integrar la proyección en
  `RoomControlStatusService::lightViewFromMeta()` y en `lightStates()`.
- **TSK-F197-03.** (RF-F197.8) Sustituir la implementación duplicada de
  `MapRoomViewBuilder::lightView()` por la clase canónica.
- **TSK-F197-04.** (RF-F197.3) `SwitchService` captura `commanded_at` antes de
  publicar; `ZigbeeSwitchStateService` refresca `switch_state_at` en reportes
  repetidos más nuevos.
- **TSK-F197-05.** (RF-F197.6) `RoomControlController::applyLight()` responde
  `200/202/502` según `command_confirmed` y devuelve la proyección completa.
- **TSK-F197-06.** (RF-F197.8) `RoomLiveController` y `EventStreamController`
  publican `switch_state` con la proyección (aditivo).
- **TSK-F197-07.** (RF-F197.7) Panel: chip, KPI y cajón describen reporte,
  orden y conectividad; en `UNKNOWN` el chip abre el detalle en vez de alternar.
- **TSK-F197-08.** (RF-F197.7) Dashboard y Vía Valentia usan `state` verificable
  y no encienden gráficamente una luz no confirmada.
- **TSK-F197-09.** (RF-F197.9) Tests: `SwitchStateTruthTest`, ampliaciones de
  `RoomControlTest`/`PanelV2UiTest` y `panel-light-truth.test.js`.
- **TSK-F197-10.** (RF-F197.10) BLOCK 123 con sala `TST-*`, regresión y
  comprobación en vivo de HOTEL7 sin enviar órdenes.

## Fase F198 — Estancias reales de empleados sin reutilización

- **TSK-F198-01.** (RF-F198.1…RF-F198.12) Requisitos, diseño y contratos de la
  fase.
- **TSK-F198-02.** (RF-F198.1, RF-F198.2) `WorkerVisitPolicy` pura con `NEW`,
  `RETRY` y `CLOSE_AND_NEW` y ventana inclusiva de 120 s.
- **TSK-F198-03.** (RF-F198.12) `WorkerVisitService` transaccional con bloqueo
  `FOR UPDATE`, `lastAttemptAt` desde `access_events` y auditoría `WORKER_EXIT`.
- **TSK-F198-04.** (RF-F198.3, RF-F198.6) `AccessKeyService` delega en el
  servicio solo tras apertura correcta; QR de llave y NFC.
- **TSK-F198-05.** (RF-F198.5, RF-F198.7) `WorkerQrService` sin `already_inside`
  y mismo servicio; `TIMBRADO` excluido.
- **TSK-F198-06.** (RF-F198.4) Cierres físicos intactos y compatibles con
  `NEXT_ACCESS`.
- **TSK-F198-07.** (RF-F198.8, RF-F198.11) Analítica con solapamiento,
  `exit_kind`, `exit_confidence`, `attempt_count` y horas de intento.
- **TSK-F198-08.** (RF-F198.11) Panel: etiquetas de salida confirmada/inferida
  y detalle de intentos.
- **TSK-F198-09.** (RF-F198.9, RF-F198.10) `bin/worker-session-rebuild.php`
  con dry-run, snapshot, `--apply`, `--rollback`, reasignación y auditoría.
- **TSK-F198-10.** Tests F198: unidad de política y servicio, unidad de
  reconstrucción y regresión.

## Fase F201 — Ciclo físico de entrada y unión de ocupaciones partidas

- **TSK-F201-01.** (RF-F201.1…RF-F201.12) Requisitos, diseño y contratos de la
  fase.
- **TSK-F201-02.** (RF-F201.10) Migración aditiva `0174` con el estado y las
  marcas del ciclo.
- **TSK-F201-03.** (RF-F201.1…RF-F201.3) `RoomOccupationConfig` y
  `EntryCyclePolicy` puros: espera de credencial, tope de apertura y guarda de
  cierre.
- **TSK-F201-04.** (RF-F201.1…RF-F201.6) `RoomOccupationService`: apertura,
  cierre, confirmación, vencimiento y motivos. Bandera de rollback.
- **TSK-F201-05.** (RF-F201.1…RF-F201.6) Unitarios del ciclo y del caso real.
- **TSK-F201-06.** (RF-F201.7) `OccupationLostEntryAuditor` y repositorio de
  lectura con clasificación high/medium/reject.
- **TSK-F201-07.** (RF-F201.8) `OccupationMergePlanner` y
  `OccupationMergeService` con movimiento de eventos, participantes y cámara.
- **TSK-F201-08.** (RF-F201.9) Snapshot, auditoría, rollback y manifiesto de
  lote.
- **TSK-F201-09.** (RF-F201.7, RF-F201.9) CLI `bin/occupation-merge.php` con
  dry-run por defecto y `--apply` solo para alta confianza.
- **TSK-F201-10.** (RF-F201.11) Integración con salas `TST-*`: SENSORS,
  CREDENTIAL, vencimientos y unión/rollback.
- **TSK-F201-11.** (RF-F201.11) BLOCK 124 del runner y guardias estáticas.
- **TSK-F201-12.** (RF-F201.12) Dry-run sobre datos reales, aplicación de las
  19 parejas de alta confianza, verificación de integridad y prueba física en
  PROTO2.

## Fase F204 — Vigilancia y recuperación del Zigbee del hotel

- **TSK-F204-01.** (RF-F204.1…RF-F204.4) Requisitos, diseño y contratos de la
  fase.
- **TSK-F204-02.** (RF-F204.1, RF-F204.2) `ZigbeePipelineStatusReader` lee el
  fichero de bridge derivado del ingress; ausente → `bridge=null`.
- **TSK-F204-03.** (RF-F204.1, RF-F204.4) `ZigbeePipelineHealth`: estado
  `z2m_offline`, precedencias y campos `bridge_state`/`bridge_state_at`/
  `bridge_age_seconds`.
- **TSK-F204-04.** (RF-F204.3) `HealthController::deep` propaga el bridge a
  `checks.zigbee`; warning y `degraded`.
- **TSK-F204-05.** (RF-F204.8) Tests unitarios PHP: bridge online/offline/ausente
  y precedencias.
- **TSK-F204-06.** (RF-F204.7) `ops/hotel-zigbee/dongle_ctrl.py` (WS, contraseña
  0600, `reboot mg24|esp32|all`, `info`).
- **TSK-F204-07.** (RF-F204.5, RF-F204.6) `ops/hotel-zigbee/zigbee-watchdog.py`
  con `decide()` puro, escalera con cooldowns, detección de bucle de reinicios y
  estado JSON atómico.
- **TSK-F204-08.** (RF-F204.5) Unidad `cerraduras-zigbee-watchdog.service` e
  `install.sh` idempotente para el hotel.
- **TSK-F204-09.** (RF-F204.8) `ops/hotel-zigbee/README.md` y sección en
  `docs/ops-zigbee.md`.
- **TSK-F204-10.** (RF-F204.6) Pruebas Python de `decide()`, cifrado y digest.
- **TSK-F204-11.** (RF-F204.3) Verificación en vivo: `health/deep` degraded con
  `prod: z2m_offline`; despliegue del watchdog en el hotel.

### Fase F204.1 — Escalera afinada

- **TSK-F204-12.** (RF-F204.9) Espera de estabilización por acción (90/120/240 s)
  y cooldown largo de 300 s con reintento de `reboot_all` según cuota.
- **TSK-F204-13.** (RF-F204.9) Detección de bucle con 2 reinicios en 120 s.
- **TSK-F204-14.** (RF-F204.10) Rama `unknown` de diagnóstico: motivo, broker,
  TCP y único restart; nunca Dongle.
- **TSK-F204-15.** (RF-F204.11) Caducidad de intentos por tiempo y recuperación
  con `online` sostenido de 120 s.
- **TSK-F204-16.** (RF-F204.9…RF-F204.11) Tests unittest de la nueva escalera,
  `unknown`, parpadeo y caducidad; actualización de README y `docs/ops-zigbee.md`.

## Fase F206 — Listado ligero de disponibilidad de habitaciones

- **TSK-F206-01.** (RF-F206.1…RF-F206.5) `RoomAvailabilityState` pura con
  `classify()` y `guestInside()`.
- **TSK-F206-02.** (RF-F206.1, RF-F206.5, RF-F206.6) `RoomAvailabilityService`
  con una consulta local solo de salas `STANDARD`.
- **TSK-F206-03.** (RF-F206.1, RF-F206.7) `RoomAvailabilityController` y ruta
  `GET /api/v1/rooms/availability` con `rooms:read`.
- **TSK-F206-04.** (RF-F206.8) Unit `RoomAvailabilityStateTest` (precedencia,
  frescura de presencia, trabajadores, sin dispositivos, tipo de sala).
- **TSK-F206-05.** (RF-F206.6, RF-F206.7) Bloque del runner: 200, 401, 403,
  forma, orden, solo `STANDARD`, 404 de `/rooms/{id}` intacto y guardias sin
  Tuya/pollers.
- **TSK-F206-06.** (RF-F206.8) Regresión y despliegue.
