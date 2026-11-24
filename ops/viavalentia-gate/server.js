'use strict';

/**
 * viavalentia-gate — gate con desbloqueo por patrón para el plano 3D
 * «Vía Valentia» (F149).
 *
 * Instancia dedicada, derivada del gate del Panel Élfico:
 *   - mismo patrón (PATTERN_HASH copiado de panel-gate-elfico),
 *   - su propio GATE_SECRET y su propia cookie (`vv_session`),
 *   - solo proxyfica `/viavalentia*` al backend; cualquier otra ruta → 404.
 *
 * Además añade a la petición proxyada la cabecera `X-VV-Gate-Token`, cuyo valor
 * es un secreto compartido con PHP (fichero 0600). PHP la exige para servir la
 * página y emitir la sesión del mapa: entrar por el puerto interno saltándose el
 * gate no sirve. La cabecera que envíe el cliente siempre se elimina.
 *
 * Dos patrones, dos roles (F149.5):
 *   - `PATTERN_HASH` (o `PATTERN_HASH_VIEWER`): solo lectura del plano;
 *   - `PATTERN_HASH_EDITOR`: además permite editar y publicar posiciones.
 * El rol viaja a PHP en `X-VV-Gate-Role`, derivado de la cookie verificada y
 * nunca de lo que envíe el cliente.
 */

const fs = require('fs');
const http = require('http');
const path = require('path');
const express = require('express');
const cookieParser = require('cookie-parser');
const { createProxyMiddleware } = require('http-proxy-middleware');

const { loadEnv, readEnvFile, ROOT } = require('./lib/env');
loadEnv();

const pattern = require('./lib/pattern');
const session = require('./lib/session');
const roles = require('./lib/roles');

// ── Config ──────────────────────────────────────────────────────────────────
const PORT = parseInt(process.env.PORT || '8096', 10);
const HOST = '127.0.0.1';
let GATE_SECRET = (process.env.GATE_SECRET || '');
// Patrón de solo lectura. `PATTERN_HASH` se conserva como alias para no romper
// instalaciones antiguas (F149) cuyo `.env` solo define esa clave.
let PATTERN_HASH = process.env.PATTERN_HASH_VIEWER || process.env.PATTERN_HASH || '';
// Patrón de edición. Opcional: sin él nadie puede editar desde /viavalentia.
let PATTERN_HASH_EDITOR = process.env.PATTERN_HASH_EDITOR || '';
const SESSION_TTL_DAYS = parseInt(process.env.SESSION_TTL_DAYS || '12', 10);
const COOKIE_DOMAIN = process.env.COOKIE_DOMAIN || '';
const COOKIE_SECURE = String(process.env.COOKIE_SECURE || 'true') !== 'false';
const COOKIE_NAME = process.env.COOKIE_NAME || 'vv_session';
const BACKEND = process.env.BACKEND || 'http://127.0.0.1:8080';
const PROXY_PREFIX = process.env.PROXY_PREFIX || '/viavalentia';
const TOKEN_FILE = process.env.GATE_TOKEN_FILE || '/etc/cerraduras/viavalentia-gate.secret';
const FAIL_MAX = parseInt(process.env.FAIL_MAX || '5', 10);
const LOCK_MIN = parseInt(process.env.LOCK_MIN || '15', 10);
const PATTERN_MIN = parseInt(process.env.PATTERN_MIN || '6', 10);
const LOCK_LEVEL_MAX = 8;
const NAME = 'viavalentia-gate';

if (!GATE_SECRET || !PATTERN_HASH) {
  console.error(`[${NAME}] FATAL: falta GATE_SECRET o PATTERN_HASH(_VIEWER) en .env`);
  process.exit(1);
}
if (!PATTERN_HASH_EDITOR) {
  console.warn(`[${NAME}] aviso: sin PATTERN_HASH_EDITOR; el acceso por /viavalentia será solo de lectura`);
}

/** Lee (o relee) el token compartido con PHP. */
function gateToken() {
  try {
    return fs.readFileSync(TOKEN_FILE, 'utf8').trim();
  } catch (err) {
    return '';
  }
}

