# Vía Valentia — operación del plano 3D (F149)

Plano 3D en vivo del hotel. Se sirve en dos contextos:

| Contexto | URL | Autenticación |
|---|---|---|
| Independiente | `https://cerraduras.duckdns.org/viavalentia` | Gate de patrón: uno de solo lectura y otro de edición (F149.5) → cookie `vv_session` → PHP emite `map_session` con el rol |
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
| Patrón de solo lectura | `PATTERN_HASH_VIEWER` (o `PATTERN_HASH`) en `/root/viavalentia-gate/.env` | `bin/set-pattern.js --role=viewer` |
| Patrón de edición | `PATTERN_HASH_EDITOR` en el mismo `.env` | `bin/set-pattern.js --role=editor` |
| Firma de la cookie del gate | `GATE_SECRET` en el mismo `.env` | `head -c 32 /dev/urandom \| xxd -p -c 64` |
| Token gate ↔ PHP | `/etc/cerraduras/viavalentia-gate.secret` (0600) | idem |
| Firma de `map_session` | `MAP_SESSION_SECRET` en `api/.env` | idem |

Cambiar un patrón: usar `bin/set-pattern.js` (ver F149.5) sobre el `.env` del
gate de Vía Valentia (se relee en cada intento, sin reiniciar). El patrón de
solo lectura también puede copiarse desde `/root/panel-gate-elfico/.env`. Para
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


## Editor de posiciones (fase 10)

- Botón **✎ Editar plano** dentro del propio plano (arriba a la derecha).
- Lista las 25 posiciones de la planta (20 salas `H01…H20` y 5 cámaras `C1…C5`)
  con su ocupante actual, y una bandeja con las salas y cámaras sin colocar.
- Se asigna arrastrando o con **Asignar** + clic en la bandeja; **Liberar** deja
  el hueco vacío. Las posiciones de cámara no aceptan salas y viceversa.
- **Publicar** envía `PUT /api/v1/map/layouts/viavalentia/assignments` con la
  revisión leída. Si otra persona publicó antes, la API responde **409**: el
  editor recarga, conserva el borrador y avisa.
- Tras publicar, si faltan vínculos de grabación se ofrece crearlos
  (`POST …/camera-links/sync` con `apply:true`). **Nunca** se borran vínculos.

## Integración en el panel (fase 11)

- `/panel#ro` sustituye la tarjeta antigua por un **iframe persistente**
  (`/panel/map-frame`) colocado **fuera** de `x-html`, así que los refrescos de
  20 s no lo recrean.
- Sin patrón: usa la sesión CRM del panel.
- El plano avisa al panel con `vv:open-drawer` (abre el cajón de la sala) y el
  panel pausa el stream con `vv:pause` cuando se sale de la página.

## Comprobaciones de cierre

```bash
bash api/bin/verify-f149.sh --all        # fases 0..11
bash api/bin/run-tests.sh                # regresión completa
```

---

# F149.1 — Rediseño corporativo, ascensor y cámaras

## Qué cambia para el operador

- **Fondo corporativo**: la fachada del hotel (servida en
  `/assets/viavalentia/media/fachada.webp`, ~65 KB) con velos marfil. Si el
  fichero faltara, hay un degradado cálido de respaldo; no se bloquea el plano.
- **Panel «Explorar habitaciones»** (botón en la cabecera, `Ctrl/Cmd+K` o `/`):
  búsqueda, filtros con contador y listado de la planta activa. En móvil es una
  bandeja inferior. Escribir otra planta **no** cambia el piso por sí solo: se
  viaja con la transición del ascensor.
- **Solo ascensor**: desaparecen los botones `P2/P3/P4`, el minimapa y las teclas
  `PgUp`/`PgDn`. Se cambia de planta pulsando el núcleo del ascensor.
- **Cámara estable**: giro horizontal y zoom (16–54 m) con inclinación fija y sin
  paneo. Seleccionar una sala la centra conservando el ángulo.
- **Cámaras**: cada planta muestra `CH 01`…`CH 15` según su canal real. Clic en el
  domo abre `/almacen-live?hc=<hotel_camera_id>`. Si esa posición no tiene cámara
  vinculada, el visor lo dice y **no** abre stream (no se inventa un id).
- **Ascensor cinematográfico**: cabina con puertas correderas, panel de madera y
  latón, display ámbar y viaje vertical del plano (~1,9 s). `Esc` salta las
  esperas decorativas sin dejar la planta a medias. `prefers-reduced-motion`
  reduce el viaje a ~0,4 s y quita la banda animada.

## Demo segura de la habitación 320

```
https://cerraduras.duckdns.org/viavalentia?demo=320
```

- Muestra la 320 **ocupada, iluminada y operable** (persona dentro, luz encendida,
  puerta que se abre y se cierra sola, ocupaciones de ejemplo).
