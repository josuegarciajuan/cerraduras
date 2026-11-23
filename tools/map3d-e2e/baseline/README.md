# Línea base visual de F149

Capturas aprobadas del plano 3D «Vía Valentia» (se regeneran con
`npx playwright test static.spec.js panel-embed.spec.js editor.spec.js`
usando `F149_SHOTS=/tmp/f149-shots`).

| Fichero | Qué muestra |
|---|---|
| `shots/floor-2.png` | Planta 2 (lobby, mármol, núcleo, mobiliario) |
| `shots/floor-3.png` | Planta 3 (atrio y barandilla) |
| `shots/panel-embed.png` | `/panel#ro` con el plano embebido |
| `shots/editor-open.png` | Editor de posiciones |
| `shots/control-sheet.png` | Ficha lateral de la sala |

`f149-runner-baseline.txt` guarda el resumen del runner en el momento de empezar
la fase 0 (referencia para comparar fallos ambientales).
