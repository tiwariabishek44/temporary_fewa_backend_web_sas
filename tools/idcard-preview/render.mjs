#!/usr/bin/env node
/**
 * ncda-portrait ID-card preview harness (BROWSER rasteriser).
 *
 * Production renders these SVGs via Imagick -> librsvg (no browser). This box
 * has no rsvg-capable rasteriser, but it DOES have headless Chrome + the same
 * Noto Sans Devanagari faces prod bakes into its Docker image, so Chrome is a
 * faithful stand-in for verifying colour + geometry against the physical-card
 * scans (temp-assets/ncda-idcard-mocks). It is a VERIFICATION tool only — it is
 * never in the production render path.
 *
 * What it does (mirrors App\Services\IdCards\Renderer::substitute minimally):
 *   1. reads front.svg / back.svg,
 *   2. substitutes {{fonts_style}} -> '' (Chrome uses the installed Noto faces
 *      by family name), the colour tokens, the text-fit size tokens (filled with
 *      the config `base` sizes), a realistic NCDA sample payload, and small
 *      generated placeholders for {{logo}}/{{photo}}/{{president_signature}}/{{qr}},
 *   3. drops any {{...}} that is left unresolved (as the real stripUnresolvedTokens does),
 *   4. wraps the SVG in a 638x1012 HTML page and screenshots it with Chrome.
 *
 * Usage:
 *   node render.mjs [--out <dir>] [--layouts <dir>] [--sizes '{"org_name_size":16}']
 * Outputs <dir>/front.png and <dir>/back.png (638x1012, transparent bg).
 *
 * --layouts / --sizes exist so a PAST revision of the layout can be re-rendered
 * through the SAME harness (identical placeholder art, identical rasteriser) for a
 * controlled before/after diff — otherwise a change in the placeholders would show
 * up as if it were a change in the layout.
 *
 * This module is ALSO imported by collisions.mjs, which needs the exact same
 * substitution map and rasteriser settings so the boxes it measures are the boxes
 * this file draws. Everything below the `import.meta.url === argv[1]` guard is the
 * CLI; the placeholder art is generated lazily so an import costs no ImageMagick.
 */
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync, mkdtempSync, mkdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));

// ---- args ----
const args = process.argv.slice(2);
let outDir = join(__dirname, 'out');
let LAYOUT_DIR = join(__dirname, '..', '..', 'resources', 'idcards', 'layouts', 'ncda-portrait');
let sizeOverrides = {};
for (let i = 0; i < args.length; i++) {
  if (args[i] === '--out') outDir = args[++i];
  else if (args[i] === '--layouts') LAYOUT_DIR = args[++i];
  else if (args[i] === '--sizes') sizeOverrides = JSON.parse(args[++i]);
}
mkdirSync(outDir, { recursive: true });

const tmp = mkdtempSync(join(tmpdir(), 'idcard-preview-'));
const CHROME = process.env.CHROME_BIN || '/usr/bin/google-chrome';
const CONVERT = process.env.CONVERT_BIN || '/usr/bin/convert';

// ---- config base sizes (config/id-cards.php presets.ncda-portrait.text_fit) ----
export const SIZES = {
  org_name_size: 22.9,
  // 45, not the width-solved 46: at 46 this string's matras run through the navy
  // rule between the two org names on both faces. 45 is the ceiling of the
  // header's vertical budget (see the text_fit note in config/id-cards.php, and
  // collisions.mjs, which now fails on exactly that).
  org_name_ne_size: 45,
  org_name_back_size: 22.9,
  org_name_ne_back_size: 45,
  ...sizeOverrides,
};

// ---- measured card colours (physical NCDA scan) ----
export const COLORS = {
  primary: '#023B82', // navy
  secondary: '#9BDBF7', // body cyan (rendered)
  accent: '#EE1B22', // red
};

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

// ---- realistic NCDA sample payload (labels come from ncdaDefaultFieldSlotMap) ----
export const PAYLOAD = {
  org_name: esc('Nepal Chemists & Druggists Association'),
  org_name_ne: 'नेपाल औषधी व्यवसायी संघ',
  name: 'शिव प्रसाद पन्त',
  firm_name: 'एस.पि. फर्मा',
  firm_address: 'स्वयम्भु, काठमाडौं',
  valid_bs: '२०८४/०१/०१',
  field_slot_1_label: 'नागरिकता नं.', field_slot_1: '२३२७',
  field_slot_2_label: 'औ.व्य.वि. द.नं.', field_slot_2: '३०२०५२३०६१६२३',
  field_slot_3_label: 'ने.औ.व्य.संघ स. नं.', field_slot_3: 'KDB/1511/R',
  field_slot_4_label: 'सम्पर्क नं.', field_slot_4: '९८४१३९१८७७',
  field_slot_5_label: 'रक्त समूह', field_slot_5: 'O+ve',
  field_slot_6_label: 'कारोबार किसिम', field_slot_6: 'खुद्रा',
  member_code: 'NCDA-KDB-1511',
  estd: '२०७६',
};

