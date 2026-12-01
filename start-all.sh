#!/usr/bin/env bash
# =============================================================================
# start-all.sh — Arranca API + WS-VB6 + workers de fondo (instancia única)
#
# Uso:
#   bash /root/cerraduras/start-all.sh
#
# Requisitos (solo una vez):
#   sudo ufw allow 8080/tcp
#   sudo ufw allow 8081/tcp
#
# URLs:
#   API:            http://92.113.151.136:8080/api/v1/health
#   WS-VB6:         http://92.113.151.136:8081/ws-vb6/v1/health
#   Dashboard:      http://92.113.151.136:8080/dashboard?room=1
#
# Fase 41 / TSK-F41-16:
#   - Llama primero a stop-all.sh (parada determinista) para garantizar que NO
#     quedan wrappers huérfanos ni instancias duplicadas.
#   - Cada worker corre en UN wrapper supervisado (`setsid`) que escribe su PID
#     (= PGID) en api/run/<worker>.pid. Si el PID ya vive, no se relanza.
#   - Incluye anomaly-scanner y overstay-scan.
#   - La parada se documenta en stop-all.sh (nunca toca `php -S`).
# =============================================================================
set -u

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
API_DIR="$SCRIPT_DIR/api"
WS_DIR="$SCRIPT_DIR/ws-vb6"
LOG_DIR="$API_DIR/logs"
RUN_DIR="$API_DIR/run"
mkdir -p "$LOG_DIR" "$RUN_DIR"

# F47 (RF-55): fuente única del pool de workers. DEBE coincidir con los units
# systemd; si diverge, el fallback manual reintroduce la degradación SSE de F46
# (pool agotado por SSE zombie → panel a polling lento).
#   cerraduras-api.service  → PHP_CLI_SERVER_WORKERS=16
#   cerraduras-wsvb6.service → PHP_CLI_SERVER_WORKERS=8
API_WORKERS=16
WSVB6_WORKERS=8
API_FALLBACK_PID=""

echo "=== Cerraduras Hotel — Start All ==="

# ── PID helpers (instancia única) ────────────────────────────────────────────
pid_alive() { [ -n "${1:-}" ] && kill -0 "$1" 2>/dev/null; }

pid_running() {
  local pf="$1" marker="$2" pid
  [ -f "$pf" ] || return 1
  pid="$(cat "$pf" 2>/dev/null || true)"
  [ -n "$pid" ] || return 1
  pid_alive "$pid" || { rm -f "$pf"; return 1; }
  # El PID debe ser realmente nuestro wrapper (evita reutilización de PID).
  grep -qa -- "$marker" "/proc/$pid/cmdline" 2>/dev/null || return 1
  return 0
}

worker_pid() { cat "$RUN_DIR/$1.pid" 2>/dev/null || true; }

# ── Lanza un worker dentro de UN wrapper supervisado con PID file ────────────
#   launch <nombre> <comando> <tick_seg> <logfile>
#   El wrapper corre con cwd=API_DIR, así que las rutas pueden ser relativas.
launch() {
  local name="$1" cmd="$2" tick="$3" logfile="$4"
  local pf="$RUN_DIR/$name.pid"
  if pid_running "$pf" "$name"; then
    echo "       $name: ya corriendo (pid $(worker_pid "$name")) — skip"
    return 0
  fi
  # setsid → nueva sesión; $$ == PID == PGID. El trap permite parada limpia.
  setsid bash -c "echo \$\$ > '$pf'; trap 'exit 0' TERM INT; while true; do $cmd >> '$logfile' 2>&1; sleep $tick; done" >/dev/null 2>&1 &
  sleep 0.3
  echo "       $name: pid $(worker_pid "$name")"
}

echo "[1/8] Parada determinista previa (stop-all.sh)..."
if [ -f "$SCRIPT_DIR/stop-all.sh" ]; then
  bash "$SCRIPT_DIR/stop-all.sh" || echo "       (stop-all.sh reportó residuales — revisar)"
else
  echo "       (stop-all.sh no encontrado — se omite la parada determinista)"
fi

