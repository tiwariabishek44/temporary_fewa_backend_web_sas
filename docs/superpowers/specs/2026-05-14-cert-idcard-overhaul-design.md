# ID-Card & Certificate Module Overhaul

**Date:** 2026-05-14
**Status:** Approved design — ready for implementation planning
**Author:** Spec captured by Claude during brainstorming session

## Problem

Two tenant modules are broken or unfit on production (`ncda.fewaoms.com`):

1. **ID Cards module** (`/admin/id-cards`)
   - 10 "presets" are color palettes only — all render the *same* Blade layout, just with `--primary`/`--secondary`/`--accent` swapped. Admins see flat color rectangles in the picker and cannot tell what a card will actually look like.
   - Generation is broken: latest issue `IDC-20260514-F0NHC` failed with `chrome_crashpad_handler: --database is required`. Chromium on the Alpine base spawns a crashpad child even with `--single-process`, `--no-zygote`, `--disable-crash-reporter`, `--disable-breakpad`. Ten "fix" commits (`ac850d7…ebb6db6`) have chased flags without success.

2. **Certificates module** (`/admin/certificates`)
   - Zero presets. Every tenant must hand-build a template in the WYSIWYG designer from an empty canvas.
   - Uses the same `ChromeRendererDriver` underneath, so generation will hit the same crashpad failure once any template exists.

Smaller defects noticed during QA: page title on `/admin/members/{id}` renders the raw translation key `membership.admin.members.detail_title`; SMS panel shows "Not Connected" (separate concern).

## Goals

- **Unblock generation** on production for both modules.
- **Deliver real distinct layouts** (not color-only variants) so admins can pick a meaningful design.
- **Optimize for 500-tenant scale**: low burst RAM, low per-render latency, no Chromium-class crash surface.
- **Preserve flexibility**: tenants keep the WYSIWYG path for custom designs.

## Non-Goals

- Mobile app changes (NCDA/NAMF apps consume `/api/v1/id-cards/*` and `/api/v1/certificates/*` and continue to work unchanged).
- SMS integration ("Not Connected" indicator is unrelated).
- Bulk-generate UX redesign — `Generate All Active` button stays as-is.

## Decisions (locked during brainstorming)

| # | Decision | Choice |
|---|---|---|
| 1 | Rendering engine | **Split**: SVG + Imagick for ID Cards; wkhtmltopdf (Snappy) for Certificates. **No Chromium.** |
| 2 | ID card preset count + model | **6 distinct layouts**, each tenant-themable (colors/logo/signatures). |
| 3 | Certificate preset count + model | **5 preset layouts** + keep WYSIWYG designer for custom designs. |
| 4 | Render pipeline | **Async queue + on-disk cache + native PDF for certs**. |
| 5 | Tenant ownership | **Shared code-defined library** + tenants can author **custom layouts** stored in their DB. |

## Architecture

### Rendering pipeline (both modules)

```
Admin clicks "Generate"
   │
   ▼
Livewire writes <module>_issues row (status=pending)
   │
   ▼
Render<Module>Job dispatched to Laravel queue
   │
   ▼
Queue worker picks up job
   │
   ├─ ID Card  → ImagickRendererDriver
   │              loads SVG layout, overlays fields/photo/QR,
   │              exports PNG → storage
   │
   └─ Cert     → SnappyRendererDriver
                  renders Blade/WYSIWYG HTML via wkhtmltopdf,
                  outputs PDF; Imagick rasterises PNG variant
                  both → storage
   │
   ▼
Update issue row (status=ready, png_path, pdf_path, cache_hash)
   │
   ▼
Livewire poll (every 2s) flips UI to "Ready"
   │
   ▼
Admin downloads — static file serve (cache_hash hit)
```

### Why no Chromium

Burst RAM dominates 500-tenant peak scenarios (e.g. NCDA renewal season, 100 cards in 10 minutes). Numbers:

| Concern | Chromium | New split |
|---|---|---|
| Burst RAM (20 concurrent renders) | 6–10 GB | ~400 MB |
| Per-render time (ID card) | 2–5 s | 100 ms |
| Per-render time (cert) | 2–5 s | ~1 s |
| Docker image delta | +150 MB | **–200 MB** |
| Crash surface | High (crashpad/zygote/sandbox) | Low (single mature binaries) |
| Native PDF (certs) | Extra Browsershot call | Direct from wkhtmltopdf |
| Quality at fixed sizes | Good | Equal/better (Imagick is print-grade) |