- Es un **overlay local**: no escribe en BD, no envía órdenes y no requiere que la
  sala esté ocupada de verdad.
- Requiere que la 320 tenga posición real en el plano (seed `viavalentia-seed.php`).
  Sin asignación no se activa y se avisa.
- El directo de cámara sigue siendo real (solo lectura).

Para comprobar que la demo no escribe:

```bash
# En Playwright: interceptar y comprobar que no hay POST/PUT/PATCH/DELETE
./node_modules/.bin/playwright test demo-320.spec.js
```

## Diagnóstico rápido

| Síntoma | Comprobación |
|---|---|
| No se ve la fachada | `curl -I http://127.0.0.1:8080/assets/viavalentia/media/fachada.webp` → 200 |
| Una planta se ve vacía | Debe ser imposible: todas usan los materiales reales y `y=0`. Revisa que no haya JS viejo en caché (los assets son `no-cache`). |
| Una cámara dice «sin vincular» | `php api/bin/viavalentia-seed.php --dry-run` y revisa `map_slot_assignments` (kind=CAMERA, `hotel_camera_id`). |
| El directo no carga | `systemctl status cerraduras-cameras-live` y el alias go2rtc de la cámara. |
| El ascensor no viaja | Consola del navegador: `window.__vv.floor`, `window.__vv.transition().isBusy()`. |
| No se distingue una habitación | F149.2: el volumen lleva vidrio tintado y arista propia; si se ve plano, revisa caché del `.js`/`.css`. |
| Un cono de cámara apunta al revés | F149.2: la base ancha debe quedar en el sentido de la mirada; comprueba `camera-cone-<slot>` en la escena. |
| Un hueco no abre la ficha | Un hueco sin asignación abre ficha vacía y menú desactivado; si no, revisa `data-vv-room` en el rótulo. |

## Comprobaciones de cierre

```bash
bash tools/spec-trace-check.sh F149
bash tools/spec-trace-check.sh F149.1
bash tools/spec-trace-check.sh F149.2
bash api/bin/verify-f149.sh --all        # fases 0..20
bash api/bin/run-tests.sh                # regresión completa
```

## F149.2 — Mejoras de uso del plano

- **Habitaciones:** volumen de vidrio tintado más opaco y arista oscura por estado. Se
  distinguen del fondo, del yeso y del suelo.
- **Cámaras:** el cono lleva la base ancha en el sentido de la mirada y la punta en el
  domo; es más opaco, tiene arista y es clicable. La etiqueta `CH nn` también abre el
  directo.
- **Selección:** pulsar el volumen, el número o la puerta abre **ficha lateral y menú**
  en el mismo clic. Un hueco sin sala asignada abre la ficha vacía y el menú con todas
  las acciones desactivadas.
- **Ascensor:** las plantas se rotulan 2, 3 y 4 (ya no hay «PB»).
- **Tamaño:** el encuadre depende del aspecto del visor y el zoom mínimo baja a 12. En
  móvil la escena va sin margen y la cabecera queda compacta (≥ 88 % de alto).

Verificación:

```bash
bash tools/spec-trace-check.sh F149.2
bash api/bin/verify-f149.sh --phase=20
cd tools/map3d-e2e && ./node_modules/.bin/playwright test plan-interaction.spec.js
```

## F149.3 — Orientación real del plano (habitaciones y cámaras)

La plantilla estaba espejada en Z respecto al croquis del hotel: la 201 se dibujaba
donde va la 220 y los pares de cámaras C1/C2 y C4/C5 llevaban el canal contrario.
Afectaba a las tres plantas por igual.

- **Habitaciones:** el sufijo de cada hueco se invierte (`H01` lleva la 20, `H20` lleva
  la 01). La geometría, los muros y las puertas **no** cambian: solo qué número ocupa
  cada sitio. En `NNN` se lee `H(21−NN)`.
- **Cámaras:** en cada planta se intercambian los canales de `C1↔C2` y `C4↔C5`; la
  `C3` del centro no cambia. El cono, la cobertura y el directo usan el mismo canal.
- **Datos:** `bin/viavalentia-orientation-fix.php` recoloca las asignaciones de sala,
  intercambia las cámaras y recalcula los vínculos cámara→sala. Es idempotente, tiene
  dry-run y `--rollback=<lote>`; nunca borra vínculos `manual`.
- **Notas:** la nota de cada sala (`F149 Vía Valentia · Hxx`) se actualiza al hueco
  nuevo.

Comprobación y corrección:

```bash
# ¿Está bien orientado?
php api/bin/viavalentia-orientation-fix.php

# Aplicar (deja el lote de rollback en api/run/)
php api/bin/viavalentia-orientation-fix.php --apply

# Deshacer un lote concreto
php api/bin/viavalentia-orientation-fix.php --apply --rollback=api/run/viavalentia-orientation-XXX.json

php api/tests/Unit/MapOrientationTest.php
bash api/bin/verify-f149.sh --phase=21
```

