# map3d-e2e — pruebas del plano 3D «Vía Valentia» (F149)

Playwright + Chromium headless para verificar el plano 3D y el estado en vivo.

## Requisitos

- Node 20 (el sistema usa `v20.5.1`).
- Dependencias: `npm install` en este directorio (`node_modules` está ignorado).
- Navegador: `npx playwright install chromium` la primera vez.

## Uso

```bash
cd tools/map3d-e2e
npm install
npx playwright install chromium

# Humo (fase 0)
npx playwright test smoke.spec.js

# Una suite concreta
npx playwright test live-sim.spec.js

# Todo
npx playwright test
```

Variables:

| Variable | Defecto | Uso |
|---|---|---|
| `F149_BASE_URL` | `http://127.0.0.1:8080` | Base de la API/páginas |
| `F149_SHOTS` | `/tmp/f149-shots` | Carpeta de capturas |
| `F149_ARTIFACTS` | `/tmp/f149-artifacts` | Trazas y vídeos de fallos |

Las capturas de referencia aprobadas viven en `baseline/`. El resumen del runner
de regresión de la línea base está en `baseline/f149-runner-baseline.txt`.

## Notas

- El servidor no tiene GPU: Chromium usa `--use-angle=swiftshader`. Los umbrales
  de tiempo de fotograma son holgados a propósito.
- Las capturas y logs van fuera de git (`api/logs/` está ignorado).
