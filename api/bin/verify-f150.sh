#!/usr/bin/env bash
# verify-f150.sh — verificación del cambio de antena guiado (F150).
#
#   bash api/bin/verify-f150.sh            # estático + units + estado de antenas
#   bash api/bin/verify-f150.sh --no-http  # sin comprobar la API en marcha
#
# Comprueba:
#   1. Sintaxis PHP/JS de lo tocado.
#   2. Units puros: conectividad, decisiones del motor, contrato, UI.
#   3. Captura de bridge del ingress (Node).
#   4. Migración 0166 aplicada y conectividad real de cada antena (HTTP).
#
# No toca MQTT, no abre ventanas de emparejamiento y no modifica datos.
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
API="$ROOT/api"
LOG="$API/logs/verify-f150.log"
API_BASE="${F150_API_BASE:-http://127.0.0.1:8080}"
HTTP=1
[ "${1:-}" = "--no-http" ] && HTTP=0

mkdir -p "$API/logs"
: > "$LOG"

PASSES=0
FAILS=0
SKIPS=0

log() { printf '%s\n' "$*" | tee -a "$LOG"; }
pass() { PASSES=$((PASSES+1)); log "  PASS  $*"; }
fail() { FAILS=$((FAILS+1)); log "  FAIL  $*"; }
skip() { SKIPS=$((SKIPS+1)); log "  SKIP  $*"; }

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
}

cd "$API" || exit 1

log "=== F150 · sintaxis ==="
for f in \
  src/Domain/Zigbee/ZigbeeAntennaConnectivity.php \
  src/Infrastructure/Zigbee/ZigbeeAntennaConnectivityService.php \
  src/Domain/Zigbee/ZigbeePackTransferEnginePlanner.php \
  src/Domain/Zigbee/ZigbeePackTransferService.php \
  src/Domain/Zigbee/ZigbeePackTransferRepository.php \
  src/Domain/Zigbee/ZigbeePackTransfer.php \
  src/Infrastructure/Zigbee/ZigbeeBridgeClient.php \
  src/Http/Controllers/ZigbeeAntennaController.php \
  src/Http/Controllers/ZigbeePackTransferController.php \
  bin/zigbee-transfer-worker.php \
  bin/zigbee-pack-transfer.php \
  public/index.php; do
  check "php -l $f" php -l "$f"
done
check "node -c zigbee-ingress/index.js" node --check bin/zigbee-ingress/index.js
check "node -c bridge-watch.js" node --check bin/zigbee-ingress/bridge-watch.js
check "node -c panel-v2.js" node --check public/panel/assets/panel-v2.js
check "bash -n worker-loop.sh" bash -n bin/worker-loop.sh

log ""
log "=== F150 · units ==="
check "conectividad de antenas" php tests/Unit/ZigbeeAntennaConnectivityTest.php
check "decisiones del motor" php tests/Unit/ZigbeePackTransferEnginePlannerTest.php
check "contrato del motor" php tests/Unit/ZigbeeTransferEngineContractTest.php
check "UI del cambio de antena" php tests/Unit/PanelAntennaTransferUiTest.php
check "planificador F147 intacto" php tests/Unit/ZigbeePackTransferPlannerTest.php
check "captura de bridge (Node)" node tests/Unit/bridge-watch.test.js
check "latido de la ingesta (Node)" node tests/Unit/ingress-heartbeat.test.js

log ""
log "=== F150 · migración ==="
if [ -f "$API/.env" ]; then
  if php -r '
      require __DIR__ . "/src/Support/Autoload.php";
      App\Support\Config::load(__DIR__ . "/.env");
      $pdo = App\Infrastructure\Db\PdoFactory::make();
      $cols = $pdo->query("SHOW COLUMNS FROM zigbee_pack_transfers")->fetchAll(PDO::FETCH_COLUMN);
      if (!in_array("phase", $cols, true)) { exit(10); }
      $tables = $pdo->query("SHOW TABLES LIKE \"zigbee_pack_transfer_events\"")->fetchAll(PDO::FETCH_COLUMN);
      if ($tables === []) { exit(11); }
      exit(0);
    ' >/dev/null 2>&1; then
    pass "0166 aplicada (phase + tabla de auditoría)"
  else
    fail "0166 no aplicada o incompleta — aplica api/migrations/0166_zigbee_transfer_engine.sql"
  fi
else
  skip "sin api/.env en este árbol (worktree): la migración se comprueba en producción"
fi

if [ "$HTTP" -eq 1 ]; then
  log ""
  log "=== F150 · API en marcha ==="
  if curl -sf -o /dev/null --max-time 4 "$API_BASE/api/v1/health" 2>/dev/null; then
    KEY=$(grep -m1 '^ADMIN-CLI' seeds/dev_api_keys.txt 2>/dev/null | awk '{print $2}')
    if [ -z "${KEY:-}" ]; then
      KEY=$(awk 'NF>=2{print $2; exit}' seeds/dev_api_keys.txt 2>/dev/null)
    fi
    if [ -n "${KEY:-}" ]; then
      BODY=$(curl -s --max-time 6 -H "X-API-Key: $KEY" "$API_BASE/api/v1/zigbee/antennas/connectivity" 2>/dev/null)
      if printf '%s' "$BODY" | grep -q '"connectivity"'; then
        pass "GET /api/v1/zigbee/antennas/connectivity responde"
        printf '%s' "$BODY" | php -r '
          $d = json_decode(stream_get_contents(STDIN), true);
          foreach (($d["items"] ?? []) as $i) {
            $c = $i["connectivity"] ?? [];
            $hb = $c["heartbeat_age_seconds"] ?? null;
            $tr = $c["traffic_age_seconds"] ?? null;
            fwrite(STDOUT, "        " . str_pad((string) ($i["code"] ?? "?"), 12) . ($c["online"] ? "ONLINE  " : "OFFLINE ") . str_pad((string) ($c["state"] ?? ""), 16) . " latido=" . ($hb === null ? "-" : $hb . "s") . " trafico=" . ($tr === null ? "-" : $tr . "s") . " · " . ($c["detail"] ?? "") . "\n");
          }'
        OFFLINE_COUNT=$(printf '%s' "$BODY" | php -r '
          $d = json_decode(stream_get_contents(STDIN), true);
          $n = 0;
          foreach (($d["items"] ?? []) as $i) {
            if (($i["enabled"] ?? true) && !(($i["connectivity"]["online"] ?? false))) { $n++; }
          }
          echo $n;')
        if [ "${OFFLINE_COUNT:-1}" = "0" ]; then
          pass "todas las antenas habilitadas están ONLINE"
        else
          fail "$OFFLINE_COUNT antena(s) habilitada(s) sin conexión"
        fi
      else
        fail "conectividad de antenas no responde como se espera"
      fi
    else
      skip "sin clave API en seeds/dev_api_keys.txt"
    fi
  else
    skip "API no responde en $API_BASE"
  fi
fi

log ""
log "=== RESUMEN F150 ==="
log "  $PASSES passed, $FAILS failed, $SKIPS skipped · log: $LOG"
[ "$FAILS" -eq 0 ] || exit 1
exit 0