Si en el editor se mueve una sala a mano, el script no la devuelve a su sitio: la
colocación manual manda y solo la plantilla define la numeración.

## F149.4 — Un hueco puede contener otra sala (303 → HOTEL1)

El plano rotula cada hueco con su **número de posición** (`201`…`420`). La
plantilla puede tener asignada **otra sala** en ese hueco: por ejemplo, la
posición `303` contiene `HOTEL1` (pack real de pruebas). Antes de F149.4, pulsar
`303` buscaba una sala llamada `303`, no la encontraba y abría la ficha de
«Hueco sin habitación asignada».

Ahora `js/model/room-map.js` traduce en los dos sentidos y todo el plano lo usa:

- **Clic, teclado, búsqueda y enlaces profundos** (`?room=303`, `?room=HOTEL1`)
  resuelven el hueco y abren la ficha de la sala asignada.
- **Ficha**: el título es la sala (`HOTEL1`) y aparece la fila «Posición en el
  plano: 303». Las acciones (abrir, luz, ocupaciones) actúan sobre HOTEL1.
- **Rótulo 3D**: mantiene el número de posición y añade debajo el código de la
  sala (`303` / `HOTEL1`). El listado «Explorar habitaciones» muestra igualmente
  `303 HOTEL1`.
- **Estado en vivo**: la vista de HOTEL1 pinta el volumen, la puerta, el
  monigote y la luz del hueco 303.
- Un hueco **vacío** sigue abriendo la ficha vacía con las acciones desactivadas.

Comprobación:

```bash
node api/tests/Unit/room-map.test.js
bash api/bin/verify-f149.sh --phase=20   # unit + Playwright plan-interaction
```

Para deshacer la asignación, en el editor se libera el hueco o se asigna de
nuevo la sala que corresponda; no hay migración ni cambio de contrato.

## F149.5 — Dos patrones: solo lectura y edición

`/viavalentia` admite dos patrones distintos. El gate decide el rol al verificar
el patrón y lo transmite a PHP; **el navegador no puede elegirlo**.

| Patrón | Rol | Puede editar |
|---|---|---|
| solo lectura | `viewer` | No: ve el plano y sus controles, sin «✎ Editar plano» |
| edición | `editor` | Sí: botón «✎ Editar plano» y `PUT/POST` del plano |

- **Gate**: `PATTERN_HASH_VIEWER` (o el antiguo `PATTERN_HASH`) y
  `PATTERN_HASH_EDITOR`. Solo se guardan hashes scrypt; nunca el patrón.
  El proxy añade `X-VV-Gate-Role` desde la cookie verificada y borra la
  cabecera que envíe el cliente.
- **PHP**: `map_session` lleva el claim `role`. `map:write` solo se concede a
  `editor`; un `viewer` recibe `403 auth_insufficient_scope` aunque manipule la
  interfaz. Las sesiones antiguas sin `role` se tratan como `viewer`.
- **Página**: recibe `vv-role` y `vv-can-edit`; `main.js` no crea el editor sin
  esa capacidad, y la API lo respalda.
- **Cambio de rol**: al entrar con otro patrón se reemite `map_session` y se
  invalida la anterior, así no se conservan permisos de la sesión previa.
- **Cerrar sesión**: botón **Salir** en la cabecera (solo en `/viavalentia`).
  Llama a `POST /__gate/logout`, revoca la `vv_session` y borra `map_session`;
  vuelve a la pantalla del patrón.
- **`/panel#ro`**: sigue usando la sesión CRM, sin patrón. El editor se muestra
  a `admin` y `operator` (los mismos roles con `map:write`); el resto, no.

### Numeración de la rejilla (importante)

Hay dos numeraciones y confundirlas deja el patrón inservible:

| Numeración | `1` | `9` | Quién la usa |
|---|---|---|---|
| **visual 1–9** | arriba izquierda | abajo derecha | las personas; **es la del configurador** |
| interna 0–8 | arriba izquierda (`0`) | abajo derecha (`8`) | el lienzo (`public/pattern.js`) y la API |

La equivalencia es `interno = visual − 1`. `set-pattern.js` convierte por
defecto desde la numeración visual; con `--grid=0-8` acepta la interna. Si un
patrón que «funcionaba» deja de abrir tras cambiar el hash, casi siempre es que
se guardó en la numeración equivocada.

Fijar o cambiar los patrones (sin dejarlos en el historial del shell):

```bash
printf '%s' 'patrón-con-puntos-1-a-9' | node /root/viavalentia-gate/bin/set-pattern.js --role=viewer --stdin
printf '%s' 'patrón-con-puntos-1-a-9' | node /root/viavalentia-gate/bin/set-pattern.js --role=editor --stdin
systemctl restart viavalentia-gate    # opcional: los hashes se releen solos
```

Para comprobar un patrón con el mismo formato que envía el lienzo (0–8):

