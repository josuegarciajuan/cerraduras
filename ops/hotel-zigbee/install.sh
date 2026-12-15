#!/usr/bin/env bash
# Instalador idempotente del watchdog Zigbee del hotel (F204).
# Ejecutar como root en el nodo cerraduras. Soporta --dry-run.
set -euo pipefail

DRY_RUN=0
INIT_PASSWORD=1

for arg in "$@"; do
  case "$arg" in
    --dry-run) DRY_RUN=1 ;;
    --no-init-password) INIT_PASSWORD=0 ;;
    -h|--help)
      echo "Uso: install.sh [--dry-run] [--no-init-password]"
      exit 0
      ;;
    *)
      echo "Opción desconocida: $arg" >&2
      exit 2
      ;;
  esac
done

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
INSTALL_DIR="/opt/cerraduras-zigbee-watchdog"
STATE_DIR="/var/lib/cerraduras-zigbee-watchdog"
UNIT_SRC="$SCRIPT_DIR/cerraduras-zigbee-watchdog.service"
UNIT_DST="/etc/systemd/system/cerraduras-zigbee-watchdog.service"
PASSWORD_FILE="/etc/cerraduras/dongle-m.pass"
DONGLE_HOST="${DONGLE_HOST:-192.168.1.7}"

if [ "$(id -u)" -ne 0 ] && [ "$DRY_RUN" -eq 0 ]; then
  echo "Este instalador debe ejecutarse como root." >&2
  exit 1
fi

run() {
  if [ "$DRY_RUN" -eq 1 ]; then
    echo "[dry-run] $*"
  else
    "$@"
  fi
}

echo "== Watchdog Zigbee del hotel =="
run install -d -m 0755 "$INSTALL_DIR"
run install -d -m 0755 "$STATE_DIR"
run install -m 0755 "$SCRIPT_DIR/dongle_ctrl.py" "$INSTALL_DIR/dongle_ctrl.py"
run install -m 0755 "$SCRIPT_DIR/zigbee-watchdog.py" "$INSTALL_DIR/zigbee-watchdog.py"
run install -m 0644 "$UNIT_SRC" "$UNIT_DST"

if [ "$INIT_PASSWORD" -eq 1 ]; then
  if [ -f "$PASSWORD_FILE" ] && [ -s "$PASSWORD_FILE" ]; then
    echo "Contraseña del panel ya presente en $PASSWORD_FILE (no se modifica)."
  else
    echo "Inicializando contraseña del panel Dongle-M en $PASSWORD_FILE ..."
    run install -d -m 0700 "$(dirname "$PASSWORD_FILE")"
    if [ "$DRY_RUN" -eq 1 ]; then
      echo "[dry-run] python3 $INSTALL_DIR/dongle_ctrl.py --host $DONGLE_HOST --password-file $PASSWORD_FILE info (inicializa si falta)"
    else
      # Crea la contraseña si no existe (24 alfanuméricos, 0600) y autentica;
      # nunca imprime la contraseña.
      python3 "$INSTALL_DIR/dongle_ctrl.py" \
        --host "$DONGLE_HOST" \
        --password-file "$PASSWORD_FILE" \
        info >/dev/null || echo "Aviso: no se pudo autenticar con el panel Dongle-M (se reintentará en la primera recuperación)."
    fi
  fi
fi

run systemctl daemon-reload
run systemctl enable cerraduras-zigbee-watchdog.service
run systemctl restart cerraduras-zigbee-watchdog.service

if [ "$DRY_RUN" -eq 0 ]; then
  echo
  systemctl --no-pager --full status cerraduras-zigbee-watchdog.service || true
  echo
  echo "Estado: $STATE_DIR/state.json"
  [ -f "$STATE_DIR/state.json" ] && cat "$STATE_DIR/state.json" || true
else
  echo "[dry-run] systemctl --no-pager --full status cerraduras-zigbee-watchdog.service"
fi
