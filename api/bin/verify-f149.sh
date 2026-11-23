#!/usr/bin/env bash
# verify-f149.sh — verificación de las fases del plano 3D «Vía Valentia».
#
#   bash api/bin/verify-f149.sh --phase=0      # fases 0..0 (acumulativo)
#   bash api/bin/verify-f149.sh --phase=3      # fases 0..3
#   bash api/bin/verify-f149.sh --all          # todas las fases
#   bash api/bin/verify-f149.sh --list         # lista de fases
#
# Cada función phaseN imprime PASS/FAIL y devuelve 0 solo si todo pasó.
# Las fases se ejecutan en orden y el script se detiene en la primera que falle.
# Log: api/logs/verify-f149.log
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
API="$ROOT/api"
E2E="$ROOT/tools/map3d-e2e"
SHOTS="${F149_SHOTS:-$API/logs/f149-shots}"
BASELINE="$E2E/baseline/f149-runner-baseline.txt"
LOG="$API/logs/verify-f149.log"
API_BASE="${F149_API_BASE:-http://127.0.0.1:8080}"
TOTAL_PHASES=11

mkdir -p "$API/logs" "$SHOTS"
: > "$LOG"

PASSES=0
FAILS=0
SKIPS=0

log() { printf '%s\n' "$*" | tee -a "$LOG"; }
pass() { PASSES=$((PASSES+1)); log "  PASS  $*"; }
fail() { FAILS=$((FAILS+1)); log "  FAIL  $*"; }
skip() { SKIPS=$((SKIPS+1)); log "  SKIP  $*"; }
title() { log ""; log "=== $* ==="; }

# Ejecuta un comando y lo informa. Uso: check "descripción" comando...
check() {
  local desc="$1"; shift
  local out rc
  out="$("$@" 2>&1)"; rc=$?
  if [ $rc -eq 0 ]; then
    pass "$desc"
  else
    fail "$desc"
    printf '%s\n' "$out" | tail -12 | sed 's/^/        /' | tee -a "$LOG"
  fi
  return $rc
}

# Compara dos valores. Uso: expect_eq "desc" esperado obtenido
expect_eq() {
  if [ "$2" = "$3" ]; then pass "$1 ($3)"; else fail "$1: esperado [$2], obtenido [$3]"; fi
}