```bash
cd /root/viavalentia-gate && node -e 'const {readEnvFile}=require("./lib/env");const p=require("./lib/pattern");const e=readEnvFile();p.verifyPatternAsync(process.argv[1],e.PATTERN_HASH_VIEWER).then(r=>console.log("viewer",r))' '0-1-2-5-8'
```

Comprobaciones:

```bash
php api/tests/Unit/MapSessionServiceTest.php
php api/tests/Unit/ViaValentiaGateTokenTest.php
node api/tests/Unit/viavalentia-gate-roles.test.js
bash api/bin/verify-f149.sh --phase=5
```

## F149.6 — Listado numérico y vuelta a la vista normal

Ajustes de uso del panel «Explorar habitaciones» y de la maqueta:

- **Listado en orden numérico**: el panel ordena los huecos de la planta de la
  01 a la 20 (`201`…`220`), con la etiqueta de la sala asignada al lado
  (`303 HOTEL1`). El orden del perímetro (`VVNav.keyboardOrder`) se conserva solo
  para las flechas ←/→ del teclado, que siguen el recorrido físico.
- **Clic en vacío**: pulsar cualquier punto de la maqueta donde no haya
  habitación, puerta, cámara ni ascensor cierra la ficha y el menú, limpia la
  selección y devuelve la cámara a la vista general **de la planta actual**.
  Girar la maqueta (arrastrar) no dispara el reseteo.
- **Esc**: cierra primero el emergente de cámara, los diálogos y la ficha; sin
  nada abierto, también vuelve a la vista normal de la planta.

Comprobación:

```bash
node api/tests/Unit/nav.test.js
bash api/bin/verify-f149.sh --only=22   # greps + units + Playwright explore-reset
```

`resetView()` vive en `js/main.js` y es la misma ruta que usan el clic en vacío
(`onMiss` de `js/scene/picking.js`) y `Esc`, así que ambos comportamientos no
pueden divergir. Sin migración, sin endpoints, sin Tuya y sin pollers.

---

## F149.7 — Nube en huecos vacíos, aristas puntuales y monigote visible

Tres correcciones de lectura del plano:

- **Hueco sin habitación**: ya no aparece la nube `☁?` de «sensores caídos».
  `room-visual.js` devuelve una salud vacía cuando el hueco es `unassigned` y,
  además, la nube oculta también el `☁?` de su marcado inicial. La regla CSS
  `.vv-health-badge[hidden] { display: none; }` evita que el
  `display: inline-flex` del contenedor pise el atributo `hidden`.
- **Aristas rojas solo en momentos clave**: se encienden al abrirse la puerta y
  cuando la presencia aparece con la puerta abierta (o en los 3,5 s siguientes),
  con fundido de salida y apagado aunque la sala siga `OCCUPIED`. Una ocupación
  `UNCERTAIN` mantiene su parpadeo de alerta. La ventana vive en
  `scene/room-lantern.js` (`PRESENCE_EDGE_FLASH_MS`).
- **Monigote femenino**: prendas oscuras (blusa berenjena, falda granate, pelo
  casi negro) con una pizca de emisión para que no se pierda sobre el marfil, y
  escala `FIGURE_SCALE` (1,55). La sombra de contacto sube para asentarlo.

Comprobación:

```bash
node api/tests/Unit/room-visual.test.js
bash api/bin/verify-f149.sh --only=23   # greps + unit room-visual
```

Sin migración, sin endpoints nuevos, sin Tuya y sin pollers.

## F149.8 — Monigote femenino y secuencia del umbral

La figura del plano pasa a ser una caricatura femenina legible desde la vista
general y aprende a representar el momento en el que la puerta está abierta:

| Situación | Figura |
|---|---|
| Habitación vacía sin acceso | No aparece |
| Acceso correcto por llave, ficha o QR | Delante del lector (`AT_DOOR`) |
| Puerta abierta, entrando o saliendo | Ligeramente dentro del umbral con `?` (`THRESHOLD`) |
| Puerta cerrada y presencia confirmada | Claramente dentro (`INSIDE`) |
| Puerta cerrada sin presencia | Desaparece |
| Habitación ocupada estable | Claramente dentro |

- La puerta abierta tiene prioridad sobre `OCCUPIED`, `ENTRY_VERIFY`,
  `EXIT_VERIFY` y `DOOR_OPEN`: el plano no afirma si la persona entra o sale.
- `figure.question` publica el interrogante; la escena lo dibuja como sprite
  sobre la cabeza y solo en `THRESHOLD`.
- Anatomía: perfil de reloj de arena, cintura marcada, cadera, busto, falda
  acampanada, melena con coleta y tacones. `FIGURE_SCALE` 1,7.
  **F149.10 sustituye esta figura por una silueta negra simple y encajada en
  la habitación.**
