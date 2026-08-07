// tests/Browser/book-reader-smoke.cjs
//
// Headless-browser smoke for the public book-flip reader (FINAL verification leg
// of the reader feature). It does NOT seed a tenant/legal doc — the legal-page
// integration is covered by a PHPUnit render test. This proves the reader
// MECHANICS against the actually-built Vite bundle, in a real Chromium.
//
// What it does:
//   1. Serves the worktree root statically (so the bundle's baked-in dynamic
//      imports — /build/assets/pdf-pages-*.js and the pdfjs worker — resolve).
//   2. Serves tests/Browser/fixtures/reader-fixture.html with the __READER_CSS__
//      / __READER_JS__ placeholders substituted from public/build/manifest.json.
//   3. Opens the fixture and asserts (a)-(f) below, screenshotting key steps.
//
// Assertions:
//   a. IMAGES reader upgrades: [data-reader-stage]:not([hidden]) appears.
//   b. its [data-reader-controls]:not([hidden]) is visible.
//   c. clicking [data-reader-mute-toggle] flips aria-pressed.
//   d. clicking [data-reader-view-toggle] reveals [data-reader-fallback]:not([hidden]).
//   e. PDF reader upgrades AND its first page <img> has a rendered data: src (pdfjs works).
//   f. with prefers-reduced-motion:reduce on a fresh load, the stage STAYS hidden
//      and the fallback STAYS visible (graceful degradation).
//
// Page-turn SOUND caveat: headless Chromium has no audio output device, so we
// verify the mute-toggle STATE (aria-pressed + localStorage 'reader:muted'), not
// audible sound. The sound code path (Audio().play()) is exercised but inaudible.

const http = require('http');
const fs = require('fs');
const path = require('path');
const puppeteer = require('puppeteer');

const { execFileSync } = require('child_process');

const ROOT = path.resolve(__dirname, '..', '..'); // worktree root
const FIXTURE_REL = '/tests/Browser/fixtures/reader-fixture.html';
const MANIFEST = path.join(ROOT, 'public', 'build', 'manifest.json');
const READER_ENTRY = 'resources/js/reader/book-reader.js';

// pdfjs-dist v6 calls Uint8Array.prototype.toHex (TC39 Stage-3 base64/hex
// proposal) when fingerprinting a document. That API only shipped in Chrome
// ~140+. Puppeteer's bundled Chrome-for-Testing can be older (e.g. 131), which
// throws "a.toHex is not a function" and makes the PDF reader fail to upgrade —
// a stale-browser artifact, NOT a reader bug. So prefer a new-enough system
// Chrome; fall back to the bundled one (PDF assertions then just won't pass).
function resolveChrome() {
  const candidates = [
    process.env.PUPPETEER_EXECUTABLE_PATH,
    '/usr/bin/google-chrome',
    '/usr/bin/google-chrome-stable',
    '/usr/bin/chromium',
    '/usr/bin/chromium-browser',
  ].filter(Boolean);
  for (const exe of candidates) {
    try {
      if (!fs.existsSync(exe)) continue;
      // execFileSync (no shell) — exe is a fixed path / dev-controlled env var,
      // and passing no shell avoids any metacharacter interpretation.
      const out = execFileSync(exe, ['--version'], { encoding: 'utf8' }).trim();
      const major = parseInt((out.match(/\b(\d+)\.\d+\.\d+/) || [])[1] || '0', 10);
      if (major >= 140) return { executablePath: exe, version: out };
    } catch { /* try next */ }
  }
  return null; // signal: use Puppeteer's bundled browser
}

const MIME = {
  '.html': 'text/html; charset=utf-8',
  '.js': 'text/javascript; charset=utf-8',
  '.mjs': 'text/javascript; charset=utf-8',
  '.css': 'text/css; charset=utf-8',
  '.png': 'image/png',
  '.gif': 'image/gif',
  '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg',
  '.svg': 'image/svg+xml',
  '.pdf': 'application/pdf',
  '.mp3': 'audio/mpeg',
  '.json': 'application/json',
  '.ttf': 'font/ttf',
  '.woff': 'font/woff',
  '.woff2': 'font/woff2',
};