if (gateToken() === '') {
  console.error(`[${NAME}] FATAL: no se puede leer ${TOKEN_FILE}`);
  process.exit(1);
}

// ── Logs ────────────────────────────────────────────────────────────────────
const LOG_DIR = path.join(ROOT, 'logs');
fs.mkdirSync(LOG_DIR, { recursive: true });
const authLog = fs.createWriteStream(path.join(LOG_DIR, 'auth.log'), { flags: 'a' });
const accessLog = fs.createWriteStream(path.join(LOG_DIR, 'access.log'), { flags: 'a' });
session.initRevocation(path.join(LOG_DIR, 'revoked.json'));

function logAuth(entry) {
  authLog.write(`${JSON.stringify(Object.assign({ ts: new Date().toISOString() }, entry))}\n`);
}
function logAccess(method, host, url, status, ip, ms) {
  accessLog.write(
    `${JSON.stringify({ ts: new Date().toISOString(), ip, method, host, url, status, ms })}\n`
  );
}

// ── Rate limiting (per IP, lockout exponencial) ─────────────────────────────
const buckets = new Map();

function getClientIp(req) {
  const xff = req.headers['x-forwarded-for'];
  if (typeof xff === 'string' && xff.trim()) {
    const parts = xff.split(',').map((s) => s.trim()).filter(Boolean);
    if (parts.length) return parts[parts.length - 1];
  }
  return (req.socket && req.socket.remoteAddress) || 'unknown';
}

function bucketFor(ip) {
  let bucket = buckets.get(ip);
  if (!bucket) {
    bucket = { fails: [], lockedUntil: 0, level: 0 };
    buckets.set(ip, bucket);
  }
  return bucket;
}

function lockState(ip) {
  const bucket = bucketFor(ip);
  const now = Date.now();
  if (bucket.lockedUntil > now) {
    return { locked: true, retryAfter: Math.ceil((bucket.lockedUntil - now) / 1000) };
  }
  return { locked: false, retryAfter: 0 };
}

function registerFailure(ip) {
  const bucket = bucketFor(ip);
  const now = Date.now();
  bucket.fails.push(now);
  if (bucket.fails.length >= FAIL_MAX) {
    const multiplier = Math.pow(2, Math.min(bucket.level, LOCK_LEVEL_MAX));
    const lockMs = LOCK_MIN * 60 * 1000 * multiplier;
    bucket.lockedUntil = now + lockMs;
    bucket.level += 1;
    bucket.fails = [];
    return Math.ceil(lockMs / 1000);
  }
  return 0;
}

function registerSuccess(ip) {
  const bucket = bucketFor(ip);
  bucket.fails = [];
  bucket.level = 0;
  bucket.lockedUntil = 0;
}

// ── Cookies ─────────────────────────────────────────────────────────────────
function parseCookies(header) {
  const out = {};
  if (!header) return out;
  for (const part of String(header).split(';')) {
    const eq = part.indexOf('=');
    if (eq < 0) continue;
    const key = part.slice(0, eq).trim();
    if (!key) continue;
    const value = part.slice(eq + 1).trim();
    try {
      out[key] = decodeURIComponent(value);
    } catch (_) {
      out[key] = value;
    }
  }
  return out;
}

function sessionFromReq(req) {
  const cookies = req.cookies || parseCookies(req.headers.cookie);
  if (!cookies[COOKIE_NAME]) return null;
  return session.verify(cookies[COOKIE_NAME], GATE_SECRET);
}

function cookieOptions(maxAgeMs) {
  const opts = {
    path: '/',
    httpOnly: true,
    secure: COOKIE_SECURE,
    sameSite: 'lax',
    maxAge: maxAgeMs,
  };
  if (COOKIE_DOMAIN) opts.domain = COOKIE_DOMAIN;
  return opts;
}

/**
 * La cookie `map_session` la emite PHP (`HttpOnly`, `SameSite=Strict`). El gate
 * solo la borra al cerrar sesión o al entrar con otro patrón; los atributos
 * deben coincidir para que el navegador acepte el borrado.
 */
