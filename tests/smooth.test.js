/**
 * It has to look like a screen print on a fine mesh, only smoother.
 *
 *     node tests/smooth.test.js
 *
 * Dillon, Dec 2026: "you need understand the core concept... it should
 * basically make the artwork, look screenprintined, on fine mesh ... but a
 * lttile better, a litter more natural and nice looking ... like smoother".
 *
 * Two things were stopping that, and both are measurable rather than matters
 * of taste.
 *
 * 1. WHERE THE SMALLEST DOTS LAND. Below the smallest printable dot the dots
 *    stop shrinking and thin out, and which cells kept one was decided by a
 *    white-noise hash. White noise clumps - three dots in one corner, a bare
 *    patch beside it - which in a fade reads as grain and blotches. 0.6.0
 *    uses a void-and-cluster blue-noise tile, the same average density with
 *    the clumps and voids taken out.
 *
 * 2. THE SHADOW END WAS A CLIFF. The moment the gaps between dots would close
 *    up, the cell printed flat solid: at the defaults, 68% ink at 70% opacity
 *    and 100% ink at 90%, which in a gradient is a hard line. A real screen
 *    does the mirror of the highlight end - the dots merge and shrinking white
 *    specks thin out. 0.6.0 does that.
 *
 * Both are pinned here against the real engine, and both fail on 0.5.6.
 */
const fs = require('fs'), path = require('path');
const file = path.join(__dirname, '../bt-halftoner/includes/halftoner.php');
const src = fs.readFileSync(file, 'utf8');

const start = src.indexOf('function htEngine');
let depth = 0, end = src.indexOf('{', start);
for (;; end++) { if (src[end] === '{') depth++; else if (src[end] === '}') { depth--; if (!depth) break; } }
let onmessage = null, postMessage = () => {};
eval(src.slice(start, end + 1));
htEngine();

let fails = 0;
const ok = (l, c, x) => { console.log((c ? '  PASS  ' : '  FAIL  ') + l + (x !== undefined ? '   ' + x : '')); if (!c) fails++; };

const S = { lpi: 15, angle: 22.5, minDotMm: 0.8, minGapMm: 0.6, solid: 0.97, dpi: 300, scale: 2 };
const W = 700, H = 700, pxPerMm = S.dpi * S.scale / 25.4;

function patch(op) {
  const d = new Uint8ClampedArray(W * H * 4);
  for (let i = 0; i < W * H; i++) { d[i * 4] = 255; d[i * 4 + 3] = Math.round(op * 255); }
  let r;
  postMessage = m => { if (m.data) r = m; };
  onmessage({ data: { src: d.buffer, w: W, h: H, s: S, id: 1 } });
  return { o: new Uint8ClampedArray(r.data), ow: r.w };
}
/* Ink coverage measured over 5 mm tiles. A flat area should read the same
   everywhere; how much it does not is exactly what the eye calls blotchy. */
function evenness(op, mm) {
  const { o, ow } = patch(op), tile = Math.round(mm * pxPerMm), vals = [];
  for (let ty = 0; ty + tile <= ow; ty += tile) for (let tx = 0; tx + tile <= ow; tx += tile) {
    let n = 0;
    for (let y = ty; y < ty + tile; y++) for (let x = tx; x < tx + tile; x++) if (o[(y * ow + x) * 4 + 3]) n++;
    vals.push(n / (tile * tile));
  }
  const m = vals.reduce((a, b) => a + b) / vals.length;
  const sd = Math.sqrt(vals.reduce((a, b) => a + (b - m) * (b - m), 0) / vals.length);
  return { mean: m, cv: sd / m, n: vals.length };
}

/* ---- 1. the faint end is even, not blotchy ----------------------------- */
/* Thresholds sit between what white noise manages and what blue noise does.
   Measured on 0.5.6: 52% / 36% / 21%. On 0.6.0: 25% / 18% / 12%. */
const want = { 0.05: 0.35, 0.08: 0.27, 0.12: 0.17 };
for (const op of [0.05, 0.08, 0.12]) {
  const e = evenness(op, 5);
  ok('a flat ' + Math.round(op * 100) + '% area is even across 5 mm tiles',
     e.cv < want[op],
     'variation ' + (e.cv * 100).toFixed(1) + '% (must beat ' + Math.round(want[op] * 100) + '%)'
     + ', ink ' + (e.mean * 100).toFixed(1) + '%');
}

/* ---- 2. and the ink it lays down is the opacity asked for -------------- */
for (const op of [0.05, 0.12, 0.30]) {
  const e = evenness(op, 5);
  ok(Math.round(op * 100) + '% opacity prints about ' + Math.round(op * 100) + '% ink',
     Math.abs(e.mean - op) < 0.012, (e.mean * 100).toFixed(1) + '%');
}

/* ---- 3. no cliff at the shadow end ------------------------------------- */
const curve = [0.70, 0.80, 0.85, 0.90, 0.95].map(op => ({ op, ink: evenness(op, 5).mean }));
console.log('    shadow end: ' + curve.map(c => Math.round(c.op * 100) + '%->' + (c.ink * 100).toFixed(1) + '%').join('  '));
for (let i = 1; i < curve.length; i++) {
  const jump = curve[i].ink - curve[i - 1].ink, step = curve[i].op - curve[i - 1].op;
  ok('from ' + Math.round(curve[i - 1].op * 100) + '% to ' + Math.round(curve[i].op * 100)
     + '% the ink rises gently, no cliff',
     jump > 0 && jump < step * 2.5,
     '+' + (jump * 100).toFixed(1) + ' points for +' + Math.round(step * 100) + ' points of opacity');
}
ok('90% opacity is not printed as flat solid', curve[3].ink < 0.95, (curve[3].ink * 100).toFixed(1) + '%');
ok('95% opacity is not printed as flat solid', curve[4].ink < 0.97, (curve[4].ink * 100).toFixed(1) + '%');

/* ---- 4. the output guarantee still holds ------------------------------- */
const { o } = patch(0.55);
let partial = 0;
for (let i = 3; i < o.length; i += 4) if (o[i] !== 0 && o[i] !== 255) partial++;
ok('every pixel is still 0 or 255 alpha - nothing prints pink over white', partial === 0, partial + ' partial');

/* ---- 5. the mask is real blue noise, and repeatable -------------------- */
ok('the engine builds a void-and-cluster tile', /function buildBlueNoise/.test(src));
ok('and the thinning uses it, not the hash', /if \(bn\(i, j\) < a \/ covMin\)/.test(src));
ok('holes thin out on the same noise', /bn\(i, j\) < hc \/ covHoleMin/.test(src));
const a1 = patch(0.07), a2 = patch(0.07);
let same = true;
for (let i = 3; i < a1.o.length; i += 4) if (a1.o[i] !== a2.o[i]) { same = false; break; }
ok('two runs of the same art are identical - no shimmer', same);

console.log(fails ? '\n' + fails + ' failed' : '\nall passed');
process.exit(fails ? 1 : 0);
