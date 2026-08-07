/**
 * Real-browser smoke test for resources/js/admin-autosave.js on the Forms-builder
 * DOM shape: type → debounce → reload → banner → Restore.
 *
 * WHY this exists on top of the vitest suite: jsdom cannot run Trix. The whole
 * point of the change is that a <trix-editor>'s content survives a refresh, and
 * only a real engine with the real editor proves that. Everything else (key
 * scoping, confidential exclusion, indexed match-or-skip) is asserted here too,
 * against the same code path a browser actually executes.
 *
 * Run:  node tests/Browser/admin-autosave-form-builder.smoke.cjs
 * Needs: puppeteer's bundled Chrome (npm install) — no Laravel app, no DB, no
 * tenant. A tiny static server serves the worktree so the ES module and the
 * vendored Trix assets load from their real paths.
 */

const http = require('http');
const fs = require('fs');
const path = require('path');
const puppeteer = require('puppeteer');

const ROOT = path.resolve(__dirname, '../..');
const FIXTURE = '/tests/Browser/fixtures/form-builder-autosave.html';

const MIME = {
    '.html': 'text/html; charset=utf-8',
    '.js': 'text/javascript; charset=utf-8',
    '.cjs': 'text/javascript; charset=utf-8',
    '.css': 'text/css; charset=utf-8',
    '.json': 'application/json',
    '.svg': 'image/svg+xml',
};

let failures = 0;
let checks = 0;

function ok(label, condition, detail) {
    checks++;
    if (condition) {
        console.log(`  PASS  ${label}`);
    } else {
        failures++;
        console.log(`  FAIL  ${label}${detail === undefined ? '' : `\n        got: ${JSON.stringify(detail)}`}`);
    }
}

function eq(label, actual, expected) {
    ok(label, JSON.stringify(actual) === JSON.stringify(expected), actual);
}

