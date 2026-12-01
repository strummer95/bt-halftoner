/**
 * Changing a background setting must re-halftone.
 *
 *     node tests/stale-output.test.js
 *
 * The bug: the halftone result is cached on `it.outKey`, and that key was
 * JSON.stringify(S()) - the halftone settings only. Turning "Remove background
 * first" on changes the PIXELS, not the settings, so the key did not move and
 * the cached result from the pre-removal pixels was reused. On screen the
 * background simply did not come off. exportItem() shares the key, so a
 * downloaded PNG could have carried the background with it too.
 *
 * It hid for a while because the ORIGINAL pane used to draw the bg-removed
 * pixels: something visibly changed, just not the side that mattered. Once the
 * original pane became the raw file (0.5.2) it was in plain sight.
 */
const fs = require('fs'), path = require('path');
const file = path.join(__dirname, '../bt-halftoner/includes/halftoner.php');
const src = fs.readFileSync(file, 'utf8');

let code = '';
for (const name of ['bthBgColour', 'bthDiff', 'bthRemoveBg']) {
  const m = src.match(new RegExp('\\n  function ' + name + '\\([^)]*\\) \\{[\\s\\S]*?\\n  \\}\\n'));
  if (!m) { console.error('could not lift ' + name); process.exit(1); }
  code += m[0];
}
eval(code.replace(/^  /gm, ''));

// the real engine, brace-matched out of htEngine()
const start = src.indexOf('function htEngine');
let depth = 0, i = src.indexOf('{', start), end = i;
for (;; end++) { if (src[end] === '{') depth++; else if (src[end] === '}') { depth--; if (!depth) break; } }
let onmessage = null, postMessage = () => {};
eval(src.slice(start, end + 1));
htEngine();
const halftone = (d, w, h, s) => { let r; postMessage = m => { if (m.data) r = m; };
  onmessage({ data: { src: d.buffer, w, h, s, id: 1 } }); return r; };

let fails = 0;
const ok = (l, c, x) => { console.log((c ? '  PASS  ' : '  FAIL  ') + l + (x !== undefined ? '   ' + x : '')); if (!c) fails++; };

/* ---- art on a flat black background, the way his files arrive ----------- */
const W = 160, H = 160;
const art = new Uint8ClampedArray(W * H * 4);
for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
  const p = (y * W + x) * 4, r = Math.hypot(x - 80, y - 80);
  const c = r <= 40 ? [245, 245, 245] : [0, 0, 0];     // white blob on black
  art[p] = c[0]; art[p+1] = c[1]; art[p+2] = c[2]; art[p+3] = 255;
}
const S = { lpi: 25, angle: 22.5, minDotMm: 0.8, minGapMm: 0.6, solid: 0.97, dpi: 192, scale: 2 };
const corner = (d, w) => d[(5 * w + 5) * 4 + 3];       // alpha at a background pixel

/* ---- the pipeline itself ------------------------------------------------ */
const raw = halftone(Uint8ClampedArray.from(art), W, H, S);
ok('with no removal, the black background is still ink after halftoning',
   corner(new Uint8ClampedArray(raw.data), raw.w) === 255);

const cleaned = bthRemoveBg(art, W, H, 0.04, 0.60, [0, 0, 0]).data;
ok('removal clears the background', cleaned[(5 * W + 5) * 4 + 3] === 0);
ok('removal keeps the artwork', cleaned[(80 * W + 80) * 4 + 3] === 255);

const done = halftone(Uint8ClampedArray.from(cleaned), W, H, S);
ok('halftoning the cleaned pixels leaves the background transparent',
   corner(new Uint8ClampedArray(done.data), done.w) === 0,
   'alpha=' + corner(new Uint8ClampedArray(done.data), done.w));
ok('...and the two outputs really do differ',
   Buffer.compare(Buffer.from(new Uint8ClampedArray(raw.data)),
                  Buffer.from(new Uint8ClampedArray(done.data))) !== 0);

/* ---- the cache, which is what actually broke ---------------------------- */
// Reproduce both key formulas and run the same sequence through each.
const settingsKey = (s) => JSON.stringify(s);
const oldKey = (srcKey, s) => settingsKey(s);
const newKey = (srcKey, s) => srcKey + '|' + settingsKey(s);

// The sequence Dillon performs: drop the file, then tick Remove background.
const sequence = (keyOf) => {
  let out = null, outKey = null, runs = 0;
  const step = (srcKey, pixels) => {
    const k = keyOf(srcKey, S);
    if (out && outKey === k) return out;
    runs++; out = halftone(Uint8ClampedArray.from(pixels), W, H, S); outKey = k; return out;
  };
  step('raw', art);                                 // file dropped, removal off
  const after = step('bg:4:60:#000000', cleaned);   // Remove background ticked
  return { runs, bgGone: corner(new Uint8ClampedArray(after.data), after.w) === 0 };
};

const before = sequence(oldKey);
ok('THE BUG - the old key halftoned only once, reusing the stale result', before.runs === 1);
ok('THE BUG - so the background was still there on the halftoned side', before.bgGone === false);

const fixed = sequence(newKey);
ok('the new key halftones again when the pixels change', fixed.runs === 2);
ok('the new key leaves the background gone on the halftoned side', fixed.bgGone === true);

/* ---- and the source must key both cache sites off it ------------------- */
const sites = src.match(/outKey (?:===|!==) key/g) || [];
ok('both cache sites were found', sites.length === 2, sites.length + ' sites');
const keyLines = src.match(/key = .*JSON\.stringify\(s\)/g) || [];
ok('every cache key includes the source key', keyLines.length === 2 &&
   keyLines.every(l => /srcKey/.test(l)), keyLines.join(' | '));
ok('bthApplyBg stamps srcKey on both paths',
   (src.match(/it\.srcKey = /g) || []).length === 2);

console.log(fails ? '\n' + fails + ' FAILED' : '\nall passed');
process.exit(fails ? 1 : 0);