function mapSessionCookieOptions(maxAgeMs) {
  const opts = {
    path: '/',
    httpOnly: true,
    secure: COOKIE_SECURE,
    sameSite: 'strict',
    maxAge: maxAgeMs,
  };
  if (COOKIE_DOMAIN) opts.domain = COOKIE_DOMAIN;
  return opts;
}

// ── Pantalla de desbloqueo ──────────────────────────────────────────────────
function securityHeaders(res) {
  res.setHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet, noimageindex');
  res.setHeader('X-Content-Type-Options', 'nosniff');
  res.setHeader('Referrer-Policy', 'no-referrer');
  res.setHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
  res.setHeader('Pragma', 'no-cache');
  res.setHeader(
    'Content-Security-Policy',
    "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; " +
      "connect-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'"
  );
}

function serveUnlock(req, res) {
  securityHeaders(res);
  res.status(200).type('html');
  res.sendFile(path.join(ROOT, 'public', 'unlock.html'));
}

/**
 * Relee los hashes en cada intento: cambiar el patrón no requiere reiniciar.
 * @returns {{viewer:string, editor:string}}
 */
function currentPatternHashes() {
  try {
    const fresh = readEnvFile();
    const viewer = fresh.PATTERN_HASH_VIEWER || fresh.PATTERN_HASH;
    if (viewer) PATTERN_HASH = viewer;
    if (fresh.PATTERN_HASH_EDITOR !== undefined) PATTERN_HASH_EDITOR = fresh.PATTERN_HASH_EDITOR;
  } catch (_) {
    /* conserva el último válido */
  }
  return { viewer: PATTERN_HASH, editor: PATTERN_HASH_EDITOR };
}

// ── App ─────────────────────────────────────────────────────────────────────
const app = express();
app.disable('x-powered-by');
app.use(cookieParser());

app.use((req, res, next) => {
  const start = Date.now();
  res.on('finish', () =>
    logAccess(req.method, req.headers.host || '-', req.originalUrl, res.statusCode, getClientIp(req), Date.now() - start)
  );
  next();
});

app.use(
  '/__gate/static',
  express.static(path.join(ROOT, 'public'), { index: false, dotfiles: 'deny', fallthrough: false })
);

app.get('/__gate/config', (req, res) => {
  res.json({ min: PATTERN_MIN, grid: 3 });
});

app.post('/__gate/unlock', express.json({ limit: '8kb' }), async (req, res) => {
  const ip = getClientIp(req);
  const state = lockState(ip);
  if (state.locked) {
    logAuth({ event: 'unlock_blocked', ip, retryAfter: state.retryAfter });
    return res.status(429).json({ ok: false, error: 'locked', retryAfter: state.retryAfter });
  }

  const candidate = req.body && req.body.pattern;
  const valid = pattern.validate(candidate, PATTERN_MIN);
  if (!valid.ok) {
    registerFailure(ip);
    logAuth({ event: 'unlock_fail', ip, reason: 'invalid', detail: valid.error });
    return res.status(400).json({ ok: false, error: valid.error });
  }

  const lockedFor = registerFailure(ip);
  const hashes = currentPatternHashes();
  const editorConfigured = hashes.editor !== '';
  let viewerMatched = false;
  let editorMatched = false;
  try {
    viewerMatched = await pattern.verifyPatternAsync(candidate, hashes.viewer);
    editorMatched = editorConfigured
      ? await pattern.verifyPatternAsync(candidate, hashes.editor)
      : false;
  } catch (_) {
    viewerMatched = false;
    editorMatched = false;
  }

  if (!viewerMatched && !editorMatched) {
    logAuth({ event: 'unlock_fail', ip, reason: 'mismatch', lockedFor: lockedFor || 0 });
    return res.status(401).json({ ok: false, error: 'Patrón incorrecto' });
  }

  registerSuccess(ip);
  const role = roles.resolveRole({ viewerMatched, editorMatched, editorConfigured });
  const { token, payload } = session.issue(GATE_SECRET, SESSION_TTL_DAYS, { role });
  res.cookie(COOKIE_NAME, token, cookieOptions(SESSION_TTL_DAYS * 86400 * 1000));
  // La sesión del mapa la emite PHP; al cambiar de patrón se invalida la
  // anterior para que no conserve permisos del otro rol.
  res.cookie('map_session', '', mapSessionCookieOptions(0));
  logAuth({ event: 'unlock_ok', ip, role, jti: payload.jti, exp: payload.exp });
  return res.json({ ok: true, role });
});