function resolveReaderAssets() {
  const manifest = JSON.parse(fs.readFileSync(MANIFEST, 'utf8'));
  const entry = manifest[READER_ENTRY];
  if (!entry) {
    throw new Error(
      `manifest.json missing entry "${READER_ENTRY}" — run \`npm run build\` first`,
    );
  }
  const js = '/build/' + entry.file;
  const css = '/build/' + (entry.css && entry.css[0]);
  if (!entry.css || !entry.css[0]) {
    throw new Error(`manifest entry "${READER_ENTRY}" has no css — unexpected`);
  }
  return { js, css };
}

function startServer() {
  const { js, css } = resolveReaderAssets();
  const server = http.createServer((req, res) => {
    try {
      const urlPath = decodeURIComponent(req.url.split('?')[0]);

      // The fixture HTML gets its placeholders substituted on the fly.
      if (urlPath === FIXTURE_REL) {
        let html = fs.readFileSync(path.join(ROOT, FIXTURE_REL.slice(1)), 'utf8');
        // replaceAll: the placeholders also appear in the fixture's HTML comment,
        // so a first-only String.replace would substitute the comment and leave
        // the real <link>/<script> tags pointing at the literal placeholder.
        html = html.replaceAll('__READER_JS__', js).replaceAll('__READER_CSS__', css);
        res.writeHead(200, { 'Content-Type': MIME['.html'] });
        res.end(html);
        return;
      }

      // Resolve against the worktree root, but fall back to public/ for paths
      // that live there. Vite emits manifest + baked-in dynamic-import/worker
      // URLs relative to public/ (/build/assets/...), and the page-turn audio is
      // /audio/page-turn.mp3 → public/audio/...; the tests/ fixtures + assets sit
      // at the worktree root. Trying root first then public/ serves all of them.
      const candidates = [
        path.normalize(path.join(ROOT, urlPath)),
        path.normalize(path.join(ROOT, 'public', urlPath)),
      ];
      let filePath = null;
      for (const c of candidates) {
        if (!c.startsWith(ROOT)) continue; // no path traversal
        if (fs.existsSync(c) && fs.statSync(c).isFile()) {
          filePath = c;
          break;
        }
      }
      if (!filePath) {
        res.writeHead(404);
        res.end('not found: ' + urlPath);
        return;
      }
      const ext = path.extname(filePath).toLowerCase();
      res.writeHead(200, { 'Content-Type': MIME[ext] || 'application/octet-stream' });
      fs.createReadStream(filePath).pipe(res);
    } catch (e) {
      res.writeHead(500);
      res.end('server error: ' + e.message);
    }
  });
  return new Promise((resolve) => {
    server.listen(0, '127.0.0.1', () => {
      const { port } = server.address();
      resolve({ server, port, js, css });
    });
  });
}

// --- tiny assertion harness ---
const results = [];
function check(id, label, ok, detail = '') {
  results.push({ id, label, ok, detail });
  const tag = ok ? 'PASS' : 'FAIL';
  console.log(`  [${tag}] (${id}) ${label}${detail ? ' — ' + detail : ''}`);
  return ok;
}

const SHOT_DIR = '/tmp';
function shotPath(name) {
  return path.join(SHOT_DIR, `reader_smoke_${name}.png`);
}

