-- F139 — contexto de acceso y confianza de la puerta.
--
-- Una credencial aceptada abre un contexto de acceso con su propia validez: la
-- cerradura puede quedar abierta hasta que alguien abra, así que el contexto no
-- se cierra con un temporizador corto ni se confunde con una entrada.
--
-- `last_access_at` sirve para elevar la prudencia de la salida (hubo visitas) y
-- para detectar una credencial aceptada sin ningún evento de puerta.

ALTER TABLE iot_sessions
  ADD COLUMN access_pending_until DATETIME(3) NULL DEFAULT NULL
    AFTER uncertain_since,
  ADD COLUMN last_access_at DATETIME(3) NULL DEFAULT NULL
    AFTER access_pending_until;
