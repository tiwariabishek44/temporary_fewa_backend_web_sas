// resources/js/reader/book-reader.js
//
// Orchestrator for the book-style page-flip reader.
// Plain JS only — public pages have NO Alpine.js, so nothing here may rely on it.
//
// Design contract (Blade component `components/public/book-reader.blade.php`):
//   [data-book-reader]                root, carries data-reader-type / -url / -urls
//     [data-reader-controls] hidden     toggle row (revealed only after upgrade)
//       [data-reader-view-toggle]       book <-> plain
//       [data-reader-mute-toggle]       page-turn sound on/off (aria-pressed)
//     [data-reader-stage]               StPageFlip mounts here (empty until upgrade)
//     [data-reader-fallback]            server-rendered plain view (ALWAYS present)
//
// Behavior guarantees:
//   - We DEFAULT to the server-rendered plain fallback and only "upgrade" to the
//     book when it makes sense (not reduced-motion, not a tiny phone screen).
//   - On ANY error we leave the fallback visible — never a blank/broken book.
//
// StPageFlip (page-flip v2.0.7) API actually used here (verified against the
// shipped minified build, since v2 ships no .d.ts):
//   - new PageFlip(blockEl, options)
//   - loadFromHTML(HTMLElement[])      pages are LIVE DOM nodes, appended (not cloned)
//   - on('flip', e => e.data)          e.data = current page index (0-based, left page)
//   - getPageCount() / getCurrentPageIndex() / destroy()
//   options: { width, height, size:'stretch', minWidth, maxWidth, minHeight, maxHeight,
//              showCover, mobileScrollSupport, ... }  (width/height required even for stretch)
//
// Lazy PDF virtualization (the important bit):
//   loadFromHTML appends our page wrappers as LIVE DOM nodes. Each wrapper holds an
//   <img>. We pre-render the first couple of PDF pages, leave the rest with a blank
//   1x1 placeholder src, and on each flip render+swap the now-visible page(s) by
//   mutating that page's <img>.src IN PLACE. No flip re-load, no re-mount — so memory
//   stays flat for large PDFs. (updateFromImages() exists but would re-create all pages
//   and lose our lazy state, so we deliberately do not use it.)
import './book-reader.css';
import { PageFlip } from 'page-flip';
import { createPageSound } from './page-sound';

// 1x1 transparent gif — placeholder for not-yet-rendered PDF pages.
const BLANK_SRC =
  'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

// Page aspect base (A4-ish portrait). With size:'stretch' these set the aspect ratio;
// the actual rendered size follows the stage width.
const PAGE_W = 595;
const PAGE_H = 842;

// How many leading PDF pages to render eagerly before first paint.
const PRERENDER = 2;
// Render targetWidth for PDF page bitmaps (keeps memory/quality balanced).
const PDF_RENDER_WIDTH = 900;

function parseImageUrls(el) {
  const raw = el.getAttribute('data-reader-urls');
  if (!raw) return [];
  try {
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed.filter((u) => typeof u === 'string' && u) : [];
  } catch {
    return [];
  }
}

// Build a page wrapper element holding an <img>. Returned in the shape loadFromHTML wants.
function makePageEl(src, alt) {
  const page = document.createElement('div');
  page.className = 'book-reader__page';
  const img = document.createElement('img');
  img.className = 'book-reader__page-img';
  img.src = src;
  img.alt = alt || '';
  img.draggable = false;
  page.appendChild(img);
  return { page, img };
}

