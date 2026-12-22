<?php
/**
 * BT Halftoner — the [bt_halftoner] tool.
 *
 * Shown in the employee portal under Other > Halftoner (BT Portal renders the tab
 * whenever this shortcode exists), and usable on any other page by staff.
 *
 * Turns the see-through parts of a DTF design into printed dots, the way a
 * screen print does it.
 *
 * Why: DTF lays white underbase under every inked pixel, so a pixel at 50%
 * opacity does not blend into the shirt, it prints as a paler colour on top
 * of white (50% red on a black shirt comes out pink). The usual "halftone"
 * tools fix that backwards: they keep the design solid and punch holes in it.
 * This does the opposite. Solid stays solid; anything partly transparent
 * becomes round dots of full-strength ink whose AREA matches the original
 * opacity (40% opaque -> dots covering 40% of the cell), shrinking and
 * spreading out until the fade is just shirt.
 *
 * Output guarantee: every pixel is alpha 0 or alpha 255. Nothing partial. The
 * dot keeps the pixel's own colour un-premultiplied, so a faded red becomes
 * dots of real red, not pink.
 *
 * Everything runs in the browser (a Web Worker, so a 16" design does not
 * freeze the tab). No upload, no REST route, no table, nothing stored.
 *
 * Coverage: a round dot centred in a square cell covers pi*r^2 until r = 0.5,
 * then gets clipped by its neighbours, and only reaches 100% at r = sqrt(0.5).
 * radiusFor() inverts that numerically so the ink area is linear in opacity.
 */
if (!defined('ABSPATH')) exit;

add_shortcode('bt_halftoner', 'bth_shortcode');

/**
 * Who may see the tool. Inside the portal that is the portal's own login; on
 * any other page, a signed-in WordPress user who can edit posts. Nothing here
 * is secret (it all runs in the browser), this just keeps it off public pages.
 */
function bth_user_can_use() {
    if ( function_exists('btp_user_can_access') && btp_user_can_access() ) return true;
    return is_user_logged_in() && current_user_can('edit_posts');
}

