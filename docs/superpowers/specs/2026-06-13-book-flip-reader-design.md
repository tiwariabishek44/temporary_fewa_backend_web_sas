# Book-style Page-Flip Reader — Design Spec

**Date:** 2026-06-13
**Status:** Approved (design); pending written-spec review → implementation plan
**Scope:** Web (Laravel public site) + Mobile (NCDA Flutter app)
**First consumer:** Compliance & Regulation (`legal_documents`) module

## 1. Overview

A reusable "book reader" that displays multi-page content — **PDF documents and image sets** — as a realistic page-turning book, with a page-turn sound effect, on both the public website and the mobile app. The legal/compliance module is the first consumer; the component is built generic so other surfaces (downloads, media gallery, news) can adopt it later with no reader changes.

The reader is an **enhancement layer** over content that already renders today (the legal document detail page shows body HTML + attachment links). It does not change how content is authored, stored, or served — only how a reader chooses to *view* a PDF or image set.

## 2. Goals & non-goals

**Goals**
- Realistic page-curl "reading a book" feel (not a plain slider).
- Works for PDFs (render pages) and image sets (each image = a page).
- Page-turn **sound effect**, on by default, with a **mute toggle** that remembers the user's choice.
- **Responsive**: two-page spread on wide screens, single page on narrow/mobile.
- Smooth with many pages (target ≥50) via page **virtualization** (render visible spread ± neighbours, not all pages).
- **Plain-view fallback** (scroll/list + download/open) always available, and auto-selected when the book view can't or shouldn't run.
- **Reusable**: one component per platform, driven by a generic source descriptor; legal consumes it first.

**Non-goals (YAGNI)**
- No server-side PDF rasterization / page-image storage (client renders).
- No annotation, search-in-PDF, bookmarking, or text selection in v1.
- No wiring into downloads/media/news in v1 (design allows it; not built now).
- No new authoring UI — legal docs + attachments are authored as they are today.

## 3. Approved decisions (from brainstorming)

| Decision | Choice |
|---|---|
| Rendering | **Client-side** (pdf.js on web, `pdfx` on mobile) — no backend rasterization |
| Web page-flip lib | **StPageFlip** (`page-flip`, MIT, vanilla JS, no jQuery) |
| Mobile page-flip lib | **`page_flip`** (curl); `PageView` fallback if the package proves unmaintained |
| Sound | **On by default**, mute toggle, preference persisted |
| Fallback | **Plain view** (always available; auto for no-JS / reduced-motion / very small screens) |
| Breadth | **Reusable component, legal-first** |
| Sequencing | Ships **after** the legal-visibility fixes (separate PRs: web reader, mobile reader) |

## 4. Architecture

### 4.1 Source descriptor (shared concept)

Both platforms accept a normalized descriptor so the reader is content-agnostic:

```
ReaderSource {
  type:  'pdf' | 'images',
  url:   string         // when type=pdf (single PDF URL)
  urls:  string[]       // when type=images (ordered image URLs)
  title: string
}
```

Legal passes a document's PDF attachment as `{type:'pdf', url}`, or an image attachment set as `{type:'images', urls}`. Private/signed file URLs are passed through unchanged (reuse the existing signed-URL flow; the reader never bypasses file authorization).

### 4.2 Web (Laravel public site + Vite)

**Hard constraints from this codebase (must respect):**
- Public pages load **no Alpine.js** (only `@vite(app.js)`), so the reader is a **vanilla-JS module mounted on a container**, not an Alpine component.
- `@push('head')` from a body component is **silently dropped** — reader assets/styles go via a Vite entry and `@push('scripts')` (end-of-body), never `@push('head')`.
- Any JS-mounted widget needs a **no-JS fallback** baked into the server-rendered markup.

**Components**
- `resources/js/reader/book-reader.js` — `mountBookReader(el, source, options)`: reads `data-*` from the container, lazy-imports `page-flip` + (for PDFs) `pdfjs-dist`, builds pages, wires sound + controls. Exposes `destroy()` for SPA-less navigation cleanup.
- `resources/js/reader/pdf-pages.js` — pdf.js helper: open document, render page N to a canvas/image on demand (virtualized), report page count.
- `resources/js/reader/page-sound.js` — preload + play the page-turn SFX (`<audio>`/WebAudio), mute state in `localStorage` (`reader:muted`).
- `resources/views/components/public/book-reader.blade.php` — `<x-public.book-reader :source="..." :title="..." />`: renders the container with `data-*`, a **no-JS fallback** (download/open link + body), a "Book view / Plain view" toggle, and `@push('scripts')` the Vite entry.
- Vite entry registered in `vite.config.js`; the reader CSS lives in the JS module (imported) or inline in the component body (never `@push('head')`).

