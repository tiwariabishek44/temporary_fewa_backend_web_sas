// tests/Browser/media-album-item-modal-scroll.cjs
//
// Regression guard for the tenant-admin Media gallery "Add media" modal
// (resources/views/livewire/admin/media/album-form.blade.php).
//
// BUG (owner-reported, was live): after the Task-16 multi-image picker landed,
// selecting several images made the modal panel taller than the viewport. The
// panel had no max-height and no overflow container, so the Cancel / Add row was
// pushed below the fold with nothing to scroll — the form became un-submittable.
//
// A booted tenant is not available locally (stale tenant DBs, no worktree
// vendor/.env), so this drives the modal's VERBATIM Blade markup — see
// fixtures/media-album-item-modal.html — against the real Vite-built Tailwind
// stylesheet in a real headless Chromium.
//
// What it proves:
//   1. NEGATIVE CONTROL — with the pre-fix class lists (?variant=before) the
//      action row really does sit below the fold. If this stops failing, the
//      fixture no longer reproduces the bug and the rest of the run is worthless.
//   2. With the shipped classes the action row is fully inside the viewport and
//      hit-testable at 700px, 520px and 375x700 viewports with 12 images.
//   3. Only the BODY scrolls (scrollHeight > clientHeight, scrollTop moves), and
//      the action row stays put after the body is scrolled to the bottom.
//   4. The page itself never scrolls horizontally.
//   5. ANTI-DRIFT — the class lists baked into the fixture still equal the ones
//      in album-form.blade.php, so the fixture cannot silently go stale.
//
// Usage:
//   node tests/Browser/media-album-item-modal-scroll.cjs
//   SHOT_DIR=/tmp/shots node tests/Browser/media-album-item-modal-scroll.cjs
//
// Exit code 0 = all checks passed; non-zero = a check failed.

const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');
const puppeteer = require('puppeteer');

const ROOT = path.resolve(__dirname, '..', '..'); // worktree root
const FIXTURE_REL = '/tests/Browser/fixtures/media-album-item-modal.html';
const FIXTURE_ABS = path.join(ROOT, 'tests', 'Browser', 'fixtures', 'media-album-item-modal.html');
const BLADE_ABS = path.join(ROOT, 'resources', 'views', 'livewire', 'admin', 'media', 'album-form.blade.php');
const MANIFEST = path.join(ROOT, 'public', 'build', 'manifest.json');
const SHOT_DIR = process.env.SHOT_DIR || fs.mkdtempSync(path.join(os.tmpdir(), 'media-modal-shots-'));
fs.mkdirSync(SHOT_DIR, { recursive: true });

const MIME = {
  '.html': 'text/html; charset=utf-8',
  '.js': 'text/javascript; charset=utf-8',
  '.css': 'text/css; charset=utf-8',
  '.svg': 'image/svg+xml',
  '.png': 'image/png',
  '.ttf': 'font/ttf',
  '.woff': 'font/woff',
  '.woff2': 'font/woff2',
  '.json': 'application/json',
};