echo "[2/8] API + WS-VB6 via systemd..."
systemctl restart cerraduras-api cerraduras-wsvb6 2>/dev/null || {
  # Fallback: systemd units not installed — launch manually.
  # F47 (RF-55.1.2): mismos valores que los units (API=$API_WORKERS, WS-VB6=$WSVB6_WORKERS).
  echo "       (systemd units missing — starting manually; pool API=$API_WORKERS, WS-VB6=$WSVB6_WORKERS)"
  cd "$API_DIR"
  mkdir -p /tmp/opcache-cache
  PHP_CLI_SERVER_WORKERS=$API_WORKERS php -d opcache.file_cache=/tmp/opcache-cache -d opcache.file_cache_only=1 -S 0.0.0.0:8080 -t public public/index.php >> logs/php-server.log 2>&1 &
  API_FALLBACK_PID="$!"
  echo "       API PID: $API_FALLBACK_PID"
  cd "$WS_DIR"
  PHP_CLI_SERVER_WORKERS=$WSVB6_WORKERS php -d opcache.file_cache=/tmp/opcache-cache -d opcache.file_cache_only=1 -S 0.0.0.0:8081 -t public public/index.php >> logs/php-server.log 2>&1 &
  echo "       WS-VB6 PID: $!"
}

cd "$API_DIR"

echo "[3/8] Guardia anti-Tuya (F122 — retirado)..."
# F122: Tuya fue retirada por completo. Ningún consumer, webhook, poller ni
# sonda de nube puede quedar activo. Zigbee llega por push vía ingress/spool.
systemctl disable --now cerraduras-pulsar-consumer 2>/dev/null || true
systemctl disable --now cerraduras-presence-poller 2>/dev/null || true
pkill -f 'tuya-pulsar-consumer' 2>/dev/null || true
pkill -f 'tuya-presence-poller\.js' 2>/dev/null || true
if [ -f "$API_DIR/.env" ] && grep -q '^TUYA_ACCESS_ID=' "$API_DIR/.env" 2>/dev/null; then
  echo "       ⚠ F122: TUYA_ACCESS_ID sigue en api/.env — retíralo (Tuya no se usa)"
fi
echo "       sin consumer/poller de Tuya: Zigbee por push OK"

echo "[4/8] Workers de fondo (systemd: exit-scan, overstay-scan, outbox-worker, anomaly-scanner, zigbee-transfers, hotel-clip-uploader)..."
if systemctl restart cerraduras-worker@exit-scan cerraduras-worker@overstay-scan \
     cerraduras-worker@outbox-worker cerraduras-worker@anomaly-scanner \
     cerraduras-worker@zigbee-transfers cerraduras-worker@hotel-clip-uploader 2>/dev/null; then
  echo "       workers: systemd arrancados (Restart=always)"
else
  echo "       (units cerraduras-worker@ ausentes — wrappers de respaldo)"
  launch "exit-scan" "php bin/exit-scan.php" 2 "$LOG_DIR/exit-scan.log"
  launch "overstay-scan" "php bin/overstay-scan.php" 60 "$LOG_DIR/overstay-scan.log"
  launch "outbox-worker" "php bin/outbox-worker.php" 30 "$LOG_DIR/outbox-worker.log"
  launch "anomaly-scanner" "php bin/anomaly-scanner.php" 5 "$LOG_DIR/anomaly-scanner.log"
  launch "zigbee-transfers" "php bin/zigbee-transfer-worker.php" 2 "$LOG_DIR/zigbee-transfers.log"
  launch "hotel-clip-uploader" "php bin/hotel-clip-uploader.php" 2 "$LOG_DIR/hotel-clip-uploader.log"
fi

echo "[4b/8] Warehouse recorder (systemd — grabación del almacén, F64)..."
if systemctl restart cerraduras-warehouse-recorder 2>/dev/null; then
  echo "       warehouse-recorder: systemd (pid $(systemctl show -p MainPID --value cerraduras-warehouse-recorder 2>/dev/null))"
else
  echo "       (unit cerraduras-warehouse-recorder ausente — NO se lanza wrapper: evita duplicado)"
fi

