/**
 * Reset to recommended must set the sliders to what the sliders ship with.
 *
 *     node tests/defaults.test.js
 *
 * BTH_DEFAULTS is a second copy of the numbers already written as `value=`
 * on each input. Two copies drift: somebody tunes a default after a press
 * test, misses the map, and the reset button quietly restores the old
 * numbers. This fails when they disagree.
 */
const fs = require('fs'), path = require('path');
const src = fs.readFileSync(path.join(__dirname, '../bt-halftoner/includes/halftoner.php'), 'utf8');

let fails = 0;
const ok = (l, c, x) => { console.log((c ? '  PASS  ' : '  FAIL  ') + l + (x !== undefined ? '   ' + x : '')); if (!c) fails++; };

const m = src.match(/var BTH_DEFAULTS = \{([\s\S]*?)\};/);
if (!m) { console.error('no BTH_DEFAULTS'); process.exit(1); }
const defaults = {};
for (const pair of m[1].matchAll(/(\w+):\s*'([^']*)'/g)) defaults[pair[1]] = pair[2];
ok('the defaults map was found', Object.keys(defaults).length > 0, Object.keys(defaults).join(' '));

// Each id's control in the markup, and the value it ships with.
for (const id of Object.keys(defaults)) {
  const tag = src.match(new RegExp('<(input|select)[^>]*id="bth-' + id + '"[^>]*>'));
  if (!tag) { ok('bth-' + id + ' exists in the markup', false); continue; }
  if (tag[1] === 'select') {
    // a select's default is the option carrying `selected`
    const sel = src.slice(src.indexOf(tag[0])).match(/<option[^>]*selected[^>]*value="([^"]*)"|<option[^>]*value="([^"]*)"[^>]*selected/);
    ok('bth-' + id + ' select default matches', sel && (sel[1] || sel[2]) === defaults[id], 'map=' + defaults[id]);
    continue;
  }
  const v = tag[0].match(/value="([^"]*)"/);
  ok('bth-' + id + ' ships as ' + defaults[id], v && v[1] === defaults[id], 'markup=' + (v ? v[1] : 'none'));
}

// The numbers Dillon's press test settled on. If one of these changes, it is a
// deliberate decision and this line changes with it.
ok('smallest dot is still 0.8 mm', defaults.min === '0.8');
ok('smallest gap is still 0.6 mm', defaults.gap === '0.6');
ok('lines per inch is still 15',   defaults.lpi === '15');

// Reset must also clear what it sets, or the saved value wins on reload.
const reset = src.match(/function bthReset\(\)[\s\S]*?\n  \}/);
ok('reset clears the saved slider values', !!reset && /localStorage\.removeItem\('bth-' \+ id\)/.test(reset[0]));
for (const key of ['bth-bgon', 'bth-bgauto', 'bth-bgcol']) {
  ok('reset clears ' + key, !!reset && reset[0].includes("removeItem('" + key + "')"));
}
ok('reset turns background removal off', !!reset && /el\('bgon'\)\.checked = false/.test(reset[0]));
ok('reset re-runs the halftone', !!reset && /bthBgChanged\(\)/.test(reset[0]));
ok('reset says it happened', !!reset && /status\(/.test(reset[0]));

console.log(fails ? '\n' + fails + ' FAILED' : '\nall passed');
process.exit(fails ? 1 : 0);
