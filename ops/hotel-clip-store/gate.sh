#!/bin/bash
# hotel-clip-gate — F193
#
# Único punto de entrada por SSH para el almacén de clips del hotel.
# Se instala en /usr/local/bin/hotel-clip-gate y se fija como `command=` en
# authorized_keys del usuario `hotelclips`. Toda la comunicación va por
# SSH_ORIGINAL_COMMAND y stdin/stdout; no hay shell interactiva.
#
# Operaciones:
#   put <cam> <fecha> <id> <sha256> [bytes]   stdin → MP4, verifica hash
#   stat <cam> <fecha> <id>                   → OK <bytes> <sha> <state>
#   read <cam> <fecha> <id> <offset> <len>    → bytes exactos
#   delete <cam> <fecha> <id>                 → OK [deleted|not_found]
#   df                                        → OK <libre> <total>
#   ping                                      → OK <version>
#
# Seguridad: cada componente se valida con regex, el fichero resultante debe
# ser regular y no un symlink, y todas las rutas viven bajo $STORE.
set -u
set -o pipefail
umask 027

VERSION='f193-1'
STORE="${HOTEL_CLIP_STORE:-/srv/hotel-clips}"
INCOMING="$STORE/incoming"
PAYLOAD="$STORE/store"

fail() { printf 'ERR %s\n' "$1"; exit 1; }

sanitize_cam() {
    [[ "$1" =~ ^[a-z0-9][a-z0-9_-]{0,63}$ ]] || fail bad_camera
    printf '%s' "$1"
}
sanitize_date() {
    [[ "$1" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}$ ]] || fail bad_date
    printf '%s' "$1"
}
sanitize_id() {
    [[ "$1" =~ ^[0-9]{1,20}$ ]] || fail bad_id
    printf '%s' "$1"
}
sanitize_uint() {
    [[ "$1" =~ ^[0-9]{1,12}$ ]] || fail bad_number
    printf '%s' "$1"
}

clip_path() { # cam date id
    printf '%s/%s/%s/%s.mp4' "$PAYLOAD" "$1" "$2" "$3"
}
meta_path() {
    printf '%s/%s/%s/%s.json' "$PAYLOAD" "$1" "$2" "$3"
}

