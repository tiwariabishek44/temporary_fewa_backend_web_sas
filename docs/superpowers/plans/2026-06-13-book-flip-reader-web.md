# Book-Flip Reader (Web) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a reusable, book-style page-flip reader to the public web site for PDF documents and image sets, consumed first by the Compliance & Regulation (`legal_documents`) public document page.

**Architecture:** A vanilla-JS Vite module (`resources/js/reader/`) mounts on a server-rendered container. It lazy-loads `page-flip` (StPageFlip) for the curl animation and `pdfjs-dist` to render PDF pages to images on demand (virtualized). A Blade component renders the container + a no-JS fallback (download/open link + body) and pushes the entry via `@push('scripts')`. Sound is a preloaded `<audio>` with a `localStorage`-persisted mute. Plain view is the default; the script upgrades to book view unless reduced-motion / no-JS / tiny screen.

**Tech Stack:** Laravel 12, Blade, Vite 7, vanilla ES modules, `page-flip` (StPageFlip, MIT), `pdfjs-dist`, PHPUnit (render tests), Puppeteer (browser smoke — already a devDependency).

**Critical codebase constraints (do NOT violate):**
- Public layout loads **no Alpine.js** — the reader is plain JS, never an Alpine `x-data` component.
- `@push('head')` from a body component is **silently dropped** — push reader assets/styles via `@push('scripts')` (end-of-body) or inline `<style>` in the component body; never `@push('head')`.
- The JS-mounted widget MUST have a server-rendered **no-JS fallback** in the markup.
- Follow the existing standalone-module pattern in `resources/js/` (e.g. `image-cropper.js`, `accounting-charts.js`) and register the entry in `vite.config.js` `input: [...]`.
- Private/signed file URLs are passed through unchanged; the reader never re-signs or bypasses file auth.

---

## File Structure

- Create `resources/js/reader/page-sound.js` — preload + play page-turn SFX; mute state in `localStorage`. One responsibility: sound.
- Create `resources/js/reader/pdf-pages.js` — `pdfjs-dist` wrapper: open a PDF, report page count, render page N to a data-URL/canvas on demand (virtualized + LRU cache). One responsibility: PDF→images.
- Create `resources/js/reader/book-reader.js` — entry: find `[data-book-reader]` containers, read their `data-*`, build pages (from PDF or image URLs), drive StPageFlip, wire sound + view toggle + reduced-motion. One responsibility: orchestration/lifecycle.
- Create `resources/js/reader/book-reader.css` — reader styles (imported by `book-reader.js`, so Vite bundles them with the entry; avoids `@push('head')`).
- Create `public/audio/page-turn.mp3` — short royalty-free page-turn SFX asset.
- Create `resources/views/components/public/book-reader.blade.php` — `<x-public.book-reader>` container + no-JS fallback + view toggle + `@push('scripts')` the entry.
- Modify `vite.config.js` — add `'resources/js/reader/book-reader.js'` to `input`.
- Modify `package.json` — add `page-flip` + `pdfjs-dist` dependencies.
- Modify `resources/views/public/legal/show.blade.php` — render `<x-public.book-reader>` for the document's PDF/image attachments.
- Test `tests/Feature/PublicSite/BookReaderComponentTest.php` — PHPUnit render tests (fallback markup, data attrs, script push, no head push).
- Test `tests/Browser/book-reader-smoke.cjs` — Puppeteer browser smoke (mount, flip, sound toggle, plain toggle, reduced-motion fallback).

---

## Task 1: Dependencies, audio asset, and Vite entry

**Files:**
- Modify: `package.json`
- Modify: `vite.config.js`
- Create: `public/audio/page-turn.mp3`
- Create: `resources/js/reader/book-reader.js` (stub, so the Vite entry resolves)

- [ ] **Step 1: Add npm deps**

Run: `npm install page-flip pdfjs-dist`
Expected: both added to `dependencies` in `package.json`.

- [ ] **Step 2: Add the page-turn audio asset**

Place a short (<1s), royalty-free page-turn sound at `public/audio/page-turn.mp3`. (Source a CC0 clip, e.g. from freesound.org CC0 or a generated click/whoosh.) Confirm the file exists and is < 50 KB.