http_code() { curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$@"; }

pm_read() { # clave-valor de api/.env
  grep -E "^$1=" "$API/.env" 2>/dev/null | head -1 | cut -d= -f2-
}

mysql_q() { # consulta SQL contra la BD del proyecto
  MYSQL_PWD="$(pm_read DB_PASS)" mysql -h"$(pm_read DB_HOST)" -P"$(pm_read DB_PORT)" \
    -u"$(pm_read DB_USER)" "$(pm_read DB_NAME)" -N -B -e "$1" 2>/dev/null
}


# Espera a que no queden streams SSE activos (slots con expiración futura).
# Uso: wait_map_slots_free [timeout_s]
wait_map_slots_free() {
  local limit="${1:-40}"
  ( cd "$API" && php bin/map-sse-slots.php --wait="$limit" --free >/dev/null 2>&1 )
}


# Ejecuta una suite de Playwright con un reintento (el arranque de Chromium en
# un servidor sin GPU puede fallar de forma transitoria).
# Uso: run_playwright <spec> <logfile>
run_playwright() {
  local spec="$1" logfile="$2"
  if ( cd "$E2E" && F149_SHOTS="$SHOTS" ./node_modules/.bin/playwright test "$spec" >"$logfile" 2>&1 ); then
    return 0
  fi
  sleep 2
  ( cd "$E2E" && F149_SHOTS="$SHOTS" ./node_modules/.bin/playwright test "$spec" >>"$logfile" 2>&1 )
}


# Libera el semáforo SSE. Si un worker quedó atascado (el servidor PHP no
# detecta todas las desconexiones), se reinicia la API una vez: es la operación
# documentada para recuperar el pool.
ensure_no_streams() {
  local limit="${1:-90}"
  wait_map_slots_free "$limit" && return 0
  log "        (reinicio de cerraduras-api para liberar workers SSE atascados)"
  systemctl restart cerraduras-api
  sleep 3
  wait_map_slots_free 45
}

# ---------------------------------------------------------------- FASE 0
phase0() {
  title "FASE 0 — Spec, línea base y andamiaje de verificación"

  for f in requirements design contracts tasks; do
    if grep -q "^# Fase 149" "$ROOT/.specs/specs/$f.md"; then
      pass "spec/$f.md tiene la sección «Fase 149»"
    else
      fail "spec/$f.md no tiene la sección «Fase 149»"
    fi
  done

  # El chequeo es estático, pero se reintenta una vez por si hay una lectura
  # concurrente de los ficheros de spec (merge/edición en curso).
  if ! bash "$ROOT/tools/spec-trace-check.sh" F149 >/tmp/f149-trace.log 2>&1; then
    sleep 1
    bash "$ROOT/tools/spec-trace-check.sh" F149 >/tmp/f149-trace.log 2>&1 || true
  fi
  if grep -q '^RESULT: PASS' /tmp/f149-trace.log; then
    pass "trazabilidad RF ⇄ TSK de F149"
  else
    fail "trazabilidad RF ⇄ TSK de F149"
    tail -6 /tmp/f149-trace.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  if [ -f "$BASELINE" ] && grep -qi '^passed' "$BASELINE" && grep -qi '^failed' "$BASELINE"; then
    pass "línea base del runner presente ($(grep -oiE '^passed *:? *[0-9]+' "$BASELINE" | head -1))"
  else
    fail "falta la línea base en $BASELINE o no tiene los recuentos passed/failed"
  fi

  if [ -d "$E2E/node_modules" ] || [ -x "$E2E/node_modules/.bin/playwright" ]; then
    pass "dependencias de Playwright instaladas"
  else
    fail "faltan las dependencias de Playwright en tools/map3d-e2e (npm install)"
  fi

  run_playwright smoke.spec.js /tmp/f149-smoke.log
  if grep -q "passed" /tmp/f149-smoke.log && ! grep -qE "[0-9]+ failed" /tmp/f149-smoke.log; then
    pass "smoke de Playwright (captura de /dashboard no en blanco)"
  else
    fail "smoke de Playwright"
    tail -15 /tmp/f149-smoke.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  local n
  n=$(grep -cE '^phase[0-9]+\(\) \{' "$0")
  if [ "$n" -eq $((TOTAL_PHASES+1)) ]; then
    pass "el script declara las $TOTAL_PHASES fases (+0)"
  else
    fail "el script declara $n funciones de fase; se esperaban $((TOTAL_PHASES+1))"
  fi
}

phase1() {
  title "FASE 1 — Modelo de datos y planta"

  # ── Units (sin BD) ─────────────────────────────────────────────────
  for t in HotelMapSchemaTest RoomFloorTest RoomKpiScopeTest; do
    if out=$(cd "$API" && php "tests/Unit/${t}.php" 2>&1); then
      if printf '%s' "$out" | grep -q 'Failed: 0'; then
        pass "unit ${t}"
      else
        fail "unit ${t}: hay fallos"
        printf '%s\n' "$out" | tail -8 | sed 's/^/        /' | tee -a "$LOG"
      fi
    else
      fail "unit ${t} terminó con error"
      printf '%s\n' "$out" | tail -8 | sed 's/^/        /' | tee -a "$LOG"
    fi
  done

  # ── Esquema en la BD ───────────────────────────────────────────────
  local floor_col
  floor_col=$(mysql_q "SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='rooms' AND COLUMN_NAME='floor'")
  expect_eq "rooms.floor existe" "1" "$floor_col"

  local existing0
  existing0=$(mysql_q "SELECT COUNT(*) FROM rooms WHERE floor IS NULL")
  expect_eq "ninguna sala con floor NULL" "0" "$existing0"

  for t in map_layouts map_slot_assignments map_assignment_history; do
    local n
    n=$(mysql_q "SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='${t}'")
    expect_eq "tabla ${t} existe" "1" "$n"
  done

  local cov
  cov=$(mysql_q "SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hotel_camera_rooms' AND COLUMN_NAME='coverage'")
  expect_eq "hotel_camera_rooms.coverage existe" "1" "$cov"

  local manual
  manual=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_rooms WHERE coverage='manual'")
  expect_eq "quedan 4 vínculos heredados en manual" "4" "$manual"

  local manual_floor0
  manual_floor0=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_rooms h
      JOIN rooms r ON r.id = h.room_id
     WHERE h.coverage='manual' AND r.floor = 0")
  expect_eq "los vínculos manuales son de salas sin planta (heredados)" "$manual" "$manual_floor0"

  # ── HTTP (misma implementación que BLOCK 112A) ─────────────────────
  local http_out
  if http_out=$(cd "$API" && php bin/f149-http-checks.php --phase=1 2>&1); then
    local ok_line
    ok_line=$(printf '%s\n' "$http_out" | grep -c '^PASS' || true)
    pass "comprobaciones HTTP de la fase 1 (${ok_line} ok)"
  else
    fail "comprobaciones HTTP de la fase 1"
    printf '%s\n' "$http_out" | grep -E '^(FAIL|PASS)' | sed 's/^/        /' | tee -a "$LOG"
  fi

  # ── Panel ──────────────────────────────────────────────────────────
  if grep -q 'id="rmf_floor"' "$API/public/panel/index.html"; then
    pass "el formulario de sala expone la planta"
  else
    fail "el formulario de sala no tiene el campo Planta"
  fi
}
phase2() {
  title "FASE 2 — Plantilla del plano y seed"

  # ── Plantilla y validador ──────────────────────────────────────────
  if out=$(cd "$API" && php bin/map-template-check.php 2>&1); then
    pass "la plantilla del plano es válida"
  else
    fail "la plantilla del plano no valida"
    printf '%s\n' "$out" | tail -10 | sed 's/^/        /' | tee -a "$LOG"
  fi

  for t in MapTemplateValidatorTest MapSeedPlannerTest; do
    if out=$(cd "$API" && php "tests/Unit/${t}.php" 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
      pass "unit ${t}"
    else
      fail "unit ${t}"
      printf '%s\n' "$out" | tail -8 | sed 's/^/        /' | tee -a "$LOG"
    fi
  done

  if out=$(cd "$API" && node tests/Unit/map-template.test.js 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
    pass "paridad PHP⇄JS del validador"
  else
    fail "paridad PHP⇄JS del validador"
    printf '%s\n' "$out" | tail -10 | sed 's/^/        /' | tee -a "$LOG"
  fi

  # ── Seed sintético (apply → idempotencia → rollback) y estado real ─
  local http_out
  if http_out=$(cd "$API" && php bin/f149-http-checks.php --phase=2 2>&1); then
    pass "seed: dry-run, apply, idempotencia y rollback ($(printf '%s\n' "$http_out" | grep -c '^PASS') ok)"
  else
    fail "seed de la fase 2"
    printf '%s\n' "$http_out" | grep -E '^FAIL' | sed 's/^/        /' | tee -a "$LOG"
  fi

  # ── Estado real del hotel ──────────────────────────────────────────
  local n
  n=$(mysql_q "SELECT COUNT(*) FROM rooms WHERE floor IN (2,3,4) AND code REGEXP '^[234][0-2][0-9]$'")
  expect_eq "60 habitaciones creadas con su planta" "60" "$n"

  local layout
  layout=$(mysql_q "SELECT id FROM map_layouts WHERE code='viavalentia'")
  if [ -n "$layout" ]; then
    pass "layout viavalentia existe (id $layout)"
  else
    fail "layout viavalentia no existe: falta aplicar el seed en producción"
  fi

  local links
  links=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_rooms WHERE room_id IN
      (SELECT id FROM rooms WHERE floor IN (2,3,4) AND code REGEXP '^[234][0-2][0-9]$')")
  expect_eq "105 vínculos cámara→habitación" "105" "$links"

  local manual
  manual=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_rooms WHERE coverage='manual'")
  expect_eq "los vínculos manuales previos se conservan" "4" "$manual"
}
phase3() {
  title "FASE 3 — Estado agregado en vivo"
  local key pids code

  for t in MapStreamGateTest MapRoomViewBuilderTest; do
    if out=$(cd "$API" && php "tests/Unit/${t}.php" 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
      pass "unit ${t}"
    else
      fail "unit ${t}"
      printf '%s\n' "$out" | tail -8 | sed 's/^/        /' | tee -a "$LOG"
    fi
  done

  # ── Semáforo de streams SSE (3 abiertos + 1 rechazado) ─────────────
  key=$(awk '$1=="ADMIN-CLI"{print $2}' "$API/seeds/dev_api_keys.txt" 2>/dev/null)
  if ensure_no_streams 120; then
    pids=""
    for i in 1 2 3; do
      curl -sN -m 10 -H "X-API-Key: $key" "$API_BASE/api/v1/map/event-stream" > /dev/null 2>&1 &
      pids="$pids $!"
    done
    # Espera a que los 3 streams estén realmente registrados en el semáforo.
    local waited=0 slots=0
    while [ "$waited" -lt 15 ]; do
      slots=$(cd "$API" && php bin/map-sse-slots.php --count 2>/dev/null | tr -dc '0-9')
      [ "${slots:-0}" -ge 3 ] && break
      sleep 1
      waited=$((waited + 1))
    done
    if [ "${slots:-0}" -ge 3 ]; then
      code=$(curl -s -o /tmp/f149-gate-4th.body -m 5 -w '%{http_code}' -H "X-API-Key: $key" "$API_BASE/api/v1/map/event-stream")
      if [ "$code" = "503" ]; then
        pass "el 4.º stream SSE se rechaza con 503"
      else
        fail "el límite de streams SSE no se aplicó (HTTP $code, slots=$slots)"
        head -c 200 /tmp/f149-gate-4th.body | sed 's/^/        /' | tee -a "$LOG"
      fi
    else
      fail "los 3 streams SSE de prueba no llegaron a abrirse (slots=${slots:-0})"
    fi
    for p in $pids; do kill "$p" 2>/dev/null; done
    wait 2>/dev/null
  else
    fail "el semáforo SSE seguía ocupado por streams anteriores"
    for f in "$API"/run/map-sse/slot-*.json; do
      [ -s "$f" ] && echo "        $(basename "$f"): $(cat "$f")" | tee -a "$LOG"
    done
    code=""
  fi

  # Los streams de prueba terminan solos (25 s) y liberan su slot.
  wait_map_slots_free 40 || true

  # ── Comprobaciones HTTP y paridad con /live ────────────────────────
  local http_out
  if http_out=$(cd "$API" && php bin/f149-http-checks.php --phase=3 2>&1); then
    pass "estado, ETag, layout, paridad y SSE ($(printf '%s\n' "$http_out" | grep -c '^PASS') ok)"
  else
    fail "estado agregado de la fase 3"
    printf '%s\n' "$http_out" | grep -E '^FAIL' | sed 's/^/        /' | tee -a "$LOG"
  fi

  # ── Rendimiento ────────────────────────────────────────────────────
  if out=$(cd "$API" && php bin/map-state-bench.php --n=20 2>&1); then
    pass "$(printf '%s\n' "$out" | grep -E '^state:' | tr -s ' ')"
  else
    fail "rendimiento de /map/state fuera de umbral"
    printf '%s\n' "$out" | tail -5 | sed 's/^/        /' | tee -a "$LOG"
  fi

  # ── Sin regresiones en la tabla de salas ───────────────────────────
  local rooms
  rooms=$(mysql_q "SELECT COUNT(*) FROM rooms WHERE floor IN (2,3,4) AND code REGEXP '^[234][0-2][0-9]$'")
  expect_eq "las 60 habitaciones siguen intactas" "60" "$rooms"
}
phase4() {
  title "FASE 4 — Edición de asignaciones"

  for t in MapAssignmentServiceTest CameraLinkSyncTest; do
    if out=$(cd "$API" && php "tests/Unit/${t}.php" 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
      pass "unit ${t}"
    else
      fail "unit ${t}"
      printf '%s\n' "$out" | tail -8 | sed 's/^/        /' | tee -a "$LOG"
    fi
  done

  local http_out
  if http_out=$(cd "$API" && php bin/f149-http-checks.php --phase=4 2>&1); then
    pass "edición, concurrencia, permisos, SSE y sync ($(printf '%s\n' "$http_out" | grep -c '^PASS') ok)"
  else
    fail "edición de asignaciones (fase 4)"
    printf '%s\n' "$http_out" | grep -E '^FAIL' | sed 's/^/        /' | tee -a "$LOG"
  fi

  # La edición no debe haber tocado el layout real.
  local assignments
  assignments=$(mysql_q "SELECT COUNT(*) FROM map_slot_assignments a JOIN map_layouts l ON l.id=a.layout_id WHERE l.code='viavalentia'")
  expect_eq "el layout real sigue con 75 asignaciones" "75" "$assignments"

  local leftovers
  leftovers=$(mysql_q "SELECT COUNT(*) FROM map_layouts WHERE code IN ('t149e','t149u','t149c')")
  expect_eq "sin layouts temporales de prueba" "0" "$leftovers"

  local history
  history=$(mysql_q "SELECT COUNT(*) FROM map_assignment_history h JOIN map_layouts l ON l.id=h.layout_id WHERE l.code='viavalentia'")
  expect_eq "el layout real no acumula historial de pruebas" "0" "$history"
}
phase5() {
  title "FASE 5 — Acceso: gate, /viavalentia y panel"

  for t in MapSessionServiceTest ViaValentiaGateTokenTest; do
    if out=$(cd "$API" && php "tests/Unit/${t}.php" 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
      pass "unit ${t}"
    else
      fail "unit ${t}"
      printf '%s\n' "$out" | tail -8 | sed 's/^/        /' | tee -a "$LOG"
    fi
  done

  # ── Servicio y puerto ──────────────────────────────────────────────
  if systemctl is-active --quiet viavalentia-gate; then
    pass "viavalentia-gate activo"
  else
    fail "viavalentia-gate no está activo"
  fi

  local listen
  listen=$(ss -ltn 2>/dev/null | awk '$4 ~ /:8096$/ {print $4}')
  if [ "$listen" = "127.0.0.1:8096" ]; then
    pass "el gate escucha solo en loopback (127.0.0.1:8096)"
  else
    fail "el gate no escucha solo en loopback ($listen)"
  fi

  if ufw status 2>/dev/null | grep -q '8096'; then
    fail "el cortafuegos expone el 8096"
  else
    pass "el cortafuegos no expone el 8096"
  fi

  # ── Comprobaciones HTTP + Playwright ───────────────────────────────
  local http_out
  if http_out=$(cd "$API" && php bin/f149-http-checks.php --phase=5 2>&1); then
    pass "gate, sesión, CSRF, assets y embebido ($(printf '%s\n' "$http_out" | grep -c '^PASS') ok)"
  else
    fail "acceso de la fase 5"
    printf '%s\n' "$http_out" | grep -E '^FAIL' | sed 's/^/        /' | tee -a "$LOG"
  fi

  if run_playwright access.spec.js /tmp/f149-access.log; then
    pass "Playwright access.spec.js (patrón, standalone y embed)"
  else
    fail "Playwright access.spec.js"
    tail -12 /tmp/f149-access.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  # ── Las rutas existentes no cambian ────────────────────────────────
  local code
  code=$(http_code "https://cerraduras.duckdns.org/panel/login")
  expect_eq "el login del panel sigue disponible" "200" "$code"
  code=$(http_code "$API_BASE/api/v1/health")
  expect_eq "la API sigue sana" "200" "$code"
}
phase6() {
  title "FASE 6 — Maqueta 3D estática"

  # ── Vendor de Three.js con sumas verificables ──────────────────────
  local vendor="$API/public/assets/vendor/three/0.187.0"
  if [ -f "$vendor/SHA256SUMS" ] && [ -f "$vendor/three.module.js" ] && [ -f "$vendor/addons/controls/OrbitControls.js" ]; then
    pass "Three.js vendorizado con VERSION y SHA256SUMS"
  else
    fail "falta el vendor de Three.js"
  fi
  if ( cd "$vendor" && sha256sum -c SHA256SUMS --quiet ); then
    pass "las sumas del vendor coinciden"
  else
    fail "las sumas del vendor no coinciden"
  fi

  if out=$(cd "$API" && node tests/Unit/map-geometry.test.js 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
    pass "unit map-geometry.test.js"
  else
    fail "unit map-geometry.test.js"
    printf '%s\n' "$out" | grep -E '❌|Passed' | tail -8 | sed 's/^/        /' | tee -a "$LOG"
  fi

  # ── Playwright: capturas de las 3 plantas y debug de cámara ───────
  wait_map_slots_free 90 || true
  if run_playwright static.spec.js /tmp/f149-static.log; then
    pass "maqueta de las 3 plantas renderiza y difiere entre plantas"
  else
    fail "Playwright static.spec.js"
    tail -14 /tmp/f149-static.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  # ── Calibración contra las cámaras reales ─────────────────────────
  local match="$SHOTS/match"
  mkdir -p "$match"
  local frames=0
  for ch in $(seq 1 15); do
    if curl -sf -m 20 -o "$match/real-ch$ch.jpg" "http://127.0.0.1:1984/api/frame.jpeg?src=hotel_camera_$ch"; then
      frames=$((frames + 1))
    fi
  done
  if [ "$frames" -ge 10 ]; then
    pass "fotogramas reales capturados para calibrar ($frames/15)"
  else
    fail "no se pudieron capturar los fotogramas reales ($frames/15)"
  fi
  local shots
  shots=$(ls "$SHOTS"/debug-camera-C1.png "$SHOTS"/floor-2.png 2>/dev/null | wc -l)
  if [ "$shots" -ge 2 ]; then
    pass "capturas de calibración disponibles en $SHOTS"
  else
    fail "faltan capturas de calibración"
  fi

  # ── Contrato del cliente ──────────────────────────────────────────
  local js="$API/public/assets/viavalentia/js"
  if [ -f "$js/main.js" ] && [ -f "$js/model/geometry.js" ] && [ -f "$js/scene/renderer.js" ]; then
    pass "módulos del cliente presentes"
  else
    fail "faltan módulos del cliente"
  fi
  if grep -q 'importmap' "$API/public/viavalentia/index.html"; then
    pass "importmap de Three.js en la página"
  else
    fail "la página no declara el importmap"
  fi
}
phase7() {
  title "FASE 7 — Estado en vivo en 3D"

  if out=$(cd "$API" && node tests/Unit/room-visual.test.js 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
    pass "unit room-visual.test.js ($(printf '%s\n' "$out" | grep -oE 'Passed: [0-9]+' | head -1))"
  else
    fail "unit room-visual.test.js"
    printf '%s\n' "$out" | grep -E '❌|Passed' | tail -8 | sed 's/^/        /' | tee -a "$LOG"
  fi

  if grep -q 'dashboard-states.js' "$API/public/dashboard.html"; then
    pass "el dashboard usa la tabla de estados compartida"
  else
    fail "el dashboard no carga la tabla compartida"
  fi

  wait_map_slots_free 90 || true
  if run_playwright live-fixtures.spec.js /tmp/f149-fixtures.log; then
    pass "12 escenarios de estado coherentes con el croquis"
  else
    fail "Playwright live-fixtures.spec.js"
    tail -14 /tmp/f149-fixtures.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  if ensure_no_streams 120; then
    if run_playwright live-sim.spec.js /tmp/f149-sim.log; then
      pass "E2E real con sala simulada (puerta, presencia, luz, salida, stale)"
    else
      fail "Playwright live-sim.spec.js"
      tail -16 /tmp/f149-sim.log | sed 's/^/        /' | tee -a "$LOG"
      ( cd "$API" && php bin/f149-sim.php teardown >/dev/null 2>&1 ) || true
    fi
  else
    fail "el semáforo SSE estaba ocupado para la prueba en vivo"
  fi

  local leftovers
  leftovers=$(cd "$API" && php -r '
require "src/Support/Autoload.php"; App\Support\Config::load(".env");
$pdo = App\Infrastructure\Db\PdoFactory::make();
echo (int) $pdo->query("SELECT COUNT(*) FROM rooms WHERE code = \"T149-SIM\"")->fetchColumn();
' 2>/dev/null)
  expect_eq "sin salas de simulación residuales" "0" "$leftovers"
}
phase8() {
  title "FASE 8 — Interacción y control"

  if out=$(cd "$API" && node tests/Unit/interaction.test.js 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
    pass "unit interaction.test.js ($(printf '%s\n' "$out" | grep -oE 'Passed: [0-9]+' | head -1))"
  else
    fail "unit interaction.test.js"
    printf '%s\n' "$out" | grep -E '❌|Passed' | tail -8 | sed 's/^/        /' | tee -a "$LOG"
  fi

  # La apertura debe quedar auditada como originada en el mapa.
  if grep -q "HTTP_X_CLIENT_ORIGIN" "$API/src/Http/Controllers/RoomControlController.php"; then
    pass "la apertura registra el origen del plano"
  else
    fail "la apertura no registra el origen del plano"
  fi

  wait_map_slots_free 90 || true
  if run_playwright control.spec.js /tmp/f149-control.log; then
    pass "menú, apertura con confirmación, auditoría, luz, ficha, ocupaciones y cámara"
  else
    fail "Playwright control.spec.js"
    tail -16 /tmp/f149-control.log | sed 's/^/        /' | tee -a "$LOG"
    ( cd "$API" && php bin/f149-sim.php teardown >/dev/null 2>&1 ) || true
  fi

  local leftovers
  leftovers=$(cd "$API" && php -r '
require "src/Support/Autoload.php"; App\Support\Config::load(".env");
$pdo = App\Infrastructure\Db\PdoFactory::make();
echo (int) $pdo->query("SELECT COUNT(*) FROM rooms WHERE code = \"T149-SIM\"")->fetchColumn();
' 2>/dev/null)
  expect_eq "sin salas de simulación residuales" "0" "$leftovers"
}
phase9() {
  title "FASE 9 — Navegación y accesibilidad"

  if out=$(cd "$API" && node tests/Unit/nav.test.js 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
    pass "unit nav.test.js ($(printf '%s\n' "$out" | grep -oE 'Passed: [0-9]+' | head -1))"
  else
    fail "unit nav.test.js"
    printf '%s\n' "$out" | grep -E '❌|Passed' | tail -8 | sed 's/^/        /' | tee -a "$LOG"
  fi

  wait_map_slots_free 90 || true
  if run_playwright navigation.spec.js /tmp/f149-nav.log; then
    pass "ascensor, búsqueda, filtros, teclado, enlace profundo y axe"
  else
    fail "Playwright navigation.spec.js"
    tail -16 /tmp/f149-nav.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  # Accesibilidad declarada en la página.
  if grep -q 'sr-only' "$API/public/assets/viavalentia/viavalentia.css" \
     && grep -q 'prefers-reduced-motion' "$API/public/assets/viavalentia/js/ui/elevator.js"; then
    pass "alternativa accesible y movimiento reducido"
  else
    fail "faltan la alternativa accesible o el respeto a prefers-reduced-motion"
  fi
}
phase10() {
  title "FASE 10 — Editor de posiciones"

  if out=$(cd "$API" && node tests/Unit/editor-drafts.test.js 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
    pass "unit editor-drafts.test.js ($(printf '%s\n' "$out" | grep -oE 'Passed: [0-9]+' | head -1))"
  else
    fail "unit editor-drafts.test.js"
    printf '%s\n' "$out" | grep -E '❌|Passed' | tail -8 | sed 's/^/        /' | tee -a "$LOG"
  fi

  wait_map_slots_free 90 || true
  if run_playwright editor.spec.js /tmp/f149-editor.log; then
    pass "asignar, liberar, publicar, conflicto 409 y validación de tipo"
  else
    fail "Playwright editor.spec.js"
    tail -16 /tmp/f149-editor.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  local leftovers
  leftovers=$(mysql_q "SELECT COUNT(*) FROM map_layouts WHERE code='t149ed'")
  expect_eq "sin layouts de prueba del editor" "0" "$leftovers"
  local rooms
  rooms=$(mysql_q "SELECT COUNT(*) FROM rooms WHERE code LIKE 'T149ED-%'")
  expect_eq "sin salas de prueba del editor" "0" "$rooms"
}
phase11() {
  title "FASE 11 — Panel y verificación final"

  # ── Integración en el panel ────────────────────────────────────────
  if grep -q 'id="vv-map-frame"' "$API/public/panel/index.html" \
     && grep -q 'id="vv-map-card"' "$API/public/panel/index.html"; then
    pass "el panel embebe el plano con un iframe persistente"
  else
    fail "el panel no embebe el plano"
  fi
  if grep -q "vv-open-room" "$API/public/panel/index.html"; then
    pass "el panel abre el cajón desde el plano"
  else
    fail "falta el puente vv-open-room en el panel"
  fi
  if ! grep -q '<h3>Mapa en vivo</h3>' "$API/public/panel/assets/panel-v2.js"; then
    pass "la tarjeta antigua «Mapa en vivo» ya no se pinta"
  else
    fail "sigue pintándose la tarjeta antigua de «Mapa en vivo»"
  fi

  wait_map_slots_free 90 || true
  if run_playwright panel-embed.spec.js /tmp/f149-panel.log; then
    pass "iframe sin patrón, sin recargas y con puente de mensajes"
  else
    fail "Playwright panel-embed.spec.js"
    tail -16 /tmp/f149-panel.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  # ── Seguridad y puertos ────────────────────────────────────────────
  local ufw_now
  ufw_now=$(ufw status 2>/dev/null | grep -cE '8096|viavalentia')
  expect_eq "el cortafuegos no expone el gate" "0" "$ufw_now"

  local listen
  listen=$(ss -ltn 2>/dev/null | awk '$4 ~ /:8096$/ {print $4}')
  expect_eq "el gate solo escucha en loopback" "127.0.0.1:8096" "$listen"

  local code
  code=$(http_code -H 'X-VV-Gate-Token: falso' "$API_BASE/viavalentia")
  expect_eq ":8080 rechaza la página sin token del gate" "403" "$code"

  # ── Datos ─────────────────────────────────────────────────────────
  local rooms
  rooms=$(mysql_q "SELECT COUNT(*) FROM rooms WHERE floor IN (2,3,4) AND code REGEXP '^[234][0-2][0-9]$'")
  expect_eq "60 habitaciones del hotel" "60" "$rooms"
  local links
  links=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_rooms WHERE room_id IN
      (SELECT id FROM rooms WHERE floor IN (2,3,4) AND code REGEXP '^[234][0-2][0-9]$')")
  expect_eq "105 vínculos de cámara" "105" "$links"
  local manual
  manual=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_rooms WHERE coverage='manual'")
  expect_eq "4 vínculos heredados intactos" "4" "$manual"

  # ── Rendimiento ───────────────────────────────────────────────────
  if out=$(cd "$API" && php bin/map-state-bench.php --n=20 2>&1); then
    pass "$(printf '%s\n' "$out" | grep -E '^state:' | tr -s ' ')"
  else
    fail "rendimiento del estado del plano"
    printf '%s\n' "$out" | tail -4 | sed 's/^/        /' | tee -a "$LOG"
  fi

  # ── Documentación ─────────────────────────────────────────────────
  if [ -f "$ROOT/docs/ops-viavalentia.md" ]; then
    pass "guía de operación del plano"
  else
    fail "falta docs/ops-viavalentia.md"
  fi
}

# Las fases 1..11 se implementan en su propia iteración. Mientras no existan,
# su verificación falla de forma explícita (nunca SKIP silencioso).
not_implemented() {
  fail "$1 aún no está implementada en verify-f149.sh"
}

run_phase() {
  local n="$1"
  case "$n" in
    0) phase0 ;;
    1) phase1 ;; 2) phase2 ;; 3) phase3 ;; 4) phase4 ;; 5) phase5 ;;
    6) phase6 ;; 7) phase7 ;; 8) phase8 ;; 9) phase9 ;; 10) phase10 ;;
    11) phase11 ;;
    *) fail "fase desconocida: $n" ;;
  esac
}

