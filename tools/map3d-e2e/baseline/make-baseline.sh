#!/usr/bin/env bash
# make-baseline.sh — convierte un log de api/bin/run-tests.sh en la línea base
# de F149 (recuentos + lista de fallos), para comparar en la fase final.
#
# Uso: tools/map3d-e2e/baseline/make-baseline.sh /tmp/f149-runner-baseline.log
# Salida: tools/map3d-e2e/baseline/f149-runner-baseline.txt
set -uo pipefail

IN="${1:?uso: make-baseline.sh <log-del-runner>}"
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="$HERE/f149-runner-baseline.txt"

[ -f "$IN" ] || { echo "no existe $IN" >&2; exit 1; }

# Quita códigos ANSI.
CLEAN="$(sed -E 's/\x1B\[[0-9;]*[mK]//g' "$IN")"

SUMMARY="$(printf '%s\n' "$CLEAN" | grep -E 'Resultados:' | tail -1)"
PASSED="$(printf '%s' "$SUMMARY" | grep -oE '[0-9]+ passed' | grep -oE '[0-9]+')"
FAILED="$(printf '%s' "$SUMMARY" | grep -oE '[0-9]+ failed' | grep -oE '[0-9]+')"
SKIPPED="$(printf '%s' "$SUMMARY" | grep -oE '[0-9]+ skipped' | grep -oE '[0-9]+')"

{
  echo "# Línea base del runner de cerraduras para F149"
  echo "# Generado: $(date -u +%Y-%m-%dT%H:%M:%SZ)"
  echo "# Fuente: $IN"
  echo "passed: ${PASSED:-0}"
  echo "failed: ${FAILED:-0}"
  echo "skipped: ${SKIPPED:-0}"
  echo ""
  echo "# Fallos observados (se toleran solo estos en la fase final):"
  printf '%s\n' "$CLEAN" | grep -E '^[[:space:]]*FAIL' | sed -E 's/^[[:space:]]*FAIL[[:space:]]*//' | sort -u
} > "$OUT"

echo "línea base escrita en $OUT"
grep -E '^(passed|failed|skipped):' "$OUT"