let failures = 0;
function check(name, ok, detail = '') {
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail ? '  (' + detail + ')' : ''}`);
  if (!ok) failures++;
}

function appCssHref() {
  const manifest = JSON.parse(fs.readFileSync(MANIFEST, 'utf8'));
  const entry = manifest['resources/css/app.css'];
  if (!entry) throw new Error('manifest.json has no "resources/css/app.css" entry — run `npx vite build` first');
  return '/build/' + entry.file;
}

// Pull the class attribute off the blade line that carries `anchor`.
function bladeClassFor(bladeSrc, anchor) {
  const line = bladeSrc.split('\n').find((l) => l.includes(anchor));
  if (!line) throw new Error(`album-form.blade.php has no line containing ${anchor}`);
  const m = line.match(/class="([^"]*)"/);
  if (!m) throw new Error(`the line containing ${anchor} has no class attribute`);
  return m[1];
}

function startServer(cssHref) {
  const fixtureHtml = fs.readFileSync(FIXTURE_ABS, 'utf8').replace('__APP_CSS__', cssHref);

  const server = http.createServer((req, res) => {
    const url = new URL(req.url, 'http://localhost');
    if (url.pathname === FIXTURE_REL) {
      res.writeHead(200, { 'Content-Type': MIME['.html'] });
      res.end(fixtureHtml);
      return;
    }
    // The Vite manifest yields "/build/assets/..." paths, which live under
    // public/. Getting this wrong 404s the stylesheet and every layout
    // assertion then measures UNSTYLED markup — which reads as a bug in the
    // view. `cssLoaded` below is the tripwire for exactly that.
    let rel = decodeURIComponent(url.pathname).replace(/^\/+/, '');
    if (rel.startsWith('build/')) rel = 'public/' + rel;
    const abs = path.join(ROOT, rel);
    // Keep the static server inside the worktree.
    if (!abs.startsWith(ROOT + path.sep) || !fs.existsSync(abs) || fs.statSync(abs).isDirectory()) {
      res.writeHead(404).end('not found');
      return;
    }
    res.writeHead(200, { 'Content-Type': MIME[path.extname(abs)] || 'application/octet-stream' });
    fs.createReadStream(abs).pipe(res);
  });

  return new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(server)));
}

// Everything the assertions need, measured in one pass inside the page.
const MEASURE = () => {
  const q = (s) => document.querySelector(s);
  const panel = q('[data-media-item-modal-panel]');
  const body = q('[data-media-item-modal-body]');
  const actions = q('[data-media-item-modal-actions]');
  const submit = q('[data-media-item-modal-submit]');
  const header = panel.firstElementChild;
  const r = (el) => {
    const b = el.getBoundingClientRect();
    return { top: b.top, bottom: b.bottom, left: b.left, right: b.right, height: b.height, width: b.width };
  };

  const sb = submit.getBoundingClientRect();
  const hit = document.elementFromPoint(sb.left + sb.width / 2, sb.top + sb.height / 2);

  // Tripwire: if the built stylesheet failed to load, everything below measures
  // unstyled markup and the whole run is meaningless. `fixed` can only come from
  // the overlay's `fixed inset-0` utility.
  const overlay = q('[role="dialog"]');
  const cssLoaded = getComputedStyle(overlay).position === 'fixed';

  return {
    cssLoaded,
    viewport: { w: window.innerWidth, h: window.innerHeight },
    panel: r(panel),
    header: r(header),
    body: r(body),
    actions: r(actions),
    submit: r(submit),
    bodyScrollHeight: body.scrollHeight,
    bodyClientHeight: body.clientHeight,
    bodyScrollTop: body.scrollTop,
    submitHitIsSubmit: !!hit && (hit === submit || submit.contains(hit)),
    docScrollWidth: document.documentElement.scrollWidth,
    tiles: document.querySelectorAll('[data-media-item-modal-previews] > div').length,
    classes: {
      panel: panel.className,
      header: header.className,
      body: body.className,
      actions: actions.className,
    },
  };
};

async function open(browser, { w, h, images, variant }) {
  const page = await browser.newPage();
  await page.setViewport({ width: w, height: h, deviceScaleFactor: 1 });
  const qs = `?images=${images}${variant ? '&variant=' + variant : ''}`;
  await page.goto(`${BASE}${FIXTURE_REL}${qs}`, { waitUntil: 'load', timeout: 30000 });
  await page.waitForSelector('html[data-fixture-ready="1"]');
  return page;
}

let BASE = '';

(async () => {
  const cssHref = appCssHref();
  const server = await startServer(cssHref);
  BASE = `http://127.0.0.1:${server.address().port}`;
  console.log(`serving ${ROOT} on ${BASE} (app css: ${cssHref})`);
  console.log(`screenshots -> ${SHOT_DIR}\n`);

  const browser = await puppeteer.launch({
    headless: 'new',
    args: ['--no-sandbox', '--disable-setuid-sandbox'],
  });

  try {
    // ---- 1. NEGATIVE CONTROL: the pre-fix classes must reproduce the bug -----
    {
      const page = await open(browser, { w: 1280, h: 700, images: 12, variant: 'before' });
      const m = await page.evaluate(MEASURE);
      await page.screenshot({ path: path.join(SHOT_DIR, '01-before-1280x700-12imgs.png') });
      check(
        'built Tailwind stylesheet loaded (overlay computes to position:fixed)',
        m.cssLoaded === true,
      );
      check(
        'negative control: pre-fix action row is BELOW the fold',
        m.actions.bottom > m.viewport.h,
        `actions.bottom=${Math.round(m.actions.bottom)} viewport.h=${m.viewport.h}`,
      );
      check(
        'negative control: pre-fix modal has no scroll container',
        m.bodyScrollHeight <= m.bodyClientHeight,
        `body scrollHeight=${m.bodyScrollHeight} clientHeight=${m.bodyClientHeight}`,
      );
      check(
        'negative control: pre-fix submit button is not hit-testable',
        m.submitHitIsSubmit === false,
        `elementFromPoint(submit centre) is submit = ${m.submitHitIsSubmit}`,
      );
      await page.close();
    }

    // ---- 2. THE FIX, across viewports ---------------------------------------
    const cases = [
      { label: '1280x700, 12 images', w: 1280, h: 700, images: 12, shot: '02-after-1280x700-12imgs.png' },
      { label: '1280x520 (very short), 12 images', w: 1280, h: 520, images: 12, shot: '03-after-1280x520-12imgs.png' },
      { label: '375x700 (narrow phone), 12 images', w: 375, h: 700, images: 12, shot: '04-after-375x700-12imgs.png' },
      { label: '1280x700, 40 images', w: 1280, h: 700, images: 40, shot: '05-after-1280x700-40imgs.png' },
      { label: '1280x900, 0 images (unchanged path)', w: 1280, h: 900, images: 0, shot: '06-after-1280x900-0imgs.png' },
    ];

    for (const c of cases) {
      const page = await open(browser, c);
      const m = await page.evaluate(MEASURE);
      await page.screenshot({ path: path.join(SHOT_DIR, c.shot) });

      check(`${c.label}: stylesheet loaded`, m.cssLoaded === true);
      check(
        `${c.label}: tiles rendered`,
        m.tiles === c.images,
        `${m.tiles} of ${c.images}`,
      );
      check(
        `${c.label}: panel fits the viewport`,
        m.panel.top >= 0 && m.panel.bottom <= m.viewport.h + 0.5,
        `panel ${Math.round(m.panel.top)}..${Math.round(m.panel.bottom)} of ${m.viewport.h}`,
      );
      check(
        `${c.label}: action row fully visible`,
        m.actions.top >= 0 && m.actions.bottom <= m.viewport.h + 0.5,
        `actions ${Math.round(m.actions.top)}..${Math.round(m.actions.bottom)} of ${m.viewport.h}`,
      );
      check(
        `${c.label}: Add button is hit-testable`,
        m.submitHitIsSubmit === true,
      );
      check(
        `${c.label}: header fully visible`,
        m.header.top >= 0 && m.header.bottom <= m.viewport.h + 0.5,
        `header ${Math.round(m.header.top)}..${Math.round(m.header.bottom)}`,
      );
      check(
        `${c.label}: no horizontal page overflow`,
        m.docScrollWidth <= m.viewport.w,
        `scrollWidth=${m.docScrollWidth} viewport.w=${m.viewport.w}`,
      );

      if (c.images > 0) {
        check(
          `${c.label}: body is scrollable`,
          m.bodyScrollHeight > m.bodyClientHeight,
          `scrollHeight=${m.bodyScrollHeight} clientHeight=${m.bodyClientHeight}`,
        );

        // Scroll the body to the bottom and re-measure: the content must move,
        // and the action row + header must NOT.
        await page.evaluate(() => {
          const body = document.querySelector('[data-media-item-modal-body]');
          body.scrollTop = body.scrollHeight;
        });
        const after = await page.evaluate(MEASURE);

        check(
          `${c.label}: body actually scrolls`,
          after.bodyScrollTop > 0,
          `scrollTop=${Math.round(after.bodyScrollTop)}`,
        );
        check(
          `${c.label}: action row still visible after scrolling to the bottom`,
          after.actions.bottom <= after.viewport.h + 0.5 && after.submitHitIsSubmit === true,
          `actions.bottom=${Math.round(after.actions.bottom)} hitTest=${after.submitHitIsSubmit}`,
        );
        check(
          `${c.label}: action row is pinned (did not move with the scroll)`,
          Math.abs(after.actions.top - m.actions.top) < 1,
          `${Math.round(m.actions.top)} -> ${Math.round(after.actions.top)}`,
        );

        await page.screenshot({ path: path.join(SHOT_DIR, c.shot.replace('.png', '-scrolled.png')) });
      }

      await page.close();
    }

    // ---- 3. ANTI-DRIFT: fixture classes must equal the Blade classes ---------
    {
      const blade = fs.readFileSync(BLADE_ABS, 'utf8');
      const expected = {
        panel: bladeClassFor(blade, 'x-trap.noscroll="true"'),
        body: bladeClassFor(blade, 'data-media-item-modal-body'),
        actions: bladeClassFor(blade, 'data-media-item-modal-actions'),
      };

      const page = await open(browser, { w: 1280, h: 700, images: 4 });
      const m = await page.evaluate(MEASURE);
      await page.close();

      for (const key of Object.keys(expected)) {
        check(
          `fixture matches album-form.blade.php: ${key} classes`,
          m.classes[key] === expected[key],
          m.classes[key] === expected[key] ? '' : `fixture="${m.classes[key]}" blade="${expected[key]}"`,
        );
      }

      // Guard the specific properties the fix depends on.
      check('blade panel caps its height', /\bmax-h-\[90vh\]/.test(expected.panel), expected.panel);
      check('blade panel is a flex column', /\bflex\b/.test(expected.panel) && /\bflex-col\b/.test(expected.panel));
      check('blade body scrolls and can shrink', /\boverflow-y-auto\b/.test(expected.body) && /\bmin-h-0\b/.test(expected.body) && /\bflex-1\b/.test(expected.body), expected.body);
      check('blade action row does not shrink', /\bshrink-0\b/.test(expected.actions), expected.actions);
      check('blade modal introduces no rounded corners', !/\brounded-/.test(expected.panel + ' ' + expected.body + ' ' + expected.actions));
    }
  } finally {
    await browser.close();
    server.close();
  }

  console.log(`\n${failures === 0 ? 'OK' : 'FAILURES'}: ${failures} failing check(s)`);
  console.log(`screenshots: ${SHOT_DIR}`);
  process.exit(failures === 0 ? 0 : 1);
})();