echo "[4c/8] Cámaras live MJPEG (systemd — directo del almacén, F70)..."
# F70/RF-80: un servidor Node sirve el RTSP como MJPEG (loopback:8086) y Apache
# lo publica en /almacen-live. Sustituye al iframe de go2rtc (puerto 1984 no
# abierto en ufw → pantalla negra).
if systemctl restart cerraduras-cameras-live 2>/dev/null; then
  echo "       cameras-live: systemd (pid $(systemctl show -p MainPID --value cerraduras-cameras-live 2>/dev/null))"
else
  echo "       (unit cerraduras-cameras-live ausente — NO se lanza wrapper: evita duplicado)"
fi

echo "[4c2/8] Cámaras del hotel — grabador (systemd — F141)..."
# F141: graba 15 s por evento (entrada por credencial y salida por EXIT_VERIFY)
# en todas las cámaras asignadas a la habitación. Sin retención automática.
if [ -f "$API_DIR/bin/hotel-camera-key-init.php" ]; then
  php "$API_DIR/bin/hotel-camera-key-init.php" >/dev/null 2>&1 || true
fi
if systemctl restart cerraduras-hotel-camera-recorder 2>/dev/null; then
  echo "       hotel-camera-recorder: systemd (pid $(systemctl show -p MainPID --value cerraduras-hotel-camera-recorder 2>/dev/null))"
else
  echo "       (unit cerraduras-hotel-camera-recorder ausente — instala docs/systemd/)"
fi

echo "[4d/8] Retención de vídeo de cámaras (systemd timer — 24 h)..."
# Retención unificada: almacén, timbre y hotel. Sustituye al timer diario del
# almacén (se desactiva para no duplicar la purga).
if systemctl enable --now cerraduras-video-retention.timer 2>/dev/null; then
  echo "       video-retention: timer horario activo (24 h)"
  systemctl disable --now cerraduras-warehouse-retention.timer 2>/dev/null || true
else
  echo "       (unit cerraduras-video-retention.timer ausente — ejecutar 'php bin/video-retention.php --hours=24' a mano)"
fi

echo "[4d2/8] Retención de evidencia DP9 del radar (F110)..."
if systemctl enable --now cerraduras-radar-distance-retention.timer 2>/dev/null; then
  echo "       radar-distance-retention: timer diario activo"
else
  echo "       (unit cerraduras-radar-distance-retention.timer ausente — ejecutar 'php bin/radar-distance-retention.php --days=30')"
fi

echo "[4d3/8] Retención de evidencia de órdenes de luz (F112)..."
if systemctl enable --now cerraduras-switch-evidence-retention.timer 2>/dev/null; then
  echo "       switch-evidence-retention: timer diario activo"
else
  echo "       (unit cerraduras-switch-evidence-retention.timer ausente — ejecutar 'php bin/switch-evidence-retention.php' a mano)"
fi

echo "[4d4/8] Retención de ruido de presence_events (F139)..."
# F139: solo se persisten transiciones; el ruido histórico se purga por lotes.
if systemctl enable --now cerraduras-presence-retention.timer 2>/dev/null; then
  echo "       presence-retention: timer diario activo"
else
  echo "       (unit cerraduras-presence-retention.timer ausente — ejecutar 'php bin/presence-events-retention.php --apply' a mano)"
fi

echo "[4e/8] Detector de movimiento de cámaras (systemd — F88/RF-122)..."
# F88: verificación física de presencia por diferencia de frames (local, sin cuota).
if systemctl restart cerraduras-camera-motion 2>/dev/null; then
  echo "       camera-motion: systemd (pid $(systemctl show -p MainPID --value cerraduras-camera-motion 2>/dev/null))"
else
  echo "       (unit cerraduras-camera-motion ausente — NO se lanza wrapper: evita duplicado)"
fi