ID cards have a small dynamic surface (photo + ~6 text fields + QR) on a fixed canvas — perfect for SVG-overlay rendering. Certificates have arbitrary admin-authored layouts, so they need a real HTML/CSS renderer, but wkhtmltopdf is sufficient (CSS 2.1 + most CSS3, absolute positioning, web fonts, images, gradients).

## Components

### 1. Dockerfile (`web/Dockerfile`)
- Drop: Node 20, Chromium, Puppeteer install dance, `crashpad`/`breakpad`/`single-process`/`no-zygote` flag commits.
- Add: `imagemagick`, `imagemagick-dev`, `php-imagick`, `librsvg`, `wkhtmltopdf`.
- Stay on Alpine (php:8.x-fpm-alpine).
- Net image size change: **–200 MB** vs the Chromium-Debian path; –30 MB vs current broken Alpine+Chromium.

### 2. ID Card layout library
- Location: `resources/idcards/layouts/<key>/front.svg` (and `back.svg` where `has_back=true`).
- Six layouts:
  1. `horizontal-photo-left` — Photo-Left strip with org banner header
  2. `vertical-badge` — Portrait orientation, photo top-center
  3. `premium-gradient` — Gradient backdrop with embossed seal
  4. `minimalist` — White card, thin border, single accent color
  5. `modern-dark` — Dark canvas, neon accent, geometric corners
  6. `photo-top-stack` — Stacked fields below large photo
- Each SVG has named placeholders: `<text data-field="member_name">…</text>`, `<image data-field="photo" href="…"/>`, `<g data-field="qr"/>`.
- Thumbnails (`resources/idcards/thumbs/<key>.png`) are real renders with sample data, committed to repo. Replaces the current flat color rectangles in the preset picker.

### 3. Certificate layout library
- Location: `resources/views/certificates/layouts/<key>.blade.php`.
- Five layouts:
  1. `membership-certificate` — Classic landscape, org logo + seal, dual signatures
  2. `training-completion` — Course-completion format with date/duration
  3. `appreciation` — Service appreciation, gold accent
  4. `award-of-excellence` — Achievement award, prominent recipient name
  5. `renewal-confirmation` — Membership renewal proof, period-specific
- Placeholders: `{{ $field['recipient_name'] }}`, `{{ $field['organization_name'] }}`, `{{ $field['issue_date'] }}`, etc.
- Thumbnails follow the same pattern (`resources/views/certificates/thumbs/<key>.png`).

### 4. Renderer drivers

**`App\Services\IdCards\Rendering\ImagickRendererDriver`**
- `render(IdCardTemplate $template, array $context): array` returns `['png_path' => …]`.
- Steps: load SVG, substitute placeholders via DOM manipulation, rasterise to PNG at print DPI (300) via Imagick, write to `tenancy/idcards/{issue_id}.png`.

**`App\Services\Certificates\Rendering\SnappyRendererDriver`**
- `render(CertificateTemplate $template, array $context): array` returns `['pdf_path' => …, 'png_path' => …]`.
- Steps: render Blade view (preset) or stored HTML (WYSIWYG) → wkhtmltopdf → PDF; Imagick rasterises page 1 → PNG; both written to `tenancy/certificates/{issue_id}.{pdf,png}`.

Both drivers implement existing interfaces (`IdCardRendererDriver` / `CertificateRendererDriver`), so the rest of the codebase doesn't change.

### 5. Data model changes

**`id_card_templates`** + **`certificate_templates`** — add:
- `source` enum (`preset`, `custom`) — default `preset`
- `layout_key` string nullable — references the shared layout file when `source=preset`

**`id_card_issues`** + **`certificate_issues`** — add:
- `status` enum (`pending`, `rendering`, `ready`, `failed`) — default `pending`
- `pdf_path` string nullable (certificates only)
- `cache_hash` string nullable — sha256 of (template_id + template_updated_at + member_fields_hash)
- `failure_reason` text nullable
- Existing `png_path` stays.

### 6. Queue jobs