export async function mountBookReader(el) {
  // (2) Respect reduced-motion and skip on small phones — leave the plain fallback.
  if (
    window.matchMedia('(prefers-reduced-motion: reduce)').matches ||
    window.matchMedia('(max-width: 480px)').matches
  ) {
    return;
  }

  const type = el.getAttribute('data-reader-type') || 'pdf';
  const title = el.getAttribute('data-reader-title') || '';
  const stage = el.querySelector('[data-reader-stage]');
  const fallback = el.querySelector('[data-reader-fallback]');
  const controls = el.querySelector('[data-reader-controls]');
  if (!stage || !fallback) return; // malformed markup — keep whatever is there

  // (3) Build pages. `pageEls` are the live wrappers handed to StPageFlip.
  // For PDFs, `pdfPages[i]` tracks the lazy render state for the page at index i.
  const pageEls = [];
  let pdfDoc = null; // { pageCount, renderPage } from openPdf, only for type === 'pdf'
  let pdfPages = []; // [{ img, pageNumber, rendered }]

  if (type === 'images') {
    const urls = parseImageUrls(el);
    if (urls.length === 0) return; // nothing to show as a book — keep fallback
    for (const url of urls) {
      // Image pages need no lazy state — the <img> renders its final src immediately.
      const { page } = makePageEl(url, title);
      pageEls.push(page);
    }
  } else {
    // PDF: lazy-load the heavy pdfjs payload only on pages that actually mount a PDF.
    const url = el.getAttribute('data-reader-url');
    if (!url) return;
    const { openPdf } = await import('./pdf-pages.js');
    pdfDoc = await openPdf(url);
    const count = pdfDoc.pageCount || 0;
    if (count === 0) return;

    for (let i = 0; i < count; i++) {
      const { page, img } = makePageEl(BLANK_SRC, title);
      pageEls.push(page);
      pdfPages.push({ img, pageNumber: i + 1, rendered: false, promise: null });
    }

    // Pre-render the first couple of pages so the opening spread isn't blank.
    const lead = Math.min(PRERENDER, count);
    for (let i = 0; i < lead; i++) {
      await renderPdfPage(i);
    }
  }

  if (pageEls.length === 0) return;

  // (4) Mount StPageFlip into the stage, then flip the visibility.
  const flip = new PageFlip(stage, {
    width: PAGE_W,
    height: PAGE_H,
    size: 'stretch',
    minWidth: 280,
    maxWidth: 1200,
    minHeight: 380,
    maxHeight: 1600,
    showCover: false,
    mobileScrollSupport: false,
    drawShadow: true,
    flippingTime: 700,
    usePortrait: true,
  });

  const sound = createPageSound();

  // Render + swap one PDF page's <img>.src in place (no flip re-load).
  // In-flight guard: rapid flips must not render the same page concurrently — join
  // the existing promise instead of kicking off a second render of the same bitmap.
  function renderPdfPage(index) {
    if (!pdfDoc) return Promise.resolve();
    const slot = pdfPages[index];
    if (!slot || slot.rendered) return Promise.resolve();
    if (slot.promise) return slot.promise;
    slot.promise = (async () => {
      try {
        const dataUrl = await pdfDoc.renderPage(slot.pageNumber, PDF_RENDER_WIDTH);
        slot.img.src = dataUrl;
        slot.rendered = true;
      } catch {
        // Leave the placeholder; one bad page must not blank the whole book.
        // Drop the promise so a later flip can retry this page.
        slot.promise = null;
      }
    })();
    return slot.promise;
  }

  // Ensure the spread around `centerIndex` (and a small look-ahead) is rendered.
  function ensurePdfAround(centerIndex) {
    if (!pdfDoc) return;
    const last = pdfPages.length - 1;
    // current spread is two pages; pre-render one spread ahead so the next flip is warm
    for (let i = centerIndex; i <= Math.min(last, centerIndex + 3); i++) {
      void renderPdfPage(i);
    }
    if (centerIndex - 1 >= 0) void renderPdfPage(centerIndex - 1);
  }

  // (5) On flip: play the page-turn sound; for PDFs, lazily render the visible page(s).
  flip.on('flip', (e) => {
    sound.play();
    const idx = typeof e?.data === 'number' ? e.data : flip.getCurrentPageIndex();
    ensurePdfAround(idx);
  });

  try {
    flip.loadFromHTML(pageEls);
  } catch (err) {
    // Mount failed — destroy any partial state and bail, leaving the fallback intact.
    try {
      flip.destroy();
    } catch {
      /* noop */
    }
    while (stage.firstChild) stage.removeChild(stage.firstChild);
    stage.hidden = true; // re-hide so a mid-mount failure never leaks an empty stage
    throw err;
  }

  // Upgrade succeeded: hide the plain fallback, reveal the book + controls.
  fallback.hidden = true;
  fallback.setAttribute('aria-hidden', 'true');
  stage.hidden = false;
  if (controls) controls.hidden = false;
  el.classList.add('book-reader--upgraded');

  // (6) View toggle: book <-> plain (does NOT tear the flip down — cheap to flip back).
  const viewToggle = el.querySelector('[data-reader-view-toggle]');
  let bookVisible = true;
  if (viewToggle) {
    viewToggle.addEventListener('click', () => {
      bookVisible = !bookVisible;
      stage.hidden = !bookVisible;
      fallback.hidden = bookVisible;
      fallback.setAttribute('aria-hidden', bookVisible ? 'true' : 'false');
      el.classList.toggle('book-reader--plain', !bookVisible);
      // Label describes the action the next click performs: showing the book ->
      // offer "Plain view"; showing plain -> offer "Book view".
      viewToggle.textContent = bookVisible
        ? viewToggle.dataset.labelPlain
        : viewToggle.dataset.labelBook;
    });
  }

  // (6) Mute toggle: flip sound state + reflect aria-pressed.
  const muteToggle = el.querySelector('[data-reader-mute-toggle]');
  if (muteToggle) {
    // Reflect persisted mute state on mount (aria + visible label).
    muteToggle.setAttribute('aria-pressed', sound.isMuted() ? 'true' : 'false');
    muteToggle.textContent = sound.isMuted()
      ? muteToggle.dataset.labelUnmute
      : muteToggle.dataset.labelMute;
    muteToggle.addEventListener('click', () => {
      const muted = sound.toggle();
      muteToggle.setAttribute('aria-pressed', muted ? 'true' : 'false');
      muteToggle.textContent = muted
        ? muteToggle.dataset.labelUnmute
        : muteToggle.dataset.labelMute;
    });
  }
}

// (1) On DOMContentLoaded, upgrade each container — catching errors so the fallback stays.
function init() {
  const containers = document.querySelectorAll('[data-book-reader]');
  containers.forEach((el) => {
    Promise.resolve()
      .then(() => mountBookReader(el))
      .catch((err) => {
        // Never let a reader error blank the page — the plain fallback remains visible.
        if (import.meta.env && import.meta.env.DEV) {
          // eslint-disable-next-line no-console
          console.error('[book-reader] mount failed, keeping fallback', err);
        }
      });
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