require_file() {
    local f="$1"
    [[ -f "$f" && ! -L "$f" ]] || fail not_found
    local dir
    dir=$(dirname "$f")
    case "$(readlink -f -- "$dir")/" in
        "$(readlink -f -- "$PAYLOAD")"/*) ;;
        *) fail outside_store ;;
    esac
}

state_of() { # file
    local meta="$1"
    if [[ -f "$meta" && ! -L "$meta" ]] && grep -q '"state":"COMPRESSED"' "$meta" 2>/dev/null; then
        printf 'COMPRESSED'
    else
        printf 'ORIGINAL'
    fi
}

write_meta() { # meta key value...
    local meta="$1"; shift
    local tmp="${meta}.tmp.$$"
    {
        printf '{'
        local first=1
        while [[ $# -ge 2 ]]; do
            [[ $first -eq 1 ]] || printf ','
            first=0
            printf '"%s":"%s"' "$1" "$2"
            shift 2
        done
        printf '}\n'
    } >"$tmp" || fail meta_write
    mv -f -- "$tmp" "$meta" || fail meta_move
}

cmd="${SSH_ORIGINAL_COMMAND:-}"
# No permitir metacaracteres de shell: solo la línea de argumentos esperada.
[[ "$cmd" =~ ^[A-Za-z][A-Za-z0-9_-]*(\ [A-Za-z0-9._/:-]+)*$ ]] || fail bad_command

read -r -a argv <<<"$cmd"
op="${argv[0]:-}"

case "$op" in
    ping)
        printf 'OK %s\n' "$VERSION"
        ;;

    df)
        read -r free total < <(df -P "$STORE" 2>/dev/null | awk 'NR==2 {print $4, $2}')
        [[ "$free" =~ ^[0-9]+$ && "$total" =~ ^[0-9]+$ ]] || fail df_failed
        printf 'OK %s %s\n' "$((free * 1024))" "$((total * 1024))"
        ;;

    list)
        # Inventario para auditoría: «<cam>/<fecha>/<id>.mp4 <bytes>» por línea.
        find "$PAYLOAD" -type f -name '*.mp4' -printf '%P %s\n' 2>/dev/null | sort
        ;;

    put)
        [[ ${#argv[@]} -ge 5 ]] || fail usage
        cam=$(sanitize_cam "${argv[1]}")
        date=$(sanitize_date "${argv[2]}")
        id=$(sanitize_id "${argv[3]}")
        expect_sha=$(printf '%s' "${argv[4]}" | tr 'A-F' 'a-f')
        [[ "$expect_sha" =~ ^[0-9a-f]{64}$ ]] || fail bad_sha

        mkdir -p -- "$INCOMING" || fail incoming
        tmp=$(mktemp "$INCOMING/$id.XXXXXX.part") || fail temp
        trap 'rm -f -- "$tmp"' EXIT
        # El cuerpo llega por stdin: primero a disco y después se firma.
        cat >"$tmp" || fail stdin_write
        bytes=$(stat -c '%s' -- "$tmp")
        sha=$(sha256sum -b -- "$tmp" | awk '{print $1}')
        if [[ "$sha" != "$expect_sha" ]]; then
            fail hash_mismatch
        fi
        if [[ ${#argv[@]} -ge 6 ]]; then
            [[ "$bytes" == "$(sanitize_uint "${argv[5]}")" ]] || fail size_mismatch
        fi
        final=$(clip_path "$cam" "$date" "$id")
        mkdir -p -- "$(dirname -- "$final")" || fail store_dir
        chmod 0750 -- "$(dirname -- "$final")" 2>/dev/null || true
        mv -f -- "$tmp" "$final" || fail move
        trap - EXIT
        write_meta "$(meta_path "$cam" "$date" "$id")" \
            state ORIGINAL id "$id" camera "$cam" date "$date" \
            sha256 "$sha" bytes "$bytes" created_at "$(date -u +%Y-%m-%dT%H:%M:%SZ)"
        printf 'OK %s %s\n' "$sha" "$bytes"
        ;;

    stat)
        [[ ${#argv[@]} -eq 4 ]] || fail usage
        cam=$(sanitize_cam "${argv[1]}")
        date=$(sanitize_date "${argv[2]}")
        id=$(sanitize_id "${argv[3]}")
        f=$(clip_path "$cam" "$date" "$id")
        if [[ ! -f "$f" ]]; then
            printf 'OK 0 - MISSING\n'
            exit 0
        fi
        require_file "$f"
        printf 'OK %s %s %s\n' "$(stat -c '%s' -- "$f")" \
            "$(sha256sum -b -- "$f" | awk '{print $1}')" \
            "$(state_of "$(meta_path "$cam" "$date" "$id")")"
        ;;

    read)
        [[ ${#argv[@]} -eq 6 ]] || fail usage
        cam=$(sanitize_cam "${argv[1]}")
        date=$(sanitize_date "${argv[2]}")
        id=$(sanitize_id "${argv[3]}")
        off=$(sanitize_uint "${argv[4]}")
        len=$(sanitize_uint "${argv[5]}")
        [[ "$len" -gt 0 && "$len" -le 33554432 ]] || fail bad_length
        f=$(clip_path "$cam" "$date" "$id")
        require_file "$f"
        exec dd if="$f" bs=256k iflag=nocache,skip_bytes,count_bytes \
            skip="$off" count="$len" status=none
        ;;

    delete)
        [[ ${#argv[@]} -eq 4 ]] || fail usage
        cam=$(sanitize_cam "${argv[1]}")
        date=$(sanitize_date "${argv[2]}")
        id=$(sanitize_id "${argv[3]}")
        f=$(clip_path "$cam" "$date" "$id")
        meta=$(meta_path "$cam" "$date" "$id")
        if [[ ! -e "$f" && ! -e "$meta" ]]; then
            printf 'OK not_found\n'
            exit 0
        fi
        rm -f -- "$f" "$meta" 2>/dev/null || fail delete_failed
        rmdir --ignore-fail-on-non-empty -- "$(dirname -- "$f")" 2>/dev/null || true
        printf 'OK deleted\n'
        ;;

    *)
        fail unknown_op
        ;;
esac
