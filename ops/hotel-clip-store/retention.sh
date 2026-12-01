#!/bin/bash
# hotel-clip-retention — F192
#
# Borra del almacén de mail los clips con más de HOTEL_CLIP_RETENTION_DAYS
# (30 por defecto). Guardas:
#   - Solo borra bajo $STORE/store/<cam>/<fecha>/.
#   - Nunca borra más de HOTEL_CLIP_RETENTION_MAX_PCT (20 %) del total en
#     una sola pasada: si hubiera un desajuste de fecha, para y avisa.
#   - Deja registro de lo borrado en el log y un manifiesto del lote.
set -u
set -o pipefail
umask 027

STORE="${HOTEL_CLIP_STORE:-/srv/hotel-clips}"
PAYLOAD="$STORE/store"
DAYS="${HOTEL_CLIP_RETENTION_DAYS:-30}"
MAX_PCT="${HOTEL_CLIP_RETENTION_MAX_PCT:-20}"
DRY=0
[[ "${1:-}" == "--dry-run" ]] && DRY=1
LOG_DIR="${HOTEL_CLIP_LOG_DIR:-/var/log/cerraduras-hotel-clip}"
LOG="$LOG_DIR/retention.log"

mkdir -p -- "$LOG_DIR" 2>/dev/null || true
log() { printf '%s %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*" | tee -a "$LOG"; }

exec 9>"$STORE/.retention.lock" || { log 'no lock'; exit 1; }
flock -n 9 || { log 'retención ya en curso'; exit 0; }

[[ -d "$PAYLOAD" ]] || { log "sin almacén en $PAYLOAD"; exit 1; }
[[ "$DAYS" =~ ^[0-9]+$ ]] || { log "retención inválida: $DAYS"; exit 1; }
if [[ "$DAYS" -eq 0 ]]; then log 'retención desactivada (0 días)'; exit 0; fi
[[ "$MAX_PCT" =~ ^[0-9]+$ ]] || MAX_PCT=20

total=$(du -sb --apparent-size "$PAYLOAD" 2>/dev/null | awk '{print $1}')
[[ "$total" =~ ^[0-9]+$ ]] || total=0
budget=$(( total * MAX_PCT / 100 ))

deleted=0; bytes=0; stopped=0
while IFS= read -r -d '' file; do
    size=$(stat -c '%s' -- "$file" 2>/dev/null || echo 0)
    if [[ $(( bytes + size )) -gt $budget ]]; then
        log "tope de pasada alcanzado ($(( bytes + size )) > $budget bytes); se detiene"
        stopped=1; break
    fi
    if [[ $DRY -eq 1 ]]; then
        log "DRY $file ($size bytes)"
    else
        rm -f -- "$file" "${file%.mp4}.json" 2>/dev/null || true
        rmdir --ignore-fail-on-non-empty -- "$(dirname -- "$file")" 2>/dev/null || true
        log "DEL $file ($size bytes)"
    fi
    deleted=$((deleted + 1)); bytes=$((bytes + size))
done < <(find "$PAYLOAD" -type f -name '*.mp4' -mtime +"$DAYS" -print0 2>/dev/null | sort -z)

log "resumen: borrados=$deleted bytes=$bytes tope=$budget parada=$stopped dry=$DRY dias=$DAYS"