- `monigote.pos` conserva los valores del croquis (`OUTSIDE`, `AT_QR`,
  `WAITING`, `INSIDE`), así que `/dashboard` y el resto de consumidores no
  cambian.

Comprobación:

```bash
node api/tests/Unit/room-visual.test.js
node api/tests/Unit/replay-view.test.js
node api/tests/Unit/room-events.test.js
bash api/bin/verify-f149.sh --only=24
```

Sin migración, sin endpoints nuevos, sin Tuya y sin pollers.

---

## F178 — Efectos por habitación y modo «Reproducir»

### Qué se ve en cada habitación

| Señal | Representación | Dato de origen |
|---|---|---|
| Luz encendida | prisma ámbar con luz interior y charco delante de la puerta | `light.state = ON` (meta del SWITCH) |
| Luz sin confirmar | parpadeo ámbar lento | `light.pending_confirmation` |
| Presencia confirmada | **aristas rojas** del prisma, pulso lento | `occupancy.state ∈ {OCCUPIED, EXIT_VERIFY}` (lo decide el motor de presencia; el plano solo lee) |
| Presencia dudosa | aristas rojas intermitentes | `occupancy.state = OCCUPANCY_UNCERTAIN` |
| Huésped dentro | monigote femenino en el centro | ocupación confirmada / estancia con `guest_inside` |
| QR o ficha leídos | monigote delante del lector (solo si la sala está libre) | `key_episode.phase` u ocupación `ACCESS_PENDING` |
| Puerta | giro 95°, 900 ms con rebote, cierre 600 ms; mínimo en pantalla 1,5 s | `presence_events` PROXIMITY |
| Estancia | reloj de arena + tiempo restante (solo alquiler con QR) | `stay.ends_at` = `qr_credentials.valid_until` |
| Se pasó de hora | reloj naranja que late y gira | `stay.status = OVERSTAY` o `ends_at < ahora` |
| Reserva con QR sin usar | tarjeta QR girando delante de la puerta | `qr.status = SCANNABLE` |
| Acceso denegado | puerta tiembla + doble destello + aviso | `last_denied` (`access_events` DENIED / `key_access_events` FAIL) |
| Anomalía abierta | **triángulo amarillo con «!» negro** justo encima de la etiqueta | `anomalies_open` / `anomalies` (F196) |
| Sensores caídos | nube gris con «?» | `devices[].online = false` (`DeviceLivenessService`) |
| Batería baja | pila con % | `devices.battery_pct ≤ 20` (**hoy nunca se escribe**: ver nota) |
| Hueco sin habitación | solo contorno discontinuo, sin figura | sin asignación en `map_slot_assignments` |
| Habitación sin dispositivos | prisma gris con trama diagonal | `device_state = NO_DEVICES` |

Avisos flotantes: cada cambio real entre dos vistas del SSE aparece como
burbuja sobre el techo (máx. 3, 4 s, agrupados). La primera vista no genera
avisos. Código: `model/room-events.js` + `scene/room-toast.js`.

Etiquetas: **una tarjeta DOM por habitación** (`scene/room-card.js`) a 2,55 m,
con insignias arriba, número abajo y guía vertical. Mientras la sala «hace
algo» la tarjeta baja a opacidad 0,32 y se restaura al pasar el ratón.

### Bug corregido: el pulgar 👍 de la 303

`MapRoomViewBuilder` llamaba a `KeyEpisodePolicy::derive()` con la lista de
eventos de puerta **vacía**. Sin ciclo abrir/cerrar la fase quedaba en
`pending` para siempre y el monigote (antiguo, con caras emoji) mostraba el
pulgar. Ahora se cargan los `presence_events` posteriores al acceso y, como red
de seguridad, un `pending` de más de 90 s se descarta. También se corrigió
`stay.ends_at`, que era `reserved_at` en vez de la validez del QR, y el pestillo
verde, que se encendía con accesos denegados.

### Modo «Reproducir»

- Botón en la cabecera, junto a «Explorar habitaciones».
- Diálogo: hora de inicio (atajos última hora / hoy / ayer) y velocidad x1…x100.
- Barra de cine: reloj grande, `● REPETICIÓN`, play/pausa, línea de tiempo con
  histograma de densidad, contadores (dentro, entradas, denegados, anomalías) y
  salida. Atajos: espacio, ←/→ (±1 min), +/−, Esc.
- Al salir: snapshot en vivo y resumen (entradas, ocupación máxima, denegados,
  habitación más usada).
- Endpoint: `GET /api/v1/map/replay?layout=&from=&to=` (`map:read`, máximo 24 h,
  8 000 eventos). Servicio: `Domain/HotelMap/MapReplayService.php`.
- Reconstrucción inicial: último valor anterior a `from` de `presence_events`,
  `room_state_transitions`, `stays`, `qr_credentials` y `access_events`.
- Parches en cliente: `model/replay-view.js` (puro, con tests).

### Historial de luz / ocupación / estado

