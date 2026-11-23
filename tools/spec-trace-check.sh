#!/usr/bin/env bash
# spec-trace-check.sh — comprueba la trazabilidad especificación ⇄ tareas.
#
# Uso: tools/spec-trace-check.sh F149
#
# Comprueba, en .specs/specs/{requirements,tasks}.md:
#   1. Existe un bloque «Fase <N>».
#   2. Todos los RF del rango declarado aparecen en requirements.
#   3. Cada RF aparece referenciado por al menos una tarea TSK-F<N>-xx.
#   4. Cada TSK-F<N>-xx referencia al menos un RF.
#
# Salida: líneas PASS/FAIL y código 1 si algo falla.
set -uo pipefail

PHASE="${1:?uso: spec-trace-check.sh F149}"
NUM="${PHASE#F}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
REQ="$ROOT/.specs/specs/requirements.md"
TASKS="$ROOT/.specs/specs/tasks.md"

fails=0
pass() { echo "PASS  $*"; }
fail() { echo "FAIL  $*"; fails=$((fails + 1)); }

[ -f "$REQ" ] || { fail "no existe $REQ"; exit 1; }
[ -f "$TASKS" ] || { fail "no existe $TASKS"; exit 1; }

# Sección de la fase (desde su cabecera hasta la siguiente «# Fase»).
section() {
  awk -v pat="Fase ${NUM} " 'index($0, "# " pat) || index($0, "# " substr(pat,5)) {f=1} f && /^# Fase [0-9]/ && !(index($0, "# " pat)) {exit} f' "$1"
}

REQ_SEC="$(section "$REQ")"
TSK_SEC="$(section "$TASKS")"

if [ -z "$REQ_SEC" ]; then
  fail "requirements.md no tiene sección «Fase ${NUM}»"
else
  pass "requirements.md tiene sección «Fase ${NUM}»"
fi
if [ -z "$TSK_SEC" ]; then
  fail "tasks.md no tiene sección «Fase ${NUM}»"
else
  pass "tasks.md tiene sección «Fase ${NUM}»"
fi

# RF declarados en requirements de esa fase.
RF_LIST="$(printf '%s\n' "$REQ_SEC" | grep -oE 'RF-[0-9]{3,4}' | sort -u)"
if [ -z "$RF_LIST" ]; then
  fail "la sección de fase no declara ningún RF-xxx"
  exit 1
fi
RF_COUNT=$(printf '%s\n' "$RF_LIST" | wc -l | tr -d ' ')
pass "requirements declara ${RF_COUNT} RF"

# Referencias de tasks: expande rangos «RF-571…RF-587».
expand_refs() {
  local tmp
  tmp="$(mktemp)"
  printf '%s\n' "$TSK_SEC" > "$tmp"
  python3 - "$tmp" <<'PY'
import re, sys
txt = open(sys.argv[1], encoding='utf-8').read()
refs = set()
for m in re.finditer(r'RF-(\d{3,4})\s*(?:…|\.\.\.|—|–|-|a)\s*(?:RF-)?(\d{3,4})', txt):
    a, b = int(m.group(1)), int(m.group(2))
    if a <= b and b - a <= 60:
        refs.update(f"RF-{i}" for i in range(a, b + 1))
for m in re.finditer(r'RF-(\d{3,4})', txt):
    refs.add(f"RF-{m.group(1)}")
print("\n".join(sorted(refs)))
PY
  rm -f "$tmp"
}
TASK_REFS="$(expand_refs)"

missing=0
for rf in $RF_LIST; do
  if ! printf '%s\n' "$TASK_REFS" | grep -qx "$rf"; then
    fail "$rf no está referenciado por ninguna tarea"
    missing=$((missing + 1))
  fi
done
[ "$missing" -eq 0 ] && pass "todos los RF tienen tarea"

# Cada TSK debe citar al menos un RF en su misma línea.
TSK_TOTAL=0
TSK_NO_REF=0
while IFS= read -r line; do
  TSK_TOTAL=$((TSK_TOTAL + 1))
  if ! printf '%s' "$line" | grep -qE 'RF-[0-9]{3,4}'; then
    fail "tarea sin RF: $(printf '%s' "$line" | cut -c1-70)"
    TSK_NO_REF=$((TSK_NO_REF + 1))
  fi
done < <(printf '%s\n' "$TSK_SEC" | grep -E '^- \[[ x]\] TSK-')
if [ "$TSK_TOTAL" -eq 0 ]; then
  fail "no hay tareas TSK-F${NUM}-xx"
elif [ "$TSK_NO_REF" -eq 0 ]; then
  pass "${TSK_TOTAL} tareas, todas con RF"
fi

echo "----"
if [ "$fails" -ne 0 ]; then
  echo "RESULT: FAIL (${fails})"
  exit 1
fi
echo "RESULT: PASS"
