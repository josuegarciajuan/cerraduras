#!/bin/bash
# install-mail.sh — F192
#
# Instala en el nodo de almacén (mail / reconocimientoFacial prod) el almacén
# de clips del hotel: usuario, directorios, gate SSH, compresión nocturna y
# retención de 30 días.
#
# Uso:
#   bash install-mail.sh --key=/ruta/hotel-clip.pub [--dry-run]
#
# Idempotente: se puede ejecutar tantas veces como se quiera.
set -euo pipefail

SRC="$(cd "$(dirname "$0")" && pwd)"
STORE=/srv/hotel-clips
LIB=/usr/local/lib/cerraduras/hotel-clip
LOGDIR=/var/log/cerraduras-hotel-clip
KEY=""
DRY=0

for arg in "$@"; do
    case "$arg" in
        --key=*) KEY="${arg#*=}" ;;
        --dry-run) DRY=1 ;;
        -h|--help) sed -n '2,15p' "$0"; exit 0 ;;
        *) echo "argumento desconocido: $arg" >&2; exit 2 ;;
    esac
done

run() {
    if [[ $DRY -eq 1 ]]; then printf '[dry-run] %s\n' "$*"; else "$@"; fi
}

echo "== hotel-clip-store: instalación en $(hostname) =="

# 1. Usuario sin privilegios (solo entrada por gate).
if ! getent passwd hotelclips >/dev/null; then
    run useradd --system --home-dir "$STORE" --shell /bin/bash \
        --comment "Hotel clip store (F192)" hotelclips
else
    echo "usuario hotelclips ya existe"
fi
# Cuenta sin contraseña pero NO bloqueada: sshd rechaza cuentas con `!`.
run usermod -p '*' hotelclips

# 2. Directorios.
run install -d -m 0750 -o hotelclips -g hotelclips "$STORE" "$STORE/store" "$STORE/incoming"
run install -d -m 0750 "$LIB" "$LOGDIR"
run chown -R hotelclips:hotelclips "$STORE"

# 3. Gate y utilidades.
run install -m 0755 "$SRC/gate.sh" /usr/local/bin/hotel-clip-gate
run install -m 0755 "$SRC/compress.sh" "$LIB/hotel-clip-compress"
run install -m 0755 "$SRC/retention.sh" "$LIB/hotel-clip-retention"

# 4. Clave restringida.
if [[ -n "$KEY" ]]; then
    [[ -f "$KEY" ]] || { echo "clave no encontrada: $KEY" >&2; exit 3; }
    shoot="$STORE/.ssh"
    run install -d -m 0700 -o hotelclips -g hotelclips "$shoot"
    touch /tmp/hotel-clip-authorized_keys.$$
    exec_line="command=\"/usr/local/bin/hotel-clip-gate\",restrict $(cat "$KEY")"
    if [[ $DRY -eq 1 ]]; then
        printf '[dry-run] authorized_keys ← %s\n' "$exec_line"
        rm -f /tmp/hotel-clip-authorized_keys.$$
    else
        if [[ -f "$shoot/authorized_keys" ]] && grep -qF "$(cut -d' ' -f2 "$KEY")" "$shoot/authorized_keys"; then
            echo "clave ya autorizada"
        else
            printf '%s\n' "$exec_line" >>"$shoot/authorized_keys"
            echo "clave añadida a authorized_keys"
        fi
        chown hotelclips:hotelclips "$shoot/authorized_keys"
        chmod 0600 "$shoot/authorized_keys"
        rm -f /tmp/hotel-clip-authorized_keys.$$
    fi
fi

# 5. sshd dedicado + firewall del tailnet.
run install -m 0644 "$SRC/hotel-clip-sshd.conf" /etc/ssh/sshd_hotelclip_config
if [[ $DRY -eq 0 ]]; then
    /usr/sbin/sshd -t -f /etc/ssh/sshd_hotelclip_config || { echo "config sshd inválida" >&2; exit 4; }
fi
if ! ufw status 2>/dev/null | grep -q '^2222/tcp.*ALLOW IN.*tailscale0'; then
    if ufw status >/dev/null 2>&1; then
        run ufw allow in on tailscale0 to any port 2222 proto tcp comment 'hotel-clip-store (F192)'
    fi
fi

# 6. Unidades systemd.
run install -m 0644 "$SRC/systemd/cerraduras-hotel-clip-sshd.service" /etc/systemd/system/
run install -m 0644 "$SRC/systemd/cerraduras-hotel-clip-compress.service" /etc/systemd/system/
run install -m 0644 "$SRC/systemd/cerraduras-hotel-clip-compress.timer" /etc/systemd/system/
run install -m 0644 "$SRC/systemd/cerraduras-hotel-clip-retention.service" /etc/systemd/system/
run install -m 0644 "$SRC/systemd/cerraduras-hotel-clip-retention.timer" /etc/systemd/system/
run systemctl daemon-reload
run systemctl enable --now cerraduras-hotel-clip-sshd.service
run systemctl enable --now cerraduras-hotel-clip-compress.timer
run systemctl enable --now cerraduras-hotel-clip-retention.timer

echo "== fin =="
if [[ $DRY -eq 0 ]]; then
    systemctl --no-pager --lines=0 list-timers 'cerraduras-hotel-clip-*' || true
    ss -ltn | grep -E ':2222\b' || echo 'AVISO: el sshd dedicado no escucha en 2222'
fi