Run: `ls -l public/audio/page-turn.mp3`
Expected: file present.

- [ ] **Step 3: Create the entry stub**

```js
// resources/js/reader/book-reader.js
// Mounts a book-style page-flip reader on [data-book-reader] containers.
// Plain JS (public pages have no Alpine). Real logic added in later tasks.
import './book-reader.css';

export function mountBookReader(/* el */) {
  // implemented in Task 4
}

document.addEventListener('DOMContentLoaded', () => {
  // wired in Task 4
});
```

```css
/* resources/js/reader/book-reader.css */
.book-reader { position: relative; }
```

- [ ] **Step 4: Register the Vite entry**

In `vite.config.js`, add `'resources/js/reader/book-reader.js'` to the `input` array (after the existing entries).

- [ ] **Step 5: Build to verify the entry resolves**

Run: `npm run build`
Expected: build succeeds; `public/build/manifest.json` contains a `resources/js/reader/book-reader.js` entry.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/book-flip-reader" ] || { echo ABORT; exit 1; }
git add package.json package-lock.json vite.config.js resources/js/reader/book-reader.js resources/js/reader/book-reader.css public/audio/page-turn.mp3
git commit -m "feat(reader): add page-flip/pdfjs deps, audio asset, vite entry"
```

---

## Task 2: Blade component with no-JS fallback (TDD via PHPUnit render test)

**Files:**
- Create: `resources/views/components/public/book-reader.blade.php`
- Test: `tests/Feature/PublicSite/BookReaderComponentTest.php`

- [ ] **Step 1: Write the failing render test**

```php
<?php
// tests/Feature/PublicSite/BookReaderComponentTest.php
namespace Tests\Feature\PublicSite;

use Tests\TestCase;
use Illuminate\Support\Facades\Blade;

class BookReaderComponentTest extends TestCase
{
    private function render(array $attrs): string
    {
        return Blade::render(
            '<x-public.book-reader :source="$source" :title="$title" />',
            $attrs
        );
    }

    public function test_renders_container_with_data_attributes(): void
    {
        $html = $this->render([
            'source' => ['type' => 'pdf', 'url' => 'https://example.test/doc.pdf'],
            'title' => 'Policy 2026',
        ]);

        $this->assertStringContainsString('data-book-reader', $html);
        $this->assertStringContainsString('data-reader-type="pdf"', $html);
        $this->assertStringContainsString('https://example.test/doc.pdf', $html);
    }

    public function test_renders_nojs_fallback_download_link(): void
    {
        $html = $this->render([
            'source' => ['type' => 'pdf', 'url' => 'https://example.test/doc.pdf'],
            'title' => 'Policy 2026',
        ]);

        // Fallback must be present in server markup (no-JS users get a usable link).
        $this->assertStringContainsString('data-reader-fallback', $html);
        $this->assertStringContainsString('href="https://example.test/doc.pdf"', $html);
    }

