# F139 — Prueba de consulta directa al radar (oficina)

Fecha: 2026-11-16 · Ámbito: **solo oficina** (`dev-zb-presencia`, IEEE
`0xa4c138718a950dcf`). Producción y hotel no se tocaron.

## Qué se probó

1. Copia de seguridad del conversor y de `configuration.yaml` del Zigbee2MQTT
   de oficina (`/opt/cerraduras-zigbee-dev/data/zigbee2mqtt/backups/`).
2. Conversor temporal que añade **una** orden `distance_query`:
   - solo por orden MQTT manual (nunca desde `configure` ni desde eventos);
   - mínimo 5 s entre consultas y máximo 20/hora;
   - envía `manuSpecificTuya.dataQuery` una sola vez, sin reintentos propios.
3. `log_level: debug` temporal y dos consultas separadas.

## Resultado

- La orden **llega al dispositivo**: `manuSpecificTuya.dataQuery({})` y el
  coordinador confirma `ezspMessageSentHandler: status=OK` (DIRECT).
- El radar **no devuelve ningún dato**: en los ~60 s posteriores a cada
  consulta solo emitió `commandDataReport` con **DP 104 (iluminancia)**.
- Hallazgo adicional: mientras el radar mantiene `PRESENT`, **deja de emitir
  DP1 y DP9 por completo**. En esta sesión el contador DP9 quedó fijo en
  `200029` (2,300 m cacheados) durante minutos, con el radar detectando.

## Interpretación

- `dataQuery` se entrega, pero este MCU no responde a la consulta (al menos con
  un objetivo presente). Coincide con F108 (`DELIVERY_FAILED` en esa red) y
  confirma la decisión de **no depender de consultas**.
- La ausencia de DP1/DP9 mientras hay objetivo explica por qué la señal útil es
  la transición y no un flujo continuo.

## Restauración

- Conversor temporal eliminado; `log_level: info`; Zigbee2MQTT reiniciado.
- El estado retenido del dispositivo en Zigbee2MQTT conserva
  `distance_query: sent|2`. Es cosmético, solo afecta a la oficina y el mapa
  del canal DEV no mapea ese atributo.

## Pendiente

Repetir la consulta **con el radar en ABSENT** (persona fuera del alcance) para
descartar que solo responda en reposo. Si tampoco responde, la consulta directa
queda descartada definitivamente para este modelo.
