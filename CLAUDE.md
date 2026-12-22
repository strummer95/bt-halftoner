# BT Halftoner

Boomer T's DTF halftoner. Turns the partly transparent parts of a design into printed dots, screen
print style. Shortcode `[bt_halftoner]`; BT Portal shows it under **Other > Halftoner** whenever the
shortcode exists (BT Portal 0.60.0+, same pattern as the Quote tab and BT Quote).

- Site: boomerts.com (AWS Lightsail Bitnami WordPress, NOT IONOS; Boomer T's is a separate company
  from Duck and Rabbit Co.)
- Current version: **0.6.1**. Constant `BTH_VERSION`, prefix `bth_`, element ids `bth-`.
- Repo: `strummer95/bt-halftoner` (must stay **public**: the updater reads `manifest.json` through
  `api.github.com` without a token).

## Release process

Same as every BT plugin. Dillon works only through the WordPress dashboard. Four places must match
or WordPress loops on an update it already has:

1. `Version:` in the `bt-halftoner/bt-halftoner.php` header
2. `BTH_VERSION` in the same file
3. `version` in `manifest.json`
4. The version inside the zip

Run `php tests/release.test.php` before committing: it checks all four spots agree, both zips
exist and declare the right version inside, and the manifest still parses.

**`changelog` in `manifest.json` is ONE HTML STRING, not a list.** Releases 0.5.1, 0.5.2 and
0.5.3 each prepended an entry to it as though it were a list, which exploded the history into
7,935 single-character entries and took the file from 8 KB to 74 KB. The version and the
download URL stayed correct, so updates kept working and nothing looked wrong until somebody
opened the Updates panel. Prepend with string concatenation. The release test fails on that
shape. bt-portal and bt-catalog were hit by the same mistake on the same day.

Steps: edit under `bt-halftoner/`, bump both, `php -l` touched files, build `bt-halftoner-X.Y.Z.zip`
and plain `bt-halftoner.zip` at the repo root (zip the folder, not its contents, exclude `.DS_Store`),
update `manifest.json` (`version`, versioned raw `download_url`, prepend a plain-language changelog
entry for shop staff), commit, push to `main`. Dillon: **BT Halftoner > Check for updates**, then
**Plugins > Update Now**.

`includes/bt-admin.php` is byte-identical across the BT plugins (`bt_admin_updates_panel()`, guarded
by `function_exists`). Do not fork it. The updates panel is the last thing on the plugin's own
top-level admin page; never a separate Updates submenu.

## How it works

**Browser only:** no REST, no table, no upload, nothing stored. The engine runs in a Web Worker built
from `htEngine.toString()`. Access: the portal login when BT Portal is active, else a signed-in user
with `edit_posts` (`bth_user_can_use()`).

- **Why it exists.** DTF puts white underbase under any inked pixel, so 50% red prints as pink, not
  as red blended into the shirt. Commercial halftone tools keep the design solid and punch holes in
  it. Dillon wants the opposite, screen print style: solid stays solid, the fade becomes dots of
  full-strength ink that shrink to nothing.
- **Output rule, do not break it:** every pixel is alpha 0 or 255. Dot colour is the pixel's own
  un-premultiplied RGB (decoded with `premultiplyAlpha:'none'`), so a faded red is dots of real red.
- Dot area is linear in opacity: `radiusFor()` inverts the coverage of a round dot clipped by its
  cell (full cover only at r = sqrt(0.5) of the cell). Alpha is averaged over each cell; at or above
  "Solid above" (default 97) a pixel prints solid. **Below the smallest dot, dots stop shrinking and
  thin out instead**: a min-size dot in a fraction a/covMin of cells (repeatable per-cell hash). The
  first build dropped those cells outright and Dillon saw a hard cut-off ring; do not go back to that.
- **Limits are physical, in mm (0.2.0)**, because DTF powder will not stick to a dot without enough
  white under it, and a too-narrow hole fills in. Dillon's first real test at 50 LPI with a % minimum
  printed dots far too small. `minDotMm` (default 0.5) -> `rMin`/`covMin`; `minGapMm` (default 0.6):
  the hole between four dots is 2*(sqrt(.5) - r) cells, so above `covGap` a cell prints solid.
  `covFor(r)` is the analytic inverse of `radiusFor()`. Default LPI 25 so 0.5 mm dots have room to
  grow. Slider values (lpi, angle, min, gap, solid) persist in localStorage `bth-<id>`.