`room_state_transitions` (migración `0170`) guarda `LIGHT`, `OCCUPANCY` y
`ROOM_STATUS`. La escribe `bin/room-state-capture.php` cada 30 s comparando el
estado vigente con el último registrado; no toca ninguna ruta caliente.

```bash
cd /root/cerraduras/api
php bin/room-state-capture.php --dry-run   # ver cambios sin escribir
php bin/room-state-capture.php             # aplicar
php bin/room-state-capture.php --purge --days=90
```

Instalación de los timers (una vez):

```bash
cp /root/cerraduras/docs/systemd/cerraduras-room-state-*.service \
   /root/cerraduras/docs/systemd/cerraduras-room-state-*.timer /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now cerraduras-room-state-capture.timer cerraduras-room-state-retention.timer
```

Retención: 90 días. El histórico empieza a llenarse al instalar el timer: la
repetición de fechas anteriores no muestra luces ni cambios de ocupación
(sí puertas, accesos, estancias, QR y anomalías, que ya estaban historizados).

### Nota sobre la batería

`devices.battery_pct` existe y el plano ya pinta la pila, pero **ningún
firmware/integración la escribe hoy** (NULL en todos los dispositivos). El
icono no aparecerá hasta que se persista el dato.

### Verificación

```bash
cd /root/cerraduras/api
node tests/Unit/room-visual.test.js
node tests/Unit/room-events.test.js
node tests/Unit/replay-view.test.js
php tests/Unit/MapRoomViewBuilderTest.php
php bin/f149-http-checks.php --phase=1

cd /root/cerraduras/tools/map3d-e2e
npx playwright test static.spec.js live-fixtures.spec.js demo-320.spec.js room-effects.spec.js replay.spec.js
```

---

# F149.9 — Vaciar los huecos del plano (sin borrar habitaciones)

`bin/map-clear-room-slots.php` libera **todas** las posiciones de habitación
(`kind=ROOM`) del layout: las salas dejan de estar colocadas y los huecos
quedan vacíos. **No se borra ninguna sala** ni se tocan las cámaras ni los
vínculos cámara → hueco.

```bash
cd /root/cerraduras/api
php bin/map-clear-room-slots.php                     # dry-run: lista los huecos
php bin/map-clear-room-slots.php --apply             # libera los 60 huecos
php bin/map-clear-room-slots.php --apply --floors=2  # solo una planta
php bin/map-clear-room-slots.php --rollback=run/map-clear-room-slots-XXX.json
```

- Usa `MapAssignmentService`, así que **sube la revisión del layout** y deja
  auditoría en `map_assignment_history`; el plano abierto recarga la posición.
- Antes de escribir guarda `api/run/map-clear-room-slots-<ts>.json` con las
  asignaciones anteriores; `--rollback` las devuelve a su hueco.
- Las salas siguen existiendo y aparecen en la **bandeja del editor**
  (`GET /api/v1/map/layouts/viavalentia/inventory`); se pueden volver a colocar
  arrastrando o con «Asignar».
- Los huecos vacíos muestran el rótulo numérico y la ficha vacía con las
  acciones desactivadas (F149.2/F149.4).

Verificación:

```bash
php tests/Unit/MapClearRoomSlotsTest.php   # 16 checks: dry-run, apply, rollback
```

---

# F149.10 — Monigote negro y encaje dentro de la habitación

La figura de F149.8 sobresalía del volumen de la sala: `FIGURE_SCALE` era
`1.7`, la altura resultante superaba los `1.14` del prisma y la falda era más
ancha que los `0.85` de la puerta. Además usaba seis materiales de piel, pelo y
ropa.

- **Silueta única negra**: `FIGURE_COLOR = 0x000000` y un solo
  `MeshStandardMaterial`. Todos los meshes del cuerpo comparten el material:
  cabeza, cuello, moño, coleta, torso, brazos, piernas y pies.
- **Forma femenina simple**: el torso usa un `LatheGeometry` con cintura
  marcada, cadera y bajo acampanado; el moño y la coleta dan el rasgo femenino
  sin colores ni prendas diferenciadas.
- **Escala**: `FIGURE_SCALE = 0.58`. La figura mide aproximadamente `0.88` de
  alto y `0.12` de ancho, dentro de los `1.14 × 0.85` de la habitación. El
  interrogante del umbral queda a `1.64 × 0.58 ≈ 1.08`, por debajo del techo.
- **Sin cambios de comportamiento**: se conservan `AT_DOOR`, `THRESHOLD`,
  `INSIDE`, `NONE`, la animación, la sombra de contacto y el `?` del umbral. El
  balanceo nunca baja la figura por debajo del suelo de la habitación.
- **Prueba de encaje**: `tools/map3d-e2e/monigote-fit.spec.js` compara los
  `Box3` de `person-201` y `room-shell-201` y exige que la figura quede dentro
  en `INSIDE` y `THRESHOLD`, además de comprobar que todos los meshes usan el
  mismo color.

