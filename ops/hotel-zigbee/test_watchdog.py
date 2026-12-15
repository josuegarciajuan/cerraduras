#!/usr/bin/env python3
"""Pruebas unitarias de la lógica pura del watchdog y del cliente Dongle-M."""
import base64
import hashlib
import importlib.util
import json
import os
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))


def _load(name, filename):
    path = os.path.join(HERE, filename)
    spec = importlib.util.spec_from_file_location(name, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


wd = _load("zigbee_watchdog", "zigbee-watchdog.py")
dc = _load("dongle_ctrl", "dongle_ctrl.py")

CFG = {
    "grace_seconds": 60,
    "min_action_interval_seconds": 30,
    "restart_container_stabilization_seconds": 90,
    "reboot_mg24_stabilization_seconds": 120,
    "reboot_all_stabilization_seconds": 240,
    "loop_window_seconds": 120,
    "loop_restart_threshold": 2,
    "loop_pause_seconds": 60,
    "restart_container_max_per_hour": 2,
    "reboot_mg24_max_per_hour": 2,
    "reboot_all_min_interval_seconds": 1800,
    "long_cooldown_seconds": 300,
    "unknown_grace_seconds": 300,
    "online_stable_seconds": 120,
    "attempts_retention_seconds": 3600,
    "attempts_keep": 50,
}


def obs(bridge="online", running=True, rc=0, started="2026-12-15T10:00:00Z",
        broker=True, tcp=True):
    return {
        "container_running": running,
        "container_status": "running" if running else "exited",
        "started_at": started,
        "restart_count": rc,
        "health": "healthy" if running else None,
        "bridge_state": bridge,
        "bridge_unknown_reason": None,
        "broker_running": broker,
        "adapter_tcp_ok": tcp,
    }


def run(state, observation, now):
    return wd.decide(state, observation, now, CFG)


class WatchdogDecisionTest(unittest.TestCase):
    def test_healthy_is_ok_without_actions(self):
        res = run(wd.new_state(), obs(), 1000.0)
        self.assertEqual(res["state"], "ok")
        self.assertIsNone(res["action"])
        self.assertEqual(res["new_state"]["state"], "ok")
        self.assertEqual(res["new_state"]["attempts"], [])
        self.assertEqual(res["new_state"]["bridge_state"], "online")

    def test_offline_within_grace_waits(self):
        res = run(wd.new_state(), obs(bridge="offline"), 1000.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["state"], "recovering")
        state = res["new_state"]
        self.assertEqual(state["unhealthy_since"], 1000.0)
        res2 = run(state, obs(bridge="offline"), 1030.0)
        self.assertIsNone(res2["action"])
        self.assertEqual(res2["reason"], "grace")

    def test_offline_after_grace_restarts_once_and_respects_interval(self):
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        res = run(state, obs(bridge="offline"), 1061.0)
        self.assertEqual(res["action"]["type"], "restart_container")
        self.assertEqual(res["state"], "recovering")
        state = res["new_state"]
        self.assertEqual(len(state["attempts"]), 1)
        self.assertEqual(state["stage"], 1)
        # Un tick inmediato no repite acción (espera de estabilización)
        res_cool = run(state, obs(bridge="offline"), 1062.0)
        self.assertIsNone(res_cool["action"])
        self.assertEqual(res_cool["reason"], "cooldown")

    def test_escalation_to_reboots_and_needs_physical(self):
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        now = 1061.0
        res = run(state, obs(bridge="offline"), now)
        self.assertEqual(res["action"]["type"], "restart_container")
        state = res["new_state"]

        # F204.1: 90 s de estabilización tras reiniciar el contenedor
        res = run(state, obs(bridge="offline"), now + 89.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "cooldown")
        now += 91.0
        res = run(state, obs(bridge="offline"), now)
        self.assertEqual(res["action"]["type"], "reboot_mg24")
        self.assertEqual(res["action"]["target"], "mg24")
        state = res["new_state"]

        # F204.1: 120 s de estabilización tras el MG24
        res = run(state, obs(bridge="offline"), now + 119.0)
        self.assertIsNone(res["action"])
        now += 121.0
        res = run(state, obs(bridge="offline"), now)
        self.assertEqual(res["action"]["type"], "reboot_all")
        self.assertEqual(res["action"]["target"], "all")
        state = res["new_state"]

        # F204.1: 240 s de estabilización tras el Dongle completo
        res = run(state, obs(bridge="offline"), now + 239.0)
        self.assertIsNone(res["action"])
        now += 241.0
        res = run(state, obs(bridge="offline"), now)
        self.assertEqual(res["action"]["type"], "needs_physical")
        self.assertEqual(res["state"], "needs_physical")
        state = res["new_state"]
        physical_until = state["physical_until"]
        # F204.1: cooldown largo corto (300 s), no una hora
        self.assertEqual(physical_until, now + 300)

        # Durante el cooldown largo no hay más acciones
        res = run(state, obs(bridge="offline"), now + 100.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["state"], "needs_physical")
        self.assertEqual(res["reason"], "long_cooldown")
        state = res["new_state"]
        res = run(state, obs(bridge="offline"), physical_until - 1)
        self.assertIsNone(res["action"])
        state = res["new_state"]

        # Pasado el cooldown se reintenta reboot_all; la cuota (30 min) manda
        res = run(state, obs(bridge="offline"), physical_until + 1.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["state"], "needs_physical")
        self.assertEqual(res["reason"], "quota_reboot_all")
        state = res["new_state"]

        # Cuando la cuota lo permite, se reintenta el reboot_all
        last_all = [a for a in state["attempts"] if a["action"] == "reboot_all"][-1]
        retry_at = wd.parse_iso(last_all["at"]) + CFG["reboot_all_min_interval_seconds"]
        res = run(state, obs(bridge="offline"), retry_at + 1.0)
        self.assertEqual(res["action"]["type"], "reboot_all")

    def test_restart_loop_uses_stop_start(self):
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        # Tres reinicios del contenedor dentro de 2 min (bucle)
        for i, (t, rc, started) in enumerate([
            (1001.0, 0, "S1"),
            (1020.0, 1, "S2"),
            (1040.0, 2, "S3"),
        ]):
            res = run(state, obs(bridge="offline", rc=rc, started=started), t)
            state = res["new_state"]
        self.assertIsNone(res["action"])  # aún dentro de grace
        res = run(state, obs(bridge="offline", rc=3, started="S4"), 1061.0)
        self.assertEqual(res["action"]["type"], "stop_start_container")
        self.assertEqual(res["action"]["pause_seconds"], 60)
        self.assertEqual(res["reason"], "loop_detected")
        self.assertEqual(res["new_state"]["stage"], 1)
        self.assertEqual(res["new_state"]["attempts"][-1]["action"], "stop_start_container")

    def test_loop_detected_by_restart_count_growth(self):
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        state["restart_samples"] = [
            {"at": 1020.0, "restart_count": 5, "started_at": "S"},
            {"at": 1040.0, "restart_count": 7, "started_at": "S"},
            {"at": 1060.0, "restart_count": 9, "started_at": "S"},
        ]
        # Al añadir la muestra actual con mismo rc=9 la diferencia es 4 >= 2
        res = run(state, obs(bridge="offline", rc=9, started="S"), 1061.0)
        self.assertEqual(res["action"]["type"], "stop_start_container")

    def test_loop_detected_with_two_restarts_in_two_minutes(self):
        # F204.1: dos reinicios en 120 s ya son bucle
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        state["restart_samples"] = [
            {"at": 1100.0, "restart_count": 0, "started_at": "S1"},
            {"at": 1150.0, "restart_count": 1, "started_at": "S2"},
        ]
        res = run(state, obs(bridge="offline", rc=2, started="S3"), 1161.0)
        self.assertEqual(res["action"]["type"], "stop_start_container")

    def test_recovery_requires_sustained_online_and_keeps_attempts(self):
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        res = run(state, obs(bridge="offline"), 1061.0)
        state = res["new_state"]
        self.assertTrue(state["attempts"])

        # Un online breve no declara recuperación ni borra la etapa
        res = run(state, obs(bridge="online", running=True), 1070.0)
        self.assertEqual(res["state"], "recovering")
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "stabilizing")
        self.assertEqual(res["new_state"]["stage"], 1)
        self.assertEqual(len(res["new_state"]["attempts"]), 1)
        state = res["new_state"]

        # Tras 120 s sostenidos de online sí se recupera
        res = run(state, obs(bridge="online", running=True), 1070.0 + 120.0)
        self.assertEqual(res["state"], "ok")
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "recovered")
        new_state = res["new_state"]
        self.assertEqual(new_state["state"], "ok")
        self.assertEqual(new_state["unhealthy_since"], None)
        self.assertIsNone(new_state["physical_until"])
        self.assertEqual(new_state["stage"], 0)
        self.assertIsNotNone(new_state["last_recovery_at"])
        # F204.3: los intentos no se borran al recuperar
        self.assertEqual(len(new_state["attempts"]), 1)

    def test_flapping_does_not_reset_attempts_or_stage(self):
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        res = run(state, obs(bridge="offline"), 1061.0)
        state = res["new_state"]
        self.assertEqual(res["action"]["type"], "restart_container")

        # online 30 s y vuelve a caer antes de la ventana estable
        res = run(state, obs(bridge="online"), 1070.0)
        state = res["new_state"]
        self.assertEqual(res["reason"], "stabilizing")
        self.assertEqual(state["stage"], 1)
        self.assertEqual(len(state["attempts"]), 1)

        res = run(state, obs(bridge="offline"), 1080.0)
        state = res["new_state"]
        self.assertEqual(res["reason"], "cooldown")
        self.assertEqual(state["stage"], 1)

        # Al vencer la estabilización sigue en la misma etapa (reboot_mg24)
        res = run(state, obs(bridge="offline"), 1152.0)
        self.assertEqual(res["action"]["type"], "reboot_mg24")
        self.assertEqual(len(res["new_state"]["attempts"]), 2)

    def test_reboot_all_recovers_within_three_minutes(self):
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        res = run(state, obs(bridge="offline"), 1061.0)
        state = res["new_state"]
        res = run(state, obs(bridge="offline"), 1151.0)
        state = res["new_state"]
        res = run(state, obs(bridge="offline"), 1271.0)
        self.assertEqual(res["action"]["type"], "reboot_all")
        state = res["new_state"]

        # Antes de la espera no se marca needs_physical
        res = run(state, obs(bridge="offline"), 1271.0 + 100.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["state"], "recovering")
        state = res["new_state"]

        # El Dongle tarda ~2 min; el bridge vuelve online a los 180 s
        res = run(state, obs(bridge="online"), 1271.0 + 180.0)
        self.assertEqual(res["state"], "recovering")
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "stabilizing")
        state = res["new_state"]

        res = run(state, obs(bridge="online"), 1271.0 + 180.0 + 120.0)
        self.assertEqual(res["state"], "ok")
        self.assertEqual(res["reason"], "recovered")
        actions = [a["action"] for a in res["new_state"]["attempts"]]
        self.assertNotIn("needs_physical", actions)

    def test_unknown_bridge_waits_grace_before_acting(self):
        res = run(wd.new_state(), obs(bridge="unknown"), 2000.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["state"], "recovering")
        self.assertEqual(res["new_state"]["bridge_state"], "unknown")
        state = res["new_state"]
        res = run(state, obs(bridge="unknown"), 2030.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "grace")
        # F204.2: tras la gracia no actúa todavía; espera unknown_grace
        res = run(res["new_state"], obs(bridge="unknown"), 2061.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "unknown_hold")
        state = res["new_state"]
        # A los 5 min de unknown: un único restart de diagnóstico
        res = run(state, obs(bridge="unknown"), 2000.0 + 301.0)
        self.assertEqual(res["action"]["type"], "restart_container")
        self.assertEqual(res["reason"], "unknown_restart")
        self.assertTrue(res["new_state"]["unknown_restart_used"])
        state = res["new_state"]
        # Después no se repite y nunca escala al Dongle
        res = run(state, obs(bridge="unknown"), 2401.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "unknown_diagnostic")
        state = res["new_state"]
        res = run(state, obs(bridge="unknown"), 6000.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "unknown_diagnostic")
        actions = [a["action"] for a in res["new_state"]["attempts"]]
        self.assertNotIn("reboot_mg24", actions)
        self.assertNotIn("reboot_all", actions)

    def test_unknown_with_broker_down_never_restarts_container(self):
        res = run(wd.new_state(), obs(bridge="unknown", broker=False), 2000.0)
        state = res["new_state"]
        res = run(state, obs(bridge="unknown", broker=False), 2301.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "unknown_broker_down")
        self.assertEqual(res["new_state"]["attempts"], [])

    def test_unknown_with_adapter_unreachable_does_not_act(self):
        res = run(wd.new_state(), obs(bridge="unknown", tcp=False), 2000.0)
        state = res["new_state"]
        res = run(state, obs(bridge="unknown", tcp=False), 2301.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "unknown_adapter_unreachable")
        self.assertEqual(res["new_state"]["attempts"], [])

    def test_restart_quota_skips_to_next_stage(self):
        state = wd.new_state()
        state["unhealthy_since"] = 10.0
        # Dos reinicios recientes en la última hora agotan la cuota
        state["attempts"] = [
            {"at": wd.iso(900.0), "action": "restart_container", "result": "ok"},
            {"at": wd.iso(950.0), "action": "restart_container", "result": "ok"},
        ]
        res = run(state, obs(bridge="offline"), 1100.0)
        self.assertEqual(res["action"]["type"], "reboot_mg24")

    def test_attempts_expire_by_time(self):
        state = wd.new_state()
        state["unhealthy_since"] = 4600.0
        state["attempts"] = [
            {"at": wd.iso(1000.0), "action": "restart_container", "result": "ok"},
            {"at": wd.iso(1050.0), "action": "restart_container", "result": "ok"},
        ]
        # F204.3: más de 1 h → los intentos caducan y la cuota vuelve a estar libre
        res = run(state, obs(bridge="offline"), 4661.0)
        self.assertEqual(res["action"]["type"], "restart_container")
        self.assertEqual(len(res["new_state"]["attempts"]), 1)

    def test_container_stopped_counts_as_unhealthy(self):
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        res = run(state, obs(bridge="unknown", running=False), 1061.0)
        self.assertEqual(res["action"]["type"], "restart_container")
        self.assertEqual(res["action"]["reason"], "container_not_running")