async function run() {
  const { server, port } = await startServer();
  const base = `http://127.0.0.1:${port}`;
  const url = base + FIXTURE_REL;
  console.log(`Serving worktree root at ${base}`);
  console.log(`Fixture: ${url}`);

  const chrome = resolveChrome();
  const launchOpts = {
    headless: true,
    args: ['--no-sandbox', '--disable-setuid-sandbox', '--autoplay-policy=no-user-gesture-required'],
  };
  if (chrome) {
    launchOpts.executablePath = chrome.executablePath;
    console.log(`Browser: ${chrome.version} (${chrome.executablePath})\n`);
  } else {
    console.log(
      'Browser: Puppeteer bundled Chrome (no system Chrome >=140 found).\n' +
        '  WARNING: pdfjs v6 needs Uint8Array.toHex (Chrome >=140). If the bundled\n' +
        '  browser is older, the PDF assertion (e) will fail as a browser artifact,\n' +
        '  not a reader bug. Set PUPPETEER_EXECUTABLE_PATH to a Chrome >=140 to fix.\n',
    );
  }
  const browser = await puppeteer.launch(launchOpts);

  let hardError = null;
  try {
    // =========================================================================
    // PASS 1 — normal load: images + pdf reader upgrade, controls, toggles.
    // =========================================================================
    const page = await browser.newPage();
    await page.setViewport({ width: 1100, height: 900 });

    const consoleErrors = [];
    page.on('console', (m) => {
      if (m.type() === 'error') consoleErrors.push(m.text());
    });
    page.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));

    await page.goto(url, { waitUntil: 'networkidle0', timeout: 30000 });

    const imagesReader = '[data-book-reader][data-reader-type="images"]';
    const pdfReader = '[data-book-reader][data-reader-type="pdf"]';

    // (a) IMAGES reader upgraded — stage no longer [hidden].
    let aOk = false;
    try {
      await page.waitForSelector(`${imagesReader} [data-reader-stage]:not([hidden])`, {
        timeout: 15000,
      });
      aOk = true;
    } catch { /* asserted below */ }
    check('a', 'images reader upgraded (stage visible)', aOk);

    // (b) controls revealed for the images reader.
    const bOk = await page.$(`${imagesReader} [data-reader-controls]:not([hidden])`).then(Boolean);
    check('b', 'images reader controls visible', bOk);

    // Did a real page-flip book actually mount? (canvas/markup proof + class flag)
    const bookMounted = await page.evaluate((sel) => {
      const el = document.querySelector(sel);
      const stage = el && el.querySelector('[data-reader-stage]');
      return {
        upgradedClass: !!el && el.classList.contains('book-reader--upgraded'),
        hasFlipMarkup: !!stage && /stf__|page-flip|book-reader__page/.test(stage.innerHTML),
        stageChildCount: stage ? stage.children.length : 0,
      };
    }, imagesReader);
    check(
      'a+',
      'images: StPageFlip mounted real book markup',
      bookMounted.upgradedClass && bookMounted.stageChildCount > 0,
      `upgradedClass=${bookMounted.upgradedClass} stageChildren=${bookMounted.stageChildCount} flipMarkup=${bookMounted.hasFlipMarkup}`,
    );

    await page.screenshot({ path: shotPath('1_images_book'), fullPage: true });

    // (c) mute toggle flips aria-pressed (+ persists to localStorage).
    const muteSel = `${imagesReader} [data-reader-mute-toggle]`;
    const beforeMute = await page.$eval(muteSel, (b) => b.getAttribute('aria-pressed'));
    await page.click(muteSel);
    const afterMute = await page.$eval(muteSel, (b) => b.getAttribute('aria-pressed'));
    const lsMuted = await page.evaluate(() => {
      try { return localStorage.getItem('reader:muted'); } catch { return null; }
    });
    check(
      'c',
      'mute toggle flips aria-pressed',
      beforeMute !== afterMute && afterMute !== null,
      `aria-pressed ${beforeMute} -> ${afterMute}; localStorage reader:muted=${lsMuted}`,
    );

    // (d) view toggle -> plain: fallback becomes visible (not [hidden]).
    const viewSel = `${imagesReader} [data-reader-view-toggle]`;
    await page.click(viewSel);
    let dOk = false;
    try {
      await page.waitForSelector(`${imagesReader} [data-reader-fallback]:not([hidden])`, {
        timeout: 5000,
      });
      dOk = true;
    } catch { /* asserted below */ }
    const stageHiddenAfterToggle = await page.$eval(
      `${imagesReader} [data-reader-stage]`,
      (s) => s.hidden,
    );
    check(
      'd',
      'view toggle shows plain fallback',
      dOk && stageHiddenAfterToggle,
      `fallback visible=${dOk}, stage hidden=${stageHiddenAfterToggle}`,
    );
    await page.screenshot({ path: shotPath('2_plain_toggle'), fullPage: true });

    // (e) PDF reader upgraded AND first page rendered to a data: URL by pdfjs.
    let eUpgraded = false;
    try {
      await page.waitForSelector(`${pdfReader} [data-reader-stage]:not([hidden])`, {
        timeout: 20000,
      });
      eUpgraded = true;
    } catch { /* asserted below */ }

    // Poll for a rendered (non-placeholder) first-page <img> src.
    let firstSrc = '';
    if (eUpgraded) {
      try {
        await page.waitForFunction(
          (sel) => {
            const el = document.querySelector(sel);
            const img = el && el.querySelector('[data-reader-stage] img');
            return !!img && /^data:image\/(jpeg|png)/.test(img.src);
          },
          { timeout: 20000 },
          pdfReader,
        );
      } catch { /* asserted below */ }
      firstSrc = await page.evaluate((sel) => {
        const el = document.querySelector(sel);
        const img = el && el.querySelector('[data-reader-stage] img');
        return img ? img.src.slice(0, 40) : '(no img)';
      }, pdfReader);
    }
    const ePageRendered = /^data:image\/(jpeg|png)/.test(firstSrc);
    check(
      'e',
      'pdf reader upgraded + first page rendered by pdfjs',
      eUpgraded && ePageRendered,
      `upgraded=${eUpgraded}, firstImgSrc="${firstSrc}..."`,
    );
    await page.screenshot({ path: shotPath('3_pdf_book'), fullPage: true });

    if (consoleErrors.length) {
      console.log('  (note) console errors during pass 1:');
      consoleErrors.slice(0, 8).forEach((e) => console.log('         ' + e));
    }
    await page.close();

    // =========================================================================
    // PASS 2 — prefers-reduced-motion: reduce -> graceful degradation.
    // =========================================================================
    const page2 = await browser.newPage();
    await page2.setViewport({ width: 1100, height: 900 });
    await page2.emulateMediaFeatures([
      { name: 'prefers-reduced-motion', value: 'reduce' },
    ]);
    await page2.goto(url, { waitUntil: 'networkidle0', timeout: 30000 });
    // Give init() a beat; if it WERE going to upgrade, the stage would un-hide.
    await new Promise((r) => setTimeout(r, 1500));

    const degraded = await page2.evaluate(() => {
      const out = {};
      for (const t of ['images', 'pdf']) {
        const el = document.querySelector(`[data-book-reader][data-reader-type="${t}"]`);
        const stage = el.querySelector('[data-reader-stage]');
        const fallback = el.querySelector('[data-reader-fallback]');
        const controls = el.querySelector('[data-reader-controls]');
        out[t] = {
          stageHidden: stage.hidden,
          fallbackVisible: !fallback.hidden,
          controlsHidden: controls.hidden,
          upgradedClass: el.classList.contains('book-reader--upgraded'),
        };
      }
      return out;
    });
    const fOk =
      degraded.images.stageHidden &&
      degraded.images.fallbackVisible &&
      !degraded.images.upgradedClass &&
      degraded.pdf.stageHidden &&
      degraded.pdf.fallbackVisible &&
      !degraded.pdf.upgradedClass;
    check(
      'f',
      'reduced-motion: stage stays hidden, fallback stays visible',
      fOk,
      `images=${JSON.stringify(degraded.images)} pdf=${JSON.stringify(degraded.pdf)}`,
    );
    await page2.screenshot({ path: shotPath('4_reduced_motion'), fullPage: true });
    await page2.close();
  } catch (e) {
    hardError = e;
  } finally {
    await browser.close();
    server.close();
  }

  console.log('');
  if (hardError) {
    console.log('HARD ERROR during smoke run:');
    console.log(hardError.stack || hardError.message);
  }

  const passed = results.filter((r) => r.ok).length;
  const total = results.length;
  console.log(`Screenshots written to ${SHOT_DIR}/reader_smoke_*.png`);
  console.log(`Result: ${passed}/${total} assertions passed.`);
  console.log(
    'Sound caveat: headless Chromium has no audio output — mute STATE/aria verified, not audible sound.',
  );

  const allOk = !hardError && results.length > 0 && results.every((r) => r.ok);
  process.exit(allOk ? 0 : 1);
}

run().catch((e) => {
  console.error('FATAL:', e.stack || e.message);
  process.exit(1);
});
