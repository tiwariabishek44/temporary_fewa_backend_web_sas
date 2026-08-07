#!/usr/bin/env node
/**
 * Normalise the physical NCDA card scans so they are geometrically AND
 * photometrically comparable with a 638x1012 render.
 *
 * Without this step a "% differing pixels" number is meaningless: the front scan
 * is a 325x520 crop, the back scan is a full flatbed page with the card sitting
 * at ~1.0 deg of rotation, and the two were captured under different exposures
 * (the back's card body reads ~#4EC7D6 where the front's reads ~#9BDBF7).
 *
 * Two passes, both with ImageMagick (no extra deps):
 *
 *  1. GEOMETRY. The front scan is already cropped flush to the card edges
 *     (its four corners are the printed edge bars), so it is a straight resize.
 *     The back scan is de-skewed with a perspective map from the card's four
 *     measured corners onto the canvas. Those corners came from a least-squares
 *     fit of the card's four edges (rounded corners excluded), which agreed to
 *     within 0.4 deg across all four edges and reproduced the CR80 aspect ratio
 *     to 0.6% — see BACK_QUAD below.
 *
 *  2. COLOUR. Each scan is mapped per channel by the affine transform that sends
 *     its own measured card-body cyan and edge-bar navy onto the layout's
 *     {{secondary}} / {{primary}} tokens. This removes the scanner's colour cast
 *     (a near no-op on the front, a real correction on the back) so a pixel diff
 *     measures LAYOUT, not exposure. Anchors are the two large flat areas on the
 *     card, so the fit is well-conditioned.
 *
 * Usage: node normalize-scans.mjs [--out <dir>] [--flat-field]
 * Writes <dir>/scan-front.png and <dir>/scan-back.png (both 638x1012).
 */
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync } from 'node:fs';
import { join, dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const CONVERT = process.env.CONVERT_BIN || '/usr/bin/convert';

/**
 * Locate temp-assets/ncda-idcard-mocks by walking up from this file. A fixed
 * '../../..' is wrong inside a git worktree (web/.worktrees/<name>/tools/... is one
 * level deeper than web/tools/...), and that failure looks like a missing scan.
 */
export const SCAN_DIR = (() => {
  if (process.env.NCDA_SCAN_DIR) return process.env.NCDA_SCAN_DIR;
  let dir = __dirname;
  for (let i = 0; i < 8; i++) {
    const candidate = join(dir, 'temp-assets', 'ncda-idcard-mocks');
    if (existsSync(join(candidate, 'ncda_front.jpeg'))) return candidate;
    const up = resolve(dir, '..');
    if (up === dir) break;
    dir = up;
  }
  throw new Error('could not locate temp-assets/ncda-idcard-mocks (set NCDA_SCAN_DIR)');
})();

export const CANVAS = { w: 638, h: 1012 };

/** Card corners in ncda_back.jpeg (TL, TR, BR, BL), from the edge-line fit. */
const BACK_QUAD = [
  [401.79, 18.36], [1038.27, 32.05], [1022.97, 1034.54], [385.21, 1023.74],
];

/** Layout tokens the scans are white-balanced onto (config/id-cards.php). */
const TARGET = { secondary: [155, 219, 247], primary: [2, 59, 130] };

/** Measured flat-area anchors per scan: [card body cyan, edge-bar navy]. */
const ANCHORS = {
  front: { body: [160, 219, 247], navy: [4, 59, 130] },
  back: { body: [78, 199, 214], navy: [33, 63, 108] },
};

/**
 * Per-channel affine level that maps (body -> secondary) and (navy -> primary).
 * Expressed as ImageMagick `-level black,white` per channel: -level b,w maps b->0
 * and w->255 linearly, so we invert our two anchor equations into that form.
 */
function levelArgs(anchor) {
  const args = [];
  for (let i = 0; i < 3; i++) {
    const [sx, tx] = [anchor.navy[i], TARGET.primary[i]];
    const [sy, ty] = [anchor.body[i], TARGET.secondary[i]];
    // out = a*in + b with a,b from the two anchors
    const a = (ty - tx) / (sy - sx);
    const b = tx - a * sx;
    // `-level B,W` computes out = (in - B) * 255/(W - B)  =>  a = 255/(W-B), B = -b/a.
    // Expressed in PERCENT: a bare number would be read against QuantumRange
    // (65535 on a Q16 build), which silently blows the whole image out to white.
    const black = -b / a;
    const white = black + 255 / a;
    const ch = ['red', 'green', 'blue'][i];
    args.push('-channel', ch, '-level', `${(black / 2.55).toFixed(4)}%,${(white / 2.55).toFixed(4)}%`);
  }
  args.push('+channel');
  return args;
}

/**
 * OPTIONAL third pass (opt-in, `--flat-field`).
 *
 * The BACK scan carries a strong left-to-right illumination gradient the flatbed
 * put there: after pass 2 its card body still runs from rgb(199,227,252) at the
 * left edge to rgb(68,214,246) at the right, where the render is a constant
 * rgb(155,219,247). A single global affine cannot remove a gradient, so a pixel
 * diff of the back is dominated by the scanner rather than by the layout.
 *
 * This pass divides the image by a heavily-median-filtered estimate of its own
 * background (kernel wider than any glyph stroke, so text survives) and rescales
 * onto the body colour — textbook flat-fielding. It is OFF by default because it
 * also flattens the card's real corner vignette, which the layout reproduces:
 * on the FRONT (already evenly lit) it therefore makes the measured difference
 * WORSE. Use it only as a supplementary read on the back.
 */
const FLAT_FIELD = [
  '(', '+clone', '-statistic', 'median', '25x25', '-blur', '0x25', ')',
  '-compose', 'Divide', '-composite',
  '(', '-size', `${CANVAS.w}x${CANVAS.h}`, `xc:rgb(${TARGET.secondary.join(',')})`, ')',
  '-compose', 'Multiply', '-composite',
];

export function normalize(outDir, { flatField = false } = {}) {
  mkdirSync(outDir, { recursive: true });
  const flat = flatField ? FLAT_FIELD : [];

  const front = join(outDir, 'scan-front.png');
  execFileSync(CONVERT, [
    join(SCAN_DIR, 'ncda_front.jpeg'), '-alpha', 'off',
    '-resize', `${CANVAS.w}x${CANVAS.h}!`,
    ...levelArgs(ANCHORS.front), ...flat, front,
  ]);

  const q = BACK_QUAD;
  const map = [
    `${q[0][0]},${q[0][1]} 0,0`,
    `${q[1][0]},${q[1][1]} ${CANVAS.w},0`,
    `${q[2][0]},${q[2][1]} ${CANVAS.w},${CANVAS.h}`,
    `${q[3][0]},${q[3][1]} 0,${CANVAS.h}`,
  ].join('  ');
  const back = join(outDir, 'scan-back.png');
  execFileSync(CONVERT, [
    join(SCAN_DIR, 'ncda_back.jpeg'), '-alpha', 'off', '-virtual-pixel', 'white',
    '-distort', 'Perspective', map,
    '-crop', `${CANVAS.w}x${CANVAS.h}+0+0`, '+repage',
    ...levelArgs(ANCHORS.back), ...flat, back,
  ]);

  return { front, back };
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const args = process.argv.slice(2);
  let outDir = join(__dirname, 'out');
  for (let i = 0; i < args.length; i++) if (args[i] === '--out') outDir = args[++i];
  const r = normalize(outDir, { flatField: args.includes('--flat-field') });
  console.log(`scan-front.png -> ${r.front}`);
  console.log(`scan-back.png  -> ${r.back}`);
}