// ---- generate placeholder images with ImageMagick, return data URIs ----
function png(name, drawArgs) {
  const p = join(tmp, name);
  execFileSync(CONVERT, [...drawArgs, p]);
  return 'data:image/png;base64,' + readFileSync(p).toString('base64');
}

/**
 * The placeholder art is built ON FIRST USE, not at import: collisions.mjs imports
 * this module purely for the substitution map, and paying five ImageMagick calls
 * for art it immediately hides would be wasted work.
 */
let _art = null;
function art() {
  if (_art) return _art;

// Front-left association mark: a RED "bowl and serpent" (Bowl of Hygieia), the
// shape the physical NCDA card actually prints — deliberately NOT the same drawing
// as the stamp placeholder below, so a reviewer can tell the two slots apart.
const logo = png('logo.png', [
  '-size', '240x380', 'xc:none',
  '-stroke', '#EE1B22', '-strokewidth', '16', '-fill', 'none',
  '-draw', 'path "M 36,150 A 84,96 0 0 0 204,150 Z"',   // bowl
  '-draw', 'line 120,246 120,318',                       // stem
  '-draw', 'line 62,330 178,330',                        // foot
  '-draw', 'path "M 118,190 C 54,150 66,52 132,44 C 190,38 208,96 172,124"', // serpent
  '-stroke', 'none', '-fill', '#EE1B22',
  '-draw', 'circle 170,126 170,110',                     // serpent head
  '-draw', 'roundrectangle 74,344 166,372 6,6',          // estd tablet
]);
// Bottom-right association SEAL: a navy circular rubber stamp (double ring + rim
// ticks + centre mark). Visibly different from the front-left mark on purpose.
const stamp = png('stamp.png', [
  '-size', '240x240', 'xc:none',
  '-stroke', '#023B82', '-strokewidth', '7', '-fill', 'none',
  '-draw', 'circle 120,120 120,8',
  '-draw', 'circle 120,120 120,34',
  '-strokewidth', '5', '-draw', 'circle 120,120 120,74',
  '-strokewidth', '9',
  ...Array.from({ length: 16 }, (_, i) => {
    const a = (i / 16) * Math.PI * 2;
    const r0 = 40, r1 = 68;
    const x0 = (120 + r0 * Math.cos(a)).toFixed(1), y0 = (120 + r0 * Math.sin(a)).toFixed(1);
    const x1 = (120 + r1 * Math.cos(a)).toFixed(1), y1 = (120 + r1 * Math.sin(a)).toFixed(1);
    return ['-draw', `line ${x0},${y0} ${x1},${y1}`];
  }).flat(),
  '-strokewidth', '8', '-draw', 'line 92,120 148,120', '-draw', 'line 120,92 120,148',
]);
const photo = png('photo.png', [
  '-size', '336x400', 'xc:#dfe4ea',
  '-fill', '#aab3bd', '-draw', 'ellipse 168,150 62,78 0,360',
  '-fill', '#9aa4af', '-draw', 'roundrectangle 58,248 278,420 70,70',
]);
const signature = png('signature.png', [
  '-size', '260x110', 'xc:none',
  '-stroke', '#cc1a1f', '-strokewidth', '5', '-fill', 'none',
  '-draw', 'polyline 18,84 52,22 78,92 112,30 150,86 188,28 224,72 244,44',
]);
// fake-but-QR-looking block: black field + 3 finder patterns + scattered modules.
const qr = png('qr.png', [
  '-size', '200x200', 'xc:white',
  '-fill', 'black',
  '-draw', 'rectangle 8,8 64,64', '-fill', 'white', '-draw', 'rectangle 20,20 52,52', '-fill', 'black', '-draw', 'rectangle 28,28 44,44',
  '-fill', 'black', '-draw', 'rectangle 136,8 192,64', '-fill', 'white', '-draw', 'rectangle 148,20 180,52', '-fill', 'black', '-draw', 'rectangle 156,28 172,44',
  '-fill', 'black', '-draw', 'rectangle 8,136 64,192', '-fill', 'white', '-draw', 'rectangle 20,148 52,180', '-fill', 'black', '-draw', 'rectangle 28,156 44,172',
  '-fill', 'black',
  '-draw', 'rectangle 80,16 96,32', '-draw', 'rectangle 112,48 128,64', '-draw', 'rectangle 80,80 96,96',
  '-draw', 'rectangle 144,96 160,112', '-draw', 'rectangle 96,120 112,136', '-draw', 'rectangle 160,144 176,160',
  '-draw', 'rectangle 120,168 136,184', '-draw', 'rectangle 176,176 192,192', '-draw', 'rectangle 48,96 64,112',
]);

  _art = { logo, stamp, photo, signature, qr };
  return _art;
}