- **Shop test result (0.2.1)**, pressed on white at 100% and at 10" (x1.396): dots broke up below
  ~0.5 mm (0.42 patchy, 0.56 clean); holes under ~0.5 mm plugged (0.42 faint, 0.56 to 0.6 open);
  lines held to 0.3 mm, 0.2 weak. Hence defaults 0.5 / 0.6. A saved `bth-gap` of the old 0.4 default
  is dropped once (`bth-v021`).
- **0.2.2, Dillon's read of the press test:** at actual size nothing under 0.7 mm is safe and 0.8 mm
  is a lot better (the 10" sheet's "0.5" column, really 0.70 mm, was OK). Default `minDotMm` 0.8,
  default LPI 15 (pitch 1.69 mm): at 25 LPI an 0.8 mm dot already covers ~49% of its cell and the
  0.6 mm gap rule goes solid at ~53%, so there was almost no growing range. At 15 LPI it is ~18% to
  ~85%. Saved values equal to the old defaults are dropped once (`bth-v022`).
- **Dot test sheet (0.2.0)**: link under the sliders builds a 600 DPI black PNG of dots, holes and
  lines at 0.2 to 1.5 mm, hard-edged like a real output. It is how the shop finds its two numbers.
- **Preview downscaling matters.** Shrinking the dot pattern in one `drawImage` step skips pixels and
  made the dots look harsh with a solid core. `paint()` halves repeatedly so each step averages. Left
  preview modes: As designed (default, the goal) and As DTF prints it today (fade toward white).
- Output defaults to 2x pixels (300 DPI in, 600 DPI out, same print size) because at 300 DPI / 45 LPI a
  cell is 6.7px and dots come out as blocky crosses. The pHYs chunk is written so RIPs size it right.
- BT Portal's `btSwitchTab()` calls `window.bthShow()` to redraw, since a canvas fitted while its pane
  was hidden is 0 wide. Keep that name; the portal depends on it.
- **Magnifier (0.1.1).** At Fit the averaged preview makes a halftone look like the original, and
  Dillon reported "it didn't do anything" on a gradient. Hovering either stage shows a loupe on both
  sides at the same print spot: halftoned at 1 file px per screen px, original covering the same area.
  `paint()` keeps the full-res composite on `canvas._full` for it. Stage background is a checkerboard
  so empty space is not read as white ink.
- **Shirt swatches (0.1.2)** sit above the previews (`SHIRTS` list + `Other…` colour input
  `#bth-shirt`, remembered in localStorage `bth-shirt`). The sidebar picker was missed entirely.
  Loupe magnification is at least 3x the pane, else a small file looked like a hole in the preview.
- **Illustrator gradients to 0% opacity** also interpolate colour toward the 0% stop's colour (white
  by default), so the faint end is light grey ink. That is in the file, not a bug here; the fix is
  the stop colour in Illustrator.
- Only transparency is dotted. An image with no alpha (JPG) is left solid and the status line says so.

## Several files (0.6.1)

The shop settings are shared by every loaded file; **print size and the background pass are per
file**. A typed print size is kept on the item (`it.inches`). `exportItem()` must not assume the
file is the one on screen: it re-derives a stale background (`srcKey`) and takes its own DPI from
`exportSettings(it)`. `addFiles()` copies the FileList before its first await, because the picker's
list is live and is cleared right after the call.

## Background removal (0.3.0 to 0.5.0)

For art that arrives on a flat background - an AI render on black, a JPG - there is nothing to dot
until the background is gone. `bthRemoveBg()` in `halftoner.php`, tested by `tests/remove-bg.test.js`.

- **Remove a background colour means remove all of it.** 0.3.0 only cleared background reachable from
  the border, to protect art whose enclosed dark is an outline; the counters of a B and a D stayed
  black and Dillon said flatly that was not acceptable. The connectivity rule and its toggle are gone
  and are not coming back.
- **Two gates, not a ramp.** At or below Background tolerance a pixel is background and is cleared;
  at or above Artwork starts at it is artwork and is left untouched; between the two its alpha IS the
  measured distance from the background colour. A single gate loose enough to reach a glow also walks
  through solid artwork and empties it.
- **Distance is max-channel, not Euclidean.** Euclidean under-estimates alpha and recovered a glow
  only to 153 of 220.
- Then it is **un-composited** (`C_true = (C_obs - C_bg*(1-a)) / a`). A glow is the art already mixed
  with the background, so lifting the alpha without undoing that mix leaves a muddy glow.
