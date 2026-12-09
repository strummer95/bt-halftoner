/**
 * The dots vary in size, and the readout must say by how much.
 *
 *     node tests/dot-range.test.js
 *
 * Dillon, Dec 2026: "i was pciture the dots maybe varying in size too .... to
 * get a better fade out effect, and notice this may not do that". They do vary
 * - but nothing on screen said the range, and the range is the fade.
 *
 * bthDotRange() lives outside htEngine() because the engine is stringified
 * into a Web Worker and cannot be called from the page. That means its cell
 * maths is a SECOND COPY of the engine's, so this test runs the real engine
 * and checks the prediction against what actually comes out of it.
 */
const fs = require('fs'), path = require('path');
const file = path.join(__dirname, '../bt-halftoner/includes/halftoner.php');
const src = fs.readFileSync(file, 'utf8');

let code = '';
for (const name of ['bthCovFor', 'bthDotRange', 'bthRangeText']) {
  const m = src.match(new RegExp('\\n  function ' + name + '\\([^)]*\\) \\{[\\s\\S]*?\\n  \\}\\n'));
  if (!m) { console.error('could not lift ' + name + ' - is it in halftoner.php at two-space indent?'); process.exit(1); }
  code += m[0];
}
eval(code.replace(/^  /gm, ''));

// the real engine, brace-matched out of htEngine()
const start = src.indexOf('function htEngine');
let depth = 0, end = src.indexOf('{', start);
for (;; end++) { if (src[end] === '{') depth++; else if (src[end] === '}') { depth--; if (!depth) break; } }
let onmessage = null, postMessage = () => {};
eval(src.slice(start, end + 1));
htEngine();

let fails = 0;
const ok = (l, c, x) => { console.log((c ? '  PASS  ' : '  FAIL  ') + l + (x !== undefined ? '   ' + x : '')); if (!c) fails++; };

/* A flat patch of one opacity, run through the real engine. Returns the ink
   coverage and the widest horizontal run of ink, in mm of printed output. */
function patch(op, s) {
  const W = 300, H = 300;
  const d = new Uint8ClampedArray(W * H * 4);
  for (let i = 0; i < W * H; i++) { d[i * 4] = 255; d[i * 4 + 3] = Math.round(op * 255); }
  let r;
  postMessage = m => { if (m.data) r = m; };
  onmessage({ data: { src: d.buffer, w: W, h: H, s: s, id: 1 } });
  const out = new Uint8ClampedArray(r.data), ow = r.w, oh = r.h;
  let inked = 0, widest = 0;
  for (let y = 0; y < oh; y++) {
    let run = 0;
    for (let x = 0; x < ow; x++) {
      if (out[(y * ow + x) * 4 + 3]) { inked++; if (++run > widest) widest = run; } else run = 0;
    }
  }
  const pxPerMm = s.dpi * s.scale / 25.4;
  return { cover: inked / (ow * oh), widestMm: widest / pxPerMm };
}

const defaults = { lpi: 15, angle: 22.5, minDotMm: 0.8, minGapMm: 0.6, solid: 0.97, dpi: 300, scale: 2 };

/* ---- 1. the dots really do change size --------------------------------- */
const small = patch(0.10, defaults), mid = patch(0.45, defaults);
ok('a 10% area prints dots', small.cover > 0.03 && small.cover < 0.2, small.cover.toFixed(3));
ok('a 45% area prints more ink than a 10% one', mid.cover > small.cover * 2.5,
   small.cover.toFixed(3) + ' -> ' + mid.cover.toFixed(3));
ok('and its dots are WIDER, not just more of them', mid.widestMm > small.widestMm + 0.2,
   small.widestMm.toFixed(2) + ' mm -> ' + mid.widestMm.toFixed(2) + ' mm');

/* ---- 2. the smallest dot is the one asked for -------------------------- */
const d = bthDotRange(defaults);
ok('predicted smallest dot is the setting', Math.abs(d.minMm - 0.8) < 0.01, d.minMm.toFixed(3) + ' mm');
ok('the engine prints it that wide at the faint end', Math.abs(small.widestMm - 0.8) < 0.12,
   small.widestMm.toFixed(2) + ' mm');

/* ---- 3. the solid ceiling is where the prediction says ----------------- */
ok('defaults predict a solid ceiling under 100%', d.solidAt > 0.5 && d.solidAt < 0.97,
   Math.round(d.solidAt * 100) + '%');
