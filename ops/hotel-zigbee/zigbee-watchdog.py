#!/usr/bin/env python3
"""Vigilancia y recuperación automática del Zigbee2MQTT del hotel (F204).

Demonio autónomo (stdlib) que cada tick observa el contenedor Z2M, el estado
retenido `bridge/state` y la conectividad TCP del Dongle-M, y aplica una
escalera de recuperación con cooldowns:

  restart contenedor (o stop+start si detecta bucle)
  -> reboot MG24 (panel Dongle-M)
  -> reboot completo del Dongle
  -> needs_physical (cooldown largo, solo monitorizar)

La decisión es una función pura `decide(state, observation, now, config)` para
poder probarla sin Docker. Estado persistido en JSON atómico (0644).
Nunca registra credenciales MQTT/panel ni hace polling de sensores.
"""
import argparse
import datetime
import json
import os
import signal
import socket
import subprocess
import sys
import tempfile
import threading
import time

DEFAULT_CONFIG = {
    "grace_seconds": 60,
    "min_action_interval_seconds": 30,
    "loop_window_seconds": 600,
    "loop_restart_threshold": 3,
    "loop_pause_seconds": 60,
    "restart_container_max_per_hour": 2,
    "reboot_mg24_max_per_hour": 2,
    "reboot_all_min_interval_seconds": 1800,
    "long_cooldown_seconds": 3600,
    "attempts_keep": 50,
}

DEFAULT_STATE_FILE = "/var/lib/cerraduras-zigbee-watchdog/state.json"
DEFAULT_ENV_FILE = "/opt/cerraduras-zigbee/.env"
DEFAULT_Z2M_CONTAINER = "zigbee-local-zigbee2mqtt-1"
DEFAULT_MOSQUITTO_CONTAINER = "zigbee-local-mosquitto-1"
DEFAULT_TOPIC_PREFIX = "zigbee2mqtt"
DEFAULT_DONGLE_HOST = "192.168.1.7"
DEFAULT_PASSWORD_FILE = "/etc/cerraduras/dongle-m.pass"


# ---------------------------------------------------------------------------
# Utilidades de tiempo / estado
# ---------------------------------------------------------------------------

def iso(ts):
    return datetime.datetime.fromtimestamp(ts, datetime.timezone.utc).isoformat(
        timespec="seconds"
    ).replace("+00:00", "Z")


def parse_iso(text):
    if not text:
        return None
    try:
        return datetime.datetime.fromisoformat(
            str(text).replace("Z", "+00:00")
        ).timestamp()
    except Exception:
        return None


def new_state():
    return {
        "updated_at": None,
        "state": "ok",
        "bridge_state": "unknown",
        "container": {
            "running": None,
            "status": None,
            "started_at": None,
            "restart_count": None,
            "health": None,
        },
        "adapter_tcp_ok": None,
        "attempts": [],
        "last_action": None,
        "last_error": None,
        # Campos internos de la escalera
        "unhealthy_since": None,
        "stage": 0,
        "last_action_at": None,
        "physical_until": None,
        "restart_samples": [],
        "last_recovery_at": None,
    }


def merge_config(config):
    cfg = dict(DEFAULT_CONFIG)
    if config:
        cfg.update({k: v for k, v in config.items() if v is not None})
    return cfg


def _count_attempts(state, actions, now, window):
    """Cuenta intentos de las acciones dadas dentro de la ventana (s)."""
    total = 0
    for attempt in state.get("attempts") or []:
        if attempt.get("action") not in actions:
            continue
        at = parse_iso(attempt.get("at"))
        if at is not None and now - at <= window:
            total += 1
    return total


def _last_attempt_at(state, actions):
    latest = None
    for attempt in state.get("attempts") or []:
        if attempt.get("action") not in actions:
            continue
        at = parse_iso(attempt.get("at"))
        if at is not None and (latest is None or at > latest):
            latest = at
    return latest


def _get_observation_fields(observation):
    obs = observation or {}
    cont = obs.get("container") or {}
    bridge = obs.get("bridge_state")
    if bridge not in ("online", "offline", "unknown"):
        bridge = "unknown"
    return {
        "running": obs.get("container_running", cont.get("running")),
        "status": obs.get("container_status", cont.get("status")),
        "started_at": obs.get("started_at", cont.get("started_at")),
        "restart_count": obs.get("restart_count", cont.get("restart_count")),
        "health": obs.get("health", cont.get("health")),
        "bridge_state": bridge,
        "adapter_tcp_ok": obs.get("adapter_tcp_ok"),
        "error": obs.get("error"),
    }


