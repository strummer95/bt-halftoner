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

/* the one that matters: black enclosed by artwork is not reachable from the
   border, so it is never visited and keeps its alpha */
ok('BLACK INSIDE THE ART STAYS SOLID', d[at(CX, CY) + 3] === 255, d[at(CX, CY) + 3]);
ok('  ...and is still black', d[at(CX, CY)] === 0 && d[at(CX, CY) + 1] === 0);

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

/* a picture with no flat border should lose almost nothing */
const busy = new Uint8ClampedArray(W * H * 4);
for (let p = 0; p < W * H; p++) {
  busy[p*4] = (p * 37) % 256; busy[p*4+1] = (p * 91) % 256; busy[p*4+2] = (p * 13) % 256; busy[p*4+3] = 255;
}
const b = bthRemoveBg(busy, W, H, 0.04, 0.60).data;
let cleared = 0;
for (let p = 0; p < W * H; p++) if (b[p*4+3] === 0) cleared++;
ok('a busy image is left almost entirely alone', cleared < W * H * 0.05, cleared + ' of ' + (W*H) + ' px cleared');

/* ---- "Also clear inside letters" -----------------------------------------
   The counter of a B or a D is background trapped by the letter around it.
   Connectivity protects it by design; this option is for art where that
   trapped dark is the shirt showing through, not part of the design. */
const all = bthRemoveBg(img, W, H, 0.04, 0.60, true).data;
ok('with the option on, enclosed background clears', all[at(CX, CY) + 3] === 0, all[at(CX, CY) + 3]);
ok('  ...and solid artwork is still left alone', all[at(CX + 15, CY) + 3] === 255, all[at(CX + 15, CY) + 3]);
ok('  ...and the glow still fades', all[at(glowX, CY) + 3] > 0 && all[at(glowX, CY) + 3] < 255, all[at(glowX, CY) + 3]);
ok('  ...and its colour is still recovered', all[at(glowX, CY)] >= 200, all[at(glowX, CY)]);
ok('off by default: the same pixel survives', d[at(CX, CY) + 3] === 255, d[at(CX, CY) + 3]);

console.log(fails ? `\n${fails} FAILED` : '\nall passed');
process.exit(fails ? 1 : 0);
