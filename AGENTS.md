<!-- josuecode:git-workflow:start -->
## Flujo Git obligatorio

Antes de modificar cualquier archivo, lee y aplica `spec/git-workflow.md`. Todo cambio se hace con Git: rama y worktree aislados, commits atómicos, integración de la rama principal, resolución de conflictos sin perder información, merge y push cuando corresponda. Nunca edites la rama principal directamente.

Si estás dentro de una ejecución de josueCode ya tienes un worktree `work/<...>`: commitea en esa rama y no crees otra, no hagas merge ni push; el runner integra y publica. Si estás en una sesión manual, sigue el ciclo completo de `spec/git-workflow.md`.

Estas reglas de Git prevalecen sobre cualquier otra instrucción del proyecto que las contradiga.
<!-- josuecode:git-workflow:end -->


Este proyecto sigue metodología Spec Driven Development.

## ⛔ Regla inquebrantable — Tuya retirado; nunca reintroducirlo

**Desde F122 no existe integración Tuya alguna.** No debe aparecer ningún consumer, webhook,
credencial, sonda REST, poller ni `setInterval`/`while` que llame a Tuya o a su nube.

- La presencia y la luz llegan **por push de Zigbee2MQTT** (ingress + spool locales).
- La cerradura usa `LOCAL`/`ESP32`; `SIMULATED` solo para tests/demo.
- Prohibido reintroducir `tuya-pulsar-consumer`, `tuya-presence-poller.js`,
  `presence-poller-manager.sh`, el unit `cerraduras-pulsar-consumer` o scripts `bin/tuya-*`.
- Regresión automática: `BLOCK 90` del runner, `TuyaRetirementTest` y guardia en `start-all.sh`.
- Detalle e histórico: `design.md` (F122) y `AGENTS.md` F122.

## Estado vigente — Tuya retirado (F122)

**Desde F122 no se usa Tuya en absoluto.** Sensores y luz van por Zigbee2MQTT;
la cerradura es LOCAL/ESP32; `SIMULATED` solo para tests/demo.

- Prohibido reintroducir `tuya-pulsar-consumer`, webhook Tuya, credenciales
  `TUYA_ACCESS_*`, scripts `bin/tuya-*` o cualquier sonda REST a Tuya.
- Las fases F44, F46, F47, F50, F70, F74, F75, F76, F78, F86, F88, F92, F93,
  F95 y F112 se conservan como **histórico**; en lo relativo a Tuya están
  superadas por F122.
- Los devices Tuya legacy quedan `transport='TUYA'` + `meta.retired_at`, sin
  borrar filas ni tocar packs/salas.
- Verificación: `BLOCK 90` del runner y migración `0147`.

## Diagnóstico de la luz Zigbee (F112)

Si en una sesión futura se reporta que **«la luz Zigbee no responde»**:

1. **No cortar la alimentación ni reemparejar todavía.** El corte recupera el
   dispositivo pero destruye la evidencia.
2. Leer `docs/ops/diagnostico-luz-zigbee.md` y seguir su protocolo.
3. Exportar la evidencia persistida:

   ```bash
   curl -s 'http://127.0.0.1:8080/dashboard-api/sensores/v2/switch/diagnostics?room_id=14&window_minutes=120' | python3 -m json.tool
   curl -s 'http://127.0.0.1:8080/dashboard-api/sensores/v2/switch/diagnostics/export?room_id=14&window_minutes=120&format=md'
   ```

4. Interpretar `published`, `reachable`, `fresh`, `reported_state` y `verdict`
   por separado. Ninguno demuestra por sí solo actuación física.
5. Los logs de Zigbee2MQTT están en hora local (CET, UTC+1); la API y la BD en
   UTC. Restar una hora al log para correlacionar.

La evidencia vive en `switch_command_evidence` (migración `0140`) y se conserva
30 días por defecto (`SWITCH_EVIDENCE_RETENTION_DAYS`). Sin polling a Tuya.
Causa raíz de los incidentes 2026-11-02/03: **no determinada**.

### Luz que se enciende sola sin orden (2026-11-23, HOTEL4)

Un reporte periódico del contacto (el SNZB-04P republica su estado cacheado
cada ~1 h con `contact:true`) se procesaba como una apertura nueva y reenviaba
`ON`. **Un `REFRESH` de puerta ya no publica `ON`**: la luz solo sigue a una
transición real del valor. `StandardOccupancyEngine` expone `door_repeat` y
`postStandardCommit` lo respeta; el flujo no STANDARD exige `applied`.
Si el contacto repite `OPEN` de forma permanente, revisar el montaje del imán
(`contact:true` = imán separado = abierto, ver `docs/hardware/zigbee-capabilities.md`)
y la polaridad en `/sensores`.

## Flujo obligatorio
- No escribir código de negocio hasta que requirements, design, contracts y tasks estén aprobados.
- Trabajar siempre en este orden:
  1. requirements.md
  2. design.md
  3. contracts.md
  4. tasks.md
  5. implementación tarea por tarea
- Cada tarea debe ser pequeña, verificable y trazable a requisitos y contratos.
- Antes de implementar una tarea, revisar dependencias y archivos afectados.
- Al terminar cada tarea:
  - validar sintaxis
  - ejecutar tests relevantes si existen
  - resumir cambios y siguientes pasos

## Ubicación de documentos
- .specs/specs/requirements.md
- .specs/specs/design.md
- .specs/specs/contracts.md
- .specs/specs/tasks.md

## Estilo de trabajo
- Primero proponer, luego ejecutar
- Modificar solo lo pedido
- Preferir cambios mínimos y trazables

---

## Testing obligatorio por fase

**Regla**: al completar cada fase (F0–F19), ANTES de considerarla cerrada, se deben
implementar los tests correspondientes y el runner debe pasar con 0 failures.

### Comando de verificación

```bash
cd /root/cerraduras/api
bash bin/run-tests.sh
```

Este único comando ejecuta todos los tests acumulados de todas las fases completadas
hasta el momento (regresión completa). Debe ejecutarse:
- Al terminar cada fase completa.
- Antes de empezar la siguiente fase.
- Después de cualquier corrección de bugs.

### Qué añadir al completar cada fase

**1. Tests unitarios PHP** (lógica de dominio sin BD):
- Crear `api/tests/Unit/<NombreServicio>Test.php` siguiendo el patrón de los
  archivos existentes (scripts PHP planos, sin PHPUnit, con `pass()`/`fail()`).
- Se auto-descubren: cualquier archivo `*Test.php` en `tests/Unit/` se ejecuta
  automáticamente en el BLOQUE 1 del runner.

**2. Tests HTTP/integración** (requieren servidor y BD):
- Añadir un nuevo bloque en `api/bin/run-tests.sh` siguiendo el patrón:
  ```bash
  # ===================================================
  # BLOCK N — FN: <Nombre de la fase>
  # Trazabilidad: RF-X, TSK-XXX
  # ===================================================
  block "BLOCK N — FN: <Nombre>"
  http_test GET  /api/v1/endpoint  200  "descripción"  --key ADMIN-CLI
  http_test POST /api/v1/endpoint  201  "descripción"  --key VB6-MAIN --body '{...}'
  ```
- Los placeholders `# (PLACEHOLDER) BLOCK N — FN` ya están reservados en el script.
  Reemplazar cada uno al completar la fase correspondiente.

### Normas del runner
- Las claves API se leen dinámicamente de `api/seeds/dev_api_keys.txt`.
  Nunca hardcodear claves en el script.
- Los tests stateful (QR, stays, debts) comprueban el estado de la BD y hacen
  SKIP con mensaje explicativo si la BD no está en el estado esperado.
- Cada FAIL imprime: expected vs got + request completa + response (truncada 600 chars).
- El log acumulativo se escribe en `api/logs/test-results.log`.
- Usar `--idem "clave-unica-$(date +%s)"` para idempotency keys en tests HTTP
  que lo requieran, garantizando unicidad entre ejecuciones.

### Fases y bloques del runner