def _detect_loop(state, now, cfg):
    """Detecta bucle de reinicios por RestartCount o StartedAt cambiante."""
    samples = state.get("restart_samples") or []
    window = cfg["loop_window_seconds"]
    recent = [s for s in samples if now - s.get("at", now) <= window]
    if len(recent) < 2:
        return False
    rcs = [s.get("restart_count") for s in recent if isinstance(s.get("restart_count"), int)]
    if rcs and (max(rcs) - min(rcs)) >= cfg["loop_restart_threshold"]:
        return True
    changes = 0
    prev = recent[0].get("started_at")
    for sample in recent[1:]:
        cur = sample.get("started_at")
        if prev is not None and cur is not None and cur != prev:
            changes += 1
        if cur is not None:
            prev = cur
    return changes >= cfg["loop_restart_threshold"]


def decide(state, observation, now, config=None):
    """Decisión pura de un tick.

    Devuelve dict con:
      - state: estado textual resultante (ok|recovering|needs_physical)
      - action: None o {type, reason, ...} a ejecutar por el llamador
      - new_state: estado persistible actualizado
      - reason: motivo del tick
    """
    cfg = merge_config(config)
    st = json.loads(json.dumps(state)) if state else new_state()
    for key, value in new_state().items():
        st.setdefault(key, value)
    obs = _get_observation_fields(observation)

    st["updated_at"] = iso(now)
    st["bridge_state"] = obs["bridge_state"]
    st["adapter_tcp_ok"] = obs["adapter_tcp_ok"]
    st["container"] = {
        "running": obs["running"],
        "status": obs["status"],
        "started_at": obs["started_at"],
        "restart_count": obs["restart_count"],
        "health": obs["health"],
    }
    if obs["error"]:
        st["last_error"] = str(obs["error"])[:500]

    # Muestra para detección de bucle
    st["restart_samples"] = [
        s for s in (st.get("restart_samples") or [])
        if now - s.get("at", now) <= cfg["loop_window_seconds"]
    ]
    if obs["started_at"] is not None or obs["restart_count"] is not None:
        st["restart_samples"].append({
            "at": now,
            "restart_count": obs["restart_count"],
            "started_at": obs["started_at"],
        })

    healthy = (obs["bridge_state"] == "online" and obs["running"] is True)
    if healthy:
        prev = st.get("state")
        recovered = prev not in ("ok", None) or bool(st.get("attempts"))
        if recovered:
            st["last_recovery_at"] = iso(now)
            st["last_action"] = "recovered"
        st["state"] = "ok"
        st["unhealthy_since"] = None
        st["stage"] = 0
        st["last_action_at"] = None
        st["physical_until"] = None
        st["restart_samples"] = []
        st["attempts"] = []
        st["last_error"] = None
        return {
            "state": "ok",
            "action": None,
            "new_state": st,
            "reason": "recovered" if recovered else "healthy",
        }

    # No sano
    if st.get("unhealthy_since") is None:
        st["unhealthy_since"] = now

    # Fin del cooldown largo: reintentar escalera desde el principio
    if st.get("physical_until") is not None and now >= st["physical_until"]:
        st["physical_until"] = None
        st["stage"] = 0
        st["unhealthy_since"] = st.get("unhealthy_since") or now
        st["last_action_at"] = None

    if st.get("physical_until") is not None and now < st["physical_until"]:
        st["state"] = "needs_physical"
        return {
            "state": "needs_physical",
            "action": None,
            "new_state": st,
            "reason": "long_cooldown",
        }

    elapsed = now - st["unhealthy_since"]
    if elapsed < cfg["grace_seconds"]:
        st["state"] = "recovering"
        return {
            "state": "recovering",
            "action": None,
            "new_state": st,
            "reason": "grace",
        }

    if st.get("last_action_at") is not None and \
            now - st["last_action_at"] < cfg["min_action_interval_seconds"]:
        st["state"] = "recovering"
        return {
            "state": "recovering",
            "action": None,
            "new_state": st,
            "reason": "cooldown",
        }

    loop = _detect_loop(st, now, cfg)
    reason = "bridge_%s" % obs["bridge_state"]
    if obs["running"] is not True:
        reason = "container_not_running"

    def emit(action_type, extra=None, result="pending"):
        st["last_action"] = action_type
        st["last_action_at"] = now
        attempt = {"at": iso(now), "action": action_type, "result": result}
        st.setdefault("attempts", []).append(attempt)
        st["attempts"] = st["attempts"][-cfg["attempts_keep"]:]
        action = {"type": action_type, "reason": reason}
        if extra:
            action.update(extra)
        return action

    stage = int(st.get("stage") or 0)

    # 1) Reinicio del contenedor (o stop+start si hay bucle)
    if stage == 0:
        used = _count_attempts(
            st, ("restart_container", "stop_start_container"), now, 3600
        )
        if used < cfg["restart_container_max_per_hour"]:
            if loop:
                st["stage"] = 1
                st["state"] = "recovering"
                # Limpiar muestras evita redetectar el bucle tras romperlo
                st["restart_samples"] = []
                action = emit(
                    "stop_start_container",
                    {"pause_seconds": cfg["loop_pause_seconds"]},
                )
            else:
                st["stage"] = 1
                st["state"] = "recovering"
                action = emit("restart_container")
            return {
                "state": "recovering",
                "action": action,
                "new_state": st,
                "reason": "loop_detected" if loop else reason,
            }
        stage = 1
        st["stage"] = 1

    # 2) Reboot del MG24
    if stage == 1:
        used = _count_attempts(st, ("reboot_mg24",), now, 3600)
        if used < cfg["reboot_mg24_max_per_hour"]:
            st["stage"] = 2
            st["state"] = "recovering"
            action = emit("reboot_mg24", {"target": "mg24"})
            return {
                "state": "recovering",
                "action": action,
                "new_state": st,
                "reason": reason,
            }
        stage = 2
        st["stage"] = 2

    # 3) Reboot completo del Dongle
    if stage == 2:
        last_all = _last_attempt_at(st, ("reboot_all",))
        if last_all is None or \
                now - last_all >= cfg["reboot_all_min_interval_seconds"]:
            st["stage"] = 3
            st["state"] = "recovering"
            action = emit("reboot_all", {"target": "all"})
            return {
                "state": "recovering",
                "action": action,
                "new_state": st,
                "reason": reason,
            }
        stage = 3
        st["stage"] = 3

    # 4) Agotado: requiere intervención física
    st["state"] = "needs_physical"
    st["physical_until"] = now + cfg["long_cooldown_seconds"]
    action = emit("needs_physical", result="flagged")
    return {
        "state": "needs_physical",
        "action": action,
        "new_state": st,
        "reason": reason,
    }