Verificación:

```bash
node api/tests/Unit/monigote-geometry.test.js
node api/tests/Unit/room-visual.test.js
bash api/bin/verify-f149.sh --only=23
bash api/bin/verify-f149.sh --only=24
bash api/bin/verify-f149.sh --only=25
```

Sin migración, sin endpoints nuevos, sin Tuya y sin pollers.

## F149.11 — Listado de ocupaciones del plano

**El fallo**: al pulsar **👥 Ocupaciones** en `/viavalentia` el emergente salía
vacío casi siempre. El plano llamaba a
`GET /api/v1/rooms/{id}/occupations?limit=20` **sin fechas**, y el servidor, sin
`from`/`to`, devuelve solo las ocupaciones abiertas y las abiertas **hoy**
(`RoomOccupationService::listForRoom`). El historial de días anteriores existía,
pero no se pedía.

- **Periodo explícito**: el plano envía siempre un rango. Por defecto **30
  días**; el selector ofrece *Hoy / 7 días / 30 días / Todas*. «Todas» no manda
  fechas, así que el servidor devuelve el historial completo.
- **Filtros**: estado, origen (credencial, sensores, manual) y «solo con
  vídeo». Los valores vacíos no viajan en la query.
- **Filas legibles**: `status_label` del servidor, color por estado, origen,
  rango apertura → cierre/abierta, duración, número de personas y 🎥 si hay
  clip guardado.
- **Detalle dentro del emergente**: participantes, cronología con los mismos
  textos que el panel CRM y los clips **reproducibles** en línea
  (`/api/v1/hotel-camera-clips/{id}/video`, que la sesión del plano ya puede
  leer con `audit:read`). Los eventos anteriores al agrupado se listan aparte.
- **Vacío honesto**: «Sin ocupaciones en 30 días» o «Sin ocupaciones que
  coincidan con estos filtros», con un botón **Buscar en todo el historial**
  que amplía a *Todas*. Nunca más «Sin ocupaciones registradas» cuando sí las
  hay.
- **Errores**: mensaje con el motivo traducido y botón **Reintentar**. Si un
  fallo ocurre al paginar, se conserva lo que ya estaba visible.
- **Paginación**: «Cargar más» con el `next_cursor` del servidor, añadiendo
  filas sin rehacer las ya expandidas.
- **Carreras**: cada carga lleva un contador; una respuesta lenta de un filtro
  anterior no pisa a la última.
- **Demo 320**: el ejecutor local respeta el mismo periodo y filtros, y añade
  tres ocupaciones de ejemplo para probar «Hoy / 7 / 30 / Todas» sin red.

Lógica pura en `api/public/assets/viavalentia/js/model/occupation-list.js`
(UMD, probado con Node). DOM en
`api/public/assets/viavalentia/js/ui/interaction.js`.

Verificación:

```bash
node api/tests/Unit/occupation-list.test.js
node api/tests/Unit/demo-room.test.js
bash api/bin/verify-f149.sh --only=26
```

Sin migración, sin endpoints nuevos, sin Tuya y sin pollers.

### F149.11.1 — La cronología mostraba solo la fecha

**El fallo**: al desplegar una ocupación, cada evento pintaba la hora pero no la
descripción. `room_occupation_events` publica el tipo en **`event_type`**, y el
cliente leía `e.type` (campo inexistente), así que la etiqueta caía a `—`. El
E2E no lo detectó porque el mock usaba `type`: el mock se parecía al cliente, no
al servidor.

- `occupation-list.js` incorpora `eventType(event)` —lee `event_type` y acepta
  `type` solo por compatibilidad— y `eventLabel(event)` acepta el evento entero.
- Un tipo no catalogado se **humaniza** (`ACCESS_DENIED` → «Access denied») en
  lugar de desaparecer.
- Se añaden las etiquetas de los eventos de cámara previos al agrupado
  (`ENTRY` → «Entrada», `EXIT` → «Salida», `MOVEMENT` → «Movimiento»).
- `directionLabel()` añade «· entrada» / «· salida» cuando el evento lo declara.
- El mock del E2E usa la forma real (`event_type` + `direction`) y comprueba el
  texto «Movimiento de puerta · entrada».
- Guardias: `RoomOccupationContractTest` exige `participant_id, event_type` en
  el `SELECT` de la cronología y la fase 26 comprueba que el cliente no vuelve a
  leer `e.type`.

### F200 — Los eventos repetidos ocupan una sola fila

**El fallo**: una ocupación real acumula decenas de «Presencia confirmada»
consecutivas (una por reporte del radar). La cronología les daba una fila a cada
una y escondía el resto de eventos.

- **Agrupación**: solo las series **consecutivas** idénticas en **tipo + sentido
  + confianza**. La fila muestra «primera hora → última hora» y **N veces**.