export function substitute(svg) {
  const { logo, photo, signature, qr } = art();
  const IMAGES = { logo, photo, president_signature: signature, qr };
  const map = { fonts_style: '', ...COLORS, ...SIZES, ...PAYLOAD, ...IMAGES };
  // exact-key {{token}} replacement (mirrors strtr's per-token semantics);
  // unresolved tokens collapse to '' like Renderer::stripUnresolvedTokens.
  return svg
    .replace(/\{\{fonts_style\}\}/g, '')
    .replace(/\{\{([a-zA-Z0-9_]+)\}\}/g, (_, k) => (k in map ? map[k] : ''));
}

/**
 * Preview-only: repoint the front's SEAL slot at the distinct `stamp` placeholder.
 *
 * The engine has NO separate seal/stamp token — Renderer's fixed map exposes
 * {{logo}}, {{photo}}, {{president_signature}}, {{secretary_signature}} and {{qr}}
 * only, so on a real card the seal IS the tenant's uploaded logo, drawn faintly
 * inside the layout's rings. That makes both marks identical in a naive preview,
 * which hides whether the seal ring geometry is right. Here (and ONLY here) the
 * seal <image> — identified by its sealClip clip-path — is swapped for a visibly
 * different stamp drawing. Nothing in the production path does this.
 *
 * EXPORTED because the librsvg leg (see the note on shoot()) has to rasterise the
 * BYTE-IDENTICAL document this file screenshots — otherwise the librsvg-vs-Chrome
 * diff would be dominated by two different pictures in the seal ring rather than
 * by the two rasterisers.
 */
export function distinguishSeal(svg) {
  return svg.replace(
    /<image\b[^>]*url\(#sealClip\)[^>]*>/g,
    (tag) => tag.replace(/xlink:href="[^"]*"/, `xlink:href="${art().stamp}"`)
  );
}

/**
 * Screenshot an SVG string through headless Chrome at exactly the card's pixel
 * size. Shared with collisions.mjs so the boxes it measures come off the same
 * rasteriser, at the same scale, as the previews in this file.
 *
 * CHROME IS NOT THE PRODUCTION RASTERISER. Production is Imagick -> librsvg
 * (RSVG 2.62 in the app image), which resolves fonts through fontconfig/Pango
 * instead of the browser's font matcher and shapes Devanagari with HarfBuzz
 * through Pango rather than through Blink. The front_librsvg.png /
 * back_librsvg.png in the preview directory are the same substituted documents
 * put through that real pipeline inside the project's own production image, and
 * are the authority whenever the two disagree. Chrome stays the harness's
 * rasteriser because it is the one available here for the per-node ink probes.
 */
export function shoot(svg, outPath, { background = 'transparent', tmpDir = tmp, name = 'page' } = {}) {
  const html = `<!doctype html><html><head><meta charset="utf-8">
<style>html,body{margin:0;padding:0;background:${background}}svg{display:block}</style>
</head><body>${svg}</body></html>`;
  const htmlPath = join(tmpDir, `${name}.html`);
  writeFileSync(htmlPath, html);
  execFileSync(CHROME, [
    '--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-sandbox',
    '--force-device-scale-factor=1', '--window-size=638,1012',
    ...(background === 'transparent' ? ['--default-background-color=00000000'] : []),
    `--screenshot=${outPath}`, `file://${htmlPath}`,
  ], { stdio: 'ignore' });
  return outPath;
}

function render(side) {
  const svg = distinguishSeal(substitute(readFileSync(join(LAYOUT_DIR, `${side}.svg`), 'utf8')));
  const outPath = shoot(svg, join(outDir, `${side}.png`), { name: side });
  const dim = execFileSync('/usr/bin/identify', ['-format', '%wx%h', outPath]).toString();
  console.log(`${side}.png -> ${outPath} (${dim})`);
}

if (import.meta.url === `file://${process.argv[1]}`) {
  render('front');
  render('back');
  console.log('done');
}