for (const s of [defaults,
                 { ...defaults, lpi: 20 },
                 { ...defaults, lpi: 12, minGapMm: 0.8 },
                 { ...defaults, lpi: 30, minDotMm: 0.5, minGapMm: 0.4 }]) {
  const p = bthDotRange(s), at = p.solidAt;
  const below = patch(Math.max(0.02, at - 0.06), s), above = patch(Math.min(0.999, at + 0.06), s);
  const tag = 'LPI ' + s.lpi + ' dot ' + s.minDotMm + ' gap ' + s.minGapMm;
  ok(tag + ': just under the handover is dots, not solid', below.cover < 0.95, below.cover.toFixed(3));
  /* 0.6.0: crossing it is no longer a cliff to flat solid. The dots merge and
     holes take over, so the ink still tracks the opacity either side of it. */
  ok(tag + ': crossing it does NOT jump to solid', above.cover < 0.97, above.cover.toFixed(3));
  ok(tag + ': ink still tracks opacity across the handover',
     Math.abs(above.cover - Math.min(0.999, at + 0.06)) < 0.05,
     'opacity ' + Math.round(Math.min(0.999, at + 0.06) * 100) + '% -> ink ' + (above.cover * 100).toFixed(1) + '%');
}

/* ---- 3b. and the shadow end keeps going, instead of cliffing ----------- */
for (const s of [defaults, { ...defaults, lpi: 12 }]) {
  const a90 = patch(0.90, s), a95 = patch(0.95, s), a99 = patch(0.99, s);
  ok('LPI ' + s.lpi + ': 90% opacity is not printed as solid', a90.cover < 0.95,
     (a90.cover * 100).toFixed(1) + '%');
  ok('LPI ' + s.lpi + ': 90 -> 95 -> 99% still climbs',
     a90.cover < a95.cover && a95.cover < a99.cover,
     [a90, a95, a99].map(v => (v.cover * 100).toFixed(1) + '%').join(' -> '));
}

/* ---- 4. the widest growing dot matches the engine ---------------------- */
/* Measured just under the ceiling. Above half coverage neighbouring dots
   touch and runs merge, so only compare where a dot still stands alone. */
for (const s of [{ ...defaults, lpi: 12, minGapMm: 1.2 }, { ...defaults, lpi: 10, minGapMm: 1.4 }]) {
  const p = bthDotRange(s);
  const m = patch(Math.max(0.02, p.solidAt - 0.03), s);
  ok('LPI ' + s.lpi + ' gap ' + s.minGapMm + ': widest growing dot is about as predicted',
     Math.abs(m.widestMm - p.maxMm) < 0.25,
     'predicted ' + p.maxMm.toFixed(2) + ' mm, engine ' + m.widestMm.toFixed(2) + ' mm');
}

/* ---- 5. the counterintuitive bit the hint exists to say ---------------- */
const lo = bthDotRange({ ...defaults, lpi: 12 }), hi = bthDotRange({ ...defaults, lpi: 20 });
ok('a LOWER LPI gives a WIDER spread of dot sizes',
   (lo.maxMm - lo.minMm) > (hi.maxMm - hi.minMm),
   '12 LPI ' + (lo.maxMm - lo.minMm).toFixed(2) + ' mm vs 20 LPI ' + (hi.maxMm - hi.minMm).toFixed(2) + ' mm');
ok('a lower LPI also holds dots to a higher opacity', lo.solidAt > hi.solidAt,
   Math.round(lo.solidAt * 100) + '% vs ' + Math.round(hi.solidAt * 100) + '%');

/* ---- 6. "Solid above" can bite before the gap rule does ---------------- */
const forced = bthDotRange({ ...defaults, lpi: 12, solid: 0.5 });
ok('a low "Solid above" becomes the ceiling', Math.abs(forced.solidAt - 0.5) < 1e-9,
   Math.round(forced.solidAt * 100) + '%');

/* ---- 7. no room to grow is said in words, not shown as a range --------- */
const stuck = bthRangeText({ ...defaults, lpi: 40, minDotMm: 1.2, minGapMm: 0.6 });
ok('a setting with no growing range says so', /never grow/.test(stuck), stuck);
ok('and a normal setting quotes the range, the handover and the holes',
   /grow 0\.80 mm to \d\.\d\d mm\. Above \d+% they merge, and 0\.60 mm holes thin out to solid\./
     .test(bthRangeText(defaults)),
   bthRangeText(defaults));

/* ---- 8. both readouts use it ------------------------------------------- */
ok('the LPI hint shows the range', /lpiH'\)\.textContent[\s\S]{0,200}bthRangeText\(S\(\)\)/.test(src));
ok('the status line shows the range', /t \+= ' · ' \+ bthRangeText\(s\)/.test(src));

console.log(fails ? '\n' + fails + ' failed' : '\nall passed');
process.exit(fails ? 1 : 0);
