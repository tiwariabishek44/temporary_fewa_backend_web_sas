// tests/Browser/public-smoke.cjs
//
// Real-browser smoke test for the public (central-domain) pages, run against the
// locally-served app at http://fewaoms.test (nginx + php-fpm + MySQL).
//
// Unlike book-reader-smoke.cjs (which serves a static fixture), this drives a
// real Chromium against the LIVE local server, so it exercises routing, Blade
// rendering, the Vite-built assets, and the DB-backed public pages end-to-end.
//
// Usage:
//   node tests/Browser/public-smoke.cjs
//   BASE_URL=http://fewaoms.test node tests/Browser/public-smoke.cjs
//
// Exit code 0 = all checks passed; non-zero = a check failed.

const puppeteer = require('puppeteer');

const BASE_URL = process.env.BASE_URL || 'http://fewaoms.test';

// [path, mustContainOneOf[], expectedStatus]
const CHECKS = [
  ['/', ['<!DOCTYPE html', '<html'], 200],
  ['/pricing', ['<html'], 200],
  ['/signup', ['<html', 'form'], 200],
];

(async () => {
  const browser = await puppeteer.launch({
    headless: 'new',
    args: ['--no-sandbox', '--disable-setuid-sandbox'],
  });
  let failures = 0;

  try {
    for (const [path, needles, expectStatus] of CHECKS) {
      const page = await browser.newPage();
      const url = BASE_URL + path;
      let status = 0;
      let ok = true;
      let detail = '';

      try {
        const resp = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
        status = resp ? resp.status() : 0;
        const html = await page.content();

        if (status !== expectStatus) {
          ok = false;
          detail = `status ${status} (expected ${expectStatus})`;
        } else if (!needles.some((n) => html.includes(n))) {
          ok = false;
          detail = `body missing all of: ${needles.join(', ')}`;
        }

        // Surface a server-side error leaking into the page, even on 200.
        if (/SQLSTATE\[|Vite manifest not found|Whoops, looks like something went wrong/i.test(html)) {
          ok = false;
          detail = (detail ? detail + '; ' : '') + 'server error markup in body';
        }
      } catch (e) {
        ok = false;
        detail = 'navigation error: ' + e.message;
      }

      console.log(`${ok ? 'PASS' : 'FAIL'}  ${path}  -> ${status}${detail ? '  (' + detail + ')' : ''}`);
      if (!ok) failures++;
      await page.close();
    }
  } finally {
    await browser.close();
  }

  console.log(`\n${failures === 0 ? 'OK' : 'FAILURES'}: ${CHECKS.length - failures}/${CHECKS.length} checks passed`);
  process.exit(failures === 0 ? 0 : 1);
})();