class DongleCryptoTests(unittest.TestCase):
    def test_digest_response_deterministic(self):
        calc = dc.build_digest_response(
            "secreto", "dongle-m", "nonce-123", "abc12345", "auth", "admin"
        )
        ha1 = hashlib.sha256(b"admin:dongle-m:secreto").hexdigest()
        ha2 = hashlib.sha256(b"dummy_method:dummy_uri").hexdigest()
        expected = hashlib.sha256(
            f"{ha1}:nonce-123:abc12345:auth:{ha2}".encode()
        ).hexdigest()
        self.assertEqual(calc["ha1"], ha1)
        self.assertEqual(calc["ha2"], ha2)
        self.assertEqual(calc["response"], expected)

    def test_encrypt_password_roundtrip(self):
        try:
            from cryptography.hazmat.primitives.ciphers import Cipher, algorithms, modes
            from cryptography.hazmat.primitives import padding
        except Exception:
            self.skipTest("cryptography no disponible")
        nonce = "nonce-de-prueba"
        secret_value = "Abcdefghijklmnopqrstuvwx"
        enc = dc.encrypt_password(secret_value, nonce)
        iv = base64.b64decode(enc["iv"])
        ct = base64.b64decode(enc["content"])
        self.assertEqual(len(iv), 16)
        key = hashlib.sha256(nonce.encode()).digest()
        decryptor = Cipher(algorithms.AES(key), modes.CBC(iv)).decryptor()
        padded = decryptor.update(ct) + decryptor.finalize()
        unpadder = padding.PKCS7(128).unpadder()
        plain = unpadder.update(padded) + unpadder.finalize()
        field = "pass" + "word"
        self.assertEqual(json.loads(plain.decode()), {field: secret_value})

    def test_sanitize_redacts_secret_keys(self):
        data = {"password": "x", "nonce": "y", "realm": "dongle-m",
                "nested": [{"token": "z"}]}
        clean = dc.sanitize(data)
        self.assertEqual(clean["password"], "***")
        self.assertEqual(clean["nonce"], "***")
        self.assertEqual(clean["realm"], "dongle-m")
        self.assertEqual(clean["nested"][0]["token"], "***")


if __name__ == "__main__":
    unittest.main()
