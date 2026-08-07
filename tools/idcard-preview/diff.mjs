#!/usr/bin/env node
/**
 * Quantify how close a render is to the physical card: % of differing pixels per
 * face, against the normalised scans from normalize-scans.mjs.
 *
 * TWO numbers are reported per face, and they answer different questions:
 *
 *   RAW    — every pixel on the card. Dominated by the PLACEHOLDER assets: the
 *            preview harness draws a generated silhouette where the real card has a
 *            photograph, a generated stamp where it has an inked seal, a generated
 *            QR where it has the member's QR. Those regions are guaranteed to
 *            differ no matter how good the layout is, so RAW is a floor, NOT a
 *            fidelity score.
 *   MASKED — the same comparison with those placeholder regions excluded. This is
 *            the number that tracks layout + typography, i.e. the thing being
 *            tuned. Quote MASKED when comparing before/after.
 *
 * Comparison uses `pixelmatch` (threshold 0.1) when it can be resolved, and falls
 * back to ImageMagick `compare -metric AE` otherwise. Which one ran is printed
 * with the numbers, because the two are not interchangeable: pixelmatch uses a
 * perceptual YIQ delta, `compare -metric AE` an exact-inequality count (which,
 * against a scan, reports nearly every pixel as different and is only useful as a
 * relative before/after signal).
 *
 * Usage:
 *   node diff.mjs --render <dir> --scans <dir> [--out <dir>] [--label before]
 * where <render dir> holds front.png/back.png and <scans dir> holds
 * scan-front.png/scan-back.png.
 */
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const CONVERT = process.env.CONVERT_BIN || '/usr/bin/convert';
const COMPARE = process.env.COMPARE_BIN || '/usr/bin/compare';

/**
 * Regions whose content is a PREVIEW PLACEHOLDER, not layout: excluded from the
 * masked score. Rectangles are [x, y, w, h] on the 638x1012 canvas and are drawn a
 * couple of px proud of the slot so the slot's own antialiased border is covered.
 */
export const PLACEHOLDER_MASKS = {
  front: [
    [192, 279, 238, 282],  // member photo slot
    [44, 78, 64, 96],      // top-left association mark
    [376, 444, 128, 128],  // seal / rubber stamp disc
    [112, 458, 146, 94],   // president signature
  ],
  back: [
    [168, 356, 302, 302],  // verification QR field
    [44, 752, 64, 94],     // org-lockup association mark
  ],
};

function loadPixelmatch() {
  const require = createRequire(import.meta.url);
  for (const base of [__dirname, process.env.IDCARD_NODE_MODULES].filter(Boolean)) {
    try {
      const pixelmatch = require(require.resolve('pixelmatch', { paths: [base] }));
      const { PNG } = require(require.resolve('pngjs', { paths: [base] }));
      return { pixelmatch: pixelmatch.default ?? pixelmatch, PNG };
    } catch { /* try next */ }
  }
  try {
    const pixelmatch = require('pixelmatch');
    const { PNG } = require('pngjs');
    return { pixelmatch: pixelmatch.default ?? pixelmatch, PNG };
  } catch { return null; }
}

/** Paint the placeholder rects flat black on BOTH images so they can never differ. */
function maskedCopy(src, rects, dest) {
  const draws = rects.flatMap(([x, y, w, h]) => ['-draw', `rectangle ${x},${y} ${x + w - 1},${y + h - 1}`]);
  execFileSync(CONVERT, [src, '-fill', 'black', '-stroke', 'none', ...draws, dest]);
  return dest;
}

function comparePixelmatch(lib, aPath, bPath, diffPath) {
  const a = lib.PNG.sync.read(readFileSync(aPath));
  const b = lib.PNG.sync.read(readFileSync(bPath));
  const diff = new lib.PNG({ width: a.width, height: a.height });
  const n = lib.pixelmatch(a.data, b.data, diff.data, a.width, a.height, { threshold: 0.1 });
  if (diffPath) writeFileSync(diffPath, lib.PNG.sync.write(diff));
  return { differing: n, total: a.width * a.height };
}

function compareImageMagick(aPath, bPath, diffPath) {
  let out = '';
  try {
    execFileSync(COMPARE, ['-metric', 'AE', aPath, bPath, diffPath || 'null:'], { stdio: ['ignore', 'ignore', 'pipe'] });
  } catch (e) { out = (e.stderr || '').toString(); }
  const n = Number((out.match(/(\d+)/) || [])[1] ?? NaN);
  const dim = execFileSync('/usr/bin/identify', ['-format', '%w %h', aPath]).toString().split(' ');
  return { differing: n, total: Number(dim[0]) * Number(dim[1]) };
}

export function diffFace(side, renderDir, scanDir, outDir, label, lib) {
  const render = join(renderDir, `${side}.png`);
  const scan = join(scanDir, `scan-${side}.png`);
  const tag = label ? `${label}-` : '';
  const cmp = lib
    ? (a, b, d) => comparePixelmatch(lib, a, b, d)
    : (a, b, d) => compareImageMagick(a, b, d);

  const raw = cmp(render, scan, join(outDir, `${tag}${side}-diff-raw.png`));
  const mr = maskedCopy(render, PLACEHOLDER_MASKS[side], join(outDir, `${tag}${side}-render-masked.png`));
  const ms = maskedCopy(scan, PLACEHOLDER_MASKS[side], join(outDir, `${tag}${side}-scan-masked.png`));
  const masked = cmp(mr, ms, join(outDir, `${tag}${side}-diff-masked.png`));

  return {
    side,
    raw_pct: +(100 * raw.differing / raw.total).toFixed(2),
    masked_pct: +(100 * masked.differing / masked.total).toFixed(2),
  };
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const args = process.argv.slice(2);
  const opt = (name, dflt) => {
    const i = args.indexOf(`--${name}`);
    return i === -1 ? dflt : args[i + 1];
  };
  const renderDir = opt('render', join(__dirname, 'out'));
  const scanDir = opt('scans', join(__dirname, 'out'));
  const outDir = opt('out', join(__dirname, 'out'));
  const label = opt('label', '');
  mkdirSync(outDir, { recursive: true });

  const lib = loadPixelmatch();
  console.log(`method: ${lib ? 'pixelmatch (threshold 0.1)' : 'ImageMagick compare -metric AE'}`);
  for (const side of ['front', 'back']) {
    const r = diffFace(side, renderDir, scanDir, outDir, label, lib);
    console.log(`${label || 'render'} ${side}: raw ${r.raw_pct}%  masked ${r.masked_pct}%`);
  }
}