- **Artwork starts at is the control that matters on busy art, and it works downward:** LOWER it to
  keep more solid. At 60% every dark and mid tone on a black background falls in the ramp and is
  turned into faint near-transparent ink, which then dots away to nothing - that is what ate the
  feather detail in the doves on the church design. The hint said the opposite in 0.3.x; it was
  corrected, and the slider was renamed from a threshold to "Artwork starts at" for the same reason.
- Items keep `orig`, the pristine decoded pixels, so every pass re-reads the original rather than
  compounding.

## The left pane is the file. Everything else is the right pane. (0.5.1, 0.5.2)

`paint()` used to composite every pixel onto the shirt colour and write alpha 255, on BOTH panes.
Remove a black background while the shirt swatch is black and the cleared pixels are repainted
black: the two panes are identical and the tool looks broken. Dillon reported exactly this, then
said what the rule should be - **the original should always be unaffected.**

- **ORIGINAL draws `it.orig`**, the pristine decoded pixels, with `off = true` (checkerboard).
  Neither the garment colour nor the background removal can touch it. Every item must therefore
  carry `orig`; the built-in test square did not, and `tests/garment-preview.test.js` now fails if
  any `items.push` site forgets it.
- **HALFTONED draws `it.out.data`** (background removed, then halftoned) on the garment colour.
  The two panes differ by exactly what the tool did, which is the whole point of showing two.
- `bthMix(data, o, mode, off, sr, sg, sb)` is pure and tested. `off` is the only path that keeps the
  file's own alpha; it is what lets the checkerboard read as "nothing prints here".
- "Shirt" is **Garment color** (0.5.2). A checkerboard swatch leads the row, value `none`, persisted
  as `bth-shirt` = `none`. Visible strings are American spelling; identifiers such as `bthBgColour`
  were left alone.
- 0.5.1 had an auto-switch (`bthShirtTooClose`) that flipped the preview to no-shirt when the garment
  matched the background being removed. 0.5.2 removed it: once the left pane always shows the raw
  file, it answered nothing and overrode a deliberate garment choice.

## Resolution: LPI is the detail control, not the dot size (0.5.1)

Dillon: changing the smallest dot from one end to the other "barely changes the doves' wings".
Measured against the real engine at his settings (12 LPI, 192 DPI input):

| opacity | 0.20 mm min: ink / widest dot | 2.00 mm min: ink / widest dot |
|---|---|---|
| 10% | 10.0% / 0.79 mm | 12.2% / 2.05 mm |
| 25% | 24.5% / 1.26 mm | 28.1% / 2.05 mm |
| 50% | 48.9% / 1.72 mm | 51.2% / 2.05 mm |
| 75% | 72.7% / 3.84 mm | 73.1% / 3.84 mm |

The dots really do change size; **ink coverage barely moves, because coverage tracks opacity by
design**, and above 50% the two are identical. That is why the slider looks inert. It sets where dots
stop shrinking and start thinning out - nothing else.

Detail is bounded by the cell: at 12 LPI the cell is 2.12 mm and a 1.4" dove is 17 cells wide, so
feather detail cannot survive at any dot size. 40 LPI gives 56 cells, but the cell is then 0.64 mm,
smaller than the 0.8 mm minimum dot, so every cell goes solid. **That tension is real and physical**,
and the two ways out are to leave fine detail solid (lower Artwork starts at) or to print bigger.
`bthGrid()` puts the cell size and the cell count in the status line so it is visible rather than
guessed. Do not "fix" the slider; it is not broken.

## The core concept: a fine screen, only smoother (0.6.0)

Dillon, Dec 2026: "you need understand the core concept... it should basically make the
artwork, look screenprintined, on fine mesh ... but a lttile better, a litter more natural
and nice looking ... like smoother".

Two things were stopping that. Both were measurable, so neither was a matter of taste.

**1. The faint end was speckly: white noise clumps.** Below the smallest printable dot the
dots stop shrinking and thin out, and which cells kept one was `hash(i, j)` - white noise.
White noise puts three dots in one corner and leaves a bare patch beside it, which in a
fade reads as grain and blotches, not as a screen.

`buildBlueNoise()` builds a 64x64 wrap-around tile by **void-and-cluster** (Ulichney 1993):
move the dot from the tightest cluster into the largest void until neither moves, then rank
every cell by the order it leaves, or joins, that pattern. The energy field is kept
incrementally - one Gaussian splat per change - so it is a few million operations **once per
worker**, not per image. `bn(i, j)` replaces `hash()` in both thinning branches. Measured on
a flat area over 5 mm tiles, patch-to-patch variation:

| opacity | 0.5.6 (white) | 0.6.0 (blue) |
|---|---|---|
| 5% | 51.8% | 24.7% |
| 8% | 36.3% | 18.2% |
| 12% | 21.0% | 12.4% |

Ink accuracy improved with it (5.4% -> 5.0% at 5% opacity). `hash()` is kept; nothing uses
it now, but it is the thing to compare against if this is ever revisited.

**2. The shadow end was a cliff, and that is the bigger one.** The moment the gaps between
dots would close, the cell printed flat solid. At the defaults that is 84% ink at 85%
opacity and **100% at 90%** - a hard line straight across a gradient, which is exactly what
a screen print does NOT do.

A real screen does the mirror image of the highlight end: the dots merge and what is left
is white specks that shrink and then thin out. So above `covGap` the cell now prints solid
with a **hole**, sized by the same `radiusFor()` inversion applied to the uninked share
`1 - a`; once the hole reaches `minGapMm` it stops shrinking and thins out on the same blue
noise. The tone curve is now straight to the top: 70->69.6, 80->79.3, 85->84.4, 90->89.4,
95->94.0.

- `cellInfo()` returns a **kind**: 0 dot, 1 solid-with-a-hole, 2 solid. A hole never reaches
  past its own cell, so the pixel's own cell decides it alone; dots still ask the ring of
  neighbours, and a dot beside a solid cell can only ever add ink.
- `covHoleMin = covFor(rHoleMin)` is the hole's equivalent of `covMin`.
- **The output guarantee is untouched**: every pixel is still alpha 0 or 255.
- `bthRangeText()` had to change with it - past the handover it is no longer "solid", so it
  now reads "Above 85% they merge, and 0.60 mm holes thin out to solid."

`tests/smooth.test.js` pins both against the real engine and **fails nine ways on 0.5.6**.
The evenness thresholds sit between what white noise manages and what blue noise does, so
it is a real regression test rather than a snapshot.

## The dot-size range, and the print size box (0.5.5, 0.5.6)

Two questions from Dillon on the same afternoon, both about sizes, both answered by
putting a number on screen instead of leaving it to be inferred.

**"i was pciture the dots maybe varying in size too .... to get a better fade out effect,
and notice this may not do that."** They do vary. Measured on the real engine at the
defaults (15 LPI, 0.8 mm min, 0.6 mm gap, 300 DPI in), a flat patch at each opacity:

| opacity | ink cover | widest dot |
|---|---|---|
| 10% | 11.1% | 0.80 mm |
| 20% | 19.6% | 0.89 mm |
| 30% | 29.5% | 1.06 mm |
| 50% | 49.1% | 1.35 mm |
| 70% | 68.3% | 1.61 mm |
| 90% | 98.9% | solid |

- `bthDotRange(s)` returns `{minMm, maxMm, solidAt}`: the smallest dot, the widest one that
  still has a legal hole around it, and the opacity above which the cell prints solid
  (`covFor(rGap)`, or **Solid above** if that is lower). `bthRangeText()` words it.
- It appears **under Lines Per Inch, live while dragging**, and in the status line.
- **Its cell maths is a second copy of the engine's**, deliberately: `htEngine()` is
  stringified into a Web Worker, so nothing inside it can be called from the page.
  `tests/dot-range.test.js` keeps the two honest by running the real engine at four
  settings and checking the predicted ceiling is where the output actually goes solid.
- **A LOWER LPI gives a WIDER spread of dot sizes** - 12 LPI is 0.80 to 2.39 mm and holds
  dots to 91%; 20 LPI is 0.80 to 1.20 mm and goes solid at 70%. That is the opposite of
  what a detail slider implies, which is the reason it has to be on screen. It is the same
  physical tension as the 0.5.1 note: at a high LPI the cell approaches the minimum dot and
  there is nowhere to grow.

**"im used to wanting 300ppi for printing... but it seems like a lower number gets smaller
dots"**, then **"cuz at 50... its making the dots smaller, even though i didnt change the
smallest dot setting."** He read the screen correctly; the conclusion is wrong, which is
the worst place to leave somebody.

Every size in this tool is in millimetres, and **Image DPI is what converts millimetres to
pixels**. So a low Image DPI really does make the dots fewer pixels across. It does not
make them smaller. A 1500 px file at 25% opacity, straight off the engine:

| Image DPI | prints | dot |
|---|---|---|
| 300 | 5.0&Prime; | 23 px = 0.97 mm |
| 150 | 10.0&Prime; | 12 px = 1.02 mm |
| 50 | 30.0&Prime; | 4 px = 1.02 mm |