# ---------------------------------------------------------------------------
# Observación del entorno (subprocess/socket)
# ---------------------------------------------------------------------------

def read_env_file(path):
    """Lee KEY=VALUE de un .env sin ejecutar nada ni registrarlo."""
    values = {}
    try:
        with open(path, "r", encoding="utf-8") as fh:
            for line in fh:
                line = line.strip()
                if not line or line.startswith("#") or "=" not in line:
                    continue
                key, value = line.split("=", 1)
                key = key.strip()
                value = value.strip()
                if len(value) >= 2 and value[0] == value[-1] and value[0] in ("'", '"'):
                    value = value[1:-1]
                values[key] = value
    except OSError:
        pass
    return values


def observe(config):
    """Toma una observación del contenedor, bridge/state y TCP del adaptador."""
    obs = {
        "container_running": None,
        "container_status": None,
        "started_at": None,
        "restart_count": None,
        "health": None,
        "bridge_state": "unknown",
        "adapter_tcp_ok": None,
        "error": None,
    }
    errors = []

    # 1) Estado del contenedor Z2M
    try:
        proc = subprocess.run(
            ["docker", "inspect", "--format", "{{json .State}}", config["z2m_container"]],
            capture_output=True, text=True, timeout=10, check=False,
        )
        if proc.returncode == 0 and proc.stdout.strip():
            data = json.loads(proc.stdout.strip())
            obs["container_running"] = bool(data.get("Running"))
            obs["container_status"] = data.get("Status")
            obs["started_at"] = data.get("StartedAt")
            health = data.get("Health")
            if isinstance(health, dict):
                obs["health"] = health.get("Status")
            # RestartCount está en la raíz del inspect, no dentro de .State.
            rc = subprocess.run(
                ["docker", "inspect", "--format", "{{.RestartCount}}", config["z2m_container"]],
                capture_output=True, text=True, timeout=10, check=False,
            )
            if rc.returncode == 0 and (rc.stdout or "").strip().isdigit():
                obs["restart_count"] = int(rc.stdout.strip())
        else:
            errors.append("docker inspect rc=%s" % proc.returncode)
    except Exception as exc:
        errors.append("docker inspect: %s" % exc)

    # 2) bridge/state retenido en Mosquitto local
    env = read_env_file(config["env_file"])
    try:
        cmd = [
            "docker", "exec", config["mosquitto_container"],
            "mosquitto_sub", "-h", "127.0.0.1",
            "-t", f"{config['topic_prefix']}/bridge/state",
            "-C", "1", "-W", "3",
        ]
        user = env.get("MQTT_USERNAME")
        password = env.get("MQTT_PASSWORD")
        if user:
            cmd += ["-u", user]
        if password:
            cmd += ["-P", password]
        proc = subprocess.run(
            cmd, capture_output=True, text=True, timeout=10, check=False,
        )
        raw = (proc.stdout or "").strip()
        if proc.returncode == 0 and raw:
            last = raw.splitlines()[-1].strip()
            try:
                parsed = json.loads(last)
                value = parsed.get("state") if isinstance(parsed, dict) else None
            except Exception:
                value = last.strip('"')
            if value in ("online", "offline"):
                obs["bridge_state"] = value
            else:
                obs["bridge_state"] = "unknown"
        else:
            obs["bridge_state"] = "unknown"
            errors.append("mosquitto_sub rc=%s" % proc.returncode)
    except Exception as exc:
        obs["bridge_state"] = "unknown"
        errors.append("mosquitto_sub: %s" % exc)

    # 3) TCP al adaptador Zigbee del Dongle-M
    host = env.get("ZIGBEE_ADAPTER_HOST") or config.get("dongle_host")
    port = env.get("ZIGBEE_ADAPTER_PORT") or "6638"
    try:
        if host:
            sock = socket.create_connection((host, int(port)), timeout=3)
            sock.close()
            obs["adapter_tcp_ok"] = True
        else:
            obs["adapter_tcp_ok"] = None
    except Exception:
        obs["adapter_tcp_ok"] = False

    if errors:
        obs["error"] = "; ".join(errors)
    return obs