- **Vídeo**: un evento con `clips` (aunque esté «en preparación») **nunca** se
  agrupa; conserva su fila y su reproductor.
- **Un evento distinto corta la serie**; los eventos iguales no consecutivos no
  se mezclan. Un evento sin tipo tampoco se agrupa.
- **Única lógica**: `api/public/assets/occupation-events.js` (UMD), compartido
  por el panel CRM (`panel-v2.js`) y el plano (`interaction.js`).
- La API no cambia: sigue devolviendo todos los eventos.

Verificación:

```bash
node api/tests/Unit/occupation-events.test.js
bash api/bin/verify-f149.sh --only=26
```

Sin migración, sin endpoints nuevos, sin Tuya y sin pollers.

### F195 — Las aristas rojas solo parpadean en los momentos clave

Las aristas rojas de una habitación indican que el sistema está **averiguando**
algo, no un estado permanente.

- **Entrada**: se abre la puerta y el plano parpadea mientras se busca presencia
  (`VERIFYING_ENTRY`), con techo de 20 s o el plazo del motor.
- **Salida**: se cierra la puerta y parpadea mientras se comprueba si queda
  alguien (`VERIFYING_EXIT`).
- **Sigue alguien**: al resolverse la ocupación hay una ráfaga de 3,5 s y las
  aristas se apagan.
- **Nunca**: habitación ocupada estable, ocupación incierta antigua, sensores
  sin datos, puerta atascada o sala sin dispositivos.

Si una habitación aparece con `SENSORES_DESCONECTADOS` o «ocupación sin
confirmar» y sin parpadeo, el aviso está en el badge de salud y en la ficha; no
es un fallo del plano.

```bash
node api/tests/Unit/room-visual.test.js
node api/tests/Unit/room-events.test.js
bash api/bin/verify-f149.sh --only=27
```

Sin migración, sin endpoints nuevos, sin Tuya y sin pollers.

### F196 — El aviso de anomalía es un triángulo sobre la etiqueta

La baliza 3D anterior (mástil gris + esfera magenta + cono de haz) se leía como
una farola y no como un aviso. Ahora la anomalía se marca con el símbolo
universal de advertencia.

- **Aspecto**: triángulo amarillo (`#f2b01e`) con borde oscuro y un «!» negro en
  el centro (SVG, sin emojis ni imágenes externas).
- **Posición**: en la tarjeta DOM de la habitación, **justo encima** del rótulo
  con el nombre (`303`, `HOTEL2`, …). El orden de la tarjeta es: avisos
  flotantes → insignias (reloj, salud) → **triángulo** → nombre.
- **Cuándo aparece**: solo con alguna anomalía abierta (`flags.anomaly`). Al
  resolverse o descartarse desaparece sin recargar.
- **Accesibilidad**: `role="img"` y `aria-label` con el número de anomalías y su
  código (`Anomalía abierta · A7`, `2 anomalías abiertas · A7 · A2`). El icono
  no captura clics: el nombre sigue abriendo la ficha.
- **Escena**: ya no hay objeto 3D de anomalía en `scene/room-lantern.js`; se
  eliminaron el mástil, la esfera y el cono. La sala conserva su color, la luz,
  las aristas y el resto de efectos.
- **Demo 320**: usa la misma tarjeta, así que el triángulo aparece igual.

```bash
node api/tests/Unit/anomaly-badge.test.js
bash api/bin/verify-f149.sh --only=28
npx playwright test room-effects --config tools/map3d-e2e/playwright.config.js
```

Sin migración, sin endpoints nuevos, sin Tuya y sin pollers.

### F196.1 — La ráfaga de aristas se apaga aunque llegue un estado «sin presencia»

Detectado al correr el E2E `room-effects`: tras una ráfaga de «sigue alguien»
(`LATCHED`), si llegaba un estado `NONE` dentro de la ventana de 3,5 s, las
aristas rojas quedaban encendidas para siempre.

- **Causa**: el ticker del plano solo animaba una sala si el estado **nuevo**
  pedía animación (`presence.edges`, contadores, LUZ sin confirmar o anomalía).
  Con `NONE` no había motivo y el bucle se detenía sin ejecutar el apagado.
- **Arreglo**: `room-lantern.js` expone `needsTick(now)`, que dice si la ventana
  de la ráfaga sigue viva (`now < edgesUntil`). El ticker de `main.js` lo suma a
  sus motivos, así que la sala se sigue animando hasta que `setPresenceEdges`
  oculta las aristas; después `needsTick` pasa a `false` y el bucle se detiene
  como siempre.
- **Sin cambios de comportamiento**: la ventana sigue siendo
  `PRESENCE_EDGE_FLASH_MS` (3,5 s) y el apagado se hace con el mismo fundido.

```bash
node api/tests/Unit/lantern-flash-tick.test.js
bash api/bin/verify-f149.sh --only=27
```
