/**
 * The shirt preview must not hide what the background removal did.
 *
 *     node tests/shirt-preview.test.js
 *
 * The bug this is for: Dillon removed a black background from art on a BLACK
 * shirt and reported it had not worked. It had. paint() composited every pixel
 * onto the shirt colour and wrote alpha 255, so a cleared black background was
 * repainted black and the two panes were identical. Nothing in the tool said so.
 */
const fs = require('fs'), path = require('path');
const src = fs.readFileSync(path.join(__dirname, '../bt-halftoner/includes/halftoner.php'), 'utf8');

let code = '';
for (const name of ['bthMix', 'bthShirtTooClose']) {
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
ok('on a black shirt, a cleared pixel composites back to the shirt', on[3] === 255 && on[0] === 17);
let off = mix(CLEARED, 'design', true, BLACK);
ok('with no shirt, a cleared pixel stays transparent', off[3] === 0);
ok('...so the checkerboard shows through and the removal is visible', off[3] === 0 && on[3] !== off[3]);

/* ---- artwork is untouched either way ------------------------------------ */
ok('solid art keeps its colour on a shirt', mix(RED, 'design', false, BLACK).join() === '220,30,30,255');
ok('solid art keeps its colour with no shirt', mix(RED, 'design', true, BLACK).join() === '220,30,30,255');

/* ---- half-opaque art blends on a shirt, passes through without one ------- */
const HALF = [220, 30, 30, 128];
const h1 = mix(HALF, 'design', false, WHITE);
ok('half-opaque red over white blends toward white', h1[1] > 30 && h1[1] < 255, 'g=' + h1[1]);
const h2 = mix(HALF, 'design', true, WHITE);
ok('half-opaque red with no shirt keeps its own alpha', h2[3] === 128 && h2[0] === 220);

/* ---- DTF mode still shows the underbase both ways ----------------------- */
// Half-opaque red over a white underbase prints PINK, not red and not white.
// That is the whole reason this tool exists, so the preview has to show it.
const d1 = mix(HALF, 'dtf', false, BLACK);
ok('DTF mode: half-opaque red prints pink, not red', d1[1] > 30 && d1[0] > 200 && d1[3] === 255, 'rgb=' + d1.slice(0, 3));
ok('DTF mode: that pink does not depend on the shirt', mix(HALF, 'dtf', false, WHITE).join() === d1.join());
ok('DTF mode: fully opaque ink is its own colour', mix(RED, 'dtf', false, BLACK).join() === '220,30,30,255');
ok('DTF mode: with no shirt, an inked pixel is still underbased white', mix([255, 255, 255, 128], 'dtf', true, BLACK).join() === '255,255,255,255');
ok('DTF mode: empty pixel is the shirt', mix(CLEARED, 'dtf', false, BLACK)[0] === 17);
ok('DTF mode: empty pixel is transparent with no shirt', mix(CLEARED, 'dtf', true, BLACK)[3] === 0);
const FAINT = [220, 30, 30, 3];          // below the 0.02 ink threshold
ok('DTF mode: a trace below the ink threshold is not underbased', mix(FAINT, 'dtf', true, BLACK)[0] !== 255);

/* ---- the warning that switches the preview ------------------------------ */
ok('black shirt hides a black background',        bthShirtTooClose('#111111', [0, 0, 0]));
ok('black shirt hides a near-black background',   bthShirtTooClose('#111111', [20, 20, 20]));
ok('white shirt does not hide a black background', !bthShirtTooClose('#ffffff', [0, 0, 0]));
ok('white shirt hides a white background',        bthShirtTooClose('#ffffff', [255, 255, 255]));
ok('navy shirt does not hide a black background', !bthShirtTooClose('#1b265e', [0, 0, 0]));
ok('red shirt hides its own red background',      bthShirtTooClose('#b2141e', [178, 20, 30]));
// Max-channel, not average: a shirt that matches on two channels and is miles
// off on the third is still plainly different, and must not trigger a switch.
ok('far off in one channel only still counts as visible',
   !bthShirtTooClose('#b21400', [178, 20, 200]));
ok('30/255 apart is close enough to hide',  bthShirtTooClose('#1e1e1e', [0, 0, 0]));
ok('40/255 apart is not',                  !bthShirtTooClose('#282828', [0, 0, 0]));

/* ---- the whole buffer, not one pixel ------------------------------------ */
const n = 4, buf = new Uint8ClampedArray(n * 4), out = new Uint8ClampedArray(n * 4);
for (let k = 0; k < n; k++) { buf[k*4] = 200; buf[k*4+1] = 10; buf[k*4+2] = 10; buf[k*4+3] = k === 0 ? 0 : 255; }
bthMix(buf, out, 'design', true, 17, 17, 17);
ok('a run of pixels: only the cleared one is transparent',
   out[3] === 0 && out[7] === 255 && out[11] === 255 && out[15] === 255);

console.log(fails ? '\n' + fails + ' FAILED' : '\nall passed');
process.exit(fails ? 1 : 0);