function startServer() {
    return new Promise((resolve) => {
        const server = http.createServer((req, res) => {
            const rel = decodeURIComponent(req.url.split('?')[0]);
            // Chrome always asks for a favicon; a 404 here would look like a real
            // page error in the assertion at the end of the run.
            if (rel === '/favicon.ico') {
                res.writeHead(204).end();
                return;
            }
            const file = path.join(ROOT, rel);
            if (!file.startsWith(ROOT) || !fs.existsSync(file) || fs.statSync(file).isDirectory()) {
                res.writeHead(404).end('not found');
                return;
            }
            res.writeHead(200, { 'Content-Type': MIME[path.extname(file)] || 'application/octet-stream' });
            fs.createReadStream(file).pipe(res);
        });
        server.listen(0, '127.0.0.1', () => resolve(server));
    });
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function draftKeys(page) {
    return page.evaluate(() => Object.keys(localStorage).filter((k) => k.startsWith('fewaoms:autosave:')));
}

async function draft(page) {
    return page.evaluate(() => {
        const key = Object.keys(localStorage).find((k) => k.startsWith('fewaoms:autosave:v2:'));
        return key ? { key, entry: JSON.parse(localStorage.getItem(key)) } : null;
    });
}

(async () => {
    const server = await startServer();
    const base = `http://127.0.0.1:${server.address().port}`;
    const browser = await puppeteer.launch({ headless: 'new', args: ['--no-sandbox'] });
    const page = await browser.newPage();

    const pageErrors = [];
    page.on('pageerror', (e) => pageErrors.push(String(e)));
    page.on('console', (m) => { if (m.type() === 'error') pageErrors.push(m.text()); });

    try {
        // -------------------------------------------------------------------
        console.log('\n1. capture — typing into text + REAL Trix writes one scoped draft');
        await page.goto(`${base}${FIXTURE}`, { waitUntil: 'load' });
        await page.evaluate(() => localStorage.clear());
        await page.reload({ waitUntil: 'load' });
        await page.waitForFunction(() => !!window.Trix);

        await page.type('#title-en', 'Annual survey 2026');
        await page.click('trix-editor');
        await page.keyboard.type('Body copy from the rich editor');
        // Trix restores its own selection asynchronously and can reclaim focus a
        // tick after another field is focused, which would post the next field's
        // keystrokes into the editor. Blur and let it settle before moving on.
        await page.evaluate(() => document.querySelector('trix-editor').blur());
        await page.waitForFunction(
            () => /rich editor/.test(document.querySelector('#form-description-en').value)
        );
        await sleep(150);
        await page.type('[data-row-value="0"]', 'red');
        await page.type('[data-row-label="0"]', 'Red');
        await page.type('[data-row-value="1"]', 'blue');
        await page.type('[data-row-label="1"]', 'Blue');
        await page.type('#citizenship', '12-34-567890');
        await sleep(900); // > DEBOUNCE_MS

        const stored = await draft(page);
        ok('a draft was written', stored !== null);
        eq('key is scoped to tenant+admin, v2 prefix',
            stored && stored.key,
            'fewaoms:autosave:v2:t7%3Aa3:/tests/Browser/fixtures/form-builder-autosave.html');
        eq('entry records the scope', stored && stored.entry.scope, 't7:a3');

        const fields = (stored && stored.entry.fields) || {};
        const trixKey = 'admin.forms.form-builder|trix:form-description-en';
        ok('Trix HTML was captured (v1 skipped this entirely)',
            !!fields[trixKey] && /Body copy from the rich editor/.test(fields[trixKey].value),
            fields[trixKey]);
        eq('title captured under the component-scoped key',
            fields['admin.forms.form-builder|scalar:meta.title_en'],
            { kind: 'scalar', value: 'Annual survey 2026' });
        ok('indexed repeater rows captured',
            fields['admin.forms.form-builder|scalar:field.options_json.1.label_en'].value === 'Blue');

        const serialised = JSON.stringify(fields);
        ok('citizenship number was NOT persisted', !/12-34-567890/.test(serialised));
        ok('no key mentions citizenship', !/citizenship/i.test(serialised));

        // -------------------------------------------------------------------
        console.log('\n2. reload — banner reports a real restorable count and uses the injected copy');
        await page.reload({ waitUntil: 'load' });
        await page.waitForSelector('[data-autosave-banner]', { timeout: 5000 });

        const banner = await page.evaluate(() => {
            const b = document.querySelector('[data-autosave-banner]');
            return {
                count: b.getAttribute('data-autosave-count'),
                message: b.querySelector('[data-autosave-message]').textContent,
                restore: b.querySelector('[data-autosave-restore]').textContent,
                discard: b.querySelector('[data-autosave-discard]').textContent,
                attachments: b.querySelector('[data-autosave-attachment-note]')?.textContent,
                classes: b.className,
                isFirstChild: document.querySelector('[data-autosave-root]').firstElementChild === b,
            };
        });
        eq('count = 6 (title + 1 trix + 4 repeater cells; citizenship excluded)', banner.count, '6');
        eq('message came from data-autosave-i18n-message with :count filled',
            banner.message, 'Unsaved changes — 6 field(s) restorable.');
        eq('restore label is translated', banner.restore, 'Restore it');
        eq('discard label is translated', banner.discard, 'Throw away');
        eq('file inputs trigger the attachment warning', banner.attachments, 'Attachments are not saved.');
        ok('banner uses design tokens, no hex, no dark:',
            /bg-surface-alt/.test(banner.classes)
            && /border-border/.test(banner.classes)
            && !/dark:/.test(banner.classes)
            && !/rounded/.test(banner.classes),
            banner.classes);
        ok('banner is the first child of the autosave root', banner.isFirstChild);

        // -------------------------------------------------------------------
        console.log('\n3. Restore — values land in the inputs AND in the visible Trix editor');
        await page.click('[data-autosave-restore]');
        await sleep(200);

        const restored = await page.evaluate(() => ({
            title: document.querySelector('#title-en').value,
            hidden: document.querySelector('#form-description-en').value,
            visible: document.querySelector('trix-editor').innerText.trim(),
            row1: document.querySelector('[data-row-label="1"]').value,
            citizenship: document.querySelector('#citizenship').value,
            bannerGone: document.querySelector('[data-autosave-banner]') === null,
        }));
        eq('title restored', restored.title, 'Annual survey 2026');
        ok('Trix backing input restored', /Body copy from the rich editor/.test(restored.hidden), restored.hidden);
        eq('Trix editor shows the restored text to the user', restored.visible, 'Body copy from the rich editor');
        eq('repeater row 1 restored into row 1', restored.row1, 'Blue');
        eq('confidential field stayed empty', restored.citizenship, '');
        ok('banner dismissed after restoring', restored.bannerGone);

        // -------------------------------------------------------------------
        console.log('\n4. indexed rows — a changed row count skips the group instead of mis-assigning');
        await page.goto(`${base}${FIXTURE}?rows=1`, { waitUntil: 'load' });
        await page.waitForSelector('[data-autosave-banner]', { timeout: 5000 });
        const oneRow = await page.evaluate(() => ({
            count: document.querySelector('[data-autosave-banner]').getAttribute('data-autosave-count'),
        }));
        eq('only the non-indexed fields are offered (title + trix)', oneRow.count, '2');

        await page.click('[data-autosave-restore]');
        await sleep(200);
        const rowValue = await page.$eval('[data-row-value="0"]', (el) => el.value);
        eq('row 0 was NOT overwritten from the 2-row draft', rowValue, '');

        // -------------------------------------------------------------------
        console.log('\n5. scoping — another identity sees nothing, but MUST NOT delete my draft');
        const before = (await draftKeys(page)).length;
        await page.goto(`${base}${FIXTURE}?scope=t7:a99`, { waitUntil: 'load' });
        await sleep(400);
        const otherAdmin = await page.evaluate(() => document.querySelector('[data-autosave-banner]') !== null);
        ok('no banner for the other identity', otherAdmin === false);
        // Regression (review finding 4): gcSweep used to delete foreign-scope
        // entries on every page load. Because this layout also serves the member
        // portal and $isAdmin is route-derived, that let one admin destroy their
        // own draft just by opening /you in a second tab.
        const after = await draftKeys(page);
        ok('the first identity\'s draft SURVIVED the other identity\'s page load',
            after.length === before && before > 0, { before, after });

        await page.goto(`${base}${FIXTURE}`, { waitUntil: 'load' });
        await page.waitForSelector('[data-autosave-banner]', { timeout: 5000 });
        ok('and is still offered to its owner afterwards', true);

        // -------------------------------------------------------------------
        console.log('\n5b. modal-gated fields — captured while open, offered when reopened');
        await page.evaluate(() => localStorage.clear());
        await page.goto(`${base}${FIXTURE}?modal=1`, { waitUntil: 'load' });
        await page.waitForFunction(() => !!document.querySelector('#field-modal'));
        await page.type('#field-label-en', 'Full name');
        await sleep(900);

        const modalDraft = await draft(page);
        ok('the modal field was captured',
            !!modalDraft && !!modalDraft.entry.fields['admin.forms.form-builder|scalar:field.label_en'],
            modalDraft && Object.keys(modalDraft.entry.fields));

        // Reload with the modal CLOSED — this is the state after a crash.
        await page.goto(`${base}${FIXTURE}`, { waitUntil: 'load' });
        await sleep(400);
        const closed = await page.evaluate(() => {
            const b = document.querySelector('[data-autosave-banner]');
            return b ? { count: b.getAttribute('data-autosave-count'), skipped: b.getAttribute('data-autosave-skipped') } : null;
        });
        ok('with the modal shut the banner does not claim the modal field',
            closed === null || closed.count === '0' || Number(closed.skipped) > 0, closed);

        // Admin clicks "Add field": the dialog is inserted into the DOM.
        await page.evaluate(() => window.__openFieldModal());
        await page.waitForSelector('[data-autosave-banner]', { timeout: 5000 });
        const reopened = await page.evaluate(() => ({
            count: document.querySelector('[data-autosave-banner]').getAttribute('data-autosave-count'),
        }));
        ok('the banner appears once the dialog is opened', Number(reopened.count) >= 1, reopened);

        await page.click('[data-autosave-restore]');
        await sleep(200);
        eq('the modal field is actually refilled',
            await page.$eval('#field-label-en', (el) => el.value), 'Full name');

        // -------------------------------------------------------------------
        console.log('\n6. TTL — an expired draft is never offered');
        await page.goto(`${base}${FIXTURE}`, { waitUntil: 'load' });
        await page.evaluate(() => {
            localStorage.setItem(
                'fewaoms:autosave:v2:t7%3Aa3:/tests/Browser/fixtures/form-builder-autosave.html',
                JSON.stringify({
                    savedAt: Date.now() - (25 * 60 * 60 * 1000),
                    scope: 't7:a3',
                    fields: { 'admin.forms.form-builder|scalar:meta.title_en': { kind: 'scalar', value: 'stale' } },
                })
            );
        });
        await page.reload({ waitUntil: 'load' });
        await sleep(400);
        ok('expired draft shows no banner',
            (await page.evaluate(() => document.querySelector('[data-autosave-banner]') === null)));
        ok('expired draft was swept from localStorage', (await draftKeys(page)).length === 0);

        // -------------------------------------------------------------------
        ok('no uncaught page errors', pageErrors.length === 0, pageErrors);
    } finally {
        await browser.close();
        server.close();
    }

    console.log(`\n${checks - failures}/${checks} checks passed`);
    process.exit(failures === 0 ? 0 : 1);
})().catch((e) => {
    console.error(e);
    process.exit(1);
});
