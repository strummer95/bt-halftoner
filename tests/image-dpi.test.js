/**
 * Image DPI sets the PRINT SIZE, not the dot size.
 *
 *     node tests/image-dpi.test.js
 *
 * Dillon, Dec 2026: "im confused by this... im used to wanting 300ppi for
 * printing... but it seems like a lower number gets smaller dots and better
 * fades", then "cuz at 50... its making the dots smaller, even though i didnt
 * change the smallest dot setting".
 *
 * He is reading the screen correctly. The dots ARE fewer pixels across at a
 * low Image DPI, because every size in this tool is in millimetres and this
 * number is what converts millimetres to pixels. In millimetres they do not
 * move at all - the artwork around them got bigger by exactly the same factor.
 *
 * That invariant is the thing the hint now claims, so it is pinned here.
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

const W = 1500, H = 600;
function patch(op, s) {
  const d = new Uint8ClampedArray(W * H * 4);
  for (let i = 0; i < W * H; i++) { d[i * 4] = 255; d[i * 4 + 3] = Math.round(op * 255); }
  let r;
  postMessage = m => { if (m.data) r = m; };
  onmessage({ data: { src: d.buffer, w: W, h: H, s: s, id: 1 } });
  const o = new Uint8ClampedArray(r.data), ow = r.w, oh = r.h;
  let widest = 0, ink = 0;
  for (let y = 0; y < oh; y++) {
    let run = 0;
    for (let x = 0; x < ow; x++) { if (o[(y * ow + x) * 4 + 3]) { ink++; if (++run > widest) widest = run; } else run = 0; }
  }
  return { px: widest, mm: widest / (s.dpi * s.scale / 25.4), cover: ink / (ow * oh),
           inches: W / s.dpi };
}

const base = { lpi: 15, angle: 22.5, minDotMm: 0.8, minGapMm: 0.6, solid: 0.97, scale: 2 };
const at = {};
for (const dpi of [300, 150, 50]) at[dpi] = patch(0.25, { ...base, dpi });
for (const dpi of [300, 150, 50]) {
  const m = at[dpi];
  console.log('    ' + String(dpi).padStart(3) + ' DPI  prints ' + m.inches.toFixed(1)
    + '"  dot ' + String(m.px).padStart(3) + ' px = ' + m.mm.toFixed(2) + ' mm  cover '
    + (m.cover * 100).toFixed(1) + '%');
}

/* ---- what he saw: the dots really are smaller in pixels ---------------- */
ok('a lower Image DPI DOES make the dots fewer pixels across',
   at[50].px < at[150].px && at[150].px < at[300].px,
   at[300].px + ' px -> ' + at[150].px + ' px -> ' + at[50].px + ' px');

/* ---- what is actually true: identical in millimetres ------------------- */
ok('but the dots are the same size in MILLIMETRES',
   Math.abs(at[50].mm - at[300].mm) < 0.1 && Math.abs(at[150].mm - at[300].mm) < 0.1,
   at[300].mm.toFixed(2) + ' / ' + at[150].mm.toFixed(2) + ' / ' + at[50].mm.toFixed(2) + ' mm');
ok('and the ink coverage does not move either',
   Math.abs(at[50].cover - at[300].cover) < 0.01,
   (at[300].cover * 100).toFixed(1) + '% vs ' + (at[50].cover * 100).toFixed(1) + '%');

/* ---- because the only thing that changed is the print size ------------- */
ok('the print size is what moved: 50 DPI prints 6x the width of 300',
   Math.abs(at[50].inches / at[300].inches - 6) < 0.01,
   at[300].inches.toFixed(1) + '" -> ' + at[50].inches.toFixed(1) + '"');

/* ---- the field has to say so ------------------------------------------- */
ok('the Image DPI field carries its own hint element', /id="bth-dpiH"/.test(src));
ok('the hint says this is not the halftone grid', /Not the halftone grid/.test(src));
ok('the hint quotes the print size the setting produces',
   /prints '\s*\n?\s*\+ \(it\.w \/ dpi\)\.toFixed\(1\)/.test(src));
ok('a low DPI is called out rather than left to be noticed',
   /if \(dpi < 150\)/.test(src) && /do not make finer dots/.test(src));
ok('labels\\(\\) refreshes it', /el\('solidV'\)[\s\S]{0,120}dpiHint\(\);/.test(src));
ok('and loading a file refreshes it, since setting .value fires no event',
   /if \(items\[i\]\.dpi\) el\('dpi'\)\.value = items\[i\]\.dpi;\s*\n\s*labels\(\);/.test(src));

console.log(fails ? '\n' + fails + ' failed' : '\nall passed');
process.exit(fails ? 1 : 0);
