# Vía Valentia — operación del plano 3D (F149)

Plano 3D en vivo del hotel. Se sirve en dos contextos:

| Contexto | URL | Autenticación |
|---|---|---|
| Independiente | `https://cerraduras.duckdns.org/viavalentia` | Gate de patrón (patrón de yanoloves) → cookie `vv_session` → PHP emite `map_session` |
| Embebido en el panel | `/panel#ro` (iframe a `/panel/map-frame`) | Sesión CRM del panel. **No** aparece el patrón |

## Piezas

- **`ops/viavalentia-gate/`** (versionado, sin `.env`): instancia propia del
  gate de patrón. Escucha en `127.0.0.1:8096` y solo proxyfica `/viavalentia*`.
  Añade a la petición `X-VV-Gate-Token` (leído de
  `/etc/cerraduras/viavalentia-gate.secret`) y borra la que envíe el cliente.
- **PHP** (`ViaValentiaPageController`): exige ese token (`hash_equals`), sirve
  la página y emite `map_session` (HMAC, 12 h, `HttpOnly`, `Secure`,
  `SameSite=Strict`, claim `csrf`). `/panel/map-frame` usa `CrmSessionMiddleware`
  y sirve la misma página en modo `embed` con `frame-ancestors 'self'`.
- **Apache** (`/etc/apache2/sites-available/cerraduras.duckdns-le-ssl.conf`):
  `ProxyPass /viavalentia` y `/__gate/` → `127.0.0.1:8096`, antes del catch-all.
  El resto de rutas no cambia.
- **API**: `map_session` entra por `AuthApiKeyMiddleware` como cliente
  `MAP-VIEW` con `map:read`, `map:write`, `rooms:read`, `switches:write` y
  `locks:open` (nunca `locks:override`). Las escrituras exigen `X-CSRF`.

## Instalación / reinstalación

```bash
sudo bash /root/cerraduras/ops/viavalentia-gate/install.sh
```

- Crea `/root/viavalentia-gate` (código + `node_modules`), el `.env` (mismo
  `PATTERN_HASH` que `/root/panel-gate-elfico/.env` y un `GATE_SECRET` nuevo),
  el secreto compartido y la unidad `viavalentia-gate.service`.
- Es idempotente: no reescribe un `.env` existente.

## Secretos (nunca en git)

| Qué | Dónde | Cómo se genera |
|---|---|---|
| Patrón | `PATTERN_HASH` en `/root/viavalentia-gate/.env` | copiado de `panel-gate-elfico` |
| Firma de la cookie del gate | `GATE_SECRET` en el mismo `.env` | `head -c 32 /dev/urandom \| xxd -p -c 64` |
| Token gate ↔ PHP | `/etc/cerraduras/viavalentia-gate.secret` (0600) | idem |
| Firma de `map_session` | `MAP_SESSION_SECRET` en `api/.env` | idem |

Cambiar el patrón: editar `PATTERN_HASH` en `/root/panel-gate-elfico/.env` y
copiarlo al `.env` del gate de Vía Valentia (se relee en cada intento). Para
revocar sesiones del plano: borrar `api/run/map-sessions-revoked.json` no hace
falta; basta con cambiar `MAP_SESSION_SECRET` y reiniciar la API.

## Comprobaciones rápidas

```bash
systemctl is-active viavalentia-gate
ss -ltn | grep 8096                      # solo 127.0.0.1
curl -s -o /dev/null -w '%{http_code}\n' https://cerraduras.duckdns.org/viavalentia   # 200 (pantalla de patrón)
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8080/viavalentia            # 403
bash api/bin/f149-http-checks.php --phase=5
```

`node /root/viavalentia-gate/bin/test-issue.js` emite una `vv_session` válida
**solo para pruebas locales** (no se sirve por HTTP).

## Problemas frecuentes

- **`/viavalentia` devuelve 502**: el gate no está levantado
  (`systemctl status viavalentia-gate`); Apache proxya a un puerto cerrado.
- **`/viavalentia` devuelve 403 `gate_required`**: la petición no pasó por el
  gate (¿se está llamando a `:8080` directamente?) o el fichero de token no
  coincide con el que lee PHP (`MAP_GATE_TOKEN_FILE`).
- **`map_session` no autentica**: falta `MAP_SESSION_SECRET` en `api/.env` o el
  token caducó (12 h).
- **El iframe pide el patrón**: se está cargando `/viavalentia` en lugar de
  `/panel/map-frame`.
