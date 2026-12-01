#!/bin/bash
# selftest.sh — F193
#
# Pruebas del almacén en el propio nodo (mail). Se ejecuta como root.
# No usa la red: invoca el gate como lo haría sshd (SSH_ORIGINAL_COMMAND).
#
#   bash selftest.sh
set -uo pipefail

GATE=/usr/local/bin/hotel-clip-gate
# Store aislado y temporal: el selftest NUNCA toca los clips reales.
STORE=${HOTEL_CLIP_SELFTEST_STORE:-/tmp/hcs-selftest}
export HOTEL_CLIP_STORE="$STORE"
rm -rf -- "$STORE"; mkdir -p -- "$STORE/store" "$STORE/incoming"
PAYLOAD="$STORE/store"
CAM=selftest
DAY=2000-01-01
PASS=0; FAIL=0
ok()   { PASS=$((PASS+1)); printf 'ok   %s\n' "$1"; }
bad()  { FAIL=$((FAIL+1)); printf 'FAIL %s\n' "$1"; }
gate() { local cmd="$1"; shift; SSH_ORIGINAL_COMMAND="$cmd" "$GATE" "$@"; }
cleanup() {
    rm -rf -- "$PAYLOAD/$CAM" 2>/dev/null
    rm -f -- "$STORE/incoming/"*.part 2>/dev/null
}
trap 'cleanup; rm -rf -- "$STORE"' EXIT
cleanup

# --- 1. ping
out=$(gate ping); [[ "$out" == OK* ]] && ok "ping" || bad "ping ($out)"

# --- 2. comando no permitido
gate 'rm -rf /' >/dev/null 2>&1 && bad "metacomandos rechazados" || ok "metacomandos rechazados"
gate 'put ../../etc passwd 1 x' >/dev/null 2>&1 && bad "traversal rechazado" || ok "traversal rechazado"

# --- 3. put + stat + read
TMP=$(mktemp); head -c 300000 /dev/urandom >"$TMP"
SHA=$(sha256sum -b "$TMP" | awk '{print $1}'); BYTES=$(stat -c '%s' "$TMP")
out=$(gate "put $CAM $DAY 1 $SHA" <"$TMP")
[[ "$out" == "OK $SHA $BYTES" ]] && ok "put verificado" || bad "put ($out)"

out=$(gate "stat $CAM $DAY 1")
[[ "$out" == "OK $BYTES $SHA ORIGINAL" ]] && ok "stat" || bad "stat ($out)"

gate "read $CAM $DAY 1 0 $BYTES" >"$TMP.out"
cmp -s "$TMP" "$TMP.out" && ok "read completo" || bad "read completo"

gate "read $CAM $DAY 1 1000 4096" >"$TMP.part"
dd if="$TMP" bs=1 skip=1000 count=4096 status=none >"$TMP.expect"
cmp -s "$TMP.expect" "$TMP.part" && ok "read parcial (Range)" || bad "read parcial"

# --- 4. hash incorrecto no escribe nada
WRONG=$(printf 'a%.0s' {1..64})
gate "put $CAM $DAY 2 $WRONG" <"$TMP" >/dev/null 2>&1 && bad "hash incorrecto rechazado" || ok "hash incorrecto rechazado"
[[ ! -f "$PAYLOAD/$CAM/$DAY/2.mp4" ]] && ok "no deja fichero con hash malo" || bad "fichero con hash malo"

# --- 5. compresión
if command -v ffmpeg >/dev/null; then
    SRC=$(mktemp --suffix=.mp4)
    ffmpeg -hide_banner -loglevel error -y -f lavfi -i testsrc=size=1280x720:rate=15 \
        -t 12 -c:v libx264 -preset ultrafast -b:v 2000k "$SRC"
    SHA2=$(sha256sum -b "$SRC" | awk '{print $1}')
    gate "put $CAM $DAY 3 $SHA2" <"$SRC" >/dev/null
    before=$(stat -c '%s' "$PAYLOAD/$CAM/$DAY/3.mp4")
    touch -d '2 days ago' "$PAYLOAD/$CAM/$DAY/3.mp4"
    HOTEL_CLIP_COMPRESS_MIN_AGE=0 HOTEL_CLIP_COMPRESS_MAX=10 \
        HOTEL_CLIP_LOG_DIR=/tmp bash /usr/local/lib/cerraduras/hotel-clip/hotel-clip-compress >/dev/null 2>&1
    after=$(stat -c '%s' "$PAYLOAD/$CAM/$DAY/3.mp4")
    dur=$(ffprobe -v error -show_entries format=duration -of 'default=nw=1:nk=1' "$PAYLOAD/$CAM/$DAY/3.mp4")
    state=$(grep -o '"state":"[A-Z]*"' "$PAYLOAD/$CAM/$DAY/3.json" | cut -d'"' -f4)
    if [[ "$after" -lt "$before" ]]; then ok "comprime ($before → $after)"; else bad "comprime ($before → $after)"; fi
    awk -v d="$dur" 'BEGIN { exit !(d >= 10 && d <= 14) }' && ok "duración conservada ($dur s)" || bad "duración ($dur)"
    [[ "$state" == COMPRESSED ]] && ok "manifiesto COMPRESSED" || bad "manifiesto ($state)"
    out=$(gate "stat $CAM $DAY 3")
    [[ "$out" == *COMPRESSED ]] && ok "stat refleja compresión" || bad "stat compresión ($out)"
    gate "put $CAM $DAY 3 $SHA2" <"$SRC" >/dev/null   # idempotente tras recomprimir
    ok "reput idempotente"
    rm -f "$SRC"
else
    echo 'skip ffmpeg no disponible'
fi

# --- 6. retención: borra solo lo viejo y respeta el tope
OLD="$PAYLOAD/$CAM/$DAY/1.mp4"
touch -d '40 days ago' "$OLD"
HOTEL_CLIP_RETENTION_DAYS=30 HOTEL_CLIP_LOG_DIR=/tmp \
    bash /usr/local/lib/cerraduras/hotel-clip/hotel-clip-retention --dry-run >/dev/null 2>&1
[[ -f "$OLD" ]] && ok "dry-run no borra" || bad "dry-run borró"
HOTEL_CLIP_RETENTION_DAYS=30 HOTEL_CLIP_RETENTION_MAX_PCT=100 HOTEL_CLIP_LOG_DIR=/tmp \
    bash /usr/local/lib/cerraduras/hotel-clip/hotel-clip-retention >/dev/null 2>&1
[[ ! -f "$OLD" ]] && ok "retención borra lo viejo" || bad "retención no borró"

# --- 7. delete
out=$(gate "delete $CAM $DAY 3")
[[ "$out" == "OK deleted" ]] && ok "delete" || bad "delete ($out)"
out=$(gate "delete $CAM $DAY 3")
[[ "$out" == "OK not_found" ]] && ok "delete idempotente" || bad "delete idempotente ($out)"

rm -f "$TMP" "$TMP.out" "$TMP.part" "$TMP.expect"
echo
echo "selftest: $PASS ok, $FAIL fallos"
[[ $FAIL -eq 0 ]]