Same millimetres, same ink coverage. The preview is in pixels, so the dots shrink on
screen - and the artwork beside them grew by the same six times, which is the entire
effect. Print it at the size it is really going on the shirt and nothing was gained; export
300 DPI art as 50 and the RIP lays it down six times too big.

0.5.5 answered that with a paragraph of hint text. **0.5.6 removed the box**, which is the
real fix: Dillon, reading that hint, said "oh... image dpi is just the images native default
ppi? dont make the editable thats dumb... i thgouth that was what i was setting the output
at.." A file's own resolution is a fact about the file, and a typing box labelled DPI
directly above a dropdown labelled Output resolution reads as the output control.

- What you set is **Print size**, in inches wide. `curDpi()` derives `dpi = it.w / inches`
  and `S()` reads that; the engine still works in DPI, because that is how millimetres
  become pixels.
- Loading a file seeds the print size from the file's own resolution - the only measurement
  of it anyone has. A file stating none is sized as if it were 300 DPI and the hint says
  outright that it is a guess.
- `sizeHint()` reports what the file claims, and when the size you set disagrees, what that
  resolution would have been. The output dropdown names the DPI it will export at.
- **Print size is not in `BTH_DEFAULTS`**: it belongs to the file, not to the shop's press
  settings, so Reset returns it to the file's own reading rather than to a number.
- `tests/print-size.test.js` keeps the invariant that caused the confusion - a bigger print
  size means fewer pixels per dot, identical millimetres, identical coverage - and asserts
  no editable DPI field survives and nothing still reads one.

## A dark color on a black background is not background (0.5.4)

Dillon, Dec 2026, on a Merry Christmas design: "the halftoner tool missed some stuff here".
The lit faces of a gold star printed solid; the shaded faces broke into half-coverage orange
dots, with a hard edge between them that is nowhere in the artwork.

**The halftoner did nothing wrong. Background removal did it**, and it is the doves' feathers
again in a new costume:

- The shaded gold measures `rgb(130, 74, 4)`. Max-channel distance from black is **0.51**,
  under the 0.60 default for **Artwork starts at**, so it lands in the ramp.
- It gets alpha 0.51, is un-composited to `rgb(255, 145, 8)` - which is why **the dots are
  BRIGHTER than the solid gold beside them**. That brightening is the diagnostic: dots that
  are more saturated than their surroundings mean the ramp, not the halftone.
- 51% alpha then halftones to 51% coverage, exactly as it should.
- The fix is the documented one: **LOWER Artwork starts at.** At 50% that gold is solid again.

Nothing about the algorithm changed in 0.5.4. What changed is that the tool now SAYS so:
`bthRampShare(orig, out)` counts pixels whose alpha removal **lowered without clearing**
(comparing against `orig` is what keeps a file's own soft alpha out of the count), and
`report()` appends the share plus which way to move the control once it is over 3%.

This is the second time the same cause has been read as the tool being broken, and both times
the preview could not show it: the original pane is the raw file and the halftoned pane shows
the end of the chain, so the middle step is invisible by construction. That is why it belongs
in the status line. `tests/dark-on-black.test.js` pins the real numbers off Dillon's screenshot.

## The halftone cache must key on the pixels, not the settings (0.5.3)

`run()` and `exportItem()` both skip the work when `it.outKey` still matches. That key was
`JSON.stringify(S())` - the **halftone** settings alone. Background removal changes `it.data`, not
`S()`, so ticking Remove background left the key unchanged and the cached result built from the
pre-removal pixels was handed straight back: the background did not come off the halftoned side, and
a downloaded PNG could carry it too.

- `bthApplyBg()` stamps `it.srcKey` on **both** paths (`'raw'`, or `bthSrcKey()` =
  `bg:<tol>:<keep>:<auto|#hex>`), and both cache sites key on `it.srcKey + '|' + JSON.stringify(s)`.
- **Any new way of deriving `it.data` has to extend `bthSrcKey()`**, or it inherits this bug.
- It hid from 0.3.0 to 0.5.1 because the ORIGINAL pane drew `it.data`: something visibly changed when
  the box was ticked, just not the side that mattered. Making the original pane the raw file (0.5.2)
  is what exposed it, which from Dillon's seat looked like the tool getting worse, not better.
- `tests/stale-output.test.js` runs the real engine over both key formulas and asserts the old one
  reuses a stale result while the new one does not. A static check alone would not have caught this.

## Working notes

Compact UI, text 13px or larger. Brand navy `#27267e`, pink `#e535ab`, Oswald. Terse, results-first.