**`App\Jobs\IdCards\RenderIdCardJob`** and **`App\Jobs\Certificates\RenderCertificateJob`**
- Take `issue_id` constructor arg.
- Run on `renders` queue (new, isolated from `default`).
- On success: update issue row to `ready`, set paths + cache_hash.
- On failure: catch, write `failure_reason`, mark `failed`, do NOT auto-retry (admin clicks Retry).

### 7. Cache + invalidation
- Cache hit: `cache_hash == sha256(template_id || template_updated_at || member_data_hash)` → serve stored file.
- Invalidation triggers (any of these): template `updated_at` changes; member's relevant fields change (name, code, photo, address, phone, validity); admin explicitly clicks "Re-render".
- "Re-render" button on issue rows nulls `cache_hash` + dispatches the render job again.

### 8. UI changes

**ID Card Generator (`/admin/id-cards?tab=generate`)**
- "Recent ID Cards" table gains `Status` column (Pending/Rendering/Ready/Failed) with Livewire poll every 2 s.
- Action column: "Download PNG" only when `status=ready`; "Retry" when `status=failed`; "Re-render" + "Delete" otherwise.
- Template dropdown lists shared presets first, then tenant-custom templates.
- "Generate All Active" enqueues N jobs.

**Certificate Generator (`/admin/certificates?tab=generate`)**
- Same pattern; both PNG and PDF download buttons when ready.

**Design tabs**
- ID Cards: preset picker shows real PNG thumbnails (not flat color blocks).
- Certificates: preset picker is new (currently empty state); WYSIWYG "New template" button stays.

**Member detail "ID Card" tab (`/admin/members/{id}`)**
- Unchanged. Live HTML preview already works (does not use renderer). Default template now drives both this preview *and* the generator's default selection.

### 9. Cleanup deliverables
- Strip the Alpine+Chromium workaround commits (`032723c…f1b16ee`) from Dockerfile during the swap.
- Add missing translation `membership.admin.members.detail_title` (en + ne) under `lang/`.
- Drop the failed `IDC-20260514-F0NHC` row + add "Clear failed" bulk action to the generator table.
- Add `docs/30-modules/id-cards.md` and `docs/30-modules/certificates.md` documenting the new pipeline + how to add a layout.

## Error Handling

- Render job failure → `status=failed`, `failure_reason` populated with exception class + first line of message (no full stack trace stored). UI shows reason + Retry button.
- SVG parse errors (developer mistake when authoring a layout) → fail fast in unit tests; admin never sees them in prod.
- wkhtmltopdf timeout (default 30 s, configurable per `config/certificates.php`) → fail with explicit "render timeout" message.
- Storage write failure → fail, admin retries (transient cases like disk full).
- Cache hash collision is effectively impossible (sha256 of structured inputs).

## Testing

- **Unit** — `ImagickRendererDriver` over each of 6 SVGs with fixture data, asserts PNG dimensions + non-zero file size + no rasterisation errors.
- **Unit** — `SnappyRendererDriver` over each of 5 Blade layouts with fixture data, asserts PDF page count = 1 and PNG variant exists.
- **Feature** — Issue an ID card via Livewire, assert row transitions `pending → ready`, file exists at expected path.
- **Feature** — Issue a certificate, assert PDF + PNG both produced and downloadable through their respective controllers (with admin permission gates intact).
- **Feature** — Cache hit: second download serves the same file (assert `cache_hash` unchanged); after a template edit, next render produces a new `cache_hash`.
- **Smoke** — Existing API tests for `/api/v1/id-cards/*` and `/api/v1/certificates/*` continue to pass (mobile app contract).

## Migration / Rollout

1. Ship Dockerfile + renderer driver swap behind a feature flag (`RENDERER_DRIVER=imagick|snappy|chrome`).
2. Default to new drivers in staging tenant first; verify generation works.
3. Flip default in prod; observe Sentry/log volume for 24 h.
4. Once stable, delete the `ChromeRendererDriver` class + remove the flag.
5. Author the 6 SVG layouts + 5 cert layouts in parallel with the driver work (visual designer can iterate independently).
6. Seed the existing tenant DBs with `source=preset` rows for each shared layout via a seeder (idempotent on `layout_key`).

## Open Questions

None — all four design decisions resolved in brainstorming. The implementation plan handles remaining ordering / sequencing.
