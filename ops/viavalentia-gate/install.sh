#!/usr/bin/env bash
# install.sh — instala el gate de «Vía Valentia» (F149).
#
# Crea /root/viavalentia-gate (código versionado en ops/viavalentia-gate),
# su .env (con el MISMO PATTERN_HASH que panel-gate-elfico y un GATE_SECRET
# propio), el secreto compartido con PHP y la unidad systemd.
#
# Uso:
#   sudo bash ops/viavalentia-gate/install.sh [--port=8096]
#
# Idempotente: no reescribe un .env existente salvo que falte alguna clave.
# Nunca imprime secretos.
set -euo pipefail

SRC="$(cd "$(dirname "$0")" && pwd)"
DEST="${VV_GATE_DIR:-/root/viavalentia-gate}"
ELFICO_ENV="${ELFICO_ENV:-/root/panel-gate-elfico/.env}"
TOKEN_FILE="${GATE_TOKEN_FILE:-/etc/cerraduras/viavalentia-gate.secret}"
PORT="${PORT:-8096}"
UNIT=/etc/systemd/system/viavalentia-gate.service

if [ "$(id -u)" -ne 0 ]; then
  echo "Ejecuta como root" >&2
  exit 1
fi

echo "[1/6] Copiando código a ${DEST}"
mkdir -p "$DEST"
cp -r "$SRC/lib" "$SRC/public" "$SRC/bin" "$SRC/server.js" "$SRC/package.json" "$DEST/"
if [ -f "$SRC/package-lock.json" ]; then
  cp "$SRC/package-lock.json" "$DEST/"
fi

echo "[2/6] Dependencias"
if [ ! -d "$DEST/node_modules" ]; then
  ( cd "$DEST" && npm install --omit=dev --no-audit --no-fund )
fi

echo "[3/6] Secreto compartido con PHP (${TOKEN_FILE})"
mkdir -p "$(dirname "$TOKEN_FILE")"
if [ ! -s "$TOKEN_FILE" ]; then
  head -c 32 /dev/urandom | xxd -p -c 64 > "$TOKEN_FILE"
fi
chmod 600 "$TOKEN_FILE"

echo "[4/6] .env del gate"
if [ ! -f "$DEST/.env" ]; then
  if [ ! -s "$ELFICO_ENV" ]; then
    echo "Falta ${ELFICO_ENV}: de ahí se copia el patrón." >&2
    exit 1
  fi
  PATTERN_HASH="$(grep -E '^PATTERN_HASH=' "$ELFICO_ENV" | head -1 | cut -d= -f2-)"
  if [ -z "$PATTERN_HASH" ]; then
    echo "No se encontró PATTERN_HASH en ${ELFICO_ENV}" >&2
    exit 1
  fi
  GATE_SECRET="$(head -c 32 /dev/urandom | xxd -p -c 64)"
  umask 077
  cat > "$DEST/.env" <<EOF
PORT=${PORT}
COOKIE_NAME=vv_session
COOKIE_SECURE=true
COOKIE_DOMAIN=
SESSION_TTL_DAYS=12
BACKEND=http://127.0.0.1:8080
PROXY_PREFIX=/viavalentia
GATE_TOKEN_FILE=${TOKEN_FILE}
GATE_SECRET=${GATE_SECRET}
PATTERN_HASH=${PATTERN_HASH}
PATTERN_HASH_VIEWER=${PATTERN_HASH}
PATTERN_HASH_EDITOR=
EOF
  chmod 600 "$DEST/.env"
  echo "  .env creado (patrón de solo lectura copiado del gate del Panel Élfico)"
  echo "  fija el patrón de edición con: node ${DEST}/bin/set-pattern.js --role=editor --stdin"
else
  echo "  .env ya existe: se conserva"
  # Migración F149.5: instalaciones antiguas solo tienen PATTERN_HASH; ese
  # patrón sigue valiendo como solo lectura.
  if ! grep -qE '^PATTERN_HASH_VIEWER=' "$DEST/.env"; then
    OLD_HASH="$(grep -E '^PATTERN_HASH=' "$DEST/.env" | head -1 | cut -d= -f2-)"
    if [ -n "$OLD_HASH" ]; then
      printf 'PATTERN_HASH_VIEWER=%s\n' "$OLD_HASH" >> "$DEST/.env"
      chmod 600 "$DEST/.env"
      echo "  PATTERN_HASH_VIEWER añadido (solo lectura)"
    fi
  fi
  if ! grep -qE '^PATTERN_HASH_EDITOR=' "$DEST/.env"; then
    printf 'PATTERN_HASH_EDITOR=\n' >> "$DEST/.env"
    chmod 600 "$DEST/.env"
    echo "  PATTERN_HASH_EDITOR vacío: /viavalentia será solo lectura hasta fijarlo"
  fi
fi

echo "[5/6] Unidad systemd"
cat > "$UNIT" <<EOF
[Unit]
Description=viavalentia-gate — pattern-unlock gate for the Vía Valentia 3D map
Documentation=file://${DEST}/server.js
After=network.target

[Service]
Type=simple
WorkingDirectory=${DEST}
ExecStart=/usr/bin/node ${DEST}/server.js
Restart=always
RestartSec=3
Environment=NODE_ENV=production
NoNewPrivileges=true
PrivateTmp=true
StandardOutput=journal
StandardError=journal

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable --now viavalentia-gate.service

echo "[6/6] Estado"
systemctl --no-pager --lines=3 status viavalentia-gate.service || true
ss -ltn | grep -E ":${PORT}\b" || true
echo "Hecho. Falta el ProxyPass de Apache hacia 127.0.0.1:${PORT} (ver docs/ops-viavalentia.md)."
