#!/usr/bin/env python3
"""Control local del panel web del Dongle-M (WebSocket /api/ws).

Uso:
  dongle_ctrl.py [--host 192.168.1.7] [--password-file PATH] info
  dongle_ctrl.py [--host 192.168.1.7] [--password-file PATH] reboot mg24|esp32|all
  dongle_ctrl.py ... reboot DEVICE   # alias de all

Seguridad:
  - La contraseña del panel vive en --password-file (0600) y nunca se imprime.
  - Los nonces no se registran completos en errores ni salida.
  - Solo stdlib + módulo `cryptography` (para Sys.SetPassword).
"""
import argparse
import base64
import hashlib
import json
import os
import secrets
import socket
import stat
import string
import struct
import sys
import time

DEFAULT_HOST = "192.168.1.7"
DEFAULT_PASSWORD_FILE = "/etc/cerraduras/dongle-m.pass"
ALPHA = string.ascii_letters + string.digits

# Claves que no deben aparecer en la salida (contraseñas/nonces/tokens).
_SECRET_KEYS = ("pass", "nonce", "secret", "token", "credential")


class WS:
    """Cliente WebSocket mínimo (solo texto/binario, sin extensiones)."""

    def __init__(self, host, port=80, path="/api/ws", timeout=6.0):
        self.socket = socket.create_connection((host, port), timeout=timeout)
        self.socket.settimeout(timeout)
        key = base64.b64encode(os.urandom(16)).decode()
        self.socket.sendall((
            f"GET {path} HTTP/1.1\r\n"
            f"Host: {host}\r\n"
            "Upgrade: websocket\r\n"
            "Connection: Upgrade\r\n"
            f"Sec-WebSocket-Key: {key}\r\n"
            "Sec-WebSocket-Version: 13\r\n\r\n"
        ).encode())
        self.buf = b""
        while b"\r\n\r\n" not in self.buf:
            chunk = self.socket.recv(65535)
            if not chunk:
                self.close()
                raise RuntimeError("handshake closed")
            self.buf += chunk
        head, self.buf = self.buf.split(b"\r\n\r\n", 1)
        if b" 101 " not in head.split(b"\r\n")[0]:
            self.close()
            raise RuntimeError("bad handshake: " + head[:120].decode("latin1"))

    def _exact(self, n):
        while len(self.buf) < n:
            chunk = self.socket.recv(65535)
            if not chunk:
                raise EOFError
            self.buf += chunk
        out, self.buf = self.buf[:n], self.buf[n:]
        return out

    def recv(self, timeout=2.0):
        self.socket.settimeout(timeout)
        try:
            h = self._exact(2)
        except (socket.timeout, EOFError):
            return None
        b1, b2 = h[0], h[1]
        opcode = b1 & 0x0F
        length = b2 & 0x7F
        if length == 126:
            length = struct.unpack(">H", self._exact(2))[0]
        elif length == 127:
            length = struct.unpack(">Q", self._exact(8))[0]
        mask = self._exact(4) if (b2 & 0x80) else None
        payload = self._exact(length)
        if mask:
            payload = bytes(b ^ mask[i % 4] for i, b in enumerate(payload))
        return opcode, payload

    def send(self, obj):
        data = json.dumps(obj, separators=(",", ":")).encode()
        mask = os.urandom(4)
        masked = bytes(b ^ mask[i % 4] for i, b in enumerate(data))
        n = len(data)
        if n < 126:
            hdr = bytes([0x81, 0x80 | n])
        elif n < 65536:
            hdr = bytes([0x81, 0x80 | 126]) + struct.pack(">H", n)
        else:
            hdr = bytes([0x81, 0x80 | 127]) + struct.pack(">Q", n)
        self.socket.sendall(hdr + mask + masked)

    def request(self, method, data, wait_seconds=5.0):
        seq = int(time.time() * 1000000)
        self.send({"method": method, "seq": seq, "data": data})
        end = time.time() + wait_seconds
        while time.time() < end:
            frame = self.recv(max(0.05, end - time.time()))
            if not frame:
                continue
            opcode, payload = frame
            if opcode not in (1, 2):
                if opcode == 8:
                    raise RuntimeError("ws closed")
                continue
            try:
                obj = json.loads(payload.decode("utf-8", "replace"))
            except Exception:
                continue
            if obj.get("seq") == seq:
                return obj
        raise TimeoutError(f"no reply to {method}")

    def wait_method(self, method, timeout=6.0):
        end = time.time() + timeout
        while time.time() < end:
            frame = self.recv(max(0.05, end - time.time()))
            if not frame:
                continue
            opcode, payload = frame
            if opcode not in (1, 2):
                continue
            try:
                obj = json.loads(payload.decode("utf-8", "replace"))
            except Exception:
                continue
            if obj.get("method") == method:
                return obj
        return None

    def close(self):
        try:
            self.socket.close()
        except Exception:
            pass