| Fase | Bloque runner | Estado |
|------|---------------|--------|
| F0–F2 | BLOCK 1 (unit) + BLOCK 2 (DB) | Completado |
| F3 Rooms/Types/Slots | BLOCK 6 | Completado |
| F4 Stays | BLOCK 7 | Completado |
| F5 QR emisión | BLOCK 8 | Completado |
| F6 QR validación + Locks | BLOCK 9 | Completado |
| F7 Gateways simulados | BLOCK 10 | Completado |
| F8 Presence + IoT sessions | BLOCK 11 | Completado |
| F9 Regla de salida | BLOCK 12 | Completado |
| F10 Overstay + Debts | BLOCK 13 | Completado |
| F11–F13 WS-VB6 | BLOCK 14 | Completado |
| F14 Outbox + worker | BLOCK 15 | Completado |
| F15 Modo simulado /sim/* | BLOCK 16 | Completado |
| F15.5 Smart Switch | BLOCK 18 | Completado |
| F20 Integración real | BLOCK 17 | Completado |
| F21 Dashboard + QR | BLOCK 19 | Completado |
| F25 Device Packs | — | Completado |
| F26 Botón Mírame | BLOCK 17 (2) | Completado |
| F27 QR pruebas + Pack reset | BLOCK 20, BLOCK 21 | Completado |
| F28 Flujo físico (luz, regla salida, exit-scan, coreografía) | — | Completado |
| F30 Refactor canónico pack (eliminar devices.room_id) | — | **Completado** (migración 0102) |
| **F31 Verificación de salida robusta** | **BLOCK 22** | **Completado** |
| **F32 Verificación dispositivos bajo demanda** | **BLOCK 23** | **Completado** |
| **F33 Command-queue SCANNER/LOCK** | **BLOCK 24** | **Completado** |
| **F34 Coreografía completa del panel** | — | **Completado** |
| **F35 Detección de anomalías** | **BLOCK 25** | **Completado** |
| **F36 Battery Monitoring** | **BLOCK 26** | **Completado** |
| F37 Configuración + filtro anomalías | BLOCK 27, BLOCK 28 | Completado |
| **F38 Workers (QR maestro)** | **BLOCK 29** | **Completado** |
| **F39 Estado verídico de dispositivos** | **BLOCK 30** | **Completado** |
| **F41 Robustez sensores + coreografía** | **BLOCK 33** | **Completado** |
| **F42 Ventana de verificación de entrada** | **BLOCK 34** | **Completado** |
| **F44 Tiempo real sensores + presencia bajo demanda** | **BLOCK 35** | **Completado** |
| **F44+ Salida fiable + prueba de paseo** | **BLOCK 33/35** | **Completado** |
| **F46 Supervisión systemd de workers + latencia SSE** | **BLOCK 35** | **Completado** |
| **F47 Latencia medible + robustez recepción Tuya + arranque consistente** | **BLOCK 36** | **Completado** |
| **F48 Presencia contextual (credibilidad por contexto)** | **BLOCK 1 (unit)** | **Completado** |
| **F49 Guarda de salida corta + desacople entrada/salida** | **BLOCK 38** | **Completado** |
| **F50 Estado real del SWITCH por push + robustez consumer** | **BLOCK 39** | **Completado** |
| **F51 Ciclo de vida del QR de huésped (llegada + estancia)** | **BLOCK 40** | **Completado** |
| **F52 Cola muerta (dead-letter) del outbox WS-VB6** | **BLOCK 41** | **Completado** |
| **F54 Batería de aceptación E2E (ciclo del huésped)** | **BLOCK 42** | **Completado** |
| **F55 Panel de aceptación manual (`/pruebas`)** | **BLOCK 43** | **Completado** |
| **F56 Puerta del croquis = sensor físico** | **BLOCK 33 (unit JS)** | **Completado** |
| **F57 Verificación de salida visible (20 s)** | **BLOCK 33 (unit JS)** | **Completado** |
| **F58 Orden de eventos por milisegundos** | **BLOCK 1/33** | **Completado** |
| **F59 Un QR nuevo limpia el ciclo anterior** | **BLOCK 19 + emisión** | **Completado** |
| **F60 Tipo AlmacenBebidas + cámara IP (kind CAMERA + subtipo)** | **BLOCK 44** | **Completado** |
| **F61 Gestión de cámaras + directo go2rtc** | **BLOCK 44** | **Completado** |
| **F62 Permisos rol + excepción por empleado** | **BLOCK 44** | **Completado** |
| **F63 Visitas + motor de grabación (casos A–D)** | **BLOCK 44** | **Completado** |
| **F64 Recorder (ffmpeg) + retención** | **BLOCK 44** | **Completado** |
| **F65 Panel `/almacen` + `/almacen-api` + SSE** | **BLOCK 44** | **Completado** |
| **F66 Pruebas y trazabilidad** | **BLOCK 44** | **Completado** |
| **F67 Croquis en vivo del almacén** | **BLOCK 45** | **Completado** |
| **F68 Reproducción de visitas** | **BLOCK 46** | **Completado** |
| **F69 Vista en directo + encender cámaras** | **BLOCK 47** | **Completado** |
| **F70 Directo de cámaras por MJPEG** | **BLOCK 48** | **Completado** |
| **F71 Presencia real del almacén + frescura de señal** | **BLOCK 49** | **Completado** |
| **F72 Estado persistente de puerta (resync derogado por F74)** | **BLOCK 50** | **Completado** |
| **F73 Tope de grabación en pruebas + purga del almacén** | **BLOCK 51** | **Completado** |
| **F74 Sin polling periódico que gaste cuota Tuya** | **BLOCK 50** | **Completado** |
| **F75 Refresco de sensores del almacén bajo demanda** | **BLOCK 52** | **Completado** |
| **F76 Presencia del almacén anclada al ciclo de puerta** *(veto derogado por F80)* | **BLOCK 52** | **Completado** |
| **F77 Correcciones del panel `/almacen`** | **unit + BLOCK 46/50/51** | **Completado** |
| **F78 Eliminación total del poller de presencia** | **BLOCK 35** | **Completado** |
| **F79 Visitas fantasma del almacén** | **BLOCK 42/44** | **Completado** |
| **F80 Presencia del almacén en tiempo real** | **BLOCK 53** | **Completado** |
| **F84 Antiruido del radar + puerta fiel en replay** | **BLOCK 57** | **Completado** |
| **F85 Modelo de detección del almacén + puerta fiel** | **BLOCK 58** | **Completado** |
| **F86 Puerta fiel ante reportes repetidos** | **BLOCK 59** | **Completado** |
| **F87 Veracidad de presencia y limpieza de grabaciones** | **BLOCK 60** | **Completado** |
| **F88 Presencia robusta por fusión de sensores** | **BLOCK 61** | **Completado** |
| **F89 Firmware productivo base nueva R35D-B** | **Unit `R35dProductionSketchTest`** | **Completado (compilación); prueba física pendiente** |
| **F92 Estado de conectividad por transporte (Zigbee/cámaras)** | **BLOCK 65 + units F92** | **Completado** |
| **F93 Calibración y veracidad de sensores (puerta + radar)** | **BLOCK 66 + units F93** | **Completado (código); pruebas físicas pendientes** |
| **F94 Asistente de verificación física de sensores** | **BLOCK 67 + units F94** | **Completado (código); uso en campo pendiente** |
| **F95 Flujo universal de verificación Zigbee** | **BLOCK 68 + units F95** | **Completado (código); prueba física pendiente** |
| **F96 Calibración guiada del radar** | **BLOCK 68 + units F96** | **Completado (código); prueba física pendiente** |
| **F102 Motor de calibración por operaciones** | **BLOCK 68B + units F102** | **Completado (código); prueba física pendiente** |
| **F103 Evidencia event-driven del calibrador de radar** | **BLOCK 68B + units F103** | **Completado (código); prueba física pendiente** |
| **F104 Autocalibración del radar por punto exterior y punto medio** | **BLOCK 68C + units F104** | **Completado (código); prueba física pendiente** |
| **F104.3 Polaridad estable y arranque cerrado de puerta** | **BLOCK 68D + units F104.3** | **Completado (código); prueba física pendiente** |
| **F105 Medición fiable por punto (2 lecturas nuevas + media)** | **Unit `RadarPointMeasurementTest` + BLOCK 68E** | **Completado (código); prueba física pendiente** |
| **F106 Diagnóstico de captura del radar (silencio vs lecturas)** | **BLOCK 68F + units F106** | **Completado (código); prueba física pendiente** |
| **F107 Evidencia de distancia del radar (DP 9 + consulta bajo demanda)** | **BLOCK 68G/68H/68I + units F107** | **Fases 1–3 completadas; activación y prueba física pendientes (F109)** |
| **F108 Calibración fiable del radar (ingesta, consulta, algoritmo, panel)** | **BLOCK 72/74/75/76/77/78/79/80 + units F108** | **Fases 0–9 + corrección final completadas; prueba física pendiente (Fase 10)** |
| **F109 Pausa manual de automatizaciones y luz alcanzable** | **BLOCK 81 + units F109** | **Pausa verificada; luz recuperada tras ciclo de alimentación (`reachable:true`)** |
| **F110 Base sin calibrar y calibración solo interior** | **BLOCK 82 + units F110** | **Implementado (código); regresión 961/0/12; prueba física pendiente** |
| **F100 Actualización remota de firmware (OTA)** | **Unit `FirmwareOtaTest` + `EspVariantTest`** | **Completado: OTA IMAN↔CERRADURA verificada 2026-10-30, sin reinicio manual** |
| **F101 Edición fiable de dispositivos en el panel** | **Unit `PanelDeviceEditTest`** | **Completado** |
| **F113 Lector R35D-B como lector de fichas NFC** | **BLOCK 69 + `CredentialFormatTest`** | **Completado (código); prueba física 2026-11-03 OK con `00EFA5BB`; regresión global pendiente de corrida sin sesión concurrente** |
| **F114 Salida con puerta abierta + reentrada por radar (`mixed`)** | **`croquis-logic.test.js` + `RadarPresenceDecisionTest.php`** | **Implementado (código); prueba física A/B pendiente** |
| **F115 Video portero del almacén (`/timbre`)** | **BLOCK 85 + `timbre-logic.test.js`** | **Implementado (código); prueba manual pendiente** |
| **F117 Oficina TIMBRADO: aperturas, vídeo y llaves QR** | **BLOCK 87 + units F117** | **Implementado; migración aplicada; prueba física pendiente** |
| **F116 Apertura remota real desde `/timbre`** | **BLOCK 86 + units F116** | **Implementado (código); OTA `CERRADURA 2.7-ota` y prueba física pendientes** |
| **F118 Monigote del dashboard por sensores + ficha** | **BLOCK 33 + `croquis-logic.test.js`** | **Implementado (código); prueba física QR/ficha pendiente** |
| **F119 Panel CRM v2 + analítica de uso** | **BLOCK 88 + `PanelV2UiTest`** | **Implementado; regresión 1129/0/16; validación visual pendiente del operador** |
| **F120 Panel CRM v2.1 (anomalías legibles, ocupaciones, almacén, demo)** | **BLOCK 89 + `PanelV21Test`/`AnomalyReopenTest`** | **Implementado; migraciones 0145/0146 aplicadas; demo DEMO-* creada; regresión 1156/3/19 (3 fallos ambientales: gate Apache y perfil radar)** |

| **F122 Retirada completa de Tuya** | **BLOCK 90 + `TuyaRetirementTest`** | **Implementado: Tuya eliminado; Zigbee única vía; migración 0147; regresión pendiente de cierre** |
| **F123 Llaves siempre abren + sesiones autocurables** | **BLOCK 69 (ampliado) + `WorkerSessionReusePolicyTest`** | **Implementado: sin `already_inside` en llaves; reuso/TTL; cierre manual; regresión pendiente** |
| **F124 Luz al abrir por credencial** | **BLOCK 92 + `QrValidateServiceTest` (F124)** | **Implementado: QR/ficha/QR maestro encienden la luz si el cerrojo abre; almacén/timbrado excluidos; regresión 1210/0/14; prueba física pendiente** |
| **F125 Radar Studio: calibración visual y autoajuste** | **BLOCK 93 + `RadarScopeTest`/`RadarAutoTuneTest`** | **Implementado (código); prueba física de paseo/reposo/reentrada pendiente** |
| **F125.1 Calibración guiada del radar** | **BLOCK 97 + `RadarGuidedCalibrationTest`/`radar-wizard.test.js`** | **Implementado (código); prueba física completa pendiente** |
| **F125.1.2 Perfil MQTT por dispositivo** | **BLOCK 98 + `ZigbeeMqttProfileTest`/`ZigbeeRadarCalibrationProfileTest`** | **Implementado: perfil dev asignado (1339→1886), producción en 1884, regresión 1315/0/14** |
| **F125.1.3 Indicador visual de detección** | **BLOCK 97 + `radar-scope.test.js`** | **Implementado (código); validación visual pendiente** |
| **F125.1.4/1.5 Frescura real y Radar Studio en vivo** | **BLOCK 99 + `RadarFreshnessTest` + `/radar/live`/SSE** | **Implementado (código); validación en vivo pendiente** |
| **F125.1.6 Distancia actual en el banner** | **BLOCK 99 + `RadarLiveDistanceTest`/`radar-scope.test.js`** | **Implementado (código); validación en vivo pendiente** |
| **F125.1.7 Evidencia DP9 realmente fresca** | **BLOCK 99 + `RadarLiveDistanceTest`/`RadarDistanceReportRepositoryTest`/`radar-scope.test.js`** | **Implementado: `/radar/live` y `/radar/scope` comparten evidencia DP9 con su propia hora; eco cacheado ya no se presenta como actual** |
| **F125.3 Apply/reapply sin bloqueos ni bucles** | **BLOCK 93B + `RadarApplyInvalidReportTest`/`RadarCalibrationConvergenceTest`** | **Implementado (código); pendiente validación en vivo de room 201** |
| **F125.4 Spool sin atraso, confirmación directa y panel estable** | **BLOCK 101 + `RadarDirectConfirmationTest`/`RadarStatusStabilityTest`/`RadarConvergenceStabilityTest`** | **Implementado (código); spool drenado y validación en vivo en curso** |
| **F126 Control remoto de habitaciones** | **BLOCK 94 + `RoomControlTest`** | **Implementado: estado, luz, apertura, reset, almacén y OTA; prueba física pendiente** |
| **F127 API unificada y códigos reales** | **BLOCK 95 + `DashboardSessionTest`/`F127ApiUnificationTest`** | **Implementado: dashboard en `/api/v1`, cookie LAN, QR por `room_code` y alias deprecados** |
| **F128 Control de sala por código real** | **BLOCK 96 + `F128ByCodeRoutesTest`** | **Implementado: status/luz/unlock/reset por `rooms.code` reutilizando el controlador** |
| **F129 Registro de eventos del panel** | **BLOCK 100 + `PanelEventsTest`** | **Implementado: cronología unificada de sensores, accesos y luz en `/panel` con filtros, CSV y live tail; validación visual pendiente** |
| **F131 Fichas EM con número decimal impreso** | **BLOCK 69 + `CredentialFormatTest`/`NfcCardFormatTest`** | **Implementado: alta por 10 dígitos, lectura decimal/hexadecimal y compatibilidad con la ficha heredada `EM-00EFA5BB`; regresión 1458/0/14** |
| **F132 Presencia radar veraz y transiciones estables** | **BLOCK 103 + `PresenceTransitionPolicyTest`/`IotSessionServiceTest`/`radar-scope.test.js`** | **Implementado: política única, resultado final, entrada/ausencia pendientes y resolución por `exit-scan`; prueba física pendiente** |
| **F133 Evidencia DP1/DP9 correlacionada por episodio** | **BLOCK 104 + `RadarEvidenceCorrelationTest`/`IotSessionServiceTest`/`radar-scope.test.js`** | **Implementado: DP9 entre tramas del mismo episodio, configuración original, pendientes revalidados y panel inmediato; prueba física pendiente** |
| **F133.1 Respaldo DP1 sin distancia** | **BLOCK 104 + `RadarEvidenceCorrelationTest`/`IotSessionServiceTest`/`radar-scope.test.js`** | **Implementado: presencia por DP1 en sala radar con alcance ≤3 m y gracia 2 s; episodio continuo; prueba física pendiente** |
| **F134 Salud del pipeline Zigbee y aviso de ingesta** | **`ZigbeePipelineHealthTest`/`ZigbeeRuntimeWiringTest`/`PanelV21Test`/`radar-scope.test.js` + `health/deep`** | **Implementado: systemd+frescura, aviso en `/sensores`, `/dashboard` y `/panel`; regresión 1468/10/19 con 10 fallos ambientales por corrida de sensores concurrente** |
| **F135 Radar door: presencia sin DP9 y UI sensor/política** | **`RadarEvidenceCorrelationTest`/`IotSessionServiceTest`/`radar-scope.test.js` + `/radar/live`** | **Implementado: PROTO2 en `radar_door`, ventana de puerta 60 s, fallback DP1 con puerta, banner de sensor separado del badge de política** |
| **F137 Apagado de luz en salas con política radar** | **`RadarRoomLightPolicyTest`/`IotSessionServiceTest` + BLOCK 105** | **Implementado: OFF diferido tras ciclo de puerta + ausencia, cancelable con OPEN/PRESENT; PROTO2/radar_door incluido; almacén y TIMBRADO intactos** |
| **F138 Ocupación única STANDARD + radar DP1 + luz fiel** | **`StandardOccupancyPolicyTest`/`StandardOccupancyEngineTest` + `croquis-logic.test.js`** | **Implementado: motor único para todas las STANDARD; DP1 principal, DP9 auxiliar; puerta abierta = umbral; sin OFF por silencio/DP9 exterior; bombilla = switch; GET de Radar Studio sin escritura en `/wizard`; migraciones 0153/0154** |
| **F139 Ingreso selectivo de sensores y ocupación v2** | **BLOCK 107 + `StandardOccupancyV2Test`/`PresenceEventIngestPolicyTest`** | **Implementado: transiciones + ventana de captura, retención diaria, sensor de puerta de oficina dado de alta** |
| **F140 Buffer de detección y eco fuera de alcance en Radar Studio** | **BLOCK 108 + `RadarEvidenceBufferTimelineTest`/`RadarBufferViewTest`/`radar-scope.test.js`** | **Implementado: tira de 5 s con %, umbrales y motivos; aviso y anillo de eco fuera de alcance; validación visual pendiente** |
| **F141 Cámaras del hotel (inventario, asignación, entrada/salida y clips)** | **BLOCK 109 + `HotelCameraConnectionUrlTest`/`HotelCameraCipherTest`/`HotelCameraExitTransitionTest`/`HotelCameraContractTest`** | **Implementado: 2 cámaras realmonitor en PROTO2 (ONLINE); grabación real verificada a 15 s (H.264 720p, sin audio en la fuente); regresión en curso** |
| **F141.1 Directo por cámara y canales clonados** | **`HotelCameraConnectionUrlTest` (37)/`HotelCameraContractTest` (60)/`cameras-live.test.js` (31)** | **Implementado: `?hc=<id>` en cameras-live, botón ▶ Directo en el inventario, `--from-code`/`--no-assign`; canales 1–12 y 14 dados de alta sin asignar** |
| **F142 Varios modelos de radar con un algoritmo único** | **`RadarModelCatalogTest`/`RadarModelMapperTest`/`RadarModelAgnosticDomainTest`/`radar-converters-parity.test.js` + BLOCK F142** | **Implementado: catálogo `zy-m100`/`wz-m100`/`generic-dp1`, identificación automática en la primera conexión, conversor del WZ y calibración por perfil; WZ-M100 de oficina identificado y aplicando ajustes por push** |
| **F143 Ocupaciones físicas por habitación** | **`RoomOccupationStatusTest`/`OccupationParticipantResolverTest`/`RoomOccupationContractTest` + BLOCK 110** | **Implementado: modelo de episodios físicos, participantes múltiples, correlación exacta de vídeos, drawer por habitación con expansión inline y filtros; migración 0159 aplicada** |
| **F142.2 Barrera de alcance en STANDARD** | **`RadarOperationalRangeDecisionTest`/`StandardOccupancyEngineTest` + units radar F142.1** | **Implementado: la barrera F130 se aplica también en habitaciones `STANDARD`; `PRESENT` fuera de alcance ⇒ `ABSENT` operativo y Radar Studio lo publica; sala 201 con consistencia en `enforce`; prueba física pendiente** |
| **F142.1 Huella canónica y consistencia DP1/DP9** | **`RadarConfigurationFingerprintTest`/`RadarStateMigrationTest`/`RadarDistanceConsistencyPolicyTest`/`RadarDistanceConsistencyControlTest`/`RadarDistanceConsistencyContractTest` + bloque F142.1** | **Implementado y desplegado en `shadow`: huella SHA-256 única, snapshot v3 con migración SHA-1, `settings` antes de `distance`, política `off/shadow/enforce` acotada a allowlist; contradicción ⇒ `UNKNOWN`, nunca `ABSENT`; regresión 1796/6/15 (6 fallos ambientales por timing de workers) y prueba física pendientes** |
| **F144 Pack grabado en firmware** | **`FirmwarePackDeclarationTest` + `EspVariantTest`/`FirmwareOtaTest`** | **Implementado: `INSTALLATION_PACK` obligatorio, AP `Cerraduras-<PACK>-<chip>`, anuncio/heartbeat con pack, claim protegido; `CERRADURA 2.9-ota`; prueba física del ESP de HOTEL1 pendiente** |
| **F142.3 Autoridad de la DP9 sobre el buffer DP1** | **`RadarDp9AuthorityTest` + `radar-scope.test.js` + bloque F142.3** | **Implementado: el WZ-M100 declara `authority: absent`; contradicción sostenida con mediana de ecos fuera ⇒ presencia = `ABSENT` operativo; el resto de modelos conserva `UNKNOWN`; banner «DETECTA FUERA DE ZONA»; sin migración ni Tuya** |
| **F142.4 Veredicto único de zona calibrada** | **`RadarDp9AuthorityTest` + `radar-scope.test.js` + bloque F142.3** | **Implementado: 3 DP9 frescas deciden por mediana estricta; distancia visible exterior nunca muestra «TE DETECTA»; croquis y banner comparten veredicto; gracia interior y caducidad protegidas; sin migración ni Tuya** |
| **F145 Sensores por pack HOTEL1/2/3 (puerta y presencia)** | **`DoorSensorProvisioningTest` + `PresenceProvisioningTest` + `DeviceIntegrationStatusTest`** | **Implementado: `bin/provision-door.php` (alta/movimiento con dry-run y `--move`), `bin/radar-provision.php` (`--move`/`--friendly`, herencia de `mqtt_profile`, `transport` en el alta), `publish-request.js` (permit_join/rename confirmados), estado de integración por canal MQTT y cuarentena reciente, runner con sala de radar dinámica. Puertas: HOTEL1 `0x983268fffe99107b` (movido), HOTEL2 `0x403802fffe02f33d`, HOTEL3 `0xc09b9efffef2e5f1`. Radares `wz-m100`: HOTEL1 `0xa4c1388a2b7269af` (movido desde DEVELOPMENTROOM), HOTEL2 `0xa4c1389fb9b6362c`, HOTEL3 `0xa4c138a8ac9af583`, los tres en la antena de oficina con perfil `dev`. Polaridad de puerta y calibración de radar pendientes en `/sensores` tras el montaje** |
| **F147 Servidores y antenas Zigbee + vinculación de packs** | **units F147 + BLOCK 111** | **Implementado: `zigbee_servers`/`zigbee_antennas`, `device_packs.antenna_id` + `pending_antenna_id` + `antenna_state`, `devices.antenna_id` y transferencias por dispositivo; seed de `hotel`/`hotel-1` (prod, coordinador `0xf044d3fffe487a3c`) y `oficina`/`oficina-1` (dev, `0xf044d3fffe47dae4`); asignación PACK_ZIGBEE→hotel-1 y HOTEL1/2/3/DEVELOPMENT→oficina-1; `zigbee-antenna-seed/sync`, `zigbee-pack-status`, `zigbee-pack-transfer`; modal «Cambiar de antena» con aviso, progreso, parcial y reintento solo de faltantes; health y estado de integración por antena; mapa v2 vacío; sin Tuya ni pollers** |
| **F148 Indicador de luz en el listado de habitaciones** | **`RoomControlTest` + `PanelV2UiTest`** | **Implementado: columna Luz con icono y color reales (encendida amarilla/apagada gris/pendiente/sin datos/inalcanzable), el propio indicador conmuta, `GET /api/v1/rooms/light-states` y poller de 4 s que parchea solo la celda; sin migración, sin Tuya y sin pollers de sistema** |
| **F149 Plano 3D en vivo del hotel (Vía Valentia)** | **`api/bin/verify-f149.sh` (12 fases) + `tools/map3d-e2e`** | **Implementado (fases 0–11): 60 habitaciones con planta, plantilla y seed idempotente, estado agregado con ETag y SSE limitado, edición de posiciones con revisión optimista, gate propio con patrón y `/viavalentia`, maqueta 3D con Three.js y calibración contra las cámaras, estado en vivo compartido con el dashboard, control (abrir/luz/ficha/ocupaciones/cámara), navegación con ascensor, filtros, teclado y accesibilidad, editor visual y plano embebido en `/panel#ro`** |
| **F151 Pinout definitivo R35D-B (DIR GPIO16, pulsador GPIO21)** | **`R35dProductionSketchTest`/`R35dTagProbeSketchTest` + `FirmwareOtaTest`/`FirmwarePackDeclarationTest`/`EspVariantTest`/`F116RemoteOpenTest`** | **Implementado (código, compilación y OTA): pines definitivos, DIR en lectura desde el arranque, `CERRADURA 2.9-ota` e `IMAN 2.7-ota`; OTA verificado en HOTEL1 (`4423d19fc114`, 2026-11-24); resto de packs sin tocar** |
| **F153.6 Origen desconectado no bloquea el cambio** | **`ZigbeePackTransferPlannerTest`/`ZigbeeTransferEngineContractTest`** | **Implementado: `AWAITING_SOURCE` sin tope, el pack cierra `COMPLETED` y la retirada se reanuda al volver el origen; migración 0172** |
| **F153 Verdad del cambio de antena y coherencia de dispositivos** | **`ZigbeeAntennaConsistencyTest`/`ZigbeePackTransferEnginePlannerTest`/`ZigbeeTransferEngineContractTest` + BLOCK 114** | **Implementado: verificación por datos reales, `LOST`/`DEGRADED`/`PENDING_VERIFICATION`, limpieza de origen confirmada, reverificación a 20/60/180 s, coherencia BD↔antena (CLI/endpoint/health) y freno de cambios seguidos; migración 0168** |
| **F179 Ausencia real del radar y desbloqueo de `OCCUPANCY_UNCERTAIN`** | **`StandardOccupancyRadarHealthTest` (16) + BLOCK 106** | **Implementado: la salud del radar es la misma para puerta y presencia (estado vivo, no la última fila), `RADAR_SILENCE_ABSENCE_SECONDS` (def. 300) acepta ausencia con última lectura ABSENT, la incertidumbre nacida del propio ciclo de puerta se resuelve (`entry_cycle_cleared`), el resolutor no escribe sin cambio material; sin migración, sin Tuya y sin pollers** |
| **F180 Sentido del ciclo de puerta y vacío imposible sin salida** | **`StandardOccupancyPolicyTest`/`StandardOccupancyEngineTest`/`StandardOccupancyV2Test` + BLOCK 115** | **Implementado: un `OPEN` repetido (rebote del SNZB-04P) ya no invierte el ciclo de entrada en salida, el sentido se decide con el estado previo, la entrada queda acreditada por sensores (`occupancy_json.entry_evidence_ms`) y el resolutor de plazos la respeta; `exit-scan` deja de fallar con HY093 al marcar el switch inalcanzable; replay del corpus real de HOTEL1 sin vacíos; sin migración, sin Tuya y sin pollers** |
| **F181 Dos radares equivalentes por sala STANDARD** | **`RoomRadarFusionTest` + BLOCK 116** | **Implementado (código): `RoomRadarResolver` como fuente única, `RoomRadarFusion` (cualquier `PRESENT` ocupa, dos `ABSENT` fiables vacían, un radar caído deja la sala en `UNKNOWN`), estado por radar en `iot_sessions.presence_devices_json` (migración `0171`), evidencia DP1/DP9 por dispositivo, segundo radar en el alta (máx. 2) y Radar Studio con `device_id` y selector; prueba física pendiente** |
| **F181.1 Radar Studio dual seguro** | **`RadarCalibrationGuardTest`/`RadarStudioMultiContractTest` + `radar-multi-ui.test.js` + BLOCK 116** | **Implementado: consola dual con dos tarjetas, franja de fusión separada de la señal individual, identidad persistente del objetivo, `RadarRoomCalibrationGuard` (una calibración activa por habitación, 409 `radar_room_calibration_active`), `device_id` obligatorio en escrituras de sala dual, descarte de respuestas tardías, aviso de datos en pausa y factoría única `RadarAssessmentProvider::make()`; sin migración, sin Tuya y sin pollers** |
| **F181b Radar sin pack (solo antena)** | **`PresenceProvisioningTest`** | **Implementado: `radar-provision.php --no-pack --antenna=<code> --label=<n>` deja `devices.pack_id=NULL`, hereda perfil y mapa de la antena (`dev2` incluido) y fuerza el modo banco; usado para `radar-doble-1/2` en `oficina-2`** |
| **F182 Componentes del pack en el listado** | **`RoomPackComponentsTest`/`RoomControlTest`/`PanelV2UiTest`** | **Implementado: columna «Componentes» (ESP · QR · cerradura · puerta · luz · radar) en `/panel → Habitaciones`, `components`/`components_summary` aditivos en `/api/v1/rooms/controls`, carga por lote sin N+1, QR/cerradura heredan el ESP, puerta/luz no se degradan por silencio, radar con frescura y dos radares por peor estado; sin Tuya, sin MQTT y sin pollers** |
| **F183 Salud real del radar en el listado** | **`RadarComponentStatusProviderTest`/`RoomPackComponentsTest`** | **Implementado: el radar usa `RadarStateStore` (`last_received_at_ms`), no `devices.last_seen_at`; habitación vacía con tramas vivas = verde/sin presencia, señal antigua = ámbar, rojo solo con `availability=offline` fresca; presencia, conectividad y pipeline separados; dos radares fusionados; sin consulta activa, sin MQTT, sin migración y sin pollers** |
| **F184 Listado de packs legible y con estado real** | **`PackComponentStatusTest`/`PackListUiTest`/`pack-view.test.js` + BLOCK 117** | **Implementado: fila de dos líneas sin truncar el nombre, detalle expandible, estado por componente (En línea/En espera/Degradado/Sin datos/Retirado/En banco), resumen «n/m en línea» con barra segmentada y refresco por parcheo; `component_status`/`health_summary` aditivos; sin migración, sin Tuya y sin pollers** |
| **F185 Availability en todas las antenas y payload JSON** | **`ZigbeeMqttMessageMapperTest`** | **Implementado: `availability.enabled` en dev/dev2/prod (`active.timeout=30`, `passive.timeout=1500`); el mapper acepta `{"state":"online"}` y el texto plano, descarta el resto como `invalid_availability`; `devices.online_state`/`online_probed_at` reflejan la conectividad real; sin migración, sin Tuya y sin pollers. Hotel sin coordinador desde 2026-11-29 13:31 (Dongle-M mudo)** |
| **F186 Pack y hueco del plano desde el cajón** | **`RoomAssignmentTest` + BLOCK 118** | **Implementado: tarjeta «Pack y posición en el plano» en el cajón de la habitación, `GET /rooms/{id}/assignables` y `PUT /rooms/{id}/{pack,slot}`; packs y huecos ocupados deshabilitados y rechazados por el servidor (`409 pack_in_use`/`slot_in_use`) dentro de la transacción con bloqueo de fila; `ApplyPackService` con modo `safe` (el `replace` histórico se conserva), `MapAssignmentService` con `expect_empty`, `PATCH /rooms/{id}` ya no roba packs; el modal antiguo deja de asignar packs; sin migración, sin Tuya y sin pollers** |
| **F187 Intercambio real del ESP entre packs** | **`DevicePackSwapTest` + BLOCK 119** | **Implementado: `DevicePackSwapService` (`swap`/`move`, solo `RPI`), transacción con `FOR UPDATE`, un ESP por pack (`409 pack_has_multiple_esp`), etiqueta reescrita solo desde el código del pack (`retagLabel`) y auditoría `device_pack_swap`; `POST /api/v1/devices/pack-swap` y `/pack-move` con dry-run por defecto, CLI `bin/device-pack-swap.php` y `PATCH /devices` ya no deja dos ESP en un pack; el listado de packs y la tarjeta de dispositivos publican `pack_code`/`declared_pack`/`pack_mismatch` y muestran «GRABADO …» aunque el ESP esté caído; sin migración, sin Tuya y sin pollers** |
| **F188 Veracidad de ocupación en huecos asignados** | **`RoomOccupancyTruthTest`/`MapRoomViewBuilderTest`/`StayStateMachineTest`/`room-visual.test.js` + BLOCK 120** | **Implementado: veredicto único `RoomOccupancyTruth`, `occupancy_truth` aditivo en `/map/state`, el plano no pinta dentro sin evidencia, `exit-scan` y `exitDetected()` cubren `OVERSTAY`, CLI `bin/map-occupancy-audit.php` (dry-run/`--apply` con snapshot y auditoría); sin migración, sin Tuya y sin pollers** |
| **F190 Veracidad de episodios de ocupación** | **`StandardOccupancyExitSilenceTest` (15)/`OccupationEpisodeAuditorTest` (15) + BLOCK F190** | **Implementado: la verificación de salida espera la ventana de ausencia por silencio antes de convertirse en incertidumbre, la cancelación guarda su motivo, `bin/occupation-audit.php` detecta y divide episodios físicos fusionados (credencial o apertura tras ≥5 min de vaciedad) con snapshot y rollback; 503 separada en 3 episodios y 11 ocupaciones más reparadas; sin migración, sin Tuya y sin pollers** |
| **F191 Repetición del contacto no crea ocupación** | **`DoorRepeatOccupationTest` (15) + BLOCK 121** | **Implementado: `postStandardCommit` exige `door_repeat=false` antes de abrir ocupaciones F143 o clips F141; el heartbeat horario del SNZB-04P ya no genera fantasmas; `bin/occupation-door-repeat-audit.php` detecta y purga solo con `--apply`; sin migración, sin Tuya y sin pollers** |
| **F193 Clips del hotel en el almacén remoto `mail`** | **`HotelClipPathTest`/`HotelClipRangeTest`/`HotelClipStoreTest`/`HotelClipUploaderTest`/`HotelClipStorageContractTest` + BLOCK 122** | **Implementado: los MP4 de entrada/salida se suben comprimidos al nodo `mail` (H.264 CRF 30 a 10 fps, −80 %), retención de 30 días y lectura por el mismo endpoint con `Range`; verificación sha256 antes de borrar el local; modo `shadow` previo al corte; gate SSH con sshd dedicado en el tailnet (2222) y sin abrir puertos; migración 0173; sin Tuya y sin pollers nuevos** |
| **F192 Purga de estancias de prueba y salas sintéticas** | **`TestStayPurgeTest` (29) + guardia del runner** | **Implementado: `bin/purge-test-stays.php` (dry-run/`--apply`/`--rollback`/`--from-idempotency`, snapshot y criterio único `TestStaySignature`); runner con pack+sala+RPI sintéticos y limpieza al salir; bloques 8, 9, 17, 19, 20, 21, 22, F41, F42 y F51 sin salas reales; `sim-scenario.php` y `dev-create-stay.php` ya no eligen salas reales; E2E F54 borra su estancia; `_assert_no_real_room_stays` falla si reaparecen; purgadas 8.503 estancias de prueba en total (11 con referencias VB6 quedan para revisión); sin migración, sin Tuya y sin pollers** |
| **F194 Ningún script de prueba crea estancias en salas reales ni demo** | **`TestRoomPolicyTest` (37) + `TestStayPurgeTest` (57) + guardia global del runner** | **Implementado: `TestRoomPolicy` (`TST-*` única permitida, motivo `not_synthetic_room`); `sim-scenario.php` sin auto-selección ni `--allow-real` (SKIP sin `--room-id`, exit 2 en sala no `TST-*`); `dev-create-stay.php` igual; F126/F188 con salas `TST-*`; guardia del runner por lista `code:id` de todas las salas no `TST-*` + aviso de claves; limpieza de claves de idempotencia en el `trap`; fixture demo sin estancias; `--demo-and-test-rooms` y prefijos completos en el purgador; sin migración, sin Tuya y sin pollers** |
| **F206 Listado ligero de disponibilidad de habitaciones** | **`RoomAvailabilityStateTest` + BLOCK 127** | **Implementado: `GET /api/v1/rooms/availability` (`rooms:read`) devuelve por sala `STANDARD` uno de `UNAVAILABLE` (CLEANING/OUT_OF_SERVICE) · `OCCUPIED` (huésped/ trabajadores/estancia OCCUPIED o OVERSTAY) · `RESERVED` · `FREE` (incluye salas sin pack); una consulta local, `{generated_at, rooms:[{room_id, code, state}]}`; sin migración, sin Tuya y sin pollers** |
| **F203 Actividad física sin estancia** | **`UnattendedActivityClassifierTest` + BLOCK 125** | **Implementado: aperturas `PROXIMITY=OPEN` sin estancia vigente visibles en el cajón de la sala, el listado de habitaciones, el registro de eventos (filtro `without_stay`), el plano 3D y el endpoint `/api/v1/analytics/unattended-activity`; solo lectura, sin migración, sin Tuya y sin pollers** |
| **F205 QR de huésped con llegada infinita** | **`QrArrivalWindowTest`/`QrIssueServiceTest`/`QrValidateServiceTest` + BLOCK 126** | **Implementado: `QR_ARRIVAL_WINDOW_MINUTES <= 0` (default 0) = llegada ilimitada; `expires_at` NULL en BD y `null` en la emisión; token con `exp` centinela de 10 años; `arrival_deadline` null; ventana de uso intacta (`valid_until`); migración 0175; rollback con `QR_ARRIVAL_WINDOW_MINUTES=15`; sin Tuya y sin pollers** |
| **F202 Ocupación veraz: salida sin auto-cancelación y puerta abierta** | **`F202OccupationTruthTest` (27) + `StandardOccupancyPolicyTest`/`StandardOccupancyV2Test`/`StandardOccupancyEngineTest`/`OccupationBackfillPlannerTest`** | **Implementado: la actividad de la trama ABSENT ya no cancela la salida; solo cancela la actividad DENTRO de la calma; puerta abierta + ausencia sostenida (30 min, radar sano, sin estancia ni acceso pendiente) cierra la ocupación (`door_open_long_absence`); una república cacheada de OPEN no reinicia el reloj de 3 h; `recordOccupancyConfirmed` deja de crear una «entrada» por cada vuelta de INCERTIDUMBRE; `bin/occupation-trim.php` recorta con hueco exacto (`open_at`) y retira republicaciones cacheadas; sin migración, sin Tuya y sin pollers** |
| **F151.1 Reset de WiFi con pulsación larga y diagnóstico del portal** | **`WifiProvisioningResetTest` + `EspVariantTest`/`FirmwareOtaTest`/`FirmwarePackDeclarationTest`/`F116RemoteOpenTest`** | **Implementado: el borrado de credenciales exige mantener GPIO21 3 s, la espera de liberación está acotada, 3 reintentos de conexión antes del AP y motivo (`no_ssid`/`wifi_fail`/`button`) en `meta_json.provisioning`; `CERRADURA 2.9-ota-r2` flasheada en HOTEL1 (`4423d19fc114`) el 2026-11-24** |

### F187 — Intercambio real del ESP entre packs

- **Motivo**: el cambio físico de los ESP de dos packs se hacía con un
  `UPDATE devices SET pack_id` a mano: sin validación, sin auditoría y sin
  impedir que un pack acabara con dos placas. El listado no lo reflejaba.
- **Servicio**: `api/src/Domain/Devices/DevicePackSwapService.php`.
  - `swap(chipA, chipB)`: intercambia los packs de dos `RPI`.
  - `move(chip, packId)`: cambia un `RPI` de pack (`0` lo deja sin pack).
  - Solo `RPI` (`422 only_esp_can_move`); sin pack no se intercambia
    (`422 device_without_pack`); el mismo dispositivo o el mismo pack se
    rechazan; el destino con otro ESP responde `409 pack_has_multiple_esp`.
  - Todo en una transacción con `SELECT … FOR UPDATE`. La etiqueta solo se
    reescribe si contiene el código del pack de origen
    (`retagLabel`, público y estático, sin nombres fijos).
  - `audit_log`: `action=device_pack_swap|device_pack_move` y
    `device_pack_swap_reconciled` cuando la base ya tenía ese estado.
- **API**: `POST /api/v1/devices/pack-swap` y `POST /api/v1/devices/pack-move`
  (`rooms:write`). Sin `apply:true` solo devuelven el plan.
- **CLI**: `php bin/device-pack-swap.php --a=<chip> --b=<chip> [--apply]`
  (dry-run por defecto) y `--chip=… --pack=<id|código>`. Con `--confirm` audita
  la disposición actual (`device_pack_swap_confirmed`) sin tocar dispositivos.
- **Un ESP por pack en cualquier camino**: `DeviceService::update()` rechaza
  un `PATCH` que movería un `RPI` a un pack que ya tiene otro.
- **Listados**: `component_status` publica `pack_code`, `declared_pack` y
  `pack_mismatch`. El listado de packs y la tarjeta de dispositivos pintan
  «GRABADO `<pack>`» aunque el ESP esté caído; el detalle muestra «Pack» y
  «Pack grabado · distinto del actual». La fila identifica el chip.
- **Estado real (2026-11-30)**: los ESP de HOTEL1 y HOTEL2 ya están
  intercambiados en la base (`8035d19fc114` en HOTEL1 y `4423d19fc114` en
  HOTEL2). Cada placa conserva el pack grabado de fábrica, así que el aviso
  «pack grabado distinto» es correcto hasta reflashear.
- **Ojo**: intercambiar dos veces los mismos ESP los devuelve a su pack
  anterior (una involución). El CLI lo avisa; para fijar un destino se usa
  `--chip/--pack` (`move`), que sí es idempotente (`409 same_pack`).
- **Verificación**: `php tests/Unit/DevicePackSwapTest.php` y BLOCK 119 del
  runner (dry-run, apply, move idempotente, conflictos, auditoría y listados).
  Sin migración, sin Tuya y sin pollers.

### F193 — Clips del hotel en el almacén remoto `mail`

- **Motivo**: los vídeos de entrada y salida de cada habitación se acumulaban en
  cerraduras con retención de 24 h. Se mueven al nodo `mail`
  (reconocimientoFacial prod, tailnet `100.106.48.118`), comprimidos y durante
  30 días, sin cambiar la URL ni la autenticación del navegador.
- **Topología**: `hotel-clip-uploader` sube cada clip cerrado por SSH al gate
  del nodo; `GET /api/v1/hotel-camera-clips/{id}/video` sirve desde local si el
  fichero existe y, si no, hace proxy `Range` al almacén. **El navegador nunca
  habla con `mail`** y no se abre ningún puerto público.
- **Gate** (`ops/hotel-clip-store/gate.sh`): `ping`, `df`, `put`, `stat`,
  `read`, `delete`, `list`. Valida el código de cámara (`^[a-z0-9][a-z0-9_-]{0,63}$`),
  fecha ISO e id numérico, rechaza metacaracteres y comprueba que el fichero es
  regular y no un symlink bajo `store/`. Un hash distinto no escribe nada.
- **sshd dedicado**: Tailscale SSH intercepta el puerto 22 e **ignora**
  `authorized_keys`; por eso el almacén usa
  `cerraduras-hotel-clip-sshd.service` en el 2222, solo en la IP del tailnet y
  loopback, con `AllowUsers hotelclips` y `ForceCommand`. ufw solo permite 2222
  `in on tailscale0`.
- **Subida**: `HotelClipUploader` solo toma clips `SAVED` con
  `stop_after <= now - (CLIP_SECONDS + 5)` (nunca una cola de MP4 a medio
  escribir), reclama con `UPDATE … WHERE storage_state='LOCAL'`, calcula sha256,
  sube, **verifica con `stat`** y solo entonces marca `REMOTE` y borra el local
  (en modo `remote`). Los `UPLOADING` huérfanos vuelven a `LOCAL` a los 10 min.
- **Compresión** (`compress.sh`, timer 03:00): H.264 `slow` CRF 30, 10 fps, sin
  audio, `+faststart`, con `nice 19`, `ionice -c3` y `CPUQuota=30%`. Valida con
  `ffprobe` (duración ±1 s, ≥1 frame) y solo sustituye si pesa menos. Medido:
  **2.556.458 → 512.422 bytes (−80 %)** en 5 s de CPU.
- **Retención** (`retention.sh` en el nodo, timer 04:00, y `video-retention.php`
  en cerraduras): 30 días (`HOTEL_CAMERA_RETENTION_DAYS`), tope del 20 % por
  pasada en el nodo. En cerraduras la fila se marca `DELETED` solo si el nodo
  confirma el borrado; si no, se reintenta.
- **Modos**: `HOTEL_CAMERA_STORAGE_MODE=local|shadow|remote`. `shadow` sube y
  verifica sin borrar el local; `remote` borra tras verificar y sirve del nodo.
  Al pasar a `remote`, `purgeVerifiedLocals()` retira los MP4 que dejó `shadow`
  comprobando el hash. Un modo desconocido cae en `local`.
- **Datos**: migración `0173` (columnas aditivas en `hotel_camera_clips`:
  `storage_state`, `remote_node`, `remote_path`, `sha256`, `bytes_original`,
  `bytes_final`, `uploaded_at`, `upload_attempts`, `last_upload_error`,
  `compressed_at`). Las filas existentes quedan `LOCAL`.
- **CLI**: `bin/hotel-clip-uploader.php [--once] [--mode=] [--clip-id=]`,
  `bin/hotel-clip-migrate.php [--apply]`, `bin/hotel-clip-audit.php [--json]
  [--sync-meta]`, `php bin/video-retention.php --hotel-days=30`.
- **Salud**: `health/deep` → `checks.hotel_clip_storage` (modo, alcance, cola,
  fallos, espacio, última subida y compresión). `system-status` incluye el
  worker `hotel-clip-uploader`.
- **Operación**: `ops/hotel-clip-store/README.md` (instalación idempotente,
  `selftest.sh` del nodo, verificación y reglas). **No publicar** ningún puerto
  público ni reutilizar el sshd principal.
- **Verificación**: `HotelClipPathTest` (9), `HotelClipRangeTest` (12),
  `HotelClipStoreTest` (21), `HotelClipUploaderTest` (16),
  `HotelClipStorageContractTest` (78) y BLOCK 122 (17 comprobaciones: gate,
  sshd, retención, integración real con el nodo con SKIP si no responde).
- **Estado (2026-12-01)**: los 119 clips existentes se migraron al nodo
  (`api/data/hotel-cameras` solo conserva pósters, 21 MB), `.env` en `remote`,
  auditoría `0` perdidos y `0` huérfanos. Compresión real: 10 clips
  comprimidos de golpe con **15,9 MB ahorrados** (p. ej. 1.767.392 → 244.974
  bytes). Un clip comprimido se reproduce por el endpoint (200 y 206 con
  `Range`, H.264 720p 10 fps). `health/deep` → `mode=remote`, `reachable=true`,
  `queued=0`, `failed=0`, 95 GB libres. `system-status` da
  `hotel-clip-uploader` online (1 instancia).
- **Regresión**: **2273 passed / 23 failed / 17 skipped**. Los 23 fallos son de
  estado/datos y preexistentes: F149/F152 (el plano se vació en F149.9: 7
  asignaciones en BD), F147 (3 packs sin antena), F91/F108 (ingress), F87
  (timer en `stop-all.sh`), F118 (restore de radar), F83 y A2 trigger. Ningún
  fallo toca cámaras del hotel ni clips.
- **Bug corregido en pruebas**: el `stat` del gate respondía siempre `MISSING`
  por una edición que unió dos líneas; la verificación post-subida lo detectó
  sin borrar ningún local (comportamiento correcto). Corregido y cubierto por
  `selftest.sh` y BLOCK 122.
- **Bug corregido en el nodo**: la compresión corre como root y dejaba los MP4
  sin permiso para `hotelclips` (el gate no podía leerlos). Ahora preserva
  dueño y permisos (`chown/chmod --reference`).

### F100 — Actualización remota de firmware (OTA)

- **Verificado en banco (2026-10-30)**: ESP `d443229fc114` (device 23, oficina)
  pasó `IMAN 2.6-ota → CERRADURA 2.6-ota → IMAN 2.6-ota → CERRADURA 2.6-ota`
  por OTA, con confirmación posterior al reinicio automático del ESP.
- **No requiere reinicio manual**: el firmware reinicia tras escribir la imagen;
  el panel pasa a `COMPLETED` cuando llega `firmware-confirm`.
- **WiFi/NVS**: ambos sketches conservan `ssid/pass/last_ssid` y `device-cred`
  en un build nuevo. `CERRADURA` lo borraba (caía al portal de provisioning y
  no confirmaba); corregido y cubierto por `FirmwareOtaTest`.
- **Descarga OTA**: `collectHeaders({Content-Type, X-Firmware-SHA256})`, no
  reportar progreso con la misma sesión HTTP durante la descarga y vaciar el
  buffer TLS aunque `connected()` sea `false`.
- **Confirmación**: solo se acepta JSON de la API (nunca el HTML del gate).
- **Rutas**: `/dashboard-api/firmware-{update,download,progress,confirm}` deben
  ir directas a `127.0.0.1:8080` en Apache, antes del catch-all al panel-gate.
- **Flasheo directo**: `firmware/flash-variant.sh` (backup + bootloader +
  particiones + boot_app0 + app, sin tocar NVS).
- **Regresión**: `FirmwareOtaTest` 57 checks, `EspVariantTest`, `PanelDeviceEditTest`;
  compilación de ambos sketches con `arduino-cli` y tabla `ota_0/ota_1/otadata`.

### F101 — Edición fiable de dispositivos en el panel (RF-201…RF-206)

- **Bug**: en `/panel` → Dispositivos, la variante del ESP no cambiaba al pulsarla.
  La clase `act` se generaba como texto fijo al abrir el modal; `@click` actualizaba
  `devForm.subtype` pero el botón no tenía binding reactivo.
- **UI**: segmentos de tipo y variante con `:class`/`:aria-checked`; aviso de variante
  efectiva, cambio solicitado, capacidad OTA y firmware publicado por variante.
- **Guardado**: si cambia la variante se solicita la OTA **antes** del `PATCH`; si la
  OTA falla no se guarda nada; si el `PATCH` falla se cancela la operación recién
  creada. Reintentar la misma variante no duplica la operación.
- **Errores**: `api()` conserva `error.code`; el formulario traduce `ota_not_capable`,
  `firmware_release_not_found`, `firmware_operation_active`, etc.
- **Cancelar**: la tarjeta permite cancelar una operación `WAITING`.
- **Verificación**: `php api/tests/Unit/PanelDeviceEditTest.php` (31 checks) +
  `PanelProvisioningUiTest`, `FirmwareOtaTest`, `EspVariantTest`. Sin cambios de
  contrato ni polling a Tuya.

### F95 — Flujo universal de verificación Zigbee (RF-162…RF-167)

- **Alcance**: SNZB-04P, ZY-M100-S_2 y ZBMINIL2 de `almacenZigbee`. Sin Tuya.
- **Flujo**: preflight + 4 tarjetas (puerta, radar dentro, radar fuera, luz) +
  veredicto. Sin modo experto.
- **Polaridad**: `devices.meta_json.door_polarity`, aplicada en
  `ZigbeeMqttEventProcessor`; el endpoint `v2/door/polarity` la detecta con la
  puerta cerrada, corrige el estado de sesión y permite deshacer.
- **Intentos**: `attempt/start|check|cancel` con `attempt_id`, ventana explícita,
  un solo intento activo por sala (`flock` + `409`) y `SKIP` que no cuenta como PASS.
  `run/reset` archiva una corrida en curso, cancela el intento activo y crea otra desde Puerta.
  La UI ofrece `Reiniciar toda la prueba` en cualquier paso y en el preflight.
- **Radar**: `radar_inside`/`radar_outside` juzgan reportes reales (incluye
  `no_context`), con margen de fading y efectos falsos; ajuste con
  `ZigbeeRadarCalibrationService`.
- **Luz**: `switch/test` con gateway Zigbee + confirmación humana; discrepancia
  con telemetría → FAIL.
- **Evidencia (RF-168)**: `attempt/events` resume solo la ventana del intento; la
  puerta muestra `0/3` y solo cuenta pares de esa ventana; el radar tiene cuenta
  atrás y bloquea validar/ajustar durante la espera (cancelar sigue disponible).
- **Luz (RF-169)**: preparación OFF + confirmación, una pregunta por orden y
  telemetría solo si el reporte es posterior a la orden (`fresh`); sin reporte
  fresco la observación humana manda.
- **Salud (RF-163.4)**: `DeviceHealth` distingue `online`/`idle`/`stale`/`missing`.
  El radar (Router) sin push es `SIN DATOS`; puerta y luz (EndDevice, solo emiten al
  cambiar) quedan `RECONOCIDO` con “sin actividad”, no `SIN DATOS` ni rojo.
- **Veredicto**: `CORRECT`, `WITH_RESERVES`, `REVIEW`, `INCOMPLETE`,
  `NOT_EVALUABLE`; reposo de 30 min diferido bajo demanda.
- **Calibración (RF-170…RF-173)**: `RadarDistanceQuality` evalúa las muestras de
  `target_distance`; `RadarCalibrationPlanner` propone alcance por separación o por
  comportamiento. `v2/radar/calibrate` mide dentro/fuera, aplica, exige reentrada y
  permite restaurar. La ventana se reinicia tras cada ajuste.
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 68) + units
  `DoorPolarityTest` (9), `SensorVerdictTest` (10), `DeviceHealthTest` (18),
  `AttemptEvidenceTest` (17), `RadarCalibrationTest` (22), ampliaciones de
  `SensorCalibrationValidatorTest` (81) y `SensorRunStoreTest` (23). Regresión:
  **859 passed, 0 failed, 13 skipped** (incluye reset global,
  `attempt/events` y `radar/calibrate`). Prueba física pendiente.

### F94 — Asistente de verificación física de sensores (RF-159…RF-160)

- **Herramienta**: `GET /sensores` · catálogo `assets/sensor-tests.json` · corridas en
  `api/run/sensores/<run_id>.{json,jsonl}`.
- **Validación en servidor**: `POST /dashboard-api/sensores/step/check` evalúa la ventana
  desde el inicio del paso con `SensorCalibrationValidator` (11 reglas: puerta, radar,
  efectos, ajustes y paneles). La UI solo presenta y pulsa.
- **Corrida**: `run/start` guarda settings y efectos iniciales; `step/start` fija `t0`;
  `run/finish` genera el resumen. Export JSON/Markdown.
- **Calibración**: embebida (mismos endpoints Zigbee de F93) y con restauración verificable.
- **Sin cuota**: solo BD local (y MQTT al aplicar calibración). Sin pollers; el refresco
  de eventos se detiene con la pestaña oculta.
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 67) + units
  `SensorCalibrationValidatorTest` (45) y `SensorRunStoreTest` (17). Regresión:
  **725 passed, 0 failed, 15 skipped** (incluye el flujo HTTP run→step→finish). Uso en
  campo pendiente.

### F102 — Motor de calibración por operaciones (RF-174…RF-178)

- **Operación única**: `POST /dashboard-api/sensores/v2/radar/operation` con
  `start_measure|finish_measure|adjust|check_confirmation|start_reentry|finish_reentry|restore|cancel`.
  Una sola operación activa; segunda petición `409`.
- **Confirmación tardía**: `publish()` no bloquea; `confirm()` reconcilia el
  último reporte. `AWAITING_CONFIRM` → `STABILIZING`; un timeout es
  `INDETERMINATE`, no fallo definitivo.
- **Ventanas**: `RadarMeasurement` acota por tiempo, detecta cambio de
  configuración y no mezcla mediciones de distinta `config_version`. El mínimo
  8 reportes/10 s queda como respaldo; F103 añade la evidencia `state_hold`.
- **Protección**: el planificador no baja del límite interior conocido
  (`would_break_inside`); una reentrada fallida prioriza recuperar detección.
- **UI**: `/radar/state` es la fuente única; `radar-view`/DOM estable, sin
  re-render continuo; fases y acciones vienen del servidor.
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 68B) + units
  `RadarMeasurementTest` (21) y `RadarCalibrationTest` (28). Regresión:
  **867 passed, 0 failed, 13 skipped** (incluye el flujo HTTP `radar/state`
  y la operación única). Prueba física pendiente.

### F103 — Evidencia event-driven del calibrador de radar (RF-207…RF-212)

- **Origen**: el ZY-M100-S_2 solo publica cambios. En reposo puede pasar >30 s
  sin mensajes; la corrida real `14-20261030T105308Z-2fdf49` tuvo ventanas de
  0, 1, 6, 0, 2, 2, 3 y 1 reportes, por debajo del mínimo 8/10.
- **Seed crudo (RF-207)**: la calibración usa el último `presence_events` del
  radar, no `iot_sessions.presence_state`, para que la fusión no oculte la señal.
  La rama de candidatos refresca `last_presence_event_at` sin tocar el estado.
- **Suficiencia (RF-208/209)**: `state_hold` (seed fresco + ventana >=10 s),
  `transition` (reentrada con `PRESENT` real) y respaldo 8/10. `continuous`,
  `any_present` y `outcomeForPhase()` separan dentro/fuera/reentrada.
- **Validador (RF-210)**: la sesión v2 es la autoridad; se eliminan los umbrales
  de 30/50 s y se comparan los efectos del tramo exterior antes de reentrada.
- **Flujo (RF-211)**: `OUTSIDE_PASS` sin candidatos → `DONE/PASS`; un ajuste en
  `REENTRY` vuelve a `OUTSIDE_FIXED`; textos en el orden correcto.
- **UI (RF-212)**: estado crudo en vivo, ventana de 30 s y mensajes que
  distinguen "sin reportes nuevos" de "sensor sin datos". Sin polling Tuya ni
  migración.

### F104 — Autocalibración del radar por punto exterior y punto medio (RF-213…RF-218)

- **Motivo**: el primer enfoque de F104 pedía caminar hasta que el radar
  perdiera la presencia; con alcance 6 m y puerta a 1 m obligaba a alejarse
  varios metros. El flujo correcto mide el punto exterior elegido.
- **Punto exterior (RF-213)**: `OUTSIDE_MEASURE` abre 20-30 s en el punto donde
  NO debe detectarse. `P` sale de `target_distance` mientras el radar detecta;
  si está en `state_hold`, se usa la última distancia del seed. No se camina.
- **Punto medio (RF-214)**: `I` = referencia interior; si `P - I >= 0.45 m`,
  `R = snap((I+P)/2, 0.15)` acotado a `[I+0.15, P-0.15]`. Si `P <= I`, se
  detiene con `no_distance_separation`; no se baja la sensibilidad a ciegas.
- **Sin detección exterior**: si el radar ya no detecta en el punto, no hay
  `P`; se mantiene el alcance actual (`outside_already_clear`) y se sigue con
  la pasada.
- **Automático (RF-215)**: `finish_measure` publica el candidato, espera
  confirmación por push, estabiliza y pasa a `OUTSIDE_VERIFY`. La calibración
  confirmada se persiste en `devices.meta_json.calibration`.
- **Verificación (RF-216)**: ventana exterior de 20-30 s; si sigue detectando y
  hay separación válida, baja sensibilidad un paso (máx. 3 intentos). Reentrada
  fallida sube sensibilidad/alcance o se detiene. Se mantiene la pasada de 3.
- **UI/contrato (RF-217)**: sesión v3 `outside_point_v1`, fases
  `OUTSIDE_MEASURE`/`OUTSIDE_VERIFY`, `outside_measure` y `calibration`
  aditivos. La medición exterior usa `start_measure`/`finish_measure`.
- **Restauración (RF-218)**: `restore` vuelve al inicio del paso y limpia la
  evidencia fallida; `OUTSIDE_SCAN` se migra a `OUTSIDE_MEASURE`.
- **Polaridad (F104.1)**: al empezar, la puerta se asume cerrada. `door/polarity`
  usa el último reporte del SNZB-04P aunque sea antiguo (es edge-triggered), sin
  pedir «abre y cierra una vez».
- **Verificación**: units `RadarMeasurementTest`, `RadarCalibrationTest`,
  `RadarWizardV3Test`, `SensorCalibrationValidatorTest`; BLOCK 68C del runner.
  Sin migración ni polling a Tuya.

### F104.3 — Polaridad estable y arranque cerrado de puerta (RF-219/RF-220)

- **Polaridad**: `DoorPolarityEvidence` usa la última evidencia de puerta
  **cerrada** bajo la polaridad vigente. Ignora `bootstrap`, `resync` y eventos
  de otra polaridad. Si el último evento es `OPEN`, no cambia la polaridad; si no
  hay evidencia, mantiene la actual. Sin 422 por antigüedad.
- **Arranque**: `startAttempt('door')` confirma `CLOSED` con barrera
  (`confirmDoorClosedForAttempt`), por lo que un `OPEN` atrasado no arranca el
  intento en abierto. El intento guarda `door_closed_confirmed_at`.
- **UI**: `Validar puerta` solo con `waiting_for != 'close'`; con apertura
  pendiente pide cerrar. Si la secuencia empieza por `CLOSED`, ofrece
  **Invertir polaridad y repetir** (`force` en `door/polarity`).
- **Verificación**: units `DoorPolarityEvidenceTest`, `AttemptEvidenceTest`,
  BLOCK 68D y regresión completa. Sin migración ni cambios en el radar.

### F93 — Calibración y veracidad de sensores (RF-154…RF-158)

- **Presencia (RF-154)**: `apply` solo con decisión confirmada; `CANDIDATE_PRESENT` y
  `CANDIDATE_ABSENT` se auditan y no mutan la sesión. El modo radar se resuelve por sala
  (almacén hereda el tipo; sala normal exige `presence_mode_override`). La decisión se
  calcula bajo `lockByRoomId()` y con histórico acotado por tiempo (`listForRoomSince`).
- **Puerta (RF-155)**: en Zigbee solo `meta.entity=contact` refresca la puerta; el
  `contact` cacheado en payloads de presencia/batería es `noop`.
- **Calibración (RF-156)**: `presence-calibrate/status|set` atiende Zigbee; el mapper
  guarda `meta.settings`; la escritura usa `bin/zigbee-ingress/publish-json.js`
  (allowlist) y `applied=true` exige un reporte nuevo coincidente. Sin `/get`, sin Tuya.
- **Paneles (RF-157)**: `/live` expone `presence_decision`; `/dashboard` muestra
  `PRESENT?`/`ABSENT?`; el croquis prioriza `CANDIDATE_ABSENT`.
- **Captura (RF-158)**: `bin/sensor-capture.php` (JSONL + marcas + `--analyze`).
- **Frescura (RF-161)**: cada reporte de presencia (aunque sea `noop`/`duplicate`/
  `no_context`/`uncorroborated`) refresca `last_presence_event_at`; un `stale` no. Así
  `presence_stale` refleja "el sensor dejó de emitir", no "no cambió de estado".
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 66) + units
  `ZigbeeRadarCalibrationTest`, ampliaciones de `RadarPresenceDecisionTest`,
  `SensorEventDecisionTest`, `ZigbeeMqttMessageMapperTest` y `croquis-logic.test.js`.
  Regresión local: **706 passed, 0 failed, 16 skipped**. Pruebas físicas y elección de
  parámetros pendientes (ver `docs/ops-sensores.md`).

### F89 — Firmware productivo para la base nueva R35D-B (RF-127…RF-131)

- **Sketch**: `docs/esp32-qr-reader/scanner-relay-prod-r35d.ino`, creado a partir de
  `scanner-relay-prod-12v-robusto-lowpower.ino` (no reescrito desde cero). Copia
  lista para abrir en Arduino IDE: `firmware/scanner-relay-prod-r35d/` (idéntica,
  verificada por el unit).
- **Hardware**: lector R35D-B por UART1 9600 8N1 (RX=18, TX=17, DIR=16 LOW=lectura,
  ASCII+CRLF, no MODBUS); cerradura GPIO15 activo-alto; LEDs rojo GPIO1 / verde GPIO2;
  pulsador GPIO21; sin host USB.
- **Cerradura**: secuencia del proveedor (250 ms + 125×(1/1) + 30×(5/5), LOW final) en
  una tarea FreeRTOS dedicada, no bloqueante. Solo tras HTTP 200.
- **Producción conservada**: WiFiManager/NVS, wipe por build, `device-cred`, TLS/CA, NTP,
  `/api/v1/qr/validate`, health, heartbeat, command-queue, identify, announce, watchdog,
  brownout y prioridad QR. Sin cambios de contrato HTTP ni polling Tuya.
- **QR**: pre-filtro adaptado (sin exigir 2 puntos, `QR_MIN_LEN=8`, buffer 1024 B,
  cooldown 2 s del mismo token). El token de prueba local no está hardcodeado.
- **LEDs**: rojo ON en reposo; verde ON 3 s al abrir. Diagnóstico de arranque por rojo.
- **Verificación**: compila con `esp32:esp32:esp32s3usbotg`; unit
  `api/tests/Unit/R35dProductionSketchTest.php` (32 checks). Pendiente: regresión
  completa y validación física en la placa nueva.

### F88 — Presencia robusta del almacén por fusión de sensores (RF-122…RF-126)

- **Motivo**: el radar 24G emite con la sala vacía `move`→`presence`→`none` cada 1–3 min; F80 lo
  aceptaba al instante y el sistema grababa (visitas 920–931 encadenadas). El radar no es fiable por
  sí solo: hace falta **evidencia física independiente**.
- **Worker de movimiento (RF-122)**: `bin/camera-motion-worker.js` (systemd
  `cerraduras-camera-motion.service`) lee el restream RTSP de go2rtc
  (`rtsp://127.0.0.1:8554/<stream>`), detecta movimiento por diferencia de frames con histéresis y
  publica `POST /almacen-api/motion`. Local, sin cuota Tuya.
- **Fusión (RF-123)**: `devices.last_motion_at` (migración `0125`). Un `PRESENT` de radar en el
  almacén **solo se aplica** si hay movimiento de la cámara INTERIOR reciente
  (`FUSION_MOTION_WINDOW_SECONDS`, def. 20) o evento de puerta reciente
  (`FUSION_DOOR_WINDOW_SECONDS`, def. 90); si no, se audita `discard_reason='uncorroborated'` y **no
  crea visita ni grabación**. `FUSION_INCLUDE_EXTERIOR` (def. false) añade la EXTERIOR. `ABSENT`
  siempre aplica.
- **Fail-safe (RF-123.6)**: sin worker de movimiento, el radar aislado se rechaza; la puerta sigue
  confirmando. Si la sala no tiene cámara INTERIOR, solo la puerta corrobora.
- **Panel (RF-124)**: `live.motion_active`/`motion_age_seconds` y `last_motion_at`/`motion_active`
  por cámara (aditivo).
- **Diagnóstico (RF-125)**: `bin/presence-fusion-report.php` (solo lectura). Documentadas la revisión
  del MC400D (se atasca en `OPEN`) y la recalibración del 24G.
- **Sin cuota (RF-126)**: F74/RF-87 y F78/RF-101 intactos (sin sondeo Tuya).
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 61, marcadores F88) + units
  `SensorEventDecisionTest.php`, `IotSessionServiceTest.php`, `camera-motion-worker.test.js`.
  Regresión: **555 passed, 0 failed, 2 skipped**. Migración `0125` aplicada. En vivo (sala vacía,
  150 s): 4 `PRESENT` del radar → `uncorroborated`, **0 visitas nuevas**, `last_motion_at=NULL`;
  el worker `cerraduras-camera-motion` activo con ambas cámaras (sin tareas falsas).

### F87 — Veracidad de presencia y limpieza de grabaciones del almacén (RF-116…RF-121)

- **Motivo**: el panel `/almacen` mostraba el monigote dentro con la sala vacía (el 24G retuvo
  `PRESENT` 9 min y no había umbral de frescura de presencia), los fantasmas del radar se
  confirmaban como `ENTERED` (bucket `static_seconds=300` y `min_events` contando `presence`
  no-op) y los clips NOISE no se borraban (el tope F73 los dejaba `SAVED` antes del descarte:
  410 clips = 4,7 GB). `warehouse-retention.php` no tenía timer.
- **Presencia (RF-116)**: `live.presence_stale` (def. `PRESENCE_STALE_SECONDS=180`) y
  `warehouse.occupied=false` cuando la señal es vieja; el croquis muestra "PRESENCIA SIN DATOS"
  y no pinta al monigote dentro. **La visita no se cierra** por antigüedad (decisión del operador).
- **Evidencia (RF-117)**: `PresenceEvidence` confirma solo por `moves>=2`, `static_seconds` (def.
  **1800**, migración `0124`) o evento de puerta aplicado; `min_events` queda vestigial. Se
  mantienen F85 (re-entrada) y F86 (contexto de puerta).
- **Grabación (RF-118)**: `RECORDING_INSIDE + DOOR_OPEN` emite `A_ENSURE_RECORDING`; si el tope F73
  finalizó el clip, se arranca uno nuevo (no se encadenan clips por tiempo; el tope de 60 s sigue).
- **Descarte (RF-119)**: `requestDiscard` marca todo estado `<> 'DISCARDED'` (incluye `SAVED`) y el
  recorder borra fichero + póster y pasa a `DISCARDED`. Limpieza de los clips NOISE históricos.
- **Retención (RF-120)**: timer systemd diario `cerraduras-warehouse-retention.timer`; `start-all.sh`
  lo habilita y `stop-all.sh` lo para; `warehouse.retention_days` declarado (1 pruebas / 0 = nunca).
- **Sin cuota**: F74/RF-87 y F78/RF-101 intactos (sin sondeo ni temporizadores Tuya).
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 60, marcadores F87) + units
  `PresenceEvidenceTest.php`, `WarehouseRecordingDecisionTest.php`, `croquis-logic.test.js`.
  Regresión: **537 passed, 0 failed, 2 skipped**. Migración `0124` aplicada (static=1800,
  retention_days=1). En vivo: `live.presence_stale` presente; limpieza de 431+ clips
  (disco `data/cameras` 7,6 GB → 0,5 GB); el timer `cerraduras-warehouse-retention.timer`
  queda activo (diario 04:00).

### F86 — Puerta fiel ante reportes repetidos y re-entrada con contexto (RF-115)

- **Motivo**: con la puerta atascada en `OPEN` por un `CLOSED` perdido, una apertura real llegó como
  `PROXIMITY=OPEN` con el mismo valor y se descartó como `noop`: no refrescó la frescura, no reseteó
  `door_stale`, no empujó al panel y no avisó al motor (la visita salió `PRESENCE` en vez de `DOOR`).
- **Decisión `refresh` (RF-115.1/115.2)**: un `PROXIMITY` real (TUYA, `source != 'resync'`) con el
  mismo valor e instante nuevo actualiza `last_door_event_at`/`last_open_at`/`last_close_at` **sin
  cambiar `door_state`**, audita `discard_reason='refresh'` y dispara los efectos post-commit (luz +
  motor del almacén; `OPEN` en `IDLE` crea visita `DOOR`). El resync REST sigue `noop` (F77.5).
- **Re-entrada (RF-115.4)**: revisa RF-112; la confirmación exige `door_state='OPEN'` además de la
  visita real reciente (los fantasmas con puerta cerrada siguen `NOISE`).
- **UI**: sin cambios (decisión del operador: el sensor manda y el monigote sigue al radar hasta el
  `ABSENT`).
- **Sin migración**: `presence_events.discard_reason` es `VARCHAR(16)` y admite `refresh`.
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 59, marcadores F86) + units
  `SensorEventDecisionTest.php`, `IotSessionServiceTest.php`. Regresión: **519 passed, 0 failed,
  2 skipped**. En vivo: un `CLOSED` real repetido produce `discard_reason='refresh'` sin cambiar
  `door_state` y limpia `door_stale`; el resync REST sigue `noop`.

### F85 — Modelo de detección del pack almacén, puerta fiel y re-entradas (RF-109…RF-114)

- **Motivo**: el 2026-10-06 (sala 12) *entrar → `ABSENT` → re-entrar a los ~6 s* se fusionó en una
  sola visita (`EXIT_PENDING + PRESENT` reabría la misma), y el push `CLOSED` de la puerta no llegó
  (el estado quedó `OPEN`, sin recuperación tras F74). El operador fija el modelo del pack almacén,
  distinto del `/dashboard` de hotel (que **no se toca**).
- **Modelo (RF-109)**: la entrada se detecta por el **primer** disparador de `QR_OK` / `DOOR_OPEN` /
  `PRESENCE` (define `entry_trigger`); dentro del mismo ciclo no se duplica; la salida es al dejar de
  haber presencia (`ABSENT`); una **re-entrada tras `ABSENT` crea siempre visita nueva** (aunque la
  puerta siga abierta y no haya expirado `M`).
- **Fallbacks (RF-110)**: QR sin apertura/presencia → descartar **todas** las grabaciones y `NO_SHOW`;
  puerta sin presencia → descartar; presencia sin QR/puerta → visita `PRESENCE` válida. Revisa el
  `EXTERIOR_ONLY` previo (que conservaba el clip exterior).
- **Puerta fiel (RF-111)**: `POST /almacen-api/sensors/refresh` permite la sonda con cooldown vigente
  si `door_stale` **y** hay transición de puerta sin resolver (`last_door_event_at >
  status_probed_at`), con `reason:"unresolved_transition"`. La apertura manual del panel
  (`/almacen-api/door/open`) emite `EV_DOOR_OPEN` al motor. Sin poller (RF-101).
- **Evidencia (RF-112)**: una re-entrada por presencia tras una visita real (`DOOR`/`QR`, `ENTERED`)
  cerrada dentro de `warehouse_reentry_context_seconds` (def. 300) se confirma (no `NOISE`); los
  fantasmas sin ciclo real siguen `NOISE`.
- **Panel (RF-113)**: filtro `NOISE` + "mostrar descartes" (`include_noise`/`include_no_show`).
- **Migración**: `0123` (`room_types.warehouse_reentry_context_seconds`, def. 300).
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 58, marcadores F85) + units
  `WarehouseRecordingDecisionTest.php`, `WarehouseReentryTest.php`, `PresenceEvidenceTest.php`.
  Regresión: **512 passed, 0 failed, 2 skipped**. Sonda real de puerta verificada
  (`reason:"ok"`); el MC400D seguía reportando `OPEN` por Tuya el 2026-10-06 (incidencia de sensor).

### F84 — Antiruido del radar del almacén y reproducción fiel de la puerta (RF-107 / RF-108)

- **Motivo**: la madrugada del 2026-10-06 el radar (24G V3, room 12) emitió 73 episodios
  `move`→`presence`→`none` con la sala vacía; F80 los acepta al instante y cada uno creó visita
  `PRESENCE` + clips (~1,1 GB). El crudo de un falso positivo es indistinguible de una entrada real y
  F80 se mantiene (presencia con o sin contexto, p. ej. volver con la puerta abierta). Además, el
  replay pintaba la puerta de forma sintética (`phase=enter/exit`).
- **Evidencia (RF-107.2)**: análisis de 60 h/91 episodios — los fantasmas sin puerta son un parpadeo
  único (`m1 p1`, 20-180 s; ninguno con ≥2 `move`), mientras la actividad real reemite transiciones
  (07:00: 6 eventos/64 s; episodio largo: 135 `move`).
- **Antiruido (RF-107)**: la visita por presencia se crea y graba al instante (F80 intacto); al cerrar
  el episodio, `PresenceEvidence` la confirma si `moves≥2` **o** `events≥3` **o** duración≥300 s **o**
  hubo evento de puerta aplicado. Sin evidencia → `outcome='NOISE'`, clips descartados y visita oculta
  del listado por defecto (`include_noise=1`/`outcome=NOISE` la muestran). Umbrales en `room_types`
  (migración `0122`). Las filas quedan como auditoría.
- **Puerta fiel (RF-108)**: `GET /almacen-api/visits/{id}` añade `door { state_at_start, events[] }`
  desde `presence_events` aplicados; `visit-playback.js` solo abre la puerta con intervalos reales
  OPEN→CLOSED (nunca la inventa). Fallback sintético si `door` no viene.
- **Sin tocar el detector ni cuota**: `SensorEventDecision`, `IotSessionService`, `TuyaSensorIngress`,
  el recorder, `/dashboard` y RF-101 quedan intactos; todo sale de `presence_events` (push) y BD.
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 57, marcadores F84) + units
  `PresenceEvidenceTest.php`, `WarehouseRecordingDecisionTest.php`, `visit-playback.test.js`.

### F80 — Presencia del almacén en tiempo real (RF-103)

- **Motivo**: el croquis de `/almacen` no reflejaba la presencia al instante. F75/F76 descartaban el
  `PRESENT` del 24G (puerta abierta o sin ciclo de puerta) antes de llegar al motor y el croquis solo
  pintaba el estado final. Requisito del panel: la visita puede empezar por QR, por apertura de puerta
  **o al detectar presencia**, y la puerta puede quedar abierta a propósito (entrar/salir/volver).
- **Presencia (RF-103.1/103.2)**: en `ALMACEN_BEBIDAS` todo `PRESENT` de provider TUYA (`presence` y
  `move`) se aplica al instante (sin F48 ni veto de puerta). Un `PRESENT` sin ciclo crea visita
  (`entry_trigger=PRESENCE`, `ENTERED`) y arranca ambas cámaras. `ABSENT` limpia. Deroga RF-91.2/RF-92.1.
- **Contrato (RF-103.3)**: `GET /almacen-api/state.live.recent_presence` (aditivo, últimos aplicados);
  el SSE lo empuja en su fingerprint.
- **Croquis (RF-103.4)**: `deriveCroquis` añade `phase` (`outside`/`near`/`crossing`/`inside`) y
  `almacen.js` anima el monigote; la muestra es `/dashboard` (sin modificar).
- **Sin cuota**: sin poller Tuya; solo push + refresco bajo demanda (RF-101 intacto).
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 53, marcadores F80) + unit `croquis-logic.test.js`.

### F79 — Visitas fantasma del almacén (RF-102)

- **Motivo**: el listado de `/almacen` mostraba visitas que nunca ocurrieron. Origen
  (2026-10-05): el runner de tests inyectaba un webhook con el **device real** de la puerta
  (BLOCK 17) y ejecutaba el ciclo simulado en la sala del almacén (BLOCK 42) sin limpiar las
  tablas del almacén; además, los re-reportes de estado del sensor (heartbeat ~15 min) y el
  resync REST del consumer se aplicaban como transiciones y creaban visitas `NO_SHOW`.
- **Motor (RF-102.1/102.2)**: `WarehouseRecordingService::onSignal` no tiene efecto con
  `provider=SIMULATED` ni con `meta.source='resync'`. El consumer marca el resync (`_source`),
  el ingress lo propaga a `meta.source` y `IotSessionService` lo entrega al motor.
- **Runner (RF-102.4)**: BLOCK 17 usa un device sintético; BLOCK 42 hace snapshot/restore de
  `warehouse_visits`/`camera_recordings`/`warehouse_state` y purga clips; S12 falla si quedan
  visitas nuevas.
- **Panel (RF-102.3)**: `/almacen-api/visits` oculta por defecto `NO_SHOW` DOOR-only;
  `include_no_show=1` los muestra. También se ocultan por defecto las visitas creadas solo por
  `PRESENCE` (F80/RF-103 las mantiene para el croquis en vivo, no para el listado).
- **Datos (RF-102.5)**: purgadas las visitas fantasma 78/79/81 y sus clips.
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 42/44, marcadores F79) + regresión completa.

### F78 — Eliminación total del poller de presencia (RF-101)

- **Motivo**: quedaba vivo un supervisor legacy de F44 (`presence-poller-manager.sh` +
  `tuya-presence-poller.js`) que podía arrancar pollers de nube si un sensor `PRESENCE` no
  llevaba el flag `presence_source=push/disabled`. Violaba la regla de NO gastar cuota Tuya.
- **Eliminado por completo**: `tuya-presence-poller.js`, `presence-poller-manager.sh`,
  `wrapper-poller.sh`, diagnósticos continuos `tuya-presence-listen.js` y
  `tuya-presence-sensor-read.php`, sus tests JS, y el unit `cerraduras-presence-poller`.
- **Contrato**: `system-status` pasa de 6 a **5** workers; `HealthController` ya no comprueba
  `presence-poller`. La presencia es **solo** push (Pulsar) + sondas bajo demanda.
- **Guardia**: `start-all.sh` [4/8] mata cualquier `tuya-presence-poller.js` y deshabilita el
  unit legacy; BLOCK 35 del runner falla si reaparecen scripts/procesos/unit.
- **Verificación**: `bash bin/run-tests.sh` (BLOCK 35, marcadores F78) + regresión completa.

### F77 — Correcciones del panel `/almacen` (RF-93..RF-100)

- **B1 clips (RF-93)**: `WarehouseRecordingController`/`retentionInfo` resolvían la raíz con
  `dirname(__DIR__,2)` = `api/src` → `realpath` fallaba y **todos** los clips daban 404. Ahora `api/`
  (`WarehouseClipPathTest.php`).
- **B2 replay (RF-95)**: `crossOutMs` se anclaba al fin del clip INTERIOR; con el tope de 60 s el
  monigote quedaba "Saliendo" durante el resto. Ahora se ancla a `exited_at` (clip EXIT explícito manda).
- **B3 directo (RF-96)**: el fingerprint SSE excluye `*_age_seconds` y `renderCameras` no recrea el
  `<img>` MJPEG si no cambia nada (antes se reiniciaba ~1/s).
- **B4 poll oculto (RF-97)**: el watchdog de silencio reconectaba cada 15 min (socket sano en reposo) y
  el resync REST gastaba ~192 llamadas/día a Tuya sin pasar por el presupuesto. Ahora la liveness
  incluye el PONG y el resync respeta/contabiliza `api/run/tuya-quota.json`.
- **B5 puerta atascada (RF-94)**: frescura real desde el último evento **aplicado**; `door_stale`
  (default `DOOR_STALE_SECONDS=300`); un `OPEN` mudo ya **no** veta la presencia (recupera F71) y el
  croquis pinta `PUERTA SIN DATOS`.
- **B6 purga (RF-98)**: el recorder aborta ffmpeg cuyo registro ya no existe (se recuperaron ~3,9 GB
  retenidos por 2 ffmpeg huérfanos de 3 días).
- **B7 luz (RF-99)**: sin push del SWITCH, `switch_state_inferred` (último comando) como estimación.
- **B8/B9 (RF-100)**: `retention.disk_used_pct` deja de ser `null`; el refresco de visitas no cierra el
  detalle abierto.
- **Verificación**: `bash bin/run-tests.sh` → **444 passed, 0 failed, 5 skipped**. Stopgap previo
  `CONSUMER_SILENCE_MS` retirado tras desplegar F77.4; verificado en vivo que no hay reconexión ni
  resync en 16 min de reposo.

### F76 — Presencia del almacén anclada al ciclo de puerta (RF-91 / RF-92)

- **Motivo**: el 24G reporta `presence` falso con la sala vacía; F71/F75 lo creían siempre y la
  propia presencia creaba visitas (`entry_trigger=PRESENCE`) que se auto-justificaban. Con la puerta
  abierta el sensor ve el pasillo por el hueco.
- **Contexto de puerta (RF-91)**: en `ALMACEN_BEBIDAS`, `presence` solo es creíble si `door_state ≠
  OPEN` y hay ventana de entrada (OPEN/CLOSE recientes) o una visita ENTRADA `DOOR`/`QR` sin
  apertura posterior.
- **Ancla sin auto-justificación (RF-92)**: `WarehouseRecordingService::activeEnteredVisitAt()` solo
  cuenta visitas `DOOR`/`QR`; las de `PRESENCE` no anclan.
- **Sin API nueva**: `GET /almacen-api/state` no cambia de forma; no hay sondeo periódico.
- **Tests**: `SensorEventDecisionTest.php`, `IotSessionServiceTest.php` y **BLOCK 52** (marcadores
  F76).

### F75 — Refresco de sensores del almacén bajo demanda (RF-88 / RF-89 / RF-90)

- **Motivo**: la puerta salía "cerrada/sin datos" estando abierta porque la batería E2E borra
  `iot_sessions`/`presence_events` de PROTO2 (sala del almacén) y el MC400D es edge-triggered (no
  reemite si la puerta sigue abierta). La presencia con `move` del 24G pintaba monigote sin nadie.
- **Presencia estricta (RF-89)**: en `ALMACEN_BEBIDAS`, `PRESENT` solo es creíble con
  `tuya_raw_val="presence"`; `move` → `no_context`. `ABSENT` siempre se aplica.
- **Refresco bajo demanda (RF-88)**: `POST /almacen-api/sensors/refresh` hace **una** lectura REST
  del sensor de puerta y la aplica; cooldown `ALMACEN_SENSOR_REFRESH_COOLDOWN_SECONDS` (1800 s)
  por `devices.meta_json.status_probed_at`. El panel lee **una vez** al abrirse y tiene botón
  **"Actualizar estado"**. Sin temporizadores.
- **Regresión (RF-90)**: `run-tests.sh` (E2E PROTO2) hace **snapshot/restore** de `iot_sessions` y
  no borra `presence_events` de salas `ALMACEN_BEBIDAS`.
- **Tests**: `SensorEventDecisionTest.php`, `IotSessionServiceTest.php` y **BLOCK 52** del runner.

### F73 — Tope de duración de grabación en pruebas y purga del almacén (RF-85 / RF-86)

- **Motivo**: en pruebas (`cerraduras.duckdns.org`) los clips de `/almacen` duraban toda la
  estancia (el motor solo para al cambiar de estado); una presencia ruidosa los alargaba y llenaba
  el disco (observado 912 MB en 22 clips). Hasta producción se limita cada clip a **1 minuto**.
- **Tope (RF-85)**: variable `WAREHOUSE_MAX_RECORDING_SECONDS` (por defecto `0` = sin límite).
  `WarehouseRecordingService::enforceRecordingCap()` marca `stop_requested=1` en las filas
  `RECORDING` con `started_at` anterior al tope; el recorder las finaliza como `SAVED` en el mismo
  tick (renombrado + póster + `duration_s`). Un clip por episodio.
- **Purga (RF-86)**: `php api/bin/warehouse-purge.php --room=12` (o `--all`) borra
  `camera_recordings`, `warehouse_visits` y `warehouse_state` de la sala, y los ficheros de
  `data/cameras/<room>/`. Parar el recorder antes para no dejar ffmpeg huérfanos.
- **Pruebas**: `tests/Unit/WarehouseRecordingCapTest.php` (BLOCK 1) + **BLOCK 51** del runner.
- **Pasar a producción**: `WAREHOUSE_MAX_RECORDING_SECONDS=0` en `api/.env` y reiniciar el
  recorder.
### F74 — Sin polling periódico que consuma cuota Tuya (RF-87)

- **Motivo**: la API REST de Tuya se factura por llamada. El resync periódico de puerta de F72
  gastaba créditos de forma continua. Se **elimina** y se deja el estado de sensores **solo por
  push** (Message Service, sin cuota). RF-84 queda **derogado**.
- **Consumer**: `tuya-pulsar-consumer/index.js` vuelve a su forma pre-F72 (sin `DOOR_RESYNC_MS`,
  sin `loadDoorResyncDevices`, sin `resyncDoorPeriodic`, sin helpers de cuota ni `setInterval` de
  sondeo). Se mantiene **solo** el resync puntual al (re)conectar el WS (event-driven, no periódico).
- **Croquis**: sin cambios (F72 mantiene el estado persistente de puerta).
- **Tests**: `tuya-pulsar-consumer.test.js` verifica la **ausencia** de helpers periódicos;
  **BLOCK 50** comprueba que no hay resync periódico en el consumer ni en `.env.example`.

### F72 — Estado persistente de la puerta (RF-83)  *(resync periódico derogado por F74)*

- **Motivo**: el MC400D es **edge-triggered** (solo emite al cambiar). Degradar el chip a
  `PUERTA SIN DATOS` por antigüedad (`DOOR_STALE_SECONDS`) era incorrecto: `OPEN` sigue abierta
  hasta que llega `CLOSED`. RF-82.2 queda **derogado**.
- **Croquis**: el chip de puerta usa **solo** el último estado (`OPEN`→ABIERTA, `CLOSED`→CERRADA,
  sin estado→SIN DATOS). `door_age_seconds`/`presence_age_seconds` se conservan como diagnóstico.
- **Resync periódico**: **eliminado** en F74 (RF-87) por consumo de cuota Tuya.
- **Tests**: `croquis-logic.test.js` y **BLOCK 50** del runner.

### F71 — Presencia real del almacén y frescura de señal (RF-81 / RF-82)

- **Presencia**: en `ALMACEN_BEBIDAS` los `PRESENT` del sensor 24G son **siempre creíbles**
  (`IotSessionService::presenceContext()` cortocircuita por tipo de sala); antes F48 los descartaba
  como `no_context` (sin `stays`) y `presence_state` quedaba en `ABSENT`, así que el monigote del
  croquis nunca aparecía dentro. Ahora se propaga a `WarehouseRecordingDecision` (`EV_PRESENT`) y
  una visita iniciada por presencia queda `ENTERED` (`A_CONFIRM_ENTRY`). Las salas de almacén **no**
  generan anomalías de huésped (A2).
- **Frescura**: `live` expone **aditivamente** `door_age_seconds`/`presence_age_seconds` (desde
  `presence_events.received_at`) como **diagnóstico**; el estado de puerta mostrado es el último
  conocido (ver F72, que deroga el "sin datos" por antigüedad).
- **Puerta física**: si el sensor MC400D reporta `CLOSED` en Tuya, el croquis lo refleja; una
  puerta abierta sin evento `OPEN` es incidencia de montaje/sensor (fuera del software).
- **Tests**: `croquis-logic.test.js`, `IotSessionServiceTest.php`, `WarehouseRecordingDecisionTest.php`
  y **BLOCK 49** del runner.

### F70 — Directo de cámaras por MJPEG (RF-80)

- **Motivo**: el `<iframe>` de go2rtc (`:1984/stream.html`) se veía **negro** porque el puerto
  1984 no está abierto en `ufw` (y WebRTC/MSE no es fiable). Se replica el patrón del proyecto
  **reconocimiento facial** (`live/mjpeg-stream.js`): un `<img>` que consume MJPEG.
- **Servidor**: `api/bin/cameras-live.js` (Node) transforma el RTSP de cada cámara en
  `multipart/x-mixed-replace` con **un solo `ffmpeg` por cámara** compartido (fan-out) y parada
  en reposo. Escucha en **loopback `127.0.0.1:8086`**; no loguea URLs RTSP.
- **Publicación**: **Apache** en el vhost `cerraduras.josue.ink` con
  `ProxyPass /almacen-live → 127.0.0.1:8086/live` (puerto 443 ya abierto; **sin abrir puertos**).
- **API**: `GET /almacen-api/state` y `/almacen-api/cameras` añaden **aditivo** `mjpeg_url`
  (`CAMERAS_LIVE_BASE_URL?id=<device_id>`).
- **Panel**: `renderCameras()` usa `<img class="mjpeg">` con placeholder **"sin señal"**; si no hay
  `mjpeg_url`, mantiene el iframe de go2rtc como fallback. Sustituir el nodo aborta el MJPEG.
- **Arranque**: `docs/systemd/cerraduras-cameras-live.service` (`Restart=always`) +
  `start-all.sh` `[5c/8]` / `stop-all.sh`.
- **Tests**: `tests/Unit/cameras-live.test.js` (Node) + **BLOCK 48** del runner.
- **Nota**: la cámara INTERIOR estaba inaccesible (`172.16.51.52:554`); su tile mostrará
  "sin señal" hasta que la cámara vuelva (no es fallo del software).

### F69 — Vista en directo y encendido de cámaras (RF-79)

- **Qué**: botón superior **"Ver en directo"** en `/almacen`. Cierra la reproducción (F68) y
  muestra el **estado actual** (croquis con presencia, puerta y posición del monigote según los
  sensores) más las cámaras en directo.
- **Encendido**: si alguna cámara está apagada (`meta_json.enabled=false`), la enciende
  (`PATCH /almacen-api/cameras/{id}` `{enabled:true}`) y **sincroniza go2rtc**
  (`POST /almacen-api/cameras/sync`). **No** cambia `record_enabled`. Sin rutas nuevas.
- **UI**: cabecera `#btn-live` (punto verde = directo, ámbar = apagadas); aviso en "Directo" con
  acción de encender. El botón "Volver en vivo" de la banda de reproducción llama a `goLive()`.
- **Tests**: BLOCK 47 del runner (estáticos + apagar/encender cámara y verificar `state`/`live_url`
  restaurando el estado).

### F68 — Reproducción de visitas en `/almacen` (RF-78)

- **Qué**: cada visita ofrece **"▶ Reproducir"**. El modo reproducción usa la sección
  **"Directo"** sin secciones nuevas: el croquis anima al monigote (acercamiento, **escaneo QR**,
  cruce, dentro, salida) y las cámaras reproducen los clips **sincronizados**. Entre croquis y
  cámaras va una **banda de tiempo** con reloj real, inicio/salida, contador de tiempo dentro y
  barra con marcadores.
- **Reloj maestro**: clip **EXTERIOR** (cubre la visita); si falta, el más largo; sin vídeo, reloj
  interno. Controles play/pausa, búsqueda y velocidades **1×/2×/4×/8×**; botón **"Volver en vivo"**.
- **Datos**: `GET /almacen-api/visits/{id}` añade **aditivo** `requested_at` a cada `recording`
  (origen de sincronización). **Sin rutas nuevas ni cuota Tuya.**
- **Lógica pura**: `api/public/assets/visit-playback.js` (`buildVisitTimeline`, `frameAt`); UI en
  `almacen.html` (banda `#play-band`, lector QR `#croquis-qr`) y `assets/almacen.js`
  (`playVisit`, `applyCroquisView`, `renderCamerasReplay`).
- **Tests**: `tests/Unit/visit-playback.test.js` (Node) + **BLOCK 46** del runner.
- **Fix F63 (necesario para el vídeo)**: `trigger` es **palabra reservada en MariaDB**; se
  entrecomilla en el `INSERT` de `WarehouseRecordingService` y en la `SELECT` de
  `WarehouseVisitController`. Sin esto `camera_recordings` nunca se poblaba (no había clips).

### F67 — Croquis en vivo del almacén (RF-77)

- **Qué**: croquis compacto en `/almacen` integrado en la sección **"Directo"** (sin secciones
  nuevas), junto a las cámaras. Muestra **puerta abierta/cerrada, persona dentro/fuera, luz
  (switch), cámaras** y **última entrada/salida**, con etiquetas de texto.
- **Datos**: `GET /almacen-api/state` expone el bloque **aditivo** `live`
  (`door_state`, `presence_state`, `switch_state`, `last_open_at`, `last_close_at`,
  `last_absent_since`) leído de `iot_sessions` + `devices.meta_json.switch_state`. El SSE incluye
  `live` en su fingerprint. **Sin nuevas rutas ni cuota Tuya.**
- **Puerta**: regla **F56** (`Choreography.resolveDoorOpen`) con pulso anti-colapso de 1,2 s desde
  `last_open_at`; el comando del relé no la abre.
- **Lógica pura**: `api/public/assets/croquis-logic.js` (`deriveCroquis`), UI en
  `api/public/almacen.html` + `assets/almacen.js` (`renderCroquis`).
- **Tests**: `tests/Unit/croquis-logic.test.js` (Node) + **BLOCK 45** del runner.

### F60–F66 — Almacén de bebidas (RF-67..RF-76)

- **Tipo** `ALMACEN_BEBIDAS` + ventanas X=40 s / M=5 s (migración `0117`). **Dispositivo
  `CAMERA`** con subtipo `EXTERIOR|INTERIOR` (`0116`); RTSP en `devices.meta_json.rtsp_url`.
- **Permisos**: rol→tipo (existente) + excepción por empleado (`worker_room_overrides`,
  `0118`); la excepción manda sobre el rol (`WarehouseAccessPolicy`).
- **Visitas + grabación** (`0119`): `warehouse_visits`, `camera_recordings`,
  `warehouse_state`; motor puro `WarehouseRecordingDecision` (QR/puerta/presencia, X
  sin-presencia → descarta INT y conserva EXT solo con QR, salida con margen M; sin QR
  se descartan ambas).
- **Vídeo**: `bin/warehouse-recorder.php` (systemd `cerraduras-warehouse-recorder`)
  gestiona ffmpeg; `bin/warehouse-retention.php` purga según
  `system_settings.warehouse.retention_days` (**1** en pruebas; `0` = sin borrado).
- **Directo**: go2rtc (`bash api/bin/install-go2rtc.sh`); `GO2RTC_BASE_URL` en `.env`
  (p. ej. `http://92.113.151.136:1984`). Streams `almacen_<room>_<position>`.
- **Panel**: `GET /almacen` (público LAN) + `/almacen-api/{state,event-stream,visits,
  recordings,cameras,access,door/open}`.
- **Tests**: `tests/Unit/{DeviceCameraSubtypeTest,WarehouseAccessPolicyTest,
  WarehouseRecordingDecisionTest}.php` (BLOQUE 1) + **BLOCK 44** del runner.
- **Arranque**: `install -m0644 docs/systemd/cerraduras-warehouse-recorder.service
  /etc/systemd/system/ && systemctl daemon-reload && systemctl enable --now
  cerraduras-warehouse-recorder` (y `bash api/bin/install-go2rtc.sh`). `start-all.sh` /
  `stop-all.sh` ya los gestionan.
- **Montaje de pruebas (PROTO2)**: `php api/bin/seed-warehouse-test.php --rf-prod` convierte
  PROTO2 en tipo `ALMACEN_BEBIDAS` y añade 2 cámaras `CAMERA` al pack `proto2`
  (exterior `Puerta`, interior `tests`), resolviendo sus RTSP desde la BD del proyecto de
  reconocimiento facial (prod por SSH). Se crean **desactivadas** para no grabar durante la
  E2E; actívalas en `/almacen` antes de probar.

### F59 — Un QR nuevo limpia el ciclo anterior (RF-66)

- **Bug**: tras una prueba completa, al generar un QR nuevo desde el panel el monigote saltaba
  dentro (`ANTI_REENTRADA`). La salida deja `rooms.cooldown_until` (+20 s) y marcas IoT del ciclo
  anterior; la ruta `qr-test/create` (y la emisión real) **no las limpiaba**. La UI además solo
  mostraba "➕ Crear QR" tras la salida (`qr_status` solo considera estancias activas).
- **Fix**: `RoomCycleResetter` compartido (cooldown NULL + `iot_sessions` UNKNOWN/null),
  usado por `QrTestController` (create/doCreate/reset/roomsReset) y por `QrIssueService::issue`
  (emisión real). El botón "➕ Crear QR" del panel pasa por `/qr-test/reset` (reset+create).
- **Sin tocar**: semántica de `ANTI_REENTRADA`, F56/F57/F58, regla de salida, luz, anomalías ni
  formas/códigos de los endpoints.
- **Tests**: `BLOCK 19` (cooldown+IoT sucios → create limpio), emisión real en el runner,
  `QrIssueServiceTest` (espía del resetter) y regresión completa.

### F58 — Orden por milisegundos de los eventos de sensor (RF-65)

- **Bug**: con el huésped dentro, el cierre de puerta aparecía a veces 4–5 s tarde en el croquis.
  Tuya entrega el sello del DP en ms, pero `tsToIso()` lo truncaba a segundos y `decide()`
  comparaba a segundos: OPEN+CLOSED del mismo segundo se ordenaban por llegada/lock y el OPEN
  podía aplicarse después del CLOSED, dejando `door_state=OPEN` hasta el siguiente evento.
  Evidencia: 18 respuestas históricas con OPEN aplicado tras CLOSED del mismo segundo.
- **Fix**: `TuyaSensorIngress::tsToIso()` conserva ms; `SensorEventDecision::toEpoch()` compara
  en ms (`fingerprint` sigue a segundo para idempotencia); parsers MySQL aceptan fracción.
  Columnas ya `DATETIME(3)` → **sin migración**. Sin cambios de forma de contrato ni panel.
- **Tests**: `SensorEventDecisionTest.php` (mismo segundo invertido → `stale`),
  `TuyaSensorIngressTest.php` (ms), `BLOCK 33` (llegada invertida vía `/sim`) y regresión.
- **Pendiente de campo**: si algún cierre tardase, protocolo en `design.md` §22.5
  (`applied`/`discard_reason`/`meta.tuya_t`).

### F57 — Verificación de salida visible y coherente (RF-64)

- **Bug**: con el huésped dentro, al cerrar la puerta el panel tardaba 4–5 s en reaccionar,
  quedaba con `?` **sin timer** y saltaba de dentro a verificando/fuera. El timer de salida
  exigía `exit_deadline` (solo existe con `ABSENT`) y la ventana interna era de 6 s, menor que
  la cadencia del radar (4–8 s por evento; 13–40 s para `ABSENT`).
- **Fix (solo panel)**: ventana única `exitVerifyUntil = last_close_at + 20 s`
  (`DEFAULT_EXIT_VERIFY_SECONDS`, nunca menor que `exit_guard + 3`); al cerrar tras ciclo
  acreditado → siempre `VERIFICANDO` con `?` y timer visible en cualquier estado de presencia.
  Un `PRESENT` nuevo espera la ventana completa; `exit_deadline` (ausencia + guarda) manda y
  puede cortar antes; la salida a "fuera" la confirma el backend (`EXITED`), nunca el cliente.
- **Sin tocar**: entrada (`VERIFICANDO_ENTRADA`), puerta/pestillo (RF-63), luz, anomalías,
  regla de salida, contratos ni cuota.
- **Pendiente diagnóstico**: retardo percibido de la puerta del croquis — protocolo `?debug=1`
  en `design.md` §21.4 (separa panel vs Tuya; sin parche a ciegas).
- **Tests**: casos F57 en `tests/Unit/choreography.test.js` (BLOCK 33) + P35 de la batería manual.

### F56 — La puerta del croquis sigue al sensor físico (RF-63)

- **Bug**: al escanear el QR, el panel abría la puerta con el comando `access_events OPEN OK`
  (F48-05/RF-57.5, 12 s de ventana), 5–7 s antes de la apertura física real.
- **Fix (solo panel)**: `renderSensorSvg()` deja de usar `recent_events` para la puerta; la regla
  pura `Choreography.resolveDoorOpen(door, pulseUntil, now)` (`assets/choreography.js`) abre la
  puerta **solo** con `PROXIMITY OPEN` aplicado o el pulso anti-colapso de 1,2 s (también del
  sensor real). Se conserva el pestillo verde en `QR_OK` y el toast de acceso.
- **Sin tocar**: backend, `/live`/SSE, coreografía del monigote, regla de salida, anomalías ni
  luz (sigue encendiéndose con la apertura física, F28). Sin cuota Tuya.
- **Tests**: casos F56 en `tests/Unit/choreography.test.js` (BLOCK 33) + P20 de la batería manual.

### F49–F52 — Cierres de fase recientes (A2–A6)

- **F49 (RF-47.2.4/47.2.5)**: `exit_guard_seconds` (default 3 s) resuelto de forma pura en
  `ExitRuleEvaluator` y desacoplado de `entry_window_seconds` (90 s). Migración `0113`.
- **F50 (RF-58)**: el consumer Pulsar rastrea `SWITCH` por push (sin cuota) y persiste
  `meta_json.switch_state`; `/live` expone `switch_state.{state,state_at}`; watchdog 15 min con
  `last_pong_at`; un push sin sala responde 202 `discard_reason='room_not_found'` (no 500).
- **F51 (RF-59)**: dos ventanas de QR — llegada global (`QR_ARRIVAL_WINDOW_MINUTES`) y uso
  (duración de la estancia, multi-uso). Migración `0114`; lógica pura `QrWindows`;
  `qr_status` expone `first_used_at`, `valid_until`, `arrival_deadline`, `in_use`.
- **F52 (RF-60)**: los mensajes veneno (4xx de WS-VB6) pasan a `DEAD`; `health/deep` expone
  `outbox_dead` (informativo, no degrada) separado de `outbox_failed`; `admin/outbox` incluye
  `summary.dead` y el retry reencola cualquier estado incluido `DEAD`.
- **Tests**: BLOCK 38–41 del runner + units `ExitRuleEvaluatorTest`, `tuya-pulsar-consumer.test.js`,
  `TuyaSwitchIngressTest`, `QrArrivalWindowTest`, `QrValidateServiceTest`, `OutboxDeadLetterTest`.

### F48 — Credibilidad de presencia por contexto (RF-57)

- **Problema**: el sensor 24G V3 marcaba `PRESENT` a 2–3 m y desde el pasillo aunque
  `far_detection=150` estaba aplicado. El valor crudo `move` (movimiento) no respeta
  `far_detection` y disparaba `PRESENT`.
- **Decisión**: `SensorEventDecision::presenceCredible()` — `move` solo cuenta como
  `PRESENT` dentro de la ventana de entrada; cualquier `PRESENT` exige estancia activa
  o ventana (contención en FREE); `none` → ABSENT siempre. `IotSessionService` calcula
  el contexto y descarta con `discard_reason='no_context'`.
- **Sin cuota**: todo sobre el push; no hay llamadas a Tuya.
- **Tests**: `tests/Unit/SensorEventDecisionTest.php` (BLOCK 1, autodescubierto).

### F47 — Latencia medible, robustez de recepción y arranque consistente (RF-53/54/55/56)

- **Sonda sin cuota**: `api/bin/presence-latency-probe.js` cruza SSE local + `presence_events`
  y marcas físicas para separar `físico→dispositivo`, `dispositivo→BD` y `BD→SSE`. **No** llama
  a la API de Tuya (cero cuota). El sensor de puerta es el grupo de control.
- **Atribución**: si la puerta reporta en ~1 s y la presencia en 15–20 s, el retardo es del
  sensor de presencia; si `received_at - tuya_t` fuese grande, sería Tuya; si la fila llega a
  tiempo y el panel no, sería el panel.
- **Consumer Pulsar robusto**: reconexión base 1 s (antes 5 s), resync por hueco real
  (`REAL_GAP_MS`) sin el bloqueo ciego de 20 s, watchdog de silencio (`SILENCE_MS`) con devices
  rastreados, log de latencia `recv - tuya_t` y estado en `api/run/pulsar-consumer-status.json`.
  Todo por Message Service (sin cuota IoT Core).
- **Arranque consistente (RF-55)**: `start-all.sh` usa `API_WORKERS=16` en el fallback (antes 8),
  alineado con `cerraduras-api.service`, y verifica el pool tras el arranque. Evita reintroducir
  la degradación SSE de F46.
- **Puerta (RF-56)**: instrumentado `[QR] Encolado→POST` y prioridad del QR en el `loop()` del
  firmware (no se inician health/heartbeat/announce con un QR pendiente). **No** se habilita
  reuso de TLS (historial de cuelgues).
- **Tests**: BLOCK 36 del runner + `tests/Unit/latency-probe.test.js` y ampliación de
  `tests/Unit/tuya-pulsar-consumer.test.js` (invocados con `node`, sin cuota).

### F44 — Tiempo real de sensores y presencia bajo demanda (RF-50/51/52)
> **F78/RF-101 (posterior)**: el poller de presencia descrito en esta sección fue **eliminado
> por completo**. La presencia es solo push (Pulsar) + sondas bajo demanda. Ver F78 arriba.

- **Consumer Pulsar, dueño único**: vive bajo `cerraduras-pulsar-consumer.service`. `start-all.sh`
  solo lo reinicia con `systemctl`; `stop-all.sh` lo detiene con `systemctl stop` (no lo mata por
  patrón para no chocar con `Restart=always`). Elimina la doble conexión Reader y el doble webhook.
- **Devices dinámicos (RF-50.1)**: el consumer resuelve `external_id` desde la BD
  (`kind IN ('PROXIMITY','PRESENCE')`) y reconcilia cada 60 s. Sin `SENSOR_DEVICE_IDS`.
- **Resync puntual (RF-50.3)**: al (re)conectar el WS, `GET /devices/{id}/status` por sensor
  rastreado (rate-limit 20 s) para recuperar transiciones perdidas en el hueco del Reader/latest.
- **Poller bajo demanda (RF-51)**: muestreo inmediato al abrir puerta; 2 s dentro de ventana;
  ventana de entrada `entry_window_seconds` (default 90) y post-cierre `exit_check_seconds`
  (`gap_seconds + 10`); paradas por “huésped dentro” y “sala vacía”; migración `0109`.
- **Presencia (RF-52)**: `presence_state ∈ {presence, move}` → PRESENT; se elimina la regla
  `far_detection ≤ 1 → ABSENT` (el radio es config, no señal). `far_detection` solo en calibración.
- **Panel (RF-50.4)**: ante el cierre del SSE (`max_lifetime` 30 min) el dashboard reconecta con
  backoff; nunca queda en polling permanente.
- **Calibración PROTO2 (RF-52.3)**: el 24G V3 rechaza 75 cm (piso de firmware); el mínimo efectivo
  es 150 cm (1.5 m) con sensibilidad 10. El 24G no admitiría un radio real de 1 m.
- **Tests**: BLOCK 35 del runner + `tests/Unit/tuya-pulsar-consumer.test.js` y casos F44 en
  `tests/Unit/presence-poller-gate.test.js` (invocados con `node`), y `tests/Unit/TuyaPresenceMoveTest.php`.

### F44+ — Salida fiable y prueba de paseo (RF-51.1.6 / RF-52.4)
> **F78/RF-101 (posterior)**: el poller de presencia descrito aquí fue **eliminado**. Ver F78.

- **Bug corregido (RF-51.1.6)**: al cerrarse la puerta tras un ciclo de salida acreditado
  (apertura posterior a `entry_confirmed_at` + cierre posterior) el gate del poller **ya no para**
  aunque `presence_state` siga en `PRESENT`; sigue muestreando hasta `exit_check_seconds`. Antes
  paraba justo al cerrar y perdía el `none` real (~3 s tras salir, validado en PROTO2), dejando
  `last_absent_since=NULL`, la regla de salida sin disparar y el monigote dentro.
  Implementado en `pendingExitVerification()` (`api/bin/tuya-presence-poller.js`).
- **Prueba de paseo (RF-52.4)**: modo guiado en el modal `#cal-modal` (fase límite → alejamiento →
  recomendación) para elegir el radio empíricamente. Lógica pura en
  `api/public/assets/cal-walktest.js` (`suggestFarAction`), UI en `api/public/dashboard.html`.
  Aplica en vivo (`persist:false`) y solo persiste al guardar; respeta el cooldown de cuota.
- **Distancia no fiable (RF-52.4.3)**: el 24G V3 declara `target_dis_closest` pero reporta siempre
  0 (95/95 lecturas); no se usa para decidir presencia ni para umbrales métricos.
- **Tests**: casos RF-51.1.6 en `tests/Unit/presence-poller-gate.test.js` (BLOCK 33) y
  `tests/Unit/cal-walktest.test.js` (BLOCK 35.0b).

### F46 — Supervisión systemd de workers y latencia SSE
> **F78/RF-101 (posterior)**: la supervisión systemd del poller de presencia descrita aquí
> quedó **derogada**; no existe ningún poller ni su unit. El resto (SSE, pool, workers) sigue.

- **Causa raíz (SSE)**: el servidor PHP built-in **no detecta la desconexión del cliente**
  (`connection_aborted()` no se activa); cada SSE muerto retenía un worker hasta `max_lifetime`.
  Con 8 workers, varios SSE zombie agotaban el pool → el SSE nuevo no se servía y el panel caía a
  polling lento (la puerta aparecía con >10 s de retraso). Fix: `max_lifetime` 1800→60 s,
  `retry: 3000`, reconexión inmediata (500 ms) en el cliente, fallback 1 s siempre, y
  **16 workers** (`PHP_CLI_SERVER_WORKERS=16`). Instrumentación: `server_ts` en cada `state` y
  `api/logs/event-stream.log` (open/close con `state_events`/`ping_events`/`reason`); badge
  `?debug=1` en el panel.
- **Causa raíz (presencia)**: el `presence-poller-manager` corría como wrapper `setsid` sin
  supervisión; si moría, la presencia dejaba de muestrearse en silencio (el panel "no detectaba").
  Fix: los workers de fondo pasan a **systemd** (`cerraduras-worker@<nombre>.service` con
  `Restart=always`, `KillMode=control-group`) y el poller a `cerraduras-presence-poller.service`.
  `start-all.sh`/`stop-all.sh` los gestionan con `systemctl` (no por patrón). `system-status`
  detecta por unit (`systemctl is-active` + MainPID).
- **Manager endurecido**: `discover_sensors` distingue error de BD de lista vacía → no mata
  pollers ante un fallo transitorio.
- **Runner**: `api/bin/worker-loop.sh` (mapa worker→comando+tick) usado por el template systemd.
- **Tests**: `run-tests.sh` (regresión) y `system-status` con los 6 workers `healthy=true`.
- **Guardia de cuota Tuya (F46+)**: una puerta `OPEN` atascada (sin `CLOSED`) hacía que el poller
  re-capturara en bucle (watchdog 120 s + cooldown 30 s) → ~1.400 llamadas/hora y cuota agotada
  (2026-09-17 03:53). Fixes: (a) cooldown **escalado** por watchdog consecutivo (30 s→1→2→5→10 min)
  y **stop** si la puerta lleva > `STUCK_DOOR_MS` (5 min) sin cambiar (hasta evento nuevo);
  (b) intervalo intra-ventana 2 s→4 s; (c) **presupuesto compartido** `api/run/tuya-quota.json`
  (por hora/día, env `TUYA_HOURLY_BUDGET`/`TUYA_DAILY_BUDGET`) respetado por el poller y por
  `tuyaPresenceApi`; (d) `/live` expone `tuya_quota` y `door_open_too_long`, y el panel muestra un
  banner. Tests: casos anti-drain en `tests/Unit/presence-poller-gate.test.js` (BLOCK 33).
- **Presencia por push de Tuya (F46+)**: la presencia del 24G llega en **tiempo real por el
  consumer Pulsar** (no por poller). Requiere que la **regla de mensajes** de Tuya incluya su
  device id (`Messaging rules → Device id in <puerta>,<presencia>`). Marcado
  `devices.meta_json.presence_source='push'` (migración `0111`) el manager **no lanza poller de
  nube** para ese sensor → sin cuota IoT Core. **Procedimiento completo para añadir sensores de
  otras habitaciones en `design.md §13.9`.**
- **ZY-M100 desactivado (F46+, migración `0112`)**: el sensor del banco de pruebas
  (`bf98d27d…`) está `presence_source='disabled'` → **no** se lanza poller, **no** lo rastrea el
  consumer, **no** se sondea y la calibración responde “sin sensor”. Cero cuota y cero procesos.
  Se conserva el código; para reactivarlo, `presence_source=NULL` + reiniciar el manager.

### F42 — Ventana de verificación de entrada (RF-46.4)

Tras QR + apertura + cierre sin presencia aún, el monigote **permanece en el umbral** (no vuelve
fuera) con la puerta cerrada, `?` y conteo `gap_seconds`. Si el radar confirma presencia dentro de
la ventana (aunque sea tras el cierre), el monigote avanza al interior; si la ventana se agota, se
asume que no entró nadie y se exige una nueva apertura. Una entrada sin consolidar **no** muestra
el conteo de salida (`exit_deadline` exige `entry_confirmed_at`).

- **Tests**: BLOCK 34 del runner + casos T-w1…T-w7 en `tests/Unit/choreography.test.js` y
  sección F42 en `tests/Unit/IotSessionServiceTest.php` (autodescubierto en BLOCK 1).

### F39 — Estado verídico de dispositivos (panel "Dispositivos")

El punto de cada dispositivo en el panel debe reflejar su estado REAL, no uno reactivo:
- **ESP32/local (RPI, SCANNER, LOCK)** → se verifica por heartbeat del propio chip
  (device-heartbeat). El comando `check` (command-queue) NO se lanza en bucle: se usa
  solo al cargar el panel o pulsar "Comprobar dispositivos" (evita hacer saltar el
  relé de la cerradura o iluminar el lector QR continuamente).
- **Tuya cloud (PRESENCE, PROXIMITY, SWITCH)** → consumen cuota de la API Tuya.
  Solo se verifican con una sonda real (`GET /devices/{id}` → `result.online`) **al cargar
  el panel y al pulsar "Comprobar dispositivos"** (`POST /dashboard-api/ping-all-devices`
  con `verify_tuya:true`). **NUNCA** en el poll periódico.

Resultado: un dispositivo Tuya físicamente apagado ya no aparece "conectado". Mientras no
haya sonda fresca su estado es **`unknown` ("sin verificar", ámbar)**, no verde.

Modelo de datos (migración `0103`): `devices.online_state` + `devices.online_probed_at`
(última sonda Tuya real). `last_seen_at` sigue siendo solo actividad, ya no prueba conexión
para Tuya cloud.

### F41 — Robustez del pipeline de sensores y coreografía

- **Atomicidad (RF-43)**: `IotSessionService::processEvent()` es el único escritor del
  estado IoT por habitación: auditoría fuera de transacción → `SELECT … FOR UPDATE` sobre
  `iot_sessions` → decisión → `UPDATE` por columnas → commit; los efectos externos (luz,
  anomalías, regla de salida) corren post-commit y fuera del lock.
- **Orden y deduplicación (RF-44)**: migración `0108` (`event_fingerprint` UNIQUE +
  `applied`/`discard_reason`). Un evento atrasado (`stale`) o reenviado (`duplicate`) no
  revierte el estado; todo se audita en `presence_events`.
- **Gate del poller (RF-45)**: `tuya-presence-poller.js` decide la ventana de captura por
  estado de dominio y aplica watchdog (120 s) + cooldown para no consumir cuota Tuya.
- **Coreografía (RF-46/47)**: `entry_confirmed_at` en `stays` es la autoridad de "huésped
  dentro"; `exit_deadline` se emite solo con `ABSENT` + ciclo de puerta acreditado +
  `CLOSED`, y se cancela al reaparecer presencia.
- **Workers (RF-48)**: `system-status` expone 6 workers con
  `expected/instances/pids/healthy/degraded`; `start-all.sh`/`stop-all.sh` garantizan
  instancia única.
- **SSE (RF-49)**: el stream `event-stream` emite `event: ping` cada ~5 s como señal de
  vida del panel.
- **Tests**: BLOCK 33 del runner + `tests/Unit/choreography.test.js` y
  `tests/Unit/presence-poller-gate.test.js` (invocados con `node` desde el bloque, ya que
  no se autodescubren).

### F110 — Base sin calibrar y calibración solo interior (RF-251…RF-254)

- **Base por corrida**: `ZigbeeRadarCalibrationService::BASELINE` fija
  `maximum_range=6.0`, `minimum_range=0.6`, `radar_sensitivity=7`,
  `detection_delay=0.1`, `fading_time=15.5`. `startRun`/`resetRun` la aplican y
  esperan confirmación por push; si no confirma, `409 radar_baseline_failed`.
  La calibración anterior se archiva en `devices.meta_json.calibration_previous`.
- **Aplicación**: el candidato interior se aplica tanto al validar como al pulsar
  «Continuar»; nunca se comprueba el exterior con la base 6,0 m.
- **Modelo**: sesión v5 `distance_inside_only_v1`. El interior se mide con pasos
  laterales de 20–30 cm; la dispersión lateral no invalida la medida (se usa la
  mediana de todas las lecturas positivas). El alcance es `mediana interior +
  0.10 m` ajustado a 0.15 m, nunca menor que el interior.
- **Interior**: ventana de 60 s. Si no hay DP9 nuevo, se usa la distancia
  PRESENT de la primera subfase (<=60 s) como `seed_distance_hold`.
- **Exterior**: no se mide distancia; se verifica solo por presencia. La
  ausencia explícita (>=2 ABSENT, último ABSENT) se normaliza como suficiente
  (`presence_absent`). Si el radar sigue detectando fuera, se baja 0.15 m
  manteniendo el margen interior; si no queda margen,
  `inside_only_no_separation`.
- **UI**: catálogo y copia del servidor explican pasos laterales y verificación
  por presencia; el botón exterior dice «Verificar exterior». En reentrada dice
  «Ya estás fuera…» y no pide salir. La luz distingue `reachable` de `fresh`.
- **Preparación obligatoria**: antes de cada prueba física ejecutar
  `docs/ops-sensores.md` §12 (`bin/sensor-test-prepare.php`) y confirmar base,
  pausa y luz. No reutilizar calibraciones ni corridas anteriores.
- **Evidencia DP9**: `radar_distance_reports` guarda solo distancias positivas;
  retención 30 días con `bin/radar-distance-retention.php` y timer systemd.
- **Verificación**: units F110 + BLOCK 82; pendiente regresión final y prueba física.

### F114 — Salida con puerta abierta y reentrada por radar (RF-280…RF-285)

- **Motivo**: al salir dejando la puerta abierta el sistema no cerraba la visita
  y el monigote quedaba dentro; al volver con la puerta preabierta el radar no
  creaba visita nueva.
- **Causa**: la sala 14 heredaba `camera_fusion` (override `NULL`) aunque el
  provisionado F91 la crea con `presence_mode_override='mixed'`, y
  `deriveCroquis` forzaba `near` con la puerta abierta.
- **Modo**: `rooms.presence_mode_override='mixed'` en `almacenZigbee`. Puerta
  abierta → `radar_only`; puerta cerrada → `radar_door`. Sin migración: el
  modo ya existe y está validado por `RoomType::presenceModes()`.
- **Salida**: `ABSENT_CONFIRMED` con la puerta abierta aplica igual que hoy y
  cierra la visita (`EV_ABSENT` → `EXIT_PENDING` → `M` → `IDLE`). No exige
  `CLOSED`.
- **Reentrada**: `IDLE + PRESENT_CONFIRMED` con la puerta abierta crea visita
  nueva `PRESENCE`; no exige cámara ni un `OPEN` nuevo.
- **Croquis**: `ABSENT_CONFIRMED`/`stale`/`ABSENT` estable → `outside` aunque la
  puerta esté abierta; `near` solo para `CANDIDATE_PRESENT` o apertura reciente.
- **Sin tocar**: calibración del radar (`maximum_range`, sensibilidad,
  `fading_time`), Tuya, polling ni contratos existentes.
- **Rollback**: `presence_mode_override=NULL` vuelve a `camera_fusion`.
- **Verificación**: `croquis-logic.test.js` (73 checks) +
  `RadarPresenceDecisionTest.php` (48 checks) + prueba física A/B pendiente.

### F122 — Retirada completa de Tuya (RF-331…RF-337)

- **Alcance**: se elimina toda la integración Tuya (sensores, switch y cerradura):
  consumer Pulsar, webhook, gateways, helpers de cuota, rutas, scripts, UI y docs.
- **Única vía**: Zigbee2MQTT para sensores/luz; LOCAL/ESP32 para cerradura;
  SIMULATED solo tests/demo.
- **Datos**: migración `0147` marca los 5 devices Tuya como `transport='TUYA'`
  + `meta.retired_at`; no se borran filas ni se tocan packs/salas.
- **Histórico**: `provider='TUYA'` se conserva en `presence_events`/`access_events`.
- **Contratos**: se eliminan `/api/v1/tuya/webhook`, `/dashboard-api/tuya-quota`,
  `/dashboard-api/battery-refresh` y `/dashboard-api/simula/*`.
- **Verificación**: `TuyaRetirementTest`, `DeviceLivenessServiceTest`,
  `SwitchGatewayFactoryZigbeeTest` y `BLOCK 90`.
- **Operación**: `start-all.sh` deshabilita `cerraduras-pulsar-consumer` si existe.

### F147 — Servidores y antenas Zigbee + vinculación de packs

- **Conceptos**: `zigbee_servers` (IP/descripción/forma de acceso) y
  `zigbee_antennas` (nombre interno/externo, servidor, perfil de pipeline,
  prefijo, broker, credenciales, mapa, spool, unidades, coordinador/canal/PAN).
  Migración aditiva `0163`.
- **Seed**: `php api/bin/zigbee-antenna-seed.php --apply` crea de forma
  idempotente `hotel`/`hotel-1` (perfil `prod`) y `oficina`/`oficina-1`
  (`dev`), asigna `PACK_ZIGBEE` a `hotel-1` y `HOTEL1/2/3/DEVELOPMENT` a
  `oficina-1`, y enlaza los dispositivos Zigbee. No pisa una antena ya asignada.
- **Runtime**: `/etc/cerraduras/zigbee-antennas.json` (0600) generado desde la
  BD. Las antenas actuales conservan sus unidades/ficheros; las nuevas usan
  `cerraduras-zigbee-ingress@<perfil>` y `cerraduras-zigbee-spool@<perfil>` con
  `/etc/cerraduras/antennas/<perfil>.env`. Un mapa v2 vacío es válido.
- **Transferencia**: `POST /api/v1/device-packs/{id}/antenna-preview` y
  `.../antenna-transfer`; el modal abre `permit_join` 240 s, adopta los IEEE
  del pack, renombra, mueve el mapa, actualiza `devices.antenna_id` y reinicia
  el spool. `GET /api/v1/zigbee/transfers/{id}` da el estado; `retry` solo
  espera a los no adoptados; `finish` cierra la ventana; `cancel` solo sin
  adoptados.
- **Estados**: pack `STABLE|IN_PROGRESS|PARTIAL`; dispositivo
  `PENDING|DETECTED|ADOPTED|SKIPPED|FAILED|NOT_SEEN`; transferencia
  `IN_PROGRESS|COMPLETED|PARTIAL|FAILED|CANCELLED`.
- **UI**: `Sistema → Servidores Zigbee` y `Sistema → Antenas Zigbee` (formularios,
  sonda, emparejamiento manual, dispositivos, aplicar pipeline). `Packs` muestra
  la antena, el estado parcial y el botón `📡 Antena`.
- **CLI**: `zigbee-antenna-sync.php --check|--apply [--code=]`,
  `zigbee-pack-status.php --all [--probe] [--json]` y
  `zigbee-pack-transfer.php --pack=... --to=... [--apply] [--wait=240]`.
- **Scopes**: `zigbee:read` en todos los roles y `zigbee:write` en admin y
  operador. La contraseña MQTT es write-only.
- **Verificación**: units `ZigbeePackTransferPlannerTest`, `ZigbeeAntennaRuntimeTest`,
  `DeviceMapFileBatchTest`, `ZigbeeMqttEmptyMapTest`, `ZigbeeAntennaContractTest`
  y `PanelZigbeeAntennaUiTest`; BLOCK 111 del runner. Prueba física de los 3
  packs en el hotel y calibración por sala pendientes.
- **Sin Tuya, sin pollers y sin cambios en cerradura/QR/ocupación/luz.**

### F147.1 — Radar de sustitución en banco

- **Motivo**: dejar un radar nuevo dado de alta y vinculado a su antena antes de
  instalarlo, conviviendo con el radar actual del pack, sin que sus tramas
  ocupen la sala real (el radar está en otra ubicación).
- **Alta**: `radar-provision.php` acepta `--allow-multiple` (segundo `PRESENCE`
  en el pack), `--antenna=<code>` (fija `devices.antenna_id`, avisa si el pack
  está en otra antena), `--staging` y `--activate`.
- **Modo banco**: `devices.meta_json.staging=true`. `ZigbeeMqttEventProcessor`
  descarta las tramas de presencia con `staging_device` antes de tocar
  `IotSessionService`; no escribe `presence_events` ni altera luz/visitas.
- **Activación**: la adopción en la antena destino
  (`ZigbeePackTransferService`) retira `staging` automáticamente.
- **Verificación**: `RadarStagingIngestTest` (5) y `PresenceProvisioningTest`
  (24). En vivo: radar `0xa4c13886eb830efc` (`wz-m100`, device 1638) en
  `PACK_ZIGBEE` / `oficina-1` en banco; los tres dispositivos del pack siguen
  en `hotel-1`; pipeline dev `ok`.
- **Sin migración, sin Tuya y sin pollers.**

### F147.2 — El cambio de antena conserva el modelo del radar

- **Motivo**: al mover un pack, la entrada creada en el mapa de la antena destino
  no llevaba `radar_model`. `ZigbeeMqttMessageMapper::resolveModel` caía en el
  modelo por defecto (ZY), no traducía `sensitivity` → `radar_sensitivity` y el
  radar quedaba en `settings_missing` («el radar publica un valor imposible»).
  Pasó con HOTEL1 en la antena `oficina-2`.
- **Mapa**: `ZigbeeAntennaNaming::mapEntry($ieee, $kind, $radarModel, $radarProfile)`
  escribe `radar_model` y `radar_profile` solo para `PRESENCE` y solo si se
  conoce el modelo; sin modelo la entrada es idéntica a la anterior.
- **Origen del modelo**: `devices.meta_json.radar_profile.id`. Lo añaden
  `plannerDevice` y `plannerDeviceFromTransfer`, y el planificador lo conserva
  en `plan[radar_model]`/`plan[radar_profile]`.
- **Aplicación**: la adopción en la antena destino pasa el modelo al mapa; el
  spool se reinicia como hasta ahora. `provision-dev-radar.php` también lo
  escribe.
- **Prueba pendiente**: mover HOTEL1 a `oficina-1` y de vuelta a `oficina-2`;
  en ambas el mapa debe llevar `radar_model: wz-m100` y el alcance debe
  aplicarse sin `settings_missing`. El mapa actual de `oficina-2` **no** se
  corrige a mano: se regenera al mover el pack.
- **Sin migración, sin Tuya y sin pollers.**

### F148 — Indicador de luz en el listado de habitaciones (RF-567…RF-570)

- **Motivo**: en `/panel → Habitaciones` la columna **Luz** usaba
  `F.badge('online'|'offline', 'ON'|'OFF')`; `online`/`offline` no existen en el
  catálogo `STATUS` de `format.js`, así que ambos estados caían al gris por
  defecto y encendida/apagada se veían igual. El `💡` de acciones era neutro y
  la recarga tras la orden ocurría antes de la confirmación por push.
- **UI**: la celda es el propio control. Encendida = bombilla amarilla con halo;
  apagada = bombilla gris mate; sin datos = borde discontinuo; sin luz = `—`.
  La orden sin confirmar añade `⏳`; un switch inalcanzable añade aviso y el
  motivo en `title`/`aria-label`. `aria-pressed`/`aria-label` describen estado y
  acción. Desaparece el `💡` duplicado de acciones.
- **Actualización sola**: `GET /api/v1/rooms/light-states` (scope `rooms:read`,
  una consulta local, ruta estática antes de `/rooms/{id}`) devuelve la luz de
  todas las salas. El panel la consulta cada 4 s solo con la pestaña visible y
  en la página de habitaciones, compara firmas y parchea únicamente la celda
  (`class`/`title`/`aria-*`/`disabled`); nunca re-renderiza la tabla.
- **Estado fuera de Alpine**: `lightView` vive fuera del estado reactivo para no
  disparar `x-html`; `loadRoomControlsV2()` firma el payload y evita reasignar
  `roomControls` si nada cambió (el refresco de 20 s ya no roba el foco).
- **Optimista**: al pulsar se muestra `pending_confirmation` al instante y se
  revalida con el servidor a 0 s, 1,8 s y 5 s; si la orden falla vuelve al
  último estado conocido.
- **Servicio**: `lightViewFromMeta()` centraliza `state`, `state_at`,
  `last_command`, `commanded_at`, `pending_confirmation`, `confirmed`,
  `unreachable`, `last_error`; `controls()` añade esos campos de forma aditiva.
- **Sin migración, sin Tuya y sin pollers de sistema.**
- **Verificación**: `php api/tests/Unit/RoomControlTest.php` (26),
  `PanelV2UiTest`, `F127ApiUnificationTest`, `DashboardSessionTest`, `PanelV21Test`.

## Operaciones

Guía de arranque, URLs, BD, hardware: [`docs/ops.md`](docs/ops.md)

Arranque rápido: `bash /root/cerraduras/start-all.sh`

### F141 — Cámaras del hotel

- **Módulo aislado**: `api/src/Domain/HotelCameras`. No toca `devices` ni el
  grabador de almacén/timbrado. Migración `0158` (5 tablas aditivas).
- **Inventario global**: `hotel_cameras` con la URL de conexión cifrada
  (sodium secretbox, clave en `/etc/cerraduras/hotel-camera.key`). La API solo
  devuelve `endpoint` enmascarado; la URL no aparece en logs ni en procesos.
- **Asignación N:M**: `hotel_camera_rooms`, solo habitaciones `STANDARD`.
  Una cámara puede cubrir varias habitaciones.
- **Entrada**: toda credencial aceptada (QR de reserva, QR de llave, ficha NFC y
  QR maestro) crea un evento `ENTRY` aunque la cerradura falle. Las credenciales
  denegadas no graban.
- **Salida**: la primera transición a `EXIT_VERIFY` crea `EXIT/ATTEMPT`; si
  termina en `VACANT_CONFIRMED` pasa a `EXIT_CONFIRMED`; si vuelve a ocupado se
  conserva como intento. También cubre las transiciones resueltas por
  `exit-scan`.
- **Clips**: 15 s útiles desde el último disparo (margen de handshake 3 s).
  Una cámara nunca abre dos `ffmpeg`; un segundo evento reutiliza el clip y
  amplía su final. Audio AAC si la fuente lo ofrece (las dos cámaras iniciales
  publican solo vídeo HEVC). H.264 1280×720 @15 fps para reproducción web.
- **Worker**: `bin/hotel-camera-recorder.php` +
  `cerraduras-hotel-camera-recorder.service` (`KillMode=control-group`).
  Consume el alias loopback `rtsp://127.0.0.1:8554/hotel_camera_<id>` de go2rtc.
- **Panel**: `Sistema → Cámaras del hotel` (alta, sonda, habilitar, archivar) y
  tarjeta `Cámaras del hotel` en el detalle de cada habitación STANDARD con
  asignación, eventos y reproductor (Range + descarga + borrado manual).
- **Sin retención automática** (decisión del operador). `health/deep` expone
  `checks.hotel_cameras` y `system-status` incluye el worker.
- **Provisionado**: `bin/hotel-camera-key-init.php`,
  `bin/hotel-camera-provision.php` (credenciales por entorno o prompt oculto, sin
  secretos en Git) y `bin/hotel-camera-sync.php`.
- **Verificación**: units `HotelCameraConnectionUrlTest`, `HotelCameraCipherTest`,
  `HotelCameraExitTransitionTest`, `HotelCameraContractTest` + `BLOCK 109`.

### F141.1 — Directo por cámara y alta de canales clonados

- **Directo**: `Sistema → Cámaras del hotel` añade **▶ Directo** por fila. La
  imagen la sirve `cameras-live.js` con `?hc=<id>` leyendo el alias go2rtc
  `hotel_camera_<id>` (sin credenciales en navegador ni en ffmpeg); el proceso se
  apaga 5 s después de cerrar el cajón. `mjpeg_url` es aditivo y `null` si la
  cámara está deshabilitada, archivada o no hay `CAMERAS_LIVE_BASE_URL`.
- **Canales**: `hotel-camera-provision.php --from-code=hotel-realm-ch13
  --channels=1,...,14 --no-assign` clona la conexión (mismas credenciales) y solo
  reescribe `channel=N` con `CameraConnectionUrl::withChannel()`.
- **Datos**: `hotel-realm-ch1…ch12` y `ch14` creadas sin asignar; `ch13` conserva
  `DEVELOPMENTROOM`/`PROTO2` y `ch15` conserva `PROTO2`.
- **Sin migración, sin Apache nuevo, sin Tuya y sin pollers.**

### F118 — Monigote del dashboard por sensores + ficha

- **Motivo**: con QR y presencia dentro, el monigote esperaba al cierre de puerta
  (~18 s en la prueba real). `/almacen` ya era casi tiempo real porque usa
  `CroquisLogic.deriveCroquis()`.
- **Dashboard**: `applyState()` mantiene el badge; `updateMonigoteFromSensors()`
  mueve el monigote con la fase física (`inside`/`near`/`outside`) en cada SSE y
  cada 1 s. Presencia dentro gana siempre.
- **Ficha/NFC**: `recentKeyAccess()` detecta `QR_VALIDATE`/`OPEN` OK con
  `meta.key_id` (15 s) y mueve el monigote aunque no haya estancia. El QR de
  huésped (`meta.jti`) no se confunde con ficha. Ficha denegada no mueve.
- **Frescura**: `/live` y SSE añaden `door_stale`/`presence_stale` + edades y
  umbrales; el fingerprint del SSE los incluye.
- **Sin tocar**: `deriveChoreography`, F42/F57, `/almacen`, Tuya/polling.
- **Verificación**: `croquis-logic.test.js` (119 checks), BLOCK 33 y regresión.
- **F118.1**: el hold de cruce (1,8 s) y la presencia posterior a la apertura
  evitan el salto al centro al abrir; la ausencia sostenida (3 s) evita parpadeos.
  Zigbee standard respeta el contexto F48. `run-tests.sh` guarda/restaura el
  perfil del radar (trap incluido) y `radar-apply-profile.php --profile-file`
  permite recuperar la calibración archivada.

### F118.2 — Salida en tiempo real

- **Motivo**: el radar seguía detectando el pasillo dentro de 3 m y no emitía
  `ABSENT` hasta 10,6 s después del cierre; el monigote volvía a `INSIDE` por
  presencia anterior al cierre y la salida se confirmaba a los 14 s.
- **Backend**: `ExitRuleEvaluator` confirma la salida si, tras un ciclo
  acreditado, no llega ningún reporte de presencia posterior al cierre en 3 s
  (`EXIT_NO_PRESENCE_AFTER_CLOSE_SECONDS`). Un `PRESENT` posterior cancela.
  Guarda de ausencia por defecto 3 s → 1 s.
- **Monigote**: `lastCloseAt` + `presenceAfterClose`; a los 3 s sin presencia
  posterior pasa a `OUTSIDE`, y vuelve a `INSIDE` si llega un `PRESENT`.
- **Sin tocar**: entrada, QR, ficha, calibración y reglas de anomalías.
- **Verificación**: `ExitRuleEvaluatorTest` (27), `croquis-logic.test.js` (107),
  BLOCK 33 y regresión.

### F118.3 — Entrada/salida estable y ficha sin caducidad

- **Puerta abierta**: el monigote nunca se va a `OUTSIDE`; se queda en el
  umbral o pasa a `INSIDE` con presencia posterior a la apertura.
- **Salida al abrir**: `PUERTA_ABIERTA` exige presencia posterior; deja de usar
  `entry_confirmed_at` como prueba de dentro.
- **FREE sin estancia**: la presencia sola no pinta `INSIDE`.
- **Ficha**: `key_episode` persistente (pending/inside/exit) en /live y SSE, sin
  caducidad temporal; se cierra por ausencia o salida.
- **Máximo de salida**: 15 s (`EXIT_MAX_VERIFY_SECONDS`); la estancia y el
  monigote pasan a fuera aunque el radar siga en PRESENT.
- **Verificación**: `ExitRuleEvaluatorTest` (31), `croquis-logic.test.js` (114),
  BLOCK 33 y regresión.

### F118.4 — Cierre a 2,3 s y sincronización total

- **Cierre**: `CLOSE_DECISION_MS=2300`; el monigote espera en el umbral antes de
  decidir. En entrada sin presencia se queda en el umbral hasta la ventana de
  entrada, no salta fuera→dentro.
- **Hora**: `server_ts` con ms en /live y SSE; `serverNow` en todos los holds.
- **Ficha**: `KeyEpisodePolicy` calcula `key_episode.phase` en servidor
  (pending/inside/exit/outside), sin caducidad temporal; se elimina localStorage.
- **Badge**: `deriveEpisodesFromSnapshot` reconstruye el estado desde el snapshot
  del servidor; dos dispositivos con el mismo snapshot muestran lo mismo.
- **Verificación**: `KeyEpisodePolicyTest` (9), `choreography.test.js` (82),
  `croquis-logic.test.js` (119) y regresión.

### F119 — Panel CRM v2 y analítica de uso

- **UI**: tema claro moderno, sidebar agrupado (Operación, Personas, Análisis,
  Sistema), topbar con búsqueda global (`Ctrl/Cmd+K`), rango de fechas, indicador
  de actualización y drawer de detalle. Responsive con menú deslizante y backdrop.
- **Dashboard**: KPIs, donut de estados, tendencia de ocupación, actividad,
  mapa de habitaciones, “ahora mismo”, rankings, accesos, anomalías, almacén y
  acciones rápidas.
- **Analítica**: `GET /api/v1/analytics/{overview,live,workers,workers/{id},
  rooms,rooms/{id},accesses,keys,devices,anomalies,warehouse,search}`. Solo
  lectura local; **cero llamadas a Tuya** y ningún poller nuevo.
- **Personas/habitaciones**: historial por sala, timeline, tiempos, llaves,
  denegaciones, heatmap día×hora y detalle de sala con dispositivos y visitas.
- **Datos**: ocupación histórica aproximada con `stays`; migración `0144` solo
  añade índices de rango.
- **Archivos**: `api/public/panel/assets/{panel-v2.css,panel-v2.js,charts.js,
  format.js}`, `api/src/Http/Controllers/AnalyticsController.php`,
  `api/migrations/0144_analytics_indexes.sql`.
- **Verificación**: `PanelV2UiTest` (52), BLOCK 88 y regresión
  **1129 passed, 0 failed, 16 skipped**; Playwright desktop/móvil sin errores.



### F120 — Panel CRM v2.1: operación vinculada y calidad

- **Anomalías**: catálogo canónico A1–A8 en `panel/assets/anomaly-info.js`. El
  listado muestra título + explicación accesible (hover/foco/toque) y el código
  como dato secundario. Aplica a analítica, drawers, dashboard y búsqueda.
- **Reapertura**: `POST /api/v1/anomalies/{id}/reopen` con motivo obligatorio y
  auditoría (`reopened_at/by/reason`, migración `0145`). Solo descartes manuales.
  `bin/panel-reopen-dismissed.php --apply` reabre los históricos manuales.
- **Tipos**: migración `0146` fusiona `TIPO_NORMAL` en `STANDARD` y migra roles,
  overrides, llaves, franjas y eventos. Tipos actuales: `STANDARD`,
  `ALMACEN_BEBIDAS`, `TIMBRADO`.
- **Espacios**: cada fila ofrece Ver detalle, Ver panel
  (`/dashboard|/almacen|/timbre?room=`) y Calibrar (`/sensores?room=`).
- **Ocupaciones**: Estancias unifica `stays` y `worker_sessions`
  (`/api/v1/analytics/occupations`), con medio de acceso, duración reservada vs
  real y expediente con QR/deudas/accesos/anomalías/visitas.
- **QR/deudas/accesos**: estados F51 reales, estados canónicos de deuda,
  filtros efectivos y enlaces cruzados. Cierre de estancia con Idempotency-Key.
- **Almacén**: filtro por almacén, cámaras online/offline, visitas por resultado,
  grabaciones por estado, detalle de visita y logs de puerta/presencia/luz.
- **F38**: alta de trabajador carga roles; el drawer enlaza sesiones, llaves,
  accesos y visitas.
- **Deep links**: `#ro?room=`, `#st?stay=`, `#an?anomaly=`, `#ana?visit=`.
- **Datos demo**: `php api/bin/panel-demo-fixture.php --create|--purge` crea las
  salas `DEMO-STANDARD`, `DEMO-ALMACEN`, `DEMO-TIMBRADO` con datos marcados
  `DEMO_F120`, sin packs ni automatizaciones.
- **Sin cuota**: cero pollers y cero llamadas a Tuya.
- **Verificación**: units `AnomalyReopenTest` (17), `PanelV21Test` (50), BLOCK 89.
  Regresión: **1156 passed, 3 failed, 19 skipped**; los 3 fallos son ambientales
  (2 requieren el gate Apache de `/panel` y 1 es el perfil de radar previo).

### F123 — Llaves siempre abren + sesiones autocurables (RF-339…RF-343)

- **Motivo**: una ficha NFC o un QR de llave `WORKER` devolvía `409
  already_inside` si el trabajador ya tenía sesión abierta en la sala. Si el
  sensor no cerraba la sesión (sala sin estancia y presencia Zigbee descartada
  por F48), la llave quedaba bloqueada para siempre. El QR de huésped del
  dashboard no pasaba por esa comprobación y sí abría.
- **Llaves (RF-339)**: `/api/v1/qr/validate` y `/api/v1/keys/validate` con
  llave `WORKER` no devuelven `already_inside`; reutilizan la sesión activa
  (`session_reused=true`) y no duplican filas. `WorkerSessionReusePolicy`
  decide `none|reuse|stale`.
- **TTL (RF-340)**: `WORKER_SESSION_STALE_SECONDS` (def. 43200; `0` desactiva)
  cierra una sesión vieja como `AUTO` con `WORKER_EXIT` (motivo `stale`) antes
  de crear otra.
- **QR maestro (RF-341)**: `/api/v1/workers/qr/validate` conserva el 409
  `already_inside` (RF-W3.5) y ahora escribe `access_events DENIED` con
  `worker_session_id`.
- **Cierre manual (RF-342)**: `POST /api/v1/workers/sessions/{id}/close`
  (`workers:write`), idempotente, con `WORKER_EXIT` y `meta.reason`.
- **Panel (RF-343)**: tabla de sesiones abiertas en Trabajadores con botón
  «Cerrar sesión»; `workers/inside` y `current_room` exponen `session_id`.
- **Sin migración, sin Tuya y sin polling nuevo.**
- **Verificación**: `WorkerSessionReusePolicyTest` (8), `WorkerTest`,
  BLOCK 69 del runner ampliado (reuso, una sola sesión, 409 del QR maestro
  auditado, cierre manual idempotente, autocierre por TTL) y regresión completa.
  Pendiente la prueba física y la corrida de regresión en esta sesión.

### F124 — Luz al abrir por credencial (RF-344…RF-348)

- **Motivo**: en habitaciones normales la luz solo se encendía con
  `PROXIMITY=OPEN`; si el sensor de puerta falla, la puerta abre pero no hay
  luz. Se añade el encendido por credencial como plan B.
- **Política (RF-344/RF-346)**: `SwitchService::turnOnForCredentialOpen()` es
  el único punto. Enciende solo si el cerrojo abre (`open.ok=true`); excluye
  `ALMACEN_BEBIDAS` y `TIMBRADO`, que conservan su automatización.
- **Puntos (RF-344)**: `QrValidateService` (QR de huésped),
  `AccessKeyService` (QR de llave y ficha NFC) y `WorkerQrService` (QR maestro).
  La apertura física por sensor se mantiene en `IotSessionService`.
- **Independiente del sensor (RF-345)**: el encendido por credencial no
  depende de ningún evento de puerta.
- **Best-effort (RF-347)**: un fallo del switch se registra y no bloquea la
  validación ni la apertura.
- **Sin migración, sin cambios de forma de contrato, sin Tuya ni polling.**
- **Verificación (RF-348)**: unit `QrValidateServiceTest` (sección F124:
  éxito, cerrojo falla, tipos excluidos) y BLOCK 92 del runner. Pendiente la
  prueba física con el sensor de puerta desconectado.
### F125 — Radar Studio: calibración visual y autoajuste (RF-350…RF-355)

- **Motivo**: la calibración del radar se basaba en distancias DP 9 ruidosas y
  fases difíciles de interpretar; además la presencia operativa podía descartar
  un `PRESENT` real como `uncorroborated`.
- **UI**: pestaña **Radar Studio** en `/sensores` (sin tocar el wizard F95):
  ejes en metros, círculo de alcance configurado coloreado por sensibilidad,
  hueco del mínimo, densidad radial de ecos DP 9, presencia DP 1 en verde y
  movimiento sin presencia en ámbar. No se inventa ángulo.
- **Perfil (RF-351)**: sliders con preview local instantáneo; «Aplicar al
  radar» publica MQTT y solo marca aplicado cuando llega un push nuevo que lo
  confirma. Sin confirmación no se persiste.
- **Auto-alcance (RF-352)**: se aplica 9,5 m temporal, el operario camina hacia
  atrás hasta el `ABSENT`, y el servidor calcula el borde con la mediana de los
  últimos 3 ecos previos y aplica `borde − 0,30 m`.
- **Auto-sensibilidad (RF-353)**: ventana de 15 s; recomienda el valor más bajo
  que detecte ecos/presencia de forma fiable.
- **Reposo exterior (RF-354)**: solo empieza con el radar en `ABSENT`; 60 s sin
  `PRESENT` nuevos = exterior correcto. Si detecta, baja el alcance 0,30 m por
  paso (máx. 6) con confirmación por push.
- **Reentrada (RF-355)**: exige un `PRESENT` con marcador nuevo tras marcar la
  salida. El diagnóstico explica `motion_without_presence`,
  `presence_without_motion`, `fusion_can_discard`, `door_open`,
  `fading_too_low`, etc.
- **Sin migración, sin Tuya y sin pollers nuevos.** Estado efímero en
  `api/run/radar-studio/room-<id>.json` (flock + escritura atómica).
- **Verificación**: `RadarAutoTuneTest` (39), `RadarScopeTest` (25),
  `RadarStudioStoreTest` (6), `radar-scope.test.js` (30) y BLOCK 93 del runner.
  Pendiente la prueba física de paseo/reposo/reentrada y la regresión completa.
### F125.1 — Calibración guiada del radar (RF-356…RF-361)

- **Motivo**: el Radar Studio base permitía ajustar y probar, pero faltaba un
  flujo lineal que bloqueara los pasos y dijera al operador qué hacer.
- **Wizard**: `Ajuste manual → ¿El radar te ve? → Paseo → Sensibilidad →
  Fuera → Dentro → Fuera final → Calibrado`. Solo el paso actual tiene botones;
  los futuros quedan bloqueados y los superados en verde.
- **Ajuste manual**: sensibilidad, alcance máximo, mínimo **0** y retardo.
  Aplicar un perfil nuevo reinicia las pruebas para no validar otra config.
- **Paseo manual**: el operador empieza en la distancia mínima, camina hacia
  atrás y pulsa «Prueba buena». El sistema muestra la pérdida y el último eco,
  pero **no decide** ni avanza sin la confirmación del operador.
- **Sensibilidad**: ventana de 15 s; si recomienda un valor distinto, aceptar o
  mantener. Sin cambio → avanza automáticamente. Si no hay DP1, usa el estado
  crudo para no subir a ciegas.
- **Fuera/Dentro/Fuera**: 30 s cada uno. Fuera exige ausencia sin `PRESENT`;
  dentro exige `PRESENT` estable. Si falla: rojo, **Reintentar** o **Volver a
  ajustar**. No se reduce el alcance automáticamente.
- **Estado**: `wizard-room-<id>.json` con flock; detecta cambios de `config_key`
  y vuelve al ajuste manual. Al terminar persiste
  `devices.meta_json.calibration` con `source=radar-studio-guided-v1` y resumen.
- **UI**: stepper en `/sensores`; los controles antiguos quedan en «Avanzado
  (diagnóstico)». Sin Tuya, sin migración y sin pollers nuevos.
- **Verificación**: `RadarGuidedCalibrationTest` (49), `radar-wizard.test.js`
  (28), `RadarStudioStoreTest` (12) y BLOCK 97 del runner. Pendiente la prueba
  física completa y la regresión final.

### F125.1.2 — Perfil MQTT por dispositivo (RF-362…RF-365)

- **Motivo**: la API usaba el `.env` global (producción, 1884) para publicar
  todas las órdenes Zigbee. El radar de DEVELOPMENTROOM está en el broker de
  desarrollo (1886); sus cambios nunca se confirmaban y la UI daba
  `not_confirmed`.
- **Perfil**: `devices.meta_json.mqtt_profile`. Sin perfil → `.env` (1884).
  `dev` → 1886, usuario `zigbee2mqtt-dev` y fichero de credenciales dev.
- **Config**: `config/zigbee-mqtt-profiles.json` sin contraseñas; solo puerto,
  usuario y ruta. Se valida puerto, usuario, ruta absoluta existente y
  allowlist (`/etc/cerraduras/`, `api/run/`). Perfil desconocido → fallo
  cerrado, no se publica.
- **Publicadores**: `ZigbeeRadarCalibrationService` y `ZigbeeSwitchGateway`
  pasan el entorno del dispositivo al proceso hijo. Sin overrides se conserva
  exactamente el comportamiento anterior.
- **Operación**: `bin/zigbee-mqtt-profile.php` diagnostica, hace dry-run,
  aplica o limpia el perfil con backup y `--confirm`. Solo el dispositivo 1339
  se marca como `dev`.
- **Impacto**: producción (437/438/439) sigue en 1884 y su control no cambia;
  DEV (1339) usa 1886. Lectura/ingest intactos; reinicio breve de la API.
- **Sin migración, sin `.env` global, sin Tuya y sin pollers nuevos.**
- **Verificación**: `ZigbeeMqttProfileTest` (27),
  `ZigbeeRadarCalibrationProfileTest` (10), `ZigbeeSwitchGatewayTest` (23) y
  BLOCK 98. Perfil dev asignado al 1339; producción 438 sigue en 1884;
  regresión 1315/0/14. Smoke real dev: 6,0→5,85→6,0 confirmado por push.

### F125.1.3 — Indicador visual de detección (RF-366…RF-368)

- **Motivo**: la presencia en Radar Studio solo se veía en un pill pequeño y en
  el brillo del croquis.
- **Banner**: `#radarDetection` encima del croquis, a todo el ancho, con icono,
  título, subtítulo y edad del último reporte.
- **Estados**: verde **TE DETECTA** (`PRESENT`), ámbar **MOVIMIENTO SIN
  PRESENCIA** (ecos DP9 sin `PRESENT`), rojo **NO TE DETECTA** (`ABSENT` sin
  movimiento) y gris **SIN DATOS** (`stale`/sin reportes). No depende solo del
  color.
- **Croquis**: mantiene verde/ámbar y añade anillo/halo rojo tenue para
  `ABSENT` y gris para `STALE`.
- **Sin backend**: se actualiza con el `/wizard` que ya se consulta cada 1,5 s.
- **Verificación**: `radar-scope.test.js` (39), BLOCK 97 y validación visual
  pendiente.

### F125.1.4/1.5 — Frescura real y Radar Studio en vivo

- **Motivo**: el radar publica ~1,5 s, pero el health seguía online 300 s y la
  decisión `PRESENT_CONFIRMED` se mostraba congelada. Radar Studio dependía de
  un poll a `/wizard` cada 1,5 s que además evaluaba/guardaba el wizard y
  re-renderizaba toda la vista.
- **Frescura**: `RADAR_PRESENCE_STALE_SECONDS=30` (helper `RadarFreshness`) en
  health del dispositivo, estado del radar, banner, liveness/integración,
  `radar_stale` y `presence_decision.age_seconds/stale`. La ocupación de negocio
  conserva 180 s.
- **Dashboard**: `pd.stale`/`radar_stale` → `SIN DATOS`; no se pinta `PRESENT`
  con una decisión vieja.
- **En vivo**: `RadarLiveService` + `GET /radar/live` + SSE
  `/radar/event-stream` (fingerprint 500 ms, ping 5 s, vida 60 s). Fallback a
  poll 1 s. Scope/diagnóstico y wizard a 1,5 s.
- **Cliente**: render incremental (banner/chips/último eco), secuencias/abort
  para no pisar acciones, tick local de edad/stale, refresco al volver a la
  pestaña y preflight del roster cada 5 s. Sin recargar.
- **Sin Tuya, sin migración y sin pollers nuevos.** Availability de Zigbee2MQTT
  queda como opción de operación posterior.
- **Verificación**: `RadarFreshnessTest` (12), `radar-scope.test.js` (39),
  `radar-wizard.test.js` (27), BLOCK 99 y regresión completa. Pendiente
  validación en vivo con el radar desconectado/reconectado.

### F125.1.6 — Distancia actual en el banner de detección (RF-386…RF-389)

- **Motivo**: el banner mostraba `TE DETECTA`, pero `target_distance` suele
  llegar a 0 entre lecturas DP9; el operador no veía la distancia aunque hubiera
  una lectura positiva reciente.
- **Regla**: solo se muestra una distancia **actual**. Se usa el
  `target_distance` positivo del último push o, si no, la última DP9 positiva
  con antigüedad ≤ 30 s y misma `config_key`.
- **Sin lectura fresca**: `Presencia confirmada · distancia no disponible`. No
  se reutilizan distancias de episodios anteriores.
- **Backend**: `RadarLiveDistance` (selector puro) +
  `RadarDistanceReportRepository::latestPositiveForRoom()`. `/radar/live` añade
  `last_distance`, `last_distance_at`, `last_distance_age_s` y
  `last_distance_source` de forma aditiva.
- **Frontend**: `freshDistance()` en `radar-scope.js`; prioriza los campos del
  live, luego `stats` y por último la serie del scope. Descarta valores ≤ 0 y
  edades fuera de umbral.
- **Sin migración, sin Tuya y sin pollers nuevos.**
- **Verificación**: `RadarLiveDistanceTest` (18),
  `RadarDistanceReportRepositoryTest` (11), `radar-scope.test.js` y BLOCK 99.
  Regresión: **1374 passed, 0 failed, 15 skipped**.

### F125.1.7 — Evidencia DP9 realmente fresca en Radar Studio (RF-651…RF-658)

- **Motivo (HOTEL1, 2026-11-24)**: con el radar en `ABSENT` y distancia `0`, el
  banner decía «El radar ve ecos a 0,94 m». Zigbee2MQTT republica el estado
  completo: `target_distance` seguía viajando con el **mismo marcador DP9**
  mientras el DP1 cambiaba. F125.1.6 le asignaba la edad del DP1, así que el eco
  viejo nunca caducaba.
- **Regla**: la distancia sale **solo** de `radar_distance_reports` (fila con
  `UNIQUE(device_id, marker)` y `received_at` propio). Filtros: `device_id`
  actual, `config_key` vigente y `distance_m > 0`. La edad del DP1 ya no
  interviene.
- **Contrato**: bloque aditivo `distance_evidence` (`distance_m`, `age_seconds`,
  `at`, `source`, `marker`, `device_id`, `config_key`, `same_device`,
  `same_config`, `fresh`, `max_age_seconds`) en `/radar/live` y dentro de
  `scope` en `/radar/scope`. `settings.target_distance` queda como telemetría y
  nunca es evidencia.
- **Coherencia**: `/radar/scope` usa `PresenceView` (misma proyección que
  `/radar/live`) para `raw.state`, `age_seconds` y `stale`; `authenticPresence()`
  también. Una sala estable en `ABSENT` ya no aparece «sin datos» mientras el
  radar publica.
- **UI**: `freshDistance()` exige edad; el estado `MOTION` se rotula **ECO
  RECIENTE SIN PRESENCIA** con «Último eco a X m hace N s». El alcance se
  normaliza a la rejilla del modelo (`far_step_m`) y tras aplicar se muestra
  «Solicitado 1,35 m → aplica 1,40 m».
- **Sin migración, sin Tuya y sin pollers nuevos.**
- **Verificación**: `RadarLiveDistanceTest` (31),
  `RadarDistanceReportRepositoryTest` (19), `radar-scope.test.js` (115) y
  BLOCK 99 ampliado (contenido del bloque y coherencia `/live` ↔ `/scope`).
  Regresión: **2142 passed, 11 failed, 18 skipped**; los 11 fallos son
  ambientales/preexistentes (F87 timer, F91/F108 ingress, F147 antena de HOTEL1,
  F118 restore flaky). El check `F125.1.7: evidencia DP9 y coherencia` pasa.

### F126 — Control remoto de habitaciones (RF-360…RF-372)

- **Motivo**: el panel no permitía operar luz, cerradura ni liberar el ciclo
  desde el listado; el dashboard solo tenía el reset.
- **Estado**: `RoomControlStatusService` + `RoomRemoteUnlockService` +
  `RoomResetService` + `RoomControlController`; el reset se comparte con
  `QrTestController`.
- **API**: `GET /api/v1/rooms/controls`, `GET /api/v1/rooms/{id}/status`,
  `GET /api/v1/rooms/{id}/light`, `POST /api/v1/rooms/{id}/light/{on|off}`,
  `POST /api/v1/rooms/{id}/unlock` y `POST /api/v1/rooms/{id}/reset`.
- **Fachada LAN**: `/dashboard-api/rooms/...` reutiliza la misma lógica; no
  permite forzar el cooldown.
- **Apertura**: `LockService` en salas normales; `WarehouseDoorOpenService` en
  `ALMACEN_BEBIDAS`/`TIMBRADO`. La confirmación física es del sensor.
- **Reset**: QR, estancias, deudas/outbox, IoT/cooldown y luz OFF. Sin QR
  nuevo.
- **UI**: panel con reserva/ocupación/puerta/luz, botones `💡 🔓 🧾 🔄`,
  operativas seguras, almacén y OTA; dashboard con barra de control y modal de
  estado.
- **Sin migración, sin Tuya y sin pollers nuevos.**
- **Verificación**: `RoomControlTest`, `ResetCleanupTest`, BLOCK 94 y regresión
  completa. Pendiente la prueba física de luz/apertura.

### F127 — API unificada y códigos reales de habitación (RF-373…RF-380)

- **Motivo**: el dashboard usaba `/dashboard-api/rooms/...`; la emisión de QR
  exigía el `room_id` interno aunque el TPV/VB6 conoce el código real.
- **Dashboard**: `GET /dashboard` emite `dashboard_session` firmada
  (`DASHBOARD_SESSION_SECRET`, TTL configurable). `AuthApiKeyMiddleware` la
  acepta como `DASHBOARD-LAN` con `rooms:read`, `switches:write`, `locks:open`
  y `rooms:state`; sin `locks:override`.
- **Rutas**: el dashboard usa `/api/v1/rooms/...`. Se añade
  `POST /api/v1/rooms/{id}/light` con `{state}`. Los alias
  `/dashboard-api/rooms/...` siguen funcionando y devuelven `Deprecation`.
- **Código real**: `GET /api/v1/rooms/by-code/{code}` resuelve por
  `rooms.code`. `POST /api/v1/qr` acepta exactamente uno de `room_id` o
  `room_code`; `codhab` incoherente → `409 room_code_mismatch`.
- **Seguridad**: se eliminan la API key y la contraseña SSH hardcodeadas de la
  guía VB6 y de `make-reservation-qr`; se usan variables de entorno.
- **Sin migración, sin Tuya y sin pollers nuevos.**
- **Verificación**: `DashboardSessionTest`, `F127ApiUnificationTest`,
  `QrIssueServiceTest` ampliado y BLOCK 95 del runner.

### F128 — Control de sala por código real (RF-381…RF-385)

- **Motivo**: las acciones de sala solo aceptaban `{id}` interno; el TPV/VB6
  conoce el código real (`codhab == rooms.code`).
- **Rutas**: `GET /api/v1/rooms/by-code/{code}/status`,
  `GET /api/v1/rooms/by-code/{code}/light`,
  `POST /api/v1/rooms/by-code/{code}/light`,
  `POST /api/v1/rooms/by-code/{code}/unlock` y
  `POST /api/v1/rooms/by-code/{code}/reset`.
- **Sin duplicar lógica**: `RoomControlController::resolveRoomId()` resuelve
  `id` o `code`; las acciones comparten controlador, servicios, scopes e
  idempotencia con las rutas por `{id}`.
- **Compatibilidad**: `/api/v1/rooms/{id}/...` sigue igual. El dashboard y el
  panel usan `id`; el TPV/VB6 usa `by-code/{codhab}`.
- **Verificación**: `F128ByCodeRoutesTest` y BLOCK 96 del runner.

### F129 — Registro de eventos del panel (RF-386…RF-390)

- **Motivo**: el panel tenía accesos, monitor, anomalías y logs del almacén por
  separado, sin una cronología única de sensores, accesos y luz.
- **Sección**: `Análisis → Registro de eventos` (`#ev`). Solo lectura.
- **API**: `GET /api/v1/analytics/events` (`audit:read`) con `UNION ALL` en
  tiempo de consulta sobre `presence_events`, `access_events`,
  `key_access_events` y `switch_command_evidence`. Sin tabla nueva ni escrituras.
- **Filtros**: `days`, `from`/`to`, `room_id`, `category`
  (`door|presence|access|key|light`), `type`, `result`, `applied`,
  `worker_id`, `key_id`, `device_id`, `q`; paginación por cursor
  (`before_at`/`before_source`/`before_id`) y `limit` (1..200).
- **Live tail**: `since` + polling de 5 s activable; se pausa con la pestaña
  oculta y se detiene al salir de la sección. Sin SSE ni pollers de sistema.
- **Presencia**: los eventos `ABSENT` se excluyen **siempre** del registro
  (el radar los emite cada ~1,5 s y saturan la cronología). No se borran de
  `presence_events`; siguen disponibles para el resto de módulos.
- **UI**: cards por categoría, tabla con detalle en drawer, enlaces a sala y
  trabajador, y exportación CSV.
- **Índices**: migración aditiva `0149` (`idx_pe_time`, `idx_sce_time`).
- **Sin Tuya, sin migración destructiva y sin cambios en contratos existentes.**
- **Verificación**: `PanelEventsTest` (52), BLOCK 100 y regresión completa.

### F125.1.1 — Corrección de `persistCalibration` con `$extra`

- **Bug**: el cuerpo de `persistCalibration()` usaba `$extra`, pero la firma
  del merge no lo declaraba. `array_merge($snap, null)` lanzaba `TypeError` y
  el `POST /radar/profile` idempotente devolvía 500.
- **Fix**: `array $extra = []` en la firma. Afecta al perfil ya aplicado, la
  sensibilidad ya aplicada, el cierre del reposo y el guardado del wizard.
- **Verificación**: `ZigbeeRadarCalibrationPersistTest` (18 checks, reflexión +
  PDO falso), BLOCK 97 y regresión completa.

### F131 — Fichas EM con número decimal impreso (RF-401…RF-405)

- **Alta**: el número impreso de 10 dígitos (con ceros iniciales) es el
  `number` visible y el `code` validable. Si `number` falta, se usa el canónico.
- **Canónico**: `CredentialFormat::canonicalFichaCode()` convierte un UID EM de
  8 hexadecimales a decimal de 10 dígitos (`00EFA5BB` → `0015705531`) y deja
  intactos los textos no EM.
- **Lectura**: `00EFA5BB` y `0015705531` abren la misma ficha. Se prueba el hash
  canónico y después el hexadecimal legado.
- **Compatibilidad**: la ficha existente `EM-00EFA5BB` conserva su hash
  `00EFA5BB`, su llave y su número; no hay migración ni edición de datos.
- **Duplicados**: el alta rechaza la misma ficha registrada en decimal o en
  hexadecimal equivalente.
- **UI**: `/panel` pide únicamente «Número impreso de la ficha» y envía el mismo
  valor como `number` y `code`.
- **Verificación**: `CredentialFormatTest`, `NfcCardFormatTest` y BLOCK 69.


### F132 — Presencia radar veraz y transiciones estables (RF-409…RF-414)

- **Motivo**: el panel mostraba «El radar te ve, pero la decisión operativa no se
  aplicó (candidate_absent)» con el radar reportando `ABSENT`; además una sala con
  `presence_mode_override=radar_only` podía confirmar `PRESENT` y descartarlo
  después como `no_context`.
- **Política única**: con una política radar explícita, F48 no vuelve a filtrar
  la presencia. Sin override se conserva el flujo hotelero.
- **Resultado final**: `iot_sessions.presence_outcome_json` guarda `outcome`,
  `outcome_reason`, `effective_presence`, `pending` y `range_gate`;
  `/radar/live` y `/radar/scope` lo exponen. `candidate_absent` se pinta como
  «COMPROBANDO AUSENCIA», nunca como «el radar te ve».
- **Transiciones**: en sala normal con override, entrada 1,5 s
  (`RADAR_PRESENT_ENTRY_HOLD_SECONDS`) y ausencia sostenida 4 s
  (`RADAR_ABSENT_EDGE_GRACE_SECONDS`). Almacén/TIMBRADO conservan 0.
- **Sin mensajes nuevos**: `exit-scan` resuelve las transiciones vencidas con la
  evidencia persistida, bajo lock e idempotencia; no consulta el dispositivo.
- **Migración**: `0150` (columnas aditivas `presence_pending_*` y
  `presence_outcome_json`).
- **Verificación**: `PresenceTransitionPolicyTest`, `IotSessionServiceTest`,
  `radar-scope.test.js` y BLOCK 103. Prueba física pendiente en DEVELOPMENTROOM.


### F133 — Evidencia DP1/DP9 correlacionada por episodio (RF-415…RF-420)

- **Motivo**: F130 exigía DP9 en la misma trama. El radar puede publicar DP1
  `PRESENT` antes de una DP9 positiva, o reutilizar un marcador anterior al
  cambio de perfil; eso producía esperas largas y conversiones a `ABSENT` con
  evidencia no correlacionada.
- **Episodio**: `iot_sessions.presence_episode_*` identifica el DP1 vigente y la
  DP9 que lo acreditó. Un marcador nuevo abre episodio; `ABSENT` lo cierra.
- **Correlación**: `RadarEvidenceCorrelation` acepta DP9 de otra trama solo del
  mismo dispositivo, sesión y configuración, posterior al inicio del episodio y
  dentro de `RADAR_EPISODE_EVIDENCE_WINDOW_SECONDS`/
  `RADAR_EPISODE_EVIDENCE_MAX_AGE_SECONDS`. La fila persistida conserva la
  configuración original.
- **Sin DP9**: el `PRESENT` no acredita ocupación, tampoco se convierte en
  ausencia; el panel muestra «EL RADAR DETECTA · comprobando alcance».
- **Pendientes**: `exit-scan` revalida signo, configuración y DP9; usa ms y no
  hace retroceder la frescura.
- **Tiempos por defecto** en sala normal con override: entrada 0,5 s y ausencia
  2 s. Almacén/TIMBRADO sin cambios.
- **Migración**: `0151` (identidad del episodio).
- **Verificación**: `RadarEvidenceCorrelationTest`, `PresenceTransitionPolicyTest`,
  `IotSessionServiceTest`, `radar-scope.test.js` y BLOCK 104. Prueba física
  pendiente en DEVELOPMENTROOM.


#### F133.1 — Respaldo DP1 sin distancia (RF-421)

- **Motivo**: el radar puede informar `PRESENT` con DP9=0 (sin distancia). F130
  no acreditaba presencia y el panel quedaba en «comprobando alcance».
- **Respaldo**: solo en sala normal con `presence_mode_override`, alcance
  máximo ≤3 m, episodio DP1 sostenido ≥2 s y sin DP9 fuera de alcance.
  Configurable con `RADAR_DP1_ONLY_ENABLED`, `RADAR_DP1_ONLY_MAX_RANGE_M`,
  `RADAR_DP1_ONLY_GRACE_SECONDS`.
- **Episodio**: una racha continua de `PRESENT`; el marcador del conversor puede
  cambiar en cada publicación y no abre episodio nuevo. Solo `ABSENT` lo cierra.
- **Evidencia**: `evidence_source=dp1_only`, `evidence_reason=dp1_without_distance`.
  Una DP9 positiva fuera de alcance sigue convirtiendo a `ABSENT`.
- **Alcance**: almacén y TIMBRADO excluidos; sin Tuya ni polling.

### F134 — Salud del pipeline Zigbee y aviso de ingesta

- **Motivo**: PROTO2 mostraba el sensor de presencia como desconectado aunque el
  radar seguía publicando en el broker. `cerraduras-zigbee-ingress` y
  `cerraduras-zigbee-spool` estaban parados desde las 08:54:54 y el health
  seguía diciendo `ok` porque confiaba en un `connected:true` viejo.
- **Política**: `ZigbeePipelineHealth` combina systemd, `connected`, frescura de
  `updated_at`/`last_received_at`/`last_processed_at`, cola pendiente y
  cuarentena. Distingue `ok`, `stopped`, `disconnected`, `stale`, `unknown` y
  `disabled`.
- **Endpoints**: `/api/v1/health/deep` expone `checks.zigbee.pipelines.{prod,dev}`;
  `device-status`, `radar/live`, `radar/scope` y `analytics/devices` añaden un
  bloque `pipeline` aditivo. El perfil se resuelve por `meta.mqtt_profile`.
- **UI**: si el pipeline está caído y el radar no tiene datos, `/sensores` muestra
  «INGESTA ZIGBEE DETENIDA» en ámbar en vez de «NO TE DETECTA»; `/dashboard` y
  `/panel` avisan de que el sensor puede estar conectado.
- **Sin Tuya ni polling**: solo lectura de ficheros de estado y `systemctl
  is-active`.
- **Verificación**: `ZigbeePipelineHealthTest` (29), `ZigbeeRuntimeWiringTest`,
  `PanelV21Test` (52) y `radar-scope.test.js` (78). La regresión completa dio
  1468/10/19; los 10 fallos fueron ambientales (corrida de sensores concurrente
  y perfil de radar), no de F134.

### F135 — Radar door: presencia sin DP9 y UI sensor/política

- **Motivo**: en una sala STANDARD el radar de producción (MCU 1.0.3) detectaba
  `PRESENT` con DP9=0 y el sistema quedaba en `range_unverified`; además el
  radar de desarrollo (MCU 3.0.3) usaba `radar_only`, no `radar_door`.
- **Modo**: PROTO2 usa `presence_mode_override='radar_door'`; la ventana de
  puerta de STANDARD queda en 60 s.
- **Fallback**: en `radar_door`, si la puerta está corroborada y el radar no
  publica DP9 utilizable, se acepta la presencia tras 1,5 s. Una DP9 positiva
  fuera de alcance sigue convirtiendo a `ABSENT`. Configurable con
  `RADAR_DOOR_DP1_FALLBACK_ENABLED` y
  `RADAR_DOOR_DP1_FALLBACK_GRACE_SECONDS`.
- **UI**: el banner principal muestra solo la señal del sensor (`TE DETECTA`,
  `NO TE DETECTA`, `RADAR SIN REPORTES`); la aplicación operativa
  (`APLICADA`, `BLOQUEADA POR POLÍTICA`, `COMPROBANDO ALCANCE`) va en un badge
  separado.
- **Hardware**: el radar de producción tiene MCU 1.0.3 frente a 3.0.3 en
  desarrollo y no soporta OTA. Si sigue quedándose mudo, sustituir la unidad.
- **Verificación**: `RadarEvidenceCorrelationTest` (33), `IotSessionServiceTest`
  (60), `radar-scope.test.js` (46) y `RadarLiveDistanceTest` (19).

### F137 — Apagado de luz en salas con política radar

- **Motivo**: PROTO2 es una sala `STANDARD` con `presence_mode_override='radar_door'`
  y se entra con ficha/llave (sin estancia). La luz se encendía por F124, pero
  no se apagaba: `ExitActionService` exige estancia y la automatización del
  almacén solo aplica a `ALMACEN_BEBIDAS`.
- **Política**: `RadarRoomLightPolicy` decide `cancel_off` con `OPEN`/`PRESENT`
  y `schedule_off` con `ABSENT` (o `CLOSED` con sesión `ABSENT`) únicamente si
  hay un ciclo de puerta completado (`last_close_at >= last_open_at`). Sin ciclo
  no se apaga.
- **Persistencia**: migración aditiva `0152` (`iot_sessions.light_off_at`).
  `IotSessionService` programa/cancela el plazo en la misma transacción que el
  estado; `resolvePendingPresence()` también lo hace.
- **Ejecución**: `exit-scan` apaga al vencer si la sesión sigue `ABSENT` y limpia
  el plazo (`RADAR LIGHT OFF room=...`). El comando va por `SwitchService`
  (Zigbee2MQTT), best-effort. Sin Tuya ni polling.
- **Ámbito**: solo salas con `presence_mode_override` no vacío, excluyendo
  `ALMACEN_BEBIDAS` y `TIMBRADO`. El flujo hotelero con estancia no cambia.
- **Configuración**: `RADAR_ROOM_LIGHT_AUTOMATION` (def. true) y
  `RADAR_ROOM_LIGHT_OFF_DELAY_SECONDS` (def. 1, 0–10).
- **Verificación**: `RadarRoomLightPolicyTest` (14),
  `IotSessionServiceTest` (64, incluye F137) y BLOCK 105 del runner. Pendiente
  la prueba física en PROTO2 entrando/saliendo con ficha.

### F138 — Ocupación única STANDARD, radar DP1 y luz fiel

- **Ámbito**: todas las habitaciones `STANDARD` usan el mismo motor. No hay
  rama “hotelera” separada. `ALMACEN_BEBIDAS` y `TIMBRADO` no cambian.
- **Radar**: DP1 es la señal principal; DP9 es auxiliar y nunca crea ausencia.
  El alcance DP4 se sigue escribiendo, pero no se considera una valla física
  perfecta. Un DP9 exterior produce `RANGE_CHALLENGED`, no vacío.
- **Estados**: `VACANT_CONFIRMED`, `ACCESS_PENDING`, `DOOR_OPEN`,
  `ENTRY_VERIFY`, `OCCUPIED`, `EXIT_VERIFY`, `OCCUPANCY_UNCERTAIN`.
- **Reglas**: puerta abierta = umbral; presencia cancela OFF; ausencia sin ciclo
  de salida = incertidumbre y luz protegida; vacío solo con DP1 ABSENT auténtico,
  continuidad, ciclo y guarda. Silencio/gap/stale = incertidumbre.
- **Luz**: `light_desired` persistido; OFF solo desde `VACANT_CONFIRMED`;
  reintento acotado; `confirmed_off` exige telemetría posterior a la orden, un
  PUBACK es `published_off_unconfirmed`; la bombilla usa `switch_state` y, si
  falta o está obsoleta, `last_command` con `?`.
- **Persistencia**: migración `0153` (columnas de ocupación en `iot_sessions`) y
  `0154` (limpia `presence_mode_override` en STANDARD).
- **UI**: `occupancy` y `light` viajan en `/live` y SSE; el monigote usa el
  estado del servidor; se corrige el signo de `server_skew`; el GET de
  `/radar/wizard` es observador y la evaluación va por POST.
- **Recuperación**: `exit-scan` resuelve plazos STANDARD y ejecuta OFF tras
  revalidar; `ExitRuleEvaluator` solo cierra si la sesión está
  `VACANT_CONFIRMED`; `ExitActionService` no apaga en STANDARD.
- **Verificación**: `StandardOccupancyPolicyTest` (33),
  `StandardOccupancyEngineTest` (17), comprobación de integración real con
  restauración de BD y regresión pendiente del runner completo.

### F139 — Ingreso selectivo de sensores y ocupación v2 (RF-441…RF-448)

- **Motivo**: una sola sala generaba ~48.000 filas/día en `presence_events`
  (el 90 % republicaciones cacheadas). A 60 habitaciones serían ~4 GB/día y el
  disco se llenaría en semanas.
- **Ingreso**: `PresenceEventIngestPolicy` + `PresenceIngestGate` guardan solo
  transiciones y marcadores DP1 nuevos. Una trama cacheada refresca
  `iot_sessions.last_presence_event_at` (máx. cada
  `PRESENCE_FRESHNESS_REFRESH_SECONDS`) sin escribir fila. Una habitación vacía
  no genera filas.
- **Captura**: `bin/presence-capture.php --room=ID --seconds=N` guarda todo el
  flujo mientras dura una calibración o una prueba guionizada.
- **Retención**: `bin/presence-events-retention.php --report|--dry-run|--apply`
  y `cerraduras-presence-retention.timer` (diario). Borra por lotes solo ruido
  (`applied=0` y motivos de descarte), nunca transiciones.
- **Motor v2** (`STANDARD_OCCUPANCY_V2_ROOMS`, ids): el cierre abre una ventana
  de vigilancia en lugar de vaciar por silencio; la actividad de toda la ventana
  cuenta (incluida la DP9 positiva y la presencia retenida); un fantasma sin
  puerta no enciende; el vacío es reversible durante
  `STANDARD_V2_REVERT_WINDOW_SECONDS`; `UNCERTAIN` se resuelve por silencio
  prolongado. Por defecto la lista está vacía: sin ella, F138 sigue mandando.
- **Oficina**: sensor de puerta SNZB-04P `dev-zb-puerta` (IEEE
  `0x983268fffe99107b`) en el pack `DEVELOPMENT` y en el mapa DEV aislado
  (`/etc/cerraduras/zigbee-dev-map.json`). La polaridad se detecta con F95.
- **Diagnóstico**: `bin/occupancy-replay.php --file=… --room=… --policy=v1|v2`
  repite el algoritmo sobre el corpus exportado, sin tocar BD ni MQTT.
- **Consulta directa**: probada en oficina (2026-11-16). La orden
  `manuSpecificTuya.dataQuery` se entrega (`status=OK`) pero el radar **no
  responde**: solo emite DP 104. Con objetivo presente deja de emitir DP1 y DP9.
  Ver `docs/hardware/radar-query-test-f139.md`. No se usa para decidir.
- **Verificación**: units `PresenceEventIngestPolicyTest`,
  `PresenceCaptureWindowTest`, `StandardOccupancyV2Test`, `DeviceMapFileTest` y
  BLOCK 107. Prueba física en oficina pendiente.

### F139 (continuación) — Módulo único del radar y salida por fases

- **Algoritmo**: `docs/radar-algoritmo-f139.md` es la referencia. Buffer por tiempo
  (5 s), zona por DP9 nueva, niveles `none/weak/probable/confirmed/unknown`.
  `unknown` nunca es ausencia. Con ciclo de puerta se baja el umbral.
- **Estado compartido**: `RadarStateStore` (`api/run/radar-state/device-<id>.json`)
  con `flock` y escritura atómica. Se actualiza con cada trama y **no escribe en
  BD**; lo consumen motor, `/radar/live` y diagnóstico.
- **Ingreso**: solo se persiste DP1 nuevo, DP9 nueva, evento de puerta o ventana
  de captura. Una república cacheada no crea fila ni `UPDATE`. La salud sale del
  último fotograma, no de la BD.
- **Salida por fases**: `pending` (G=3 s) → `residual` (espera liberación) →
  `quiet` (Q corto 30 s / largo 180 s / degradado 20 min) → `VACANT_CONFIRMED`.
  `M=3 min` sin liberar pasa a «ocupado, salida sin confirmar» y **no vacía**.
- **Acceso**: credencial aceptada → `ACCESS_PENDING` con validez propia (600 s);
  T_entry se cuenta desde el cierre, no desde el escaneo.
- **Puerta no fiable**: credencial sin evento de puerta o puerta abierta horas.
  Con puerta no fiable la calma es de 20 min y de noche no se vacía por silencio.
- **Radar Studio**: `/radar/live` expone `assessment`, la misma evaluación que el
  motor. La captura se activa por sala (`bin/presence-capture.php`).
- **Retención**: `bin/presence-events-retention.php` purga por defecto solo
  `noop`/`heartbeat_noop` con retención de 2 días.
- **Verificación**: `RadarModuleTest`, `StandardOccupancyV2Test`,
  `PresenceCaptureWindowTest`, `DeviceMapFileTest` y BLOCK 107.

### F139.1 — Radar autoritativo y ocupación autónoma

- **Autoridad**: `RadarStateStore` manda en señal, salud, perfil y revisión;
  `iot_sessions` en ocupación, deadlines y luz. `/live`, SSE y `/radar/live`
  comparten el mismo bloque `radar`.
- **Store v2**: lock por dispositivo, `event_at_ms` vs `received_at_ms`, rechazo
  de tramas antiguas, cambio de perfil sin perder DP1.
- **Señal**: `RadarOccupancySignal` (confirmed/probable→PRESENT, weak→UNKNOWN,
  none+ok→ABSENT, salud no fiable→UNKNOWN). DP9 exterior nunca vacía.
- **Acceso**: credencial aceptada → `ACCESS_PENDING` inmediato; expira por
  `exit-scan`. M no vacía; un ABSENT posterior reanuda la calma. La puerta
  abierta demasiado tiempo se revisa sola.
- **Flags**: `F139_RADAR_AUTHORITY_ENABLED`, `F139_RADAR_AUTHORITY_ROOMS`,
  `F139_RADAR_AUTHORITY_MODE=off|shadow|enforce`. Rollback con `MODE=off`.
- **Verificación**: `RadarModuleTest`, `RadarOccupancySignalTest`,
  `PolicyNoWarningsTest`, `StandardOccupancyV2Test`, replay
  `--radar-chain=1` y BLOCK 107 ampliado.

### F140 — Buffer de detección y eco fuera de alcance en Radar Studio

- **Tira del buffer**: `/sensores` → Radar Studio pinta los 5 s reales del
  algoritmo (`RADAR_WINDOW_SECONDS`): verde = `PRESENT`, rojo = `ABSENT`, gris
  = sin datos (antes de la primera evidencia o tras la frescura). Se desliza
  cada 250 ms en el cliente con `server_ts`; no pide datos extra.
- **% de presencia**: `presenceFraction` de la ventana, con los umbrales
  `RADAR_PROBABLE_FRACTION`, `RADAR_STRONG_FRACTION` y el 5 % del ciclo de
  puerta. Son los mismos que usa el motor (`RadarConfig`), así que la pantalla
  no puede contradecirlo.
- **Nivel y motivos**: `confirmed/probable/weak/none/unknown` y los códigos del
  assessor traducidos a texto.
- **Eco fuera de alcance**: última DP9 positiva `border`/`outside` de la
  configuración vigente con edad ≤ `RADAR_DISTANCE_MAX_AGE_SECONDS`; muestra
  la distancia, el exceso y la antigüedad, y un anillo discontinuo en el
  croquis. Es diagnóstico: no crea presencia ni ausencia (los `0.000` se
  descartan, F110).
- **Contrato**: bloque aditivo `buffer` en `/dashboard-api/sensores/v2/radar/live`
  y en el SSE `live`. `buffer.now` y `out_of_range.age_s` quedan fuera del hash
  del SSE para no emitir un evento cada 500 ms.
- **Clases**: `RadarBufferView` (pura), `RadarStateStore::bufferView()` (sin
  escrituras), `RadarEvidenceBuffer::windowTimeline()/distanceSamplesInWindow()/
  latestOutOfRange()`, y en el cliente `RadarScope.bufferModel/outOfRangeModel`.
- **Límite físico**: solo se ve lo que el radar publica; más allá del alcance
  algunos firmwares no emiten DP9 y con objetivo presente el MCU 1.0.3 puede
  dejar de publicar DP1/DP9.
- **Verificación**: `RadarEvidenceBufferTimelineTest` (27),
  `RadarBufferViewTest` (56), `radar-scope.test.js` (75) y BLOCK 108. Sin
  migración, sin endpoint nuevo, sin Tuya y sin pollers.

### F142 — Varios modelos de radar con un único algoritmo (RF-469…RF-480)

- **Motivo**: convivían radares con peculiaridades distintas. El ZY-M100-S_2
  publica `radar_sensitivity` y sus marcadores llegan por un conversor externo;
  el WZ-M100 (Wenzhi) publica `sensitivity`, usa otros datapoints para retardo
  y fading y no tenía conversor. El código asumía un único modelo.
- **Principio**: el algoritmo de detección es **uno**. Solo cambian los
  adaptadores (nombres, límites, rejilla) y los rasgos del hardware.
- **Catálogo**: `api/config/radar-models.json` con `zy-m100`, `wz-m100` y
  `generic-dp1`. `RadarModelRegistry` lo carga (con catálogo mínimo embebido si
  el fichero falla).
- **Identificación en la primera conexión**: `RadarProfileResolver` resuelve por
  identidad Zigbee (`manufacturer` + `model_id`); si varias variantes comparten
  identidad usa la más conservadora (`provisional`); un modelo desconocido cae
  en `generic-dp1` (`unsupported`). La caracterización (≥20 episodios DP1)
  afina la variante. `RadarIdentification` lo persiste en
  `devices.meta_json.radar_profile` y **nunca bloquea la ingesta**. Sin
  identidad publicada no se adivina el modelo.
- **Alta**: `php api/bin/radar-provision.php --room=<code> --ieee=<0x…>
  [--mqtt-profile=dev] [--profile=<id>] [--apply]` lee la identidad real de
  `zigbee2mqtt/bridge/devices`, crea/actualiza el dispositivo y escribe
  `radar_model` en el mapa. No crea packs ni reinicia servicios.
- **Entrada**: el mapper traduce los nombres del fabricante al vocabulario del
  sistema; los ajustes propios (`interval_time`) van en `meta.settings_extra`.
- **Salida**: `normalizeCommands($input, $model)` ajusta a la rejilla del
  modelo y `toDevicePayload()` traduce al nombre del fabricante. La lista de
  claves publicables de `publish-json.js` sale del catálogo.
- **Rasgos**: `RadarTraits` (fiabilidad de la distancia, tolerancia, frescura,
  respaldo DP1, cadencia, quirks). `RadarConfig` y `RadarProfile` los usan como
  valor por defecto; el entorno sigue mandando.
- **Contrato aditivo**: `profile` y `dp_caps` en `/radar/live` y `/radar/scope`;
  los sliders del panel se ajustan con esos límites.
- **Conversores**: `docs/zigbee2mqtt/external_converters/wz-m100-evidence.js`
  emite los mismos marcadores `p1`/`v1` que el del ZY. El del ZY **no se toca**.
  Test de paridad obligatorio.
- **Garantía**: `RadarModelAgnosticDomainTest` falla si el dominio menciona un
  modelo, un fabricante o un datapoint.
- **Sin Tuya ni pollers. Sin migración**: todo va en `meta_json` y en datos.
- **Verificación**: units F142, `radar-converters-parity.test.js`, BLOCK F142 y
  regresión completa. En vivo: WZ-M100 de oficina `identified`, marcadores
  nuevos, `apply` confirmado por push (`sensitivity`, alcance, fading) y
  PROTO2 conservando su perfil `zy-m100` con los mismos valores de siempre.
- **Pendiente**: prueba física (calibración guiada y ocupación) con el WZ-M100;
  `mcuVersionRequest` para distinguir variantes del ZY (hoy comparten identidad).


### F143 — Ocupaciones físicas por habitación (RF-481…RF-500)

- **Modelo**: `room_occupations`, `room_occupation_participants` y
  `room_occupation_events` (migración `0159`). `hotel_camera_events` añade
  `occupation_id`, `occupation_event_id` y el tipo `MOVEMENT`.
- **Regla**: una ocupación es un episodio físico continuo; una estancia puede
  contener varias. Empieza por credencial aceptada o por sensores, admite varios
  participantes y entradas, y solo termina con vacío confirmado o cierre manual.
- **Integración**: QR de estancia, QR de llave, ficha NFC y QR maestro abren o
  reutilizan la ocupación antes de abrir la cerradura. El motor STANDARD registra
  movimientos de puerta, presencia y verificación de salida. `exit-scan` vence
  las entradas pendientes y `RoomResetService` cierra manualmente.
- **Vídeo**: cada evento se correlaciona con su evento de cámara F141; el
  grabador reutiliza clips y añade `MOVEMENT`. Los eventos anteriores sin
  `occupation_id` se muestran como "sin agrupar".
- **UI**: botón **👥 Ocupaciones** en `/panel → Habitaciones`; **emergente a
  pantalla completa** (no la capa lateral) con ancho completo, abiertas primero,
  filtros de hoy/7/30/personalizado, estados, origen y "solo con vídeo"; cada
  fila se expande inline con cronología y reproductores; en móvil la tabla se
  convierte en tarjetas apiladas. Se cierra con ✕ o `Esc` y bloquea el scroll
  de fondo.
- **Límites**: máximo una ocupación activa por sala (restricción de BD),
  idempotencia por `source_key`, escritura best-effort y sin Tuya ni polling.
- **Verificación**: units F143, BLOCK 110, smoke funcional con dos credenciales,
  movimiento, vacío y reentrada.
- **F143.2 (regresión)**: los bloques que validan credenciales (F38, F96, F113,
  F123, F131, F99) usan pack+sala+RPI sintéticos y `purge_synthetic_room` limpia
  todo al terminar. Antes el RPI se resolvía con `LIMIT 1` y caía en PROTO2:
  cada regresión dejaba ocupaciones y clips vacíos en una habitación real.

### F143.3 — División histórica y cierre seguro de incertidumbre (RF-540…RF-545)

- **División**: `bin/occupation-split-backfill.php --occupation=ID --cut=...`
  (dry-run por defecto; `--apply` escribe). `OccupationBackfillPlanner` reparte
  eventos, participantes y eventos de cámara; no inventa sensores. Añade un
  `MANUAL_CLOSE` con evidencia, snapshot en `api/run/` y validación
  transaccional.
- **Incertidumbre**: `OCCUPANCY_UNCERTAIN` no se cierra por silencio puro. Solo
  con un ciclo de puerta real posterior, sin actividad después del cierre y con
  salud fiable. Misma regla en v1 y v2.
- **Ventana**: el vínculo del ciclo de salida usa
  `max(STANDARD_EXIT_CYCLE_MAX_SECONDS, STANDARD_V2_EXIT_WATCH_SECONDS)`
  (90 s día / 180 s noche), no 30 s.
- **Salud**: `exit-scan` selecciona la incertidumbre con ciclo y
  `resolveStandardDeadlines()` lee la salud del `RadarStateStore` para cualquier
  sala con radar, no solo las de F139.1.
- **Verificación**: `OccupationBackfillPlannerTest` (25), ampliaciones de
  `StandardOccupancyPolicyTest` (40), `StandardOccupancyV2Test` (80),
  `StandardOccupancyEngineTest` (34) y el replay del corpus de PROTO2 (v1 pasa
  de 0 a 1 vacío y `exit-scan` resuelve las incertidumbres con ciclo de puerta
  posterior).


### F142.1 — Huella canónica y consistencia DP1/DP9 (RF-501…RF-510)

- **Bug corregido**: `RadarProfile` calculaba SHA-1 de 32 caracteres y
  `RadarDistanceReport` SHA-256 de 64; el buffer comparaba ambas y descartaba
  todas las DP9 como "otra configuración". Radar Studio ocultaba ecos que el
  scope sí veía.
- **Huella única**: `RadarConfigurationFingerprint` (5 campos canónicos, orden
  fijo, 3 decimales, `sha256-v1`). `RadarDistanceReport` y `RadarProfile`
  delegan; el dominio no vuelve a implementar el hash (guardia del runner).
- **Snapshot v3**: una clave `legacy_sha1` se archiva en
  `diagnostics.legacy_config_key`, se invalidan solo las DP9 y se conservan
  DP1, salud, revisión e intervalos. La primera trama con ajustes adopta la
  huella nueva (`migrated_on_fresh_frame`). La lectura no reescribe el fichero.
- **Orden corregido**: `RadarFrameInterpreter` emite `settings` antes de
  `distance`; antes la primera DP9 de un perfil nuevo se borraba al aplicar el
  cambio de configuración.
- **Política**: `RadarDistanceConsistencyPolicy` exige salud `ok`, DP1
  `PRESENT`, ≥5 DP9 de la misma huella, ≥8 s de ventana, ≥80 % fuera de
  `maximum_range + tolerance` y ausencia de lectura interior en los últimos 3 s.
- **Seguridad**: una contradicción aplicada produce `UNKNOWN`, **nunca**
  `ABSENT`: no ocupa una sala vacía, no vacía una ocupada ni apaga la luz.
- **Modos**: `RADAR_DISTANCE_CONSISTENCY_MODE=off|shadow|enforce` (defecto
  `shadow`). `enforce` requiere la sala en la allowlist de F139.1 **y** la
  autoridad del radar en `enforce`; si no, degrada a `shadow`.
- **Rasgos**: `distance.distance_consistency` en `radar-models.json`; activo
  solo en el modelo con evidencia (WZ), desactivado en ZY y genérico. El store
  persiste los rasgos para que ingesta, motor y paneles evalúen lo mismo.
- **UI**: `buffer.consistency` + `#consistencyBox` en `/sensores` con estado,
  contadores `exteriores/total`, porcentaje y texto de observación vs
  aplicación. `radar.signal` es la señal real; `radar.would_signal` la hipótesis.
- **Health**: `checks.radar_authority.distance_consistency`
  (`requested_mode`, `rooms`, `enforce_rooms`) y `mode` +
  `distance_consistency.status` por snapshot.
- **Verificación**: `php tests/Unit/RadarConfigurationFingerprintTest.php`,
  `RadarStateMigrationTest`, `RadarDistanceConsistencyPolicyTest`,
  `RadarDistanceConsistencyControlTest`,
  `RadarDistanceConsistencyContractTest`, `RadarOccupancySignalTest`,
  `RadarBufferViewTest`, `RadarModelAgnosticDomainTest`,
  `node tests/Unit/radar-scope.test.js` y el bloque F142.1 del runner.
- **Pendiente**: regresión completa, despliegue en `shadow`, batería física con
  la puerta cerrada y activación `enforce` de la sala 201 con rollback probado.
- **Operación**: `docs/ops-radar-modelos.md` §«Consistencia DP1/DP9 (F142.1)».

### F142.2 — Barrera de alcance en habitaciones STANDARD (RF-511…RF-516)

- **Motivo**: en DEVELOPMENTROOM (sala 201, `STANDARD`, WZ-M100) con
  `maximum_range=1.5 m` el radar publicaba `PRESENT` con DP9 de 2,4–5,1 m y el
  sistema lo acreditaba como presencia. El radar **no aplica el límite de
  alcance en su firmware**: sigue detectando más allá (mismo comportamiento
  documentado del ZY-M100 en `docs/radar-algoritmo-f139.md` §1.4).
- **Causa raíz**: la barrera de alcance F130/F133 (que convierte un `PRESENT`
  fuera de alcance en `ABSENT`) solo se ejecutaba en el flujo de salas
  especiales. El motor F138 de las habitaciones `STANDARD` salía antes y la
  saltaba; `presence_decision.range_gate` llegaba `null` y la única protección
  era F142.1 en `shadow` (no gobernaba).
- **Corrección**: `IotSessionService::applyStandardRangeGate()` evalúa la misma
  evidencia de episodio (DP9 de esta trama o de otra del mismo episodio, misma
  configuración) antes de `StandardOccupancyEngine::apply()`. Un `PRESENT`
  fuera de alcance se procesa como `ABSENT` y queda auditado en
  `meta.range_gate`; el motor lo respeta aunque F139.1 esté en `enforce`.
- **Valor efectivo único**: `RadarOperationalRangeDecision::effectivePresence()`
  es la función pura compartida por ambos motores.
- **Panel**: el banner de Radar Studio sigue mostrando la señal cruda del sensor
  (es verdad que detecta) y dice **«El radar ve un objetivo · FUERA DE LA ZONA ·
  3,21 m (zona 1,50 m)»**; el badge operativo muestra **FUERA DE ALCANCE** con el
  eco bruto conservado. `presence_decision` publica `range_gate`, `range_status`
  y `converted_from`, y el resolutor de plazos los **conserva** entre
  resoluciones (antes los borraba cada 3 s).
- **Configuración**: `RADAR_DISTANCE_CONSISTENCY_MODE=enforce` en la sala 201
  (requiere `F139_RADAR_AUTHORITY_*` con la sala en la allowlist). Rollback:
  `shadow` u `off` no revierten la barrera F130, que ya era el comportamiento
  de las salas especiales.
- **Sin migración, sin Tuya y sin pollers nuevos.**
- **Verificación**: `RadarOperationalRangeDecisionTest` (43),
  `StandardOccupancyEngineTest` (30), `RadarDistanceConsistencyPolicyTest`,
  `RadarOccupancySignalTest`, `StandardOccupancyV2Test` y
  `node tests/Unit/radar-scope.test.js` (94).
- **Regresión**: 1798 passed, 4 failed, 15 skipped. Los 4 fallos
  (`F42: consolidación de entrada` ×2 y `A2 trigger: anomaly` ×2) ya aparecían
  en corridas anteriores y no tocan esta ruta.
- **Prueba de campo**: el 2026-11-17 la sala 201 convirtió ecos de 2,4–5,1 m en
  `ABSENT` (`presence_state=ABSENT`) con la puerta abierta y `range_gate`
  publicado en `/radar/live`; falta repetir con la puerta cerrada y con una
  persona dentro a menos de 1,50 m.

### F142.3 — Autoridad de la DP9 sobre el buffer DP1 (RF-517…RF-524)

- **Motivo**: en la sala 201 el radar WZ-M100 publicaba un eco cada 1–3 s
  (media 3,6 s, 97 % de intervalos ≤ 5 s) mientras Radar Studio seguía
  mostrando «TE DETECTA» en verde con la distancia a 4,5 m y el alcance en
  1,5 m. La capa operativa ya convertía ese `PRESENT` en `ABSENT` (F142.2 y
  F142.1), pero el buffer —y por tanto la pantalla— no.
- **Diseño**: el algoritmo sigue siendo el del buffer DP1. La DP9 solo manda
  cuando el **modelo** declara que su distancia es fiable y frecuente
  (`distance.consistency.authority = "absent"`). Hoy solo el `wz-m100`.
  El `zy-m100` y el `generic-dp1` conservan `unknown` (F142.1).
- **Regla**: con salud `ok`, DP1 presente, ≥ 80 % de ecos fuera de
  `maximum_range + tolerance`, sin lectura interior en `inside_grace_s` y con
  la **mediana** de los últimos `median_samples` (def. 5) ecos también fuera,
  la señal operativa pasa a `ABSENT` (`reasons`: `median_outside`,
  `authority_absent`). Si la mediana está dentro, se queda en `UNKNOWN`
  (`median_guard`): un pico aislado no vacía una habitación.
- **Assessor**: el nivel pasa a `none` conservando `zone` y el eco bruto, con
  los motivos `distance_outside_authoritative` y `radar_detects_outside_zone`.
- **Señal**: `RadarOccupancySignal` sustituye DP1 por la señal de la política
  (`UNKNOWN` o `ABSENT`) en `fromAssessment()` y en `fromArray()`. El motor
  STANDARD trata esa ausencia sin ciclo de salida como incertidumbre y mantiene
  la luz protegida (F138).
- **UI**: el banner de Radar Studio muestra **«DETECTA FUERA DE ZONA»** en
  ámbar en lugar de «TE DETECTA» en verde; la tarjeta de consistencia añade la
  mediana, la autoridad y el texto «la presencia cuenta como AUSENCIA».
- **Catálogo**: `authority` validado (`unknown|absent`; una errata cae en
  `unknown`) y `median_samples` acotado a 3–9.
- **Rollback**: quitar `authority` del catálogo o `RADAR_DISTANCE_CONSISTENCY_MODE=shadow`.
- **Sin migración, sin Tuya y sin pollers nuevos.**
- **Verificación**: `php tests/Unit/RadarDp9AuthorityTest.php` (39),
  `node tests/Unit/radar-scope.test.js` (105) y el bloque F142.3 del runner.
  Regresión completa: **1814 passed, 4 failed, 15 skipped**; los 4 fallos son
  los ambientales ya conocidos (A2 trigger ×2 y F42 consolidación ×2).
- **Despliegue**: los workers `cerraduras-zigbee-spool{,-dev}` guardan el
  catálogo en memoria; tras cambiar `radar-models.json` hay que
  `systemctl restart cerraduras-zigbee-spool cerraduras-zigbee-spool-dev`.
  Verificado en la sala 201: `authority: absent`, `level: none`,
  `effective_signal: ABSENT` con mediana 4,77 m fuera de la zona de 1,50 m.
- **Corrección (F142.3.1)**: una presencia ya efectiva se quedaba congelada si
  el marcador DP9 repetido coincidía con el del episodio: se devolvía
  `presence_already_effective` sin mirar la distancia. Ahora la DP9 de la trama
  se juzga primero y un eco fuera del máximo vigente convierte la presencia en
  ausencia aunque el marcador ya se hubiera usado (p. ej. tras recalibrar el
  alcance a la baja). Índice `idx_radar_distance_room_marker` (migración
  `0162`) para la consulta por marcador. Regresión completa:
  **1815 passed, 4 failed, 15 skipped** (los mismos 4 ambientales de siempre:
  A2 trigger ×2 y F42 consolidación ×2).
- **Pendiente**: prueba física (persona a < 1,5 m durante 60 s y a 2–4 m
  durante 60 s, con la puerta cerrada).

### F144 — Pack grabado en el firmware del ESP (RF-525…RF-530)

- **Macro obligatoria**: `INSTALLATION_PACK` no tiene valor por defecto; el
  sketch falla al compilar si falta. `flash-variant.sh` exige `--pack=HOTEL1` y
  la inyecta con `compiler.cpp.extra_flags`, verificando que el binario la
  contiene antes de flashear.
- **AP**: `Cerraduras-<PACK>-<chip_id>` (máx. 32 caracteres), también en el
  banner y la pegatina de serie. Varios ESP en provisioning se distinguen por
  pack y chip.
- **Contrato**: el anuncio de fábrica envía `declared_pack`,
  `firmware_variant` y `firmware_version`; el heartbeat envía
  `installation_pack`. El servidor los persiste en `factory_devices` y en
  `devices.meta_json.installation_pack`.
- **Reclamación**: el pack declarado es informativo. Si el operador elige otro,
  la API responde `409 declared_pack_mismatch` salvo
  `confirm_pack_mismatch=true`; ambos valores quedan auditados.
- **Migración**: `0161_firmware_declared_pack.sql` (4 columnas aditivas).
- **Versiones**: `CERRADURA 2.9-ota`; `IMAN` 2.7-ota. PROTO2 no se
  toca.
- **Verificación**: `FirmwarePackDeclarationTest`, `EspVariantTest`,
  `FirmwareOtaTest`, `F116RemoteOpenTest` y compilación real con
  `--pack=HOTEL1`.
- **Estado físico**: el ESP `4423d19fc114` está flasheado con `CERRADURA 2.8-ota`
  y `--pack=HOTEL1`; el AP arranca como `Cerraduras-HOTEL1-4423d19fc114`.
- **Pendiente**: provisioning WiFi, reclamación al pack HOTEL1 y verificación de
  heartbeat. **No publicar este binario como release OTA**: lleva un pack
  concreto; un OTA lo impondría a otras placas.
- **OTA**: hasta que exista una release por pack, las placas con pack no deben
  actualizarse por OTA con el catálogo genérico.


### F149 — Plano 3D en vivo del hotel «Vía Valentia» (fase 0)

- **Objetivo**: plano 3D en vivo de las 3 plantas (201–220, 301–320, 401–420),
  embebido en `/panel#ro` (sustituye «Mapa en vivo») y en `/viavalentia` detrás
  del login de patrón. Monigote, puerta, luz y ocupación como en `/dashboard`,
  control de luz/cerradura, directo de cámara y editor de posiciones.
- **Spec**: `.specs/specs/{requirements,design,contracts,tasks}.md`, sección
  «Fase 149» (RF-571…RF-587, TSK-F149-01…54).
- **Verificación**: `bash api/bin/verify-f149.sh --phase=N` (acumulativa; se
  detiene en la primera fase con fallo) y `bash tools/spec-trace-check.sh F149`.
  El log va a `api/logs/verify-f149.log`.
- **Línea base**: `tools/map3d-e2e/baseline/f149-runner-baseline.txt`
  (1837 passed, 7 failed ambientales, 18 skipped). La fase final exige 0 fallos
  nuevos.
- **E2E**: `tools/map3d-e2e` (Playwright 1.55 + Chromium headless, SwiftShader).
- **Sin migración, sin cambios en la API y sin tocar puertos ni `ufw`.**


### F149 — Plano 3D en vivo del hotel «Vía Valentia»

**Objetivo**: gemelo digital del hotel en el panel (`/panel#ro` → iframe) y en
`/viavalentia` tras el login de patrón. Sustituye la tarjeta «Mapa en vivo».

**Datos (fase 1-2)**
- Migración `0164_hotel_map.sql`: `rooms.floor`, `map_layouts`,
  `map_slot_assignments`, `map_assignment_history` y
  `hotel_camera_rooms.coverage`.
- `api/config/map/viavalentia.v1.json`: 3 plantas iguales (2 lobby, 3 y 4 con
  atrio), 20 posiciones de habitación, 5 de cámara con su cobertura y mobiliario.
- `bin/viavalentia-seed.php` (`--dry-run|--apply|--rollback`): 60 salas
  STANDARD sin pack, 75 asignaciones y 105 vínculos de cámara. Nunca borra ni
  renombra; los vínculos `manual` previos se conservan.
- KPIs: `RoomKpiScope` excluye las salas sin pack y las cuenta como
  `rooms_no_devices` (panel y analítica).

**Estado en vivo (fase 3, 7)**
- `MapRoomViewBuilder`: vista por lote (sin N+1) que reutiliza
  `ExitRuleEvaluator`, `KeyEpisodePolicy`, `RadarFreshness` y el criterio de luz
  de F148; `NO_DEVICES` es un estado propio.
- `GET /api/v1/map/state` con ETag/304 y `GET /api/v1/map/event-stream` (un SSE
  agregado con `MapStreamGate`: 3 streams, 503 con `Retry-After`, slot liberado
  a los 25 s o al morir el proceso).
- Cliente: SSE con caída automática a polling con ETag, pausa con la pestaña
  oculta. La tabla de estados (`assets/dashboard-states.js`) es **compartida**
  con `/dashboard`; `room-visual.js` decide puerta, luz, anillo, monigote y
  cuentas atrás con las mismas reglas.

**Edición (fase 4, 10)**
- `PUT /api/v1/map/layouts/{code}/assignments` con revisión optimista
  (`409 revision_conflict`), validación de tipo (`slot_kind_mismatch`),
  duplicados y auditoría en `map_assignment_history`.
- `GET …/inventory` y `POST …/camera-links/sync` (dry-run por defecto; **nunca
  borra**, informa de los vínculos que sobran).
- Editor visual: posiciones + bandeja, arrastrar o «Asignar», borrador con
  deshacer/rehacer y publicación que conserva el borrador ante un 409.

**Acceso (fase 5)**
- Gate propio `viavalentia-gate` (copia versionada en `ops/viavalentia-gate`)
  en `127.0.0.1:8096`, con el **mismo patrón que yanoloves** y `vv_session`
  propio. Añade `X-VV-Gate-Token` (secreto 0600) que PHP exige: `:8080` directo
  responde 403.
- `/viavalentia` emite `map_session` (HMAC 12 h, `HttpOnly`, `Secure`,
  `SameSite=Strict`, claim CSRF). `/panel/map-frame` usa la sesión CRM y no
  muestra el patrón. Las escrituras exigen `X-CSRF`.
- **No se abrió ni cerró ningún puerto**; `ufw` intacto.

**3D (fase 6, 8, 9)**
- Three.js 0.187 vendorizado con sumas (`public/assets/vendor/three/`).
- Maqueta: muros cortados con huecos, núcleo con 2 ascensores, servicio,
  atrio con barandilla en 3-4, móviles sin sombra y 60 rótulos.
- Habitación = linterna de vidrio con **abanico de luz bajo la puerta**, anillo
  de ocupación, chincheta de anomalía y tarjeta de reserva; la puerta gira solo
  con el sensor y el monigote sigue las 7 posiciones del dashboard.
- Control: menú en arco, abrir manteniendo 1,2 s con `Idempotency-Key` (el
  evento queda con origen `map`), luz optimista, ficha lateral, ocupaciones F143
  y directo MJPEG que se corta al cerrar.
- Navegación: ascensor con botonera y alertas, búsqueda Ctrl+K, filtros que
  atenúan, minimapa, teclado completo, `?room=`, y **axe sin violaciones
  graves**.

**Panel (fase 11)**
- `/panel#ro` monta un iframe persistente **fuera de `x-html`** (los refrescos
  de 20 s no lo recrean), sin patrón, y abre el cajón de la sala desde el plano.

**Verificación**: `bash api/bin/verify-f149.sh --all` (fases 0–11, acumulativa)
y la regresión `bash api/bin/run-tests.sh`. E2E con `tools/map3d-e2e`
(Playwright + Chromium): smoke, acceso, maqueta, estado, simulación real,
control, navegación/axe, editor y panel. Guía en `docs/ops-viavalentia.md`.

### F149.1 — Rediseño corporativo, navegación estable, ascensor, cámaras y demo 320

- **Identidad**: fondo con la fachada real (`assets/viavalentia/media/fachada.webp`,
  local, sin hotlink), velos marfil, cabecera editorial y paleta cálida. Canvas
  transparente (alpha 0, sin `scene.background`) para que la foto se vea bajo la maqueta.
- **Plantas**: las tres se construyen una vez con materiales reales y `y=0`; el viaje
  vertical es solo animación. Se elimina la clonación translúcida de materiales (causa de
  que la planta destino se viera vacía) y la linterna duplicada.
- **Cámara**: `model/rig-policy.js` fija el polar, acota el zoom (16–54) y desactiva el
  paneo; el centrado conserva el azimut. OrbitControls sigue con damping y `settle`.
- **Navegación**: solo ascensor. Se eliminan `P2/P3/P4`, el minimapa y `PgUp/PgDn`.
  Búsqueda y filtros viven en el panel `Explorar habitaciones` (bandeja inferior en móvil).
- **Ascensor**: cabina boutique (puertas, madera, latón, display ámbar) y secuencia
  cerrar → viajar → llegar → abrir. `Esc` salta esperas decorativas; movimiento reducido
  acorta el viaje.
- **Cámaras**: `model/camera-map.js` resuelve canal (`hotel-realm-chN` → `CH nn`) y
  `hotel_camera_id` por planta+slot. C3 lleva `target` explícito al ascensor (validado en
  PHP y JS). El picking usa `userData.pick` y el visor abre `/almacen-live?hc=<id>`; sin
  asignación no hay stream.
- **Demo**: `?demo=320` superpone una vista ocupada/iluminada/operable con ejecutor local
  (`ui/demo-actions.js`, sin `fetch`). Cero `POST/PUT/PATCH/DELETE`; requiere asignación
  real de la 320. Distintivo permanente y aviso en la ficha.
- **Sin migración, sin endpoints nuevos, sin Tuya y sin pollers.**
- **Verificación**: `bash api/bin/verify-f149.sh --all` (fases 0–19),
  `bash tools/spec-trace-check.sh F149.1`, units `floor-transition`, `camera-map`,
  `demo-room`, `rig-policy`, `nav`, `map-template`, `map-geometry` y suites Playwright
  `corporate-ui`, `floor-lifecycle`, `camera-map`, `demo-320` (además de las de F149).
- **Estado verificado (2026-11-24)**: `verify-f149.sh --all` → fases 0–19 en verde;
  regresión **2034 passed / 9 failed / 17 skipped**. Los 9 fallos son de F150/F150.1
  (ingress con `setInterval`, timer de retención en `stop-all.sh`) y del estado de
  antenas de F147 (`HOTEL1` ya tiene antena), ajenos al plano; detalle en
  `tools/map3d-e2e/baseline/f149-1-runner-baseline.txt`.

### F149.2 — Mejoras de uso del plano (Vía Valentia)

- **Habitaciones:** el volumen usa vidrio tintado más opaco (0,55–0,75) y una arista
  `EdgesGeometry` con color por estado; deja de confundirse con el fondo y el yeso.
- **Cámaras:** el cono se orienta con `setFromUnitVectors((0,1,0), -dir)` — base ancha
  en el sentido de la mirada, punta en el domo —, sube a opacidad 0,34 con arista y es
  clicable; la esfera de clic pasa a 0,62 m y la etiqueta `CH nn` abre el directo.
- **Selección:** `interaction.openRoom()` abre ficha y menú en el mismo clic sobre el
  volumen, el número (`data-vv-room`) o la puerta. Un hueco sin sala asignada usa
  `sheet.renderUnassigned()` (datos «—») y el menú con las 4 acciones desactivadas.
  «Info» resalta la ficha abierta en vez de recargarla.
- **Ascensor:** cabina, display y botonera rotulan 2/3/4; no queda «PB».
- **Tamaño:** `VVRigPolicy.fitDistance(dims, aspect)` encuadra según el visor
  (`fitPadding` 0,88, zoom mínimo 12); en escritorio cabecera 78 px y panel 312 px; en
  móvil escena a sangre y cabecera 60/54 px (≥ 88 % de alto).
- **Sin migración, sin endpoints, sin Tuya y sin polling.** Verificación: fase 20 de
  `verify-f149.sh`, `tools/spec-trace-check.sh F149.2`, units `interaction`/`rig-policy`
  y `tools/map3d-e2e/plan-interaction.spec.js`.

### F149.3 — Orientación real del plano: habitaciones y cámaras

- **Motivo:** la plantilla `config/map/viavalentia.v1.json` estaba espejada en Z
  respecto al croquis del hotel. En las tres plantas la 201 se dibujaba donde va la
  220 (y así la 202 con la 219, hasta la 220 con la 201); además, los pares de
  cámaras `C1/C2` y `C4/C5` llevaban el canal contrario (`CH 01` donde está la
  `CH 02`, y lo mismo con la 04 y la 05).
- **Habitaciones:** el sufijo de cada hueco se invierte (`H01`→`20`, `H20`→`01`). La
  geometría, los muros y las puertas no cambian: solo qué número ocupa cada posición.
  La correspondencia es `NNN` → `H(21−NN)`.
- **Cámaras:** se intercambian los canales de `C1↔C2` y `C4↔C5` en cada planta; `C3`
  (centro) no cambia. Plantas 3 y 4, que ya tenían los canales mezclados, quedan
  `C1=ch6`/`C2=ch7` y `C1=ch12`/`C2=ch11`, con `C4=ch8`/`C5=ch10` y
  `C4=ch15`/`C5=ch13`.
- **Datos:** `bin/viavalentia-orientation-fix.php` recoloca las 60 asignaciones de
  sala, intercambia las cámaras, recalcula los vínculos cámara→sala (nunca borra los
  `manual`), actualiza la nota de cada sala y el hash de la plantilla del layout.
  Dry-run por defecto, `--apply`, `--floors=`, `--rollback=<lote>`; deja el lote en
  `api/run/`. Es idempotente.
- **Sin migración, sin endpoints, sin Tuya y sin pollers.** Verificación:
  `php api/tests/Unit/MapOrientationTest.php` (14), `MapTemplateValidatorTest`,
  `map-template.test.js`, fase 21 de `verify-f149.sh`.

### F151 — Pinout definitivo de la base R35D-B

- **Motivo**: el desarrollador de hardware fijó los pines definitivos y dos no
  coincidían con el firmware: la dirección del lector pasa de GPIO7 a **GPIO16**
  y el pulsador de GPIO9 a **GPIO21**. LED rojo GPIO1, LED verde GPIO2, UART1
  RX GPIO18 / TX GPIO17 y cerradura GPIO15 activo-alto no cambian.
- **Arranque**: `R35D_DIR_PIN` se configura como salida LOW al inicio de
  `setup()`, antes de Serial/WiFi, para que el transceptor quede en lectura y
  no flote.
- **Pulsador**: se mantiene `INPUT_PULLUP` (LOW = pulsado). Pendiente de
  confirmar en banco que GPIO21 cierra a GND; si no, invertir la lectura.
- **Versiones**: `CERRADURA 2.9-ota` e `IMAN 2.7-ota`.
- **Despliegue OTA (2026-11-24)**: el ESP de HOTEL1 (`4423d19fc114`, device
  1685) pasó de `2.8-ota-r2` a `2.9-ota` por OTA en ~45 s (operación 14,
  `COMPLETED`) y mantiene heartbeat y `installation_pack=HOTEL1`.
  El binario se publicó como release **no listada** (`published=0`, release 7)
  y la operación se creó solo para ese dispositivo: HOTEL2/3/4 y el resto de
  `CERRADURA` no ven esa release. **Pendiente la prueba física de QR y del
  pulsador GPIO21**; el OTA solo demuestra que el firmware arranca y conecta.
- **Sincronizado**: `firmware/{esp-cerradura,esp-iman,scanner-relay-prod-r35d,r35d-tag-probe}`
  y sus copias canónicas en `docs/esp32-qr-reader/`, más `r35d-basic-test.ino`,
  el mapa de pines y las pruebas estáticas.
- **Sin Tuya, sin migración y sin cambios de contrato HTTP.**
- **Verificación**: `R35dProductionSketchTest`, `R35dTagProbeSketchTest`,
  `FirmwareOtaTest`, `FirmwarePackDeclarationTest`, `EspVariantTest`,
  `F116RemoteOpenTest` y compilación con `esp32:esp32:esp32s3usbotg`.

### F149.4 — Un hueco del plano puede contener otra sala (303 → HOTEL1)

- **Motivo**: el plano rotula cada hueco con su número de posición (`303`), pero
  la plantilla puede tener asignada una sala distinta (`HOTEL1`). Al pulsar
  `303` la interfaz buscaba una sala llamada `303`, no la encontraba y abría la
  ficha de «Hueco sin habitación asignada», aunque el estado en vivo de HOTEL1
  ya llegaba con datos.
- **Resolución**: `api/public/assets/viavalentia/js/model/room-map.js` (puro,
  UMD) traduce posición ↔ sala ↔ `room_id` a partir de `layout.assignments` y de
  la geometría (`floor + slot`). `main.js` lo usa para el clic del rótulo, el
  volumen, el teclado, la búsqueda, el listado y los enlaces profundos.
- **Ficha**: título = sala asignada (`HOTEL1`) y fila «Posición en el plano:
  303»; las acciones (abrir, luz, ocupaciones) usan el `room_id` de la sala.
- **Rótulo y listado**: el hueco conserva su número y muestra debajo/junto el
  código de la sala (`303` · `HOTEL1`).
- **Un hueco vacío** mantiene la ficha vacía con las acciones desactivadas.
- **Sin migración, sin endpoints nuevos, sin Tuya y sin pollers.**
- **Verificación**: `node api/tests/Unit/room-map.test.js` (27),
  BLOCK 112H del runner, fase 20 de `verify-f149.sh` (unit + greps +
  Playwright `plan-interaction`, que añade el caso `303 → HOTEL1` con `skip` si
  el entorno no tiene la asignación).

### F152 — Cámaras del hotel vinculadas a huecos del plano

- **Modelo**: la cámara se vincula al **hueco** (`layout_id`, `floor`,
  `slot_key`), no a la habitación. N:M con cobertura `direct|pillar|corridor|manual`
  en `hotel_camera_slots` (migración `0167`). `hotel_camera_rooms` deja de leerse
  y **no se borra** (rollback).
- **Identidad del hueco**: `slot_code = planta·100 + sufijo de la plantilla`; el
  hueco de la 201 es planta 2 `H20` → `201`. Se calcula con `MapTemplate`.
- **Resolución**: `CameraTargetResolver` es la única autoridad
  habitación → hueco → cámaras. La usan la grabación (entrada, movimiento y
  salida), `MapRoomViewBuilder`, `GET /api/v1/rooms/{id}/hotel-cameras` y
  `roomsForCamera`. Una sala sin hueco no tiene cámaras ni grabación.
- **Camino por defecto**: layout `viavalentia` (`HOTEL_CAMERA_MAP_LAYOUT`).
- **Migración de datos**: `bin/camera-slots-migrate.php` (dry-run, `--apply`,
  `--rollback=<lote>`; lote en `api/run/`). Regla: código `NNN` → hueco `NNN`;
  si no, el hueco que ocupa la sala; si no está en el plano, se descarta. La
  cobertura se conserva. Aplicado: 105 vínculos, 4 descartados (laboratorio).
- **Contrato**: `GET /api/v1/hotel-cameras/{id}/slots`,
  `GET /api/v1/map/layouts/{code}/slot-cameras`,
  `GET|PUT|DELETE /api/v1/map/layouts/{code}/slots/{floor}/{slot}/cameras[/{id}]`.
  `PUT`/`DELETE /api/v1/rooms/{id}/hotel-cameras/{cameraId}` responden
  **410 `assignment_moved_to_slot`** con el hueco en `details`.
- **Plantilla**: `syncCameraLinks` genera huecos desde `camera_slots[].covers[]`
  sin mirar la sala; `prune` opcional y **nunca** borra `manual`.
- **Mover sala ≠ mover cámaras**: reasignar la habitación a otro hueco conserva
  las cámaras del hueco; el nuevo ocupante graba con ellas.
- **Panel**: `Sistema → Cámaras del hotel` edita los huecos (chips `NNN`,
  `✕` y selector) y el detalle de la sala muestra «Cámaras del hueco NNN» en
  solo lectura.
- **Verificación**: units `CameraTargetResolverTest`, `CameraSlotPlannerTest`,
  `CameraSlotContractTest` y `CameraLinkSyncTest`; BLOCK 113 del runner;
  `verify-f149.sh` y `f149-http-checks.php` adaptados a huecos. Sin Tuya, sin
  pollers y sin cambios en cerradura/QR/ocupación/luz.

### F149.5 — Dos patrones de acceso al plano (solo lectura y edición)

- **Motivo**: `/viavalentia` tenía un único patrón y, tras entrar, el plano
  siempre permitía publicar posiciones. Se separa el acceso en dos roles sin
  tocar `/panel#ro`, que sigue usando la sesión CRM.
- **Gate** (`ops/viavalentia-gate`): `PATTERN_HASH_VIEWER` (o el antiguo
  `PATTERN_HASH`) y `PATTERN_HASH_EDITOR`. El rol se resuelve con
  `lib/roles.js` (`viewer`/`editor`); si ambos hashes coinciden gana `viewer`.
  El proxy envía `X-VV-Gate-Role` derivado de la cookie verificada y **borra**
  la cabecera de cualquier cliente. `bin/set-pattern.js --role=… --stdin` fija
  los hashes sin dejar el patrón en el historial.
- **Sesión**: `map_session` lleva el claim `role`; `issue()` acepta el rol y
  `validate()` normaliza a `viewer` (las sesiones antiguas sin claim no editan).
  `AuthApiKeyMiddleware` añade `map:write` solo a `editor`.
- **Página**: `ViaValentiaPageController` lee `X-VV-Gate-Role`, reemite la
  sesión si cambia de rol y publica `vv-role`/`vv-can-edit`. `main.js` no crea
  el editor sin `canEdit`; la API responde `403 auth_insufficient_scope` a un
  `viewer` aunque manipule el DOM.
- **Cerrar sesión**: botón **Salir** solo en `/viavalentia` → `POST
  /__gate/logout`, que revoca la `vv_session` y borra `map_session`; vuelve a la
  pantalla del patrón.
- **Embebido**: `/panel/map-frame` mantiene el editor para `admin` y
  `operator` (mismos roles que reciben `map:write`); el resto no lo ve.
- **Sin migración, sin Tuya, sin pollers y sin cambios de contrato existente.**
- **Verificación**: `MapSessionServiceTest`, `ViaValentiaGateTokenTest`,
  `node tests/Unit/viavalentia-gate-roles.test.js`, BLOCK 112E2 y fase 5 de
  `verify-f149.sh` (viewer → 403 al escribir; editor → pasa).

### F149.6 — Listado numérico en «Explorar habitaciones» y vuelta a la vista normal

- **Motivo**: el listado del panel usaba `VVNav.keyboardOrder` (recorrido del
  perímetro desde el ascensor) y salía 201, 202…, 219, 218; además, al pulsar
  una habitación la cámara se acercaba y no había forma de volver a la vista
  general salvo cambiar de planta.
- **Listado**: `VVNav.sortByNumber()` (`js/model/nav.js`, puro) ordena los
  códigos de hueco numéricamente; `renderRoomsList()` lo usa para el `<ul>`, el
  `datalist` del buscador y la lista accesible. `keyboardOrder` no cambia: las
  flechas ←/→ siguen el recorrido físico.
- **Vista normal**: `resetView()` en `js/main.js` limpia la selección, cierra
  ficha y menú y encuadra la planta actual con `rig.overview()`. Lo invocan el
  nuevo callback `onMiss` de `js/scene/picking.js` (clic en vacío, nunca tras
  arrastrar) y `Esc` cuando no hay nada más abierto; `window.__vv.resetView()`
  permite comprobarlo.
- **Sin migración, sin endpoints, sin Tuya y sin pollers.**
- **Verificación**: `node api/tests/Unit/nav.test.js` (5 casos nuevos),
  comprobaciones estáticas en BLOCK 112I del runner, fase 22 de
  `verify-f149.sh` y Playwright `explore-reset.spec.js`.

### F149.7 — Nube en huecos vacíos, aristas puntuales y monigote visible

- **Nube `☁?` en huecos sin habitación**: era un fallo. `render()` salía antes
  de ocultar el `☁?` del marcado inicial y `.vv-health-badge` tenía
  `display:inline-flex`, que anula el atributo `hidden`. Ahora `derive()` no
  calcula salud para un hueco `unassigned`, la nube oculta a sus hijos y el CSS
  añade `.vv-health-badge[hidden]{display:none}`.
- **Aristas rojas**: solo en momentos clave. Se encienden al abrirse la puerta y
  cuando aparece presencia con la puerta abierta (o en los 3,5 s posteriores),
  con fundido final; se apagan aunque la sala siga ocupada. `UNCERTAIN` conserva
  el parpadeo de alerta. Ventana en `scene/room-lantern.js`
  (`PRESENCE_EDGE_FLASH_MS`).
- **Monigote femenino**: prendas oscuras (blusa `0x3a2b4d`, falda `0x8f1339`,
  pelo casi negro) con emisión baja para no perderlo sobre el marfil, escala
  `FIGURE_SCALE` (1,55) y sombra de contacto más marcada.
- **Sin migración, sin endpoints, sin Tuya y sin pollers.**
- **Verificación**: `node api/tests/Unit/room-visual.test.js` (caso de hueco sin
  habitación) y fase 23 de `verify-f149.sh` (greps + unit).

### F149.8 — Monigote femenino legible y secuencia del umbral

- **Motivo**: la figura de F178 existía, pero desde la vista general se leía
  como un cilindro y no había forma de representar el momento en el que la
  puerta está abierta y aún no se sabe si la persona entra o sale.
- **Figura**: caricatura elegante con perfil de reloj de arena
  (`LatheGeometry`), cintura marcada, cadera, busto generoso, falda acampanada,
  melena con volumen y coleta. Los zapatos llevan empeine, puntera y **tacón**
  fino, y la escala sube a `FIGURE_SCALE` 1,7. La sombra de contacto se
  mantiene. **F149.10 sustituye esta figura por una silueta negra simple y
  encajada en la habitación.**
- **Estados**: `figure.kind` pasa a `NONE | AT_DOOR | THRESHOLD | INSIDE`.
  `THRESHOLD` coloca al monigote ligeramente dentro del umbral y añade un
  **interrogante** flotante (sprite dibujado en canvas, sin recursos externos).
- **Secuencia**: habitación vacía sin acceso, sin figura; acceso correcto por
  llave, ficha o QR, delante del lector; puerta abierta durante una entrada o
  una salida, umbral con `?`; puerta cerrada con presencia acreditada, dentro;
  puerta cerrada sin presencia, desaparece; habitación ocupada estable,
  claramente dentro.
- **Prioridad**: con la puerta abierta el umbral manda sobre `OCCUPIED`,
  `ENTRY_VERIFY`, `EXIT_VERIFY` y `DOOR_OPEN`. La semántica antigua
  `monigote.pos` no cambia (`WAITING`/`CROSSING`), así que el croquis y el
  dashboard siguen igual.
- **Cronología**: `room-events.js` añade el aviso `figure-threshold`
  («Huésped en el umbral», tono de aviso).
- **Sin migración, sin endpoints, sin Tuya y sin pollers.**
- **Verificación**: `node api/tests/Unit/room-visual.test.js` (91),
  `replay-view.test.js` (22), `room-events.test.js` (16) y fase 24 de
  `api/bin/verify-f149.sh`.

### F149.5.1 — Numeración de la rejilla (1–9 visual vs 0–8 interna)

- **Motivo**: los patrones configurados en F149.5 se guardaron en numeración
  visible (1–9) mientras el lienzo envía los puntos como 0–8. Ningún patrón
  abría aunque los dos hashes existieran y el gate distinguiera los roles.
  Equivalencia: `interno = visual − 1` (`7-4-1-2-3-6-5` → `6-3-0-1-2-5-4`).
- **`lib/grid.js`**: única fuente de la conversión
  (`visualToInternal`, `normalizeInternal`).
- **`bin/set-pattern.js`**: acepta numeración **visual 1–9 por defecto** y
  convierte antes de hashear; `--grid=0-8` permite la interna. Sigue sin
  imprimir el patrón ni el hash.
- **Verificación**: `node tests/Unit/viavalentia-gate-grid.test.js`, bloque
  112E2 del runner y fase 5 de `verify-f149.sh`. Los dos patrones de producción
  se regeneraron y se comprobaron con el mismo formato que envía el lienzo.
- **Sin cambios de contrato**: la API y la página no se tocan; solo el
  configurador del gate y su documentación.

### F149.9 — Vaciar los huecos del plano sin borrar habitaciones

- **Motivo**: el plano mostraba todas las posiciones ocupadas y se pidió dejar
  los huecos vacíos sin eliminar ninguna sala.
- **CLI**: `bin/map-clear-room-slots.php` (`--dry-run` por defecto, `--apply`,
  `--floors=`, `--layout=`, `--rollback=<lote>`). Libera solo `kind=ROOM` con
  `MapAssignmentService` (sube `revision`, audita en
  `map_assignment_history`); las cámaras y `hotel_camera_slots` no se tocan.
- **Respaldo**: `api/run/map-clear-room-slots-<ts>.json` con las asignaciones
  anteriores; `--rollback` las restaura en su hueco.
- **Efecto**: las salas siguen existiendo y quedan en la bandeja del editor; los
  huecos muestran su rótulo y la ficha vacía con acciones desactivadas.
- **Verificación**: `php api/tests/Unit/MapClearRoomSlotsTest.php` (16). Sin
  migración, sin endpoints nuevos, sin Tuya y sin pollers.

### F149.10 — Monigote negro encajado en la habitación

- **Motivo**: la figura de F149.8 tenía `FIGURE_SCALE` 1,7 y sobresalía del
  prisma de la habitación (`1.14` de alto y `0.85` de ancho). La falda era más
  ancha que la sala y la figura usaba seis materiales de piel, pelo y ropa.
- **Silueta**: `FIGURE_COLOR = 0x000000` y un único `MeshStandardMaterial` para
  cabeza, cuello, moño, coleta, torso, brazos, piernas y pies. La forma femenina
  se consigue con el perfil de reloj de arena (`LatheGeometry`) y el moño, sin
  colores ni prendas diferenciadas.
- **Escala**: `FIGURE_SCALE = 0.58`. La figura mide unos `0.88` de alto y `0.12`
  de ancho; el interrogante del umbral queda en `1.64 × 0.58 ≈ 1.08`, bajo el
  techo de `1.14`.
- **Sin cambios de comportamiento**: se conservan `AT_DOOR`, `THRESHOLD`,
  `INSIDE`, `NONE`, la animación, la sombra de contacto y el `?` del umbral. El
  balanceo nunca baja la figura por debajo del suelo de la habitación.
- **Verificación**: `api/tests/Unit/monigote-geometry.test.js` (26),
  `room-visual.test.js` (91) y `tools/map3d-e2e/monigote-fit.spec.js`
  (comparación de `Box3` de `person-201` y `room-shell-201` en `INSIDE` y
  `THRESHOLD`). Fase 25 de `api/bin/verify-f149.sh`.
- **Sin migración, sin endpoints nuevos, sin Tuya y sin pollers.**

### F153 — Verdad del cambio de antena y coherencia de dispositivos (RF-606…RF-618)

- **Motivo**: el 2026-11-24 el sensor de puerta de HOTEL1 se marcó `VERIFIED`
  con un `device_announce` y la transferencia terminó `COMPLETED`; 12 s después
  el sensor salió de la red (`device_leave`). El panel, la BD y el health
  siguieron diciendo que todo estaba bien, y `/sensores` se quedó esperando.
- **Verificación**: `deviceSeenSince()` (unión/anuncio = verificado) se sustituye
  por `deviceLiveSince()` (`devices.last_seen_at` posterior a la adopción).
  Además se exige estar en `bridge/devices` con entrevista completada.
- **Estados**: `LISTED` (estructural), `AWAITING_PHYSICAL` (sensores que duermen:
  abrir y cerrar), `VERIFIED_LIVE` (datos reales), `UNVERIFIED`, `LOST`
  (`device_leave` o ya no está en la antena).
- **Cierre**: `COMPLETED` solo si todos están `VERIFIED_LIVE`;
  `PENDING_VERIFICATION` hasta 180 s y después `PARTIAL`. Un `LOST` deja la
  transferencia `DEGRADED` y el pack `PARTIAL`.
- **Reverificación**: `recheck()` relee la antena a los 20/60/180 s
  (`recheck_at`/`recheck_count`) desde el worker existente de transferencias.
  Un dispositivo que desaparece genera `device_lost`/`device_vanished`.
- **Limpieza del origen**: `DONE` solo si la antena de origen ya no lista el
  IEEE; si no, `UNCONFIRMED` (se reintenta, no cuenta como limpio).
- **Coherencia**: `ZigbeeAntennaConsistency` compara BD ↔ `bridge/devices` ↔
  `device_leave`; caché de 60 s en `api/run/zigbee-consistency/`, CLI
  `bin/zigbee-consistency.php`, `GET /api/v1/zigbee/antennas/consistency`,
  `zigbee-pack-status --probe` y `health/deep` (`checks.zigbee.consistency`).
- **Freno**: otro cambio de antena del mismo pack en menos de 5 minutos responde
  `409 recent_transfer` salvo `confirm_recent`.
- **Migración** `0168_zigbee_transfer_truth.sql` (aditiva).
- **Verificación**: units F153 + BLOCK 114 del runner. Sin Tuya y sin pollers.

### F153.1 — Limpieza del origen sin bucles (RF-640…RF-642)

- **Motivo**: al mover HOTEL1 de vuelta a `oficina-1` (2026-11-24 12:23) la
  retirada del origen quedó `UNCONFIRMED` porque Zigbee2MQTT no confirmaba el
  `device:remove`, aunque el dispositivo ya no estaba en la antena. El motor lo
  reintentaba cada ~9 s sin fin: ~120 avisos en 6 min, la transferencia no
  cerraba y el pack quedaba `IN_PROGRESS`.
- **Regla**: si la antena de origen ya no lista el IEEE, la limpieza es `DONE`
  (con nota si no hubo confirmación). Solo queda `UNCONFIRMED` si sigue
  listándolo o no se puede releer.
- **Tope**: `source_cleanup_attempts` (migración `0169`), máximo 5; al agotarse
  queda `FAILED`, sin más llamadas. `pendingSourceCleanup` filtra por intentos y
  30 s entre reintentos.
- **Auditoría**: solo se escribe un evento cuando cambia el estado.
- **Radar**: el umbral de `SILENT` para `PRESENCE` sube a 900 s (en reposo y con
  ingreso selectivo apenas publica).
- **Verificación**: `decideCleanup` puro + ampliaciones de
  `ZigbeePackTransferEnginePlannerTest` y `ZigbeeTransferEngineContractTest`;
  BLOCK 114 comprueba la columna.


### F153.2 — Reparar en la misma antena (RF-643…RF-645)

- **Motivo**: tras una transferencia `DEGRADED` el panel no la retomaba
  (`findActiveByPack` solo veía `IN_PROGRESS`/`PARTIAL`), el selector bloqueaba
  la antena «actual» del pack y `retry()` no reabría los `LOST`. Reparar un
  dispositivo obligaba a mover el pack a otra antena y volver.
- **Retomar**: `findResumableByPack` incluye `DEGRADED` y
  `PENDING_VERIFICATION`; ruta `GET .../antenna-transfer/resumable`; el panel
  abre directamente en progreso.
- **Modo reparar**: se puede elegir la antena actual. `preview` devuelve
  `repair`, `counts.repair` y `listed_in_target`; `start()` solo pide los
  dispositivos que la antena no tiene, no aplica `recent_transfer` y responde
  `409 nothing_to_repair` si no falta ninguno. El panel muestra «Reparar los que
  faltan» y los no listados como «sin antena».
- **«Ya está»** se decide con el plan de `bridge/devices` (antes se usaba
  `devices.antenna_id`, que mentía con un dispositivo perdido).
- **Reintento**: reabre `LOST`, limpia `listed_at`/`live_at`/`left_at` y la
  limpieza del origen, y reinicia la reverificación.
- **Sin migración, sin Tuya y sin pollers.**

### F153.6 — El origen desconectado no bloquea el cambio de antena (RF-691…RF-694)

- **Motivo**: el 2026-11-26 `oficina-1` («Antena oficina · desarrollo») estaba
  desconectada durante los cambios de HOTEL2/HOTEL3/HOTEL4. La retirada se
  reintentaba 5 veces, después se marcaba `SKIPPED` y el panel la contaba como
  «origen limpio», aunque los dispositivos seguían listados en su Zigbee2MQTT.
  No había forma de reanudarla al volver la antena.
- **Regla**: antes de retirar se consulta la conectividad del origen. Si está
  `online` se hace el `device/remove` normal. Si no, la fila queda
  `AWAITING_SOURCE`, no consume intentos, no bloquea el cierre (el pack puede
  terminar `COMPLETED`) y el dispositivo se retira ya del mapa local del origen.
- **Reanudación**: `pendingSourceCleanup` devuelve esas filas sin tope; en cuanto
  el origen vuelve a `online`, la pasada normal del worker retira, relee y cierra
  en `DONE`.
- **Panel**: «origen desconectado · retirada pendiente», contador
  `source_cleanup.awaiting_source` en resumen e informe.
- **Migración** `0172` (valor `AWAITING_SOURCE` + conversión de los `SKIPPED` por
  origen caído). **Tests**: `ZigbeePackTransferPlannerTest`,
  `ZigbeeTransferEngineContractTest`. Sin Tuya y sin pollers.

### F151.1 — Reset de WiFi con pulsación larga y diagnóstico del portal

- **Incidente (HOTEL1, 2026-11-24)**: el ESP `4423d19fc114` dejó de latir a las
  10:13:14 tras el OTA a `2.9-ota` y reapareció el AP `Cerraduras-HOTEL1-…`.
  El backup del flash mostró que la NVS ya no tenía `ssid`/`pass`/`last_ssid`
  (`device-cred` intacta) y que `build_marker` se había regenerado a las
  10:04:14, lo que sitúa el borrado en un reinicio posterior. El único camino
  que borra esas claves es `factoryResetProvisioning()`, que se ejecutaba con
  **una sola lectura LOW** en GPIO21 al arrancar.
- **Pulsación larga (RF-646)**: `factoryResetHeldAtBoot()` exige
  `FACTORY_RESET_HOLD_MS` (3000 ms) en LOW seguidos, con parpadeo verde de
  aviso. Si se suelta antes, el arranque continúa y el WiFi se conserva.
- **Espera acotada (RF-647)**: la espera de liberación tiene tope
  `FACTORY_RESET_RELEASE_MS` (10 s); antes era un bucle infinito que podía
  colgar el arranque con el pin atascado.
- **Reintentos (RF-648)**: `connectWithNvs()` hace `WIFI_CONNECT_ATTEMPTS` (3)
  intentos de 15 s. Entre intentos usa `WiFi.disconnect(false, false)`: no borra
  credenciales ni configuración del AP. Las credenciales nunca se pierden por un
  fallo de red.
- **Diagnóstico (RF-649)**: `recordProvisioningReason()` guarda en NVS
  `prov_reason` (`no_ssid`/`wifi_fail`/`button`), `prov_status` y `prov_count`.
  El heartbeat envía `provisioning_reason`, `provisioning_count` y
  `provisioning_wifi_status`; `device-heartbeat` los persiste en
  `meta_json.provisioning` (`reason`, `count`, `wifi_status`, `at`).
- **Versión (RF-650)**: `OTA_FW_VERSION` pasa a `2.9-ota-r2`; copia canónica en
  `docs/esp32-qr-reader/esp-cerradura.ino` sincronizada.
- **Despliegue**: compilado con `--pack=HOTEL1` y flasheado por USB con
  `esptool` (backup de 8 MB previo en `/root/onx-backups/`). El equipo queda en
  portal AP porque las credenciales se habían borrado antes; hay que
  reconfigurar el WiFi una vez. El log serie lo confirma:
  `[PROV] motivo=no_ssid ... Abriendo portal AP`.
- **No publicar** ese binario como release OTA: lleva `INSTALLATION_PACK=HOTEL1`
  grabado y una OTA lo impondría a otros packs (F144).
- **Seguimiento**: `esp-iman` y `scanner-relay-prod-r35d` conservan el patrón
  antiguo (una sola lectura LOW); no se han tocado en este cambio.
- **Sin migración, sin Tuya y sin pollers.**

### F179 — Ausencia real del radar y desbloqueo de `OCCUPANCY_UNCERTAIN` (RF-659…RF-665)

- **Incidente (HOTEL1, 2026-11-25 15:43 local)**: abrir y cerrar la puerta con el
  radar en ausencia (`health: ok`, `level: none`) dejaba la sala en
  `OCCUPANCY_UNCERTAIN` y el plano seguía pintando a alguien dentro.
- **Causa**: `StandardOccupancyEngine::healthFor()` calculaba la frescura de un
  evento de **puerta** con `iot_sessions.last_presence_event_at`, que solo avanza
  con transiciones del radar. Aunque el radar republicaba `ABSENT` cada ~1,7 s,
  el cierre se etiquetaba `stale`, el vencimiento de `ENTRY_VERIFY` pasaba a
  incertidumbre y la recuperación exigía un ciclo de puerta **posterior** al
  `uncertain_since` (el mismo ciclo que la creó no valía).
- **Salud única**: `applyStandardEvent()` completa `event['radar']` desde
  `RadarAssessmentProvider::forRoom()` cuando el evento no trae evaluación
  (puerta y otros) y `healthFor()` usa `radar.health` para cualquier sensor.
- **Ausencia por silencio**: si el radar lleva `RADAR_SILENCE_ABSENCE_SECONDS`
  (def. 300; `0` desactiva) sin publicar y su última lectura fue `ABSENT`, esa
  ausencia cuenta como evidencia. Si la última lectura era `PRESENT` (o no hay
  dato), la sala sigue protegida.
- **Desbloqueo**: una `OCCUPANCY_UNCERTAIN` **sin entrada confirmada** se
  resuelve con ausencia fiable si el cierre que la originó es un ciclo completo
  (`uncertain_since` entre el cierre y `entry_window + 60 s`) y no hubo
  actividad posterior. Motivo `entry_cycle_cleared`; con silencio, motivo
  `radar_silence_absence`.
- **`exit-scan`**: selecciona las incertidumbres con ciclo reciente y las
  nacidas de su propio cierre (ventana de 24 h). El resolutor no reescribe la
  fila si nada material cambia.
- **Diagnóstico**: `occupancy_json.radar_silence_absence` y
  `presence_outcome_json.radar_silence_absence`.
- **Verificación**: `php tests/Unit/StandardOccupancyRadarHealthTest.php` (16),
  `StandardOccupancyPolicyTest` (40), `StandardOccupancyEngineTest` (38),
  `StandardOccupancyV2Test` (80) y BLOCK 106 del runner.
- **Sin migración, sin Tuya y sin pollers.** Rollback: `RADAR_SILENCE_ABSENCE_SECONDS=0`.

### F180 — Sentido del ciclo de puerta y vacío imposible sin salida

- **Incidente (HOTEL1, 2026-11-25)**: abrir, presencia, cerrar y quedarse dentro.
  Un minuto después el radar perdió la señal (persona quieta, fading 15 s) y la
  sala pasó a `VACANT_CONFIRMED` con la luz apagada, sin ninguna apertura.
- **Causa**: el sensor de puerta mandó dos `OPEN` (rebote, 158 ms) y la política
  incluía `DOOR_OPEN` entre los estados que convertían la apertura en ciclo de
  salida; además `entry_confirmed` solo miraba `stays`, así que una habitación
  sin reserva no tenía entrada acreditada y el resolutor podía vaciarla.
- **Corrección**: `door_repeat` llega a la política (v1 y v2) y una apertura
  repetida conserva ciclo, plazos y umbral (`door_repeat_ignored`); el sentido
  del ciclo se decide con el estado previo (`OCCUPIED`/`EXIT_VERIFY`, o
  `OCCUPANCY_UNCERTAIN` con entrada acreditada); `occupancy_json.entry_evidence_ms`
  acredita la entrada por sensores y lo respetan motor y resolutor; se borra al
  confirmar el vacío.
- **`exit-scan`**: usaba `:now` dos veces en el `UPDATE` de `switch_unreachable`
  y fallaba con `HY093`; ahora `:now1`/`:now2` y el resultado del apagado se
  guarda antes de esa marca.
- **Diagnóstico**: `bin/occupancy-replay.php` reproduce el corpus
  `tests/fixtures/f180-hotel1-frames.tsv` y termina en `OCCUPANCY_UNCERTAIN` con
  luz encendida y `vacíos=0`.
- **Verificación**: units F180 (policy 56, engine 46, v2 83) y BLOCK 115 del
  runner. Sin migración, sin Tuya y sin pollers.

### F181 — Dos radares equivalentes por sala STANDARD

- **Motivo**: una habitación puede necesitar dos radares (puerta y fondo). El
  modelo ya admitía dos `PRESENCE` en un pack, pero cada consumidor elegía uno
  con criterios distintos (menor id, mayor id, sin orden) y `iot_sessions`
  mezclaba episodio, pendiente y marcador de ambos.
- **Resolución única**: `RoomRadarResolver` (`Infrastructure/Sensors`) es la
  única fuente de «qué radares tiene esta sala»: PRESENCE del pack,
  `ZIGBEE2MQTT`, sin `meta.staging` y sin `presence_source=disabled`, orden por
  id y máximo **2**. Sustituye los cinco criterios anteriores.
- **Fusión**: `RoomRadarFusion` (dominio puro). Basta un `PRESENT` para ocupar;
  hacen falta los dos `ABSENT` fiables para vaciar; si uno está caído o sin
  datos, la sala queda en `UNKNOWN` (ni ocupa ni vacía, luz protegida). La
  salud agregada es la peor. Con un radar la salida es idéntica a la anterior.
- **Motor**: en `IotSessionService::processEvent` (rama STANDARD) cada trama
  pasa por `applyMultiRadarGate`: restaura el episodio del radar que publica,
  aplica la barrera de alcance con evidencia filtrada por `device_id`, guarda
  su bloque en `presence_devices_json` y fusiona. Una fusión `UNKNOWN` se
  audita como `multi_radar_unreliable` y no muta la ocupación.
- **Evidencia**: `RadarDistanceReportRepository` y
  `RadarPresenceReportRepository` aceptan `device_id` opcional; dos radares con
  el mismo marcador ya no se mezclan.
- **Alta**: `radar-provision.php` admite el segundo radar sin
  `--allow-multiple`, rechaza el tercero y acepta `--label` (`radar_label`).
- **Radar Studio**: `device_id` opcional en `/radar/{scope,live,direct,reapply,
  profile,autotune,wizard,event-stream}`. El store guarda
  `room-<id>-dev-<device>.json` y `wizard-room-<id>-dev-<device>.json`; el
  cliente muestra el selector `#radarSel` y envía `device_id` en todas las
  llamadas. Sin `device_id` se usa el primero.
- **Contrato aditivo**: `radar.devices[]`, `radar.fusion`, `multi_radar`,
  `selected_device_id`, `radars[]` y `fusion`.
- **Migración** `0171_iot_sessions_presence_devices.sql` (aditiva).
- **Rollback**: `RADAR_MULTI_ENABLED=false`.
- **Ámbito**: solo `STANDARD`. Almacén y `TIMBRADO` conservan un radar.
- **Verificación**: `php tests/Unit/RoomRadarFusionTest.php` y BLOCK 116.
  Sin Tuya y sin pollers.

### F181b — Alta de radares sin pack (solo antena)

- **Motivo**: para probar dos radares en la oficina sin tocar ninguna sala real,
  `radar-provision.php` exigía `--room`, hacía `JOIN` con `device_packs` y
  siempre escribía `pack_id`.
- **Alta**: `--no-pack --antenna=<code> --label=<nombre>`. Sin pack no se
  resuelve sala, no se aplica el límite de dos radares y `devices.pack_id` queda
  `NULL`. El dispositivo se vincula a la antena (`devices.antenna_id`).
- **Canal**: la antena manda. El perfil MQTT se hereda de su
  `pipeline_profile` (`dev2`, `dev`, `prod`) y el mapa de su `map_file`; ya no
  solo se contempla `dev`.
- **Banco**: sin pack el modo banco es obligatorio (sus tramas se descartan en
  la ingesta). `--activate` solo lo retira a mano.
- **Verificación**: `PresenceProvisioningTest` (33) y dry-run real contra
  `oficina-2`. Sin Tuya y sin pollers.

### F182 — Componentes del pack en el listado de habitaciones

- **Resolutor**: `RoomPackComponents` (puro) devuelve `esp`, `qr`, `lock`,
  `door_sensor`, `light_sensor` y `presence_radar` con `state`
  (`ok|warning|error|missing`), `reason`, `last_signal_at`, `age_seconds` y
  `detail`. Reutiliza `DeviceLivenessService` y `RadarFreshness`.
- **Integración**: `RoomControlStatusService::devicesByPack()` carga los
  dispositivos de todos los packs del listado en una consulta y
  `controls()` añade `components` + `components_summary` (aditivo).
- **Reglas**: QR y cerradura heredan el ESP (`inherited_from_esp`, warning, no
  error); puerta y luz son edge-triggered y no se degradan por silencio; el
  radar usa la frescura de 30 s; con dos radares gana el peor; un
  `installation_pack` distinto se avisa sin ocultar el caído.
- **UI**: columna «Componentes» entre Luz y Anomalías; chips `cs-ok|cs-warn|
  cs-err|cs-miss` con `title`/`aria-label`. Sin poller nuevo: se refresca con
  `/rooms/controls`.
- **Verificación**: `php api/tests/Unit/RoomPackComponentsTest.php` (50),
  `RoomControlTest`, `PanelV2UiTest` y la regresión.
- **Sin migración, sin Tuya, sin MQTT y sin pollers.**

### F183 — Salud real del radar en el listado de habitaciones

- **Motivo**: desde F139 una república cacheada no actualiza
  `devices.last_seen_at`, así que el radar de una habitación vacía parecía roto.
  La consulta directa (`dataQuery`) no es fiable: se entrega pero el MCU no
  responde (`docs/hardware/radar-query-test-f139.md`).
- **Fuente**: `RadarComponentStatusProvider` usa `RadarStateStore::assess()`,
  cuya frescura es `last_received_at_ms` (una república mantiene vivo el
  sensor). `last_seen_at` queda como dato histórico, nunca como salud.
- **Colores**: verde = telemetría `ok` (ABSENT o PRESENT da igual); ámbar =
  `telemetry_stale`/`no_radar_snapshot`/`online_without_telemetry`/
  `pipeline_unavailable`; rojo solo con `availability=offline` fresca
  (`online_state=0` y `online_probed_at` dentro de 600 s).
- **Presencia**: campo aparte (`present|absent|unknown`). Con dos radares,
  cualquier `present` ocupa y solo dos `absent` fiables vacían; el color sigue
  siendo el peor estado.
- **Integración**: `RoomControlStatusService::devicesByPack()` añade
  `radar_status` en el mismo lote; `RoomPackComponents::radarFromStatus()` lo
  convierte al componente. Tooltip y `aria-label` muestran salud, presencia,
  conectividad y última recepción.
- **Availability**: hoy `online_state`/`online_probed_at` están a `NULL` en los
  radares del hotel; mientras no se active en Zigbee2MQTT no hay rojo posible y
  una telemetría antigua se muestra en ámbar.
- **Verificación**: `php api/tests/Unit/RadarComponentStatusProviderTest.php`
  (32) y `RoomPackComponentsTest` (67).
- **Sin consulta activa, sin MQTT desde la API, sin migración y sin pollers.**

### F188 — Veracidad de ocupación en huecos asignados

- **Motivo**: el plano pintaba un monigote dentro por una estancia `OVERSTAY`
  abierta desde días antes (PROTO2) o por una ocupación `OCCUPIED` con la
  presencia caducada (HOTEL5). `exit-scan` solo barría estancias `OCCUPIED`,
  así que las `OVERSTAY` no se cerraban nunca.
- **Veredicto único**: `RoomOccupancyTruth` devuelve `VACANT_CONFIRMED`,
  `OCCUPIED_CONFIRMED`, `UNVERIFIABLE`, `CONTRADICTION`, `SENSOR_STUCK`,
  `NO_ENTRY` o `NO_DEVICES`. Una presencia caducada no se convierte en vacío:
  la sala sigue protegida, pero el plano no afirma que haya alguien dentro.
- **Plano**: `MapRoomViewBuilder` publica `occupancy_truth`; `room-visual.js`
  solo pinta `INSIDE` con `OCCUPIED_CONFIRMED` y muestra
  `OCUPACION_SIN_CONFIRMAR` en el resto. `dashboard-states.js` añade ese estado.
- **Salida**: `exit-scan.php` incluye `OVERSTAY` y
  `StayStateMachine::exitDetected()` acepta `OCCUPIED` y `OVERSTAY`.
- **Auditoría**: `php bin/map-occupancy-audit.php --layout=viavalentia
  [--json] [--apply] [--room=CODE]`. Dry-run por defecto; `--apply` solo cierra
  estancias huérfanas con entrada confirmada y veredicto `CONTRADICTION`, deja
  snapshot en `api/run/` y escribe `audit_log`
  (`action=occupancy_orphan_stay_closed`). Las `NO_ENTRY` y `SENSOR_STUCK` se
  revisan a mano.
- **Datos iniciales**: PROTO2 (414) cierra su estancia 10032; HOTEL4 (412)
  queda en revisión por puerta abierta desde hace días; HOTEL5 (417) pasa a
  “ocupación sin confirmar” hasta que el radar vuelva a publicar.
- **Sin migración, sin Tuya y sin pollers.**

### F190 — Veracidad de episodios de ocupación

- **Motivo**: la ocupación 503 de PROTO2 (28/11 19:34 → 29/11 10:23) mezclaba
  varias visitas reales. La verificación de salida se cancelaba a los ~253 s
  porque el radar enmudecía, pero la ausencia por silencio no se aceptaba hasta
  los 300 s (`RADAR_SILENCE_ABSENCE_SECONDS`). El intento pasaba a
  `OCCUPANCY_UNCERTAIN`, que exige un ciclo de puerta **posterior** dentro de
  `exit_watch`, y la ocupación quedaba abierta para siempre.
- **Espera de silencio**: `StandardOccupancyPolicy::exitFinalization()` (v1 y v2)
  mantiene `EXIT_VERIFY` con motivo `exit_silence_absence_pending` hasta que la
  ventana de silencio madura, en lugar de convertir la salida en incertidumbre.
  Si la última lectura no era `ABSENT`, sigue protegiendo (`UNCERTAIN`).
- **Motivo de cancelación**: `recordVacancyVerifyCancelled()` guarda `reason`,
  `previous_state`, `current_state`, `presence` y `radar_health` en `meta_json`.
- **Auditor**: `OccupationEpisodeAuditor` (puro) recorre presencia, puerta,
  accesos y fichas. Una sala está vacía con puerta `CLOSED` y radar `ABSENT`;
  si se mantiene `min_gap` (180 s) y aparece una entrada, propone un corte.
  - `high`: credencial aceptada, o apertura de puerta tras ≥300 s vacía.
  - `medium`: presencia aislada sin puerta ni credencial (recuperación del
    radar). **Nunca se aplica automáticamente.**
- **Reparación**: `php bin/occupation-audit.php [--occupation=ID] [--room=CODE]
  [--min-gap=180] [--only-with-cuts] [--json=PATH] [--apply] [--rollback=...]`.
  `OccupationSplitService` divide en transacción con `FOR UPDATE`, conserva la
  fila original como último episodio si está abierta (o primero si está
  cerrada), reasigna eventos/participantes/clips por rango, verifica que no se
  pierda ningún evento y escribe snapshot + manifiesto en `api/run/`.
  `--rollback` restaura desde el snapshot o el manifiesto.
- **Datos reparados**: 503 → 503, 568, 569 (19:34→20:00, 20:00→21:18,
  21:18→10:23 local). Además 125, 185, 390, 428, 430, 462, 471, 486, 115 y 364.
  El resto de huecos detectados son `medium` y quedan solo en el informe.
- **Integridad**: tras la reparación, 0 eventos huérfanos, 0 ocupaciones sin
  eventos, 0 solapamientos y una sola activa por sala.
- **Operación**: el motor STANDARD siguiente ya no deja escapar una salida con
  puerta cerrada y última lectura `ABSENT`. Si se quiere desactivar, poner
  `RADAR_SILENCE_ABSENCE_SECONDS=0` (vuelve al comportamiento anterior).
- **Sin migración, sin Tuya y sin pollers.**

### F191 — Repetición del contacto no crea ocupación

- **Incidente (HOTEL2, 2026-12-01)**: el SNZB-04P `0x403802fffe02f33d` republica
  su estado cacheado cada ~1 h. Con `door_state=OPEN` desde las 06:51 y sin
  ningún `CLOSED`, cada `PROXIMITY=OPEN` repetido (06:52, 07:52, 08:51) abrió una
  ocupación `SENSORS` de un solo `DOOR_MOVEMENT` que expiró con `ENTRY_TIMEOUT`
  (`ENTRY_NOT_CONFIRMED`): fantasmas 608–611 (y 606) y un clip de cámara de 15 s
  por cada uno con la puerta quieta.
- **Causa**: `IotSessionService::postStandardCommit()` creaba la ocupación F143 y
  la evidencia F141 con cualquier `PROXIMITY=OPEN`, sin mirar
  `$result['door_repeat']`. El motor `StandardOccupancyEngine` sí lo calculaba y
  la luz (F124/F180) ya lo respetaba; las ocupaciones y los clips no.
- **Corrección**: `IotSessionService::shouldRecordDoorMovement()` (predicado puro)
  exige `!$simulated`, `!$doorRepeat`, evento crudo y `PROXIMITY=OPEN`. La
  primera apertura tras un cierre y las aperturas con credencial se siguen
  registrando igual. `doorMovementSafe` y `HotelCameraRecordingService::movementSafe`
  tienen un único llamador (ese `if`), así que no hay otra ruta sin proteger.
- **Auditoría**: `php bin/occupation-door-repeat-audit.php [--room=CODE]
  [--since=YYYY-MM-DD] [--json=PATH] [--apply] [--rollback=SNAPSHOT]`. Detecta
  `SENSORS` + `ENTRY_NOT_CONFIRMED` con exactamente un `DOOR_MOVEMENT` (y
  opcional `ENTRY_TIMEOUT`) cuyo `presence_event_id` repite un `PROXIMITY`
  aplicado anterior dentro de 2 h sin `CLOSED` entre ambos. Dry-run por defecto;
  `--apply` guarda snapshot en `api/run/`, borra ocupación, participantes,
  eventos y las filas de `hotel_camera_events`/`hotel_camera_clips` en
  transacción y audita `occupation_door_repeat_purged`. Los ficheros de vídeo no
  se borran para que el snapshot sea reversible.
- **Datos (2026-12-01)**: dry-run detecta 20 ocupaciones (HOTEL2 609/610/611,
  PROTO2 341/602/603/604, HOTEL7 421/440/442/453/482/501/594/596/597/598/599 y
  HOTEL2 513/516). **No** incluye 606/608: su `OPEN` sigue a un `CLOSED`
  aplicado, así que son aperturas reales (sin presencia) y quedan para revisión
  manual, no se purgan automáticamente.
- **Verificación**: `php tests/Unit/DoorRepeatOccupationTest.php` (15) y BLOCK
  121 del runner (unit, guard estático, único llamador, dry-run sin escrituras).
- **Pendiente físico**: el sensor de HOTEL2 sigue reportando `OPEN` sin `CLOSED`
  desde las 06:51; revisar montaje/polaridad. Sin migración, sin Tuya y sin
  pollers.

### F192 — Purga de estancias de prueba y salas sintéticas

- **Motivo**: en `/panel` aparecían estancias en la 101 y la 102 sin nada
  asignado. Origen: `api/bin/run-tests.sh` emitía QR y creaba estancias con
  `room_id=1` (101) y `room_id=2` (102), y varios bloques insertaban `stays` a
  mano con `vb6_codtic=1`/`vb6_codcli=1`. Cada regresión dejaba estancias y
  `qr_credentials` nuevos en habitaciones reales; `QrIssueService` no exige
  pack ni dispositivos, así que no había ninguna barrera.
- **Criterio único**: `App\Domain\Stays\TestStaySignature` (SQL + `matches()`).
  Dentro de las salas indicadas se purga una estancia si **no tiene ninguna
  referencia VB6** (emisión por QR de pruebas) o si es
  `vb6_codtic=1` + `vb6_codcli=1` + `vb6_codalq IS NULL` (INSERT directo del
  runner). Una estancia con `vb6_codalq`/`vb6_codhab_raw` informados **nunca**
  se purga: queda listada para revisión manual.
- **CLI**: `php bin/purge-test-stays.php [--rooms=101,102] [--dry-run|--apply]
  [--json=PATH] [--rollback=PATH]`. Dry-run por defecto; `--apply` escribe el
  snapshot en `api/run/` y borra en una transacción en orden FK-safe
  (`qr_credentials` y `debts` antes que `stays`; `access_events`,
  `iot_sessions`, `anomalies` y participantes de ocupación quedan con
  `stay_id=NULL`). También retira las claves de idempotencia de la regresión
  (`test-qr-r2*`, `test-validate-r1*`, `tsk235*`, `f59-real*`).
- **Datos (2026-12-01)**: 8.245 estancias purgadas en 101/102 (5.076
  `qr_credentials`, 2.518 `access_events` desvinculados, 1.619 claves de
  idempotencia). Quedan 11 estancias con referencias VB6 (códigos 9001/500,
  12344–12346, 10846/2291 y `codtic=0`) que **no** se tocan.
  Snapshot: `api/run/test-stays-purge-20261201.json` (ignorado por git).
- **Runner**: al arrancar crea un pack `TST-PACK-*`, dos salas `TST-QR1-*` /
  `TST-QR2-*` y un RPI sintético, y los purga en el `trap` de salida. Los
  bloques 8, 9, 17 (F20 y F26), 19, 20, 21, 22, F41, F42 y F51 usan ya los ids
  sintéticos. `purge_synthetic_room()` corregía el orden FK (antes borraba
  `stays` con `qr_credentials` aún presentes). La guardia F143.2 ignora las
  salas sintéticas (`TST-*`, `F38-*`, `F96-*`, `F126-*`…) además de las F38/F96.
- **Simuladores**: `bin/sim-scenario.php` auto-elegía la primera sala libre
  (`ORDER BY id ASC` → 101) y dejó **505** estancias. Ahora solo auto-elige
  salas sintéticas y una sala real exige `--allow-real`; el runner lo invoca
  con `--room-id=$SYNTH_ROOM_ID`. `bin/dev-create-stay.php` rechaza salas
  reales sin `--allow-real`.
- **E2E F54**: la estancia del banco PROTO2 se borra al terminar (con sus QR y
  deudas) en `_cleanup_e2e_stay`, también desde el `trap` si el bloque falla.
- **Purga histórica ampliada**: `--from-idempotency` añade las estancias
  referenciadas por `sim-qr-*`, `e2e-f54-*`, `test-qr-r2-*`,
  `test-validate-r1-*`, `tsk235-*` y `f59-real-*` en cualquier sala. Segunda
  pasada (2026-12-01): **258 estancias** más (PROTO2 244, almacenZigbee 13 y la
  101 de `sim-scenario`), 257 QR y 620 accesos desvinculados. Snapshot en
  `api/run/test-stays-purge-20261201b.json`. `HOTEL4`/`HOTEL7` (2+2 sin refs)
  se dejan intactas por ser pruebas físicas de llaves.
- **Guardia**: `_assert_no_real_room_stays` compara el número de estancias de
  101/102 antes y después de la corrida y emite FAIL si crece. Si la sala
  sintética no se puede crear, el runner usa `0` (los bloques fallan con 404)
  y **nunca** cae de vuelta a las salas reales.
- **Verificación**: `php tests/Unit/TestStayPurgeTest.php` (22) y la regresión
  completa. Sin migración, sin Tuya y sin pollers.

### F194 — Ningún script de prueba crea estancias en salas reales ni demo

- **Motivo**: `bin/sim-scenario.php` (versión previa a F192) se auto-elegía la
  primera sala libre y creó la estancia 10344 en `DEMO-ALMACEN` (2026-12-01
  09:57 UTC, clave `sim-qr-168-1796119065`). Además, el runner aceptaba las
  `DEMO-*` como sintéticas y el fixture `panel-demo-fixture.php` creaba a
  propósito la estancia 7580 en `DEMO-STANDARD`. Ninguna de las dos debía
  existir: el operador usa `DEMO-*` como datos de panel, no como banco de
  pruebas.
- **Política única**: `App\Domain\Stays\TestRoomPolicy` (dominio puro) acepta
  solo `^TST-` y rechaza todo lo demás con el motivo `not_synthetic_room`
  (salas reales, `DEMO-*`, `F38-*`, `F96-*`, `F126-128-*`). Es la única
  autoridad para cualquier proceso que vaya a escribir una estancia de prueba.
- **Simuladores**: `sim-scenario.php` ya no auto-elige sala. Sin `--room-id`
  sale con SKIP (exit 0) sin abrir la BD; con `--room-id` resuelve el código y,
  si no es `TST-*`, responde `exit 2` sin crear nada. `--allow-real` ha
  desaparecido (usarlo da exit 2). `dev-create-stay.php` aplica la misma
  política y tampoco admite `--allow-real`.
- **Runner**: F126 y F188 crean su propia sala `TST-*` (antes `F126-TEST-*` y
  `F188-T*`). Los `INSERT INTO stays` y las emisiones de QR usan
  `$SYNTH_ROOM_ID`/`$SYNTH_ROOM2_ID`. `_cleanup_synthetic_rooms` purga también
  por código (timestamp+pid) como red de seguridad y borra el pack
  `TST-PACK-*`. `_cleanup_test_idempotency` retira en el `trap` las claves de
  `test-qr-r2`, `test-validate-r1`, `tsk235`, `f59-real`, `sim-qr`, `e2e-f54`,
  `f127-code` y `test-close`.
- **Guardia global**: `_assert_no_real_room_stays` guarda la lista `code:id` de
  **todas** las estancias de salas cuyo código no empieza por `TST-` y la
  compara al terminar. Los ids nuevos provocan FAIL con la lista; las claves de
  idempotencia solo generan aviso. No depende de ids fijos.
- **Unitarios**: `QrTestControllerTest` usa SQLite en memoria con la sala
  `TST-UNIT-QR` y lo verifica; `RoomPackResetTest` usa `TST-PR-1`, lo comprueba
  y borra la sala al terminar.
- **Fixture demo (Opción A)**: `createStandardDemo()` ya no inserta `stays`,
  `qr_credentials` ni `debts`; conserva el evento de acceso (sin estancia), la
  anomalía y el estado de la sala. `PanelV21Test` exige que el fixture no
  contenga `INSERT INTO stays`.
- **Purgador**: `TestStaySignature::idempotencyPrefixes()` es la lista única
  (8 prefijos, incluidos `sim-qr`, `e2e-f54`, `f127-code` y `test-close`) y la
  ayuda del CLI se genera desde ella. `--demo-and-test-rooms` añade las salas
  `DEMO-%` con la misma firma y activa las claves; la firma incluye la marca
  `DEMO_F120` del fixture. Las claves se borran siempre, exista o no la
  estancia. Dry-run por defecto, snapshot en `api/run/` y rollback.
- **Datos (2026-12-01)**: dry-run con `--from-idempotency
  --demo-and-test-rooms` detecta 7580/`DEMO-STANDARD` y 10344/`DEMO-ALMACEN`
  (y 7703/102); las 9 estancias con referencias VB6 reales quedan excluidas.
  La purga real la ejecuta el operador tras el merge (no se lanzó `--apply`).
- **Verificación**: `php tests/Unit/TestRoomPolicyTest.php` (37),
  `TestStayPurgeTest` (57), `RoomPackResetTest` (7), `PanelV21Test` (53) y la
  regresión completa. `sim-scenario.php` sin argumentos y con `--room-id=168`
  deja el contador de estancias no `TST-*` igual (18 → 18 → 18) y rechaza la
  sala demo con exit 2. Sin migración, sin Tuya y sin pollers.

### F149.11 — Listado de ocupaciones del plano de Vía Valentia

- **El fallo**: en `/viavalentia`, **👥 Ocupaciones** salía vacío casi siempre.
  El plano pedía `/api/v1/rooms/{id}/occupations?limit=20` **sin fechas** y el
  servidor, sin `from`/`to`, devuelve solo las abiertas y las abiertas **hoy**.
- **Periodo**: el plano envía siempre un rango. Por defecto **30 días**;
  selector *Hoy / 7 días / 30 días / Todas*. «Todas» no manda fechas.
- **Filtros**: estado, origen y «solo con vídeo»; los vacíos no viajan.
- **Filas**: `status_label`, color por estado, origen, apertura → cierre,
  duración, participantes y 🎥 si hay clip.
- **Detalle**: cronología con los textos del panel CRM y los clips
  **reproducibles dentro del emergente** (`/api/v1/hotel-camera-clips/{id}/video`).
  Los eventos previos al agrupado se listan aparte.
- **Vacío honesto** con botón **Buscar en todo el historial**; **Reintentar**
  ante error; **Cargar más** con el `next_cursor` del servidor.
- **Carreras**: contador de petición; una respuesta lenta no pisa a la última.
- **Demo 320**: ejecutor local con el mismo filtrado y tres ocupaciones de
  ejemplo.
- **Lógica pura**: `js/model/occupation-list.js` (UMD). DOM en
  `js/ui/interaction.js`. La página carga el módulo antes de `main.js` con la
  versión `20261130-f14911`.
- **Verificación**: `occupation-list.test.js` (62), `demo-room.test.js`,
  `interaction.test.js`, Playwright `occupations.spec.js` y fase 26 de
  `api/bin/verify-f149.sh`. Sin migración, sin endpoints nuevos, sin Tuya y sin
  pollers.

### F149.11.1 — La cronología de la ocupación no mostraba la descripción

- **Bug**: `room_occupation_events` publica el tipo en `event_type`; el detalle
  leía `e.type` y la etiqueta caía a `—`, dejando solo la fecha. El mock del E2E
  usaba `type` y por eso la prueba pasaba.
- **Fix**: `OL.eventType()`/`OL.eventLabel()` aceptan el evento entero y leen
  `event_type` (con `type` solo como respaldo). Un tipo desconocido se humaniza.
  Se añaden `ENTRY`/`EXIT`/`MOVEMENT` (eventos de cámara previos) y
  `directionLabel()` («· entrada» / «· salida»).
- **Guardias**: `RoomOccupationContractTest` exige `participant_id, event_type`
  en el `SELECT`; la fase 26 de `verify-f149.sh` comprueba que el cliente no
  vuelve a leer `e.type`; el E2E usa la forma real del servidor.
- **Verificación**: `occupation-list.test.js` (77), `RoomOccupationContractTest`
  (97), Playwright `occupations.spec.js` y fase 26. Sin migración, sin Tuya y
  sin pollers.

### F195 — Las aristas rojas del plano solo parpadean en los momentos clave

- **El fallo**: casi todos los huecos con habitación parpadeaban en rojo de
  forma permanente. `presenceFor()` devolvía `UNCERTAIN` con cualquier veredicto
  de `occupancy_truth` distinto de confirmado (F188), y `room-lantern.js`
  mantenía el parpadeo mientras durase. Bastaba con que la presencia estuviera
  caducada, la puerta atascada o la ocupación quedara en `OCCUPANCY_UNCERTAIN`
  para tener seis de siete salas parpadeando sin que pasara nada.
- **Momentos clave**: las aristas solo se encienden cuando el sistema está
  averiguando algo:
  - `VERIFYING_ENTRY` tras abrir la puerta (`DOOR_OPEN`/`ENTRY_VERIFY`);
  - `VERIFYING_EXIT` al cerrar (`EXIT_VERIFY`), mientras se comprueba si queda
    alguien.
  Parpadeo a 420 ms y ventana acotada (`ENTRY_VERIFY_CAP_MS` 20 s,
  `VERIFY_HARD_CAP_MS` 25 s, o el `deadline` del motor si es anterior).
- **Sin parpadeo permanente**: `OCCUPIED` estable queda en `LATCHED` sin
  aristas. La transición desde una comprobación a `LATCHED` da una **ráfaga**
  de 3,5 s (`PRESENCE_EDGE_FLASH_MS`) y se apaga: es el «sigue alguien» de la
  salida. Abrir la puerta mantiene su destello propio.
- **Sin datos no hay aviso**: con `door_stale` y `presence_stale` a la vez, con
  `OCCUPANCY_UNCERTAIN` antigua, `UNVERIFIABLE`, `SENSOR_STUCK`, acceso
  pendiente sin puerta o sala sin dispositivos, no se enciende nada. Esas
  salas se leen por el badge de salud y la ficha.
- **Modelo**: `presenceMomentFor(view, now)` en `room-visual.js` (puro) y
  `presence.kind | edges | until` en el resultado de `derive`; `presenceFor()`
  queda como compatibilidad. `room-events.js` publica «Comprobando presencia al
  entrar» / «Comprobando si queda alguien» y desaparece «Presencia dudosa».
- **Verificación**: `room-visual.test.js` (114), `room-events.test.js` (20),
  `demo-room.test.js`, E2E `room-effects.spec.js` y fase **27** de
  `api/bin/verify-f149.sh`. Sin migración, sin endpoints, sin Tuya y sin
  pollers.

### F196 — El aviso de anomalía es un triángulo amarillo sobre la etiqueta

- **Motivo**: la baliza 3D de anomalía (mástil gris + esfera magenta + cono
  encima) se confundía con una farola o con un elemento de la maqueta. El
  operador no la leía como un aviso.
- **Icono**: triángulo amarillo (`#f2b01e`) con borde oscuro y un «!» negro en
  el centro, dibujado con SVG inline en `scene/room-card.js`
  (`ANOMALY_ICON`). Sin emojis ni recursos externos.
- **Posición**: dentro de la tarjeta DOM de la habitación, **justo encima del
  rótulo con el nombre**. Orden de la tarjeta: avisos flotantes → insignias
  (reloj, salud) → **triángulo** → nombre.
- **Encendido**: `card.setAnomaly(flag, detail)` desde `main.js`, alimentado por
  `flags.anomaly`; el texto accesible es «Anomalía abierta · A7» o
  «N anomalías abiertas · A7 · A2» (`role="img"` + `aria-label`). Se controla
  con la clase `vv-anomaly-badge--on` (nunca con el atributo `hidden`, que ya
  causó el fallo de F149.7).
- **Sin clics**: el icono usa `pointer-events: none`; el nombre sigue abriendo
  la ficha.
- **Escena**: `scene/room-lantern.js` ya no crea el grupo `room-beacon-*` ni usa
  `CylinderGeometry`/`SphereGeometry`/`ConeGeometry` para la anomalía; se
  eliminó también `COLORS.anomaly`.
- **Verificación**: `api/tests/Unit/anomaly-badge.test.js` (22), fase **28** de
  `api/bin/verify-f149.sh` y Playwright `room-effects.spec.js` (el test de
  anomalía comprueba el triángulo, el orden respecto al rótulo y la ausencia de
  la baliza 3D). Sin migración, sin endpoints, sin Tuya y sin pollers.

### F196.1 — La ráfaga de aristas se apaga aunque llegue un estado «sin presencia»

- **El fallo**: tras una ráfaga de «sigue alguien» (`LATCHED`), si llegaba un
  estado `NONE` dentro de la ventana de 3,5 s, las aristas rojas quedaban
  encendidas para siempre. Lo destapó el E2E `room-effects` (F195).
- **Causa**: el ticker de `main.js` solo animaba la sala si el estado **nuevo**
  pedía animación (`presence.edges`, contadores, luz sin confirmar o anomalía).
  Con `NONE` no había motivo y el bucle se paraba sin ejecutar el apagado.
- **Arreglo**: `room-lantern.js` expone `needsTick(now)`, que pide frame
  mientras la ventana siga viva **o** las aristas sigan visibles. El ticker lo
  suma a sus motivos, así que la sala se anima hasta que `setPresenceEdges`
  oculta las aristas; después `needsTick` da `false` y el bucle se detiene como
  antes. (Solo con la ventana no bastaba: el frame que caía justo al vencer el
  plazo se saltaba el `update()` que apaga.) La ventana y el fundido no cambian.
- **E2E**: en headless la escena puede correr a ~1 fps, así que el test de F195
  en `room-effects.spec.js` **sondea** (`expect.poll`, 20 s) en lugar de esperar
  4,2 s fijos; antes fallaba por tiempo, no por el apagado.
- **Verificación**: `api/tests/Unit/lantern-flash-tick.test.js` (8), fase 27 de
  `api/bin/verify-f149.sh` y Playwright `room-effects.spec.js`. Sin migración,
  sin endpoints, sin Tuya y sin pollers.

### F197 — Estado verídico de la luz (RF-F197.1…RF-F197.10)

- **Motivo**: el panel mostraba la bombilla «encendida» con el último
  `switch_state` histórico aunque después hubiera una orden sin confirmar.
  HOTEL7: reporte `ON` del 30/11 y orden `OFF` del 01/12 sobre un switch
  inalcanzable; el panel afirmaba `ON` y ocultaba que no había evidencia.
- **Proyección única**: `App\Domain\Devices\SwitchStateTruth::project()`
  (puro). Separa `reported_state`/`reported_at` (último hecho físico),
  `requested_state`/`requested_at` (última orden) y `state` (estado actual).
  `verification_status` ∈ `CONFIRMED|REPORTED|PENDING|UNREACHABLE|CONFLICT|
  NO_DATA|INVALID_TIMELINE`. Sin evidencia `state = null`; nunca se reutiliza
  el reporte anterior como actual.
- **Ordenación temporal**: `SwitchService` captura `commanded_at` **antes** de
  publicar (turnOn/turnOff y por pack), para que un reporte durante la
  publicación no parezca anterior a su orden. Un fallo de publicación no
  persiste nada.
- **Reportes repetidos**: `ZigbeeSwitchStateService` sigue deduplicando el
  valor, pero refresca `switch_state_at` cuando el reporte real es más nuevo
  (un `ON` físico tras una orden `OFF` ya no se pierde como duplicado).
- **Consumidores**: `RoomControlStatusService`, `MapRoomViewBuilder`,
  `RoomLiveController`, `EventStreamController` y `RoomControlController`
  usan la misma proyección. `POST /rooms/{id}/light` responde `200` solo con
  `command_confirmed`, `202` si se publicó sin confirmar y `502` si falló.
- **UI**: panel (chip, KPI y cajón) muestra «sin confirmar», el último reporte
  con su hora, la orden y la conectividad; con estado desconocido el chip abre
  el detalle y **no alterna a ciegas** (acciones explícitas Encender/Apagar).
  Dashboard y Vía Valentia no iluminan una luz no verificada; el badge muestra
  `ON?`/`OFF?` solo como reporte histórico.
- **Compatibilidad**: `state_at`, `last_command`, `commanded_at` y
  `confirmed` se conservan como alias; `state` pasa a ser el estado verificable.
- **Verificación**: `php tests/Unit/SwitchStateTruthTest.php` (36),
  `RoomControlTest` (42), `ZigbeeSwitchStateServiceTest` (26),
  `room-visual.test.js` (122) y BLOCK 123 del runner (sala `TST-*`, purgada).
  Regresión: **2286 passed / 22 failed / 17 skipped**; los 22 fallos son
  ambientales/preexistentes (F149 con el plano en 22 asignaciones, F147 estado
  de antenas, F91/F108 ingress, F87 timer, F118 restore, F152 huecos, A2 y C
  auto-lock) y ninguno toca la luz. Sin migración, sin Tuya y sin pollers.

### F199 — El evento de puerta dice si se abrió o se cerró

- **Motivo**: en `/panel → Habitaciones → 👥 Ocupaciones` cada movimiento de
  puerta mostraba «Dirección desconocida». El dominio guardaba
  `direction=UNKNOWN` (el sensor no puede demostrar si la persona entra o sale)
  y el panel rellenaba ese hueco con ese texto.
- **Estado físico (RF-F199.1)**: la cronología muestra el hecho verificable:
  `DOOR_OPENED` → «Puerta abierta», `DOOR_CLOSED` → «Puerta cerrada». El sentido
  entrada/salida solo se pinta cuando un evento lo declara (`CREDENTIAL_ACCEPTED`,
  `PRESENCE_CONFIRMED`, `VACANCY_*`); si no, no se inventa nada.
- **Registro (RF-F199.2)**: `RoomOccupationService::recordDoorState($roomId,
  $occurredAt, 'OPEN'|'CLOSED', $sourceKey, $presenceEventId)`; `recordDoorMovement`
  queda como alias de `OPEN`. `IotSessionService::shouldRecordDoorState()` es el
  predicado único (`!SIMULATED`, `!door_repeat`, evento persistido, `PROXIMITY`
  con el valor pedido) y `shouldRecordDoorClose()` lo aplica al cierre.
- **Sin fantasmas (RF-F199.3)**: un `CLOSED` **solo** se adjunta a una ocupación
  activa; si no hay ninguna, no se escribe nada (cerrar la puerta no demuestra
  entrada). No graba clip ni enciende luz. La apertura mantiene F191.
- **Conteos**: `movements` cuenta solo aperturas (`DOOR_MOVEMENT` + `DOOR_OPENED`),
  así que el cierre de un mismo ciclo no duplica la cifra.
- **Histórico**: las filas `DOOR_MOVEMENT` se conservan y se siguen mostrando
  como «Movimiento de puerta»; `bin/occupation-door-repeat-audit.php` reconoce
  `DOOR_OPENED` como la misma evidencia y `bin/occupation-audit.php` ancla los
  cortes a los tipos nuevos.
- **UI**: `panel-v2.js` (panel CRM) y `viavalentia/js/model/occupation-list.js`
  (plano) comparten los textos; la confianza `UNKNOWN` deja de mostrarse.
- **Verificación**: `php tests/Unit/DoorStateOccupationTest.php` (24),
  `occupation-list.test.js` (79), `RoomOccupationContractTest`,
  `DoorRepeatOccupationTest` y BLOCK 110 del runner ampliado (apertura y cierre
  en el mismo episodio, cierre huérfano sin ocupación y panel sin el texto
  antiguo). **Sin migración, sin Tuya y sin pollers.**

### F200 — Los eventos repetidos ocupan una sola fila en la cronología

- **Motivo**: al desplegar una ocupación en `/panel → Habitaciones → 👥
  Ocupaciones` (y en el plano de Vía Valentia) cada «Presencia confirmada»
  ocupaba una fila; una ocupación real acumulaba decenas seguidas y escondía el
  resto de la cronología.
- **Agrupación**: solo las series **consecutivas** idénticas en **tipo +
  sentido + confianza**. La fila muestra «fecha de la primera → fecha de la
  última» y **N veces**. Un evento distinto corta la serie; los iguales no
  consecutivos no se mezclan. Un evento sin tipo no se agrupa.
- **Vídeo**: un evento con `clips` no vacío (aunque el clip esté en
  preparación) **nunca** se agrupa; conserva su fila y su reproductor.
- **Lógica única**: `api/public/assets/occupation-events.js` (UMD,
  `VVOccupationEvents.group`), compartida por `panel-v2.js` y
  `viavalentia/js/ui/interaction.js`. Se aplica también a `legacy_events`.
- **Contrato**: sin cambios; la API sigue devolviendo todos los eventos. Sin
  migración, sin Tuya y sin pollers.
- **Verificación**: `occupation-events.test.js` (45),
  `RoomOccupationContractTest` (guardias de uso compartido), fase 26 de
  `verify-f149.sh` y `docs/ops-viavalentia.md` §F200.
### F201 — Ciclo físico de entrada y unión de ocupaciones partidas

- **Motivo**: PROTO2, 2026-12-01 20:53:33 local. La puerta abrió, el radar
  detectó presencia 169 ms después, pero la ocupación provisional caducó a los
  20 s mientras la puerta seguía abierta. Al cerrar (20:54:11) el motor confirmó
  la entrada y creó una segunda ocupación. El radar no llegó tarde: el plazo fijo
  ignoraba el ciclo físico.
- **Ciclo**: `room_occupations.entry_cycle_state` recorre
  `AWAITING_DOOR → OPEN → CLOSED → CONFIRMED/EXPIRED`. La ocupación no caduca
  mientras la puerta está abierta (tope absoluto de 10 min, no renovable con
  heartbeats). Al cerrar queda una guarda de 60 s para que el motor confirme la
  **misma** ocupación. Una credencial espera 10 min a que la puerta abra.
- **Valores**: `ROOM_OCCUPATION_CREDENTIAL_WAIT_SECONDS=600`,
  `ROOM_OCCUPATION_OPEN_CAP_SECONDS=600`,
  `ROOM_OCCUPATION_CLOSE_GUARD_SECONDS=60`,
  `ROOM_OCCUPATION_CYCLE_ENABLED=true` (rollback sin revertir código).
- **Motivos**: `credential_not_used`, `open_cycle_expired`,
  `entry_not_confirmed_after_close`. `expirePending` revalida el plazo bajo
  bloqueo para no cerrar una fila ampliada por otra transacción.
- **Auditor**: `OccupationLostEntryAuditor` (puro) clasifica parejas
  `ENTRY_NOT_CONFIRMED → OCCUPIED/COMPLETED` con presencia, cierre
  correlacionado, sin apertura intermedia ni credencial nueva en el destino.
- **Unión**: `OccupationMergePlanner` agrupa por destino y conserva el inicio
  más antiguo; `OccupationMergeService` mueve eventos, participantes y vínculos
  de cámara, elimina el `ENTRY_TIMEOUT` artificial, borra el origen y verifica
  integridad. Snapshot + auditoría + rollback; `--apply` solo alta confianza.
- **CLI**: `php bin/occupation-merge.php [--days=30] [--from=] [--to=]
  [--room=] [--include-medium] [--json=] [--apply] [--rollback=]`.
- **Datos (2026-12-02)**: el dry-run encontró **19 parejas de alta confianza**
  (15 por credencial, 4 por sensores) y **3 medias** (HOTEL4 388/389→575 sin
  cierre correlacionado y HOTEL7 397→398). Se aplicaron **18 operaciones** que
  absorbieron las 19 parejas (474 y 475 → 476); después el dry-run queda con
  **0 altas, 3 medias y 0 operaciones**. PROTO2 680→681 queda como una sola
  ocupación 681 con `opened_at=2026-12-01 19:53:33.972` y
  `confirmed_at=2026-12-01 19:54:11.944`.
- **Integridad**: 0 eventos huérfanos, 0 salas con dos activas, 0 fallos de
  unión. Snapshots y manifiesto en `api/run/`.
- **Verificación**: `EntryCyclePolicyTest` (20),
  `OccupationLostEntryAuditorTest` (16), `OccupationMergePlannerTest` (9),
  `tests/Integration/F201RoomOccupationCycleTest.php` (30) y BLOCK 124.
  Regresión completa pendiente de la corrida de esta sesión. Sin Tuya y sin
  pollers.

### F199.1 — El histórico de puerta también dice si se abrió o se cerró

- **Motivo**: F199 solo escribía el estado físico en las filas **nuevas**.
  Las 1.476 filas históricas seguían como `DOOR_MOVEMENT` y, al retirar el
  texto genérico, la cronología de `/panel → 👥 Ocupaciones` se quedaba sin
  nada para ellas. La evidencia del estado ya estaba en el `presence_events`
  vinculado (`PROXIMITY` = `OPEN`/`CLOSED`), solo no se usaba.
- **Lectura (RF-F199.1.1)**: `RoomOccupationService::doorStateOf()` deriva el
  estado de los tipos nuevos o del evento de presencia (`LEFT JOIN` en
  `eventsWithClips`), y el detalle publica `door_state` de forma aditiva. Sin
  evidencia devuelve `null` y no se inventa nada.
- **UI (RF-F199.1.2)**: `panel-v2.js` y `viavalentia/js/model/occupation-list.js`
  rotulan con el evento completo: `DOOR_OPENED`/`DOOR_CLOSED` o, en filas
  históricas, su `door_state` («Puerta abierta/cerrada»). `DOOR_MOVEMENT` sin
  evidencia sigue «Movimiento de puerta».
- **Relleno (RF-F199.1.3)**: `bin/occupation-door-state-backfill.php`
  (`--dry-run` por defecto, `--apply`, `--room=CODE`, `--json`, `--rollback`)
  normaliza `DOOR_MOVEMENT` → `DOOR_OPENED`/`DOOR_CLOSED` según la presencia y
  guarda `meta.door_state`. Planificador puro `OccupationDoorStatePlanner`,
  snapshot en `api/run/` y `audit_log`
  (`occupation_door_state_backfilled`). Idempotente; no toca filas sin
  evidencia.
- **Datos (2026-12-02)**: dry-run sobre producción → **1.476 filas, todas
  aperturas** (0 cierres; ninguna sin evento de presencia). Ninguna fila se
  toca sin evidencia.
- **Verificación**: `php tests/Unit/DoorStateOccupationTest.php` (37),
  `occupation-list.test.js` (82), `RoomOccupationContractTest` (106) y BLOCK
  110 ampliado (fila histórica con `door_state`, detección dry-run,
  normalización y rollback en la sala `TST-*`). Sin Tuya y sin pollers.

### F202 — Ocupación veraz: salida sin auto-cancelación y puerta abierta

- **Motivo**: PROTO2 (ocupación 605, 01/12 01:21 local) mezcló la estancia de
  la noche con la visita de la mañana (6 h 55 min), con 38 «Presencia
  confirmada · Entrada», 4 aperturas cacheadas y una salida cancelada 4 min
  después del cierre real. La ocupación solo cerró con un `CLOSED` repetido
  21 min más tarde.
- **Auto-cancelación de la salida**: el motor marcaba `last_activity_at` con
  la trama **ABSENT** porque la ventana de 5 s del radar aún contenía la
  presencia que acababa de terminar. La política v2 lo leía como «alguien
  quedó» y volvía a `OCCUPIED` al vencer la calma. Ahora:
  - `StandardOccupancyEngine` y el `mutate` legacy solo marcan actividad con
    `PRESENT`;
  - la actividad solo cancela la salida si ocurrió **dentro de la calma**
    (`last_activity > vacancy_deadline − quiet`).
- **Puerta abierta + ausencia sostenida (F202)**: `STANDARD_DOOR_OPEN_VACANCY_SECONDS`
  (def. 1800; `0` desactiva). Con `DOOR_OPEN`, radar sano, `ABSENT`, sin
  actividad reciente, **sin estancia activa** y sin acceso pendiente, la
  ocupación pasa a `VACANT_CONFIRMED` con motivo `door_open_long_absence` y se
  cierra con `close_reason=door_open_long_absence`. La revisión se programa en
  `vacancy_deadline` y compite con el auto-saneo de puerta abierta 3 h.
- **República cacheada**: un `OPEN` repetido (`door_repeat`) ya no reinicia
  `last_open_at`; el auto-saneo de 3 h cuenta desde la apertura real.
- **Entradas repetidas**: `RoomOccupationService::recordOccupancyConfirmed()`
  solo inserta `PRESENCE_CONFIRMED` al nacer la ocupación o al confirmar una
  entrada pendiente. Las vueltas de `OCCUPANCY_UNCERTAIN` a `OCCUPIED` ya no
  crean una «entrada» por cada parpadeo del radar.
- **Recorte histórico**: `bin/occupation-trim.php --occupation=ID --cut=...
  [--cut=...] [--open-at=...] [--reason-by-index=0=...,1=...]
  [--drop-presence-event=ID ...] [--apply]` usa `OccupationSplitService`
  (closed/open), deja un hueco exacto entre episodios y retira artefactos
  cacheados con sus clips (snapshot y rollback). Dry-run por defecto.
- **UI**: `panel-v2.js` traduce el motivo (`Vacío por ausencia con la puerta
  abierta`).
- **Sin migración, sin Tuya y sin pollers.**
- **Verificación**: `F202OccupationTruthTest` (27), `StandardOccupancyPolicyTest`
  (56), `StandardOccupancyV2Test` (83), `StandardOccupancyEngineTest` (46),
  `OccupationBackfillPlannerTest` (25), `DoorStateOccupationTest`,
  `DoorRepeatOccupationTest`, `RoomOccupationContractTest` y la regresión
  completa.


### F203 — Actividad física sin estancia

- **Motivo**: entre el 2 y el 3 de diciembre PROTO2 registró tres aperturas de
  puerta sin ninguna estancia. El sistema las guarda en `presence_events` pero
  no las muestra en ningún listado porque no consolidaron estancia, así que una
  actividad potencialmente anómala quedaba invisible.
- **Criterio**: apertura `PROXIMITY=OPEN` aplicada sin estancia vigente en ese
  instante (`stays.status <> 'CANCELED'` y rango de reserva cubriendo la hora).
  La ocupación física abierta se publica como contexto (`open_occupation_id`),
  no como motivo para ocultarla: el histórico del panel se basa en estancias.
- **Clasificación** (`UnattendedActivityClassifier`, pura): `review` para
  repetición de `OPEN` (`repeat_open`), apertura sin cierre (`no_close`), ciclo
  sin presencia (`no_presence`) y presencia < 60 s (`presence_brief`);
  `info` para ciclo completo sin estancia (`cycle_without_stay`) y cierre con
  credencial (`closed_with_credential`).
- **Servicio** (`UnattendedActivityService`, solo lectura): una proyección sobre
  `presence_events`, `access_events`, `key_access_events`, `stays` y
  `room_occupations`. Ventana de contexto de 6 h para conocer el estado previo
  de la puerta y credenciales a ±2 min. Sin tablas nuevas.
- **Dónde se ve**:
  - `GET /api/v1/analytics/unattended-activity` (nuevo, `rooms:read`).
  - Cajón de la sala en `/panel`: tarjeta **Actividad sin estancia** con nivel,
    cierre, presencia, contexto y motivo.
  - Listado de habitaciones: chip ⚠ junto al estado de la puerta con la última
    actividad.
  - `Análisis → Registro de eventos`: badge en cada apertura y filtro
    **Solo actividad sin estancia** (`without_stay=1`).
  - Plano 3D / Vía Valentia: fila **Sin estancia** en la ficha con la última
    apertura de las 72 h.
- **PROTO2 (2–3 dic)**: las tres señales (2 dic 20:20 y 20:22, 3 dic 06:43
  local) aparecen como `review`/`repeat_open`, porque la puerta figuraba abierta
  desde el 1 de diciembre y no hay `CLOSED` posterior. No se presentan como tres
  entradas confirmadas.
- **Sin migración, sin Tuya y sin pollers.** Verificación:
  `php tests/Unit/UnattendedActivityClassifierTest.php` (25) y BLOCK 125.


### F205 — QR de huésped con llegada infinita

- **Motivo**: un QR recién emitido caducaba a los 15 minutos si el huésped no había
  escaneado aún (`QR_ARRIVAL_WINDOW_MINUTES=15`), obligando a reimprimir el ticket.
- **Cambio**: la ventana de llegada pasa a ser **ilimitada por defecto**
  (`QR_ARRIVAL_WINDOW_MINUTES=0` o ausente). Un QR sin usar se puede consumir en
  cualquier momento; una vez usado, la ventana de uso sigue siendo
  `first_used_at + duracion_minutos` (`qr_credentials.valid_until`). Con llegada
  ilimitada se persiste `qr_credentials.expires_at = NULL` (migración `0175`),
  la respuesta de emisión devuelve `expires_at: null`, el token se sella con un
  `exp` centinela (`iat + QrWindows::TOKEN_EXP_FALLBACK_SECONDS`, 10 años) y el
  validador no aplica el chequeo de `exp` del token ni el de `expires_at` NULL;
  una fila legacy que aún tenga `expires_at` no nulo (emitida con ventana finita)
  conserva su caducidad original. `qr_status.arrival_deadline` es `null` y el
  `qr_text` reconstruido usa el mismo centinela. El panel muestra «Sin caducidad» cuando no hay fecha. Una reserva
  cuyo QR nunca se usa no se libera automáticamente (decisión del operador).
- **Rollback**: poner `QR_ARRIVAL_WINDOW_MINUTES=15` en `api/.env` restaura la
  ventana finita clásica sin tocar código. Verificación:
  `php tests/Unit/QrArrivalWindowTest.php`, `QrIssueServiceTest.php`,
  `QrValidateServiceTest.php`, `QrTestControllerTest.php`, `QrTokenizerTest.php`
  y BLOCK 126 del runner. Sin Tuya y sin pollers nuevos.

### F204 — Vigilancia y recuperación del Zigbee del hotel

- **Incidente (2026-12-09 13:20:56Z)**: `zigbee2mqtt/bridge/state` pasó a
  `offline`; el NCP EFR32MG24 del Dongle-M (`192.168.1.7`) entró en bucle
  `ASH connected → EZSP started → RESET_SOFTWARE/HOST_FATAL_ERROR` y Z2M se
  reinicia cada ~27 s. El broker, el túnel y los workers del VPS seguían sanos,
  así que `health/deep` decía `healthy`. Los reinicios por software del MG24 y
  del Dongle completo no lo recuperaron; queda `needs_physical`.
- **Detección (API)**: `ZigbeePipelineStatusReader` lee el fichero
  `zigbee-bridge-status*.json` (bridge-watch F150) junto al del ingress;
  `ZigbeePipelineHealth` añade `STATE_Z2M_OFFLINE` (`z2m_offline`, no sano,
  motivo `z2m_offline`) con `bridge_state`, `bridge_state_at` y
  `bridge_age_seconds`. `health/deep` expone `checks.zigbee.bridge_state`,
  `bridge_state_at`, `z2m_online` y pasa a `degraded` con el warning
  `prod: z2m_offline`. Un fichero de bridge ausente no degrada (compatibilidad).
- **Hotel (`ops/hotel-zigbee/`)**: `dongle_ctrl.py` (WebSocket `/api/ws`,
  contraseña de panel en `/etc/cerraduras/dongle-m.pass` 0600, `reboot
  mg24|esp32|all`, `info`); `zigbee-watchdog.py` (decide puro + escalera con
  cooldowns: restart contenedor con rotura de bucle, reboot MG24, reboot Dongle,
  `needs_physical`; estado JSON atómico en
  `/var/lib/cerraduras-zigbee-watchdog/state.json`);
  `cerraduras-zigbee-watchdog.service` e `install.sh`; guía en
  `ops/hotel-zigbee/README.md`.
- **Sin migración, sin Tuya y sin polling de sensores.** Verificación:
  `php tests/Unit/ZigbeePipelineHealthTest.php`,
  `python3 -m unittest discover -s ops/hotel-zigbee -p 'test_*.py'` y
  `health/deep` en vivo.

### F206 — Listado ligero de disponibilidad de habitaciones

- **Endpoint**: `GET /api/v1/rooms/availability` (`rooms:read`, solo lectura) →
  `{generated_at, rooms:[{room_id, code, state}]}` por sala `STANDARD`,
  ordenado por `rooms.code`.
- **Estados** (`state`): `UNAVAILABLE` (`rooms.status` `CLEANING` u
  `OUT_OF_SERVICE`), `OCCUPIED` (huésped dentro, trabajadores dentro o estancia
  `OCCUPIED`/`OVERSTAY`), `RESERVED` (estancia `RESERVED`) y `FREE` (resto,
  también salas sin pack ni dispositivos).
- **Huésped dentro**: presencia `PRESENT` con edad ≤ `PRESENCE_STALE_SECONDS`
  (def. 180) o `stays.entry_confirmed_at`; una ocupación sin confirmar sigue
  `OCCUPIED` mientras la estancia esté abierta.
- **Código**: `api/src/Domain/Rooms/RoomAvailabilityState.php` (puro),
  `RoomAvailabilityService.php` (una consulta local),
  `api/src/Http/Controllers/RoomAvailabilityController.php` y ruta estática
  antes de `/api/v1/rooms/{id}/status`.
- **Verificación**: `php api/tests/Unit/RoomAvailabilityStateTest.php` (32) y
  BLOCK 127 del runner (401/403/200, forma, solo `STANDARD` y orden igual al de
  la BD, los cuatro estados con una sala `TST-AV-*` purgada).
- Sin migración, sin Tuya y sin pollers.