# ---------------------------------------------------------------------------
# Persistencia atómica y ejecución de acciones
# ---------------------------------------------------------------------------

def write_state_atomic(path, state):
    parent = os.path.dirname(path) or "."
    os.makedirs(parent, mode=0o755, exist_ok=True)
    fd, tmp = tempfile.mkstemp(prefix=".state-", suffix=".tmp", dir=parent)
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as fh:
            json.dump(state, fh, ensure_ascii=False, indent=2, sort_keys=True)
            fh.write("\n")
            fh.flush()
            os.fsync(fh.fileno())
        os.chmod(tmp, 0o644)
        os.replace(tmp, path)
    except Exception:
        try:
            os.unlink(tmp)
        except OSError:
            pass
        raise


def read_state(path):
    try:
        with open(path, "r", encoding="utf-8") as fh:
            data = json.load(fh)
        if isinstance(data, dict):
            return data
    except FileNotFoundError:
        pass
    except Exception:
        pass
    return new_state()


def log(message):
    print(f"{iso(time.time())} {message}", flush=True)


class Watchdog:
    def __init__(self, config, args):
        self.config = config
        self.args = args
        self.state = read_state(args.state_file)
        self.stop_event = threading.Event()
        self.dongle_ctrl = os.path.join(
            os.path.dirname(os.path.abspath(__file__)), "dongle_ctrl.py"
        )

    def _run(self, cmd, timeout):
        try:
            proc = subprocess.run(
                cmd, capture_output=True, text=True, timeout=timeout, check=False
            )
            if proc.returncode != 0:
                detail = (proc.stderr or proc.stdout or "").strip().splitlines()
                tail = detail[-1][:200] if detail else ""
                return False, f"rc={proc.returncode} {tail}".strip()
            return True, "ok"
        except subprocess.TimeoutExpired:
            return False, "timeout"
        except Exception as exc:
            return False, str(exc)[:200]

    def execute(self, action):
        """Ejecuta la acción decidida y devuelve (ok, detalle)."""
        atype = action.get("type")
        if atype == "restart_container":
            ok, detail = self._run(
                ["docker", "restart", self.config["z2m_container"]], timeout=60
            )
            return ok, detail
        if atype == "stop_start_container":
            ok, detail = self._run(
                ["docker", "stop", self.config["z2m_container"]], timeout=60
            )
            if not ok:
                return False, "stop: " + detail
            pause = action.get("pause_seconds", self.config["loop_pause_seconds"])
            self.stop_event.wait(pause)
            # Aunque llegue SIGTERM durante la pausa, se vuelve a arrancar
            ok2, detail2 = self._run(
                ["docker", "start", self.config["z2m_container"]], timeout=60
            )
            if not ok2:
                return False, "start: " + detail2
            return True, f"stop+{int(pause)}s+start"
        if atype in ("reboot_mg24", "reboot_all"):
            target = "mg24" if atype == "reboot_mg24" else "all"
            cmd = [
                sys.executable, self.dongle_ctrl,
                "--host", self.args.dongle_host,
                "--password-file", self.args.password_file,
                "--no-create-password",
                "reboot", target,
            ]
            ok, detail = self._run(cmd, timeout=30)
            return ok, detail
        if atype == "needs_physical":
            return True, "flagged"
        return False, "unknown action"

    def tick(self, now):
        obs = observe(self.config)
        result = decide(self.state, obs, now, self.config)
        new_state = result["new_state"]
        action = result["action"]

        if result["reason"] in ("healthy", "grace", "cooldown", "long_cooldown"):
            # Sin acción: solo se registra cuando cambia algo relevante
            prev_bridge = self.state.get("bridge_state")
            prev_state = self.state.get("state")
            if result["reason"] == "recovered":
                log(f"recuperado: bridge={obs['bridge_state']} container_running={obs['container_running']}")
            elif prev_state != result["state"] or prev_bridge != obs["bridge_state"]:
                log(f"estado={result['state']} bridge={obs['bridge_state']} "
                    f"running={obs['container_running']} motivo={result['reason']}")
        elif action:
            log(f"acción={action['type']} motivo={result['reason']} "
                f"bridge={obs['bridge_state']} running={obs['container_running']} "
                f"tcp_ok={obs['adapter_tcp_ok']}")

        self.state = new_state
        if not self.args.dry_run:
            write_state_atomic(self.args.state_file, self.state)

        if action:
            ok, detail = self.execute(action)
            if not self.args.dry_run:
                attempts = self.state.get("attempts") or []
                if attempts:
                    attempts[-1]["result"] = "ok" if ok else f"error: {detail}"
                if not ok:
                    self.state["last_error"] = f"{action['type']}: {detail}"
                    log(f"resultado={action['type']} error={detail}")
                else:
                    log(f"resultado={action['type']} ok={detail}")
            else:
                log(f"dry-run: no se ejecuta {action['type']}")
            if not self.args.dry_run:
                write_state_atomic(self.args.state_file, self.state)

    def run(self):
        def _stop(signum, _frame):
            self.stop_event.set()
            log(f"señal {signum}: saliendo")

        signal.signal(signal.SIGTERM, _stop)
        signal.signal(signal.SIGINT, _stop)
        log(f"watchdog iniciado: intervalo={self.args.interval}s "
            f"contenedor={self.config['z2m_container']} estado={self.args.state_file}")
        while not self.stop_event.is_set():
            started = time.monotonic()
            try:
                self.tick(time.time())
            except Exception as exc:
                log(f"error en tick: {exc}")
            remaining = self.args.interval - (time.monotonic() - started)
            if remaining > 0:
                self.stop_event.wait(remaining)
        log("watchdog detenido")