app.post('/__gate/logout', (req, res) => {
  const payload = sessionFromReq(req);
  if (payload && payload.jti) {
    session.revoke(payload.jti);
    logAuth({ event: 'logout', ip: getClientIp(req), role: payload.role || roles.VIEWER, jti: payload.jti });
  }
  res.cookie(COOKIE_NAME, '', cookieOptions(0));
  // Sin esto, la sesión de PHP seguiría autenticando contra la API.
  res.cookie('map_session', '', mapSessionCookieOptions(0));
  return res.json({ ok: true });
});

app.get('/__gate/', (req, res) => {
  if (sessionFromReq(req)) return res.redirect(302, PROXY_PREFIX);
  return serveUnlock(req, res);
});

app.use('/__gate', (req, res) => {
  res.status(404).json({ ok: false, error: 'not found' });
});

// ── Gate de sesión (solo para el plano) ─────────────────────────────────────
app.use((req, res, next) => {
  if (!req.path.startsWith(PROXY_PREFIX)) {
    return res.status(404).json({ ok: false, error: 'not found' });
  }
  if (sessionFromReq(req)) return next();
  return serveUnlock(req, res);
});

// ── Proxy al backend ────────────────────────────────────────────────────────
app.use((req, res, next) => {
  // El cliente nunca puede falsificar las cabeceras de confianza del gate.
  delete req.headers['x-vv-gate-token'];
  delete req.headers['x-vv-gate-role'];
  delete req.headers['x-panel-gate'];
  next();
});

const proxy = createProxyMiddleware({
  target: BACKEND,
  changeOrigin: false,
  xfwd: true,
  proxyTimeout: 0,
  timeout: 0,
  logLevel: 'warn',
  on: {
    proxyReq: (proxyReq, req) => {
      const token = gateToken();
      if (token) {
        proxyReq.setHeader('X-VV-Gate-Token', token);
      }
      // El rol sale de la cookie verificada; el valor que enviara el cliente se
      // borró antes y aquí se sobrescribe por el del servidor.
      const claims = sessionFromReq(req);
      proxyReq.setHeader('X-VV-Gate-Role', roles.normalizeRole(claims && claims.role));
    },
    error: (err, req, res) => {
      logAuth({ event: 'proxy_error', url: req.url, error: err.code || err.message });
      if (res && typeof res.writeHead === 'function' && !res.headersSent) {
        res.writeHead(502, { 'Content-Type': 'text/plain; charset=utf-8' });
        res.end('Bad Gateway');
      } else if (res && typeof res.destroy === 'function') {
        res.destroy();
      }
    },
  },
});
app.use(proxy);

app.use((err, req, res, next) => {
  if (res.headersSent) return next(err);
  const status = err.status || err.statusCode || 400;
  res.status(status).json({ ok: false, error: err.message || 'Bad Request' });
});

// ── Servidor ────────────────────────────────────────────────────────────────
const server = http.createServer(app);

server.listen(PORT, HOST, () => {
  console.log(`[${NAME}] listening on http://${HOST}:${PORT} | backend=${BACKEND} | prefix=${PROXY_PREFIX} | ttl=${SESSION_TTL_DAYS}d`);
});

function shutdown(signal) {
  console.log(`[${NAME}] ${signal} received, shutting down`);
  server.close(() => process.exit(0));
  setTimeout(() => process.exit(0), 5000).unref();
}
process.on('SIGTERM', () => shutdown('SIGTERM'));
process.on('SIGINT', () => shutdown('SIGINT'));
