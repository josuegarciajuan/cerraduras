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
  MYSQL_PWD="$(pm_read DB_PASSWORD)" mysql -h"$(pm_read DB_HOST)" -P"$(pm_read DB_PORT)" \
    -u"$(pm_read DB_USER)" "$(pm_read DB_NAME)" -N -B -e "$1" 2>/dev/null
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

  check "trazabilidad RF ⇄ TSK de F149" bash "$ROOT/tools/spec-trace-check.sh" F149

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

  ( cd "$E2E" && F149_SHOTS="$SHOTS" ./node_modules/.bin/playwright test smoke.spec.js >/tmp/f149-smoke.log 2>&1 )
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

phase1() { not_implemented "FASE 1 (modelo de datos y planta)"; }
phase2() { not_implemented "FASE 2 (plantilla y seed)"; }
phase3() { not_implemented "FASE 3 (estado agregado en vivo)"; }
phase4() { not_implemented "FASE 4 (edición de asignaciones)"; }
phase5() { not_implemented "FASE 5 (acceso: gate, /viavalentia y panel)"; }
phase6() { not_implemented "FASE 6 (maqueta 3D estática)"; }
phase7() { not_implemented "FASE 7 (estado en vivo en 3D)"; }
phase8() { not_implemented "FASE 8 (interacción y control)"; }
phase9() { not_implemented "FASE 9 (navegación y accesibilidad)"; }
phase10() { not_implemented "FASE 10 (editor de posiciones)"; }
phase11() { not_implemented "FASE 11 (panel y verificación final)"; }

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