def build_parser():
    parser = argparse.ArgumentParser(description="Watchdog Zigbee del hotel")
    parser.add_argument("--state-file", default=DEFAULT_STATE_FILE)
    parser.add_argument("--env-file", default=DEFAULT_ENV_FILE)
    parser.add_argument("--interval", type=int, default=15)
    parser.add_argument("--grace", type=int, default=60)
    parser.add_argument("--loop-pause", type=int, default=60)
    parser.add_argument("--long-cooldown", type=int, default=3600)
    parser.add_argument("--min-action-interval", type=int, default=30)
    parser.add_argument("--z2m-container", default=DEFAULT_Z2M_CONTAINER)
    parser.add_argument("--mosquitto-container", default=DEFAULT_MOSQUITTO_CONTAINER)
    parser.add_argument("--topic-prefix", default=DEFAULT_TOPIC_PREFIX)
    parser.add_argument("--dongle-host", default=DEFAULT_DONGLE_HOST)
    parser.add_argument("--password-file", default=DEFAULT_PASSWORD_FILE)
    parser.add_argument("--once", action="store_true", help="Un solo tick y salir")
    parser.add_argument("--dry-run", action="store_true", help="No ejecuta acciones")
    return parser


def main(argv=None):
    parser = build_parser()
    args = parser.parse_args(argv)
    config = merge_config({
        "grace_seconds": args.grace,
        "loop_pause_seconds": args.loop_pause,
        "long_cooldown_seconds": args.long_cooldown,
        "min_action_interval_seconds": args.min_action_interval,
        "z2m_container": args.z2m_container,
        "mosquitto_container": args.mosquitto_container,
        "topic_prefix": args.topic_prefix,
        "env_file": args.env_file,
        "dongle_host": args.dongle_host,
    })
    wd = Watchdog(config, args)
    if args.once:
        try:
            wd.tick(time.time())
        except Exception as exc:
            log(f"error en tick: {exc}")
            return 1
        return 0
    wd.run()
    return 0


if __name__ == "__main__":
    sys.exit(main())