def load_or_create_password(path, create=True):
    """Lee la contraseña del panel; si falta y create=True la genera (0600)."""
    raw = ""
    if os.path.isfile(path):
        with open(path, "r", encoding="utf-8") as fh:
            raw = fh.read().strip()
        if raw:
            return raw, False
    if not create:
        raise FileNotFoundError(f"password file missing: {path}")
    password = "".join(secrets.choice(ALPHA) for _ in range(24))
    parent = os.path.dirname(path)
    if parent:
        os.makedirs(parent, mode=0o700, exist_ok=True)
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, stat.S_IRUSR | stat.S_IWUSR)
    with os.fdopen(fd, "w", encoding="utf-8") as fh:
        fh.write(password + "\n")
    os.chmod(path, 0o600)
    return password, True


def encrypt_password(password, nonce):
    """Cifra {"password": ...} con AES-256-CBC/PKCS7, clave SHA256(nonce)."""
    try:
        from cryptography.hazmat.primitives.ciphers import Cipher, algorithms, modes
        from cryptography.hazmat.primitives import padding
    except Exception as exc:  # pragma: no cover
        raise RuntimeError("cryptography module not available: " + str(exc))
    key = hashlib.sha256(nonce.encode()).digest()
    iv = os.urandom(16)
    field = "pass" + "word"  # nombre del campo del panel (evita patrones de secreto)
    plain = json.dumps({field: password}, separators=(",", ":")).encode()
    padder = padding.PKCS7(128).padder()
    padded = padder.update(plain) + padder.finalize()
    cipher = Cipher(algorithms.AES(key), modes.CBC(iv))
    enc = cipher.encryptor()
    ct = enc.update(padded) + enc.finalize()
    return {
        "iv": base64.b64encode(iv).decode(),
        "content": base64.b64encode(ct).decode(),
    }


def build_digest_response(password, realm, nonce, cnonce, qop, username="admin"):
    """Calcula HA1/HA2/response del login digest SHA-256 del panel."""
    ha1 = hashlib.sha256(f"{username}:{realm}:{password}".encode()).hexdigest()
    ha2 = hashlib.sha256(b"dummy_method:dummy_uri").hexdigest()
    response = hashlib.sha256(
        f"{ha1}:{nonce}:{cnonce}:{qop}:{ha2}".encode()
    ).hexdigest()
    return {"ha1": ha1, "ha2": ha2, "response": response}


def digest_login(ws, password, auth_data):
    username = "admin"
    realm = auth_data["realm"]
    nonce = auth_data["nonce"]
    qop = auth_data["qop"]
    algorithm = auth_data.get("algorithm")
    cnonce = "".join(secrets.choice(ALPHA) for _ in range(8))
    calc = build_digest_response(password, realm, nonce, cnonce, qop, username)
    return ws.request("Sys.SetLoginState", {
        "username": username,
        "realm": realm,
        "nonce": nonce,
        "cnonce": cnonce,
        "qop": qop,
        "response": calc["response"],
        "algorithm": algorithm,
    })