echo "[4f/8] Zigbee local (ingress MQTT + spool, F91)..."
# Opt-in: sin flags activos no se arranca nada. El broker Zigbee vive en el
# servidor del hotel y este host lo consume por un túnel SSH inverso que se
# inicia desde el hotel (no desde aquí). No hay poller de Tuya; el ingress solo
# consume push MQTT.
ZIGBEE_INGRESS_ON=false
ZIGBEE_SPOOL_ON=false
if grep -qE '^ZIGBEE_INGRESS_ENABLED=(true|1)$' "$API_DIR/.env" 2>/dev/null; then
  ZIGBEE_INGRESS_ON=true
fi
if grep -qE '^ZIGBEE_SPOOL_ENABLED=(true|1)$' "$API_DIR/.env" 2>/dev/null; then
  ZIGBEE_SPOOL_ON=true
fi
if [ "$ZIGBEE_INGRESS_ON" = true ]; then
  if systemctl restart cerraduras-zigbee-ingress 2>/dev/null; then
    echo "       zigbee-ingress: systemd (túnel inverso en servidor hotel)"
  else
    echo "       (unit cerraduras-zigbee-ingress ausente — instala docs/systemd/cerraduras-zigbee-ingress.service)"
  fi
else
  systemctl stop cerraduras-zigbee-ingress 2>/dev/null || true
  echo "       zigbee-ingress: deshabilitado (ZIGBEE_INGRESS_ENABLED=false)"
fi
if [ "$ZIGBEE_SPOOL_ON" = true ]; then
  if systemctl restart cerraduras-zigbee-spool 2>/dev/null; then
    echo "       zigbee-spool: systemd"
  else
    echo "       (unit cerraduras-zigbee-spool ausente — instala docs/systemd/)"
  fi
else
  systemctl stop cerraduras-zigbee-spool 2>/dev/null || true
  echo "       zigbee-spool: deshabilitado (ZIGBEE_SPOOL_ENABLED=false)"
fi
# F147: antenas adicionales con unidades plantilla (si están instaladas).
for unit in $(systemctl list-units --all --no-legend 'cerraduras-zigbee-ingress@*.service' 2>/dev/null | awk '{print $1}'); do
  systemctl restart "$unit" 2>/dev/null && echo "       $unit: reiniciada"
done
for unit in $(systemctl list-units --all --no-legend 'cerraduras-zigbee-spool@*.service' 2>/dev/null | awk '{print $1}'); do
  systemctl restart "$unit" 2>/dev/null && echo "       $unit: reiniciada"
done

sleep 2

echo "Health checks:"
echo -n "  API:     "
curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8080/api/v1/health && echo " OK" || echo " FAIL"
echo -n "  WS-VB6:  "
curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8081/ws-vb6/v1/health && echo " OK" || echo " FAIL"
echo -n "  Dashboard: "
curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8080/dashboard?room=1 && echo " OK" || echo " FAIL"

# F47 (RF-55.2.1): verificación del pool real del API. Cuenta los hijos del
# proceso maestro (systemd MainPID, o el PID del fallback manual). El maestro
# PHP_CLI_SERVER_WORKERS=16 forka exactamente 16 workers.
echo -n "  Pool API: "
api_main="$(systemctl show -p MainPID --value cerraduras-api 2>/dev/null || true)"
if [ -z "$api_main" ] || [ "$api_main" = "0" ]; then
  api_main="$API_FALLBACK_PID"
fi
if [ -n "$api_main" ] && [ "$api_main" != "0" ]; then
  api_pool="$(pgrep -P "$api_main" 2>/dev/null | wc -l | tr -d ' ')"
else
  api_pool="?"
fi
if [ "$api_pool" = "$API_WORKERS" ]; then
  echo "$api_pool/$API_WORKERS OK"
else
  echo "AVISO: pool API=$api_pool (esperado $API_WORKERS) — revisa cerraduras-api.service (F46/F47)"
fi

echo ""
echo "=== Done ==="
echo "  API:            http://92.113.151.136:8080/api/v1/health"
echo "  Dashboard:      http://92.113.151.136:8080/dashboard?room=1"
echo "  WS-VB6:         http://92.113.151.136:8081/ws-vb6/v1/health"
echo ""
echo "Para parar (determinista, garantiza 0 huérfanos):"
echo "  bash $SCRIPT_DIR/stop-all.sh"
