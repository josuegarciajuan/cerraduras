// Utilidades de imagen para las verificaciones de F149.
// Decodifica PNG con pngjs y devuelve estadísticas simples para detectar
// capturas en blanco o idénticas.
const fs = require('node:fs');
const { PNG } = require('pngjs');

function readPng(file) {
  const buf = fs.readFileSync(file);
  return PNG.sync.read(buf);
}

/** Estadísticas de luminancia y de color de una imagen. */
function imageStats(file) {
  const png = readPng(file);
  const { width, height, data } = png;
  const lum = new Float64Array(width * height);
  const colors = new Set();
  let sum = 0;
  for (let i = 0, p = 0; i < data.length; i += 4, p += 1) {
    const r = data[i], g = data[i + 1], b = data[i + 2];
    const y = 0.2126 * r + 0.7152 * g + 0.0722 * b;
    lum[p] = y;
    sum += y;
    // cuantización a 4 bits por canal para contar colores efectivos
    colors.add(((r >> 4) << 8) | ((g >> 4) << 4) | (b >> 4));
  }
  const n = lum.length;
  const mean = sum / n;
  let varSum = 0;
  for (let p = 0; p < n; p += 1) {
    const d = lum[p] - mean;
    varSum += d * d;
  }
  return {
    width,
    height,
    mean,
    stdev: Math.sqrt(varSum / n),
    colors: colors.size,
  };
}

/** Una captura "en blanco" tiene muy poca desviación y poquísimos colores. */
function isBlank(file, { minStdev = 3, minColors = 24 } = {}) {
  const s = imageStats(file);
  return { blank: s.stdev < minStdev || s.colors < minColors, ...s };
}

/** Proporción de píxeles cuya luminancia difiere más de `threshold` entre dos PNG. */
function diffRatio(fileA, fileB, threshold = 12) {
  const a = readPng(fileA);
  const b = readPng(fileB);
  if (a.width !== b.width || a.height !== b.height) return 1;
  let changed = 0;
  const n = a.width * a.height;
  for (let p = 0; p < n; p += 1) {
    const i = p * 4;
    const ya = 0.2126 * a.data[i] + 0.7152 * a.data[i + 1] + 0.0722 * a.data[i + 2];
    const yb = 0.2126 * b.data[i] + 0.7152 * b.data[i + 1] + 0.0722 * b.data[i + 2];
    if (Math.abs(ya - yb) > threshold) changed += 1;
  }
  return changed / n;
}

module.exports = { imageStats, isBlank, diffRatio, readPng };