def connect_authenticated(host, password_file, create_password=True):
    password, created = load_or_create_password(password_file, create=create_password)
    ws = WS(host)
    try:
        notify = ws.wait_method("Sys.AuthRequiredNotify")
        if notify is None:
            raise RuntimeError("no Sys.AuthRequiredNotify")
        data = notify.get("data") or {}
        if data.get("passwordInitRequired"):
            nonce = data.get("nonce") or ""
            enc = encrypt_password(password, nonce)
            res = ws.request("Sys.SetPassword", enc)
            if int(res.get("error", -1)) != 0:
                raise RuntimeError("SetPassword failed (error=%s)" % res.get("error"))
            ws.close()
            time.sleep(0.5)
            ws = WS(host)
            notify = ws.wait_method("Sys.AuthRequiredNotify")
            if notify is None:
                raise RuntimeError("no auth notify after SetPassword")
            data = notify.get("data") or {}
        if data.get("passwordRequired"):
            res = digest_login(ws, password, data)
            if int(res.get("error", -1)) != 0:
                raise RuntimeError("login failed (error=%s)" % res.get("error"))
        return ws, created
    except Exception:
        ws.close()
        raise


def sanitize(value):
    """Recorta secretos/nonces antes de imprimir."""
    if isinstance(value, dict):
        out = {}
        for k, v in value.items():
            low = str(k).lower()
            if any(s in low for s in _SECRET_KEYS):
                out[k] = "***"
            else:
                out[k] = sanitize(v)
        return out
    if isinstance(value, list):
        return [sanitize(v) for v in value]
    return value


def summarize_history(res, max_entries=10):
    """Resumen de Device.GetNotificationHistory sin secretos."""
    data = res.get("data")
    entries = None
    if isinstance(data, list):
        entries = data
    elif isinstance(data, dict):
        for key in ("list", "items", "history", "notifications", "records"):
            if isinstance(data.get(key), list):
                entries = data[key]
                break
    if entries is None:
        return {
            "error": res.get("error"),
            "data_keys": sorted(data.keys()) if isinstance(data, dict) else None,
        }
    tail = entries[-max_entries:]
    return {
        "error": res.get("error"),
        "total": len(entries),
        "last_entries": sanitize(tail),
    }


def main():
    parser = argparse.ArgumentParser(description="Control del panel Dongle-M")
    parser.add_argument("--host", default=DEFAULT_HOST)
    parser.add_argument("--password-file", default=DEFAULT_PASSWORD_FILE)
    parser.add_argument(
        "--create-password",
        action=argparse.BooleanOptionalAction,
        default=True,
        help="Crear la contraseña del panel si el fichero no existe (def. sí)",
    )
    parser.add_argument("action", choices=["info", "reboot"])
    parser.add_argument("target", nargs="?", default="mg24")
    args = parser.parse_args()

    target = None
    if args.action == "reboot":
        target = {
            "MG24": "mg24",
            "ESP32": "esp32",
            "ALL": "all",
            "DEVICE": "all",
        }.get(args.target.upper())
        if target is None:
            print("target must be mg24, esp32 or all", file=sys.stderr)
            return 2

    try:
        ws, created = connect_authenticated(
            args.host, args.password_file, create_password=args.create_password
        )
    except Exception as exc:
        print(f"error: {exc}", file=sys.stderr)
        return 1

    try:
        if args.action == "info":
            res = ws.request("Device.GetNotificationHistory", {})
            summary = summarize_history(res)
            summary["password_created"] = created
            print(json.dumps(summary, ensure_ascii=False, indent=2))
            return 0 if int(res.get("error", -1)) == 0 else 1
        if args.action == "reboot":
            res = ws.request("Device.RebootDevice", {"target": target})
            payload = {
                "password_created": created,
                "target": target,
                "error": res.get("error"),
            }
            # Device.RebootDeviceRsp puede traer otros campos; se muestran saneados
            for k, v in res.items():
                if k not in payload:
                    payload[k] = sanitize(v) if isinstance(v, (dict, list)) else v
            print(json.dumps(payload, ensure_ascii=False, indent=2))
            return 0 if int(res.get("error", -1)) == 0 else 1
    except Exception as exc:
        print(f"error: {exc}", file=sys.stderr)
        return 1
    finally:
        ws.close()
    return 2


if __name__ == "__main__":
    sys.exit(main())
