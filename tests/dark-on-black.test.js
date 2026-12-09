/**
 * A dark colour on a black background is not background.
 *
 *     node tests/dark-on-black.test.js
 *
 * Lifted out of includes/halftoner.php. No browser.
 *
 * The case, Dec 2026. Dillon ran a "Merry Christmas" design: gold star,
 * white script, on a flat black background. The lit faces of the star came
 * out solid; the shaded faces broke into half-coverage orange dots, with a
 * hard edge between them that is nowhere in the artwork. He read it as the
 * halftoner missing part of the design.
 *
 * It is not the halftoner. The shaded gold measures rgb(130, 74, 4), whose
 * max-channel distance from black is 0.51 - under the 0.60 default for
 * "Artwork starts at". So background removal put it in the ramp, gave it
 * alpha 0.51, and un-composited it to rgb(255, 145, 8), which is why the
 * dots are BRIGHTER than the gold around them. Then the halftone did what
 * 51% alpha asks for: dots at 51% coverage.
 *
 * Same shape as the doves' feathers in the church design (see CLAUDE.md).
 * The control is right, the direction is down, and the tool never said so -
 * which is what bthRampShare() is for.
 */
const fs = require('fs'), path = require('path');
const src = fs.readFileSync(path.join(__dirname, '../bt-halftoner/includes/halftoner.php'), 'utf8');

let code = '';
for (const name of ['bthBgColour', 'bthDiff', 'bthRemoveBg', 'bthRampShare']) {
  const m = src.match(new RegExp('\\n  function ' + name + '\\([^)]*\\) \\{[\\s\\S]*?\\n  \\}\\n'));
  if (!m) { console.error('could not lift ' + name + '() out of halftoner.php'); process.exit(1); }
  code += m[0];
}
eval(code.replace(/^  /gm, ''));

let fails = 0;
const ok = (l, c, x) => { console.log((c ? '  PASS  ' : '  FAIL  ') + l + (x !== undefined ? '   ' + x : '')); if (!c) fails++; };

/* Measured off Dillon's screenshot, both from the ORIGINAL pane. */
const SHADED = [130, 74, 4];    // the face that broke into dots
const LIT    = [249, 222, 136]; // the face that stayed solid
const BLACK  = [0, 0, 0];

/* ---- the two faces, side by side on black ------------------------------ */
const W = 60, H = 40;
const img = new Uint8ClampedArray(W * H * 4);
for (let y = 0; y < H; y++) {
  for (let x = 0; x < W; x++) {
    const i = (y * W + x) * 4;
    /* a 2px black border so the edge-read finds black, star across the middle */
    const star = y > 2 && y < H - 3 && x > 2 && x < W - 3;
    const c = !star ? BLACK : (x < W / 2 ? SHADED : LIT);
    img[i] = c[0]; img[i + 1] = c[1]; img[i + 2] = c[2]; img[i + 3] = 255;
  }
}
const alphaAt = (d, x, y) => d[(y * W + x) * 4 + 3];
const rgbAt   = (d, x, y) => [d[(y*W+x)*4], d[(y*W+x)*4+1], d[(y*W+x)*4+2]];

/* ---- the distances, which are the whole story -------------------------- */
const dist = c => Math.max(Math.abs(c[0]), Math.abs(c[1]), Math.abs(c[2])) / 255;
ok('shaded gold sits 0.51 from black', Math.abs(dist(SHADED) - 0.51) < 0.01, dist(SHADED).toFixed(2));
ok('lit gold sits 0.98 from black',    Math.abs(dist(LIT) - 0.98) < 0.01, dist(LIT).toFixed(2));

/* ---- at the 60% default: half the star dissolves ----------------------- */
let r = bthRemoveBg(img, W, H, 0.04, 0.60, BLACK);
ok('background is gone', alphaAt(r.data, 0, 0) === 0);
ok('lit face stays fully solid', alphaAt(r.data, W - 6, 20) === 255);
ok('shaded face is made part-transparent  <-- what Dillon saw',
   alphaAt(r.data, 10, 20) === 130, alphaAt(r.data, 10, 20));
ok('...which is 51% alpha, so it halftones at 51% coverage',
   Math.abs(alphaAt(r.data, 10, 20) / 255 - 0.51) < 0.01);
/* Un-compositing divides by alpha, so the dots come out BRIGHTER than the
   solid gold beside them. That is the giveaway in the screenshot. */
const lifted = rgbAt(r.data, 10, 20);
ok('and un-compositing brightens it to near-orange',
   lifted[0] >= 250 && lifted[1] > 130 && lifted[1] < 160,
   'rgb(' + lifted.join(', ') + ')');
ok('the dots end up brighter than the solid face next to them',
   lifted[0] > SHADED[0] && lifted[1] > SHADED[1]);

/* ---- lower the control and the star is whole --------------------------- */
r = bthRemoveBg(img, W, H, 0.04, 0.50, BLACK);
ok('at "Artwork starts at" 50% the shaded face is solid again  <-- the fix',
   alphaAt(r.data, 10, 20) === 255, alphaAt(r.data, 10, 20));
ok('the lit face is unaffected by the change', alphaAt(r.data, W - 6, 20) === 255);
ok('the background still goes', alphaAt(r.data, 0, 0) === 0);
ok('and the colour is left alone when nothing is un-composited',
   rgbAt(r.data, 10, 20).join() === SHADED.join(), rgbAt(r.data, 10, 20).join());

/* ---- the share, which is what the status line reports ------------------ */
const at60 = bthRemoveBg(img, W, H, 0.04, 0.60, BLACK);
const at50 = bthRemoveBg(img, W, H, 0.04, 0.50, BLACK);
const s60 = bthRampShare(img, at60.data), s50 = bthRampShare(img, at50.data);
ok('at 60% it reports about half the art softened', s60 > 0.45 && s60 < 0.55, s60.toFixed(3));
ok('at 50% it reports none', s50 === 0, s50.toFixed(3));
ok('that clears the 3% bar the status line uses', s60 > 0.03);
/* A file with its own soft alpha must not be counted: only alpha that removal
   LOWERED is the ramp. */
const soft = new Uint8ClampedArray(img);
for (let i = 3; i < soft.length; i += 4) if (soft[i] === 255) soft[i] = 128;
const rs = bthRemoveBg(soft, W, H, 0.04, 0.50, BLACK);
ok("a file's own soft alpha is not blamed on removal",
   bthRampShare(soft, rs.data) === 0, bthRampShare(soft, rs.data).toFixed(3));

/* ---- the status line actually carries it ------------------------------- */
/* The sentence is built across several lines, so check its parts. */
ok('report() names the share', /Background removal made ' \+ Math\.round\(it\.ramp/.test(src));
ok('and says part-transparent prints as dots',
   /% of the art part-transparent, and part-transparent prints as dots\./.test(src));
ok('and says which way to move the control', /LOWER "Artwork starts at"/.test(src));
ok('it.ramp is set on both paths of bthApplyBg',
   (src.match(/it\.ramp = /g) || []).length === 2,
   (src.match(/it\.ramp = /g) || []).length);

console.log(fails ? '\n' + fails + ' FAILED' : '\nall passed');
process.exit(fails ? 1 : 0);