**Consumer (legal):** `resources/views/public/legal/show.blade.php` uses `<x-public.book-reader>` for PDF attachments and image attachments. Body HTML continues to render above/below as today.

**Default-view selection (web):** plain view is the default rendered state; `book-reader.js` upgrades to book view on load **unless** `prefers-reduced-motion: reduce`, no-JS, or viewport width below a threshold — in which case it leaves plain view in place. A visible toggle lets the user switch either way.

### 4.3 Mobile (NCDA Flutter)

**Components**
- `lib/features/reader/book_reader.dart` — `BookReader(source, options)` widget: builds `page_flip` pages from either `pdfx` page-images (type=pdf) or `CachedNetworkImage`s (type=images); virtualized page building; mute toggle; "book/plain" toggle.
- `lib/features/reader/pdf_pages.dart` — `pdfx` helper: open document, render page N to an image on demand, report count.
- `lib/features/reader/page_sound.dart` — `audioplayers` (or `just_audio`) page-turn SFX; mute persisted via `shared_preferences` (`reader_muted`).
- Reader assets: a small page-turn audio asset added to `pubspec.yaml` assets.

**Consumer (legal):** the legal document detail page (`lib/features/legal/view/legal_document_detail_page.dart`) gains an in-app "Read" action that opens `BookReader` for PDF/image attachments. The current external-open (`url_launcher`) path is **kept as the plain-view fallback / secondary action** (per the wire-up, untouched until this feature).

**Default-view selection (mobile):** respect platform reduce-motion (`MediaQuery.disableAnimations`) and very small screens → default to plain view; toggle available.

### 4.4 Performance (the "50 pages" case)
Both platforms **virtualize**: only the current spread (± 1) is rendered/decoded; other pages are placeholders rendered on demand as the user flips. PDF page rendering is cached (LRU) so re-flipping doesn't re-decode. This keeps memory flat and the curl animation smooth regardless of page count.

## 5. Data flow

1. Consumer builds a `ReaderSource` from a legal document's attachment(s) (PDF url or ordered image urls) + title.
2. Reader mounts in plain view (web: server-rendered fallback; mobile: list/placeholder).
3. On open/upgrade: lazy-load the flip lib; for PDFs, open via pdf.js/pdfx, read page count, render the first spread.
4. User flips → SFX plays (unless muted) → next spread's pages render on demand → previous pages may be evicted from the cache.
5. Toggle switches book ↔ plain view at any time; mute toggle persists.
6. PDF/image load failure → fall back to plain view + download/open link (never a blank book).

## 6. Error & edge handling
- **PDF fails to load / corrupt** → plain view + download link; log client-side, no crash.
- **Empty or single page** → render without curl affordance (or just the one page).
- **Null/invalid attachment URL** (e.g. deleted file) → skip that source; show plain-view download with a clear "unavailable" state.
- **Cross-origin / signed URLs** → use the existing private-file URL flow; reader does not re-sign or bypass auth.
- **No-JS / reduced-motion / tiny screen (web)** → plain view, fully functional (download + body).
- **Reduce-animations (mobile)** → plain view default.

## 7. Testing

**Web**
- JS unit (Vitest or equivalent): `mountBookReader` builds N pages from a source; mute state persists to `localStorage`; reduced-motion/no-JS path leaves plain view; `destroy()` cleans up.
- Blade render test: the component outputs the no-JS fallback markup (download/open link + body) and the `@push('scripts')` entry; does not use `@push('head')`.

**Mobile**
- Widget tests for `BookReader`: renders N pages from an images source; mute toggle flips + persists; book/plain toggle switches; empty/error states. Mirror the existing legal feature test style.
- Regenerate any affected goldens.

**Both**
- The reader is content-agnostic: a test passes an images source and a (small, fixture) PDF source through the same component.

## 8. Sequencing & deliverables
- **PR 1 — Web reader:** the JS module + Blade component + Vite entry + legal `show.blade.php` consumer + tests. Ship + deploy.
- **PR 2 — Mobile reader:** the `BookReader` widget + helpers + audio asset + legal detail-page consumer + tests. Ship + APK.
- Each PR is independently reviewable and deployable; legal is already visible (prior work), so these are pure enhancements.

## 9. Out of scope / future
- Adopting the reader in downloads / media gallery / news (component is ready; wiring is a future task).
- In-PDF text search, selection, annotations, bookmarks.
- Server-side rasterization (only revisit if client rendering proves too heavy for very large PDFs on low-end devices).

## 10. Open items to confirm at review
- Exact page-turn SFX asset (source/licensing) — pick a short, royalty-free click/whoosh.
- Web flip-lib bundle size budget (pdf.js is ~heavy; lazy-load only when a reader opens).
- Mobile `page_flip` package health check at implementation time; fall back to a `PageView`-based curl if unmaintained.
