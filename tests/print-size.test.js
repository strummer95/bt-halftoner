/**
 * You set the PRINT SIZE. The resolution is derived from it.
 *
 *     node tests/print-size.test.js
 *
 * Dillon, Dec 2026: "im confused by this... im used to wanting 300ppi for
 * printing... but it seems like a lower number gets smaller dots", then "cuz
 * at 50... its making the dots smaller, even though i didnt change the
 * smallest dot setting", and then, once it was explained: "oh... image dpi is
 * just the images native default ppi? dont make the editable thats dumb... i
 * thgouth that was what i was setting the output at.."
 *
 * He was right. A file's own resolution is a FACT about the file, and a
 * typing box labelled DPI next to a dropdown labelled Output resolution reads
 * as an output setting. 0.5.6 removed it: what you set is how wide it goes on
 * the shirt, and dpi = pixels / inches falls out of that.
 *
 * The engine still works in DPI, so the invariant that caused the confusion is
 * still worth pinning: changing it changes the PRINT SIZE and the pixel count,
 * never the millimetres.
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
ok('a bigger print size DOES make the dots fewer pixels across',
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

/* ---- the editable DPI box is gone ------------------------------------- */
ok('no Image DPI input survives', !/id="bth-dpi"/.test(src));
ok('nothing still reads one', !/el\('dpi'\)/.test(src));

/* ---- what you set is the print size ------------------------------------ */
ok('there is a print size field', /id="bth-pw"[^>]*type="number"/.test(src));
ok('and it is in inches', /in wide<\/span>/.test(src));
ok('the engine DPI is derived from it, pixels over inches',
   /function curDpi\(\)[\s\S]{0,200}return it\.w \/ inches;/.test(src));
ok('S\(\) uses the derived value', /dpi: curDpi\(\)/.test(src));

/* ---- the file's own resolution seeds it, and is reported not typed ----- */
ok('loading a file seeds the print size from its stated DPI',
   /el\('pw'\)\.value = \(items\[i\]\.w \/ \(items\[i\]\.dpi \|\| 300\)\)\.toFixed\(2\)/.test(src));
ok('the hint reports what the file itself says', /The file itself says/.test(src));
ok('a file that states no resolution says so rather than pretending',
   /states no resolution/.test(src));
ok('a coarse size still gets the "only LOOK finer" warning', /only LOOK finer/.test(src));
ok('the output dropdown names the DPI it will export at',
   /Exports at '\s*\n?\s*\+ Math\.round\(dpi \* \(\+el\('scale'\)\.value\)\)/.test(src));

/* ---- print size belongs to the file, not to Reset ---------------------- */
ok('Reset does not carry a fixed resolution any more',
   !/BTH_DEFAULTS = \{[^}]*dpi:/.test(src));
ok('Reset re-reads the print size off the file',
   /if \(it\) el\('pw'\)\.value = \(it\.w \/ \(it\.dpi \|\| 300\)\)\.toFixed\(2\)/.test(src));

console.log(fails ? '\n' + fails + ' failed' : '\nall passed');
process.exit(fails ? 1 : 0);