function bth_shortcode() {
    if ( ! bth_user_can_use() ) return '';
    ob_start();
    ?>
<div id="bth-halftoner">
<style>
#bth-halftoner{--ht-navy:#27267e;--ht-pink:#e535ab;--ht-line:#d9dce6;--ht-mute:#5a6380;font-family:Barlow,system-ui,sans-serif;font-size:15px;color:#1d2033;display:flex;gap:12px;padding:12px;box-sizing:border-box;align-items:flex-start}
#bth-halftoner *{box-sizing:border-box}
#bth-halftoner .ht-side{width:280px;flex:none;background:#fff;border:1px solid var(--ht-line);border-radius:8px;padding:12px}
#bth-halftoner .ht-side h2{font-family:Oswald,sans-serif;font-size:20px;color:var(--ht-navy);margin:0 0 2px;text-transform:uppercase;letter-spacing:.5px}
#bth-halftoner .ht-sub{color:var(--ht-mute);font-size:13px;margin:0 0 6px;line-height:1.35}
#bth-halftoner label{display:block;margin:10px 0 2px;font-family:Oswald,sans-serif;font-size:13px;text-transform:uppercase;letter-spacing:.4px;color:var(--ht-navy)}
#bth-halftoner .ht-row{display:flex;gap:8px;align-items:center}
#bth-halftoner .ht-row input[type=range]{flex:1;accent-color:var(--ht-pink)}
#bth-halftoner .ht-val{width:48px;text-align:right;font-variant-numeric:tabular-nums;font-size:14px}
#bth-halftoner .ht-hint{font-size:13px;color:var(--ht-mute);line-height:1.3}
#bth-halftoner input[type=number],#bth-halftoner select{width:100%;padding:5px 8px;border:1px solid var(--ht-line);border-radius:6px;font-size:14px;background:#fff}
#bth-halftoner .ht-btns{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px}
#bth-halftoner button{font-family:Oswald,sans-serif;text-transform:uppercase;letter-spacing:.4px;font-size:14px;border-radius:6px;padding:7px 12px;cursor:pointer;border:1px solid var(--ht-navy);background:#fff;color:var(--ht-navy)}
#bth-halftoner button.ht-pri{background:var(--ht-pink);border-color:var(--ht-pink);color:#fff}
#bth-halftoner button:disabled{opacity:.4;cursor:default}
#bth-halftoner .ht-main{flex:1;min-width:0;display:flex;flex-direction:column;gap:8px}
#bth-halftoner .ht-drop{border:2px dashed var(--ht-line);border-radius:8px;background:#fff;padding:14px;text-align:center;color:var(--ht-mute);cursor:pointer;font-size:15px}
#bth-halftoner .ht-drop.over{border-color:var(--ht-pink);color:var(--ht-navy)}
#bth-halftoner .ht-files{display:flex;flex-wrap:wrap;gap:6px}
#bth-halftoner .ht-chip{border:1px solid var(--ht-line);background:#fff;border-radius:6px;padding:3px 8px;font-size:13px;cursor:pointer;display:flex;gap:6px;align-items:center}
#bth-halftoner .ht-chip.on{border-color:var(--ht-navy);background:#e9e9f6}
#bth-halftoner .ht-chip b{font-weight:400;color:var(--ht-mute)}
#bth-halftoner .ht-status{font-size:13px;color:var(--ht-mute);min-height:17px}
#bth-halftoner .ht-panes{display:flex;gap:10px}
#bth-halftoner .ht-pane{flex:1;min-width:0}
#bth-halftoner .ht-pane h3{margin:0 0 4px;font-family:Oswald,sans-serif;font-size:13px;text-transform:uppercase;letter-spacing:.4px;color:var(--ht-navy);font-weight:500}
#bth-halftoner .ht-stage{position:relative;height:calc(100vh - 290px);min-height:320px;overflow:auto;border:1px solid var(--ht-line);border-radius:8px;background:repeating-conic-gradient(#e4e6ee 0 25%,#eef0f5 0 50%) 0 0/16px 16px}
#bth-halftoner .ht-shirts{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
#bth-halftoner .ht-shl{font-family:Oswald,sans-serif;font-size:13px;text-transform:uppercase;letter-spacing:.4px;color:var(--ht-navy);margin-right:2px}
#bth-halftoner .ht-sw{width:26px;height:26px;border-radius:50%;border:2px solid #fff;box-shadow:0 0 0 1px var(--ht-line);cursor:pointer;display:inline-block;vertical-align:middle;margin-right:4px;padding:0}
#bth-halftoner .ht-sw.on{box-shadow:0 0 0 2px var(--ht-pink)}
#bth-halftoner .ht-sw.none{background-color:#fff;background-image:linear-gradient(45deg,#c9ccd4 25%,transparent 25%,transparent 75%,#c9ccd4 75%),linear-gradient(45deg,#c9ccd4 25%,transparent 25%,transparent 75%,#c9ccd4 75%);background-size:10px 10px;background-position:0 0,5px 5px}
#bth-halftoner .ht-custom{display:inline-flex;align-items:center;gap:4px;margin:0 6px 0 0;font-family:inherit;font-size:13px;text-transform:none;letter-spacing:0;color:var(--ht-mute);cursor:pointer}
#bth-halftoner .ht-custom input{width:26px;height:26px;border:0;padding:0;background:none;cursor:pointer}
#bth-halftoner .ht-loupe{position:absolute;width:240px;height:240px;border-radius:50%;border:3px solid var(--ht-pink);box-shadow:0 4px 16px rgba(0,0,0,.35);pointer-events:none;display:none;z-index:5}
#bth-halftoner .ht-stage canvas{display:block}
@media (max-width:900px){#bth-halftoner{flex-direction:column}#bth-halftoner .ht-side{width:100%}#bth-halftoner .ht-panes{flex-direction:column}#bth-halftoner .ht-stage{height:60vh}}
</style>

<div class="ht-side">
  <h2>Halftoner</h2>
  <p class="ht-sub">Fades become solid ink dots that shrink into the garment. Solid stays solid. The file comes out 100% or 0% opacity only, so nothing prints pink over the white.</p>

  <label><input id="bth-bgon" type="checkbox"> Remove background first</label>
  <div class="ht-hint">For art that arrives on a flat background (an AI render on black, a JPG). Nothing to dot until the background is gone.</div>

  <div id="bth-bgbox" style="display:none">
    <label>Background color</label>
    <div class="ht-row">
      <input id="bth-bgcol" type="color" value="#000000" style="flex:none;width:44px;height:30px;padding:2px">
      <button type="button" id="bth-bgauto" style="flex:none">Auto</button>
      <span class="ht-val" id="bth-bgcolV" style="flex:1"></span>
    </div>
    <div class="ht-hint">Whichever color this is becomes transparent; everything else is the ink. On a black-to-white fade, set it to white for black dots, or black for white dots.</div>

    <label>Background tolerance</label>
    <div class="ht-row"><input id="bth-bgtol" type="range" min="0" max="30" step="1" value="4"><span class="ht-val" id="bth-bgtolV"></span></div>
    <div class="ht-hint">Raise it if a haze of the old background is left behind.</div>

    <label>Artwork starts at</label>
    <div class="ht-row"><input id="bth-bgkeep" type="range" min="10" max="95" step="1" value="60"><span class="ht-val" id="bth-bgkeepV"></span></div>
    <div class="ht-hint" id="bth-bgH">Anything at least this far from the background color counts as artwork and is left solid. Raise it if a glow is still coming out solid; lower it if your artwork is breaking up into dots.</div>
  </div>

  <label>Lines per inch</label>
  <div class="ht-row"><input id="bth-lpi" type="range" min="8" max="60" step="1" value="15"><span class="ht-val" id="bth-lpiV"></span></div>
  <div class="ht-hint" id="bth-lpiH">Lower = bigger, further-apart dots.</div>

  <label>Dot angle</label>
  <div class="ht-row"><input id="bth-angle" type="range" min="0" max="90" step="0.5" value="22.5"><span class="ht-val" id="bth-angleV"></span></div>

  <label>Smallest dot</label>
  <div class="ht-row"><input id="bth-min" type="range" min="0.2" max="2" step="0.05" value="0.8"><span class="ht-val" id="bth-minV"></span></div>
  <div class="ht-hint">Real size on the print. No dot is smaller than this; fainter areas get fewer of them instead. Too small and the powder will not stick.</div>

  <label>Smallest gap</label>
  <div class="ht-row"><input id="bth-gap" type="range" min="0" max="2" step="0.05" value="0.6"><span class="ht-val" id="bth-gapV"></span></div>
  <div class="ht-hint">Holes between dots smaller than this fill in on press. Once they reach it they stop shrinking and thin out instead, the way the dots do at the faint end.</div>
  <div class="ht-hint" style="margin-top:4px">Not sure? Print the <a href="#" id="bth-sheet">dot test sheet</a> and use the smallest dot and hole that came out clean.</div>

  <button type="button" id="bth-reset" style="width:100%;margin-top:10px">Reset to recommended</button>
  <div class="ht-hint" id="bth-resetH">0.8 mm dots, 0.6 mm gaps, 15 lines per inch &mdash; the numbers from the shop's own press test.</div>

  <label>Solid above</label>
  <div class="ht-row"><input id="bth-solid" type="range" min="70" max="100" step="1" value="97"><span class="ht-val" id="bth-solidV"></span></div>
  <div class="ht-hint">At least this opaque prints as solid ink.</div>

  <label>Print size</label>
  <div class="ht-row"><input id="bth-pw" type="number" min="1" max="200" step="0.25" value="12"><span class="ht-val">in wide</span></div>
  <div class="ht-hint" id="bth-pwH">How big this goes on the shirt. Every millimeter setting above is measured against this.</div>

  <label>Output resolution</label>
  <select id="bth-scale"><option value="1">Same as image</option><option value="2" selected>2× (rounder dots)</option><option value="4">4× (big files)</option></select>
  <div class="ht-hint" id="bth-scaleH">Same print size, more pixels per dot.</div>


  <label>Left preview</label>
  <select id="bth-left"><option value="design">As designed (the goal)</option><option value="dtf">As DTF prints it today (pink)</option></select>

  <label>Zoom</label>
  <select id="bth-zoom"><option value="fit">Fit</option><option value="1">100%</option><option value="2">200%</option><option value="4">400%</option></select>
  <div class="ht-hint">Hover either preview to see the real dots up close. At Fit the dots blend together, the way they do from across the room.</div>

  <div class="ht-btns">
    <button class="ht-pri" id="bth-dl" disabled>Download PNG</button>
    <button id="bth-dlall" disabled>Download all</button>
    <button id="bth-test">Test pattern</button>
  </div>
</div>

<div class="ht-main">
  <div class="ht-drop" id="bth-drop">Drop transparent PNGs here, or click to choose<input id="bth-pick" type="file" accept="image/png,image/webp,image/*" multiple hidden></div>
  <div class="ht-files" id="bth-files"></div>
  <div class="ht-status" id="bth-status"></div>
  <div class="ht-shirts"><span class="ht-shl">Garment color</span><span id="bth-swatches"></span><label class="ht-custom" title="Any other color"><input id="bth-shirt" type="color" value="#111111"><span>Other…</span></label><span class="ht-hint">Halftoned side only. Preview, not in the file.</span></div>
  <div class="ht-panes">
    <div class="ht-pane"><h3 id="bth-lefth">Original</h3><div class="ht-stage" id="bth-s1"><canvas id="bth-cin"></canvas><canvas class="ht-loupe" id="bth-l1"></canvas></div></div>
    <div class="ht-pane"><h3>Halftoned</h3><div class="ht-stage" id="bth-s2"><canvas id="bth-cout"></canvas><canvas class="ht-loupe" id="bth-l2"></canvas></div></div>
  </div>
</div>

<script>
(function () {
  var el = function (id) { return document.getElementById('bth-' + id); };
  if (!el('lpi')) return;

  /* ---------- the halftone (runs inside the worker) ---------- */
  function htEngine() {
    var R_MAX = Math.SQRT1_2 + 0.001, LUT = null;
    function buildLut() {
      var N = 400, G = 120, rs = [], cs = [], i, x, y;
      for (i = 0; i <= N; i++) {
        var r = R_MAX * i / N, hit = 0;
        for (y = 0; y < G; y++) for (x = 0; x < G; x++) {
          var dx = (x + .5) / G - .5, dy = (y + .5) / G - .5;
          if (dx * dx + dy * dy <= r * r) hit++;
        }
        rs.push(r); cs.push(hit / (G * G));
      }
      var T = 1024, lut = new Float32Array(T + 1), j = 0;
      for (var k = 0; k <= T; k++) {
        var c = k / T;
        while (j < N && cs[j + 1] < c) j++;
        var j1 = Math.min(j + 1, N), c0 = cs[j], c1 = cs[j1];
        var t = c1 > c0 ? (c - c0) / (c1 - c0) : 0;
        lut[k] = rs[j] + (rs[j1] - rs[j]) * Math.min(1, Math.max(0, t));
      }
      lut[T] = R_MAX;
      return lut;
    }
    function hash(i, j) { // repeatable 0..1 per cell, so re-runs do not shimmer
      var h = (Math.imul(i, 374761393) + Math.imul(j, 668265263)) | 0;
      h = Math.imul(h ^ (h >>> 13), 1274126177);
      return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
    }

    /* Blue noise, 0.6.0. Where dots are too small to shrink any further they
       thin out instead, and which cells keep a dot was decided by hash() -
       white noise. White noise clumps: it puts three dots in one corner and
       leaves a bare patch next to it, which in a fade reads as grain and
       blotches, not as a smooth screen.

       Blue noise is the same average density with the clumps and the voids
       taken out, so min-size dots land evenly however few of them there are.
       That is what a fine screen looks like, and it is the single biggest
       difference between this and a mechanical-looking halftone.

       Built by void-and-cluster (Ulichney 1993) on a 64x64 wrap-around tile:
       repeatedly take the dot from the tightest cluster and move it into the
       largest void until neither moves, then rank every cell by the order it
       would be removed from, or added to, that pattern. The energy field is
       kept incrementally - one Gaussian splat per change - so this is a few
       million operations once per worker, not per image. */
    var BN = null, BN_N = 64;
    function buildBlueNoise() {
      var N = BN_N, M = N * N, i, j, x, y;
      var sigma = 1.9, rad = 5, K = [], kw = 2 * rad + 1;
      for (y = -rad; y <= rad; y++) for (x = -rad; x <= rad; x++)
        K.push(Math.exp(-(x * x + y * y) / (2 * sigma * sigma)));
      var E = new Float64Array(M), on = new Uint8Array(M);
      function splat(p, sign) {
        var px = p % N, py = (p / N) | 0, n = 0;
        for (var dy = -rad; dy <= rad; dy++) {
          var yy = (py + dy + N) % N;
          for (var dx = -rad; dx <= rad; dx++, n++) {
            var xx = (px + dx + N) % N;
            E[yy * N + xx] += sign * K[n];
          }
        }
      }
      // a repeatable scatter to start from - the result is then forced even
      var seed = 1, ones = 0, want = (M * 0.1) | 0;
      function rnd() { seed = (Math.imul(seed, 1103515245) + 12345) & 0x7fffffff; return seed / 0x7fffffff; }
      while (ones < want) { var p = (rnd() * M) | 0; if (!on[p]) { on[p] = 1; splat(p, 1); ones++; } }

      function tightest() { var b = -1, bv = -Infinity;
        for (var q = 0; q < M; q++) if (on[q] && E[q] > bv) { bv = E[q]; b = q; } return b; }
      function emptiest() { var b = -1, bv = Infinity;
        for (var q = 0; q < M; q++) if (!on[q] && E[q] < bv) { bv = E[q]; b = q; } return b; }

      for (var pass = 0; pass < M; pass++) {       // settle the prototype
        var c = tightest(); on[c] = 0; splat(c, -1);
        var v = emptiest();
        if (v === c) { on[c] = 1; splat(c, 1); break; }
        on[v] = 1; splat(v, 1);
      }
      var proto = on.slice(), protoE = E.slice(), rank = new Int32Array(M);
      // phase 1: unpick the prototype, hardest cluster first, counting down
      for (i = ones - 1; i >= 0; i--) { var t = tightest(); rank[t] = i; on[t] = 0; splat(t, -1); }
      // phase 2: fill the prototype back up, biggest void first, counting up
      on = proto; E = protoE;
      for (i = ones; i < M; i++) { var e = emptiest(); rank[e] = i; on[e] = 1; splat(e, 1); }
      var out = new Float32Array(M);
      for (i = 0; i < M; i++) out[i] = (rank[i] + 0.5) / M;
      return out;
    }
    function bn(i, j) {
      if (!BN) BN = buildBlueNoise();
      return BN[(((j % BN_N) + BN_N) % BN_N) * BN_N + (((i % BN_N) + BN_N) % BN_N)];
    }
    // ink fraction of a cell covered by a centred dot of radius r (cell units)
    function covFor(r) {
      if (r <= 0) return 0;
      if (r <= 0.5) return Math.PI * r * r;
      if (r >= Math.SQRT1_2) return 1;
      var seg = r * r * Math.acos(0.5 / r) - 0.5 * Math.sqrt(r * r - 0.25);
      return Math.PI * r * r - 4 * seg;
    }
    function radiusFor(c) { return LUT[Math.round(Math.min(1, Math.max(0, c)) * 1024)]; }

    function halftone(src, w, h, s) {
      if (!LUT) LUT = buildLut();
      var k = s.scale, W = w * k, H = h * k;
      var out = new Uint8ClampedArray(W * H * 4);
      var cell = s.dpi * k / s.lpi;
      var th = s.angle * Math.PI / 180, co = Math.cos(th), si = Math.sin(th);
      function A(x, y) { // bilinear source alpha 0..1 at output coords
        x = x / k - .5; y = y / k - .5;
        if (x < -.5 || y < -.5 || x > w - .5 || y > h - .5) return 0;
        x = Math.min(Math.max(x, 0), w - 1); y = Math.min(Math.max(y, 0), h - 1);
        var x0 = Math.floor(x), y0 = Math.floor(y), x1 = Math.min(x0 + 1, w - 1), y1 = Math.min(y0 + 1, h - 1);
        var fx = x - x0, fy = y - y0;
        var a = src[(y0 * w + x0) * 4 + 3], b = src[(y0 * w + x1) * 4 + 3], c = src[(y1 * w + x0) * 4 + 3], d = src[(y1 * w + x1) * 4 + 3];
        return ((a * (1 - fx) + b * fx) * (1 - fy) + (c * (1 - fx) + d * fx) * fy) / 255;
      }
      // Real-size limits, in cell units. DTF powder needs enough white under a
      // dot to grab, and a hole too narrow fills in, so both are set in mm.
      var pxPerMm = s.dpi * k / 25.4;
      var rMin = Math.min(R_MAX, (s.minDotMm * pxPerMm / 2) / cell), covMin = covFor(rMin);
      // the hole between four dots has diameter 2*(sqrt(.5) - r) cells
      var rGap = Math.SQRT1_2 - (s.minGapMm * pxPerMm / 2) / cell;
      var covGap = rGap <= rMin ? covMin : covFor(rGap);
      /* The shadow end used to be a cliff: the moment the gaps between dots
         would close, the cell printed flat solid. At the defaults that is a
         jump from 68% ink to 100% at 85% opacity, and in a gradient it reads
         as a hard line - the thing a screen print does NOT do.
         A real screen does the mirror image of the highlight end: the dots
         merge and what is left is shrinking white specks that thin out. So
         above covGap the cell prints solid with a HOLE, sized by the same
         inversion applied to the uninked fraction, and once the hole hits the
         minimum gap it stops shrinking and thins out on the same blue noise. */
      var rHoleMin = (s.minGapMm * pxPerMm / 2) / cell, covHoleMin = covFor(rHoleMin);
      var cache = new Map();
      function cellInfo(i, j) {
        var key = i * 100003 + j, v = cache.get(key);
        if (v) return v;
        var u = (i + .5) * cell, vv = (j + .5) * cell;
        var cx = u * co - vv * si, cy = u * si + vv * co, q = cell * .25;
        // average over the cell so dots follow the fade, not single noisy pixels
        var a = (A(cx, cy) * 2 + A(cx - q, cy - q) + A(cx + q, cy - q) + A(cx - q, cy + q) + A(cx + q, cy + q)) / 6;
        var r = -1, kind = 0;        // 0 dot, 1 solid with a hole, 2 solid
        if (a >= covGap && covGap < 1) {
          var hc = 1 - a;                                   // the uninked share
          if (hc >= covHoleMin) { r = radiusFor(hc) * cell; kind = 1; }
          else if (hc > 0.004 && covHoleMin > 0 && bn(i, j) < hc / covHoleMin) {
            r = rHoleMin * cell; kind = 1;                  // holes thinning out
          } else { r = R_MAX * cell; kind = 2; }
        }
        else if (a >= covMin) r = radiusFor(a) * cell;
        else if (a > 0.004 && covMin > 0) {
          // Below the smallest printable dot, dots stop shrinking and start
          // thinning out: keep a minimum-size dot in a fraction a/covMin of
          // cells, so the ink area still matches the opacity and the fade
          // trails off into scattered dots instead of stopping at a line.
          if (bn(i, j) < a / covMin) r = rMin * cell;
        }
        v = [cx, cy, r, kind];
        cache.set(key, v);
        return v;
      }
      for (var y = 0; y < H; y++) {
        if (cache.size > 200000) cache.clear();
        if (y % 256 === 0) postMessage({ progress: y / H });
        var sy = Math.min(h - 1, (y / k) | 0);
        for (var x = 0; x < W; x++) {
          var sx = Math.min(w - 1, (x / k) | 0), sp = (sy * w + sx) * 4;
          var a = k === 1 ? src[sp + 3] / 255 : A(x + .5, y + .5);
          if (a <= 0) continue;
          var ink = a >= s.solid;
          if (!ink) {
            var u = (x + .5) * co + (y + .5) * si, v = -(x + .5) * si + (y + .5) * co;
            var ci = Math.floor(u / cell), cj = Math.floor(v / cell);
            /* A hole belongs to its own cell and never reaches past it, so the
               cell the pixel is in decides on its own. A dot can overlap its
               neighbours, so that still asks the ring around it - and a dot
               next to a solid cell can only ever add ink, never take it away. */
            var own = cellInfo(ci, cj);
            if (own[3] === 2) ink = true;
            else if (own[3] === 1) {
              var hx = x + .5 - own[0], hy = y + .5 - own[1];
              ink = hx * hx + hy * hy > own[2] * own[2];
            }
            for (var dj = -1; dj <= 1 && !ink; dj++) for (var di = -1; di <= 1 && !ink; di++) {
              var c = cellInfo(ci + di, cj + dj);
              if (c[2] <= 0 || c[3] !== 0) continue;
              var dx = x + .5 - c[0], dy = y + .5 - c[1];
              if (dx * dx + dy * dy <= c[2] * c[2]) ink = true;
            }
          }
          if (ink) { var p = (y * W + x) * 4; out[p] = src[sp]; out[p + 1] = src[sp + 1]; out[p + 2] = src[sp + 2]; out[p + 3] = 255; }
        }
      }
      return { data: out, w: W, h: H };
    }
    onmessage = function (e) {
      var m = e.data, r = halftone(new Uint8ClampedArray(m.src), m.w, m.h, m.s);
      postMessage({ id: m.id, w: r.w, h: r.h, data: r.data.buffer }, [r.data.buffer]);
    };
  }

  var worker = null, jobSeq = 0, waiting = {};
  function getWorker() {
    if (worker) return worker;
    var url = URL.createObjectURL(new Blob(['(' + htEngine.toString() + ')()'], { type: 'text/javascript' }));
    worker = new Worker(url);
    worker.onmessage = function (e) {
      var m = e.data;
      if (m.progress != null) { if (busyLabel) status(busyLabel + ' ' + Math.round(m.progress * 100) + '%'); return; }
      var cb = waiting[m.id]; delete waiting[m.id];
      if (cb) cb({ w: m.w, h: m.h, data: new Uint8ClampedArray(m.data) });
    };
    worker.onerror = function (e) { status('Halftone failed: ' + (e.message || 'unknown error')); };
    return worker;
  }
  function runHalftone(it, s) {
    return new Promise(function (resolve) {
      var id = ++jobSeq; waiting[id] = resolve;
      var copy = it.data.slice().buffer; // keep the original for re-runs
      getWorker().postMessage({ id: id, src: copy, w: it.w, h: it.h, s: s }, [copy]);
    });
  }

  /* ---------- state + settings ---------- */
  var items = [], cur = -1, busyLabel = '', timer = null, runSeq = 0;
  /* The recommended settings, in one place so the button and the controls
     cannot drift apart. The three that matter came from pressing the dot test
     sheet: nothing under 0.8 mm held at actual size, holes under 0.6 mm
     plugged, and 15 LPI is what gives an 0.8 mm dot room to grow (at 25 LPI it
     already covers half its cell before it has started). */
  // Print size is NOT here: it belongs to the file, not to the shop's press
  // settings, so Reset puts it back to what the file says rather than to a number.
  var BTH_DEFAULTS = { lpi: '15', angle: '22.5', min: '0.8', gap: '0.6', solid: '97',
                       scale: '2', bgtol: '4', bgkeep: '60' };

  function bthReset() {
    Object.keys(BTH_DEFAULTS).forEach(function (id) {
      var e = el(id); if (e) e.value = BTH_DEFAULTS[id];
      try { localStorage.removeItem('bth-' + id); } catch (e2) {}
    });
    var it = items[cur];
    if (it) it.inches = '';
    if (it) el('pw').value = (it.w / (it.dpi || 300)).toFixed(2);
    el('bgon').checked = false;
    el('bgcol').value = '#000000';
    bthAuto = true;
    try {
      localStorage.removeItem('bth-bgon');
      localStorage.removeItem('bth-bgauto');
      localStorage.removeItem('bth-bgcol');
    } catch (e) {}
    labels();
    bthBgChanged();          // redraws the background box, re-derives, re-runs
    status('Settings back to the recommended ones: 0.8 mm dots, 0.6 mm gaps, 15 LPI.');
  }

  /* 0.5.6: Dillon, after 0.5.5 explained the old Image DPI box: "oh... image
     dpi is just the images native default ppi? dont make the editable thats
     dumb... i thgouth that was what i was setting the output at.."

     He is right on both counts. A file's own resolution is a FACT about the
     file, not a setting, and putting it in a typing box invited exactly the
     reading he gave it. So the box is gone and what you set is the thing a
     print shop actually knows: how wide it goes on the shirt.

     DPI is still what the engine needs - it is how millimetres become pixels -
     but it is now DERIVED, pixels / inches, and the file's own number is shown
     as a read-only fact that seeds the field. Nothing downstream changed. */
  function curDpi() {
    var it = items[cur], inches = +el('pw').value;
    if (it && inches > 0) return it.w / inches;
    return 300;
  }
  function S() {
    return { lpi: +el('lpi').value, angle: +el('angle').value, minDotMm: +el('min').value, minGapMm: +el('gap').value,
             solid: +el('solid').value / 100, dpi: curDpi(), scale: +el('scale').value };
  }
  function status(t) { el('status').textContent = t; }
  function labels() {
    el('lpiV').textContent = el('lpi').value;
    el('angleV').textContent = el('angle').value + '°';
    el('minV').textContent = (+el('min').value).toFixed(2) + ' mm';
    el('gapV').textContent = (+el('gap').value).toFixed(2) + ' mm';
    var pitch = 25.4 / +el('lpi').value;
    el('lpiH').textContent = 'Dots ' + pitch.toFixed(2) + ' mm apart. Lower = bigger, further-apart dots. '
      + bthRangeText(S());
    el('solidV').textContent = el('solid').value + '%';
    sizeHint();
  }
  /* The file's own resolution is a fact, so it is reported, not typed. It is
     also the ONLY thing that can seed a print size for a file nobody has
     measured yet - a 1500 px PNG that says 50 DPI arrived as a 30" design,
     and one that says nothing at all is a guess either way. 0.5.5's long
     explanation of why a low number is not finer dots is kept, because that
     file still opens at 30" and somebody still has to be told why. */
  function sizeHint() {
    var h = el('pwH');
    if (!h) return;
    var it = items[cur];
    if (!it) { h.textContent = 'How big this goes on the shirt. Every millimeter setting above is measured against this.'; return; }
    var inches = +el('pw').value || 1, dpi = it.w / inches;
    var t = 'How big this goes on the shirt \u2014 ' + it.w + '\u00d7' + it.h + ' px over '
          + inches.toFixed(2) + '\u2033 is ' + Math.round(dpi) + ' DPI, printing '
          + inches.toFixed(2) + '\u2033 \u00d7 ' + (it.h / dpi).toFixed(2) + '\u2033.';
    if (it.dpi) {
      t += ' The file itself says ' + it.dpi + ' DPI';
      t += Math.abs(it.dpi - dpi) < 0.5 ? ' (that is where this came from).'
                                        : ', which would be ' + (it.w / it.dpi).toFixed(2) + '\u2033.';
    } else {
      t += ' The file states no resolution, so this started as a guess \u2014 set it.';
    }
    if (dpi < 150) {
      t += ' At that size the art is coarse: the dots stay the same millimeters,'
         + ' there is just more artwork beside them, so they only LOOK finer.';
    }
    h.textContent = t;
    var sh = el('scaleH');
    if (sh) sh.textContent = 'Same print size, more pixels per dot. Exports at '
      + Math.round(dpi * (+el('scale').value)) + ' DPI.';
  }

  // Shop limits are found once with the test sheet, so remember them.
  // 0.2.1: the shop test showed 0.4 mm holes plug. Drop a gap saved from the old default once.
  try { if (!localStorage.getItem('bth-v021')) { if (localStorage.getItem('bth-gap') === '0.4') localStorage.removeItem('bth-gap'); localStorage.setItem('bth-v021', '1'); } } catch (e) {}
  // 0.2.2: the shop settled on 0.8 mm dots, which need ~15 LPI to grow. Drop slider values that are
  // just the old defaults (0.5 mm, 25 LPI) once, so nobody is left on settings the press test ruled out.
  try { if (!localStorage.getItem('bth-v022')) {
    if (localStorage.getItem('bth-min') === '0.5') localStorage.removeItem('bth-min');
    if (localStorage.getItem('bth-lpi') === '25') localStorage.removeItem('bth-lpi');
    localStorage.setItem('bth-v022', '1'); } } catch (e) {}
  ['lpi', 'angle', 'min', 'gap', 'solid'].forEach(function (id) {
    try { var v = localStorage.getItem('bth-' + id); if (v !== null) el(id).value = v; } catch (e) {}
  });
  ['lpi', 'angle', 'min', 'gap', 'solid', 'pw', 'scale'].forEach(function (id) {
    el(id).addEventListener('input', function () {
      try { if (id !== 'pw' && id !== 'scale') localStorage.setItem('bth-' + id, el(id).value); } catch (e) {}
      // Print size belongs to the file, so it stays with it.
      if (id === 'pw' && items[cur]) items[cur].inches = +el('pw').value > 0 ? el('pw').value : '';
      labels(); schedule();
    });
  });
  var SHIRTS = [['Black', '#111111'], ['White', '#ffffff'], ['Heather grey', '#9a9ca3'], ['Charcoal', '#3d3f45'], ['Navy', '#1b265e'],
                ['Royal', '#1f4fb3'], ['Red', '#b2141e'], ['Maroon', '#5c1a26'], ['Forest', '#1f4a2c'], ['Orange', '#e8641e'],
                ['Gold', '#f2b51b'], ['Purple', '#4b2a82'], ['Pink', '#e7a1c0'], ['Sand', '#d8c8a8']];
  /* The garment color dresses the HALFTONED side only, and so does the
     background removal. The left pane is the file as it arrived: `it.orig`,
     on the checkerboard, always. That is what settles "is it removing the
     background" - the two panes differ by exactly what the tool did.
     Dillon removed black on a black garment and both sides came back black,
     because paint() used to composite every pixel onto the garment color. */
  var shirtOff = false;
  (function () {
    var b = document.createElement('button'); b.type = 'button';
    b.className = 'ht-sw none'; b.title = 'No garment - show what is transparent';
    b.dataset.c = 'none';
    b.addEventListener('click', function () { shirtOff = true; shirtChanged(); });
    el('swatches').appendChild(b);
  })();
  SHIRTS.forEach(function (sw) {
    var b = document.createElement('button'); b.type = 'button'; b.className = 'ht-sw'; b.title = sw[0];
    b.style.background = sw[1]; b.dataset.c = sw[1];
    b.addEventListener('click', function () { shirtOff = false; el('shirt').value = sw[1]; shirtChanged(); });
    el('swatches').appendChild(b);
  });
  function shirtChanged() {
    var v = shirtOff ? 'none' : el('shirt').value.toLowerCase();
    el('swatches').querySelectorAll('.ht-sw').forEach(function (b) { b.classList.toggle('on', b.dataset.c === v); });
    try { localStorage.setItem('bth-shirt', v); } catch (e) {}
    paintBoth();
  }
  try {
    var saved = localStorage.getItem('bth-shirt');
    if (saved === 'none') shirtOff = true;
    else if (saved) el('shirt').value = saved;
  } catch (e) {}
  el('shirt').addEventListener('input', function () { shirtOff = false; shirtChanged(); });
  shirtChanged();
  el('zoom').addEventListener('change', paintBoth);
  el('left').addEventListener('change', paintBoth);
  labels();

  /* ---------- loading files ---------- */
  var drop = el('drop');
  drop.addEventListener('click', function (e) { if (e.target === drop) el('pick').click(); });
  el('pick').addEventListener('change', function (e) { addFiles(e.target.files); e.target.value = ''; });
  ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
  ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove('over'); }); });
  drop.addEventListener('drop', function (e) { addFiles(e.dataTransfer.files); });

  async function decode(file, buf) {
    // Ask for un-premultiplied pixels so faint colours keep their real value.
    var bmp;
    try { bmp = await createImageBitmap(new Blob([buf], { type: file.type }), { premultiplyAlpha: 'none', colorSpaceConversion: 'none' }); }
    catch (e) { bmp = await createImageBitmap(new Blob([buf], { type: file.type })); }
    var c = document.createElement('canvas'); c.width = bmp.width; c.height = bmp.height;
    var g = c.getContext('2d'); g.drawImage(bmp, 0, 0);
    return { w: bmp.width, h: bmp.height, data: g.getImageData(0, 0, bmp.width, bmp.height).data };
  }
  /* ---------- background removal ----------
     The halftoner only dots what is already partly transparent, so a design
     that arrives on a flat background (an AI render on black, a JPG) has
     nothing to dot. This turns that background into real transparency first.

     Keying out "all black" is wrong here: the art itself contains black -
     outlines, shadows, the dark side of an object - and a glow fades THROUGH
     the background colour at its edge. So:

     1. The background colour is read from the border ring, not assumed.
     2. The fill starts at the border and only walks pixels close to that
        colour, so black that is enclosed by artwork is never reached and
        stays solid. That is what keeps the inside of a letter black.
     3. Between `tol` and `tol+soft` the pixel is part background, part art,
        and its alpha is where it sits in that band. A hard threshold would
        leave a dark fringe around every glow.
     4. Then it is UN-COMPOSITED. A glow pixel on black is
        colour x a + black x (1-a), so what is in the file is already darkened
        by the background. Lifting the alpha without undoing that leaves a
        muddy, dark glow which then halftones into dark dots. Recovering
        (obs - bg*(1-a)) / a is what makes a blue glow come out blue.      */
  function bthBgColour(d, w, h) {
    // Median of the border ring. A mean is dragged by a bright element that
    // runs off the edge; a median is not.
    var rs = [], gs = [], bs = [], x, y, i;
    function take(x, y) { i = (y * w + x) * 4; rs.push(d[i]); gs.push(d[i + 1]); bs.push(d[i + 2]); }
    for (x = 0; x < w; x++) { take(x, 0); take(x, h - 1); }
    for (y = 1; y < h - 1; y++) { take(0, y); take(w - 1, y); }
    function med(a) { a.sort(function (p, q) { return p - q; }); return a[a.length >> 1]; }
    return [med(rs), med(gs), med(bs)];
  }

  // How far a pixel is from the background, 0..1, as the LARGEST of the three
  // channel differences rather than the Euclidean distance between them.
  //
  // That choice is the whole reason glows come out right. A blue glow at half
  // strength over black is [0,0,128]: Euclidean distance calls that 0.29 of
  // the way to white-ish, so the alpha comes out far too high, and dividing by
  // a too-high alpha leaves the colour dark - a muddy glow that halftones into
  // muddy dots. The largest channel reads it as 0.50, which is what it
  // actually is, and the recovered colour is full-strength blue.
  function bthDiff(d, i, bg) {
    var r = Math.abs(d[i] - bg[0]), g = Math.abs(d[i + 1] - bg[1]), b = Math.abs(d[i + 2] - bg[2]);
    return Math.max(r, g, b) / 255;
  }

  /* Remove a background colour means remove it - every pixel of it, wherever
     it is, including the background trapped inside a B, a D or an O.
     An earlier build only cleared background reachable from the border of the
     picture, so those counters stayed solid black. That rule was protecting
     art whose enclosed dark is an outline or a shadow, but it also meant
     asking for a colour to go and getting most of it, which is worse.

     `tol` and `keep` are the two gates, and they are what protects real
     artwork now:
       at or below tol    nothing but background          -> clear
       at or above keep   definitely artwork              -> untouched
       between            background showing through it   -> alpha is how far
                                                             from the
                                                             background it
                                                             actually is
     Then it is un-composited. A glow is the art already mixed with the
     background behind it, so it is darkened in the file; lifting the alpha
     without undoing that mix leaves a muddy glow that halftones muddy.     */
  function bthRemoveBg(src, w, h, tol, keep, pick) {
    var d = new Uint8ClampedArray(src);          // never edit the original
    /* Reading the border works for art sitting on a flat field, and guesses
       badly when the picture runs edge to edge: a black-to-white gradient has
       black down one side and white down the other, and whichever one wins
       becomes the background while the other becomes the ink. That is the
       difference between dots that are the print and dots that are the hole
       in it, so it has to be something you can say outright. */
    var bg = pick ? pick : bthBgColour(d, w, h);
    var n = w * h, k, i;
    if (keep <= tol) keep = tol + 0.01;

    for (k = 0; k < n; k++) {
      i = k * 4;
      var a = bthDiff(d, i, bg);
      if (a >= keep) continue;                   // artwork: leave it alone
      if (a <= tol) { d[i + 3] = 0; continue; }  // background: gone
      if (a > 1) a = 1;
      d[i]     = (d[i]     - bg[0] * (1 - a)) / a;
      d[i + 1] = (d[i + 1] - bg[1] * (1 - a)) / a;
      d[i + 2] = (d[i + 2] - bg[2] * (1 - a)) / a;
      d[i + 3] = Math.round(a * 255);
    }
    return { data: d, bg: bg };
  }

  async function addFiles(list) {
    // Copy first: the picker's list is live, and clearing the input (so the same
    // file can be chosen again) empties it while the first file is still opening.
    list = Array.from(list);
    var added = 0;
    for (var i = 0; i < list.length; i++) {
      var f = list[i];
      if (!/^image\//.test(f.type)) continue;
      try {
        status('Opening ' + f.name + '…');
        var buf = await f.arrayBuffer(), img = await decode(f, buf);
        var hasAlpha = false;
        for (var p = 3; p < img.data.length; p += 4) if (img.data[p] < 255) { hasAlpha = true; break; }
        // `orig` is the file as decoded. Background removal always works from
        // it, so moving a slider re-reads the original rather than eating away
        // at an image that has already had a pass taken out of it.
        items.push({ name: f.name.replace(/\.[^.]+$/, ''), w: img.w, h: img.h, data: img.data, orig: img.data, dpi: readPngDpi(new Uint8Array(buf)), noAlpha: !hasAlpha, bgDone: false });
        added++;
      } catch (e) { status('Could not open ' + f.name + ': ' + (e.message || e)); }
    }
    if (added) select(items.length - 1);
  }
  /* ---------- dot test sheet: print it, see what holds ---------- */
  // 600 DPI, black only, every pixel 0 or 255 like a real output. Rows of
  // isolated dots, holes in solid, and thin lines, each labelled in mm.
  el('sheet').addEventListener('click', async function (e) {
    e.preventDefault();
    var DPI = 600, mm = DPI / 25.4, sizes = [0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 1.0, 1.2, 1.5];
    var col = 17 * mm, W = Math.round(12 * mm + sizes.length * col), H = Math.round(108 * mm);
    var c = document.createElement('canvas'); c.width = W; c.height = H;
    var g = c.getContext('2d'); g.fillStyle = '#000';
    g.font = 'bold ' + Math.round(3.2 * mm) + 'px Arial, sans-serif';
    g.fillText('BT Halftoner dot test. Print at 100%. Use the smallest dot, hole and line that came out clean.', 4 * mm, 7 * mm);
    g.font = 'bold ' + Math.round(2.6 * mm) + 'px Arial, sans-serif';
    function rowLabel(t, y) { g.save(); g.translate(4 * mm, y); g.rotate(-Math.PI / 2); g.fillText(t, 0, 2 * mm); g.restore(); }
    var top = 12 * mm, ph = 22 * mm, pw = 14 * mm;
    sizes.forEach(function (d, i) {
      var x0 = 12 * mm + i * col, rpx = d * mm / 2, pitch = Math.max(d * 2.5, 1) * mm;
      // 1: dots
      for (var y = top + rpx; y < top + ph - rpx; y += pitch) for (var x = x0 + rpx; x < x0 + pw - rpx; x += pitch) { g.beginPath(); g.arc(x, y, rpx, 0, 7); g.fill(); }
      // 2: holes in solid
      var t2 = top + ph + 8 * mm;
      g.fillRect(x0, t2, pw, ph);
      g.globalCompositeOperation = 'destination-out';
      for (y = t2 + pitch / 2; y < t2 + ph - rpx; y += pitch) for (x = x0 + pitch / 2; x < x0 + pw - rpx; x += pitch) { g.beginPath(); g.arc(x, y, rpx, 0, 7); g.fill(); }
      g.globalCompositeOperation = 'source-over';
      // 3: lines
      var t3 = t2 + ph + 8 * mm;
      for (x = x0; x + d * mm <= x0 + pw; x += Math.max(d * 3, 1.5) * mm) g.fillRect(x, t3, d * mm, ph);
      g.fillText(d.toFixed(1) + ' mm', x0, t3 + ph + 5 * mm);
    });
    rowLabel('DOTS', top + ph); rowLabel('HOLES', top + 2 * ph + 8 * mm); rowLabel('LINES', top + 3 * ph + 16 * mm);
    // hard edges only, same as a real output
    var img = g.getImageData(0, 0, W, H), d = img.data;
    for (var p = 3; p < d.length; p += 4) { var on = d[p] >= 128; d[p - 3] = d[p - 2] = d[p - 1] = 0; d[p] = on ? 255 : 0; }
    g.putImageData(img, 0, 0);
    var blob = await new Promise(function (r) { c.toBlob(r, 'image/png'); });
    var bytes = setPngDpi(new Uint8Array(await blob.arrayBuffer()), DPI);
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([bytes], { type: 'image/png' }));
    a.download = 'dtf-dot-test-sheet.png';
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 10000);
  });

  el('test').addEventListener('click', function () {
    var w = 1500, h = 1500, d = new Uint8ClampedArray(w * h * 4), x0 = 450, x1 = 1050, fade = 380;
    for (var y = 0; y < h; y++) for (var x = 0; x < w; x++) {
      var dist = Math.hypot(Math.max(x0 - x, 0, x - x1), Math.max(x0 - y, 0, y - x1));
      d[(y * w + x) * 4 + 3] = Math.round(Math.max(0, 1 - dist / fade) * 255);
    }
    shirtOff = false; el('shirt').value = '#ffffff'; shirtChanged();
    items.push({ name: 'test-faded-square', w: w, h: h, data: d, orig: d, dpi: 300, noAlpha: false, bgDone: false });
    select(items.length - 1);
  });

  /* Re-derive the working pixels for one item from its untouched original. */
  /* How much of the art background removal made part-transparent.
     A pixel counts when removal LOWERED its alpha without clearing it: that is
     exactly the ramp between Background tolerance and Artwork starts at, and
     those pixels are the ones that come out as dots. Comparing against orig is
     what keeps a file's own soft alpha out of the count. */
  function bthRampShare(orig, out) {
    var inked = 0, ramp = 0;
    for (var i = 3; i < out.length; i += 4) {
      var a = out[i];
      if (!a) continue;
      inked++;
      if (a < orig[i]) ramp++;
    }
    return inked ? ramp / inked : 0;
  }

  // quiet: re-derive a file that is not on screen without touching its controls.
  function bthApplyBg(it, quiet) {
    if (!it) return;
    if (!el('bgon').checked) {
      it.data = it.orig;
      it.noAlpha = !bthAnyAlpha(it.orig);
      it.bgDone = false;
      it.srcKey = 'raw';
      it.ramp = 0;
      return;
    }
    var tol  = (+el('bgtol').value) / 100;
    var keep = (+el('bgkeep').value) / 100;
    var pick = bthAuto ? null : bthHexRgb(el('bgcol').value);
    var r = bthRemoveBg(it.orig, it.w, it.h, tol, keep, pick);
    it.data = r.data;
    it.bg = r.bg;
    if (!quiet) {
      el('bgcol').value = bthRgbHex(r.bg);
      el('bgcolV').textContent = bthAuto ? 'read from the edges' : 'set by you';
    }
    it.noAlpha = false;
    it.bgDone = true;
    it.ramp = bthRampShare(it.orig, r.data);
    it.srcKey = bthSrcKey();
  }

  /* What produced it.data. The halftone is cached, and the cache key was built
     from the halftone settings alone - so turning background removal on, or
     moving either of its sliders, left the key unchanged and the stale result
     from the pre-removal pixels was reused. On screen the background simply did
     not come off, and exportItem() shares the key, so a downloaded PNG could
     have carried the background with it. The key has to describe the PIXELS the
     halftone was run on, not just the settings it was run with. */
  function bthSrcKey() {
    if (!el('bgon').checked) return 'raw';
    return 'bg:' + el('bgtol').value + ':' + el('bgkeep').value + ':' +
           (bthAuto ? 'auto' : el('bgcol').value);
  }
  var bthAuto = true;
  function bthHexRgb(h) {
    h = String(h).replace('#', '');
    return [parseInt(h.slice(0, 2), 16) || 0, parseInt(h.slice(2, 4), 16) || 0, parseInt(h.slice(4, 6), 16) || 0];
  }
  function bthRgbHex(c) {
    return '#' + [0, 1, 2].map(function (i) { return ('0' + Math.round(c[i]).toString(16)).slice(-2); }).join('');
  }
  function bthAnyAlpha(d) {
    for (var p = 3; p < d.length; p += 4) if (d[p] < 255) return true;
    return false;
  }
  function bthBgChanged() {
    el('bgbox').style.display = el('bgon').checked ? '' : 'none';
    el('bgtolV').textContent  = el('bgtol').value + '%';
    el('bgkeepV').textContent = el('bgkeep').value + '%';
    try {
      localStorage.setItem('bth-bgon',   el('bgon').checked ? '1' : '0');
      localStorage.setItem('bth-bgtol',  el('bgtol').value);
      localStorage.setItem('bth-bgkeep', el('bgkeep').value);
      localStorage.setItem('bth-bgauto', bthAuto ? '1' : '0');
      if (!bthAuto) localStorage.setItem('bth-bgcol', el('bgcol').value);
    } catch (e) {}
    if (cur >= 0) {
      bthApplyBg(items[cur]);
      if (items[cur].bgDone) {
        var c = items[cur].bg;
        status('Background removed (it read the background as rgb ' + c[0] + ', ' + c[1] + ', ' + c[2] + ').');
      }
      run();
    }
  }
  try {
    if (localStorage.getItem('bth-bgon') === '1') el('bgon').checked = true;
    var _t = localStorage.getItem('bth-bgtol');  if (_t !== null) el('bgtol').value  = _t;
    var _k = localStorage.getItem('bth-bgkeep'); if (_k !== null) el('bgkeep').value = _k;
  } catch (e) {}
  el('bgon').addEventListener('change', bthBgChanged);
  el('bgcol').addEventListener('input', function () { bthAuto = false; bthBgChanged(); });
  el('bgauto').addEventListener('click', function () { bthAuto = true; bthBgChanged(); });
  el('reset').addEventListener('click', bthReset);
  try {
    if (localStorage.getItem('bth-bgauto') === '0') {
      bthAuto = false;
      var _bc = localStorage.getItem('bth-bgcol'); if (_bc) el('bgcol').value = _bc;
    }
  } catch (e) {}
  ['bgtol', 'bgkeep'].forEach(function (id) {
    el(id).addEventListener('input', function () {
      el(id + 'V').textContent = el(id).value + '%';
      clearTimeout(timer); timer = setTimeout(bthBgChanged, 160);   // one pass per pause, not per pixel of drag
    });
  });

  function select(i) {
    cur = i;
    bthApplyBg(items[i]);
    // The file's resolution is the only measurement of it we have, so it seeds
    // the print size. A file that states none is sized as if it were 300 DPI.
    el('pw').value = (items[i].w / (items[i].dpi || 300)).toFixed(2);
    if (items[i].inches) el('pw').value = items[i].inches;   // unless you set one
    labels();                       // the print-size hint follows the new file
    chips(); schedule();
  }
  function chips() {
    var box = el('files'); box.innerHTML = '';
    items.forEach(function (it, i) {
      var b = document.createElement('span');
      b.className = 'ht-chip' + (i === cur ? ' on' : '');
      b.textContent = it.name;
      var x = document.createElement('b'); x.textContent = '×'; x.title = 'Remove';
      x.addEventListener('click', function (e) {
        e.stopPropagation(); items.splice(i, 1);
        if (!items.length) { cur = -1; chips(); clearCanvases(); status(''); return; }
        var next = cur > i ? cur - 1 : cur;
        select(Math.max(0, Math.min(next, items.length - 1)));
      });
      b.appendChild(x);
      b.addEventListener('click', function () { select(i); });
      box.appendChild(b);
    });
    el('dl').disabled = cur < 0; el('dlall').disabled = items.length < 2;
  }
  function clearCanvases() { ['cin', 'cout'].forEach(function (id) { var c = el(id); c.width = c.height = 0; }); }

  /* ---------- processing ---------- */
  function schedule() { clearTimeout(timer); timer = setTimeout(run, 150); }
  async function run() {
    if (cur < 0) return;
    var it = items[cur], s = S(), key = (it.srcKey || 'raw') + '|' + JSON.stringify(s), mine = ++runSeq;
    paintBoth(); // original shows straight away
    if (it.out && it.outKey === key) { report(it, s); return; }
    busyLabel = 'Halftoning…'; status(busyLabel);
    var t = performance.now(), out = await runHalftone(it, s);
    busyLabel = '';
    it.out = out; it.outKey = key;
    if (mine !== runSeq || items[cur] !== it) return; // settings moved on meanwhile
    report(it, s, performance.now() - t);
    paintBoth();
  }
  /* The finest detail a halftone can hold is one cell. Nothing about dot size
     changes that - the smallest dot sets where dots stop shrinking and start
     thinning out, and ink coverage still tracks opacity either way, which is
     why moving it looks like almost nothing happened. Lines per inch is the
     detail control, so say outright how fine the grid is and how that compares
     to the file, instead of leaving it to be guessed from a slider. */
  function bthGrid(it, s) {
    var pitchMm = 25.4 / s.lpi, inches = it.w / s.dpi;
    var cells = Math.round(inches * s.lpi);
    var t = ' · grid ' + pitchMm.toFixed(2) + ' mm cells, ' + cells + ' across the art';
    var filePx = it.w / cells;                       // file pixels per cell
    if (filePx > 1) t += ' (' + filePx.toFixed(0) + ' file px per cell: detail finer than that cannot survive)';
    return t;
  }

  /* 0.5.5: the dots DO vary in size, but nothing on screen said by how much,
     and the range is the whole fade. Dillon: "i was pciture the dots maybe
     varying in size too .... to get a better fade out effect, and notice this
     may not do that". It does, from the smallest dot up to the one whose hole
     has shrunk to the minimum gap - above that the holes would plug and the
     cell prints solid. That ceiling is why a HIGHER LPI gives LESS variation,
     which is the opposite of what a detail slider implies, so it has to be on
     screen rather than worked out.

     The cell maths is duplicated from the engine deliberately: the engine is
     stringified into a Web Worker, so nothing inside htEngine() can be called
     from out here. tests/dot-range.test.js keeps the two honest by running the
     real engine against what this predicts. */
  function bthCovFor(r) {
    if (r <= 0) return 0;
    if (r <= 0.5) return Math.PI * r * r;
    if (r >= Math.SQRT1_2) return 1;
    var seg = r * r * Math.acos(0.5 / r) - 0.5 * Math.sqrt(r * r - 0.25);
    return Math.PI * r * r - 4 * seg;
  }
  function bthDotRange(s) {
    var cellMm = 25.4 / s.lpi, rCap = Math.SQRT1_2 + 0.001;
    var rMin = Math.min(rCap, (s.minDotMm / 2) / cellMm);
    var rGap = Math.SQRT1_2 - (s.minGapMm / 2) / cellMm;
    var solid = rGap <= rMin ? bthCovFor(rMin) : bthCovFor(rGap);
    if (s.solid < solid) solid = s.solid;   // "Solid above" can bite first
    return { minMm: 2 * rMin * cellMm,
             maxMm: 2 * Math.max(rMin, rGap) * cellMm,
             solidAt: solid };
  }
  function bthRangeText(s) {
    var d = bthDotRange(s);
    if (d.maxMm - d.minMm < 0.02) {
      return 'Dots stay ' + d.minMm.toFixed(2) + ' mm and never grow'
           + ' - they only thin out. Lower LPI, or lower the smallest dot.';
    }
    /* 0.6.0: past this point it is no longer "solid". The dots merge and what
       is left is holes, which shrink to the minimum gap and then thin out the
       same way the dots did at the other end. */
    return 'Dots grow ' + d.minMm.toFixed(2) + ' mm to ' + d.maxMm.toFixed(2)
         + ' mm. Above ' + Math.round(d.solidAt * 100) + '% they merge, and '
         + s.minGapMm.toFixed(2) + ' mm holes thin out to solid.';
  }

  function report(it, s, ms) {
    var t = (it.w / s.dpi).toFixed(2) + '″ × ' + (it.h / s.dpi).toFixed(2) + '″ · output ' + it.out.w + '×' + it.out.h + 'px @ ' + Math.round(s.dpi * s.scale) + ' DPI';
    t += ' · ' + bthRangeText(s);
    t += bthGrid(it, s);
    if (ms) t += ' · ' + (ms / 1000).toFixed(1) + 's';
    if (it.noAlpha) t += ' · This image has no transparency, so there is nothing to dot. Use a transparent PNG.';
    /* Art on a black background has dark colours close to that background, so
       they land in the ramp, get a part alpha and dot away - and from the
       outside it looks like the halftoner skipped a solid area. It is the one
       thing the preview cannot show, so the status line has to. */
    if (it.ramp > 0.03) {
      t += ' · Background removal made ' + Math.round(it.ramp * 100)
         + '% of the art part-transparent, and part-transparent prints as dots.'
         + ' If something solid broke into dots, LOWER "Artwork starts at".';
    }
    status(t);
  }

  // mode 'design': blend into the shirt (what the artist meant).
  // mode 'dtf': DTF puts white underbase under anything with ink at all, so a
  // see-through pixel fades toward WHITE, not the shirt. That is the pink problem.
  // The halftoned side is all 0 or 255, so either rule draws it exactly.
  /* Lay the file over the garment for the preview.

     `off` keeps the file's own alpha so the stage checkerboard shows through,
     and it is the only path that does. Every other path writes alpha 255,
     which is why a removed background was invisible on a garment the color of
     the background it removed: black art on a black garment composites
     straight back to black, before and after. The original side always passes
     off = true for that reason. Pure, so it is tested without a canvas. */
  function bthMix(data, o, mode, off, sr, sg, sb) {
    for (var p = 0; p < o.length; p += 4) {
      var a = data[p + 3] / 255;
      if (off) {
        if (mode === 'dtf' && a >= 0.02) { o[p] = o[p + 1] = o[p + 2] = o[p + 3] = 255; continue; }
        o[p] = data[p]; o[p + 1] = data[p + 1]; o[p + 2] = data[p + 2]; o[p + 3] = data[p + 3];
        continue;
      }
      var br = sr, bg = sg, bb = sb;
      if (mode === 'dtf' && a >= 0.02) { br = bg = bb = 255; }
      o[p] = data[p] * a + br * (1 - a); o[p + 1] = data[p + 1] * a + bg * (1 - a); o[p + 2] = data[p + 2] * a + bb * (1 - a); o[p + 3] = 255;
    }
    return o;
  }

  function paint(canvas, stage, w, h, data, fitW, mode, off) {
    var sh = el('shirt').value;
    var sr = parseInt(sh.slice(1, 3), 16), sg = parseInt(sh.slice(3, 5), 16), sb = parseInt(sh.slice(5, 7), 16);
    var full = document.createElement('canvas'); full.width = w; full.height = h;
    var fg = full.getContext('2d'), img = fg.createImageData(w, h);
    bthMix(data, img.data, mode, off, sr, sg, sb);
    fg.putImageData(img, 0, 0);
    var z = el('zoom').value, f = (fitW || w) / w;
    var scale = (z === 'fit' ? Math.min((stage.clientWidth - 2) / (w * f), (stage.clientHeight - 2) / (h * f), 1) : +z) * f;
    var dw = Math.max(1, Math.round(w * scale)), dh = Math.max(1, Math.round(h * scale));
    if (scale >= 1) {
      canvas.width = w; canvas.height = h; canvas.getContext('2d').drawImage(full, 0, 0);
      canvas.style.imageRendering = 'pixelated';
    } else {
      // Shrinking a dot pattern in one step skips most pixels and makes the
      // dots look harsher and sparser than they print. Halve repeatedly so
      // every step averages, which is what the eye does from a few feet away.
      var dpr = window.devicePixelRatio || 1, tw = Math.min(w, Math.round(dw * dpr)), th = Math.min(h, Math.round(dh * dpr));
      var src = full, cw = w, ch = h;
      while (cw / 2 >= tw && ch / 2 >= th) {
        var nw = Math.round(cw / 2), nh = Math.round(ch / 2), step = document.createElement('canvas');
        step.width = nw; step.height = nh;
        var sg2 = step.getContext('2d'); sg2.imageSmoothingQuality = 'high'; sg2.drawImage(src, 0, 0, cw, ch, 0, 0, nw, nh);
        src = step; cw = nw; ch = nh;
      }
      canvas.width = tw; canvas.height = th;
      var cg = canvas.getContext('2d'); cg.imageSmoothingQuality = 'high'; cg.drawImage(src, 0, 0, cw, ch, 0, 0, tw, th);
      canvas.style.imageRendering = 'auto';
    }
    canvas.style.width = dw + 'px'; canvas.style.height = dh + 'px';
    canvas._full = full; // full resolution, for the magnifier
    canvas._off = off;   // which background the loupe should sit on
  }

  /* ---------- magnifier: same spot on both sides, real pixels ---------- */
  // The halftoned side is shown at 1 file pixel per screen pixel (at 2x output
  // that is the print at 600 DPI), and the original side covers the same patch
  // of the print, so the two loupes always line up.
  function loupe(e) {
    if (cur < 0 || !items[cur].out) return;
    var c = e.currentTarget.querySelector('canvas:not(.ht-loupe)'), r = c.getBoundingClientRect();
    var fx = (e.clientX - r.left) / r.width, fy = (e.clientY - r.top) / r.height;
    if (fx < 0 || fy < 0 || fx > 1 || fy > 1) { hideLoupe(); return; }
    var dpr = window.devicePixelRatio || 1, L = 240;
    [['cin', 'l1', 's1'], ['cout', 'l2', 's2']].forEach(function (p) {
      var src = el(p[0]), lc = el(p[1]), st = el(p[2]), full = src._full;
      if (!full) return;
      var outFull = el('cout')._full, k = full.width / outFull.width; // in-pane px per out px
      // 1 output px per screen px, but never less than 3x what the pane shows
      // (a small file is already near 1:1 at Fit, so the loupe looked like a hole).
      var shown = el('cout').getBoundingClientRect().width / outFull.width;
      var span = Math.min(L, L / (3 * shown)) * k; // file pixels covered on this side
      lc.width = L * dpr; lc.height = L * dpr;
      var g = lc.getContext('2d');
      g.imageSmoothingEnabled = k < 1; // stretch the original smoothly, show dots crisp
      if (src._off) { g.fillStyle = '#fff'; g.fillRect(0, 0, lc.width, lc.height);
        g.fillStyle = '#c9ccd4';
        for (var gy = 0; gy < lc.height; gy += 10) for (var gx = 0; gx < lc.width; gx += 10)
          if (((gx / 10) + (gy / 10)) % 2 === 0) g.fillRect(gx, gy, 10, 10);
      } else { g.fillStyle = el('shirt').value; g.fillRect(0, 0, lc.width, lc.height); }
      g.drawImage(full, fx * full.width - span / 2, fy * full.height - span / 2, span, span, 0, 0, lc.width, lc.height);
      var sr = src.getBoundingClientRect(), str = st.getBoundingClientRect();
      lc.style.left = (sr.left - str.left + st.scrollLeft + fx * sr.width - L / 2) + 'px';
      lc.style.top = (sr.top - str.top + st.scrollTop + fy * sr.height - L / 2) + 'px';
      lc.style.display = 'block';
    });
  }
  function hideLoupe() { el('l1').style.display = el('l2').style.display = 'none'; }
  ['s1', 's2'].forEach(function (id) {
    el(id).addEventListener('mousemove', function (e) { if (el('zoom').value === 'fit') loupe(e); else hideLoupe(); });
    el(id).addEventListener('mouseleave', hideLoupe);
  });
  function paintBoth() {
    if (cur < 0) return;
    var it = items[cur];
    var mode = el('left').value;
    el('lefth').textContent = mode === 'dtf' ? 'Original, as DTF prints it today (white underbase)' : 'Original, as designed';
    /* ORIGINAL is the file and nothing else: `it.orig`, not `it.data`, so
       neither the background removal nor the garment color touches it, and it
       is always on the checkerboard. Everything this tool does shows up on the
       halftoned side, which is what makes a before and after worth looking at. */
    paint(el('cin'), el('s1'), it.w, it.h, it.orig, 0, mode, true);
    if (it.out) paint(el('cout'), el('s2'), it.out.w, it.out.h, it.out.data, it.w, 'design', shirtOff);
    else { var c = el('cout'); c.width = c.height = 0; }
  }
  window.addEventListener('resize', function () { if (el('s1').offsetParent) paintBoth(); });

  // Called by btSwitchTab(): canvases sized while the pane was hidden measure 0.
  window.bthShow = function () { paintBoth(); };

  /* ---------- export ---------- */
  /* The shop settings are shared; the print size and the background pass are
     per file. A file that is not on screen has to bring its own, or Download all
     sizes it like the selected one and keeps whatever background state it had
     when it was last on screen. */
  function exportSettings(it) {
    var s = S();
    if (it !== items[cur]) s.dpi = it.w / (+it.inches || +(it.w / (it.dpi || 300)).toFixed(2));
    return s;
  }
  async function exportItem(it) {
    if (it.srcKey !== bthSrcKey()) bthApplyBg(it, true);
    var s = exportSettings(it), key = (it.srcKey || 'raw') + '|' + JSON.stringify(s);
    if (!it.out || it.outKey !== key) { busyLabel = 'Halftoning ' + it.name + '…'; it.out = await runHalftone(it, s); it.outKey = key; busyLabel = ''; }
    var c = document.createElement('canvas'); c.width = it.out.w; c.height = it.out.h;
    c.getContext('2d').putImageData(new ImageData(it.out.data, it.out.w, it.out.h), 0, 0);
    var blob = await new Promise(function (r) { c.toBlob(r, 'image/png'); });
    var bytes = setPngDpi(new Uint8Array(await blob.arrayBuffer()), s.dpi * s.scale);
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([bytes], { type: 'image/png' }));
    a.download = it.name + '-halftone.png';
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 10000);
  }
  el('dl').addEventListener('click', async function () { if (cur >= 0) { await exportItem(items[cur]); report(items[cur], S()); } });
  el('dlall').addEventListener('click', async function () {
    for (var i = 0; i < items.length; i++) { status('Exporting ' + (i + 1) + ' of ' + items.length + '…'); await exportItem(items[i]); await new Promise(function (r) { setTimeout(r, 300); }); }
    status('Done. ' + items.length + ' files downloaded.');
  });

  /* ---------- PNG DPI (pHYs) ---------- */
  var CRC = (function () { var t = new Uint32Array(256); for (var n = 0; n < 256; n++) { var c = n; for (var k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; t[n] = c >>> 0; } return t; })();
  function crc32(b) { var c = 0xffffffff; for (var i = 0; i < b.length; i++) c = CRC[(c ^ b[i]) & 255] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; }
  function readPngDpi(b) {
    if (b[0] !== 0x89 || b[1] !== 0x50) return null;
    var p = 8, dv = new DataView(b.buffer, b.byteOffset);
    while (p + 8 < b.length) {
      var len = dv.getUint32(p), type = String.fromCharCode(b[p + 4], b[p + 5], b[p + 6], b[p + 7]);
      if (type === 'pHYs' && b[p + 16] === 1) return Math.round(dv.getUint32(p + 8) * 0.0254);
      if (type === 'IDAT') break;
      p += 12 + len;
    }
    return null;
  }
  function setPngDpi(b, dpi) {
    var ppm = Math.round(dpi / 0.0254), chunk = new Uint8Array(21), dv = new DataView(chunk.buffer);
    dv.setUint32(0, 9); chunk.set([0x70, 0x48, 0x59, 0x73], 4);
    dv.setUint32(8, ppm); dv.setUint32(12, ppm); chunk[16] = 1;
    dv.setUint32(17, crc32(chunk.subarray(4, 17)));
    var parts = [b.subarray(0, 33), chunk], p = 33, bv = new DataView(b.buffer, b.byteOffset);
    while (p < b.length) {
      var len = bv.getUint32(p), type = String.fromCharCode(b[p + 4], b[p + 5], b[p + 6], b[p + 7]);
      if (type !== 'pHYs') parts.push(b.subarray(p, p + 12 + len));
      p += 12 + len;
    }
    var n = 0; parts.forEach(function (x) { n += x.length; });
    var out = new Uint8Array(n), o = 0;
    parts.forEach(function (x) { out.set(x, o); o += x.length; });
    return out;
  }
})();
</script>
</div>
    <?php
    return ob_get_clean();
}
