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
    "loop_window_seconds": 600,
    "loop_restart_threshold": 3,
    "loop_pause_seconds": 60,
    "restart_container_max_per_hour": 2,
    "reboot_mg24_max_per_hour": 2,
    "reboot_all_min_interval_seconds": 1800,
    "long_cooldown_seconds": 3600,
    "attempts_keep": 50,
}


def obs(bridge="online", running=True, rc=0, started="2026-12-15T10:00:00Z"):
    return {
        "container_running": running,
        "container_status": "running" if running else "exited",
        "started_at": started,
        "restart_count": rc,
        "health": "healthy" if running else None,
        "bridge_state": bridge,
        "adapter_tcp_ok": True,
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
        # Un tick inmediato no repite acción (cooldown entre acciones)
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

        now += 31.0
        res = run(state, obs(bridge="offline"), now)
        self.assertEqual(res["action"]["type"], "reboot_mg24")
        self.assertEqual(res["action"]["target"], "mg24")
        state = res["new_state"]

        now += 31.0
        res = run(state, obs(bridge="offline"), now)
        self.assertEqual(res["action"]["type"], "reboot_all")
        self.assertEqual(res["action"]["target"], "all")
        state = res["new_state"]

        now += 31.0
        res = run(state, obs(bridge="offline"), now)
        self.assertEqual(res["action"]["type"], "needs_physical")
        self.assertEqual(res["state"], "needs_physical")
        state = res["new_state"]
        physical_until = state["physical_until"]
        self.assertEqual(physical_until, now + 3600)

        # Durante el cooldown largo no hay más acciones
        res = run(state, obs(bridge="offline"), now + 600.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["state"], "needs_physical")
        self.assertEqual(res["reason"], "long_cooldown")
        state = res["new_state"]
        res = run(state, obs(bridge="offline"), physical_until - 1)
        self.assertIsNone(res["action"])
        # Pasado el cooldown largo se reintenta la escalera
        res = run(res["new_state"], obs(bridge="offline"), physical_until + 61.0)
        self.assertEqual(res["action"]["type"], "restart_container")

    def test_restart_loop_uses_stop_start(self):
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        # Tres reinicios del contenedor dentro de 10 min (bucle)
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
        state["restart_samples"] = [s for s in state["restart_samples"]]
        # Al añadir la muestra actual con mismo rc=9 la diferencia es 4 >= 3
        res = run(state, obs(bridge="offline", rc=9, started="S"), 1061.0)
        self.assertEqual(res["action"]["type"], "stop_start_container")

    def test_recovery_resets_state(self):
        state = wd.new_state()
        state["unhealthy_since"] = 1000.0
        res = run(state, obs(bridge="offline"), 1061.0)
        state = res["new_state"]
        self.assertTrue(state["attempts"])
        res = run(state, obs(bridge="online", running=True), 1070.0)
        self.assertEqual(res["state"], "ok")
        self.assertIsNone(res["action"])
        self.assertEqual(res["reason"], "recovered")
        new_state = res["new_state"]
        self.assertEqual(new_state["state"], "ok")
        self.assertEqual(new_state["attempts"], [])
        self.assertIsNone(new_state["unhealthy_since"])
        self.assertIsNone(new_state["physical_until"])
        self.assertEqual(new_state["stage"], 0)
        self.assertIsNotNone(new_state["last_recovery_at"])

    def test_unknown_bridge_waits_grace_before_acting(self):
        res = run(wd.new_state(), obs(bridge="unknown"), 2000.0)
        self.assertIsNone(res["action"])
        self.assertEqual(res["state"], "recovering")
        self.assertEqual(res["new_state"]["bridge_state"], "unknown")
        state = res["new_state"]
        res = run(state, obs(bridge="unknown"), 2030.0)
        self.assertIsNone(res["action"])
        res = run(res["new_state"], obs(bridge="unknown"), 2061.0)
        self.assertEqual(res["action"]["type"], "restart_container")

    def test_restart_quota_skips_to_next_stage(self):
        state = wd.new_state()
        state["unhealthy_since"] = 10.0
        # Dos reinicios recientes en la última hora agotan la cuota
        state["attempts"] = [
            {"at": wd.iso(900.0), "action": "restart_container", "result": "ok"},
            {"at": wd.iso(950.0), "action": "restart_container", "result": "ok"},
        ]
        res = run(state, obs(bridge="offline"), 1000.0)
        self.assertEqual(res["action"]["type"], "reboot_mg24")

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
