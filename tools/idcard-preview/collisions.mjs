#!/usr/bin/env node
/**
 * Text-collision gate for the ncda-portrait layout.
 *
 * The card is typeset by hand in SVG: there is no line-box model, no reflow and
 * no overflow warning, so a single font-size bump can silently push one line's
 * ink into its neighbour's. This tool makes that mechanical instead of visual.
 *
 * For EVERY <text> node on both faces it:
 *   1. renders that node ALONE, black on white, through the same headless-Chrome
 *      rasteriser and at the same 638x1012 scale as render.mjs (the rest of the
 *      drawing is hidden with `visibility:hidden`, so metrics, inherited font
 *      properties, text-anchor and letter-spacing are exactly the ones the real
 *      render uses — no re-implementation of text layout),
 *   2. measures the node's INK: the pixel mask at >= 25% coverage and its bbox,
 *   3. asserts, for every pair, that the two do not collide,
 *   4. asserts no node's ink intrudes into a RESERVED zone (edge bars, chip bar,
 *      photo frame, QR field, caduceus emblem), and
 *   5. asserts every RULE the layout draws — the navy hairline between the two org
 *      names on each face — keeps MIN_RULE_CLEARANCE px of clear card from every
 *      text node that passes over or under it.
 *
 * Step 5 exists because of a hole this tool shipped with. A hairline is a <line>,
 * not a text node, so the first version treated it as neither text nor zone and
 * happily reported "zero overlaps" while the Devanagari org name's matras ran
 * straight through the rule on BOTH faces. Anything the layout draws that text can
 * hit has to be an obstacle, so rules are now derived from the markup (position and
 * stroke-width read off the element, never hardcoded) and clearance — not merely
 * non-intersection — is what is asserted: a glyph one pixel off a rule reads as
 * touching it in print.
 *
 * The caduceus emblems were the SAME hole one class over: an <image>, so neither
 * text nor zone nor rule, sitting directly to the left of the org-name block on
 * both faces. They are RESERVED zones now (step 4) — see the note on RESERVED.
 *
 * Two collision measures are reported because they answer different questions:
 *   INK OVERLAP  — the two nodes actually share a pixel. This is a defect on any
 *                  card, always, and it is what sets the exit code.
 *   BBOX OVERLAP — their bounding boxes intersect while their ink may not (one
 *                  line's descender reaching into the x-gap between the next
 *                  line's glyphs). Reported with the intersecting rectangle and
 *                  the ink clearance so crowding is visible before it becomes a
 *                  collision; it sets the exit code too unless the pair is in
 *                  ALLOWED_BBOX_TOUCH, which exists ONLY for pairs where the
 *                  interleave is the design (and each entry says why).
 *
 * Usage:
 *   node collisions.mjs [--layouts <dir>] [--out <dir>] [--verbose]
 * Exit code 0 = clean, 1 = at least one collision or intrusion.
 */
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { readFileSync, mkdirSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { substitute, shoot } from './render.mjs';

const __dirname = dirname(fileURLToPath(import.meta.url));

// ---- args ----
const args = process.argv.slice(2);
const opt = (n, d) => { const i = args.indexOf(`--${n}`); return i === -1 ? d : args[i + 1]; };
const LAYOUT_DIR = opt('layouts', join(__dirname, '..', '..', 'resources', 'idcards', 'layouts', 'ncda-portrait'));
const OUT_DIR = opt('out', mkdtempSync(join(tmpdir(), 'idcard-collide-')));
const VERBOSE = args.includes('--verbose');
mkdirSync(OUT_DIR, { recursive: true });

const W = 638, H = 1012;

/** ink threshold: a pixel counts as ink at >= 25% glyph coverage (luma <= 191). */
const INK_LUMA = 191;

/**
 * Clear card a text node must leave around a drawn RULE, in px on the 638x1012
 * canvas (1 px ~ 0.085 mm). Five is the point at which the gap survives the
 * card's own print tolerance and still reads as air rather than as a touch.
 *
 * This MUST equal the $MIN in
 * tests/Feature/IdCards/NcdaPortraitLayoutTest::test_org_lockup_lines_clear_the_hairline_rule,
 * whose docblock says the two "agree to the pixel". They did not: this gate ran
 * at 4 while the PHPUnit test ran at 5, so a layout could pass the pixel-level
 * gate and fail the cheap one — the opposite of the intended relationship.
 * Aligned UP to the stricter of the two, because a gate that is looser than the
 * unit test proves nothing the unit test did not already.
 */
const MIN_RULE_CLEARANCE = 5;

/**
 * Rectangles no text may enter, as [x, y, w, h] plus the nodes explicitly
 * allowed inside. Every rectangle is the layout's own geometry, so if a bar or
 * slot moves this list must move with it.
 *
 * The caduceus emblems are here for the same reason the <line> rules became
 * obstacles: they are DRAWN ART that text can hit, and until they were listed
 * nothing on either side of the pipeline knew about them. The org-name block is
 * centred on x=350, so a rendered width over 2*(350 - emblemRight) puts the line
 * straight through the mark — 492 px on the front, 496 px on the back. See the
 * max_width note in config/id-cards.php: that is the constraint these two
 * rectangles enforce pixel-side.
 *
 * Both rects are transcribed from the <image> elements themselves —
 * front.svg `x="50" y="84" width="54" height="84"`, back.svg
 * `x="50" y="758" width="52" height="82"` — so moving a mark moves the zone.
 */
const RESERVED = {
  front: [
    { name: 'top edge bar', rect: [0, 0, 638, 60] },
    { name: 'bottom edge bar', rect: [0, 952, 638, 60] },
    // the chip bar is the परिचय पत्र band: that one line is what it exists for
    { name: 'chip bar', rect: [0, 228, 638, 50], allow: ['परिचय पत्र'] },
    { name: 'photo frame', rect: [196, 283, 230, 272] },
    { name: 'emblem', rect: [50, 84, 54, 84] },
  ],
  back: [
    { name: 'top edge bar', rect: [0, 0, 638, 36] },
    { name: 'bottom edge bar', rect: [0, 964, 638, 48] },
    { name: 'QR field', rect: [172, 361, 294, 294] },
    { name: 'emblem', rect: [50, 758, 52, 82] },
  ],
};

/**
 * Pairs whose BOUNDING BOXES are allowed to interleave (their INK still may not
 * touch — that is never allowed). Keyed by "<face>:<i>|<j>" text snippets.
 */
const ALLOWED_BBOX_TOUCH = [
  // (empty — the layout currently needs no exemption; keep it that way)
];

// ---------------------------------------------------------------- svg parsing
/**
 * XML comments are stripped BEFORE anything is parsed. front.svg's own comments
 * talk ABOUT the markup ("two <text> nodes"), and a bare `<text>` inside a
 * comment otherwise swallows the real element that follows it — which silently
 * drops that element from the check instead of failing loudly.
 */
const stripComments = (svg) => svg.replace(/<!--[\s\S]*?-->/g, '');

/**
 * Every <text> element in document order. The layout uses single-line <text>
 * nodes only (no <tspan>) — a contract LayoutSvgContractTest also depends on —
 * so a non-greedy element match is exact here.
 */
function textNodes(svg) {
  const out = [];
  const re = /<text\b([^>]*)>([\s\S]*?)<\/text>/g;
  let m;
  while ((m = re.exec(svg)) !== null) {
    const content = m[2].replace(/<[^>]*>/g, '').trim();
    out.push({ start: m.index, end: re.lastIndex, attrs: m[1], content, whole: m[0] });
  }
  return out;
}

/**
 * Every DRAWN rule, as a box, derived from the markup rather than transcribed:
 * a <line> is painted centred on its path, so a stroke-width w rule at y covers
 * y - w/2 .. y + w/2. Anything inside <defs> is a template (clip paths, gradient
 * stops, the guilloche pattern) and is never painted where text can hit it.
 */
function ruleBoxes(svg) {
  const body = svg.replace(/<defs\b[\s\S]*?<\/defs>/g, '');
  const out = [];
  for (const tag of body.match(/<line\b[^>]*>/g) || []) {
    const num = (name) => {
      const m = tag.match(new RegExp(`\\b${name}="(-?[\\d.]+)"`));
      return m ? parseFloat(m[1]) : null;
    };
    const [x1, y1, x2, y2] = [num('x1'), num('y1'), num('x2'), num('y2')];
    const w = num('stroke-width') ?? 1;
    if ([x1, y1, x2, y2].some((v) => v === null)) continue;
    out.push({
      name: `rule y=${y1}`,
      x0: Math.min(x1, x2) - w / 2,
      x1: Math.max(x1, x2) + w / 2,
      y0: Math.min(y1, y2) - w / 2,
      y1: Math.max(y1, y2) + w / 2,
    });
  }
  return out;
}

/** Rebuild the document with node #i tagged, and everything else made invisible. */
function probeSvg(svg, nodes, i) {
  const n = nodes[i];
  const tagged = `<text id="__probe"${n.attrs}>${n.whole.slice(n.whole.indexOf('>') + 1)}`;
  const doc = svg.slice(0, n.start) + tagged + svg.slice(n.end);
  const style = '<style>'
    + 'text,image,rect,circle,ellipse,line,path,polyline,polygon{visibility:hidden}'
    // <defs> must stay "visible": hiding the <rect> inside <clipPath id="cardClip">
    // empties the clip region, which clips the probe away and reports a blank card.
    + 'defs *{visibility:visible}'
    // id beats the element selector AND the fill presentation attribute
    + '#__probe{visibility:visible;fill:#000;stroke:none}'
    + '</style>';
  return doc.replace(/(<svg\b[^>]*>)/, `$1${style}`);
}

// ---------------------------------------------------------------- ink masks
const require = createRequire(import.meta.url);
function loadPng() {
  for (const base of [__dirname, process.env.IDCARD_NODE_MODULES].filter(Boolean)) {
    try { return require(require.resolve('pngjs', { paths: [base] })).PNG; } catch { /* next */ }
  }
  return require('pngjs').PNG;
}
const PNG = loadPng();

function inkMask(pngPath) {
  const img = PNG.sync.read(readFileSync(pngPath));
  const mask = new Uint8Array(W * H);
  let x0 = 1e9, y0 = 1e9, x1 = -1, y1 = -1, n = 0;
  for (let y = 0; y < H; y++) {
    for (let x = 0; x < W; x++) {
      const i = (img.width * y + x) << 2;
      const a = img.data[i + 3];
      // composite onto white so a transparent screenshot reads as background
      const r = (img.data[i] * a + 255 * (255 - a)) / 255;
      const g = (img.data[i + 1] * a + 255 * (255 - a)) / 255;
      const b = (img.data[i + 2] * a + 255 * (255 - a)) / 255;
      const luma = 0.2126 * r + 0.7152 * g + 0.0722 * b;
      if (luma <= INK_LUMA) {
        mask[y * W + x] = 1;
        n++;
        if (x < x0) x0 = x; if (x > x1) x1 = x;
        if (y < y0) y0 = y; if (y > y1) y1 = y;
      }
    }
  }
  return n ? { mask, x0, y0, x1, y1, n } : null;
}

const rectsIntersect = (a, b) => a.x0 <= b.x1 && b.x0 <= a.x1 && a.y0 <= b.y1 && b.y0 <= a.y1;

function inkOverlap(a, b) {
  if (!rectsIntersect(a, b)) return 0;
  let n = 0;
  const y0 = Math.max(a.y0, b.y0), y1 = Math.min(a.y1, b.y1);
  const x0 = Math.max(a.x0, b.x0), x1 = Math.min(a.x1, b.x1);
  for (let y = y0; y <= y1; y++) for (let x = x0; x <= x1; x++) if (a.mask[y * W + x] && b.mask[y * W + x]) n++;
  return n;
}

/** Chebyshev-ish clearance: smallest gap between the two ink sets, capped. */
function inkClearance(a, b, cap = 12) {
  for (let d = 0; d <= cap; d++) {
    for (let y = Math.max(0, Math.min(a.y0, b.y0) - d); y <= Math.min(H - 1, Math.max(a.y1, b.y1) + d); y++) {
      for (let x = Math.max(0, Math.min(a.x0, b.x0) - d); x <= Math.min(W - 1, Math.max(a.x1, b.x1) + d); x++) {
        if (!a.mask[y * W + x]) continue;
        for (let dy = -d; dy <= d; dy++) {
          const yy = y + dy; if (yy < 0 || yy >= H) continue;
          for (let dx = -d; dx <= d; dx++) {
            if (Math.max(Math.abs(dx), Math.abs(dy)) !== d) continue;
            const xx = x + dx; if (xx < 0 || xx >= W) continue;
            if (b.mask[yy * W + xx]) return d;
          }
        }
      }
    }
  }
  return cap + 1; // ">= cap+1"
}

function zoneIntrusion(box, rect) {
  const [rx, ry, rw, rh] = rect;
  const z = { x0: rx, y0: ry, x1: rx + rw - 1, y1: ry + rh - 1 };
  if (!rectsIntersect(box, z)) return 0;
  let n = 0;
  for (let y = Math.max(box.y0, z.y0); y <= Math.min(box.y1, z.y1); y++)
    for (let x = Math.max(box.x0, z.x0); x <= Math.min(box.x1, z.x1); x++)
      if (box.mask[y * W + x]) n++;
  return n;
}

// ---------------------------------------------------------------- main
const label = (t) => (t.length > 30 ? `${t.slice(0, 29)}…` : t);
let failures = 0;

for (const side of ['front', 'back']) {
  const svg = stripComments(substitute(readFileSync(join(LAYOUT_DIR, `${side}.svg`), 'utf8')));
  const nodes = textNodes(svg);
  const rules = ruleBoxes(svg);
  const boxes = [];
  for (let i = 0; i < nodes.length; i++) {
    if (!nodes[i].content) continue; // blank after substitution: nothing to draw
    const png = shoot(probeSvg(svg, nodes, i), join(OUT_DIR, `${side}-${i}.png`), {
      background: '#fff', tmpDir: OUT_DIR, name: `${side}-${i}`,
    });
    const box = inkMask(png);
    if (!box) continue;
    box.text = nodes[i].content;
    box.i = i;
    boxes.push(box);
  }

  console.log(`\n===== ${side.toUpperCase()}: ${boxes.length} text nodes =====`);
  if (VERBOSE) for (const b of boxes) {
    console.log(`  #${String(b.i).padStart(2)} x[${b.x0},${b.x1}] w=${b.x1 - b.x0 + 1}  y[${b.y0},${b.y1}] h=${b.y1 - b.y0 + 1}  "${label(b.text)}"`);
  }

  // --- pairwise ---
  let inkHits = 0, bboxHits = 0;
  for (let a = 0; a < boxes.length; a++) {
    for (let b = a + 1; b < boxes.length; b++) {
      const A = boxes[a], B = boxes[b];
      if (!rectsIntersect(A, B)) continue;
      const over = inkOverlap(A, B);
      const key = `${side}:${A.i}|${B.i}`;
      const allowed = ALLOWED_BBOX_TOUCH.includes(key);
      const ix = [Math.max(A.x0, B.x0), Math.max(A.y0, B.y0), Math.min(A.x1, B.x1), Math.min(A.y1, B.y1)];
      if (over > 0) {
        inkHits++;
        console.log(`  INK OVERLAP  ${over} px  "${label(A.text)}" x "${label(B.text)}"  in [${ix}]`);
      } else if (!allowed) {
        bboxHits++;
        console.log(`  BBOX OVERLAP "${label(A.text)}" x "${label(B.text)}"  rect [${ix}]  ink clearance ${inkClearance(A, B)} px`);
      }
    }
  }

  // --- reserved zones ---
  let zoneHits = 0;
  for (const z of RESERVED[side]) {
    for (const box of boxes) {
      if ((z.allow || []).includes(box.text)) continue;
      const n = zoneIntrusion(box, z.rect);
      if (n > 0) {
        zoneHits++;
        console.log(`  ZONE INTRUSION ${n} px  "${label(box.text)}" into ${z.name} [${z.rect}]`);
      }
    }
  }

  // --- drawn rules: clearance, not merely non-intersection ---
  let ruleHits = 0;
  for (const rule of rules) {
    for (const box of boxes) {
      if (box.x1 < rule.x0 || box.x0 > rule.x1) continue; // never passes the rule
      const clear = box.y1 < rule.y0
        ? Math.floor(rule.y0 - box.y1) - 1        // text sits above the rule
        : (box.y0 > rule.y1
          ? Math.floor(box.y0 - rule.y1) - 1      // text sits below the rule
          : -1);                                  // text crosses the rule
      if (clear < MIN_RULE_CLEARANCE) {
        ruleHits++;
        console.log(clear < 0
          ? `  RULE CROSSED     "${label(box.text)}" runs through ${rule.name} [y ${rule.y0}..${rule.y1}]`
          : `  RULE TOO CLOSE   ${clear} px (min ${MIN_RULE_CLEARANCE}) "${label(box.text)}" vs ${rule.name}`);
      } else if (clear <= 40 || VERBOSE) {
        // only the neighbours are interesting; a line 500 px away is noise
        console.log(`  rule clearance ${String(clear).padStart(3)} px  ${rule.name} / "${label(box.text)}"`);
      }
    }
  }

  // --- tightest clearances: how much margin the "no overlap" claim actually has.
  // Only pairs whose x-ranges overlap can collide vertically, so those are the
  // ones worth ranking; a shrinking number here is an early warning.
  const gaps = [];
  for (let a = 0; a < boxes.length; a++) {
    for (let b = a + 1; b < boxes.length; b++) {
      const A = boxes[a], B = boxes[b];
      if (A.x1 < B.x0 || B.x1 < A.x0) continue; // no horizontal overlap
      const gap = A.y1 < B.y0 ? B.y0 - A.y1 - 1 : (B.y1 < A.y0 ? A.y0 - B.y1 - 1 : -1);
      gaps.push({ gap, a: A, b: B });
    }
  }
  gaps.sort((p, q) => p.gap - q.gap);
  for (const g of gaps.slice(0, 5)) {
    console.log(`  gap ${String(g.gap).padStart(3)} px  "${label(g.a.text)}" / "${label(g.b.text)}"`);
  }
  for (const z of RESERVED[side]) {
    const [rx, ry, rw, rh] = z.rect;
    let best = null;
    for (const box of boxes) {
      if ((z.allow || []).includes(box.text)) continue;
      if (box.x1 < rx || box.x0 > rx + rw - 1) continue;
      const d = box.y1 < ry ? ry - box.y1 - 1 : (box.y0 > ry + rh - 1 ? box.y0 - (ry + rh - 1) - 1 : -1);
      if (best === null || d < best.d) best = { d, box };
    }
    if (best) console.log(`  gap ${String(best.d).padStart(3)} px  ${z.name} / "${label(best.box.text)}"`);
  }

  const bad = inkHits + bboxHits + zoneHits + ruleHits;
  failures += bad;
  console.log(bad === 0
    ? `  OK: no ink overlaps, no bbox overlaps, no zone intrusions, ${rules.length} rule(s) clear by >= ${MIN_RULE_CLEARANCE} px.`
    : `  ${inkHits} ink overlap(s), ${bboxHits} bbox overlap(s), ${zoneHits} zone intrusion(s), ${ruleHits} rule clash(es).`);
}

console.log(`\nprobe renders: ${OUT_DIR}`);
if (failures) {
  console.error(`FAIL: ${failures} collision(s).`);
  process.exit(1);
}
console.log('PASS: both faces are collision-free.');
