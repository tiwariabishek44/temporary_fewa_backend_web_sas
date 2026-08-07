# Notices: fix edit 500 + inline image attachments — Design

Date: 2026-06-14
Branch: `feature/notices-edit-fix-and-attachments`
Scope: **web repo only** (no mobile / other tenants). Two related changes in the Notices domain.

## Part 1 — Bug: 500 on admin notice edit

### Symptom
`/admin/cms/notices/{id}/edit` returns 500. Prod log (sanakisangonaha, userId 1, 2026-06-14 11:48–11:54):

```
production.ERROR: Call to a member function setTimezone() on null
  at app/Livewire/Admin/Cms/NoticeForm.php:177
```

### Root cause (confirmed)
`NoticeForm::mount()` lines 177–178:

```php
$this->validFrom = optional($resolvedNotice->valid_from)?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
$this->validTo   = optional($resolvedNotice->valid_to)?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
```

`optional($x)` returns an `Illuminate\Support\Optional` **object** (never null), so the `?->` null-safe operator does NOT short-circuit. `optional(null)?->copy()` calls `Optional::__call('copy')` → returns `null`, then `->setTimezone()` runs on `null` → fatal `Error`.

Therefore **any notice with a null `valid_from` or `valid_to` 500s on edit.** Line 182 (`scheduled_for`) is already safe (guarded by an `if`).

### Fix
Use a pure null-safe chain (drop `optional()`), keeping the existing UTC→Kathmandu display intent:

```php
$this->validFrom = $resolvedNotice->valid_from?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
$this->validTo   = $resolvedNotice->valid_to?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
```

If `valid_from` is null, the whole chain short-circuits to `null` (the inputs are nullable strings, already initialized null). No behavior change for populated dates.

### Regression test
Livewire feature test: mount `NoticeForm` (the `admin.cms.notices.edit` component) with a persisted `Notice` whose `valid_from`/`valid_to` are null → assert it renders without error and `validFrom`/`validTo` are null. (Also a notice WITH dates → asserts the formatted Kathmandu wall-time round-trips.)

## Part 2 — Feature: inline image attachments on public notice detail

### Current state
- Public route `/notices/{notice}` → `PublicNoticeShowController` → `App\Services\PublicSite\NoticeBoard` → view `public.notices.show`.
- Attachments: `Notice hasMany NoticeAttachment belongsTo File`. `File` has `mime_type`, `original_name`, `url()`. Multiple per notice, ordered by `order_index,id`.
- `NoticeBoard` builds each attachment array as `{id, url, caption, file_name}` — **no `mime_type`**, so the view cannot distinguish an image from a PDF.
- `public/notices/show.blade.php` renders every attachment as a single "Download file" card.

### Decisions (user-approved)
1. **Images render inline; non-image files keep a download card.**
2. **Click an inline image → lightbox zoom overlay** (vanilla JS — public pages have NO Alpine here).

### Changes
**Service** — `NoticeBoard::formatNotice()` attachment map: add `mime_type` (string|null) and `is_image` (bool, `str_starts_with((string) $mime, 'image/')`). Keep existing keys.

**View** — `resources/views/public/notices/show.blade.php` attachment section:
- Partition `$notice['attachments']` into images (`is_image`) and files.
- **Images** → responsive grid (`grid sm:grid-cols-2 lg:grid-cols-3 gap-4`) of figure cards matching the existing media-gallery pattern (`rounded-2xl border border-border bg-white overflow-hidden`, `<img object-cover loading="lazy">`, subtle `group-hover:scale-105`, caption underneath). Each is a button/anchor that opens the lightbox with the full-res `url`.
- **Files** → keep current download cards, showing `file_name` and the download icon.
- Section heading stays; show only the heading(s) that have content.

**Lightbox** — one reusable overlay rendered once at the end of the page; opened by JS reading `data-lightbox-src` / `data-lightbox-alt` from clicked image cards. Behavior: fade-in overlay, full image centered, close on backdrop click / Esc / × button, body scroll-lock while open, basic a11y (`role="dialog"`, `aria-modal`, focus the close button, restore focus on close). Delivered via `@push('scripts')` (the `scripts` stack flushes at end of `<body>`; `@push('head')` would be dropped). Styling via theme tokens / inline minimal CSS.

### i18n
Reuse `lang/*/notices.php`. Add keys under `notices.public.show`: `images_heading` ("Images"/"तस्बिरहरू"), `files_heading` ("Files"/"फाइलहरू") or keep a single "Attachments" heading, `view_full_image`, `lightbox_close`. Keep both en + ne.

### Out of scope
Admin upload/creation flow, PDF inline embedding, mobile apps, any other module/tenant.

## Testing
- `composer test` (worktree uses isolated `lak_ntfix` / `lak_ntfix_central`).
- NoticeForm edit regression test (Part 1).
- NoticeBoard service test asserting `mime_type` + `is_image` present and correct for image vs non-image attachments (Part 2).
- Browser verification of the public page (images inline + lightbox) before merge.

## Design tokens / conventions
`bg-brand-primary`, `text-text`, `text-text-muted`, `border-border`, `bg-white`, rounded corners consistent with the page; no `dark:` variants; no Alpine.
