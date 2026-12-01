#!/bin/bash
# hotel-clip-compress — F193
#
# Recomprime los clips del hotel en mail para que ocupen el mínimo espacio
# conservando la reproducción en cualquier navegador:
#   H.264  libx264 preset slow  CRF 30  10 fps  sin audio  +faststart
#
# - Solo toca clips ORIGINAL (manifiesto distinto de COMPRESSED).
# - No toca clips con menos de HOTEL_CLIP_COMPRESS_MIN_AGE (6 h por defecto).
# - Valida con ffprobe (duración ±1 s y al menos 1 frame).
# - Solo sustituye si el nuevo fichero es más pequeño.
# - Idempotente y reanudable; un clip ya comprimido se salta.
# - Prioridad mínima: nice 19, ionice best-effort y las unidades systemd
#   añaden CPUQuota. Es un servidor compartido con producción.
set -u
set -o pipefail
umask 027

STORE="${HOTEL_CLIP_STORE:-/srv/hotel-clips}"
PAYLOAD="$STORE/store"
MIN_AGE="${HOTEL_CLIP_COMPRESS_MIN_AGE:-6h}"
CRF="${HOTEL_CLIP_CRF:-30}"
FPS="${HOTEL_CLIP_FPS:-10}"
PRESET="${HOTEL_CLIP_PRESET:-slow}"
THREADS="${HOTEL_CLIP_THREADS:-2}"
FFMPEG="${HOTEL_CLIP_FFMPEG:-ffmpeg}"
FFPROBE="${HOTEL_CLIP_FFPROBE:-ffprobe}"
LOG_DIR="${HOTEL_CLIP_LOG_DIR:-/var/log/cerraduras-hotel-clip}"
MAX_PER_RUN="${HOTEL_CLIP_COMPRESS_MAX:-50}"

mkdir -p -- "$LOG_DIR" 2>/dev/null || true
LOG="$LOG_DIR/compress.log"
log() { printf '%s %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*" | tee -a "$LOG"; }

# "6h" | "30m" | "3600" → minutos enteros (para find -mmin)
age_minutes() {
    local raw="$1"
    case "$raw" in
        *h) printf '%d' "$(( ${raw%h} * 60 ))" ;;
        *m) printf '%d' "${raw%m}" ;;
        *d) printf '%d' "$(( ${raw%d} * 1440 ))" ;;
        *)  printf '%d' "$raw" ;;
    esac
}

exec 9>"$STORE/.compress.lock" || { log 'no lock dir'; exit 1; }
flock -n 9 || { log 'ya hay una compresión en curso'; exit 0; }

[[ -d "$PAYLOAD" ]] || { log "sin almacén en $PAYLOAD"; exit 1; }

duration_of() {
    "$FFPROBE" -v error -show_entries format=duration \
        -of 'default=nw=1:nk=1' "$1" 2>/dev/null | head -1
}
frames_of() {
    "$FFPROBE" -v error -select_streams v:0 -count_packets \
        -show_entries stream=nb_read_packets -of 'default=nw=1:nk=1' "$1" 2>/dev/null | head -1
}

processed=0; skipped=0; failed=0; saved=0

while IFS= read -r -d '' file; do
    [[ $processed -ge $MAX_PER_RUN ]] && break
    meta="${file%.mp4}.json"
    if [[ -f "$meta" ]] && grep -q '"state":"COMPRESSED"' "$meta" 2>/dev/null; then
        skipped=$((skipped + 1)); continue
    fi

    size=$(stat -c '%s' -- "$file")
    [[ "$size" -gt 0 ]] || { skipped=$((skipped + 1)); continue; }

    tmp="${file%.mp4}.compressing.$$.mp4"
    if ! nice -n 19 ionice -c3 "$FFMPEG" -hide_banner -nostdin -loglevel error -y \
        -i "$file" -an \
        -c:v libx264 -preset "$PRESET" -crf "$CRF" -r "$FPS" \
        -threads "$THREADS" -pix_fmt yuv420p \
        -movflags +faststart "$tmp" 2>>"$LOG"; then
        log "FAIL encode $file"; rm -f -- "$tmp"; failed=$((failed + 1)); continue
    fi

    [[ -f "$tmp" ]] || { log "FAIL no output $file"; failed=$((failed + 1)); continue; }
    new_size=$(stat -c '%s' -- "$tmp")
    old_dur=$(duration_of "$file"); new_dur=$(duration_of "$tmp")
    new_frames=$(frames_of "$tmp")

    ok=1
    [[ "$new_size" =~ ^[0-9]+$ && "$new_size" -gt 0 ]] || ok=0
    [[ -n "${new_frames:-}" && "${new_frames:-0}" -ge 1 ]] || ok=0
    if [[ -n "${old_dur:-}" && -n "${new_dur:-}" ]]; then
        awk -v a="$old_dur" -v b="$new_dur" 'BEGIN { d = a - b; if (d < 0) d = -d; exit !(d <= 1.0) }' || ok=0
    fi

    if [[ $ok -eq 0 ]]; then
        log "FAIL validation $file (old=$size new=$new_size dur=$old_dur/$new_dur frames=${new_frames:-?})"
        rm -f -- "$tmp"; failed=$((failed + 1)); continue
    fi

    if [[ "$new_size" -ge "$size" ]]; then
        log "SKIP bigger $file ($size -> $new_size)"
        rm -f -- "$tmp"; skipped=$((skipped + 1)); continue
    fi

    sha=$(sha256sum -b -- "$tmp" | awk '{print $1}')
    # El servicio corre como root; el fichero debe seguir siendo del dueño
    # original (hotelclips) o el gate no podría leerlo.
    chown --reference="$file" -- "$tmp" 2>/dev/null || true
    chmod --reference="$file" -- "$tmp" 2>/dev/null || chmod 0640 -- "$tmp" 2>/dev/null || true
    mv -f -- "$tmp" "$file" || { log "FAIL move $file"; failed=$((failed + 1)); continue; }

    tmpmeta="${meta}.tmp.$$"
    printf '{"state":"COMPRESSED","bytes_original":"%s","bytes_final":"%s","sha256":"%s","codec":"h264","crf":%s,"fps":%s,"preset":"%s","compressed_at":"%s"}\n' \
        "$size" "$new_size" "$sha" "$CRF" "$FPS" "$PRESET" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" >"$tmpmeta"
    chown --reference="$file" -- "$tmpmeta" 2>/dev/null || true
    chmod --reference="$file" -- "$tmpmeta" 2>/dev/null || true
    mv -f -- "$tmpmeta" "$meta"

    saved=$((saved + size - new_size))
    processed=$((processed + 1))
    log "OK $file $size -> $new_size (sha $sha)"
done < <(find "$PAYLOAD" -type f -name '*.mp4' -mmin +"$(age_minutes "$MIN_AGE")" -print0 2>/dev/null | sort -z)

log "resumen: comprimidos=$processed saltados=$skipped fallos=$failed ahorro=$saved bytes"
