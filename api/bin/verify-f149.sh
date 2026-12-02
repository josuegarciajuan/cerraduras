#!/usr/bin/env bash
# verify-f149.sh — verificación de las fases del plano 3D «Vía Valentia».
#
#   bash api/bin/verify-f149.sh --phase=0      # fases 0..0 (acumulativo)
#   bash api/bin/verify-f149.sh --phase=3      # fases 0..3
#   bash api/bin/verify-f149.sh --all          # todas las fases
#   bash api/bin/verify-f149.sh --only=21      # solo la fase 21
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
TOTAL_PHASES=28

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

  # F152: la tabla heredada no se borra (rollback), pero ya no se lee.
  local manual
  manual=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_rooms WHERE coverage='manual'")
  expect_eq "quedan 4 vínculos heredados en manual" "4" "$manual"

  local slots_table
  slots_table=$(mysql_q "SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hotel_camera_slots'")
  expect_eq "tabla hotel_camera_slots existe" "1" "$slots_table"

  local slot_links
  slot_links=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_slots s
      JOIN map_layouts l ON l.id = s.layout_id WHERE l.code='viavalentia'")
  expect_eq "105 vínculos cámara→hueco en viavalentia" "105" "$slot_links"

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
  links=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_slots s
      JOIN map_layouts l ON l.id = s.layout_id
     WHERE l.code='viavalentia' AND s.floor IN (2,3,4)")
  expect_eq "105 vínculos cámara→hueco" "105" "$links"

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

  # Marca de agua: la comprobación final prohíbe historial NUEVO en el layout
  # real, no exige que un historial histórico (de sesiones anteriores) sea 0.
  local history_mark
  history_mark=$(mysql_q "SELECT COALESCE(MAX(h.id),0) FROM map_assignment_history h
      JOIN map_layouts l ON l.id=h.layout_id WHERE l.code='viavalentia'")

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

  local history_new
  history_new=$(mysql_q "SELECT COUNT(*) FROM map_assignment_history h
      JOIN map_layouts l ON l.id=h.layout_id
     WHERE l.code='viavalentia' AND h.id > ${history_mark:-0}")
  expect_eq "el layout real no acumula historial NUEVO de pruebas" "0" "$history_new"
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
  # F149.5: dos patrones → viewer/editor y cierre de sesión.
  for t in viavalentia-gate-roles viavalentia-gate-grid; do
    if out=$(cd "$API" && node "tests/Unit/${t}.test.js" 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
      pass "unit ${t} (F149.5)"
    else
      fail "unit ${t} (F149.5)"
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
  links=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_slots s
      JOIN map_layouts l ON l.id = s.layout_id
     WHERE l.code='viavalentia' AND s.floor IN (2,3,4)")
  expect_eq "105 vínculos de cámara por hueco" "105" "$links"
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


# ═══════════════════════════════════════════════════════════════════
# F149.1 — Rediseño corporativo, navegación estable, ascensor, cámaras
# y demo 320. Fases 12..19 (acumulativas).
# ═══════════════════════════════════════════════════════════════════

VV_ASSETS="$API/public/assets/viavalentia"
VV_JS="$VV_ASSETS/js"
VV_PAGE="$API/public/viavalentia/index.html"

unit_node() { # unit_node <archivo>
  local rel="$1"
  local out
  if out=$(cd "$API" && node "tests/Unit/${rel}" 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
    pass "unit ${rel} ($(printf '%s\n' "$out" | grep -oE 'Passed: [0-9]+' | head -1))"
    return 0
  fi
  fail "unit ${rel}"
  printf '%s\n' "$out" | grep -E '❌|Passed' | tail -8 | sed 's/^/        /' | tee -a "$LOG"
  return 1
}

unit_php() { # unit_php <archivo>
  local rel="$1"
  local out
  if out=$(cd "$API" && php "tests/Unit/${rel}" 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
    pass "unit ${rel} ($(printf '%s\n' "$out" | grep -oE 'Passed: [0-9]+' | head -1))"
    return 0
  fi
  fail "unit ${rel}"
  printf '%s\n' "$out" | tail -8 | sed 's/^/        /' | tee -a "$LOG"
  return 1
}

grep_pass() { # grep_pass <etiqueta> <patrón> <archivo…>
  local label="$1"; shift
  local pattern="$1"; shift
  if grep -qE -- "$pattern" "$@" 2>/dev/null; then
    pass "$label"
  else
    fail "$label"
  fi
}

grep_fail() { # grep_fail <etiqueta> <patrón> <archivo…>
  local label="$1"; shift
  local pattern="$1"; shift
  if grep -qE -- "$pattern" "$@" 2>/dev/null; then
    fail "$label"
  else
    pass "$label"
  fi
}

# ---------------------------------------------------------------- FASE 12
phase12() {
  title "FASE 12 — Spec y contratos F149.1"

  for f in requirements design contracts tasks; do
    if grep -q "^# Fase 149.1" "$ROOT/.specs/specs/$f.md"; then
      pass "spec/$f.md tiene la sección «Fase 149.1»"
    else
      fail "spec/$f.md no tiene la sección «Fase 149.1»"
    fi
  done

  local trace_ok=1
  for phase in F149 F149.1; do
    bash "$ROOT/tools/spec-trace-check.sh" "$phase" >/tmp/f149-1-trace.log 2>&1 || trace_ok=0
    if ! grep -q '^RESULT: PASS' /tmp/f149-1-trace.log; then
      trace_ok=0
      tail -6 /tmp/f149-1-trace.log | sed 's/^/        /' | tee -a "$LOG"
    fi
  done
  if [ "$trace_ok" -eq 1 ]; then
    pass "trazabilidad RF ⇄ TSK de F149 y F149.1"
  else
    fail "trazabilidad RF ⇄ TSK de F149 y F149.1"
  fi

  grep_pass "la página declara el panel Explorar" 'id="vv-explore"' "$VV_PAGE"
  grep_pass "la página declara el distintivo de demo" 'id="vv-demo-badge"' "$VV_PAGE"
  grep_pass "la página carga los módulos F149.1" 'floor-transition\.js' "$VV_PAGE"
  grep_pass "la guía documenta la demo 320" 'demo=320' "$ROOT/docs/ops-viavalentia.md"

  if [ -f "$E2E/baseline/f149-1-runner-baseline.txt" ]; then
    pass "línea base F149.1 presente"
  else
    fail "falta la línea base F149.1"
  fi
}

# ---------------------------------------------------------------- FASE 13
phase13() {
  title "FASE 13 — Identidad corporativa"

  local foto="$VV_ASSETS/media/fachada.webp"
  if [ -f "$foto" ]; then
    local bytes
    bytes=$(stat -c %s "$foto")
    if [ "$bytes" -lt 512000 ]; then
      pass "fachada local ($((bytes/1024)) KB)"
    else
      fail "la fachada pesa demasiado: $bytes bytes"
    fi
  else
    fail "falta $foto"
  fi
  if [ -f "$VV_ASSETS/media/monogram-vv.svg" ]; then
    pass "monograma corporativo local"
  else
    fail "falta el monograma corporativo"
  fi

  grep_fail "sin hotlink a viavalentia.com" 'viavalentia\.com/wp-content' \
    "$VV_PAGE" "$VV_ASSETS/viavalentia.css"
  grep_pass "el fondo usa la fachada local" 'fachada\.webp' "$VV_ASSETS/viavalentia.css"
  grep_pass "el canvas es transparente (alpha)" 'alpha: true' "$VV_JS/scene/renderer.js"
  grep_pass "la escena no pinta fondo opaco" 'scene\.background = null' "$VV_JS/scene/renderer.js"
  grep_pass "paleta corporativa cálida" '--vv-ivory' "$VV_ASSETS/viavalentia.css"
  grep_pass "tipografía editorial en la cabecera" '--vv-serif' "$VV_ASSETS/viavalentia.css"

  if grep -q '^\s*\.vv-minimap' "$VV_ASSETS/viavalentia.css"; then
    fail "la hoja de estilos todavía define el minimapa"
  else
    pass "sin minimapa en la hoja de estilos"
  fi

  wait_map_slots_free 90 || true
  if run_playwright corporate-ui.spec.js /tmp/f1491-corporate.log; then
    pass "identidad, panel, cámara estable, axe y móvil"
  else
    fail "Playwright corporate-ui.spec.js"
    tail -16 /tmp/f1491-corporate.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  if [ -f "$SHOTS/f1491-explore-open.png" ] && [ -f "$SHOTS/f1491-mobile-explore.png" ]; then
    pass "capturas corporativas (escritorio y móvil)"
  else
    fail "faltan capturas corporativas"
  fi
}

# ---------------------------------------------------------------- FASE 14
phase14() {
  title "FASE 14 — Exploración y cámara estable"

  unit_node nav.test.js
  unit_node rig-policy.test.js
  unit_node interaction.test.js

  grep_pass "el rig desactiva el paneo" 'enablePan = false' "$VV_JS/scene/rig.js"
  grep_pass "el rig fija el ángulo polar" 'minPolarAngle = polar' "$VV_JS/scene/rig.js"
  grep_pass "el panel Explorar es un módulo propio" 'createExplorePanel' "$VV_JS/main.js"
  grep_fail "no quedan botones de planta en la navegación" 'data-floor="\$\{f\}"' "$VV_JS/ui/nav-ui.js"
  grep_fail "no se renderiza el minimapa" 'renderMinimap' "$VV_JS/ui/nav-ui.js" "$VV_JS/main.js"

  wait_map_slots_free 90 || true
  if run_playwright navigation.spec.js /tmp/f1491-nav.log; then
    pass "ascensor, búsqueda, filtros, teclado, enlace profundo y axe"
  else
    fail "Playwright navigation.spec.js"
    tail -16 /tmp/f1491-nav.log | sed 's/^/        /' | tee -a "$LOG"
  fi
}

# ---------------------------------------------------------------- FASE 15
phase15() {
  title "FASE 15 — Ciclo de plantas y ascensor"

  unit_node floor-transition.test.js
  unit_node map-geometry.test.js

  grep_fail "no hay materiales fantasma por planta" 'withOpacity' "$VV_JS/scene/building.js"
  grep_fail "la planta no se bifurca por «active»" 'active \? materials' "$VV_JS/scene/building.js"
  grep_pass "las plantas se construyen en y=0" 'group.position.y = 0' "$VV_JS/main.js"
  grep_pass "la transición normaliza las plantas" 'normalize' "$VV_JS/model/floor-transition.js"
  grep_pass "la cabina del ascensor tiene puertas" 'vv-elevator__door' "$VV_JS/ui/elevator.js"
  grep_pass "el viaje respeta el movimiento reducido" 'reduced' "$VV_JS/ui/elevator.js"

  wait_map_slots_free 90 || true
  if run_playwright floor-lifecycle.spec.js /tmp/f1491-floor.log; then
    pass "viajes 2→3→4→2 completos, cabina y movimiento reducido"
  else
    fail "Playwright floor-lifecycle.spec.js"
    tail -16 /tmp/f1491-floor.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  if [ -f "$SHOTS/f1491-corporate-floor-3.png" ] && [ -f "$SHOTS/f1491-elevator-travel.png" ]; then
    pass "capturas de plantas y viaje"
  else
    fail "faltan capturas de plantas o del viaje"
  fi
}

# ---------------------------------------------------------------- FASE 16
phase16() {
  title "FASE 16 — Cámaras y directo"

  unit_node camera-map.test.js
  unit_node map-template.test.js
  unit_node map-geometry.test.js

  if out=$(cd "$API" && php bin/map-template-check.php 2>&1) && printf '%s' "$out" | grep -q 'OK: plantilla válida'; then
    pass "plantilla válida con objetivo de cámara"
  else
    fail "plantilla inválida"
    printf '%s\n' "$out" | tail -5 | sed 's/^/        /' | tee -a "$LOG"
  fi

  grep_pass "la plantilla declara el objetivo de C3" '"target"' "$API/config/map/viavalentia.v1.json"
  grep_pass "el picking resuelve la cámara por metadatos" 'userData\.pick' "$VV_JS/scene/picking.js"
  grep_pass "el visor usa hotel_camera_id" 'hc=' "$VV_JS/ui/camera-popup.js"
  grep_pass "la ficha muestra CH nn" 'channelLabel' "$VV_JS/ui/sheet.js"

  wait_map_slots_free 90 || true
  if run_playwright camera-map.spec.js /tmp/f1491-camera.log; then
    pass "15 canales, cámara frontal al ascensor y directo por id"
  else
    fail "Playwright camera-map.spec.js"
    tail -16 /tmp/f1491-camera.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  local cams
  cams=$(mysql_q "SELECT COUNT(*) FROM map_slot_assignments WHERE kind='CAMERA' AND hotel_camera_id IS NOT NULL")
  if [ "${cams:-0}" -ge 15 ]; then
    pass "asignaciones de cámara con hotel_camera_id ($cams)"
  else
    fail "faltan asignaciones de cámara con hotel_camera_id ($cams)"
  fi
}

# ---------------------------------------------------------------- FASE 17
phase17() {
  title "FASE 17 — Demo 320 segura"

  unit_node demo-room.test.js
  unit_node room-visual.test.js

  grep_fail "el ejecutor demo no usa fetch" 'fetch\(' "$VV_JS/ui/demo-actions.js"
  grep_pass "la demo se activa solo con ?demo=320" "DEMO_ROOM = '320'" "$VV_JS/model/demo-room.js"
  grep_pass "la demo se anuncia en la interfaz" 'Vista de demostración' "$VV_PAGE" "$VV_JS/ui/sheet.js"

  local room320
  room320=$(mysql_q "SELECT COUNT(*) FROM map_slot_assignments a JOIN rooms r ON r.id=a.room_id
      WHERE a.kind='ROOM' AND r.code='320' AND a.floor=3")
  expect_eq "la habitación 320 tiene posición real en la planta 3" "1" "$room320"

  wait_map_slots_free 90 || true
  if run_playwright demo-320.spec.js /tmp/f1491-demo.log; then
    pass "demo ocupada, operable y con cero escrituras"
  else
    fail "Playwright demo-320.spec.js"
    tail -16 /tmp/f1491-demo.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  if [ -f "$SHOTS/f1491-demo-320.png" ]; then
    pass "captura de la demo 320"
  else
    fail "falta la captura de la demo 320"
  fi
}

# ---------------------------------------------------------------- FASE 18
phase18() {
  title "FASE 18 — Responsive, accesibilidad y rendimiento"

  grep_pass "bandeja inferior en móvil" 'max-width: 900px' "$VV_ASSETS/viavalentia.css"
  grep_pass "altura dinámica del viewport" 'dvh' "$VV_ASSETS/viavalentia.css"
  grep_pass "movimiento reducido en CSS" 'prefers-reduced-motion' "$VV_ASSETS/viavalentia.css"
  grep_pass "safe-area en móvil" 'safe-area-inset' "$VV_ASSETS/viavalentia.css"
  grep_pass "el editor se mantiene disponible" 'Editar plano' "$VV_JS/main.js"
  grep_pass "el iframe del panel no se recrea" 'vv-map-frame' "$API/public/panel/index.html"

  unit_node editor-drafts.test.js
  unit_node room-visual.test.js

  wait_map_slots_free 90 || true
  if run_playwright editor.spec.js /tmp/f1491-editor.log; then
    pass "editor de posiciones intacto"
  else
    fail "Playwright editor.spec.js"
    tail -16 /tmp/f1491-editor.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  wait_map_slots_free 90 || true
  if run_playwright panel-embed.spec.js /tmp/f1491-panel.log; then
    pass "plano embebido en /panel sin recargas"
  else
    fail "Playwright panel-embed.spec.js"
    tail -16 /tmp/f1491-panel.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  local leftovers
  leftovers=$(cd "$API" && php -r '
require "src/Support/Autoload.php"; App\Support\Config::load(".env");
$pdo = App\Infrastructure\Db\PdoFactory::make();
echo (int) $pdo->query("SELECT COUNT(*) FROM rooms WHERE code LIKE \"T149%\"")->fetchColumn();
' 2>/dev/null)
  expect_eq "sin salas sintéticas residuales" "0" "$leftovers"
}

# ---------------------------------------------------------------- FASE 19
phase19() {
  title "FASE 19 — Cierre integral F149.1"

  # Sin regresiones de la retirada de Tuya ni pollers.
  if grep -rqE 'tuya-(pulsar|presence)|TUYA_ACCESS_' "$VV_JS" "$VV_PAGE" "$VV_ASSETS/viavalentia.css" 2>/dev/null; then
    fail "el plano reintroduce referencias a Tuya"
  else
    pass "el plano no toca Tuya"
  fi
  if grep -rqE 'setInterval\(.*(fetch|api)' "$VV_JS" 2>/dev/null; then
    fail "hay sondeo periódico nuevo en el plano"
  else
    pass "sin sondeo periódico nuevo"
  fi

  # Recursos y capturas finales.
  local missing=0
  for shot in f1491-corporate-floor-2.png f1491-corporate-floor-3.png f1491-corporate-floor-4.png \
              f1491-explore-open.png f1491-elevator-panel.png f1491-elevator-travel.png \
              f1491-camera-live.png f1491-demo-320.png f1491-mobile-explore.png; do
    [ -f "$SHOTS/$shot" ] || { fail "falta la captura $shot"; missing=1; }
  done
  [ "$missing" -eq 0 ] && pass "capturas finales completas"

  # Documentación viva.
  for doc in "$ROOT/docs/ops-viavalentia.md" "$ROOT/AGENTS.md"; do
    if grep -q 'F149.1' "$doc"; then
      pass "documentación actualizada ($(basename "$doc"))"
    else
      fail "$(basename "$doc") no menciona F149.1"
    fi
  done

  # Producción sirve la fachada y el panel Explorar.
  local code
  code=$(http_code "$API_BASE/assets/viavalentia/media/fachada.webp")
  expect_eq "fachada servida por la API" "200" "$code"
  code=$(http_code "$API_BASE/viavalentia")
  expect_eq ":8080 rechaza /viavalentia sin gate" "403" "$code"

  # Regresión de los units del plano (rápida, sin navegador).
  unit_node floor-transition.test.js
  unit_node camera-map.test.js
  unit_node demo-room.test.js
  unit_node rig-policy.test.js
  unit_node nav.test.js
  unit_node map-template.test.js
  unit_node room-visual.test.js
  unit_node interaction.test.js

  if out=$(cd "$API" && node tests/Unit/croquis-logic.test.js 2>&1) && printf '%s' "$out" | grep -qE 'Failed: 0|0 failed'; then
    pass "croquis compartido del dashboard intacto"
  else
    fail "croquis-logic.test.js"
    printf '%s\n' "$out" | grep -E '❌|Passed' | tail -6 | sed 's/^/        /' | tee -a "$LOG"
  fi
}

# Las fases 1..11 se implementan en su propia iteración. Mientras no existan,
# su verificación falla de forma explícita (nunca SKIP silencioso).
not_implemented() {
  fail "$1 aún no está implementada en verify-f149.sh"
}

# ---------------------------------------------------------------- FASE 20
phase20() {
  title "FASE 20 — Mejoras de uso del plano (F149.2)"

  # Habitaciones que resaltan y se pueden pulsar (volumen + número).
  grep_pass "el volumen de la habitación tiene arista propia" 'EdgesGeometry' "$VV_JS/scene/room-lantern.js"
  grep_pass "el volumen es seleccionable" 'shell.userData.pick' "$VV_JS/scene/room-lantern.js"
  grep_pass "el número de habitación declara su código" 'dataset\.vvRoom' "$VV_JS/scene/building.js"

  # Cámaras: cono hacia donde mira, visible y clicable (cono y etiqueta).
  grep_pass "el cono apunta en la dirección de la cámara" 'dir\.clone\(\)\.negate\(\)' "$VV_JS/scene/camera-dome.js"
  grep_pass "el cono es clicable" 'cone.userData.pick' "$VV_JS/scene/camera-dome.js"
  grep_pass "la etiqueta CH es clicable" 'dataset\.vvCamera' "$VV_JS/scene/camera-dome.js"

  # Un clic en la sala abre ficha + menú, también en huecos sin asignar.
  grep_pass "la interacción abre ficha y menú juntos" 'openRoom' "$VV_JS/ui/interaction.js"
  grep_pass "el hueco vacío tiene ficha propia" 'renderUnassigned' "$VV_JS/ui/sheet.js"
  grep_pass "el hueco vacío desactiva el menú" 'unassigned' "$VV_JS/ui/commands.js"

  # Ascensor sin «planta baja» y plano más grande (escritorio y móvil).
  grep_fail "el ascensor ya no rotula la planta baja como PB" 'PB' "$VV_JS/ui/elevator.js"
  grep_pass "el encuadre depende del aspecto del visor" 'fitDistance' "$VV_JS/model/rig-policy.js"
  grep_pass "el móvil deja el plano a sangre" 'padding: 0; gap: 0' "$VV_ASSETS/viavalentia.css"

  unit_node interaction.test.js
  unit_node rig-policy.test.js
  unit_node camera-map.test.js
  unit_node room-visual.test.js
  # F149.4: el clic en un hueco abre la sala realmente asignada (303 → HOTEL1).
  unit_node room-map.test.js
  grep_pass "el plano resuelve el hueco a su sala" 'VVRoomMap' "$VV_JS/main.js"
  grep_pass "la ficha usa la sala asignada" 'roomCodeFor' "$VV_JS/ui/interaction.js"
  grep_pass "la etiqueta muestra la sala del hueco" 'vv-label__assigned' "$VV_JS/main.js"
  grep_pass "el listado marca la sala del hueco" 'vv-roomlist__assigned' "$VV_JS/ui/nav-ui.js"

  ensure_no_streams 90 || true
  if run_playwright plan-interaction.spec.js /tmp/f1492-plan.log; then
    pass "clics de sala/cámara, hueco vacío, ascensor y tamaño del plano"
  else
    fail "Playwright plan-interaction.spec.js"
    tail -24 /tmp/f1492-plan.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  # Documentación viva y capturas de la fase.
  for doc in "$ROOT/docs/ops-viavalentia.md" "$ROOT/AGENTS.md"; do
    if grep -q 'F149.2' "$doc"; then
      pass "documentación actualizada ($(basename "$doc"))"
    else
      fail "$(basename "$doc") no menciona F149.2"
    fi
  done
  local shot
  for shot in f1492-room-labels.png f1492-camera-cones.png f1492-mobile-fullscreen.png; do
    if [ -f "$SHOTS/$shot" ]; then pass "captura $shot"; else fail "falta la captura $shot"; fi
  done
}

phase21() {
  title "FASE 21 — Orientación real del plano (F149.3)"

  if out=$(cd "$API" && php tests/Unit/MapOrientationTest.php 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
    pass "plantilla: H01↔H20 y C1↔C2, C4↔C5 en las 3 plantas"
  else
    fail "unit MapOrientationTest"
    printf '%s\n' "$out" | tail -10 | sed 's/^/        /' | tee -a "$LOG"
  fi
  if out=$(cd "$API" && php tests/Unit/MapTemplateValidatorTest.php 2>&1) && printf '%s' "$out" | grep -q 'Failed: 0'; then
    pass "la plantilla corregida sigue validando"
  else
    fail "la plantilla corregida no valida"
  fi

  # ── Habitaciones en su posición real (código ↔ hueco) ──────────────
  local got
  for pair in "2:H20:201" "2:H01:220" "2:H10:211" "2:H11:210" \
              "3:H20:301" "3:H01:320" "4:H20:401" "4:H01:420" \
              "3:H05:316" "4:H15:406"; do
    local floor slot code
    floor="${pair%%:*}"; slot="${pair#*:}"; slot="${slot%%:*}"; code="${pair##*:}"
    got=$(mysql_q "SELECT r.code FROM map_slot_assignments a
                     JOIN rooms r ON r.id = a.room_id
                    WHERE a.floor = ${floor} AND a.slot_key = '${slot}' AND a.kind='ROOM' LIMIT 1")
    expect_eq "planta ${floor} ${slot} = ${code}" "$code" "$got"
  done
  local count
  count=$(mysql_q "SELECT COUNT(*) FROM rooms r
                     JOIN map_slot_assignments a ON a.room_id = r.id
                    WHERE r.floor IN (2,3,4) AND a.kind='ROOM'
                      AND LPAD(21 - CAST(RIGHT(a.slot_key, 2) AS UNSIGNED), 2, '0')
                          <> LPAD(r.code MOD 100, 2, '0')")
  expect_eq "cada sala está en el hueco que le toca (no en el espejado)" "0" "$count"

  # ── Cámaras con el canal real en cada posición ─────────────────────
  for pair in "2:C1:hotel-realm-ch2" "2:C2:hotel-realm-ch1" "2:C3:hotel-realm-ch3" \
              "2:C4:hotel-realm-ch5" "2:C5:hotel-realm-ch4" \
              "3:C1:hotel-realm-ch6" "3:C2:hotel-realm-ch7" "3:C3:hotel-realm-ch9" \
              "3:C4:hotel-realm-ch8" "3:C5:hotel-realm-ch10" \
              "4:C1:hotel-realm-ch12" "4:C2:hotel-realm-ch11" "4:C3:hotel-realm-ch14" \
              "4:C4:hotel-realm-ch15" "4:C5:hotel-realm-ch13"; do
    local floor slot want
    floor="${pair%%:*}"; slot="${pair#*:}"; slot="${slot%%:*}"; want="${pair##*:}"
    got=$(mysql_q "SELECT c.code FROM map_slot_assignments a
                     JOIN hotel_cameras c ON c.id = a.hotel_camera_id
                    WHERE a.floor = ${floor} AND a.slot_key = '${slot}' AND a.kind='CAMERA' LIMIT 1")
    expect_eq "planta ${floor} ${slot} = ${want}" "$want" "$got"
  done

  # ── Vínculos cámara→sala y manuales intactos ───────────────────────
  local links manual
  links=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_slots s
                     JOIN map_layouts l ON l.id = s.layout_id
                    WHERE l.code='viavalentia' AND s.floor IN (2,3,4)")
  expect_eq "los vínculos cámara→hueco se mantienen" "105" "$links"
  manual=$(mysql_q "SELECT COUNT(*) FROM hotel_camera_slots WHERE coverage='manual'")
  expect_eq "los vínculos manuales por hueco se conservan" "0" "$manual"

  # ── El arreglo es idempotente ──────────────────────────────────────
  if out=$(cd "$API" && php bin/viavalentia-orientation-fix.php 2>&1) && printf '%s' "$out" | grep -q 'ya está corregido'; then
    pass "el script de orientación no tiene nada más que hacer"
  else
    fail "el script de orientación detecta cambios pendientes"
    printf '%s\n' "$out" | tail -10 | sed 's/^/        /' | tee -a "$LOG"
  fi

  for doc in "$ROOT/docs/ops-viavalentia.md" "$ROOT/AGENTS.md"; do
    if grep -q 'F149.3' "$doc"; then
      pass "documentación actualizada ($(basename "$doc"))"
    else
      fail "$(basename "$doc") no menciona F149.3"
    fi
  done
}

phase22() {
  title "FASE 22 — Listado numérico y vuelta a la vista normal (F149.6)"

  grep_pass "el listado de Explorar ordena numéricamente" 'sortByNumber' "$VV_JS/ui/nav-ui.js"
  grep_fail "el listado ya no usa el orden del perímetro" 'nav\.keyboardOrder\(rooms\)' "$VV_JS/ui/nav-ui.js"
  grep_pass "el orden numérico es puro y comprobable" 'function sortByNumber' "$VV_JS/model/nav.js"

  grep_pass "el picking avisa del clic en vacío" 'onMiss' "$VV_JS/scene/picking.js"
  grep_pass "main conecta el clic en vacío con la vista normal" 'onMiss: \(\) => resetView\(\)' "$VV_JS/main.js"
  grep_pass "la vista normal encuadra la planta actual" 'function resetView\(\)' "$VV_JS/main.js"
  grep_pass "Esc vuelve a la vista normal" 'resetView\(\);' "$VV_JS/main.js"

  unit_node nav.test.js
  unit_node room-map.test.js

  ensure_no_streams 90 || true
  if run_playwright explore-reset.spec.js /tmp/f1496-explore.log; then
    pass "listado 01→20, clic en sala, clic en vacío y Esc"
  else
    fail "Playwright explore-reset.spec.js"
    tail -24 /tmp/f1496-explore.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  for doc in "$ROOT/docs/ops-viavalentia.md" "$ROOT/AGENTS.md"; do
    if grep -q 'F149.6' "$doc"; then
      pass "documentación actualizada ($(basename "$doc"))"
    else
      fail "$(basename "$doc") no menciona F149.6"
    fi
  done
  local shot
  for shot in f1496-explore-order.png f1496-back-to-overview.png; do
    if [ -f "$SHOTS/$shot" ]; then pass "captura $shot"; else fail "falta la captura $shot"; fi
  done
}

phase23() {
  title "FASE 23 — Correcciones de uso: nube, aristas y monigote (F149.7)"

  # Hueco sin habitación: sin nube de sensores caídos.
  grep_pass "el hueco sin asignar no calcula salud de dispositivos" 'health = unassigned' "$VV_JS/model/room-visual.js"
  grep_pass "la nube respeta el atributo hidden" '\.vv-health-badge\[hidden\]' "$VV_ASSETS/viavalentia.css"
  grep_pass "la nube oculta también el «☁?»" 'cloud.hidden' "$VV_JS/scene/health-badge.js"

  # Aristas rojas solo en momentos clave (ventana de 3,5 s).
  grep_pass "las aristas tienen ventana temporal" 'PRESENCE_EDGE_FLASH_MS' "$VV_JS/scene/room-lantern.js"
  grep_pass "la apertura de puerta dispara la ventana" 'if \(doorOpenNow && !lastDoorOpen\)' "$VV_JS/scene/room-lantern.js"
  grep_pass "al vencer la ventana las aristas se apagan" 'now >= edgesUntil' "$VV_JS/scene/room-lantern.js"

  # Monigote F149.10: silueta negra, un solo material.
  grep_pass "el monigote declara su escala" 'FIGURE_SCALE' "$VV_JS/scene/monigote.js"
  grep_pass "el monigote usa un único material negro" 'FIGURE_COLOR = 0x0b0b0f' "$VV_JS/scene/monigote.js"
  grep_fail "el monigote no usa colores de ropa" '0x3a2b4d|0x8f1339|0xd79a72|0x120e15' "$VV_JS/scene/monigote.js"
  grep_pass "la sombra de contacto refuerza la figura" '0.34 \* opacity' "$VV_JS/scene/monigote.js"

  unit_node room-visual.test.js

  for doc in "$ROOT/docs/ops-viavalentia.md" "$ROOT/AGENTS.md"; do
    if grep -q 'F149.7' "$doc"; then
      pass "documentación actualizada ($(basename "$doc"))"
    else
      fail "$(basename "$doc") no menciona F149.7"
    fi
  done
}

phase24() {
  title "FASE 24 — Monigote femenino y secuencia del umbral (F149.8)"

  # Modelo puro: cuatro estados de figura y puerta abierta con prioridad.
  grep_pass "el modelo incluye el estado de umbral" "THRESHOLD" "$VV_JS/model/room-visual.js"
  grep_pass "el umbral publica el interrogante" "question: figure === 'THRESHOLD'" "$VV_JS/model/room-visual.js"
  grep_pass "la puerta abierta decide antes que la ocupación" "doorOpen && activity" "$VV_JS/model/room-visual.js"
  grep_pass "la figura del umbral conserva su posición" "figure === 'THRESHOLD' \\? 'THRESHOLD'" "$VV_JS/model/room-visual.js"

  # Escena: posición ligeramente dentro, interrogante y silueta.
  grep_pass "la escena conoce la posición de umbral" "OFFSETS.THRESHOLD" "$VV_JS/scene/monigote.js"
  grep_pass "el interrogante se dibuja sin recursos externos" "function questionTexture" "$VV_JS/scene/monigote.js"
  grep_pass "el interrogante solo aparece en el umbral" "nextKind === 'THRESHOLD'" "$VV_JS/scene/monigote.js"
  grep_fail "la figura ya no lleva tacones" "heel" "$VV_JS/scene/monigote.js"
  grep_pass "la silueta usa un perfil de reloj de arena" "LatheGeometry" "$VV_JS/scene/monigote.js"

  # Cronología visual.
  grep_pass "la cronología nombra el umbral" "figure-threshold" "$VV_JS/model/room-events.js"

  unit_node room-visual.test.js
  unit_node replay-view.test.js
  unit_node room-events.test.js

  for doc in "$ROOT/docs/ops-viavalentia.md" "$ROOT/AGENTS.md"; do
    if grep -q 'F149.8' "$doc"; then
      pass "documentación actualizada ($(basename "$doc"))"
    else
      fail "$(basename "$doc") no menciona F149.8"
    fi
  done
}

phase25() {
  title "FASE 25 — Monigote negro encajado en la habitación (F149.10)"

  # Silueta única negra y escala acotada al volumen de la sala.
  grep_pass "el color de la figura es negro" 'FIGURE_COLOR = 0x000000' "$VV_JS/scene/monigote.js"
  grep_pass "la escala cabe en la habitación" 'FIGURE_SCALE = 0.58' "$VV_JS/scene/monigote.js"
  grep_pass "los meshes del cuerpo están marcados" 'userData.figureBody = true' "$VV_JS/scene/monigote.js"
  grep_pass "el interrogante queda bajo el techo" 'question.position.set\(0, 1.64, 0\)' "$VV_JS/scene/monigote.js"
  grep_fail "sin colores de piel, ropa o zapatos" '0xd79a72|0x1e1510|0x3a2b4d|0x8f1339|0x120e15|0x4a375f' "$VV_JS/scene/monigote.js"
  grep_fail "sin tacones" 'heel' "$VV_JS/scene/monigote.js"

  unit_node monigote-geometry.test.js
  unit_node room-visual.test.js

  if run_playwright monigote-fit.spec.js /tmp/f14910-fit.log; then
    pass "la figura queda dentro de la habitación (Playwright)"
  else
    fail "Playwright monigote-fit.spec.js"
    tail -24 /tmp/f14910-fit.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  for doc in "$ROOT/docs/ops-viavalentia.md" "$ROOT/AGENTS.md"; do
    if grep -q 'F149.10' "$doc"; then
      pass "documentación actualizada ($(basename "$doc"))"
    else
      fail "$(basename "$doc") no menciona F149.10"
    fi
  done
}

phase26() {
  title "FASE 26 — Listado de ocupaciones en el plano (F149.11)"

  # Lógica pura: periodo explícito, filtros y etiquetas legibles.
  grep_pass "el periodo por defecto es 30 días" "DEFAULT_RANGE = '30d'" "$VV_JS/model/occupation-list.js"
  grep_pass "«Todas» no envía fechas" "if \(id === 'all'\) return \{\}" "$VV_JS/model/occupation-list.js"
  grep_pass "la query omite los filtros vacíos" "if \(f.status\) query.status" "$VV_JS/model/occupation-list.js"
  grep_pass "las filas usan la etiqueta del servidor" "status_label" "$VV_JS/model/occupation-list.js"

  # El plano ya no pide el listado sin periodo (el fallo original).
  grep_fail "el plano no pide limit=20 a secas" "occupations\(roomId, \{ limit: 20 \}\)" "$VV_JS/ui/interaction.js"
  grep_pass "el plano construye la query con el módulo" "OL.buildQuery\(state.filters, cursor\)" "$VV_JS/ui/interaction.js"
  grep_pass "el emergente ofrece selector de periodo" "vv-occ-range" "$VV_JS/ui/interaction.js"
  grep_pass "el vacío distingue filtros de historial" "vv-occ-empty" "$VV_JS/ui/interaction.js"
  grep_pass "el detalle reproduce clips dentro del emergente" "<video controls" "$VV_JS/ui/interaction.js"
  # F149.11.1: la API entrega `event_type`; leer `type` dejaba la cronología a «—».
  grep_pass "el tipo de evento sale de event_type" "event\\.event_type \\|\\| event\\.type" "$VV_JS/model/occupation-list.js"
  grep_fail "el detalle no lee e.type a secas" "eventLabel\\(e && e\\.type\\)" "$VV_JS/ui/interaction.js"
  grep_pass "el detalle pasa el evento completo a la etiqueta" "OL\\.eventLabel\\(event" "$VV_JS/ui/interaction.js"
  grep_pass "el cliente no manda parámetros vacíos" "params.append\(key, String\(value\)\)" "$VV_JS/net/api.js"

  # El script UMD se carga antes del módulo principal.
  grep_pass "la página carga el módulo de filtros" "model/occupation-list.js" "$ROOT/api/public/viavalentia/index.html"

  # F200: los eventos consecutivos idénticos se agrupan en una fila.
  grep_pass "la cronología agrupa eventos repetidos" "groupEvents\(events\)" "$VV_JS/ui/interaction.js"
  grep_pass "el plano usa el agrupador compartido" "OE.group" "$VV_JS/ui/interaction.js"
  grep_pass "la fila agrupada muestra el rango" "vv-ev--group" "$VV_JS/ui/interaction.js"
  grep_pass "el panel usa el agrupador compartido" "groupOccupationEvents" "$ROOT/api/public/panel/assets/panel-v2.js"
  grep_pass "el agrupador es único y compartido" "key === currentKey" "$ROOT/api/public/assets/occupation-events.js"
  grep_pass "la página carga el agrupador" "assets/occupation-events.js" "$ROOT/api/public/viavalentia/index.html"
  grep_pass "el panel carga el agrupador" "assets/occupation-events.js" "$ROOT/api/public/panel/index.html"

  unit_node occupation-events.test.js
  unit_node occupation-list.test.js
  unit_node demo-room.test.js
  unit_node interaction.test.js

  if run_playwright occupations.spec.js /tmp/f14911-occupations.log; then
    pass "el emergente de ocupaciones funciona (Playwright)"
  else
    fail "Playwright occupations.spec.js"
    tail -24 /tmp/f14911-occupations.log | sed 's/^/        /' | tee -a "$LOG"
  fi

  for doc in "$ROOT/docs/ops-viavalentia.md" "$ROOT/AGENTS.md"; do
    if grep -q 'F149.11' "$doc"; then
      pass "documentación actualizada ($(basename "$doc"))"
    else
      fail "$(basename "$doc") no menciona F149.11"
    fi
  done
}

phase27() {
  title "FASE 27 — Aristas rojas solo en momentos clave (F195)"

  # Modelo puro: dos momentos de comprobación y ningún parpadeo permanente.
  grep_pass "el modelo declara la comprobación de entrada" "VERIFYING_ENTRY" "$VV_JS/model/room-visual.js"
  grep_pass "el modelo declara la comprobación de salida" "VERIFYING_EXIT" "$VV_JS/model/room-visual.js"
  grep_pass "la ventana de comprobación tiene techo" "VERIFY_HARD_CAP_MS" "$VV_JS/model/room-visual.js"
  grep_pass "sin datos frescos no se avisa" "live.door_stale === true && live.presence_stale === true" "$VV_JS/model/room-visual.js"

  # Escena: parpadeo acotado y ráfaga solo en la transición.
  grep_pass "el parpadeo tiene ritmo propio" "PRESENCE_BLINK_MS" "$VV_JS/scene/room-lantern.js"
  grep_pass "la comprobación se apaga al vencer su ventana" "until && now >= until" "$VV_JS/scene/room-lantern.js"
  grep_fail "ya no hay parpadeo permanente por ocupación incierta" "kind === 'UNCERTAIN'" "$VV_JS/scene/room-lantern.js"
  grep_pass "se resuelve que sigue alguien con una ráfaga" "presenceKind === 'LATCHED' && lastPresenceKind !== 'LATCHED'" "$VV_JS/scene/room-lantern.js"

  # F196.1: la ráfaga se anima hasta apagarse aunque el estado nuevo sea NONE.
  grep_pass "la linterna expone si la ráfaga sigue viva" "needsTick:" "$VV_JS/scene/room-lantern.js"
  grep_pass "el ticker consulta la ráfaga pendiente" "asset\.lantern\.needsTick" "$VV_JS/main.js"

  unit_node room-visual.test.js
  unit_node room-events.test.js
  unit_node lantern-flash-tick.test.js

  for doc in "$ROOT/docs/ops-viavalentia.md" "$ROOT/AGENTS.md"; do
    if grep -q 'F195' "$doc"; then
      pass "documentación actualizada ($(basename "$doc"))"
    else
      fail "$(basename "$doc") no menciona F195"
    fi
  done
}

phase28() {
  title "FASE 28 — Triángulo de anomalía sobre la etiqueta (F196)"

  # Tarjeta DOM: triángulo amarillo con «!» negro encima del nombre.
  grep_pass "el aviso de anomalía vive en la tarjeta de la sala" "vv-anomaly-badge" "$VV_JS/scene/room-card.js"
  grep_pass "el icono es un triángulo" "M11 1.4 21 18.6H1z" "$VV_JS/scene/room-card.js"
  grep_pass "el triángulo usa el color del contenedor" 'fill="currentColor"' "$VV_JS/scene/room-card.js"
  grep_pass "el «!» es negro" '<circle cx="11" cy="15.5" r="1.25" fill="#111"/>' "$VV_JS/scene/room-card.js"
  grep_pass "el aviso se inserta antes del rótulo" "root\.appendChild\(anomaly\)" "$VV_JS/scene/room-card.js"
  grep_pass "el encendido va por clase" ".vv-anomaly-badge--on" "$VV_ASSETS/viavalentia.css"
  grep_pass "oculto por defecto" ".vv-anomaly-badge \{" "$VV_ASSETS/viavalentia.css"

  # La escena ya no dibuja la baliza magenta.
  grep_fail "la linterna no crea la baliza antigua" "room-beacon" "$VV_JS/scene/room-lantern.js"
  grep_fail "no queda el mástil" "CylinderGeometry" "$VV_JS/scene/room-lantern.js"
  grep_fail "no queda el cono de la baliza" "ConeGeometry" "$VV_JS/scene/room-lantern.js"

  unit_node anomaly-badge.test.js

  for doc in "$ROOT/docs/ops-viavalentia.md" "$ROOT/AGENTS.md"; do
    if grep -q 'F196' "$doc"; then
      pass "documentación actualizada ($(basename "$doc"))"
    else
      fail "$(basename "$doc") no menciona F196"
    fi
  done
}

run_phase() {
  local n="$1"
  case "$n" in
    0) phase0 ;;
    1) phase1 ;; 2) phase2 ;; 3) phase3 ;; 4) phase4 ;; 5) phase5 ;;
    6) phase6 ;; 7) phase7 ;; 8) phase8 ;; 9) phase9 ;; 10) phase10 ;;
    11) phase11 ;; 12) phase12 ;; 13) phase13 ;; 14) phase14 ;;
    15) phase15 ;; 16) phase16 ;; 17) phase17 ;; 18) phase18 ;; 19) phase19 ;;
    20) phase20 ;; 21) phase21 ;; 22) phase22 ;; 23) phase23 ;; 24) phase24 ;; 25) phase25 ;;
    26) phase26 ;; 27) phase27 ;; 28) phase28 ;;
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
  --only=*)
    TO="${1#*=}"
    FROM="$TO"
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
  printf '  12 Spec y contratos F149.1\n  13 Identidad corporativa\n  14 Exploración y cámara estable\n'
  printf '  15 Ciclo de plantas y ascensor\n  16 Cámaras y directo\n  17 Demo 320\n'
  printf '  18 Responsive, accesibilidad y rendimiento\n  19 Cierre integral F149.1\n'
  printf '  20 Mejoras de uso del plano (F149.2)\n'
  printf '  21 Orientación real del plano (F149.3)\n'
  printf '  22 Listado numérico y vuelta a la vista normal (F149.6)\n'
  printf '  23 Nube, aristas y monigote visible (F149.7)\n'
  printf '  24 Monigote femenino y secuencia del umbral (F149.8)\n'
  printf '  25 Monigote negro encajado en la habitación (F149.10)\n'
  printf '  26 Listado de ocupaciones del plano (F149.11)\n'
  printf '  27 Aristas rojas solo en momentos clave (F195)\n'
  printf '  28 Triángulo de anomalía sobre la etiqueta (F196)\n'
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
