/**
 * viavalentia-gate-grid.test.js — F149.5.1
 *
 * El lienzo (`public/pattern.js`) envía los puntos en numeración interna
 * (0–8), pero una persona cuenta la rejilla como 1–9. Este test fija la
 * conversión y demuestra el error que dejaba ambos patrones inservibles.
 *
 * Run: node tests/Unit/viavalentia-gate-grid.test.js
 */

const path = require('path');

const gate = path.join(__dirname, '..', '..', '..', 'ops', 'viavalentia-gate');
const grid = require(path.join(gate, 'lib', 'grid.js'));
const pattern = require(path.join(gate, 'lib', 'pattern.js'));

let passed = 0;
let failed = 0;

function check(cond, msg) {
  if (cond) {
    passed++;
    console.log('  ✅ ' + msg);
  } else {
    failed++;
    console.log('  ❌ ' + msg);
  }
}

console.log('viavalentia-gate-grid.test.js (F149.5.1)');
console.log('='.repeat(60) + '\n');

// ── Conversión visual 1–9 → interna 0–8 ──────────────────────────────
check(
  grid.visualToInternal('7-4-1-2-3-6-5').join('-') === '6-3-0-1-2-5-4',
  'el patrón visual de solo lectura se convierte a 6-3-0-1-2-5-4'
);
check(
  grid.visualToInternal('7-4-1-2-3-6-8').join('-') === '6-3-0-1-2-5-7',
  'el patrón visual de edición se convierte a 6-3-0-1-2-5-7'
);
check(grid.visualToInternal('1').join('-') === '0', 'la esquina superior izquierda 1 → 0');
check(grid.visualToInternal('9').join('-') === '8', 'la esquina inferior derecha 9 → 8');
check(grid.visualToInternal('5').join('-') === '4', 'el centro 5 → 4');

// ── Rechazos ─────────────────────────────────────────────────────────
check(grid.visualToInternal('0-1-2-3-4-5') === null, 'el 0 no es válido en numeración visual');
check(grid.visualToInternal('1-2-3-4-5-10') === null, 'el 10 no es válido');
check(grid.visualToInternal('1-2-x') === null, 'un punto no numérico se rechaza');
check(grid.normalizeInternal('0-1-2-5-8').join('-') === '0-1-2-5-8', 'la numeración interna se conserva');
check(grid.normalizeInternal('0-1-2-5-9') === null, 'el 9 no es válido en numeración interna');

// ── El error original: hashear en visual y dibujar en interno ────────
(async () => {
  const viewerInternal = grid.visualToInternal('7-4-1-2-3-6-5').join('-');
  const editorInternal = grid.visualToInternal('7-4-1-2-3-6-8').join('-');
  const viewerHash = pattern.hashPattern(viewerInternal);
  const editorHash = pattern.hashPattern(editorInternal);

  check(await pattern.verifyPatternAsync(viewerInternal, viewerHash), 'el hash visual-7-4-1-2-3-6-5 valida el gesto 6-3-0-1-2-5-4');
  check(await pattern.verifyPatternAsync(editorInternal, editorHash), 'el hash visual-7-4-1-2-3-6-8 valida el gesto 6-3-0-1-2-5-7');
  check(!(await pattern.verifyPatternAsync('7-4-1-2-3-5-4', viewerHash)), 'el gesto en texto visual no valida (error que se corrigió)');
  check(!(await pattern.verifyPatternAsync(viewerInternal, editorHash)), 'los dos roles no se confunden');

  // ── El configurador acepta la numeración visual por defecto ────────
  const fs = require('fs');
  const cli = fs.readFileSync(path.join(gate, 'bin', 'set-pattern.js'), 'utf8');
  check(cli.includes("args.grid = '1-9'"), 'set-pattern usa numeración visual por defecto');
  check(cli.includes("grid.visualToInternal(candidate)"), 'set-pattern convierte el patrón visual');
  check(cli.includes("--grid=0-8"), 'set-pattern permite forzar la numeración interna');

  console.log('\n' + '='.repeat(60));
  console.log(`Passed: ${passed}  Failed: ${failed}`);
  process.exit(failed > 0 ? 1 : 0);
})();