    public function test_images_source_lists_each_image_in_fallback(): void
    {
        $html = $this->render([
            'source' => ['type' => 'images', 'urls' => ['https://example.test/a.jpg', 'https://example.test/b.jpg']],
            'title' => 'Gallery',
        ]);

        $this->assertStringContainsString('data-reader-type="images"', $html);
        $this->assertStringContainsString('https://example.test/a.jpg', $html);
        $this->assertStringContainsString('https://example.test/b.jpg', $html);
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --filter=BookReaderComponentTest`
Expected: FAIL — component `public.book-reader` does not exist.

- [ ] **Step 3: Implement the Blade component**

```blade
{{-- resources/views/components/public/book-reader.blade.php --}}
@props(['source', 'title' => ''])

@php
    $type = $source['type'] ?? 'pdf';
    $pdfUrl = $type === 'pdf' ? ($source['url'] ?? '') : '';
    $imageUrls = $type === 'images' ? array_values($source['urls'] ?? []) : [];
    $jsonUrls = htmlspecialchars(json_encode($imageUrls), ENT_QUOTES);
@endphp

<div
    class="book-reader"
    data-book-reader
    data-reader-type="{{ $type }}"
    data-reader-title="{{ $title }}"
    @if($type === 'pdf') data-reader-url="{{ $pdfUrl }}" @endif
    @if($type === 'images') data-reader-urls="{{ $jsonUrls }}" @endif
>
    {{-- Controls (progressively enhanced; JS shows/wires them) --}}
    <div class="book-reader__controls" data-reader-controls hidden>
        <button type="button" data-reader-view-toggle>{{ __('reader.plain_view') }}</button>
        <button type="button" data-reader-mute-toggle aria-pressed="false">{{ __('reader.mute') }}</button>
    </div>

    {{-- Book mounts here (JS) --}}
    <div class="book-reader__stage" data-reader-stage></div>

    {{-- No-JS / fallback view: ALWAYS in server markup. --}}
    <div class="book-reader__fallback" data-reader-fallback>
        @if($type === 'pdf' && $pdfUrl)
            <a href="{{ $pdfUrl }}" target="_blank" rel="noopener" class="book-reader__download">
                {{ __('reader.open_document') }}
            </a>
        @elseif($type === 'images')
            <div class="book-reader__images">
                @foreach($imageUrls as $img)
                    <img src="{{ $img }}" alt="{{ $title }}" loading="lazy">
                @endforeach
            </div>
        @endif
    </div>
</div>

@once
    @push('scripts')
        @vite('resources/js/reader/book-reader.js')
    @endpush
@endonce
```

Add the `reader.*` translation keys to `lang/en/reader.php` and `lang/ne/reader.php`:

```php
<?php // lang/en/reader.php
return [
    'plain_view' => 'Plain view',
    'book_view' => 'Book view',
    'mute' => 'Mute',
    'unmute' => 'Unmute',
    'open_document' => 'Open document',
];
```

```php
<?php // lang/ne/reader.php
return [
    'plain_view' => 'सादा दृश्य',
    'book_view' => 'पुस्तक दृश्य',
    'mute' => 'मौन',
    'unmute' => 'आवाज',
    'open_document' => 'कागजात खोल्नुहोस्',
];
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --filter=BookReaderComponentTest`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/book-flip-reader" ] || { echo ABORT; exit 1; }
git add resources/views/components/public/book-reader.blade.php lang/en/reader.php lang/ne/reader.php tests/Feature/PublicSite/BookReaderComponentTest.php
git commit -m "feat(reader): blade component with no-JS fallback + i18n"
```

---

## Task 3: Page-turn sound module

**Files:**
- Create: `resources/js/reader/page-sound.js`

> No JS unit harness exists in this repo (convention: interactive JS verified in-browser, Task 7). Keep this module tiny and pure so the browser smoke fully covers it.

- [ ] **Step 1: Implement the sound module**

```js
// resources/js/reader/page-sound.js
const STORAGE_KEY = 'reader:muted';

export function createPageSound(src = '/audio/page-turn.mp3') {
  const audio = new Audio(src);
  audio.preload = 'auto';
  let muted = localStorage.getItem(STORAGE_KEY) === '1';

  return {
    isMuted: () => muted,
    toggle() {
      muted = !muted;
      localStorage.setItem(STORAGE_KEY, muted ? '1' : '0');
      return muted;
    },
    play() {
      if (muted) return;
      // Restart so rapid flips retrigger the sound.
      audio.currentTime = 0;
      audio.play().catch(() => {}); // ignore autoplay-policy rejections
    },
  };
}
```

- [ ] **Step 2: Build to verify it bundles**

Run: `npm run build`
Expected: build succeeds (module is imported in Task 4; for now just confirm no syntax error by importing it in `book-reader.js` in the next task).

- [ ] **Step 3: Commit**

```bash
[ "$(git branch --show-current)" = "feature/book-flip-reader" ] || { echo ABORT; exit 1; }
git add resources/js/reader/page-sound.js
git commit -m "feat(reader): page-turn sound with persisted mute"
```

---

## Task 4: PDF page renderer (pdfjs-dist wrapper)

**Files:**
- Create: `resources/js/reader/pdf-pages.js`

> Verify the exact `pdfjs-dist` API for the installed version via context7 (`mcp__plugin_context7`) before finalizing — the worker setup and `getDocument`/`page.render` signatures are version-sensitive. The sketch below targets pdfjs-dist v4.

- [ ] **Step 1: Implement the PDF wrapper (virtualized, LRU-cached)**

```js
// resources/js/reader/pdf-pages.js
import * as pdfjsLib from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;

export async function openPdf(url) {
  const doc = await pdfjsLib.getDocument({ url }).promise;
  const cache = new Map(); // pageNumber -> dataURL (LRU-trimmed)
  const MAX_CACHE = 6;

  async function renderPage(pageNumber, targetWidth = 900) {
    if (cache.has(pageNumber)) return cache.get(pageNumber);

    const page = await doc.getPage(pageNumber);
    const viewport = page.getViewport({ scale: 1 });
    const scale = targetWidth / viewport.width;
    const scaled = page.getViewport({ scale });

    const canvas = document.createElement('canvas');
    canvas.width = Math.ceil(scaled.width);
    canvas.height = Math.ceil(scaled.height);
    await page.render({ canvasContext: canvas.getContext('2d'), viewport: scaled }).promise;

    const dataUrl = canvas.toDataURL('image/jpeg', 0.85);
    cache.set(pageNumber, dataUrl);
    if (cache.size > MAX_CACHE) cache.delete(cache.keys().next().value); // evict oldest
    return dataUrl;
  }

  return { pageCount: doc.numPages, renderPage };
}
```

- [ ] **Step 2: Build to verify it bundles (worker URL import resolves)**

Run: `npm run build`
Expected: build succeeds; the pdf worker is emitted as an asset.

- [ ] **Step 3: Commit**

```bash
[ "$(git branch --show-current)" = "feature/book-flip-reader" ] || { echo ABORT; exit 1; }
git add resources/js/reader/pdf-pages.js
git commit -m "feat(reader): pdfjs page renderer (virtualized + LRU)"
```

---

## Task 5: Reader orchestration (mount, flip, sound, fallback, reduced-motion)

**Files:**
- Modify: `resources/js/reader/book-reader.js`
- Modify: `resources/js/reader/book-reader.css`

> Verify the exact StPageFlip (`page-flip`) API via context7 before finalizing — `PageFlip` constructor options, `loadFromImages`, and the `flip`/`changeState` events are version-sensitive. The sketch targets page-flip v2.

- [ ] **Step 1: Implement the orchestrator**

```js
// resources/js/reader/book-reader.js
import './book-reader.css';
import { PageFlip } from 'page-flip';
import { createPageSound } from './page-sound.js';

function prefersReducedMotion() {
  return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}
function isTinyScreen() {
  return window.matchMedia('(max-width: 480px)').matches;
}

async function buildImagePages(el) {
  const type = el.dataset.readerType;
  if (type === 'images') {
    return JSON.parse(el.dataset.readerUrls || '[]');
  }
  // PDF: render pages to data-URLs on demand. We pre-render the first spread,
  // then lazily render the rest as the user flips (Task 4 cache handles repeats).
  const { openPdf } = await import('./pdf-pages.js');
  const pdf = await openPdf(el.dataset.readerUrl);
  const urls = [];
  for (let i = 1; i <= pdf.pageCount; i++) {
    // Render the first 2 eagerly; the rest become placeholders resolved on flip.
    urls.push(i <= 2 ? await pdf.renderPage(i) : null);
  }
  return { urls, pdf };
}

export async function mountBookReader(el) {
  // Respect reduced-motion / tiny screens / explicit fallback: stay in plain view.
  if (prefersReducedMotion() || isTinyScreen()) return;

  const controls = el.querySelector('[data-reader-controls]');
  const stage = el.querySelector('[data-reader-stage]');
  const fallback = el.querySelector('[data-reader-fallback]');
  const sound = createPageSound();

  let pages = await buildImagePages(el);
  let pdf = null;
  if (pages && pages.pdf) { pdf = pages.pdf; pages = pages.urls; }
  if (!pages || pages.length === 0) return; // nothing to show -> leave fallback

  // Placeholder data-URL for not-yet-rendered PDF pages.
  const blank = 'data:image/svg+xml;base64,' + btoa('<svg xmlns="http://www.w3.org/2000/svg" width="9" height="12"/>');
  const imgUrls = pages.map((u) => u || blank);

  const flip = new PageFlip(stage, {
    width: 450, height: 600, size: 'stretch',
    minWidth: 280, maxWidth: 1000, minHeight: 380, maxHeight: 1350,
    showCover: false, mobileScrollSupport: true,
  });
  flip.loadFromImages(imgUrls);

  // Lazy-render PDF pages on flip.
  flip.on('flip', async (e) => {
    sound.play();
    if (!pdf) return;
    const current = e.data; // current page index
    for (const n of [current, current + 1]) {
      const pageNo = n + 1;
      if (pageNo >= 1 && pageNo <= pdf.pageCount) {
        const url = await pdf.renderPage(pageNo);
        flip.updateFromImages(imgUrls.map((u, i) => (i === n ? url : u)));
      }
    }
  });

  // Show controls; default label = switch to plain view.
  controls.hidden = false;
  fallback.hidden = true;
  stage.hidden = false;

  const viewToggle = el.querySelector('[data-reader-view-toggle]');
  let bookVisible = true;
  viewToggle?.addEventListener('click', () => {
    bookVisible = !bookVisible;
    stage.hidden = !bookVisible;
    fallback.hidden = bookVisible;
  });

  const muteToggle = el.querySelector('[data-reader-mute-toggle]');
  muteToggle?.setAttribute('aria-pressed', String(sound.isMuted()));
  muteToggle?.addEventListener('click', () => {
    const muted = sound.toggle();
    muteToggle.setAttribute('aria-pressed', String(muted));
  });
}

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-book-reader]').forEach((el) => {
    mountBookReader(el).catch(() => { /* leave fallback in place on any error */ });
  });
});
```

Add minimal stage styles:

```css
/* resources/js/reader/book-reader.css (append) */
.book-reader__stage { width: 100%; max-width: 1000px; margin: 0 auto; }
.book-reader__controls { display: flex; gap: .5rem; justify-content: flex-end; margin-bottom: .5rem; }
.book-reader__images img { display: block; max-width: 100%; margin: 0 auto 1rem; }
```

- [ ] **Step 2: Build**

Run: `npm run build`
Expected: success; `book-reader.js` bundles `page-flip`, `page-sound`, and dynamically-imported `pdf-pages`.

- [ ] **Step 3: Commit**

```bash
[ "$(git branch --show-current)" = "feature/book-flip-reader" ] || { echo ABORT; exit 1; }
git add resources/js/reader/book-reader.js resources/js/reader/book-reader.css
git commit -m "feat(reader): mount/flip orchestration with sound + fallback + reduced-motion"
```

---

## Task 6: Wire the reader into the public legal document page

**Files:**
- Modify: `resources/views/public/legal/show.blade.php`
- Test: `tests/Feature/PublicSite/BookReaderComponentTest.php` (add a legal-page assertion if the page is testable in-harness; otherwise rely on Task 7 browser smoke)

- [ ] **Step 1: Inspect the current show view + attachment shape**

Read `resources/views/public/legal/show.blade.php` and `app/Http/Controllers/Web/PublicLegalShowController.php`. Confirm `$document->attachments` and each attachment's `->file->url()` + `mime_type` (to classify pdf vs image).

- [ ] **Step 2: Build a source per attachment and render the reader**

In the attachments section of `show.blade.php`, replace the plain attachment links with the reader. Group image attachments into one `images` source, and render each PDF attachment as its own `pdf` source:

```blade
@php
    $imageAtts = $document->attachments->filter(fn ($a) => str_starts_with((string) optional($a->file)->mime_type, 'image/'));
    $pdfAtts   = $document->attachments->filter(fn ($a) => optional($a->file)->mime_type === 'application/pdf');
@endphp

@foreach($pdfAtts as $att)
    <x-public.book-reader
        :source="['type' => 'pdf', 'url' => $att->file?->url()]"
        :title="$document->displayTitle(app()->getLocale())" />
@endforeach

@if($imageAtts->isNotEmpty())
    <x-public.book-reader
        :source="['type' => 'images', 'urls' => $imageAtts->map(fn ($a) => $a->file?->url())->filter()->values()->all()]"
        :title="$document->displayTitle(app()->getLocale())" />
@endif
```

(Keep the document body HTML rendering above this block exactly as today.)

- [ ] **Step 3: Run the existing legal + component tests**

Run: `php artisan test --filter='Legal|BookReader'`
Expected: PASS (no regressions; component renders within the page context).

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/book-flip-reader" ] || { echo ABORT; exit 1; }
git add resources/views/public/legal/show.blade.php tests/Feature/PublicSite/BookReaderComponentTest.php
git commit -m "feat(reader): use book-reader for legal document attachments"
```

---

## Task 7: Browser smoke verification (the real test for the interactive flip)

**Files:**
- Create: `tests/Browser/book-reader-smoke.cjs`

> This is the authoritative behavioral verification (no JS unit harness; public JS is browser-verified per project convention). Use the existing `puppeteer` devDependency, or the Chrome DevTools MCP at review time.

- [ ] **Step 1: Write a Puppeteer smoke script**

```js
// tests/Browser/book-reader-smoke.cjs
// Usage: node tests/Browser/book-reader-smoke.cjs <url-to-a-legal-doc-with-pdf>
const puppeteer = require('puppeteer');

(async () => {
  const url = process.argv[2];
  const browser = await puppeteer.launch({ args: ['--no-sandbox'] });
  const page = await browser.newPage();
  await page.goto(url, { waitUntil: 'networkidle2' });

  // Reader mounted?
  await page.waitForSelector('[data-book-reader] [data-reader-stage]:not([hidden])', { timeout: 15000 });
  // Controls visible?
  const controls = await page.$('[data-reader-controls]:not([hidden])');
  if (!controls) throw new Error('reader controls did not appear');
  // Mute toggle works?
  await page.click('[data-reader-mute-toggle]');
  const pressed = await page.$eval('[data-reader-mute-toggle]', (b) => b.getAttribute('aria-pressed'));
  // View toggle flips to plain view?
  await page.click('[data-reader-view-toggle]');
  await page.waitForSelector('[data-reader-fallback]:not([hidden])');

  console.log('SMOKE OK — mounted, controls shown, mute pressed=' + pressed + ', plain toggle works');
  await browser.close();
})().catch((e) => { console.error('SMOKE FAIL:', e.message); process.exit(1); });
```

- [ ] **Step 2: Run the smoke against a seeded legal document**

Seed (or use an existing) legal document with a PDF attachment on a local tenant, run the dev server, then:

Run: `node tests/Browser/book-reader-smoke.cjs http://<tenant>.oms.saas/legal/<doc-slug>`
Expected: `SMOKE OK — ...`

Manually (or via Chrome DevTools MCP) also confirm: the page actually curls on flip, the page-turn sound plays (un-muted), reduced-motion emulation leaves plain view, and a 50-page PDF flips smoothly (pages render on demand, no freeze).

- [ ] **Step 3: Commit**

```bash
[ "$(git branch --show-current)" = "feature/book-flip-reader" ] || { echo ABORT; exit 1; }
git add tests/Browser/book-reader-smoke.cjs
git commit -m "test(reader): puppeteer browser smoke for the flip reader"
```

---

## Self-Review (completed)

- **Spec coverage:** client-side render (Task 4 pdf-pages, Task 5 images) ✓; StPageFlip (Task 5) ✓; sound + mute persist (Task 3) ✓; plain-view fallback + reduced-motion/tiny-screen/no-JS (Task 2 markup + Task 5 guards) ✓; virtualization for 50 pages (Task 4 lazy render + LRU, Task 5 lazy flip render) ✓; reusable source descriptor (Task 2 component) ✓; legal first consumer (Task 6) ✓; testing = PHPUnit render + browser smoke (Tasks 2, 7) ✓; no-Alpine / `@push('scripts')` not head (Task 2) ✓.
- **Placeholders:** none — third-party API sketches (StPageFlip, pdfjs-dist) carry an explicit "verify exact API via context7" instruction, which is a real action, not a TBD.
- **Type/name consistency:** `mountBookReader`, `createPageSound`, `openPdf`/`renderPage`/`pageCount`, `data-book-reader`/`data-reader-*` used consistently across Tasks 2–7.

---

## Execution note
Mobile reader is a SEPARATE plan (`2026-06-13-book-flip-reader-mobile.md`), written after this web PR ships.
