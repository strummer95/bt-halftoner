/**
 * Background removal: the black behind the art goes, the black inside it stays.
 *
 *     node tests/remove-bg.test.js
 *
 * The functions are lifted out of includes/halftoner.php. No browser.
 *
 * The case this is for: an AI render on a flat black background with glows.
 * Keying out black would also eat the outlines, the shadows and the inside of
 * every letter, and a hard threshold would leave a dark fringe where the glow
 * fades through the background.
 */
const fs = require('fs'), path = require('path');
const src = fs.readFileSync(path.join(__dirname, '../bt-halftoner/includes/halftoner.php'), 'utf8');

let code = '';
for (const name of ['bthBgColour', 'bthDiff', 'bthRemoveBg']) {
  const m = src.match(new RegExp('\\n  function ' + name + '\\([^)]*\\) \\{[\\s\\S]*?\\n  \\}\\n'));
  if (!m) { console.error('could not lift ' + name); process.exit(1); }
  code += m[0];
}
const dmax = src.match(/var BTH_DMAX = [^;]+;/);
eval(code.replace(/^  /gm, '') + '\n' + (dmax ? dmax[0] : ''));

let fails = 0;
const ok = (l, c, x) => { console.log((c ? '  PASS  ' : '  FAIL  ') + l + (x !== undefined ? '   ' + x : '')); if (!c) fails++; };

/* ---- build the test image ---------------------------------------------- */
const W = 120, H = 120, CX = 60, CY = 60;
const img = new Uint8ClampedArray(W * H * 4);
for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
  const i = (y * W + x) * 4, r = Math.hypot(x - CX, y - CY);
  let col = [0, 0, 0];                                  // black background
  if (r <= 8)       col = [0, 0, 0];                    // BLACK INSIDE the art
  else if (r <= 25) col = [220, 30, 30];                // solid red artwork
  else if (r <= 40) { const t = 1 - (r - 25) / 15; col = [Math.round(220*t), Math.round(30*t), Math.round(30*t)]; } // glow over black
  img[i] = col[0]; img[i+1] = col[1]; img[i+2] = col[2]; img[i+3] = 255;
}
const at = (x, y) => (y * W + x) * 4;
const glowX = CX + 32;                                   // r = 32, mid-glow
const beforeGlowR = img[at(glowX, CY)];

const out = bthRemoveBg(img, W, H, 0.04, 0.60);
const d = out.data;

ok('background colour read as black', out.bg.join(',') === '0,0,0', out.bg.join(','));
ok('corner is fully transparent', d[at(2, 2) + 3] === 0, d[at(2, 2) + 3]);
ok('edge midpoint is fully transparent', d[at(W - 2, CY) + 3] === 0, d[at(W - 2, CY) + 3]);
ok('solid artwork stays fully opaque', d[at(CX + 15, CY) + 3] === 255, d[at(CX + 15, CY) + 3]);

/* the one that matters: the counter of a B is background too. Asking for a
   colour to go and getting most of it is the failure this exists to prevent. */
ok('BACKGROUND ENCLOSED BY ARTWORK IS CLEARED', d[at(CX, CY) + 3] === 0, d[at(CX, CY) + 3]);

/* the glow becomes partial alpha rather than being cut off */
const ga = d[at(glowX, CY) + 3];
ok('glow is partly transparent, not cut', ga > 0 && ga < 255, ga);

/* un-composite: the stored colour was darkened by the black behind it */
const afterGlowR = d[at(glowX, CY)];
ok('glow colour is recovered, not left muddy', afterGlowR > beforeGlowR + 20,
   'was ' + beforeGlowR + ', now ' + afterGlowR);
ok('  ...and comes back at full strength', afterGlowR >= 200, afterGlowR);

/* alpha should fall as you move out through the glow */
const a1 = d[at(CX + 27, CY) + 3], a2 = d[at(CX + 34, CY) + 3];
ok('alpha falls off outward through the glow', a1 > a2, a1 + ' -> ' + a2);

/* the original must not be touched */
ok('the source image is left alone', img[at(2, 2) + 3] === 255);

/* solid artwork is held opaque by `keep` alone now, with no fill to stop at
   its edge - so that gate is doing real work and is worth pinning down */
const low = bthRemoveBg(img, W, H, 0.04, 0.20).data;
ok('a LOW threshold keeps more as artwork', low[at(CX + 15, CY) + 3] === 255, low[at(CX + 15, CY) + 3]);
ok('  ...so a glow below it stays solid too', low[at(glowX, CY) + 3] === 255, low[at(glowX, CY) + 3]);
const high = bthRemoveBg(img, W, H, 0.04, 0.95).data;
ok('a HIGH threshold treats more as background', high[at(CX + 15, CY) + 3] < 255, high[at(CX + 15, CY) + 3]);

/* a picture with no flat border should lose almost nothing */
const busy = new Uint8ClampedArray(W * H * 4);
for (let p = 0; p < W * H; p++) {
  busy[p*4] = (p * 37) % 256; busy[p*4+1] = (p * 91) % 256; busy[p*4+2] = (p * 13) % 256; busy[p*4+3] = 255;
}
const b = bthRemoveBg(busy, W, H, 0.04, 0.60).data;
let cleared = 0;
for (let p = 0; p < W * H; p++) if (b[p*4+3] === 0) cleared++;
ok('a busy image is left almost entirely alone', cleared < W * H * 0.05, cleared + ' of ' + (W*H) + ' px cleared');

/* ---- naming the background yourself --------------------------------------
   A picture that runs edge to edge gives the border reader nothing to go on:
   a black-to-white fade has black down one side and white down the other, and
   whichever wins becomes the background while the other becomes the ink. That
   is the difference between dots that ARE the print and dots that are the hole
   in it, so it has to be sayable outright. */
const ramp = new Uint8ClampedArray(W * H * 4);
for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
  const i = (y * W + x) * 4, v = Math.round(255 * x / (W - 1));
  ramp[i] = ramp[i+1] = ramp[i+2] = v; ramp[i+3] = 255;
}
const dark = at(4, CY), light = at(W - 5, CY);

const bgWhite = bthRemoveBg(ramp, W, H, 0.04, 0.95, [255, 255, 255]).data;
ok('background white: the white end clears',  bgWhite[light + 3] === 0,   bgWhite[light + 3]);
ok('  ...and the black end is the ink',       bgWhite[dark + 3] > 200,    bgWhite[dark + 3]);

const bgBlack = bthRemoveBg(ramp, W, H, 0.04, 0.95, [0, 0, 0]).data;
ok('background black: the black end clears',  bgBlack[dark + 3] === 0,    bgBlack[dark + 3]);
ok('  ...and the white end is the ink',       bgBlack[light + 3] > 200,   bgBlack[light + 3]);
ok('the two are opposites, as they should be',
   (bgWhite[dark + 3] > 200) && (bgBlack[dark + 3] === 0));

console.log(fails ? `\n${fails} FAILED` : '\nall passed');
process.exit(fails ? 1 : 0);
