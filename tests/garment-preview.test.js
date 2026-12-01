/**
 * The garment color must not hide what the background removal did.
 *
 *     node tests/shirt-preview.test.js
 *
 * The bug this is for: Dillon removed a black background from art on a BLACK
 * garment and reported it had not worked. It had. paint() composited every
 * pixel onto the garment color and wrote alpha 255, so a cleared black
 * background was repainted black and the two panes were identical.
 *
 * The garment color now dresses the HALFTONED side only; the original side is
 * always drawn with off = true, on the checkerboard, so it says what is really
 * in the file whatever garment is picked.
 */
const fs = require('fs'), path = require('path');
const src = fs.readFileSync(path.join(__dirname, '../bt-halftoner/includes/halftoner.php'), 'utf8');

let code = '';
for (const name of ['bthMix']) {
  const m = src.match(new RegExp('\\n  function ' + name + '\\([^)]*\\) \\{[\\s\\S]*?\\n  \\}\\n'));
  if (!m) { console.error('could not lift ' + name); process.exit(1); }
  code += m[0];
}
eval(code.replace(/^  /gm, ''));

let fails = 0;
const ok = (l, c, x) => { console.log((c ? '  PASS  ' : '  FAIL  ') + l + (x !== undefined ? '   ' + x : '')); if (!c) fails++; };

// one pixel in, one pixel out
const mix = (rgba, mode, off, shirt) => {
  const o = new Uint8ClampedArray(4);
  bthMix(Uint8ClampedArray.from(rgba), o, mode, off, shirt[0], shirt[1], shirt[2]);
  return Array.from(o);
};
const BLACK = [17, 17, 17], WHITE = [255, 255, 255];
const CLEARED = [0, 0, 0, 0];            // what removal leaves behind
const RED     = [220, 30, 30, 255];

/* ---- the bug itself ----------------------------------------------------- */
let on  = mix(CLEARED, 'design', false, BLACK);
ok('on a black garment, a cleared pixel composites back to the garment', on[3] === 255 && on[0] === 17);
let off = mix(CLEARED, 'design', true, BLACK);
ok('with off = true, a cleared pixel stays transparent', off[3] === 0);
ok('...so the checkerboard shows through and the removal is visible', off[3] === 0 && on[3] !== off[3]);

/* ---- artwork is untouched either way ------------------------------------ */
ok('solid art keeps its color on a garment', mix(RED, 'design', false, BLACK).join() === '220,30,30,255');
ok('solid art keeps its color off a garment', mix(RED, 'design', true, BLACK).join() === '220,30,30,255');

/* ---- half-opaque art blends on a shirt, passes through without one ------- */
const HALF = [220, 30, 30, 128];
const h1 = mix(HALF, 'design', false, WHITE);
ok('half-opaque red over white blends toward white', h1[1] > 30 && h1[1] < 255, 'g=' + h1[1]);
const h2 = mix(HALF, 'design', true, WHITE);
ok('half-opaque red off a garment keeps its own alpha', h2[3] === 128 && h2[0] === 220);

/* ---- DTF mode still shows the underbase both ways ----------------------- */
// Half-opaque red over a white underbase prints PINK, not red and not white.
// That is the whole reason this tool exists, so the preview has to show it.
const d1 = mix(HALF, 'dtf', false, BLACK);
ok('DTF mode: half-opaque red prints pink, not red', d1[1] > 30 && d1[0] > 200 && d1[3] === 255, 'rgb=' + d1.slice(0, 3));
ok('DTF mode: that pink does not depend on the garment', mix(HALF, 'dtf', false, WHITE).join() === d1.join());
ok('DTF mode: fully opaque ink is its own colour', mix(RED, 'dtf', false, BLACK).join() === '220,30,30,255');
ok('DTF mode: off a garment, an inked pixel is still underbased white', mix([255, 255, 255, 128], 'dtf', true, BLACK).join() === '255,255,255,255');
ok('DTF mode: empty pixel is the garment', mix(CLEARED, 'dtf', false, BLACK)[0] === 17);
ok('DTF mode: empty pixel is transparent off a garment', mix(CLEARED, 'dtf', true, BLACK)[3] === 0);
const FAINT = [220, 30, 30, 3];          // below the 0.02 ink threshold
ok('DTF mode: a trace below the ink threshold is not underbased', mix(FAINT, 'dtf', true, BLACK)[0] !== 255);

/* ---- the original side is never dressed, the halftoned side always is ---- */
const paintBoth = src.match(/function paintBoth\(\)[\s\S]*?\n  \}/);
ok('paintBoth was found', !!paintBoth);
const left  = paintBoth && paintBoth[0].match(/paint\(el\('cin'\)[^;]*;/);
const right = paintBoth && paintBoth[0].match(/paint\(el\('cout'\)[^;]*;/);
ok('the ORIGINAL pane is always drawn with off = true',
   !!left && /,\s*mode,\s*true\)/.test(left[0]), left && left[0].trim());
ok('the ORIGINAL pane draws it.orig, so background removal cannot touch it',
   !!left && /it\.orig/.test(left[0]) && !/it\.data/.test(left[0]));
ok('the HALFTONED pane draws the processed pixels',
   !!right && /it\.out\.data/.test(right[0]));
ok('the HALFTONED pane follows the garment picker',
   !!right && /,\s*'design',\s*shirtOff\)/.test(right[0]), right && right[0].trim());
ok('nothing is left of the auto-switch', !/bthShirtTooClose|bthShirtHides|shirtNoted|bgnote/.test(src));
ok('the row is labelled Garment color', /<span class="ht-shl">Garment color<\/span>/.test(src));
ok('the garment row says it is the halftoned side only', /Halftoned side only/.test(src));
ok('the loupe backs onto whichever background its pane uses', /src\._off/.test(src));
// Every item the left pane can be asked to draw must carry orig, or the pane
// is blank. The built-in test square did not, and only the dropped files did.
const pushes = src.match(/items\.push\(\{[^}]*\}\)/g) || [];
ok('every item is created with orig', pushes.length > 0 && pushes.every(p => /\borig:/.test(p)),
   pushes.length + ' push sites');

/* ---- the whole buffer, not one pixel ------------------------------------ */
const n = 4, buf = new Uint8ClampedArray(n * 4), out = new Uint8ClampedArray(n * 4);
for (let k = 0; k < n; k++) { buf[k*4] = 200; buf[k*4+1] = 10; buf[k*4+2] = 10; buf[k*4+3] = k === 0 ? 0 : 255; }
bthMix(buf, out, 'design', true, 17, 17, 17);
ok('a run of pixels: only the cleared one is transparent',
   out[3] === 0 && out[7] === 255 && out[11] === 255 && out[15] === 255);

console.log(fails ? '\n' + fails + ' FAILED' : '\nall passed');
process.exit(fails ? 1 : 0);