usage() { sed -n '2,12p' "$0"; }

FROM=""
TO=""
case "${1:-}" in
  --phase=*)
    TO="${1#*=}"
    FROM=0
    ;;
  --phase)
    TO="${2:-}"
    FROM=0
    ;;
  --all)
    FROM=0
    TO=$TOTAL_PHASES
    ;;
  --list)
    printf 'Fases de F149 (0..%s):\n' "$TOTAL_PHASES"
    printf '  0  Spec, línea base y andamiaje\n  1  Modelo de datos y planta\n'
    printf '  2  Plantilla y seed (60 salas, posiciones, vínculos)\n  3  Estado agregado en vivo\n'
    printf '  4  Edición de asignaciones\n  5  Acceso: gate, /viavalentia y panel\n'
    printf '  6  Maqueta 3D estática\n  7  Estado en vivo en 3D\n  8  Interacción y control\n'
    printf '  9  Navegación y accesibilidad\n  10 Editor de posiciones\n  11 Panel y verificación final\n'
    exit 0
    ;;
  *)
    usage
    exit 2
    ;;
esac

if ! [[ "$TO" =~ ^[0-9]+$ ]] || [ "$TO" -gt "$TOTAL_PHASES" ]; then
  echo "fase inválida: $TO (0..$TOTAL_PHASES)" >&2
  exit 2
fi

log "verify-f149 $(date -u +%Y-%m-%dT%H:%M:%SZ) — fases ${FROM}..${TO} — api ${API_BASE}"

for n in $(seq "$FROM" "$TO"); do
  PASSES=0; FAILS=0; SKIPS=0
  run_phase "$n"
  if [ "$FAILS" -ne 0 ]; then
    log ""
    log "RESULT fase $n: FAIL (${FAILS} fallo/s, ${PASSES} ok)"
    log "Verificación detenida. Corrige la fase $n antes de continuar."
    exit 1
  fi
  log "RESULT fase $n: PASS (${PASSES} ok, ${SKIPS} skip)"
done

log ""
log "RESULT: PASS — fases ${FROM}..${TO} en verde."
exit 0
